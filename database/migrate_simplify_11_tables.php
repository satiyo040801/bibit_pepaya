<?php
/**
 * Migrasi Penyederhanaan Database BaleBibit: 28 Objek -> 11 Tabel Utama
 * Sumber data: database `balebibit_old_backup` (salinan utuh sebelum migrasi)
 * Target: database `balebibit`
 *
 * Aman dijalankan ulang (CLI only).
 */

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit('Script migrasi hanya dapat dijalankan via CLI.');
}

$host = 'localhost';
$user = 'root';
$pass = '';
$srcDb = 'balebibit_old_backup';
$dstDb = 'balebibit';

try {
    $pdo = new PDO("mysql:host={$host};charset=utf8mb4", $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec("SET time_zone = '+08:00'");
} catch (PDOException $e) {
    fwrite(STDERR, "Gagal koneksi MySQL: " . $e->getMessage() . "\n");
    exit(1);
}

// Pastikan database backup sumber tersedia
$hasSrc = $pdo->query("SELECT SCHEMA_NAME FROM INFORMATION_SCHEMA.SCHEMATA WHERE SCHEMA_NAME = '{$srcDb}'")->fetchColumn();
if (!$hasSrc) {
    fwrite(STDERR, "Database backup `{$srcDb}` tidak ditemukan! Hentikan migrasi demi keamanan.\n");
    exit(1);
}

echo "=== MULAI MIGRASI BALEBIBIT KE 11 TABEL ===\n";

$pdo->exec("USE `{$dstDb}`");
$pdo->exec("SET FOREIGN_KEY_CHECKS = 0");

// 1. Bersihkan tabel & view lama di database aktif `balebibit` (seluruh data aman di `balebibit_old_backup` + file .sql)
$existing = $pdo->query("SHOW FULL TABLES FROM `{$dstDb}`")->fetchAll(PDO::FETCH_NUM);
foreach ($existing as [$objName, $objType]) {
    if ($objType === 'VIEW') {
        $pdo->exec("DROP VIEW IF EXISTS `{$dstDb}`.`{$objName}`");
    } else {
        $pdo->exec("DROP TABLE IF EXISTS `{$dstDb}`.`{$objName}`");
    }
}
echo "[OK] Workspace tabel `{$dstDb}` dibersihkan (backup tetap utuh di `{$srcDb}`).\n";

// 2. Eksekusi DDL schema_11_tables.sql
$ddl = file_get_contents(__DIR__ . '/schema_11_tables.sql');
$pdo->exec($ddl);
echo "[OK] 11 tabel baru beserta PK, FK, dan Indeks berhasil dibuat.\n";

// ============================================================================
// MIGRASI 1: admin
// ============================================================================
$pdo->exec("
    INSERT INTO `{$dstDb}`.`admin` (`id`, `username`, `password`, `name`, `created_at`)
    SELECT `id`, `username`, `password`, `name`, `created_at`
    FROM `{$srcDb}`.`admin`
");
$cAdmin = (int) $pdo->query("SELECT COUNT(*) FROM `{$dstDb}`.`admin`")->fetchColumn();
echo "[1/11] admin: {$cAdmin} baris\n";

// ============================================================================
// MIGRASI 2: wilayah (gabungan wilayah + wilayah_kodepos)
// ============================================================================
$pdo->exec("
    INSERT INTO `{$dstDb}`.`wilayah` (`kode`, `parent_kode`, `tingkat`, `nama`, `kode_pos`)
    SELECT
        w.`kode`,
        CASE
            WHEN CHAR_LENGTH(w.`kode`) = 2  THEN NULL
            WHEN CHAR_LENGTH(w.`kode`) = 5  THEN SUBSTRING(w.`kode`, 1, 2)
            WHEN CHAR_LENGTH(w.`kode`) = 8  THEN SUBSTRING(w.`kode`, 1, 5)
            WHEN CHAR_LENGTH(w.`kode`) = 13 THEN SUBSTRING(w.`kode`, 1, 8)
            ELSE NULL
        END AS `parent_kode`,
        CASE
            WHEN CHAR_LENGTH(w.`kode`) = 2  THEN 1
            WHEN CHAR_LENGTH(w.`kode`) = 5  THEN 2
            WHEN CHAR_LENGTH(w.`kode`) = 8  THEN 3
            WHEN CHAR_LENGTH(w.`kode`) = 13 THEN 4
            ELSE 4
        END AS `tingkat`,
        w.`nama`,
        COALESCE(NULLIF(wk.`kodepos`, ''), NULLIF(d.`kode_pos`, ''), NULLIF(d.`postal_code`, '')) AS `kode_pos`
    FROM `{$srcDb}`.`wilayah` w
    LEFT JOIN `{$srcDb}`.`wilayah_kodepos` wk ON wk.`kode` = w.`kode`
    LEFT JOIN `{$srcDb}`.`desa_kelurahan` d ON d.`id` = w.`kode`
");
$cWilayah = (int) $pdo->query("SELECT COUNT(*) FROM `{$dstDb}`.`wilayah`")->fetchColumn();
$cWilayahKP = (int) $pdo->query("SELECT COUNT(*) FROM `{$dstDb}`.`wilayah` WHERE tingkat = 4 AND kode_pos IS NOT NULL")->fetchColumn();
echo "[2/11] wilayah: {$cWilayah} baris (desa berkodepos: {$cWilayahKP})\n";

// ============================================================================
// MIGRASI 3: pelanggan (gabungan pelanggan + alamat_pelanggan)
// ============================================================================
$pdo->exec("
    INSERT INTO `{$dstDb}`.`pelanggan` (
        `id_pelanggan`, `nama_lengkap`, `username`, `email`, `nomor_whatsapp`, `password`, `foto_profil`,
        `nama_penerima`, `kode_wilayah_provinsi`, `kode_wilayah_kabupaten`, `kode_wilayah_kecamatan`, `kode_wilayah_desa`,
        `provinsi`, `kabupaten_kota`, `kecamatan`, `desa_kelurahan`, `alamat_lengkap`, `kode_pos`,
        `patokan_lokasi`, `keterangan_tambahan`, `latitude`, `longitude`,
        `tanggal_daftar`, `created_at`, `updated_at`
    )
    SELECT
        p.`id_pelanggan`,
        p.`nama_lengkap`,
        p.`username`,
        p.`email`,
        COALESCE(NULLIF(p.`nomor_whatsapp`, ''), NULLIF(a.`nomor_whatsapp`, ''), NULLIF(a.`whatsapp`, '')) AS `nomor_whatsapp`,
        p.`password`,
        p.`foto_profil`,
        COALESCE(NULLIF(a.`nama_penerima`, ''), NULLIF(a.`recipient_name`, '')) AS `nama_penerima`,
        a.`province_id`,
        a.`regency_id`,
        a.`district_id`,
        CASE WHEN w.`kode` IS NOT NULL THEN a.`village_id` ELSE NULL END AS `kode_wilayah_desa`,
        a.`provinsi`,
        a.`kabupaten_kota`,
        a.`kecamatan`,
        a.`desa_kelurahan`,
        COALESCE(NULLIF(a.`alamat_lengkap`, ''), NULLIF(a.`full_address`, '')) AS `alamat_lengkap`,
        a.`kode_pos`,
        COALESCE(NULLIF(a.`patokan_lokasi`, ''), NULLIF(a.`address_landmark`, '')) AS `patokan_lokasi`,
        COALESCE(NULLIF(a.`keterangan_tambahan`, ''), NULLIF(a.`courier_notes`, '')) AS `keterangan_tambahan`,
        a.`latitude`,
        a.`longitude`,
        p.`tanggal_daftar`,
        p.`created_at`,
        GREATEST(p.`updated_at`, COALESCE(a.`updated_at`, p.`updated_at`)) AS `updated_at`
    FROM `{$srcDb}`.`pelanggan` p
    LEFT JOIN (
        SELECT a1.*
        FROM `{$srcDb}`.`alamat_pelanggan` a1
        INNER JOIN (
            SELECT `customer_id`, MAX(`id`) AS max_id
            FROM `{$srcDb}`.`alamat_pelanggan`
            GROUP BY `customer_id`
        ) am ON a1.`customer_id` = am.`customer_id` AND a1.`id` = am.`max_id`
    ) a ON a.`customer_id` = p.`id_pelanggan`
    LEFT JOIN `{$dstDb}`.`wilayah` w ON w.`kode` = a.`village_id`
");
$cPelanggan = (int) $pdo->query("SELECT COUNT(*) FROM `{$dstDb}`.`pelanggan`")->fetchColumn();
$cPelAddr = (int) $pdo->query("SELECT COUNT(*) FROM `{$dstDb}`.`pelanggan` WHERE alamat_lengkap IS NOT NULL AND alamat_lengkap != ''")->fetchColumn();
echo "[3/11] pelanggan: {$cPelanggan} baris (dengan alamat lengkap: {$cPelAddr})\n";

// ============================================================================
// MIGRASI 4: produk
// ============================================================================
$pdo->exec("
    INSERT INTO `{$dstDb}`.`produk` (
        `id`, `name`, `slug`, `category`, `price`, `stock`, `unit`, `badge`,
        `is_featured`, `features`, `image_url`, `bonus_description`, `created_at`
    )
    SELECT
        `id`, `name`, `slug`, `category`, `price`, `stock`, `unit`, `badge`,
        `is_featured`, `features`, `image_url`, `bonus_description`, `created_at`
    FROM `{$srcDb}`.`produk`
");
$cProduk = (int) $pdo->query("SELECT COUNT(*) FROM `{$dstDb}`.`produk`")->fetchColumn();
echo "[4/11] produk: {$cProduk} baris\n";

// ============================================================================
// MIGRASI 5: pesanan (header)
// ============================================================================
$pdo->exec("
    INSERT INTO `{$dstDb}`.`pesanan` (
        `id`, `order_code`, `id_pelanggan`, `customer_name`, `customer_phone`, `customer_address`,
        `latitude`, `longitude`, `subtotal`, `shipping_cost`, `shipping_distance_km`,
        `shipping_scheme`, `shipping_formula`, `total_price`, `payment_method`, `payment_status`,
        `order_status`, `nomor_resi`, `keterangan_pelanggan`, `catatan_admin`, `status`,
        `confirmed_by`, `confirmed_at`, `created_at`, `updated_at`
    )
    SELECT
        o.`id`,
        o.`order_code`,
        CASE
            WHEN p1.`id_pelanggan` IS NOT NULL THEN o.`id_pelanggan`
            WHEN p2.`id_pelanggan` IS NOT NULL THEN o.`customer_id`
            ELSE NULL
        END AS `id_pelanggan`,
        o.`customer_name`,
        o.`customer_phone`,
        o.`customer_address`,
        o.`latitude`,
        o.`longitude`,
        CASE WHEN o.`subtotal` > 0 THEN o.`subtotal` ELSE (o.`quantity` * o.`price_per_item`) END AS `subtotal`,
        o.`shipping_cost`,
        o.`shipping_distance_km`,
        o.`shipping_scheme`,
        o.`shipping_formula`,
        o.`total_price`,
        o.`payment_method`,
        o.`payment_status`,
        o.`order_status`,
        o.`nomor_resi`,
        o.`keterangan_pelanggan`,
        o.`catatan_admin`,
        o.`status`,
        o.`confirmed_by`,
        o.`confirmed_at`,
        o.`created_at`,
        o.`updated_at`
    FROM `{$srcDb}`.`pesanan` o
    LEFT JOIN `{$dstDb}`.`pelanggan` p1 ON p1.`id_pelanggan` = o.`id_pelanggan`
    LEFT JOIN `{$dstDb}`.`pelanggan` p2 ON p2.`id_pelanggan` = o.`customer_id`
");
$cPesanan = (int) $pdo->query("SELECT COUNT(*) FROM `{$dstDb}`.`pesanan`")->fetchColumn();
echo "[5/11] pesanan: {$cPesanan} baris\n";

// ============================================================================
// MIGRASI 6: detail_pesanan (normalisasi item dari pesanan)
// ============================================================================
$pdo->exec("
    INSERT INTO `{$dstDb}`.`detail_pesanan` (
        `pesanan_id`, `produk_id`, `nama_produk`, `jumlah`, `jumlah_bonus`, `harga_satuan`, `subtotal`, `created_at`
    )
    SELECT
        o.`id`,
        CASE WHEN pr.`id` IS NOT NULL THEN o.`product_id` ELSE NULL END AS `produk_id`,
        o.`product_name`,
        o.`quantity`,
        COALESCE(o.`bonus_quantity`, 0),
        o.`price_per_item`,
        CASE WHEN o.`subtotal` > 0 THEN o.`subtotal` ELSE (o.`quantity` * o.`price_per_item`) END AS `subtotal`,
        o.`created_at`
    FROM `{$srcDb}`.`pesanan` o
    LEFT JOIN `{$dstDb}`.`produk` pr ON pr.`id` = o.`product_id`
");
$cDetail = (int) $pdo->query("SELECT COUNT(*) FROM `{$dstDb}`.`detail_pesanan`")->fetchColumn();
echo "[6/11] detail_pesanan: {$cDetail} baris\n";

// ============================================================================
// MIGRASI 7: pembayaran (gabungan pembayaran + bukti_pembayaran + transaksi_pembayaran)
// ============================================================================
$pdo->exec("
    INSERT INTO `{$dstDb}`.`pembayaran` (
        `id`, `order_id`, `metode_pembayaran`, `jumlah_pembayaran`, `nominal_dibayar`, `currency`,
        `nama_file`, `bukti_pembayaran`, `tipe_file`, `status_verifikasi`, `catatan_admin`,
        `diverifikasi_oleh`, `tanggal_verifikasi`, `tanggal_pembayaran`,
        `gateway_order_id`, `transaction_id`, `qr_code_url`, `qr_string`, `fraud_status`,
        `expired_at`, `signature_key`, `raw_response`, `created_at`, `updated_at`
    )
    SELECT
        pay.`id`,
        pay.`order_id`,
        COALESCE(NULLIF(pay.`metode_pembayaran`, ''), bp.`metode_pembayaran`, tp.`payment_method`, 'QRIS') AS `metode_pembayaran`,
        pay.`jumlah_pembayaran`,
        COALESCE(tp.`nominal_dibayar`, CASE WHEN pay.`status_verifikasi` = 'Berhasil' THEN pay.`jumlah_pembayaran` ELSE 0.00 END) AS `nominal_dibayar`,
        COALESCE(tp.`currency`, 'IDR') AS `currency`,
        bp.`nama_file`,
        COALESCE(NULLIF(pay.`bukti_pembayaran`, ''), bp.`path_file`) AS `bukti_pembayaran`,
        bp.`tipe_file`,
        COALESCE(NULLIF(pay.`status_verifikasi`, ''), bp.`status_verifikasi`, tp.`status_pembayaran`, 'Menunggu Verifikasi') AS `status_verifikasi`,
        bp.`catatan_admin`,
        CASE WHEN adm.`id` IS NOT NULL THEN bp.`diverifikasi_oleh` ELSE NULL END AS `diverifikasi_oleh`,
        bp.`tanggal_verifikasi`,
        COALESCE(pay.`tanggal_pembayaran`, bp.`tanggal_pembayaran`, tp.`waktu_pembayaran`) AS `tanggal_pembayaran`,
        tp.`gateway_order_id`,
        tp.`transaction_id`,
        tp.`qr_code_url`,
        tp.`qr_string`,
        tp.`fraud_status`,
        tp.`expired_at`,
        tp.`signature_key`,
        tp.`raw_response`,
        pay.`created_at`,
        GREATEST(pay.`created_at`, COALESCE(bp.`updated_at`, pay.`created_at`), COALESCE(tp.`updated_at`, pay.`created_at`)) AS `updated_at`
    FROM `{$srcDb}`.`pembayaran` pay
    LEFT JOIN (
        SELECT b1.*
        FROM `{$srcDb}`.`bukti_pembayaran` b1
        INNER JOIN (
            SELECT `id_pesanan`, MAX(`id_bukti`) AS max_id
            FROM `{$srcDb}`.`bukti_pembayaran`
            GROUP BY `id_pesanan`
        ) bm ON b1.`id_pesanan` = bm.`id_pesanan` AND b1.`id_bukti` = bm.`max_id`
    ) bp ON bp.`id_pesanan` = pay.`order_id`
    LEFT JOIN (
        SELECT t1.*
        FROM `{$srcDb}`.`transaksi_pembayaran` t1
        INNER JOIN (
            SELECT `id_pesanan`, MAX(`id`) AS max_id
            FROM `{$srcDb}`.`transaksi_pembayaran`
            GROUP BY `id_pesanan`
        ) tm ON t1.`id_pesanan` = tm.`id_pesanan` AND t1.`id` = tm.`max_id`
    ) tp ON tp.`id_pesanan` = pay.`order_id`
    LEFT JOIN `{$dstDb}`.`admin` adm ON adm.`id` = bp.`diverifikasi_oleh`
");
$cPay = (int) $pdo->query("SELECT COUNT(*) FROM `{$dstDb}`.`pembayaran`")->fetchColumn();
$cPayBukti = (int) $pdo->query("SELECT COUNT(*) FROM `{$dstDb}`.`pembayaran` WHERE bukti_pembayaran IS NOT NULL AND bukti_pembayaran != ''")->fetchColumn();
echo "[7/11] pembayaran: {$cPay} baris (dengan file bukti: {$cPayBukti})\n";

// ============================================================================
// MIGRASI 8: tarif_ongkir (gabungan tarif_ongkir jarak + skema_ongkir_armada)
// ============================================================================
$pdo->exec("
    INSERT INTO `{$dstDb}`.`tarif_ongkir` (
        `jenis_tarif`, `label`, `armada`, `min_km`, `max_km`, `min_qty`, `max_qty`,
        `tipe_hitung`, `cost`, `tarif_minimum`, `max_radius_km`, `tarif_lebih_per_km`,
        `keterangan`, `is_contact_admin`, `status_aktif`, `sort_order`, `created_at`, `updated_at`
    )
    SELECT
        'jarak', `label`, '', `min_km`, `max_km`, 1, NULL,
        CASE WHEN `is_contact_admin` = 1 THEN 'kontak_admin' ELSE 'flat' END,
        `cost`, 0, NULL, 0,
        '', `is_contact_admin`, 1, `sort_order`, `created_at`, `updated_at`
    FROM `{$srcDb}`.`tarif_ongkir`
");
$pdo->exec("
    INSERT INTO `{$dstDb}`.`tarif_ongkir` (
        `jenis_tarif`, `label`, `armada`, `min_km`, `max_km`, `min_qty`, `max_qty`,
        `tipe_hitung`, `cost`, `tarif_minimum`, `max_radius_km`, `tarif_lebih_per_km`,
        `keterangan`, `is_contact_admin`, `status_aktif`, `sort_order`, `created_at`, `updated_at`
    )
    SELECT
        'armada', `nama_tingkatan`, `armada`, 0.00, 0.00, `min_qty`, `max_qty`,
        `tipe_hitung`, `tarif_satuan`, `tarif_minimum`, `max_radius_km`, `tarif_lebih_per_km`,
        `keterangan`, CASE WHEN `tipe_hitung` = 'kontak_admin' THEN 1 ELSE 0 END,
        `status_aktif`, `sort_order`, `created_at`, `updated_at`
    FROM `{$srcDb}`.`skema_ongkir_armada`
");
$cTarif = (int) $pdo->query("SELECT COUNT(*) FROM `{$dstDb}`.`tarif_ongkir`")->fetchColumn();
echo "[8/11] tarif_ongkir: {$cTarif} baris (jarak + armada)\n";

// Export cache_jarak_ongkir -> storage/cache/distance_cache.json
$cacheRows = $pdo->query("SELECT * FROM `{$srcDb}`.`cache_jarak_ongkir`")->fetchAll();
$cacheDir = dirname(__DIR__) . '/storage/cache';
if (!is_dir($cacheDir)) {
    mkdir($cacheDir, 0755, true);
}
$cacheMap = [];
foreach ($cacheRows as $cr) {
    $cacheMap[$cr['cache_key']] = [
        'distance_km' => (float) $cr['distance_km'],
        'duration'    => $cr['duration'],
        'provider'    => $cr['provider'],
        'dest_lat'    => $cr['dest_lat'] !== null ? (float) $cr['dest_lat'] : null,
        'dest_lng'    => $cr['dest_lng'] !== null ? (float) $cr['dest_lng'] : null,
        'created_at'  => $cr['created_at'],
    ];
}
file_put_contents($cacheDir . '/distance_cache.json', json_encode($cacheMap, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
echo "  -> cache_jarak_ongkir (" . count($cacheMap) . " baris) diekspor ke storage/cache/distance_cache.json\n";

// ============================================================================
// MIGRASI 9: pengaturan (gabungan pengaturan + metode_pembayaran + pengaturan_pembayaran)
// ============================================================================
$pdo->exec("
    INSERT INTO `{$dstDb}`.`pengaturan` (`setting_key`, `setting_value`, `setting_group`, `created_at`, `updated_at`)
    SELECT
        `setting_key`,
        `setting_value`,
        CASE
            WHEN `setting_key` LIKE 'shipping\\_%' THEN 'pengiriman'
            WHEN `setting_key` LIKE 'wa\\_%' THEN 'whatsapp'
            ELSE 'umum'
        END,
        `created_at`,
        `updated_at`
    FROM `{$srcDb}`.`pengaturan`
");

// Metode pembayaran -> JSON di pengaturan
$methods = $pdo->query("SELECT * FROM `{$srcDb}`.`metode_pembayaran` ORDER BY `id_metode` ASC")->fetchAll();
$stmtSet = $pdo->prepare("
    INSERT INTO `{$dstDb}`.`pengaturan` (`setting_key`, `setting_value`, `setting_group`)
    VALUES (:k, :v, 'pembayaran')
    ON DUPLICATE KEY UPDATE `setting_value` = VALUES(`setting_value`), `setting_group` = 'pembayaran'
");
$stmtSet->execute([
    ':k' => 'payment_methods',
    ':v' => json_encode($methods, JSON_UNESCAPED_UNICODE),
]);

// Pengaturan payment gateway -> JSON di pengaturan
$gwRow = $pdo->query("SELECT * FROM `{$srcDb}`.`pengaturan_pembayaran` ORDER BY `id` ASC LIMIT 1")->fetch();
if ($gwRow) {
    $stmtSet->execute([
        ':k' => 'payment_gateway_config',
        ':v' => json_encode($gwRow, JSON_UNESCAPED_UNICODE),
    ]);
}
$cPengaturan = (int) $pdo->query("SELECT COUNT(*) FROM `{$dstDb}`.`pengaturan`")->fetchColumn();
echo "[9/11] pengaturan: {$cPengaturan} kunci pengaturan\n";

// ============================================================================
// MIGRASI 10: ulasan
// ============================================================================
$pdo->exec("
    INSERT INTO `{$dstDb}`.`ulasan` (
        `id`, `id_pelanggan`, `produk_id`, `customer_name`, `customer_role`,
        `product_name`, `rating`, `comment`, `photo_path`, `is_approved`, `created_at`
    )
    SELECT
        u.`id`,
        p.`id_pelanggan`,
        pr.`id`,
        u.`customer_name`,
        u.`customer_role`,
        u.`product_name`,
        u.`rating`,
        u.`comment`,
        u.`photo_path`,
        u.`is_approved`,
        u.`created_at`
    FROM `{$srcDb}`.`ulasan` u
    LEFT JOIN `{$dstDb}`.`pelanggan` p ON LOWER(p.`username`) = LOWER(u.`customer_name`)
    LEFT JOIN `{$dstDb}`.`produk` pr ON LOWER(pr.`name`) = LOWER(u.`product_name`)
");
$cUlasan = (int) $pdo->query("SELECT COUNT(*) FROM `{$dstDb}`.`ulasan`")->fetchColumn();
echo "[10/11] ulasan: {$cUlasan} baris\n";

// ============================================================================
// MIGRASI 11: riwayat (gabungan riwayat_status_pesanan + riwayat_stok)
// ============================================================================
$pdo->exec("
    INSERT INTO `{$dstDb}`.`riwayat` (
        `jenis_riwayat`, `pesanan_id`, `produk_id`, `tipe`, `jumlah`,
        `nilai_lama`, `nilai_baru`, `referensi`, `keterangan`, `diubah_oleh`, `created_at`
    )
    SELECT
        'pesanan',
        o.`id`,
        NULL,
        'status',
        NULL,
        rs.`status_sebelumnya`,
        rs.`status_baru`,
        o.`order_code`,
        rs.`keterangan`,
        COALESCE(rs.`diubah_oleh`, 'Sistem'),
        rs.`created_at`
    FROM `{$srcDb}`.`riwayat_status_pesanan` rs
    INNER JOIN `{$dstDb}`.`pesanan` o ON o.`id` = rs.`order_id`
");
$pdo->exec("
    INSERT INTO `{$dstDb}`.`riwayat` (
        `jenis_riwayat`, `pesanan_id`, `produk_id`, `tipe`, `jumlah`,
        `nilai_lama`, `nilai_baru`, `referensi`, `keterangan`, `diubah_oleh`, `created_at`
    )
    SELECT
        'stok',
        o.`id`,
        pr.`id`,
        st.`type`,
        st.`quantity`,
        CAST(st.`previous_stock` AS CHAR),
        CAST(st.`current_stock` AS CHAR),
        st.`reference`,
        st.`note`,
        'Sistem',
        st.`created_at`
    FROM `{$srcDb}`.`riwayat_stok` st
    LEFT JOIN `{$dstDb}`.`produk` pr ON pr.`id` = st.`product_id`
    LEFT JOIN `{$dstDb}`.`pesanan` o ON o.`order_code` = st.`reference`
");
$cRiwayat = (int) $pdo->query("SELECT COUNT(*) FROM `{$dstDb}`.`riwayat`")->fetchColumn();
$cRiwPes = (int) $pdo->query("SELECT COUNT(*) FROM `{$dstDb}`.`riwayat` WHERE jenis_riwayat = 'pesanan'")->fetchColumn();
$cRiwStok = (int) $pdo->query("SELECT COUNT(*) FROM `{$dstDb}`.`riwayat` WHERE jenis_riwayat = 'stok'")->fetchColumn();
echo "[11/11] riwayat: {$cRiwayat} baris (pesanan: {$cRiwPes}, stok: {$cRiwStok})\n";

$pdo->exec("SET FOREIGN_KEY_CHECKS = 1");

// Verifikasi total tabel akhir
$finalTables = $pdo->query("SHOW FULL TABLES FROM `{$dstDb}`")->fetchAll(PDO::FETCH_NUM);
echo "\n=== RINGKASAN VERIFIKASI ===\n";
echo "Total objek di `{$dstDb}`: " . count($finalTables) . "\n";
foreach ($finalTables as [$tn, $tt]) {
    $cnt = $pdo->query("SELECT COUNT(*) FROM `{$dstDb}`.`{$tn}`")->fetchColumn();
    echo sprintf("  - %-20s (%s): %s baris\n", $tn, $tt, number_format((int)$cnt));
}

// Verifikasi FK integritas
$fks = $pdo->query("
    SELECT TABLE_NAME, COLUMN_NAME, REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME
    FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE
    WHERE TABLE_SCHEMA = '{$dstDb}' AND REFERENCED_TABLE_NAME IS NOT NULL
    ORDER BY TABLE_NAME, COLUMN_NAME
")->fetchAll();
echo "\nTotal Foreign Key aktif: " . count($fks) . "\n";
foreach ($fks as $fk) {
    echo "  - {$fk['TABLE_NAME']}.{$fk['COLUMN_NAME']} -> {$fk['REFERENCED_TABLE_NAME']}.{$fk['REFERENCED_COLUMN_NAME']}\n";
}

echo "\n=== MIGRASI SELESAI TANPA ERROR ===\n";
