<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $pageTitle ?? 'Akun Pelanggan' ?> - BaleBibit</title>
    <!-- Favicon -->
    <link rel="icon" type="image/png" href="../assets/images/LOGO BIBIT NEW.png">
    <!-- Google Fonts Outfit -->
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        :root {
            --bb-primary: #27ae60;
            --bb-primary-dark: #1e8449;
            --bb-secondary: #f39c12;
            --bb-dark: #1b2e23;
            --bb-light: #f4fbf6;
            --bb-sidebar-width: 260px;
        }
        body {
            font-family: 'Outfit', sans-serif;
            background-color: #f7faf8;
            color: #2d3748;
            overflow-x: hidden;
        }
        /* Sidebar Styling */
        .customer-sidebar {
            width: var(--bb-sidebar-width);
            background: #ffffff;
            position: fixed;
            top: 0;
            bottom: 0;
            left: 0;
            z-index: 1040;
            box-shadow: 2px 0 15px rgba(39, 174, 96, 0.08);
            transition: all 0.3s ease;
            overflow-y: auto;
        }
        .customer-sidebar-brand {
            padding: 22px 20px;
            display: flex;
            align-items: center;
            gap: 12px;
            border-bottom: 1px solid #eef3ef;
        }
        .customer-sidebar-brand img {
            height: 38px;
            width: auto;
        }
        .customer-sidebar-brand span {
            font-size: 1.25rem;
            font-weight: 800;
            color: var(--bb-primary);
        }
        .customer-sidebar-brand span .dot {
            color: var(--bb-secondary);
        }
        .customer-profile-card {
            padding: 20px;
            text-align: center;
            background: linear-gradient(135deg, #f4fbf6 0%, #ffffff 100%);
            border-bottom: 1px solid #eef3ef;
        }
        .customer-profile-card img {
            width: 72px;
            height: 72px;
            object-fit: cover;
            border-radius: 50%;
            border: 3px solid #27ae60;
            box-shadow: 0 4px 10px rgba(39, 174, 96, 0.2);
        }
        .customer-menu {
            padding: 15px 12px;
            list-style: none;
            margin: 0;
        }
        .customer-menu .menu-header {
            font-size: 0.72rem;
            text-transform: uppercase;
            font-weight: 700;
            color: #8b9991;
            padding: 10px 12px 6px;
            letter-spacing: 0.8px;
        }
        .customer-menu a {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 11px 16px;
            color: #4a5568;
            text-decoration: none;
            border-radius: 10px;
            font-weight: 500;
            font-size: 0.92rem;
            transition: all 0.2s ease;
            margin-bottom: 4px;
        }
        .customer-menu a:hover {
            background-color: #f0f9f3;
            color: var(--bb-primary);
            transform: translateX(3px);
        }
        .customer-menu a.active {
            background-color: var(--bb-primary);
            color: #ffffff !important;
            font-weight: 600;
            box-shadow: 0 4px 12px rgba(39, 174, 96, 0.25);
        }
        .customer-menu a.active i {
            color: #ffffff;
        }
        .customer-menu i {
            font-size: 1.1rem;
            width: 22px;
            text-align: center;
            color: #718096;
        }
        /* Main Layout */
        .customer-main-wrapper {
            margin-left: var(--bb-sidebar-width);
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            transition: all 0.3s ease;
        }
        .customer-navbar {
            background: #ffffff;
            height: 65px;
            padding: 0 25px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            box-shadow: 0 2px 10px rgba(0,0,0,0.03);
            position: sticky;
            top: 0;
            z-index: 1030;
        }
        .customer-content-area {
            padding: 25px;
            flex: 1;
        }
        /* Custom Cards */
        .card-custom {
            background: #ffffff;
            border-radius: 14px;
            border: 1px solid #eef3ef;
            box-shadow: 0 4px 20px rgba(0,0,0,0.03);
            transition: all 0.25s ease;
        }
        .card-custom:hover {
            box-shadow: 0 6px 24px rgba(39, 174, 96, 0.08);
        }
        /* Timeline Tracker (Syarat D & E) */
        .order-timeline {
            position: relative;
            padding: 20px 0;
        }
        .timeline-step {
            display: flex;
            align-items: flex-start;
            position: relative;
            padding-bottom: 24px;
        }
        .timeline-step:last-child {
            padding-bottom: 0;
        }
        .timeline-step:not(:last-child)::before {
            content: '';
            position: absolute;
            left: 18px;
            top: 36px;
            bottom: 0;
            width: 3px;
            background: #e2e8f0;
        }
        .timeline-step.completed:not(:last-child)::before {
            background: #27ae60;
        }
        .timeline-step.active:not(:last-child)::before {
            background: linear-gradient(to bottom, #27ae60 50%, #e2e8f0 50%);
        }
        .timeline-icon {
            width: 38px;
            height: 38px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.95rem;
            z-index: 2;
            background: #f1f5f9;
            color: #94a3b8;
            border: 3px solid #ffffff;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
            margin-right: 15px;
            flex-shrink: 0;
        }
        .timeline-step.completed .timeline-icon {
            background: #27ae60;
            color: #ffffff;
            box-shadow: 0 4px 12px rgba(39, 174, 96, 0.3);
        }
        .timeline-step.active .timeline-icon {
            background: #f39c12;
            color: #ffffff;
            box-shadow: 0 4px 12px rgba(243, 156, 18, 0.3);
            animation: pulse-ring 1.8s infinite;
        }
        @keyframes pulse-ring {
            0% { transform: scale(0.96); box-shadow: 0 0 0 0 rgba(243, 156, 18, 0.5); }
            70% { transform: scale(1.05); box-shadow: 0 0 0 8px rgba(243, 156, 18, 0); }
            100% { transform: scale(0.96); box-shadow: 0 0 0 0 rgba(243, 156, 18, 0); }
        }
        .timeline-content {
            flex: 1;
        }
        .sidebar-overlay {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(0,0,0,0.5);
            z-index: 1035;
        }
        @media (max-width: 991.98px) {
            .customer-sidebar {
                transform: translateX(-100%);
            }
            .customer-sidebar.show {
                transform: translateX(0);
            }
            .customer-main-wrapper {
                margin-left: 0;
            }
            .sidebar-overlay.show {
                display: block;
            }
        }
    </style>
</head>
<body>
<div class="sidebar-overlay" id="customerSidebarOverlay"></div>
