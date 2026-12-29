<?php
/**
 * Customer Login Endpoint - Dialihkan ke Halaman Login Terpadu BaleBibit
 */

$qs = $_SERVER['QUERY_STRING'] ?? '';
$target = '../login.php' . (!empty($qs) ? '?' . $qs : '');
header('Location: ' . $target);
exit;
