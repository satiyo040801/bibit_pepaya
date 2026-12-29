<?php
/**
 * Admin: Pengaturan Ongkos Kirim Otomatis Berdasarkan Jarak
 * Sesuai Syarat A, B, & C (Google Maps Distance Matrix & Manajemen Tarif Bertingkat)
 */

require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/shipping_helper.php';

$pageTitle = 'Manajemen Ongkos Kirim (Jumlah Bibit × Jarak)';
$currentPage = 'shipping';

$db = getDBConnection();
$message = '';
$messageType = '';

const FLEET_CALC_TYPES = [
    'per_bibit'    => 'Per Bibit (Rp × jumlah bibit)',
    'per_km'       => 'Per Kilometer (Rp × km)',
    'flat'         => 'Tarif Flat',
    'kontak_admin' => 'Konfirmasi Admin (WA)',
];

/**
 * Validasi & normalisasi input skema armada dari form admin.
 * @return array [array $data, array $errors]
 */
function validateFleetSchemeInput(array $in): array {
    $errors = [];
    $toNullableInt = fn($v) => (trim((string) $v) === '') ? null : intval($v);
    $toNullableFloat = fn($v) => (trim((string) $v) === '') ? null : round(floatval(str_replace(',', '.', $v)), 2);

    $data = [
        'nama_tingkatan'     => mb_substr(trim($in['nama_tingkatan'] ?? ''), 0, 100),
        'armada'             => mb_substr(trim($in['armada'] ?? ''), 0, 100),
        'min_qty'            => intval($in['min_qty'] ?? 0),
        'max_qty'            => $toNullableInt($in['max_qty'] ?? ''),
        'tipe_hitung'        => $in['tipe_hitung'] ?? '',
        'tarif_satuan'       => max(0, intval($in['tarif_satuan'] ?? 0)),
        'tarif_minimum'      => max(0, intval($in['tarif_minimum'] ?? 0)),
        'max_radius_km'      => $toNullableFloat($in['max_radius_km'] ?? ''),
        'tarif_lebih_per_km' => max(0, intval($in['tarif_lebih_per_km'] ?? 0)),
        'keterangan'         => mb_substr(trim($in['keterangan'] ?? ''), 0, 255),
        'status_aktif'       => isset($in['status_aktif']) ? 1 : 0,
        'sort_order'         => intval($in['sort_order'] ?? 0),
    ];

    if ($data['nama_tingkatan'] === '') $errors[] = 'Nama tingkatan wajib diisi.';
    if ($data['min_qty'] < 1) $errors[] = 'Jumlah bibit minimum harus minimal 1.';
    if ($data['max_qty'] !== null && $data['max_qty'] < $data['min_qty']) $errors[] = 'Jumlah bibit maksimum tidak boleh lebih kecil dari minimum.';
    if (!array_key_exists($data['tipe_hitung'], FLEET_CALC_TYPES)) $errors[] = 'Tipe perhitungan tidak valid.';
    if (in_array($data['tipe_hitung'], ['per_bibit', 'per_km', 'flat'], true) && $data['tarif_satuan'] <= 0) {
        $errors[] = 'Tarif satuan wajib lebih dari 0 untuk tipe perhitungan ini.';
    }
    if ($data['max_radius_km'] !== null && $data['max_radius_km'] <= 0) $errors[] = 'Radius maksimal harus lebih dari 0 km atau dikosongkan.';
    if ($data['tipe_hitung'] === 'kontak_admin') {
        $data['tarif_satuan'] = 0;
        $data['tarif_minimum'] = 0;
        $data['max_radius_km'] = null;
        $data['tarif_lebih_per_km'] = 0;
    }
    return [$data, $errors];
}

/**
 * Cek tumpang tindih rentang jumlah bibit dengan skema AKTIF lain.
 */
function findOverlappingFleetScheme(PDO $db, int $minQty, ?int $maxQty, int $excludeId = 0): ?string {
    $stmt = $db->prepare("
        SELECT label AS nama_tingkatan, min_qty, max_qty FROM tarif_ongkir
        WHERE jenis_tarif = 'armada' AND status_aktif = 1 AND id <> :id
          AND min_qty <= :new_max
          AND (max_qty IS NULL OR max_qty >= :new_min)
        LIMIT 1
    ");
    $stmt->execute([':id' => $excludeId, ':new_max' => $maxQty ?? 2147483647, ':new_min' => $minQty]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ? "{$row['nama_tingkatan']} ({$row['min_qty']} - " . ($row['max_qty'] ?? '∞') . " bibit)" : null;
}

// Handle Form Submissions (POST)
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && $db) {
    $action = $_POST['action'] ?? '';

    // 1. Simpan Pengaturan Lokasi Asal & Batas Jarak (Syarat A)
    if ($action === 'save_shipping_settings') {
        $originAddress = trim($_POST['origin_address'] ?? '');
        $originLat = trim($_POST['origin_lat'] ?? '-8.5833');
        $originLng = trim($_POST['origin_lng'] ?? '116.5333');
        $maxDistance = floatval($_POST['max_distance_km'] ?? 50);
        $outOfRangeAction = trim($_POST['out_of_range_action'] ?? 'contact_admin');
        $outOfRangeRate = intval($_POST['out_of_range_rate'] ?? 0);
        $googleApiKey = trim($_POST['google_maps_api_key'] ?? '');

        try {
            $settingsToSave = [
                'shipping_origin_address' => $originAddress,
                'shipping_origin_lat' => $originLat,
                'shipping_origin_lng' => $originLng,
                'shipping_max_distance_km' => (string)$maxDistance,
                'shipping_out_of_range_action' => $outOfRangeAction,
                'shipping_out_of_range_rate' => (string)$outOfRangeRate,
                'shipping_google_maps_api_key' => $googleApiKey
            ];

            foreach ($settingsToSave as $k => $v) {
                $stmt = $db->prepare("
                    INSERT INTO pengaturan (setting_key, setting_value, updated_at) 
                    VALUES (:k, :v, NOW()) 
                    ON DUPLICATE KEY UPDATE setting_value = :v_up, updated_at = NOW()
                ");
                $stmt->execute([':k' => $k, ':v' => $v, ':v_up' => $v]);
            }

            $message = 'Pengaturan lokasi asal pengiriman dan jangkauan jarak berhasil disimpan.';
            $messageType = 'success';
        } catch (PDOException $e) {
            $message = 'Gagal menyimpan pengaturan: ' . $e->getMessage();
            $messageType = 'danger';
        }
    }

    // 2. Tambah Rentang Tarif Pengiriman Baru (Syarat A)
    if ($action === 'add_shipping_rate') {
        $label = trim($_POST['label'] ?? '');
        $minKm = floatval($_POST['min_km'] ?? 0);
        $maxKm = floatval($_POST['max_km'] ?? 0);
        $cost = intval($_POST['cost'] ?? 0);
        $isContactAdmin = isset($_POST['is_contact_admin']) ? 1 : 0;
        $sortOrder = intval($_POST['sort_order'] ?? 0);

        if (empty($label)) {
            $label = ($minKm == 0 ? "0" : "Lebih dari {$minKm}") . " – {$maxKm} km";
        }

        try {
            $stmt = $db->prepare("
                INSERT INTO tarif_ongkir (jenis_tarif, min_km, max_km, cost, label, is_contact_admin, tipe_hitung, status_aktif, sort_order)
                VALUES ('jarak', :min_km, :max_km, :cost, :label, :is_contact, :tipe_hitung, 1, :sort_order)
            ");
            $stmt->execute([
                ':min_km' => $minKm,
                ':max_km' => $maxKm,
                ':cost' => $cost,
                ':label' => $label,
                ':is_contact' => $isContactAdmin,
                ':tipe_hitung' => $isContactAdmin ? 'kontak_admin' : 'flat',
                ':sort_order' => $sortOrder
            ]);

            $message = "Rentang tarif baru <strong>{$label}</strong> berhasil ditambahkan.";
            $messageType = 'success';
        } catch (PDOException $e) {
            $message = 'Gagal menambah tarif: ' . $e->getMessage();
            $messageType = 'danger';
        }
    }

    // 3. Edit Rentang Tarif Pengiriman
    if ($action === 'edit_shipping_rate') {
        $rateId = intval($_POST['rate_id'] ?? 0);
        $label = trim($_POST['label'] ?? '');
        $minKm = floatval($_POST['min_km'] ?? 0);
        $maxKm = floatval($_POST['max_km'] ?? 0);
        $cost = intval($_POST['cost'] ?? 0);
        $isContactAdmin = isset($_POST['is_contact_admin']) ? 1 : 0;
        $sortOrder = intval($_POST['sort_order'] ?? 0);

        if ($rateId > 0) {
            try {
                $stmt = $db->prepare("
                    UPDATE tarif_ongkir 
                    SET min_km = :min_km, 
                        max_km = :max_km, 
                        cost = :cost, 
                        label = :label, 
                        is_contact_admin = :is_contact,
                        tipe_hitung = :tipe_hitung,
                        sort_order = :sort_order,
                        updated_at = NOW()
                    WHERE id = :id AND jenis_tarif = 'jarak'
                ");
                $stmt->execute([
                    ':min_km' => $minKm,
                    ':max_km' => $maxKm,
                    ':cost' => $cost,
                    ':label' => $label,
                    ':is_contact' => $isContactAdmin,
                    ':tipe_hitung' => $isContactAdmin ? 'kontak_admin' : 'flat',
                    ':sort_order' => $sortOrder,
                    ':id' => $rateId
                ]);

                $message = "Pembaruan tarif <strong>{$label}</strong> berhasil disimpan.";
                $messageType = 'success';
            } catch (PDOException $e) {
                $message = 'Gagal memperbarui tarif: ' . $e->getMessage();
                $messageType = 'danger';
            }
        }
    }

    // 5. Tambah / Ubah Skema Armada (Jumlah Bibit x Jarak)
    if ($action === 'save_fleet_scheme') {
        $schemeId = intval($_POST['scheme_id'] ?? 0);
        [$data, $errors] = validateFleetSchemeInput($_POST);

        if (empty($errors) && $data['status_aktif'] === 1) {
            try {
                $overlap = findOverlappingFleetScheme($db, $data['min_qty'], $data['max_qty'], $schemeId);
                if ($overlap) $errors[] = "Rentang jumlah bibit bertumpang tindih dengan skema aktif: {$overlap}.";
            } catch (PDOException $e) {
                $errors[] = 'Tabel skema armada belum tersedia. Jalankan migrasi database terlebih dahulu.';
            }
        }

        if (!empty($errors)) {
            $message = implode('<br>', array_map('htmlspecialchars', $errors));
            $messageType = 'danger';
        } else {
            try {
                $params = [];
                foreach ($data as $k => $v) $params[":{$k}"] = $v;
                if ($schemeId > 0) {
                    $params[':id'] = $schemeId;
                    $params[':is_contact'] = ($data['tipe_hitung'] === 'kontak_admin') ? 1 : 0;
                    $db->prepare("
                        UPDATE tarif_ongkir SET
                            label = :nama_tingkatan, armada = :armada, min_qty = :min_qty, max_qty = :max_qty,
                            tipe_hitung = :tipe_hitung, cost = :tarif_satuan, tarif_minimum = :tarif_minimum,
                            max_radius_km = :max_radius_km, tarif_lebih_per_km = :tarif_lebih_per_km, keterangan = :keterangan,
                            is_contact_admin = :is_contact, status_aktif = :status_aktif, sort_order = :sort_order,
                            updated_at = NOW()
                        WHERE id = :id AND jenis_tarif = 'armada'
                    ")->execute($params);
                    $message = 'Skema armada <strong>' . htmlspecialchars($data['nama_tingkatan']) . '</strong> berhasil diperbarui.';
                } else {
                    $params[':is_contact'] = ($data['tipe_hitung'] === 'kontak_admin') ? 1 : 0;
                    $db->prepare("
                        INSERT INTO tarif_ongkir
                            (jenis_tarif, label, armada, min_qty, max_qty, tipe_hitung, cost, tarif_minimum,
                             max_radius_km, tarif_lebih_per_km, keterangan, is_contact_admin, status_aktif, sort_order)
                        VALUES
                            ('armada', :nama_tingkatan, :armada, :min_qty, :max_qty, :tipe_hitung, :tarif_satuan, :tarif_minimum,
                             :max_radius_km, :tarif_lebih_per_km, :keterangan, :is_contact, :status_aktif, :sort_order)
                    ")->execute($params);
                    $message = 'Skema armada <strong>' . htmlspecialchars($data['nama_tingkatan']) . '</strong> berhasil ditambahkan.';
                }
                $messageType = 'success';
            } catch (PDOException $e) {
                $message = 'Gagal menyimpan skema armada: ' . htmlspecialchars($e->getMessage());
                $messageType = 'danger';
            }
        }
    }

    // 6. Aktif / Nonaktifkan Skema Armada
    if ($action === 'toggle_fleet_scheme') {
        $schemeId = intval($_POST['scheme_id'] ?? 0);
        try {
            $stmt = $db->prepare("SELECT id, label AS nama_tingkatan, min_qty, max_qty, status_aktif FROM tarif_ongkir WHERE id = :id AND jenis_tarif = 'armada'");
            $stmt->execute([':id' => $schemeId]);
            if ($s = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $newStatus = $s['status_aktif'] ? 0 : 1;
                $overlap = $newStatus ? findOverlappingFleetScheme($db, (int) $s['min_qty'], $s['max_qty'] === null ? null : (int) $s['max_qty'], $schemeId) : null;
                if ($overlap) {
                    $message = 'Tidak dapat mengaktifkan: rentang bertumpang tindih dengan ' . htmlspecialchars($overlap) . '.';
                    $messageType = 'danger';
                } else {
                    $db->prepare("UPDATE tarif_ongkir SET status_aktif = :s WHERE id = :id AND jenis_tarif = 'armada'")->execute([':s' => $newStatus, ':id' => $schemeId]);
                    $message = 'Status skema <strong>' . htmlspecialchars($s['nama_tingkatan']) . '</strong> diubah menjadi ' . ($newStatus ? 'Aktif' : 'Nonaktif') . '.';
                    $messageType = 'success';
                }
            }
        } catch (PDOException $e) {
            $message = 'Gagal mengubah status skema: ' . htmlspecialchars($e->getMessage());
            $messageType = 'danger';
        }
    }

    // 7. Hapus Skema Armada
    if ($action === 'delete_fleet_scheme') {
        $schemeId = intval($_POST['scheme_id'] ?? 0);
        try {
            $db->prepare("DELETE FROM tarif_ongkir WHERE id = :id AND jenis_tarif = 'armada'")->execute([':id' => $schemeId]);
            $message = 'Skema armada berhasil dihapus.';
            $messageType = 'success';
        } catch (PDOException $e) {
            $message = 'Gagal menghapus skema: ' . htmlspecialchars($e->getMessage());
            $messageType = 'danger';
        }
    }

    // 4. Hapus Rentang Tarif Pengiriman
    if ($action === 'delete_shipping_rate') {
        $rateId = intval($_POST['rate_id'] ?? 0);
        if ($rateId > 0) {
            try {
                $stmt = $db->prepare("DELETE FROM tarif_ongkir WHERE id = :id AND jenis_tarif = 'jarak'");
                $stmt->execute([':id' => $rateId]);
                $message = 'Rentang tarif pengiriman berhasil dihapus.';
                $messageType = 'success';
            } catch (PDOException $e) {
                $message = 'Gagal menghapus tarif: ' . $e->getMessage();
                $messageType = 'danger';
            }
        }
    }
}

// Ambil Semua Pengaturan Saat Ini
$currentSettings = [
    'shipping_origin_address' => 'Dames Damai, Suralaga, Kabupaten Lombok Timur, Nusa Tenggara Barat',
    'shipping_origin_lat' => '-8.5833000',
    'shipping_origin_lng' => '116.5333000',
    'shipping_max_distance_km' => '50',
    'shipping_out_of_range_action' => 'contact_admin',
    'shipping_out_of_range_rate' => '0',
    'shipping_google_maps_api_key' => ''
];

$rates = [];
if ($db) {
    try {
        $stmtS = $db->query("SELECT setting_key, setting_value FROM pengaturan WHERE setting_key LIKE 'shipping_%'");
        while ($row = $stmtS->fetch(PDO::FETCH_ASSOC)) {
            $currentSettings[$row['setting_key']] = $row['setting_value'];
        }

        $stmtR = $db->query("SELECT * FROM tarif_ongkir WHERE jenis_tarif = 'jarak' ORDER BY sort_order ASC, min_km ASC");
        $rates = $stmtR->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        $message = 'Gagal memuat data pengaturan: ' . $e->getMessage();
        $messageType = 'danger';
    }
}

// Skema armada (jumlah bibit x jarak)
$fleetSchemes = [];
$fleetTableReady = true;
if ($db) {
    try {
        $fleetSchemes = $db->query("
            SELECT id, label AS nama_tingkatan, armada, min_qty, max_qty,
                   tipe_hitung, cost AS tarif_satuan, tarif_minimum,
                   max_radius_km, tarif_lebih_per_km, keterangan, status_aktif, sort_order
            FROM tarif_ongkir
            WHERE jenis_tarif = 'armada'
            ORDER BY sort_order ASC, min_qty ASC
        ")->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        $fleetTableReady = false;
    }
}

// Deteksi celah rentang jumlah bibit yang tidak tercakup skema aktif
$activeSchemes = array_values(array_filter($fleetSchemes, fn($s) => (int) $s['status_aktif'] === 1));
usort($activeSchemes, fn($a, $b) => $a['min_qty'] <=> $b['min_qty']);
$qtyGaps = [];
$cursor = 1;
foreach ($activeSchemes as $s) {
    if ($cursor === null) break;
    if ((int) $s['min_qty'] > $cursor) $qtyGaps[] = $cursor . ' - ' . ((int) $s['min_qty'] - 1);
    $cursor = ($s['max_qty'] === null) ? null : max($cursor, (int) $s['max_qty'] + 1);
}
if ($cursor !== null) $qtyGaps[] = $cursor . ' - ∞';

// Matriks simulasi tarif (dihitung dengan rumus yang SAMA dengan checkout)
$matrixQty = [10, 50, 100, 101, 200, 300, 301, 500, 1000, 1001];
$matrixKm  = [3, 5, 10, 15, 20, 30];
$maxDistanceSetting = floatval($currentSettings['shipping_max_distance_km'] ?: 50);
$matchScheme = function (int $q) use ($activeSchemes) {
    foreach ($activeSchemes as $s) {
        if ($q >= (int) $s['min_qty'] && ($s['max_qty'] === null || $q <= (int) $s['max_qty'])) return $s;
    }
    return null;
};

require_once __DIR__ . '/components/header.php';
require_once __DIR__ . '/components/sidebar.php';
?>

<div class="main-wrapper">
    <?php require_once __DIR__ . '/components/navbar.php'; ?>

    <div class="content-area">
        <?php if (!empty($message)): ?>
            <div class="alert alert-<?= $messageType ?> alert-dismissible fade show mb-4 d-flex align-items-center gap-2" role="alert">
                <i class="fas fa-<?= $messageType === 'success' ? 'check-circle' : 'exclamation-circle' ?> fs-5"></i>
                <div><?= $message ?></div>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <!-- Page Header -->
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
            <div>
                <h4 class="fw-bold mb-1" style="color: var(--bb-dark);">
                    <i class="fas fa-truck-ramp-box text-success me-2"></i> Manajemen Ongkos Kirim (Jumlah Bibit × Jarak)
                </h4>
                <p class="text-muted small mb-0">Atur skema armada bertingkat berdasarkan kuantitas bibit, tarif per kilometer atau per bibit, serta lokasi asal kebun.</p>
            </div>
            <div class="d-flex gap-2">
                <button type="button" class="btn btn-success btn-sm fw-bold shadow-sm" onclick="openAddFleetSchemeModal()">
                    <i class="fas fa-plus me-1"></i> Tambah Skema Armada Baru
                </button>
            </div>
        </div>

        <!-- 1. KARTU UTAMA: Skema Tarif Armada Berdasarkan Jumlah Bibit (Multi-Parameter) -->
        <div class="card-custom p-4 mb-4">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 pb-2 border-bottom">
                <div>
                    <h5 class="fw-bold text-dark mb-0">
                        <i class="fas fa-seedling text-success me-2"></i> Skema Tarif Armada Berdasarkan Jumlah Bibit
                    </h5>
                    <small class="text-muted">Kombinasi kapasitas armada bibit dan jarak tempuh perjalanan untuk menghitung ongkir akurat.</small>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <span class="badge bg-success-subtle text-success border border-success px-3 py-2">
                        <i class="fas fa-check-double me-1"></i> Sistem Utama Aktif
                    </span>
                    <button type="button" class="btn btn-success btn-sm fw-bold" onclick="openAddFleetSchemeModal()">
                        <i class="fas fa-plus me-1"></i> Tambah Skema
                    </button>
                </div>
            </div>

            <?php if (!empty($qtyGaps)): ?>
                <div class="alert alert-warning border border-warning shadow-sm small py-2 px-3 mb-3 d-flex align-items-center gap-2">
                    <i class="fas fa-exclamation-triangle text-warning fs-5"></i>
                    <div>
                        <strong>Pemberitahuan Celah Rentang:</strong> Ada jumlah pemesanan bibit yang belum tercakup skema aktif:
                        <span class="badge bg-dark font-monospace"><?= implode(', ', $qtyGaps) ?> bibit</span>.
                        Silakan tambahkan skema armada untuk rentang ini agar ongkir dapat dihitung otomatis.
                    </div>
                </div>
            <?php endif; ?>

            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light small">
                        <tr>
                            <th style="width: 50px;">No</th>
                            <th>Tingkatan & Armada</th>
                            <th>Rentang Bibit</th>
                            <th>Model Perhitungan</th>
                            <th>Tarif Satuan</th>
                            <th>Aturan Jarak & Minimum</th>
                            <th>Status</th>
                            <th class="text-center" style="width: 140px;">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($fleetSchemes)): ?>
                            <tr>
                                <td colspan="8" class="text-center py-4 text-muted">
                                    <i class="fas fa-truck-loading fs-3 d-block mb-2 text-secondary"></i>
                                    Belum ada skema armada. Klik tombol <strong>Tambah Skema Armada Baru</strong> di atas untuk membuat.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php $no = 1; foreach ($fleetSchemes as $s): ?>
                                <?php 
                                    $isAktif = (int)$s['status_aktif'] === 1;
                                    $tipe = $s['tipe_hitung'];
                                ?>
                                <tr class="<?= !$isAktif ? 'opacity-75 bg-light' : '' ?>">
                                    <td><span class="badge bg-light text-secondary border"><?= $no++ ?></span></td>
                                    <td>
                                        <strong class="text-dark d-block"><?= htmlspecialchars($s['nama_tingkatan']) ?></strong>
                                        <small class="text-muted"><i class="fas fa-truck-pickup me-1"></i><?= htmlspecialchars($s['armada'] ?: 'Umum') ?></small>
                                    </td>
                                    <td>
                                        <span class="badge bg-success-subtle text-success border border-success font-monospace fs-6">
                                            <?= number_format($s['min_qty'], 0, ',', '.') ?> – <?= $s['max_qty'] !== null ? number_format($s['max_qty'], 0, ',', '.') : '∞' ?> bibit
                                        </span>
                                    </td>
                                    <td>
                                        <?php if ($tipe === 'per_bibit'): ?>
                                            <span class="badge bg-primary-subtle text-primary border border-primary small">
                                                <i class="fas fa-seedling me-1"></i> Per Bibit
                                            </span>
                                        <?php elseif ($tipe === 'per_km'): ?>
                                            <span class="badge bg-info-subtle text-info-emphasis border border-info small">
                                                <i class="fas fa-road me-1"></i> Per Kilometer
                                            </span>
                                        <?php elseif ($tipe === 'flat'): ?>
                                            <span class="badge bg-secondary-subtle text-secondary border small">
                                                <i class="fas fa-tag me-1"></i> Flat
                                            </span>
                                        <?php else: ?>
                                            <span class="badge bg-warning-subtle text-warning-emphasis border border-warning small">
                                                <i class="fas fa-phone me-1"></i> Konfirmasi WA
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($tipe === 'kontak_admin'): ?>
                                            <span class="text-muted fst-italic small">Dikonfirmasi Admin</span>
                                        <?php elseif ($tipe === 'per_bibit'): ?>
                                            <strong class="text-success">Rp <?= number_format($s['tarif_satuan'], 0, ',', '.') ?></strong> <small class="text-muted">/ bibit</small>
                                        <?php elseif ($tipe === 'per_km'): ?>
                                            <strong class="text-success">Rp <?= number_format($s['tarif_satuan'], 0, ',', '.') ?></strong> <small class="text-muted">/ km</small>
                                        <?php else: ?>
                                            <strong class="text-success">Rp <?= number_format($s['tarif_satuan'], 0, ',', '.') ?></strong>
                                        <?php endif; ?>
                                    </td>
                                    <td class="small">
                                        <?php if ($tipe === 'kontak_admin'): ?>
                                            <span class="text-muted fst-italic">Negosiasi khusus armada</span>
                                        <?php else: ?>
                                            <?php if (!empty($s['tarif_minimum'])): ?>
                                                <div><i class="fas fa-arrow-down-short-wide text-secondary me-1"></i>Min: <strong>Rp <?= number_format($s['tarif_minimum'], 0, ',', '.') ?></strong></div>
                                            <?php endif; ?>
                                            <?php if (!empty($s['max_radius_km'])): ?>
                                                <div><i class="fas fa-circle-notch text-primary me-1"></i>Max radius: <strong><?= number_format($s['max_radius_km'], 1) ?> km</strong></div>
                                                <?php if (!empty($s['tarif_lebih_per_km'])): ?>
                                                    <div class="text-muted">+Rp <?= number_format($s['tarif_lebih_per_km'], 0, ',', '.') ?>/km di luar radius</div>
                                                <?php else: ?>
                                                    <div class="text-warning-emphasis">Di luar radius: Konfirmasi Admin</div>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <span class="text-muted">Tanpa batas radius khusus</span>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($isAktif): ?>
                                            <span class="badge bg-success small"><i class="fas fa-check-circle me-1"></i> Aktif</span>
                                        <?php else: ?>
                                            <span class="badge bg-secondary small"><i class="fas fa-ban me-1"></i> Nonaktif</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center">
                                        <div class="btn-group btn-group-sm">
                                            <button type="button" class="btn btn-outline-warning" title="Ubah Skema"
                                                onclick="openEditFleetSchemeModal(<?= htmlspecialchars(json_encode($s), ENT_QUOTES, 'UTF-8') ?>)">
                                                <i class="fas fa-edit"></i>
                                            </button>
                                            <form method="POST" action="shipping.php" class="d-inline">
                                                <input type="hidden" name="action" value="toggle_fleet_scheme">
                                                <input type="hidden" name="scheme_id" value="<?= $s['id'] ?>">
                                                <button type="submit" class="btn <?= $isAktif ? 'btn-outline-secondary' : 'btn-outline-success' ?>" 
                                                    title="<?= $isAktif ? 'Nonaktifkan' : 'Aktifkan' ?>">
                                                    <i class="fas <?= $isAktif ? 'fa-eye-slash' : 'fa-eye' ?>"></i>
                                                </button>
                                            </form>
                                            <form method="POST" action="shipping.php" class="d-inline" onsubmit="return confirm('Apakah Anda yakin ingin menghapus skema armada ini?');">
                                                <input type="hidden" name="action" value="delete_fleet_scheme">
                                                <input type="hidden" name="scheme_id" value="<?= $s['id'] ?>">
                                                <button type="submit" class="btn btn-outline-danger" title="Hapus">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- 2. MATRIKS SIMULASI TARIF OTOMATIS (Bantuan Evaluasi Cepat untuk Pemilik Usaha) -->
        <div class="card-custom p-4 mb-4">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 pb-2 border-bottom">
                <div>
                    <h5 class="fw-bold text-dark mb-0">
                        <i class="fas fa-table-cells text-primary me-2"></i> Matriks Simulasi Tarif (Jumlah Bibit × Jarak)
                    </h5>
                    <small class="text-muted">Tabel perkiraan biaya ongkos kirim yang akan otomatis dikenakan kepada pembeli sesuai aturan aktif.</small>
                </div>
                <span class="badge bg-light text-muted border small">Dihitung dari Kebun Dames Damai</span>
            </div>

            <div class="table-responsive">
                <table class="table table-bordered table-sm text-center align-middle mb-0" style="font-size: 0.85rem;">
                    <thead class="table-success">
                        <tr>
                            <th class="text-start">Jumlah Bibit \ Jarak</th>
                            <?php foreach ($matrixKm as $km): ?>
                                <th><?= $km ?> km</th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($matrixQty as $qtyItem): ?>
                            <?php $sc = $matchScheme($qtyItem); ?>
                            <tr>
                                <td class="text-start fw-bold bg-light">
                                    <?= number_format($qtyItem, 0, ',', '.') ?> bibit
                                    <?php if ($sc): ?>
                                        <span class="badge bg-white text-secondary border small ms-1" style="font-size: 0.7rem;"><?= htmlspecialchars($sc['nama_tingkatan']) ?></span>
                                    <?php endif; ?>
                                </td>
                                <?php foreach ($matrixKm as $km): ?>
                                    <?php 
                                        if ($km > $maxDistanceSetting) {
                                            $valText = '<span class="badge bg-warning text-dark small">Luar Jangkauan</span>';
                                        } elseif ($sc) {
                                            $simRes = computeFleetShippingFee($sc, (float)$km, $qtyItem);
                                            if ($simRes['is_contact_admin']) {
                                                $valText = '<span class="badge bg-warning text-dark small">Konfirmasi WA</span>';
                                            } else {
                                                $valText = '<strong class="text-success">Rp ' . number_format($simRes['shipping_cost'], 0, ',', '.') . '</strong>';
                                            }
                                        } else {
                                            $simRes = computeLegacyDistanceFee($db, (float)$km);
                                            $valText = '<span class="text-muted">Rp ' . number_format($simRes['shipping_cost'], 0, ',', '.') . '</span>';
                                        }
                                    ?>
                                    <td><?= $valText ?></td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="form-text small text-muted mt-2">
                <i class="fas fa-info-circle me-1"></i> Matriks di atas dihitung dengan mesin rumus yang persis sama dengan yang berjalan di formulir pemesanan dan checkout toko.
            </div>
        </div>

        <div class="row g-4">
            <!-- Kolom Kiri: Form Pengaturan Lokasi & Google Maps -->
            <div class="col-lg-6">
                <div class="card-custom p-4 h-100">
                    <h5 class="fw-bold text-dark mb-3 pb-2 border-bottom">
                        <i class="fas fa-map-marker-alt text-danger me-2"></i> Lokasi Asal Pengiriman Toko
                    </h5>

                    <form method="POST" action="shipping.php">
                        <input type="hidden" name="action" value="save_shipping_settings">

                        <div class="mb-3">
                            <label class="form-label fw-semibold small">Alamat Lengkap Asal (Kebun Penjual) <span class="text-danger">*</span></label>
                            <textarea name="origin_address" class="form-control form-control-sm" rows="3" required placeholder="Contoh: Dames Damai, Suralaga, Lombok Timur, NTB"><?= htmlspecialchars($currentSettings['shipping_origin_address']) ?></textarea>
                            <div class="form-text small">Alamat titik awal penjemputan bibit untuk mengukur jarak rute ke alamat pembeli.</div>
                        </div>

                        <div class="row g-2 mb-3">
                            <div class="col-6">
                                <label class="form-label fw-semibold small">Latitude Asal</label>
                                <input type="text" name="origin_lat" class="form-control form-control-sm font-monospace" value="<?= htmlspecialchars($currentSettings['shipping_origin_lat']) ?>" placeholder="-8.5833">
                            </div>
                            <div class="col-6">
                                <label class="form-label fw-semibold small">Longitude Asal</label>
                                <input type="text" name="origin_lng" class="form-control form-control-sm font-monospace" value="<?= htmlspecialchars($currentSettings['shipping_origin_lng']) ?>" placeholder="116.5333">
                            </div>
                        </div>

                        <h6 class="fw-bold text-dark mt-4 mb-2 pb-1 border-bottom">
                            <i class="fas fa-compass text-primary me-2"></i> Batasan Jarak & Lokasi Luar Jangkauan
                        </h6>

                        <div class="mb-3">
                            <label class="form-label fw-semibold small">Batas Jarak Pengiriman Maksimal (KM) <span class="text-danger">*</span></label>
                            <div class="input-group input-group-sm">
                                <input type="number" step="0.1" name="max_distance_km" class="form-control" value="<?= htmlspecialchars($currentSettings['shipping_max_distance_km']) ?>" required>
                                <span class="input-group-text">Kilometer</span>
                            </div>
                            <div class="form-text small">Di atas jarak ini, sistem akan menerapkan aturan luar jangkauan di bawah.</div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-semibold small">Kebijakan Jika Melebihi Batas Jarak</label>
                            <select name="out_of_range_action" id="outOfRangeActionSelect" class="form-select form-select-sm" onchange="toggleCustomRateInput(this.value)">
                                <option value="contact_admin" <?= $currentSettings['shipping_out_of_range_action'] === 'contact_admin' ? 'selected' : '' ?>>Konfirmasi Admin (Biaya ditentukan langsung via WA)</option>
                                <option value="custom_rate" <?= $currentSettings['shipping_out_of_range_action'] === 'custom_rate' ? 'selected' : '' ?>>Gunakan Tarif Khusus Flat</option>
                            </select>
                        </div>

                        <div class="mb-3" id="customRateGroup" style="<?= $currentSettings['shipping_out_of_range_action'] === 'custom_rate' ? '' : 'display: none;' ?>">
                            <label class="form-label fw-semibold small">Biaya Tarif Khusus Luar Jangkauan</label>
                            <div class="input-group input-group-sm">
                                <span class="input-group-text">Rp</span>
                                <input type="number" name="out_of_range_rate" class="form-control" value="<?= htmlspecialchars($currentSettings['shipping_out_of_range_rate']) ?>" placeholder="Contoh: 50000">
                            </div>
                        </div>

                        <h6 class="fw-bold text-dark mt-4 mb-2 pb-1 border-bottom">
                            <i class="fab fa-google text-danger me-2"></i> Kunci Google Maps API (Distance Matrix / Routes)
                        </h6>

                        <div class="mb-3">
                            <label class="form-label fw-semibold small">Google Maps API Key <small class="text-muted">(Opsional)</small></label>
                            <div class="input-group input-group-sm">
                                <span class="input-group-text"><i class="fas fa-key text-secondary"></i></span>
                                <input type="password" name="google_maps_api_key" id="googleApiKeyInput" class="form-control" value="<?= htmlspecialchars($currentSettings['shipping_google_maps_api_key']) ?>" placeholder="AIzaSy...">
                                <button type="button" class="btn btn-outline-secondary" onclick="togglePasswordVisibility('googleApiKeyInput')">
                                    <i class="fas fa-eye" id="toggleApiEye"></i>
                                </button>
                            </div>
                            <div class="form-text small">
                                <?php if (!empty($currentSettings['shipping_google_maps_api_key'])): ?>
                                    <span class="badge bg-success-subtle text-success"><i class="fas fa-check-circle me-1"></i> Google Maps API Aktif</span>
                                <?php else: ?>
                                    <span class="badge bg-info-subtle text-info-emphasis"><i class="fas fa-info-circle me-1"></i> Mode Smart Route Engine (Tanpa API Key, Siap Digunakan)</span>
                                <?php endif; ?>
                            </div>
                        </div>

                        <button type="submit" class="btn btn-success btn-sm w-100 fw-bold mt-2">
                            <i class="fas fa-save me-1"></i> Simpan Pengaturan Lokasi & Jarak
                        </button>
                    </form>
                </div>
            </div>

            <!-- Kolom Kanan: Uji Kalkulator Jarak & Tarif Live -->
            <div class="col-lg-6">
                <div class="card-custom p-4 h-100">
                    <h5 class="fw-bold text-dark mb-3 pb-2 border-bottom">
                        <i class="fas fa-calculator text-primary me-2"></i> Uji Kalkulator Jarak & Tarif Live
                    </h5>
                    <p class="small text-muted mb-3">Ketikkan alamat tujuan pembeli dan jumlah bibit di bawah untuk menguji respon jarak dan tarif secara langsung sesuai skema armada aktif.</p>

                    <div class="row g-2 mb-3">
                        <div class="col-8">
                            <label class="form-label small text-muted mb-1">Alamat Tujuan Pembeli</label>
                            <input type="text" id="simAddress" class="form-control form-control-sm" placeholder="Contoh: Suralaga / Selong / Mataram" value="Selong, Lombok Timur">
                        </div>
                        <div class="col-4">
                            <label class="form-label small text-muted mb-1">Jumlah Bibit</label>
                            <input type="number" id="simQty" class="form-control form-control-sm" min="1" value="100">
                        </div>
                    </div>
                    <button type="button" class="btn btn-primary btn-sm w-100 mb-3" onclick="runLiveSimulation()">
                        <i class="fas fa-paper-plane me-1"></i> Hitung Ongkos Kirim Real-Time
                    </button>

                    <div id="simResult" class="p-3 bg-light rounded-3 border small" style="display: none;"></div>
                </div>
            </div>

        </div>

    </div>
</div>



<!-- Modal Tambah / Edit Skema Armada Baru (Multi-Parameter) -->
<div class="modal fade" id="modalFleetScheme" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form method="POST" action="shipping.php" class="modal-content border-0 shadow">
            <input type="hidden" name="action" value="save_fleet_scheme">
            <input type="hidden" name="scheme_id" id="fleetSchemeId" value="0">

            <div class="modal-header bg-success text-white py-3">
                <h5 class="modal-title fw-bold" id="fleetModalTitle">
                    <i class="fas fa-truck-ramp-box me-2"></i> Tambah Skema Armada & Kuantitas Bibit
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label fw-semibold small">Nama Tingkatan <span class="text-danger">*</span></label>
                        <input type="text" name="nama_tingkatan" id="fleetNama" class="form-control" placeholder="Contoh: Muatan Sedang" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold small">Jenis Kendaraan / Armada</label>
                        <input type="text" name="armada" id="fleetArmada" class="form-control" placeholder="Contoh: Pick-up Kecil / Motor / L300">
                    </div>

                    <div class="col-md-6">
                        <label class="form-label fw-semibold small">Minimal Jumlah Bibit (Inklusif) <span class="text-danger">*</span></label>
                        <input type="number" name="min_qty" id="fleetMinQty" class="form-control" min="1" required placeholder="1">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold small">Maksimal Jumlah Bibit (Inklusif)</label>
                        <input type="number" name="max_qty" id="fleetMaxQty" class="form-control" min="1" placeholder="Kosongkan jika tak terbatas (∞)">
                        <div class="form-text small">Kosongkan jika tidak ada batas atas (misal > 1.000 bibit).</div>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label fw-semibold small">Model Perhitungan <span class="text-danger">*</span></label>
                        <select name="tipe_hitung" id="fleetTipeHitung" class="form-select" onchange="toggleFleetSchemeFields(this.value)" required>
                            <option value="per_km">Per Kilometer (Jarak km × Tarif per KM)</option>
                            <option value="per_bibit">Per Bibit (Jumlah bibit × Tarif per Bibit)</option>
                            <option value="flat">Flat (Tarif tetap)</option>
                            <option value="kontak_admin">Konfirmasi Admin (Biaya manual via WhatsApp)</option>
                        </select>
                    </div>

                    <div class="col-md-6" id="fleetTarifSatuanGroup">
                        <label class="form-label fw-semibold small" id="fleetTarifSatuanLabel">Tarif Satuan (Rp) <span class="text-danger">*</span></label>
                        <div class="input-group">
                            <span class="input-group-text">Rp</span>
                            <input type="number" name="tarif_satuan" id="fleetTarifSatuan" class="form-control" placeholder="5000">
                        </div>
                    </div>

                    <div class="col-md-6" id="fleetTarifMinimumGroup">
                        <label class="form-label fw-semibold small">Tarif Dasar Minimum (Rp)</label>
                        <div class="input-group">
                            <span class="input-group-text">Rp</span>
                            <input type="number" name="tarif_minimum" id="fleetTarifMinimum" class="form-control" placeholder="0">
                        </div>
                        <div class="form-text small">Lantai harga terendah (misal sewa pick-up min. Rp 50.000).</div>
                    </div>

                    <div class="col-md-6" id="fleetMaxRadiusGroup">
                        <label class="form-label fw-semibold small">Batas Radius Maksimal (KM)</label>
                        <div class="input-group">
                            <input type="number" step="0.1" name="max_radius_km" id="fleetMaxRadius" class="form-control" placeholder="Kosongkan jika tanpa batas">
                            <span class="input-group-text">KM</span>
                        </div>
                        <div class="form-text small">Misal: 10 km untuk kurir motor.</div>
                    </div>

                    <div class="col-md-6" id="fleetTarifLebihGroup">
                        <label class="form-label fw-semibold small">Tarif Tambahan di Luar Radius (Rp / KM)</label>
                        <div class="input-group">
                            <span class="input-group-text">Rp</span>
                            <input type="number" name="tarif_lebih_per_km" id="fleetTarifLebih" class="form-control" placeholder="0">
                            <span class="input-group-text">/ km</span>
                        </div>
                        <div class="form-text small">Jika 0, jarak melebihi radius akan dialihkan ke konfirmasi admin.</div>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label fw-semibold small">Urutan Prioritas</label>
                        <input type="number" name="sort_order" id="fleetSortOrder" class="form-control" value="0">
                    </div>

                    <div class="col-12">
                        <label class="form-label fw-semibold small">Keterangan / Catatan Internal</label>
                        <input type="text" name="keterangan" id="fleetKeterangan" class="form-control" placeholder="Contoh: Menggunakan kurir motor untuk order retail lokal">
                    </div>

                    <div class="col-12">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" name="status_aktif" value="1" id="fleetStatusAktif" checked>
                            <label class="form-check-label fw-semibold small" for="fleetStatusAktif">Skema Aktif Digunakan</label>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer bg-light">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-success btn-sm fw-bold">
                    <i class="fas fa-save me-1"></i> Simpan Skema Armada
                </button>
            </div>
        </form>
    </div>
</div>

<script>
function toggleCustomRateInput(val) {
    const group = document.getElementById('customRateGroup');
    if (group) group.style.display = (val === 'custom_rate') ? 'block' : 'none';
}

function togglePasswordVisibility(inputId) {
    const input = document.getElementById(inputId);
    const eye = document.getElementById('toggleApiEye');
    if (!input) return;
    if (input.type === 'password') {
        input.type = 'text';
        if (eye) eye.className = 'fas fa-eye-slash';
    } else {
        input.type = 'password';
        if (eye) eye.className = 'fas fa-eye';
    }
}



function toggleFleetSchemeFields(type) {
    const satuanGroup = document.getElementById('fleetTarifSatuanGroup');
    const satuanInput = document.getElementById('fleetTarifSatuan');
    const satuanLabel = document.getElementById('fleetTarifSatuanLabel');
    const minGroup = document.getElementById('fleetTarifMinimumGroup');
    const radiusGroup = document.getElementById('fleetMaxRadiusGroup');
    const lebihGroup = document.getElementById('fleetTarifLebihGroup');

    if (type === 'kontak_admin') {
        satuanGroup.style.display = 'none';
        satuanInput.required = false;
        minGroup.style.display = 'none';
        radiusGroup.style.display = 'none';
        lebihGroup.style.display = 'none';
    } else {
        satuanGroup.style.display = 'block';
        satuanInput.required = true;
        minGroup.style.display = 'block';
        radiusGroup.style.display = 'block';
        lebihGroup.style.display = 'block';

        if (type === 'per_bibit') {
            satuanLabel.innerHTML = 'Tarif Per Bibit (Rp) <span class="text-danger">*</span>';
        } else if (type === 'per_km') {
            satuanLabel.innerHTML = 'Tarif Per Kilometer (Rp) <span class="text-danger">*</span>';
        } else {
            satuanLabel.innerHTML = 'Tarif Flat (Rp) <span class="text-danger">*</span>';
        }
    }
}

function openAddFleetSchemeModal() {
    document.getElementById('fleetSchemeId').value = '0';
    document.getElementById('fleetModalTitle').innerHTML = '<i class="fas fa-plus-circle me-2"></i> Tambah Skema Armada & Kuantitas Bibit';
    document.getElementById('fleetNama').value = '';
    document.getElementById('fleetArmada').value = '';
    document.getElementById('fleetMinQty').value = '1';
    document.getElementById('fleetMaxQty').value = '';
    document.getElementById('fleetTipeHitung').value = 'per_km';
    document.getElementById('fleetTarifSatuan').value = '5000';
    document.getElementById('fleetTarifMinimum').value = '0';
    document.getElementById('fleetMaxRadius').value = '';
    document.getElementById('fleetTarifLebih').value = '0';
    document.getElementById('fleetSortOrder').value = '0';
    document.getElementById('fleetKeterangan').value = '';
    document.getElementById('fleetStatusAktif').checked = true;

    toggleFleetSchemeFields('per_km');
    const modal = new bootstrap.Modal(document.getElementById('modalFleetScheme'));
    modal.show();
}

function openEditFleetSchemeModal(s) {
    document.getElementById('fleetSchemeId').value = s.id;
    document.getElementById('fleetModalTitle').innerHTML = '<i class="fas fa-edit me-2"></i> Ubah Skema Armada: ' + (s.nama_tingkatan || '');
    document.getElementById('fleetNama').value = s.nama_tingkatan || '';
    document.getElementById('fleetArmada').value = s.armada || '';
    document.getElementById('fleetMinQty').value = s.min_qty || '1';
    document.getElementById('fleetMaxQty').value = s.max_qty !== null ? s.max_qty : '';
    document.getElementById('fleetTipeHitung').value = s.tipe_hitung || 'per_km';
    document.getElementById('fleetTarifSatuan').value = s.tarif_satuan || '0';
    document.getElementById('fleetTarifMinimum').value = s.tarif_minimum || '0';
    document.getElementById('fleetMaxRadius').value = s.max_radius_km !== null ? s.max_radius_km : '';
    document.getElementById('fleetTarifLebih').value = s.tarif_lebih_per_km || '0';
    document.getElementById('fleetSortOrder').value = s.sort_order || '0';
    document.getElementById('fleetKeterangan').value = s.keterangan || '';
    document.getElementById('fleetStatusAktif').checked = (parseInt(s.status_aktif) === 1);

    toggleFleetSchemeFields(s.tipe_hitung || 'per_km');
    const modal = new bootstrap.Modal(document.getElementById('modalFleetScheme'));
    modal.show();
}

async function runLiveSimulation() {
    const addr = document.getElementById('simAddress').value.trim();
    const qty = parseInt(document.getElementById('simQty')?.value || '100', 10) || 100;
    const resBox = document.getElementById('simResult');
    if (!addr) {
        alert('Masukkan alamat untuk disimulasikan.');
        return;
    }

    resBox.style.display = 'block';
    resBox.innerHTML = '<div class="text-center py-2"><i class="fas fa-spinner fa-spin me-1"></i> Menghitung jarak rute ke ' + addr + ' (' + qty + ' bibit)...</div>';

    try {
        const res = await fetch(`../api/shipping_cost.php?address=${encodeURIComponent(addr)}&qty=${encodeURIComponent(qty)}`);
        const d = await res.json();

        if (d.success) {
            resBox.innerHTML = `
                <div class="d-flex justify-content-between align-items-center mb-1">
                    <strong class="text-dark"><i class="fas fa-check-circle text-success me-1"></i> Hasil Perhitungan Multi-Parameter:</strong>
                    <span class="badge ${d.is_contact_admin ? 'bg-warning text-dark' : 'bg-success'}">${d.tier_label}</span>
                </div>
                <div class="text-muted mb-1">Tujuan: <strong>${d.destination}</strong> | Jumlah: <strong>${qty} bibit</strong></div>
                <div class="row g-2 my-2">
                    <div class="col-6">
                        <div class="p-2 bg-white rounded border">
                            <small class="text-muted d-block">Jarak Tempuh:</small>
                            <span class="fs-6 fw-bold text-primary font-monospace">${d.formatted_distance}</span>
                            <small class="text-muted d-block">Est. ${d.duration}</small>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="p-2 bg-white rounded border">
                            <small class="text-muted d-block">Biaya Ongkir:</small>
                            <span class="fs-6 fw-bold text-success">${d.formatted_cost}</span>
                            <small class="text-muted d-block">${d.is_contact_admin ? 'Manual WA' : 'Otomatis'}</small>
                        </div>
                    </div>
                </div>
                ${d.formula ? `<div class="p-2 bg-success-subtle text-success border border-success rounded small mb-2"><i class="fas fa-calculator me-1"></i> Rumus: <strong>${d.formula}</strong></div>` : ''}
                <div class="small text-muted" style="font-size: 11px;">
                    <i class="fas fa-server me-1"></i> Mesin Rute: <strong>${d.provider}</strong>
                </div>
            `;
        } else {
            resBox.innerHTML = `<div class="text-danger"><i class="fas fa-exclamation-triangle me-1"></i> ${d.message}</div>`;
        }
    } catch (err) {
        resBox.innerHTML = `<div class="text-danger">Terjadi kesalahan koneksi simulasi.</div>`;
    }
}
</script>

<?php require_once __DIR__ . '/components/footer.php'; ?>
