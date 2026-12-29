<?php
/**
 * Admin: Manajemen Akun Pelanggan (Customer Management)
 * Dilengkapi Sistem Edit, Reset Password, Hapus Akun, Detail Buku Alamat & Riwayat Pesanan
 */

require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/../config/database.php';

$pageTitle = 'Data Pelanggan';
$currentPage = 'customers';

$db = getDBConnection();
$message = '';
$messageType = '';

// ==========================================================
// 1. Handle Form Actions: Edit & Hapus Data Pelanggan (POST)
// ==========================================================
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && $db) {
    $action = $_POST['action'] ?? '';
    $customerId = intval($_POST['customer_id'] ?? 0);

    // --- A. EDIT DATA PELANGGAN ---
    if ($action === 'edit_customer' && $customerId > 0) {
        $namaLengkap = trim($_POST['nama_lengkap'] ?? '');
        $username = strtolower(trim($_POST['username'] ?? ''));
        $email = strtolower(trim($_POST['email'] ?? ''));
        $nomorWhatsapp = trim($_POST['nomor_whatsapp'] ?? '');
        $newPassword = $_POST['password'] ?? '';

        if (empty($namaLengkap) || empty($username) || empty($email) || empty($nomorWhatsapp)) {
            $message = 'Nama lengkap, username, email, dan nomor WhatsApp wajib diisi.';
            $messageType = 'danger';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $message = 'Format alamat email tidak valid.';
            $messageType = 'danger';
        } elseif (strlen($username) < 4 || !preg_match('/^[a-z0-9_]+$/', $username)) {
            $message = 'Username minimal 4 karakter (hanya huruf kecil, angka, dan garis bawah _).';
            $messageType = 'danger';
        } elseif (!empty($newPassword) && strlen($newPassword) < 6) {
            $message = 'Jika mengganti password pelanggan, minimal terdiri dari 6 karakter.';
            $messageType = 'danger';
        } else {
            try {
                // Cek keunikan email & username untuk pelanggan lain
                $stmtCheck = $db->prepare("
                    SELECT id_pelanggan, username, email 
                    FROM pelanggan 
                    WHERE (username = :uname OR email = :email) AND id_pelanggan != :id 
                    LIMIT 1
                ");
                $stmtCheck->execute([
                    ':uname' => $username,
                    ':email' => $email,
                    ':id'    => $customerId
                ]);
                $duplicate = $stmtCheck->fetch(PDO::FETCH_ASSOC);

                if ($duplicate) {
                    if ($duplicate['email'] === $email) {
                        $message = "Email '{$email}' sudah digunakan oleh pelanggan lain.";
                    } else {
                        $message = "Username '{$username}' sudah digunakan oleh orang lain.";
                    }
                    $messageType = 'danger';
                } else {
                    if (!empty($newPassword)) {
                        $hashed = password_hash($newPassword, PASSWORD_BCRYPT);
                        $stmtUpdate = $db->prepare("
                            UPDATE pelanggan 
                            SET nama_lengkap = :nama,
                                username = :uname,
                                email = :email,
                                nomor_whatsapp = :phone,
                                password = :pass,
                                updated_at = NOW()
                            WHERE id_pelanggan = :id
                        ");
                        $stmtUpdate->execute([
                            ':nama'  => $namaLengkap,
                            ':uname' => $username,
                            ':email' => $email,
                            ':phone' => $nomorWhatsapp,
                            ':pass'  => $hashed,
                            ':id'    => $customerId
                        ]);
                    } else {
                        $stmtUpdate = $db->prepare("
                            UPDATE pelanggan 
                            SET nama_lengkap = :nama,
                                username = :uname,
                                email = :email,
                                nomor_whatsapp = :phone,
                                updated_at = NOW()
                            WHERE id_pelanggan = :id
                        ");
                        $stmtUpdate->execute([
                            ':nama'  => $namaLengkap,
                            ':uname' => $username,
                            ':email' => $email,
                            ':phone' => $nomorWhatsapp,
                            ':id'    => $customerId
                        ]);
                    }

                    $message = "Data pelanggan <strong>{$namaLengkap}</strong> (@{$username}) berhasil diperbarui!";
                    $messageType = 'success';
                }
            } catch (PDOException $e) {
                $message = 'Gagal memperbarui data pelanggan: ' . $e->getMessage();
                $messageType = 'danger';
            }
        }
    }

    // --- B. HAPUS DATA PELANGGAN ---
    if ($action === 'delete_customer' && $customerId > 0) {
        try {
            $stmtC = $db->prepare("SELECT id_pelanggan, nama_lengkap, username, email, foto_profil FROM pelanggan WHERE id_pelanggan = :id");
            $stmtC->execute([':id' => $customerId]);
            $delCust = $stmtC->fetch(PDO::FETCH_ASSOC);

            if ($delCust) {
                // Hapus foto profil fisik jika ada
                if (!empty($delCust['foto_profil']) && file_exists(__DIR__ . '/../' . $delCust['foto_profil'])) {
                    @unlink(__DIR__ . '/../' . $delCust['foto_profil']);
                }

                // Hapus akun dari database (alamat sudah tergabung di tabel `pelanggan`; FK `pesanan.id_pelanggan` otomatis SET NULL)
                $stmtDel = $db->prepare("DELETE FROM pelanggan WHERE id_pelanggan = :id");
                $stmtDel->execute([':id' => $customerId]);

                $message = "Akun pelanggan <strong>{$delCust['nama_lengkap']}</strong> (@{$delCust['username']}) berhasil dihapus.";
                $messageType = 'success';
            } else {
                $message = 'Data pelanggan tidak ditemukan atau sudah dihapus.';
                $messageType = 'warning';
            }
        } catch (PDOException $e) {
            $message = 'Gagal menghapus data pelanggan: ' . $e->getMessage();
            $messageType = 'danger';
        }
    }
}

// ==========================================================
// 2. Handle AJAX Detail Request for Modal
// ==========================================================
if (isset($_GET['action']) && $_GET['action'] === 'get_detail') {
    header('Content-Type: application/json; charset=utf-8');
    $cid = intval($_GET['id'] ?? 0);
    if (!$db || $cid <= 0) {
        echo json_encode(['success' => false, 'message' => 'ID Pelanggan tidak valid']);
        exit;
    }

    try {
        $stmtC = $db->prepare("SELECT * FROM pelanggan WHERE id_pelanggan = :id");
        $stmtC->execute([':id' => $cid]);
        $customerRow = $stmtC->fetch(PDO::FETCH_ASSOC);

        if (!$customerRow) {
            echo json_encode(['success' => false, 'message' => 'Pelanggan tidak ditemukan']);
            exit;
        }

        $customer = [
            'id'             => (int) $customerRow['id_pelanggan'],
            'nama_lengkap'   => $customerRow['nama_lengkap'],
            'username'       => $customerRow['username'],
            'email'          => $customerRow['email'],
            'nomor_whatsapp' => $customerRow['nomor_whatsapp'],
            'foto_profil'    => $customerRow['foto_profil'],
            'created_at'     => $customerRow['created_at'],
            'updated_at'     => $customerRow['updated_at'],
        ];

        $addresses = [];
        if (customerHasAddress($customerRow)) {
            $addresses[] = [
                'id'                  => (int) $customerRow['id_pelanggan'],
                'nama_penerima'       => $customerRow['nama_penerima'] ?: $customerRow['nama_lengkap'],
                'nomor_whatsapp'      => $customerRow['nomor_whatsapp'],
                'provinsi'            => $customerRow['provinsi'],
                'kabupaten_kota'      => $customerRow['kabupaten_kota'],
                'kecamatan'           => $customerRow['kecamatan'],
                'desa_kelurahan'      => $customerRow['desa_kelurahan'],
                'alamat_lengkap'      => $customerRow['alamat_lengkap'],
                'kode_pos'            => $customerRow['kode_pos'],
                'patokan_lokasi'      => $customerRow['patokan_lokasi'],
                'keterangan_tambahan' => $customerRow['keterangan_tambahan'],
                'latitude'            => $customerRow['latitude'],
                'longitude'           => $customerRow['longitude'],
                'is_default'          => 1,
            ];
        }

        $stmtO = $db->prepare("
            SELECT o.id, o.order_code,
                   dp.nama_produk AS product_name,
                   dp.jumlah AS quantity,
                   dp.jumlah_bonus AS bonus_quantity,
                   o.total_price, o.payment_method, o.payment_status, o.order_status, o.nomor_resi, o.created_at
            FROM pesanan o
            LEFT JOIN (
                SELECT pesanan_id,
                       GROUP_CONCAT(nama_produk SEPARATOR ', ') AS nama_produk,
                       SUM(jumlah) AS jumlah,
                       SUM(jumlah_bonus) AS jumlah_bonus
                FROM detail_pesanan
                GROUP BY pesanan_id
            ) dp ON o.id = dp.pesanan_id
            WHERE o.id_pelanggan = :id
            ORDER BY o.created_at DESC
        ");
        $stmtO->execute([':id' => $cid]);
        $orders = $stmtO->fetchAll(PDO::FETCH_ASSOC);

        echo json_encode([
            'success' => true,
            'customer' => $customer,
            'addresses' => $addresses,
            'orders' => $orders
        ]);
        exit;
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        exit;
    }
}

// Search Filter
$search = trim($_GET['search'] ?? '');

$customers = [];
$totalCustomers = 0;
$totalAddresses = 0;
$activeShoppers = 0;

if ($db) {
    try {
        $totalCustomers = (int) $db->query("SELECT COUNT(*) FROM pelanggan")->fetchColumn();
        $totalAddresses = (int) $db->query("SELECT COUNT(*) FROM pelanggan WHERE alamat_lengkap IS NOT NULL AND alamat_lengkap != ''")->fetchColumn();
        $activeShoppers = (int) $db->query("SELECT COUNT(DISTINCT id_pelanggan) FROM pesanan WHERE id_pelanggan IS NOT NULL")->fetchColumn();

        $omsetCondO = getOrderOmsetSqlCondition('o');
        $sql = "
            SELECT 
                c.id_pelanggan AS id,
                c.nama_lengkap,
                c.username,
                c.email,
                c.nomor_whatsapp,
                c.foto_profil,
                c.created_at,
                COUNT(DISTINCT o.id) AS total_orders,
                COALESCE(SUM(CASE WHEN {$omsetCondO} THEN o.total_price ELSE 0 END), 0) AS total_spent,
                CASE
                    WHEN c.alamat_lengkap IS NOT NULL AND c.alamat_lengkap != ''
                    THEN CONCAT_WS(', ', c.desa_kelurahan, c.kecamatan, c.kabupaten_kota)
                    ELSE NULL
                END AS alamat_ringkas
            FROM pelanggan c
            LEFT JOIN pesanan o ON c.id_pelanggan = o.id_pelanggan
            WHERE 1=1
        ";
        $params = [];

        if (!empty($search)) {
            $sql .= " AND (c.nama_lengkap LIKE :s OR c.username LIKE :s OR c.email LIKE :s OR c.nomor_whatsapp LIKE :s)";
            $params[':s'] = '%' . $search . '%';
        }

        $sql .= " GROUP BY c.id_pelanggan ORDER BY c.id_pelanggan DESC";

        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $customers = $stmt->fetchAll(PDO::FETCH_ASSOC);

    } catch (PDOException $e) {
        $message = 'Gagal memuat data pelanggan: ' . $e->getMessage();
        $messageType = 'danger';
    }
}

require_once __DIR__ . '/components/header.php';
require_once __DIR__ . '/components/sidebar.php';
?>

<div class="main-wrapper">
    <?php require_once __DIR__ . '/components/navbar.php'; ?>

    <div class="content-area">
        <?php if (!empty($message)): ?>
            <div class="alert alert-<?= $messageType ?> alert-dismissible fade show mb-4 shadow-sm" role="alert">
                <?= $message ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <!-- Page Header -->
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
            <div>
                <h4 class="fw-bold mb-1" style="color: var(--bb-dark);">Data Akun Pelanggan</h4>
                <p class="text-muted small mb-0">Kelola akun pembeli terdaftar, edit biodata akun, buku alamat, dan riwayat pesanan.</p>
            </div>
            <div>
                <a href="orders.php" class="btn btn-sm btn-outline-success">
                    <i class="fas fa-shopping-cart me-1"></i> Lihat Semua Pesanan
                </a>
            </div>
        </div>

        <!-- Metric Stat Cards -->
        <div class="row g-3 mb-4">
            <div class="col-md-4">
                <div class="card-custom p-3 d-flex align-items-center gap-3">
                    <div class="rounded-circle d-flex align-items-center justify-content-center bg-success-subtle text-success fs-3" style="width: 54px; height: 54px;">
                        <i class="fas fa-users"></i>
                    </div>
                    <div>
                        <div class="text-muted small">Total Pelanggan Terdaftar</div>
                        <div class="fs-4 fw-bold text-dark"><?= number_format($totalCustomers) ?></div>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card-custom p-3 d-flex align-items-center gap-3">
                    <div class="rounded-circle d-flex align-items-center justify-content-center bg-primary-subtle text-primary fs-3" style="width: 54px; height: 54px;">
                        <i class="fas fa-map-marked-alt"></i>
                    </div>
                    <div>
                        <div class="text-muted small">Buku Alamat Tersimpan</div>
                        <div class="fs-4 fw-bold text-dark"><?= number_format($totalAddresses) ?></div>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card-custom p-3 d-flex align-items-center gap-3">
                    <div class="rounded-circle d-flex align-items-center justify-content-center bg-warning-subtle text-warning-emphasis fs-3" style="width: 54px; height: 54px;">
                        <i class="fas fa-bag-shopping"></i>
                    </div>
                    <div>
                        <div class="text-muted small">Pelanggan Pernah Memesan</div>
                        <div class="fs-4 fw-bold text-dark"><?= number_format($activeShoppers) ?></div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Search Filter -->
        <div class="card-custom p-3 mb-4">
            <form method="GET" action="customers.php" class="row g-2">
                <div class="col-md-10">
                    <div class="input-group input-group-sm">
                        <span class="input-group-text bg-light"><i class="fas fa-search"></i></span>
                        <input type="text" name="search" class="form-control" placeholder="Cari berdasarkan Nama, Username, Email, atau No. WhatsApp..." value="<?= htmlspecialchars($search) ?>">
                    </div>
                </div>
                <div class="col-md-2 d-flex gap-2">
                    <button type="submit" class="btn btn-sm btn-success w-100"><i class="fas fa-filter me-1"></i> Cari</button>
                    <?php if (!empty($search)): ?>
                        <a href="customers.php" class="btn btn-sm btn-light border" title="Reset Pencarian"><i class="fas fa-undo"></i></a>
                    <?php endif; ?>
                </div>
            </form>
        </div>

        <!-- Customers Table -->
        <div class="card-custom">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light small">
                        <tr>
                            <th>No</th>
                            <th>Pelanggan</th>
                            <th>Kontak & Akun</th>
                            <th>Alamat Utama</th>
                            <th class="text-center">Pesanan</th>
                            <th>Total Belanja</th>
                            <th>Tgl Terdaftar</th>
                            <th class="text-center">Aksi Manajemen</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($customers)): ?>
                            <tr>
                                <td colspan="8" class="text-center py-5 text-muted">
                                    <i class="fas fa-user-slash fs-2 d-block mb-2 text-secondary"></i>
                                    Tidak ada data pelanggan yang sesuai.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($customers as $idx => $c): ?>
                                <?php
                                    $avatar = !empty($c['foto_profil']) && file_exists(__DIR__ . '/../' . $c['foto_profil'])
                                        ? '../' . htmlspecialchars($c['foto_profil'])
                                        : 'https://ui-avatars.com/api/?name=' . urlencode($c['nama_lengkap']) . '&background=27ae60&color=ffffff&bold=true&size=80';

                                    $cleanPhone = preg_replace('/[^0-9]/', '', $c['nomor_whatsapp']);
                                    if (str_starts_with($cleanPhone, '0')) {
                                        $cleanPhone = '62' . substr($cleanPhone, 1);
                                    }
                                    $waLink = "https://wa.me/{$cleanPhone}?text=" . urlencode("Halo Bapak/Ibu {$c['nama_lengkap']}, kami dari tim BaleBibit...");
                                ?>
                                <tr>
                                    <td class="text-muted small"><?= $idx + 1 ?></td>
                                    <td>
                                        <div class="d-flex align-items-center gap-2">
                                            <img src="<?= $avatar ?>" alt="Avatar" class="rounded-circle object-fit-cover border" style="width: 40px; height: 40px;">
                                            <div>
                                                <div class="fw-bold text-dark"><?= htmlspecialchars($c['nama_lengkap']) ?></div>
                                                <div class="small text-muted">@<?= htmlspecialchars($c['username']) ?></div>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="small text-dark mb-1"><i class="fas fa-envelope text-muted me-1"></i><?= htmlspecialchars($c['email']) ?></div>
                                        <div class="small">
                                            <a href="<?= $waLink ?>" target="_blank" class="text-success text-decoration-none fw-semibold">
                                                <i class="fab fa-whatsapp me-1"></i><?= htmlspecialchars($c['nomor_whatsapp']) ?>
                                            </a>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="small text-secondary d-inline-block text-truncate" style="max-width: 180px;" title="<?= htmlspecialchars($c['alamat_ringkas'] ?? '-') ?>">
                                            <?= htmlspecialchars($c['alamat_ringkas'] ?: 'Belum diatur') ?>
                                        </span>
                                    </td>
                                    <td class="text-center">
                                        <?php if ($c['total_orders'] > 0): ?>
                                            <a href="orders.php?search=<?= urlencode($c['nama_lengkap']) ?>" class="badge bg-success-subtle text-success border border-success text-decoration-none" title="Lihat riwayat pesanan">
                                                <?= $c['total_orders'] ?> Order
                                            </a>
                                        <?php else: ?>
                                            <span class="badge bg-light text-muted border">0 Order</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="fw-bold text-success fs-6">Rp <?= number_format($c['total_spent'], 0, ',', '.') ?></span>
                                    </td>
                                    <td>
                                        <small class="text-muted"><i class="far fa-calendar-alt me-1"></i><?= date('d M Y', strtotime($c['created_at'])) ?></small>
                                    </td>
                                    <td class="text-center">
                                        <div class="btn-group btn-group-sm">
                                            <!-- Tombol Detail -->
                                            <button type="button" class="btn btn-outline-primary" onclick="openCustomerModal(<?= $c['id'] ?>)" title="Lihat Profil, Alamat & Pesanan">
                                                <i class="fas fa-eye"></i>
                                            </button>
                                            <!-- Tombol Edit Data Pelanggan -->
                                            <button type="button" class="btn btn-outline-warning" onclick="openEditModal(<?= htmlspecialchars(json_encode($c)) ?>)" title="Edit Data Pelanggan">
                                                <i class="fas fa-edit"></i>
                                            </button>
                                            <!-- Tombol Hapus Pelanggan -->
                                            <button type="button" class="btn btn-outline-danger" onclick="openDeleteModal(<?= $c['id'] ?>, '<?= htmlspecialchars(addslashes($c['nama_lengkap'])) ?>', '<?= htmlspecialchars(addslashes($c['username'])) ?>', <?= $c['total_orders'] ?>)" title="Hapus Akun Pelanggan">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

    </div>
</div>

<!-- ==========================================================
     MODAL 1: Detail Lengkap Pelanggan (Profil, Alamat & Pesanan)
========================================================== -->
<div class="modal fade" id="customerDetailModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-success text-white py-3">
                <h5 class="modal-title fw-bold" id="customerModalTitle">
                    <i class="fas fa-user-circle me-2"></i> Detail Informasi Pelanggan
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4" id="customerModalContent">
                <div class="text-center py-5">
                    <div class="spinner-border text-success" role="status"></div>
                    <p class="text-muted small mt-2">Memuat data pelanggan...</p>
                </div>
            </div>
            <div class="modal-footer bg-light d-flex justify-content-between">
                <div id="customerModalActions"></div>
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>

<!-- ==========================================================
     MODAL 2: Edit Data Pelanggan
========================================================== -->
<div class="modal fade" id="modalEditCustomer" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" action="customers.php" class="modal-content border-0 shadow">
            <input type="hidden" name="action" value="edit_customer">
            <input type="hidden" name="customer_id" id="editCustomerId">

            <div class="modal-header bg-warning text-dark py-3">
                <h5 class="modal-title fw-bold">
                    <i class="fas fa-user-edit me-2"></i> Edit Data Akun Pelanggan
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <div class="alert alert-light border small mb-3">
                    ID Pelanggan: <strong id="editDisplayId" class="text-primary font-monospace"></strong>
                </div>

                <div class="mb-3">
                    <label class="form-label fw-semibold small">Nama Lengkap <span class="text-danger">*</span></label>
                    <input type="text" name="nama_lengkap" id="editNamaLengkap" class="form-control" required placeholder="Contoh: Budi Santoso">
                </div>

                <div class="mb-3">
                    <label class="form-label fw-semibold small">Username <span class="text-danger">*</span></label>
                    <div class="input-group">
                        <span class="input-group-text bg-light">@</span>
                        <input type="text" name="username" id="editUsername" class="form-control" required placeholder="budi_santoso">
                    </div>
                    <div class="form-text small">Hanya huruf kecil, angka, dan garis bawah (_). Minimal 4 karakter.</div>
                </div>

                <div class="mb-3">
                    <label class="form-label fw-semibold small">Alamat Email <span class="text-danger">*</span></label>
                    <div class="input-group">
                        <span class="input-group-text bg-light"><i class="fas fa-envelope"></i></span>
                        <input type="email" name="email" id="editEmail" class="form-control" required placeholder="budi@gmail.com">
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label fw-semibold small">Nomor WhatsApp <span class="text-danger">*</span></label>
                    <div class="input-group">
                        <span class="input-group-text bg-light"><i class="fab fa-whatsapp text-success"></i></span>
                        <input type="text" name="nomor_whatsapp" id="editPhone" class="form-control" required placeholder="081234567890">
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label fw-semibold small">Reset Password (Opsional)</label>
                    <div class="input-group">
                        <span class="input-group-text bg-light"><i class="fas fa-lock"></i></span>
                        <input type="password" name="password" id="editPassword" class="form-control" placeholder="Kosongkan jika password tidak diubah">
                    </div>
                    <div class="form-text small text-muted">Isi hanya jika pelanggan meminta reset password baru (minimal 6 karakter).</div>
                </div>
            </div>
            <div class="modal-footer bg-light">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-warning btn-sm fw-bold">
                    <i class="fas fa-save me-1"></i> Simpan Perubahan
                </button>
            </div>
        </form>
    </div>
</div>

<!-- ==========================================================
     MODAL 3: Konfirmasi Hapus Data Pelanggan
========================================================== -->
<div class="modal fade" id="modalDeleteCustomer" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" action="customers.php" class="modal-content border-0 shadow">
            <input type="hidden" name="action" value="delete_customer">
            <input type="hidden" name="customer_id" id="deleteCustomerId">

            <div class="modal-header bg-danger text-white py-3">
                <h5 class="modal-title fw-bold">
                    <i class="fas fa-exclamation-triangle me-2"></i> Konfirmasi Hapus Pelanggan
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4 text-center">
                <div class="rounded-circle bg-danger-subtle text-danger d-inline-flex align-items-center justify-content-center mb-3" style="width: 70px; height: 70px;">
                    <i class="fas fa-user-times fs-1"></i>
                </div>
                <h5 class="fw-bold text-dark mb-2">Hapus Akun Pelanggan Ini?</h5>
                <p class="text-muted small mb-3">
                    Anda akan menghapus data pelanggan: <br>
                    <strong class="fs-6 text-dark" id="deleteCustomerName"></strong> 
                    (<span id="deleteCustomerUsername" class="text-primary font-monospace"></span>)
                </p>

                <div class="alert alert-warning text-start small border mb-0">
                    <i class="fas fa-info-circle me-1 text-danger"></i> <strong>Konsekuensi Penghapusan:</strong>
                    <ul class="mb-0 ps-3 mt-1">
                        <li>Akun login pelanggan akan dihapus permanen.</li>
                        <li>Seluruh data buku alamat pengiriman yang tersimpan akan terhapus.</li>
                        <li>Riwayat pesanan yang pernah dibuat <em>tetap tersimpan aman</em> di sistem penjualan sebagai arsip transaksi.</li>
                    </ul>
                </div>
            </div>
            <div class="modal-footer bg-light">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batalkan</button>
                <button type="submit" class="btn btn-danger btn-sm fw-bold">
                    <i class="fas fa-trash me-1"></i> Ya, Hapus Akun Pelanggan
                </button>
            </div>
        </form>
    </div>
</div>

<script>
// Fungsi Buka Modal Edit
function openEditModal(c) {
    document.getElementById('editCustomerId').value = c.id;
    document.getElementById('editDisplayId').innerText = '#' + c.id;
    document.getElementById('editNamaLengkap').value = c.nama_lengkap;
    document.getElementById('editUsername').value = c.username;
    document.getElementById('editEmail').value = c.email;
    document.getElementById('editPhone').value = c.nomor_whatsapp;
    document.getElementById('editPassword').value = '';

    // Tutup detail modal jika sedang terbuka
    const detailModalEl = document.getElementById('customerDetailModal');
    const detailModalInstance = bootstrap.Modal.getInstance(detailModalEl);
    if (detailModalInstance) detailModalInstance.hide();

    const editModal = new bootstrap.Modal(document.getElementById('modalEditCustomer'));
    editModal.show();
}

// Fungsi Buka Modal Hapus
function openDeleteModal(id, name, username, orderCount) {
    document.getElementById('deleteCustomerId').value = id;
    document.getElementById('deleteCustomerName').innerText = name;
    document.getElementById('deleteCustomerUsername').innerText = '@' + username;

    // Tutup detail modal jika sedang terbuka
    const detailModalEl = document.getElementById('customerDetailModal');
    const detailModalInstance = bootstrap.Modal.getInstance(detailModalEl);
    if (detailModalInstance) detailModalInstance.hide();

    const deleteModal = new bootstrap.Modal(document.getElementById('modalDeleteCustomer'));
    deleteModal.show();
}

// Fungsi Buka Modal Detail Lengkap
async function openCustomerModal(customerId) {
    const modalEl = document.getElementById('customerDetailModal');
    const modal = new bootstrap.Modal(modalEl);
    const content = document.getElementById('customerModalContent');
    const actions = document.getElementById('customerModalActions');
    modal.show();

    content.innerHTML = `
        <div class="text-center py-5">
            <div class="spinner-border text-success" role="status"></div>
            <p class="text-muted small mt-2">Memuat data pelanggan...</p>
        </div>
    `;
    actions.innerHTML = '';

    try {
        const res = await fetch(`customers.php?action=get_detail&id=${customerId}`);
        const data = await res.json();

        if (!data.success) {
            content.innerHTML = `<div class="alert alert-danger">${data.message || 'Gagal memuat data.'}</div>`;
            return;
        }

        const c = data.customer;
        const addresses = data.addresses || [];
        const orders = data.orders || [];

        const avatar = c.foto_profil 
            ? `../${c.foto_profil}` 
            : `https://ui-avatars.com/api/?name=${encodeURIComponent(c.nama_lengkap)}&background=27ae60&color=ffffff&bold=true&size=100`;

        let cleanPhone = c.nomor_whatsapp.replace(/\D/g, '');
        if (cleanPhone.startsWith('0')) cleanPhone = '62' + cleanPhone.substring(1);
        const waLink = `https://wa.me/${cleanPhone}`;

        // Action Buttons inside Modal Footer
        actions.innerHTML = `
            <div class="d-flex gap-2">
                <button type="button" class="btn btn-sm btn-outline-warning" onclick='openEditModal(${JSON.stringify(c)})'>
                    <i class="fas fa-edit me-1"></i> Edit Akun Ini
                </button>
                <button type="button" class="btn btn-sm btn-outline-danger" onclick="openDeleteModal(${c.id}, '${c.nama_lengkap.replace(/'/g, "\\'")}', '${c.username.replace(/'/g, "\\'")}', ${orders.length})">
                    <i class="fas fa-trash me-1"></i> Hapus Akun
                </button>
            </div>
        `;

        let addressesHtml = '';
        if (addresses.length === 0) {
            addressesHtml = '<p class="text-muted small fst-italic">Belum ada alamat pengiriman yang disimpan pelanggan ini.</p>';
        } else {
            addressesHtml = addresses.map((a, i) => `
                <div class="p-3 mb-2 rounded border ${a.is_default == 1 ? 'border-success bg-success-subtle bg-opacity-10' : 'bg-light'}">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <strong>${a.nama_penerima}</strong>
                        ${a.is_default == 1 ? '<span class="badge bg-success">Alamat Utama</span>' : ''}
                    </div>
                    <div class="small text-muted mb-1"><i class="fas fa-phone me-1"></i>${a.nomor_whatsapp}</div>
                    <div class="small text-dark mb-1">${a.alamat_lengkap}</div>
                    <div class="small text-secondary">
                        ${[a.desa_kelurahan, a.kecamatan, a.kabupaten_kota, a.provinsi, a.kode_pos].filter(Boolean).join(', ')}
                    </div>
                    ${a.patokan_lokasi ? `<div class="small text-info mt-1"><i class="fas fa-map-pin me-1"></i><strong>Patokan:</strong> ${a.patokan_lokasi}</div>` : ''}
                    ${a.keterangan_tambahan ? `<div class="small text-muted mt-1 fst-italic"><i class="fas fa-sticky-note me-1"></i><strong>Catatan:</strong> ${a.keterangan_tambahan}</div>` : ''}
                </div>
            `).join('');
        }

        let ordersHtml = '';
        if (orders.length === 0) {
            ordersHtml = '<p class="text-muted small fst-italic">Pelanggan ini belum pernah melakukan pemesanan.</p>';
        } else {
            ordersHtml = `
                <div class="table-responsive">
                    <table class="table table-sm table-bordered align-middle small mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Kode Order</th>
                                <th>Tanggal</th>
                                <th>Produk & Qty</th>
                                <th>Total</th>
                                <th>Status Pesanan</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            ${orders.map(o => `
                                <tr>
                                    <td><span class="fw-bold font-monospace">${o.order_code}</span></td>
                                    <td>${o.created_at.substring(0, 16)}</td>
                                    <td>${o.product_name} (${o.quantity} pohon)</td>
                                    <td class="fw-bold text-success">Rp ${parseInt(o.total_price).toLocaleString('id-ID')}</td>
                                    <td><span class="badge bg-secondary">${o.order_status || 'Menunggu'}</span></td>
                                    <td>
                                        <a href="orders.php?search=${encodeURIComponent(o.order_code)}" class="btn btn-xs btn-outline-primary py-0 px-2" style="font-size: 11px;">
                                            Kelola
                                        </a>
                                    </td>
                                </tr>
                            `).join('')}
                        </tbody>
                    </table>
                </div>
            `;
        }

        content.innerHTML = `
            <!-- Biodata Section -->
            <div class="d-flex flex-wrap align-items-center gap-3 p-3 bg-light rounded mb-4">
                <img src="${avatar}" class="rounded-circle border" style="width: 70px; height: 70px; object-fit: cover;" alt="Avatar">
                <div class="flex-grow-1">
                    <h5 class="fw-bold mb-1 text-dark">${c.nama_lengkap}</h5>
                    <div class="text-muted small">@${c.username} &bull; Bergabung sejak ${c.created_at.substring(0, 10)}</div>
                    <div class="d-flex flex-wrap gap-3 mt-2 small">
                        <span><i class="fas fa-envelope text-secondary me-1"></i>${c.email}</span>
                        <span><i class="fab fa-whatsapp text-success me-1"></i><a href="${waLink}" target="_blank" class="text-success text-decoration-none fw-semibold">${c.nomor_whatsapp}</a></span>
                    </div>
                </div>
                <div>
                    <a href="${waLink}" target="_blank" class="btn btn-sm btn-success">
                        <i class="fab fa-whatsapp me-1"></i> Chat WhatsApp
                    </a>
                </div>
            </div>

            <!-- Tabs: Alamat & Pesanan -->
            <ul class="nav nav-tabs mb-3" role="tablist">
                <li class="nav-item">
                    <button class="nav-link active fw-semibold" data-bs-toggle="tab" data-bs-target="#tabAddresses">
                        <i class="fas fa-map-marker-alt me-1 text-danger"></i> Buku Alamat (${addresses.length})
                    </button>
                </li>
                <li class="nav-item">
                    <button class="nav-link fw-semibold" data-bs-toggle="tab" data-bs-target="#tabOrders">
                        <i class="fas fa-shopping-bag me-1 text-primary"></i> Riwayat Pesanan (${orders.length})
                    </button>
                </li>
            </ul>

            <div class="tab-content">
                <div class="tab-pane fade show active" id="tabAddresses">
                    ${addressesHtml}
                </div>
                <div class="tab-pane fade" id="tabOrders">
                    ${ordersHtml}
                </div>
            </div>
        `;

    } catch (err) {
        content.innerHTML = `<div class="alert alert-danger">Terjadi kesalahan: ${err.message}</div>`;
    }
}
</script>

<?php require_once __DIR__ . '/components/footer.php'; ?>
