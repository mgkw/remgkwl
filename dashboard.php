<?php
require_once 'includes/functions.php';
require_once 'includes/header.php';

// التحقق من تسجيل الدخول
requireLogin();

$pageTitle = 'لوحة التحكم';
$pageIcon = 'speedometer2';
$pageDescription = 'مرحباً بك في نظام 7!saby - عرض شامل للإحصائيات والحركات المالية';

// الحصول على الإحصائيات
if (isOwner()) {
    $stats = getOwnerStats();
} else {
    $stats = getUserStats();
}

// الحصول على آخر الحركات
try {
    $pdo = getDBConnection();
    if (isOwner()) {
        $stmt = $pdo->prepare("
            SELECT t.*, u.full_name as user_name 
            FROM transactions t 
            JOIN users u ON t.user_id = u.id 
            ORDER BY t.created_at DESC 
            LIMIT 10
        ");
        $stmt->execute();
    } else {
        $stmt = $pdo->prepare("
            SELECT * FROM transactions 
            WHERE user_id = ? 
            ORDER BY created_at DESC 
            LIMIT 10
        ");
        $stmt->execute([$_SESSION['user_id']]);
    }
    $recent_transactions = $stmt->fetchAll();
} catch (PDOException $e) {
    $recent_transactions = [];
}
?>

<!-- إحصائيات سريعة -->
<div class="row g-4 mb-4">
    <div class="col-lg-3 col-md-6">
        <div class="stats-card fade-in-up">
            <div class="icon text-primary">
                <?php if (isOwner()): ?>
                    <i class="bi bi-people"></i>
                <?php else: ?>
                    <i class="bi bi-list-ul"></i>
                <?php endif; ?>
            </div>
            <div class="number">
                <?php if (isOwner()): ?>
                    <?php echo $stats['users_count'] ?? 0; ?>
                <?php else: ?>
                    <?php echo $stats['lists_count'] ?? 0; ?>
                <?php endif; ?>
            </div>
            <div class="label">
                <?php if (isOwner()): ?>
                    المستخدمين
                <?php else: ?>
                    عدد القوائم
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <div class="col-lg-3 col-md-6">
        <div class="stats-card fade-in-up">
            <div class="icon text-success">
                <i class="bi bi-box-seam"></i>
            </div>
            <div class="number"><?php echo $stats['products_count'] ?? 0; ?></div>
            <div class="label">المنتجات</div>
        </div>
    </div>
    
    <div class="col-lg-3 col-md-6">
        <div class="stats-card fade-in-up">
            <div class="icon text-info">
                <i class="bi bi-arrow-up-circle"></i>
            </div>
            <div class="number"><?php echo formatCurrency($stats['total_income'] ?? 0); ?></div>
            <div class="label">إجمالي الدخل</div>
        </div>
    </div>
    
    <div class="col-lg-3 col-md-6">
        <div class="stats-card fade-in-up">
            <div class="icon text-warning">
                <i class="bi bi-arrow-down-circle"></i>
            </div>
            <div class="number"><?php echo formatCurrency($stats['total_expenses'] ?? 0); ?></div>
            <div class="label">إجمالي المصروفات</div>
        </div>
    </div>
</div>

<!-- المحتوى الرئيسي -->
<div class="row g-4">
    <!-- آخر الحركات المالية -->
    <div class="col-lg-8">
        <div class="card fade-in-up">
            <div class="card-header">
                <h5 class="mb-0">
                    <i class="bi bi-clock-history me-2"></i>
                    آخر الحركات المالية
                </h5>
            </div>
            <div class="card-body">
                <?php if (empty($recent_transactions)): ?>
                    <div class="text-center text-muted py-5">
                        <i class="bi bi-inbox display-1 opacity-50"></i>
                        <h5 class="mt-3">لا توجد حركات مالية</h5>
                        <p class="text-muted">ابدأ بإضافة حركات مالية جديدة</p>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <?php if (isOwner()): ?>
                                    <th>المستخدم</th>
                                    <?php endif; ?>
                                    <th>النوع</th>
                                    <th>الفئة</th>
                                    <th>المبلغ</th>
                                    <th>التاريخ</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recent_transactions as $transaction): ?>
                                <tr>
                                    <?php if (isOwner()): ?>
                                    <td>
                                        <div class="d-flex align-items-center">
                                            <i class="bi bi-person-circle me-2 text-muted"></i>
                                            <?php echo htmlspecialchars($transaction['user_name']); ?>
                                        </div>
                                    </td>
                                    <?php endif; ?>
                                    <td>
                                        <span class="badge <?php echo $transaction['type'] == 'income' ? 'badge-success' : 'badge-danger'; ?>">
                                            <i class="bi bi-<?php echo $transaction['type'] == 'income' ? 'arrow-up' : 'arrow-down'; ?> me-1"></i>
                                            <?php echo $transaction['type'] == 'income' ? 'قبض' : 'صرف'; ?>
                                        </span>
                                    </td>
                                    <td>
                                        <span class="text-muted">
                                            <?php echo htmlspecialchars($transaction['category'] ?? '-'); ?>
                                        </span>
                                    </td>
                                    <td class="currency fw-bold">
                                        <?php echo formatCurrency($transaction['amount']); ?>
                                    </td>
                                    <td class="text-muted">
                                        <small><?php echo formatDate($transaction['created_at']); ?></small>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <!-- إجراءات سريعة -->
    <div class="col-lg-4">
        <div class="card fade-in-up">
            <div class="card-header">
                <h5 class="mb-0">
                    <i class="bi bi-lightning me-2"></i>
                    إجراءات سريعة
                </h5>
            </div>
            <div class="card-body">
                <div class="d-grid gap-3">
                    <a href="products.php" class="btn btn-primary">
                        <i class="bi bi-box-seam me-2"></i>
                        إدارة المنتجات
                    </a>
                    
                    <a href="lists.php" class="btn btn-success">
                        <i class="bi bi-list-ul me-2"></i>
                        إدارة القوائم
                    </a>
                    
                    <a href="cashbox.php" class="btn btn-info">
                        <i class="bi bi-cash-coin me-2"></i>
                        الصندوق
                    </a>
                    
                    <a href="transactions.php" class="btn btn-warning">
                        <i class="bi bi-arrow-left-right me-2"></i>
                        جميع الحركات
                    </a>
                    
                    <?php if (isOwner()): ?>
                    <hr class="my-3">
                    <a href="users.php" class="btn btn-outline-light">
                        <i class="bi bi-people me-2"></i>
                        إدارة المستخدمين
                    </a>
                    
                    <a href="reports.php" class="btn btn-outline-light">
                        <i class="bi bi-graph-up me-2"></i>
                        التقارير
                    </a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once 'includes/footer.php'; ?>