<?php
require_once 'includes/functions.php';
require_once 'config/database.php';

// التحقق من صلاحيات المالك
if (!isOwner()) {
    showMessage('ليس لديك صلاحية للوصول إلى هذه الصفحة', 'danger');
    redirect('dashboard.php');
}

$pageTitle = 'مراقبة جميع الصناديق - Owner Panel';

try {
    $pdo = getDBConnection();
    
    // جلب إحصائيات جميع المستخدمين مع صناديقهم
    $sql = "SELECT u.id, u.username, u.full_name, u.role,
                   COALESCE(SUM(CASE WHEN t.type = 'income' THEN t.amount ELSE 0 END), 0) as total_income,
                   COALESCE(SUM(CASE WHEN t.type = 'expense' THEN t.amount ELSE 0 END), 0) as total_expense,
                   COALESCE(SUM(CASE WHEN t.type = 'income' THEN t.amount ELSE -t.amount END), 0) as net_balance,
                   COUNT(t.id) as transactions_count
            FROM users u 
            LEFT JOIN transactions t ON u.id = t.user_id
            GROUP BY u.id, u.username, u.full_name, u.role
            ORDER BY net_balance DESC";
    $stmt = $pdo->query($sql);
    $users_cashboxes = $stmt->fetchAll();
    
    // إحصائيات عامة
    $total_stats = [
        'total_income' => array_sum(array_column($users_cashboxes, 'total_income')),
        'total_expense' => array_sum(array_column($users_cashboxes, 'total_expense')),
        'total_balance' => array_sum(array_column($users_cashboxes, 'net_balance')),
        'active_users' => count(array_filter($users_cashboxes, function($u) { return $u['transactions_count'] > 0; }))
    ];
    
    // جلب آخر المعاملات
    $sql = "SELECT t.*, u.full_name as user_name 
            FROM transactions t 
            JOIN users u ON t.user_id = u.id 
            ORDER BY t.created_at DESC 
            LIMIT 20";
    $stmt = $pdo->query($sql);
    $recent_transactions = $stmt->fetchAll();
    
} catch (PDOException $e) {
    showMessage('خطأ في تحميل البيانات: ' . $e->getMessage(), 'error');
    $users_cashboxes = [];
    $recent_transactions = [];
    $total_stats = ['total_income' => 0, 'total_expense' => 0, 'total_balance' => 0, 'active_users' => 0];
}

include 'includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h2><i class="bi bi-wallet2 me-2"></i>مراقبة جميع الصناديق</h2>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb">
                <li class="breadcrumb-item"><a href="admin_panel.php">لوحة الإدارة</a></li>
                <li class="breadcrumb-item active">الصناديق</li>
            </ol>
        </nav>
    </div>
    <div class="badge bg-warning fs-6">
        <i class="bi bi-eye me-1"></i>مراقبة فقط
    </div>
</div>

<!-- الإحصائيات العامة -->
<div class="row mb-4">
    <div class="col-md-3 col-sm-6 mb-3">
        <div class="card border-0 shadow-sm h-100" style="background: linear-gradient(135deg, #28a745 0%, #20c997 100%);">
            <div class="card-body text-white">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h2 class="mb-1 fw-bold"><?php echo formatCurrency($total_stats['total_income']); ?></h2>
                        <p class="mb-0 opacity-75">إجمالي القبض</p>
                    </div>
                    <div class="text-end">
                        <i class="bi bi-arrow-up-circle display-4 opacity-50"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-md-3 col-sm-6 mb-3">
        <div class="card border-0 shadow-sm h-100" style="background: linear-gradient(135deg, #dc3545 0%, #fd7e14 100%);">
            <div class="card-body text-white">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h2 class="mb-1 fw-bold"><?php echo formatCurrency($total_stats['total_expense']); ?></h2>
                        <p class="mb-0 opacity-75">إجمالي الصرف</p>
                    </div>
                    <div class="text-end">
                        <i class="bi bi-arrow-down-circle display-4 opacity-50"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-md-3 col-sm-6 mb-3">
        <div class="card border-0 shadow-sm h-100" style="background: linear-gradient(135deg, #007bff 0%, #6610f2 100%);">
            <div class="card-body text-white">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h2 class="mb-1 fw-bold"><?php echo formatCurrency($total_stats['total_balance']); ?></h2>
                        <p class="mb-0 opacity-75">الرصيد الإجمالي</p>
                    </div>
                    <div class="text-end">
                        <i class="bi bi-wallet2 display-4 opacity-50"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-md-3 col-sm-6 mb-3">
        <div class="card border-0 shadow-sm h-100" style="background: linear-gradient(135deg, #17a2b8 0%, #6f42c1 100%);">
            <div class="card-body text-white">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h2 class="mb-1 fw-bold"><?php echo $total_stats['active_users']; ?></h2>
                        <p class="mb-0 opacity-75">المستخدمين النشطين</p>
                    </div>
                    <div class="text-end">
                        <i class="bi bi-people display-4 opacity-50"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- صناديق المستخدمين -->
<div class="card mb-4 border-0 shadow-sm">
    <div class="card-header bg-gradient-primary text-white">
        <h5 class="mb-0"><i class="bi bi-wallet2 me-2"></i>صناديق المستخدمين</h5>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover mb-0 table-mobile-enhanced" id="adminCashboxUsersTable">
                <thead class="table-light">
                    <tr>
                        <th>المستخدم</th>
                        <th>الدور</th>
                        <th>إجمالي القبض</th>
                        <th>إجمالي الصرف</th>
                        <th>الرصيد الصافي</th>
                        <th>عدد المعاملات</th>
                        <th>الحالة</th>
                        <th>الإجراءات</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($users_cashboxes as $user): ?>
                    <tr>
                        <td>
                            <div>
                                <strong><?php echo htmlspecialchars($user['full_name']); ?></strong>
                                <small class="d-block text-muted">@<?php echo htmlspecialchars($user['username']); ?></small>
                            </div>
                        </td>
                        <td>
                            <span class="badge bg-<?php echo $user['role'] == 'owner' ? 'danger' : ($user['role'] == 'admin' ? 'warning' : 'info'); ?>">
                                <?php echo $user['role']; ?>
                            </span>
                        </td>
                        <td>
                            <span class="text-success fw-bold">
                                <?php echo formatCurrency($user['total_income']); ?>
                            </span>
                        </td>
                        <td>
                            <span class="text-danger fw-bold">
                                <?php echo formatCurrency($user['total_expense']); ?>
                            </span>
                        </td>
                        <td>
                            <span class="fw-bold text-<?php echo $user['net_balance'] >= 0 ? 'success' : 'danger'; ?>">
                                <?php echo formatCurrency($user['net_balance']); ?>
                            </span>
                        </td>
                        <td>
                            <span class="badge bg-secondary">
                                <?php echo $user['transactions_count']; ?>
                            </span>
                        </td>
                        <td>
                            <span class="badge bg-<?php echo $user['transactions_count'] > 0 ? 'success' : 'secondary'; ?>">
                                <?php echo $user['transactions_count'] > 0 ? 'نشط' : 'غير نشط'; ?>
                            </span>
                        </td>
                        <td>
                            <a href="admin_user_transactions.php?user_id=<?php echo $user['id']; ?>" 
                               class="btn btn-sm btn-outline-primary" title="عرض المعاملات">
                                <i class="bi bi-list"></i>
                            </a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- آخر المعاملات -->
<div class="card border-0 shadow-sm">
    <div class="card-header bg-gradient-info text-white">
        <h5 class="mb-0"><i class="bi bi-clock-history me-2"></i>آخر المعاملات المالية (جميع المستخدمين)</h5>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover mb-0 table-mobile-enhanced" id="adminTransactionsTable">
                <thead class="table-light">
                    <tr>
                        <th>المستخدم</th>
                        <th>النوع</th>
                        <th>الفئة</th>
                        <th>المبلغ</th>
                        <th>الوصف</th>
                        <th>التاريخ</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($recent_transactions as $transaction): ?>
                    <tr>
                        <td>
                            <strong><?php echo htmlspecialchars($transaction['user_name']); ?></strong>
                        </td>
                        <td>
                            <span class="badge bg-<?php echo $transaction['type'] == 'income' ? 'success' : 'danger'; ?>">
                                <?php echo $transaction['type'] == 'income' ? 'قبض' : 'صرف'; ?>
                            </span>
                        </td>
                        <td><?php echo htmlspecialchars($transaction['category']); ?></td>
                        <td>
                            <span class="fw-bold text-<?php echo $transaction['type'] == 'income' ? 'success' : 'danger'; ?>">
                                <?php echo formatCurrency($transaction['amount']); ?>
                            </span>
                        </td>
                        <td>
                            <?php if ($transaction['description']): ?>
                                <span title="<?php echo htmlspecialchars($transaction['description']); ?>">
                                    <?php echo htmlspecialchars(substr($transaction['description'], 0, 30)); ?>
                                    <?php if (strlen($transaction['description']) > 30): ?>...<?php endif; ?>
                                </span>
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
        <?php if (empty($recent_transactions)): ?>
        <div class="text-center py-4">
            <i class="bi bi-inbox display-4 text-muted"></i>
            <p class="text-muted mt-3">لا توجد معاملات مالية</p>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php include 'includes/footer.php'; ?>