<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $pageTitle ?? 'Admin Dashboard' ?> - BaleBibit</title>
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        :root {
            --bb-primary: #27ae60;
            --bb-primary-dark: #1e8449;
            --bb-secondary: #f39c12;
            --bb-dark: #2c3e50;
            --bb-light: #f8fbf9;
            --bb-sidebar-width: 250px;
        }
        body {
            font-family: 'Outfit', sans-serif;
            background-color: #f4f7f6;
            color: #333;
            overflow-x: hidden;
        }
        /* Sidebar Styling */
        .sidebar {
            width: var(--bb-sidebar-width);
            background: #ffffff;
            position: fixed;
            top: 0;
            bottom: 0;
            left: 0;
            z-index: 1000;
            box-shadow: 2px 0 15px rgba(0,0,0,0.05);
            transition: all 0.3s ease;
            overflow-y: auto;
        }
        .sidebar-brand {
            padding: 22px 20px;
            display: flex;
            align-items: center;
            gap: 12px;
            border-bottom: 1px solid #edf2ef;
        }
        .sidebar-brand img {
            height: 42px;
            width: auto;
        }
        .sidebar-brand span {
            font-size: 1.25rem;
            font-weight: 700;
            color: var(--bb-dark);
        }
        .sidebar-menu {
            padding: 15px 12px;
            list-style: none;
            margin: 0;
        }
        .sidebar-menu .menu-header {
            font-size: 0.75rem;
            text-transform: uppercase;
            font-weight: 700;
            color: #95a5a6;
            padding: 10px 14px 6px;
            letter-spacing: 0.5px;
        }
        .sidebar-menu a {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 11px 14px;
            border-radius: 8px;
            color: #555;
            text-decoration: none;
            font-weight: 500;
            transition: all 0.2s ease;
            margin-bottom: 3px;
        }
        .sidebar-menu a i {
            width: 20px;
            font-size: 1.1rem;
            color: #7f8c8d;
            text-align: center;
        }
        .sidebar-menu a:hover {
            background-color: #eafaf1;
            color: var(--bb-primary);
        }
        .sidebar-menu a:hover i {
            color: var(--bb-primary);
        }
        .sidebar-menu a.active {
            background-color: var(--bb-primary);
            color: #ffffff;
            font-weight: 600;
        }
        .sidebar-menu a.active i {
            color: #ffffff;
        }

        /* Main Content */
        .main-wrapper {
            margin-left: var(--bb-sidebar-width);
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            transition: all 0.3s ease;
        }
        .top-navbar {
            background: #ffffff;
            padding: 14px 25px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.03);
            display: flex;
            justify-content: space-between;
            align-items: center;
            position: sticky;
            top: 0;
            z-index: 999;
        }
        .content-area {
            padding: 28px 25px;
            flex: 1;
            animation: adminFadeIn 0.4s ease-out;
        }

        @keyframes adminFadeIn {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .btn {
            transition: all 0.25s cubic-bezier(0.25, 0.8, 0.25, 1);
        }
        .btn:active {
            transform: scale(0.97);
        }

        /* Stat Cards */
        .stat-card {
            background: #ffffff;
            border-radius: 12px;
            padding: 22px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.03);
            border: 1px solid #edf2ef;
            transition: transform 0.2s ease;
        }
        .stat-card:hover {
            transform: translateY(-3px);
        }
        .stat-icon {
            width: 50px;
            height: 50px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.4rem;
        }

        /* Tables & Badges */
        .card-custom {
            background: #ffffff;
            border-radius: 12px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.03);
            border: 1px solid #edf2ef;
            overflow: hidden;
        }
        .card-header-custom {
            background: #ffffff;
            padding: 18px 22px;
            border-bottom: 1px solid #edf2ef;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .badge-status {
            padding: 6px 10px;
            font-weight: 600;
            font-size: 0.75rem;
            border-radius: 6px;
        }

        @media (max-width: 991.98px) {
            .sidebar {
                left: -100%;
                z-index: 1050;
            }
            .sidebar.show {
                left: 0;
            }
            .main-wrapper {
                margin-left: 0;
            }
            .sidebar-overlay {
                display: none;
                position: fixed;
                inset: 0;
                background: rgba(0,0,0,0.45);
                backdrop-filter: blur(2px);
                z-index: 1040;
            }
            .sidebar-overlay.show {
                display: block;
            }
        }

        @media (max-width: 767.98px) {
            .top-navbar {
                padding: 12px 16px;
            }
            .content-area {
                padding: 18px 14px;
            }
            .card-header-custom {
                padding: 14px 16px;
                flex-wrap: wrap;
                gap: 8px;
            }
            .btn-group {
                flex-wrap: wrap;
            }
        }
    </style>
</head>
<body>
<div class="sidebar-overlay" id="sidebarOverlay"></div>

