<?php
/**
 * Customer Registration Page - Sistem Akun Pelanggan Sederhana
 * Sesuai Spesifikasi: Hanya menggunakan Username dan Password
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$redirectTarget = $_GET['redirect'] ?? ($_SESSION['redirect_after_login'] ?? 'home');

// Jika sudah login, redirect langsung ke beranda utama
if ((isset($_SESSION['id_pelanggan']) && !empty($_SESSION['id_pelanggan'])) || 
    (isset($_SESSION['customer_id']) && !empty($_SESSION['customer_id']))) {
    if ($redirectTarget === 'order' || $redirectTarget === 'home' || empty($redirectTarget)) {
        header('Location: ../index.php');
    } else {
        header('Location: dashboard.php');
    }
    exit;
}

require_once __DIR__ . '/../config/database.php';

$error = '';
$success = '';
$db = getDBConnection();

$username = '';
$noticeMsg = $_GET['msg'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = strtolower(trim($_POST['username'] ?? ''));
    $password = $_POST['password'] ?? '';
    $konfirmasiPassword = $_POST['konfirmasi_password'] ?? '';

    // Validasi Sesuai Ketentuan
    if (empty($username) || empty($password) || empty($konfirmasiPassword)) {
        $error = 'Seluruh bidang pendaftaran wajib diisi.';
    } elseif (strlen($username) < 3 || !preg_match('/^[a-z0-9_]+$/', $username)) {
        $error = 'Username minimal 3 karakter (hanya boleh huruf kecil, angka, dan garis bawah _).';
    } elseif (strlen($password) < 6) {
        $error = 'Password minimal terdiri dari 6 karakter demi keamanan akun Anda.';
    } elseif ($password !== $konfirmasiPassword) {
        $error = 'Konfirmasi password tidak cocok dengan password yang dimasukkan.';
    } elseif (!$db) {
        $error = 'Koneksi ke database sedang bermasalah. Silakan coba sesaat lagi.';
    } else {
        try {
            // Cek keunikan username di tabel pelanggan
            $stmtCheck = $db->prepare("SELECT id_pelanggan FROM pelanggan WHERE username = :username LIMIT 1");
            $stmtCheck->execute([':username' => $username]);
            $existing = $stmtCheck->fetch(PDO::FETCH_ASSOC);

            if ($existing) {
                $error = 'Username "' . htmlspecialchars($username) . '" sudah digunakan pelanggan lain. Silakan pilih username yang berbeda.';
            } else {
                // Simpan password dengan metode hashing (Syarat 1 & 6)
                $hashedPassword = password_hash($password, PASSWORD_BCRYPT);

                // Insert ke tabel database pelanggan
                $stmtInsert = $db->prepare("
                    INSERT INTO pelanggan (nama_lengkap, username, password, tanggal_daftar)
                    VALUES (:nama, :username, :password, NOW())
                ");
                $stmtInsert->execute([
                    ':nama'     => $username,
                    ':username' => $username,
                    ':password' => $hashedPassword
                ]);

                $newIdPelanggan = (int) $db->lastInsertId();

                // Setelah berhasil mendaftar, pelanggan dapat langsung login (Syarat 1)
                $_SESSION['id_pelanggan'] = $newIdPelanggan;
                $_SESSION['username'] = $username;
                $_SESSION['pelanggan_logged_in'] = true;

                // Variabel sesi
                $_SESSION['customer_id'] = $newIdPelanggan;
                $_SESSION['customer_name'] = $username;
                $_SESSION['customer_username'] = $username;

                // Redirect kembali ke beranda toko setelah pendaftaran berhasil (tidak langsung ke formulir)
                if ($redirectTarget === 'order' || $redirectTarget === 'home' || empty($redirectTarget)) {
                    header('Location: ../index.php');
                } else {
                    $target = $_SESSION['redirect_after_login'] ?? 'dashboard.php';
                    unset($_SESSION['redirect_after_login']);
                    $target = str_replace(['#order', '#formulir'], '', $target);
                    header("Location: {$target}");
                }
                exit;
            }
        } catch (PDOException $e) {
            $error = 'Terjadi kesalahan sistem saat mendaftar: ' . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Daftar Akun Pelanggan - BaleBibit</title>
    <link rel="icon" type="image/png" href="../assets/images/LOGO BIBIT NEW.png">
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        :root {
            --bb-primary: #27ae60;
            --bb-primary-dark: #1e8449;
            --bb-dark: #1b2e23;
        }
        body {
            font-family: 'Outfit', sans-serif;
            background: linear-gradient(rgba(10, 35, 18, 0.40), rgba(10, 35, 18, 0.60)), url('../assets/images/dashboard-login-bg.jpg') no-repeat center center fixed;
            background-size: cover;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 30px 15px;
        }
        .register-card {
            background: #ffffff;
            border-radius: 18px;
            box-shadow: 0 20px 45px rgba(0, 0, 0, 0.3);
            border: 1px solid rgba(255, 255, 255, 0.4);
            max-width: 440px;
            width: 100%;
            padding: 35px 30px;
        }
        .logo-box {
            text-align: center;
            margin-bottom: 25px;
        }
        .logo-box img {
            height: 52px;
            margin-bottom: 8px;
        }
        .logo-box h4 {
            color: var(--bb-primary);
            font-weight: 800;
            margin-bottom: 2px;
        }
        .btn-register {
            background-color: var(--bb-primary);
            border-color: var(--bb-primary);
            color: #ffffff;
            font-weight: 600;
            padding: 12px;
            border-radius: 10px;
            transition: all 0.25s ease;
        }
        .btn-register:hover {
            background-color: var(--bb-primary-dark);
            border-color: var(--bb-primary-dark);
            color: #ffffff;
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(39, 174, 96, 0.3);
        }
    </style>
</head>
<body>

<div class="register-card">
    <div class="logo-box">
        <a href="../index.php">
            <img src="../assets/images/LOGO BIBIT NEW.png" alt="Logo BaleBibit">
        </a>
        <h4>BaleBibit<span style="color: #f39c12;">.</span></h4>
        <p class="text-muted small mb-0">Pendaftaran Akun Pelanggan Sederhana</p>
    </div>

    <?php if (!empty($noticeMsg)): ?>
        <div class="alert alert-warning py-2 px-3 small rounded-3 mb-3 d-flex align-items-center gap-2">
            <i class="fas fa-exclamation-triangle fs-5"></i>
            <div><?= htmlspecialchars($noticeMsg) ?></div>
        </div>
    <?php endif; ?>

    <?php if (!empty($error)): ?>
        <div class="alert alert-danger py-2 px-3 small rounded-3 mb-3 d-flex align-items-center gap-2">
            <i class="fas fa-exclamation-circle fs-5"></i>
            <div><?= $error ?></div>
        </div>
    <?php endif; ?>

    <form method="POST" action="register.php<?= !empty($redirectTarget) ? '?redirect=' . urlencode($redirectTarget) : '' ?>">
        <!-- 1. Input Username -->
        <div class="mb-3">
            <label class="form-label fw-semibold small">Username <span class="text-danger">*</span></label>
            <div class="input-group">
                <span class="input-group-text bg-light border-end-0"><i class="fas fa-user text-muted"></i></span>
                <input type="text" name="username" class="form-control border-start-0" 
                       placeholder="Pilih username unik Anda" value="<?= htmlspecialchars($username) ?>" required autofocus>
            </div>
            <div class="form-text small" style="font-size: 0.75rem;">Hanya huruf kecil, angka, dan garis bawah (_).</div>
        </div>

        <!-- 2. Input Password -->
        <div class="mb-3">
            <label class="form-label fw-semibold small">Password <span class="text-danger">*</span></label>
            <div class="input-group">
                <span class="input-group-text bg-light border-end-0"><i class="fas fa-lock text-muted"></i></span>
                <input type="password" name="password" class="form-control border-start-0" 
                       placeholder="Minimal 6 karakter" required>
            </div>
        </div>

        <!-- 3. Input Konfirmasi Password -->
        <div class="mb-4">
            <label class="form-label fw-semibold small">Konfirmasi Password <span class="text-danger">*</span></label>
            <div class="input-group">
                <span class="input-group-text bg-light border-end-0"><i class="fas fa-check-double text-muted"></i></span>
                <input type="password" name="konfirmasi_password" class="form-control border-start-0" 
                       placeholder="Ulangi password di atas" required>
            </div>
        </div>

        <!-- 4. Tombol Daftar -->
        <button type="submit" class="btn btn-register w-100 mb-3">
            <i class="fas fa-user-plus me-1"></i> Daftar Akun
        </button>

        <div class="text-center small text-muted">
            Sudah memiliki akun? <a href="../login.php?role=customer<?= !empty($redirectTarget) ? '&redirect=' . urlencode($redirectTarget) : '' ?>" class="text-success fw-bold text-decoration-none">Masuk di sini</a>
        </div>
        <div class="text-center small text-muted mt-2">
            <a href="../index.php" class="text-secondary text-decoration-none"><i class="fas fa-arrow-left me-1"></i> Kembali ke Halaman Toko</a>
        </div>
    </form>
</div>

</body>
</html>
