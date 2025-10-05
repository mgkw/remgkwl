<?php
require_once 'includes/functions.php';
require_once 'config/database.php';

// التحقق من تسجيل الدخول
if (!isLoggedIn()) {
    redirect('login.php');
}

$pageTitle = 'الصندوق';

try {
    $pdo = getDBConnection();
    
    // معالجة إضافة حركة مالية
    if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] == 'add') {
        $type = sanitize($_POST['type']);
        $category = sanitize($_POST['category']);
        // إزالة الفواصل من المبلغ وتحويله لرقم
        $amount_str = str_replace(',', '', $_POST['amount']);
        $amount = floatval($amount_str);
        $description = sanitize($_POST['description']);
        
        if ($type && $category && $amount > 0) {
            $sql = "INSERT INTO transactions (type, category, amount, description, user_id, created_at) 
                    VALUES (?, ?, ?, ?, ?, NOW())";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$type, $category, $amount, $description, $_SESSION['user_id']]);
            showMessage('تم إضافة الحركة بنجاح', 'success');
        } else {
            showMessage('يرجى التأكد من صحة البيانات المدخلة', 'error');
        }
    }
    
    // جلب إحصائيات الصندوق للمستخدم الحالي فقط
    $sql = "SELECT 
                SUM(CASE WHEN type = 'income' THEN amount ELSE 0 END) as total_income,
                SUM(CASE WHEN type = 'expense' THEN amount ELSE 0 END) as total_expense,
                SUM(CASE WHEN type = 'income' THEN amount ELSE -amount END) as net_balance
            FROM transactions 
            WHERE user_id = ?";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$_SESSION['user_id']]);
    $balance = $stmt->fetch();
    
    // جلب إجمالي قوائم الشراء للمستخدم الحالي فقط (شامل الخارجية)
    $sql_lists = "SELECT 
        COALESCE(SUM(l.total_amount), 0) as total_lists_amount
        FROM lists l 
        WHERE l.status = 'completed' AND l.created_by = ?";
    $stmt_lists = $pdo->prepare($sql_lists);
    $stmt_lists->execute([$_SESSION['user_id']]);
    $lists_totals = $stmt_lists->fetch();
    
    // حساب الصافي (صافي الصندوق - قوائم الشراء)
    $net_cashbox = $balance['net_balance'] ?? 0;
    $total_lists = $lists_totals['total_lists_amount'] ?? 0;
    $final_net = $net_cashbox - $total_lists;
    
    // تحديد الفترة الزمنية للإحصائيات
    $time_filter = $_GET['time_filter'] ?? 'all';
    $where_conditions = ['user_id = ?'];
    $params = [$_SESSION['user_id']];
    
    switch ($time_filter) {
        case 'daily':
            $where_conditions[] = "DATE(created_at) = CURRENT_DATE";
            break;
        case 'weekly':
            $where_conditions[] = "created_at >= (CURRENT_TIMESTAMP - INTERVAL '1 week')";
            break;
        case 'monthly':
            $where_conditions[] = "created_at >= (CURRENT_TIMESTAMP - INTERVAL '1 month')";
            break;
        case 'yearly':
            $where_conditions[] = "created_at >= (CURRENT_TIMESTAMP - INTERVAL '1 year')";
            break;
        case 'all':
        default:
            // لا توجد شروط إضافية
            break;
    }
    
    $where_clause = 'WHERE ' . implode(' AND ', $where_conditions);
    
    // جلب الحركات الحديثة للمستخدم الحالي فقط مع الفلتر الزمني
    $sql = "SELECT * FROM transactions $where_clause ORDER BY created_at DESC LIMIT 20";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $transactions = $stmt->fetchAll();
    
    // جلب إحصائيات الفئات للمستخدم الحالي فقط مع الفلتر الزمني
    $sql = "SELECT category, type, SUM(amount) as total 
            FROM transactions 
            $where_clause
            GROUP BY category, type 
            ORDER BY total DESC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $category_stats = $stmt->fetchAll();
    
} catch (PDOException $e) {
    showMessage('خطأ في تحميل البيانات: ' . $e->getMessage(), 'error');
    $balance = ['total_income' => 0, 'total_expense' => 0, 'net_balance' => 0];
    $lists_totals = ['total_lists_amount' => 0];
    $final_net = 0;
    $transactions = $category_stats = [];
}

include 'includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h2>الصندوق</h2>
    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addTransactionModal">
        <i class="bi bi-plus-circle me-2"></i>إضافة حركة مالية
    </button>
</div>

<!-- كروت المجاميع المالية -->
<div class="row mb-4">
    <!-- صافي الصندوق -->
    <div class="col-md-4 col-sm-6 mb-3">
        <div class="card bg-primary">
            <div class="card-body">
                <div class="d-flex justify-content-between">
                    <div>
                        <h6 class="card-title text-dark">صافي الصندوق</h6>
                        <h4 class="mb-0 text-dark"><?php echo formatCurrency($balance['net_balance'] ?? 0); ?></h4>
                        <small class="text-dark">القبض - الصرف</small>
                    </div>
                    <div class="align-self-center">
                        <i class="bi bi-wallet2 fs-1 text-dark"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- إجمالي قوائم الشراء -->
    <div class="col-md-4 col-sm-6 mb-3">
        <div class="card bg-info">
            <div class="card-body">
                <div class="d-flex justify-content-between">
                    <div>
                        <h6 class="card-title text-dark">إجمالي قوائم الشراء</h6>
                        <h4 class="mb-0 text-dark"><?php echo formatCurrency($lists_totals['total_lists_amount'] ?? 0); ?></h4>
                        <small class="text-dark">المبلغ الإجمالي الكلي</small>
                    </div>
                    <div class="align-self-center">
                        <i class="bi bi-cart-fill fs-1 text-dark"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- الصافي النهائي -->
    <div class="col-md-4 col-sm-6 mb-3">
        <div class="card bg-<?php echo $final_net >= 0 ? 'success' : 'warning'; ?>">
            <div class="card-body">
                <div class="d-flex justify-content-between">
                    <div>
                        <h6 class="card-title text-dark">الصافي النهائي</h6>
                        <h4 class="mb-0 text-dark"><?php echo formatCurrency($final_net); ?></h4>
                        <small class="text-dark">صافي الصندوق - قوائم الشراء</small>
                    </div>
                    <div class="align-self-center">
                        <i class="bi bi-calculator fs-1 text-dark"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row">
    <!-- الحركات الحديثة -->
    <div class="col-md-8">
        <div class="card">
            <div class="card-header">
                <h5 class="mb-0">
                    الحركات الحديثة
                    <?php 
                    $filter_labels = [
                        'all' => 'جميع الحركات',
                        'daily' => 'اليوم',
                        'weekly' => 'هذا الأسبوع',
                        'monthly' => 'هذا الشهر',
                        'yearly' => 'هذا العام'
                    ];
                    if (isset($filter_labels[$time_filter])) {
                        echo '<small class="text-muted">(' . $filter_labels[$time_filter] . ')</small>';
                    }
                    ?>
                </h5>
            </div>
            <div class="card-body">
                <?php if (empty($transactions)): ?>
                    <div class="text-center text-muted py-4">
                        <i class="bi bi-receipt fs-1"></i>
                        <p class="mt-2">لا توجد حركات للفترة المحددة</p>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover table-mobile-enhanced" id="cashboxTable">
                            <thead>
                                <tr>
                                    <th>النوع</th>
                                    <th>الفئة</th>
                                    <th>المبلغ</th>
                                    <th>الوصف</th>
                                    <th>التاريخ</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($transactions as $transaction): ?>
                                <tr>
                                    <td>
                                        <span class="badge bg-<?php echo $transaction['type'] == 'income' ? 'success' : 'danger'; ?>">
                                            <?php echo $transaction['type'] == 'income' ? 'قبض' : 'صرف'; ?>
                                        </span>
                                    </td>
                                    <td><?php echo htmlspecialchars($transaction['category']); ?></td>
                                    <td><?php echo formatCurrency($transaction['amount']); ?></td>
                                    <td><?php echo htmlspecialchars($transaction['description'] ?? ''); ?></td>
                                    <td><?php echo formatDateArabic($transaction['created_at']); ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <!-- إحصائيات الفئات -->
    <div class="col-md-4">
        <div class="card">
            <div class="card-header">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <h5 class="mb-0">
                        <i class="bi bi-pie-chart me-2"></i>إحصائيات الفئات
                    </h5>
                    <a href="statistics.php" class="btn btn-outline-primary btn-sm">
                        <i class="bi bi-arrow-up-right me-1"></i>تفاصيل
                    </a>
                </div>
                <div class="btn-group w-100" role="group">
                    <a href="?time_filter=all" class="btn btn-sm <?php echo $time_filter == 'all' ? 'btn-primary' : 'btn-outline-primary'; ?>">
                        <i class="bi bi-calendar-check me-1"></i>الكل
                    </a>
                    <a href="?time_filter=daily" class="btn btn-sm <?php echo $time_filter == 'daily' ? 'btn-primary' : 'btn-outline-primary'; ?>">
                        <i class="bi bi-calendar-day me-1"></i>يومية
                    </a>
                    <a href="?time_filter=weekly" class="btn btn-sm <?php echo $time_filter == 'weekly' ? 'btn-primary' : 'btn-outline-primary'; ?>">
                        <i class="bi bi-calendar-week me-1"></i>أسبوعية
                    </a>
                    <a href="?time_filter=monthly" class="btn btn-sm <?php echo $time_filter == 'monthly' ? 'btn-primary' : 'btn-outline-primary'; ?>">
                        <i class="bi bi-calendar-month me-1"></i>شهرية
                    </a>
                    <a href="?time_filter=yearly" class="btn btn-sm <?php echo $time_filter == 'yearly' ? 'btn-primary' : 'btn-outline-primary'; ?>">
                        <i class="bi bi-calendar me-1"></i>سنوية
                    </a>
                </div>
            </div>
            <div class="card-body">
                <?php if (empty($category_stats)): ?>
                    <div class="text-center text-muted py-3">
                        <i class="bi bi-graph-down fs-1"></i>
                        <p class="mt-2">لا توجد إحصائيات للفترة المحددة</p>
                    </div>
                <?php else: ?>
                    <?php foreach ($category_stats as $stat): ?>
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span><?php echo htmlspecialchars($stat['category']); ?></span>
                        <div>
                            <span class="badge bg-<?php echo $stat['type'] == 'income' ? 'success' : 'danger'; ?>">
                                <?php echo formatCurrency($stat['total']); ?>
                            </span>
                        </div>
                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Modal إضافة حركة مالية -->
<div class="modal fade" id="addTransactionModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">إضافة حركة مالية</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <input type="hidden" name="action" value="add">
                    
                    <div class="mb-3">
                        <label for="type" class="form-label">نوع الحركة *</label>
                        <select class="form-select" id="type" name="type" required>
                            <option value="">اختر نوع الحركة</option>
                            <option value="income">قبض</option>
                            <option value="expense">صرف</option>
                        </select>
                    </div>
                    
                    <div class="mb-3">
                        <label for="category" class="form-label">الفئة *</label>
                        <select class="form-select" id="category" name="category" required>
                            <option value="">اختر الفئة</option>
                            <optgroup label="قبض">
                                <option value="طلبات كربلاء">طلبات كربلاء</option>
                                <option value="كشف حساب">كشف حساب</option>
                            </optgroup>
                            <optgroup label="صرف">
                                <option value="إيجار">إيجار</option>
                                <option value="ترويج">ترويج</option>
                                <option value="شخصي">شخصي</option>
                                <option value="دين">دين</option>
                                <option value="مشتريات">مشتريات</option>
                                <option value="رواتب موظفين">رواتب موظفين</option>
                                <option value="سلفة">سلفة</option>
                                <option value="أخرى">أخرى</option>
                            </optgroup>
                        </select>
                    </div>
                    
                    <div class="mb-3">
                        <label for="amount" class="form-label">المبلغ *</label>
                        <input type="text" class="form-control" id="amount" name="amount" required 
                               placeholder="مثال: 10,000,000" 
                               oninput="formatAmountInput(this)">
                        <div class="form-text">يمكن استخدام الفواصل للأرقام الكبيرة (مثال: 10,000,000)</div>
                    </div>
                    
                    <div class="mb-3">
                        <label for="description" class="form-label">الوصف</label>
                        <textarea class="form-control" id="description" name="description" rows="3"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">إلغاء</button>
                    <button type="submit" class="btn btn-primary">إضافة</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
// تحديث الفئات حسب نوع الحركة
document.getElementById('type').addEventListener('change', function() {
    const categorySelect = document.getElementById('category');
    const type = this.value;
    
    // مسح الخيارات الحالية
    categorySelect.innerHTML = '<option value="">اختر الفئة</option>';
    
    if (type === 'income') {
        categorySelect.innerHTML += `
            <optgroup label="قبض">
                <option value="طلبات كربلاء">طلبات كربلاء</option>
                <option value="كشف حساب">كشف حساب</option>
            </optgroup>
        `;
    } else if (type === 'expense') {
        categorySelect.innerHTML += `
            <optgroup label="صرف">
                <option value="إيجار">إيجار</option>
                <option value="ترويج">ترويج</option>
                <option value="شخصي">شخصي</option>
                <option value="دين">دين</option>
                <option value="مشتريات">مشتريات</option>
                <option value="رواتب موظفين">رواتب موظفين</option>
                <option value="سلفة">سلفة</option>
                <option value="أخرى">أخرى</option>
            </optgroup>
        `;
    }
});

// تنسيق المبلغ مع الفواصل
function formatAmountInput(input) {
    // إزالة كل شيء عدا الأرقام والفواصل والنقاط
    let value = input.value.replace(/[^\d,\.]/g, '');
    
    // إزالة الفواصل الموجودة
    let numericValue = value.replace(/,/g, '');
    
    // التحقق من وجود نقطة عشرية
    let parts = numericValue.split('.');
    let integerPart = parts[0];
    let decimalPart = parts[1] || '';
    
    // إضافة الفواصل للجزء الصحيح
    if (integerPart.length > 3) {
        integerPart = integerPart.replace(/\B(?=(\d{3})+(?!\d))/g, ',');
    }
    
    // إعادة تكوين القيمة
    if (decimalPart) {
        input.value = integerPart + '.' + decimalPart;
    } else {
        input.value = integerPart;
    }
}
</script>

<style>
/* إصلاح محدد لمودال الحركة المالية */
#addTransactionModal .modal-content,
#addTransactionModal .modal-body,
#addTransactionModal .modal-header,
#addTransactionModal .modal-footer {
    background-color: var(--bg-card) !important;
    color: var(--text-dark) !important;
}

/* إصلاح جميع عناصر النماذج في المودال */
#addTransactionModal .form-control,
#addTransactionModal .form-select,
#addTransactionModal .form-label {
    background-color: var(--bg-secondary) !important;
    border-color: var(--border-light) !important;
    color: var(--text-dark) !important;
}

#addTransactionModal .form-control:focus,
#addTransactionModal .form-select:focus {
    background-color: var(--bg-secondary) !important;
    border-color: var(--primary-blue) !important;
    box-shadow: 0 0 0 0.2rem rgba(108, 117, 125, 0.25) !important;
}

/* منع أي شفافية */
#addTransactionModal div.modal-body {
    background-color: var(--bg-card) !important;
    background: var(--bg-card) !important;
}
</style>

<?php include 'includes/footer.php'; ?>
