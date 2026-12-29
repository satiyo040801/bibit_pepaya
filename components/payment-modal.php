<?php
/**
 * Komponen Modal Pembayaran Terpadu (Transfer Bank, QRIS, & COD)
 * Sesuai Dokumen Spesifikasi Sistem Pembayaran Manual BaleBibit
 */

require_once __DIR__ . '/../config/database.php';

$db = getDBConnection();
$activeQris = [
    'nama_pemilik' => 'MUHAMMAD JAMALULLAIL, TANAMAN HIAS',
    'gambar_qris' => 'assets/images/qris.jpg',
    'nama_bank' => 'QRIS GPN'
];

if ($db) {
    try {
        foreach (getPaymentMethods($db, true) as $row) {
            if (($row['jenis_pembayaran'] ?? '') === 'qris') {
                $activeQris['nama_pemilik'] = !empty($row['nama_pemilik']) ? $row['nama_pemilik'] : $activeQris['nama_pemilik'];
                if (!empty($row['gambar_qris'])) $activeQris['gambar_qris'] = $row['gambar_qris'];
            }
        }
    } catch (Exception $e) {}
}

$qrisImgPath = $activeQris['gambar_qris'];
$qrisTime = file_exists(__DIR__ . '/../' . $qrisImgPath) ? filemtime(__DIR__ . '/../' . $qrisImgPath) : time();
?>

<!-- Unified Payment Modal Component -->
<div id="paymentModal" class="modal" tabindex="-1" style="display: none;">
    <div class="modal-content" style="max-width: 540px; padding: 25px 25px 30px; border-radius: 16px;">
        <span class="close-modal close-payment-modal" id="closePaymentModalBtn">&times;</span>

        <!-- Header Status Pesanan Berhasil Dibuat -->
        <div class="text-center mb-3">
            <span class="badge bg-success-subtle text-success border border-success px-3 py-2 rounded-pill fw-semibold mb-2" id="paymentHeaderBadge">
                <i class="fas fa-check-circle me-1"></i> Pesanan Berhasil Dibuat
            </span>
            <h3 class="fw-bold mb-1" id="paymentModalTitle" style="color: var(--dark);">Selesaikan Pembayaran</h3>
            <p class="text-muted small mb-0" id="paymentModalSubtitle">Silakan selesaikan pembayaran sesuai petunjuk di bawah ini.</p>
        </div>

        <!-- Detail Tagihan Box (Terintegrasi Ongkos Kirim Otomatis) -->
        <div class="p-3 mb-3 rounded-3" style="background: #f8faf9; border: 1.5px dashed #27ae60;">
            <div class="d-flex justify-content-between align-items-center mb-2 pb-2 border-bottom">
                <span class="text-muted small">Nomor Pesanan:</span>
                <span class="fw-bold font-monospace text-dark fs-6" id="paymentOrderCode">-</span>
            </div>
            <div class="d-flex justify-content-between align-items-center mb-2">
                <span class="text-muted small">Paket Bibit:</span>
                <span class="fw-semibold text-dark text-end" id="paymentProductName">-</span>
            </div>
            <div class="d-flex justify-content-between align-items-center mb-2">
                <span class="text-muted small">Jumlah Bibit:</span>
                <span class="fw-semibold text-dark" id="paymentQtyBonus">-</span>
            </div>
            <div class="d-flex justify-content-between align-items-center mb-2">
                <span class="text-muted small">Subtotal Produk:</span>
                <span class="fw-semibold text-dark" id="paymentSubtotal">Rp 0</span>
            </div>
            <div class="d-flex justify-content-between align-items-center mb-2 pb-2 border-bottom">
                <span class="text-muted small">Ongkir (<span id="paymentDistanceText">0 km</span>):</span>
                <span class="fw-semibold text-success" id="paymentShippingCostText">Rp 0</span>
            </div>
            <div class="d-flex justify-content-between align-items-center mb-2 pb-2 border-bottom">
                <span class="text-muted small">Metode Pembayaran:</span>
                <span class="badge bg-success" id="paymentMethodBadge">QRIS</span>
            </div>
            <div class="d-flex justify-content-between align-items-center">
                <span class="fw-bold text-dark fs-6">Total Pembayaran:</span>
                <span class="fw-bold text-success fs-5" id="paymentTotalAmount">Rp 0</span>
            </div>
        </div>

        <!-- ==========================================================
             VIEW: QRIS MANUAL (Syarat C)
             ========================================================== -->
        <div id="viewQris" class="payment-method-view" style="display: none;">
            <!-- Kotak Batas Waktu Pembayaran QRIS (Maksimal 5 Menit Otomatis Batal) -->
            <div id="qrisExpiryBox" class="p-3 mb-3 rounded-3 text-center" style="background: #fffdf5; border: 1.5px solid #f59e0b;">
                <div class="d-flex align-items-center justify-content-between mb-1">
                    <span class="small fw-bold text-dark">
                        <i class="fas fa-clock text-warning me-1"></i> Batas Waktu Pembayaran QRIS:
                    </span>
                    <span id="qrisExpiryCountdown" class="badge bg-warning text-dark font-monospace fs-6 px-3 py-1">05:00</span>
                </div>
                <p class="small text-muted mb-0 text-start" style="font-size: 0.75rem; line-height: 1.4;">
                    Harap segera bayar dan kirim bukti transfer. Jika dalam <strong>5 menit</strong> belum ada bukti, pesanan akan <strong>batal otomatis</strong> oleh sistem.
                </p>
                <div id="qrisExpiredAlert" class="alert alert-danger p-2 small mt-2 mb-0 fw-semibold text-start" style="display: none; font-size: 0.75rem;">
                    <i class="fas fa-times-circle me-1"></i> Batas waktu pembayaran QRIS telah habis (5 menit). Pesanan ini telah otomatis batal.
                </div>
            </div>

            <div class="text-center my-3 p-3 bg-white border rounded-3 shadow-sm mx-auto" style="max-width: 340px;">
                <div class="d-flex justify-content-center align-items-center gap-2 mb-2">
                    <span class="badge bg-primary-subtle text-primary fw-semibold px-2 py-1" style="font-size: 0.75rem;">
                        <i class="fas fa-store me-1"></i> GoPay Merchant
                    </span>
                    <span class="badge bg-success-subtle text-success fw-semibold px-2 py-1" style="font-size: 0.75rem;">
                        <i class="fas fa-qrcode me-1"></i> QRIS GPN
                    </span>
                </div>
                <div class="mb-2">
                    <strong class="text-dark d-block" style="font-size: 0.85rem;"><?= htmlspecialchars($activeQris['nama_pemilik']) ?></strong>
                    <small class="text-muted font-monospace" style="font-size: 0.75rem;">NMID: ID1026637342688</small>
                </div>
                <img src="<?= htmlspecialchars($qrisImgPath) ?>?v=<?= $qrisTime ?>" 
                     alt="Kode QRIS Toko" 
                     id="qrisModalImage" 
                     class="img-fluid rounded-3 mb-2 shadow-sm" 
                     style="max-width: 100%; width: 280px; height: auto; object-fit: contain; border: 1px solid #e2e8f0;">
                <div class="d-flex flex-column align-items-center gap-1 mt-2">
                    <a href="<?= htmlspecialchars($qrisImgPath) ?>" download="QRIS-BaleBibit.jpg" class="btn btn-outline-success btn-sm rounded-pill px-3 py-1 fw-semibold" style="font-size: 0.8rem;">
                        <i class="fas fa-download me-1"></i> Unduh / Simpan Gambar QRIS
                    </a>
                    <span class="text-muted mt-1" style="font-size: 0.75rem;">
                        <i class="fas fa-shield-alt text-success me-1"></i> Scan dari Galeri HP di GoPay, DANA, BCA, BRI, Mandiri, dll
                    </span>
                </div>
            </div>

            <!-- Form Upload Bukti QRIS -->
            <div class="p-3 border rounded-3 mb-3 bg-light">
                <strong class="d-block mb-2 text-dark small"><i class="fas fa-cloud-upload-alt text-success me-1"></i> Unggah Bukti Transaksi QRIS:</strong>
                <div class="mb-2">
                    <input type="file" id="qrisProofFile" class="form-control form-control-sm" accept="image/*,application/pdf">
                    <small class="text-muted" style="font-size: 0.72rem;">Format: Tangkapan Layar (Screenshot) JPG, PNG, atau PDF (Maks. 5 MB)</small>
                </div>
                <div id="qrisProofPreview" class="text-center my-2" style="display: none;">
                    <img src="" alt="Pratinjau Bukti" class="img-thumbnail" style="max-height: 120px;">
                </div>
                <button type="button" class="btn btn-success btn-sm w-100 fw-bold" id="uploadQrisProofBtn" onclick="submitPaymentProof('qrisProofFile', 'QRIS')">
                    <i class="fas fa-upload me-1"></i> Kirim Bukti Pembayaran QRIS
                </button>
                <div id="qrisProofStatus" class="mt-2 small fw-semibold" style="display: none;"></div>
            </div>
        </div>

        <!-- ==========================================================
             VIEW 3: COD / BAYAR DI TEMPAT (Syarat D)
             ========================================================== -->
        <div id="viewCod" class="payment-method-view" style="display: none;">
            <div class="p-3 bg-warning-subtle border border-warning rounded-3 mb-3 text-center">
                <div class="rounded-circle bg-warning text-dark d-inline-flex align-items-center justify-content-center mb-2" style="width: 50px; height: 50px;">
                    <i class="fas fa-hand-holding-dollar fs-4"></i>
                </div>
                <h5 class="fw-bold text-dark mb-1">Metode COD (Bayar di Tempat)</h5>
                <p class="small text-secondary mb-2">
                    Pesanan Anda telah kami catat dengan status: <br>
                    <span class="badge bg-warning text-dark fw-bold">Belum Dibayar (COD)</span> &bull; 
                    <span class="badge bg-info text-dark fw-bold">Menunggu Konfirmasi Pesanan</span>
                </p>
                <div class="bg-white p-2 rounded border small text-start">
                    <strong><i class="fas fa-truck-moving text-primary me-1"></i> Ketentuan Pengiriman COD:</strong>
                    <ul class="mb-0 ps-3 mt-1">
                        <li>Pesanan ini memenuhi syarat minimal 30 bibit pepaya.</li>
                        <li>Admin akan menghubungi nomor WhatsApp Anda untuk validasi alamat & jadwal kirim.</li>
                        <li>Silakan siapkan uang tunai pas sebesar <strong class="text-success" id="codTotalText">Rp 0</strong> saat bibit diserahterimakan.</li>
                    </ul>
                </div>
            </div>
        </div>

        <!-- Kotak Pembatalan Pesanan Mandiri (Maksimal 10 Menit) -->
        <div id="paymentCancelBox" class="p-2 px-3 bg-light border rounded-3 mb-3">
            <div class="d-flex align-items-center justify-content-between">
                <div>
                    <span class="small fw-semibold text-secondary d-block">
                        <i class="fas fa-undo-alt text-danger me-1"></i> Batalkan Pesanan (Maks. 10 Menit)
                    </span>
                    <small class="text-muted" style="font-size: 0.72rem;">Sisa waktu: <span id="paymentCancelCountdown" class="font-monospace fw-bold text-danger">10:00</span></small>
                </div>
                <button type="button" class="btn btn-outline-danger btn-sm py-1 px-3 fw-semibold" id="btnCancelOrderInModal" onclick="cancelActiveOrderFromModal()" style="font-size: 0.75rem;">
                    <i class="fas fa-times me-1"></i> Batalkan
                </button>
            </div>
            <div id="paymentCancelExpiredNote" class="text-danger small mt-1 fw-semibold" style="display: none; font-size: 0.72rem;">
                <i class="fas fa-lock me-1"></i> Batas waktu pembatalan 10 menit telah berakhir.
            </div>
        </div>

        <!-- Tombol Aksi Konfirmasi WhatsApp -->
        <div class="d-grid gap-2">
            <a href="#" id="paymentConfirmWaBtn" target="_blank" class="btn btn-primary btn-lg fw-bold d-flex align-items-center justify-content-center gap-2" style="background: #25D366; border-color: #25D366;">
                <i class="fab fa-whatsapp fs-4"></i>
                <span id="paymentWaBtnText">Konfirmasi ke WhatsApp Admin</span>
            </a>
            <button type="button" class="btn btn-outline-secondary btn-sm" id="closePaymentBtn">
                Tutup Jendela Ini
            </button>
        </div>
    </div>
</div>

