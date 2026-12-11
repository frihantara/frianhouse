<?php
// Buffer output supaya header('Location') selalu bisa jalan (cegah "headers already sent" -> layar putih)
ob_start();

require_once '../config/database.php';
require_once '../includes/functions.php';
require_login();

date_default_timezone_set('Asia/Jakarta');

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$error = '';
$match = ['home_team' => '', 'away_team' => '', 'competition' => '', 'match_date' => date('Y-m-d H:i:s'), 'venue' => '', 'status' => 'upcoming'];

if ($id) {
    $stmt = $pdo->prepare("SELECT * FROM football_matches WHERE id = ?");
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if ($row) {
        $match = $row;
    } else {
        $id = 0; // id tidak ada -> anggap tambah baru
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $home_team   = trim($_POST['home_team'] ?? '');
    $away_team   = trim($_POST['away_team'] ?? '');
    $competition = trim($_POST['competition'] ?? '');
    $venue       = trim($_POST['venue'] ?? '');

    // "2026-10-08T20:00" (atau dengan detik) -> "2026-10-08 20:00:00" untuk MySQL
    $raw = trim($_POST['match_date'] ?? '');
    try {
        $dt = new DateTime(str_replace('T', ' ', $raw), new DateTimeZone('Asia/Jakarta'));
        $match_date = $dt->format('Y-m-d H:i:s');
    } catch (Exception $e) {
        $match_date = '';
    }

    // Isi ulang form dengan input terakhir kalau gagal
    $match['home_team'] = $home_team;
    $match['away_team'] = $away_team;
    $match['competition'] = $competition;
    $match['venue'] = $venue;
    if ($match_date) $match['match_date'] = $match_date;

    if ($home_team === '' || $away_team === '' || $competition === '' || $venue === '' || $match_date === '') {
        $error = 'Semua kolom wajib diisi dengan benar (termasuk tanggal & jam).';
    } else {
        try {
            if ($id) {
                // Status lama dipertahankan, tidak ditimpa
                $stmt = $pdo->prepare("UPDATE football_matches SET home_team=?, away_team=?, competition=?, match_date=?, venue=? WHERE id=?");
                $stmt->execute([$home_team, $away_team, $competition, $match_date, $venue, $id]);
            } else {
                $stmt = $pdo->prepare("INSERT INTO football_matches (home_team, away_team, competition, match_date, venue, status) VALUES (?, ?, ?, ?, ?, 'upcoming')");
                $stmt->execute([$home_team, $away_team, $competition, $match_date, $venue]);
            }

            ob_end_clean();
            if (!headers_sent()) {
                header('Location: football.php');
            } else {
                echo '<meta http-equiv="refresh" content="0;url=football.php"><script>location.replace("football.php")</script>';
            }
            exit;
        } catch (Throwable $e) {
            error_log('football-match save error: ' . $e->getMessage());
            $error = 'Gagal menyimpan: ' . $e->getMessage();
        }
    }
}

require_once 'includes/header.php';
require_once 'includes/wp.php';
?>

<div class="wpa">

    <div class="wpa-head">
        <h1 class="wpa-h1"><?= $id ? 'Edit' : 'Tambah' ?> Jadwal</h1>
        <a href="football.php" class="wpa-btn wpa-btn--sm">Kembali</a>
    </div>

    <?php if ($error): ?>
        <div class="wpa-box wpa-narrow" style="border-color:#b91c1c;margin-bottom:12px">
            <div class="wpa-box__body" style="color:#b91c1c;font-weight:600"><?= htmlspecialchars($error) ?></div>
        </div>
    <?php endif; ?>

    <form method="post" class="wpa-box wpa-narrow">
        <div class="wpa-box__body">

            <div class="wpa-row">
                <div class="wpa-field">
                    <label class="wpa-label" for="home_team">Tim Tuan Rumah</label>
                    <input type="text" name="home_team" id="home_team" value="<?= htmlspecialchars($match['home_team']) ?>" required class="wpa-input" placeholder="Real Madrid">
                </div>
                <div class="wpa-field">
                    <label class="wpa-label" for="away_team">Tim Tamu</label>
                    <input type="text" name="away_team" id="away_team" value="<?= htmlspecialchars($match['away_team']) ?>" required class="wpa-input" placeholder="Barcelona">
                </div>
            </div>

            <div class="wpa-field">
                <label class="wpa-label" for="competition">Kompetisi</label>
                <input type="text" name="competition" id="competition" value="<?= htmlspecialchars($match['competition']) ?>" required class="wpa-input" placeholder="Liga Champions / El Clasico">
            </div>

            <div class="wpa-field">
                <label class="wpa-label" for="match_date">Tanggal &amp; Waktu (WIB)</label>
                <!-- Format T memastikan jam terbaca di browser -->
                <input type="datetime-local" name="match_date" id="match_date" value="<?= htmlspecialchars(date('Y-m-d\TH:i', strtotime($match['match_date']) ?: time())) ?>" required class="wpa-input">
                <p class="wpa-help">Pastikan Anda mengisi jam pertandingannya.</p>
            </div>

            <div class="wpa-field">
                <label class="wpa-label" for="venue">Venue (Stadion)</label>
                <input type="text" name="venue" id="venue" value="<?= htmlspecialchars($match['venue']) ?>" required class="wpa-input" placeholder="Santiago Bernabéu">
            </div>

        </div>
        <div class="wpa-box__foot">
            <a href="football.php" class="wpa-btn">Batal</a>
            <button type="submit" class="wpa-btn wpa-btn--primary">Simpan Jadwal</button>
        </div>
    </form>

</div>

<?php require_once 'includes/footer.php'; ?>
