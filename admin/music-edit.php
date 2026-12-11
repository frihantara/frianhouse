<?php
// Tambah & edit lagu / artis / album.
// Tambah: music-edit.php?type=song|artist|album   Edit: music-edit.php?id=123
require_once '../config/database.php';
require_once '../includes/functions.php';
require_login();
require_once 'includes/music-lib.php';
$csrf = generate_csrf_token();

$TYPES = ['song' => 'Lagu', 'artist' => 'Artis', 'album' => 'Album'];
$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$row = null;
if ($id > 0) {
    $q = $pdo->prepare("SELECT * FROM music_favorites WHERE id = ?");
    $q->execute([$id]);
    $row = $q->fetch();
    if (!$row) { header('Location: music.php'); exit; }
}
$type = $row ? $row['type'] : (string)($_GET['type'] ?? $_POST['type'] ?? 'song');
if (!isset($TYPES[$type])) $type = 'song';
$LABEL = $TYPES[$type];

$cols = ['title', 'artist', 'album', 'year', 'genre', 'country', 'image_url', 'apple_url', 'preview_url', 'note', 'description'];
$v = array_fill_keys($cols, '');
$v['rank_no'] = '';
if ($row) {
    foreach ($cols as $c) { $v[$c] = (string)$row[$c]; }
    $v['rank_no'] = (string)$row['rank_no'];
}

$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($cols as $c) { $v[$c] = trim((string)($_POST[$c] ?? '')); }
    $v['rank_no'] = trim((string)($_POST['rank_no'] ?? ''));

    if (!verify_csrf_token($_POST['csrf'] ?? '')) {
        $err = 'Sesi tidak valid. Muat ulang halaman lalu coba lagi.';
    } elseif ($v['title'] === '') {
        $err = 'Nama wajib diisi.';
    } elseif (!mu_url_ok($v['image_url']) || !mu_url_ok($v['apple_url']) || !mu_url_ok($v['preview_url'])) {
        $err = 'Semua link harus diawali http:// atau https://';
    } else {
        $rank = (int)$v['rank_no'];
        if ($rank < 1) {
            if ($row) { $rank = (int)$row['rank_no']; }
            else {
                $q = $pdo->prepare("SELECT COALESCE(MAX(rank_no),0)+1 FROM music_favorites WHERE type = ?");
                $q->execute([$type]); $rank = (int)$q->fetchColumn();
            }
        }
        $vals = [
            mb_substr($v['title'], 0, 200), mb_substr($v['artist'], 0, 200), mb_substr($v['album'], 0, 200),
            mb_substr($v['year'], 0, 50), mb_substr($v['genre'], 0, 150), mb_substr($v['country'], 0, 100),
            mb_substr($v['image_url'], 0, 500), mb_substr($v['apple_url'], 0, 500), mb_substr($v['preview_url'], 0, 500),
            mb_substr($v['note'], 0, 255), mb_substr($v['description'], 0, 2000), $rank,
        ];
        if ($row) {
            $pdo->prepare("UPDATE music_favorites SET title=?, artist=?, album=?, year=?, genre=?, country=?, image_url=?, apple_url=?, preview_url=?, note=?, description=?, rank_no=? WHERE id=?")
                ->execute(array_merge($vals, [$id]));
            $msg = "$LABEL diperbarui.";
        } else {
            $pdo->prepare("INSERT INTO music_favorites (title, artist, album, year, genre, country, image_url, apple_url, preview_url, note, description, rank_no, type) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)")
                ->execute(array_merge($vals, [$type]));
            $msg = "$LABEL ditambahkan.";
        }
        $_SESSION['mu_flash'] = ['ok' => $msg];
        header('Location: music.php#' . $type); exit;
    }
}

$isArtist = ($type === 'artist'); $isSong = ($type === 'song');
require_once 'includes/header.php';
require_once 'includes/wp.php';
?>
<style>
.ff-form{display:grid;gap:14px;padding:16px}
.ff-form label{display:grid;gap:6px;font-size:13px;font-weight:600}
.ff-form input,.ff-form textarea{font:inherit;font-size:16px;padding:10px 12px;border:1px solid #8c8f94;border-radius:6px;width:100%;box-sizing:border-box;background:#fff;color:#111}
.ff-form small{font-weight:400;color:#646970}
</style>
<div class="wpa">

    <div class="wpa-head">
        <h1 class="wpa-h1" style="display:inline-block;margin-right:12px;"><?= $row ? 'Edit' : 'Tambah' ?> <?= mu_e($LABEL) ?></h1>
        <a href="music.php#<?= mu_e($type) ?>" class="wpa-btn wpa-btn--sm">Kembali</a>
        <p class="wpa-sub">Isi data<?= $isArtist ? ' artis' : ' lagu/album' ?> secara manual. Semua kolom bisa diedit kapan saja.</p>
    </div>

    <?php if ($err): ?><p style="margin:0 0 12px;color:#b00020;"><?= mu_e($err) ?></p><?php endif; ?>

    <div class="wpa-box">
        <form method="post" action="music-edit.php" class="ff-form">
            <input type="hidden" name="csrf" value="<?= mu_e($csrf) ?>">
            <input type="hidden" name="type" value="<?= mu_e($type) ?>">
            <?php if ($row): ?><input type="hidden" name="id" value="<?= (int)$id ?>"><?php endif; ?>

            <label><?= $isArtist ? 'Nama artis / band' : ($isSong ? 'Judul lagu' : 'Judul album') ?> <input type="text" name="title" maxlength="200" required value="<?= mu_e($v['title']) ?>"></label>
            <?php if (!$isArtist): ?>
                <label>Artis / band <input type="text" name="artist" maxlength="200" value="<?= mu_e($v['artist']) ?>"></label>
            <?php endif; ?>
            <?php if ($isSong): ?>
                <label>Album (opsional) <input type="text" name="album" maxlength="200" value="<?= mu_e($v['album']) ?>"></label>
            <?php endif; ?>

            <div>
                <button type="button" class="wpa-btn wpa-btn--sm" id="muApple">Cari di Apple Music &nearr;</button>
                <button type="button" class="wpa-btn wpa-btn--sm" id="muWiki">Cari di Wikipedia &nearr;</button>
                <small>Buka tab baru untuk cari info, lalu salin link/infonya ke kolom di bawah.</small>
            </div>


            <label><?= $isArtist ? 'Tahun aktif (mis. 1996–sekarang)' : 'Tahun rilis' ?> <input type="text" name="year" maxlength="50" value="<?= mu_e($v['year']) ?>"></label>
            <label>Genre (pisahkan dengan koma) <input type="text" name="genre" maxlength="150" value="<?= mu_e($v['genre']) ?>"></label>
            <?php if ($isArtist): ?>
                <label>Asal negara / kota <input type="text" name="country" maxlength="100" value="<?= mu_e($v['country']) ?>"></label>
            <?php endif; ?>

            <label><?= $isArtist ? 'Link foto' : 'Link cover' ?> (opsional) <input type="url" name="image_url" placeholder="https://..." value="<?= mu_e($v['image_url']) ?>"></label>
            <label>Link Apple Music (opsional) <input type="url" name="apple_url" placeholder="https://music.apple.com/..." value="<?= mu_e($v['apple_url']) ?>"></label>
            <?php if ($isSong): ?>
                <label>Link preview audio (opsional) <input type="url" name="preview_url" placeholder="https://..." value="<?= mu_e($v['preview_url']) ?>"></label>
            <?php endif; ?>

            <label>Catatanku (opsional, mis. kenapa suka lagu ini) <input type="text" name="note" maxlength="255" value="<?= mu_e($v['note']) ?>"></label>
            <label>Deskripsi <textarea name="description" rows="5" maxlength="2000"><?= mu_e($v['description']) ?></textarea></label>
            <label>Peringkat (kosongkan = <?= $row ? 'tetap' : 'otomatis paling bawah' ?>) <input type="number" name="rank_no" min="1" inputmode="numeric" value="<?= mu_e($v['rank_no']) ?>"></label>

            <div><button type="submit" class="wpa-btn wpa-btn--primary">Simpan</button></div>
        </form>
    </div>

</div>

<script>
(function () {
    function term() {
        var f = document.querySelector('.ff-form');
        var t = (f.querySelector('[name=title]').value || '').trim();
        var a = f.querySelector('[name=artist]'); a = a ? (a.value || '').trim() : '';
        return (t + ' ' + a).trim();
    }
    document.getElementById('muApple').addEventListener('click', function () {
        window.open('https://music.apple.com/search?term=' + encodeURIComponent(term()), '_blank', 'noopener');
    });
    document.getElementById('muWiki').addEventListener('click', function () {
        window.open('https://id.wikipedia.org/w/index.php?search=' + encodeURIComponent(term()), '_blank', 'noopener');
    });
})();
</script>

<?php require_once 'includes/footer.php'; ?>
