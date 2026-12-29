<?php
/**
 * Runner migrasi skema ongkir multi-parameter (CLI only).
 * Jalankan: php database/migrate_skema_ongkir.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden');
}

require_once __DIR__ . '/../config/database.php';
$db = getDBConnection();
if (!$db) {
    fwrite(STDERR, "Koneksi database gagal.\n");
    exit(1);
}

$sql = file_get_contents(__DIR__ . '/migration_skema_ongkir_armada.sql');
// Hapus komentar baris lalu pecah per statement
$sql = preg_replace('/^\s*--.*$/m', '', $sql);
$statements = array_filter(array_map('trim', explode(';', $sql)));

foreach ($statements as $stmt) {
    $db->exec($stmt);
}

// Kolom snapshot skema ongkir pada pesanan (audit harga saat transaksi)
$existingCols = array_column($db->query("SHOW COLUMNS FROM pesanan")->fetchAll(PDO::FETCH_ASSOC), 'Field');
$addCols = [
    'shipping_scheme'  => "ALTER TABLE pesanan ADD COLUMN shipping_scheme VARCHAR(150) NULL AFTER shipping_distance_km",
    'shipping_formula' => "ALTER TABLE pesanan ADD COLUMN shipping_formula VARCHAR(255) NULL AFTER shipping_scheme",
];
foreach ($addCols as $col => $ddl) {
    if (!in_array($col, $existingCols, true)) {
        $db->exec($ddl);
        echo "Kolom pesanan.{$col} ditambahkan.\n";
    }
}

$count = (int) $db->query("SELECT COUNT(*) FROM skema_ongkir_armada")->fetchColumn();
echo "Migrasi selesai. Jumlah skema armada: {$count}\n";
