<?php
/**
 * API: Handle Reviews (GET & POST)
 * Endpoint: /api/review.php
 */

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/database.php';

$method = $_SERVER['REQUEST_METHOD'];

// Fallback Default Reviews
$defaultReviews = [
    [
        'id' => 'def1',
        'customer_name' => 'Budi Purnama',
        'customer_role' => 'Petani Pepaya',
        'product_name' => 'Pilihan Reguler',
        'rating' => 5,
        'comment' => 'Bibit dari BaleBibit luar biasa. 8 bulan sudah panen, buahnya besar-besar dan manis. Pelayanan juga ramah.',
        'photo_path' => null,
        'created_at' => '2024-11-15 09:30:00'
    ],
    [
        'id' => 'def2',
        'customer_name' => 'Siti Komariah',
        'customer_role' => 'Ibu Rumah Tangga',
        'product_name' => 'Pilihan Reguler',
        'rating' => 5,
        'comment' => 'Saya ambil paket reguler, terima beres. Proses penanamannya rapi. Alhamdulillah tumbuh sehat sehat bibitnya.',
        'photo_path' => null,
        'created_at' => '2024-12-01 14:15:00'
    ]
];

// GET: Ambil daftar ulasan
if ($method === 'GET') {
    $db = getDBConnection();
    if (!$db) {
        echo json_encode(['success' => true, 'data' => $defaultReviews, 'source' => 'fallback']);
        exit;
    }

    try {
        $stmt = $db->query("SELECT * FROM ulasan WHERE is_approved = 1 ORDER BY created_at DESC LIMIT 50");
        $reviews = $stmt->fetchAll();

        if (empty($reviews)) {
            $reviews = $defaultReviews;
        }

        echo json_encode(['success' => true, 'data' => $reviews, 'source' => 'database']);
    } catch (PDOException $e) {
        echo json_encode(['success' => true, 'data' => $defaultReviews, 'source' => 'fallback']);
    }
    exit;
}

// POST: Kirim ulasan baru
if ($method === 'POST') {
    $name = trim($_POST['name'] ?? '');
    $product = trim($_POST['product'] ?? '');
    $rating = intval($_POST['rating'] ?? 0);
    $comment = trim($_POST['comment'] ?? '');

    if (empty($name) || empty($comment) || $rating < 1 || $rating > 5) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Silakan isi rating dan komentar dengan lengkap.']);
        exit;
    }

    // Handle File Upload (jika ada)
    $uploadedFilePath = null;
    if (isset($_FILES['photo']) && $_FILES['photo']['error'] === UPLOAD_ERR_OK) {
        $file = $_FILES['photo'];
        $allowedTypes = ['image/jpeg', 'image/png', 'image/webp', 'image/jpg'];
        
        if (in_array($file['type'], $allowedTypes) && $file['size'] <= 5 * 1024 * 1024) {
            $ext = pathinfo($file['name'], PATHINFO_EXTENSION);
            $fileName = 'review_' . time() . '_' . uniqid() . '.' . $ext;
            $uploadDir = __DIR__ . '/../assets/images/uploads/';
            
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0777, true);
            }
            
            $targetPath = $uploadDir . $fileName;
            if (move_uploaded_file($file['tmp_name'], $targetPath)) {
                $uploadedFilePath = 'assets/images/uploads/' . $fileName;
            }
        }
    }

    $db = getDBConnection();
    if (!$db) {
        echo json_encode([
            'success' => true,
            'offline' => true,
            'message' => 'Ulasan berhasil disimpan di memori browser (database offline).'
        ]);
        exit;
    }

    try {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        $idPelanggan = intval($_SESSION['id_pelanggan'] ?? ($_SESSION['customer_id'] ?? 0));
        $idPelanggan = $idPelanggan > 0 ? $idPelanggan : null;
        $produkId = null;
        if ($product !== '') {
            $stPr = $db->prepare("SELECT id FROM produk WHERE LOWER(name) = LOWER(:n) LIMIT 1");
            $stPr->execute([':n' => $product]);
            $foundPid = $stPr->fetchColumn();
            if ($foundPid) $produkId = (int) $foundPid;
        }

        $stmt = $db->prepare("
            INSERT INTO ulasan (id_pelanggan, produk_id, customer_name, customer_role, product_name, rating, comment, photo_path, is_approved)
            VALUES (:cid, :pid, :name, 'Pembeli Terverifikasi', :product, :rating, :comment, :photo_path, 1)
        ");
        $stmt->execute([
            ':cid'        => $idPelanggan,
            ':pid'        => $produkId,
            ':name'       => $name,
            ':product'    => $product,
            ':rating'     => $rating,
            ':comment'    => $comment,
            ':photo_path' => $uploadedFilePath
        ]);

        echo json_encode([
            'success' => true,
            'message' => 'Terima kasih! Ulasan Anda berhasil dikirim ke database.',
            'review' => [
                'customer_name' => $name,
                'customer_role' => 'Pembeli Terverifikasi',
                'product_name' => $product,
                'rating' => $rating,
                'comment' => $comment,
                'photo_path' => $uploadedFilePath,
                'created_at' => date('Y-m-d H:i:s')
            ]
        ]);
    } catch (PDOException $e) {
        error_log("Review Insert Error: " . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'Gagal menyimpan ulasan ke database: ' . $e->getMessage()]);
    }
    exit;
}

http_response_code(405);
echo json_encode(['success' => false, 'message' => 'Method Not Allowed']);

