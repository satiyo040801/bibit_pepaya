<?php
/**
 * Customer Dashboard (Syarat B)
 */

require_once __DIR__ . '/auth_check.php';

$pageTitle = 'Dashboard Pelanggan';
$currentPage = 'dashboard';

// Ambil Statistik Pesanan Pelanggan (Syarat B)
$orderStats = [
    'total'      => 0,
    'diproses'   => 0,
    'selesai'    => 0,
    'dibatalkan' => 0
];
$recentOrders = [];
$primaryAddress = null;

if ($db && $customerId > 0) {
    try {
        // 1. Hitung Statistik Pesanan Milik Sendiri (5 Status Standar)
        $stmtStats = $db->prepare("
            SELECT 
                COUNT(*) AS total,
                SUM(CASE WHEN order_status IN ('Diproses', 'Dikirim', 'Pesanan Diproses', 'Sedang Dikirim') THEN 1 ELSE 0 END) AS diproses,
                SUM(CASE WHEN order_status IN ('Selesai', 'Pesanan Selesai') OR status = 'completed' THEN 1 ELSE 0 END) AS selesai,
                SUM(CASE WHEN order_status IN ('Ditolak', 'Pesanan Dibatalkan', 'Dibatalkan') OR status = 'cancelled' THEN 1 ELSE 0 END) AS dibatalkan
            FROM pesanan 
            WHERE id_pelanggan = :cid
        ");
        $stmtStats->execute([':cid' => $customerId]);
        $rowStats = $stmtStats->fetch(PDO::FETCH_ASSOC);

        if ($rowStats) {
            $orderStats['total'] = (int) ($rowStats['total'] ?? 0);
            $orderStats['diproses'] = (int) ($rowStats['diproses'] ?? 0);
            $orderStats['selesai'] = (int) ($rowStats['selesai'] ?? 0);
            $orderStats['dibatalkan'] = (int) ($rowStats['dibatalkan'] ?? 0);
        }

        // 2. Ambil 5 Pesanan Terakhir beserta rincian produk
        $stmtOrders = $db->prepare("
            SELECT o.*,
                   dp.produk_id AS product_id,
                   dp.nama_produk AS product_name,
                   dp.jumlah AS quantity,
                   dp.jumlah_bonus AS bonus_quantity,
                   dp.harga_satuan AS price_per_item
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
            WHERE o.id_pelanggan = :cid
            ORDER BY o.id DESC LIMIT 5
        ");
        $stmtOrders->execute([':cid' => $customerId]);
        $recentOrders = $stmtOrders->fetchAll(PDO::FETCH_ASSOC);

        // 3. Ambil Alamat Pengiriman Utama dari tabel `pelanggan`
        $stmtAddr = $db->prepare("SELECT * FROM pelanggan WHERE id_pelanggan = :cid LIMIT 1");
        $stmtAddr->execute([':cid' => $customerId]);
        $addrRow = $stmtAddr->fetch(PDO::FETCH_ASSOC);
        $primaryAddress = ($addrRow && customerHasAddress($addrRow)) ? $addrRow : null;
    } catch (PDOException $e) {
        error_log("Dashboard query error: " . $e->getMessage());
    }
}

require_once __DIR__ . '/components/header.php';
?>

<div class="customer-main-wrapper">
    <?php require_once __DIR__ . '/components/sidebar.php'; ?>
    <?php require_once __DIR__ . '/components/navbar.php'; ?>

    <div class="customer-content-area">
        <?php if (!empty($_SESSION['auth_notice'])): 
            $authNotice = $_SESSION['auth_notice'];
            unset($_SESSION['auth_notice']);
            $nType = htmlspecialchars($authNotice['type'] ?? 'warning');
            $nTitle = htmlspecialchars($authNotice['title'] ?? 'Pemberitahuan Hak Akses');
            $nMsg = $authNotice['message'] ?? '';
            $nIcon = ($nType === 'warning') ? 'fa-exclamation-triangle' : 'fa-info-circle';
            $nBg = ($nType === 'warning') ? '#fff8e6' : '#eafaf1';
            $nBorder = ($nType === 'warning') ? '#f39c12' : '#27ae60';
            $nColor = ($nType === 'warning') ? '#856404' : '#155724';
        ?>
            <div class="alert alert-<?= $nType ?> alert-dismissible fade show d-flex align-items-center gap-3 p-3 mb-4 shadow-sm" 
                 style="background-color: <?= $nBg ?>; border-left: 5px solid <?= $nBorder ?>; border-radius: 12px; color: <?= $nColor ?>;" role="alert">
                <i class="fas <?= $nIcon ?> fs-3 flex-shrink-0" style="color: <?= $nBorder ?>;"></i>
                <div class="flex-grow-1">
                    <strong class="d-block mb-1" style="font-size: 1rem;"><?= $nTitle ?></strong>
                    <div style="font-size: 0.9rem; line-height: 1.4;"><?= $nMsg ?></div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>

        <!-- Welcome Banner -->
        <div class="card-custom p-4 mb-4 border-0" style="background: linear-gradient(135deg, #1b2e23 0%, #27ae60 100%); color: #ffffff;">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
                <div class="d-flex align-items-center gap-3">
                    <img src="<?= $customerAvatar ?>" alt="Avatar" class="rounded-circle border border-3 border-white shadow" style="width: 68px; height: 68px; object-fit: cover;">
                    <div>
                        <h4 class="fw-bold mb-1">Selamat Datang, <?= htmlspecialchars($_SESSION['username'] ?? $_SESSION['customer_name']) ?>! 👋</h4>
                        <p class="mb-0 text-white-50 small">
                            <i class="fas fa-user-circle me-1"></i> Username Akun: <strong class="text-white">@<?= htmlspecialchars($_SESSION['username'] ?? $_SESSION['customer_username']) ?></strong>
                            <?php if (!empty($_SESSION['customer_phone'])): ?>
                                &bull; <i class="fab fa-whatsapp ms-2 me-1"></i> <?= htmlspecialchars($_SESSION['customer_phone']) ?>
                            <?php endif; ?>
                        </p>
                    </div>
                </div>
                <div class="d-flex gap-2 flex-wrap">
                    <a href="guide.php" class="btn btn-outline-light text-white fw-semibold btn-sm px-3 shadow-sm">
                        <i class="fas fa-book-open me-1"></i> Panduan
                    </a>
                    <a href="address.php?tab=ongkir" class="btn btn-outline-light text-white fw-semibold btn-sm px-3 shadow-sm">
                        <i class="fas fa-truck-ramp-box me-1"></i> Info Ongkir
                    </a>
                    <a href="orders.php" class="btn btn-warning text-dark fw-bold btn-sm px-3 shadow-sm">
                        <i class="fas fa-box-open me-1"></i> Pesanan Saya
                    </a>
                    <a href="../index.php" class="btn btn-light text-success fw-bold btn-sm px-3 shadow-sm">
                        <i class="fas fa-shopping-cart me-1"></i> Beli Bibit
                    </a>
                </div>
            </div>
        </div>

        <?php if (empty($primaryAddress)): ?>
            <!-- Peringatan Alamat Pengiriman Belum Lengkap untuk Pelanggan Baru -->
            <div class="alert alert-warning border border-warning shadow-sm rounded-3 p-3 mb-4 d-flex flex-wrap align-items-center justify-content-between gap-3">
                <div class="d-flex align-items-center gap-3">
                    <div class="rounded-circle bg-warning text-dark d-flex align-items-center justify-content-center flex-shrink-0" style="width: 44px; height: 44px;">
                        <i class="fas fa-map-marked-alt fs-5"></i>
                    </div>
                    <div>
                        <strong class="text-dark d-block">Alamat Pengiriman Belum Tersimpan!</strong>
                        <span class="small text-muted">Pelanggan baru harus melengkapi data alamat pengiriman pada akun terlebih dahulu sebelum dapat membuat pesanan bibit.</span>
                    </div>
                </div>
                <div>
                    <a href="address.php" class="btn btn-warning text-dark fw-bold btn-sm px-3 shadow-sm d-flex align-items-center gap-1">
                        <i class="fas fa-plus-circle me-1"></i> Lengkapi Alamat Sekarang
                    </a>
                </div>
            </div>
        <?php endif; ?>

        <!-- 4 Kartu Statistik Pesanan (Syarat B) -->
        <div class="row g-3 mb-4">
            <!-- 1. Total Pesanan -->
            <div class="col-xl-3 col-sm-6">
                <div class="card-custom p-3 border-start border-4 border-secondary">
                    <div class="d-flex align-items-center justify-content-between">
                        <div>
                            <small class="text-muted d-block fw-semibold">Jumlah Pesanan</small>
                            <h3 class="fw-bold text-dark mt-1 mb-0"><?= number_format($orderStats['total']) ?></h3>
                        </div>
                        <div class="rounded-circle bg-light d-flex align-items-center justify-content-center" style="width: 48px; height: 48px;">
                            <i class="fas fa-receipt fs-4 text-secondary"></i>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 2. Pesanan Sedang Diproses -->
            <div class="col-xl-3 col-sm-6">
                <div class="card-custom p-3 border-start border-4 border-warning bg-warning-subtle">
                    <div class="d-flex align-items-center justify-content-between">
                        <div>
                            <small class="text-warning-emphasis d-block fw-bold">Sedang Diproses</small>
                            <h3 class="fw-bold text-dark mt-1 mb-0"><?= number_format($orderStats['diproses']) ?></h3>
                        </div>
                        <div class="rounded-circle bg-warning d-flex align-items-center justify-content-center text-white" style="width: 48px; height: 48px;">
                            <i class="fas fa-clock fs-4"></i>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 3. Pesanan Selesai -->
            <div class="col-xl-3 col-sm-6">
                <div class="card-custom p-3 border-start border-4 border-success">
                    <div class="d-flex align-items-center justify-content-between">
                        <div>
                            <small class="text-success d-block fw-bold">Pesanan Selesai</small>
                            <h3 class="fw-bold text-success mt-1 mb-0"><?= number_format($orderStats['selesai']) ?></h3>
                        </div>
                        <div class="rounded-circle bg-success-subtle d-flex align-items-center justify-content-center text-success" style="width: 48px; height: 48px;">
                            <i class="fas fa-check-circle fs-4"></i>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 4. Pesanan Ditolak -->
            <div class="col-xl-3 col-sm-6">
                <div class="card-custom p-3 border-start border-4 border-danger">
                    <div class="d-flex align-items-center justify-content-between">
                        <div>
                            <small class="text-danger d-block fw-semibold">Pesanan Ditolak</small>
                            <h3 class="fw-bold text-danger mt-1 mb-0"><?= number_format($orderStats['dibatalkan']) ?></h3>
                        </div>
                        <div class="rounded-circle bg-danger-subtle d-flex align-items-center justify-content-center text-danger" style="width: 48px; height: 48px;">
                            <i class="fas fa-times-circle fs-4"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Banner Bantuan & Panduan Cepat -->
        <div class="alert alert-success border border-success bg-white shadow-sm rounded-3 p-3 mb-4 d-flex flex-wrap align-items-center justify-content-between gap-3">
            <div class="d-flex align-items-center gap-3">
                <div class="rounded-circle bg-success text-white d-flex align-items-center justify-content-center shadow-sm" style="width: 44px; height: 44px; flex-shrink: 0;">
                    <i class="fas fa-book-open fs-5"></i>
                </div>
                <div>
                    <strong class="text-dark d-block">Baru pertama kali menggunakan website BaleBibit?</strong>
                    <span class="text-muted small">Pelajari cara mudah memesan bibit, mengatur alamat pengiriman, pembayaran, dan memantau status pesanan Anda.</span>
                </div>
            </div>
            <a href="guide.php" class="btn btn-sm btn-success fw-bold px-3 py-2 text-nowrap">
                <i class="fas fa-arrow-right me-1"></i> Buka Panduan Penggunaan
            </a>
        </div>

        <!-- Baris Konten: Pesanan Terbaru & Alamat Pengiriman -->
        <div class="row g-4">
            <!-- Kolom Kiri: Pesanan Terbaru -->
            <div class="col-lg-8">
                <div class="card-custom p-4">
                    <div class="d-flex align-items-center justify-content-between mb-3 pb-2 border-bottom">
                        <h5 class="fw-bold text-dark mb-0">
                            <i class="fas fa-history text-success me-2"></i> Pesanan Terbaru Anda
                        </h5>
                        <a href="orders.php" class="btn btn-sm btn-outline-success">Lihat Semua Pesanan &rarr;</a>
                    </div>

                    <?php if (!empty($recentOrders)): ?>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0" style="font-size: 0.9rem;">
                                <thead class="table-light">
                                    <tr>
                                        <th>Kode Pesanan</th>
                                        <th>Paket Bibit</th>
                                        <th>Total</th>
                                        <th>Status Pesanan</th>
                                        <th class="text-end">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($recentOrders as $ro): ?>
                                        <?php
                                            $currStatus = $ro['order_status'] ?? $ro['status'] ?? 'Menunggu Pembayaran';
                                            $badgeClass = getOrderStatusBadge($currStatus);
                                        ?>
                                        <tr>
                                            <td class="fw-bold font-monospace text-dark">
                                                <?= htmlspecialchars($ro['order_code']) ?>
                                                <small class="text-muted d-block" style="font-size: 0.75rem;">
                                                    <?= date('d M Y, H:i', strtotime($ro['created_at'])) ?>
                                                </small>
                                            </td>
                                            <td>
                                                <div class="fw-semibold"><?= htmlspecialchars($ro['product_name']) ?></div>
                                                <small class="text-muted"><?= $ro['quantity'] ?> pohon</small>
                                            </td>
                                            <td class="fw-bold text-success">
                                                Rp <?= number_format($ro['total_price'], 0, ',', '.') ?>
                                            </td>
                                            <td>
                                                <span class="badge <?= $badgeClass ?> px-2 py-1">
                                                    <?= htmlspecialchars($currStatus) ?>
                                                </span>
                                            </td>
                                            <td class="text-end">
                                                <a href="order_detail.php?code=<?= urlencode($ro['order_code']) ?>" class="btn btn-sm btn-primary">
                                                    Lihat Detail
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <div class="text-center py-5 text-muted">
                            <i class="fas fa-seedling fs-1 text-success d-block mb-3 opacity-50"></i>
                            <h6 class="fw-bold text-dark">Belum Ada Riwayat Pesanan</h6>
                            <p class="small text-muted mb-3">Anda belum pernah melakukan pemesanan bibit pepaya california di toko kami.</p>
                            <a href="../index.php#order" class="btn btn-success btn-sm fw-bold px-4">
                                Pesan Bibit Sekarang
                            </a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Kolom Kanan: Kontak Bantuan -->
            <div class="col-lg-4">
                <!-- Card Bantuan WhatsApp -->
                <div class="card-custom p-4 text-center bg-white">
                    <div class="rounded-circle bg-success text-white d-inline-flex align-items-center justify-content-center mb-2" style="width: 48px; height: 48px;">
                        <i class="fab fa-whatsapp fs-3"></i>
                    </div>
                    <h6 class="fw-bold text-dark mb-1">Butuh Bantuan Pesanan?</h6>
                    <p class="small text-muted mb-3">Admin kebun kami siap membantu konsultasi pemilihan bibit atau kendala pengiriman.</p>
                    <a href="https://wa.me/6285955347125?text=Halo%20BaleBibit%2C%20saya%20pelanggan%20atas%20nama%20<?= urlencode($_SESSION['customer_name']) ?>%20ingin%20bertanya..." target="_blank" class="btn btn-success btn-sm w-100 fw-bold">
                        <i class="fab fa-whatsapp me-1"></i> Hubungi Customer Care WA
                    </a>
                </div>
            </div>
        </div>

<?php require_once __DIR__ . '/components/footer.php'; ?>
