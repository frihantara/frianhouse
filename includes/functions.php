<?php
// includes/functions.php

// Sesi dengan cookie yang lebih aman: HttpOnly (tidak terbaca JS), Secure (hanya lewat HTTPS), SameSite
if (session_status() === PHP_SESSION_NONE) {
    $is_https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
             || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => $is_https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

// Fungsi untuk sanitasi input agar aman dari XSS
function sanitize_input($data) {
    if (!is_string($data)) return '';
    $data = trim($data);
    $data = stripslashes($data);
    $data = htmlspecialchars($data, ENT_QUOTES, 'UTF-8');
    return $data;
}

// Fungsi untuk mengecek apakah user (admin) sudah login
function is_logged_in() {
    return isset($_SESSION['user_id']) && isset($_SESSION['username']);
}

// Fungsi middleware untuk melindungi halaman admin
function require_login() {
    if (!is_logged_in()) {
        header("Location: login.php");
        exit;
    }
}

// Fungsi middleware untuk halaman login (jika sudah login, lempar ke index)
function require_logout() {
    if (is_logged_in()) {
        header("Location: index.php");
        exit;
    }
}

// Generate CSRF Token
function generate_csrf_token() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

// Verifikasi CSRF Token
function verify_csrf_token($token) {
    if (is_string($token) && isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token)) {
        return true;
    }
    return false;
}

// ==========================================================================
// PEMBATAS PERCOBAAN LOGIN (butuh tabel login_attempts, lihat login_attempts.sql)
// ==========================================================================
define('LOGIN_WINDOW',        900); // jendela waktu: 15 menit (detik)
define('LOGIN_MAX_PER_IP',    5);   // maks gagal per IP dalam jendela
define('LOGIN_MAX_PER_USER',  10);  // maks gagal per username dalam jendela (lebih longgar supaya admin sulit dikunci orang lain)

function client_ip() {
    return substr($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0', 0, 45);
}

function login_norm_user($username) {
    return substr(mb_strtolower(trim((string)$username), 'UTF-8'), 0, 100);
}

// true kalau IP ini atau username ini sudah terlalu sering gagal. Kalau tabel belum ada: dicatat di log, login tetap jalan.
function login_is_blocked(PDO $pdo, $username) {
    try {
        $since = time() - LOGIN_WINDOW;
        $q = $pdo->prepare("SELECT COUNT(*) FROM login_attempts WHERE ip = ? AND attempted_at > ?");
        $q->execute([client_ip(), $since]);
        if ((int)$q->fetchColumn() >= LOGIN_MAX_PER_IP) return true;

        $u = login_norm_user($username);
        if ($u !== '') {
            $q = $pdo->prepare("SELECT COUNT(*) FROM login_attempts WHERE username = ? AND attempted_at > ?");
            $q->execute([$u, $since]);
            if ((int)$q->fetchColumn() >= LOGIN_MAX_PER_USER) return true;
        }
    } catch (Throwable $e) {
        error_log('login_is_blocked: ' . $e->getMessage());
    }
    return false;
}

function login_record_failure(PDO $pdo, $username) {
    try {
        $ins = $pdo->prepare("INSERT INTO login_attempts (ip, username, attempted_at) VALUES (?, ?, ?)");
        $ins->execute([client_ip(), login_norm_user($username), time()]);
        // bersih-bersih catatan lama (>1 hari)
        $pdo->prepare("DELETE FROM login_attempts WHERE attempted_at < ?")->execute([time() - 86400]);
    } catch (Throwable $e) {
        error_log('login_record_failure: ' . $e->getMessage());
    }
}

function login_clear_failures(PDO $pdo, $username) {
    try {
        $pdo->prepare("DELETE FROM login_attempts WHERE ip = ? OR username = ?")
            ->execute([client_ip(), login_norm_user($username)]);
    } catch (Throwable $e) {
        error_log('login_clear_failures: ' . $e->getMessage());
    }
}

// ==========================================================================
// PENCOCOKAN NAMA TIM (dipakai halaman import jadwal bola)
// Dibungkus function_exists supaya tidak bentrok kalau football_sync.php
// masih ikut dimuat di halaman lain.
// ==========================================================================

// "Real Madrid CF" == "Real Madrid", "Atlético" == "Atletico", dst.
if (!function_exists('fb_sync_norm')) {
    function fb_sync_norm(string $s): string {
        $s = strtolower($s);
        $t = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s);
        if ($t !== false && $t !== '') $s = strtolower($t);
        $s = preg_replace('/\b(cf|fc|afc|club|de)\b/', ' ', $s);
        return preg_replace('/[^a-z0-9]+/', '', $s);
    }
}

// Nama sama, atau salah satu memuat yang lain ("Persib" ~ "Persib Bandung")
if (!function_exists('fb_sync_same_team')) {
    function fb_sync_same_team(string $a, string $b): bool {
        $a = fb_sync_norm($a);
        $b = fb_sync_norm($b);
        if ($a === '' || $b === '') return false;
        if ($a === $b) return true;
        $short = strlen($a) <= strlen($b) ? $a : $b;
        $long  = $short === $a ? $b : $a;
        return strlen($short) >= 5 && strpos($long, $short) !== false;
    }
}

// Cari baris yang sudah ada: tim sama (urutan sama) dan selisih tanggal <= 30 hari
if (!function_exists('fb_sync_find')) {
    function fb_sync_find(array $existing, string $home, string $away, int $ts): ?int {
        foreach ($existing as $k => $row) {
            if (fb_sync_same_team($row['home_team'], $home) && fb_sync_same_team($row['away_team'], $away)
                && abs(strtotime($row['match_date']) - $ts) <= 30 * 86400) return $k;
        }
        return null;
    }
}