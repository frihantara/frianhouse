<?php
// blog/komentar.php: halaman komentar artikel. Taruh di folder blog/ (sejajar dengan read.php).
// URL cantik: /komentar/slug-artikel (butuh 1 aturan di .htaccess, lihat catatan).
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/seo.php';
date_default_timezone_set('Asia/Jakarta');

// Sesi sendiri khusus komentar (token anti-CSRF), tidak bergantung pada file lain
if (session_status() === PHP_SESSION_NONE) {
    $is_https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
             || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $is_https, 'httponly' => true, 'samesite' => 'Lax']);
    session_start();
}

// ===== PENGATURAN (sesuaikan kalau perlu) =====
const KMT_PAGE_URL    = '/komentar/%s';   // URL halaman komentar; %s diganti slug artikel
const KMT_MAX_NAME    = 40;               // maks karakter nama
const KMT_MAX_BODY    = 1000;             // maks karakter komentar
const KMT_OPEN_DAYS   = 21;              // komentar ditutup 21 hari (3 minggu) setelah artikel terbit
const KMT_RATE_MAX    = 3;                // maks komentar per pengunjung...
const KMT_RATE_WINDOW = 600;              // ...dalam sekian detik (600 = 10 menit)
const KMT_SALT        = 'knahh682jhain68naoAjhevako8hhak$okahb@jOksvvsj08$927bvakjavajjsbsjskjsvajaoksbshjskbdhsjksjsbshsjb982&@86262882??njjwh'; // untuk menyamarkan IP sebelum disimpan
const KMT_ADMIN_NAME  = 'Frihantara';     // cadangan nama balasan kalau artikel tanpa author (samakan dengan admin/komentar.php); pengunjung tidak boleh memakainya

function kmt_h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
// Komentar otomatis ditutup sekian hari setelah artikel terbit (komentar lama tetap tampil)
function kmt_post_time($post) {
    foreach (['published_at', 'publish_date', 'created_at', 'date'] as $k) {
        if (!empty($post[$k]) && ($t = strtotime((string)$post[$k]))) return $t;
    }
    return 0;   // tanggal tidak ketemu = jangan ditutup
}
function kmt_is_closed($post) {
    $t = kmt_post_time($post);
    return $t > 0 && time() >= $t + KMT_OPEN_DAYS * 86400;
}
function kmt_ip()  { return substr($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0', 0, 45); }
function kmt_csrf() {
    if (empty($_SESSION['kmt_csrf'])) $_SESSION['kmt_csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['kmt_csrf'];
}
function kmt_csrf_ok($t) {
    return is_string($t) && !empty($_SESSION['kmt_csrf']) && hash_equals($_SESSION['kmt_csrf'], $t);
}
// Avatar acak tapi konsisten: nama sama (abaikan huruf besar/kecil & spasi dobel) = avatar sama
function kmt_avatar($name, $is_admin = false) {
    $name = trim((string)$name);
    $initial = mb_strtoupper(mb_substr($name, 0, 1, 'UTF-8'), 'UTF-8');
    if ($initial === '') $initial = '?';
    if ($is_admin) return [$initial, 'background:#111;color:#fff;border-radius:50%;'];
    $key = mb_strtolower(preg_replace('/\s+/u', ' ', $name), 'UTF-8');
    $h   = abs(crc32($key));
    $pal = ['#ffd6a5','#fdffb6','#caffbf','#9bf6ff','#a0c4ff','#bdb2ff','#ffc6ff','#ffadad','#f4a6c0','#b5ead7','#c7ceea','#e2f0cb'];
    $shp = ['50%', '10px', '50% 50% 6px 50%'];
    return [$initial, 'background:' . $pal[$h % 12] . ';color:#111;border-radius:' . $shp[intdiv($h, 12) % 3] . ';'];
}
// Avatar: balasan penulis pakai foto author (kalau ada), komentar biasa pakai avatar warna dari nama
function kmt_ava($name, $is_admin = false, $photo = '') {
    [$i, $style] = kmt_avatar($name, $is_admin);
    $inner = kmt_h($i);
    if ($is_admin && is_string($photo) && preg_match('#^(https?://|/)#i', $photo)) {
        $inner = '<img src="' . kmt_h($photo) . '" alt="" data-i="' . kmt_h($i) . '" onerror="this.parentNode.textContent=this.dataset.i" loading="lazy" style="width:100%;height:100%;object-fit:cover;display:block">';
    }
    return '<span class="kmt-ava" style="' . $style . 'overflow:hidden;" aria-hidden="true">' . $inner . '</span>';
}
// Centang verified oranye
function kmt_verified() {
    return '<svg class="kmt-ver" viewBox="0 0 24 24" width="16" height="16" role="img" aria-label="Terverifikasi"><title>Penulis terverifikasi</title>'
         . '<rect x="4" y="4" width="16" height="16" rx="3.5" fill="#ff7a00"/><rect x="4" y="4" width="16" height="16" rx="3.5" fill="#ff7a00" transform="rotate(45 12 12)"/>'
         . '<path d="M8 12.4l2.8 2.8 5.4-5.8" fill="none" stroke="#fff" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round"/></svg>';
}
function kmt_ago($datetime) {
    $d = time() - strtotime($datetime);
    if ($d < 60)         return 'baru saja';
    if ($d < 3600)       return floor($d / 60) . ' menit lalu';
    if ($d < 86400)      return floor($d / 3600) . ' jam lalu';
    if ($d < 86400 * 30) return floor($d / 86400) . ' hari lalu';
    return date('d M Y', strtotime($datetime));
}

// ===== Cari artikel =====
$slug = (isset($_GET['slug']) && is_string($_GET['slug'])) ? trim($_GET['slug']) : '';
$post = null;
if ($slug !== '') {
    $q = $pdo->prepare("SELECT * FROM posts WHERE slug = ? AND status = 'published'");
    $q->execute([$slug]);
    $post = $q->fetch(PDO::FETCH_ASSOC);
}
if (!$post) {
    require __DIR__ . '/../404.php';   // sama seperti read.php: halaman 404 situs (status 404 sungguhan)
    exit;
}
$post_id     = (int)$post['id'];
$closed      = kmt_is_closed($post);
// Centang verified di balasan penulis ikut pengaturan author artikel ini (kolom belum ada / author tidak ditemukan = tetap tampil)
$author_verified = true;
if (!empty($post['author_id'])) {
    try {
        $q_av = $pdo->prepare("SELECT verified FROM authors WHERE id = ?");
        $q_av->execute([(int)$post['author_id']]);
        $v_av = $q_av->fetchColumn();
        if ($v_av !== false && $v_av !== null) $author_verified = ((int)$v_av === 1);
    } catch (Throwable $e) { /* kolom verified belum dibuat */ }
}
$self_url    = sprintf(KMT_PAGE_URL, rawurlencode($post['slug']));
$ok_url      = $self_url . (strpos($self_url, '?') === false ? '?' : '&') . 'ok=1#daftar';
$article_url = SEO_BLOG_PATH . rawurlencode($post['slug']);

// Gambar kecil artikel (dikecilkan lewat wsrv.nl seperti di read.php; kalau gagal pakai aslinya)
$thumb = $thumb_orig = '';
if (!empty($post['featured_image'])) {
    $fi = (string)$post['featured_image'];
    $thumb_orig = filter_var($fi, FILTER_VALIDATE_URL) ? $fi : '/assets/uploads/' . $fi;
    $thumb = $thumb_orig;
    if (preg_match('#^https?://#i', $thumb_orig)
        && !preg_match('#^https?://(wsrv\.nl|images\.weserv\.nl)/#i', $thumb_orig)
        && !preg_match('/\.(gif|svg)(\?|$)/i', $thumb_orig)) {
        $thumb = 'https://wsrv.nl/?url=' . rawurlencode($thumb_orig) . '&w=240&h=240&fit=cover&we&q=80&output=webp';
    }
}

// ===== Kirim komentar =====
$error = '';
$old_name = '';
$old_body = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $old_name = trim((string)($_POST['nama'] ?? ''));
    $old_body = trim((string)($_POST['isi'] ?? ''));
    $honeypot = (string)($_POST['website'] ?? '');
    $rendered = (int)($_POST['t'] ?? 0);

    if ($closed) {
        $error = 'Komentar untuk artikel ini sudah ditutup.';
    } elseif (!kmt_csrf_ok($_POST['csrf_token'] ?? '')) {
        $error = 'Sesi habis. Muat ulang halaman ini lalu coba lagi.';
    } elseif ($honeypot !== '') {
        // Bot mengisi kolom jebakan: pura-pura berhasil, tidak disimpan
        header('Location: ' . $ok_url);
        exit;
    } elseif ($rendered <= 0 || time() - $rendered < 3) {
        $error = 'Terlalu cepat. Coba lagi sebentar.';
    } elseif ($old_body === '') {
        $error = 'Komentarnya belum diisi.';
    } elseif (mb_strlen($old_body, 'UTF-8') > KMT_MAX_BODY) {
        $error = 'Komentar maksimal ' . KMT_MAX_BODY . ' karakter.';
    } elseif (mb_strlen($old_name, 'UTF-8') > KMT_MAX_NAME) {
        $error = 'Nama maksimal ' . KMT_MAX_NAME . ' karakter.';
    } elseif (in_array(mb_strtolower($old_name, 'UTF-8'), array_filter([mb_strtolower(KMT_ADMIN_NAME, 'UTF-8'), mb_strtolower(trim((string)($post['author'] ?? '')), 'UTF-8')]), true)) {
        $error = 'Nama itu dipakai penulis. Pakai nama lain ya.';
    } elseif (preg_match('~(https?://|www\.)~i', $old_name . ' ' . $old_body)) {
        $error = 'Link tidak boleh ada di komentar.';
    } else {
        try {
            $ip    = hash('sha256', kmt_ip() . KMT_SALT);
            $since = date('Y-m-d H:i:s', time() - KMT_RATE_WINDOW);
            $q = $pdo->prepare("SELECT COUNT(*) FROM comments WHERE ip_hash = ? AND created_at >= ?");
            $q->execute([$ip, $since]);
            if ((int)$q->fetchColumn() >= KMT_RATE_MAX) {
                $error = 'Kebanyakan komentar dalam waktu singkat. Coba lagi beberapa menit lagi.';
            } else {
                $ins = $pdo->prepare("INSERT INTO comments (post_id, nama, isi, ip_hash, created_at) VALUES (?, ?, ?, ?, ?)");
                $ins->execute([$post_id, $old_name !== '' ? $old_name : 'Anonim', $old_body, $ip, date('Y-m-d H:i:s')]);
                header('Location: ' . $ok_url);
                exit;
            }
        } catch (Throwable $e) {
            error_log('komentar insert: ' . $e->getMessage());
            $error = 'Komentar belum bisa disimpan. Coba lagi nanti.';
        }
    }
}

// ===== Ambil daftar komentar =====
$ready = true;
$comments = [];   // komentar utama (terbaru di atas)
$replies  = [];   // parent_id => balasan admin (lama -> baru)
$total = 0;
try {
    $q = $pdo->prepare("SELECT COUNT(*) FROM comments WHERE post_id = ?");
    $q->execute([$post_id]);
    $total = (int)$q->fetchColumn();
    try {
        $q = $pdo->prepare("SELECT id, nama, isi, created_at FROM comments WHERE post_id = ? AND parent_id IS NULL ORDER BY created_at DESC, id DESC LIMIT 100");
        $q->execute([$post_id]);
        $comments = $q->fetchAll(PDO::FETCH_ASSOC);
        try {
            $q = $pdo->prepare("SELECT parent_id, nama, avatar, isi, created_at FROM comments WHERE post_id = ? AND parent_id IS NOT NULL AND is_admin = 1 ORDER BY created_at ASC, id ASC");
            $q->execute([$post_id]);
        } catch (Throwable $e) { // kolom avatar belum ada
            $q = $pdo->prepare("SELECT parent_id, nama, NULL AS avatar, isi, created_at FROM comments WHERE post_id = ? AND parent_id IS NOT NULL AND is_admin = 1 ORDER BY created_at ASC, id ASC");
            $q->execute([$post_id]);
        }
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $rp) $replies[(int)$rp['parent_id']][] = $rp;
    } catch (Throwable $e) {
        // kolom parent_id/is_admin belum ada (komentar_balas.sql belum dijalankan): tampil tanpa balasan
        $q = $pdo->prepare("SELECT id, nama, isi, created_at FROM comments WHERE post_id = ? ORDER BY created_at DESC, id DESC LIMIT 100");
        $q->execute([$post_id]);
        $comments = $q->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (Throwable $e) {
    $ready = false; // tabel comments belum dibuat
}

$token = kmt_csrf();
$ok = isset($_GET['ok']);

// header.php dijalankan lewat buffer supaya tag SEO bisa masuk ke <head> (cara yang sama dengan read.php)
ob_start();
include __DIR__ . '/../includes/header.php';
$seo_head = seo_tags([
    'title'       => seo_page_title('Komentar: ' . $post['title']),
    'og_title'    => 'Komentar: ' . $post['title'],
    'description' => 'Komentar pembaca untuk artikel ' . $post['title'],
    'url'         => seo_base_url() . $self_url,
    'image'       => seo_abs_image($post['featured_image'] ?? ''),
    'type'        => 'website',
]);
if (is_string($seo_head)) $seo_head .= '<meta name="robots" content="noindex,follow">' . "\n";  // halaman komentar tidak perlu masuk Google
echo seo_inject(ob_get_clean(), $seo_head);
?>

<style>
    /* KOMENTAR: tema sama dengan read.php (editorial brutalist) */
    :root {
        --font-heading: 'Helvetica Neue', Helvetica, Arial, sans-serif;
        --font-body: monospace;
        --text-main: #111111;
        --text-muted: #666666;
        --accent-color: #ff3300;
        --surface-color: #ffffff;
        --border-color: #e5e5e5;
        --border-dark: #111111;
        --ease-out: cubic-bezier(0.16, 1, 0.3, 1);
    }
    body { background-color: var(--surface-color); }
    @keyframes kmtFadeUp { from { opacity: 0; transform: translateY(20px); } to { opacity: 1; transform: translateY(0); } }

    .kmt-hero { position: relative; padding: 60px 5% 44px; border-bottom: 2px solid var(--border-dark); background: var(--surface-color); overflow: hidden; }
    .kmt-hero-bg { position: absolute; inset: 0; background-image: radial-gradient(var(--border-color) 1.5px, transparent 1.5px); background-size: 30px 30px; opacity: .6; pointer-events: none; }
    .kmt-hero-inner { position: relative; z-index: 2; max-width: 900px; margin: 0 auto; }

    .kmt-back { display: inline-flex; align-items: center; gap: 10px; font-family: var(--font-body); font-size: 13px; font-weight: 700;
                text-transform: uppercase; letter-spacing: 2px; color: var(--text-main); text-decoration: none; background: var(--surface-color);
                border: 2px solid var(--border-dark); padding: 10px 20px; margin-bottom: 40px; box-shadow: 4px 4px 0 var(--border-dark); transition: .3s ease; }
    .kmt-back:hover { transform: translate(-3px, -3px); box-shadow: 7px 7px 0 var(--accent-color); color: var(--accent-color); }
    .kmt-back:active { transform: translate(2px, 2px); box-shadow: 2px 2px 0 var(--border-dark); }

    .kmt-art { display: flex; gap: 22px; align-items: flex-start; justify-content: space-between; animation: kmtFadeUp .8s var(--ease-out) backwards; }
    .kmt-art-txt { min-width: 0; flex: 1; }
    .kmt-label { display: inline-block; font-family: var(--font-body); font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 2px;
                 color: var(--surface-color); background: var(--text-main); padding: 6px 12px; margin-bottom: 18px; }
    .kmt-art-title { font-family: var(--font-heading); font-size: clamp(24px, 5.5vw, 44px); font-weight: 900; line-height: 1.05; letter-spacing: -0.03em;
                     text-transform: uppercase; margin: 0; overflow-wrap: break-word; }
    .kmt-art img { flex: 0 0 92px; width: 92px; height: 92px; object-fit: cover; border: 2px solid var(--border-dark); box-shadow: 5px 5px 0 var(--border-dark); filter: grayscale(100%); }

    .kmt-wrap { max-width: 900px; margin: 0 auto; padding: 50px 5% 110px; }
    .kmt-inner { max-width: 720px; margin: 0 auto; }

    .kmt-count { display: flex; align-items: center; gap: 14px; font-family: var(--font-heading); font-size: clamp(24px, 4.5vw, 34px); font-weight: 900;
                 text-transform: uppercase; letter-spacing: -0.02em; margin: 0 0 26px; scroll-margin-top: 90px; }
    .kmt-count::before { content: ""; width: 10px; height: 34px; background: var(--accent-color); }

    .kmt-msg { padding: 14px 16px; margin-bottom: 18px; font-family: var(--font-body); font-size: 13px; font-weight: 700; border: 2px solid var(--border-dark); border-left-width: 6px; background: #fff; }
    .kmt-msg--err { border-left-color: var(--accent-color); background: #fff5f2; }
    .kmt-msg--ok  { border-left-color: var(--border-dark); background: #f6f6f6; }

    .kmt-form { display: flex; flex-direction: column; gap: 14px; margin-bottom: 10px; }
    .kmt-row { display: flex; gap: 12px; align-items: stretch; }
    .kmt-form, .kmt-form * { box-sizing: border-box; }
    .kmt-in { width: 100%; max-width: 100%; background: var(--surface-color); color: var(--text-main); border: 2px solid var(--border-dark); border-radius: 0;
              padding: 14px 16px; font-family: var(--font-body); font-size: 16px; line-height: 1.5; box-shadow: 4px 4px 0 var(--border-dark);
              -webkit-appearance: none; appearance: none; transition: .2s ease; }
    .kmt-in::placeholder { color: #8a8a8a; }
    .kmt-in:focus { outline: none; box-shadow: 6px 6px 0 var(--accent-color); transform: translate(-2px, -2px); }
    textarea.kmt-in { min-height: 110px; resize: vertical; flex: 1; }
    .kmt-send { flex: 0 0 64px; width: 64px; border: 2px solid var(--border-dark); background: var(--border-dark); color: var(--surface-color); cursor: pointer;
                display: grid; place-items: center; box-shadow: 4px 4px 0 var(--accent-color); transition: .2s ease; touch-action: manipulation; -webkit-tap-highlight-color: transparent; }
    .kmt-send:hover { transform: translate(-2px, -2px); box-shadow: 6px 6px 0 var(--accent-color); }
    .kmt-send:active { transform: translate(2px, 2px); box-shadow: 1px 1px 0 var(--accent-color); }
    .kmt-send[disabled] { opacity: .5; pointer-events: none; }
    .kmt-hint { font-family: var(--font-body); font-size: 11px; letter-spacing: 1px; text-transform: uppercase; color: var(--text-muted); }
    .kmt-hp { position: absolute; left: -9999px; width: 1px; height: 1px; opacity: 0; }

    .kmt-list { list-style: none; margin: 34px 0 0; padding: 0; border-top: 2px solid var(--border-dark); }
    .kmt-item { padding: 22px 0; border-bottom: 1px solid var(--border-color); animation: kmtFadeUp .6s var(--ease-out) backwards; }
    .kmt-item__top { display: flex; align-items: center; gap: 12px; margin-bottom: 10px; }
    .kmt-ava { width: 40px; height: 40px; flex: none; border: 2px solid var(--border-dark); background: #f3f3f3;
               display: grid; place-items: center; font-family: var(--font-heading); font-weight: 900; font-size: 16px; }
    .kmt-ver { vertical-align: -3px; margin-left: 5px; flex: none; }
    .kmt-badge { display: inline-block; margin-left: 8px; padding: 2px 7px; background: var(--border-dark); color: var(--surface-color); font-size: 10px; letter-spacing: 1.5px; vertical-align: middle; }
    .kmt-replies { list-style: none; margin: 18px 0 0 52px; padding: 0 0 0 16px; border-left: 4px solid var(--accent-color); display: flex; flex-direction: column; gap: 20px; }
    .kmt-replies .kmt-ava { width: 32px; height: 32px; font-size: 14px; }
    .kmt-replies .kmt-item__text { padding-left: 0; font-size: 17px; }
    .kmt-item__name { font-family: var(--font-body); font-size: 13px; font-weight: 700; text-transform: uppercase; letter-spacing: 1.5px; overflow-wrap: anywhere; }
    .kmt-item__time { font-family: var(--font-body); font-size: 12px; color: var(--text-muted); }
    .kmt-item__text { font-family: Georgia, 'Iowan Old Style', 'Times New Roman', serif; font-size: 18px; line-height: 1.7; white-space: pre-line; overflow-wrap: break-word; padding-left: 52px; margin: 0; }

    .kmt-closed { display: flex; gap: 16px; align-items: center; padding: 20px; margin-bottom: 10px; border: 2px solid var(--border-dark); background: #f6f6f6; box-shadow: 4px 4px 0 var(--border-dark); }
    .kmt-closed svg { flex: none; width: 40px; height: 40px; color: var(--border-dark); }
    .kmt-closed strong { display: block; font-family: var(--font-heading); font-size: 20px; font-weight: 900; text-transform: uppercase; letter-spacing: -0.01em; margin-bottom: 4px; }
    .kmt-closed span { font-family: var(--font-body); font-size: 12px; line-height: 1.6; color: var(--text-muted); }

    .kmt-empty { margin-top: 34px; padding: 40px 20px; border: 2px dashed var(--border-color); text-align: center; color: var(--text-muted); }
    .kmt-empty svg { width: 64px; height: 64px; margin-bottom: 14px; color: var(--border-dark); }
    .kmt-empty strong { display: block; font-family: var(--font-heading); font-size: 20px; font-weight: 900; text-transform: uppercase; color: var(--text-main); margin-bottom: 4px; }
    .kmt-empty span { font-family: var(--font-body); font-size: 12px; letter-spacing: 1.5px; text-transform: uppercase; }

    @media (max-width: 600px) {
        .kmt-hero { padding: 44px 5% 36px; }
        .kmt-back { margin-bottom: 30px; }
        .kmt-art img { flex-basis: 68px; width: 68px; height: 68px; box-shadow: 4px 4px 0 var(--border-dark); }
        .kmt-send { flex-basis: 56px; width: 56px; }
        .kmt-item__text { padding-left: 0; font-size: 17px; }
        .kmt-replies { margin-left: 6px; }
    }
    @media (prefers-reduced-motion: reduce) { .kmt-art, .kmt-item { animation: none; } }
</style>

<main>
    <header class="kmt-hero">
        <div class="kmt-hero-bg"></div>
        <div class="kmt-hero-inner">
            <a href="<?= kmt_h($article_url) ?>" class="kmt-back">&larr; Kembali ke artikel</a>
            <div class="kmt-art">
                <div class="kmt-art-txt">
                    <span class="kmt-label">Komentar untuk</span>
                    <h1 class="kmt-art-title"><?= kmt_h($post['title']) ?></h1>
                </div>
                <?php if ($thumb !== ''): ?>
                    <img src="<?= kmt_h($thumb) ?>" data-o="<?= kmt_h($thumb_orig) ?>" onerror="this.onerror=null;this.src=this.dataset.o" alt="" loading="lazy" decoding="async">
                <?php endif; ?>
            </div>
        </div>
    </header>

    <section class="kmt-wrap">
        <div class="kmt-inner">
            <h2 class="kmt-count" id="daftar"><?= $total ?> Komentar</h2>

            <?php if ($ok): ?><div class="kmt-msg kmt-msg--ok" role="status">Komentar terkirim. Makasih!</div><?php endif; ?>
            <?php if ($error !== ''): ?><div class="kmt-msg kmt-msg--err" role="alert"><?= kmt_h($error) ?></div><?php endif; ?>

            <?php if (!$ready): ?>
                <div class="kmt-msg kmt-msg--err">Fitur komentar belum aktif.</div>
            <?php else: ?>
            <?php if ($closed): ?>
                <div class="kmt-closed" role="status">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linejoin="round" stroke-linecap="round" aria-hidden="true"><rect x="4" y="11" width="16" height="10"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>
                    <div>
                        <strong>Komentar sudah ditutup</strong>
                        <span>Artikel ini terbit lebih dari <?= (int)(KMT_OPEN_DAYS / 7) ?> minggu lalu, jadi nggak menerima komentar baru lagi. Komentar yang sudah ada tetap bisa dibaca.</span>
                    </div>
                </div>
            <?php else: ?>
            <form class="kmt-form" method="post" action="<?= kmt_h($self_url) ?>#daftar" autocomplete="off">
                <input type="hidden" name="csrf_token" value="<?= kmt_h($token) ?>">
                <input type="hidden" name="t" value="<?= time() ?>">
                <input type="text" name="website" class="kmt-hp" tabindex="-1" autocomplete="off" aria-hidden="true">
                <input type="text" name="nama" class="kmt-in" maxlength="<?= KMT_MAX_NAME ?>"
                       placeholder="Nama (boleh kosong, jadi Anonim)" value="<?= kmt_h($old_name) ?>" aria-label="Nama">
                <div class="kmt-row">
                    <textarea name="isi" class="kmt-in" maxlength="<?= KMT_MAX_BODY ?>" required
                              placeholder="Tulis komentar..." aria-label="Komentar"><?= kmt_h($old_body) ?></textarea>
                    <button type="submit" class="kmt-send" aria-label="Kirim komentar">
                        <svg width="26" height="26" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M2.5 3.2c-.5-.2-1 .3-.8.8l3.1 7.2 9.2 .8-9.2 .8-3.1 7.2c-.2.5.3 1 .8.8l19-8.2c.4-.2.4-.8 0-1L2.5 3.2z"/></svg>
                    </button>
                </div>
                <p class="kmt-hint">Tanpa login. Link tidak diperbolehkan. Komentar dibuka sampai <?= kmt_h(date('d M Y', kmt_post_time($post) + KMT_OPEN_DAYS * 86400)) ?>.</p>
            </form>
            <?php endif; ?>

            <?php if (!$comments): ?>
                <div class="kmt-empty">
                    <svg viewBox="0 0 64 64" fill="none" stroke="currentColor" stroke-width="3" stroke-linejoin="round" aria-hidden="true">
                        <rect x="6" y="8" width="52" height="36"/><path d="M18 44 L14 58 L32 44"/><path d="M16 22h32M16 32h20"/>
                    </svg>
                    <strong>Belum ada komentar</strong>
                    <span><?= $closed ? 'Komentar sudah ditutup' : 'Jadi yang pertama kasih opini' ?></span>
                </div>
            <?php else: ?>
                <ul class="kmt-list">
                    <?php foreach ($comments as $c): ?>
                        <li class="kmt-item">
                            <div class="kmt-item__top">
                                <?= kmt_ava($c['nama']) ?>
                                <div>
                                    <div class="kmt-item__name"><?= kmt_h($c['nama']) ?></div>
                                    <div class="kmt-item__time"><?= kmt_h(kmt_ago($c['created_at'])) ?></div>
                                </div>
                            </div>
                            <p class="kmt-item__text"><?= kmt_h($c['isi']) ?></p>
                            <?php if (!empty($replies[(int)$c['id']])): ?>
                                <ul class="kmt-replies">
                                    <?php foreach ($replies[(int)$c['id']] as $rp): ?>
                                        <li>
                                            <div class="kmt-item__top">
                                                <?= kmt_ava($rp['nama'], true, (string)($rp['avatar'] ?? '')) ?>
                                                <div>
                                                    <div class="kmt-item__name"><?= kmt_h($rp['nama']) ?><?= $author_verified ? kmt_verified() : '' ?><span class="kmt-badge">PENULIS</span></div>
                                                    <div class="kmt-item__time"><?= kmt_h(kmt_ago($rp['created_at'])) ?></div>
                                                </div>
                                            </div>
                                            <p class="kmt-item__text"><?= kmt_h($rp['isi']) ?></p>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
            <?php endif; ?>
        </div>
    </section>
</main>

<script>
// Cegah dobel kirim kalau tombol kepencet dua kali
document.querySelectorAll('.kmt-form').forEach(function (f) {
    f.addEventListener('submit', function () {
        var b = f.querySelector('.kmt-send'); if (b) setTimeout(function () { b.disabled = true; }, 0);
    });
});
// Tombol aktif lagi kalau halaman dibuka dari tombol back browser
window.addEventListener('pageshow', function () {
    document.querySelectorAll('.kmt-send').forEach(function (b) { b.disabled = false; });
});
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>