<?php
/**
 * Customer Logout Action (Syarat 5 & 6)
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Hapus seluruh session pelanggan
unset($_SESSION['id_pelanggan']);
unset($_SESSION['username']);
unset($_SESSION['pelanggan_logged_in']);
unset($_SESSION['customer_id']);
unset($_SESSION['customer_name']);
unset($_SESSION['customer_username']);
unset($_SESSION['customer_email']);
unset($_SESSION['customer_phone']);
unset($_SESSION['customer_avatar']);

// Hancurkan session jika tidak ada session admin yang aktif
if (!isset($_SESSION['admin_logged_in'])) {
    session_destroy();
}

header('Location: login.php?logout=1');
exit;
