<?php
require_once '../config/database.php';
require_once '../includes/functions.php';
require_login();

if (!isset($_GET['id'])) { header('Location: gallery.php'); exit; }
$id = $_GET['id'];

$stmt = $pdo->prepare("SELECT * FROM gallery WHERE id = ?");
$stmt->execute([$id]);
$img = $stmt->fetch();
if (!$img) { header('Location: gallery.php'); exit; }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title = trim($_POST['title']);
    $source_type = $img['source_type'];
    $image_path = $img['image_path']; // Default pakai yang lama

    // Ganti gambar hanya jika URL baru diisi
    $new_link = trim($_POST['image_link'] ?? '');
    if ($new_link !== '') {
        // Jika gambar lama adalah file fisik, hapus dari folder
        if ($img['source_type'] === 'upload' && file_exists('../assets/uploads/' . $img['image_path'])) {
            unlink('../assets/uploads/' . $img['image_path']);
        }
        $image_path = $new_link;
        $source_type = 'link';
    }

    // Update DB
    $stmt = $pdo->prepare("UPDATE gallery SET title=?, image_path=?, source_type=? WHERE id=?");
    $stmt->execute([$title, $image_path, $source_type, $id]);

    header('Location: gallery.php');
    exit;
}

require_once 'includes/header.php';
require_once 'includes/wp.php';
?>

<div class="wpa">
    <div class="wpa-head">
        <h1 class="wpa-h1">Edit Visual</h1>
        <a href="gallery.php" class="wpa-btn wpa-btn--sm">Kembali</a>
    </div>

    <form method="post">
        <div class="wpa-editor">

            <!-- Kolom utama -->
            <div class="wpa-editor__main">
                <div class="wpa-box">
                    <div class="wpa-box__body">
                        <div class="wpa-field">
                            <label class="wpa-label" for="title">Judul / Caption Foto</label>
                            <input type="text" name="title" id="title" value="<?= htmlspecialchars($img['title']) ?>" required class="wpa-input wpa-input--title">
                        </div>

                        <!-- Area Link -->
                        <div class="wpa-field" id="link_area">
                            <label class="wpa-label" for="image_link">URL Gambar Baru (Biarkan kosong jika tidak ingin ganti)</label>
                            <input type="url" name="image_link" id="image_link" placeholder="https://..." class="wpa-input" inputmode="url">
                        </div>
                    </div>
                </div>
            </div>

            <!-- Sidebar -->
            <aside class="wpa-editor__side">

                <div class="wpa-box">
                    <div class="wpa-box__head"><h2 class="wpa-h2">Visual Saat Ini</h2></div>
                    <div class="wpa-box__body" style="text-align: center;">
                        <?php $src = ($img['source_type'] === 'link') ? $img['image_path'] : '../assets/uploads/' . $img['image_path']; ?>
                        <img src="<?= htmlspecialchars($src) ?>" alt="Preview" style="max-width: 100%; border-radius: 4px; border: 1px solid var(--border-color); margin-bottom: 10px;">
                        <p class="wpa-help">Sumber: <strong><?= strtoupper($img['source_type']) ?></strong></p>
                    </div>
                </div>

                <div class="wpa-box">
                    <div class="wpa-box__head"><h2 class="wpa-h2">Simpan Perubahan</h2></div>
                    <div class="wpa-box__body">
                        <div class="wpa-stack">
                            <button type="submit" class="wpa-btn wpa-btn--primary wpa-btn--block">Update Visual</button>
                            <a href="gallery.php" class="wpa-btn wpa-btn--block">Batal</a>
                        </div>
                    </div>
                </div>

            </aside>

        </div>
    </form>
</div>


<?php require_once 'includes/footer.php'; ?>