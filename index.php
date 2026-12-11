<?php
// frihantara/index.php
require_once 'config/database.php';

// Centang verified oranye untuk author (satu bentuk di semua halaman)
if (!function_exists('fr_verified')) {
    function fr_verified($cls = '') {
        return '<svg class="fr-vf' . ($cls !== '' ? ' ' . $cls : '') . '" viewBox="0 0 24 24" role="img" aria-label="Terverifikasi"><title>Terverifikasi</title>'
             . '<rect x="4" y="4" width="16" height="16" rx="3.5" fill="#ff7a00"/><rect x="4" y="4" width="16" height="16" rx="3.5" fill="#ff7a00" transform="rotate(45 12 12)"/>'
             . '<path d="M8 12.4l2.8 2.8 5.4-5.8" fill="none" stroke="#fff" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round"/></svg>';
    }
}

// Data profil (tetap, tidak lagi diambil dari database)
$first_name = 'FRIHAN';
$bio = 'Notes on racing, football, films, and everything in between.';

// Zona waktu WIB dipaksa (sama seperti football/index.php) supaya jadwal, "H-n", LIVE & countdown selalu benar
date_default_timezone_set('Asia/Jakarta');

// Ambil 3 Artikel Terbaru
// Dengan data author (nama, slug, foto); kalau tabel authors belum ada otomatis pakai query lama
$stmt = false;
// Urutan percobaan: dengan kolom verified, lalu tanpa verified (kolom belum dibuat), lalu query lama
foreach ([
    "SELECT p.*, a.slug AS author_slug, a.name AS author_name, a.avatar AS author_avatar, a.verified AS author_verified
        FROM posts p LEFT JOIN authors a ON a.id = p.author_id WHERE p.status = 'published' ORDER BY p.created_at DESC LIMIT 3",
    "SELECT p.*, a.slug AS author_slug, a.name AS author_name, a.avatar AS author_avatar
        FROM posts p LEFT JOIN authors a ON a.id = p.author_id WHERE p.status = 'published' ORDER BY p.created_at DESC LIMIT 3",
] as $q_try) {
    try { $stmt = $pdo->query($q_try); } catch (Throwable $e) { $stmt = false; }
    if ($stmt) break;
}
if (!$stmt) $stmt = $pdo->query("SELECT * FROM posts WHERE status = 'published' ORDER BY created_at DESC LIMIT 3");
$latest_posts = $stmt->fetchAll();

// Ambil Data Olahraga (2 Klub & 2 Driver F1 favorit)
$teams = $pdo->query("SELECT * FROM football_teams LIMIT 2")->fetchAll();
$drivers = $pdo->query("SELECT * FROM f1_drivers LIMIT 2")->fetchAll();

/* ==========================================================================
   HELPER JADWAL (nama diawali "home_" supaya tidak bentrok dengan header.php)
   ========================================================================== */

// Ambil nilai pertama yang ada dari beberapa kemungkinan nama kolom
function home_pick(array $row, array $keys, $default = '') {
    foreach ($keys as $k) {
        if (isset($row[$k]) && $row[$k] !== '') return $row[$k];
    }
    return $default;
}

// ---------- JADWAL: blok per-3 (sama logikanya dengan halaman football & f1, tapi 3 per blok) ----------
// Pecah semua jadwal jadi blok isi 3. Tampilkan blok pertama yang MASIH ada pertandingan belum selesai.
// Begitu ke-3 jadwal di blok itu selesai semua, otomatis pindah ke 3 jadwal berikutnya.
function home_chunk_active(array $rows, callable $end_fn, int $size = 3): array {
    $now = time();
    foreach (array_chunk($rows, $size) as $chunk) {
        foreach ($chunk as $r) {
            if ($end_fn($r) >= $now) return $chunk;
        }
    }
    return [];
}

function home_football_block(PDO $pdo, int $size = 3): array {
    try {
        $rows = $pdo->query("SELECT * FROM football_matches ORDER BY match_date ASC")->fetchAll();
    } catch (Throwable $e) {
        return []; // jangan sampai homepage error gara-gara jadwal
    }
    // selesai = 2 jam setelah kickoff (sama seperti halaman football)
    return home_chunk_active($rows, function ($m) { return strtotime($m['match_date']) + (2 * 3600); }, $size);
}

function home_f1_block(PDO $pdo, int $size = 3): array {
    try {
        $rows = $pdo->query("SELECT * FROM f1_races ORDER BY race_time ASC")->fetchAll();
    } catch (Throwable $e) {
        return [];
    }
    // selesai = 2,5 jam setelah main race (sama seperti halaman f1)
    return home_chunk_active($rows, function ($r) { return strtotime($r['race_time']) + (2.5 * 3600); }, $size);
}

// Status pertandingan bola (salinan getFrontendMatchStatus di football/index.php)
function home_match_status($datetime_str): array {
    $match_time = strtotime($datetime_str);
    $now = time();
    $end_time = $match_time + (2 * 3600);
    if ($now < $match_time) {
        return date('Y-m-d', $match_time) === date('Y-m-d', $now)
            ? ['text' => 'HARI INI, ' . date('H:i', $match_time) . ' WIB', 'class' => 'status-today']
            : ['text' => date('d M Y, H:i', $match_time), 'class' => 'status-upcoming'];
    } elseif ($now <= $end_time) {
        return ['text' => 'SEDANG MAIN', 'class' => 'status-live'];
    }
    return ['text' => 'SELESAI', 'class' => 'status-finished'];
}

// Daftar sesi satu weekend F1 + statusnya (salinan pg_f1_sessions di f1/index.php)
function home_f1_defs(array $r): array {
    if (!empty($r['is_sprint'])) {
        return [['FP1', 'fp1_time', 3600], ['Sprint Qualifying', 'sprint_quali_time', 3000], ['Sprint', 'sprint_time', 2400],
                ['Qualifying', 'quali_time', 3600], ['Race', 'race_time', 9000]];
    }
    return [['FP1', 'fp1_time', 3600], ['FP2', 'fp2_time', 3600], ['FP3', 'fp3_time', 3600],
            ['Qualifying', 'quali_time', 3600], ['Race', 'race_time', 9000]];
}
function home_f1_sessions(array $r): array {
    $now = time();
    $out = [];
    foreach (home_f1_defs($r) as $d) {
        if (empty($r[$d[1]])) continue;
        $t = strtotime($r[$d[1]]);
        if (!$t) continue;
        $out[] = ['name' => $d[0], 'ts' => $t, 'end' => $t + $d[2]];
    }
    usort($out, function ($a, $b) { return $a['ts'] <=> $b['ts']; });
    $marked = false;
    foreach ($out as &$s) {
        if ($now > $s['end'])      { $s['state'] = 'done'; }
        elseif ($now >= $s['ts'])  { $s['state'] = 'live'; $marked = true; }
        elseif (!$marked)          { $s['state'] = 'next'; $marked = true; }
        else                       { $s['state'] = 'later'; }
    }
    unset($s);
    return $out;
}
// Status weekend F1 (salinan getSmartF1WeekendStatus di f1/index.php)
function home_f1_status(array $r): array {
    $now = time();
    $today = date('Y-m-d', $now);
    foreach (home_f1_sessions($r) as $s) {
        if ($now >= $s['ts'] && $now <= $s['end']) return ['text' => 'LIVE: ' . $s['name'], 'class' => 'status-live'];
        if ($now < $s['ts']) {
            return date('Y-m-d', $s['ts']) === $today
                ? ['text' => 'BERIKUTNYA: ' . $s['name'] . ' (Hari Ini, ' . date('H:i', $s['ts']) . ')', 'class' => 'status-today']
                : ['text' => 'BERIKUTNYA: ' . $s['name'] . ' (' . date('d M, H:i', $s['ts']) . ')', 'class' => 'status-upcoming'];
        }
    }
    return ['text' => 'WEEKEND SELESAI', 'class' => 'status-finished'];
}

function home_date($ts): array {
    $m = ['JAN','FEB','MAR','APR','MEI','JUN','JUL','AGU','SEP','OKT','NOV','DES'];
    return ['day' => date('d', $ts), 'mon' => $m[(int)date('n', $ts) - 1] . ' ' . date('Y', $ts), 'time' => date('H:i', $ts) . ' WIB'];
}
function home_badge($class, $ts, bool $f1 = false): string {
    if ($class === 'status-live') return 'LIVE';
    if ($class === 'status-finished') return 'SELESAI';
    if ($f1 && $class === 'status-today') return 'SESI HARI INI';
    $days = (int) floor((strtotime(date('Y-m-d', $ts)) - strtotime('today')) / 86400);
    return $days > 0 ? 'H-' . $days : 'HARI INI';
}
function home_session_list(array $sessions, string $cls): string {
    $html = '<ul class="' . $cls . '">';
    foreach ($sessions as $s) {
        $d = home_date($s['ts']);
        $html .= '<li class="' . $s['state'] . '"><span>' . htmlspecialchars($s['name']) . '</span><span>' . $d['day'] . ' ' . substr($d['mon'], 0, 3) . ' &bull; ' . $d['time'] . '</span></li>';
    }
    return $html . '</ul>';
}

// Warna klub favorit dari kolom "color" di admin (sama seperti football/index.php)
function home_safe_color($c): string {
    $c = trim((string)$c);
    return ($c !== '' && strlen($c) <= 40 && preg_match('/^[#a-zA-Z0-9(),.% ]+$/', $c)) ? $c : '#ff3300';
}
function home_fav_color($name, array $teams): ?string {
    $n = strtolower(trim((string)$name));
    if ($n === '') return null;
    foreach ($teams as $t) {
        $f = strtolower(trim((string)$t['name']));
        if ($f !== '' && (strpos($n, $f) !== false || strpos($f, $n) !== false)) return home_safe_color($t['color'] ?? '');
    }
    return null;
}
// Warna teks yang terbaca di atas warna tim (kuning -> hitam, merah/biru -> putih)
function home_ink(string $c): string {
    if (preg_match('/^#([0-9a-f]{3}|[0-9a-f]{6})$/i', $c, $mm)) {
        $h = $mm[1]; if (strlen($h) === 3) $h = $h[0].$h[0].$h[1].$h[1].$h[2].$h[2];
        $lum = (0.299 * hexdec(substr($h,0,2)) + 0.587 * hexdec(substr($h,2,2)) + 0.114 * hexdec(substr($h,4,2))) / 255;
        return $lum > 0.6 ? '#111111' : '#ffffff';
    }
    return '#ffffff';
}

// Warna khas klub / tim F1 (bisa juga diisi lewat kolom "color" di database kalau ada)
function home_brand_color($name, array $row = []): string {
    $c = home_pick($row, ['color', 'team_color', 'brand_color', 'accent_color']);
    if ($c && preg_match('/^#[0-9a-fA-F]{3,8}$/', $c)) return $c;

    $map = [
        'real madrid' => '#febe10', 'persib' => '#0057b8', 'barcelona' => '#a50044',
        'manchester united' => '#da291c', 'liverpool' => '#c8102e', 'arsenal' => '#ef0107',
        'chelsea' => '#034694', 'manchester city' => '#6cabdd', 'persija' => '#f26522',
        'red bull' => '#1e41ff', 'manor' => '#d4161c', 'ferrari' => '#dc0000',
        'mercedes' => '#00a19c', 'mclaren' => '#ff8000', 'aston martin' => '#006f62',
        'alpine' => '#0090ff', 'williams' => '#005aff',
        'racing bulls' => '#6692ff', 'haas' => '#b6babd', 'sauber' => '#52e252', 'cadillac' => '#8a8d8f',
    ];
    $n = strtolower((string)$name);
    foreach ($map as $key => $hex) {
        if ($n !== '' && strpos($n, $key) !== false) return $hex;
    }
    return '#ff3300';
}

// Data jadwal: satu blok berisi 3 jadwal (football & F1 masing-masing)
$fb_block = home_football_block($pdo, 3);
$fb_next = null; $fb_rest = [];
foreach ($fb_block as $fb_m) {
    $fb_item = ['m' => $fb_m, 'st' => home_match_status($fb_m['match_date']), 'ts' => strtotime($fb_m['match_date'])];
    if ($fb_next === null && $fb_item['st']['class'] !== 'status-finished') { $fb_next = $fb_item; } else { $fb_rest[] = $fb_item; }
}
$f1_block = home_f1_block($pdo, 3);
$f1_next = null; $f1_rest = [];
foreach ($f1_block as $f1_r) {
    $f1_item = ['r' => $f1_r, 'st' => home_f1_status($f1_r), 'ts' => strtotime($f1_r['race_time']), 'sessions' => home_f1_sessions($f1_r)];
    if ($f1_next === null && $f1_item['st']['class'] !== 'status-finished') { $f1_next = $f1_item; } else { $f1_rest[] = $f1_item; }
}

// Ambil 3 foto gallery terbaru (jangan sampai homepage error kalau tabel belum ada)
try {
    $latest_gallery = $pdo->query("SELECT * FROM gallery ORDER BY created_at DESC LIMIT 3")->fetchAll();
} catch (Throwable $e) {
    $latest_gallery = [];
}

// Ambil 1 teratas untuk tiap kategori: film, series, aktor (sisanya lewat tombol Lihat lebih banyak): film, series, aktor (jangan sampai homepage error kalau tabel belum ada)
$home_cinema = ['film' => [], 'series' => [], 'actor' => []];
$home_cinema_labels = ['film' => 'Film', 'series' => 'Series', 'actor' => 'Aktor'];
foreach (array_keys($home_cinema) as $ct) {
    try {
        $st_c = $pdo->prepare("SELECT * FROM film_favorites WHERE type = ? ORDER BY rank_no ASC, id ASC LIMIT 1");
        $st_c->execute([$ct]);
        $home_cinema[$ct] = $st_c->fetchAll();
    } catch (Throwable $e) {
        $home_cinema[$ct] = [];
    }
}
$home_cinema_any = (count($home_cinema['film']) + count($home_cinema['series']) + count($home_cinema['actor'])) > 0;

// Ambil 1 teratas untuk tiap kategori musik: lagu, artis, album (sisanya lewat tombol Lihat lebih banyak)
$home_music = ['song' => [], 'artist' => [], 'album' => []];
$home_music_labels = ['song' => 'Lagu', 'artist' => 'Artis', 'album' => 'Album'];
foreach (array_keys($home_music) as $mt) {
    try {
        $st_m = $pdo->prepare("SELECT * FROM music_favorites WHERE type = ? ORDER BY rank_no ASC, id ASC LIMIT 1");
        $st_m->execute([$mt]);
        $home_music[$mt] = $st_m->fetchAll();
    } catch (Throwable $e) {
        $home_music[$mt] = [];
    }
}
$home_music_any = (count($home_music['song']) + count($home_music['artist']) + count($home_music['album'])) > 0;

/* ==========================================================================
   JADWAL SHOLAT (Kuningan, WIB) — Aladhan API metode 20 (Kemenag RI)
   Cache memakai folder yang sama dengan sholat/index.php (sholat/cache/)
   ========================================================================== */
function home_sholat_month(int $y, int $m): ?array {
    $dir  = __DIR__ . '/sholat/cache';
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
    $file = sprintf('%s/kuningan_%04d-%02d.json', $dir, $y, $m);

    if (is_file($file) && filemtime($file) > time() - 7 * 86400) {
        $c = json_decode((string)file_get_contents($file), true);
        if (is_array($c) && $c) return $c;
    }

    $url = 'https://api.aladhan.com/v1/calendarByCity/' . $y . '/' . $m . '?city=Kuningan&country=Indonesia&method=20';
    $raw = false;
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 5, CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_FOLLOWLOCATION => true]);
        $raw = curl_exec($ch);
        curl_close($ch);
    } else {
        $raw = @file_get_contents($url, false, stream_context_create(['http' => ['timeout' => 5]]));
    }

    $res = $raw ? json_decode($raw, true) : null;
    if (is_array($res) && ($res['code'] ?? 0) == 200 && !empty($res['data'])) {
        $days = [];
        foreach ($res['data'] as $row) {
            $t = $row['timings']; $h = $row['date']['hijri'];
            $cl = function ($k) use ($t) { return substr(trim($t[$k]), 0, 5); };
            $days[(int)$row['date']['gregorian']['day']] = [
                'Imsak' => $cl('Imsak'), 'Fajr' => $cl('Fajr'), 'Sunrise' => $cl('Sunrise'),
                'Dhuhr' => $cl('Dhuhr'), 'Asr' => $cl('Asr'), 'Maghrib' => $cl('Maghrib'), 'Isha' => $cl('Isha'),
                'hijri' => $h['day'] . ' ' . $h['month']['en'] . ' ' . $h['year'] . ' H',
            ];
        }
        @file_put_contents($file, json_encode($days), LOCK_EX);
        return $days;
    }

    // API gagal: pakai cache lama (kalau ada) dan tunda percobaan berikutnya 1 jam
    if (is_file($file)) {
        $old = json_decode((string)file_get_contents($file), true);
        if (is_array($old) && $old) { @touch($file, time() - 7 * 86400 + 3600); return $old; }
    }
    return null;
}

// Susun data untuk tampilan (semua variabel diawali "pray_" supaya tidak bentrok)
$pray_tz    = new DateTimeZone('Asia/Jakarta');
$pray_now   = new DateTime('now', $pray_tz);
$pray_t     = $pray_now->getTimestamp();
$pray_ymd   = $pray_now->format('Y-m-d');
$pray_month = home_sholat_month((int)$pray_now->format('Y'), (int)$pray_now->format('n'));
$pray_today = $pray_month[(int)$pray_now->format('j')] ?? null;
$pray_items = [];
$pray_next  = null;
$pray_names = [
    'Fajr' => ['Subuh', 'الفجر'], 'Dhuhr' => ['Dzuhur', 'الظهر'], 'Asr' => ['Ashar', 'العصر'],
    'Maghrib' => ['Maghrib', 'المغرب'], 'Isha' => ['Isya', 'العشاء'],
];
$pray_friday = ($pray_now->format('w') === '5');
$pray_days   = ['Minggu','Senin','Selasa','Rabu','Kamis','Jumat','Sabtu'];
$pray_mons   = ['Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
$pray_date   = $pray_days[(int)$pray_now->format('w')] . ', ' . $pray_now->format('j') . ' ' . $pray_mons[(int)$pray_now->format('n') - 1] . ' ' . $pray_now->format('Y');

if ($pray_today) {
    foreach ($pray_names as $k => $n) {
        $ts = (new DateTime($pray_ymd . ' ' . $pray_today[$k], $pray_tz))->getTimestamp();
        $pray_items[$k] = ['ts' => $ts, 'time' => $pray_today[$k], 'name' => $n[0], 'ar' => $n[1]];
    }
    foreach ($pray_items as $k => $it) {
        if ($it['ts'] > $pray_t) { $pray_next = $it + ['key' => $k, 'tomorrow' => false]; break; }
    }
    if ($pray_next === null) { // semua sudah lewat -> Subuh besok
        $tm  = (clone $pray_now)->modify('+1 day');
        $tmM = ($tm->format('n') === $pray_now->format('n')) ? $pray_month : home_sholat_month((int)$tm->format('Y'), (int)$tm->format('n'));
        $tmD = $tmM[(int)$tm->format('j')] ?? null;
        if ($tmD) {
            $pray_next = ['key' => 'Fajr', 'tomorrow' => true, 'name' => 'Subuh', 'ar' => 'الفجر', 'time' => $tmD['Fajr'],
                          'ts' => (new DateTime($tm->format('Y-m-d') . ' ' . $tmD['Fajr'], $pray_tz))->getTimestamp()];
        }
    }
}

include 'includes/header.php';
include 'includes/preloader.php'; // layar loading (sekali per sesi)
?>

<style>
    /* ==========================================================================
       SUPER INTERACTIVE HOMEPAGE (EDITORIAL BRUTALIST PRO)
       ========================================================================== */
    
    /* Matikan "scroll anchoring" Safari: tiap detik hitung mundur memperbarui halaman,
       lalu Safari ikut menggeser posisi scroll sendiri -> halaman "tek tek" naik padahal sedang diam. */
    html, body { overflow-anchor: none; }

    :root {
        /* Fallbacks in case header.php doesn't have them */
        --font-heading: 'Helvetica Neue', Helvetica, Arial, sans-serif;
        --font-body: monospace;
        --text-main: #111111;
        --text-muted: #666666;
        --accent-color: #ff3300;
        --surface-color: #ffffff;
        --border-color: #e5e5e5;
        --border-dark: #111111;
    }

    /* HERO SECTION - PRO UPGRADE */
    .hero-section { 
        position: relative;
        min-height: 90vh;
        min-height: 90svh; /* iPhone: tinggi stabil walau bar Safari naik-turun */
        min-height: var(--hero-h, 90svh); /* dikunci px lewat JS: Safari tidak punya scroll anchoring, jadi hero yang berubah tinggi = konten di bawahnya loncat */
        display: flex; 
        flex-direction: column; 
        justify-content: space-between;
        padding: 40px 0 0 0; 
        border-bottom: 2px solid var(--border-dark);
        background-color: var(--surface-color);
        overflow: hidden;
    }

    /* Subtle Dot Background for Depth */
    .hero-bg-pattern {
        position: absolute;
        top: 0; left: 0; width: 100%; height: 100%;
        background-image: radial-gradient(var(--border-color) 1.5px, transparent 1.5px);
        background-size: 30px 30px;
        opacity: 0.6;
        z-index: 0;
        pointer-events: none;
    }

    .hero-container {
        position: relative;
        z-index: 1;
        flex: 1;
        display: flex;
        flex-direction: column;
        justify-content: center;
        padding: 0 5%;
    }

    /* Top Bar in Hero */
    .hero-top-bar {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding-bottom: 20px;
        border-bottom: 2px solid var(--border-dark);
        margin-bottom: 60px;
        font-family: var(--font-body);
        text-transform: uppercase;
        font-size: 13px;
        letter-spacing: 1px;
        font-weight: 600;
        animation: fadeDown 1s cubic-bezier(0.16, 1, 0.3, 1) forwards;
        opacity: 0;
    }

    /* Pulse Status Indicator */
    .hero-status {
        display: flex;
        align-items: center;
        gap: 10px;
        color: var(--text-main);
    }
    .status-dot {
        width: 10px;
        height: 10px;
        background-color: var(--accent-color);
        border-radius: 50%;
        position: relative;
    }
    .status-dot::after {
        content: '';
        position: absolute;
        top: -4px; left: -4px; right: -4px; bottom: -4px;
        border-radius: 50%;
        border: 1px solid var(--accent-color);
        animation: pulse 2s linear infinite;
    }

    /* Main Hero Typography */
    .hero-title-wrapper {
        overflow: hidden;
        margin-bottom: 20px;
    }
    
    .hero-title { 
        font-family: var(--font-heading); 
        font-size: clamp(56px, 18vw, 250px); /* min diturunkan: di iPhone (Helvetica Neue lebih lebar) huruf terakhir tidak terpotong */ 
        font-weight: 900; 
        line-height: 0.8; 
        letter-spacing: -0.04em; 
        color: var(--text-main); 
        margin: 0;
        text-transform: uppercase;
        transition: 0.5s cubic-bezier(0.25, 1, 0.5, 1); 
        cursor: crosshair; 
        transform: translateY(100%);
        animation: slideUp 1s cubic-bezier(0.16, 1, 0.3, 1) forwards;
        animation-delay: 0.2s;
    }
    
    /* Elegant Hover Effect */
    @media (hover: hover) {
        .hero-title:hover {
            color: transparent;
            -webkit-text-stroke: 2px var(--border-dark);
            text-shadow: 10px 10px 0px rgba(0,0,0,0.05);
        }
    }
    
    .hero-title .accent {
        color: var(--accent-color);
        -webkit-text-stroke: 0;
    }

    /* Bottom section of hero */
    .hero-bottom-grid {
        display: grid;
        grid-template-columns: 1fr;
        gap: 40px;
        margin-top: auto;
        padding: 40px 0;
        border-top: 2px solid var(--border-dark);
        animation: fadeUp 1s cubic-bezier(0.16, 1, 0.3, 1) forwards;
        animation-delay: 0.4s;
        opacity: 0;
    }
    @media (min-width: 768px) {
        .hero-bottom-grid {
            grid-template-columns: auto 1fr;
            align-items: end;
        }
    }

    .hero-bio { 
        font-size: clamp(16px, 2vw, 20px); 
        max-width: 500px; 
        line-height: 1.6; 
        color: var(--text-muted); 
        margin: 0; 
        font-family: var(--font-body); 
        justify-self: end;
        text-align: right;
    }

    .scroll-indicator {
        display: flex;
        flex-direction: column;
        align-items: flex-start;
        gap: 10px;
        font-family: var(--font-body);
        font-size: 12px;
        text-transform: uppercase;
        font-weight: 700;
        letter-spacing: 2px;
    }
    .scroll-line {
        width: 2px;
        height: 60px;
        background: var(--text-main);
        position: relative;
        overflow: hidden;
    }
    .scroll-line::after {
        content: '';
        position: absolute;
        top: -100%; left: 0; width: 100%; height: 100%;
        background: var(--surface-color);
        animation: scrollLine 2s cubic-bezier(0.77, 0, 0.175, 1) infinite;
    }

    /* Animations */
    @keyframes slideUp { to { transform: translateY(0); } }
    @keyframes fadeUp { from { opacity: 0; transform: translateY(20px); } to { opacity: 1; transform: translateY(0); } }
    @keyframes fadeDown { from { opacity: 0; transform: translateY(-20px); } to { opacity: 1; transform: translateY(0); } }
    @keyframes pulse { 0% { transform: scale(1); opacity: 1; } 100% { transform: scale(2.5); opacity: 0; } }
    @keyframes scrollLine { 0% { top: -100%; } 50% { top: 100%; } 100% { top: 100%; } }

    /* MARQUEE */
    .marquee-container { width: 100%; overflow: hidden; background: var(--text-main); color: var(--surface-color); padding: 20px 0; border-bottom: 2px solid var(--border-dark); }
    .marquee-content { display: flex; width: max-content; will-change: transform; white-space: nowrap; animation: marquee 20s linear infinite; font-family: var(--font-body); font-weight: 700; text-transform: uppercase; font-size: 16px; letter-spacing: 2px; }
    .marquee-content span { margin: 0 40px; display: flex; align-items: center; }
    .marquee-content span.dot { font-size: 10px; color: var(--accent-color); }
    @keyframes marquee { 0% { transform: translateX(0); } 100% { transform: translateX(-50%); } }

    /* SECTION HEADERS */
    .section-header { display: flex; justify-content: space-between; align-items: flex-end; border-bottom: 2px solid var(--border-dark); padding-bottom: 20px; margin-bottom: 50px; }
    .section-title { font-family: var(--font-heading); font-size: clamp(32px, 5vw, 48px); font-weight: 900; line-height: 1; margin: 0; text-transform: uppercase; letter-spacing: -1px; }
    
    /* BLOG LIST (disamakan dengan halaman blog/) */
    .blog-item {
        display: grid;
        grid-template-columns: 1fr;
        gap: 16px;
        padding: 32px 0;
        border-bottom: 1px solid var(--border-color);
        transition: background 0.4s ease, border-color 0.4s ease;
        position: relative;
        text-decoration: none;
    }

    @media (min-width: 768px) {
        .blog-item {
            grid-template-columns: 200px minmax(0, 1fr) auto;
            gap: 40px;
            align-items: center;
            padding: 40px 0;
        }
    }

    .blog-img-wrapper {
        width: 100%; height: 230px;
        overflow: hidden;
        border: 2px solid var(--border-dark);
    }

    @media (min-width: 768px) {
        .blog-img-wrapper { width: 200px; height: 130px; }
    }

    .blog-img {
        display: block;
        width: 100%; height: 100%;
        object-fit: cover;
        filter: grayscale(100%);
        transition: 0.7s cubic-bezier(0.25, 1, 0.5, 1);
    }

    /* Baris meta: tanggal (kiri) | kategori (tengah) | author (kanan). Satu baris di HP, tab, dan PC.
       Kategori panjang tetap di kolom tengah dan turun baris DI DALAM pilnya (tanpa titik-titik), baris meta tidak pecah. */
    .blog-body { display: flex; flex-direction: column; gap: 16px; min-width: 0; }
    @media (min-width: 768px) { .blog-body { gap: 14px; } }
    .blog-meta {
        display: grid; grid-template-columns: auto minmax(0, 1fr) auto;
        align-items: center; column-gap: 12px; min-width: 0;
    }
    .blog-meta .blog-date   { grid-column: 1; white-space: nowrap; }
    .blog-meta .blog-cat    { grid-column: 2; justify-self: center; max-width: 100%; min-width: 0; white-space: normal; text-align: center; line-height: 1.25; overflow-wrap: anywhere; }
    .blog-meta .blog-author { grid-column: 3; justify-self: end; max-width: 52vw; min-width: 0; }
    @media (max-width: 600px) {
        .blog-meta { column-gap: 8px; }
        .blog-meta .blog-date { font-size: 12px; }
        .blog-meta .blog-cat { font-size: 10px; letter-spacing: 0.5px; padding: 4px 8px; }
        .blog-meta .blog-author { font-size: 11px; letter-spacing: 0; gap: 6px; }
        .blog-meta .blog-author .ba-av { width: 20px; height: 20px; }
    }
    @media (max-width: 360px) { .blog-meta .blog-author .ba-av { display: none; } }

    .blog-date {
        color: var(--text-muted);
        font-size: 14px;
        font-family: var(--font-body);
        text-transform: uppercase;
        font-weight: 700;
    }

    .blog-cat {
        display: inline-block;
        padding: 4px 10px;
        border: 2px solid var(--border-dark);
        font-family: var(--font-body); font-size: 11px; font-weight: 700; letter-spacing: 1px; text-transform: uppercase;
        color: var(--text-main);
        transition: 0.3s;
    }

    .blog-item-title {
        font-family: var(--font-heading);
        font-size: clamp(24px, 4vw, 42px);
        font-weight: 800;
        color: var(--text-main);
        margin: 0;
        transition: 0.3s;
        line-height: 1.1;
        letter-spacing: -1px;
    }

    .blog-arrow {
        font-size: 40px;
        color: var(--accent-color);
        opacity: 0;
        transform: translateX(-20px);
        transition: 0.4s ease;
        font-family: var(--font-body);
    }
    @media (max-width: 767px) { .blog-arrow { display: none; } }

    .blog-item:hover {
        border-bottom-color: var(--border-dark);
        background: #fafafa;
    }
    .blog-item:hover .blog-item-title { padding-left: 15px; }
    .blog-item:hover .blog-arrow { opacity: 1; transform: translateX(0); }
    .blog-item:hover .blog-img { filter: grayscale(0%); transform: scale(1.05); }
    .blog-item:hover .blog-cat { background: var(--border-dark); color: var(--surface-color); }

    /* ---------- AUTHOR di kartu (bisa diklik ke halaman author) ---------- */
    .blog-author {
        display: inline-flex; align-items: center; gap: 8px; max-width: 100%;
        font-family: var(--font-body); font-size: 12px; font-weight: 700; letter-spacing: 1px; text-transform: uppercase;
        color: var(--text-main); cursor: pointer; -webkit-tap-highlight-color: transparent;
    }
    .blog-author .ba-av {
        width: 22px; height: 22px; border-radius: 50%; flex: none; overflow: hidden;
        border: 2px solid var(--border-dark); background: #f3f3f3;
        display: inline-flex; align-items: center; justify-content: center;
        font-size: 10px; font-weight: 800; line-height: 1;
    }
    .blog-author .ba-av img { width: 100%; height: 100%; object-fit: cover; display: block; }
    .blog-author .ba-nm { border-bottom: 2px solid transparent; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; transition: 0.2s; }
    .blog-author[data-href]:hover .ba-nm, .blog-author[data-href]:focus-visible .ba-nm { color: var(--accent-color); border-bottom-color: var(--accent-color); }
    .blog-author:not([data-href]) { cursor: inherit; }
    .fr-vf { width: 16px; height: 16px; flex: none; display: inline-block; vertical-align: -3px; margin-left: 5px; }
    .blog-author .fr-vf { margin-left: -2px; width: 15px; height: 15px; vertical-align: middle; }
    @media (max-width: 600px) { .blog-author .fr-vf { width: 13px; height: 13px; margin-left: -1px; } }

    /* ==========================================================================
       LIHAT LEBIH BANYAK (tombol bawah daftar artikel & jadwal)
       ========================================================================== */
    .more-wrap { margin-top: 40px; }
    .more-btn {
        display: flex; align-items: center; justify-content: space-between; gap: 20px;
        width: 100%; padding: 18px 24px;
        border: 2px solid var(--border-dark); background: var(--surface-color); color: var(--text-main);
        font-family: var(--font-body); font-size: 13px; font-weight: 700; text-transform: uppercase; letter-spacing: 1px;
        text-decoration: none; transition: 0.3s ease;
    }
    @media (min-width: 768px) { .more-btn { display: inline-flex; width: auto; min-width: 280px; } }
    .more-btn span { display: inline-block; transition: transform 0.3s ease; }
    .more-btn:hover { background: var(--text-main); color: var(--surface-color); box-shadow: 6px 6px 0 var(--accent-color); transform: translate(-3px, -3px); }
    .more-btn:hover span { transform: translateX(8px); }

    /* ==========================================================================
       GALLERY TERBARU (3 foto, 1 besar + 2 kecil)
       ========================================================================== */
    .home-gallery { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; }
    .home-gal-item { position: relative; display: block; height: 100%; min-width: 0; min-height: 0; text-decoration: none; color: #fff; }
    .home-gal-item:nth-child(1) { grid-column: 1 / -1; }
    .home-gal-box {
        position: relative; overflow: hidden; height: 100%; aspect-ratio: 1 / 1;
        border: 2px solid var(--border-dark); background: var(--border-color);
        box-shadow: 5px 5px 0 var(--border-dark); transition: 0.3s ease;
    }
    .home-gal-item:nth-child(1) .home-gal-box { aspect-ratio: 4 / 3; }
    .home-gal-item:hover .home-gal-box { transform: translate(-4px, -4px); box-shadow: 10px 10px 0 var(--accent-color); }
    .home-gal-img {
        position: absolute; inset: 0;
        width: 100%; height: 100%; object-fit: cover; display: block;
        filter: grayscale(100%); transition: 0.6s cubic-bezier(0.25, 1, 0.5, 1);
    }
    .home-gal-item:hover .home-gal-img { filter: grayscale(0%); transform: scale(1.05); }

    /* Nomor di pojok + caption judul di bawah foto */
    .home-gal-num {
        position: absolute; top: 12px; left: 12px; z-index: 2;
        background: var(--surface-color); color: var(--text-main); border: 2px solid var(--border-dark);
        padding: 4px 10px; font-family: var(--font-body); font-size: 12px; font-weight: 700; letter-spacing: 1px;
    }
    .home-gal-new {
        position: absolute; top: 12px; right: 12px; z-index: 2;
        background: var(--accent-color); color: #fff; border: 2px solid var(--border-dark);
        padding: 4px 10px; font-family: var(--font-body); font-size: 11px; font-weight: 700; letter-spacing: 1px; text-transform: uppercase;
    }
    .home-gal-cap {
        position: absolute; left: 0; right: 0; bottom: 0; z-index: 2;
        padding: 40px 16px 14px;
        background: linear-gradient(to top, rgba(17,17,17,0.85), rgba(17,17,17,0));
        display: flex; align-items: flex-end; justify-content: space-between; gap: 12px;
    }
    .home-gal-title {
        font-family: var(--font-heading); font-weight: 900; text-transform: uppercase; letter-spacing: -0.5px; line-height: 1.05;
        font-size: 14px; margin: 0;
        display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden;
    }
    .home-gal-item:nth-child(1) .home-gal-title { font-size: clamp(18px, 4vw, 28px); }
    .home-gal-arrow { font-family: var(--font-body); font-size: 18px; line-height: 1; transition: transform 0.3s ease, color 0.3s ease; }
    .home-gal-item:hover .home-gal-arrow { transform: translateX(6px); color: var(--accent-color); }

    @media (min-width: 768px) {
        .home-gallery {
            grid-template-columns: minmax(0, 1.7fr) minmax(0, 1fr); grid-template-rows: minmax(0, 1fr) minmax(0, 1fr); gap: 30px;
            height: clamp(440px, 46vw, 640px);
        }
        .home-gal-item:nth-child(1) { grid-column: 1; grid-row: 1 / span 2; }
        .home-gal-item:nth-child(2) { grid-column: 2; grid-row: 1; }
        .home-gal-item:nth-child(3) { grid-column: 2; grid-row: 2; }
        .home-gal-box, .home-gal-item:nth-child(1) .home-gal-box { aspect-ratio: auto; box-shadow: 6px 6px 0 var(--border-dark); }
        .home-gal-title { font-size: 16px; }
        .home-gal-cap { padding: 50px 20px 18px; }
        /* kalau fotonya kurang dari 3 */
        .home-gallery.n1 { grid-template-columns: minmax(0, 1fr); grid-template-rows: minmax(0, 1fr); }
        .home-gallery.n1 .home-gal-item:nth-child(1) { grid-row: 1; }
        .home-gallery.n2 { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); grid-template-rows: minmax(0, 1fr); }
        .home-gallery.n2 .home-gal-item:nth-child(1) { grid-row: 1; }
        .home-gallery.n2 .home-gal-item:nth-child(2) { grid-column: 2; grid-row: 1; }
    }
    @media (max-width: 767px) {
        .home-gallery.n1 .home-gal-item:nth-child(1),
        .home-gallery.n2 .home-gal-item:nth-child(1) { grid-column: 1 / -1; }
    }

    /* ==========================================================================
       THE PASSIONS - KARTU SPESIAL (2 DRIVER & 2 KLUB)
       ========================================================================== */
    .passion-grid { display: grid; grid-template-columns: 1fr; gap: 40px; }
    .passion-box { border: 2px solid var(--border-dark); padding: 22px; background: var(--surface-color); display: flex; flex-direction: column; gap: 22px; }
    @media (min-width: 768px) { .passion-box { padding: 40px; } }
    .passion-label { align-self: flex-start; background: var(--border-dark); color: var(--surface-color); padding: 8px 16px; font-weight: 700; font-size: 12px; font-family: var(--font-body); text-transform: uppercase; letter-spacing: 1px; }

    /* Animasi muncul saat scroll DIMATIKAN di semua layar (sama seperti halaman lain). Kelas .reveal dibiarkan sebagai penanda saja. */
    .reveal, .reveal.in { opacity: 1; translate: none; }
    /* Transisi muncul untuk elemen yang baru diberi animasi scroll */
    .section-header.reveal, .passion-box.reveal, .more-wrap.reveal, .home-gallery.reveal, .cta-card.reveal {
        transition: opacity 0.7s ease var(--d, 0s), translate 0.7s ease var(--d, 0s);
    }
    .blog-item.reveal {
        transition: background 0.4s ease, border-color 0.4s ease,
                    opacity 0.7s ease var(--d, 0s), translate 0.7s ease var(--d, 0s);
    }


    /* =========================================================
       DRIVER CARD — poster style (warna tim, nomor raksasa, foto di depan)
       ========================================================= */
    .drv-card {
        --spot: var(--accent-color);
        position: relative; display: flex; flex-direction: column; overflow: hidden; isolation: isolate;
        border: 2px solid var(--border-dark); background: var(--surface-color);
        box-shadow: 10px 10px 0 var(--border-dark); outline: none; -webkit-tap-highlight-color: transparent;
        transition: transform 0.3s ease, box-shadow 0.35s ease, opacity 0.7s ease var(--d, 0s), translate 0.7s ease var(--d, 0s);
    }
    .drv-card:hover, .drv-card:focus-visible, .drv-card:active { transform: translate(-4px, -4px); box-shadow: 18px 18px 0 var(--spot); }

    .drv-stage {
        position: relative; container-type: inline-size; overflow: hidden; isolation: isolate;
        aspect-ratio: 4 / 4.6; background: var(--spot); border-bottom: 2px solid var(--border-dark);
    }
    /* titik-titik halftone, memudar ke bawah */
    .drv-dots {
        position: absolute; inset: 0; z-index: 0; pointer-events: none;
        background: radial-gradient(rgba(0, 0, 0, 0.2) 1.6px, transparent 1.7px) 0 0 / 16px 16px;
        -webkit-mask-image: linear-gradient(to bottom, #000 0%, transparent 60%); mask-image: linear-gradient(to bottom, #000 0%, transparent 60%);
    }
    /* nomor raksasa di belakang orang */
    .drv-num {
        position: absolute; left: 50%; top: 4%; z-index: 1; transform: translateX(-50%); pointer-events: none; white-space: nowrap;
        font-family: var(--font-heading); font-size: 70cqi; font-weight: 900; line-height: 0.85; letter-spacing: -0.06em;
        color: rgba(0, 0, 0, 0.1); -webkit-text-stroke: 3px rgba(0, 0, 0, 0.5);
        transition: color 0.5s ease, transform 0.6s cubic-bezier(0.16, 1, 0.3, 1);
    }
    .drv-card:hover .drv-num { color: rgba(0, 0, 0, 0.28); transform: translateX(-50%) scale(1.05); }
    /* foto pembalap di depan */
    .drv-photo {
        position: absolute; left: 50%; bottom: 0; z-index: 2; transform: translateX(-50%); display: block;
        height: 92%; width: auto; max-width: 100%; object-fit: contain; object-position: bottom center;
        -webkit-mask-image: linear-gradient(to bottom, #000 75%, transparent 100%); mask-image: linear-gradient(to bottom, #000 75%, transparent 100%);
        transition: transform 0.6s cubic-bezier(0.16, 1, 0.3, 1);
    }
    .drv-card:hover .drv-photo { transform: translateX(-50%) scale(1.04); }
    /* gelap di bawah supaya nama terbaca */
    .drv-shade {
        position: absolute; inset: 0; z-index: 3; pointer-events: none;
        background: linear-gradient(to top, rgba(0, 0, 0, 0.82) 0%, rgba(0, 0, 0, 0.4) 26%, transparent 52%);
    }
    .drv-stamp {
        position: absolute; top: 16px; right: 14px; z-index: 5; padding: 4px 10px; background: var(--surface-color); color: var(--text-main);
        border: 2px solid var(--border-dark); font-family: var(--font-body); font-size: 10px; font-weight: 700; letter-spacing: 2px; text-transform: uppercase;
        transform: rotate(5deg); transition: transform 0.3s ease;
    }
    .drv-card:hover .drv-stamp { transform: rotate(-3deg) scale(1.1); }
    .drv-name { position: absolute; left: 0; right: 0; bottom: 0; z-index: 4; padding: 0 8cqi 6cqi; text-align: center; color: #ffffff; }
    .drv-first {
        display: inline-block; margin-bottom: 14px; padding: 5px 12px; background: var(--border-dark); color: #ffffff; transform: rotate(-2deg);
        font-family: var(--font-body); font-size: 12px; font-weight: 700; letter-spacing: 3px; text-transform: uppercase;
        transition: transform 0.3s ease, background 0.3s ease;
    }
    .drv-card:hover .drv-first { transform: rotate(0deg) scale(1.06); background: var(--spot); }
    .drv-last {
        margin: 0; padding-top: 4px; font-family: var(--font-heading); font-size: min(17cqi, calc(108cqi / var(--len, 8))); font-weight: 900; line-height: 0.92;
        letter-spacing: -0.04em; text-transform: uppercase; text-wrap: balance;
    }
    /* bar info bawah: negara | tim | nomor */
    .drv-bar { display: grid; grid-template-columns: 1fr 1fr auto; background: var(--surface-color); border-bottom: 2px solid var(--border-dark); }
    .drv-bar span {
        padding: 14px 10px; text-align: center; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
        font-family: var(--font-body); font-size: 12px; font-weight: 700; letter-spacing: 1px; text-transform: uppercase;
    }
    .drv-bar span + span { border-left: 2px solid var(--border-dark); }
    .drv-bar span:last-child { padding: 14px 18px; background: var(--border-dark); color: #ffffff; }

    @media (prefers-reduced-motion: reduce) { .drv-card, .drv-num, .drv-photo, .drv-stamp, .drv-first { transition: none; } }

    /* Dua driver berdampingan di dalam kotak Formula 1 (otomatis jadi 1 kolom kalau sempit) */
    .drv-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 28px; }
    .drv-grid .drv-bar span { font-size: 11px; padding: 12px 6px; }
    .drv-grid .drv-bar span:last-child { padding: 12px 14px; }

    /* =========================================================
       CLUB PASS — kartu tiket supporter (beda dari kartu driver)
       ========================================================= */
    .club-card {
        --spot: var(--accent-color);
        position: relative; overflow: hidden; isolation: isolate; display: grid; grid-template-columns: 1fr;
        border: 2px solid var(--border-dark); background: var(--surface-color); box-shadow: 10px 10px 0 var(--border-dark);
        outline: none; -webkit-tap-highlight-color: transparent;
        transition: transform 0.3s ease, box-shadow 0.35s ease, opacity 0.7s ease var(--d, 0s), translate 0.7s ease var(--d, 0s);
    }
    .club-card:hover, .club-card:focus-visible, .club-card:active { transform: translate(-4px, -4px); box-shadow: 18px 18px 0 var(--spot); }

    /* sisi warna klub: nama klub jadi tipografi raksasa */
    .club-stage {
        position: relative; container-type: inline-size; overflow: hidden; isolation: isolate; min-height: 360px;
        display: flex; flex-direction: column; justify-content: flex-start; padding: 54px 22px 22px; background: var(--spot); color: #ffffff;
    }
    .club-stage::before {
        content: ''; position: absolute; inset: 0; z-index: -1; pointer-events: none;
        background: radial-gradient(rgba(0, 0, 0, 0.18) 1.6px, transparent 1.7px) 0 0 / 16px 16px;
        -webkit-mask-image: linear-gradient(to bottom, #000, transparent 70%); mask-image: linear-gradient(to bottom, #000, transparent 70%);
    }
    .club-tag {
        position: absolute; top: 16px; left: 16px; padding: 5px 12px; background: var(--border-dark); color: #ffffff;
        font-family: var(--font-body); font-size: 11px; font-weight: 700; letter-spacing: 3px; text-transform: uppercase; transform: rotate(-2deg);
        transition: transform 0.3s ease, background 0.3s ease;
    }
    .club-card:hover .club-tag { transform: rotate(0deg) scale(1.06); }
    .club-title { margin: 0; font-family: var(--font-heading); font-weight: 900; text-transform: uppercase; line-height: 0.88; letter-spacing: -0.05em; }
    .club-title span {
        display: block; font-size: min(22cqi, calc(125cqi / var(--len, 8)));
        text-shadow: 3px 3px 0 var(--border-dark); transition: transform 0.4s cubic-bezier(0.16, 1, 0.3, 1);
    }
    .club-card:hover .club-title span:nth-child(odd) { transform: translateX(8px); }
    .club-card:hover .club-title span:nth-child(even) { transform: translateX(-4px); }

    /* stub tiket: logo, liga, bio, nomor */
    .club-stub {
        position: relative; display: flex; flex-direction: column; gap: 14px; padding: 26px 22px 22px; background: var(--surface-color);
        border-top: 2px dashed var(--border-dark);
    }
    /* lubang tiket di garis sobekan */
    .club-stub::before, .club-stub::after {
        content: ''; position: absolute; z-index: 3; width: 24px; height: 24px; border-radius: 50%;
        background: var(--surface-color); border: 2px solid var(--border-dark);
    }
    .club-stub::before { left: -13px; top: -13px; }
    .club-stub::after { right: -13px; top: -13px; }
    /* lebar kartu >= 560px: tiket mendatar (stub di kanan); lebih sempit: tumpuk ke bawah */
    .club-wrap { container-type: inline-size; min-width: 0; display: flex; } /* kartu ikut meregang, tinggi dua kartu selalu sama */
    .club-wrap > .club-card { flex: 1 1 auto; min-width: 0; }
    @container (min-width: 560px) {
        .club-card { grid-template-columns: 1.25fr 1fr; }
        .club-stub { border-top: 0; border-left: 2px dashed var(--border-dark); }
        .club-stub::after { right: auto; left: -13px; top: auto; bottom: -13px; }
    }
    .club-logo {
        display: block; align-self: flex-end; width: min(44cqi, 170px); height: min(44cqi, 170px); margin: 18px 0 16px; object-fit: contain;
        filter: drop-shadow(5px 5px 0 var(--border-dark)); transform: rotate(4deg); transition: transform 0.5s cubic-bezier(0.16, 1, 0.3, 1);
    }
    .club-card:hover .club-logo { transform: rotate(-4deg) scale(1.1); }
    .club-title { margin-top: auto; }
    .club-no {
        position: absolute; right: 14px; bottom: 34px; z-index: 0; pointer-events: none; font-family: var(--font-heading); font-size: 78px; font-weight: 900; line-height: 1;
        color: transparent; -webkit-text-stroke: 2px var(--border-color); transition: 0.5s ease;
    }
    .club-card:hover .club-no { -webkit-text-stroke-color: var(--spot); }
    .club-stub > *:not(.club-no) { position: relative; z-index: 1; }
    .club-chip { align-self: flex-start; padding: 5px 12px; border: 2px solid var(--border-dark); background: #f0f0f0; font-family: var(--font-body); font-size: 12px; font-weight: 700; letter-spacing: 2px; text-transform: uppercase; }
    .club-stub p { margin: 0; font-size: 14px; line-height: 1.6; color: var(--text-muted); }
    .club-code { margin-top: auto; padding-top: 12px; border-top: 1px dashed var(--border-color); font-family: var(--font-body); font-size: 11px; font-weight: 700; letter-spacing: 2px; text-transform: uppercase; }
    .club-code b { color: var(--spot); }
    @media (prefers-reduced-motion: reduce) { .club-card, .club-title span, .club-logo, .club-tag { transition: none; } }

    .club-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 28px; }
    @media (max-width: 575px) { .drv-grid, .club-grid { grid-template-columns: 1fr; } }

    /* ==========================================================================
       JADWAL (KARTU KE BAWAH — disamakan dengan halaman football & f1, isi 3 per blok)
       ========================================================================== */
    @keyframes pgPulse { 0%, 100% { opacity: 1; } 50% { opacity: 0.55; } }
    @keyframes pgDot { 0% { transform: scale(1); opacity: 1; } 100% { transform: scale(2.6); opacity: 0; } }

    .sched-block + .sched-block { margin-top: 70px; }
    .sched-head { display: flex; justify-content: space-between; align-items: center; gap: 16px; margin-bottom: 22px; }
    .sched-note { margin: -20px 0 40px 0; font-family: var(--font-body); font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 2px; color: var(--text-muted); }
    .sched-empty { padding: 30px 0; font-family: var(--font-body); font-size: 14px; color: var(--text-muted); }

    /* Kartu utama: jadwal berikutnya + hitung mundur */
    .next-card {
        --spot: var(--accent-color);
        position: relative; overflow: hidden; isolation: isolate;
        background: var(--text-main); color: #ffffff; border: 2px solid var(--border-dark);
        padding: 34px 24px; margin-bottom: 40px; box-shadow: 10px 10px 0 var(--spot);
        transition: opacity 0.7s ease, translate 0.7s ease, box-shadow 0.35s ease;
    }
    @media (min-width: 768px) { .next-card { padding: 56px; } }
    .next-card::before {
        content: ''; position: absolute; inset: 0; z-index: -1; pointer-events: none;
        background-image: radial-gradient(rgba(255, 255, 255, 0.08) 1.5px, transparent 1.5px); background-size: 26px 26px;
    }
    .next-card:hover { box-shadow: 16px 16px 0 var(--spot); }
    .next-tag {
        display: inline-flex; align-items: center; gap: 10px; margin-bottom: 30px; padding: 8px 16px;
        background: var(--spot); color: #ffffff; font-family: var(--font-body); font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 2px;
    }
    .next-tag .dot { position: relative; width: 8px; height: 8px; border-radius: 50%; background: #ffffff; }
    .next-tag .dot::after { content: ''; position: absolute; inset: -4px; border-radius: 50%; border: 1px solid #ffffff; animation: pgDot 1.8s linear infinite; }
    .next-grid { display: grid; grid-template-columns: 1fr; gap: 36px; }
    @media (min-width: 992px) { .next-grid { grid-template-columns: 1.3fr 1fr; align-items: end; gap: 60px; } }
    .next-title { font-family: var(--font-heading); font-size: clamp(34px, 6.4vw, 78px); font-weight: 900; line-height: 0.95; margin: 0; text-transform: uppercase; letter-spacing: -2px; }
    .next-title .vs { display: block; margin: 14px 0; font-family: var(--font-body); font-size: 14px; font-weight: 700; letter-spacing: 4px; color: var(--spot); }
    .next-title small { display: block; margin-top: 16px; font-family: var(--font-body); font-size: 13px; font-weight: 700; letter-spacing: 2px; color: #aaaaaa; }
    .next-sub { margin-top: 26px; font-family: var(--font-body); font-size: 13px; line-height: 1.7; text-transform: uppercase; letter-spacing: 1px; color: #aaaaaa; }
    .next-sub strong { display: block; margin-bottom: 4px; font-size: 15px; letter-spacing: 2px; color: #ffffff; }
    .fav-tag { display: inline-block; margin-top: 16px; padding: 5px 10px; border: 2px solid var(--spot); color: var(--spot); font-family: var(--font-body); font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 2px; }

    .cd-label { margin-bottom: 14px; font-family: var(--font-body); font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 2px; color: #aaaaaa; }
    .cd { display: grid; grid-template-columns: repeat(4, 1fr); gap: 10px; }
    .cd-box { padding: 16px 4px 12px; text-align: center; border: 2px solid rgba(255, 255, 255, 0.28); transition: 0.3s; }
    .next-card:hover .cd-box { border-color: var(--spot); }
    .cd-num { font-family: var(--font-heading); font-size: clamp(28px, 6vw, 54px); font-weight: 900; line-height: 1; font-variant-numeric: tabular-nums; }
    .cd-lbl { margin-top: 8px; font-family: var(--font-body); font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: 2px; color: #aaaaaa; }
    .cd-live { padding: 22px; text-align: center; background: var(--spot); color: #ffffff; font-family: var(--font-heading); font-size: clamp(30px, 6vw, 52px); font-weight: 900; letter-spacing: -1px; animation: pgPulse 1.6s ease-in-out infinite; }

    /* Daftar sesi F1 di kartu utama */
    .sess { list-style: none; margin: 30px 0 0; padding: 0; border-top: 1px solid rgba(255, 255, 255, 0.2); }
    .sess li { display: flex; justify-content: space-between; gap: 12px; padding: 12px 0; border-bottom: 1px solid rgba(255, 255, 255, 0.2); font-family: var(--font-body); font-size: 13px; text-transform: uppercase; letter-spacing: 1px; }
    .sess li span:first-child { font-weight: 700; }
    .sess li.done { opacity: 0.4; text-decoration: line-through; }
    .sess li.live { color: var(--spot); font-weight: 700; }
    .sess li.next { color: #ffffff; }
    .sess li.next span:first-child::before, .sess li.live span:first-child::before { content: '\25B6\00a0'; color: var(--spot); }

    /* Kartu jadwal lainnya */
    .sched-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 270px), 1fr)); gap: 28px; align-items: stretch; }
    .fx-card {
        --spot: var(--border-dark);
        position: relative; overflow: hidden; display: flex; flex-direction: column; gap: 18px; padding: 22px;
        border: 2px solid var(--border-dark); background: var(--surface-color);
        transition: transform 0.3s ease, box-shadow 0.3s ease, opacity 0.7s ease var(--d, 0s), translate 0.7s ease var(--d, 0s);
    }
    .fx-card:hover { transform: translate(-4px, -4px); box-shadow: 8px 8px 0 var(--spot); }
    .fx-card.is-done { background: #fafafa; }
    .fx-card.is-done .fx-title, .fx-card.is-done .fx-day { color: var(--text-muted); }
    .fx-card > *:not(.fx-idx) { position: relative; z-index: 1; }
    .fx-idx { position: absolute; right: 12px; bottom: -16px; z-index: 0; pointer-events: none; font-family: var(--font-heading); font-size: 96px; font-weight: 900; line-height: 1; color: transparent; -webkit-text-stroke: 1px rgba(0, 0, 0, 0.08); transition: 0.4s ease; }
    .fx-card:hover .fx-idx { -webkit-text-stroke-color: var(--accent-color); transform: translateY(-6px); }
    .fx-top { display: flex; justify-content: space-between; align-items: center; gap: 10px; }
    .fx-league { font-family: var(--font-body); font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 1px; color: var(--text-muted); }
    .fx-badge { flex: 0 0 auto; padding: 4px 10px; background: var(--border-dark); color: var(--surface-color); font-family: var(--font-body); font-size: 11px; font-weight: 700; letter-spacing: 1px; text-transform: uppercase; }
    .fx-badge.status-today { background: var(--accent-color); }
    .fx-badge.status-live { background: var(--accent-color); color: #ffffff; animation: pgPulse 1.6s ease-in-out infinite; }
    .fx-badge.status-finished { background: transparent; color: var(--text-muted); border: 1px solid var(--border-color); text-decoration: line-through; }
    .fx-date { display: flex; align-items: baseline; flex-wrap: wrap; gap: 4px 12px; }
    .fx-day { font-family: var(--font-heading); font-size: 64px; font-weight: 900; line-height: 0.9; letter-spacing: -2px; }
    .fx-month { font-family: var(--font-body); font-size: 13px; font-weight: 700; text-transform: uppercase; }
    .fx-time { font-family: var(--font-body); font-size: 12px; font-weight: 700; color: var(--accent-color); }
    .fx-title { font-family: var(--font-heading); font-size: 22px; font-weight: 800; line-height: 1.12; text-transform: uppercase; letter-spacing: -0.5px; }
    .fx-vs { margin: 6px 0; font-family: var(--font-body); font-size: 12px; font-weight: 700; letter-spacing: 2px; color: var(--accent-color); text-transform: uppercase; }
    .fx-meta { padding-top: 14px; border-top: 1px dashed var(--border-color); font-family: var(--font-body); font-size: 12px; line-height: 1.6; text-transform: uppercase; color: var(--text-muted); }
    .fx-fav { color: var(--spot); font-weight: 700; }
    .fx-card.is-fb > .fx-meta { margin-top: auto; } /* info stadion rata di bawah kartu bola */
    .fx-card.is-f1 > .fx-toggle { margin-top: auto; } /* tombol sesi rata di bawah kartu F1 */

    /* Buka/tutup daftar sesi di kartu F1 */
    .fx-toggle {
        display: flex; justify-content: space-between; align-items: center; width: 100%; padding: 10px 14px; cursor: pointer;
        border: 2px solid var(--border-dark); background: var(--surface-color); color: var(--text-main);
        font-family: var(--font-body); font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 1px; transition: 0.3s;
    }
    .fx-toggle:hover { background: var(--text-main); color: var(--surface-color); }
    .fx-toggle span { font-size: 16px; transition: transform 0.3s ease; }
    .fx-card.open .fx-toggle span { transform: rotate(45deg); }
    .fx-more { display: grid; grid-template-rows: 0fr; transition: grid-template-rows 0.4s ease; }
    .fx-card.open .fx-more { grid-template-rows: 1fr; }
    .fx-more > div { overflow: hidden; }
    .fx-sess { list-style: none; margin: 0; padding: 4px 0 0; }
    .fx-sess li { display: flex; justify-content: space-between; gap: 10px; padding: 9px 0; border-bottom: 1px dashed var(--border-color); font-family: var(--font-body); font-size: 12px; text-transform: uppercase; }
    .fx-sess li span:first-child { font-weight: 700; }
    .fx-sess li.done { color: var(--text-muted); text-decoration: line-through; }
    .fx-sess li.live { color: var(--accent-color); font-weight: 700; }
    .fx-sess li.next { color: var(--accent-color); font-weight: 700; }

    /* HP / layar sentuh: tanpa jeda berurutan (stagger) supaya elemen tidak muncul belakangan saat sudah di-scroll.
       Animasi naiknya tetap ada, dan dipicu lebih awal lewat JS (lihat IntersectionObserver di bawah). */
    @media (hover: none), (max-width: 991px) {
        .reveal { --d: 0s !important; }
        /* HP: elemen TIDAK lagi naik 30px saat muncul (itu yang bikin "tek ke atas" waktu scroll cepat). Cukup fade halus. */
        .reveal, .reveal.in { translate: none !important; opacity: 1 !important; } /* animasi muncul dimatikan total di HP */
    }

    @media (prefers-reduced-motion: reduce) {
        .reveal { opacity: 1; translate: 0 0; transition: none; }
        .drv-card, .club-card, .fx-card, .next-card, .cd-live, .fx-badge, .next-tag .dot::after { transition: none; animation: none; }
    }

    /* ==========================================================================
       JADWAL SHOLAT (HOME)
       ========================================================================== */
    .pray-wrap { display: grid; grid-template-columns: 1fr; gap: 36px; }
    @media (min-width: 992px) { .pray-wrap { grid-template-columns: 1.15fr 1fr; gap: 60px; align-items: stretch; } }

    /* Kartu hitam: sholat berikutnya + hitung mundur */
    .pray-next {
        position: relative; overflow: hidden; isolation: isolate; display: flex; flex-direction: column; justify-content: space-between; gap: 30px;
        padding: 34px 24px; background: var(--text-main); color: #ffffff; border: 2px solid var(--border-dark); box-shadow: 8px 8px 0 var(--accent-color);
        transition: box-shadow 0.35s ease, opacity 0.7s ease, translate 0.7s ease;
    }
    @media (min-width: 768px) { .pray-next { padding: 48px; } }
    .pray-next::before { content: ''; position: absolute; inset: 0; z-index: -1; pointer-events: none; background-image: radial-gradient(rgba(255,255,255,0.08) 1.5px, transparent 1.5px); background-size: 26px 26px; }
    .pray-next:hover { box-shadow: 14px 14px 0 var(--accent-color); }
    .pray-tag { align-self: flex-start; display: inline-flex; align-items: center; gap: 10px; padding: 8px 16px; background: var(--accent-color); color: #ffffff; font-family: var(--font-body); font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 2px; }
    .pray-tag .dot { position: relative; width: 8px; height: 8px; border-radius: 50%; background: #ffffff; }
    .pray-tag .dot::after { content: ''; position: absolute; inset: -4px; border-radius: 50%; border: 1px solid #ffffff; animation: pulse 1.8s linear infinite; }
    .pray-next { container-type: inline-size; } /* ukuran nama sholat mengikuti lebar kotak, bukan lebar layar */
    .pray-name { margin: 0; font-family: var(--font-heading); font-size: clamp(40px, 9vw, 104px); font-size: clamp(36px, 15cqi, 104px); font-weight: 900; line-height: 0.9; letter-spacing: -2px; text-transform: uppercase; }
    .pray-name .ar { display: block; margin-top: 12px; font-family: var(--font-body); font-size: 26px; font-weight: 400; letter-spacing: 0; color: var(--accent-color); }
    .pray-clock { margin-top: 18px; font-family: var(--font-heading); font-size: clamp(30px, 5vw, 48px); font-weight: 900; letter-spacing: -1px; font-variant-numeric: tabular-nums; }
    .pray-clock small { font-family: var(--font-body); font-size: 13px; font-weight: 700; letter-spacing: 2px; color: #aaaaaa; }
    .pray-cd-label { margin-bottom: 12px; font-family: var(--font-body); font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 2px; color: #aaaaaa; }
    .pray-cd { display: grid; grid-template-columns: repeat(3, 1fr); gap: 10px; max-width: 420px; }
    .pray-cd-box { padding: 14px 4px 10px; text-align: center; border: 2px solid rgba(255,255,255,0.28); transition: 0.3s; }
    .pray-next:hover .pray-cd-box { border-color: var(--accent-color); }
    .pray-cd-num { font-family: var(--font-heading); font-size: clamp(28px, 6vw, 46px); font-weight: 900; line-height: 1; font-variant-numeric: tabular-nums; }
    .pray-cd-lbl { margin-top: 8px; font-family: var(--font-body); font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: 2px; color: #aaaaaa; }
    .pray-date { font-family: var(--font-body); font-size: 12px; line-height: 1.7; text-transform: uppercase; letter-spacing: 1px; color: #aaaaaa; }
    .pray-date strong { display: block; font-size: 14px; letter-spacing: 2px; color: #ffffff; }

    /* Daftar 5 waktu */
    .pray-list { display: flex; flex-direction: column; border: 2px solid var(--border-dark); background: var(--surface-color); transition: opacity 0.7s ease 0.12s, translate 0.7s ease 0.12s; }
    .pray-row { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex: 1; padding: 18px 22px; border-bottom: 1px dashed var(--border-color); transition: background 0.3s ease, padding 0.3s ease; }
    .pray-row:hover { background: #f6f6f6; padding-left: 30px; }
    .pray-row .n { font-family: var(--font-heading); font-size: 20px; font-weight: 800; text-transform: uppercase; letter-spacing: -0.5px; line-height: 1.1; }
    .pray-row .n small { display: block; margin-top: 4px; font-family: var(--font-body); font-size: 11px; font-weight: 700; letter-spacing: 2px; color: var(--accent-color); }
    .pray-row .t { font-family: var(--font-heading); font-size: 30px; font-weight: 900; letter-spacing: -1px; font-variant-numeric: tabular-nums; }
    .pray-row.done { color: var(--text-muted); }
    .pray-row.done .t { text-decoration: line-through; }
    .pray-row.is-next, .pray-row.is-next:hover { background: var(--accent-color); color: #ffffff; padding-left: 30px; }
    .pray-row.is-next .n small { color: #ffffff; }
    .pray-foot { display: flex; justify-content: space-between; flex-wrap: wrap; gap: 8px 16px; padding: 14px 22px; border-top: 2px solid var(--border-dark); background: #f0f0f0; font-family: var(--font-body); font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 1px; color: var(--text-main); }

</style>

<style>
    /* ==========================================================================
       FAVORITE CINEMA (HOME) — v2
       HP   : kartu horizontal (poster kiri, teks kanan), tumpuk ke bawah
       PC   : grid vertikal otomatis (1-3 kolom sesuai jumlah kartu)
       ========================================================================== */
    .cin-grid { display: grid; grid-template-columns: minmax(0, 1fr); gap: 22px; }

    .cin-card {
        position: relative; display: grid; grid-template-columns: 108px minmax(0, 1fr);
        min-height: 162px; overflow: hidden;
        border: 2px solid var(--border-dark); background: var(--surface-color); color: var(--text-main);
        box-shadow: 6px 6px 0 var(--border-dark); text-decoration: none; -webkit-tap-highlight-color: transparent;
        transition: transform 0.3s ease, box-shadow 0.3s ease,
                    opacity 0.7s ease var(--d, 0s), translate 0.7s ease var(--d, 0s);
    }
    .cin-card:first-child { box-shadow: 6px 6px 0 var(--accent-color); }
    .cin-card:hover, .cin-card:active, .cin-card:focus-visible {
        transform: translate(-4px, -4px); box-shadow: 10px 10px 0 var(--accent-color); outline: none;
    }
    .cin-card:first-child:hover, .cin-card:first-child:active { box-shadow: 10px 10px 0 var(--border-dark); }

    /* Poster (selalu 2:3, berwarna di HP) */
    .cin-poster { position: relative; overflow: hidden; background: var(--border-dark); border-right: 2px solid var(--border-dark); }
    .cin-poster img {
        position: absolute; inset: 0; z-index: 1; width: 100%; height: 100%; object-fit: cover; display: block;
        transition: 0.6s cubic-bezier(0.25, 1, 0.5, 1);
    }
    .cin-initial {
        position: absolute; inset: 0; display: flex; align-items: center; justify-content: center;
        font-family: var(--font-heading); font-size: 56px; font-weight: 900; color: rgba(255,255,255,0.85);
        background: repeating-linear-gradient(45deg, #1b1b1b, #1b1b1b 10px, #242424 10px, #242424 20px);
    }
    .cin-card:hover .cin-poster img { transform: scale(1.06); }

    /* Teks */
    .cin-info {
        position: relative; z-index: 1; display: flex; flex-direction: column; justify-content: center; gap: 8px;
        min-width: 0; padding: 16px 44px 16px 18px;
    }
    .cin-kicker {
        align-self: flex-start; padding: 4px 10px; background: var(--border-dark); color: var(--surface-color);
        font-family: var(--font-body); font-size: 10px; font-weight: 700; letter-spacing: 2px; text-transform: uppercase;
    }
    .cin-card:first-child .cin-kicker { background: var(--accent-color); }
    .cin-title {
        margin: 0; font-family: var(--font-heading); font-size: clamp(19px, 5.4vw, 26px); font-weight: 900;
        line-height: 1.05; letter-spacing: -0.5px; text-transform: uppercase;
        display: -webkit-box; -webkit-line-clamp: 3; -webkit-box-orient: vertical; overflow: hidden;
        transition: transform 0.3s ease;
    }
    .cin-card:hover .cin-title { transform: translateX(4px); }
    .cin-meta { margin: 0; font-family: var(--font-body); font-size: 12px; font-weight: 700; color: var(--text-muted); }
    .cin-star { color: var(--accent-color); }
    .cin-arrow {
        position: absolute; right: 16px; bottom: 12px; font-family: var(--font-body); font-size: 22px; line-height: 1;
        color: var(--accent-color); transition: transform 0.3s ease;
    }
    .cin-card:hover .cin-arrow { transform: translateX(6px); }

    /* Nomor besar transparan di belakang teks */
    .cin-no {
        position: absolute; right: 10px; top: -6px; z-index: 0; pointer-events: none;
        font-family: var(--font-heading); font-size: 84px; font-weight: 900; line-height: 1;
        color: transparent; -webkit-text-stroke: 1px rgba(0, 0, 0, 0.09);
    }

    /* PC: poster di atas, teks di bawah, kolom mengikuti jumlah kartu */
    @media (min-width: 768px) {
        .cin-grid { grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 32px; }
        .cin-card { display: flex; flex-direction: column; min-height: 0; box-shadow: 8px 8px 0 var(--border-dark); }
        .cin-card:first-child { box-shadow: 8px 8px 0 var(--accent-color); }
        .cin-poster { aspect-ratio: 2 / 3; border-right: 0; border-bottom: 2px solid var(--border-dark); }
        .cin-info { padding: 20px 56px 22px 20px; gap: 10px; }
        .cin-title { font-size: 24px; -webkit-line-clamp: 2; }
        .cin-no { font-size: 110px; }
    }
    /* Kolom maksimal 3 walau kartunya banyak */
    @media (min-width: 1024px) { .cin-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); } }

    /* PC dengan mouse: poster abu-abu, berwarna saat hover. HP: selalu berwarna */
    @media (hover: hover) and (min-width: 768px) {
        .cin-poster img { filter: grayscale(100%); }
        .cin-card:hover .cin-poster img { filter: grayscale(0%); }
    }

    /* ==========================================================================
       CTA KONTAK (setelah gallery) — satu keluarga dengan kartu hitam "Prayer Times"
       ========================================================================== */
    .cta-card {
        position: relative; overflow: hidden; isolation: isolate; display: grid; grid-template-columns: minmax(0, 1fr); gap: 34px;
        padding: 34px 24px; background: var(--text-main); color: #ffffff; text-decoration: none;
        border: 2px solid var(--border-dark); box-shadow: 8px 8px 0 var(--accent-color);
        transition: box-shadow 0.35s ease, transform 0.35s ease, opacity 0.7s ease, translate 0.7s ease;
        -webkit-tap-highlight-color: transparent;
    }
    @media (min-width: 768px) { .cta-card { padding: 56px; grid-template-columns: minmax(0, 1fr) auto; align-items: end; gap: 50px; } }
    .cta-card::before { content: ''; position: absolute; inset: 0; z-index: -1; pointer-events: none; background-image: radial-gradient(rgba(255,255,255,0.08) 1.5px, transparent 1.5px); background-size: 26px 26px; }
    .cta-card:hover, .cta-card:focus-visible { box-shadow: 14px 14px 0 var(--accent-color); transform: translate(-4px, -4px); outline: none; }
    .cta-body { display: flex; flex-direction: column; align-items: flex-start; gap: 26px; min-width: 0; }
    .cta-big {
        margin: 0; font-family: var(--font-heading); font-size: clamp(34px, 8vw, 88px); font-weight: 900;
        line-height: 0.95; letter-spacing: -0.04em; text-transform: uppercase;
    }
    .cta-big .accent { color: var(--accent-color); }
    .cta-text { margin: 0; max-width: 460px; font-family: var(--font-body); font-size: 15px; line-height: 1.7; color: #aaaaaa; }
    .cta-btn {
        display: inline-flex; align-items: center; justify-content: space-between; gap: 18px; padding: 18px 26px;
        background: var(--accent-color); color: #ffffff; border: 2px solid #ffffff;
        font-family: var(--font-body); font-size: 13px; font-weight: 700; text-transform: uppercase; letter-spacing: 1px;
        transition: background 0.3s ease, color 0.3s ease;
    }
    .cta-btn span { display: inline-block; transition: transform 0.3s ease; }
    .cta-card:hover .cta-btn { background: #ffffff; color: var(--text-main); }
    .cta-card:hover .cta-btn span { transform: translateX(8px); }
    @media (max-width: 767px) { .cta-btn { width: 100%; } }
    /* Panah raksasa transparan sebagai hiasan (sama gaya dengan nomor besar di kartu lain) */
    .cta-mark {
        display: none; font-family: var(--font-heading); font-size: 220px; font-weight: 900; line-height: 0.8;
        color: transparent; -webkit-text-stroke: 2px rgba(255,255,255,0.22); transition: 0.4s ease;
    }
    @media (min-width: 768px) { .cta-mark { display: block; } }
    .cta-card:hover .cta-mark { -webkit-text-stroke-color: var(--accent-color); transform: translate(6px, -6px); }
    @media (prefers-reduced-motion: reduce) { .cta-card, .cta-btn span, .cta-mark { transition: none; } }

    /* JARAK ANTAR SECTION HOME — ubah di sini kalau mau lebih rapat/renggang */
    :root { --sec-gap: 80px; }
    @media (min-width: 768px) { :root { --sec-gap: 100px; } }
</style>

<style>
    /* ==========================================================================
       KESERAGAMAN SECTION, MUSIK, & PERBAIKAN IPHONE / SENTUH
       ========================================================================== */
    :root { --sh: 6px; }
    @media (min-width: 768px) { :root { --sh: 8px; } }

    /* Jarak antar section: satu aturan untuk semua section home */
    section.home-sec { padding: var(--sec-gap) 0 0; border-bottom: none; }
    section.home-sec--last { padding-bottom: 20px; }
    section.home-sec--list .section-header { margin-bottom: 18px; }
    @media (min-width: 768px) { section.home-sec--list .section-header { margin-bottom: 10px; } }

    /* Nomor section di kanan judul (01, 02, ...) supaya ritme halaman lebih jelas */
    body { counter-reset: homesec; }
    section.home-sec { counter-increment: homesec; }
    section.home-sec .section-header::after {
        content: counter(homesec, decimal-leading-zero);
        flex: 0 0 auto; margin-left: 16px; padding: 6px 12px;
        border: 2px solid var(--border-dark); background: var(--surface-color); box-shadow: 3px 3px 0 var(--border-dark);
        font-family: var(--font-body); font-size: 13px; font-weight: 700; letter-spacing: 2px; color: var(--accent-color);
    }

    /* Daftar sholat: bayangan sama dengan kartu hitam di sebelahnya */
    .pray-list { box-shadow: var(--sh) var(--sh) 0 var(--border-dark); }

    /* Kartu musik: cover album persegi */
    .cin-card.is-music { grid-template-columns: 132px minmax(0, 1fr); min-height: 132px; }
    @media (min-width: 768px) {
        .cin-card.is-music { min-height: 0; }
        .cin-card.is-music .cin-poster { aspect-ratio: 1 / 1; }
    }

    /* Teks panjang tidak mendorong layout di layar sempit */
    .next-grid > *, .pray-wrap > *, .cta-body, .blog-item > * { min-width: 0; }
    .next-title, .fx-title, .blog-item-title, .cin-title, .cta-big { overflow-wrap: break-word; }
    .more-btn, .blog-item, .cin-card, .home-gal-item, .cta-card { -webkit-tap-highlight-color: transparent; }

    /* Layar sentuh (iPhone): hover "menempel" setelah tap dan membuat layout bergeser. Matikan efek yang menggeser layout. */
    @media (hover: none) {
        .blog-item:hover .blog-item-title { padding-left: 0; }
        .blog-item:hover .blog-img { transform: none; }
        .pray-row:hover { padding-left: 22px; background: transparent; }
        .cin-card:hover .cin-title, .cin-card:hover .cin-poster img { transform: none; }
    }
</style>

<!-- HERO SECTION: EDITORIAL PRO -->
<script>
/* Kunci tinggi hero sekali saat dibuka (hanya dihitung ulang kalau LEBAR layar berubah, mis. rotasi).
   Bar Safari yang mengecil/membesar saat scroll tidak lagi mengubah tinggi hero -> halaman tidak "tek" loncat. */
(function () {
    var lastW = 0;
    function lock() {
        var w = window.innerWidth;
        if (w === lastW) return;
        lastW = w;
        document.documentElement.style.setProperty('--hero-h', Math.round(window.innerHeight * 0.9) + 'px');
    }
    lock();
    window.addEventListener('resize', lock);
})();
</script>
<section class="hero-section">
    <div class="hero-bg-pattern"></div>
    
    <div class="hero-container">
        
        <!-- Top Metadata Bar -->
        <div class="hero-top-bar">
            <div class="hero-greeting">Digital Home</div>
            <div class="hero-status">
                <span class="status-dot"></span>
                <span>Selamat datang, Cik!</span>
            </div>
        </div>

        <!-- Massive Typography -->
        <div class="hero-title-wrapper">
            <h1 class="hero-title">
                <?= strtoupper(htmlspecialchars($first_name)) ?><span class="accent">.</span>
            </h1>
        </div>

        <!-- Bottom Details with Grid -->
        <div class="hero-bottom-grid">
            <div class="scroll-indicator">
                <span>Gulir</span>
                <div class="scroll-line"></div>
            </div>
            <p class="hero-bio">
                <?= htmlspecialchars($bio) ?>
            </p>
        </div>

    </div>
</section>

<!-- MARQUEE ANIMATION RUNNING TEXT -->
<div class="marquee-container">
    <div class="marquee-content">
        <?php for ($k = 0; $k < 2; $k++): ?>
            <span>Amateur Designer</span> <span class="dot">✦</span>
            <span>F1 Fanatic</span> <span class="dot">✦</span>
            <span>Football Supporter</span> <span class="dot">✦</span>
        <?php endfor; ?>
    </div>
</div>
<script>
/* Marquee mulus: isi diperbanyak sampai melebihi lebar layar, kecepatan menyesuaikan lebar (HP & PC sama-sama tanpa lompat) */
(function () {
    var t = document.querySelector('.marquee-content'); if (!t) return;
    var box = t.parentElement, base = t.innerHTML, lastW = 0, rt;
    function build() {
        lastW = box.clientWidth;
        t.innerHTML = base + base;
        while (t.scrollWidth / 2 < box.clientWidth * 1.2 && t.children.length < 400) { t.innerHTML += t.innerHTML; }
        var pxPerSec = Math.max(box.clientWidth / 40, 20);
        t.style.animationDuration = ((t.scrollWidth / 2) / pxPerSec) + 's';
    }
    build();
    if (document.fonts && document.fonts.ready) document.fonts.ready.then(build);
    window.addEventListener('resize', function () {
        clearTimeout(rt);
        rt = setTimeout(function () { if (Math.abs(box.clientWidth - lastW) > 1) build(); }, 200); // abaikan resize tinggi (bar Safari)
    });
})();
</script>

<!-- JADWAL SHOLAT -->
<section class="section home-sec">
    <div class="container" style="padding: 0 5%;">
        <div class="section-header reveal">
            <h2 class="section-title">Prayer<br>Times.</h2>
        </div>

        <?php if ($pray_today && $pray_next): ?>
            <div class="pray-wrap">
                <!-- Sholat berikutnya + hitung mundur -->
                <article class="pray-next reveal">
                    <div class="pray-tag"><span class="dot"></span>Berikutnya &bull; Kuningan</div>
                    <div>
                        <h3 class="pray-name">
                            <?= htmlspecialchars($pray_next['name']) ?>
                            <span class="ar"><?= $pray_next['ar'] ?></span>
                        </h3>
                        <div class="pray-clock"><?= $pray_next['time'] ?> <small>WIB<?= $pray_next['tomorrow'] ? ' &bull; BESOK' : '' ?></small></div>
                    </div>
                    <div>
                        <div class="pray-cd-label">Masuk waktu dalam</div>
                        <div class="pray-cd" data-ts="<?= (int)$pray_next['ts'] ?>">
                            <div class="pray-cd-box"><div class="pray-cd-num" data-u="h">--</div><div class="pray-cd-lbl">Jam</div></div>
                            <div class="pray-cd-box"><div class="pray-cd-num" data-u="m">--</div><div class="pray-cd-lbl">Menit</div></div>
                            <div class="pray-cd-box"><div class="pray-cd-num" data-u="s">--</div><div class="pray-cd-lbl">Detik</div></div>
                        </div>
                    </div>
                    <div class="pray-date">
                        <strong><?= $pray_date ?></strong>
                        <?= htmlspecialchars($pray_today['hijri']) ?>
                    </div>
                </article>

                <!-- 5 waktu sholat hari ini -->
                <div class="pray-list reveal">
                    <?php foreach ($pray_items as $k => $it):
                        $is_n = ($pray_next && !$pray_next['tomorrow'] && $pray_next['key'] === $k);
                        $cls  = $is_n ? 'is-next' : (($it['ts'] <= $pray_t) ? 'done' : '');
                    ?>
                        <div class="pray-row <?= $cls ?>">
                            <div class="n">
                                <?= htmlspecialchars($it['name']) ?>
                                <?php if ($k === 'Dhuhr' && $pray_friday): ?><small>Sholat Jumat</small><?php elseif ($is_n): ?><small>Berikutnya</small><?php endif; ?>
                            </div>
                            <div class="t"><?= $it['time'] ?></div>
                        </div>
                    <?php endforeach; ?>
                    <div class="pray-foot">
                        <span>Imsak <?= $pray_today['Imsak'] ?></span>
                        <span>Terbit <?= $pray_today['Sunrise'] ?></span>
                        <span>WIB</span>
                    </div>
                </div>
            </div>
        <?php else: ?>
            <p class="sched-empty">Jadwal sholat belum bisa dimuat. Coba muat ulang beberapa saat lagi.</p>
        <?php endif; ?>

        <div class="more-wrap reveal">
            <a href="sholat/" class="more-btn">Jadwal lengkap <span>&rarr;</span></a>
        </div>
    </div>
</section>

<!-- LATEST JOURNAL DENGAN FOTO -->
<section class="section home-sec home-sec--list">
    <div class="container" style="padding: 0 5%;">
        <div class="section-header reveal">
            <h2 class="section-title">Selected<br>Journals.</h2>
        </div>
        
        <div>
            <?php if(count($latest_posts) > 0): ?>
                <?php foreach($latest_posts as $pi => $post): ?>
                    <?php $cat = trim((string)($post['category'] ?? '')); ?>
                    <a href="blog/<?= $post['slug'] ?>" class="blog-item reveal" style="--d: <?= $pi * 0.08 ?>s;">
                        
                        <!-- Thumbnail Foto Artikel -->
                        <div class="blog-img-wrapper">
                            <?php 
                                // Cek apakah pakai URL luar atau lokal, jika kosong pakai placeholder keren
                                $img_src = $post['featured_image'] ? 
                                           (filter_var($post['featured_image'], FILTER_VALIDATE_URL) ? $post['featured_image'] : 'assets/uploads/' . $post['featured_image']) : 
                                           'https://images.unsplash.com/photo-1505330622279-bf7d7fc918f4?q=80&w=800&auto=format&fit=crop'; 
                            ?>
                            <img src="<?= htmlspecialchars($img_src) ?>" class="blog-img" alt="Thumbnail" loading="lazy" decoding="async">
                        </div>

                        <div class="blog-body">
                        <!-- Tanggal & kategori -->
                        <div class="blog-meta">
                            <div class="blog-date"><?= date('d M Y', strtotime($post['created_at'])) ?></div>
                            <?php if($cat !== ''): ?><span class="blog-cat"><?= htmlspecialchars($cat) ?></span><?php endif; ?>
                            <?php
                                $a_nm = trim((string)($post['author_name'] ?? $post['author'] ?? ''));
                                $a_sl = trim((string)($post['author_slug'] ?? ''));
                                $a_av = trim((string)($post['author_avatar'] ?? ''));
                            ?>
                            <?php if ($a_nm !== ''): ?>
                            <span class="blog-author"<?= $a_sl !== '' ? ' role="link" tabindex="0" data-href="' . htmlspecialchars('/author/' . rawurlencode($a_sl)) . '" title="Lihat semua tulisan ' . htmlspecialchars($a_nm, ENT_QUOTES) . '"' : '' ?>>
                                <span class="ba-av"><?php if ($a_av !== ''): ?><img src="<?= htmlspecialchars($a_av) ?>" alt="" loading="lazy" decoding="async"><?php else: ?><?= htmlspecialchars(mb_strtoupper(mb_substr($a_nm, 0, 1))) ?><?php endif; ?></span>
                                <span class="ba-nm"><?= htmlspecialchars($a_nm) ?></span><?= ($post['author_verified'] ?? 1) ? fr_verified() : '' ?>
                            </span>
                            <?php endif; ?>
                        </div>

                        <!-- Title -->
                        <h3 class="blog-item-title"><?= htmlspecialchars($post['title']) ?></h3>
                        </div>

                        <!-- Arrow -->
                        <div class="blog-arrow">&rarr;</div>
                    </a>
                <?php endforeach; ?>
            <?php else: ?>
                <p style="color: var(--text-muted); font-style: italic; padding: 30px 0;">Jurnal masih kosong.</p>
            <?php endif; ?>
        </div>

        <div class="more-wrap reveal">
            <a href="blog/" class="more-btn">Lihat lebih banyak <span>&rarr;</span></a>
        </div>
    </div>
</section>

<!-- THE PASSION (FOOTBALL & F1) -->
<section class="section home-sec">
    <div class="container" style="padding: 0 5%;">
        <div class="section-header reveal">
            <h2 class="section-title">The<br>Passions.</h2>
        </div>

        <div class="passion-grid">
            
            <!-- FOOTBALL BLOCK -->
            <div class="passion-box reveal">
                <div class="passion-label">Football</div>
                
                <?php if(count($teams) > 0): ?>
                    <div class="club-grid">
                    <?php foreach($teams as $i => $team): ?>
                        <?php
                            $logo = filter_var($team['logo'], FILTER_VALIDATE_URL) ? $team['logo'] : 'assets/uploads/'.$team['logo'];
                            $spot = home_brand_color($team['name'] ?? '', $team);
                            $words = preg_split('/\s+/', trim((string)$team['name']));
                            $name_len = max(5, max(array_map('mb_strlen', $words)));
                            $no = str_pad($i + 1, 2, '0', STR_PAD_LEFT);
                        ?>
                        <div class="club-wrap">
                        <article class="club-card reveal" tabindex="0" style="--spot: <?= htmlspecialchars($spot) ?>; --len: <?= (int)$name_len ?>; --d: <?= $i * 0.12 ?>s;">
                            <div class="club-stage">
                                <span class="club-tag">Supporter &bull; <?= $no ?></span>
                                <?php if($team['logo']): ?><img class="club-logo" src="<?= htmlspecialchars($logo) ?>" alt="<?= htmlspecialchars($team['name']) ?>" loading="lazy" decoding="async"><?php endif; ?>
                                <h4 class="club-title"><?php foreach ($words as $w): ?><span><?= htmlspecialchars($w) ?></span><?php endforeach; ?></h4>
                            </div>
                            <div class="club-stub">
                                <div class="club-no"><?= $no ?></div>
                                <span class="club-chip"><?= htmlspecialchars($team['league']) ?></span>
                                <div class="club-code">Klub Favorit &bull; <b>No. <?= $no ?></b></div>
                            </div>
                        </article>
                        </div>
                    <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <p style="font-size: 14px; color: var(--text-muted); font-family: var(--font-body);">Belum ada klub ditambahkan.</p>
                <?php endif; ?>
            </div>

            <!-- F1 BLOCK -->
            <div class="passion-box reveal" style="--d: 0.15s;">
                <div class="passion-label">Formula 1</div>
                
                <?php if(count($drivers) > 0): ?>
                    <div class="drv-grid">
                    <?php foreach($drivers as $i => $driver): ?>
                        <?php
                            $photo = filter_var($driver['photo'], FILTER_VALIDATE_URL) ? $driver['photo'] : 'assets/uploads/'.$driver['photo'];
                            $spot  = home_brand_color($driver['team'] ?? '', $driver);
                            $np = preg_split('/\s+/', trim((string)$driver['name']), 2);
                            $drv_first = count($np) > 1 ? $np[0] : '';
                            $drv_last  = count($np) > 1 ? $np[1] : $np[0];
                            $name_len = max(5, max(array_map('mb_strlen', preg_split('/\s+/', $drv_last))));
                        ?>
                        <article class="drv-card reveal" tabindex="0" style="--spot: <?= htmlspecialchars($spot) ?>; --len: <?= (int)$name_len ?>; --d: <?= $i * 0.12 ?>s;">
                            <div class="drv-stage">
                                <div class="drv-dots"></div>
                                <div class="drv-num" <?= is_numeric($driver['number']) ? 'data-count="' . (int)$driver['number'] . '"' : '' ?>><?= htmlspecialchars($driver['number']) ?></div>
                                <?php if($driver['photo']): ?>
                                    <img src="<?= htmlspecialchars($photo) ?>" class="drv-photo" alt="<?= htmlspecialchars($driver['name']) ?>" loading="lazy" decoding="async">
                                <?php endif; ?>
                                <div class="drv-shade"></div>
                                <span class="drv-stamp">Driver Favorit</span>
                                <div class="drv-name">
                                    <?php if ($drv_first !== ''): ?><span class="drv-first"><?= htmlspecialchars($drv_first) ?></span><?php endif; ?>
                                    <h4 class="drv-last"><?= htmlspecialchars($drv_last) ?></h4>
                                </div>
                            </div>
                            <div class="drv-bar">
                                <span><?= htmlspecialchars($driver['nationality'] ?? '') ?></span>
                                <span><?= htmlspecialchars($driver['team']) ?></span>
                                <span><?= htmlspecialchars($driver['number']) ?></span>
                            </div>
                        </article>
                    <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <p style="font-size: 14px; color: var(--text-muted); font-family: var(--font-body);">Belum ada driver ditambahkan.</p>
                <?php endif; ?>
            </div>

        </div>
    </div>
</section>

<!-- JADWAL BOLA & F1 (KARTU KE BAWAH, 3 JADWAL PER BLOK) -->
<section class="section home-sec">
    <div class="container" style="padding: 0 5%;">
        <div class="section-header reveal">
            <h2 class="section-title">Upcoming<br>Schedule.</h2>
        </div>
        <p class="sched-note">Semua waktu dalam WIB</p>

        <!-- JADWAL BOLA -->
        <div class="sched-block">
            <div class="sched-head">
                <div class="passion-label">Football</div>
            </div>

            <?php if ($fb_next !== null): ?>
                <?php
                    $m = $fb_next['m']; $st = $fb_next['st']; $ts = $fb_next['ts'];
                    $live = ($st['class'] === 'status-live');
                    $d = home_date($ts);
                    $fc = home_fav_color($m['home_team'], $teams) ?: home_fav_color($m['away_team'], $teams);
                ?>
                <article class="next-card reveal" style="--spot: <?= htmlspecialchars($fc ?: '#ff3300') ?>;">
                    <div class="next-tag"><span class="dot"></span><?= $live ? 'Sedang Main' : 'Laga Berikutnya' ?></div>
                    <div class="next-grid">
                        <div>
                            <h3 class="next-title">
                                <?= htmlspecialchars($m['home_team']) ?>
                                <span class="vs">VS</span>
                                <?= htmlspecialchars($m['away_team']) ?>
                            </h3>
                            <div class="next-sub">
                                <strong><?= htmlspecialchars($m['competition']) ?></strong>
                                <?= htmlspecialchars($m['venue']) ?><br>
                                <?= $d['day'] ?> <?= $d['mon'] ?> &bull; <?= $d['time'] ?>
                            </div>
                            <?php if ($fc): ?><span class="fav-tag">&#9733; Klub favorit bertanding</span><?php endif; ?>
                        </div>
                        <div>
                            <?php if ($live): ?>
                                <div class="cd-live">SEDANG MAIN</div>
                            <?php else: ?>
                                <div class="cd-label">Kickoff dalam</div>
                                <div class="cd" data-ts="<?= (int)$ts ?>">
                                    <div class="cd-box"><div class="cd-num" data-u="d">--</div><div class="cd-lbl">Hari</div></div>
                                    <div class="cd-box"><div class="cd-num" data-u="h">--</div><div class="cd-lbl">Jam</div></div>
                                    <div class="cd-box"><div class="cd-num" data-u="m">--</div><div class="cd-lbl">Menit</div></div>
                                    <div class="cd-box"><div class="cd-num" data-u="s">--</div><div class="cd-lbl">Detik</div></div>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </article>
            <?php endif; ?>

            <?php if (count($fb_rest) > 0): ?>
                <div class="sched-grid">
                    <?php foreach ($fb_rest as $i => $it): ?>
                        <?php
                            $m = $it['m']; $st = $it['st']; $ts = $it['ts'];
                            $d = home_date($ts);
                            $fc = home_fav_color($m['home_team'], $teams) ?: home_fav_color($m['away_team'], $teams);
                        ?>
                        <article class="fx-card is-fb reveal <?= $st['class'] === 'status-finished' ? 'is-done' : '' ?>" style="--d: <?= $i * 0.08 ?>s;<?= $fc ? ' --spot: ' . htmlspecialchars($fc) . ';' : '' ?>">
                            <div class="fx-idx"><?= str_pad($i + 1, 2, '0', STR_PAD_LEFT) ?></div>
                            <div class="fx-top">
                                <span class="fx-league"><?= htmlspecialchars($m['competition']) ?></span>
                                <span class="fx-badge <?= $st['class'] ?>"><?= home_badge($st['class'], $ts) ?></span>
                            </div>
                            <div class="fx-date">
                                <span class="fx-day"><?= $d['day'] ?></span>
                                <span class="fx-month"><?= $d['mon'] ?></span>
                                <span class="fx-time"><?= $d['time'] ?></span>
                            </div>
                            <div>
                                <div class="fx-title"><?= htmlspecialchars($m['home_team']) ?></div>
                                <div class="fx-vs">VS</div>
                                <div class="fx-title"><?= htmlspecialchars($m['away_team']) ?></div>
                            </div>
                            <div class="fx-meta">
                                <?= htmlspecialchars($m['venue']) ?>
                                <?php if ($st['class'] === 'status-finished'): ?><br>MATCH SELESAI<?php endif; ?>
                                <?php if ($fc): ?><br><span class="fx-fav">&#9733; Klub favorit</span><?php endif; ?>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <?php if ($fb_next === null && count($fb_rest) === 0): ?>
                <p class="sched-empty">Belum ada jadwal pertandingan baru.</p>
            <?php endif; ?>

            <div class="more-wrap reveal">
                <a href="football/" class="more-btn">Lihat lebih banyak <span>&rarr;</span></a>
            </div>
        </div>

        <!-- JADWAL F1 -->
        <div class="sched-block">
            <div class="sched-head">
                <div class="passion-label">Formula 1</div>
            </div>

            <?php if ($f1_next !== null): ?>
                <?php
                    $r = $f1_next['r']; $st = $f1_next['st']; $rd = home_date($f1_next['ts']);
                    $live = ($st['class'] === 'status-live');
                    $cur = null;
                    foreach ($f1_next['sessions'] as $s) { if ($s['state'] === 'live' || $s['state'] === 'next') { $cur = $s; break; } }
                ?>
                <article class="next-card reveal">
                    <div class="next-tag"><span class="dot"></span><?= $live ? 'Sesi Berlangsung' : 'Race Weekend Berikutnya' ?><?= !empty($r['is_sprint']) ? ' &bull; Sprint' : '' ?></div>
                    <div class="next-grid">
                        <div>
                            <h3 class="next-title">
                                <?= htmlspecialchars($r['grand_prix']) ?>
                                <small><?= htmlspecialchars($r['circuit']) ?> &bull; <?= htmlspecialchars($r['country']) ?></small>
                            </h3>
                            <div class="next-sub">
                                <strong>Main Race</strong>
                                <?= $rd['day'] ?> <?= $rd['mon'] ?> &bull; <?= $rd['time'] ?>
                            </div>
                        </div>
                        <div>
                            <?php if ($live): ?>
                                <div class="cd-live"><?= htmlspecialchars($st['text']) ?></div>
                            <?php elseif ($cur): ?>
                                <div class="cd-label"><?= htmlspecialchars($cur['name']) ?> dimulai dalam</div>
                                <div class="cd" data-ts="<?= (int)$cur['ts'] ?>">
                                    <div class="cd-box"><div class="cd-num" data-u="d">--</div><div class="cd-lbl">Hari</div></div>
                                    <div class="cd-box"><div class="cd-num" data-u="h">--</div><div class="cd-lbl">Jam</div></div>
                                    <div class="cd-box"><div class="cd-num" data-u="m">--</div><div class="cd-lbl">Menit</div></div>
                                    <div class="cd-box"><div class="cd-num" data-u="s">--</div><div class="cd-lbl">Detik</div></div>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php if (count($f1_next['sessions']) > 0): ?><?= home_session_list($f1_next['sessions'], 'sess') ?><?php endif; ?>
                </article>
            <?php endif; ?>

            <?php if (count($f1_rest) > 0): ?>
                <div class="sched-grid">
                    <?php foreach ($f1_rest as $i => $it): ?>
                        <?php $r = $it['r']; $st = $it['st']; $rd = home_date($it['ts']); ?>
                        <article class="fx-card is-f1 reveal <?= $st['class'] === 'status-finished' ? 'is-done' : '' ?>" style="--d: <?= $i * 0.08 ?>s;">
                            <div class="fx-idx"><?= str_pad($i + 1, 2, '0', STR_PAD_LEFT) ?></div>
                            <div class="fx-top">
                                <span class="fx-league"><?= !empty($r['is_sprint']) ? 'Sprint Weekend' : 'Grand Prix' ?></span>
                                <span class="fx-badge <?= $st['class'] ?>"><?= home_badge($st['class'], $it['ts'], true) ?></span>
                            </div>
                            <div class="fx-date">
                                <span class="fx-day"><?= $rd['day'] ?></span>
                                <span class="fx-month"><?= $rd['mon'] ?></span>
                                <span class="fx-time">Race <?= $rd['time'] ?></span>
                            </div>
                            <div>
                                <div class="fx-title"><?= htmlspecialchars($r['grand_prix']) ?></div>
                                <div class="fx-vs"><?= htmlspecialchars($r['circuit']) ?></div>
                            </div>
                            <div class="fx-meta"><?= htmlspecialchars($r['country']) ?><br><?= htmlspecialchars($st['text']) ?></div>
                            <?php if (count($it['sessions']) > 0): ?>
                                <button type="button" class="fx-toggle" aria-expanded="false">Lihat sesi <span>+</span></button>
                                <div class="fx-more"><div><?= home_session_list($it['sessions'], 'fx-sess') ?></div></div>
                            <?php endif; ?>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <?php if ($f1_next === null && count($f1_rest) === 0): ?>
                <p class="sched-empty">Belum ada kalender balapan baru.</p>
            <?php endif; ?>

            <div class="more-wrap reveal">
                <a href="f1/" class="more-btn">Lihat lebih banyak <span>&rarr;</span></a>
            </div>
        </div>
    </div>
</section>

<!-- FILM FAVORIT -->
<section class="section home-sec">
    <div class="container" style="padding: 0 5%;">
        <div class="section-header reveal">
            <h2 class="section-title">Favorite<br>Cinema.</h2>
        </div>

        <?php if ($home_cinema_any): ?>
            <div class="cin-grid">
                <?php $fi = 0; foreach ($home_cinema as $ctype => $crows): ?>
                    <?php
                        if (!$crows) continue;
                        $f = $crows[0];
                        $is_actor = ($ctype === 'actor');
                        $fi++;

                        $meta = [];
                        if ($is_actor) {
                            if (!empty($f['country'])) $meta[] = htmlspecialchars($f['country']);
                        } elseif (isset($f['rating']) && $f['rating'] !== null && $f['rating'] !== '') {
                            $meta[] = '<span class="cin-star">&#9733; ' . htmlspecialchars(str_replace('.', ',', $f['rating'])) . '</span>';
                        }
                        if (!empty($f['note'])) $meta[] = htmlspecialchars($f['note']);
                    ?>
                    <a href="film/" class="cin-card reveal" style="--d: <?= ($fi - 1) * 0.08 ?>s;" aria-label="<?= htmlspecialchars($home_cinema_labels[$ctype] . ': ' . $f['title']) ?>">
                        <div class="cin-poster">
                            <span class="cin-initial"><?= htmlspecialchars(mb_strtoupper(mb_substr($f['title'], 0, 1))) ?></span>
                            <?php if (!empty($f['image_url'])): ?>
                                <img src="<?= htmlspecialchars($f['image_url']) ?>" alt="<?= htmlspecialchars($f['title']) ?>" loading="lazy" decoding="async" referrerpolicy="no-referrer" onerror="this.remove()">
                            <?php endif; ?>
                        </div>
                        <div class="cin-info">
                            <span class="cin-no" aria-hidden="true"><?= str_pad($fi, 2, '0', STR_PAD_LEFT) ?></span>
                            <span class="cin-kicker"><?= htmlspecialchars($home_cinema_labels[$ctype]) ?></span>
                            <h3 class="cin-title"><?= htmlspecialchars($f['title']) ?></h3>
                            <?php if ($meta): ?><p class="cin-meta"><?= implode(' &middot; ', $meta) ?></p><?php endif; ?>
                            <span class="cin-arrow" aria-hidden="true">&rarr;</span>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <p class="sched-empty">Belum ada film, series, atau aktor favorit.</p>
        <?php endif; ?>

        <div class="more-wrap reveal">
            <a href="film/" class="more-btn">Lihat lebih banyak <span>&rarr;</span></a>
        </div>
    </div>
</section>

<!-- MUSIK FAVORIT -->
<section class="section home-sec">
    <div class="container" style="padding: 0 5%;">
        <div class="section-header reveal">
            <h2 class="section-title">Favorite<br>Music.</h2>
        </div>

        <?php if ($home_music_any): ?>
            <div class="cin-grid">
                <?php $mi = 0; foreach ($home_music as $mtype => $mrows): ?>
                    <?php
                        if (!$mrows) continue;
                        $mf = $mrows[0];
                        $mi++;

                        $mmeta = [];
                        $msub = ($mtype === 'artist') ? [$mf['genre'] ?? ''] : [$mf['artist'] ?? '', $mf['year'] ?? ''];
                        foreach ($msub as $mx) {
                            if ($mx !== '' && $mx !== null) $mmeta[] = htmlspecialchars((string)$mx);
                        }
                    ?>
                    <a href="music/" class="cin-card is-music reveal" style="--d: <?= ($mi - 1) * 0.08 ?>s;" aria-label="<?= htmlspecialchars($home_music_labels[$mtype] . ': ' . $mf['title']) ?>">
                        <div class="cin-poster">
                            <span class="cin-initial"><?= htmlspecialchars(mb_strtoupper(mb_substr($mf['title'], 0, 1))) ?></span>
                            <?php if (!empty($mf['image_url'])): ?>
                                <img src="<?= htmlspecialchars($mf['image_url']) ?>" alt="<?= htmlspecialchars($mf['title']) ?>" loading="lazy" decoding="async" referrerpolicy="no-referrer" onerror="this.remove()">
                            <?php endif; ?>
                        </div>
                        <div class="cin-info">
                            <span class="cin-no" aria-hidden="true"><?= str_pad($mi, 2, '0', STR_PAD_LEFT) ?></span>
                            <span class="cin-kicker"><?= htmlspecialchars($home_music_labels[$mtype]) ?></span>
                            <h3 class="cin-title"><?= htmlspecialchars($mf['title']) ?></h3>
                            <?php if ($mmeta): ?><p class="cin-meta"><?= implode(' &middot; ', $mmeta) ?></p><?php endif; ?>
                            <span class="cin-arrow" aria-hidden="true">&rarr;</span>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <p class="sched-empty">Belum ada lagu, artis, atau album favorit.</p>
        <?php endif; ?>

        <div class="more-wrap reveal">
            <a href="music/" class="more-btn">Lihat lebih banyak <span>&rarr;</span></a>
        </div>
    </div>
</section>

<!-- GALLERY TERBARU -->
<section class="section home-sec">
    <div class="container" style="padding: 0 5%;">
        <div class="section-header reveal">
            <h2 class="section-title">Latest<br>Visuals.</h2>
        </div>

        <?php if(count($latest_gallery) > 0): ?>
            <div class="home-gallery n<?= count($latest_gallery) ?> reveal">
                <?php foreach($latest_gallery as $gi => $g): ?>
                    <?php $g_src = ($g['source_type'] === 'link') ? $g['image_path'] : 'assets/uploads/' . $g['image_path']; ?>
                    <a href="gallery/" class="home-gal-item" aria-label="<?= htmlspecialchars($g['title']) ?>">
                        <div class="home-gal-box">
                            <span class="home-gal-num"><?= str_pad($gi + 1, 2, '0', STR_PAD_LEFT) ?></span>
                            <?php if($gi === 0): ?><span class="home-gal-new">Terbaru</span><?php endif; ?>
                            <img src="<?= htmlspecialchars($g_src) ?>" class="home-gal-img" alt="<?= htmlspecialchars($g['title']) ?>" loading="lazy">
                            <div class="home-gal-cap">
                                <h3 class="home-gal-title"><?= htmlspecialchars($g['title']) ?></h3>
                                <span class="home-gal-arrow" aria-hidden="true">&rarr;</span>
                            </div>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <p class="sched-empty">Belum ada foto di gallery.</p>
        <?php endif; ?>

        <div class="more-wrap reveal">
            <a href="gallery/" class="more-btn">Lihat lebih banyak <span>&rarr;</span></a>
        </div>
    </div>
</section>

<!-- AJAKAN KE HALAMAN CONTACT -->
<section class="section home-sec home-sec--last">
    <div class="container" style="padding: 0 5%;">
        <div class="section-header reveal">
            <h2 class="section-title">Get in<br>Touch.</h2>
        </div>

        <a href="contact/" class="cta-card reveal" aria-label="Buka halaman Contact">
            <div class="cta-body">
                <div class="pray-tag"><span class="dot"></span>Terbuka untuk ngobrol</div>
                <h3 class="cta-big">Ada ide, tanya, atau sekadar <span class="accent">menyapa?</span></h3>
                <p class="cta-text">Kirim pesan lewat halaman Contact. Tidak perlu formal, sekadar menyapa juga boleh.</p>
                <span class="cta-btn">Hubungi saya <span>&rarr;</span></span>
            </div>
            <div class="cta-mark" aria-hidden="true">&nearr;</div>
        </a>
    </div>
</section>

<script>
(function () {
    var reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    /* ---------- Angka nomor driver menghitung naik saat muncul ---------- */
    function countUp(el) {
        var n = el.querySelector('[data-count]');
        if (!n || reduce) return;
        var target = parseInt(n.getAttribute('data-count'), 10);
        if (isNaN(target)) return;
        var start = null;
        function step(t) {
            if (!start) start = t;
            var p = Math.min((t - start) / 900, 1);
            n.textContent = Math.round(target * (1 - Math.pow(1 - p, 3)));
            if (p < 1) requestAnimationFrame(step);
        }
        requestAnimationFrame(step);
    }

    /* ---------- Muncul halus saat di-scroll ---------- */
    var items = document.querySelectorAll('.reveal');
    if ('IntersectionObserver' in window && !reduce) {
        var io = new IntersectionObserver(function (entries) {
            entries.forEach(function (e) {
                if (e.isIntersecting) {
                    e.target.classList.add('in');
                    countUp(e.target);
                    io.unobserve(e.target);
                }
            });
        }, { threshold: 0, rootMargin: '0px 0px 15% 0px' }); // dipicu sebelum masuk layar, animasi selesai di luar pandangan
        items.forEach(function (el) { io.observe(el); });
    } else {
        items.forEach(function (el) { el.classList.add('in'); });
    }

})();
</script>

<script>
/* Hitung mundur jadwal bola & F1 (sama seperti halaman football & f1) + buka/tutup daftar sesi F1 */
(function () {
    document.querySelectorAll('.cd[data-ts]').forEach(function (el) {
        var target = parseInt(el.getAttribute('data-ts'), 10) * 1000;
        var parts = {
            d: el.querySelector('[data-u="d"]'), h: el.querySelector('[data-u="h"]'),
            m: el.querySelector('[data-u="m"]'), s: el.querySelector('[data-u="s"]')
        };
        function pad(n) { return (n < 10 ? '0' : '') + n; }
        var timer;
        function tick() {
            var diff = Math.floor((target - Date.now()) / 1000);
            if (diff <= 0) {
                parts.d.textContent = parts.h.textContent = parts.m.textContent = parts.s.textContent = '00';
                clearInterval(timer);
                // Muat ulang sekali supaya status berubah jadi LIVE (dijaga agar tidak looping)
                try {
                    var key = 'cd_reload_' + target;
                    if (!sessionStorage.getItem(key)) {
                        sessionStorage.setItem(key, '1');
                        setTimeout(function () { location.reload(); }, 2500);
                    }
                } catch (err) {}
                return;
            }
            parts.d.textContent = pad(Math.floor(diff / 86400));
            parts.h.textContent = pad(Math.floor(diff % 86400 / 3600));
            parts.m.textContent = pad(Math.floor(diff % 3600 / 60));
            parts.s.textContent = pad(diff % 60);
        }
        tick();
        timer = setInterval(tick, 1000);
    });

    document.querySelectorAll('.fx-toggle').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var card = btn.closest('.fx-card');
            var open = card.classList.toggle('open');
            btn.setAttribute('aria-expanded', open ? 'true' : 'false');
            btn.firstChild.textContent = open ? 'Tutup sesi ' : 'Lihat sesi ';
        });
    });
})();
</script>

<script>
/* Hitung mundur waktu sholat berikutnya (jam : menit : detik), reload sekali saat masuk waktu */
(function () {
    function pad(n) { return (n < 10 ? '0' : '') + n; }

    document.querySelectorAll('.pray-cd[data-ts]').forEach(function (el) {
        var target = parseInt(el.getAttribute('data-ts'), 10) * 1000;
        var h = el.querySelector('[data-u="h"]');
        var m = el.querySelector('[data-u="m"]');
        var s = el.querySelector('[data-u="s"]');
        var timer;

        function tick() {
            var diff = Math.floor((target - Date.now()) / 1000);
            if (diff <= 0) {
                h.textContent = m.textContent = s.textContent = '00';
                clearInterval(timer);
                // Muat ulang sekali supaya pindah ke waktu sholat berikutnya (dijaga agar tidak looping)
                try {
                    var key = 'pray_reload_' + target;
                    if (!sessionStorage.getItem(key)) {
                        sessionStorage.setItem(key, '1');
                        setTimeout(function () { location.reload(); }, 2500);
                    }
                } catch (err) {}
                return;
            }
            h.textContent = pad(Math.floor(diff / 3600));
            m.textContent = pad(Math.floor(diff % 3600 / 60));
            s.textContent = pad(diff % 60);
        }

        tick();
        timer = setInterval(tick, 1000);
    });
})();
</script>

<script>
// Chip author di dalam kartu artikel: klik / Enter membuka halaman author (bukan artikelnya)
(function () {
    function go(e, el) { e.preventDefault(); e.stopPropagation(); location.href = el.getAttribute('data-href'); }
    document.addEventListener('click', function (e) {
        var el = e.target.closest ? e.target.closest('.blog-author[data-href]') : null;
        if (el) go(e, el);
    }, true);
    document.addEventListener('keydown', function (e) {
        if (e.key !== 'Enter') return;
        var el = e.target.closest ? e.target.closest('.blog-author[data-href]') : null;
        if (el) go(e, el);
    }, true);
})();
</script>

<script>
// Artikel dibuka dari home (bukan dari halaman author): hapus penanda asal supaya tombol Kembali di artikel ke blog
document.addEventListener('click', function (e) {
    if (e.target.closest && e.target.closest('.blog-item')) { try { sessionStorage.removeItem('frihantara_origin'); } catch (x) {} }
}, true);
</script>

<?php include 'includes/footer.php'; ?>