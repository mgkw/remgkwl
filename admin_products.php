<?php
require_once 'includes/functions.php';
require_once 'config/database.php';

// التحقق من صلاحيات المالك
if (!isOwner()) {
    showMessage('ليس لديك صلاحية للوصول إلى هذه الصفحة', 'danger');
    redirect('dashboard.php');
}

$pageTitle = 'إدارة جميع المنتجات - Owner Panel';

try {
    $pdo = getDBConnection();
    
    // معالجة رسائل النجاح
    if (isset($_GET['success'])) {
        if ($_GET['success'] == 'price_updated') {
            showMessage('تم تحديث سعر الشراء بنجاح', 'success');
        } elseif ($_GET['success'] == 'sale_price_updated') {
            showMessage('تم تحديث سعر البيع بنجاح', 'success');
        }
    }
    
    // معالجة تعديل سعر المنتج
    if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] == 'update_price') {
        $product_id = $_POST['product_id'];
        $new_price = floatval(str_replace(',', '', $_POST['new_price']));
        $selected_warehouses = $_POST['selected_warehouses'] ?? [];
        
        // تسجيل للتشخيص
        error_log("Price update request: product_id=$product_id, new_price=$new_price");
        error_log("POST data: " . json_encode($_POST));
        error_log("Selected warehouses: " . json_encode($selected_warehouses));
        error_log("Selected warehouses count: " . count($selected_warehouses));
        
        try {
            // تحديث في المخازن المحددة فقط
            if (!empty($selected_warehouses)) {
                foreach ($selected_warehouses as $warehouse_id) {
                    // التحقق من وجود السعر أولاً
                    $check_sql = "SELECT id FROM product_warehouse_prices WHERE product_id = ? AND warehouse_id = ?";
                    $check_stmt = $pdo->prepare($check_sql);
                    $check_stmt->execute([$product_id, $warehouse_id]);
                    
                    if ($check_stmt->fetch()) {
                        // تحديث السعر الموجود
                        $sql = "UPDATE product_warehouse_prices SET specific_purchase_price = ? WHERE product_id = ? AND warehouse_id = ?";
                        $stmt = $pdo->prepare($sql);
                        $stmt->execute([$new_price, $product_id, $warehouse_id]);
                    } else {
                        // إدراج سعر جديد
                        $sql = "INSERT INTO product_warehouse_prices (product_id, warehouse_id, specific_purchase_price) VALUES (?, ?, ?)";
                        $stmt = $pdo->prepare($sql);
                        $stmt->execute([$product_id, $warehouse_id, $new_price]);
                    }
                }
            } else {
                // إذا لم يتم تحديد مخازن، تحديث السعر الأساسي فقط
                $sql = "UPDATE products SET purchase_price = ? WHERE id = ?";
                $stmt = $pdo->prepare($sql);
                $stmt->execute([$new_price, $product_id]);
            }
            
            // إرجاع JSON response للـ AJAX
            if (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
                header('Content-Type: application/json');
                echo json_encode([
                    'success' => true, 
                    'message' => 'تم تحديث سعر الشراء بنجاح في ' . count($selected_warehouses) . ' مخزن', 
                    'new_price' => $new_price,
                    'updated_warehouses' => count($selected_warehouses)
                ]);
                exit();
            } else {
                showMessage('تم تحديث سعر الشراء بنجاح', 'success');
                // إعادة توجيه لتحديث الصفحة
                header('Location: admin_products.php?success=price_updated');
                exit();
            }
        } catch (PDOException $e) {
            error_log("Error updating product price: " . $e->getMessage());
            error_log("Error code: " . $e->getCode());
            if (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
                header('Content-Type: application/json');
                echo json_encode([
                    'success' => false, 
                    'message' => 'خطأ في تحديث سعر الشراء: ' . $e->getMessage(),
                    'error_code' => $e->getCode()
                ]);
                exit();
            } else {
                showMessage('خطأ في تحديث سعر الشراء: ' . $e->getMessage(), 'error');
            }
        }
    }
    
    // معالجة تعديل سعر البيع
    if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] == 'edit_sale_price') {
        $product_id = $_POST['product_id'];
        $new_sale_price = floatval(str_replace(',', '', $_POST['new_sale_price']));
        
        try {
            // تحديث في جدول products
            $sql = "UPDATE products SET selling_price = ? WHERE id = ?";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$new_sale_price, $product_id]);
            
            // إرجاع JSON response للـ AJAX
            if (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
                header('Content-Type: application/json');
                echo json_encode(['success' => true, 'message' => 'تم تحديث سعر البيع بنجاح', 'new_price' => $new_sale_price]);
                exit();
            } else {
                showMessage('تم تحديث سعر البيع بنجاح', 'success');
                // إعادة توجيه لتحديث الصفحة
                header('Location: admin_products.php?success=sale_price_updated');
                exit();
            }
        } catch (PDOException $e) {
            error_log("Error updating sale price: " . $e->getMessage());
            if (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'message' => 'خطأ في تحديث سعر البيع: ' . $e->getMessage()]);
                exit();
            } else {
                showMessage('خطأ في تحديث سعر البيع: ' . $e->getMessage(), 'error');
            }
        }
    }
    
    // معالجة نسخ المنتجات لمستخدم
    if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] == 'copy_products') {
        $target_user_id = $_POST['target_user_id'];
        $selected_products = $_POST['selected_products'] ?? [];
        
        if ($target_user_id && !empty($selected_products)) {
            $copied_count = 0;
            foreach ($selected_products as $product_id) {
                // التحقق من عدم وجود المنتج للمستخدم المستهدف
                $check_sql = "SELECT id FROM products WHERE id = ? AND user_id = ?";
                $check_stmt = $pdo->prepare($check_sql);
                $check_stmt->execute([$product_id, $target_user_id]);
                
                if (!$check_stmt->fetch()) {
                    // جلب بيانات المنتج الأصلي
                    $product_sql = "SELECT * FROM products WHERE id = ?";
                    $product_stmt = $pdo->prepare($product_sql);
                    $product_stmt->execute([$product_id]);
                    $product = $product_stmt->fetch();
                    
                    if ($product) {
                        // نسخ المنتج للمستخدم الجديد
                        $copy_sql = "INSERT INTO products (name, description, purchase_price, user_id, warehouse_id, category) 
                                    VALUES (?, ?, ?, ?, ?, ?)";
                        $copy_stmt = $pdo->prepare($copy_sql);
                        $copy_stmt->execute([
                            $product['name'],
                            $product['description'],
                            $product['purchase_price'],
                            $target_user_id,
                            null, // سيتم تحديد المخزن لاحقاً
                            $product['category'] ?? null
                        ]);
                        $copied_count++;
                    }
                }
            }
            showMessage("تم نسخ {$copied_count} منتج بنجاح", 'success');
        }
    }
    
    // جلب جميع المنتجات من كل المخازن مع أسعارها
    try {
        $sql = "SELECT DISTINCT 
                    p.id, p.name, p.description,
                    p.purchase_price, p.selling_price,
                    pwp.specific_purchase_price,
                    w.name as warehouse_name, w.id as warehouse_id,
                    u.username, u.id as user_id,
                    p.created_at, p.updated_at
                FROM products p
                LEFT JOIN product_warehouse_prices pwp ON p.id = pwp.product_id
                LEFT JOIN warehouses w ON pwp.warehouse_id = w.id
                LEFT JOIN users u ON w.user_id = u.id
                WHERE (p.is_active = true OR p.is_active IS NULL)
                ORDER BY p.name, w.name";
        $stmt = $pdo->query($sql);
        $all_products = $stmt->fetchAll();
    } catch (PDOException $e) {
        // Fallback query if the main query fails
        error_log("Main query failed, trying fallback: " . $e->getMessage());
        $sql = "SELECT 
                    p.id, p.name, p.description,
                    p.purchase_price, p.selling_price,
                    NULL as specific_purchase_price,
                    NULL as warehouse_name, NULL as warehouse_id,
                    NULL as username, NULL as user_id,
                    p.created_at, p.updated_at
                FROM products p
                ORDER BY p.name";
        $stmt = $pdo->query($sql);
        $all_products = $stmt->fetchAll();
    }
    
    // جلب قائمة المستخدمين للنسخ
    $users_sql = "SELECT id, username FROM users WHERE role != 'owner' ORDER BY username";
    $users_stmt = $pdo->query($users_sql);
    $users = $users_stmt->fetchAll();
    
    // إحصائيات المنتجات والمخازن
    $stats = [
        'total_products' => count($all_products),
        'total_warehouses' => count(array_unique(array_filter(array_column($all_products, 'warehouse_id')))),
        'total_value' => array_sum(array_column($all_products, 'purchase_price')),
        'unique_products' => count(array_unique(array_column($all_products, 'id'))),
        'avg_price' => count($all_products) > 0 ? array_sum(array_column($all_products, 'purchase_price')) / count($all_products) : 0,
        'avg_price_per_product' => count($all_products) > 0 ? array_sum(array_column($all_products, 'purchase_price')) / count($all_products) : 0,
        'active_warehouses' => count(array_unique(array_filter(array_column($all_products, 'warehouse_id')))),
        'avg_products_per_warehouse' => count(array_unique(array_filter(array_column($all_products, 'warehouse_id')))) > 0 ? 
            count($all_products) / count(array_unique(array_filter(array_column($all_products, 'warehouse_id')))) : 0
    ];
    
} catch (PDOException $e) {
    error_log("Database error in admin_products.php: " . $e->getMessage());
    showMessage('خطأ في تحميل البيانات: ' . $e->getMessage(), 'error');
    $all_products = [];
    $users = [];
    $stats = ['total_products' => 0, 'total_value' => 0, 'users_with_products' => 0, 'categories' => 0];
} catch (Exception $e) {
    error_log("General error in admin_products.php: " . $e->getMessage());
    showMessage('خطأ عام: ' . $e->getMessage(), 'error');
    $all_products = [];
    $users = [];
    $stats = ['total_products' => 0, 'total_value' => 0, 'users_with_products' => 0, 'categories' => 0];
}

include 'includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h2><i class="bi bi-box me-2"></i>إدارة جميع المنتجات</h2>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb">
                <li class="breadcrumb-item"><a href="admin_panel.php">لوحة الإدارة</a></li>
                <li class="breadcrumb-item active">المنتجات</li>
            </ol>
        </nav>
    </div>
    <button type="button" class="btn btn-success" data-bs-toggle="modal" data-bs-target="#copyProductsModal">
        <i class="bi bi-files me-2"></i>نسخ المنتجات
    </button>
</div>

<!-- الإحصائيات -->
<div class="row mb-4">
    <div class="col-md-3 col-sm-6 mb-3">
        <div class="card border-0 shadow-sm h-100" style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);">
            <div class="card-body text-white">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h2 class="mb-1 fw-bold"><?php echo number_format($stats['total_products']); ?></h2>
                        <p class="mb-0 opacity-75">إجمالي المنتجات</p>
                    </div>
                    <div class="text-end">
                        <i class="bi bi-box-seam display-4 opacity-50"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <div class="col-md-3 col-sm-6 mb-3">
        <div class="card border-0 shadow-sm h-100" style="background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);">
            <div class="card-body text-white">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h2 class="mb-1 fw-bold"><?php echo formatCurrency($stats['total_value']); ?></h2>
                        <p class="mb-0 opacity-75">إجمالي القيمة</p>
                    </div>
                    <div class="text-end">
                        <i class="bi bi-cash-stack display-4 opacity-50"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <div class="col-md-3 col-sm-6 mb-3">
        <div class="card border-0 shadow-sm h-100" style="background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);">
            <div class="card-body text-white">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h2 class="mb-1 fw-bold"><?php echo $stats['total_warehouses']; ?></h2>
                        <p class="mb-0 opacity-75">عدد المخازن</p>
                    </div>
                    <div class="text-end">
                        <i class="bi bi-building display-4 opacity-50"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <div class="col-md-3 col-sm-6 mb-3">
        <div class="card border-0 shadow-sm h-100" style="background: linear-gradient(135deg, #43e97b 0%, #38f9d7 100%);">
            <div class="card-body text-white">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h2 class="mb-1 fw-bold"><?php echo $stats['unique_products']; ?></h2>
                        <p class="mb-0 opacity-75">منتجات مختلفة</p>
                    </div>
                    <div class="text-end">
                        <i class="bi bi-boxes display-4 opacity-50"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- إحصائيات إضافية -->
<div class="row mb-4">
    <div class="col-md-4 mb-3">
        <div class="card border-0 shadow-sm h-100" style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);">
            <div class="card-body text-white">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h2 class="mb-1 fw-bold"><?php echo number_format($stats['avg_price_per_product'], 0); ?></h2>
                        <p class="mb-0 opacity-75">متوسط سعر المنتج</p>
                    </div>
                    <div class="text-end">
                        <i class="bi bi-currency-dollar display-4 opacity-50"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <div class="col-md-4 mb-3">
        <div class="card border-0 shadow-sm h-100" style="background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);">
            <div class="card-body text-white">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h2 class="mb-1 fw-bold"><?php echo $stats['active_warehouses']; ?></h2>
                        <p class="mb-0 opacity-75">مخازن نشطة</p>
                    </div>
                    <div class="text-end">
                        <i class="bi bi-building display-4 opacity-50"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <div class="col-md-4 mb-3">
        <div class="card border-0 shadow-sm h-100" style="background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);">
            <div class="card-body text-white">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h2 class="mb-1 fw-bold"><?php echo number_format($stats['avg_products_per_warehouse'], 1); ?></h2>
                        <p class="mb-0 opacity-75">منتجات لكل مخزن</p>
                    </div>
                    <div class="text-end">
                        <i class="bi bi-bar-chart display-4 opacity-50"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- جدول المنتجات -->
<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h5 class="mb-0">
            جميع المنتجات من كل المخازن 
            <span class="badge bg-primary ms-2" id="resultsCount"><?php echo count($all_products); ?></span>
        </h5>
        <div class="d-flex gap-2">
            <input type="text" id="searchProducts" class="form-control form-control-sm" placeholder="البحث في المنتجات..." style="width: 200px;">
            <select id="filterWarehouse" class="form-select form-select-sm" style="width: 200px;">
                <option value="">كل المخازن</option>
                <?php 
                $warehouses = [];
                $warehouse_counts = [];
                foreach ($all_products as $p) {
                    if (!empty($p['warehouse_id']) && !empty($p['warehouse_name'])) {
                        $warehouses[$p['warehouse_id']] = $p['warehouse_name'];
                        if (!isset($warehouse_counts[$p['warehouse_id']])) {
                            $warehouse_counts[$p['warehouse_id']] = 0;
                        }
                        $warehouse_counts[$p['warehouse_id']]++;
                    }
                }
                foreach ($warehouses as $id => $name): 
                    $count = $warehouse_counts[$id] ?? 0;
                ?>
                    <option value="<?php echo $id; ?>"><?php echo htmlspecialchars($name); ?> (<?php echo $count; ?>)</option>
                <?php endforeach; ?>
            </select>
            <button type="button" class="btn btn-outline-secondary btn-sm" onclick="resetFilters()">
                <i class="bi bi-arrow-clockwise"></i> إعادة تعيين
            </button>
        </div>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover mb-0 table-mobile-enhanced" id="adminProductsTable">
                <thead class="table-light">
                    <tr>
                        <th><input type="checkbox" id="selectAll"></th>
                        <th>ID</th>
                        <th>اسم المنتج</th>
                        <th>المخزن</th>
                        <th>المستخدم</th>
                        <th>سعر الشراء</th>
                        <th>سعر البيع</th>
                        <th>الربح</th>
                        <th>تاريخ التحديث</th>
                        <th>الإجراءات</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($all_products as $product): ?>
                    <tr data-warehouse-id="<?php echo $product['warehouse_id'] ?? ''; ?>">
                        <td>
                            <input type="checkbox" class="product-checkbox" value="<?php echo $product['id']; ?>">
                        </td>
                        <td><?php echo $product['id']; ?></td>
                        <td>
                            <div>
                                <strong><?php echo htmlspecialchars($product['name']); ?></strong>
                                <?php if ($product['description']): ?>
                                    <small class="d-block text-muted"><?php echo htmlspecialchars(substr($product['description'], 0, 50)); ?>...</small>
                                <?php endif; ?>
                            </div>
                        </td>
                        <td data-warehouse-id="<?php echo $product['warehouse_id'] ?? ''; ?>">
                            <?php if ($product['warehouse_name']): ?>
                                <span class="badge bg-info"><?php echo htmlspecialchars($product['warehouse_name']); ?></span>
                            <?php else: ?>
                                <span class="text-muted">-</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($product['username']): ?>
                                <span class="text-primary">@<?php echo htmlspecialchars($product['username']); ?></span>
                            <?php else: ?>
                                <span class="text-muted">-</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <span class="fw-bold text-success" onclick="editPrice(<?php echo $product['id']; ?>, <?php echo $product['specific_purchase_price'] ?? $product['purchase_price'] ?? 0; ?>)" style="cursor: pointer;">
                                <?php echo formatCurrency($product['specific_purchase_price'] ?? $product['purchase_price'] ?? 0); ?>
                                <i class="bi bi-pencil-square ms-1"></i>
                            </span>
                        </td>
                        <td>
                            <span class="fw-bold text-warning" onclick="editSalePrice(<?php echo $product['id']; ?>, <?php echo $product['selling_price'] ?? 0; ?>)" style="cursor: pointer;">
                                <?php echo formatCurrency($product['selling_price'] ?? 0); ?>
                                <i class="bi bi-pencil-square ms-1"></i>
                            </span>
                        </td>
                        <td>
                            <?php 
                            $purchase_price = $product['specific_purchase_price'] ?? $product['purchase_price'] ?? 0;
                            $selling_price = $product['selling_price'] ?? 0;
                            $profit = $selling_price - $purchase_price;
                            $profit_class = $profit > 0 ? 'text-success' : ($profit < 0 ? 'text-danger' : 'text-muted');
                            ?>
                            <span class="<?php echo $profit_class; ?> fw-bold">
                                <?php echo formatCurrency($profit); ?>
                                <?php if ($profit > 0): ?>
                                    <i class="bi bi-arrow-up"></i>
                                <?php elseif ($profit < 0): ?>
                                    <i class="bi bi-arrow-down"></i>
                                <?php endif; ?>
                            </span>
                        </td>
                        <td>
                            <small class="text-muted">
                                <?php echo date('Y-m-d H:i', strtotime($product['updated_at'] ?? $product['created_at'])); ?>
                            </small>
                        </td>
                        <td>
                            <button type="button" class="btn btn-sm btn-outline-primary" 
                                    onclick="editPrice(<?php echo $product['id']; ?>, <?php echo $product['purchase_price']; ?>)">
                                <i class="bi bi-currency-dollar"></i>
                            </button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            
            <!-- رسالة عدم وجود نتائج -->
            <div id="noResultsMessage" class="text-center py-4" style="display: none;">
                <i class="bi bi-search display-4 text-muted"></i>
                <p class="text-muted mt-3">لا توجد نتائج مطابقة للبحث</p>
                <button type="button" class="btn btn-outline-primary btn-sm" onclick="resetFilters()">
                    <i class="bi bi-arrow-clockwise me-1"></i>
                    إعادة تعيين البحث
                </button>
            </div>
        </div>
        <?php if (empty($all_products)): ?>
        <div class="text-center py-4">
            <i class="bi bi-inbox display-4 text-muted"></i>
            <p class="text-muted mt-3">لا توجد منتجات</p>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- Modal نسخ المنتجات -->
<div class="modal fade" id="copyProductsModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">نسخ المنتجات للمستخدمين</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <input type="hidden" name="action" value="copy_products">
                    
                    <div class="mb-3">
                        <label for="target_user_id" class="form-label">المستخدم المستهدف *</label>
                        <select class="form-select" id="target_user_id" name="target_user_id" required>
                            <option value="">اختر المستخدم</option>
                            <?php foreach ($users as $user): ?>
                            <option value="<?php echo $user['id']; ?>">
                                @<?php echo htmlspecialchars($user['username']); ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="alert alert-info">
                        <i class="bi bi-info-circle me-2"></i>
                        اختر المنتجات المراد نسخها من الجدول أدناه، ثم اختر المستخدم المستهدف.
                    </div>
                    
                    <div id="selectedProductsList">
                        <p class="text-muted">لم يتم اختيار أي منتجات</p>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">إلغاء</button>
                    <button type="submit" class="btn btn-success" id="copyButton" disabled>نسخ المنتجات</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal تعديل السعر -->
<div class="modal fade" id="editPriceModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">تعديل سعر المنتج</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form id="editPriceForm">
                <div class="modal-body">
                    <input type="hidden" name="action" value="update_price">
                    <input type="hidden" name="product_id" id="edit_product_id">
                    
                    <div class="mb-3">
                        <label for="new_price" class="form-label">السعر الجديد *</label>
                        <input type="text" class="form-control" id="new_price" name="new_price" required 
                               placeholder="أدخل السعر الجديد" oninput="formatAmountInput(this)">
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">تحديث السعر في المخازن التالية:</label>
                        <div id="warehouseSelection" class="border rounded p-3" style="max-height: 200px; overflow-y: auto;">
                            <!-- سيتم ملء هذا القسم بـ JavaScript -->
                        </div>
                        <small class="text-muted">اختر المخازن التي تريد تحديث السعر فيها</small>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">إلغاء</button>
                    <button type="submit" class="btn btn-primary">حفظ السعر</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
// تحديد/إلغاء تحديد جميع المنتجات
document.getElementById('selectAll').addEventListener('change', function() {
    const checkboxes = document.querySelectorAll('.product-checkbox');
    checkboxes.forEach(checkbox => {
        checkbox.checked = this.checked;
    });
    updateSelectedProducts();
});

// تحديث قائمة المنتجات المختارة
document.querySelectorAll('.product-checkbox').forEach(checkbox => {
    checkbox.addEventListener('change', updateSelectedProducts);
});

function updateSelectedProducts() {
    const selectedCheckboxes = document.querySelectorAll('.product-checkbox:checked');
    const selectedList = document.getElementById('selectedProductsList');
    const copyButton = document.getElementById('copyButton');
    
    if (selectedCheckboxes.length > 0) {
        let html = '<h6>المنتجات المختارة:</h6><ul>';
        selectedCheckboxes.forEach(checkbox => {
            const row = checkbox.closest('tr');
            const productName = row.cells[2].querySelector('strong').textContent;
            html += `<li>${productName}</li>`;
            
            // إضافة hidden input للمنتج المختار
            if (!document.querySelector(`input[name="selected_products[]"][value="${checkbox.value}"]`)) {
                const hiddenInput = document.createElement('input');
                hiddenInput.type = 'hidden';
                hiddenInput.name = 'selected_products[]';
                hiddenInput.value = checkbox.value;
                hiddenInput.className = 'selected-product-input';
                selectedList.appendChild(hiddenInput);
            }
        });
        html += '</ul>';
        selectedList.innerHTML = html;
        copyButton.disabled = false;
    } else {
        selectedList.innerHTML = '<p class="text-muted">لم يتم اختيار أي منتجات</p>';
        copyButton.disabled = true;
        // إزالة جميع المدخلات المخفية
        document.querySelectorAll('.selected-product-input').forEach(input => input.remove());
    }
}

function editPrice(productId, currentPrice) {
    document.getElementById('edit_product_id').value = productId;
    document.getElementById('new_price').value = new Intl.NumberFormat().format(currentPrice);
    
    // ملء قائمة المخازن
    populateWarehouseSelection(productId);
    
    new bootstrap.Modal(document.getElementById('editPriceModal')).show();
}

// ملء قائمة المخازن للاختيار
function populateWarehouseSelection(productId) {
    const warehouseSelection = document.getElementById('warehouseSelection');
    
    // جلب قائمة المخازن من الجدول
    const warehouses = [];
    const warehouseSelect = document.getElementById('filterWarehouse');
    
    for (let option of warehouseSelect.options) {
        if (option.value && option.value !== '') {
            warehouses.push({
                id: option.value,
                name: option.textContent.split(' (')[0] // إزالة العدد من النص
            });
        }
    }
    
    // إنشاء HTML للقائمة
    let html = '';
    warehouses.forEach(warehouse => {
        html += `
            <div class="form-check">
                <input class="form-check-input warehouse-checkbox" type="checkbox" 
                       value="${warehouse.id}" id="warehouse_${warehouse.id}">
                <label class="form-check-label" for="warehouse_${warehouse.id}">
                    ${warehouse.name}
                </label>
            </div>
        `;
    });
    
    // إضافة خيار "تحديث جميع المخازن"
    html += `
        <div class="form-check">
            <input class="form-check-input" type="checkbox" id="updateAllWarehouses">
            <label class="form-check-label fw-bold" for="updateAllWarehouses">
                تحديث جميع المخازن
            </label>
        </div>
    `;
    
    warehouseSelection.innerHTML = html;
    
    // إضافة معالج للخيار "تحديث جميع المخازن"
    document.getElementById('updateAllWarehouses').addEventListener('change', function() {
        const checkboxes = warehouseSelection.querySelectorAll('.warehouse-checkbox');
        checkboxes.forEach(checkbox => {
            checkbox.checked = this.checked;
        });
    });
}

// AJAX function to update price without page reload
function updatePriceAjax(productId, newPrice, priceType, selectedWarehouses = []) {
    const formData = new FormData();
    formData.append('action', priceType === 'purchase' ? 'update_price' : 'edit_sale_price');
    formData.append('product_id', productId);
    formData.append(priceType === 'purchase' ? 'new_price' : 'new_sale_price', newPrice);
    
    // إضافة المخازن المحددة
    if (priceType === 'purchase' && selectedWarehouses.length > 0) {
        selectedWarehouses.forEach(warehouseId => {
            formData.append('selected_warehouses[]', warehouseId);
        });
    }
    
    fetch('admin_products.php', {
        method: 'POST',
        headers: {
            'X-Requested-With': 'XMLHttpRequest'
        },
        body: formData
    })
    .then(response => {
        console.log('Response status:', response.status);
        return response.json();
    })
    .then(data => {
        console.log('Response data:', data);
        if (data.success) {
            // Update the price in the table without reload
            updatePriceInTable(productId, newPrice, priceType, selectedWarehouses);
            showToast(data.message, 'success');
        } else {
            showToast(data.message, 'error');
        }
    })
    .catch(error => {
        console.error('Error:', error);
        showToast('خطأ في تحديث السعر: ' + error.message, 'error');
    });
}

// Update price in table without reload
function updatePriceInTable(productId, newPrice, priceType, updatedWarehouses = []) {
    const rows = document.querySelectorAll('#adminProductsTable tbody tr');
    rows.forEach(row => {
        const checkbox = row.querySelector('.product-checkbox');
        if (checkbox && checkbox.value == productId) {
            const warehouseId = row.getAttribute('data-warehouse-id');
            
            // تحديث السعر فقط في المخازن المحددة
            if (updatedWarehouses.length === 0 || updatedWarehouses.includes(warehouseId)) {
                if (priceType === 'purchase') {
                    // Update purchase price (column 5, index 5)
                    const priceCell = row.cells[5];
                    const priceSpan = priceCell.querySelector('span');
                    if (priceSpan) {
                        // استخدام تنسيق إنجليزي مباشر
                        const formattedPrice = parseFloat(newPrice).toLocaleString('en-US') + ' د.ع';
                        priceSpan.textContent = formattedPrice;
                    }
                } else {
                    // Update sale price (column 6, index 6)
                    const priceCell = row.cells[6];
                    const priceSpan = priceCell.querySelector('span');
                    if (priceSpan) {
                        // استخدام تنسيق إنجليزي مباشر
                        const formattedPrice = parseFloat(newPrice).toLocaleString('en-US') + ' د.ع';
                        priceSpan.textContent = formattedPrice;
                    }
                }
            }
        }
    });
}

// Format currency function
function formatCurrency(amount) {
    // تحويل الرقم إلى نص إنجليزي مباشرة
    const number = parseFloat(amount);
    if (isNaN(number)) return '0 د.ع';
    
    if (number == Math.floor(number)) {
        return number.toLocaleString('en-US', {
            minimumFractionDigits: 0,
            maximumFractionDigits: 0
        }) + ' د.ع';
    } else {
        return number.toLocaleString('en-US', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        }) + ' د.ع';
    }
}

// Show toast notification
function showToast(message, type) {
    // Create toast element
    const toast = document.createElement('div');
    toast.className = `toast align-items-center text-white bg-${type === 'success' ? 'success' : 'danger'} border-0`;
    toast.setAttribute('role', 'alert');
    toast.innerHTML = `
        <div class="d-flex">
            <div class="toast-body">${message}</div>
            <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
        </div>
    `;
    
    // Add to page
    document.body.appendChild(toast);
    
    // Show toast
    const bsToast = new bootstrap.Toast(toast);
    bsToast.show();
    
    // Remove after hide
    toast.addEventListener('hidden.bs.toast', () => {
        toast.remove();
    });
}

function editSalePrice(productId, currentPrice) {
    // إنشاء modal مؤقت لتعديل سعر البيع
    const modalHtml = `
        <div class="modal fade" id="editSalePriceModal" tabindex="-1">
            <div class="modal-dialog">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title">تعديل سعر البيع</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <form method="POST">
                        <div class="modal-body">
                            <input type="hidden" name="action" value="edit_sale_price">
                            <input type="hidden" name="product_id" value="${productId}">
                            <div class="mb-3">
                                <label class="form-label">سعر البيع الجديد:</label>
                                <input type="text" name="new_sale_price" class="form-control" value="${currentPrice}" 
                                       oninput="formatAmountInput(this)" required>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">إلغاء</button>
                            <button type="submit" class="btn btn-warning">حفظ سعر البيع</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    `;
    
    // إزالة modal السابق إذا كان موجوداً
    const existingModal = document.getElementById('editSalePriceModal');
    if (existingModal) {
        existingModal.remove();
    }
    
    // إضافة modal جديد
    document.body.insertAdjacentHTML('beforeend', modalHtml);
    new bootstrap.Modal(document.getElementById('editSalePriceModal')).show();
}

// تنسيق المبلغ
function formatAmountInput(input) {
    let value = input.value.replace(/[^\d,\.]/g, '');
    let numericValue = value.replace(/,/g, '');
    let parts = numericValue.split('.');
    let integerPart = parts[0];
    let decimalPart = parts[1] || '';
    
    if (integerPart.length > 3) {
        integerPart = integerPart.replace(/\B(?=(\d{3})+(?!\d))/g, ',');
    }
    
    if (decimalPart) {
        input.value = integerPart + '.' + decimalPart;
    } else {
        input.value = integerPart;
    }
}

// البحث والتصفية
document.addEventListener('DOMContentLoaded', function() {
    const searchInput = document.getElementById('searchProducts');
    const warehouseFilter = document.getElementById('filterWarehouse');
    
    if (searchInput) {
        searchInput.addEventListener('input', filterTable);
    }
    
    if (warehouseFilter) {
        warehouseFilter.addEventListener('change', filterTable);
    }
    
    // Handle price update form with AJAX
    const editPriceForm = document.getElementById('editPriceForm');
    if (editPriceForm) {
        editPriceForm.addEventListener('submit', function(e) {
            e.preventDefault();
            
            const productId = document.getElementById('edit_product_id').value;
            const newPrice = parseFloat(document.getElementById('new_price').value.replace(/,/g, ''));
            
            // جلب المخازن المحددة
            const selectedWarehouses = [];
            const warehouseCheckboxes = document.querySelectorAll('.warehouse-checkbox:checked');
            warehouseCheckboxes.forEach(checkbox => {
                selectedWarehouses.push(checkbox.value);
            });
            
            console.log('Selected warehouses:', selectedWarehouses);
            console.log('Warehouse checkboxes found:', warehouseCheckboxes.length);
            
            if (productId && newPrice) {
                updatePriceAjax(productId, newPrice, 'purchase', selectedWarehouses);
                // Close modal
                const modal = bootstrap.Modal.getInstance(document.getElementById('editPriceModal'));
                if (modal) {
                    modal.hide();
                }
            }
        });
    }
});

function resetFilters() {
    document.getElementById('searchProducts').value = '';
    document.getElementById('filterWarehouse').value = '';
    const rows = document.querySelectorAll('#adminProductsTable tbody tr');
    rows.forEach(row => {
        row.style.display = '';
    });
    document.getElementById('resultsCount').textContent = rows.length;
    document.getElementById('noResultsMessage').style.display = 'none';
}

function filterTable() {
    const searchTerm = document.getElementById('searchProducts').value.toLowerCase();
    const warehouseFilter = document.getElementById('filterWarehouse').value;
    const rows = document.querySelectorAll('#adminProductsTable tbody tr');
    const noResultsMessage = document.getElementById('noResultsMessage');
    let visibleCount = 0;
    
    console.log('Filtering with:', { searchTerm, warehouseFilter, rowsCount: rows.length });
    
    rows.forEach(row => {
        // Get product name from the third column (index 2)
        const productName = row.cells[2].textContent.toLowerCase();
        
        // Get warehouse ID from the data attribute
        const warehouseId = row.getAttribute('data-warehouse-id') || '';
        
        // Check if row matches search term
        const matchesSearch = !searchTerm || productName.includes(searchTerm);
        
        // Check if row matches warehouse filter
        const matchesWarehouse = !warehouseFilter || warehouseId === warehouseFilter;
        
        console.log('Row check:', { productName, warehouseId, matchesSearch, matchesWarehouse });
        
        // Show/hide row based on filters
        if (matchesSearch && matchesWarehouse) {
            row.style.display = '';
            visibleCount++;
        } else {
            row.style.display = 'none';
        }
    });
    
    // Update results count
    document.getElementById('resultsCount').textContent = visibleCount;
    
    // Show/hide no results message
    if (visibleCount === 0 && (searchTerm || warehouseFilter)) {
        noResultsMessage.style.display = 'block';
    } else {
        noResultsMessage.style.display = 'none';
    }
    
    console.log('Filter complete:', { visibleCount });
}

// إعادة تعيين التصفية
function resetFilters() {
    document.getElementById('searchProducts').value = '';
    document.getElementById('filterWarehouse').value = '';
    filterTable();
}
</script>

<?php include 'includes/footer.php'; ?>