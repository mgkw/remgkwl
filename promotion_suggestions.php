<?php
require_once 'includes/functions.php';
require_once 'config/database.php';

// التحقق من تسجيل الدخول
if (!isLoggedIn()) {
    redirect('login.php');
}

$pageTitle = 'اقتراحات الترويج';

try {
    $pdo = getDBConnection();
    
    // حساب الفترة الزمنية (آخر 15 يوم)
    $end_date = date('Y-m-d H:i:s'); // اليوم الحالي مع الوقت
    $start_date = date('Y-m-d H:i:s', strtotime('-15 days')); // قبل 15 يوم مع الوقت
    
    // جلب أفضل المنتجات من القوائم في آخر 15 يوم
    $sql = "
        SELECT 
            li.product_name,
            SUM(li.quantity) as total_quantity_sold,
            SUM(li.total_price) as total_revenue,
            AVG(li.unit_price) as avg_selling_price,
            COUNT(DISTINCT li.list_id) as number_of_lists,
            COUNT(li.id) as total_items
        FROM list_items li
        LEFT JOIN lists l ON li.list_id = l.id
        WHERE l.created_at >= ? 
        AND l.created_at <= ?
        GROUP BY li.product_name
        ORDER BY total_quantity_sold DESC, total_revenue DESC
        LIMIT 20
    ";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$start_date, $end_date]);
    $top_products = $stmt->fetchAll();
    
    // جلب إحصائيات إضافية من القوائم
    $sql_stats = "
        SELECT 
            COUNT(DISTINCT li.product_name) as total_products_sold,
            SUM(li.quantity) as total_units_sold,
            SUM(li.total_price) as total_revenue,
            COUNT(DISTINCT li.list_id) as total_lists
        FROM list_items li
        LEFT JOIN lists l ON li.list_id = l.id
        WHERE l.created_at >= ? 
        AND l.created_at <= ?
    ";
    
    $stmt_stats = $pdo->prepare($sql_stats);
    $stmt_stats->execute([$start_date, $end_date]);
    $stats = $stmt_stats->fetch();
    
    // جلب المنتجات الأقل طلباً في القوائم (فرص ترويج)
    $sql_low_sales = "
        SELECT 
            p.id,
            p.name,
            p.selling_price,
            p.purchase_price,
            p.category,
            p.quantity as current_stock,
            COALESCE(list_data.total_sold, 0) as total_sold,
            COALESCE(list_data.total_revenue, 0) as total_revenue
        FROM products p
        LEFT JOIN (
            SELECT 
                li.product_name,
                SUM(li.quantity) as total_sold,
                SUM(li.total_price) as total_revenue
            FROM list_items li
            LEFT JOIN lists l ON li.list_id = l.id
            WHERE l.created_at >= ? 
            AND l.created_at <= ?
            GROUP BY li.product_name
        ) list_data ON p.name = list_data.product_name
        WHERE p.quantity > 0
        ORDER BY COALESCE(list_data.total_sold, 0) ASC, p.selling_price DESC
        LIMIT 10
    ";
    
    $stmt_low_sales = $pdo->prepare($sql_low_sales);
    $stmt_low_sales->execute([$start_date, $end_date]);
    $low_sales_products = $stmt_low_sales->fetchAll();
    
} catch (PDOException $e) {
    showMessage('خطأ في تحميل البيانات: ' . $e->getMessage(), 'error');
    $top_products = [];
    $stats = ['total_products_sold' => 0, 'total_units_sold' => 0, 'total_revenue' => 0, 'total_lists' => 0];
    $low_sales_products = [];
}

include 'includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h2>
            <i class="bi bi-graph-up-arrow me-2"></i>اقتراحات الترويج
        </h2>
        <p class="text-muted mb-0">
            أفضل المنتجات طلباً في جميع القوائم خلال آخر 15 يوم (من <?php echo formatDateArabic($start_date); ?> إلى <?php echo formatDateArabic($end_date); ?>)
        </p>
    </div>
    <div>
        <button class="btn btn-outline-primary" onclick="refreshData()">
            <i class="bi bi-arrow-clockwise me-2"></i>تحديث البيانات
        </button>
        <button class="btn btn-success" onclick="exportSuggestions()">
            <i class="bi bi-download me-2"></i>تصدير التقرير
        </button>
    </div>
</div>

<!-- كروت الإحصائيات الإجمالية -->
<div class="row mb-4">
    <!-- المنتجات المطلوبة -->
    <div class="col-md-3 col-sm-6 mb-3">
        <div class="card bg-success">
            <div class="card-body">
                <div class="d-flex justify-content-between">
                    <div>
                        <h6 class="card-title text-dark">المنتجات المطلوبة</h6>
                        <h4 class="mb-0 text-dark"><?php echo number_format($stats['total_products_sold']); ?></h4>
                    </div>
                    <div class="align-self-center">
                        <i class="bi bi-box-seam fs-1 text-dark"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- الوحدات المطلوبة -->
    <div class="col-md-3 col-sm-6 mb-3">
        <div class="card bg-info">
            <div class="card-body">
                <div class="d-flex justify-content-between">
                    <div>
                        <h6 class="card-title text-dark">الوحدات المطلوبة</h6>
                        <h4 class="mb-0 text-dark"><?php echo number_format($stats['total_units_sold'] ?? 0); ?></h4>
                    </div>
                    <div class="align-self-center">
                        <i class="bi bi-cart-check fs-1 text-dark"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- إجمالي الإيرادات -->
    <div class="col-md-3 col-sm-6 mb-3">
        <div class="card bg-warning">
            <div class="card-body">
                <div class="d-flex justify-content-between">
                    <div>
                        <h6 class="card-title text-dark">إجمالي الإيرادات</h6>
                        <h4 class="mb-0 text-dark"><?php echo formatCurrency($stats['total_revenue']); ?></h4>
                    </div>
                    <div class="align-self-center">
                        <i class="bi bi-currency-dollar fs-1 text-dark"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- عدد القوائم -->
    <div class="col-md-3 col-sm-6 mb-3">
        <div class="card bg-primary">
            <div class="card-body">
                <div class="d-flex justify-content-between">
                    <div>
                        <h6 class="card-title text-dark">عدد القوائم</h6>
                        <h4 class="mb-0 text-dark"><?php echo number_format($stats['total_lists'] ?? 0); ?></h4>
                    </div>
                    <div class="align-self-center">
                        <i class="bi bi-receipt fs-1 text-dark"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- قائمة أفضل المنتجات طلباً -->
<div class="mini-card">
    <div class="mini-card-header">
        <i class="bi bi-trophy me-2"></i>
        أفضل المنتجات طلباً
    </div>
    <div class="mini-card-body p-0">
        <div class="compact-table-container">
            <div class="table-responsive">
                <?php if (empty($top_products)): ?>
                    <div class="text-center text-muted py-4">
                        <i class="bi bi-graph-down fs-1"></i>
                        <p class="mt-2">لا توجد قوائم في آخر 15 يوم</p>
                    </div>
                <?php else: ?>
                    <table class="table table-hover mb-0 table-mobile-enhanced">
                        <thead>
                            <tr>
                                <th>الترتيب</th>
                                <th>اسم المنتج</th>
                                <th>الكمية المطلوبة</th>
                                <th>إجمالي الإيرادات</th>
                                <th>متوسط السعر</th>
                                <th>عدد القوائم</th>
                            </tr>
                        </thead>
                            <tbody>
                                <?php foreach ($top_products as $index => $product): ?>
                                <tr>
                                    <td>
                                        <span class="badge bg-<?php echo $index < 3 ? 'warning' : 'secondary'; ?> fs-6">
                                            <?php echo $index + 1; ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div>
                                            <strong><?php echo htmlspecialchars($product['product_name']); ?></strong>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="badge bg-success fs-6">
                                            <?php echo number_format($product['total_quantity_sold']); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <strong><?php echo formatCurrency($product['total_revenue']); ?></strong>
                                    </td>
                                    <td>
                                        <?php echo formatCurrency($product['avg_selling_price']); ?>
                                    </td>
                                    <td>
                                        <span class="badge bg-info">
                                            <?php echo $product['number_of_lists']; ?>
                                        </span>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>


<script>
function refreshData() {
    location.reload();
}

function exportSuggestions() {
    // إنشاء رابط التصدير
    const params = new URLSearchParams(window.location.search);
    params.set('export', 'csv');
    window.location.href = 'promotion_suggestions.php?' + params.toString();
}


// تحديث تلقائي للصفحة كل 5 دقائق
setInterval(function() {
    // يمكن إضافة تحديث تلقائي هنا
}, 300000); // 5 دقائق
</script>

<?php include 'includes/footer.php'; ?>
