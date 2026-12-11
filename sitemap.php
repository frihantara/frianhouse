<?php
// sitemap.php (taruh di public_html, sejajar dengan folder blog, config, includes)
// Sitemap otomatis dari database: artikel baru langsung masuk, tanpa file XML statis dan tanpa .htaccess.
// Alamatnya: https://www.frihanhouse.my.id/sitemap.php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/seo.php';

date_default_timezone_set('Asia/Jakarta');
$base = rtrim(seo_base_url(), '/');

// updated_at belum tentu ada di tabel, jadi dicoba dulu lalu cadangan tanpa kolom itu
try {
    $rows = $pdo->query("SELECT slug, featured_image, created_at, published_at, updated_at FROM posts WHERE status = 'published' ORDER BY created_at DESC")->fetchAll();
} catch (Throwable $e) {
    $rows = $pdo->query("SELECT slug, featured_image, created_at, published_at FROM posts WHERE status = 'published' ORDER BY created_at DESC")->fetchAll();
}

function sm_e($s) { return htmlspecialchars((string)$s, ENT_XML1 | ENT_QUOTES, 'UTF-8'); }

$items = [];
$latest = 0;
foreach ($rows as $r) {
    $pub = strtotime($r['published_at'] ?: $r['created_at']) ?: time();
    $mod = !empty($r['updated_at']) ? (strtotime($r['updated_at']) ?: $pub) : $pub;
    $mod = max($mod, $pub);
    $latest = max($latest, $mod);
    $items[] = ['loc' => seo_post_url($r['slug']), 'mod' => $mod, 'img' => seo_abs_image($r['featured_image'] ?? '')];
}

header('Content-Type: application/xml; charset=utf-8');
header('Cache-Control: public, max-age=3600');
echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">
    <url>
        <loc><?= sm_e($base . '/') ?></loc>
<?php if ($latest): ?>        <lastmod><?= date('c', $latest) ?></lastmod>
<?php endif; ?>
    </url>
    <url>
        <loc><?= sm_e($base . SEO_BLOG_PATH) ?></loc>
<?php if ($latest): ?>        <lastmod><?= date('c', $latest) ?></lastmod>
<?php endif; ?>
    </url>
<?php foreach ($items as $it): ?>
    <url>
        <loc><?= sm_e($it['loc']) ?></loc>
        <lastmod><?= date('c', $it['mod']) ?></lastmod>
<?php if ($it['img']): ?>
        <image:image><image:loc><?= sm_e($it['img']) ?></image:loc></image:image>
<?php endif; ?>
    </url>
<?php endforeach; ?>
</urlset>
