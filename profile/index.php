<?php
// frihantara/profile/
include '../includes/header.php';
?>

<style>
    /* ==========================================================================
       PROFILE PAGE — EDITORIAL BRUTALIST PRO
       ========================================================================== */

    :root {
        /* Memastikan variabel tersedia meskipun tidak dimuat oleh header */
        --font-heading: 'Helvetica Neue', Helvetica, Arial, sans-serif;
        --font-body: monospace;
        --text-main: #111111;
        --text-muted: #666666;
        --accent-color: #ff3300;
        --surface-color: #ffffff;
        --border-color: #e5e5e5;
        --border-dark: #111111;
    }

    /* ANIMATIONS (Adaptasi dari Homepage) */
    @keyframes slideUp { to { transform: translateY(0); } }
    @keyframes fadeUp { from { opacity: 0; transform: translateY(20px); } to { opacity: 1; transform: translateY(0); } }
    @keyframes marquee { 0% { transform: translateX(0); } 100% { transform: translateX(-50%); } }

    /* ==========================================================================
       HERO SECTION
       ========================================================================== */
    .profile-hero {
        position: relative;
        min-height: auto;
        display: grid;
        grid-template-columns: minmax(0, 1fr); /* minmax(0,...) = kolom tidak boleh melebar gara-gara judul panjang */
        gap: 50px;
        padding: 80px 5% 60px;
        border-bottom: 2px solid var(--border-dark);
        background-color: var(--surface-color);
        overflow: hidden;
    }

    @media (min-width: 992px) {
        .profile-hero {
            min-height: 90vh;
            grid-template-columns: minmax(0, 1.4fr) minmax(0, 0.6fr);
            align-items: center;
            gap: 80px;
            padding-top: 100px;
        }
    }

    /* Subtle Dot Background for Depth (Sama dengan Homepage) */
    .hero-bg-pattern {
        position: absolute;
        top: 0; left: 0; width: 100%; height: 100%;
        background-image: radial-gradient(var(--border-color) 1.5px, transparent 1.5px);
        background-size: 30px 30px;
        opacity: 0.6;
        z-index: 0;
        pointer-events: none;
    }

    .profile-intro {
        position: relative;
        z-index: 2;
        min-width: 0;
    }

    /* Label Brutalist */
    .profile-label {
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
        animation-delay: 0.2s;
    }

    /* Massive Interactive Typography */
    .profile-title-wrapper {
        overflow: hidden;
        margin-bottom: 30px;
    }
    
    .profile-title {
        font-family: var(--font-heading);
        /* "FRIHANTARA." lebarnya sekitar 8,6x ukuran huruf, jadi ukuran dibatasi supaya selalu muat di kolomnya */
        font-size: clamp(34px, 9.4vw, 150px);
        font-weight: 900;
        line-height: 0.85;
        letter-spacing: -0.04em;
        color: var(--text-main);
        margin: 0;
        text-transform: uppercase;
        transition: 0.5s cubic-bezier(0.25, 1, 0.5, 1);
        cursor: crosshair;
        transform: translateY(100%);
        animation: slideUp 1s cubic-bezier(0.16, 1, 0.3, 1) forwards;
        animation-delay: 0.3s;
    }

    @media (min-width: 992px) {
        .profile-title { font-size: clamp(56px, 6.4vw, 150px); }
    }

    /* Browser modern: ukuran huruf mengikuti lebar kolom judul secara langsung */
    @supports (font-size: 1cqw) {
        .profile-intro { container-type: inline-size; }
        .profile-title { font-size: min(10.8cqw, 150px); }
    }

    .profile-title:hover {
        color: transparent;
        -webkit-text-stroke: 2px var(--border-dark);
        text-shadow: 10px 10px 0px rgba(0,0,0,0.05);
    }

    .profile-title .accent {
        color: var(--accent-color);
        -webkit-text-stroke: 0;
    }

    .profile-bio {
        font-family: var(--font-body);
        max-width: 500px;
        font-size: clamp(16px, 2vw, 20px);
        color: var(--text-muted);
        line-height: 1.6;
        margin: 0;
        opacity: 0;
        animation: fadeUp 1s forwards;
        animation-delay: 0.5s;
    }

    /* Photo Brutalist Style */
    .profile-img-wrapper {
        position: relative;
        z-index: 2;
        width: 100%;
        max-width: 440px;
        justify-self: center;
        box-sizing: border-box;
        padding-right: 20px;
        padding-bottom: 20px;
        opacity: 0;
        animation: fadeUp 1s forwards;
        animation-delay: 0.6s;
    }

    .profile-img-box {
        width: 100%;
        aspect-ratio: 4 / 5;
        border: 2px solid var(--border-dark);
        background: var(--surface-color);
        position: relative;
        overflow: hidden;
        transition: 0.3s ease;
        box-shadow: 10px 10px 0 var(--border-dark);
    }

    @media (min-width: 992px) {
        .profile-img-box { box-shadow: 15px 15px 0 var(--border-dark); }
    }

    .profile-img-box:hover {
        transform: translate(-5px, -5px);
        box-shadow: 15px 15px 0 var(--accent-color);
    }

    .profile-img {
        width: 100%;
        height: 100%;
        object-fit: cover;
        filter: grayscale(100%);
        transition: 0.7s cubic-bezier(0.25, 1, 0.5, 1);
    }

    .profile-img-box:hover .profile-img {
        filter: grayscale(0%);
        transform: scale(1.05);
    }

    /* ==========================================================================
       ABOUT SECTION
       ========================================================================== */
    .section-about {
        padding: 100px 5%;
        border-bottom: 2px solid var(--border-dark);
        background: var(--surface-color);
    }

    .section-header { 
        display: flex; 
        justify-content: space-between; 
        align-items: flex-end; 
        border-bottom: 2px solid var(--border-dark); 
        padding-bottom: 20px; 
        margin-bottom: 50px; 
    }
    
    .section-title { 
        font-family: var(--font-heading); 
        font-size: clamp(32px, 5vw, 48px); 
        font-weight: 900; 
        line-height: 1; 
        margin: 0; 
        text-transform: uppercase; 
        letter-spacing: -1px; 
    }

    .about-grid {
        display: grid;
        grid-template-columns: minmax(0, 1fr);
        gap: 40px;
    }

    @media (min-width: 992px) {
        .about-grid {
            grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
            gap: 80px;
        }
    }

    .about-content {
        font-size: 18px;
        line-height: 1.8;
        color: var(--text-main);
    }

    .about-content p {
        margin: 0 0 25px;
    }
    
    .about-content p:last-child {
        margin-bottom: 0;
    }

    .about-content strong {
        font-weight: 800;
        color: var(--accent-color);
        font-family: var(--font-body);
        text-transform: uppercase;
        letter-spacing: -0.5px;
    }

    .about-visual {
        display: flex;
        align-items: center;
        justify-content: center;
        border: 2px dashed var(--border-color);
        padding: 40px;
        text-align: center;
    }
    
    .visual-text {
        font-family: var(--font-body);
        font-size: 24px;
        font-weight: 700;
        color: var(--border-color);
        text-transform: uppercase;
    }

    /* ==========================================================================
       MARQUEE SEPARATOR
       ========================================================================== */
    .marquee-container { width: 100%; overflow: hidden; background: var(--text-main); color: var(--surface-color); padding: 20px 0; border-bottom: 2px solid var(--border-dark); }
    .marquee-content { display: flex; white-space: nowrap; animation: marquee 20s linear infinite; font-family: var(--font-body); font-weight: 700; text-transform: uppercase; font-size: 16px; letter-spacing: 2px; }
    .marquee-content span { margin: 0 40px; display: flex; align-items: center; }
    .marquee-content span.dot { font-size: 10px; color: var(--accent-color); }

    /* ==========================================================================
       QUOTE SECTION
       ========================================================================== */
    .section-quote {
        padding: 120px 5%;
        background-color: var(--surface-color);
        text-align: center;
    }

    .quote-inner {
        max-width: 1000px;
        margin: 0 auto;
    }

    .quote-text {
        font-family: var(--font-heading);
        font-size: clamp(32px, 6vw, 72px);
        font-weight: 900;
        line-height: 1.1;
        letter-spacing: -2px;
        margin: 0 0 40px;
        text-transform: uppercase;
        color: var(--text-main);
        transition: 0.3s;
    }

    .quote-text:hover {
        color: var(--accent-color);
    }

    .quote-label {
        font-family: var(--font-body);
        font-size: 14px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 4px;
        color: var(--text-main);
        display: inline-flex;
        align-items: center;
        gap: 15px;
    }

    .quote-label::before, .quote-label::after {
        content: '';
        display: block;
        width: 40px;
        height: 2px;
        background-color: var(--border-dark);
    }
</style>

<main>
    <!-- =========================================================
         HERO SECTION
         ========================================================= -->
    <section class="profile-hero">
        <div class="hero-bg-pattern"></div>

        <div class="profile-intro">
            <div class="profile-label">
                The Person Behind It
            </div>

            <div class="profile-title-wrapper">
                <h1 class="profile-title">
                    Iwa<br>
                    Frihantara<span class="accent">.</span>
                </h1>
            </div>

            <p class="profile-bio">
                Someone who spends his time exploring ideas,
                creating things, capturing moments, and figuring
                out where all of this is going.
            </p>
        </div>

        <div class="profile-img-wrapper">
            <div class="profile-img-box">
                <img 
                    src="https://cdn.jsdelivr.net/gh/frihantara/gambar-storage@main/uploads/2026/10/fxn-2025-08-26-124258-073-pm-3676d3.jpg" 
                    class="profile-img" 
                    alt="Iwa Frihantara"
                >
            </div>
        </div>
    </section>

    <!-- =========================================================
         MARQUEE ANIMATION RUNNING TEXT
         ========================================================= -->
    <div class="marquee-container">
        <div class="marquee-content">
            <span>Keep Exploring</span> <span class="dot">✦</span>
            <span>Keep Creating</span> <span class="dot">✦</span>
            <span>Keep Learning</span> <span class="dot">✦</span>
            <span>Stay Curious</span> <span class="dot">✦</span>
            <span>Keep Exploring</span> <span class="dot">✦</span>
            <span>Keep Creating</span> <span class="dot">✦</span>
            <span>Keep Learning</span> <span class="dot">✦</span>
            <span>Stay Curious</span> <span class="dot">✦</span>
        </div>
    </div>

    <!-- =========================================================
         ABOUT SECTION
         ========================================================= -->
    <section class="section-about">
        <div class="section-header">
            <h2 class="section-title">Behind the<br>Screen.</h2>
        </div>

        <div class="about-grid">
            <div class="about-content">
                <p>
                    Hi, I'm <strong>Iwa Frihantara</strong>.
                </p>
                <p>
                    Kebanyakan orang mungkin mengenal saya hanya dari
                    apa yang terlihat di internet. Website, desain,
                    foto, tulisan, atau berbagai hal yang saya buat.
                    Tapi sebenarnya, <strong>Frihantara</strong> lebih
                    dari sekadar sebuah nama di layar.
                </p>
                <p>
                    Saya adalah seseorang yang cukup suka mencoba banyak
                    hal. Kadang tertarik dengan desain, kemudian masuk
                    ke dunia website, lalu penasaran dengan teknologi,
                    fotografi, perjalanan, motorsport, atau hal-hal
                    random lainnya yang tiba-tiba menarik perhatian.
                </p>
            </div>
            
            <div class="about-content">
                <p>
                    Saya tidak selalu tahu apa yang sedang saya cari.
                    Tapi mungkin memang itu bagian menariknya.
                    <strong>Terus mencoba, terus belajar, dan melihat
                    ke mana semuanya membawa saya.</strong>
                </p>
                <p>
                    Website ini saya buat sebagai ruang pribadi.
                    Tempat untuk menyimpan cerita, pemikiran,
                    dokumentasi, karya, dan berbagai hal yang menurut
                    saya layak untuk diingat.
                </p>
                <p>
                    Tidak semuanya harus terlihat sempurna.
                    Tidak semuanya juga harus punya tujuan besar.
                    Beberapa hal cukup dibuat karena saya memang ingin
                    membuatnya.
                </p>
            </div>
        </div>
    </section>

    <!-- =========================================================
         QUOTE / CLOSING SECTION
         ========================================================= -->
    <section class="section-quote">
        <div class="quote-inner">
            <h2 class="quote-text">
                "Still figuring things out, but enjoying the process."
            </h2>
            
            <div class="quote-label">
                Iwa Frihantara
            </div>
        </div>
    </section>
</main>

<?php include '../includes/footer.php'; ?>