<?php
/**
 * API: Get Live Real-time Stock Information
 * Endpoint: GET /api/stock.php
 */

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/database.php';

$db = getDBConnection();

$fallbackProducts = [
    [
        'id' => 1,
        'name' => 'Pilihan Hemat',
        'category' => 'Bibit Pepaya California',
        'price' => 2000,
        'stock' => 250,
        'status' => 'tersedia',
        'status_label' => 'Tersedia',
        'badge_class' => 'stock-available',
        'message' => 'Stok Tersedia (250 pohon)'
    ],
    [
        'id' => 2,
        'name' => 'Pilihan Reguler + (jasa Tanam)',
        'category' => 'Bibit Pepaya California',
        'price' => 3000,
        'stock' => 4,
        'status' => 'menipis',
        'status_label' => 'Stok Menipis',
        'badge_class' => 'stock-low',
        'message' => 'Perhatian! Stok bibit pepaya hanya tersisa 4 unit.'
    ],
    [
        'id' => 3,
        'name' => 'Paket Super California Jumbo',
        'category' => 'Bibit Pepaya California',
        'price' => 5000,
        'stock' => 0,
        'status' => 'habis',
        'status_label' => 'Stok Habis',
        'badge_class' => 'stock-empty',
        'message' => 'Mohon maaf, stok bibit pepaya saat ini telah habis.'
    ]
];

if (!$db) {
    echo json_encode([
        'success' => true,
        'source' => 'fallback',
        'data' => $fallbackProducts
    ]);
    exit;
}

try {
    $stmt = $db->query("SELECT id, name, slug, category, price, stock, unit, badge FROM produk ORDER BY id ASC");
    $rows = $stmt->fetchAll();

    $products = [];
    foreach ($rows as $p) {
        $stock = intval($p['stock']);
        if ($stock > 5) {
            $status = 'tersedia';
            $label = 'Tersedia';
            $badgeClass = 'stock-available';
            $msg = "Stok Tersedia ({$stock} pohon)";
        } elseif ($stock >= 1 && $stock <= 5) {
            $status = 'menipis';
            $label = 'Stok Menipis';
            $badgeClass = 'stock-low';
            $msg = "Perhatian! Stok bibit pepaya hanya tersisa {$stock} unit.";
        } else {
            $status = 'habis';
            $label = 'Stok Habis';
            $badgeClass = 'stock-empty';
            $msg = "Mohon maaf, stok bibit pepaya saat ini telah habis.";
        }

        $products[] = [
            'id' => intval($p['id']),
            'name' => $p['name'],
            'slug' => $p['slug'],
            'category' => $p['category'] ?? 'Bibit Pepaya California',
            'price' => intval($p['price']),
            'stock' => $stock,
            'unit' => $p['unit'],
            'status' => $status,
            'status_label' => $label,
            'badge_class' => $badgeClass,
            'message' => $msg
        ];
    }

    echo json_encode([
        'success' => true,
        'source' => 'database',
        'data' => $products
    ]);
} catch (PDOException $e) {
    echo json_encode([
        'success' => true,
        'source' => 'fallback',
        'data' => $fallbackProducts,
        'error' => $e->getMessage()
    ]);
}

