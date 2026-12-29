<?php
$currentPage = $currentPage ?? 'dashboard';
?>
<!-- Sidebar -->
<aside class="sidebar" id="sidebar">
    <div class="sidebar-brand">
        <img src="../assets/images/LOGO BIBIT NEW.png" alt="Logo">
        <span>BaleBibit</span>
    </div>

    <ul class="sidebar-menu">
        <li class="menu-header">Menu Utama</li>
        <li>
            <a href="index.php" class="<?= $currentPage === 'dashboard' ? 'active' : '' ?>">
                <i class="fas fa-th-large"></i>
                <span>Dashboard</span>
            </a>
        </li>
        <li>
            <a href="products.php" class="<?= in_array($currentPage, ['products', 'inventory']) ? 'active' : '' ?>">
                <i class="fas fa-boxes-stacked"></i>
                <span>Manajemen Produk & Stok</span>
            </a>
        </li>
        <li>
            <a href="orders.php" class="<?= $currentPage === 'orders' ? 'active' : '' ?>">
                <i class="fas fa-shopping-cart"></i>
                <span>Pesanan Masuk</span>
            </a>
        </li>
        <li>
            <a href="payments.php" class="<?= $currentPage === 'payments' ? 'active' : '' ?>">
                <i class="fas fa-money-bill-wave"></i>
                <span>Manajemen Pembayaran</span>
            </a>
        </li>
        <li>
            <a href="shipping.php" class="<?= $currentPage === 'shipping' ? 'active' : '' ?>">
                <i class="fas fa-route"></i>
                <span>Ongkos Kirim</span>
            </a>
        </li>
        <li>
            <a href="reports.php" class="<?= $currentPage === 'reports' ? 'active' : '' ?>">
                <i class="fas fa-chart-line"></i>
                <span>Laporan Penjualan</span>
            </a>
        </li>
        <li>
            <a href="customers.php" class="<?= $currentPage === 'customers' ? 'active' : '' ?>">
                <i class="fas fa-users"></i>
                <span>Data Pelanggan</span>
            </a>
        </li>
        <li>
            <a href="reviews.php" class="<?= $currentPage === 'reviews' ? 'active' : '' ?>">
                <i class="fas fa-star"></i>
                <span>Ulasan Pelanggan</span>
            </a>
        </li>

        <li class="menu-header">Aksi Lainnya</li>
        <li>
            <a href="../index.php" target="_blank">
                <i class="fas fa-external-link-alt"></i>
                <span>Lihat Website</span>
            </a>
        </li>
        <li>
            <a href="logout.php" onclick="return confirm('Apakah Anda yakin ingin logout?');" class="text-danger">
                <i class="fas fa-sign-out-alt text-danger"></i>
                <span class="text-danger">Keluar (Logout)</span>
            </a>
        </li>
    </ul>
</aside>

