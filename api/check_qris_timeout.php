<?php
/**
 * API: Check and Auto-Cancel QRIS Orders Exceeding 10 Minutes
 * Endpoint: GET /api/check_qris_timeout.php?code=BB-...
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

$code = trim($_GET['code'] ?? $_POST['code'] ?? '');
$orderId = intval($_GET['id'] ?? $_POST['id'] ?? 0);

if (empty($code) && $orderId <= 0) {
    // Jalankan auto-cancel global untuk seluruh pesanan QRIS yang kadaluarsa
    $cancelled = autoCancelExpiredQrisOrders($db);
    echo json_encode(['success' => true, 'cancelled_count' => $cancelled]);
    exit;
}

// Jalankan auto-cancel untuk pesanan tertentu jika telah kadaluarsa
$target = !empty($code) ? $code : $orderId;
$cancelled = autoCancelExpiredQrisOrders($db, $target);

// Ambil status terbaru pesanan
try {
    if (!empty($code)) {
        $stmt = $db->prepare("SELECT id, order_code, payment_method, order_status, status, payment_status, created_at, TIMESTAMPDIFF(SECOND, created_at, NOW()) AS elapsed_seconds FROM pesanan WHERE order_code = :code LIMIT 1");
        $stmt->execute([':code' => $code]);
    } else {
        $stmt = $db->prepare("SELECT id, order_code, payment_method, order_status, status, payment_status, created_at, TIMESTAMPDIFF(SECOND, created_at, NOW()) AS elapsed_seconds FROM pesanan WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $orderId]);
    }
    $order = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$order) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Pesanan tidak ditemukan.']);
        exit;
    }

    $qrisInfo = getQrisPaymentLimitInfo($order);

    echo json_encode([
        'success'           => true,
        'order_code'        => $order['order_code'],
        'order_status'      => $order['order_status'],
        'payment_status'    => $order['payment_status'],
        'is_qris'           => $qrisInfo['is_qris'],
        'is_expired'        => $qrisInfo['is_expired'],
        'remaining_seconds' => $qrisInfo['remaining_seconds'],
        'cancelled'         => ($cancelled > 0 || $qrisInfo['is_expired']),
        'message'           => $qrisInfo['message']
    ]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
