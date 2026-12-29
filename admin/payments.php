<?php
/**
 * Admin: Manajemen Pembayaran Manual (Transfer Bank, QRIS, & COD)
 * Sesuai Dokumen Spesifikasi Sistem Pembayaran BaleBibit
 */

require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../services/WhatsAppService.php';

$pageTitle = 'Manajemen Pembayaran';
$currentPage = 'payments';

$db = getDBConnection();
if ($db) {
    autoCancelExpiredQrisOrders($db);
}
$message = '';
$messageType = '';
$waService = new WhatsAppService($db);

$adminName = $_SESSION['admin_name'] ?? 'Admin';
$adminId = $_SESSION['admin_id'] ?? 1;

// ==========================================================
// 1. Handle Form Actions (POST)
// ==========================================================
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && $db) {
    $action = $_POST['action'] ?? '';

    // --- A. Konfirmasi Pembayaran (Transfer Bank & QRIS) ---
    if ($action === 'confirm_payment') {
        $orderId = intval($_POST['order_id'] ?? 0);
        $proofId = intval($_POST['proof_id'] ?? 0);

        try {
            $db->beginTransaction();

            // Ambil data pesanan beserta rincian item dari `detail_pesanan`
            $stmtOrder = $db->prepare("
                SELECT o.*, dp.produk_id AS product_id, dp.nama_produk AS product_name, dp.jumlah AS quantity
                FROM pesanan o
                LEFT JOIN (
                    SELECT pesanan_id, MIN(produk_id) AS produk_id,
                           GROUP_CONCAT(nama_produk SEPARATOR ', ') AS nama_produk,
                           SUM(jumlah) AS jumlah
                    FROM detail_pesanan GROUP BY pesanan_id
                ) dp ON o.id = dp.pesanan_id
                WHERE o.id = :id
            ");
            $stmtOrder->execute([':id' => $orderId]);
            $orderData = $stmtOrder->fetch();

            if (!$orderData) {
                throw new Exception("Data pesanan tidak ditemukan.");
            }

            // Syarat F: Cek ketersediaan stok kembali sebelum pesanan dikonfirmasi dan kurangi stok
            $stmtCheckLog = $db->prepare("SELECT id FROM riwayat WHERE jenis_riwayat = 'stok' AND referensi = :ref AND tipe = 'out' LIMIT 1");
            $stmtCheckLog->execute([':ref' => $orderData['order_code']]);
            if (!$stmtCheckLog->fetch()) {
                $stmtItems = $db->prepare("SELECT produk_id, jumlah FROM detail_pesanan WHERE pesanan_id = :oid AND produk_id IS NOT NULL");
                $stmtItems->execute([':oid' => $orderId]);
                foreach ($stmtItems->fetchAll(PDO::FETCH_ASSOC) as $item) {
                    $stmtProd = $db->prepare("SELECT id, name, stock FROM produk WHERE id = :pid FOR UPDATE");
                    $stmtProd->execute([':pid' => $item['produk_id']]);
                    $prodData = $stmtProd->fetch(PDO::FETCH_ASSOC);

                    if ($prodData) {
                        $deductQty = intval($item['jumlah']);
                        if ($prodData['stock'] < $deductQty) {
                            throw new Exception("Stok bibit '{$prodData['name']}' tidak mencukupi untuk memverifikasi pesanan ini. Stok saat ini: {$prodData['stock']} unit, dibutuhkan: {$deductQty} unit.");
                        }

                        $newStock = $prodData['stock'] - $deductQty;
                        $db->prepare("UPDATE produk SET stock = :new_stock WHERE id = :pid")->execute([':new_stock' => $newStock, ':pid' => $prodData['id']]);

                        $db->prepare("
                            INSERT INTO riwayat (jenis_riwayat, pesanan_id, produk_id, tipe, jumlah, nilai_lama, nilai_baru, referensi, keterangan, diubah_oleh)
                            VALUES ('stok', :oid, :pid, 'out', :qty, :prev_stock, :curr_stock, :ref, :note, :oleh)
                        ")->execute([
                            ':oid' => $orderId,
                            ':pid' => $prodData['id'],
                            ':qty' => $deductQty,
                            ':prev_stock' => (string) $prodData['stock'],
                            ':curr_stock' => (string) $newStock,
                            ':ref' => $orderData['order_code'],
                            ':note' => "Pengurangan stok otomatis setelah pembayaran pesanan #{$orderData['order_code']} diverifikasi ({$orderData['customer_name']})",
                            ':oleh' => $adminName
                        ]);
                    }
                }
            }

            // Update status pesanan
            $stmt = $db->prepare("
                UPDATE pesanan 
                SET payment_status = 'Berhasil', 
                    status = 'confirmed', 
                    order_status = 'Diproses',
                    confirmed_by = :admin_name, 
                    confirmed_at = NOW() 
                WHERE id = :id
            ");
            $stmt->execute([':admin_name' => $adminName, ':id' => $orderId]);

            // Catat ke riwayat status
            $stmtHist = $db->prepare("
                INSERT INTO riwayat (jenis_riwayat, pesanan_id, tipe, nilai_lama, nilai_baru, referensi, keterangan, diubah_oleh)
                VALUES ('pesanan', :order_id, 'status', 'Belum Dibayar', 'Diproses', :ref, 'Pembayaran diverifikasi oleh admin', :diubah_oleh)
            ");
            $stmtHist->execute([':order_id' => $orderId, ':ref' => $orderData['order_code'], ':diubah_oleh' => $adminName]);

            // Update tabel pembayaran
            if ($proofId > 0) {
                $stmtProof = $db->prepare("
                    UPDATE pembayaran
                    SET status_verifikasi = 'Berhasil',
                        nominal_dibayar = jumlah_pembayaran,
                        diverifikasi_oleh = :admin_id,
                        tanggal_verifikasi = NOW(),
                        updated_at = NOW()
                    WHERE id = :proof_id
                ");
                $stmtProof->execute([':admin_id' => $adminId, ':proof_id' => $proofId]);
            } else {
                $stmtProof = $db->prepare("
                    UPDATE pembayaran
                    SET status_verifikasi = 'Berhasil',
                        nominal_dibayar = jumlah_pembayaran,
                        diverifikasi_oleh = :admin_id,
                        tanggal_verifikasi = NOW(),
                        updated_at = NOW()
                    WHERE order_id = :order_id
                ");
                $stmtProof->execute([':admin_id' => $adminId, ':order_id' => $orderId]);
            }

            $db->commit();

            // Kirim Notifikasi WhatsApp Otomatis (Syarat H)
            $waSent = false;
            $directWaUrl = '#';
            if ($orderData) {
                $waMsg = WhatsAppService::buildPaymentSuccessMessage($orderData);
                $waResult = $waService->sendNotification($orderId, $orderData['customer_phone'], 'Konfirmasi Pembayaran', $waMsg, $proofId);
                $waSent = $waResult['success'];
                $directWaUrl = $waResult['direct_wa_url'];
            }

            $message = "Pembayaran untuk pesanan <strong>{$orderData['order_code']}</strong> berhasil diverifikasi!";
            if ($waSent) {
                $message .= " Notifikasi WhatsApp otomatis telah terkirim ke {$orderData['customer_phone']}.";
            } else {
                $message .= " <a href='{$directWaUrl}' target='_blank' class='btn btn-sm btn-success ms-2'><i class='fab fa-whatsapp me-1'></i> Kirim via WA Manual</a>";
            }
            $messageType = 'success';
        } catch (Exception $e) {
            if ($db->inTransaction()) $db->rollBack();
            $message = 'Gagal mengonfirmasi pembayaran: ' . $e->getMessage();
            $messageType = 'danger';
        }
    }

    // --- B. Tolak Pembayaran dengan Alasan ---
    if ($action === 'reject_payment') {
        $orderId = intval($_POST['order_id'] ?? 0);
        $proofId = intval($_POST['proof_id'] ?? 0);
        $reason = trim($_POST['rejection_reason'] ?? 'Bukti transfer tidak valid atau nominal tidak sesuai.');

        try {
            $db->beginTransaction();

            // Update status pesanan
            $stmt = $db->prepare("
                UPDATE pesanan 
                SET payment_status = 'Ditolak', 
                    order_status = 'Ditolak', 
                    status = 'cancelled', 
                    confirmed_by = :admin_name, 
                    confirmed_at = NOW() 
                WHERE id = :id
            ");
            $stmt->execute([':admin_name' => $adminName, ':id' => $orderId]);

            // Ambil data pesanan untuk referensi kode
            $stmtOrder = $db->prepare("SELECT * FROM pesanan WHERE id = :id");
            $stmtOrder->execute([':id' => $orderId]);
            $orderData = $stmtOrder->fetch();

            // Catat ke riwayat status
            $stmtHist = $db->prepare("
                INSERT INTO riwayat (jenis_riwayat, pesanan_id, tipe, nilai_lama, nilai_baru, referensi, keterangan, diubah_oleh)
                VALUES ('pesanan', :order_id, 'status', 'Belum Dibayar', 'Ditolak', :ref, :keterangan, :diubah_oleh)
            ");
            $stmtHist->execute([
                ':order_id' => $orderId,
                ':ref' => $orderData['order_code'] ?? null,
                ':keterangan' => 'Pembayaran ditolak: ' . $reason,
                ':diubah_oleh' => $adminName
            ]);

            // Update tabel pembayaran
            if ($proofId > 0) {
                $stmtProof = $db->prepare("
                    UPDATE pembayaran
                    SET status_verifikasi = 'Ditolak',
                        catatan_admin = :catatan,
                        diverifikasi_oleh = :admin_id,
                        tanggal_verifikasi = NOW(),
                        updated_at = NOW()
                    WHERE id = :proof_id
                ");
                $stmtProof->execute([':catatan' => $reason, ':admin_id' => $adminId, ':proof_id' => $proofId]);
            } else {
                $stmtProof = $db->prepare("
                    UPDATE pembayaran
                    SET status_verifikasi = 'Ditolak',
                        catatan_admin = :catatan,
                        diverifikasi_oleh = :admin_id,
                        tanggal_verifikasi = NOW(),
                        updated_at = NOW()
                    WHERE order_id = :order_id
                ");
                $stmtProof->execute([':catatan' => $reason, ':admin_id' => $adminId, ':order_id' => $orderId]);
            }

            $db->commit();

            // Kirim Notifikasi WhatsApp Penolakan
            $directWaUrl = '#';
            if ($orderData) {
                $waMsg = WhatsAppService::buildPaymentRejectedMessage($orderData, $reason);
                $waResult = $waService->sendNotification($orderId, $orderData['customer_phone'], 'Penolakan Pembayaran', $waMsg, $proofId);
                $directWaUrl = $waResult['direct_wa_url'];
            }

            $message = "Pembayaran untuk pesanan <strong>{$orderData['order_code']}</strong> telah ditolak dengan alasan: <em>" . htmlspecialchars($reason) . "</em>.";
            $message .= " <a href='{$directWaUrl}' target='_blank' class='btn btn-sm btn-outline-danger ms-2'><i class='fab fa-whatsapp me-1'></i> Kirim Info Penolakan via WA</a>";
            $messageType = 'warning';
        } catch (Exception $e) {
            if ($db->inTransaction()) $db->rollBack();
            $message = 'Gagal menolak pembayaran: ' . $e->getMessage();
            $messageType = 'danger';
        }
    }

    // --- C. Konfirmasi Pesanan COD (Syarat H & F) ---
    if ($action === 'confirm_cod') {
        $orderId = intval($_POST['order_id'] ?? 0);

        try {
            $db->beginTransaction();

            $stmtOrder = $db->prepare("
                SELECT o.*, dp.produk_id AS product_id, dp.nama_produk AS product_name, dp.jumlah AS quantity
                FROM pesanan o
                LEFT JOIN (
                    SELECT pesanan_id, MIN(produk_id) AS produk_id,
                           GROUP_CONCAT(nama_produk SEPARATOR ', ') AS nama_produk,
                           SUM(jumlah) AS jumlah
                    FROM detail_pesanan GROUP BY pesanan_id
                ) dp ON o.id = dp.pesanan_id
                WHERE o.id = :id
            ");
            $stmtOrder->execute([':id' => $orderId]);
            $orderData = $stmtOrder->fetch();

            if (!$orderData) {
                throw new Exception("Data pesanan tidak ditemukan.");
            }

            // Syarat F: Cek ketersediaan stok kembali sebelum pesanan COD dikonfirmasi dan kurangi stok
            $stmtCheckLog = $db->prepare("SELECT id FROM riwayat WHERE jenis_riwayat = 'stok' AND referensi = :ref AND tipe = 'out' LIMIT 1");
            $stmtCheckLog->execute([':ref' => $orderData['order_code']]);
            if (!$stmtCheckLog->fetch()) {
                $stmtItems = $db->prepare("SELECT produk_id, jumlah FROM detail_pesanan WHERE pesanan_id = :oid AND produk_id IS NOT NULL");
                $stmtItems->execute([':oid' => $orderId]);
                foreach ($stmtItems->fetchAll(PDO::FETCH_ASSOC) as $item) {
                    $stmtProd = $db->prepare("SELECT id, name, stock FROM produk WHERE id = :pid FOR UPDATE");
                    $stmtProd->execute([':pid' => $item['produk_id']]);
                    $prodData = $stmtProd->fetch(PDO::FETCH_ASSOC);

                    if ($prodData) {
                        $deductQty = intval($item['jumlah']);
                        if ($prodData['stock'] < $deductQty) {
                            throw new Exception("Stok bibit '{$prodData['name']}' tidak mencukupi untuk mengonfirmasi pesanan COD ini. Stok saat ini: {$prodData['stock']} unit, dibutuhkan: {$deductQty} unit.");
                        }

                        $newStock = $prodData['stock'] - $deductQty;
                        $db->prepare("UPDATE produk SET stock = :new_stock WHERE id = :pid")->execute([':new_stock' => $newStock, ':pid' => $prodData['id']]);

                        $db->prepare("
                            INSERT INTO riwayat (jenis_riwayat, pesanan_id, produk_id, tipe, jumlah, nilai_lama, nilai_baru, referensi, keterangan, diubah_oleh)
                            VALUES ('stok', :oid, :pid, 'out', :qty, :prev_stock, :curr_stock, :ref, :note, :oleh)
                        ")->execute([
                            ':oid' => $orderId,
                            ':pid' => $prodData['id'],
                            ':qty' => $deductQty,
                            ':prev_stock' => (string) $prodData['stock'],
                            ':curr_stock' => (string) $newStock,
                            ':ref' => $orderData['order_code'],
                            ':note' => "Pengurangan stok otomatis setelah pesanan COD #{$orderData['order_code']} dikonfirmasi ({$orderData['customer_name']})",
                            ':oleh' => $adminName
                        ]);
                    }
                }
            }

            $stmt = $db->prepare("
                UPDATE pesanan 
                SET order_status = 'Diproses', 
                    status = 'confirmed', 
                    confirmed_by = :admin_name, 
                    confirmed_at = NOW() 
                WHERE id = :id
            ");
            $stmt->execute([':admin_name' => $adminName, ':id' => $orderId]);

            // Catat ke riwayat status
            $stmtHist = $db->prepare("
                INSERT INTO riwayat (jenis_riwayat, pesanan_id, tipe, nilai_lama, nilai_baru, referensi, keterangan, diubah_oleh)
                VALUES ('pesanan', :order_id, 'status', 'Belum Dibayar', 'Diproses', :ref, 'Pesanan COD dikonfirmasi oleh admin', :diubah_oleh)
            ");
            $stmtHist->execute([':order_id' => $orderId, ':ref' => $orderData['order_code'], ':diubah_oleh' => $adminName]);

            $db->commit();

            $directWaUrl = '#';
            if ($orderData) {
                $waMsg = WhatsAppService::buildCodConfirmationMessage($orderData);
                $waResult = $waService->sendNotification($orderId, $orderData['customer_phone'], 'Konfirmasi Pesanan COD', $waMsg);
                $directWaUrl = $waResult['direct_wa_url'];
            }

            $message = "Pesanan COD <strong>{$orderData['order_code']}</strong> berhasil dikonfirmasi.";
            $message .= " <a href='{$directWaUrl}' target='_blank' class='btn btn-sm btn-success ms-2'><i class='fab fa-whatsapp me-1'></i> Hubungi Pelanggan via WA</a>";
            $messageType = 'success';
        } catch (Exception $e) {
            $message = 'Gagal mengonfirmasi pesanan COD: ' . $e->getMessage();
            $messageType = 'danger';
        }
    }

    // --- D. Pelunasan / Selesaikan Pembayaran COD (Syarat D.9 & D.10) ---
    if ($action === 'complete_cod') {
        $orderId = intval($_POST['order_id'] ?? 0);

        try {
            $stmt = $db->prepare("
                UPDATE pesanan 
                SET payment_status = 'Berhasil', 
                    order_status = 'Selesai', 
                    status = 'completed', 
                    confirmed_by = :admin_name, 
                    confirmed_at = NOW() 
                WHERE id = :id
            ");
            $stmt->execute([':admin_name' => $adminName, ':id' => $orderId]);

            $stmtOrder = $db->prepare("SELECT * FROM pesanan WHERE id = :id");
            $stmtOrder->execute([':id' => $orderId]);
            $orderData = $stmtOrder->fetch();

            // Update pembayaran COD menjadi Berhasil
            $db->prepare("
                UPDATE pembayaran
                SET status_verifikasi = 'Berhasil',
                    nominal_dibayar = jumlah_pembayaran,
                    diverifikasi_oleh = :admin_id,
                    tanggal_verifikasi = NOW(),
                    tanggal_pembayaran = COALESCE(tanggal_pembayaran, NOW()),
                    updated_at = NOW()
                WHERE order_id = :id
            ")->execute([':admin_id' => $adminId, ':id' => $orderId]);

            // Catat ke riwayat status
            $stmtHist = $db->prepare("
                INSERT INTO riwayat (jenis_riwayat, pesanan_id, tipe, nilai_lama, nilai_baru, referensi, keterangan, diubah_oleh)
                VALUES ('pesanan', :order_id, 'status', 'Dikirim', 'Selesai', :ref, 'Pembayaran tunai COD diterima oleh admin', :diubah_oleh)
            ");
            $stmtHist->execute([':order_id' => $orderId, ':ref' => $orderData['order_code'] ?? null, ':diubah_oleh' => $adminName]);

            $directWaUrl = '#';
            if ($orderData) {
                $waMsg = WhatsAppService::buildCodCompletedMessage($orderData);
                $waResult = $waService->sendNotification($orderId, $orderData['customer_phone'], 'Pelunasan COD Selesai', $waMsg);
                $directWaUrl = $waResult['direct_wa_url'];
            }

            $message = "Pembayaran tunai COD pesanan <strong>{$orderData['order_code']}</strong> telah berhasil diterima dan diselesaikan oleh {$adminName}.";
            $messageType = 'success';
        } catch (Exception $e) {
            $message = 'Gagal menyelesaikan pembayaran COD: ' . $e->getMessage();
            $messageType = 'danger';
        }
    }

    // --- G. Kelola Informasi & Gambar QRIS (Syarat C.1 & C.2) ---
    if ($action === 'update_qris') {
        $qrisHolder = trim($_POST['nama_pemilik_qris'] ?? '');

        try {
            // Upload Gambar QRIS jika ada file yang diunggah
            if (isset($_FILES['qris_image']) && $_FILES['qris_image']['error'] === UPLOAD_ERR_OK) {
                $file = $_FILES['qris_image'];
                $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
                if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'])) {
                    $destJpg = __DIR__ . '/../assets/images/qris.jpg';
                    $destPng = __DIR__ . '/../assets/images/qris.png';
                    copy($file['tmp_name'], $destJpg);
                    copy($file['tmp_name'], $destPng);
                }
            }

            $methods = getPaymentMethods($db, false);
            $updated = false;
            foreach ($methods as &$m) {
                if (($m['jenis_pembayaran'] ?? '') === 'qris') {
                    $m['nama_pemilik'] = $qrisHolder;
                    $m['gambar_qris']  = 'assets/images/qris.jpg';
                    $m['updated_at']   = date('Y-m-d H:i:s');
                    $updated = true;
                }
            }
            unset($m);
            if (!$updated) {
                $methods[] = [
                    'id_metode' => 2,
                    'nama_metode' => 'QRIS Manual (GoPay Merchant)',
                    'jenis_pembayaran' => 'qris',
                    'nomor_rekening' => null,
                    'nama_bank' => 'QRIS GPN',
                    'nama_pemilik' => $qrisHolder,
                    'gambar_qris' => 'assets/images/qris.jpg',
                    'status_aktif' => 1,
                    'created_at' => date('Y-m-d H:i:s'),
                    'updated_at' => date('Y-m-d H:i:s'),
                ];
            }
            savePaymentMethods($db, $methods);

            $message = 'Pengaturan dan gambar QRIS berhasil diperbarui!';
            $messageType = 'success';
        } catch (Exception $e) {
            $message = 'Gagal memperbarui QRIS: ' . $e->getMessage();
            $messageType = 'danger';
        }
    }

    // --- H. Aktifkan / Nonaktifkan Metode Pembayaran ---
    if ($action === 'toggle_method') {
        $methodId = intval($_POST['id_metode'] ?? 0);
        $status = intval($_POST['status_aktif'] ?? 1);

        try {
            $methods = getPaymentMethods($db, false);
            foreach ($methods as &$m) {
                if (intval($m['id_metode'] ?? 0) === $methodId) {
                    $m['status_aktif'] = $status;
                    $m['updated_at'] = date('Y-m-d H:i:s');
                }
            }
            unset($m);
            savePaymentMethods($db, $methods);
            $message = 'Status metode pembayaran berhasil diperbarui.';
            $messageType = 'success';
        } catch (Exception $e) {
            $message = 'Gagal mengubah status metode: ' . $e->getMessage();
            $messageType = 'danger';
        }
    }

    // --- I. Simpan Konfigurasi WhatsApp Gateway ---
    if ($action === 'update_wa_settings') {
        $provider = trim($_POST['wa_provider'] ?? 'fonnte');
        $token = trim($_POST['wa_token'] ?? '');
        $sender = trim($_POST['wa_sender'] ?? '085955347125');

        try {
            $settings = [
                'wa_provider' => $provider,
                'wa_token'    => $token,
                'wa_sender'   => $sender
            ];
            foreach ($settings as $key => $val) {
                $st = $db->prepare("
                    INSERT INTO pengaturan (setting_key, setting_value) 
                    VALUES (:k, :v) 
                    ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
                ");
                $st->execute([':k' => $key, ':v' => $val]);
            }
            $message = 'Pengaturan Gateway WhatsApp berhasil disimpan!';
            $messageType = 'success';
        } catch (Exception $e) {
            $message = 'Gagal menyimpan pengaturan WhatsApp: ' . $e->getMessage();
            $messageType = 'danger';
        }
    }
}

// ==========================================================
// 2. Statistik Dashboard Pembayaran (Syarat G)
// ==========================================================
$stats = [
    'total_transaksi'     => 0,
    'menunggu_verifikasi' => 0,
    'pembayaran_berhasil' => 0,
    'pembayaran_ditolak'  => 0,
    'pesanan_cod'         => 0,
    'total_pendapatan'    => 0
];

if ($db) {
    try {
        $stats['total_transaksi'] = (int) $db->query("SELECT COUNT(*) FROM pesanan")->fetchColumn();
        $stats['menunggu_verifikasi'] = (int) $db->query("SELECT COUNT(*) FROM pesanan WHERE payment_status = 'Menunggu Verifikasi'")->fetchColumn();
        $stats['pembayaran_berhasil'] = (int) $db->query("SELECT COUNT(*) FROM pesanan WHERE payment_status = 'Berhasil'")->fetchColumn();
        $stats['pembayaran_ditolak']  = (int) $db->query("SELECT COUNT(*) FROM pesanan WHERE payment_status = 'Ditolak'")->fetchColumn();
        $stats['pesanan_cod']         = (int) $db->query("SELECT COUNT(*) FROM pesanan WHERE payment_method = 'COD'")->fetchColumn();
        $omsetCond                    = getOrderOmsetSqlCondition('');
        $stats['total_pendapatan']    = (float) $db->query("SELECT COALESCE(SUM(total_price), 0) FROM pesanan WHERE {$omsetCond}")->fetchColumn();
    } catch (Exception $e) {
        error_log("Stats Error: " . $e->getMessage());
    }
}

// ==========================================================
// 3. Filter & Ambil Data Transaksi Pembayaran
// ==========================================================
$statusFilter = $_GET['status'] ?? 'all';
$methodFilter = $_GET['method'] ?? 'all';
$search = trim($_GET['search'] ?? '');
$activeTab = $_GET['tab'] ?? 'transactions';

$transactions = [];
if ($db) {
    try {
        $sql = "
            SELECT 
                o.*,
                dp.produk_id AS product_id,
                dp.nama_produk AS product_name,
                COALESCE(dp.jumlah, 0) AS quantity,
                COALESCE(dp.jumlah_bonus, 0) AS bonus_quantity,
                COALESCE(dp.harga_satuan, 0) AS price_per_item,
                pay.id AS id_bukti,
                pay.nama_file AS bukti_nama_file,
                pay.bukti_pembayaran AS bukti_path,
                pay.tipe_file AS bukti_tipe,
                pay.status_verifikasi AS bukti_status,
                pay.catatan_admin AS bukti_catatan,
                pay.diverifikasi_oleh AS bukti_admin_id,
                pay.tanggal_verifikasi AS bukti_tanggal_verifikasi,
                pay.tanggal_pembayaran AS bukti_tanggal_bayar,
                adm.name AS verifikator_nama
            FROM pesanan o
            LEFT JOIN (
                SELECT pesanan_id,
                       MIN(produk_id) AS produk_id,
                       GROUP_CONCAT(nama_produk SEPARATOR ', ') AS nama_produk,
                       SUM(jumlah) AS jumlah,
                       SUM(jumlah_bonus) AS jumlah_bonus,
                       MAX(harga_satuan) AS harga_satuan
                FROM detail_pesanan
                GROUP BY pesanan_id
            ) dp ON o.id = dp.pesanan_id
            LEFT JOIN (
                SELECT p1.* FROM pembayaran p1
                INNER JOIN (
                    SELECT order_id, MAX(id) AS max_id
                    FROM pembayaran GROUP BY order_id
                ) p2 ON p1.id = p2.max_id
            ) pay ON o.id = pay.order_id
            LEFT JOIN admin adm ON pay.diverifikasi_oleh = adm.id
            WHERE 1=1
        ";
        $params = [];

        if ($statusFilter !== 'all') {
            $sql .= " AND o.payment_status = :pstatus";
            $params[':pstatus'] = $statusFilter;
        }

        if ($methodFilter !== 'all') {
            $sql .= " AND o.payment_method = :pmethod";
            $params[':pmethod'] = $methodFilter;
        }

        if (!empty($search)) {
            $sql .= " AND (o.order_code LIKE :search OR o.customer_name LIKE :search OR o.customer_phone LIKE :search)";
            $params[':search'] = '%' . $search . '%';
        }

        $sql .= " ORDER BY o.id DESC";
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $transactions = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        $message = 'Gagal memuat transaksi: ' . $e->getMessage();
        $messageType = 'danger';
    }
}

// ==========================================================
// 4. Ambil Pengaturan Metode Pembayaran & WhatsApp Gateway
// ==========================================================
$paymentMethods = [];
$waSettings = ['wa_provider' => 'fonnte', 'wa_token' => '', 'wa_sender' => '085955347125'];
$waLogs = [];

if ($db) {
    try {
        $paymentMethods = getPaymentMethods($db, false);
        $stRows = $db->query("SELECT setting_key, setting_value FROM pengaturan WHERE setting_key IN ('wa_provider', 'wa_token', 'wa_sender')")->fetchAll(PDO::FETCH_KEY_PAIR);
        if ($stRows) {
            $waSettings = array_merge($waSettings, $stRows);
        }
    } catch (Exception $e) {}
}

require_once __DIR__ . '/components/header.php';
require_once __DIR__ . '/components/sidebar.php';
?>

<div class="main-wrapper">
    <?php require_once __DIR__ . '/components/navbar.php'; ?>

    <div class="content-area">
        <?php if (!empty($message)): ?>
            <div class="alert alert-<?= $messageType ?> alert-dismissible fade show mb-4 d-flex align-items-center justify-content-between" role="alert">
                <div><?= $message ?></div>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <!-- Header Halaman -->
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
            <div>
                <h4 class="fw-bold mb-1" style="color: var(--bb-dark);">
                    <i class="fas fa-money-bill-wave text-success me-2"></i> Manajemen Pembayaran Manual
                </h4>
                <p class="text-muted small mb-0">Verifikasi bukti transfer, kelola QRIS, pesanan COD, dan pantau notifikasi WhatsApp otomatis.</p>
            </div>
            <div>
                <a href="payments.php" class="btn btn-sm btn-outline-secondary">
                    <i class="fas fa-sync-alt me-1"></i> Segarkan Data
                </a>
            </div>
        </div>

        <!-- ==========================================================
             STATISTIK UTAMA (Syarat G)
             ========================================================== -->
        <div class="row g-3 mb-4">
            <!-- 1. Total Transaksi -->
            <div class="col-xl-2 col-md-4 col-sm-6">
                <div class="card-custom p-3 h-100 border-start border-4 border-secondary">
                    <small class="text-muted d-block fw-semibold">Total Transaksi</small>
                    <div class="d-flex align-items-center justify-content-between mt-2">
                        <span class="fs-4 fw-bold text-dark"><?= number_format($stats['total_transaksi']) ?></span>
                        <i class="fas fa-receipt text-secondary fs-4"></i>
                    </div>
                </div>
            </div>

            <!-- 2. Menunggu Verifikasi -->
            <div class="col-xl-2 col-md-4 col-sm-6">
                <div class="card-custom p-3 h-100 border-start border-4 border-warning bg-warning-subtle">
                    <small class="text-warning-emphasis d-block fw-bold">Menunggu Verifikasi</small>
                    <div class="d-flex align-items-center justify-content-between mt-2">
                        <span class="fs-4 fw-bold text-dark"><?= number_format($stats['menunggu_verifikasi']) ?></span>
                        <i class="fas fa-clock text-warning fs-4"></i>
                    </div>
                </div>
            </div>

            <!-- 3. Pembayaran Berhasil -->
            <div class="col-xl-2 col-md-4 col-sm-6">
                <div class="card-custom p-3 h-100 border-start border-4 border-success">
                    <small class="text-success d-block fw-bold">Pembayaran Berhasil</small>
                    <div class="d-flex align-items-center justify-content-between mt-2">
                        <span class="fs-4 fw-bold text-success"><?= number_format($stats['pembayaran_berhasil']) ?></span>
                        <i class="fas fa-check-circle text-success fs-4"></i>
                    </div>
                </div>
            </div>

            <!-- 4. Pembayaran Ditolak -->
            <div class="col-xl-2 col-md-4 col-sm-6">
                <div class="card-custom p-3 h-100 border-start border-4 border-danger">
                    <small class="text-danger d-block fw-semibold">Pembayaran Ditolak</small>
                    <div class="d-flex align-items-center justify-content-between mt-2">
                        <span class="fs-4 fw-bold text-danger"><?= number_format($stats['pembayaran_ditolak']) ?></span>
                        <i class="fas fa-times-circle text-danger fs-4"></i>
                    </div>
                </div>
            </div>

            <!-- 5. Pesanan COD -->
            <div class="col-xl-2 col-md-4 col-sm-6">
                <div class="card-custom p-3 h-100 border-start border-4 border-info">
                    <small class="text-info-emphasis d-block fw-semibold">Pesanan COD</small>
                    <div class="d-flex align-items-center justify-content-between mt-2">
                        <span class="fs-4 fw-bold text-dark"><?= number_format($stats['pesanan_cod']) ?></span>
                        <i class="fas fa-truck text-info fs-4"></i>
                    </div>
                </div>
            </div>

            <!-- 6. Total Pendapatan Diterima -->
            <div class="col-xl-2 col-md-4 col-sm-6">
                <div class="card-custom p-3 h-100 border-start border-4 border-primary">
                    <small class="text-primary d-block fw-bold">Total Pendapatan</small>
                    <div class="d-flex align-items-center justify-content-between mt-2">
                        <span class="fs-5 fw-bold text-primary">Rp <?= number_format($stats['total_pendapatan'], 0, ',', '.') ?></span>
                        <i class="fas fa-wallet text-primary fs-4"></i>
                    </div>
                </div>
            </div>
        </div>

        <!-- ==========================================================
             NAVIGASI TAB MENU
             ========================================================== -->
        <ul class="nav nav-pills mb-4 gap-2" id="paymentTabs" role="tablist">
            <li class="nav-item">
                <a class="nav-link <?= $activeTab === 'transactions' ? 'active bg-success' : 'bg-white border text-dark' ?>" 
                   href="payments.php?tab=transactions">
                    <i class="fas fa-list-check me-1"></i> Daftar Transaksi Pembayaran
                    <?php if ($stats['menunggu_verifikasi'] > 0): ?>
                        <span class="badge bg-warning text-dark ms-1"><?= $stats['menunggu_verifikasi'] ?></span>
                    <?php endif; ?>
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?= $activeTab === 'settings' ? 'active bg-success' : 'bg-white border text-dark' ?>" 
                   href="payments.php?tab=settings">
                    <i class="fas fa-qrcode me-1"></i> Pengaturan QRIS
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?= $activeTab === 'whatsapp' ? 'active bg-success' : 'bg-white border text-dark' ?>" 
                   href="payments.php?tab=whatsapp">
                    <i class="fab fa-whatsapp me-1"></i> Gateway WhatsApp & Log Notifikasi
                </a>
            </li>
        </ul>

        <?php if ($activeTab === 'transactions'): ?>
            <!-- ==========================================================
                 TAB 1: DAFTAR TRANSAKSI PEMBAYARAN (Syarat G)
                 ========================================================== -->
            <div class="card-custom p-3 mb-4">
                <form method="GET" action="payments.php" class="row g-2 align-items-center">
                    <input type="hidden" name="tab" value="transactions">
                    
                    <!-- Search Field -->
                    <div class="col-md-5">
                        <div class="input-group input-group-sm">
                            <span class="input-group-text bg-light"><i class="fas fa-search"></i></span>
                            <input type="text" name="search" class="form-control" 
                                   placeholder="Cari Kode Pesanan, Nama, atau No. WhatsApp..." 
                                   value="<?= htmlspecialchars($search) ?>">
                        </div>
                    </div>

                    <!-- Filter Status Pembayaran -->
                    <div class="col-md-3">
                        <select name="status" class="form-select form-select-sm" onchange="this.form.submit()">
                            <option value="all" <?= $statusFilter === 'all' ? 'selected' : '' ?>>-- Semua Status Pembayaran --</option>
                            <option value="Menunggu Verifikasi" <?= $statusFilter === 'Menunggu Verifikasi' ? 'selected' : '' ?>>Menunggu Verifikasi</option>
                            <option value="Berhasil" <?= $statusFilter === 'Berhasil' ? 'selected' : '' ?>>Berhasil</option>
                            <option value="Ditolak" <?= $statusFilter === 'Ditolak' ? 'selected' : '' ?>>Ditolak</option>
                            <option value="Belum Dibayar (COD)" <?= $statusFilter === 'Belum Dibayar (COD)' ? 'selected' : '' ?>>Belum Dibayar (COD)</option>
                            <option value="Menunggu Pembayaran" <?= $statusFilter === 'Menunggu Pembayaran' ? 'selected' : '' ?>>Menunggu Pembayaran</option>
                        </select>
                    </div>

                    <!-- Filter Metode Pembayaran -->
                    <div class="col-md-2">
                        <select name="method" class="form-select form-select-sm" onchange="this.form.submit()">
                            <option value="all" <?= $methodFilter === 'all' ? 'selected' : '' ?>>-- Semua Metode --</option>
                            <option value="QRIS" <?= $methodFilter === 'QRIS' ? 'selected' : '' ?>>QRIS</option>
                            <option value="COD" <?= $methodFilter === 'COD' ? 'selected' : '' ?>>COD</option>
                        </select>
                    </div>

                    <div class="col-md-2 d-flex gap-2">
                        <button type="submit" class="btn btn-sm btn-success w-100">
                            <i class="fas fa-filter me-1"></i> Filter
                        </button>
                        <?php if (!empty($search) || $statusFilter !== 'all' || $methodFilter !== 'all'): ?>
                            <a href="payments.php?tab=transactions" class="btn btn-sm btn-light border" title="Reset Filter">
                                <i class="fas fa-undo"></i>
                            </a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>

            <!-- Tabel Transaksi Pembayaran -->
            <div class="card-custom p-0 overflow-hidden mb-4 shadow-sm">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0" style="font-size: 0.9rem;">
                        <thead class="table-light">
                            <tr>
                                <th class="ps-3 py-3">No. Pesanan</th>
                                <th class="py-3">Pelanggan</th>
                                <th class="py-3">No. WhatsApp</th>
                                <th class="py-3 text-center">Bibit</th>
                                <th class="py-3">Total Tagihan</th>
                                <th class="py-3">Metode</th>
                                <th class="py-3 text-center">Bukti Bayar</th>
                                <th class="py-3 text-center">Status</th>
                                <th class="py-3">Waktu Transaksi</th>
                                <th class="pe-3 py-3 text-end">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($transactions)): ?>
                                <?php foreach ($transactions as $t): ?>
                                    <?php
                                        $pStatus = $t['payment_status'] ?? 'Menunggu Pembayaran';
                                        $pMethod = $t['payment_method'] ?? 'QRIS';
                                        
                                        // Badge Status Pembayaran
                                        $badgeClass = 'bg-secondary';
                                        if ($pStatus === 'Berhasil') {
                                            $badgeClass = 'bg-success';
                                        } elseif ($pStatus === 'Menunggu Verifikasi') {
                                            $badgeClass = 'bg-warning text-dark';
                                        } elseif ($pStatus === 'Ditolak') {
                                            $badgeClass = 'bg-danger';
                                        } elseif ($pStatus === 'Belum Dibayar (COD)') {
                                            $badgeClass = 'bg-info text-dark';
                                        }

                                        // Badge Metode
                                        $methodBadge = 'bg-primary-subtle text-primary border border-primary';
                                        if ($pMethod === 'QRIS') {
                                            $methodBadge = 'bg-success-subtle text-success border border-success';
                                        } elseif ($pMethod === 'COD') {
                                            $methodBadge = 'bg-warning-subtle text-warning-emphasis border border-warning';
                                        }

                                        $proofPath = $t['bukti_path'] ?? '';
                                        $hasProof = !empty($proofPath) && file_exists(__DIR__ . '/../' . $proofPath);
                                        $cleanPhone = WhatsAppService::formatPhoneNumber($t['customer_phone']);
                                    ?>
                                    <tr>
                                        <!-- 1. Nomor Pesanan -->
                                        <td class="ps-3 fw-bold font-monospace text-dark">
                                            <?= htmlspecialchars($t['order_code']) ?>
                                        </td>

                                        <!-- 2. Nama Pelanggan -->
                                        <td>
                                            <div class="fw-semibold text-dark"><?= htmlspecialchars($t['customer_name']) ?></div>
                                            <small class="text-muted d-block text-truncate" style="max-width: 180px;" title="<?= htmlspecialchars($t['customer_address']) ?>">
                                                <?= htmlspecialchars($t['customer_address']) ?>
                                            </small>
                                        </td>

                                        <!-- 3. Nomor WhatsApp -->
                                        <td>
                                            <a href="https://wa.me/<?= $cleanPhone ?>" target="_blank" class="text-decoration-none text-success fw-semibold">
                                                <i class="fab fa-whatsapp me-1"></i><?= htmlspecialchars($t['customer_phone']) ?>
                                            </a>
                                        </td>

                                        <!-- 4. Jumlah Bibit -->
                                        <td class="text-center">
                                            <span class="fw-bold"><?= number_format($t['quantity']) ?></span>
                                        </td>

                                        <!-- 5. Total Pembayaran -->
                                        <td class="fw-bold text-success">
                                            Rp <?= number_format($t['total_price'], 0, ',', '.') ?>
                                        </td>

                                        <!-- 6. Metode Pembayaran -->
                                        <td>
                                            <span class="badge <?= $methodBadge ?> px-2 py-1">
                                                <?= htmlspecialchars($pMethod) ?>
                                            </span>
                                        </td>

                                        <!-- 7. Bukti Pembayaran -->
                                        <td class="text-center">
                                            <?php if ($hasProof): ?>
                                                <div class="d-inline-flex flex-column align-items-center gap-1">
                                                    <a href="../<?= htmlspecialchars($proofPath) ?>" target="_blank" title="Lihat Bukti Fullsize">
                                                        <img src="../<?= htmlspecialchars($proofPath) ?>" alt="Bukti" class="img-thumbnail rounded shadow-sm" style="width: 48px; height: 48px; object-fit: cover;">
                                                    </a>
                                                    <a href="../<?= htmlspecialchars($proofPath) ?>" download class="badge bg-light text-dark border text-decoration-none" style="font-size: 0.68rem;">
                                                        <i class="fas fa-download"></i> Unduh
                                                    </a>
                                                </div>
                                            <?php elseif ($pMethod === 'COD'): ?>
                                                <span class="text-muted small"><i class="fas fa-minus-circle me-1"></i>Tanpa Bukti (COD)</span>
                                            <?php else: ?>
                                                <span class="badge bg-light text-secondary border small">Belum Upload</span>
                                            <?php endif; ?>
                                        </td>

                                        <!-- 8. Status Pembayaran -->
                                        <td class="text-center">
                                            <span class="badge <?= $badgeClass ?> px-2 py-1">
                                                <?= htmlspecialchars($pStatus) ?>
                                            </span>
                                            <?php if (!empty($t['confirmed_by'])): ?>
                                                <small class="text-muted d-block mt-1" style="font-size: 0.7rem;">
                                                    Oleh: <?= htmlspecialchars($t['confirmed_by']) ?>
                                                </small>
                                            <?php endif; ?>
                                        </td>

                                        <!-- 9. Tanggal Transaksi -->
                                        <td>
                                            <small class="text-dark d-block"><?= date('d/m/Y', strtotime($t['created_at'])) ?></small>
                                            <small class="text-muted"><?= date('H:i', strtotime($t['created_at'])) ?> WIB</small>
                                        </td>

                                        <!-- 10. Aksi -->
                                        <td class="pe-3 text-end">
                                            <div class="dropdown d-inline-block">
                                                <button class="btn btn-sm btn-light border dropdown-toggle" type="button" data-bs-toggle="dropdown">
                                                    Pilihan Aksi
                                                </button>
                                                <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                                                    <!-- Aksi 1: Verifikasi / Konfirmasi Pembayaran -->
                                                    <?php if ($pStatus === 'Menunggu Verifikasi' || ($pStatus === 'Menunggu Pembayaran' && $hasProof)): ?>
                                                        <li>
                                                            <form method="POST" action="payments.php" onsubmit="return confirm('Apakah Anda yakin ingin memverifikasi dan mengonfirmasi pembayaran pesanan ini?');">
                                                                <input type="hidden" name="action" value="confirm_payment">
                                                                <input type="hidden" name="order_id" value="<?= $t['id'] ?>">
                                                                <input type="hidden" name="proof_id" value="<?= $t['id_bukti'] ?? 0 ?>">
                                                                <button type="submit" class="dropdown-item text-success fw-semibold">
                                                                    <i class="fas fa-check-circle me-2"></i> Konfirmasi Pembayaran
                                                                </button>
                                                            </form>
                                                        </li>
                                                        <li>
                                                            <button type="button" class="dropdown-item text-danger" 
                                                                    data-bs-toggle="modal" 
                                                                    data-bs-target="#rejectModal" 
                                                                    data-order-id="<?= $t['id'] ?>" 
                                                                    data-proof-id="<?= $t['id_bukti'] ?? 0 ?>" 
                                                                    data-order-code="<?= htmlspecialchars($t['order_code']) ?>">
                                                                <i class="fas fa-times-circle me-2"></i> Tolak Pembayaran
                                                            </button>
                                                        </li>
                                                        <li><hr class="dropdown-divider"></li>
                                                    <?php endif; ?>

                                                    <!-- Aksi 2: Konfirmasi Pesanan COD -->
                                                    <?php if ($pMethod === 'COD'): ?>
                                                        <?php if ($t['status'] === 'pending'): ?>
                                                            <li>
                                                                <form method="POST" action="payments.php" onsubmit="return confirm('Konfirmasi pesanan COD ini untuk segera disiapkan dan dikirim?');">
                                                                    <input type="hidden" name="action" value="confirm_cod">
                                                                    <input type="hidden" name="order_id" value="<?= $t['id'] ?>">
                                                                    <button type="submit" class="dropdown-item text-primary fw-semibold">
                                                                        <i class="fas fa-box-open me-2"></i> Konfirmasi Pesanan COD
                                                                    </button>
                                                                </form>
                                                            </li>
                                                        <?php endif; ?>
                                                        <?php if ($pStatus === 'Belum Dibayar (COD)'): ?>
                                                            <li>
                                                                <form method="POST" action="payments.php" onsubmit="return confirm('Uang tunai COD telah diterima dari kurir/pelanggan? Klik OK untuk menyelesaikan pembayaran.');">
                                                                    <input type="hidden" name="action" value="complete_cod">
                                                                    <input type="hidden" name="order_id" value="<?= $t['id'] ?>">
                                                                    <button type="submit" class="dropdown-item text-success fw-bold">
                                                                        <i class="fas fa-hand-holding-dollar me-2"></i> Pelunasan COD (Berhasil)
                                                                    </button>
                                                                </form>
                                                            </li>
                                                        <?php endif; ?>
                                                        <?php if ($t['status'] === 'pending' || $pStatus === 'Belum Dibayar (COD)'): ?>
                                                            <li><hr class="dropdown-divider"></li>
                                                        <?php endif; ?>
                                                    <?php endif; ?>

                                                    <!-- Aksi: Chat Langsung di WhatsApp -->
                                                    <li>
                                                        <?php
                                                            $waText = "Halo Bpk/Ibu {$t['customer_name']}, mengenai pesanan bibit pepaya Anda (No. {$t['order_code']}): ";
                                                            $chatWaUrl = "https://wa.me/{$cleanPhone}?text=" . rawurlencode($waText);
                                                        ?>
                                                        <a href="<?= $chatWaUrl ?>" target="_blank" class="dropdown-item text-success fw-semibold">
                                                            <i class="fab fa-whatsapp me-2"></i> Chat Langsung di WA
                                                        </a>
                                                    </li>
                                                </ul>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="10" class="text-center py-4 text-muted">
                                        <i class="fas fa-inbox fs-3 d-block mb-2 text-secondary"></i>
                                        Belum ada data transaksi yang cocok dengan filter yang dipilih.
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Modal Tolak Pembayaran dengan Alasan (Syarat G) -->
            <div class="modal fade" id="rejectModal" tabindex="-1">
                <div class="modal-dialog">
                    <form method="POST" action="payments.php" class="modal-content">
                        <input type="hidden" name="action" value="reject_payment">
                        <input type="hidden" name="order_id" id="rejectOrderId" value="0">
                        <input type="hidden" name="proof_id" id="rejectProofId" value="0">

                        <div class="modal-header bg-danger text-white">
                            <h5 class="modal-title fw-bold"><i class="fas fa-times-circle me-2"></i> Tolak Pembayaran</h5>
                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                        </div>
                        <div class="modal-body">
                            <p class="small text-muted">
                                Anda akan menolak pembayaran untuk pesanan: <strong id="rejectOrderCodeText" class="text-dark"></strong>.
                                Pelanggan akan menerima notifikasi penjelasan melalui WhatsApp.
                            </p>
                            <div class="mb-3">
                                <label class="form-label fw-semibold">Alasan Penolakan <span class="text-danger">*</span></label>
                                <textarea name="rejection_reason" class="form-control" rows="3" required 
                                          placeholder="Contoh: Bukti transfer blur/tidak terbaca, atau nominal transfer Rp 20.000 tidak sesuai tagihan Rp 30.000."></textarea>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                            <button type="submit" class="btn btn-danger btn-sm fw-bold">Konfirmasi Penolakan</button>
                        </div>
                    </form>
                </div>
            </div>

        <?php elseif ($activeTab === 'settings'): ?>
            <!-- ==========================================================
                 TAB 2: PENGATURAN QRIS & METODE PEMBAYARAN (Syarat C.1, C.2)
                 ========================================================== -->
            <div class="row g-4 justify-content-center">
                <!-- Kolom Pengaturan Gambar & Nama QRIS -->
                <div class="col-lg-8">
                    <div class="card-custom p-4 shadow-sm">
                        <div class="d-flex align-items-center justify-content-between mb-3 border-bottom pb-2">
                            <h5 class="fw-bold text-dark mb-0"><i class="fas fa-qrcode text-success me-2"></i> Pengaturan QRIS Statis</h5>
                            <span class="badge bg-success-subtle text-success">QRIS Manual (GoPay Merchant)</span>
                        </div>
                        <?php
                            $qrisMethod = null;
                            foreach ($paymentMethods as $pm) {
                                if ($pm['jenis_pembayaran'] === 'qris') $qrisMethod = $pm;
                            }
                            $qrisTime = file_exists(__DIR__ . '/../assets/images/qris.jpg') ? filemtime(__DIR__ . '/../assets/images/qris.jpg') : time();
                        ?>
                        <form method="POST" action="payments.php" enctype="multipart/form-data">
                            <input type="hidden" name="action" value="update_qris">
                            <div class="mb-3">
                                <label class="form-label fw-semibold">Nama Merchant / Pemilik QRIS</label>
                                <input type="text" name="nama_pemilik_qris" class="form-control" 
                                       value="<?= htmlspecialchars($qrisMethod['nama_pemilik'] ?? 'MUHAMMAD JAMALULLAIL, TANAMAN HIAS') ?>" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label fw-semibold">Pratinjau Gambar QRIS Aktif</label>
                                <div class="text-center p-3 bg-light rounded border mb-2">
                                    <img src="../assets/images/qris.jpg?v=<?= $qrisTime ?>" alt="QRIS Toko" class="img-fluid rounded border shadow-sm" style="max-height: 220px;">
                                </div>
                                <label class="form-label fw-semibold small">Ganti Gambar Barcode QRIS Baru</label>
                                <input type="file" name="qris_image" class="form-control form-control-sm" accept="image/jpeg,image/png,image/webp">
                                <small class="text-muted" style="font-size: 0.72rem;">Format: JPG, PNG, WEBP (Otomatis menggantikan barcode QRIS di seluruh web).</small>
                            </div>
                            <button type="submit" class="btn btn-success btn-sm fw-bold">
                                <i class="fas fa-save me-1"></i> Simpan Gambar & Info QRIS
                            </button>
                        </form>
                    </div>
                </div>

                <!-- Bagian Bawah: Toggle Aktif / Nonaktif Metode Pembayaran -->
                <div class="col-lg-8">
                    <div class="card-custom p-4 shadow-sm">
                        <h5 class="fw-bold text-dark mb-3"><i class="fas fa-toggle-on text-success me-2"></i> Status Aktivasi Metode Pembayaran</h5>
                        <div class="table-responsive">
                            <table class="table table-bordered align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>Nama Metode</th>
                                        <th>Jenis Pembayaran</th>
                                        <th>Keterangan</th>
                                        <th>Status Saat Ini</th>
                                        <th class="text-center">Aksi Toggle</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($paymentMethods as $m): ?>
                                        <tr>
                                            <td class="fw-bold"><?= htmlspecialchars($m['nama_metode']) ?></td>
                                            <td><span class="badge bg-light text-dark border"><?= htmlspecialchars($m['jenis_pembayaran']) ?></span></td>
                                            <td class="small text-muted">
                                                <?php if ($m['jenis_pembayaran'] === 'cod'): ?>
                                                    Dibatasi minimal 30 bibit pepaya secara otomatis oleh sistem.
                                                <?php else: ?>
                                                    Scan barcode QRIS statis lalu mengunggah screenshot transaksi.
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if ($m['status_aktif'] == 1): ?>
                                                    <span class="badge bg-success"><i class="fas fa-check-circle me-1"></i> Aktif</span>
                                                <?php else: ?>
                                                    <span class="badge bg-danger"><i class="fas fa-ban me-1"></i> Nonaktif</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="text-center">
                                                <form method="POST" action="payments.php" class="d-inline">
                                                    <input type="hidden" name="action" value="toggle_method">
                                                    <input type="hidden" name="id_metode" value="<?= $m['id_metode'] ?>">
                                                    <input type="hidden" name="status_aktif" value="<?= $m['status_aktif'] == 1 ? 0 : 1 ?>">
                                                    <button type="submit" class="btn btn-sm <?= $m['status_aktif'] == 1 ? 'btn-outline-danger' : 'btn-outline-success' ?>">
                                                        <?= $m['status_aktif'] == 1 ? 'Nonaktifkan' : 'Aktifkan' ?>
                                                    </button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
                    </div>
                </div>
            </div>

        <?php elseif ($activeTab === 'whatsapp'): ?>
            <!-- ==========================================================
                 TAB 3: GATEWAY WHATSAPP & LOG NOTIFIKASI (Syarat H & J)
                 ========================================================== -->
            <div class="row g-4 mb-4">
                <!-- Form Konfigurasi Token WhatsApp Gateway -->
                <div class="col-lg-5">
                    <div class="card-custom p-4 shadow-sm h-100">
                        <div class="d-flex align-items-center justify-content-between mb-3 border-bottom pb-2">
                            <h5 class="fw-bold text-dark mb-0"><i class="fab fa-whatsapp text-success me-2"></i> Pengaturan WhatsApp Gateway</h5>
                            <span class="badge bg-success">Meta / Fonnte / Wablas</span>
                        </div>
                        <p class="small text-muted">
                            Sistem menggunakan API Gateway resmi/cloud untuk mengirim notifikasi konfirmasi secara otomatis ketika admin menekan tombol verifikasi.
                        </p>
                        <form method="POST" action="payments.php">
                            <input type="hidden" name="action" value="update_wa_settings">
                            <div class="mb-3">
                                <label class="form-label fw-semibold">Penyedia Gateway (Provider)</label>
                                <select name="wa_provider" class="form-select">
                                    <option value="fonnte" <?= $waSettings['wa_provider'] === 'fonnte' ? 'selected' : '' ?>>Fonnte API (Rekomendasi)</option>
                                    <option value="wablas" <?= $waSettings['wa_provider'] === 'wablas' ? 'selected' : '' ?>>Wablas API</option>
                                    <option value="meta" <?= $waSettings['wa_provider'] === 'meta' ? 'selected' : '' ?>>Meta WhatsApp Cloud API</option>
                                </select>
                            </div>
                            <div class="mb-3">
                                <label class="form-label fw-semibold">API Token / Secret Key</label>
                                <input type="password" name="wa_token" class="form-control" 
                                       value="<?= htmlspecialchars($waSettings['wa_token'] ?? '') ?>" 
                                       placeholder="Tempel token API WhatsApp di sini...">
                                <small class="text-muted" style="font-size: 0.72rem;">Token disimpan aman di database dan tidak terekspos ke frontend.</small>
                            </div>
                            <div class="mb-3">
                                <label class="form-label fw-semibold">Nomor WhatsApp Toko</label>
                                <input type="text" name="wa_sender" class="form-control" 
                                       value="<?= htmlspecialchars($waSettings['wa_sender'] ?? '085955347125') ?>" required>
                            </div>
                            <div class="alert alert-light border small text-muted">
                                <i class="fas fa-shield-alt text-success me-1"></i> Jika API token kosong atau server gateway offline, verifikasi pembayaran tetap berhasil dan tombol <strong>Kirim Manual via WA</strong> otomatis disediakan.
                            </div>
                            <button type="submit" class="btn btn-success btn-sm fw-bold">
                                <i class="fas fa-save me-1"></i> Simpan Pengaturan Gateway
                            </button>
                        </form>
                    </div>
                </div>

                <!-- Template Notifikasi WhatsApp -->
                <div class="col-lg-7">
                    <div class="card-custom p-4 shadow-sm h-100">
                        <h5 class="fw-bold text-dark mb-3 border-bottom pb-2">
                            <i class="fas fa-comment-dots text-primary me-2"></i> Standar Template Pesan WhatsApp
                        </h5>
                        <div class="accordion" id="accordionTemplates">
                            <div class="accordion-item mb-2 border rounded">
                                <h2 class="accordion-header">
                                    <button class="accordion-button py-2 bg-light text-dark fw-semibold" type="button" data-bs-toggle="collapse" data-bs-target="#tpl1">
                                        <i class="fas fa-check-circle text-success me-2"></i> Template Pembayaran Berhasil (QRIS)
                                    </button>
                                </h2>
                                <div id="tpl1" class="accordion-collapse collapse show" data-bs-parent="#accordionTemplates">
                                    <div class="accordion-body small bg-light font-monospace text-secondary" style="white-space: pre-wrap;">
Hallo {nama_pelanggan}!

Terima kasih telah melakukan pemesanan bibit pepaya di toko kami.

Pembayaran Anda telah berhasil diverifikasi.

Detail Pesanan:
Nomor Pesanan: {nomor_pesanan}
Produk: {nama_produk}
Jumlah: {jumlah_bibit}
Total Pembayaran: Rp{total_pembayaran}
Metode Pembayaran: {metode_pembayaran}

Status: PEMBAYARAN BERHASIL.

Pesanan Anda akan segera kami proses.

Terima kasih telah mempercayai toko kami. 🌱
                                    </div>
                                </div>
                            </div>

                            <div class="accordion-item mb-2 border rounded">
                                <h2 class="accordion-header">
                                    <button class="accordion-button collapsed py-2 bg-light text-dark fw-semibold" type="button" data-bs-toggle="collapse" data-bs-target="#tpl2">
                                        <i class="fas fa-truck text-warning me-2"></i> Template Konfirmasi Pesanan COD (Min. 30 Bibit)
                                    </button>
                                </h2>
                                <div id="tpl2" class="accordion-collapse collapse" data-bs-parent="#accordionTemplates">
                                    <div class="accordion-body small bg-light font-monospace text-secondary" style="white-space: pre-wrap;">
Hallo {nama_pelanggan}!

Pesanan bibit pepaya Anda telah berhasil dikonfirmasi.

Nomor Pesanan: {nomor_pesanan}
Jumlah Bibit: {jumlah_bibit}
Total Pembayaran: Rp{total_pembayaran}
Metode: COD (Bayar di Tempat).

Silakan lakukan pembayaran ketika pesanan diterima.

Terima kasih telah berbelanja di toko kami. 🌱
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Informasi Log Notifikasi WhatsApp -->
                <div class="col-12">
                    <div class="card-custom p-4 shadow-sm bg-light text-muted">
                        <div class="d-flex align-items-center">
                            <i class="fab fa-whatsapp text-success fs-2 me-3"></i>
                            <div>
                                <h6 class="fw-bold mb-1 text-dark">Layanan Pesan WhatsApp Terintegrasi</h6>
                                <p class="mb-0 small">Fitur tautan langsung kirim WhatsApp manual ke pelanggan tetap aktif di setiap rincian transaksi dan pesanan. Tabel log riwayat notifikasi di database telah dinonaktifkan.</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>

    </div> <!-- End content-area -->

    <script>
        // Modal Tolak Pembayaran Data Filler
        const rejectModal = document.getElementById('rejectModal');
        if (rejectModal) {
            rejectModal.addEventListener('show.bs.modal', function (event) {
                const button = event.relatedTarget;
                const orderId = button.getAttribute('data-order-id');
                const proofId = button.getAttribute('data-proof-id');
                const orderCode = button.getAttribute('data-order-code');

                document.getElementById('rejectOrderId').value = orderId;
                document.getElementById('rejectProofId').value = proofId;
                document.getElementById('rejectOrderCodeText').innerText = orderCode;
            });
        }
    </script>

<?php require_once __DIR__ . '/components/footer.php'; ?>

