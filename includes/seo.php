<?php
// includes/seo.php
// Helper SEO bersama: dipakai blog/read.php, blog/sitemap.php, dan halaman admin (create, edit, daftar artikel).
// Satu tempat saja supaya aturan SEO tidak dobel di banyak file.

// Nama situs di judul halaman & schema. Bisa diganti dengan define('SEO_SITE_NAME', '...') di config/database.php
if (!defined('SEO_SITE_NAME')) define('SEO_SITE_NAME', defined('SITE_NAME') ? SITE_NAME : 'Iwa Frihantara');
// Folder blog di URL publik
if (!defined('SEO_BLOG_PATH')) define('SEO_BLOG_PATH', '/blog/');

function seo_h($s) {
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/* ---------------------------------------------------------------
   URL
   --------------------------------------------------------------- */

// Alamat dasar situs (https://domain.com). Disarankan: define('SITE_URL', 'https://domainmu.com') di config.
function seo_base_url() {
    if (defined('SITE_URL') && SITE_URL) return rtrim(SITE_URL, '/');
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
        || (($_SERVER['SERVER_PORT'] ?? '') == 443);
    $host = preg_replace('/[^a-z0-9.\-:]/i', '', $_SERVER['HTTP_HOST'] ?? 'localhost');
    return ($https ? 'https' : 'http') . '://' . $host;
}

function seo_post_url($slug) {
    return seo_base_url() . SEO_BLOG_PATH . rawurlencode($slug);
}

// Gambar cover jadi URL absolut (untuk og:image & schema)
function seo_abs_image($img) {
    $img = trim((string)$img);
    if ($img === '') return null;
    if (preg_match('#^https?://#i', $img)) return $img;
    if (strpos($img, '//') === 0) return 'https:' . $img;
    return seo_base_url() . '/assets/uploads/' . rawurlencode(ltrim($img, '/'));
}

/* ---------------------------------------------------------------
   Slug & deskripsi
   --------------------------------------------------------------- */

// "Belajar PHP Itu Seru!" -> "belajar-php-itu-seru"
function seo_slugify($text) {
    $t = mb_strtolower(trim((string)$text), 'UTF-8');
    if (function_exists('iconv')) {
        $c = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $t);
        if ($c !== false && $c !== '') $t = $c;
    }
    $t = trim(preg_replace('/[^a-z0-9]+/', '-', $t), '-');
    if (strlen($t) > 80) {
        $t = substr($t, 0, 80);
        $p = strrpos($t, '-');
        if ($p !== false && $p > 40) $t = substr($t, 0, $p);
        $t = trim($t, '-');
    }
    return $t;
}

// Pastikan slug unik (kalau kembar jadi slug-2, slug-3, ...). $exclude_id = id artikel yang sedang diedit.
function seo_unique_slug(PDO $pdo, $slug, $exclude_id = 0) {
    $base = $slug !== '' ? $slug : 'artikel';
    $try = $base;
    $n = 2;
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM posts WHERE slug = ? AND id <> ?");
    while (true) {
        $stmt->execute([$try, (int)$exclude_id]);
        if ((int)$stmt->fetchColumn() === 0) return $try;
        $try = $base . '-' . $n++;
        if ($n > 200) return $base . '-' . uniqid();
    }
}

// Teks rapi untuk meta description: tanpa HTML, satu baris, berhenti di akhir kalimat / batas kata (tanpa "...")
function seo_describe($text, $max = 160) {
    $t = html_entity_decode(strip_tags((string)$text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $t = trim((string)preg_replace('/\s+/u', ' ', $t));
    if (mb_strlen($t) <= $max) return $t;

    // 1) akhir kalimat terakhir yang masih muat (minimal 110 karakter supaya tidak kependekan)
    $min = min(110, (int)($max * 0.7));
    $head = mb_substr($t, 0, $max + 1);
    if (preg_match('/^.{' . $min . ',}[.!?](?=\s|$)/us', $head, $m) && mb_strlen($m[0]) <= $max) return $m[0];

    // 2) potong di batas kata, lalu tutup dengan titik
    $c = mb_substr($t, 0, $max - 1);
    if (mb_substr($t, $max - 1, 1) !== ' ') {
        $sp = mb_strrpos($c, ' ');
        if ($sp !== false && $sp > $max * 0.6) $c = mb_substr($c, 0, $sp);
    }
    return preg_replace('/[\s,;:\-\x{2013}\x{2014}.!?\x{2026}]+$/u', '', $c) . '.';
}

/* ---------------------------------------------------------------
   Perbaikan isi artikel (HTML dari Quill)
   --------------------------------------------------------------- */

// Gambar: alt + lazy + async. Iframe video: lazy + title. Subjudul H2/H3: id untuk tautan langsung.
function seo_enhance_content($html, $title) {
    $html = (string)$html;
    $n = 0;
    $html = preg_replace_callback('#<img\b[^>]*>#i', function ($m) use ($title, &$n) {
        $n++;
        $tag = $m[0];
        if (!preg_match('#\balt\s*=#i', $tag)) {
            $tag = preg_replace('#<img\b#i', '<img alt="' . seo_h($title . ' - gambar ' . $n) . '"', $tag, 1);
        }
        if (!preg_match('#\bloading\s*=#i', $tag)) $tag = preg_replace('#<img\b#i', '<img loading="lazy"', $tag, 1);
        if (!preg_match('#\bdecoding\s*=#i', $tag)) $tag = preg_replace('#<img\b#i', '<img decoding="async"', $tag, 1);
        return $tag;
    }, $html);

    $html = preg_replace_callback('#<iframe\b[^>]*>#i', function ($m) use ($title) {
        $tag = $m[0];
        if (!preg_match('#\bloading\s*=#i', $tag)) $tag = preg_replace('#<iframe\b#i', '<iframe loading="lazy"', $tag, 1);
        if (!preg_match('#\btitle\s*=#i', $tag)) $tag = preg_replace('#<iframe\b#i', '<iframe title="' . seo_h('Video: ' . $title) . '"', $tag, 1);
        return $tag;
    }, $html);

    $used = [];
    $html = preg_replace_callback('#<(h[23])\b([^>]*)>(.*?)</\1>#is', function ($m) use (&$used) {
        if (preg_match('#\bid\s*=#i', $m[2])) return $m[0];
        $text = trim(html_entity_decode(strip_tags($m[3]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $id = seo_slugify($text);
        if ($id === '') return $m[0];
        $base = $id;
        $i = 2;
        while (isset($used[$id])) $id = $base . '-' . $i++;
        $used[$id] = true;
        return '<' . $m[1] . $m[2] . ' id="' . $id . '">' . $m[3] . '</' . $m[1] . '>';
    }, $html);

    return $html;
}

/* ---------------------------------------------------------------
   Tag <head>
   --------------------------------------------------------------- */

// Susun semua tag SEO. Kunci $d: title, description, url, image, type, published, modified,
// section, author, og_title, noindex, json_ld (array berisi blok schema)
function seo_tags(array $d) {
    $title = $d['title'];
    $og_title = $d['og_title'] ?? $title;
    $desc = $d['description'] ?? '';
    $url = $d['url'] ?? '';
    $image = $d['image'] ?? null;
    $robots = !empty($d['noindex'])
        ? 'noindex, nofollow'
        : 'index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1';

    $o  = '<title>' . seo_h($title) . "</title>\n";
    if ($desc !== '') $o .= '<meta name="description" content="' . seo_h($desc) . "\">\n";
    $o .= '<meta name="robots" content="' . $robots . "\">\n";
    if ($url !== '') $o .= '<link rel="canonical" href="' . seo_h($url) . "\">\n";

    // Open Graph (WhatsApp, Facebook, LinkedIn, dll)
    $o .= '<meta property="og:locale" content="id_ID">' . "\n";
    $o .= '<meta property="og:type" content="' . seo_h($d['type'] ?? 'website') . "\">\n";
    $o .= '<meta property="og:site_name" content="' . seo_h(SEO_SITE_NAME) . "\">\n";
    $o .= '<meta property="og:title" content="' . seo_h($og_title) . "\">\n";
    if ($desc !== '') $o .= '<meta property="og:description" content="' . seo_h($desc) . "\">\n";
    if ($url !== '') $o .= '<meta property="og:url" content="' . seo_h($url) . "\">\n";
    if ($image) {
        $o .= '<meta property="og:image" content="' . seo_h($image) . "\">\n";
        $o .= '<meta property="og:image:alt" content="' . seo_h($og_title) . "\">\n";
    }
    if (($d['type'] ?? '') === 'article') {
        if (!empty($d['published'])) $o .= '<meta property="article:published_time" content="' . seo_h($d['published']) . "\">\n";
        if (!empty($d['modified']))  $o .= '<meta property="article:modified_time" content="' . seo_h($d['modified']) . "\">\n";
        if (!empty($d['section']))   $o .= '<meta property="article:section" content="' . seo_h($d['section']) . "\">\n";
        if (!empty($d['author']))    $o .= '<meta property="article:author" content="' . seo_h($d['author']) . "\">\n";
    }

    // Twitter / X
    $o .= '<meta name="twitter:card" content="' . ($image ? 'summary_large_image' : 'summary') . "\">\n";
    $o .= '<meta name="twitter:title" content="' . seo_h($og_title) . "\">\n";
    if ($desc !== '') $o .= '<meta name="twitter:description" content="' . seo_h($desc) . "\">\n";
    if ($image) $o .= '<meta name="twitter:image" content="' . seo_h($image) . "\">\n";

    // Data terstruktur (JSON-LD)
    foreach (($d['json_ld'] ?? []) as $block) {
        $o .= '<script type="application/ld+json">'
            . json_encode($block, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP)
            . "</script>\n";
    }
    return $o;
}

// Judul halaman: "Judul | Nama Situs", tapi kalau kepanjangan pakai judul saja
function seo_page_title($title) {
    $full = $title . ' | ' . SEO_SITE_NAME;
    return mb_strlen($full) > 65 ? $title : $full;
}

// Suntik tag SEO ke <head> hasil header.php. Tag lama (title, description, canonical, og:, twitter:, robots)
// dibuang dulu supaya tidak dobel, jadi header.php tidak perlu diubah.
function seo_inject($html, $tags) {
    $html = (string)$html;
    $pos = stripos($html, '</head>');
    if ($pos === false) return $tags . $html;

    $head = substr($html, 0, $pos);
    $rest = substr($html, $pos);
    $head = preg_replace([
        '#<title\b[^>]*>.*?</title>\s*#is',
        '#<meta\s+[^>]*name\s*=\s*["\'](?:description|robots|googlebot|twitter:[^"\']*)["\'][^>]*>\s*#is',
        '#<meta\s+[^>]*property\s*=\s*["\'](?:og:[^"\']*|article:[^"\']*)["\'][^>]*>\s*#is',
        '#<link\s+[^>]*rel\s*=\s*["\']canonical["\'][^>]*>\s*#is',
    ], '', $head);

    $out = $head . $tags . $rest;
    // pastikan <html lang="id"> ada
    $out = preg_replace('#<html(?![^>]*\blang\s*=)#i', '<html lang="id"', $out, 1);
    return $out;
}

/* ---------------------------------------------------------------
   Audit cepat (dipakai di daftar artikel admin)
   --------------------------------------------------------------- */

function seo_audit($title, $excerpt, $slug, $image) {
    $issues = [];
    $ok = 0;
    $total = 4;

    $tl = mb_strlen(trim((string)$title));
    if ($tl >= 30 && $tl <= 60) $ok++;
    else $issues[] = $tl < 30 ? 'Judul terlalu pendek' : 'Judul terlalu panjang';

    $dl = mb_strlen(trim((string)$excerpt));
    if ($dl >= 110 && $dl <= 160) $ok++;
    else $issues[] = $dl === 0 ? 'Ringkasan kosong' : ($dl < 110 ? 'Ringkasan terlalu pendek' : 'Ringkasan terlalu panjang');

    $sl = (string)$slug;
    if ($sl !== '' && strlen($sl) <= 75 && preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $sl)) $ok++;
    else $issues[] = 'Slug kurang rapi';

    $image = trim((string)$image);
    if ($image !== '' && strpos($image, 'picsum.photos') === false) $ok++;
    else $issues[] = 'Cover masih gambar acak';

    return [
        'score'  => $ok,
        'total'  => $total,
        'issues' => $issues,
        'label'  => $ok === $total ? 'Baik' : ($ok >= 3 ? 'Cukup' : 'Lemah'),
    ];
}
