<?php
/**
 * Status Pesanan & Riwayat Terpadu (Redirect ke Pesanan Saya)
 * Sesuai penyederhanaan: Status Pesanan dan Riwayat Pesanan telah digabung menjadi satu di orders.php
 */

$code = trim($_GET['code'] ?? '');
$targetUrl = 'orders.php' . (!empty($code) ? '?code=' . urlencode($code) : '');
header('Location: ' . $targetUrl, true, 302);
exit;
