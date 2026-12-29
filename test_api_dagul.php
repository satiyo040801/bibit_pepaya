<?php
/**
 * Test what api/shipping_cost.php returns right now for dagul123
 */
require_once __DIR__ . '/config/database.php';
$db = getDBConnection();

$stmt = $db->query("SELECT a.*, p.username FROM alamat_pelanggan a JOIN pelanggan p ON a.customer_id = p.id_pelanggan WHERE p.username = 'dagul123' ORDER BY a.is_default DESC, a.id DESC LIMIT 1");
$addr = $stmt->fetch(PDO::FETCH_ASSOC);

echo "DB Record for dagul123:\n";
print_r($addr);

// Let's test calling api/shipping_cost.php with these values
$params = http_build_query([
    'address' => $addr['alamat_lengkap'],
    'lat' => $addr['latitude'],
    'lng' => $addr['longitude'],
    'qty' => 10
]);

$url = "http://127.0.0.1/balebibit/api/shipping_cost.php?" . $params;
$res = file_get_contents($url);
echo "\nResponse with lat & lng:\n";
echo $res . "\n";

// What if lat and lng are NOT in the URL?
$paramsNoGps = http_build_query([
    'address' => $addr['alamat_lengkap'],
    'qty' => 10
]);
$urlNoGps = "http://127.0.0.1/balebibit/api/shipping_cost.php?" . $paramsNoGps;
$resNoGps = file_get_contents($urlNoGps);
echo "\nResponse WITHOUT lat & lng:\n";
echo $resNoGps . "\n";
