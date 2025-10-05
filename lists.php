<?php
require_once 'includes/functions.php';
require_once 'config/database.php';

// التحقق من تسجيل الدخول
if (!isLoggedIn()) {
    redirect('login.php');
}

$pageTitle = 'إدارة القوائم';

try {
    $pdo = getDBConnection();
    
    // إعدادات لحل مشكلة cached plan في PostgreSQL
    $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, true);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    
    // إعدادات PostgreSQL لحل مشكلة cached plan
    $pdo->exec("SET client_encoding TO 'UTF8'");
    $pdo->exec("SET statement_timeout = 0");
    $pdo->exec("SET lock_timeout = 0");
    $pdo->exec("SET idle_in_transaction_session_timeout = 0");
    
    // تعطيل prepared statement caching
    $pdo->exec("SET plan_cache_mode = force_generic_plan");
    
    // إعدادات إضافية لحل مشكلة cached plan
    $pdo->exec("DEALLOCATE ALL");
    
    // معالجة إضافة قائمة جديدة
    if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] == 'add') {
        $name = sanitize($_POST['name']);
        $description = sanitize($_POST['description']);
        
        if (empty($name)) {
            showMessage('يرجى إدخال اسم القائمة', 'error');
        } else {
            $sql = "INSERT INTO lists (name, description, created_by) VALUES (?, ?, ?)";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$name, $description, $_SESSION['user_id']]);
            $list_id = $pdo->lastInsertId();
            
            // التحويل المباشر إلى صفحة الإدخال
            header("Location: list_items.php?id=$list_id");
            exit();
        }
    }
    
    // معالجة تحديث القائمة
    if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] == 'edit') {
        $list_id = $_POST['list_id'];
        $name = sanitize($_POST['name']);
        $description = sanitize($_POST['description']);
        $status = sanitize($_POST['status']);
        
        $sql = "UPDATE lists SET name = ?, description = ?, status = ? WHERE id = ? AND created_by = ?";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$name, $description, $status, $list_id, $_SESSION['user_id']]);
        showMessage('تم تحديث القائمة بنجاح', 'success');
    }
    
    // معالجة حذف القائمة
    if (isset($_GET['delete'])) {
        $list_id = $_GET['delete'];
        $sql = "DELETE FROM lists WHERE id = ? AND created_by = ?";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$list_id, $_SESSION['user_id']]);
        showMessage('تم حذف القائمة بنجاح', 'success');
    }
    
    // جلب قائمة القوائم مع التفاصيل الكاملة للمستخدم الحالي فقط
    $sql = "SELECT l.*, u.full_name as created_by_name,
                   (SELECT COUNT(*) FROM list_items li WHERE li.list_id = l.id) as items_count,
                   (SELECT COALESCE(SUM(li.total_price), 0) FROM list_items li WHERE li.list_id = l.id) as items_total
            FROM lists l 
            LEFT JOIN users u ON l.created_by = u.id 
            WHERE l.created_by = ?
            ORDER BY l.created_at DESC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$_SESSION['user_id']]);
    $lists = $stmt->fetchAll();
    
    // حساب المجاميع الإجمالية للمستخدم الحالي فقط (جمع كل المبالغ ولكن أرباح غير الخارجيين فقط)
    $sql_totals = "SELECT 
        COALESCE(SUM(l.total_amount), 0) as total_amount,
        COALESCE(SUM(CASE WHEN l.client_name != 'خارجية' OR l.client_name IS NULL THEN 
            CASE 
                WHEN l.net_amount ~ '^[0-9]+\.?[0-9]*$' THEN l.net_amount::numeric
                WHEN l.net_amount ~ '^[0-9,]+\.?[0-9]*$' THEN REPLACE(l.net_amount, ',', '')::numeric
                ELSE 0 
            END 
        ELSE 0 END), 0) as total_net_amount,
        COALESCE(SUM(CASE WHEN l.client_name != 'خارجية' OR l.client_name IS NULL THEN 
            CASE 
                WHEN l.profit_amount ~ '^[0-9]+\.?[0-9]*$' THEN l.profit_amount::numeric
                WHEN l.profit_amount ~ '^[0-9,]+\.?[0-9]*$' THEN REPLACE(l.profit_amount, ',', '')::numeric
                WHEN l.net_amount ~ '^[0-9]+\.?[0-9]*$' AND l.total_amount > 0 THEN 
                    (l.net_amount::numeric - l.total_amount)
                WHEN l.net_amount ~ '^[0-9,]+\.?[0-9]*$' AND l.total_amount > 0 THEN 
                    (REPLACE(l.net_amount, ',', '')::numeric - l.total_amount)
                ELSE 0 
            END 
        ELSE 0 END), 0) as total_profit_amount
        FROM lists l 
        WHERE l.status = 'completed' AND l.created_by = ?";
    $stmt_totals = $pdo->prepare($sql_totals);
    $stmt_totals->execute([$_SESSION['user_id']]);
    $overall_totals = $stmt_totals->fetch();
    
    // حساب المجاميع الشهرية للمستخدم الحالي فقط (جمع كل المبالغ ولكن أرباح غير الخارجيين فقط)
    $current_month = date('Y-m');
    $sql_monthly = "SELECT 
        COALESCE(SUM(l.total_amount), 0) as monthly_total_amount,
        COALESCE(SUM(CASE WHEN l.client_name != 'خارجية' OR l.client_name IS NULL THEN 
            CASE 
                WHEN l.net_amount ~ '^[0-9]+\.?[0-9]*$' THEN l.net_amount::numeric
                WHEN l.net_amount ~ '^[0-9,]+\.?[0-9]*$' THEN REPLACE(l.net_amount, ',', '')::numeric
                ELSE 0 
            END 
        ELSE 0 END), 0) as monthly_net_amount,
        COALESCE(SUM(CASE WHEN l.client_name != 'خارجية' OR l.client_name IS NULL THEN 
            CASE 
                WHEN l.profit_amount ~ '^[0-9]+\.?[0-9]*$' THEN l.profit_amount::numeric
                WHEN l.profit_amount ~ '^[0-9,]+\.?[0-9]*$' THEN REPLACE(l.profit_amount, ',', '')::numeric
                WHEN l.net_amount ~ '^[0-9]+\.?[0-9]*$' AND l.total_amount > 0 THEN 
                    (l.net_amount::numeric - l.total_amount)
                WHEN l.net_amount ~ '^[0-9,]+\.?[0-9]*$' AND l.total_amount > 0 THEN 
                    (REPLACE(l.net_amount, ',', '')::numeric - l.total_amount)
                ELSE 0 
            END 
        ELSE 0 END), 0) as monthly_profit_amount
        FROM lists l 
        WHERE l.status = 'completed' 
        AND DATE_TRUNC('month', l.created_at) = DATE_TRUNC('month', CURRENT_DATE)
        AND l.created_by = ?";
    $stmt_monthly = $pdo->prepare($sql_monthly);
    $stmt_monthly->execute([$_SESSION['user_id']]);
    $monthly_totals = $stmt_monthly->fetch();
    
} catch (PDOException $e) {
    // إذا كان الخطأ متعلق بـ cached plan، حاول إعادة الاتصال
    if (strpos($e->getMessage(), 'cached plan') !== false) {
        try {
            // إعادة إنشاء الاتصال
            $pdo = getDBConnection();
            $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, true);
            $pdo->exec("SET plan_cache_mode = force_generic_plan");
            $pdo->exec("DEALLOCATE ALL");
            
            // إعادة محاولة جلب البيانات الأساسية للمستخدم الحالي فقط
            $sql = "SELECT l.*, u.full_name as created_by_name FROM lists l 
                    LEFT JOIN users u ON l.created_by = u.id 
                    WHERE l.created_by = ?
                    ORDER BY l.created_at DESC";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$_SESSION['user_id']]);
            $lists = $stmt->fetchAll();
            
        } catch (PDOException $retryError) {
            showMessage('خطأ في تحميل البيانات: ' . $retryError->getMessage(), 'error');
            $lists = [];
            $overall_totals = ['total_amount' => 0, 'total_net_amount' => 0, 'total_profit_amount' => 0];
            $monthly_totals = ['monthly_total_amount' => 0, 'monthly_net_amount' => 0, 'monthly_profit_amount' => 0];
        }
    } else {
        showMessage('خطأ في تحميل البيانات: ' . $e->getMessage(), 'error');
        $lists = [];
        $overall_totals = ['total_amount' => 0, 'total_net_amount' => 0, 'total_profit_amount' => 0];
        $monthly_totals = ['monthly_total_amount' => 0, 'monthly_net_amount' => 0, 'monthly_profit_amount' => 0];
    }
}

include 'includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h2>إدارة القوائم</h2>
    <div>
        <button onclick="syncAllData()" class="btn btn-warning me-2" title="مزامنة جميع البيانات المالية">
            <i class="bi bi-arrow-clockwise me-1"></i>مزامنة البيانات
        </button>
        <a href="new_purchase_list.php" class="btn btn-success btn-lg">
            <i class="bi bi-lightning me-2"></i>إنشاء قائمة جديدة
        </a>
    </div>
</div>

<!-- كروت المجاميع الإجمالية -->
<div class="row mb-4">
    <!-- المبلغ الإجمالي الكلي -->
    <div class="col-md-3 col-sm-6 mb-3">
        <div class="card bg-primary">
            <div class="card-body">
                <div class="d-flex justify-content-between">
                    <div>
                        <h6 class="card-title text-dark">المبلغ الإجمالي الكلي</h6>
                        <h4 class="mb-0 text-dark"><?php echo formatCurrency($overall_totals['total_amount'] ?? 0); ?></h4>
                    </div>
                    <div class="align-self-center">
                        <i class="bi bi-currency-dollar fs-1 text-dark"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- المبلغ الإجمالي الشهري -->
    <div class="col-md-3 col-sm-6 mb-3">
        <div class="card bg-info">
            <div class="card-body">
                <div class="d-flex justify-content-between">
                    <div>
                        <h6 class="card-title text-dark">المبلغ الإجمالي الشهري</h6>
                        <h4 class="mb-0 text-dark"><?php echo formatCurrency($monthly_totals['monthly_total_amount'] ?? 0); ?></h4>
                    </div>
                    <div class="align-self-center">
                        <i class="bi bi-calendar-month fs-1 text-dark"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- الأرباح الشهرية -->
    <div class="col-md-3 col-sm-6 mb-3">
        <div class="card bg-success">
            <div class="card-body">
                <div class="d-flex justify-content-between">
                    <div>
                        <h6 class="card-title text-dark">الأرباح الشهرية</h6>
                        <h4 class="mb-0 text-dark"><?php echo formatCurrency($monthly_totals['monthly_profit_amount'] ?? 0); ?></h4>
                    </div>
                    <div class="align-self-center">
                        <i class="bi bi-graph-up fs-1 text-dark"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- الأرباح الكلية -->
    <div class="col-md-3 col-sm-6 mb-3">
        <div class="card bg-warning">
            <div class="card-body">
                <div class="d-flex justify-content-between">
                    <div>
                        <h6 class="card-title text-dark">الأرباح الكلية</h6>
                        <h4 class="mb-0 text-dark"><?php echo formatCurrency($overall_totals['total_profit_amount'] ?? 0); ?></h4>
                    </div>
                    <div class="align-self-center">
                        <i class="bi bi-trophy fs-1 text-dark"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- قائمة القوائم المضغوطة -->
<div class="mini-card">
    <div class="mini-card-header">
        <i class="bi bi-list-ul me-2"></i>
        قائمة القوائم
    </div>
    <div class="mini-card-body p-0">
        <div class="compact-table-container">
            <div class="table-responsive">
                <table class="table table-hover mb-0 table-mobile-enhanced" id="listsTable">
                <thead>
                    <tr>
                        <th>اسم القائمة</th>
                        <th>اسم العميل</th>
                        <th>المبلغ الصافي</th>
                        <th>عدد المنتجات</th>
                        <th>المبلغ الإجمالي</th>
                        <th>الأرباح</th>
                        <th>التاريخ</th>
                        <th>الحالة</th>
                        <th>أنشأها</th>
                        <th>الإجراءات</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($lists as $list): ?>
                    <tr>
                        <td>
                            <strong><?php echo htmlspecialchars($list['name']); ?></strong>
                        </td>
                        <td>
                            <span class="text-primary fw-bold">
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
                                <?php echo $list['items_count'] ?? 0; ?> منتج
                            </span>
                        </td>
                        <td>
                            <span class="text-warning fw-bold">
                                <?php echo formatCurrency($list['total_amount'] ?? $list['items_total']); ?>
                            </span>
                        </td>
                        <td>
                            <?php 
                            // حساب الربح الصحيح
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
                            <small class="text-muted">
                                <?php echo htmlspecialchars($list['purchase_date'] ?? formatDate($list['created_at'])); ?>
                            </small>
                        </td>
                        <td>
                            <?php 
                            // فحص إذا كان المبلغ الإجمالي أكثر من المبلغ الصافي
                            $net_value = 0;
                            $net_amount_str = $list['net_amount'] ?? '0';
                            if (preg_match('/^[0-9]+\.?[0-9]*$/', $net_amount_str)) {
                                $net_value = floatval($net_amount_str);
                            } elseif (preg_match('/^[0-9,]+\.?[0-9]*$/', $net_amount_str)) {
                                $net_value = floatval(str_replace(',', '', $net_amount_str));
                            }
                            
                            $total_amount = $list['total_amount'] ?? $list['items_total'] ?? 0;
                            $needs_review = $total_amount > $net_value;
                            
                            if ($needs_review): ?>
                                <span class="badge bg-danger text-white fw-bold">
                                    <i class="bi bi-exclamation-triangle me-1"></i>مراجعة
                                </span>
                            <?php else: ?>
                                <span class="badge bg-<?php echo $list['status'] == 'completed' ? 'success' : ($list['status'] == 'cancelled' ? 'danger' : 'warning'); ?>">
                                    <?php echo $list['status'] == 'completed' ? 'مكتملة' : ($list['status'] == 'cancelled' ? 'ملغية' : 'مسودة'); ?>
                                </span>
                            <?php endif; ?>
                        </td>
                        <td><?php echo htmlspecialchars($list['created_by_name'] ?? ''); ?></td>
                        <td>
                            <div class="btn-group" role="group">
                                <a href="view_list.php?id=<?php echo $list['id']; ?>" 
                                   class="btn btn-sm btn-outline-primary" title="عرض التفاصيل">
                                    <i class="bi bi-eye"></i>
                                </a>
                                <button type="button" class="btn btn-sm btn-outline-secondary" 
                                        onclick="editList(<?php echo htmlspecialchars(json_encode($list)); ?>)" title="تعديل">
                                    <i class="bi bi-pencil"></i>
                                </button>
                                <a href="?delete=<?php echo $list['id']; ?>" 
                                   class="btn btn-sm btn-outline-danger"
                                   onclick="return confirmDelete('هل أنت متأكد من حذف هذه القائمة؟')" title="حذف">
                                    <i class="bi bi-trash"></i>
                                </a>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
                </table>
            </div>
        </div>
    </div>
</div>


<!-- Modal تعديل قائمة -->
<div class="modal fade" id="editListModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">تعديل القائمة</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <input type="hidden" name="action" value="edit">
                    <input type="hidden" name="list_id" id="edit_list_id">
                    
                    <div class="mb-3">
                        <label for="edit_name" class="form-label">اسم القائمة *</label>
                        <input type="text" class="form-control" id="edit_name" name="name" required>
                    </div>
                    
                    <div class="mb-3">
                        <label for="edit_description" class="form-label">الوصف</label>
                        <textarea class="form-control" id="edit_description" name="description" rows="3"></textarea>
                    </div>
                    
                    <div class="mb-3">
                        <label for="edit_status" class="form-label">الحالة</label>
                        <select class="form-select" id="edit_status" name="status">
                            <option value="draft">مسودة</option>
                            <option value="completed">مكتملة</option>
                            <option value="cancelled">ملغية</option>
                        </select>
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
function editList(list) {
    document.getElementById('edit_list_id').value = list.id;
    document.getElementById('edit_name').value = list.name;
    document.getElementById('edit_description').value = list.description || '';
    document.getElementById('edit_status').value = list.status;
    
    new bootstrap.Modal(document.getElementById('editListModal')).show();
}

function syncAllData() {
    if (confirm('هل أنت متأكد من مزامنة جميع البيانات المالية؟ قد تستغرق هذه العملية بعض الوقت.')) {
        const btn = event.target;
        const originalText = btn.innerHTML;
        btn.innerHTML = '<i class="spinner-border spinner-border-sm me-1"></i>جاري المزامنة...';
        btn.disabled = true;
        
        fetch('sync_api.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({action: 'sync_all'})
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                alert('تمت مزامنة ' + data.count + ' قائمة بنجاح!');
                location.reload();
            } else {
                alert('فشلت عملية المزامنة: ' + data.message);
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert('حدث خطأ أثناء المزامنة');
        })
        .finally(() => {
            btn.innerHTML = originalText;
            btn.disabled = false;
        });
    }
}

</script>

<?php include 'includes/footer.php'; ?>
