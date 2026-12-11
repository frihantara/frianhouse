<?php
// frihantara/blog/read.php
require_once '../config/database.php';
require_once '../includes/seo.php';
require_once '../includes/seo-ai.php';

// Centang verified oranye untuk author (satu bentuk di semua halaman)
if (!function_exists('fr_verified')) {
    function fr_verified($cls = '') {
        return '<svg class="fr-vf' . ($cls !== '' ? ' ' . $cls : '') . '" viewBox="0 0 24 24" role="img" aria-label="Terverifikasi"><title>Terverifikasi</title>'
             . '<rect x="4" y="4" width="16" height="16" rx="3.5" fill="#ff7a00"/><rect x="4" y="4" width="16" height="16" rx="3.5" fill="#ff7a00" transform="rotate(45 12 12)"/>'
             . '<path d="M8 12.4l2.8 2.8 5.4-5.8" fill="none" stroke="#fff" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round"/></svg>';
    }
}

date_default_timezone_set('Asia/Jakarta');

// Pastikan ada parameter slug
$slug = (isset($_GET['slug']) && is_string($_GET['slug'])) ? trim($_GET['slug']) : '';
if ($slug === '') {
    header("Location: index.php");
    exit;
}

$stmt = $pdo->prepare("SELECT * FROM posts WHERE slug = ? AND status = 'published'");
$stmt->execute([$slug]);
$post = $stmt->fetch();

// Artikel tidak ditemukan atau belum rilis: pakai halaman 404 utama (404.php) supaya desainnya sama dengan 404 di seluruh situs.
// 404.php sudah mengirim status 404 sungguhan (bukan redirect), jadi Google tidak menganggapnya soft-404.
if (!$post) {
    require __DIR__ . '/../404.php';
    exit;
}

// Satu artikel = satu URL. Kalau diakses dengan huruf besar/kecil berbeda, arahkan permanen (301) ke slug aslinya
if (strcmp($slug, $post['slug']) !== 0) {
    header('Location: ' . SEO_BLOG_PATH . rawurlencode($post['slug']), true, 301);
    exit;
}

// ARTIKEL SEBELUMNYA (lebih lama) & BERIKUTNYA (lebih baru)
// Urutan mengikuti halaman index: created_at, dengan id sebagai pemecah kalau waktunya sama.
$stmt = $pdo->prepare("SELECT slug, title, category FROM posts
    WHERE status = 'published' AND (created_at < ? OR (created_at = ? AND id < ?))
    ORDER BY created_at DESC, id DESC LIMIT 1");
$stmt->execute([$post['created_at'], $post['created_at'], $post['id']]);
$prev_post = $stmt->fetch();

$stmt = $pdo->prepare("SELECT slug, title, category FROM posts
    WHERE status = 'published' AND (created_at > ? OR (created_at = ? AND id > ?))
    ORDER BY created_at ASC, id ASC LIMIT 1");
$stmt->execute([$post['created_at'], $post['created_at'], $post['id']]);
$next_post = $stmt->fetch();

// Sebelumnya / berikutnya KHUSUS author ini (dipakai hanya kalau artikel dibuka dari halaman author; selain itu nyambung ke semua artikel)
$prev_au = $next_au = null;
if (!empty($post['author_id'])) {
    try {
        $q = $pdo->prepare("SELECT slug, title, category FROM posts
            WHERE status = 'published' AND author_id = ? AND (created_at < ? OR (created_at = ? AND id < ?))
            ORDER BY created_at DESC, id DESC LIMIT 1");
        $q->execute([(int)$post['author_id'], $post['created_at'], $post['created_at'], $post['id']]);
        $prev_au = $q->fetch() ?: null;
        $q = $pdo->prepare("SELECT slug, title, category FROM posts
            WHERE status = 'published' AND author_id = ? AND (created_at > ? OR (created_at = ? AND id > ?))
            ORDER BY created_at ASC, id ASC LIMIT 1");
        $q->execute([(int)$post['author_id'], $post['created_at'], $post['created_at'], $post['id']]);
        $next_au = $q->fetch() ?: null;
    } catch (Throwable $e) { $prev_au = $next_au = null; }
}

// ===== BERITA TERKAIT: 5 artikel yang topiknya paling dekat =====
// Skor dari kata yang sama di judul & tag, dibobot seberapa jarang katanya muncul di seluruh artikel
// (kata "persib" / "doomsday" bernilai tinggi, kata umum seperti "musim" / "laga" bernilai kecil). Kategori sama dapat bonus kecil.
// Kurang dari 5? Diisi artikel paling populer 30 hari terakhir (kategori sama dulu), lalu artikel terbaru.
if (!function_exists('rel_words')) {
    function rel_words($s) {
        static $stop = null;
        if ($stop === null) $stop = array_flip(explode(' ', 'yang dan di ke dari untuk dengan ini itu pada dalam akan sudah telah juga atau oleh karena saat jadi bisa ada tak tidak bukan lebih masih baru para usai kembali jelang hingga sampai antara agar tapi namun pun lagi kini setelah sebelum bagi sang kata cara apa siapa mengapa kenapa bagaimana the and for with from into this that vs'));
        $out = [];
        foreach (preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower((string)$s), -1, PREG_SPLIT_NO_EMPTY) as $w) {
            if (isset($stop[$w])) continue;
            if (mb_strlen($w) < 3 && !preg_match('/\d/', $w)) continue;
            $out[$w] = true;
        }
        return $out;
    }
}
$related = []; $rel_n = 0;
try {
    $cands = [];
    foreach ([
        "SELECT p.id, p.slug, p.title, p.category, p.tags, p.featured_image, p.created_at, a.slug AS author_slug, a.name AS author_name, a.avatar AS author_avatar, a.verified AS author_verified
            FROM posts p LEFT JOIN authors a ON a.id = p.author_id WHERE p.status = 'published' AND p.id <> ? ORDER BY p.created_at DESC, p.id DESC LIMIT 400",
        "SELECT p.id, p.slug, p.title, p.category, p.tags, p.featured_image, p.created_at, a.slug AS author_slug, a.name AS author_name, a.avatar AS author_avatar
            FROM posts p LEFT JOIN authors a ON a.id = p.author_id WHERE p.status = 'published' AND p.id <> ? ORDER BY p.created_at DESC, p.id DESC LIMIT 400",
        "SELECT * FROM posts WHERE status = 'published' AND id <> ? ORDER BY created_at DESC, id DESC LIMIT 400",
    ] as $sql_rel) {
        try { $q = $pdo->prepare($sql_rel); $q->execute([(int)$post['id']]); $cands = $q->fetchAll(); break; }
        catch (Throwable $e) { $cands = []; }
    }
    if ($cands) {
        $cur_cat  = mb_strtolower(trim((string)($post['category'] ?? '')));
        $cur_tags = array_map('mb_strtolower', seo_ai_tags_array($post['tags'] ?? ''));
        $cur_tw   = rel_words($post['title']);
        $cur_all  = $cur_tw + rel_words(implode(' ', $cur_tags));
        $info = []; $df = [];
        foreach ($cands as $k => $c) {
            $tg = array_map('mb_strtolower', seo_ai_tags_array($c['tags'] ?? ''));
            $tw = rel_words($c['title']);
            $gw = rel_words(implode(' ', $tg));
            $info[$k] = [$tw, $gw, $tg];
            foreach ($tw + $gw as $w => $_) $df[$w] = ($df[$w] ?? 0) + 1;
        }
        $N = count($cands) + 1;
        $scored = [];
        foreach ($cands as $k => $c) {
            [$tw, $gw, $tg] = $info[$k];
            $sc = 0.0;
            foreach ($cur_all as $w => $_) {
                if (!isset($tw[$w]) && !isset($gw[$w])) continue;
                $idf = log(($N + 1) / (($df[$w] ?? 0) + 1));
                if ($idf > 0) $sc += $idf * ((isset($cur_tw[$w]) && isset($tw[$w])) ? 1.5 : 1.0);
            }
            $sc += 1.2 * count(array_intersect($cur_tags, $tg));
            if ($cur_cat !== '' && mb_strtolower(trim((string)($c['category'] ?? ''))) === $cur_cat) $sc += 0.8;
            if ($sc >= 1.5) $scored[] = [$sc, $k];
        }
        // skor tertinggi dulu; skor sama -> yang lebih baru ($k kecil = lebih baru)
        usort($scored, function ($a, $b) { return ($b[0] <=> $a[0]) ?: ($a[1] <=> $b[1]); });
        $pick = [];
        foreach ($scored as $r) { if (count($pick) >= 5) break; $pick[$r[1]] = true; }
        $rel_n = count($pick);
        if (count($pick) < 5) {
            $views = [];
            try {
                $vq = $pdo->prepare("SELECT post_id, COUNT(*) FROM post_views WHERE viewed_at >= ? GROUP BY post_id");
                $vq->execute([date('Y-m-d H:i:s', strtotime('-30 days'))]);
                $views = $vq->fetchAll(PDO::FETCH_KEY_PAIR);
            } catch (Throwable $e) { $views = []; }
            $order = array_keys($cands);
            usort($order, function ($a, $b) use ($cands, $views, $cur_cat) {
                $ca = (int)($cur_cat !== '' && mb_strtolower(trim((string)($cands[$a]['category'] ?? ''))) === $cur_cat);
                $cb = (int)($cur_cat !== '' && mb_strtolower(trim((string)($cands[$b]['category'] ?? ''))) === $cur_cat);
                if ($ca !== $cb) return $cb - $ca;
                $va = (int)($views[$cands[$a]['id']] ?? 0);
                $vb = (int)($views[$cands[$b]['id']] ?? 0);
                if ($va !== $vb) return $vb - $va;
                return $a - $b;
            });
            foreach ($order as $k) { if (count($pick) >= 5) break; $pick[$k] = true; }
        }
        foreach (array_keys($pick) as $k) $related[] = $cands[$k];
    }
} catch (Throwable $e) { $related = []; }
$rel_base = rtrim(SEO_BLOG_PATH, '/') . '/';
$rel_cat_slug = trim(preg_replace('/[^\p{L}\p{N}]+/u', '-', mb_strtolower(trim((string)($post['category'] ?? '')))), '-');

// AUTHOR: nama + foto profil + link ke halaman author (kalau tabel authors / author_id belum ada, pakai kolom lama posts.author)
$au_name = trim((string)($post['author'] ?? ''));
$au_slug = ''; $au_avatar = '';
$au_verified = true;   // artikel lama tanpa data author / kolom verified belum ada: tampil seperti sebelumnya
if (!empty($post['author_id'])) {
    // Coba dengan kolom verified dulu, kalau gagal (kolom belum dibuat) pakai query tanpa verified
    foreach (["SELECT name, slug, avatar, verified FROM authors WHERE id = ?", "SELECT name, slug, avatar FROM authors WHERE id = ?"] as $sql_au) {
        try {
            $st_au = $pdo->prepare($sql_au);
            $st_au->execute([(int)$post['author_id']]);
            if ($row_au = $st_au->fetch()) {
                if (trim((string)$row_au['name']) !== '') $au_name = trim((string)$row_au['name']);
                $au_slug   = trim((string)$row_au['slug']);
                $au_avatar = trim((string)($row_au['avatar'] ?? ''));
                if (isset($row_au['verified'])) $au_verified = ((int)$row_au['verified'] === 1);
            }
            break;
        } catch (Throwable $e) { /* coba query yang lebih sederhana */ }
    }
}
$au_href    = $au_slug !== '' ? '/author/' . rawurlencode($au_slug) : '';
$au_initial = $au_name !== '' ? mb_strtoupper(mb_substr($au_name, 0, 1)) : '?';

// Estimasi waktu baca (±200 kata per menit)
$plain = trim(strip_tags($post['content']));
$word_count = $plain === '' ? 0 : count(preg_split('/\s+/u', $plain, -1, PREG_SPLIT_NO_EMPTY));
$read_minutes = max(1, (int) ceil($word_count / 200));

// ===== SEO: semua diambil dari isian artikel (judul, ringkasan, slug, cover), tidak ada input tambahan =====
$post_url    = seo_post_url($post['slug']);
$seo_desc    = seo_describe($post['excerpt'] !== '' ? $post['excerpt'] : $post['content'], 160);
$seo_image   = seo_abs_image($post['featured_image'] ?? '');
$pub_ts      = strtotime($post['published_at'] ?: $post['created_at']);
$mod_ts      = !empty($post['updated_at']) ? strtotime($post['updated_at']) : $pub_ts;   // pakai kolom updated_at kalau ada
$pub_iso     = date('c', $pub_ts);
$mod_iso     = date('c', max($mod_ts, $pub_ts));
$article_html = seo_enhance_content($post['content'], $post['title']);
// ===== Foto dari link: dikecilkan + diubah ke WebP otomatis lewat wsrv.nl (gratis, tanpa simpan file di hosting) =====
// Matikan dengan mengubah true jadi false kalau suatu saat bermasalah. Kalau foto gagal dimuat lewat wsrv.nl, otomatis pakai link aslinya.
if (!defined('IMG_PROXY')) define('IMG_PROXY', true);
if (!function_exists('img_fast')) {
    function img_fast($url, $w = 1400) {
        if (!IMG_PROXY || !preg_match('#^https?://#i', $url)) return $url;                 // foto lokal / data-URI: biarkan
        if (preg_match('#^https?://(wsrv\.nl|images\.weserv\.nl)/#i', $url)) return $url;  // sudah lewat proxy
        if (preg_match('/\.(gif|svg)(\?|$)/i', $url)) return $url;                         // GIF animasi & SVG: biarkan
        return 'https://wsrv.nl/?url=' . rawurlencode($url) . '&w=' . (int)$w . '&we&q=82&output=webp';
    }
}
// Foto di isi artikel: dikompres + dimuat malas (baru diunduh saat hampir terlihat)
$article_html = preg_replace_callback('/<img\b[^>]*>/i', function ($m) {
    $tag = $m[0];
    if (preg_match('/\bsrc=(["\'])(.*?)\1/i', $tag, $sm)) {
        $orig = html_entity_decode($sm[2], ENT_QUOTES);
        $fast = img_fast($orig, 1400);
        if ($fast !== $orig) {
            $tag = str_replace($sm[0], 'src="' . htmlspecialchars($fast, ENT_QUOTES) . '" data-o="' . htmlspecialchars($orig, ENT_QUOTES) . '" onerror="this.onerror=null;this.src=this.dataset.o"', $tag);
        }
    }
    if (stripos($tag, 'loading=') === false)  $tag = preg_replace('/<img\b/i', '<img loading="lazy"', $tag, 1);
    if (stripos($tag, 'decoding=') === false) $tag = preg_replace('/<img\b/i', '<img decoding="async"', $tag, 1);
    return $tag;
}, $article_html);

// Tambahkan kredit sumber khusus gambar di dalam isi artikel (thumbnail tidak disentuh).
$article_html = preg_replace_callback('/<img\b[^>]*>/i', function ($m) {
    $tag = $m[0];
    $source = '';
    if (preg_match('/\bdata-source=(\"|\')(.*?)\1/i', $tag, $sm)) {
        $source = trim(html_entity_decode($sm[2], ENT_QUOTES));
    }
    // Pakai link asli (data-o) dulu, karena src sudah diganti ke wsrv.nl oleh proses kompres di atas
    if ($source === '' && (preg_match('/\bdata-o=(\"|\')(.*?)\1/i', $tag, $sm) || preg_match('/\bsrc=(\"|\')(.*?)\1/i', $tag, $sm))) {
        $url = html_entity_decode($sm[2], ENT_QUOTES);
        $host = parse_url($url, PHP_URL_HOST);
        if ($host) {
            $host = preg_replace('/^www\./i', '', $host);
            $parts = explode('.', $host);
            if (count($parts) > 2) array_pop($parts);
            $source = ucwords(str_replace(['-', '_'], ' ', implode('.', $parts)));
        }
    }
    if ($source === '') return $tag;
    $safe = htmlspecialchars($source, ENT_QUOTES, 'UTF-8');
    return '<figure class="article-photo">' . $tag . '<figcaption class="article-photo-source">Sumber: ' . $safe . '</figcaption></figure>';
}, $article_html);

// Judul SEO (untuk <title> Google) & tag: diisi di admin; kalau kosong pakai judul artikel
$seo_title = trim((string)($post['seo_title'] ?? ''));
$title_tag = $seo_title !== '' ? $seo_title : $post['title'];
$tags_arr  = seo_ai_tags_array($post['tags'] ?? '');

// Tag tambahan di <head>: tag artikel, alt gambar untuk kartu share, izin gambar besar di Google Discover
$seo_extra = '';
foreach ($tags_arr as $t) $seo_extra .= '<meta property="article:tag" content="' . htmlspecialchars($t, ENT_QUOTES) . '">' . "\n";
if ($seo_image) {
    $seo_extra .= '<meta property="og:image:alt" content="' . htmlspecialchars($post['title'], ENT_QUOTES) . '">' . "\n";
    $seo_extra .= '<meta name="twitter:image:alt" content="' . htmlspecialchars($post['title'], ENT_QUOTES) . '">' . "\n";
}
$seo_extra .= '<meta name="robots" content="index,follow,max-image-preview:large,max-snippet:-1,max-video-preview:-1">' . "\n";

$ld_article = [
    '@context'         => 'https://schema.org',
    '@type'            => 'BlogPosting',
    'mainEntityOfPage' => ['@type' => 'WebPage', '@id' => $post_url],
    'headline'         => mb_substr($post['title'], 0, 110),
    'description'      => $seo_desc,
    'datePublished'    => $pub_iso,
    'dateModified'     => $mod_iso,
    'author'           => array_filter(['@type' => 'Person', 'name' => $au_name, 'url' => seo_base_url() . ($au_href !== '' ? $au_href : '/'), 'image' => $au_avatar !== '' ? $au_avatar : null]),
    'inLanguage'       => 'id-ID',
    'wordCount'        => $word_count,
];
if ($seo_image) $ld_article['image'] = [$seo_image];
if ($tags_arr) $ld_article['keywords'] = implode(', ', $tags_arr);
$ld_article['publisher'] = ['@type' => 'Person', 'name' => $au_name, 'url' => seo_base_url() . ($au_href !== '' ? $au_href : '/')];
$ld_article['isAccessibleForFree'] = true;
if (!empty($post['category'])) $ld_article['articleSection'] = $post['category'];

$ld_breadcrumb = [
    '@context' => 'https://schema.org',
    '@type'    => 'BreadcrumbList',
    'itemListElement' => [
        ['@type' => 'ListItem', 'position' => 1, 'name' => 'Beranda', 'item' => seo_base_url() . '/'],
        ['@type' => 'ListItem', 'position' => 2, 'name' => 'Blog',    'item' => seo_base_url() . SEO_BLOG_PATH],
        ['@type' => 'ListItem', 'position' => 3, 'name' => $post['title'], 'item' => $post_url],
    ],
];

// header.php dijalankan lewat buffer supaya tag SEO bisa masuk ke <head> tanpa mengubah header.php
ob_start();
include '../includes/header.php';
$seo_head = seo_tags([
    'title'       => seo_page_title($title_tag),
    'og_title'    => $post['title'],
    'description' => $seo_desc,
    'url'         => $post_url,
    'image'       => $seo_image,
    'type'        => 'article',
    'published'   => $pub_iso,
    'modified'    => $mod_iso,
    'section'     => $post['category'] ?? '',
    'author'      => $au_name,
    'json_ld'     => [$ld_article, $ld_breadcrumb],
]);
if (is_string($seo_head)) $seo_head .= $seo_extra;
echo seo_inject(ob_get_clean(), $seo_head);
?>

<style>
    /* ==========================================================================
       READ PAGE — EDITORIAL BRUTALIST PRO (satu tema dengan Journal index)
       ========================================================================== */
    :root {
        --font-heading: 'Helvetica Neue', Helvetica, Arial, sans-serif;
        --font-body: monospace;
        --font-reading: Georgia, 'Iowan Old Style', 'Palatino Linotype', 'Times New Roman', serif;
        --text-main: #111111;
        --text-muted: #666666;
        --accent-color: #ff3300;
        --surface-color: #ffffff;
        --border-color: #e5e5e5;
        --border-dark: #111111;
        --ease-out: cubic-bezier(0.16, 1, 0.3, 1);
    }

    body { background-color: var(--surface-color); }
    .article-body h2[id], .article-body h3[id] { scroll-margin-top: 90px; }

    /* ANIMASI (fill-mode "backwards" supaya konten tetap terlihat kalau animasi gagal) */
    @keyframes rdFadeUp   { from { opacity: 0; transform: translateY(24px); } to { opacity: 1; transform: translateY(0); } }
        @keyframes rdSlideUp  { from { transform: translateY(105%); } to { transform: translateY(0); } }

    /* Progress bar baca */
    .read-progress {
        position: fixed; top: 0; left: 0;
        width: 100%; height: 4px;
        background: var(--accent-color);
        transform: scaleX(0); transform-origin: left;
        z-index: 1100; pointer-events: none;
    }

    /* =========================================================
       HERO ARTIKEL (pola titik seperti halaman Journal)
       ========================================================= */
    .read-hero {
        position: relative;
        padding: 70px 5% 60px;
        border-bottom: 2px solid var(--border-dark);
        background-color: var(--surface-color);
        overflow: hidden;
    }

    .hero-bg-pattern {
        position: absolute; top: 0; left: 0; width: 100%; height: 100%;
        background-image: radial-gradient(var(--border-color) 1.5px, transparent 1.5px);
        background-size: 30px 30px;
        opacity: 0.6; z-index: 0; pointer-events: none;
    }

    .read-hero-inner {
        position: relative; z-index: 2;
        max-width: 900px; margin: 0 auto;
    }

    /* Tombol Kembali */
    .back-btn {
        display: inline-flex; align-items: center; gap: 10px;
        font-family: var(--font-body); font-size: 13px; font-weight: 700;
        text-transform: uppercase; letter-spacing: 2px;
        color: var(--text-main); text-decoration: none;
        background: var(--surface-color);
        border: 2px solid var(--border-dark);
        padding: 10px 20px; margin-bottom: 50px;
        transition: 0.3s ease;
        box-shadow: 4px 4px 0 var(--border-dark);
    }
    .back-btn:hover { transform: translate(-3px, -3px); box-shadow: 7px 7px 0 var(--accent-color); color: var(--accent-color); }
    .back-btn:active { transform: translate(2px, 2px); box-shadow: 2px 2px 0 var(--border-dark); }

    .article-tags {
        display: flex; flex-wrap: wrap; gap: 10px;
        margin-bottom: 25px;
    }

    .article-meta {
        display: inline-block;
        font-family: var(--font-body); font-size: 12px; font-weight: 700;
        text-transform: uppercase; letter-spacing: 2px;
        color: var(--surface-color); background: var(--text-main);
        padding: 7px 14px; border: 2px solid var(--border-dark);
    }
    .article-meta.outline { color: var(--text-main); background: var(--surface-color); }

    /* Judul "naik" dari bawah garis */
    .article-title-wrap { overflow: hidden; padding-bottom: 8px; margin-bottom: 24px; }

    .article-title {
        font-family: var(--font-heading);
        font-size: clamp(36px, 8vw, 80px);
        font-weight: 900; line-height: 0.98;
        letter-spacing: -0.035em;
        color: var(--text-main); margin: 0;
        text-transform: uppercase;
        overflow-wrap: break-word; word-wrap: break-word;
        animation: rdSlideUp 1s var(--ease-out) 0.2s backwards;
    }

    .article-excerpt {
        font-family: var(--font-body);
        font-size: clamp(16px, 2.6vw, 20px);
        color: var(--text-muted);
        max-width: 720px; margin: 0 0 35px 0;
        line-height: 1.7;
        border-left: 4px solid var(--accent-color);
        padding-left: 20px;
        animation: rdFadeUp 1s var(--ease-out) 0.4s backwards;
    }

    .article-author-date {
        font-family: var(--font-body); font-size: 13px; font-weight: 700;
        text-transform: uppercase; letter-spacing: 2px;
        color: var(--text-main);
        border-top: 2px solid var(--border-dark);
        border-bottom: 2px solid var(--border-dark);
        padding: 18px 0;
        display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px 20px;
    }
    .article-author-date .sep { color: var(--accent-color); }
    .read-author { display: inline-flex; align-items: center; gap: 12px; min-width: 0; max-width: 100%; color: var(--text-main); text-decoration: none; -webkit-tap-highlight-color: transparent; }
    .read-author .ra-by { color: var(--text-muted); font-weight: 700; }
    .read-author .ra-av {
        width: 40px; height: 40px; border-radius: 50%; flex: none; overflow: hidden;
        border: 2px solid var(--border-dark); background: #f3f3f3;
        display: inline-flex; align-items: center; justify-content: center;
        font-family: var(--font-heading); font-weight: 900; font-size: 16px; letter-spacing: 0;
    }
    .read-author .ra-av img { width: 100%; height: 100%; object-fit: cover; display: block; }
    .read-author .fr-vf { width: 18px; height: 18px; margin-left: 8px; vertical-align: -4px; }
    .read-author .ra-nm { border-bottom: 2px solid transparent; overflow-wrap: anywhere; transition: 0.2s; }
    a.read-author:hover .ra-nm, a.read-author:focus-visible .ra-nm { color: var(--accent-color); border-bottom-color: var(--accent-color); }
    @media (max-width: 600px) { .read-author { gap: 10px; } .read-author .ra-av { width: 36px; height: 36px; } }
    .article-author-date .right { display: flex; gap: 14px; align-items: center; flex-wrap: wrap; }

    /* =========================================================
       ISI ARTIKEL
       ========================================================= */
    .article-wrapper {
        max-width: 900px; margin: 0 auto;
        padding: 60px 5% 40px;
    }

    .article-cover-wrapper {
        width: 100%; max-width: 720px; margin: 0 auto 60px; position: relative;
    }
    /* Rasio cover diseragamkan. Ubah di sini kalau mau: 16 / 9, 3 / 2, 4 / 3 */
    .article-cover-wrapper { --img-ratio: 16 / 9; }
    .article-cover {
        width: 100%; height: auto; aspect-ratio: var(--img-ratio);
        object-fit: cover; object-position: center;
        border: 2px solid var(--border-dark);
        box-shadow: 12px 12px 0 var(--border-dark);
        filter: grayscale(100%);
        transition: 0.5s cubic-bezier(0.25, 1, 0.5, 1);
        display: block;
    }
    .article-cover-wrapper:hover .article-cover {
        filter: grayscale(0%);
        transform: translate(-5px, -5px);
        box-shadow: 17px 17px 0 var(--accent-color);
    }

    /* Kolom baca dibatasi biar baris tidak kepanjangan (lebih enak dibaca) */
    .article-body {
        font-family: var(--font-reading);
        font-size: 20px; line-height: 1.8;
        color: #1a1a1a;
        max-width: 720px; margin: 0 auto;
        overflow-wrap: break-word; word-wrap: break-word;
    }

    .article-body p { margin: 0 0 28px 0; font-weight: 400; }

    /* Rata kiri-kanan (justify) ala novel; tetap rapi karena ada pemenggalan kata otomatis */
    .article-body p, .article-body li {
        text-align: justify;
        text-justify: inter-word;
        -webkit-hyphens: auto; hyphens: auto;
        hyphenate-limit-chars: 6 3 3;
    }

    /* Huruf pertama paragraf pertama — sentuhan editorial */
    .article-body > p:first-of-type::first-letter {
        font-family: var(--font-heading);
        font-weight: 900; font-size: 4.2em;
        float: left; line-height: 0.8;
        padding: 8px 12px 0 0;
        color: var(--accent-color);
    }

    .article-body h1, .article-body h2 {
        font-family: var(--font-heading);
        font-size: clamp(26px, 5vw, 38px);
        font-weight: 900; margin: 64px 0 24px 0;
        line-height: 1.15; color: var(--text-main);
        text-transform: uppercase; letter-spacing: -1px;
        border-bottom: 2px solid var(--border-dark);
        padding-bottom: 10px;
    }

    .article-body h3 {
        font-family: var(--font-heading);
        font-size: clamp(21px, 3.5vw, 26px);
        font-weight: 800; margin: 44px 0 18px 0;
        text-transform: uppercase; line-height: 1.25;
    }

    .article-body h4 {
        font-family: var(--font-body);
        font-size: 15px; font-weight: 700;
        letter-spacing: 2px; text-transform: uppercase;
        margin: 36px 0 14px 0;
    }

    /* Foto isi: rasio bebas, tapi tidak boleh melebihi lebar kolom / tinggi maksimal.
       Kalau terlalu tinggi, ukurannya diperkecil proporsional (tidak dipotong). */
    .article-body img {
        width: auto !important; height: auto !important;
        max-width: 100%; max-height: min(550px, 80vh);
        margin: 40px auto; display: block;
        border: 2px solid var(--border-dark);
        box-shadow: 8px 8px 0 var(--border-dark);
    }

    .article-body .article-photo { margin: 40px 0; text-align: center; }
    .article-body .article-photo img { margin: 0 auto 9px; }
    .article-body .article-photo-source { color: var(--text-muted); font-size: 12px; line-height: 1.5; text-align: left; }

    .article-body iframe, .article-body video {
        max-width: 100%; margin: 40px 0; display: block;
        border: 2px solid var(--border-dark);
        box-shadow: 8px 8px 0 var(--border-dark);
    }
    .article-body iframe.ql-video { width: 100%; aspect-ratio: 16 / 9; height: auto; }

    .article-body blockquote {
        font-family: var(--font-heading);
        font-size: clamp(21px, 3.6vw, 28px);
        font-weight: 800; letter-spacing: -0.5px;
        color: var(--text-main);
        border-left: 6px solid var(--accent-color);
        padding: 20px 20px 20px 28px;
        margin: 48px 0; line-height: 1.4;
        background: #f9f9f9;
    }

    .article-body ul, .article-body ol { margin: 0 0 28px 0; padding-left: 26px; }
    .article-body li { margin-bottom: 12px; }
    .article-body li::marker { color: var(--accent-color); font-weight: 700; }

    .article-body a {
        color: var(--text-main); text-decoration: none;
        border-bottom: 2px solid var(--accent-color);
        font-weight: 700; transition: 0.3s;
    }
    .article-body a:hover { color: var(--surface-color); background-color: var(--accent-color); }

    .article-body hr { border: none; border-top: 2px solid var(--border-dark); margin: 50px 0; }

    /* Kode (inline & blok) */
    .article-body code {
        font-family: var(--font-body); font-size: 0.85em;
        background: #f0f0f0; border: 1px solid var(--border-color);
        padding: 2px 6px;
    }
    .article-body pre {
        font-family: var(--font-body); font-size: 14px; line-height: 1.6;
        background: var(--text-main); color: #f5f5f5;
        border: 2px solid var(--border-dark);
        box-shadow: 8px 8px 0 var(--accent-color);
        padding: 22px 24px; margin: 40px 0;
        overflow-x: auto; white-space: pre;
    }
    .article-body pre code { background: none; border: none; padding: 0; font-size: inherit; color: inherit; }

    /* Tabel */
    .article-body table { width: 100%; border-collapse: collapse; margin: 40px 0; font-size: 16px; display: block; overflow-x: auto; }
    .article-body th, .article-body td { border: 2px solid var(--border-dark); padding: 10px 14px; text-align: left; }
    .article-body th { background: var(--text-main); color: var(--surface-color); font-family: var(--font-body); text-transform: uppercase; font-size: 12px; letter-spacing: 1px; }

    /* Tabel dari editor (dibungkus .fr-table-wrap): geser ke samping di layar kecil, tidak pernah melebar keluar halaman */
    .article-body .fr-table-wrap {
        margin: 40px 0; max-width: 100%; width: 100%; /* kotak selalu selebar artikel */
        overflow-x: auto; -webkit-overflow-scrolling: touch;
        background: var(--surface-color);
        border: 2px solid var(--border-dark);
        box-shadow: 8px 8px 0 var(--border-dark);
    }
    .article-body .fr-table-wrap table { display: table; width: auto; min-width: 100%; margin: 0; border-collapse: collapse; font-size: 16px; line-height: 1.5; table-layout: auto !important; }
    /* Buang lebar paksaan dari editor (colgroup / style width) supaya lebar kolom ngikut isi */
    .article-body .fr-table-wrap colgroup, .article-body .fr-table-wrap col { width: auto !important; }
    .article-body .fr-table-wrap th[style*="width"], .article-body .fr-table-wrap td[style*="width"] { width: auto !important; }
    .article-body .fr-table-wrap th, .article-body .fr-table-wrap td {
        border: 0; border-right: 1px solid var(--border-dark); border-bottom: 1px solid var(--border-dark);
        padding: 10px 14px; min-width: 64px; max-width: 340px; text-align: left; vertical-align: top;
        -webkit-hyphens: manual; hyphens: manual; overflow-wrap: break-word;
    }
    .article-body .fr-table-wrap th:last-child, .article-body .fr-table-wrap td:last-child { border-right: 0; }
    .article-body .fr-table-wrap tr:last-child td { border-bottom: 0; }
    .article-body .fr-table-wrap tbody tr:nth-child(even) td { background: #f7f7f7; }
    @media (max-width: 600px) {
        .article-body .fr-table-wrap { box-shadow: 5px 5px 0 var(--border-dark); }
        .article-body .fr-table-wrap table { font-size: 15px; }
        .article-body .fr-table-wrap th, .article-body .fr-table-wrap td { padding: 9px 11px; min-width: 60px; max-width: 240px; }
    }

    /* Perataan & ukuran dari editor Quill */
    .article-body .ql-align-center  { text-align: center; }
    .article-body .ql-align-right   { text-align: right; }
    .article-body .ql-align-justify { text-align: justify; }
    .article-body .ql-size-small { font-size: 0.8em; }
    .article-body .ql-size-large { font-size: 1.3em; }
    .article-body .ql-size-huge  { font-size: 1.7em; }

    /* =========================================================
       NAVIGASI PREV / NEXT
       ========================================================= */
    .post-nav-section {
        max-width: 900px; margin: 0 auto;
        padding: 20px 5% 30px;
    }

    .post-nav-label {
        font-family: var(--font-body); font-size: 12px; font-weight: 700;
        text-transform: uppercase; letter-spacing: 2px;
        margin-bottom: 25px; padding-top: 30px;
        border-top: 2px solid var(--border-dark);
        display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;
    }
    .post-nav-label b { background: var(--border-dark); color: var(--surface-color); padding: 8px 16px; font-weight: 700; }
    .post-nav-label a { color: var(--text-muted); text-decoration: none; border-bottom: 2px solid var(--accent-color); padding-bottom: 2px; transition: 0.3s; }
    .post-nav-label a:hover { color: var(--accent-color); }

    .post-nav-block[hidden] { display: none; }
    .post-nav { display: grid; grid-template-columns: 1fr; gap: 24px; }
    @media (min-width: 768px) { .post-nav { grid-template-columns: 1fr 1fr; gap: 30px; } }

    .post-nav-card {
        display: flex; flex-direction: column; gap: 14px;
        padding: 26px 26px 28px;
        border: 2px solid var(--border-dark);
        background: var(--surface-color);
        color: var(--text-main); text-decoration: none;
        box-shadow: 6px 6px 0 var(--border-dark);
        transition: transform 0.3s ease, box-shadow 0.3s ease, background 0.3s ease;
        min-width: 0;
    }
    .post-nav-card:hover { transform: translate(-3px, -3px); box-shadow: 9px 9px 0 var(--accent-color); background: #fafafa; }
    .post-nav-card:active { transform: translate(2px, 2px); box-shadow: 2px 2px 0 var(--border-dark); }

    .post-nav-card.next { text-align: right; align-items: flex-end; }

    .post-nav-dir {
        font-family: var(--font-body); font-size: 12px; font-weight: 700;
        text-transform: uppercase; letter-spacing: 2px;
        color: var(--accent-color);
    }
    .post-nav-cat {
        display: inline-block; align-self: inherit;
        padding: 3px 9px; border: 2px solid var(--border-dark);
        font-family: var(--font-body); font-size: 11px; font-weight: 700;
        letter-spacing: 1px; text-transform: uppercase;
        transition: 0.3s;
    }
    .post-nav-card:hover .post-nav-cat { background: var(--border-dark); color: var(--surface-color); }

    .post-nav-title {
        font-family: var(--font-heading);
        font-size: clamp(20px, 3vw, 26px);
        font-weight: 800; line-height: 1.2; letter-spacing: -0.5px;
        margin: 0;
        display: -webkit-box; -webkit-line-clamp: 3; -webkit-box-orient: vertical; overflow: hidden;
        overflow-wrap: break-word;
    }

    .post-nav-empty {
        display: none;
        padding: 26px; border: 2px dashed var(--border-color);
        font-family: var(--font-body); font-size: 12px; font-weight: 700;
        text-transform: uppercase; letter-spacing: 2px; color: var(--text-muted);
        align-items: center; justify-content: center; text-align: center;
    }
    @media (min-width: 768px) { .post-nav-empty { display: flex; } }

    .post-nav-hint {
        display: none;
        margin-top: 26px; text-align: center;
        font-family: var(--font-body); font-size: 11px; letter-spacing: 2px;
        text-transform: uppercase; color: var(--text-muted);
    }
    @media (min-width: 992px) { .post-nav-hint { display: block; } }
    .post-nav-hint kbd { border: 2px solid var(--border-dark); padding: 1px 7px; font-family: var(--font-body); font-weight: 700; color: var(--text-main); }

    /* Responsif */
    @media (max-width: 600px) {
        .read-hero { padding: 50px 5% 45px; }
        .back-btn { margin-bottom: 36px; }
        .article-wrapper { padding-top: 40px; }
        .article-body { font-size: 18px; line-height: 1.8; }
        .article-body > p:first-of-type::first-letter { font-size: 3.6em; }
        .article-body img, .article-body pre, .article-body iframe { box-shadow: 5px 5px 0 var(--border-dark); }
        .article-body pre { box-shadow: 5px 5px 0 var(--accent-color); }
        .article-cover { box-shadow: 7px 7px 0 var(--border-dark); }
        .article-author-date { flex-direction: column; align-items: flex-start; }
    }

    /* Hormati pengaturan "kurangi gerakan" */
    /* "Kurangi gerakan" aktif (sering terjadi di PC/Windows): tanpa geser/naik, tapi tetap ada fade lembut
       supaya halaman tidak terasa "mati" */
    @keyframes rdFadeOnly { from { opacity: 0; } to { opacity: 1; } }
    @media (prefers-reduced-motion: reduce) {
        .article-title, .article-excerpt { animation: rdFadeOnly 0.7s ease-out backwards; }
    }
    /* =========================================================
       TAG + BAGIKAN (ikon saja)
       ========================================================= */
    .pf-wrap { max-width: 900px; margin: 0 auto; padding: 0 5% 10px; }
    .pf-inner { max-width: 720px; margin: 0 auto; padding-top: 8px; }

    /* Tag: pil kecil yang turun ke baris berikutnya (tanpa geser) */
    .pf-chips { display: flex; flex-wrap: wrap; gap: 6px; margin-bottom: 30px; }
    .pf-chip {
        flex-shrink: 0; white-space: nowrap;
        font-family: var(--font-body); font-size: 11px; line-height: 1; letter-spacing: 0;
        color: var(--text-muted); text-decoration: none;
        border: 1px solid #d9d9d9; background: var(--surface-color); padding: 6px 10px; border-radius: 999px;
        transition: color .2s, border-color .2s, background .2s;
    }
    .pf-chip:hover { color: var(--surface-color); background: var(--border-dark); border-color: var(--border-dark); }

    .pf-label { display: block; margin-bottom: 12px; font-family: var(--font-body); font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 2px; color: var(--text-muted); }
    .pf-acts { display: flex; flex-wrap: wrap; gap: 10px; }
    .pf-act {
        display: inline-flex; align-items: center; justify-content: center;
        width: 46px; height: 46px; padding: 0;
        color: var(--text-main); text-decoration: none; background: var(--surface-color);
        border: 2px solid var(--border-dark); box-shadow: 3px 3px 0 var(--border-dark); cursor: pointer;
        transition: transform .2s ease, box-shadow .2s ease, background .2s ease, color .2s ease;
        touch-action: manipulation; -webkit-tap-highlight-color: transparent;
    }
    .pf-act:hover { transform: translate(-1px, -1px); box-shadow: 4px 4px 0 var(--accent-color); }
    .pf-act:active { transform: translate(2px, 2px); box-shadow: 1px 1px 0 var(--border-dark); }
    .pf-act.primary { background: var(--border-dark); color: var(--surface-color); }
    .pf-act[hidden] { display: none; }
    .pf-act svg { width: 20px; height: 20px; display: block; }
    .pf-act svg.st { fill: none; stroke: currentColor; stroke-width: 2; stroke-linecap: round; stroke-linejoin: round; }
    .pf-note { display: block; min-height: 18px; margin-top: 14px; font-family: var(--font-body); font-size: 12px; color: var(--accent-color); }

    /* =========================================================
       BERITA TERKAIT: kartu sama persis dengan halaman Journal (blog/index.php)
       ========================================================= */
    .rel-section { max-width: 900px; margin: 0 auto; padding: 10px 5% 20px; }
    .rel-section .blog-list { border-top: 2px solid var(--border-dark); }
    .rel-section .blog-item {
        display: grid; grid-template-columns: 1fr; gap: 16px;
        padding: 32px 0; border-bottom: 1px solid var(--border-color);
        transition: background 0.4s ease, border-color 0.4s ease;
        position: relative; text-decoration: none; -webkit-tap-highlight-color: transparent;
    }
    @media (min-width: 768px) {
        .rel-section .blog-item { grid-template-columns: 200px minmax(0, 1fr) auto; gap: 40px; align-items: center; padding: 40px 0; }
    }
    .rel-section .blog-img-wrapper { width: 100%; height: 230px; overflow: hidden; border: 2px solid var(--border-dark); box-sizing: border-box; }
    @media (min-width: 768px) { .rel-section .blog-img-wrapper { width: 200px; height: 130px; } }
    .rel-section .blog-img { display: block; width: 100%; height: 100%; object-fit: cover; filter: grayscale(100%); transition: 0.7s cubic-bezier(0.25, 1, 0.5, 1); }
    .rel-section .blog-body { display: flex; flex-direction: column; gap: 16px; min-width: 0; }
    @media (min-width: 768px) { .rel-section .blog-body { gap: 14px; } }
    .rel-section .blog-meta { display: grid; grid-template-columns: auto minmax(0, 1fr) auto; align-items: center; column-gap: 12px; min-width: 0; }
    .rel-section .blog-meta .blog-date   { grid-column: 1; white-space: nowrap; }
    .rel-section .blog-meta .blog-cat    { grid-column: 2; justify-self: center; max-width: 100%; min-width: 0; white-space: normal; text-align: center; line-height: 1.25; overflow-wrap: anywhere; }
    .rel-section .blog-meta .blog-author { grid-column: 3; justify-self: end; max-width: 52vw; min-width: 0; }
    @media (max-width: 600px) {
        .rel-section .blog-meta { column-gap: 8px; }
        .rel-section .blog-meta .blog-date { font-size: 12px; }
        .rel-section .blog-meta .blog-cat { font-size: 10px; letter-spacing: 0.5px; padding: 4px 8px; }
        .rel-section .blog-meta .blog-author { font-size: 11px; letter-spacing: 0; gap: 6px; }
        .rel-section .blog-meta .blog-author .ba-av { width: 20px; height: 20px; }
    }
    @media (max-width: 360px) { .rel-section .blog-meta .blog-author .ba-av { display: none; } }
    .rel-section .blog-date { color: var(--text-muted); font-size: 14px; font-family: var(--font-body); text-transform: uppercase; font-weight: 700; }
    .rel-section .blog-cat {
        display: inline-block; padding: 4px 10px; border: 2px solid var(--border-dark);
        font-family: var(--font-body); font-size: 11px; font-weight: 700; letter-spacing: 1px; text-transform: uppercase;
        color: var(--text-main); transition: 0.3s;
    }
    .rel-section .blog-item-title {
        font-family: var(--font-heading); font-size: clamp(24px, 4vw, 42px); font-weight: 800;
        color: var(--text-main); margin: 0; transition: 0.3s; line-height: 1.1; letter-spacing: -1px;
    }
    .rel-section .blog-arrow { font-size: 40px; color: var(--accent-color); opacity: 0; transform: translateX(-20px); transition: 0.4s ease; font-family: var(--font-body); }
    @media (max-width: 767px) { .rel-section .blog-arrow { display: none; } }
    .rel-section .blog-item:hover, .rel-section .blog-item:active { border-bottom-color: var(--border-dark); background: #fafafa; }
    .rel-section .blog-item:hover .blog-item-title, .rel-section .blog-item:active .blog-item-title { padding-left: 15px; }
    .rel-section .blog-item:hover .blog-arrow, .rel-section .blog-item:active .blog-arrow { opacity: 1; transform: translateX(0); }
    .rel-section .blog-item:hover .blog-img, .rel-section .blog-item:active .blog-img { filter: grayscale(0%); transform: scale(1.05); }
    .rel-section .blog-item:hover .blog-cat, .rel-section .blog-item:active .blog-cat { background: var(--border-dark); color: var(--surface-color); }
    .rel-section .blog-author {
        display: inline-flex; align-items: center; gap: 8px; max-width: 100%;
        font-family: var(--font-body); font-size: 12px; font-weight: 700; letter-spacing: 1px; text-transform: uppercase;
        color: var(--text-main); cursor: pointer; -webkit-tap-highlight-color: transparent;
    }
    .rel-section .blog-author .ba-av {
        width: 22px; height: 22px; border-radius: 50%; flex: none; overflow: hidden;
        border: 2px solid var(--border-dark); background: #f3f3f3;
        display: inline-flex; align-items: center; justify-content: center;
        font-size: 10px; font-weight: 800; line-height: 1;
    }
    .rel-section .blog-author .ba-av img { width: 100%; height: 100%; object-fit: cover; display: block; }
    .rel-section .blog-author .ba-nm { border-bottom: 2px solid transparent; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; transition: 0.2s; }
    .rel-section .blog-author[data-href]:hover .ba-nm, .rel-section .blog-author[data-href]:focus-visible .ba-nm { color: var(--accent-color); border-bottom-color: var(--accent-color); }
    .rel-section .blog-author:not([data-href]) { cursor: inherit; }
    .rel-section .blog-author .fr-vf { margin-left: -2px; width: 15px; height: 15px; vertical-align: middle; flex: none; }
    @media (max-width: 600px) { .rel-section .blog-author .fr-vf { width: 13px; height: 13px; margin-left: -1px; } }
</style>

<div class="read-progress" id="read-progress"></div>

<main>
    <!-- HERO ARTIKEL -->
    <header class="read-hero">
        <div class="hero-bg-pattern"></div>
        <div class="read-hero-inner">
            <a href="/blog/" class="back-btn js-back-index">&larr; Kembali</a>

            <div class="article-tags">
                <?php if (!empty($post['category'])): ?>
                    <span class="article-meta"><?= htmlspecialchars($post['category']) ?></span>
                <?php endif; ?>
                <span class="article-meta outline"><?= $read_minutes ?> Menit Baca</span>
            </div>

            <div class="article-title-wrap">
                <h1 class="article-title"><?= htmlspecialchars($post['title']) ?></h1>
            </div>

            <?php if (!empty($post['excerpt'])): ?>
                <p class="article-excerpt"><?= htmlspecialchars($post['excerpt']) ?></p>
            <?php endif; ?>

            <div class="article-author-date">
                <?php if ($au_name !== ''): ?>
                <<?= $au_href !== '' ? 'a href="' . htmlspecialchars($au_href) . '" title="Lihat semua tulisan ' . htmlspecialchars($au_name, ENT_QUOTES) . '"' : 'span' ?> class="read-author" rel="author">
                    <span class="ra-av"><?php if ($au_avatar !== ''): ?><img src="<?= htmlspecialchars($au_avatar) ?>" alt="" decoding="async"><?php else: ?><?= htmlspecialchars($au_initial) ?><?php endif; ?></span>
                    <span><span class="ra-by">By</span> <span class="ra-nm"><?= htmlspecialchars($au_name) ?></span><?= $au_verified ? fr_verified() : '' ?></span>
                </<?= $au_href !== '' ? 'a' : 'span' ?>>
                <?php endif; ?>
                <span class="right">
                    <span><time datetime="<?= $pub_iso ?>"><?= date('d M Y', $pub_ts) ?></time></span>
                </span>
            </div>
        </div>
    </header>

    <div class="article-wrapper" id="article-wrapper">
        <?php if ($post['featured_image']): ?>
            <div class="article-cover-wrapper">
                <?php
                    $img_src = filter_var($post['featured_image'], FILTER_VALIDATE_URL) ? $post['featured_image'] : '../assets/uploads/' . $post['featured_image'];
                ?>
                <img src="<?= htmlspecialchars(img_fast($img_src, 1440)) ?>" data-o="<?= htmlspecialchars($img_src) ?>" onerror="this.onerror=null;this.src=this.dataset.o" class="article-cover" alt="<?= htmlspecialchars($post['title']) ?>" fetchpriority="high" decoding="async">
            </div>
        <?php endif; ?>

        <!-- ISI ARTIKEL (HTML mentah dari Quill) -->
        <article class="article-body">
            <?= $article_html ?>
        </article>
    </div>

    <!-- TAG + BAGIKAN -->
    <section class="pf-wrap" aria-label="Tag dan bagikan artikel">
        <div class="pf-inner">
            <?php if ($tags_arr): ?>
                <span class="pf-label">Tag</span>
                <div class="pf-chips">
                    <?php foreach (array_slice($tags_arr, 0, 6) as $t): ?>
                        <a class="pf-chip" href="<?= SEO_BLOG_PATH ?>?q=<?= rawurlencode($t) ?>">#<?= htmlspecialchars($t) ?></a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <?php
                $sh_url   = rawurlencode($post_url);
                $sh_title = rawurlencode($post['title']);
                // WhatsApp: judul tebal + link. Kartu (gambar + judul + ringkasan) dibuat WhatsApp sendiri dari tag og: halaman ini
                $sh_wa    = rawurlencode('*' . $post['title'] . "*\n" . $post_url);
            ?>
            <span class="pf-label">Bagikan</span>
            <div class="pf-acts">
                <button type="button" class="pf-act primary" data-n="wa" data-share="whatsapp" aria-label="Bagikan ke WhatsApp" title="WhatsApp">
                    <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2zm5.2 14c-.2.6-1.3 1.2-1.8 1.2-.5.1-1 .2-3.3-.7-2.8-1.2-4.6-4-4.7-4.2-.1-.2-1.1-1.5-1.1-2.8 0-1.4.7-2 1-2.3.2-.3.5-.3.7-.3h.5c.2 0 .4 0 .6.5l.9 2.1c.1.2.1.4 0 .5l-.4.6c-.1.2-.3.3-.1.6.2.3.8 1.3 1.7 2 1.1 1 2.1 1.3 2.4 1.4.3.1.5.1.6-.1l.9-1.1c.2-.3.4-.2.6-.1l2 1c.3.1.5.2.5.3.1.2.1.8-.1 1.4z"/></svg>
                </button>
                <button type="button" class="pf-act" data-n="tg" data-share="telegram" aria-label="Bagikan ke Telegram" title="Telegram">
                    <svg class="st" viewBox="0 0 24 24" aria-hidden="true"><line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg>
                </button>
                <button type="button" class="pf-act" data-n="x" data-share="x" aria-label="Bagikan ke X" title="X">
                    <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M18.244 2.25h3.308l-7.227 8.26 8.502 11.24H16.17l-5.214-6.817L4.99 21.75H1.68l7.73-8.835L1.254 2.25H8.08l4.713 6.231zm-1.161 17.52h1.833L7.084 4.126H5.117z"/></svg>
                </button>
                <button type="button" class="pf-act" data-n="fb" data-share="facebook" aria-label="Bagikan ke Facebook" title="Facebook">
                    <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M13.5 22v-8h2.7l.4-3.2h-3.1V8.8c0-.9.3-1.5 1.6-1.5h1.7V4.4c-.3 0-1.3-.1-2.4-.1-2.4 0-4 1.5-4 4.1v2.4H7.7V14h2.7v8h3.1z"/></svg>
                </button>
                <button type="button" class="pf-act" id="pf-copy" data-share="copy" data-url="<?= htmlspecialchars($post_url) ?>" aria-label="Salin link" title="Salin link">
                    <svg class="st" viewBox="0 0 24 24" aria-hidden="true"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/></svg>
                </button>
                <button type="button" class="pf-act" id="pf-native" hidden aria-label="Bagikan lewat aplikasi lain" title="Lainnya">
                    <svg class="st" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 12v8a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-8"/><polyline points="16 6 12 2 8 6"/><line x1="12" y1="2" x2="12" y2="15"/></svg>
                </button>
            </div>
            <span class="pf-note" id="pf-note" role="status" aria-live="polite"></span>
        </div>
    </section>

    <!-- NAVIGASI ARTIKEL SEBELUMNYA / BERIKUTNYA -->
    <?php
        // Satu kartu navigasi
        $rd_card = function ($p, $dir, $id) {
            $cls = $dir === 'prev' ? 'prev' : 'next';
            $lbl = $dir === 'prev' ? '&larr; Sebelumnya' : 'Berikutnya &rarr;';
            ob_start(); ?>
            <a href="<?= htmlspecialchars($p['slug']) ?>" class="post-nav-card <?= $cls ?>" id="<?= $id ?>" rel="<?= $cls ?>">
                <span class="post-nav-dir"><?= $lbl ?></span>
                <?php if (!empty($p['category'])): ?><span class="post-nav-cat"><?= htmlspecialchars($p['category']) ?></span><?php endif; ?>
                <h3 class="post-nav-title"><?= htmlspecialchars($p['title']) ?></h3>
            </a>
            <?php return ob_get_clean();
        };
        $by = $au_name !== '' ? ' dari ' . htmlspecialchars($au_name) : '';
    ?>
    <nav class="post-nav-section" aria-label="Navigasi artikel">
        <!-- Default: nyambung ke semua artikel (dibuka dari home / blog / link langsung) -->
        <div class="post-nav-block" data-mode="all">
            <div class="post-nav-label">
                <b>Lanjut Baca</b>
                <a href="/blog/" class="js-back-index">Semua Artikel</a>
            </div>
            <div class="post-nav">
                <?= $prev_post ? $rd_card($prev_post, 'prev', 'nav-prev') : '<div class="post-nav-empty">Ini artikel pertama</div>' ?>
                <?= $next_post ? $rd_card($next_post, 'next', 'nav-next') : '<div class="post-nav-empty">Ini artikel terbaru</div>' ?>
            </div>
        </div>

        <?php if ($au_name !== '' && !empty($post['author_id'])): ?>
        <!-- Dibuka dari halaman author: lanjut baca khusus tulisan author ini (diaktifkan JS) -->
        <div class="post-nav-block" data-mode="author" hidden>
            <div class="post-nav-label">
                <b>Lanjut Baca<?= $by ?></b>
                <a href="<?= htmlspecialchars($au_href !== '' ? $au_href : '/blog/') ?>" class="js-back-index">Semua Tulisan</a>
            </div>
            <div class="post-nav">
                <?= $prev_au ? $rd_card($prev_au, 'prev', 'nav-prev-au') : '<div class="post-nav-empty">Ini artikel pertama' . $by . '</div>' ?>
                <?= $next_au ? $rd_card($next_au, 'next', 'nav-next-au') : '<div class="post-nav-empty">Ini artikel terbaru' . $by . '</div>' ?>
            </div>
        </div>
        <?php endif; ?>

        <?php if ($prev_post || $next_post): ?>
            <div class="post-nav-hint">Tips: tekan <kbd>&larr;</kbd> / <kbd>&rarr;</kbd> untuk pindah artikel</div>
        <?php endif; ?>
    </nav>

    <!-- BERITA TERKAIT (kartu sama dengan halaman Journal) -->
    <?php if ($related): ?>
    <section class="rel-section" aria-label="Berita terkait">
        <div class="post-nav-label">
            <b><?= $rel_n > 0 ? 'Berita Terkait' : 'Baca Juga' ?></b>
            <?php if ($rel_cat_slug !== ''): ?><a href="<?= htmlspecialchars($rel_base . 'kategori/' . rawurlencode($rel_cat_slug)) ?>">Semua <?= htmlspecialchars($post['category']) ?></a><?php endif; ?>
        </div>
        <div class="blog-list">
            <?php foreach ($related as $rp): ?>
            <?php
                $r_cat = trim((string)($rp['category'] ?? ''));
                $r_img = !empty($rp['featured_image'])
                    ? (filter_var($rp['featured_image'], FILTER_VALIDATE_URL) ? $rp['featured_image'] : '../assets/uploads/' . $rp['featured_image'])
                    : 'https://images.unsplash.com/photo-1505330622279-bf7d7fc918f4?q=80&w=800&auto=format&fit=crop';
                $r_nm = trim((string)($rp['author_name'] ?? $rp['author'] ?? ''));
                $r_sl = trim((string)($rp['author_slug'] ?? ''));
                $r_av = trim((string)($rp['author_avatar'] ?? ''));
            ?>
            <a href="<?= htmlspecialchars($rel_base . rawurlencode($rp['slug'])) ?>" class="blog-item">
                <div class="blog-img-wrapper">
                    <img src="<?= htmlspecialchars(img_fast($r_img, 480)) ?>" data-o="<?= htmlspecialchars($r_img) ?>" onerror="this.onerror=null;this.src=this.dataset.o" class="blog-img" alt="<?= htmlspecialchars($rp['title']) ?>" loading="lazy" decoding="async">
                </div>
                <div class="blog-body">
                    <div class="blog-meta">
                        <div class="blog-date"><?= date('d M Y', strtotime($rp['created_at'])) ?></div>
                        <?php if ($r_cat !== ''): ?><span class="blog-cat"><?= htmlspecialchars($r_cat) ?></span><?php endif; ?>
                        <?php if ($r_nm !== ''): ?>
                        <span class="blog-author"<?= $r_sl !== '' ? ' role="link" tabindex="0" data-href="' . htmlspecialchars('/author/' . rawurlencode($r_sl)) . '" title="Lihat semua tulisan ' . htmlspecialchars($r_nm, ENT_QUOTES) . '"' : '' ?>>
                            <span class="ba-av"><?php if ($r_av !== ''): ?><img src="<?= htmlspecialchars($r_av) ?>" alt="" loading="lazy" decoding="async"><?php else: ?><?= htmlspecialchars(mb_strtoupper(mb_substr($r_nm, 0, 1))) ?><?php endif; ?></span>
                            <span class="ba-nm"><?= htmlspecialchars($r_nm) ?></span><?= ($rp['author_verified'] ?? 1) ? fr_verified() : '' ?>
                        </span>
                        <?php endif; ?>
                    </div>
                    <h3 class="blog-item-title"><?= htmlspecialchars($rp['title']) ?></h3>
                </div>
                <div class="blog-arrow">&rarr;</div>
            </a>
            <?php endforeach; ?>
        </div>
    </section>
    <?php endif; ?>

    <!-- KOMENTAR: kartu yang membuka halaman komentar artikel ini -->
    <?php
        $kmt_count = 0;
        try {
            $kq = $pdo->prepare("SELECT COUNT(*) FROM comments WHERE post_id = ?");
            $kq->execute([(int)$post['id']]);
            $kmt_count = (int)$kq->fetchColumn();
        } catch (Throwable $e) { /* tabel comments belum dibuat: kartu tetap tampil tanpa angka */ }
    ?>
    <style>
        .kmt-card-wrap { max-width: 900px; margin: 0 auto; padding: 30px 5% 120px; }
        .kmt-card-inner { max-width: 720px; margin: 0 auto; }
        .kmt-card {
            display: block; padding: 22px 22px 24px;
            border: 2px solid var(--border-dark); background: var(--surface-color);
            color: var(--text-main); text-decoration: none;
            box-shadow: 6px 6px 0 var(--border-dark);
            transition: transform .3s ease, box-shadow .3s ease;
            -webkit-tap-highlight-color: transparent;
        }
        .kmt-card:hover { transform: translate(-3px, -3px); box-shadow: 9px 9px 0 var(--accent-color); }
        .kmt-card:active { transform: translate(2px, 2px); box-shadow: 2px 2px 0 var(--border-dark); }
        .kmt-card__top { display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; margin-bottom: 16px; }
        .kmt-card__title { font-family: var(--font-heading); font-size: clamp(20px, 3.4vw, 26px); font-weight: 900; text-transform: uppercase; letter-spacing: -0.02em; }
        .kmt-card__badge { font-family: var(--font-body); font-size: 12px; font-weight: 700; letter-spacing: 1.5px; text-transform: uppercase; background: var(--accent-color); color: #fff; padding: 5px 12px; border: 2px solid var(--border-dark); }
        .kmt-card__fake { display: flex; align-items: center; justify-content: space-between; gap: 12px; min-height: 54px; padding: 0 16px; border: 2px solid var(--border-dark); font-family: var(--font-body); font-size: 15px; color: var(--text-muted); }
        .kmt-card__fake svg { flex: none; color: var(--accent-color); }
    </style>
    <section class="kmt-card-wrap" aria-label="Komentar">
        <div class="kmt-card-inner">
            <a class="kmt-card" href="/komentar/<?= rawurlencode($post['slug']) ?>">
                <div class="kmt-card__top">
                    <span class="kmt-card__title">Berikan Opinimu</span>
                    <?php if ($kmt_count > 0): ?><span class="kmt-card__badge"><?= $kmt_count ?> komentar</span><?php endif; ?>
                </div>
                <div class="kmt-card__fake">
                    <span>Tulis komentar</span>
                    <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" aria-hidden="true"><path d="M2.5 3.2c-.5-.2-1 .3-.8.8l3.1 7.2 9.2.8-9.2.8-3.1 7.2c-.2.5.3 1 .8.8l19-8.2c.4-.2.4-.8 0-1L2.5 3.2z"/></svg>
                </div>
            </a>
        </div>
    </section>
</main>

<script>
(function () {
    // ===== 0. Ingat artikel ini sebagai "terakhir dibaca" supaya halaman Journal bisa kembali ke sini =====
    try {
        var st = JSON.parse(sessionStorage.getItem('frihantara_blog_state')) || {};
        st.slug = <?= json_encode((string)$post['slug'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
        sessionStorage.setItem('frihantara_blog_state', JSON.stringify(st));
    } catch (e) {}

    // ===== 0b. Dibuka dari halaman author? Tombol Kembali balik ke halaman author + sorot artikel terakhir dibaca =====
    var AU_SLUG = <?= json_encode((string)$au_slug, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
    var CUR_SLUG = <?= json_encode((string)$post['slug'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
    var fromAuthor = false;
    try {
        var org = JSON.parse(sessionStorage.getItem('frihantara_origin'));
        if (AU_SLUG && org && org.type === 'author' && org.author === AU_SLUG && org.slug === CUR_SLUG) {
            fromAuthor = true;
            var blkAll = document.querySelector('.post-nav-block[data-mode="all"]');
            var blkAu  = document.querySelector('.post-nav-block[data-mode="author"]');
            if (blkAll && blkAu) { blkAll.hidden = true; blkAu.hidden = false; }
            var ast = JSON.parse(sessionStorage.getItem('frihantara_author_state')) || {};
            ast.author = AU_SLUG; ast.slug = CUR_SLUG;
            sessionStorage.setItem('frihantara_author_state', JSON.stringify(ast));
            var backHref = ast.path || ('/author/' + encodeURIComponent(AU_SLUG));
            Array.prototype.forEach.call(document.querySelectorAll('.js-back-index'), function (a) {
                a.setAttribute('href', backHref);
                a.addEventListener('click', function () {
                    try { sessionStorage.setItem('frihantara_author_return', String(Date.now())); } catch (e) {}
                });
            });
            // Pindah lewat Sebelumnya / Berikutnya: tetap dianggap dibaca dari halaman author
            Array.prototype.forEach.call(document.querySelectorAll('.post-nav-card'), function (a) {
                a.addEventListener('click', function () {
                    try {
                        org.slug = decodeURIComponent((a.getAttribute('href') || '').split('/').pop());
                        sessionStorage.setItem('frihantara_origin', JSON.stringify(org));
                    } catch (e) {}
                });
            });
        }
    } catch (e) {}

    // Tombol Kembali / Semua Artikel: tandai bahwa pembaca sedang kembali, jadi Journal memulihkan
    // kategori, jumlah artikel yang dibuka, dan posisi artikel terakhir dibaca
    if (!fromAuthor) Array.prototype.forEach.call(document.querySelectorAll('.js-back-index'), function (a) {
        a.addEventListener('click', function () {
            try { sessionStorage.setItem('frihantara_blog_return', String(Date.now())); } catch (e) {}
        });
    });

    // ===== 1. Progress bar baca (mengikuti area isi artikel) =====
    var bar = document.getElementById('read-progress');
    var wrapper = document.getElementById('article-wrapper');
    var ticking = false;

    function updateProgress() {
        var rect = wrapper.getBoundingClientRect();
        var total = rect.height - window.innerHeight * 0.6;
        var p = total > 0 ? Math.min(Math.max(-rect.top / total, 0), 1) : 1;
        bar.style.transform = 'scaleX(' + p + ')';
        ticking = false;
    }
    window.addEventListener('scroll', function () {
        if (!ticking) { ticking = true; requestAnimationFrame(updateProgress); }
    }, { passive: true });
    window.addEventListener('resize', updateProgress);
    updateProgress();

    // ===== 2. Pintasan keyboard: panah kiri/kanan pindah artikel =====
    document.addEventListener('keydown', function (e) {
        if (e.altKey || e.ctrlKey || e.metaKey || e.shiftKey) return;
        var t = e.target && e.target.tagName;
        if (t === 'INPUT' || t === 'TEXTAREA' || t === 'SELECT' || (e.target && e.target.isContentEditable)) return;
        var link = null;
        var vis = document.querySelector('.post-nav-block:not([hidden])');
        if (vis && e.key === 'ArrowLeft')  link = vis.querySelector('.post-nav-card.prev');
        if (vis && e.key === 'ArrowRight') link = vis.querySelector('.post-nav-card.next');
        if (link && fromAuthor) {
            try {
                org.slug = decodeURIComponent((link.getAttribute('href') || '').split('/').pop());
                sessionStorage.setItem('frihantara_origin', JSON.stringify(org));
            } catch (x) {}
        }
        if (link) window.location.href = link.getAttribute('href');
    });
})();
</script>

<script>
// Salin link & bagikan. Yang disalin/dibagikan hanya URL artikel (canonical); gambar + judul + ringkasan
// muncul otomatis di WhatsApp/Telegram/dll dari tag og: di <head>.
(function () {
    var copyBtn = document.getElementById('pf-copy');
    var nativeBtn = document.getElementById('pf-native');
    var toast = document.getElementById('pf-note');
    if (!copyBtn) return;
    var url = copyBtn.getAttribute('data-url');
    var title = <?= json_encode((string)$post['title'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
    var timer;

    // Tombol WhatsApp/Telegram/X/Facebook: URL dibuat saat diklik (bukan link di HTML, supaya tidak disembunyikan adblock)
    Array.prototype.forEach.call(document.querySelectorAll('[data-n]'), function (b) {
        b.addEventListener('click', function () {
            var u = encodeURIComponent(url), t = encodeURIComponent(title), n = b.getAttribute('data-n'), go;
            if (n === 'wa') go = 'https://wa.me/?text=' + encodeURIComponent('*' + title + '*\n' + url);
            else if (n === 'tg') go = 'https://t.me/share/url?url=' + u + '&text=' + t;
            else if (n === 'x')  go = 'https://twitter.com/intent/tweet?url=' + u + '&text=' + t;
            else if (n === 'fb') go = 'https://www.facebook.com/sharer/sharer.php?u=' + u;
            if (go) window.open(go, '_blank', 'noopener');
        });
    });

    function say(msg) {
        toast.textContent = msg;
        clearTimeout(timer);
        timer = setTimeout(function () { toast.textContent = ''; }, 2600);
    }
    function legacyCopy(t) {
        return new Promise(function (ok, fail) {
            var ta = document.createElement('textarea');
            ta.value = t; ta.setAttribute('readonly', '');
            ta.style.cssText = 'position:fixed;top:0;left:0;opacity:0;font-size:16px';   // 16px: iOS tidak zoom
            document.body.appendChild(ta);
            ta.focus(); ta.select(); ta.setSelectionRange(0, t.length);
            var done = false;
            try { done = document.execCommand('copy'); } catch (e) {}
            document.body.removeChild(ta);
            done ? ok() : fail();
        });
    }
    function copy(t) {
        if (navigator.clipboard && window.isSecureContext) {
            return navigator.clipboard.writeText(t).catch(function () { return legacyCopy(t); });
        }
        return legacyCopy(t);
    }

    copyBtn.addEventListener('click', function () {
        copy(url).then(function () {
            var old = copyBtn.innerHTML;
            copyBtn.innerHTML = '<svg class="st" viewBox="0 0 24 24" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>';
            say('Link disalin. Tempel di WhatsApp, gambar + judul langsung muncul.');
            setTimeout(function () { copyBtn.innerHTML = old; }, 2200);
        }).catch(function () {
            say('Gagal menyalin. Tekan lama link di bar alamat lalu salin.');
        });
    });

    if (nativeBtn && navigator.share) {
        nativeBtn.hidden = false;
        nativeBtn.addEventListener('click', function () {
            navigator.share({ title: title, url: url }).catch(function () {});
        });
    }
})();
</script>

<script>
// Chip author di kartu berita terkait: klik / Enter membuka halaman author (bukan artikelnya)
(function () {
    function go(e, el) { e.preventDefault(); e.stopPropagation(); location.href = el.getAttribute('data-href'); }
    document.addEventListener('click', function (e) {
        var el = e.target.closest ? e.target.closest('.rel-section .blog-author[data-href]') : null;
        if (el) go(e, el);
    }, true);
    document.addEventListener('keydown', function (e) {
        if (e.key !== 'Enter') return;
        var el = e.target.closest ? e.target.closest('.rel-section .blog-author[data-href]') : null;
        if (el) go(e, el);
    }, true);
})();
</script>

<!-- Statistik kunjungan & klik share (lihat track.php) -->
<script src="/track.js" data-post-id="<?= (int)$post['id'] ?>"></script>

<?php include '../includes/footer.php'; ?>