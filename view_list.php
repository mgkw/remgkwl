<?php
require_once 'includes/functions.php';
require_once 'config/database.php';

// التحقق من تسجيل الدخول
if (!isLoggedIn()) {
    redirect('login.php');
}

$pageTitle = 'عرض القائمة';

// التحقق من وجود معرف القائمة
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    showMessage('معرف القائمة غير صحيح', 'error');
    redirect('lists.php');
}

$list_id = intval($_GET['id']);

try {
    $pdo = getDBConnection();
    
    // جلب بيانات القائمة مع حساب المجاميع من list_items
    $sql = "SELECT l.*, u.full_name as created_by_name,
                   (SELECT COUNT(*) FROM list_items li WHERE li.list_id = l.id) as items_count,
                   (SELECT COALESCE(SUM(li.total_price), 0) FROM list_items li WHERE li.list_id = l.id) as calculated_total
            FROM lists l 
            LEFT JOIN users u ON l.created_by = u.id 
            WHERE l.id = ?";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$list_id]);
    $list = $stmt->fetch();
    
    if (!$list) {
        showMessage('القائمة غير موجودة', 'error');
        redirect('lists.php');
    }
    
    // تحديث المجاميع في جدول lists إذا كانت مختلفة عن المحسوبة
    if ($list['calculated_total'] != $list['total_amount']) {
        // استخدام دالة المزامنة الجديدة
        synchronizeListData($list_id);
        
        // إعادة جلب البيانات المحدثة
        $sql = "SELECT l.*, u.full_name as created_by_name,
                       (SELECT COUNT(*) FROM list_items li WHERE li.list_id = l.id) as items_count,
                       (SELECT COALESCE(SUM(li.total_price), 0) FROM list_items li WHERE li.list_id = l.id) as calculated_total
                FROM lists l 
                LEFT JOIN users u ON l.created_by = u.id 
                WHERE l.id = ?";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$list_id]);
        $list = $stmt->fetch();
    }
    
    // جلب عناصر القائمة
    $sql = "SELECT * FROM list_items WHERE list_id = ? ORDER BY id";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$list_id]);
    $items = $stmt->fetchAll();
    
} catch (PDOException $e) {
    showMessage('خطأ في تحميل البيانات: ' . $e->getMessage(), 'error');
    redirect('lists.php');
}

include 'includes/header.php';
?>

<div class="container-fluid">
    <!-- رأس الصفحة -->
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2><i class="bi bi-eye me-2"></i>عرض القائمة</h2>
            <p class="text-muted mb-0">تفاصيل القائمة رقم: <?php echo htmlspecialchars($list['name']); ?></p>
        </div>
        <div>
            <a href="lists.php" class="btn btn-secondary">
                <i class="bi bi-arrow-right me-2"></i>العودة للقوائم
            </a>
        </div>
    </div>

    <!-- معلومات القائمة -->
    <div class="row mb-4">
        <div class="col-md-8">
            <div class="card">
                <div class="card-header">
                    <h5 class="mb-0"><i class="bi bi-info-circle me-2"></i>معلومات القائمة</h5>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label fw-bold">اسم القائمة:</label>
                                <p class="form-control-plaintext"><?php echo htmlspecialchars($list['name']); ?></p>
                            </div>
                            <div class="mb-3">
                                <label class="form-label fw-bold">اسم العميل:</label>
                                <p class="form-control-plaintext text-primary">
                                    <?php echo htmlspecialchars($list['client_name'] ?? 'خارجية'); ?>
                                </p>
                            </div>
                            <div class="mb-3">
                                <label class="form-label fw-bold">المبلغ الصافي:</label>
                                <p class="form-control-plaintext text-success fw-bold">
                                    <?php echo htmlspecialchars($list['net_amount'] ?? '0 د.ع'); ?>
                                </p>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label fw-bold">المبلغ الإجمالي:</label>
                                <p class="form-control-plaintext text-warning fw-bold">
                                    <?php echo formatCurrency($list['calculated_total']); ?>
                                </p>
                            </div>
                            <div class="mb-3">
                                <label class="form-label fw-bold">الأرباح:</label>
                                <p class="form-control-plaintext text-<?php echo (floatval(str_replace(['د.ع', ','], '', $list['profit_amount'] ?? '0')) >= 0) ? 'success' : 'danger'; ?> fw-bold">
                                    <?php 
                                    $profit_value = floatval(str_replace(['د.ع', ','], '', $list['profit_amount'] ?? '0'));
                                    if ($profit_value < 0) {
                                        echo number_format(abs($profit_value)) . ' د.ع -';
                                    } else {
                                        echo htmlspecialchars($list['profit_amount'] ?? '0 د.ع');
                                    }
                                    ?>
                                </p>
                            </div>
                            <div class="mb-3">
                                <label class="form-label fw-bold">التاريخ:</label>
                                <p class="form-control-plaintext">
                                    <?php echo htmlspecialchars($list['purchase_date'] ?? formatDate($list['created_at'])); ?>
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="col-md-4">
            <div class="card">
                <div class="card-header">
                    <h5 class="mb-0"><i class="bi bi-person me-2"></i>معلومات إضافية</h5>
                </div>
                <div class="card-body">
                    <div class="mb-3">
                        <label class="form-label fw-bold">الحالة:</label>
                        <span class="badge bg-<?php echo $list['status'] == 'completed' ? 'success' : ($list['status'] == 'cancelled' ? 'danger' : 'warning'); ?> fs-6">
                            <?php echo $list['status'] == 'completed' ? 'مكتملة' : ($list['status'] == 'cancelled' ? 'ملغية' : 'مسودة'); ?>
                        </span>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold">أنشأها:</label>
                        <p class="form-control-plaintext"><?php echo htmlspecialchars($list['created_by_name'] ?? 'غير محدد'); ?></p>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold">تاريخ الإنشاء:</label>
                        <p class="form-control-plaintext"><?php echo formatDate($list['created_at']); ?></p>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold">عدد المنتجات:</label>
                        <p class="form-control-plaintext">
                            <span class="badge bg-info"><?php echo $list['items_count']; ?> منتج</span>
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- عناصر القائمة -->
    <div class="card">
        <div class="card-header">
            <h5 class="mb-0"><i class="bi bi-list-ul me-2"></i>عناصر القائمة</h5>
        </div>
        <div class="card-body p-0">
            <?php if (count($items) > 0): ?>
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="text-center">#</th>
                                <th class="text-center">اسم المنتج</th>
                                <th class="text-center">الكمية</th>
                                <th class="text-center">سعر الوحدة</th>
                                <th class="text-center">المجموع</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($items as $index => $item): ?>
                            <tr>
                                <td class="text-center">
                                    <span class="badge bg-primary"><?php echo $index + 1; ?></span>
                                </td>
                                <td class="text-center">
                                    <strong><?php echo htmlspecialchars($item['product_name'] ?? 'غير محدد'); ?></strong>
                                </td>
                                <td class="text-center">
                                    <span class="badge bg-info"><?php echo $item['quantity'] ?? 0; ?></span>
                                </td>
                                <td class="text-center">
                                    <span class="text-warning fw-bold">
                                        <?php echo formatCurrency($item['unit_price'] ?? 0); ?>
                                    </span>
                                </td>
                                <td class="text-center">
                                    <span class="text-success fw-bold">
                                        <?php echo formatCurrency($item['total_price'] ?? 0); ?>
                                    </span>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <tfoot class="table-light">
                            <tr>
                                <th colspan="4" class="text-end">المجموع الكلي:</th>
                                <th class="text-center text-success">
                                    <?php 
                                    $total = array_sum(array_column($items, 'total_price'));
                                    echo formatCurrency($total);
                                    ?>
                                </th>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            <?php else: ?>
                <div class="text-center py-5">
                    <i class="bi bi-inbox display-1 text-muted"></i>
                    <h5 class="text-muted mt-3">لا توجد عناصر في هذه القائمة</h5>
                    <p class="text-muted">لم يتم إضافة أي منتجات إلى هذه القائمة بعد.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- أزرار الإجراءات -->
    <div class="d-flex justify-content-between mt-4">
        <div>
            <a href="list_items.php?id=<?php echo $list['id']; ?>" class="btn btn-primary">
                <i class="bi bi-pencil me-2"></i>تعديل القائمة
            </a>
            <a href="lists.php" class="btn btn-secondary">
                <i class="bi bi-arrow-right me-2"></i>العودة للقوائم
            </a>
        </div>
        <div>
            <a href="print_list.php?id=<?php echo $list_id; ?>" class="btn btn-success">
                <i class="bi bi-printer me-2"></i>طباعة القائمة
            </a>
        </div>
    </div>
</div>

<script>
// تم نقل وظيفة الطباعة إلى صفحة منفصلة
</script>

<style>
@media print {
    .btn, .card-header, .d-flex {
        display: none !important;
    }
    
    .card {
        border: none !important;
        box-shadow: none !important;
    }
    
    body {
        font-size: 12px !important;
    }
}
</style>

<?php include 'includes/footer.php'; ?>
