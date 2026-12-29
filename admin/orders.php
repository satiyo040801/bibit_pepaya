<?php
/**
 * Admin: Manajemen Pesanan Masuk (Order Management)
 * Terintegrasi dengan Fitur Akun Pelanggan, Nomor Resi, Catatan Admin, & Audit Tracking
 */

require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/../config/database.php';

$pageTitle = 'Manajemen Pesanan Masuk';
$currentPage = 'orders';

$db = getDBConnection();
if ($db) {
    autoCancelExpiredQrisOrders($db);
}
$message = '';
$messageType = '';

// Handle AJAX Detail Request for Modal
if (isset($_GET['action']) && $_GET['action'] === 'get_order_detail') {
    header('Content-Type: application/json; charset=utf-8');
    $oid = intval($_GET['id'] ?? 0);
    if (!$db || $oid <= 0) {
        echo json_encode(['success' => false, 'message' => 'ID Pesanan tidak valid']);
        exit;
    }

    try {
        $stmt = $db->prepare("
            SELECT o.*,
                   dp.produk_id AS product_id,
                   dp.nama_produk AS product_name,
                   dp.jumlah AS quantity,
                   dp.jumlah_bonus AS bonus_quantity,
                   dp.harga_satuan AS price_per_item,
                   COALESCE(p.username, '') AS customer_username,
                   p.email AS customer_email,
                   p.foto_profil AS customer_avatar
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
            LEFT JOIN pelanggan p ON o.id_pelanggan = p.id_pelanggan
            WHERE o.id = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $oid]);
        $order = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$order) {
            echo json_encode(['success' => false, 'message' => 'Pesanan tidak ditemukan']);
            exit;
        }

        // Ambil Bukti Pembayaran dari tabel `pembayaran`
        $stmtProof = $db->prepare("
            SELECT id AS id_bukti,
                   order_id AS id_pesanan,
                   metode_pembayaran,
                   jumlah_pembayaran AS nominal_pembayaran,
                   nama_file,
                   bukti_pembayaran AS path_file,
                   tipe_file,
                   status_verifikasi,
                   catatan_admin,
                   diverifikasi_oleh,
                   tanggal_verifikasi,
                   tanggal_pembayaran
            FROM pembayaran
            WHERE order_id = :oid AND bukti_pembayaran IS NOT NULL AND bukti_pembayaran != ''
            ORDER BY id DESC LIMIT 1
        ");
        $stmtProof->execute([':oid' => $oid]);
        $proof = $stmtProof->fetch(PDO::FETCH_ASSOC);

        // Ambil Riwayat Tracking dari tabel `riwayat`
        $stmtHist = $db->prepare("
            SELECT id, pesanan_id AS order_id,
                   nilai_lama AS status_sebelumnya,
                   nilai_baru AS status_baru,
                   keterangan, diubah_oleh, created_at
            FROM riwayat
            WHERE jenis_riwayat = 'pesanan' AND pesanan_id = :oid
            ORDER BY id ASC
        ");
        $stmtHist->execute([':oid' => $oid]);
        $history = $stmtHist->fetchAll(PDO::FETCH_ASSOC);

        echo json_encode([
            'success' => true,
            'order' => $order,
            'proof' => $proof,
            'history' => $history
        ]);
        exit;
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        exit;
    }
}

// Handle Form Submissions (POST)
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && $db) {
    $action = $_POST['action'] ?? '';
    $orderId = intval($_POST['order_id'] ?? 0);

    // Status Mapping Helper (5 Status Standar Seragam)
    $statusMap = [
        'Belum Dibayar' => 'pending',
        'Diproses'      => 'confirmed',
        'Dikirim'       => 'shipping',
        'Selesai'       => 'completed',
        'Ditolak'       => 'cancelled',
        'Menunggu Pembayaran' => 'pending',
        'Menunggu Verifikasi' => 'pending',
        'Pembayaran Berhasil' => 'confirmed',
        'Pesanan Diproses'    => 'confirmed',
        'Sedang Dikirim'      => 'shipping',
        'Pesanan Selesai'     => 'completed',
        'Pesanan Dibatalkan'  => 'cancelled',
        'Dibatalkan'          => 'cancelled',
        'Menunggu Konfirmasi Pembatalan' => 'pending'
    ];

    // Update Status Lengkap (dengan Resi & Catatan Admin)
    if ($action === 'update_order_status' && $orderId > 0) {
        $newOrderStatus = trim($_POST['order_status'] ?? 'Belum Dibayar');
        $nomorResi = trim($_POST['nomor_resi'] ?? '');
        $catatanAdmin = trim($_POST['catatan_admin'] ?? '');

        try {
            // Ambil data lama
            $stmtOld = $db->prepare("SELECT * FROM pesanan WHERE id = :id");
            $stmtOld->execute([':id' => $orderId]);
            $oldOrder = $stmtOld->fetch(PDO::FETCH_ASSOC);

            if ($oldOrder) {
                $oldOrderStatus = $oldOrder['order_status'] ?? 'Belum Dibayar';
                $legacyStatus = $statusMap[$newOrderStatus] ?? 'pending';

                // Syarat F: Cek dan kurangi stok jika status berpindah ke Diproses
                if (in_array($newOrderStatus, ['Diproses', 'Pesanan Diproses']) && in_array($oldOrderStatus, ['Belum Dibayar', 'Menunggu Pembayaran', 'Menunggu Verifikasi'])) {
                    $stmtCheckLog = $db->prepare("SELECT id FROM riwayat WHERE jenis_riwayat = 'stok' AND referensi = :ref AND tipe = 'out' LIMIT 1");
                    $stmtCheckLog->execute([':ref' => $oldOrder['order_code']]);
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
                                    throw new Exception("Stok bibit '{$prodData['name']}' tidak mencukupi untuk memproses pesanan ini. Stok saat ini: {$prodData['stock']}, dibutuhkan: {$deductQty}.");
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
                                    ':ref' => $oldOrder['order_code'],
                                    ':note' => "Pengurangan stok otomatis pesanan #{$oldOrder['order_code']} diubah ke Diproses ({$oldOrder['customer_name']})",
                                    ':oleh' => $_SESSION['admin_name'] ?? 'Admin'
                                ]);
                            }
                        }
                    }
                }

                // Tentukan status pembayaran baru
                $newPaymentStatus = $oldOrder['payment_status'];
                if (in_array($newOrderStatus, ['Diproses', 'Dikirim', 'Selesai', 'Pembayaran Berhasil', 'Pesanan Diproses', 'Sedang Dikirim', 'Pesanan Selesai']) && $oldOrder['payment_method'] !== 'COD') {
                    $newPaymentStatus = 'Berhasil';
                } elseif (in_array($newOrderStatus, ['Selesai', 'Pesanan Selesai']) && $oldOrder['payment_method'] === 'COD') {
                    $newPaymentStatus = 'Berhasil';
                } elseif (in_array($newOrderStatus, ['Ditolak', 'Pesanan Dibatalkan'])) {
                    $newPaymentStatus = 'Ditolak';
                }

                $stmtUp = $db->prepare("
                    UPDATE pesanan 
                    SET order_status = :order_status,
                        status = :legacy_status,
                        payment_status = :payment_status,
                        nomor_resi = :nomor_resi,
                        catatan_admin = :catatan_admin,
                        updated_at = NOW()
                    WHERE id = :id
                ");
                $stmtUp->execute([
                    ':order_status' => $newOrderStatus,
                    ':legacy_status' => $legacyStatus,
                    ':payment_status' => $newPaymentStatus,
                    ':nomor_resi' => !empty($nomorResi) ? $nomorResi : $oldOrder['nomor_resi'],
                    ':catatan_admin' => !empty($catatanAdmin) ? $catatanAdmin : $oldOrder['catatan_admin'],
                    ':id' => $orderId
                ]);

                // Catat Riwayat jika status berubah atau ada catatan baru
                if ($oldOrderStatus !== $newOrderStatus || !empty($catatanAdmin)) {
                    $keteranganHistory = $catatanAdmin;
                    if (empty($keteranganHistory)) {
                        if (in_array($newOrderStatus, ['Dikirim', 'Sedang Dikirim']) && !empty($nomorResi)) {
                            $keteranganHistory = "Pesanan dikirim dengan No. Resi: {$nomorResi}";
                        } else {
                            $keteranganHistory = "Status pesanan diperbarui menjadi {$newOrderStatus}";
                        }
                    }

                    $stmtHist = $db->prepare("
                        INSERT INTO riwayat (jenis_riwayat, pesanan_id, tipe, nilai_lama, nilai_baru, referensi, keterangan, diubah_oleh)
                        VALUES ('pesanan', :order_id, 'status', :status_sebelumnya, :status_baru, :ref, :keterangan, :diubah_oleh)
                    ");
                    $stmtHist->execute([
                        ':order_id' => $orderId,
                        ':status_sebelumnya' => $oldOrderStatus,
                        ':status_baru' => $newOrderStatus,
                        ':ref' => $oldOrder['order_code'],
                        ':keterangan' => $keteranganHistory,
                        ':diubah_oleh' => $_SESSION['admin_name'] ?? 'Admin'
                    ]);
                }

                $message = "Status pesanan {$oldOrder['order_code']} berhasil diperbarui menjadi: <strong>{$newOrderStatus}</strong>";
                $messageType = 'success';
            }
        } catch (PDOException $e) {
            $message = 'Gagal memperbarui status: ' . $e->getMessage();
            $messageType = 'danger';
        }
    }

    // Quick Status Update dari tabel
    if ($action === 'quick_update_status' && $orderId > 0) {
        $newOrderStatus = trim($_POST['order_status'] ?? '');
        try {
            $stmtOld = $db->prepare("SELECT * FROM pesanan WHERE id = :id");
            $stmtOld->execute([':id' => $orderId]);
            $oldOrder = $stmtOld->fetch(PDO::FETCH_ASSOC);

            if ($oldOrder && !empty($newOrderStatus)) {
                $oldOrderStatus = $oldOrder['order_status'] ?? 'Belum Dibayar';
                $legacyStatus = $statusMap[$newOrderStatus] ?? 'pending';

                // Syarat F: Cek dan kurangi stok jika status berpindah ke Diproses
                if (in_array($newOrderStatus, ['Diproses', 'Pesanan Diproses']) && in_array($oldOrderStatus, ['Belum Dibayar', 'Menunggu Pembayaran', 'Menunggu Verifikasi'])) {
                    $stmtCheckLog = $db->prepare("SELECT id FROM riwayat WHERE jenis_riwayat = 'stok' AND referensi = :ref AND tipe = 'out' LIMIT 1");
                    $stmtCheckLog->execute([':ref' => $oldOrder['order_code']]);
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
                                    throw new Exception("Stok bibit '{$prodData['name']}' tidak mencukupi untuk memproses pesanan ini. Stok saat ini: {$prodData['stock']}, dibutuhkan: {$deductQty}.");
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
                                    ':ref' => $oldOrder['order_code'],
                                    ':note' => "Pengurangan stok otomatis pesanan #{$oldOrder['order_code']} diubah ke Diproses ({$oldOrder['customer_name']})",
                                    ':oleh' => $_SESSION['admin_name'] ?? 'Admin'
                                ]);
                            }
                        }
                    }
                }

                // Sesuaikan status pembayaran jika status diubah
                $newPaymentStatus = $oldOrder['payment_status'];
                if (in_array($newOrderStatus, ['Diproses', 'Dikirim', 'Selesai']) && $oldOrder['payment_method'] !== 'COD') {
                    $newPaymentStatus = 'Berhasil';
                } elseif ($newOrderStatus === 'Selesai' && $oldOrder['payment_method'] === 'COD') {
                    $newPaymentStatus = 'Berhasil';
                } elseif ($newOrderStatus === 'Ditolak') {
                    $newPaymentStatus = 'Ditolak';
                }

                $stmtUp = $db->prepare("
                    UPDATE pesanan 
                    SET order_status = :order_status,
                        status = :legacy_status,
                        payment_status = :payment_status,
                        updated_at = NOW()
                    WHERE id = :id
                ");
                $stmtUp->execute([
                    ':order_status' => $newOrderStatus,
                    ':legacy_status' => $legacyStatus,
                    ':payment_status' => $newPaymentStatus,
                    ':id' => $orderId
                ]);

                if ($oldOrderStatus !== $newOrderStatus) {
                    $stmtHist = $db->prepare("
                        INSERT INTO riwayat (jenis_riwayat, pesanan_id, tipe, nilai_lama, nilai_baru, referensi, keterangan, diubah_oleh)
                        VALUES ('pesanan', :order_id, 'status', :status_sebelumnya, :status_baru, :ref, :keterangan, :diubah_oleh)
                    ");
                    $stmtHist->execute([
                        ':order_id' => $orderId,
                        ':status_sebelumnya' => $oldOrderStatus,
                        ':status_baru' => $newOrderStatus,
                        ':ref' => $oldOrder['order_code'],
                        ':keterangan' => "Pembaruan cepat status pesanan",
                        ':diubah_oleh' => $_SESSION['admin_name'] ?? 'Admin'
                    ]);
                }

                $message = "Status pesanan {$oldOrder['order_code']} berhasil diperbarui.";
                $messageType = 'success';
            }
        } catch (PDOException $e) {
            $message = 'Gagal memperbarui status: ' . $e->getMessage();
            $messageType = 'danger';
        }
    }

    // Konfirmasi Pembatalan oleh Admin (Approve Pengajuan Pembatalan)
    if ($action === 'approve_cancellation' && $orderId > 0) {
        $adminNote = trim($_POST['admin_note'] ?? '');
        try {
            $stmtOld = $db->prepare("
                SELECT o.*, dp.produk_id AS product_id, dp.nama_produk AS product_name, dp.jumlah AS quantity
                FROM pesanan o
                LEFT JOIN (
                    SELECT pesanan_id, MIN(produk_id) AS produk_id,
                           GROUP_CONCAT(nama_produk SEPARATOR ', ') AS nama_produk,
                           SUM(jumlah) AS jumlah
                    FROM detail_pesanan GROUP BY pesanan_id
                ) dp ON o.id = dp.pesanan_id
                WHERE o.id = :id FOR UPDATE
            ");
            $stmtOld->execute([':id' => $orderId]);
            $oldOrder = $stmtOld->fetch(PDO::FETCH_ASSOC);

            if ($oldOrder) {
                $stmtUp = $db->prepare("
                    UPDATE pesanan 
                    SET order_status = 'Dibatalkan',
                        status = 'cancelled',
                        payment_status = 'Dibatalkan',
                        catatan_admin = CONCAT(COALESCE(catatan_admin, ''), ' [Pembatalan disetujui admin: ', :note, ']'),
                        confirmed_by = :admin_name,
                        confirmed_at = NOW(),
                        updated_at = NOW()
                    WHERE id = :id
                ");
                $stmtUp->execute([
                    ':note' => !empty($adminNote) ? $adminNote : 'Disetujui oleh admin',
                    ':admin_name' => $_SESSION['admin_name'] ?? 'Admin',
                    ':id' => $orderId
                ]);

                $stmtPay = $db->prepare("UPDATE pembayaran SET status_verifikasi = 'Dibatalkan', updated_at = NOW() WHERE order_id = :id");
                $stmtPay->execute([':id' => $orderId]);

                $stmtHist = $db->prepare("
                    INSERT INTO riwayat (jenis_riwayat, pesanan_id, tipe, nilai_lama, nilai_baru, referensi, keterangan, diubah_oleh)
                    VALUES ('pesanan', :order_id, 'status', :status_sebelumnya, 'Dibatalkan', :ref, :keterangan, :diubah_oleh)
                ");
                $stmtHist->execute([
                    ':order_id' => $orderId,
                    ':status_sebelumnya' => $oldOrder['order_status'],
                    ':ref' => $oldOrder['order_code'],
                    ':keterangan' => "Pengajuan pembatalan pesanan disetujui oleh admin. " . (!empty($adminNote) ? "Catatan: {$adminNote}" : ""),
                    ':diubah_oleh' => $_SESSION['admin_name'] ?? 'Admin'
                ]);

                // Pulihkan stok jika sebelumnya sempat terpotong
                $stmtStockOut = $db->prepare("SELECT produk_id, jumlah FROM riwayat WHERE jenis_riwayat = 'stok' AND referensi = :ref AND tipe = 'out'");
                $stmtStockOut->execute([':ref' => $oldOrder['order_code']]);
                foreach ($stmtStockOut->fetchAll(PDO::FETCH_ASSOC) as $stockOut) {
                    $pid = intval($stockOut['produk_id']);
                    $returnQty = intval($stockOut['jumlah']);
                    if ($pid <= 0 || $returnQty <= 0) continue;

                    $db->prepare("UPDATE produk SET stock = stock + :qty WHERE id = :pid")->execute([':qty' => $returnQty, ':pid' => $pid]);
                    $stmtCurStock = $db->prepare("SELECT stock FROM produk WHERE id = :pid");
                    $stmtCurStock->execute([':pid' => $pid]);
                    $currentStock = intval($stmtCurStock->fetchColumn());

                    $db->prepare("
                        INSERT INTO riwayat (jenis_riwayat, pesanan_id, produk_id, tipe, jumlah, nilai_lama, nilai_baru, referensi, keterangan, diubah_oleh)
                        VALUES ('stok', :oid, :pid, 'in', :qty, :prev_stock, :curr_stock, :ref, :note, :oleh)
                    ")->execute([
                        ':oid' => $orderId,
                        ':pid' => $pid,
                        ':qty' => $returnQty,
                        ':prev_stock' => (string) ($currentStock - $returnQty),
                        ':curr_stock' => (string) $currentStock,
                        ':ref' => $oldOrder['order_code'],
                        ':note' => "Pengembalian stok pesanan #{$oldOrder['order_code']} pembatalan disetujui admin",
                        ':oleh' => $_SESSION['admin_name'] ?? 'Admin'
                    ]);
                }

                require_once __DIR__ . '/../services/WhatsAppService.php';
                $waMsg = WhatsAppService::buildOrderCancellationConfirmedMessage($oldOrder, $adminNote);
                $waUrl = WhatsAppService::getDirectWhatsAppUrl($oldOrder['customer_phone'], $waMsg);

                $message = "Pengajuan pembatalan pesanan <strong>#{$oldOrder['order_code']}</strong> berhasil disetujui. Status resmi diubah menjadi <strong>Dibatalkan</strong>. <a href='{$waUrl}' target='_blank' class='btn btn-sm btn-success fw-bold ms-2'><i class='fab fa-whatsapp me-1'></i> Kirim Notifikasi WA ke Pelanggan</a>";
                $messageType = 'success';
            }
        } catch (PDOException $e) {
            $message = 'Gagal mengonfirmasi pembatalan: ' . $e->getMessage();
            $messageType = 'danger';
        }
    }

    // Penolakan Pembatalan oleh Admin (Reject Pengajuan Pembatalan)
    if ($action === 'reject_cancellation' && $orderId > 0) {
        $rejectReason = trim($_POST['reject_reason'] ?? 'Pesanan sudah masuk antrean persiapan kebun.');
        try {
            $stmtOld = $db->prepare("SELECT * FROM pesanan WHERE id = :id FOR UPDATE");
            $stmtOld->execute([':id' => $orderId]);
            $oldOrder = $stmtOld->fetch(PDO::FETCH_ASSOC);

            if ($oldOrder) {
                $revertStatus = 'Belum Dibayar';
                $legacyStatus = 'pending';

                $stmtUp = $db->prepare("
                    UPDATE pesanan 
                    SET order_status = :order_status,
                        status = :status,
                        catatan_admin = CONCAT(COALESCE(catatan_admin, ''), ' [Pengajuan pembatalan ditolak admin: ', :reason, ']'),
                        updated_at = NOW()
                    WHERE id = :id
                ");
                $stmtUp->execute([
                    ':order_status' => $revertStatus,
                    ':status' => $legacyStatus,
                    ':reason' => $rejectReason,
                    ':id' => $orderId
                ]);

                $stmtHist = $db->prepare("
                    INSERT INTO riwayat (jenis_riwayat, pesanan_id, tipe, nilai_lama, nilai_baru, referensi, keterangan, diubah_oleh)
                    VALUES ('pesanan', :order_id, 'status', :status_sebelumnya, :status_baru, :ref, :keterangan, :diubah_oleh)
                ");
                $stmtHist->execute([
                    ':order_id' => $orderId,
                    ':status_sebelumnya' => $oldOrder['order_status'],
                    ':status_baru' => $revertStatus,
                    ':ref' => $oldOrder['order_code'],
                    ':keterangan' => "Pengajuan pembatalan ditolak oleh admin. Alasan: {$rejectReason}",
                    ':diubah_oleh' => $_SESSION['admin_name'] ?? 'Admin'
                ]);

                require_once __DIR__ . '/../services/WhatsAppService.php';
                $waMsg = WhatsAppService::buildOrderCancellationRejectedMessage($oldOrder, $rejectReason);
                $waUrl = WhatsAppService::getDirectWhatsAppUrl($oldOrder['customer_phone'], $waMsg);

                $message = "Pengajuan pembatalan pesanan <strong>#{$oldOrder['order_code']}</strong> berhasil ditolak. Status pesanan dikembalikan ke <strong>{$revertStatus}</strong>. <a href='{$waUrl}' target='_blank' class='btn btn-sm btn-success fw-bold ms-2'><i class='fab fa-whatsapp me-1'></i> Kirim Notifikasi WA ke Pelanggan</a>";
                $messageType = 'warning';
            }
        } catch (PDOException $e) {
            $message = 'Gagal menolak pembatalan: ' . $e->getMessage();
            $messageType = 'danger';
        }
    }

    // Hapus Pesanan
    if ($action === 'delete_order' && $orderId > 0) {
        try {
            $stmt = $db->prepare("DELETE FROM pesanan WHERE id = :id");
            $stmt->execute([':id' => $orderId]);
            $message = 'Data pesanan berhasil dihapus.';
            $messageType = 'success';
        } catch (PDOException $e) {
            $message = 'Gagal menghapus pesanan: ' . $e->getMessage();
            $messageType = 'danger';
        }
    }
}

// Filter & Search
$statusFilter = $_GET['status'] ?? 'all';
$search = trim($_GET['search'] ?? '');

$orders = [];
$countPendingCancel = 0;
if ($db) {
    try {
        $countPendingCancel = (int) $db->query("SELECT COUNT(*) FROM pesanan WHERE order_status = 'Menunggu Konfirmasi Pembatalan'")->fetchColumn();

        $sql = "
            SELECT o.*,
                   dp.produk_id AS product_id,
                   dp.nama_produk AS product_name,
                   dp.jumlah AS quantity,
                   dp.jumlah_bonus AS bonus_quantity,
                   dp.harga_satuan AS price_per_item,
                   COALESCE(p.username, '') AS customer_username,
                   p.foto_profil AS customer_avatar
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
            LEFT JOIN pelanggan p ON o.id_pelanggan = p.id_pelanggan
            WHERE 1=1
        ";
        $params = [];

        if ($statusFilter !== 'all') {
            if ($statusFilter === 'Menunggu Konfirmasi Pembatalan') {
                $sql .= " AND o.order_status = 'Menunggu Konfirmasi Pembatalan'";
            } elseif ($statusFilter === 'Belum Dibayar') {
                $sql .= " AND (o.order_status = 'Belum Dibayar' OR o.order_status = 'Menunggu Pembayaran' OR o.order_status = 'Menunggu Verifikasi')";
            } elseif ($statusFilter === 'Diproses') {
                $sql .= " AND (o.order_status = 'Diproses' OR o.order_status = 'Pesanan Diproses' OR o.order_status = 'Pembayaran Berhasil')";
            } elseif ($statusFilter === 'Dikirim') {
                $sql .= " AND (o.order_status = 'Dikirim' OR o.order_status = 'Sedang Dikirim')";
            } elseif ($statusFilter === 'Selesai') {
                $sql .= " AND (o.order_status = 'Selesai' OR o.order_status = 'Pesanan Selesai')";
            } elseif ($statusFilter === 'Ditolak') {
                $sql .= " AND (o.order_status = 'Ditolak' OR o.order_status = 'Pesanan Dibatalkan' OR o.order_status = 'Dibatalkan' OR o.status = 'cancelled')";
            } else {
                $sql .= " AND o.order_status = :order_status";
                $params[':order_status'] = $statusFilter;
            }
        }

        if (!empty($search)) {
            $sql .= " AND (o.order_code LIKE :search OR o.customer_name LIKE :search OR o.customer_phone LIKE :search OR p.username LIKE :search OR dp.nama_produk LIKE :search)";
            $params[':search'] = '%' . $search . '%';
        }

        $sql .= " ORDER BY o.created_at DESC";
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $orders = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        $message = 'Gagal memuat pesanan: ' . $e->getMessage();
        $messageType = 'danger';
    }
}

require_once __DIR__ . '/components/header.php';
require_once __DIR__ . '/components/sidebar.php';
?>

<div class="main-wrapper">
    <?php require_once __DIR__ . '/components/navbar.php'; ?>

    <div class="content-area">
        <?php if (!empty($message)): ?>
            <div class="alert alert-<?= $messageType ?> alert-dismissible fade show mb-4" role="alert">
                <?= $message ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
            <div>
                <h4 class="fw-bold mb-1" style="color: var(--bb-dark);">Daftar Pesanan Masuk</h4>
                <p class="text-muted small mb-0">Kelola pesanan pelanggan, atur nomor resi kurir, dan pantau status pengiriman.</p>
            </div>

            <!-- Filter Status 5 Tahapan Standar & Konfirmasi Batal -->
            <div class="btn-group btn-group-sm flex-wrap">
                <a href="orders.php?status=all" class="btn <?= $statusFilter === 'all' ? 'btn-dark' : 'btn-outline-secondary' ?>">Semua</a>
                <a href="orders.php?status=Belum Dibayar" class="btn <?= ($statusFilter === 'Belum Dibayar' || $statusFilter === 'Menunggu Pembayaran' || $statusFilter === 'Menunggu Verifikasi') ? 'btn-secondary text-white' : 'btn-outline-secondary' ?>">Belum Dibayar</a>
                <a href="orders.php?status=Diproses" class="btn <?= ($statusFilter === 'Diproses' || $statusFilter === 'Pesanan Diproses' || $statusFilter === 'Pembayaran Berhasil') ? 'btn-primary text-white' : 'btn-outline-secondary' ?>">Diproses</a>
                <a href="orders.php?status=Dikirim" class="btn <?= ($statusFilter === 'Dikirim' || $statusFilter === 'Sedang Dikirim') ? 'btn-warning text-dark' : 'btn-outline-secondary' ?>">Dikirim</a>
                <a href="orders.php?status=Selesai" class="btn <?= ($statusFilter === 'Selesai' || $statusFilter === 'Pesanan Selesai') ? 'btn-success text-white' : 'btn-outline-secondary' ?>">Selesai</a>
                <a href="orders.php?status=Ditolak" class="btn <?= ($statusFilter === 'Ditolak' || $statusFilter === 'Pesanan Dibatalkan') ? 'btn-danger text-white' : 'btn-outline-secondary' ?>">Ditolak</a>
                <a href="orders.php?status=Menunggu Konfirmasi Pembatalan" class="btn <?= ($statusFilter === 'Menunggu Konfirmasi Pembatalan') ? 'btn-warning text-dark fw-bold' : 'btn-outline-warning text-dark' ?>">
                    <i class="fas fa-clock-rotate-left me-1"></i> Konfirmasi Batal
                    <?php if ($countPendingCancel > 0): ?>
                        <span class="badge bg-danger text-white ms-1 rounded-pill"><?= $countPendingCancel ?></span>
                    <?php endif; ?>
                </a>
            </div>
        </div>

        <?php if ($countPendingCancel > 0 && $statusFilter !== 'Menunggu Konfirmasi Pembatalan'): ?>
            <div class="alert alert-warning border border-warning d-flex flex-wrap align-items-center justify-content-between p-3 rounded-3 shadow-sm mb-4">
                <div class="d-flex align-items-center gap-2">
                    <i class="fas fa-exclamation-triangle fs-4 text-warning"></i>
                    <div>
                        <strong>Terdapat <?= $countPendingCancel ?> pesanan yang menunggu konfirmasi pembatalan dari pelanggan!</strong>
                        <div class="small text-muted">Pelanggan telah mengajukan pembatalan (maks 10 menit). Silakan tinjau dan konfirmasi.</div>
                    </div>
                </div>
                <a href="orders.php?status=Menunggu Konfirmasi Pembatalan" class="btn btn-warning btn-sm text-dark fw-bold text-nowrap">
                    <i class="fas fa-list-check me-1"></i> Tinjau Pengajuan Batal (<?= $countPendingCancel ?>)
                </a>
            </div>
        <?php endif; ?>

        <!-- Search Bar -->
        <div class="card-custom p-3 mb-4">
            <form method="GET" action="orders.php" class="row g-2">
                <input type="hidden" name="status" value="<?= htmlspecialchars($statusFilter) ?>">
                <div class="col-md-9">
                    <div class="input-group input-group-sm">
                        <span class="input-group-text bg-light"><i class="fas fa-search"></i></span>
                        <input type="text" name="search" class="form-control" placeholder="Cari Kode Order, Nama Pelanggan, No WhatsApp, atau Username..." value="<?= htmlspecialchars($search) ?>">
                    </div>
                </div>
                <div class="col-md-3 d-flex gap-2">
                    <button type="submit" class="btn btn-sm btn-success w-100"><i class="fas fa-filter me-1"></i> Cari & Filter</button>
                    <?php if (!empty($search) || $statusFilter !== 'all'): ?>
                        <a href="orders.php" class="btn btn-sm btn-light border" title="Reset Filter"><i class="fas fa-undo"></i></a>
                    <?php endif; ?>
                </div>
            </form>
        </div>

        <!-- Orders Table -->
        <div class="card-custom">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light small">
                        <tr>
                            <th>Kode Order & Waktu</th>
                            <th>Pelanggan</th>
                            <th>Paket & Qty</th>
                            <th>Total Tagihan</th>
                            <th>Metode Bayar</th>
                            <th>Status Pesanan</th>
                            <th>No. Resi</th>
                            <th class="text-center">Aksi & Detail</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($orders)): ?>
                            <tr>
                                <td colspan="8" class="text-center py-5 text-muted">
                                    <i class="fas fa-box-open fs-2 d-block mb-2 text-secondary"></i>
                                    Tidak ada data pesanan yang sesuai dengan filter.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($orders as $o): ?>
                                <?php
                                    $orderStatus = $o['order_status'] ?? 'Belum Dibayar';
                                    $statusBadgeClass = match($orderStatus) {
                                        'Belum Dibayar', 'Menunggu Pembayaran', 'Menunggu Verifikasi' => 'bg-secondary text-white',
                                        'Diproses', 'Pembayaran Berhasil', 'Pesanan Diproses'          => 'bg-primary text-white',
                                        'Dikirim', 'Sedang Dikirim'                                   => 'bg-warning text-dark',
                                        'Selesai', 'Pesanan Selesai'                                  => 'bg-success text-white',
                                        'Ditolak', 'Pesanan Dibatalkan', 'Dibatalkan'                 => 'bg-danger text-white',
                                        'Menunggu Konfirmasi Pembatalan'                              => 'bg-warning text-dark border border-warning',
                                        default                                                       => 'bg-secondary text-white'
                                    };

                                    // Format phone for WhatsApp
                                    $cleanPhone = preg_replace('/[^0-9]/', '', $o['customer_phone']);
                                    if (str_starts_with($cleanPhone, '0')) {
                                        $cleanPhone = '62' . substr($cleanPhone, 1);
                                    }
                                    $waUrl = "https://wa.me/{$cleanPhone}?text=" . urlencode("Halo Bapak/Ibu {$o['customer_name']}, kami dari BaleBibit ingin mengonfirmasi pesanan bibit pepaya Anda (Kode: {$o['order_code']})...");
                                ?>
                                <tr <?= ($orderStatus === 'Menunggu Konfirmasi Pembatalan') ? 'class="table-warning bg-warning-subtle"' : '' ?>>
                                    <td>
                                        <span class="fw-bold font-monospace text-dark"><?= htmlspecialchars($o['order_code']) ?></span><br>
                                        <small class="text-muted"><i class="far fa-clock me-1"></i><?= date('d M Y, H:i', strtotime($o['created_at'])) ?></small>
                                    </td>
                                    <td>
                                        <div class="d-flex align-items-center gap-2">
                                            <div>
                                                <span class="fw-semibold text-dark"><?= htmlspecialchars($o['customer_name']) ?></span>
                                                <?php if (!empty($o['id_pelanggan'])): ?>
                                                    <span class="badge bg-success-subtle text-success py-0 px-1 ms-1" style="font-size: 10px;" title="Terdaftar sebagai member">
                                                        <i class="fas fa-user-check"></i> Member
                                                    </span>
                                                <?php endif; ?>
                                                <br>
                                                <small class="text-muted"><?= htmlspecialchars($o['customer_phone']) ?></small>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="fw-semibold text-dark"><?= htmlspecialchars($o['product_name']) ?></span><br>
                                        <span class="badge bg-light text-dark border"><?= $o['quantity'] ?> pohon</span>
                                    </td>
                                    <td>
                                        <span class="fw-bold text-success fs-6">Rp <?= number_format($o['total_price'], 0, ',', '.') ?></span><br>
                                        <small class="text-muted" style="font-size: 11px;">
                                            Subtotal: Rp <?= number_format($o['subtotal'] ?: ($o['price_per_item'] * $o['quantity']), 0, ',', '.') ?><br>
                                            Ongkir: <?= $o['shipping_cost'] > 0 ? 'Rp ' . number_format($o['shipping_cost'], 0, ',', '.') : 'Rp 0' ?>
                                            <?= !empty($o['shipping_distance_km']) ? ' (' . number_format($o['shipping_distance_km'], 1) . ' km)' : '' ?>
                                        </small>
                                    </td>
                                    <td>
                                        <span class="badge bg-light text-dark border small mb-1"><?= htmlspecialchars($o['payment_method'] ?? 'QRIS') ?></span><br>
                                        <?php
                                            $pStatus = $o['payment_status'] ?? 'Menunggu Pembayaran';
                                            $pBadge = match($pStatus) {
                                                'Berhasil' => 'bg-success',
                                                'Menunggu Verifikasi' => 'bg-warning text-dark',
                                                'Ditolak' => 'bg-danger',
                                                'Belum Dibayar (COD)' => 'bg-info text-dark',
                                                default => 'bg-secondary'
                                            };
                                        ?>
                                        <a href="payments.php?search=<?= urlencode($o['order_code']) ?>" class="badge <?= $pBadge ?> text-decoration-none" title="Lihat di Manajemen Pembayaran">
                                            <?= htmlspecialchars($pStatus) ?>
                                        </a>
                                    </td>
                                    <td>
                                        <!-- Quick Status Selector (5 Status Standar) -->
                                        <form method="POST" action="orders.php" class="d-inline">
                                            <input type="hidden" name="action" value="quick_update_status">
                                            <input type="hidden" name="order_id" value="<?= $o['id'] ?>">
                                            <select name="order_status" class="form-select form-select-sm badge <?= $statusBadgeClass ?>" onchange="this.form.submit()" style="cursor: pointer; width: auto; font-weight: 600; text-align: left;">
                                                <option value="Belum Dibayar" <?= ($orderStatus === 'Belum Dibayar' || $orderStatus === 'Menunggu Pembayaran' || $orderStatus === 'Menunggu Verifikasi') ? 'selected' : '' ?>>Belum Dibayar</option>
                                                <option value="Diproses" <?= ($orderStatus === 'Diproses' || $orderStatus === 'Pesanan Diproses' || $orderStatus === 'Pembayaran Berhasil') ? 'selected' : '' ?>>Diproses</option>
                                                <option value="Dikirim" <?= ($orderStatus === 'Dikirim' || $orderStatus === 'Sedang Dikirim') ? 'selected' : '' ?>>Dikirim</option>
                                                <option value="Selesai" <?= ($orderStatus === 'Selesai' || $orderStatus === 'Pesanan Selesai') ? 'selected' : '' ?>>Selesai</option>
                                                <option value="Ditolak" <?= ($orderStatus === 'Ditolak' || $orderStatus === 'Pesanan Dibatalkan' || $orderStatus === 'Dibatalkan') ? 'selected' : '' ?>>Ditolak</option>
                                                <option value="Menunggu Konfirmasi Pembatalan" <?= ($orderStatus === 'Menunggu Konfirmasi Pembatalan') ? 'selected' : '' ?>>Menunggu Konfirmasi Batal</option>
                                            </select>
                                        </form>
                                    </td>
                                    <td>
                                        <?php if (!empty($o['nomor_resi'])): ?>
                                            <span class="badge bg-light text-primary border font-monospace" title="Nomor Resi Pengiriman">
                                                <i class="fas fa-truck me-1"></i><?= htmlspecialchars($o['nomor_resi']) ?>
                                            </span>
                                        <?php else: ?>
                                            <span class="text-muted small fst-italic">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center">
                                        <?php if ($orderStatus === 'Menunggu Konfirmasi Pembatalan'): ?>
                                            <div class="d-flex flex-column gap-1">
                                                <button type="button" class="btn btn-warning btn-sm fw-bold text-dark shadow-sm" onclick="openCancellationModal(<?= htmlspecialchars(json_encode($o)) ?>)" title="Tinjau & Konfirmasi Pengajuan Pembatalan">
                                                    <i class="fas fa-clipboard-check me-1"></i> Konfirmasi Batal
                                                </button>
                                                <div class="btn-group btn-group-sm">
                                                    <button type="button" class="btn btn-outline-primary" onclick="openOrderDetail(<?= $o['id'] ?>)" title="Lihat Detail">
                                                        <i class="fas fa-eye"></i>
                                                    </button>
                                                    <a href="<?= $waUrl ?>" target="_blank" class="btn btn-outline-success" title="Hubungi Pelanggan via WhatsApp">
                                                        <i class="fab fa-whatsapp"></i>
                                                    </a>
                                                    <button type="button" class="btn btn-outline-warning" onclick="openEditStatusModal(<?= htmlspecialchars(json_encode($o)) ?>)" title="Update Status Lainnya">
                                                        <i class="fas fa-edit"></i>
                                                    </button>
                                                </div>
                                            </div>
                                        <?php else: ?>
                                            <div class="btn-group btn-group-sm">
                                                <!-- Detail Button -->
                                                <button type="button" class="btn btn-outline-primary" onclick="openOrderDetail(<?= $o['id'] ?>)" title="Lihat Detail Pesanan & Audit Status">
                                                    <i class="fas fa-eye"></i>
                                                </button>
                                                <!-- Edit Status & Resi Modal Trigger -->
                                                <button type="button" class="btn btn-outline-warning" onclick="openEditStatusModal(<?= htmlspecialchars(json_encode($o)) ?>)" title="Update Status, Resi & Catatan Admin">
                                                    <i class="fas fa-edit"></i>
                                                </button>
                                                <!-- Print Invoice Button -->
                                                <a href="../customer/invoice.php?code=<?= urlencode($o['order_code']) ?>" target="_blank" class="btn btn-outline-secondary" title="Cetak Invoice Pesanan">
                                                    <i class="fas fa-print"></i>
                                                </a>
                                                <!-- WhatsApp Button -->
                                                <a href="<?= $waUrl ?>" target="_blank" class="btn btn-outline-success" title="Hubungi Pelanggan via WhatsApp">
                                                    <i class="fab fa-whatsapp"></i>
                                                </a>
                                                <!-- Delete Button -->
                                                <form method="POST" action="orders.php" class="d-inline" onsubmit="return confirm('Apakah Anda yakin ingin menghapus data pesanan ini?');">
                                                    <input type="hidden" name="action" value="delete_order">
                                                    <input type="hidden" name="order_id" value="<?= $o['id'] ?>">
                                                    <button type="submit" class="btn btn-outline-danger" title="Hapus">
                                                        <i class="fas fa-trash"></i>
                                                    </button>
                                                </form>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

    </div>
</div>

<!-- Modal Konfirmasi Pembatalan Pesanan oleh Admin -->
<div class="modal fade" id="modalConfirmCancellation" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-warning text-dark py-3">
                <h5 class="modal-title fw-bold">
                    <i class="fas fa-clipboard-check me-2"></i> Konfirmasi Pembatalan Pesanan
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <div class="alert alert-light border small mb-3">
                    <div class="d-flex justify-content-between mb-1">
                        <span class="text-muted">Kode Pesanan:</span>
                        <strong id="cancelModalOrderCode" class="font-monospace text-primary"></strong>
                    </div>
                    <div class="d-flex justify-content-between mb-1">
                        <span class="text-muted">Nama Pelanggan:</span>
                        <span id="cancelModalCustomerName" class="fw-semibold text-dark"></span>
                    </div>
                    <div class="d-flex justify-content-between mb-1">
                        <span class="text-muted">Paket Bibit:</span>
                        <span id="cancelModalProductName" class="fw-semibold"></span>
                    </div>
                    <div class="d-flex justify-content-between mb-1">
                        <span class="text-muted">Total Tagihan:</span>
                        <strong id="cancelModalTotalPrice" class="text-success"></strong>
                    </div>
                    <div class="d-flex justify-content-between">
                        <span class="text-muted">Metode Pembayaran:</span>
                        <span id="cancelModalPaymentMethod" class="badge bg-light text-dark border"></span>
                    </div>

                    <div class="mt-3 p-2 bg-white rounded border">
                        <strong class="text-danger small d-block mb-1">
                            <i class="fas fa-comment-dots me-1"></i> Catatan / Alasan Pengajuan Pembatalan:
                        </strong>
                        <div id="cancelModalCustomerReason" class="small text-secondary fst-italic">
                            -
                        </div>
                    </div>
                </div>

                <!-- Nav Tabs Pill: Setujui vs Tolak -->
                <ul class="nav nav-pills nav-fill mb-3" id="cancelPillsTab" role="tablist">
                    <li class="nav-item">
                        <button class="nav-link active fw-bold border" id="pills-approve-tab" data-bs-toggle="pill" data-bs-target="#pills-approve" type="button">
                            <i class="fas fa-check-circle me-1 text-success"></i> Setujui Pembatalan
                        </button>
                    </li>
                    <li class="nav-item">
                        <button class="nav-link fw-bold border" id="pills-reject-tab" data-bs-toggle="pill" data-bs-target="#pills-reject" type="button">
                            <i class="fas fa-times-circle me-1 text-danger"></i> Tolak Pembatalan
                        </button>
                    </li>
                </ul>

                <div class="tab-content">
                    <!-- Tab 1: Setujui Pembatalan -->
                    <div class="tab-pane fade show active" id="pills-approve">
                        <form method="POST" action="orders.php">
                            <input type="hidden" name="action" value="approve_cancellation">
                            <input type="hidden" name="order_id" id="approveModalOrderId">

                            <p class="small text-muted mb-3">
                                <i class="fas fa-info-circle text-primary me-1"></i>
                                Dengan menyetujui, status pesanan akan resmi diubah menjadi <strong>Dibatalkan</strong>, tagihan dibatalkan, dan kuota stok bibit akan otomatis dipulihkan jika sebelumnya dipotong.
                            </p>

                            <div class="mb-3">
                                <label class="form-label small fw-semibold">Catatan Admin untuk Pelanggan (Opsional):</label>
                                <textarea name="admin_note" class="form-control form-control-sm" rows="2" placeholder="Contoh: Pembatalan disetujui sesuai permintaan pembeli."></textarea>
                            </div>

                            <button type="submit" class="btn btn-danger btn-sm w-100 fw-bold py-2" onclick="return confirm('Apakah Anda yakin ingin MENYETUJUI pembatalan pesanan ini?');">
                                <i class="fas fa-check-circle me-1"></i> Setujui & Batalkan Pesanan
                            </button>
                        </form>
                    </div>

                    <!-- Tab 2: Tolak Pembatalan -->
                    <div class="tab-pane fade" id="pills-reject">
                        <form method="POST" action="orders.php">
                            <input type="hidden" name="action" value="reject_cancellation">
                            <input type="hidden" name="order_id" id="rejectModalOrderId">

                            <p class="small text-muted mb-3">
                                <i class="fas fa-exclamation-circle text-warning me-1"></i>
                                Status pesanan akan dikembalikan ke <strong>Belum Dibayar</strong> dan transaksi tetap dilanjutkan.
                            </p>

                            <div class="mb-3">
                                <label class="form-label small fw-semibold">Alasan Penolakan Pembatalan <span class="text-danger">*</span>:</label>
                                <textarea name="reject_reason" class="form-control form-control-sm" rows="2" required placeholder="Contoh: Pesanan telah selesai disiapkan dan sedang dalam perjalanan kurir."></textarea>
                            </div>

                            <button type="submit" class="btn btn-secondary btn-sm w-100 fw-bold py-2" onclick="return confirm('Apakah Anda yakin ingin MENOLAK pengajuan pembatalan pesanan ini?');">
                                <i class="fas fa-ban me-1"></i> Tolak Pengajuan Pembatalan
                            </button>
                        </form>
                    </div>
                </div>
            </div>
            <div class="modal-footer bg-light py-2">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal Update Status & Resi -->
<div class="modal fade" id="modalEditStatus" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" action="orders.php" class="modal-content border-0 shadow">
            <input type="hidden" name="action" value="update_order_status">
            <input type="hidden" name="order_id" id="editStatusOrderId">

            <div class="modal-header bg-success text-white py-3">
                <h5 class="modal-title fw-bold">
                    <i class="fas fa-shipping-fast me-2"></i> Update Status & Pengiriman
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <div class="alert alert-light border small mb-3">
                    Kode Pesanan: <strong id="editStatusOrderCode" class="text-success font-monospace"></strong><br>
                    Pemesan: <span id="editStatusCustomerName" class="fw-semibold"></span>
                </div>

                <div class="mb-3">
                    <label class="form-label fw-semibold small">Tahapan Status Pesanan <span class="text-danger">*</span></label>
                    <select name="order_status" id="editStatusSelect" class="form-select" required onchange="toggleResiField(this.value)">
                        <option value="Belum Dibayar">1. Belum Dibayar</option>
                        <option value="Diproses">2. Diproses (Bibit Disiapkan)</option>
                        <option value="Dikirim">3. Dikirim (Kurir / Ekspedisi)</option>
                        <option value="Selesai">4. Selesai (Diterima Pembeli)</option>
                        <option value="Ditolak">5. Ditolak</option>
                        <option value="Menunggu Konfirmasi Pembatalan">Menunggu Konfirmasi Pembatalan</option>
                    </select>
                    <div class="form-text small">Status ini akan langsung tampil di progress tracking akun pelanggan.</div>
                </div>

                <div class="mb-3" id="resiFieldGroup">
                    <label class="form-label fw-semibold small">Nomor Resi / Ekspedisi Pengiriman</label>
                    <div class="input-group">
                        <span class="input-group-text bg-light"><i class="fas fa-barcode"></i></span>
                        <input type="text" name="nomor_resi" id="editStatusResi" class="form-control" placeholder="Contoh: JNT1289381283 / Driver Kebun">
                    </div>
                    <div class="form-text small">Wajib diisi saat pesanan mulai dikirimkan kepada pelanggan.</div>
                </div>

                <div class="mb-3">
                    <label class="form-label fw-semibold small">Catatan Admin untuk Pelanggan (Opsional)</label>
                    <textarea name="catatan_admin" id="editStatusCatatan" rows="3" class="form-control" placeholder="Tuliskan pesan atau update pengiriman kepada pelanggan..."></textarea>
                    <div class="form-text small">Pesan ini akan tercatat dalam riwayat status dan dilihat oleh pelanggan.</div>
                </div>
            </div>
            <div class="modal-footer bg-light">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-success btn-sm fw-bold">
                    <i class="fas fa-save me-1"></i> Simpan Pembaruan
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Detail Pesanan & Audit Tracking -->
<div class="modal fade" id="modalOrderDetail" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-dark text-white py-3">
                <h5 class="modal-title fw-bold" id="detailModalTitle">
                    <i class="fas fa-file-invoice me-2 text-success"></i> Rincian Pesanan
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4" id="detailModalBody">
                <div class="text-center py-5">
                    <div class="spinner-border text-success" role="status"></div>
                    <p class="text-muted small mt-2">Memuat rincian pesanan...</p>
                </div>
            </div>
            <div class="modal-footer bg-light d-flex justify-content-between">
                <div id="detailModalActions"></div>
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>

<script>
function openCancellationModal(order) {
    document.getElementById('approveModalOrderId').value = order.id;
    document.getElementById('rejectModalOrderId').value = order.id;
    document.getElementById('cancelModalOrderCode').innerText = '#' + order.order_code;
    document.getElementById('cancelModalCustomerName').innerText = order.customer_name;
    document.getElementById('cancelModalProductName').innerText = `${order.product_name} (${order.quantity} pohon)`;
    document.getElementById('cancelModalTotalPrice').innerText = 'Rp ' + Number(order.total_price).toLocaleString('id-ID');
    document.getElementById('cancelModalPaymentMethod').innerText = order.payment_method || 'QRIS';

    // Parse reason from catatan_admin if present
    let reasonText = 'Permintaan pembatalan mandiri oleh pelanggan.';
    if (order.catatan_admin && order.catatan_admin.includes('Pengajuan pembatalan oleh pembeli:')) {
        const parts = order.catatan_admin.split('Pengajuan pembatalan oleh pembeli:');
        if (parts.length > 1) {
            reasonText = parts[1].replace(/[\]]/g, '').trim();
        }
    } else if (order.catatan_admin) {
        reasonText = order.catatan_admin;
    }
    document.getElementById('cancelModalCustomerReason').innerText = '"' + reasonText + '"';

    const modal = new bootstrap.Modal(document.getElementById('modalConfirmCancellation'));
    modal.show();
}

function openEditStatusModal(order) {
    document.getElementById('editStatusOrderId').value = order.id;
    document.getElementById('editStatusOrderCode').innerText = order.order_code;
    document.getElementById('editStatusCustomerName').innerText = order.customer_name;
    document.getElementById('editStatusSelect').value = order.order_status || 'Belum Dibayar';
    document.getElementById('editStatusResi').value = order.nomor_resi || '';
    document.getElementById('editStatusCatatan').value = order.catatan_admin || '';

    toggleResiField(order.order_status);

    const modal = new bootstrap.Modal(document.getElementById('modalEditStatus'));
    modal.show();
}

function toggleResiField(status) {
    const resiGroup = document.getElementById('resiFieldGroup');
    if (status === 'Dikirim' || status === 'Sedang Dikirim' || status === 'Selesai' || status === 'Pesanan Selesai') {
        resiGroup.classList.remove('opacity-50');
    }
}

async function openOrderDetail(orderId) {
    const modalEl = document.getElementById('modalOrderDetail');
    const modal = new bootstrap.Modal(modalEl);
    const body = document.getElementById('detailModalBody');
    const actions = document.getElementById('detailModalActions');
    modal.show();

    body.innerHTML = `
        <div class="text-center py-5">
            <div class="spinner-border text-success" role="status"></div>
            <p class="text-muted small mt-2">Memuat rincian pesanan...</p>
        </div>
    `;
    actions.innerHTML = '';

    try {
        const res = await fetch(`orders.php?action=get_order_detail&id=${orderId}`);
        const data = await res.json();

        if (!data.success) {
            body.innerHTML = `<div class="alert alert-danger">${data.message || 'Gagal memuat pesanan.'}</div>`;
            return;
        }

        const o = data.order;
        const proof = data.proof;
        const history = data.history || [];

        let cleanPhone = o.customer_phone.replace(/\D/g, '');
        if (cleanPhone.startsWith('0')) cleanPhone = '62' + cleanPhone.substring(1);
        const waLink = `https://wa.me/${cleanPhone}`;

        // Action links
        let cancelBtnHtml = '';
        if (o.order_status === 'Menunggu Konfirmasi Pembatalan') {
            cancelBtnHtml = `
                <button type="button" class="btn btn-sm btn-warning text-dark fw-bold" onclick="bootstrap.Modal.getInstance(document.getElementById('modalOrderDetail')).hide(); openCancellationModal(${JSON.stringify(o).replace(/"/g, '&quot;')});">
                    <i class="fas fa-clipboard-check me-1"></i> Konfirmasi Pembatalan
                </button>
            `;
        }

        actions.innerHTML = `
            <div class="d-flex gap-2">
                ${cancelBtnHtml}
                <a href="../customer/invoice.php?code=${encodeURIComponent(o.order_code)}" target="_blank" class="btn btn-sm btn-outline-secondary">
                    <i class="fas fa-print me-1"></i> Cetak Invoice
                </a>
                <a href="${waLink}" target="_blank" class="btn btn-sm btn-success">
                    <i class="fab fa-whatsapp me-1"></i> Hubungi WA
                </a>
            </div>
        `;

        let historyHtml = '';
        if (history.length === 0) {
            historyHtml = '<p class="text-muted small fst-italic">Belum ada riwayat perubahan status.</p>';
        } else {
            historyHtml = `
                <div class="timeline-wrapper">
                    ${history.map((h, i) => `
                        <div class="d-flex gap-3 mb-3">
                            <div class="text-success"><i class="fas fa-check-circle"></i></div>
                            <div class="flex-grow-1">
                                <div class="d-flex justify-content-between align-items-center">
                                    <strong class="text-dark small">${h.status_baru}</strong>
                                    <span class="text-muted" style="font-size: 11px;">${h.created_at}</span>
                                </div>
                                <div class="small text-secondary">${h.keterangan || '-'}</div>
                                <div class="text-muted" style="font-size: 11px;">Oleh: ${h.diubah_oleh || 'Sistem'}</div>
                            </div>
                        </div>
                    `).join('')}
                </div>
            `;
        }

        let proofHtml = '';
        if (proof && proof.path_file) {
            proofHtml = `
                <div class="mt-3 p-3 bg-light rounded border">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <strong class="small text-dark"><i class="fas fa-receipt me-1 text-success"></i> Bukti Pembayaran Diunggah</strong>
                        <span class="badge ${proof.status_verifikasi === 'Berhasil' ? 'bg-success' : 'bg-warning text-dark'}">${proof.status_verifikasi}</span>
                    </div>
                    <div class="d-flex gap-3 align-items-center">
                        <a href="../${proof.path_file}" target="_blank">
                            <img src="../${proof.path_file}" alt="Bukti" class="rounded border" style="max-height: 80px; max-width: 120px; object-fit: cover;">
                        </a>
                        <div class="small">
                            <div>Metode: <strong>${proof.metode_pembayaran}</strong></div>
                            <div>Diunggah: ${proof.tanggal_unggah || '-'}</div>
                            <a href="../${proof.path_file}" target="_blank" class="text-success text-decoration-none fw-semibold">
                                <i class="fas fa-external-link-alt me-1"></i> Lihat Gambar Ukuran Penuh
                            </a>
                        </div>
                    </div>
                </div>
            `;
        }

        body.innerHTML = `
            <!-- Header Ringkasan -->
            <div class="d-flex justify-content-between align-items-center p-3 bg-light rounded mb-3">
                <div>
                    <span class="badge bg-success mb-1">Pesanan #${o.id}</span>
                    <h5 class="fw-bold mb-0 font-monospace text-dark">${o.order_code}</h5>
                    <small class="text-muted"><i class="far fa-clock me-1"></i>${o.created_at}</small>
                </div>
                <div class="text-end">
                    <span class="badge bg-secondary p-2 fs-6">${o.order_status || 'Menunggu Pembayaran'}</span>
                    ${o.nomor_resi ? `<div class="mt-1 small text-primary font-monospace"><i class="fas fa-truck me-1"></i>Resi: ${o.nomor_resi}</div>` : ''}
                </div>
            </div>

            <!-- Customer & Shipping Info -->
            <div class="row g-3 mb-3">
                <div class="col-md-6">
                    <div class="p-3 bg-light rounded h-100 border">
                        <div class="fw-bold small text-muted text-uppercase mb-2">Data Pemesan</div>
                        <div class="fw-bold text-dark">${o.customer_name} ${o.id_pelanggan ? '<span class="badge bg-success-subtle text-success py-0 px-1" style="font-size: 10px;">Member</span>' : ''}</div>
                        <div class="small text-muted"><i class="fas fa-phone me-1"></i>${o.customer_phone}</div>
                        ${o.customer_email ? `<div class="small text-muted"><i class="fas fa-envelope me-1"></i>${o.customer_email}</div>` : ''}
                        ${o.keterangan_pelanggan ? `<div class="small text-info mt-2 fst-italic"><i class="fas fa-comment-alt me-1"></i>Catatan Pembeli: "${o.keterangan_pelanggan}"</div>` : ''}
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="p-3 bg-light rounded h-100 border">
                        <div class="fw-bold small text-muted text-uppercase mb-2">Alamat Pengiriman (Snapshot)</div>
                        <div class="small text-dark mb-1"><i class="fas fa-map-marker-alt text-danger me-1"></i>${o.customer_address}</div>
                        ${o.catatan_admin ? `<div class="small text-warning-emphasis bg-warning-subtle p-2 rounded mt-2"><i class="fas fa-sticky-note me-1"></i><strong>Catatan Admin:</strong> ${o.catatan_admin}</div>` : ''}
                    </div>
                </div>
            </div>

            <!-- Order Table & Calculation -->
            <div class="table-responsive mb-3">
                <table class="table table-bordered align-middle small mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Item Paket Bibit</th>
                            <th class="text-center">Qty</th>
                            <th class="text-end">Harga Satuan</th>
                            <th class="text-end">Subtotal</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td>
                                <strong>${o.product_name}</strong>
                            </td>
                            <td class="text-center">${o.quantity} pohon</td>
                            <td class="text-end">Rp ${parseInt(o.price_per_item).toLocaleString('id-ID')}</td>
                            <td class="text-end fw-semibold">Rp ${(o.quantity * o.price_per_item).toLocaleString('id-ID')}</td>
                        </tr>
                    </tbody>
                    <tfoot class="table-light">
                        <tr>
                            <td colspan="3" class="text-end">
                                Ongkos Kirim ${o.shipping_distance_km ? `(${parseFloat(o.shipping_distance_km).toFixed(1)} km)` : ''}:
                            </td>
                            <td class="text-end text-success fw-bold">
                                ${parseInt(o.shipping_cost) > 0 ? 'Rp ' + parseInt(o.shipping_cost).toLocaleString('id-ID') : (parseFloat(o.shipping_distance_km) > 50 ? 'Konfirmasi Admin' : 'Rp 0')}
                            </td>
                        </tr>
                        <tr>
                            <td colspan="3" class="text-end fw-bold fs-6">Total Pembayaran:</td>
                            <td class="text-end fw-bold text-success fs-6">Rp ${parseInt(o.total_price).toLocaleString('id-ID')}</td>
                        </tr>
                        <tr>
                            <td colspan="3" class="text-end">Metode & Status Bayar:</td>
                            <td class="text-end">
                                <span class="badge bg-light text-dark border">${o.payment_method}</span>
                                <span class="badge bg-success">${o.payment_status}</span>
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            ${proofHtml}

            <!-- Riwayat Audit Status -->
            <div class="mt-4">
                <h6 class="fw-bold mb-3"><i class="fas fa-history me-1 text-primary"></i> Riwayat Perkembangan Status Pesanan</h6>
                ${historyHtml}
            </div>
        `;

    } catch (err) {
        body.innerHTML = `<div class="alert alert-danger">Terjadi kesalahan: ${err.message}</div>`;
    }
}
</script>

<?php require_once __DIR__ . '/components/footer.php'; ?>
