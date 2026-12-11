<?php
require_once '../config/database.php';
require_once '../includes/functions.php';
require_login();

// Filter & pencarian
$q = trim((string)($_GET['q'] ?? ''));

$where = [];
$params = [];
if ($q !== '') {
    $where[] = "title LIKE ?";
    $like = '%' . addcslashes($q, '%_\\') . '%';
    $params[] = $like;
}

$sql = "SELECT * FROM gallery"
     . ($where ? " WHERE " . implode(" AND ", $where) : "")
     . " ORDER BY created_at DESC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$galleries = $stmt->fetchAll();

$has_any = (int)$pdo->query("SELECT COUNT(*) FROM gallery")->fetchColumn() > 0;

require_once 'includes/header.php';
require_once 'includes/wp.php';
?>

<div class="wpa">

    <div class="wpa-head">
        <h1 class="wpa-h1">Arsip Visual</h1>
        <a href="/admin/gallery-create" class="wpa-btn wpa-btn--sm">Tambah Visual</a>
        <p class="wpa-sub">Kelola foto dan gambar yang ditampilkan di halaman Gallery publik.</p>
    </div>

    <div class="wpa-box">

        <?php if ($has_any): ?>
        <form class="wpa-search" method="get" action="/admin/gallery" role="search">
            <input type="search" name="q" value="<?= htmlspecialchars($q) ?>" placeholder="Cari judul visual..." aria-label="Cari visual" enterkeyhint="search">
            <button type="submit" class="wpa-btn wpa-btn--primary wpa-btn--sm">Cari</button>
            <?php if ($q !== ''): ?><a href="/admin/gallery" class="wpa-btn wpa-btn--sm">Reset</a><?php endif; ?>
        </form>
        <?php endif; ?>

        <table class="wpa-table" id="galleryTable">
            <thead>
                <tr>
                    <th>Visual</th>
                    <th>Sumber</th>
                    <th>Tanggal</th>
                </tr>
            </thead>
            <tbody>
                <?php if (count($galleries) > 0): ?>
                    <?php foreach ($galleries as $img): ?>
                    <?php 
                        $src = ($img['source_type'] === 'link') ? $img['image_path'] : '../assets/uploads/' . $img['image_path']; 
                    ?>
                    <tr>
                        <td>
                            <div class="wpa-media">
                                <img src="<?= htmlspecialchars($src) ?>" alt="" class="wpa-thumb" width="56" height="56" loading="lazy">
                                <div class="wpa-media__body">
                                    <a class="wpa-title" href="/admin/gallery-edit?id=<?= (int)$img['id'] ?>"><?= htmlspecialchars($img['title']) ?></a>
                                    <div class="wpa-ra">
                                        <a href="/admin/gallery-edit?id=<?= (int)$img['id'] ?>">Edit</a>
                                        <a href="/admin/gallery-delete?id=<?= (int)$img['id'] ?>" class="wpa-del"
                                           data-wpa-delete data-type="visual" data-title="<?= htmlspecialchars($img['title'], ENT_QUOTES) ?>">Hapus</a>
                                    </div>
                                </div>
                            </div>
                        </td>
                        <td data-label="Sumber">
                            <span class="wpa-badge <?= $img['source_type'] === 'upload' ? 'wpa-badge--pub' : 'wpa-badge--draft' ?>">
                                <?= strtoupper(htmlspecialchars($img['source_type'])) ?>
                            </span>
                        </td>
                        <td data-label="Tanggal" class="wpa-muted"><?= date('d M Y', strtotime($img['created_at'])) ?></td>
                    </tr>
                    <?php endforeach; ?>
                <?php elseif ($has_any): ?>
                    <tr>
                        <td colspan="3" class="wpa-empty">Tidak ada foto yang cocok dengan kata pencarian.</td>
                    </tr>
                <?php else: ?>
                    <tr>
                        <td colspan="3" class="wpa-empty">
                            Belum ada foto diarsip.<br>
                            <a href="/admin/gallery-create" class="wpa-btn wpa-btn--primary">Upload Visual Pertama</a>
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

</div>

<?php require_once 'includes/footer.php'; ?>