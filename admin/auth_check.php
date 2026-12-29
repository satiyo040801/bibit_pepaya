<?php
/**
 * Admin Authentication Middleware
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    // Jika ternyata user sedang login sebagai pelanggan, tolak akses admin & arahkan ke portal pelanggan
    if ((isset($_SESSION['id_pelanggan']) && !empty($_SESSION['id_pelanggan'])) || 
        (isset($_SESSION['customer_id']) && !empty($_SESSION['customer_id']))) {
        $_SESSION['auth_notice'] = [
            'type' => 'warning',
            'title' => 'Akses Terbatas',
            'message' => 'Hanya Admin yang dapat mengakses halaman Pengelola (Admin). Anda telah dialihkan ke Halaman Pelanggan Anda.'
        ];
        header('Location: ../customer/dashboard.php');
        exit;
    }

    header('Location: ../login.php?role=admin');
    exit;
}

$currentAdminName = $_SESSION['admin_name'] ?? 'Administrator';
$currentAdminUser = $_SESSION['admin_user'] ?? 'admin';

