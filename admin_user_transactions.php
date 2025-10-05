<?php
require_once 'includes/functions.php';
require_once 'config/database.php';

// التحقق من صلاحيات المالك
if (!isOwner()) {
    showMessage('ليس لديك صلاحية للوصول إلى هذه الصفحة', 'danger');
    redirect('dashboard.php');
}

// التحقق من وجود user_id
if (!isset($_GET['user_id']) || !is_numeric($_GET['user_id'])) {
    showMessage('معرف المستخدم غير صحيح', 'danger');
    redirect('admin_cashboxes.php');
}

$user_id = intval($_GET['user_id']);

try {
    $pdo = getDBConnection();
    
    // جلب معلومات المستخدم
    $sql = "SELECT id, username, full_name, role FROM users WHERE id = ?";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$user_id]);
    $user = $stmt->fetch();
    
    if (!$user) {
        showMessage('المستخدم غير موجود', 'danger');
        redirect('admin_cashboxes.php');
    }
    
    // جلب معاملات المستخدم
    $sql = "SELECT * FROM transactions WHERE user_id = ? ORDER BY created_at DESC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$user_id]);
    $transactions = $stmt->fetchAll();
    
    // حساب إحصائيات المستخدم
    $total_income = 0;
    $total_expense = 0;
    foreach ($transactions as $transaction) {
        if ($transaction['type'] == 'income') {
            $total_income += $transaction['amount'];
        } else {
            $total_expense += $transaction['amount'];
        }
    }
    $net_balance = $total_income - $total_expense;
    
} catch (PDOException $e) {
    showMessage('خطأ في تحميل البيانات: ' . $e->getMessage(), 'error');
    $user = null;
    $transactions = [];
    $total_income = $total_expense = $net_balance = 0;
}

$pageTitle = 'معاملات المستخدم - ' . ($user ? $user['full_name'] : 'غير محدد');

include 'includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h2><i class="bi bi-person-lines-fill me-2"></i>معاملات المستخدم</h2>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb">
                <li class="breadcrumb-item"><a href="admin_panel.php">لوحة الإدارة</a></li>
                <li class="breadcrumb-item"><a href="admin_cashboxes.php">الصناديق</a></li>
                <li class="breadcrumb-item active">معاملات المستخدم</li>
            </ol>
        </nav>
    </div>
    <div>
        <a href="admin_cashboxes.php" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-right me-2"></i>العودة للصناديق
        </a>
    </div>
</div>

<?php if ($user): ?>
<!-- معلومات المستخدم -->
<div class="row mb-4">
    <div class="col-md-4">
        <div class="card border-0 shadow-sm h-100" style="background: linear-gradient(135deg, #007bff 0%, #0056b3 100%);">
            <div class="card-body text-white">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h2 class="mb-1 fw-bold"><?php echo htmlspecialchars($user['full_name']); ?></h2>
                        <p class="mb-0 opacity-75">@<?php echo htmlspecialchars($user['username']); ?></p>
                        <small class="opacity-75"><?php echo ucfirst($user['role']); ?></small>
                    </div>
                    <div class="text-end">
                        <i class="bi bi-person-circle display-4 opacity-50"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <div class="col-md-4">
        <div class="card border-0 shadow-sm h-100" style="background: linear-gradient(135deg, #28a745 0%, #20c997 100%);">
            <div class="card-body text-white">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h2 class="mb-1 fw-bold"><?php echo formatCurrency($total_income); ?></h2>
                        <p class="mb-0 opacity-75">إجمالي القبض</p>
                    </div>
                    <div class="text-end">
                        <i class="bi bi-arrow-up-circle display-4 opacity-50"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <div class="col-md-4">
        <div class="card border-0 shadow-sm h-100" style="background: linear-gradient(135deg, #dc3545 0%, #fd7e14 100%);">
            <div class="card-body text-white">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h2 class="mb-1 fw-bold"><?php echo formatCurrency($total_expense); ?></h2>
                        <p class="mb-0 opacity-75">إجمالي الصرف</p>
                    </div>
                    <div class="text-end">
                        <i class="bi bi-arrow-down-circle display-4 opacity-50"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- الرصيد الصافي -->
<div class="row mb-4">
    <div class="col-12">
        <div class="card border-0 shadow-sm" style="background: linear-gradient(135deg, <?php echo $net_balance >= 0 ? '#28a745 0%, #20c997 100%' : '#dc3545 0%, #fd7e14 100%'; ?>);">
            <div class="card-body text-white text-center">
                <h1 class="mb-2 fw-bold"><?php echo formatCurrency($net_balance); ?></h1>
                <p class="mb-0 opacity-75 fs-5">الرصيد الصافي</p>
            </div>
        </div>
    </div>
</div>

<!-- جدول المعاملات -->
<div class="card border-0 shadow-sm">
    <div class="card-header bg-white border-0">
        <h5 class="mb-0">
            <i class="bi bi-list-ul me-2"></i>معاملات المستخدم (<?php echo count($transactions); ?> معاملة)
        </h5>
    </div>
    <div class="card-body p-0">
        <?php if (empty($transactions)): ?>
        <div class="text-center py-5">
            <i class="bi bi-inbox display-4 text-muted"></i>
            <p class="text-muted mt-3">لا توجد معاملات مالية لهذا المستخدم</p>
        </div>
        <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead class="table-light">
                    <tr>
                        <th>#</th>
                        <th>النوع</th>
                        <th>الفئة</th>
                        <th>المبلغ</th>
                        <th>الوصف</th>
                        <th>التاريخ</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($transactions as $index => $transaction): ?>
                    <tr>
                        <td>
                            <span class="badge bg-secondary"><?php echo $index + 1; ?></span>
                        </td>
                        <td>
                            <span class="badge bg-<?php echo $transaction['type'] == 'income' ? 'success' : 'danger'; ?>">
                                <?php echo $transaction['type'] == 'income' ? 'قبض' : 'صرف'; ?>
                            </span>
                        </td>
                        <td>
                            <span class="text-muted"><?php echo htmlspecialchars($transaction['category'] ?? '-'); ?></span>
                        </td>
                        <td>
                            <strong class="text-<?php echo $transaction['type'] == 'income' ? 'success' : 'danger'; ?>">
                                <?php echo formatCurrency($transaction['amount']); ?>
                            </strong>
                        </td>
                        <td>
                            <?php if (!empty($transaction['description'])): ?>
                                <span><?php echo htmlspecialchars($transaction['description']); ?></span>
                            <?php else: ?>
                                <span class="text-muted">-</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <small><?php 
                                if (!empty($transaction['created_at'])) {
                                    echo date('Y-m-d H:i', strtotime($transaction['created_at']));
                                } else {
                                    echo 'غير محدد';
                                }
                            ?></small>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php else: ?>
<div class="alert alert-danger">
    <i class="bi bi-exclamation-triangle me-2"></i>
    لا يمكن تحميل معلومات المستخدم
</div>
<?php endif; ?>

<?php include 'includes/footer.php'; ?>
