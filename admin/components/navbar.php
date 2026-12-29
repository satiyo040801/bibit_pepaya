<!-- Top Navbar -->
<header class="top-navbar">
    <div class="d-flex align-items-center gap-3">
        <button class="btn btn-sm btn-light border d-lg-none" id="sidebarToggle" aria-label="Toggle Navigation">
            <i class="fas fa-bars"></i>
        </button>
        <h5 class="mb-0 fw-bold" style="color: var(--bb-dark);"><?= $pageTitle ?? 'Dashboard' ?></h5>
    </div>

    <div class="d-flex align-items-center gap-3">
        <a href="../index.php" target="_blank" class="btn btn-sm btn-outline-success d-none d-sm-inline-flex align-items-center gap-1">
            <i class="fas fa-eye"></i> Website
        </a>
        <div class="dropdown">
            <button class="btn btn-sm btn-light border dropdown-toggle d-flex align-items-center gap-2" type="button" data-bs-toggle="dropdown">
                <span class="rounded-circle bg-success text-white d-flex align-items-center justify-content-center" style="width: 28px; height: 28px; font-size: 0.8rem; font-weight: 600;">
                    <?= strtoupper(substr($currentAdminName ?? 'A', 0, 1)) ?>
                </span>
                <span class="d-none d-md-inline fw-semibold"><?= htmlspecialchars($currentAdminName ?? 'Admin') ?></span>
            </button>
            <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                <li><h6 class="dropdown-header">Login sebagai: <?= htmlspecialchars($currentAdminUser ?? 'admin') ?></h6></li>
                <li><hr class="dropdown-divider"></li>
                <li>
                    <a class="dropdown-item text-danger" href="logout.php" onclick="return confirm('Yakin ingin keluar?');">
                        <i class="fas fa-sign-out-alt me-1"></i> Logout
                    </a>
                </li>
            </ul>
        </div>
    </div>
</header>

