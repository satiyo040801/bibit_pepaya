<?php
/**
 * Helper: Kalkulasi Jarak & Ongkos Kirim Multi-Parameter (Jumlah Bibit x Jarak)
 * Digunakan oleh api/shipping_cost.php, api/order.php, checkout.php, dan admin/shipping.php
 *
 * Alur:
 *   1. getShippingSettings()        -> lokasi asal, batas jarak, API key
 *   2. resolveShippingDistance()    -> jarak rute (cache file -> Google -> OSRM -> Haversine)
 *   3. findFleetScheme()            -> skema armada sesuai jumlah bibit (tarif_ongkir jenis_tarif='armada')
 *   4. computeFleetShippingFee()    -> rumus murni (per_bibit / per_km / flat / kontak_admin)
 *   5. computeLegacyDistanceFee()   -> cadangan: tarif berjenjang jarak (tarif_ongkir jenis_tarif='jarak')
 */

require_once __DIR__ . '/database.php';

const SHIPPING_DISTANCE_CACHE_TTL_DAYS = 7;
const SHIPPING_DISTANCE_CACHE_FILE = __DIR__ . '/../storage/cache/distance_cache.json';

/**
 * Baca cache jarak dari file JSON (pengganti tabel cache_jarak_ongkir).
 */
function readDistanceCache(): array {
    if (!is_file(SHIPPING_DISTANCE_CACHE_FILE)) return [];
    $raw = @file_get_contents(SHIPPING_DISTANCE_CACHE_FILE);
    $data = $raw ? json_decode($raw, true) : null;
    return is_array($data) ? $data : [];
}

/**
 * Simpan cache jarak ke file JSON secara aman.
 */
function writeDistanceCache(array $cache): void {
    $dir = dirname(SHIPPING_DISTANCE_CACHE_FILE);
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    $cutoff = time() - (SHIPPING_DISTANCE_CACHE_TTL_DAYS * 86400);
    foreach ($cache as $k => $entry) {
        $ts = isset($entry['created_at']) ? strtotime($entry['created_at']) : 0;
        if ($ts < $cutoff) {
            unset($cache[$k]);
        }
    }
    @file_put_contents(SHIPPING_DISTANCE_CACHE_FILE, json_encode($cache, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX);
}

/**
 * Format rupiah sederhana.
 */
function shippingRupiah(int $amount): string {
    return 'Rp ' . number_format($amount, 0, ',', '.');
}

/**
 * Ambil pengaturan pengiriman dari tabel pengaturan (dengan nilai bawaan aman).
 */
function getShippingSettings($db): array {
    $settings = [
        'shipping_origin_address'      => 'Dames Damai, Suralaga, Kabupaten Lombok Timur, Nusa Tenggara Barat',
        'shipping_origin_lat'          => -8.631650,
        'shipping_origin_lng'          => 116.541354,
        'shipping_max_distance_km'     => 50,
        'shipping_out_of_range_action' => 'contact_admin',
        'shipping_out_of_range_rate'   => 0,
        'shipping_google_maps_api_key' => '',
    ];

    if ($db) {
        try {
            $stmt = $db->query("SELECT setting_key, setting_value FROM pengaturan WHERE setting_key LIKE 'shipping\\_%'");
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                if ($row['setting_value'] !== '' && $row['setting_value'] !== null) {
                    $settings[$row['setting_key']] = $row['setting_value'];
                } elseif ($row['setting_key'] === 'shipping_google_maps_api_key') {
                    $settings[$row['setting_key']] = '';
                }
            }
        } catch (Exception $e) {
            error_log('getShippingSettings: ' . $e->getMessage());
        }
    }

    return [
        'origin_address'      => (string) $settings['shipping_origin_address'],
        'origin_lat'          => floatval($settings['shipping_origin_lat']),
        'origin_lng'          => floatval($settings['shipping_origin_lng']),
        'max_distance_km'     => floatval($settings['shipping_max_distance_km']) ?: 50.0,
        'out_of_range_action' => (string) ($settings['shipping_out_of_range_action'] ?: 'contact_admin'),
        'out_of_range_rate'   => intval($settings['shipping_out_of_range_rate']),
        'google_api_key'      => trim((string) $settings['shipping_google_maps_api_key']),
    ];
}

/**
 * Hitung jarak rute dari kebun ke tujuan.
 * Urutan: cache DB -> Google Distance Matrix -> (geocode Nominatim) -> OSRM -> Haversine x1.35.
 * Tidak pernah mengarang jarak: jika lokasi tidak ditemukan, distance_km = null.
 */
function resolveShippingDistance($db, array $settings, string $address, ?float $destLat, ?float $destLng): array {
    $result = [
        'distance_km' => null,
        'duration'    => '',
        'provider'    => '',
        'coordinates' => ($destLat !== null && $destLng !== null) ? ['lat' => $destLat, 'lng' => $destLng] : null,
        'from_cache'  => false,
    ];

    $originLat = $settings['origin_lat'];
    $originLng = $settings['origin_lng'];

    // Kunci cache: titik asal + titik tujuan (koordinat lebih diutamakan daripada teks alamat)
    $destKey = ($destLat !== null && $destLng !== null)
        ? sprintf('ll:%.5f,%.5f', $destLat, $destLng)
        : 'addr:' . mb_strtolower(preg_replace('/\s+/', ' ', trim($address)));
    $cacheKey = sha1(sprintf('%.5f,%.5f|', $originLat, $originLng) . $destKey);

    // 1. Cache (JSON File Cache)
    $cache = readDistanceCache();
    if (isset($cache[$cacheKey])) {
        $row = $cache[$cacheKey];
        $createdTs = isset($row['created_at']) ? strtotime($row['created_at']) : 0;
        if ($createdTs >= (time() - SHIPPING_DISTANCE_CACHE_TTL_DAYS * 86400)) {
            $result['distance_km'] = floatval($row['distance_km']);
            $result['duration']    = $row['duration'] ?? '';
            $result['provider']    = $row['provider'] ?? '';
            $result['from_cache']  = true;
            if (isset($row['dest_lat'], $row['dest_lng']) && $row['dest_lat'] !== null && $row['dest_lng'] !== null) {
                $result['coordinates'] = ['lat' => floatval($row['dest_lat']), 'lng' => floatval($row['dest_lng'])];
            }
            return $result;
        }
    }

    // 2. Google Maps Distance Matrix (rute jalan)
    if ($settings['google_api_key'] !== '' && ($address !== '' || $destLat !== null)) {
        $destParam = ($destLat !== null && $destLng !== null) ? "{$destLat},{$destLng}" : $address;
        $url = 'https://maps.googleapis.com/maps/api/distancematrix/json?' . http_build_query([
            'origins'      => "{$originLat},{$originLng}",
            'destinations' => $destParam,
            'mode'         => 'driving',
            'units'        => 'metric',
            'language'     => 'id',
            'key'          => $settings['google_api_key'],
        ]);
        $ctx = stream_context_create(['http' => ['timeout' => 5, 'ignore_errors' => true]]);
        $resp = @file_get_contents($url, false, $ctx);
        if ($resp) {
            $g = json_decode($resp, true);
            $el = $g['rows'][0]['elements'][0] ?? null;
            if (($g['status'] ?? '') === 'OK' && ($el['status'] ?? '') === 'OK') {
                $result['distance_km'] = round(($el['distance']['value'] ?? 0) / 1000, 2);
                $result['duration']    = $el['duration']['text'] ?? '';
                $result['provider']    = 'Google Maps Distance Matrix (Rute Jalan)';
            }
        }
    }

    // 3. Geocoding teks alamat (hanya jika belum ada koordinat)
    if ($result['distance_km'] === null && ($destLat === null || $destLng === null) && $address !== '') {
        $candidates = [];
        $candidates[] = $address;

        // Ekstrak nama Kecamatan dan Kabupaten dari teks alamat jika ada
        if (preg_match('/Kec\.?\s*([^,]+)/i', $address, $mKec)) {
            $kec = trim($mKec[1]);
            $kab = 'Lombok Timur';
            if (preg_match('/(?:Kabupaten|Kota)\s*([^,]+)/i', $address, $mKab)) {
                $kab = trim($mKab[1]);
            }
            $candidates[] = "{$kec}, {$kab}";
        }
        if (preg_match('/(?:Kabupaten|Kota)\s*([^,]+)/i', $address, $mKab)) {
            $candidates[] = trim($mKab[1]) . ', Nusa Tenggara Barat';
        }

        foreach ($candidates as $q) {
            $query = $q;
            if (stripos($query, 'Lombok') === false && stripos($query, 'NTB') === false && stripos($query, 'Nusa Tenggara') === false) {
                $query .= ', Lombok Timur, Nusa Tenggara Barat, Indonesia';
            }
            $geoUrl = 'https://nominatim.openstreetmap.org/search?' . http_build_query(['q' => $query, 'format' => 'json', 'limit' => 1, 'countrycodes' => 'id']);
            $ctx = stream_context_create(['http' => ['header' => "User-Agent: BaleBibitApp/1.0 (contact@balebibit.com)\r\n", 'timeout' => 4]]);
            $geo = @file_get_contents($geoUrl, false, $ctx);
            if ($geo) {
                $geoData = json_decode($geo, true);
                if (!empty($geoData[0]['lat']) && !empty($geoData[0]['lon'])) {
                    $destLat = floatval($geoData[0]['lat']);
                    $destLng = floatval($geoData[0]['lon']);
                    $result['coordinates'] = ['lat' => $destLat, 'lng' => $destLng];
                    break;
                }
            }
        }
    }

    // 4. OSRM (rute jalan) lalu 5. Haversine x1.35 sebagai estimasi berbasis koordinat nyata
    if ($result['distance_km'] === null && $destLat !== null && $destLng !== null) {
        $osrmUrl = "https://router.project-osrm.org/route/v1/driving/{$originLng},{$originLat};{$destLng},{$destLat}?overview=false";
        $osrm = @file_get_contents($osrmUrl, false, stream_context_create(['http' => ['timeout' => 4]]));
        if ($osrm) {
            $o = json_decode($osrm, true);
            if (($o['code'] ?? '') === 'Ok' && !empty($o['routes'])) {
                $result['distance_km'] = round(($o['routes'][0]['distance'] ?? 0) / 1000, 2);
                $mins = (int) round(($o['routes'][0]['duration'] ?? 0) / 60);
                $result['duration'] = $mins > 60 ? floor($mins / 60) . ' jam ' . ($mins % 60) . ' menit' : "{$mins} menit";
                $result['provider'] = 'OSRM Route Engine (Rute Jalan)';
            }
        }

        if ($result['distance_km'] === null) {
            $earthKm = 6371.0;
            $dLat = deg2rad($destLat - $originLat);
            $dLng = deg2rad($destLng - $originLng);
            $a = sin($dLat / 2) ** 2 + cos(deg2rad($originLat)) * cos(deg2rad($destLat)) * sin($dLng / 2) ** 2;
            $straightKm = $earthKm * 2 * atan2(sqrt($a), sqrt(1 - $a));
            $result['distance_km'] = round($straightKm * 1.35, 2);
            $result['duration']    = round($result['distance_km'] * 2.2) . ' menit';
            $result['provider']    = 'Estimasi Haversine x1,35 (Faktor Jalan)';
        }
    }

    // Simpan ke file cache bila jarak berhasil ditentukan
    if ($result['distance_km'] !== null) {
        $cache[$cacheKey] = [
            'distance_km' => $result['distance_km'],
            'duration'    => $result['duration'],
            'provider'    => $result['provider'],
            'dest_lat'    => $result['coordinates']['lat'] ?? null,
            'dest_lng'    => $result['coordinates']['lng'] ?? null,
            'created_at'  => date('Y-m-d H:i:s'),
        ];
        writeDistanceCache($cache);
    }

    return $result;
}

/**
 * Cari skema armada aktif yang mencakup jumlah bibit.
 * @return array|null|false  array = ditemukan, null = tidak ada skema cocok, false = tabel tidak tersedia
 */
function findFleetScheme($db, int $qty) {
    if (!$db) return false;
    try {
        $stmt = $db->prepare("
            SELECT id, label AS nama_tingkatan, armada, min_qty, max_qty,
                   tipe_hitung, cost AS tarif_satuan, tarif_minimum,
                   max_radius_km, tarif_lebih_per_km, keterangan, status_aktif, sort_order
            FROM tarif_ongkir
            WHERE jenis_tarif = 'armada'
              AND status_aktif = 1
              AND min_qty <= :q1
              AND (max_qty IS NULL OR max_qty >= :q2)
            ORDER BY sort_order ASC, min_qty ASC
            LIMIT 1
        ");
        $stmt->execute([':q1' => $qty, ':q2' => $qty]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    } catch (Exception $e) {
        return false;
    }
}

/**
 * RUMUS MURNI (tanpa I/O) - mudah diuji.
 *
 * per_bibit : qty x tarif_satuan
 * per_km    : ceil(km) x tarif_satuan
 * flat      : tarif_satuan
 * kontak_admin : biaya dikonfirmasi admin
 *
 * Jika max_radius_km diisi dan jarak melebihi radius:
 *   - tarif_lebih_per_km > 0 -> tambah ceil(jarak - radius) x tarif_lebih_per_km
 *   - tarif_lebih_per_km = 0 -> konfirmasi admin
 * Hasil akhir tidak boleh kurang dari tarif_minimum.
 */
function computeFleetShippingFee(array $scheme, float $distanceKm, int $qty): array {
    $type      = $scheme['tipe_hitung'] ?? 'per_km';
    $rate      = max(0, intval($scheme['tarif_satuan'] ?? 0));
    $minimum   = max(0, intval($scheme['tarif_minimum'] ?? 0));
    $radius    = (isset($scheme['max_radius_km']) && $scheme['max_radius_km'] !== null && $scheme['max_radius_km'] !== '')
                    ? floatval($scheme['max_radius_km']) : null;
    $extraRate = max(0, intval($scheme['tarif_lebih_per_km'] ?? 0));

    $distanceKm = round(max(0.0, $distanceKm), 2);
    $billableKm = max(1, (int) ceil($distanceKm));

    $out = ['shipping_cost' => 0, 'is_contact_admin' => false, 'formula' => '', 'billable_km' => $billableKm];

    if ($type === 'kontak_admin') {
        $out['is_contact_admin'] = true;
        $out['formula'] = 'Armada khusus: biaya dikonfirmasi admin via WhatsApp';
        return $out;
    }

    $coveredKm = ($radius !== null) ? min($distanceKm, $radius) : $distanceKm;
    $extraKm   = ($radius !== null && $distanceKm > $radius) ? (int) ceil(round($distanceKm - $radius, 2)) : 0;

    switch ($type) {
        case 'per_bibit':
            $cost = $qty * $rate;
            $formula = number_format($qty, 0, ',', '.') . ' bibit × ' . shippingRupiah($rate);
            break;
        case 'flat':
            $cost = $rate;
            $formula = 'Tarif flat ' . shippingRupiah($rate);
            break;
        case 'per_km':
        default:
            $kmBase = max(1, (int) ceil(round($coveredKm, 2)));
            $cost = $kmBase * $rate;
            $formula = $kmBase . ' km × ' . shippingRupiah($rate);
            break;
    }

    if ($extraKm > 0) {
        if ($extraRate <= 0) {
            $out['is_contact_admin'] = true;
            $out['formula'] = $formula . ' — jarak melebihi radius ' . rtrim(rtrim(number_format($radius, 2, ',', '.'), '0'), ',') . ' km, dikonfirmasi admin';
            return $out;
        }
        $cost += $extraKm * $extraRate;
        $formula .= ' + ' . $extraKm . ' km × ' . shippingRupiah($extraRate) . ' (di luar radius '
                  . rtrim(rtrim(number_format($radius, 2, ',', '.'), '0'), ',') . ' km)';
    }

    if ($minimum > 0 && $cost < $minimum) {
        $formula .= ' = ' . shippingRupiah($cost) . ' → tarif minimum ' . shippingRupiah($minimum);
        $cost = $minimum;
    }

    $out['shipping_cost'] = (int) $cost;
    $out['formula'] = $formula;
    return $out;
}

/**
 * Tarif cadangan berbasis jarak saja (tabel tarif_ongkir) - dipakai bila skema armada tidak tersedia.
 */
function computeLegacyDistanceFee($db, float $distanceKm): array {
    $fallbackTiers = [
        [5, 5000, '0 - 5 km'], [10, 10000, 'Lebih dari 5 - 10 km'], [20, 15000, 'Lebih dari 10 - 20 km'],
        [30, 25000, 'Lebih dari 20 - 30 km'], [50, 40000, 'Lebih dari 30 - 50 km'],
    ];

    if ($db) {
        try {
            $stmt = $db->prepare("SELECT * FROM tarif_ongkir WHERE jenis_tarif = 'jarak' AND status_aktif = 1 AND :d1 >= min_km AND :d2 <= max_km ORDER BY min_km ASC LIMIT 1");
            $stmt->execute([':d1' => $distanceKm, ':d2' => $distanceKm]);
            if ($t = $stmt->fetch(PDO::FETCH_ASSOC)) {
                return [
                    'shipping_cost'    => (bool) $t['is_contact_admin'] ? 0 : intval($t['cost']),
                    'is_contact_admin' => (bool) $t['is_contact_admin'],
                    'tier_label'       => $t['label'],
                    'formula'          => 'Tarif jarak (cadangan): ' . $t['label'],
                ];
            }
        } catch (Exception $e) {}
    }

    foreach ($fallbackTiers as [$maxKm, $cost, $label]) {
        if ($distanceKm <= $maxKm) {
            return ['shipping_cost' => $cost, 'is_contact_admin' => false, 'tier_label' => $label, 'formula' => 'Tarif jarak (cadangan): ' . $label];
        }
    }
    return ['shipping_cost' => 0, 'is_contact_admin' => true, 'tier_label' => 'Konfirmasi Admin', 'formula' => 'Di luar tabel tarif jarak'];
}

/**
 * Fungsi utama: hitung ongkir berdasarkan JUMLAH BIBIT x JARAK.
 *
 * @param PDO|null   $db
 * @param string     $destinationAddress
 * @param float|null $destLat
 * @param float|null $destLng
 * @param int|null   $qty   Jumlah bibit. null/0 = belum diisi (hanya jarak yang dihitung).
 */
function calculateShippingCost($db, $destinationAddress, $destLat = null, $destLng = null, $qty = null) {
    $destinationAddress = trim((string) ($destinationAddress ?? ''));
    $destLat = ($destLat !== null && $destLat !== '' && is_numeric($destLat)) ? floatval($destLat) : null;
    $destLng = ($destLng !== null && $destLng !== '' && is_numeric($destLng)) ? floatval($destLng) : null;
    if ($destLat !== null && ($destLat < -90 || $destLat > 90))   $destLat = null;
    if ($destLng !== null && ($destLng < -180 || $destLng > 180)) $destLng = null;
    if ($destLat === null || $destLng === null) { $destLat = null; $destLng = null; }
    $qty = ($qty !== null && is_numeric($qty)) ? max(0, intval($qty)) : 0;

    $settings = getShippingSettings($db);
    $dist = resolveShippingDistance($db, $settings, $destinationAddress, $destLat, $destLng);
    $distanceKm = $dist['distance_km'];

    $base = [
        'origin'             => $settings['origin_address'],
        'destination'        => $destinationAddress,
        'qty'                => $qty,
        'distance_km'        => $distanceKm ?? 0,
        'formatted_distance' => $distanceKm !== null ? number_format($distanceKm, 1, ',', '.') . ' km' : '- km',
        'billable_km'        => $distanceKm !== null ? max(1, (int) ceil($distanceKm)) : 0,
        'duration'           => $dist['duration'] ?: '-',
        'provider'           => $dist['provider'] ?: 'Tidak tersedia',
        'coordinates'        => $dist['coordinates'],
        'route_found'        => $distanceKm !== null,
        'requires_qty'       => false,
        'scheme'             => null,
        'shipping_cost'      => 0,
        'formatted_cost'     => 'Rp 0',
        'is_contact_admin'   => false,
        'tier_label'         => '',
        'formula'            => '',
    ];

    // A. Lokasi/rute tidak ditemukan -> jangan buat ongkir palsu
    if ($distanceKm === null) {
        return array_merge($base, [
            'is_contact_admin' => true,
            'formatted_cost'   => 'Konfirmasi Admin',
            'tier_label'       => 'Lokasi Belum Terverifikasi',
            'formula'          => 'Lokasi tujuan tidak ditemukan. Tandai pin lokasi di Buku Alamat agar ongkir dihitung otomatis.',
        ]);
    }

    // B. Melebihi jangkauan maksimal toko
    if ($distanceKm > $settings['max_distance_km']) {
        if ($settings['out_of_range_action'] === 'custom_rate' && $settings['out_of_range_rate'] > 0) {
            $c = $settings['out_of_range_rate'];
            return array_merge($base, [
                'shipping_cost'  => $c,
                'formatted_cost' => shippingRupiah($c),
                'tier_label'     => 'Luar Jangkauan (Tarif Khusus)',
                'formula'        => 'Jarak > ' . $settings['max_distance_km'] . ' km: tarif khusus ' . shippingRupiah($c),
            ]);
        }
        return array_merge($base, [
            'is_contact_admin' => true,
            'formatted_cost'   => 'Konfirmasi Admin',
            'tier_label'       => 'Lebih dari ' . $settings['max_distance_km'] . ' km (Konfirmasi Admin)',
            'formula'          => 'Jarak melebihi jangkauan maksimal ' . $settings['max_distance_km'] . ' km',
        ]);
    }

    // C. Jumlah bibit belum diisi -> tampilkan jarak saja
    if ($qty < 1) {
        return array_merge($base, [
            'requires_qty'   => true,
            'formatted_cost' => 'Isi jumlah bibit',
            'tier_label'     => 'Menunggu Jumlah Bibit',
            'formula'        => 'Ongkir dihitung dari kombinasi jumlah bibit dan jarak.',
        ]);
    }

    // D. Skema armada berdasarkan jumlah bibit
    $scheme = findFleetScheme($db, $qty);
    if (is_array($scheme)) {
        $fee = computeFleetShippingFee($scheme, $distanceKm, $qty);
        $label = $scheme['nama_tingkatan'] . ($scheme['armada'] !== '' ? ' · ' . $scheme['armada'] : '');
        return array_merge($base, [
            'scheme' => [
                'id'          => (int) $scheme['id'],
                'name'        => $scheme['nama_tingkatan'],
                'fleet'       => $scheme['armada'],
                'type'        => $scheme['tipe_hitung'],
                'qty_range'   => $scheme['min_qty'] . ' - ' . ($scheme['max_qty'] === null ? '∞' : $scheme['max_qty']) . ' bibit',
            ],
            'shipping_cost'    => $fee['is_contact_admin'] ? 0 : $fee['shipping_cost'],
            'formatted_cost'   => $fee['is_contact_admin'] ? 'Konfirmasi Admin' : shippingRupiah($fee['shipping_cost']),
            'is_contact_admin' => $fee['is_contact_admin'],
            'tier_label'       => $label,
            'formula'          => $fee['formula'],
        ]);
    }

    // E. Cadangan: tarif berbasis jarak saja
    $legacy = computeLegacyDistanceFee($db, $distanceKm);
    return array_merge($base, [
        'shipping_cost'    => $legacy['shipping_cost'],
        'formatted_cost'   => $legacy['is_contact_admin'] ? 'Konfirmasi Admin' : shippingRupiah($legacy['shipping_cost']),
        'is_contact_admin' => $legacy['is_contact_admin'],
        'tier_label'       => $legacy['tier_label'],
        'formula'          => $legacy['formula'],
    ]);
}
