<?php
require_once 'includes/functions.php';
require_once 'config/database.php';

// التحقق من تسجيل الدخول
if (!isLoggedIn()) {
    redirect('login.php');
}

$pageTitle = 'تعديل القائمة';

// التحقق من وجود معرف القائمة
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    showMessage('معرف القائمة غير صحيح', 'error');
        redirect('lists.php');
}

$list_id = intval($_GET['id']);

try {
    $pdo = getDBConnection();
    
    // جلب بيانات القائمة
    $sql = "SELECT l.*, u.full_name as created_by_name 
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
    
    // جلب عناصر القائمة
    $sql = "SELECT * FROM list_items WHERE list_id = ? ORDER BY id";
            $stmt = $pdo->prepare($sql);
    $stmt->execute([$list_id]);
    $items = $stmt->fetchAll();
    
    // معالجة تحديث معلومات القائمة
    if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] == 'update_list') {
        $name = sanitize($_POST['name']);
        $description = sanitize($_POST['description']);
        $client_name = sanitize($_POST['client_name']);
        $net_amount = sanitize($_POST['net_amount']);
        $purchase_date = sanitize($_POST['purchase_date']);
        $status = sanitize($_POST['status']);
        
        // تحديث معلومات القائمة
        $sql = "UPDATE lists SET name = ?, description = ?, client_name = ?, net_amount = ?, purchase_date = ?, status = ? WHERE id = ?";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$name, $description, $client_name, $net_amount, $purchase_date, $status, $list_id]);
        
        // حساب الأرباح تلقائياً وتحديثها في قاعدة البيانات
        synchronizeListData($list_id);
        
        showMessage('تم تحديث معلومات القائمة والأرباح بنجاح', 'success');
        redirect("list_items.php?id=$list_id");
    }
    
    // معالجة إضافة عنصر جديد
    if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] == 'add_item') {
        // تحديد اسم المنتج من حقل الإدخال
        $product_name = sanitize($_POST['product_name']);
        
        $quantity = intval($_POST['quantity']);
        $unit_price = floatval($_POST['unit_price']);
        $total_price = $quantity * $unit_price;
        
        if (!empty($product_name) && $quantity > 0 && $unit_price > 0) {
            // التحقق من وجود المنتج في القائمة
            $check_sql = "SELECT id, quantity FROM list_items WHERE list_id = ? AND product_name = ?";
            $check_stmt = $pdo->prepare($check_sql);
            $check_stmt->execute([$list_id, $product_name]);
            $existing_item = $check_stmt->fetch();
                
                if ($existing_item) {
                // إذا كان المنتج موجود، أضف الكمية الجديدة للكمية الموجودة
                    $new_quantity = $existing_item['quantity'] + $quantity;
                $new_total_price = $new_quantity * $unit_price;
                
                $update_sql = "UPDATE list_items SET quantity = ?, total_price = ? WHERE id = ?";
                $update_stmt = $pdo->prepare($update_sql);
                $update_stmt->execute([$new_quantity, $new_total_price, $existing_item['id']]);
                
                showMessage("تم تحديث كمية المنتج: $product_name (الكمية الجديدة: $new_quantity)", 'success');
                } else {
                // إذا لم يكن المنتج موجود، أضفه جديداً
                $sql = "INSERT INTO list_items (list_id, product_name, quantity, unit_price, total_price) VALUES (?, ?, ?, ?, ?)";
                $stmt = $pdo->prepare($sql);
                $stmt->execute([$list_id, $product_name, $quantity, $unit_price, $total_price]);
                
                showMessage('تم إضافة العنصر بنجاح', 'success');
            }
            
            // حساب الأرباح تلقائياً وتحديثها في قاعدة البيانات
            synchronizeListData($list_id);
            
            redirect("list_items.php?id=$list_id");
                    } else {
            showMessage('يرجى ملء جميع الحقول المطلوبة', 'error');
        }
    }
    
    // معالجة تحديث عنصر
    if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] == 'update_item') {
        $item_id = intval($_POST['item_id']);
        $product_name = sanitize($_POST['product_name']);
        $quantity = intval($_POST['quantity']);
        $unit_price = floatval($_POST['unit_price']);
        $total_price = $quantity * $unit_price;
        
        $sql = "UPDATE list_items SET product_name = ?, quantity = ?, unit_price = ?, total_price = ? WHERE id = ? AND list_id = ?";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$product_name, $quantity, $unit_price, $total_price, $item_id, $list_id]);
        
        // حساب الأرباح تلقائياً وتحديثها في قاعدة البيانات
        synchronizeListData($list_id);
        
        showMessage('تم تحديث العنصر والأرباح بنجاح', 'success');
        redirect("list_items.php?id=$list_id");
    }
    
    // معالجة حذف عنصر
    if (isset($_GET['delete_item'])) {
        $item_id = intval($_GET['delete_item']);
        $sql = "DELETE FROM list_items WHERE id = ? AND list_id = ?";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$item_id, $list_id]);
        
        // حساب الأرباح تلقائياً وتحديثها في قاعدة البيانات
        synchronizeListData($list_id);
        
        showMessage('تم حذف العنصر والأرباح بنجاح', 'success');
        redirect("list_items.php?id=$list_id");
    }
    
    // إعادة جلب العناصر بعد التحديث
    $sql = "SELECT * FROM list_items WHERE list_id = ? ORDER BY id";
            $stmt = $pdo->prepare($sql);
    $stmt->execute([$list_id]);
    $items = $stmt->fetchAll();
    
    // حساب المجاميع
    $total_items = count($items);
    $total_amount = array_sum(array_column($items, 'total_price'));
    $net_amount = floatval(str_replace(['د.ع', ','], '', $list['net_amount'] ?? '0'));
    
    // حساب الأرباح تلقائياً
    $profit = calculateProfit($list_id);
    
    // تحديث الأرباح في قاعدة البيانات إذا كانت مختلفة
    $current_profit_formatted = formatCurrency($profit);
    if ($list['profit_amount'] !== $current_profit_formatted) {
        synchronizeListData($list_id);
        // إعادة جلب بيانات القائمة المحدثة
        $sql = "SELECT * FROM lists WHERE id = ?";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$list_id]);
        $list = $stmt->fetch();
    }
    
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
            <h2><i class="bi bi-pencil me-2"></i>تعديل القائمة</h2>
            <p class="text-muted mb-0">تعديل القائمة رقم: <?php echo htmlspecialchars($list['name']); ?></p>
        </div>
        <div>
            <a href="view_list.php?id=<?php echo $list_id; ?>" class="btn btn-info">
                <i class="bi bi-eye me-2"></i>عرض القائمة
            </a>
            <a href="lists.php" class="btn btn-secondary">
            <i class="bi bi-arrow-right me-2"></i>العودة للقوائم
        </a>
    </div>
</div>

<div class="row">
        <!-- معلومات القائمة -->
        <div class="col-md-4">
            <div class="card">
                <div class="card-header">
                    <h5 class="mb-0"><i class="bi bi-info-circle me-2"></i>معلومات القائمة</h5>
            </div>
            <div class="card-body">
                    <form method="POST">
                        <input type="hidden" name="action" value="update_list">
                        
                        <div class="mb-3">
                            <label class="form-label">اسم القائمة *</label>
                            <input type="text" class="form-control" name="name" value="<?php echo htmlspecialchars($list['name']); ?>" required>
                    </div>
                        
                        <div class="mb-3">
                            <label class="form-label">اسم العميل</label>
                            <input type="text" class="form-control" name="client_name" value="<?php echo htmlspecialchars($list['client_name'] ?? ''); ?>">
                    </div>
                        
                        <div class="mb-3">
                            <label class="form-label">المبلغ الصافي</label>
                            <input type="text" class="form-control" name="net_amount" value="<?php echo htmlspecialchars($list['net_amount'] ?? ''); ?>" readonly style="background-color: #f8f9fa; cursor: not-allowed;">
                            <div class="form-text text-muted">المبلغ الصافي غير قابل للتعديل</div>
                </div>
                    
                    <div class="mb-3">
                            <label class="form-label">الأرباح</label>
                            <input type="text" class="form-control" name="profit_amount" value="<?php echo htmlspecialchars($list['profit_amount'] ?? ''); ?>" readonly style="background-color: #f8f9fa; cursor: not-allowed;">
                            <div class="form-text text-muted">الأرباح غير قابلة للتعديل</div>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">تاريخ الشراء</label>
                            <input type="text" class="form-control" name="purchase_date" value="<?php echo htmlspecialchars($list['purchase_date'] ?? ''); ?>">
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">الحالة</label>
                            <select class="form-select" name="status">
                                <option value="draft" <?php echo $list['status'] == 'draft' ? 'selected' : ''; ?>>مسودة</option>
                                <option value="completed" <?php echo $list['status'] == 'completed' ? 'selected' : ''; ?>>مكتملة</option>
                                <option value="cancelled" <?php echo $list['status'] == 'cancelled' ? 'selected' : ''; ?>>ملغية</option>
                            </select>
                    </div>
                    
                            <div class="mb-3">
                            <label class="form-label">الوصف</label>
                            <textarea class="form-control" name="description" rows="3"><?php echo htmlspecialchars($list['description'] ?? ''); ?></textarea>
                            </div>
                            
                        <button type="submit" class="btn btn-primary w-100">
                            <i class="bi bi-check me-2"></i>حفظ التغييرات
                                        </button>
                    </form>
                                    </div>
                                </div>
            
            <!-- إحصائيات سريعة -->
            <div class="card mt-3">
                <div class="card-header">
                    <h6 class="mb-0"><i class="bi bi-graph-up me-2"></i>إحصائيات سريعة</h6>
                                </div>
                <div class="card-body">
                    <div class="row text-center">
                        <div class="col-6">
                            <div class="border-end">
                                <h5 class="text-primary mb-0"><?php echo $total_items; ?></h5>
                                <small class="text-muted">عنصر</small>
                                </div>
                            </div>
                        <div class="col-6">
                            <h5 class="text-success mb-0"><?php echo formatCurrency($total_amount); ?></h5>
                            <small class="text-muted">المجموع</small>
                        </div>
                            </div>
                    <hr>
                    <div class="text-center">
                        <h6 class="text-<?php echo $profit >= 0 ? 'success' : 'danger'; ?> mb-0">
                            <?php echo formatCurrency($profit); ?>
                        </h6>
                        <small class="text-muted">الربح/الخسارة</small>
                        </div>
                            </div>
                            </div>
                        </div>
                        
        <!-- عناصر القائمة -->
        <div class="col-md-8">
            <!-- إضافة عنصر جديد -->
            <div class="card mb-4">
                <div class="card-header">
                    <h5 class="mb-0"><i class="bi bi-plus-circle me-2"></i>إضافة عنصر جديد</h5>
                            </div>
                <div class="card-body">
                    <form method="POST">
                        <input type="hidden" name="action" value="add_item">
                        <div class="row">
                            <div class="col-md-4">
                                <label class="form-label">اسم المنتج *</label>
                                <input type="text" class="form-control" name="product_name" id="product_name_input" placeholder="أدخل اسم المنتج" autocomplete="off" list="productSuggestions" required>
                                <datalist id="productSuggestions">
                                    <!-- الاقتراحات ستظهر هنا تلقائياً -->
                                </datalist>
                                <div class="form-text">ابدأ الكتابة لرؤية اقتراحات المنتجات</div>
                        </div>
                            <div class="col-md-2">
                                <label class="form-label">الكمية *</label>
                                <input type="number" class="form-control" name="quantity" min="1" value="1" required>
                    </div>
                            <div class="col-md-3">
                                <label class="form-label">سعر الوحدة *</label>
                                <input type="number" class="form-control" name="unit_price" id="unit_price_input" step="0.01" min="0" readonly>
                                <div class="form-text">يتم جلب السعر تلقائياً</div>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">&nbsp;</label>
                                <button type="submit" class="btn btn-success w-100">
                                    <i class="bi bi-plus me-2"></i>إضافة
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
        
            <!-- قائمة العناصر -->
        <div class="card">
                <div class="card-header">
                    <h5 class="mb-0"><i class="bi bi-list-ul me-2"></i>عناصر القائمة (<?php echo $total_items; ?>)</h5>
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
                                        <th class="text-center">الإجراءات</th>
                                </tr>
                            </thead>
                            <tbody>
                                    <?php foreach ($items as $index => $item): ?>
                                    <tr>
                                        <td class="text-center">
                                            <span class="badge bg-primary"><?php echo $index + 1; ?></span>
                                        </td>
                                        <td class="text-center">
                                            <strong><?php echo htmlspecialchars($item['product_name']); ?></strong>
                                        </td>
                                        <td class="text-center">
                                            <span class="badge bg-info"><?php echo $item['quantity']; ?></span>
                                        </td>
                                        <td class="text-center">
                                            <span class="text-warning fw-bold">
                                                <?php echo formatCurrency($item['unit_price']); ?>
                                            </span>
                                        </td>
                                        <td class="text-center">
                                            <span class="text-success fw-bold">
                                                <?php echo formatCurrency($item['total_price']); ?>
                                            </span>
                                        </td>
                                        <td class="text-center">
                                            <div class="btn-group" role="group">
                                                <button type="button" class="btn btn-sm btn-outline-primary" 
                                                        onclick="editItem(<?php echo htmlspecialchars(json_encode($item)); ?>)" title="تعديل">
                                            <i class="bi bi-pencil"></i>
                                        </button>
                                        <a href="?id=<?php echo $list_id; ?>&delete_item=<?php echo $item['id']; ?>" 
                                           class="btn btn-sm btn-outline-danger"
                                                   onclick="return confirm('هل أنت متأكد من حذف هذا العنصر؟')" title="حذف">
                                            <i class="bi bi-trash"></i>
                                        </a>
                                            </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                                <tfoot class="table-light">
                                    <tr>
                                        <th colspan="4" class="text-end">المجموع الكلي:</th>
                                        <th class="text-center text-success">
                                            <?php echo formatCurrency($total_amount); ?>
                                        </th>
                                        <th></th>
                                    </tr>
                                </tfoot>
                        </table>
                    </div>
                    <?php else: ?>
                        <div class="text-center py-5">
                            <i class="bi bi-inbox display-1 text-muted"></i>
                            <h5 class="text-muted mt-3">لا توجد عناصر في هذه القائمة</h5>
                            <p class="text-muted">ابدأ بإضافة عناصر جديدة باستخدام النموذج أعلاه.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
            </div>
                    </div>
                    
<!-- Modal تعديل العنصر -->
<div class="modal fade" id="editItemModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">تعديل العنصر</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <input type="hidden" name="action" value="update_item">
                    <input type="hidden" name="item_id" id="edit_item_id">
                    
                    <div class="mb-3">
                        <label class="form-label">اسم المنتج *</label>
                        <input type="text" class="form-control" id="edit_product_name" name="product_name" required>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">الكمية *</label>
                                <input type="number" class="form-control" id="edit_quantity" name="quantity" min="1" required>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">سعر الوحدة *</label>
                                <input type="number" class="form-control" id="edit_unit_price" name="unit_price" step="0.01" min="0" readonly style="background-color: #f8f9fa; cursor: not-allowed;">
                                <div class="form-text text-muted">السعر غير قابل للتعديل</div>
                            </div>
                        </div>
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
let productSuggestions = [];

// تحميل اقتراحات المنتجات عند تحميل الصفحة
document.addEventListener('DOMContentLoaded', function() {
    loadProductSuggestions();
});

function loadProductSuggestions() {
    // استخدام API مباشرة لجلب المنتجات والأسعار
    fetch('api_search_products.php?action=get_suggestions')
        .then(response => response.json())
        .then(data => {
            console.log('استجابة API:', data);
            if (data.success && data.products) {
                // تحويل البيانات لتشمل الأسعار
                productSuggestions = data.products.map(product => ({
                    name: product.name,
                    price: product.price || 0
                }));
                console.log('المنتجات بعد المعالجة:', productSuggestions);
                updateProductSuggestions();
                console.log(`تم تحميل ${productSuggestions.length} منتج مع الأسعار من API`);
                } else {
                console.error('فشل في جلب المنتجات من API');
            }
        })
        .catch(error => {
            console.error('خطأ في تحميل اقتراحات المنتجات:', error);
        });
}

function loadFromAPI() {
    fetch('api_search_products.php?action=get_suggestions')
        .then(response => response.json())
        .then(data => {
             if (data.success) {
                productSuggestions = data.products || [];
                updateProductSuggestions();
             }
         })
        .catch(error => {
            console.error('خطأ في تحميل اقتراحات المنتجات:', error);
        });
}

function updateProductSuggestions() {
    const datalist = document.getElementById('productSuggestions');
    datalist.innerHTML = '';
    
    // إزالة التكرارات وترتيب الاقتراحات
    const uniqueSuggestions = [...new Set(productSuggestions.map(p => p.name))].sort();
    
    uniqueSuggestions.forEach(suggestion => {
        const option = document.createElement('option');
        option.value = suggestion;
        option.dataset.productName = suggestion;
        datalist.appendChild(option);
    });
    
    console.log(`تم تحميل ${uniqueSuggestions.length} اقتراح للمنتجات`);
    
    // إعداد حدث تغيير المنتج
    setupProductSelection();
}

function setupProductSelection() {
    const productInput = document.getElementById('product_name_input');
    const unitPriceInput = document.getElementById('unit_price_input');
    
    productInput.addEventListener('input', function() {
        const selectedProduct = this.value.trim();
        console.log('تم إدخال منتج:', selectedProduct);
        console.log('المنتجات المتاحة:', productSuggestions);
        
        if (selectedProduct) {
            // التحقق من أن المنتج موجود في الاقتراحات
            const isValidProduct = productSuggestions.some(p => p.name === selectedProduct);
            console.log('هل المنتج صحيح:', isValidProduct);
            
            if (isValidProduct) {
                // جلب سعر المنتج من البيانات المحلية
                fetchProductPrice(selectedProduct);
                this.setCustomValidity(''); // إزالة رسالة الخطأ
                } else {
                // إذا لم يكن المنتج صحيحاً، أظهر رسالة خطأ
                this.setCustomValidity('يجب اختيار منتج من القائمة المقترحة');
                unitPriceInput.value = '';
                    }
                } else {
            unitPriceInput.value = '';
            this.setCustomValidity('');
        }
    });
    
    // التحقق عند إرسال النموذج
    productInput.addEventListener('blur', function() {
        const selectedProduct = this.value.trim();
        if (selectedProduct) {
            const isValidProduct = productSuggestions.some(p => p.name === selectedProduct);
            if (!isValidProduct) {
                this.setCustomValidity('يجب اختيار منتج من القائمة المقترحة');
                }
            }
        });
    }
    
function fetchProductPrice(productName) {
    console.log('البحث عن سعر المنتج:', productName);
    console.log('المنتجات المتاحة:', productSuggestions);
    
    // البحث عن المنتج في القائمة المحلية
    const product = productSuggestions.find(p => p.name === productName);
    console.log('المنتج الموجود:', product);
    
    if (product && product.price) {
        console.log('تم العثور على السعر:', product.price);
        document.getElementById('unit_price_input').value = product.price;
        
        // تأثير بصري فوري
        const priceInput = document.getElementById('unit_price_input');
        priceInput.style.backgroundColor = '#d4edda';
        priceInput.style.borderColor = '#28a745';
        priceInput.style.transition = 'all 0.2s ease';
        
            setTimeout(() => {
            priceInput.style.backgroundColor = '';
            priceInput.style.borderColor = '';
        }, 1000);
    } else {
        console.log('لم يتم العثور على السعر، استخدام 0.00');
        // إذا لم يتم العثور على السعر، استخدم سعر افتراضي
        document.getElementById('unit_price_input').value = '0.00';
    }
}
    
function editItem(item) {
    document.getElementById('edit_item_id').value = item.id;
    document.getElementById('edit_product_name').value = item.product_name;
    document.getElementById('edit_quantity').value = item.quantity;
    document.getElementById('edit_unit_price').value = item.unit_price;
    
    new bootstrap.Modal(document.getElementById('editItemModal')).show();
}

// دالة لحساب الأرباح تلقائياً في الواجهة
function calculateProfitInUI() {
    const netAmountInput = document.querySelector('input[name="net_amount"]');
    const profitInput = document.querySelector('input[name="profit_amount"]');
    
    if (netAmountInput && profitInput) {
        const netAmount = parseFloat(netAmountInput.value.replace(/[^\d.-]/g, '')) || 0;
        const totalAmount = <?php echo $total_amount; ?>;
        const profit = netAmount - totalAmount;
        
        // تحديث حقل الأرباح
        profitInput.value = profit.toLocaleString('en-US', {
            minimumFractionDigits: 0,
            maximumFractionDigits: 2
        }) + ' د.ع';
        
        // تحديث العرض في الإحصائيات
        const profitDisplay = document.querySelector('.text-<?php echo $profit >= 0 ? 'success' : 'danger'; ?>');
        if (profitDisplay) {
            const profitValue = profit.toLocaleString('en-US', {
                minimumFractionDigits: 0,
                maximumFractionDigits: 2
            }) + ' د.ع';
            profitDisplay.textContent = profitValue;
            
            // تحديث لون العرض
            if (profit >= 0) {
                profitDisplay.className = 'text-success mb-0';
            } else {
                profitDisplay.className = 'text-danger mb-0';
            }
        }
    }
}

// إضافة مستمعي الأحداث للتحديث التلقائي
document.addEventListener('DOMContentLoaded', function() {
    const netAmountInput = document.querySelector('input[name="net_amount"]');
    if (netAmountInput) {
        netAmountInput.addEventListener('input', calculateProfitInUI);
        netAmountInput.addEventListener('change', calculateProfitInUI);
    }
    
    // تحديث الأرباح عند تحميل الصفحة
    calculateProfitInUI();
});
</script>

<?php include 'includes/footer.php'; ?>
