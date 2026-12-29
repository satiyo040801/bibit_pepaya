<?php
/**
 * Admin: Laporan Penjualan (Sales Report) Terpadu
 * BaleBibit Application
 * Menyajikan analisis, ringkasan pendapatan, grafik, produk terlaris,
 * filter periode lengkap, cetak laporan, dan ekspor Excel.
 */

require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/../config/database.php';

$db = getDBConnection();
$currentPage = 'reports';
$pageTitle = 'Laporan Penjualan';

// Ambil identitas admin yang login
$currentAdminUser = $_SESSION['admin_username'] ?? 'admin';
$currentAdminName = $_SESSION['admin_name'] ?? 'Administrator BaleBibit';

// ==========================================================
// 1. Tangkap Parameter Filter
// ==========================================================
$period       = trim($_GET['period'] ?? 'all');
$startDateIn  = trim($_GET['start_date'] ?? '');
$endDateIn    = trim($_GET['end_date'] ?? '');
$statusFilter = trim($_GET['status'] ?? 'all');
$methodFilter = trim($_GET['method'] ?? 'all');
$search       = trim($_GET['search'] ?? '');
$page         = max(1, intval($_GET['page'] ?? 1));
$perPage      = 15;
$isExport     = (isset($_GET['export']) && $_GET['export'] === 'excel');

// Tentukan rentang tanggal berdasarkan periode
$startDate = '';
$endDate   = '';
$periodLabel = 'Semua Waktu';

$todayDate = date('Y-m-d');

switch ($period) {
    case 'today':
        $startDate = $todayDate;
        $endDate   = $todayDate;
        $periodLabel = 'Hari Ini (' . date('d M Y') . ')';
        break;

    case 'yesterday':
        $yesterday = date('Y-m-d', strtotime('-1 day'));
        $startDate = $yesterday;
        $endDate   = $yesterday;
        $periodLabel = 'Kemarin (' . date('d M Y', strtotime('-1 day')) . ')';
        break;

    case 'last7days':
        $startDate = date('Y-m-d', strtotime('-6 days'));
        $endDate   = $todayDate;
        $periodLabel = '7 Hari Terakhir (' . date('d M Y', strtotime('-6 days')) . ' s/d ' . date('d M Y') . ')';
        break;

    case 'this_month':
        $startDate = date('Y-m-01');
        $endDate   = date('Y-m-t');
        $periodLabel = 'Bulan Ini (' . date('F Y') . ')';
        break;

    case 'last_month':
        $startDate = date('Y-m-01', strtotime('first day of last month'));
        $endDate   = date('Y-m-t', strtotime('last day of last month'));
        $periodLabel = 'Bulan Sebelumnya (' . date('F Y', strtotime('first day of last month')) . ')';
        break;

    case 'custom':
        if (!empty($startDateIn) && !empty($endDateIn)) {
            $startDate = $startDateIn;
            $endDate   = $endDateIn;
            $periodLabel = date('d M Y', strtotime($startDate)) . ' s/d ' . date('d M Y', strtotime($endDate));
        } elseif (!empty($startDateIn)) {
            $startDate = $startDateIn;
            $periodLabel = 'Mulai ' . date('d M Y', strtotime($startDate));
        } elseif (!empty($endDateIn)) {
            $endDate = $endDateIn;
            $periodLabel = 'Sampai ' . date('d M Y', strtotime($endDate));
        } else {
            $periodLabel = 'Semua Waktu';
        }
        break;

    default:
        $period = 'all';
        $periodLabel = 'Semua Waktu';
        break;
}

// ==========================================================
// 2. Bangun Klausa WHERE untuk Query Dinamis
// ==========================================================
$whereClauses = ["1=1"];
$queryParams  = [];

if (!empty($startDate)) {
    $whereClauses[] = "DATE(p.created_at) >= :start_date";
    $queryParams[':start_date'] = $startDate;
}
if (!empty($endDate)) {
    $whereClauses[] = "DATE(p.created_at) <= :end_date";
    $queryParams[':end_date'] = $endDate;
}

if ($statusFilter !== 'all' && !empty($statusFilter)) {
    $whereClauses[] = "p.order_status = :ostatus";
    $queryParams[':ostatus'] = $statusFilter;
}

if ($methodFilter !== 'all' && !empty($methodFilter)) {
    $whereClauses[] = "p.payment_method = :pmethod";
    $queryParams[':pmethod'] = $methodFilter;
}

if (!empty($search)) {
    $whereClauses[] = "(p.order_code LIKE :search OR p.customer_name LIKE :search OR p.customer_phone LIKE :search OR dp.nama_produk LIKE :search)";
    $queryParams[':search'] = '%' . $search . '%';
}

$whereSql = implode(' AND ', $whereClauses);

// Subquery JOIN standar untuk rincian item dari `detail_pesanan`
$detailJoinSql = "
    LEFT JOIN (
        SELECT pesanan_id,
               GROUP_CONCAT(nama_produk SEPARATOR ', ') AS nama_produk,
               SUM(jumlah) AS jumlah,
               SUM(jumlah_bonus) AS jumlah_bonus,
               MAX(harga_satuan) AS harga_satuan
        FROM detail_pesanan
        GROUP BY pesanan_id
    ) dp ON p.id = dp.pesanan_id
";

// ==========================================================
// 3. Ekspor ke Excel (Jika parameter export=excel)
// ==========================================================
if ($isExport) {
    if (!$db) {
        die("Koneksi database gagal.");
    }

    // Ambil seluruh data tanpa limit
    $sqlExport = "
        SELECT p.*,
               dp.nama_produk AS product_name,
               COALESCE(dp.jumlah, 0) AS quantity,
               COALESCE(dp.jumlah_bonus, 0) AS bonus_quantity,
               COALESCE(dp.harga_satuan, 0) AS price_per_item
        FROM pesanan p
        {$detailJoinSql}
        WHERE {$whereSql}
        ORDER BY p.created_at DESC
    ";
    $stmtExp = $db->prepare($sqlExport);
    $stmtExp->execute($queryParams);
    $exportRows = $stmtExp->fetchAll(PDO::FETCH_ASSOC);

    // Hitung ringkasan untuk header Excel
    $totalPenjualanSukses = 0;
    $totalBibitSukses     = 0;
    $totalPesananSukses   = 0;
    $totalPesananBatal    = 0;
    $totalPembayaranMasuk = 0;
    $totalSubtotalSukses  = 0;
    $totalOngkirSukses    = 0;

    foreach ($exportRows as $r) {
        $isSukses = ($r['payment_status'] === 'Berhasil' || $r['order_status'] === 'Selesai');
        $isBatal  = ($r['order_status'] === 'Ditolak' || $r['payment_status'] === 'Ditolak' || $r['status'] === 'cancelled');

        if ($isSukses) {
            $totalPenjualanSukses += floatval($r['total_price']);
            $totalSubtotalSukses  += floatval($r['subtotal'] > 0 ? $r['subtotal'] : ($r['quantity'] * $r['price_per_item']));
            $totalOngkirSukses    += floatval($r['shipping_cost']);
            $totalBibitSukses     += intval($r['quantity']);
            $totalPesananSukses++;
        }
        if ($isBatal) {
            $totalPesananBatal++;
        }
        if ($r['payment_status'] === 'Berhasil') {
            $totalPembayaranMasuk += floatval($r['total_price']);
        }
    }

    $filename = 'Laporan_Penjualan_BaleBibit_' . date('Ymd_His') . '.xls';
    header('Content-Type: application/vnd.ms-excel; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: max-age=0');
    ?>
    <!DOCTYPE html>
    <html lang="id">
    <head>
        <meta charset="UTF-8">
        <style>
            table { border-collapse: collapse; width: 100%; font-family: Arial, sans-serif; }
            th, td { border: 1px solid #c2c2c2; padding: 7px 10px; font-size: 11pt; }
            th { background-color: #27ae60; color: #ffffff; font-weight: bold; text-align: center; }
            .header-title { font-size: 16pt; font-weight: bold; color: #1e8449; text-align: center; }
            .header-subtitle { font-size: 11pt; color: #555555; text-align: center; margin-bottom: 15px; }
            .stat-box { background-color: #f4fbf6; font-weight: bold; }
            .num-text { mso-number-format:"\#\,\#\#0"; }
            .currency { mso-number-format:"\"Rp\"\#\,\#\#0"; text-align: right; }
            .text-center { text-align: center; }
            .text-right { text-align: right; }
        </style>
    </head>
    <body>
        <table>
            <tr>
                <td colspan="13" class="header-title">BALE BIBIT - LAPORAN REKAPITULASI PENJUALAN</td>
            </tr>
            <tr>
                <td colspan="13" class="header-subtitle">
                    Pusat Pembibitan Pepaya California Unggul &bull; Desa Dames Damai, Suralaga, Lombok Timur &bull; WhatsApp: 0859-5534-7125
                </td>
            </tr>
            <tr><td colspan="13"></td></tr>
            <tr>
                <td colspan="3" class="stat-box">Periode Laporan:</td>
                <td colspan="10"><?= htmlspecialchars($periodLabel) ?></td>
            </tr>
            <tr>
                <td colspan="3" class="stat-box">Filter Status:</td>
                <td colspan="10"><?= htmlspecialchars($statusFilter === 'all' ? 'Semua Status' : $statusFilter) ?></td>
            </tr>
            <tr>
                <td colspan="3" class="stat-box">Filter Metode Pembayaran:</td>
                <td colspan="10"><?= htmlspecialchars($methodFilter === 'all' ? 'Semua Metode' : $methodFilter) ?></td>
            </tr>
            <tr>
                <td colspan="3" class="stat-box">Dicetak Oleh:</td>
                <td colspan="10"><?= htmlspecialchars($currentAdminName) ?> (<?= htmlspecialchars($currentAdminUser) ?>) pada <?= date('d/m/Y H:i') ?> WITA</td>
            </tr>
            <tr><td colspan="13"></td></tr>
            <!-- Ringkasan Finansial -->
            <tr style="background-color: #e8f5ec;">
                <td colspan="3"><strong>Total Pesanan Masuk:</strong> <?= count($exportRows) ?></td>
                <td colspan="3"><strong>Pesanan Berhasil:</strong> <?= $totalPesananSukses ?></td>
                <td colspan="3"><strong>Pesanan Dibatalkan:</strong> <?= $totalPesananBatal ?></td>
                <td colspan="4"><strong>Total Bibit Terjual:</strong> <?= number_format($totalBibitSukses) ?> pohon</td>
            </tr>
            <tr style="background-color: #e8f5ec;">
                <td colspan="3"><strong>Total Penjualan:</strong> Rp <?= number_format($totalPenjualanSukses, 0, ',', '.') ?></td>
                <td colspan="3"><strong>Pembayaran Diterima:</strong> Rp <?= number_format($totalPembayaranMasuk, 0, ',', '.') ?></td>
                <td colspan="3"><strong>Total Produk Murni:</strong> Rp <?= number_format($totalSubtotalSukses, 0, ',', '.') ?></td>
                <td colspan="4"><strong>Total Ongkos Kirim:</strong> Rp <?= number_format($totalOngkirSukses, 0, ',', '.') ?></td>
            </tr>
            <tr><td colspan="13"></td></tr>
            <thead>
                <tr>
                    <th>No</th>
                    <th>No. Transaksi</th>
                    <th>Waktu Pemesanan</th>
                    <th>Nama Pelanggan</th>
                    <th>Alamat Pengiriman</th>
                    <th>Nama Paket Produk</th>
                    <th>Jumlah (Pohon)</th>
                    <th>Harga Satuan</th>
                    <th>Total Produk</th>
                    <th>Ongkos Kirim</th>
                    <th>Total Pembayaran</th>
                    <th>Metode Pembayaran</th>
                    <th>Status Pembayaran</th>
                    <th>Status Pesanan</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($exportRows)): ?>
                    <tr>
                        <td colspan="14" class="text-center">Tidak ada transaksi yang cocok dengan kriteria filter.</td>
                    </tr>
                <?php else: ?>
                    <?php 
                    $no = 1;
                    $sumSubtotal = 0;
                    $sumOngkir   = 0;
                    $sumTotal    = 0;
                    foreach ($exportRows as $row): 
                        $sub = $row['subtotal'] > 0 ? $row['subtotal'] : ($row['quantity'] * $row['price_per_item']);
                        $ongkir = $row['shipping_cost'] ?? 0;
                        $tot = $row['total_price'];
                        $sumSubtotal += $sub;
                        $sumOngkir   += $ongkir;
                        $sumTotal    += $tot;
                    ?>
                        <tr>
                            <td class="text-center"><?= $no++ ?></td>
                            <td style="mso-number-format:'\@';"><?= htmlspecialchars($row['order_code']) ?></td>
                            <td class="text-center"><?= date('d/m/Y H:i', strtotime($row['created_at'])) ?></td>
                            <td><?= htmlspecialchars($row['customer_name']) ?></td>
                            <td><?= htmlspecialchars($row['customer_address']) ?></td>
                            <td><?= htmlspecialchars($row['product_name']) ?></td>
                            <td class="text-center num-text"><?= $row['quantity'] ?></td>
                            <td class="currency">Rp <?= number_format($row['price_per_item'], 0, ',', '.') ?></td>
                            <td class="currency">Rp <?= number_format($sub, 0, ',', '.') ?></td>
                            <td class="currency">Rp <?= number_format($ongkir, 0, ',', '.') ?></td>
                            <td class="currency">Rp <?= number_format($tot, 0, ',', '.') ?></td>
                            <td class="text-center"><?= htmlspecialchars($row['payment_method']) ?></td>
                            <td class="text-center"><?= htmlspecialchars($row['payment_status']) ?></td>
                            <td class="text-center"><?= htmlspecialchars($row['order_status']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <tr style="background-color: #f2f2f2; font-weight: bold;">
                        <td colspan="8" class="text-center">TOTAL REKAPITULASI TABEL</td>
                        <td class="currency">Rp <?= number_format($sumSubtotal, 0, ',', '.') ?></td>
                        <td class="currency">Rp <?= number_format($sumOngkir, 0, ',', '.') ?></td>
                        <td class="currency">Rp <?= number_format($sumTotal, 0, ',', '.') ?></td>
                        <td colspan="3"></td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </body>
    </html>
    <?php
    exit;
}

// ==========================================================
// 4. Hitung Statistik Utama (Syarat 1 & 6)
// ==========================================================
$stats = [
    'total_penjualan'     => 0, // Rp total_price transaksi sukses
    'total_pesanan'       => 0, // Total order count
    'pesanan_berhasil'    => 0, // Count confirmed / completed
    'pesanan_batal'       => 0, // Count cancelled / ditolak
    'total_bibit'         => 0, // Total bibit terjual sukses
    'pembayaran_diterima' => 0, // Rp payment_status = 'Berhasil'
    'pesanan_cod'         => 0, // Count COD
    'pendapatan_qris'     => 0, // Rp QRIS Berhasil
    'pendapatan_cod'      => 0, // Rp COD Berhasil
    'total_subtotal'      => 0, // Rp Murni bibit
    'total_ongkir'        => 0, // Rp Ongkos kirim
];

// Data Produk Terlaris (Syarat 5)
$topProducts = [];

// Data Grafik Visual (Syarat 4)
$dailyChartLabels = [];
$dailyChartRevenue = [];
$dailyChartQty = [];

$monthlyChartLabels = [];
$monthlyChartRevenue = [];

$statusChartData = [
    'Berhasil' => 0,
    'Diproses_Dikirim' => 0,
    'Belum_Dibayar' => 0,
    'Ditolak' => 0
];

$methodChartData = [
    'QRIS_Nominal' => 0,
    'COD_Nominal'  => 0,
    'QRIS_Count'   => 0,
    'COD_Count'    => 0
];

// Data Tabel Rincian & Pagination (Syarat 3)
$transactions = [];
$totalRows = 0;
$totalPages = 1;

if ($db) {
    try {
        // Klausul SQL Omset Standar: Non-COD jika bukan Belum Dibayar/Batal; COD hanya jika Selesai
        $omsetCond = getOrderOmsetSqlCondition('p');

        // A. Hitung Ringkasan Statistik
        $sqlStats = "
            SELECT 
                COUNT(*) AS total_pesanan,
                COALESCE(SUM(CASE WHEN {$omsetCond} THEN p.total_price ELSE 0 END), 0) AS total_penjualan,
                COALESCE(SUM(CASE WHEN {$omsetCond} THEN (CASE WHEN p.subtotal > 0 THEN p.subtotal ELSE (COALESCE(dp.jumlah, 0) * COALESCE(dp.harga_satuan, 0)) END) ELSE 0 END), 0) AS total_subtotal,
                COALESCE(SUM(CASE WHEN {$omsetCond} THEN p.shipping_cost ELSE 0 END), 0) AS total_ongkir,
                COALESCE(SUM(CASE WHEN {$omsetCond} THEN 1 ELSE 0 END), 0) AS pesanan_berhasil,
                COALESCE(SUM(CASE WHEN p.order_status = 'Ditolak' OR p.payment_status = 'Ditolak' OR p.status = 'cancelled' THEN 1 ELSE 0 END), 0) AS pesanan_batal,
                COALESCE(SUM(CASE WHEN {$omsetCond} THEN COALESCE(dp.jumlah, 0) ELSE 0 END), 0) AS total_bibit,
                COALESCE(SUM(CASE WHEN {$omsetCond} THEN p.total_price ELSE 0 END), 0) AS pembayaran_diterima,
                COALESCE(SUM(CASE WHEN p.payment_method = 'COD' THEN 1 ELSE 0 END), 0) AS pesanan_cod,
                COALESCE(SUM(CASE WHEN p.payment_method != 'COD' AND {$omsetCond} THEN p.total_price ELSE 0 END), 0) AS pendapatan_qris,
                COALESCE(SUM(CASE WHEN p.payment_method = 'COD' AND {$omsetCond} THEN p.total_price ELSE 0 END), 0) AS pendapatan_cod
            FROM pesanan p
            {$detailJoinSql}
            WHERE {$whereSql}
        ";
        $stmtStats = $db->prepare($sqlStats);
        $stmtStats->execute($queryParams);
        $rowS = $stmtStats->fetch(PDO::FETCH_ASSOC);

        if ($rowS) {
            $stats['total_pesanan']       = (int) $rowS['total_pesanan'];
            $stats['total_penjualan']     = (float) $rowS['total_penjualan'];
            $stats['total_subtotal']      = (float) $rowS['total_subtotal'];
            $stats['total_ongkir']        = (float) $rowS['total_ongkir'];
            $stats['pesanan_berhasil']    = (int) $rowS['pesanan_berhasil'];
            $stats['pesanan_batal']       = (int) $rowS['pesanan_batal'];
            $stats['total_bibit']         = (int) $rowS['total_bibit'];
            $stats['pembayaran_diterima'] = (float) $rowS['pembayaran_diterima'];
            $stats['pesanan_cod']         = (int) $rowS['pesanan_cod'];
            $stats['pendapatan_qris']     = (float) $rowS['pendapatan_qris'];
            $stats['pendapatan_cod']      = (float) $rowS['pendapatan_cod'];
        }

        // B. Query Produk Terlaris (Syarat 5)
        $sqlTop = "
            SELECT 
                d.nama_produk AS product_name,
                COALESCE(SUM(d.jumlah), 0) AS total_qty_sold,
                COUNT(DISTINCT p.id) AS total_orders,
                COALESCE(SUM(d.subtotal), 0) AS total_revenue
            FROM detail_pesanan d
            INNER JOIN pesanan p ON d.pesanan_id = p.id
            {$detailJoinSql}
            WHERE {$omsetCond}
              AND {$whereSql}
            GROUP BY d.nama_produk
            ORDER BY total_qty_sold DESC
            LIMIT 5
        ";
        $stmtTop = $db->prepare($sqlTop);
        $stmtTop->execute($queryParams);
        $topProducts = $stmtTop->fetchAll(PDO::FETCH_ASSOC);

        // C. Query Data Grafik Tren Harian (14 Hari / sesuai periode)
        $sqlDaily = "
            SELECT 
                DATE(p.created_at) AS order_date,
                COALESCE(SUM(CASE WHEN {$omsetCond} THEN p.total_price ELSE 0 END), 0) AS daily_revenue,
                COALESCE(SUM(CASE WHEN {$omsetCond} THEN COALESCE(dp.jumlah, 0) ELSE 0 END), 0) AS daily_qty,
                COUNT(p.id) AS daily_orders
            FROM pesanan p
            {$detailJoinSql}
            WHERE {$whereSql}
            GROUP BY DATE(p.created_at)
            ORDER BY order_date ASC
            LIMIT 30
        ";
        $stmtDaily = $db->prepare($sqlDaily);
        $stmtDaily->execute($queryParams);
        $dailyRows = $stmtDaily->fetchAll(PDO::FETCH_ASSOC);

        foreach ($dailyRows as $dr) {
            $dailyChartLabels[]  = date('d M', strtotime($dr['order_date']));
            $dailyChartRevenue[] = (float) $dr['daily_revenue'];
            $dailyChartQty[]     = (int) $dr['daily_qty'];
        }

        // D. Query Data Grafik Status & Metode Pembayaran
        $sqlBreakdown = "
            SELECT 
                p.order_status,
                p.payment_status,
                p.payment_method,
                p.total_price,
                p.status
            FROM pesanan p
            WHERE {$whereSql}
        ";
        $stmtBreak = $db->prepare($sqlBreakdown);
        $stmtBreak->execute($queryParams);
        $breakRows = $stmtBreak->fetchAll(PDO::FETCH_ASSOC);

        foreach ($breakRows as $br) {
            // Status breakdown
            if ($br['order_status'] === 'Selesai' || $br['payment_status'] === 'Berhasil') {
                $statusChartData['Berhasil']++;
            } elseif (in_array($br['order_status'], ['Diproses', 'Dikirim'])) {
                $statusChartData['Diproses_Dikirim']++;
            } elseif ($br['order_status'] === 'Ditolak' || $br['payment_status'] === 'Ditolak') {
                $statusChartData['Ditolak']++;
            } else {
                $statusChartData['Belum_Dibayar']++;
            }

            // Metode breakdown
            $isCountedInOmset = isOrderCountedInOmset($br);
            if ($br['payment_method'] === 'COD') {
                $methodChartData['COD_Count']++;
                if ($isCountedInOmset) {
                    $methodChartData['COD_Nominal'] += (float) $br['total_price'];
                }
            } else {
                $methodChartData['QRIS_Count']++;
                if ($isCountedInOmset) {
                    $methodChartData['QRIS_Nominal'] += (float) $br['total_price'];
                }
            }
        }

        // E. Query Grafik Bulanan (6 Bulan Terakhir)
        $sqlMonthly = "
            SELECT 
                DATE_FORMAT(p.created_at, '%Y-%m') AS month_key,
                DATE_FORMAT(p.created_at, '%M %Y') AS month_label,
                COALESCE(SUM(CASE WHEN {$omsetCond} THEN p.total_price ELSE 0 END), 0) AS month_revenue
            FROM pesanan p
            GROUP BY month_key
            ORDER BY month_key ASC
            LIMIT 12
        ";
        $stmtMonth = $db->query($sqlMonthly);
        while ($mr = $stmtMonth->fetch(PDO::FETCH_ASSOC)) {
            $monthlyChartLabels[]  = $mr['month_label'];
            $monthlyChartRevenue[] = (float) $mr['month_revenue'];
        }

        // F. Hitung Total Baris untuk Pagination Tabel
        $sqlCount = "SELECT COUNT(*) FROM pesanan p {$detailJoinSql} WHERE {$whereSql}";
        $stmtCount = $db->prepare($sqlCount);
        $stmtCount->execute($queryParams);
        $totalRows = (int) $stmtCount->fetchColumn();
        $totalPages = max(1, ceil($totalRows / $perPage));
        $offset = ($page - 1) * $perPage;

        // G. Ambil Data Transaksi Tabel Rincian
        $sqlTable = "
            SELECT p.*,
                   dp.nama_produk AS product_name,
                   COALESCE(dp.jumlah, 0) AS quantity,
                   COALESCE(dp.jumlah_bonus, 0) AS bonus_quantity,
                   COALESCE(dp.harga_satuan, 0) AS price_per_item
            FROM pesanan p
            {$detailJoinSql}
            WHERE {$whereSql}
            ORDER BY p.created_at DESC
            LIMIT :offset, :limit
        ";
        $stmtTable = $db->prepare($sqlTable);
        foreach ($queryParams as $k => $v) {
            $stmtTable->bindValue($k, $v);
        }
        $stmtTable->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmtTable->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $stmtTable->execute();
        $transactions = $stmtTable->fetchAll(PDO::FETCH_ASSOC);

    } catch (PDOException $e) {
        error_log("Reports query error: " . $e->getMessage());
    }
}

// Helper query string untuk mempertahankan filter pada pagination
if (!function_exists('buildQueryString')) {
    function buildQueryString($overrides = []) {
        $params = $_GET;
        unset($params['export']);
        foreach ($overrides as $k => $v) {
            $params[$k] = $v;
        }
        return http_build_query($params);
    }
}

require_once __DIR__ . '/components/header.php';
require_once __DIR__ . '/components/sidebar.php';
?>

<!-- Chart.js 4 CDN -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<style>
    /* Styling Khas Dashboard Laporan Penjualan */
    .report-stat-card {
        background: #ffffff;
        border-radius: 14px;
        padding: 20px 18px;
        box-shadow: 0 4px 15px rgba(0, 0, 0, 0.04);
        border: 1px solid #edf2ef;
        transition: transform 0.2s ease, box-shadow 0.2s ease;
        position: relative;
        overflow: hidden;
    }
    .report-stat-card:hover {
        transform: translateY(-2px);
        box-shadow: 0 8px 25px rgba(39, 174, 96, 0.09);
    }
    .report-stat-card .stat-icon {
        width: 48px;
        height: 48px;
        border-radius: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.35rem;
    }
    .filter-card {
        background: #ffffff;
        border-radius: 16px;
        border: 1px solid #edf2ef;
        box-shadow: 0 4px 15px rgba(0, 0, 0, 0.03);
    }
    .filter-btn-pill {
        border-radius: 20px;
        padding: 6px 14px;
        font-size: 0.85rem;
        font-weight: 500;
        transition: all 0.2s ease;
    }
    .chart-container-box {
        background: #ffffff;
        border-radius: 16px;
        padding: 22px;
        border: 1px solid #edf2ef;
        box-shadow: 0 4px 15px rgba(0, 0, 0, 0.04);
    }
    .top-product-item {
        padding: 12px 14px;
        border-radius: 10px;
        background: #fbfdfc;
        border: 1px solid #edf2ef;
        margin-bottom: 10px;
        transition: background 0.2s;
    }
    .top-product-item:hover {
        background: #f1f9f4;
    }
    .badge-rank {
        width: 26px;
        height: 26px;
        border-radius: 50%;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-weight: bold;
        font-size: 0.8rem;
    }

    /* Print Preview Stylesheet */
    @media print {
        @page {
            size: A4 landscape;
            margin: 12mm 10mm 15mm 10mm;
        }
        body {
            background-color: #ffffff !important;
            font-size: 9.5pt;
            color: #000000 !important;
        }
        .sidebar, .navbar, .no-print, .btn, .filter-card, .pagination, footer {
            display: none !important;
        }
        .main-wrapper, .content-area {
            margin: 0 !important;
            padding: 0 !important;
            width: 100% !important;
        }
        .print-only {
            display: block !important;
        }
        .chart-container-box {
            border: 1px solid #ddd !important;
            box-shadow: none !important;
            break-inside: avoid;
        }
        .report-stat-card {
            box-shadow: none !important;
            border: 1px solid #ccc !important;
            page-break-inside: avoid;
        }
        .table {
            border-collapse: collapse !important;
            width: 100% !important;
        }
        .table th, .table td {
            border: 1px solid #444 !important;
            padding: 5px 6px !important;
            font-size: 8.5pt !important;
            color: #000 !important;
        }
        .table th {
            background-color: #e9ecef !important;
        }
    }
    .print-only {
        display: none;
    }
</style>

<div class="main-wrapper">
    <?php require_once __DIR__ . '/components/navbar.php'; ?>

    <div class="content-area">

        <!-- ==========================================================
             KOP SURAT RESMI (Hanya Tampil Saat Cetak Laporan - Syarat 7)
             ========================================================== -->
        <div class="print-only mb-4">
            <div class="d-flex align-items-center justify-content-between pb-3 border-bottom" style="border-width: 3px !important; border-color: #27ae60 !important;">
                <div class="d-flex align-items-center gap-3">
                    <img src="../assets/images/LOGO BIBIT NEW.png" alt="Logo" style="height: 60px;">
                    <div>
                        <h3 class="fw-bold mb-0 text-success" style="letter-spacing: 0.5px;">BALE BIBIT LOMBOK</h3>
                        <p class="mb-0 small text-secondary">Pusat Pembibitan & Penjualan Bibit Pepaya California Unggul Bersertifikat</p>
                        <small class="text-muted">Desa Dames Damai, Kec. Suralaga, Kab. Lombok Timur, Nusa Tenggara Barat | WhatsApp: 0859-5534-7125</small>
                    </div>
                </div>
                <div class="text-end">
                    <h5 class="fw-bold mb-1 text-dark">LAPORAN REKAPITULASI PENJUALAN</h5>
                    <div class="small"><strong>Periode:</strong> <?= htmlspecialchars($periodLabel) ?></div>
                    <div class="small text-muted">Dicetak pada: <?= date('d/m/Y H:i') ?> WITA (Oleh: <?= htmlspecialchars($currentAdminName) ?>)</div>
                </div>
            </div>
        </div>

        <!-- ==========================================================
             HEADER UTAMA & TOMBOL AKSI CEPAT (Syarat 1 & 7)
             ========================================================== -->
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4 no-print">
            <div>
                <h4 class="fw-bold mb-1" style="color: var(--bb-dark);">
                    <i class="fas fa-chart-line text-success me-2"></i> Laporan Penjualan
                </h4>
                <p class="text-muted mb-0 small">
                    Pantau kinerja pendapatan, volume bibit pepaya terjual, perbandingan metode pembayaran, dan riwayat transaksi.
                </p>
            </div>

            <!-- Tombol Ekspor & Cetak -->
            <div class="d-flex flex-wrap gap-2">
                <!-- Tombol Cetak Langsung -->
                <button type="button" class="btn btn-outline-secondary btn-sm d-flex align-items-center gap-1 shadow-sm" onclick="window.print()">
                    <i class="fas fa-print"></i> Cetak Laporan
                </button>

                <!-- Tombol Download PDF (Menggunakan Cetak Browser PDF Formatted) -->
                <button type="button" class="btn btn-outline-danger btn-sm d-flex align-items-center gap-1 shadow-sm" onclick="window.print()" title="Simpan sebagai PDF melalui menu print browser">
                    <i class="fas fa-file-pdf"></i> Download PDF
                </button>

                <!-- Tombol Export Excel -->
                <a href="reports.php?<?= buildQueryString(['export' => 'excel']) ?>" class="btn btn-success btn-sm d-flex align-items-center gap-1 shadow-sm fw-semibold">
                    <i class="fas fa-file-excel"></i> Export Excel (.xls)
                </a>
            </div>
        </div>

        <!-- ==========================================================
             KARTU FILTER LAPORAN PENJUALAN (Syarat 2)
             ========================================================== -->
        <div class="filter-card p-4 mb-4 no-print">
            <form method="GET" action="reports.php" id="filterForm">
                <input type="hidden" name="period" id="periodInput" value="<?= htmlspecialchars($period) ?>">

                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3 pb-2 border-bottom">
                    <span class="fw-bold small text-dark"><i class="fas fa-filter text-success me-1"></i> Periode Waktu Penjualan:</span>
                    
                    <!-- Tombol Cepat Pilihan Periode -->
                    <div class="d-flex flex-wrap gap-1">
                        <a href="reports.php?<?= buildQueryString(['period' => 'today', 'start_date' => '', 'end_date' => '']) ?>" 
                           class="btn btn-sm <?= $period === 'today' ? 'btn-success text-white' : 'btn-light border text-dark' ?> filter-btn-pill">
                            Hari Ini
                        </a>
                        <a href="reports.php?<?= buildQueryString(['period' => 'yesterday', 'start_date' => '', 'end_date' => '']) ?>" 
                           class="btn btn-sm <?= $period === 'yesterday' ? 'btn-success text-white' : 'btn-light border text-dark' ?> filter-btn-pill">
                            Kemarin
                        </a>
                        <a href="reports.php?<?= buildQueryString(['period' => 'last7days', 'start_date' => '', 'end_date' => '']) ?>" 
                           class="btn btn-sm <?= $period === 'last7days' ? 'btn-success text-white' : 'btn-light border text-dark' ?> filter-btn-pill">
                            7 Hari Terakhir
                        </a>
                        <a href="reports.php?<?= buildQueryString(['period' => 'this_month', 'start_date' => '', 'end_date' => '']) ?>" 
                           class="btn btn-sm <?= $period === 'this_month' ? 'btn-success text-white' : 'btn-light border text-dark' ?> filter-btn-pill">
                            Bulan Ini
                        </a>
                        <a href="reports.php?<?= buildQueryString(['period' => 'last_month', 'start_date' => '', 'end_date' => '']) ?>" 
                           class="btn btn-sm <?= $period === 'last_month' ? 'btn-success text-white' : 'btn-light border text-dark' ?> filter-btn-pill">
                            Bulan Lalu
                        </a>
                        <a href="reports.php?<?= buildQueryString(['period' => 'all', 'start_date' => '', 'end_date' => '']) ?>" 
                           class="btn btn-sm <?= $period === 'all' ? 'btn-success text-white' : 'btn-light border text-dark' ?> filter-btn-pill">
                            Semua Waktu
                        </a>
                    </div>
                </div>

                <div class="row g-2 align-items-end">
                    <!-- Filter Tanggal Custom -->
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold mb-1">Tanggal Awal</label>
                        <input type="date" name="start_date" id="startDateField" class="form-control form-control-sm" 
                               value="<?= htmlspecialchars($startDateIn ?: $startDate) ?>" onchange="document.getElementById('periodInput').value = 'custom'">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold mb-1">Tanggal Akhir</label>
                        <input type="date" name="end_date" id="endDateField" class="form-control form-control-sm" 
                               value="<?= htmlspecialchars($endDateIn ?: $endDate) ?>" onchange="document.getElementById('periodInput').value = 'custom'">
                    </div>

                    <!-- Filter Status Pesanan -->
                    <div class="col-md-2">
                        <label class="form-label small fw-semibold mb-1">Status Pesanan</label>
                        <select name="status" class="form-select form-select-sm">
                            <option value="all" <?= $statusFilter === 'all' ? 'selected' : '' ?>>-- Semua Status --</option>
                            <option value="Belum Dibayar" <?= $statusFilter === 'Belum Dibayar' ? 'selected' : '' ?>>Belum Dibayar</option>
                            <option value="Diproses" <?= $statusFilter === 'Diproses' ? 'selected' : '' ?>>Diproses</option>
                            <option value="Dikirim" <?= $statusFilter === 'Dikirim' ? 'selected' : '' ?>>Dikirim</option>
                            <option value="Selesai" <?= $statusFilter === 'Selesai' ? 'selected' : '' ?>>Selesai</option>
                            <option value="Ditolak" <?= $statusFilter === 'Ditolak' ? 'selected' : '' ?>>Ditolak</option>
                        </select>
                    </div>

                    <!-- Filter Metode Pembayaran -->
                    <div class="col-md-2">
                        <label class="form-label small fw-semibold mb-1">Metode Pembayaran</label>
                        <select name="method" class="form-select form-select-sm">
                            <option value="all" <?= $methodFilter === 'all' ? 'selected' : '' ?>>-- Semua Metode --</option>
                            <option value="QRIS" <?= $methodFilter === 'QRIS' ? 'selected' : '' ?>>QRIS (Manual)</option>
                            <option value="COD" <?= $methodFilter === 'COD' ? 'selected' : '' ?>>COD (Bayar di Tempat)</option>
                        </select>
                    </div>

                    <!-- Tombol Terapkan & Reset -->
                    <div class="col-md-2 d-flex gap-1">
                        <button type="submit" class="btn btn-sm btn-success w-100">
                            <i class="fas fa-search me-1"></i> Terapkan
                        </button>
                        <a href="reports.php" class="btn btn-sm btn-light border" title="Reset Semua Filter">
                            <i class="fas fa-undo"></i>
                        </a>
                    </div>
                </div>

                <!-- Input Pencarian Kata Kunci -->
                <div class="mt-3 pt-2 border-top">
                    <div class="input-group input-group-sm">
                        <span class="input-group-text bg-light"><i class="fas fa-search"></i></span>
                        <input type="text" name="search" class="form-control" 
                               placeholder="Cari Kode Transaksi, Nama Pelanggan, atau No. WhatsApp..." 
                               value="<?= htmlspecialchars($search) ?>">
                        <button class="btn btn-outline-success" type="submit">Cari</button>
                    </div>
                </div>
            </form>
        </div>

        <!-- Indikator Banner Filter Aktif -->
        <div class="d-flex align-items-center justify-content-between p-3 mb-4 rounded-3 bg-white border shadow-sm">
            <div class="d-flex align-items-center gap-2">
                <span class="badge bg-success-subtle text-success border border-success px-2 py-1">
                    <i class="fas fa-calendar-alt me-1"></i> <?= htmlspecialchars($periodLabel) ?>
                </span>
                <?php if ($statusFilter !== 'all'): ?>
                    <span class="badge bg-primary-subtle text-primary border border-primary px-2 py-1">
                        Status: <?= htmlspecialchars($statusFilter) ?>
                    </span>
                <?php endif; ?>
                <?php if ($methodFilter !== 'all'): ?>
                    <span class="badge bg-warning-subtle text-warning-emphasis border border-warning px-2 py-1">
                        Metode: <?= htmlspecialchars($methodFilter) ?>
                    </span>
                <?php endif; ?>
                <?php if (!empty($search)): ?>
                    <span class="badge bg-light text-dark border px-2 py-1">
                        Keyword: "<?= htmlspecialchars($search) ?>"
                    </span>
                <?php endif; ?>
            </div>
            <div class="text-muted small">
                Ditemukan: <strong><?= number_format($stats['total_pesanan']) ?></strong> transaksi
            </div>
        </div>

        <!-- ==========================================================
             1. DASHBOARD KARTU STATISTIK RINGKASAN PENJUALAN (Syarat 1)
             ========================================================== -->
        <div class="row g-3 mb-4">
            <!-- 1. Total Penjualan (Rp) -->
            <div class="col-sm-6 col-xl-3">
                <div class="report-stat-card d-flex align-items-center justify-content-between">
                    <div>
                        <span class="text-muted small fw-semibold">Total Penjualan</span>
                        <h4 class="fw-bold mb-0 text-success mt-1">Rp <?= number_format($stats['total_penjualan'], 0, ',', '.') ?></h4>
                        <span class="small text-muted">Dari pesanan berhasil</span>
                    </div>
                    <div class="stat-icon bg-success-subtle text-success">
                        <i class="fas fa-money-bill-trend-up"></i>
                    </div>
                </div>
            </div>

            <!-- 2. Pembayaran Diterima (Rp) -->
            <div class="col-sm-6 col-xl-3">
                <div class="report-stat-card d-flex align-items-center justify-content-between">
                    <div>
                        <span class="text-muted small fw-semibold">Pembayaran Diterima</span>
                        <h4 class="fw-bold mb-0 text-primary mt-1">Rp <?= number_format($stats['pembayaran_diterima'], 0, ',', '.') ?></h4>
                        <span class="small text-muted">Status lunas/diverifikasi</span>
                    </div>
                    <div class="stat-icon bg-primary-subtle text-primary">
                        <i class="fas fa-wallet"></i>
                    </div>
                </div>
            </div>

            <!-- 3. Total Bibit Terjual (Pohon) -->
            <div class="col-sm-6 col-xl-3">
                <div class="report-stat-card d-flex align-items-center justify-content-between">
                    <div>
                        <span class="text-muted small fw-semibold">Total Bibit Terjual</span>
                        <h4 class="fw-bold mb-0 text-dark mt-1"><?= number_format($stats['total_bibit']) ?> <small class="fs-6 fw-normal text-muted">pohon</small></h4>
                        <span class="small text-success fw-semibold"><i class="fas fa-leaf me-1"></i>Bibit pepaya</span>
                    </div>
                    <div class="stat-icon bg-success-subtle text-success">
                        <i class="fas fa-seedling"></i>
                    </div>
                </div>
            </div>

            <!-- 4. Total Pesanan Masuk -->
            <div class="col-sm-6 col-xl-3">
                <div class="report-stat-card d-flex align-items-center justify-content-between">
                    <div>
                        <span class="text-muted small fw-semibold">Total Pesanan Masuk</span>
                        <h4 class="fw-bold mb-0 text-dark mt-1"><?= number_format($stats['total_pesanan']) ?></h4>
                        <span class="small text-muted">Seluruh transaksi periode</span>
                    </div>
                    <div class="stat-icon bg-secondary-subtle text-secondary">
                        <i class="fas fa-cart-shopping"></i>
                    </div>
                </div>
            </div>

            <!-- 5. Pesanan Berhasil -->
            <div class="col-sm-6 col-xl-3">
                <div class="report-stat-card d-flex align-items-center justify-content-between">
                    <div>
                        <span class="text-muted small fw-semibold">Pesanan Berhasil</span>
                        <h4 class="fw-bold mb-0 text-success mt-1"><?= number_format($stats['pesanan_berhasil']) ?></h4>
                        <span class="small text-muted">Selesai / Dikonfirmasi</span>
                    </div>
                    <div class="stat-icon bg-success-subtle text-success">
                        <i class="fas fa-check-circle"></i>
                    </div>
                </div>
            </div>

            <!-- 6. Pesanan Dibatalkan -->
            <div class="col-sm-6 col-xl-3">
                <div class="report-stat-card d-flex align-items-center justify-content-between">
                    <div>
                        <span class="text-muted small fw-semibold">Pesanan Dibatalkan</span>
                        <h4 class="fw-bold mb-0 text-danger mt-1"><?= number_format($stats['pesanan_batal']) ?></h4>
                        <span class="small text-muted">Ditolak / Batal</span>
                    </div>
                    <div class="stat-icon bg-danger-subtle text-danger">
                        <i class="fas fa-ban"></i>
                    </div>
                </div>
            </div>

            <!-- 7. Pendapatan QRIS -->
            <div class="col-sm-6 col-xl-3">
                <div class="report-stat-card d-flex align-items-center justify-content-between">
                    <div>
                        <span class="text-muted small fw-semibold">Pendapatan QRIS</span>
                        <h4 class="fw-bold mb-0 text-dark mt-1">Rp <?= number_format($stats['pendapatan_qris'], 0, ',', '.') ?></h4>
                        <span class="small text-muted"><?= number_format($methodChartData['QRIS_Count']) ?> pesanan</span>
                    </div>
                    <div class="stat-icon bg-info-subtle text-info">
                        <i class="fas fa-qrcode"></i>
                    </div>
                </div>
            </div>

            <!-- 8. Pendapatan COD -->
            <div class="col-sm-6 col-xl-3">
                <div class="report-stat-card d-flex align-items-center justify-content-between">
                    <div>
                        <span class="text-muted small fw-semibold">Pendapatan COD</span>
                        <h4 class="fw-bold mb-0 text-dark mt-1">Rp <?= number_format($stats['pendapatan_cod'], 0, ',', '.') ?></h4>
                        <span class="small text-muted"><?= number_format($stats['pesanan_cod']) ?> transaksi COD</span>
                    </div>
                    <div class="stat-icon bg-warning-subtle text-warning-emphasis">
                        <i class="fas fa-hand-holding-dollar"></i>
                    </div>
                </div>
            </div>
        </div>

        <!-- ==========================================================
             4. GRAFIK PENJUALAN & VISUALISASI (Syarat 4)
             ========================================================== -->
        <div class="row g-4 mb-4">
            <!-- Grafik Tren Penjualan (Line Chart) -->
            <div class="col-lg-8">
                <div class="chart-container-box h-100">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3 pb-2 border-bottom">
                        <div>
                            <h5 class="fw-bold text-dark mb-0">
                                <i class="fas fa-chart-area text-success me-2"></i> Grafik Tren Penjualan & Pendapatan
                            </h5>
                            <small class="text-muted">Pergerakan omzet transaksi berhasil</small>
                        </div>
                        <div class="btn-group btn-group-sm" role="group">
                            <button type="button" class="btn btn-outline-success active" id="btnToggleDaily" onclick="switchChartMode('daily')">
                                Tren Harian
                            </button>
                            <button type="button" class="btn btn-outline-success" id="btnToggleMonthly" onclick="switchChartMode('monthly')">
                                Tren Bulanan
                            </button>
                        </div>
                    </div>
                    <div style="position: relative; height: 280px;">
                        <canvas id="salesTrendChart"></canvas>
                    </div>
                </div>
            </div>

            <!-- Grafik Status Pesanan (Doughnut Chart) -->
            <div class="col-lg-4">
                <div class="chart-container-box h-100">
                    <h5 class="fw-bold text-dark mb-1">
                        <i class="fas fa-pie-chart text-primary me-2"></i> Proporsi Status Pesanan
                    </h5>
                    <small class="text-muted d-block mb-3">Distribusi status transaksi pada periode ini</small>
                    <div style="position: relative; height: 220px;">
                        <canvas id="orderStatusChart"></canvas>
                    </div>
                    <div class="mt-3 pt-2 border-top d-flex justify-content-between text-muted small">
                        <span><i class="fas fa-circle text-success me-1"></i> Berhasil (<?= $statusChartData['Berhasil'] ?>)</span>
                        <span><i class="fas fa-circle text-warning me-1"></i> Proses (<?= $statusChartData['Diproses_Dikirim'] ?>)</span>
                        <span><i class="fas fa-circle text-danger me-1"></i> Batal (<?= $statusChartData['Ditolak'] ?>)</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- ==========================================================
             5. PRODUK TERLARIS & METODE PEMBAYARAN (Syarat 4 & 5)
             ========================================================== -->
        <div class="row g-4 mb-4">
            <!-- Laporan Produk Terlaris (Syarat 5) -->
            <div class="col-lg-7">
                <div class="chart-container-box h-100">
                    <div class="d-flex align-items-center justify-content-between mb-3 pb-2 border-bottom">
                        <div>
                            <h5 class="fw-bold text-dark mb-0">
                                <i class="fas fa-trophy text-warning me-2"></i> Produk Bibit Paling Banyak Terjual
                            </h5>
                            <small class="text-muted">Diurutkan berdasarkan kuantitas bibit terjual terbanyak</small>
                        </div>
                        <span class="badge bg-success-subtle text-success border border-success">Top Penjualan</span>
                    </div>

                    <?php if (empty($topProducts)): ?>
                        <div class="text-center py-4 text-muted">
                            <i class="fas fa-box-open fs-2 d-block mb-2 text-secondary"></i>
                            Belum ada data penjualan produk berhasil pada periode ini.
                        </div>
                    <?php else: ?>
                        <?php 
                        $maxQty = max(array_column($topProducts, 'total_qty_sold') ?: [1]);
                        foreach ($topProducts as $idx => $tp): 
                            $rank = $idx + 1;
                            $pct = $maxQty > 0 ? round(($tp['total_qty_sold'] / $maxQty) * 100) : 0;
                            $badgeColor = $rank === 1 ? 'bg-warning text-dark' : ($rank === 2 ? 'bg-secondary text-white' : 'bg-light text-dark border');
                        ?>
                            <div class="top-product-item">
                                <div class="d-flex align-items-center justify-content-between mb-1">
                                    <div class="d-flex align-items-center gap-2">
                                        <span class="badge-rank <?= $badgeColor ?>">#<?= $rank ?></span>
                                        <strong class="text-dark"><?= htmlspecialchars($tp['product_name']) ?></strong>
                                    </div>
                                    <div class="text-end">
                                        <span class="fw-bold text-success fs-6"><?= number_format($tp['total_qty_sold']) ?> pohon</span>
                                        <small class="text-muted d-block" style="font-size: 0.75rem;"><?= $tp['total_orders'] ?> pesanan &bull; Rp <?= number_format($tp['total_revenue'], 0, ',', '.') ?></small>
                                    </div>
                                </div>
                                <div class="progress" style="height: 6px;">
                                    <div class="progress-bar bg-success" role="progressbar" style="width: <?= $pct ?>%;"></div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Perbandingan Metode Pembayaran (Grafik Bar Horizontal / Statistik) -->
            <div class="col-lg-5">
                <div class="chart-container-box h-100">
                    <h5 class="fw-bold text-dark mb-1">
                        <i class="fas fa-credit-card text-success me-2"></i> Perbandingan Metode Pembayaran
                    </h5>
                    <small class="text-muted d-block mb-3">Distribusi omzet QRIS vs COD</small>
                    
                    <div style="position: relative; height: 180px;">
                        <canvas id="paymentMethodChart"></canvas>
                    </div>

                    <div class="mt-3 pt-3 border-top">
                        <div class="row g-2 text-center">
                            <div class="col-6">
                                <div class="p-2 rounded bg-light border">
                                    <small class="text-muted d-block"><i class="fas fa-qrcode text-info me-1"></i> QRIS Manual</small>
                                    <strong class="text-dark">Rp <?= number_format($stats['pendapatan_qris'], 0, ',', '.') ?></strong>
                                    <div class="small text-secondary" style="font-size: 0.75rem;"><?= $methodChartData['QRIS_Count'] ?> transaksi</div>
                                </div>
                            </div>
                            <div class="col-6">
                                <div class="p-2 rounded bg-light border">
                                    <small class="text-muted d-block"><i class="fas fa-truck text-warning me-1"></i> COD Tunai</small>
                                    <strong class="text-dark">Rp <?= number_format($stats['pendapatan_cod'], 0, ',', '.') ?></strong>
                                    <div class="small text-secondary" style="font-size: 0.75rem;"><?= $stats['pesanan_cod'] ?> transaksi</div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- ==========================================================
             3. TABEL RINCIAN PENJUALAN LENGKAP (Syarat 3)
             ========================================================== -->
        <div class="card-custom p-0 overflow-hidden mb-4 shadow-sm" id="tableSection">
            <div class="p-3 bg-white border-bottom d-flex flex-wrap align-items-center justify-content-between gap-2">
                <div>
                    <h5 class="fw-bold text-dark mb-0">
                        <i class="fas fa-table-list text-success me-2"></i> Rincian Transaksi Penjualan
                    </h5>
                    <small class="text-muted">Daftar transaksi aktual berdasarkan database BaleBibit</small>
                </div>
                <div class="d-flex align-items-center gap-2 no-print">
                    <span class="badge bg-light text-dark border">
                        Menampilkan <?= count($transactions) ?> dari <?= number_format($totalRows) ?> Data
                    </span>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0" style="font-size: 0.88rem;">
                    <thead class="table-light">
                        <tr>
                            <th class="ps-3 py-3 text-center" style="width: 45px;">No</th>
                            <th class="py-3">No. Transaksi</th>
                            <th class="py-3">Waktu Pemesanan</th>
                            <th class="py-3">Pelanggan</th>
                            <th class="py-3">Alamat Lengkap</th>
                            <th class="py-3">Paket Bibit</th>
                            <th class="py-3 text-center">Bibit</th>
                            <th class="py-3 text-end">Harga Satuan</th>
                            <th class="py-3 text-end">Total Produk</th>
                            <th class="py-3 text-end">Ongkos Kirim</th>
                            <th class="py-3 text-end">Total Bayar</th>
                            <th class="py-3 text-center">Metode</th>
                            <th class="py-3 text-center">Status Bayar</th>
                            <th class="pe-3 py-3 text-center">Status Pesanan</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($transactions)): ?>
                            <tr>
                                <td colspan="14" class="text-center py-5 text-muted">
                                    <i class="fas fa-folder-open fs-2 d-block mb-2 text-secondary"></i>
                                    Tidak ada data transaksi yang ditemukan sesuai filter yang dipilih.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php 
                            $iterNo = $offset + 1;
                            $pageSubtotal = 0;
                            $pageOngkir   = 0;
                            $pageTotal    = 0;

                            foreach ($transactions as $t): 
                                $sub = $t['subtotal'] > 0 ? $t['subtotal'] : ($t['quantity'] * $t['price_per_item']);
                                $ongkir = $t['shipping_cost'] ?? 0;
                                $tot = $t['total_price'];

                                $pageSubtotal += $sub;
                                $pageOngkir   += $ongkir;
                                $pageTotal    += $tot;

                                // Badge Status Pesanan
                                $stBadge = 'bg-secondary';
                                if ($t['order_status'] === 'Selesai') $stBadge = 'bg-success';
                                elseif ($t['order_status'] === 'Dikirim') $stBadge = 'bg-primary';
                                elseif ($t['order_status'] === 'Diproses') $stBadge = 'bg-info text-dark';
                                elseif ($t['order_status'] === 'Ditolak') $stBadge = 'bg-danger';
                                elseif ($t['order_status'] === 'Belum Dibayar') $stBadge = 'bg-warning text-dark';

                                // Badge Status Pembayaran
                                $payBadge = 'bg-secondary';
                                if ($t['payment_status'] === 'Berhasil') $payBadge = 'bg-success';
                                elseif ($t['payment_status'] === 'Menunggu Verifikasi') $payBadge = 'bg-warning text-dark';
                                elseif ($t['payment_status'] === 'Ditolak') $payBadge = 'bg-danger';
                                elseif ($t['payment_status'] === 'Belum Dibayar (COD)') $payBadge = 'bg-info text-dark';
                            ?>
                                <tr>
                                    <td class="ps-3 text-center text-muted"><?= $iterNo++ ?></td>
                                    <td>
                                        <a href="orders.php?search=<?= urlencode($t['order_code']) ?>" class="fw-bold font-monospace text-decoration-none text-success" title="Buka Detail Pesanan">
                                            <?= htmlspecialchars($t['order_code']) ?>
                                        </a>
                                    </td>
                                    <td>
                                        <small class="text-dark d-block"><?= date('d/m/Y', strtotime($t['created_at'])) ?></small>
                                        <small class="text-muted" style="font-size: 0.72rem;"><?= date('H:i', strtotime($t['created_at'])) ?> WITA</small>
                                    </td>
                                    <td>
                                        <span class="fw-semibold text-dark d-block"><?= htmlspecialchars($t['customer_name']) ?></span>
                                        <small class="text-muted"><?= htmlspecialchars($t['customer_phone']) ?></small>
                                    </td>
                                    <td>
                                        <span class="text-truncate d-inline-block text-secondary small" style="max-width: 180px;" title="<?= htmlspecialchars($t['customer_address']) ?>">
                                            <?= htmlspecialchars($t['customer_address']) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <span class="fw-semibold text-dark"><?= htmlspecialchars($t['product_name']) ?></span>
                                    </td>
                                    <td class="text-center">
                                        <span class="badge bg-light text-dark border"><?= number_format($t['quantity']) ?> pohon</span>
                                    </td>
                                    <td class="text-end text-muted small">
                                        Rp <?= number_format($t['price_per_item'], 0, ',', '.') ?>
                                    </td>
                                    <td class="text-end fw-semibold text-dark">
                                        Rp <?= number_format($sub, 0, ',', '.') ?>
                                    </td>
                                    <td class="text-end text-muted small">
                                        Rp <?= number_format($ongkir, 0, ',', '.') ?>
                                    </td>
                                    <td class="text-end fw-bold text-success">
                                        Rp <?= number_format($tot, 0, ',', '.') ?>
                                    </td>
                                    <td class="text-center">
                                        <span class="badge <?= $t['payment_method'] === 'COD' ? 'bg-warning-subtle text-warning-emphasis border border-warning' : 'bg-info-subtle text-info-emphasis border border-info' ?> px-2 py-1">
                                            <?= htmlspecialchars($t['payment_method']) ?>
                                        </span>
                                    </td>
                                    <td class="text-center">
                                        <span class="badge <?= $payBadge ?> px-2 py-1">
                                            <?= htmlspecialchars($t['payment_status']) ?>
                                        </span>
                                    </td>
                                    <td class="pe-3 text-center">
                                        <span class="badge <?= $stBadge ?> px-2 py-1">
                                            <?= htmlspecialchars($t['order_status']) ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>

                            <!-- Baris Total Halaman Ini -->
                            <tr class="table-light fw-bold">
                                <td colspan="8" class="text-center py-2 text-dark">SUBTOTAL HALAMAN INI</td>
                                <td class="text-end text-dark">Rp <?= number_format($pageSubtotal, 0, ',', '.') ?></td>
                                <td class="text-end text-dark">Rp <?= number_format($pageOngkir, 0, ',', '.') ?></td>
                                <td class="text-end text-success">Rp <?= number_format($pageTotal, 0, ',', '.') ?></td>
                                <td colspan="3"></td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <!-- Pagination Bar (Syarat 10) -->
            <?php if ($totalPages > 1): ?>
                <div class="p-3 bg-white border-top d-flex flex-wrap align-items-center justify-content-between gap-2 no-print">
                    <span class="small text-muted">
                        Halaman <strong><?= $page ?></strong> dari <strong><?= $totalPages ?></strong> (Total <?= number_format($totalRows) ?> Transaksi)
                    </span>
                    <nav>
                        <ul class="pagination pagination-sm mb-0">
                            <!-- Prev -->
                            <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                                <a class="page-link" href="reports.php?<?= buildQueryString(['page' => $page - 1]) ?>">&laquo; Prev</a>
                            </li>

                            <?php 
                            $startP = max(1, $page - 2);
                            $endP   = min($totalPages, $page + 2);
                            for ($p = $startP; $p <= $endP; $p++): 
                            ?>
                                <li class="page-item <?= $p === $page ? 'active' : '' ?>">
                                    <a class="page-link" href="reports.php?<?= buildQueryString(['page' => $p]) ?>"><?= $p ?></a>
                                </li>
                            <?php endfor; ?>

                            <!-- Next -->
                            <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">
                                <a class="page-link" href="reports.php?<?= buildQueryString(['page' => $page + 1]) ?>">Next &raquo;</a>
                            </li>
                        </ul>
                    </nav>
                </div>
            <?php endif; ?>
        </div>

        <!-- Bagian Pengesahan / Tanda Tangan Cetak (Hanya Muncul Saat Print) -->
        <div class="print-only mt-5 pt-4">
            <div class="row">
                <div class="col-6">
                    <div class="small text-muted mb-4">Catatan Operasional:</div>
                    <div class="small" style="line-height: 1.6;">
                        &bull; Laporan ini dicetak secara otomatis dari sistem server database BaleBibit.<br>
                        &bull; Total penjualan mencakup pesanan dengan status Berhasil dan Selesai.<br>
                        &bull; Seluruh transaksi diverifikasi sesuai standar operasional perkebunan.
                    </div>
                </div>
                <div class="col-6 text-end">
                    <div class="small text-dark mb-1">Desa Dames Damai, <?= date('d F Y') ?></div>
                    <div class="small fw-bold text-dark mb-5">Administrator BaleBibit,</div>
                    <br><br>
                    <div class="fw-bold text-dark" style="text-decoration: underline;"><?= htmlspecialchars($currentAdminName) ?></div>
                    <div class="small text-muted">ID Admin: <?= htmlspecialchars($currentAdminUser) ?></div>
                </div>
            </div>
        </div>

    </div> <!-- End content-area -->

    <script>
        // Data Grafik Dari PHP ke JavaScript
        const dailyLabels  = <?= json_encode($dailyChartLabels) ?>;
        const dailyRevenue = <?= json_encode($dailyChartRevenue) ?>;
        const dailyQty     = <?= json_encode($dailyChartQty) ?>;

        const monthlyLabels  = <?= json_encode($monthlyChartLabels) ?>;
        const monthlyRevenue = <?= json_encode($monthlyChartRevenue) ?>;

        // 1. Inisialisasi Grafik Tren Penjualan (Line Chart)
        const ctxTrend = document.getElementById('salesTrendChart').getContext('2d');
        let salesTrendChart = new Chart(ctxTrend, {
            type: 'line',
            data: {
                labels: dailyLabels.length > 0 ? dailyLabels : ['Belum ada data'],
                datasets: [
                    {
                        label: 'Omzet Penjualan (Rp)',
                        data: dailyRevenue.length > 0 ? dailyRevenue : [0],
                        borderColor: '#27ae60',
                        backgroundColor: 'rgba(39, 174, 96, 0.12)',
                        borderWidth: 2.5,
                        fill: true,
                        tension: 0.35,
                        pointBackgroundColor: '#27ae60',
                        pointRadius: 4,
                        pointHoverRadius: 6,
                        yAxisID: 'y'
                    },
                    {
                        label: 'Bibit Terjual (Pohon)',
                        data: dailyQty.length > 0 ? dailyQty : [0],
                        borderColor: '#f39c12',
                        backgroundColor: 'rgba(243, 156, 18, 0.1)',
                        borderWidth: 2,
                        borderDash: [5, 5],
                        fill: false,
                        tension: 0.35,
                        pointBackgroundColor: '#f39c12',
                        pointRadius: 3,
                        yAxisID: 'y1'
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: {
                    mode: 'index',
                    intersect: false
                },
                scales: {
                    y: {
                        type: 'linear',
                        display: true,
                        position: 'left',
                        ticks: {
                            callback: function(value) {
                                return 'Rp ' + (value >= 1000 ? (value / 1000) + 'k' : value);
                            }
                        },
                        grid: {
                            color: '#f0f3f1'
                        }
                    },
                    y1: {
                        type: 'linear',
                        display: true,
                        position: 'right',
                        grid: {
                            drawOnChartArea: false
                        },
                        ticks: {
                            callback: function(value) {
                                return value + ' phn';
                            }
                        }
                    },
                    x: {
                        grid: {
                            display: false
                        }
                    }
                },
                plugins: {
                    legend: {
                        position: 'top',
                        labels: {
                            boxWidth: 12,
                            font: { family: 'Outfit', size: 12 }
                        }
                    },
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                if (context.dataset.yAxisID === 'y') {
                                    return context.dataset.label + ': Rp ' + Number(context.raw).toLocaleString('id-ID');
                                }
                                return context.dataset.label + ': ' + Number(context.raw).toLocaleString('id-ID') + ' pohon';
                            }
                        }
                    }
                }
            }
        });

        // Fungsi Switch Grafik Harian vs Bulanan
        function switchChartMode(mode) {
            const btnDaily = document.getElementById('btnToggleDaily');
            const btnMonthly = document.getElementById('btnToggleMonthly');

            if (mode === 'monthly') {
                btnDaily.classList.remove('active');
                btnMonthly.classList.add('active');

                salesTrendChart.data.labels = monthlyLabels.length > 0 ? monthlyLabels : ['Belum ada data'];
                salesTrendChart.data.datasets[0].data = monthlyRevenue.length > 0 ? monthlyRevenue : [0];
                salesTrendChart.data.datasets[1].data = []; // Sembunyikan garis qty saat bulanan
                salesTrendChart.update();
            } else {
                btnMonthly.classList.remove('active');
                btnDaily.classList.add('active');

                salesTrendChart.data.labels = dailyLabels.length > 0 ? dailyLabels : ['Belum ada data'];
                salesTrendChart.data.datasets[0].data = dailyRevenue.length > 0 ? dailyRevenue : [0];
                salesTrendChart.data.datasets[1].data = dailyQty.length > 0 ? dailyQty : [0];
                salesTrendChart.update();
            }
        }

        // 2. Inisialisasi Grafik Status Pesanan (Doughnut Chart)
        const ctxStatus = document.getElementById('orderStatusChart').getContext('2d');
        new Chart(ctxStatus, {
            type: 'doughnut',
            data: {
                labels: ['Berhasil / Selesai', 'Sedang Diproses / Dikirim', 'Menunggu Pembayaran', 'Dibatalkan / Ditolak'],
                datasets: [{
                    data: [
                        <?= $statusChartData['Berhasil'] ?>,
                        <?= $statusChartData['Diproses_Dikirim'] ?>,
                        <?= $statusChartData['Belum_Dibayar'] ?>,
                        <?= $statusChartData['Ditolak'] ?>
                    ],
                    backgroundColor: ['#27ae60', '#3498db', '#f1c40f', '#e74c3c'],
                    borderWidth: 2,
                    hoverOffset: 4
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: false
                    }
                },
                cutout: '70%'
            }
        });

        // 3. Inisialisasi Grafik Metode Pembayaran (Bar Chart)
        const ctxMethod = document.getElementById('paymentMethodChart').getContext('2d');
        new Chart(ctxMethod, {
            type: 'bar',
            data: {
                labels: ['QRIS Manual', 'COD (Bayar di Tempat)'],
                datasets: [{
                    label: 'Total Nilai Terverifikasi (Rp)',
                    data: [<?= $stats['pendapatan_qris'] ?>, <?= $stats['pendapatan_cod'] ?>],
                    backgroundColor: ['#3498db', '#f39c12'],
                    borderRadius: 8,
                    barThickness: 28
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                indexAxis: 'y',
                scales: {
                    x: {
                        ticks: {
                            callback: function(value) {
                                return 'Rp ' + (value >= 1000 ? (value / 1000) + 'k' : value);
                            }
                        },
                        grid: {
                            color: '#f0f3f1'
                        }
                    },
                    y: {
                        grid: {
                            display: false
                        }
                    }
                },
                plugins: {
                    legend: {
                        display: false
                    },
                    tooltip: {
                        callbacks: {
                            label: function(ctx) {
                                return 'Total: Rp ' + Number(ctx.raw).toLocaleString('id-ID');
                            }
                        }
                    }
                }
            }
        });
    </script>

<?php require_once __DIR__ . '/components/footer.php'; ?>
