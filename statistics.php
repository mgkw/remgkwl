<?php
require_once 'includes/functions.php';
require_once 'config/database.php';

// التحقق من تسجيل الدخول
if (!isLoggedIn()) {
    redirect('login.php');
}

$pageTitle = 'إحصائيات الفئات';

try {
    $pdo = getDBConnection();
    
    // معالجة الفلاتر
    $time_filter = $_GET['time_filter'] ?? 'all';
    $category_filter = $_GET['category'] ?? '';
    $type_filter = $_GET['type'] ?? '';
    $date_from = $_GET['date_from'] ?? '';
    $date_to = $_GET['date_to'] ?? '';
    
    // بناء شروط الاستعلام
    $where_conditions = ['user_id = ?'];
    $params = [$_SESSION['user_id']];
    
    // فلتر الوقت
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
        case 'custom':
            if ($date_from && $date_to) {
                $where_conditions[] = "DATE(created_at) >= ?";
                $where_conditions[] = "DATE(created_at) <= ?";
                $params[] = $date_from;
                $params[] = $date_to;
            }
            break;
    }
    
    // فلتر الفئة
    if ($category_filter) {
        $where_conditions[] = "category = ?";
        $params[] = $category_filter;
    }
    
    // فلتر النوع
    if ($type_filter) {
        $where_conditions[] = "type = ?";
        $params[] = $type_filter;
    }
    
    $where_clause = 'WHERE ' . implode(' AND ', $where_conditions);
    
    // جلب إحصائيات الفئات
    $sql = "SELECT category, type, SUM(amount) as total, COUNT(*) as count
            FROM transactions 
            $where_clause
            GROUP BY category, type 
            ORDER BY total DESC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $category_stats = $stmt->fetchAll();
    
    // جلب إجماليات
    $sql = "SELECT 
                SUM(CASE WHEN type = 'income' THEN amount ELSE 0 END) as total_income,
                SUM(CASE WHEN type = 'expense' THEN amount ELSE 0 END) as total_expense,
                SUM(CASE WHEN type = 'income' THEN amount ELSE -amount END) as net_balance,
                COUNT(*) as total_transactions
            FROM transactions 
            $where_clause";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $totals = $stmt->fetch();
    
    // جلب قائمة الفئات المتاحة
    $sql = "SELECT DISTINCT category FROM transactions WHERE user_id = ? ORDER BY category";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$_SESSION['user_id']]);
    $available_categories = $stmt->fetchAll(PDO::FETCH_COLUMN);
    
    // جلب الحركات التفصيلية
    $sql = "SELECT * FROM transactions $where_clause ORDER BY created_at DESC LIMIT 50";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $transactions = $stmt->fetchAll();
    
} catch (PDOException $e) {
    showMessage('خطأ في تحميل البيانات: ' . $e->getMessage(), 'error');
    $category_stats = [];
    $totals = ['total_income' => 0, 'total_expense' => 0, 'net_balance' => 0, 'total_transactions' => 0];
    $available_categories = [];
    $transactions = [];
}

include 'includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h2>إحصائيات الفئات</h2>
    <div>
        <a href="cashbox.php" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-right me-2"></i>العودة للصندوق
        </a>
    </div>
</div>

<!-- فلاتر متقدمة -->
<div class="card mb-4">
    <div class="card-header">
        <h5 class="mb-0">
            <i class="bi bi-funnel me-2"></i>فلاتر البحث
        </h5>
    </div>
    <div class="card-body">
        <form method="GET" class="row g-3">
            <!-- فلتر الوقت -->
            <div class="col-md-3">
                <label for="time_filter" class="form-label">الفترة الزمنية</label>
                <select class="form-select" id="time_filter" name="time_filter" onchange="toggleCustomDates()">
                    <option value="all" <?php echo $time_filter == 'all' ? 'selected' : ''; ?>>جميع الفترات</option>
                    <option value="daily" <?php echo $time_filter == 'daily' ? 'selected' : ''; ?>>اليوم</option>
                    <option value="weekly" <?php echo $time_filter == 'weekly' ? 'selected' : ''; ?>>هذا الأسبوع</option>
                    <option value="monthly" <?php echo $time_filter == 'monthly' ? 'selected' : ''; ?>>هذا الشهر</option>
                    <option value="yearly" <?php echo $time_filter == 'yearly' ? 'selected' : ''; ?>>هذا العام</option>
                    <option value="custom" <?php echo $time_filter == 'custom' ? 'selected' : ''; ?>>فترة مخصصة</option>
                </select>
            </div>
            
            <!-- التواريخ المخصصة -->
            <div class="col-md-3" id="custom_dates" style="display: <?php echo $time_filter == 'custom' ? 'block' : 'none'; ?>;">
                <label for="date_from" class="form-label">من تاريخ</label>
                <input type="date" class="form-control" id="date_from" name="date_from" value="<?php echo $date_from; ?>">
            </div>
            
            <div class="col-md-3" id="custom_dates_to" style="display: <?php echo $time_filter == 'custom' ? 'block' : 'none'; ?>;">
                <label for="date_to" class="form-label">إلى تاريخ</label>
                <input type="date" class="form-control" id="date_to" name="date_to" value="<?php echo $date_to; ?>">
            </div>
            
            <!-- فلتر الفئة -->
            <div class="col-md-3">
                <label for="category" class="form-label">الفئة</label>
                <select class="form-select" id="category" name="category">
                    <option value="">جميع الفئات</option>
                    <?php foreach ($available_categories as $category): ?>
                    <option value="<?php echo htmlspecialchars($category); ?>" <?php echo $category_filter == $category ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($category); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <!-- فلتر النوع -->
            <div class="col-md-3">
                <label for="type" class="form-label">نوع الحركة</label>
                <select class="form-select" id="type" name="type">
                    <option value="">جميع الأنواع</option>
                    <option value="income" <?php echo $type_filter == 'income' ? 'selected' : ''; ?>>قبض</option>
                    <option value="expense" <?php echo $type_filter == 'expense' ? 'selected' : ''; ?>>صرف</option>
                </select>
            </div>
            
            <!-- أزرار التحكم -->
            <div class="col-md-12">
                <button type="submit" class="btn btn-primary">
                    <i class="bi bi-search me-2"></i>تطبيق الفلاتر
                </button>
                <a href="statistics.php" class="btn btn-outline-secondary">
                    <i class="bi bi-arrow-clockwise me-2"></i>إعادة تعيين
                </a>
                <button type="button" class="btn btn-success" onclick="exportStatistics()">
                    <i class="bi bi-download me-2"></i>تصدير البيانات
                </button>
            </div>
        </form>
    </div>
</div>

<!-- كروت المجاميع الإجمالية -->
<div class="row mb-4">
    <!-- إجمالي القبض -->
    <div class="col-md-3 col-sm-6 mb-3">
        <div class="card bg-success">
            <div class="card-body">
                <div class="d-flex justify-content-between">
                    <div>
                        <h6 class="card-title text-dark">إجمالي القبض</h6>
                        <h4 class="mb-0 text-dark"><?php echo formatCurrency($totals['total_income']); ?></h4>
                    </div>
                    <div class="align-self-center">
                        <i class="bi bi-arrow-up-circle fs-1 text-dark"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- إجمالي الصرف -->
    <div class="col-md-3 col-sm-6 mb-3">
        <div class="card bg-danger">
            <div class="card-body">
                <div class="d-flex justify-content-between">
                    <div>
                        <h6 class="card-title text-dark">إجمالي الصرف</h6>
                        <h4 class="mb-0 text-dark"><?php echo formatCurrency($totals['total_expense']); ?></h4>
                    </div>
                    <div class="align-self-center">
                        <i class="bi bi-arrow-down-circle fs-1 text-dark"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- الصافي -->
    <div class="col-md-3 col-sm-6 mb-3">
        <div class="card bg-<?php echo $totals['net_balance'] >= 0 ? 'primary' : 'warning'; ?>">
            <div class="card-body">
                <div class="d-flex justify-content-between">
                    <div>
                        <h6 class="card-title text-dark">الصافي</h6>
                        <h4 class="mb-0 text-dark"><?php echo formatCurrency($totals['net_balance']); ?></h4>
                    </div>
                    <div class="align-self-center">
                        <i class="bi bi-calculator fs-1 text-dark"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- عدد الحركات -->
    <div class="col-md-3 col-sm-6 mb-3">
        <div class="card bg-info">
            <div class="card-body">
                <div class="d-flex justify-content-between">
                    <div>
                        <h6 class="card-title text-dark">عدد الحركات</h6>
                        <h4 class="mb-0 text-dark"><?php echo number_format($totals['total_transactions']); ?></h4>
                    </div>
                    <div class="align-self-center">
                        <i class="bi bi-list-ul fs-1 text-dark"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row">
    <!-- إحصائيات الفئات -->
    <div class="col-md-8">
        <div class="card">
            <div class="card-header">
                <h5 class="mb-0">
                    <i class="bi bi-pie-chart me-2"></i>إحصائيات الفئات
                </h5>
            </div>
            <div class="card-body">
                <?php if (empty($category_stats)): ?>
                    <div class="text-center text-muted py-4">
                        <i class="bi bi-graph-down fs-1"></i>
                        <p class="mt-2">لا توجد إحصائيات للفلاتر المحددة</p>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th>الفئة</th>
                                    <th>النوع</th>
                                    <th>المبلغ</th>
                                    <th>عدد الحركات</th>
                                    <th>النسبة</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php 
                                $total_amount = array_sum(array_column($category_stats, 'total'));
                                foreach ($category_stats as $stat): 
                                    $percentage = $total_amount > 0 ? ($stat['total'] / $total_amount) * 100 : 0;
                                ?>
                                <tr>
                                    <td>
                                        <strong><?php echo htmlspecialchars($stat['category']); ?></strong>
                                    </td>
                                    <td>
                                        <span class="badge bg-<?php echo $stat['type'] == 'income' ? 'success' : 'danger'; ?>">
                                            <?php echo $stat['type'] == 'income' ? 'قبض' : 'صرف'; ?>
                                        </span>
                                    </td>
                                    <td>
                                        <strong><?php echo formatCurrency($stat['total']); ?></strong>
                                    </td>
                                    <td>
                                        <span class="badge bg-secondary"><?php echo $stat['count']; ?></span>
                                    </td>
                                    <td>
                                        <div class="d-flex align-items-center">
                                            <div class="progress flex-grow-1 me-2" style="height: 8px;">
                                                <div class="progress-bar bg-<?php echo $stat['type'] == 'income' ? 'success' : 'danger'; ?>" 
                                                     style="width: <?php echo $percentage; ?>%"></div>
                                            </div>
                                            <small><?php echo number_format($percentage, 1); ?>%</small>
                                        </div>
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
    
    <!-- الحركات التفصيلية -->
    <div class="col-md-4">
        <div class="card">
            <div class="card-header">
                <h5 class="mb-0">
                    <i class="bi bi-list-ul me-2"></i>الحركات التفصيلية
                </h5>
            </div>
            <div class="card-body">
                <?php if (empty($transactions)): ?>
                    <div class="text-center text-muted py-3">
                        <i class="bi bi-receipt fs-1"></i>
                        <p class="mt-2">لا توجد حركات للفلاتر المحددة</p>
                    </div>
                <?php else: ?>
                    <div class="list-group list-group-flush">
                        <?php foreach ($transactions as $transaction): ?>
                        <div class="list-group-item d-flex justify-content-between align-items-start">
                            <div class="ms-2 me-auto">
                                <div class="fw-bold"><?php echo htmlspecialchars($transaction['category']); ?></div>
                                <small class="text-muted"><?php echo formatDateArabic($transaction['created_at']); ?></small>
                                <?php if ($transaction['description']): ?>
                                <br><small><?php echo htmlspecialchars($transaction['description']); ?></small>
                                <?php endif; ?>
                            </div>
                            <div class="text-end">
                                <span class="badge bg-<?php echo $transaction['type'] == 'income' ? 'success' : 'danger'; ?> fs-6">
                                    <?php echo formatCurrency($transaction['amount']); ?>
                                </span>
                                <br>
                                <small class="text-muted">
                                    <?php echo $transaction['type'] == 'income' ? 'قبض' : 'صرف'; ?>
                                </small>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<script>
function toggleCustomDates() {
    const timeFilter = document.getElementById('time_filter');
    const customDates = document.getElementById('custom_dates');
    const customDatesTo = document.getElementById('custom_dates_to');
    
    if (timeFilter.value === 'custom') {
        customDates.style.display = 'block';
        customDatesTo.style.display = 'block';
    } else {
        customDates.style.display = 'none';
        customDatesTo.style.display = 'none';
    }
}

function exportStatistics() {
    // إنشاء رابط التصدير
    const params = new URLSearchParams(window.location.search);
    params.set('export', 'csv');
    window.location.href = 'statistics.php?' + params.toString();
}
</script>

<?php include 'includes/footer.php'; ?>
