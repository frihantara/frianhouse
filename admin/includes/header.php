<?php
// Pastikan sesi sudah dimulai di halaman yang memanggil file ini
// dan pastikan config database sudah diload
$current_page = basename($_SERVER['PHP_SELF']);

// Penanda menu aktif (halaman form ikut menyalakan menu induknya)
$is_overview = ($current_page === 'index.php');
$is_posts    = ($current_page === 'posts.php' || strpos($current_page, 'post-') === 0);
$is_authors  = (strpos($current_page, 'authors') === 0);
$is_gallery  = (strpos($current_page, 'gallery') === 0);
$is_football = (strpos($current_page, 'football') === 0);
$is_f1       = (strpos($current_page, 'f1') === 0);
$is_performa  = (strpos($current_page, 'performa') === 0);
$is_komentar  = (strpos($current_page, 'komentar') === 0);
$is_account  = (strpos($current_page, 'account') === 0);
$is_film     = (strpos($current_page, 'film') === 0 || strpos($current_page, 'series') === 0 || strpos($current_page, 'aktor') === 0);
$is_music    = (strpos($current_page, 'music') === 0);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <base href="/admin/">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#1d2327">
    <title>Admin Workspace - Frihantara</title>
    <link rel="icon" type="image/webp" href="/favicon.webp">
    <link rel="apple-touch-icon" sizes="180x180" href="/logo.png">

    <!-- Icon Library (Lucide) - Ringan dan bersih -->
    <script src="https://unpkg.com/lucide@latest"></script>

    <style>
        /* ==========================================================================
           FRIHANTARA ADMIN - GAYA WORDPRESS (admin bar + sidebar gelap)
           ========================================================================== */
        :root {
            /* Nama variabel lama dipertahankan supaya halaman admin lain tetap jalan */
            --bg-color: #f0f0f1;
            --surface-color: #ffffff;
            --text-main: #1d2327;
            --text-muted: #646970;
            --border-color: #c3c4c7;
            --border-dark: #1d2327;
            --accent-color: #2271b1;
            --font-heading: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Oxygen-Sans, Ubuntu, Cantarell, "Helvetica Neue", sans-serif;
            --font-body: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Oxygen-Sans, Ubuntu, Cantarell, "Helvetica Neue", sans-serif;

            /* Variabel baru khas WordPress */
            --wp-bar: #1d2327;
            --wp-menu: #1d2327;
            --wp-menu-hover: #2c3338;
            --wp-link: #72aee6;
            --wp-primary: #2271b1;
            --wp-primary-dark: #135e96;
            --danger-color: #d63638;

            --bar-h: 32px;
            --bar-total: calc(var(--bar-h) + env(safe-area-inset-top, 0px));
            --side-w: 200px;
        }

        * { margin: 0; padding: 0; box-sizing: border-box; }

        html { -webkit-text-size-adjust: 100%; }

        body {
            font-family: var(--font-body);
            font-size: 14px;
            background-color: var(--bg-color);
            color: var(--text-main);
            line-height: 1.5;
            display: flex;
            min-height: 100vh;
            overflow-x: hidden;
        }

        a { text-decoration: none; color: inherit; }

        /* --- ADMIN BAR (atas) --- */
        .wp-adminbar {
            position: fixed;
            top: 0; left: 0; right: 0;
            height: var(--bar-total);
            padding-top: env(safe-area-inset-top, 0px);
            background: var(--wp-bar);
            color: #f0f0f1;
            display: flex;
            align-items: stretch;
            justify-content: space-between;
            z-index: 1100;
            font-size: 13px;
        }
        .ab-group { display: flex; align-items: stretch; }
        .ab-item {
            display: flex; align-items: center; gap: 8px;
            padding: 0 12px;
            color: #f0f0f1;
            background: transparent; border: 0; cursor: pointer;
            font: inherit; font-size: 13px; line-height: 1;
            transition: background 0.15s ease, color 0.15s ease;
        }
        .ab-item:hover, .ab-item:focus-visible { background: var(--wp-menu-hover); color: var(--wp-link); outline: none; }
        .ab-item svg, .ab-item i { width: 16px; height: 16px; flex-shrink: 0; }
        .ab-toggle { display: none; }
        .ab-site span { font-weight: 600; }

        /* --- SIDEBAR --- */
        .sidebar {
            width: var(--side-w);
            background-color: var(--wp-menu);
            display: flex;
            flex-direction: column;
            position: fixed;
            top: var(--bar-total); bottom: 0; left: 0;
            z-index: 1000;
            overflow-y: auto;
            transition: transform 0.3s ease;
        }

        .sidebar-nav { display: flex; flex-direction: column; padding: 12px 0; }

        .nav-item {
            position: relative;
            display: flex; align-items: center; gap: 10px;
            padding: 10px 14px;
            color: #f0f0f1;
            font-size: 14px;
            line-height: 1.4;
            transition: background 0.15s ease, color 0.15s ease;
        }
        .nav-item svg, .nav-item i { width: 18px; height: 18px; flex-shrink: 0; }
        .nav-item:hover, .nav-item:focus-visible { background: var(--wp-menu-hover); color: var(--wp-link); outline: none; }
        .nav-item.active { background: var(--wp-primary); color: #ffffff; font-weight: 600; }
        .nav-item.active:hover { color: #ffffff; }
        /* Segitiga kecil penanda halaman aktif, seperti di WordPress */
        .nav-item.active::after {
            content: '';
            position: absolute; right: 0; top: 50%;
            margin-top: -8px;
            border: 8px solid transparent;
            border-right-color: var(--bg-color);
        }

        .nav-sep { height: 1px; background: rgba(255, 255, 255, 0.12); margin: 8px 14px; }

        .sidebar-backdrop {
            display: none;
            position: fixed;
            top: var(--bar-total); right: 0; bottom: 0; left: 0;
            background: rgba(0, 0, 0, 0.55);
            z-index: 999;
        }

        /* --- MAIN CONTENT --- */
        .main-content {
            flex: 1;
            margin-left: var(--side-w);
            padding: calc(var(--bar-total) + 24px) 28px 40px 28px;
            width: calc(100% - var(--side-w));
            min-height: 100vh;
        }

        /* --- GLOBAL UTILITIES --- */
        .btn {
            display: inline-flex; align-items: center; justify-content: center; gap: 6px;
            min-height: 34px; padding: 0 14px;
            font-family: var(--font-body); font-size: 13px; line-height: 1;
            cursor: pointer;
            color: var(--wp-primary);
            background: #f6f7f7;
            border: 1px solid var(--wp-primary);
            border-radius: 3px;
            transition: background 0.15s ease, border-color 0.15s ease, color 0.15s ease;
        }
        .btn:hover { background: #f0f0f1; border-color: var(--wp-primary-dark); color: var(--wp-primary-dark); }
        .btn-primary { background-color: var(--wp-primary); border-color: var(--wp-primary); color: #ffffff; }
        .btn-primary:hover { background-color: var(--wp-primary-dark); border-color: var(--wp-primary-dark); color: #ffffff; }
        .btn-danger { background: #ffffff; border-color: var(--danger-color); color: var(--danger-color); }
        .btn-danger:hover { background: var(--danger-color); border-color: var(--danger-color); color: #ffffff; }

        .table-responsive { width: 100%; overflow-x: auto; -webkit-overflow-scrolling: touch; }
        .admin-table {
            width: 100%; border-collapse: collapse; min-width: 700px;
            background: var(--surface-color);
            border: 1px solid var(--border-color);
            box-shadow: 0 1px 1px rgba(0, 0, 0, 0.04);
        }
        .admin-table th, .admin-table td { padding: 10px 12px; border-bottom: 1px solid #dcdcde; text-align: left; }
        .admin-table th { font-weight: 600; color: var(--text-main); font-size: 14px; background: var(--surface-color); border-bottom: 1px solid var(--border-color); }
        .admin-table tbody tr:nth-child(odd) { background: #f6f7f7; }
        .admin-table tbody tr:hover { background: #f0f6fc; }

        /* --- RESPONSIVE MOBILE (breakpoint sama seperti WordPress: 782px) --- */
        @media screen and (max-width: 782px) {
            :root { --bar-h: 46px; }
            body { flex-direction: column; }

            .ab-toggle { display: flex; }
            .ab-item { padding: 0 14px; }
            .ab-item svg, .ab-item i { width: 20px; height: 20px; }
            .ab-text { display: none; }

            /* Menu geser dari kiri, ada lapisan gelap di belakangnya */
            .sidebar { width: min(300px, 85vw); transform: translateX(-100%); box-shadow: none; }
            .sidebar.active { transform: translateX(0); box-shadow: 4px 0 20px rgba(0, 0, 0, 0.35); }
            .sidebar.active + .sidebar-backdrop { display: block; }

            .nav-item { min-height: 48px; padding: 12px 18px; font-size: 16px; }
            .nav-item svg, .nav-item i { width: 20px; height: 20px; }

            .main-content {
                margin-left: 0;
                width: 100%;
                padding: calc(var(--bar-total) + 16px) 14px calc(30px + env(safe-area-inset-bottom, 0px)) 14px;
            }

            .btn { min-height: 44px; padding: 0 18px; font-size: 15px; }

            /* Cegah iPhone melakukan zoom otomatis saat mengetik */
            input:not([type="checkbox"]):not([type="radio"]), select, textarea { font-size: 16px; }
        }

        @media (prefers-reduced-motion: reduce) {
            .sidebar, .nav-item, .ab-item, .btn { transition: none; }
        }
    </style>
</head>
<body>

    <!-- Admin Bar (atas) -->
    <header class="wp-adminbar" role="banner">
        <div class="ab-group">
            <button type="button" class="ab-item ab-toggle" id="menuToggle" aria-label="Buka menu" aria-controls="sidebar" aria-expanded="false">
                <i data-lucide="menu"></i>
            </button>
            <a href="/" class="ab-item ab-site" target="_blank" rel="noopener" title="Lihat situs">
                <i data-lucide="home"></i><span>Frihantara</span>
            </a>
            <a href="/admin/post-create" class="ab-item" title="Tulis artikel baru">
                <i data-lucide="plus"></i><span class="ab-text">Tulis Baru</span>
            </a>
            <a href="/admin/authors" class="ab-item" title="Kelola author">
                <i data-lucide="users"></i><span class="ab-text">Author</span>
            </a>
        </div>
        <div class="ab-group">
            <a href="/admin/account" class="ab-item" title="Ganti username / password">
                <i data-lucide="user-cog"></i><span class="ab-text">Akun</span>
            </a>
            <form method="post" action="/admin/logout" style="display:flex;align-items:stretch;margin:0;">
                <input type="hidden" name="csrf_token" value="<?= generate_csrf_token() ?>">
                <button type="submit" class="ab-item" title="Keluar">
                    <i data-lucide="log-out"></i><span class="ab-text">Keluar</span>
                </button>
            </form>
        </div>
    </header>

    <!-- Sidebar -->
    <aside class="sidebar" id="sidebar">
        <nav class="sidebar-nav">
            <!-- Ringkasan -->
            <a href="/admin/" class="nav-item <?= $is_overview ? 'active' : '' ?>">
                <i data-lucide="layout-dashboard"></i> Overview
            </a>
            <a href="/admin/performa" class="nav-item <?= $is_performa ? 'active' : '' ?>">
                <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <line x1="18" y1="20" x2="18" y2="10"></line><line x1="12" y1="20" x2="12" y2="4"></line><line x1="6" y1="20" x2="6" y2="14"></line>
                </svg>
                Performa
            </a>

            <div class="nav-sep"></div>

            <!-- Konten -->
            <a href="/admin/posts" class="nav-item <?= $is_posts ? 'active' : '' ?>">
                <i data-lucide="pen-tool"></i> Blog Posts
            </a>
            <a href="/admin/komentar" class="nav-item <?= $is_komentar ? 'active' : '' ?>">
                <i data-lucide="message-square"></i> Komentar
            </a>
            <a href="/admin/authors" class="nav-item <?= $is_authors ? 'active' : '' ?>">
                <i data-lucide="users"></i> Author
            </a>
            <a href="/admin/gallery" class="nav-item <?= $is_gallery ? 'active' : '' ?>">
                <i data-lucide="image"></i> Gallery
            </a>

            <div class="nav-sep"></div>

            <!-- Sports -->
            <a href="/admin/football" class="nav-item <?= $is_football ? 'active' : '' ?>">
                <!-- Ikon SVG Bola Sepak -->
                <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="12" cy="12" r="10"></circle>
                    <polygon points="12 5 8 8 9.5 13 14.5 13 16 8 12 5"></polygon>
                    <line x1="12" y1="5" x2="12" y2="2"></line>
                    <line x1="16" y1="8" x2="21" y2="7"></line>
                    <line x1="8" y1="8" x2="3" y2="7"></line>
                    <line x1="9.5" y1="13" x2="6.5" y2="18"></line>
                    <line x1="14.5" y1="13" x2="17.5" y2="18"></line>
                </svg>
                Football
            </a>
            <a href="/admin/f1" class="nav-item <?= $is_f1 ? 'active' : '' ?>">
                <i data-lucide="flag"></i> Formula 1
            </a>

            <div class="nav-sep"></div>

            <!-- Favorites -->
            <a href="/admin/film" class="nav-item <?= $is_film ? 'active' : '' ?>">
                <i data-lucide="clapperboard"></i> Film
            </a>
            <a href="/admin/music" class="nav-item <?= $is_music ? 'active' : '' ?>">
                <i data-lucide="music"></i> Musik
            </a>

            <div class="nav-sep"></div>

            <!-- Pengaturan -->
            <a href="/admin/account" class="nav-item <?= $is_account ? 'active' : '' ?>">
                <i data-lucide="user-cog"></i> Akun
            </a>
        </nav>
    </aside>
    <div class="sidebar-backdrop" id="sidebarBackdrop"></div>

    <script>
    (function () {
        var sb = document.getElementById('sidebar');
        var bd = document.getElementById('sidebarBackdrop');
        var tg = document.getElementById('menuToggle');
        if (!sb) return;

        function setOpen(open) {
            sb.classList.toggle('active', open);
            if (tg) tg.setAttribute('aria-expanded', open ? 'true' : 'false');
        }

        // Tombol menu: listener ini terpasang lebih dulu, dan menghentikan listener lain di tombol
        // yang sama supaya menu tidak ter-toggle dua kali.
        if (tg) {
            tg.addEventListener('click', function (e) {
                e.stopImmediatePropagation();
                setOpen(!sb.classList.contains('active'));
            });
        }
        if (bd) bd.addEventListener('click', function () { setOpen(false); });
        sb.querySelectorAll('a').forEach(function (a) {
            a.addEventListener('click', function () { setOpen(false); });
        });
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape') setOpen(false); });

        // Pastikan ikon Lucide tergambar (aman dipanggil berulang)
        document.addEventListener('DOMContentLoaded', function () {
            if (window.lucide) window.lucide.createIcons();
        });
    })();
    </script>

    <!-- Main Content Wrapper -->
    <main class="main-content">