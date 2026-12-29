<?php
$currentPage = $currentPage ?? 'dashboard';
$customerName = $_SESSION['customer_name'] ?? 'Pelanggan';
$customerEmail = $_SESSION['customer_email'] ?? '';
$customerAvatar = getCustomerAvatar($_SESSION['customer_avatar'] ?? null, $customerName);
?>
<!-- Customer Sidebar -->
<aside class="customer-sidebar" id="customerSidebar">
    <div class="customer-sidebar-brand">
        <img src="../assets/images/LOGO BIBIT NEW.png" alt="Logo BaleBibit">
        <span>BaleBibit<span class="dot">.</span></span>
    </div>

    <!-- Info Profil Singkat -->
    <div class="customer-profile-card">
        <img src="<?= $customerAvatar ?>" alt="Foto Profil" class="mb-2">
        <h6 class="fw-bold mb-0 text-dark text-truncate" title="<?= htmlspecialchars($customerName) ?>"><?= htmlspecialchars($customerName) ?></h6>
        <div class="badge bg-light text-success border mt-1 font-monospace" style="font-size: 0.75rem;">
            <i class="fas fa-at me-1"></i><?= htmlspecialchars($_SESSION['username'] ?? $customerName) ?>
        </div>
        <span class="badge bg-success-subtle text-success border border-success mt-1 d-block" style="font-size: 0.7rem;">
            <i class="fas fa-check-circle me-1"></i> Akun Pelanggan
        </span>
    </div>

    <ul class="customer-menu">
        <li class="menu-header">Menu Utama</li>
        <li>
            <a href="dashboard.php" class="<?= $currentPage === 'dashboard' ? 'active' : '' ?>">
                <i class="fas fa-th-large"></i>
                <span>Dashboard</span>
            </a>
        </li>
        <li>
            <a href="profile.php" class="<?= $currentPage === 'profile' ? 'active' : '' ?>">
                <i class="fas fa-user-circle"></i>
                <span>Profil Saya</span>
            </a>
        </li>
        <li>
            <a href="orders.php" class="<?= in_array($currentPage, ['orders', 'tracking']) ? 'active' : '' ?>">
                <i class="fas fa-box-open"></i>
                <span>Pesanan Saya</span>
            </a>
        </li>
        <li>
            <a href="address.php" class="<?= in_array($currentPage, ['address', 'shipping_info']) ? 'active' : '' ?>">
                <i class="fas fa-map-location-dot"></i>
                <span>Alamat & Ongkos Kirim</span>
            </a>
        </li>
        <li>
            <a href="guide.php" class="<?= $currentPage === 'guide' ? 'active' : '' ?>">
                <i class="fas fa-book-open"></i>
                <span>Panduan Penggunaan</span>
            </a>
        </li>

        <li class="menu-header">Aksi Lainnya</li>
        <li>
            <a href="logout.php" onclick="return confirm('Apakah Anda yakin ingin keluar dari akun?');" class="text-danger">
                <i class="fas fa-sign-out-alt text-danger"></i>
                <span class="text-danger">Logout (Keluar)</span>
            </a>
        </li>
    </ul>
</aside>
