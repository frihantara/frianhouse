<?php
// frihantara/sholat/index.php
// Jadwal sholat — API: Aladhan (metode 20 = Kemenag RI), di-cache ke file JSON per kota per bulan.

// ---------- Daftar kota (key => nama untuk API + zona waktu) ----------
$cities = [
    'kuningan'   => ['name' => 'Kuningan',   'tz' => 'Asia/Jakarta'],
    'cirebon'    => ['name' => 'Cirebon',    'tz' => 'Asia/Jakarta'],
    'jakarta'    => ['name' => 'Jakarta',    'tz' => 'Asia/Jakarta'],
    'bandung'    => ['name' => 'Bandung',    'tz' => 'Asia/Jakarta'],
    'yogyakarta' => ['name' => 'Yogyakarta', 'tz' => 'Asia/Jakarta'],
    'surabaya'   => ['name' => 'Surabaya',   'tz' => 'Asia/Jakarta'],
    'makassar'   => ['name' => 'Makassar',   'tz' => 'Asia/Makassar'],
    'jayapura'   => ['name' => 'Jayapura',   'tz' => 'Asia/Jayapura'],
];
$city_key = strtolower(trim((string)($_GET['kota'] ?? 'kuningan')));
if (!isset($cities[$city_key])) $city_key = 'kuningan';
$city = $cities[$city_key];
date_default_timezone_set($city['tz']);
$tz_label = date('T'); // WIB / WITA / WIT

// ---------- Ambil jadwal sebulan (cache 7 hari, fallback ke cache lama kalau API down) ----------
function sholat_month($key, $city_name, $y, $m) {
    $dir = __DIR__ . '/cache';
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
    $file = sprintf('%s/%s_%04d-%02d.json', $dir, $key, $y, $m);

    if (is_file($file) && filemtime($file) > time() - 7 * 86400) {
        $cached = json_decode((string)file_get_contents($file), true);
        if (is_array($cached) && $cached) return $cached;
    }

    $url = 'https://api.aladhan.com/v1/calendarByCity/' . (int)$y . '/' . (int)$m
         . '?city=' . urlencode($city_name) . '&country=Indonesia&method=20';
    $raw = false;
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8, CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_FOLLOWLOCATION => true]);
        $raw = curl_exec($ch);
        curl_close($ch);
    } else {
        $raw = @file_get_contents($url, false, stream_context_create(['http' => ['timeout' => 8]]));
    }

    $res = $raw ? json_decode($raw, true) : null;
    if (is_array($res) && ($res['code'] ?? 0) == 200 && !empty($res['data'])) {
        $days = [];
        foreach ($res['data'] as $row) {
            $t = $row['timings'];
            $h = $row['date']['hijri'];
            $clean = function ($k) use ($t) { return substr(trim($t[$k]), 0, 5); };
            $days[(int)$row['date']['gregorian']['day']] = [
                'Imsak' => $clean('Imsak'), 'Fajr' => $clean('Fajr'), 'Sunrise' => $clean('Sunrise'),
                'Dhuhr' => $clean('Dhuhr'), 'Asr' => $clean('Asr'), 'Maghrib' => $clean('Maghrib'), 'Isha' => $clean('Isha'),
                'hijri' => $h['day'] . ' ' . $h['month']['en'] . ' ' . $h['year'] . ' H',
            ];
        }
        @file_put_contents($file, json_encode($days), LOCK_EX);
        return $days;
    }

    // Fallback: cache lama (walau sudah kadaluarsa) lebih baik daripada halaman kosong
    if (is_file($file)) {
        $old = json_decode((string)file_get_contents($file), true);
        if (is_array($old) && $old) return $old;
    }
    return null;
}

// ---------- Bersihkan cache bulan-bulan lalu (otomatis tiap ganti bulan) ----------
// File cache berformat {kota}_{YYYY-MM}.json. Yang bulannya < bulan berjalan dihapus.
function sholat_cleanup_cache($y, $m) {
    $dir = __DIR__ . '/cache';
    if (!is_dir($dir)) return;
    $current = sprintf('%04d-%02d', $y, $m);
    foreach (glob($dir . '/*_????-??.json') ?: [] as $f) {
        if (preg_match('/_(\d{4}-\d{2})\.json$/', $f, $mm) && $mm[1] < $current) {
            @unlink($f);
        }
    }
}

$now   = time();
$Y     = (int)date('Y', $now);
$M     = (int)date('n', $now);
$D     = (int)date('j', $now);
sholat_cleanup_cache($Y, $M);
$month = sholat_month($city_key, $city['name'], $Y, $M);
$today = $month[$D] ?? null;

$prayers = [
    'Fajr'    => ['Subuh',   'الفجر'],
    'Dhuhr'   => ['Dzuhur',  'الظهر'],
    'Asr'     => ['Ashar',   'العصر'],
    'Maghrib' => ['Maghrib', 'المغرب'],
    'Isha'    => ['Isya',    'العشاء'],
];
$is_friday = (date('w', $now) == 5);

$items = [];
$next  = null;
if ($today) {
    foreach ($prayers as $k => $p) {
        $ts = strtotime(date('Y-m-d', $now) . ' ' . $today[$k]);
        $items[$k] = ['ts' => $ts, 'time' => $today[$k], 'name' => $p[0], 'ar' => $p[1]];
    }
    foreach ($items as $k => $it) {
        if ($it['ts'] > $now) { $next = ['key' => $k, 'tomorrow' => false] + $it; break; }
    }
    // Semua sholat hari ini sudah lewat -> Subuh besok
    if ($next === null) {
        $tm = strtotime('+1 day', $now);
        $tmonth = ((int)date('n', $tm) === $M) ? $month : sholat_month($city_key, $city['name'], (int)date('Y', $tm), (int)date('n', $tm));
        $tday = $tmonth[(int)date('j', $tm)] ?? null;
        if ($tday) {
            $next = ['key' => 'Fajr', 'tomorrow' => true, 'name' => 'Subuh', 'ar' => 'الفجر', 'time' => $tday['Fajr'],
                     'ts' => strtotime(date('Y-m-d', $tm) . ' ' . $tday['Fajr'])];
        }
    }
}

// ---------- Helper tampilan ----------
$hari  = ['Minggu','Senin','Selasa','Rabu','Kamis','Jumat','Sabtu'];
$bulan = ['Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
$tgl_lengkap = $hari[(int)date('w', $now)] . ', ' . $D . ' ' . $bulan[$M - 1] . ' ' . $Y;

include '../includes/header.php';
?>

<style>
    /* ==========================================================================
       SHOLAT PAGE — EDITORIAL BRUTALIST PRO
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

    @keyframes slideUp { to { transform: translateY(0); } }
    @keyframes fadeUp { from { opacity: 0; transform: translateY(20px); } to { opacity: 1; transform: translateY(0); } }
    @keyframes pgDot { 0% { transform: scale(1); opacity: 1; } 100% { transform: scale(2.6); opacity: 0; } }
    @keyframes marquee { 0% { transform: translateX(0); } 100% { transform: translateX(-50%); } }

    /* MARQUEE SEPARATOR (RUNNING TEXT) */
    .marquee-container { width: 100%; overflow: hidden; background: var(--text-main); color: var(--surface-color); padding: 20px 0; border-bottom: 2px solid var(--border-dark); }
    .marquee-content { display: flex; width: max-content; white-space: nowrap; animation: marquee 20s linear infinite; font-family: var(--font-body); font-weight: 700; text-transform: uppercase; font-size: 16px; letter-spacing: 2px; }
    .marquee-content span { margin: 0 40px; display: flex; align-items: center; }
    .marquee-content span.dot { font-size: 10px; color: var(--accent-color); }

    /* HERO */
    .sholat-hero { position: relative; padding: 120px 5% 80px; border-bottom: 2px solid var(--border-dark); background: var(--surface-color); overflow: hidden; }
    .hero-bg-pattern { position: absolute; inset: 0; background-image: radial-gradient(var(--border-color) 1.5px, transparent 1.5px); background-size: 30px 30px; opacity: 0.6; z-index: 0; pointer-events: none; }
    .sholat-hero-content { position: relative; z-index: 2; }
    .sholat-label {
        display: inline-block; margin-bottom: 30px; padding: 8px 16px; border: 2px solid var(--border-dark); background: var(--surface-color); box-shadow: 4px 4px 0 var(--border-dark);
        font-family: var(--font-body); font-size: 13px; font-weight: 700; text-transform: uppercase; letter-spacing: 2px; color: var(--text-main);
        opacity: 0; animation: fadeUp 1s forwards; animation-delay: 0.1s;
    }
    .sholat-title-wrapper { overflow: hidden; margin-bottom: 20px; }
    .sholat-title {
        margin: 0; font-family: var(--font-heading); font-size: clamp(60px, 12vw, 150px); font-weight: 900; line-height: 0.85; letter-spacing: -0.04em; text-transform: uppercase; color: var(--text-main);
        cursor: crosshair; transform: translateY(100%); animation: slideUp 1s cubic-bezier(0.16, 1, 0.3, 1) forwards; animation-delay: 0.2s; transition: 0.5s cubic-bezier(0.25, 1, 0.5, 1);
    }
    .sholat-title:hover { color: transparent; -webkit-text-stroke: 2px var(--border-dark); text-shadow: 10px 10px 0 rgba(0,0,0,0.05); }
    .sholat-subtitle { max-width: 600px; margin: 30px 0 0; font-family: var(--font-body); font-size: clamp(16px, 2vw, 22px); line-height: 1.6; color: var(--text-muted); opacity: 0; animation: fadeUp 1s forwards; animation-delay: 0.4s; }

    /* Animasi saat scroll dimatikan: elemen langsung tampil. Animasi hero di awal halaman tetap jalan. */
    .reveal, .reveal.in { opacity: 1; translate: none; }

    /* PILIH KOTA */
    .city-section { padding: 60px 5% 0; background: var(--surface-color); }
    .sec-kicker { display: flex; align-items: center; gap: 14px; margin-bottom: 30px; font-family: var(--font-body); font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 2px; }
    .sec-kicker b { background: var(--border-dark); color: var(--surface-color); padding: 8px 16px; font-weight: 700; }
    .sec-kicker::after { content: ''; flex: 1; height: 2px; background: var(--border-dark); }
    /* Filter kota — gaya sama seperti filter di halaman Journal: satu baris, geser kanan-kiri */
    .chip-row { display: flex; flex-wrap: nowrap; gap: 16px; overflow-x: auto; padding: 4px 8px 14px 4px; margin: 0 -4px; scroll-snap-type: x proximity; -webkit-overflow-scrolling: touch; scrollbar-width: none; }
    .chip-row::-webkit-scrollbar { display: none; }
    .chip {
        flex: 0 0 auto; display: flex; align-items: center; justify-content: center; box-sizing: border-box; min-height: 52px; padding: 0 24px; scroll-snap-align: start; white-space: nowrap;
        background: var(--surface-color); border: 2px solid var(--border-dark); box-shadow: 4px 4px 0 var(--border-dark); color: var(--text-main); text-decoration: none;
        font-family: var(--font-body); font-size: 13px; font-weight: 700; text-transform: uppercase; letter-spacing: 2px; transition: 0.25s ease;
    }
    .chip:hover { transform: translate(-2px, -2px); box-shadow: 6px 6px 0 var(--border-dark); }
    .chip.active, .chip.active:hover { background: var(--text-main); color: var(--surface-color); box-shadow: 4px 4px 0 var(--accent-color); transform: none; }

    /* JADWAL */
    .schedule-section { padding: 60px 5% 100px; background: var(--surface-color); }
    .schedule-header { margin: 0 0 20px; padding-bottom: 20px; border-bottom: 2px solid var(--border-dark); font-family: var(--font-heading); font-size: clamp(40px, 6vw, 70px); font-weight: 900; text-transform: uppercase; letter-spacing: -2px; }
    .sched-note { margin: 0 0 40px; font-family: var(--font-body); font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 2px; color: var(--text-muted); }

    /* Kartu utama: sholat berikutnya */
    .next-card { --spot: var(--accent-color); position: relative; overflow: hidden; isolation: isolate; margin-bottom: 50px; padding: 34px 24px; background: var(--text-main); color: #fff; border: 2px solid var(--border-dark); box-shadow: 10px 10px 0 var(--spot); transition: opacity 0.7s ease, translate 0.7s ease, box-shadow 0.35s ease; }
    @media (min-width: 768px) { .next-card { padding: 56px; } }
    .next-card::before { content: ''; position: absolute; inset: 0; z-index: -1; pointer-events: none; background-image: radial-gradient(rgba(255,255,255,0.08) 1.5px, transparent 1.5px); background-size: 26px 26px; }
    .next-card:hover { box-shadow: 16px 16px 0 var(--spot); }
    .next-tag { display: inline-flex; align-items: center; gap: 10px; margin-bottom: 30px; padding: 8px 16px; background: var(--spot); color: #fff; font-family: var(--font-body); font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 2px; }
    .next-tag .dot { position: relative; width: 8px; height: 8px; border-radius: 50%; background: #fff; }
    .next-tag .dot::after { content: ''; position: absolute; inset: -4px; border-radius: 50%; border: 1px solid #fff; animation: pgDot 1.8s linear infinite; }
    .next-grid { display: grid; grid-template-columns: 1fr; gap: 36px; }
    @media (min-width: 992px) { .next-grid { grid-template-columns: 1.3fr 1fr; align-items: end; gap: 60px; } }
    .next-title { margin: 0; font-family: var(--font-heading); font-size: clamp(44px, 9vw, 110px); font-weight: 900; line-height: 0.95; text-transform: uppercase; letter-spacing: -2px; }
    .next-title .ar { display: block; margin-top: 14px; font-family: var(--font-body); font-size: 28px; font-weight: 400; letter-spacing: 0; color: var(--spot); }
    .next-time { display: inline-block; margin-top: 22px; font-family: var(--font-heading); font-size: clamp(30px, 5vw, 54px); font-weight: 900; letter-spacing: -1px; font-variant-numeric: tabular-nums; }
    .next-time small { font-family: var(--font-body); font-size: 13px; font-weight: 700; letter-spacing: 2px; color: #aaa; }
    .next-sub { margin-top: 22px; font-family: var(--font-body); font-size: 13px; line-height: 1.7; text-transform: uppercase; letter-spacing: 1px; color: #aaa; }
    .next-sub strong { display: block; margin-bottom: 4px; font-size: 15px; letter-spacing: 2px; color: #fff; }
    .fav-tag { display: inline-block; margin-top: 16px; padding: 5px 10px; border: 2px solid var(--spot); color: var(--spot); font-family: var(--font-body); font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 2px; }

    .cd-label { margin-bottom: 14px; font-family: var(--font-body); font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 2px; color: #aaa; }
    .cd { display: grid; grid-template-columns: repeat(3, 1fr); gap: 10px; }
    .cd-box { padding: 16px 4px 12px; text-align: center; border: 2px solid rgba(255,255,255,0.28); transition: 0.3s; }
    .next-card:hover .cd-box { border-color: var(--spot); }
    .cd-num { font-family: var(--font-heading); font-size: clamp(28px, 6vw, 54px); font-weight: 900; line-height: 1; font-variant-numeric: tabular-nums; }
    .cd-lbl { margin-top: 8px; font-family: var(--font-body); font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: 2px; color: #aaa; }

    /* Kartu 5 waktu sholat */
    .sched-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 270px), 1fr)); gap: 28px; align-items: start; }
    .fx-card { --spot: var(--border-dark); position: relative; overflow: hidden; display: flex; flex-direction: column; gap: 18px; padding: 22px; border: 2px solid var(--border-dark); background: var(--surface-color); transition: transform 0.3s ease, box-shadow 0.3s ease, opacity 0.7s ease var(--d, 0s), translate 0.7s ease var(--d, 0s); }
    .fx-card:hover { transform: translate(-4px, -4px); box-shadow: 8px 8px 0 var(--spot); }
    .fx-card.is-done { background: #fafafa; }
    .fx-card.is-done .fx-title, .fx-card.is-done .fx-day { color: var(--text-muted); }
    .fx-card.is-next { --spot: var(--accent-color); border-color: var(--accent-color); box-shadow: 8px 8px 0 var(--accent-color); }
    .fx-card > *:not(.fx-idx) { position: relative; z-index: 1; }
    .fx-idx { position: absolute; right: 12px; bottom: -16px; z-index: 0; pointer-events: none; font-family: var(--font-heading); font-size: 96px; font-weight: 900; line-height: 1; color: transparent; -webkit-text-stroke: 1px rgba(0,0,0,0.08); transition: 0.4s ease; }
    .fx-card:hover .fx-idx { -webkit-text-stroke-color: var(--accent-color); transform: translateY(-6px); }
    .fx-top { display: flex; justify-content: space-between; align-items: center; gap: 10px; }
    .fx-league { font-family: var(--font-body); font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 1px; color: var(--text-muted); }
    .fx-badge { flex: 0 0 auto; padding: 4px 10px; background: var(--border-dark); color: var(--surface-color); font-family: var(--font-body); font-size: 11px; font-weight: 700; letter-spacing: 1px; text-transform: uppercase; }
    .fx-badge.status-today { background: var(--accent-color); }
    .fx-badge.status-finished { background: transparent; color: var(--text-muted); border: 1px solid var(--border-color); text-decoration: line-through; }
    .fx-date { display: flex; align-items: baseline; flex-wrap: wrap; gap: 4px 12px; }
    .fx-day { font-family: var(--font-heading); font-size: 56px; font-weight: 900; line-height: 0.9; letter-spacing: -2px; font-variant-numeric: tabular-nums; }
    .fx-month { font-family: var(--font-body); font-size: 13px; font-weight: 700; text-transform: uppercase; color: var(--accent-color); }
    .fx-title { font-family: var(--font-heading); font-size: 22px; font-weight: 800; line-height: 1.12; text-transform: uppercase; letter-spacing: -0.5px; }
    .fx-meta { padding-top: 14px; border-top: 1px dashed var(--border-color); font-family: var(--font-body); font-size: 12px; line-height: 1.6; text-transform: uppercase; color: var(--text-muted); }

    /* Tabel sebulan */
    .month-wrap { margin-top: 80px; }
    .month-scroll { overflow-x: auto; border: 2px solid var(--border-dark); box-shadow: 8px 8px 0 var(--border-dark); }
    .month-table { width: 100%; min-width: 620px; border-collapse: collapse; font-family: var(--font-body); font-size: 13px; text-align: center; font-variant-numeric: tabular-nums; }
    .month-table th { padding: 12px 8px; background: var(--text-main); color: #fff; font-size: 11px; letter-spacing: 2px; text-transform: uppercase; }
    .month-table td { padding: 11px 8px; border-bottom: 1px dashed var(--border-color); }
    .month-table td:first-child, .month-table th:first-child { text-align: left; padding-left: 16px; font-weight: 700; }
    .month-table tr:hover td { background: #f6f6f6; }
    .month-table tr.is-today td { background: var(--accent-color); color: #fff; font-weight: 700; border-bottom-color: var(--accent-color); }
    .month-table tr.is-past td { color: var(--text-muted); }

    .src-note { margin-top: 40px; font-family: var(--font-body); font-size: 12px; line-height: 1.7; color: var(--text-muted); }
    .sched-empty { padding: 40px 0; border-top: 2px solid var(--border-dark); font-family: var(--font-body); font-style: italic; color: var(--text-muted); }

    @media (prefers-reduced-motion: reduce) {
        .reveal { opacity: 1; translate: 0 0; transition: none; }
        .fx-card, .next-card, .next-tag .dot::after { transition: none; animation: none; }
    }
</style>

<main>
    <!-- HERO -->
    <section class="sholat-hero">
        <div class="hero-bg-pattern"></div>
        <div class="sholat-hero-content">
            <div class="sholat-label">Waktu Ibadah</div>
            <div class="sholat-title-wrapper">
                <h1 class="sholat-title">Jadwal<br>Sholat<span style="color: var(--accent-color); -webkit-text-stroke: 0;">.</span></h1>
            </div>
            <p class="sholat-subtitle">Lima waktu, satu kebiasaan. Jadwal harian untuk <?= htmlspecialchars($city['name']) ?>, mengikuti perhitungan Kemenag RI.</p>
        </div>
    </section>

    <!-- RUNNING TEXT -->
    <div class="marquee-container">
        <div class="marquee-content">
            <span>Subuh</span> <span class="dot">✦</span>
            <span>Dzuhur</span> <span class="dot">✦</span>
            <span>Ashar</span> <span class="dot">✦</span>
            <span>Maghrib</span> <span class="dot">✦</span>
            <span>Isya</span> <span class="dot">✦</span>
            <span>Subuh</span> <span class="dot">✦</span>
            <span>Dzuhur</span> <span class="dot">✦</span>
            <span>Ashar</span> <span class="dot">✦</span>
            <span>Maghrib</span> <span class="dot">✦</span>
            <span>Isya</span> <span class="dot">✦</span>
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

    <!-- PILIH KOTA -->
    <section class="city-section">
        <div class="sec-kicker"><b>Pilih Kota</b></div>
        <div class="chip-row">
            <?php foreach ($cities as $k => $c): ?>
                <a class="chip <?= $k === $city_key ? 'active' : '' ?>" href="?kota=<?= htmlspecialchars($k) ?>"><?= htmlspecialchars($c['name']) ?></a>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="schedule-section">
        <h2 class="schedule-header"><?= htmlspecialchars($city['name']) ?></h2>
        <p class="sched-note"><?= $tgl_lengkap ?><?= $today ? ' &bull; ' . htmlspecialchars($today['hijri']) : '' ?> &bull; Waktu <?= $tz_label ?></p>

        <?php if (!$today): ?>
            <p class="sched-empty">Jadwal belum bisa dimuat. Layanan sumber data sedang tidak merespons, coba muat ulang beberapa saat lagi.</p>
        <?php else: ?>

            <?php if ($next): ?>
                <article class="next-card reveal">
                    <div class="next-tag"><span class="dot"></span>Sholat Berikutnya</div>
                    <div class="next-grid">
                        <div>
                            <h3 class="next-title">
                                <?= htmlspecialchars($next['name']) ?>
                                <span class="ar"><?= $next['ar'] ?></span>
                            </h3>
                            <div class="next-time"><?= $next['time'] ?> <small><?= $tz_label ?></small></div>
                            <div class="next-sub">
                                <strong><?= $next['tomorrow'] ? 'Besok pagi' : 'Hari ini' ?></strong>
                                <?= htmlspecialchars($city['name']) ?>, Indonesia
                            </div>
                            <?php if ($is_friday && $next['key'] === 'Dhuhr' && !$next['tomorrow']): ?>
                                <span class="fav-tag">&#9733; Sholat Jumat</span>
                            <?php endif; ?>
                        </div>
                        <div>
                            <div class="cd-label">Masuk waktu dalam</div>
                            <div class="cd" data-ts="<?= (int)$next['ts'] ?>">
                                <div class="cd-box"><div class="cd-num" data-u="h">--</div><div class="cd-lbl">Jam</div></div>
                                <div class="cd-box"><div class="cd-num" data-u="m">--</div><div class="cd-lbl">Menit</div></div>
                                <div class="cd-box"><div class="cd-num" data-u="s">--</div><div class="cd-lbl">Detik</div></div>
                            </div>
                        </div>
                    </div>
                </article>
            <?php endif; ?>

            <div class="sched-grid">
                <?php $i = 0; foreach ($items as $k => $it):
                    $is_next = ($next && !$next['tomorrow'] && $next['key'] === $k);
                    $done    = ($it['ts'] <= $now);
                    $badge   = $done ? 'Selesai' : ($is_next ? 'Berikutnya' : 'Nanti');
                    $bclass  = $done ? 'status-finished' : ($is_next ? 'status-today' : '');
                    $label   = ($k === 'Dhuhr' && $is_friday) ? 'Sholat Jumat' : 'Sholat Wajib';
                ?>
                    <article class="fx-card pt-card reveal <?= $done ? 'is-done' : '' ?> <?= $is_next ? 'is-next' : '' ?>" style="--d: <?= $i * 0.08 ?>s;">
                        <div class="fx-idx"><?= str_pad($i + 1, 2, '0', STR_PAD_LEFT) ?></div>
                        <div class="fx-top">
                            <span class="fx-league"><?= $label ?></span>
                            <span class="fx-badge <?= $bclass ?>"><?= $badge ?></span>
                        </div>
                        <div class="fx-date">
                            <span class="fx-day"><?= $it['time'] ?></span>
                            <span class="fx-month"><?= $tz_label ?></span>
                        </div>
                        <div class="fx-title"><?= htmlspecialchars($it['name']) ?></div>
                        <div class="fx-meta">
                            <?= $it['ar'] ?>
                            <?php if ($k === 'Fajr'): ?><br>Imsak <?= $today['Imsak'] ?> &bull; Terbit <?= $today['Sunrise'] ?><?php endif; ?>
                        </div>
                    </article>
                <?php $i++; endforeach; ?>
            </div>

            <!-- JADWAL SEBULAN -->
            <div class="month-wrap reveal">
                <div class="sec-kicker"><b>Bulan <?= $bulan[$M - 1] ?> <?= $Y ?></b></div>
                <div class="month-scroll">
                    <table class="month-table">
                        <thead>
                            <tr><th>Tgl</th><th>Imsak</th><th>Subuh</th><th>Terbit</th><th>Dzuhur</th><th>Ashar</th><th>Maghrib</th><th>Isya</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($month as $d => $row):
                                $cls = ($d == $D) ? 'is-today' : (($d < $D) ? 'is-past' : '');
                            ?>
                                <tr class="<?= $cls ?>">
                                    <td><?= str_pad($d, 2, '0', STR_PAD_LEFT) ?></td>
                                    <td><?= $row['Imsak'] ?></td><td><?= $row['Fajr'] ?></td><td><?= $row['Sunrise'] ?></td>
                                    <td><?= $row['Dhuhr'] ?></td><td><?= $row['Asr'] ?></td><td><?= $row['Maghrib'] ?></td><td><?= $row['Isha'] ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <p class="src-note">Note: Bisa berselisih 1&ndash;2 menit dari adzan setempat, jadi tetap ikuti jadwal masjid terdekat.</p>
            </div>

        <?php endif; ?>
    </section>
</main>

<script>
(function () {
    var reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    /* Pastikan kota yang aktif terlihat di baris filter */
    var row = document.querySelector('.chip-row'), act = row && row.querySelector('.chip.active');
    if (row && act) { row.scrollLeft = act.offsetLeft - (row.clientWidth - act.offsetWidth) / 2; }

    /* Hitung mundur ke sholat berikutnya */
    document.querySelectorAll('.cd[data-ts]').forEach(function (el) {
        var target = parseInt(el.getAttribute('data-ts'), 10) * 1000;
        var h = el.querySelector('[data-u="h"]'), m = el.querySelector('[data-u="m"]'), s = el.querySelector('[data-u="s"]');
        function pad(n) { return (n < 10 ? '0' : '') + n; }
        var timer;
        function tick() {
            var diff = Math.floor((target - Date.now()) / 1000);
            if (diff <= 0) {
                h.textContent = m.textContent = s.textContent = '00';
                clearInterval(timer);
                // Muat ulang sekali supaya "sholat berikutnya" pindah ke waktu selanjutnya
                try {
                    var key = 'sholat_reload_' + target;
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

<?php include '../includes/footer.php'; ?>