<?php
require_once 'includes/functions.php';
require_once 'config/database.php';

// التحقق من تسجيل الدخول
if (!isLoggedIn()) {
    redirect('login.php');
}

$pageTitle = 'عناصر القائمة';
$list_id = $_GET['id'] ?? 0;

// إذا لم يتم تمرير ID، قم بإنشاء قائمة جديدة تلقائياً
if (!$list_id) {
    try {
        $pdo = getDBConnection();
        $name = '';
        $description = '';
        
        $sql = "INSERT INTO lists (name, description, created_by) VALUES (?, ?, ?)";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$name, $description, $_SESSION['user_id']]);
        $list_id = $pdo->lastInsertId();
        
        redirect("list_items_new.php?id=$list_id");
    } catch (PDOException $e) {
        showMessage('خطأ في إنشاء القائمة: ' . $e->getMessage(), 'error');
        redirect('lists.php');
    }
}

try {
    $pdo = getDBConnection();
    
    // إعدادات PostgreSQL
    $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, true);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    
    $pdo->exec("SET client_encoding TO 'UTF8'");
    $pdo->exec("SET plan_cache_mode = force_generic_plan");
    
    // جلب معلومات القائمة
    $sql = "SELECT * FROM lists WHERE id = ?";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$list_id]);
    $list = $stmt->fetch();
    
    if (!$list) {
        showMessage('القائمة غير موجودة', 'error');
        redirect('lists.php');
    }
    
    // جلب عناصر القائمة
    $sql = "SELECT * FROM list_items WHERE list_id = ? ORDER BY id DESC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$list_id]);
    $items = $stmt->fetchAll();
    
    // حساب المجموع الإجمالي
    $total_amount = 0;
    foreach ($items as $item) {
        $total_amount += $item['total_price'];
    }
    
    // تحديث المجموع في جدول القوائم
    $sql = "UPDATE lists SET total_amount = ? WHERE id = ?";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$total_amount, $list_id]);
    
    // تحديث المبلغ الصافي والأرباح إذا لم تكن محددة
    $sql = "UPDATE lists SET 
            net_amount = COALESCE(net_amount, ?::numeric),
            profit_amount = COALESCE(profit_amount, (?::numeric - ?::numeric))
            WHERE id = ?";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$total_amount, 0, $total_amount, $list_id]);
    
} catch (PDOException $e) {
    die('خطأ في قاعدة البيانات: ' . $e->getMessage());
}

// وظيفة تنسيق العملة المحسنة
function formatCurrencyEnhanced($amount) {
    if (!$amount || $amount == 0) return '0 د.ع';
    
    // فرض استخدام locale الإنجليزية
    $originalLocale = setlocale(LC_NUMERIC, 0);
    setlocale(LC_NUMERIC, 'C');
    
    // تنسيق الرقم بفواصل الآلاف
    if ($amount == intval($amount)) {
        $formatted = number_format($amount, 0, '.', ',') . ' د.ع';
    } else {
        $formatted = number_format($amount, 2, '.', ',') . ' د.ع';
    }
    
    setlocale(LC_NUMERIC, $originalLocale);
    
    // تحويل أي أرقام عربية لإنجليزية
    $arabicNumbers = ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'];
    $englishNumbers = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];
    $formatted = str_replace($arabicNumbers, $englishNumbers, $formatted);
    
    return $formatted;
}

// معالجة طلبات AJAX
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['ajax'])) {
    header('Content-Type: application/json');
    
    try {
        $action = $_POST['action'] ?? '';
        
        switch ($action) {
            case 'update_list_info':
                $name = sanitize($_POST['name'] ?? '');
                $description = sanitize($_POST['description'] ?? '');
                
                $sql = "UPDATE lists SET name = ?, description = ? WHERE id = ?";
                $stmt = $pdo->prepare($sql);
                $stmt->execute([$name, $description, $list_id]);
                
                echo json_encode(['success' => true, 'message' => 'تم تحديث معلومات القائمة']);
                break;
                
            case 'add_item':
                $product_name = sanitize($_POST['product_name'] ?? '');
                $quantity = intval($_POST['quantity'] ?? 0);
                $unit_price = floatval($_POST['unit_price'] ?? 0);
                $total_price = $quantity * $unit_price;
                
                if (empty($product_name) || $quantity <= 0 || $unit_price <= 0) {
                    echo json_encode(['success' => false, 'message' => 'يرجى ملء جميع الحقول']);
                    break;
                }
                
                $sql = "INSERT INTO list_items (list_id, product_name, quantity, unit_price, total_price) VALUES (?, ?, ?, ?, ?)";
                $stmt = $pdo->prepare($sql);
                $stmt->execute([$list_id, $product_name, $quantity, $unit_price, $total_price]);
                
                $item_id = $pdo->lastInsertId();
                
                // حساب المجموع الجديد
                $sql = "SELECT SUM(total_price) as total FROM list_items WHERE list_id = ?";
                $stmt = $pdo->prepare($sql);
                $stmt->execute([$list_id]);
                $new_total = $stmt->fetch()['total'] ?? 0;
                
                // تحديث المجموع في جدول القوائم
                $sql = "UPDATE lists SET total_amount = ? WHERE id = ?";
                $stmt = $pdo->prepare($sql);
                $stmt->execute([$new_total, $list_id]);
                
                // تحديث المبلغ الصافي والأرباح إذا لم تكن محددة
                $sql = "UPDATE lists SET 
                        net_amount = COALESCE(net_amount, ?::numeric),
                        profit_amount = COALESCE(profit_amount, (?::numeric - ?::numeric))
                        WHERE id = ?";
                $stmt = $pdo->prepare($sql);
                $stmt->execute([$new_total, $new_total, 0, $list_id]);
                
                echo json_encode([
                    'success' => true, 
                    'message' => 'تم إضافة العنصر بنجاح',
                    'item' => [
                        'id' => $item_id,
                        'product_name' => $product_name,
                        'quantity' => $quantity,
                        'unit_price' => $unit_price,
                        'total_price' => $total_price
                    ],
                    'new_total' => $new_total
                ]);
                break;
                
            case 'edit_item':
                $item_id = intval($_POST['item_id'] ?? 0);
                $product_name = sanitize($_POST['product_name'] ?? '');
                $quantity = intval($_POST['quantity'] ?? 0);
                $unit_price = floatval($_POST['unit_price'] ?? 0);
                $total_price = $quantity * $unit_price;
                
                if (empty($product_name) || $quantity <= 0 || $unit_price <= 0) {
                    echo json_encode(['success' => false, 'message' => 'يرجى ملء جميع الحقول']);
                    break;
                }
                
                $sql = "UPDATE list_items SET product_name = ?, quantity = ?, unit_price = ?, total_price = ? WHERE id = ? AND list_id = ?";
                $stmt = $pdo->prepare($sql);
                $stmt->execute([$product_name, $quantity, $unit_price, $total_price, $item_id, $list_id]);
                
                // حساب المجموع الجديد
                $sql = "SELECT SUM(total_price) as total FROM list_items WHERE list_id = ?";
                $stmt = $pdo->prepare($sql);
                $stmt->execute([$list_id]);
                $new_total = $stmt->fetch()['total'] ?? 0;
                
                // تحديث المجموع في جدول القوائم
                $sql = "UPDATE lists SET total_amount = ? WHERE id = ?";
                $stmt = $pdo->prepare($sql);
                $stmt->execute([$new_total, $list_id]);
                
                // تحديث المبلغ الصافي والأرباح إذا لم تكن محددة
                $sql = "UPDATE lists SET 
                        net_amount = COALESCE(net_amount, ?::numeric),
                        profit_amount = COALESCE(profit_amount, (?::numeric - ?::numeric))
                        WHERE id = ?";
                $stmt = $pdo->prepare($sql);
                $stmt->execute([$new_total, $new_total, 0, $list_id]);
                
                echo json_encode([
                    'success' => true, 
                    'message' => 'تم تحديث العنصر بنجاح',
                    'item' => [
                        'id' => $item_id,
                        'product_name' => $product_name,
                        'quantity' => $quantity,
                        'unit_price' => $unit_price,
                        'total_price' => $total_price
                    ],
                    'new_total' => $new_total
                ]);
                break;
                
            case 'delete_item':
                $item_id = intval($_POST['item_id'] ?? 0);
                
                $sql = "DELETE FROM list_items WHERE id = ? AND list_id = ?";
                $stmt = $pdo->prepare($sql);
                $stmt->execute([$item_id, $list_id]);
                
                // حساب المجموع الجديد
                $sql = "SELECT SUM(total_price) as total FROM list_items WHERE list_id = ?";
                $stmt = $pdo->prepare($sql);
                $stmt->execute([$list_id]);
                $new_total = $stmt->fetch()['total'] ?? 0;
                
                // تحديث المجموع في جدول القوائم
                $sql = "UPDATE lists SET total_amount = ? WHERE id = ?";
                $stmt = $pdo->prepare($sql);
                $stmt->execute([$new_total, $list_id]);
                
                // تحديث المبلغ الصافي والأرباح إذا لم تكن محددة
                $sql = "UPDATE lists SET 
                        net_amount = COALESCE(net_amount, ?::numeric),
                        profit_amount = COALESCE(profit_amount, (?::numeric - ?::numeric))
                        WHERE id = ?";
                $stmt = $pdo->prepare($sql);
                $stmt->execute([$new_total, $new_total, 0, $list_id]);
                
                echo json_encode([
                    'success' => true, 
                    'message' => 'تم حذف العنصر بنجاح',
                    'new_total' => $new_total
                ]);
                break;
                
            case 'search_products':
                $search = sanitize($_POST['search'] ?? '');
                
                if (strlen($search) < 2) {
                    echo json_encode(['products' => []]);
                    break;
                }
                
                $sql = "SELECT id, name, warehouse_selling_price FROM products WHERE name ILIKE ? LIMIT 10";
                $stmt = $pdo->prepare($sql);
                $stmt->execute(['%' . $search . '%']);
                $products = $stmt->fetchAll();
                
                echo json_encode(['products' => $products]);
                break;
                
            default:
                echo json_encode(['success' => false, 'message' => 'إجراء غير معروف']);
        }
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'خطأ في قاعدة البيانات: ' . $e->getMessage()]);
    }
    exit;
}

include 'includes/header.php';
?>

<style>
/* فرض استخدام الأرقام الإنجليزية مع فواصل الآلاف */
.price, .currency, .number, .amount, .total-amount, 
.formatted-number, table td, .suggestion-price, .product-price {
    font-variant-numeric: lining-nums !important;
    font-feature-settings: "lnum" !important;
    direction: ltr !important;
    unicode-bidi: embed !important;
    display: inline-block !important;
    font-family: 'Arial', 'Roboto', sans-serif !important;
}

/* تصميم محسن للجدول */
.table-responsive {
    box-shadow: 0 0 20px rgba(0,0,0,0.1);
    border-radius: 10px;
    overflow: hidden;
}

.table thead th {
    background: linear-gradient(135deg, #0d6efd, #0a58ca);
    color: white;
    border: none;
    padding: 15px;
    font-weight: 600;
}

.table tbody tr {
    transition: all 0.3s ease;
}

.table tbody tr:hover {
    background-color: #f8f9fa;
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(0,0,0,0.1);
}

.table td {
    padding: 12px 15px;
    vertical-align: middle;
    border-bottom: 1px solid #e9ecef;
}

/* تصميم النماذج */
.form-control {
    border: 2px solid #e9ecef;
    border-radius: 8px;
    padding: 10px 15px;
    transition: all 0.3s ease;
}

.form-control:focus {
    border-color: #0d6efd;
    box-shadow: 0 0 0 0.2rem rgba(13,110,253,0.25);
    transform: translateY(-1px);
}

/* تصميم الأزرار */
.btn {
    border-radius: 8px;
    padding: 10px 20px;
    font-weight: 600;
    transition: all 0.3s ease;
}

.btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(0,0,0,0.2);
}

/* تصميم البطاقات */
.card {
    border: none;
    border-radius: 15px;
    box-shadow: 0 5px 20px rgba(0,0,0,0.1);
    transition: all 0.3s ease;
}

.card:hover {
    transform: translateY(-5px);
    box-shadow: 0 10px 30px rgba(0,0,0,0.15);
}

/* اقتراحات البحث */
.suggestions-list {
    position: absolute;
    top: 100%;
    left: 0;
    right: 0;
    background: white;
    border: 1px solid #e9ecef;
    border-top: none;
    border-radius: 0 0 8px 8px;
    max-height: 200px;
    overflow-y: auto;
    z-index: 1000;
    box-shadow: 0 4px 12px rgba(0,0,0,0.1);
}

.suggestion-item {
    padding: 10px 15px;
    cursor: pointer;
    border-bottom: 1px solid #f8f9fa;
    transition: all 0.2s ease;
}

.suggestion-item:hover {
    background-color: #f8f9fa;
}

.suggestion-item:last-child {
    border-bottom: none;
}

.suggestion-price {
    color: #28a745;
    font-weight: 600;
    font-size: 0.9rem;
}

/* تأثيرات الحركة */
@keyframes fadeIn {
    from { opacity: 0; transform: translateY(20px); }
    to { opacity: 1; transform: translateY(0); }
}

.fade-in {
    animation: fadeIn 0.5s ease;
}

/* تصميم responsive */
@media (max-width: 768px) {
    .table-responsive {
        font-size: 0.9rem;
    }
    
    .btn {
        padding: 8px 12px;
        font-size: 0.9rem;
    }
    
    .card {
        margin-bottom: 15px;
    }
}

/* تنسيق المبلغ الإجمالي */
.total-display {
    background: linear-gradient(135deg, #28a745, #20c997);
    color: white;
    padding: 20px;
    border-radius: 15px;
    text-align: center;
    box-shadow: 0 5px 20px rgba(40,167,69,0.3);
}

.total-amount-large {
    font-size: 2rem;
    font-weight: 700;
    text-shadow: 2px 2px 4px rgba(0,0,0,0.2);
}

/* تأثيرات الخطأ والنجاح */
.alert {
    border: none;
    border-radius: 10px;
    padding: 15px 20px;
    margin-bottom: 20px;
}

.alert-success {
    background: linear-gradient(135deg, #d4edda, #c3e6cb);
    color: #155724;
}

.alert-danger {
    background: linear-gradient(135deg, #f8d7da, #f5c6cb);
    color: #721c24;
}

.loading {
    display: none;
    text-align: center;
    padding: 20px;
}

.spinner-border {
    width: 3rem;
    height: 3rem;
}
</style>

<div class="container-fluid py-4">
    <div class="row">
        <div class="col-12">
            <!-- رأس الصفحة -->
            <div class="card mb-4 fade-in">
                <div class="card-header bg-primary text-white">
                    <div class="row align-items-center">
                        <div class="col-md-6">
                            <h4 class="mb-0">
                                <i class="bi bi-list-ul me-2"></i>
                                إدارة عناصر القائمة
                            </h4>
                        </div>
                        <div class="col-md-6 text-end">
                            <a href="lists.php" class="btn btn-light">
                                <i class="bi bi-arrow-right me-1"></i>
                                العودة للقوائم
                            </a>
                        </div>
                    </div>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-6">
                            <label class="form-label fw-bold">اسم العميل - رقم الكشف:</label>
                            <input type="text" class="form-control" id="list_name" 
                                   value="<?php echo htmlspecialchars($list['name']); ?>" 
                                   placeholder="اسم العميل - رقم الكشف">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-bold">وصف الكشف:</label>
                            <input type="text" class="form-control" id="list_description" 
                                   value="<?php echo htmlspecialchars($list['description']); ?>" 
                                   placeholder="وصف الكشف">
                        </div>
                    </div>
                    <div class="text-end mt-3">
                        <button type="button" class="btn btn-success" onclick="updateListInfo()">
                            <i class="bi bi-check-lg me-1"></i>
                            حفظ المعلومات
                        </button>
                    </div>
                </div>
            </div>

            <!-- نموذج إضافة عنصر جديد -->
            <div class="card mb-4 fade-in">
                <div class="card-header bg-success text-white">
                    <h5 class="mb-0">
                        <i class="bi bi-plus-circle me-2"></i>
                        إضافة عنصر جديد
                    </h5>
                </div>
                <div class="card-body">
                    <form id="addItemForm">
                        <div class="row">
                            <div class="col-md-4">
                                <label class="form-label fw-bold">اسم المنتج:</label>
                                <div class="position-relative">
                                    <input type="text" class="form-control" id="product_name" 
                                           placeholder="اكتب لبحث عن منتج..." autocomplete="off">
                                    <div class="suggestions-list" id="suggestions"></div>
                                </div>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label fw-bold">الكمية:</label>
                                <input type="number" class="form-control" id="quantity" 
                                       min="1" step="1" value="1">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label fw-bold">سعر الوحدة:</label>
                                <input type="text" class="form-control formatted-number" id="unit_price" 
                                       placeholder="0">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label fw-bold">المجموع:</label>
                                <input type="text" class="form-control formatted-number" id="total_price" 
                                       readonly>
                            </div>
                            <div class="col-md-1 d-flex align-items-end">
                                <button type="submit" class="btn btn-primary w-100">
                                    <i class="bi bi-plus"></i>
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>

            <!-- قائمة العناصر -->
            <div class="card mb-4 fade-in">
                <div class="card-header bg-info text-white">
                    <h5 class="mb-0">
                        <i class="bi bi-table me-2"></i>
                        عناصر القائمة
                    </h5>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead>
                                <tr>
                                    <th>المنتج</th>
                                    <th>الكمية</th>
                                    <th>سعر الوحدة</th>
                                    <th>المجموع</th>
                                    <th width="120">الإجراءات</th>
                                </tr>
                            </thead>
                            <tbody id="items_table_body">
                                <?php foreach ($items as $item): ?>
                                <tr id="item_<?php echo $item['id']; ?>">
                                    <td><?php echo htmlspecialchars($item['product_name']); ?></td>
                                    <td class="number"><?php echo $item['quantity']; ?></td>
                                    <td class="price"><?php echo formatCurrencyEnhanced($item['unit_price']); ?></td>
                                    <td class="price"><?php echo formatCurrencyEnhanced($item['total_price']); ?></td>
                                    <td>
                                        <button type="button" class="btn btn-sm btn-outline-primary me-1" 
                                                onclick="editItem(<?php echo $item['id']; ?>, '<?php echo htmlspecialchars($item['product_name']); ?>', <?php echo $item['quantity']; ?>, <?php echo $item['unit_price']; ?>)">
                                            <i class="bi bi-pencil"></i>
                                        </button>
                                        <button type="button" class="btn btn-sm btn-outline-danger" 
                                                onclick="deleteItem(<?php echo $item['id']; ?>)">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    
                    <?php if (empty($items)): ?>
                    <div class="text-center py-5" id="empty_message">
                        <i class="bi bi-inbox display-1 text-muted"></i>
                        <h5 class="text-muted mt-3">لا توجد عناصر في القائمة</h5>
                        <p class="text-muted">ابدأ بإضافة المنتجات باستخدام النموذج أعلاه</p>
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- المجموع الإجمالي -->
            <div class="row">
                <div class="col-md-6 offset-md-6">
                    <div class="total-display">
                        <h6 class="mb-2">المبلغ الإجمالي</h6>
                        <div class="total-amount-large formatted-number" id="grand_total">
                            <?php echo formatCurrencyEnhanced($total_amount); ?>
                        </div>
                        <small class="d-block mt-2 opacity-75">
                            عدد العناصر: <span id="items_count"><?php echo count($items); ?></span>
                        </small>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Loading Spinner -->
<div class="loading" id="loading">
    <div class="spinner-border text-primary" role="status">
        <span class="visually-hidden">جاري التحميل...</span>
    </div>
    <p class="mt-2">جاري المعالجة...</p>
</div>

<!-- Modal لتحرير العنصر -->
<div class="modal fade" id="editModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title">تحرير العنصر</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <form id="editItemForm">
                    <input type="hidden" id="edit_item_id">
                    <div class="mb-3">
                        <label class="form-label fw-bold">اسم المنتج:</label>
                        <input type="text" class="form-control" id="edit_product_name">
                    </div>
                    <div class="row">
                        <div class="col-md-4">
                            <label class="form-label fw-bold">الكمية:</label>
                            <input type="number" class="form-control" id="edit_quantity" min="1" step="1">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-bold">سعر الوحدة:</label>
                            <input type="text" class="form-control formatted-number" id="edit_unit_price">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-bold">المجموع:</label>
                            <input type="text" class="form-control formatted-number" id="edit_total_price" readonly>
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">إلغاء</button>
                <button type="button" class="btn btn-primary" onclick="saveEditItem()">حفظ التغييرات</button>
            </div>
        </div>
    </div>
</div>

<script>
// تنسيق الأرقام بفواصل الآلاف
function formatNumber(num) {
    if (!num || num === 0) return '0';
    return parseFloat(num).toLocaleString('en-US', {
        minimumFractionDigits: 0,
        maximumFractionDigits: 2
    });
}

// تنسيق العملة الموحد
function formatCurrency(amount) {
    if (!amount || amount === 0) return '0 د.ع';
    
    const numAmount = parseFloat(amount);
    if (isNaN(numAmount)) return '0 د.ع';
    
    // تنسيق الرقم بفواصل الآلاف
    if (numAmount == Math.floor(numAmount)) {
        // للأرقام الصحيحة: 27,500 د.ع
        return numAmount.toLocaleString('en-US', {
            minimumFractionDigits: 0,
            maximumFractionDigits: 0
        }) + ' د.ع';
    } else {
        // للأرقام العشرية: 27,500.50 د.ع
        return numAmount.toLocaleString('en-US', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        }) + ' د.ع';
    }
}

// تحويل النص إلى رقم (إزالة الفواصل)
function parseFormattedNumber(str) {
    if (!str) return 0;
    return parseFloat(str.replace(/[,\s]/g, '').replace(' د.ع', '')) || 0;
}

// تطبيق التنسيق على الحقول
function applyFormatting() {
    document.querySelectorAll('.formatted-number').forEach(input => {
        input.addEventListener('input', function() {
            const cursorPosition = this.selectionStart;
            const value = parseFormattedNumber(this.value);
            this.value = formatNumber(value);
            
            // الحفاظ على موضع المؤشر
            const newPosition = Math.min(cursorPosition, this.value.length);
            this.setSelectionRange(newPosition, newPosition);
        });
        
        input.addEventListener('blur', function() {
            const value = parseFormattedNumber(this.value);
            this.value = formatNumber(value);
        });
    });
}

// حساب المجموع الفرعي
function calculateSubtotal() {
    const quantity = parseInt(document.getElementById('quantity').value) || 0;
    const unitPrice = parseFormattedNumber(document.getElementById('unit_price').value);
    const total = quantity * unitPrice;
    document.getElementById('total_price').value = formatNumber(total);
}

// حساب المجموع الفرعي للتحرير
function calculateEditSubtotal() {
    const quantity = parseInt(document.getElementById('edit_quantity').value) || 0;
    const unitPrice = parseFormattedNumber(document.getElementById('edit_unit_price').value);
    const total = quantity * unitPrice;
    document.getElementById('edit_total_price').value = formatNumber(total);
}

// عرض رسالة
function showMessage(message, type = 'success') {
    // إزالة الرسائل السابقة
    document.querySelectorAll('.alert').forEach(alert => alert.remove());
    
    const alertDiv = document.createElement('div');
    alertDiv.className = `alert alert-${type === 'success' ? 'success' : 'danger'} fade-in`;
    alertDiv.innerHTML = `
        <i class="bi bi-${type === 'success' ? 'check-circle' : 'exclamation-triangle'} me-2"></i>
        ${message}
        <button type="button" class="btn-close" onclick="this.parentElement.remove()"></button>
    `;
    
    document.querySelector('.container-fluid').insertBefore(alertDiv, document.querySelector('.container-fluid').firstChild);
    
    // إزالة الرسالة تلقائياً بعد 5 ثوانِ
    setTimeout(() => {
        if (alertDiv.parentElement) {
            alertDiv.remove();
        }
    }, 5000);
}

// عرض/إخفاء شاشة التحميل
function showLoading(show = true) {
    document.getElementById('loading').style.display = show ? 'block' : 'none';
}

// تحديث معلومات القائمة
function updateListInfo() {
    const name = document.getElementById('list_name').value.trim();
    const description = document.getElementById('list_description').value.trim();
    
    if (!name) {
        showMessage('يرجى إدخال اسم العميل ورقم الكشف', 'error');
        return;
    }
    
    showLoading();
    
    const formData = new FormData();
    formData.append('ajax', '1');
    formData.append('action', 'update_list_info');
    formData.append('name', name);
    formData.append('description', description);
    
    fetch('list_items_new.php?id=<?php echo $list_id; ?>', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        showLoading(false);
        if (data.success) {
            showMessage(data.message);
        } else {
            showMessage(data.message, 'error');
        }
    })
    .catch(error => {
        showLoading(false);
        showMessage('حدث خطأ في الاتصال', 'error');
    });
}

// إضافة عنصر جديد
function addItem() {
    const productName = document.getElementById('product_name').value.trim();
    const quantity = parseInt(document.getElementById('quantity').value) || 0;
    const unitPrice = parseFormattedNumber(document.getElementById('unit_price').value);
    
    if (!productName || quantity <= 0 || unitPrice <= 0) {
        showMessage('يرجى ملء جميع الحقول بقيم صحيحة', 'error');
        return;
    }
    
    showLoading();
    
    const formData = new FormData();
    formData.append('ajax', '1');
    formData.append('action', 'add_item');
    formData.append('product_name', productName);
    formData.append('quantity', quantity);
    formData.append('unit_price', unitPrice);
    
    fetch('list_items_new.php?id=<?php echo $list_id; ?>', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        showLoading(false);
        if (data.success) {
            showMessage(data.message);
            addItemToTable(data.item);
            updateTotalDisplay(data.new_total);
            clearForm();
            hideEmptyMessage();
        } else {
            showMessage(data.message, 'error');
        }
    })
    .catch(error => {
        showLoading(false);
        showMessage('حدث خطأ في الاتصال', 'error');
    });
}

// إضافة عنصر للجدول ديناميكياً
function addItemToTable(item) {
    const tbody = document.getElementById('items_table_body');
    const row = document.createElement('tr');
    row.id = `item_${item.id}`;
    row.className = 'fade-in';
    row.innerHTML = `
        <td>${item.product_name}</td>
        <td class="number">${item.quantity}</td>
        <td class="price">${formatCurrency(item.unit_price)}</td>
        <td class="price">${formatCurrency(item.total_price)}</td>
        <td>
            <button type="button" class="btn btn-sm btn-outline-primary me-1" 
                    onclick="editItem(${item.id}, '${item.product_name}', ${item.quantity}, ${item.unit_price})">
                <i class="bi bi-pencil"></i>
            </button>
            <button type="button" class="btn btn-sm btn-outline-danger" 
                    onclick="deleteItem(${item.id})">
                <i class="bi bi-trash"></i>
            </button>
        </td>
    `;
    tbody.insertBefore(row, tbody.firstChild);
}

// تحرير عنصر
function editItem(id, name, quantity, unitPrice) {
    document.getElementById('edit_item_id').value = id;
    document.getElementById('edit_product_name').value = name;
    document.getElementById('edit_quantity').value = quantity;
    document.getElementById('edit_unit_price').value = formatNumber(unitPrice);
    calculateEditSubtotal();
    
    const modal = new bootstrap.Modal(document.getElementById('editModal'));
    modal.show();
}

// حفظ تحرير العنصر
function saveEditItem() {
    const itemId = document.getElementById('edit_item_id').value;
    const productName = document.getElementById('edit_product_name').value.trim();
    const quantity = parseInt(document.getElementById('edit_quantity').value) || 0;
    const unitPrice = parseFormattedNumber(document.getElementById('edit_unit_price').value);
    
    if (!productName || quantity <= 0 || unitPrice <= 0) {
        showMessage('يرجى ملء جميع الحقول بقيم صحيحة', 'error');
        return;
    }
    
    showLoading();
    
    const formData = new FormData();
    formData.append('ajax', '1');
    formData.append('action', 'edit_item');
    formData.append('item_id', itemId);
    formData.append('product_name', productName);
    formData.append('quantity', quantity);
    formData.append('unit_price', unitPrice);
    
    fetch('list_items_new.php?id=<?php echo $list_id; ?>', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        showLoading(false);
        if (data.success) {
            showMessage(data.message);
            updateItemInTable(data.item);
            updateTotalDisplay(data.new_total);
            
            const modal = bootstrap.Modal.getInstance(document.getElementById('editModal'));
            modal.hide();
        } else {
            showMessage(data.message, 'error');
        }
    })
    .catch(error => {
        showLoading(false);
        showMessage('حدث خطأ في الاتصال', 'error');
    });
}

// تحديث عنصر في الجدول
function updateItemInTable(item) {
    const row = document.getElementById(`item_${item.id}`);
    if (row) {
        row.innerHTML = `
            <td>${item.product_name}</td>
            <td class="number">${item.quantity}</td>
            <td class="price">${formatCurrency(item.unit_price)}</td>
            <td class="price">${formatCurrency(item.total_price)}</td>
            <td>
                <button type="button" class="btn btn-sm btn-outline-primary me-1" 
                        onclick="editItem(${item.id}, '${item.product_name}', ${item.quantity}, ${item.unit_price})">
                    <i class="bi bi-pencil"></i>
                </button>
                <button type="button" class="btn btn-sm btn-outline-danger" 
                        onclick="deleteItem(${item.id})">
                    <i class="bi bi-trash"></i>
                </button>
            </td>
        `;
    }
}

// حذف عنصر
function deleteItem(id) {
    if (!confirm('هل أنت متأكد من حذف هذا العنصر؟')) {
        return;
    }
    
    showLoading();
    
    const formData = new FormData();
    formData.append('ajax', '1');
    formData.append('action', 'delete_item');
    formData.append('item_id', id);
    
    fetch('list_items_new.php?id=<?php echo $list_id; ?>', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        showLoading(false);
        if (data.success) {
            showMessage(data.message);
            removeItemFromTable(id);
            updateTotalDisplay(data.new_total);
            checkIfEmpty();
        } else {
            showMessage(data.message, 'error');
        }
    })
    .catch(error => {
        showLoading(false);
        showMessage('حدث خطأ في الاتصال', 'error');
    });
}

// إزالة عنصر من الجدول
function removeItemFromTable(id) {
    const row = document.getElementById(`item_${id}`);
    if (row) {
        row.style.transition = 'all 0.5s ease';
        row.style.opacity = '0';
        row.style.transform = 'translateX(100%)';
        setTimeout(() => {
            row.remove();
        }, 500);
    }
}

// تحديث عرض المجموع الإجمالي
function updateTotalDisplay(newTotal) {
    document.getElementById('grand_total').textContent = formatCurrency(newTotal);
    
    // تحديث عدد العناصر
    const itemsCount = document.querySelectorAll('#items_table_body tr').length;
    document.getElementById('items_count').textContent = itemsCount;
}

// مسح النموذج
function clearForm() {
    document.getElementById('product_name').value = '';
    document.getElementById('quantity').value = '1';
    document.getElementById('unit_price').value = '';
    document.getElementById('total_price').value = '';
    document.getElementById('suggestions').innerHTML = '';
    document.getElementById('product_name').focus();
}

// إخفاء رسالة القائمة الفارغة
function hideEmptyMessage() {
    const emptyMessage = document.getElementById('empty_message');
    if (emptyMessage) {
        emptyMessage.remove();
    }
}

// فحص إذا كانت القائمة فارغة
function checkIfEmpty() {
    const tbody = document.getElementById('items_table_body');
    if (tbody.children.length === 0) {
        tbody.parentElement.parentElement.innerHTML = `
            <div class="text-center py-5" id="empty_message">
                <i class="bi bi-inbox display-1 text-muted"></i>
                <h5 class="text-muted mt-3">لا توجد عناصر في القائمة</h5>
                <p class="text-muted">ابدأ بإضافة المنتجات باستخدام النموذج أعلاه</p>
            </div>
        `;
    }
}

// البحث عن المنتجات
let searchTimeout;
function searchProducts(query) {
    clearTimeout(searchTimeout);
    
    if (query.length < 2) {
        document.getElementById('suggestions').innerHTML = '';
        return;
    }
    
    searchTimeout = setTimeout(() => {
        const formData = new FormData();
        formData.append('ajax', '1');
        formData.append('action', 'search_products');
        formData.append('search', query);
        
        fetch('list_items_new.php?id=<?php echo $list_id; ?>', {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            displaySuggestions(data.products || []);
        })
        .catch(error => {
            console.error('خطأ في البحث:', error);
        });
    }, 300);
}

// عرض اقتراحات البحث
function displaySuggestions(products) {
    const suggestionsDiv = document.getElementById('suggestions');
    
    if (products.length === 0) {
        suggestionsDiv.innerHTML = '';
        return;
    }
    
    let html = '';
    products.forEach(product => {
        html += `
            <div class="suggestion-item" onclick="selectProduct('${product.name}', ${product.warehouse_selling_price})">
                <div class="fw-bold">${product.name}</div>
                <div class="suggestion-price">${formatCurrency(product.warehouse_selling_price)}</div>
            </div>
        `;
    });
    
    suggestionsDiv.innerHTML = html;
}

// اختيار منتج من الاقتراحات
function selectProduct(name, price) {
    document.getElementById('product_name').value = name;
    document.getElementById('unit_price').value = formatNumber(price);
    document.getElementById('suggestions').innerHTML = '';
    calculateSubtotal();
    document.getElementById('quantity').focus();
}

// إعداد الأحداث عند تحميل الصفحة
document.addEventListener('DOMContentLoaded', function() {
    // تطبيق التنسيق على الحقول
    applyFormatting();
    
    // إعداد نموذج الإضافة
    document.getElementById('addItemForm').addEventListener('submit', function(e) {
        e.preventDefault();
        addItem();
    });
    
    // إعداد نموذج التحرير
    document.getElementById('editItemForm').addEventListener('submit', function(e) {
        e.preventDefault();
        saveEditItem();
    });
    
    // إعداد حساب المجموع الفرعي
    document.getElementById('quantity').addEventListener('input', calculateSubtotal);
    document.getElementById('unit_price').addEventListener('input', calculateSubtotal);
    
    // إعداد حساب المجموع الفرعي للتحرير
    document.getElementById('edit_quantity').addEventListener('input', calculateEditSubtotal);
    document.getElementById('edit_unit_price').addEventListener('input', calculateEditSubtotal);
    
    // إعداد البحث
    document.getElementById('product_name').addEventListener('input', function() {
        searchProducts(this.value);
    });
    
    // إخفاء الاقتراحات عند النقر خارجها
    document.addEventListener('click', function(e) {
        if (!e.target.closest('.position-relative')) {
            document.getElementById('suggestions').innerHTML = '';
        }
    });
    
    // تطبيق التنسيق على الأرقام الموجودة
    document.querySelectorAll('.formatted-number').forEach(element => {
        if (element.textContent && element.textContent !== '0 د.ع') {
            // تنسيق النصوص الموجودة
        }
    });
});
</script>

<?php include 'includes/footer.php'; ?>