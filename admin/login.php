<?php
require_once '../config/database.php';
require_once '../includes/functions.php';

// Jika sudah login, tendang ke index dashboard
require_logout();

$error = '';

// Halaman login jangan masuk mesin pencari
header('X-Robots-Tag: noindex, nofollow');

// Hash palsu (cost sama dengan hash asli) supaya waktu respons sama, baik username ada maupun tidak
const LOGIN_DUMMY_HASH = '$2y$10$GlcGR3xGzrV.kIdoTgvjCObvt2jVllFdQDH85zUWWgBugG8ku0rVK';

// Proses form login
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // Validasi CSRF Token
    if (!isset($_POST['csrf_token']) || !verify_csrf_token($_POST['csrf_token'])) {
        $error = "Sesi tidak valid, silakan muat ulang halaman.";
    } else {
        // Pastikan input string biasa (bukan array), username cukup di-trim karena query sudah prepared statement
        $username = (isset($_POST['username']) && is_string($_POST['username'])) ? trim($_POST['username']) : '';
        $password = (isset($_POST['password']) && is_string($_POST['password'])) ? $_POST['password'] : ''; // jangan disanitize

        if ($username === '' || $password === '') {
            $error = "Username dan Password wajib diisi.";
        } elseif (login_is_blocked($pdo, $username)) {
            $error = "Terlalu banyak percobaan gagal. Coba lagi sekitar 15 menit lagi.";
        } else {
            // Gunakan Prepared Statement untuk mencegah SQL Injection
            $stmt = $pdo->prepare("SELECT id, username, password FROM users WHERE username = :username LIMIT 1");
            $stmt->execute(['username' => $username]);
            $user = $stmt->fetch();

            // Selalu jalankan password_verify (hash palsu kalau user tidak ada) agar tidak bisa menebak username lewat selisih waktu
            $ok = password_verify($password, $user ? $user['password'] : LOGIN_DUMMY_HASH);

            if ($user && $ok) {
                login_clear_failures($pdo, $username);
                session_regenerate_id(true); // Mencegah Session Fixation
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['username'] = $user['username'];

                header("Location: index.php");
                exit;
            } else {
                login_record_failure($pdo, $username);
                $error = "Username atau password salah.";
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Workspace Access - Frihantara</title>
    <style>
        /* ==========================================================================
           NEO-BRUTALIST LOGIN EXPERIENCE
           ========================================================================== */
        :root {
            --font-heading: 'Helvetica Neue', Helvetica, Arial, sans-serif;
            --font-body: monospace;
            --bg-color: #ffffff;
            --surface-color: #ffffff;
            --text-main: #111111;
            --text-muted: #666666;
            --border-color: #e5e5e5;
            --border-dark: #111111;
            --accent-color: #ff3300;
        }

        body { 
            font-family: var(--font-heading); 
            background: var(--bg-color); 
            color: var(--text-main); 
            display: flex; 
            justify-content: center; 
            align-items: center; 
            min-height: 100vh; 
            margin: 0; 
            padding: 20px; 
            box-sizing: border-box;
            position: relative;
            overflow: hidden;
        }

        /* Subtle Dot Background for Depth */
        .bg-pattern {
            position: absolute;
            top: 0; left: 0; width: 100%; height: 100%;
            background-image: radial-gradient(var(--border-color) 1.5px, transparent 1.5px);
            background-size: 30px 30px;
            opacity: 0.8;
            z-index: 0;
            pointer-events: none;
        }

        /* Brutalist Card */
        .login-box { 
            background: var(--surface-color); 
            padding: 50px 40px; 
            border: 2px solid var(--border-dark); 
            width: 100%; 
            max-width: 420px; 
            box-shadow: 12px 12px 0 var(--border-dark); 
            position: relative;
            z-index: 1;
            animation: fadeUp 0.6s cubic-bezier(0.16, 1, 0.3, 1) forwards;
        }

        @keyframes fadeUp {
            from { opacity: 0; transform: translateY(40px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .login-header {
            margin-bottom: 40px;
            border-bottom: 2px solid var(--border-dark);
            padding-bottom: 20px;
        }

        .login-header h2 { 
            font-size: 42px; 
            margin: 0 0 5px 0; 
            font-weight: 900; 
            letter-spacing: -2px; 
            text-transform: uppercase;
        }

        .login-header h2 .accent {
            color: var(--accent-color);
        }

        .login-header p { 
            font-family: var(--font-body);
            color: var(--text-muted); 
            font-size: 12px; 
            text-transform: uppercase; 
            letter-spacing: 3px; 
            margin: 0; 
            font-weight: 700; 
        }

        /* Form & Inputs */
        .form-group { margin-bottom: 25px; position: relative; }
        
        .form-group label { 
            display: block; 
            font-family: var(--font-body);
            font-size: 13px; 
            font-weight: 700; 
            text-transform: uppercase; 
            margin-bottom: 10px; 
            color: var(--text-main); 
            letter-spacing: 1px; 
        }

        .input-wrapper {
            position: relative;
        }

        .form-control { 
            width: 100%; 
            padding: 15px; 
            border: 2px solid var(--border-dark); 
            background: var(--bg-color); 
            font-family: var(--font-body); 
            font-size: 16px; 
            font-weight: 600;
            color: var(--text-main);
            box-sizing: border-box; 
            transition: all 0.3s ease; 
            border-radius: 0; 
        }
        
        .form-control:focus { 
            outline: none; 
            background: var(--surface-color); 
            transform: translate(-3px, -3px);
            box-shadow: 6px 6px 0 var(--accent-color);
        }

        /* Eye Icon Button */
        .toggle-password {
            position: absolute;
            right: 15px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            cursor: pointer;
            padding: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--text-main);
            transition: color 0.2s;
        }

        .toggle-password:hover {
            color: var(--accent-color);
        }

        .toggle-password svg {
            width: 20px;
            height: 20px;
            stroke-width: 2;
            stroke: currentColor;
            fill: none;
            stroke-linecap: round;
            stroke-linejoin: round;
        }

        /* Brutalist Button */
        .btn-login { 
            width: 100%; 
            padding: 16px; 
            background: var(--text-main); 
            color: var(--surface-color); 
            border: 2px solid var(--border-dark); 
            font-family: var(--font-body); 
            font-weight: 700; 
            font-size: 15px; 
            text-transform: uppercase;
            cursor: pointer; 
            transition: all 0.3s ease; 
            letter-spacing: 2px;
            margin-top: 10px;
        }

        .btn-login:hover { 
            background: var(--accent-color); 
            transform: translate(-4px, -4px);
            box-shadow: 8px 8px 0 var(--border-dark);
        }

        .btn-login:active {
            transform: translate(2px, 2px);
            box-shadow: 2px 2px 0 var(--border-dark);
        }

        /* Brutalist Alert */
        .alert { 
            padding: 15px; 
            margin-bottom: 25px; 
            font-family: var(--font-body);
            font-size: 13px; 
            font-weight: 700; 
            text-transform: uppercase;
            border: 2px solid var(--border-dark); 
            background: #fff0f0; 
            color: var(--accent-color);
            box-shadow: 4px 4px 0 var(--accent-color);
        }

        /* Back to Website Link */
        .back-link {
            display: inline-block;
            margin-top: 30px;
            font-family: var(--font-body);
            font-size: 12px;
            font-weight: 700;
            text-transform: uppercase;
            color: var(--text-muted);
            text-decoration: none;
            letter-spacing: 2px;
            transition: color 0.2s;
            text-align: center;
            width: 100%;
        }

        .back-link:hover {
            color: var(--accent-color);
        }

        .back-link span {
            display: inline-block;
            transition: transform 0.2s;
        }

        .back-link:hover span {
            transform: translateX(-5px);
        }
    </style>
</head>
<body>

    <div class="bg-pattern"></div>

    <div class="login-box">
        <div class="login-header">
            <h2>Frihantara<span class="accent">.</span></h2>
            <p>Workspace Access</p>
        </div>

        <?php if($error): ?>
            <div class="alert">
                <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="login.php">
            <input type="hidden" name="csrf_token" value="<?= generate_csrf_token(); ?>">
            
            <div class="form-group">
                <label for="username">Username</label>
                <div class="input-wrapper">
                    <input type="text" name="username" id="username" class="form-control" autocomplete="off" required placeholder="Enter username">
                </div>
            </div>
            
            <div class="form-group">
                <label for="password">Password</label>
                <div class="input-wrapper">
                    <input type="password" name="password" id="password" class="form-control" required placeholder="Enter password">
                    <button type="button" class="toggle-password" id="togglePassword" aria-label="Toggle Password">
                        <!-- Eye Icon SVG (Open) -->
                        <svg id="eyeIcon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24">
                            <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                            <circle cx="12" cy="12" r="3"></circle>
                        </svg>
                    </button>
                </div>
            </div>
            
            <button type="submit" class="btn-login">Sign In &rarr;</button>
        </form>

        <a href="../" class="back-link">
            <span>&larr;</span> Back to Website
        </a>
    </div>

    <!-- Script for Show/Hide Password -->
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const togglePassword = document.getElementById('togglePassword');
            const passwordInput = document.getElementById('password');
            const eyeIcon = document.getElementById('eyeIcon');

            // SVG Paths
            const eyeOpen = '<path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle>';
            const eyeClosed = '<path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"></path><line x1="1" y1="1" x2="23" y2="23"></line>';

            togglePassword.addEventListener('click', function () {
                // Toggle the type attribute
                const type = passwordInput.getAttribute('type') === 'password' ? 'text' : 'password';
                passwordInput.setAttribute('type', type);
                
                // Toggle the eye icon
                if (type === 'password') {
                    eyeIcon.innerHTML = eyeOpen;
                } else {
                    eyeIcon.innerHTML = eyeClosed;
                }
            });
        });
    </script>

</body>
</html>