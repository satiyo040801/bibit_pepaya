<?php
/**
 * API: Handle Order Submission with Strict Inventory Control & Automatic Distance-Based Shipping
 * Endpoint: POST /api/order.php
 */

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/shipping_helper.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Syarat 3 & 6: Validasi login wajib di sisi server menggunakan PHP Session
$idPelanggan = isset($_SESSION['id_pelanggan']) ? intval($_SESSION['id_pelanggan']) : (isset($_SESSION['customer_id']) ? intval($_SESSION['customer_id']) : null);
$usernamePelanggan = $_SESSION['username'] ?? ($_SESSION['customer_username'] ?? '');

if (empty($idPelanggan)) {
    http_response_code(401);
    echo json_encode([
        'success' => false,
        'require_login' => true,
        'message' => 'Silakan login terlebih dahulu untuk melanjutkan pemesanan.'
    ]);
    exit;
}

// Cek apakah idPelanggan ada di tabel pelanggan
$sessionCustomerId = null;
$dbCheck = getDBConnection();
if ($dbCheck && $idPelanggan > 0) {
    $stmtCustCheck = $dbCheck->prepare("SELECT id_pelanggan FROM pelanggan WHERE id_pelanggan = :id LIMIT 1");
    $stmtCustCheck->execute([':id' => $idPelanggan]);
    if ($stmtCustCheck->fetch()) {
        $sessionCustomerId = $idPelanggan;
    }
}

// Validasi Wajib Memiliki Alamat Pengiriman Tersimpan (dari tabel `pelanggan`)
if ($sessionCustomerId && $dbCheck) {
    $stmtAddrCheck = $dbCheck->prepare("SELECT alamat_lengkap FROM pelanggan WHERE id_pelanggan = :cid LIMIT 1");
    $stmtAddrCheck->execute([':cid' => $sessionCustomerId]);
    $hasSavedAddress = trim((string) $stmtAddrCheck->fetchColumn()) !== '';

    if (!$hasSavedAddress) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'require_address' => true,
            'message' => 'Anda belum melengkapi alamat pengiriman pada akun Anda. Silakan isi alamat pengiriman di akun Anda terlebih dahulu sebelum membuat pesanan.'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method Not Allowed']);
    exit;
}

// Support both JSON body and standard Form POST
$rawInput = file_get_contents('php://input');
$data = json_decode($rawInput, true);
if (!$data) {
    $data = $_POST;
}

$name = trim($data['name'] ?? '');
$address = trim($data['address'] ?? '');
$phone = trim($data['phone'] ?? '');
$productName = trim($data['product'] ?? '');
$productId = intval($data['product_id'] ?? 0);
$qty = intval($data['quantity'] ?? 0);

// Normalisasi Metode Pembayaran (Hanya QRIS & COD)
$rawPayment = strtolower(trim($data['payment'] ?? 'qris'));
if (strpos($rawPayment, 'cod') !== false) {
    $payment = 'COD';
} else {
    $payment = 'QRIS';
}

if (empty($name) || empty($address) || empty($phone) || empty($productName) || $qty < 1) {
    http_response_code(400);
    echo json_encode([
        'success' => false, 
        'message' => 'Data pesanan tidak lengkap atau jumlah pesanan belum valid.'
    ]);
    exit;
}

// Validasi Aturan Ketat Minimal Pemesanan (Minimal 10 bibit pepaya)
if ($qty < 10) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'stock_status' => 'under_minimum',
        'min_quantity' => 10,
        'message' => 'Mohon maaf, minimal pemesanan bibit pepaya adalah 10 bibit.'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// Validasi Aturan Ketat COD Backend (Syarat D.1 & D.10: Minimal 30 bibit pepaya)
if ($payment === 'COD' && $qty < 30) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Pembayaran COD (Bayar di Tempat) hanya tersedia untuk pembelian minimal 30 bibit pepaya.'
    ]);
    exit;
}

$bonusQty = 0;
$orderCode = 'BB-' . date('Ymd') . '-' . strtoupper(substr(uniqid(), -5));

$db = getDBConnection();
if (!$db) {
    $pricePerItem = (stripos($productName, 'Reguler') !== false) ? 3000 : 2000;
    $subtotal = $pricePerItem * $qty;
    $shippingCost = 10000;
    $totalPrice = $subtotal + $shippingCost;
    echo json_encode([
        'success' => true,
        'offline' => true,
        'order_code' => $orderCode,
        'subtotal' => $subtotal,
        'shipping_cost' => $shippingCost,
        'total_price' => $totalPrice,
        'bonus_quantity' => $bonusQty,
        'message' => 'Pesanan dicatat (mode offline).'
    ]);
    exit;
}

try {
    $db->beginTransaction();

    // 1. Ambil data produk dengan Row-Level Locking (FOR UPDATE)
    if ($productId > 0) {
        $stmt = $db->prepare("SELECT id, name, price, stock FROM produk WHERE id = :id FOR UPDATE");
        $stmt->execute([':id' => $productId]);
    } else {
        $stmt = $db->prepare("SELECT id, name, price, stock FROM produk WHERE name = :name LIMIT 1 FOR UPDATE");
        $stmt->execute([':name' => $productName]);
    }

    $product = $stmt->fetch();

    if (!$product) {
        $db->rollBack();
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Produk tidak ditemukan di katalog kami.']);
        exit;
    }

    $currentStock = intval($product['stock']);
    $pricePerItem = intval($product['price']);
    $subtotal = $pricePerItem * $qty;
    $totalDeducted = $qty;

    // 2. Validasi Pra-Pembelian: Cek Ketersediaan Stok (Syarat F)
    if ($currentStock <= 0) {
        $db->rollBack();
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'stock_status' => 'habis',
            'current_stock' => 0,
            'message' => 'Mohon maaf, stok bibit pepaya saat ini telah habis.'
        ]);
        exit;
    }

    if ($currentStock < $qty) {
        $db->rollBack();
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'stock_status' => 'kurang',
            'current_stock' => $currentStock,
            'message' => "Jumlah pembelian melebihi stok tersedia. Stok saat ini hanya {$currentStock} unit."
        ]);
        exit;
    }

    // 3. Hitung Jarak & Ongkos Kirim Otomatis via Backend Service (Syarat B, C, & E)
    $orderLat = !empty($data['latitude']) ? floatval($data['latitude']) : (!empty($data['lat']) ? floatval($data['lat']) : null);
    $orderLng = !empty($data['longitude']) ? floatval($data['longitude']) : (!empty($data['lng']) ? floatval($data['lng']) : null);
    // Harga final SELALU dihitung ulang di server (jumlah bibit x jarak), tidak mempercayai nilai dari browser
    $shippingRes = calculateShippingCost($db, $address, $orderLat, $orderLng, $qty);
    $distanceKm = $shippingRes['distance_km'];
    $shippingCost = $shippingRes['is_contact_admin'] ? 0 : intval($shippingRes['shipping_cost']);
    $isContactAdmin = $shippingRes['is_contact_admin'];
    
    // Rumus: Total Pembayaran = Total Harga Produk + Ongkos Kirim (Syarat E)
    $totalPrice = $subtotal + $shippingCost;

    // 4. Simpan header transaksi ke tabel `pesanan` (Status awal: Belum Dibayar)
    $paymentStatus = ($payment === 'COD') ? 'Belum Dibayar (COD)' : 'Belum Dibayar';
    $orderStatus = 'Belum Dibayar';
    $keteranganPelanggan = trim($data['notes'] ?? $data['keterangan_pelanggan'] ?? '');

    $orderStmt = $db->prepare("
        INSERT INTO pesanan (
            order_code, id_pelanggan, customer_name, customer_phone, customer_address,
            latitude, longitude, subtotal, shipping_cost, shipping_distance_km,
            shipping_scheme, shipping_formula, total_price, payment_method, payment_status,
            order_status, keterangan_pelanggan, status
        ) VALUES (
            :order_code, :id_pelanggan, :customer_name, :customer_phone, :customer_address,
            :latitude, :longitude, :subtotal, :shipping_cost, :shipping_distance_km,
            :shipping_scheme, :shipping_formula, :total_price, :payment_method, :payment_status,
            :order_status, :keterangan_pelanggan, 'pending'
        )
    ");

    $orderStmt->execute([
        ':order_code'           => $orderCode,
        ':id_pelanggan'         => $sessionCustomerId,
        ':customer_name'        => $name,
        ':customer_phone'       => $phone,
        ':customer_address'     => $address,
        ':latitude'             => $orderLat,
        ':longitude'            => $orderLng,
        ':subtotal'             => $subtotal,
        ':shipping_cost'        => $shippingCost,
        ':shipping_distance_km' => $distanceKm,
        ':shipping_scheme'      => mb_substr((string) $shippingRes['tier_label'], 0, 150),
        ':shipping_formula'     => mb_substr((string) $shippingRes['formula'], 0, 255),
        ':total_price'          => $totalPrice,
        ':payment_method'       => $payment,
        ':payment_status'       => $paymentStatus,
        ':order_status'         => $orderStatus,
        ':keterangan_pelanggan' => $keteranganPelanggan
    ]);

    $orderId = $db->lastInsertId();
    $_SESSION['last_order_code'] = $orderCode;
    $_SESSION['last_order_id'] = $orderId;

    // 4b. Simpan rincian produk ke tabel `detail_pesanan`
    $detailStmt = $db->prepare("
        INSERT INTO detail_pesanan (pesanan_id, produk_id, nama_produk, jumlah, jumlah_bonus, harga_satuan, subtotal)
        VALUES (:pesanan_id, :produk_id, :nama_produk, :jumlah, :jumlah_bonus, :harga_satuan, :subtotal)
    ");
    $detailStmt->execute([
        ':pesanan_id'   => $orderId,
        ':produk_id'    => $product['id'],
        ':nama_produk'  => $product['name'],
        ':jumlah'       => $qty,
        ':jumlah_bonus' => $bonusQty,
        ':harga_satuan' => $pricePerItem,
        ':subtotal'     => $subtotal,
    ]);

    // 5. Catat status awal ke tabel `riwayat`
    $histStmt = $db->prepare("
        INSERT INTO riwayat (jenis_riwayat, pesanan_id, tipe, nilai_lama, nilai_baru, referensi, keterangan, diubah_oleh)
        VALUES ('pesanan', :order_id, 'status', NULL, :status_baru, :ref, :ket, 'Sistem')
    ");
    $histStmt->execute([
        ':order_id'    => $orderId,
        ':status_baru' => $orderStatus,
        ':ref'         => $orderCode,
        ':ket'         => "Pesanan dibuat. {$qty} bibit, jarak kirim: {$distanceKm} km, skema: {$shippingRes['tier_label']}, ongkir: "
                          . ($isContactAdmin ? 'Konfirmasi Admin' : 'Rp ' . number_format($shippingCost, 0, ',', '.'))
                          . ($shippingRes['formula'] !== '' ? " [{$shippingRes['formula']}]" : '')
    ]);

    // 6. Catat ke tabel `pembayaran`
    $payStmt = $db->prepare("
        INSERT INTO pembayaran (order_id, metode_pembayaran, jumlah_pembayaran, status_verifikasi)
        VALUES (:order_id, :metode, :jumlah, :status_verif)
    ");
    $payStmt->execute([
        ':order_id'      => $orderId,
        ':metode'        => $payment,
        ':jumlah'        => $totalPrice,
        ':status_verif'  => ($payment === 'COD') ? 'Belum Dibayar (COD)' : 'Menunggu Pembayaran'
    ]);

    $db->commit();

    echo json_encode([
        'success' => true,
        'order_id' => $orderId,
        'order_code' => $orderCode,
        'payment_method' => $payment,
        'payment_status' => $paymentStatus,
        'order_status' => $orderStatus,
        'subtotal' => $subtotal,
        'distance_km' => $distanceKm,
        'formatted_distance' => $shippingRes['formatted_distance'],
        'shipping_cost' => $shippingCost,
        'formatted_cost' => $shippingRes['formatted_cost'],
        'is_contact_admin' => $isContactAdmin,
        'shipping_scheme' => $shippingRes['tier_label'],
        'shipping_formula' => $shippingRes['formula'],
        'total_price' => $totalPrice,
        'bonus_quantity' => $bonusQty,
        'current_stock' => $currentStock,
        'message' => 'Pesanan berhasil dibuat. Silakan lakukan pembayaran sesuai petunjuk.'
    ]);
} catch (Exception $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    error_log("Order & Shipping Error: " . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Terjadi kesalahan sistem saat memproses pesanan: ' . $e->getMessage()
    ]);
}
