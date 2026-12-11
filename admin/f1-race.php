<?php
require_once '../config/database.php';
require_once '../includes/functions.php';
require_login();

date_default_timezone_set('Asia/Jakarta');

$id = isset($_GET['id']) ? $_GET['id'] : null;

// Default kosong
$race = [
    'grand_prix' => '', 'country' => '', 'circuit' => '', 'is_sprint' => 0,
    'fp1_time' => '', 'fp2_time' => '', 'fp3_time' => '',
    'sprint_quali_time' => '', 'sprint_time' => '',
    'quali_time' => '', 'race_time' => ''
];

if ($id) {
    $stmt = $pdo->prepare("SELECT * FROM f1_races WHERE id = ?");
    $stmt->execute([$id]);
    $race = array_merge($race, $stmt->fetch() ?: []);
}

// Helper: ubah input datetime-local jadi format DB (atau null kalau kosong)
function fmt_dt($key) {
    return !empty($_POST[$key])
        ? date('Y-m-d H:i:s', strtotime(str_replace('T', ' ', $_POST[$key])))
        : null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $grand_prix = trim($_POST['grand_prix']);
    $country = trim($_POST['country']);
    $circuit = trim($_POST['circuit']);
    $is_sprint = isset($_POST['is_sprint']) ? 1 : 0;

    $fp1 = fmt_dt('fp1_time');
    $quali = fmt_dt('quali_time');
    $race_time = fmt_dt('race_time');

    if ($is_sprint) {
        // Sprint weekend: FP1 -> Sprint Quali -> Sprint -> Quali -> Race
        $fp2 = null;
        $fp3 = null;
        $sprint_quali = fmt_dt('sprint_quali_time');
        $sprint = fmt_dt('sprint_time');
    } else {
        // Weekend normal: FP1 -> FP2 -> FP3 -> Quali -> Race
        $fp2 = fmt_dt('fp2_time');
        $fp3 = fmt_dt('fp3_time');
        $sprint_quali = null;
        $sprint = null;
    }

    $status = 'upcoming'; // Akan dihitung otomatis oleh sistem

    if ($id) {
        $stmt = $pdo->prepare("UPDATE f1_races SET grand_prix=?, country=?, circuit=?, is_sprint=?, fp1_time=?, fp2_time=?, fp3_time=?, sprint_quali_time=?, sprint_time=?, quali_time=?, race_time=?, status=? WHERE id=?");
        $stmt->execute([$grand_prix, $country, $circuit, $is_sprint, $fp1, $fp2, $fp3, $sprint_quali, $sprint, $quali, $race_time, $status, $id]);
    } else {
        $stmt = $pdo->prepare("INSERT INTO f1_races (grand_prix, country, circuit, is_sprint, fp1_time, fp2_time, fp3_time, sprint_quali_time, sprint_time, quali_time, race_time, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$grand_prix, $country, $circuit, $is_sprint, $fp1, $fp2, $fp3, $sprint_quali, $sprint, $quali, $race_time, $status]);
    }
    header('Location: f1.php'); exit;
}

// Helper untuk isi value input datetime-local
function dt_val($race, $key) {
    return !empty($race[$key]) ? date('Y-m-d\TH:i', strtotime($race[$key])) : '';
}

require_once 'includes/header.php';
require_once 'includes/wp.php';
?>

<div class="wpa">

    <div class="wpa-head">
        <h1 class="wpa-h1"><?= $id ? 'Edit' : 'Tambah' ?> Race Weekend</h1>
        <a href="f1.php" class="wpa-btn wpa-btn--sm">Kembali</a>
    </div>

    <form method="post" class="wpa-narrow">

        <div class="wpa-box">
            <div class="wpa-box__head"><h2 class="wpa-h2">Info Grand Prix</h2></div>
            <div class="wpa-box__body">
                <div class="wpa-field">
                    <label class="wpa-label" for="grand_prix">Nama Grand Prix</label>
                    <input type="text" name="grand_prix" id="grand_prix" value="<?= htmlspecialchars($race['grand_prix']) ?>" required class="wpa-input wpa-input--big" placeholder="Italian Grand Prix">
                </div>

                <div class="wpa-row">
                    <div class="wpa-field">
                        <label class="wpa-label" for="country">Negara / Tuan Rumah</label>
                        <input type="text" name="country" id="country" value="<?= htmlspecialchars($race['country']) ?>" required class="wpa-input" placeholder="Italy">
                    </div>
                    <div class="wpa-field">
                        <label class="wpa-label" for="circuit">Nama Sirkuit</label>
                        <input type="text" name="circuit" id="circuit" value="<?= htmlspecialchars($race['circuit']) ?>" required class="wpa-input" placeholder="Autodromo Nazionale Monza">
                    </div>
                </div>

                <!-- TOGGLE SPRINT -->
                <label class="wpa-check">
                    <input type="checkbox" name="is_sprint" id="is_sprint" value="1" <?= !empty($race['is_sprint']) ? 'checked' : '' ?>>
                    <span><strong>Sprint Weekend</strong><small>Centang kalau weekend ini pakai format Sprint (tanpa FP2 &amp; FP3)</small></span>
                </label>
            </div>
        </div>

        <!-- F1 WEEKEND SCHEDULE -->
        <div class="wpa-box">
            <div class="wpa-box__head"><h2 class="wpa-h2">Jadwal Lengkap Akhir Pekan (WIB)</h2></div>
            <div class="wpa-box__body">

                <!-- FP1 (selalu ada) -->
                <div class="wpa-field">
                    <label class="wpa-label" for="fp1_time">Free Practice 1 (FP1)</label>
                    <input type="datetime-local" name="fp1_time" id="fp1_time" value="<?= dt_val($race, 'fp1_time') ?>" class="wpa-input">
                </div>

                <!-- WEEKEND NORMAL: FP2 + FP3 -->
                <div class="wpa-row" id="normal-sessions">
                    <div class="wpa-field">
                        <label class="wpa-label" for="fp2_time">Free Practice 2 (FP2)</label>
                        <input type="datetime-local" name="fp2_time" id="fp2_time" value="<?= dt_val($race, 'fp2_time') ?>" class="wpa-input">
                    </div>
                    <div class="wpa-field">
                        <label class="wpa-label" for="fp3_time">Free Practice 3 (FP3)</label>
                        <input type="datetime-local" name="fp3_time" id="fp3_time" value="<?= dt_val($race, 'fp3_time') ?>" class="wpa-input">
                    </div>
                </div>

                <!-- WEEKEND SPRINT: Sprint Quali + Sprint -->
                <div class="wpa-row" id="sprint-sessions">
                    <div class="wpa-field">
                        <label class="wpa-label" for="sprint_quali_time">Sprint Qualifying</label>
                        <input type="datetime-local" name="sprint_quali_time" id="sprint_quali_time" value="<?= dt_val($race, 'sprint_quali_time') ?>" class="wpa-input">
                    </div>
                    <div class="wpa-field">
                        <label class="wpa-label" for="sprint_time">Sprint Race</label>
                        <input type="datetime-local" name="sprint_time" id="sprint_time" value="<?= dt_val($race, 'sprint_time') ?>" class="wpa-input">
                    </div>
                </div>

                <!-- Qualifying (selalu ada) -->
                <div class="wpa-field">
                    <label class="wpa-label" for="quali_time">Qualifying (Q1-Q3)</label>
                    <input type="datetime-local" name="quali_time" id="quali_time" value="<?= dt_val($race, 'quali_time') ?>" class="wpa-input">
                </div>

                <div class="wpa-field">
                    <label class="wpa-label wpa-label--accent" for="race_time">Main Race (Minggu)</label>
                    <input type="datetime-local" name="race_time" id="race_time" value="<?= dt_val($race, 'race_time') ?>" required class="wpa-input">
                </div>

            </div>
        </div>

        <div class="wpa-formbar">
            <a href="f1.php" class="wpa-btn">Batal</a>
            <button type="submit" class="wpa-btn wpa-btn--primary">Simpan Weekend</button>
        </div>
    </form>

</div>

<script>
    (function () {
        var toggle = document.getElementById('is_sprint');
        var normal = document.getElementById('normal-sessions');
        var sprint = document.getElementById('sprint-sessions');

        function apply() {
            var isSprint = toggle.checked;
            normal.classList.toggle('is-hidden', isSprint);
            sprint.classList.toggle('is-hidden', !isSprint);
            // input yang disembunyikan di-disable biar nggak ikut terkirim
            normal.querySelectorAll('input').forEach(function (i) { i.disabled = isSprint; });
            sprint.querySelectorAll('input').forEach(function (i) { i.disabled = !isSprint; });
        }

        toggle.addEventListener('change', apply);
        apply();
    })();
</script>

<?php require_once 'includes/footer.php'; ?>
