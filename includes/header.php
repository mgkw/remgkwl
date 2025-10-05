<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $pageTitle ?? 'النظام'; ?></title>
    
    <!-- Bootstrap 5.3 RTL CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.rtl.min.css" rel="stylesheet">
    <!-- Bootstrap Icons -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
    <!-- Select2 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <link href="https://cdn.jsdelivr.net/npm/select2-bootstrap-5-theme@1.3.0/dist/select2-bootstrap-5-theme.min.css" rel="stylesheet" />
    <!-- Custom CSS -->
    <link href="assets/css/style.css" rel="stylesheet">
    <!-- Mobile Tables CSS -->
    <link href="assets/css/mobile-tables.css" rel="stylesheet">
    
    <style>
        /* Fix for brand name direction */
        .brand-name {
            direction: ltr !important;
            unicode-bidi: bidi-override !important;
        }
        
        /* Admin Panel Styles */
        .dropdown-menu .dropdown-item {
            transition: all 0.2s ease-in-out;
        }
        .dropdown-menu .dropdown-item:hover {
            background-color: #f8f9fa;
            transform: translateX(-2px);
        }
        .dropdown-menu .dropdown-item.active {
            background-color: #0d6efd;
            color: white;
        }
        .navbar-nav .nav-link.active {
            background-color: rgba(13, 110, 253, 0.1);
            border-radius: 5px;
        }
        .admin-panel-badge {
            background: linear-gradient(45deg, #ff6b6b, #ffd93d);
            color: white;
            font-size: 0.75rem;
            padding: 2px 6px;
            border-radius: 10px;
            margin-right: 5px;
        }
    </style>
</head>
<body class="bg-light text-dark">
    <?php if (isLoggedIn()): ?>
    <!-- Top Navigation Bar -->
    <nav class="navbar navbar-expand-lg navbar-dark bg-dark border-bottom border-secondary sticky-top">
        <div class="container-fluid">
            <!-- Brand -->
            <a class="navbar-brand fw-bold" href="dashboard.php">
                <i class="bi bi-box-seam-fill text-primary me-2"></i>
                <span class="brand-name">7!saby</span>
            </a>
            
            <!-- Mobile Toggle -->
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            
            <!-- Navigation Menu -->
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav me-auto">
                    <li class="nav-item">
                        <a class="nav-link <?php echo basename($_SERVER['PHP_SELF']) == 'dashboard.php' ? 'active' : ''; ?>" href="dashboard.php">
                            <i class="bi bi-house me-1"></i>
                            الرئيسية
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php echo basename($_SERVER['PHP_SELF']) == 'products.php' ? 'active' : ''; ?>" href="products.php">
                            <i class="bi bi-box-seam me-1"></i>
                            المنتجات
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php echo basename($_SERVER['PHP_SELF']) == 'lists.php' ? 'active' : ''; ?>" href="lists.php">
                            <i class="bi bi-list-ul me-1"></i>
                            القوائم
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php echo basename($_SERVER['PHP_SELF']) == 'cashbox.php' ? 'active' : ''; ?>" href="cashbox.php">
                            <i class="bi bi-cash-coin me-1"></i>
                            الصندوق
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php echo basename($_SERVER['PHP_SELF']) == 'statistics.php' ? 'active' : ''; ?>" href="statistics.php">
                            <i class="bi bi-pie-chart me-1"></i>
                            الإحصائيات
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php echo basename($_SERVER['PHP_SELF']) == 'promotion_suggestions.php' ? 'active' : ''; ?>" href="promotion_suggestions.php">
                            <i class="bi bi-graph-up-arrow me-1"></i>
                            اقتراحات الترويج
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php echo basename($_SERVER['PHP_SELF']) == 'transactions.php' ? 'active' : ''; ?>" href="transactions.php">
                            <i class="bi bi-arrow-left-right me-1"></i>
                            الحركات
                        </a>
                    </li>
                    
                    <?php if (isOwner()): ?>
                    <li class="nav-item">
                        <a class="nav-link <?php echo basename($_SERVER['PHP_SELF']) == 'reports.php' ? 'active' : ''; ?>" href="reports.php">
                            <i class="bi bi-graph-up me-1"></i>
                            التقارير
                        </a>
                    </li>
                    
                    <!-- Admin Panel Dropdown -->
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle <?php echo in_array(basename($_SERVER['PHP_SELF']), ['admin_panel.php', 'admin_users.php', 'admin_database.php', 'admin_cashboxes.php', 'admin_lists.php', 'admin_products.php']) ? 'active' : ''; ?>" 
                           href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                            <i class="bi bi-shield-lock me-1"></i>
                            <span class="admin-panel-badge">ADMIN</span>
                            لوحة الإدارة
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end">
                            <li><a class="dropdown-item <?php echo basename($_SERVER['PHP_SELF']) == 'admin_panel.php' ? 'active' : ''; ?>" href="admin_panel.php">
                                <i class="bi bi-speedometer2 me-1"></i>
                                لوحة التحكم
                            </a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item <?php echo basename($_SERVER['PHP_SELF']) == 'admin_users.php' ? 'active' : ''; ?>" href="admin_users.php">
                                <i class="bi bi-people me-1"></i>
                                إدارة المستخدمين والمخازن
                            </a></li>
                            <li><a class="dropdown-item <?php echo basename($_SERVER['PHP_SELF']) == 'admin_products.php' ? 'active' : ''; ?>" href="admin_products.php">
                                <i class="bi bi-box-seam me-1"></i>
                                إدارة المنتجات والأسعار
                            </a></li>
                            <li><a class="dropdown-item <?php echo basename($_SERVER['PHP_SELF']) == 'admin_cashboxes.php' ? 'active' : ''; ?>" href="admin_cashboxes.php">
                                <i class="bi bi-cash-stack me-1"></i>
                                مراقبة الصناديق المالية
                            </a></li>
                            <li><a class="dropdown-item <?php echo basename($_SERVER['PHP_SELF']) == 'admin_lists.php' ? 'active' : ''; ?>" href="admin_lists.php">
                                <i class="bi bi-list-check me-1"></i>
                                مراقبة القوائم
                            </a></li>
                            <li><a class="dropdown-item <?php echo basename($_SERVER['PHP_SELF']) == 'admin_database.php' ? 'active' : ''; ?>" href="admin_database.php">
                                <i class="bi bi-database me-1"></i>
                                عرض قاعدة البيانات
                            </a></li>
                        </ul>
                    </li>
                    <?php endif; ?>
                </ul>
                
                <!-- User Menu -->
                <ul class="navbar-nav">
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown">
                            <i class="bi bi-person-circle me-1"></i>
                            <?php echo $_SESSION['username'] ?? 'المستخدم'; ?>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end">
                            <li><a class="dropdown-item" href="profile.php">
                                <i class="bi bi-person me-2"></i>الملف الشخصي
                            </a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item text-danger" href="logout.php">
                                <i class="bi bi-box-arrow-right me-2"></i>تسجيل الخروج
                            </a></li>
                        </ul>
                    </li>
                </ul>
            </div>
        </div>
    </nav>
    
    <!-- Main Content -->
    <main class="container-fluid py-3">
        <!-- Compact Page Header -->
        <div class="row mb-3">
            <div class="col-12">
                <div class="compact-page-header">
                    <div class="d-flex justify-content-between align-items-center">
                        <div class="d-flex align-items-center">
                            <div class="page-icon-wrapper">
                                <i class="bi bi-<?php echo $pageIcon ?? 'house'; ?>"></i>
                            </div>
                            <div class="ms-3">
                                <h1 class="page-title mb-0">
                                    <?php echo $pageTitle ?? 'لوحة التحكم'; ?>
                                </h1>
                                <?php if (isset($pageDescription)): ?>
                                <p class="page-description mb-0"><?php echo $pageDescription; ?></p>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="text-end">
                            <small class="text-muted" id="current-time"></small>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Messages -->
        <?php displayMessage(); ?>
    <?php endif; ?>
