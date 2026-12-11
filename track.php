<?php
// track.php  (taruh di folder ROOT website, sejajar dengan folder admin/ dan config/)
// Mencatat kunjungan artikel & klik share. Tidak menyimpan IP asli.
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';   // untuk membaca sesi login admin
date_default_timezone_set('Asia/Jakarta');

if (!defined('TRACK_SECRET')) define('TRACK_SECRET', DB_NAME . '|' . DB_PASS);   // diatur di config/database.php

header('Cache-Control: no-store');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit; }

function done() { http_response_code(204); exit; }

// Hanya dari website sendiri
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
$my_host = preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? '');
if ($origin !== '' && parse_url($origin, PHP_URL_HOST) !== $my_host) done();

// Kunjungan admin yang sedang login tidak dihitung (supaya angka tidak tercampur)
$is_admin = !empty($_SESSION['user_id']);
session_write_close();
if ($is_admin) done();

$ua = substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 300);
if ($ua === '' || preg_match('/bot|crawl|spider|slurp|preview|headless|curl|wget|python|monitor|lighthouse|facebookexternalhit/i', $ua)) done();

$type    = $_POST['type'] ?? 'view';
$post_id = (int)($_POST['post_id'] ?? 0);
if ($post_id <= 0 || !in_array($type, ['view', 'share'], true)) done();

try {
    $q = $pdo->prepare("SELECT id FROM posts WHERE id = ? AND status = 'published'");
    $q->execute([$post_id]);
    if (!$q->fetch()) done();

    // ID pengunjung anonim, berganti tiap hari
    $ip      = $_SERVER['REMOTE_ADDR'] ?? '';
    $visitor = substr(hash_hmac('sha256', $ip . '|' . $ua . '|' . date('Y-m-d'), TRACK_SECRET), 0, 16);
    $now     = date('Y-m-d H:i:s');

    if ($type === 'view') {
        // Refresh / buka ulang dalam 30 menit tidak dihitung lagi
        $d = $pdo->prepare("SELECT 1 FROM post_views WHERE post_id = ? AND visitor = ? AND viewed_at > ? LIMIT 1");
        $d->execute([$post_id, $visitor, date('Y-m-d H:i:s', time() - 1800)]);
        if ($d->fetch()) done();

        $device = 'desktop';
        if (preg_match('/ipad|tablet/i', $ua)) $device = 'tablet';
        elseif (preg_match('/mobi|android|iphone/i', $ua)) $device = 'mobile';

        // Rapikan asal pengunjung
        $ref = null;
        $host = strtolower((string)parse_url((string)($_POST['ref'] ?? ''), PHP_URL_HOST));
        $host = preg_replace('/^(www|m|l|lm)\./', '', $host);
        $self = preg_replace('/^www\./', '', strtolower(preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? '')));
        if ($host !== '' && $host !== $self) {
            $map = ['google' => 'Google', 'bing' => 'Bing', 'facebook' => 'Facebook', 'instagram' => 'Instagram',
                    't.co' => 'X / Twitter', 'twitter' => 'X / Twitter', 'x.com' => 'X / Twitter',
                    'whatsapp' => 'WhatsApp', 'wa.me' => 'WhatsApp', 'tiktok' => 'TikTok',
                    'youtube' => 'YouTube', 'telegram' => 'Telegram', 't.me' => 'Telegram', 'linkedin' => 'LinkedIn'];
            $ref = substr($host, 0, 100);
            foreach ($map as $needle => $label) {
                if (strpos($host, $needle) !== false) { $ref = $label; break; }
            }
        }

        $pdo->prepare("INSERT INTO post_views (post_id, visitor, referrer, device, viewed_at) VALUES (?,?,?,?,?)")
            ->execute([$post_id, $visitor, $ref, $device, $now]);
    } else {
        $allowed  = ['whatsapp','facebook','x','telegram','linkedin','threads','instagram','copy','native','other'];
        $platform = strtolower(trim((string)($_POST['platform'] ?? 'other')));
        if (!in_array($platform, $allowed, true)) $platform = 'other';

        // Anti spam klik: 1x per orang / artikel / platform per menit
        $d = $pdo->prepare("SELECT 1 FROM post_shares WHERE post_id = ? AND visitor = ? AND platform = ? AND shared_at > ? LIMIT 1");
        $d->execute([$post_id, $visitor, $platform, date('Y-m-d H:i:s', time() - 60)]);
        if ($d->fetch()) done();

        $pdo->prepare("INSERT INTO post_shares (post_id, platform, visitor, shared_at) VALUES (?,?,?,?)")
            ->execute([$post_id, $platform, $visitor, $now]);
    }
} catch (Throwable $e) {
    error_log('track.php: ' . $e->getMessage());
}
done();
