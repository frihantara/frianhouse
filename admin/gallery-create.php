<?php
require_once '../config/database.php';
require_once '../includes/functions.php';
require_login();

date_default_timezone_set('Asia/Jakarta');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title = trim($_POST['title']);
    $source_type = 'link';
    $image_path = trim($_POST['image_link'] ?? '');

    if (!empty($image_path)) {
        $stmt = $pdo->prepare("INSERT INTO gallery (title, image_path, source_type, created_at) VALUES (?, ?, ?, ?)");
        $stmt->execute([$title, $image_path, $source_type, date('Y-m-d H:i:s')]);
    }

    header('Location: gallery.php');
    exit;
}

require_once 'includes/header.php';
require_once 'includes/wp.php';
?>

<div class="wpa">
    <div class="wpa-head">
        <h1 class="wpa-h1">Tambah Visual</h1>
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
                            <input type="text" name="title" id="title" required placeholder="Contoh: Pemandangan Senja..." class="wpa-input wpa-input--title">
                        </div>

                        <!-- Area Link -->
                        <div class="wpa-field" id="link_area">
                            <label class="wpa-label" for="image_link">URL Gambar</label>
                            <input type="url" name="image_link" id="image_link" required placeholder="https://..." class="wpa-input" inputmode="url" autocapitalize="none">
                            <p class="wpa-help">Pastikan link berakhiran ekstensi gambar (.jpg, .png)</p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Sidebar -->
            <aside class="wpa-editor__side">
                <div class="wpa-box">
                    <div class="wpa-box__head"><h2 class="wpa-h2">Simpan</h2></div>
                    <div class="wpa-box__body">
                        <div class="wpa-stack">
                            <button type="submit" class="wpa-btn wpa-btn--primary wpa-btn--block">Simpan Visual</button>
                            <a href="gallery.php" class="wpa-btn wpa-btn--block">Batal</a>
                        </div>
                    </div>
                </div>
            </aside>

        </div>
    </form>
</div>


<?php require_once 'includes/footer.php'; ?>