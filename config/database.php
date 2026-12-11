<?php

// config/database.php

// Alamat situs (dipakai untuk canonical, sitemap, dan gambar share). Tanpa garis miring di akhir.
define('SITE_URL', 'https://www.frihanhouse.my.id');

// Kredensial database. Ini contoh untuk lokal (XAMPP/Laragon); di hosting ganti dengan user & password MySQL kamu.
// JANGAN commit password asli ke GitHub.
define('DB_HOST', getenv('DB_HOST') ?: 'localhost');
define('DB_USER', getenv('DB_USER') ?: 'root');
define('DB_PASS', getenv('DB_PASS') ?: '');
define('DB_NAME', getenv('DB_NAME') ?: 'frihantara');

// Kunci acak untuk menyamarkan pengunjung di statistik (track.php). Ganti dengan teks acak milikmu sendiri.
define('TRACK_SECRET', getenv('TRACK_SECRET') ?: 'ganti-dengan-teks-acak-panjang');

try {
    // Membuat koneksi menggunakan PDO
    $pdo = new PDO("mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4", DB_USER, DB_PASS);
    
    // Set PDO error mode to exception (Sangat penting untuk debugging dan keamanan)
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    // Set default fetch mode ke Associative Array
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

} catch(PDOException $e) {
    // Error asli hanya dicatat di log server, tidak ditampilkan ke pengunjung
    error_log('Koneksi database gagal: ' . $e->getMessage());
    http_response_code(500);
    die('Maaf, situs sedang mengalami gangguan. Silakan coba lagi beberapa saat lagi.');
}
?>