<?php
require_once 'includes/functions.php';
require_once 'config/database.php';

// التحقق من صلاحيات المالك
if (!isOwner()) {
    showMessage('ليس لديك صلاحية للوصول إلى هذه الصفحة', 'danger');
    redirect('dashboard.php');
}

$pageTitle = 'مراقبة قاعدة البيانات - Owner Panel';

try {
    $pdo = getDBConnection();
    
    // الحصول على الجدول المطلوب
    $selected_table = $_GET['table'] ?? '';
    
    // قائمة الجداول المتاحة
    $available_tables = [
        'users' => 'المستخدمين',
        'warehouses' => 'المخازن', 
        'products' => 'المنتجات',
        'lists' => 'القوائم',
        'list_items' => 'عناصر القوائم',
        'transactions' => 'المعاملات المالية'
    ];
    
    $table_data = [];
    $table_columns = [];
    
    if ($selected_table && array_key_exists($selected_table, $available_tables)) {
        // جلب أعمدة الجدول
        $sql = "SELECT column_name, data_type, is_nullable 
                FROM information_schema.columns 
                WHERE table_name = ? AND table_schema = 'public'
                ORDER BY ordinal_position";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$selected_table]);
        $table_columns = $stmt->fetchAll();
        
        // جلب بيانات الجدول (آخر 100 سجل)
        $sql = "SELECT * FROM {$selected_table} ORDER BY id DESC LIMIT 100";
        $stmt = $pdo->query($sql);
        $table_data = $stmt->fetchAll();
        
        // إحصائيات الجدول
        $count_sql = "SELECT COUNT(*) as total FROM {$selected_table}";
        $count_stmt = $pdo->query($count_sql);
        $total_records = $count_stmt->fetch()['total'];
    }
    
} catch (PDOException $e) {
    showMessage('خطأ في تحميل البيانات: ' . $e->getMessage(), 'error');
    $table_data = [];
    $table_columns = [];
    $total_records = 0;
}

include 'includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h2><i class="bi bi-database me-2"></i>مراقبة قاعدة البيانات</h2>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb">
                <li class="breadcrumb-item"><a href="admin_panel.php">لوحة الإدارة</a></li>
                <li class="breadcrumb-item active">قاعدة البيانات</li>
            </ol>
        </nav>
    </div>
    <div class="badge bg-danger fs-6">
        <i class="bi bi-shield-exclamation me-1"></i>عرض فقط
    </div>
</div>

<!-- اختيار الجدول -->
<div class="row mb-4">
    <div class="col-md-12">
        <div class="card">
            <div class="card-header">
                <h5 class="mb-0">اختيار الجدول</h5>
            </div>
            <div class="card-body">
                <div class="row">
                    <?php foreach ($available_tables as $table_key => $table_name): ?>
                    <div class="col-md-4 col-sm-6 mb-3">
                        <a href="?table=<?php echo $table_key; ?>" 
                           class="btn btn-outline-primary w-100 <?php echo $selected_table == $table_key ? 'active' : ''; ?>">
                            <i class="bi bi-table me-2"></i><?php echo $table_name; ?>
                        </a>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<?php if ($selected_table): ?>
<!-- معلومات الجدول -->
<div class="row mb-4">
    <div class="col-md-6">
        <div class="card bg-info text-white">
            <div class="card-body text-center">
                <h4><?php echo $available_tables[$selected_table]; ?></h4>
                <p class="mb-0">الجدول: <?php echo $selected_table; ?></p>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card bg-success text-white">
            <div class="card-body text-center">
                <h4><?php echo count($table_columns); ?></h4>
                <p class="mb-0">عدد الأعمدة</p>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card bg-warning text-white">
            <div class="card-body text-center">
                <h4><?php echo number_format($total_records ?? 0); ?></h4>
                <p class="mb-0">إجمالي السجلات</p>
            </div>
        </div>
    </div>
</div>

<!-- هيكل الجدول -->
<div class="card mb-4">
    <div class="card-header">
        <h5 class="mb-0">هيكل الجدول - الأعمدة</h5>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-sm mb-0">
                <thead class="table-light">
                    <tr>
                        <th>اسم العمود</th>
                        <th>نوع البيانات</th>
                        <th>يسمح بـ NULL</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($table_columns as $column): ?>
                    <tr>
                        <td><strong><?php echo htmlspecialchars($column['column_name']); ?></strong></td>
                        <td><span class="badge bg-secondary"><?php echo $column['data_type']; ?></span></td>
                        <td>
                            <span class="badge bg-<?php echo $column['is_nullable'] == 'YES' ? 'success' : 'danger'; ?>">
                                <?php echo $column['is_nullable'] == 'YES' ? 'نعم' : 'لا'; ?>
                            </span>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- بيانات الجدول -->
<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h5 class="mb-0">بيانات الجدول (آخر 100 سجل)</h5>
        <span class="badge bg-primary"><?php echo count($table_data); ?> سجل معروض</span>
    </div>
    <div class="card-body p-0">
        <?php if (!empty($table_data)): ?>
        <div class="table-responsive">
            <table class="table table-hover table-sm mb-0">
                <thead class="table-light">
                    <tr>
                        <?php if (!empty($table_data[0])): ?>
                            <?php foreach (array_keys($table_data[0]) as $column): ?>
                                <?php if (!is_numeric($column)): ?>
                                <th><?php echo htmlspecialchars($column); ?></th>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($table_data as $row): ?>
                    <tr>
                        <?php foreach ($row as $key => $value): ?>
                            <?php if (!is_numeric($key)): ?>
                            <td>
                                <?php 
                                if (is_null($value)) {
                                    echo '<span class="text-muted">NULL</span>';
                                } elseif (is_bool($value)) {
                                    echo '<span class="badge bg-' . ($value ? 'success' : 'danger') . '">' . ($value ? 'true' : 'false') . '</span>';
                                } elseif (strlen($value) > 50) {
                                    echo '<span title="' . htmlspecialchars($value) . '">' . htmlspecialchars(substr($value, 0, 50)) . '...</span>';
                                } else {
                                    echo htmlspecialchars($value);
                                }
                                ?>
                            </td>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php else: ?>
        <div class="text-center py-4">
            <i class="bi bi-inbox display-4 text-muted"></i>
            <p class="text-muted mt-3">لا توجد بيانات في هذا الجدول</p>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php else: ?>
<!-- رسالة عدم اختيار جدول -->
<div class="text-center py-5">
    <i class="bi bi-database display-1 text-muted"></i>
    <h3 class="text-muted mt-3">اختر جدولاً لعرض بياناته</h3>
    <p class="text-muted">استخدم الأزرار أعلاه لاختيار الجدول المراد مشاهدته</p>
</div>
<?php endif; ?>

<!-- تنبيه أمني -->
<div class="alert alert-danger mt-4" role="alert">
    <i class="bi bi-shield-exclamation me-2"></i>
    <strong>تنبيه أمني:</strong> هذه الصفحة تعرض بيانات حساسة من قاعدة البيانات. 
    المعلومات معروضة للمشاهدة فقط ولا يمكن تعديلها من هنا.
</div>

<?php include 'includes/footer.php'; ?>