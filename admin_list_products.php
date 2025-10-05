<?php
require_once 'includes/functions.php';
require_once 'config/database.php';

// التحقق من صلاحيات المالك
if (!isOwner()) {
    showMessage('ليس لديك صلاحة للوصول إلى هذه الصفحة', 'danger');
    redirect('dashboard.php');
}

// التحقق من وجود list_id
if (!isset($_GET['list_id']) || !is_numeric($_GET['list_id'])) {
    showMessage('معرف القائمة غير صحيح', 'danger');
    redirect('admin_lists.php');
}

$list_id = intval($_GET['list_id']);

try {
    $pdo = getDBConnection();
    
    // جلب معلومات القائمة
    $sql = "SELECT l.*, u.full_name as user_name, u.username 
            FROM lists l 
            LEFT JOIN users u ON l.created_by = u.id 
            WHERE l.id = ?";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$list_id]);
    $list = $stmt->fetch();
    
    if (!$list) {
        showMessage('القائمة غير موجودة', 'danger');
        redirect('admin_lists.php');
    }
    
    // جلب منتجات القائمة
    $sql = "SELECT li.*, p.name as product_name, p.description, p.barcode, p.category,
                   pwp.specific_purchase_price, p.purchase_price,
                   (li.quantity * li.unit_price) as total_price,
                   ((li.quantity * li.unit_price) - (li.quantity * COALESCE(pwp.specific_purchase_price, p.purchase_price))) as profit
            FROM list_items li 
            LEFT JOIN products p ON li.product_id = p.id
            LEFT JOIN product_warehouse_prices pwp ON p.id = pwp.product_id
            WHERE li.list_id = ? 
            ORDER BY li.created_at DESC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$list_id]);
    $list_items = $stmt->fetchAll();
    
    // حساب إحصائيات القائمة
    $total_items = count($list_items);
    $total_quantity = array_sum(array_column($list_items, 'quantity'));
    $total_amount = array_sum(array_column($list_items, 'total_price'));
    $total_profit = array_sum(array_column($list_items, 'profit'));
    
} catch (PDOException $e) {
    showMessage('خطأ في تحميل البيانات: ' . $e->getMessage(), 'error');
    $list = null;
    $list_items = [];
    $total_items = $total_quantity = $total_amount = $total_profit = 0;
}

$pageTitle = 'منتجات القائمة - ' . ($list ? $list['name'] : 'غير محدد');

include 'includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h2><i class="bi bi-box-seam me-2"></i>منتجات القائمة</h2>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb">
                <li class="breadcrumb-item"><a href="admin_panel.php">لوحة الإدارة</a></li>
                <li class="breadcrumb-item"><a href="admin_lists.php">جميع القوائم</a></li>
                <li class="breadcrumb-item active">منتجات القائمة</li>
            </ol>
        </nav>
    </div>
    <div>
        <a href="admin_lists.php" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-right me-2"></i>العودة للقوائم
        </a>
    </div>
</div>

<?php if ($list): ?>
<!-- معلومات القائمة -->
<div class="row mb-4">
    <div class="col-md-6">
        <div class="card border-0 shadow-sm h-100" style="background: linear-gradient(135deg, #007bff 0%, #0056b3 100%);">
            <div class="card-body text-white">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h3 class="mb-1 fw-bold"><?php echo htmlspecialchars($list['name']); ?></h3>
                        <p class="mb-0 opacity-75"><?php echo htmlspecialchars($list['user_name']); ?> (@<?php echo htmlspecialchars($list['username']); ?>)</p>
                        <small class="opacity-75"><?php echo ucfirst($list['status']); ?></small>
                    </div>
                    <div class="text-end">
                        <i class="bi bi-list-ul display-4 opacity-50"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <div class="col-md-6">
        <div class="card border-0 shadow-sm h-100" style="background: linear-gradient(135deg, #28a745 0%, #20c997 100%);">
            <div class="card-body text-white">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h2 class="mb-1 fw-bold"><?php echo formatCurrency($total_amount); ?></h2>
                        <p class="mb-0 opacity-75">إجمالي المبلغ</p>
                        <small class="opacity-75"><?php echo $total_items; ?> منتج</small>
                    </div>
                    <div class="text-end">
                        <i class="bi bi-currency-dollar display-4 opacity-50"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- إحصائيات سريعة -->
<div class="row mb-4">
    <div class="col-md-3">
        <div class="card border-0 shadow-sm text-center">
            <div class="card-body">
                <i class="bi bi-box display-4 text-primary mb-2"></i>
                <h4 class="mb-1"><?php echo $total_items; ?></h4>
                <p class="text-muted mb-0">عدد المنتجات</p>
            </div>
        </div>
    </div>
    
    <div class="col-md-3">
        <div class="card border-0 shadow-sm text-center">
            <div class="card-body">
                <i class="bi bi-hash display-4 text-info mb-2"></i>
                <h4 class="mb-1"><?php echo $total_quantity; ?></h4>
                <p class="text-muted mb-0">إجمالي الكمية</p>
            </div>
        </div>
    </div>
    
    <div class="col-md-3">
        <div class="card border-0 shadow-sm text-center">
            <div class="card-body">
                <i class="bi bi-currency-dollar display-4 text-success mb-2"></i>
                <h4 class="mb-1"><?php echo formatCurrency($total_amount); ?></h4>
                <p class="text-muted mb-0">إجمالي المبلغ</p>
            </div>
        </div>
    </div>
    
    <div class="col-md-3">
        <div class="card border-0 shadow-sm text-center">
            <div class="card-body">
                <i class="bi bi-graph-up display-4 text-warning mb-2"></i>
                <h4 class="mb-1"><?php echo formatCurrency($total_profit); ?></h4>
                <p class="text-muted mb-0">إجمالي الأرباح</p>
            </div>
        </div>
    </div>
</div>

<!-- جدول المنتجات -->
<div class="card border-0 shadow-sm">
        <div class="card-header border-0" style="background-color: #2c3340; color: #ffffff;">
        <h5 class="card-title mb-0" style="color: #ffffff;">
            <i class="bi bi-list-ul me-2"></i>قوائم المنتجات
        </h5>
    <div class="card-body p-0">
        <?php if (empty($list_items)): ?>
        <div class="text-center py-5">
            <i class="bi bi-inbox display-4 text-muted"></i>
            <p class="text-muted mt-3">لا توجد منتجات في هذه القائمة</p>
        </div>
        <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead class="table-light">
                    <tr>
                        <th>#</th>
                        <th>اسم المنتج</th>
                        <th>الوصف</th>
                        <th>الباركود</th>
                        <th>الفئة</th>
                        <th>الكمية</th>
                        <th>سعر الوحدة</th>
                        <th>المبلغ الإجمالي</th>
                        <th>سعر الشراء</th>
                        <th>الربح</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($list_items as $index => $item): ?>
                    <tr>
                        <td>
                            <span class="badge bg-secondary"><?php echo $index + 1; ?></span>
                        </td>
                        <td>
                            <strong><?php echo htmlspecialchars($item['product_name'] ?? 'منتج محذوف'); ?></strong>
                        </td>
                        <td>
                            <span class="text-muted"><?php echo htmlspecialchars($item['description'] ?? '-'); ?></span>
                        </td>
                        <td>
                            <code><?php echo htmlspecialchars($item['barcode'] ?? '-'); ?></code>
                        </td>
                        <td>
                            <span class="badge bg-info"><?php echo htmlspecialchars($item['category'] ?? '-'); ?></span>
                        </td>
                        <td>
                            <span class="badge bg-primary"><?php echo $item['quantity']; ?></span>
                        </td>
                        <td>
                            <strong class="text-success"><?php echo formatCurrency($item['unit_price']); ?></strong>
                        </td>
                        <td>
                            <strong class="text-primary"><?php echo formatCurrency($item['total_price']); ?></strong>
                        </td>
                        <td>
                            <span class="text-muted"><?php echo formatCurrency($item['specific_purchase_price'] ?? 0); ?></span>
                        </td>
                        <td>
                            <strong class="text-<?php echo $item['profit'] >= 0 ? 'success' : 'danger'; ?>">
                                <?php echo formatCurrency($item['profit']); ?>
                            </strong>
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
    لا يمكن تحميل معلومات القائمة
</div>
<?php endif; ?>

<?php include 'includes/footer.php'; ?>