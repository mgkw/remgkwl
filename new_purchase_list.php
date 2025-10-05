<?php
require_once 'includes/functions.php';
require_once 'config/database.php';

// منع الكاش نهائياً لحل مشكلة iPhone - إصدار قوي
header('Cache-Control: no-cache, no-store, must-revalidate, max-age=0, private');
header('Pragma: no-cache');
header('Expires: Thu, 01 Jan 1970 00:00:00 GMT');
header('Last-Modified: ' . gmdate('D, d M Y H:i:s') . ' GMT');
header('X-Cache-Control: no-cache');
header('Vary: *');
header('ETag: "' . md5(time()) . '"');
header('X-Accel-Expires: 0');

// تحسين الأداء للأجهزة المحمولة
if (isset($_SERVER['HTTP_USER_AGENT']) && 
    preg_match('/iPhone|iPad|iPod|Android/i', $_SERVER['HTTP_USER_AGENT'])) {
    ini_set('memory_limit', '512M');
    set_time_limit(60);
}

// التحقق من تسجيل الدخول
if (!isLoggedIn()) {
    redirect('login.php');
}

$pageTitle = 'قائمة شراء جديدة';
// تم تحديث العنوان إلى إدارة كشوفات

// جلب المنتجات من قاعدة البيانات للتحميل في الخلفية
$products_available = [];
$product_count = 0;
try {
    $pdo = getDBConnection();
    $current_user_id = $_SESSION['user_id'];
    
    // جلب المنتجات بنفس منطق صفحة المنتجات
    // جلب المنتجات المخصصة
    $sql_specialized = "SELECT 
                p.*,
                u.full_name as created_by_name,
                CAST(pwp.specific_purchase_price AS DECIMAL(10,2)) as warehouse_purchase_price,
                CAST(pwp.specific_purchase_price * 1.2 AS DECIMAL(10,2)) as warehouse_selling_price,
                'مخصص للمخزن' as product_type
            FROM products p 
            LEFT JOIN users u ON p.created_by = u.id
            JOIN product_warehouse_prices pwp ON p.id = pwp.product_id
            JOIN warehouses w ON pwp.warehouse_id = w.id
            WHERE w.user_id = ?
            ORDER BY p.created_at DESC";
    
    $stmt = $pdo->prepare($sql_specialized);
    $stmt->execute([$current_user_id]);
    $specialized_products = $stmt->fetchAll();
    
    // جلب المنتجات غير المخصصة
    $sql_unspecialized = "SELECT 
                p.*,
                u.full_name as created_by_name,
                CAST(p.purchase_price AS DECIMAL(10,2)) as warehouse_purchase_price,
                CAST(p.selling_price AS DECIMAL(10,2)) as warehouse_selling_price,
                'غير مخصص' as product_type
            FROM products p 
            LEFT JOIN users u ON p.created_by = u.id
            WHERE p.is_unspecialized = true
            ORDER BY p.created_at DESC";
    
    $stmt = $pdo->prepare($sql_unspecialized);
    $stmt->execute();
    $unspecialized_products = $stmt->fetchAll();
    
    // جلب المنتجات التي تم إنشاؤها من داخل المخزن
    $sql_warehouse_created = "SELECT 
                p.*,
                u.full_name as created_by_name,
                CAST(p.purchase_price AS DECIMAL(10,2)) as warehouse_purchase_price,
                CAST(p.selling_price AS DECIMAL(10,2)) as warehouse_selling_price,
                'مخزن' as product_type
            FROM products p 
            LEFT JOIN users u ON p.created_by = u.id
            WHERE p.is_warehouse_created = true AND p.created_by = ?
            ORDER BY p.created_at DESC";
    
    $stmt = $pdo->prepare($sql_warehouse_created);
    $stmt->execute([$current_user_id]);
    $warehouse_products = $stmt->fetchAll();
    
    // دمج النتائج
    $products_available = array_merge($specialized_products, $unspecialized_products, $warehouse_products);
    $product_count = count($products_available);
    
    // تحديد ما إذا كنا سنحمل البيانات مباشرة أم في الخلفية
    $load_in_background = $product_count > 100; // إذا كان أكثر من 100 منتج، حمل في الخلفية
    
    // البيانات محملة بالفعل أعلاه
    
} catch (PDOException $e) {
    error_log('خطأ في تحميل معلومات المنتجات: ' . $e->getMessage());
    $products_available = [];
    $product_count = 0;
    $load_in_background = true; // التحميل في الخلفية في حالة الخطأ
}

// معالجة حفظ قائمة الشراء
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // قراءة البيانات المرسلة
    $input = json_decode(file_get_contents('php://input'), true);
    
    if ($input && isset($input['action']) && $input['action'] == 'save_purchase_list' && isset($input['data'])) {
        try {
            $pdo = getDBConnection();
            $data = $input['data'];
            
            // إضافة رسائل تصحيح
            error_log('بيانات القائمة المستلمة: ' . json_encode($data));
            
            // التحقق من وجود الحقول المطلوبة وإضافتها إذا لم تكن موجودة
            try {
                // إضافة حقول لجدول lists
                $pdo->exec("ALTER TABLE lists ADD COLUMN IF NOT EXISTS client_name VARCHAR(200)");
                $pdo->exec("ALTER TABLE lists ADD COLUMN IF NOT EXISTS net_amount VARCHAR(50)");
                $pdo->exec("ALTER TABLE lists ADD COLUMN IF NOT EXISTS profit_amount VARCHAR(50)");
                $pdo->exec("ALTER TABLE lists ADD COLUMN IF NOT EXISTS purchase_date VARCHAR(50)");
                
                // إضافة حقول لجدول list_items
                $pdo->exec("ALTER TABLE list_items ADD COLUMN IF NOT EXISTS product_name VARCHAR(200)");
                $pdo->exec("ALTER TABLE list_items ADD COLUMN IF NOT EXISTS quantity INTEGER DEFAULT 1");
                $pdo->exec("ALTER TABLE list_items ADD COLUMN IF NOT EXISTS unit_price DECIMAL(10,2) DEFAULT 0");
                $pdo->exec("ALTER TABLE list_items ADD COLUMN IF NOT EXISTS total_price DECIMAL(10,2) DEFAULT 0");
                
                // إصلاح تسلسل ID إذا كان هناك مشكلة
                $pdo->exec("SELECT setval('lists_id_seq', (SELECT MAX(id) FROM lists))");
            } catch (Exception $e) {
                // تجاهل الأخطاء إذا كانت الحقول موجودة بالفعل
                error_log('تحذير: ' . $e->getMessage());
            }
            
            // استخدام رقم القائمة المرسل من الواجهة الأمامية
            $list_number = $data['list_number'];
            $original_number = intval($list_number);
            $attempts = 0;
            $max_attempts = 10; // حد أقصى 10 محاولات
            
            // البحث عن رقم متاح
            do {
                // التحقق من عدم وجود رقم مكرر
                $check_sql = "SELECT COUNT(*) FROM lists WHERE name = ?";
                $check_stmt = $pdo->prepare($check_sql);
                $check_stmt->execute([$list_number]);
                $exists = $check_stmt->fetchColumn() > 0;
                
                if ($exists) {
                    $attempts++;
                    $list_number = $original_number . '-' . $attempts;
                }
            } while ($exists && $attempts < $max_attempts);
            
            // إذا لم نجد رقماً متاحاً بعد 10 محاولات، أضف timestamp
            if ($exists) {
                $list_number = $original_number . '-' . time();
            }
            
            // معالجة اسم العميل
            $client_name = $data['client_name'];
            if (empty($client_name) || $client_name === 'غير محدد' || $client_name === 'غير محدد') {
                $client_name = 'خارجية';
            }
            
            // إدراج قائمة الشراء في جدول lists مع البيانات الإضافية
            $sql = "INSERT INTO lists (name, description, total_amount, status, created_by, client_name, net_amount, profit_amount, purchase_date) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                $list_number,
                'قائمة شراء - ' . $client_name . ' | المبلغ: ' . $data['net_amount'] . ' | التاريخ: ' . $data['current_date'],
                floatval(str_replace(['د.ع', ','], '', $data['total_amount'])),
                'completed',
                $_SESSION['user_id'],
                $client_name,
                $data['net_amount'],
                $data['profit'],
                $data['current_date']
            ]);
            
            $list_id = $pdo->lastInsertId();
            
            // التحقق من صحة ID
            if (!$list_id || $list_id <= 0) {
                throw new Exception('فشل في الحصول على ID للقائمة الجديدة');
            }
            
            // إدراج عناصر القائمة في جدول list_items
            if (isset($data['items']) && is_array($data['items']) && count($data['items']) > 0) {
                foreach ($data['items'] as $item) {
                    // التحقق من صحة البيانات قبل الإدراج
                    if (!empty($item['product_name']) && 
                        $item['quantity'] > 0 && 
                        $item['price'] > 0) {
                        $sql = "INSERT INTO list_items (list_id, product_name, quantity, unit_price, total_price) VALUES (?, ?, ?, ?, ?)";
                        $stmt = $pdo->prepare($sql);
                        $stmt->execute([
                            $list_id,
                            $item['product_name'],
                            $item['quantity'],
                            $item['price'],
                            $item['total']
                        ]);
                    }
                }
            } else {
                // إذا لم تكن هناك عناصر صالحة، احذف القائمة
                $sql = "DELETE FROM lists WHERE id = ?";
                $stmt = $pdo->prepare($sql);
                $stmt->execute([$list_id]);
                
                header('Content-Type: application/json');
                echo json_encode([
                    'success' => false,
                    'message' => 'لا يمكن حفظ قائمة فارغة! يرجى إضافة منتجات صالحة.'
                ]);
                exit();
            }
            
            // إرجاع استجابة نجاح
            header('Content-Type: application/json');
            echo json_encode([
                'success' => true,
                'message' => 'تم حفظ القائمة بنجاح',
                'list_id' => $list_id
            ]);
            exit();
            
        } catch (Exception $e) {
            error_log('خطأ في حفظ القائمة: ' . $e->getMessage());
            
            // معالجة خاصة لخطأ التكرار
            if (strpos($e->getMessage(), 'duplicate key') !== false || strpos($e->getMessage(), 'Unique violation') !== false) {
                header('Content-Type: application/json');
                echo json_encode([
                    'success' => false,
                    'message' => 'رقم القائمة موجود مسبقاً، يرجى المحاولة مرة أخرى'
                ]);
                exit();
            }
            
            header('Content-Type: application/json');
            echo json_encode([
                'success' => false,
                'message' => 'خطأ في حفظ القائمة: ' . $e->getMessage()
            ]);
            exit();
        }
    } else {
        // إذا لم تكن البيانات صحيحة
        header('Content-Type: application/json');
        echo json_encode([
            'success' => false,
            'message' => 'بيانات غير صحيحة'
        ]);
        exit();
    }
}

include 'includes/header.php';
?>

<!-- Meta tags إضافية لمنع الكاش على الأيفون -->
<meta http-equiv="Cache-Control" content="no-cache, no-store, must-revalidate">
<meta http-equiv="Pragma" content="no-cache">
<meta http-equiv="Expires" content="0">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="default">

<div class="container-fluid">
    <!-- رأس الصفحة -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="page-header">
                <div class="d-flex align-items-center">
                    <div class="page-icon-wrapper me-3">
                        <i class="bi bi-cart-plus"></i>
                    </div>
                    <div>
                        <h1 class="page-title">قائمة شراء جديدة</h1>
                        <p class="page-description">إنشاء وإدارة قائمة شراء جديدة</p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- حقول القائمة الجديدة -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="card">
                <div class="card-body">
                    <div class="row">
                        <!-- حقل رقم القائمة -->
                        <div class="col-md-6">
                            <div class="form-group mb-3">
                                <label for="listNumber" class="form-label fw-bold">
                                    <i class="bi bi-hash me-2"></i>رقم القائمة
                                </label>
                                <input type="text" 
                                       class="form-control form-control-lg" 
                                       id="listNumber" 
                                       placeholder="رقم القائمة"
                                       readonly>
                                <div class="form-text"></div>
                            </div>
                        </div>
                        
                        <!-- حقل وصف المبالغ والقيم -->
                        <div class="col-md-6">
                            <div class="form-group mb-3">
                                <label class="form-label fw-bold">
                                    <i class="bi bi-file-text me-2"></i>وصف المبالغ والقيم
                                </label>
                                <div class="receipt-summary-display">
                                    <div class="summary-horizontal-layout">
                                        <div class="summary-section">
                                            <span class="label">اسم العميل:</span>
                                            <span class="value" id="clientNameDisplay">غير محدد</span>
                                        </div>
                                        <div class="summary-divider">|</div>
                                        <div class="summary-section">
                                            <span class="label">المبلغ:</span>
                                            <span class="value" id="netAmountDisplay">0 د.ع</span>
                                        </div>
                                        <div class="summary-divider">|</div>
                                        <div class="summary-section">
                                            <span class="label">التاريخ:</span>
                                            <span class="value" id="currentDateDisplay">-</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- التقسيم الرئيسي - نصفين -->
    <div class="row g-4">
        <!-- القسم الأول - اليمين -->
        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-header">
                    <h5 class="mb-0">
                        <i class="bi bi-list-check me-2"></i>قائمة الشراء
                    </h5>
                </div>
                <div class="card-body purchase-list-container">
                    <!-- منطقة الرسائل -->
                    <div id="purchaseListMessages" class="mb-3">
                        <!-- الرسائل ستظهر هنا -->
                    </div>
                    
                    <!-- حقول إدخال المنتج -->
                    <div class="product-input-section mb-4">
                        <div class="row g-3">
                        <div class="col-md-4">
                            <label for="productName" class="form-label fw-bold small">
                                <i class="bi bi-box-seam me-1"></i>اسم المنتج
                            </label>
                                <input type="text" 
                                       class="form-control form-control-sm" 
                                       id="productName" 
                                       placeholder="أدخل اسم المنتج"
                                       autocomplete="off"
                                       list="productSuggestions">
                                <datalist id="productSuggestions">
                                    <!-- الاقتراحات ستظهر هنا تلقائياً -->
                                </datalist>
                                <input type="hidden" id="selectedProductId" value="">
                        </div>
                        <div class="col-md-2">
                            <label for="productQuantity" class="form-label fw-bold small">
                                <i class="bi bi-hash me-1"></i>الكمية
                            </label>
                                <input type="number" 
                                       class="form-control form-control-sm" 
                                       id="productQuantity" 
                                       placeholder="1"
                                       min="1"
                                       step="1"
                                       value="1"
                                       required>
                        </div>
                        <div class="col-md-3">
                            <label for="productPrice" class="form-label fw-bold small">
                                <i class="bi bi-currency-exchange me-1"></i>السعر
                            </label>
                            <input type="number" 
                                   class="form-control form-control-sm" 
                                   id="productPrice" 
                                   placeholder="سيتم تحديد السعر تلقائياً"
                                   min="0"
                                   step="0.01"
                                   readonly
                                   style="font-weight: 600; background-color: var(--bg-secondary); border-color: var(--border-light); color: var(--text-dark);">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small">&nbsp;</label>
                            <button type="button" 
                                    class="btn btn-primary btn-sm w-100" 
                                    id="addProductBtn"
                                    onclick="addProduct()">
                                <i class="bi bi-plus-circle me-1"></i>إضافة
                            </button>
                        </div>
        </div>
    </div>

    <!-- آخر المنتجات المضافة -->
                    <div class="recent-products-section mb-2">
                        <div class="card" style="max-width: 300px; margin: 0 auto;">
                            <div class="card-header bg-light" style="padding: 0.3rem 0.5rem;">
                                <h6 class="mb-0 fw-bold text-dark" style="font-size: 0.7rem;">
                                    <i class="bi bi-clock-history me-1" style="font-size: 0.6rem;"></i>آخر المنتجات المضافة
                                </h6>
                            </div>
                            <div class="card-body" style="padding: 0.3rem;">
                                <div id="recentProductsList" class="text-muted">
                                    <div class="text-center py-1">
                                        <i class="bi bi-inbox d-block mb-1" style="font-size: 0.8rem;"></i>
                                        <small style="font-size: 0.5rem;">لم يتم إضافة منتجات بعد</small>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

    <!-- قائمة المنتجات -->
                    <div class="products-list-section">
                        <div class="table-responsive products-table-container">
                        <table class="table table-hover" id="productsTable">
                            <thead class="table-primary">
                                <tr>
                                        <th class="text-center">#</th>
                                    <th>اسم المنتج</th>
                                        <th class="text-center">الكمية</th>
                                        <th class="text-center">السعر</th>
                                        <th class="text-center">الإجمالي</th>
                                        <th class="text-center">الإجراءات</th>
                                </tr>
                            </thead>
                                <tbody id="productsTableBody">
                                    <!-- المنتجات ستظهر هنا تلقائياً -->
                            </tbody>
                        </table>
                        </div>
                    </div>
                    
                    <!-- ملخص المجموع -->
                    <div class="total-summary-section mt-4">
                        <div class="row">
                        <div class="col-md-6">
                                <div class="summary-card">
                                    <div class="summary-item">
                                        <span class="summary-label">عدد المنتجات:</span>
                                        <span class="summary-value" id="totalItems">0</span>
                                    </div>
                                    </div>
                                </div>
                            <div class="col-md-6">
                                <div class="summary-card">
                                    <div class="summary-item">
                                        <span class="summary-label">المجموع الكلي:</span>
                                        <span class="summary-value total-amount" id="totalAmount">0 د.ع</span>
                            </div>
                        </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- القسم الثاني - اليسار -->
        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-header">
                    <h5 class="mb-0">
                        <i class="bi bi-file-earmark-text me-2"></i>إدارة كشوفات
                    </h5>
                </div>
                <div class="card-body receipts-management-section">
                    <!-- حقل البحث عن رقم الكشف -->
                    <div class="search-section mb-4">
                        <form id="receiptSearchForm" class="search-form">
                            <div class="input-group">
                                <span class="input-group-text">
                                    <i class="bi bi-search"></i>
                                </span>
                                <input type="text" 
                                       class="form-control" 
                                       id="receiptNumberSearch" 
                                       placeholder="أدخل رقم الكشف للبدء - مثال: 12504"
                                       autocomplete="off">
                                <button class="btn btn-primary" type="submit">
                                    <i class="bi bi-search me-1"></i>بحث
                                </button>
                            </div>
                        </form>
                    </div>
                    
                    <!-- نتائج البحث -->
                    <div id="searchResults" class="search-results">
                        <div class="text-center text-muted py-4">
                            <i class="bi bi-file-earmark-text display-4 mb-3"></i>
                            <h6>إدارة كشوفات</h6>
                            <p>ابحث عن رقم الكشف لعرض التفاصيل</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- ملخص المجموع أسفل القسمين -->
        <div class="row mt-3">
            <div class="col-4">
                <div class="card border-secondary summary-card">
                    <div class="card-body text-center py-1">
                        <div class="fw-bold text-light" style="font-size: 0.75rem;">
                            <i class="bi bi-box-seam me-1"></i>عدد المنتجات:
                        </div>
                        <div class="h6 mb-0 text-light" id="totalItemsDisplay">0</div>
                    </div>
                </div>
            </div>
            <div class="col-4">
                <div class="card border-secondary summary-card">
                    <div class="card-body text-center py-1">
                        <div class="fw-bold text-light" style="font-size: 0.75rem;">
                            <i class="bi bi-currency-dollar me-1"></i>المجموع الكلي:
                        </div>
                        <div class="h6 mb-0 text-light" id="totalAmountDisplay">0 د.ع</div>
                    </div>
                </div>
            </div>
            <div class="col-4">
                <div class="card border-secondary summary-card">
                    <div class="card-body text-center py-1">
                        <div class="fw-bold text-light" style="font-size: 0.75rem;">
                            <i class="bi bi-graph-up me-1"></i>الأرباح:
                        </div>
                        <div class="h6 mb-0 text-light" id="profitDisplay">0 د.ع</div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- زر الحفظ -->
        <div class="row mt-4">
            <div class="col-12 text-center">
                <button type="button" class="btn btn-success btn-lg" id="savePurchaseListBtn" onclick="savePurchaseList()">
                    <i class="bi bi-floppy me-2"></i>حفظ القائمة
                </button>
            </div>
        </div>
    </div>
</div>

<style>
/* استخدام نفس ألوان وتنسيق الموقع الحالي */
.page-header {
    background: linear-gradient(135deg, var(--primary-blue) 0%, var(--dark-blue) 100%);
    border-radius: 16px;
    padding: 2rem;
    color: var(--soft-white);
    box-shadow: var(--shadow);
    margin-bottom: 2rem;
    border: 1px solid var(--border-light);
}

.page-icon-wrapper {
    width: 60px;
    height: 60px;
    background: linear-gradient(135deg, var(--primary-blue) 0%, var(--dark-blue) 100%);
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.5rem;
    color: var(--soft-white);
    box-shadow: var(--shadow-sm);
}

.page-title {
    font-size: 2rem;
    font-weight: 700;
    margin: 0;
    color: var(--soft-white);
    font-family: 'Cairo', 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif !important;
}

.page-description {
    font-size: 1.1rem;
    opacity: 0.9;
    margin: 0.5rem 0 0 0;
    color: var(--soft-white);
    font-family: 'Cairo', 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif !important;
}

/* تصميم الكروت بنفس ألوان الموقع */
.card {
    border: 1px solid var(--border-light);
    border-radius: 16px;
    background-color: var(--bg-card);
    box-shadow: var(--shadow-sm);
    transition: all 0.3s ease;
    overflow: hidden;
    margin-bottom: 1.5rem;
}

.card:hover {
    transform: translateY(-4px);
    box-shadow: var(--shadow);
    border-color: var(--border-primary);
}

.card-header {
    background: linear-gradient(135deg, var(--primary-blue) 0%, var(--dark-blue) 100%);
    color: var(--soft-white);
    border-radius: 16px 16px 0 0;
    padding: 1.25rem 1.5rem;
    border: none;
    font-weight: 600;
    font-family: 'Cairo', 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif !important;
}

.card-header h5 {
    margin: 0;
    font-weight: 600;
    font-size: 1.1rem;
    color: var(--soft-white);
    font-family: 'Cairo', 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif !important;
}

/* تحسين تنسيق الحقول الصغيرة */
.product-input-section .form-control-sm {
    padding: 0.375rem 0.5rem;
    font-size: 0.875rem;
    border-radius: 6px;
    min-height: 32px;
}

.product-input-section .form-label.small {
    font-size: 0.875rem;
    margin-bottom: 0.25rem;
}

.product-input-section .row {
    align-items: end;
}

.product-input-section .d-flex.gap-1 {
    gap: 0.25rem !important;
}

/* توسيط النص في حقل الكمية */
#productQuantity {
    text-align: center;
}

/* تنسيق ملخص المجموع */
.card.border-success {
    border-width: 2px !important;
    box-shadow: 0 2px 8px rgba(40, 167, 69, 0.15);
}

.card.border-success .card-body {
    background: linear-gradient(135deg, #f8fff9 0%, #e8f5e8 100%);
}

.card.border-primary {
    border-width: 2px !important;
    box-shadow: 0 2px 8px rgba(13, 110, 253, 0.15);
}

.card.border-primary .card-body {
    background: linear-gradient(135deg, #f0f8ff 0%, #e3f2fd 100%);
}

.card.border-warning {
    border-width: 2px !important;
    box-shadow: 0 2px 8px rgba(255, 193, 7, 0.15);
}

.card.border-warning .card-body {
    background: linear-gradient(135deg, #fffbf0 0%, #fff3cd 100%);
}

#totalItemsDisplay, #totalAmountDisplay, #profitDisplay {
    font-weight: 700;
    text-shadow: 0 1px 2px rgba(0,0,0,0.1);
}

/* تنسيق الكاردات المصغرة */
.summary-card {
    border-width: 1px !important;
    box-shadow: 0 1px 4px rgba(0,0,0,0.1) !important;
    transition: all 0.3s ease;
    background-color: var(--bg-card) !important;
    border-color: var(--border-light) !important;
}

.summary-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 8px rgba(0,0,0,0.15) !important;
    border-color: var(--primary-blue) !important;
}

.summary-card .card-body {
    padding: 0.5rem !important;
    min-height: 60px;
    display: flex;
    flex-direction: column;
    justify-content: center;
}

.product-input-section .btn-sm {
    padding: 0.375rem 0.5rem;
    font-size: 0.75rem;
    border-radius: 6px;
    min-height: 32px;
}

/* تصميم قسم آخر المنتجات المضافة */
.recent-products-section .card {
    border: 1px solid #e9ecef;
    border-radius: 12px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
}

.recent-products-section .card-header {
    background: linear-gradient(135deg, var(--bg-card) 0%, var(--bg-hover) 100%);
    border-bottom: 1px solid var(--border-light);
    border-radius: 12px 12px 0 0;
}

.recent-products-section .border-bottom {
    border-color: #f1f3f4 !important;
}

.recent-products-section .border-bottom:last-child {
    border-bottom: none !important;
}

.recent-products-section .card {
    max-width: 300px !important;
    margin: 0 auto !important;
    border-radius: 8px !important;
}

.recent-products-section .card-body {
    padding: 0.3rem !important;
}

.recent-products-section .card-header {
    padding: 0.3rem 0.5rem !important;
    border-radius: 8px 8px 0 0 !important;
}

.recent-products-section .fw-bold {
    font-size: 0.7rem !important;
}

.recent-products-section .text-muted {
    font-size: 0.6rem !important;
}

.recent-products-section .badge {
    font-size: 0.6rem !important;
    padding: 0.2rem 0.4rem;
}

.recent-products-section .card-header h6 {
    font-size: 0.7rem !important;
    margin: 0 !important;
}

.recent-products-section .d-flex {
    min-height: 30px !important;
}

.card-body {
    padding: 1.5rem;
    background-color: var(--bg-card);
    color: var(--text-dark);
    font-family: 'Cairo', 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif !important;
}

/* تصميم حقول القائمة الجديدة */
.form-group {
    margin-bottom: 1.5rem;
}

.form-label {
    color: var(--text-dark);
    font-size: 1rem;
    margin-bottom: 0.75rem;
    display: flex;
    align-items: center;
}

.form-control-lg {
    font-size: 1.1rem;
    padding: 0.75rem 1rem;
    border-radius: 8px;
    border: 2px solid var(--border-light);
    transition: all 0.3s ease;
}

.form-control-lg:focus {
    border-color: var(--primary-blue);
    box-shadow: 0 0 0 0.2rem rgba(13, 110, 253, 0.25);
}

.form-text {
    font-size: 0.85rem;
    color: var(--text-muted);
    margin-top: 0.5rem;
}

/* تصميم عرض وصف المبالغ */
.receipt-summary-display {
    background: linear-gradient(135deg, var(--bg-card) 0%, var(--bg-hover) 100%);
    border-radius: 12px;
    padding: 1.5rem;
    border: 1px solid var(--border-light);
}

.summary-horizontal-layout {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1rem;
    flex-wrap: nowrap;
}

.summary-section {
    display: flex;
    flex-direction: column;
    align-items: center;
    text-align: center;
    flex: 1;
    min-width: 0;
}

.summary-section .label {
    font-weight: 600;
    color: var(--text-dark);
    font-size: 0.85rem;
    margin-bottom: 0.25rem;
    white-space: nowrap;
}

.summary-section .value {
    font-weight: 700;
    color: var(--primary-blue);
    font-size: 0.8rem;
    line-height: 1.3;
    word-wrap: break-word;
    max-width: 100%;
    text-align: center;
}

.summary-divider {
    color: var(--text-muted);
    font-weight: 300;
    font-size: 1.2rem;
    margin: 0 0.5rem;
    flex-shrink: 0;
}

/* تصميم خاص للتاريخ */
#currentDateDisplay {
    font-size: 0.75rem !important;
    line-height: 1.2 !important;
    white-space: normal !important;
    word-break: break-word !important;
}

/* قسم إدارة الكشوفات مع scroll */
.receipts-management-section {
    max-height: 70vh;
    overflow-y: auto;
    overflow-x: hidden;
    padding: 1.5rem;
    position: relative;
}

/* تصميم scrollbar مخصص لقسم إدارة الكشوفات */
.receipts-management-section::-webkit-scrollbar {
    width: 8px;
}

.receipts-management-section::-webkit-scrollbar-track {
    background: var(--bg-light);
    border-radius: 4px;
    margin: 0.5rem 0;
}

.receipts-management-section::-webkit-scrollbar-thumb {
    background: linear-gradient(135deg, var(--primary-blue) 0%, var(--dark-blue) 100%);
    border-radius: 4px;
    border: 1px solid var(--border-light);
}

.receipts-management-section::-webkit-scrollbar-thumb:hover {
    background: linear-gradient(135deg, var(--dark-blue) 0%, #1a365d 100%);
    box-shadow: 0 2px 4px rgba(0,0,0,0.2);
}

/* تأثير fade للحدود */
.receipts-management-section::before {
    content: '';
    position: sticky;
    top: 0;
    left: 0;
    right: 0;
    height: 20px;
    background: linear-gradient(to bottom, var(--bg-card) 0%, transparent 100%);
    pointer-events: none;
    z-index: 10;
}

.receipts-management-section::after {
    content: '';
    position: sticky;
    bottom: 0;
    left: 0;
    right: 0;
    height: 20px;
    background: linear-gradient(to top, var(--bg-card) 0%, transparent 100%);
    pointer-events: none;
    z-index: 10;
}

/* تصميم حقل البحث */
.search-section {
    background: linear-gradient(135deg, var(--bg-card) 0%, var(--bg-hover) 100%);
    border-radius: 12px;
    padding: 1.5rem;
    border: 1px solid var(--border-light);
    margin-bottom: 1.5rem;
}

.search-form .input-group {
    box-shadow: var(--shadow-sm);
    border-radius: 8px;
    overflow: hidden;
}

.search-form .input-group-text {
    background: linear-gradient(135deg, var(--primary-blue) 0%, var(--dark-blue) 100%);
    color: var(--soft-white);
    border: none;
    font-size: 1rem;
    padding: 0.75rem 1rem;
}

.search-form .form-control {
    border: 1px solid var(--border-light);
    border-left: none;
    border-right: none;
    padding: 0.75rem 1rem;
    font-size: 1rem;
    font-family: 'Cairo', 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif !important;
    direction: rtl;
    text-align: right;
}

.search-form .form-control:focus {
    border-color: var(--primary-blue);
    box-shadow: 0 0 0 0.2rem rgba(13, 110, 253, 0.25);
}

.search-form .btn {
    border: none;
    padding: 0.75rem 1.5rem;
    font-weight: 600;
    font-family: 'Cairo', 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif !important;
    transition: all 0.3s ease;
}

.search-form .btn:hover {
    transform: translateY(-1px);
    box-shadow: var(--shadow);
}

/* تصميم نتائج البحث */
.search-results {
    min-height: 200px;
    background: var(--bg-card);
    border-radius: 12px;
    border: 1px solid var(--border-light);
    padding: 1.5rem;
}

.search-results .receipt-item {
    background: linear-gradient(135deg, var(--bg-card) 0%, var(--bg-secondary) 100%);
    border: 1px solid var(--border-light);
    border-radius: 8px;
    padding: 1rem;
    margin-bottom: 0.75rem;
    transition: all 0.3s ease;
    cursor: pointer;
}

.search-results .receipt-item:hover {
    transform: translateY(-2px);
    box-shadow: var(--shadow);
    border-color: var(--primary-blue);
}

.search-results .receipt-item:last-child {
    margin-bottom: 0;
}

.receipt-number {
    font-weight: 700;
    color: var(--primary-blue);
    font-size: 1.1rem;
    margin-bottom: 0.5rem;
}

.receipt-details {
    color: var(--text-muted);
    font-size: 0.9rem;
    margin-bottom: 0.25rem;
}

.receipt-date {
    color: var(--text-muted);
    font-size: 0.85rem;
    font-style: italic;
}

/* تصميم إضافي للكشوفات */
.existing-receipt {
    border-left: 4px solid #ffc107;
    background: linear-gradient(135deg, #fff3cd 0%, #ffeaa7 100%);
}

.new-receipt {
    border-left: 4px solid #28a745;
    background: linear-gradient(135deg, #d4edda 0%, #c3e6cb 100%);
}

.receipt-actions {
    border-top: 1px solid var(--border-light);
    padding-top: 1rem;
    margin-top: 1rem;
}

.receipt-actions .btn {
    font-size: 0.9rem;
    padding: 0.5rem 1rem;
    border-radius: 6px;
    transition: all 0.3s ease;
}

.receipt-actions .btn:hover {
    transform: translateY(-1px);
    box-shadow: var(--shadow-sm);
}

.list-group-item {
    border: 1px solid var(--border-light);
    border-radius: 8px;
    margin-bottom: 0.5rem;
    transition: all 0.3s ease;
}

.list-group-item:hover {
    background-color: var(--bg-light);
    border-color: var(--primary-blue);
}

/* تصميم تفاصيل الكشف - بسيط ومودرن */
.receipt-details-content {
    animation: fadeIn 0.5s ease-in;
}

@keyframes fadeIn {
    from { opacity: 0; transform: translateY(10px); }
    to { opacity: 1; transform: translateY(0); }
}

/* ملخص الكشف - تصميم كاردات صغيرة متجاوبة */
.receipt-summary {
    background: linear-gradient(135deg, var(--bg-card) 0%, var(--bg-hover) 100%);
    border-radius: 12px;
    padding: 1rem;
    margin-bottom: 1rem;
    border: 1px solid var(--border-light);
    box-shadow: 0 2px 8px rgba(0,0,0,0.05);
}

.summary-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(140px, 1fr));
    gap: 0.75rem;
    align-items: stretch;
}

.summary-item {
    background: var(--bg-card);
    border-radius: 10px;
    padding: 0.75rem 0.5rem;
    text-align: center;
    box-shadow: 0 2px 6px rgba(0,0,0,0.08);
    transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
    border: 1px solid var(--border-light);
    position: relative;
    overflow: hidden;
}

.summary-item::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    height: 3px;
    background: linear-gradient(90deg, var(--primary-color), var(--secondary-color));
    transform: scaleX(0);
    transition: transform 0.3s ease;
}

.summary-item:hover {
    transform: translateY(-3px);
    box-shadow: 0 6px 20px rgba(0,0,0,0.12);
}

.summary-item:hover::before {
    transform: scaleX(1);
}

.summary-label {
    font-size: 0.7rem;
    color: var(--text-muted);
    margin-bottom: 0.4rem;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    line-height: 1.2;
}

.summary-value {
    font-size: 0.85rem;
    font-weight: 700;
    color: var(--text-dark);
    line-height: 1.3;
    word-break: break-word;
}

.summary-value.primary { 
    color: var(--primary-blue); 
    background: linear-gradient(135deg, rgba(13, 110, 253, 0.1), rgba(13, 110, 253, 0.05));
    padding: 0.2rem 0.4rem;
    border-radius: 4px;
    border: 1px solid rgba(13, 110, 253, 0.2);
}
.summary-value.success { 
    color: #28a745; 
    background: linear-gradient(135deg, rgba(40, 167, 69, 0.1), rgba(40, 167, 69, 0.05));
    padding: 0.2rem 0.4rem;
    border-radius: 4px;
    border: 1px solid rgba(40, 167, 69, 0.2);
}
.summary-value.info { 
    color: #17a2b8; 
    background: linear-gradient(135deg, rgba(23, 162, 184, 0.1), rgba(23, 162, 184, 0.05));
    padding: 0.2rem 0.4rem;
    border-radius: 4px;
    border: 1px solid rgba(23, 162, 184, 0.2);
}

/* تأثيرات خاصة للكاردات */
.summary-item.client-mismatch {
    border: 2px solid #ffc107;
    background: linear-gradient(135deg, #fff3cd, #ffeaa7);
}

.summary-item.client-mismatch .summary-value {
    color: #856404;
    font-weight: 800;
}

.summary-warning {
    font-size: 0.6rem;
    color: #856404;
    margin-top: 0.2rem;
    font-weight: 600;
}

/* تأثيرات hover محسنة */
.summary-item:hover .summary-value {
    transform: scale(1.05);
    transition: transform 0.2s ease;
}

/* تأثيرات للكاردات المختلفة */
.summary-item:nth-child(1) .summary-item::before {
    background: linear-gradient(90deg, #007bff, #0056b3);
}

.summary-item:nth-child(2) .summary-item::before {
    background: linear-gradient(90deg, #28a745, #1e7e34);
}

.summary-item:nth-child(3) .summary-item::before {
    background: linear-gradient(90deg, #ffc107, #e0a800);
}

.summary-item:nth-child(4) .summary-item::before {
    background: linear-gradient(90deg, #17a2b8, #138496);
}

.summary-item:nth-child(5) .summary-item::before {
    background: linear-gradient(90deg, #6f42c1, #5a32a3);
}

/* تحذير عدم تطابق أسماء العملاء */
.client-mismatch-alert {
    border-left: 4px solid #ffc107;
    background: linear-gradient(135deg, #fff3cd 0%, #ffeaa7 100%);
    border-radius: 8px;
    margin-bottom: 1rem;
}

.client-mismatch {
    border: 2px solid #ffc107 !important;
    background: linear-gradient(135deg, #fff3cd 0%, #ffeaa7 100%) !important;
}

.summary-warning {
    font-size: 0.6rem;
    color: #856404;
    font-weight: 600;
    margin-top: 0.15rem;
    text-align: center;
}

/* قائمة العناصر */
.items-section {
    background: var(--bg-card);
    border-radius: 12px;
    border: 1px solid var(--border-light);
    overflow: hidden;
}

.items-header {
    background: linear-gradient(135deg, var(--primary-blue) 0%, var(--dark-blue) 100%);
    color: white;
    padding: 0.75rem 1rem;
    font-weight: 600;
    font-size: 0.9rem;
}

.items-list {
    max-height: 250px;
    overflow-y: auto;
}

.item-card {
    display: flex;
    align-items: flex-start;
    padding: 0.6rem 0.75rem;
    border-bottom: 1px solid var(--border-light);
    transition: all 0.3s ease;
    min-height: 60px;
}

.item-card:last-child {
    border-bottom: none;
}

.item-card:hover {
    background-color: var(--bg-hover);
}

.item-number {
    width: 24px;
    height: 24px;
    background: var(--primary-blue);
    color: white;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 0.7rem;
    font-weight: 600;
    margin-right: 0.75rem;
    margin-top: 0.2rem;
    flex-shrink: 0;
}

.item-details {
    flex: 1;
    margin-right: 0.75rem;
}

.item-receipt {
    font-size: 0.7rem;
    color: var(--primary-blue);
    font-weight: 600;
    margin-bottom: 0.15rem;
}

.item-type {
    font-size: 0.8rem;
    color: var(--text-dark);
    font-weight: 700;
    margin-bottom: 0.15rem;
    background: linear-gradient(135deg, var(--bg-hover) 0%, var(--bg-card) 100%);
    padding: 0.2rem 0.4rem;
    border-radius: 4px;
    border-left: 3px solid var(--primary-blue);
    display: inline-block;
    width: 100%;
    transition: all 0.3s ease;
    cursor: pointer;
}

.item-type:hover {
    background: linear-gradient(135deg, var(--primary-blue) 0%, var(--dark-blue) 100%);
    transform: translateX(2px);
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
}

.item-quantity {
    font-size: 0.75rem;
    color: var(--text-dark);
    font-weight: 600;
    margin-bottom: 0.15rem;
    background: linear-gradient(135deg, var(--bg-hover) 0%, var(--bg-card) 100%);
    padding: 0.2rem 0.4rem;
    border-radius: 4px;
    border-left: 3px solid #4caf50;
    display: inline-block;
    width: 100%;
    transition: all 0.3s ease;
    cursor: pointer;
}

.item-quantity:hover {
    background: linear-gradient(135deg, #198754 0%, #146c43 100%);
    transform: translateX(2px);
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
}

.item-amount {
    font-weight: 700;
    color: var(--text-dark);
    font-size: 0.85rem;
    white-space: nowrap;
    text-align: right;
    background: linear-gradient(135deg, var(--bg-hover) 0%, var(--bg-card) 100%);
    padding: 0.3rem 0.5rem;
    border-radius: 6px;
    border-left: 3px solid #ff9800;
    transition: all 0.3s ease;
    cursor: pointer;
    min-width: 120px;
}

.item-amount:hover {
    background: linear-gradient(135deg, #ffc107 0%, #ffb300 100%);
    transform: translateY(-1px);
    box-shadow: 0 3px 6px rgba(0,0,0,0.15);
}

.item-client-name {
    font-size: 0.65rem;
    color: var(--text-muted);
    margin-top: 0.15rem;
    font-style: italic;
}

.item-client-mismatch {
    border-left: 3px solid #ffc107 !important;
    background: linear-gradient(135deg, var(--bg-hover) 0%, rgba(255, 193, 7, 0.1) 100%) !important;
}

.client-different {
    color: #ffc107 !important;
    font-weight: 600 !important;
}

/* تصميم متجاوب محسن للكاردات */
@media (max-width: 1200px) {
    .summary-grid {
        grid-template-columns: repeat(auto-fit, minmax(120px, 1fr));
        gap: 0.6rem;
    }
    
    .summary-item {
        padding: 0.6rem 0.4rem;
    }
    
    .summary-label {
        font-size: 0.65rem;
    }
    
    .summary-value {
        font-size: 0.8rem;
    }
    
    .receipts-management-section {
        max-height: 60vh;
    }
}

@media (max-width: 768px) {
    .summary-grid {
        grid-template-columns: repeat(auto-fit, minmax(110px, 1fr));
        gap: 0.5rem;
    }
    
    .summary-item {
        padding: 0.6rem 0.3rem;
        border-radius: 8px;
    }
    
    .summary-label {
        font-size: 0.6rem;
        margin-bottom: 0.3rem;
    }
    
    .summary-value {
        font-size: 0.75rem;
    }
    
    .receipt-summary {
        padding: 0.75rem;
        margin-bottom: 0.75rem;
    }
    
    .item-card {
        padding: 0.5rem;
    }
    
    .item-details {
        margin-right: 0.5rem;
    }
    
    .receipts-management-section {
        max-height: 50vh;
        padding: 1rem;
    }
    
    .summary-horizontal-layout {
        flex-direction: column;
        gap: 0.75rem;
    }
    
    .summary-section {
        flex-direction: row;
        justify-content: space-between;
        align-items: center;
        width: 100%;
        padding: 0.5rem;
        background: rgba(108, 117, 125, 0.2);
        border-radius: 6px;
    }
    
    .summary-divider {
        display: none;
    }
    
    .summary-section .label {
        margin-bottom: 0;
        font-size: 0.8rem;
    }
    
    .summary-section .value {
        font-size: 0.85rem;
    }
}

@media (max-width: 480px) {
    .summary-grid {
        grid-template-columns: repeat(2, 1fr);
        gap: 0.4rem;
    }
    
    .summary-item {
        padding: 0.5rem 0.25rem;
        border-radius: 6px;
    }
    
    .summary-label {
        font-size: 0.55rem;
        margin-bottom: 0.25rem;
    }
    
    .summary-value {
        font-size: 0.7rem;
    }
    
    .receipt-summary {
        padding: 0.5rem;
        margin-bottom: 0.5rem;
    }
    
    .receipts-management-section {
        max-height: 40vh;
        padding: 0.75rem;
    }
    
    .purchase-list-container {
        max-height: 50vh;
        padding: 1rem;
    }
}

@media (max-width: 360px) {
    .summary-grid {
        grid-template-columns: 1fr;
        gap: 0.3rem;
    }
    
    .summary-item {
        padding: 0.4rem 0.2rem;
    }
    
    .summary-label {
        font-size: 0.5rem;
    }
    
    .summary-value {
        font-size: 0.65rem;
    }
}

/* تصميم قسم قائمة الشراء مع scroll منفصل */
.purchase-list-container {
    max-height: 70vh;
    overflow-y: auto;
    overflow-x: hidden;
    padding: 1.5rem;
    position: relative;
}

/* تصميم scrollbar مخصص لقسم قائمة الشراء */
.purchase-list-container::-webkit-scrollbar {
    width: 8px;
}

.purchase-list-container::-webkit-scrollbar-track {
    background: var(--bg-light);
    border-radius: 4px;
    margin: 0.5rem 0;
}

.purchase-list-container::-webkit-scrollbar-thumb {
    background: linear-gradient(135deg, var(--primary-blue) 0%, var(--dark-blue) 100%);
    border-radius: 4px;
    border: 1px solid var(--border-light);
}

.purchase-list-container::-webkit-scrollbar-thumb:hover {
    background: linear-gradient(135deg, var(--dark-blue) 0%, #1a365d 100%);
    box-shadow: 0 2px 4px rgba(0,0,0,0.2);
}

/* تأثير fade للحدود */
.purchase-list-container::before {
    content: '';
    position: sticky;
    top: 0;
    left: 0;
    right: 0;
    height: 20px;
    background: linear-gradient(to bottom, var(--bg-card) 0%, transparent 100%);
    pointer-events: none;
    z-index: 10;
}

.purchase-list-container::after {
    content: '';
    position: sticky;
    bottom: 0;
    left: 0;
    right: 0;
    height: 20px;
    background: linear-gradient(to top, var(--bg-card) 0%, transparent 100%);
    pointer-events: none;
    z-index: 10;
}

/* تصميم قسم قائمة الشراء */
.product-input-section {
    background: linear-gradient(135deg, var(--bg-card) 0%, var(--bg-hover) 100%);
    border-radius: 12px;
    padding: 1.5rem;
    border: 1px solid var(--border-light);
    margin-bottom: 1.5rem;
}

.product-input-section .form-label {
    color: var(--text-dark);
    font-size: 0.9rem;
    margin-bottom: 0.5rem;
    font-weight: 600;
}

.product-input-section .form-control {
    border: 2px solid var(--border-light);
    border-radius: 8px;
    padding: 0.75rem;
    font-size: 0.95rem;
    transition: all 0.3s ease;
    font-family: 'Cairo', 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif !important;
}

.product-input-section .form-control:focus {
    border-color: var(--primary-blue);
    box-shadow: 0 0 0 0.2rem rgba(13, 110, 253, 0.25);
}

.product-input-section .btn {
    border-radius: 8px;
    padding: 0.75rem;
    font-weight: 600;
    font-family: 'Cairo', 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif !important;
    transition: all 0.3s ease;
}

.product-input-section .btn:hover {
    transform: translateY(-1px);
    box-shadow: var(--shadow);
}

/* تصميم زر الإضافة المخصص */
.product-input-section .btn-sm {
    padding: 0.375rem 0.5rem;
    font-size: 0.75rem;
    font-weight: 600;
    border-radius: 6px;
    transition: all 0.3s ease;
    font-family: 'Cairo', 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif !important;
    min-height: 32px;
}

.product-input-section .btn-sm:hover {
    transform: translateY(-1px);
    box-shadow: var(--shadow);
}

/* تصميم جدول المنتجات */
.products-list-section {
    background: var(--bg-card);
    border-radius: 12px;
    border: 1px solid var(--border-light);
    overflow: hidden;
    box-shadow: var(--shadow-sm);
}

/* تصميم حاوية الجدول مع scroll منفصل */
.products-table-container {
    max-height: 300px;
    overflow-y: auto;
    overflow-x: hidden;
    border-radius: 8px;
    position: relative;
}

/* تصميم scrollbar مخصص للجدول */
.products-table-container::-webkit-scrollbar {
    width: 6px;
}

.products-table-container::-webkit-scrollbar-track {
    background: var(--bg-light);
    border-radius: 3px;
    margin: 0.25rem 0;
}

.products-table-container::-webkit-scrollbar-thumb {
    background: linear-gradient(135deg, var(--primary-blue) 0%, var(--dark-blue) 100%);
    border-radius: 3px;
    border: 1px solid var(--border-light);
}

.products-table-container::-webkit-scrollbar-thumb:hover {
    background: linear-gradient(135deg, var(--dark-blue) 0%, #1a365d 100%);
    box-shadow: 0 1px 3px rgba(0,0,0,0.2);
}

/* تأثير fade للحدود في الجدول */
.products-table-container::before {
    content: '';
    position: sticky;
    top: 0;
    left: 0;
    right: 0;
    height: 15px;
    background: linear-gradient(to bottom, var(--bg-card) 0%, transparent 100%);
    pointer-events: none;
    z-index: 10;
}

.products-table-container::after {
    content: '';
    position: sticky;
    bottom: 0;
    left: 0;
    right: 0;
    height: 15px;
    background: linear-gradient(to top, var(--bg-card) 0%, transparent 100%);
    pointer-events: none;
    z-index: 10;
}

.products-list-section .table {
    margin-bottom: 0;
    font-family: 'Cairo', 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif !important;
}

.products-list-section .table thead th {
    background: linear-gradient(135deg, var(--primary-blue) 0%, var(--dark-blue) 100%);
    color: white;
    border: none;
    font-weight: 600;
    font-size: 0.9rem;
    padding: 1rem 0.75rem;
    text-align: center;
}

.products-list-section .table tbody td {
    padding: 0.75rem;
    vertical-align: middle;
    border-color: var(--border-light);
    font-size: 0.9rem;
}

.products-list-section .table tbody tr:hover {
    background-color: var(--bg-light);
}

/* تصميم أزرار الإجراءات */
.action-buttons {
    display: flex;
    gap: 0.5rem;
    justify-content: center;
    align-items: center;
}

.action-buttons .btn {
    padding: 0.5rem 0.75rem;
    font-size: 0.85rem;
    border-radius: 8px;
    transition: all 0.3s ease;
    font-weight: 600;
    min-width: 40px;
    display: flex;
    align-items: center;
    justify-content: center;
}

.action-buttons .btn:hover {
    transform: translateY(-2px);
    box-shadow: var(--shadow);
}

.action-buttons .btn-outline-warning:hover {
    background-color: #ffc107;
    border-color: #ffc107;
    color: white;
}

.action-buttons .btn-outline-danger:hover {
    background-color: #dc3545;
    border-color: #dc3545;
    color: white;
}

/* تصميم ملخص المجموع */
.total-summary-section {
    background: linear-gradient(135deg, var(--bg-card) 0%, var(--bg-hover) 100%);
    border-radius: 12px;
    padding: 1.5rem;
    border: 1px solid var(--border-light);
}

.summary-card {
    background: var(--bg-card);
    border-radius: 8px;
    padding: 1rem;
    box-shadow: var(--shadow-sm);
    transition: all 0.3s ease;
}

.summary-card:hover {
    transform: translateY(-2px);
    box-shadow: var(--shadow);
}

.summary-item {
    display: flex;
    justify-content: space-between;
    align-items: center;
    font-family: 'Cairo', 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif !important;
}

.summary-label {
    font-weight: 600;
    color: var(--text-dark);
    font-size: 0.95rem;
}

.summary-value {
    font-weight: 700;
    color: var(--primary-blue);
    font-size: 1.1rem;
}

.summary-value.total-amount {
    color: #28a745;
    font-size: 1.2rem;
}

/* تصميم الصف الفارغ */
#emptyRow {
    padding: 3rem 1rem;
    background: linear-gradient(135deg, var(--bg-card) 0%, var(--bg-hover) 100%);
}

#emptyRow i {
    color: var(--text-muted);
    opacity: 0.5;
}

#emptyRow h6 {
    color: var(--text-muted);
    font-weight: 600;
    margin-bottom: 0.5rem;
}

#emptyRow p {
    color: var(--text-muted);
    font-size: 0.9rem;
    margin: 0;
}

/* تصميم الرسالة الفارغة في الجدول */
.products-list-section .table tbody tr.text-center td {
    padding: 3rem 1rem;
    background: linear-gradient(135deg, var(--bg-card) 0%, var(--bg-hover) 100%);
    border: none;
}

.products-list-section .table tbody tr.text-center td .d-flex {
    min-height: 200px;
}

.products-list-section .table tbody tr.text-center td i {
    color: var(--text-muted);
    opacity: 0.6;
    font-size: 3rem;
}

.products-list-section .table tbody tr.text-center td h6 {
    color: var(--text-dark);
    font-weight: 600;
    margin-bottom: 0.5rem;
    font-family: 'Cairo', 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif !important;
}

.products-list-section .table tbody tr.text-center td p {
    color: var(--text-muted);
    font-size: 0.9rem;
    margin: 0;
    font-family: 'Cairo', 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif !important;
}

/* تصميم متجاوب */
@media (max-width: 768px) {
    .page-header {
        padding: 1.5rem;
    }
    
    .page-title {
        font-size: 1.5rem;
    }
    
    .page-icon-wrapper {
        width: 50px;
        height: 50px;
        font-size: 1.2rem;
    }
    
    .card-body {
        padding: 1rem;
    }
    
    .product-input-section {
        padding: 1rem;
    }
    
    .product-input-section .row > div {
        margin-bottom: 1rem;
    }
    
    .products-list-section .table thead th {
        font-size: 0.8rem;
        padding: 0.75rem 0.5rem;
    }
    
    .products-list-section .table tbody td {
        font-size: 0.85rem;
        padding: 0.5rem;
    }
    
    .products-table-container {
        max-height: 250px;
    }
    
    .action-buttons {
        flex-direction: column;
        gap: 0.25rem;
    }
    
    .action-buttons .btn {
        font-size: 0.75rem;
        padding: 0.25rem 0.5rem;
    }
    
    .total-summary-section {
        padding: 1rem;
    }
    
    .summary-item {
        flex-direction: column;
        text-align: center;
        gap: 0.5rem;
    }
}

@media (max-width: 576px) {
    .page-header {
        padding: 1rem;
    }
    
    .page-title {
        font-size: 1.25rem;
    }
    
    .page-icon-wrapper {
        width: 40px;
        height: 40px;
        font-size: 1rem;
    }
    
    .card-body {
        padding: 0.75rem;
    }
}
</style>

<script>
// منع التخزين المؤقت في المتصفح - إصدار قوي للأيفون
if ('caches' in window) {
    caches.keys().then(names => {
        names.forEach(name => {
            caches.delete(name);
        });
    });
}

// مسح جميع أنواع التخزين
try {
    if (window.localStorage) localStorage.clear();
    if (window.sessionStorage) sessionStorage.clear();
    if (window.indexedDB) {
        indexedDB.databases().then(databases => {
            databases.forEach(db => {
                if (db.name) indexedDB.deleteDatabase(db.name);
            });
        });
    }
} catch(e) {
    console.log('تم مسح التخزين المحلي');
}

// فرض إعادة تحميل الصفحة إذا كانت من الكاش
if (performance.navigation.type === 2) {
    window.location.reload(true);
}

// إضافة timestamp للصفحة لمنع الكاش
if (!window.pageTimestamp) {
    window.pageTimestamp = Date.now();
    console.log('وقت تحميل الصفحة:', new Date().toLocaleTimeString());
}

// إعدادات خاصة للأيفون ومنع التعليق
const isMobileDevice = /iPhone|iPad|iPod|Android/i.test(navigator.userAgent);
const isIOS = /iPhone|iPad|iPod/i.test(navigator.userAgent);

if (isMobileDevice) {
    // منع التحديث التلقائي للصفحة
    window.addEventListener('beforeunload', function(e) {
        e.preventDefault();
        return null;
    });
    
    // تحسين الذاكرة
    window.mobileOptimized = true;
    console.log('وضع الأجهزة المحمولة: مفعل');
    
    // للأيفون: تنظيف إضافي للذاكرة
    if (isIOS) {
        setInterval(() => {
            // إزالة العقد غير المستخدمة
            const unusedElements = document.querySelectorAll('[data-temporary="true"]');
            unusedElements.forEach(el => el.remove());
            
            // فرض تنظيف الذاكرة
            if (window.gc) window.gc();
        }, 15000);
    }
}

document.addEventListener('DOMContentLoaded', function() {
    // إعدادات خاصة بالأجهزة المحمولة لتحسين الأداء
    if (isMobileDevice) {
        console.log('جهاز محمول مكتشف - تطبيق تحسينات خاصة');
    }
    
    const searchForm = document.getElementById('receiptSearchForm');
    const searchInput = document.getElementById('receiptNumberSearch');
    const searchResults = document.getElementById('searchResults');
    
    // تهيئة التاريخ الحالي
    const currentDate = new Date();
    
     const englishDate = currentDate.toLocaleDateString('en-GB', {
         year: 'numeric',
         month: '2-digit',
         day: '2-digit'
     });
     
     // الحصول على اليوم بالعربي
     const dayNames = ['الأحد', 'الاثنين', 'الثلاثاء', 'الأربعاء', 'الخميس', 'الجمعة', 'السبت'];
     const dayName = dayNames[currentDate.getDay()];
     
     const formattedDate = `${dayName} ${englishDate}`;
    document.getElementById('currentDateDisplay').textContent = formattedDate;
    
    // معالجة إرسال النموذج
    searchForm.addEventListener('submit', function(e) {
        e.preventDefault();
        const receiptNumber = searchInput.value.trim();
        
        if (receiptNumber === '') {
            showMessage('يرجى إدخال رقم الكشف', 'warning');
            return;
        }
        
        searchReceipt(receiptNumber);
    });
    
    // البحث عند الضغط على Enter
    searchInput.addEventListener('keypress', function(e) {
        if (e.key === 'Enter') {
            searchForm.dispatchEvent(new Event('submit'));
        }
    });
    
    // دالة البحث عن الكشف
    function searchReceipt(receiptNumber) {
        // إظهار حالة التحميل
        showLoading();
        
        // استدعاء API للتحقق من وجود الكشف
        fetch(`api_verify_kashf.php?kashf_number=${encodeURIComponent(receiptNumber)}`)
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    if (data.exists) {
                        // الكشف موجود في قائمة سابقة
                        displayExistingReceipt(data.data, data.all_lists);
                    } else {
                        // الكشف غير موجود - يمكن إنشاء كشف جديد
                        displayNewReceiptOption(receiptNumber);
                    }
                } else {
                    // خطأ في API
                    showMessage(data.message || 'حدث خطأ أثناء البحث', 'error');
                }
            })
            .catch(error => {
                console.error('Error:', error);
                showMessage('حدث خطأ في الاتصال بالخادم', 'error');
            });
    }
    
    // إظهار حالة التحميل
    function showLoading() {
        searchResults.innerHTML = `
            <div class="text-center py-4">
                <div class="spinner-border text-primary mb-3" role="status">
                    <span class="visually-hidden">جاري البحث...</span>
                </div>
                <p class="text-muted">جاري البحث عن رقم الكشف...</p>
            </div>
        `;
    }
    
    // عرض الكشف الموجود في قائمة سابقة
    function displayExistingReceipt(receiptData, allLists) {
        const createdDate = new Date(receiptData.created_at).toLocaleDateString('ar-SA');
        
        let html = `
            <div class="alert alert-warning" role="alert">
                <div class="d-flex align-items-center">
                    <i class="bi bi-exclamation-triangle-fill me-2"></i>
                    <strong>تحذير:</strong> رقم الكشف موجود في قائمة سابقة
                </div>
            </div>
            
            <div class="receipt-results">
                <div class="receipt-item existing-receipt">
                    <div class="receipt-number text-warning">
                        <i class="bi bi-file-earmark-text me-2"></i>
                        رقم الكشف: ${receiptData.kashf_number}
                    </div>
                    <div class="receipt-details">
                        <strong>اسم القائمة:</strong> ${receiptData.list_name}
                    </div>
                    <div class="receipt-details">
                        <strong>معرف القائمة:</strong> #${receiptData.list_id}
                    </div>
                    <div class="receipt-date">
                        <strong>تاريخ الإنشاء:</strong> ${createdDate}
                    </div>
                    <div class="receipt-actions mt-3">
                        <button class="btn btn-outline-primary btn-sm me-2" onclick="viewExistingList(${receiptData.list_id})">
                            <i class="bi bi-eye me-1"></i>عرض القائمة
                        </button>
                        <button class="btn btn-outline-secondary btn-sm" onclick="createNewWithSameNumber('${receiptData.kashf_number}')">
                            <i class="bi bi-plus-circle me-1"></i>إنشاء كشف جديد بنفس الرقم
                        </button>
                    </div>
                </div>
            </div>
        `;
        
        // إضافة قائمة بجميع القوائم التي تحتوي على هذا الرقم
        if (allLists && allLists.length > 1) {
            html += `
                <div class="mt-3">
                    <h6 class="text-muted">جميع القوائم التي تحتوي على هذا الرقم:</h6>
                    <div class="list-group">
            `;
            
            allLists.forEach((list, index) => {
                const listDate = new Date(list.created_at).toLocaleDateString('ar-SA');
                html += `
                    <div class="list-group-item d-flex justify-content-between align-items-center">
                        <div>
                            <strong>${list.name}</strong>
                            <small class="text-muted d-block">#${list.id} - ${listDate}</small>
                        </div>
                        <button class="btn btn-outline-primary btn-sm" onclick="viewExistingList(${list.id})">
                            عرض
                        </button>
                    </div>
                `;
            });
            
            html += `
                    </div>
                </div>
            `;
        }
        
        searchResults.innerHTML = html;
    }
    
    // عرض خيار إنشاء كشف جديد مع جلب التفاصيل تلقائياً
    function displayNewReceiptOption(receiptNumber) {
        searchResults.innerHTML = `
            <div class="alert alert-success" role="alert">
                <div class="d-flex align-items-center">
                    <i class="bi bi-check-circle-fill me-2"></i>
                    <strong>ممتاز!</strong> رقم الكشف ${receiptNumber} متاح ومجهز للاستخدام
                </div>
            </div>
            
            <div class="receipt-results">
                <div class="receipt-item new-receipt">
                    <!-- سيتم إضافة تفاصيل الكشف هنا تلقائياً -->
                </div>
            </div>
        `;
        
        // جلب تفاصيل الكشف تلقائياً
        fetchReceiptDetails(receiptNumber);
    }
    
    // جلب تفاصيل الكشف من API الخارجي
    function fetchReceiptDetails(receiptNumber) {
        // إظهار حالة التحميل للتفاصيل
        const detailsContainer = document.createElement('div');
        detailsContainer.id = 'receipt-details-container';
        detailsContainer.innerHTML = `
            <div class="mt-3 p-3 rounded" style="background-color: var(--bg-card); border: 1px solid var(--border-light);">
                <div class="d-flex align-items-center">
                    <div class="spinner-border spinner-border-sm me-2" style="color: var(--primary-blue);" role="status">
                        <span class="visually-hidden">جاري التحميل...</span>
                    </div>
                    <span style="color: var(--text-dark);">جاري جلب تفاصيل الكشف...</span>
                </div>
            </div>
        `;
        
        // إضافة الحاوية للنتائج
        const receiptItem = document.querySelector('.receipt-item.new-receipt');
        if (receiptItem) {
            receiptItem.appendChild(detailsContainer);
        }
        
        // استدعاء API لجلب التفاصيل
        fetch(`api_get_kashf.php?kashf_id=${encodeURIComponent(receiptNumber)}`)
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    displayReceiptDetails(data, receiptNumber);
                } else {
                    displayReceiptError(data.error || 'فشل في جلب تفاصيل الكشف');
                }
            })
            .catch(error => {
                console.error('Error fetching receipt details:', error);
                displayReceiptError('حدث خطأ في الاتصال بالخادم');
            });
    }
    
    // عرض تفاصيل الكشف
    function displayReceiptDetails(data, receiptNumber) {
        const detailsContainer = document.getElementById('receipt-details-container');
        if (!detailsContainer) return;
        
        const summary = data.summary || {};
        const items = data.items || [];
        
        // فحص تطابق أسماء العملاء
        const clientNames = items.map(item => item.client_name).filter(name => name && name.trim());
        const uniqueClientNames = [...new Set(clientNames)];
        const hasClientMismatch = uniqueClientNames.length > 1;
        const primaryClientName = items.length > 0 ? items[0].client_name || 'غير محدد' : 'غير محدد';
        
        // تحويل العملة من ريال إلى د.ع
        function convertCurrency(amount) {
            if (typeof amount === 'string') {
                return amount.replace(/ريال/g, 'د.ع');
            }
            return amount;
        }
        
        // تطبيق التحويل على جميع المبالغ
        summary.total_amount = convertCurrency(summary.total_amount);
        summary.delivery_fee = convertCurrency(summary.delivery_fee);
        summary.net_amount = convertCurrency(summary.net_amount);
        
        items.forEach(item => {
            item.net_amount = convertCurrency(item.net_amount);
        });
        
        // تحديث حقول القائمة الجديدة
        updateListFields(receiptNumber, summary, primaryClientName);
        
        let html = `
            <div class="receipt-details-content">
                ${hasClientMismatch ? `
                    <div class="alert alert-warning client-mismatch-alert" role="alert">
                        <div class="d-flex align-items-center">
                            <i class="bi bi-exclamation-triangle-fill me-2"></i>
                            <div>
                                <strong>تحذير:</strong> أسماء العملاء غير متطابقة في الكشف
                                <div class="small mt-1">تم العثور على: ${uniqueClientNames.join(', ')}</div>
                            </div>
                        </div>
                    </div>
                ` : ''}
                
                <!-- ملخص مدمج -->
                <div class="receipt-summary">
                    <div class="summary-grid">
                        <div class="summary-item ${hasClientMismatch ? 'client-mismatch' : ''}">
                            <div class="summary-label">اسم العميل</div>
                            <div class="summary-value primary">${primaryClientName}</div>
                            ${hasClientMismatch ? '<div class="summary-warning">⚠️ غير متطابق</div>' : ''}
                        </div>
                        <div class="summary-item">
                            <div class="summary-label">المبلغ الكلي</div>
                            <div class="summary-value primary">${summary.total_amount || '0'} د.ع</div>
                        </div>
                        <div class="summary-item">
                            <div class="summary-label">أجرة التوصيل</div>
                            <div class="summary-value">${summary.delivery_fee || '0'} د.ع</div>
                        </div>
                        <div class="summary-item">
                            <div class="summary-label">المبلغ الصافي</div>
                            <div class="summary-value success">${summary.net_amount || '0'} د.ع</div>
                        </div>
                        <div class="summary-item">
                            <div class="summary-label">عدد العناصر</div>
                            <div class="summary-value info">${summary.items_count || '0'}</div>
                        </div>
                    </div>
                </div>
        `;
        
        // عرض العناصر إذا كانت متوفرة
        if (items.length > 0) {
            html += `
                <div class="items-section">
                    <div class="items-header">
                        <span class="items-count">${items.length} عنصر</span>
                    </div>
                    <div class="items-list">
            `;
            
            items.forEach((item, index) => {
                const isClientMismatch = hasClientMismatch && item.client_name !== primaryClientName;
                html += `
                    <div class="item-card ${isClientMismatch ? 'item-client-mismatch' : ''}">
                        <div class="item-number">${index + 1}</div>
                        <div class="item-details">
                            <div class="item-receipt">رقم الوصل: ${item.receipt_number || 'غير محدد'}</div>
                            <div class="item-type">
                                <i class="bi bi-box-seam me-1"></i>نوع البضاعة: ${item.product_type || 'غير محدد'}
                            </div>
                            <div class="item-quantity">
                                <i class="bi bi-hash me-1"></i>العدد: ${item.quantity || '0'}
                            </div>
                            ${hasClientMismatch ? `<div class="item-client-name ${isClientMismatch ? 'client-different' : ''}">العميل: ${item.client_name || 'غير محدد'}</div>` : ''}
                        </div>
                        <div class="item-amount">
                            <i class="bi bi-currency-exchange me-1"></i>${item.net_amount || '0'} د.ع
                        </div>
                    </div>
                `;
            });
            
            html += `
                    </div>
                </div>
            `;
        }
        
        html += `
            </div>
        `;
        
        detailsContainer.innerHTML = html;
    }
    
    // عرض خطأ في جلب التفاصيل
    function displayReceiptError(errorMessage) {
        const detailsContainer = document.getElementById('receipt-details-container');
        if (!detailsContainer) return;
        
        detailsContainer.innerHTML = `
            <div class="mt-3 p-3 bg-warning rounded">
                <div class="d-flex align-items-center">
                    <i class="bi bi-exclamation-triangle-fill text-warning me-2"></i>
                    <span class="text-warning">${errorMessage}</span>
                </div>
            </div>
        `;
    }
    
    // عرض رسالة
    function showMessage(message, type = 'info') {
        let alertClass, iconClass;
        
        switch(type) {
            case 'error':
                alertClass = 'alert-danger';
                iconClass = 'bi-exclamation-triangle-fill';
                break;
            case 'warning':
                alertClass = 'alert-warning';
                iconClass = 'bi-exclamation-triangle-fill';
                break;
            case 'success':
                alertClass = 'alert-success';
                iconClass = 'bi-check-circle-fill';
                break;
            default:
                alertClass = 'alert-info';
                iconClass = 'bi-info-circle';
        }
        
        searchResults.innerHTML = `
            <div class="alert ${alertClass} alert-dismissible fade show" role="alert">
                <i class="bi ${iconClass} me-2"></i>
                ${message}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        `;
    }
    
    // دالة إظهار popup notification
    window.showNotification = function(title, message, type = 'info') {
        // إنشاء عنصر popup
        const popup = document.createElement('div');
        popup.className = 'notification-popup';
        popup.style.cssText = `
            position: fixed;
            top: 20px;
            right: 20px;
            z-index: 9999;
            min-width: 300px;
            max-width: 400px;
            padding: 20px;
            border-radius: 12px;
            box-shadow: 0 8px 32px rgba(0,0,0,0.3);
            color: white;
            font-family: 'Cairo', sans-serif;
            animation: slideInRight 0.3s ease-out;
            backdrop-filter: blur(10px);
        `;
        
        // تحديد الألوان حسب النوع
        let bgColor, iconClass;
        switch(type) {
            case 'success':
                bgColor = 'linear-gradient(135deg, #28a745, #20c997)';
                iconClass = 'bi-check-circle-fill';
                break;
            case 'error':
                bgColor = 'linear-gradient(135deg, #dc3545, #e74c3c)';
                iconClass = 'bi-exclamation-triangle-fill';
                break;
            case 'warning':
                bgColor = 'linear-gradient(135deg, #ffc107, #fd7e14)';
                iconClass = 'bi-exclamation-triangle-fill';
                break;
            default:
                bgColor = 'linear-gradient(135deg, #17a2b8, #6f42c1)';
                iconClass = 'bi-info-circle-fill';
        }
        
        popup.style.background = bgColor;
        
        popup.innerHTML = `
            <div style="display: flex; align-items: flex-start; gap: 12px;">
                <i class="bi ${iconClass}" style="font-size: 24px; flex-shrink: 0; margin-top: 2px;"></i>
                <div style="flex: 1;">
                    <h6 style="margin: 0 0 8px 0; font-weight: 600; font-size: 16px;">${title}</h6>
                    <p style="margin: 0; font-size: 14px; opacity: 0.9; line-height: 1.4;">${message}</p>
                </div>
                <button onclick="this.parentElement.parentElement.remove()" 
                        style="background: none; border: none; color: white; font-size: 18px; cursor: pointer; padding: 0; margin-left: 8px;">
                    <i class="bi bi-x"></i>
                </button>
            </div>
        `;
        
        // إضافة CSS للأنيميشن
        if (!document.getElementById('notification-styles')) {
            const style = document.createElement('style');
            style.id = 'notification-styles';
            style.textContent = `
                @keyframes slideInRight {
                    from { transform: translateX(100%); opacity: 0; }
                    to { transform: translateX(0); opacity: 1; }
                }
                @keyframes slideOutRight {
                    from { transform: translateX(0); opacity: 1; }
                    to { transform: translateX(100%); opacity: 0; }
                }
                .notification-popup {
                    transition: all 0.3s ease;
                }
            `;
            document.head.appendChild(style);
        }
        
        // إضافة popup إلى الصفحة
        document.body.appendChild(popup);
        
        // إزالة تلقائية بعد 5 ثوان
        setTimeout(() => {
            if (popup.parentElement) {
                popup.style.animation = 'slideOutRight 0.3s ease-in';
                setTimeout(() => {
                    if (popup.parentElement) {
                        popup.remove();
                    }
                }, 300);
            }
        }, 5000);
    };
    
    // عرض رسالة في قسم قائمة الشراء
    window.showPurchaseListMessage = function(message, type = 'info') {
        let alertClass, iconClass;
        
        switch(type) {
            case 'error':
                alertClass = 'alert-danger';
                iconClass = 'bi-exclamation-triangle-fill';
                break;
            case 'warning':
                alertClass = 'alert-warning';
                iconClass = 'bi-exclamation-triangle-fill';
                break;
            case 'success':
                alertClass = 'alert-success';
                iconClass = 'bi-check-circle-fill';
                break;
            default:
                alertClass = 'alert-info';
                iconClass = 'bi-info-circle';
        }
        
        const messagesContainer = document.getElementById('purchaseListMessages');
        messagesContainer.innerHTML = `
            <div class="alert ${alertClass} alert-dismissible fade show" role="alert">
                <i class="bi ${iconClass} me-2"></i>
                ${message}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        `;
        
        // إخفاء الرسالة تلقائياً بعد 3 ثوان
        setTimeout(() => {
            const alert = messagesContainer.querySelector('.alert');
            if (alert) {
                alert.classList.remove('show');
                setTimeout(() => {
                    messagesContainer.innerHTML = '';
                }, 300);
            }
        }, 3000);
    }
    
    // عرض القائمة الموجودة
    window.viewExistingList = function(listId) {
        // يمكن توجيه المستخدم إلى صفحة عرض القائمة
        window.open(`lists.php?id=${listId}`, '_blank');
    };
    
    // إنشاء كشف جديد بنفس الرقم
    window.createNewWithSameNumber = function(kashfNumber) {
        if (confirm(`هل تريد إنشاء كشف جديد برقم ${kashfNumber}؟\n\nتحذير: هذا الرقم مستخدم في قائمة سابقة`)) {
            // يمكن توجيه المستخدم إلى صفحة إنشاء قائمة جديدة
            showMessage('سيتم توجيهك إلى صفحة إنشاء قائمة جديدة', 'info');
            // window.location.href = `new_purchase_list.php?kashf_number=${kashfNumber}`;
        }
    };
    
    // إنشاء كشف جديد
    window.createNewReceipt = function(kashfNumber) {
        // التحقق من وجود تفاصيل الكشف
        const detailsContainer = document.getElementById('receipt-details-container');
        const hasDetails = detailsContainer && detailsContainer.querySelector('.receipt-details-content');
        
        if (hasDetails) {
            // عرض رسالة تأكيد مع تفاصيل الكشف
            const summary = extractReceiptSummary();
            const message = `
                سيتم إنشاء قائمة شراء جديدة من الكشف رقم ${kashfNumber}
                ${summary ? `\n\nملخص الكشف:\n- المبلغ الكلي: ${summary.total_amount} د.ع\n- عدد العناصر: ${summary.items_count}` : ''}
            `;
            
            if (confirm(message)) {
                showMessage('سيتم توجيهك إلى صفحة إنشاء القائمة مع بيانات الكشف', 'success');
                // يمكن توجيه المستخدم إلى صفحة إنشاء قائمة جديدة مع البيانات
                // window.location.href = `new_purchase_list.php?kashf_number=${kashfNumber}&auto_fill=true`;
            }
        } else {
            showMessage(`سيتم إنشاء كشف جديد برقم ${kashfNumber}`, 'success');
            // يمكن توجيه المستخدم إلى صفحة إنشاء قائمة جديدة
            // window.location.href = `new_purchase_list.php?kashf_number=${kashfNumber}`;
        }
    };
    
    // استخراج ملخص الكشف من التفاصيل المحملة
    function extractReceiptSummary() {
        const detailsContainer = document.getElementById('receipt-details-container');
        if (!detailsContainer) return null;
        
        const summaryCard = detailsContainer.querySelector('.card-body');
        if (!summaryCard) return null;
        
        const totalAmount = summaryCard.querySelector('strong.text-primary')?.textContent || '0';
        const itemsCount = summaryCard.querySelector('strong.text-info')?.textContent || '0';
        
        return {
            total_amount: totalAmount,
            items_count: itemsCount
        };
    }
    
    // مسح البحث والعودة للحالة الأولى
    window.clearSearch = function() {
        searchInput.value = '';
        searchResults.innerHTML = `
            <div class="text-center text-muted py-4">
                <i class="bi bi-file-earmark-text display-4 mb-3"></i>
                <h6>إدارة كشوفات</h6>
                <p>ابحث عن رقم الكشف لبدء العمل - النظام جاهز لخدمتك!</p>
            </div>
        `;
    };
    
    // تحديث حقول القائمة الجديدة
    function updateListFields(receiptNumber, summary, clientName) {
        // تحديث رقم القائمة
        document.getElementById('listNumber').value = receiptNumber;
        
        // تحديث المبلغ الصافي
        document.getElementById('netAmountDisplay').textContent = summary.net_amount || '0 د.ع';
        
        // تحديث اسم العميل
        document.getElementById('clientNameDisplay').textContent = clientName || 'غير محدد';
        
        // تحديث الأرباح بعد تحديث المبلغ الصافي
        updateSummary();
        
        // إزالة readonly من حقل رقم القائمة إذا لم يكن هناك رقم كشف
        if (!receiptNumber || receiptNumber === '') {
            document.getElementById('listNumber').readOnly = false;
            document.getElementById('listNumber').placeholder = 'رقم القائمة (سيتم توليد رقم تلقائي)';
        }
    }
    
    // متغيرات قائمة الشراء مع معرف فريد لمنع الكاش
    const sessionId = Date.now() + '_' + Math.random().toString(36).substr(2, 9);
    let productsList = [];
    let productCounter = 0;
    let recentProducts = []; // آخر المنتجات المضافة
    
    // إعدادات التحميل الذكي للمنتجات
    const productLoadSettings = {
        totalProducts: <?php echo $product_count; ?>,
        loadInBackground: <?php echo $load_in_background ? 'true' : 'false'; ?>,
        initialProducts: <?php echo json_encode($products_available, JSON_UNESCAPED_UNICODE); ?>
    };
    
    let allProducts = [];
    let isProductsLoaded = false;
    let backgroundUpdateInterval = null;
    let lastUpdateTime = Date.now();
    
    // تحميل ذكي للمنتجات
    if (productLoadSettings.loadInBackground) {
        console.log('🔄 التحميل في الخلفية مفعل -', productLoadSettings.totalProducts, 'منتج');
        allProducts = []; // البداية بقائمة فارغة
        loadProductsInBackground(); // تحميل في الخلفية
    } else {
        console.log('⚡ التحميل المباشر مفعل -', productLoadSettings.totalProducts, 'منتج');
        allProducts = productLoadSettings.initialProducts || [];
        isProductsLoaded = true;
        
        // إضافة معرف فريد لكل منتج
        allProducts = allProducts.map((product, index) => ({
            ...product,
            sessionIndex: sessionId + '_' + index,
            loadTime: Date.now()
        }));
        
        console.log('✅ تم تحميل', allProducts.length, 'منتج مباشرة في', new Date().toLocaleTimeString());
        
        // تحديث العداد المعروض للمستخدم
        updateProductCountDisplay();
    }
    
    // تهيئة الجدول عند تحميل الصفحة
    updateProductsTable();
    
    // تهيئة الاقتراحات مباشرة أو انتظار التحميل في الخلفية
    if (productLoadSettings.loadInBackground) {
        console.log('⏳ انتظار التحميل في الخلفية...');
        // لا نفعل شيء هنا - ستتم التهيئة بعد اكتمال التحميل
    } else {
        initializeProductSuggestions();
    }
    
    // لا حاجة لـ AJAX - البيانات محملة مباشرة!
    // loadAllProducts(); // معطلة - البيانات محملة أعلاه
    
    // لا حاجة لتحديث في الخلفية - البيانات ثابتة في الصفحة
    // startBackgroundUpdate(); // معطلة لحل مشاكل الكاش
    
    // البيانات محملة مباشرة - لا حاجة لمراقبة الصفحة
    console.log('البيانات محملة مباشرة في الصفحة - تم تجنب جميع مشاكل الكاش!');
    
    // دالة تهيئة الاقتراحات من البيانات المحملة مباشرة
    function initializeProductSuggestions() {
        console.log('تهيئة اقتراحات المنتجات من البيانات المحملة...');
        
        if (allProducts && allProducts.length > 0) {
            // إنشاء قائمة بمنتجات كاملة مع الأسعار للتمييز
            const productObjects = allProducts.map(product => ({
                name: product.name,
                display_name: product.name + (product.price && product.price > 0 ? ' (' + Math.round(product.price) + ' د.ع)' : ''),
                id: product.id,
                price: product.price || 0
            }));
            
            // تحديث الاقتراحات
            updateProductSuggestions(productObjects);
            
            // فحص عينة من الأسعار للتأكد - تشخيص مفصل
            const sampleProducts = allProducts.slice(0, 3);
            console.log('🔍 عينة مفصلة من المنتجات مع جميع الحقول:', sampleProducts.map(p => ({
                name: p.name,
                warehouse_purchase_price: p.warehouse_purchase_price,
                purchase_price: p.purchase_price,
                price: p.price,
                type: p.product_type,
                id: p.id,
                all_fields: Object.keys(p)
            })));
            
            // عرض رسالة نجاح
            showPurchaseListMessage(`تم تحميل ${allProducts.length} منتج مع الأسعار بنجاح`, 'success');
            
            console.log('✅ تم تهيئة', allProducts.length, 'منتج مع أسعار للبحث والاقتراحات');
            
            // تحديث العداد المعروض للمستخدم
            updateProductCountDisplay();
        } else {
            console.warn('لا توجد منتجات لتحميلها');
            showPurchaseListMessage('لا توجد منتجات متاحة', 'warning');
            loadDefaultSuggestions();
        }
    }
    
    // دالة تحديث العداد المعروض للمستخدم
    function updateProductCountDisplay() {
        const loadedCount = allProducts ? allProducts.length : 0;
        const totalItemsElement = document.getElementById('totalItems');
        const totalItemsDisplayElement = document.getElementById('totalItemsDisplay');
        
        if (totalItemsElement) {
            totalItemsElement.textContent = loadedCount;
        }
        if (totalItemsDisplayElement) {
            totalItemsDisplayElement.textContent = loadedCount;
        }
        
        console.log('📊 تم تحديث العداد المعروض:', loadedCount, 'منتج');
        console.log('📊 العناصر المحدثة:', {
            totalItems: totalItemsElement ? totalItemsElement.textContent : 'غير موجود',
            totalItemsDisplay: totalItemsDisplayElement ? totalItemsDisplayElement.textContent : 'غير موجود'
        });
    }
    
    // دالة التحميل الذكي في الخلفية للقوائم الكبيرة
    function loadProductsInBackground() {
        if (isProductsLoaded) return; // تجنب التحميل المتكرر
        
        console.log('🚀 بدء التحميل في الخلفية...');
        showPurchaseListMessage('جاري تحميل المنتجات والأسعار في الخلفية...', 'info');
        
        // استخدام API محسن مع منع الكاش
        fetch(`api_get_products.php?t=${Date.now()}&session=${sessionId}`, {
            headers: {
                'Cache-Control': 'no-cache',
                'Pragma': 'no-cache'
            }
        })
        .then(response => {
            if (!response.ok) throw new Error('فشل في الاتصال');
            return response.json();
        })
        .then(data => {
            if (data.success && data.products) {
                allProducts = data.products.map((product, index) => ({
                    ...product,
                    sessionIndex: sessionId + '_' + index,
                    loadTime: Date.now()
                }));
                
                isProductsLoaded = true;
                lastUpdateTime = Date.now();
                
                // تهيئة الاقتراحات
                initializeProductSuggestions();
                
                // فحص عينة من البيانات المحملة في الخلفية
                const sampleBackgroundProducts = allProducts.slice(0, 2);
                console.log('عينة من المنتجات المحملة في الخلفية:', sampleBackgroundProducts.map(p => ({
                    name: p.name,
                    price: p.purchase_price || p.warehouse_purchase_price,
                    type: p.product_type
                })));
                
                console.log('✅ تم تحميل', allProducts.length, 'منتج مع أسعار في الخلفية');
                showPurchaseListMessage(`تم تحميل ${allProducts.length} منتج مع الأسعار بنجاح`, 'success');
                
                // تحديث العداد المعروض للمستخدم
                updateProductCountDisplay();
            } else {
                throw new Error(data.message || 'فشل في جلب البيانات');
            }
        })
        .catch(error => {
            console.error('❌ خطأ في التحميل:', error);
            showPurchaseListMessage('فشل في تحميل المنتجات: ' + error.message, 'error');
            loadDefaultSuggestions();
        });
    }
    
    // ===== بداية دوال إدارة قائمة الشراء =====
    
    // دالة تحميل اقتراحات المنتجات (القديمة - للاحتياط)
    function loadProductSuggestions() {
        // محاولة جلب الاقتراحات من API مخصص
        fetch('api_search_products.php?action=get_suggestions')
            .then(response => response.json())
            .then(data => {
                if (data.success && data.products) {
                    const suggestions = data.products.map(product => product.name);
                    updateProductSuggestions(suggestions);
                } else {
                    // استخدام الاقتراحات الافتراضية
                    loadDefaultSuggestions();
                }
            })
            .catch(error => {
                console.log('خطأ في جلب الاقتراحات:', error);
                // استخدام الاقتراحات الافتراضية
                loadDefaultSuggestions();
            });
    }
    
    // دالة تحميل الاقتراحات الافتراضية
    function loadDefaultSuggestions() {
        const defaultSuggestions = [
            'هبي', 'منتج 1', 'منتج 2', 'منتج 3', 'منتج 4', 'منتج 5',
            'منتج جديد', 'منتج خاص', 'منتج عادي', 'منتج مميز'
        ];
        updateProductSuggestions(defaultSuggestions);
    }
    
    // دالة تحديث اقتراحات المنتجات
    function updateProductSuggestions(suggestions) {
        console.log('updateProductSuggestions تم استدعاؤها مع:', suggestions.length, 'اقتراح');
        
        const datalist = document.getElementById('productSuggestions');
        if (!datalist) {
            console.error('عنصر productSuggestions غير موجود!');
            return;
        }
        
        datalist.innerHTML = '';
        
        // إذا كانت الاقتراحات تحتوي على كائنات (display_name)، استخدمها مباشرة
        if (suggestions.length > 0 && typeof suggestions[0] === 'object' && suggestions[0].display_name) {
            suggestions.forEach(suggestion => {
                const option = document.createElement('option');
                option.value = suggestion.display_name;
                option.dataset.productName = suggestion.name;
                option.dataset.productId = suggestion.id;
                option.dataset.productPrice = suggestion.price;
                datalist.appendChild(option);
            });
        } else {
            // إذا كانت الاقتراحات نصوص عادية، استخدم الطريقة القديمة
            const uniqueSuggestions = [...new Set(suggestions)].sort();
            console.log('الاقتراحات الفريدة:', uniqueSuggestions.length);
            
            uniqueSuggestions.forEach(suggestion => {
                const option = document.createElement('option');
                option.value = suggestion;
                option.dataset.productName = suggestion;
                datalist.appendChild(option);
            });
        }
        
        console.log(`تم تحميل ${suggestions.length} اقتراح للمنتجات في datalist`);
        console.log('محتوى datalist الآن:', datalist.innerHTML.length > 0 ? 'موجود' : 'فارغ');
        
        // إظهار رسالة نجاح إذا كانت هناك اقتراحات
        if (suggestions.length > 0) {
            showPurchaseListMessage(`تم العثور على ${suggestions.length} منتج`, 'success');
        }
    }
    
    // دالة تحديد السعر تلقائياً - محسنة للأسعار في الخلفية
    function autoFillProductPrice(productName) {
        if (!isProductsLoaded || allProducts.length === 0) {
            console.log('⏳ المنتجات لا تزال قيد التحميل...');
            return;
        }
        
        // البحث عن المنتج المطابق - إذا كان الاسم يحتوي على السعر، استخرجه
        let searchName = productName;
        let extractedPrice = null;
        
        // إذا كان الاسم يحتوي على السعر بين قوسين، استخرجه
        const priceMatch = productName.match(/\((\d+(?:\.\d+)?)\s*د\.ع\)/);
        if (priceMatch) {
            extractedPrice = parseFloat(priceMatch[1]);
            searchName = productName.replace(/\s*\(\d+(?:\.\d+)?\s*د\.ع\)/, '').trim();
        }
        
        // البحث عن المنتج المطابق
        const product = allProducts.find(p => p.name === searchName);
        
        if (product) {
            console.log('🔍 المنتج الموجود:', product);
            
            const priceInput = document.getElementById('productPrice');
            
            // استخدام السعر المستخرج أو البحث عن السعر في البيانات
            const productPrice = extractedPrice || product.warehouse_purchase_price || product.purchase_price || product.price;
            
            console.log('🔍 فحص الأسعار:', {
                warehouse_purchase_price: product.warehouse_purchase_price,
                purchase_price: product.purchase_price,
                price: product.price,
                selected_price: productPrice
            });
            
            if (productPrice && productPrice > 0) {
                // ملء السعر فوراً من البيانات المحملة
                priceInput.value = productPrice;
                
                // تحديث حقل اسم المنتج ليعرض الاسم الأصلي بدون السعر
                const productNameInput = document.getElementById('productName');
                if (productNameInput && searchName !== productName) {
                    productNameInput.value = searchName;
                }
                
                // رسالة تشخيصية لإظهار مصدر السعر
                console.log(`💰 تم ملء السعر لـ "${searchName}": ${productPrice} (${product.product_type})`);
                
                // تأثير بصري فوري (أخضر للنجاح)
                priceInput.style.backgroundColor = '#d4edda';
                priceInput.style.borderColor = '#28a745';
                priceInput.style.color = '#155724';
                priceInput.style.transition = 'all 0.3s ease';
                
                // إزالة التأثير بعد ثانية واحدة
                setTimeout(() => {
                    priceInput.style.backgroundColor = 'var(--bg-secondary)';
                    priceInput.style.borderColor = 'var(--border-light)';
                    priceInput.style.color = 'var(--text-dark)';
                    priceInput.style.transition = '';
                }, 1000);
                
                return; // انتهاء الدالة هنا
            } else {
                console.log(`⚠️ المنتج "${productName}" موجود لكن بدون سعر`);
            }
        } else {
            console.log(`❌ المنتج "${productName}" غير موجود في البيانات المحملة`);
        }
        
        // إذا لم يكن السعر متوفراً
        const priceInput = document.getElementById('productPrice');
        priceInput.style.backgroundColor = '#fff3cd';
        priceInput.style.borderColor = '#ffc107';
        priceInput.style.color = '#856404';
        priceInput.style.transition = 'all 0.3s ease';
        priceInput.placeholder = 'السعر غير متوفر';
        
        setTimeout(() => {
            priceInput.style.backgroundColor = '#f8f9fa';
            priceInput.style.borderColor = '#ced4da';
            priceInput.style.color = '#6c757d';
            priceInput.style.transition = '';
            priceInput.value = '';
        }, 2000);
    }
    
    // إضافة منتج جديد
    window.addProduct = function() {
        const productName = document.getElementById('productName').value.trim();
        const quantityInput = document.getElementById('productQuantity').value;
        const priceInput = document.getElementById('productPrice').value;
        
        // تنظيف القيم وتحويلها إلى أرقام
        const cleanQuantityInput = quantityInput.toString().trim();
        const cleanPriceInput = priceInput.toString().trim().replace(/,/g, '');
        
        const quantity = parseFloat(cleanQuantityInput);
        const price = parseFloat(cleanPriceInput);
        
        // التحقق من صحة البيانات
        if (!productName) {
            showPurchaseListMessage('يرجى إدخال اسم المنتج', 'warning');
            document.getElementById('productName').focus();
            return;
        }
        
        // التحقق من أن اسم المنتج موجود في الاقتراحات أو السماح بإدخال منتج جديد
        const isValidProduct = allProducts.some(product => 
            product.name.toLowerCase() === productName.toLowerCase()
        );
        
        if (!isValidProduct && productName.length < 3) {
            showPurchaseListMessage('يرجى إدخال اسم منتج صحيح (3 أحرف على الأقل)', 'warning');
            document.getElementById('productName').focus();
            return;
        }
        
        if (!cleanQuantityInput || isNaN(quantity) || quantity <= 0) {
            showPurchaseListMessage('يرجى إدخال كمية صحيحة (رقم أكبر من 0)', 'warning');
            document.getElementById('productQuantity').focus();
            return;
        }
        
        // التحقق من أن السعر محدد
        if (!cleanPriceInput || isNaN(price) || price <= 0) {
            showPurchaseListMessage('يرجى إدخال سعر صحيح (رقم أكبر من 0)', 'warning');
            document.getElementById('productPrice').focus();
            return;
        }
        
        // التحقق من وجود منتج بنفس الاسم في القائمة
        const existingProduct = productsList.find(p => p.name.toLowerCase() === productName.toLowerCase());
        if (existingProduct) {
            // إذا كان المنتج موجود، تحديث الكمية والسعر
            existingProduct.quantity += quantity;
            existingProduct.price = price; // تحديث السعر إلى السعر الجديد
            existingProduct.total = existingProduct.quantity * existingProduct.price;
            
        // إضافة المنتج المحدث إلى آخر المنتجات المضافة مع الكمية المضافة فقط
        const updatedProduct = {
            ...existingProduct,
            addedQuantity: quantity // الكمية المضافة فقط
        };
        recentProducts.push(updatedProduct);
            
            // الاحتفاظ بآخر 5 منتجات فقط
            if (recentProducts.length > 5) {
                recentProducts = recentProducts.slice(-5);
            }
            
            updateProductsTable();
            clearProductInputs();
            
            showPurchaseListMessage(`تم تحديث "${productName}" - الكمية: ${existingProduct.quantity}, السعر: ${price} د.ع`, 'success');
            return;
        }
        
        // إضافة المنتج الجديد للقائمة
        const product = {
            id: ++productCounter,
            name: productName,
            quantity: quantity,
            price: price,
            total: quantity * price
        };
        
        productsList.push(product);
        
        // إضافة المنتج إلى آخر المنتجات المضافة
        recentProducts.push(product);
        
        // الاحتفاظ بآخر 5 منتجات فقط
        if (recentProducts.length > 5) {
            recentProducts = recentProducts.slice(-5);
        }
        
        // تحديث الجدول
        updateProductsTable();
        
        // مسح الحقول
        clearProductInputs();
        
        // إظهار رسالة نجاح
        showPurchaseListMessage(`تم إضافة "${productName}" بنجاح`, 'success');
    };
    
    // مسح حقول إدخال المنتج
    function clearProductInputs() {
        document.getElementById('productName').value = '';
        document.getElementById('productQuantity').value = '1';
        document.getElementById('productPrice').value = '';
        document.getElementById('selectedProductId').value = '';
        
        // إعادة تعيين حقل السعر إلى حالته الافتراضية
        const priceInput = document.getElementById('productPrice');
        priceInput.value = '';
        priceInput.placeholder = 'سيتم تحديد السعر تلقائياً';
        priceInput.style.backgroundColor = '#f8f9fa';
        priceInput.style.borderColor = '#ced4da';
        priceInput.style.color = '#6c757d';
        
        document.getElementById('productName').focus();
        
        // إزالة أي رسائل سابقة
        const messagesDiv = document.getElementById('purchaseListMessages');
        if (messagesDiv) {
            messagesDiv.innerHTML = '';
        }
    }
    
    // تحديث جدول المنتجات
    function updateProductsTable() {
        const tbody = document.getElementById('productsTableBody');
        
        if (productsList.length === 0) {
            tbody.innerHTML = `
                <tr class="text-center text-muted">
                    <td colspan="6" class="py-5">
                        <div class="d-flex flex-column align-items-center justify-content-center">
                            <i class="bi bi-cart display-4 mb-3 text-muted"></i>
                            <h6 class="mb-2">لا توجد منتجات في القائمة</h6>
                            <p class="mb-0 text-muted">أضف منتجات جديدة لبدء إنشاء قائمة الشراء</p>
                        </div>
                    </td>
                </tr>
            `;
            updateSummary();
            return;
        }
        
        let html = '';
        productsList.forEach((product, index) => {
            html += `
                <tr data-product-id="${product.id}">
                    <td class="text-center">${index + 1}</td>
                    <td>${product.name}</td>
                    <td class="text-center">${product.quantity}</td>
                    <td class="text-center">${product.price.toLocaleString('en-US')} د.ع</td>
                    <td class="text-center fw-bold text-primary">${product.total.toLocaleString('en-US')} د.ع</td>
                    <td class="text-center">
                        <div class="action-buttons">
                            <button class="btn btn-outline-warning btn-sm" onclick="editProduct(${product.id})" title="تعديل">
                                <i class="bi bi-pencil"></i>
                            </button>
                            <button class="btn btn-outline-danger btn-sm" onclick="removeProduct(${product.id})" title="حذف">
                                <i class="bi bi-trash"></i>
                            </button>
                        </div>
                    </td>
                </tr>
            `;
        });
        
        tbody.innerHTML = html;
        
        // إزالة التكرارات قبل تحديث الملخص
        removeDuplicates();
        
        // تحديث الملخص
        updateSummary();
        
        // تحديث آخر المنتجات المضافة
        updateRecentProducts();
    }
    
    // دالة إزالة التكرارات
    function removeDuplicates() {
        const uniqueProducts = [];
        const seenNames = new Set();
        
        productsList.forEach(product => {
            const nameKey = product.name.toLowerCase();
            if (!seenNames.has(nameKey)) {
                seenNames.add(nameKey);
                uniqueProducts.push(product);
            } else {
                // إذا كان المنتج موجود، دمج الكميات
                const existingProduct = uniqueProducts.find(p => p.name.toLowerCase() === nameKey);
                if (existingProduct) {
                    existingProduct.quantity += product.quantity;
                    existingProduct.total = existingProduct.quantity * existingProduct.price;
                }
            }
        });
        
        productsList = uniqueProducts;
    }
    
    // دالة تحديث آخر المنتجات المضافة
    function updateRecentProducts() {
        const recentProductsList = document.getElementById('recentProductsList');
        
        if (recentProducts.length === 0) {
            recentProductsList.innerHTML = `
                <div class="text-center py-3">
                    <i class="bi bi-inbox fs-4 d-block mb-2"></i>
                    <small>لم يتم إضافة منتجات بعد</small>
                </div>
            `;
            return;
        }
        
        let html = '';
        // عرض منتج واحد فقط (آخر منتج)
        const lastProduct = recentProducts[recentProducts.length - 1];
        if (lastProduct) {
            html += `
                <div class="d-flex justify-content-between align-items-center py-1">
                    <div class="d-flex align-items-center">
                        <span class="badge bg-primary me-2" style="font-size: 0.6rem; padding: 0.2rem 0.4rem;">1</span>
                        <div>
                            <div class="fw-bold" style="font-size: 0.7rem;">${lastProduct.name}</div>
                            <div class="text-muted" style="font-size: 0.6rem;">الكمية: ${lastProduct.addedQuantity || lastProduct.quantity}</div>
                        </div>
                    </div>
                        <div class="text-end">
                            <div class="fw-bold text-success" style="font-size: 0.7rem;">${lastProduct.price.toLocaleString('en-US')} د.ع</div>
                            <div class="text-muted" style="font-size: 0.6rem;">الإجمالي: ${((lastProduct.addedQuantity || lastProduct.quantity) * lastProduct.price).toLocaleString('en-US')} د.ع</div>
                        </div>
                </div>
            `;
        }
        
        recentProductsList.innerHTML = html;
    }
    
    // تحديث ملخص المجموع
    function updateSummary() {
        const totalItems = productsList.length;
        const totalAmount = productsList.reduce((sum, product) => sum + product.total, 0);
        
        document.getElementById('totalItems').textContent = totalItems;
        document.getElementById('totalAmount').textContent = `${totalAmount.toLocaleString('en-US')} د.ع`;
        
        // تحديث ملخص المجموع أسفل القسمين
        document.getElementById('totalItemsDisplay').textContent = totalItems;
        document.getElementById('totalAmountDisplay').textContent = `${totalAmount.toLocaleString('en-US')} د.ع`;
        
        // حساب الأرباح (المبلغ الصافي - المجموع الكلي)
        const netAmountText = document.getElementById('netAmountDisplay').textContent;
        const netAmount = parseFloat(netAmountText.replace(/[^\d.-]/g, '')) || 0;
        const profit = netAmount - totalAmount;
        
        document.getElementById('profitDisplay').textContent = `${profit.toLocaleString('en-US')} د.ع`;
        
        // تغيير لون الأرباح حسب القيمة
        const profitElement = document.getElementById('profitDisplay');
        if (profit > 0) {
            profitElement.className = 'h6 mb-0 text-success';
        } else if (profit < 0) {
            profitElement.className = 'h6 mb-0 text-danger';
        } else {
            profitElement.className = 'h6 mb-0 text-warning';
        }
    }
    
    // حذف منتج
    window.removeProduct = function(productId) {
        const product = productsList.find(p => p.id === productId);
        if (!product) return;
        
        const productName = product.name;
        const confirmMessage = `هل أنت متأكد من حذف المنتج "${productName}"؟\n\nهذا الإجراء لا يمكن التراجع عنه.`;
        
        if (confirm(confirmMessage)) {
            productsList = productsList.filter(product => product.id !== productId);
            updateProductsTable();
            showPurchaseListMessage(`تم حذف المنتج "${productName}" بنجاح`, 'success');
        }
    };
    
    // تعديل منتج
    window.editProduct = function(productId) {
        const product = productsList.find(p => p.id === productId);
        if (!product) return;
        
        // ملء الحقول بالبيانات الحالية
        document.getElementById('productName').value = product.name;
        document.getElementById('productQuantity').value = product.quantity;
        document.getElementById('productPrice').value = product.price;
        document.getElementById('selectedProductId').value = '';
        
        // حذف المنتج من القائمة مؤقتاً
        productsList = productsList.filter(p => p.id !== productId);
        updateProductsTable();
        
        // إزالة أي رسائل سابقة
        const messagesDiv = document.getElementById('purchaseListMessages');
        if (messagesDiv) {
            messagesDiv.innerHTML = '';
        }
        
        // التركيز على حقل اسم المنتج
        document.getElementById('productName').focus();
        
        showPurchaseListMessage('تم تحميل بيانات المنتج للتعديل', 'info');
    };
    
    
    // إضافة منتج عند الضغط على Enter
    document.getElementById('productName').addEventListener('keypress', function(e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            // الانتقال إلى حقل الكمية وتحديد النص
            const quantityInput = document.getElementById('productQuantity');
            quantityInput.focus();
            quantityInput.select();
        }
    });
    
    document.getElementById('productQuantity').addEventListener('keypress', function(e) {
        if (e.key === 'Enter') {
            addProduct();
        }
    });
    
    document.getElementById('productPrice').addEventListener('keypress', function(e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            // الانتقال إلى حقل الكمية وتحديد النص
            const quantityInput = document.getElementById('productQuantity');
            quantityInput.focus();
            quantityInput.select();
        }
    });
    
    // تحديد السعر تلقائياً عند اختيار المنتج
    document.getElementById('productName').addEventListener('change', function(e) {
        const selectedProductName = e.target.value.trim();
        if (selectedProductName) {
            // ملء السعر فوراً
            autoFillProductPrice(selectedProductName);
            
            // الانتقال التلقائي إلى حقل الكمية
            setTimeout(() => {
                document.getElementById('productQuantity').focus();
            }, 300);
            
            // البيانات محملة مباشرة - لا حاجة لتحديث في الخلفية
            console.log('تم اختيار المنتج:', selectedProductName);
        }
    });
    
    // متغير لتخزين timer البحث
    let searchTimeout;
    
    // تحسين الاقتراحات الذكية
    document.getElementById('productName').addEventListener('input', function(e) {
        const inputValue = e.target.value.trim();
        
        // البيانات محملة مباشرة - لا حاجة لإيقاف تحديث
        console.log('البحث في المنتجات:', inputValue);
        
        // إلغاء البحث السابق
        if (searchTimeout) {
            clearTimeout(searchTimeout);
        }
        
        // البحث فقط إذا كان النص أطول من حرفين
        if (inputValue.length >= 2) {
            // تأخير البحث لمدة 100ms لتجنب الطلبات المتكررة
            searchTimeout = setTimeout(() => {
                searchProducts(inputValue);
                
                // محاولة ملء السعر إذا كان هناك تطابق تام
                const exactMatch = allProducts.find(p => p.name === inputValue);
                if (exactMatch) {
                    // ملء السعر فوراً من البيانات المحلية
                    if (exactMatch.price && exactMatch.price > 0) {
                        const priceInput = document.getElementById('productPrice');
                        priceInput.value = exactMatch.price;
                        
                        // تأثير بصري فوري
                        priceInput.style.backgroundColor = '#d4edda';
                        priceInput.style.borderColor = '#28a745';
                        priceInput.style.color = '#155724';
                        priceInput.style.transition = 'all 0.2s ease';
                        
                        setTimeout(() => {
                            priceInput.style.backgroundColor = '#f8f9fa';
                            priceInput.style.borderColor = '#ced4da';
                            priceInput.style.color = '#6c757d';
                            priceInput.style.transition = '';
                        }, 500);
                    } else {
                        autoFillProductPrice(inputValue);
                    }
                }
                
                // البيانات محملة مباشرة - لا حاجة لتحديث في الخلفية
                console.log('البحث مكتمل:', inputValue);
            }, 100); // تقليل وقت البحث إلى 100ms
        } else if (inputValue.length === 0) {
            // إذا كان الحقل فارغ، إعادة تحميل جميع الاقتراحات من البيانات المحلية
            if (allProducts && allProducts.length > 0) {
                updateProductSuggestions(allProducts.map(p => p.name));
            }
        } else if (inputValue.length === 1) {
            // محاولة ملء السعر عند كتابة حرف واحد إذا كان هناك تطابق
            const exactMatch = allProducts.find(p => p.name === inputValue);
            if (exactMatch) {
                // ملء السعر فوراً من البيانات المحلية
                if (exactMatch.price && exactMatch.price > 0) {
                    const priceInput = document.getElementById('productPrice');
                    priceInput.value = exactMatch.price;
                    
                    // تأثير بصري فوري
                    priceInput.style.backgroundColor = '#d4edda';
                    priceInput.style.borderColor = '#28a745';
                    priceInput.style.color = '#155724';
                    priceInput.style.transition = 'all 0.2s ease';
                    
                    setTimeout(() => {
                        priceInput.style.backgroundColor = '#f8f9fa';
                        priceInput.style.borderColor = '#ced4da';
                        priceInput.style.color = '#6c757d';
                        priceInput.style.transition = '';
                    }, 500);
                } else {
                    autoFillProductPrice(inputValue);
                }
            }
        }
    });
    
    // منع إدخال قيم فارغة في حقل اسم المنتج
    document.getElementById('productName').addEventListener('blur', function(e) {
        const inputValue = e.target.value.trim();
        
        if (inputValue.length > 0) {
            // التحقق من أن القيمة موجودة في الاقتراحات
            const isValidProduct = allProducts.some(product => 
                product.name.toLowerCase() === inputValue.toLowerCase()
            );
            
            if (!isValidProduct) {
                showPurchaseListMessage('يرجى إدخال اسم منتج صحيح', 'warning');
                e.target.value = '';
                e.target.focus();
            }
        }
    });
    
    // دالة البحث البسيطة والسريعة - تعمل على البيانات المحملة مع التحميل الذكي
    function searchProducts(searchTerm) {
        // التحقق من حالة التحميل
        if (!isProductsLoaded) {
            showPurchaseListMessage('المنتجات لا تزال قيد التحميل...', 'info');
            
            // إذا كان التحميل في الخلفية، ابدأه
            if (productLoadSettings.loadInBackground && !isProductsLoaded) {
                loadProductsInBackground();
            }
            return;
        }
        
        if (!allProducts || allProducts.length === 0) {
            showPurchaseListMessage('لا توجد منتجات للبحث فيها', 'warning');
            return;
        }
        
        const searchTermClean = searchTerm.toLowerCase().trim();
        
        // إذا كان البحث فارغ، أظهر جميع المنتجات
        if (!searchTermClean) {
            const allProductNames = allProducts.map(p => p.name);
            updateProductSuggestions(allProductNames);
            return;
        }
        
        // بحث بسيط وسريع
        const filteredProducts = allProducts.filter(product => {
            return product.name.toLowerCase().includes(searchTermClean);
        });
        
        // تحديث النتائج - إرسال كائنات كاملة بدلاً من الأسماء فقط
        const productObjects = filteredProducts.map(p => ({
            name: p.name,
            display_name: p.name + (p.price && p.price > 0 ? ' (' + Math.round(p.price) + ' د.ع)' : ''),
            id: p.id,
            price: p.price || 0
        }));
        updateProductSuggestions(productObjects);
        
        // عرض عدد النتائج
        if (typeof updateSearchResultsCount === 'function') {
            updateSearchResultsCount(filteredProducts.length, allProducts.length);
        }
        
        console.log(`البحث عن "${searchTerm}": ${filteredProducts.length} نتيجة من ${allProducts.length} منتج`);
    }
    
    // دالة حفظ القائمة
    window.savePurchaseList = function() {
        console.log('بدء حفظ القائمة...');
        
        // التحقق من وجود بيانات قبل الحفظ
        const productsTableBody = document.getElementById('productsTableBody');
        const hasItems = productsTableBody && productsTableBody.querySelectorAll('tr[data-product-id]').length > 0;
        const totalItems = parseInt(document.getElementById('totalItemsDisplay').textContent) || 0;
        
        console.log('التحقق من المنتجات:', {
            hasItems: hasItems,
            totalItems: totalItems,
            tableRows: productsTableBody ? productsTableBody.querySelectorAll('tr[data-product-id]').length : 0
        });
        
        if (!hasItems || totalItems === 0) {
            // إظهار popup notification
            showNotification('لا يمكن حفظ قائمة فارغة!', 'يرجى إضافة منتجات أولاً.', 'warning');
            return;
        }
        
        const saveBtn = document.getElementById('savePurchaseListBtn');
        const originalText = saveBtn.innerHTML;
        
        // إظهار مؤشر التحميل
        saveBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>جاري الحفظ...';
        saveBtn.disabled = true;
        
        // إظهار رسالة تحميل
        showPurchaseListMessage('جاري حفظ القائمة، يرجى الانتظار...', 'info');
        
        // جمع بيانات القائمة
        const purchaseListData = {
            list_number: document.getElementById('listNumber').value || generateListNumber(),
            client_name: document.getElementById('clientNameDisplay').textContent,
            net_amount: document.getElementById('netAmountDisplay').textContent,
            total_items: document.getElementById('totalItemsDisplay').textContent,
            total_amount: document.getElementById('totalAmountDisplay').textContent,
            profit: document.getElementById('profitDisplay').textContent,
            current_date: document.getElementById('currentDateDisplay').textContent,
            items: getPurchaseListItems(),
            created_at: new Date().toISOString()
        };
        
        console.log('بيانات القائمة:', purchaseListData);
        
        // إرسال البيانات إلى الخادم
        fetch('new_purchase_list.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({
                action: 'save_purchase_list',
                data: purchaseListData
            })
        })
        .then(response => {
            console.log('استجابة الخادم:', response);
            return response.text(); // قراءة النص أولاً
        })
        .then(text => {
            console.log('نص الاستجابة:', text);
            try {
                const data = JSON.parse(text);
                if (data.success) {
                    showNotification('تم الحفظ بنجاح!', 'تم حفظ القائمة بنجاح! رقم القائمة: ' + data.list_id, 'success');
                    
                    // إعادة تحميل الصفحة بعد 2 ثانية
                    setTimeout(() => {
                        window.location.reload();
                    }, 2000);
                } else {
                    showNotification('خطأ في الحفظ', 'خطأ في حفظ القائمة: ' + (data.message || 'خطأ غير معروف'), 'error');
                }
            } catch (e) {
                console.error('خطأ في تحليل JSON:', e);
                showNotification('خطأ في الاستجابة', 'خطأ في استجابة الخادم: ' + text, 'error');
            }
        })
        .catch(error => {
            console.error('خطأ في الحفظ:', error);
            showNotification('خطأ في الاتصال', 'خطأ في حفظ القائمة: ' + error.message, 'error');
        })
        .finally(() => {
            // إعادة تعيين الزر
            saveBtn.innerHTML = originalText;
            saveBtn.disabled = false;
        });
    }
    
    
    // دالة توليد رقم قائمة تلقائي
    window.generateListNumber = function() {
        const now = new Date();
        const timestamp = now.getFullYear().toString() + 
                         (now.getMonth() + 1).toString().padStart(2, '0') + 
                         now.getDate().toString().padStart(2, '0') + 
                         now.getHours().toString().padStart(2, '0') + 
                         now.getMinutes().toString().padStart(2, '0') + 
                         now.getSeconds().toString().padStart(2, '0');
        return 'LIST-' + timestamp;
    }
    
    // دالة جمع عناصر قائمة الشراء
    window.getPurchaseListItems = function() {
        const items = [];
        const productsTableBody = document.getElementById('productsTableBody');
        
        if (productsTableBody) {
            const itemElements = productsTableBody.querySelectorAll('tr[data-product-id]');
            
            itemElements.forEach((item, index) => {
                const productName = item.cells[1]?.textContent || '';
                const quantity = item.cells[2]?.textContent || '0';
                const price = item.cells[3]?.textContent || '0';
                const total = item.cells[4]?.textContent || '0';
                
                // تنظيف البيانات
                const cleanQuantity = parseInt(quantity) || 0;
                const cleanPrice = parseFloat(price.replace(/[^\d.-]/g, '')) || 0;
                const cleanTotal = parseFloat(total.replace(/[^\d.-]/g, '')) || 0;
                
                // التحقق من صحة البيانات
                if (productName && productName.trim() !== '' && 
                    cleanQuantity > 0 && 
                    cleanPrice > 0) {
                    items.push({
                        index: index + 1,
                        product_name: productName.trim(),
                        quantity: cleanQuantity,
                        price: cleanPrice,
                        total: cleanTotal
                    });
                }
            });
        }
        
        return items;
    }
    
    // دالة إعادة تعيين النموذج
    window.resetPurchaseList = function(showConfirm = true) {
        // طلب تأكيد من المستخدم فقط إذا كان الاستدعاء يدوي
        if (showConfirm && !confirm('هل أنت متأكد من إعادة تعيين القائمة؟ سيتم مسح جميع البيانات.')) {
            return;
        }
        
        // مسح قائمة الشراء
        const purchaseListContainer = document.getElementById('purchaseList');
        if (purchaseListContainer) {
            purchaseListContainer.innerHTML = '';
        }
        
        // إعادة تعيين الملخص
        document.getElementById('totalItemsDisplay').textContent = '0';
        document.getElementById('totalAmountDisplay').textContent = '0 د.ع';
        document.getElementById('profitDisplay').textContent = '0 د.ع';
        document.getElementById('clientNameDisplay').textContent = 'غير محدد';
        document.getElementById('netAmountDisplay').textContent = '0 د.ع';
        
        // إعادة تعيين رقم القائمة
        document.getElementById('listNumber').value = '';
        document.getElementById('listNumber').readOnly = false;
        document.getElementById('listNumber').placeholder = 'رقم القائمة (سيتم توليد رقم تلقائي)';
        
        // إعادة تعيين حقل البحث
        const searchInput = document.getElementById('productSearch');
        if (searchInput) {
            searchInput.value = '';
        }
    }
});
</script>

<style>
/* إضافة قواعد إضافية لضمان التصميم الداكن */
* {
    color: var(--text-dark) !important;
}

/* استثناءات للعناصر التي تحتاج ألوان خاصة */
.btn, .badge, .alert, .navbar-brand, .nav-link,
.card-header, .card-header *, .table thead th, .table thead * {
    color: inherit !important;
}

/* منع ظهور أي خلفيات بيضاء */
.bg-white, .background-white {
    background-color: var(--bg-card) !important;
}

/* إصلاح الـ form controls */
.form-control, .form-select, .form-check-input {
    background-color: var(--bg-secondary) !important;
    border-color: var(--border-light) !important;
    color: var(--text-dark) !important;
}

.form-control:focus, .form-select:focus {
    background-color: var(--bg-secondary) !important;
    border-color: var(--primary-blue) !important;
    box-shadow: 0 0 0 0.2rem rgba(108, 117, 125, 0.25) !important;
}

/* إصلاح الجداول */
.table {
    --bs-table-bg: var(--bg-card);
    --bs-table-striped-bg: rgba(255, 255, 255, 0.05);
    --bs-table-hover-bg: var(--bg-hover);
}

.table th, .table td {
    border-color: var(--border-light) !important;
}

/* إصلاح ألوان النصوص المحددة */
.text-light, .text-white {
    color: var(--text-dark) !important;
}

/* إصلاح البطاقات الملخصة */
.summary-card .fw-bold,
.summary-card .h6,
#totalItemsDisplay,
#totalAmountDisplay,
#profitDisplay {
    color: var(--text-dark) !important;
}

/* إصلاح border الثانوي */
.border-secondary {
    border-color: var(--border-medium) !important;
}

/* إضافة hover effects للبطاقات */
.summary-card:hover .fw-bold,
.summary-card:hover .h6 {
    color: var(--primary-blue) !important;
}

/* إصلاح عناصر items-section */
.items-section * {
    color: var(--text-dark) !important;
}

.items-header * {
    color: white !important;
}

.item-receipt {
    color: var(--primary-blue) !important;
}

.item-number {
    background: var(--primary-blue) !important;
    color: white !important;
}
</style>

<!-- ملف تحسين الأداء للأجهزة المحمولة مع منع الكاش -->
<script src="assets/js/mobile-performance.js?v=<?php echo time(); ?>"></script>

<?php include 'includes/footer.php'; ?>
