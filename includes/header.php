<?php
// frihantara/includes/header.php
if (session_status() === PHP_SESSION_NONE) { session_start(); }
$current_page = basename($_SERVER['PHP_SELF']);
$current_dir = basename(dirname($_SERVER['PHP_SELF']));
$sports_active = in_array($current_dir, ['football', 'f1'], true);
$ent_active = in_array($current_dir, ['film', 'music'], true);

// ===== JUDUL TAB (otomatis per halaman) =====
// Prioritas: $page_title yang diisi di halaman (sebelum require header) -> nama menu dari folder -> nama situs saja.
// Contoh isi manual di halaman detail: $page_title = $post['title'];
$site_name = 'Iwa Frihantara';
$dir_titles = [
    'profile'  => 'Profile',
    'sholat'   => 'Sholat',
    'blog'     => 'Journal',
    'football' => 'Football',
    'f1'       => 'Formula 1',
    'film'     => 'Movie',
    'music'    => 'Music',
    'gallery'  => 'Gallery',
    'contact'  => 'Contact',
];
$uri_parts = array_values(array_filter(explode('/', trim((string)parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH), '/')), 'strlen'));
$is_article = ($uri_parts[0] ?? '') === 'blog'
    && ( (isset($uri_parts[1]) && $uri_parts[1] !== 'index.php')
         || isset($_GET['slug']) || isset($_GET['id']) );

if ($is_article) {
    // Halaman baca artikel: judul tab seragam, mengabaikan $page_title / judul artikel
    $full_title = 'Read Article - ' . $site_name;
} elseif (!empty($page_title)) {
    $full_title = $page_title . ' - ' . $site_name;
} elseif ($current_dir === 'blog' && $current_page !== 'index.php') {
    $full_title = 'Read Article - ' . $site_name;
} elseif (isset($dir_titles[$current_dir])) {
    $full_title = $dir_titles[$current_dir] . ' - ' . $site_name;
} else {
    $full_title = $site_name;
}

// ===== META DESCRIPTION (otomatis per halaman) =====
// Prioritas: $page_desc yang diisi di halaman (sebelum require header) -> deskripsi per folder -> deskripsi default.
// Contoh di halaman artikel: $page_desc = mb_substr(strip_tags($post['content']), 0, 155);
$default_desc = 'Frihantara — blog pribadi tentang desain antarmuka, kode, Formula 1, dan sepak bola, plus catatan hal-hal menarik.';
$dir_descs = [
    'profile'  => 'Kenalan dengan Frihan: desainer amatir dan penggemar F1 serta sepak bola.',
    'sholat'   => 'Jadwal sholat harian dan bulanan untuk wilayah Cirebon dan sekitarnya.',
    'blog'     => 'Journal Frihantara: tulisan dan catatan tentang desain, kode, F1, sepak bola, dan hal-hal menarik lainnya.',
    'football' => 'Jadwal pertandingan sepak bola: Real Madrid, Persib, dan kompetisi pilihan.',
    'f1'       => 'Jadwal balapan dan sesi Formula 1 terbaru.',
    'film'     => 'Daftar tontonan dan wajah-wajah favorit.',
    'music'    => 'Daftar lagu, artis, dan album favorit.',
    'gallery'  => 'Galeri foto dan dokumentasi Frihantara.',
    'contact'  => 'Hubungi atau sekadar menyapa.',
];

if (!empty($page_desc)) {
    $meta_desc = $page_desc;
} elseif ($is_article) {
    $meta_desc = 'Baca artikel terbaru di Journal Frihantara.';
} elseif (isset($dir_descs[$current_dir])) {
    $meta_desc = $dir_descs[$current_dir];
} else {
    $meta_desc = $default_desc;
}
// Bersihkan: tanpa HTML, spasi rapi, maksimal 155 karakter
$meta_desc = trim(preg_replace('/\s+/u', ' ', strip_tags((string)$meta_desc)));
if (mb_strlen($meta_desc) > 155) { $meta_desc = rtrim(mb_substr($meta_desc, 0, 152)) . '...'; }
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($full_title) ?></title>
    <meta name="description" content="<?= htmlspecialchars($meta_desc, ENT_QUOTES, 'UTF-8') ?>">
    <link rel="canonical" href="https://www.frihanhouse.my.id<?= htmlspecialchars(strtok((string)($_SERVER['REQUEST_URI'] ?? '/'), '?'), ENT_QUOTES, 'UTF-8') ?>">
    <meta property="og:url" content="https://www.frihanhouse.my.id<?= htmlspecialchars(strtok((string)($_SERVER['REQUEST_URI'] ?? '/'), '?'), ENT_QUOTES, 'UTF-8') ?>">
    <meta property="og:title" content="<?= htmlspecialchars($full_title, ENT_QUOTES, 'UTF-8') ?>">
    <meta property="og:description" content="<?= htmlspecialchars($meta_desc, ENT_QUOTES, 'UTF-8') ?>">
    <meta property="og:type" content="<?= $is_article ? 'article' : 'website' ?>">
    <link rel="preload" as="image" href="/logo.png" fetchpriority="high">
    <link rel="icon" type="image/png" href="/logo.png">
    <link rel="icon" type="image/webp" href="/favicon.webp">
    <link rel="apple-touch-icon" sizes="180x180" href="/logo.png">

    <!-- Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Playfair+Display:ital,wght@0,600;0,700;0,800;1,600&display=swap" rel="stylesheet">
    <script src="https://unpkg.com/lucide@latest"></script>

    <style>
        /* DESIGN SYSTEM - BRUTALIST ELEGANT */
        :root {
            --bg-color: #F9F9F9;
            --surface-color: #FFFFFF;
            --text-main: #121212;
            --text-muted: #666666;
            --border-color: #E5E5E5;
            --border-dark: #121212;
            --accent-color: #D9381E;
            --font-heading: 'Playfair Display', serif;
            --font-body: 'Inter', sans-serif;
        }

        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: var(--font-body); background-color: var(--bg-color); color: var(--text-main); line-height: 1.6; overflow-x: hidden; }
        a { text-decoration: none; color: inherit; transition: 0.2s ease; }
        img { max-width: 100%; height: auto; display: block; }

        .container { max-width: 1200px; margin: 0 auto; padding: 0 40px; }

        /* ===== NAVBAR ===== */
        .navbar {
            border-bottom: 3px solid var(--border-dark);
            background: var(--surface-color);
            position: sticky;
            top: 0;
            z-index: 1000;
        }
        .nav-container {
            display: flex;
            justify-content: space-between;
            align-items: center;
            height: 90px;
            position: relative;
        }
        .brand-dot { color: var(--accent-color); }
        .brand {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            font-family: var(--font-heading);
            font-size: 32px;
            font-weight: 900;
            letter-spacing: -1px;
            line-height: 1;
            color: var(--text-main);
        }
        .brand-text { white-space: nowrap; }
        .brand-logo {
            height: 52px;
            width: auto;
            display: block;
        }

        /* ===== MENU DESKTOP ===== */
        .nav-links {
            display: flex;
            align-items: center;
            gap: clamp(14px, 2vw, 32px);
            list-style: none;
        }
        .nav-links > li {
            position: relative;
            display: flex;
            align-items: center;
        }
        .nav-links a {
            display: inline-flex;
            align-items: center;
            font-size: 13px;
            font-weight: 700;
            line-height: 1;
            text-transform: uppercase;
            letter-spacing: 1px;
            color: var(--text-main);
            position: relative;
            padding: 10px 0;
        }
        .nav-links a::after {
            content: ''; position: absolute; bottom: 0; left: 0; width: 100%; height: 3px;
            background: var(--text-main); transform: scaleX(0); transform-origin: right; transition: transform 0.3s ease;
        }
        .nav-links a:hover::after, .nav-links a.active::after {
            transform: scaleX(1); transform-origin: left;
        }

        /* ===== TOMBOL HAMBURGER (disembunyiin di desktop) ===== */
        .menu-toggle {
            display: none;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 5px;
            width: 48px;
            height: 48px;
            padding: 0;
            cursor: pointer;
            background: #121212;
            border: 2px solid #121212;
            transition: background 0.3s ease;
        }
        .menu-toggle span {
            display: block;
            width: 22px;
            height: 2px;
            background: #FFFFFF;
            transition: transform 0.3s ease, opacity 0.3s ease, background 0.3s ease;
        }
        .menu-toggle.active { background: #FFFFFF; }
        .menu-toggle.active span { background: #121212; }
        .menu-toggle.active span:nth-child(1) { transform: translateY(7px) rotate(45deg); }
        .menu-toggle.active span:nth-child(2) { opacity: 0; }
        .menu-toggle.active span:nth-child(3) { transform: translateY(-7px) rotate(-45deg); }

        /* ===== DROPDOWN (Sports) ===== */
        .nav-links > li { position: relative; }
        .dropdown-toggle {
            display: inline-flex; align-items: center; gap: 7px;
            background: none; border: none; cursor: pointer;
            font-family: inherit; font-size: 13px; font-weight: 700;
            line-height: 1;
            text-transform: uppercase; letter-spacing: 1px;
            color: var(--text-main); padding: 10px 0; position: relative;
        }
        .dropdown-toggle::after {
            content: ''; position: absolute; bottom: 0; left: 0; width: 100%; height: 3px;
            background: var(--text-main); transform: scaleX(0); transform-origin: right; transition: transform 0.3s ease;
        }
        .has-dropdown:hover .dropdown-toggle::after,
        .dropdown-toggle.active::after { transform: scaleX(1); transform-origin: left; }
        .dropdown-toggle .caret {
            width: 7px; height: 7px;
            border-right: 2px solid currentColor; border-bottom: 2px solid currentColor;
            transform: rotate(45deg) translate(-2px, -2px);
            transition: transform 0.5s ease;
        }
        .has-dropdown:hover .caret,
        .has-dropdown.open .caret { transform: rotate(225deg) translate(-2px, -2px); }

        .dropdown-menu {
            list-style: none;
            position: absolute;
            top: calc(100% + 14px);
            left: 50%;
            width: 210px;
            min-width: 0;
            padding: 5px;
            background: var(--surface-color);
            border: 1px solid var(--border-color);
            box-shadow: 0 12px 30px rgba(0, 0, 0, 0.14);
            opacity: 0;
            visibility: hidden;
            transform: translate(-50%, 8px);
            transition: opacity 0.22s ease, transform 0.28s ease, visibility 0s linear 0.28s;
            z-index: 1001;
        }
        /* Area transparan menjaga hover tetap aktif saat pointer menuju dropdown */
        .dropdown-menu::before {
            content: '';
            position: absolute;
            left: 0;
            right: 0;
            top: -15px;
            height: 15px;
        }
        .has-dropdown:hover .dropdown-menu,
        .has-dropdown:focus-within .dropdown-menu,
        .has-dropdown.open .dropdown-menu {
            opacity: 1;
            visibility: visible;
            transform: translate(-50%, 0);
            transition: opacity 0.22s ease, transform 0.28s ease, visibility 0s;
        }
        .nav-links .dropdown-menu a {
            display: block;
            padding: 13px 14px;
            white-space: nowrap;
            font-size: 12px;
            line-height: 1.3;
            letter-spacing: 0.8px;
            border-bottom: 1px solid var(--border-color);
            transition: background 0.2s ease, color 0.2s ease, padding-left 0.2s ease;
        }
        .nav-links .dropdown-menu li:last-child a { border-bottom: none; }
        .nav-links .dropdown-menu a::after { display: none; }
        .nav-links .dropdown-menu a:hover,
        .nav-links .dropdown-menu a.active {
            padding-left: 18px;
            background: var(--text-main);
            color: var(--surface-color);
        }

        /* ===== LAPTOP KECIL: menu dirapatkan supaya tetap muat ===== */
        @media (min-width: 901px) and (max-width: 1100px) {
            .brand { font-size: 26px; gap: 8px; }
            .brand-logo { height: 48px; }
            .nav-links { gap: 14px; }
            .nav-links a, .dropdown-toggle { font-size: 11px; letter-spacing: 0.5px; }
        }

        /* ===== OVERLAY (hanya mobile) ===== */
        .nav-overlay { display: none; }

        /* ===== MOBILE: menu geser dari kanan (drawer) ===== */
        @media (max-width: 900px) {
            .container { padding: 0 20px; }
            .nav-container { height: 80px; }
            .brand { font-size: 24px; gap: 8px; }
            .brand-logo { height: 44px; }
            .menu-toggle { display: flex; }
            .navbar { overflow: visible; }

            /* Latar gelap di belakang drawer, klik untuk menutup */
            .nav-overlay {
                display: block;
                position: fixed; top: 83px; left: 0; right: 0; bottom: 0;
                background: rgba(18, 18, 18, 0.45);
                opacity: 0; visibility: hidden;
                transition: opacity 0.3s ease, visibility 0s linear 0.3s;
                z-index: 99998;
            }
            .nav-overlay.show { opacity: 1; visibility: visible; transition-delay: 0s; }

            /* Drawer: masuk dari sisi kanan */
            #nav-links {
                display: flex; flex-direction: column; gap: 0;
                position: fixed; top: 83px; right: 0; bottom: 0;
                width: 100%;
                max-width: 100%;
                background: var(--surface-color);
                border-left: 0;
                box-shadow: -20px 0 40px rgba(0,0,0,0.12);
                overflow-y: auto; overscroll-behavior: contain;
                transform: translateX(100%); visibility: hidden;
                transition: transform 0.4s cubic-bezier(0.16, 1, 0.3, 1), visibility 0s linear 0.4s;
                z-index: 99999;
            }
            #nav-links.show {
                transform: translateX(0); visibility: visible;
                transition: transform 0.4s cubic-bezier(0.16, 1, 0.3, 1), visibility 0s;
            }

            #nav-links > li { width: 100%; }
            #nav-links > li > a,
            #nav-links .dropdown-toggle {
                display: flex; align-items: center; justify-content: space-between;
                width: 100%; padding: 18px 24px;
                font-family: var(--font-heading); font-size: 22px; font-weight: 800;
                letter-spacing: -0.3px; text-align: left;
                border-bottom: 1px solid var(--border-color);
            }
            #nav-links > li:last-child > a { border-bottom: none; }
            #nav-links a::after, #nav-links .dropdown-toggle::after { display: none; }
            #nav-links a.active { background: var(--text-main); color: var(--surface-color); }
            #nav-links .dropdown-toggle.active { color: var(--accent-color); }
            /* Panah: menghadap kanan saat tertutup, muter ke bawah saat dibuka */
            #nav-links .has-dropdown .caret {
                width: 10px; height: 10px;
                transform: rotate(-45deg);
                transition: transform 0.75s cubic-bezier(0.34, 1.56, 0.64, 1);
            }
            #nav-links .has-dropdown.open .caret { transform: rotate(45deg); }

            /* Dropdown jadi accordion */
            /* Paksa dropdown menjadi accordion vertikal di dalam drawer.
               Reset properti desktop agar tidak bergeser ke kanan pada browser HP. */
            #nav-links .has-dropdown {
                display: block;
                position: relative;
                width: 100%;
                min-width: 0;
            }
            #nav-links .has-dropdown > .dropdown-menu {
                display: block;
                position: relative !important;
                inset: auto !important;
                top: auto !important;
                right: auto !important;
                bottom: auto !important;
                left: auto !important;
                width: 100% !important;
                min-width: 0 !important;
                max-width: 100% !important;
                margin: 0 !important;
                padding: 0 0 0 14px;
                box-sizing: border-box;
                border: 0;
                border-left: 3px solid var(--border-dark);
                box-shadow: none;
                background: var(--bg-color);
                opacity: 1;
                visibility: visible;
                transform: none !important;
                max-height: 0;
                overflow: hidden;
                transition: max-height 0.45s ease;
            }
            #nav-links .dropdown-menu::before { display: none; }
            #nav-links .has-dropdown.open > .dropdown-menu { max-height: 180px; }
            #nav-links .dropdown-menu a {
                display: flex;
                align-items: center;
                width: 100%;
                box-sizing: border-box;
                padding: 15px 20px;
                font-family: var(--font-heading);
                font-size: 18px;
                font-weight: 700;
                white-space: normal;
                border-bottom: 1px solid var(--border-color);
                border-left: 0;
            }
            #nav-links .dropdown-menu li:last-child a { border-bottom: 1px solid var(--border-color); }
            #nav-links .dropdown-menu a.active { background: var(--text-main); color: var(--surface-color); }

            /* Isi dropdown muncul satu per satu (geser dari kiri + fade) */
            #nav-links .dropdown-menu li {
                opacity: 0; transform: translateX(-14px);
                transition: opacity 0.4s ease, transform 0.4s ease;
            }
            #nav-links .has-dropdown.open .dropdown-menu li {
                opacity: 1; transform: translateX(0);
                transition: opacity 0.7s ease, transform 0.9s cubic-bezier(0.16, 1, 0.3, 1);
            }
            #nav-links .has-dropdown.open .dropdown-menu li:nth-child(1) { transition-delay: 0.2s; }
            #nav-links .has-dropdown.open .dropdown-menu li:nth-child(2) { transition-delay: 0.38s; }
        }
        @media (max-width: 900px) and (hover: hover) {
            #nav-links > li > a:hover,
            #nav-links .dropdown-menu a:hover { background: var(--text-main); color: var(--surface-color); }
        }
    </style>
</head>
<body>

<nav class="navbar">
    <div class="container nav-container">
        <a href="/" class="brand" aria-label="FrihanHouse - Beranda"><img src="/logo.png" alt="FrihanHouse" class="brand-logo" width="52" height="52" fetchpriority="high"><span class="brand-text">FrihanHouse<span class="brand-dot">.</span></span></a>

        <button type="button" class="menu-toggle" id="mobile-menu-btn" aria-label="Toggle Menu" aria-expanded="false">
            <span></span>
            <span></span>
            <span></span>
        </button>

        <ul class="nav-links" id="nav-links">
            <li><a href="/" class="<?= $current_page == 'index.php' && $current_dir == 'frihantara' ? 'active' : '' ?>">Home</a></li>
            <li><a href="/profile/" class="<?= $current_dir == 'profile' ? 'active' : '' ?>">Profile</a></li>
            <li><a href="/sholat/" class="<?= $current_dir == 'sholat' ? 'active' : '' ?>">Sholat</a></li>
            <li><a href="/blog/" class="<?= $current_dir == 'blog' ? 'active' : '' ?>">Journal</a></li>
            <li class="has-dropdown<?= $sports_active ? ' is-current' : '' ?>">
                <button type="button" class="dropdown-toggle<?= $sports_active ? ' active' : '' ?>" aria-haspopup="true" aria-expanded="false">
                    Sports <span class="caret"></span>
                </button>
                <ul class="dropdown-menu">
                    <li><a href="/football/" class="<?= $current_dir == 'football' ? 'active' : '' ?>">Football</a></li>
                    <li><a href="/f1/" class="<?= $current_dir == 'f1' ? 'active' : '' ?>">Formula 1</a></li>
                </ul>
            </li>
            <li class="has-dropdown<?= $ent_active ? ' is-current' : '' ?>">
                <button type="button" class="dropdown-toggle<?= $ent_active ? ' active' : '' ?>" aria-haspopup="true" aria-expanded="false">
                    Favorites <span class="caret"></span>
                </button>
                <ul class="dropdown-menu">
                    <li><a href="/film/" class="<?= $current_dir == 'film' ? 'active' : '' ?>">Movie</a></li>
                    <li><a href="/music/" class="<?= $current_dir == 'music' ? 'active' : '' ?>">Music</a></li>
                </ul>
            </li>
            <li><a href="/gallery/" class="<?= $current_dir == 'gallery' ? 'active' : '' ?>">Gallery</a></li>
            <li><a href="/contact/" class="<?= $current_dir == 'contact' ? 'active' : '' ?>">Contact</a></li>
        </ul>
        <div class="nav-overlay" id="nav-overlay"></div>
    </div>
</nav>

<script>
(function () {
    var btn = document.getElementById('mobile-menu-btn');
    var menu = document.getElementById('nav-links');
    var overlay = document.getElementById('nav-overlay');
    if (!btn || !menu) return;

    function setOpen(open) {
        menu.classList.toggle('show', open);
        if (overlay) overlay.classList.toggle('show', open);
        btn.classList.toggle('active', open);
        btn.setAttribute('aria-expanded', open);
        document.body.style.overflow = open ? 'hidden' : '';
    }

    btn.addEventListener('click', function (e) {
        e.preventDefault();
        e.stopImmediatePropagation(); // matiin script lain (misal di footer) yang ikut nge-toggle
        setOpen(!menu.classList.contains('show'));
    }, true);

    if (overlay) overlay.addEventListener('click', function () { setOpen(false); });

    // Dropdown (Sports & Favorites)
    var dropdowns = menu.querySelectorAll('.has-dropdown');
    dropdowns.forEach(function (li) {
        var toggle = li.querySelector('.dropdown-toggle');
        toggle.addEventListener('click', function (e) {
            e.stopPropagation();
            var open = !li.classList.contains('open');
            li.classList.toggle('open', open);
            toggle.setAttribute('aria-expanded', open);
        });
        // Di HP: kalau lagi di halaman Football/F1/Movie/Music, accordion langsung terbuka
        if (li.classList.contains('is-current') && window.innerWidth <= 900) {
            li.classList.add('open');
            toggle.setAttribute('aria-expanded', 'true');
        }
    });

    function closeDropdowns() {
        dropdowns.forEach(function (li) {
            li.classList.remove('open');
            li.querySelector('.dropdown-toggle').setAttribute('aria-expanded', 'false');
        });
    }

    // Desktop: klik di luar menutup dropdown
    document.addEventListener('click', function () {
        if (window.innerWidth > 900) closeDropdowns();
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') { setOpen(false); if (window.innerWidth > 900) closeDropdowns(); }
    });
    window.addEventListener('resize', function () {
        if (window.innerWidth > 900) { setOpen(false); closeDropdowns(); }
    });

    if (window.lucide) { lucide.createIcons(); }
})();
</script>
