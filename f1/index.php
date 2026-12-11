<?php
// frihantara/f1/index.php
ob_start(); // halaman ditampung dulu supaya bisa dikirim duluan sebelum update klasemen di belakang layar
require_once '../config/database.php';

date_default_timezone_set('Asia/Jakarta');

// Jadwal F1 dibaca langsung dari tabel f1_races (diisi lewat admin: Import File atau Tambah Jadwal).
// Tidak ada lagi panggilan ke API, jadi halaman tidak menunggu server luar.

$drivers = $pdo->query("SELECT * FROM f1_drivers LIMIT 2")->fetchAll();

// Ambil SEMUA Jadwal Balapan
$all_races = $pdo->query("SELECT * FROM f1_races ORDER BY race_time ASC")->fetchAll();

// LOGIKA BLOK PER-5 JADWAL F1
$chunks = array_chunk($all_races, 5);
$races_to_show = [];
$now = time();

foreach ($chunks as $chunk) {
    $chunk_has_active = false;
    foreach ($chunk as $r) {
        $end_time = strtotime($r['race_time']) + (2.5 * 3600); // Selesai 2.5 Jam setelah Main Race
        if ($end_time >= $now) {
            $chunk_has_active = true;
            break;
        }
    }
    
    if ($chunk_has_active) {
        $races_to_show = $chunk;
        break; 
    }
}

// Fungsi Pelacakan Sesi F1
// Mendukung weekend normal (FP1, FP2, FP3, Quali, Race)
// dan weekend sprint (FP1, Sprint Quali, Sprint, Quali, Race)
function getSmartF1WeekendStatus($r) {
    $now = time();
    $today = date('Y-m-d', $now);

    if (!empty($r['is_sprint'])) {
        $defs = [
            ['name' => 'FP1',               'key' => 'fp1_time',          'duration' => 3600],
            ['name' => 'Sprint Qualifying', 'key' => 'sprint_quali_time', 'duration' => 3000],
            ['name' => 'Sprint',            'key' => 'sprint_time',       'duration' => 2400],
            ['name' => 'Qualifying',        'key' => 'quali_time',        'duration' => 3600],
            ['name' => 'Race',              'key' => 'race_time',         'duration' => 9000],
        ];
    } else {
        $defs = [
            ['name' => 'FP1',        'key' => 'fp1_time',   'duration' => 3600],
            ['name' => 'FP2',        'key' => 'fp2_time',   'duration' => 3600],
            ['name' => 'FP3',        'key' => 'fp3_time',   'duration' => 3600],
            ['name' => 'Qualifying', 'key' => 'quali_time', 'duration' => 3600],
            ['name' => 'Race',       'key' => 'race_time',  'duration' => 9000],
        ];
    }

    // Hanya sesi yang waktunya terisi, diurutkan berdasarkan waktu
    $sessions = [];
    foreach ($defs as $d) {
        if (empty($r[$d['key']])) continue;
        $t = strtotime($r[$d['key']]);
        if (!$t) continue;
        $sessions[] = ['name' => $d['name'], 'time' => $t, 'duration' => $d['duration']];
    }
    usort($sessions, function ($a, $b) { return $a['time'] <=> $b['time']; });

    foreach ($sessions as $s) {

        $end_time = $s['time'] + $s['duration'];
        $session_date = date('Y-m-d', $s['time']);
        
        if ($now >= $s['time'] && $now <= $end_time) {
            return ['text' => 'LIVE: ' . $s['name'], 'class' => 'status-live'];
        }
        
        if ($now < $s['time']) {
            if ($session_date === $today) {
                return ['text' => 'BERIKUTNYA: ' . $s['name'] . ' (Hari Ini, ' . date('H:i', $s['time']) . ')', 'class' => 'status-today'];
            } else {
                return ['text' => 'BERIKUTNYA: ' . $s['name'] . ' (' . date('d M, H:i', $s['time']) . ')', 'class' => 'status-upcoming'];
            }
        }
    }
    
    return ['text' => 'WEEKEND SELESAI', 'class' => 'status-finished'];
}

include '../includes/header.php';
?>

<style>
    /* ==========================================================================
       F1 PAGE — EDITORIAL BRUTALIST PRO (WITH FULL TRANSITIONS)
       ========================================================================== */

    :root {
        --font-heading: 'Helvetica Neue', Helvetica, Arial, sans-serif;
        --font-body: monospace;
        --text-main: #111111;
        --text-muted: #666666;
        --accent-color: #ff3300;
        --surface-color: #ffffff;
        --border-color: #e5e5e5;
        --border-dark: #111111;
    }

    /* ANIMATIONS */
    @keyframes slideUp { to { transform: translateY(0); } }
    @keyframes fadeUp { from { opacity: 0; transform: translateY(20px); } to { opacity: 1; transform: translateY(0); } }
    
    /* =========================================================
       HERO SECTION
       ========================================================= */
    .f1-hero {
        position: relative;
        padding: 120px 5% 80px;
        border-bottom: 2px solid var(--border-dark);
        background-color: var(--surface-color);
        overflow: hidden;
    }

    .hero-bg-pattern {
        position: absolute;
        top: 0; left: 0; width: 100%; height: 100%;
        background-image: radial-gradient(var(--border-color) 1.5px, transparent 1.5px);
        background-size: 30px 30px;
        opacity: 0.6;
        z-index: 0;
        pointer-events: none;
    }

    .f1-hero-content { 
        position: relative; 
        z-index: 2; 
    }

    .f1-label {
        font-family: var(--font-body);
        font-size: 13px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 2px;
        color: var(--text-main);
        margin-bottom: 30px;
        display: inline-block;
        border: 2px solid var(--border-dark);
        padding: 8px 16px;
        background: var(--surface-color);
        box-shadow: 4px 4px 0 var(--border-dark);
        opacity: 0;
        animation: fadeUp 1s forwards;
        animation-delay: 0.1s;
    }

    .f1-title-wrapper {
        overflow: hidden;
        margin-bottom: 20px;
    }

    .f1-title {
        font-family: var(--font-heading);
        font-size: clamp(60px, 12vw, 150px);
        font-weight: 900;
        line-height: 0.85;
        letter-spacing: -0.04em;
        color: var(--text-main);
        margin: 0;
        text-transform: uppercase;
        cursor: crosshair;
        transform: translateY(100%);
        animation: slideUp 1s cubic-bezier(0.16, 1, 0.3, 1) forwards;
        animation-delay: 0.2s;
        transition: 0.5s cubic-bezier(0.25, 1, 0.5, 1);
    }

    .f1-title:hover {
        color: transparent;
        -webkit-text-stroke: 2px var(--border-dark);
        text-shadow: 10px 10px 0px rgba(0,0,0,0.05);
    }
    
    .f1-subtitle {
        font-family: var(--font-body);
        font-size: clamp(16px, 2vw, 22px);
        color: var(--text-muted);
        line-height: 1.6;
        max-width: 600px;
        margin: 30px 0 0;
        opacity: 0;
        animation: fadeUp 1s forwards;
        animation-delay: 0.4s;
    }

    /* =========================================================
       ANIMASI MUNCUL (pakai "translate" supaya tidak bentrok dengan efek tilt)
       ========================================================= */
    /* Animasi saat scroll dimatikan: elemen langsung tampil. Animasi hero di awal halaman tetap jalan. */
    .reveal, .reveal.in { opacity: 1; translate: none; }
    @keyframes pgPulse { 0%, 100% { opacity: 1; } 50% { opacity: 0.55; } }
    @keyframes pgDot { 0% { transform: scale(1); opacity: 1; } 100% { transform: scale(2.6); opacity: 0; } }

    /* =========================================================
       FAVORIT (KARTU SPESIAL)
       ========================================================= */
    .fav-section { padding: 80px 5%; border-bottom: 2px solid var(--border-dark); background: var(--surface-color); }

    .sec-kicker {
        display: flex; align-items: center; gap: 14px; margin-bottom: 40px;
        font-family: var(--font-body); font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 2px;
    }
    .sec-kicker b { background: var(--border-dark); color: var(--surface-color); padding: 8px 16px; font-weight: 700; }
    .sec-kicker::after { content: ''; flex: 1; height: 2px; background: var(--border-dark); }

    .fav-grid { display: grid; grid-template-columns: 1fr; gap: 40px; }
    @media (min-width: 992px) { .fav-grid { grid-template-columns: 1fr 1fr; gap: 60px; } }

    .spot-card {
        --spot: var(--accent-color);
        position: relative; overflow: hidden; isolation: isolate;
        display: flex; flex-direction: column; gap: 26px;
        padding: 44px 26px 34px 40px;
        border: 2px solid var(--border-dark); background: var(--surface-color);
        box-shadow: 10px 10px 0 var(--border-dark);
        transform: perspective(1000px) rotateX(var(--rx, 0deg)) rotateY(var(--ry, 0deg));
        transition: transform 0.2s ease, box-shadow 0.35s ease,
                    opacity 0.7s ease var(--d, 0s), translate 0.7s ease var(--d, 0s);
        outline: none; -webkit-tap-highlight-color: transparent;
    }
    @media (min-width: 768px) {
        .spot-card { flex-direction: row; align-items: center; gap: 36px; padding: 50px 40px 50px 58px; }
    }
    .spot-card:hover, .spot-card:focus-visible, .spot-card:active { box-shadow: 18px 18px 0 var(--spot); }

    /* Garis warna tim di kiri */
    .spot-bar {
        position: absolute; left: 0; top: 0; bottom: 0; width: 14px; z-index: 3;
        background: var(--spot); border-right: 2px solid var(--border-dark); transition: width 0.3s ease;
    }
    .spot-card:hover .spot-bar, .spot-card:active .spot-bar { width: 24px; }

    /* Cahaya yang mengikuti kursor */
    .spot-card::after {
        content: ''; position: absolute; inset: 0; z-index: 0; pointer-events: none; opacity: 0; transition: opacity 0.3s ease;
        background: radial-gradient(circle at var(--mx, 50%) var(--my, 50%), color-mix(in srgb, var(--spot) 22%, transparent), transparent 60%);
    }
    .spot-card:hover::after, .spot-card:focus-visible::after, .spot-card:active::after { opacity: 1; }

    .spot-stamp {
        position: absolute; top: 16px; right: 14px; z-index: 2;
        padding: 4px 10px; border: 2px solid var(--spot); color: var(--spot); background: var(--surface-color);
        font-family: var(--font-body); font-size: 10px; font-weight: 700; letter-spacing: 2px; text-transform: uppercase;
        transform: rotate(5deg); transition: transform 0.3s ease;
    }
    .spot-card:hover .spot-stamp { transform: rotate(-3deg) scale(1.1); }

    .spot-num {
        position: absolute; right: 10px; bottom: -44px; z-index: 0; pointer-events: none;
        font-family: var(--font-heading); font-size: 200px; font-weight: 900; line-height: 1;
        color: transparent; -webkit-text-stroke: 2px var(--border-color); transition: 0.6s cubic-bezier(0.25, 1, 0.5, 1);
    }
    .spot-card:hover .spot-num { -webkit-text-stroke-color: var(--spot); transform: translateY(-10px) scale(1.06); }

    .spot-wm {
        position: absolute; right: -30px; bottom: -40px; z-index: 0; pointer-events: none;
        width: 260px; height: 260px; object-fit: contain; opacity: 0.06; filter: grayscale(100%);
        transition: 0.6s cubic-bezier(0.16, 1, 0.3, 1);
    }
    .spot-card:hover .spot-wm { opacity: 0.2; filter: grayscale(0%); transform: rotate(-8deg) scale(1.12); }

    .spot-media { position: relative; z-index: 2; flex-shrink: 0; }
    .spot-photo {
        display: block; width: 130px; height: 130px; object-fit: cover; border: 2px solid var(--border-dark);
        filter: grayscale(100%); transition: 0.5s cubic-bezier(0.25, 1, 0.5, 1);
    }
    .spot-card:hover .spot-photo, .spot-card:active .spot-photo {
        filter: grayscale(0%); border-radius: 50%; border-color: var(--spot); transform: rotate(-5deg) scale(1.08);
        box-shadow: 0 0 0 5px var(--surface-color), 0 0 0 7px var(--spot);
    }
    .spot-logo {
        display: block; width: 110px; height: 110px; object-fit: contain; filter: grayscale(100%);
        transition: 0.5s cubic-bezier(0.25, 1, 0.5, 1);
    }
    .spot-card:hover .spot-logo, .spot-card:active .spot-logo { filter: grayscale(0%); transform: scale(1.15) rotate(-5deg); }

    .spot-info { position: relative; z-index: 2; min-width: 0; }
    .spot-kicker { display: block; margin-bottom: 12px; font-family: var(--font-body); font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 2px; color: var(--spot); }
    .spot-info h2 { font-family: var(--font-heading); font-size: clamp(30px, 7vw, 44px); font-weight: 900; line-height: 1.05; margin: 0 0 16px 0; text-transform: uppercase; letter-spacing: -1px; transition: transform 0.3s ease; }
    .spot-card:hover .spot-info h2 { transform: translateX(8px); }
    .chip-row { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 16px; }
    .chip {
        display: inline-block; padding: 6px 12px; background: #f0f0f0; border: 2px solid var(--border-dark); color: var(--text-main);
        font-family: var(--font-body); font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 2px; transition: 0.3s;
    }
    .spot-card:hover .chip { background: var(--text-main); color: var(--surface-color); }
    .spot-info p { font-size: 16px; color: var(--text-muted); line-height: 1.6; margin: 0; }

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
    .drv-name { position: absolute; left: 0; right: 0; bottom: 0; z-index: 4; padding: 0 7cqi 5cqi; text-align: center; color: #ffffff; }
    .drv-first {
        display: inline-block; margin-bottom: 16px; padding: 5px 12px; background: var(--border-dark); color: #ffffff; transform: rotate(-2deg);
        font-family: var(--font-body); font-size: 12px; font-weight: 700; letter-spacing: 3px; text-transform: uppercase;
        transition: transform 0.3s ease, background 0.3s ease;
    }
    .drv-card:hover .drv-first { transform: rotate(0deg) scale(1.06); background: var(--spot); }
    .drv-last {
        margin: 0; padding-top: 6px; font-family: var(--font-heading); font-size: min(17cqi, calc(112cqi / var(--len, 8))); font-weight: 900; line-height: 0.92; /* mengecil otomatis untuk nama panjang */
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
    .drv-bio { margin: 0; padding: 18px 20px 22px; font-size: 15px; line-height: 1.6; color: var(--text-muted); }

    @media (prefers-reduced-motion: reduce) { .drv-card, .drv-num, .drv-photo, .drv-stamp, .drv-first { transition: none; } }

    /* =========================================================
       JADWAL
       ========================================================= */
    .schedule-section { padding: 80px 5% 120px; background: var(--surface-color); }
    .schedule-header {
        font-family: var(--font-heading); font-size: clamp(40px, 6vw, 70px); font-weight: 900; margin-bottom: 20px;
        border-bottom: 2px solid var(--border-dark); padding-bottom: 20px; text-transform: uppercase; letter-spacing: -2px;
    }
    .sched-note { margin: 0 0 40px 0; font-family: var(--font-body); font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 2px; color: var(--text-muted); }

    /* Kartu utama: jadwal berikutnya + hitung mundur */
    .next-card {
        --spot: var(--accent-color);
        position: relative; overflow: hidden; isolation: isolate;
        background: var(--text-main); color: #ffffff; border: 2px solid var(--border-dark);
        padding: 34px 24px; margin-bottom: 50px; box-shadow: 10px 10px 0 var(--spot);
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

    /* Daftar sesi F1 */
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

    /* Buka/tutup daftar sesi di kartu F1 */
    .fx-toggle {
        display: flex; justify-content: space-between; align-items: center; width: 100%; padding: 10px 14px; cursor: pointer;
        border: 2px solid var(--border-dark); background: var(--surface-color); color: var(--text-main);
        font-family: var(--font-body); font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 1px; transition: 0.3s;
    }
    .fx-toggle:hover { background: var(--text-main); color: var(--surface-color); }
    .fx-card > .fx-toggle { margin-top: auto; } /* tombol selalu rata di bawah kartu */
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

    .sched-empty { padding: 40px 0; border-top: 2px solid var(--border-dark); font-family: var(--font-body); font-style: italic; color: var(--text-muted); }

    @media (prefers-reduced-motion: reduce) {
        .reveal { opacity: 1; translate: 0 0; transition: none; }
        .spot-card, .fx-card, .next-card, .cd-live, .fx-badge, .next-tag .dot::after { transition: none; animation: none; }
    }

    /* =========================================================
       MARQUEE (teks berjalan, sama seperti halaman Journal)
       ========================================================= */
    @keyframes marquee { 0% { transform: translateX(0); } 100% { transform: translateX(-50%); } }
    .marquee-container { width: 100%; overflow: hidden; background: var(--text-main); color: var(--surface-color); padding: 20px 0; border-bottom: 2px solid var(--border-dark); }
    .marquee-content { display: flex; width: max-content; white-space: nowrap; animation: marquee 20s linear infinite; font-family: var(--font-body); font-weight: 700; text-transform: uppercase; font-size: 16px; letter-spacing: 2px; }
    .marquee-content span { margin: 0 40px; display: flex; align-items: center; }
    .marquee-content span.dot { font-size: 10px; color: var(--accent-color); }

    /* =========================================================
       KLASEMEN F1 (tabel musim berjalan / juara dunia saat musim selesai)
       ========================================================= */
    .stn-section { padding: 80px 5%; border-bottom: 2px solid var(--border-dark); background: var(--surface-color); }
    .stn-grid { display: grid; grid-template-columns: 1fr; gap: 40px; }
    @media (min-width: 900px) { .stn-grid { grid-template-columns: 3fr 2fr; align-items: start; } }
    .stn-box { border: 2px solid var(--border-dark); background: var(--surface-color); transition: opacity 0.7s ease, translate 0.7s ease; }
    .stn-label { padding: 10px 16px; background: var(--border-dark); color: var(--surface-color); font-family: var(--font-body); font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 2px; }
    .stn-scroll { overflow-x: auto; }
    .stn-table { width: 100%; border-collapse: collapse; font-family: var(--font-body); font-size: 13px; }
    .stn-table th { text-align: left; padding: 10px 14px; font-size: 11px; text-transform: uppercase; letter-spacing: 2px; color: var(--text-muted); border-bottom: 2px solid var(--border-dark); }
    .stn-table th.num { text-align: right; }
    .stn-table td { padding: 11px 14px; border-bottom: 1px dashed var(--border-color); text-transform: uppercase; }
    .stn-table tr:last-child td { border-bottom: 0; }
    .stn-table .pos { width: 44px; font-family: var(--font-heading); font-size: 16px; font-weight: 900; }
    .stn-table .num { text-align: right; font-weight: 700; white-space: nowrap; font-variant-numeric: tabular-nums; }
    .stn-table .sub { display: block; margin-top: 2px; font-size: 11px; letter-spacing: 1px; color: var(--text-muted); }
    .stn-table tr.fav td { background: rgba(255, 51, 0, 0.08); }
    .stn-table tr.fav .nm { color: var(--accent-color); font-weight: 700; }

    .stn-champs { display: grid; grid-template-columns: 1fr; gap: 40px; }
    @media (min-width: 768px) { .stn-champs { grid-template-columns: 1fr 1fr; } }
    .stn-champ {
        --spot: var(--accent-color);
        position: relative; overflow: hidden; isolation: isolate; text-align: center;
        background: var(--text-main); color: #ffffff; border: 2px solid var(--border-dark);
        padding: 0 0 28px; box-shadow: 10px 10px 0 var(--spot);
        transition: opacity 0.7s ease var(--d, 0s), translate 0.7s ease var(--d, 0s), box-shadow 0.35s ease;
    }
    .stn-champ::before {
        content: ''; position: absolute; inset: 0; z-index: -1; pointer-events: none;
        background-image: radial-gradient(rgba(255, 255, 255, 0.08) 1.5px, transparent 1.5px); background-size: 26px 26px;
    }
    .stn-champ:hover { box-shadow: 16px 16px 0 var(--spot); }
    .stn-flag { height: 14px; border-bottom: 2px solid var(--spot); background: repeating-conic-gradient(#ffffff 0 25%, #111111 0 50%) 0 0 / 14px 14px; }
    .stn-in { padding: 0 20px; }
    .stn-tag { display: inline-block; margin: 24px 0 0; padding: 8px 14px; background: var(--spot); color: #ffffff; font-family: var(--font-body); font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 2px; line-height: 1.4; }
    .stn-stage { position: relative; height: 200px; margin: 8px 0 12px; display: flex; align-items: center; justify-content: center; }
    .stn-wm { position: absolute; inset: 0; display: flex; align-items: center; justify-content: center; font-family: var(--font-heading); font-size: 118px; font-weight: 900; letter-spacing: -4px; line-height: 1; color: transparent; -webkit-text-stroke: 1.5px rgba(255, 255, 255, 0.16); user-select: none; pointer-events: none; }
    .stn-halo { position: absolute; width: 200px; height: 200px; border-radius: 50%; background: radial-gradient(circle, var(--spot) 0%, transparent 68%); opacity: 0.45; transition: opacity 0.35s ease, transform 0.35s ease; }
    .stn-trophy { position: relative; display: block; height: 160px; width: auto; max-width: 80%; object-fit: contain; transition: transform 0.35s ease; }
    .stn-champ:hover .stn-trophy { transform: translateY(-6px) rotate(-2deg); }
    .stn-champ:hover .stn-halo { opacity: 0.7; transform: scale(1.1); }
    .stn-name { margin: 0; font-family: var(--font-heading); font-size: clamp(34px, 7vw, 60px); font-weight: 900; line-height: 0.95; text-transform: uppercase; letter-spacing: -2px; }
    .stn-team { margin-top: 14px; font-family: var(--font-body); font-size: 13px; font-weight: 700; text-transform: uppercase; letter-spacing: 3px; color: #aaaaaa; }
    .stn-stats { display: grid; grid-template-columns: 1fr 1fr; margin-top: 26px; border-top: 1px dashed rgba(255, 255, 255, 0.3); border-bottom: 1px dashed rgba(255, 255, 255, 0.3); }
    .stn-stats > div { padding: 16px 8px; }
    .stn-stats > div + div { border-left: 1px dashed rgba(255, 255, 255, 0.3); }
    .stn-stats b { display: block; font-family: var(--font-heading); font-size: clamp(30px, 5vw, 44px); font-weight: 900; line-height: 1; font-variant-numeric: tabular-nums; }
    .stn-stats span { display: block; margin-top: 6px; font-family: var(--font-body); font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 2px; color: #aaaaaa; }
    @media (min-width: 768px) {
        .stn-in { padding: 0 32px; }
        .stn-stage { height: 250px; }
        .stn-wm { font-size: 150px; }
        .stn-halo { width: 250px; height: 250px; }
        .stn-trophy { height: 205px; }
    }
    @media (prefers-reduced-motion: reduce) { .stn-box, .stn-champ { opacity: 1; translate: 0 0; transition: none; } .stn-trophy, .stn-halo { transition: none; } }
</style>

<main>
    <!-- HERO SECTION -->
    <section class="f1-hero">
        <div class="hero-bg-pattern"></div>
        <div class="f1-hero-content">
            <div class="f1-label">Motorsport</div>
            <div class="f1-title-wrapper">
                <h1 class="f1-title">Apex &<br>Speed<span style="color: var(--accent-color); -webkit-text-stroke: 0;">.</span></h1>
            </div>
            <p class="f1-subtitle">Dua pembalap favorit dan dokumentasi kalender balap Formula 1 musim ini.</p>
        </div>
    </section>

    <!-- MARQUEE -->
    <div class="marquee-container">
        <div class="marquee-content">
            <span>Formula 1</span> <span class="dot">✦</span>
            <span>Pole Position</span> <span class="dot">✦</span>
            <span>Pit Stop</span> <span class="dot">✦</span>
            <span>Race Day</span> <span class="dot">✦</span>
            <span>Apex</span> <span class="dot">✦</span>
            <span>Formula 1</span> <span class="dot">✦</span>
            <span>Pole Position</span> <span class="dot">✦</span>
            <span>Pit Stop</span> <span class="dot">✦</span>
            <span>Race Day</span> <span class="dot">✦</span>
            <span>Apex</span> <span class="dot">✦</span>
        </div>
    </div>
<script>
(function(){
  var t=document.querySelector('.marquee-content'); if(!t) return;
  var half=t.innerHTML, box=t.parentElement;
  t.innerHTML=half+half; // 2 set -> 4 set, tetap seamless di -50%
  while(t.scrollWidth/2 < box.clientWidth*1.2 && t.children.length<400){ t.innerHTML+=t.innerHTML; }
  // Kecepatan tetap (px/detik) = sama seperti versi lama: setengah lebar layar per 20 detik
  function setSpeed(){
    var pxPerSec = Math.max(box.clientWidth/40, 20);
    t.style.animationDuration = ((t.scrollWidth/2)/pxPerSec) + 's';
  }
  setSpeed(); window.addEventListener('resize', setSpeed);
})();
</script>

    <?php
// ---------- Helper tampilan (khusus halaman ini) ----------
function pg_safe_color($c) {
    $c = trim((string)$c);
    return ($c !== '' && strlen($c) <= 40 && preg_match('/^[#a-zA-Z0-9(),.% ]+$/', $c)) ? $c : '#ff3300';
}
// Warna tim F1 (kalau tabel f1_drivers punya kolom "color", itu yang dipakai)
function pg_f1_color(array $d) {
    foreach (['color', 'team_color'] as $k) {
        if (!empty($d[$k])) return pg_safe_color($d[$k]);
    }
    $map = [
        'red bull' => '#1e41ff', 'manor' => '#d4161c', 'ferrari' => '#dc0000', 'mercedes' => '#00a19c',
        'mclaren' => '#ff8000', 'aston martin' => '#006f62', 'alpine' => '#0090ff', 'williams' => '#005aff',
        'haas' => '#b6babd', 'sauber' => '#52e252', 'racing bulls' => '#6692ff', 'cadillac' => '#8a8d8f',
    ];
    $n = strtolower((string)($d['team'] ?? ''));
    foreach ($map as $k => $hex) {
        if ($n !== '' && strpos($n, $k) !== false) return $hex;
    }
    return '#ff3300';
}
function pg_date($ts) {
    $m = ['JAN','FEB','MAR','APR','MEI','JUN','JUL','AGU','SEP','OKT','NOV','DES'];
    return ['day' => date('d', $ts), 'mon' => $m[(int)date('n', $ts) - 1] . ' ' . date('Y', $ts), 'time' => date('H:i', $ts) . ' WIB'];
}
// Daftar sesi satu weekend + statusnya (done / live / next / later)
function pg_f1_sessions(array $r) {
    $now = time();
    if (!empty($r['is_sprint'])) {
        $defs = [
            ['FP1', 'fp1_time', 3600], ['Sprint Qualifying', 'sprint_quali_time', 3000], ['Sprint', 'sprint_time', 2400],
            ['Qualifying', 'quali_time', 3600], ['Race', 'race_time', 9000],
        ];
    } else {
        $defs = [
            ['FP1', 'fp1_time', 3600], ['FP2', 'fp2_time', 3600], ['FP3', 'fp3_time', 3600],
            ['Qualifying', 'quali_time', 3600], ['Race', 'race_time', 9000],
        ];
    }
    $out = [];
    foreach ($defs as $d) {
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
function pg_f1_badge($class, $race_ts) {
    if ($class === 'status-live') return 'LIVE';
    if ($class === 'status-finished') return 'SELESAI';
    if ($class === 'status-today') return 'SESI HARI INI';
    $days = (int) floor((strtotime(date('Y-m-d', $race_ts)) - strtotime('today')) / 86400);
    return $days > 0 ? 'H-' . $days : 'HARI INI';
}
function pg_session_list($sessions, $cls) {
    $html = '<ul class="' . $cls . '">';
    foreach ($sessions as $s) {
        $d = pg_date($s['ts']);
        $html .= '<li class="' . $s['state'] . '"><span>' . htmlspecialchars($s['name']) . '</span><span>' . $d['day'] . ' ' . substr($d['mon'], 0, 3) . ' &bull; ' . $d['time'] . '</span></li>';
    }
    return $html . '</ul>';
}

// Pisahkan jadwal: satu "next" (weekend belum selesai pertama) + sisanya jadi kartu
$next = null;
$rest = [];
foreach ($races_to_show as $r) {
    $item = [
        'r' => $r, 'st' => getSmartF1WeekendStatus($r),
        'ts' => strtotime($r['race_time']), 'sessions' => pg_f1_sessions($r),
    ];
    if ($next === null && $item['st']['class'] !== 'status-finished') { $next = $item; } else { $rest[] = $item; }
}
?>

    <!-- DRIVER GRID -->
    <section class="fav-section">
        <div class="sec-kicker"><b>Driver Favorit</b></div>
        <div class="fav-grid">
            <?php foreach ($drivers as $i => $driver): ?>
                <?php
                    $photo_src = filter_var($driver['photo'], FILTER_VALIDATE_URL) ? $driver['photo'] : '../assets/uploads/' . $driver['photo'];
                    $spot = pg_f1_color($driver);
                    // Pisahkan nama depan & belakang: "George Russell" -> George / Russell
                    $np = preg_split('/\s+/', trim((string)$driver['name']), 2);
                    $first_name = count($np) > 1 ? $np[0] : '';
                    $last_name  = count($np) > 1 ? $np[1] : $np[0];
                    $name_len = max(5, max(array_map('mb_strlen', preg_split('/\s+/', $last_name))));
                ?>
                <article class="drv-card reveal" tabindex="0" style="--spot: <?= htmlspecialchars($spot) ?>; --len: <?= (int)$name_len ?>; --d: <?= $i * 0.12 ?>s;">
                    <div class="drv-stage">
                        <div class="drv-dots"></div>
                        <div class="drv-num" <?= is_numeric($driver['number']) ? 'data-count="' . (int)$driver['number'] . '"' : '' ?>><?= htmlspecialchars($driver['number']) ?></div>
                        <?php if($driver['photo']): ?>
                            <img src="<?= htmlspecialchars($photo_src) ?>" class="drv-photo" alt="<?= htmlspecialchars($driver['name']) ?>">
                        <?php endif; ?>
                        <div class="drv-shade"></div>
                        <span class="drv-stamp">Driver Favorit</span>
                        <div class="drv-name">
                            <?php if ($first_name !== ''): ?><span class="drv-first"><?= htmlspecialchars($first_name) ?></span><?php endif; ?>
                            <h2 class="drv-last"><?= htmlspecialchars($last_name) ?></h2>
                        </div>
                    </div>
                    <div class="drv-bar">
                        <span><?= htmlspecialchars($driver['nationality']) ?></span>
                        <span><?= htmlspecialchars($driver['team']) ?></span>
                        <span><?= htmlspecialchars($driver['number']) ?></span>
                    </div>
                    <?php if (!empty($driver['bio'])): ?><p class="drv-bio"><?= htmlspecialchars($driver['bio']) ?></p><?php endif; ?>
                </article>
            <?php endforeach; ?>
        </div>
    </section>

    <?php
    // ---------- KLASEMEN F1: OpenF1 (utama) + Jolpica (cadangan) ----------
    // Cache disimpan di SATU file (f1/f1-cache.php), bukan di database.
    // - Halaman TIDAK menunggu API: data lama langsung tampil, pembaruan jalan di belakang layar setelah halaman terkirim.
    // - API hanya dipanggil kalau ada race baru yang selesai. Saat jeda/libur musim tidak ada panggilan sama sekali.
    // - Data musim lama (lebih tua dari musim lalu) terhapus otomatis dari file.
    define('STN_CACHE_FILE', __DIR__ . '/f1-cache.php');

    function stn_cache_load() {
        $raw = @file_get_contents(STN_CACHE_FILE);
        if ($raw === false) return [];
        $p = strpos($raw, "\n");
        $j = ($p === false) ? null : json_decode(substr($raw, $p + 1), true);
        return is_array($j) ? $j : [];
    }
    function stn_cache_save(array $cache) {
        // Baris pertama file berisi perintah exit PHP, supaya isinya tidak bisa dibaca orang lewat browser
        $tmp = STN_CACHE_FILE . '.tmp';
        if (@file_put_contents($tmp, "<?php exit; ?>\n" . json_encode($cache, JSON_UNESCAPED_UNICODE), LOCK_EX) !== false) {
            @rename($tmp, STN_CACHE_FILE);
        }
    }

    // Ambil beberapa URL sekaligus (paralel), jadi tidak antre satu per satu
    function stn_fetch_many(array $urls) {
        $out = array_fill_keys(array_keys($urls), null);
        $opts = [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 12,
            CURLOPT_USERAGENT => 'frihanhouse-f1/1.0', CURLOPT_HTTPHEADER => ['Accept: application/json'],
        ];
        if (!function_exists('curl_multi_init')) {
            foreach ($urls as $k => $u) {
                $ctx = stream_context_create(['http' => ['timeout' => 10, 'header' => "User-Agent: frihanhouse-f1/1.0\r\nAccept: application/json\r\n"]]);
                $body = @file_get_contents($u, false, $ctx);
                $j = ($body === false) ? null : json_decode($body, true);
                $out[$k] = is_array($j) ? $j : null;
            }
            return $out;
        }
        $mh = curl_multi_init();
        $hs = [];
        foreach ($urls as $k => $u) {
            $ch = curl_init($u);
            curl_setopt_array($ch, $opts);
            curl_multi_add_handle($mh, $ch);
            $hs[$k] = $ch;
        }
        do {
            $st = curl_multi_exec($mh, $running);
            if ($running) curl_multi_select($mh, 1.0);
        } while ($running && $st === CURLM_OK);
        foreach ($hs as $k => $ch) {
            $body = curl_multi_getcontent($ch);
            if ((int) curl_getinfo($ch, CURLINFO_HTTP_CODE) === 200 && $body) {
                $j = json_decode($body, true);
                if (is_array($j)) $out[$k] = $j;
            }
            curl_multi_remove_handle($mh, $ch);
            curl_close($ch);
        }
        curl_multi_close($mh);
        return $out;
    }

    function stn_parse_jolpica($year, $d, $c) {
        if ($d === null || $c === null) return null;
        $dl = $d['MRData']['StandingsTable']['StandingsLists'][0] ?? null;
        $cl = $c['MRData']['StandingsTable']['StandingsLists'][0] ?? null;
        $out = ['year' => (int) $year, 'round' => (int) ($dl['round'] ?? 0), 'drivers' => [], 'constructors' => []];
        foreach (($dl['DriverStandings'] ?? []) as $row) {
            $cons = $row['Constructors'] ?? [];
            $last = $cons ? $cons[count($cons) - 1] : [];
            $out['drivers'][] = [
                'pos'  => (int) ($row['position'] ?? 0),
                'name' => trim(($row['Driver']['givenName'] ?? '') . ' ' . ($row['Driver']['familyName'] ?? '')),
                'team' => (string) ($last['name'] ?? ''),
                'pts'  => (float) ($row['points'] ?? 0),
                'wins' => (int) ($row['wins'] ?? 0),
                'num'  => (int) ($row['Driver']['permanentNumber'] ?? 0),
                'last' => (string) ($row['Driver']['familyName'] ?? ''),
            ];
        }
        foreach (($cl['ConstructorStandings'] ?? []) as $row) {
            $out['constructors'][] = [
                'pos'  => (int) ($row['position'] ?? 0),
                'name' => (string) ($row['Constructor']['name'] ?? ''),
                'pts'  => (float) ($row['points'] ?? 0),
                'wins' => (int) ($row['wins'] ?? 0),
            ];
        }
        return $out;
    }

    // Tarik data terbaru: tahap 1 (3 request paralel) lalu tahap 2 OpenF1 (3 request paralel)
    function stn_pull($year) {
        $ob = 'https://api.openf1.org/v1';
        $jb = 'https://api.jolpi.ca/ergast/f1/' . (int) $year;
        $a = stn_fetch_many([
            'ss' => $ob . '/sessions?year=' . (int) $year . '&session_name=Race',
            'jd' => $jb . '/driverstandings.json',
            'jc' => $jb . '/constructorstandings.json',
        ]);
        $j = stn_parse_jolpica($year, $a['jd'], $a['jc']);

        $o = null;
        $done = [];
        foreach (($a['ss'] ?: []) as $s) {
            $end = strtotime((string) ($s['date_end'] ?? ''));
            if ($end && $end + 1800 <= time()) $done[] = $s;
        }
        if ($done) {
            usort($done, function ($x, $y) { return strcmp((string) $x['date_start'], (string) $y['date_start']); });
            $sk = (int) $done[count($done) - 1]['session_key'];
            $b = stn_fetch_many([
                'd'  => $ob . '/championship_drivers?session_key=' . $sk,
                'c'  => $ob . '/championship_teams?session_key=' . $sk,
                'dv' => $ob . '/drivers?session_key=' . $sk,
            ]);
            if ($b['d'] && $b['c'] && $b['dv']) {
                $info = [];
                foreach ($b['dv'] as $x) {
                    $info[(int) ($x['driver_number'] ?? 0)] = [
                        'name' => trim((string) ($x['first_name'] ?? '') . ' ' . (string) ($x['last_name'] ?? '')),
                        'team' => (string) ($x['team_name'] ?? ''),
                        'last' => (string) ($x['last_name'] ?? ''),
                    ];
                }
                $d = $b['d']; $c = $b['c'];
                usort($d, function ($x, $y) { return (int) $x['position_current'] - (int) $y['position_current']; });
                usort($c, function ($x, $y) { return (int) $x['position_current'] - (int) $y['position_current']; });
                $o = ['year' => (int) $year, 'round' => count($done), 'drivers' => [], 'constructors' => []];
                foreach ($d as $row) {
                    $n = (int) ($row['driver_number'] ?? 0);
                    $o['drivers'][] = [
                        'pos'  => (int) $row['position_current'],
                        'name' => $info[$n]['name'] ?? ('#' . $n),
                        'team' => $info[$n]['team'] ?? '',
                        'pts'  => (float) ($row['points_current'] ?? 0),
                        'wins' => 0,
                        'num'  => $n,
                        'last' => $info[$n]['last'] ?? '',
                    ];
                }
                foreach ($c as $row) {
                    $o['constructors'][] = [
                        'pos'  => (int) $row['position_current'],
                        'name' => (string) ($row['team_name'] ?? ''),
                        'pts'  => (float) ($row['points_current'] ?? 0),
                        'wins' => 0,
                    ];
                }
            }
        }

        // OpenF1 dulu. Kalau Jolpica sudah sama terbarunya, pakai Jolpica (ada data jumlah menang).
        if ($o === null || empty($o['drivers'])) return $j;
        if ($j !== null && !empty($j['drivers']) && (int) $j['round'] >= (int) $o['round']) return $j;
        if ($j !== null) {
            // Cocokkan pembalap lewat NOMOR dulu, lalu NAMA BELAKANG.
            // (Nama lengkap beda antar API: Jolpica "Andrea Kimi Antonelli", OpenF1 "Kimi Antonelli")
            foreach ($o['drivers'] as &$od) {
                $ol = mb_strtolower(trim((string) ($od['last'] ?? '')));
                foreach ($j['drivers'] as $jd) {
                    $jl = mb_strtolower(trim((string) ($jd['last'] ?? '')));
                    $same_num  = !empty($od['num']) && !empty($jd['num']) && (int) $od['num'] === (int) $jd['num'];
                    $same_last = $ol !== '' && $ol === $jl;
                    if ($same_num || $same_last) { $od['wins'] = $jd['wins']; break; }
                }
            }
            unset($od);
            foreach ($o['constructors'] as &$oc) {
                $on = mb_strtolower($oc['name']);
                foreach ($j['constructors'] as $jc) {
                    $jn = mb_strtolower($jc['name']);
                    if ($jn !== '' && $on !== '' && (mb_strpos($on, $jn) !== false || mb_strpos($jn, $on) !== false)) { $oc['wins'] = $jc['wins']; break; }
                }
            }
            unset($oc);
        }
        $o['wins_pending'] = true; // Jolpica belum menyusul: coba lagi nanti
        return $o;
    }

    // Berapa race musim ini yang sudah selesai + kapan race terakhir selesai (dari tabel f1_races)
    function stn_year_meta(array $races, $year, $now) {
        $n = 0; $last = 0;
        foreach ($races as $r) {
            $t = (int) strtotime((string) ($r['race_time'] ?? ''));
            if (!$t || (int) date('Y', $t) !== (int) $year) continue;
            $end = $t + 3 * 3600; // beri waktu API memperbarui hasil
            if ($end <= $now) { $n++; $last = max($last, $end); }
        }
        return [$n, $last];
    }

    // Perlu diperbarui? Hanya kalau ada race baru selesai sejak data terakhir dicek.
    function stn_needs_refresh(array $e, $last_end, $now) {
        if ((int) ($e['checked_for'] ?? -1) >= $last_end) return false;  // sudah lengkap -> diam sampai race berikutnya
        return $now - (int) ($e['checked_at'] ?? 0) >= 1800;               // API belum update -> coba lagi tiap 30 menit
    }

    function stn_refresh(array &$cache, $year, $expected, $last_end, $now) {
        $e = $cache[$year] ?? ['data' => null];
        $fresh = stn_pull($year);
        if ($fresh !== null && (!empty($fresh['drivers']) || empty($e['data']))) $e['data'] = $fresh;
        $d = $e['data'];
        $complete = $d && (int) ($d['round'] ?? 0) >= $expected && empty($d['wins_pending']);
        $pre_season = ($expected === 0 && $fresh !== null);
        $give_up = ($d && $last_end > 0 && $now - $last_end > 3 * 86400); // 3 hari tetap belum update -> berhenti mencoba
        if ($complete || $pre_season || $give_up) $e['checked_for'] = $last_end;
        $e['checked_at'] = $now;
        $cache[$year] = $e;
    }

    // Ambil data satu musim. Kalau belum pernah ada sama sekali: ambil langsung (sekali saja).
    // Kalau sudah ada: tampilkan yang ada, pembaruan dijadwalkan ke belakang layar.
    function stn_use(array &$cache, $year, array $races, $now, array &$jobs) {
        $year = (int) $year;
        list($exp, $last) = stn_year_meta($races, $year, $now);
        if (!isset($cache[$year])) {
            stn_refresh($cache, $year, $exp, $last, $now);
            stn_cache_save($cache);
        } elseif (stn_needs_refresh($cache[$year], $last, $now)) {
            $jobs[$year] = [$exp, $last];
        }
        return $cache[$year]['data'] ?? null;
    }
    function stn_pts($p) { return ($p == floor($p)) ? (string) (int) $p : rtrim(rtrim(number_format($p, 1, '.', ''), '0'), '.'); }

    // Tentukan musim & mode tampilan (tabel / juara dunia)
    $stn = null; $stn_champ = false; $stn_unlock = 0;
    $stn_cache = []; $stn_jobs = []; $stn_dirty = false;
    try {
        $stn_unfinished = null;
        foreach ($all_races as $r) {
            $t = (int) strtotime((string) ($r['race_time'] ?? ''));
            if ($t && $t + 2.5 * 3600 >= $now) { $stn_unfinished = $r; break; }
        }
        $stn_last = $all_races ? $all_races[count($all_races) - 1] : null;
        if ($stn_unfinished) $stn_year = (int) date('Y', strtotime($stn_unfinished['race_time']));
        elseif ($stn_last && strtotime((string) $stn_last['race_time'])) $stn_year = (int) date('Y', strtotime($stn_last['race_time']));
        else $stn_year = (int) date('Y');
        $stn_done = ($all_races && !$stn_unfinished);

        $stn_year_races = 0;
        foreach ($all_races as $r) {
            $t = (int) strtotime((string) ($r['race_time'] ?? ''));
            if ($t && (int) date('Y', $t) === $stn_year) $stn_year_races++;
        }

        $stn_cache = stn_cache_load();
        // Hapus otomatis: musim yang lebih tua dari musim lalu
        foreach (array_keys($stn_cache) as $y) {
            if ((int) $y < $stn_year - 1) { unset($stn_cache[$y]); $stn_dirty = true; }
        }

        $stn = stn_use($stn_cache, $stn_year, $all_races, $now, $stn_jobs);
        if ($stn !== null && empty($stn['drivers'])) {
            // Musim baru belum punya poin: tampilkan juara dunia musim lalu
            $stn_prev = stn_use($stn_cache, $stn_year - 1, $all_races, $now, $stn_jobs);
            if ($stn_prev && !empty($stn_prev['drivers'])) { $stn = $stn_prev; $stn_champ = true; $stn_unlock = $stn_year; }
            else { $stn = null; }
        } elseif ($stn !== null && $stn_done && (int) $stn['round'] >= $stn_year_races) {
            // Semua GP selesai dan data API sudah final: tampilkan juara dunia
            $stn_champ = true; $stn_unlock = $stn_year + 1;
        }
    } catch (Throwable $e) { $stn = null; }

    $stn_fav_names = []; $stn_fav_teams = [];
    foreach ($drivers as $fd) {
        $np = preg_split('/\s+/', trim((string) $fd['name']));
        $stn_fav_names[] = mb_strtolower(end($np));
        $stn_fav_teams[] = mb_strtolower((string) ($fd['team'] ?? ''));
    }
    ?>
    <?php if ($stn !== null && !empty($stn['drivers'])): ?>
    <!-- KLASEMEN -->
    <section class="stn-section">
        <h2 class="schedule-header"><?= $stn_champ ? 'Juara Dunia ' . (int) $stn['year'] : 'Klasemen ' . (int) $stn['year'] ?></h2>
        <?php if ($stn_champ): ?>
            <p class="sched-note">Musim <?= (int) $stn['year'] ?> selesai &bull; klasemen lengkap kembali setelah GP pertama musim <?= (int) $stn_unlock ?></p>
            <?php $cd = $stn['drivers'][0]; $cc = $stn['constructors'][0] ?? null; ?>
            <?php
            $stn_img_wdc = '/assets/uploads/WDC-Trophies.png';
$stn_img_wcc = '/assets/uploads/WCC-Trophies.png';
            ?>
            <div class="stn-champs">
                <article class="stn-champ reveal" style="--spot: <?= htmlspecialchars(pg_f1_color(['team' => $cd['team']])) ?>;">
                    <div class="stn-flag"></div>
                    <div class="stn-in">
                        <div class="stn-tag">Juara Dunia Driver <?= (int) $stn['year'] ?></div>
                        <div class="stn-stage">
                            <div class="stn-wm" aria-hidden="true">WDC</div>
                            <div class="stn-halo" aria-hidden="true"></div>
                            <img class="stn-trophy" src="<?= $stn_img_wdc ?>" alt="Trofi Juara Dunia Driver" loading="lazy" decoding="async" onerror="this.style.display='none'">
                        </div>
                        <h3 class="stn-name"><?= htmlspecialchars($cd['name']) ?></h3>
                        <div class="stn-team"><?= htmlspecialchars($cd['team']) ?></div>
                    </div>
                    <div class="stn-stats">
                        <div><b><?= stn_pts($cd['pts']) ?></b><span>Poin</span></div>
                        <div><b><?= (int) $cd['wins'] ?></b><span>Menang</span></div>
                    </div>
                </article>
                <?php if ($cc): ?>
                <article class="stn-champ reveal" style="--spot: <?= htmlspecialchars(pg_f1_color(['team' => $cc['name']])) ?>; --d: 0.12s;">
                    <div class="stn-flag"></div>
                    <div class="stn-in">
                        <div class="stn-tag">Juara Dunia Konstruktor <?= (int) $stn['year'] ?></div>
                        <div class="stn-stage">
                            <div class="stn-wm" aria-hidden="true">WCC</div>
                            <div class="stn-halo" aria-hidden="true"></div>
                            <img class="stn-trophy" src="<?= $stn_img_wcc ?>" alt="Trofi Juara Dunia Konstruktor" loading="lazy" decoding="async" onerror="this.style.display='none'">
                        </div>
                        <h3 class="stn-name"><?= htmlspecialchars($cc['name']) ?></h3>
                    </div>
                    <div class="stn-stats">
                        <div><b><?= stn_pts($cc['pts']) ?></b><span>Poin</span></div>
                        <div><b><?= (int) $cc['wins'] ?></b><span>Menang</span></div>
                    </div>
                </article>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="stn-grid">
                <div class="stn-box reveal">
                    <div class="stn-label">Driver</div>
                    <div class="stn-scroll"><table class="stn-table">
                        <thead><tr><th>#</th><th>Driver</th><th class="num">Poin</th></tr></thead>
                        <tbody>
                        <?php foreach ($stn['drivers'] as $row): ?>
                            <?php $isfav = false; $ln = mb_strtolower((string) $row['name']); foreach ($stn_fav_names as $fn) { if ($fn !== '' && mb_strpos($ln, $fn) !== false) { $isfav = true; break; } } ?>
                            <tr class="<?= $isfav ? 'fav' : '' ?>">
                                <td class="pos"><?= (int) $row['pos'] ?></td>
                                <td><span class="nm"><?= htmlspecialchars($row['name']) ?><?= $isfav ? ' ★' : '' ?></span><span class="sub"><?= htmlspecialchars($row['team']) ?></span></td>
                                <td class="num"><?= stn_pts($row['pts']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table></div>
                </div>
                <?php if (!empty($stn['constructors'])): ?>
                <div class="stn-box reveal" style="--d: 0.12s;">
                    <div class="stn-label">Konstruktor</div>
                    <div class="stn-scroll"><table class="stn-table">
                        <thead><tr><th>#</th><th>Tim</th><th class="num">Poin</th></tr></thead>
                        <tbody>
                        <?php foreach ($stn['constructors'] as $row): ?>
                            <?php $isfav = false; $tn = mb_strtolower((string) $row['name']); foreach ($stn_fav_teams as $ft) { if ($tn !== '' && $ft !== '' && mb_strpos($ft, $tn) !== false) { $isfav = true; break; } } ?>
                            <tr class="<?= $isfav ? 'fav' : '' ?>">
                                <td class="pos"><?= (int) $row['pos'] ?></td>
                                <td><span class="nm"><?= htmlspecialchars($row['name']) ?><?= $isfav ? ' ★' : '' ?></span></td>
                                <td class="num"><?= stn_pts($row['pts']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table></div>
                </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </section>
    <?php endif; ?>

    <!-- SCHEDULE LIST -->
    <section class="schedule-section">
        <h2 class="schedule-header">Race Calendar</h2>
        <p class="sched-note">Semua waktu dalam WIB</p>

        <?php if ($next !== null): ?>
            <?php
                $r = $next['r']; $st = $next['st']; $rd = pg_date($next['ts']);
                $live = ($st['class'] === 'status-live');
                $cur = null;
                foreach ($next['sessions'] as $s) { if ($s['state'] === 'live' || $s['state'] === 'next') { $cur = $s; break; } }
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
                <?php if (count($next['sessions']) > 0): ?><?= pg_session_list($next['sessions'], 'sess') ?><?php endif; ?>
            </article>
        <?php endif; ?>

        <?php if (count($rest) > 0): ?>
            <div class="sched-grid">
                <?php foreach ($rest as $i => $it): ?>
                    <?php $r = $it['r']; $st = $it['st']; $rd = pg_date($it['ts']); ?>
                    <article class="fx-card reveal <?= $st['class'] === 'status-finished' ? 'is-done' : '' ?>" style="--d: <?= $i * 0.08 ?>s;">
                        <div class="fx-idx"><?= str_pad($i + 1, 2, '0', STR_PAD_LEFT) ?></div>
                        <div class="fx-top">
                            <span class="fx-league"><?= !empty($r['is_sprint']) ? 'Sprint Weekend' : 'Grand Prix' ?></span>
                            <span class="fx-badge <?= $st['class'] ?>"><?= pg_f1_badge($st['class'], $it['ts']) ?></span>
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
                            <div class="fx-more"><div><?= pg_session_list($it['sessions'], 'fx-sess') ?></div></div>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if ($next === null && count($rest) === 0): ?>
            <p class="sched-empty">Musim telah berakhir. Belum ada kalender balapan baru yang dicatat.</p>
        <?php endif; ?>
    </section>
</main>

<script>
(function () {
    var reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    /* ---------- Tilt + cahaya mengikuti kursor (perangkat dengan mouse) ---------- */
    if (!reduce && window.matchMedia('(hover: hover)').matches) {
        document.querySelectorAll('.spot-card').forEach(function (card) {
            card.addEventListener('pointermove', function (e) {
                var r = card.getBoundingClientRect();
                var x = (e.clientX - r.left) / r.width - 0.5;
                var y = (e.clientY - r.top) / r.height - 0.5;
                card.style.setProperty('--ry', (x * 6) + 'deg');
                card.style.setProperty('--rx', (-y * 6) + 'deg');
                card.style.setProperty('--mx', ((x + 0.5) * 100) + '%');
                card.style.setProperty('--my', ((y + 0.5) * 100) + '%');
            });
            card.addEventListener('pointerleave', function () {
                card.style.setProperty('--rx', '0deg');
                card.style.setProperty('--ry', '0deg');
            });
        });
    }

    /* ---------- Hitung mundur ke jadwal berikutnya ---------- */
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

    /* ---------- Buka/tutup daftar sesi (kartu F1) ---------- */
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

<?php include '../includes/footer.php'; ?>
<?php
// ---------- Update klasemen di belakang layar (setelah halaman sampai ke pengunjung) ----------
if (!empty($stn_jobs)) {
    ignore_user_abort(true);
    @set_time_limit(60);
    // Tandai dulu supaya pengunjung lain tidak ikut memanggil API dalam 30 menit ke depan
    foreach ($stn_jobs as $y => $m) $stn_cache[$y]['checked_at'] = $now;
    stn_cache_save($stn_cache);

    // Kirim halaman ke browser sekarang juga, lalu lanjut kerja di server
    if (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
    } elseif (function_exists('litespeed_finish_request')) {
        litespeed_finish_request();
    } else {
        $html = '';
        while (ob_get_level() > 0) { $html = ob_get_clean() . $html; }
        if (!headers_sent()) {
            header('Connection: close');
            header('Content-Encoding: none');
            header('Content-Length: ' . strlen($html));
        }
        echo $html;
        flush();
    }

    foreach ($stn_jobs as $y => $m) stn_refresh($stn_cache, $y, $m[0], $m[1], $now);
    stn_cache_save($stn_cache);
} elseif (!empty($stn_dirty)) {
    stn_cache_save($stn_cache);
}
