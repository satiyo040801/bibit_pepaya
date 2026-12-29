<?php
/**
 * Customer Profile Management (Syarat C)
 */

require_once __DIR__ . '/auth_check.php';

$pageTitle = 'Profil Saya';
$currentPage = 'profile';

$message = '';
$messageType = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $db) {
    $action = $_POST['action'] ?? 'update_profile';

    if ($action === 'update_profile') {
        $namaLengkap = trim($_POST['nama_lengkap'] ?? '');
        $email = strtolower(trim($_POST['email'] ?? ''));
        $nomorWhatsapp = trim($_POST['nomor_whatsapp'] ?? '');

        if (empty($namaLengkap) || empty($email) || empty($nomorWhatsapp)) {
            $message = 'Nama lengkap, email, dan nomor WhatsApp tidak boleh kosong.';
            $messageType = 'danger';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $message = 'Format alamat email tidak valid.';
            $messageType = 'danger';
        } else {
            try {
                // Cek apakah email digunakan oleh akun lain
                $stmtCheck = $db->prepare("SELECT id_pelanggan FROM pelanggan WHERE email = :email AND id_pelanggan != :id LIMIT 1");
                $stmtCheck->execute([':email' => $email, ':id' => $customerId]);
                if ($stmtCheck->fetch()) {
                    $message = 'Email tersebut telah digunakan oleh pengguna lain.';
                    $messageType = 'danger';
                } else {
                    // Cek upload foto profil jika ada
                    $fotoPath = $currentCustomer['foto_profil'] ?? null;
                    if (isset($_FILES['foto_profil']) && $_FILES['foto_profil']['error'] === UPLOAD_ERR_OK) {
                        $file = $_FILES['foto_profil'];
                        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
                        $allowedExts = ['jpg', 'jpeg', 'png', 'webp'];

                        if (in_array($ext, $allowedExts) && $file['size'] <= 3 * 1024 * 1024) {
                            $avatarDir = __DIR__ . '/../assets/images/avatars';
                            if (!is_dir($avatarDir)) mkdir($avatarDir, 0755, true);

                            $filename = 'avatar_' . $customerId . '_' . time() . '.' . $ext;
                            $dest = $avatarDir . '/' . $filename;
                            if (move_uploaded_file($file['tmp_name'], $dest)) {
                                $fotoPath = 'assets/images/avatars/' . $filename;
                            }
                        }
                    }

                    $stmtUpdate = $db->prepare("
                        UPDATE pelanggan 
                        SET nama_lengkap = :nama, 
                            email = :email, 
                            nomor_whatsapp = :phone, 
                            foto_profil = :foto 
                        WHERE id_pelanggan = :id
                    ");
                    $stmtUpdate->execute([
                        ':nama'  => $namaLengkap,
                        ':email' => $email,
                        ':phone' => $nomorWhatsapp,
                        ':foto'  => $fotoPath,
                        ':id'    => $customerId
                    ]);

                    $_SESSION['customer_name'] = $namaLengkap;
                    $_SESSION['customer_email'] = $email;
                    $_SESSION['customer_phone'] = $nomorWhatsapp;
                    $_SESSION['customer_avatar'] = $fotoPath;

                    // Refresh data customer lokal
                    $currentCustomer['nama_lengkap'] = $namaLengkap;
                    $currentCustomer['email'] = $email;
                    $currentCustomer['nomor_whatsapp'] = $nomorWhatsapp;
                    $currentCustomer['foto_profil'] = $fotoPath;

                    $message = 'Informasi profil berhasil diperbarui!';
                    $messageType = 'success';
                }
            } catch (PDOException $e) {
                $message = 'Gagal memperbarui profil: ' . $e->getMessage();
                $messageType = 'danger';
            }
        }
    }

    if ($action === 'change_password') {
        $oldPassword = $_POST['old_password'] ?? '';
        $newPassword = $_POST['new_password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';

        if (empty($oldPassword) || empty($newPassword) || empty($confirmPassword)) {
            $message = 'Seluruh kolom ganti password wajib diisi.';
            $messageType = 'danger';
        } elseif (strlen($newPassword) < 6) {
            $message = 'Password baru minimal 6 karakter.';
            $messageType = 'danger';
        } elseif ($newPassword !== $confirmPassword) {
            $message = 'Konfirmasi password baru tidak cocok.';
            $messageType = 'danger';
        } else {
            // Verifikasi password lama
            if (password_verify($oldPassword, $currentCustomer['password'])) {
                try {
                    $newHashed = password_hash($newPassword, PASSWORD_BCRYPT);
                    $stmtPass = $db->prepare("UPDATE pelanggan SET password = :pass WHERE id_pelanggan = :id");
                    $stmtPass->execute([':pass' => $newHashed, ':id' => $customerId]);
                    $currentCustomer['password'] = $newHashed;

                    $message = 'Password Anda berhasil diperbarui!';
                    $messageType = 'success';
                } catch (PDOException $e) {
                    $message = 'Gagal mengubah password: ' . $e->getMessage();
                    $messageType = 'danger';
                }
            } else {
                $message = 'Password lama yang Anda masukkan salah.';
                $messageType = 'danger';
            }
        }
    }
}

$customerAvatar = getCustomerAvatar($currentCustomer['foto_profil'] ?? null, $currentCustomer['nama_lengkap']);

require_once __DIR__ . '/components/header.php';
?>

<div class="customer-main-wrapper">
    <?php require_once __DIR__ . '/components/sidebar.php'; ?>
    <?php require_once __DIR__ . '/components/navbar.php'; ?>

    <div class="customer-content-area">
        <?php if (!empty($message)): ?>
            <div class="alert alert-<?= $messageType ?> alert-dismissible fade show mb-4 d-flex align-items-center gap-2" role="alert">
                <i class="fas fa-<?= $messageType === 'success' ? 'check-circle' : 'exclamation-circle' ?> fs-5"></i>
                <div><?= htmlspecialchars($message) ?></div>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
            <div>
                <h4 class="fw-bold mb-1" style="color: var(--bb-dark);">
                    <i class="fas fa-user-circle text-success me-2"></i> Profil Akun Saya
                </h4>
                <p class="text-muted small mb-0">Kelola identitas pribadi, kontak, foto profil, dan kata sandi keamanan Anda.</p>
            </div>
        </div>

        <div class="row g-4">
            <!-- Form Informasi Biodata -->
            <div class="col-lg-7">
                <div class="card-custom p-4 h-100">
                    <h5 class="fw-bold text-dark mb-3 pb-2 border-bottom">
                        <i class="fas fa-id-card text-primary me-2"></i> Informasi Pribadi
                    </h5>

                    <form method="POST" action="profile.php" enctype="multipart/form-data">
                        <input type="hidden" name="action" value="update_profile">

                        <!-- Foto Profil -->
                        <div class="d-flex align-items-center gap-3 mb-4 p-3 bg-light rounded-3 border">
                            <img src="<?= $customerAvatar ?>" alt="Avatar" class="rounded-circle border border-2 border-success" style="width: 72px; height: 72px; object-fit: cover;">
                            <div>
                                <label class="form-label fw-semibold small mb-1">Ganti Foto Profil</label>
                                <input type="file" name="foto_profil" class="form-control form-control-sm" accept="image/jpeg,image/png,image/webp">
                                <small class="text-muted" style="font-size: 0.72rem;">Format: JPG, PNG, atau WEBP (Maks. 3 MB)</small>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-semibold small">Nama Lengkap <span class="text-danger">*</span></label>
                            <input type="text" name="nama_lengkap" class="form-control" 
                                   value="<?= htmlspecialchars($currentCustomer['nama_lengkap']) ?>" required>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-semibold small">Username</label>
                            <input type="text" class="form-control bg-light" 
                                   value="<?= htmlspecialchars($currentCustomer['username']) ?>" disabled>
                            <small class="text-muted" style="font-size: 0.72rem;">Username bersifat permanen dan tidak dapat diubah.</small>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-semibold small">Alamat Email <span class="text-danger">*</span></label>
                            <input type="email" name="email" class="form-control" 
                                   value="<?= htmlspecialchars($currentCustomer['email']) ?>" required>
                        </div>

                        <div class="mb-4">
                            <label class="form-label fw-semibold small">Nomor WhatsApp <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <span class="input-group-text bg-light"><i class="fab fa-whatsapp text-success"></i></span>
                                <input type="tel" name="nomor_whatsapp" class="form-control" 
                                       value="<?= htmlspecialchars($currentCustomer['nomor_whatsapp']) ?>" required>
                            </div>
                            <small class="text-muted" style="font-size: 0.72rem;">Digunakan untuk konfirmasi pesanan dan pengiriman invoice.</small>
                        </div>

                        <button type="submit" class="btn btn-success fw-bold px-4">
                            <i class="fas fa-save me-1"></i> Simpan Perubahan Profil
                        </button>
                    </form>
                </div>
            </div>

            <!-- Form Ubah Password -->
            <div class="col-lg-5">
                <div class="card-custom p-4 h-100">
                    <h5 class="fw-bold text-dark mb-3 pb-2 border-bottom">
                        <i class="fas fa-shield-alt text-warning me-2"></i> Keamanan & Password
                    </h5>

                    <form method="POST" action="profile.php">
                        <input type="hidden" name="action" value="change_password">

                        <div class="mb-3">
                            <label class="form-label fw-semibold small">Password Saat Ini <span class="text-danger">*</span></label>
                            <input type="password" name="old_password" class="form-control" required placeholder="Masukkan password lama">
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-semibold small">Password Baru <span class="text-danger">*</span></label>
                            <input type="password" name="new_password" class="form-control" required placeholder="Minimal 6 karakter">
                        </div>

                        <div class="mb-4">
                            <label class="form-label fw-semibold small">Konfirmasi Password Baru <span class="text-danger">*</span></label>
                            <input type="password" name="confirm_password" class="form-control" required placeholder="Ulangi password baru">
                        </div>

                        <button type="submit" class="btn btn-outline-warning text-dark fw-bold w-100">
                            <i class="fas fa-key me-1"></i> Perbarui Kata Sandi
                        </button>
                    </form>
                </div>
            </div>
        </div>

<?php require_once __DIR__ . '/components/footer.php'; ?>
