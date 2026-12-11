<?php
// frihantara/football/index.php
ob_start(); // halaman ditampung dulu supaya bisa dikirim duluan sebelum update klasemen di belakang layar
require_once '../config/database.php';

date_default_timezone_set('Asia/Jakarta');

// Ambil Data Klub
$teams = $pdo->query("SELECT * FROM football_teams LIMIT 2")->fetchAll();

// Ambil SEMUA Jadwal Pertandingan
$all_matches = $pdo->query("SELECT * FROM football_matches ORDER BY match_date ASC")->fetchAll();

// LOGIKA BLOK PER-5 JADWAL
$chunks = array_chunk($all_matches, 5); // Pecah semua jadwal jadi grup-grup isi 5
$matches_to_show = [];
$now = time();
$grace_hours = 0; // 0 = begitu ke-5 pertandingan selesai, langsung ganti ke 5 pertandingan berikutnya

foreach ($chunks as $chunk) {
    $chunk_has_active = false;
    foreach ($chunk as $m) {
        $end_time = strtotime($m['match_date']) + (2 * 3600) + ($grace_hours * 3600); // 2 jam main + masa tampil setelah selesai
        if ($end_time >= $now) {
            $chunk_has_active = true; // Di blok ini masih ada yang belum selesai
            break;
        }
    }
    
    // Jika di blok isi 5 ini ada yang belum selesai, jadikan blok ini yang ditampilkan ke pengunjung
    if ($chunk_has_active) {
        $matches_to_show = $chunk;
        break; 
    }
}

// Fungsi Cerdas Waktu Otomatis
function getFrontendMatchStatus($datetime_str) {
    $match_time = strtotime($datetime_str);
    $now = time();
    $end_time = $match_time + (2 * 3600); 
    
    $match_date = date('Y-m-d', $match_time);
    $today = date('Y-m-d', $now);
    
    if ($now < $match_time) {
        if ($match_date === $today) {
            return ['text' => 'HARI INI, ' . date('H:i', $match_time) . ' WIB', 'class' => 'status-today'];
        } else {
            return ['text' => date('d M Y, H:i', $match_time), 'class' => 'status-upcoming'];
        }
    } elseif ($now >= $match_time && $now <= $end_time) {
        return ['text' => 'SEDANG MAIN', 'class' => 'status-live'];
    } else {
        return ['text' => 'SELESAI', 'class' => 'status-finished'];
    }
}

include '../includes/header.php';
?>

<style>
    /* ==========================================================================
       FOOTBALL PAGE — EDITORIAL BRUTALIST PRO (WITH FULL TRANSITIONS)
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
    @keyframes marquee { 0% { transform: translateX(0); } 100% { transform: translateX(-50%); } }

    /* =========================================================
       MARQUEE SEPARATOR (RUNNING TEXT)
       ========================================================= */
    .marquee-container { width: 100%; overflow: hidden; background: var(--text-main); color: var(--surface-color); padding: 20px 0; border-bottom: 2px solid var(--border-dark); }
    .marquee-content { display: flex; width: max-content; white-space: nowrap; animation: marquee 20s linear infinite; font-family: var(--font-body); font-weight: 700; text-transform: uppercase; font-size: 16px; letter-spacing: 2px; }
    .marquee-content span { margin: 0 40px; display: flex; align-items: center; }
    .marquee-content span.dot { font-size: 10px; color: var(--accent-color); }

    /* =========================================================
       HERO SECTION
       ========================================================= */
    .football-hero {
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

    .football-hero-content { 
        position: relative; 
        z-index: 2; 
    }

    .football-label {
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

    .football-title-wrapper {
        overflow: hidden;
        margin-bottom: 20px;
    }

    .football-title {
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

    .football-title:hover {
        color: transparent;
        -webkit-text-stroke: 2px var(--border-dark);
        text-shadow: 10px 10px 0px rgba(0,0,0,0.05);
    }
    
    .football-subtitle {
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

    .club-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 28px; }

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
    .fx-card > .fx-meta { margin-top: auto; } /* info stadion rata di bawah kartu */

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

    .sched-empty { padding: 40px 0; border-top: 2px solid var(--border-dark); font-family: var(--font-body); font-style: italic; color: var(--text-muted); }

    @media (prefers-reduced-motion: reduce) {
        .reveal { opacity: 1; translate: 0 0; transition: none; }
        .spot-card, .club-card, .fx-card, .next-card, .cd-live, .fx-badge, .next-tag .dot::after { transition: none; animation: none; }
    }
    /* =========================================================
       KLASEMEN LIGA (ESPN) — gaya sama dengan klasemen F1
       ========================================================= */
    .kl-section { padding: 80px 5%; border-bottom: 2px solid var(--border-dark); background: var(--surface-color); }
    .kl-grid { display: grid; grid-template-columns: 1fr; gap: 40px; }
    @media (min-width: 1100px) { .kl-grid { grid-template-columns: 1fr 1fr; align-items: start; } }
    .kl-box { border: 2px solid var(--border-dark); background: var(--surface-color); box-shadow: var(--sh, 6px) var(--sh, 6px) 0 var(--border-dark); min-width: 0; }
    .kl-label { display: flex; justify-content: space-between; gap: 12px; padding: 10px 16px; background: var(--border-dark); color: var(--surface-color); font-family: var(--font-body); font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 2px; }
    .kl-label span:last-child { color: #aaaaaa; }
    .kl-scroll { overflow-x: auto; -webkit-overflow-scrolling: touch; }
    .kl-table { width: 100%; border-collapse: collapse; font-family: var(--font-body); font-size: 13px; }
    .kl-table th { text-align: left; padding: 10px 10px; font-size: 11px; text-transform: uppercase; letter-spacing: 1px; color: var(--text-muted); border-bottom: 2px solid var(--border-dark); white-space: nowrap; }
    .kl-table th.num { text-align: right; }
    .kl-table td { padding: 9px 10px; border-bottom: 1px dashed var(--border-color); text-transform: uppercase; }
    .kl-table tr:last-child td { border-bottom: 0; }
    .kl-table .pos { width: 34px; font-family: var(--font-heading); font-size: 15px; font-weight: 900; }
    .kl-table .num { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
    .kl-table .pts { font-weight: 700; }
    .kl-team { display: flex; align-items: center; gap: 10px; min-width: 0; }
    .kl-logo { flex: none; width: 22px; height: 22px; display: inline-flex; align-items: center; justify-content: center; }
    .kl-logo img { width: 100%; height: 100%; object-fit: contain; display: block; }
    .kl-team .nm { white-space: nowrap; }
    .kl-table tr.fav td { background: color-mix(in srgb, var(--spot) 12%, transparent); }
    .kl-table tr.fav td:first-child { box-shadow: inset 4px 0 0 var(--spot); }
    .kl-table tr.fav .nm { font-weight: 700; }
    @media (max-width: 600px) { .kl-wide { display: none; } .kl-table { font-size: 12px; } .kl-table td, .kl-table th { padding-left: 7px; padding-right: 7px; } }

    .kl-champ { --spot: var(--accent-color); position: relative; overflow: hidden; isolation: isolate; padding: 0 0 24px; background: var(--text-main); color: #ffffff; border: 2px solid var(--border-dark); box-shadow: var(--sh, 6px) var(--sh, 6px) 0 var(--spot); transition: box-shadow 0.35s ease; min-width: 0; }
    .kl-champ::before { content: ''; position: absolute; inset: 0; z-index: -1; pointer-events: none; background-image: radial-gradient(rgba(255,255,255,0.08) 1.5px, transparent 1.5px); background-size: 26px 26px; }
    .kl-champ:hover { box-shadow: var(--shh, 12px) var(--shh, 12px) 0 var(--spot); }
    .kl-champ-tag { display: inline-block; margin: 24px 20px 0; padding: 8px 14px; background: var(--spot); color: #ffffff; font-family: var(--font-body); font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 2px; }
    .kl-champ-stage { height: 190px; margin: 10px 0; display: flex; align-items: center; justify-content: center; background: radial-gradient(circle, color-mix(in srgb, var(--spot) 45%, transparent) 0%, transparent 65%); }
    .kl-champ-stage img { height: 150px; width: auto; max-width: 70%; object-fit: contain; transition: transform 0.35s ease; }
    .kl-champ:hover .kl-champ-stage img { transform: translateY(-6px) rotate(-3deg); }
    .kl-champ-name { margin: 0 20px; font-family: var(--font-heading); font-size: clamp(32px, 7vw, 56px); font-weight: 900; line-height: 0.95; text-transform: uppercase; letter-spacing: -2px; overflow-wrap: anywhere; }
    .kl-champ-stats { display: grid; grid-template-columns: repeat(3, 1fr); margin: 24px 20px 0; border-top: 1px dashed rgba(255,255,255,0.3); border-bottom: 1px dashed rgba(255,255,255,0.3); }
    .kl-champ-stats > div { padding: 14px 6px; }
    .kl-champ-stats > div + div { border-left: 1px dashed rgba(255,255,255,0.3); }
    .kl-champ-stats b { display: block; font-family: var(--font-heading); font-size: clamp(26px, 5vw, 40px); font-weight: 900; line-height: 1; font-variant-numeric: tabular-nums; }
    .kl-champ-stats span { display: block; margin-top: 6px; font-family: var(--font-body); font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: 1px; color: #aaaaaa; }
    .kl-champ-note { margin: 16px 20px 0; font-family: var(--font-body); font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 1px; color: #aaaaaa; }
    @media (min-width: 768px) { .kl-champ-tag { margin: 30px 32px 0; } .kl-champ-name, .kl-champ-stats, .kl-champ-note { margin-left: 32px; margin-right: 32px; } }
    /* Kartu juara liga: disamakan persis dengan kartu Juara Dunia di halaman F1 */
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
    .stn-champ { box-shadow: var(--sh, 6px) var(--sh, 6px) 0 var(--spot); }
    .stn-champ:hover { box-shadow: var(--shh, 12px) var(--shh, 12px) 0 var(--spot); }
    .kl-grid > .stn-champ { align-self: start; }
    .stn-champ .stn-wm { font-size: 88px; }
    @media (min-width: 768px) { .stn-champ .stn-wm { font-size: 112px; } }
    .kl-done + .kl-done { margin-top: -30px; }
    .kl-man-top { display: flex; align-items: center; justify-content: space-between; gap: 20px; margin: 20px 20px 18px; }
    .kl-man-pos { font-family: var(--font-heading); font-size: clamp(90px, 22vw, 150px); font-weight: 900; line-height: 0.8; letter-spacing: -0.05em; color: transparent; -webkit-text-stroke: 2px #ffffff; }
    .kl-man-pos small { display: block; margin-bottom: 10px; font-family: var(--font-body); font-size: 11px; font-weight: 700; letter-spacing: 2px; text-transform: uppercase; color: #aaaaaa; -webkit-text-stroke: 0; }
    .kl-man-top img { width: min(34%, 130px); height: auto; object-fit: contain; filter: drop-shadow(0 0 24px color-mix(in srgb, var(--spot) 60%, transparent)); transition: transform 0.35s ease; }
    .kl-manual:hover .kl-man-top img { transform: rotate(-4deg) scale(1.05); }
    @media (min-width: 768px) { .kl-man-top { margin: 26px 32px 20px; } }
    @media (prefers-reduced-motion: reduce) { .kl-champ, .kl-champ-stage img, .kl-man-top img { transition: none; } }
</style>

<main>
    <!-- HERO SECTION -->
    <section class="football-hero">
        <div class="hero-bg-pattern"></div>
        <div class="football-hero-content">
            <div class="football-label">The Passion</div>
            <div class="football-title-wrapper">
                <h1 class="football-title">The Beautiful<br>Game<span style="color: var(--accent-color); -webkit-text-stroke: 0;">.</span></h1>
            </div>
            <p class="football-subtitle">Dua kubu. Satu lapangan. Dokumentasi jadwal pertandingan dari klub yang selalu saya ikuti.</p>
        </div>
    </section>

    <!-- RUNNING TEXT -->
    <div class="marquee-container">
        <div class="marquee-content">
            <span>Matchday</span> <span class="dot">✦</span>
            <span>Kickoff</span> <span class="dot">✦</span>
            <span>Supporter</span> <span class="dot">✦</span>
            <span>Fixtures</span> <span class="dot">✦</span>
            <span>Passion</span> <span class="dot">✦</span>
            <span>Matchday</span> <span class="dot">✦</span>
            <span>Kickoff</span> <span class="dot">✦</span>
            <span>Supporter</span> <span class="dot">✦</span>
            <span>Fixtures</span> <span class="dot">✦</span>
            <span>Passion</span> <span class="dot">✦</span>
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
function pg_date($ts) {
    $m = ['JAN','FEB','MAR','APR','MEI','JUN','JUL','AGU','SEP','OKT','NOV','DES'];
    return ['day' => date('d', $ts), 'mon' => $m[(int)date('n', $ts) - 1] . ' ' . date('Y', $ts), 'time' => date('H:i', $ts) . ' WIB'];
}
function pg_badge($class, $ts) {
    if ($class === 'status-live') return 'LIVE';
    if ($class === 'status-finished') return 'SELESAI';
    $days = (int) floor((strtotime(date('Y-m-d', $ts)) - strtotime('today')) / 86400);
    return $days > 0 ? 'H-' . $days : 'HARI INI';
}
// Cocokkan nama tim di jadwal dengan klub favorit (return warna klub, atau null)
function pg_fav_color($name, array $teams) {
    $n = strtolower(trim((string)$name));
    if ($n === '') return null;
    foreach ($teams as $t) {
        $f = strtolower(trim((string)$t['name']));
        if ($f !== '' && (strpos($n, $f) !== false || strpos($f, $n) !== false)) return pg_safe_color($t['color']);
    }
    return null;
}

// Pisahkan jadwal: satu "next" (belum selesai pertama) + sisanya jadi kartu
$next = null;
$rest = [];
foreach ($matches_to_show as $m) {
    $item = ['m' => $m, 'st' => getFrontendMatchStatus($m['match_date']), 'ts' => strtotime($m['match_date'])];
    if ($next === null && $item['st']['class'] !== 'status-finished') { $next = $item; } else { $rest[] = $item; }
}
?>

    <!-- TEAMS GRID -->
    <section class="fav-section">
        <div class="sec-kicker"><b>Klub Favorit</b></div>
        <div class="fav-grid">
            <?php foreach ($teams as $i => $team): ?>
                <?php
                    $logo_src = filter_var($team['logo'], FILTER_VALIDATE_URL) ? $team['logo'] : '../assets/uploads/' . $team['logo'];
                    $spot = pg_safe_color($team['color']);
                    $words = preg_split('/\s+/', trim((string)$team['name']));
                    $name_len = max(5, max(array_map('mb_strlen', $words)));
                    $no = str_pad($i + 1, 2, '0', STR_PAD_LEFT);
                ?>
                <div class="club-wrap">
                <article class="club-card reveal" tabindex="0" style="--spot: <?= htmlspecialchars($spot) ?>; --len: <?= (int)$name_len ?>; --d: <?= $i * 0.12 ?>s;">
                    <div class="club-stage">
                        <span class="club-tag">Supporter &bull; <?= $no ?></span>
                        <?php if($team['logo']): ?><img class="club-logo" src="<?= htmlspecialchars($logo_src) ?>" alt="<?= htmlspecialchars($team['name']) ?>"><?php endif; ?>
                        <h2 class="club-title"><?php foreach ($words as $w): ?><span><?= htmlspecialchars($w) ?></span><?php endforeach; ?></h2>
                    </div>
                    <div class="club-stub">
                        <div class="club-no"><?= $no ?></div>
                        <span class="club-chip"><?= htmlspecialchars($team['league']) ?></span>
                        <?php if (!empty($team['description'])): ?><p><?= htmlspecialchars($team['description']) ?></p><?php endif; ?>
                        <div class="club-code">Klub Favorit &bull; <b>No. <?= $no ?></b></div>
                    </div>
                </article>
                </div>
            <?php endforeach; ?>
        </div>
    </section>

    <!-- SCHEDULE LIST -->
    <?php
    // ---------- KLASEMEN LIGA (ESPN, gratis tanpa API key) ----------
    // Model sama seperti klasemen F1:
    // - Cache di SATU file (football/football-cache.php), bukan di database.
    // - Halaman tidak menunggu API: data lama langsung tampil, pembaruan jalan di belakang layar (maks. tiap 6 jam).
    // - Tiap liga cuma menyimpan musim ini + musim lalu. Begitu musim baru mulai, musim yang lebih lama terhapus otomatis.
    // - Kalau API gagal, yang tampil data terakhir yang tersimpan.
    // Tambah/ganti liga cukup di daftar ini (kode liga ESPN): esp.1 = LaLiga, idn.1 = Super League Indonesia.
    $KL_LEAGUES = ['esp.1' => 'LaLiga', 'idn.1' => 'Super League'];
    // Liga yang diambil dari tabel futbol24 (ESPN telat memasukkan musim baru Liga Indonesia). ESPN jadi cadangan.
    // Alamat musim dibentuk otomatis: futbol24.com/national/<path>/<tahun>-<tahun+1>/table
    $KL_F24 = ['idn.1' => 'Indonesia/Super-League'];
    // Trofi untuk kartu juara (seperti WDC/WCC di halaman F1)
    $KL_TROPHY = [
        'esp.1' => 'https://frihantara-media.vercel.app/2026/12/trofi-la-liga.webp',
        'idn.1' => 'https://frihantara-media.vercel.app/2026/12/trofi-bri-super-league.webp',
    ];
    define('KL_CACHE_FILE', __DIR__ . '/football-cache.php');
    define('KL_REFRESH', 6 * 3600);

    function kl_cache_load() {
        $raw = @file_get_contents(KL_CACHE_FILE);
        if ($raw === false) return [];
        $p = strpos($raw, "\n");
        $j = ($p === false) ? null : json_decode(substr($raw, $p + 1), true);
        return is_array($j) ? $j : [];
    }
    function kl_cache_save(array $cache) {
        // Baris pertama berisi exit PHP supaya isi file tidak bisa dibaca lewat browser
        $tmp = KL_CACHE_FILE . '.tmp';
        if (@file_put_contents($tmp, "<?php exit; ?>\n" . json_encode($cache, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX) !== false) {
            @rename($tmp, KL_CACHE_FILE);
        }
    }
    // Musim sepak bola mulai pertengahan tahun: Juli-Desember = musim tahun ini, Januari-Juni = musim tahun lalu
    function kl_season_now($ts) { return ((int) date('n', $ts) >= 7) ? (int) date('Y', $ts) : (int) date('Y', $ts) - 1; }
    function kl_season_label($y) { return $y . '/' . substr((string) ($y + 1), -2); }

    // Ambil halaman (dipakai futbol24)
    function kl_http($url) {
        $ua = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0 Safari/537.36';
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 15,
                CURLOPT_ENCODING => '', CURLOPT_USERAGENT => $ua, CURLOPT_HTTPHEADER => ['Accept: text/html,application/xhtml+xml', 'Accept-Language: en-US,en;q=0.9']]);
            $body = curl_exec($ch);
            $ok = ((int) curl_getinfo($ch, CURLINFO_HTTP_CODE) === 200);
            curl_close($ch);
            return $ok ? $body : false;
        }
        return @file_get_contents($url, false, stream_context_create(['http' => ['timeout' => 12, 'header' => "User-Agent: $ua\r\n"]]));
    }
    // Baca tabel klasemen dari halaman futbol24
    function kl_fetch_f24($path, $season) {
        $html = kl_http('https://www.futbol24.com/national/' . $path . '/' . (int) $season . '-' . ((int) $season + 1) . '/table');
        if (!$html) return null;
        $parts = preg_split('/class="f-league-table__row"/', $html);
        array_shift($parts);
        $rows = [];
        foreach ($parts as $seg) {
            if (!preg_match('/f-league-table__cell--position".*?>\s*(\d+)\s*</s', $seg, $mp)) continue;
            if (!preg_match('/f-league-table__cell--team".*?<a[^>]*>(.*?)<\/a>/s', $seg, $mt)) continue;
            $name = trim(html_entity_decode(strip_tags($mt[1]), ENT_QUOTES, 'UTF-8'));
            $logo = '';
            if (preg_match('/<img[^>]*\bsrc="([^"]+)"/', $mt[1], $mi)) {
                $src = html_entity_decode($mi[1], ENT_QUOTES, 'UTF-8');
                if (strpos($src, '//') === 0) $src = 'https:' . $src;
                elseif ($src !== '' && $src[0] === '/') $src = 'https://www.futbol24.com' . $src;
                if (preg_match('#^https?://#', $src)) $logo = $src;
            }
            // Atribut tambahan (mis. data-v-xxxx) boleh ada setelah class, jadi pakai [^>]*
            preg_match('/cell--stat gp"[^>]*>\s*(\d+)/', $seg, $mg);
            preg_match('/cell--points"[^>]*>\s*(-?\d+)/', $seg, $mpt);
            preg_match_all('/cell--stat"[^>]*>\s*(-?\d+)/', $seg, $ms);
            preg_match('/cell--goals"[^>]*>\s*(\d+)\s*-\s*(\d+)/', $seg, $mgl);
            if ($name === '' || !isset($mg[1], $mpt[1]) || count($ms[1]) < 3) continue;
            $rows[] = ['pos' => (int) $mp[1], 'name' => $name, 'short' => $name, 'logo' => $logo,
                'p' => (int) $mg[1], 'w' => (int) $ms[1][0], 'd' => (int) $ms[1][1], 'l' => (int) $ms[1][2],
                'gf' => (int) ($mgl[1] ?? 0), 'ga' => (int) ($mgl[2] ?? 0), 'pts' => (int) $mpt[1]];
        }
        if (count($rows) < 4) return null; // halaman berubah / tidak lengkap -> anggap gagal
        usort($rows, function ($a, $b) { return $a['pos'] <=> $b['pos']; });
        return ['season' => (int) $season, 'rows' => $rows, 'src' => 'futbol24'];
    }
    // Sumber utama: futbol24 (kalau liganya terdaftar di $KL_F24), cadangan: ESPN
    function kl_fetch($league, $season) {
        global $KL_F24;
        if (!empty($KL_F24[$league])) {
            $f = kl_fetch_f24($KL_F24[$league], $season);
            if ($f && kl_started($f)) return $f;
            $e = kl_fetch_espn($league, $season);
            if ($e && kl_started($e)) return $e;
            return $f ?: $e;
        }
        return kl_fetch_espn($league, $season);
    }
    function kl_fetch_espn($league, $season) {
        $url = 'https://site.api.espn.com/apis/v2/sports/soccer/' . rawurlencode($league) . '/standings?season=' . (int) $season;
        $body = false;
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 12,
                CURLOPT_USERAGENT => 'frihanhouse-football/1.0', CURLOPT_HTTPHEADER => ['Accept: application/json']]);
            $body = curl_exec($ch);
            if ((int) curl_getinfo($ch, CURLINFO_HTTP_CODE) !== 200) $body = false;
            curl_close($ch);
        } else {
            $body = @file_get_contents($url, false, stream_context_create(['http' => ['timeout' => 10, 'header' => "User-Agent: frihanhouse-football/1.0\r\n"]]));
        }
        $j = $body ? json_decode($body, true) : null;
        if (!is_array($j)) return null;
        $st = $j['children'][0]['standings'] ?? ($j['standings'] ?? null);
        if (!is_array($st)) return null;
        if (isset($st['season']) && (int) $st['season'] !== (int) $season) return null; // API mengembalikan musim lain
        $rows = [];
        foreach (($st['entries'] ?? []) as $e) {
            $s = [];
            foreach (($e['stats'] ?? []) as $x) { if (isset($x['name'])) $s[$x['name']] = $x['value'] ?? ($x['displayValue'] ?? 0); }
            $t = $e['team'] ?? [];
            $rows[] = [
                'pos' => (int) ($s['rank'] ?? 0), 'name' => (string) ($t['displayName'] ?? ''), 'short' => (string) ($t['shortDisplayName'] ?? ($t['displayName'] ?? '')),
                'logo' => (string) ($t['logos'][0]['href'] ?? ''),
                'p' => (int) ($s['gamesPlayed'] ?? 0), 'w' => (int) ($s['wins'] ?? 0), 'd' => (int) ($s['ties'] ?? 0), 'l' => (int) ($s['losses'] ?? 0),
                'gf' => (int) ($s['pointsFor'] ?? 0), 'ga' => (int) ($s['pointsAgainst'] ?? 0), 'pts' => (int) ($s['points'] ?? 0),
            ];
        }
        if (!$rows) return null;
        usort($rows, function ($a, $b) { return ($a['pos'] ?: 99) <=> ($b['pos'] ?: 99); });
        foreach ($rows as $i => &$r) { if (!$r['pos']) $r['pos'] = $i + 1; } unset($r);
        return ['season' => (int) $season, 'rows' => $rows, 'src' => 'espn'];
    }
    // Sudah ada laga dimainkan?
    function kl_started($d) { if (!$d) return false; foreach ($d['rows'] as $r) { if ($r['p'] > 0) return true; } return false; }
    // Musim selesai? (semua tim sudah main kandang-tandang lawan semua tim)
    function kl_finished($d) {
        if (!$d || !$d['rows']) return false;
        $need = 2 * (count($d['rows']) - 1);
        foreach ($d['rows'] as $r) { if ($r['p'] < $need) return false; }
        return true;
    }

    // Siapkan cache satu liga. Return true kalau perlu diperbarui di belakang layar.
    function kl_prepare(array &$cache, $league, $season, $now, &$dirty) {
        $c = $cache[$league] ?? [];
        // Musim baru mulai: musim yang tersimpan turun jadi "musim lalu", yang lebih lama dibuang (tidak membengkak)
        if (!empty($c['cur']) && (int) $c['cur']['season'] < $season) {
            $c = ['prev' => ((int) $c['cur']['season'] === $season - 1) ? $c['cur'] : null, 'cur' => null, 'checked_at' => 0];
            $dirty = true;
        }
        if (!empty($c['prev']) && (int) $c['prev']['season'] < $season - 1) { $c['prev'] = null; $dirty = true; }
        $cache[$league] = $c;
        if (empty($c['cur'])) {
            // API sempat gagal: jangan coba tiap kunjungan, tunggu 30 menit (halaman tidak jadi lambat)
            if ($now - (int) ($c['checked_at'] ?? 0) < 1800) return false;
            // Belum pernah ada data musim ini: ambil langsung (sekali)
            $f = kl_fetch($league, $season);
            $cache[$league]['cur'] = $f; $cache[$league]['checked_at'] = $now; $dirty = true;
            if (!kl_started($f) && empty($cache[$league]['prev'])) $cache[$league]['prev'] = kl_fetch($league, $season - 1);
            return false;
        }
        if (kl_finished($c['cur'])) return false;                 // musim sudah final: diam sampai musim baru
        return ($now - (int) ($c['checked_at'] ?? 0)) >= KL_REFRESH;
    }
    function kl_refresh(array &$cache, $league, $season, $now) {
        $f = kl_fetch($league, $season);
        if ($f !== null && (kl_started($f) || empty($cache[$league]['cur']))) $cache[$league]['cur'] = $f;
        if (!kl_started($cache[$league]['cur'] ?? null) && empty($cache[$league]['prev'])) $cache[$league]['prev'] = kl_fetch($league, $season - 1);
        $cache[$league]['checked_at'] = $now;
    }

    $kl_now = time(); $kl_season = kl_season_now($kl_now);
    $kl_cache = []; $kl_jobs = []; $kl_dirty = false; $kl_show = [];
    try {
        $kl_cache = kl_cache_load();
        foreach (array_keys($kl_cache) as $lk) { if (!isset($KL_LEAGUES[$lk])) { unset($kl_cache[$lk]); $kl_dirty = true; } } // liga yang tidak dipakai lagi
        foreach ($KL_LEAGUES as $lk => $lname) {
            if (kl_prepare($kl_cache, $lk, $kl_season, $kl_now, $kl_dirty)) $kl_jobs[] = $lk;
            $cur = $kl_cache[$lk]['cur'] ?? null; $prev = $kl_cache[$lk]['prev'] ?? null;
            if (kl_started($cur)) {
                // Musim berjalan -> tabel. Musim selesai -> kartu juara.
                $kl_show[] = ['lk' => $lk, 'league' => $lname, 'd' => $cur, 'champ' => kl_finished($cur), 'next' => $kl_season + 1];
            } elseif ($prev && kl_started($prev)) {
                // Musim baru belum ada di ESPN. Kalau klub favorit di liga ini punya posisi manual (admin) -> kartu posisi.
                // Kalau tidak ada -> tampilkan juara musim lalu.
                $man = null;
                foreach ($teams as $t) {
                    if (!isset($t['stand_pts']) || $t['stand_pts'] === null || $t['stand_pts'] === '') continue;
                    if (empty($t['stand_updated']) || strtotime($t['stand_updated']) < $kl_now - 60 * 86400) continue; // data lama (>60 hari) diabaikan
                    $tn = mb_strtolower(trim((string) $t['name'])); if ($tn === '') continue;
                    foreach ($prev['rows'] as $r) {
                        $rn = mb_strtolower($r['name']);
                        if (mb_strpos($rn, $tn) !== false || mb_strpos($tn, $rn) !== false) { $man = ['t' => $t, 'logo' => $r['logo']]; break 2; }
                    }
                }
                if ($man) $kl_show[] = ['league' => $lname, 'manual' => $man, 'season' => $kl_season];
                else $kl_show[] = ['lk' => $lk, 'league' => $lname, 'd' => $prev, 'champ' => true, 'next' => $kl_season];
            }
        }
    } catch (Throwable $e) { $kl_show = []; }

    // Klub favorit (tabel football_teams) disorot dengan warnanya
    function kl_fav($name, array $teams) {
        $n = mb_strtolower(trim((string) $name));
        foreach ($teams as $t) {
            $f = mb_strtolower(trim((string) $t['name']));
            if ($f !== '' && $n !== '' && (mb_strpos($n, $f) !== false || mb_strpos($f, $n) !== false)) return pg_safe_color($t['color'] ?? '');
        }
        return null;
    }
    ?>

    <?php if ($kl_show): ?>
    <!-- KLASEMEN -->
    <section class="kl-section">
        <h2 class="schedule-header">Klasemen</h2>
        <?php
            $kl_all_champ = true;
            foreach ($kl_show as $x) {
                if (empty($x['champ'])) { $kl_all_champ = false; continue; }
                echo '<p class="sched-note kl-done">Musim ' . htmlspecialchars($x['league']) . ' ' . kl_season_label($x['d']['season']) . ' selesai &bull; klasemen lengkap kembali setelah laga pertama musim ' . kl_season_label($x['next']) . '</p>';
            }
        ?>
        <div class="<?= $kl_all_champ ? 'stn-champs' : 'kl-grid' ?>">
            <?php foreach ($kl_show as $ki => $kl): $d = $kl['d'] ?? null; ?>
                <?php if (!empty($kl['manual'])):
                    $mt = $kl['manual']['t']; $mfc = pg_safe_color($mt['color'] ?? '');
                    $mlogo = trim((string) ($mt['logo'] ?? '')); $mlogo = $mlogo !== '' ? (filter_var($mlogo, FILTER_VALIDATE_URL) ? $mlogo : '/assets/uploads/' . $mlogo) : $kl['manual']['logo'];
                    $mbl = ['JAN','FEB','MAR','APR','MEI','JUN','JUL','AGU','SEP','OKT','NOV','DES']; $mts = strtotime($mt['stand_updated']); ?>
                    <article class="kl-champ kl-manual reveal" style="--spot: <?= htmlspecialchars($mfc) ?>; --d: <?= $ki * 0.12 ?>s;">
                        <div class="kl-champ-tag"><?= htmlspecialchars($kl['league']) ?> <?= kl_season_label($kl['season']) ?></div>
                        <div class="kl-man-top">
                            <div class="kl-man-pos"><small>Posisi</small><?= $mt['stand_pos'] !== null && $mt['stand_pos'] !== '' ? (int) $mt['stand_pos'] : '–' ?></div>
                            <?php if ($mlogo): ?><img src="<?= htmlspecialchars($mlogo) ?>" alt="<?= htmlspecialchars($mt['name']) ?>" loading="lazy" decoding="async" referrerpolicy="no-referrer" onerror="this.remove()"><?php endif; ?>
                        </div>
                        <h3 class="kl-champ-name"><?= htmlspecialchars($mt['name']) ?> ★</h3>
                        <div class="kl-champ-stats">
                            <div><b><?= $mt['stand_played'] !== null && $mt['stand_played'] !== '' ? (int) $mt['stand_played'] : '–' ?></b><span>Main</span></div>
                            <div><b><?= (int) $mt['stand_pts'] ?></b><span>Poin</span></div>
                            <div><b><?php if ($mt['stand_gd'] !== null && $mt['stand_gd'] !== ''): $g = (int) $mt['stand_gd']; echo ($g > 0 ? '+' : '') . $g; else: echo '–'; endif; ?></b><span>Selisih Gol</span></div>
                        </div>
                        <p class="kl-champ-note">Per <?= date('d', $mts) . ' ' . $mbl[(int) date('n', $mts) - 1] . ' ' . date('Y', $mts) ?> &bull; tabel lengkap muncul otomatis begitu datanya tersedia</p>
                    </article>
                <?php elseif ($kl['champ']):
                    $ch = $d['rows'][0]; $cfc = kl_fav($ch['name'], $teams); $cgd = $ch['gf'] - $ch['ga'];
                    $ctr = $KL_TROPHY[$kl['lk'] ?? ''] ?? ''; ?>
                    <article class="stn-champ reveal" style="--spot: <?= htmlspecialchars($cfc ?: 'var(--accent-color)') ?>; --d: <?= $ki * 0.12 ?>s;">
                        <div class="stn-flag"></div>
                        <div class="stn-in">
                            <div class="stn-tag">Juara <?= htmlspecialchars($kl['league']) ?> <?= kl_season_label($d['season']) ?></div>
                            <div class="stn-stage">
                                <div class="stn-wm" aria-hidden="true"><?= substr((string) $d['season'], -2) ?>/<?= substr((string) ($d['season'] + 1), -2) ?></div>
                                <div class="stn-halo" aria-hidden="true"></div>
                                <?php if ($ctr !== ''): ?><img class="stn-trophy" src="<?= htmlspecialchars($ctr) ?>" alt="Trofi <?= htmlspecialchars($kl['league']) ?>" loading="lazy" decoding="async" onerror="this.style.display='none'"><?php endif; ?>
                            </div>
                            <h3 class="stn-name"><?= htmlspecialchars($ch['name']) ?><?= $cfc ? ' ★' : '' ?></h3>
                            <div class="stn-team">M-S-K <?= $ch['w'] ?>-<?= $ch['d'] ?>-<?= $ch['l'] ?></div>
                        </div>
                        <div class="stn-stats">
                            <div><b><?= $ch['pts'] ?></b><span>Poin</span></div>
                            <div><b><?= ($cgd > 0 ? '+' : '') . $cgd ?></b><span>Selisih Gol</span></div>
                        </div>
                    </article>
                <?php else: ?>
                    <div class="kl-box reveal" style="--d: <?= $ki * 0.12 ?>s;">
                        <div class="kl-label"><span><?= htmlspecialchars($kl['league']) ?></span><span><?= kl_season_label($d['season']) ?></span></div>
                        <div class="kl-scroll"><table class="kl-table">
                            <thead><tr><th>#</th><th>Klub</th><th class="num">Main</th><th class="num kl-wide">M-S-K</th><th class="num">SG</th><th class="num">Poin</th></tr></thead>
                            <tbody>
                            <?php foreach ($d['rows'] as $r): $fc = kl_fav($r['name'], $teams); $gd = $r['gf'] - $r['ga']; ?>
                                <tr<?= $fc ? ' class="fav" style="--spot: ' . htmlspecialchars($fc) . ';"' : '' ?>>
                                    <td class="pos"><?= $r['pos'] ?></td>
                                    <td><span class="kl-team">
                                        <span class="kl-logo"><?php if ($r['logo']): ?><img src="<?= htmlspecialchars($r['logo']) ?>" alt="" loading="lazy" decoding="async" referrerpolicy="no-referrer" onerror="this.remove()"><?php endif; ?></span>
                                        <span class="nm"><?= htmlspecialchars($r['short'] !== '' ? $r['short'] : $r['name']) ?><?= $fc ? ' ★' : '' ?></span>
                                    </span></td>
                                    <td class="num"><?= $r['p'] ?></td>
                                    <td class="num kl-wide"><?= $r['w'] ?>-<?= $r['d'] ?>-<?= $r['l'] ?></td>
                                    <td class="num"><?= ($gd > 0 ? '+' : '') . $gd ?></td>
                                    <td class="num pts"><?= $r['pts'] ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table></div>
                    </div>
                <?php endif; ?>
            <?php endforeach; ?>
        </div>
    </section>
    <?php endif; ?>

    <section class="schedule-section">
        <h2 class="schedule-header">Match Fixtures</h2>
        <p class="sched-note">Semua waktu dalam WIB</p>

        <?php if ($next !== null): ?>
            <?php
                $m = $next['m']; $st = $next['st']; $ts = $next['ts'];
                $live = ($st['class'] === 'status-live');
                $d = pg_date($ts);
                $fc = pg_fav_color($m['home_team'], $teams) ?: pg_fav_color($m['away_team'], $teams);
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

        <?php if (count($rest) > 0): ?>
            <div class="sched-grid">
                <?php foreach ($rest as $i => $it): ?>
                    <?php
                        $m = $it['m']; $st = $it['st']; $ts = $it['ts'];
                        $d = pg_date($ts);
                        $fc = pg_fav_color($m['home_team'], $teams) ?: pg_fav_color($m['away_team'], $teams);
                    ?>
                    <article class="fx-card reveal <?= $st['class'] === 'status-finished' ? 'is-done' : '' ?>" style="--d: <?= $i * 0.08 ?>s;<?= $fc ? ' --spot: ' . htmlspecialchars($fc) . ';' : '' ?>">
                        <div class="fx-idx"><?= str_pad($i + 1, 2, '0', STR_PAD_LEFT) ?></div>
                        <div class="fx-top">
                            <span class="fx-league"><?= htmlspecialchars($m['competition']) ?></span>
                            <span class="fx-badge <?= $st['class'] ?>"><?= pg_badge($st['class'], $ts) ?></span>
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

        <?php if ($next === null && count($rest) === 0): ?>
            <p class="sched-empty">Musim telah berakhir. Belum ada jadwal pertandingan baru yang diumumkan.</p>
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
// ---------- Update klasemen liga di belakang layar (setelah halaman sampai ke pengunjung) ----------
if (!empty($kl_jobs)) {
    ignore_user_abort(true);
    @set_time_limit(60);
    // Tandai dulu supaya pengunjung lain tidak ikut memanggil API bersamaan
    foreach ($kl_jobs as $lk) $kl_cache[$lk]['checked_at'] = $kl_now;
    kl_cache_save($kl_cache);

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

    foreach ($kl_jobs as $lk) kl_refresh($kl_cache, $lk, $kl_season, $kl_now);
    kl_cache_save($kl_cache);
} elseif (!empty($kl_dirty)) {
    kl_cache_save($kl_cache);
}
