<?php
// admin/komentar.php: komentar dikelompokkan per artikel, admin bisa balas & hapus.
// Taruh di folder admin/ (sejajar dengan performa.php). Jalankan komentar_balas.sql dulu (sekali).
require_once '../config/database.php';
require_once '../includes/functions.php';
require_login();
date_default_timezone_set('Asia/Jakarta');

// Data author (nama + foto), sama seperti di post-create.php
define('AUTHORS_LIB_ONLY', true);
require_once __DIR__ . '/authors.php';
$authors_by_id = [];
try {
    authors_ensure_schema($pdo);
    foreach (authors_all($pdo) as $a_) $authors_by_id[(int)$a_['id']] = $a_;
} catch (Throwable $e) { error_log('komentar authors: ' . $e->getMessage()); }

const KMT_ADMIN_NAME = 'Frihantara';   // cadangan kalau artikel tidak punya author (samakan dengan blog/komentar.php)
const KMT_MAX_BODY   = 1000;
const KMT_OPEN_DAYS  = 21;             // samakan dengan blog/komentar.php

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

// Avatar acak tapi konsisten: nama sama (tanpa peduli huruf besar/kecil & spasi dobel) = avatar sama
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
        $inner = '<img src="' . kmt_h($photo) . '" alt="" data-i="' . kmt_h($i) . '" onerror="this.parentNode.textContent=this.dataset.i" style="width:100%;height:100%;object-fit:cover;display:block">';
    }
    return '<span class="kmta-ava" style="' . $style . 'overflow:hidden;" aria-hidden="true">' . $inner . '</span>';
}
// Centang verified oranye + label Penulis
function kmt_verified() {
    return '<svg class="kmta-ver" viewBox="0 0 24 24" width="16" height="16" role="img" aria-label="Terverifikasi"><title>Penulis terverifikasi</title>'
         . '<rect x="4" y="4" width="16" height="16" rx="3.5" fill="#ff7a00"/><rect x="4" y="4" width="16" height="16" rx="3.5" fill="#ff7a00" transform="rotate(45 12 12)"/>'
         . '<path d="M8 12.4l2.8 2.8 5.4-5.8" fill="none" stroke="#fff" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round"/></svg>';
}

// ===== Aksi (POST + CSRF), lalu redirect biar nggak kirim ulang saat refresh =====
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $status = 'x';
    $anchor = '';
    if (verify_csrf_token($_POST['csrf_token'] ?? '')) {
        $action = (string)($_POST['action'] ?? '');
        $id     = (int)($_POST['id'] ?? 0);
        $anchor = ($pid = (int)($_POST['post_id'] ?? 0)) > 0 ? '#p' . $pid : '';
        $status = 'err';
        try {
            if ($action === 'delete' && $id > 0) {
                // hapus komentar beserta balasannya
                $pdo->prepare("DELETE FROM comments WHERE id = ? OR parent_id = ?")->execute([$id, $id]);
                $status = 'del';
            } elseif ($action === 'reply' && $id > 0) {
                $isi = trim((string)($_POST['isi'] ?? ''));
                if ($isi === '') {
                    $status = 'kosong';
                } elseif (mb_strlen($isi, 'UTF-8') > KMT_MAX_BODY) {
                    $status = 'panjang';
                } else {
                    $q = $pdo->prepare("SELECT id, post_id, parent_id FROM comments WHERE id = ?");
                    $q->execute([$id]);
                    $parent = $q->fetch(PDO::FETCH_ASSOC);
                    if ($parent) {
                        // balasan selalu menempel ke komentar utama (1 tingkat)
                        $root = $parent['parent_id'] ? (int)$parent['parent_id'] : (int)$parent['id'];
                        // dibalas atas nama penulis artikel (nama + foto author)
                        $q = $pdo->prepare("SELECT * FROM posts WHERE id = ?");
                        $q->execute([(int)$parent['post_id']]);
                        $post_row = $q->fetch(PDO::FETCH_ASSOC) ?: [];
                        $au = $authors_by_id[(int)($post_row['author_id'] ?? 0)] ?? null;
                        $a_name   = trim((string)($au['name'] ?? ($post_row['author'] ?? '')));
                        if ($a_name === '') $a_name = KMT_ADMIN_NAME;
                        $a_avatar = trim((string)($au['avatar'] ?? ''));
                        $pdo->prepare("INSERT INTO comments (post_id, parent_id, nama, is_admin, avatar, isi, ip_hash, created_at) VALUES (?, ?, ?, 1, ?, ?, '', ?)")
                            ->execute([(int)$parent['post_id'], $root, $a_name, $a_avatar, $isi, date('Y-m-d H:i:s')]);
                        $status = 'balas';
                        $anchor = '#p' . (int)$parent['post_id'];
                    }
                }
            }
        } catch (Throwable $e) {
            error_log('komentar admin: ' . $e->getMessage());
            $status = 'err';
        }
    }
    header('Location: /admin/komentar?s=' . $status . $anchor);
    exit;
}

// ===== Ambil semua komentar, kelompokkan per artikel =====
$ready = true;
$needs_migration = false;
$all = [];
try {
    $all = $pdo->query(
        "SELECT c.id, c.post_id, c.parent_id, c.is_admin, c.avatar, c.nama, c.isi, c.created_at, p.title, p.slug, p.author
         FROM comments c LEFT JOIN posts p ON p.id = c.post_id
         ORDER BY c.created_at DESC, c.id DESC LIMIT 1000"
    )->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    try { // kolom parent_id / is_admin / avatar belum ada
        $all = $pdo->query(
            "SELECT c.id, c.post_id, NULL AS parent_id, 0 AS is_admin, NULL AS avatar, c.nama, c.isi, c.created_at, p.title, p.slug, p.author
             FROM comments c LEFT JOIN posts p ON p.id = c.post_id
             ORDER BY c.created_at DESC, c.id DESC LIMIT 1000"
        )->fetchAll(PDO::FETCH_ASSOC);
        $needs_migration = true;
    } catch (Throwable $e2) {
        $ready = false;
    }
}

$groups = [];   // post_id => [title, slug, tops[], replies[parent_id][], unreplied]
foreach ($all as $r) {
    $gid = (int)($r['post_id'] ?? 0);
    if (!isset($groups[$gid])) {
        $groups[$gid] = ['title' => $r['title'] ?? '(artikel dihapus)', 'slug' => $r['slug'] ?? '', 'author' => trim((string)($r['author'] ?? '')) ?: KMT_ADMIN_NAME, 'tops' => [], 'replies' => [], 'unreplied' => 0];
    }
    if (!empty($r['parent_id'])) $groups[$gid]['replies'][(int)$r['parent_id']][] = $r;
    else                          $groups[$gid]['tops'][] = $r;
}
foreach ($groups as &$g) {
    foreach ($g['replies'] as &$list) $list = array_reverse($list);   // balasan: lama -> baru
    unset($list);
    foreach ($g['tops'] as $t) {
        if (empty($g['replies'][(int)$t['id']])) $g['unreplied']++;
    }
}
unset($g);
$total = count($all);

// Status tutup per artikel (SELECT * supaya aman walau nama kolom tanggal beda-beda)
if ($groups) {
    try {
        $ids = array_values(array_filter(array_keys($groups)));
        if ($ids) {
            $q = $pdo->query("SELECT * FROM posts WHERE id IN (" . implode(',', array_map('intval', $ids)) . ")");
            foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $pr) {
                $groups[(int)$pr['id']]['closed'] = kmt_is_closed($pr);
                $groups[(int)$pr['id']]['closes'] = kmt_post_time($pr) + KMT_OPEN_DAYS * 86400;
            }
        }
    } catch (Throwable $e) { error_log('komentar admin closed: ' . $e->getMessage()); }
}

$flash = [
    'del'    => ['ok',  'Komentar dihapus.'],
    'balas'  => ['ok',  'Balasan terkirim.'],
    'kosong' => ['err', 'Balasannya belum diisi.'],
    'panjang'=> ['err', 'Balasan maksimal ' . KMT_MAX_BODY . ' karakter.'],
    'x'      => ['err', 'Sesi tidak valid, coba lagi.'],
    'err'    => ['err', 'Gagal menyimpan. Pastikan komentar_balas.sql sudah dijalankan.'],
];
$s = (isset($_GET['s']) && is_string($_GET['s']) && isset($flash[$_GET['s']])) ? $flash[$_GET['s']] : null;

require_once 'includes/header.php';
require_once 'includes/wp.php';
?>

<style>
    /* Kartu, pesan, tombol, input: dari wp.php. Di sini cuma susunan komentar. */
    .kmta-art { scroll-margin-top:16px; }
    .kmta-art > details > summary { list-style:none; cursor:pointer; padding:16px 18px; display:flex; gap:12px; align-items:center; justify-content:space-between; }
    .kmta-art > details > summary::-webkit-details-marker { display:none; }
    .kmta-art > details > summary::after { content:"›"; font-size:26px; line-height:1; color:var(--w-mut); transition:transform .2s; flex:none; }
    .kmta-art > details[open] > summary::after { transform:rotate(90deg); }
    .kmta-art__title { font-weight:700; font-size:16px; line-height:1.35; overflow-wrap:anywhere; display:block; }
    .kmta-art__meta { font-size:13px; color:var(--w-mut); display:block; margin-top:3px; }
    .kmta-badge { display:inline-block; font-size:11px; font-weight:700; padding:2px 8px; border-radius:99px; background:#fef3f2; color:#b42318; margin-left:4px; }
    .kmta-badge--closed { background:#f2f4f7; color:#475467; }
    .kmta-badge--admin { background:#111; color:#fff; letter-spacing:.5px; }
    .kmta-ver { vertical-align:-3px; margin-left:4px; flex:none; }
    .kmta-body { border-top:1px solid var(--w-soft); }
    .kmta-link { display:block; padding:12px 18px; font-size:13px; font-weight:500; border-bottom:1px solid var(--w-soft); }
    .kmta-c { padding:16px 18px; border-bottom:1px solid var(--w-soft); }
    .kmta-c:last-child { border-bottom:0; }
    .kmta-top { display:flex; align-items:center; gap:10px; margin-bottom:8px; }
    .kmta-ava { width:36px; height:36px; flex:none; display:grid; place-items:center; font-weight:800; font-size:15px; border:2px solid #111; }
    .kmta-name { font-weight:700; font-size:14px; overflow-wrap:anywhere; }
    .kmta-time { font-size:12px; color:var(--w-mut); }
    .kmta-text { margin:0; padding-left:46px; white-space:pre-line; overflow-wrap:break-word; font-size:15px; line-height:1.55; }
    .kmta-replies { margin:12px 0 0 46px; padding-left:14px; border-left:3px solid #ff3300; display:flex; flex-direction:column; gap:14px; }
    .kmta-replies .kmta-text { padding-left:0; }
    .kmta-replies .kmta-ava { width:30px; height:30px; font-size:13px; }
    .kmta-acts { display:flex; flex-wrap:wrap; gap:8px; align-items:flex-start; margin:12px 0 0 46px; }
    .kmta-replies .kmta-acts { margin-left:0; margin-top:8px; }
    .kmta-acts form { margin:0; }
    .kmta-acts details > summary { list-style:none; cursor:pointer; display:inline-flex; } /* inline-block bikin teks "Balas" turun */
    .kmta-acts details > summary::-webkit-details-marker { display:none; }
    .kmta-acts details[open] { flex-basis:100%; }
    .kmta-rform { display:flex; flex-direction:column; gap:8px; margin-top:10px; }
    .kmta-rform .wpa-btn { align-self:flex-start; }
    @media (max-width:600px) {
        .kmta-text, .kmta-acts { padding-left:0; margin-left:0; }
        .kmta-replies { margin-left:6px; }
    }
</style>

<div class="wpa">
    <div class="wpa-head">
        <h1 class="wpa-h1">Komentar</h1>
        <a href="/admin/" class="wpa-btn wpa-btn--sm">Kembali</a>
        <p class="wpa-sub"><?= (int)$total ?> komentar terbaru, dikelompokkan per artikel.</p>
    </div>

    <?php if ($s): ?>
        <div class="wpa-flash <?= $s[0] === 'err' ? 'wpa-flash--err' : '' ?>" role="status"><?= kmt_h($s[1]) ?></div>
    <?php endif; ?>

    <?php if (!$ready): ?>
        <section class="wpa-box"><div class="wpa-box__body">
            <p class="wpa-muted" style="margin:0;font-size:14px;">Tabel <code>comments</code> belum ada. Jalankan <code>comments.sql</code> di phpMyAdmin dulu.</p>
        </div></section>
    <?php else: ?>
        <?php if ($needs_migration): ?>
            <section class="wpa-box"><div class="wpa-box__body">
                <p style="margin:0;font-size:14px;">Fitur balasan belum aktif. Jalankan <code>komentar_balas.sql</code> di phpMyAdmin sekali saja, lalu muat ulang halaman ini.</p>
            </div></section>
        <?php endif; ?>

        <?php if (!$groups): ?>
            <section class="wpa-box"><div class="wpa-box__body">
                <p class="wpa-muted" style="margin:0;font-size:14px;">Belum ada komentar.</p>
            </div></section>
        <?php endif; ?>

        <?php foreach ($groups as $gid => $g): ?>
            <section class="wpa-box kmta-art" id="p<?= (int)$gid ?>">
                <details <?= $g['unreplied'] > 0 ? 'open' : '' ?>>
                    <summary>
                        <span>
                            <span class="kmta-art__title"><?= kmt_h($g['title']) ?></span>
                            <span class="kmta-art__meta">
                                <?= count($g['tops']) ?> komentar
                                <?php if (!empty($g['closed'])): ?><span class="kmta-badge kmta-badge--closed">Komentar ditutup</span><?php elseif (!empty($g['closes'])): ?><span class="kmta-badge kmta-badge--closed">Dibuka sampai <?= kmt_h(date('d M Y', $g['closes'])) ?></span><?php endif; ?>
                                <?php if ($g['unreplied'] > 0): ?><span class="kmta-badge"><?= (int)$g['unreplied'] ?> belum dibalas</span><?php endif; ?>
                            </span>
                        </span>
                    </summary>
                    <div class="kmta-body">
                        <?php if ($g['slug'] !== ''): ?>
                            <a class="kmta-link" href="/komentar/<?= kmt_h(rawurlencode($g['slug'])) ?>" target="_blank" rel="noopener">Lihat halaman komentar di situs &rarr;</a>
                        <?php endif; ?>

                        <?php foreach ($g['tops'] as $c): $cid = (int)$c['id']; ?>
                            <div class="kmta-c" id="c<?= $cid ?>">
                                <div class="kmta-top">
                                    <?= kmt_ava($c['nama']) ?>
                                    <div>
                                        <div class="kmta-name"><?= kmt_h($c['nama']) ?></div>
                                        <div class="kmta-time"><?= kmt_h(date('d M Y H:i', strtotime($c['created_at']))) ?></div>
                                    </div>
                                </div>
                                <p class="kmta-text"><?= kmt_h($c['isi']) ?></p>

                                <?php if (!empty($g['replies'][$cid])): ?>
                                    <div class="kmta-replies">
                                        <?php foreach ($g['replies'][$cid] as $rp): ?>
                                            <div>
                                                <div class="kmta-top">
                                                    <?= kmt_ava($rp['nama'], !empty($rp['is_admin']), (string)($rp['avatar'] ?? '')) ?>
                                                    <div>
                                                        <div class="kmta-name"><?= kmt_h($rp['nama']) ?><?php if (!empty($rp['is_admin'])): ?><?= kmt_verified() ?><span class="kmta-badge kmta-badge--admin">PENULIS</span><?php endif; ?></div>
                                                        <div class="kmta-time"><?= kmt_h(date('d M Y H:i', strtotime($rp['created_at']))) ?></div>
                                                    </div>
                                                </div>
                                                <p class="kmta-text"><?= kmt_h($rp['isi']) ?></p>
                                                <div class="kmta-acts">
                                                    <form method="post" action="/admin/komentar" onsubmit="return confirm('Hapus balasan ini?');">
                                                        <input type="hidden" name="csrf_token" value="<?= kmt_h(generate_csrf_token()) ?>">
                                                        <input type="hidden" name="action" value="delete">
                                                        <input type="hidden" name="id" value="<?= (int)$rp['id'] ?>">
                                                        <input type="hidden" name="post_id" value="<?= (int)$gid ?>">
                                                        <button type="submit" class="wpa-btn wpa-btn--del wpa-btn--sm">Hapus</button>
                                                    </form>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>

                                <div class="kmta-acts">
                                    <?php if (!$needs_migration): ?>
                                    <details>
                                        <summary class="wpa-btn wpa-btn--sm">Balas</summary>
                                        <form class="kmta-rform" method="post" action="/admin/komentar">
                                            <input type="hidden" name="csrf_token" value="<?= kmt_h(generate_csrf_token()) ?>">
                                            <input type="hidden" name="action" value="reply">
                                            <input type="hidden" name="id" value="<?= $cid ?>">
                                            <input type="hidden" name="post_id" value="<?= (int)$gid ?>">
                                            <textarea name="isi" class="wpa-input" maxlength="<?= KMT_MAX_BODY ?>" required placeholder="Balas sebagai <?= kmt_h($g['author']) ?> (penulis artikel)..." aria-label="Balasan"></textarea>
                                            <button type="submit" class="wpa-btn wpa-btn--primary wpa-btn--sm">Kirim balasan</button>
                                        </form>
                                    </details>
                                    <?php endif; ?>
                                    <form method="post" action="/admin/komentar" onsubmit="return confirm('Hapus komentar ini<?= !empty($g['replies'][$cid]) ? ' beserta balasannya' : '' ?>?');">
                                        <input type="hidden" name="csrf_token" value="<?= kmt_h(generate_csrf_token()) ?>">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?= $cid ?>">
                                        <input type="hidden" name="post_id" value="<?= (int)$gid ?>">
                                        <button type="submit" class="wpa-btn wpa-btn--del wpa-btn--sm">Hapus</button>
                                    </form>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </details>
            </section>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<script>
// Buka lagi kartu artikel yang dituju setelah redirect (#p123), dan cegah dobel kirim
(function () {
    var h = location.hash && document.querySelector(location.hash);
    if (h) { var d = h.querySelector('details'); if (d) d.open = true; }
    document.querySelectorAll('.kmta-rform').forEach(function (f) {
        f.addEventListener('submit', function () {
            var b = f.querySelector('button[type=submit]'); if (b) setTimeout(function () { b.disabled = true; }, 0);
        });
    });
})();
</script>

<?php require_once 'includes/footer.php'; ?>
