<?php
require_once 'includes/functions.php';
require_once 'config/database.php';

// التحقق من تسجيل الدخول وصلاحيات المالك
if (!isLoggedIn()) {
    redirect('login.php');
}

if (!isOwner()) {
    showMessage('ليس لديك صلاحية للوصول إلى هذه الصفحة', 'danger');
    redirect('dashboard.php');
}

$pageTitle = 'لوحة الإدارة - Owner Panel';

try {
    $pdo = getDBConnection();
    
    // إحصائيات سريعة
    $stats = [
        'users' => $pdo->query("SELECT COUNT(*) as count FROM users")->fetch()['count'],
        'warehouses' => $pdo->query("SELECT COUNT(*) as count FROM warehouses")->fetch()['count'],
        'products' => $pdo->query("SELECT COUNT(*) as count FROM products")->fetch()['count'],
        'lists' => $pdo->query("SELECT COUNT(*) as count FROM lists")->fetch()['count'],
        'transactions' => $pdo->query("SELECT COUNT(*) as count FROM transactions")->fetch()['count']
    ];
    
} catch (PDOException $e) {
    showMessage('خطأ في تحميل البيانات: ' . $e->getMessage(), 'error');
    $stats = ['users' => 0, 'warehouses' => 0, 'products' => 0, 'lists' => 0, 'transactions' => 0];
}

include 'includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h2><i class="bi bi-shield-check me-2"></i>لوحة الإدارة</h2>
        <p class="text-muted mb-0">إدارة شاملة للنظام - صلاحيات المالك</p>
    </div>
    <div class="badge bg-primary fs-6">
        <i class="bi bi-crown me-1"></i>Owner Panel
    </div>
</div>

<!-- إحصائيات سريعة -->
<div class="row mb-4">
    <div class="col-md-3 col-sm-6 mb-3">
        <div class="card bg-dark text-white">
            <div class="card-body text-center">
                <i class="bi bi-people fs-1 mb-2"></i>
                <h4><?php echo $stats['users']; ?></h4>
                <small>المستخدمين</small>
            </div>
        </div>
    </div>
    <div class="col-md-3 col-sm-6 mb-3">
        <div class="card bg-dark text-white">
            <div class="card-body text-center">
                <i class="bi bi-box fs-1 mb-2"></i>
                <h4><?php echo $stats['products']; ?></h4>
                <small>المنتجات</small>
            </div>
        </div>
    </div>
    <div class="col-md-3 col-sm-6 mb-3">
        <div class="card bg-dark text-white">
            <div class="card-body text-center">
                <i class="bi bi-list fs-1 mb-2"></i>
                <h4><?php echo $stats['lists']; ?></h4>
                <small>القوائم</small>
            </div>
        </div>
    </div>
    <div class="col-md-3 col-sm-6 mb-3">
        <div class="card bg-dark text-white">
            <div class="card-body text-center">
                <i class="bi bi-credit-card fs-1 mb-2"></i>
                <h4><?php echo $stats['transactions']; ?></h4>
                <small>المعاملات</small>
            </div>
        </div>
    </div>
</div>

<!-- الميزات الإدارية الخمس -->
<div class="row">
    <!-- 1. إنشاء مستخدمين ومخازن -->
    <div class="col-lg-6 col-md-12 mb-4">
        <div class="card h-100">
            <div class="card-header bg-primary text-white">
                <h5 class="mb-0"><i class="bi bi-person-plus me-2"></i>إدارة المستخدمين والمخازن</h5>
            </div>
            <div class="card-body">
                <p class="card-text">إنشاء وإدارة حسابات المستخدمين وإنشاء المخازن الخاصة بهم</p>
                <div class="d-grid gap-2">
                    <a href="admin_users.php" class="btn btn-primary">
                        <i class="bi bi-people me-2"></i>إدارة المستخدمين
                    </a>
                    <a href="admin_warehouses.php" class="btn btn-outline-primary">
                        <i class="bi bi-building me-2"></i>إدارة المخازن
                    </a>
                </div>
            </div>
        </div>
    </div>
    
    <!-- 2. نسخ المنتجات وتعديل الأسعار -->
    <div class="col-lg-6 col-md-12 mb-4">
        <div class="card h-100">
            <div class="card-header bg-success text-white">
                <h5 class="mb-0"><i class="bi bi-box-seam me-2"></i>إدارة المنتجات والأسعار</h5>
            </div>
            <div class="card-body">
                <p class="card-text">نسخ المنتجات للمستخدمين وتعديل أسعار خاصة لكل مستخدم</p>
                <div class="d-grid gap-2">
                    <a href="admin_products.php" class="btn btn-success">
                        <i class="bi bi-box me-2"></i>إدارة جميع المنتجات
                    </a>
                    <a href="admin_copy_products.php" class="btn btn-outline-success">
                        <i class="bi bi-files me-2"></i>نسخ المنتجات للمستخدمين
                    </a>
                </div>
            </div>
        </div>
    </div>
    
    <!-- 3. عرض صناديق المستخدمين -->
    <div class="col-lg-6 col-md-12 mb-4">
        <div class="card h-100">
            <div class="card-header bg-warning text-white">
                <h5 class="mb-0"><i class="bi bi-wallet2 me-2"></i>مراقبة الصناديق</h5>
            </div>
            <div class="card-body">
                <p class="card-text">عرض ومراقبة جميع صناديق المستخدمين ومعاملاتهم المالية</p>
                <div class="d-grid gap-2">
                    <a href="admin_cashboxes.php" class="btn btn-warning">
                        <i class="bi bi-cash-stack me-2"></i>عرض جميع الصناديق
                    </a>
                </div>
            </div>
        </div>
    </div>
    
    <!-- 4. عرض قوائم المستخدمين -->
    <div class="col-lg-6 col-md-12 mb-4">
        <div class="card h-100">
            <div class="card-header bg-info text-white">
                <h5 class="mb-0"><i class="bi bi-list-ul me-2"></i>مراقبة القوائم</h5>
            </div>
            <div class="card-body">
                <div class="row mb-3">
                    <div class="col-6">
                        <div class="text-center">
                            <h3 class="text-info mb-0"><?php echo $stats['lists']; ?></h3>
                            <small class="text-muted">إجمالي القوائم</small>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="text-center">
                            <h3 class="text-success mb-0"><?php 
                                try {
                                    $activeLists = $pdo->query("SELECT COUNT(*) as count FROM lists WHERE status = 'active'")->fetch()['count'];
                                    echo $activeLists;
                                } catch (Exception $e) {
                                    echo '0';
                                }
                            ?></h3>
                            <small class="text-muted">قوائم نشطة</small>
                        </div>
                    </div>
                </div>
                <p class="card-text">عرض ومشاهدة جميع قوائم الشراء لكافة المستخدمين</p>
                <div class="d-grid gap-2">
                    <a href="admin_lists.php" class="btn btn-info">
                        <i class="bi bi-eye me-2"></i>عرض جميع القوائم
                    </a>
                    <a href="admin_list_products.php" class="btn btn-outline-info">
                        <i class="bi bi-box-seam me-2"></i>منتجات القوائم
                    </a>
                </div>
            </div>
        </div>
    </div>
    
    <!-- 5. إدارة إعدادات الكشوفات -->
    <div class="col-lg-6 col-md-12 mb-4">
        <div class="card h-100">
            <div class="card-header bg-secondary text-white">
                <h5 class="mb-0"><i class="bi bi-gear me-2"></i>إدارة إعدادات الكشوفات</h5>
            </div>
            <div class="card-body">
                <p class="card-text">إدارة متغيرات الاتصال بالموقع الخارجي المسؤول عن الكشوفات</p>
                <div class="d-grid gap-2">
                    <a href="admin_kashf_settings.php" class="btn btn-secondary">
                        <i class="bi bi-sliders me-2"></i>إعدادات الكشوفات
                    </a>
                </div>
            </div>
        </div>
    </div>
    
    <!-- 6. عرض قاعدة البيانات -->
    <div class="col-lg-6 col-md-12 mb-4">
        <div class="card h-100">
            <div class="card-header bg-danger text-white">
                <h5 class="mb-0"><i class="bi bi-database me-2"></i>مراقبة قاعدة البيانات</h5>
            </div>
            <div class="card-body">
                <p class="card-text">عرض ومشاهدة جميع حقول وجداول قاعدة البيانات</p>
                <div class="d-grid gap-2">
                    <a href="admin_database.php" class="btn btn-danger">
                        <i class="bi bi-database-gear me-2"></i>عرض جميع الجداول
                    </a>
                </div>
            </div>
        </div>
    </div>
    
    <!-- 7. عرض قاعدة البيانات التفصيلي -->
    <div class="col-lg-12 mb-4">
        <div class="card h-100">
            <div class="card-header bg-dark text-white">
                <h5 class="mb-0"><i class="bi bi-table me-2"></i>عرض الجداول التفصيلي</h5>
            </div>
            <div class="card-body">
                <p class="card-text">عرض ومشاهدة جداول محددة من قاعدة البيانات</p>
                <div class="row">
                    <div class="col-md-3 mb-2">
                        <a href="admin_database.php?table=users" class="btn btn-outline-dark w-100">
                            <i class="bi bi-people me-2"></i>جدول المستخدمين
                        </a>
                    </div>
                    <div class="col-md-3 mb-2">
                        <a href="admin_database.php?table=products" class="btn btn-outline-dark w-100">
                            <i class="bi bi-box me-2"></i>جدول المنتجات
                        </a>
                    </div>
                    <div class="col-md-3 mb-2">
                        <a href="admin_database.php?table=lists" class="btn btn-outline-dark w-100">
                            <i class="bi bi-list me-2"></i>جدول القوائم
                        </a>
                    </div>
                    <div class="col-md-3 mb-2">
                        <a href="admin_database.php?table=transactions" class="btn btn-outline-dark w-100">
                            <i class="bi bi-credit-card me-2"></i>جدول المعاملات
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- تنبيه أمني -->
<div class="alert alert-warning" role="alert">
    <i class="bi bi-shield-exclamation me-2"></i>
    <strong>تنبيه أمني:</strong> هذه الصفحة تحتوي على صلاحيات إدارية متقدمة. يرجى استخدامها بحذر وعدم مشاركة بيانات الوصول مع أشخاص غير مخولين.
</div>

<?php include 'includes/footer.php'; ?>