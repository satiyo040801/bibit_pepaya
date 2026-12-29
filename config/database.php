<?php
/**
 * Database Configuration
 * BaleBibit Web Application
 */

/**
 * Mengambil nilai environment variable dengan aman (getenv, $_ENV, $_SERVER)
 */
if (!function_exists('getEnvConfig')) {
    function getEnvConfig(string $key, string $default = ''): string {
        $val = getenv($key);
        if ($val !== false && $val !== '') {
            return (string) $val;
        }
        if (isset($_ENV[$key]) && $_ENV[$key] !== '') {
            return (string) $_ENV[$key];
        }
        if (isset($_SERVER[$key]) && $_SERVER[$key] !== '') {
            return (string) $_SERVER[$key];
        }
        return $default;
    }
}

define('DB_HOST', getEnvConfig('DB_HOST', 'localhost'));
define('DB_PORT', getEnvConfig('DB_PORT', '3306'));
define('DB_NAME', getEnvConfig('DB_NAME', 'balebibit'));
define('DB_USER', getEnvConfig('DB_USER', 'root'));
define('DB_PASS', getEnvConfig('DB_PASS', ''));
define('DB_CHARSET', getEnvConfig('DB_CHARSET', 'utf8mb4'));

// Sinkronkan zona waktu aplikasi ke Waktu Indonesia Tengah (WITA - UTC+8)
date_default_timezone_set('Asia/Makassar');

/**
 * Mendapatkan koneksi PDO MySQL
 * @return PDO|null
 */
function getDBConnection() {
    static $pdo = null;

    if ($pdo !== null) {
        return $pdo;
    }

    $dsn = "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET;
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => true,
    ];

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        $pdo->exec("SET time_zone = '+08:00'");
        return $pdo;
    } catch (PDOException $e) {
        // Log error jika diperlukan, return null agar aplikasi tetap berjalan dengan fallback
        error_log("Database Connection Error: " . $e->getMessage());
        return null;
    }
}

/**
 * Menghasilkan klausul kondisi SQL boolean untuk menentukan apakah pesanan masuk ke perhitungan total omset:
 * 1. Pesanan Baru / Masuk: Omset TIDAK bertambah selama statusnya masih 'Belum Dibayar'.
 * 2. Non-COD (QRIS / Transfer): Omset bertambah setelah status pesanan diubah dari 'Belum Dibayar' (misal: 'Diproses', 'Dikirim', 'Selesai'), dan bukan Ditolak/Dibatalkan.
 * 3. COD (Bayar di Tempat): Omset HANYA bertambah jika status pesanan sudah 'Selesai'.
 *
 * @param string $alias Prefix alias tabel (misal: 'p' atau '')
 * @return string Klausul kondisi SQL
 */
function getOrderOmsetSqlCondition(string $alias = 'p'): string {
    $p = ($alias !== '') ? (rtrim($alias, '.') . '.') : '';
    return "(
        ({$p}payment_method = 'COD' AND ({$p}order_status IN ('Selesai', 'Pesanan Selesai') OR {$p}status = 'completed'))
        OR
        ({$p}payment_method != 'COD' 
         AND (
             ({$p}order_status NOT IN ('Belum Dibayar', 'Menunggu Pembayaran', 'Ditolak', 'Dibatalkan', 'Pesanan Dibatalkan', 'Menunggu Konfirmasi Pembatalan') 
              AND {$p}status NOT IN ('pending', 'cancelled') 
              AND {$p}payment_status NOT IN ('Ditolak', 'Dibatalkan'))
             OR {$p}payment_status = 'Berhasil'
         ))
    )";
}

/**
 * Memeriksa apakah data baris pesanan (array PHP) valid dihitung ke dalam omset.
 *
 * @param array $order
 * @return bool
 */
function isOrderCountedInOmset(array $order): bool {
    $method = strtoupper(trim($order['payment_method'] ?? 'QRIS'));
    $orderStatus = trim($order['order_status'] ?? 'Belum Dibayar');
    $status = trim($order['status'] ?? 'pending');
    $payStatus = trim($order['payment_status'] ?? 'Belum Dibayar');

    if ($method === 'COD') {
        return in_array($orderStatus, ['Selesai', 'Pesanan Selesai'], true) || $status === 'completed';
    }

    if (in_array($orderStatus, ['Ditolak', 'Dibatalkan', 'Pesanan Dibatalkan', 'Menunggu Konfirmasi Pembatalan'], true) || $status === 'cancelled' || in_array($payStatus, ['Ditolak', 'Dibatalkan'], true)) {
        return false;
    }

    if ($payStatus === 'Berhasil') {
        return true;
    }

    return !in_array($orderStatus, ['Belum Dibayar', 'Menunggu Pembayaran', 'Menunggu Konfirmasi Pembatalan'], true) && !in_array($status, ['pending', 'cancelled'], true);
}

/**
 * Memeriksa apakah suatu pesanan masih dalam batas waktu dan status yang diizinkan untuk dibatalkan.
 * Aturan:
 * 1. Status pesanan masih 'Belum Dibayar' (atau 'pending' / 'Menunggu Pembayaran').
 * 2. Waktu sejak dibuat belum melebihi 10 menit (600 detik).
 * 3. Jika sudah berstatus 'Menunggu Konfirmasi Pembatalan', tidak dapat dibatalkan ulang.
 *
 * @param array $order Data baris pesanan
 * @param int $maxMinutes Batas waktu pembatalan dalam menit (default: 10)
 * @return array ['can_cancel' => bool, 'remaining_seconds' => int, 'reason' => string]
 */
function canCancelOrder(array $order, int $maxMinutes = 10): array {
    $orderStatus = trim($order['order_status'] ?? 'Belum Dibayar');
    $status = trim($order['status'] ?? 'pending');

    // Jika sudah mengajukan pembatalan dan menunggu konfirmasi admin
    if ($orderStatus === 'Menunggu Konfirmasi Pembatalan') {
        return [
            'can_cancel' => false,
            'remaining_seconds' => 0,
            'reason' => 'Pengajuan pembatalan untuk pesanan ini telah terkirim dan sedang menunggu konfirmasi admin.'
        ];
    }

    // Jika sudah dibatalkan sebelumnya
    if (in_array($orderStatus, ['Dibatalkan', 'Pesanan Dibatalkan', 'Ditolak'], true) || $status === 'cancelled') {
        return [
            'can_cancel' => false,
            'remaining_seconds' => 0,
            'reason' => 'Pesanan ini sudah dibatalkan atau ditolak.'
        ];
    }

    // Jika sudah diproses, dikirim, atau selesai
    $lockedStatuses = ['Diproses', 'Pembayaran Berhasil', 'Pesanan Diproses', 'Dikirim', 'Sedang Dikirim', 'Selesai', 'Pesanan Selesai'];
    if (in_array($orderStatus, $lockedStatuses, true) || in_array($status, ['confirmed', 'shipping', 'completed'], true)) {
        return [
            'can_cancel' => false,
            'remaining_seconds' => 0,
            'reason' => "Pesanan berstatus '{$orderStatus}' sudah diproses oleh kebun dan tidak dapat dibatalkan lagi."
        ];
    }

    // Gunakan elapsed_seconds dari query SQL jika tersedia (100% presisi server clock)
    if (isset($order['elapsed_seconds']) && is_numeric($order['elapsed_seconds'])) {
        $elapsedSeconds = intval($order['elapsed_seconds']);
    } else {
        $createdAtStr = $order['created_at'] ?? '';
        if (empty($createdAtStr)) {
            return [
                'can_cancel' => false,
                'remaining_seconds' => 0,
                'reason' => 'Waktu pembuatan pesanan tidak valid.'
            ];
        }

        $createdTimestamp = strtotime($createdAtStr);
        $currentTimestamp = time();
        $elapsedSeconds = max(0, $currentTimestamp - $createdTimestamp);
    }

    $maxSeconds = $maxMinutes * 60; // 10 * 60 = 600 detik
    $remainingSeconds = max(0, $maxSeconds - $elapsedSeconds);

    if ($remainingSeconds <= 0) {
        return [
            'can_cancel' => false,
            'remaining_seconds' => 0,
            'reason' => "Batas waktu pembatalan mandiri ({$maxMinutes} menit) telah berakhir. Pesanan sedang diproses dan tidak dapat dibatalkan secara mandiri. Silakan hubungi admin jika membutuhkan bantuan."
        ];
    }

    return [
        'can_cancel' => true,
        'remaining_seconds' => $remainingSeconds,
        'reason' => ''
    ];
}

/**
 * Ambil nilai pengaturan dari tabel `pengaturan`.
 */
function getSettingValue(?PDO $db, string $key, $default = null) {
    if (!$db) return $default;
    try {
        $stmt = $db->prepare("SELECT setting_value FROM pengaturan WHERE setting_key = :k LIMIT 1");
        $stmt->execute([':k' => $key]);
        $val = $stmt->fetchColumn();
        return ($val !== false) ? $val : $default;
    } catch (Exception $e) {
        return $default;
    }
}

/**
 * Simpan/perbarui nilai pengaturan di tabel `pengaturan`.
 */
function setSettingValue(PDO $db, string $key, $value, string $group = 'umum'): bool {
    $stmt = $db->prepare("
        INSERT INTO pengaturan (setting_key, setting_value, setting_group, updated_at)
        VALUES (:k, :v, :g, NOW())
        ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), setting_group = VALUES(setting_group), updated_at = NOW()
    ");
    return $stmt->execute([':k' => $key, ':v' => $value, ':g' => $group]);
}

/**
 * Ambil daftar metode pembayaran dari `pengaturan` (`setting_key = 'payment_methods'`).
 */
function getPaymentMethods(?PDO $db, bool $onlyActive = false): array {
    $raw = getSettingValue($db, 'payment_methods', '[]');
    $methods = json_decode((string) $raw, true);
    if (!is_array($methods)) {
        return [];
    }
    if ($onlyActive) {
        $methods = array_values(array_filter($methods, fn($m) => (int) ($m['status_aktif'] ?? 0) === 1));
    }
    return $methods;
}

/**
 * Simpan daftar metode pembayaran ke `pengaturan` (`setting_key = 'payment_methods'`).
 */
function savePaymentMethods(PDO $db, array $methods): bool {
    return setSettingValue($db, 'payment_methods', json_encode(array_values($methods), JSON_UNESCAPED_UNICODE), 'pembayaran');
}

/**
 * Format alamat lengkap pelanggan dari baris tabel `pelanggan`.
 */
function formatCustomerFullAddress(array $p): string {
    $parts = [];
    $jalan = trim((string) ($p['alamat_lengkap'] ?? ($p['full_address'] ?? '')));
    if ($jalan !== '') $parts[] = $jalan;
    if (!empty($p['desa_kelurahan'])) $parts[] = 'Desa/Kel. ' . trim((string) $p['desa_kelurahan']);
    if (!empty($p['kecamatan'])) $parts[] = 'Kec. ' . trim((string) $p['kecamatan']);
    if (!empty($p['kabupaten_kota'])) $parts[] = trim((string) $p['kabupaten_kota']);
    if (!empty($p['provinsi'])) $parts[] = trim((string) $p['provinsi']);
    if (!empty($p['kode_pos'])) $parts[] = trim((string) $p['kode_pos']);
    $patokan = trim((string) ($p['patokan_lokasi'] ?? ($p['address_landmark'] ?? '')));
    if ($patokan !== '') {
        $parts[] = '(Patokan: ' . $patokan . ')';
    }
    return implode(', ', $parts);
}

/**
 * Helper kompatibilitas: apakah baris `pelanggan` memiliki alamat tersimpan.
 */
function customerHasAddress(array $p): bool {
    return trim((string) ($p['alamat_lengkap'] ?? '')) !== '';
}

/**
 * Membatalkan secara otomatis pesanan QRIS yang telah melewati batas 5 menit tanpa bukti pembayaran.
 * Sesuai aturan: Pesanan dalam metode pembayaran via QRIS dibatasi pengiriman bukti pembayarannya maksimal 5 menit,
 * jika lebih dari 5 menit maka pesanan akan batal sendiri secara otomatis oleh sistem.
 *
 * @param PDO $db
 * @param int|string|null $orderIdOrCode
 * @return int Jumlah pesanan yang dibatalkan
 */
function autoCancelExpiredQrisOrders(PDO $db, $orderIdOrCode = null): int {
    if (!$db) return 0;

    try {
        $sql = "
            SELECT o.id, o.order_code, o.order_status, o.created_at,
                   dp.produk_id AS product_id, dp.jumlah AS quantity,
                   TIMESTAMPDIFF(SECOND, o.created_at, NOW()) AS elapsed_seconds
            FROM pesanan o
            LEFT JOIN (
                SELECT pesanan_id, MIN(produk_id) AS produk_id, SUM(jumlah) AS jumlah
                FROM detail_pesanan
                GROUP BY pesanan_id
            ) dp ON o.id = dp.pesanan_id
            LEFT JOIN (
                SELECT order_id, COUNT(*) AS total_proof
                FROM pembayaran
                WHERE bukti_pembayaran IS NOT NULL AND bukti_pembayaran != ''
                GROUP BY order_id
            ) bp ON o.id = bp.order_id
            WHERE LOWER(o.payment_method) LIKE '%qris%'
              AND o.order_status NOT IN ('Dibatalkan', 'Pesanan Dibatalkan', 'Ditolak', 'Diproses', 'Pembayaran Berhasil', 'Dikirim', 'Sedang Dikirim', 'Selesai', 'Pesanan Selesai')
              AND o.status NOT IN ('cancelled', 'confirmed', 'shipping', 'completed')
              AND (bp.total_proof IS NULL OR bp.total_proof = 0)
              AND TIMESTAMPDIFF(SECOND, o.created_at, NOW()) > 300
        ";

        $params = [];
        if ($orderIdOrCode !== null) {
            if (is_numeric($orderIdOrCode) && intval($orderIdOrCode) > 0) {
                $sql .= " AND o.id = :oid";
                $params[':oid'] = intval($orderIdOrCode);
            } else {
                $sql .= " AND o.order_code = :ocode";
                $params[':ocode'] = trim($orderIdOrCode);
            }
        }

        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $expiredOrders = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (empty($expiredOrders)) {
            return 0;
        }

        $cancelledCount = 0;
        foreach ($expiredOrders as $order) {
            $db->beginTransaction();

            // 1. Update Pesanan menjadi Dibatalkan
            $stmtUp = $db->prepare("
                UPDATE pesanan 
                SET order_status = 'Dibatalkan',
                    status = 'cancelled',
                    payment_status = 'Kadaluarsa (Melebihi 5 Menit)',
                    catatan_admin = CONCAT(COALESCE(catatan_admin, ''), ' [Dibatalkan otomatis oleh sistem: Batas waktu pembayaran QRIS (5 menit) telah berakhir tanpa bukti pembayaran]'),
                    updated_at = NOW()
                WHERE id = :id AND order_status NOT IN ('Dibatalkan', 'Pesanan Dibatalkan', 'Ditolak')
            ");
            $stmtUp->execute([':id' => $order['id']]);

            // 2. Update Pembayaran
            $stmtPay = $db->prepare("
                UPDATE pembayaran 
                SET status_verifikasi = 'Kadaluarsa / Dibatalkan',
                    updated_at = NOW()
                WHERE order_id = :id
            ");
            $stmtPay->execute([':id' => $order['id']]);

            // 3. Catat Riwayat Status
            $stmtHist = $db->prepare("
                INSERT INTO riwayat (jenis_riwayat, pesanan_id, tipe, nilai_lama, nilai_baru, referensi, keterangan, diubah_oleh)
                VALUES ('pesanan', :oid, 'status', :prev, 'Dibatalkan', :ref, 'Pesanan dibatalkan otomatis oleh sistem karena bukti pembayaran QRIS tidak dikirimkan dalam batas waktu 5 menit.', 'Sistem (Otomatis)')
            ");
            $stmtHist->execute([
                ':oid'  => $order['id'],
                ':prev' => $order['order_status'],
                ':ref'  => $order['order_code'],
            ]);

            // 4. Pulihkan stok jika sempat dipotong
            $stmtStockOut = $db->prepare("
                SELECT produk_id, jumlah
                FROM riwayat
                WHERE jenis_riwayat = 'stok' AND referensi = :ref AND tipe = 'out'
            ");
            $stmtStockOut->execute([':ref' => $order['order_code']]);
            $stockOuts = $stmtStockOut->fetchAll(PDO::FETCH_ASSOC);

            foreach ($stockOuts as $stockOut) {
                $pid = intval($stockOut['produk_id']);
                $returnQty = intval($stockOut['jumlah']);
                if ($pid <= 0 || $returnQty <= 0) continue;

                $stmtRestock = $db->prepare("UPDATE produk SET stock = stock + :qty WHERE id = :pid");
                $stmtRestock->execute([':qty' => $returnQty, ':pid' => $pid]);

                $stmtCurStock = $db->prepare("SELECT stock FROM produk WHERE id = :pid");
                $stmtCurStock->execute([':pid' => $pid]);
                $currentStock = intval($stmtCurStock->fetchColumn());

                $stmtLogRestock = $db->prepare("
                    INSERT INTO riwayat (jenis_riwayat, pesanan_id, produk_id, tipe, jumlah, nilai_lama, nilai_baru, referensi, keterangan, diubah_oleh)
                    VALUES ('stok', :oid, :pid, 'in', :qty, :prev_stock, :curr_stock, :ref, :note, 'Sistem (Otomatis)')
                ");
                $stmtLogRestock->execute([
                    ':oid'        => $order['id'],
                    ':pid'        => $pid,
                    ':qty'        => $returnQty,
                    ':prev_stock' => (string) ($currentStock - $returnQty),
                    ':curr_stock' => (string) $currentStock,
                    ':ref'        => $order['order_code'],
                    ':note'       => "Pengembalian stok pesanan QRIS #{$order['order_code']} kadaluarsa (5 menit)"
                ]);
            }

            $db->commit();
            $cancelledCount++;
        }

        return $cancelledCount;
    } catch (Exception $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        error_log("autoCancelExpiredQrisOrders error: " . $e->getMessage());
        return 0;
    }
}

/**
 * Mengecek status dan sisa waktu pembayaran QRIS (Maksimal 5 Menit = 300 Detik).
 *
 * @param array $order Data baris pesanan
 * @return array
 */
function getQrisPaymentLimitInfo(array $order): array {
    $method = strtolower($order['payment_method'] ?? '');
    $isQris = str_contains($method, 'qris');
    $orderStatus = trim($order['order_status'] ?? 'Belum Dibayar');
    $status = trim($order['status'] ?? 'pending');
    $hasProof = !empty($order['bukti_path']) || !empty($order['id_bukti']) || !empty($order['bukti_pembayaran']);

    if (!$isQris) {
        return [
            'is_qris' => false,
            'is_expired' => false,
            'remaining_seconds' => 0,
            'has_proof' => $hasProof,
            'message' => ''
        ];
    }

    // Jika pesanan sudah dibatalkan atau ditolak
    if (in_array($orderStatus, ['Dibatalkan', 'Pesanan Dibatalkan', 'Ditolak'], true) || $status === 'cancelled') {
        return [
            'is_qris' => true,
            'is_expired' => true,
            'remaining_seconds' => 0,
            'has_proof' => $hasProof,
            'message' => 'Pesanan QRIS ini telah dibatalkan.'
        ];
    }

    // Jika bukti sudah diunggah atau pesanan sudah dikonfirmasi/diproses
    if ($hasProof || in_array($orderStatus, ['Diproses', 'Pembayaran Berhasil', 'Dikirim', 'Selesai'], true)) {
        return [
            'is_qris' => true,
            'is_expired' => false,
            'remaining_seconds' => 0,
            'has_proof' => true,
            'message' => 'Bukti pembayaran QRIS telah diunggah atau pesanan sedang diproses.'
        ];
    }

    $elapsedSeconds = isset($order['elapsed_seconds']) && is_numeric($order['elapsed_seconds'])
        ? intval($order['elapsed_seconds'])
        : max(0, time() - strtotime($order['created_at'] ?? 'now'));

    $maxSeconds = 300; // 5 menit
    $remainingSeconds = max(0, $maxSeconds - $elapsedSeconds);
    $isExpired = ($remainingSeconds <= 0);

    return [
        'is_qris' => true,
        'is_expired' => $isExpired,
        'elapsed_seconds' => $elapsedSeconds,
        'remaining_seconds' => $remainingSeconds,
        'has_proof' => false,
        'message' => $isExpired
            ? 'Batas waktu pembayaran QRIS (5 menit) telah berakhir. Pesanan batal otomatis.'
            : 'Sisa batas waktu pembayaran QRIS: ' . sprintf('%02d:%02d', floor($remainingSeconds / 60), $remainingSeconds % 60)
    ];
}



