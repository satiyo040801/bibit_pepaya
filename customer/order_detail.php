<?php
/**
 * Customer Order Detail & Actions (Syarat E)
 */

require_once __DIR__ . '/auth_check.php';

$pageTitle = 'Detail Pesanan';
$currentPage = 'orders';

$orderCode = trim($_GET['code'] ?? '');
$message = '';
$messageType = '';

$order = null;
$proof = null;
$history = [];

// Ambil Data Pesanan (Pelanggan hanya memiliki hak akses melihat status pesanan)
if ($db && !empty($orderCode) && $customerId > 0) {
    try {
        // Cek dan eksekusi auto-cancel jika pesanan QRIS telah melewati batas 10 menit
        autoCancelExpiredQrisOrders($db, $orderCode);

        $stmt = $db->prepare("
            SELECT o.*,
                   dp.produk_id AS product_id,
                   dp.nama_produk AS product_name,
                   dp.jumlah AS quantity,
                   dp.jumlah_bonus AS bonus_quantity,
                   dp.harga_satuan AS price_per_item,
                   TIMESTAMPDIFF(SECOND, o.created_at, NOW()) AS elapsed_seconds,
                   pay.id AS id_bukti,
                   pay.bukti_pembayaran AS bukti_path,
                   pay.status_verifikasi AS bukti_status,
                   pay.catatan_admin AS bukti_catatan,
                   pay.tanggal_pembayaran AS bukti_tgl_bayar
            FROM pesanan o
            LEFT JOIN (
                SELECT pesanan_id,
                       MIN(produk_id) AS produk_id,
                       GROUP_CONCAT(nama_produk SEPARATOR ', ') AS nama_produk,
                       SUM(jumlah) AS jumlah,
                       SUM(jumlah_bonus) AS jumlah_bonus,
                       MAX(harga_satuan) AS harga_satuan
                FROM detail_pesanan
                GROUP BY pesanan_id
            ) dp ON o.id = dp.pesanan_id
            LEFT JOIN (
                SELECT p1.* FROM pembayaran p1
                INNER JOIN (
                    SELECT order_id, MAX(id) AS max_id
                    FROM pembayaran GROUP BY order_id
                ) p2 ON p1.id = p2.max_id
            ) pay ON o.id = pay.order_id
            WHERE o.order_code = :code AND o.id_pelanggan = :cid
            LIMIT 1
        ");
        $stmt->execute([':code' => $orderCode, ':cid' => $customerId]);
        $order = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($order) {
            $stmtHist = $db->prepare("
                SELECT id, pesanan_id AS order_id,
                       nilai_lama AS status_sebelumnya,
                       nilai_baru AS status_baru,
                       keterangan, diubah_oleh, created_at
                FROM riwayat
                WHERE jenis_riwayat = 'pesanan' AND pesanan_id = :oid
                ORDER BY id ASC
            ");
            $stmtHist->execute([':oid' => $order['id']]);
            $history = $stmtHist->fetchAll(PDO::FETCH_ASSOC);
        }
    } catch (PDOException $e) {
        error_log("Order detail fetch error: " . $e->getMessage());
    }
}

$qrisInfo = $order ? getQrisPaymentLimitInfo($order) : null;

require_once __DIR__ . '/components/header.php';
?>

<div class="customer-main-wrapper">
    <?php require_once __DIR__ . '/components/sidebar.php'; ?>
    <?php require_once __DIR__ . '/components/navbar.php'; ?>

    <div class="customer-content-area">
        <?php if (!empty($message)): ?>
            <div class="alert alert-<?= $messageType ?> alert-dismissible fade show mb-4 d-flex align-items-center gap-2" role="alert">
                <i class="fas fa-<?= $messageType === 'success' ? 'check-circle' : 'exclamation-circle' ?> fs-5"></i>
                <div><?= htmlspecialchars($message) ?></div>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <?php if ($order): ?>
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
                <div>
                    <div class="d-flex align-items-center gap-2">
                        <a href="orders.php" class="btn btn-sm btn-light border" title="Kembali ke Riwayat Pesanan">
                            <i class="fas fa-arrow-left"></i>
                        </a>
                        <h4 class="fw-bold mb-0" style="color: var(--bb-dark);">
                            Pesanan #<?= htmlspecialchars($order['order_code']) ?>
                        </h4>
                        <span class="badge <?= getOrderStatusBadge($order['order_status']) ?> px-3 py-2">
                            <?= htmlspecialchars($order['order_status']) ?>
                        </span>
                    </div>
                    <small class="text-muted">Tanggal Transaksi: <?= date('d F Y, H:i', strtotime($order['created_at'])) ?> WIB</small>
                </div>

                <div class="d-flex gap-2">
                    <a href="orders.php?code=<?= urlencode($order['order_code']) ?>" class="btn btn-outline-success btn-sm fw-bold">
                        <i class="fas fa-box-open me-1"></i> Pesanan Saya
                    </a>
                    <a href="invoice.php?code=<?= urlencode($order['order_code']) ?>" target="_blank" class="btn btn-outline-secondary btn-sm fw-bold">
                        <i class="fas fa-print me-1"></i> Cetak Invoice
                    </a>
                </div>
            </div>

            <div class="row g-4">
                <!-- Kolom Kiri: Rincian Produk & Pengiriman -->
                <div class="col-lg-8">
                    <!-- Card Produk -->
                    <div class="card-custom p-4 mb-4">
                        <h5 class="fw-bold text-dark mb-3 pb-2 border-bottom">
                            <i class="fas fa-seedling text-success me-2"></i> Produk yang Dipesan
                        </h5>

                        <div class="p-3 bg-light rounded-3 border mb-3">
                            <div class="d-flex justify-content-between align-items-start mb-2">
                                <div>
                                    <h6 class="fw-bold text-dark mb-1"><?= htmlspecialchars($order['product_name']) ?></h6>
                                    <span class="badge bg-success-subtle text-success border border-success">Bibit Pepaya Unggul Siap Tanam</span>
                                </div>
                                <div class="text-end">
                                    <div class="fw-bold text-dark">Rp <?= number_format($order['price_per_item'], 0, ',', '.') ?> / pohon</div>
                                    <small class="text-muted">&times; <?= number_format($order['quantity']) ?> pohon</small>
                                </div>
                            </div>
                        </div>

                        <!-- Ringkasan Biaya -->
                        <div class="p-3 bg-white rounded-3 border">
                            <div class="d-flex justify-content-between mb-2 small">
                                <span class="text-muted">Subtotal Produk:</span>
                                <span class="fw-semibold">Rp <?= number_format($order['price_per_item'] * $order['quantity'], 0, ',', '.') ?></span>
                            </div>
                            <div class="d-flex justify-content-between mb-2 small">
                                <span class="text-muted">Ongkos Kirim <?= !empty($order['shipping_distance_km']) ? '(' . number_format($order['shipping_distance_km'], 1) . ' km)' : '' ?>:</span>
                                <span class="text-success fw-semibold">
                                    <?= $order['shipping_cost'] > 0 ? 'Rp ' . number_format($order['shipping_cost'], 0, ',', '.') : 'Rp 0' ?>
                                </span>
                            </div>
                            <div class="d-flex justify-content-between pt-2 border-top">
                                <strong class="text-dark fs-6">Total Pembayaran:</strong>
                                <strong class="text-success fs-5">Rp <?= number_format($order['total_price'], 0, ',', '.') ?></strong>
                            </div>
                        </div>
                    </div>

                    <!-- Card Alamat Pengiriman -->
                    <div class="card-custom p-4 mb-4">
                        <h5 class="fw-bold text-dark mb-3 pb-2 border-bottom">
                            <i class="fas fa-map-marker-alt text-primary me-2"></i> Tujuan Pengiriman (Snapshot Pesanan)
                        </h5>

                        <div class="p-3 bg-light rounded-3 border">
                            <div class="fw-bold text-dark fs-6 mb-1"><?= htmlspecialchars($order['customer_name']) ?></div>
                            <small class="text-muted d-block mb-2">
                                <i class="fab fa-whatsapp text-success me-1"></i> <?= htmlspecialchars($order['customer_phone']) ?>
                            </small>
                            <p class="small text-secondary mb-0" style="line-height: 1.6;">
                                <?= nl2br(htmlspecialchars($order['customer_address'])) ?>
                            </p>
                        </div>

                        <?php if (!empty($order['keterangan_pelanggan'])): ?>
                            <div class="mt-3 p-3 bg-white rounded border small">
                                <strong><i class="fas fa-comment text-muted me-1"></i> Catatan Pembeli:</strong>
                                <div class="text-muted mt-1">"<?= htmlspecialchars($order['keterangan_pelanggan']) ?>"</div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Kolom Kanan: Status Pembayaran, Bukti, & Tombol Aksi (Syarat E) -->
                <div class="col-lg-4">
                    <!-- Status & Bukti Pembayaran -->
                    <div class="card-custom p-4 mb-4">
                        <h6 class="fw-bold text-dark mb-3 pb-2 border-bottom">
                            <i class="fas fa-wallet text-success me-2"></i> Pembayaran
                        </h6>

                        <div class="mb-3 small">
                            <span class="text-muted d-block mb-1">Metode:</span>
                            <span class="badge bg-light text-dark border fs-6"><?= htmlspecialchars($order['payment_method']) ?></span>
                        </div>

                        <div class="mb-3 small">
                            <span class="text-muted d-block mb-1">Status Pembayaran:</span>
                            <span class="badge bg-secondary fs-6"><?= htmlspecialchars($order['payment_status']) ?></span>
                        </div>

                        <!-- Bukti Pembayaran (Syarat E) -->
                        <div class="border-top pt-3">
                            <strong class="d-block small text-dark mb-2">Bukti Pembayaran:</strong>
                            <?php if (!empty($order['bukti_path']) && file_exists(__DIR__ . '/../' . $order['bukti_path'])): ?>
                                <div class="text-center p-2 bg-light rounded border mb-2">
                                    <a href="../<?= htmlspecialchars($order['bukti_path']) ?>" target="_blank" title="Lihat ukuran penuh">
                                        <img src="../<?= htmlspecialchars($order['bukti_path']) ?>" alt="Bukti Pembayaran" class="img-fluid rounded shadow-sm" style="max-height: 160px;">
                                    </a>
                                </div>
                                <div class="d-flex gap-2">
                                    <a href="../<?= htmlspecialchars($order['bukti_path']) ?>" target="_blank" class="btn btn-sm btn-outline-primary w-50">
                                        <i class="fas fa-expand me-1"></i> Perbesar
                                    </a>
                                    <a href="../<?= htmlspecialchars($order['bukti_path']) ?>" download class="btn btn-sm btn-outline-secondary w-50">
                                        <i class="fas fa-download me-1"></i> Unduh
                                    </a>
                                </div>
                            <?php elseif ($order['payment_method'] === 'COD'): ?>
                                <div class="alert alert-light border small text-muted mb-0">
                                    <i class="fas fa-info-circle text-primary me-1"></i> Metode COD (Bayar di Tempat). Uang tunai diserahkan saat kurir tiba.
                                </div>
                            <?php elseif (in_array($order['order_status'], ['Dibatalkan', 'Pesanan Dibatalkan', 'Ditolak']) || $order['status'] === 'cancelled'): ?>
                                <div class="alert alert-danger py-2 px-3 small rounded mb-0">
                                    <div class="fw-bold"><i class="fas fa-times-circle me-1"></i> Pesanan Telah Dibatalkan</div>
                                    <?php if (str_contains($order['payment_status'] ?? '', 'Kadaluarsa') || str_contains($order['catatan_admin'] ?? '', '5 menit')): ?>
                                        <div class="mt-1" style="font-size: 0.75rem;">Dibatalkan otomatis oleh sistem karena melewati batas waktu pembayaran QRIS (5 menit).</div>
                                    <?php endif; ?>
                                </div>
                            <?php else: ?>
                                <?php if ($qrisInfo && $qrisInfo['is_qris'] && !$qrisInfo['has_proof'] && !$qrisInfo['is_expired']): ?>
                                    <div class="p-3 bg-warning-subtle border border-warning rounded mb-2 text-center">
                                        <div class="d-flex align-items-center justify-content-between mb-1">
                                            <span class="small fw-bold text-dark"><i class="fas fa-clock text-warning me-1"></i> Batas Waktu QRIS:</span>
                                            <span class="badge bg-warning text-dark font-monospace fs-6 qris-live-timer" data-remaining="<?= $qrisInfo['remaining_seconds'] ?>" data-order-code="<?= htmlspecialchars($order['order_code']) ?>">
                                                <span class="timer-text"><?= sprintf('%02d:%02d', floor($qrisInfo['remaining_seconds'] / 60), $qrisInfo['remaining_seconds'] % 60) ?></span>
                                            </span>
                                        </div>
                                        <small class="text-muted d-block text-start mb-2" style="font-size: 0.72rem;">
                                            Jika dalam <strong>5 menit</strong> bukti belum diunggah, pesanan otomatis <strong>batal sendiri</strong>.
                                        </small>
                                        <button type="button" class="btn btn-sm btn-success fw-bold w-100" onclick="openUploadProofModal('<?= htmlspecialchars($order['order_code']) ?>', <?= $qrisInfo['remaining_seconds'] ?>)">
                                            <i class="fas fa-upload me-1"></i> Unggah Bukti Transaksi QRIS
                                        </button>
                                    </div>
                                <?php else: ?>
                                    <div class="alert alert-warning py-2 px-3 small rounded mb-2">
                                        <i class="fas fa-exclamation-triangle me-1"></i> Anda belum mengunggah bukti pembayaran.
                                    </div>
                                    <button type="button" class="btn btn-sm btn-warning fw-bold w-100" onclick="openUploadProofModal('<?= htmlspecialchars($order['order_code']) ?>')">
                                        <i class="fas fa-upload me-1"></i> Unggah Bukti di Sini
                                    </button>
                                <?php endif; ?>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Tombol Aksi Sesuai Syarat E -->
                    <div class="card-custom p-4">
                        <h6 class="fw-bold text-dark mb-3 pb-2 border-bottom">
                            <i class="fas fa-hand-pointer text-primary me-2"></i> Aksi Pesanan
                        </h6>

                        <div class="d-grid gap-2">
                            <!-- Informasi Status Pesanan (Hanya Admin yang dapat mengubah status) -->
                            <div class="p-3 bg-light rounded border text-center mb-1">
                                <small class="text-muted d-block mb-1">Status Pesanan Saat Ini:</small>
                                <span class="badge <?= getOrderStatusBadge($order['order_status']) ?> fs-6 py-2 px-3">
                                    <?= htmlspecialchars($order['order_status']) ?>
                                </span>
                                <small class="text-muted d-block mt-2" style="font-size: 0.75rem;">
                                    <i class="fas fa-lock me-1 text-secondary"></i> Status pesanan diperbarui secara resmi oleh Admin toko.
                                </small>
                            </div>

                            <?php if (str_contains($order['payment_status'] ?? '', 'Kadaluarsa') || str_contains($order['catatan_admin'] ?? '', '5 menit')): ?>
                                <div class="p-3 bg-danger-subtle border border-danger rounded text-center mb-2">
                                    <div class="small fw-bold text-danger mb-1">
                                        <i class="fas fa-times-circle me-1"></i> Dibatalkan Otomatis oleh Sistem
                                    </div>
                                    <p class="small text-secondary mb-0" style="font-size: 0.78rem;">
                                        Pesanan ini batal sendiri secara otomatis karena bukti pembayaran QRIS tidak dikirimkan dalam batas waktu 5 menit.
                                    </p>
                                </div>
                            <?php endif; ?>

                            <?php $cancelCheck = canCancelOrder($order, 10); ?>
                            <?php if ($order['order_status'] === 'Menunggu Konfirmasi Pembatalan'): ?>
                                <div class="p-3 bg-warning-subtle border border-warning rounded text-center mb-2">
                                    <div class="small fw-bold text-dark mb-1">
                                        <i class="fas fa-hourglass-half text-warning me-1"></i> Menunggu Konfirmasi Batal Admin
                                    </div>
                                    <p class="small text-secondary mb-0" style="font-size: 0.78rem;">
                                        Anda telah mengajukan pembatalan pesanan ini. Tim Admin kami sedang meninjau dan memproses konfirmasi pembatalan.
                                    </p>
                                </div>
                            <?php elseif ($cancelCheck['can_cancel']): ?>
                                <div class="p-3 bg-danger-subtle border border-danger rounded text-center mb-2 cancel-wrapper">
                                    <div class="small fw-bold text-danger mb-1">
                                        <i class="fas fa-undo-alt me-1"></i> Batalkan Pesanan (Maks. 10 Menit)
                                    </div>
                                    <div class="fs-4 fw-bold font-monospace text-danger mb-2 cancel-live-timer" data-remaining="<?= $cancelCheck['remaining_seconds'] ?>">
                                        <span class="timer-text"><?= sprintf('%02d:%02d', floor($cancelCheck['remaining_seconds']/60), $cancelCheck['remaining_seconds']%60) ?></span>
                                    </div>
                                    <button type="button" class="btn btn-outline-danger btn-sm w-100 fw-bold" onclick="openCancelOrderModal('<?= htmlspecialchars($order['order_code']) ?>', <?= $cancelCheck['remaining_seconds'] ?>)">
                                        <i class="fas fa-times-circle me-1"></i> Batalkan Pesanan Ini
                                    </button>
                                    <small class="text-muted d-block mt-1" style="font-size: 0.72rem;">Dapat dibatalkan mandiri dalam 10 menit setelah pemesanan.</small>
                                </div>
                            <?php elseif ($order['order_status'] === 'Belum Dibayar' && $cancelCheck['remaining_seconds'] <= 0): ?>
                                <div class="p-2 bg-light border rounded small text-muted text-center mb-2" style="font-size: 0.75rem;">
                                    <i class="fas fa-lock me-1"></i> Batas waktu pembatalan mandiri (10 menit) telah berakhir.
                                </div>
                            <?php endif; ?>

                            <!-- Tombol Kembali ke Pesanan Saya -->
                            <a href="orders.php?code=<?= urlencode($order['order_code']) ?>" class="btn btn-outline-primary fw-semibold">
                                <i class="fas fa-box-open me-2"></i> Lihat di Pesanan Saya
                            </a>

                            <!-- Tombol Hubungi Admin via WhatsApp (Syarat E) -->
                            <?php
                                $adminWa = '6285955347125';
                                $waOrderMsg = "Halo Admin BaleBibit, saya pelanggan ({$_SESSION['customer_name']}) ingin menanyakan perihal pesanan #{$order['order_code']}.";
                                $waOrderUrl = "https://wa.me/{$adminWa}?text=" . rawurlencode($waOrderMsg);
                            ?>
                            <a href="<?= $waOrderUrl ?>" target="_blank" class="btn btn-outline-success fw-semibold">
                                <i class="fab fa-whatsapp me-2"></i> Hubungi Admin via WhatsApp
                            </a>

                            <!-- Tombol Cetak / Unduh Invoice (Syarat E) -->
                            <a href="invoice.php?code=<?= urlencode($order['order_code']) ?>" target="_blank" class="btn btn-outline-dark fw-semibold">
                                <i class="fas fa-file-invoice-dollar me-2"></i> Cetak / Unduh Invoice
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        <?php else: ?>
            <div class="card-custom p-5 text-center text-muted">
                <i class="fas fa-exclamation-triangle fs-1 text-warning d-block mb-3"></i>
                <h5 class="fw-bold text-dark">Data Pesanan Tidak Ditemukan</h5>
                <p class="small text-muted mb-3">Kode pesanan tidak cocok dengan data pembelian akun Anda.</p>
                <a href="orders.php" class="btn btn-success btn-sm">Kembali ke Riwayat Pesanan</a>
            </div>
        <?php endif; ?>

<?php require_once __DIR__ . '/components/footer.php'; ?>
