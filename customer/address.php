<?php
/**
 * Customer Shipping Address Management (Manajemen Alamat Pengiriman Customer)
 * Sistem Pengisian Alamat Bertingkat ala Shopee (Provinsi -> Kab/Kota -> Kecamatan -> Desa/Kelurahan -> Kode Pos)
 * Terintegrasi dengan Master Data Wilayah Indonesia Resmi & Peta Interaktif Google Maps
 */

require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/shipping_helper.php';

$pageTitle = 'Alamat & Ongkos Kirim';
$currentPage = 'address';
$activeTab = ($_GET['tab'] ?? '') === 'ongkir' ? 'ongkir' : 'address';

$message = '';
$messageType = '';

// Ambil Google Maps API Key dari tabel pengaturan
$googleApiKey = '';
if ($db) {
    try {
        $stmtG = $db->prepare("SELECT setting_value FROM pengaturan WHERE setting_key = 'shipping_google_maps_api_key' LIMIT 1");
        $stmtG->execute();
        $googleApiKey = trim($stmtG->fetchColumn() ?: '');
    } catch (Exception $e) {}
}

// ==========================================================
// 1. Handle Form Submissions (Simpan / Hapus / Set Default)
// ==========================================================
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && $db) {
    $action = $_POST['action'] ?? '';

    if ($action === 'save_address') {
        $addressId          = intval($_POST['address_id'] ?? 0);
        $namaPenerima       = trim($_POST['nama_penerima'] ?? '');
        $nomorWhatsapp      = trim($_POST['nomor_whatsapp'] ?? '');
        $provinceId         = trim($_POST['province_id'] ?? '');
        $regencyId          = trim($_POST['regency_id'] ?? '');
        $districtId         = trim($_POST['district_id'] ?? '');
        $villageId          = trim($_POST['village_id'] ?? '');
        $kodePos            = trim($_POST['kode_pos'] ?? '');
        $alamatLengkap      = trim($_POST['alamat_lengkap'] ?? '');
        $patokanLokasi      = trim($_POST['patokan_lokasi'] ?? '');
        $keteranganTambahan = trim($_POST['keterangan_tambahan'] ?? '');
        $latitude           = !empty($_POST['latitude']) ? floatval($_POST['latitude']) : null;
        $longitude          = !empty($_POST['longitude']) ? floatval($_POST['longitude']) : null;
        $isDefault          = isset($_POST['is_default']) ? 1 : 0;

        // Normalisasi nomor WhatsApp format Indonesia (08xxx / 628xxx)
        $cleanPhone = preg_replace('/[^0-9]/', '', $nomorWhatsapp);
        if (str_starts_with($cleanPhone, '62')) {
            $cleanPhone = '0' . substr($cleanPhone, 2);
        }

        // ======================================================
        // Validasi Alamat Sesuai Syarat 5:
        // ======================================================
        $errors = [];

        if (empty($namaPenerima)) {
            $errors[] = 'Nama penerima tidak boleh kosong.';
        }

        if (empty($cleanPhone) || !preg_match('/^08[1-9][0-9]{7,11}$/', $cleanPhone)) {
            $errors[] = 'Nomor WhatsApp tidak valid. Masukkan nomor HP/WhatsApp Indonesia yang benar (Contoh: 081234567890).';
        }

        if (empty($provinceId) || empty($regencyId) || empty($districtId) || empty($villageId)) {
            $errors[] = 'Seluruh jenjang wilayah (Provinsi, Kabupaten/Kota, Kecamatan, dan Desa/Kelurahan) wajib dipilih secara berurutan.';
        }

        if (empty($alamatLengkap)) {
            $errors[] = 'Alamat lengkap (nama jalan, nomor rumah, RT/RW, atau dusun) tidak boleh kosong.';
        }

        // Validasi integritas hierarki wilayah dari database resmi
        $provName = '';
        $regName  = '';
        $distName = '';
        $villName = '';

        if (empty($errors)) {
            try {
                // Validasi seluruh jenjang dari tabel tunggal `wilayah`
                $stmtP = $db->prepare("SELECT nama FROM wilayah WHERE kode = :id AND tingkat = 1 LIMIT 1");
                $stmtP->execute([':id' => $provinceId]);
                $provName = $stmtP->fetchColumn();

                $stmtR = $db->prepare("SELECT nama FROM wilayah WHERE kode = :id AND parent_kode = :pid AND tingkat = 2 LIMIT 1");
                $stmtR->execute([':id' => $regencyId, ':pid' => $provinceId]);
                $regName = $stmtR->fetchColumn();

                $stmtD = $db->prepare("SELECT nama FROM wilayah WHERE kode = :id AND parent_kode = :rid AND tingkat = 3 LIMIT 1");
                $stmtD->execute([':id' => $districtId, ':rid' => $regencyId]);
                $distName = $stmtD->fetchColumn();

                $stmtV = $db->prepare("SELECT nama AS name, kode_pos AS postal_code FROM wilayah WHERE kode = :id AND parent_kode = :did AND tingkat = 4 LIMIT 1");
                $stmtV->execute([':id' => $villageId, ':did' => $districtId]);
                $villRow = $stmtV->fetch(PDO::FETCH_ASSOC);
                if ($villRow) {
                    $villName = $villRow['name'];
                    if (empty($kodePos) && !empty($villRow['postal_code'])) {
                        $kodePos = $villRow['postal_code'];
                    }
                }

                if (!$provName || !$regName || !$distName || !$villName) {
                    $errors[] = 'Hierarki wilayah tidak sesuai. Pastikan Kabupaten, Kecamatan, dan Desa berada dalam wilayah yang benar.';
                }
            } catch (Exception $e) {
                $errors[] = 'Gagal memverifikasi wilayah: ' . $e->getMessage();
            }
        }

        // Validasi titik koordinat peta jika ada atau verifikasi batas koordinat Indonesia
        if ($latitude !== null && $longitude !== null) {
            if ($latitude < -12.0 || $latitude > 7.0 || $longitude < 94.0 || $longitude > 142.0) {
                $errors[] = 'Titik koordinat berada di luar wilayah Indonesia. Silakan tentukan titik rumah Anda pada peta.';
            }
        }

        if (!empty($errors)) {
            $message = implode('<br>', $errors);
            $messageType = 'danger';
        } else {
            try {
                // Simpan alamat pengiriman langsung pada baris akun `pelanggan`
                $stmt = $db->prepare("
                    UPDATE pelanggan
                    SET nama_penerima          = :penerima,
                        nomor_whatsapp         = :phone,
                        kode_wilayah_provinsi  = :prov_id,
                        kode_wilayah_kabupaten = :reg_id,
                        kode_wilayah_kecamatan = :dist_id,
                        kode_wilayah_desa      = :vill_id,
                        provinsi               = :prov,
                        kabupaten_kota         = :kab,
                        kecamatan              = :kec,
                        desa_kelurahan         = :desa,
                        alamat_lengkap         = :alamat,
                        kode_pos               = :kodepos,
                        patokan_lokasi         = :patokan,
                        keterangan_tambahan    = :ket,
                        latitude               = :lat,
                        longitude              = :lng,
                        updated_at             = NOW()
                    WHERE id_pelanggan = :cid
                ");
                $stmt->execute([
                    ':penerima' => $namaPenerima,
                    ':phone'    => $cleanPhone,
                    ':prov_id'  => $provinceId,
                    ':reg_id'   => $regencyId,
                    ':dist_id'  => $districtId,
                    ':vill_id'  => $villageId,
                    ':prov'     => $provName,
                    ':kab'      => $regName,
                    ':kec'      => $distName,
                    ':desa'     => $villName,
                    ':alamat'   => $alamatLengkap,
                    ':kodepos'  => $kodePos,
                    ':patokan'  => $patokanLokasi,
                    ':ket'      => $keteranganTambahan,
                    ':lat'      => $latitude,
                    ':lng'      => $longitude,
                    ':cid'      => $customerId
                ]);
                $_SESSION['customer_phone'] = $cleanPhone;
                $message = ($addressId > 0) ? 'Alamat pengiriman berhasil diperbarui!' : 'Alamat pengiriman berhasil disimpan!';
                $messageType = 'success';
            } catch (PDOException $e) {
                $message = 'Gagal menyimpan alamat ke database: ' . $e->getMessage();
                $messageType = 'danger';
            }
        }
    }

    // Set Default Address (tetap aktif karena 1 alamat utama per akun pelanggan)
    if ($action === 'set_default') {
        $message = 'Alamat ini sudah menjadi alamat utama akun Anda.';
        $messageType = 'success';
    }

    // Delete Address (kosongkan kolom alamat di tabel `pelanggan`, akun pelanggan tetap utuh)
    if ($action === 'delete_address') {
        try {
            $stmtDel = $db->prepare("
                UPDATE pelanggan
                SET nama_penerima          = NULL,
                    kode_wilayah_provinsi  = NULL,
                    kode_wilayah_kabupaten = NULL,
                    kode_wilayah_kecamatan = NULL,
                    kode_wilayah_desa      = NULL,
                    provinsi               = NULL,
                    kabupaten_kota         = NULL,
                    kecamatan              = NULL,
                    desa_kelurahan         = NULL,
                    alamat_lengkap         = NULL,
                    kode_pos               = NULL,
                    patokan_lokasi         = NULL,
                    keterangan_tambahan    = NULL,
                    latitude               = NULL,
                    longitude              = NULL,
                    updated_at             = NOW()
                WHERE id_pelanggan = :cid
            ");
            $stmtDel->execute([':cid' => $customerId]);
            $message = 'Alamat pengiriman berhasil dihapus.';
            $messageType = 'success';
        } catch (PDOException $e) {
            $message = 'Gagal menghapus alamat: ' . $e->getMessage();
            $messageType = 'danger';
        }
    }
}

// ==========================================================
// 2. Ambil Daftar Alamat Tersimpan Milik Pelanggan (dari tabel `pelanggan`)
// ==========================================================
$addresses = [];
if ($db) {
    try {
        $stmt = $db->prepare("SELECT * FROM pelanggan WHERE id_pelanggan = :cid LIMIT 1");
        $stmt->execute([':cid' => $customerId]);
        $pRow = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($pRow && customerHasAddress($pRow)) {
            $addresses = [[
                'id'                  => (int) $pRow['id_pelanggan'],
                'customer_id'         => (int) $pRow['id_pelanggan'],
                'nama_penerima'       => $pRow['nama_penerima'] ?: ($pRow['nama_lengkap'] ?? ''),
                'recipient_name'      => $pRow['nama_penerima'] ?: ($pRow['nama_lengkap'] ?? ''),
                'nomor_whatsapp'      => $pRow['nomor_whatsapp'] ?? '',
                'whatsapp'            => $pRow['nomor_whatsapp'] ?? '',
                'province_id'         => $pRow['kode_wilayah_provinsi'] ?? '',
                'regency_id'          => $pRow['kode_wilayah_kabupaten'] ?? '',
                'district_id'         => $pRow['kode_wilayah_kecamatan'] ?? '',
                'village_id'          => $pRow['kode_wilayah_desa'] ?? '',
                'provinsi'            => $pRow['provinsi'] ?? '',
                'kabupaten_kota'      => $pRow['kabupaten_kota'] ?? '',
                'kecamatan'           => $pRow['kecamatan'] ?? '',
                'desa_kelurahan'      => $pRow['desa_kelurahan'] ?? '',
                'alamat_lengkap'      => $pRow['alamat_lengkap'] ?? '',
                'full_address'        => $pRow['alamat_lengkap'] ?? '',
                'kode_pos'            => $pRow['kode_pos'] ?? '',
                'patokan_lokasi'      => $pRow['patokan_lokasi'] ?? '',
                'address_landmark'    => $pRow['patokan_lokasi'] ?? '',
                'keterangan_tambahan' => $pRow['keterangan_tambahan'] ?? '',
                'courier_notes'       => $pRow['keterangan_tambahan'] ?? '',
                'latitude'            => $pRow['latitude'],
                'longitude'           => $pRow['longitude'],
                'is_default'          => 1,
                'is_primary'          => 1,
                'created_at'          => $pRow['created_at'],
                'updated_at'          => $pRow['updated_at'],
            ]];
        }
    } catch (PDOException $e) {
        error_log("Address fetch error: " . $e->getMessage());
    }
}

// ==========================================================
// 3. Ambil Pengaturan & Skema Ongkos Kirim Resmi Toko
// ==========================================================
$shippingSettings = getShippingSettings($db);
$originAddress    = $shippingSettings['origin_address'];
$originLat        = $shippingSettings['origin_lat'];
$originLng        = $shippingSettings['origin_lng'];
$maxDistanceKm    = $shippingSettings['max_distance_km'];

$fleetSchemes = [];
if ($db) {
    try {
        $stmtFleet = $db->query("
            SELECT id, label AS nama_tingkatan, armada, min_qty, max_qty,
                   tipe_hitung, cost AS tarif_satuan, tarif_minimum,
                   max_radius_km, tarif_lebih_per_km, keterangan, status_aktif, sort_order
            FROM tarif_ongkir
            WHERE jenis_tarif = 'armada' AND status_aktif = 1
            ORDER BY sort_order ASC, min_qty ASC
        ");
        $fleetSchemes = $stmtFleet->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        $fleetSchemes = [];
    }
}

// Cek alamat utama dan estimasi jarak rutenya
$defaultAddress = null;
$userEstimatedDistance = null;
if (!empty($addresses)) {
    foreach ($addresses as $a) {
        if (!empty($a['is_default'])) {
            $defaultAddress = $a;
            break;
        }
    }
    if (!$defaultAddress) {
        $defaultAddress = $addresses[0];
    }
    if (!empty($defaultAddress['latitude']) && !empty($defaultAddress['longitude'])) {
        $distData = resolveShippingDistance(
            $db,
            $shippingSettings,
            $defaultAddress['alamat_lengkap'] ?? '',
            (float) $defaultAddress['latitude'],
            (float) $defaultAddress['longitude']
        );
        if (!empty($distData['distance_km'])) {
            $userEstimatedDistance = round((float) $distData['distance_km'], 1);
        }
    }
}

// Matriks simulasi tarif (menggunakan rumus yang persis sama dengan checkout toko)
$matrixQty = [10, 50, 100, 101, 200, 300, 301, 500, 1000, 1001];
$matrixKm  = [3, 5, 10, 15, 20, 30];

$matchScheme = function (int $q) use ($fleetSchemes) {
    foreach ($fleetSchemes as $s) {
        if ($q >= (int) $s['min_qty'] && ($s['max_qty'] === null || $q <= (int) $s['max_qty'])) {
            return $s;
        }
    }
    return null;
};

require_once __DIR__ . '/components/header.php';
?>

<!-- Leaflet CSS & JS sebagai Dual Map Engine (selalu siap & interaktif) -->
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>

<?php if (!empty($googleApiKey)): ?>
<!-- Google Maps Places API jika API Key tersedia -->
<script src="https://maps.googleapis.com/maps/api/js?key=<?= htmlspecialchars($googleApiKey) ?>&libraries=places"></script>
<?php endif; ?>

<style>
    /* Styling Form Alamat Shopee Style */
    .shopee-search-box {
        position: relative;
    }
    .shopee-search-results {
        position: absolute;
        top: 100%;
        left: 0;
        right: 0;
        background: #ffffff;
        border: 1px solid #c8e6c9;
        border-radius: 10px;
        box-shadow: 0 10px 25px rgba(0, 0, 0, 0.12);
        max-height: 250px;
        overflow-y: auto;
        z-index: 1055;
        display: none;
    }
    .shopee-search-item {
        padding: 10px 14px;
        border-bottom: 1px solid #f1f1f1;
        cursor: pointer;
        font-size: 0.88rem;
        transition: background 0.15s;
    }
    .shopee-search-item:hover {
        background-color: #f1f9f4;
        color: #27ae60;
    }
    .shopee-search-item strong {
        color: #2c3e50;
    }
    .map-wrapper {
        position: relative;
        border-radius: 12px;
        overflow: hidden;
        border: 2px solid #e1e9e3;
        box-shadow: 0 4px 12px rgba(0,0,0,0.05);
    }
    #mapContainer {
        height: 320px;
        width: 100%;
        background: #f5f8f6;
    }
    .map-control-overlay {
        position: absolute;
        top: 10px;
        left: 10px;
        right: 10px;
        z-index: 1000;
        display: flex;
        gap: 8px;
    }
    .coord-badge {
        font-family: monospace;
        font-size: 0.82rem;
        padding: 5px 10px;
        border-radius: 8px;
        background: #eef7f2;
        color: #1e8449;
        border: 1px solid #c8e6c9;
    }
</style>

<div class="customer-main-wrapper">
    <?php require_once __DIR__ . '/components/sidebar.php'; ?>
    <?php require_once __DIR__ . '/components/navbar.php'; ?>

    <div class="customer-content-area">
        <?php if (!empty($message)): ?>
            <div class="alert alert-<?= $messageType ?> alert-dismissible fade show mb-4 d-flex align-items-center gap-2" role="alert">
                <i class="fas fa-<?= $messageType === 'success' ? 'check-circle' : 'exclamation-circle' ?> fs-5"></i>
                <div><?= $message ?></div>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <!-- Tab Navigasi Bersatu: Alamat & Ongkos Kirim -->
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
            <ul class="nav nav-pills p-1 bg-white rounded-3 border shadow-sm d-inline-flex gap-1" id="unifiedAddressOngkirTabs" role="tablist">
                <li class="nav-item" role="presentation">
                    <button class="nav-link <?= $activeTab === 'address' ? 'active' : '' ?> fw-bold px-4 py-2" id="pills-address-tab" data-bs-toggle="pill" data-bs-target="#pills-address" type="button" role="tab">
                        <i class="fas fa-map-marker-alt me-2 text-danger"></i> Buku Alamat Pengiriman
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link <?= $activeTab === 'ongkir' ? 'active' : '' ?> fw-bold px-4 py-2" id="pills-ongkir-tab" data-bs-toggle="pill" data-bs-target="#pills-ongkir" type="button" role="tab">
                        <i class="fas fa-truck-ramp-box me-2 text-success"></i> Skema & Ketentuan Ongkos Kirim
                    </button>
                </li>
            </ul>

            <div class="d-none d-md-block">
                <a href="../index.php#order" class="btn btn-sm btn-outline-success fw-semibold">
                    <i class="fas fa-shopping-bag me-1"></i> Form Pemesanan Bibit
                </a>
            </div>
        </div>

        <div class="tab-content" id="unifiedAddressOngkirTabContent">
            <!-- ======================================================
                 TAB 1: BUKU ALAMAT PENGIRIMAN
                 ====================================================== -->
            <div class="tab-pane fade <?= $activeTab === 'address' ? 'show active' : '' ?>" id="pills-address" role="tabpanel">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
                    <div>
                        <h5 class="fw-bold mb-1" style="color: var(--bb-dark);">
                            <i class="fas fa-address-book text-success me-2"></i> Daftar Alamat Pengiriman Anda
                        </h5>
                        <p class="text-muted small mb-0">
                            Kelola alamat tujuan pengiriman bibit pepaya dengan data resmi Indonesia & titik pin peta presisi.
                        </p>
                    </div>
                    <div>
                        <button type="button" class="btn btn-success btn-sm fw-bold px-3 shadow-sm" data-bs-toggle="modal" data-bs-target="#addressModal" onclick="openAddressModal()">
                            <i class="fas fa-plus me-1"></i> Tambah Alamat Baru
                        </button>
                    </div>
                </div>

                <!-- Daftar Alamat Tersimpan Pelanggan -->
                <div class="row g-3">
                    <?php if (!empty($addresses)): ?>
                        <?php foreach ($addresses as $addr): ?>
                            <div class="col-md-6">
                                <div class="card-custom p-4 h-100 position-relative <?= $addr['is_default'] ? 'border-success bg-light-subtle shadow-sm' : '' ?>">
                                    <?php if ($addr['is_default']): ?>
                                        <span class="badge bg-success position-absolute top-0 end-0 m-3 px-2 py-1">
                                            <i class="fas fa-star me-1"></i> Alamat Utama
                                        </span>
                                    <?php endif; ?>

                                    <h5 class="fw-bold text-dark mb-1"><?= htmlspecialchars($addr['nama_penerima'] ?: ($addr['recipient_name'] ?? '')) ?></h5>
                                    <small class="text-muted d-block mb-3">
                                        <i class="fab fa-whatsapp text-success me-1"></i> <?= htmlspecialchars($addr['nomor_whatsapp'] ?: ($addr['whatsapp'] ?? '')) ?>
                                    </small>

                                    <p class="small text-secondary mb-2" style="line-height: 1.6;">
                                        <?= nl2br(htmlspecialchars($addr['alamat_lengkap'] ?: ($addr['full_address'] ?? ''))) ?><br>
                                        <strong>Desa/Kel:</strong> <?= htmlspecialchars($addr['desa_kelurahan'] ?: '-') ?>, 
                                        <strong>Kec:</strong> <?= htmlspecialchars($addr['kecamatan'] ?: '-') ?><br>
                                        <strong>Kab/Kota:</strong> <?= htmlspecialchars($addr['kabupaten_kota'] ?: '-') ?>, 
                                        <strong>Provinsi:</strong> <?= htmlspecialchars($addr['provinsi'] ?: '-') ?> <?= htmlspecialchars($addr['kode_pos'] ?: '') ?>
                                    </p>

                                    <?php if (!empty($addr['patokan_lokasi']) || !empty($addr['address_landmark'])): ?>
                                        <div class="small text-muted mb-1">
                                            <i class="fas fa-map-pin text-danger me-1"></i> <strong>Patokan:</strong> <?= htmlspecialchars($addr['patokan_lokasi'] ?: $addr['address_landmark']) ?>
                                        </div>
                                    <?php endif; ?>

                                    <?php if (!empty($addr['keterangan_tambahan']) || !empty($addr['courier_notes'])): ?>
                                        <div class="small text-muted mb-2">
                                            <i class="fas fa-sticky-note text-warning me-1"></i> <strong>Keterangan Kurir:</strong> <?= htmlspecialchars($addr['keterangan_tambahan'] ?: $addr['courier_notes']) ?>
                                        </div>
                                    <?php endif; ?>

                                    <!-- Titik Koordinat Peta -->
                                    <?php if (!empty($addr['latitude']) && !empty($addr['longitude'])): ?>
                                        <div class="mb-3">
                                            <span class="coord-badge d-inline-flex align-items-center gap-1">
                                                <i class="fas fa-map-marked-alt text-success"></i>
                                                Pin Peta: <?= number_format($addr['latitude'], 5) ?>, <?= number_format($addr['longitude'], 5) ?>
                                            </span>
                                            <a href="https://www.google.com/maps?q=<?= $addr['latitude'] ?>,<?= $addr['longitude'] ?>" target="_blank" class="small text-decoration-none text-success ms-2" title="Buka di Google Maps">
                                                <i class="fas fa-external-link-alt"></i> Peta
                                            </a>
                                        </div>
                                    <?php else: ?>
                                        <div class="mb-3">
                                            <span class="badge bg-warning-subtle text-warning-emphasis border border-warning small">
                                                <i class="fas fa-exclamation-triangle me-1"></i> Titik Peta Belum Ditentukan
                                            </span>
                                        </div>
                                    <?php endif; ?>

                                    <div class="d-flex align-items-center gap-2 mt-auto pt-3 border-top">
                                        <button type="button" class="btn btn-sm btn-outline-primary" 
                                                data-bs-toggle="modal" data-bs-target="#addressModal" 
                                                onclick='editAddressModal(<?= json_encode($addr) ?>)'>
                                            <i class="fas fa-edit me-1"></i> Edit
                                        </button>

                                        <?php if (!$addr['is_default']): ?>
                                            <form method="POST" action="address.php" class="d-inline">
                                                <input type="hidden" name="action" value="set_default">
                                                <input type="hidden" name="address_id" value="<?= $addr['id'] ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-success">
                                                    <i class="fas fa-check me-1"></i> Jadikan Utama
                                                </button>
                                            </form>

                                            <form method="POST" action="address.php" class="d-inline" onsubmit="return confirm('Apakah Anda yakin ingin menghapus alamat ini?');">
                                                <input type="hidden" name="action" value="delete_address">
                                                <input type="hidden" name="address_id" value="<?= $addr['id'] ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-danger">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div class="col-12">
                            <div class="card-custom p-5 text-center text-muted">
                                <i class="fas fa-map-marked-alt fs-1 text-secondary opacity-50 mb-3 d-block"></i>
                                <h5 class="fw-bold text-dark">Belum Ada Alamat Pengiriman</h5>
                                <p class="small text-muted mb-3">Tambahkan alamat kebun atau rumah Anda agar proses pemesanan bibit lebih cepat, akurat, dan praktis.</p>
                                <button type="button" class="btn btn-success btn-sm fw-bold px-4 shadow-sm" data-bs-toggle="modal" data-bs-target="#addressModal" onclick="openAddressModal()">
                                    <i class="fas fa-plus me-1"></i> Tambah Alamat Sekarang
                                </button>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- ======================================================
                 TAB 2: SKEMA & SIMULASI ONGKOS KIRIM (Read-Only)
                 ====================================================== -->
            <div class="tab-pane fade <?= $activeTab === 'ongkir' ? 'show active' : '' ?>" id="pills-ongkir" role="tabpanel">
                <!-- Header Banner Bersih Tanpa Badge Tambahan -->
                <div class="card-custom p-4 mb-4 border-0" style="background: linear-gradient(135deg, #1b2e23 0%, #1e8449 100%); color: #ffffff;">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
                        <div>
                            <h4 class="fw-bold mb-1 text-white">
                                <i class="fas fa-truck-ramp-box me-2 text-warning"></i> Skema & Ketentuan Ongkos Kirim
                            </h4>
                            <p class="mb-0 text-white-50 small" style="max-width: 700px;">
                                Rincian resmi perhitungan biaya ongkos kirim BaleBibit. Tarif disesuaikan secara adil berdasarkan kuantitas bibit yang dipesan serta jarak tempuh rute perjalanan dari kebun ke alamat Anda.
                            </p>
                        </div>
                        <div>
                            <a href="../index.php#order" class="btn btn-warning text-dark fw-bold px-3 py-2 shadow-sm">
                                <i class="fas fa-shopping-cart me-1"></i> Pesan Bibit Sekarang
                            </a>
                        </div>
                    </div>
                </div>

                <!-- Titik Asal Kebun Penjual -->
                <div class="card-custom p-4 mb-4 border-start border-4 border-success">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                        <div>
                            <small class="text-success fw-bold text-uppercase tracking-wider">
                                <i class="fas fa-location-dot me-1"></i> Titik Asal Keberangkatan Bibit
                            </small>
                            <h5 class="fw-bold text-dark mb-0">Kebun Pembibitan BaleBibit</h5>
                        </div>
                        <span class="badge bg-success-subtle text-success border border-success small">Kebun Utama</span>
                    </div>
                    <p class="text-muted small mb-2">
                        <?= htmlspecialchars($originAddress) ?>
                    </p>
                    <div class="d-flex flex-wrap gap-3 align-items-center pt-2 border-top small text-secondary">
                        <span><i class="fas fa-compass me-1 text-primary"></i> Koordinat: <code><?= number_format($originLat, 6) ?>, <?= number_format($originLng, 6) ?></code></span>
                        &bull;
                        <span><i class="fas fa-circle-nodes me-1 text-warning"></i> Jangkauan Maksimal: <strong><?= number_format($maxDistanceKm, 0) ?> km</strong></span>
                    </div>
                </div>

                <!-- Tabel Skema Tarif Armada Berdasarkan Jumlah Bibit -->
                <div class="card-custom p-4 mb-4">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 pb-2 border-bottom">
                        <div>
                            <h5 class="fw-bold text-dark mb-0">
                                <i class="fas fa-seedling text-success me-2"></i> Skema Tarif Armada Berdasarkan Jumlah Bibit
                            </h5>
                            <small class="text-muted">Kapasitas muatan armada dan model perhitungan biaya per kilometer atau per bibit.</small>
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light small">
                                <tr>
                                    <th style="width: 50px;">No</th>
                                    <th>Tingkatan & Jenis Armada</th>
                                    <th>Kapasitas / Rentang Bibit</th>
                                    <th>Model Perhitungan</th>
                                    <th>Tarif Satuan</th>
                                    <th>Ketentuan Jarak & Minimum</th>
                                    <th>Status Tarif</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($fleetSchemes)): ?>
                                    <tr>
                                        <td colspan="7" class="text-center py-4 text-muted">
                                            <i class="fas fa-info-circle fs-3 d-block mb-2 text-secondary"></i>
                                            Informasi skema armada sedang dimuat.
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php $no = 1; foreach ($fleetSchemes as $s): ?>
                                        <?php 
                                            $tipe = $s['tipe_hitung'];
                                            $armadaName = $s['armada'] ?: 'Umum';
                                            $iconArmada = match(true) {
                                                str_contains(strtolower($armadaName), 'motor') => 'fa-motorcycle',
                                                str_contains(strtolower($armadaName), 'pick-up') || str_contains(strtolower($armadaName), 'pickup') || str_contains(strtolower($armadaName), 'l300') => 'fa-truck-pickup',
                                                str_contains(strtolower($armadaName), 'truk') => 'fa-truck',
                                                default => 'fa-truck-fast'
                                            };
                                        ?>
                                        <tr>
                                            <td>
                                                <span class="badge bg-light text-secondary border"><?= $no++ ?></span>
                                            </td>
                                            <td>
                                                <strong class="text-dark d-block"><?= htmlspecialchars($s['nama_tingkatan']) ?></strong>
                                                <small class="text-muted">
                                                    <i class="fas <?= $iconArmada ?> me-1 text-success"></i> <?= htmlspecialchars($armadaName) ?>
                                                </small>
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
                                                        <i class="fas fa-tag me-1"></i> Tarif Flat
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
                                                    <span class="text-muted fst-italic">Negosiasi khusus armada & volume besar</span>
                                                <?php else: ?>
                                                    <?php if (!empty($s['tarif_minimum'])): ?>
                                                        <div><i class="fas fa-arrow-down-short-wide text-secondary me-1"></i>Tarif Min: <strong>Rp <?= number_format($s['tarif_minimum'], 0, ',', '.') ?></strong></div>
                                                    <?php endif; ?>
                                                    <?php if (!empty($s['max_radius_km'])): ?>
                                                        <div><i class="fas fa-circle-notch text-primary me-1"></i>Batas Radius: <strong><?= number_format($s['max_radius_km'], 1) ?> km</strong></div>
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
                                                <span class="badge bg-success small">
                                                    <i class="fas fa-check-circle me-1"></i> Berlaku
                                                </span>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                    <div class="p-3 bg-light rounded-3 border mt-3 small text-muted">
                        <i class="fas fa-info-circle text-primary me-1"></i>
                        <strong>Mengapa dibedakan berdasarkan muatan armada?</strong>
                        Bibit pepaya california memiliki tinggi dan daun yang rentan tertindih. Pembagian armada (Sepeda Motor, Mobil Pick-up L300 bertingkat, atau Truk Sewa) bertujuan menjaga kesegaran dan keselamatan tanaman agar tiba dalam kondisi prima di lahan Anda.
                    </div>
                </div>

                <!-- Matriks Perkiraan Ongkos Kirim (Jumlah Bibit × Jarak) -->
                <div class="card-custom p-4 mb-4">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 pb-2 border-bottom">
                        <div>
                            <h5 class="fw-bold text-dark mb-0">
                                <i class="fas fa-table-cells text-primary me-2"></i> Matriks Perkiraan Ongkos Kirim (Jumlah Bibit × Jarak)
                            </h5>
                            <small class="text-muted">Tabel perkiraan ongkos kirim otomatis yang dihitung berdasarkan rute nyata kebun BaleBibit.</small>
                        </div>
                        <span class="badge bg-light text-muted border small">
                            <i class="fas fa-calculator me-1"></i> Simulasi Rumus Resmi
                        </span>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-bordered table-sm text-center align-middle mb-0" style="font-size: 0.85rem;">
                            <thead class="table-success">
                                <tr>
                                    <th class="text-start py-2">Jumlah Bibit \ Jarak</th>
                                    <?php foreach ($matrixKm as $km): ?>
                                        <th class="py-2"><?= $km ?> km</th>
                                    <?php endforeach; ?>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($matrixQty as $qtyItem): ?>
                                    <?php $sc = $matchScheme($qtyItem); ?>
                                    <tr>
                                        <td class="text-start fw-bold bg-light py-2">
                                            <?= number_format($qtyItem, 0, ',', '.') ?> bibit
                                            <?php if ($sc): ?>
                                                <span class="badge bg-white text-secondary border small ms-1" style="font-size: 0.7rem;">
                                                    <?= htmlspecialchars($sc['nama_tingkatan']) ?>
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                        <?php foreach ($matrixKm as $km): ?>
                                            <?php 
                                                if ($km > $maxDistanceKm) {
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
                        <i class="fas fa-check-double text-success me-1"></i> Matriks di atas dihitung dengan mesin rumus yang persis sama dengan yang berjalan secara otomatis saat Anda melakukan pemesanan di toko.
                    </div>
                </div>

                <!-- Simulator Interaktif Mandiri untuk Pelanggan -->
                <div class="card-custom p-4 mb-4">
                    <div class="d-flex align-items-center justify-content-between mb-3 pb-2 border-bottom">
                        <div>
                            <h5 class="fw-bold text-dark mb-0">
                                <i class="fas fa-calculator text-success me-2"></i> Kalkulator Estimasi Ongkos Kirim Mandiri
                            </h5>
                            <small class="text-muted">Coba hitung perkiraan ongkos kirim ke lokasi Anda sebelum melakukan pemesanan.</small>
                        </div>
                        <span class="badge bg-success-subtle text-success border border-success small">Interaktif</span>
                    </div>

                    <div class="row g-4 align-items-center">
                        <div class="col-lg-6">
                            <div class="row g-3">
                                <div class="col-sm-6">
                                    <label class="form-label small fw-semibold">Jumlah Bibit yang Diinginkan</label>
                                    <div class="input-group">
                                        <input type="number" id="calcQtyInput" class="form-control" value="100" min="1" max="10000" step="1">
                                        <span class="input-group-text bg-light text-muted small">pohon</span>
                                    </div>
                                    <div class="form-text small">Contoh: 50, 100, 300, 500</div>
                                </div>

                                <div class="col-sm-6">
                                    <label class="form-label small fw-semibold">Perkiraan Jarak ke Lokasi (km)</label>
                                    <div class="input-group">
                                        <input type="number" id="calcDistanceInput" class="form-control" value="<?= $userEstimatedDistance ? $userEstimatedDistance : '5.0' ?>" min="0.1" max="100" step="0.1">
                                        <span class="input-group-text bg-light text-muted small">km</span>
                                    </div>
                                    <?php if ($userEstimatedDistance !== null): ?>
                                        <div class="form-text small text-primary">
                                            <i class="fas fa-check-circle me-1"></i> Terisi otomatis dari alamat utama Anda.
                                        </div>
                                    <?php else: ?>
                                        <div class="form-text small">Jarak rute dari Kebun Dames Damai.</div>
                                    <?php endif; ?>
                                </div>

                                <div class="col-12">
                                    <button type="button" class="btn btn-success btn-sm fw-bold px-4" onclick="runClientShippingCalculator()">
                                        <i class="fas fa-rotate me-1"></i> Hitung Estimasi Ongkir
                                    </button>
                                    <a href="../index.php#order" class="btn btn-outline-success btn-sm fw-semibold ms-2">
                                        <i class="fas fa-shopping-bag me-1"></i> Ke Form Checkout
                                    </a>
                                </div>
                            </div>
                        </div>

                        <!-- Hasil Kalkulasi Interaktif -->
                        <div class="col-lg-6">
                            <div class="p-3 bg-light rounded-3 border">
                                <div class="d-flex align-items-center justify-content-between mb-2">
                                    <small class="text-muted fw-bold text-uppercase">Hasil Estimasi Pengiriman:</small>
                                    <span id="calcSchemeBadge" class="badge bg-success">Muatan Kecil</span>
                                </div>
                                <div class="d-flex align-items-baseline gap-2 mb-2">
                                    <h3 id="calcResultCost" class="fw-bold text-success mb-0 font-monospace">Rp 50.000</h3>
                                    <small id="calcNoteCost" class="text-muted"></small>
                                </div>
                                <div class="small text-secondary mb-2" id="calcFormulaText">
                                    Model: Per Bibit (Rp 500 × 100 bibit)
                                </div>
                                <div class="small text-muted border-top pt-2" id="calcArmadaText">
                                    <i class="fas fa-truck-pickup text-success me-1"></i> Jenis Armada: <strong>Sepeda Motor Kebun</strong>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Panduan & Kebijakan Pengiriman -->
                <div class="row g-3">
                    <div class="col-md-4">
                        <div class="card-custom p-3 h-100 bg-white">
                            <div class="d-flex align-items-center gap-2 mb-2">
                                <div class="rounded-circle bg-success-subtle text-success d-flex align-items-center justify-content-center" style="width: 36px; height: 36px;">
                                    <i class="fas fa-shield-halved"></i>
                                </div>
                                <h6 class="fw-bold mb-0 text-dark">Jaminan Kesegaran</h6>
                            </div>
                            <p class="small text-muted mb-0">
                                Bibit pepaya disiram dan dipersiapkan beberapa jam sebelum diantar agar akar tetap lembab dan daun tidak layu selama di perjalanan.
                            </p>
                        </div>
                    </div>

                    <div class="col-md-4">
                        <div class="card-custom p-3 h-100 bg-white">
                            <div class="d-flex align-items-center gap-2 mb-2">
                                <div class="rounded-circle bg-primary-subtle text-primary d-flex align-items-center justify-content-center" style="width: 36px; height: 36px;">
                                    <i class="fas fa-route"></i>
                                </div>
                                <h6 class="fw-bold mb-0 text-dark">Rute Terukur Akurat</h6>
                            </div>
                            <p class="small text-muted mb-0">
                                Jarak tempuh diukur menggunakan rute jalan nyata (bukan garis lurus), memastikan ongkos kirim yang dihitung adil dan transparan.
                            </p>
                        </div>
                    </div>

                    <div class="col-md-4">
                        <div class="card-custom p-3 h-100 bg-white">
                            <div class="d-flex align-items-center gap-2 mb-2">
                                <div class="rounded-circle bg-warning-subtle text-warning-emphasis d-flex align-items-center justify-content-center" style="width: 36px; height: 36px;">
                                    <i class="fab fa-whatsapp"></i>
                                </div>
                                <h6 class="fw-bold mb-0 text-dark">Partai Besar / Luar Area</h6>
                            </div>
                            <p class="small text-muted mb-0">
                                Untuk pemesanan di atas 1.000 bibit atau pengiriman luar pulau, silakan hubungi admin kami untuk negosiasi armada sewa khusus (Truk/Colt Diesel).
                            </p>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- ======================================================
             Modal Tambah / Edit Alamat Pengiriman (Shopee Style)
             ====================================================== -->
        <div class="modal fade" id="addressModal" tabindex="-1" data-bs-backdrop="static">
            <div class="modal-dialog modal-lg modal-dialog-scrollable">
                <form method="POST" action="address.php" class="modal-content" id="addressForm" onsubmit="return validateAddressForm()">
                    <input type="hidden" name="action" value="save_address">
                    <input type="hidden" name="address_id" id="modalAddressId" value="0">
                    <input type="hidden" name="latitude" id="inputLatitude" value="">
                    <input type="hidden" name="longitude" id="inputLongitude" value="">

                    <div class="modal-header bg-success text-white py-3">
                        <h5 class="modal-title fw-bold" id="modalAddressTitle">
                            <i class="fas fa-map-marker-alt me-2"></i> Tambah Alamat Pengiriman Baru
                        </h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                    </div>

                    <div class="modal-body p-4">
                        <!-- 1. IDENTITAS PENERIMA -->
                        <h6 class="fw-bold text-dark mb-3 pb-1 border-bottom d-flex align-items-center gap-2">
                            <span class="badge bg-success rounded-circle" style="width: 22px; height: 22px; display: inline-flex; align-items: center; justify-content: center; font-size: 11px;">1</span>
                            Identitas Penerima Bibit
                        </h6>
                        <div class="row g-3 mb-4">
                            <div class="col-md-6">
                                <label class="form-label fw-semibold small">Nama Penerima <span class="text-danger">*</span></label>
                                <input type="text" name="nama_penerima" id="modalNamaPenerima" class="form-control" placeholder="Contoh: Budi Santoso" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold small">Nomor WhatsApp Penerima <span class="text-danger">*</span></label>
                                <div class="input-group">
                                    <span class="input-group-text bg-light"><i class="fab fa-whatsapp text-success"></i></span>
                                    <input type="tel" name="nomor_whatsapp" id="modalNomorWhatsapp" class="form-control" placeholder="081234567890" required>
                                </div>
                                <div class="form-text small" style="font-size: 11px;">Format nomor HP/WhatsApp aktif Indonesia (Diawali 08).</div>
                            </div>
                        </div>

                        <!-- 2. DATA WILAYAH BERTINGKAT (ALA SHOPEE) -->
                        <h6 class="fw-bold text-dark mb-3 pb-1 border-bottom d-flex align-items-center gap-2">
                            <span class="badge bg-success rounded-circle" style="width: 22px; height: 22px; display: inline-flex; align-items: center; justify-content: center; font-size: 11px;">2</span>
                            Wilayah Administratif Indonesia (Bertingkat ala Shopee)
                        </h6>

                        <!-- Fitur Pencarian Cepat Ala Shopee (Requirement 2) -->
                        <div class="mb-3 shopee-search-box">
                            <label class="form-label fw-semibold small text-success">
                                <i class="fas fa-search me-1"></i> Pencarian Cepat Wilayah (Opsional):
                            </label>
                            <div class="input-group input-group-sm">
                                <span class="input-group-text bg-light text-muted"><i class="fas fa-city"></i></span>
                                <input type="text" id="shopeeSearchInput" class="form-control form-control-sm" placeholder="Ketik nama desa, kecamatan, atau kota Anda (contoh: Dames Damai atau Selong)..." autocomplete="off">
                                <button type="button" class="btn btn-outline-secondary" onclick="clearShopeeSearch()">Reset</button>
                            </div>
                            <div id="shopeeSearchResults" class="shopee-search-results"></div>
                        </div>

                        <div class="row g-3 mb-4">
                            <!-- Provinsi -->
                            <div class="col-md-6">
                                <label class="form-label fw-semibold small">Provinsi <span class="text-danger">*</span></label>
                                <div class="position-relative">
                                    <select name="province_id" id="selectProvinsi" class="form-select" required onchange="onProvinceChange()">
                                        <option value="">-- Pilih Provinsi --</option>
                                    </select>
                                    <div id="loadingProv" class="spinner-border spinner-border-sm text-success position-absolute top-50 end-0 translate-middle-y me-4" style="display: none;"></div>
                                </div>
                            </div>

                            <!-- Kabupaten / Kota -->
                            <div class="col-md-6">
                                <label class="form-label fw-semibold small">Kabupaten / Kota <span class="text-danger">*</span></label>
                                <div class="position-relative">
                                    <select name="regency_id" id="selectKabupaten" class="form-select" required disabled onchange="onRegencyChange()">
                                        <option value="">-- Pilih Kabupaten/Kota --</option>
                                    </select>
                                    <div id="loadingReg" class="spinner-border spinner-border-sm text-success position-absolute top-50 end-0 translate-middle-y me-4" style="display: none;"></div>
                                </div>
                            </div>

                            <!-- Kecamatan -->
                            <div class="col-md-5">
                                <label class="form-label fw-semibold small">Kecamatan <span class="text-danger">*</span></label>
                                <div class="position-relative">
                                    <select name="district_id" id="selectKecamatan" class="form-select" required disabled onchange="onDistrictChange()">
                                        <option value="">-- Pilih Kecamatan --</option>
                                    </select>
                                    <div id="loadingDist" class="spinner-border spinner-border-sm text-success position-absolute top-50 end-0 translate-middle-y me-4" style="display: none;"></div>
                                </div>
                            </div>

                            <!-- Desa / Kelurahan -->
                            <div class="col-md-5">
                                <label class="form-label fw-semibold small">Desa / Kelurahan <span class="text-danger">*</span></label>
                                <div class="position-relative">
                                    <select name="village_id" id="selectDesa" class="form-select" required disabled onchange="onVillageChange()">
                                        <option value="">-- Pilih Desa/Kelurahan --</option>
                                    </select>
                                    <div id="loadingVill" class="spinner-border spinner-border-sm text-success position-absolute top-50 end-0 translate-middle-y me-4" style="display: none;"></div>
                                </div>
                            </div>

                            <!-- Kode Pos -->
                            <div class="col-md-2">
                                <label class="form-label fw-semibold small">Kode Pos</label>
                                <input type="text" name="kode_pos" id="modalKodePos" class="form-control text-center font-monospace" placeholder="83651" maxlength="10">
                            </div>
                        </div>

                        <!-- 3. DETAIL ALAMAT LENGKAP -->
                        <h6 class="fw-bold text-dark mb-3 pb-1 border-bottom d-flex align-items-center gap-2">
                            <span class="badge bg-success rounded-circle" style="width: 22px; height: 22px; display: inline-flex; align-items: center; justify-content: center; font-size: 11px;">3</span>
                            Detail Alamat Rumah / Kebun
                        </h6>
                        <div class="row g-3 mb-4">
                            <div class="col-12">
                                <label class="form-label fw-semibold small">Alamat Lengkap (Nama Jalan, Nomor Rumah, RT/RW, Dusun) <span class="text-danger">*</span></label>
                                <textarea name="alamat_lengkap" id="modalAlamatLengkap" class="form-control" rows="2" placeholder="Contoh: Jl. Raya Dames No. 12, RT 02 / RW 01, Dusun Damai" required></textarea>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold small">Patokan Lokasi Rumah <small class="text-muted">(Opsional)</small></label>
                                <input type="text" name="patokan_lokasi" id="modalPatokan" class="form-control" placeholder="Contoh: 50m timur Masjid Jami', pagar hijau">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold small">Keterangan Tambahan untuk Kurir <small class="text-muted">(Opsional)</small></label>
                                <input type="text" name="keterangan_tambahan" id="modalKeterangan" class="form-control" placeholder="Contoh: Masuk gang samping bengkel / titip tetangga">
                            </div>
                        </div>

                        <!-- 4. TITIK PIN PETA INTERAKTIF GOOGLE MAPS / LEAFLET (Requirement 4) -->
                        <h6 class="fw-bold text-dark mb-2 pb-1 border-bottom d-flex align-items-center justify-content-between">
                            <span class="d-flex align-items-center gap-2">
                                <span class="badge bg-success rounded-circle" style="width: 22px; height: 22px; display: inline-flex; align-items: center; justify-content: center; font-size: 11px;">4</span>
                                Titik Lokasi Peta (Pin Point Rumah Presisi)
                            </span>
                            <span class="badge bg-success small" id="mapModeBadge"><i class="fas fa-satellite-dish me-1"></i> Mode GPS Aktif</span>
                        </h6>
                        
                        <!-- Banner Deteksi GPS Presisi Otomatis -->
                        <div class="card border-0 bg-success-subtle border-start border-4 border-success p-3 mb-2 rounded-3 shadow-sm" id="gpsAutoCard">
                            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                                <div class="d-flex align-items-center gap-2">
                                    <div class="rounded-circle bg-success text-white d-flex align-items-center justify-content-center flex-shrink-0" style="width: 36px; height: 36px;">
                                        <i class="fas fa-crosshairs fs-5"></i>
                                    </div>
                                    <div>
                                        <strong class="text-success-emphasis d-block" style="font-size: 0.9rem;">
                                            <i class="fas fa-satellite-dish me-1"></i> Deteksi Titik Lokasi GPS Otomatis
                                        </strong>
                                        <span class="small text-muted" id="gpsHelperText">
                                            Sistem otomatis mengunci koordinat tempat Anda saat ini agar rute kurir dan ongkos kirim dihitung 100% akurat.
                                        </span>
                                    </div>
                                </div>
                                <div class="d-flex align-items-center gap-1">
                                    <button type="button" class="btn btn-sm btn-success fw-bold px-3 shadow-sm d-flex align-items-center gap-1" id="btnTriggerGps" onclick="useCurrentLocation(true)">
                                        <i class="fas fa-crosshairs"></i> <span id="btnTriggerGpsText">Kunci Lokasi Saya</span>
                                    </button>
                                </div>
                            </div>
                            <!-- Status Mendeteksi GPS -->
                            <div id="gpsDetectingProgress" class="mt-2 pt-2 border-top border-success-subtle" style="display: none;">
                                <div class="d-flex align-items-center gap-2 small text-success fw-semibold">
                                    <span class="spinner-border spinner-border-sm text-success" role="status"></span>
                                    <span>Sedang mendeteksi sinyal GPS presisi perangkat Anda... (Harap izinkan akses lokasi jika browser meminta)</span>
                                </div>
                            </div>
                            <!-- Notifikasi Alamat Terdeteksi Otomatis -->
                            <div id="gpsReverseGeocodeResult" class="mt-2 p-2 bg-white rounded border small text-dark" style="display: none;">
                                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                                    <div>
                                        <i class="fas fa-map-marked-alt text-success me-1"></i>
                                        <span class="fw-semibold">Alamat Terdeteksi:</span> <span id="gpsDetectedAddressText" class="text-muted">-</span>
                                    </div>
                                    <button type="button" class="btn btn-xs btn-outline-success py-0 px-2 rounded small fw-semibold" id="btnApplyGpsAddress" onclick="applyDetectedAddress()" style="font-size: 0.75rem;">
                                        <i class="fas fa-paste me-1"></i> Salin ke Alamat Lengkap
                                    </button>
                                </div>
                            </div>
                        </div>

                        <div class="small text-muted mb-2">
                            <i class="fas fa-info-circle text-primary me-1"></i> <strong>Rekomendasi Akurasi:</strong> Koordinat dikunci otomatis via sinyal GPS tempat Anda saat ini. Hindari menggeser pin secara manual jika Anda berada di rumah/lokasi tujuan agar rute pengiriman tidak meleset.
                        </div>

                        <div class="map-wrapper mb-2">
                            <!-- Overlay bar pencarian & tombol lokasi saya -->
                            <div class="map-control-overlay">
                                <div class="input-group input-group-sm shadow-sm bg-white rounded">
                                    <span class="input-group-text bg-white border-end-0"><i class="fas fa-search-location text-danger"></i></span>
                                    <input type="text" id="mapSearchBox" class="form-control border-start-0" placeholder="Cari nama lokasi / tempat pada peta...">
                                    <button type="button" class="btn btn-outline-secondary" onclick="searchLocationOnMap()">Cari</button>
                                </div>
                                <button type="button" class="btn btn-sm btn-light border text-success fw-semibold shadow-sm text-nowrap" onclick="useCurrentLocation(true)" title="Kunci ulang titik koordinat ke lokasi GPS Anda">
                                    <i class="fas fa-crosshairs me-1 text-danger"></i> Lokasi Saya
                                </button>
                            </div>
                            <div id="mapContainer"></div>
                        </div>

                        <!-- Status Titik Koordinat & Akurasi -->
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 p-2 bg-light rounded border">
                            <div class="small d-flex flex-wrap align-items-center gap-1">
                                <span class="fw-bold text-dark"><i class="fas fa-map-pin text-danger me-1"></i> Koordinat Terpilih:</span>
                                <span id="coordDisplay" class="font-monospace text-primary fw-bold ms-1">Mendeteksi...</span>
                                <span id="coordAccuracyBadge" class="badge bg-success-subtle text-success border border-success small ms-1" style="display: none;"></span>
                            </div>
                            <div class="d-flex align-items-center gap-2">
                                <span class="badge bg-success-subtle text-success small" id="pinStatusBadge">
                                    <i class="fas fa-spinner fa-spin me-1"></i> Menyiapkan GPS...
                                </span>
                                <button type="button" id="btnRestoreGps" class="btn btn-xs btn-outline-success py-0 px-2 rounded small fw-semibold" style="display: none; font-size: 0.75rem;" onclick="restoreGpsPoint()" title="Kembalikan titik pin ke lokasi GPS akurat">
                                    <i class="fas fa-undo me-1"></i> Balik ke GPS
                                </button>
                            </div>
                        </div>

                        <!-- 5. OPSI ALAMAT UTAMA -->
                        <div class="mt-4 pt-2 border-top">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="is_default" id="modalIsDefault" value="1">
                                <label class="form-check-label small fw-semibold text-dark" for="modalIsDefault">
                                    Jadikan sebagai alamat pengiriman utama toko
                                </label>
                            </div>
                        </div>
                    </div>

                    <div class="modal-footer bg-light py-2">
                        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-success btn-sm fw-bold px-4 shadow-sm" id="btnSaveAddress">
                            <i class="fas fa-save me-1"></i> Simpan Alamat
                        </button>
                    </div>
                </form>
            </div>
        </div>

    </div> <!-- End customer-content-area -->

    <script>
        // Data Wilayah Cache & State GPS Presisi
        let provincesCache = [];
        let currentMap = null;
        let currentMarker = null;
        let isGoogleMap = false;
        let lastAccurateGps = null;
        let gpsAccuracyCircle = null;
        let detectedLocationDetails = null;

        // Koordinat default awal (Pusat Lombok Timur - Dames Damai: -8.5833, 116.5333)
        const DEFAULT_LAT = -8.5833;
        const DEFAULT_LNG = 116.5333;

        document.addEventListener('DOMContentLoaded', function() {
            loadProvinces();
            initShopeeSearch();

            // Refresh ukuran peta setiap kali modal dibuka & trigger auto-GPS
            const addressModalEl = document.getElementById('addressModal');
            addressModalEl.addEventListener('shown.bs.modal', function () {
                initOrResizeMap();
                // Jika titik masih default atau pengguna baru buka modal tambah, kunci GPS otomatis
                const latCurrent = parseFloat(document.getElementById('inputLatitude').value);
                const addressId = parseInt(document.getElementById('modalAddressId').value || 0, 10);
                if (addressId === 0 || isNaN(latCurrent) || Math.abs(latCurrent - DEFAULT_LAT) < 0.0001) {
                    useCurrentLocation(false);
                }
            });
        });

        // ======================================================
        // 1. Inisialisasi Peta Interaktif (Google Maps / Leaflet)
        // ======================================================
        function initOrResizeMap() {
            const latVal = parseFloat(document.getElementById('inputLatitude').value) || DEFAULT_LAT;
            const lngVal = parseFloat(document.getElementById('inputLongitude').value) || DEFAULT_LNG;
            const isDefaultCoord = (Math.abs(latVal - DEFAULT_LAT) < 0.0001 && Math.abs(lngVal - DEFAULT_LNG) < 0.0001);
            const initialZoom = isDefaultCoord ? 15 : 18;

            if (!currentMap) {
                // Prioritaskan Google Maps jika API Key tersedia
                if (typeof google !== 'undefined' && google.maps) {
                    initGoogleMap(latVal, lngVal, initialZoom);
                } else {
                    initLeafletMap(latVal, lngVal, initialZoom);
                }
            } else {
                if (isGoogleMap) {
                    google.maps.event.trigger(currentMap, 'resize');
                    currentMap.setCenter({ lat: latVal, lng: lngVal });
                    currentMap.setZoom(initialZoom);
                    if (currentMarker) currentMarker.setPosition({ lat: latVal, lng: lngVal });
                } else {
                    currentMap.invalidateSize();
                    currentMap.setView([latVal, lngVal], initialZoom);
                    if (currentMarker) currentMarker.setLatLng([latVal, lngVal]);
                }
            }
            updateCoordDisplay(latVal, lngVal, lastAccurateGps ? 'gps' : 'saved');
        }

        // Inisialisasi Google Map
        function initGoogleMap(lat, lng, zoomLevel = 18) {
            isGoogleMap = true;
            document.getElementById('mapModeBadge').innerHTML = '<i class="fab fa-google text-danger me-1"></i> Google Maps Mode';

            const center = { lat: lat, lng: lng };
            currentMap = new google.maps.Map(document.getElementById('mapContainer'), {
                center: center,
                zoom: zoomLevel,
                mapTypeControl: false,
                streetViewControl: false,
                fullscreenControl: false
            });

            currentMarker = new google.maps.Marker({
                position: center,
                map: currentMap,
                draggable: true,
                animation: google.maps.Animation.DROP,
                title: "Titik Lokasi Pengiriman Rumah"
            });

            currentMarker.addListener('dragend', function() {
                const pos = currentMarker.getPosition();
                handleManualPinAdjustment(pos.lat(), pos.lng());
            });

            currentMap.addListener('click', function(e) {
                currentMarker.setPosition(e.latLng);
                handleManualPinAdjustment(e.latLng.lat(), e.latLng.lng());
            });

            // Google Places Autocomplete untuk kotak pencarian
            if (google.maps.places) {
                const input = document.getElementById('mapSearchBox');
                const autocomplete = new google.maps.places.Autocomplete(input, {
                    componentRestrictions: { country: 'id' }
                });
                autocomplete.bindTo('bounds', currentMap);
                autocomplete.addListener('place_changed', function() {
                    const place = autocomplete.getPlace();
                    if (!place.geometry || !place.geometry.location) return;
                    currentMap.setCenter(place.geometry.location);
                    currentMap.setZoom(18);
                    currentMarker.setPosition(place.geometry.location);
                    setCoordinates(place.geometry.location.lat(), place.geometry.location.lng(), 'search');
                });
            }
        }

        // Inisialisasi Leaflet Map (Fallback Tanpa Key)
        function initLeafletMap(lat, lng, zoomLevel = 18) {
            isGoogleMap = false;
            document.getElementById('mapModeBadge').innerHTML = '<i class="fas fa-satellite-dish me-1"></i> Peta Presisi GPS Terhubung';

            currentMap = L.map('mapContainer').setView([lat, lng], zoomLevel);

            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                maxZoom: 19,
                attribution: '&copy; OpenStreetMap'
            }).addTo(currentMap);

            currentMarker = L.marker([lat, lng], { draggable: true }).addTo(currentMap);

            currentMarker.on('dragend', function(e) {
                const pos = e.target.getLatLng();
                handleManualPinAdjustment(pos.lat, pos.lng);
            });

            currentMap.on('click', function(e) {
                currentMarker.setLatLng(e.latlng);
                handleManualPinAdjustment(e.latlng.lat, e.latlng.lng);
            });
        }

        // Penanganan jika pengguna tidak sengaja menggeser pin manual
        function handleManualPinAdjustment(lat, lng) {
            setCoordinates(lat, lng, 'manual');
            const restoreBtn = document.getElementById('btnRestoreGps');
            if (restoreBtn && lastAccurateGps) {
                restoreBtn.style.display = 'inline-block';
            }
            const helperText = document.getElementById('gpsHelperText');
            if (helperText) {
                helperText.innerHTML = `<span class="text-warning-emphasis fw-semibold"><i class="fas fa-exclamation-triangle me-1"></i> Titik pin diubah secara manual.</span> Jika Anda sedang di rumah/lokasi pengiriman, disarankan klik tombol <strong>"Kunci Lokasi Saya"</strong> atau <strong>"Balik ke GPS"</strong> agar perhitungan rute kurir tidak meleset.`;
            }
        }

        // Kembalikan titik pin ke lokasi GPS akurat
        function restoreGpsPoint() {
            if (!lastAccurateGps) {
                useCurrentLocation(true);
                return;
            }
            const { lat, lng, accuracy } = lastAccurateGps;
            setCoordinates(lat, lng, 'gps', accuracy);

            if (isGoogleMap && currentMap) {
                currentMap.setCenter({ lat: lat, lng: lng });
                currentMap.setZoom(18);
                if (currentMarker) currentMarker.setPosition({ lat: lat, lng: lng });
            } else if (currentMap) {
                currentMap.setView([lat, lng], 18);
                if (currentMarker) currentMarker.setLatLng([lat, lng]);
            }

            const restoreBtn = document.getElementById('btnRestoreGps');
            if (restoreBtn) restoreBtn.style.display = 'none';

            const helperText = document.getElementById('gpsHelperText');
            if (helperText) {
                helperText.innerHTML = `<span class="text-success fw-bold"><i class="fas fa-check-circle me-1"></i> Titik telah dipulihkan ke posisi GPS akurat (Akurasi: ±${accuracy} meter).</span>`;
            }
        }

        function setCoordinates(lat, lng, source = 'manual', accuracy = null) {
            document.getElementById('inputLatitude').value = parseFloat(lat).toFixed(7);
            document.getElementById('inputLongitude').value = parseFloat(lng).toFixed(7);
            updateCoordDisplay(lat, lng, source, accuracy);
        }

        function updateCoordDisplay(lat, lng, source = 'manual', accuracy = null) {
            const text = `${parseFloat(lat).toFixed(6)}, ${parseFloat(lng).toFixed(6)}`;
            document.getElementById('coordDisplay').innerText = text;

            const badge = document.getElementById('pinStatusBadge');
            const accBadge = document.getElementById('coordAccuracyBadge');

            if (source === 'gps') {
                if (badge) {
                    badge.className = 'badge bg-success small';
                    badge.innerHTML = '<i class="fas fa-satellite-dish me-1"></i> GPS Otomatis Terkunci';
                }
                if (accBadge) {
                    accBadge.style.display = 'inline-block';
                    accBadge.className = 'badge bg-success-subtle text-success border border-success small ms-1';
                    accBadge.innerHTML = `<i class="fas fa-bullseye me-1"></i> Akurasi: ±${accuracy || 10}m`;
                }
            } else if (source === 'saved') {
                if (badge) {
                    badge.className = 'badge bg-success-subtle text-success border border-success small';
                    badge.innerHTML = '<i class="fas fa-check-circle me-1"></i> Titik Tersimpan';
                }
                if (accBadge) {
                    accBadge.style.display = 'none';
                }
            } else {
                if (badge) {
                    badge.className = 'badge bg-warning text-dark small';
                    badge.innerHTML = '<i class="fas fa-hand-pointer me-1"></i> Pin Digeser Manual';
                }
                if (accBadge) {
                    accBadge.style.display = 'none';
                }
            }
        }

        // ======================================================
        // Fitur Utama: Kunci Titik Lokasi Presisi Otomatis (GPS)
        // ======================================================
        function useCurrentLocation(isUserClick = false) {
            if (!navigator.geolocation) {
                if (isUserClick) alert('Fitur Geolocation tidak didukung oleh browser Anda.');
                return;
            }

            const badge = document.getElementById('pinStatusBadge');
            const progressEl = document.getElementById('gpsDetectingProgress');
            const helperText = document.getElementById('gpsHelperText');
            const btnTrigger = document.getElementById('btnTriggerGpsText');
            const restoreBtn = document.getElementById('btnRestoreGps');

            if (progressEl) progressEl.style.display = 'block';
            if (badge) {
                badge.className = 'badge bg-primary text-white small';
                badge.innerHTML = '<i class="fas fa-satellite fa-spin me-1"></i> Mengunci Sinyal GPS...';
            }
            if (btnTrigger) btnTrigger.innerText = 'Mendeteksi...';

            // Opsi GPS Presisi Tinggi (Hardware GPS tanpa cache usang)
            const geoOptionsHigh = {
                enableHighAccuracy: true,
                timeout: 12000,
                maximumAge: 0
            };

            const handleSuccess = function(pos) {
                if (progressEl) progressEl.style.display = 'none';
                if (btnTrigger) btnTrigger.innerText = 'Kunci Lokasi Saya';

                const lat = pos.coords.latitude;
                const lng = pos.coords.longitude;
                const accuracy = Math.round(pos.coords.accuracy || 10);

                lastAccurateGps = { lat, lng, accuracy };

                // Set koordinat presisi 7 desimal
                setCoordinates(lat, lng, 'gps', accuracy);

                // Zoom mendalam ke level 18 (Street & House Level) agar pengguna melihat jalan & atap rumah persis
                if (isGoogleMap && currentMap) {
                    currentMap.setCenter({ lat: lat, lng: lng });
                    currentMap.setZoom(18);
                    if (currentMarker) currentMarker.setPosition({ lat: lat, lng: lng });

                    if (gpsAccuracyCircle) gpsAccuracyCircle.setMap(null);
                    gpsAccuracyCircle = new google.maps.Circle({
                        map: currentMap,
                        center: { lat: lat, lng: lng },
                        radius: Math.max(accuracy, 12),
                        strokeColor: '#198754',
                        fillColor: '#198754',
                        fillOpacity: 0.16,
                        strokeWeight: 2
                    });
                } else if (currentMap) {
                    currentMap.setView([lat, lng], 18);
                    if (currentMarker) currentMarker.setLatLng([lat, lng]);

                    if (gpsAccuracyCircle) currentMap.removeLayer(gpsAccuracyCircle);
                    gpsAccuracyCircle = L.circle([lat, lng], {
                        radius: Math.max(accuracy, 12),
                        color: '#198754',
                        fillColor: '#198754',
                        fillOpacity: 0.16,
                        weight: 2
                    }).addTo(currentMap);
                }

                if (helperText) {
                    helperText.innerHTML = `<span class="text-success fw-bold"><i class="fas fa-check-circle me-1"></i> Lokasi GPS Berhasil Dikunci Otomatis (Akurasi: ±${accuracy} meter).</span> Titik ini menjamin kalkulasi ongkir kebun Dames Damai 100% presisi.`;
                }

                if (restoreBtn) restoreBtn.style.display = 'none';

                // Lakukan reverse geocoding untuk deteksi alamat otomatis
                reverseGeocodeGps(lat, lng);
            };

            const handleError = function(err) {
                // Fallback: Jika High-Accuracy timeout (misal di laptop kantor/PC tanpa chip GPS satelit),
                // coba satu kali lagi dengan network/WiFi triangulation
                if (err.code === 3 || err.code === 2) {
                    navigator.geolocation.getCurrentPosition(
                        handleSuccess,
                        function(finalErr) {
                            if (progressEl) progressEl.style.display = 'none';
                            if (btnTrigger) btnTrigger.innerText = 'Kunci Lokasi Saya';
                            if (badge) {
                                badge.className = 'badge bg-warning text-dark small';
                                badge.innerHTML = '<i class="fas fa-exclamation-triangle me-1"></i> GPS Lemah';
                            }
                            if (helperText) {
                                helperText.innerHTML = '<span class="text-warning-emphasis"><i class="fas fa-info-circle me-1"></i> Sinyal GPS lemah / belum terdeteksi.</span> Pastikan Anda memberikan izin akses lokasi pada browser.';
                            }
                            if (isUserClick) {
                                alert('Tidak dapat mendeteksi sinyal GPS presisi: ' + finalErr.message + '.\nSilakan pastikan izin lokasi (Location Permission) telah diaktifkan di browser Anda.');
                            }
                        },
                        { enableHighAccuracy: false, timeout: 8000, maximumAge: 60000 }
                    );
                } else {
                    if (progressEl) progressEl.style.display = 'none';
                    if (btnTrigger) btnTrigger.innerText = 'Kunci Lokasi Saya';
                    if (badge) {
                        badge.className = 'badge bg-warning text-dark small';
                        badge.innerHTML = '<i class="fas fa-ban me-1"></i> Izin Lokasi Ditolak';
                    }
                    if (helperText) {
                        helperText.innerHTML = '<span class="text-danger"><i class="fas fa-lock me-1"></i> Akses lokasi belum diizinkan.</span> Silakan klik ikon gembok/pengaturan situs di bilah alamat browser lalu izinkan lokasi.';
                    }
                    if (isUserClick) {
                        alert('Akses lokasi ditolak oleh browser. Silakan aktifkan izin lokasi agar titik pengiriman dapat terdeteksi otomatis.');
                    }
                }
            };

            navigator.geolocation.getCurrentPosition(handleSuccess, handleError, geoOptionsHigh);
        }

        // Reverse Geocoding via Nominatim OpenStreetMap untuk pengisian nama jalan/dusun otomatis
        async function reverseGeocodeGps(lat, lng) {
            try {
                const url = `https://nominatim.openstreetmap.org/reverse?format=json&lat=${lat}&lon=${lng}&zoom=18&addressdetails=1`;
                const res = await fetch(url, { headers: { 'Accept-Language': 'id' } });
                const data = await res.json();
                if (data && data.address) {
                    const addr = data.address;
                    const road = addr.road || addr.residential || addr.neighbourhood || addr.suburb || addr.hamlet || '';
                    const village = addr.village || addr.suburb || '';
                    const district = addr.city_district || addr.district || '';
                    const regency = addr.county || addr.city || '';
                    const postcode = addr.postcode || '';

                    let parts = [];
                    if (road) parts.push(road);
                    if (village) parts.push('Desa/Kel. ' + village);
                    if (district) parts.push('Kec. ' + district);
                    if (regency) parts.push(regency);

                    const displayStr = parts.join(', ') || data.display_name;
                    detectedLocationDetails = { road, village, district, regency, postcode, displayStr };

                    const resBox = document.getElementById('gpsReverseGeocodeResult');
                    const resText = document.getElementById('gpsDetectedAddressText');
                    if (resBox && resText) {
                        resText.innerText = displayStr;
                        resBox.style.display = 'block';
                    }

                    // Jika alamat lengkap pada form masih kosong, otomatis isi dengan nama jalan terdeteksi
                    const alamatInput = document.getElementById('modalAlamatLengkap');
                    if (alamatInput && !alamatInput.value.trim() && road) {
                        alamatInput.value = road + (village ? ', ' + village : '');
                    }

                    // Jika kode pos pada form masih kosong, isi dengan kode pos terdeteksi
                    const kodeposInput = document.getElementById('modalKodePos');
                    if (kodeposInput && !kodeposInput.value.trim() && postcode) {
                        kodeposInput.value = postcode;
                    }
                }
            } catch (e) {
                console.warn("Reverse geocode notice:", e);
            }
        }

        function applyDetectedAddress() {
            if (!detectedLocationDetails || !detectedLocationDetails.displayStr) return;
            const alamatInput = document.getElementById('modalAlamatLengkap');
            if (alamatInput) {
                alamatInput.value = detectedLocationDetails.displayStr;
                alamatInput.focus();
            }
        }

        // Pencarian Lokasi di Peta
        async function searchLocationOnMap() {
            const query = document.getElementById('mapSearchBox').value.trim();
            if (!query) return;

            try {
                const res = await fetch(`https://nominatim.openstreetmap.org/search?format=json&q=${encodeURIComponent(query + ', Indonesia')}&limit=1`);
                const data = await res.json();
                if (data && data.length > 0) {
                    const lat = parseFloat(data[0].lat);
                    const lng = parseFloat(data[0].lon);
                    setCoordinates(lat, lng);

                    if (isGoogleMap) {
                        currentMap.setCenter({ lat: lat, lng: lng });
                        currentMap.setZoom(16);
                        currentMarker.setPosition({ lat: lat, lng: lng });
                    } else {
                        currentMap.setView([lat, lng], 16);
                        currentMarker.setLatLng([lat, lng]);
                    }
                } else {
                    alert('Lokasi tidak ditemukan pada peta. Silakan geser pin langsung ke titik rumah Anda.');
                }
            } catch (e) {
                console.error("Map geocode error:", e);
            }
        }

        // ======================================================
        // 2. Cascading Dropdown Wilayah Bertingkat (Syarat 1)
        // ======================================================
        async function loadProvinces(selectedId = null) {
            const select = document.getElementById('selectProvinsi');
            const loader = document.getElementById('loadingProv');
            loader.style.display = 'inline-block';

            try {
                if (provincesCache.length === 0) {
                    const res = await fetch('../api/wilayah.php?action=provinces');
                    const json = await res.json();
                    if (json.success) {
                        provincesCache = json.data;
                    }
                }

                select.innerHTML = '<option value="">-- Pilih Provinsi --</option>';
                provincesCache.forEach(p => {
                    const opt = document.createElement('option');
                    opt.value = p.id;
                    opt.textContent = p.name;
                    if (selectedId && String(p.id) === String(selectedId)) {
                        opt.selected = true;
                    }
                    select.appendChild(opt);
                });
            } catch (e) {
                console.error("Failed to load provinces:", e);
            } finally {
                loader.style.display = 'none';
            }
        }

        async function onProvinceChange(selectedRegId = null) {
            const provId = document.getElementById('selectProvinsi').value;
            const regSelect = document.getElementById('selectKabupaten');
            const distSelect = document.getElementById('selectKecamatan');
            const villSelect = document.getElementById('selectDesa');
            const loader = document.getElementById('loadingReg');

            // Reset child dropdowns
            regSelect.innerHTML = '<option value="">-- Pilih Kabupaten/Kota --</option>';
            regSelect.disabled = true;
            distSelect.innerHTML = '<option value="">-- Pilih Kecamatan --</option>';
            distSelect.disabled = true;
            villSelect.innerHTML = '<option value="">-- Pilih Desa/Kelurahan --</option>';
            villSelect.disabled = true;

            if (!provId) return;

            loader.style.display = 'inline-block';
            try {
                const res = await fetch(`../api/wilayah.php?action=regencies&province_id=${encodeURIComponent(provId)}`);
                const json = await res.json();
                if (json.success && json.data.length > 0) {
                    regSelect.disabled = false;
                    json.data.forEach(r => {
                        const opt = document.createElement('option');
                        opt.value = r.id;
                        opt.textContent = r.name;
                        if (selectedRegId && String(r.id) === String(selectedRegId)) {
                            opt.selected = true;
                        }
                        regSelect.appendChild(opt);
                    });
                }
            } catch (e) {
                console.error("Failed to load regencies:", e);
            } finally {
                loader.style.display = 'none';
            }
        }

        async function onRegencyChange(selectedDistId = null) {
            const regId = document.getElementById('selectKabupaten').value;
            const distSelect = document.getElementById('selectKecamatan');
            const villSelect = document.getElementById('selectDesa');
            const loader = document.getElementById('loadingDist');

            distSelect.innerHTML = '<option value="">-- Pilih Kecamatan --</option>';
            distSelect.disabled = true;
            villSelect.innerHTML = '<option value="">-- Pilih Desa/Kelurahan --</option>';
            villSelect.disabled = true;

            if (!regId) return;

            loader.style.display = 'inline-block';
            try {
                const res = await fetch(`../api/wilayah.php?action=districts&regency_id=${encodeURIComponent(regId)}`);
                const json = await res.json();
                if (json.success && json.data.length > 0) {
                    distSelect.disabled = false;
                    json.data.forEach(d => {
                        const opt = document.createElement('option');
                        opt.value = d.id;
                        opt.textContent = d.name;
                        if (selectedDistId && String(d.id) === String(selectedDistId)) {
                            opt.selected = true;
                        }
                        distSelect.appendChild(opt);
                    });
                }
            } catch (e) {
                console.error("Failed to load districts:", e);
            } finally {
                loader.style.display = 'none';
            }
        }

        async function onDistrictChange(selectedVillId = null) {
            const distId = document.getElementById('selectKecamatan').value;
            const villSelect = document.getElementById('selectDesa');
            const loader = document.getElementById('loadingVill');

            villSelect.innerHTML = '<option value="">-- Pilih Desa/Kelurahan --</option>';
            villSelect.disabled = true;

            if (!distId) return;

            loader.style.display = 'inline-block';
            try {
                const res = await fetch(`../api/wilayah.php?action=villages&district_id=${encodeURIComponent(distId)}`);
                const json = await res.json();
                if (json.success && json.data.length > 0) {
                    villSelect.disabled = false;
                    json.data.forEach(v => {
                        const opt = document.createElement('option');
                        opt.value = v.id;
                        opt.textContent = v.name;
                        opt.setAttribute('data-postal', v.postal_code || '');
                        if (selectedVillId && String(v.id) === String(selectedVillId)) {
                            opt.selected = true;
                        }
                        villSelect.appendChild(opt);
                    });
                }
            } catch (e) {
                console.error("Failed to load villages:", e);
            } finally {
                loader.style.display = 'none';
            }
        }

        function onVillageChange() {
            const villSelect = document.getElementById('selectDesa');
            const opt = villSelect.options[villSelect.selectedIndex];
            if (opt) {
                const postal = opt.getAttribute('data-postal') || '';
                const postalInput = document.getElementById('modalKodePos');
                if (postal) {
                    postalInput.value = postal;
                }
            }
        }

        // ======================================================
        // 3. Pencarian Cepat Wilayah Ala Shopee (Requirement 2)
        // ======================================================
        let searchDebounceTimer = null;

        function initShopeeSearch() {
            const input = document.getElementById('shopeeSearchInput');
            const resultsBox = document.getElementById('shopeeSearchResults');

            input.addEventListener('input', function() {
                const q = this.value.trim();
                clearTimeout(searchDebounceTimer);

                if (q.length < 2) {
                    resultsBox.style.display = 'none';
                    return;
                }

                searchDebounceTimer = setTimeout(async function() {
                    try {
                        const res = await fetch(`../api/wilayah.php?action=search&q=${encodeURIComponent(q)}`);
                        const json = await res.json();

                        if (json.success && json.data.length > 0) {
                            resultsBox.innerHTML = '';
                            json.data.forEach(item => {
                                const div = document.createElement('div');
                                div.className = 'shopee-search-item';
                                div.innerHTML = `<strong>${item.village_name}</strong>, Kec. ${item.district_name}, ${item.regency_name}, ${item.province_name} ${item.postal_code ? `<span class="badge bg-light text-dark border ms-1 font-monospace">${item.postal_code}</span>` : ''}`;
                                div.onclick = function() {
                                    selectShopeeItem(item);
                                };
                                resultsBox.appendChild(div);
                            });
                            resultsBox.style.display = 'block';
                        } else {
                            resultsBox.innerHTML = '<div class="p-3 text-muted text-center small">Wilayah tidak ditemukan. Gunakan dropdown di bawah.</div>';
                            resultsBox.style.display = 'block';
                        }
                    } catch (e) {
                        console.error("Search error:", e);
                    }
                }, 300);
            });

            // Tutup pencarian jika klik di luar
            document.addEventListener('click', function(e) {
                if (!e.target.closest('.shopee-search-box')) {
                    resultsBox.style.display = 'none';
                }
            });
        }

        async function selectShopeeItem(item) {
            document.getElementById('shopeeSearchResults').style.display = 'none';
            document.getElementById('shopeeSearchInput').value = `${item.village_name}, ${item.district_name}, ${item.regency_name}`;

            // Set dropdown berantai secara otomatis
            await loadProvinces(item.province_id);
            await onProvinceChange(item.regency_id);
            await onRegencyChange(item.district_id);
            await onDistrictChange(item.village_id);

            if (item.postal_code) {
                document.getElementById('modalKodePos').value = item.postal_code;
            }

            // Arahkan pencarian peta ke wilayah tersebut jika pin belum ditentukan
            const mapQuery = `${item.village_name}, ${item.district_name}, ${item.regency_name}, ${item.province_name}`;
            document.getElementById('mapSearchBox').value = mapQuery;
            searchLocationOnMap();
        }

        function clearShopeeSearch() {
            document.getElementById('shopeeSearchInput').value = '';
            document.getElementById('shopeeSearchResults').style.display = 'none';
        }

        // ======================================================
        // 4. Buka Modal Tambah & Edit Alamat
        // ======================================================
        function openAddressModal() {
            document.getElementById('modalAddressId').value = '0';
            document.getElementById('modalAddressTitle').innerHTML = '<i class="fas fa-map-marker-alt me-2"></i> Tambah Alamat Pengiriman Baru';
            document.getElementById('modalNamaPenerima').value = '<?= htmlspecialchars($_SESSION['customer_name'] ?? '') ?>';
            document.getElementById('modalNomorWhatsapp').value = '<?= htmlspecialchars($_SESSION['customer_phone'] ?? '') ?>';
            document.getElementById('modalKodePos').value = '';
            document.getElementById('modalAlamatLengkap').value = '';
            document.getElementById('modalPatokan').value = '';
            document.getElementById('modalKeterangan').value = '';
            document.getElementById('modalIsDefault').checked = false;
            document.getElementById('shopeeSearchInput').value = '';

            // Reset state GPS & bantuan
            lastAccurateGps = null;
            detectedLocationDetails = null;
            if (gpsAccuracyCircle && currentMap) {
                if (isGoogleMap) gpsAccuracyCircle.setMap(null);
                else currentMap.removeLayer(gpsAccuracyCircle);
                gpsAccuracyCircle = null;
            }
            const resBox = document.getElementById('gpsReverseGeocodeResult');
            if (resBox) resBox.style.display = 'none';
            const restoreBtn = document.getElementById('btnRestoreGps');
            if (restoreBtn) restoreBtn.style.display = 'none';

            const helperText = document.getElementById('gpsHelperText');
            if (helperText) {
                helperText.innerHTML = 'Sistem sedang mendeteksi koordinat tempat Anda saat ini secara otomatis via GPS agar perhitungan ongkos kirim presisi.';
            }

            // Default ke Lombok Timur jika awal, lalu picu deteksi GPS otomatis
            setCoordinates(DEFAULT_LAT, DEFAULT_LNG, 'manual');
            loadProvinces('52').then(() => {
                onProvinceChange('52.03').then(() => {
                    onRegencyChange();
                });
            });

            // Langsung picu GPS otomatis
            setTimeout(() => useCurrentLocation(false), 350);
        }

        async function editAddressModal(addr) {
            document.getElementById('modalAddressId').value = addr.id;
            document.getElementById('modalAddressTitle').innerHTML = '<i class="fas fa-edit me-2"></i> Edit Alamat Pengiriman';
            document.getElementById('modalNamaPenerima').value = addr.nama_penerima || addr.recipient_name || '';
            document.getElementById('modalNomorWhatsapp').value = addr.nomor_whatsapp || addr.whatsapp || '';
            document.getElementById('modalKodePos').value = addr.kode_pos || addr.postal_code || '';
            document.getElementById('modalAlamatLengkap').value = addr.alamat_lengkap || addr.full_address || '';
            document.getElementById('modalPatokan').value = addr.patokan_lokasi || addr.address_landmark || '';
            document.getElementById('modalKeterangan').value = addr.keterangan_tambahan || addr.courier_notes || '';
            document.getElementById('modalIsDefault').checked = (addr.is_default == 1 || addr.is_primary == 1);
            document.getElementById('shopeeSearchInput').value = '';

            // Reset state GPS
            lastAccurateGps = null;
            detectedLocationDetails = null;
            if (gpsAccuracyCircle && currentMap) {
                if (isGoogleMap) gpsAccuracyCircle.setMap(null);
                else currentMap.removeLayer(gpsAccuracyCircle);
                gpsAccuracyCircle = null;
            }
            const resBox = document.getElementById('gpsReverseGeocodeResult');
            if (resBox) resBox.style.display = 'none';
            const restoreBtn = document.getElementById('btnRestoreGps');
            if (restoreBtn) restoreBtn.style.display = 'none';

            // Set koordinat tersimpan
            const lat = parseFloat(addr.latitude);
            const lng = parseFloat(addr.longitude);
            const hasValidCoord = (!isNaN(lat) && !isNaN(lng) && Math.abs(lat - DEFAULT_LAT) > 0.0001);

            const helperText = document.getElementById('gpsHelperText');
            if (hasValidCoord) {
                setCoordinates(lat, lng, 'saved');
                if (helperText) {
                    helperText.innerHTML = `Koordinat tersimpan saat ini: <strong>${lat.toFixed(6)}, ${lng.toFixed(6)}</strong>. Jika Anda sedang di rumah/lokasi pengiriman ini, klik tombol <strong>"Kunci Lokasi Saya"</strong> untuk menyinkronkan ke titik GPS akurat.`;
                }
            } else {
                setCoordinates(DEFAULT_LAT, DEFAULT_LNG, 'manual');
                if (helperText) {
                    helperText.innerHTML = 'Koordinat belum tersimpan presisi. Sistem otomatis mengunci lokasi Anda via GPS...';
                }
                // Auto trigger GPS jika belum ada koordinat presisi
                setTimeout(() => useCurrentLocation(false), 350);
            }

            // Muat rantai wilayah bertingkat
            const provId = addr.province_id || '52';
            const regId  = addr.regency_id || '52.03';
            const distId = addr.district_id || null;
            const villId = addr.village_id || null;

            await loadProvinces(provId);
            await onProvinceChange(regId);
            if (distId) {
                await onRegencyChange(distId);
                if (villId) {
                    await onDistrictChange(villId);
                }
            }
        }

        // ======================================================
        // 5. Validasi Form Sebelum Disubmit (Syarat 5)
        // ======================================================
        function validateAddressForm() {
            const prov = document.getElementById('selectProvinsi').value;
            const reg  = document.getElementById('selectKabupaten').value;
            const dist = document.getElementById('selectKecamatan').value;
            const vill = document.getElementById('selectDesa').value;
            const phone = document.getElementById('modalNomorWhatsapp').value.trim();
            const address = document.getElementById('modalAlamatLengkap').value.trim();
            const lat = document.getElementById('inputLatitude').value;
            const lng = document.getElementById('inputLongitude').value;

            if (!prov || !reg || !dist || !vill) {
                alert('Peringatan: Seluruh data wilayah (Provinsi, Kabupaten/Kota, Kecamatan, dan Desa/Kelurahan) wajib dipilih secara bertingkat.');
                return false;
            }

            if (!phone.match(/^08[0-9]{8,12}$/)) {
                alert('Peringatan: Nomor WhatsApp harus format nomor seluler Indonesia yang valid (Diawali 08, minimal 10 digit).');
                document.getElementById('modalNomorWhatsapp').focus();
                return false;
            }

            if (!address) {
                alert('Peringatan: Alamat lengkap (nama jalan, nomor rumah, atau dusun) tidak boleh kosong.');
                document.getElementById('modalAlamatLengkap').focus();
                return false;
            }

            if (!lat || !lng) {
                alert('Peringatan: Silakan klik peta atau geser pin merah untuk menentukan titik lokasi rumah Anda.');
                return false;
            }

            return true;
        }

        // ======================================================
        // 6. Kalkulator Estimasi Ongkos Kirim Interaktif Mandiri
        // ======================================================
        const activeFleetSchemes = <?= json_encode($fleetSchemes, JSON_UNESCAPED_UNICODE) ?>;
        const maxShippingDistance = <?= (float) $maxDistanceKm ?>;

        function runClientShippingCalculator() {
            const qtyInput = document.getElementById('calcQtyInput');
            const distInput = document.getElementById('calcDistanceInput');
            if (!qtyInput || !distInput) return;

            const badgeScheme = document.getElementById('calcSchemeBadge');
            const resCost = document.getElementById('calcResultCost');
            const formulaText = document.getElementById('calcFormulaText');
            const armadaText = document.getElementById('calcArmadaText');

            let qty = parseInt(qtyInput.value, 10) || 0;
            let dist = parseFloat(distInput.value) || 0.0;

            if (qty <= 0) {
                alert('Jumlah bibit minimal 1 pohon.');
                return;
            }

            if (dist > maxShippingDistance) {
                badgeScheme.className = 'badge bg-warning text-dark';
                badgeScheme.innerText = 'Luar Jangkauan (> ' + maxShippingDistance + ' km)';
                resCost.className = 'fw-bold text-warning mb-0';
                resCost.innerText = 'Konfirmasi Admin';
                formulaText.innerHTML = 'Jarak lokasi Anda melebihi jangkauan kurir reguler (' + maxShippingDistance + ' km). Ongkir akan dinegosiasikan langsung oleh admin via WA.';
                armadaText.innerHTML = '<i class="fab fa-whatsapp text-success me-1"></i> Hubungi Admin BaleBibit untuk penjadwalan khusus.';
                return;
            }

            // Cari skema yang cocok
            let matched = null;
            for (let s of activeFleetSchemes) {
                let minQ = parseInt(s.min_qty, 10);
                let maxQ = s.max_qty !== null ? parseInt(s.max_qty, 10) : null;
                if (qty >= minQ && (maxQ === null || qty <= maxQ)) {
                    matched = s;
                    break;
                }
            }

            if (!matched) {
                badgeScheme.className = 'badge bg-secondary';
                badgeScheme.innerText = 'Skema Tidak Ditemukan';
                resCost.innerText = 'Hubungi Admin';
                formulaText.innerText = 'Jumlah bibit ini memerlukan konfirmasi admin.';
                armadaText.innerText = '-';
                return;
            }

            badgeScheme.className = 'badge bg-success';
            badgeScheme.innerText = matched.nama_tingkatan;
            armadaText.innerHTML = '<i class="fas fa-truck-pickup text-success me-1"></i> Jenis Armada: <strong>' + (matched.armada || 'Kurir Kebun') + '</strong>';

            const tipe = matched.tipe_hitung;
            const rate = parseInt(matched.tarif_satuan, 10) || 0;
            const minTarif = parseInt(matched.tarif_minimum, 10) || 0;
            const radius = matched.max_radius_km !== null ? parseFloat(matched.max_radius_km) : null;
            const extraRate = parseInt(matched.tarif_lebih_per_km, 10) || 0;

            if (tipe === 'kontak_admin') {
                badgeScheme.className = 'badge bg-warning text-dark';
                resCost.className = 'fw-bold text-warning mb-0';
                resCost.innerText = 'Konfirmasi Admin';
                formulaText.innerText = 'Muatan partai besar: Biaya pengiriman dikonfirmasi langsung oleh admin via WhatsApp.';
                return;
            }

            let billableKm = Math.max(1, Math.ceil(dist));
            let baseCost = 0;
            let formulaDesc = '';

            if (tipe === 'per_bibit') {
                baseCost = qty * rate;
                formulaDesc = `${qty} bibit × Rp ${rate.toLocaleString('id-ID')} / bibit = Rp ${baseCost.toLocaleString('id-ID')}`;

                if (radius !== null && dist > radius) {
                    let extraKm = Math.ceil(dist - radius);
                    if (extraRate > 0) {
                        let extraFee = extraKm * extraRate;
                        baseCost += extraFee;
                        formulaDesc += ` + Tambahan Jarak (${extraKm} km di luar radius ${radius} km × Rp ${extraRate.toLocaleString('id-ID')} = Rp ${extraFee.toLocaleString('id-ID')})`;
                    }
                }
            } else if (tipe === 'per_km') {
                baseCost = billableKm * rate;
                formulaDesc = `${billableKm} km × Rp ${rate.toLocaleString('id-ID')} / km = Rp ${baseCost.toLocaleString('id-ID')}`;
            } else if (tipe === 'flat') {
                baseCost = rate;
                formulaDesc = `Tarif Flat = Rp ${rate.toLocaleString('id-ID')}`;
            }

            if (minTarif > 0 && baseCost < minTarif) {
                formulaDesc += ` (Dikenakan tarif minimum armada: Rp ${minTarif.toLocaleString('id-ID')})`;
                baseCost = minTarif;
            }

            resCost.className = 'fw-bold text-success mb-0 font-monospace';
            resCost.innerText = 'Rp ' + baseCost.toLocaleString('id-ID');
            formulaText.innerText = 'Perhitungan: ' + formulaDesc;
        }

        // Inisialisasi awal saat halaman dibuka & deteksi hash / tab parameter
        document.addEventListener('DOMContentLoaded', () => {
            if (typeof runClientShippingCalculator === 'function') {
                runClientShippingCalculator();
            }

            // Handler parameter tab dan hash URL
            const urlParams = new URLSearchParams(window.location.search);
            const tabParam = urlParams.get('tab');
            const hash = window.location.hash;
            if (tabParam === 'ongkir' || hash === '#ongkir' || hash === '#pills-ongkir') {
                const ongkirTabBtn = document.getElementById('pills-ongkir-tab');
                if (ongkirTabBtn && typeof bootstrap !== 'undefined' && bootstrap.Tab) {
                    bootstrap.Tab.getOrCreateInstance(ongkirTabBtn).show();
                }
            } else if (tabParam === 'address' || hash === '#address' || hash === '#pills-address') {
                const addrTabBtn = document.getElementById('pills-address-tab');
                if (addrTabBtn && typeof bootstrap !== 'undefined' && bootstrap.Tab) {
                    bootstrap.Tab.getOrCreateInstance(addrTabBtn).show();
                }
            }
        });
    </script>

<?php require_once __DIR__ . '/components/footer.php'; ?>
