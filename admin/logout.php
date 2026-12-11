<?php
// admin/logout.php
require_once '../includes/functions.php';

// Logout hanya lewat POST + token CSRF, supaya tidak bisa dipicu dari halaman/situs lain (mis. lewat <img src="logout.php">)
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
    header("Location: index.php");
    exit;
}

// Hancurkan semua sesi
$_SESSION = array();
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', [
        'expires'  => time() - 42000,
        'path'     => $params['path'],
        'domain'   => $params['domain'],
        'secure'   => $params['secure'],
        'httponly' => $params['httponly'],
        'samesite' => $params['samesite'] ?? 'Lax',
    ]);
}
session_destroy();

// Redirect ke login
header("Location: login.php");
exit;