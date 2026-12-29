<?php
/**
 * Halaman Checkout Pelanggan (Syarat D & E)
 * Menampilkan: Nama, No Telp, Alamat, Jarak (km), Harga Produk, Qty, Ongkir, & Total Pembayaran
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/shipping_helper.php';

$isLoggedIn = (isset($_SESSION['id_pelanggan']) && !empty($_SESSION['id_pelanggan'])) 
           || (isset($_SESSION['customer_id']) && !empty($_SESSION['customer_id']));

if (!$isLoggedIn) {
    header('Location: login.php?role=customer&redirect=checkout&msg=' . urlencode('Silakan login terlebih dahulu untuk mengakses halaman checkout.'));
    exit;
}

$db = getDBConnection();
$activeCid = intval($_SESSION['id_pelanggan'] ?? ($_SESSION['customer_id'] ?? 0));
$activeUsername = $_SESSION['username'] ?? ($_SESSION['customer_username'] ?? 'Pelanggan');

// Ambil Profil & Alamat Default Pelanggan
$custName = $_SESSION['customer_name'] ?? $activeUsername;
$custPhone = $_SESSION['customer_phone'] ?? '';
$custAddress = '';
$custLat = null;
$custLng = null;
$customerAddressList = [];

if ($db && $activeCid > 0) {
    try {
        $stA = $db->prepare("SELECT * FROM pelanggan WHERE id_pelanggan = :cid LIMIT 1");
        $stA->execute([':cid' => $activeCid]);
        $addr = $stA->fetch(PDO::FETCH_ASSOC);
        if ($addr && customerHasAddress($addr)) {
            $custName = $addr['nama_penerima'] ?: ($addr['nama_lengkap'] ?? $custName);
            $custPhone = $addr['nomor_whatsapp'] ?: $custPhone;
            $custAddress = formatCustomerFullAddress($addr);
            $custLat = $addr['latitude'] ?? null;
            $custLng = $addr['longitude'] ?? null;
            // Kompatibilitas dropdown alamat tersimpan (1 alamat utama per akun pelanggan)
            $customerAddressList = [[
                'id' => (int) $addr['id_pelanggan'],
                'nama_penerima' => $custName,
                'recipient_name' => $custName,
                'nomor_whatsapp' => $custPhone,
                'whatsapp' => $custPhone,
                'alamat_lengkap' => $addr['alamat_lengkap'] ?? '',
                'full_address' => $addr['alamat_lengkap'] ?? '',
                'desa_kelurahan' => $addr['desa_kelurahan'] ?? '',
                'kecamatan' => $addr['kecamatan'] ?? '',
                'kabupaten_kota' => $addr['kabupaten_kota'] ?? '',
                'provinsi' => $addr['provinsi'] ?? '',
                'kode_pos' => $addr['kode_pos'] ?? '',
                'patokan_lokasi' => $addr['patokan_lokasi'] ?? '',
                'address_landmark' => $addr['patokan_lokasi'] ?? '',
                'latitude' => $custLat,
                'longitude' => $custLng,
                'is_default' => 1,
                'is_primary' => 1,
            ]];
        }
    } catch (Exception $e) {}
}

// Ambil Katalog Produk Bibit
$products = [];
if ($db) {
    try {
        $stmtP = $db->query("SELECT * FROM produk ORDER BY id ASC");
        $products = $stmtP->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {}
}

$selectedPackage = $_GET['package'] ?? ($_GET['product'] ?? '');
$initialQty = intval($_GET['qty'] ?? 10);
if ($initialQty < 10) $initialQty = 10;
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Checkout Pesanan - BaleBibit</title>
    <link rel="icon" type="image/png" href="assets/images/LOGO BIBIT NEW.png">
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        body {
            font-family: 'Outfit', sans-serif;
            background-color: #f6f9f7;
            color: #2c3e50;
        }
        .checkout-navbar {
            background: #ffffff;
            border-bottom: 1px solid #e2ede5;
            padding: 16px 0;
            box-shadow: 0 2px 10px rgba(0,0,0,0.03);
        }
        .checkout-card {
            background: #ffffff;
            border-radius: 16px;
            border: 1px solid #e5ece7;
            box-shadow: 0 4px 20px rgba(0,0,0,0.04);
            transition: all 0.25s ease;
        }
        .checkout-step-badge {
            width: 32px;
            height: 32px;
            border-radius: 50%;
            background: #27ae60;
            color: #ffffff;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            font-size: 14px;
        }
        .payment-card-select {
            cursor: pointer;
            border: 2px solid #edf2ef;
            border-radius: 12px;
            transition: all 0.2s ease;
            background: #ffffff;
        }
        .payment-card-select:hover {
            border-color: #a3e0b8;
        }
        .payment-card-select.active {
            border-color: #27ae60;
            background: #f4fbf6;
        }
        .disabled-cod {
            opacity: 0.6;
            cursor: not-allowed !important;
            background: #fdfdfd;
        }
    </style>
</head>
<body>

<!-- Navbar Minimalis Checkout -->
<header class="checkout-navbar">
    <div class="container d-flex justify-content-between align-items-center">
        <a href="index.php" class="d-flex align-items-center gap-2 text-decoration-none">
            <img src="assets/images/LOGO BIBIT NEW.png" alt="BaleBibit" height="38">
            <span class="fw-bold fs-5 text-dark">BaleBibit<span style="color: #27ae60;">.</span></span>
        </a>
        <div class="d-flex align-items-center gap-3">
            <span class="badge bg-success-subtle text-success border border-success px-3 py-2 rounded-pill small">
                <i class="fas fa-user-check me-1"></i> @<?= htmlspecialchars($activeUsername) ?>
            </span>
            <a href="customer/orders.php" class="btn btn-outline-secondary btn-sm">
                <i class="fas fa-receipt me-1"></i> Riwayat Pesanan
            </a>
        </div>
    </div>
</header>

<main class="py-5">
    <div class="container">
        <!-- Breadcrumb / Header -->
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
            <div>
                <h3 class="fw-bold text-dark mb-1">
                    <i class="fas fa-shopping-bag text-success me-2"></i> Konfirmasi Pembelian & Checkout
                </h3>
                <p class="text-muted small mb-0">Periksa detail pesanan bibit, alamat tujuan, jarak tempuh pengiriman, dan biaya ongkos kirim otomatis.</p>
            </div>
            <a href="index.php#order" class="btn btn-outline-secondary btn-sm">
                <i class="fas fa-arrow-left me-1"></i> Kembali ke Beranda
            </a>
        </div>

        <form id="checkoutForm" onsubmit="handleCheckoutSubmit(event)">
            <div class="row g-4">
                <!-- Kolom Kiri: Data Pemesan & Alamat Pengiriman (Syarat D) -->
                <div class="col-lg-7">
                    <!-- Step 1: Data Pemesan -->
                    <div class="checkout-card p-4 mb-4">
                        <div class="d-flex align-items-center gap-2 mb-3 pb-2 border-bottom">
                            <span class="checkout-step-badge">1</span>
                            <h5 class="fw-bold text-dark mb-0">Data Diri & Alamat Pengiriman</h5>
                        </div>

                        <?php if (empty($customerAddressList)): ?>
                            <div class="alert alert-warning border border-warning shadow-sm rounded-3 p-3 mb-4 d-flex align-items-center justify-content-between gap-3">
                                <div class="d-flex align-items-center gap-3">
                                    <i class="fas fa-map-marked-alt text-warning-emphasis fs-3"></i>
                                    <div>
                                        <strong class="text-dark d-block">Alamat Pengiriman Belum Tersimpan!</strong>
                                        <div class="small text-muted">Anda belum memiliki alamat pengiriman tersimpan di akun Anda. Anda harus melengkapi alamat pengiriman terlebih dahulu sebelum membuat pesanan.</div>
                                    </div>
                                </div>
                                <a href="customer/address.php" class="btn btn-warning text-dark fw-bold btn-sm text-nowrap px-3 shadow-sm">
                                    <i class="fas fa-plus-circle me-1"></i> Isi Alamat Sekarang
                                </a>
                            </div>
                        <?php endif; ?>

                        <div class="mb-3">
                            <label class="form-label fw-semibold small">Nama Lengkap Pemesan <span class="text-danger">*</span></label>
                            <input type="text" id="chkName" class="form-control" value="<?= htmlspecialchars($custName) ?>" required placeholder="Nama lengkap Anda">
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-semibold small">Nomor WhatsApp / HP Aktif <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <span class="input-group-text bg-light"><i class="fab fa-whatsapp text-success"></i></span>
                                <input type="tel" id="chkPhone" class="form-control" value="<?= htmlspecialchars($custPhone) ?>" required placeholder="Contoh: 085955347125">
                            </div>
                            <div class="form-text small">Nomor ini digunakan untuk konfirmasi kurir dan notifikasi pengiriman bibit.</div>
                        </div>

                        <!-- Hidden Coords Pelanggan Presisi -->
                        <input type="hidden" id="chkLat" value="<?= htmlspecialchars((string)($custLat ?? '')) ?>">
                        <input type="hidden" id="chkLng" value="<?= htmlspecialchars((string)($custLng ?? '')) ?>">

                        <div class="mb-3">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <label class="form-label fw-semibold small mb-0">Alamat Lengkap Pengiriman <span class="text-danger">*</span></label>
                                <div class="d-flex align-items-center gap-2">
                                    <a href="customer/address.php" target="_blank" class="small text-decoration-none text-success">
                                        <i class="fas fa-map-marked-alt me-1"></i> Buku Alamat
                                    </a>
                                    <button type="button" class="btn btn-link btn-sm text-success p-0 text-decoration-none fw-semibold" onclick="calculateCheckoutShipping()">
                                        <i class="fas fa-sync-alt me-1"></i> Hitung Ulang Jarak
                                    </button>
                                </div>
                            </div>

                            <?php if (!empty($customerAddressList) && count($customerAddressList) > 1): ?>
                                <div class="mb-2">
                                    <select class="form-select form-select-sm" id="chkSavedAddressSelect" onchange="onSelectSavedAddress(this)">
                                        <?php foreach ($customerAddressList as $ca): 
                                            $shortLabel = ($ca['nama_penerima'] ?: $ca['recipient_name']) . ' - ' . ($ca['desa_kelurahan'] ?: '') . ', ' . ($ca['kecamatan'] ?: '') . ' (' . ($ca['is_default'] ? 'Utama' : 'Tambahan') . ')';
                                        ?>
                                            <option value="<?= $ca['id'] ?>" 
                                                data-name="<?= htmlspecialchars($ca['nama_penerima'] ?: ($ca['recipient_name'] ?? '')) ?>"
                                                data-phone="<?= htmlspecialchars($ca['nomor_whatsapp'] ?: ($ca['whatsapp'] ?? '')) ?>"
                                                data-address="<?= htmlspecialchars(($ca['alamat_lengkap'] ?: $ca['full_address']) . (!empty($ca['desa_kelurahan']) ? ', ' . $ca['desa_kelurahan'] : '') . (!empty($ca['kecamatan']) ? ', Kec. ' . $ca['kecamatan'] : '') . (!empty($ca['kabupaten_kota']) ? ', ' . $ca['kabupaten_kota'] : '')) ?>"
                                                data-lat="<?= htmlspecialchars((string)($ca['latitude'] ?? '')) ?>"
                                                data-lng="<?= htmlspecialchars((string)($ca['longitude'] ?? '')) ?>">
                                                <?= htmlspecialchars($shortLabel) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            <?php endif; ?>

                            <textarea id="chkAddress" class="form-control" rows="3" required placeholder="Tuliskan nama jalan, dusun/desa, RT/RW, kecamatan, dan patokan lokasi rumah..."><?= htmlspecialchars($custAddress) ?></textarea>

                            <div class="d-flex justify-content-between align-items-center mt-1">
                                <div class="form-text small" id="chkCoordBadgeContainer">
                                    <?php if (!empty($custLat) && !empty($custLng)): ?>
                                        <span class="badge bg-success-subtle text-success border border-success small">
                                            <i class="fas fa-map-pin me-1"></i> Titik Presisi: <?= number_format($custLat, 4) ?>, <?= number_format($custLng, 4) ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="badge bg-light text-muted border small">
                                            <i class="fas fa-info-circle me-1"></i> Titik belum di-pin (Gunakan Buku Alamat untuk akurasi rute)
                                        </span>
                                    <?php endif; ?>
                                </div>
                                <a href="customer/address.php" target="_blank" class="small text-muted text-decoration-none">
                                    <i class="fas fa-plus-circle text-success me-1"></i> Tambah Alamat Baru
                                </a>
                            </div>
                        </div>

                        <!-- Card Live Perhitungan Jarak Otomatis (Syarat B, C, & D) -->
                        <div id="chkDistanceBox" class="p-3 bg-light rounded-3 border mt-3" style="display: none;">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <span class="small fw-bold text-dark"><i class="fas fa-truck-fast text-success me-1"></i> Hasil Perhitungan Jarak & Rute:</span>
                                <span class="badge bg-success small" id="chkTierBadge">-</span>
                            </div>
                            <div class="row g-2 mb-2">
                                <div class="col-sm-6">
                                    <div class="p-2 bg-white rounded border">
                                        <small class="text-muted d-block"><i class="fas fa-route text-primary me-1"></i> Jarak Tempuh Pengiriman:</small>
                                        <span class="fs-6 fw-bold font-monospace text-primary" id="chkDistanceKm">- km</span>
                                    </div>
                                </div>
                                <div class="col-sm-6">
                                    <div class="p-2 bg-white rounded border">
                                        <small class="text-muted d-block"><i class="far fa-clock text-secondary me-1"></i> Estimasi Waktu Tempuh:</small>
                                        <span class="fs-6 fw-bold text-dark" id="chkDurationText">-</span>
                                    </div>
                                </div>
                            </div>
                            <div class="d-flex justify-content-between align-items-center p-2 bg-white rounded border">
                                <span class="fw-bold small text-dark">Ongkos Kirim Jarak Tempuh:</span>
                                <strong class="text-success fs-6" id="chkShippingCostText">Rp 0</strong>
                            </div>
                            <div id="chkProviderNote" class="small text-muted mt-2 fst-italic" style="font-size: 11px;"></div>
                        </div>

                        <div class="mt-3">
                            <label class="form-label fw-semibold small">Catatan Tambahan untuk Petani / Kurir <small class="text-muted">(Opsional)</small></label>
                            <input type="text" id="chkNotes" class="form-control form-control-sm" placeholder="Contoh: Titip di warung depan jika rumah sedang sepi">
                        </div>
                    </div>

                    <!-- Step 2: Pilih Metode Pembayaran (Hanya QRIS & COD Sesuai Permintaan) -->
                    <div class="checkout-card p-4">
                        <div class="d-flex align-items-center gap-2 mb-3 pb-2 border-bottom">
                            <span class="checkout-step-badge">2</span>
                            <h5 class="fw-bold text-dark mb-0">Metode Pembayaran (QRIS & COD)</h5>
                        </div>

                        <input type="hidden" id="chkPaymentMethod" value="QRIS">

                        <div class="d-flex flex-column gap-3">
                            <!-- Card 1: QRIS Manual -->
                            <div class="payment-card-select active p-3" id="chkCardQris" onclick="selectCheckoutPayment('QRIS')">
                                <div class="d-flex align-items-center justify-content-between">
                                    <div class="d-flex align-items-center gap-3">
                                        <div class="rounded-circle bg-primary-subtle text-primary d-flex align-items-center justify-content-center" style="width: 46px; height: 46px;">
                                            <i class="fas fa-qrcode fs-4"></i>
                                        </div>
                                        <div>
                                            <div class="d-flex align-items-center gap-2">
                                                <strong class="text-dark fs-6">QRIS Manual (GoPay Merchant)</strong>
                                                <span class="badge bg-primary-subtle text-primary border border-primary small">Rekomendasi</span>
                                            </div>
                                            <small class="text-muted d-block mt-1">Dukung seluruh e-wallet (GoPay, DANA, OVO, ShopeePay) & Semua Bank (BCA, Mandiri, BRI, BNI)</small>
                                        </div>
                                    </div>
                                    <input class="form-check-input" type="radio" name="chk_pay_radio" id="chkRadioQris" checked>
                                </div>
                            </div>

                            <!-- Card 2: COD (Cash On Delivery) -->
                            <div class="payment-card-select p-3" id="chkCardCod" onclick="selectCheckoutPayment('COD')">
                                <div class="d-flex align-items-center justify-content-between">
                                    <div class="d-flex align-items-center gap-3">
                                        <div class="rounded-circle bg-warning-subtle text-warning d-flex align-items-center justify-content-center" style="width: 46px; height: 46px;">
                                            <i class="fas fa-truck-fast fs-4"></i>
                                        </div>
                                        <div>
                                            <div class="d-flex align-items-center gap-2">
                                                <strong class="text-dark fs-6">COD (Bayar Tunai di Tempat)</strong>
                                                <span id="chkCodBadge" class="badge bg-secondary-subtle text-secondary border small">Min. 30 Bibit</span>
                                            </div>
                                            <small class="text-muted d-block mt-1">Bayar tunai kepada kurir saat bibit pepaya tiba di lokasi Anda.</small>
                                        </div>
                                    </div>
                                    <input class="form-check-input" type="radio" name="chk_pay_radio" id="chkRadioCod">
                                </div>
                                <div id="chkCodNotice" class="mt-2 p-2 bg-warning-subtle text-warning-emphasis border border-warning rounded small" style="font-size: 0.78rem;">
                                    <i class="fas fa-info-circle me-1"></i> Pembayaran COD tersedia untuk pembelian minimal 30 bibit.
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Kolom Kanan: Rincian Tagihan Checkout 8 Parameter Lengkap (Syarat D & E) -->
                <div class="col-lg-5">
                    <div class="checkout-card p-4 position-sticky" style="top: 20px;">
                        <h5 class="fw-bold text-dark mb-3 pb-2 border-bottom">
                            <i class="fas fa-receipt text-success me-2"></i> Rincian Tagihan Pembelian (Syarat D)
                        </h5>

                        <!-- Pilihan Paket Produk -->
                        <div class="mb-3">
                            <label class="form-label fw-semibold small">Pilih Paket Bibit</label>
                            <select id="chkProductSelect" class="form-select form-select-sm" required onchange="handleCheckoutProductChange()">
                                <?php foreach ($products as $p): ?>
                                    <option value="<?= htmlspecialchars($p['name']) ?>" 
                                            data-id="<?= $p['id'] ?>" 
                                            data-price="<?= $p['price'] ?>" 
                                            data-stock="<?= $p['stock'] ?>"
                                            <?= ($selectedPackage === $p['name'] || stripos($p['name'], $selectedPackage) !== false) ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($p['name']) ?> - Rp <?= number_format($p['price'], 0, ',', '.') ?>/pohon [Stok: <?= $p['stock'] ?>]
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Jumlah Pembelian -->
                        <div class="mb-3">
                            <label class="form-label fw-semibold small">Jumlah Pembelian Pohon</label>
                            <div class="input-group input-group-sm">
                                <input type="number" id="chkQuantity" class="form-control" min="10" value="<?= $initialQty ?>" required oninput="handleCheckoutQtyChange()">
                                <span class="input-group-text">Pohon</span>
                            </div>
                            <div id="chkQtyNotice" class="text-danger small fw-semibold mt-1" style="display: none;"></div>
                        </div>

                        <!-- Tabel Ringkasan Rinci Sesuai Syarat D -->
                        <div class="table-responsive my-3">
                            <table class="table table-sm align-middle small mb-0">
                                <tbody>
                                    <tr>
                                        <td class="text-muted">Nama Pelanggan:</td>
                                        <td class="text-end fw-semibold text-dark" id="displayCustName"><?= htmlspecialchars($custName) ?></td>
                                    </tr>
                                    <tr>
                                        <td class="text-muted">Nomor WhatsApp:</td>
                                        <td class="text-end fw-semibold text-dark" id="displayCustPhone"><?= htmlspecialchars($custPhone) ?></td>
                                    </tr>
                                    <tr>
                                        <td class="text-muted">Harga Produk:</td>
                                        <td class="text-end fw-semibold text-dark" id="displayPricePerItem">Rp 2.000 / pohon</td>
                                    </tr>
                                    <tr>
                                        <td class="text-muted">Jumlah Pembelian:</td>
                                        <td class="text-end fw-semibold text-dark" id="displayQuantity">10 pohon</td>
                                    </tr>
                                    <tr class="border-top">
                                        <td class="text-muted fw-semibold">Subtotal Produk:</td>
                                        <td class="text-end fw-bold text-dark" id="displaySubtotal">Rp 20.000</td>
                                    </tr>
                                    <tr>
                                        <td class="text-muted">
                                            Jarak Lokasi Kirim:
                                        </td>
                                        <td class="text-end fw-semibold text-primary font-monospace" id="displayDistance">0 km</td>
                                    </tr>
                                    <tr>
                                        <td class="text-muted fw-semibold">Ongkos Kirim Otomatis:</td>
                                        <td class="text-end fw-bold text-success" id="displayShippingCost">Rp 0</td>
                                    </tr>
                                    <tr class="table-light border-top border-2">
                                        <td class="fw-bold fs-6 text-dark py-2">Total Pembayaran:</td>
                                        <td class="text-end fw-bold fs-5 text-success py-2" id="displayTotal">Rp 20.000</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        <div class="alert alert-light border small text-muted mb-3 py-2 px-3">
                            <i class="fas fa-shield-alt text-success me-1"></i> Rumus Perhitungan: <br>
                            <strong>Total Pembayaran = Total Harga Produk + Ongkos Kirim</strong>
                        </div>

                        <!-- Tombol Submit Checkout -->
                        <?php if (!empty($customerAddressList)): ?>
                            <button type="submit" class="btn btn-success btn-lg w-100 fw-bold shadow-sm d-flex align-items-center justify-content-center gap-2" id="chkSubmitBtn">
                                <i class="fas fa-check-circle fs-5"></i>
                                <span id="chkSubmitBtnText">Selesaikan Checkout & Bayar</span>
                            </button>
                        <?php else: ?>
                            <a href="customer/address.php" class="btn btn-warning btn-lg w-100 fw-bold text-dark shadow-sm d-flex align-items-center justify-content-center gap-2" id="chkSubmitBtn">
                                <i class="fas fa-map-marked-alt fs-5"></i>
                                <span>Lengkapi Alamat Akun Sebelum Checkout</span>
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </form>
    </div>
</main>

<!-- Load Payment & Stock Modal Components -->
<?php require_once __DIR__ . '/components/payment-modal.php'; ?>
<?php require_once __DIR__ . '/components/stock-modal.php'; ?>

<!-- Scripts -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
let chkShippingState = {
    distance_km: 0,
    formatted_distance: '0 km',
    shipping_cost: 0,
    formatted_cost: 'Rp 0',
    is_contact_admin: false,
    duration: '',
    tier_label: ''
};

let debounceTimer = null;
let qtyDebounceTimer = null;
let chkShippingSeq = 0;

function showStockAlert(title, message, isError = false) {
    const modalEl = document.getElementById('stockAlertModal');
    if (!modalEl || !window.bootstrap) {
        alert(message);
        return;
    }
    const titleEl = document.getElementById('stockModalTitle');
    const msgEl = document.getElementById('stockModalMessage');
    const iconEl = document.getElementById('stockModalIcon');
    const actionBtn = document.getElementById('stockModalActionBtn');
    if (titleEl) titleEl.innerText = title;
    if (msgEl) msgEl.innerText = message;
    if (actionBtn) {
        actionBtn.innerText = 'Atur Min. 10 Pohon';
        actionBtn.href = '#';
        actionBtn.onclick = (e) => {
            e.preventDefault();
            const q = document.getElementById('chkQuantity');
            if (q) {
                q.value = 10;
                handleCheckoutQtyChange();
                q.focus();
            }
        };
    }
    if (iconEl) {
        iconEl.innerHTML = `
            <div class="rounded-circle d-inline-flex align-items-center justify-content-center" style="width: 70px; height: 70px; background: ${isError ? '#fdedec' : '#fef9e7'}; color: ${isError ? '#c0392b' : '#b7791f'};">
                <i class="fas ${isError ? 'fa-times-circle' : 'fa-exclamation-triangle'} fs-1"></i>
            </div>`;
    }
    const bsModal = bootstrap.Modal.getInstance(modalEl) || new bootstrap.Modal(modalEl);
    bsModal.show();
}

function handleCheckoutProductChange() {
    recalculateCheckout();
}

function handleCheckoutQtyChange() {
    const qtyInput = document.getElementById('chkQuantity');
    let qty = parseInt(qtyInput.value || 0, 10);
    const qtyNotice = document.getElementById('chkQtyNotice');
    const submitBtn = document.getElementById('chkSubmitBtn');

    if (isNaN(qty) || qty < 10) {
        if (qtyNotice) {
            qtyNotice.style.display = 'block';
            qtyNotice.innerHTML = '<i class="fas fa-exclamation-triangle me-1"></i> Minimal pemesanan adalah 10 bibit pepaya.';
        }
        qtyInput.classList.add('is-invalid');
        if (submitBtn) {
            submitBtn.disabled = true;
            submitBtn.classList.add('opacity-50');
        }
    } else {
        if (qtyNotice) {
            qtyNotice.style.display = 'none';
        }
        qtyInput.classList.remove('is-invalid');
        if (submitBtn) {
            submitBtn.disabled = false;
            submitBtn.classList.remove('opacity-50');
        }
    }

    if (isNaN(qty) || qty < 1) qty = 1;

    // Update COD Availability
    const cardCod = document.getElementById('chkCardCod');
    const radioCod = document.getElementById('chkRadioCod');
    const codBadge = document.getElementById('chkCodBadge');
    const codNotice = document.getElementById('chkCodNotice');
    const currentMethod = document.getElementById('chkPaymentMethod').value;

    if (qty >= 30) {
        cardCod.classList.remove('disabled-cod');
        radioCod.disabled = false;
        if (codBadge) {
            codBadge.className = 'badge bg-success-subtle text-success border border-success small';
            codBadge.innerText = 'Tersedia';
        }
        if (codNotice) {
            codNotice.className = 'mt-2 p-2 bg-success-subtle text-success border border-success rounded small';
            codNotice.innerHTML = '<i class="fas fa-check-circle me-1"></i> Memenuhi syarat pesanan COD (Minimal 30 bibit).';
        }
    } else {
        cardCod.classList.add('disabled-cod');
        radioCod.disabled = true;
        if (codBadge) {
            codBadge.className = 'badge bg-secondary-subtle text-secondary border small';
            codBadge.innerText = 'Min. 30 Bibit';
        }
        if (codNotice) {
            codNotice.className = 'mt-2 p-2 bg-warning-subtle text-warning-emphasis border border-warning rounded small';
            codNotice.innerHTML = '<i class="fas fa-info-circle me-1"></i> Pembayaran COD tersedia untuk pembelian minimal 30 bibit.';
        }
        if (currentMethod === 'COD') {
            selectCheckoutPayment('QRIS');
        }
    }

    recalculateCheckout();
    // Ongkir bergantung pada jumlah bibit -> hitung ulang (debounce)
    clearTimeout(qtyDebounceTimer);
    qtyDebounceTimer = setTimeout(calculateCheckoutShipping, 450);
}

function selectCheckoutPayment(method) {
    const qty = parseInt(document.getElementById('chkQuantity').value || 0, 10);
    if (method === 'COD' && qty < 30) {
        alert('Pembayaran COD (Bayar di Tempat) hanya dapat dipilih untuk pembelian minimal 30 bibit.');
        return;
    }

    document.getElementById('chkPaymentMethod').value = method;
    const cardQris = document.getElementById('chkCardQris');
    const cardCod = document.getElementById('chkCardCod');
    const radioQris = document.getElementById('chkRadioQris');
    const radioCod = document.getElementById('chkRadioCod');
    const submitBtnText = document.getElementById('chkSubmitBtnText');

    if (method === 'COD') {
        cardQris.classList.remove('active');
        cardCod.classList.add('active');
        radioQris.checked = false;
        radioCod.checked = true;
        if (submitBtnText) submitBtnText.innerText = 'Konfirmasi Pesanan COD (Bayar di Tempat)';
    } else {
        cardCod.classList.remove('active');
        cardQris.classList.add('active');
        radioCod.checked = false;
        radioQris.checked = true;
        if (submitBtnText) submitBtnText.innerText = 'Lanjut ke Pembayaran QRIS Manual';
    }
}

function onSelectSavedAddress(selectEl) {
    const opt = selectEl.options[selectEl.selectedIndex];
    if (!opt) return;
    document.getElementById('chkName').value = opt.getAttribute('data-name') || '';
    document.getElementById('chkPhone').value = opt.getAttribute('data-phone') || '';
    document.getElementById('chkAddress').value = opt.getAttribute('data-address') || '';
    const lat = opt.getAttribute('data-lat') || '';
    const lng = opt.getAttribute('data-lng') || '';
    document.getElementById('chkLat').value = lat;
    document.getElementById('chkLng').value = lng;

    const badgeBox = document.getElementById('chkCoordBadgeContainer');
    if (badgeBox) {
        if (lat && lng) {
            badgeBox.innerHTML = `<span class="badge bg-success-subtle text-success border border-success small"><i class="fas fa-map-pin me-1"></i> Titik Presisi: ${parseFloat(lat).toFixed(4)}, ${parseFloat(lng).toFixed(4)}</span>`;
        } else {
            badgeBox.innerHTML = `<span class="badge bg-light text-muted border small"><i class="fas fa-info-circle me-1"></i> Titik belum di-pin (Gunakan Buku Alamat untuk akurasi rute)</span>`;
        }
    }
    calculateCheckoutShipping();
}

async function calculateCheckoutShipping() {
    const address = document.getElementById('chkAddress').value.trim();
    if (!address || address.length < 3) return;

    const lat = document.getElementById('chkLat') ? document.getElementById('chkLat').value : '';
    const lng = document.getElementById('chkLng') ? document.getElementById('chkLng').value : '';

    const box = document.getElementById('chkDistanceBox');
    const badge = document.getElementById('chkTierBadge');
    if (box) box.style.display = 'block';
    if (badge) {
        badge.className = 'badge bg-secondary';
        badge.innerText = 'Menghitung...';
    }

    const seq = ++chkShippingSeq;
    const qtyVal = parseInt(document.getElementById('chkQuantity').value || 0, 10) || 0;

    try {
        const params = new URLSearchParams({ address: address, qty: String(qtyVal) });
        if (lat && lng) {
            params.set('lat', lat);
            params.set('lng', lng);
        }
        const res = await fetch(`api/shipping_cost.php?${params.toString()}`);
        const d = await res.json();
        if (seq !== chkShippingSeq) return; // abaikan respons usang

        if (d.success) {
            chkShippingState = d;
            if (badge) {
                badge.className = d.requires_qty ? 'badge bg-secondary' : (d.is_contact_admin ? 'badge bg-warning text-dark' : 'badge bg-success');
                badge.innerText = d.tier_label || '-';
            }
            document.getElementById('chkDistanceKm').innerText = d.formatted_distance;
            document.getElementById('chkDurationText').innerText = d.duration;
            document.getElementById('chkShippingCostText').innerText = d.formatted_cost;
            document.getElementById('chkProviderNote').innerText =
                (d.formula ? `Rumus: ${d.formula} • ` : '') + `Dari Kebun Dames Damai via ${d.provider}`;

            document.getElementById('displayDistance').innerText = d.formatted_distance;
            document.getElementById('displayShippingCost').innerText = d.formatted_cost;
        }
    } catch (e) {
        console.warn("Shipping cost error:", e);
    }

    recalculateCheckout();
}

function recalculateCheckout() {
    const sel = document.getElementById('chkProductSelect');
    const opt = sel.options[sel.selectedIndex];
    const price = opt ? parseInt(opt.getAttribute('data-price'), 10) : 2000;
    const qty = parseInt(document.getElementById('chkQuantity').value || 10, 10);
    const subtotal = price * qty;
    const shipCost = (!chkShippingState.is_contact_admin) ? (parseInt(chkShippingState.shipping_cost, 10) || 0) : 0;
    const total = subtotal + shipCost;

    document.getElementById('displayCustName').innerText = document.getElementById('chkName').value || '-';
    document.getElementById('displayCustPhone').innerText = document.getElementById('chkPhone').value || '-';
    document.getElementById('displayPricePerItem').innerText = `Rp ${price.toLocaleString('id-ID')} / pohon`;
    document.getElementById('displayQuantity').innerText = `${qty} pohon`;
    document.getElementById('displaySubtotal').innerText = `Rp ${subtotal.toLocaleString('id-ID')}`;
    document.getElementById('displayTotal').innerText = `Rp ${total.toLocaleString('id-ID')}`;
}

document.getElementById('chkName').addEventListener('input', recalculateCheckout);
document.getElementById('chkPhone').addEventListener('input', recalculateCheckout);
document.getElementById('chkAddress').addEventListener('input', function() {
    clearTimeout(debounceTimer);
    debounceTimer = setTimeout(calculateCheckoutShipping, 600);
});

// Submit Form Checkout
async function handleCheckoutSubmit(e) {
    e.preventDefault();

    const name = document.getElementById('chkName').value.trim();
    const phone = document.getElementById('chkPhone').value.trim();
    const address = document.getElementById('chkAddress').value.trim();
    const payment = document.getElementById('chkPaymentMethod').value;
    const sel = document.getElementById('chkProductSelect');
    const opt = sel.options[sel.selectedIndex];
    const product = sel.value;
    const productId = opt ? opt.getAttribute('data-id') : 0;
    const qty = parseInt(document.getElementById('chkQuantity').value, 10);
    const notes = document.getElementById('chkNotes').value.trim();

    if (isNaN(qty) || qty < 10) {
        showStockAlert("Minimal Pemesanan", "Mohon maaf, minimal pemesanan bibit pepaya adalah 10 bibit. Silakan tambahkan jumlah pesanan Anda minimal 10 bibit untuk melanjutkan ke pembayaran.", false);
        const qtyInput = document.getElementById('chkQuantity');
        if (qtyInput) {
            qtyInput.focus();
            qtyInput.classList.add('is-invalid');
        }
        return;
    }

    if (!address || address.length < 5) {
        showStockAlert("Alamat Belum Dilengkapi", "Anda belum melengkapi data alamat pengiriman pada akun. Silakan isi alamat pengiriman terlebih dahulu sebelum membuat pesanan.", false);
        setTimeout(() => {
            window.location.href = 'customer/address.php';
        }, 1500);
        return;
    }

    if (payment === 'COD' && qty < 30) {
        alert('Pembayaran COD (Bayar di Tempat) hanya tersedia untuk pembelian minimal 30 bibit pepaya.');
        return;
    }

    const btn = document.getElementById('chkSubmitBtn');
    const btnText = document.getElementById('chkSubmitBtnText');
    btn.disabled = true;
    btnText.innerText = 'Memproses Pesanan...';

    try {
        const response = await fetch('api/order.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                name: name,
                phone: phone,
                address: address,
                latitude: document.getElementById('chkLat') ? document.getElementById('chkLat').value : null,
                longitude: document.getElementById('chkLng') ? document.getElementById('chkLng').value : null,
                product: product,
                product_id: productId,
                quantity: qty,
                payment: payment,
                notes: notes
            })
        });

        const result = await response.json();

        if (!response.ok || !result.success) {
            if (result.require_address) {
                showStockAlert("Alamat Belum Dilengkapi", result.message || 'Anda belum melengkapi alamat pengiriman.', false);
                setTimeout(() => {
                    window.location.href = 'customer/address.php';
                }, 1500);
                return;
            }
            showStockAlert(result.stock_status === 'under_minimum' ? "Minimal Pemesanan" : "Gagal Memproses", result.message || 'Gagal memproses pesanan.');
            btn.disabled = false;
            btnText.innerText = 'Selesaikan Checkout & Bayar';
            return;
        }

        // Tampilkan Modal Pembayaran Terpadu
        window.currentActiveOrderCode = result.order_code;
        const modal = document.getElementById('paymentModal');
        if (modal) {
            document.getElementById('paymentOrderCode').innerText = result.order_code;
            document.getElementById('paymentProductName').innerText = product;
            document.getElementById('paymentQtyBonus').innerText = `${qty} pohon`;
            
            const pSubtotal = document.getElementById('paymentSubtotal');
            if (pSubtotal) pSubtotal.innerText = "Rp " + result.subtotal.toLocaleString('id-ID');
            
            const pDist = document.getElementById('paymentDistanceText');
            if (pDist) pDist.innerText = result.formatted_distance;

            const pShip = document.getElementById('paymentShippingCostText');
            if (pShip) pShip.innerText = result.formatted_cost;

            document.getElementById('paymentTotalAmount').innerText = "Rp " + result.total_price.toLocaleString('id-ID');
            document.getElementById('paymentMethodBadge').innerText = payment;

            const viewQris = document.getElementById('viewQris');
            const viewCod = document.getElementById('viewCod');
            const viewBank = document.getElementById('viewTransferBank');
            if (viewBank) viewBank.style.display = 'none';

            if (payment === 'COD') {
                if (viewQris) viewQris.style.display = 'none';
                if (viewCod) {
                    viewCod.style.display = 'block';
                    document.getElementById('codTotalText').innerText = "Rp " + result.total_price.toLocaleString('id-ID');
                }
            } else {
                if (viewCod) viewCod.style.display = 'none';
                if (viewQris) viewQris.style.display = 'block';
            }

            // Pesan WA
            let waMsg = `Halo BaleBibit, saya telah melakukan pemesanan #${result.order_code} via ${payment}. Total: Rp ${result.total_price.toLocaleString('id-ID')}.`;
            document.getElementById('paymentConfirmWaBtn').href = `https://wa.me/6285955347125?text=${encodeURIComponent(waMsg)}`;

            modal.style.display = 'block';
            modal.classList.add('show');
            document.body.style.overflow = 'hidden';

            window.currentActiveOrderCode = result.order_code;
            if (typeof startPaymentCancelTimer === 'function') {
                startPaymentCancelTimer(600, result.order_code);
            }
            if (payment === 'QRIS' && typeof window.startQrisExpiryTimer === 'function') {
                window.startQrisExpiryTimer(300, result.order_code);
            }
        }

    } catch (err) {
        alert('Terjadi kesalahan koneksi saat memproses pesanan.');
        btn.disabled = false;
        btnText.innerText = 'Selesaikan Checkout & Bayar';
    }
}

// Inisialisasi awal
document.addEventListener('DOMContentLoaded', () => {
    handleCheckoutQtyChange();
    if (document.getElementById('chkAddress').value.trim().length >= 3) {
        calculateCheckoutShipping();
    }
});
</script>
</body>
</html>
