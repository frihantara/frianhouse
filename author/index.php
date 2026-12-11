<?php
// frihantara/author/index.php  (simpan file ini sebagai author/index.php)
// Halaman publik author: profil, kategori yang ditulis, dan daftar tulisannya.
//   /author/slug                         -> semua tulisan author
//   /author/slug/kategori/slug-kat       -> hanya satu kategori
//   /author/slug/halaman/2               -> halaman berikutnya
//   /author/slug/kategori/slug-kat/halaman/2
// (diatur .htaccess; alamat lama /author/?a=slug otomatis dialihkan 301 ke alamat bersih)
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

date_default_timezone_set('Asia/Jakarta');

function au_slugify($s) {
    $s = mb_strtolower(trim((string)$s));
    $s = preg_replace('/[^\p{L}\p{N}]+/u', '-', $s);
    return trim($s, '-');
}
function au_url($slug, $cat = '', $page = 1) {
    $u = '/author/' . rawurlencode((string)$slug);
    if ($cat !== '')  $u .= '/kategori/' . rawurlencode($cat);
    if ($page > 1)    $u .= '/halaman/' . (int)$page;
    return $u;
}
// Apakah alamat yang dibuka masih bentuk lama (pakai tanda tanya)?
$au_raw_query = (string)parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_QUERY);
$au_on_clean  = ($au_raw_query === '');

// ===== Ambil author =====
$a_slug = (isset($_GET['a']) && is_string($_GET['a'])) ? trim($_GET['a']) : '';
$author = null;
try {
    if ($a_slug !== '') {
        $st = $pdo->prepare("SELECT * FROM authors WHERE slug = ?");
        $st->execute([$a_slug]);
        $author = $st->fetch();
    } else {
        $author = $pdo->query("SELECT * FROM authors ORDER BY id ASC LIMIT 1")->fetch();
        if ($author) { header('Location: ' . au_url($author['slug']), true, 302); exit; }
    }
} catch (Throwable $e) {
    $author = null;   // tabel belum dibuat atau query gagal
}
if (!$author) {
    require __DIR__ . '/../404.php';
    exit;
}
if (strcmp($a_slug, $author['slug']) !== 0) {
    header('Location: ' . au_url($author['slug']), true, 301);
    exit;
}
// ?a=slug&kategori=..&halaman=.. (alamat lama / mentah) -> alamat bersih
if (!$au_on_clean) {
    $o_cat  = (isset($_GET['kategori']) && is_string($_GET['kategori'])) ? au_slugify($_GET['kategori']) : '';
    $o_page = isset($_GET['halaman']) ? max(1, (int)$_GET['halaman']) : 1;
    header('Location: ' . au_url($author['slug'], $o_cat, $o_page), true, 301);
    exit;
}

// ===== Tulisan author =====
$st = $pdo->prepare("SELECT id, title, slug, excerpt, featured_image, category, created_at FROM posts
                     WHERE author_id = ? AND status = 'published' ORDER BY created_at DESC, id DESC");
$st->execute([(int)$author['id']]);
$posts = $st->fetchAll();

// Kategori yang ditulis (tidak peduli huruf besar/kecil) + jumlah artikel
$cats = [];
foreach ($posts as $p) {
    $c = trim((string)($p['category'] ?? ''));
    if ($c === '') continue;
    $k = mb_strtolower($c);
    if (!isset($cats[$k])) $cats[$k] = ['label' => $c, 'n' => 0, 'slug' => ''];
    $cats[$k]['n']++;
}
$used = [];
foreach ($cats as $k => $c) {
    $sl = au_slugify($c['label']); if ($sl === '') $sl = 'kategori';
    $base = $sl; $n = 2;
    while (in_array($sl, $used, true)) { $sl = $base . '-' . $n++; }
    $used[] = $sl;
    $cats[$k]['slug'] = $sl;
}

// Filter kategori dari URL
$cat_key = 'all';
$req_cat = isset($_GET['kategori']) && is_string($_GET['kategori']) ? trim($_GET['kategori']) : '';
if ($req_cat !== '') {
    foreach ($cats as $k => $c) { if ($c['slug'] === au_slugify($req_cat)) { $cat_key = $k; break; } }
    if ($cat_key === 'all') { header('Location: ' . au_url($author['slug']), true, 301); exit; }
}
$cat_slug = $cat_key === 'all' ? '' : $cats[$cat_key]['slug'];

$shown = [];
foreach ($posts as $p) {
    if ($cat_key !== 'all' && mb_strtolower(trim((string)($p['category'] ?? ''))) !== $cat_key) continue;
    $shown[] = $p;
}

// Paginasi
$per_page    = 10;
$total_items = count($shown);
$total_pages = max(1, (int)ceil($total_items / $per_page));
$page = isset($_GET['halaman']) ? (int)$_GET['halaman'] : 1;
if ($page < 1) $page = 1;
if ($page > $total_pages) { header('Location: ' . au_url($author['slug'], $cat_slug, $total_pages), true, 302); exit; }
$page_posts = array_slice($shown, ($page - 1) * $per_page, $per_page);

// Statistik ringan
$n_posts = count($posts);
$n_cats  = count($cats);
$since   = $n_posts ? date('Y', strtotime(end($posts)['created_at'])) : date('Y');

// ===== SEO =====
$a_name   = (string)$author['name'];
$a_verified = (int)($author['verified'] ?? 1) === 1;   // kolom belum ada = tetap verified seperti sebelumnya
$a_tag    = trim((string)($author['tagline'] ?? ''));
$a_bio    = trim((string)($author['bio'] ?? ''));
$a_avatar = trim((string)($author['avatar'] ?? ''));
$a_social = trim((string)($author['social_url'] ?? ''));
$base_url = seo_base_url() . au_url($author['slug']);
$page_url = seo_base_url() . au_url($author['slug'], $cat_slug, $page);
$desc_src = $a_bio !== '' ? $a_bio : ($a_tag !== '' ? $a_tag : 'Tulisan dan catatan oleh ' . $a_name . ' di Frihantara.');
$au_desc  = seo_describe(trim((string)preg_replace('/\s+/u', ' ', strip_tags($desc_src))), 160);
$au_title = $a_name . ' - Author - Iwa Frihantara';
if ($cat_key !== 'all') $au_title = $a_name . ': ' . $cats[$cat_key]['label'] . ' - Iwa Frihantara';
if ($page > 1)          $au_title .= ' (Hal. ' . $page . ')';

$person = ['@type' => 'Person', 'name' => $a_name, 'url' => $base_url];
if ($a_tag !== '')    $person['jobTitle']    = $a_tag;
if ($a_bio !== '')    $person['description'] = $au_desc;
if ($a_avatar !== '') $person['image']       = $a_avatar;
if ($a_social !== '') $person['sameAs']      = [$a_social];
$ld_profile = [
    '@context'   => 'https://schema.org',
    '@type'      => 'ProfilePage',
    'name'       => $au_title,
    'url'        => $page_url,
    'mainEntity' => $person,
];
$au_tags = [
    'title'       => $au_title,
    'description' => $au_desc,
    'url'         => $page_url,
    'type'        => 'profile',
    'json_ld'     => [$ld_profile],
];
if ($a_avatar !== '') $au_tags['image'] = $a_avatar;

ob_start();
include '../includes/header.php';
$html = ob_get_clean();
$extra_head = '';
if ($cat_key !== 'all') $extra_head .= '<meta name="robots" content="noindex,follow">';
if ($page > 1)            $extra_head .= '<link rel="prev" href="' . htmlspecialchars(seo_base_url() . au_url($author['slug'], $cat_slug, $page - 1)) . '">';
if ($page < $total_pages) $extra_head .= '<link rel="next" href="' . htmlspecialchars(seo_base_url() . au_url($author['slug'], $cat_slug, $page + 1)) . '">';
if ($extra_head !== '') {
    $html = preg_replace_callback('/<head([^>]*)>/i', function ($m) use ($extra_head) {
        return '<head' . $m[1] . '>' . $extra_head;
    }, $html, 1);
}
$au_out = seo_inject($html, seo_tags($au_tags));
$au_out = preg_replace_callback('/<title>.*?<\/title>/is', function () use ($au_title) {
    return '<title>' . htmlspecialchars($au_title) . '</title>';
}, $au_out, 1);
echo $au_out;

$initial = mb_strtoupper(mb_substr($a_name, 0, 1));
?>

<style>
    @keyframes auFade { from { opacity: 0; transform: translateY(16px); } to { opacity: 1; transform: translateY(0); } }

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

    /* ---------- HERO / PROFIL ---------- */
    .au-hero {
        position: relative; overflow: hidden;
        padding: 120px 5% 56px;
        border-bottom: 2px solid var(--border-dark);
        background: var(--surface-color);
    }
    .au-hero::before {
        content: ""; position: absolute; inset: 0; z-index: 0; pointer-events: none; opacity: 0.6;
        background-image: radial-gradient(var(--border-color) 1.5px, transparent 1.5px);
        background-size: 30px 30px;
    }
    .au-hero-inner { position: relative; z-index: 1; max-width: 1040px; margin: 0 auto; animation: auFade 0.8s ease-out backwards; }

    .au-label {
        display: inline-block; margin-bottom: 28px;
        font-family: var(--font-body); font-size: 13px; font-weight: 700; text-transform: uppercase; letter-spacing: 2px;
        color: var(--text-main); background: var(--surface-color);
        border: 2px solid var(--border-dark); padding: 8px 16px; box-shadow: 4px 4px 0 var(--border-dark);
    }

    .au-id { display: flex; align-items: center; gap: 44px; flex-wrap: wrap; }
    .au-avatar {
        width: 200px; height: 200px; border-radius: 50%; flex: none;
        object-fit: cover; display: flex; align-items: center; justify-content: center; overflow: hidden;
        border: 3px solid var(--border-dark); box-shadow: 10px 10px 0 var(--accent-color);
        background: #f3f3f3; color: var(--text-main);
        font-family: var(--font-heading); font-weight: 900; font-size: 84px;
    }
    .au-name {
        font-family: var(--font-heading); font-weight: 900; text-transform: uppercase;
        font-size: clamp(36px, 7.2vw, 88px); line-height: 0.92; letter-spacing: -0.03em;
        margin: 0; color: var(--text-main); overflow-wrap: anywhere;
    }
    .au-nm-last { white-space: nowrap; }
    .au-tagline {
        margin: 20px 0 0; font-family: var(--font-body); font-size: 14px; font-weight: 700;
        text-transform: uppercase; letter-spacing: 2px; color: var(--accent-color);
    }
    .au-bio { margin-top: 34px; max-width: 680px; }
    .au-bio p {
        margin: 0 0 18px; font-family: Georgia, 'Iowan Old Style', 'Palatino Linotype', serif;
        font-size: 19px; line-height: 1.75; color: #1a1a1a;
    }
    /* Tombol Ikuti: solid hitam, bayangan oranye, amblas saat ditekan (gaya sama dengan tombol blog) */
    .au-social {
        display: inline-flex; align-items: center; gap: 10px; margin-top: 26px; text-decoration: none;
        font-family: var(--font-body); font-size: 13px; font-weight: 700; text-transform: uppercase; letter-spacing: 2px; line-height: normal;
        color: var(--surface-color); background: var(--border-dark);
        border: 2px solid var(--border-dark); padding: 13px 24px; box-shadow: 5px 5px 0 var(--accent-color);
        transition: transform 0.12s ease-out, box-shadow 0.12s ease-out, background 0.2s ease;
        -webkit-tap-highlight-color: transparent;
    }
    .au-social .au-social-arrow { display: inline-block; transition: transform 0.2s ease; }
    @media (hover: hover) and (pointer: fine) {
        .au-social:hover { background: var(--accent-color); border-color: var(--border-dark); box-shadow: 5px 5px 0 var(--border-dark); }
        .au-social:hover .au-social-arrow { transform: translate(3px, -3px); }
    }
    .au-social:active { transform: translate(4px, 4px); box-shadow: 1px 1px 0 var(--accent-color); }
    @media (max-width: 600px) { .au-social { width: 100%; justify-content: center; } }

    .au-id-text { min-width: 0; flex: 1 1 260px; }
    .au-stats { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 16px; margin-top: 40px; max-width: 640px; }
    .au-stat {
        border: 2px solid var(--border-dark); background: var(--surface-color); padding: 16px 20px; min-width: 0;
        box-shadow: 5px 5px 0 var(--border-dark);
    }
    .au-stat b { display: block; font-family: var(--font-heading); font-size: 40px; font-weight: 900; line-height: 1; }
    .au-stat span { display: block; margin-top: 8px; font-family: var(--font-body); font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 2px; color: var(--text-muted); }

    /* ---------- RUNNING TEXT (kecepatan sama dengan blog: 3x isi = 60 detik, loop mulus) ---------- */
    @keyframes marquee { 0% { transform: translateX(0); } 100% { transform: translateX(-50%); } }
    .marquee-container { width: 100%; overflow: hidden; background: var(--text-main); color: var(--surface-color); padding: 20px 0; border-bottom: 2px solid var(--border-dark); }
    .marquee-content { display: flex; width: max-content; white-space: nowrap; animation: marquee 60s linear infinite; font-family: var(--font-body); font-weight: 700; text-transform: uppercase; font-size: 16px; letter-spacing: 2px; }
    .marquee-content span { margin: 0 40px; display: flex; align-items: center; }
    .marquee-content span.dot { font-size: 10px; color: var(--accent-color); }

    /* ---------- DAFTAR ---------- */
    .au-list-section { padding: 56px 5% 100px; background: var(--surface-color); }
    .au-wrap { max-width: 1100px; margin: 0 auto; }

    a.filter-btn { display: inline-block; text-decoration: none; line-height: normal; }
    @keyframes fadeIn { from { opacity: 0; } to { opacity: 1; } }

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
    .au-name .fr-vf { width: .5em; height: .5em; min-width: 28px; min-height: 28px; margin-left: .12em; vertical-align: .14em; filter: drop-shadow(3px 3px 0 var(--border-dark)); }

    @keyframes justReadBg {
        0%   { background: #ffd9cc; }
        30%  { background: #fff1ed; }
        50%  { background: #ffd9cc; }
        100% { background: transparent; }
    }
    @keyframes justReadMark { 0%, 70% { opacity: 1; } 100% { opacity: 0; } }
    .blog-item { -webkit-tap-highlight-color: transparent; }
    .blog-item:active { border-bottom-color: var(--border-dark); background: #fafafa; }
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

    .au-empty { padding: 40px 0; text-align: center; color: var(--text-muted); font-style: italic; font-family: var(--font-body); }

    @media (max-width: 600px) {
        .au-hero { padding: 100px 5% 44px; }
        .au-hero-inner { text-align: center; }
        .au-label { display: block; width: fit-content; margin: 0 auto 28px; }
        .au-id { flex-direction: column; align-items: center; justify-content: center; gap: 26px; }
        .au-id-text { flex: 0 0 auto; width: 100%; }
        .au-avatar { width: 148px; height: 148px; font-size: 56px; box-shadow: 6px 6px 0 var(--accent-color); }
        .au-name { font-size: clamp(34px, 11vw, 56px); }
        .au-name .fr-vf { width: .52em; height: .52em; min-width: 24px; min-height: 24px; filter: drop-shadow(2px 2px 0 var(--border-dark)); }
        .au-tagline { margin-top: 16px; font-size: 12px; }
        .au-social { margin-top: 22px; }
        .au-tagline { letter-spacing: 1.5px; }
        .au-bio { margin-left: auto; margin-right: auto; }
        .au-bio p { font-size: 17px; }
        .au-stats { gap: 10px; margin: 30px auto 0; }
        .au-stat { padding: 12px 6px; box-shadow: 3px 3px 0 var(--border-dark); text-align: center; }
        .au-stat b { font-size: 28px; }
        .au-stat span { font-size: 9px; letter-spacing: 1px; line-height: 1.3; display: block; margin-top: 4px; }
    }

    @media (prefers-reduced-motion: reduce) { .au-hero-inner { animation: none; } }
</style>

<section class="au-hero">
    <div class="au-hero-inner">
        <span class="au-label">Author</span>

        <div class="au-id">
            <?php if ($a_avatar !== ''): ?>
                <img src="<?= htmlspecialchars($a_avatar) ?>" class="au-avatar" alt="<?= htmlspecialchars($a_name) ?>" fetchpriority="high" decoding="async">
            <?php else: ?>
                <span class="au-avatar" aria-hidden="true"><?= htmlspecialchars($initial) ?></span>
            <?php endif; ?>
            <div class="au-id-text">
                <?php
                    $nm_parts = preg_split('/\s+/u', trim($a_name), -1, PREG_SPLIT_NO_EMPTY);
                    $nm_last  = $nm_parts ? array_pop($nm_parts) : '';
                    $nm_head  = $nm_parts ? htmlspecialchars(implode(' ', $nm_parts)) . ' ' : '';
                ?>
                <h1 class="au-name"><?= $nm_head ?><span class="au-nm-last"><?= htmlspecialchars($nm_last) ?><?= $a_verified ? fr_verified() : '' ?></span></h1>
                <?php if ($a_tag !== ''): ?><p class="au-tagline"><?= htmlspecialchars($a_tag) ?></p><?php endif; ?>
            </div>
        </div>

        <?php if ($a_bio !== ''): ?>
            <div class="au-bio">
                <?php foreach (preg_split('/\R{2,}/u', $a_bio) as $para): $para = trim($para); if ($para === '') continue; ?>
                    <p><?= nl2br(htmlspecialchars($para)) ?></p>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if ($a_social !== ''): ?>
            <a class="au-social" href="<?= htmlspecialchars($a_social) ?>" target="_blank" rel="noopener me">Ikuti <span class="au-social-arrow" aria-hidden="true">&nearr;</span></a>
        <?php endif; ?>

        <div class="au-stats">
            <div class="au-stat"><b><?= (int)$n_posts ?></b><span>Tulisan</span></div>
            <div class="au-stat"><b><?= (int)$n_cats ?></b><span>Kategori</span></div>
            <div class="au-stat"><b><?= htmlspecialchars($since) ?></b><span>Menulis sejak</span></div>
        </div>
    </div>
</section>

<?php
    // Satu paruh = daftar kata diulang 3x (lebih lebar dari layar PC), lalu paruh itu digandakan.
    // translateX(-50%) jadi mulus tanpa celah / patahan. Durasi 20s x 3 = 60s, jadi kecepatannya tetap SAMA dengan blog/home.
    $mq_words = ['Thoughts', 'Observations', 'Tutorials', 'Code', 'Design'];
?>
<div class="marquee-container" aria-hidden="true">
    <div class="marquee-content">
        <?php for ($r = 0; $r < 6; $r++): foreach ($mq_words as $w): ?>
            <span><?= $w ?></span> <span class="dot">&#10022;</span>
        <?php endforeach; endfor; ?>
    </div>
</div>

<script>
// Kecepatan running text dibuat SAMA dengan blog/home.
// Di blog, kotak teksnya selebar layar dan bergeser 50% lebarnya per 20 detik => kecepatan = lebar layar / 40 px per detik
// (HP ±10 px/dtk, PC ±48 px/dtk). Di sini isinya lebih panjang & loopnya mulus, jadi durasi dihitung ulang supaya px/dtk-nya sama.
(function () {
    var el = document.querySelector('.marquee-content');
    if (!el) return;
    function fit() {
        var half = el.scrollWidth / 2;
        var speed = Math.max(window.innerWidth, 320) / 40;
        if (half > 0) el.style.animationDuration = (half / speed).toFixed(1) + 's';
    }
    fit();
    window.addEventListener('load', fit);
    window.addEventListener('resize', fit);
    if (document.fonts && document.fonts.ready) document.fonts.ready.then(fit);
})();
</script>

<section class="au-list-section">
    <div class="au-wrap">

        <?php if ($n_cats > 0): ?>
            <div class="list-meta"><b>Kategori yang ditulis</b></div>
            <div class="filter-wrap">
                <button type="button" class="filter-arrow prev" aria-label="Geser kategori ke kiri"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="square" aria-hidden="true"><path d="M15 4 7 12l8 8"/></svg></button>
                <button type="button" class="filter-arrow next" aria-label="Geser kategori ke kanan"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="square" aria-hidden="true"><path d="m9 4 8 8-8 8"/></svg></button>
                <div class="filter-bar" id="filter-bar" role="group" aria-label="Filter kategori">
                    <a href="<?= htmlspecialchars(au_url($author['slug'])) ?>" class="filter-btn<?= $cat_key === 'all' ? ' active' : '' ?>"<?= $cat_key === 'all' ? ' aria-current="page"' : '' ?>>Semua</a>
                    <?php foreach ($cats as $k => $c): ?>
                        <a href="<?= htmlspecialchars(au_url($author['slug'], $c['slug'])) ?>" class="filter-btn<?= $cat_key === $k ? ' active' : '' ?>"<?= $cat_key === $k ? ' aria-current="page"' : '' ?>><?= htmlspecialchars($c['label']) ?></a>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

        <div class="list-meta" id="tulisan">
            <b>Tulisan <?= htmlspecialchars($a_name) ?></b>
            <span><?= (int)$total_items ?> artikel<?= $cat_key !== 'all' ? ' &middot; ' . htmlspecialchars($cats[$cat_key]['label']) : '' ?></span>
        </div>

        <div class="blog-list">
            <?php if ($page_posts): ?>
                <?php foreach ($page_posts as $p): ?>
                    <?php
                        $img = !empty($p['featured_image'])
                            ? (filter_var($p['featured_image'], FILTER_VALIDATE_URL) ? $p['featured_image'] : '/assets/uploads/' . $p['featured_image'])
                            : 'https://images.unsplash.com/photo-1505330622279-bf7d7fc918f4?q=80&w=800&auto=format&fit=crop';
                        $pc = trim((string)($p['category'] ?? ''));
                    ?>
                    <a href="<?= htmlspecialchars(seo_post_url($p['slug'])) ?>" class="blog-item" data-slug="<?= htmlspecialchars($p['slug']) ?>">
                        <div class="blog-img-wrapper">
                            <img src="<?= htmlspecialchars($img) ?>" class="blog-img" alt="<?= htmlspecialchars($p['title']) ?>" loading="lazy" decoding="async">
                        </div>
                        <div class="blog-body">
                            <div class="blog-meta">
                                <div class="blog-date"><?= date('d M Y', strtotime($p['created_at'])) ?></div>
                                <?php if ($pc !== ''): ?><span class="blog-cat"><?= htmlspecialchars($pc) ?></span><?php endif; ?>
                                <span class="blog-author">
                                    <span class="ba-av"><?php if ($a_avatar !== ''): ?><img src="<?= htmlspecialchars($a_avatar) ?>" alt="" loading="lazy" decoding="async"><?php else: ?><?= htmlspecialchars($initial) ?><?php endif; ?></span>
                                    <span class="ba-nm"><?= htmlspecialchars($a_name) ?></span><?= $a_verified ? fr_verified() : '' ?>
                                </span>
                            </div>
                            <h2 class="blog-item-title"><?= htmlspecialchars($p['title']) ?></h2>
                        </div>
                        <div class="blog-arrow">&rarr;</div>
                    </a>
                <?php endforeach; ?>
            <?php else: ?>
                <p class="au-empty">Belum ada tulisan yang terbit.</p>
            <?php endif; ?>
        </div>

        <?php if ($total_pages > 1): ?>
            <nav class="pager" id="pager" aria-label="Halaman">
                <?php if ($page > 1): ?>
                    <a class="pager-btn pager-prev" rel="prev" href="<?= htmlspecialchars(au_url($author['slug'], $cat_slug, $page - 1)) ?>"><span class="pager-arrow" aria-hidden="true">&larr;</span> Sebelumnya</a>
                <?php else: ?>
                    <span class="pager-btn pager-prev is-disabled" aria-disabled="true"><span class="pager-arrow" aria-hidden="true">&larr;</span> Sebelumnya</span>
                <?php endif; ?>

                <div class="pager-info">
                    <label for="pager-jump">Halaman</label>
                    <span class="pager-select">
                        <select id="pager-jump" autocomplete="off" aria-label="Loncat ke halaman">
                            <?php for ($n = 1; $n <= $total_pages; $n++): ?>
                                <option value="<?= htmlspecialchars(au_url($author['slug'], $cat_slug, $n)) ?>"<?= $n === $page ? ' selected' : '' ?>><?= $n ?></option>
                            <?php endfor; ?>
                        </select>
                    </span>
                    / <?= (int)$total_pages ?>
                </div>

                <?php if ($page < $total_pages): ?>
                    <a class="pager-btn pager-next" rel="next" href="<?= htmlspecialchars(au_url($author['slug'], $cat_slug, $page + 1)) ?>">Berikutnya <span class="pager-arrow" aria-hidden="true">&rarr;</span></a>
                <?php else: ?>
                    <span class="pager-btn pager-next is-disabled" aria-disabled="true">Berikutnya <span class="pager-arrow" aria-hidden="true">&rarr;</span></span>
                <?php endif; ?>
            </nav>
        <?php endif; ?>

    </div>
</section>

<?php
    $au_js = [
        'a'     => (string)$author['slug'],
        'cat'   => $cat_key,
        'per'   => $per_page,
        'cats'  => array_map(function ($c) { return $c['slug']; }, $cats),
        'posts' => array_map(function ($p) { return [$p['slug'], mb_strtolower(trim((string)($p['category'] ?? '')))]; }, $posts),
    ];
?>
<script>
(function () {
    var AU = <?= json_encode($au_js, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
    var STORE_KEY  = 'frihantara_author_state';
    var ORIGIN_KEY = 'frihantara_origin';
    var RETURN_KEY = 'frihantara_author_return';
    var SCROLL_KEY = 'frihantara_author_scroll';
    var HOP_KEY    = 'frihantara_author_hop';

    function $(id) { return document.getElementById(id); }
    function ssGet(k) { try { return sessionStorage.getItem(k); } catch (e) { return null; } }
    function ssSet(k, v) { try { sessionStorage.setItem(k, v); } catch (e) {} }
    function ssDel(k) { try { sessionStorage.removeItem(k); } catch (e) {} }
    function norm(p) { p = String(p || ''); try { p = decodeURI(p); } catch (e) {} return p.replace(/\/+$/, ''); }

    var list = document.querySelector('.blog-list');
    var items = list ? Array.prototype.slice.call(list.querySelectorAll('.blog-item')) : [];
    var lastSlug = null, redirecting = false;

    // iOS: aktifkan :active
    document.addEventListener('touchstart', function () {}, { passive: true });

    // ---------- URL halaman author (sama dengan au_url() di PHP) ----------
    function pathFor(cat, page) {
        var u = '/author/' + encodeURIComponent(AU.a);
        if (cat !== 'all' && AU.cats[cat]) u += '/kategori/' + encodeURIComponent(AU.cats[cat]);
        if (page > 1) u += '/halaman/' + page;
        return u;
    }
    // Halaman mana yang memuat artikel ini?
    function destFor(s) {
        if (!s.slug) return s.path || null;
        function pos(cat) {
            var n = 0;
            for (var i = 0; i < AU.posts.length; i++) {
                if (cat !== 'all' && AU.posts[i][1] !== cat) continue;
                if (AU.posts[i][0] === s.slug) return n;
                n++;
            }
            return -1;
        }
        var cat = s.cat || 'all', idx = pos(cat);
        if (idx < 0) { cat = 'all'; idx = pos('all'); }
        if (idx < 0) return s.path || null;
        return pathFor(cat, Math.floor(idx / AU.per) + 1);
    }

    // ---------- Simpan / baca state ----------
    function readState() { try { return JSON.parse(sessionStorage.getItem(STORE_KEY)) || null; } catch (e) { return null; } }
    function save() {
        if (redirecting) return;
        try {
            var s = readState() || {};
            s.author = AU.a; s.cat = AU.cat; s.path = location.pathname;
            s.y = Math.round(window.pageYOffset || 0);
            s.slug = lastSlug;
            sessionStorage.setItem(STORE_KEY, JSON.stringify(s));
        } catch (e) {}
    }

    // ---------- Gulir ----------
    function jump(top) {
        try { window.scrollTo({ top: top, left: 0, behavior: 'instant' }); } catch (e) { window.scrollTo(0, top); }
    }
    function targetTop(el) { return el.getBoundingClientRect().top + window.pageYOffset - 100; }
    function settle(place) {
        place();
        var moved = false;
        ['wheel', 'touchstart', 'keydown', 'mousedown'].forEach(function (ev) {
            window.addEventListener(ev, function () { moved = true; }, { passive: true, once: true });
        });
        function fix() { if (!moved) place(); }
        requestAnimationFrame(fix); setTimeout(fix, 150); setTimeout(fix, 450);
        if (document.readyState === 'complete') setTimeout(fix, 0); else window.addEventListener('load', fix);
    }
    function itemBySlug(slug) {
        for (var i = 0; i < items.length; i++) if (items[i].getAttribute('data-slug') === slug) return items[i];
        return null;
    }
    function highlight(t) {
        t.classList.remove('just-read'); void t.offsetWidth; t.classList.add('just-read');
        setTimeout(function () { t.classList.remove('just-read'); }, 3800);
    }
    function locate(s) {
        var target = s.slug ? itemBySlug(s.slug) : null;
        var samePage = s.path && norm(s.path) === norm(location.pathname);
        if (!target && !(samePage && typeof s.y === 'number')) return;
        try { history.scrollRestoration = 'manual'; } catch (e) {}
        settle(function () { if (target) jump(targetTop(target)); else jump(s.y); });
        if (target) setTimeout(function () { highlight(target); }, 120);
    }
    function markScroll() { ssSet(SCROLL_KEY, String(Date.now())); }
    // Ganti kategori: posisi gulir tetap di tempat (tidak loncat ke daftar tulisan)
    var KEEP_KEY = 'frihantara_author_keepy';
    function markKeep() { ssSet(KEEP_KEY, JSON.stringify({ t: Date.now(), y: Math.round(window.pageYOffset || 0) })); }

    // ---------- Saat halaman dibuka ----------
    var ts = parseInt(ssGet(RETURN_KEY) || '0', 10);
    var viaBtn = ts > 0 && (Date.now() - ts) < 60000;
    ssDel(RETURN_KEY);
    var navType = '';
    try { var nav = performance.getEntriesByType('navigation')[0]; navType = nav ? nav.type : ''; } catch (e) {}
    var wasBack = navType === 'back_forward';
    var hop = ssGet(HOP_KEY) === '1'; ssDel(HOP_KEY);
    var scrollTs = parseInt(ssGet(SCROLL_KEY) || '0', 10); ssDel(SCROLL_KEY);
    var keep = null;
    try { keep = JSON.parse(ssGet(KEEP_KEY) || 'null'); } catch (e) {}
    ssDel(KEEP_KEY);
    var st0 = readState();
    var saved = ((viaBtn || wasBack) && st0 && st0.author === AU.a) ? st0 : null;

    // Tombol Kembali dari artikel: kalau artikelnya ada di halaman lain (habis pindah lewat Sebelumnya/Berikutnya), arahkan ke halaman yang benar
    if (saved && viaBtn && !wasBack && !hop) {
        var dest = destFor(saved);
        if (dest && norm(dest) !== norm(location.pathname)) {
            redirecting = true;
            ssSet(RETURN_KEY, String(Date.now())); ssSet(HOP_KEY, '1');
            location.replace(dest);
        }
    }

    if (!redirecting) {
        if (saved) {
            locate(saved);
        } else if (keep && typeof keep.y === 'number' && (Date.now() - keep.t) < 15000) {
            settle(function () { jump(keep.y); });
        } else if (scrollTs > 0 && (Date.now() - scrollTs) < 15000) {
            var top = $('tulisan');
            if (top) settle(function () { jump(targetTop(top)); });
        }

        // bfcache: halaman dipulihkan apa adanya
        window.addEventListener('pageshow', function (e) {
            if (!e.persisted) return;
            ssDel(RETURN_KEY);
            var s = readState(); if (s && s.author === AU.a) locate(s);
            lastSlug = null;
        });
        window.addEventListener('pagehide', save);
        document.addEventListener('visibilitychange', function () { if (document.visibilityState === 'hidden') save(); });

        // Klik artikel: catat dulu artikel mana + tandai "dibuka dari halaman author"
        if (list) list.addEventListener('click', function (e) {
            var a = e.target.closest ? e.target.closest('.blog-item') : null;
            if (!a) return;
            lastSlug = a.getAttribute('data-slug');
            ssSet(ORIGIN_KEY, JSON.stringify({ type: 'author', author: AU.a, slug: lastSlug, ts: Date.now() }));
            save();
        });
    }

    // Pindah halaman: mulai dari atas daftar tulisan; ganti kategori: posisi gulir tetap
    ['filter-bar', 'pager'].forEach(function (id) {
        var box = $(id); if (!box) return;
        box.addEventListener('click', function (e) {
            var a = e.target.closest ? e.target.closest('a.filter-btn, a.pager-btn') : null;
            if (a && box.contains(a)) { if (a.classList.contains('filter-btn')) markKeep(); else markScroll(); }
        });
    });
    var jumpSel = $('pager-jump');
    if (jumpSel) {
        jumpSel.addEventListener('change', function () { markScroll(); location.href = jumpSel.value; });
        window.addEventListener('pageshow', function () {
            for (var i = 0; i < jumpSel.options.length; i++) if (jumpSel.options[i].defaultSelected) { jumpSel.selectedIndex = i; break; }
        });
    }

    // Baris kategori: tombol aktif digeser ke tempat yang kelihatan
    var fbar = $('filter-bar');
    if (fbar) {
        var act = fbar.querySelector('a.filter-btn.active');
        if (act) {
            var l = act.offsetLeft, r = l + act.offsetWidth, v = fbar.scrollLeft, w = fbar.clientWidth;
            if (l < v) fbar.scrollLeft = Math.max(0, l - 16);
            else if (r > v + w) fbar.scrollLeft = r - w + 16;
        }
    }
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
})();
</script>

<?php include '../includes/footer.php'; ?>