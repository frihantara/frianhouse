<?php
// frihantara/admin/authors.php
// Kelola Author (penulis / alter ego). Satu file ini berisi:
//   1) fungsi skema + helper (dipakai juga oleh post-create.php & post-edit.php lewat AUTHORS_LIB_ONLY)
//   2) halaman admin tambah / edit / hapus author
// Tabel `authors` dan kolom `posts.author_id` dibuat otomatis, tidak perlu SQL manual.

if (!function_exists('authors_ensure_schema')) {

    // Jalankan query DDL/DML dan kembalikan true/false (aman untuk mode error PDO apa pun)
    function authors_try(PDO $pdo, $sql) {
        try {
            $r = $pdo->query($sql);
            return $r !== false;
        } catch (Throwable $e) {
            return false;
        }
    }

    // Buat tabel authors + kolom posts.author_id kalau belum ada, lalu sambungkan artikel lama ke author-nya
    function authors_ensure_schema(PDO $pdo) {
        static $done = false;
        if ($done) return;
        $done = true;

        if (!authors_try($pdo, "SELECT 1 FROM authors LIMIT 1")) {
            authors_try($pdo, "CREATE TABLE IF NOT EXISTS authors (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(120) NOT NULL,
                slug VARCHAR(140) NOT NULL,
                tagline VARCHAR(160) NULL,
                bio TEXT NULL,
                avatar VARCHAR(500) NULL,
                social_url VARCHAR(500) NULL,
                verified TINYINT(1) NOT NULL DEFAULT 1,
                created_at DATETIME NULL,
                UNIQUE KEY uniq_author_slug (slug)
            ) DEFAULT CHARSET=utf8mb4");
        }
        // Kolom verified (centang oranye). Author yang sudah ada otomatis tetap verified (DEFAULT 1), tinggal dicabut dari halaman edit author
        if (!authors_try($pdo, "SELECT verified FROM authors LIMIT 1")) {
            authors_try($pdo, "ALTER TABLE authors ADD COLUMN verified TINYINT(1) NOT NULL DEFAULT 1");
        }
        if (!authors_try($pdo, "SELECT author_id FROM posts LIMIT 1")) {
            authors_try($pdo, "ALTER TABLE posts ADD COLUMN author_id INT UNSIGNED NULL");
        }

        // Satu query ringan: berapa author, berapa artikel yang belum punya author_id
        try {
            $row = $pdo->query("SELECT (SELECT COUNT(*) FROM authors) AS n_auth,
                                       (SELECT COUNT(*) FROM posts WHERE author_id IS NULL) AS n_orphan")->fetch();
        } catch (Throwable $e) {
            return;
        }
        if (!$row) return;

        // Belum ada author sama sekali: buat dari nama penulis yang sudah tercatat di artikel lama
        if ((int)$row['n_auth'] === 0) {
            $names = [];
            try {
                $names = $pdo->query("SELECT author, COUNT(*) c FROM posts WHERE author IS NOT NULL AND author <> ''
                                      GROUP BY author ORDER BY c DESC")->fetchAll(PDO::FETCH_COLUMN);
            } catch (Throwable $e) {}
            if (!$names) $names = ['Iwa Frihantara'];
            foreach ($names as $nm) {
                authors_create($pdo, ['name' => $nm]);
            }
            $row['n_orphan'] = 1;   // paksa sambungkan artikel di bawah
        }

        if ((int)$row['n_orphan'] > 0) {
            // Cocokkan lewat nama dulu
            authors_try($pdo, "UPDATE posts p JOIN authors a ON a.name = p.author SET p.author_id = a.id WHERE p.author_id IS NULL");
            // Sisanya (nama kosong / tidak cocok) masuk ke author pertama
            try {
                $first = $pdo->query("SELECT id, name FROM authors ORDER BY id ASC LIMIT 1")->fetch();
                if ($first) {
                    $st = $pdo->prepare("UPDATE posts SET author_id = ?, author = ? WHERE author_id IS NULL");
                    $st->execute([(int)$first['id'], $first['name']]);
                }
            } catch (Throwable $e) {}
        }
    }

    function authors_slugify($s) {
        $s = mb_strtolower(trim((string)$s));
        $s = preg_replace('/[^\p{L}\p{N}]+/u', '-', $s);
        return trim($s, '-');
    }

    // Slug unik (abaikan baris $ignore_id saat edit)
    function authors_unique_slug(PDO $pdo, $slug, $ignore_id = 0) {
        $slug = authors_slugify($slug);
        if ($slug === '') $slug = 'author';
        $base = $slug; $n = 2;
        while (true) {
            $st = $pdo->prepare("SELECT COUNT(*) FROM authors WHERE slug = ? AND id <> ?");
            $st->execute([$slug, (int)$ignore_id]);
            if ((int)$st->fetchColumn() === 0) return $slug;
            $slug = $base . '-' . $n++;
        }
    }

    function authors_create(PDO $pdo, array $d) {
        $name = trim((string)($d['name'] ?? ''));
        if ($name === '') return 0;
        $slug = authors_unique_slug($pdo, ($d['slug'] ?? '') !== '' ? $d['slug'] : $name);
        $st = $pdo->prepare("INSERT INTO authors (name, slug, tagline, bio, avatar, social_url, verified, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        $st->execute([
            $name, $slug,
            ($d['tagline'] ?? '') !== '' ? $d['tagline'] : null,
            ($d['bio'] ?? '') !== '' ? $d['bio'] : null,
            ($d['avatar'] ?? '') !== '' ? $d['avatar'] : null,
            ($d['social_url'] ?? '') !== '' ? $d['social_url'] : null,
            array_key_exists('verified', $d) ? ((int)$d['verified'] ? 1 : 0) : 1,
            date('Y-m-d H:i:s'),
        ]);
        $new_id = (int)$pdo->lastInsertId();
        if ($new_id && !empty($d['categories']) && is_array($d['categories'])) {
            foreach ($d['categories'] as $c) authors_cat_add($pdo, $new_id, $c);
        }
        return $new_id;
    }

    // Semua author + jumlah artikel yang sudah terbit
    function authors_all(PDO $pdo) {
        try {
            return $pdo->query("SELECT a.*, (SELECT COUNT(*) FROM posts p WHERE p.author_id = a.id AND p.status = 'published') AS n_posts,
                                       (SELECT COUNT(*) FROM posts p WHERE p.author_id = a.id) AS n_all
                                FROM authors a ORDER BY a.id ASC")->fetchAll();
        } catch (Throwable $e) {
            return [];
        }
    }

    function authors_url($slug) {
        return '/author/' . rawurlencode((string)$slug);
    }

    // Centang verified oranye (bentuk sama dengan fr_verified() di halaman publik), ukuran diatur inline untuk halaman admin
    function authors_badge() {
        return '<svg class="fr-vf" width="18" height="18" viewBox="0 0 24 24" role="img" aria-label="Terverifikasi" style="vertical-align:-4px;margin-left:5px;flex:none"><title>Terverifikasi</title>'
             . '<rect x="4" y="4" width="16" height="16" rx="3.5" fill="#ff7a00"/><rect x="4" y="4" width="16" height="16" rx="3.5" fill="#ff7a00" transform="rotate(45 12 12)"/>'
             . '<path d="M8 12.4l2.8 2.8 5.4-5.8" fill="none" stroke="#fff" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round"/></svg>';
    }

    function authors_initial($name) {
        $name = trim((string)$name);
        return $name === '' ? '?' : mb_strtoupper(mb_substr($name, 0, 1));
    }

    // ---------- Kategori per author ----------
    // Tabel author_categories dibuat otomatis. Saat pertama dibuat, diisi dari kategori yang sudah dipakai artikel lama tiap author.

    function authors_cat_clean($s) {
        $s = trim((string)preg_replace('/\s+/u', ' ', (string)$s));
        return mb_substr($s, 0, 100);
    }

    // "F1, Personal\nSepak Bola" -> ['F1', 'Personal', 'Sepak Bola']
    function authors_cats_parse($raw) {
        $out = []; $seen = [];
        foreach (preg_split('/[,\n\r]+/u', (string)$raw) as $p) {
            $p = authors_cat_clean($p);
            if ($p === '' || isset($seen[mb_strtolower($p)])) continue;
            $seen[mb_strtolower($p)] = true;
            $out[] = $p;
        }
        return $out;
    }

    function authors_cats_ensure(PDO $pdo) {
        static $done = false;
        if ($done) return;
        $done = true;
        authors_ensure_schema($pdo);
        if (authors_try($pdo, "SELECT 1 FROM author_categories LIMIT 1")) return;
        $made = authors_try($pdo, "CREATE TABLE IF NOT EXISTS author_categories (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            author_id INT UNSIGNED NOT NULL,
            name VARCHAR(100) NOT NULL,
            created_at DATETIME NULL,
            UNIQUE KEY uniq_author_cat (author_id, name)
        ) DEFAULT CHARSET=utf8mb4");
        if (!$made) return;
        // Isi awal: kategori yang sudah pernah dipakai artikel tiap author
        authors_try($pdo, "INSERT IGNORE INTO author_categories (author_id, name, created_at)
            SELECT DISTINCT author_id, LEFT(TRIM(category), 100), NOW() FROM posts
            WHERE author_id IS NOT NULL AND category IS NOT NULL AND TRIM(category) <> ''");
    }

    // Daftar kategori satu author (urut abjad)
    function authors_cats_of(PDO $pdo, $author_id) {
        authors_cats_ensure($pdo);
        try {
            $st = $pdo->prepare("SELECT name FROM author_categories WHERE author_id = ? ORDER BY name ASC");
            $st->execute([(int)$author_id]);
            return array_values($st->fetchAll(PDO::FETCH_COLUMN));
        } catch (Throwable $e) {
            return [];
        }
    }

    // [author_id => [kategori, ...]] untuk semua author sekaligus
    function authors_cats_map(PDO $pdo) {
        authors_cats_ensure($pdo);
        $map = [];
        try {
            foreach ($pdo->query("SELECT author_id, name FROM author_categories ORDER BY name ASC")->fetchAll() as $r) {
                $map[(int)$r['author_id']][] = (string)$r['name'];
            }
        } catch (Throwable $e) {}
        return $map;
    }

    // Tambah kategori ke author. Kembalikan nama yang tersimpan ('' kalau gagal). Kalau sudah ada (beda huruf besar/kecil saja), pakai yang lama.
    function authors_cat_add(PDO $pdo, $author_id, $name) {
        $name = authors_cat_clean($name);
        $author_id = (int)$author_id;
        if ($name === '' || $author_id <= 0) return '';
        authors_cats_ensure($pdo);
        try {
            $st = $pdo->prepare("SELECT name FROM author_categories WHERE author_id = ? AND name = ? LIMIT 1");
            $st->execute([$author_id, $name]);
            $ex = $st->fetchColumn();
            if ($ex !== false) return (string)$ex;
            $st = $pdo->prepare("INSERT INTO author_categories (author_id, name, created_at) VALUES (?, ?, ?)");
            $st->execute([$author_id, $name, date('Y-m-d H:i:s')]);
        } catch (Throwable $e) {
            return '';
        }
        return $name;
    }

    // Samakan daftar kategori author dengan $names (yang tidak ada di daftar dihapus dari daftar; artikel tidak disentuh)
    function authors_cats_sync(PDO $pdo, $author_id, array $names) {
        authors_cats_ensure($pdo);
        $keep = [];
        foreach ($names as $n) {
            $n = authors_cat_clean($n);
            if ($n !== '') $keep[mb_strtolower($n)] = $n;
        }
        try {
            foreach (authors_cats_of($pdo, $author_id) as $old) {
                if (!isset($keep[mb_strtolower($old)])) {
                    $st = $pdo->prepare("DELETE FROM author_categories WHERE author_id = ? AND name = ?");
                    $st->execute([(int)$author_id, $old]);
                }
            }
        } catch (Throwable $e) {}
        foreach ($keep as $n) authors_cat_add($pdo, $author_id, $n);
    }
}

// Dipanggil dari post-create.php / post-edit.php: cukup muat fungsi di atas, jangan tampilkan halaman
if (defined('AUTHORS_LIB_ONLY')) return;

// ======================= HALAMAN ADMIN =======================
require_once '../config/database.php';
require_once '../includes/functions.php';
require_login();

date_default_timezone_set('Asia/Jakarta');
authors_ensure_schema($pdo);

// ---- AJAX: tambah kategori ke author (dipakai kolom Kategori di post-create & post-edit) ----
if (($_GET['ajax'] ?? '') === 'cat_add' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json; charset=utf-8');
    $aid = (int)($_POST['author_id'] ?? 0);
    $valid = false;
    foreach (authors_all($pdo) as $a) { if ((int)$a['id'] === $aid) { $valid = true; break; } }
    $saved = $valid ? authors_cat_add($pdo, $aid, $_POST['name'] ?? '') : '';
    echo json_encode(['ok' => $saved !== '', 'name' => $saved, 'cats' => $valid ? authors_cats_of($pdo, $aid) : []], JSON_UNESCAPED_UNICODE);
    exit;
}

$notice = '';
$notice_title = '';
$error  = '';

// ---- Hapus (artikel milik author itu dipindah ke author lain) ----
if (isset($_GET['delete'])) {
    $del_id = (int)$_GET['delete'];
    $list = authors_all($pdo);
    if (count($list) <= 1) {
        $error = 'Minimal harus ada 1 author, jadi author terakhir tidak bisa dihapus.';
    } else {
        $target = null;
        foreach ($list as $a) { if ((int)$a['id'] !== $del_id) { $target = $a; break; } }
        if ($target) {
            try {
                authors_cats_ensure($pdo);
                $st = $pdo->prepare("INSERT IGNORE INTO author_categories (author_id, name, created_at) SELECT ?, name, created_at FROM author_categories WHERE author_id = ?");
                $st->execute([(int)$target['id'], $del_id]);
                $st = $pdo->prepare("DELETE FROM author_categories WHERE author_id = ?");
                $st->execute([$del_id]);
            } catch (Throwable $e) {}
            $st = $pdo->prepare("UPDATE posts SET author_id = ?, author = ? WHERE author_id = ?");
            $st->execute([(int)$target['id'], $target['name'], $del_id]);
            $st = $pdo->prepare("DELETE FROM authors WHERE id = ?");
            $st->execute([$del_id]);
            header('Location: /admin/authors?msg=deleted&to=' . rawurlencode($target['name']));
            exit;
        }
    }
}

// ---- Simpan (tambah / edit) ----
$edit_id = isset($_GET['edit']) ? (int)$_GET['edit'] : 0;
$is_new  = isset($_GET['new']);
$form    = ['name' => '', 'slug' => '', 'tagline' => '', 'bio' => '', 'avatar' => '', 'social_url' => '', 'verified' => 1, 'categories' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $pid = (int)($_POST['id'] ?? 0);
    $form = [
        'name'       => trim((string)($_POST['name'] ?? '')),
        'slug'       => trim((string)($_POST['slug'] ?? '')),
        'tagline'    => trim((string)preg_replace('/\s+/u', ' ', $_POST['tagline'] ?? '')),
        'bio'        => trim((string)($_POST['bio'] ?? '')),
        'avatar'     => trim((string)($_POST['avatar'] ?? '')),
        'social_url' => trim((string)($_POST['social_url'] ?? '')),
        'verified'   => isset($_POST['verified']) ? 1 : 0,
        'categories' => trim((string)($_POST['categories'] ?? '')),
    ];
    $form['tagline'] = mb_substr($form['tagline'], 0, 160);
    foreach (['avatar', 'social_url'] as $k) {
        if ($form[$k] !== '' && !preg_match('#^https?://#i', $form[$k])) $form[$k] = 'https://' . $form[$k];
    }

    if ($form['name'] === '') {
        $error = 'Nama author wajib diisi.';
        $edit_id = $pid; $is_new = ($pid === 0);
    } elseif ($pid > 0) {
        $slug = authors_unique_slug($pdo, $form['slug'] !== '' ? $form['slug'] : $form['name'], $pid);
        $st = $pdo->prepare("UPDATE authors SET name=?, slug=?, tagline=?, bio=?, avatar=?, social_url=?, verified=? WHERE id=?");
        $st->execute([
            $form['name'], $slug,
            $form['tagline'] !== '' ? $form['tagline'] : null,
            $form['bio'] !== '' ? $form['bio'] : null,
            $form['avatar'] !== '' ? $form['avatar'] : null,
            $form['social_url'] !== '' ? $form['social_url'] : null,
            $form['verified'],
            $pid,
        ]);
        authors_cats_sync($pdo, $pid, authors_cats_parse($form['categories']));
        // Nama di artikel ikut diperbarui (dipakai bagian lain situs: SEO, share, dll)
        $st = $pdo->prepare("UPDATE posts SET author = ? WHERE author_id = ?");
        $st->execute([$form['name'], $pid]);
        header('Location: /admin/authors?msg=saved');
        exit;
    } else {
        authors_create($pdo, array_merge($form, ['categories' => authors_cats_parse($form['categories'])]));
        header('Location: /admin/authors?msg=created');
        exit;
    }
}

if (isset($_GET['msg'])) {
    $m = $_GET['msg'];
    if ($m === 'saved')   { $notice_title = 'Perubahan tersimpan'; $notice = 'Perubahan author tersimpan. Halaman blog, home, dan artikel langsung ikut berubah.'; }
    if ($m === 'created') { $notice_title = 'Author dibuat';       $notice = 'Author baru dibuat. Sekarang bisa dipilih saat menulis artikel.'; }
    if ($m === 'deleted') { $notice_title = 'Author dihapus';      $notice = 'Author dihapus. Artikelnya dipindah ke ' . htmlspecialchars((string)($_GET['to'] ?? 'author lain')) . '.'; }
}

$authors = authors_all($pdo);
$cats_map = authors_cats_map($pdo);

// Isi form saat mode edit
$editing = null;
if ($edit_id > 0 && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    foreach ($authors as $a) {
        if ((int)$a['id'] === $edit_id) { $editing = $a; break; }
    }
    if ($editing) {
        $form = [
            'name' => (string)$editing['name'], 'slug' => (string)$editing['slug'],
            'tagline' => (string)($editing['tagline'] ?? ''), 'bio' => (string)($editing['bio'] ?? ''),
            'avatar' => (string)($editing['avatar'] ?? ''), 'social_url' => (string)($editing['social_url'] ?? ''),
            'verified' => (int)($editing['verified'] ?? 1),
            'categories' => implode(', ', authors_cats_of($pdo, (int)$editing['id'])),
        ];
    }
}
$show_form = $is_new || $editing || ($error !== '' && $_SERVER['REQUEST_METHOD'] === 'POST');
$form_id   = $editing ? (int)$editing['id'] : (($_SERVER['REQUEST_METHOD'] === 'POST') ? (int)($_POST['id'] ?? 0) : 0);

require_once 'includes/header.php';
require_once 'includes/wp.php';
?>

<style>
    .au-avatar { width: 44px; height: 44px; border-radius: 50%; object-fit: cover; border: 2px solid #111; background: #f3f3f3; display: inline-flex; align-items: center; justify-content: center; font-weight: 800; font-size: 18px; color: #111; flex: none; overflow: hidden; }
    .au-row { display: flex; align-items: flex-start; gap: 12px; }
    .au-sub { color: #777; font-size: 13px; margin-top: 2px; }
    .au-preview { display: flex; gap: 14px; align-items: center; margin-top: 6px; }
    .au-preview .au-avatar { width: 64px; height: 64px; font-size: 26px; }

    /* ---- Kategori: bubble / chip ---- */
    .au-chipbox { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; min-height: 48px; padding: 7px 10px; border: 1px solid var(--w-line); border-radius: var(--w-r-sm); background: #fff; box-shadow: var(--w-sh1); cursor: text; transition: border-color .15s ease, box-shadow .15s ease; }
    .au-chipbox:focus-within { border-color: var(--w-blue); box-shadow: 0 0 0 4px var(--w-ring); }
    .au-chip { display: inline-flex; align-items: center; gap: 2px; min-height: 34px; padding: 0 4px 0 13px; border: 1px solid #c7d2fe; border-radius: 999px; background: var(--w-bluel); color: var(--w-blued); font-size: 14px; font-weight: 600; line-height: 1.2; max-width: 100%; animation: wpaPop .14s ease; }
    .au-chip span { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .au-chip button { flex: none; display: inline-flex; align-items: center; justify-content: center; width: 28px; height: 28px; margin: 0; padding: 0; border: 0; border-radius: 50%; background: transparent; color: var(--w-blued); font: inherit; font-size: 18px; line-height: 1; cursor: pointer; touch-action: manipulation; -webkit-tap-highlight-color: transparent; transition: background .12s ease, color .12s ease; }
    .au-chip button:hover, .au-chip button:active { background: rgba(56,88,233,.16); color: var(--w-redd); }
    .au-chipbox input { flex: 1 1 120px; min-width: 90px; min-height: 34px; padding: 0 4px; border: 0; outline: 0; background: transparent; box-shadow: none; color: var(--w-ink); font: inherit; font-size: 16px; -webkit-appearance: none; appearance: none; }
    .au-chipbox input::placeholder { color: #98a2b3; }
    .au-chips-ro { display: inline-flex; flex-wrap: wrap; gap: 6px; vertical-align: top; }
    .au-chips-ro .au-chip { min-height: 26px; padding: 0 11px; font-size: 12px; animation: none; }

    /* ---- Popup notifikasi: pakai gaya sheet dari wp.php (sama seperti konfirmasi hapus di Artikel) ---- */
    .wpa-sheet__icon { align-self: center; display: flex; align-items: center; justify-content: center; width: 52px; height: 52px; margin: 2px 0 4px; border-radius: 50%; background: #ecfdf3; color: #067647; }
    .wpa-sheet__icon svg { width: 26px; height: 26px; }
</style>

<div class="wpa">

    <div class="wpa-head">
        <h1 class="wpa-h1">Kelola Author</h1>
        <?php if (!$show_form): ?><a href="/admin/authors?new=1" class="wpa-btn wpa-btn--sm">Tambah Baru</a><?php else: ?><a href="/admin/authors" class="wpa-btn wpa-btn--sm">Kembali</a><?php endif; ?>
        <p class="wpa-sub">Penulis yang tampil di kartu blog, home, artikel, dan halaman author</p>
    </div>

    <?php if ($error !== ''): ?><div class="wpa-notice" role="alert"><?= htmlspecialchars($error) ?></div><?php endif; ?>

    <?php if ($show_form): ?>
    <form method="post" action="/admin/authors">
        <input type="hidden" name="id" value="<?= (int)$form_id ?>">
        <div class="wpa-box">
            <div class="wpa-box__head"><h2 class="wpa-h2"><?= $form_id ? 'Edit Author' : 'Author Baru' ?></h2></div>
            <div class="wpa-box__body">
                <div class="wpa-field">
                    <label class="wpa-label" for="au_name">Nama</label>
                    <input type="text" name="name" id="au_name" required maxlength="120" class="wpa-input" value="<?= htmlspecialchars($form['name']) ?>" placeholder="Iwa Frihantara">
                </div>
                <div class="wpa-field">
                    <label class="wpa-label" for="au_slug">Slug URL</label>
                    <input type="text" name="slug" id="au_slug" maxlength="140" class="wpa-input wpa-input--mono" value="<?= htmlspecialchars($form['slug']) ?>" placeholder="otomatis dari nama" autocapitalize="none" autocorrect="off">
                    <p class="wpa-help">Alamat halaman author: /author/<b id="au_slug_prev"><?= htmlspecialchars($form['slug'] !== '' ? $form['slug'] : 'slug') ?></b></p>
                </div>
                <div class="wpa-field">
                    <label class="wpa-label" for="au_tagline">Julukan / Peran Singkat</label>
                    <input type="text" name="tagline" id="au_tagline" maxlength="160" class="wpa-input" value="<?= htmlspecialchars($form['tagline']) ?>" placeholder="Catatan sepak bola, F1, dan hal-hal random">
                </div>
                <div class="wpa-field">
                    <label class="wpa-label" for="au_cats">Kategori</label>
                    <input type="text" name="categories" id="au_cats" class="wpa-input" value="<?= htmlspecialchars($form['categories']) ?>" placeholder="F1, Sepak Bola, Personal" data-chips>
                    <p class="wpa-help">Ketik nama kategori lalu tekan Enter (atau koma) untuk menambah. Tap × di bubble untuk menghapus. Ini yang muncul sebagai pilihan di kolom Kategori saat tulis / edit artikel author ini (di sana juga bisa ditambah langsung). Menghapus kategori dari daftar ini tidak mengubah artikel lama.</p>
                </div>
                <div class="wpa-field">
                    <label class="wpa-label" for="au_bio">Bio</label>
                    <textarea name="bio" id="au_bio" rows="6" class="wpa-input" placeholder="Ceritakan siapa penulis ini..."><?= htmlspecialchars($form['bio']) ?></textarea>
                    <p class="wpa-help">Pisahkan paragraf dengan baris kosong.</p>
                </div>
                <div class="wpa-field">
                    <label class="wpa-label" for="au_avatar">URL Foto Profil</label>
                    <input type="url" name="avatar" id="au_avatar" class="wpa-input" value="<?= htmlspecialchars($form['avatar']) ?>" placeholder="https://..." inputmode="url" autocapitalize="none">
                    <div class="au-preview">
                        <span class="au-avatar" id="au_prev"><?php if ($form['avatar'] !== ''): ?><img src="<?= htmlspecialchars($form['avatar']) ?>" alt="" class="au-avatar" style="border:0"><?php else: ?><?= htmlspecialchars(authors_initial($form['name'])) ?><?php endif; ?></span>
                        <span class="wpa-help" style="margin:0">Kosongkan kalau mau pakai huruf inisial.</span>
                    </div>
                </div>
                <div class="wpa-field">
                    <label class="wpa-label" for="au_social">Link Sosial (opsional)</label>
                    <input type="url" name="social_url" id="au_social" class="wpa-input" value="<?= htmlspecialchars($form['social_url']) ?>" placeholder="https://instagram.com/..." inputmode="url" autocapitalize="none">
                </div>
                <div class="wpa-field">
                    <span class="wpa-label">Verified</span>
                    <label for="au_verified" style="display:flex;align-items:center;gap:10px;cursor:pointer;font-weight:700">
                        <input type="checkbox" name="verified" id="au_verified" value="1"<?= !empty($form['verified']) ? ' checked' : '' ?> style="width:20px;height:20px;flex:none">
                        <span>Tampilkan centang verified <?= authors_badge() ?></span>
                    </label>
                    <p class="wpa-help">Kalau dicentang, tanda verified muncul di samping nama author ini di home, blog, artikel, halaman author, dan balasan komentar. Kalau tidak, nama tampil biasa.</p>
                </div>
                <div class="wpa-stack">
                    <button type="submit" class="wpa-btn wpa-btn--primary wpa-btn--block"><?= $form_id ? 'Simpan Perubahan' : 'Buat Author' ?></button>
                    <a href="/admin/authors" class="wpa-btn wpa-btn--block">Batal</a>
                </div>
            </div>
        </div>
    </form>
    <script>
    // Kategori sebagai bubble. Input asli tetap dipakai untuk submit (isinya dipisah koma), jadi sisi PHP tidak berubah.
    (function () {
        var orig = document.getElementById('au_cats');
        if (!orig) return;
        var items = [];
        var box = document.createElement('div'); box.className = 'au-chipbox';
        var inp = document.createElement('input');
        inp.type = 'text'; inp.placeholder = 'Ketik kategori, lalu Enter'; inp.autocomplete = 'off';
        inp.setAttribute('enterkeyhint', 'done'); inp.setAttribute('aria-label', 'Tambah kategori');
        function clean(s) { return String(s || '').replace(/\s+/g, ' ').trim().slice(0, 100); }
        function has(s) { s = s.toLowerCase(); return items.some(function (x) { return x.toLowerCase() === s; }); }
        function sync() { orig.value = items.join(', '); }
        function render() {
            Array.prototype.slice.call(box.querySelectorAll('.au-chip')).forEach(function (n) { n.remove(); });
            items.forEach(function (t, i) {
                var c = document.createElement('span'); c.className = 'au-chip';
                var lb = document.createElement('span'); lb.textContent = t;
                var x = document.createElement('button'); x.type = 'button'; x.innerHTML = '&times;';
                x.setAttribute('aria-label', 'Hapus kategori ' + t);
                x.addEventListener('click', function (e) { e.stopPropagation(); items.splice(i, 1); sync(); render(); inp.focus(); });
                c.appendChild(lb); c.appendChild(x);
                box.insertBefore(c, inp);
            });
        }
        function add(raw) {
            String(raw).split(/[,\n\r]+/).forEach(function (p) {
                p = clean(p);
                if (p && !has(p)) items.push(p);
            });
            sync(); render();
        }
        inp.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' || e.key === ',') { e.preventDefault(); add(inp.value); inp.value = ''; }
            else if (e.key === 'Backspace' && inp.value === '' && items.length) { items.pop(); sync(); render(); }
        });
        inp.addEventListener('input', function () {
            if (inp.value.indexOf(',') > -1) { add(inp.value); inp.value = ''; }
        });
        inp.addEventListener('blur', function () { if (inp.value.trim()) { add(inp.value); inp.value = ''; } });
        box.addEventListener('click', function () { inp.focus(); });
        if (orig.form) orig.form.addEventListener('submit', function () { if (inp.value.trim()) { add(inp.value); inp.value = ''; } });
        box.appendChild(inp);
        orig.parentNode.insertBefore(box, orig);
        orig.type = 'hidden';
        add(orig.value);
    })();
    </script>
    <script>
    (function () {
        var name = document.getElementById('au_name'), slug = document.getElementById('au_slug'),
            prev = document.getElementById('au_slug_prev'), av = document.getElementById('au_avatar'),
            box = document.getElementById('au_prev'), touched = slug.value !== '';
        function slugify(s) { return String(s || '').toLowerCase().trim().replace(/[^\p{L}\p{N}]+/gu, '-').replace(/^-+|-+$/g, ''); }
        function showSlug() { prev.textContent = slug.value || slugify(name.value) || 'slug'; }
        function showAvatar() {
            box.textContent = '';
            if (av.value.trim()) {
                var im = document.createElement('img'); im.src = av.value.trim(); im.alt = ''; im.className = 'au-avatar'; im.style.border = '0';
                im.onerror = function () { box.textContent = (name.value.trim().charAt(0) || '?').toUpperCase(); };
                box.appendChild(im);
            } else { box.textContent = (name.value.trim().charAt(0) || '?').toUpperCase(); }
        }
        slug.addEventListener('input', function () { touched = slug.value !== ''; showSlug(); });
        name.addEventListener('input', function () { if (!touched) { slug.placeholder = slugify(name.value) || 'otomatis dari nama'; } showSlug(); if (!av.value.trim()) showAvatar(); });
        av.addEventListener('input', showAvatar);
    })();
    </script>

    <?php else: ?>
    <div class="wpa-box">
        <table class="wpa-table">
            <thead>
                <tr><th>Author</th><th>Kategori</th><th>Artikel</th></tr>
            </thead>
            <tbody>
            <?php foreach ($authors as $a): ?>
                <tr>
                    <td>
                        <div class="au-row">
                            <?php if (!empty($a['avatar'])): ?>
                                <img src="<?= htmlspecialchars($a['avatar']) ?>" alt="" class="au-avatar" loading="lazy">
                            <?php else: ?>
                                <span class="au-avatar"><?= htmlspecialchars(authors_initial($a['name'])) ?></span>
                            <?php endif; ?>
                            <div style="min-width:0">
                                <a class="wpa-title" href="/admin/authors?edit=<?= (int)$a['id'] ?>"><?= htmlspecialchars($a['name']) ?></a><?= !empty($a['verified']) ? authors_badge() : '' ?>
                                <?php if (!empty($a['tagline'])): ?><div class="au-sub"><?= htmlspecialchars($a['tagline']) ?></div><?php endif; ?>
                                <div class="wpa-ra">
                                    <a href="/admin/authors?edit=<?= (int)$a['id'] ?>">Edit</a>
                                    <a href="<?= htmlspecialchars(authors_url($a['slug'])) ?>" target="_blank" rel="noopener">Lihat</a>
                                    <a href="/admin/authors?delete=<?= (int)$a['id'] ?>" class="wpa-del"
                                       data-wpa-delete data-type="author" data-title="<?= htmlspecialchars($a['name'], ENT_QUOTES) ?>">Hapus</a>
                                </div>
                            </div>
                        </div>
                    </td>
                    <td data-label="Kategori" class="wpa-muted"><?php $row_cats = $cats_map[(int)$a['id']] ?? []; if ($row_cats): ?><span class="au-chips-ro"><?php foreach ($row_cats as $rc): ?><span class="au-chip"><span><?= htmlspecialchars($rc) ?></span></span><?php endforeach; ?></span><?php else: ?>-<?php endif; ?></td>
                    <td data-label="Artikel" class="wpa-muted"><?= (int)$a['n_posts'] ?><?= (int)$a['n_all'] > (int)$a['n_posts'] ? ' (+' . ((int)$a['n_all'] - (int)$a['n_posts']) . ' draft)' : '' ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$authors): ?>
                <tr><td colspan="3" class="wpa-empty">Belum ada author. <a href="/admin/authors?new=1" class="wpa-btn wpa-btn--primary">Buat author pertama</a></td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>

</div>

<?php if ($notice !== ''): ?>
<div class="wpa-sheet" id="au_pop" hidden>
    <div class="wpa-sheet__bg" data-au-close></div>
    <div class="wpa-sheet__panel" role="alertdialog" aria-modal="true" aria-labelledby="au_pop_t" aria-describedby="au_pop_d">
        <div class="wpa-sheet__icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg></div>
        <h2 id="au_pop_t"><?= htmlspecialchars($notice_title) ?></h2>
        <p id="au_pop_d"><?= $notice ?></p>
        <button type="button" class="wpa-btn wpa-btn--primary wpa-btn--block" id="au_pop_ok" data-au-close>OK</button>
    </div>
</div>
<script>
(function () {
    var pop = document.getElementById('au_pop');
    if (!pop) return;
    // bersihkan ?msg=... dari URL supaya kalau di-refresh popup tidak muncul lagi
    try {
        var u = new URL(location.href);
        if (u.searchParams.has('msg')) {
            u.searchParams.delete('msg'); u.searchParams.delete('to');
            history.replaceState(null, '', u.pathname + u.search + u.hash);
        }
    } catch (e) {}
    function close() { pop.hidden = true; document.documentElement.style.overflow = ''; }
    pop.hidden = false;
    document.documentElement.style.overflow = 'hidden';
    document.getElementById('au_pop_ok').focus();
    pop.addEventListener('click', function (e) { if (e.target.closest && e.target.closest('[data-au-close]')) close(); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !pop.hidden) close(); });
})();
</script>
<?php endif; ?>
