<?php
/**
 * Halaman Terpadu: Manajemen Produk & Stok BaleBibit
 * Mengintegrasikan Katalog Produk dan Manajemen Persediaan Stok Bibit Pepaya.
 */

require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/../config/database.php';

$pageTitle = 'Manajemen Produk & Stok';
$currentPage = 'products';

$db = getDBConnection();
$message = '';
$messageType = '';

$adminUser = $currentAdminUser ?? 'admin';
$adminName = $currentAdminName ?? 'Administrator';

// Handle Actions (Produk & Stok)
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && $db) {
    $action = $_POST['action'] ?? '';

    // =========================================================
    // 1. TAMBAH / EDIT INFORMASI PRODUK
    // =========================================================
    if ($action === 'save_product') {
        $id = intval($_POST['id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $category = trim($_POST['category'] ?? 'Bibit Pepaya California');
        $price = intval($_POST['price'] ?? 0);
        $stock = intval($_POST['stock'] ?? 0);
        $unit = trim($_POST['unit'] ?? '/ pohon');
        $badge = trim($_POST['badge'] ?? '');
        $isFeatured = isset($_POST['is_featured']) ? 1 : 0;
        $featuresRaw = trim($_POST['features'] ?? '');
        $imageUrl = trim($_POST['image_url'] ?? '');

        if ($stock < 0) $stock = 0;

        // Generate slug
        $slug = strtolower(trim(preg_replace('/[^A-Za-z0-9-]+/', '-', $name)));
        if (empty($slug)) $slug = 'produk-' . time();

        // Fitur Unggulan ke JSON
        $featuresArray = array_filter(array_map('trim', explode("\n", $featuresRaw)));
        $featuresJson = json_encode(array_values($featuresArray));

        // Upload Gambar jika ada
        if (isset($_FILES['image_file']) && $_FILES['image_file']['error'] === UPLOAD_ERR_OK) {
            $file = $_FILES['image_file'];
            $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'])) {
                $newFileName = 'prod_' . time() . '_' . uniqid() . '.' . $ext;
                $target = __DIR__ . '/../assets/images/' . $newFileName;
                if (move_uploaded_file($file['tmp_name'], $target)) {
                    $imageUrl = 'assets/images/' . $newFileName;
                }
            }
        }

        if (empty($imageUrl)) {
            $imageUrl = 'https://placehold.co/600x400/27ae60/ffffff?text=' . urlencode($name);
        }

        if (empty($name) || $price <= 0) {
            $message = 'Nama paket bibit dan harga satuan wajib diisi.';
            $messageType = 'warning';
        } else {
            try {
                if ($id > 0) {
                    // Update Informasi Produk
                    $stmtOld = $db->prepare("SELECT stock, name FROM produk WHERE id = :id");
                    $stmtOld->execute([':id' => $id]);
                    $oldData = $stmtOld->fetch(PDO::FETCH_ASSOC);

                    $stmt = $db->prepare("
                        UPDATE produk SET
                            name = :name, slug = :slug, category = :category, price = :price, 
                            stock = :stock, unit = :unit, badge = :badge, is_featured = :is_featured, 
                            features = :features, image_url = :image_url
                        WHERE id = :id
                    ");
                    $stmt->execute([
                        ':name'        => $name,
                        ':slug'        => $slug,
                        ':category'    => $category,
                        ':price'       => $price,
                        ':stock'       => $stock,
                        ':unit'        => $unit,
                        ':badge'       => $badge ?: null,
                        ':is_featured' => $isFeatured,
                        ':features'    => $featuresJson,
                        ':image_url'   => $imageUrl,
                        ':id'          => $id
                    ]);

                    // Jika stok diedit melalui form produk, catat perubahan ke log
                    if ($oldData && intval($oldData['stock']) !== $stock) {
                        $prevSt = intval($oldData['stock']);
                        $diffSt = $stock - $prevSt;
                        $logType = ($diffSt >= 0) ? 'adjustment' : 'out';
                        $logStmt = $db->prepare("
                            INSERT INTO riwayat (jenis_riwayat, produk_id, tipe, jumlah, nilai_lama, nilai_baru, referensi, keterangan, diubah_oleh)
                            VALUES ('stok', :pid, :type, :qty, :prev, :curr, :ref, :note, :oleh)
                        ");
                        $logStmt->execute([
                            ':pid'  => $id,
                            ':type' => $logType,
                            ':qty'  => abs($diffSt),
                            ':prev' => (string) $prevSt,
                            ':curr' => (string) $stock,
                            ':ref'  => 'Admin (' . $adminUser . ')',
                            ':note' => 'Penyesuaian stok saat update data produk',
                            ':oleh' => $adminUser
                        ]);
                    }

                    $message = "Paket bibit <strong>" . htmlspecialchars($name) . "</strong> berhasil diperbarui.";
                    $messageType = 'success';
                } else {
                    // Tambah Produk Baru
                    $stmt = $db->prepare("
                        INSERT INTO produk (name, slug, category, price, stock, unit, badge, is_featured, features, image_url)
                        VALUES (:name, :slug, :category, :price, :stock, :unit, :badge, :is_featured, :features, :image_url)
                    ");
                    $stmt->execute([
                        ':name'        => $name,
                        ':slug'        => $slug,
                        ':category'    => $category,
                        ':price'       => $price,
                        ':stock'       => $stock,
                        ':unit'        => $unit,
                        ':badge'       => $badge ?: null,
                        ':is_featured' => $isFeatured,
                        ':features'    => $featuresJson,
                        ':image_url'   => $imageUrl
                    ]);
                    $newProdId = $db->lastInsertId();

                    // Log stok awal
                    if ($stock > 0) {
                        $logStmt = $db->prepare("
                            INSERT INTO riwayat (jenis_riwayat, produk_id, tipe, jumlah, nilai_lama, nilai_baru, referensi, keterangan, diubah_oleh)
                            VALUES ('stok', :pid, 'in', :qty, '0', :curr, :ref, :note, :oleh)
                        ");
                        $logStmt->execute([
                            ':pid'  => $newProdId,
                            ':qty'  => $stock,
                            ':curr' => (string) $stock,
                            ':ref'  => 'Admin (' . $adminUser . ')',
                            ':note' => 'Stok awal pendaftaran paket bibit baru',
                            ':oleh' => $adminUser
                        ]);
                    }

                    $message = "Paket bibit baru <strong>" . htmlspecialchars($name) . "</strong> berhasil ditambahkan.";
                    $messageType = 'success';
                }
            } catch (PDOException $e) {
                $message = 'Gagal menyimpan produk: ' . $e->getMessage();
                $messageType = 'danger';
            }
        }
    }

    // =========================================================
    // 2. HAPUS PRODUK
    // =========================================================
    if ($action === 'delete_product') {
        $id = intval($_POST['id'] ?? 0);
        if ($id > 0) {
            try {
                // Periksa apakah produk sudah memiliki pesanan terkait (Proteksi Relasi Database `detail_pesanan`)
                $chkOrder = $db->prepare("SELECT COUNT(*) FROM detail_pesanan WHERE produk_id = :id");
                $chkOrder->execute([':id' => $id]);
                $orderCount = intval($chkOrder->fetchColumn());

                if ($orderCount > 0) {
                    $message = "Produk ini tidak dapat dihapus karena telah tercatat dalam {$orderCount} pesanan pelanggan. Anda dapat mengosongkan stoknya (0) agar tidak dapat dipesan lagi.";
                    $messageType = 'warning';
                } else {
                    $stmtName = $db->prepare("SELECT name FROM produk WHERE id = :id");
                    $stmtName->execute([':id' => $id]);
                    $prodName = $stmtName->fetchColumn() ?: 'Produk';

                    $stmt = $db->prepare("DELETE FROM produk WHERE id = :id");
                    $stmt->execute([':id' => $id]);

                    $message = "Paket bibit <strong>" . htmlspecialchars($prodName) . "</strong> berhasil dihapus.";
                    $messageType = 'success';
                }
            } catch (PDOException $e) {
                $message = 'Gagal menghapus produk: ' . $e->getMessage();
                $messageType = 'danger';
            }
        }
    }

    // =========================================================
    // 3. MANAJEMEN STOK: TAMBAH STOK (Stok Masuk) (Syarat D.1)
    // =========================================================
    if ($action === 'add_stock') {
        $productId = intval($_POST['product_id'] ?? 0);
        $addQty = intval($_POST['add_quantity'] ?? 0);
        $note = trim($_POST['note'] ?? 'Pasokan bibit baru kebun');

        if ($productId <= 0 || $addQty <= 0) {
            $message = 'Jumlah penambahan stok bibit harus lebih dari 0.';
            $messageType = 'warning';
        } else {
            try {
                $db->beginTransaction();

                $stmt = $db->prepare("SELECT id, name, stock FROM produk WHERE id = :id FOR UPDATE");
                $stmt->execute([':id' => $productId]);
                $prod = $stmt->fetch();

                if ($prod) {
                    $prevStock = intval($prod['stock']);
                    $newStock = $prevStock + $addQty;

                    // Update stok produk
                    $upd = $db->prepare("UPDATE produk SET stock = :stock WHERE id = :id");
                    $upd->execute([':stock' => $newStock, ':id' => $productId]);

                    // Catat Log Riwayat
                    $log = $db->prepare("
                        INSERT INTO riwayat (jenis_riwayat, produk_id, tipe, jumlah, nilai_lama, nilai_baru, referensi, keterangan, diubah_oleh)
                        VALUES ('stok', :pid, 'in', :qty, :prev, :curr, :ref, :note, :oleh)
                    ");
                    $log->execute([
                        ':pid'  => $productId,
                        ':qty'  => $addQty,
                        ':prev' => (string) $prevStock,
                        ':curr' => (string) $newStock,
                        ':ref'  => 'Admin (' . $adminUser . ')',
                        ':note' => $note,
                        ':oleh' => $adminUser
                    ]);

                    $db->commit();
                    $message = "Berhasil menambahkan <strong>+{$addQty} pohon</strong> pada paket <strong>" . htmlspecialchars($prod['name']) . "</strong>. Total stok saat ini: <strong>{$newStock} unit</strong>.";
                    $messageType = 'success';
                } else {
                    $db->rollBack();
                    $message = 'Produk tidak ditemukan.';
                    $messageType = 'danger';
                }
            } catch (Exception $e) {
                if ($db->inTransaction()) $db->rollBack();
                $message = 'Gagal menambah stok: ' . $e->getMessage();
                $messageType = 'danger';
            }
        }
    }

    // =========================================================
    // 4. MANAJEMEN STOK: KURANGI STOK (Syarat D.2)
    // =========================================================
    if ($action === 'reduce_stock') {
        $productId = intval($_POST['product_id'] ?? 0);
        $reduceQty = intval($_POST['reduce_quantity'] ?? 0);
        $note = trim($_POST['note'] ?? 'Pengurangan stok bibit afkir / rusak / penjualan offline');

        if ($productId <= 0 || $reduceQty <= 0) {
            $message = 'Jumlah pengurangan stok harus lebih dari 0.';
            $messageType = 'warning';
        } else {
            try {
                $db->beginTransaction();

                $stmt = $db->prepare("SELECT id, name, stock FROM produk WHERE id = :id FOR UPDATE");
                $stmt->execute([':id' => $productId]);
                $prod = $stmt->fetch();

                if ($prod) {
                    $prevStock = intval($prod['stock']);

                    // Tolak jika melebihi stok yang tersedia (Syarat D.2)
                    if ($reduceQty > $prevStock) {
                        throw new Exception("Jumlah pengurangan ({$reduceQty} pohon) melebihi stok yang tersedia saat ini ({$prevStock} pohon).");
                    }

                    $newStock = $prevStock - $reduceQty;

                    // Update produk
                    $upd = $db->prepare("UPDATE produk SET stock = :stock WHERE id = :id");
                    $upd->execute([':stock' => $newStock, ':id' => $productId]);

                    // Catat Log Riwayat
                    $log = $db->prepare("
                        INSERT INTO riwayat (jenis_riwayat, produk_id, tipe, jumlah, nilai_lama, nilai_baru, referensi, keterangan, diubah_oleh)
                        VALUES ('stok', :pid, 'out', :qty, :prev, :curr, :ref, :note, :oleh)
                    ");
                    $log->execute([
                        ':pid'  => $productId,
                        ':qty'  => $reduceQty,
                        ':prev' => (string) $prevStock,
                        ':curr' => (string) $newStock,
                        ':ref'  => 'Admin (' . $adminUser . ')',
                        ':note' => $note,
                        ':oleh' => $adminUser
                    ]);

                    $db->commit();
                    $message = "Berhasil mengurangi <strong>-{$reduceQty} pohon</strong> dari paket <strong>" . htmlspecialchars($prod['name']) . "</strong>. Sisa stok saat ini: <strong>{$newStock} unit</strong>.";
                    $messageType = 'success';
                } else {
                    $db->rollBack();
                    $message = 'Produk tidak ditemukan.';
                    $messageType = 'danger';
                }
            } catch (Exception $e) {
                if ($db->inTransaction()) $db->rollBack();
                $message = 'Pengurangan stok ditolak: ' . $e->getMessage();
                $messageType = 'danger';
            }
        }
    }

    // =========================================================
    // 5. MANAJEMEN STOK: EDIT / KOREKSI FISIK STOK (Syarat D.3)
    // =========================================================
    if ($action === 'edit_stock') {
        $productId = intval($_POST['product_id'] ?? 0);
        $newStock = intval($_POST['new_stock'] ?? 0);
        $note = trim($_POST['note'] ?? 'Koreksi penyesuaian stok fisik kebun (stok opname)');

        if ($productId <= 0 || $newStock < 0) {
            $message = 'Jumlah stok fisik tidak boleh bernilai negatif.';
            $messageType = 'danger';
        } else {
            try {
                $db->beginTransaction();

                $stmt = $db->prepare("SELECT id, name, stock FROM produk WHERE id = :id FOR UPDATE");
                $stmt->execute([':id' => $productId]);
                $prod = $stmt->fetch();

                if ($prod) {
                    $prevStock = intval($prod['stock']);
                    $diff = $newStock - $prevStock;

                    // Update produk
                    $upd = $db->prepare("UPDATE produk SET stock = :stock WHERE id = :id");
                    $upd->execute([':stock' => $newStock, ':id' => $productId]);

                    // Catat Log Riwayat
                    $logType = ($diff >= 0) ? 'adjustment' : 'out';
                    $log = $db->prepare("
                        INSERT INTO riwayat (jenis_riwayat, produk_id, tipe, jumlah, nilai_lama, nilai_baru, referensi, keterangan, diubah_oleh)
                        VALUES ('stok', :pid, :type, :qty, :prev, :curr, :ref, :note, :oleh)
                    ");
                    $log->execute([
                        ':pid'  => $productId,
                        ':type' => $logType,
                        ':qty'  => abs($diff),
                        ':prev' => (string) $prevStock,
                        ':curr' => (string) $newStock,
                        ':ref'  => 'Admin (' . $adminUser . ')',
                        ':note' => $note . " (Ubah dari {$prevStock} ke {$newStock})",
                        ':oleh' => $adminUser
                    ]);

                    $db->commit();
                    $message = "Stok untuk paket <strong>" . htmlspecialchars($prod['name']) . "</strong> berhasil disesuaikan menjadi <strong>{$newStock} pohon</strong>.";
                    $messageType = 'success';
                } else {
                    $db->rollBack();
                    $message = 'Produk tidak ditemukan.';
                    $messageType = 'danger';
                }
            } catch (Exception $e) {
                if ($db->inTransaction()) $db->rollBack();
                $message = 'Gagal menyesuaikan stok: ' . $e->getMessage();
                $messageType = 'danger';
            }
        }
    }
}

// =========================================================
// QUERY DATA PRODUK & RINGKASAN STOK (Syarat G)
// =========================================================
$products = [];
$stockLogs = [];
$kpi = [
    'total_stock' => 0,
    'available_count' => 0,
    'low_count' => 0,
    'empty_count' => 0
];

if ($db) {
    try {
        $stmt = $db->query("SELECT * FROM produk ORDER BY id ASC");
        $products = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($products as $p) {
            $st = intval($p['stock']);
            $kpi['total_stock'] += $st;
            if ($st > 5) {
                $kpi['available_count']++;
            } elseif ($st >= 1 && $st <= 5) {
                $kpi['low_count']++;
            } else {
                $kpi['empty_count']++;
            }
        }

        // Ambil 30 Log Stok Terakhir dari tabel `riwayat`
        $stmtLogs = $db->query("
            SELECT sl.id,
                   sl.produk_id AS product_id,
                   sl.tipe AS type,
                   sl.jumlah AS quantity,
                   sl.nilai_lama AS previous_stock,
                   sl.nilai_baru AS current_stock,
                   sl.referensi AS reference,
                   sl.keterangan AS note,
                   sl.created_at,
                   p.name AS product_name
            FROM riwayat sl
            LEFT JOIN produk p ON sl.produk_id = p.id
            WHERE sl.jenis_riwayat = 'stok'
            ORDER BY sl.created_at DESC, sl.id DESC
            LIMIT 30
        ");
        $stockLogs = $stmtLogs->fetchAll(PDO::FETCH_ASSOC);

    } catch (PDOException $e) {
        $message = 'Gagal memuat data: ' . $e->getMessage();
        $messageType = 'danger';
    }
}

require_once __DIR__ . '/components/header.php';
require_once __DIR__ . '/components/sidebar.php';
?>

<div class="main-wrapper">
    <?php require_once __DIR__ . '/components/navbar.php'; ?>

    <div class="content-area">
        <!-- Notifikasi Pesan -->
        <?php if (!empty($message)): ?>
            <div class="alert alert-<?= $messageType ?> alert-dismissible fade show mb-4 shadow-sm" role="alert">
                <i class="fas <?= $messageType === 'success' ? 'fa-check-circle text-success' : ($messageType === 'warning' ? 'fa-exclamation-triangle text-warning' : 'fa-times-circle text-danger') ?> me-2"></i>
                <?= $message ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <!-- Header Halaman Terpadu -->
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">
            <div>
                <h4 class="fw-bold mb-1" style="color: var(--bb-dark);">
                    <i class="fas fa-boxes-stacked text-success me-2"></i>Manajemen Produk & Stok
                </h4>
                <p class="text-muted small mb-0">
                    Kelola informasi katalog paket bibit pepaya, pembaruan harga, dan seluruh persediaan stok fisik secara terpadu.
                </p>
            </div>
            <div class="d-flex gap-2">
                <button class="btn btn-success d-flex align-items-center gap-2 shadow-sm" data-bs-toggle="modal" data-bs-target="#productModal" onclick="resetProductForm()">
                    <i class="fas fa-plus-circle"></i> <span class="fw-semibold">Tambah Paket Bibit</span>
                </button>
            </div>
        </div>

        <!-- Ringkasan Informasi Stok (Syarat G) -->
        <div class="row g-3 mb-4">
            <!-- 1. Total Seluruh Stok Fisik -->
            <div class="col-sm-6 col-xl-3">
                <div class="stat-card d-flex align-items-center justify-content-between border-start border-4 border-primary">
                    <div>
                        <span class="text-muted small fw-semibold">Total Seluruh Stok Fisik</span>
                        <h3 class="fw-bold mb-0 text-dark mt-1"><?= number_format($kpi['total_stock'], 0, ',', '.') ?> <small class="fs-6 fw-normal text-muted">Pohon</small></h3>
                        <span class="small text-muted"><i class="fas fa-layer-group me-1"></i>Seluruh paket bibit</span>
                    </div>
                    <div class="stat-icon bg-primary-subtle text-primary">
                        <i class="fas fa-boxes-stacked"></i>
                    </div>
                </div>
            </div>

            <!-- 2. Stok Tersedia (> 5) -->
            <div class="col-sm-6 col-xl-3">
                <div class="stat-card d-flex align-items-center justify-content-between border-start border-4 border-success">
                    <div>
                        <span class="text-muted small fw-semibold">Paket Tersedia (> 5)</span>
                        <h3 class="fw-bold mb-0 text-success mt-1"><?= $kpi['available_count'] ?> <small class="fs-6 fw-normal text-muted">Paket</small></h3>
                        <span class="small text-success"><i class="fas fa-check-circle me-1"></i>Siap dipesan</span>
                    </div>
                    <div class="stat-icon bg-success-subtle text-success">
                        <i class="fas fa-check-double"></i>
                    </div>
                </div>
            </div>

            <!-- 3. Stok Menipis (1 - 5) -->
            <div class="col-sm-6 col-xl-3">
                <div class="stat-card d-flex align-items-center justify-content-between border-start border-4 border-warning">
                    <div>
                        <span class="text-muted small fw-semibold">Stok Menipis (1–5)</span>
                        <h3 class="fw-bold mb-0 text-warning mt-1"><?= $kpi['low_count'] ?> <small class="fs-6 fw-normal text-muted">Paket</small></h3>
                        <span class="small text-warning"><i class="fas fa-exclamation-triangle me-1"></i>Perlu restock</span>
                    </div>
                    <div class="stat-icon bg-warning-subtle text-warning">
                        <i class="fas fa-exclamation"></i>
                    </div>
                </div>
            </div>

            <!-- 4. Stok Habis (0) -->
            <div class="col-sm-6 col-xl-3">
                <div class="stat-card d-flex align-items-center justify-content-between border-start border-4 border-danger">
                    <div>
                        <span class="text-muted small fw-semibold">Stok Habis (0)</span>
                        <h3 class="fw-bold mb-0 text-danger mt-1"><?= $kpi['empty_count'] ?> <small class="fs-6 fw-normal text-muted">Paket</small></h3>
                        <span class="small text-danger"><i class="fas fa-ban me-1"></i>Checkout ditutup</span>
                    </div>
                    <div class="stat-icon bg-danger-subtle text-danger">
                        <i class="fas fa-times-circle"></i>
                    </div>
                </div>
            </div>
        </div>

        <!-- TABEL PRODUK & MANAJEMEN STOK TERPADU (Syarat B, C, D, E) -->
        <div class="card-custom mb-4">
            <div class="card-header-custom d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div class="d-flex align-items-center gap-2">
                    <h6 class="mb-0 fw-bold"><i class="fas fa-seedling text-success me-2"></i>Daftar Katalog Produk & Persediaan Stok</h6>
                    <span class="badge bg-light text-secondary border"><?= count($products) ?> Paket Terdaftar</span>
                </div>
                <span class="badge bg-success-subtle text-success border border-success">
                    <i class="fas fa-sync-alt me-1"></i>Data Terupdate Otomatis
                </span>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light small">
                        <tr>
                            <th style="width: 70px;">Gambar</th>
                            <th>Nama Paket Bibit</th>
                            <th>Harga Satuan</th>
                            <th class="text-center" style="width: 140px;">Stok Tersedia</th>
                            <th style="width: 130px;">Status Stok</th>
                            <th>Fitur Unggulan</th>
                            <th>Badge / Label</th>
                            <th class="text-center" style="width: 250px;">Aksi Pengelolaan</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($products)): ?>
                            <tr>
                                <td colspan="8" class="text-center py-5 text-muted">
                                    <i class="fas fa-seedling fs-1 text-muted d-block mb-2"></i>
                                    Belum ada data paket bibit di database. Klik tombol <strong>Tambah Paket Bibit</strong> untuk memulai.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($products as $p): ?>
                                <?php
                                    $st = intval($p['stock'] ?? 0);
                                    $feats = json_decode($p['features'] ?? '[]', true);
                                    if (!is_array($feats)) $feats = explode("\n", $p['features'] ?? '');
                                    $imgSrc = str_starts_with($p['image_url'] ?? '', 'http') ? $p['image_url'] : '../' . ($p['image_url'] ?? 'assets/images/panen-1.jpg');

                                    // Status Ketersediaan Otomatis (Syarat E)
                                    if ($st > 5) {
                                        $stockStatusBadge = '<span class="badge bg-success-subtle text-success border border-success px-2 py-1"><i class="fas fa-check-circle me-1"></i>Tersedia</span>';
                                        $stockTextClass = 'text-success';
                                    } elseif ($st >= 1 && $st <= 5) {
                                        $stockStatusBadge = '<span class="badge bg-warning-subtle text-warning-emphasis border border-warning px-2 py-1"><i class="fas fa-exclamation-triangle me-1"></i>Stok Menipis</span>';
                                        $stockTextClass = 'text-warning';
                                    } else {
                                        $stockStatusBadge = '<span class="badge bg-danger-subtle text-danger border border-danger px-2 py-1"><i class="fas fa-ban me-1"></i>Stok Habis</span>';
                                        $stockTextClass = 'text-danger';
                                    }
                                ?>
                                <tr>
                                    <!-- 1. Gambar Produk -->
                                    <td>
                                        <img src="<?= htmlspecialchars($imgSrc) ?>" alt="Thumb" class="rounded border shadow-sm" style="width: 58px; height: 48px; object-fit: cover;">
                                    </td>

                                    <!-- 2. Nama Paket Bibit -->
                                    <td>
                                        <div class="fw-bold text-dark fs-6"><?= htmlspecialchars($p['name']) ?></div>
                                        <small class="text-muted"><?= htmlspecialchars($p['category'] ?? 'Bibit Pepaya California') ?></small>
                                        <?php if (!empty($p['is_featured'])): ?>
                                            <span class="badge bg-primary-subtle text-primary border border-primary ms-1" style="font-size: 10px;">
                                                <i class="fas fa-star me-1"></i>Unggulan
                                            </span>
                                        <?php endif; ?>
                                    </td>

                                    <!-- 3. Harga Satuan -->
                                    <td>
                                        <span class="fw-bold text-dark fs-6">Rp <?= number_format($p['price'], 0, ',', '.') ?></span>
                                        <small class="text-muted d-block"><?= htmlspecialchars($p['unit'] ?? '/ pohon') ?></small>
                                    </td>

                                    <!-- 4. Stok Tersedia (Menonjol Syarat B) -->
                                    <td class="text-center">
                                        <span class="fs-4 fw-bold <?= $stockTextClass ?>">
                                            <?= number_format($st, 0, ',', '.') ?>
                                        </span>
                                        <small class="text-muted d-block">pohon</small>
                                    </td>

                                    <!-- 5. Status Ketersediaan Stok -->
                                    <td>
                                        <?= $stockStatusBadge ?>
                                    </td>

                                    <!-- 6. Fitur Unggulan -->
                                    <td>
                                        <ul class="list-unstyled mb-0 small text-secondary">
                                            <?php foreach (array_slice($feats, 0, 2) as $f): ?>
                                                <?php if (!empty(trim($f))): ?>
                                                    <li><i class="fas fa-check text-success me-1"></i> <?= htmlspecialchars(strip_tags($f)) ?></li>
                                                <?php endif; ?>
                                            <?php endforeach; ?>
                                        </ul>
                                    </td>

                                    <!-- 7. Badge / Label -->
                                    <td>
                                        <?php if (!empty($p['badge'])): ?>
                                            <span class="badge bg-warning text-dark px-2 py-1"><?= htmlspecialchars($p['badge']) ?></span>
                                        <?php else: ?>
                                            <span class="text-muted small">-</span>
                                        <?php endif; ?>
                                    </td>

                                    <!-- 8. Aksi Pengelolaan Terpadu (Syarat C & D) -->
                                    <td class="text-center">
                                        <div class="d-flex flex-column gap-1">
                                            <!-- Sub-Aksi 1: Manajemen Stok (Tambah, Kurangi, Koreksi) -->
                                            <div class="btn-group btn-group-sm w-100" role="group">
                                                <!-- Tambah Stok (+) -->
                                                <button type="button" class="btn btn-outline-success fw-semibold" onclick="openAddStockModal(<?= $p['id'] ?>, '<?= htmlspecialchars($p['name'], ENT_QUOTES) ?>', <?= $st ?>)" title="Tambah Pasokan Stok Baru (+)">
                                                    <i class="fas fa-plus"></i> Tambah
                                                </button>
                                                <!-- Kurangi Stok (-) -->
                                                <button type="button" class="btn btn-outline-danger fw-semibold" onclick="openReduceStockModal(<?= $p['id'] ?>, '<?= htmlspecialchars($p['name'], ENT_QUOTES) ?>', <?= $st ?>)" title="Kurangi Stok (Bibit Afkir / Rusak / Penjualan Langsung)">
                                                    <i class="fas fa-minus"></i> Kurang
                                                </button>
                                                <!-- Edit / Koreksi Stok Fisik -->
                                                <button type="button" class="btn btn-outline-primary fw-semibold" onclick="openEditStockModal(<?= $p['id'] ?>, '<?= htmlspecialchars($p['name'], ENT_QUOTES) ?>', <?= $st ?>)" title="Koreksi Nilai Stok Fisik (Stok Opname)">
                                                    <i class="fas fa-sliders-h"></i> Koreksi
                                                </button>
                                            </div>

                                            <!-- Sub-Aksi 2: Kelola Info Produk (Edit Info & Hapus) -->
                                            <div class="d-flex gap-1 justify-content-center mt-1">
                                                <button type="button" class="btn btn-sm btn-light border text-secondary px-2 py-1 w-50" onclick='editProduct(<?= json_encode($p) ?>)' title="Edit Informasi & Gambar Produk">
                                                    <i class="fas fa-edit me-1 text-primary"></i> Edit Info
                                                </button>
                                                <button type="button" class="btn btn-sm btn-light border text-danger px-2 py-1 w-50" onclick="confirmDeleteProduct(<?= $p['id'] ?>, '<?= htmlspecialchars($p['name'], ENT_QUOTES) ?>')" title="Hapus Produk">
                                                    <i class="fas fa-trash-alt me-1 text-danger"></i> Hapus
                                                </button>
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- RIWAYAT LOG STOK (Syarat D.4 - Fitur Sembunyikan & Buka) -->
        <div class="card-custom mb-4">
            <div class="card-header-custom d-flex justify-content-between align-items-center flex-wrap gap-2" style="cursor: pointer;" onclick="if(event.target.closest('#toggleStockLogBtn') === null) document.getElementById('toggleStockLogBtn').click();">
                <div class="d-flex align-items-center gap-2">
                    <h6 class="mb-0 fw-bold"><i class="fas fa-history text-secondary me-2"></i>Riwayat Log Stok (Stok Masuk & Stok Keluar)</h6>
                    <span class="badge bg-light text-secondary border"><?= count($stockLogs) ?> Catatan</span>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <span class="small text-muted d-none d-md-inline">30 Catatan Terakhir</span>
                    <button type="button" class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1" id="toggleStockLogBtn" data-bs-toggle="collapse" data-bs-target="#stockLogCollapse" aria-expanded="true" aria-controls="stockLogCollapse" title="Sembunyikan atau Buka Riwayat Histori Stok">
                        <span id="stockLogBtnText">Sembunyikan</span>
                        <i class="fas fa-chevron-up ms-1" id="stockLogBtnIcon"></i>
                    </button>
                </div>
            </div>

            <div id="stockLogCollapse" class="collapse show">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 small">
                        <thead class="table-light">
                            <tr>
                                <th>Waktu & Tanggal</th>
                                <th>Nama Paket Bibit</th>
                                <th>Jenis Perubahan</th>
                                <th>Jumlah</th>
                                <th>Stok Sebelum &rarr; Sesudah</th>
                                <th>Referensi & Administrator</th>
                                <th>Catatan Transaksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($stockLogs)): ?>
                                <tr>
                                    <td colspan="7" class="text-center py-4 text-muted">Belum ada riwayat pergerakan stok bibit.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($stockLogs as $log): ?>
                                    <?php
                                        $logTypeBadge = match($log['type']) {
                                            'in' => '<span class="badge bg-success-subtle text-success border border-success"><i class="fas fa-arrow-down me-1"></i>Stok Masuk (+)</span>',
                                            'out' => '<span class="badge bg-danger-subtle text-danger border border-danger"><i class="fas fa-arrow-up me-1"></i>Stok Keluar (-)</span>',
                                            'adjustment' => '<span class="badge bg-info-subtle text-info-emphasis border border-info"><i class="fas fa-sync-alt me-1"></i>Penyesuaian</span>',
                                            default => '<span class="badge bg-secondary">Lainnya</span>'
                                        };
                                    ?>
                                    <tr>
                                        <td>
                                            <span class="text-dark fw-semibold"><?= date('d M Y', strtotime($log['created_at'])) ?></span><br>
                                            <small class="text-muted"><i class="far fa-clock me-1"></i><?= date('H:i:s', strtotime($log['created_at'])) ?> WITA</small>
                                        </td>
                                        <td>
                                            <span class="fw-bold text-dark"><?= htmlspecialchars($log['product_name'] ?? 'Produk #' . $log['product_id']) ?></span>
                                        </td>
                                        <td>
                                            <?= $logTypeBadge ?>
                                        </td>
                                        <td>
                                            <span class="fw-bold fs-6 <?= $log['type'] === 'in' ? 'text-success' : ($log['type'] === 'out' ? 'text-danger' : 'text-primary') ?>">
                                                <?= $log['type'] === 'in' ? '+' : ($log['type'] === 'out' ? '-' : '±') ?><?= number_format($log['quantity']) ?>
                                            </span>
                                            <small class="text-muted">unit</small>
                                        </td>
                                        <td>
                                            <span class="text-secondary"><?= number_format($log['previous_stock']) ?></span>
                                            <i class="fas fa-arrow-right mx-1 text-muted small"></i>
                                            <strong class="text-dark"><?= number_format($log['current_stock']) ?></strong>
                                        </td>
                                        <td>
                                            <span class="badge bg-light text-dark border font-monospace"><?= htmlspecialchars($log['reference'] ?? 'System') ?></span>
                                        </td>
                                        <td>
                                            <span class="d-block text-secondary"><?= htmlspecialchars($log['note'] ?? '-') ?></span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

    </div> <!-- End content-area -->

    <!-- ========================================================= -->
    <!-- MODAL 1: TAMBAH & EDIT INFORMASI PRODUK (Syarat C) -->
    <!-- ========================================================= -->
    <div class="modal fade" id="productModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <form method="POST" action="products.php" enctype="multipart/form-data">
                    <input type="hidden" name="action" value="save_product">
                    <input type="hidden" name="id" id="prodId" value="0">

                    <div class="modal-header bg-light">
                        <h5 class="modal-title fw-bold" id="modalTitle">
                            <i class="fas fa-plus-circle text-success me-2"></i>Tambah Paket Bibit Baru
                        </h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>

                    <div class="modal-body row g-3">
                        <div class="col-md-7">
                            <label class="form-label fw-semibold">Nama Paket Bibit <span class="text-danger">*</span></label>
                            <input type="text" name="name" id="prodName" class="form-control" required placeholder="Contoh: Pilihan Super California">
                        </div>
                        <div class="col-md-5">
                            <label class="form-label fw-semibold">Kategori</label>
                            <input type="text" name="category" id="prodCategory" class="form-control" value="Bibit Pepaya California" required>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Harga Satuan (Rp) <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <span class="input-group-text">Rp</span>
                                <input type="number" name="price" id="prodPrice" class="form-control" required placeholder="Contoh: 2500" min="100">
                            </div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Stok Bibit (Pohon) <span class="text-danger">*</span></label>
                            <input type="number" name="stock" id="prodStock" class="form-control" min="0" value="100" required>
                            <small class="text-muted" id="prodStockHelp">Stok awal bibit fisik tersedia.</small>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Satuan</label>
                            <input type="text" name="unit" id="prodUnit" class="form-control" value="/ pohon">
                        </div>

                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Label Badge (Opsional)</label>
                            <input type="text" name="badge" id="prodBadge" class="form-control" placeholder="Contoh: Terlaris / Promo / Rekomendasi">
                        </div>
                        <div class="col-md-6 d-flex align-items-center pt-3">
                            <div class="form-check form-switch mt-2">
                                <input class="form-check-input" type="checkbox" name="is_featured" id="prodFeatured" value="1">
                                <label class="form-check-label fw-semibold" for="prodFeatured">Tandai Sebagai Paket Unggulan (Featured)</label>
                            </div>
                        </div>

                        <div class="col-12">
                            <label class="form-label fw-semibold">Fitur Unggulan (Tulis per baris)</label>
                            <textarea name="features" id="prodFeatures" class="form-control" rows="3" placeholder="Bibit indukan bersertifikasi&#10;Siap tanam tinggi 20-30 cm&#10;Tahan serangan hama"></textarea>
                            <small class="text-muted">Setiap baris baru akan menjadi 1 poin centang pada kartu produk.</small>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label fw-semibold">URL Gambar Produk</label>
                            <input type="text" name="image_url" id="prodImageUrl" class="form-control" placeholder="assets/images/panen-1.jpg atau https://...">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Atau Unggah File Gambar</label>
                            <input type="file" name="image_file" class="form-control" accept="image/*">
                        </div>
                    </div>

                    <div class="modal-footer bg-light">
                        <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-success fw-semibold">
                            <i class="fas fa-save me-1"></i> Simpan Data Produk
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- ========================================================= -->
    <!-- MODAL 2: TAMBAH PASOKAN STOK (Stok Masuk) (Syarat D.1) -->
    <!-- ========================================================= -->
    <div class="modal fade" id="addStockModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="POST" action="products.php">
                    <input type="hidden" name="action" value="add_stock">
                    <input type="hidden" name="product_id" id="addStockProdId" value="0">

                    <div class="modal-header bg-success text-white">
                        <h5 class="modal-title fw-bold"><i class="fas fa-plus-circle me-1"></i> Tambah Pasokan Stok Masuk</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                    </div>

                    <div class="modal-body">
                        <div class="p-3 mb-3 bg-light rounded-3 border">
                            <div class="small text-muted mb-1">Paket Bibit Tujuan:</div>
                            <h5 class="fw-bold text-dark mb-1" id="addStockProdName">-</h5>
                            <span class="text-muted small">Stok saat ini: <strong class="text-success" id="addStockCurrent">-</strong> pohon</span>
                        </div>

                        <div class="mb-3">
                            <label for="addQuantity" class="form-label fw-semibold">Jumlah Bibit Tambahan (Pohon) <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <input type="number" name="add_quantity" id="addQuantity" class="form-control form-control-lg" min="1" placeholder="Contoh: 100" required>
                                <span class="input-group-text">Pohon</span>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="addNote" class="form-label fw-semibold">Catatan Pasokan / Sumber Stok</label>
                            <input type="text" name="note" id="addNote" class="form-control" placeholder="Contoh: Pasokan semai kebun blok B" value="Pasokan bibit baru kebun">
                        </div>
                    </div>

                    <div class="modal-footer bg-light">
                        <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-success fw-semibold">
                            <i class="fas fa-check-circle me-1"></i> Konfirmasi Tambah Stok
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- ========================================================= -->
    <!-- MODAL 3: KURANGI STOK (Syarat D.2) -->
    <!-- ========================================================= -->
    <div class="modal fade" id="reduceStockModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="POST" action="products.php" id="formReduceStock">
                    <input type="hidden" name="action" value="reduce_stock">
                    <input type="hidden" name="product_id" id="reduceStockProdId" value="0">

                    <div class="modal-header bg-danger text-white">
                        <h5 class="modal-title fw-bold"><i class="fas fa-minus-circle me-1"></i> Kurangi Jumlah Stok</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                    </div>

                    <div class="modal-body">
                        <div class="p-3 mb-3 bg-light rounded-3 border">
                            <div class="small text-muted mb-1">Paket Bibit:</div>
                            <h5 class="fw-bold text-dark mb-1" id="reduceStockProdName">-</h5>
                            <span class="text-muted small">Stok maksimal yang dapat dikurangi: <strong class="text-danger" id="reduceStockCurrentMax">-</strong> pohon</span>
                        </div>

                        <div class="mb-3">
                            <label for="reduceQuantity" class="form-label fw-semibold">Jumlah Pengurangan (Pohon) <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <input type="number" name="reduce_quantity" id="reduceQuantity" class="form-control form-control-lg" min="1" max="0" placeholder="Contoh: 10" required oninput="validateReduceQty(this)">
                                <span class="input-group-text">Pohon</span>
                            </div>
                            <div id="reduceWarning" class="small text-danger mt-1 fw-semibold" style="display: none;"></div>
                        </div>

                        <div class="mb-3">
                            <label for="reduceNote" class="form-label fw-semibold">Alasan Pengurangan <span class="text-danger">*</span></label>
                            <input type="text" name="note" id="reduceNote" class="form-control" placeholder="Contoh: Bibit afkir / busuk batang / penjualan kebun offline" required>
                        </div>
                    </div>

                    <div class="modal-footer bg-light">
                        <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-danger fw-semibold" id="btnSubmitReduce">
                            <i class="fas fa-minus-circle me-1"></i> Kurangi Stok Sekarang
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- ========================================================= -->
    <!-- MODAL 4: EDIT / KOREKSI STOK FISIK (Syarat D.3) -->
    <!-- ========================================================= -->
    <div class="modal fade" id="editStockModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="POST" action="products.php">
                    <input type="hidden" name="action" value="edit_stock">
                    <input type="hidden" name="product_id" id="editStockProdId" value="0">

                    <div class="modal-header bg-primary text-white">
                        <h5 class="modal-title fw-bold"><i class="fas fa-sliders-h me-1"></i> Koreksi Nilai Stok Fisik (Opname)</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                    </div>

                    <div class="modal-body">
                        <div class="p-3 mb-3 bg-light rounded-3 border">
                            <div class="small text-muted mb-1">Paket Bibit:</div>
                            <h5 class="fw-bold text-dark mb-1" id="editStockProdName">-</h5>
                            <span class="text-muted small">Stok tercatat saat ini: <strong class="text-dark" id="editStockCurrent">-</strong> unit</span>
                        </div>

                        <div class="mb-3">
                            <label for="newStock" class="form-label fw-semibold">Nilai Stok Fisik Terbaru (Pohon) <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <input type="number" name="new_stock" id="newStock" class="form-control form-control-lg" min="0" required>
                                <span class="input-group-text">Pohon</span>
                            </div>
                            <small class="text-muted">Masukkan 0 jika seluruh bibit telah habis.</small>
                        </div>

                        <div class="mb-3">
                            <label for="editNote" class="form-label fw-semibold">Alasan Penyesuaian / Keterangan Opname <span class="text-danger">*</span></label>
                            <input type="text" name="note" id="editNote" class="form-control" placeholder="Contoh: Stok opname kebun fisik mingguan" value="Stok opname fisik kebun" required>
                        </div>
                    </div>

                    <div class="modal-footer bg-light">
                        <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-primary fw-semibold">
                            <i class="fas fa-save me-1"></i> Simpan Hasil Koreksi
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- ========================================================= -->
    <!-- MODAL 5: KONFIRMASI HAPUS PRODUK (Syarat C) -->
    <!-- ========================================================= -->
    <div class="modal fade" id="deleteProductModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="POST" action="products.php">
                    <input type="hidden" name="action" value="delete_product">
                    <input type="hidden" name="id" id="deleteProdId" value="0">

                    <div class="modal-header bg-danger text-white">
                        <h5 class="modal-title fw-bold"><i class="fas fa-exclamation-triangle me-1"></i> Konfirmasi Hapus Produk</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                    </div>

                    <div class="modal-body text-center py-4">
                        <i class="fas fa-trash-alt text-danger fs-1 mb-3"></i>
                        <h5 class="fw-bold mb-2">Hapus Paket Bibit Ini?</h5>
                        <p class="text-muted mb-0">
                            Anda akan menghapus paket: <strong class="text-dark" id="deleteProdName">-</strong>.<br>
                            Tindakan ini tidak dapat dibatalkan.
                        </p>
                    </div>

                    <div class="modal-footer bg-light justify-content-center">
                        <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-danger fw-semibold">
                            <i class="fas fa-trash-alt me-1"></i> Ya, Hapus Produk
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- ========================================================= -->
    <!-- SCRIPT LOGIKA FORM & TOGGLE -->
    <!-- ========================================================= -->
    <script>
        // 1. Reset Form Tambah Produk Baru
        function resetProductForm() {
            document.getElementById('modalTitle').innerHTML = '<i class="fas fa-plus-circle text-success me-2"></i>Tambah Paket Bibit Baru';
            document.getElementById('prodId').value = '0';
            document.getElementById('prodName').value = '';
            document.getElementById('prodCategory').value = 'Bibit Pepaya California';
            document.getElementById('prodPrice').value = '';
            document.getElementById('prodStock').value = '100';
            document.getElementById('prodStockHelp').innerText = 'Stok awal bibit fisik tersedia.';
            document.getElementById('prodUnit').value = '/ pohon';
            document.getElementById('prodBadge').value = '';
            document.getElementById('prodFeatured').checked = false;
            document.getElementById('prodFeatures').value = '';
            document.getElementById('prodImageUrl').value = '';
        }

        // 2. Isi Form Edit Informasi Produk
        function editProduct(prod) {
            document.getElementById('modalTitle').innerHTML = '<i class="fas fa-edit text-primary me-2"></i>Edit Informasi: ' + prod.name;
            document.getElementById('prodId').value = prod.id;
            document.getElementById('prodName').value = prod.name;
            document.getElementById('prodCategory').value = prod.category || 'Bibit Pepaya California';
            document.getElementById('prodPrice').value = prod.price;
            document.getElementById('prodStock').value = prod.stock || 0;
            document.getElementById('prodStockHelp').innerText = 'Nilai stok fisik saat ini.';
            document.getElementById('prodUnit').value = prod.unit || '/ pohon';
            document.getElementById('prodBadge').value = prod.badge || '';
            document.getElementById('prodFeatured').checked = (parseInt(prod.is_featured) === 1);

            let feats = prod.features;
            try {
                let parsed = JSON.parse(prod.features);
                if (Array.isArray(parsed)) feats = parsed.join('\n');
            } catch (e) {}
            document.getElementById('prodFeatures').value = feats;
            document.getElementById('prodImageUrl').value = prod.image_url || '';

            const modal = new bootstrap.Modal(document.getElementById('productModal'));
            modal.show();
        }

        // 3. Buka Modal Tambah Stok
        function openAddStockModal(id, name, currentStock) {
            document.getElementById('addStockProdId').value = id;
            document.getElementById('addStockProdName').innerText = name;
            document.getElementById('addStockCurrent').innerText = Number(currentStock).toLocaleString('id-ID');
            document.getElementById('addQuantity').value = '';
            new bootstrap.Modal(document.getElementById('addStockModal')).show();
        }

        // 4. Buka Modal Kurangi Stok (Syarat D.2)
        function openReduceStockModal(id, name, currentStock) {
            document.getElementById('reduceStockProdId').value = id;
            document.getElementById('reduceStockProdName').innerText = name;
            document.getElementById('reduceStockCurrentMax').innerText = Number(currentStock).toLocaleString('id-ID');
            
            const input = document.getElementById('reduceQuantity');
            input.value = '';
            input.max = currentStock;
            
            const warn = document.getElementById('reduceWarning');
            warn.style.display = 'none';
            warn.innerText = '';
            document.getElementById('btnSubmitReduce').disabled = (currentStock <= 0);

            if (currentStock <= 0) {
                warn.style.display = 'block';
                warn.innerText = 'Stok saat ini sudah 0 (Habis), tidak dapat dikurangi lagi.';
            }

            new bootstrap.Modal(document.getElementById('reduceStockModal')).show();
        }

        // Validasi Real-time Input Pengurangan Stok
        function validateReduceQty(el) {
            const val = parseInt(el.value, 10);
            const max = parseInt(el.max, 10);
            const warn = document.getElementById('reduceWarning');
            const submitBtn = document.getElementById('btnSubmitReduce');

            if (val > max) {
                warn.style.display = 'block';
                warn.innerText = `Jumlah pengurangan (${val}) melebihi stok yang tersedia (${max})!`;
                submitBtn.disabled = true;
            } else if (val <= 0 || isNaN(val)) {
                warn.style.display = 'none';
                submitBtn.disabled = false;
            } else {
                warn.style.display = 'none';
                submitBtn.disabled = false;
            }
        }

        // 5. Buka Modal Koreksi Stok Fisik
        function openEditStockModal(id, name, currentStock) {
            document.getElementById('editStockProdId').value = id;
            document.getElementById('editStockProdName').innerText = name;
            document.getElementById('editStockCurrent').innerText = Number(currentStock).toLocaleString('id-ID');
            document.getElementById('newStock').value = currentStock;
            new bootstrap.Modal(document.getElementById('editStockModal')).show();
        }

        // 6. Konfirmasi Hapus Produk
        function confirmDeleteProduct(id, name) {
            document.getElementById('deleteProdId').value = id;
            document.getElementById('deleteProdName').innerText = name;
            new bootstrap.Modal(document.getElementById('deleteProductModal')).show();
        }

        // 7. Fitur Sembunyikan & Buka Riwayat Histori Stok (Tersimpan di localStorage)
        document.addEventListener('DOMContentLoaded', function () {
            const stockLogCollapse = document.getElementById('stockLogCollapse');
            const btn = document.getElementById('toggleStockLogBtn');
            const btnText = document.getElementById('stockLogBtnText');
            const btnIcon = document.getElementById('stockLogBtnIcon');

            if (stockLogCollapse && btn) {
                const updateButtonState = (isOpen) => {
                    if (isOpen) {
                        btnText.innerText = 'Sembunyikan';
                        btnIcon.className = 'fas fa-chevron-up ms-1';
                        btn.className = 'btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1';
                    } else {
                        btnText.innerText = 'Buka Histori';
                        btnIcon.className = 'fas fa-chevron-down ms-1';
                        btn.className = 'btn btn-sm btn-success d-inline-flex align-items-center gap-1';
                    }
                };

                // Ambil preferensi terakhir dari localStorage
                const savedState = localStorage.getItem('balebibit_stock_log_collapsed');
                if (savedState === 'true') {
                    stockLogCollapse.classList.remove('show');
                    updateButtonState(false);
                }

                stockLogCollapse.addEventListener('hidden.bs.collapse', function () {
                    updateButtonState(false);
                    localStorage.setItem('balebibit_stock_log_collapsed', 'true');
                });

                stockLogCollapse.addEventListener('shown.bs.collapse', function () {
                    updateButtonState(true);
                    localStorage.setItem('balebibit_stock_log_collapsed', 'false');
                });
            }
        });
    </script>

<?php require_once __DIR__ . '/components/footer.php'; ?>
