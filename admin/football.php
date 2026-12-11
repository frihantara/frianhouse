<?php
require_once '../config/database.php';
require_once '../includes/functions.php';
require_login();

// Set zona waktu agar akurat dengan lokasi Anda
date_default_timezone_set('Asia/Jakarta');

if (isset($_GET['delete_match'])) {
    $stmt = $pdo->prepare("DELETE FROM football_matches WHERE id = ?");
    $stmt->execute([$_GET['delete_match']]);
    header("Location: /admin/football#jadwal"); exit;
}

// ===== HAPUS SEMUA LAGA SATU KLUB =====
// Pilih klub dari daftar + ketik nama klubnya untuk konfirmasi (boleh singkat, misal "persib").
// Semua laga yang melibatkan klub itu (kandang atau tandang) ikut terhapus.
$flash = ['ok' => '', 'err' => ''];
if (!empty($_SESSION['football_flash'])) {
    $flash = array_merge($flash, $_SESSION['football_flash']);
    unset($_SESSION['football_flash']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_club') {
    $res = ['ok' => '', 'err' => ''];
    $club  = trim((string)($_POST['club'] ?? ''));
    $typed = trim((string)($_POST['confirm_name'] ?? ''));
    $nc = fb_sync_norm($club);
    $nt = fb_sync_norm($typed);

    if (!verify_csrf_token($_POST['csrf'] ?? '')) {
        $res['err'] = 'Sesi tidak valid. Muat ulang halaman lalu coba lagi.';
    } elseif ($nc === '') {
        $res['err'] = 'Pilih klub dulu.';
    } elseif (strlen($nt) < 3) {
        $res['err'] = 'Ketik nama klub yang mau dihapus untuk konfirmasi.';
    } elseif (strpos($nc, $nt) === false && strpos($nt, $nc) === false) {
        $res['err'] = 'Nama yang diketik tidak sama dengan klub yang dipilih. Tidak ada yang dihapus.';
    } else {
        try {
            $all = $pdo->query("SELECT id, home_team, away_team FROM football_matches")->fetchAll();
            $ids = [];
            foreach ($all as $r) {
                if (fb_sync_same_team($club, $r['home_team']) || fb_sync_same_team($club, $r['away_team'])) $ids[] = (int)$r['id'];
            }
            if (!$ids) {
                $res['err'] = 'Tidak ada laga untuk klub itu.';
            } else {
                $pdo->beginTransaction();
                $del = $pdo->prepare("DELETE FROM football_matches WHERE id = ?");
                foreach ($ids as $id) $del->execute([$id]);
                $pdo->commit();
                $res['ok'] = count($ids) . ' laga ' . $club . ' dihapus.';
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $res['err'] = 'Gagal menghapus: ' . $e->getMessage();
        }
    }
    $_SESSION['football_flash'] = $res;
    header("Location: /admin/football#jadwal"); exit;
}

// Daftar klub dari semua laga (nama mirip digabung: "Persib" ~ "Persib Bandung") + jumlah laganya
function football_club_groups(array $rows): array {
    $groups = [];
    foreach ($rows as $r) {
        foreach ([$r['home_team'], $r['away_team']] as $n) {
            $n = trim((string)$n);
            if ($n === '') continue;
            $placed = false;
            foreach ($groups as $k => $g) {
                if (fb_sync_same_team($g['name'], $n)) {
                    if (strlen($n) > strlen($g['name'])) $groups[$k]['name'] = $n;
                    $placed = true; break;
                }
            }
            if (!$placed) $groups[] = ['name' => $n, 'count' => 0];
        }
    }
    foreach ($groups as $k => $g) {
        foreach ($rows as $r) {
            if (fb_sync_same_team($g['name'], $r['home_team']) || fb_sync_same_team($g['name'], $r['away_team'])) $groups[$k]['count']++;
        }
    }
    usort($groups, fn($a, $b) => strcasecmp($a['name'], $b['name']));
    return $groups;
}

// Auto-seed
$check_teams = $pdo->query("SELECT COUNT(*) FROM football_teams");
if ($check_teams->fetchColumn() == 0) {
    $pdo->query("INSERT INTO football_teams (id, name, league, color, description) VALUES
        (1, 'Real Madrid CF', 'La Liga', '#F5F5F5', 'Los Blancos. Klub dengan sejarah terhebat di dunia.'),
        (2, 'Persib Bandung', 'Liga 1 Indonesia', '#003366', 'Pangeran Biru. Kebanggaan tanah Pasundan.')");
}

$teams = $pdo->query("SELECT * FROM football_teams LIMIT 2")->fetchAll();

// ===== PENCARIAN (diproses di SQL): ?q=kata =====
$q = trim((string)($_GET['q'] ?? ''));

$where = [];
$params = [];
if ($q !== '') {
    $where[] = "(home_team LIKE ? OR away_team LIKE ? OR competition LIKE ? OR venue LIKE ?)";
    $like = '%' . addcslashes($q, '%_\\') . '%';
    array_push($params, $like, $like, $like, $like);
}
$sql = "SELECT * FROM football_matches"
     . ($where ? " WHERE " . implode(" AND ", $where) : "")
     . " ORDER BY match_date ASC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$matches = $stmt->fetchAll();

// Apakah ada jadwal sama sekali (untuk menentukan tampilan kosong)
$has_any = (int)$pdo->query("SELECT COUNT(*) FROM football_matches")->fetchColumn() > 0;

// Daftar klub untuk fitur hapus per klub
$club_groups = $has_any ? football_club_groups($pdo->query("SELECT home_team, away_team FROM football_matches")->fetchAll()) : [];

// Bikin URL filter yang tetap membawa kata pencarian
function football_url($view, $q) {
    $args = [];
    if ($view !== 'all') $args['view'] = $view;
    if ($q !== '') $args['q'] = $q;
    return '/admin/football' . ($args ? '?' . http_build_query($args) : '') . '#jadwal';
}

// Fungsi Cerdas Penentu Status Waktu Otomatis
// Mengembalikan teks, kelas badge (style ada di includes/wp.php), dan grup filter ('open' / 'done')
function getDynamicMatchStatus($datetime_str) {
    $match_time = strtotime($datetime_str);
    $now = time();
    $end_time = $match_time + (2 * 3600); // Asumsi durasi bola 2 Jam

    $match_date = date('Y-m-d', $match_time);
    $today = date('Y-m-d', $now);

    if ($now < $match_time) {
        if ($match_date === $today) {
            return ['text' => 'HARI INI, ' . date('H:i', $match_time), 'class' => 'wpa-badge--today', 'group' => 'open'];
        } else {
            return ['text' => date('d M Y', $match_time), 'class' => '', 'group' => 'open'];
        }
    } elseif ($now >= $match_time && $now <= $end_time) {
        return ['text' => 'SEDANG MAIN', 'class' => 'wpa-badge--live', 'group' => 'open'];
    } else {
        return ['text' => 'SELESAI', 'class' => 'wpa-badge--done', 'group' => 'done'];
    }
}

foreach ($matches as $i => $m) {
    $matches[$i]['_status'] = getDynamicMatchStatus($m['match_date']);
}

// Filter status (diproses di PHP): ?view=all | open | done
$view = $_GET['view'] ?? 'all';
if (!in_array($view, ['all', 'open', 'done'], true)) $view = 'all';
if ($view !== 'all') {
    $matches = array_values(array_filter($matches, function ($m) use ($view) {
        return $m['_status']['group'] === $view;
    }));
}

// Tab aktif default: Jadwal kalau sedang cari/filter/ada pesan, selain itu Klub Favorit (hash URL menimpa lewat JS)
$active = ($q !== '' || $view !== 'all' || $flash['ok'] !== '' || $flash['err'] !== '') ? 'jadwal' : 'klub';

require_once 'includes/header.php';
require_once 'includes/wp.php';
?>


<div class="wpa">

    <div class="wpa-head">
        <h1 class="wpa-h1">Sepak Bola</h1>
        <p class="wpa-sub">Klub yang Anda dukung dan jadwal pertandingannya.</p>
    </div>

    <div class="wpa-tabs">
        <button type="button" class="wpa-tab <?= $active === 'klub' ? 'is-active' : '' ?>" data-tab="klub">Klub Favorit</button>
        <button type="button" class="wpa-tab <?= $active === 'jadwal' ? 'is-active' : '' ?>" data-tab="jadwal">Jadwal Pertandingan</button>
    </div>

    <!-- Bagian Klub Favorit -->
    <div class="wpa-panel <?= $active === 'klub' ? 'is-active' : '' ?>" id="panel-klub">
    <div class="wpa-box">
        <div class="wpa-box__head"><h2 class="wpa-h2">Klub Favorit</h2></div>
        <div class="wpa-grid">
            <?php foreach ($teams as $team): ?>
            <div class="wpa-tile">
                <span class="wpa-tile__band" style="background-color: <?= htmlspecialchars($team['color']) ?>;"></span>
                <?php $logo_src = $team['logo'] ? (filter_var($team['logo'], FILTER_VALIDATE_URL) ? $team['logo'] : '../assets/uploads/' . $team['logo']) : 'https://placehold.co/100x100?text=Logo'; ?>
                <img src="<?= htmlspecialchars($logo_src) ?>" alt="<?= htmlspecialchars($team['name']) ?>" class="wpa-tile__img" width="64" height="64" loading="lazy">
                <div class="wpa-tile__info">
                    <h3 class="wpa-tile__name"><?= htmlspecialchars($team['name']) ?></h3>
                    <p class="wpa-tile__meta"><?= htmlspecialchars($team['league']) ?></p>
                    <p class="wpa-tile__desc"><?= htmlspecialchars($team['description']) ?></p>
                    <div class="wpa-ra"><a href="/admin/football-team?id=<?= (int)$team['id'] ?>">Edit</a></div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    </div>

    <!-- Bagian Jadwal Pertandingan -->
    <div class="wpa-panel <?= $active === 'jadwal' ? 'is-active' : '' ?>" id="panel-jadwal">
    <?php if ($flash['ok']): ?><div class="wpa-flash" role="status"><?= htmlspecialchars($flash['ok']) ?></div><?php endif; ?>
    <?php if ($flash['err']): ?><div class="wpa-flash wpa-flash--err" role="alert"><?= htmlspecialchars($flash['err']) ?></div><?php endif; ?>

    <?php if ($has_any): ?>
    <!-- Konfirmasi: pakai sheet yang sama dengan popup hapus global (gaya di wp.php) -->
    <div class="wpa-sheet" id="clubDelModal" hidden>
        <div class="wpa-sheet__bg"></div>
        <div class="wpa-sheet__panel" role="alertdialog" aria-modal="true" aria-labelledby="clubDelModalTitle">
            <h2 id="clubDelModalTitle">Hapus semua laga klub?</h2>
            <p id="clubDelModalText"></p>
            <button type="button" class="wpa-btn wpa-btn--danger wpa-btn--block" id="clubDelModalOk">Hapus</button>
            <button type="button" class="wpa-btn wpa-btn--block" id="clubDelModalCancel">Batal</button>
        </div>
    </div>

    <script>
    document.addEventListener('DOMContentLoaded', function () {
        var tog = document.getElementById('clubDelToggle'),
            panel = document.getElementById('clubDelPanel'),
            sel = document.getElementById('clubDelSelect'),
            inp = document.getElementById('clubDelType'),
            btn = document.getElementById('clubDelBtn'),
            info = document.getElementById('clubDelInfo'),
            form = document.getElementById('clubDelForm'),
            modal = document.getElementById('clubDelModal'),
            mText = document.getElementById('clubDelModalText'),
            mCancel = document.getElementById('clubDelModalCancel'),
            mOk = document.getElementById('clubDelModalOk'),
            lastFocus = null;
        if (!tog || !panel || !sel || !inp || !btn || !info || !form || !modal || !mText || !mCancel || !mOk) return;

        tog.addEventListener('click', function () {
            var open = panel.hidden;
            panel.hidden = !open;
            tog.setAttribute('aria-expanded', open ? 'true' : 'false');
            if (open) { panel.scrollIntoView({behavior: 'smooth', block: 'nearest'}); sel.focus(); }
        });

        function norm(s) { return (s || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/[^a-z0-9]+/g, ''); }
        function check() {
            var c = norm(sel.value), t = norm(inp.value);
            var ok = !!(c && t.length >= 3 && (c.indexOf(t) !== -1 || t.indexOf(c) !== -1));
            btn.disabled = !ok;
            if (!c) info.textContent = 'Pilih klub dulu.';
            else if (!ok) info.textContent = 'Ketik nama klub untuk membuka tombol hapus.';
            else info.textContent = sel.options[sel.selectedIndex].getAttribute('data-count') + ' laga ' + sel.value + ' akan dihapus permanen.';
        }
        sel.addEventListener('change', check);
        inp.addEventListener('input', check);

        function openModal() {
            var n = sel.options[sel.selectedIndex].getAttribute('data-count');
            var b = document.createElement('strong');
            b.textContent = n + ' laga ' + sel.value;
            mText.textContent = '';
            mText.appendChild(b);
            mText.appendChild(document.createTextNode(' akan dihapus permanen. Tindakan ini tidak bisa dibatalkan.'));
            lastFocus = document.activeElement;
            mOk.disabled = false;
            modal.hidden = false;
            document.body.style.overflow = 'hidden';
            mCancel.focus();
        }
        function closeModal() {
            modal.hidden = true;
            document.body.style.overflow = '';
            if (lastFocus && lastFocus.focus) lastFocus.focus();
        }
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            if (!sel.value || btn.disabled) return;
            openModal();
        });
        mCancel.addEventListener('click', closeModal);
        mOk.addEventListener('click', function () {
            mOk.disabled = true;
            form.submit(); // submit() tidak memicu event 'submit' lagi, jadi langsung terkirim
        });
        modal.addEventListener('click', function (e) { if (e.target.classList.contains('wpa-sheet__bg')) closeModal(); });
        document.addEventListener('keydown', function (e) {
            if (modal.hidden) return;
            if (e.key === 'Escape') { e.preventDefault(); closeModal(); }
            else if (e.key === 'Tab') {
                var first = mOk, last = mCancel; // urutan di sheet: Hapus lalu Batal
                if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
                else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
            }
        });
    });
    </script>
    <?php endif; ?>

    <div class="wpa-box">
        <div class="wpa-box__head">
            <h2 class="wpa-h2">Jadwal Pertandingan</h2>
            <div class="wpa-actions">
                <a href="/admin/football-import" class="wpa-btn wpa-btn--sm">Import File</a>
                <a href="/admin/football-match" class="wpa-btn wpa-btn--sm">Tambah Jadwal</a>
                <?php if ($has_any): ?><button type="button" class="wpa-btn wpa-btn--sm wpa-btn--del" id="clubDelToggle" aria-expanded="<?= $flash['err'] ? 'true' : 'false' ?>" aria-controls="clubDelPanel">Hapus per Klub</button><?php endif; ?>
            </div>
        </div>

        <?php if ($has_any): ?>
        <div class="wpa-box__body wpa-box__body--line" id="clubDelPanel"<?= $flash['err'] ? '' : ' hidden' ?>>
            <h3 class="wpa-h2">Hapus semua laga satu klub</h3>
            <p class="wpa-help" style="margin:2px 0 16px;">Pilih klub, lalu ketik namanya untuk konfirmasi. Semua laga klub itu (kandang dan tandang) dihapus permanen.</p>
            <form method="post" action="/admin/football#jadwal" id="clubDelForm">
                <input type="hidden" name="action" value="delete_club">
                <input type="hidden" name="csrf" value="<?= htmlspecialchars(generate_csrf_token()) ?>">
                <div class="wpa-row">
                    <div class="wpa-field">
                        <label class="wpa-label" for="clubDelSelect">Klub</label>
                        <select name="club" id="clubDelSelect" class="wpa-input" required>
                            <option value="">Pilih klub</option>
                            <?php foreach ($club_groups as $g): ?>
                            <option value="<?= htmlspecialchars($g['name']) ?>" data-count="<?= (int)$g['count'] ?>"><?= htmlspecialchars($g['name']) ?> (<?= (int)$g['count'] ?> laga)</option>
                            <?php endforeach; ?>
                        </select>
                        <p class="wpa-help">Jumlah laga tertulis di samping nama klub.</p>
                    </div>
                    <div class="wpa-field">
                        <label class="wpa-label" for="clubDelType">Ketik nama klub</label>
                        <input type="text" name="confirm_name" id="clubDelType" class="wpa-input" autocomplete="off" autocapitalize="off" placeholder="nama klub">
                        <p class="wpa-help">Boleh singkat, misal "persib".</p>
                    </div>
                </div>
                <div class="wpa-actions" style="align-items:center;">
                    <!-- Sengaja TANPA data-wpa-delete / href: atribut itu ditangkap handler global di wp.php dan membuat form tidak pernah terkirim -->
                    <button type="submit" id="clubDelBtn" class="wpa-btn wpa-btn--del" disabled>Hapus semua laga</button>
                    <span class="wpa-muted wpa-small" id="clubDelInfo" aria-live="polite">Pilih klub dulu.</span>
                </div>
            </form>
        </div>

        <!-- Kotak pencarian -->
        <form class="wpa-search" method="get" action="/admin/football" role="search">
            <?php if ($view !== 'all'): ?><input type="hidden" name="view" value="<?= htmlspecialchars($view) ?>"><?php endif; ?>
            <input type="search" name="q" value="<?= htmlspecialchars($q) ?>" placeholder="Cari tim, kompetisi, atau venue" aria-label="Cari pertandingan" enterkeyhint="search">
            <button type="submit" class="wpa-btn wpa-btn--primary wpa-btn--sm">Cari</button>
            <?php if ($q !== ''): ?><a href="<?= htmlspecialchars(football_url($view, '')) ?>" class="wpa-btn wpa-btn--sm">Reset</a><?php endif; ?>
        </form>

        <!-- Tab filter status -->
        <nav class="wpa-views" aria-label="Filter jadwal">
            <?php foreach (['all' => 'Semua', 'open' => 'Belum selesai', 'done' => 'Selesai'] as $k => $label): ?>
            <a href="<?= htmlspecialchars(football_url($k, $q)) ?>"<?= $view === $k ? ' aria-current="page"' : '' ?>><?= $label ?></a>
            <?php endforeach; ?>
        </nav>
        <?php endif; ?>

        <table class="wpa-table" id="matchTable">
            <thead>
                <tr>
                    <th>Pertandingan</th>
                    <th>Kompetisi &amp; Venue</th>
                    <th>Status / Waktu</th>
                </tr>
            </thead>
            <tbody>
                <?php if (count($matches) > 0): ?>
                    <?php foreach ($matches as $match): ?>
                    <?php $status = $match['_status']; ?>
                    <tr>
                        <td>
                            <a class="wpa-title" href="/admin/football-match?id=<?= (int)$match['id'] ?>"><?= htmlspecialchars($match['home_team']) ?><span class="wpa-vs">vs</span><?= htmlspecialchars($match['away_team']) ?></a>
                            <div class="wpa-ra">
                                <a href="/admin/football-match?id=<?= (int)$match['id'] ?>">Edit</a>
                                <a href="/admin/football?delete_match=<?= (int)$match['id'] ?>" class="wpa-del"
                                   data-wpa-delete data-type="jadwal laga"
                                   data-title="<?= htmlspecialchars($match['home_team'] . ' vs ' . $match['away_team'], ENT_QUOTES) ?>">Hapus</a>
                            </div>
                        </td>
                        <td data-label="Kompetisi">
                            <div style="font-weight:600;"><?= htmlspecialchars($match['competition']) ?></div>
                            <div class="wpa-muted wpa-small"><?= htmlspecialchars($match['venue']) ?></div>
                        </td>
                        <td data-label="Status">
                            <span class="wpa-badge <?= $status['class'] ?>"><?= $status['text'] ?></span>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php elseif ($has_any): ?>
                    <tr>
                        <td colspan="3" class="wpa-empty">Tidak ada laga yang cocok dengan filter atau kata pencarian.</td>
                    </tr>
                <?php else: ?>
                    <tr>
                        <td colspan="3" class="wpa-empty">
                            Belum ada jadwal.<br>
                            <a href="/admin/football-match" class="wpa-btn wpa-btn--primary">Tambah jadwal pertama</a>
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    </div>

</div>

<script>
(function () {
    var tabs = document.querySelectorAll('.wpa-tab');
    var panels = document.querySelectorAll('.wpa-panel');
    var key = 'adminTab:' + location.pathname;
    function save(t) { try { sessionStorage.setItem(key, t); } catch (e) {} }
    function load() { try { return sessionStorage.getItem(key) || ''; } catch (e) { return ''; } }
    function show(t) {
        tabs.forEach(function (b) { b.classList.toggle('is-active', b.getAttribute('data-tab') === t); });
        panels.forEach(function (p) { p.classList.toggle('is-active', p.id === 'panel-' + t); });
    }
    tabs.forEach(function (b) {
        b.addEventListener('click', function () {
            var t = b.getAttribute('data-tab');
            show(t);
            save(t);
            if (history.replaceState) history.replaceState(null, '', '#' + t);
        });
    });
    // Prioritas: hash URL > tab terakhir yang dibuka (mis. setelah selesai edit) > default dari server
    var h = location.hash.replace('#', '');
    if (!(h && document.getElementById('panel-' + h))) {
        h = load();
    }
    if (h && document.getElementById('panel-' + h)) { show(h); save(h); }
})();
</script>

<?php require_once 'includes/footer.php'; ?>