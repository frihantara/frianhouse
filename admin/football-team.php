<?php
require_once '../config/database.php';
require_once '../includes/functions.php';
require_login();

if (!isset($_GET['id'])) { header('Location: football.php'); exit; }
$id = $_GET['id'];

$stmt = $pdo->prepare("SELECT * FROM football_teams WHERE id = ?");
$stmt->execute([$id]);
$team = $stmt->fetch();
if (!$team) { header('Location: football.php'); exit; }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name']);
    $league = trim($_POST['league']);
    $description = trim($_POST['description']);
    $color = trim($_POST['color']);
    $logo = $team['logo'];

    // Handle Image
    if (isset($_FILES['logo_file']) && $_FILES['logo_file']['error'] === UPLOAD_ERR_OK) {
        $allowed = ['jpg', 'jpeg', 'png', 'webp'];
        $ext = strtolower(pathinfo($_FILES['logo_file']['name'], PATHINFO_EXTENSION));
        if (in_array($ext, $allowed)) {
            $logo = uniqid('team_') . '.' . $ext;
            move_uploaded_file($_FILES['logo_file']['tmp_name'], '../assets/uploads/' . $logo);
        }
    } elseif (!empty(trim($_POST['logo_url']))) {
        $logo = trim($_POST['logo_url']);
    }

    $stmt = $pdo->prepare("UPDATE football_teams SET name=?, league=?, description=?, color=?, logo=? WHERE id=?");
    $stmt->execute([$name, $league, $description, $color, $logo, $id]);
    header('Location: football.php'); exit;
}

require_once 'includes/header.php';
require_once 'includes/wp.php';

$logo_src = $team['logo']
    ? (filter_var($team['logo'], FILTER_VALIDATE_URL) ? $team['logo'] : '../assets/uploads/' . $team['logo'])
    : '';
// input color hanya menerima format #rrggbb
$color_val = preg_match('/^#[0-9a-fA-F]{6}$/', (string)$team['color']) ? $team['color'] : '#000000';
?>

<style>
    /* Input warna: pakai tampilan bawaan browser supaya swatch tetap muncul di iPhone */
    .wpa input[type="color"].wpa-input{-webkit-appearance:auto;appearance:auto;height:48px;padding:4px;cursor:pointer}
    .wpa-logo{object-fit:contain;padding:12px}
</style>

<div class="wpa">

    <div class="wpa-head">
        <h1 class="wpa-h1">Edit Klub</h1>
        <a href="football.php" class="wpa-btn wpa-btn--sm">Kembali</a>
    </div>

    <form method="post" enctype="multipart/form-data" class="wpa-narrow">

        <div class="wpa-box">
            <div class="wpa-box__head"><h2 class="wpa-h2">Info Klub</h2></div>
            <div class="wpa-box__body">
                <div class="wpa-row">
                    <div class="wpa-field">
                        <label class="wpa-label" for="name">Nama Klub</label>
                        <input type="text" name="name" id="name" value="<?= htmlspecialchars($team['name']) ?>" required class="wpa-input wpa-input--big">
                    </div>
                    <div class="wpa-field">
                        <label class="wpa-label" for="league">Liga / Kompetisi</label>
                        <input type="text" name="league" id="league" value="<?= htmlspecialchars($team['league']) ?>" required class="wpa-input">
                    </div>
                </div>

                <div class="wpa-field">
                    <label class="wpa-label" for="color">Warna Utama Klub</label>
                    <input type="color" name="color" id="color" value="<?= htmlspecialchars($color_val) ?>" class="wpa-input">
                </div>

                <div class="wpa-field">
                    <label class="wpa-label" for="description">Deskripsi Singkat</label>
                    <textarea name="description" id="description" rows="3" required class="wpa-input"><?= htmlspecialchars($team['description']) ?></textarea>
                </div>
            </div>
        </div>

        <div class="wpa-box">
            <div class="wpa-box__head"><h2 class="wpa-h2">Logo Klub (Opsional)</h2></div>
            <div class="wpa-box__body">
                <?php if ($logo_src): ?>
                    <img src="<?= htmlspecialchars($logo_src) ?>" alt="Logo saat ini" class="wpa-cover wpa-logo" loading="lazy">
                    <p class="wpa-help" style="margin:-4px 0 16px;">Isi bagian di bawah <strong>hanya jika</strong> ingin mengganti logo. Jika tidak, biarkan kosong.</p>
                <?php endif; ?>
                <div class="wpa-row">
                    <div class="wpa-field">
                        <label class="wpa-label" for="logo_file">Upload Gambar</label>
                        <input type="file" name="logo_file" id="logo_file" accept="image/png, image/jpeg, image/webp" class="wpa-input">
                    </div>
                    <div class="wpa-field">
                        <label class="wpa-label" for="logo_url">Atau URL Logo</label>
                        <input type="url" name="logo_url" id="logo_url" placeholder="https://..." class="wpa-input" inputmode="url" autocapitalize="none">
                    </div>
                </div>
            </div>
        </div>

        <div class="wpa-formbar">
            <a href="football.php" class="wpa-btn">Batal</a>
            <button type="submit" class="wpa-btn wpa-btn--primary">Simpan Klub</button>
        </div>
    </form>

</div>

<?php require_once 'includes/footer.php'; ?>
