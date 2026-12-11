<?php
require_once '../config/database.php';
require_once '../includes/functions.php';
require_login();

// Performa Website (butuh tabel post_views & post_shares, lihat analytics.sql)
date_default_timezone_set('Asia/Jakarta');
$range = (isset($_GET['range']) && in_array($_GET['range'], ['7', '30', '90'], true)) ? (int)$_GET['range'] : 30;
$perf_ready = true;
$perf = ['views' => 0, 'readers' => 0, 'shares' => 0, 'daily' => [], 'top' => [], 'top_shared' => [], 'platform' => [], 'referrer' => [], 'device' => []];
try {
    $since = date('Y-m-d 00:00:00', strtotime('-' . ($range - 1) . ' days'));

    $q = $pdo->prepare("SELECT COUNT(*) v, COUNT(DISTINCT visitor) u FROM post_views WHERE viewed_at >= ?");
    $q->execute([$since]);
    $r = $q->fetch();
    $perf['views'] = (int)$r['v'];
    $perf['readers'] = (int)$r['u'];

    $q = $pdo->prepare("SELECT COUNT(*) FROM post_shares WHERE shared_at >= ?");
    $q->execute([$since]);
    $perf['shares'] = (int)$q->fetchColumn();

    $q = $pdo->prepare("SELECT DATE(viewed_at) d, COUNT(*) c FROM post_views WHERE viewed_at >= ? GROUP BY d");
    $q->execute([$since]);
    $byday = $q->fetchAll(PDO::FETCH_KEY_PAIR);
    for ($n = $range - 1; $n >= 0; $n--) {
        $d = date('Y-m-d', strtotime("-$n days"));
        $perf['daily'][$d] = (int)($byday[$d] ?? 0);
    }

    $topSql = "SELECT p.id, p.title, p.slug, COALESCE(v.views,0) views, COALESCE(v.readers,0) readers, COALESCE(s.shares,0) shares
               FROM posts p
               LEFT JOIN (SELECT post_id, COUNT(*) views, COUNT(DISTINCT visitor) readers FROM post_views WHERE viewed_at >= ? GROUP BY post_id) v ON v.post_id = p.id
               LEFT JOIN (SELECT post_id, COUNT(*) shares FROM post_shares WHERE shared_at >= ? GROUP BY post_id) s ON s.post_id = p.id
               WHERE p.status = 'published' AND (COALESCE(v.views,0) > 0 OR COALESCE(s.shares,0) > 0)
               ORDER BY %s LIMIT %d";
    $q = $pdo->prepare(sprintf($topSql, 'views DESC, shares DESC', 8));
    $q->execute([$since, $since]);
    $perf['top'] = $q->fetchAll();

    $q = $pdo->prepare(sprintf($topSql, 'shares DESC, views DESC', 5));
    $q->execute([$since, $since]);
    $perf['top_shared'] = array_values(array_filter($q->fetchAll(), function ($x) { return $x['shares'] > 0; }));

    $q = $pdo->prepare("SELECT platform label, COUNT(*) c FROM post_shares WHERE shared_at >= ? GROUP BY platform ORDER BY c DESC");
    $q->execute([$since]);
    $perf['platform'] = $q->fetchAll();

    $q = $pdo->prepare("SELECT COALESCE(referrer, 'Langsung / tidak diketahui') label, COUNT(*) c FROM post_views WHERE viewed_at >= ? GROUP BY label ORDER BY c DESC LIMIT 6");
    $q->execute([$since]);
    $perf['referrer'] = $q->fetchAll();

    $q = $pdo->prepare("SELECT device label, COUNT(*) c FROM post_views WHERE viewed_at >= ? GROUP BY device ORDER BY c DESC");
    $q->execute([$since]);
    $perf['device'] = $q->fetchAll();
} catch (Throwable $e) {
    $perf_ready = false; // tabel belum dibuat: halaman tetap jalan
}

// Daftar batang horizontal kecil
function perf_bars(array $rows, $empty = 'Belum ada data.') {
    if (!$rows) { echo '<p class="wpa-muted" style="font-size:13px;margin:0;">' . htmlspecialchars($empty) . '</p>'; return; }
    $max = max(1, (int)max(array_column($rows, 'c')));
    echo '<div class="perf-bars">';
    foreach ($rows as $r) {
        $w = max(3, round($r['c'] / $max * 100));
        echo '<div class="perf-bar"><span class="perf-bar__l">' . htmlspecialchars(ucfirst($r['label'])) . '</span>'
           . '<span class="perf-bar__t"><i style="width:' . $w . '%"></i></span>'
           . '<span class="perf-bar__n">' . (int)$r['c'] . '</span></div>';
    }
    echo '</div>';
}


require_once 'includes/header.php';
require_once 'includes/wp.php';
?>

<style>
/* Khusus grafik Performa; tombol, tab, tabel, kotak semua dari wp.php */
.perf-chart { display: flex; align-items: flex-end; gap: 2px; height: 120px; }
.perf-chart i { flex: 1; min-width: 2px; background: var(--w-blue); border-radius: 2px 2px 0 0; opacity: .85; }
.perf-chart i:hover { opacity: 1; }
.perf-axis { display: flex; justify-content: space-between; font-size: 12px; color: var(--w-mut); margin-top: 6px; }
.perf-cols { display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 16px; }
.perf-bars { display: flex; flex-direction: column; gap: 8px; }
.perf-bar { display: grid; grid-template-columns: 110px 1fr 36px; gap: 8px; align-items: center; font-size: 13px; }
.perf-bar__l { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.perf-bar__t { height: 8px; background: var(--w-soft); border-radius: 4px; overflow: hidden; }
.perf-bar__t i { display: block; height: 100%; background: var(--w-blue); }
.perf-bar__n { text-align: right; font-weight: 600; font-variant-numeric: tabular-nums; }
.perf-num { text-align: right !important; white-space: nowrap; font-variant-numeric: tabular-nums; }
@media (max-width:782px) { .perf-num { text-align: left !important; } }
</style>

<div class="wpa">

    <div class="wpa-head">
        <h1 class="wpa-h1">Performa Website</h1>
        <a href="index.php" class="wpa-btn wpa-btn--sm">Kembali</a>
        <p class="wpa-sub">Kunjungan dan share artikel Journal.</p>
    </div>

    <nav class="wpa-tabs wpa-tabs--fit" aria-label="Rentang waktu">
        <?php foreach ([7, 30, 90] as $r): ?>
            <a href="/admin/performa?range=<?= $r ?>" class="wpa-tab<?= $range === $r ? ' is-active' : '' ?>"<?= $range === $r ? ' aria-current="page"' : '' ?>><?= $r ?> hari</a>
        <?php endforeach; ?>
    </nav>

    <?php if (!$perf_ready): ?>
        <section class="wpa-box"><div class="wpa-box__body">
            <p class="wpa-muted" style="margin:0;font-size:0.875rem;">Statistik belum aktif. Jalankan <code>analytics.sql</code> di phpMyAdmin dulu, lalu pasang <code>track.js</code> di halaman artikel.</p>
        </div></section>
    <?php else: ?>
        <section class="wpa-stats" aria-label="Ringkasan Performa">
            <div class="wpa-stat" style="--c: var(--w-blue);">
                <div class="wpa-stat__text">
                    <h2 class="wpa-stat__label">Kunjungan Artikel</h2>
                    <span class="wpa-stat__hint"><?= $range ?> hari terakhir</span>
                </div>
                <div class="wpa-stat__num"><?= number_format($perf['views'], 0, ',', '.') ?></div>
            </div>
            <div class="wpa-stat" style="--c: var(--w-green);">
                <div class="wpa-stat__text">
                    <h2 class="wpa-stat__label">Pembaca</h2>
                    <span class="wpa-stat__hint">Unik per hari</span>
                </div>
                <div class="wpa-stat__num"><?= number_format($perf['readers'], 0, ',', '.') ?></div>
            </div>
            <div class="wpa-stat" style="--c: #8e44ad;">
                <div class="wpa-stat__text">
                    <h2 class="wpa-stat__label">Klik Share</h2>
                    <span class="wpa-stat__hint">Tombol bagikan ditekan</span>
                </div>
                <div class="wpa-stat__num"><?= number_format($perf['shares'], 0, ',', '.') ?></div>
            </div>
        </section>

        <section class="wpa-box">
            <div class="wpa-box__head"><h2 class="wpa-h2">Kunjungan per Hari</h2></div>
            <div class="wpa-box__body">
                <?php $dmax = max(1, max($perf['daily'])); ?>
                <div class="perf-chart" role="img" aria-label="Grafik kunjungan harian">
                    <?php foreach ($perf['daily'] as $d => $c): ?>
                        <i style="height:<?= $c > 0 ? max(3, round($c / $dmax * 100)) : 1 ?>%" title="<?= date('d M Y', strtotime($d)) ?>: <?= $c ?> kunjungan"></i>
                    <?php endforeach; ?>
                </div>
                <div class="perf-axis">
                    <span><?= date('d M', strtotime(array_key_first($perf['daily']))) ?></span>
                    <span>Tertinggi: <?= $dmax ?>/hari</span>
                    <span><?= date('d M', strtotime(array_key_last($perf['daily']))) ?></span>
                </div>
            </div>
        </section>

        <section class="wpa-box">
            <div class="wpa-box__head"><h2 class="wpa-h2">Artikel Paling Ramai</h2></div>
            <?php if (!$perf['top']): ?>
                <p class="wpa-empty" style="margin:0;">Belum ada kunjungan tercatat di rentang ini.</p>
            <?php else: ?>
            <table class="wpa-table">
                <thead><tr><th>Artikel</th><th class="perf-num">Dibaca</th><th class="perf-num">Pembaca</th><th class="perf-num">Share</th></tr></thead>
                <tbody>
                <?php foreach ($perf['top'] as $n => $t): ?>
                    <tr>
                        <td><span class="wpa-pill">#<?= $n + 1 ?></span><span class="wpa-title"><?= htmlspecialchars($t['title']) ?></span></td>
                        <td data-label="Dibaca" class="perf-num"><strong><?= (int)$t['views'] ?></strong></td>
                        <td data-label="Pembaca" class="perf-num wpa-muted"><?= (int)$t['readers'] ?></td>
                        <td data-label="Share" class="perf-num wpa-muted"><?= (int)$t['shares'] ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>
        </section>

        <div class="perf-cols">
            <section class="wpa-box">
                <div class="wpa-box__head"><h2 class="wpa-h2">Paling Sering Dibagikan</h2></div>
                <div class="wpa-box__body">
                    <?php
                    perf_bars(array_map(function ($t) { return ['label' => $t['title'], 'c' => $t['shares']]; }, $perf['top_shared']), 'Belum ada yang klik share.');
                    ?>
                </div>
            </section>
            <section class="wpa-box">
                <div class="wpa-box__head"><h2 class="wpa-h2">Share Lewat</h2></div>
                <div class="wpa-box__body"><?php perf_bars($perf['platform'], 'Belum ada data share.'); ?></div>
            </section>
            <section class="wpa-box">
                <div class="wpa-box__head"><h2 class="wpa-h2">Asal Pengunjung</h2></div>
                <div class="wpa-box__body"><?php perf_bars($perf['referrer']); ?></div>
            </section>
            <section class="wpa-box">
                <div class="wpa-box__head"><h2 class="wpa-h2">Perangkat</h2></div>
                <div class="wpa-box__body"><?php perf_bars($perf['device']); ?></div>
            </section>
        </div>
    <?php endif; ?>


</div>

<?php require_once 'includes/footer.php'; ?>
