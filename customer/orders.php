<?php
/**
 * Customer Orders & Tracking Unified Page (Pesanan Saya: Status & Riwayat Terpadu)
 * Menggabungkan Riwayat Pesanan dan Status Pelacakan dalam 1 Tampilan Sederhana & Mudah Dipahami
 */

require_once __DIR__ . '/auth_check.php';

$pageTitle = 'Pesanan Saya';
$currentPage = 'orders';

$statusFilter = $_GET['status'] ?? 'all';
$search = trim($_GET['search'] ?? '');
$highlightCode = trim($_GET['code'] ?? '');

$orders = [];
$statusCounts = [
    'all'           => 0,
    'belum_dibayar' => 0,
    'diproses'      => 0,
    'dikirim'       => 0,
    'selesai'       => 0,
    'dibatalkan'    => 0,
];

if ($db && $customerId > 0) {
    try {
        // Cek dan eksekusi auto-cancel untuk pesanan QRIS yang kadaluarsa (> 5 menit tanpa bukti)
        autoCancelExpiredQrisOrders($db);

        // 1. Hitung Jumlah Pesanan per Status untuk Tab Filter
        $stmtCount = $db->prepare("
            SELECT order_status, status 
            FROM pesanan 
            WHERE id_pelanggan = :cid
        ");
        $stmtCount->execute([':cid' => $customerId]);
        $allUserOrders = $stmtCount->fetchAll(PDO::FETCH_ASSOC);

        $statusCounts['all'] = count($allUserOrders);
        foreach ($allUserOrders as $uo) {
            $st = $uo['order_status'] ?? '';
            $subSt = $uo['status'] ?? '';

            if (in_array($st, ['Belum Dibayar', 'Menunggu Pembayaran', 'Menunggu Verifikasi'], true)) {
                $statusCounts['belum_dibayar']++;
            } elseif (in_array($st, ['Diproses', 'Pembayaran Berhasil', 'Pesanan Diproses'], true)) {
                $statusCounts['diproses']++;
            } elseif (in_array($st, ['Dikirim', 'Sedang Dikirim'], true)) {
                $statusCounts['dikirim']++;
            } elseif (in_array($st, ['Selesai', 'Pesanan Selesai'], true) || $subSt === 'completed') {
                $statusCounts['selesai']++;
            } elseif (in_array($st, ['Ditolak', 'Pesanan Dibatalkan', 'Dibatalkan', 'Menunggu Konfirmasi Pembatalan'], true) || $subSt === 'cancelled') {
                $statusCounts['dibatalkan']++;
            }
        }

        // 2. Query Utama Daftar Pesanan Sesuai Filter & Search
        $sql = "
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
                   pay.catatan_admin AS bukti_catatan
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
            WHERE o.id_pelanggan = :cid
        ";
        $params = [':cid' => $customerId];

        if ($statusFilter !== 'all') {
            if ($statusFilter === 'belum_dibayar') {
                $sql .= " AND (o.order_status IN ('Belum Dibayar', 'Menunggu Pembayaran', 'Menunggu Verifikasi'))";
            } elseif ($statusFilter === 'diproses') {
                $sql .= " AND (o.order_status IN ('Diproses', 'Pembayaran Berhasil', 'Pesanan Diproses'))";
            } elseif ($statusFilter === 'dikirim') {
                $sql .= " AND (o.order_status IN ('Dikirim', 'Sedang Dikirim'))";
            } elseif ($statusFilter === 'selesai') {
                $sql .= " AND (o.order_status IN ('Selesai', 'Pesanan Selesai') OR o.status = 'completed')";
            } elseif ($statusFilter === 'dibatalkan' || $statusFilter === 'ditolak') {
                $sql .= " AND (o.order_status IN ('Ditolak', 'Pesanan Dibatalkan', 'Dibatalkan', 'Menunggu Konfirmasi Pembatalan') OR o.status = 'cancelled')";
            }
        }

        if (!empty($search)) {
            $sql .= " AND (o.order_code LIKE :search OR dp.nama_produk LIKE :search)";
            $params[':search'] = '%' . $search . '%';
        }

        // Jika ada filter kode spesifik dari redirect tracking
        if (!empty($highlightCode) && empty($search)) {
            $sql .= " ORDER BY (o.order_code = :hcode) DESC, o.id DESC";
            $params[':hcode'] = $highlightCode;
        } else {
            $sql .= " ORDER BY o.id DESC";
        }

        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $orders = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // 3. Ambil Riwayat Status untuk Masing-masing Pesanan secara Efisien (Batch)
        $orderHistories = [];
        if (!empty($orders)) {
            $orderIds = array_column($orders, 'id');
            $inPlaceholders = implode(',', array_fill(0, count($orderIds), '?'));
            $stmtH = $db->prepare("
                SELECT id, pesanan_id AS order_id,
                       nilai_lama AS status_sebelumnya,
                       nilai_baru AS status_baru,
                       keterangan, diubah_oleh, created_at
                FROM riwayat
                WHERE jenis_riwayat = 'pesanan' AND pesanan_id IN ($inPlaceholders)
                ORDER BY id ASC
            ");
            $stmtH->execute($orderIds);
            while ($h = $stmtH->fetch(PDO::FETCH_ASSOC)) {
                $orderHistories[$h['order_id']][] = $h;
            }
        }
    } catch (PDOException $e) {
        error_log("Customer orders fetch error: " . $e->getMessage());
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
            $nTitle = htmlspecialchars($authNotice['title'] ?? 'Pemberitahuan');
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

        <!-- Header Halaman Pesanan Saya -->
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
            <div>
                <h4 class="fw-bold mb-1" style="color: var(--bb-dark);">
                    <i class="fas fa-box-open text-success me-2"></i> Pesanan Saya
                </h4>
                <p class="text-muted small mb-0">Pantau status perjalanan bibit dan kelola seluruh riwayat transaksi Anda di satu tempat.</p>
            </div>
            <div>
                <a href="../index.php#order" class="btn btn-success btn-sm fw-bold shadow-sm px-3">
                    <i class="fas fa-plus-circle me-1"></i> Beli Bibit Baru
                </a>
            </div>
        </div>

        <!-- Filter Tab Status Bergaya Modern (Shopee / Tokopedia Style) -->
        <div class="card-custom p-3 mb-4">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <div class="btn-group btn-group-sm flex-wrap gap-1">
                    <a href="orders.php?status=all" class="btn rounded-pill px-3 <?= $statusFilter === 'all' ? 'btn-success fw-bold' : 'btn-outline-secondary' ?>">
                        Semua <span class="badge bg-white text-dark ms-1"><?= $statusCounts['all'] ?></span>
                    </a>
                    <a href="orders.php?status=belum_dibayar" class="btn rounded-pill px-3 <?= $statusFilter === 'belum_dibayar' ? 'btn-success fw-bold' : 'btn-outline-secondary' ?>">
                        Belum Dibayar <span class="badge <?= $statusFilter === 'belum_dibayar' ? 'bg-white text-dark' : 'bg-secondary' ?> ms-1"><?= $statusCounts['belum_dibayar'] ?></span>
                    </a>
                    <a href="orders.php?status=diproses" class="btn rounded-pill px-3 <?= $statusFilter === 'diproses' ? 'btn-success fw-bold' : 'btn-outline-secondary' ?>">
                        Diproses <span class="badge <?= $statusFilter === 'diproses' ? 'bg-white text-dark' : 'bg-secondary' ?> ms-1"><?= $statusCounts['diproses'] ?></span>
                    </a>
                    <a href="orders.php?status=dikirim" class="btn rounded-pill px-3 <?= $statusFilter === 'dikirim' ? 'btn-success fw-bold' : 'btn-outline-secondary' ?>">
                        Dikirim <span class="badge <?= $statusFilter === 'dikirim' ? 'bg-white text-dark' : 'bg-secondary' ?> ms-1"><?= $statusCounts['dikirim'] ?></span>
                    </a>
                    <a href="orders.php?status=selesai" class="btn rounded-pill px-3 <?= $statusFilter === 'selesai' ? 'btn-success fw-bold' : 'btn-outline-secondary' ?>">
                        Selesai <span class="badge <?= $statusFilter === 'selesai' ? 'bg-white text-dark' : 'bg-secondary' ?> ms-1"><?= $statusCounts['selesai'] ?></span>
                    </a>
                    <a href="orders.php?status=dibatalkan" class="btn rounded-pill px-3 <?= ($statusFilter === 'dibatalkan' || $statusFilter === 'ditolak') ? 'btn-success fw-bold' : 'btn-outline-secondary' ?>">
                        Dibatalkan <span class="badge <?= ($statusFilter === 'dibatalkan' || $statusFilter === 'ditolak') ? 'bg-white text-dark' : 'bg-secondary' ?> ms-1"><?= $statusCounts['dibatalkan'] ?></span>
                    </a>
                </div>

                <!-- Form Pencarian Pesanan -->
                <form method="GET" action="orders.php" class="d-flex gap-2" style="max-width: 280px; width: 100%;">
                    <input type="hidden" name="status" value="<?= htmlspecialchars($statusFilter) ?>">
                    <div class="input-group input-group-sm">
                        <input type="text" name="search" class="form-control" placeholder="Cari kode pesanan..." value="<?= htmlspecialchars($search) ?>">
                        <button class="btn btn-outline-secondary" type="submit"><i class="fas fa-search"></i></button>
                    </div>
                </form>
            </div>

            <!-- Daftar Pesanan Pelanggan (Kartu Terpadu Status & Riwayat) -->
            <?php if (!empty($orders)): ?>
                <div class="d-flex flex-column gap-3">
                    <?php foreach ($orders as $o): ?>
                        <?php
                            $currStatus = $o['order_status'] ?? 'Belum Dibayar';
                            $badgeClass = getOrderStatusBadge($currStatus);
                            $hasProof = !empty($o['bukti_path']) && file_exists(__DIR__ . '/../' . $o['bukti_path']);
                            $isHighlighted = (!empty($highlightCode) && $o['order_code'] === $highlightCode);

                            // Tentukan Indeks Tahapan Status Alur Pengiriman:
                            // 1: Belum Dibayar, 2: Diproses, 3: Dikirim, 4: Selesai
                            $stepIndex = 1;
                            $isCancelled = false;
                            $isPendingCancel = false;

                            if (in_array($currStatus, ['Belum Dibayar', 'Menunggu Pembayaran', 'Menunggu Verifikasi'], true)) {
                                $stepIndex = 1;
                            } elseif (in_array($currStatus, ['Diproses', 'Pembayaran Berhasil', 'Pesanan Diproses'], true)) {
                                $stepIndex = 2;
                            } elseif (in_array($currStatus, ['Dikirim', 'Sedang Dikirim'], true)) {
                                $stepIndex = 3;
                            } elseif (in_array($currStatus, ['Selesai', 'Pesanan Selesai'], true) || ($o['status'] ?? '') === 'completed') {
                                $stepIndex = 4;
                            } elseif ($currStatus === 'Menunggu Konfirmasi Pembatalan') {
                                $isPendingCancel = true;
                            } elseif (in_array($currStatus, ['Ditolak', 'Pesanan Dibatalkan', 'Dibatalkan'], true) || ($o['status'] ?? '') === 'cancelled') {
                                $isCancelled = true;
                            }

                            $progressWidth = 0;
                            if ($stepIndex === 1) $progressWidth = 0;
                            elseif ($stepIndex === 2) $progressWidth = 33;
                            elseif ($stepIndex === 3) $progressWidth = 66;
                            elseif ($stepIndex === 4) $progressWidth = 100;

                            $cancelCheck = canCancelOrder($o, 10);
                            $qrisInfo = getQrisPaymentLimitInfo($o);
                            $orderLogs = $orderHistories[$o['id']] ?? [];
                        ?>

                        <div class="card p-3 border rounded-3 shadow-sm <?= $isHighlighted ? 'border-success border-2 shadow' : '' ?>" id="order-card-<?= htmlspecialchars($o['order_code']) ?>">
                            <!-- Baris Atas: Kode Pesanan, Tanggal, & Badge Status -->
                            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 border-bottom pb-2 mb-3">
                                <div class="d-flex align-items-center gap-2">
                                    <span class="badge bg-light text-dark border font-monospace fs-6 px-2 py-1">
                                        <i class="fas fa-barcode me-1 text-muted"></i> <?= htmlspecialchars($o['order_code']) ?>
                                    </span>
                                    <button type="button" class="btn btn-sm btn-link text-muted p-0" title="Salin Kode Pesanan" onclick="navigator.clipboard.writeText('<?= htmlspecialchars($o['order_code']) ?>'); alert('Kode pesanan berhasil disalin!');">
                                        <i class="far fa-copy"></i>
                                    </button>
                                    <span class="text-muted small">&bull;</span>
                                    <small class="text-muted"><i class="far fa-calendar-alt me-1"></i><?= date('d M Y, H:i', strtotime($o['created_at'])) ?> WIB</small>
                                </div>
                                <div class="d-flex align-items-center gap-2">
                                    <span class="badge bg-light text-secondary border small">
                                        <i class="fas fa-wallet me-1"></i> <?= htmlspecialchars($o['payment_method']) ?>
                                    </span>
                                    <span class="badge <?= $badgeClass ?> px-3 py-1">
                                        <?= htmlspecialchars($currStatus) ?>
                                    </span>
                                </div>
                            </div>

                            <!-- Baris Tengah: Rincian Produk, Jumlah, & Total Tagihan -->
                            <div class="row g-3 align-items-center mb-3">
                                <div class="col-md-5">
                                    <h6 class="fw-bold text-dark mb-1"><?= htmlspecialchars($o['product_name']) ?></h6>
                                    <div class="small text-secondary">
                                        <i class="fas fa-seedling text-success me-1"></i> <?= number_format($o['quantity']) ?> bibit pohon
                                        <?php if (!empty($o['shipping_distance_km'])): ?>
                                            &bull; Jarak: <?= number_format($o['shipping_distance_km'], 1) ?> km
                                        <?php endif; ?>
                                    </div>
                                    <?php if (!empty($o['nomor_resi'])): ?>
                                        <div class="small text-primary mt-1">
                                            <i class="fas fa-truck-fast me-1"></i> No. Resi: <strong class="font-monospace"><?= htmlspecialchars($o['nomor_resi']) ?></strong>
                                        </div>
                                    <?php endif; ?>
                                </div>

                                <div class="col-md-4">
                                    <small class="text-muted d-block">Total Tagihan:</small>
                                    <div class="fw-bold text-success fs-5">
                                        Rp <?= number_format($o['total_price'], 0, ',', '.') ?>
                                    </div>
                                    <?php if ($o['shipping_cost'] > 0): ?>
                                        <small class="text-muted d-block" style="font-size: 0.72rem;">(Termasuk Ongkir Rp <?= number_format($o['shipping_cost'], 0, ',', '.') ?>)</small>
                                    <?php endif; ?>
                                </div>

                                <div class="col-md-3 text-md-end">
                                    <small class="text-muted d-block">Status Pembayaran:</small>
                                    <span class="badge bg-light text-dark border small fw-semibold">
                                        <?= htmlspecialchars($o['payment_status']) ?>
                                    </span>
                                </div>
                            </div>

                            <!-- Stepper Pelacakan Status Pengiriman (Visual Progress Tracker) -->
                            <div class="p-3 bg-light rounded-3 mb-3 border">
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <span class="small fw-bold text-dark">
                                        <i class="fas fa-route text-success me-1"></i> Status Perjalanan Bibit:
                                    </span>
                                    <?php if ($isCancelled): ?>
                                        <span class="badge bg-danger small">Pesanan Dibatalkan</span>
                                    <?php elseif ($isPendingCancel): ?>
                                        <span class="badge bg-warning text-dark small">Menunggu Konfirmasi Batal</span>
                                    <?php else: ?>
                                        <span class="badge bg-success-subtle text-success small fw-semibold">Tahap <?= $stepIndex ?> dari 4</span>
                                    <?php endif; ?>
                                </div>

                                <?php if ($isCancelled): ?>
                                    <div class="alert alert-danger py-2 px-3 small rounded mb-0">
                                        <i class="fas fa-times-circle me-1"></i> <strong>Pesanan Dibatalkan.</strong>
                                        <?php if (str_contains($o['payment_status'] ?? '', 'Kadaluarsa') || str_contains($o['catatan_admin'] ?? '', '5 menit')): ?>
                                            Batal otomatis oleh sistem karena bukti pembayaran QRIS tidak dikirimkan dalam 5 menit.
                                        <?php else: ?>
                                            Pesanan telah dibatalkan. Hubungi admin toko jika Anda membutuhkan bantuan lebih lanjut.
                                        <?php endif; ?>
                                    </div>
                                <?php elseif ($isPendingCancel): ?>
                                    <div class="alert alert-warning py-2 px-3 small rounded mb-0">
                                        <i class="fas fa-hourglass-half me-1"></i> <strong>Pengajuan Pembatalan Terkirim.</strong> Menunggu konfirmasi dari tim Admin BaleBibit.
                                    </div>
                                <?php else: ?>
                                    <!-- Stepper 4 Tahap Horizontal Sederhana -->
                                    <div class="position-relative px-2 pt-2 pb-1">
                                        <div class="progress position-absolute" style="top: 22px; left: 8%; right: 8%; height: 3px; z-index: 1;">
                                            <div class="progress-bar bg-success" role="progressbar" style="width: <?= $progressWidth ?>%;"></div>
                                        </div>

                                        <div class="d-flex justify-content-between position-relative" style="z-index: 2;">
                                            <!-- Step 1 -->
                                            <div class="text-center" style="max-width: 80px;">
                                                <div class="rounded-circle d-flex align-items-center justify-content-center mx-auto mb-1 <?= $stepIndex >= 1 ? 'bg-success text-white' : 'bg-white text-muted border' ?>" style="width: 28px; height: 28px; font-size: 0.75rem;">
                                                    <i class="fas fa-wallet"></i>
                                                </div>
                                                <span class="small fw-semibold d-block <?= $stepIndex >= 1 ? 'text-success' : 'text-muted' ?>" style="font-size: 0.72rem;">Belum Bayar</span>
                                            </div>

                                            <!-- Step 2 -->
                                            <div class="text-center" style="max-width: 80px;">
                                                <div class="rounded-circle d-flex align-items-center justify-content-center mx-auto mb-1 <?= $stepIndex >= 2 ? 'bg-success text-white' : 'bg-white text-muted border' ?>" style="width: 28px; height: 28px; font-size: 0.75rem;">
                                                    <i class="fas fa-seedling"></i>
                                                </div>
                                                <span class="small fw-semibold d-block <?= $stepIndex >= 2 ? 'text-success' : 'text-muted' ?>" style="font-size: 0.72rem;">Diproses</span>
                                            </div>

                                            <!-- Step 3 -->
                                            <div class="text-center" style="max-width: 80px;">
                                                <div class="rounded-circle d-flex align-items-center justify-content-center mx-auto mb-1 <?= $stepIndex >= 3 ? 'bg-success text-white' : 'bg-white text-muted border' ?>" style="width: 28px; height: 28px; font-size: 0.75rem;">
                                                    <i class="fas fa-truck-fast"></i>
                                                </div>
                                                <span class="small fw-semibold d-block <?= $stepIndex >= 3 ? 'text-success' : 'text-muted' ?>" style="font-size: 0.72rem;">Dikirim</span>
                                            </div>

                                            <!-- Step 4 -->
                                            <div class="text-center" style="max-width: 80px;">
                                                <div class="rounded-circle d-flex align-items-center justify-content-center mx-auto mb-1 <?= $stepIndex >= 4 ? 'bg-success text-white' : 'bg-white text-muted border' ?>" style="width: 28px; height: 28px; font-size: 0.75rem;">
                                                    <i class="fas fa-check"></i>
                                                </div>
                                                <span class="small fw-semibold d-block <?= $stepIndex >= 4 ? 'text-success' : 'text-muted' ?>" style="font-size: 0.72rem;">Selesai</span>
                                            </div>
                                        </div>
                                    </div>
                                <?php endif; ?>

                                <!-- Catatan Admin (Jika Ada) -->
                                <?php if (!empty($o['catatan_admin'])): ?>
                                    <div class="mt-2 pt-2 border-top small text-muted" style="font-size: 0.75rem;">
                                        <i class="fas fa-info-circle text-primary me-1"></i> <strong>Catatan Toko:</strong> <?= htmlspecialchars($o['catatan_admin']) ?>
                                    </div>
                                <?php endif; ?>

                                <!-- Riwayat Perubahan Status (Collapsible) -->
                                <?php if (!empty($orderLogs)): ?>
                                    <div class="mt-2 pt-2 border-top">
                                        <a class="btn btn-sm btn-link text-decoration-none text-muted p-0 small fw-semibold" data-bs-toggle="collapse" href="#historyCollapse<?= $o['id'] ?>">
                                            <i class="fas fa-history text-secondary me-1"></i> Lihat Catatan Riwayat Alur (<?= count($orderLogs) ?>) <i class="fas fa-chevron-down ms-1" style="font-size: 0.7rem;"></i>
                                        </a>
                                        <div class="collapse mt-2" id="historyCollapse<?= $o['id'] ?>">
                                            <ul class="list-group list-group-flush bg-white rounded border small">
                                                <?php foreach ($orderLogs as $hl): ?>
                                                    <li class="list-group-item px-3 py-2 d-flex justify-content-between align-items-center" style="font-size: 0.75rem;">
                                                        <div>
                                                            <strong class="text-dark"><?= htmlspecialchars($hl['status_baru']) ?></strong>
                                                            <?php if (!empty($hl['keterangan'])): ?>
                                                                <span class="text-muted d-block"><?= htmlspecialchars($hl['keterangan']) ?></span>
                                                            <?php endif; ?>
                                                            <small class="text-secondary">Oleh: <?= htmlspecialchars($hl['diubah_oleh']) ?></small>
                                                        </div>
                                                        <span class="text-muted font-monospace"><?= date('d/m/Y H:i', strtotime($hl['created_at'])) ?> WIB</span>
                                                    </li>
                                                <?php endforeach; ?>
                                            </ul>
                                        </div>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <!-- Baris Bawah: Tombol Aksi Terpadu (Bayar QRIS / Batalkan / Detail / Invoice / WA) -->
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 pt-1">
                                <!-- Bagian Kiri: Tombol Urgen (QRIS Expiry & Cancel Timer) -->
                                <div class="d-flex flex-wrap align-items-center gap-2">
                                    <?php if ($qrisInfo['is_qris'] && !$qrisInfo['has_proof'] && !$qrisInfo['is_expired']): ?>
                                        <div class="d-inline-flex align-items-center gap-1">
                                            <span class="badge bg-warning text-dark border border-warning py-1 px-2 font-monospace qris-live-timer" 
                                                  data-remaining="<?= $qrisInfo['remaining_seconds'] ?>" 
                                                  data-order-code="<?= htmlspecialchars($o['order_code']) ?>"
                                                  title="Batas waktu pembayaran QRIS (5 menit). Pesanan batal otomatis jika waktu habis.">
                                                <i class="fas fa-clock text-danger me-1"></i> QRIS: <span class="timer-text"><?= sprintf('%02d:%02d', floor($qrisInfo['remaining_seconds']/60), $qrisInfo['remaining_seconds']%60) ?></span>
                                            </span>
                                            <button type="button" class="btn btn-sm btn-success fw-bold py-1 px-2" style="font-size: 0.78rem;" onclick="openUploadProofModal('<?= htmlspecialchars($o['order_code']) ?>', <?= $qrisInfo['remaining_seconds'] ?>)">
                                                <i class="fas fa-upload me-1"></i> Unggah Bukti
                                            </button>
                                        </div>
                                    <?php endif; ?>

                                    <?php if ($cancelCheck['can_cancel']): ?>
                                        <div class="d-inline-flex align-items-center gap-1">
                                            <button type="button" class="btn btn-sm btn-outline-danger fw-semibold py-1 px-2 cancel-live-timer" 
                                                    style="font-size: 0.78rem;"
                                                    data-remaining="<?= $cancelCheck['remaining_seconds'] ?>"
                                                    onclick="openCancelOrderModal('<?= htmlspecialchars($o['order_code']) ?>', <?= $cancelCheck['remaining_seconds'] ?>)">
                                                <i class="fas fa-undo-alt me-1"></i> Batalkan (<span class="timer-text"><?= sprintf('%02d:%02d', floor($cancelCheck['remaining_seconds']/60), $cancelCheck['remaining_seconds']%60) ?></span>)
                                            </button>
                                        </div>
                                    <?php endif; ?>
                                </div>

                                <!-- Bagian Kanan: Tombol Rincian, Invoice, & WA Admin -->
                                <div class="d-flex flex-wrap align-items-center gap-2 ms-auto">
                                    <?php
                                        $cleanAdminPhone = '6285955347125';
                                        $waMsg = "Halo Admin BaleBibit, saya ingin menanyakan perihal pesanan #{$o['order_code']}.";
                                        $waUrl = "https://wa.me/{$cleanAdminPhone}?text=" . rawurlencode($waMsg);
                                    ?>
                                    <a href="<?= $waUrl ?>" target="_blank" class="btn btn-sm btn-outline-success py-1 px-2 fw-semibold" style="font-size: 0.78rem;" title="Hubungi Admin WhatsApp">
                                        <i class="fab fa-whatsapp me-1"></i> Chat Admin
                                    </a>
                                    <a href="invoice.php?code=<?= urlencode($o['order_code']) ?>" target="_blank" class="btn btn-sm btn-outline-secondary py-1 px-2" style="font-size: 0.78rem;" title="Cetak Faktur / Invoice">
                                        <i class="fas fa-print me-1"></i> Invoice
                                    </a>
                                    <a href="order_detail.php?code=<?= urlencode($o['order_code']) ?>" class="btn btn-sm btn-primary py-1 px-3 fw-semibold" style="font-size: 0.78rem;">
                                        <i class="fas fa-eye me-1"></i> Detail Pesanan
                                    </a>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="text-center py-5 text-muted">
                    <i class="fas fa-box-open fs-1 text-secondary opacity-50 mb-3 d-block"></i>
                    <h6 class="fw-bold text-dark">Belum Ada Pesanan yang Sesuai</h6>
                    <p class="small text-muted mb-3">Tidak ditemukan pesanan pada kategori filter atau kata kunci pencarian Anda.</p>
                    <a href="orders.php" class="btn btn-sm btn-outline-success">Reset Filter & Tampilkan Semua</a>
                </div>
            <?php endif; ?>
        </div>

    </div> <!-- End customer-content-area -->

<?php require_once __DIR__ . '/components/footer.php'; ?>
