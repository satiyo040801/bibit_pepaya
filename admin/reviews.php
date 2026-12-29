<?php
require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/../config/database.php';

$pageTitle = 'Manajemen Ulasan & Rating';
$currentPage = 'reviews';

$db = getDBConnection();
$message = '';
$messageType = '';

// Handle Actions (Approve, Unapprove, Delete)
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && $db) {
    $action = $_POST['action'] ?? '';
    $reviewId = intval($_POST['review_id'] ?? 0);

    if ($action === 'toggle_approval' && $reviewId > 0) {
        $newStatus = intval($_POST['is_approved'] ?? 1);
        try {
            $stmt = $db->prepare("UPDATE ulasan SET is_approved = :status WHERE id = :id");
            $stmt->execute([':status' => $newStatus, ':id' => $reviewId]);
            $message = 'Status ulasan berhasil diubah.';
            $messageType = 'success';
        } catch (PDOException $e) {
            $message = 'Gagal mengubah status: ' . $e->getMessage();
            $messageType = 'danger';
        }
    }

    if ($action === 'delete_review' && $reviewId > 0) {
        try {
            $stmt = $db->prepare("DELETE FROM ulasan WHERE id = :id");
            $stmt->execute([':id' => $reviewId]);
            $message = 'Ulasan berhasil dihapus.';
            $messageType = 'success';
        } catch (PDOException $e) {
            $message = 'Gagal menghapus ulasan: ' . $e->getMessage();
            $messageType = 'danger';
        }
    }
}

// Fetch Reviews
$reviews = [];
if ($db) {
    try {
        $stmt = $db->query("SELECT * FROM ulasan ORDER BY created_at DESC");
        $reviews = $stmt->fetchAll();
    } catch (PDOException $e) {
        $message = 'Gagal memuat ulasan: ' . $e->getMessage();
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
            <div class="alert alert-<?= $messageType ?> alert-dismissible fade show mb-4" role="alert">
                <?= htmlspecialchars($message) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h4 class="fw-bold mb-1" style="color: var(--bb-dark);">Ulasan & Rating Pelanggan</h4>
                <p class="text-muted small mb-0">Pantau feedback mitra tani dan moderasi ulasan yang tampil di website.</p>
            </div>
        </div>

        <div class="card-custom">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light small">
                        <tr>
                            <th style="width: 50px;">Foto</th>
                            <th>Pelanggan</th>
                            <th>Paket</th>
                            <th>Rating</th>
                            <th>Isi Ulasan</th>
                            <th>Waktu</th>
                            <th>Status Tayang</th>
                            <th class="text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($reviews)): ?>
                            <tr>
                                <td colspan="8" class="text-center py-5 text-muted">
                                    <i class="fas fa-comment-slash fs-2 d-block mb-2 text-secondary"></i>
                                    Belum ada ulasan yang masuk ke database.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($reviews as $r): ?>
                                <?php
                                    $hasPhoto = !empty($r['photo_path']);
                                    $photoUrl = $hasPhoto ? '../' . $r['photo_path'] : null;
                                ?>
                                <tr>
                                    <td>
                                        <?php if ($hasPhoto): ?>
                                            <a href="<?= htmlspecialchars($photoUrl) ?>" target="_blank">
                                                <img src="<?= htmlspecialchars($photoUrl) ?>" alt="Foto" class="rounded border" style="width: 45px; height: 45px; object-fit: cover;">
                                            </a>
                                        <?php else: ?>
                                            <div class="rounded bg-light border d-flex align-items-center justify-content-center text-muted" style="width: 45px; height: 45px; font-size: 0.8rem;">
                                                <i class="fas fa-image"></i>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="fw-bold text-dark"><?= htmlspecialchars($r['customer_name']) ?></span><br>
                                        <small class="text-muted"><?= htmlspecialchars($r['customer_role']) ?></small>
                                    </td>
                                    <td>
                                        <span class="badge bg-light text-dark border"><?= htmlspecialchars($r['product_name'] ?? 'Umum') ?></span>
                                    </td>
                                    <td>
                                        <div class="text-warning small text-nowrap">
                                            <?php for ($i = 1; $i <= 5; $i++): ?>
                                                <i class="fas fa-star <?= $i <= $r['rating'] ? 'text-warning' : 'text-secondary-subtle' ?>"></i>
                                            <?php endfor; ?>
                                            <span class="text-muted ms-1">(<?= $r['rating'] ?>)</span>
                                        </div>
                                    </td>
                                    <td>
                                        <p class="mb-0 text-secondary small" style="max-width: 280px;">
                                            "<?= htmlspecialchars($r['comment']) ?>"
                                        </p>
                                    </td>
                                    <td>
                                        <small class="text-muted"><?= date('d M Y, H:i', strtotime($r['created_at'])) ?></small>
                                    </td>
                                    <td>
                                        <?php if ($r['is_approved']): ?>
                                            <span class="badge bg-success-subtle text-success border border-success">Ditampilkan</span>
                                        <?php else: ?>
                                            <span class="badge bg-secondary-subtle text-secondary border">Disembunyikan</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center">
                                        <div class="btn-group btn-group-sm">
                                            <!-- Toggle Approval -->
                                            <form method="POST" action="reviews.php" class="d-inline">
                                                <input type="hidden" name="action" value="toggle_approval">
                                                <input type="hidden" name="review_id" value="<?= $r['id'] ?>">
                                                <input type="hidden" name="is_approved" value="<?= $r['is_approved'] ? '0' : '1' ?>">
                                                <button type="submit" class="btn <?= $r['is_approved'] ? 'btn-outline-warning' : 'btn-outline-success' ?>" title="<?= $r['is_approved'] ? 'Sembunyikan' : 'Tampilkan di web' ?>">
                                                    <i class="fas <?= $r['is_approved'] ? 'fa-eye-slash' : 'fa-eye' ?>"></i>
                                                </button>
                                            </form>

                                            <!-- Delete -->
                                            <form method="POST" action="reviews.php" class="d-inline" onsubmit="return confirm('Apakah Anda yakin ingin menghapus ulasan ini?');">
                                                <input type="hidden" name="action" value="delete_review">
                                                <input type="hidden" name="review_id" value="<?= $r['id'] ?>">
                                                <button type="submit" class="btn btn-outline-danger" title="Hapus Ulasan">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            </form>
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

<?php require_once __DIR__ . '/components/footer.php'; ?>
