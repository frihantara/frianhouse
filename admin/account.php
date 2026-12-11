<?php
require_once '../config/database.php';
require_once '../includes/functions.php';
require_login();

// ---------- User yang sedang login (session: user_id & username, sesuai login.php) ----------
$stmt = $pdo->prepare("SELECT id, username, password FROM users WHERE id = ?");
$stmt->execute([$_SESSION['user_id']]);
$user = $stmt->fetch();
if (!$user) { header('Location: logout.php'); exit; }

$csrf = generate_csrf_token();

$flash_ok  = [];
$flash_err = [];
$form = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $form = $_POST['form'] ?? '';
    $current = $_POST['current_password'] ?? '';

    $form = in_array($form, ['username', 'password'], true) ? $form : '';
    $current = is_string($current) ? $current : '';

    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        $flash_err[$form] = 'Sesi form tidak valid, silakan muat ulang halaman.';
    } elseif (login_is_blocked($pdo, $user['username'])) {
        $flash_err[$form] = 'Terlalu banyak percobaan gagal. Coba lagi sekitar 15 menit lagi.';
    } elseif (!password_verify($current, $user['password'])) {
        login_record_failure($pdo, $user['username']);
        $flash_err[$form] = 'Password saat ini salah.';
    } elseif ($form === 'username') {
        $new_username = is_string($_POST['new_username'] ?? null) ? trim($_POST['new_username']) : '';

        if (!preg_match('/^[A-Za-z0-9_.-]{3,50}$/', $new_username)) {
            $flash_err['username'] = 'Username 3-50 karakter, hanya huruf, angka, titik, strip, dan underscore.';
        } elseif ($new_username === $user['username']) {
            $flash_err['username'] = 'Username baru sama dengan yang sekarang.';
        } else {
            $cek = $pdo->prepare("SELECT id FROM users WHERE username = ? AND id <> ?");
            $cek->execute([$new_username, $user['id']]);
            if ($cek->fetch()) {
                $flash_err['username'] = 'Username sudah dipakai.';
            } else {
                $pdo->prepare("UPDATE users SET username = ? WHERE id = ?")->execute([$new_username, $user['id']]);
                $user['username'] = $new_username;
                $_SESSION['username'] = $new_username;
                login_clear_failures($pdo, $new_username);
                $flash_ok['username'] = 'Username berhasil diganti.';
            }
        }
    } elseif ($form === 'password') {
        $new  = is_string($_POST['new_password'] ?? null) ? $_POST['new_password'] : '';
        $conf = is_string($_POST['confirm_password'] ?? null) ? $_POST['confirm_password'] : '';

        if (strlen($new) < 8) {
            $flash_err['password'] = 'Password baru minimal 8 karakter.';
        } elseif ($new !== $conf) {
            $flash_err['password'] = 'Konfirmasi password tidak cocok.';
        } elseif ($new === $current) {
            $flash_err['password'] = 'Password baru harus berbeda dari yang lama.';
        } else {
            $hash = password_hash($new, PASSWORD_DEFAULT);
            $pdo->prepare("UPDATE users SET password = ? WHERE id = ?")->execute([$hash, $user['id']]);
            session_regenerate_id(true);
            login_clear_failures($pdo, $user['username']);
            $flash_ok['password'] = 'Password berhasil diganti.';
        }
    }
}

require_once 'includes/header.php';
require_once 'includes/wp.php';
?>


<div class="wpa">

    <div class="wpa-head">
        <h1 class="wpa-h1">Akun Saya</h1>
        <a href="index.php" class="wpa-btn wpa-btn--sm">Kembali</a>
        <p class="wpa-sub">Ganti username atau password untuk masuk ke admin.</p>
    </div>

    <div class="wpa-narrow">

        <?php $active = ($form === 'password') ? 'password' : 'username'; ?>
        <div class="wpa-tabs">
            <button type="button" class="wpa-tab <?= $active === 'username' ? 'is-active' : '' ?>" data-tab="username">Ganti Username</button>
            <button type="button" class="wpa-tab <?= $active === 'password' ? 'is-active' : '' ?>" data-tab="password">Ganti Password</button>
        </div>

        <!-- GANTI USERNAME -->
        <div class="wpa-panel <?= $active === 'username' ? 'is-active' : '' ?>" id="panel-username">
        <form method="post" autocomplete="off">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">
            <input type="hidden" name="form" value="username">

            <div class="wpa-box">
                <div class="wpa-box__head"><h2 class="wpa-h2">Ganti Username</h2></div>
                <div class="wpa-box__body">
                    <?php if (!empty($flash_ok['username'])): ?>
                        <div class="wpa-flash" role="status"><?= htmlspecialchars($flash_ok['username']) ?></div>
                    <?php endif; ?>
                    <?php if (!empty($flash_err['username'])): ?>
                        <div class="wpa-flash wpa-flash--err" role="alert"><?= htmlspecialchars($flash_err['username']) ?></div>
                    <?php endif; ?>

                    <div class="wpa-field">
                        <label class="wpa-label">Username Saat Ini</label>
                        <input type="text" value="<?= htmlspecialchars($user['username']) ?>" class="wpa-input" disabled>
                    </div>

                    <div class="wpa-field">
                        <label class="wpa-label" for="new_username">Username Baru</label>
                        <input type="text" name="new_username" id="new_username" required minlength="3" maxlength="50" class="wpa-input wpa-input--big" placeholder="username_baru" value="<?= $form === 'username' && !empty($flash_err['username']) ? htmlspecialchars($_POST['new_username'] ?? '') : '' ?>">
                        <small class="wpa-help" style="display:block">3-50 karakter: huruf, angka, titik, strip, underscore.</small>
                    </div>

                    <div class="wpa-field">
                        <label class="wpa-label" for="u_current">Password Saat Ini</label>
                        <input type="password" name="current_password" id="u_current" required class="wpa-input" autocomplete="current-password">
                    </div>
                </div>
            </div>

            <div class="wpa-formbar">
                <button type="submit" class="wpa-btn wpa-btn--primary">Simpan Username</button>
            </div>
        </form>
        </div>

        <!-- GANTI PASSWORD -->
        <div class="wpa-panel <?= $active === 'password' ? 'is-active' : '' ?>" id="panel-password">
        <form method="post" autocomplete="off">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">
            <input type="hidden" name="form" value="password">

            <div class="wpa-box">
                <div class="wpa-box__head"><h2 class="wpa-h2">Ganti Password</h2></div>
                <div class="wpa-box__body">
                    <?php if (!empty($flash_ok['password'])): ?>
                        <div class="wpa-flash" role="status"><?= htmlspecialchars($flash_ok['password']) ?></div>
                    <?php endif; ?>
                    <?php if (!empty($flash_err['password'])): ?>
                        <div class="wpa-flash wpa-flash--err" role="alert"><?= htmlspecialchars($flash_err['password']) ?></div>
                    <?php endif; ?>

                    <div class="wpa-field">
                        <label class="wpa-label" for="p_current">Password Saat Ini</label>
                        <input type="password" name="current_password" id="p_current" required class="wpa-input" autocomplete="current-password">
                    </div>

                    <div class="wpa-row">
                        <div class="wpa-field">
                            <label class="wpa-label" for="new_password">Password Baru</label>
                            <input type="password" name="new_password" id="new_password" required minlength="8" class="wpa-input" autocomplete="new-password">
                            <small class="wpa-help" style="display:block">Minimal 8 karakter.</small>
                        </div>
                        <div class="wpa-field">
                            <label class="wpa-label" for="confirm_password">Ulangi Password Baru</label>
                            <input type="password" name="confirm_password" id="confirm_password" required minlength="8" class="wpa-input" autocomplete="new-password">
                        </div>
                    </div>
                </div>
            </div>

            <div class="wpa-formbar">
                <button type="submit" class="wpa-btn wpa-btn--primary">Simpan Password</button>
            </div>
        </form>
        </div>

    </div>
</div>

<script>
document.querySelectorAll('.wpa-tab').forEach(function (btn) {
    btn.addEventListener('click', function () {
        var t = btn.getAttribute('data-tab');
        document.querySelectorAll('.wpa-tab').forEach(function (b) {
            b.classList.toggle('is-active', b === btn);
        });
        document.querySelectorAll('.wpa-panel').forEach(function (p) {
            p.classList.toggle('is-active', p.id === 'panel-' + t);
        });
    });
});
</script>

<?php require_once 'includes/footer.php'; ?>
