<?php
require_once '../config/database.php';
require_once '../includes/functions.php';

// Middleware: Wajib login
require_login();

// 1. Statistik Posts / Artikel
$total_posts     = (int)$pdo->query("SELECT COUNT(*) FROM posts")->fetchColumn();
$published_posts = (int)$pdo->query("SELECT COUNT(*) FROM posts WHERE status = 'published'")->fetchColumn();
$draft_posts     = (int)$pdo->query("SELECT COUNT(*) FROM posts WHERE status = 'draft'")->fetchColumn();

// 2. Statistik Galeri Foto
$total_gallery   = (int)$pdo->query("SELECT COUNT(*) FROM gallery")->fetchColumn();

// 3. Statistik Sepak Bola
$total_matches   = (int)$pdo->query("SELECT COUNT(*) FROM football_matches")->fetchColumn();
$scheduled_fb    = (int)$pdo->query("SELECT COUNT(*) FROM football_matches WHERE status = 'scheduled'")->fetchColumn();

// 4. Statistik Film & Serial Favorit
$total_films     = (int)$pdo->query("SELECT COUNT(*) FROM film_favorites WHERE type = 'film'")->fetchColumn();
$total_series    = (int)$pdo->query("SELECT COUNT(*) FROM film_favorites WHERE type = 'series'")->fetchColumn();
$total_actors    = (int)$pdo->query("SELECT COUNT(*) FROM film_favorites WHERE type = 'actor'")->fetchColumn();

// 5. Statistik Musik (aman kalau tabel music_favorites belum dibuat)
function mu_count($pdo, $type) {
    try { $q = $pdo->prepare("SELECT COUNT(*) FROM music_favorites WHERE type = ?"); $q->execute([$type]); return (int)$q->fetchColumn(); }
    catch (Throwable $e) { return 0; }
}
$total_songs  = mu_count($pdo, 'song');
$total_albums = mu_count($pdo, 'album');

// 6. Statistik F1
$total_f1_races   = (int)$pdo->query("SELECT COUNT(*) FROM f1_races")->fetchColumn();
$total_f1_drivers = (int)$pdo->query("SELECT COUNT(*) FROM f1_drivers")->fetchColumn();

// 7. Pesan masuk dari formulir kontak (tabel dibuat otomatis oleh contact/index.php)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cm_delete']) && verify_csrf_token($_POST['csrf_token'] ?? '')) {
    try { $pdo->prepare("DELETE FROM contact_messages WHERE id = ?")->execute([(int)$_POST['cm_delete']]); } catch (Throwable $e) {}
    header('Location: /admin/#pesan'); exit;
}
$contact_msgs = [];
try {
    $contact_msgs = $pdo->query("SELECT id, name, email, message, created_at FROM contact_messages ORDER BY id DESC LIMIT 30")->fetchAll();
    $pdo->exec("UPDATE contact_messages SET is_read = 1 WHERE is_read = 0");
} catch (Throwable $e) {}

// Ambil username login terbaru dari database (ikut berubah kalau diganti di halaman Akun)
$uid = $_SESSION['user_id'] ?? $_SESSION['admin_id'] ?? $_SESSION['id'] ?? 0;
try {
    $stmt = $pdo->prepare("SELECT username FROM users WHERE id = ? LIMIT 1");
    $stmt->execute([$uid]);
    $author_name = $stmt->fetchColumn();
    if (!$author_name) {
        // fallback: situs ini cuma punya 1 akun admin
        $author_name = $pdo->query("SELECT username FROM users ORDER BY id LIMIT 1")->fetchColumn() ?: 'Admin';
    }
} catch (PDOException $e) {
    $author_name = $_SESSION['username'] ?? 'Admin';
}

include 'includes/header.php';
include 'includes/wp.php';
?>

<style>
/* CSS khusus untuk Grid Aksi Cepat agar rapi di HP */
.wpa-actions-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 10px;
}

.wpa-quick-btn {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    padding: 12px 10px;
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    color: #334155;
    font-size: 0.875rem;
    font-weight: 600;
    text-decoration: none;
    transition: all 0.2s ease;
}

.wpa-quick-btn:active, 
.wpa-quick-btn:hover {
    background: #f1f5f9;
    border-color: #cbd5e1;
    color: #0f172a;
}

.wpa-quick-btn--full {
    grid-column: span 2;
}
</style>

<div class="wpa">

    <section class="wpa-box wpa-welcome">
        <div class="wpa-box__body">
            <h1 class="wpa-h1">Selamat Datang, <?= htmlspecialchars($author_name) ?>.</h1>
            <p class="wpa-sub">Berikut adalah ringkasan seluruh data jurnal & konten digital Anda.</p>
        </div>
    </section>

    <!-- Section 1: Ringkasan Utama -->
    <h2 class="wpa-h2" style="margin-bottom: 12px;">Ringkasan Jurnal & Galeri</h2>
    <section class="wpa-stats" aria-label="Ringkasan Artikel dan Galeri">
        <a href="/admin/posts" class="wpa-stat" style="--c: var(--w-blue);">
            <div class="wpa-stat__text">
                <h2 class="wpa-stat__label">Total Artikel</h2>
                <span class="wpa-stat__hint">Publikasi: <?= $published_posts ?> | Draft: <?= $draft_posts ?></span>
            </div>
            <div class="wpa-stat__num"><?= $total_posts ?></div>
        </a>

        <a href="/admin/gallery" class="wpa-stat" style="--c: #8e44ad;">
            <div class="wpa-stat__text">
                <h2 class="wpa-stat__label">Galeri Foto</h2>
                <span class="wpa-stat__hint">Foto tersimpan</span>
            </div>
            <div class="wpa-stat__num"><?= $total_gallery ?></div>
        </a>
    </section>

    <!-- Section 2: Ringkasan Olahraga -->
    <h2 class="wpa-h2" style="margin-top: 24px; margin-bottom: 12px;">Olahraga & Balapan</h2>
    <section class="wpa-stats" aria-label="Ringkasan Olahraga">
        <a href="/admin/football" class="wpa-stat" style="--c: #27ae60;">
            <div class="wpa-stat__text">
                <h2 class="wpa-stat__label">Jadwal Bola</h2>
                <span class="wpa-stat__hint"><?= $scheduled_fb ?> Mendatang</span>
            </div>
            <div class="wpa-stat__num"><?= $total_matches ?></div>
        </a>

        <a href="/admin/f1" class="wpa-stat" style="--c: #e74c3c;">
            <div class="wpa-stat__text">
                <h2 class="wpa-stat__label">Formula 1</h2>
                <span class="wpa-stat__hint"><?= $total_f1_drivers ?> Pembalap</span>
            </div>
            <div class="wpa-stat__num"><?= $total_f1_races ?></div>
        </a>
    </section>

    <!-- Section 3: Film & Musik Favorit -->
    <h2 class="wpa-h2" style="margin-top: 24px; margin-bottom: 12px;">Film & Musik Favorit</h2>
    <section class="wpa-stats" aria-label="Ringkasan Film dan Musik">
        <a href="/admin/film" class="wpa-stat" style="--c: #f39c12;">
            <div class="wpa-stat__text">
                <h2 class="wpa-stat__label">Film & Series</h2>
                <span class="wpa-stat__hint"><?= $total_films ?> Film | <?= $total_series ?> Series</span>
            </div>
            <div class="wpa-stat__num"><?= ($total_films + $total_series) ?></div>
        </a>

        <a href="/admin/music" class="wpa-stat" style="--c: #e91e63;">
            <div class="wpa-stat__text">
                <h2 class="wpa-stat__label">Musik</h2>
                <span class="wpa-stat__hint"><?= $total_songs ?> Lagu | <?= $total_albums ?> Album</span>
            </div>
            <div class="wpa-stat__num"><?= ($total_songs + $total_albums) ?></div>
        </a>
    </section>

    <!-- Section 4: Aksi Cepat (Grid Clean Style) -->
    <section class="wpa-box" style="margin-top: 24px;">
        <div class="wpa-box__head">
            <h2 class="wpa-h2">Aksi Cepat</h2>
        </div>
        <div class="wpa-box__body">
            <p class="wpa-muted" style="margin: 0 0 14px; font-size: 0.875rem;">Apa yang ingin Anda kelola hari ini?</p>
            
            <div class="wpa-actions-grid">
                <a href="/admin/post-create" class="wpa-quick-btn">
                    <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path></svg>
                    <span>Artikel</span>
                </a>
                <a href="/admin/gallery-create" class="wpa-quick-btn">
                    <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"></rect><circle cx="8.5" cy="8.5" r="1.5"></circle><polyline points="21 15 16 10 5 21"></polyline></svg>
                    <span>Foto</span>
                </a>
                <a href="/admin/football-match" class="wpa-quick-btn">
                    <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"></circle><path d="M12 2a14.5 14.5 0 0 0 0 20M2 12h20"></path></svg>
                    <span>Jadwal Bola</span>
                </a>
                <a href="/admin/f1-race" class="wpa-quick-btn">
                    <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M4 15s1-1 4-1 5 2 8 2 4-1 4-1V3s-1 1-4 1-5-2-8-2-4 1-4 1z"></path><line x1="4" y1="22" x2="4" y2="15"></line></svg>
                    <span>Balapan F1</span>
                </a>
                <a href="/admin/film" class="wpa-quick-btn">
                    <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="2" y="2" width="20" height="20" rx="2.18" ry="2.18"></rect><line x1="7" y1="2" x2="7" y2="22"></line><line x1="17" y1="2" x2="17" y2="22"></line><line x1="2" y1="12" x2="22" y2="12"></line></svg>
                    <span>Film & Series</span>
                </a>
                <a href="/admin/music" class="wpa-quick-btn">
                    <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M9 18V5l12-2v13"></path><circle cx="6" cy="18" r="3"></circle><circle cx="18" cy="16" r="3"></circle></svg>
                    <span>Musik</span>
                </a>
                <a href="/admin/account" class="wpa-quick-btn wpa-quick-btn--full">
                    <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect><path d="M7 11V7a5 5 0 0 1 10 0v4"></path></svg>
                    <span>Ganti Username / Password</span>
                </a>
            </div>

        </div>
    </section>

    <section class="wpa-box" id="pesan" style="margin-top: 24px;">
        <div class="wpa-box__head">
            <h2 class="wpa-h2">Pesan Masuk (<?= count($contact_msgs) ?>)</h2>
        </div>
        <div class="wpa-box__body">
            <?php if (!$contact_msgs): ?>
                <p class="wpa-help" style="margin:0">Belum ada pesan dari halaman Kontak.</p>
            <?php else: foreach ($contact_msgs as $m): ?>
                <div style="padding:12px 0;border-bottom:1px solid var(--w-soft, #e5e7eb)">
                    <div style="display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap;align-items:baseline">
                        <b><?= htmlspecialchars($m['name']) ?></b>
                        <small class="wpa-help" style="margin:0"><?= htmlspecialchars(date('d M Y H:i', strtotime($m['created_at']))) ?></small>
                    </div>
                    <a href="mailto:<?= htmlspecialchars($m['email']) ?>" style="font-size:13px"><?= htmlspecialchars($m['email']) ?></a>
                    <p style="margin:6px 0 8px;white-space:pre-wrap;overflow-wrap:anywhere"><?= htmlspecialchars($m['message']) ?></p>
                    <form method="post" onsubmit="return confirm('Hapus pesan ini?')" style="margin:0">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generate_csrf_token()) ?>">
                        <input type="hidden" name="cm_delete" value="<?= (int)$m['id'] ?>">
                        <button type="submit" class="wpa-btn wpa-btn--sm wpa-btn--del">Hapus</button>
                    </form>
                </div>
            <?php endforeach; endif; ?>
        </div>
    </section>

</div>

<?php include 'includes/footer.php'; ?>