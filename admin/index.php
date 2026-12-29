<?php
require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/../config/database.php';

$pageTitle = 'Dashboard Overview';
$currentPage = 'dashboard';

$db = getDBConnection();

$stats = [
    'total_orders' => 0,
    'pending_orders' => 0,
    'total_revenue' => 0,
    'total_products' => 0,
    'total_reviews' => 0
];
$recentOrders = [];
$dbConnected = ($db !== null);

if ($db) {
    autoCancelExpiredQrisOrders($db);
    try {
        // Total & Pending Orders
        $stmt = $db->query("SELECT COUNT(*) as total, SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending FROM pesanan");
        $orderCounts = $stmt->fetch();
        $stats['total_orders'] = $orderCounts['total'] ?? 0;
        $stats['pending_orders'] = $orderCounts['pending'] ?? 0;

        // Pending Payments Verification
        $stmtPay = $db->query("SELECT COUNT(*) as pending_pay FROM pesanan WHERE payment_status = 'Menunggu Verifikasi'");
        $stats['pending_payments'] = (int) ($stmtPay->fetch()['pending_pay'] ?? 0);

        // Pending Cancellations Verification (Konfirmasi Pembatalan oleh Admin)
        $stmtCancel = $db->query("SELECT COUNT(*) as pending_cancels FROM pesanan WHERE order_status = 'Menunggu Konfirmasi Pembatalan'");
        $stats['pending_cancellations'] = (int) ($stmtCancel->fetch()['pending_cancels'] ?? 0);

        // Total Revenue (Omset: Non-COD jika status sudah diubah dari 'Belum Dibayar', COD hanya jika sudah 'Selesai')
        $omsetCond = getOrderOmsetSqlCondition('');
        $stmt = $db->query("SELECT COALESCE(SUM(total_price), 0) as revenue FROM pesanan WHERE {$omsetCond}");
        $rev = $stmt->fetch();
        $stats['total_revenue'] = (float) ($rev['revenue'] ?? 0);

        // Total Products & Stock
        $stmt = $db->query("
            SELECT COUNT(*) as total, 
                   SUM(stock) as total_stock,
                   SUM(CASE WHEN stock BETWEEN 1 AND 5 THEN 1 ELSE 0 END) as low_stock,
                   SUM(CASE WHEN stock <= 0 THEN 1 ELSE 0 END) as empty_stock
            FROM produk
        ");
        $prodStats = $stmt->fetch();
        $stats['total_products'] = $prodStats['total'] ?? 0;
        $stats['total_stock'] = $prodStats['total_stock'] ?? 0;
        $stats['low_stock'] = $prodStats['low_stock'] ?? 0;
        $stats['empty_stock'] = $prodStats['empty_stock'] ?? 0;

        // Total Reviews
        $stmt = $db->query("SELECT COUNT(*) as total FROM ulasan");
        $stats['total_reviews'] = $stmt->fetch()['total'] ?? 0;

        // Recent Orders (beserta rincian produk dari `detail_pesanan`)
        $stmt = $db->query("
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
            ORDER BY o.created_at DESC
            LIMIT 6
        ");
        $recentOrders = $stmt->fetchAll();
    } catch (PDOException $e) {
        error_log("Dashboard query error: " . $e->getMessage());
    }
}

require_once __DIR__ . '/components/header.php';
require_once __DIR__ . '/components/sidebar.php';
?>

<div class="main-wrapper">
    <?php require_once __DIR__ . '/components/navbar.php'; ?>

    <div class="content-area">
        <?php if (!empty($_SESSION['auth_notice'])): 
            $authNotice = $_SESSION['auth_notice'];
            unset($_SESSION['auth_notice']);
            $nType = htmlspecialchars($authNotice['type'] ?? 'info');
            $nTitle = htmlspecialchars($authNotice['title'] ?? 'Pemberitahuan');
            $nMsg = $authNotice['message'] ?? '';
            $nIcon = ($nType === 'warning') ? 'fa-exclamation-triangle' : 'fa-info-circle';
            $nBg = ($nType === 'warning') ? '#fff8e6' : '#eef8ff';
            $nBorder = ($nType === 'warning') ? '#f39c12' : '#3498db';
            $nColor = ($nType === 'warning') ? '#856404' : '#0c5460';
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

        <?php if (!$dbConnected): ?>
            <div class="alert alert-warning d-flex align-items-center gap-2 mb-4" role="alert">
                <i class="fas fa-exclamation-triangle fs-5"></i>
                <div>
                    <strong>Perhatian:</strong> MySQL Database saat ini belum terkoneksi. Silakan jalankan MySQL melalui <strong>XAMPP Control Panel</strong> dan impor file <code>database/schema.sql</code> untuk mengaktifkan sinkronisasi database live.
                </div>
            </div>
        <?php endif; ?>

        <!-- Welcome Banner -->
        <div class="bg-white p-4 rounded-3 border mb-4 shadow-sm d-flex flex-wrap justify-content-between align-items-center gap-3">
            <div>
                <h4 class="fw-bold mb-1" style="color: var(--bb-dark);">Selamat Datang, <?= htmlspecialchars($currentAdminName) ?>! 👋</h4>
                <p class="text-muted mb-0">Kelola katalog bibit pepaya, pantau ketersediaan stok, dan proses pesanan masuk.</p>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <a href="reports.php" class="btn btn-sm btn-outline-success fw-semibold">
                    <i class="fas fa-chart-line me-1"></i> Laporan Penjualan
                </a>
                <a href="payments.php" class="btn btn-sm btn-warning text-dark fw-bold">
                    <i class="fas fa-money-bill-wave me-1"></i> Manajemen Pembayaran
                    <?php if (!empty($stats['pending_payments'])): ?>
                        <span class="badge bg-danger text-white ms-1"><?= $stats['pending_payments'] ?></span>
                    <?php endif; ?>
                </a>
                <?php if (!empty($stats['pending_cancellations'])): ?>
                    <a href="orders.php?status=Menunggu Konfirmasi Pembatalan" class="btn btn-sm btn-danger text-white fw-bold">
                        <i class="fas fa-exclamation-triangle me-1"></i> Konfirmasi Batal
                        <span class="badge bg-white text-danger ms-1"><?= $stats['pending_cancellations'] ?></span>
                    </a>
                <?php endif; ?>
                <a href="products.php" class="btn btn-sm btn-success">
                    <i class="fas fa-boxes-stacked me-1"></i> Manajemen Produk & Stok
                </a>
                <a href="orders.php" class="btn btn-sm btn-outline-secondary">
                    <i class="fas fa-list me-1"></i> Lihat Semua Pesanan
                </a>
            </div>
        </div>

        <?php if (!empty($stats['pending_payments'])): ?>
            <div class="alert alert-warning py-3 px-4 mb-4 rounded-3 border-warning shadow-sm d-flex align-items-center justify-content-between">
                <div class="d-flex align-items-center gap-3">
                    <i class="fas fa-clock fs-3 text-warning"></i>
                    <div>
                        <strong>Ada <?= $stats['pending_payments'] ?> Transaksi Menunggu Verifikasi Pembayaran!</strong>
                        <div class="small text-secondary">Pelanggan telah mengunggah bukti transfer/QRIS dan menunggu konfirmasi Admin.</div>
                    </div>
                </div>
                <a href="payments.php?status=Menunggu+Verifikasi" class="btn btn-sm btn-dark fw-bold">
                    Verifikasi Sekarang &rarr;
                </a>
            </div>
        <?php endif; ?>

        <?php if (!empty($stats['pending_cancellations'])): ?>
            <div class="alert alert-danger py-3 px-4 mb-4 rounded-3 border-danger shadow-sm d-flex align-items-center justify-content-between">
                <div class="d-flex align-items-center gap-3">
                    <i class="fas fa-exclamation-triangle fs-3 text-danger"></i>
                    <div>
                        <strong>Ada <?= $stats['pending_cancellations'] ?> Pesanan Menunggu Konfirmasi Pembatalan!</strong>
                        <div class="small text-secondary">Pelanggan telah mengajukan pembatalan pesanan dan menunggu konfirmasi Admin.</div>
                    </div>
                </div>
                <a href="orders.php?status=Menunggu Konfirmasi Pembatalan" class="btn btn-sm btn-danger fw-bold">
                    Konfirmasi Pembatalan &rarr;
                </a>
            </div>
        <?php endif; ?>

        <!-- Inventory Warning Alert for Admin -->
        <?php if (!empty($stats['low_stock']) || !empty($stats['empty_stock'])): ?>
            <div class="row g-2 mb-4">
                <?php if (!empty($stats['empty_stock'])): ?>
                    <div class="col-md-6">
                        <div class="alert alert-danger py-2 px-3 mb-0 d-flex align-items-center justify-content-between rounded-3 border-danger shadow-sm">
                            <div class="d-flex align-items-center gap-2">
                                <i class="fas fa-times-circle fs-4"></i>
                                <span><strong>Peringatan!</strong> <?= $stats['empty_stock'] ?> paket bibit <strong>STOK HABIS (0)</strong>.</span>
                            </div>
                            <a href="products.php" class="btn btn-sm btn-danger py-1">Restock</a>
                        </div>
                    </div>
                <?php endif; ?>
                <?php if (!empty($stats['low_stock'])): ?>
                    <div class="col-md-6">
                        <div class="alert alert-warning py-2 px-3 mb-0 d-flex align-items-center justify-content-between rounded-3 border-warning shadow-sm">
                            <div class="d-flex align-items-center gap-2">
                                <i class="fas fa-exclamation-triangle fs-4 text-warning"></i>
                                <span><strong>Perhatian!</strong> <?= $stats['low_stock'] ?> paket bibit <strong>STOK MENIPIS (1-5 unit)</strong>.</span>
                            </div>
                            <a href="products.php" class="btn btn-sm btn-warning py-1">Tambah Stok</a>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <!-- Stat Cards Grid -->
        <div class="row g-3 mb-4">
            <!-- Total Revenue -->
            <div class="col-sm-6 col-xl-3">
                <a href="reports.php" class="text-decoration-none">
                    <div class="stat-card d-flex align-items-center justify-content-between">
                        <div>
                            <span class="text-muted small fw-semibold">Total Omset</span>
                            <h4 class="fw-bold mb-0 text-success mt-1">Rp <?= number_format($stats['total_revenue'], 0, ',', '.') ?></h4>
                            <span class="small text-success fw-medium"><i class="fas fa-file-invoice-dollar me-1"></i>Detail Laporan &rarr;</span>
                        </div>
                        <div class="stat-icon bg-success-subtle text-success">
                            <i class="fas fa-wallet"></i>
                        </div>
                    </div>
                </a>
            </div>

            <!-- Orders Count -->
            <div class="col-sm-6 col-xl-3">
                <div class="stat-card d-flex align-items-center justify-content-between">
                    <div>
                        <span class="text-muted small fw-semibold">Total Pesanan</span>
                        <h4 class="fw-bold mb-0 text-primary mt-1"><?= $stats['total_orders'] ?></h4>
                        <span class="small text-warning fw-semibold"><i class="fas fa-clock me-1"></i><?= $stats['pending_orders'] ?> pending</span>
                    </div>
                    <div class="stat-icon bg-primary-subtle text-primary">
                        <i class="fas fa-shopping-cart"></i>
                    </div>
                </div>
            </div>

            <!-- Products Count -->
            <div class="col-sm-6 col-xl-3">
                <div class="stat-card d-flex align-items-center justify-content-between">
                    <div>
                        <span class="text-muted small fw-semibold">Katalog Produk</span>
                        <h4 class="fw-bold mb-0 mt-1" style="color: var(--bb-dark);"><?= $stats['total_products'] ?></h4>
                        <span class="small text-muted">Paket bibit aktif</span>
                    </div>
                    <div class="stat-icon bg-warning-subtle text-warning">
                        <i class="fas fa-seedling"></i>
                    </div>
                </div>
            </div>

            <!-- Reviews Count -->
            <div class="col-sm-6 col-xl-3">
                <div class="stat-card d-flex align-items-center justify-content-between">
                    <div>
                        <span class="text-muted small fw-semibold">Ulasan Pelanggan</span>
                        <h4 class="fw-bold mb-0 mt-1 text-info"><?= $stats['total_reviews'] ?></h4>
                        <span class="small text-muted">Rating & testimoni</span>
                    </div>
                    <div class="stat-icon bg-info-subtle text-info">
                        <i class="fas fa-comments"></i>
                    </div>
                </div>
            </div>
        </div>

        <!-- Recent Orders Table -->
        <div class="card-custom mb-4">
            <div class="card-header-custom">
                <h6 class="mb-0 fw-bold"><i class="fas fa-clock text-primary me-2"></i>Pesanan Masuk Terbaru</h6>
                <a href="orders.php" class="btn btn-sm btn-link text-decoration-none">Lihat Semua &rarr;</a>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light small">
                        <tr>
                            <th>Kode Order</th>
                            <th>Pelanggan</th>
                            <th>Paket Bibit</th>
                            <th>Jumlah</th>
                            <th>Total</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($recentOrders)): ?>
                            <tr>
                                <td colspan="7" class="text-center py-4 text-muted">
                                    <i class="fas fa-inbox fs-3 d-block mb-2 text-secondary"></i>
                                    Belum ada transaksi pesanan yang tercatat di database.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($recentOrders as $ord): ?>
                                <?php
                                    $orderStatus = $ord['order_status'] ?? 'Belum Dibayar';
                                    $statusBadge = match($orderStatus) {
                                        'Belum Dibayar', 'Menunggu Pembayaran', 'Menunggu Verifikasi' => 'bg-secondary text-white',
                                        'Diproses', 'Pembayaran Berhasil', 'Pesanan Diproses'          => 'bg-primary text-white',
                                        'Dikirim', 'Sedang Dikirim'                                   => 'bg-warning text-dark',
                                        'Selesai', 'Pesanan Selesai'                                  => 'bg-success text-white',
                                        'Ditolak', 'Pesanan Dibatalkan'                               => 'bg-danger text-white',
                                        default                                                       => 'bg-secondary text-white'
                                    };
                                ?>
                                <tr>
                                    <td>
                                        <span class="fw-bold text-dark font-monospace"><?= htmlspecialchars($ord['order_code']) ?></span><br>
                                        <small class="text-muted"><?= date('d M Y, H:i', strtotime($ord['created_at'])) ?></small>
                                    </td>
                                    <td>
                                        <span class="fw-semibold"><?= htmlspecialchars($ord['customer_name']) ?></span><br>
                                        <small class="text-muted"><?= htmlspecialchars($ord['customer_phone']) ?></small>
                                    </td>
                                    <td><?= htmlspecialchars($ord['product_name']) ?></td>
                                    <td>
                                        <span class="fw-bold"><?= $ord['quantity'] ?></span> pohon
                                    </td>
                                    <td class="fw-bold text-success">Rp <?= number_format($ord['total_price'], 0, ',', '.') ?></td>
                                    <td><span class="badge badge-status <?= $statusBadge ?>"><?= htmlspecialchars($orderStatus) ?></span></td>
                                    <td>
                                        <a href="orders.php?search=<?= urlencode($ord['order_code']) ?>" class="btn btn-sm btn-outline-primary" title="Kelola">
                                            <i class="fas fa-edit"></i>
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

    </div> <!-- End content-area -->

<?php require_once __DIR__ . '/components/footer.php'; ?>

