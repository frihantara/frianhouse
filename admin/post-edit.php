<?php
require_once '../config/database.php';
require_once '../includes/functions.php';
require_once '../includes/seo.php';
require_once '../includes/seo-ai.php';
require_login();

date_default_timezone_set('Asia/Jakarta');


// Tambah kolom seo_title & tags otomatis kalau belum ada
$seo_schema = seo_ai_schema($pdo);

// Kolom featured_image diperbesar sekali saja: URL gambar dari situs berita sering lebih dari 255 karakter
try {
    $fi_len = (int)$pdo->query("SELECT CHARACTER_MAXIMUM_LENGTH FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'posts' AND COLUMN_NAME = 'featured_image'")->fetchColumn();
    if ($fi_len > 0 && $fi_len < 1000) $pdo->exec("ALTER TABLE posts MODIFY featured_image VARCHAR(1000) NULL DEFAULT NULL");
} catch (Throwable $e) {}

// Author (penulis): tabel + kolom dibuat otomatis oleh admin/authors.php
define('AUTHORS_LIB_ONLY', true);
require_once __DIR__ . '/authors.php';
authors_ensure_schema($pdo);
$authors_list    = authors_all($pdo);
$has_author_col  = authors_try($pdo, "SELECT author_id FROM posts LIMIT 1");

// Pastikan ada parameter ID
if (!isset($_GET['id'])) { header('Location: posts.php'); exit; }
$id = $_GET['id'];

// Ambil data artikel yang mau diedit
$stmt = $pdo->prepare("SELECT * FROM posts WHERE id = ?");
$stmt->execute([$id]);
$post = $stmt->fetch();
if (!$post) { header('Location: posts.php'); exit; }

// Ubah input datetime-local ("2026-10-08T20:00") jadi format MySQL (null jika kosong/tidak valid)
function parse_post_date($raw) {
    $raw = trim((string)$raw);
    if ($raw === '') return null;
    $ts = strtotime(str_replace('T', ' ', $raw));
    return $ts ? date('Y-m-d H:i:s', $ts) : null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title = trim($_POST['title'] ?? '');
    $excerpt = trim((string)preg_replace('/\s+/u', ' ', trim($_POST['excerpt'] ?? '')));   // satu baris, cocok untuk meta deskripsi
    $content = trim($_POST['content'] ?? '');
    $category = trim($_POST['category'] ?? '');

    // SEO: slug dirapikan di server (huruf kecil, tanpa simbol) dan dijamin unik (artikel ini dikecualikan)
    $slug_raw = trim($_POST['slug'] ?? '');
    $slug = seo_unique_slug($pdo, seo_slugify($slug_raw !== '' ? $slug_raw : $title), (int)$post['id']);

    // SEO: judul SEO, ringkasan, dan tag. Yang kosong diisi otomatis dari judul & isi artikel.
    $seo_title = trim((string)preg_replace('/\s+/u', ' ', $_POST['seo_title'] ?? ''));
    $tags = seo_ai_tags_string($_POST['tags'] ?? '');
    if ($excerpt === '' || $seo_title === '' || $tags === '') {
        [$excerpt, $seo_title, $tags] = seo_ai_complete($title, $content, $category, $excerpt, $seo_title, $tags);
    }
    $seo_title = seo_ai_trim($seo_title, 70);
    if (mb_strlen($excerpt) > 160) $excerpt = seo_describe($excerpt, 160);   // jaga batas meta deskripsi (berhenti di kalimat/kata, tanpa "...")
    $status = in_array($_POST['status'] ?? '', ['draft', 'published'], true) ? $_POST['status'] : 'draft';

    // Author yang dipilih (tidak valid / kosong: tetap author lama)
    $author_row = null;
    foreach ($authors_list as $a_) { if ((int)$a_['id'] === (int)($_POST['author_id'] ?? 0)) { $author_row = $a_; break; } }
    if (!$author_row) { foreach ($authors_list as $a_) { if ((int)$a_['id'] === (int)($post['author_id'] ?? 0)) { $author_row = $a_; break; } } }

    // Tanggal artikel yang diatur manual (kosong/tidak valid = pakai tanggal lama)
    $post_date = parse_post_date($_POST['post_date'] ?? '') ?? $post['created_at'];
    $published_at = ($status === 'published') ? $post_date : null;

    // Default: gunakan gambar lama
    $featured_image = $post['featured_image'];

    // 1. Jika ada file baru di-upload dari Galeri/Komputer
    if (isset($_FILES['featured_image_file']) && $_FILES['featured_image_file']['error'] === UPLOAD_ERR_OK) {
        $allowed = ['jpg', 'jpeg', 'png', 'webp'];
        $ext = strtolower(pathinfo($_FILES['featured_image_file']['name'], PATHINFO_EXTENSION));
        if (in_array($ext, $allowed)) {
            $featured_image = uniqid('blog_') . '.' . $ext;
            move_uploaded_file($_FILES['featured_image_file']['tmp_name'], '../assets/uploads/' . $featured_image);

            // Hapus file lama jika itu file lokal (bukan URL internet)
            if ($post['featured_image'] && !filter_var($post['featured_image'], FILTER_VALIDATE_URL) && file_exists('../assets/uploads/' . $post['featured_image'])) {
                unlink('../assets/uploads/' . $post['featured_image']);
            }
        }
    }
    // 2. Jika isi URL Gambar baru
    elseif (!empty(trim($_POST['featured_image_url']))) {
        $featured_image = trim($_POST['featured_image_url']);

        // Hapus file lama jika itu file lokal
        if ($post['featured_image'] && !filter_var($post['featured_image'], FILTER_VALIDATE_URL) && file_exists('../assets/uploads/' . $post['featured_image'])) {
            unlink('../assets/uploads/' . $post['featured_image']);
        }
    }

    // Update ke Database
    $set  = ['title=?', 'slug=?', 'excerpt=?', 'content=?', 'featured_image=?', 'category=?', 'status=?', 'created_at=?', 'published_at=?'];
    $vals = [$title, $slug, $excerpt, $content, $featured_image, $category, $status, $post_date, $published_at];
    if (!empty($seo_schema['seo_title'])) { $set[] = 'seo_title=?'; $vals[] = $seo_title; }
    if (!empty($seo_schema['tags']))      { $set[] = 'tags=?';      $vals[] = $tags; }
    if ($has_author_col && $author_row) { $set[] = 'author_id=?'; $vals[] = (int)$author_row['id']; $set[] = 'author=?'; $vals[] = $author_row['name']; }
    $vals[] = $id;
    $stmt = $pdo->prepare('UPDATE posts SET ' . implode(', ', $set) . ' WHERE id=?');
    $stmt->execute($vals);

    // Kategori yang diketik manual ikut disimpan ke daftar kategori author-nya
    if ($has_author_col && $author_row && $category !== '') authors_cat_add($pdo, (int)$author_row['id'], $category);

    header('Location: posts.php');
    exit;
}

require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/wp.php';

$cats_map = authors_cats_map($pdo);   // kategori per author (untuk pilihan di kolom Kategori)
$sel_author_id = (int)($post['author_id'] ?? 0);
$current_date = $post['created_at'] ? date('Y-m-d\TH:i', strtotime($post['created_at'])) : date('Y-m-d\TH:i');
?>

<!-- Quill CSS -->
<link href="https://cdn.quilljs.com/1.3.6/quill.snow.css" rel="stylesheet">

<div class="wpa">

    <div class="wpa-head">
        <h1 class="wpa-h1">Revisi Catatan</h1>
        <a href="posts.php" class="wpa-btn wpa-btn--sm">Kembali</a>
    </div>

    <form id="form-artikel" method="post">
        <div class="wpa-editor">

            <!-- Kolom utama -->
            <div class="wpa-editor__main">
                <div class="wpa-notice" id="formNotice" role="alert" hidden></div>

                <div class="wpa-box">
                    <div class="wpa-box__body">
                        <div class="wpa-field">
                            <label class="wpa-label" for="title">Judul Artikel</label>
                            <input type="text" name="title" id="title" value="<?= htmlspecialchars($post['title']) ?>" required class="wpa-input wpa-input--title">
                        </div>
                        <div class="wpa-field">
                            <label class="wpa-label" for="slug">Slug URL</label>
                            <input type="text" name="slug" id="slug" value="<?= htmlspecialchars($post['slug']) ?>" required class="wpa-input wpa-input--mono" autocapitalize="none" autocorrect="off">
                        </div>
                        <div class="wpa-field">
                            <label class="wpa-label" for="excerpt">Ringkasan (Excerpt)</label>
                            <textarea name="excerpt" id="excerpt" rows="2" maxlength="160" class="wpa-input"><?= htmlspecialchars((string)$post['excerpt']) ?></textarea>
                            <p class="wpa-help">Tulis sendiri ringkasan artikel (maks. 160 karakter). Kalau dikosongkan, diisi otomatis dari kalimat awal artikel.</p>
                            <small id="meta-description-count" class="wpa-help" style="display:block">0/160 karakter</small>
                        </div>
                        <div class="wpa-field">
                            <label class="wpa-label" for="seo_title">Judul SEO (tampil di hasil Google)</label>
                            <input type="text" name="seo_title" id="seo_title" maxlength="70" value="<?= htmlspecialchars((string)($post['seo_title'] ?? '')) ?>" placeholder="Kosongkan = pakai judul artikel" class="wpa-input">
                            <p class="wpa-help"><span id="seo-title-count">0/55</span> karakter. Ideal maks. 55 (nama situs ditambahkan otomatis). Judul artikel di atas tetap jadi judul di halaman.</p>
                        </div>
                        <div class="wpa-field">
                            <label class="wpa-label" for="tags">Tag</label>
                            <input type="text" name="tags" id="tags" value="<?= htmlspecialchars((string)($post['tags'] ?? '')) ?>" placeholder="pisahkan dengan koma. Kosongkan = otomatis dari judul & kategori" class="wpa-input" autocapitalize="none" autocorrect="off">
                            <div id="tags-preview" style="display:flex;gap:6px;flex-wrap:wrap;margin-top:10px"></div>
                        </div>
                        <?php /* SEO: pratinjau Google + cek langsung dari isian di atas (tanpa input tambahan) */ ?>
                        <?php $seo_has_cover = !empty($post['featured_image']) && strpos($post['featured_image'], 'picsum.photos') === false; $seo_orig_slug = (string)$post['slug']; include __DIR__ . '/includes/seo-panel.php'; ?>
                    </div>
                </div>

                <div class="wpa-box fr-editor-box">
                    <div class="wpa-box__head"><h2 class="wpa-h2">Isi Artikel</h2></div>
                    <div id="editor-container"><?= $post['content'] ?></div>
                    <input type="hidden" name="content" id="content_hidden">
                </div>
            </div>

            <!-- Sidebar -->
            <aside class="wpa-editor__side">

                <div class="wpa-box">
                    <div class="wpa-box__head"><h2 class="wpa-h2">Terbitkan</h2></div>
                    <div class="wpa-box__body">
                        <div class="wpa-field">
                            <label class="wpa-label" for="status">Status</label>
                            <select name="status" id="status" class="wpa-input">
                                <option value="draft" <?= $post['status'] === 'draft' ? 'selected' : '' ?>>Simpan Draft</option>
                                <option value="published" <?= $post['status'] === 'published' ? 'selected' : '' ?>>Publikasikan</option>
                            </select>
                        </div>
                        <div class="wpa-field">
                            <label class="wpa-label" for="post_date">Tanggal &amp; Waktu (WIB)</label>
                            <input type="datetime-local" name="post_date" id="post_date" value="<?= $current_date ?>" class="wpa-input">
                            <p class="wpa-help">Ubah tanggal artikel kapan saja. Bisa tanggal lampau atau mendatang.</p>
                        </div>
                        <div class="wpa-stack">
                            <button type="submit" class="wpa-btn wpa-btn--primary wpa-btn--block">Simpan Perubahan</button>
                            <a href="posts.php" class="wpa-btn wpa-btn--block">Batal</a>
                        </div>
                    </div>
                </div>

                <?php if (!empty($authors_list)): ?>
                <div class="wpa-box">
                    <div class="wpa-box__head"><h2 class="wpa-h2">Author</h2></div>
                    <div class="wpa-box__body">
                        <div class="wpa-field">
                            <select name="author_id" id="author_id" class="wpa-input" aria-label="Author">
                                <?php foreach ($authors_list as $a): ?>
                                <option value="<?= (int)$a['id'] ?>"
                                        data-tagline="<?= htmlspecialchars((string)($a['tagline'] ?? ''), ENT_QUOTES) ?>"
                                        data-avatar="<?= htmlspecialchars((string)($a['avatar'] ?? ''), ENT_QUOTES) ?>"
                                        data-bio="<?= htmlspecialchars(mb_substr(trim((string)($a['bio'] ?? '')), 0, 150), ENT_QUOTES) ?>"
                                        data-verified="<?= !empty($a['verified']) ? '1' : '0' ?>"
                                        <?= (int)$a['id'] === (int)$sel_author_id ? 'selected' : '' ?>><?= htmlspecialchars($a['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div id="authorCard" style="display:flex;gap:12px;align-items:flex-start;margin:2px 0 10px">
                            <span id="authorAv" style="width:48px;height:48px;border-radius:50%;border:2px solid #111;background:#f3f3f3;display:inline-flex;align-items:center;justify-content:center;font-weight:800;font-size:19px;flex:none;overflow:hidden"></span>
                            <div style="min-width:0">
                                <div id="authorNm" style="font-weight:800"></div>
                                <div id="authorVs" class="wpa-help" style="margin:2px 0 0"></div>
                                <div id="authorTg" class="wpa-help" style="margin:2px 0 0"></div>
                                <div id="authorBi" class="wpa-help" style="margin:4px 0 0"></div>
                            </div>
                        </div>
                        <p class="wpa-help" style="margin:0"><a href="/admin/authors">Kelola author</a> &middot; <a href="/admin/authors?new=1">+ Author baru</a></p>
                    </div>
                </div>
                <template id="authorVfTpl"><?= authors_badge() ?></template>
                <script>
                (function () {
                    var sel = document.getElementById('author_id');
                    if (!sel) return;
                    var av = document.getElementById('authorAv'), nm = document.getElementById('authorNm'),
                        tg = document.getElementById('authorTg'), bi = document.getElementById('authorBi'),
                        vs = document.getElementById('authorVs'), vt = document.getElementById('authorVfTpl');
                    function show() {
                        var o = sel.options[sel.selectedIndex]; if (!o) return;
                        nm.textContent = o.textContent; tg.textContent = o.getAttribute('data-tagline') || '';
                        var ver = o.getAttribute('data-verified') === '1';
                        if (ver && vt && vt.content.firstElementChild) nm.appendChild(vt.content.firstElementChild.cloneNode(true));
                        vs.textContent = ver ? 'Author terverifikasi (centang tampil di artikel)' : 'Tanpa centang verified';
                        var b = o.getAttribute('data-bio') || ''; bi.textContent = b ? b + (b.length >= 150 ? '…' : '') : '';
                        av.textContent = '';
                        var u = o.getAttribute('data-avatar');
                        if (u) { var im = document.createElement('img'); im.src = u; im.alt = ''; im.style.cssText = 'width:100%;height:100%;object-fit:cover';
                                 im.onerror = function () { av.textContent = (o.textContent.charAt(0) || '?').toUpperCase(); }; av.appendChild(im); }
                        else { av.textContent = (o.textContent.charAt(0) || '?').toUpperCase(); }
                    }
                    sel.addEventListener('change', show); show();
                })();
                </script>
                <?php endif; ?>

                <div class="wpa-box">
                    <div class="wpa-box__head"><h2 class="wpa-h2">Kategori</h2></div>
                    <div class="wpa-box__body">
                        <div class="wpa-field">
                            <input type="text" name="category" id="cat_input" value="<?= htmlspecialchars((string)$post['category']) ?>" required class="wpa-input" aria-label="Kategori" autocomplete="off">
                        </div>
                        <div id="catChips" style="display:flex;flex-wrap:wrap;gap:8px;margin:0 0 10px"></div>
                        <p id="catHint" class="wpa-help" style="margin:0 0 10px"></p>
                        <button type="button" id="catAdd" class="wpa-btn wpa-btn--sm" style="display:none"></button>
                        <p class="wpa-help" style="margin:10px 0 0"><a href="/admin/authors">Kelola author &amp; kategori</a></p>
                    </div>
                </div>
                <script>
                (function () {
                    // Kategori per author: ganti author -> pilihan kategori ikut berganti
                    var cats = <?= json_encode($cats_map, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
                    var sel = document.getElementById('author_id'), inp = document.getElementById('cat_input'),
                        box = document.getElementById('catChips'), hint = document.getElementById('catHint'),
                        btn = document.getElementById('catAdd');
                    if (!inp) return;
                    function aid() { return sel ? String(sel.value) : '0'; }
                    function list() { return cats[aid()] || []; }
                    function has(v) { v = v.trim().toLowerCase(); return list().some(function (c) { return c.toLowerCase() === v; }); }
                    function render() {
                        var cur = inp.value.trim().toLowerCase();
                        box.textContent = '';
                        list().forEach(function (c) {
                            var b = document.createElement('button');
                            b.type = 'button'; b.textContent = c;
                            b.className = 'wpa-btn wpa-btn--sm' + (c.toLowerCase() === cur ? ' wpa-btn--primary' : '');
                            b.addEventListener('click', function () {
                                inp.value = c;
                                inp.dispatchEvent(new Event('input', { bubbles: true }));
                                render();
                            });
                            box.appendChild(b);
                        });
                        var o = sel && sel.options[sel.selectedIndex];
                        var who = o ? o.textContent : 'author';
                        hint.textContent = list().length
                            ? 'Tap salah satu kategori ' + who + ' di atas, atau ketik kategori baru.'
                            : who + ' belum punya kategori. Ketik di atas, lalu simpan ke daftarnya.';
                        var v = inp.value.trim();
                        btn.style.display = (sel && v && !has(v)) ? '' : 'none';
                        btn.textContent = '+ Simpan "' + v + '" ke kategori ' + who;
                    }
                    btn.addEventListener('click', function () {
                        var v = inp.value.trim();
                        if (!v || !sel) return;
                        var id = aid(), fd = new FormData();
                        fd.append('author_id', id); fd.append('name', v);
                        btn.disabled = true;
                        fetch('/admin/authors?ajax=cat_add', { method: 'POST', body: fd, credentials: 'same-origin' })
                            .then(function (r) { return r.json(); })
                            .then(function (d) {
                                if (d && d.ok) { cats[id] = d.cats; inp.value = d.name; }
                                else { alert('Kategori gagal disimpan.'); }
                            })
                            .catch(function () { alert('Kategori gagal disimpan (koneksi putus atau sesi login habis).'); })
                            .then(function () { btn.disabled = false; render(); });
                    });
                    inp.addEventListener('input', render);
                    if (sel) sel.addEventListener('change', render);
                    render();
                })();
                </script>

                <div class="wpa-box">
                    <div class="wpa-box__head"><h2 class="wpa-h2">Ganti Visual / Cover</h2></div>
                    <div class="wpa-box__body">
                        <?php if ($post['featured_image']): ?>
                            <?php $img_src = filter_var($post['featured_image'], FILTER_VALIDATE_URL) ? $post['featured_image'] : '../assets/uploads/' . $post['featured_image']; ?>
                            <img src="<?= htmlspecialchars($img_src) ?>" alt="Visual saat ini" class="wpa-cover" loading="lazy">
                            <p class="wpa-help" style="margin:-4px 0 16px;">Isi bagian di bawah <strong>hanya jika</strong> ingin mengganti gambar sampul. Jika tidak, biarkan kosong.</p>
                        <?php endif; ?>
                        <div class="wpa-field">
                            <label class="wpa-label" for="cover_url">Atau URL Gambar Baru</label>
                            <input type="url" name="featured_image_url" id="cover_url" placeholder="https://..." class="wpa-input" inputmode="url" autocapitalize="none">
                        </div>
                    </div>
                </div>

            </aside>
        </div>
    </form>

    <!-- Popup editor tabel (di dalam .wpa supaya ikut tema admin, tapi di luar <form> supaya tidak ikut ter-submit) -->
    <div class="frtm" id="frtm" role="dialog" aria-modal="true" aria-labelledby="frtmTitle">
        <div class="wpa-box frtm__panel">
            <div class="wpa-box__head frtm__head">
                <h2 class="wpa-h2" id="frtmTitle">Tabel Baru</h2>
                <div class="frtm__actions">
                    <button type="button" class="wpa-btn" id="frtmCancel">Batal</button>
                    <button type="button" class="wpa-btn wpa-btn--primary" id="frtmSave">Simpan</button>
                </div>
            </div>
            <div class="frtm__body">
                <div class="wpa-notice frtm__err" id="frtmErr" role="alert" hidden></div>
                <div class="frtm__tools">
                    <button type="button" class="wpa-btn wpa-btn--sm" id="frtmSqlToggle" aria-expanded="false" aria-controls="frtmSql">&#9889; Tempel SQL / Data</button>
                    <button type="button" class="wpa-btn wpa-btn--sm" id="frtmAddRow">+ Baris</button>
                    <button type="button" class="wpa-btn wpa-btn--sm" id="frtmAddCol">+ Kolom</button>
                    <label class="frtm__check"><input type="checkbox" id="frtmHead" checked> Baris 1 = judul</label>
                </div>
                <div class="frtm__sql" id="frtmSql" hidden>
                    <label class="wpa-label" for="frtmCode">Tempel kode SQL, tabel Markdown, atau data salinan Excel / Sheets</label>
                    <textarea id="frtmCode" class="wpa-input frtm__code" rows="6" spellcheck="false" autocapitalize="off" autocorrect="off" autocomplete="off" placeholder="INSERT INTO hasil (pos, pembalap, tim, poin) VALUES&#10;(1, 'Max Verstappen', 'Red Bull', 25),&#10;(2, 'Lando Norris', 'McLaren', 18);"></textarea>
                    <p class="wpa-help">Dibaca langsung di sini, tidak menyentuh database. Isi tabel di bawah akan diganti, setelah itu tetap bisa diedit per sel.</p>
                    <div class="frtm__sql-actions">
                        <button type="button" class="wpa-btn wpa-btn--sm wpa-btn--primary" id="frtmRun">&#9654; Jalankan</button>
                    </div>
                </div>
                <div class="wpa-flash frtm__ok" id="frtmOk" role="status" hidden></div>
                <div class="frtm__scroll" id="frtmGridWrap"></div>
                <div class="frtm__danger" id="frtmDanger" hidden>
                    <button type="button" class="wpa-btn wpa-btn--del" id="frtmDelete">Hapus Tabel dari Artikel</button>
                </div>
            </div>
        </div>
    </div>
    <!-- Popup link foto/video (custom, pengganti prompt bawaan browser) -->
    <div class="frum" id="frum" role="dialog" aria-modal="true" aria-labelledby="frumTitle">
        <div class="wpa-box frum__panel">
            <div class="wpa-box__head"><h2 class="wpa-h2" id="frumTitle">Sisipkan Foto</h2></div>
            <div class="frum__body">
                <div class="wpa-notice frum__err" id="frumErr" role="alert" hidden></div>
                <div class="wpa-field">
                    <label class="wpa-label" for="frumUrl" id="frumLabel">Link Foto</label>
                    <input type="url" id="frumUrl" class="wpa-input" placeholder="https://..." inputmode="url" autocapitalize="none" autocorrect="off" spellcheck="false" autocomplete="off">
                </div>
<p class="wpa-help" id="frumHelp"></p>
                <div class="frum__actions">
                    <button type="button" class="wpa-btn" id="frumCancel">Batal</button>
                    <button type="button" class="wpa-btn wpa-btn--primary" id="frumOk">Sisipkan</button>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
    .ql-editor iframe.ql-video { width: 100%; height: auto; aspect-ratio: 16 / 9; }
    .ql-editor img { max-width: 100%; height: auto; }

    /* ===== TABEL: tampilan di dalam editor (netral, mengikuti tema admin) ===== */
    .ql-editor .fr-table-wrap { position: relative; display: block; width: fit-content; max-width: 100%; box-sizing: border-box; overflow-x: auto; -webkit-overflow-scrolling: touch; margin: 14px 0; border: 1px solid #c3c4c7; cursor: pointer; -webkit-user-select: none; user-select: none; -webkit-tap-highlight-color: rgba(34,113,177,.15); background: #fff; }
    .ql-editor .fr-table-wrap * { pointer-events: none; }
    .ql-editor .fr-table-wrap::after { content: "\270E  Ketuk untuk edit tabel"; display: block; position: sticky; left: 0; width: max-content; max-width: 100%; box-sizing: border-box; padding: 7px 12px; background: #f6f7f7; border-top: 1px solid #c3c4c7; color: #50575e; font-size: 12px; line-height: 1.2; }
    .ql-editor .fr-table-wrap table { width: max-content; max-width: none; border-collapse: collapse; font-size: 15px; }
    .ql-editor .fr-table-wrap th, .ql-editor .fr-table-wrap td { border: 1px solid #c3c4c7; padding: 8px 10px; min-width: 80px; max-width: 320px; vertical-align: top; text-align: left; white-space: normal; overflow-wrap: break-word; }
    .ql-editor .fr-table-wrap th { background: #f0f0f1; font-weight: 700; }
    .ql-toolbar .ql-frtable { width: 28px; }

    /* ===== TABEL: popup editor (pakai kelas tema admin: wpa-box, wpa-btn, wpa-input, dst.) ===== */
    .frtm { position: fixed; top: 0; right: 0; bottom: 0; left: 0; z-index: 100000; display: none; background: rgba(0,0,0,.6); }
    .frtm.is-open { display: flex; align-items: stretch; justify-content: center; }
    .frtm [hidden] { display: none !important; }
    .frtm__panel { margin: 0 !important; width: 100%; height: 100%; max-width: none; display: flex; flex-direction: column; border-radius: 0; box-sizing: border-box; }
    @media (min-width: 768px) {
        .frtm.is-open { align-items: center; padding: 24px; }
        .frtm__panel { max-width: 920px; height: auto; max-height: 90vh; border-radius: 4px; }
    }
    .frtm__head { display: flex; align-items: center; justify-content: space-between; gap: 10px; flex-wrap: nowrap; padding-top: calc(12px + env(safe-area-inset-top, 0px)); }
    .frtm__head .wpa-h2 { margin: 0; min-width: 0; }
    .frtm__actions { display: flex; gap: 8px; flex-shrink: 0; }
    .frtm__body { flex: 1; min-height: 0; overflow-y: auto; -webkit-overflow-scrolling: touch; overscroll-behavior: contain; padding: 16px calc(16px + env(safe-area-inset-right, 0px)) calc(24px + env(safe-area-inset-bottom, 0px)) calc(16px + env(safe-area-inset-left, 0px)); }
    .wpa .frtm .wpa-btn { min-height: 38px; touch-action: manipulation; }
    .frtm__err { margin-bottom: 12px; }
    .frtm__tools { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; margin: 0 0 12px; }
    .frtm__check { display: inline-flex; align-items: center; gap: 6px; min-height: 38px; margin-left: 2px; font-size: 13px; color: var(--w-ink2); cursor: pointer; }
    .frtm__check input { width: 18px; height: 18px; margin: 0; accent-color: var(--w-blue); }
    /* Panel tempel SQL / data */
    .frtm__sql { margin: 0 0 12px; padding: 14px; border: 1px solid var(--w-soft); border-radius: 12px; background: var(--w-faint); }
    .wpa .frtm textarea.frtm__code { min-height: 130px; font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 13px; line-height: 1.5; white-space: pre; overflow: auto; resize: vertical; tab-size: 4; }
    .frtm__sql-actions { display: flex; justify-content: flex-end; flex-wrap: wrap; gap: 8px; margin-top: 10px; }
    .frtm__ok { margin: 0 0 12px; }
    /* Grid tipis ala phpMyAdmin: nomor baris & huruf kolom kecil, sel rapat */
    .frtm__scroll { overflow: auto; -webkit-overflow-scrolling: touch; max-width: 100%; max-height: 64vh; border: 1px solid var(--w-line); border-radius: 8px; background: #fff; }
    .frtm-grid { border-collapse: separate; border-spacing: 0; width: max-content; font-size: 14px; }
    .frtm-grid th, .frtm-grid td { padding: 0; vertical-align: top; border-right: 1px solid var(--w-soft); border-bottom: 1px solid var(--w-soft); }
    .frtm-grid thead th { position: sticky; top: 0; z-index: 2; height: 30px; padding: 0 2px 0 9px; background: var(--w-faint); border-bottom-color: var(--w-line); color: var(--w-mut); font-size: 11px; font-weight: 600; letter-spacing: .04em; text-align: left; white-space: nowrap; }
    .frtm-grid .rowh { position: sticky; left: 0; z-index: 1; width: 1%; padding: 0 2px 0 8px; background: var(--w-faint); border-right-color: var(--w-line); color: var(--w-mut); font-size: 11px; font-weight: 600; text-align: left; vertical-align: middle; white-space: nowrap; font-variant-numeric: tabular-nums; }
    .frtm-grid thead .rowh { z-index: 3; }
    .frtm-cell { display: flex; align-items: center; justify-content: space-between; gap: 4px; }
    .frtm .frtm-x { display: inline-flex; align-items: center; justify-content: center; flex: none; width: 24px; height: 24px; padding: 0; border: 0; border-radius: 6px; background: transparent; color: #98a2b3; font: inherit; font-size: 16px; line-height: 1; cursor: pointer; touch-action: manipulation; }
    .frtm .frtm-x:hover { background: #fef3f2; color: var(--w-red); }
    .frtm .frtm-x:disabled { opacity: .3; cursor: not-allowed; background: transparent; }
    /* spesifisitas tinggi supaya tidak ketimpa ".wpa textarea.wpa-input { min-height:104px; resize:vertical }" */
    .wpa .frtm .frtm-grid textarea.wpa-input { display: block; width: 110px; min-width: 0; min-height: 0; height: 34px; margin: 0; padding: 7px 9px; box-sizing: border-box; border: 0; border-radius: 0; box-shadow: none; background: transparent; font-size: 14px; line-height: 1.4; resize: none; overflow: hidden; -webkit-appearance: none; appearance: none; transition: none; }
    .wpa .frtm .frtm-grid textarea.wpa-input:focus { outline: 2px solid var(--w-blue); outline-offset: -2px; background: var(--w-bluel); box-shadow: none; }
    .wpa .frtm .frtm-grid.has-head tbody tr:first-child textarea.wpa-input { background: #f2f4f7; font-weight: 700; }
    .frtm__danger { margin-top: 18px; padding-top: 14px; border-top: 1px solid var(--w-soft); }
    html.frtm-lock { overscroll-behavior: none; }

    /* ===== POPUP LINK FOTO/VIDEO ===== */
    .frum { position: fixed; inset: 0; z-index: 100001; display: none; background: rgba(0,0,0,.6); align-items: flex-start; justify-content: center; padding: max(12px, env(safe-area-inset-top)) 12px max(12px, env(safe-area-inset-bottom)); box-sizing: border-box; height: var(--frum-vh, 100dvh); overflow-y: auto; -webkit-overflow-scrolling: touch; }
    .frum.is-open { display: flex; }
    .frum [hidden] { display: none !important; }
    .frum__panel { margin: 0 !important; width: 100%; max-width: 380px; max-height: calc(var(--frum-vh, 100dvh) - 24px); overflow-y: auto; -webkit-overflow-scrolling: touch; box-sizing: border-box; }
    .frum__body { padding: 16px; }
    .frum__err { margin-bottom: 12px; }
    .frum .wpa-input { width: 100%; box-sizing: border-box; min-height: 44px; font-size: 16px; }
    .frum .wpa-btn { min-height: 44px; touch-action: manipulation; }
    .frum__actions { display: flex; justify-content: flex-end; gap: 8px; margin-top: 14px; }

    /* ===== TOOLBAR: nempel di atas saat scroll + dropdown style tidak ketutup ===== */
    .fr-editor-box { overflow: visible !important; }
    .fr-editor-box .ql-toolbar.ql-snow { position: -webkit-sticky; position: sticky; top: var(--fr-sticky-top, 0px); z-index: 50; background: #f6f7f7; box-sizing: border-box; }
    .fr-editor-box .ql-container { position: relative; z-index: 0; }
    .fr-editor-box .ql-toolbar .ql-picker-options { z-index: 60; max-height: 60vh; overflow-y: auto; background: #fff; box-shadow: 0 4px 14px rgba(0,0,0,.18); }
    .fr-editor-box .ql-toolbar .ql-picker-item { color: #1d2327; white-space: nowrap; }
    /* Heading pakai tombol H2 / H3 (tanpa dropdown, jadi tidak bisa ketutup) */
    .fr-editor-box .ql-toolbar button.ql-header svg { display: none; }
    .fr-editor-box .ql-toolbar button.ql-header { width: auto; min-width: 34px; font-weight: 700; font-size: 15px; line-height: 24px; color: #444; }
    .fr-editor-box .ql-toolbar button.ql-header[value="2"]::before { content: "H2"; }
    .fr-editor-box .ql-toolbar button.ql-header[value="3"]::before { content: "H3"; }
    .fr-editor-box .ql-toolbar button.ql-header.ql-active { color: #06c; }

    /* ===== TOOLBAR: semua ikon muat satu baris, tanpa geser (ikon kecil, area ketuk tinggi) ===== */
    .fr-editor-box .ql-toolbar.ql-snow { display: flex !important; flex-wrap: nowrap !important; overflow: visible !important; padding: 4px !important; }
    .fr-editor-box .ql-toolbar.ql-snow .ql-formats { display: flex !important; margin: 0 !important; min-width: 0; }
    .fr-editor-box .ql-toolbar.ql-snow .ql-formats + .ql-formats { margin-left: 2px !important; padding-left: 2px; border-left: 1px solid #dcdcde; }
    .fr-editor-box .ql-toolbar.ql-snow .ql-formats:nth-child(1) { flex: 2 1 0; }
    .fr-editor-box .ql-toolbar.ql-snow .ql-formats:nth-child(2) { flex: 4 1 0; }
    .fr-editor-box .ql-toolbar.ql-snow .ql-formats:nth-child(3) { flex: 2 1 0; }
    .fr-editor-box .ql-toolbar.ql-snow .ql-formats:nth-child(4) { flex: 2 1 0; }
    .fr-editor-box .ql-toolbar.ql-snow .ql-formats:nth-child(5) { flex: 4 1 0; }
    .fr-editor-box .ql-toolbar.ql-snow .ql-formats:nth-child(6) { flex: 1 1 0; }
    .fr-editor-box .ql-toolbar.ql-snow .ql-formats button { flex: 1 1 0; width: auto !important; min-width: 0 !important; height: 38px !important; padding: 0 !important; margin: 0 !important; float: none !important; display: flex; align-items: center; justify-content: center; touch-action: manipulation; -webkit-tap-highlight-color: rgba(34,113,177,.15); }
    .fr-editor-box .ql-toolbar.ql-snow .ql-formats button svg { float: none !important; width: 16px !important; height: 16px !important; max-width: 100%; }
    .fr-editor-box .ql-toolbar.ql-snow button.ql-header { font-size: 12px; line-height: 1; }
    @media (max-width: 330px) {
        .fr-editor-box .ql-toolbar.ql-snow { flex-wrap: wrap !important; }
        .fr-editor-box .ql-toolbar.ql-snow .ql-formats { flex: 1 1 auto !important; }
    }

    /* ===== Writing experience refresh: calmer hierarchy, more breathing room ===== */
    .wpa { --write-ink:#172033; --write-muted:#687386; --write-line:#e4e8ef; --write-soft:#f7f8fb; --write-accent:#4f46e5; }
    .wpa .wpa-head { display:flex; align-items:center; justify-content:space-between; gap:16px; margin:0 0 24px; }
    .wpa .wpa-h1 { color:var(--write-ink); font-size:clamp(24px,3vw,32px); line-height:1.2; letter-spacing:-.035em; font-weight:750; margin:0; }
    .wpa .wpa-editor { display:grid; grid-template-columns:minmax(0,1fr) 280px; align-items:start; gap:24px; }
    .wpa .wpa-editor__main,.wpa .wpa-editor__side { min-width:0; display:grid; gap:20px; }
    .wpa .wpa-editor__side { position:sticky; top:24px; }
    .wpa .wpa-box { background:#fff; border:1px solid var(--write-line); border-radius:16px; box-shadow:0 5px 22px rgba(25,35,55,.035); overflow:hidden; }
    .wpa .wpa-box__head { padding:17px 20px; border-bottom:1px solid #edf0f5; background:#fff; }
    .wpa .wpa-box__body { padding:22px; }
    .wpa .wpa-h2 { color:var(--write-ink); font-size:15px; font-weight:700; letter-spacing:-.01em; margin:0; }
    .wpa .wpa-field { margin:0 0 22px; }
    .wpa .wpa-field:last-child { margin-bottom:0; }
    .wpa .wpa-label { display:block; color:#344054; font-size:12px; font-weight:650; margin:0 0 8px; letter-spacing:.015em; }
    .wpa .wpa-input { width:100%; box-sizing:border-box; min-height:46px; border:1px solid #dce2eb; border-radius:10px; background:#fff; color:var(--write-ink); padding:11px 13px; font-size:14px; line-height:1.5; box-shadow:none; transition:border-color .16s,box-shadow .16s; }
    .wpa .wpa-input:focus { outline:0; border-color:#818cf8; box-shadow:0 0 0 3px rgba(99,102,241,.12); }
    .wpa .wpa-input--title { min-height:54px; font-size:19px; font-weight:650; letter-spacing:-.02em; }
    .wpa .wpa-input--mono { font-family:ui-monospace,SFMono-Regular,Menlo,monospace; font-size:13px; }
    .wpa textarea.wpa-input { resize:vertical; min-height:104px; }
    .wpa .wpa-help { color:var(--write-muted); font-size:12px; line-height:1.65; margin:8px 0 0; }
    .wpa .wpa-btn { min-height:42px; border-radius:10px; padding:9px 14px; font-size:13px; font-weight:600; transition:transform .15s,background .15s,border-color .15s; }
    .wpa .wpa-btn:hover { transform:translateY(-1px); }
    .wpa .wpa-btn--primary { background:var(--write-accent); border-color:var(--write-accent); box-shadow:0 4px 10px rgba(79,70,229,.16); }
    .wpa .wpa-stack { gap:10px; }
    .wpa .wpa-stack .wpa-btn { width:100%; }
    .wpa .wpa-editor__side .wpa-box__body { padding:18px; }
    .wpa .wpa-editor__side .wpa-field { margin-bottom:17px; }
    .wpa .fr-editor-box { overflow:visible!important; }
    .wpa .fr-editor-box .wpa-box__head { border-radius:16px 16px 0 0; }
    .wpa .fr-editor-box .ql-toolbar.ql-snow { border:0; border-bottom:1px solid var(--write-line); background:#f8f9fc; padding:9px!important; }
    .wpa .fr-editor-box .ql-container.ql-snow { border:0; }
    .wpa .fr-editor-box .ql-editor { min-height:420px; padding:26px; font-size:16px; line-height:1.85; color:#293449; }
    .wpa .fr-editor-box .ql-editor.ql-blank::before { left:26px; color:#a0a9b8; font-style:normal; }
    .wpa .wpa-cover { display:block; width:100%; height:auto; max-height:220px; object-fit:cover; border-radius:12px; margin:0 0 16px; }
    .wpa #generate-meta-description { background:#f6f7ff; border-color:#dfe2ff; color:#4f46e5; }
    .wpa #meta-description-count { color:#7b8495; }
    .wpa #meta-description-options > * { border-radius:9px; }
    /* Keep the SEO preview useful but visually secondary to writing. */
    .wpa .seo-panel,.wpa [class*="seo-panel"] { border-radius:12px; }
    @media (max-width:900px) {
      .wpa .wpa-editor { grid-template-columns:minmax(0,1fr); gap:18px; }
      .wpa .wpa-editor__side { position:static; grid-template-columns:repeat(2,minmax(0,1fr)); gap:14px; }
      .wpa .wpa-editor__side > .wpa-box:first-child { grid-column:1/-1; }
    }
    @media (max-width:560px) {
      .wpa { padding-left:12px!important; padding-right:12px!important; }
      .wpa .wpa-head { margin-bottom:17px; gap:10px; }
      .wpa .wpa-h1 { font-size:23px; }
      .wpa .wpa-editor__main { gap:14px; }
      .wpa .wpa-box { border-radius:13px; }
      .wpa .wpa-box__body { padding:16px; }
      .wpa .wpa-box__head { padding:14px 16px; }
      .wpa .wpa-field { margin-bottom:19px; }
      .wpa .wpa-input--title { font-size:17px; }
      .wpa .wpa-editor__side { grid-template-columns:minmax(0,1fr); }
      .wpa .wpa-editor__side > .wpa-box:first-child { grid-column:auto; }
      .wpa .fr-editor-box .ql-editor { min-height:340px; padding:18px; font-size:15px; }
      .wpa .fr-editor-box .ql-editor.ql-blank::before { left:18px; }
      .wpa .fr-editor-box .ql-toolbar.ql-snow { flex-wrap:wrap!important; overflow-x:auto!important; }
      .wpa #generate-meta-description { min-height:40px; }
    }

    /* Kunci lebar kolom: konten lebar (tabel) tidak boleh melebarkan halaman, cukup digeser di dalam tabelnya */
    .wpa .wpa-editor__main { grid-template-columns: minmax(0, 1fr); }
    .wpa .wpa-editor__main > *, .wpa .wpa-box, .wpa .fr-editor-box .ql-container, .wpa .fr-editor-box .ql-editor { min-width: 0; max-width: 100%; }
    .wpa .fr-editor-box .ql-editor .fr-table-wrap { max-width: 100%; }

    /* UX hotfix: Quill harus mengikuti tinggi konten, bukan membuat scroll area bersarang */
    .wpa .fr-editor-box .ql-container.ql-snow {
      height: auto !important;
      min-height: 0 !important;
      overflow: visible !important;
    }
    .wpa .fr-editor-box .ql-editor {
      height: auto !important;
      max-height: none !important;
      min-height: 460px;
      overflow-y: visible !important;
      overflow-x: hidden !important;
      box-sizing: border-box;
      white-space: pre-wrap;
      overflow-wrap: anywhere;
      text-align: left;
      font-size: 16px !important;
      line-height: 1.75 !important;
    }
    .wpa .fr-editor-box .ql-editor p { margin: 0 0 1em; }
    .wpa .fr-editor-box .ql-editor h2 { margin: 1.4em 0 .55em; line-height: 1.3; }
    .wpa .fr-editor-box .ql-editor h3 { margin: 1.2em 0 .5em; line-height: 1.35; }
    .wpa .fr-editor-box .ql-toolbar.ql-snow {
      flex-wrap: wrap !important;
      overflow: visible !important;
      gap: 3px;
    }
    .wpa .fr-editor-box .ql-toolbar.ql-snow .ql-formats { flex: 0 0 auto !important; }
    @media (max-width: 560px) {
      .wpa .fr-editor-box .ql-editor { min-height: 340px; font-size: 15px !important; padding: 18px; }
    }
</style>
<script>
    // Hitung tinggi header admin yang ikut menempel (kalau ada), supaya toolbar tidak ketimpa
    (function () {
        function calc() {
            var top = 0, tb = document.querySelector('.fr-editor-box .ql-toolbar');
            var els = document.querySelectorAll('body *');
            for (var i = 0; i < els.length && i < 400; i++) {
                var el = els[i];
                if (tb && (tb.contains(el) || el.contains(tb))) continue;
                var cs = getComputedStyle(el);
                if ((cs.position === 'fixed' || cs.position === 'sticky') && cs.display !== 'none') {
                    var r = el.getBoundingClientRect();
                    if (r.top <= 1 && r.height > 0 && r.height < 160 && r.width > window.innerWidth * 0.5) top = Math.max(top, r.bottom);
                }
            }
            document.documentElement.style.setProperty('--fr-sticky-top', Math.round(top) + 'px');
        }
        calc(); window.addEventListener('resize', calc); window.addEventListener('load', calc);
    })();
</script>
<script src="https://cdn.quilljs.com/1.3.6/quill.js"></script>
<script>
    // Tahan posisi scroll: setelah popup foto/video/tabel ditutup atau gambar dimuat, halaman TIDAK boleh lompat ke atas
    var frScrollY = 0;
    function frHoldScroll(y) {
        var stop = false, n = 0;
        function cancel() { stop = true; }
        window.addEventListener('touchstart', cancel, { passive: true, once: true });
        window.addEventListener('wheel', cancel, { passive: true, once: true });
        (function tick() {
            if (stop || n++ > 16) return;
            if (Math.abs(window.pageYOffset - y) > 2) window.scrollTo(0, y);
            setTimeout(tick, 50);
        })();
    }
</script>
<script>
    // ===== TABEL: blok khusus "frtable" (didaftarkan SEBELUM Quill dibuat) =====
    var FR_TBL_MAX_ROWS = 50, FR_TBL_MAX_COLS = 12;

    function frEsc(s) {
        return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }
    function frCellText(cell) {
        var c = cell.cloneNode(true);
        Array.prototype.forEach.call(c.querySelectorAll('br'), function (b) { b.parentNode.replaceChild(document.createTextNode('\n'), b); });
        return c.textContent.replace(/\u00a0/g, ' ');
    }
    function frDefaultModel() {
        return { header: true, rows: [['', '', ''], ['', '', ''], ['', '', '']] };
    }
    // HTML <table> -> model {header, rows}
    function frReadTable(html) {
        var doc = new DOMParser().parseFromString('<!doctype html><body>' + html, 'text/html');
        var t = doc.querySelector('table'), rows = [], header = false, cols = 0, i, j;
        if (t) {
            for (i = 0; i < t.rows.length && i < FR_TBL_MAX_ROWS; i++) {
                var r = t.rows[i], cells = [];
                for (j = 0; j < r.cells.length && j < FR_TBL_MAX_COLS; j++) cells.push(frCellText(r.cells[j]));
                rows.push(cells);
                cols = Math.max(cols, cells.length);
                if (i === 0 && r.parentNode.tagName === 'THEAD') header = true;
            }
        }
        if (!rows.length || !cols) return frDefaultModel();
        rows.forEach(function (r) { while (r.length < cols) r.push(''); });
        return { header: header, rows: rows };
    }
    // model -> HTML <table> yang bersih (semua teks di-escape)
    function frBuildTable(m) {
        var h = '<table>';
        m.rows.forEach(function (row, i) {
            var isHead = m.header && i === 0, tag = isHead ? 'th' : 'td';
            var tr = '<tr>' + row.map(function (c) {
                return '<' + tag + (isHead ? ' scope="col"' : '') + '>' + frEsc(c.trim()).replace(/\r?\n/g, '<br>') + '</' + tag + '>';
            }).join('') + '</tr>';
            if (isHead) h += '<thead>' + tr + '</thead><tbody>';
            else { if (i === 0) h += '<tbody>'; h += tr; }
        });
        return h + '</tbody></table>';
    }

    var FrBlockEmbed = Quill.import('blots/block/embed');
    class FrTableBlot extends FrBlockEmbed {
        static create(value) {
            var node = super.create();
            node.setAttribute('contenteditable', 'false');
            node.innerHTML = frBuildTable(frReadTable(String(value || '')));
            return node;
        }
        static value(node) {
            var t = node.querySelector('table');
            return t ? t.outerHTML : null;
        }
    }
    FrTableBlot.blotName = 'frtable';
    FrTableBlot.tagName = 'div';
    FrTableBlot.className = 'fr-table-wrap';
    Quill.register(FrTableBlot);

    Quill.import('ui/icons')['frtable'] = '<svg viewBox="0 0 18 18"><rect class="ql-stroke" x="2" y="3" width="14" height="12"></rect><line class="ql-stroke" x1="2" x2="16" y1="7" y2="7"></line><line class="ql-stroke" x1="2" x2="16" y1="11" y2="11"></line><line class="ql-stroke" x1="7" x2="7" y1="3" y2="15"></line></svg>';

    // Image blot khusus agar sumber foto tetap tersimpan saat artikel diedit.
    var BaseImageBlot = Quill.import('formats/image');
    class FrImageBlot extends BaseImageBlot {
        static create(value) {
            var data = (value && typeof value === 'object') ? value : { url: value, source: '' };
            var node = super.create(data.url || '');
            if (data.source) node.setAttribute('data-source', data.source);
            return node;
        }
        static value(node) {
            return { url: node.getAttribute('src') || '', source: node.getAttribute('data-source') || '' };
        }
    }
    FrImageBlot.blotName = 'image';
    FrImageBlot.tagName = 'IMG';
    Quill.register(FrImageBlot, true);

    var quill = new Quill('#editor-container', {
        theme: 'snow',
        modules: {
            toolbar: [
                [{ 'header': 2 }, { 'header': 3 }],
                ['bold', 'italic', 'underline', 'strike'],
                ['blockquote', 'code-block'],
                [{ 'list': 'ordered'}, { 'list': 'bullet' }],
                ['link', 'image', 'video', 'frtable'],
                ['clean']
            ]
        }
    });

    // Ubah link YouTube/Vimeo biasa jadi link embed
    function toEmbedUrl(url) {
        var m;
        if ((m = url.match(/(?:youtube\.com\/(?:watch\?(?:.*&)?v=|embed\/|shorts\/|live\/)|youtu\.be\/)([\w-]{11})/))) return 'https://www.youtube.com/embed/' + m[1];
        if ((m = url.match(/vimeo\.com\/(?:video\/)?(\d+)/))) return 'https://player.vimeo.com/video/' + m[1];
        return url;
    }

    // Tombol Foto & Video: sisipkan lewat link (popup custom, bukan prompt bawaan browser)
    (function () {
        var modal = document.getElementById('frum');
        var inp = document.getElementById('frumUrl');
        var errBox = document.getElementById('frumErr');
        var ttl = document.getElementById('frumTitle');
        var lbl = document.getElementById('frumLabel');
        var help = document.getElementById('frumHelp');
        var okBtn = document.getElementById('frumOk');
        var mode = null, index = 0, savedY = 0;
        var TXT = {
            image: { title: 'Sisipkan Foto', label: 'Link Foto', help: 'Tempel link gambar (jpg, png, webp, dll) yang diawali https://' },
            video: { title: 'Sisipkan Video', label: 'Link Video', help: 'Tempel link YouTube / Vimeo, atau link embed. Link biasa akan otomatis diubah jadi embed.' }
        };

        function showErr(msg) { errBox.textContent = msg || ''; errBox.hidden = !msg; }
        function open(kind) {
            var r = quill.getSelection() || quill.getSelection(true);
            index = r ? r.index : Math.max(0, quill.getLength() - 1);
            savedY = window.pageYOffset;
            mode = kind;
            ttl.textContent = TXT[kind].title;
            lbl.textContent = TXT[kind].label;
            help.textContent = TXT[kind].help;
            inp.value = '';
            showErr('');
            modal.classList.add('is-open');
            document.documentElement.classList.add('frtm-lock');
            setTimeout(function () { try { inp.focus({ preventScroll: true }); } catch (e) { inp.focus(); } }, 60);
        }
        function close() {
            mode = null;
            modal.classList.remove('is-open');
            document.documentElement.classList.remove('frtm-lock');
            inp.blur();
            frHoldScroll(savedY);
        }
        // Nama sumber foto yang lebih rapi dari daftar domain populer (tanpa API)
        var srcCache = {};
        function smartSource(url, at) {
            var host = '';
            try { host = new URL(url).hostname.replace(/^www\./i, ''); } catch (e) { return; }
            var node = null;
            try { var lf = quill.getLeaf(at)[0]; if (lf && lf.domNode && lf.domNode.tagName === 'IMG') node = lf.domNode; } catch (e) {}
            if (!node) return;
            function apply(name) { if (name) node.setAttribute('data-source', name); }
            if (srcCache[host]) { apply(srcCache[host]); return; }
            var SRC_MAP = {
                'cnnindonesia.com': 'CNN Indonesia', 'bola.com': 'Bola.com', 'detik.net.id': 'Detik', 'detik.com': 'Detik',
                'wikimedia.org': 'Wikimedia Commons', 'twimg.com': 'X', 'unsplash.com': 'Unsplash', 'goal.com': 'Goal',
                'okezone.com': 'Okezone', 'ytimg.com': 'YouTube', 'kompas.com': 'Kompas', 'kompas.id': 'Kompas',
                'tempo.co': 'Tempo', 'cnbcindonesia.com': 'CNBC Indonesia', 'liputan6.com': 'Liputan6', 'tribunnews.com': 'Tribunnews',
                'antaranews.com': 'ANTARA', 'espncdn.com': 'ESPN', 'skysports.com': 'Sky Sports', 'bbc.co.uk': 'BBC', 'bbci.co.uk': 'BBC',
                'formula1.com': 'Formula 1', 'instagram.com': 'Instagram', 'fbcdn.net': 'Facebook', 'pexels.com': 'Pexels'
            };
            var h2 = host.toLowerCase(), name = '';
            Object.keys(SRC_MAP).some(function (k) { if (h2 === k || h2.slice(-(k.length + 1)) === '.' + k) { name = SRC_MAP[k]; return true; } return false; });
            if (name) { srcCache[host] = name; apply(name); }
        }
        function submit() {
            if (!mode) return;
            var url = inp.value.trim();
            if (!url) { showErr('Link belum diisi.'); inp.focus(); return; }
            if (!/^https?:\/\//i.test(url)) { showErr('Link harus diawali http:// atau https://'); inp.focus(); return; }
            var kind = mode, at = index;
            var source = '';
            if (kind === 'image') {
                try {
                    var host = new URL(url).hostname.replace(/^www\./i, '');
                    var parts = host.split('.');
                    if (parts.length > 2) parts.pop();
                    source = parts.join('.');
                    source = source.replace(/[-_]+/g, ' ').replace(/\b\w/g, function (c) { return c.toUpperCase(); });
                } catch (e) {}
            }
            close();
            if (kind === 'image') quill.insertEmbed(at, 'image', { url: url, source: source }, 'user');
            else quill.insertEmbed(at, kind, toEmbedUrl(url), 'user');
            quill.setSelection(at + 1, 0, 'silent');
            frHoldScroll(savedY);
            try {
                var leaf = quill.getLeaf(at)[0];
                if (leaf && leaf.domNode && leaf.domNode.tagName === 'IMG') leaf.domNode.addEventListener('load', function () { frHoldScroll(savedY); });
            } catch (e) {}
            if (kind === 'image') smartSource(url, at);
        }

        okBtn.addEventListener('click', submit);
        document.getElementById('frumCancel').addEventListener('click', close);
        inp.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') { e.preventDefault(); submit(); }
        });
        modal.addEventListener('click', function (e) { if (e.target === modal) close(); });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && mode) close();
        });

        // Sesuaikan popup dengan area layar ketika keyboard iOS terbuka.
        (function () {
            var vv = window.visualViewport;
            function fitModalToKeyboard() {
                var h = vv ? vv.height : window.innerHeight;
                document.documentElement.style.setProperty('--frum-vh', Math.max(240, h) + 'px');
            }
            fitModalToKeyboard();
            if (vv) {
                vv.addEventListener('resize', fitModalToKeyboard);
                vv.addEventListener('scroll', fitModalToKeyboard);
            }
            window.addEventListener('resize', fitModalToKeyboard);
        })();

        var toolbar = quill.getModule('toolbar');
        toolbar.addHandler('image', function () { open('image'); });
        toolbar.addHandler('video', function () { open('video'); });
    })();

    // Auto-generate slug (sama seperti post-create: ikut judul, kosong kalau judul dihapus)
    document.getElementById('title').addEventListener('input', function() {
        document.getElementById('slug').value = this.value.toLowerCase().trim().replace(/[\s\W-]+/g, '-').replace(/^-+|-+$/g, '');
    });

    // ===== TABEL: popup editor =====
    (function () {
        var Delta = Quill.import('delta');
        var modal = document.getElementById('frtm');
        var wrap = document.getElementById('frtmGridWrap');
        var errBox = document.getElementById('frtmErr');
        var headChk = document.getElementById('frtmHead');
        var danger = document.getElementById('frtmDanger');
        var st = null;   // { model, index, editing }

        function el(id) { return document.getElementById(id); }
        function showErr(msg) { errBox.textContent = msg || ''; errBox.hidden = !msg; }
        function grow(t) { t.style.height = 'auto'; t.style.height = Math.max(34, t.scrollHeight) + 'px'; }
        function colName(c) { var n = ''; c++; while (c > 0) { var k = (c - 1) % 26; n = String.fromCharCode(65 + k) + n; c = Math.floor((c - 1) / 26); } return n; }

        function render() {
            var m = st.model, rows = m.rows.length, cols = m.rows[0].length, r, c, wid = [];
            // lebar kolom mengikuti isi terpanjang (kolom angka jadi sempit, kolom nama lebih lebar)
            for (c = 0; c < cols; c++) {
                var len = 0;
                for (r = 0; r < rows; r++) String(m.rows[r][c]).split('\n').forEach(function (l) { len = Math.max(len, l.length); });
                wid.push(Math.round(Math.min(240, Math.max(len ? 56 : 110, len * 9 + 22))));
            }
            var h = '<table class="frtm-grid' + (m.header ? ' has-head' : '') + '"><thead><tr><th class="rowh"></th>';
            for (c = 0; c < cols; c++) {
                h += '<th><span class="frtm-cell">' + colName(c) + '<button type="button" class="frtm-x" data-col="' + c + '" title="Hapus kolom ' + colName(c) + '" aria-label="Hapus kolom ' + colName(c) + '"' + (cols <= 1 ? ' disabled' : '') + '>&times;</button></span></th>';
            }
            h += '</tr></thead><tbody>';
            for (r = 0; r < rows; r++) {
                h += '<tr><th class="rowh"><span class="frtm-cell">' + (r + 1) + '<button type="button" class="frtm-x" data-row="' + r + '" title="Hapus baris ' + (r + 1) + '" aria-label="Hapus baris ' + (r + 1) + '"' + (rows <= 1 ? ' disabled' : '') + '>&times;</button></span></th>';
                for (c = 0; c < cols; c++) {
                    h += '<td><textarea class="wpa-input" rows="1" style="width:' + wid[c] + 'px" data-r="' + r + '" data-c="' + c + '" aria-label="Baris ' + (r + 1) + ', kolom ' + (c + 1) + '" autocapitalize="sentences">' + frEsc(m.rows[r][c]) + '</textarea></td>';
                }
                h += '</tr>';
            }
            wrap.innerHTML = h + '</tbody></table>';
            Array.prototype.forEach.call(wrap.querySelectorAll('textarea'), grow);
        }

        function open(model, index, editing) {
            st = { model: model, index: index, editing: editing };
            headChk.checked = !!model.header;
            danger.hidden = !editing;
            el('frtmTitle').textContent = editing ? 'Edit Tabel' : 'Tabel Baru';
            showErr(''); showOk(''); code.value = '';
            setSql(!editing);   // tabel baru: panel tempel langsung terbuka
            render();
            modal.classList.add('is-open');
            document.documentElement.classList.add('frtm-lock');
            frScrollY = window.pageYOffset;
            modal.querySelector('.frtm__body').scrollTop = 0;
        }
        function close() {
            modal.classList.remove('is-open');
            document.documentElement.classList.remove('frtm-lock');
            wrap.innerHTML = '';
            st = null;
            frHoldScroll(frScrollY);
        }

        wrap.addEventListener('input', function (e) {
            var t = e.target;
            if (t.tagName !== 'TEXTAREA') return;
            st.model.rows[+t.getAttribute('data-r')][+t.getAttribute('data-c')] = t.value;
            grow(t);
        });
        wrap.addEventListener('click', function (e) {
            var b = e.target.closest ? e.target.closest('.frtm-x') : null;
            if (!b || b.disabled) return;
            var m = st.model;
            if (b.hasAttribute('data-row') && m.rows.length > 1) m.rows.splice(+b.getAttribute('data-row'), 1);
            else if (b.hasAttribute('data-col') && m.rows[0].length > 1) {
                var c = +b.getAttribute('data-col');
                m.rows.forEach(function (row) { row.splice(c, 1); });
            }
            render();
        });
        el('frtmAddRow').addEventListener('click', function () {
            var m = st.model;
            if (m.rows.length >= FR_TBL_MAX_ROWS) { showErr('Maksimal ' + FR_TBL_MAX_ROWS + ' baris.'); return; }
            showErr('');
            var row = []; for (var i = 0; i < m.rows[0].length; i++) row.push('');
            m.rows.push(row);
            render();
            var last = wrap.querySelector('textarea[data-r="' + (m.rows.length - 1) + '"][data-c="0"]');
            if (last && last.scrollIntoView) last.scrollIntoView({ block: 'nearest' });
        });
        el('frtmAddCol').addEventListener('click', function () {
            var m = st.model;
            if (m.rows[0].length >= FR_TBL_MAX_COLS) { showErr('Maksimal ' + FR_TBL_MAX_COLS + ' kolom.'); return; }
            showErr('');
            m.rows.forEach(function (row) { row.push(''); });
            render();
        });
        headChk.addEventListener('change', function () {
            st.model.header = headChk.checked;
            var g = wrap.querySelector('.frtm-grid');
            if (g) g.classList.toggle('has-head', headChk.checked);
        });
        // ===== Tempel SQL / Markdown / Excel -> isi tabel (diproses di browser, tidak menyentuh database) =====
        function frSplitTop(s, sep) {   // pecah per pemisah, abaikan yang ada di dalam kutip / kurung
            var out = [], cur = '', depth = 0, q = '', i, ch;
            for (i = 0; i < s.length; i++) {
                ch = s[i];
                if (q) {
                    cur += ch;
                    if (ch === '\\' && q !== '`') { cur += s[++i] || ''; continue; }
                    if (ch === q) { if (s[i + 1] === q) cur += s[++i]; else q = ''; }
                    continue;
                }
                if (ch === "'" || ch === '"' || ch === '`') { q = ch; cur += ch; continue; }
                if (ch === '(') depth++;
                else if (ch === ')') depth--;
                if (ch === sep && depth === 0) { out.push(cur); cur = ''; continue; }
                cur += ch;
            }
            if (cur.trim()) out.push(cur);
            return out;
        }
        function frSqlStrip(s) {   // buang komentar SQL (-- , #, /* */) di luar kutip
            var out = '', q = '', i, ch, e;
            for (i = 0; i < s.length; i++) {
                ch = s[i];
                if (q) { out += ch; if (ch === '\\' && q !== '`') out += s[++i] || ''; else if (ch === q) q = ''; continue; }
                if (ch === "'" || ch === '"' || ch === '`') { q = ch; out += ch; continue; }
                if ((ch === '-' && s[i + 1] === '-') || ch === '#') { while (i < s.length && s[i] !== '\n') i++; out += '\n'; continue; }
                if (ch === '/' && s[i + 1] === '*') { e = s.indexOf('*/', i + 2); i = e < 0 ? s.length : e + 1; out += ' '; continue; }
                out += ch;
            }
            return out;
        }
        function frUnq(n) { return String(n).trim().replace(/^[`"\[]/, '').replace(/[`"\]]$/, ''); }
        function frTkey(n) { return frUnq(String(n).split('.').pop()).toLowerCase(); }
        function frLabel(n) {   // pos -> Pos, nama_tim -> Nama Tim; `Waktu / Gap` dibiarkan apa adanya
            n = frUnq(n);
            return /^[a-z0-9_]+$/.test(n) ? n.replace(/_+/g, ' ').trim().replace(/(^|\s)\S/g, function (c) { return c.toUpperCase(); }) : n;
        }
        function frSqlVal(v) {
            v = v.trim();
            if (/^null$/i.test(v)) return '';
            v = v.replace(/^(?:N|_\w+)(?=')/i, '');
            var q = v.charAt(0);
            if ((q !== "'" && q !== '"') || v.length < 2 || v.charAt(v.length - 1) !== q) return v;
            var s = v.slice(1, -1), o = '', i, n;
            for (i = 0; i < s.length; i++) {
                if (s[i] === '\\' && i + 1 < s.length) { n = s[++i]; o += n === 'n' ? '\n' : n === 't' ? '\t' : (n === 'r' || n === '0') ? '' : n; }
                else if (s[i] === q && s[i + 1] === q) { o += q; i++; }
                else o += s[i];
            }
            return o;
        }
        function frParseSql(src) {
            var defs = {}, head = null, rows = [];   // defs: nama tabel -> {cols, auto}; kolom AUTO_INCREMENT (id) dibuang
            frSplitTop(frSqlStrip(src), ';').forEach(function (st) {
                var k = st.search(/\b(CREATE\s+(?:TEMPORARY\s+)?TABLE|INSERT|REPLACE)\b/i), m;
                if (k < 0) return;
                st = st.slice(k).trim();
                if ((m = st.match(/^CREATE\s+(?:TEMPORARY\s+)?TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?([^\s(]+)\s*\(([\s\S]*)\)[^)]*$/i))) {
                    var cols = [], auto = {};
                    frSplitTop(m[2], ',').forEach(function (d) {
                        d = d.trim();
                        if (!d || /^(PRIMARY|KEY|UNIQUE|INDEX|CONSTRAINT|FOREIGN|CHECK|FULLTEXT|SPATIAL)\b/i.test(d)) return;
                        var nm = d.match(/^(`[^`]+`|"[^"]+"|\[[^\]]+\]|\S+)/);
                        if (!nm) return;
                        if (/\bAUTO_?INCREMENT\b|\bSERIAL\b/i.test(d)) auto[frUnq(nm[1]).toLowerCase()] = 1;
                        cols.push(nm[1]);
                    });
                    defs[frTkey(m[1])] = { cols: cols, auto: auto };
                    return;
                }
                if ((m = st.match(/^(?:INSERT|REPLACE)\s+(?:(?:LOW_PRIORITY|DELAYED|HIGH_PRIORITY|IGNORE)\s+)*(?:INTO\s+)?([^\s(]+)\s*(?:\(([^)]*)\))?\s*VALUES?\s*([\s\S]*)$/i))) {
                    var def = defs[frTkey(m[1])] || { cols: null, auto: {} };
                    var raw = m[2] ? frSplitTop(m[2], ',') : def.cols;
                    var keep = raw ? raw.map(function (c) { return !def.auto[frUnq(c).toLowerCase()]; }) : null;
                    function pick(arr) { return keep ? arr.filter(function (x, i) { return keep[i] !== false; }) : arr; }
                    if (raw && !head) head = pick(raw).map(frLabel);
                    frSplitTop(m[3].replace(/\bON\s+DUPLICATE\s+KEY[\s\S]*$/i, ''), ',').forEach(function (t) {
                        t = t.trim();
                        if (t.charAt(0) !== '(') return;
                        rows.push(pick(frSplitTop(t.slice(1, t.lastIndexOf(')')), ',').map(frSqlVal)));
                    });
                }
            });
            if (!head) {
                var ks = Object.keys(defs);
                if (ks.length) { var d0 = defs[ks[0]]; head = d0.cols.filter(function (c) { return !d0.auto[frUnq(c).toLowerCase()]; }).map(frLabel); }
            }
            if (!rows.length && !(head && head.length)) throw new Error('Tidak ada data yang terbaca. Pastikan ada perintah INSERT INTO ... VALUES (...).');
            var all = rows.slice(), header = false;
            if (head && head.length) { all.unshift(head); header = true; }
            return { header: header, rows: all };
        }
        function frParseMd(lines) {
            var rows = [], header = false;
            lines.forEach(function (l) {
                l = l.trim();
                if (l.indexOf('|') < 0) return;
                if (/^\|?\s*:?-{2,}:?\s*(\|\s*:?-{2,}:?\s*)*\|?$/.test(l)) { if (rows.length === 1) header = true; return; }
                l = l.replace(/^\|/, '').replace(/\|$/, '');
                rows.push(l.split(/(?<!\\)\|/).map(function (c) { return c.replace(/\\\|/g, '|').replace(/\*\*(.+?)\*\*/g, '$1').replace(/<br\s*\/?>/gi, '\n').trim(); }));
            });
            return { header: header, rows: rows };
        }
        function frParseDelim(src, d) {
            var rows = [], row = [], cur = '', q = false, i, ch;
            for (i = 0; i < src.length; i++) {
                ch = src[i];
                if (q) { if (ch === '"') { if (src[i + 1] === '"') { cur += '"'; i++; } else q = false; } else cur += ch; continue; }
                if (ch === '"' && cur.trim() === '') { q = true; cur = ''; continue; }
                if (ch === d) { row.push(cur); cur = ''; continue; }
                if (ch === '\n') { row.push(cur); rows.push(row); row = []; cur = ''; continue; }
                cur += ch;
            }
            if (cur !== '' || row.length) { row.push(cur); rows.push(row); }
            return rows.map(function (r) { return r.map(function (c) { return c.trim(); }); })
                       .filter(function (r) { return r.some(function (c) { return c !== ''; }); });
        }
        function frParse(src) {
            src = String(src || '').replace(/\r\n?/g, '\n').replace(/```[\w-]*/g, '').trim();
            if (!src) throw new Error('Kodenya masih kosong.');
            if (/\b(?:INSERT|REPLACE)\b[\s\S]*?\bVALUES?\b|\bCREATE\s+(?:TEMPORARY\s+)?TABLE\b/i.test(src)) return { kind: 'SQL', model: frParseSql(src) };
            var lines = src.split('\n');
            if (lines.filter(function (l) { return /^\s*\|.*\|/.test(l); }).length >= 2) return { kind: 'Tabel Markdown', model: frParseMd(lines) };
            var first = lines[0], d = src.indexOf('\t') >= 0 ? '\t' : (first.split(';').length > first.split(',').length ? ';' : ',');
            var rows = frParseDelim(src, d);
            if (!rows.length) throw new Error('Format tidak dikenali.');
            return { kind: d === '\t' ? 'Data spreadsheet' : 'CSV', model: { header: rows.length > 1, rows: rows } };
        }
        // Rapikan hasil: potong ke batas, samakan jumlah kolom
        function frFit(m) {
            var warn = [], rows = m.rows.slice(), cols = 1;
            if (rows.length > FR_TBL_MAX_ROWS) { warn.push('Dipotong jadi ' + FR_TBL_MAX_ROWS + ' baris (batas maksimal).'); rows = rows.slice(0, FR_TBL_MAX_ROWS); }
            rows.forEach(function (r) { cols = Math.max(cols, r.length); });
            if (cols > FR_TBL_MAX_COLS) { warn.push('Dipotong jadi ' + FR_TBL_MAX_COLS + ' kolom (batas maksimal).'); cols = FR_TBL_MAX_COLS; }
            rows = rows.map(function (r) { r = r.slice(0, cols).map(String); while (r.length < cols) r.push(''); return r; });
            function blank() { var r = []; for (var i = 0; i < cols; i++) r.push(''); return r; }
            if (!rows.length) rows.push(blank());
            if (m.header && rows.length === 1) rows.push(blank());
            return { model: { header: !!m.header, rows: rows }, warn: warn };
        }

        var code = el('frtmCode'), sqlBox = el('frtmSql'), sqlBtn = el('frtmSqlToggle'), okBox = el('frtmOk');
        function showOk(msg) { okBox.textContent = msg || ''; okBox.hidden = !msg; }
        function setSql(show) { sqlBox.hidden = !show; sqlBtn.setAttribute('aria-expanded', show ? 'true' : 'false'); sqlBtn.classList.toggle('wpa-btn--primary', show); }
        sqlBtn.addEventListener('click', function () { setSql(sqlBox.hidden); if (!sqlBox.hidden) code.focus(); });
        function runPaste() {
            var res;
            try { res = frParse(code.value); } catch (e) { showErr(e.message); return; }
            var hasData = st.model.rows.some(function (row) { return row.some(function (c) { return c.trim() !== ''; }); });
            if (hasData && !confirm('Isi tabel sekarang akan diganti dengan hasil ini. Lanjut?')) return;
            var f = frFit(res.model);
            st.model = f.model;
            headChk.checked = f.model.header;
            showErr('');
            render();
            setSql(false);
            var n = f.model.rows.length - (f.model.header ? 1 : 0);
            showOk(res.kind + ' terbaca: ' + n + ' baris \u00d7 ' + f.model.rows[0].length + ' kolom. ' + (f.warn.length ? f.warn.join(' ') + ' ' : '') + 'Cek dulu, edit kalau ada yang salah, lalu Simpan.');
            wrap.scrollTop = 0; wrap.scrollLeft = 0;
        }
        el('frtmRun').addEventListener('click', runPaste);
        code.addEventListener('keydown', function (e) { if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) { e.preventDefault(); runPaste(); } });


        el('frtmCancel').addEventListener('click', close);
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && st) close();
        });

        el('frtmSave').addEventListener('click', function () {
            var m = st.model, any = m.rows.some(function (row) { return row.some(function (c) { return c.trim() !== ''; }); });
            if (!any) { showErr('Isi minimal satu sel dulu sebelum menyimpan.'); return; }
            var html = frBuildTable(m), index = st.index;
            if (st.editing) {
                quill.updateContents(new Delta().retain(index).delete(1).insert({ frtable: html }), 'user');
            } else {
                quill.insertEmbed(index, 'frtable', html, 'user');
            }
            close();
            quill.setSelection(index + 1, 0, 'silent');
        });
        el('frtmDelete').addEventListener('click', function () {
            if (!st || !st.editing) return;
            if (!confirm('Hapus tabel ini dari artikel?')) return;
            quill.deleteText(st.index, 1, 'user');
            close();
        });

        // Tombol "tabel" di toolbar -> buka popup (tabel baru)
        quill.getModule('toolbar').addHandler('frtable', function () {
            var range = quill.getSelection(true);
            open(frDefaultModel(), range ? range.index : Math.max(0, quill.getLength() - 1), false);
        });
        var tbBtn = document.querySelector('.ql-toolbar .ql-frtable');
        if (tbBtn) { tbBtn.setAttribute('title', 'Sisipkan tabel'); tbBtn.setAttribute('aria-label', 'Sisipkan tabel'); }

        // Ketuk tabel di dalam artikel -> buka popup (edit)
        quill.root.addEventListener('click', function (e) {
            var w = e.target.closest ? e.target.closest('.fr-table-wrap') : null;
            if (!w) return;
            var blot = Quill.find(w);
            if (!blot) return;
            e.preventDefault();
            open(frReadTable(w.innerHTML), quill.getIndex(blot), true);
        });
    })();

    document.getElementById('form-artikel').onsubmit = function() {
        // Salin isi editor lalu buang atribut khusus editor (contenteditable) dari tabel
        var clone = document.querySelector('.ql-editor').cloneNode(true);
        Array.prototype.forEach.call(clone.querySelectorAll('.fr-table-wrap'), function (w) { w.removeAttribute('contenteditable'); });
        // Highlight warna latar hanya penanda di editor: jangan ikut tersimpan
        Array.prototype.forEach.call(clone.querySelectorAll('span[style*="background"]'), function (sp) {
            while (sp.firstChild) sp.parentNode.insertBefore(sp.firstChild, sp);
            sp.parentNode.removeChild(sp);
        });
        var htmlContent = clone.innerHTML;
        if (htmlContent === '<p><br></p>') {
            var n = document.getElementById('formNotice');
            n.textContent = 'Isi artikel tidak boleh kosong!';
            n.hidden = false;
            n.scrollIntoView({ behavior: 'smooth', block: 'center' });
            return false;
        }
        document.getElementById('content_hidden').value = htmlContent;
    };
</script>

<script>
    // ===== Judul SEO & Tag: penghitung karakter + pratinjau tag =====
    (function () {
        var tTitle = document.getElementById('seo_title');
        var tTags = document.getElementById('tags');
        var cnt = document.getElementById('seo-title-count');
        var prev = document.getElementById('tags-preview');
        if (!tTitle || !tTags) return;

        function updTitle() {
            var n = Array.from(tTitle.value).length;
            cnt.textContent = n + '/55';
            cnt.style.color = n > 60 ? '#b32d2e' : '';
        }
        function updTags() {
            prev.innerHTML = '';
            tTags.value.split(',').map(function (s) { return s.trim(); }).filter(Boolean).forEach(function (t) {
                var c = document.createElement('span');
                c.textContent = t;
                c.style.cssText = 'border:1px solid #dfe2ff;background:#f6f7ff;color:#4f46e5;border-radius:999px;padding:4px 11px;font-size:12px;font-weight:600';
                prev.appendChild(c);
            });
        }

        tTitle.addEventListener('input', updTitle);
        tTags.addEventListener('input', updTags);
        updTitle(); updTags();

    })();
</script>


<script>
    // ===== Hitung karakter ringkasan =====
    (function () {
        var ex = document.getElementById('excerpt'), c = document.getElementById('meta-description-count');
        if (!ex || !c) return;
        function upd() { c.textContent = Array.from(ex.value).length + '/160 karakter'; }
        ex.addEventListener('input', upd); upd();
    })();

</script>

<style>
    /* ===== iPhone: cegah auto-zoom saat fokus ke kolom (iOS zoom kalau font < 16px) ===== */
    @media (max-width: 900px), (pointer: coarse) {
        .wpa input[type="text"], .wpa input[type="url"], .wpa input[type="datetime-local"],
        .wpa input:not([type]), .wpa select, .wpa textarea, .wpa .wpa-input, .wpa .wpa-input--title,
        .wpa .wpa-input--mono, .wpa .fr-editor-box .ql-editor, .wpa .fr-editor-box .ql-editor p,
        .wpa .fr-editor-box .ql-editor li, .wpa .fr-editor-box .ql-editor h2, .wpa .fr-editor-box .ql-editor h3 {
            font-size: 16px !important;
        }
        .wpa .fr-editor-box .ql-editor h2 { font-size: 20px !important; }
        .wpa .fr-editor-box .ql-editor h3 { font-size: 18px !important; }
        .wpa .wpa-input--title { font-size: 18px !important; }
        .wpa textarea.wpa-input, .wpa .wpa-input { -webkit-text-size-adjust: 100%; text-size-adjust: 100%; }
    }
    html { -webkit-text-size-adjust: 100%; text-size-adjust: 100%; }
</style>
<script>
    // iPhone: kunci skala halaman admin supaya kolom/toolbar tidak ikut membesar saat mengetik
    (function () {
        if (!/iP(hone|ad|od)/.test(navigator.userAgent) && !(navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1)) return;
        var m = document.querySelector('meta[name="viewport"]');
        if (!m) { m = document.createElement('meta'); m.name = 'viewport'; m.content = 'width=device-width, initial-scale=1'; document.head.appendChild(m); }
        if (!/maximum-scale/.test(m.content)) m.content += ', maximum-scale=1';
    })();
</script>

<style>
    /* Toolbar melayang di atas area yang terlihat saat keyboard HP terbuka (sticky biasa ikut ketutup di iOS) */
    /* Editor tinggi tetap, isi di-scroll di dalam kotaknya; toolbar selalu menempel di atas kotak */
    .wpa .fr-editor-box .ql-toolbar.ql-snow { position: static !important; flex: 0 0 auto; }
    .wpa .fr-editor-box { display: flex; flex-direction: column; }
    .wpa .fr-editor-box .ql-container.ql-snow { height: var(--fr-ed-h, min(62vh, 560px)) !important; min-height: 0 !important; overflow: hidden !important; flex: 0 0 auto; }
    .wpa .fr-editor-box .ql-container.ql-snow .ql-editor { height: 100% !important; min-height: 0 !important; max-height: none !important; overflow-y: auto !important; overflow-x: hidden !important; -webkit-overflow-scrolling: touch; overscroll-behavior: contain; box-sizing: border-box; }
    @media (min-width: 900px) { .wpa .fr-editor-box .ql-container.ql-snow { height: var(--fr-ed-h, min(70vh, 680px)) !important; } }
    /* Lembar tulis layar penuh di HP (seperti Catatan iPhone): menu format berupa pil di atas keyboard, bisa digeser kanan-kiri */
    .wpa .fr-editor-box .fr-sheet-bar { display: none; }
    .wpa .fr-editor-box.fr-ed-full { position: fixed !important; z-index: 9980; margin: 0 !important; border: 0 !important; border-radius: 0 !important; background: #fff; box-sizing: border-box; overflow: hidden !important; display: flex !important; flex-direction: column; }
    .wpa .fr-editor-box.fr-ed-full .fr-sheet-bar { display: flex; order: 1; flex: 0 0 auto; align-items: center; justify-content: space-between; padding: calc(5px + env(safe-area-inset-top, 0px)) 10px 5px 16px; background: #fff; border-bottom: 1px solid #e6e8ec; touch-action: none; }
    /* iPhone writing sheet: hide the duplicated page header; keep the sheet header. */
    .wpa .fr-editor-box.fr-ed-full > .wpa-box__head { display: none !important; }
    .wpa .fr-editor-box.fr-ed-full > .fr-sheet-bar {
        min-height: 48px; box-sizing: border-box;
        padding: calc(4px + env(safe-area-inset-top, 0px)) 12px 4px 16px !important;
    }
    .wpa .fr-editor-box.fr-ed-full > .ql-container.ql-snow {
        flex: 1 1 0 !important; min-height: 0 !important; width: 100%; max-width: 100%;
    }
    .wpa .fr-editor-box.fr-ed-full > .ql-container.ql-snow .ql-editor {
        width: 100%; min-height: 100% !important; box-sizing: border-box;
        padding: 14px 16px 20px !important; font-size: 17px !important; line-height: 1.65 !important;
    }
    .wpa .fr-editor-box.fr-ed-full > .ql-toolbar.ql-snow {
        flex: 0 0 auto !important; max-width: 100%;
        margin-bottom: max(6px, env(safe-area-inset-bottom, 0px)) !important;
    }

    .wpa .fr-editor-box .fr-sheet-title { font-weight: 700; font-size: 16px; color: #1d2327; }
    .wpa .fr-editor-box .fr-sheet-done { display: inline-flex; align-items: center; justify-content: center; width: 36px; height: 36px; padding: 0; border: 0; border-radius: 50%; background: #3858e9; color: #fff; }
    .wpa .fr-editor-box.fr-ed-full .ql-container.ql-snow { order: 2; height: auto !important; flex: 1 1 auto; min-height: 0 !important; }
    .wpa .fr-editor-box.fr-ed-full .ql-container.ql-snow .ql-editor { padding: 12px 16px !important; font-size: 17px !important; line-height: 1.6 !important; }
    .wpa .fr-editor-box.fr-ed-full .ql-toolbar.ql-snow { order: 3; display: flex !important; flex-wrap: nowrap !important; flex: 0 0 auto; align-items: center; overflow-x: auto !important; overflow-y: hidden !important; -webkit-overflow-scrolling: touch; width: auto !important; margin: 4px 10px 6px !important; padding: 0 6px !important; border: 1px solid rgba(0,0,0,.08) !important; border-radius: 26px !important; background: #f6f7f7; box-shadow: 0 4px 18px rgba(0,0,0,.18); scrollbar-width: none; }
    .wpa .fr-editor-box.fr-ed-full .ql-toolbar.ql-snow::-webkit-scrollbar { display: none; }
    .wpa .fr-editor-box.fr-ed-full .ql-toolbar.ql-snow .ql-formats { flex: 0 0 auto !important; display: flex !important; align-items: center; margin: 0 6px 0 0 !important; }
    .wpa .fr-editor-box.fr-ed-full .ql-toolbar.ql-snow .ql-formats button { flex: 0 0 auto !important; width: 40px !important; min-width: 40px !important; height: 34px !important; }
    /* Wadah paste bawaan Quill: jangan di tengah artikel (fokusnya bikin iOS lompat ke atas) */
    .fr-editor-box .ql-clipboard { position: fixed !important; top: 0 !important; left: 0 !important; width: 1px !important; height: 1px !important; opacity: .01; overflow: hidden; pointer-events: none; }
    /* Popup foto/video: ukuran pas, tidak melebar di PC */
    .frum .frum__panel { width: min(380px, 100%) !important; max-width: 380px !important; flex: 0 0 auto !important; }
    html.frtm-lock, html.frtm-lock body { overflow: visible !important; }
</style>
<script>
    (function () {
        var box = document.querySelector('.fr-editor-box');
        var tb = box && box.querySelector('.ql-toolbar');
        var cont = box && box.querySelector('.ql-container');
        if (!tb || !cont || typeof quill === 'undefined') return;
        var vv = window.visualViewport, mode = 'none', spacer = null, sheet = false, preTapY = 0;

        // Ingat posisi scroll isi editor tepat sebelum diketuk, supaya tidak lompat ke awal artikel
        function rememberTap() { preTapY = quill.root.scrollTop; }
        quill.root.addEventListener('touchstart', rememberTap, { passive: true, capture: true });
        quill.root.addEventListener('mousedown', rememberTap, true);

        function V() { return vv || { offsetTop: 0, offsetLeft: 0, width: window.innerWidth, height: window.innerHeight }; }
        function kbOpen() { return !!(vv && window.innerHeight - vv.height > 120); }
        function isPhone() {
            return window.matchMedia('(max-width: 900px)').matches &&
                (window.matchMedia('(pointer: coarse)').matches || 'ontouchstart' in window);
        }

        // Bar atas lembar tulis: judul + tombol selesai (centang), mirip aplikasi Catatan
        var bar = document.createElement('div');
        bar.className = 'fr-sheet-bar';
        bar.innerHTML = '<span class="fr-sheet-title">Isi Artikel</span>' +
            '<button type="button" class="fr-sheet-done" aria-label="Selesai"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg></button>';
        box.insertBefore(bar, box.firstChild);
        bar.querySelector('.fr-sheet-done').addEventListener('click', function () {
            sheet = false;
            var ae = document.activeElement;
            if (ae && ae.blur) ae.blur();
            update();
        });

        function restoreTop(y, showCaret) {
            var n = 0;
            (function t() {
                if (Math.abs(quill.root.scrollTop - y) > 2) quill.root.scrollTop = y;
                if (n++ < 8) { setTimeout(t, 40); return; }
                if (showCaret) { try { quill.scrollIntoView(); } catch (e) {} }
            })();
        }
        function setStyle(prop, val) { if (box.style[prop] !== val) box.style[prop] = val; }
        function place() {
            if (mode !== 'full') return;
            var v = V();
            // Browser dalam-aplikasi iOS melaporkan offsetTop yang tidak cocok dengan area terlihat,
            // jadi lembar selalu menempel ke puncak layar (top:0) dan tingginya dihitung sampai batas atas keyboard
            setStyle('top', '0px');
            setStyle('left', Math.round(v.offsetLeft) + 'px');
            setStyle('width', Math.round(v.width) + 'px');
            setStyle('height', Math.max(200, Math.round(v.offsetTop + v.height)) + 'px');
        }
        // iOS mengubah ukuran layar terlihat selama animasi keyboard tanpa selalu memberi event,
        // jadi posisi dihitung ulang setiap frame selama lembar tulis terbuka
        var rafId = 0;
        function loop() {
            if (mode !== 'full') { rafId = 0; return; }
            place();
            rafId = requestAnimationFrame(loop);
        }
        function setMode(t) {
            if (t === mode) return;
            var keep = mode === 'none' ? preTapY : quill.root.scrollTop;
            if (mode === 'full') {
                box.classList.remove('fr-ed-full');
                box.style.top = box.style.left = box.style.width = box.style.height = '';
                if (spacer && spacer.parentNode) spacer.parentNode.removeChild(spacer);
                spacer = null;
            }
            mode = t;
            if (t === 'full') {
                spacer = document.createElement('div');
                spacer.style.height = box.offsetHeight + 'px';
                box.parentNode.insertBefore(spacer, box);
                box.classList.add('fr-ed-full');
                if (!rafId) rafId = requestAnimationFrame(loop);
            }
            place();
            quill.root.scrollTop = keep;
            restoreTop(keep, t === 'full');
        }
        function update() {
            setMode(sheet ? 'full' : 'none');
            place();
        }

        if (vv) { vv.addEventListener('resize', place); vv.addEventListener('scroll', place); }
        // Ketuk editor di HP -> lembar tulis terbuka; keluar lewat tombol centang
        document.addEventListener('focusin', function (e) {
            if (!sheet && isPhone() && quill.root.contains(e.target)) {
                sheet = true;
                setTimeout(update, 30);
            }
        });

        // Tahan posisi scroll halaman DAN scroll di dalam editor (paste / sisip foto / popup)
        var edY = 0, holding = false;
        quill.root.addEventListener('scroll', function () { if (!holding) edY = quill.root.scrollTop; }, { passive: true });
        window.frHoldScroll = function (y) {
            var stop = false, n = 0, ey = edY;
            holding = true;
            function cancel() { stop = true; }
            window.addEventListener('touchstart', cancel, { passive: true, once: true });
            window.addEventListener('wheel', cancel, { passive: true, once: true });
            (function tick() {
                if (stop || n++ > 16) { holding = false; return; }
                if (Math.abs(window.pageYOffset - y) > 2) window.scrollTo(0, y);
                if (Math.abs(quill.root.scrollTop - ey) > 2) quill.root.scrollTop = ey;
                setTimeout(tick, 50);
            })();
        };
    })();
</script>

<script>
    // Jangkar scroll: paste / sisip gambar tidak boleh melempar halaman ke atas
    (function () {
        if (typeof quill === 'undefined') return;
        var anchorY = 0, anchorT = 0;
        function mark() { anchorY = window.pageYOffset; anchorT = Date.now(); }
        quill.root.addEventListener('paste', function () { mark(); frHoldScroll(anchorY); setTimeout(function () { frHoldScroll(anchorY); }, 400); }, true);
        // gambar yang baru dimuat (hasil paste) mengubah tinggi halaman -> kembalikan lagi
        quill.root.addEventListener('load', function () {
            if (Date.now() - anchorT < 8000) frHoldScroll(anchorY);
        }, true);
        quill.on('text-change', function (delta, old, source) {
            if (source !== 'user' || !delta || !delta.ops) return;
            for (var i = 0; i < delta.ops.length; i++) {
                var o = delta.ops[i];
                if (o.insert && typeof o.insert === 'object' && o.insert.image && Date.now() - anchorT > 8000) { mark(); }
            }
        });
    })();
</script>


<style>
/* Toolbar editor: rapikan jarak dan kelompok tombol tanpa mengubah fungsi/fitur editor. */
.wpa .fr-editor-box .ql-toolbar.ql-snow {
    display: flex !important;
    flex-wrap: wrap !important;
    align-items: center !important;
    justify-content: flex-start !important;
    gap: 7px !important;
    padding: 9px 12px !important;
    overflow: visible !important;
    background: #f7f8fb !important;
    border: 0 !important;
    border-bottom: 1px solid #e4e8ef !important;
}
.wpa .fr-editor-box .ql-toolbar.ql-snow .ql-formats {
    display: inline-flex !important;
    align-items: center !important;
    flex: 0 0 auto !important;
    gap: 3px !important;
    margin: 0 !important;
    padding: 3px 6px !important;
    border: 1px solid #e3e7ef !important;
    border-radius: 9px !important;
    background: #fff !important;
}
.wpa .fr-editor-box .ql-toolbar.ql-snow .ql-formats + .ql-formats {
    margin: 0 !important;
}
.wpa .fr-editor-box .ql-toolbar.ql-snow .ql-formats button {
    display: inline-flex !important;
    align-items: center !important;
    justify-content: center !important;
    flex: 0 0 34px !important;
    width: 34px !important;
    min-width: 34px !important;
    height: 34px !important;
    padding: 0 !important;
    border-radius: 6px !important;
}
.wpa .fr-editor-box .ql-toolbar.ql-snow .ql-formats button.ql-header {
    flex-basis: 38px !important;
    width: 38px !important;
    min-width: 38px !important;
    font-size: 13px !important;
}
.wpa .fr-editor-box .ql-toolbar.ql-snow .ql-formats button:hover {
    background: #eef2ff !important;
}
.wpa .fr-editor-box .ql-toolbar.ql-snow .ql-formats button.ql-active {
    background: #eef2ff !important;
    color: #4338ca !important;
}
.wpa .fr-editor-box .ql-toolbar.ql-snow .ql-formats button svg {
    width: 18px !important;
    height: 18px !important;
}
@media (max-width: 560px) {
    .wpa .fr-editor-box .ql-toolbar.ql-snow {
        gap: 6px !important;
        padding: 8px !important;
    }
    .wpa .fr-editor-box .ql-toolbar.ql-snow .ql-formats {
        padding: 3px 5px !important;
    }
}
</style>


<script>
/* Markdown paste helper: hanya memproses teks Markdown, tidak mengubah paste HTML biasa. */
(function () {
    if (typeof quill === 'undefined' || !quill.root) return;

    function esc(s) {
        return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;')
            .replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }
    function inlineMd(s) {
        var out = esc(s);
        out = out.replace(/`([^`]+)`/g, '<code>$1</code>');
        out = out.replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>');
        out = out.replace(/__(.+?)__/g, '<strong>$1</strong>');
        out = out.replace(/(?<!\*)\*([^*\n]+)\*(?!\*)/g, '<em>$1</em>');
        out = out.replace(/(?<!_)_([^_\n]+)_(?!_)/g, '<em>$1</em>');
        return out;
    }
    function markdownToHtml(text) {
        var lines = String(text || '').replace(/\r\n?/g, '\n').split('\n');
        var html = [], paragraph = [], listType = null, listItems = [];

        function flushParagraph() {
            if (paragraph.length) {
                html.push('<p>' + paragraph.map(inlineMd).join('<br>') + '</p>');
                paragraph = [];
            }
        }
        function flushList() {
            if (!listType) return;
            html.push('<' + listType + '>' + listItems.map(function (x) {
                return '<li>' + inlineMd(x) + '</li>';
            }).join('') + '</' + listType + '>');
            listType = null; listItems = [];
        }

        lines.forEach(function (line) {
            var h = line.match(/^(#{1,3})\s+(.+)$/);
            var ul = line.match(/^\s*[-*+]\s+(.+)$/);
            var ol = line.match(/^\s*\d+[.)]\s+(.+)$/);

            if (h) {
                flushParagraph(); flushList();
                var level = Math.min(h[1].length, 3);
                html.push('<h' + level + '>' + inlineMd(h[2]) + '</h' + level + '>');
            } else if (ul || ol) {
                flushParagraph();
                var nextType = ul ? 'ul' : 'ol';
                if (listType && listType !== nextType) flushList();
                listType = nextType;
                listItems.push((ul || ol)[1]);
            } else if (!line.trim()) {
                flushParagraph(); flushList();
            } else {
                flushList();
                paragraph.push(line);
            }
        });
        flushParagraph(); flushList();
        return html.join('');
    }

    quill.root.addEventListener('paste', function (e) {
        var cd = e.clipboardData || window.clipboardData;
        if (!cd) return;
        var plain = cd.getData('text/plain');
        var rich = cd.getData('text/html');

        if (!plain) return;
        /* Pertahankan paste kaya-format yang memang sudah memiliki heading/list/bold HTML. */
        if (rich && /<(h[1-6]|strong|b|em|i|ul|ol|li)\\b/i.test(rich)) return;

        /* Hanya ambil alih jika teks memang mengandung sintaks Markdown. */
        var hasMarkdown = /^(#{1,3})\s+.+/m.test(plain) ||
            /^\s*[-*+]\s+.+/m.test(plain) ||
            /^\s*\d+[.)]\s+.+/m.test(plain) ||
            /\*\*[^*\n]+\*\*|__[^_\n]+__/.test(plain);
        if (!hasMarkdown) return;

        e.preventDefault();
        e.stopImmediatePropagation();

        var range = quill.getSelection(true);
        var index = range ? range.index : Math.max(0, quill.getLength() - 1);
        var length = range ? range.length : 0;
        if (length) quill.deleteText(index, length, 'user');

        var html = markdownToHtml(plain);
        if (html) {
            quill.clipboard.dangerouslyPasteHTML(index, html, 'user');
            var inserted = quill.getLength() - index - 1;
            quill.setSelection(index + Math.max(0, inserted), 0, 'silent');
        }
    }, true);
})();
</script>

<?php if (is_file(__DIR__ . '/includes/footer.php')) { require_once __DIR__ . '/includes/footer.php'; } else { echo '</body></html>'; } ?>