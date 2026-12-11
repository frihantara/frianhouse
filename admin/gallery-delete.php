<?php
require_once '../config/database.php';
require_once '../includes/functions.php';
require_login();

if (!isset($_GET['id'])) {
    header('Location: gallery.php');
    exit;
}

$id = $_GET['id'];

// Ambil info foto sebelum dihapus untuk mengetahui nama filenya
$stmt = $pdo->prepare("SELECT image_path, source_type FROM gallery WHERE id = ?");
$stmt->execute([$id]);
$img = $stmt->fetch();

if ($img) {
    // Jika tipe upload dan file fisik ada di server, hapus filenya dari folder
    if ($img['source_type'] === 'upload' && file_exists('../assets/uploads/' . $img['image_path'])) {
        unlink('../assets/uploads/' . $img['image_path']);
    }

    // Hapus data dari database
    $stmt = $pdo->prepare("DELETE FROM gallery WHERE id = ?");
    $stmt->execute([$id]);
}

// Kembali ke halaman gallery utama
header('Location: gallery.php');
exit;