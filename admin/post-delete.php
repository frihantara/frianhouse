<?php
require_once '../config/database.php';
require_once '../includes/functions.php';
require_login();

if (isset($_GET['id'])) {
    $id = $_GET['id'];
    
    // Ambil nama file gambar sebelum dihapus
    $stmt = $pdo->prepare("SELECT featured_image FROM posts WHERE id = ?");
    $stmt->execute([$id]);
    $post = $stmt->fetch();

    if ($post) {
        // Hapus file gambar dari folder JIKA gambarnya ada DAN BUKAN sebuah URL
        if ($post['featured_image'] && !filter_var($post['featured_image'], FILTER_VALIDATE_URL)) {
            $file_path = '../assets/uploads/' . $post['featured_image'];
            if (file_exists($file_path)) {
                unlink($file_path);
            }
        }
        
        // Hapus data dari database
        $stmt = $pdo->prepare("DELETE FROM posts WHERE id = ?");
        $stmt->execute([$id]);
    }
}

header('Location: posts.php');
exit;
?>