<?php
// Tambah & edit Film / Series / Aktor dalam SATU file (menggantikan film-fav, filmfav-edit,
// series-fav, seriesfav-edit, aktor, aktor-edit).
// Tambah: film-edit.php?type=film|series|actor     Edit: film-edit.php?id=123
require_once '../config/database.php';
require_once '../includes/functions.php';
require_login();

function ffe($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function ff_url_ok($u) { return $u === '' || (bool)preg_match('~^https?://~i', $u); }
function ff_rating($v) { $v = str_replace(',', '.', trim((string)$v)); if ($v === '') return null; if (!is_numeric($v)) return false; $f = round((float)$v, 1); return ($f >= 0 && $f <= 10) ? $f : false; }
$csrf = generate_csrf_token();

$TYPES = ['film' => 'Film', 'series' => 'Series', 'actor' => 'Aktor'];
$LIST = 'film.php';
$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$row = null;
if ($id > 0) {
    $st = $pdo->prepare("SELECT * FROM film_favorites WHERE id = ?");
    $st->execute([$id]);
    $row = $st->fetch();
    if (!$row) { header("Location: $LIST"); exit; }
}
$TYPE = $row ? $row['type'] : (string)($_GET['type'] ?? $_POST['type'] ?? 'film');
if (!isset($TYPES[$TYPE])) $TYPE = 'film';
$LABEL = $TYPES[$TYPE];
$isActor = ($TYPE === 'actor');

$keys = ['title', 'image_url', 'imdb_url', 'note', 'description', 'cast_list', 'country', 'rating', 'rank_no'];
$f = array_fill_keys($keys, '');
if ($row) {
    foreach ($keys as $k) { $f[$k] = (string)($row[$k] ?? ''); }
    $f['rating'] = str_replace('.', ',', $f['rating']);
}

$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($keys as $k) { $f[$k] = trim((string)($_POST[$k] ?? '')); }
    if ($isActor) { $f['cast_list'] = ''; $f['rating'] = ''; }
    $rating = ff_rating($f['rating']);

    if (!verify_csrf_token($_POST['csrf'] ?? '')) {
        $err = 'Sesi tidak valid. Muat ulang halaman lalu coba lagi.';
    } elseif ($f['title'] === '') {
        $err = 'Nama wajib diisi.';
    } elseif (!ff_url_ok($f['image_url']) || !ff_url_ok($f['imdb_url'])) {
        $err = 'Link foto dan link IMDb harus diawali http:// atau https://';
    } elseif ($rating === false) {
        $err = 'Rating harus angka 0 sampai 10 (boleh pakai koma, mis. 8,5).';
    } else {
        $title = $f['title']; $img = $f['image_url']; $imdb = $f['imdb_url']; $note = $f['note'];
        $desc = $f['description']; $cast = $f['cast_list']; $country = $f['country'];

        if ($isActor) {
            $rank = $row ? (int)$row['rank_no'] : 0;            // aktor tidak punya peringkat
        } elseif ($row) {
            $rank = max(1, (int)$f['rank_no']);
        } else {
            $rank = (int)$f['rank_no'];
            if ($rank < 1) {
                $q = $pdo->prepare("SELECT COALESCE(MAX(rank_no),0)+1 FROM film_favorites WHERE type = ?");
                $q->execute([$TYPE]); $rank = (int)$q->fetchColumn();
            }
        }

        $vals = [mb_substr($title, 0, 200), mb_substr($img, 0, 500), $rank, mb_substr($note, 0, 255), $rating,
                 mb_substr($desc, 0, 2000), mb_substr($cast, 0, 1000), mb_substr($country, 0, 100), mb_substr($imdb, 0, 500)];
        if ($row) {
            $pdo->prepare("UPDATE film_favorites SET title = ?, image_url = ?, rank_no = ?, note = ?, rating = ?, description = ?, cast_list = ?, country = ?, imdb_url = ? WHERE id = ? AND type = ?")
                ->execute(array_merge($vals, [$id, $TYPE]));
            $_SESSION['ff_flash'] = ['ok' => 'Perubahan disimpan.'];
        } else {
            $pdo->prepare("INSERT INTO film_favorites (title, image_url, rank_no, note, rating, description, cast_list, country, imdb_url, type) VALUES (?,?,?,?,?,?,?,?,?,?)")
                ->execute(array_merge($vals, [$TYPE]));
            $_SESSION['ff_flash'] = ['ok' => "$LABEL ditambahkan."];
        }
        header("Location: $LIST#" . $TYPE); exit;
    }
    $csrf = generate_csrf_token();
}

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
        <h1 class="wpa-h1" style="display:inline-block;margin-right:12px;"><?= $row ? 'Edit' : 'Tambah' ?> <?= ffe($LABEL) ?></h1>
        <a href="<?= ffe($LIST) ?>#<?= ffe($TYPE) ?>" class="wpa-btn wpa-btn--sm">Kembali</a>
        <?php if (!$row): ?><p class="wpa-sub">Isi form di bawah untuk menambahkan <?= ffe(strtolower($LABEL)) ?> baru.</p><?php endif; ?>
    </div>

    <?php if ($err): ?><p style="margin:0 0 12px;color:#b00020;"><?= ffe($err) ?></p><?php endif; ?>

    <div class="wpa-box">
        <form method="post" action="film-edit.php" class="ff-form">
            <input type="hidden" name="csrf" value="<?= ffe($csrf) ?>">
            <input type="hidden" name="type" value="<?= ffe($TYPE) ?>">
            <?php if ($row): ?><input type="hidden" name="id" value="<?= (int)$id ?>"><?php endif; ?>
            <?php if ($row && $row['image_url']): ?><img src="<?= ffe($row['image_url']) ?>" alt="" style="width:90px;border-radius:6px" referrerpolicy="no-referrer"><?php endif; ?>

            <label>Nama <input type="text" name="title" maxlength="200" required value="<?= ffe($f['title']) ?>"></label>
            <div><button type="button" class="wpa-btn wpa-btn--sm" id="ffImdb">Cari di IMDb &nearr;</button> <small>Buka IMDb, lalu salin info ke kolom di bawah.</small></div>
            <label>Link foto (opsional) <input type="url" name="image_url" placeholder="https://..." value="<?= ffe($f['image_url']) ?>"></label>
            <label>Link IMDb (opsional) <input type="url" name="imdb_url" placeholder="https://www.imdb.com/..." value="<?= ffe($f['imdb_url']) ?>"></label>

            <?php if ($isActor): ?>
                <label>Kewarganegaraan <input type="text" name="country" maxlength="100" placeholder="mis. Amerika Serikat" value="<?= ffe($f['country']) ?>"></label>
                <label>Deskripsi / profil singkat <textarea name="description" rows="5" maxlength="2000"><?= ffe($f['description']) ?></textarea></label>
                <label>Catatan (opsional) <input type="text" name="note" maxlength="255" value="<?= ffe($f['note']) ?>"></label>
                <p class="wpa-muted" style="margin:0">Film yang pernah dimainkan terisi otomatis dari kolom Pemeran di Film dan Series.</p>
            <?php else: ?>
                <label>Rating IMDb (0-10, boleh pakai koma, mis. 8,5) <input type="text" name="rating" inputmode="decimal" maxlength="4" value="<?= ffe($f['rating']) ?>"></label>
                <label>Catatan (opsional, mis. tahun / genre) <input type="text" name="note" maxlength="255" value="<?= ffe($f['note']) ?>"></label>
                <label>Deskripsi / sinopsis <textarea name="description" rows="5" maxlength="2000"><?= ffe($f['description']) ?></textarea></label>
                <label>Pemeran (pisahkan dengan koma) <textarea name="cast_list" rows="3" maxlength="1000" placeholder="Nama Aktor 1, Nama Aktor 2"><?= ffe($f['cast_list']) ?></textarea></label>
                <label>Peringkat<?= $row ? '' : ' (kosongkan = otomatis paling bawah)' ?> <input type="number" name="rank_no" min="1" inputmode="numeric" value="<?= ffe($f['rank_no']) ?>"></label>
            <?php endif; ?>

            <div style="display:flex;gap:8px;">
                <button type="submit" class="wpa-btn wpa-btn--primary">Simpan</button>
                <?php if ($row): ?><a href="<?= ffe($LIST) ?>#<?= ffe($TYPE) ?>" class="wpa-btn">Batal</a><?php endif; ?>
            </div>
        </form>
    </div>

</div>

<script>
(function () {
    var b = document.getElementById('ffImdb');
    if (b) b.addEventListener('click', function () {
        var t = (b.closest('form').querySelector('[name=title]').value || '').trim();
        window.open('https://www.imdb.com/find/?q=' + encodeURIComponent(t), '_blank', 'noopener');
    });
})();
</script>

<?php require_once 'includes/footer.php'; ?>
