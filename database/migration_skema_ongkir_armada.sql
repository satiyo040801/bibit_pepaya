-- =====================================================================
-- MIGRASI: Skema Ongkos Kirim Multi-Parameter (Jumlah Bibit x Jarak)
-- BaleBibit - Idempotent (aman dijalankan berulang kali)
-- =====================================================================

-- 1. Tabel skema tarif armada berdasarkan jumlah bibit
CREATE TABLE IF NOT EXISTS `skema_ongkir_armada` (
    `id`                 INT AUTO_INCREMENT PRIMARY KEY,
    `nama_tingkatan`     VARCHAR(100) NOT NULL COMMENT 'Nama tampilan, mis. Muatan Kecil',
    `armada`             VARCHAR(100) NOT NULL DEFAULT '' COMMENT 'Jenis kendaraan, mis. Motor / Pick-up',
    `min_qty`            INT NOT NULL DEFAULT 1 COMMENT 'Batas bawah jumlah bibit (inklusif)',
    `max_qty`            INT NULL DEFAULT NULL COMMENT 'Batas atas jumlah bibit (inklusif). NULL = tak terbatas',
    `tipe_hitung`        ENUM('per_bibit','per_km','flat','kontak_admin') NOT NULL DEFAULT 'per_km',
    `tarif_satuan`       INT NOT NULL DEFAULT 0 COMMENT 'Rp per bibit / Rp per km / Rp flat',
    `tarif_minimum`      INT NOT NULL DEFAULT 0 COMMENT 'Ongkir minimum (lantai harga). 0 = tanpa minimum',
    `max_radius_km`      DECIMAL(8,2) NULL DEFAULT NULL COMMENT 'Radius tercakup tarif dasar. NULL = tanpa batas',
    `tarif_lebih_per_km` INT NOT NULL DEFAULT 0 COMMENT 'Rp/km untuk jarak di atas radius. 0 = konfirmasi admin',
    `keterangan`         VARCHAR(255) NOT NULL DEFAULT '',
    `status_aktif`       TINYINT(1) NOT NULL DEFAULT 1,
    `sort_order`         INT NOT NULL DEFAULT 0,
    `created_at`         TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`         TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY `idx_qty_aktif` (`status_aktif`, `min_qty`, `max_qty`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Cache hasil perhitungan jarak (konsistensi harga kutipan vs pesanan & hemat panggilan API peta)
CREATE TABLE IF NOT EXISTS `cache_jarak_ongkir` (
    `cache_key`    CHAR(40) PRIMARY KEY,
    `distance_km`  DECIMAL(8,2) NOT NULL,
    `duration`     VARCHAR(50) NOT NULL DEFAULT '',
    `provider`     VARCHAR(100) NOT NULL DEFAULT '',
    `dest_lat`     DECIMAL(10,8) NULL,
    `dest_lng`     DECIMAL(11,8) NULL,
    `created_at`   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY `idx_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Data awal (hanya jika tabel masih kosong)
INSERT INTO `skema_ongkir_armada`
    (`nama_tingkatan`, `armada`, `min_qty`, `max_qty`, `tipe_hitung`, `tarif_satuan`, `tarif_minimum`, `max_radius_km`, `tarif_lebih_per_km`, `keterangan`, `sort_order`)
SELECT * FROM (
    SELECT 'Muatan Kecil' AS a, 'Motor / Kurir' AS b, 1 AS c, 100 AS d, 'per_bibit' AS e, 500 AS f, 0 AS g, 10.00 AS h, 5000 AS i,
           'Rp 500 per bibit untuk radius 10 km. Lebih dari 10 km: +Rp 5.000 per km.' AS j, 1 AS k
    UNION ALL
    SELECT 'Muatan Sedang', 'Pick-up Kecil', 101, 300, 'per_km', 5000, 50000, NULL, 0,
           'Rp 5.000 per km, minimum Rp 50.000 (setara ongkir 100 bibit).', 2
    UNION ALL
    SELECT 'Muatan Besar', 'Pick-up L300', 301, 1000, 'per_km', 7500, 75000, NULL, 0,
           'Rp 7.500 per km, minimum Rp 75.000.', 3
    UNION ALL
    SELECT 'Muatan Partai Besar', 'Truk (Sewa Khusus)', 1001, NULL, 'kontak_admin', 0, 0, NULL, 0,
           'Di atas 1.000 bibit: biaya armada dikonfirmasi admin via WhatsApp.', 4
) AS seed
WHERE NOT EXISTS (SELECT 1 FROM `skema_ongkir_armada`);
