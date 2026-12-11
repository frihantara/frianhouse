<?php
require_once '../config/database.php';
require_once '../includes/functions.php';
require_login();

function ffe($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function ff_url_ok($u) { return $u === '' || (bool)preg_match('~^https?://~i', $u); }
$csrf = generate_csrf_token();

$flash = ['ok' => '', 'err' => ''];
if (!empty($_SESSION['ff_flash'])) { $flash = array_merge($flash, $_SESSION['ff_flash']); unset($_SESSION['ff_flash']); }

// Hapus dari tile (dipanggil popup konfirmasi global wp.php lewat link ber-token)
if (isset($_GET['delete'])) {
    $back = '';
    if (verify_csrf_token($_GET['csrf'] ?? '')) {
        $tq = $pdo->prepare("SELECT type FROM film_favorites WHERE id = ?");
        $tq->execute([(int)$_GET['delete']]);
        $tt = $tq->fetchColumn();
        if (in_array($tt, ['film', 'series', 'actor'], true)) { $back = '#' . $tt; }
        $pdo->prepare("DELETE FROM film_favorites WHERE id = ?")->execute([(int)$_GET['delete']]);
        $_SESSION['ff_flash'] = ['ok' => 'Berhasil dihapus.'];
    } else {
        $_SESSION['ff_flash'] = ['err' => 'Sesi tidak valid. Muat ulang halaman lalu coba lagi.'];
    }
    header('Location: /admin/film' . $back); exit;
}

// Daftar section
$sections = [
    'film'   => ['Film Favorit',   'film-edit.php', 'film-edit.php', 'Film'],
    'series' => ['Series Favorit', 'film-edit.php', 'film-edit.php', 'Series'],
    'actor'  => ['Aktor Favorit',  'film-edit.php', 'film-edit.php', 'Aktor'],
];

// Parameter pencarian per section (?q_film=..., ?q_series=..., ?q_actor=...)
$queries = [];
foreach ($sections as $type => $sec) {
    $queries[$type] = trim((string)($_GET['q_' . $type] ?? ''));
}

// Tab aktif default: section yang sedang dicari, kalau tidak ada = film (hash URL menimpa lewat JS)
$active = 'film';
foreach ($queries as $t => $qval) { if ($qval !== '') { $active = $t; break; } }

// Ambil semua data favorit sekali jalan
$sql = "SELECT * FROM film_favorites ORDER BY rank_no ASC, id ASC";
$st = $pdo->query($sql);
$data = ['film' => [], 'series' => [], 'actor' => []];

foreach ($st->fetchAll() as $r) {
    $t = $r['type'];
    if (!isset($sections[$t])) continue;

    // Filter pencarian per section
    $q_sec = $queries[$t];
    if ($q_sec !== '') {
        $match_title = mb_stripos($r['title'], $q_sec) !== false;
        $match_note  = mb_stripos($r['note'] ?? '', $q_sec) !== false;
        if (!$match_title && !$match_note) {
            continue;
        }
    }
    $data[$t][] = $r;
}

// Helper untuk reset pencarian section tertentu dengan tetap mempertahankan pencarian section lain
function build_sec_url($target_type, $new_q = '') {
    global $queries;
    $args = [];
    foreach ($queries as $t => $qval) {
        $val = ($t === $target_type) ? $new_q : $qval;
        if ($val !== '') {
            $args['q_' . $t] = $val;
        }
    }
    return '/admin/film' . ($args ? '?' . http_build_query($args) : '') . '#' . $target_type;
}

require_once 'includes/header.php';
require_once 'includes/wp.php';
?>


<div class="wpa">

    <div class="wpa-head">
        <h1 class="wpa-h1">Film</h1>
        <p class="wpa-sub">Film, series, dan aktor favorit yang tampil di halaman Film.</p>
    </div>

    <?php if ($flash['ok']): ?><div class="wpa-flash" role="status"><?= ffe($flash['ok']) ?></div><?php endif; ?>
    <?php if ($flash['err']): ?><div class="wpa-flash wpa-flash--err" role="alert"><?= ffe($flash['err']) ?></div><?php endif; ?>

    <div class="wpa-tabs">
        <?php foreach ($sections as $type => $sec): ?>
            <button type="button" class="wpa-tab <?= $active === $type ? 'is-active' : '' ?>" data-tab="<?= ffe($type) ?>"><?= ffe($sec[0]) ?></button>
        <?php endforeach; ?>
    </div>

    <?php foreach ($sections as $type => $sec):
        $items = $data[$type];
        $q_sec = $queries[$type];
    ?>
    <div class="wpa-panel <?= $active === $type ? 'is-active' : '' ?>" id="panel-<?= ffe($type) ?>">
    <div class="wpa-box">
        <div class="wpa-box__head">
            <h2 class="wpa-h2"><?= ffe($sec[0]) ?></h2>
            <a href="film-edit.php?type=<?= ffe($type) ?>" class="wpa-btn wpa-btn--sm">Tambah <?= ffe($sec[3]) ?></a>
        </div>

        <!-- Form pencarian spesifik per section -->
        <form class="wpa-search" method="get" action="/admin/film#<?= ffe($type) ?>" role="search">
            <?php foreach ($queries as $other_type => $other_q): ?>
                <?php if ($other_type !== $type && $other_q !== ''): ?>
                    <input type="hidden" name="q_<?= ffe($other_type) ?>" value="<?= ffe($other_q) ?>">
                <?php endif; ?>
            <?php endforeach; ?>
            <input type="search" name="q_<?= ffe($type) ?>" value="<?= ffe($q_sec) ?>" placeholder="Cari <?= ffe(strtolower($sec[3])) ?>..." aria-label="Cari <?= ffe($sec[3]) ?>" enterkeyhint="search">
            <button type="submit" class="wpa-btn wpa-btn--primary wpa-btn--sm">Cari</button>
            <?php if ($q_sec !== ''): ?>
                <a href="<?= ffe(build_sec_url($type, '')) ?>" class="wpa-btn wpa-btn--sm">Reset</a>
            <?php endif; ?>
        </form>

        <?php if ($items): ?>
        <div class="wpa-grid">
            <?php foreach ($items as $it):
                $rank = (int)$it['rank_no'];
                $photo = $it['image_url'] !== '' ? $it['image_url'] : 'https://placehold.co/100x100?text=' . rawurlencode($sec[3]);
            ?>
            <div class="wpa-tile">
                <span class="wpa-tile__band" style="background-color: <?= $rank <= 3 ? '#ff3300' : 'var(--w-soft)' ?>;"></span>
                <img src="<?= ffe($photo) ?>" alt="<?= ffe($it['title']) ?>" class="wpa-tile__img wpa-tile__img--photo" width="64" height="64" loading="lazy" referrerpolicy="no-referrer">
                <div class="wpa-tile__info">
                    <h3 class="wpa-tile__name"><span class="wpa-pill">#<?= $rank ?></span><?= ffe($it['title']) ?></h3>
                    <?php if ($it['note'] !== ''): ?><p class="wpa-tile__meta"><?= ffe($it['note']) ?></p><?php endif; ?>
                    <div class="wpa-ra">
                        <a href="film-edit.php?id=<?= (int)$it['id'] ?>">Edit</a>
                        <a href="/admin/film?delete=<?= (int)$it['id'] ?>&amp;csrf=<?= ffe($csrf) ?>" class="wpa-del"
                           data-wpa-delete data-type="<?= ffe(strtolower($sec[3])) ?>"
                           data-title="<?= ffe($it['title']) ?>">Hapus</a>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php elseif ($q_sec !== ''): ?>
            <p class="wpa-empty">Tidak ada <?= ffe(strtolower($sec[3])) ?> yang cocok dengan kata pencarian.</p>
        <?php else: ?>
            <p class="wpa-empty">Belum ada data.<br><a href="film-edit.php?type=<?= ffe($type) ?>" class="wpa-btn wpa-btn--primary">Tambah <?= ffe($sec[3]) ?></a></p>
        <?php endif; ?>
    </div>
    </div>
    <?php endforeach; ?>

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