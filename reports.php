<?php
require_once 'includes/functions.php';
require_once 'config/database.php';

// التحقق من تسجيل الدخول والصلاحيات
if (!isLoggedIn() || !isOwner()) {
    redirect('login.php');
}

$pageTitle = 'التقارير';

try {
    $pdo = getDBConnection();
    
    // إحصائيات المنتجات
    $sql = "SELECT 
                COUNT(*) as total_products,
                SUM(quantity) as total_quantity,
                SUM(purchase_price * quantity) as total_inventory_value,
                SUM(selling_price * quantity) as total_selling_value
            FROM products";
    $stmt = $pdo->query($sql);
    $product_stats = $stmt->fetch();
    
    // المنتجات قليلة الكمية
    $sql = "SELECT * FROM products WHERE quantity <= min_quantity ORDER BY quantity ASC";
    $stmt = $pdo->query($sql);
    $low_stock_products = $stmt->fetchAll();
    
    // إحصائيات القوائم
    $sql = "SELECT 
                COUNT(*) as total_lists,
                SUM(total_amount) as total_amount,
                COUNT(CASE WHEN status = 'completed' THEN 1 END) as completed_lists,
                COUNT(CASE WHEN status = 'draft' THEN 1 END) as draft_lists
            FROM lists";
    $stmt = $pdo->query($sql);
    $list_stats = $stmt->fetch();
    
    // إحصائيات الحركات المالية
    $sql = "SELECT 
                COUNT(*) as total_transactions,
                SUM(CASE WHEN type = 'income' THEN amount ELSE 0 END) as total_income,
                SUM(CASE WHEN type = 'expense' THEN amount ELSE 0 END) as total_expense,
                SUM(CASE WHEN type = 'income' THEN amount ELSE -amount END) as net_balance
            FROM transactions";
    $stmt = $pdo->query($sql);
    $transaction_stats = $stmt->fetch();
    
    // الحركات حسب الفئة
    $sql = "SELECT 
                category,
                type,
                COUNT(*) as count,
                SUM(amount) as total
            FROM transactions 
            GROUP BY category, type 
            ORDER BY total DESC";
    $stmt = $pdo->query($sql);
    $category_stats = $stmt->fetchAll();
    
    // الحركات الشهرية
    $sql = "SELECT 
                DATE_FORMAT(created_at, '%Y-%m') as month,
                SUM(CASE WHEN type = 'income' THEN amount ELSE 0 END) as income,
                SUM(CASE WHEN type = 'expense' THEN amount ELSE 0 END) as expense
            FROM transactions 
            WHERE created_at >= DATE_SUB(NOW(), INTERVAL 12 MONTH)
            GROUP BY DATE_FORMAT(created_at, '%Y-%m')
            ORDER BY month DESC";
    $stmt = $pdo->query($sql);
    $monthly_stats = $stmt->fetchAll();
    
    // أفضل المنتجات مبيعاً
    $sql = "SELECT 
                p.name,
                p.selling_price,
                SUM(li.quantity) as total_sold,
                SUM(li.total_price) as total_revenue
            FROM list_items li
            JOIN products p ON li.product_id = p.id
            JOIN lists l ON li.list_id = l.id
            WHERE l.status = 'completed'
            GROUP BY p.id, p.name, p.selling_price
            ORDER BY total_sold DESC
            LIMIT 10";
    $stmt = $pdo->query($sql);
    $top_products = $stmt->fetchAll();
    
} catch (PDOException $e) {
    showMessage('خطأ في تحميل البيانات: ' . $e->getMessage(), 'error');
    $product_stats = ['total_products' => 0, 'total_quantity' => 0, 'total_inventory_value' => 0, 'total_selling_value' => 0];
    $low_stock_products = [];
    $list_stats = ['total_lists' => 0, 'total_amount' => 0, 'completed_lists' => 0, 'draft_lists' => 0];
    $transaction_stats = ['total_transactions' => 0, 'total_income' => 0, 'total_expense' => 0, 'net_balance' => 0];
    $category_stats = $monthly_stats = $top_products = [];
}

include 'includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h2>التقارير والإحصائيات</h2>
    <div>
        <button class="btn btn-outline-primary" onclick="printReport()">
            <i class="bi bi-printer me-2"></i>طباعة التقرير
        </button>
    </div>
</div>

<!-- إحصائيات عامة -->
<div class="row mb-4">
    <div class="col-md-3">
        <div class="card text-center">
            <div class="card-body">
                <i class="bi bi-box-seam fa-3x text-primary mb-3"></i>
                <h5 class="card-title">إجمالي المنتجات</h5>
                <h2 class="text-primary"><?php echo $product_stats['total_products']; ?></h2>
            </div>
        </div>
    </div>
    
    <div class="col-md-3">
        <div class="card text-center">
            <div class="card-body">
                <i class="bi bi-list-ul fa-3x text-success mb-3"></i>
                <h5 class="card-title">إجمالي القوائم</h5>
                <h2 class="text-success"><?php echo $list_stats['total_lists']; ?></h2>
            </div>
        </div>
    </div>
    
    <div class="col-md-3">
        <div class="card text-center">
            <div class="card-body">
                <i class="bi bi-arrow-left-right fa-3x text-info mb-3"></i>
                <h5 class="card-title">إجمالي الحركات</h5>
                <h2 class="text-info"><?php echo $transaction_stats['total_transactions']; ?></h2>
            </div>
        </div>
    </div>
    
    <div class="col-md-3">
        <div class="card text-center">
            <div class="card-body">
                <i class="bi bi-currency-dollar fa-3x text-<?php echo $transaction_stats['net_balance'] >= 0 ? 'success' : 'danger'; ?> mb-3"></i>
                <h5 class="card-title">الرصيد الحالي</h5>
                <h2 class="text-<?php echo $transaction_stats['net_balance'] >= 0 ? 'success' : 'danger'; ?>"><?php echo formatCurrency($transaction_stats['net_balance']); ?></h2>
            </div>
        </div>
    </div>
</div>

<div class="row">
    <!-- المنتجات قليلة الكمية -->
    <div class="col-md-6 mb-4">
        <div class="card">
            <div class="card-header">
                <h5 class="mb-0">المنتجات قليلة الكمية</h5>
            </div>
            <div class="card-body">
                <?php if (empty($low_stock_products)): ?>
                    <p class="text-success text-center">جميع المنتجات متوفرة بكميات كافية</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-sm">
                            <thead>
                                <tr>
                                    <th>المنتج</th>
                                    <th>الكمية الحالية</th>
                                    <th>الحد الأدنى</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($low_stock_products as $product): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($product['name']); ?></td>
                                    <td>
                                        <span class="badge bg-danger"><?php echo $product['quantity']; ?></span>
                                    </td>
                                    <td><?php echo $product['min_quantity']; ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <!-- أفضل المنتجات مبيعاً -->
    <div class="col-md-6 mb-4">
        <div class="card">
            <div class="card-header">
                <h5 class="mb-0">أفضل المنتجات مبيعاً</h5>
            </div>
            <div class="card-body">
                <?php if (empty($top_products)): ?>
                    <p class="text-muted text-center">لا توجد بيانات مبيعات</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-sm">
                            <thead>
                                <tr>
                                    <th>المنتج</th>
                                    <th>الكمية المباعة</th>
                                    <th>إجمالي الإيرادات</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($top_products as $product): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($product['name']); ?></td>
                                    <td><?php echo $product['total_sold']; ?></td>
                                    <td><?php echo formatCurrency($product['total_revenue']); ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- إحصائيات الحركات حسب الفئة -->
<div class="row">
    <div class="col-md-6 mb-4">
        <div class="card">
            <div class="card-header">
                <h5 class="mb-0">الحركات حسب الفئة</h5>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-sm">
                        <thead>
                            <tr>
                                <th>الفئة</th>
                                <th>النوع</th>
                                <th>عدد الحركات</th>
                                <th>المبلغ الإجمالي</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($category_stats as $stat): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($stat['category']); ?></td>
                                <td>
                                    <span class="badge bg-<?php echo $stat['type'] == 'income' ? 'success' : 'danger'; ?>">
                                        <?php echo $stat['type'] == 'income' ? 'قبض' : 'صرف'; ?>
                                    </span>
                                </td>
                                <td><?php echo $stat['count']; ?></td>
                                <td><?php echo formatCurrency($stat['total']); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
    
    <!-- إحصائيات القوائم -->
    <div class="col-md-6 mb-4">
        <div class="card">
            <div class="card-header">
                <h5 class="mb-0">إحصائيات القوائم</h5>
            </div>
            <div class="card-body">
                <div class="row text-center">
                    <div class="col-6">
                        <h4 class="text-success"><?php echo $list_stats['completed_lists']; ?></h4>
                        <p class="text-muted">قوائم مكتملة</p>
                    </div>
                    <div class="col-6">
                        <h4 class="text-warning"><?php echo $list_stats['draft_lists']; ?></h4>
                        <p class="text-muted">قوائم مسودة</p>
                    </div>
                </div>
                <hr>
                <div class="text-center">
                    <h4 class="text-primary"><?php echo formatCurrency($list_stats['total_amount']); ?></h4>
                    <p class="text-muted">إجمالي مبلغ القوائم</p>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- الرسم البياني للحركات الشهرية -->
<div class="row">
    <div class="col-12">
        <div class="card">
            <div class="card-header">
                <h5 class="mb-0">الحركات الشهرية</h5>
            </div>
            <div class="card-body">
                <canvas id="monthlyChart" width="400" height="100"></canvas>
            </div>
        </div>
    </div>
</div>

<script>
// الرسم البياني للحركات الشهرية
const ctx = document.getElementById('monthlyChart').getContext('2d');
const monthlyData = <?php echo json_encode($monthly_stats); ?>;

const labels = monthlyData.map(item => item.month).reverse();
const incomeData = monthlyData.map(item => parseFloat(item.income)).reverse();
const expenseData = monthlyData.map(item => parseFloat(item.expense)).reverse();

new Chart(ctx, {
    type: 'line',
    data: {
        labels: labels,
        datasets: [{
            label: 'القبض',
            data: incomeData,
            borderColor: 'rgb(75, 192, 192)',
            backgroundColor: 'rgba(75, 192, 192, 0.2)',
            tension: 0.1
        }, {
            label: 'الصرف',
            data: expenseData,
            borderColor: 'rgb(255, 99, 132)',
            backgroundColor: 'rgba(255, 99, 132, 0.2)',
            tension: 0.1
        }]
    },
    options: {
        responsive: true,
        scales: {
            y: {
                beginAtZero: true
            }
        }
    }
});

// طباعة التقرير
function printReport() {
    window.print();
}
</script>

<style>
@media print {
    .sidebar, .btn, .modal {
        display: none !important;
    }
    .main-content {
        margin: 0 !important;
        padding: 0 !important;
    }
    .card {
        border: 1px solid #000 !important;
        margin-bottom: 10px !important;
    }
}
</style>

<?php include 'includes/footer.php'; ?>
