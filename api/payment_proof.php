<?php
/**
 * API: Handle Payment Proof Upload (Bukti Transfer Bank & Bukti QRIS)
 * Endpoint: POST /api/payment_proof.php
 */

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/database.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method Not Allowed']);
    exit;
}

$db = getDBConnection();
if (!$db) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Koneksi database gagal']);
    exit;
}

$orderCode = trim($_POST['order_code'] ?? '');
$orderId = intval($_POST['order_id'] ?? 0);
$paymentMethod = trim($_POST['payment_method'] ?? '');

if (empty($orderCode) && $orderId <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Kode pesanan atau ID pesanan wajib disertakan.']);
    exit;
}

// 1. Cari data pesanan
try {
    if (!empty($orderCode)) {
        $stmt = $db->prepare("SELECT *, TIMESTAMPDIFF(SECOND, created_at, NOW()) AS elapsed_seconds FROM pesanan WHERE order_code = :code LIMIT 1");
        $stmt->execute([':code' => $orderCode]);
    } else {
        $stmt = $db->prepare("SELECT *, TIMESTAMPDIFF(SECOND, created_at, NOW()) AS elapsed_seconds FROM pesanan WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $orderId]);
    }
    $order = $stmt->fetch();

    if (!$order) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Pesanan dengan kode tersebut tidak ditemukan.']);
        exit;
    }

    // A. Cek Status Pesanan Dibatalkan
    $currOrderStatus = trim($order['order_status'] ?? '');
    $currStatus = trim($order['status'] ?? '');
    if (in_array($currOrderStatus, ['Dibatalkan', 'Pesanan Dibatalkan', 'Ditolak'], true) || $currStatus === 'cancelled') {
        http_response_code(400);
        echo json_encode([
            'success'    => false,
            'is_expired' => true,
            'message'    => 'Pesanan #' . $order['order_code'] . ' telah dibatalkan, sehingga bukti pembayaran tidak dapat diterima.'
        ]);
        exit;
    }

    // B. Aturan Pembayaran QRIS: Batas Waktu 5 Menit Sejak Pesanan Dibuat
    $detectedMethod = !empty($paymentMethod) ? $paymentMethod : ($order['payment_method'] ?? '');
    $isQris = str_contains(strtolower($detectedMethod), 'qris') || str_contains(strtolower($order['payment_method'] ?? ''), 'qris');

    if ($isQris) {
        $elapsedSec = isset($order['elapsed_seconds']) && is_numeric($order['elapsed_seconds'])
            ? intval($order['elapsed_seconds'])
            : max(0, time() - strtotime($order['created_at'] ?? 'now'));

        if ($elapsedSec > 300) { // Lebih dari 5 menit
            // Otomatis batalkan pesanan di database
            autoCancelExpiredQrisOrders($db, $order['id']);

            http_response_code(400);
            echo json_encode([
                'success'    => false,
                'is_expired' => true,
                'message'    => 'Batas waktu pengiriman bukti pembayaran QRIS (5 menit) telah berakhir. Pesanan #' . $order['order_code'] . ' telah otomatis dibatalkan oleh sistem.'
            ]);
            exit;
        }
    }
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Kesalahan database: ' . $e->getMessage()]);
    exit;
}

// 2. Validasi File Upload
$fileField = null;
if (isset($_FILES['proof_file']) && $_FILES['proof_file']['error'] !== UPLOAD_ERR_NO_FILE) {
    $fileField = $_FILES['proof_file'];
} elseif (isset($_FILES['file']) && $_FILES['file']['error'] !== UPLOAD_ERR_NO_FILE) {
    $fileField = $_FILES['file'];
}

if (!$fileField) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Silakan pilih file bukti pembayaran untuk diunggah.']);
    exit;
}

if ($fileField['error'] !== UPLOAD_ERR_OK) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Terjadi kesalahan saat mengunggah file. Kode error: ' . $fileField['error']]);
    exit;
}

// Validasi Ukuran File (Maksimal 5MB)
$maxSize = 5 * 1024 * 1024; // 5 MB
if ($fileField['size'] > $maxSize) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Ukuran file terlalu besar. Maksimal 5 MB.']);
    exit;
}

// Validasi Ekstensi & Tipe MIME
$originalName = basename($fileField['name']);
$fileExt = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
$allowedExts = ['jpg', 'jpeg', 'png', 'webp', 'pdf'];

if (!in_array($fileExt, $allowedExts)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Format file tidak didukung. Harap unggah file JPG, PNG, WEBP, atau PDF.']);
    exit;
}

$finfo = finfo_open(FILEINFO_MIME_TYPE);
$mimeType = finfo_file($finfo, $fileField['tmp_name']);
finfo_close($finfo);

$allowedMimes = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'];
if (!in_array($mimeType, $allowedMimes)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Tipe konten file tidak valid.']);
    exit;
}

// 3. Simpan File ke Storage
$storageDir = __DIR__ . '/../storage/bukti_pembayaran';
if (!is_dir($storageDir)) {
    mkdir($storageDir, 0755, true);
}

$safeFileName = 'bukti_' . preg_replace('/[^a-zA-Z0-9_-]/', '_', $order['order_code']) . '_' . time() . '_' . substr(bin2hex(random_bytes(4)), 0, 8) . '.' . $fileExt;
$destinationPath = $storageDir . '/' . $safeFileName;
$relativeDbPath = 'storage/bukti_pembayaran/' . $safeFileName;

if (!move_uploaded_file($fileField['tmp_name'], $destinationPath)) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Gagal memindahkan file ke penyimpanan server.']);
    exit;
}

// 4. Catat Bukti ke Database & Update Status Pesanan
$methodToSave = !empty($paymentMethod) ? $paymentMethod : $order['payment_method'];

try {
    $db->beginTransaction();

    // Update atau Insert data pembayaran + bukti file dalam satu tabel `pembayaran`
    $stmtCheckPay = $db->prepare("SELECT id FROM pembayaran WHERE order_id = :oid ORDER BY id DESC LIMIT 1");
    $stmtCheckPay->execute([':oid' => $order['id']]);
    $existingPayId = $stmtCheckPay->fetchColumn();

    if ($existingPayId) {
        $stmtPay = $db->prepare("
            UPDATE pembayaran
            SET metode_pembayaran = :metode,
                jumlah_pembayaran = :nominal,
                nama_file         = :nama_file,
                bukti_pembayaran  = :bukti,
                tipe_file         = :tipe_file,
                status_verifikasi = 'Menunggu Verifikasi',
                tanggal_pembayaran = NOW(),
                updated_at        = NOW()
            WHERE id = :pid
        ");
        $stmtPay->execute([
            ':metode'    => $methodToSave,
            ':nominal'   => $order['total_price'],
            ':nama_file' => $originalName,
            ':bukti'     => $relativeDbPath,
            ':tipe_file' => $mimeType,
            ':pid'       => $existingPayId
        ]);
        $proofId = $existingPayId;
    } else {
        $stmtPay = $db->prepare("
            INSERT INTO pembayaran (
                order_id, metode_pembayaran, jumlah_pembayaran,
                nama_file, bukti_pembayaran, tipe_file,
                status_verifikasi, tanggal_pembayaran
            ) VALUES (
                :oid, :metode, :nominal,
                :nama_file, :bukti, :tipe_file,
                'Menunggu Verifikasi', NOW()
            )
        ");
        $stmtPay->execute([
            ':oid'       => $order['id'],
            ':metode'    => $methodToSave,
            ':nominal'   => $order['total_price'],
            ':nama_file' => $originalName,
            ':bukti'     => $relativeDbPath,
            ':tipe_file' => $mimeType
        ]);
        $proofId = $db->lastInsertId();
    }

    // Update Status Pembayaran di `pesanan` (status pesanan tetap Belum Dibayar sampai Admin mengubahnya)
    $stmtOrder = $db->prepare("
        UPDATE pesanan
        SET payment_status = 'Menunggu Verifikasi',
            payment_method = :metode,
            updated_at = NOW()
        WHERE id = :id
    ");
    $stmtOrder->execute([
        ':metode' => $methodToSave,
        ':id'     => $order['id']
    ]);

    // Catat ke tabel `riwayat`
    $prevStatus = $order['order_status'] ?? 'Belum Dibayar';
    $stmtHist = $db->prepare("
        INSERT INTO riwayat (jenis_riwayat, pesanan_id, tipe, nilai_lama, nilai_baru, referensi, keterangan, diubah_oleh)
        VALUES ('pesanan', :oid, 'status', :prev, :prev_new, :ref, 'Pelanggan telah mengunggah berkas bukti pembayaran. Menunggu konfirmasi admin.', 'Pelanggan')
    ");
    $stmtHist->execute([
        ':oid'      => $order['id'],
        ':prev'     => $prevStatus,
        ':prev_new' => $prevStatus,
        ':ref'      => $order['order_code']
    ]);

    $db->commit();

    echo json_encode([
        'success'         => true,
        'message'         => 'Bukti pembayaran berhasil diunggah! Status pembayaran kini Menunggu Verifikasi oleh Admin.',
        'proof_id'        => $proofId,
        'order_code'      => $order['order_code'],
        'payment_status'  => 'Menunggu Verifikasi',
        'file_path'       => $relativeDbPath
    ]);
} catch (Exception $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    // Hapus file yang sudah terunggah jika DB gagal
    if (file_exists($destinationPath)) {
        unlink($destinationPath);
    }
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Gagal menyimpan data bukti pembayaran: ' . $e->getMessage()
    ]);
}

