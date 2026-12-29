<?php
/**
 * Halaman Login Terpadu (Unified Login) - BaleBibit
 * Menyatukan login Akun Pembeli (Pelanggan) dan Pengelola (Admin) dalam satu pintu akses
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/config/database.php';

$redirectTarget = $_GET['redirect'] ?? ($_SESSION['redirect_after_login'] ?? 'home');

// Jika Admin sudah login
if (isset($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true) {
    header('Location: admin/index.php');
    exit;
}

// Jika Pelanggan sudah login
$isCustLoggedIn = (isset($_SESSION['id_pelanggan']) && !empty($_SESSION['id_pelanggan'])) 
               || (isset($_SESSION['customer_id']) && !empty($_SESSION['customer_id']));
if ($isCustLoggedIn) {
    // Arahkan ke Beranda utama (tidak langsung ke formulir)
    if ($redirectTarget === 'order' || $redirectTarget === 'home' || empty($redirectTarget)) {
        header('Location: index.php');
    } elseif ($redirectTarget === 'checkout') {
        header('Location: checkout.php');
    } else {
        header('Location: customer/dashboard.php');
    }
    exit;
}

$error = '';
$success = '';
$noticeMsg = trim($_GET['msg'] ?? '');
if (isset($_GET['logout'])) {
    $success = 'Anda telah berhasil keluar (logout).';
}

$username = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if (empty($username) || empty($password)) {
        $error = 'Silakan isi username dan password Anda.';
    } else {
        $db = getDBConnection();
        if (!$db) {
            $error = 'Koneksi database bermasalah. Silakan coba beberapa saat lagi.';
        } else {
            // 1. Cek apakah akun terdaftar sebagai Admin
            $loginAdminSuccess = false;
            $adminUser = $username;
            $adminName = 'Administrator';

            try {
                $stmtA = $db->prepare("SELECT * FROM admin WHERE username = :username LIMIT 1");
                $stmtA->execute([':username' => $username]);
                $admin = $stmtA->fetch(PDO::FETCH_ASSOC);

                if ($admin && password_verify($password, $admin['password'])) {
                    $loginAdminSuccess = true;
                    $adminUser = $admin['username'];
                    $adminName = $admin['name'] ?? 'Administrator';
                }
            } catch (PDOException $e) {
                error_log("Admin unified login error: " . $e->getMessage());
            }

            // Fallback credential default jika diperlukan
            if (!$loginAdminSuccess && $username === 'admin' && $password === 'admin123') {
                $loginAdminSuccess = true;
                $adminUser = 'admin';
                $adminName = 'Administrator BaleBibit';
            }

            if ($loginAdminSuccess) {
                $_SESSION['admin_logged_in'] = true;
                $_SESSION['admin_user'] = $adminUser;
                $_SESSION['admin_name'] = $adminName;
                header('Location: admin/index.php');
                exit;
            }

            // 2. Cek apakah akun terdaftar sebagai Pelanggan
            $loginCustSuccess = false;
            $uCustomer = strtolower($username);

            try {
                $stmtC = $db->prepare("SELECT * FROM pelanggan WHERE username = :username LIMIT 1");
                $stmtC->execute([':username' => $uCustomer]);
                $pelanggan = $stmtC->fetch(PDO::FETCH_ASSOC);

                if ($pelanggan && password_verify($password, $pelanggan['password'])) {
                    $loginCustSuccess = true;

                    $_SESSION['id_pelanggan'] = (int) $pelanggan['id_pelanggan'];
                    $_SESSION['username'] = $pelanggan['username'];
                    $_SESSION['pelanggan_logged_in'] = true;

                    // Kompatibilitas sesi sistem
                    $_SESSION['customer_id'] = (int) $pelanggan['id_pelanggan'];
                    $_SESSION['customer_name'] = !empty($pelanggan['nama_lengkap']) ? $pelanggan['nama_lengkap'] : $pelanggan['username'];
                    $_SESSION['customer_username'] = $pelanggan['username'];
                    $_SESSION['customer_email'] = $pelanggan['email'] ?? '';
                    $_SESSION['customer_phone'] = $pelanggan['nomor_whatsapp'] ?? '';
                    $_SESSION['customer_avatar'] = $pelanggan['foto_profil'] ?? null;

                    // Arahkan ke Beranda utama setelah login
                    if ($redirectTarget === 'order' || $redirectTarget === 'home' || empty($redirectTarget)) {
                        header('Location: index.php');
                    } elseif ($redirectTarget === 'checkout') {
                        header('Location: checkout.php');
                    } elseif (!empty($_SESSION['redirect_after_login'])) {
                        $target = $_SESSION['redirect_after_login'];
                        unset($_SESSION['redirect_after_login']);
                        $target = str_replace(['#order', '#formulir'], '', $target);
                        header("Location: {$target}");
                    } else {
                        header('Location: index.php');
                    }
                    exit;
                }
            } catch (PDOException $e) {
                $error = 'Terjadi kesalahan sistem saat proses login: ' . $e->getMessage();
            }

            if (!$loginCustSuccess && empty($error)) {
                $error = 'Username atau password yang Anda masukkan salah. Silakan periksa kembali.';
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
    <title>Masuk ke BaleBibit - Portal Akun & Admin</title>
    <link rel="icon" type="image/png" href="assets/images/LOGO BIBIT NEW.png">
    
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- Bootstrap 5 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    
    <style>
        :root {
            --bb-primary: #27ae60;
            --bb-primary-dark: #1e8449;
            --bb-lime: #b8c91a;
            --bb-emerald: #17a558;
        }
        * {
            box-sizing: border-box;
        }
        body {
            font-family: 'Outfit', sans-serif;
            background: linear-gradient(rgba(10, 35, 18, 0.45), rgba(10, 35, 18, 0.65)), url('assets/images/dashboard-login-bg.jpg') no-repeat center center fixed;
            background-size: cover;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 30px 15px;
            margin: 0;
        }
        .glass-login-card {
            position: relative;
            width: 100%;
            max-width: 420px;
            padding: 38px 32px 26px;
            border-radius: 22px;
            background: linear-gradient(155deg, rgba(255, 255, 255, 0.16) 0%, rgba(28, 38, 28, 0.36) 45%, rgba(15, 24, 16, 0.52) 100%);
            backdrop-filter: blur(18px) saturate(135%);
            -webkit-backdrop-filter: blur(18px) saturate(135%);
            border: 1.5px solid rgba(255, 255, 255, 0.45);
            box-shadow: 0 25px 50px rgba(0, 0, 0, 0.42), inset 0 1px 1px rgba(255, 255, 255, 0.35);
            color: #ffffff;
            animation: fadeIn 0.45s ease-out;
        }
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(16px) scale(0.98); }
            to { opacity: 1; transform: translateY(0) scale(1); }
        }
        .login-top-row {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 12px;
            margin-bottom: 6px;
        }
        .login-title {
            font-size: 2.15rem;
            font-weight: 700;
            color: #ffffff;
            line-height: 1.1;
            margin: 0;
            letter-spacing: -0.02em;
        }
        .brand-logo-link {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 44px;
            height: 44px;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.14);
            border: 1px solid rgba(255, 255, 255, 0.35);
            padding: 3px;
            flex-shrink: 0;
            transition: transform 0.2s ease, background 0.2s ease;
        }
        .brand-logo-link:hover {
            transform: scale(1.06);
            background: rgba(255, 255, 255, 0.24);
        }
        .brand-logo-link img {
            width: 100%;
            height: 100%;
            object-fit: contain;
            border-radius: 50%;
        }
        .login-subtitle {
            font-size: 0.9rem;
            color: rgba(255, 255, 255, 0.86);
            font-weight: 400;
            margin-bottom: 24px;
            line-height: 1.4;
        }
        .glass-input-wrap {
            position: relative;
            margin-bottom: 16px;
        }
        .glass-input {
            width: 100%;
            height: 52px;
            padding: 0 48px 0 18px;
            border-radius: 12px;
            border: 1.3px solid rgba(255, 255, 255, 0.52);
            background: rgba(255, 255, 255, 0.06);
            color: #ffffff;
            font-family: 'Outfit', sans-serif;
            font-size: 0.95rem;
            font-weight: 400;
            outline: none;
            cursor: text;
            transition: border-color 0.2s ease, background-color 0.2s ease, box-shadow 0.2s ease;
        }
        .glass-input::placeholder {
            color: rgba(255, 255, 255, 0.72);
        }
        .glass-input:focus {
            border-color: rgba(255, 255, 255, 0.92);
            background: rgba(255, 255, 255, 0.12);
            box-shadow: 0 0 0 3px rgba(154, 205, 50, 0.22);
        }
        /* Mencegah warna autofill browser merusak tampilan kaca transparan */
        .glass-input:-webkit-autofill,
        .glass-input:-webkit-autofill:hover,
        .glass-input:-webkit-autofill:focus,
        .glass-input:-webkit-autofill:active {
            -webkit-text-fill-color: #ffffff !important;
            caret-color: #ffffff;
            transition: background-color 9999s ease-in-out 0s;
        }
        .glass-input-icon {
            position: absolute;
            right: 16px;
            top: 50%;
            transform: translateY(-50%);
            color: rgba(255, 255, 255, 0.8);
            font-size: 1.05rem;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            pointer-events: none;
        }
        .glass-input-icon.toggle-password {
            pointer-events: auto;
            cursor: pointer;
            background: transparent;
            border: none;
            padding: 4px;
            transition: color 0.2s ease, transform 0.15s ease;
        }
        .glass-input-icon.toggle-password:hover {
            color: #ffffff;
            transform: translateY(-50%) scale(1.08);
        }
        .login-options-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            margin: 4px 0 22px;
            font-size: 0.86rem;
        }
        .remember-label {
            display: inline-flex;
            align-items: center;
            gap: 9px;
            cursor: pointer;
            user-select: none;
            color: rgba(255, 255, 255, 0.9);
            margin: 0;
        }
        .remember-checkbox {
            appearance: none;
            -webkit-appearance: none;
            width: 18px;
            height: 18px;
            border-radius: 5px;
            border: 1.4px solid rgba(255, 255, 255, 0.6);
            background: rgba(255, 255, 255, 0.1);
            cursor: pointer;
            position: relative;
            transition: all 0.2s ease;
            flex-shrink: 0;
        }
        .remember-checkbox:checked {
            border-color: transparent;
            background: linear-gradient(135deg, #98c922 0%, #1ea857 100%);
        }
        .remember-checkbox:checked::after {
            content: '';
            position: absolute;
            left: 5px;
            top: 2px;
            width: 5px;
            height: 10px;
            border: solid #ffffff;
            border-width: 0 2.2px 2.2px 0;
            transform: rotate(45deg);
        }
        .forgot-link {
            color: rgba(255, 255, 255, 0.85);
            text-decoration: none;
            font-size: 0.84rem;
            transition: color 0.2s ease;
        }
        .forgot-link:hover {
            color: #d7f57a;
            text-decoration: underline;
        }
        .btn-submit-login {
            width: 100%;
            height: 52px;
            border: none;
            border-radius: 12px;
            background: linear-gradient(90deg, #b8c91a 0%, #58b83d 52%, #17a558 100%);
            color: #ffffff;
            font-family: 'Outfit', sans-serif;
            font-weight: 700;
            font-size: 1.05rem;
            letter-spacing: 0.01em;
            cursor: pointer;
            box-shadow: 0 8px 22px rgba(23, 165, 88, 0.34);
            transition: transform 0.2s ease, box-shadow 0.2s ease, filter 0.2s ease;
        }
        .btn-submit-login:hover {
            color: #ffffff;
            filter: brightness(1.06);
            transform: translateY(-1.5px);
            box-shadow: 0 12px 26px rgba(23, 165, 88, 0.46);
        }
        .btn-submit-login:active {
            transform: translateY(0);
        }
        .signup-prompt {
            text-align: center;
            margin-top: 16px;
            font-size: 0.86rem;
            color: rgba(255, 255, 255, 0.86);
        }
        .signup-prompt a {
            color: #ffffff;
            font-weight: 700;
            text-decoration: none;
            margin-left: 4px;
            transition: color 0.2s ease;
        }
        .signup-prompt a:hover {
            color: #d7f57a;
            text-decoration: underline;
        }
        .card-bottom-footer {
            text-align: center;
            margin-top: 26px;
            padding-top: 14px;
            border-top: 1px solid rgba(255, 255, 255, 0.14);
        }
        .back-home-link {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            color: rgba(255, 255, 255, 0.8);
            font-size: 0.84rem;
            text-decoration: none;
            transition: color 0.2s ease;
        }
        .back-home-link:hover {
            color: #ffffff;
        }
        .glass-alert {
            border-radius: 12px;
            padding: 10px 14px;
            margin-bottom: 16px;
            font-size: 0.84rem;
            display: flex;
            align-items: center;
            gap: 10px;
            line-height: 1.4;
            backdrop-filter: blur(8px);
        }
        .glass-alert-danger {
            background: rgba(220, 53, 69, 0.28);
            border: 1px solid rgba(255, 130, 142, 0.55);
            color: #ffe6e9;
        }
        .glass-alert-success {
            background: rgba(39, 174, 96, 0.3);
            border: 1px solid rgba(130, 238, 174, 0.55);
            color: #e9fff2;
        }
        .glass-alert-warning {
            background: rgba(243, 156, 18, 0.28);
            border: 1px solid rgba(255, 214, 128, 0.55);
            color: #fff6e0;
        }
        .glass-alert-info {
            background: rgba(52, 152, 219, 0.28);
            border: 1px solid rgba(145, 210, 255, 0.55);
            color: #e8f6ff;
        }
        @media (max-width: 440px) {
            .glass-login-card {
                padding: 32px 22px 22px;
            }
            .login-title {
                font-size: 1.9rem;
            }
        }
    </style>
</head>
<body>

<div class="glass-login-card">
    <!-- Header Title & Logo -->
    <div class="login-top-row">
        <h1 class="login-title">Login</h1>
        <a href="index.php" class="brand-logo-link" title="BaleBibit Home">
            <img src="assets/images/LOGO BIBIT NEW.png" alt="Logo BaleBibit">
        </a>
    </div>
    <p class="login-subtitle">
        Selamat datang kembali, silakan login ke akun Anda
    </p>

    <!-- Notifikasi Pesan -->
    <?php if (!empty($_SESSION['auth_notice'])): 
        $authNotice = $_SESSION['auth_notice'];
        unset($_SESSION['auth_notice']);
        $nType = htmlspecialchars($authNotice['type'] ?? 'info');
        $nTitle = htmlspecialchars($authNotice['title'] ?? 'Pemberitahuan');
        $nMsg = $authNotice['message'] ?? '';
        $nIcon = ($nType === 'warning') ? 'fa-exclamation-triangle' : 'fa-info-circle';
        $alertVariant = in_array($nType, ['danger', 'success', 'warning', 'info'], true) ? $nType : 'info';
    ?>
        <div class="glass-alert glass-alert-<?= $alertVariant ?>">
            <i class="fas <?= $nIcon ?> fs-6"></i>
            <div>
                <strong><?= $nTitle ?>:</strong> <?= $nMsg ?>
            </div>
        </div>
    <?php endif; ?>

    <?php if (!empty($noticeMsg)): ?>
        <div class="glass-alert glass-alert-warning">
            <i class="fas fa-info-circle fs-6"></i>
            <div><?= htmlspecialchars($noticeMsg) ?></div>
        </div>
    <?php endif; ?>

    <?php if (!empty($success)): ?>
        <div class="glass-alert glass-alert-success">
            <i class="fas fa-check-circle fs-6"></i>
            <div><?= htmlspecialchars($success) ?></div>
        </div>
    <?php endif; ?>

    <?php if (!empty($error)): ?>
        <div class="glass-alert glass-alert-danger">
            <i class="fas fa-exclamation-triangle fs-6"></i>
            <div><?= $error ?></div>
        </div>
    <?php endif; ?>

    <!-- Formulir Login Terpadu -->
    <form method="POST" action="login.php?redirect=<?= urlencode($redirectTarget) ?>" id="unifiedLoginForm" autocomplete="off">
        <!-- Field Username -->
        <div class="glass-input-wrap">
            <input type="text" class="glass-input" id="username" name="username" 
                   placeholder="Masukkan Username"
                   value="<?= htmlspecialchars($username) ?>"
                   autocomplete="off" readonly
                   onpointerdown="this.removeAttribute('readonly')"
                   onfocus="this.removeAttribute('readonly')" required>
            <span class="glass-input-icon" aria-hidden="true">
                <i class="far fa-user"></i>
            </span>
        </div>

        <!-- Field Password -->
        <div class="glass-input-wrap">
            <input type="password" class="glass-input" id="password" name="password" 
                   placeholder="Masukkan Password"
                   autocomplete="new-password" readonly
                   onpointerdown="this.removeAttribute('readonly')"
                   onfocus="this.removeAttribute('readonly')" required>
            <button type="button" class="glass-input-icon toggle-password" onclick="togglePasswordVisibility()" title="Lihat Password" aria-label="Lihat atau sembunyikan password">
                <i class="far fa-eye-slash" id="toggleIcon"></i>
            </button>
        </div>

        <!-- Opsi Ingat Saya & Lupa Password -->
        <div class="login-options-row">
            <label class="remember-label" for="rememberMe">
                <input type="checkbox" class="remember-checkbox" id="rememberMe" checked>
                <span>Remember me</span>
            </label>
            <a href="https://wa.me/6285955347125?text=Halo%20Admin%20BaleBibit,%20saya%20lupa%20password%20akun%20saya" target="_blank" class="forgot-link">
                Lupa password?
            </a>
        </div>

        <!-- Tombol Submit -->
        <button type="submit" class="btn-submit-login" id="submitBtn">
            Login
        </button>
    </form>

    <!-- Link Registrasi -->
    <div class="signup-prompt">
        Belum punya akun?
        <a href="customer/register.php?redirect=<?= urlencode($redirectTarget) ?>">Daftar</a>
    </div>

    <!-- Tombol Kembali ke Beranda -->
    <div class="card-bottom-footer">
        <a href="index.php" class="back-home-link">
            <i class="fas fa-arrow-left"></i> Kembali ke Beranda Toko
        </a>
    </div>
</div>

<script>
    function togglePasswordVisibility() {
        const pwdInput = document.getElementById('password');
        const icon = document.getElementById('toggleIcon');
        if (pwdInput.type === 'password') {
            pwdInput.type = 'text';
            icon.classList.remove('fa-eye-slash');
            icon.classList.add('fa-eye');
        } else {
            pwdInput.type = 'password';
            icon.classList.remove('fa-eye');
            icon.classList.add('fa-eye-slash');
        }
    }

    // Bersihkan penyimpanan username lama agar placeholder selalu tampil saat halaman dibuka
    (function () {
        try {
            localStorage.removeItem('balebibit_remember_username');
        } catch (e) {}
    })();
</script>

</body>
</html>
