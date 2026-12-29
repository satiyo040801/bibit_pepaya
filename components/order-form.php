<!-- Order Form Component with Live Inventory Validation & Customer Account Sync -->
<?php
if (!isset($db) || !$db) {
    require_once __DIR__ . '/../config/database.php';
    $db = getDBConnection();
}

$isCustomerActive = (isset($_SESSION['id_pelanggan']) && !empty($_SESSION['id_pelanggan'])) 
                 || (isset($_SESSION['customer_id']) && !empty($_SESSION['customer_id']));
$activeUsername = $_SESSION['username'] ?? ($_SESSION['customer_username'] ?? ($_SESSION['customer_name'] ?? 'Pelanggan'));
$activeCid = intval($_SESSION['id_pelanggan'] ?? ($_SESSION['customer_id'] ?? 0));

$custPrefill = [
    'name' => $_SESSION['customer_name'] ?? ($isCustomerActive ? $activeUsername : ''),
    'phone' => $_SESSION['customer_phone'] ?? '',
    'address' => '',
    'lat' => '',
    'lng' => '',
    'address_id' => '',
    'landmark' => '',
    'notes' => ''
];

$customerAddresses = [];
$primaryAddr = null;
$hasCustomerAddress = false;

// Fungsi pembantu untuk memformat baris alamat lengkap standar Indonesia (kompatibel dengan helper database.php)
if (!function_exists('formatAlamatLengkapPelanggan')) {
    function formatAlamatLengkapPelanggan(array $a): string {
        return formatCustomerFullAddress($a);
    }
}

if ($isCustomerActive && $db && $activeCid > 0) {
    try {
        $stA = $db->prepare("SELECT * FROM pelanggan WHERE id_pelanggan = :cid LIMIT 1");
        $stA->execute([':cid' => $activeCid]);
        $pRow = $stA->fetch(PDO::FETCH_ASSOC);

        if ($pRow && customerHasAddress($pRow)) {
            $hasCustomerAddress = true;
            $primaryAddr = [
                'id'                  => (int) $pRow['id_pelanggan'],
                'nama_penerima'       => $pRow['nama_penerima'] ?: ($pRow['nama_lengkap'] ?? $activeUsername),
                'recipient_name'      => $pRow['nama_penerima'] ?: ($pRow['nama_lengkap'] ?? $activeUsername),
                'nomor_whatsapp'      => $pRow['nomor_whatsapp'] ?? '',
                'whatsapp'            => $pRow['nomor_whatsapp'] ?? '',
                'alamat_lengkap'      => $pRow['alamat_lengkap'] ?? '',
                'full_address'        => $pRow['alamat_lengkap'] ?? '',
                'desa_kelurahan'      => $pRow['desa_kelurahan'] ?? '',
                'kecamatan'           => $pRow['kecamatan'] ?? '',
                'kabupaten_kota'      => $pRow['kabupaten_kota'] ?? '',
                'provinsi'            => $pRow['provinsi'] ?? '',
                'kode_pos'            => $pRow['kode_pos'] ?? '',
                'patokan_lokasi'      => $pRow['patokan_lokasi'] ?? '',
                'address_landmark'    => $pRow['patokan_lokasi'] ?? '',
                'keterangan_tambahan' => $pRow['keterangan_tambahan'] ?? '',
                'courier_notes'       => $pRow['keterangan_tambahan'] ?? '',
                'latitude'            => $pRow['latitude'] ?? null,
                'longitude'           => $pRow['longitude'] ?? null,
                'is_default'          => 1,
                'is_primary'          => 1,
            ];
            $customerAddresses = [$primaryAddr];
            $custPrefill['name'] = $primaryAddr['nama_penerima'];
            $custPrefill['phone'] = $primaryAddr['nomor_whatsapp'] ?: $custPrefill['phone'];
            $custPrefill['address'] = formatAlamatLengkapPelanggan($primaryAddr);
            $custPrefill['lat'] = $primaryAddr['latitude'] ?? '';
            $custPrefill['lng'] = $primaryAddr['longitude'] ?? '';
            $custPrefill['address_id'] = $primaryAddr['id'];
            $custPrefill['landmark'] = $primaryAddr['patokan_lokasi'];
            $custPrefill['notes'] = $primaryAddr['keterangan_tambahan'];
        }
    } catch (Exception $e) {
        error_log("Order Form Address Fetch Error: " . $e->getMessage());
    }
}
?>
<script>
    window.isCustomerLoggedIn = <?= $isCustomerActive ? 'true' : 'false' ?>;
    window.hasCustomerAddress = <?= $hasCustomerAddress ? 'true' : 'false' ?>;
    window.savedCustomerAddresses = <?= json_encode(array_map(function($addr) {
        return [
            'id' => (int)$addr['id'],
            'recipient_name' => $addr['nama_penerima'] ?: ($addr['recipient_name'] ?? ''),
            'whatsapp' => $addr['nomor_whatsapp'] ?: ($addr['whatsapp'] ?? ''),
            'full_address_string' => formatAlamatLengkapPelanggan($addr),
            'latitude' => $addr['latitude'] ?? null,
            'longitude' => $addr['longitude'] ?? null,
            'is_default' => (int)($addr['is_default'] ?? ($addr['is_primary'] ?? 0)),
            'landmark' => $addr['patokan_lokasi'] ?? ($addr['address_landmark'] ?? ''),
            'notes' => $addr['keterangan_tambahan'] ?? ($addr['courier_notes'] ?? '')
        ];
    }, $customerAddresses), JSON_UNESCAPED_UNICODE) ?>;
</script>
<section id="order" class="section order-section">
    <div class="container">
        <div class="order-wrapper" data-reveal>
            <div class="order-form-container">
                <div class="d-flex flex-wrap justify-content-between align-items-center mb-3">
                    <h2 class="mb-0">Formulir Pemesanan</h2>
                    <?php if ($isCustomerActive): ?>
                        <div class="d-flex align-items-center gap-2">
                            <span class="badge bg-success-subtle text-success border border-success px-3 py-2 rounded-pill small">
                                <i class="fas fa-user-check me-1"></i> Login: <strong>@<?= htmlspecialchars($activeUsername) ?></strong>
                            </span>
                            <a href="customer/dashboard.php" class="btn btn-outline-success btn-sm py-1 px-2" style="font-size: 0.8rem;" title="Buka Dashboard Akun">
                                <i class="fas fa-th-large me-1"></i> Akun Saya
                            </a>
                        </div>
                    <?php else: ?>
                        <div class="d-flex align-items-center gap-2">
                            <a href="login.php?role=customer&msg=<?= urlencode('Silakan login terlebih dahulu untuk melanjutkan pemesanan.') ?>" class="btn btn-warning btn-sm fw-bold">
                                <i class="fas fa-sign-in-alt me-1"></i> Masuk Akun
                            </a>
                            <a href="customer/register.php" class="btn btn-outline-secondary btn-sm">
                                <i class="fas fa-user-plus me-1"></i> Daftar
                            </a>
                        </div>
                    <?php endif; ?>
                </div>

                <?php if (!$isCustomerActive): ?>
                    <!-- Pemberitahuan Wajib Login Sebelum Pemesanan (Syarat 3) -->
                    <div class="alert alert-warning border border-warning shadow-sm rounded-3 p-3 mb-3 d-flex flex-wrap align-items-center justify-content-between gap-2" id="loginRequiredNotice">
                        <div class="d-flex align-items-center gap-2">
                            <i class="fas fa-lock text-warning-emphasis fs-4"></i>
                            <div>
                                <strong class="text-warning-emphasis d-block small">Wajib Login Sebelum Pemesanan</strong>
                                <span class="small text-muted">Silakan login terlebih dahulu untuk melanjutkan pemesanan bibit.</span>
                            </div>
                        </div>
                        <div class="d-flex gap-2">
                            <a href="login.php?role=customer&msg=<?= urlencode('Silakan login terlebih dahulu untuk melanjutkan pemesanan.') ?>" class="btn btn-sm btn-warning fw-bold px-3">
                                Login Sekarang
                            </a>
                        </div>
                    </div>
                <?php elseif (!$hasCustomerAddress): ?>
                    <!-- Pemberitahuan Wajib Melengkapi Alamat Sebelum Pemesanan (Sistem Pelanggan Baru) -->
                    <div class="alert alert-warning border border-warning shadow-sm rounded-3 p-3 mb-3 d-flex flex-wrap align-items-center justify-content-between gap-3" id="addressRequiredNotice">
                        <div class="d-flex align-items-center gap-3">
                            <div class="rounded-circle bg-warning text-dark d-flex align-items-center justify-content-center flex-shrink-0" style="width: 44px; height: 44px;">
                                <i class="fas fa-map-marked-alt fs-5"></i>
                            </div>
                            <div>
                                <strong class="text-dark d-block">Alamat Pengiriman Belum Dilengkapi!</strong>
                                <span class="small text-muted">Pelanggan baru harus melengkapi data alamat pengiriman pada akun terlebih dahulu sebelum dapat membuat pesanan.</span>
                            </div>
                        </div>
                        <div>
                            <a href="customer/address.php" class="btn btn-warning text-dark fw-bold btn-sm px-3 shadow-sm d-flex align-items-center gap-1">
                                <i class="fas fa-plus-circle"></i> Lengkapi Alamat Sekarang
                            </a>
                        </div>
                    </div>
                <?php endif; ?>

                <p class="text-muted mb-3">Silakan isi data diri Anda. Stok bibit diperiksa secara otomatis demi memastikan ketersediaan barang di kebun.</p>

                <form id="orderForm">
                    <!-- Hidden Coordinates & Address ID for Pinpoint Accuracy -->
                    <input type="hidden" id="orderLat" name="latitude" value="<?= htmlspecialchars((string)($custPrefill['lat'] ?? '')) ?>">
                    <input type="hidden" id="orderLng" name="longitude" value="<?= htmlspecialchars((string)($custPrefill['lng'] ?? '')) ?>">
                    <input type="hidden" id="selectedAddressId" name="address_id" value="<?= htmlspecialchars((string)($custPrefill['address_id'] ?? '')) ?>">

                    <!-- Form Input Kontak & Alamat Pengiriman -->
                    <div class="row g-2 mb-3">
                        <div class="col-md-6">
                            <label for="name" class="form-label small fw-semibold text-secondary">Nama Penerima</label>
                            <input type="text" id="name" name="name" class="form-control" required placeholder="Contoh: Ahmad Hidayat"
                                value="<?= htmlspecialchars($custPrefill['name']) ?>"
                                oninvalid="this.setCustomValidity('Silakan isi nama lengkap penerima')"
                                oninput="this.setCustomValidity('')">
                        </div>
                        <div class="col-md-6">
                            <label for="phone" class="form-label small fw-semibold text-secondary">Nomor WhatsApp Penerima</label>
                            <input type="tel" id="phone" name="phone" class="form-control" required placeholder="08xxxxx"
                                value="<?= htmlspecialchars($custPrefill['phone']) ?>"
                                oninvalid="this.setCustomValidity('Silakan isi nomor WhatsApp Anda')"
                                oninput="this.setCustomValidity('')">
                        </div>
                    </div>

                    <div class="form-group mb-3">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <label for="address" class="form-label small fw-semibold text-secondary mb-0">Rincian Alamat Pengiriman Lengkap</label>
                            <?php if ($isCustomerActive && $hasCustomerAddress): ?>
                                <button type="button" class="btn btn-xs btn-outline-success py-0 px-2 rounded-pill small fw-semibold" onclick="syncCustomerActiveAddress()" title="Perbarui alamat dan titik koordinat GPS dari akun" style="font-size: 0.75rem;">
                                    <i class="fas fa-sync-alt me-1"></i> Perbarui dari Akun
                                </button>
                            <?php elseif ($isCustomerActive && !$hasCustomerAddress): ?>
                                <a href="customer/address.php" class="btn btn-xs btn-warning py-0 px-2 rounded-pill small fw-bold text-dark" style="font-size: 0.75rem;">
                                    <i class="fas fa-plus me-1"></i> Tambah Alamat di Akun
                                </a>
                            <?php endif; ?>
                        </div>
                        <?php if ($isCustomerActive && !$hasCustomerAddress): ?>
                            <div class="p-3 bg-warning-subtle border border-warning rounded-3 mb-2 text-warning-emphasis small d-flex align-items-center justify-content-between gap-2">
                                <div>
                                    <i class="fas fa-exclamation-triangle me-1"></i> 
                                    <strong>Akun belum memiliki alamat:</strong> Anda harus menyimpan alamat pengiriman sebelum membuat pesanan.
                                </div>
                                <a href="customer/address.php" class="btn btn-sm btn-warning text-dark fw-bold text-nowrap">
                                    Isi Alamat &raquo;
                                </a>
                            </div>
                        <?php endif; ?>
                        <textarea id="address" name="address" class="form-control" rows="3" required
                            placeholder="<?= ($isCustomerActive && !$hasCustomerAddress) ? 'Alamat pengiriman belum dilengkapi. Silakan lengkapi data alamat pengiriman pada akun Anda terlebih dahulu...' : 'Wajib lengkap (Nama Jalan/Gang, Dusun/RT/RW, Desa/Kelurahan, Kecamatan, Kabupaten/Kota)' ?>"
                            <?= ($isCustomerActive && !$hasCustomerAddress) ? 'readonly' : '' ?>
                            oninvalid="this.setCustomValidity('Silakan isi alamat pengiriman lengkap')"
                            oninput="this.setCustomValidity('')"><?= htmlspecialchars($custPrefill['address']) ?></textarea>
                        
                        <!-- Box Status & Perhitungan Ongkir Berdasarkan Jarak (Syarat B, C, & D) -->
                        <div id="shippingCostBox" class="p-3 mt-2 rounded-3 border bg-light shadow-sm" style="display: none;">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <span class="small fw-bold text-dark"><i class="fas fa-truck-fast text-success me-1"></i> Perhitungan Jarak & Ongkir:</span>
                                <span class="badge bg-success small" id="shippingTierBadge">Menghitung...</span>
                            </div>
                            <div class="d-flex justify-content-between small text-muted mb-1">
                                <span><i class="fas fa-route text-primary me-1"></i> Jarak Tempuh Pengiriman:</span>
                                <strong class="text-dark font-monospace" id="shippingDistanceText">- km</strong>
                            </div>
                            <div class="d-flex justify-content-between small text-muted mb-1">
                                <span><i class="far fa-clock text-secondary me-1"></i> Estimasi Waktu Perjalanan:</span>
                                <span class="text-secondary" id="shippingDurationText">-</span>
                            </div>
                            <div class="d-flex justify-content-between small text-muted border-top pt-2 mt-2">
                                <span class="fw-bold text-dark">Biaya Ongkos Kirim:</span>
                                <strong class="text-success fs-6" id="shippingCostText">Rp 0</strong>
                            </div>
                            <div id="shippingNotice" class="small text-muted fst-italic mt-1" style="font-size: 0.75rem;"></div>
                        </div>
                    </div>

                    <div class="form-group mb-3">
                        <label for="orderNotes" class="form-label small fw-semibold text-secondary">Keterangan / Catatan Tambahan untuk Kurir <small class="text-muted">(Opsional)</small></label>
                        <input type="text" id="orderNotes" name="notes" class="form-control" placeholder="Contoh: Titip di tetangga atau patokan depan warung"
                            value="<?= htmlspecialchars((string)($custPrefill['notes'] ?? '')) ?>">
                    </div>

                    <!-- Step 2: Pilih Paket & Jumlah Pohon Terhubung Stok -->
                    <div class="form-group p-3 mb-3 bg-light rounded border">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <label for="productSelect" class="form-label fw-bold mb-0" style="color: var(--primary);">Pilih Paket Bibit</label>
                            <span id="stockBadgeHeader" class="badge bg-secondary-subtle text-secondary small">Pilih paket</span>
                        </div>
                        
                        <select id="productSelect" name="product" class="form-select mb-2" required
                            oninvalid="this.setCustomValidity('Silakan pilih paket bibit yang ingin dipesan')"
                            oninput="this.setCustomValidity('')">
                            <option value="" disabled selected>-- Pilih Paket Bibit --</option>
                            <?php if (!empty($products)): ?>
                                <?php foreach ($products as $p): ?>
                                    <?php 
                                        $pStock = intval($p['stock'] ?? 0);
                                        $isZero = ($pStock <= 0);
                                        $stockText = $isZero ? ' - [STOK HABIS]' : ($pStock <= 5 ? " - [STOK MENIPIS: {$pStock}]" : " - [Stok: {$pStock}]");
                                    ?>
                                    <option value="<?= htmlspecialchars($p['name']) ?>" 
                                            data-id="<?= $p['id'] ?>" 
                                            data-price="<?= $p['price'] ?>" 
                                            data-stock="<?= $pStock ?>">
                                        <?= htmlspecialchars($p['name']) ?> (Rp <?= number_format($p['price'], 0, ',', '.') ?>/pohon)<?= $stockText ?>
                                    </option>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <option value="Pilihan Hemat" data-id="1" data-price="2000" data-stock="250">Pilihan Hemat (Rp 2.000/pohon) - [Stok: 250]</option>
                                <option value="Pilihan Reguler" data-id="2" data-price="3000" data-stock="4">Pilihan Reguler + Tanam (Rp 3.000/pohon) - [STOK MENIPIS: 4]</option>
                            <?php endif; ?>
                        </select>

                        <!-- Kotak Peringatan Status Stok Real-time -->
                        <div id="stockNotificationBox" class="p-2 mb-3 rounded-2 small" style="display: none;"></div>

                        <label for="orderQty" class="form-label fw-bold" style="color: var(--primary);">Jumlah Pohon</label>
                        <input type="number" id="orderQty" name="quantity" class="form-control" min="10" value="" required
                            placeholder="Minimal 10 pohon"
                            oninvalid="this.setCustomValidity('Minimal pemesanan adalah 10 bibit pepaya')"
                            oninput="this.setCustomValidity('')">
                        
                        <!-- Pesan Validasi Kelebihan Stok -->
                        <div id="stockWarningMessage" class="text-danger small fw-semibold mt-1" style="display: none;"></div>
                    </div>

                    <!-- Ringkasan Checkout Lengkap (Syarat D & E) -->
                    <div class="cart-summary-box mb-3 p-3 bg-light rounded-3 border">
                        <div class="d-flex justify-content-between small text-muted mb-1">
                            <span>Harga Satuan Produk:</span>
                            <span id="summaryUnitPrice" class="fw-semibold text-dark">Rp 0 / pohon</span>
                        </div>
                        <div class="d-flex justify-content-between small text-muted mb-1">
                            <span>Jumlah Pembelian:</span>
                            <span id="summaryQuantity" class="fw-semibold text-dark">0 pohon</span>
                        </div>
                        <div class="d-flex justify-content-between small text-muted mb-2 pb-2 border-bottom">
                            <span>Subtotal Harga Produk:</span>
                            <strong class="text-dark" id="displaySubtotal">Rp 0</strong>
                        </div>
                        <div class="d-flex justify-content-between small text-muted mb-2 pb-2 border-bottom">
                            <span>Ongkos Kirim (<span id="summaryDistanceText">Jarak - km</span>):</span>
                            <strong class="text-success" id="displayShippingCost">Rp 0</strong>
                        </div>
                        <div class="total-row d-flex justify-content-between align-items-center pt-1">
                            <span class="fw-bold fs-6 text-dark">Total Pembayaran:</span>
                            <span class="total-price fw-bold text-success fs-5" id="displayTotal">Rp 0</span>
                        </div>
                    </div>

                    <!-- Pilihan Metode Pembayaran (Hanya QRIS & COD Sesuai Permintaan) -->
                    <div class="form-group mb-4">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <label class="form-label fw-bold mb-0" style="color: var(--primary);">Pilih Metode Pembayaran</label>
                            <span class="badge bg-light text-secondary border small">QRIS & COD</span>
                        </div>
                        <input type="hidden" id="paymentMethodInput" name="payment" value="QRIS">

                        <div class="payment-cards-grid d-flex flex-column gap-2">
                            <!-- Card 1: QRIS Manual (GoPay Merchant - Rekomendasi Utama) -->
                            <div class="payment-option-card active p-3 border rounded-3 position-relative cursor-pointer" 
                                 id="optQrisCard" onclick="selectPaymentMethod('QRIS')">
                                <div class="d-flex align-items-center justify-content-between">
                                    <div class="d-flex align-items-center gap-3">
                                        <div class="payment-icon-box rounded-circle bg-primary-subtle text-primary d-flex align-items-center justify-content-center" style="width: 44px; height: 44px;">
                                            <i class="fas fa-qrcode fs-5"></i>
                                        </div>
                                        <div>
                                            <div class="d-flex align-items-center gap-2">
                                                <strong class="text-dark d-block">QRIS Manual</strong>
                                                <span class="badge bg-primary-subtle text-primary border border-primary" style="font-size: 0.7rem;">Rekomendasi</span>
                                            </div>
                                            <small class="text-muted">GoPay Merchant, DANA, OVO, ShopeePay & Seluruh Mobile Banking (BCA, Mandiri, BRI, BNI)</small>
                                        </div>
                                    </div>
                                    <div class="form-check m-0">
                                        <input class="form-check-input payment-radio" type="radio" name="payment_radio" id="radioQris" value="QRIS" checked>
                                    </div>
                                </div>
                            </div>

                            <!-- Card 2: COD (Cash On Delivery) -->
                            <div class="payment-option-card p-3 border rounded-3 position-relative disabled-cod" 
                                 id="optCodCard" onclick="selectPaymentMethod('COD')">
                                <div class="d-flex align-items-center justify-content-between">
                                    <div class="d-flex align-items-center gap-3">
                                        <div class="payment-icon-box rounded-circle bg-warning-subtle text-warning d-flex align-items-center justify-content-center" style="width: 44px; height: 44px;">
                                            <i class="fas fa-truck-fast fs-5"></i>
                                        </div>
                                        <div>
                                            <div class="d-flex align-items-center gap-2">
                                                <strong class="text-dark d-block">COD (Bayar di Tempat)</strong>
                                                <span id="codBadge" class="badge bg-secondary-subtle text-secondary border" style="font-size: 0.7rem;">Min. 30 Bibit</span>
                                            </div>
                                            <small class="text-muted" id="codDesc">Bayar tunai kepada kurir saat bibit tiba di lokasi Anda</small>
                                        </div>
                                    </div>
                                    <div class="form-check m-0">
                                        <input class="form-check-input payment-radio" type="radio" name="payment_radio" id="radioCod" value="COD" disabled>
                                    </div>
                                </div>
                                <div id="codNoticeAlert" class="mt-2 p-2 bg-warning-subtle text-warning-emphasis border border-warning rounded-2 small" style="font-size: 0.78rem;">
                                    <i class="fas fa-info-circle me-1"></i> Pembayaran COD tersedia untuk pembelian minimal 30 bibit.
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Tombol Aksi Pesanan (Syarat 3 & Validasi Kelengkapan Alamat) -->
                    <?php if ($isCustomerActive && $hasCustomerAddress): ?>
                        <button type="submit" class="btn btn-primary btn-block btn-lg w-100 d-flex align-items-center justify-content-center gap-2" id="submitBtn">
                            <i class="fas fa-paper-plane fs-5" id="submitBtnIcon"></i>
                            <span id="submitBtnText">Lanjut ke Pembayaran QRIS</span>
                        </button>
                    <?php elseif ($isCustomerActive && !$hasCustomerAddress): ?>
                        <button type="button" class="btn btn-warning btn-block btn-lg w-100 d-flex align-items-center justify-content-center gap-2 shadow-sm fw-bold text-dark" id="submitBtn" onclick="handleRequireAddressOrder()">
                            <i class="fas fa-map-marked-alt fs-5"></i>
                            <span id="submitBtnText">Lengkapi Alamat Akun Sebelum Membuat Pesanan</span>
                        </button>
                    <?php else: ?>
                        <button type="button" class="btn btn-warning btn-block btn-lg w-100 d-flex align-items-center justify-content-center gap-2 shadow-sm fw-bold" id="submitBtn" onclick="handleRequireLoginOrder()">
                            <i class="fas fa-lock fs-5"></i>
                            <span id="submitBtnText">Silakan Login untuk Melanjutkan Pemesanan</span>
                        </button>
                    <?php endif; ?>
                </form>
            </div>
        </div>
    </div>
</section>
