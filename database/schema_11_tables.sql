-- ============================================================================
-- BaleBibit - Struktur Database Sederhana (11 Tabel Utama)
-- Engine: InnoDB | Charset: utf8mb4 | Collation: utf8mb4_unicode_ci
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- 1. admin
CREATE TABLE IF NOT EXISTS `admin` (
    `id` INT(11) NOT NULL AUTO_INCREMENT,
    `username` VARCHAR(50) NOT NULL,
    `password` VARCHAR(255) NOT NULL,
    `name` VARCHAR(100) NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_admin_username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. wilayah (gabungan provinsi, kabupaten_kota, kecamatan, desa_kelurahan, wilayah, wilayah_kodepos)
CREATE TABLE IF NOT EXISTS `wilayah` (
    `kode` VARCHAR(20) NOT NULL,
    `parent_kode` VARCHAR(20) DEFAULT NULL,
    `tingkat` TINYINT(3) UNSIGNED NOT NULL COMMENT '1=Provinsi, 2=Kab/Kota, 3=Kecamatan, 4=Desa/Kelurahan',
    `nama` VARCHAR(150) NOT NULL,
    `kode_pos` VARCHAR(10) DEFAULT NULL,
    PRIMARY KEY (`kode`),
    KEY `idx_wilayah_parent_tingkat` (`parent_kode`, `tingkat`, `nama`),
    KEY `idx_wilayah_tingkat_nama` (`tingkat`, `nama`),
    KEY `idx_wilayah_kode_pos` (`kode_pos`),
    KEY `idx_wilayah_nama` (`nama`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. pelanggan (gabungan pelanggan + alamat_pelanggan)
CREATE TABLE IF NOT EXISTS `pelanggan` (
    `id_pelanggan` INT(11) NOT NULL AUTO_INCREMENT,
    `nama_lengkap` VARCHAR(150) DEFAULT NULL,
    `username` VARCHAR(50) NOT NULL,
    `email` VARCHAR(100) DEFAULT NULL,
    `nomor_whatsapp` VARCHAR(30) DEFAULT NULL,
    `password` VARCHAR(255) NOT NULL,
    `foto_profil` VARCHAR(255) DEFAULT NULL,
    `nama_penerima` VARCHAR(150) DEFAULT NULL,
    `kode_wilayah_provinsi` VARCHAR(10) DEFAULT NULL,
    `kode_wilayah_kabupaten` VARCHAR(10) DEFAULT NULL,
    `kode_wilayah_kecamatan` VARCHAR(15) DEFAULT NULL,
    `kode_wilayah_desa` VARCHAR(20) DEFAULT NULL,
    `provinsi` VARCHAR(100) DEFAULT NULL,
    `kabupaten_kota` VARCHAR(100) DEFAULT NULL,
    `kecamatan` VARCHAR(100) DEFAULT NULL,
    `desa_kelurahan` VARCHAR(100) DEFAULT NULL,
    `alamat_lengkap` TEXT DEFAULT NULL,
    `kode_pos` VARCHAR(10) DEFAULT NULL,
    `patokan_lokasi` VARCHAR(255) DEFAULT NULL,
    `keterangan_tambahan` TEXT DEFAULT NULL,
    `latitude` DECIMAL(10,8) DEFAULT NULL,
    `longitude` DECIMAL(11,8) DEFAULT NULL,
    `tanggal_daftar` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id_pelanggan`),
    UNIQUE KEY `uq_pelanggan_username` (`username`),
    KEY `idx_pelanggan_desa` (`kode_wilayah_desa`),
    KEY `idx_pelanggan_kab` (`kode_wilayah_kabupaten`),
    KEY `idx_pelanggan_kec` (`kode_wilayah_kecamatan`),
    CONSTRAINT `fk_pelanggan_wilayah_desa`
        FOREIGN KEY (`kode_wilayah_desa`) REFERENCES `wilayah` (`kode`)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. produk
CREATE TABLE IF NOT EXISTS `produk` (
    `id` INT(11) NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(150) NOT NULL,
    `slug` VARCHAR(150) NOT NULL,
    `category` VARCHAR(100) DEFAULT 'Bibit Pepaya California',
    `price` INT(11) NOT NULL,
    `stock` INT(11) NOT NULL DEFAULT 0,
    `unit` VARCHAR(50) DEFAULT '/ pohon',
    `badge` VARCHAR(50) DEFAULT NULL,
    `is_featured` TINYINT(1) DEFAULT 0,
    `features` TEXT NOT NULL,
    `image_url` VARCHAR(255) DEFAULT NULL,
    `bonus_description` VARCHAR(255) DEFAULT 'Gratis 1 bibit tiap kelipatan 10',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_produk_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. pesanan (header transaksi)
CREATE TABLE IF NOT EXISTS `pesanan` (
    `id` INT(11) NOT NULL AUTO_INCREMENT,
    `order_code` VARCHAR(50) NOT NULL,
    `id_pelanggan` INT(11) DEFAULT NULL,
    `customer_name` VARCHAR(100) NOT NULL,
    `customer_phone` VARCHAR(30) NOT NULL,
    `customer_address` TEXT NOT NULL,
    `latitude` DECIMAL(10,8) DEFAULT NULL,
    `longitude` DECIMAL(11,8) DEFAULT NULL,
    `subtotal` INT(11) NOT NULL DEFAULT 0,
    `shipping_cost` INT(11) NOT NULL DEFAULT 0,
    `shipping_distance_km` DECIMAL(8,2) DEFAULT NULL,
    `shipping_scheme` VARCHAR(150) DEFAULT NULL,
    `shipping_formula` VARCHAR(255) DEFAULT NULL,
    `total_price` INT(11) NOT NULL,
    `payment_method` VARCHAR(50) DEFAULT 'QRIS',
    `payment_status` VARCHAR(50) NOT NULL DEFAULT 'Menunggu Pembayaran',
    `order_status` VARCHAR(50) NOT NULL DEFAULT 'Belum Dibayar',
    `nomor_resi` VARCHAR(100) DEFAULT NULL,
    `keterangan_pelanggan` TEXT DEFAULT NULL,
    `catatan_admin` TEXT DEFAULT NULL,
    `status` ENUM('pending','confirmed','shipping','completed','cancelled') DEFAULT 'pending',
    `confirmed_by` VARCHAR(100) DEFAULT NULL,
    `confirmed_at` DATETIME DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_pesanan_order_code` (`order_code`),
    KEY `idx_pesanan_pelanggan` (`id_pelanggan`),
    KEY `idx_pesanan_status` (`order_status`, `status`),
    KEY `idx_pesanan_created` (`created_at`),
    CONSTRAINT `fk_pesanan_pelanggan`
        FOREIGN KEY (`id_pelanggan`) REFERENCES `pelanggan` (`id_pelanggan`)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. detail_pesanan (rincian item produk per pesanan)
CREATE TABLE IF NOT EXISTS `detail_pesanan` (
    `id` INT(11) NOT NULL AUTO_INCREMENT,
    `pesanan_id` INT(11) NOT NULL,
    `produk_id` INT(11) DEFAULT NULL,
    `nama_produk` VARCHAR(150) NOT NULL,
    `jumlah` INT(11) NOT NULL,
    `jumlah_bonus` INT(11) NOT NULL DEFAULT 0,
    `harga_satuan` INT(11) NOT NULL,
    `subtotal` INT(11) NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_detail_pesanan_id` (`pesanan_id`),
    KEY `idx_detail_produk_id` (`produk_id`),
    CONSTRAINT `fk_detail_pesanan`
        FOREIGN KEY (`pesanan_id`) REFERENCES `pesanan` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_detail_produk`
        FOREIGN KEY (`produk_id`) REFERENCES `produk` (`id`)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. pembayaran (gabungan pembayaran + bukti_pembayaran + transaksi_pembayaran)
CREATE TABLE IF NOT EXISTS `pembayaran` (
    `id` INT(11) NOT NULL AUTO_INCREMENT,
    `order_id` INT(11) NOT NULL,
    `metode_pembayaran` VARCHAR(50) NOT NULL,
    `jumlah_pembayaran` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `nominal_dibayar` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `currency` VARCHAR(10) NOT NULL DEFAULT 'IDR',
    `nama_file` VARCHAR(255) DEFAULT NULL,
    `bukti_pembayaran` VARCHAR(500) DEFAULT NULL,
    `tipe_file` VARCHAR(50) DEFAULT NULL,
    `status_verifikasi` VARCHAR(50) NOT NULL DEFAULT 'Menunggu Verifikasi',
    `catatan_admin` TEXT DEFAULT NULL,
    `diverifikasi_oleh` INT(11) DEFAULT NULL,
    `tanggal_verifikasi` DATETIME DEFAULT NULL,
    `tanggal_pembayaran` DATETIME DEFAULT NULL,
    `gateway_order_id` VARCHAR(150) DEFAULT NULL,
    `transaction_id` VARCHAR(150) DEFAULT NULL,
    `qr_code_url` TEXT DEFAULT NULL,
    `qr_string` TEXT DEFAULT NULL,
    `fraud_status` VARCHAR(50) DEFAULT NULL,
    `expired_at` DATETIME DEFAULT NULL,
    `signature_key` VARCHAR(255) DEFAULT NULL,
    `raw_response` LONGTEXT DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_pembayaran_order` (`order_id`),
    KEY `idx_pembayaran_status` (`status_verifikasi`),
    KEY `idx_pembayaran_admin` (`diverifikasi_oleh`),
    KEY `idx_pembayaran_gateway_order` (`gateway_order_id`),
    KEY `idx_pembayaran_tx` (`transaction_id`),
    CONSTRAINT `fk_pembayaran_pesanan`
        FOREIGN KEY (`order_id`) REFERENCES `pesanan` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_pembayaran_admin`
        FOREIGN KEY (`diverifikasi_oleh`) REFERENCES `admin` (`id`)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. tarif_ongkir (gabungan tarif_ongkir jarak + skema_ongkir_armada)
CREATE TABLE IF NOT EXISTS `tarif_ongkir` (
    `id` INT(11) NOT NULL AUTO_INCREMENT,
    `jenis_tarif` ENUM('armada','jarak') NOT NULL DEFAULT 'jarak',
    `label` VARCHAR(100) NOT NULL,
    `armada` VARCHAR(100) NOT NULL DEFAULT '',
    `min_km` DECIMAL(8,2) NOT NULL DEFAULT 0.00,
    `max_km` DECIMAL(8,2) NOT NULL DEFAULT 0.00,
    `min_qty` INT(11) NOT NULL DEFAULT 1,
    `max_qty` INT(11) DEFAULT NULL,
    `tipe_hitung` ENUM('per_bibit','per_km','flat','kontak_admin') NOT NULL DEFAULT 'flat',
    `cost` INT(11) NOT NULL DEFAULT 0,
    `tarif_minimum` INT(11) NOT NULL DEFAULT 0,
    `max_radius_km` DECIMAL(8,2) DEFAULT NULL,
    `tarif_lebih_per_km` INT(11) NOT NULL DEFAULT 0,
    `keterangan` VARCHAR(255) NOT NULL DEFAULT '',
    `is_contact_admin` TINYINT(1) NOT NULL DEFAULT 0,
    `status_aktif` TINYINT(1) NOT NULL DEFAULT 1,
    `sort_order` INT(11) NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_tarif_jenis_aktif` (`jenis_tarif`, `status_aktif`, `sort_order`),
    KEY `idx_tarif_qty` (`jenis_tarif`, `status_aktif`, `min_qty`, `max_qty`),
    KEY `idx_tarif_km` (`jenis_tarif`, `min_km`, `max_km`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 9. pengaturan (gabungan pengaturan + metode_pembayaran + pengaturan_pembayaran)
CREATE TABLE IF NOT EXISTS `pengaturan` (
    `setting_key` VARCHAR(100) NOT NULL,
    `setting_value` LONGTEXT DEFAULT NULL,
    `setting_group` VARCHAR(50) NOT NULL DEFAULT 'umum',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`setting_key`),
    KEY `idx_pengaturan_group` (`setting_group`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 10. ulasan
CREATE TABLE IF NOT EXISTS `ulasan` (
    `id` INT(11) NOT NULL AUTO_INCREMENT,
    `id_pelanggan` INT(11) DEFAULT NULL,
    `produk_id` INT(11) DEFAULT NULL,
    `customer_name` VARCHAR(100) NOT NULL,
    `customer_role` VARCHAR(100) DEFAULT 'Pembeli Terverifikasi',
    `product_name` VARCHAR(100) DEFAULT NULL,
    `rating` TINYINT(3) UNSIGNED NOT NULL,
    `comment` TEXT NOT NULL,
    `photo_path` VARCHAR(255) DEFAULT NULL,
    `is_approved` TINYINT(1) DEFAULT 1,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_ulasan_approved` (`is_approved`, `created_at`),
    KEY `idx_ulasan_pelanggan` (`id_pelanggan`),
    KEY `idx_ulasan_produk` (`produk_id`),
    CONSTRAINT `fk_ulasan_pelanggan`
        FOREIGN KEY (`id_pelanggan`) REFERENCES `pelanggan` (`id_pelanggan`)
        ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `fk_ulasan_produk`
        FOREIGN KEY (`produk_id`) REFERENCES `produk` (`id`)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 11. riwayat (gabungan riwayat_status_pesanan + riwayat_stok)
CREATE TABLE IF NOT EXISTS `riwayat` (
    `id` INT(11) NOT NULL AUTO_INCREMENT,
    `jenis_riwayat` ENUM('pesanan','stok') NOT NULL,
    `pesanan_id` INT(11) DEFAULT NULL,
    `produk_id` INT(11) DEFAULT NULL,
    `tipe` VARCHAR(30) NOT NULL DEFAULT 'status',
    `jumlah` INT(11) DEFAULT NULL,
    `nilai_lama` VARCHAR(100) DEFAULT NULL,
    `nilai_baru` VARCHAR(100) DEFAULT NULL,
    `referensi` VARCHAR(100) DEFAULT NULL,
    `keterangan` TEXT DEFAULT NULL,
    `diubah_oleh` VARCHAR(100) DEFAULT 'Sistem',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_riwayat_jenis_created` (`jenis_riwayat`, `created_at`),
    KEY `idx_riwayat_pesanan` (`pesanan_id`),
    KEY `idx_riwayat_produk` (`produk_id`),
    KEY `idx_riwayat_referensi` (`referensi`, `tipe`),
    CONSTRAINT `fk_riwayat_pesanan`
        FOREIGN KEY (`pesanan_id`) REFERENCES `pesanan` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_riwayat_produk`
        FOREIGN KEY (`produk_id`) REFERENCES `produk` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;
