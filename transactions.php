<?php
require_once 'includes/functions.php';
require_once 'config/database.php';

// التحقق من تسجيل الدخول
if (!isLoggedIn()) {
    redirect('login.php');
}

$pageTitle = 'الحركات المالية';

try {
    $pdo = getDBConnection();
    
    // معالجة تعديل الحركة
    if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] == 'edit') {
        $transaction_id = $_POST['transaction_id'];
        $type = sanitize($_POST['type']);
        $category = sanitize($_POST['category']);
        // إزالة الفواصل من المبلغ وتحويله لرقم
        $amount_str = str_replace(',', '', $_POST['amount']);
        $amount = floatval($amount_str);
        $description = sanitize($_POST['description']);
        
        if ($type && $category && $amount > 0) {
            $sql = "UPDATE transactions SET type = ?, category = ?, amount = ?, description = ? WHERE id = ? AND user_id = ?";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$type, $category, $amount, $description, $transaction_id, $_SESSION['user_id']]);
            showMessage('تم تعديل الحركة بنجاح', 'success');
        } else {
            showMessage('يرجى التأكد من صحة البيانات المدخلة', 'error');
        }
    }
    
    // معالجة حذف الحركة
    if (isset($_GET['delete'])) {
        $transaction_id = $_GET['delete'];
        $sql = "DELETE FROM transactions WHERE id = ? AND user_id = ?";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$transaction_id, $_SESSION['user_id']]);
        showMessage('تم حذف الحركة بنجاح', 'success');
    }
    
    // فلترة الحركات للمستخدم الحالي فقط
    $where_conditions = ['user_id = ?'];
    $params = [$_SESSION['user_id']];
    
    if (isset($_GET['type']) && $_GET['type'] != '') {
        $where_conditions[] = "type = ?";
        $params[] = $_GET['type'];
    }
    
    if (isset($_GET['category']) && $_GET['category'] != '') {
        $where_conditions[] = "category = ?";
        $params[] = $_GET['category'];
    }
    
    if (isset($_GET['date_from']) && $_GET['date_from'] != '') {
        $where_conditions[] = "DATE(created_at) >= ?";
        $params[] = $_GET['date_from'];
    }
    
    if (isset($_GET['date_to']) && $_GET['date_to'] != '') {
        $where_conditions[] = "DATE(created_at) <= ?";
        $params[] = $_GET['date_to'];
    }
    
    $where_clause = 'WHERE ' . implode(' AND ', $where_conditions);
    
    // جلب الحركات
    $sql = "SELECT * FROM transactions $where_clause ORDER BY created_at DESC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $transactions = $stmt->fetchAll();
    
    // جلب إحصائيات
    $sql = "SELECT 
                COUNT(*) as total_count,
                SUM(CASE WHEN type = 'income' THEN amount ELSE 0 END) as total_income,
                SUM(CASE WHEN type = 'expense' THEN amount ELSE 0 END) as total_expense,
                SUM(CASE WHEN type = 'income' THEN amount ELSE -amount END) as net_balance
            FROM transactions $where_clause";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $stats = $stmt->fetch();
    
    // جلب الفئات المميزة للمستخدم الحالي فقط
    $sql = "SELECT DISTINCT category FROM transactions WHERE user_id = ? ORDER BY category";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$_SESSION['user_id']]);
    $categories = $stmt->fetchAll(PDO::FETCH_COLUMN);
    
} catch (PDOException $e) {
    showMessage('خطأ في تحميل البيانات: ' . $e->getMessage(), 'error');
    $transactions = [];
    $stats = ['total_count' => 0, 'total_income' => 0, 'total_expense' => 0, 'net_balance' => 0];
    $categories = [];
}

include 'includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h2>الحركات المالية</h2>
    <a href="cashbox.php" class="btn btn-primary">
        <i class="bi bi-plus-circle me-2"></i>إضافة حركة جديدة
    </a>
</div>

<!-- فلتر الحركات -->
<div class="card mb-4">
    <div class="card-header">
        <h5 class="mb-0">فلتر الحركات</h5>
    </div>
    <div class="card-body">
        <form method="GET" class="row g-3">
            <div class="col-md-3">
                <label for="type" class="form-label">نوع الحركة</label>
                <select class="form-select" id="type" name="type">
                    <option value="">جميع الأنواع</option>
                    <option value="income" <?php echo ($_GET['type'] ?? '') == 'income' ? 'selected' : ''; ?>>قبض</option>
                    <option value="expense" <?php echo ($_GET['type'] ?? '') == 'expense' ? 'selected' : ''; ?>>صرف</option>
                </select>
            </div>
            
            <div class="col-md-3">
                <label for="category" class="form-label">الفئة</label>
                <select class="form-select" id="category" name="category">
                    <option value="">جميع الفئات</option>
                    <?php foreach ($categories as $category): ?>
                        <option value="<?php echo htmlspecialchars($category); ?>" 
                                <?php echo ($_GET['category'] ?? '') == $category ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($category); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div class="col-md-3">
                <label for="date_from" class="form-label">من تاريخ</label>
                <input type="date" class="form-control" id="date_from" name="date_from" 
                       value="<?php echo $_GET['date_from'] ?? ''; ?>">
            </div>
            
            <div class="col-md-3">
                <label for="date_to" class="form-label">إلى تاريخ</label>
                <input type="date" class="form-control" id="date_to" name="date_to" 
                       value="<?php echo $_GET['date_to'] ?? ''; ?>">
            </div>
            
            <div class="col-12">
                <button type="submit" class="btn btn-primary">
                    <i class="bi bi-search me-2"></i>فلترة
                </button>
                <a href="transactions.php" class="btn btn-outline-secondary">
                    <i class="bi bi-x-circle me-2"></i>مسح الفلتر
                </a>
            </div>
        </form>
    </div>
</div>

<!-- إحصائيات مضغوطة -->
<div class="row g-3 mb-3">
    <div class="col-12">
        <div class="compact-stats-container p-3 bg-white rounded-4 shadow-sm">
            <div class="row g-2">
                <div class="col-6 col-md-3">
                    <div class="mini-stat text-center p-2">
                        <i class="bi bi-list-ul text-primary fs-4"></i>
                        <div class="fw-bold text-dark mt-1"><?php echo $stats['total_count']; ?></div>
                        <small class="text-muted">إجمالي الحركات</small>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="mini-stat text-center p-2">
                        <i class="bi bi-arrow-up-circle text-success fs-4"></i>
                        <div class="fw-bold text-dark mt-1 small"><?php echo formatCurrency($stats['total_income']); ?></div>
                        <small class="text-muted">إجمالي القبض</small>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="mini-stat text-center p-2">
                        <i class="bi bi-arrow-down-circle text-danger fs-4"></i>
                        <div class="fw-bold text-dark mt-1 small"><?php echo formatCurrency($stats['total_expense']); ?></div>
                        <small class="text-muted">إجمالي الصرف</small>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="mini-stat text-center p-2">
                        <i class="bi bi-wallet2 text-<?php echo $stats['net_balance'] >= 0 ? 'primary' : 'warning'; ?> fs-4"></i>
                        <div class="fw-bold text-dark mt-1 small"><?php echo formatCurrency($stats['net_balance']); ?></div>
                        <small class="text-muted">الرصيد الصافي</small>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- قائمة الحركات المضغوطة -->
<div class="row g-3 mb-3">
    <div class="col-12">
        <div class="mini-card">
            <div class="mini-card-header">
                <i class="bi bi-arrow-left-right me-2"></i>
                قائمة الحركات (<?php echo count($transactions); ?>)
            </div>
            <div class="mini-card-body p-0">
                <?php if (empty($transactions)): ?>
                    <div class="text-center py-4">
                        <i class="bi bi-arrow-left-right text-muted fs-1"></i>
                        <p class="text-muted mb-0 mt-2">لا توجد حركات مالية</p>
                    </div>
                <?php else: ?>
                    <div class="compact-table-container">
                        <?php foreach ($transactions as $index => $transaction): ?>
                        <div class="transaction-card-compact">
                            <div class="transaction-header">
                                <div class="d-flex align-items-center">
                                    <div class="transaction-icon <?php echo $transaction['type'] == 'income' ? 'bg-success' : 'bg-danger'; ?>">
                                        <i class="bi bi-<?php echo $transaction['type'] == 'income' ? 'arrow-up' : 'arrow-down'; ?>"></i>
                                    </div>
                                    <div class="ms-3">
                                        <div class="fw-bold">
                                            <?php echo $transaction['type'] == 'income' ? 'قبض' : 'صرف'; ?>
                                            <span class="badge badge-<?php echo $transaction['type'] == 'income' ? 'success' : 'danger'; ?> ms-2">
                                                <?php echo htmlspecialchars($transaction['category']); ?>
                                            </span>
                                        </div>
                                        <?php if ($transaction['description']): ?>
                                        <small class="text-muted"><?php echo htmlspecialchars($transaction['description']); ?></small>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <div class="text-end">
                                    <div class="transaction-amount text-<?php echo $transaction['type'] == 'income' ? 'success' : 'danger'; ?>">
                                        <?php echo formatCurrency($transaction['amount']); ?>
                                    </div>
                                    <div class="btn-group mt-1" role="group">
                                        <button type="button" class="btn btn-sm btn-outline-primary" 
                                                onclick="editTransaction(<?php echo htmlspecialchars(json_encode($transaction)); ?>)" 
                                                title="تعديل">
                                            <i class="bi bi-pencil"></i>
                                        </button>
                                        <a href="?delete=<?php echo $transaction['id']; ?>" 
                                           class="btn btn-sm btn-outline-danger"
                                           onclick="return confirmDelete('هل أنت متأكد من حذف هذه الحركة؟')"
                                           title="حذف">
                                            <i class="bi bi-trash"></i>
                                        </a>
                                    </div>
                                </div>
                            </div>
                            <div class="transaction-details">
                                <div>
                                    <?php if (isset($transaction['reference_type']) && $transaction['reference_type']): ?>
                                        <small class="text-muted">النوع: <?php echo htmlspecialchars($transaction['reference_type']); ?></small>
                                    <?php endif; ?>
                                </div>
                                <small class="text-muted"><?php echo formatDateArabic($transaction['created_at']); ?></small>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Modal تعديل حركة مالية -->
<div class="modal fade" id="editTransactionModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">تعديل حركة مالية</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <input type="hidden" name="action" value="edit">
                    <input type="hidden" name="transaction_id" id="edit_transaction_id">
                    
                    <div class="mb-3">
                        <label for="edit_type" class="form-label">نوع الحركة *</label>
                        <select class="form-select" id="edit_type" name="type" required onchange="updateEditCategories()">
                            <option value="">اختر النوع</option>
                            <option value="income">قبض</option>
                            <option value="expense">صرف</option>
                        </select>
                    </div>
                    
                    <div class="mb-3">
                        <label for="edit_category" class="form-label">الفئة *</label>
                        <select class="form-select" id="edit_category" name="category" required>
                            <option value="">اختر الفئة</option>
                        </select>
                    </div>
                    
                    <div class="mb-3">
                        <label for="edit_amount" class="form-label">المبلغ *</label>
                        <input type="text" class="form-control" id="edit_amount" name="amount" required 
                               placeholder="مثال: 10,000,000" 
                               oninput="formatAmountInput(this)">
                        <div class="form-text">يمكن استخدام الفواصل للأرقام الكبيرة (مثال: 10,000,000)</div>
                    </div>
                    
                    <div class="mb-3">
                        <label for="edit_description" class="form-label">الوصف</label>
                        <textarea class="form-control" id="edit_description" name="description" rows="3"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">إلغاء</button>
                    <button type="submit" class="btn btn-primary">حفظ التغييرات</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function editTransaction(transaction) {
    document.getElementById('edit_transaction_id').value = transaction.id;
    document.getElementById('edit_type').value = transaction.type;
    document.getElementById('edit_amount').value = Number(transaction.amount).toLocaleString();
    document.getElementById('edit_description').value = transaction.description || '';
    
    // تحديث الفئات بناءً على النوع
    updateEditCategories();
    
    // تعيين الفئة بعد تحديث القائمة
    setTimeout(() => {
        document.getElementById('edit_category').value = transaction.category;
    }, 100);
    
    new bootstrap.Modal(document.getElementById('editTransactionModal')).show();
}

function updateEditCategories() {
    const typeSelect = document.getElementById('edit_type');
    const categorySelect = document.getElementById('edit_category');
    const type = typeSelect.value;
    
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
                <option value="أخرى">أخرى</option>
            </optgroup>
        `;
    }
}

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

function confirmDelete(message) {
    return confirm(message);
}
</script>

<?php include 'includes/footer.php'; ?>
