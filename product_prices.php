<?php
require_once 'includes/functions.php';
require_once 'config/database.php';

// التحقق من تسجيل الدخول
if (!isLoggedIn()) {
    redirect('login.php');
}

$pageTitle = 'إدارة الأسعار المخصصة';

try {
    $pdo = getDBConnection();
    
    // جلب جميع الأسعار المخصصة مع تفاصيل المنتج والمستخدم
    $sql = "SELECT 
                pup.id,
                pup.product_id,
                pup.user_id,
                pup.purchase_price as custom_purchase_price,
                pup.selling_price as custom_selling_price,
                pup.is_active,
                pup.created_at,
                pup.updated_at,
                p.name as product_name,
                p.purchase_price as default_purchase_price,
                p.selling_price as default_selling_price,
                p.is_global,
                u.full_name as user_name,
                u.username
            FROM product_user_prices pup
            JOIN products p ON pup.product_id = p.id
            JOIN users u ON pup.user_id = u.id
            ORDER BY pup.updated_at DESC";
    $stmt = $pdo->query($sql);
    $custom_prices = $stmt->fetchAll();
    
    // جلب إحصائيات
    $stats_sql = "SELECT 
                    COUNT(DISTINCT product_id) as products_with_custom_prices,
                    COUNT(DISTINCT user_id) as users_with_custom_prices,
                    COUNT(*) as total_custom_prices
                  FROM product_user_prices";
    $stats = $pdo->query($stats_sql)->fetch();
    
} catch (PDOException $e) {
    showMessage('خطأ في تحميل البيانات: ' . $e->getMessage(), 'error');
    $custom_prices = [];
    $stats = ['products_with_custom_prices' => 0, 'users_with_custom_prices' => 0, 'total_custom_prices' => 0];
}

include 'includes/header.php';
?>

<style>
.price-comparison {
    display: flex;
    gap: 10px;
    align-items: center;
}
.price-original {
    text-decoration: line-through;
    color: #999;
    font-size: 0.9em;
}
.price-custom {
    color: #f39c12;
    font-weight: bold;
}
.price-diff {
    font-size: 0.85em;
    padding: 2px 6px;
    border-radius: 4px;
}
.price-diff.positive {
    background-color: #d4edda;
    color: #155724;
}
.price-diff.negative {
    background-color: #f8d7da;
    color: #721c24;
}
</style>

<!-- إحصائيات سريعة -->
<div class="row g-3 mb-3">
    <div class="col-md-4">
        <div class="mini-card">
            <div class="mini-card-body text-center">
                <i class="bi bi-box-seam fs-3 text-primary"></i>
                <div class="fs-4 fw-bold mt-2"><?php echo $stats['products_with_custom_prices']; ?></div>
                <div class="text-muted small">منتجات لها أسعار مخصصة</div>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="mini-card">
            <div class="mini-card-body text-center">
                <i class="bi bi-people fs-3 text-success"></i>
                <div class="fs-4 fw-bold mt-2"><?php echo $stats['users_with_custom_prices']; ?></div>
                <div class="text-muted small">مستخدمين لديهم أسعار مخصصة</div>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="mini-card">
            <div class="mini-card-body text-center">
                <i class="bi bi-tags fs-3 text-warning"></i>
                <div class="fs-4 fw-bold mt-2"><?php echo $stats['total_custom_prices']; ?></div>
                <div class="text-muted small">إجمالي الأسعار المخصصة</div>
            </div>
        </div>
    </div>
</div>

<!-- قائمة الأسعار المخصصة -->
<div class="row g-3 mb-3">
    <div class="col-12">
        <div class="mini-card">
            <div class="mini-card-header d-flex justify-content-between align-items-center">
                <div>
                    <i class="bi bi-tags me-2"></i>
                    الأسعار المخصصة (<?php echo count($custom_prices); ?>)
                </div>
            </div>
            <div class="mini-card-body p-0">
                <?php if (empty($custom_prices)): ?>
                    <div class="text-center py-4">
                        <i class="bi bi-tags text-muted fs-1"></i>
                        <p class="text-muted mb-0 mt-2">لا توجد أسعار مخصصة</p>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead>
                                <tr>
                                    <th>المنتج</th>
                                    <th>المستخدم</th>
                                    <th>سعر الشراء</th>
                                    <th>سعر البيع</th>
                                    <th>الفرق</th>
                                    <th>النوع</th>
                                    <th>آخر تحديث</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($custom_prices as $price): 
                                    $purchase_diff = $price['custom_purchase_price'] - $price['default_purchase_price'];
                                    $selling_diff = $price['custom_selling_price'] - $price['default_selling_price'];
                                    $purchase_percent = ($purchase_diff / $price['default_purchase_price']) * 100;
                                    $selling_percent = ($selling_diff / $price['default_selling_price']) * 100;
                                ?>
                                <tr>
                                    <td>
                                        <div class="fw-bold"><?php echo htmlspecialchars($price['product_name']); ?></div>
                                        <?php if ($price['is_global']): ?>
                                            <span class="badge bg-info">عام</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div><?php echo htmlspecialchars($price['user_name']); ?></div>
                                        <small class="text-muted">@<?php echo htmlspecialchars($price['username']); ?></small>
                                    </td>
                                    <td>
                                        <div class="price-comparison">
                                            <span class="price-custom"><?php echo formatCurrency($price['custom_purchase_price']); ?></span>
                                            <span class="price-original"><?php echo formatCurrency($price['default_purchase_price']); ?></span>
                                        </div>
                                        <?php if ($purchase_diff != 0): ?>
                                        <div class="price-diff <?php echo $purchase_diff > 0 ? 'positive' : 'negative'; ?>">
                                            <?php echo $purchase_diff > 0 ? '+' : ''; ?>
                                            <?php echo formatCurrency($purchase_diff); ?>
                                            (<?php echo number_format($purchase_percent, 1); ?>%)
                                        </div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="price-comparison">
                                            <span class="price-custom"><?php echo formatCurrency($price['custom_selling_price']); ?></span>
                                            <span class="price-original"><?php echo formatCurrency($price['default_selling_price']); ?></span>
                                        </div>
                                        <?php if ($selling_diff != 0): ?>
                                        <div class="price-diff <?php echo $selling_diff > 0 ? 'positive' : 'negative'; ?>">
                                            <?php echo $selling_diff > 0 ? '+' : ''; ?>
                                            <?php echo formatCurrency($selling_diff); ?>
                                            (<?php echo number_format($selling_percent, 1); ?>%)
                                        </div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php 
                                        $custom_margin = $price['custom_selling_price'] - $price['custom_purchase_price'];
                                        $default_margin = $price['default_selling_price'] - $price['default_purchase_price'];
                                        ?>
                                        <div class="small">
                                            <div><strong>هامش الربح:</strong></div>
                                            <div class="text-warning"><?php echo formatCurrency($custom_margin); ?></div>
                                            <div class="text-muted"><?php echo formatCurrency($default_margin); ?></div>
                                        </div>
                                    </td>
                                    <td>
                                        <?php if ($price['is_active']): ?>
                                            <span class="badge bg-success">نشط</span>
                                        <?php else: ?>
                                            <span class="badge bg-secondary">غير نشط</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <small class="text-muted">
                                            <?php echo date('Y-m-d H:i', strtotime($price['updated_at'])); ?>
                                        </small>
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
</div>

<!-- تحليل الأسعار حسب المستخدم -->
<div class="row g-3 mb-3">
    <div class="col-12">
        <div class="mini-card">
            <div class="mini-card-header">
                <i class="bi bi-graph-up me-2"></i>
                تحليل الأسعار حسب المستخدم
            </div>
            <div class="mini-card-body">
                <?php
                // تجميع البيانات حسب المستخدم
                $user_analysis = [];
                foreach ($custom_prices as $price) {
                    $user_id = $price['user_id'];
                    if (!isset($user_analysis[$user_id])) {
                        $user_analysis[$user_id] = [
                            'user_name' => $price['user_name'],
                            'username' => $price['username'],
                            'count' => 0,
                            'total_purchase_diff' => 0,
                            'total_selling_diff' => 0,
                            'products' => []
                        ];
                    }
                    $user_analysis[$user_id]['count']++;
                    $user_analysis[$user_id]['total_purchase_diff'] += ($price['custom_purchase_price'] - $price['default_purchase_price']);
                    $user_analysis[$user_id]['total_selling_diff'] += ($price['custom_selling_price'] - $price['default_selling_price']);
                    $user_analysis[$user_id]['products'][] = $price['product_name'];
                }
                ?>
                
                <div class="row">
                    <?php foreach ($user_analysis as $analysis): ?>
                    <div class="col-md-6 mb-3">
                        <div class="border rounded p-3">
                            <h6 class="mb-3">
                                <i class="bi bi-person-circle me-2"></i>
                                <?php echo htmlspecialchars($analysis['user_name']); ?>
                                <small class="text-muted">(@<?php echo htmlspecialchars($analysis['username']); ?>)</small>
                            </h6>
                            <div class="mb-2">
                                <strong>عدد المنتجات:</strong> 
                                <span class="badge bg-primary"><?php echo $analysis['count']; ?></span>
                            </div>
                            <div class="mb-2">
                                <strong>إجمالي فرق الشراء:</strong> 
                                <span class="badge <?php echo $analysis['total_purchase_diff'] >= 0 ? 'bg-success' : 'bg-danger'; ?>">
                                    <?php echo formatCurrency($analysis['total_purchase_diff']); ?>
                                </span>
                            </div>
                            <div class="mb-2">
                                <strong>إجمالي فرق البيع:</strong> 
                                <span class="badge <?php echo $analysis['total_selling_diff'] >= 0 ? 'bg-success' : 'bg-danger'; ?>">
                                    <?php echo formatCurrency($analysis['total_selling_diff']); ?>
                                </span>
                            </div>
                            <div class="mt-2">
                                <small class="text-muted">
                                    <strong>المنتجات:</strong> 
                                    <?php echo implode('، ', array_slice($analysis['products'], 0, 3)); ?>
                                    <?php if (count($analysis['products']) > 3): ?>
                                        و <?php echo count($analysis['products']) - 3; ?> آخرين
                                    <?php endif; ?>
                                </small>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
