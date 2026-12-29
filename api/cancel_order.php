<?php
/**
 * API: Pembatalan Pesanan Mandiri oleh Pelanggan (Maksimal 10 Menit Sejak Dibuat)
 * BaleBibit Application
 */

header('Content-Type: application/json; charset=UTF-8');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/database.php';

$db = getDBConnection();
if (!$db) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Koneksi database gagal.']);
    exit;
}

// ==========================================================
// 1. GET Request: Pengecekan Status & Sisa Waktu Pembatalan
// ==========================================================
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $code = trim($_GET['code'] ?? '');
    if (empty($code)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Parameter code pesanan wajib diisi.']);
        exit;
    }

    try {
        $stmt = $db->prepare("SELECT id, order_code, order_status, status, payment_status, created_at, TIMESTAMPDIFF(SECOND, created_at, NOW()) AS elapsed_seconds FROM pesanan WHERE order_code = :code LIMIT 1");
        $stmt->execute([':code' => $code]);
        $order = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$order) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Pesanan tidak ditemukan.']);
            exit;
        }

        $check = canCancelOrder($order, 10);

        echo json_encode([
            'success'           => true,
            'order_code'        => $order['order_code'],
            'order_status'      => $order['order_status'],
            'can_cancel'        => $check['can_cancel'],
            'remaining_seconds' => $check['remaining_seconds'],
            'message'           => $check['reason']
        ]);
        exit;
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Terjadi kesalahan sistem: ' . $e->getMessage()]);
        exit;
    }
}

// ==========================================================
// 2. POST Request: Eksekusi Pembatalan Pesanan
// ==========================================================
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Metode request tidak diizinkan.']);
    exit;
}

// Baca Payload (JSON atau Form Data)
$rawInput = file_get_contents('php://input');
$inputData = json_decode($rawInput, true);
if (!is_array($inputData)) {
    $inputData = $_POST;
}

$orderCode = trim($inputData['order_code'] ?? '');
$orderId   = intval($inputData['order_id'] ?? 0);
$reason    = trim($inputData['reason'] ?? 'Dibatalkan oleh pembeli');

if (empty($orderCode) && $orderId <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Kode pesanan atau ID pesanan wajib disertakan.']);
    exit;
}

try {
    $db->beginTransaction();

    // Ambil Data Pesanan dengan Row Lock
    if (!empty($orderCode)) {
        $stmt = $db->prepare("SELECT *, TIMESTAMPDIFF(SECOND, created_at, NOW()) AS elapsed_seconds FROM pesanan WHERE order_code = :code FOR UPDATE");
        $stmt->execute([':code' => $orderCode]);
    } else {
        $stmt = $db->prepare("SELECT *, TIMESTAMPDIFF(SECOND, created_at, NOW()) AS elapsed_seconds FROM pesanan WHERE id = :id FOR UPDATE");
        $stmt->execute([':id' => $orderId]);
    }

    $order = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$order) {
        $db->rollBack();
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Pesanan tidak ditemukan di database.']);
        exit;
    }

    // Validasi Hak Akses (Otorisasi)
    $sessionCustomerId = intval($_SESSION['id_pelanggan'] ?? $_SESSION['customer_id'] ?? 0);
    $isAdmin = !empty($_SESSION['admin_logged_in']);
    $isOwner = false;

    if ($isAdmin) {
        $isOwner = true;
    } elseif ($sessionCustomerId > 0) {
        if ($sessionCustomerId === intval($order['id_pelanggan'])) {
            $isOwner = true;
        }
    } else {
        // Tamu / Pemesan tanpa login (misal membatalkan dari modal setelah checkout)
        if (!empty($_SESSION['last_order_code']) && $_SESSION['last_order_code'] === $order['order_code']) {
            $isOwner = true;
        }
    }

    if (!$isOwner) {
        $db->rollBack();
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Anda tidak memiliki hak akses untuk membatalkan pesanan ini.']);
        exit;
    }

    // Validasi Aturan 10 Menit & Status Pesanan
    $cancelCheck = canCancelOrder($order, 10);
    if (!$cancelCheck['can_cancel']) {
        $db->rollBack();
        http_response_code(400);
        echo json_encode([
            'success'           => false,
            'can_cancel'        => false,
            'remaining_seconds' => $cancelCheck['remaining_seconds'],
            'message'           => $cancelCheck['reason']
        ]);
        exit;
    }

    $cancellerName = $_SESSION['customer_name'] ?? $_SESSION['admin_name'] ?? $order['customer_name'] ?? 'Pembeli';

    if ($isAdmin) {
        // 1A. Jika dibatalkan langsung oleh Admin: Status langsung menjadi 'Dibatalkan'
        $stmtUp = $db->prepare("
            UPDATE pesanan 
            SET order_status = 'Dibatalkan',
                status = 'cancelled',
                payment_status = 'Dibatalkan',
                catatan_admin = CONCAT(COALESCE(catatan_admin, ''), ' [Dibatalkan oleh admin: ', :reason, ']'),
                confirmed_by = :admin_name,
                confirmed_at = NOW(),
                updated_at = NOW()
            WHERE id = :id
        ");
        $stmtUp->execute([
            ':reason'     => mb_substr($reason, 0, 200),
            ':admin_name' => $_SESSION['admin_name'] ?? 'Admin',
            ':id'         => $order['id']
        ]);

        $stmtPay = $db->prepare("UPDATE pembayaran SET status_verifikasi = 'Dibatalkan', updated_at = NOW() WHERE order_id = :id");
        $stmtPay->execute([':id' => $order['id']]);

        $stmtHist = $db->prepare("
            INSERT INTO riwayat (jenis_riwayat, pesanan_id, tipe, nilai_lama, nilai_baru, referensi, keterangan, diubah_oleh)
            VALUES ('pesanan', :order_id, 'status', :status_sebelumnya, 'Dibatalkan', :ref, :keterangan, :diubah_oleh)
        ");
        $stmtHist->execute([
            ':order_id'          => $order['id'],
            ':status_sebelumnya' => $order['order_status'],
            ':ref'               => $order['order_code'],
            ':keterangan'        => "Pesanan dibatalkan langsung oleh admin. Alasan: " . ($reason ?: 'Dibatalkan oleh admin'),
            ':diubah_oleh'       => $_SESSION['admin_name'] ?? 'Admin'
        ]);

        // Cek & Pulihkan Stok jika sebelumnya sempat terpotong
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
                VALUES ('stok', :oid, :pid, 'in', :qty, :prev_stock, :curr_stock, :ref, :note, :oleh)
            ");
            $stmtLogRestock->execute([
                ':oid'        => $order['id'],
                ':pid'        => $pid,
                ':qty'        => $returnQty,
                ':prev_stock' => (string) ($currentStock - $returnQty),
                ':curr_stock' => (string) $currentStock,
                ':ref'        => $order['order_code'],
                ':note'       => "Pengembalian stok pesanan #{$order['order_code']} dibatalkan oleh admin",
                ':oleh'       => $_SESSION['admin_name'] ?? 'Admin'
            ]);
        }

        $resultStatus = 'Dibatalkan';
        $resultMessage = "Pesanan #{$order['order_code']} berhasil dibatalkan oleh admin.";
    } else {
        // 1B. Jika diajukan oleh Pelanggan (Batas 10 Menit): Status menjadi 'Menunggu Konfirmasi Pembatalan'
        $stmtUp = $db->prepare("
            UPDATE pesanan 
            SET order_status = 'Menunggu Konfirmasi Pembatalan',
                status = 'pending',
                catatan_admin = CONCAT(COALESCE(catatan_admin, ''), ' [Pengajuan pembatalan oleh pembeli: ', :reason, ']'),
                updated_at = NOW()
            WHERE id = :id
        ");
        $stmtUp->execute([
            ':reason' => mb_substr($reason, 0, 200),
            ':id'     => $order['id']
        ]);

        $stmtHist = $db->prepare("
            INSERT INTO riwayat (jenis_riwayat, pesanan_id, tipe, nilai_lama, nilai_baru, referensi, keterangan, diubah_oleh)
            VALUES ('pesanan', :order_id, 'status', :status_sebelumnya, 'Menunggu Konfirmasi Pembatalan', :ref, :keterangan, :diubah_oleh)
        ");
        $stmtHist->execute([
            ':order_id'          => $order['id'],
            ':status_sebelumnya' => $order['order_status'],
            ':ref'               => $order['order_code'],
            ':keterangan'        => "Pelanggan mengajukan pembatalan pesanan (dalam batas 10 menit). Alasan: " . ($reason ?: 'Tidak disebutkan'),
            ':diubah_oleh'       => $cancellerName
        ]);

        $resultStatus = 'Menunggu Konfirmasi Pembatalan';
        $resultMessage = "Pengajuan pembatalan pesanan #{$order['order_code']} berhasil dikirim dan menunggu konfirmasi dari Admin.";
    }

    $db->commit();

    echo json_encode([
        'success'      => true,
        'order_code'   => $order['order_code'],
        'order_status' => $resultStatus,
        'message'      => $resultMessage
    ]);
} catch (Exception $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    error_log("Order cancellation error: " . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Gagal membatalkan pesanan: ' . $e->getMessage()
    ]);
}
