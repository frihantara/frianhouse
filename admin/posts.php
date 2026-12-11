<?php
require_once '../config/database.php';
require_once '../includes/functions.php';
require_once '../includes/seo.php';
require_login();

// Filter & pencarian (diproses di SQL): ?filter=all|published|draft &author=... &q=kata
$filter = $_GET['filter'] ?? 'all';
if (!in_array($filter, ['all', 'published', 'draft'], true)) $filter = 'all';
$q = trim((string)($_GET['q'] ?? ''));
$author = trim((string)($_GET['author'] ?? ''));

// Ambil nama kolom sebuah tabel (kosong kalau tabelnya tidak ada)
function tbl_cols($pdo, $t) {
    try {
        $s = $pdo->query("SELECT * FROM `$t` LIMIT 0");
        $c = [];
        for ($i = 0; $i < $s->columnCount(); $i++) { $m = $s->getColumnMeta($i); $c[] = $m['name']; }
        return $c;
    } catch (Throwable $e) { return []; }
}
function first_in($want, $have) {
    foreach ($want as $w) if (in_array($w, $have, true)) return $w;
    return null;
}

// Deteksi otomatis cara author disimpan: kolom author_id/user_id (join ke tabel authors/users)
// atau kolom teks "author" langsung di tabel posts.
$postCols = tbl_cols($pdo, 'posts');
$fk = first_in(['author_id', 'user_id'], $postCols);
$aTable = $aNameCol = null;
if ($fk) {
    foreach (['authors', 'users'] as $t) {
        $c = tbl_cols($pdo, $t);
        if (!$c || !in_array('id', $c, true)) continue;
        $nc = first_in(['name', 'display_name', 'full_name', 'author_name', 'nama', 'username'], $c);
        if ($nc) { $aTable = $t; $aNameCol = $nc; break; }
    }
}

$authorSel = "NULL";   // ekspresi nama author
$authorJoin = '';
$authorWhere = null;   // kondisi filter author (nilai: id atau nama)
$authors = [];         // daftar author untuk tombol filter: [nilai => nama]
if ($fk && $aTable) {
    $authorSel = "a.`$aNameCol`";
    $authorJoin = " LEFT JOIN `$aTable` a ON a.id = p.`$fk`";
    $authorWhere = "p.`$fk` = ?";
    foreach ($pdo->query("SELECT id, `$aNameCol` AS n FROM `$aTable` ORDER BY `$aNameCol`") as $r) {
        if (trim((string)$r['n']) !== '') $authors[(string)$r['id']] = $r['n'];
    }
} elseif (in_array('author', $postCols, true)) {
    $authorSel = "p.`author`";
    $authorWhere = "p.`author` = ?";
    foreach ($pdo->query("SELECT DISTINCT `author` AS n FROM posts WHERE `author` IS NOT NULL AND `author` <> '' ORDER BY `author`") as $r) {
        $authors[(string)$r['n']] = $r['n'];
    }
}
if ($author !== '' && !isset($authors[$author])) $author = '';

$where = [];
$params = [];
if ($filter !== 'all') {
    $where[] = "p.status = ?";
    $params[] = $filter;
}
if ($author !== '' && $authorWhere) {
    $where[] = $authorWhere;
    $params[] = $author;
}
if ($q !== '') {
    $like = '%' . addcslashes($q, '%_\\') . '%';
    if ($authorSel !== "NULL") {
        $where[] = "(p.title LIKE ? OR p.category LIKE ? OR $authorSel LIKE ?)";
        array_push($params, $like, $like, $like);
    } else {
        $where[] = "(p.title LIKE ? OR p.category LIKE ?)";
        array_push($params, $like, $like);
    }
}
$sql = "SELECT p.id, p.title, p.slug, p.excerpt, p.featured_image, p.category, p.status, p.created_at, $authorSel AS author_name"
     . " FROM posts p" . $authorJoin
     . ($where ? " WHERE " . implode(" AND ", $where) : "")
     . " ORDER BY p.created_at DESC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$posts = $stmt->fetchAll();

// Apakah blog punya artikel sama sekali (untuk menentukan tampilan kosong)
$has_any = (int)$pdo->query("SELECT COUNT(*) FROM posts")->fetchColumn() > 0;

// Bantu bikin URL filter yang tetap membawa kata pencarian & author
function posts_url($filter, $q, $author = '') {
    $args = [];
    if ($filter !== 'all') $args['filter'] = $filter;
    if ($author !== '') $args['author'] = $author;
    if ($q !== '') $args['q'] = $q;
    return '/admin/posts' . ($args ? '?' . http_build_query($args) : '');
}

require_once 'includes/header.php';
require_once 'includes/wp.php';
?>

<div class="wpa">

    <div class="wpa-head">
        <h1 class="wpa-h1">Kelola Artikel</h1>
        <a href="/admin/post-create" class="wpa-btn wpa-btn--sm">Tambah Baru</a>
        <p class="wpa-sub">Daftar tulisan dan publikasi di blog Anda</p>
    </div>

    <div class="wpa-box">

        <?php if ($has_any): ?>
        <form class="wpa-search" method="get" action="/admin/posts" role="search">
            <?php if ($filter !== 'all'): ?><input type="hidden" name="filter" value="<?= htmlspecialchars($filter) ?>"><?php endif; ?>
            <?php if ($author !== ''): ?><input type="hidden" name="author" value="<?= htmlspecialchars($author) ?>"><?php endif; ?>
            <input type="search" name="q" value="<?= htmlspecialchars($q) ?>" placeholder="Cari judul, kategori, atau author" aria-label="Cari artikel" enterkeyhint="search">
            <button type="submit" class="wpa-btn wpa-btn--primary wpa-btn--sm">Cari</button>
            <?php if ($q !== ''): ?><a href="<?= htmlspecialchars(posts_url($filter, '', $author)) ?>" class="wpa-btn wpa-btn--sm">Reset</a><?php endif; ?>
        </form>

        <nav class="wpa-views" aria-label="Filter status">
            <?php foreach (['all' => 'Semua', 'published' => 'Published', 'draft' => 'Draft'] as $k => $label): ?>
            <a href="<?= htmlspecialchars(posts_url($k, $q, $author)) ?>"<?= $filter === $k ? ' aria-current="page"' : '' ?>><?= $label ?></a>
            <?php endforeach; ?>
        </nav>

        <?php if ($authors): ?>
        <nav class="wpa-views" aria-label="Filter author">
            <?php foreach ($authors as $aKey => $aName): $aKey = (string)$aKey; $active = ($author === $aKey); ?>
            <a href="<?= htmlspecialchars(posts_url($filter, $q, $active ? '' : $aKey)) ?>"<?= $active ? ' aria-current="page"' : '' ?>><?= htmlspecialchars($aName) ?></a>
            <?php endforeach; ?>
        </nav>
        <?php endif; ?>
        <?php endif; ?>

        <table class="wpa-table" id="postsTable">
            <thead>
                <tr>
                    <th>Judul</th>
                    <th>Author</th>
                    <th>Kategori</th>
                    <th>Status</th>
                    <th>SEO</th>
                    <th>Tanggal</th>
                </tr>
            </thead>
            <tbody>
                <?php if (count($posts) > 0): ?>
                    <?php foreach ($posts as $post): ?>
                    <?php $cat = trim((string)$post['category']); ?>
                    <tr>
                        <td>
                            <a class="wpa-title" href="/admin/post-edit?id=<?= (int)$post['id'] ?>"><?= htmlspecialchars($post['title']) ?></a>
                            <div class="wpa-ra">
                                <a href="/admin/post-edit?id=<?= (int)$post['id'] ?>">Edit</a>
                                <?php if ($post['status'] === 'published'): ?>
                                <a href="<?= htmlspecialchars(seo_post_url($post['slug'])) ?>" target="_blank" rel="noopener">Lihat</a>
                                <?php endif; ?>
                                <a href="/admin/post-delete?id=<?= (int)$post['id'] ?>" class="wpa-del"
                                   data-wpa-delete data-type="artikel" data-title="<?= htmlspecialchars($post['title'], ENT_QUOTES) ?>">Hapus</a>
                            </div>
                        </td>
                        <?php $an = trim((string)$post['author_name']); ?>
                        <td data-label="Author" class="wpa-muted"><?= $an !== '' ? htmlspecialchars($an) : '—' ?></td>
                        <td data-label="Kategori" class="wpa-muted"><?= $cat !== '' ? htmlspecialchars($cat) : '—' ?></td>
                        <td data-label="Status">
                            <span class="wpa-badge <?= $post['status'] === 'published' ? 'wpa-badge--pub' : 'wpa-badge--draft' ?>">
                                <?= htmlspecialchars(ucfirst($post['status'])) ?>
                            </span>
                        </td>
                        <?php $audit = seo_audit($post['title'], (string)$post['excerpt'], (string)$post['slug'], (string)$post['featured_image']); ?>
                        <td data-label="SEO">
                            <span class="wpa-badge <?= $audit['label'] === 'Baik' ? 'wpa-badge--pub' : 'wpa-badge--draft' ?>"
                                  title="<?= htmlspecialchars($audit['issues'] ? implode(' | ', $audit['issues']) : 'Semua cek lolos') ?>">
                                <?= $audit['label'] ?> <?= $audit['score'] ?>/<?= $audit['total'] ?>
                            </span>
                        </td>
                        <td data-label="Tanggal" class="wpa-muted"><?= date('d M Y', strtotime($post['created_at'])) ?></td>
                    </tr>
                    <?php endforeach; ?>
                <?php elseif ($has_any): ?>
                    <tr>
                        <td colspan="6" class="wpa-empty">Tidak ada artikel yang cocok dengan filter atau kata pencarian.</td>
                    </tr>
                <?php else: ?>
                    <tr>
                        <td colspan="6" class="wpa-empty">
                            Belum ada artikel.<br>
                            <a href="/admin/post-create" class="wpa-btn wpa-btn--primary">Tulis artikel pertama</a>
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

</div>

<?php require_once 'includes/footer.php'; ?>