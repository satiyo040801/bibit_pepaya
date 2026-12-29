<?php
/**
 * API: Ambil Alamat Utama & Koordinat Pelanggan Aktif (dari tabel `pelanggan`)
 * Endpoint: GET /api/customer_address.php
 */

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/database.php';

$db = getDBConnection();
$activeCid = intval($_SESSION['id_pelanggan'] ?? ($_SESSION['customer_id'] ?? 0));

if (!$db || $activeCid <= 0) {
    echo json_encode([
        'success'   => false,
        'logged_in' => false,
        'message'   => 'Pelanggan belum login.'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $stmt = $db->prepare("
        SELECT * FROM pelanggan
        WHERE id_pelanggan = :cid
        LIMIT 1
    ");
    $stmt->execute([':cid' => $activeCid]);
    $addr = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($addr && customerHasAddress($addr)) {
        $fullAddress = formatCustomerFullAddress($addr);
        echo json_encode([
            'success'   => true,
            'logged_in' => true,
            'address'   => [
                'id'             => (int) $addr['id_pelanggan'],
                'recipient_name' => $addr['nama_penerima'] ?: ($addr['nama_lengkap'] ?? $addr['username']),
                'whatsapp'       => $addr['nomor_whatsapp'] ?? '',
                'full_address'   => $fullAddress,
                'latitude'       => $addr['latitude'] !== null ? (float) $addr['latitude'] : null,
                'longitude'      => $addr['longitude'] !== null ? (float) $addr['longitude'] : null,
                'is_default'     => 1,
                'landmark'       => $addr['patokan_lokasi'] ?? '',
                'notes'          => $addr['keterangan_tambahan'] ?? ''
            ]
        ], JSON_UNESCAPED_UNICODE);
    } else {
        echo json_encode([
            'success'   => false,
            'logged_in' => true,
            'message'   => 'Belum ada alamat tersimpan di akun pelanggan.'
        ], JSON_UNESCAPED_UNICODE);
    }
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Gagal memuat alamat: ' . $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
}
