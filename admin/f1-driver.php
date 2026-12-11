<?php
require_once '../config/database.php';
require_once '../includes/functions.php';
require_login();

// Pastikan ada ID driver
if (!isset($_GET['id'])) { header('Location: f1.php'); exit; }
$id = $_GET['id'];

// Ambil data driver
$stmt = $pdo->prepare("SELECT * FROM f1_drivers WHERE id = ?");
$stmt->execute([$id]);
$driver = $stmt->fetch();
if (!$driver) { header('Location: f1.php'); exit; }

$has_color = array_key_exists('color', $driver);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name']);
    $number = trim($_POST['number']);
    $team = trim($_POST['team']);
    $nationality = trim($_POST['nationality']);
    $bio = trim($_POST['bio']);
    $photo = $driver['photo'];

    // Warna driver (hex). Kosong = otomatis dari nama tim.
    $color = trim($_POST['color'] ?? '');
    if (!empty($_POST['color_auto']) || !preg_match('/^#[0-9a-fA-F]{6}$/', $color)) $color = null;

    // Handle Image Upload / URL
    if (isset($_FILES['photo_file']) && $_FILES['photo_file']['error'] === UPLOAD_ERR_OK) {
        $allowed = ['jpg', 'jpeg', 'png', 'webp'];
        $ext = strtolower(pathinfo($_FILES['photo_file']['name'], PATHINFO_EXTENSION));
        if (in_array($ext, $allowed)) {
            $photo = uniqid('driver_') . '.' . $ext;
            move_uploaded_file($_FILES['photo_file']['tmp_name'], '../assets/uploads/' . $photo);
            if ($driver['photo'] && !filter_var($driver['photo'], FILTER_VALIDATE_URL) && file_exists('../assets/uploads/' . $driver['photo'])) {
                unlink('../assets/uploads/' . $driver['photo']);
            }
        }
    } elseif (!empty(trim($_POST['photo_url']))) {
        $photo = trim($_POST['photo_url']);
        if ($driver['photo'] && !filter_var($driver['photo'], FILTER_VALIDATE_URL) && file_exists('../assets/uploads/' . $driver['photo'])) {
            unlink('../assets/uploads/' . $driver['photo']);
        }
    }

    if ($has_color) {
        $stmt = $pdo->prepare("UPDATE f1_drivers SET name=?, number=?, team=?, nationality=?, photo=?, bio=?, color=? WHERE id=?");
        $stmt->execute([$name, $number, $team, $nationality, $photo, $bio, $color, $id]);
    } else {
        // Kolom color belum dibuat (SQL belum dijalankan) - simpan data lain saja
        $stmt = $pdo->prepare("UPDATE f1_drivers SET name=?, number=?, team=?, nationality=?, photo=?, bio=? WHERE id=?");
        $stmt->execute([$name, $number, $team, $nationality, $photo, $bio, $id]);
    }
    header('Location: f1.php'); exit;
}

require_once 'includes/header.php';
require_once 'includes/wp.php';

$photo_src = $driver['photo']
    ? (filter_var($driver['photo'], FILTER_VALIDATE_URL) ? $driver['photo'] : '../assets/uploads/' . $driver['photo'])
    : '';
?>

<div class="wpa">

    <div class="wpa-head">
        <h1 class="wpa-h1">Edit Driver</h1>
        <a href="f1.php" class="wpa-btn wpa-btn--sm">Kembali</a>
    </div>

    <form method="post" enctype="multipart/form-data" class="wpa-narrow">

        <div class="wpa-box">
            <div class="wpa-box__head"><h2 class="wpa-h2">Info Pembalap</h2></div>
            <div class="wpa-box__body">
                <div class="wpa-row">
                    <div class="wpa-field">
                        <label class="wpa-label" for="name">Nama Pembalap</label>
                        <input type="text" name="name" id="name" value="<?= htmlspecialchars($driver['name']) ?>" required class="wpa-input wpa-input--big">
                    </div>
                    <div class="wpa-field">
                        <label class="wpa-label" for="number">Nomor Mobil</label>
                        <input type="number" name="number" id="number" value="<?= htmlspecialchars($driver['number']) ?>" required class="wpa-input" inputmode="numeric" min="0">
                    </div>
                </div>

                <div class="wpa-row">
                    <div class="wpa-field">
                        <label class="wpa-label" for="team">Tim (Constructor)</label>
                        <input type="text" name="team" id="team" value="<?= htmlspecialchars($driver['team']) ?>" required class="wpa-input">
                    </div>
                    <div class="wpa-field">
                        <label class="wpa-label" for="nationality">Kewarganegaraan (Nationality)</label>
                        <input type="text" name="nationality" id="nationality" value="<?= htmlspecialchars($driver['nationality']) ?>" required class="wpa-input">
                    </div>
                </div>

                <div class="wpa-field">
                    <label class="wpa-label" for="bio">Bio Singkat</label>
                    <textarea name="bio" id="bio" rows="3" required class="wpa-input"><?= htmlspecialchars($driver['bio']) ?></textarea>
                </div>
            </div>
        </div>

        <div class="wpa-box">
            <div class="wpa-box__head"><h2 class="wpa-h2">Warna Pembalap</h2></div>
            <div class="wpa-box__body">
                <?php if (!$has_color): ?>
                    <p class="wpa-help">Kolom <code>color</code> belum ada di tabel <code>f1_drivers</code>. Jalankan SQL-nya dulu supaya warna bisa disimpan.</p>
                <?php else: ?>
                <?php $cur_color = preg_match('/^#[0-9a-fA-F]{6}$/', (string)($driver['color'] ?? '')) ? $driver['color'] : '#ff3300'; ?>
                <div class="wpa-field">
                    <label class="wpa-label" for="color">Warna di halaman Home &amp; F1</label>
                    <div class="fcp" id="fcp">
                        <div class="fcp-top">
                            <div class="fcp-pick">
                                <span class="fcp-big" id="colorBig" style="background:<?= htmlspecialchars($cur_color) ?>;"></span>
                                <input type="color" name="color" id="color" class="fcp-native" value="<?= htmlspecialchars($cur_color) ?>" aria-label="Pilih warna">
                            </div>
                            <div>
                                <div id="colorHex" class="fcp-hex"><?= htmlspecialchars($cur_color) ?></div>
                                <div class="fcp-hint">Ketuk kotak warna untuk pilih bebas</div>
                            </div>
                        </div>
                        <div class="fcp-label">Atau pilih warna tim</div>
                        <div class="fcp-chips" id="swatches">
                            <?php foreach (['Red Bull' => '#1e41ff', 'Ferrari' => '#dc0000', 'Mercedes' => '#00a19c', 'McLaren' => '#ff8000', 'Aston Martin' => '#006f62', 'Alpine' => '#0090ff', 'Williams' => '#005aff', 'Haas' => '#b6babd', 'Sauber' => '#52e252', 'Racing Bulls' => '#6692ff'] as $tn => $hex): ?>
                                <button type="button" class="fcp-chip" data-hex="<?= $hex ?>"><i style="background:<?= $hex ?>;"></i><?= $tn ?></button>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <label style="display:flex; align-items:center; gap:8px; margin-top:14px; font-size:14px;">
                        <input type="checkbox" name="color_auto" value="1"<?= empty($driver['color']) ? ' checked' : '' ?>>
                        Otomatis dari nama tim
                    </label>
                    <p class="wpa-help">Kalau dicentang, warna tidak disimpan dan dibaca otomatis dari nama tim.</p>
                </div>
                <style>
                    .fcp-top { display:flex; align-items:center; gap:16px; margin-bottom:18px; }
                    .fcp-pick { position:relative; flex:0 0 auto; width:72px; height:72px; border-radius:18px; overflow:hidden; box-shadow:0 0 0 1px rgba(0,0,0,.12), 0 2px 8px rgba(0,0,0,.08); }
                    .fcp-big { position:absolute; inset:0; transition:background .15s; }
                    .fcp-native { position:absolute; inset:0; width:100%; height:100%; opacity:0; border:0; padding:0; margin:0; cursor:pointer; -webkit-appearance:none; appearance:none; }
                    .fcp-hex { font-size:20px; font-weight:700; letter-spacing:.5px; text-transform:uppercase; color:#1d2327; }
                    .fcp-hint { font-size:13px; color:#646970; margin-top:2px; }
                    .fcp-label { font-size:13px; font-weight:600; color:#50575e; margin-bottom:10px; }
                    .fcp-chips { display:flex; flex-wrap:wrap; gap:8px; }
                    .fcp-chip { display:inline-flex; align-items:center; gap:8px; padding:8px 14px 8px 10px; border:1px solid #dcdcde; border-radius:999px; background:#fff; font:inherit; font-size:14px; font-weight:600; color:#1d2327; cursor:pointer; -webkit-tap-highlight-color:transparent; }
                    .fcp-chip i { width:20px; height:20px; border-radius:50%; box-shadow:inset 0 0 0 1px rgba(0,0,0,.15); flex:0 0 auto; }
                    .fcp-chip.is-active { border-color:#1d2327; box-shadow:0 0 0 1px #1d2327; }
                    .fcp.is-auto .fcp-pick, .fcp.is-auto .fcp-chips, .fcp.is-auto .fcp-hex { opacity:.45; }
                </style>
                <script>
                (function(){
                    var c = document.getElementById('color'), h = document.getElementById('colorHex'),
                        big = document.getElementById('colorBig'), box = document.getElementById('fcp'),
                        auto = document.querySelector('input[name="color_auto"]'),
                        chips = document.querySelectorAll('#swatches [data-hex]');
                    function sync(){
                        h.textContent = c.value;
                        big.style.background = c.value;
                        chips.forEach(function(b){ b.classList.toggle('is-active', b.dataset.hex.toLowerCase() === c.value.toLowerCase()); });
                        box.classList.toggle('is-auto', auto.checked);
                    }
                    c.addEventListener('input', function(){ auto.checked = false; sync(); });
                    chips.forEach(function(b){
                        b.addEventListener('click', function(){ c.value = b.dataset.hex; auto.checked = false; sync(); });
                    });
                    auto.addEventListener('change', sync);
                    sync();
                })();
                </script>
                <?php endif; ?>
            </div>
        </div>

        <div class="wpa-box">
            <div class="wpa-box__head"><h2 class="wpa-h2">Foto Pembalap (Opsional)</h2></div>
            <div class="wpa-box__body">
                <?php if ($photo_src): ?>
                    <img src="<?= htmlspecialchars($photo_src) ?>" alt="Foto saat ini" class="wpa-cover" loading="lazy">
                    <p class="wpa-help" style="margin:-4px 0 16px;">Isi bagian di bawah <strong>hanya jika</strong> ingin mengganti foto. Jika tidak, biarkan kosong.</p>
                <?php endif; ?>
                <div class="wpa-row">
                    <div class="wpa-field">
                        <label class="wpa-label" for="photo_file">Upload Foto HP/PC</label>
                        <input type="file" name="photo_file" id="photo_file" accept="image/png, image/jpeg, image/webp" class="wpa-input">
                    </div>
                    <div class="wpa-field">
                        <label class="wpa-label" for="photo_url">Atau URL Gambar</label>
                        <input type="url" name="photo_url" id="photo_url" placeholder="https://..." class="wpa-input" inputmode="url" autocapitalize="none">
                    </div>
                </div>
            </div>
        </div>

        <div class="wpa-formbar">
            <a href="f1.php" class="wpa-btn">Batal</a>
            <button type="submit" class="wpa-btn wpa-btn--primary">Simpan Perubahan</button>
        </div>
    </form>

</div>

<?php require_once 'includes/footer.php'; ?>
