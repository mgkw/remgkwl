<?php
require_once 'includes/functions.php';
require_once 'config/database.php';

// التحقق من صلاحيات المالك
if (!isOwner()) {
    showMessage('ليس لديك صلاحية للوصول إلى هذه الصفحة', 'danger');
    redirect('dashboard.php');
}

$pageTitle = 'مراقبة جميع القوائم - Owner Panel';

try {
    $pdo = getDBConnection();
    
    // جلب جميع القوائم مع تفاصيل المستخدمين
    $sql = "SELECT l.*, u.full_name as created_by_name, u.username,
                   (SELECT COUNT(*) FROM list_items li WHERE li.list_id = l.id) as items_count,
                   (SELECT COALESCE(SUM(li.total_price), 0) FROM list_items li WHERE li.list_id = l.id) as items_total
            FROM lists l 
            LEFT JOIN users u ON l.created_by = u.id 
            ORDER BY l.created_at DESC";
    $stmt = $pdo->query($sql);
    $all_lists = $stmt->fetchAll();
    
    // إحصائيات عامة
    $total_stats = [
        'total_lists' => count($all_lists),
        'completed_lists' => count(array_filter($all_lists, function($l) { return $l['status'] == 'completed'; })),
        'draft_lists' => count(array_filter($all_lists, function($l) { return $l['status'] == 'draft'; })),
        'total_amount' => array_sum(array_column($all_lists, 'total_amount')),
        'total_items' => array_sum(array_column($all_lists, 'items_count'))
    ];
    
    // إحصائيات المستخدمين
    $user_stats = [];
    foreach ($all_lists as $list) {
        $user_id = $list['created_by'];
        if (!isset($user_stats[$user_id])) {
            $user_stats[$user_id] = [
                'user_name' => $list['created_by_name'],
                'username' => $list['username'],
                'lists_count' => 0,
                'total_amount' => 0
            ];
        }
        $user_stats[$user_id]['lists_count']++;
        $user_stats[$user_id]['total_amount'] += $list['total_amount'];
    }
    
} catch (PDOException $e) {
    showMessage('خطأ في تحميل البيانات: ' . $e->getMessage(), 'error');
    $all_lists = [];
    $total_stats = ['total_lists' => 0, 'completed_lists' => 0, 'draft_lists' => 0, 'total_amount' => 0, 'total_items' => 0];
    $user_stats = [];
}

include 'includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h2><i class="bi bi-list-ul me-2"></i>مراقبة جميع القوائم</h2>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb">
                <li class="breadcrumb-item"><a href="admin_panel.php">لوحة الإدارة</a></li>
                <li class="breadcrumb-item active">جميع القوائم</li>
            </ol>
        </nav>
    </div>
    <div class="badge bg-info fs-6">
        <i class="bi bi-eye me-1"></i>مراقبة شاملة
    </div>
</div>

<!-- الإحصائيات العامة -->
<div class="row mb-4">
    <div class="col-md-2 col-sm-6 mb-3">
        <div class="card border-0 shadow-sm h-100" style="background: linear-gradient(135deg, #007bff 0%, #6610f2 100%);">
            <div class="card-body text-white">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h2 class="mb-1 fw-bold"><?php echo $total_stats['total_lists']; ?></h2>
                        <p class="mb-0 opacity-75">إجمالي القوائم</p>
                    </div>
                    <div class="text-end">
                        <i class="bi bi-list display-4 opacity-50"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-md-2 col-sm-6 mb-3">
        <div class="card border-0 shadow-sm h-100" style="background: linear-gradient(135deg, #28a745 0%, #20c997 100%);">
            <div class="card-body text-white">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h2 class="mb-1 fw-bold"><?php echo $total_stats['completed_lists']; ?></h2>
                        <p class="mb-0 opacity-75">مكتملة</p>
                    </div>
                    <div class="text-end">
                        <i class="bi bi-check-circle display-4 opacity-50"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-md-2 col-sm-6 mb-3">
        <div class="card border-0 shadow-sm h-100" style="background: linear-gradient(135deg, #ffc107 0%, #fd7e14 100%);">
            <div class="card-body text-white">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h2 class="mb-1 fw-bold"><?php echo $total_stats['draft_lists']; ?></h2>
                        <p class="mb-0 opacity-75">مسودات</p>
                    </div>
                    <div class="text-end">
                        <i class="bi bi-pencil display-4 opacity-50"></i>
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
                        <h2 class="mb-1 fw-bold"><?php echo formatCurrency($total_stats['total_amount']); ?></h2>
                        <p class="mb-0 opacity-75">إجمالي المبالغ</p>
                    </div>
                    <div class="text-end">
                        <i class="bi bi-currency-dollar display-4 opacity-50"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-md-3 col-sm-6 mb-3">
        <div class="card border-0 shadow-sm h-100" style="background: linear-gradient(135deg, #6c757d 0%, #495057 100%);">
            <div class="card-body text-white">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h2 class="mb-1 fw-bold"><?php echo number_format($total_stats['total_items']); ?></h2>
                        <p class="mb-0 opacity-75">إجمالي المنتجات</p>
                    </div>
                    <div class="text-end">
                        <i class="bi bi-box display-4 opacity-50"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- إحصائيات المستخدمين -->
<div class="card mb-4 border-0 shadow-sm">
    <div class="card-header bg-gradient-primary text-white">
        <h5 class="mb-0"><i class="bi bi-people me-2"></i>إحصائيات المستخدمين</h5>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead class="table-light">
                    <tr>
                        <th>المستخدم</th>
                        <th>عدد القوائم</th>
                        <th>إجمالي المبالغ</th>
                        <th>متوسط القائمة</th>
                        <th>الإجراءات</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($user_stats as $user_id => $stats): ?>
                    <tr>
                        <td>
                            <div>
                                <strong><?php echo htmlspecialchars($stats['user_name']); ?></strong>
                                <small class="d-block text-muted">@<?php echo htmlspecialchars($stats['username']); ?></small>
                            </div>
                        </td>
                        <td>
                            <span class="badge bg-primary"><?php echo $stats['lists_count']; ?> قائمة</span>
                        </td>
                        <td>
                            <span class="fw-bold text-success">
                                <?php echo formatCurrency($stats['total_amount']); ?>
                            </span>
                        </td>
                        <td>
                            <span class="text-info">
                                <?php echo formatCurrency($stats['total_amount'] / max($stats['lists_count'], 1)); ?>
                            </span>
                        </td>
                        <td>
                            <a href="?user_filter=<?php echo $user_id; ?>" class="btn btn-sm btn-outline-primary" title="تصفية قوائم هذا المستخدم">
                                <i class="bi bi-filter"></i>
                            </a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- قائمة جميع القوائم -->
<div class="card border-0 shadow-sm">
    <div class="card-header bg-gradient-success text-white d-flex justify-content-between align-items-center">
        <h5 class="mb-0"><i class="bi bi-list-ul me-2"></i>جميع القوائم</h5>
        <?php if (isset($_GET['user_filter'])): ?>
            <a href="?" class="btn btn-sm btn-secondary">
                <i class="bi bi-x-circle me-1"></i>إزالة التصفية
            </a>
        <?php endif; ?>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead class="table-light">
                    <tr>
                        <th>اسم القائمة</th>
                        <th>المستخدم</th>
                        <th>العميل</th>
                        <th>المبلغ الصافي</th>
                        <th>عدد المنتجات</th>
                        <th>المبلغ الإجمالي</th>
                        <th>الأرباح</th>
                        <th>الحالة</th>
                        <th>التاريخ</th>
                        <th>الإجراءات</th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    $filtered_lists = $all_lists;
                    if (isset($_GET['user_filter'])) {
                        $user_filter = $_GET['user_filter'];
                        $filtered_lists = array_filter($all_lists, function($list) use ($user_filter) {
                            return $list['created_by'] == $user_filter;
                        });
                    }
                    ?>
                    <?php foreach ($filtered_lists as $list): ?>
                    <tr>
                        <td>
                            <strong><?php echo htmlspecialchars($list['name']); ?></strong>
                        </td>
                        <td>
                            <div>
                                <small class="text-primary"><?php echo htmlspecialchars($list['created_by_name']); ?></small>
                                <small class="d-block text-muted">@<?php echo htmlspecialchars($list['username']); ?></small>
                            </div>
                        </td>
                        <td>
                            <span class="text-info fw-bold">
                                <?php echo htmlspecialchars($list['client_name'] ?? 'خارجية'); ?>
                            </span>
                        </td>
                        <td>
                            <span class="text-success fw-bold">
                                <?php echo htmlspecialchars($list['net_amount'] ?? '0 د.ع'); ?>
                            </span>
                        </td>
                        <td>
                            <span class="badge bg-info">
                                <?php echo $list['items_count']; ?> منتج
                            </span>
                        </td>
                        <td>
                            <span class="text-warning fw-bold">
                                <?php echo formatCurrency($list['items_total']); ?>
                            </span>
                        </td>
                        <td>
                            <?php 
                            // حساب الربح
                            $net_value = 0;
                            $net_amount_str = $list['net_amount'] ?? '0';
                            if (preg_match('/^[0-9]+\.?[0-9]*$/', $net_amount_str)) {
                                $net_value = floatval($net_amount_str);
                            } elseif (preg_match('/^[0-9,]+\.?[0-9]*$/', $net_amount_str)) {
                                $net_value = floatval(str_replace(',', '', $net_amount_str));
                            }
                            
                            $total_amount = $list['total_amount'] ?? 0;
                            $calculated_profit = $net_value - $total_amount;
                            $profit_class = ($calculated_profit >= 0) ? 'success' : 'danger';
                            ?>
                            <span class="text-<?php echo $profit_class; ?> fw-bold">
                                <?php 
                                if ($calculated_profit < 0) {
                                    echo number_format(abs($calculated_profit)) . ' د.ع -';
                                } else {
                                    echo formatCurrency($calculated_profit);
                                }
                                ?>
                            </span>
                        </td>
                        <td>
                            <span class="badge bg-<?php echo $list['status'] == 'completed' ? 'success' : ($list['status'] == 'cancelled' ? 'danger' : 'warning'); ?>">
                                <?php echo $list['status'] == 'completed' ? 'مكتملة' : ($list['status'] == 'cancelled' ? 'ملغية' : 'مسودة'); ?>
                            </span>
                        </td>
                        <td>
                            <small class="text-muted">
                                <?php echo date('Y-m-d', strtotime($list['created_at'])); ?>
                            </small>
                        </td>
                        <td>
                            <div class="btn-group" role="group">
                                <a href="view_list.php?id=<?php echo $list['id']; ?>" 
                                   class="btn btn-sm btn-outline-primary" title="عرض التفاصيل">
                                    <i class="bi bi-eye"></i>
                                </a>
                                <a href="list_items.php?id=<?php echo $list['id']; ?>" 
                                   class="btn btn-sm btn-outline-secondary" title="تعديل">
                                    <i class="bi bi-pencil"></i>
                                </a>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php if (empty($filtered_lists)): ?>
        <div class="text-center py-4">
            <i class="bi bi-inbox display-4 text-muted"></i>
            <p class="text-muted mt-3">لا توجد قوائم</p>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php include 'includes/footer.php'; ?>