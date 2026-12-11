<?php
require_once '../config/database.php';
require_once '../includes/functions.php';
require_login();

function mue($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
$csrf = generate_csrf_token();

$flash = ['ok' => '', 'err' => ''];
if (!empty($_SESSION['mu_flash'])) { $flash = array_merge($flash, $_SESSION['mu_flash']); unset($_SESSION['mu_flash']); }

// Section: [judul, label tombol, label kecil]
$sections = [
    'song'   => ['Lagu Favorit',   'Lagu',   'lagu'],
    'artist' => ['Artis Favorit',  'Artis',  'artis'],
    'album'  => ['Album Favorit',  'Album',  'album'],
];

// Hapus (dipanggil popup konfirmasi global wp.php lewat link ber-token)
if (isset($_GET['delete'])) {
    $back = '';
    if (verify_csrf_token($_GET['csrf'] ?? '')) {
        $tq = $pdo->prepare("SELECT type FROM music_favorites WHERE id = ?");
        $tq->execute([(int)$_GET['delete']]);
        $tt = $tq->fetchColumn();
        if (isset($sections[$tt])) { $back = '#' . $tt; }
        $pdo->prepare("DELETE FROM music_favorites WHERE id = ?")->execute([(int)$_GET['delete']]);
        $_SESSION['mu_flash'] = ['ok' => 'Berhasil dihapus.'];
    } else {
        $_SESSION['mu_flash'] = ['err' => 'Sesi tidak valid. Muat ulang halaman lalu coba lagi.'];
    }
    header('Location: music.php' . $back); exit;
}

$queries = [];
foreach ($sections as $type => $sec) { $queries[$type] = trim((string)($_GET['q_' . $type] ?? '')); }
$active = 'song';
foreach ($queries as $t => $qval) { if ($qval !== '') { $active = $t; break; } }

$data = ['song' => [], 'artist' => [], 'album' => []];
foreach ($pdo->query("SELECT * FROM music_favorites ORDER BY rank_no ASC, id ASC")->fetchAll() as $r) {
    $t = $r['type'];
    if (!isset($sections[$t])) continue;
    $q = $queries[$t];
    if ($q !== '') {
        $hay = $r['title'] . ' ' . $r['artist'] . ' ' . $r['album'] . ' ' . $r['note'];
        if (mb_stripos($hay, $q) === false) continue;
    }
    $data[$t][] = $r;
}

function mu_sec_url($target, $new_q = '') {
    global $queries;
    $args = [];
    foreach ($queries as $t => $qval) {
        $val = ($t === $target) ? $new_q : $qval;
        if ($val !== '') $args['q_' . $t] = $val;
    }
    return 'music.php' . ($args ? '?' . http_build_query($args) : '') . '#' . $target;
}

require_once 'includes/header.php';
require_once 'includes/wp.php';
?>


<div class="wpa">

    <div class="wpa-head">
        <h1 class="wpa-h1">Musik</h1>
        <p class="wpa-sub">Lagu, artis, dan album favorit yang tampil di halaman Musik.</p>
    </div>

    <?php if ($flash['ok']): ?><div class="wpa-flash" role="status"><?= mue($flash['ok']) ?></div><?php endif; ?>
    <?php if ($flash['err']): ?><div class="wpa-flash wpa-flash--err" role="alert"><?= mue($flash['err']) ?></div><?php endif; ?>

    <div class="wpa-tabs">
        <?php foreach ($sections as $type => $sec): ?>
            <button type="button" class="wpa-tab <?= $active === $type ? 'is-active' : '' ?>" data-tab="<?= mue($type) ?>"><?= mue($sec[0]) ?></button>
        <?php endforeach; ?>
    </div>

    <?php foreach ($sections as $type => $sec):
        $items = $data[$type];
        $q_sec = $queries[$type];
    ?>
    <div class="wpa-panel <?= $active === $type ? 'is-active' : '' ?>" id="panel-<?= mue($type) ?>">
    <div class="wpa-box">
        <div class="wpa-box__head">
            <h2 class="wpa-h2"><?= mue($sec[0]) ?></h2>
            <a href="music-edit.php?type=<?= mue($type) ?>" class="wpa-btn wpa-btn--sm">Tambah <?= mue($sec[1]) ?></a>
        </div>

        <form class="wpa-search" method="get" action="music.php#<?= mue($type) ?>" role="search">
            <?php foreach ($queries as $other_type => $other_q): ?>
                <?php if ($other_type !== $type && $other_q !== ''): ?>
                    <input type="hidden" name="q_<?= mue($other_type) ?>" value="<?= mue($other_q) ?>">
                <?php endif; ?>
            <?php endforeach; ?>
            <input type="search" name="q_<?= mue($type) ?>" value="<?= mue($q_sec) ?>" placeholder="Cari <?= mue($sec[2]) ?>..." aria-label="Cari <?= mue($sec[1]) ?>" enterkeyhint="search">
            <button type="submit" class="wpa-btn wpa-btn--primary wpa-btn--sm">Cari</button>
            <?php if ($q_sec !== ''): ?>
                <a href="<?= mue(mu_sec_url($type, '')) ?>" class="wpa-btn wpa-btn--sm">Reset</a>
            <?php endif; ?>
        </form>

        <?php if ($items): ?>
        <div class="wpa-grid">
            <?php foreach ($items as $it):
                $rank = (int)$it['rank_no'];
                $photo = $it['image_url'] !== '' ? $it['image_url'] : 'https://placehold.co/100x100?text=' . rawurlencode($sec[1]);
                $meta = array_filter([$type === 'artist' ? $it['genre'] : $it['artist'], $it['year']]);
            ?>
            <div class="wpa-tile">
                <span class="wpa-tile__band" style="background-color: <?= $rank <= 3 ? '#ff3300' : 'var(--w-soft)' ?>;"></span>
                <img src="<?= mue($photo) ?>" alt="<?= mue($it['title']) ?>" class="wpa-tile__img wpa-tile__img--photo" width="64" height="64" loading="lazy" referrerpolicy="no-referrer">
                <div class="wpa-tile__info">
                    <h3 class="wpa-tile__name"><span class="wpa-pill">#<?= $rank ?></span><?= mue($it['title']) ?></h3>
                    <?php if ($meta): ?><p class="wpa-tile__meta"><?= mue(implode(' · ', $meta)) ?></p><?php endif; ?>
                    <div class="wpa-ra">
                        <a href="music-edit.php?id=<?= (int)$it['id'] ?>">Edit</a>
                        <a href="music.php?delete=<?= (int)$it['id'] ?>&amp;csrf=<?= mue($csrf) ?>" class="wpa-del"
                           data-wpa-delete data-type="<?= mue($sec[2]) ?>"
                           data-title="<?= mue($it['title']) ?>">Hapus</a>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php elseif ($q_sec !== ''): ?>
            <p class="wpa-empty">Tidak ada <?= mue($sec[2]) ?> yang cocok dengan kata pencarian.</p>
        <?php else: ?>
            <p class="wpa-empty">Belum ada data.<br><a href="music-edit.php?type=<?= mue($type) ?>" class="wpa-btn wpa-btn--primary">Tambah <?= mue($sec[1]) ?></a></p>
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
            show(t); save(t);
            if (history.replaceState) history.replaceState(null, '', '#' + t);
        });
    });
    var h = location.hash.replace('#', '');
    if (!(h && document.getElementById('panel-' + h))) h = load();
    if (h && document.getElementById('panel-' + h)) { show(h); save(h); }
})();
</script>

<?php require_once 'includes/footer.php'; ?>
