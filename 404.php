<?php
// frihantara/404.php
// Kirim status 404 yang benar ke browser & mesin pencari
http_response_code(404);
header('X-Robots-Tag: noindex, nofollow');

require_once __DIR__ . '/config/database.php';

if (date_default_timezone_get() === 'UTC') { date_default_timezone_set('Asia/Jakarta'); }

// Folder dasar situs: dihitung dari lokasi file 404.php ini (bukan SCRIPT_NAME), supaya link tetap benar
// walau halaman ini dipanggil dari file lain, mis. blog/read.php untuk URL /blog/abc
$docRoot = rtrim(str_replace('\\', '/', (string) realpath($_SERVER['DOCUMENT_ROOT'] ?? '')), '/');
$here    = str_replace('\\', '/', __DIR__);
$base    = ($docRoot !== '' && strpos($here, $docRoot) === 0)
    ? rtrim(substr($here, strlen($docRoot)), '/') . '/'
    : '/';

// Alamat yang dicari pengunjung (ditampilkan aman)
$requested = htmlspecialchars(parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '/', ENT_QUOTES, 'UTF-8');

// 3 artikel terbaru sebagai saran (jangan sampai halaman 404 ikut error)
$latest_posts = [];
try {
    $latest_posts = $pdo->query("SELECT title, slug, created_at FROM posts WHERE status = 'published' ORDER BY created_at DESC LIMIT 3")->fetchAll();
} catch (Throwable $e) {
    $latest_posts = [];
}

include __DIR__ . '/includes/header.php';
?>

<style>
    /* ==========================================================================
       404 PAGE (EDITORIAL BRUTALIST PRO) - satu gaya dengan homepage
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

    .nf-hero {
        position: relative; min-height: 85vh; display: flex; flex-direction: column; justify-content: space-between;
        padding: 40px 0 0 0; border-bottom: 2px solid var(--border-dark);
        background-color: var(--surface-color); overflow: hidden;
    }
    .nf-bg-pattern {
        position: absolute; inset: 0; z-index: 0; pointer-events: none; opacity: 0.6;
        background-image: radial-gradient(var(--border-color) 1.5px, transparent 1.5px);
        background-size: 30px 30px;
    }
    .nf-container { position: relative; z-index: 1; flex: 1; display: flex; flex-direction: column; justify-content: center; padding: 0 5%; }

    .nf-top-bar {
        display: flex; justify-content: space-between; align-items: center; gap: 16px;
        padding-bottom: 20px; border-bottom: 2px solid var(--border-dark); margin-bottom: 60px;
        font-family: var(--font-body); text-transform: uppercase; font-size: 13px; letter-spacing: 1px; font-weight: 600;
        animation: nfFadeDown 1s cubic-bezier(0.16, 1, 0.3, 1) forwards; opacity: 0;
    }
    .nf-status { display: flex; align-items: center; gap: 10px; }
    .nf-dot { width: 10px; height: 10px; background-color: var(--accent-color); border-radius: 50%; position: relative; flex: 0 0 auto; }
    .nf-dot::after {
        content: ''; position: absolute; inset: -4px; border-radius: 50%;
        border: 1px solid var(--accent-color); animation: nfPulse 2s linear infinite;
    }

    .nf-title-wrap { overflow: hidden; margin-bottom: 20px; }
    .nf-title {
        position: relative; display: inline-block;
        font-family: var(--font-heading); font-size: clamp(100px, 26vw, 360px); font-weight: 900;
        line-height: 0.8; letter-spacing: -0.04em; color: var(--text-main); margin: 0; text-transform: uppercase;
        transition: 0.5s cubic-bezier(0.25, 1, 0.5, 1); cursor: crosshair;
        transform: translateY(100%); animation: nfSlideUp 1s cubic-bezier(0.16, 1, 0.3, 1) forwards; animation-delay: 0.2s;
    }
    .nf-title:hover { color: transparent; -webkit-text-stroke: 2px var(--border-dark); text-shadow: 10px 10px 0 rgba(0,0,0,0.05); }
    .nf-title .accent { color: var(--accent-color); -webkit-text-stroke: 0; }

    .nf-path {
        display: inline-block; max-width: 100%; margin-top: 10px; padding: 6px 12px;
        border: 2px solid var(--border-dark); background: var(--surface-color);
        font-family: var(--font-body); font-size: 13px; font-weight: 700; letter-spacing: 1px;
        word-break: break-all; transform: rotate(-1deg);
        animation: nfFadeUp 1s cubic-bezier(0.16, 1, 0.3, 1) forwards; animation-delay: 0.5s; opacity: 0;
    }
    .nf-path b { color: var(--accent-color); }

    .nf-bottom {
        display: grid; grid-template-columns: 1fr; gap: 40px; margin-top: auto; padding: 40px 0;
        border-top: 2px solid var(--border-dark);
        animation: nfFadeUp 1s cubic-bezier(0.16, 1, 0.3, 1) forwards; animation-delay: 0.4s; opacity: 0;
    }
    @media (min-width: 768px) { .nf-bottom { grid-template-columns: auto 1fr; align-items: end; } }

    .nf-actions { display: flex; flex-wrap: wrap; gap: 16px; }
    .nf-bio {
        font-size: clamp(16px, 2vw, 20px); max-width: 500px; line-height: 1.6; color: var(--text-muted);
        margin: 0; font-family: var(--font-body); justify-self: end; text-align: left;
    }
    @media (min-width: 768px) { .nf-bio { text-align: right; } }

    /* Tombol (sama dengan .more-btn di homepage) */
    .more-btn {
        display: flex; align-items: center; justify-content: space-between; gap: 20px;
        padding: 18px 24px; border: 2px solid var(--border-dark); background: var(--surface-color); color: var(--text-main);
        font-family: var(--font-body); font-size: 13px; font-weight: 700; text-transform: uppercase; letter-spacing: 1px;
        text-decoration: none; transition: 0.3s ease;
    }
    @media (min-width: 768px) { .more-btn { display: inline-flex; min-width: 220px; } }
    .more-btn span { display: inline-block; transition: transform 0.3s ease; }
    .more-btn:hover { background: var(--text-main); color: var(--surface-color); box-shadow: 6px 6px 0 var(--accent-color); transform: translate(-3px, -3px); }
    .more-btn:hover span { transform: translateX(8px); }
    .more-btn.solid { background: var(--text-main); color: var(--surface-color); }
    .more-btn.solid:hover { background: var(--accent-color); border-color: var(--accent-color); box-shadow: 6px 6px 0 var(--border-dark); }

    /* Marquee */
    .marquee-container { width: 100%; overflow: hidden; background: var(--text-main); color: var(--surface-color); padding: 20px 0; border-bottom: 2px solid var(--border-dark); }
    .marquee-content { display: flex; white-space: nowrap; animation: nfMarquee 20s linear infinite; font-family: var(--font-body); font-weight: 700; text-transform: uppercase; font-size: 16px; letter-spacing: 2px; }
    .marquee-content span { margin: 0 40px; display: flex; align-items: center; }
    .marquee-content span.dot { font-size: 10px; color: var(--accent-color); }

    /* Saran artikel */
    .nf-section-header { display: flex; justify-content: space-between; align-items: flex-end; border-bottom: 2px solid var(--border-dark); padding-bottom: 20px; margin-bottom: 0; }
    .nf-section-title { font-family: var(--font-heading); font-size: clamp(32px, 5vw, 48px); font-weight: 900; line-height: 1; margin: 0; text-transform: uppercase; letter-spacing: -1px; }

    .blog-item {
        display: grid; grid-template-columns: 1fr; gap: 12px; padding: 30px 0;
        border-bottom: 1px solid var(--border-color); transition: 0.4s ease; text-decoration: none; color: inherit;
    }
    @media (min-width: 768px) { .blog-item { grid-template-columns: 150px 1fr auto; gap: 40px; align-items: center; } }
    .blog-date { color: var(--text-muted); font-size: 14px; font-family: var(--font-body); text-transform: uppercase; }
    .blog-title { font-family: var(--font-heading); font-size: clamp(20px, 3vw, 32px); font-weight: 800; color: var(--text-main); margin: 0; transition: 0.3s; line-height: 1.1; letter-spacing: -0.5px; }
    .blog-arrow { font-size: 30px; color: var(--accent-color); opacity: 0; transform: translateX(-20px); transition: 0.4s ease; font-family: var(--font-body); }
    .blog-item:hover { border-bottom-color: var(--border-dark); background: #fafafa; }
    .blog-item:hover .blog-title { padding-left: 10px; }
    .blog-item:hover .blog-arrow { opacity: 1; transform: translateX(0); }

    @keyframes nfSlideUp { to { transform: translateY(0); } }
    @keyframes nfFadeUp { from { opacity: 0; transform: translateY(20px); } to { opacity: 1; transform: translateY(0); } }
    @keyframes nfFadeDown { from { opacity: 0; transform: translateY(-20px); } to { opacity: 1; transform: translateY(0); } }
    @keyframes nfPulse { 0% { transform: scale(1); opacity: 1; } 100% { transform: scale(2.5); opacity: 0; } }
    @keyframes nfMarquee { 0% { transform: translateX(0); } 100% { transform: translateX(-50%); } }

    @media (prefers-reduced-motion: reduce) {
        .nf-title, .nf-top-bar, .nf-bottom, .nf-path { animation: none; opacity: 1; transform: none; }
        .marquee-content, .nf-dot::after { animation: none; }
    }
</style>

<!-- HERO 404 -->
<section class="nf-hero">
    <div class="nf-bg-pattern"></div>

    <div class="nf-container">

        <div class="nf-top-bar">
            <div>Error / Halaman Tidak Ditemukan</div>
            <div class="nf-status">
                <span class="nf-dot"></span>
                <span>Status 404</span>
            </div>
        </div>

        <div class="nf-title-wrap">
            <h1 class="nf-title">404<span class="accent">.</span></h1>
        </div>

        <div class="nf-path"><b>&gt;</b> <?= $requested ?></div>

        <div class="nf-bottom">
            <div class="nf-actions">
                <a href="<?= $base ?>" class="more-btn solid">Ke Beranda <span>&rarr;</span></a>
                <a href="<?= $base ?>blog/" class="more-btn">Baca Jurnal <span>&rarr;</span></a>
            </div>
            <p class="nf-bio">
                Halaman yang kamu cari tidak ada, sudah dipindah, atau mungkin alamatnya salah ketik.
                Tenang, kamu tidak sendirian &mdash; balik ke beranda atau lihat tulisan terbaru di bawah.
            </p>
        </div>

    </div>
</section>

<!-- MARQUEE -->
<div class="marquee-container">
    <div class="marquee-content">
        <span>Page Not Found</span> <span class="dot">✦</span>
        <span>Lost In Space</span> <span class="dot">✦</span>
        <span>Error 404</span> <span class="dot">✦</span>
        <span>Page Not Found</span> <span class="dot">✦</span>
        <span>Lost In Space</span> <span class="dot">✦</span>
        <span>Error 404</span> <span class="dot">✦</span>
    </div>
</div>

<?php if (count($latest_posts) > 0): ?>
<!-- SARAN ARTIKEL -->
<section class="section" style="padding-top: 100px; padding-bottom: 100px;">
    <div class="container" style="padding: 0 5%;">
        <div class="nf-section-header">
            <h2 class="nf-section-title">Mungkin<br>Kamu Suka.</h2>
        </div>
        <div style="border-top: 2px solid var(--border-dark);">
            <?php foreach ($latest_posts as $post): ?>
                <a href="<?= $base ?>blog/<?= htmlspecialchars($post['slug']) ?>" class="blog-item">
                    <div class="blog-date"><?= date('d M Y', strtotime($post['created_at'])) ?></div>
                    <h3 class="blog-title"><?= htmlspecialchars($post['title']) ?></h3>
                    <div class="blog-arrow">&rarr;</div>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
</section>
<?php endif; ?>

<?php include __DIR__ . '/includes/footer.php'; ?>
