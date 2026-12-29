<?php
$customerName = $_SESSION['customer_name'] ?? 'Pelanggan';
$customerAvatar = getCustomerAvatar($_SESSION['customer_avatar'] ?? null, $customerName);
?>
<!-- Customer Top Navbar -->
<header class="customer-navbar">
    <div class="d-flex align-items-center gap-3">
        <button class="btn btn-light d-lg-none border-0" id="customerSidebarToggle" aria-label="Toggle Sidebar">
            <i class="fas fa-bars fs-5 text-dark"></i>
        </button>
        <div class="d-none d-sm-block">
            <span class="text-muted small">Selamat Datang di Portal Pembeli,</span>
            <div class="fw-bold text-dark fs-6"><?= htmlspecialchars($customerName) ?></div>
        </div>
    </div>

    <div class="d-flex align-items-center gap-2">
        <a href="../index.php#order" class="btn btn-sm btn-success fw-semibold px-3 py-1 d-flex align-items-center gap-2">
            <i class="fas fa-plus-circle"></i>
            <span class="d-none d-md-inline">Pesan Bibit Baru</span>
        </a>

        <!-- User Dropdown -->
        <div class="dropdown">
            <button class="btn btn-light border dropdown-toggle d-flex align-items-center gap-2 py-1 px-2 rounded-pill" type="button" data-bs-toggle="dropdown">
                <img src="<?= $customerAvatar ?>" alt="Avatar" class="rounded-circle" style="width: 28px; height: 28px; object-fit: cover;">
                <span class="small fw-semibold text-dark d-none d-sm-inline"><?= htmlspecialchars(explode(' ', $customerName)[0]) ?></span>
            </button>
            <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                <li><h6 class="dropdown-header"><?= htmlspecialchars($customerName) ?></h6></li>
                <li><a class="dropdown-item" href="guide.php"><i class="fas fa-book-open me-2 text-success"></i> Panduan Penggunaan</a></li>
                <li><hr class="dropdown-divider"></li>
                <li><a class="dropdown-item text-danger fw-semibold" href="logout.php" onclick="return confirm('Apakah Anda yakin ingin logout?');"><i class="fas fa-sign-out-alt me-2"></i> Logout</a></li>
            </ul>
        </div>
    </div>
</header>
