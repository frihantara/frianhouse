<?php
// img.php STATELESS: nggak nulis file apa pun ke disk (nggak ada cache_img lagi).
// Cuma cek gambar ada di repo mana, lalu redirect 301 ke jsDelivr.
// Bandwidth hosting aman karena gambar nggak lewat hosting.

$repos  = [
    'frihantara/imagefrihan',
    'frihantara/gambar-storage',
    // tambah repo lain di sini kalau ada, contoh: 'frihantara/imagefrihan2',
];
$branch = 'main';

$f = $_GET['f'] ?? '';
if (!preg_match('~^[\w\-/]+\.(jpg|jpeg|png|webp|gif)$~i', $f)) {
    http_response_code(400);
    exit;
}

foreach ($repos as $r) {
    $url = "https://cdn.jsdelivr.net/gh/{$r}@{$branch}/{$f}";
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_NOBODY         => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT        => 10,
        CURLOPT_HTTPHEADER     => ['User-Agent: img-redirect'],
    ]);
    curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($code === 200) {
        header('Cache-Control: public, max-age=31536000');
        header("Location: $url", true, 301);
        exit;
    }
}

http_response_code(404);
exit;