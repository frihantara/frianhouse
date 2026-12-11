<?php
// Pesan dari formulir kontak disimpan ke database sendiri (dibaca di Dashboard admin), tanpa layanan/API luar.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_GET['send'] ?? '') === '1') {
    require_once '../config/database.php';
    header('Content-Type: application/json; charset=utf-8');
    if (session_status() === PHP_SESSION_NONE) session_start();
    $out = function ($ok, $msg) { echo json_encode(['success' => $ok, 'message' => $msg]); exit; };
    if (!empty($_POST['botcheck'])) $out(true, 'Pesan terkirim. Terima kasih!');
    $name  = trim((string)($_POST['name'] ?? ''));
    $email = trim((string)($_POST['email'] ?? ''));
    $msg   = trim((string)($_POST['message'] ?? ''));
    if (mb_strlen($name) < 2 || mb_strlen($name) > 80) $out(false, 'Isi nama dulu ya');
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 120) $out(false, 'Format email belum benar');
    if (mb_strlen($msg) < 10 || mb_strlen($msg) > 3000) $out(false, 'Pesan minimal 10 karakter');
    if (time() - (int)($_SESSION['cf_last'] ?? 0) < 30) $out(false, 'Tunggu sebentar sebelum kirim lagi.');
    $ip = hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . '|' . DB_NAME);
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS contact_messages (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(80) NOT NULL,
            email VARCHAR(120) NOT NULL,
            message TEXT NOT NULL,
            ip_hash CHAR(64) NOT NULL DEFAULT '',
            is_read TINYINT(1) NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $q = $pdo->prepare("SELECT COUNT(*) FROM contact_messages WHERE ip_hash = ? AND created_at >= ?");
        $q->execute([$ip, date('Y-m-d H:i:s', time() - 3600)]);
        if ((int)$q->fetchColumn() >= 5) $out(false, 'Batas kirim pesan per jam tercapai. Coba lagi nanti.');
        $pdo->prepare("INSERT INTO contact_messages (name, email, message, ip_hash, created_at) VALUES (?, ?, ?, ?, ?)")
            ->execute([$name, $email, $msg, $ip, date('Y-m-d H:i:s')]);
    } catch (Throwable $e) {
        error_log('contact: ' . $e->getMessage());
        $out(false, 'Gagal menyimpan pesan, coba lagi');
    }
    $_SESSION['cf_last'] = time();
    $out(true, 'Pesan terkirim. Terima kasih, nanti gue balas!');
}
?>
<?php include '../includes/header.php'; ?>

<style>
    /* ==========================================================================
       NEO-BRUTALIST CONTACT PAGE
       ========================================================================== */
    :root {
        --font-heading: 'Helvetica Neue', Helvetica, Arial, sans-serif;
        --font-body: monospace;
        --text-main: #111111;
        --text-muted: #666666;
        --accent-color: #ff3300;
        --surface-color: #ffffff;
        --border-color: #e5e5e5;
        --border-dark: #111111;
    }

    @keyframes slideUp { to { transform: translateY(0); } }
    @keyframes fadeUp { from { opacity: 0; transform: translateY(20px); } to { opacity: 1; transform: translateY(0); } }
    @keyframes marquee { 0% { transform: translateX(0); } 100% { transform: translateX(-50%); } }

    /* HERO */
    .contact-hero {
        position: relative; padding: 80px 5% 50px; text-align: center; overflow: hidden;
        border-bottom: 2px solid var(--border-dark); background-color: var(--surface-color);
    }
    .hero-bg-pattern {
        position: absolute; top: 0; left: 0; width: 100%; height: 100%;
        background-image: radial-gradient(var(--border-color) 1.5px, transparent 1.5px);
        background-size: 30px 30px; opacity: 0.6; z-index: 0; pointer-events: none;
    }
    .contact-hero-content { position: relative; z-index: 2; max-width: 1000px; margin: 0 auto; }
    .contact-label {
        font-family: var(--font-body); font-size: 13px; font-weight: 700; text-transform: uppercase; letter-spacing: 2px;
        color: var(--text-main); margin-bottom: 30px; display: inline-block;
        border: 2px solid var(--border-dark); padding: 8px 16px; background: var(--surface-color);
        box-shadow: 4px 4px 0 var(--border-dark);
        opacity: 0; animation: fadeUp 1s forwards; animation-delay: 0.2s;
    }
    .contact-title-wrapper { overflow: hidden; margin-bottom: 20px; }
    .contact-title {
        font-family: var(--font-heading); font-size: clamp(60px, 15vw, 180px); font-weight: 900;
        line-height: 0.85; letter-spacing: -0.04em; color: var(--text-main); margin: 0;
        text-transform: uppercase; cursor: crosshair;
        transform: translateY(100%); animation: slideUp 1s cubic-bezier(0.16, 1, 0.3, 1) forwards; animation-delay: 0.3s;
        transition: 0.5s;
    }
    .contact-title:hover { color: transparent; -webkit-text-stroke: 2px var(--border-dark); text-shadow: 10px 10px 0px rgba(0,0,0,0.05); }
    .contact-title .accent { color: var(--accent-color); -webkit-text-stroke: 0; }
    .contact-subtitle {
        font-family: var(--font-body); font-size: clamp(16px, 2vw, 22px); color: var(--text-muted);
        line-height: 1.6; max-width: 600px; margin: 30px auto 0;
        opacity: 0; animation: fadeUp 1s forwards; animation-delay: 0.5s;
    }

    /* MARQUEE */
    .marquee-container { width: 100%; overflow: hidden; background: var(--text-main); color: var(--surface-color); padding: 20px 0; border-bottom: 2px solid var(--border-dark); }
    .marquee-content { display: flex; white-space: nowrap; animation: marquee 20s linear infinite; font-family: var(--font-body); font-weight: 700; text-transform: uppercase; font-size: 16px; letter-spacing: 2px; }
    .marquee-content span { margin: 0 40px; display: flex; align-items: center; }
    .marquee-content span.dot { font-size: 10px; color: var(--accent-color); }

    /* FORM */
    .contact-section { padding: 40px 4% 70px; background: var(--surface-color); }
    @media (min-width: 768px) { .contact-section { padding: 80px 5% 100px; } }
    .contact-inner { max-width: 760px; margin: 0 auto; }
    .list-meta {
        display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;
        padding-bottom: 20px; margin-bottom: 30px; border-bottom: 2px solid var(--border-dark);
        font-family: var(--font-body); font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 2px;
    }
    .list-meta b { background: var(--border-dark); color: var(--surface-color); padding: 8px 16px; font-weight: 700; }

    .contact-form {
        border: 2px solid var(--border-dark); background: var(--surface-color);
        box-shadow: 6px 6px 0 var(--border-dark); padding: 24px;
    }
    @media (min-width: 768px) { .contact-form { padding: 40px; box-shadow: 10px 10px 0 var(--border-dark); } }

    .cf-field { margin-bottom: 24px; }
    .cf-field label {
        display: block; margin-bottom: 10px; font-family: var(--font-body); font-size: 12px; font-weight: 700;
        text-transform: uppercase; letter-spacing: 2px; color: var(--text-main);
    }
    .cf-in {
        width: 100%; box-sizing: border-box; padding: 14px 16px; border-radius: 0;
        border: 2px solid var(--border-dark); background: var(--surface-color); color: var(--text-main);
        font-family: var(--font-body); font-size: 16px; outline: none; transition: 0.25s ease; -webkit-appearance: none; appearance: none;
    }
    .cf-in::placeholder { color: #9a9a9a; }
    .cf-in:focus { transform: translate(-3px, -3px); box-shadow: 6px 6px 0 var(--accent-color); }
    textarea.cf-in { min-height: 170px; resize: vertical; line-height: 1.6; }
    .cf-count { text-align: right; margin-top: 8px; font-family: var(--font-body); font-size: 12px; color: var(--text-muted); }

    .cf-cap { display: flex; gap: 12px; align-items: stretch; flex-wrap: wrap; margin-bottom: 14px; }
    .cf-cap img {
        height: 58px; width: auto; display: block; border: 2px solid var(--border-dark);
        box-shadow: 3px 3px 0 var(--border-dark); background: #f4f0ec;
    }
    .cf-refresh {
        padding: 0 18px; min-height: 48px; cursor: pointer; border: 2px solid var(--border-dark);
        background: var(--surface-color); color: var(--text-main);
        font-family: var(--font-body); font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 1px; transition: 0.3s ease;
    }
    .cf-refresh:hover { background: var(--text-main); color: var(--surface-color); box-shadow: 4px 4px 0 var(--accent-color); transform: translate(-2px, -2px); }
    .cf-capin { text-transform: uppercase; letter-spacing: 0.4em; text-align: center; font-weight: 700; }

    .cf-btn {
        display: flex; align-items: center; justify-content: center; gap: 14px; width: 100%;
        padding: 18px 24px; cursor: pointer; border: 2px solid var(--border-dark);
        background: var(--text-main); color: var(--surface-color);
        font-family: var(--font-body); font-size: 14px; font-weight: 700; text-transform: uppercase; letter-spacing: 2px; transition: 0.3s ease;
    }
    .cf-btn span { display: inline-block; transition: transform 0.3s ease; }
    .cf-btn:hover { background: var(--accent-color); color: var(--surface-color); box-shadow: 6px 6px 0 var(--border-dark); transform: translate(-3px, -3px); }
    .cf-btn:hover span { transform: translateX(6px); }
    .cf-btn:disabled { opacity: 0.5; cursor: wait; transform: none; box-shadow: none; }
    .cf-note { margin: 18px 0 0; text-align: center; font-family: var(--font-body); font-size: 11px; text-transform: uppercase; letter-spacing: 1px; color: var(--text-muted); line-height: 1.6; }

    .cf-hp { position: absolute !important; left: -9999px; width: 1px; height: 1px; overflow: hidden; }

    /* TOAST */
    .cf-toast {
        position: fixed; left: 50%; bottom: 30px; transform: translate(-50%, 20px); z-index: 10000;
        max-width: calc(100% - 32px); padding: 16px 22px; border: 2px solid var(--border-dark);
        box-shadow: 5px 5px 0 var(--border-dark); font-family: var(--font-body); font-size: 13px; font-weight: 700;
        text-transform: uppercase; letter-spacing: 1px; opacity: 0; pointer-events: none; transition: 0.35s ease;
    }
    .cf-toast.show { opacity: 1; transform: translate(-50%, 0); }
    .cf-toast.ok  { background: var(--surface-color); color: var(--text-main); }
    .cf-toast.err { background: var(--accent-color); color: #fff; }

</style>

<main>
    <!-- HERO SECTION -->
    <section class="contact-hero">
        <div class="hero-bg-pattern"></div>
        <div class="contact-hero-content">
            <div class="contact-label">Get in Touch</div>
            <div class="contact-title-wrapper">
                <h1 class="contact-title">Say Hi<span class="accent">!</span></h1>
            </div>
            <p class="contact-subtitle">Punya pertanyaan, ide kolaborasi, atau sekadar ingin menyapa? Tulis pesanmu di bawah.</p>
        </div>
    </section>

    <!-- MARQUEE RUNNING TEXT -->
    <div class="marquee-container">
        <div class="marquee-content">
            <span>Say Hello</span> <span class="dot">✦</span>
            <span>Collab</span> <span class="dot">✦</span>
            <span>Feedback</span> <span class="dot">✦</span>
            <span>Questions</span> <span class="dot">✦</span>
            <span>Contact</span> <span class="dot">✦</span>
            <span>Say Hello</span> <span class="dot">✦</span>
            <span>Collab</span> <span class="dot">✦</span>
            <span>Feedback</span> <span class="dot">✦</span>
            <span>Questions</span> <span class="dot">✦</span>
            <span>Contact</span> <span class="dot">✦</span>
        </div>
    </div>

    <!-- FORM -->
    <section class="contact-section">
        <div class="contact-inner">
            <div class="list-meta"><b>Kirim Pesan</b></div>

            <form id="cfForm" class="contact-form" method="post" novalidate>
                <div class="cf-field">
                    <label for="cfName">Nama</label>
                    <input class="cf-in" id="cfName" name="name" type="text" maxlength="80" autocomplete="name" placeholder="Nama kamu">
                </div>
                <div class="cf-field">
                    <label for="cfEmail">Email</label>
                    <input class="cf-in" id="cfEmail" name="email" type="email" maxlength="120" autocomplete="email" inputmode="email" placeholder="email@kamu.com">
                </div>
                <div class="cf-field">
                    <label for="cfMsg">Pesan</label>
                    <textarea class="cf-in" id="cfMsg" name="message" maxlength="3000" placeholder="Tulis pesanmu di sini..."></textarea>
                    <div class="cf-count"><span id="cfCount">0</span>/3000</div>
                </div>

                <div class="cf-hp" aria-hidden="true">
                    <input type="checkbox" name="botcheck" tabindex="-1" autocomplete="off">
                </div>

                <button class="cf-btn" type="submit"><b>Kirim Pesan</b> <span>&rarr;</span></button>
                <p class="cf-note">Dilindungi anti-spam, bebas spam.</p>
            </form>
        </div>
    </section>
</main>

<div class="cf-toast" id="cfToast" role="status" aria-live="polite"></div>

<script>
(function () {
    var f = document.getElementById('cfForm');
    if (!f) return;
    var btn = f.querySelector('.cf-btn'), btnLabel = btn.querySelector('b');
    var msgEl = f.elements.message, countEl = document.getElementById('cfCount');
    var toastEl = document.getElementById('cfToast'), tTimer, t0 = Date.now();

    function toast(msg, type) {
        toastEl.textContent = msg;
        toastEl.className = 'cf-toast ' + type + ' show';
        clearTimeout(tTimer);
        tTimer = setTimeout(function () { toastEl.className = 'cf-toast ' + type; }, 4500);
    }
    msgEl.addEventListener('input', function () { countEl.textContent = msgEl.value.length; });

    f.addEventListener('submit', function (e) {
        e.preventDefault();
        if (f.elements.name.value.trim().length < 2) return toast('Isi nama dulu ya', 'err');
        if (!/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(f.elements.email.value.trim())) return toast('Format email belum benar', 'err');
        if (msgEl.value.trim().length < 10) return toast('Pesan minimal 10 karakter', 'err');
        if (/https?:\/\/|www\./i.test(f.elements.name.value)) return toast('Nama nggak boleh berisi tautan', 'err');
        if ((msgEl.value.match(/https?:\/\/|www\./gi) || []).length > 2) return toast('Pesan mengandung terlalu banyak tautan', 'err');
        if (Date.now() - t0 < 4000) return toast('Terlalu cepat. Tunggu sebentar lalu kirim lagi.', 'err');
        if (f.elements.botcheck.checked) return toast('Pesan terkirim. Terima kasih!', 'ok');

        btn.disabled = true; btnLabel.textContent = 'Mengirim...';
        fetch('?send=1', {
            method: 'POST', body: new FormData(f), credentials: 'same-origin', headers: { 'Accept': 'application/json' }
        })
            .then(function (r) { return r.json().catch(function () { return { success: false }; }); })
            .then(function (d) {
                if (d.success) {
                    toast('Pesan terkirim. Terima kasih, nanti gue balas!', 'ok');
                    f.elements.name.value = ''; f.elements.email.value = ''; msgEl.value = ''; countEl.textContent = '0';
                    t0 = Date.now();
                } else {
                    toast(d.message || 'Gagal mengirim, coba lagi', 'err');
                }
            })
            .catch(function () { toast('Koneksi bermasalah, coba lagi', 'err'); })
            .then(function () { btn.disabled = false; btnLabel.textContent = 'Kirim Pesan'; });
    });
})();
</script>

<?php include '../includes/footer.php'; ?>