<?php
/**
 * Customer Portal: Informasi & Deskripsi Ongkos Kirim (Read-Only)
 * Sekarang disatukan dalam satu halaman terpadu di "Alamat & Ongkos Kirim" (address.php?tab=ongkir)
 */
require_once __DIR__ . '/auth_check.php';

header('Location: address.php?tab=ongkir');
exit;
