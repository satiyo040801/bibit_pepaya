<?php
/**
 * Redirect Halaman Lama Manajemen Stok ke Halaman Terpadu:
 * Manajemen Produk & Stok (products.php)
 */
require_once __DIR__ . '/auth_check.php';

header('Location: products.php');
exit;
