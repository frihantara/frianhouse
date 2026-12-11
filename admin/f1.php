<?php
require_once '../config/database.php';
require_once '../includes/functions.php';
require_login();

date_default_timezone_set('Asia/Jakarta');

if (isset($_GET['delete_race'])) {
    $stmt = $pdo->prepare("DELETE FROM f1_races WHERE id = ?");
    $stmt->execute([$_GET['delete_race']]);
    header("Location: /admin/f1#kalender"); exit;
}

// ===== HAPUS SEMUA BALAPAN =====
// Dipicu dari popup konfirmasi (tombol "Hapus Semua"). Dilindungi token CSRF, hasilnya ditampilkan lewat flash.
$flash = ['ok' => '', 'err' => ''];
if (!empty($_SESSION['f1_flash'])) {
    $flash = array_merge($flash, $_SESSION['f1_flash']);
    unset($_SESSION['f1_flash']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_all_races') {
    $res = ['ok' => '', 'err' => ''];
    if (!verify_csrf_token($_POST['csrf'] ?? '')) {
        $res['err'] = 'Sesi tidak valid. Muat ulang halaman lalu coba lagi.';
    } else {
        try {
            $n = (int)$pdo->query("SELECT COUNT(*) FROM f1_races")->fetchColumn();
            $pdo->beginTransaction();
            $pdo->exec("DELETE FROM f1_races");
            $pdo->commit();
            $res['ok'] = $n . ' balapan dihapus.';
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $res['err'] = 'Gagal menghapus: ' . $e->getMessage();
        }
    }
    $_SESSION['f1_flash'] = $res;
    header("Location: /admin/f1#kalender"); exit;
}

// Auto-seed Driver F1 Favorit
$check_drivers = $pdo->query("SELECT COUNT(*) FROM f1_drivers");
if ($check_drivers->fetchColumn() == 0) {
    $pdo->query("INSERT INTO f1_drivers (id, name, number, team, nationality, bio) VALUES
        (1, 'Max Verstappen', 1, 'Red Bull Racing', 'Dutch', 'Juara Dunia bertahan yang dominan di era modern.'),
        (2, 'Lewis Hamilton', 44, 'Scuderia Ferrari', 'British', 'Pembalap F1 paling sukses secara statistik, kini berseragam merah.')");
}

$drivers = $pdo->query("SELECT * FROM f1_drivers LIMIT 2")->fetchAll();

// Warna driver: pakai kolom "color" kalau diisi, kalau kosong tebak dari nama tim
// (peta yang sama dengan halaman publik index.php & f1/index.php)
function f1_driver_color(array $d) {
    $c = trim((string)($d['color'] ?? ''));
    if (preg_match('/^#[0-9a-fA-F]{3,8}$/', $c)) return $c;
    $map = [
        'red bull' => '#1e41ff', 'manor' => '#d4161c', 'ferrari' => '#dc0000', 'mercedes' => '#00a19c',
        'mclaren' => '#ff8000', 'aston martin' => '#006f62', 'alpine' => '#0090ff', 'williams' => '#005aff',
        'haas' => '#b6babd', 'sauber' => '#52e252', 'racing bulls' => '#6692ff', 'cadillac' => '#8a8d8f',
    ];
    $n = strtolower((string)($d['team'] ?? ''));
    foreach ($map as $k => $hex) {
        if ($n !== '' && strpos($n, $k) !== false) return $hex;
    }
    return '#ff3300';
}

// ===== PENCARIAN (diproses di SQL): ?q=kata =====
$q = trim((string)($_GET['q'] ?? ''));

$where = [];
$params = [];
if ($q !== '') {
    $where[] = "(grand_prix LIKE ? OR circuit LIKE ? OR country LIKE ?)";
    $like = '%' . addcslashes($q, '%_\\') . '%';
    array_push($params, $like, $like, $like);
}
// Diurutkan berdasarkan puncak acara (Main Race)
$sql = "SELECT * FROM f1_races"
     . ($where ? " WHERE " . implode(" AND ", $where) : "")
     . " ORDER BY race_time ASC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$races = $stmt->fetchAll();

// Apakah ada race sama sekali (untuk menentukan tampilan kosong)
$race_total = (int)$pdo->query("SELECT COUNT(*) FROM f1_races")->fetchColumn();
$has_any = $race_total > 0;

// Bikin URL filter yang tetap membawa kata pencarian
function f1_url($view, $q) {
    $args = [];
    if ($view !== 'all') $args['view'] = $view;
    if ($q !== '') $args['q'] = $q;
    return '/admin/f1' . ($args ? '?' . http_build_query($args) : '') . '#kalender';
}

// FUNGSI CERDAS: Melacak sesi F1 berdasarkan waktu aktual (Versi Dashboard Admin)
// Mendukung weekend normal (FP1, FP2, FP3, Quali, Race)
// dan weekend sprint (FP1, Sprint Quali, Sprint, Quali, Race)
// Mengembalikan teks, kelas badge (style ada di includes/wp.php), dan grup filter ('open' / 'done')
function getSmartF1WeekendStatusAdmin($race) {
    $now = time();
    $today = date('Y-m-d', $now);

    if (!empty($race['is_sprint'])) {
        $defs = [
            ['name' => 'FP1',               'key' => 'fp1_time',          'duration' => 3600],
            ['name' => 'Sprint Qualifying', 'key' => 'sprint_quali_time', 'duration' => 3000],
            ['name' => 'Sprint',            'key' => 'sprint_time',       'duration' => 2400],
            ['name' => 'Qualifying',        'key' => 'quali_time',        'duration' => 3600],
            ['name' => 'Race',              'key' => 'race_time',         'duration' => 9000],
        ];
    } else {
        $defs = [
            ['name' => 'FP1',        'key' => 'fp1_time',   'duration' => 3600],
            ['name' => 'FP2',        'key' => 'fp2_time',   'duration' => 3600],
            ['name' => 'FP3',        'key' => 'fp3_time',   'duration' => 3600],
            ['name' => 'Qualifying', 'key' => 'quali_time', 'duration' => 3600],
            ['name' => 'Race',       'key' => 'race_time',  'duration' => 9000],
        ];
    }

    // Ambil hanya sesi yang waktunya terisi, lalu urutkan berdasarkan waktu
    $sessions = [];
    foreach ($defs as $d) {
        if (empty($race[$d['key']])) continue;
        $t = strtotime($race[$d['key']]);
        if (!$t) continue;
        $sessions[] = ['name' => $d['name'], 'time' => $t, 'duration' => $d['duration']];
    }
    usort($sessions, function ($a, $b) { return $a['time'] <=> $b['time']; });

    foreach ($sessions as $s) {
        $end_time = $s['time'] + $s['duration'];
        $session_date = date('Y-m-d', $s['time']);

        // SESI SEDANG BERLANGSUNG (LIVE)
        if ($now >= $s['time'] && $now <= $end_time) {
            return ['text' => 'LIVE: ' . $s['name'], 'class' => 'wpa-badge--live', 'group' => 'open'];
        }

        // SESI SELANJUTNYA (UPCOMING)
        if ($now < $s['time']) {
            if ($session_date === $today) {
                return ['text' => 'NEXT: ' . $s['name'] . ' (Hari Ini, ' . date('H:i', $s['time']) . ')', 'class' => 'wpa-badge--today', 'group' => 'open'];
            } else {
                return ['text' => 'NEXT: ' . $s['name'] . ' (' . date('d M, H:i', $s['time']) . ')', 'class' => '', 'group' => 'open'];
            }
        }
    }

    // WEEKEND SELESAI
    return ['text' => 'WEEKEND SELESAI', 'class' => 'wpa-badge--done', 'group' => 'done'];
}

foreach ($races as $i => $r) {
    $races[$i]['_status'] = getSmartF1WeekendStatusAdmin($r);
}

// Filter status (diproses di PHP): ?view=all | open | done
$view = $_GET['view'] ?? 'all';
if (!in_array($view, ['all', 'open', 'done'], true)) $view = 'all';
if ($view !== 'all') {
    $races = array_values(array_filter($races, function ($r) use ($view) {
        return $r['_status']['group'] === $view;
    }));
}

// Tab aktif default: Kalender kalau sedang cari/filter/ada pesan, selain itu Drivers (hash URL menimpa lewat JS)
$active = ($q !== '' || $view !== 'all' || $flash['ok'] !== '' || $flash['err'] !== '') ? 'kalender' : 'drivers';

require_once 'includes/header.php';
require_once 'includes/wp.php';
?>


<div class="wpa">

    <div class="wpa-head">
        <h1 class="wpa-h1">Formula 1</h1>
        <p class="wpa-sub">Pembalap grid yang Anda dukung musim ini.</p>
    </div>

    <div class="wpa-tabs">
        <button type="button" class="wpa-tab <?= $active === 'drivers' ? 'is-active' : '' ?>" data-tab="drivers">F1 Drivers</button>
        <button type="button" class="wpa-tab <?= $active === 'kalender' ? 'is-active' : '' ?>" data-tab="kalender">Kalender Balap</button>
    </div>

    <!-- Bagian F1 Drivers -->
    <div class="wpa-panel <?= $active === 'drivers' ? 'is-active' : '' ?>" id="panel-drivers">
    <div class="wpa-box">
        <div class="wpa-box__head"><h2 class="wpa-h2">F1 Drivers</h2></div>
        <div class="wpa-grid">
            <?php foreach ($drivers as $driver): ?>
            <div class="wpa-tile">
                <span class="wpa-tile__band" style="background-color: <?= htmlspecialchars(f1_driver_color($driver)) ?>;"></span>
                <?php $photo_src = $driver['photo'] ? (filter_var($driver['photo'], FILTER_VALIDATE_URL) ? $driver['photo'] : '../assets/uploads/' . $driver['photo']) : 'https://placehold.co/100x100?text=Driver'; ?>
                <img src="<?= htmlspecialchars($photo_src) ?>" alt="<?= htmlspecialchars($driver['name']) ?>" class="wpa-tile__img wpa-tile__img--photo" width="64" height="64" loading="lazy">
                <div class="wpa-tile__info">
                    <h3 class="wpa-tile__name"><span class="wpa-pill">#<?= htmlspecialchars($driver['number']) ?></span><?= htmlspecialchars($driver['name']) ?></h3>
                    <p class="wpa-tile__meta"><?= htmlspecialchars($driver['team']) ?> (<?= htmlspecialchars($driver['nationality']) ?>)</p>
                    <p class="wpa-tile__desc"><?= htmlspecialchars($driver['bio']) ?></p>
                    <div class="wpa-ra"><a href="/admin/f1-driver?id=<?= (int)$driver['id'] ?>">Edit</a></div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    </div>

    <!-- Bagian Jadwal Balapan -->
    <div class="wpa-panel <?= $active === 'kalender' ? 'is-active' : '' ?>" id="panel-kalender">
    <?php if ($flash['ok']): ?><div class="wpa-flash" role="status"><?= htmlspecialchars($flash['ok']) ?></div><?php endif; ?>
    <?php if ($flash['err']): ?><div class="wpa-flash wpa-flash--err" role="alert"><?= htmlspecialchars($flash['err']) ?></div><?php endif; ?>

    <?php if ($has_any): ?>
    <!-- Form tersembunyi: dikirim setelah "Hapus" di popup diklik. Sengaja TANPA data-wpa-delete / href supaya tidak ditangkap handler global wp.php -->
    <form method="post" action="/admin/f1#kalender" id="raceDelAllForm" hidden>
        <input type="hidden" name="action" value="delete_all_races">
        <input type="hidden" name="csrf" value="<?= htmlspecialchars(generate_csrf_token()) ?>">
    </form>

    <!-- Konfirmasi: pakai sheet yang sama dengan popup hapus global (gaya di wp.php) -->
    <div class="wpa-sheet" id="raceDelModal" hidden>
        <div class="wpa-sheet__bg"></div>
        <div class="wpa-sheet__panel" role="alertdialog" aria-modal="true" aria-labelledby="raceDelModalTitle">
            <h2 id="raceDelModalTitle">Hapus semua balapan?</h2>
            <p><strong><?= (int)$race_total ?> balapan</strong> akan dihapus permanen. Tindakan ini tidak bisa dibatalkan.</p>
            <button type="button" class="wpa-btn wpa-btn--danger wpa-btn--block" id="raceDelModalOk">Hapus</button>
            <button type="button" class="wpa-btn wpa-btn--block" id="raceDelModalCancel">Batal</button>
        </div>
    </div>

    <script>
    document.addEventListener('DOMContentLoaded', function () {
        var openBtn = document.getElementById('raceDelAllBtn'),
            form = document.getElementById('raceDelAllForm'),
            modal = document.getElementById('raceDelModal'),
            mCancel = document.getElementById('raceDelModalCancel'),
            mOk = document.getElementById('raceDelModalOk'),
            lastFocus = null;
        if (!openBtn || !form || !modal || !mCancel || !mOk) return;

        function openModal() {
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
        openBtn.addEventListener('click', openModal);
        mCancel.addEventListener('click', closeModal);
        mOk.addEventListener('click', function () {
            mOk.disabled = true;
            form.submit();
        });
        modal.addEventListener('click', function (e) { if (e.target.classList.contains('wpa-sheet__bg')) closeModal(); });
        document.addEventListener('keydown', function (e) {
            if (modal.hidden) return;
            if (e.key === 'Escape') { e.preventDefault(); closeModal(); }
            else if (e.key === 'Tab') {
                // urutan di sheet: Hapus lalu Batal
                if (e.shiftKey && document.activeElement === mOk) { e.preventDefault(); mCancel.focus(); }
                else if (!e.shiftKey && document.activeElement === mCancel) { e.preventDefault(); mOk.focus(); }
            }
        });
    });
    </script>
    <?php endif; ?>

    <div class="wpa-box">
        <div class="wpa-box__head">
            <h2 class="wpa-h2">Kalender Balap</h2>
            <div class="wpa-actions">
                <a href="/admin/f1-import" class="wpa-btn wpa-btn--sm">Import File</a>
                <a href="/admin/f1-race" class="wpa-btn wpa-btn--sm">Tambah Jadwal</a>
                <?php if ($has_any): ?><button type="button" class="wpa-btn wpa-btn--sm wpa-btn--del" id="raceDelAllBtn" aria-haspopup="dialog">Hapus Semua</button><?php endif; ?>
            </div>
        </div>

        <?php if ($has_any): ?>
        <!-- Kotak pencarian -->
        <form class="wpa-search" method="get" action="/admin/f1" role="search">
            <?php if ($view !== 'all'): ?><input type="hidden" name="view" value="<?= htmlspecialchars($view) ?>"><?php endif; ?>
            <input type="search" name="q" value="<?= htmlspecialchars($q) ?>" placeholder="Cari Grand Prix, sirkuit, atau negara" aria-label="Cari balapan" enterkeyhint="search">
            <button type="submit" class="wpa-btn wpa-btn--primary wpa-btn--sm">Cari</button>
            <?php if ($q !== ''): ?><a href="<?= htmlspecialchars(f1_url($view, '')) ?>" class="wpa-btn wpa-btn--sm">Reset</a><?php endif; ?>
        </form>

        <!-- Tab filter status -->
        <nav class="wpa-views" aria-label="Filter kalender">
            <?php foreach (['all' => 'Semua', 'open' => 'Belum selesai', 'done' => 'Selesai'] as $k => $label): ?>
            <a href="<?= htmlspecialchars(f1_url($k, $q)) ?>"<?= $view === $k ? ' aria-current="page"' : '' ?>><?= $label ?></a>
            <?php endforeach; ?>
        </nav>
        <?php endif; ?>

        <table class="wpa-table" id="raceTable">
            <thead>
                <tr>
                    <th>Grand Prix</th>
                    <th>Sirkuit</th>
                    <th>Status / Sesi Berikutnya</th>
                </tr>
            </thead>
            <tbody>
                <?php if (count($races) > 0): ?>
                    <?php foreach ($races as $race): ?>
                    <?php $status = $race['_status']; ?>
                    <tr>
                        <td>
                            <a class="wpa-title" href="/admin/f1-race?id=<?= (int)$race['id'] ?>"><?= htmlspecialchars($race['grand_prix']) ?></a><?php if (!empty($race['is_sprint'])): ?><span class="wpa-tag">Sprint</span><?php endif; ?>
                            <div class="wpa-muted wpa-small"><?= htmlspecialchars($race['country']) ?></div>
                            <div class="wpa-ra">
                                <a href="/admin/f1-race?id=<?= (int)$race['id'] ?>">Edit</a>
                                <a href="/admin/f1?delete_race=<?= (int)$race['id'] ?>" class="wpa-del"
                                   data-wpa-delete data-type="balapan"
                                   data-title="<?= htmlspecialchars($race['grand_prix'], ENT_QUOTES) ?>">Hapus</a>
                            </div>
                        </td>
                        <td data-label="Sirkuit" class="wpa-muted"><?= htmlspecialchars($race['circuit']) ?></td>
                        <td data-label="Status">
                            <span class="wpa-badge <?= $status['class'] ?>"><?= htmlspecialchars($status['text']) ?></span>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php elseif ($has_any): ?>
                    <tr>
                        <td colspan="3" class="wpa-empty">Tidak ada balapan yang cocok dengan filter atau kata pencarian.</td>
                    </tr>
                <?php else: ?>
                    <tr>
                        <td colspan="3" class="wpa-empty">
                            Belum ada jadwal kalender.<br>
                            <a href="/admin/f1-import" class="wpa-btn wpa-btn--primary">Import jadwal</a>
                            <a href="/admin/f1-race" class="wpa-btn">Tambah manual</a>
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