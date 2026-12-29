<?php
/**
 * API: Kutipan Ongkos Kirim (Jumlah Bibit x Jarak)
 * Endpoint: GET / POST /api/shipping_cost.php
 * Parameter: address, lat, lng, qty
 *
 * Catatan: endpoint ini hanya untuk TAMPILAN. Harga final selalu dihitung ulang
 * di server oleh api/order.php (sumber kebenaran tunggal).
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/shipping_helper.php';

$db = getDBConnection();

$inputData = json_decode(file_get_contents('php://input'), true);
if (!is_array($inputData) || empty($inputData)) {
    $inputData = !empty($_POST) ? $_POST : $_GET;
}

$destinationAddress = mb_substr(trim((string) ($inputData['address'] ?? '')), 0, 500);
$destLat = (isset($inputData['lat']) && is_numeric($inputData['lat'])) ? floatval($inputData['lat']) : null;
$destLng = (isset($inputData['lng']) && is_numeric($inputData['lng'])) ? floatval($inputData['lng']) : null;
$qty     = (isset($inputData['qty']) && is_numeric($inputData['qty'])) ? max(0, min(100000, intval($inputData['qty']))) : 0;

// Auto-Recovery: Jika koordinat lat/lng tidak terkirim via request, pulihkan dari profil alamat pelanggan aktif
$activeCid = intval($_SESSION['id_pelanggan'] ?? ($_SESSION['customer_id'] ?? 0));
if (($destLat === null || $destLng === null) && $activeCid > 0 && $db) {
    try {
        $stA = $db->prepare("SELECT latitude, longitude FROM pelanggan WHERE id_pelanggan = :cid LIMIT 1");
        $stA->execute([':cid' => $activeCid]);
        $rowA = $stA->fetch(PDO::FETCH_ASSOC);
        if ($rowA && !empty($rowA['latitude']) && !empty($rowA['longitude'])) {
            $destLat = floatval($rowA['latitude']);
            $destLng = floatval($rowA['longitude']);
        }
    } catch (Exception $e) {}
}

if ($destinationAddress === '' && ($destLat === null || $destLng === null)) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Silakan masukkan alamat lengkap atau pin lokasi pengiriman untuk menghitung ongkos kirim.'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$res = calculateShippingCost($db, $destinationAddress, $destLat, $destLng, $qty);

if (!$res['route_found']) {
    $message = 'Lokasi tujuan belum dapat diverifikasi. Tandai pin lokasi pada Buku Alamat agar ongkir dihitung otomatis.';
} elseif ($res['requires_qty']) {
    $message = "Jarak {$res['formatted_distance']}. Isi jumlah bibit untuk melihat ongkos kirim.";
} elseif ($res['is_contact_admin']) {
    $message = 'Ongkos kirim untuk pesanan ini dikonfirmasi Admin via WhatsApp.';
} else {
    $message = 'Ongkos kirim: ' . $res['formatted_cost'] . " ({$res['formula']})";
}

echo json_encode(array_merge(['success' => true], $res, ['message' => $message]), JSON_UNESCAPED_UNICODE);
