<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$isCustomerLoggedIn = (isset($_SESSION['id_pelanggan']) && !empty($_SESSION['id_pelanggan'])) 
                   || (isset($_SESSION['customer_id']) && !empty($_SESSION['customer_id']));
$custName = $_SESSION['username'] ?? ($_SESSION['customer_username'] ?? ($_SESSION['customer_name'] ?? 'Pelanggan'));
$custFirst = explode(' ', $custName)[0];

$isAdminLoggedIn = (isset($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true);
$adminName = $_SESSION['admin_name'] ?? 'Admin';
$adminFirst = explode(' ', $adminName)[0];
?>
<!-- Header / Navbar Component -->
<header class="header" id="mainHeader">
    <div class="container navbar">
        <a href="#home" class="logo">
            <img src="assets/images/LOGO BIBIT NEW.png" alt="BaleBibit Logo" class="logo-img">
            <span class="logo-text">BaleBibit<span class="dot">.</span></span>
        </a>

        <nav class="nav-menu" id="navMenu">
            <a href="#home" class="nav-link active">Beranda</a>
            <a href="#produk" class="nav-link">Produk</a>
            <a href="#harga" class="nav-link">Harga</a>
            <a href="#manfaat" class="nav-link">Manfaat</a>
            <a href="#prosedur" class="nav-link">Perawatan</a>
            <a href="#kontak" class="nav-link">Kontak</a>

            <!-- Mobile / Tablet Action Shortcuts inside Drawer -->
            <div class="mobile-drawer-actions">
                <a href="#order" class="btn btn-primary w-100 mb-2">
                    <i class="fas fa-shopping-bag me-1"></i> Pesan Bibit Sekarang
                </a>
                <?php if ($isCustomerLoggedIn): ?>
                    <a href="customer/dashboard.php" class="btn btn-success w-100 mb-2">
                        <i class="fas fa-user-circle me-1"></i> Akun Saya (<?= htmlspecialchars($custFirst) ?>)
                    </a>
                    <a href="customer/orders.php" class="btn btn-warning text-dark fw-bold w-100 mb-2">
                        <i class="fas fa-box-open me-1"></i> Pesanan Saya
                    </a>
                    <a href="customer/guide.php" class="btn btn-outline-secondary w-100 mb-2">
                        <i class="fas fa-book-open me-1"></i> Panduan Penggunaan
                    </a>
                <?php elseif ($isAdminLoggedIn): ?>
                    <a href="admin/index.php" class="btn btn-secondary w-100 mb-2">
                        <i class="fas fa-user-shield me-1"></i> Dashboard Admin (<?= htmlspecialchars($adminFirst) ?>)
                    </a>
                <?php else: ?>
                    <a href="login.php" class="btn btn-outline-success w-100 mb-2">
                        <i class="fas fa-sign-in-alt me-1"></i> Masuk (Pelanggan / Admin)
                    </a>
                <?php endif; ?>
            </div>
        </nav>

        <div class="header-actions">
            <a href="#order" class="btn btn-primary nav-cta-btn">Pesan Sekarang</a>

            <!-- Tombol Akses Akun / Admin / Login Terpadu -->
            <?php if ($isCustomerLoggedIn): ?>
                <a href="customer/dashboard.php" class="customer-account-btn" title="Dashboard Akun Pelanggan">
                    <i class="fas fa-user-circle"></i>
                    <span class="customer-btn-text"><?= htmlspecialchars($custFirst) ?></span>
                </a>
            <?php endif; ?>

            <?php if ($isAdminLoggedIn): ?>
                <a href="admin/index.php" class="admin-login-btn" title="Dashboard Admin & Manajemen Toko">
                    <i class="fas fa-user-shield"></i>
                    <span class="admin-btn-text">Admin</span>
                </a>
            <?php endif; ?>

            <?php if (!$isCustomerLoggedIn && !$isAdminLoggedIn): ?>
                <a href="login.php" class="customer-account-btn" title="Masuk ke Akun Pembeli atau Admin Toko">
                    <i class="fas fa-sign-in-alt"></i>
                    <span class="customer-btn-text">Masuk</span>
                </a>
            <?php endif; ?>
        </div>

        <button class="mobile-toggle" id="mobileToggle" aria-label="Toggle Menu" aria-expanded="false">
            <i class="fas fa-bars"></i>
        </button>
    </div>
</header>
