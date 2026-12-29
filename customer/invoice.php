<?php
/**
 * Official Printable Invoice / Faktur Pembelian (Syarat E)
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/database.php';

$orderCode = trim($_GET['code'] ?? '');
$db = getDBConnection();
$order = null;

// Keamanan: Validasi Akses Customer Milik Sendiri atau Admin
$isCustomer = isset($_SESSION['customer_id']);
$isAdmin = isset($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true;

if (!$isCustomer && !$isAdmin) {
    die("Akses ditolak. Silakan login terlebih dahulu.");
}

if ($db && !empty($orderCode)) {
    try {
        $sql = "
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
            WHERE o.order_code = :code
        ";
        $params = [':code' => $orderCode];

        // Jika pembeli (bukan admin), hanya boleh melihat invoice miliknya sendiri (Syarat H & A.5)
        if (!$isAdmin && $isCustomer) {
            $cid = intval($_SESSION['id_pelanggan'] ?? $_SESSION['customer_id']);
            $sql .= " AND o.id_pelanggan = :cid";
            $params[':cid'] = $cid;
        }

        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $order = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        die("Error memuat invoice: " . $e->getMessage());
    }
}

if (!$order) {
    die("Data pesanan tidak ditemukan atau Anda tidak memiliki hak akses terhadap faktur ini.");
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Invoice #<?= htmlspecialchars($order['order_code']) ?> - BaleBibit</title>
    <link rel="icon" type="image/png" href="../assets/images/LOGO BIBIT NEW.png">
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body {
            font-family: 'Outfit', sans-serif;
            background-color: #f8faf9;
            color: #2c3e50;
            padding: 30px 15px;
        }
        .invoice-box {
            max-width: 820px;
            margin: auto;
            padding: 40px;
            background: #ffffff;
            border: 1px solid #e2ece5;
            border-radius: 14px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.04);
        }
        .invoice-header {
            border-bottom: 2px solid #27ae60;
            padding-bottom: 20px;
            margin-bottom: 25px;
        }
        .invoice-brand img {
            height: 48px;
        }
        .table-invoice th {
            background-color: #f4fbf6;
            color: #1e8449;
            font-weight: 700;
        }
        @media print {
            body {
                background: #ffffff;
                padding: 0;
            }
            .invoice-box {
                box-shadow: none;
                border: none;
                padding: 10px;
            }
            .no-print {
                display: none !important;
            }
        }
    </style>
</head>
<body>

<div class="invoice-box">
    <!-- Baris Tombol Cetak / Download (No Print) -->
    <div class="d-flex justify-content-between align-items-center mb-4 no-print pb-3 border-bottom">
        <a href="order_detail.php?code=<?= urlencode($order['order_code']) ?>" class="btn btn-sm btn-outline-secondary">
            <i class="fas fa-arrow-left me-1"></i> Kembali ke Rincian
        </a>
        <div class="d-flex gap-2">
            <button onclick="window.print()" class="btn btn-sm btn-success fw-bold px-3">
                <i class="fas fa-print me-1"></i> Cetak / Simpan PDF
            </button>
        </div>
    </div>

    <!-- Header Invoice -->
    <div class="invoice-header d-flex justify-content-between align-items-start flex-wrap gap-3">
        <div class="invoice-brand">
            <img src="../assets/images/LOGO BIBIT NEW.png" alt="Logo BaleBibit">
            <h3 class="fw-bold mb-0 text-success mt-1">BaleBibit<span style="color: #f39c12;">.</span></h3>
            <small class="text-muted d-block">Pusat Pembibitan Pepaya California Super Unggul</small>
            <small class="text-muted d-block">Dames Damai, Suralaga, Lombok Timur, NTB | WA: 085955347125</small>
        </div>
        <div class="text-end">
            <h4 class="fw-bold text-dark mb-1">FAKTUR PEMBELIAN</h4>
            <div class="font-monospace fw-bold fs-6 text-success">#<?= htmlspecialchars($order['order_code']) ?></div>
            <small class="text-muted d-block mt-1">Tanggal: <?= date('d F Y', strtotime($order['created_at'])) ?></small>
            <span class="badge bg-success-subtle text-success border border-success mt-1">
                <?= htmlspecialchars($order['order_status']) ?>
            </span>
        </div>
    </div>

    <!-- Info Penerima & Pembayaran -->
    <div class="row g-3 mb-4">
        <div class="col-sm-6">
            <h6 class="text-muted text-uppercase fw-bold small mb-2">Tujuan Pengiriman:</h6>
            <div class="fw-bold text-dark fs-6"><?= htmlspecialchars($order['customer_name']) ?></div>
            <div class="small text-muted"><i class="fab fa-whatsapp text-success me-1"></i><?= htmlspecialchars($order['customer_phone']) ?></div>
            <div class="small text-secondary mt-1" style="line-height: 1.5;">
                <?= nl2br(htmlspecialchars($order['customer_address'])) ?>
            </div>
            <?php if (!empty($order['keterangan_pelanggan'])): ?>
                <div class="small text-muted mt-2 fst-italic">
                    <strong>Catatan:</strong> "<?= htmlspecialchars($order['keterangan_pelanggan']) ?>"
                </div>
            <?php endif; ?>
        </div>
        <div class="col-sm-6 text-sm-end">
            <h6 class="text-muted text-uppercase fw-bold small mb-2">Informasi Pembayaran:</h6>
            <div class="small mb-1"><strong>Metode:</strong> <?= htmlspecialchars($order['payment_method']) ?></div>
            <div class="small mb-1"><strong>Status:</strong> <span class="badge bg-secondary"><?= htmlspecialchars($order['payment_status']) ?></span></div>
            <?php if (!empty($order['nomor_resi'])): ?>
                <div class="small mt-2 p-2 bg-light border rounded text-start text-sm-end">
                    <strong>No. Resi Pengiriman:</strong><br>
                    <span class="font-monospace text-primary fw-bold"><?= htmlspecialchars($order['nomor_resi']) ?></span>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Tabel Rincian Pesanan -->
    <div class="table-responsive mb-4">
        <table class="table table-bordered table-invoice align-middle mb-0">
            <thead>
                <tr>
                    <th class="ps-3">Deskripsi Produk</th>
                    <th class="text-center" style="width: 120px;">Jumlah</th>
                    <th class="text-end" style="width: 150px;">Harga Satuan</th>
                    <th class="pe-3 text-end" style="width: 160px;">Total</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td class="ps-3">
                        <strong class="text-dark d-block"><?= htmlspecialchars($order['product_name']) ?></strong>
                        <small class="text-muted">Bibit pepaya california indukan bersertifikat, garansi tumbuh & tahan hama.</small>
                    </td>
                    <td class="text-center fw-semibold">
                        <?= number_format($order['quantity']) ?> pohon
                    </td>
                    <td class="text-end">
                        Rp <?= number_format($order['price_per_item'], 0, ',', '.') ?>
                    </td>
                    <td class="pe-3 text-end fw-bold">
                        Rp <?= number_format($order['price_per_item'] * $order['quantity'], 0, ',', '.') ?>
                    </td>
                </tr>
            </tbody>
            <tfoot class="table-light">
                <tr>
                    <th colspan="3" class="text-end ps-3">Subtotal Produk:</th>
                    <td class="pe-3 text-end fw-semibold">Rp <?= number_format($order['price_per_item'] * $order['quantity'], 0, ',', '.') ?></td>
                </tr>
                <tr>
                    <th colspan="3" class="text-end ps-3">
                        Ongkos Kirim <?= !empty($order['shipping_distance_km']) ? '(' . number_format($order['shipping_distance_km'], 1) . ' km)' : '' ?>:
                    </th>
                    <td class="pe-3 text-end text-success fw-semibold">
                        <?= $order['shipping_cost'] > 0 ? 'Rp ' . number_format($order['shipping_cost'], 0, ',', '.') : 'Rp 0' ?>
                    </td>
                </tr>
                <tr class="table-success border-top border-2 border-success">
                    <th colspan="3" class="text-end ps-3 fs-6">TOTAL PEMBAYARAN:</th>
                    <td class="pe-3 text-end fw-bold text-success fs-5">Rp <?= number_format($order['total_price'], 0, ',', '.') ?></td>
                </tr>
            </tfoot>
        </table>
    </div>

    <!-- Catatan Penutup & Cap Resmi -->
    <div class="row align-items-center mt-5 pt-3 border-top">
        <div class="col-8">
            <small class="text-muted d-block mb-1">
                <strong>Catatan Pemeliharaan Awal:</strong>
            </small>
            <p class="small text-secondary mb-0" style="line-height: 1.5; font-size: 0.8rem;">
                Segera tempatkan bibit di area teduh selama 1-2 hari setelah sampai sebelum ditanam ke lahan terbuka. Siram secara rutin 2 kali sehari (pagi dan sore).
            </p>
        </div>
        <div class="col-4 text-center">
            <small class="text-muted d-block mb-4">Lombok Timur, <?= date('d M Y') ?><br>Pengelola BaleBibit,</small>
            <strong class="text-dark d-block" style="text-decoration: underline;">Muhammad Jamalullail</strong>
            <small class="text-muted">Owner & Spesialis Bibit Pepaya</small>
        </div>
    </div>
</div>

</body>
</html>
