<?php
/**
 * Customer Authentication Middleware & Session Guard (Syarat 5 & 6)
 * Memastikan pelanggan telah login sebelum mengakses portal akun atau pemesanan
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Jika Admin yang sedang login mengakses halaman pelanggan, arahkan ke dashboard admin
if (isset($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true) {
    $_SESSION['auth_notice'] = [
        'type' => 'info',
        'title' => 'Akun Pengelola Aktif',
        'message' => 'Silakan kelola toko melalui Halaman Admin. Anda saat ini login sebagai Admin dan langsung dialihkan ke Dashboard Admin.'
    ];
    header('Location: ../admin/index.php');
    exit;
}

require_once __DIR__ . '/../config/database.php';

$isLoggedIn = (isset($_SESSION['id_pelanggan']) && !empty($_SESSION['id_pelanggan'])) 
           || (isset($_SESSION['customer_id']) && !empty($_SESSION['customer_id']));

if (!$isLoggedIn) {
    $_SESSION['redirect_after_login'] = $_SERVER['REQUEST_URI'] ?? 'dashboard.php';
    header('Location: login.php?msg=' . urlencode('Silakan login terlebih dahulu untuk melanjutkan pemesanan.'));
    exit;
}

$customerId = intval($_SESSION['id_pelanggan'] ?? $_SESSION['customer_id']);
$db = getDBConnection();
$currentCustomer = null;

if ($db) {
    try {
        // Cek data di tabel pelanggan
        $stmtP = $db->prepare("SELECT * FROM pelanggan WHERE id_pelanggan = :id LIMIT 1");
        $stmtP->execute([':id' => $customerId]);
        $pelanggan = $stmtP->fetch(PDO::FETCH_ASSOC);

        if ($pelanggan) {
            $_SESSION['id_pelanggan'] = (int) $pelanggan['id_pelanggan'];
            $_SESSION['username'] = $pelanggan['username'];
            $_SESSION['customer_id'] = (int) $pelanggan['id_pelanggan'];
            $_SESSION['customer_username'] = $pelanggan['username'];
            $_SESSION['customer_name'] = !empty($pelanggan['nama_lengkap']) ? $pelanggan['nama_lengkap'] : $pelanggan['username'];
            $_SESSION['customer_email'] = $pelanggan['email'] ?? '';
            $_SESSION['customer_phone'] = $pelanggan['nomor_whatsapp'] ?? '';
            $_SESSION['customer_avatar'] = $pelanggan['foto_profil'] ?? null;
            $currentCustomer = $pelanggan;
        } else {
            session_unset();
            session_destroy();
            header('Location: login.php?msg=' . urlencode('Akun tidak ditemukan. Silakan login kembali.'));
            exit;
        }
    } catch (PDOException $e) {
        error_log("Customer auth_check error: " . $e->getMessage());
    }
}

/**
 * Helper: Ambil Avatar Pelanggan atau Default Placeholder
 */
function getCustomerAvatar($path, $name = 'User') {
    if (!empty($path) && file_exists(__DIR__ . '/../' . $path)) {
        return '../' . htmlspecialchars($path);
    }
    $initial = strtoupper(substr(trim($name), 0, 1)) ?: 'U';
    return "https://ui-avatars.com/api/?name=" . urlencode($name) . "&background=27ae60&color=ffffff&bold=true&size=128";
}

/**
 * Helper: Badge Status Pesanan (5 Status Standar Seragam)
 */
function getOrderStatusBadge($status) {
    return match($status) {
        'Belum Dibayar', 'Menunggu Pembayaran', 'Menunggu Verifikasi', 'Menunggu Konfirmasi' => 'bg-secondary text-white',
        'Diproses', 'Pembayaran Berhasil', 'Pesanan Diproses' => 'bg-primary text-white',
        'Dikirim', 'Sedang Dikirim' => 'bg-warning text-dark border border-warning',
        'Selesai', 'Pesanan Selesai' => 'bg-success text-white',
        'Ditolak', 'Pesanan Dibatalkan', 'Dibatalkan' => 'bg-danger text-white',
        'Menunggu Konfirmasi Pembatalan' => 'bg-warning text-dark border border-warning',
        default => 'bg-secondary text-white'
    };
}
