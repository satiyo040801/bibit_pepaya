<!-- QRIS Payment Modal Component -->
<div id="qrisModal" class="modal" tabindex="-1" style="display: none;">
    <div class="modal-content" style="max-width: 520px; padding: 25px 25px 30px; border-radius: 16px;">
        <span class="close-modal close-qris-modal" id="closeQrisModalBtn">&times;</span>

        <div class="text-center mb-3">
            <span class="badge bg-success-subtle text-success border border-success px-3 py-2 rounded-pill fw-semibold mb-2">
                <i class="fas fa-check-circle me-1"></i> Pesanan Berhasil Dibuat
            </span>
            <h3 class="fw-bold mb-1" style="color: var(--dark);">Pembayaran via QRIS</h3>
            <p class="text-muted small mb-0">Scan kode QRIS di bawah untuk menyelesaikan pembayaran pesanan bibit Anda.</p>
        </div>

        <!-- Detail Tagihan Box -->
        <div class="p-3 mb-3 rounded-3" style="background: #f8faf9; border: 1.5px dashed #27ae60;">
            <div class="d-flex justify-content-between align-items-center mb-2 pb-2 border-bottom">
                <span class="text-muted small">Kode Pesanan:</span>
                <span class="fw-bold font-monospace text-dark" id="qrisOrderCode">-</span>
            </div>
            <div class="d-flex justify-content-between align-items-center mb-2">
                <span class="text-muted small">Paket Bibit:</span>
                <span class="fw-semibold text-dark text-end" id="qrisProductName">-</span>
            </div>
            <div class="d-flex justify-content-between align-items-center mb-2 pb-2 border-bottom">
                <span class="text-muted small">Jumlah Bibit:</span>
                <span class="fw-semibold text-dark" id="qrisQtyBonus">-</span>
            </div>
            <div class="d-flex justify-content-between align-items-center">
                <span class="fw-bold text-dark">Total yang Harus Dibayar:</span>
                <span class="fw-bold text-success fs-5" id="qrisTotalAmount">Rp 0</span>
            </div>
        </div>

        <!-- Gambar QRIS Barcode & Merchant Info -->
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
                <strong class="text-dark d-block" style="font-size: 0.85rem; letter-spacing: 0.5px;">MUHAMMAD JAMALULLAIL, TANAMAN HIAS</strong>
                <small class="text-muted font-monospace" style="font-size: 0.75rem;">NMID: ID1026637342688</small>
            </div>
            <img src="assets/images/qris.jpg?v=<?= file_exists(__DIR__ . '/../assets/images/qris.jpg') ? filemtime(__DIR__ . '/../assets/images/qris.jpg') : time() ?>" 
                 alt="QRIS GoPay Merchant - MUHAMMAD JAMALULLAIL, TANAMAN HIAS" 
                 id="qrisImage" 
                 class="img-fluid rounded-3 mb-2 shadow-sm" 
                 style="max-width: 100%; width: 280px; height: auto; object-fit: contain; border: 1px solid #e2e8f0;">
            <div class="d-flex flex-column align-items-center gap-1 mt-2">
                <a href="assets/images/qris.jpg" download="QRIS-MUHAMMAD-JAMALULLAIL.jpg" class="btn btn-outline-success btn-sm rounded-pill px-3 py-1 fw-semibold" style="font-size: 0.8rem;">
                    <i class="fas fa-download me-1"></i> Unduh / Simpan Gambar QRIS
                </a>
                <span class="text-muted mt-1" style="font-size: 0.75rem;">
                    <i class="fas fa-shield-alt text-success me-1"></i> Terima QRIS: GoPay, DANA, OVO, ShopeePay, BCA, Mandiri, BRI, BNI & M-Banking lainnya
                </span>
            </div>
        </div>

        <!-- Petunjuk Singkat -->
        <div class="bg-light p-3 rounded-3 mb-4 small text-secondary">
            <strong class="d-block mb-1 text-dark"><i class="fas fa-info-circle text-primary me-1"></i> Petunjuk Pembayaran:</strong>
            <ol class="mb-0 ps-3" style="line-height: 1.6;">
                <li>Buka aplikasi <strong>GoPay, DANA, OVO, ShopeePay</strong>, atau <strong>Mobile Banking</strong> pilihan Anda (BCA, BRI, Mandiri, BNI, dll).</li>
                <li>Pilih menu <strong>Scan / Bayar QR</strong> (Jika menggunakan HP, pilih opsi <em>"Ambil / Scan dari Galeri"</em> menggunakan gambar yang telah diunduh).</li>
                <li>Pastikan nama merchant yang muncul: <strong class="text-dark">MUHAMMAD JAMALULLAIL, TANAMAN HIAS</strong>.</li>
                <li>Masukkan nominal pembayaran sesuai tagihan: <strong class="text-success" id="qrisInstructionTotal">Rp 0</strong>.</li>
                <li>Selesaikan transaksi dan simpan tangkapan layar / bukti transfer.</li>
            </ol>
        </div>

        <!-- Tombol Aksi Konfirmasi WhatsApp -->
        <div class="d-grid gap-2">
            <a href="#" id="confirmWaBtn" target="_blank" class="btn btn-primary btn-lg fw-bold d-flex align-items-center justify-content-center gap-2" style="background: #25D366; border-color: #25D366;">
                <i class="fab fa-whatsapp fs-4"></i>
                <span>Konfirmasi ke WA & Kirim Bukti</span>
            </a>
            <button type="button" class="btn btn-outline-secondary btn-sm" id="closeQrisBtn">
                Tutup Jendela Pembayaran
            </button>
        </div>
    </div>
</div>

