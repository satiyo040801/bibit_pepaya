<?php
/**
 * Customer User Guide (Panduan Penggunaan Website untuk Akun Pelanggan)
 * Sederhana, ringkas, dan mudah dipahami oleh pembeli/petani
 */

require_once __DIR__ . '/auth_check.php';

$pageTitle = 'Panduan Penggunaan';
$currentPage = 'guide';

require_once __DIR__ . '/components/header.php';
?>

<div class="customer-main-wrapper">
    <?php require_once __DIR__ . '/components/sidebar.php'; ?>
    <?php require_once __DIR__ . '/components/navbar.php'; ?>

    <div class="customer-content-area">
        <!-- Header Banner -->
        <div class="card-custom p-4 mb-4 border-0" style="background: linear-gradient(135deg, #1b2e23 0%, #27ae60 100%); color: #ffffff;">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
                <div class="d-flex align-items-center gap-3">
                    <div class="rounded-circle bg-white text-success d-flex align-items-center justify-content-center shadow" style="width: 58px; height: 58px; flex-shrink: 0;">
                        <i class="fas fa-book-open fs-3"></i>
                    </div>
                    <div>
                        <h4 class="fw-bold mb-1">Panduan Penggunaan Website BaleBibit</h4>
                        <p class="mb-0 text-white-50 small">
                            Petunjuk praktis dan sangat mudah untuk memesan bibit pepaya, membayar, dan memantau pesanan Anda.
                        </p>
                    </div>
                </div>
                <div>
                    <a href="../index.php#order" class="btn btn-light text-success fw-bold btn-sm px-3 py-2 shadow-sm">
                        <i class="fas fa-shopping-cart me-1"></i> Mulai Pesan Bibit
                    </a>
                </div>
            </div>
        </div>

        <!-- 4 Langkah Mudah Alur Pembelian -->
        <div class="mb-4">
            <h5 class="fw-bold text-dark mb-3">
                <i class="fas fa-list-ol text-success me-2"></i> 4 Langkah Mudah Belanja Bibit Pepaya
            </h5>

            <div class="row g-3">
                <!-- Langkah 1 -->
                <div class="col-lg-6 col-md-12">
                    <div class="card-custom p-4 h-100 border-start border-4 border-success">
                        <div class="d-flex align-items-center gap-3 mb-3">
                            <span class="badge bg-success rounded-circle d-flex align-items-center justify-content-center fs-5" style="width: 42px; height: 42px;">1</span>
                            <div>
                                <h6 class="fw-bold text-dark mb-0 fs-6">Atur Alamat Rumah Anda</h6>
                                <small class="text-muted">Cukup lakukan 1 kali di akun Anda</small>
                            </div>
                        </div>
                        <p class="small text-secondary mb-3" style="line-height: 1.6;">
                            Masuk ke menu <strong>Alamat & Ongkos Kirim</strong> di akun Anda. Masukkan alamat lengkap dan tandai pin lokasi rumah Anda di peta.
                        </p>
                        <div class="p-2 bg-light rounded-3 border small mb-3">
                            <strong class="text-success"><i class="fas fa-check-circle me-1"></i> Keuntungan:</strong>
                            <div class="text-muted mt-1">
                                Saat Anda memesan bibit, nama, WhatsApp, dan alamat langsung <strong>terisi otomatis</strong> tanpa perlu mengetik ulang, dan ongkos kirim langsung terhitung akurat sesuai jarak kebun.
                            </div>
                        </div>
                        <a href="address.php" class="btn btn-outline-success btn-sm fw-semibold w-100">
                            <i class="fas fa-map-location-dot me-1"></i> Atur Alamat Saya
                        </a>
                    </div>
                </div>

                <!-- Langkah 2 -->
                <div class="col-lg-6 col-md-12">
                    <div class="card-custom p-4 h-100 border-start border-4 border-primary">
                        <div class="d-flex align-items-center gap-3 mb-3">
                            <span class="badge bg-primary rounded-circle d-flex align-items-center justify-content-center fs-5" style="width: 42px; height: 42px;">2</span>
                            <div>
                                <h6 class="fw-bold text-dark mb-0 fs-6">Pilih Paket Bibit & Jumlah Pohon</h6>
                                <small class="text-muted">Pilih bibit pepaya kualitas unggul</small>
                            </div>
                        </div>
                        <p class="small text-secondary mb-3" style="line-height: 1.6;">
                            Buka halaman toko / formulir pemesanan, pilih paket bibit pepaya yang Anda inginkan (misal Paket Hemat Rp 2.000/pohon), lalu masukkan jumlah bibit yang ingin dibeli (minimal 10 bibit).
                        </p>
                        <div class="p-2 bg-light rounded-3 border small mb-3">
                            <strong class="text-primary"><i class="fas fa-info-circle me-1"></i> Info Otomatis:</strong>
                            <div class="text-muted mt-1">
                                Subtotal harga bibit, jarak pengiriman (km), dan total pembayaran akan langsung dihitung otomatis oleh sistem di layar Anda.
                            </div>
                        </div>
                        <a href="../index.php#order" class="btn btn-outline-primary btn-sm fw-semibold w-100">
                            <i class="fas fa-seedling me-1"></i> Formulir Pemesanan Bibit
                        </a>
                    </div>
                </div>

                <!-- Langkah 3 -->
                <div class="col-lg-6 col-md-12">
                    <div class="card-custom p-4 h-100 border-start border-4 border-warning">
                        <div class="d-flex align-items-center gap-3 mb-3">
                            <span class="badge bg-warning text-dark rounded-circle d-flex align-items-center justify-content-center fs-5" style="width: 42px; height: 42px;">3</span>
                            <div>
                                <h6 class="fw-bold text-dark mb-0 fs-6">Pilih Pembayaran (QRIS atau COD)</h6>
                                <small class="text-muted">Tersedia 2 metode pembayaran resmi</small>
                            </div>
                        </div>
                        <div class="d-flex flex-column gap-2 mb-3 small">
                            <div class="p-2 bg-warning-subtle rounded border border-warning">
                                <strong><i class="fas fa-qrcode me-1 text-warning-emphasis"></i> 1. Metode QRIS Manual:</strong>
                                <div class="text-secondary mt-1">
                                    Scan barcode QRIS lewat GoPay, DANA, OVO, ShopeePay, BCA, Mandiri, BRI, dll. 
                                    <br><span class="text-danger fw-bold">* Batas waktu pembayaran & kirim bukti adalah 5 menit.</span> Jika lewat 5 menit belum kirim bukti, pesanan batal otomatis.
                                </div>
                            </div>
                            <div class="p-2 bg-light rounded border">
                                <strong><i class="fas fa-hand-holding-dollar me-1 text-success"></i> 2. Metode COD (Bayar di Tempat):</strong>
                                <div class="text-secondary mt-1">
                                    Minimal pembelian <strong>30 bibit</strong>. Anda bayar tunai pas ke kurir saat bibit tiba di lokasi Anda.
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Langkah 4 -->
                <div class="col-lg-6 col-md-12">
                    <div class="card-custom p-4 h-100 border-start border-4 border-info">
                        <div class="d-flex align-items-center gap-3 mb-3">
                            <span class="badge bg-info text-white rounded-circle d-flex align-items-center justify-content-center fs-5" style="width: 42px; height: 42px;">4</span>
                            <div>
                                <h6 class="fw-bold text-dark mb-0 fs-6">Pantau Status & Pembatalan Pesanan</h6>
                                <small class="text-muted">Periksa proses pengiriman bibit Anda</small>
                            </div>
                        </div>
                        <p class="small text-secondary mb-2" style="line-height: 1.6;">
                            Buka menu <strong>Pesanan Saya</strong> untuk memantau tahapan status bibit dan riwayat pesanan Anda:
                        </p>
                        <div class="d-flex flex-wrap gap-1 mb-3">
                            <span class="badge bg-secondary">1. Belum Bayar</span>
                            <i class="fas fa-arrow-right text-muted small align-self-center"></i>
                            <span class="badge bg-warning text-dark">2. Diproses</span>
                            <i class="fas fa-arrow-right text-muted small align-self-center"></i>
                            <span class="badge bg-primary">3. Dikirim</span>
                            <i class="fas fa-arrow-right text-muted small align-self-center"></i>
                            <span class="badge bg-success">4. Selesai</span>
                        </div>
                        <div class="p-2 bg-light rounded-3 border small mb-3">
                            <strong class="text-danger"><i class="fas fa-undo-alt me-1"></i> Pembatalan Mandiri (10 Menit):</strong>
                            <div class="text-muted mt-1">
                                Ingin mengubah data atau membatalkan pesanan? Anda dapat membatalkannya sendiri di akun Anda dalam waktu maksimal <strong>10 menit</strong> setelah pesanan dibuat.
                            </div>
                        </div>
                        <a href="orders.php" class="btn btn-outline-info btn-sm fw-semibold w-100">
                            <i class="fas fa-box-open me-1"></i> Buka Pesanan Saya
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <!-- Tabel Ringkasan Aturan Penting -->
        <div class="card-custom p-4 mb-4">
            <h5 class="fw-bold text-dark mb-3">
                <i class="fas fa-info-circle text-success me-2"></i> Ringkasan Aturan Penting yang Perlu Diketahui
            </h5>

            <div class="table-responsive">
                <table class="table table-bordered table-hover align-middle mb-0 small">
                    <thead class="table-light">
                        <tr>
                            <th style="width: 28%;">Aturan / Fitur</th>
                            <th style="width: 32%;">Ketentuan Waktu & Jumlah</th>
                            <th style="width: 40%;">Penjelasan Singkat</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td class="fw-bold text-dark">
                                <i class="fas fa-clock text-warning me-1"></i> Batas Waktu Bayar QRIS
                            </td>
                            <td><span class="badge bg-warning text-dark font-monospace fs-6">5 Menit</span></td>
                            <td class="text-muted">Setelah memesan via QRIS, segera bayar dan kirim bukti transfer dalam 5 menit. Jika waktu habis, pesanan otomatis batal oleh sistem.</td>
                        </tr>
                        <tr>
                            <td class="fw-bold text-dark">
                                <i class="fas fa-undo-alt text-danger me-1"></i> Pembatalan Pesanan Mandiri
                            </td>
                            <td><span class="badge bg-danger font-monospace fs-6">10 Menit</span></td>
                            <td class="text-muted">Anda dapat membatalkan pesanan sendiri langsung dari menu Pesanan Saya maksimal dalam 10 menit setelah pesanan dibuat.</td>
                        </tr>
                        <tr>
                            <td class="fw-bold text-dark">
                                <i class="fas fa-boxes-stacked text-success me-1"></i> Minimal Pemesanan QRIS
                            </td>
                            <td><span class="badge bg-success font-monospace fs-6">10 Pohon</span></td>
                            <td class="text-muted">Pemesanan online dengan pembayaran QRIS dapat dimulai dari minimal 10 bibit pohon.</td>
                        </tr>
                        <tr>
                            <td class="fw-bold text-dark">
                                <i class="fas fa-hand-holding-dollar text-primary me-1"></i> Minimal Pemesanan COD
                            </td>
                            <td><span class="badge bg-primary font-monospace fs-6">30 Pohon</span></td>
                            <td class="text-muted">Metode bayar di tempat (COD) hanya tersedia untuk pembelian minimal 30 bibit demi efisiensi kurir kebun.</td>
                        </tr>
                        <tr>
                            <td class="fw-bold text-dark">
                                <i class="fas fa-route text-success me-1"></i> Perhitungan Ongkos Kirim
                            </td>
                            <td><span class="badge bg-secondary font-monospace fs-6">Otomatis GPS</span></td>
                            <td class="text-muted">Ongkir dihitung otomatis berdasarkan rute jarak tempuh dari Kebun Dames Damai ke alamat pin peta rumah Anda.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Tanya Jawab Singkat (FAQ) -->
        <div class="card-custom p-4 mb-4">
            <h5 class="fw-bold text-dark mb-3">
                <i class="fas fa-circle-question text-success me-2"></i> Pertanyaan yang Sering Ditanyakan (FAQ)
            </h5>

            <div class="accordion accordion-flush" id="faqAccordion">
                <div class="accordion-item border-bottom">
                    <h2 class="accordion-header">
                        <button class="accordion-button collapsed fw-semibold text-dark py-3" type="button" data-bs-toggle="collapse" data-bs-target="#faq1">
                            1. Bagaimana cara mengunggah bukti pembayaran QRIS jika jendelanya tertutup?
                        </button>
                    </h2>
                    <div id="faq1" class="accordion-collapse collapse" data-bs-parent="#faqAccordion">
                        <div class="accordion-body text-secondary small pt-0 pb-3">
                            Jangan khawatir. Anda cukup masuk ke menu <strong>Pesanan Saya</strong> di akun Anda. Di sana tersedia tombol hijau <em>"Unggah Bukti"</em> selama masih dalam batas waktu 5 menit.
                        </div>
                    </div>
                </div>

                <div class="accordion-item border-bottom">
                    <h2 class="accordion-header">
                        <button class="accordion-button collapsed fw-semibold text-dark py-3" type="button" data-bs-toggle="collapse" data-bs-target="#faq2">
                            2. Apa yang terjadi jika batas waktu pembayaran 5 menit terlewat?
                        </button>
                    </h2>
                    <div id="faq2" class="accordion-collapse collapse" data-bs-parent="#faqAccordion">
                        <div class="accordion-body text-secondary small pt-0 pb-3">
                            Pesanan Anda akan otomatis dibatalkan oleh sistem demi menjaga ketersediaan stok bibit di kebun. Anda tidak akan dikenakan denda apapun dan bisa langsung membuat pesanan baru kapan saja.
                        </div>
                    </div>
                </div>

                <div class="accordion-item border-bottom">
                    <h2 class="accordion-header">
                        <button class="accordion-button collapsed fw-semibold text-dark py-3" type="button" data-bs-toggle="collapse" data-bs-target="#faq3">
                            3. Bagaimana cara menghubungi pihak kebun jika saya ingin bertanya?
                        </button>
                    </h2>
                    <div id="faq3" class="accordion-collapse collapse" data-bs-parent="#faqAccordion">
                        <div class="accordion-body text-secondary small pt-0 pb-3">
                            Di setiap kartu pesanan terdapat tombol hijau <em>"Chat Admin"</em> via WhatsApp. Anda dapat langsung berkonsultasi mengenai bibit, jadwal pengantaran, atau pembayaran langsung dengan tim pengelola kebun.
                        </div>
                    </div>
                </div>

                <div class="accordion-item border-bottom">
                    <h2 class="accordion-header">
                        <button class="accordion-button collapsed fw-semibold text-dark py-3" type="button" data-bs-toggle="collapse" data-bs-target="#faq4">
                            4. Kapan pesanan bibit pepaya saya akan diantar ke rumah?
                        </button>
                    </h2>
                    <div id="faq4" class="accordion-collapse collapse" data-bs-parent="#faqAccordion">
                        <div class="accordion-body text-secondary small pt-0 pb-3">
                            Setelah pembayaran QRIS diverifikasi atau pesanan COD dikonfirmasi oleh admin, bibit akan langsung diseleksi dan dikemas di kebun, kemudian dikirimkan sesuai estimasi jarak dan waktu perjalanan kurir ke lokasi Anda.
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Bantuan Cepat WhatsApp -->
        <div class="card-custom p-4 bg-light border text-center">
            <h6 class="fw-bold text-dark mb-1">Masih Mengalami Kendala atau Butuh Bantuan?</h6>
            <p class="text-muted small mb-3">Tim layanan pelanggan BaleBibit siap membantu Anda setiap hari kerja.</p>
            <div class="d-flex justify-content-center gap-2 flex-wrap">
                <a href="https://wa.me/6285955347125?text=Halo%20Admin%20BaleBibit,%20saya%20pelanggan%20ingin%20bertanya%20tentang%20pemesanan%20bibit%20pepaya." target="_blank" class="btn btn-success fw-bold btn-sm px-4 py-2">
                    <i class="fab fa-whatsapp me-2 fs-6"></i> Hubungi WhatsApp Admin (0859-5534-7125)
                </a>
                <a href="orders.php" class="btn btn-outline-secondary fw-semibold btn-sm px-3 py-2">
                    <i class="fas fa-box-open me-1"></i> Buka Pesanan Saya
                </a>
            </div>
        </div>
    </div> <!-- End customer-content-area -->

<?php require_once __DIR__ . '/components/footer.php'; ?>
