<?php
// frihantara/blog/index.php
require_once '../config/database.php';
require_once '../includes/seo.php';

// Centang verified oranye untuk author (satu bentuk di semua halaman)
if (!function_exists('fr_verified')) {
    function fr_verified($cls = '') {
        return '<svg class="fr-vf' . ($cls !== '' ? ' ' . $cls : '') . '" viewBox="0 0 24 24" role="img" aria-label="Terverifikasi"><title>Terverifikasi</title>'
             . '<rect x="4" y="4" width="16" height="16" rx="3.5" fill="#ff7a00"/><rect x="4" y="4" width="16" height="16" rx="3.5" fill="#ff7a00" transform="rotate(45 12 12)"/>'
             . '<path d="M8 12.4l2.8 2.8 5.4-5.8" fill="none" stroke="#fff" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round"/></svg>';
    }
}

// ===== URL bersih =====
//   /blog/                              -> halaman 1
//   /blog/halaman/2                     -> halaman 2
//   /blog/kategori/{kategori}           -> kategori (+ /halaman/N)
//   /blog/cari/{kata-kunci}             -> hasil cari (+ /halaman/N)
// (diatur .htaccess)
function blog_slugify($s) {
    $s = mb_strtolower(trim((string)$s));
    $s = preg_replace('/[^\p{L}\p{N}]+/u', '-', $s);
    return trim($s, '-');
}
// Susun URL: $base = '/blog/' (atau URL penuh), $scope = '' | 'kategori/x' | 'cari/x'
function blog_path($base, $scope, $page) {
    if ($scope === '') return $page > 1 ? $base . 'halaman/' . $page : $base;
    return $base . $scope . ($page > 1 ? '/halaman/' . $page : '');
}

$per_page       = 9;   // jumlah artikel per halaman
$blog_base_url  = seo_base_url() . SEO_BLOG_PATH;
$blog_base_url  = rtrim($blog_base_url, '/') . '/';
$blog_base_path = parse_url($blog_base_url, PHP_URL_PATH) ?: '/';

// Link lama /blog/?q=tag dialihkan permanen ke URL bersih /blog/cari/tag
$legacy_q = trim((string)($_GET['q'] ?? ''));
if ($legacy_q !== '' && !isset($_GET['cari']) && !isset($_GET['kategori'])) {
    $qs = blog_slugify(mb_substr($legacy_q, 0, 80));
    header('Location: ' . $blog_base_path . ($qs !== '' ? 'cari/' . rawurlencode($qs) : ''), true, 301);
    exit;
}

// Ambil Semua Artikel (Jurnal) yang di-publish
// Dengan data author (nama, slug, foto) supaya kartu bisa menampilkan penulis yang bisa diklik.
// Kalau tabel authors belum dibuat (admin/authors.php belum dibuka), otomatis pakai query lama.
$stmt = false;
// Urutan percobaan: dengan kolom verified, lalu tanpa verified (kolom belum dibuat), lalu query lama
foreach ([
    "SELECT p.*, a.slug AS author_slug, a.name AS author_name, a.avatar AS author_avatar, a.verified AS author_verified
        FROM posts p LEFT JOIN authors a ON a.id = p.author_id WHERE p.status = 'published' ORDER BY p.created_at DESC",
    "SELECT p.*, a.slug AS author_slug, a.name AS author_name, a.avatar AS author_avatar
        FROM posts p LEFT JOIN authors a ON a.id = p.author_id WHERE p.status = 'published' ORDER BY p.created_at DESC",
] as $q_try) {
    try { $stmt = $pdo->query($q_try); } catch (Throwable $e) { $stmt = false; }
    if ($stmt) break;
}
if (!$stmt) $stmt = $pdo->query("SELECT * FROM posts WHERE status = 'published' ORDER BY created_at DESC");
$all_posts = $stmt->fetchAll();

// Kumpulkan kategori unik (tidak peduli huruf besar/kecil) untuk tombol filter
$categories = [];
foreach ($all_posts as $p) {
    $c = trim((string)($p['category'] ?? ''));
    if ($c === '') continue;
    $k = mb_strtolower($c);
    if (!isset($categories[$k])) $categories[$k] = $c;
}

// Slug URL tiap kategori (key kategori huruf kecil => slug bersih), dijaga unik
$cat_slugs = [];
foreach ($categories as $k => $label) {
    $sl = blog_slugify($label);
    if ($sl === '') $sl = 'kategori';
    $base = $sl; $n = 2;
    while (in_array($sl, $cat_slugs, true)) { $sl = $base . '-' . $n++; }
    $cat_slugs[$k] = $sl;
}

// Baca kategori / kata kunci dari URL bersih
$init_cat = 'all';
$init_q   = '';
$req_cat  = trim((string)($_GET['kategori'] ?? ''));
$req_cari = trim((string)($_GET['cari'] ?? ''));
if ($req_cat !== '') {
    $found = array_search(blog_slugify($req_cat), $cat_slugs, true);
    if ($found === false) { header('Location: ' . $blog_base_path, true, 301); exit; }
    $init_cat = (string)$found;
} elseif ($req_cari !== '') {
    $init_q = trim(mb_substr(str_replace('-', ' ', $req_cari), 0, 80));
}

// Data ringan untuk fitur cari (judul, kategori, cover, tanggal, potongan ringkasan).
// Isi artikel TIDAK ikut dikirim, jadi tetap ringan.
$search_data = [];
$hay = [];   // teks yang dicari (judul + kategori + ringkasan + tag + author), huruf kecil
foreach ($all_posts as $i => $p) {
    $img = !empty($p['featured_image'])
        ? (filter_var($p['featured_image'], FILTER_VALIDATE_URL) ? $p['featured_image'] : '../assets/uploads/' . $p['featured_image'])
        : 'https://images.unsplash.com/photo-1505330622279-bf7d7fc918f4?q=80&w=800&auto=format&fit=crop';
    $row = [
        's' => (string)$p['slug'],
        't' => (string)$p['title'],
        'c' => trim((string)($p['category'] ?? '')),
        'i' => $img,
        'd' => date('d M Y', strtotime($p['created_at'])),
        'x' => mb_substr(trim(strip_tags((string)($p['excerpt'] ?? ''))), 0, 200),
        'g' => (string)($p['tags'] ?? ''),   // tag ikut bisa dicari
        'a' => trim((string)($p['author_name'] ?? $p['author'] ?? '')),   // nama author ikut bisa dicari
    ];
    $search_data[$i] = $row;
    $hay[$i] = mb_strtolower($row['t'] . ' ' . $row['c'] . ' ' . $row['x'] . ' ' . $row['g'] . ' ' . $row['a']);
}
$search_json = json_encode(
    array_values($search_data),
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
) ?: '[]';

// ===== Filter (kategori / kata kunci) di sisi server =====
$q_words = $init_q !== '' ? preg_split('/\s+/u', mb_strtolower($init_q), -1, PREG_SPLIT_NO_EMPTY) : [];
$matches = [];
foreach ($all_posts as $i => $p) {
    if ($init_cat !== 'all' && mb_strtolower(trim((string)($p['category'] ?? ''))) !== $init_cat) continue;
    foreach ($q_words as $w) {
        if (mb_strpos($hay[$i], $w) === false) continue 2;
    }
    $matches[] = $i;
}

// Scope URL untuk filter yang sedang aktif
$scope = '';
if ($init_cat !== 'all') {
    $scope = 'kategori/' . rawurlencode($cat_slugs[$init_cat]);
} elseif ($init_q !== '') {
    $qs = blog_slugify($init_q);
    if ($qs !== '') $scope = 'cari/' . rawurlencode($qs);
}

// ===== Paginasi =====
$total_items = count($matches);
$total_pages = max(1, (int)ceil($total_items / $per_page));
$page = 1;
if (isset($_GET['halaman'])) {
    $page = (int)$_GET['halaman'];
    $req_path = (string)parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
    $on_clean_url = strpos($req_path, '/halaman/') !== false;
    // /halaman/1, halaman di luar jangkauan, atau ?halaman=N mentah -> arahkan ke URL bersih yang benar
    if ($page < 2 || $page > $total_pages || !$on_clean_url) {
        $fix = min(max($page, 1), $total_pages);
        header('Location: ' . blog_path($blog_base_path, $scope, $fix), true, $page > $total_pages ? 302 : 301);
        exit;
    }
}
$page_idx = array_slice($matches, ($page - 1) * $per_page, $per_page);

// ===== SEO halaman daftar jurnal: title, deskripsi, canonical, dan data terstruktur (Blog + daftar artikel) =====
$blog_url  = $blog_base_url;
$blog_desc = 'Kumpulan tulisan, catatan, tutorial, dan eksperimen coding dari Iwa Frihantara. Baca jurnal terbaru dan temukan artikel menarik lainnya.';
$ld_posts = [];
foreach ($page_idx as $i) {
    $p = $all_posts[$i];
    $item = [
        '@type'         => 'BlogPosting',
        'headline'      => mb_substr((string)$p['title'], 0, 110),
        'url'           => seo_post_url($p['slug']),
        'datePublished' => date('c', strtotime($p['published_at'] ?: $p['created_at'])),
    ];
    $im = seo_abs_image($p['featured_image'] ?? '');
    if ($im) $item['image'] = $im;
    $ld_posts[] = $item;
}
$ld_blog = [
    '@context'    => 'https://schema.org',
    '@type'       => 'Blog',
    'name'        => 'Journal - Iwa Frihantara',
    'url'         => $blog_url,
    'description' => $blog_desc,
    'inLanguage'  => 'id-ID',
    'blogPost'    => $ld_posts,
];
$page_title = 'Journal';
$noindex    = false;
if ($init_cat !== 'all') {
    $page_title = 'Journal: ' . $categories[$init_cat];
    $blog_desc  = 'Kumpulan artikel kategori ' . $categories[$init_cat] . ' dari Iwa Frihantara.';
} elseif ($init_q !== '') {
    $page_title = 'Journal: Cari ' . $init_q;
    $noindex    = true;   // halaman hasil cari tidak perlu masuk indeks Google
}
if ($page > 1) {
    $page_title .= ' (Hal. ' . $page . ')';
    $blog_desc  .= ' Halaman ' . $page . '.';
}
$page_url = blog_path($blog_base_url, $scope, $page);
// Judul tab: halaman utama Journal = "Journal - Iwa Frihantara" (pakai tanda hubung, sama seperti Profile).
// Kategori & hasil cari dipakai apa adanya, tanpa "Iwa Frihantara".
// seo_page_title() tidak dipakai di sini karena akhirannya memakai "|".
$blog_is_plain   = ($init_cat !== 'all' || $init_q !== '');
$blog_full_title = $blog_is_plain ? $page_title : $page_title . ' - Iwa Frihantara';
$blog_tags = [
    'title'       => $blog_full_title,
    'description' => $blog_desc,
    'url'         => $page_url,
    'type'        => 'website',
    'json_ld'     => [$ld_blog],
];
$blog_cover = $all_posts ? seo_abs_image($all_posts[0]['featured_image'] ?? '') : '';
if ($blog_cover) $blog_tags['image'] = $blog_cover;

ob_start();
include '../includes/header.php';
$html = ob_get_clean();
// Halaman ini bisa diakses dari /blog/kategori/x, /blog/cari/x, /blog/halaman/2, dst (lebih dalam 1-3 level):
// <base> menjaga semua link relatif (menu, gambar, artikel) tetap mengarah ke folder /blog/
$extra_head = '<base href="' . htmlspecialchars($blog_base_path) . '">';
if ($noindex) $extra_head .= '<meta name="robots" content="noindex,follow">';
if ($page > 1)            $extra_head .= '<link rel="prev" href="' . htmlspecialchars(blog_path($blog_base_url, $scope, $page - 1)) . '">';
if ($page < $total_pages) $extra_head .= '<link rel="next" href="' . htmlspecialchars(blog_path($blog_base_url, $scope, $page + 1)) . '">';
$html = preg_replace_callback('/<head([^>]*)>/i', function ($m) use ($extra_head) {
    return '<head' . $m[1] . '>' . $extra_head;
}, $html, 1);
$blog_out = seo_inject($html, seo_tags($blog_tags));
// Pastikan <title> persis seperti yang diinginkan, apa pun akhiran yang ditambahkan seo.php
$blog_out = preg_replace_callback('/<title>.*?<\/title>/is', function () use ($blog_full_title) {
    return '<title>' . htmlspecialchars($blog_full_title) . '</title>';
}, $blog_out, 1);
echo $blog_out;
?>

<style>
    /* ==========================================================================
       BLOG/JOURNAL PAGE — EDITORIAL BRUTALIST PRO
       ========================================================================== */

    a.filter-btn { display: inline-block; text-decoration: none; line-height: normal; }

    :root {
        /* Fallbacks variables */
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
    @keyframes fadeIn { from { opacity: 0; } to { opacity: 1; } }
    @keyframes marquee { 0% { transform: translateX(0); } 100% { transform: translateX(-50%); } }

    /* ==========================================================================
       HERO SECTION
       ========================================================================== */
    .blog-hero {
        position: relative;
        padding: 120px 5% 80px;
        border-bottom: 2px solid var(--border-dark);
        background-color: var(--surface-color);
        overflow: hidden;
        text-align: center;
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

    .blog-hero-content {
        position: relative;
        z-index: 2;
        max-width: 1000px;
        margin: 0 auto;
    }

    .blog-label {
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

    .blog-title-wrapper {
        overflow: hidden;
        margin-bottom: 20px;
    }

    .blog-title {
        font-family: var(--font-heading);
        font-size: clamp(60px, 15vw, 180px);
        font-weight: 900;
        line-height: 0.85;
        letter-spacing: -0.04em;
        color: var(--text-main);
        margin: 0;
        text-transform: uppercase;
        cursor: crosshair;
        transform: translateY(100%);
        animation: slideUp 1s cubic-bezier(0.16, 1, 0.3, 1) forwards;
        animation-delay: 0.3s;
        transition: 0.5s;
    }

    .blog-title:hover {
        color: transparent;
        -webkit-text-stroke: 2px var(--border-dark);
        text-shadow: 10px 10px 0px rgba(0,0,0,0.05);
    }

    .blog-title .accent {
        color: var(--accent-color);
        -webkit-text-stroke: 0;
    }

    .blog-subtitle {
        font-family: var(--font-body);
        font-size: clamp(16px, 2vw, 22px);
        color: var(--text-muted);
        line-height: 1.6;
        max-width: 600px;
        margin: 30px auto 0;
        opacity: 0;
        animation: fadeUp 1s forwards;
        animation-delay: 0.5s;
    }

    /* ==========================================================================
       MARQUEE SEPARATOR
       ========================================================================== */
    .marquee-container { width: 100%; overflow: hidden; background: var(--text-main); color: var(--surface-color); padding: 20px 0; border-bottom: 2px solid var(--border-dark); }
    .marquee-content { display: flex; white-space: nowrap; animation: marquee 20s linear infinite; font-family: var(--font-body); font-weight: 700; text-transform: uppercase; font-size: 16px; letter-spacing: 2px; }
    .marquee-content span { margin: 0 40px; display: flex; align-items: center; }
    .marquee-content span.dot { font-size: 10px; color: var(--accent-color); }

    /* ==========================================================================
       BLOG LIST
       ========================================================================== */
    .blog-list-section {
        padding: 60px 5% 100px;
        background: var(--surface-color);
    }

    /* Bar info di atas daftar */
    .list-meta {
        display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;
        padding-bottom: 20px;
        font-family: var(--font-body); font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 2px;
    }
    .list-meta b { background: var(--border-dark); color: var(--surface-color); padding: 8px 16px; font-weight: 700; }
    .list-meta span { color: var(--text-muted); }

    .blog-list {
        border-top: 2px solid var(--border-dark);
        animation: fadeIn 0.45s ease;
    }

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

    /* Sama persis dengan artikel di halaman home: efek :hover juga aktif saat disentuh di HP */
    .blog-item { -webkit-tap-highlight-color: transparent; }
    .blog-item:hover, .blog-item:active {
        border-bottom-color: var(--border-dark);
        background: #fafafa;
    }
    .blog-item:hover .blog-item-title, .blog-item:active .blog-item-title { padding-left: 15px; }
    .blog-item:hover .blog-arrow, .blog-item:active .blog-arrow { opacity: 1; transform: translateX(0); }
    .blog-item:hover .blog-img, .blog-item:active .blog-img { filter: grayscale(0%); transform: scale(1.05); }
    .blog-item:hover .blog-cat, .blog-item:active .blog-cat { background: var(--border-dark); color: var(--surface-color); }

    /* ==========================================================================
       FILTER KATEGORI
       ========================================================================== */
    /* Kategori: satu baris, geser kiri-kanan biasa (scroll native, tanpa snap) */
    .filter-bar {
        display: flex;
        flex-wrap: nowrap;
        gap: 12px;
        overflow-x: auto;
        overflow-y: hidden;
        -webkit-overflow-scrolling: touch;
        scrollbar-width: none;
        padding: 4px 8px 32px 2px;
    }
    .filter-bar::-webkit-scrollbar { display: none; }
    /* Layar besar (mouse): tombol panah + drag untuk menggeser kategori. HP/tablet sentuh tidak terpengaruh. */
    .filter-wrap { position: relative; }
    .filter-arrow { display: none; }
    @media (hover: hover) and (pointer: fine) {
        .filter-bar { cursor: grab; }
        .filter-bar.dragging { cursor: grabbing; user-select: none; -webkit-user-select: none; }
        .filter-arrow {
            position: absolute;
            top: 4px;
            bottom: 32px;
            width: 40px;
            z-index: 2;
            align-items: center;
            justify-content: center;
            padding: 0;
            color: var(--text-main);
            background: var(--surface-color);
            border: 2px solid var(--border-dark);
            box-shadow: 3px 3px 0 var(--border-dark);
            cursor: pointer;
            transition: transform 0.12s ease-out, box-shadow 0.12s ease-out, color 0.2s ease;
        }
        .filter-arrow svg { width: 16px; height: 16px; display: block; }
        .filter-arrow.prev { left: 0; }
        .filter-arrow.next { right: 0; }
        .filter-arrow:hover { color: var(--accent-color); }
        .filter-arrow:active { transform: translate(3px, 3px); box-shadow: 0 0 0 var(--border-dark); }
        .filter-wrap.can-prev .filter-arrow.prev,
        .filter-wrap.can-next .filter-arrow.next { display: flex; }
    }


    .filter-btn {
        flex: 0 0 auto;
        font-family: var(--font-body);
        font-size: 12px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 2px;
        text-decoration: none;
        color: var(--text-main);
        background: var(--surface-color);
        border: 2px solid var(--border-dark);
        padding: 10px 18px;
        cursor: pointer;
        box-shadow: 3px 3px 0 var(--border-dark);
        transition: transform 0.12s ease-out, box-shadow 0.12s ease-out, color 0.2s ease;
        white-space: nowrap;
        -webkit-tap-highlight-color: transparent;
    }

    @media (hover: hover) and (pointer: fine) {
        .filter-btn:hover { color: var(--accent-color); }
        .filter-btn.active:hover { color: var(--surface-color); }
    }

    /* Efek tekan: tombol amblas ke bayangannya selama ditahan, lalu balik */
    .filter-btn:active { transform: translate(3px, 3px); box-shadow: 0 0 0 var(--border-dark); }
    .filter-btn.active:active { box-shadow: 0 0 0 var(--accent-color); }

    .filter-btn.active {
        background: var(--border-dark);
        color: var(--surface-color);
        box-shadow: 3px 3px 0 var(--accent-color);
    }

    /* ==========================================================================
       PAGINATION: Sebelumnya / Berikutnya (satu halaman = satu URL)
       ========================================================================== */
    .pager {
        display: grid;
        grid-template-columns: 1fr auto 1fr;
        grid-template-areas: "prev info next";
        align-items: center;
        gap: 20px;
        margin-top: 60px;
        padding-right: 6px;   /* ruang untuk bayangan tombol */
    }
    .pager-prev { grid-area: prev; justify-self: start; }
    .pager-next { grid-area: next; justify-self: end; }
    .pager-info {
        grid-area: info;
        font-family: var(--font-body); font-size: 12px; font-weight: 700;
        text-transform: uppercase; letter-spacing: 2px; color: var(--text-muted);
        text-align: center; white-space: nowrap;
    }
    .pager-info label { cursor: pointer; }
    .pager-select { position: relative; display: inline-block; margin: 0 4px; vertical-align: middle; }
    .pager-select select {
        -webkit-appearance: none; appearance: none;
        background: var(--border-dark); color: var(--surface-color);
        border: 0; border-radius: 0; outline: 0;
        font-family: var(--font-body); font-size: 16px; font-weight: 700; letter-spacing: 1px;   /* 16px: iOS tidak zoom */
        padding: 7px 28px 7px 14px; cursor: pointer; text-align: left;
    }
    .pager-select select:focus-visible { outline: 2px solid var(--accent-color); outline-offset: 2px; }
    .pager-select::after {
        content: '\25BE'; position: absolute; right: 9px; top: 50%; transform: translateY(-50%);
        color: var(--surface-color); font-size: 13px; pointer-events: none;
    }

    .pager-btn {
        display: inline-flex; align-items: center; justify-content: center; gap: 12px;
        font-family: var(--font-body); font-size: 14px; font-weight: 700;
        text-transform: uppercase; letter-spacing: 2px; text-decoration: none; line-height: normal;
        color: var(--text-main);
        background: var(--surface-color);
        border: 2px solid var(--border-dark);
        padding: 15px 28px;
        cursor: pointer;
        box-shadow: 6px 6px 0 var(--border-dark);
        transition: transform 0.12s ease-out, box-shadow 0.12s ease-out, color 0.2s ease;
        white-space: nowrap;
        -webkit-tap-highlight-color: transparent;
    }
    .pager-btn .pager-arrow { display: inline-block; }

    /* Hover hanya untuk perangkat bermouse. Di iPhone, efek hover bikin tap pertama cuma "hover" dan baru tap kedua pindah */
    @media (hover: hover) and (pointer: fine) {
        a.pager-btn:hover { color: var(--accent-color); }
    }
    a.pager-btn:active { transform: translate(4px, 4px); box-shadow: 2px 2px 0 var(--border-dark); }

    .pager-btn.is-disabled {
        color: #b5b5b5; background: #fafafa;
        border-color: var(--border-color); box-shadow: 6px 6px 0 var(--border-color);
        cursor: not-allowed;
    }

    @media (max-width: 767px) {
        .pager {
            grid-template-columns: 1fr 1fr;
            grid-template-areas: "info info" "prev next";
            gap: 18px 16px;
            margin-top: 44px;
        }
        .pager-btn { width: 100%; padding: 16px 10px; font-size: 13px; letter-spacing: 1px; gap: 8px; box-shadow: 5px 5px 0 var(--border-dark); }
        .pager-btn.is-disabled { box-shadow: 5px 5px 0 var(--border-color); }
    }

    /* ==========================================================================
       ARTIKEL TERAKHIR DIBACA (kilatan sebentar setelah kembali dari read.php)
       ========================================================================== */
    /* Highlight dibuat di lapisan sendiri (::before / ::after) supaya tidak tertutup thumbnail di layar lebar.
       Hanya mengubah warna & opacity (bukan gerakan), jadi tetap jalan walau "kurangi gerakan" aktif. */
    @keyframes justReadBg {
        0%   { background: #ffd9cc; }
        30%  { background: #fff1ed; }
        50%  { background: #ffd9cc; }
        100% { background: transparent; }
    }
    @keyframes justReadMark { 0%, 70% { opacity: 1; } 100% { opacity: 0; } }
    .blog-item.just-read { animation: justReadBg 3.6s ease-out; }
    .blog-item.just-read::before {
        content: ''; position: absolute; left: -16px; top: 12px; bottom: 12px; width: 6px;
        background: var(--accent-color); pointer-events: none; z-index: 3;
        animation: justReadMark 3.6s ease-out forwards;
    }
    .blog-item.just-read::after {
        content: 'Terakhir dibaca'; position: absolute; top: 8px; right: 0; z-index: 3;
        font-family: var(--font-body); font-size: 10px; font-weight: 700;
        text-transform: uppercase; letter-spacing: 2px;
        background: var(--border-dark); color: var(--surface-color);
        padding: 5px 10px; pointer-events: none;
        animation: justReadMark 3.6s ease-out forwards;
    }

    /* ==========================================================================
       CARI ARTIKEL + SUGGEST (judul + cover)
       ========================================================================== */
    .search-toggle { display: inline-flex; align-items: center; gap: 10px; }
    .search-toggle svg { width: 14px; height: 14px; flex-shrink: 0; }
    .search-toggle[aria-expanded="true"] {
        background: var(--border-dark); color: var(--surface-color);
        box-shadow: 3px 3px 0 var(--accent-color);
    }

    .search-panel { display: none; position: relative; margin: 0 6px 32px 0; }
    .search-panel.open { display: block; animation: fadeUp 0.4s cubic-bezier(0.16, 1, 0.3, 1); }

    .search-box {
        display: flex; align-items: stretch;
        background: var(--surface-color);
        border: 2px solid var(--border-dark);
        box-shadow: 6px 6px 0 var(--border-dark);
        transition: box-shadow 0.25s ease;
    }
    .search-box:focus-within { box-shadow: 6px 6px 0 var(--accent-color); }

    .search-input {
        flex: 1; min-width: 0;
        border: 0; outline: 0; background: transparent; border-radius: 0;
        font-family: var(--font-body); font-size: 16px; font-weight: 700; letter-spacing: 1px;
        color: var(--text-main);
        padding: 16px 18px;
        -webkit-appearance: none; appearance: none;
    }
    .search-input::placeholder { color: var(--text-muted); font-weight: 400; }

    .search-clear {
        border: 0; border-left: 2px solid var(--border-dark); border-radius: 0;
        background: var(--surface-color); color: var(--text-main);
        font-family: var(--font-body); font-size: 12px; font-weight: 700;
        text-transform: uppercase; letter-spacing: 2px;
        padding: 0 18px; cursor: pointer; transition: 0.25s ease;
    }
    @media (hover: hover) and (pointer: fine) {
        .search-clear:hover { background: var(--border-dark); color: var(--surface-color); }
    }

    .search-suggest {
        position: absolute; left: 0; right: 0; top: calc(100% + 14px); z-index: 60;
        background: var(--surface-color);
        border: 2px solid var(--border-dark);
        box-shadow: 6px 6px 0 var(--border-dark);
        max-height: min(70vh, 560px); overflow-y: auto;
        -webkit-overflow-scrolling: touch;
    }
    .search-suggest[hidden] { display: none; }

    .sg-item {
        display: grid; grid-template-columns: 84px 1fr; gap: 16px; align-items: center;
        padding: 12px 14px;
        text-decoration: none; color: var(--text-main);
        border-bottom: 1px solid var(--border-color);
        border-left: 4px solid transparent;
        transition: background 0.2s ease, border-color 0.2s ease;
    }
    .sg-item.active { background: #fafafa; border-left-color: var(--accent-color); }
    @media (hover: hover) and (pointer: fine) {
        .sg-item:hover { background: #fafafa; border-left-color: var(--accent-color); }
    }

    .sg-thumb { width: 84px; height: 60px; border: 2px solid var(--border-dark); overflow: hidden; background: var(--border-color); }
    .sg-thumb img {
        display: block; width: 100%; height: 100%; object-fit: cover;
        filter: grayscale(100%); transition: 0.4s ease;
    }
    .sg-item.active .sg-thumb img { filter: grayscale(0%); transform: scale(1.06); }
    @media (hover: hover) and (pointer: fine) {
        .sg-item:hover .sg-thumb img { filter: grayscale(0%); transform: scale(1.06); }
    }

    .sg-text { min-width: 0; }
    .sg-cat {
        display: block; margin-bottom: 4px;
        font-family: var(--font-body); font-size: 11px; font-weight: 700;
        letter-spacing: 1px; text-transform: uppercase; color: var(--text-muted);
    }
    .sg-title {
        display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden;
        font-family: var(--font-heading); font-size: clamp(16px, 2.4vw, 20px);
        font-weight: 800; line-height: 1.2; letter-spacing: -0.3px;
        overflow-wrap: break-word;
    }
    .sg-title mark { background: var(--accent-color); color: var(--surface-color); padding: 0 2px; }

    .sg-more {
        display: block; width: 100%;
        border: 0; border-radius: 0; background: var(--border-dark); color: var(--surface-color);
        font-family: var(--font-body); font-size: 12px; font-weight: 700;
        text-transform: uppercase; letter-spacing: 2px;
        padding: 16px; cursor: pointer; text-align: center;
    }
    .sg-more.active { background: var(--accent-color); }
    @media (hover: hover) and (pointer: fine) {
        .sg-more:hover { background: var(--accent-color); }
    }

    .sg-empty {
        padding: 22px 18px;
        font-family: var(--font-body); font-size: 12px; font-weight: 700;
        text-transform: uppercase; letter-spacing: 2px; color: var(--text-muted);
    }

    @media (max-width: 767px) {
        .sg-item { grid-template-columns: 72px 1fr; gap: 12px; padding: 10px 10px; }
        .sg-thumb { width: 72px; height: 54px; }
        .search-clear { padding: 0 14px; }
    }

    /* Info hasil pencarian + kosong */
    .result-info {
        display: flex; flex-wrap: wrap; align-items: center; gap: 12px 18px;
        padding: 0 0 24px;
        font-family: var(--font-body); font-size: 12px; font-weight: 700;
        text-transform: uppercase; letter-spacing: 2px; color: var(--text-main);
    }
    .result-clear {
        display: inline-block; text-decoration: none;
        font-family: var(--font-body); font-size: 12px; font-weight: 700;
        text-transform: uppercase; letter-spacing: 2px;
        background: none; border: 0; border-bottom: 2px solid var(--accent-color);
        color: var(--text-muted); padding: 0 0 2px; cursor: pointer; transition: 0.3s;
    }
    @media (hover: hover) and (pointer: fine) {
        .result-clear:hover { color: var(--accent-color); }
    }

    .no-result {
        padding: 50px 0; text-align: center;
        font-family: var(--font-body); font-size: 14px; color: var(--text-muted);
        border-bottom: 1px solid var(--border-color);
    }

    @media (prefers-reduced-motion: reduce) {
        .search-panel.open, .blog-list { animation: none; }
    }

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
</style>

<main>
    <section class="blog-hero">
        <div class="hero-bg-pattern"></div>

        <div class="blog-hero-content">
            <div class="blog-label">Archive & Thoughts</div>

            <div class="blog-title-wrapper">
                <h1 class="blog-title">
                    Journal<span class="accent">.</span>
                </h1>
            </div>

            <p class="blog-subtitle">
                Kumpulan tulisan, eksperimen coding, tutorial, dan berbagai hal menarik yang saya temukan di sepanjang perjalanan.
            </p>
        </div>
    </section>

    <div class="marquee-container">
        <div class="marquee-content">
            <span>Thoughts</span> <span class="dot">✦</span>
            <span>Observations</span> <span class="dot">✦</span>
            <span>Tutorials</span> <span class="dot">✦</span>
            <span>Code</span> <span class="dot">✦</span>
            <span>Design</span> <span class="dot">✦</span>
            <span>Thoughts</span> <span class="dot">✦</span>
            <span>Observations</span> <span class="dot">✦</span>
            <span>Tutorials</span> <span class="dot">✦</span>
            <span>Code</span> <span class="dot">✦</span>
            <span>Design</span> <span class="dot">✦</span>
        </div>
    </div>

    <section class="blog-list-section">
        <div class="list-meta" id="list-top">
            <b>Arsip Jurnal</b>
            <?php if (count($all_posts) > 0): ?>
                <button type="button" class="filter-btn search-toggle" id="search-toggle" aria-expanded="false" aria-controls="search-panel">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="square" aria-hidden="true"><circle cx="10" cy="10" r="7"/><line x1="15.5" y1="15.5" x2="22" y2="22"/></svg>
                    Cari Artikel
                </button>
            <?php endif; ?>
        </div>

        <?php if (count($all_posts) > 0): ?>
            <div class="search-panel" id="search-panel">
                <div class="search-box">
                    <input type="text" class="search-input" id="search-input" placeholder="Cari di sini..."
                           autocomplete="off" autocapitalize="off" spellcheck="false" enterkeyhint="search"
                           role="combobox" aria-expanded="false" aria-controls="search-suggest" aria-autocomplete="list" aria-label="Cari artikel atau penulis">
                    <button type="button" class="search-clear" id="search-clear">Hapus</button>
                </div>
                <div class="search-suggest" id="search-suggest" role="listbox" hidden></div>
            </div>
        <?php endif; ?>

        <?php if (count($categories) > 0): ?>
            <div class="filter-wrap">
                <button type="button" class="filter-arrow prev" aria-label="Geser kategori ke kiri"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="square" aria-hidden="true"><path d="M15 4 7 12l8 8"/></svg></button>
                <button type="button" class="filter-arrow next" aria-label="Geser kategori ke kanan"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="square" aria-hidden="true"><path d="m9 4 8 8-8 8"/></svg></button>
                <div class="filter-bar" id="filter-bar" role="group" aria-label="Filter kategori">
                    <a href="<?= htmlspecialchars($blog_base_path) ?>" class="filter-btn<?= $init_cat === 'all' ? ' active' : '' ?>" data-all<?= $init_cat === 'all' ? ' aria-current="page"' : '' ?>>Semua</a>
                    <?php foreach ($categories as $key => $label): ?>
                        <a href="<?= htmlspecialchars($blog_base_path . 'kategori/' . rawurlencode($cat_slugs[$key])) ?>" class="filter-btn<?= $init_cat === $key ? ' active' : '' ?>"<?= $init_cat === $key ? ' aria-current="page"' : '' ?>><?= htmlspecialchars($label) ?></a>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($init_q !== ''): ?>
            <div class="result-info" id="result-info">
                <span>Hasil untuk “<?= htmlspecialchars($init_q) ?>” · <?= (int)$total_items ?> artikel</span>
                <a class="result-clear" id="result-clear" href="<?= htmlspecialchars($blog_base_path) ?>">Hapus pencarian &times;</a>
            </div>
        <?php endif; ?>

        <div class="blog-list" id="journal-list">
            <?php if (count($page_idx) > 0): ?>
                <?php foreach ($page_idx as $i): ?>
                    <?php
                        $post    = $all_posts[$i];
                        $cat     = trim((string)($post['category'] ?? ''));
                        $img_src = $search_data[$i]['i'];
                    ?>
                    <a href="<?= htmlspecialchars($post['slug']) ?>" class="blog-item" data-slug="<?= htmlspecialchars($post['slug']) ?>">

                        <!-- Thumbnail -->
                        <div class="blog-img-wrapper">
                            <img src="<?= htmlspecialchars($img_src) ?>" class="blog-img" alt="<?= htmlspecialchars($post['title']) ?>" loading="lazy" decoding="async">
                        </div>

                        <div class="blog-body">
                        <!-- Tanggal & kategori -->
                        <div class="blog-meta">
                            <div class="blog-date"><?= date('d M Y', strtotime($post['created_at'])) ?></div>
                            <?php if ($cat !== ''): ?><span class="blog-cat"><?= htmlspecialchars($cat) ?></span><?php endif; ?>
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
                        <h2 class="blog-item-title"><?= htmlspecialchars($post['title']) ?></h2>
                        </div>

                        <!-- Arrow -->
                        <div class="blog-arrow">&rarr;</div>
                    </a>
                <?php endforeach; ?>
            <?php elseif (count($all_posts) === 0): ?>
                <p style="color: var(--text-muted); font-style: italic; padding: 40px 0; text-align: center; font-family: var(--font-body);">Belum ada jurnal yang ditulis.</p>
            <?php endif; ?>
        </div>

        <?php if (count($all_posts) > 0 && $total_items === 0): ?>
            <p class="no-result">Tidak ada artikel yang cocok dengan pencarianmu.</p>
        <?php endif; ?>

        <?php if ($total_pages > 1): ?>
            <nav class="pager" id="pager" aria-label="Halaman jurnal">
                <?php if ($page > 1): ?>
                    <a class="pager-btn pager-prev" rel="prev" href="<?= htmlspecialchars(blog_path($blog_base_path, $scope, $page - 1)) ?>"><span class="pager-arrow" aria-hidden="true">&larr;</span> Sebelumnya</a>
                <?php else: ?>
                    <span class="pager-btn pager-prev is-disabled" aria-disabled="true"><span class="pager-arrow" aria-hidden="true">&larr;</span> Sebelumnya</span>
                <?php endif; ?>

                <div class="pager-info">
                    <label for="pager-jump">Halaman</label>
                    <span class="pager-select">
                        <select id="pager-jump" autocomplete="off" aria-label="Loncat ke halaman">
                            <?php for ($n = 1; $n <= $total_pages; $n++): ?>
                                <option value="<?= htmlspecialchars(blog_path($blog_base_path, $scope, $n)) ?>"<?= $n === $page ? ' selected' : '' ?>><?= $n ?></option>
                            <?php endfor; ?>
                        </select>
                    </span>
                    / <?= (int)$total_pages ?>
                </div>

                <?php if ($page < $total_pages): ?>
                    <a class="pager-btn pager-next" rel="next" href="<?= htmlspecialchars(blog_path($blog_base_path, $scope, $page + 1)) ?>">Berikutnya <span class="pager-arrow" aria-hidden="true">&rarr;</span></a>
                <?php else: ?>
                    <span class="pager-btn pager-next is-disabled" aria-disabled="true">Berikutnya <span class="pager-arrow" aria-hidden="true">&rarr;</span></span>
                <?php endif; ?>
            </nav>
        <?php endif; ?>
    </section>
</main>

<script>
// Daftar jurnal: tiap halaman punya URL bersih sendiri (dirender server).
// JS di sini cuma untuk: (1) cari artikel + suggest, (2) ingat artikel terakhir dibaca.
// Saat pembaca kembali dari halaman artikel (tombol Kembali / tombol back browser), mereka dikembalikan
// ke halaman daftar tempat artikel itu berada, lalu digulir ke artikelnya dan disorot sebentar.
(function () {
    var list = document.getElementById('journal-list');
    if (!list) return;

    var DATA     = <?= $search_json ?>;
    var BASE     = <?= json_encode($blog_base_path) ?>;
    var INIT_CAT = <?= json_encode($init_cat, JSON_UNESCAPED_UNICODE) ?>;
    var INIT_Q   = <?= json_encode($init_q, JSON_UNESCAPED_UNICODE) ?>;
    var CATSLUG  = <?= json_encode($cat_slugs, JSON_UNESCAPED_UNICODE) ?>;
    var PER_PAGE = <?= (int)$per_page ?>;
    var STORE_KEY  = 'frihantara_blog_state';
    var RETURN_KEY = 'frihantara_blog_return';
    var SCROLL_KEY = 'frihantara_blog_scroll';   // habis pindah halaman / kategori / cari: mulai dari atas daftar
    var HOP_KEY    = 'frihantara_blog_hop';      // penjaga supaya redirect balik tidak berulang

    function $(id) { return document.getElementById(id); }

    var items       = Array.prototype.slice.call(list.querySelectorAll('.blog-item'));
    var lastSlug    = null;    // artikel yang barusan diklik
    var redirecting = false;

    // ---------- Helper ----------
    function ssGet(k) { try { return sessionStorage.getItem(k); } catch (e) { return null; } }
    function ssSet(k, v) { try { sessionStorage.setItem(k, v); } catch (e) {} }
    function ssDel(k) { try { sessionStorage.removeItem(k); } catch (e) {} }

    function words(q) { return String(q || '').toLowerCase().trim().split(/\s+/).filter(Boolean); }
    function hasAll(text, ws) {
        for (var i = 0; i < ws.length; i++) if (text.indexOf(ws[i]) === -1) return false;
        return true;
    }
    function slugify(s) {
        return String(s || '').toLowerCase().trim().replace(/[^\p{L}\p{N}]+/gu, '-').replace(/^-+|-+$/g, '');
    }
    function norm(p) {
        p = String(p || '');
        try { p = decodeURI(p); } catch (e) {}
        return p.replace(/\/+$/, '');
    }

    DATA.forEach(function (e) {
        e._t = String(e.t).toLowerCase();
        e._h = (e.t + ' ' + e.c + ' ' + (e.x || '') + ' ' + (e.g || '') + ' ' + (e.a || '')).toLowerCase();
    });

    // ---------- URL bersih (harus sama dengan blog_path() di PHP) ----------
    function pathFor(cat, q, page) {
        var scope = '';
        var qs = q ? slugify(q) : '';
        if (qs) scope = 'cari/' + encodeURIComponent(qs);
        else if (cat !== 'all' && CATSLUG[cat]) scope = 'kategori/' + encodeURIComponent(CATSLUG[cat]);
        if (scope === '') return page > 1 ? BASE + 'halaman/' + page : BASE;
        return BASE + scope + (page > 1 ? '/halaman/' + page : '');
    }

    // Halaman mana yang memuat artikel ini, dalam konteks (kategori / kata kunci) tertentu?
    function destFor(s) {
        if (!s.slug) return s.path || null;
        function pos(cat, ws) {
            var n = 0;
            for (var i = 0; i < DATA.length; i++) {
                var e = DATA[i];
                if (cat !== 'all' && String(e.c).toLowerCase() !== cat) continue;
                if (ws.length && !hasAll(e._h, ws)) continue;
                if (e.s === s.slug) return n;
                n++;
            }
            return -1;
        }
        var cat = s.cat || 'all', q = s.q || '';
        var idx = pos(cat, words(q));
        if (idx < 0) { cat = 'all'; q = ''; idx = pos('all', []); }   // misal pindah artikel lewat Sebelumnya/Berikutnya
        if (idx < 0) return s.path || null;
        return pathFor(cat, q, Math.floor(idx / PER_PAGE) + 1);
    }

    // ---------- Simpan / baca state ----------
    function readState() {
        try { return JSON.parse(sessionStorage.getItem(STORE_KEY)) || null; } catch (e) { return null; }
    }
    function save() {
        if (redirecting) return;
        try {
            var s = readState() || {};
            s.cat  = INIT_CAT;
            s.q    = INIT_Q;
            s.path = location.pathname;
            s.y    = Math.round(window.pageYOffset || 0);
            s.slug = lastSlug;
            sessionStorage.setItem(STORE_KEY, JSON.stringify(s));
        } catch (e) {}
    }

    // ---------- Gulir ----------
    function jump(top) {
        try { window.scrollTo({ top: top, left: 0, behavior: 'instant' }); }
        catch (e) { window.scrollTo(0, top); }
    }
    function targetTop(el) { return el.getBoundingClientRect().top + window.pageYOffset - 100; }

    // Browser kadang memulihkan posisi gulir sendiri belakangan; tempatkan ulang beberapa kali
    // selama pembaca belum menggulir/mengklik.
    function settle(place) {
        place();
        var moved = false;
        ['wheel', 'touchstart', 'keydown', 'mousedown'].forEach(function (ev) {
            window.addEventListener(ev, function () { moved = true; }, { passive: true, once: true });
        });
        function fix() { if (!moved) place(); }
        requestAnimationFrame(fix);
        setTimeout(fix, 150);
        setTimeout(fix, 450);
        if (document.readyState === 'complete') setTimeout(fix, 0);
        else window.addEventListener('load', fix);
    }

    function itemBySlug(slug) {
        for (var i = 0; i < items.length; i++) {
            if (items[i].getAttribute('data-slug') === slug) return items[i];
        }
        return null;
    }

    function highlight(target) {
        target.classList.remove('just-read');
        void target.offsetWidth;
        target.classList.add('just-read');
        setTimeout(function () { target.classList.remove('just-read'); }, 3800);
    }

    // Gulir ke artikel terakhir dibaca (atau posisi gulir terakhir di halaman yang sama) + sorot
    function locate(s) {
        var target = s.slug ? itemBySlug(s.slug) : null;
        var samePage = s.path && norm(s.path) === norm(location.pathname);
        if (!target && !(samePage && typeof s.y === 'number')) return;
        try { history.scrollRestoration = 'manual'; } catch (e) {}
        settle(function () {
            if (target) jump(targetTop(target)); else jump(s.y);
        });
        if (target) setTimeout(function () { highlight(target); }, 120);
    }

    function markScroll() { ssSet(SCROLL_KEY, String(Date.now())); }
    // Ganti kategori: posisi gulir tetap di tempat (tidak loncat ke daftar artikel)
    var KEEP_KEY = 'frihantara_blog_keepy';
    function markKeep() { ssSet(KEEP_KEY, JSON.stringify({ t: Date.now(), y: Math.round(window.pageYOffset || 0) })); }

    // ---------- Saat halaman dibuka ----------
    function consumeReturn() {
        var ts = parseInt(ssGet(RETURN_KEY) || '0', 10);
        var viaBtn = ts > 0 && (Date.now() - ts) < 60000;
        ssDel(RETURN_KEY);
        var navType = '';
        try {
            var nav = performance.getEntriesByType('navigation')[0];
            navType = nav ? nav.type : '';
        } catch (e) {}
        return { btn: viaBtn, back: navType === 'back_forward' };
    }

    var ret = consumeReturn();
    var hop = ssGet(HOP_KEY) === '1';
    ssDel(HOP_KEY);
    var scrollTs = parseInt(ssGet(SCROLL_KEY) || '0', 10);
    ssDel(SCROLL_KEY);
    var keep = null;
    try { keep = JSON.parse(ssGet(KEEP_KEY) || 'null'); } catch (e) {}
    ssDel(KEEP_KEY);
    var saved = (ret.btn || ret.back) ? readState() : null;

    // Kembali lewat tombol "Kembali" di artikel (link ke /blog/): arahkan ke halaman daftar tempat artikel tadi berada
    if (saved && ret.btn && !ret.back && !hop) {
        var dest = destFor(saved);
        if (dest && norm(dest) !== norm(location.pathname)) {
            redirecting = true;
            ssSet(RETURN_KEY, String(Date.now()));
            ssSet(HOP_KEY, '1');
            location.replace(dest);
        }
    }

    if (!redirecting) {
        if (saved) {
            locate(saved);
        } else if (keep && typeof keep.y === 'number' && (Date.now() - keep.t) < 15000) {
            settle(function () { jump(keep.y); });
        } else if (scrollTs > 0 && (Date.now() - scrollTs) < 15000) {
            var topEl = $('list-top');
            if (topEl) settle(function () { jump(targetTop(topEl)); });
        }

        // Kembali lewat bfcache (halaman dipulihkan apa adanya): sorot lagi artikel terakhir dibaca
        window.addEventListener('pageshow', function (e) {
            if (!e.persisted) return;
            ssDel(RETURN_KEY);
            var s = readState();
            if (s) locate(s);
            lastSlug = null;
        });

        // Simpan state tiap kali halaman ditinggalkan
        window.addEventListener('pagehide', save);
        document.addEventListener('visibilitychange', function () {
            if (document.visibilityState === 'hidden') save();
        });

        // Klik artikel: catat dulu artikel mana yang dibuka
        list.addEventListener('click', function (e) {
            var a = e.target.closest ? e.target.closest('.blog-item') : null;
            if (!a) return;
            lastSlug = a.getAttribute('data-slug');
            try { sessionStorage.removeItem('frihantara_origin'); } catch (e) {}
            save();
        });

        // Dropdown loncat halaman: pilih angka -> buka URL halaman itu
        var jump = $('pager-jump');
        if (jump) {
            jump.addEventListener('change', function () {
                markScroll();
                location.href = jump.value;
            });
            // Kembali lewat tombol back: pastikan dropdown menunjukkan halaman yang sedang dibuka
            window.addEventListener('pageshow', function () {
                for (var i = 0; i < jump.options.length; i++) {
                    if (jump.options[i].defaultSelected) { jump.selectedIndex = i; break; }
                }
            });
        }

        // Tombol Sebelumnya/Berikutnya + kategori: link biasa, langsung pindah (tanpa efek tunda)
        function bindNav(container, selector, mark) {
            if (!container) return;
            container.addEventListener('click', function (e) {
                var a = e.target.closest ? e.target.closest(selector) : null;
                if (!a || !container.contains(a)) return;
                (mark || markScroll)();
            });
        }
        bindNav($('pager'), 'a.pager-btn');
        bindNav($('filter-bar'), 'a.filter-btn', markKeep);

        // iOS Safari baru menyalakan :active kalau ada listener sentuh
        document.addEventListener('touchstart', function () {}, { passive: true });

        // Kategori: posisi geseran diingat, jadi habis klik kategori barisnya tidak loncat ke kiri.
        // Tombol aktif hanya digeser seperlunya kalau sampai tidak kelihatan.
        (function () {
            var fbar = $('filter-bar');
            if (!fbar) return;
            var KEY = 'frihantara_blog_catscroll';
            var saved = parseInt(ssGet(KEY) || '', 10);
            if (!isNaN(saved)) fbar.scrollLeft = saved;
            var act = fbar.querySelector('a.filter-btn.active');
            if (act) {
                var l = act.offsetLeft, r = l + act.offsetWidth, v = fbar.scrollLeft, w = fbar.clientWidth;
                if (l < v) fbar.scrollLeft = Math.max(0, l - 16);
                else if (r > v + w) fbar.scrollLeft = r - w + 16;
            }
            var t;
            fbar.addEventListener('scroll', function () {
                clearTimeout(t);
                t = setTimeout(function () { ssSet(KEY, String(Math.round(fbar.scrollLeft))); }, 80);
            }, { passive: true });
            fbar.addEventListener('click', function () { ssSet(KEY, String(Math.round(fbar.scrollLeft))); });
        })();

        // Kategori di layar besar (mouse): tombol panah + geser dengan drag. Di HP tidak berpengaruh.
        (function () {
            var bar = document.getElementById('filter-bar');
            var wrap = bar && bar.parentNode;
            if (!bar || !wrap || !wrap.classList.contains('filter-wrap')) return;
            var prev = wrap.querySelector('.filter-arrow.prev');
            var next = wrap.querySelector('.filter-arrow.next');

            function update() {
                var max = bar.scrollWidth - bar.clientWidth;
                wrap.classList.toggle('can-prev', bar.scrollLeft > 4);
                wrap.classList.toggle('can-next', bar.scrollLeft < max - 4);
            }
            function step(dir) {
                var amount = dir * Math.max(160, Math.round(bar.clientWidth * 0.7));
                try { bar.scrollBy({ left: amount, behavior: 'smooth' }); } catch (e) { bar.scrollLeft += amount; }
            }
            if (prev) prev.addEventListener('click', function () { step(-1); });
            if (next) next.addEventListener('click', function () { step(1); });
            bar.addEventListener('scroll', update, { passive: true });
            window.addEventListener('resize', update);
            window.addEventListener('load', update);
            update();

            // Drag dengan mouse (sentuh tetap geser native)
            var down = false, moved = false, sx = 0, sl = 0;
            bar.addEventListener('pointerdown', function (e) {
                if (e.pointerType !== 'mouse' || e.button !== 0) return;
                down = true; moved = false; sx = e.clientX; sl = bar.scrollLeft;
            });
            window.addEventListener('pointermove', function (e) {
                if (!down) return;
                var dx = e.clientX - sx;
                if (!moved && Math.abs(dx) > 5) { moved = true; bar.classList.add('dragging'); }
                if (moved) bar.scrollLeft = sl - dx;
            });
            function endDrag() { if (!down) return; down = false; bar.classList.remove('dragging'); }
            window.addEventListener('pointerup', endDrag);
            window.addEventListener('pointercancel', endDrag);
            bar.addEventListener('dragstart', function (e) { e.preventDefault(); });
            // Habis drag, jangan ikut membuka kategori yang kebetulan ada di bawah kursor
            bar.addEventListener('click', function (e) {
                if (moved) { e.preventDefault(); e.stopPropagation(); moved = false; }
            }, true);
        })();

        // Pindah halaman / kategori / hapus pencarian: halaman baru mulai dari atas daftar, bukan dari hero
        ['result-clear'].forEach(function (id) {
            var el = $(id);
            if (el) el.addEventListener('click', function (e) {
                if (e.target.closest && e.target.closest('a')) markScroll();
            });
        });
    } else {
        return;
    }

    // ==========================================================================
    // CARI ARTIKEL + SUGGEST
    // ==========================================================================
    var panel    = $('search-panel');
    var toggle   = $('search-toggle');
    var input    = $('search-input');
    var sg       = $('search-suggest');
    var clearBtn = $('search-clear');
    var activeIdx = -1;

    if (!panel || !toggle || !input || !sg) return;

    function sgNodes() { return sg.querySelectorAll('.sg-item, .sg-more'); }

    function setActive(i) {
        var nodes = sgNodes();
        activeIdx = i;
        Array.prototype.forEach.call(nodes, function (n, k) {
            var on = k === i;
            n.classList.toggle('active', on);
            n.setAttribute('aria-selected', on ? 'true' : 'false');
        });
        if (i >= 0 && nodes[i] && nodes[i].scrollIntoView) nodes[i].scrollIntoView({ block: 'nearest' });
    }

    function hideSuggest() {
        sg.hidden = true;
        sg.textContent = '';
        activeIdx = -1;
        input.setAttribute('aria-expanded', 'false');
    }

    // Tulis teks ke node dengan kata kunci di-<mark> (aman: tanpa innerHTML)
    function appendHL(node, text, ws) {
        var low = text.toLowerCase(), ranges = [];
        ws.forEach(function (w) {
            var i = 0;
            while ((i = low.indexOf(w, i)) !== -1) { ranges.push([i, i + w.length]); i += w.length; }
        });
        ranges.sort(function (a, b) { return a[0] - b[0]; });
        var merged = [];
        ranges.forEach(function (r) {
            var last = merged[merged.length - 1];
            if (last && r[0] <= last[1]) last[1] = Math.max(last[1], r[1]); else merged.push([r[0], r[1]]);
        });
        var pos = 0;
        merged.forEach(function (r) {
            if (r[0] > pos) node.appendChild(document.createTextNode(text.slice(pos, r[0])));
            var m = document.createElement('mark');
            m.textContent = text.slice(r[0], r[1]);
            node.appendChild(m);
            pos = r[1];
        });
        if (pos < text.length) node.appendChild(document.createTextNode(text.slice(pos)));
    }

    // Judul yang cocok diurutkan lebih dulu, baru yang cocok lewat kategori / ringkasan
    function search(q) {
        var ws = words(q);
        if (!ws.length) return [];
        var a = [], b = [];
        DATA.forEach(function (e) {
            if (hasAll(e._t, ws)) a.push(e);
            else if (hasAll(e._h, ws)) b.push(e);
        });
        return a.concat(b);
    }

    function showSuggest() {
        var q = input.value;
        var ws = words(q);
        sg.textContent = '';
        activeIdx = -1;

        if (!ws.length) { hideSuggest(); return; }

        var results = search(q);
        if (!results.length) {
            var empty = document.createElement('div');
            empty.className = 'sg-empty';
            empty.textContent = 'Tidak ada artikel yang cocok';
            sg.appendChild(empty);
        } else {
            results.slice(0, 6).forEach(function (e) {
                var a = document.createElement('a');
                a.className = 'sg-item';
                a.href = encodeURIComponent(e.s);
                a.setAttribute('role', 'option');
                a.setAttribute('data-slug', e.s);

                var th = document.createElement('div');
                th.className = 'sg-thumb';
                var img = document.createElement('img');
                img.src = e.i; img.alt = ''; img.loading = 'lazy'; img.decoding = 'async';
                th.appendChild(img);

                var tx = document.createElement('div');
                tx.className = 'sg-text';
                var cat = document.createElement('span');
                cat.className = 'sg-cat';
                cat.textContent = (e.a ? e.a + ' · ' : '') + (e.c ? e.c + ' · ' : '') + e.d;
                var ti = document.createElement('span');
                ti.className = 'sg-title';
                appendHL(ti, e.t, ws);
                tx.appendChild(cat);
                tx.appendChild(ti);

                a.appendChild(th);
                a.appendChild(tx);
                sg.appendChild(a);
            });

            var more = document.createElement('button');
            more.type = 'button';
            more.className = 'sg-more';
            more.textContent = 'Lihat semua ' + results.length + ' hasil →';
            sg.appendChild(more);
        }
        sg.hidden = false;
        input.setAttribute('aria-expanded', 'true');
    }

    // Buka halaman hasil cari: /blog/cari/{kata-kunci} (tekan Enter / "Lihat semua hasil")
    function goSearch(q) {
        q = String(q || '').trim();
        hideSuggest();
        input.blur();
        var p = pathFor('all', q, 1);
        if (norm(p) === norm(location.pathname)) return;
        markScroll();
        location.href = p;
    }

    function clearQuery() {
        input.value = '';
        hideSuggest();
        if (INIT_Q) { markScroll(); location.href = BASE; }   // sedang menampilkan hasil cari: kembali ke daftar penuh
    }

    function openPanel(focus) {
        panel.classList.add('open');
        toggle.setAttribute('aria-expanded', 'true');
        if (focus) input.focus();
    }
    function closePanel() {
        panel.classList.remove('open');
        toggle.setAttribute('aria-expanded', 'false');
        hideSuggest();
    }

    // Halaman hasil cari: isi lagi kolomnya
    if (INIT_Q) { input.value = INIT_Q; openPanel(false); }

    toggle.addEventListener('click', function () {
        if (panel.classList.contains('open')) closePanel(); else openPanel(true);
    });

    input.addEventListener('input', showSuggest);
    input.addEventListener('focus', function () { if (input.value.trim()) showSuggest(); });

    input.addEventListener('keydown', function (e) {
        var nodes = sgNodes();
        if (e.key === 'ArrowDown') {
            if (!nodes.length) return;
            e.preventDefault();
            setActive(activeIdx + 1 >= nodes.length ? 0 : activeIdx + 1);
        } else if (e.key === 'ArrowUp') {
            if (!nodes.length) return;
            e.preventDefault();
            setActive(activeIdx - 1 < 0 ? nodes.length - 1 : activeIdx - 1);
        } else if (e.key === 'Enter') {
            e.preventDefault();
            if (activeIdx >= 0 && nodes[activeIdx]) nodes[activeIdx].click();
            else goSearch(input.value);
        } else if (e.key === 'Escape') {
            if (!sg.hidden) hideSuggest(); else closePanel();
        }
    });

    sg.addEventListener('click', function (e) {
        var more = e.target.closest ? e.target.closest('.sg-more') : null;
        if (more) { goSearch(input.value); return; }
        var a = e.target.closest ? e.target.closest('.sg-item') : null;
        if (a) { lastSlug = a.getAttribute('data-slug'); try { sessionStorage.removeItem('frihantara_origin'); } catch (e) {} save(); }
    });
    sg.addEventListener('mousemove', function (e) {
        var n = e.target.closest ? e.target.closest('.sg-item, .sg-more') : null;
        if (!n) return;
        var idx = Array.prototype.indexOf.call(sgNodes(), n);
        if (idx !== activeIdx) setActive(idx);
    });

    if (clearBtn) clearBtn.addEventListener('click', function () { clearQuery(); input.focus(); });

    // Klik di luar kotak pencarian: tutup suggest
    document.addEventListener('click', function (e) {
        if (!panel.contains(e.target) && !toggle.contains(e.target)) hideSuggest();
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

<?php include '../includes/footer.php'; ?>