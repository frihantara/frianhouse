<?php
// frihantara/includes/footer.php
?>
<style>
    /* =========================================
       BRUTALIST DARK FOOTER
       ========================================= */
    .footer-section {
        background: var(--text-main); /* Latar Hitam Pekat */
        color: var(--surface-color);
        padding: 80px 0 40px 0;
        margin-top: 80px; /* Jarak dari konten di atasnya */
        position: relative;
        overflow: hidden;
    }

    /* Footer langsung tampil (tanpa animasi saat scroll) */

    .footer-grid {
        display: grid;
        grid-template-columns: 1fr;
        gap: 50px;
        border-bottom: 1px solid #333333;
        padding-bottom: 60px;
        margin-bottom: 40px;
    }
    @media (min-width: 768px) {
        .footer-grid { grid-template-columns: 2fr 1fr; }
    }

    /* Brand: logo saja */
    .footer-brand {
        margin-bottom: 20px;
        line-height: 0;
    }
    .footer-brand img {
        width: clamp(90px, 18vw, 130px);
        height: auto;
        display: block;
        user-select: none;
        transition: transform 0.25s cubic-bezier(.34,1.56,.64,1);
    }
    .footer-brand img:hover { transform: rotate(-4deg) scale(1.05); }

    .footer-desc {
        font-family: var(--font-body);
        font-size: 16px;
        color: #999999;
        max-width: 400px;
        line-height: 1.6;
    }
    /* Sosial media (logo saja) */
    .footer-social { margin-top: 36px; }
    .footer-social-list { display: flex; flex-wrap: wrap; gap: 10px; }
    .footer-social-list a {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 48px;
        height: 48px;
        border: 1px solid #333333;
        color: var(--surface-color);
        transition: background 0.25s, color 0.25s, border-color 0.25s, transform 0.25s;
    }
    .footer-social-list a svg { width: 22px; height: 22px; display: block; }
    .footer-social-list a:hover {
        background: var(--accent-color);
        border-color: var(--accent-color);
        transform: translateY(-3px);
    }

    .footer-links-title {
        font-size: 11px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 2px;
        color: #666666;
        margin-bottom: 25px;
    }
    .footer-links a {
        display: block;
        color: var(--surface-color);
        text-transform: uppercase;
        font-weight: 600;
        font-size: 14px;
        letter-spacing: 1px;
        margin-bottom: 15px;
        transition: 0.3s;
    }
    .footer-links a:hover {
        color: var(--accent-color);
        padding-left: 10px; /* Efek geser kanan saat di-hover */
    }

    /* Dropdown footer (Sports & Favorites) - mobile & desktop */
    .footer-dropdown { margin-bottom: 15px; }
    .footer-dropdown-toggle {
        display: inline-flex;
        align-items: center;
        justify-content: flex-start;
        gap: 10px;
        padding: 0;
        background: none;
        border: none;
        cursor: pointer;
        font-family: inherit;
        font-size: 14px;
        font-weight: 600;
        letter-spacing: 1px;
        text-transform: uppercase;
        text-align: left;
        color: var(--surface-color);
        transition: color 0.3s;
    }
    .footer-dropdown-toggle:hover,
    .footer-dropdown.open .footer-dropdown-toggle { color: var(--accent-color); }
    .footer-caret {
        flex-shrink: 0;
        width: 8px;
        height: 8px;
        border-right: 2px solid currentColor;
        border-bottom: 2px solid currentColor;
        transform: rotate(-45deg);
        transition: transform 0.7s cubic-bezier(0.34, 1.56, 0.64, 1);
    }
    .footer-dropdown.open .footer-caret { transform: rotate(45deg); }
    .footer-dropdown-menu {
        max-height: 0;
        overflow: hidden;
        visibility: hidden;
        transition: max-height 0.9s cubic-bezier(0.16, 1, 0.3, 1), visibility 0s linear 0.9s;
    }
    .footer-dropdown.open .footer-dropdown-menu {
        max-height: 160px;
        visibility: visible;
        transition: max-height 0.9s cubic-bezier(0.16, 1, 0.3, 1), visibility 0s;
    }
    .footer-links .footer-dropdown-menu a {
        margin: 15px 0 0 0;
        padding-left: 14px;
        border-left: 2px solid #333333;
        font-size: 13px;
    }
    .footer-links .footer-dropdown-menu a:hover {
        padding-left: 22px;
        border-left-color: var(--accent-color);
    }

    .footer-bottom {
        display: flex;
        flex-direction: column;
        gap: 20px;
    }
    @media (min-width: 768px) {
        .footer-bottom { flex-direction: row; justify-content: space-between; align-items: center; }
    }
    .footer-copyright {
        font-size: 13px;
        color: #666666;
        font-weight: 500;
    }
    /* Simbol © jadi pemicu rahasia — tampilannya tetap seperti teks biasa */
    .footer-copyright .secret-trigger {
        cursor: default;
        user-select: none;
        -webkit-tap-highlight-color: transparent;
        display: inline-block;
        transition: transform 0.15s ease;
    }
    .footer-copyright .secret-trigger.tap { transform: scale(1.35); }

    /* Jam live */
    .footer-clock {
        font-size: 12px;
        font-weight: 700;
        letter-spacing: 1px;
        text-transform: uppercase;
        color: #666666;
        font-variant-numeric: tabular-nums;
        display: flex;
        align-items: center;
        gap: 10px;
    }
    .footer-clock-dot {
        width: 8px;
        height: 8px;
        border-radius: 50%;
        background: var(--accent-color);
        animation: footerPulse 1.6s ease-in-out infinite;
    }
    @keyframes footerPulse {
        0%, 100% { opacity: 1; transform: scale(1); }
        50% { opacity: 0.3; transform: scale(0.7); }
    }

    /* Tombol kembali ke atas */
    .back-to-top {
        position: fixed;
        right: 20px;
        bottom: 20px;
        width: 48px;
        height: 48px;
        display: flex;
        align-items: center;
        justify-content: center;
        background: var(--text-main);
        color: var(--surface-color);
        border: 1px solid #333333;
        font-size: 20px;
        font-weight: 800;
        cursor: pointer;
        opacity: 0;
        pointer-events: none;
        transform: translateY(20px);
        transition: opacity 0.3s ease, transform 0.3s ease, background 0.2s, color 0.2s;
        z-index: 900;
    }
    .back-to-top.show {
        opacity: 1;
        pointer-events: auto;
        transform: translateY(0);
    }
    .back-to-top:hover {
        background: var(--accent-color);
        color: var(--surface-color);
        border-color: var(--accent-color);
    }

    /* Toast kecil */
    .footer-toast {
        position: fixed;
        left: 50%;
        bottom: 30px;
        transform: translate(-50%, 30px);
        background: var(--surface-color);
        color: var(--text-main);
        padding: 12px 22px;
        font-size: 12px;
        font-weight: 700;
        letter-spacing: 1px;
        text-transform: uppercase;
        opacity: 0;
        transition: opacity 0.3s ease, transform 0.3s ease;
        z-index: 1000;
        pointer-events: none;
    }
    .footer-toast.show {
        opacity: 1;
        transform: translate(-50%, 0);
    }

    @media (prefers-reduced-motion: reduce) {
        .footer-reveal { opacity: 1; transform: none; transition: none; }
        .footer-clock-dot { animation: none; }
        .footer-brand img, .back-to-top, .footer-toast { transition: none; }
        .footer-dropdown-menu, .footer-caret { transition: none; }
    }
    /* =========================================
       KESERAGAMAN SEMUA HALAMAN (dipasang di footer supaya berlaku di semua halaman & menang atas CSS halaman)
       ========================================= */
    :root { --sh: 6px; --shh: 12px; }
    @media (min-width: 768px) { :root { --sh: 8px; --shh: 14px; } }

    /* Foto berwarna di HP / layar sentuh; abu-abu hanya di PC dengan mouse (berwarna saat hover) */
    @media (hover: none), (max-width: 767px) {
        .blog-img, .rel-section .blog-img, .home-gal-img, .masonry-img, .profile-img, .article-cover, .kmt-art img { filter: none; }
    }

    /* Bayangan kartu seragam: diam = --sh, hover = --shh */
    .drv-card, .club-card { box-shadow: var(--sh) var(--sh) 0 var(--border-dark); }
    .drv-card:hover, .drv-card:focus-visible, .drv-card:active,
    .club-card:hover, .club-card:focus-visible, .club-card:active { box-shadow: var(--shh) var(--shh) 0 var(--spot); }
    .next-card { box-shadow: var(--sh) var(--sh) 0 var(--spot); }
    .next-card:hover { box-shadow: var(--shh) var(--shh) 0 var(--spot); }
    .fx-card:hover, .fx-card.is-next { box-shadow: var(--sh) var(--sh) 0 var(--spot); }
    .pray-next, .cta-card, .au-avatar { box-shadow: var(--sh) var(--sh) 0 var(--accent-color); }
    .stn-champ { box-shadow: var(--sh) var(--sh) 0 var(--spot); }
    .stn-champ:hover { box-shadow: var(--shh) var(--shh) 0 var(--spot); }
    .pray-next:hover, .cta-card:hover, .cta-card:focus-visible { box-shadow: var(--shh) var(--shh) 0 var(--accent-color); }
    .pray-list, .month-scroll, .contact-form, .profile-img-box, .article-cover { box-shadow: var(--sh) var(--sh) 0 var(--border-dark); }
    .profile-img-box:hover, .article-cover-wrapper:hover .article-cover { box-shadow: var(--shh) var(--shh) 0 var(--accent-color); }
    .masonry-item:hover .img-box, .film-card:hover .film-poster, .mu-card:hover .mu-cover { box-shadow: var(--shh) var(--shh) 0 var(--accent-color); }
    .cin-grid .cin-card { box-shadow: var(--sh) var(--sh) 0 var(--border-dark); }
    .cin-grid .cin-card:first-child { box-shadow: var(--sh) var(--sh) 0 var(--accent-color); }
    .cin-grid .cin-card:hover, .cin-grid .cin-card:active, .cin-grid .cin-card:focus-visible { box-shadow: var(--shh) var(--shh) 0 var(--accent-color); }
    .cin-grid .cin-card:first-child:hover, .cin-grid .cin-card:first-child:active { box-shadow: var(--shh) var(--shh) 0 var(--border-dark); }
    .home-gallery .home-gal-item .home-gal-box { box-shadow: var(--sh) var(--sh) 0 var(--border-dark); }
    .home-gallery .home-gal-item:hover .home-gal-box { box-shadow: var(--shh) var(--shh) 0 var(--accent-color); }
</style>

<footer class="footer-section" id="site-footer">
    <div class="container">
        <div class="footer-grid footer-reveal">
            <div>
                <div class="footer-brand">
                    <img src="/logo.png" alt="FrihanHouse" width="130" height="130" loading="lazy" decoding="async">
                </div>
                <p class="footer-desc">Digital Hub. Arsip pemikiran, eksplorasi desain, dan catatan perjalanan dari Iwa Frihantara.</p>

                <div class="footer-social">
                    <div class="footer-social-list">
                        <a href="https://www.instagram.com/frih4n" target="_blank" rel="noopener noreferrer" aria-label="Instagram" title="Instagram">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2" y="2" width="20" height="20" rx="5" ry="5"/><circle cx="12" cy="12" r="4"/><line x1="17.5" y1="6.5" x2="17.51" y2="6.5"/></svg>
                        </a>
                        <a href="https://www.threads.net/@frih4n" target="_blank" rel="noopener noreferrer" aria-label="Threads" title="Threads">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M16 8v5a3 3 0 0 0 6 0v-1a10 10 0 1 0-4 8"/></svg>
                        </a>
                        <a href="https://www.tiktok.com/@frihantara" target="_blank" rel="noopener noreferrer" aria-label="TikTok" title="TikTok">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 12a4 4 0 1 0 4 4V4a5 5 0 0 0 5 5"/></svg>
                        </a>
                    </div>
                </div>
            </div>

            <div>
                <div class="footer-links-title">Navigasi</div>
                <div class="footer-links">
                    <a href="/profile/">Profile</a>
                    <a href="/sholat/">Sholat</a>
                    <a href="/blog/">Journal</a>
                    <div class="footer-dropdown<?= !empty($sports_active) ? ' open' : '' ?>">
                        <button type="button" class="footer-dropdown-toggle" aria-expanded="<?= !empty($sports_active) ? 'true' : 'false' ?>" aria-controls="footer-sports-menu">
                            Sports <span class="footer-caret"></span>
                        </button>
                        <div class="footer-dropdown-menu" id="footer-sports-menu">
                            <a href="/football/">Football</a>
                            <a href="/f1/">Formula 1</a>
                        </div>
                    </div>
                    <div class="footer-dropdown<?= !empty($ent_active) ? ' open' : '' ?>">
                        <button type="button" class="footer-dropdown-toggle" aria-expanded="<?= !empty($ent_active) ? 'true' : 'false' ?>" aria-controls="footer-favorites-menu">
                            Favorites <span class="footer-caret"></span>
                        </button>
                        <div class="footer-dropdown-menu" id="footer-favorites-menu">
                            <a href="/film/">Movie</a>
                            <a href="/music/">Music</a>
                        </div>
                    </div>
                    <a href="/gallery/">Gallery</a>
                    <a href="/contact/">Contact</a>
                </div>
            </div>
        </div>

        <div class="footer-bottom footer-reveal">
            <div class="footer-copyright">
                <!-- Tahun otomatis dari server (date) + disinkronkan JS agar aman dari cache halaman -->
                <span id="secret-trigger" class="secret-trigger">&copy;</span>
                <span id="footer-year"><?= date('Y') ?></span> Iwa Frihantara. Hak cipta dilindungi.
            </div>
            <div class="footer-clock" title="Waktu Cirebon">
                <span class="footer-clock-dot"></span>
                <span>Kuningan &middot; <span id="footer-clock">--:--:--</span> WIB</span>
            </div>
        </div>
    </div>
</footer>

<button type="button" class="back-to-top" id="back-to-top" aria-label="Kembali ke atas">&uarr;</button>
<div class="footer-toast" id="footer-toast" role="status" aria-live="polite"></div>

<script>
    // Initialize Lucide Icons jika ada
    if (typeof lucide !== 'undefined') {
        lucide.createIcons();
    }

    // Toggle Mobile Menu Navbar
    const mobileMenuBtn = document.getElementById('mobile-menu-btn');
    const navLinks = document.getElementById('nav-links');

    if(mobileMenuBtn && navLinks) {
        mobileMenuBtn.addEventListener('click', function() {
            navLinks.classList.toggle('show');
        });
    }

    (function () {
        // ---------- Dropdown (Sports & Favorites) di footer (klik untuk buka/tutup) ----------
        document.querySelectorAll('.footer-dropdown').forEach(function (dd) {
            var btn = dd.querySelector('.footer-dropdown-toggle');
            if (!btn) return;
            btn.addEventListener('click', function () {
                var open = !dd.classList.contains('open');
                dd.classList.toggle('open', open);
                btn.setAttribute('aria-expanded', open ? 'true' : 'false');
            });
        });
    })();

    (function () {
        // ---------- Tahun otomatis (sinkron dengan jam perangkat pengunjung) ----------
        var yearEl = document.getElementById('footer-year');
        if (yearEl) yearEl.textContent = new Date().getFullYear();

        // ---------- Jam live zona waktu WIB ----------
        var clockEl = document.getElementById('footer-clock');
        function tickClock() {
            if (!clockEl) return;
            clockEl.textContent = new Date().toLocaleTimeString('id-ID', {
                timeZone: 'Asia/Jakarta',
                hour12: false,
                hour: '2-digit',
                minute: '2-digit',
                second: '2-digit'
            }).replace(/\./g, ':');
        }
        tickClock();
        setInterval(tickClock, 1000);

        // ---------- Tombol kembali ke atas ----------
        var topBtn = document.getElementById('back-to-top');
        if (topBtn) {
            window.addEventListener('scroll', function () {
                topBtn.classList.toggle('show', window.scrollY > 500);
            }, { passive: true });
            topBtn.addEventListener('click', function () {
                window.scrollTo({ top: 0, behavior: 'smooth' });
            });
        }

        // ---------- Toast ----------
        var toast = document.getElementById('footer-toast');
        var toastTimer;
        function showToast(msg) {
            if (!toast) return;
            toast.textContent = msg;
            toast.classList.add('show');
            clearTimeout(toastTimer);
            toastTimer = setTimeout(function () { toast.classList.remove('show'); }, 2000);
        }

        var secret = document.getElementById('secret-trigger');
        var taps = 0, tapTimer;
        if (secret) {
            secret.addEventListener('click', function () {
                taps++;
                secret.classList.add('tap');
                setTimeout(function () { secret.classList.remove('tap'); }, 150);

                clearTimeout(tapTimer);
                tapTimer = setTimeout(function () { taps = 0; }, 3000);

                if (taps >= 5) {
                    taps = 0;
                    showToast('Membuka workspace...');
                    setTimeout(function () {
                        window.location.href = atob('L2FkbWluL2xvZ2luLnBocA==');
                    }, 600);
                }
            });
        }
    })();
</script>
</body>
</html>