<?php
require_once 'includes/functions.php';
require_once 'config/database.php';

// التحقق من تسجيل الدخول
if (!isLoggedIn()) {
    header('Cache-Control: no-cache, no-store, must-revalidate');
    header('Pragma: no-cache');
    header('Expires: 0');
    redirect('login.php');
}

$pageTitle = 'إدارة المنتجات';
$current_user_id = $_SESSION['user_id'];

try {
    $pdo = getDBConnection();
    
    // إعادة تعيين prepared statements لحل مشكلة cached plan
    $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, true);
    
    // إضافة معاملات إضافية لتجنب مشاكل cached plan
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    
    // تحويل boolean إلى نص لتجنب مشاكل PostgreSQL
    $pdo->exec("SET client_encoding TO 'UTF8'");
    
    // معالجة رسائل النجاح
    if (isset($_GET['success'])) {
        if ($_GET['success'] == 'added') {
            showMessage('تم إضافة المنتج بنجاح', 'success');
        } elseif ($_GET['success'] == 'updated') {
            showMessage('تم تحديث المنتج بنجاح', 'success');
        } elseif ($_GET['success'] == 'deleted') {
            showMessage('تم حذف المنتج بنجاح', 'success');
        }
    }
    
    // معالجة إضافة منتج جديد
    if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] == 'add') {
        $name = sanitize($_POST['name']);
        $purchase_price = floatval(str_replace(',', '', $_POST['purchase_price']));
        $selling_price = floatval(str_replace(',', '', $_POST['selling_price']));
        if (empty($name) || $purchase_price <= 0 || $selling_price <= 0) {
            showMessage('يرجى ملء جميع الحقول المطلوبة بشكل صحيح', 'error');
        } else {
            $sql = "INSERT INTO products (name, description, purchase_price, selling_price, quantity, min_quantity, category, barcode, user_id, is_global, created_by, is_warehouse_created) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$name, '', $purchase_price, $selling_price, 0, 0, '', '', $current_user_id, 'false', $current_user_id, 'true']);
            
            // إعادة التوجيه لتجنب إعادة إرسال النموذج عند تحديث الصفحة
            header('Location: products.php?success=added');
            exit();
        }
    }
    
    
    // معالجة تحديث المنتج
    if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] == 'edit') {
        $product_id = intval($_POST['product_id']);
        $name = sanitize($_POST['name']);
        $description = sanitize($_POST['description']);
        $purchase_price = floatval(str_replace(',', '', $_POST['purchase_price']));
        $selling_price = floatval(str_replace(',', '', $_POST['selling_price']));
        $quantity = 0;
        $min_quantity = 0;
        $category = sanitize($_POST['category']);
        $barcode = sanitize($_POST['barcode']);
        $sql = "UPDATE products SET name = ?, description = ?, purchase_price = ?, selling_price = ?, quantity = ?, min_quantity = ?, category = ?, barcode = ?, is_global = ?, user_id = ? WHERE id = ?";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$name, $description, $purchase_price, $selling_price, $quantity, $min_quantity, $category, $barcode, 'false', $current_user_id, $product_id]);
        
        // إعادة التوجيه لتجنب إعادة إرسال النموذج عند تحديث الصفحة
        header('Location: products.php?success=updated');
        exit();
    }
    
    // معالجة حذف المنتج
    if (isset($_GET['delete'])) {
        $product_id = intval($_GET['delete']);
        $sql = "DELETE FROM products WHERE id = ?";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$product_id]);
        
        // إعادة التوجيه لتجنب إعادة إرسال النموذج عند تحديث الصفحة
        header('Location: products.php?success=deleted');
        exit();
    }
    
    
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
    $products = array_merge($specialized_products, $unspecialized_products, $warehouse_products);
    
} catch (PDOException $e) {
    showMessage('خطأ في تحميل البيانات: ' . $e->getMessage(), 'error');
    $products = [];
}

include 'includes/header.php';
?>

<!-- Content Header المضغوط -->
<div class="row g-3 mb-3">
    <div class="col-12">
        <div class="mini-card">
            <div class="mini-card-header d-flex justify-content-between align-items-center">
                <div>
                    <i class="bi bi-box-seam me-2"></i>
                    إدارة المنتجات (<?php echo count($products); ?>)
                </div>
                <div class="btn-group">
                    <button type="button" class="btn btn-sm btn-header-action" data-bs-toggle="modal" data-bs-target="#addProductModal">
                        <i class="bi bi-plus-circle me-1"></i>إضافة
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-success" onclick="exportProducts()" title="تصدير المنتجات">
                        <i class="bi bi-download me-1"></i>تصدير
                    </button>
                </div>
            </div>
            <div class="mini-card-body p-0">
                <!-- Search and Filter Section -->
                <div class="p-3 border-bottom">
                    <div class="row g-3">
                        <!-- Search Input -->
                        <div class="col-md-4">
                            <div class="input-group">
                                <span class="input-group-text"><i class="bi bi-search"></i></span>
                                <input type="text" class="form-control" id="searchInput" placeholder="البحث في المنتجات...">
                            </div>
                        </div>
                        
                        <!-- Product Type Filter -->
                        <div class="col-md-3">
                            <select class="form-select" id="typeFilter">
                                <option value="">جميع الأنواع</option>
                                <option value="مخصص للمخزن">مخصص للمخزن</option>
                                <option value="غير مخصص">غير مخصص</option>
                                <option value="عام">عام</option>
                                <option value="خاص">خاص</option>
                            </select>
                        </div>
                        
                        <!-- Clear Filters -->
                        <div class="col-md-2">
                            <button type="button" class="btn btn-outline-secondary w-100" id="clearFilters">
                                <i class="bi bi-x-circle me-1"></i>مسح
                            </button>
                        </div>
                    </div>
                </div>
                
                <?php if (empty($products)): ?>
                    <div class="text-center py-4">
                        <i class="bi bi-box-seam text-muted fs-1"></i>
                        <p class="text-muted mb-0 mt-2">لا توجد منتجات</p>
                    </div>
                <?php else: ?>
                    <!-- Products Table -->
                    <div class="table-responsive">
                        <table class="table table-hover table-mobile-enhanced" id="productsTable">
                            <thead>
                                <tr>
                                    <th style="width: 4%; text-align: center;">
                                        <input type="checkbox" id="selectAll" class="form-check-input">
                                    </th>
                                    <th style="width: 40%;" class="sortable" data-column="name">
                                        اسم المنتج <i class="bi bi-arrow-down-up ms-1"></i>
                                    </th>
                                    <th style="width: 18%; text-align: center;" class="sortable" data-column="purchase_price">
                                        سعر الشراء <i class="bi bi-arrow-down-up ms-1"></i>
                                    </th>
                                    <th style="width: 18%; text-align: center;" class="sortable" data-column="selling_price">
                                        سعر البيع <i class="bi bi-arrow-down-up ms-1"></i>
                                    </th>
                                    <th style="width: 12%; text-align: center;">النوع</th>
                                    <th style="width: 8%; text-align: center;">الإجراءات</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($products as $product): ?>
                                <tr class="product-row" 
                                    data-name="<?php echo htmlspecialchars(strtolower($product['name'] ?? '')); ?>"
                                    data-category="<?php echo htmlspecialchars(strtolower($product['category'] ?? '')); ?>"
                                    data-type="<?php 
                                        if ($product['product_type'] == 'مخصص للمخزن') echo 'مخصص للمخزن';
                                        elseif ($product['product_type'] == 'غير مخصص') echo 'غير مخصص';
                                        elseif ($product['is_global']) echo 'عام';
                                        else echo 'خاص';
                                    ?>"
                                    data-purchase-price="<?php echo $product['warehouse_purchase_price']; ?>"
                                    data-selling-price="<?php echo $product['warehouse_selling_price']; ?>">
                                    <td style="text-align: center; vertical-align: middle;">
                                        <input type="checkbox" class="form-check-input product-checkbox" value="<?php echo $product['id']; ?>">
                                    </td>
                                    <td>
                                        <div class="d-flex align-items-center">
                                            <div class="me-2">
                                                <i class="bi bi-box-seam text-primary fs-5"></i>
                                            </div>
                                            <div class="flex-grow-1">
                                                <div class="fw-bold text-dark mb-1"><?php echo htmlspecialchars($product['name']); ?></div>
                                                <?php if ($product['description']): ?>
                                                    <small class="text-muted d-block"><?php echo htmlspecialchars(substr($product['description'], 0, 60)) . (strlen($product['description']) > 60 ? '...' : ''); ?></small>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </td>
                                    <td style="text-align: center; vertical-align: middle;">
                                        <div class="fw-bold text-success fs-6"><?php echo formatCurrency($product['warehouse_purchase_price']); ?></div>
                                    </td>
                                    <td style="text-align: center; vertical-align: middle;">
                                        <div class="fw-bold text-primary fs-6"><?php echo formatCurrency($product['warehouse_selling_price']); ?></div>
                                    </td>
                                     <td style="text-align: center; vertical-align: middle;">
                                         <?php if ($product['product_type'] == 'مخصص للمخزن'): ?>
                                             <span class="badge bg-warning text-dark" title="منتج مخصص لهذا المخزن">
                                                 <i class="bi bi-building"></i> مخصص
                                             </span>
                                         <?php elseif ($product['product_type'] == 'غير مخصص'): ?>
                                             <span class="badge bg-secondary" title="منتج غير مخصص متاح للجميع">
                                                 <i class="bi bi-box"></i> غير مخصص
                                             </span>
                                         <?php elseif ($product['product_type'] == 'مخزن'): ?>
                                             <span class="badge bg-primary" title="منتج تم إنشاؤه من داخل المخزن">
                                                 <i class="bi bi-plus-circle"></i> مخزن
                                             </span>
                                         <?php elseif ($product['is_global']): ?>
                                             <span class="badge bg-info" title="منتج عام متاح للجميع">
                                                 <i class="bi bi-globe"></i> عام
                                             </span>
                                         <?php elseif ($product['user_id'] == $current_user_id): ?>
                                             <span class="badge bg-success" title="منتج خاص بك">
                                                 <i class="bi bi-person"></i> خاص
                                             </span>
                                         <?php endif; ?>
                                     </td>
                                    <td style="text-align: center; vertical-align: middle;">
                                        <div class="d-flex justify-content-center gap-1">
                                            <?php if ($product['product_type'] == 'مخزن'): ?>
                                            <button type="button" class="btn btn-outline-primary btn-sm" 
                                                    onclick="editProduct(<?php echo htmlspecialchars(json_encode($product)); ?>)"
                                                    title="تعديل">
                                                <i class="bi bi-pencil"></i>
                                            </button>
                                            <a href="?delete=<?php echo $product['id']; ?>" 
                                               class="btn btn-outline-danger btn-sm"
                                               onclick="return confirmDelete('هل أنت متأكد من حذف هذا المنتج؟')"
                                               title="حذف">
                                                <i class="bi bi-trash"></i>
                                            </a>
                                            <?php else: ?>
                                            <span class="text-muted small">-</span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    
                    <!-- Bulk Actions -->
                    <div class="p-3 border-top bg-light" id="bulkActions" style="display: none;">
                        <div class="d-flex justify-content-between align-items-center">
                            <span class="text-muted">تم تحديد <span id="selectedCount">0</span> منتج</span>
                            <div class="btn-group btn-group-sm">
                                <button type="button" class="btn btn-outline-danger" id="bulkDelete">
                                    <i class="bi bi-trash me-1"></i>حذف المحدد
                                </button>
                                <button type="button" class="btn btn-outline-primary" id="bulkEdit">
                                    <i class="bi bi-pencil me-1"></i>تعديل المحدد
                                </button>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Pagination -->
                    <div class="p-3 border-top" id="paginationContainer">
                        <div class="d-flex justify-content-between align-items-center">
                            <div class="d-flex align-items-center">
                                <span class="text-muted me-3">عرض:</span>
                                <select class="form-select form-select-sm" id="itemsPerPage" style="width: auto;">
                                    <option value="10">10</option>
                                    <option value="25" selected>25</option>
                                    <option value="50">50</option>
                                    <option value="100">100</option>
                                </select>
                                <span class="text-muted me-3">من <span id="totalItems"><?php echo count($products); ?></span> منتج</span>
                            </div>
                            <nav aria-label="صفحات المنتجات">
                                <ul class="pagination pagination-sm mb-0" id="pagination">
                                    <!-- Pagination will be generated by JavaScript -->
                                </ul>
                            </nav>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Modal إضافة منتج -->
<div class="modal fade" id="addProductModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">إضافة منتج جديد</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <input type="hidden" name="action" value="add">
                    
                    <div class="mb-3">
                        <label for="name" class="form-label">اسم المنتج *</label>
                        <input type="text" class="form-control" id="name" name="name" required>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="purchase_price" class="form-label">سعر الشراء *</label>
                                <input type="text" class="form-control" id="purchase_price" name="purchase_price" placeholder="10000 أو 10,000" required>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="selling_price" class="form-label">سعر البيع *</label>
                                <input type="text" class="form-control" id="selling_price" name="selling_price" placeholder="20000 أو 20,000" required>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">إلغاء</button>
                    <button type="submit" class="btn btn-primary">إضافة</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal تعديل منتج -->
<div class="modal fade" id="editProductModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">تعديل المنتج</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <input type="hidden" name="action" value="edit">
                    <input type="hidden" name="product_id" id="edit_product_id">
                    
                    <div class="mb-3">
                        <label for="edit_name" class="form-label">اسم المنتج *</label>
                        <input type="text" class="form-control" id="edit_name" name="name" required>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="edit_purchase_price" class="form-label">سعر الشراء *</label>
                                <input type="text" class="form-control" id="edit_purchase_price" name="purchase_price" placeholder="10000 أو 10,000" required>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="edit_selling_price" class="form-label">سعر البيع *</label>
                                <input type="text" class="form-control" id="edit_selling_price" name="selling_price" placeholder="20000 أو 20,000" required>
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
// Global variables for sorting and pagination
let currentSortColumn = '';
let currentSortDirection = 'asc';
let currentPage = 1;
let itemsPerPage = 25;
let totalItems = 0;

// Initialize the page
document.addEventListener('DOMContentLoaded', function() {
    // Show all products initially
    showAllProducts();
    initializeSearchAndFilters();
    initializeSorting();
    initializeBulkActions();
    initializePagination();
});

// Show all products initially
function showAllProducts() {
    const allRows = document.querySelectorAll('.product-row');
    allRows.forEach(row => {
        row.style.display = '';
        row.dataset.filtered = 'true';
    });
}

// Search and Filter functionality
function initializeSearchAndFilters() {
    const searchInput = document.getElementById('searchInput');
    const typeFilter = document.getElementById('typeFilter');
    const clearFilters = document.getElementById('clearFilters');
    
    // Search functionality
    searchInput.addEventListener('input', function() {
        filterProducts();
    });
    
    // Filter functionality
    typeFilter.addEventListener('change', function() {
        filterProducts();
    });
    
    
    // Clear filters
    clearFilters.addEventListener('click', function() {
        searchInput.value = '';
        typeFilter.value = '';
        filterProducts();
    });
}

// Filter products based on search and filters
function filterProducts() {
    const searchTerm = document.getElementById('searchInput').value.toLowerCase();
    const typeFilter = document.getElementById('typeFilter').value;
    const rows = document.querySelectorAll('.product-row');
    
    rows.forEach(row => {
        const name = row.dataset.name;
        const type = row.dataset.type;
        
        let showRow = true;
        
        // Search filter
        if (searchTerm && !name.includes(searchTerm)) {
            showRow = false;
        }
        
        // Type filter
        if (typeFilter && type !== typeFilter) {
            showRow = false;
        }
        
        // Store filter result in data attribute
        row.dataset.filtered = showRow ? 'true' : 'false';
    });
    
    updateProductCount();
    updatePagination();
    showCurrentPage();
}

// Update product count display
function updateProductCount() {
    // Check if filters are applied
    const hasFilters = document.getElementById('searchInput').value || 
                     document.getElementById('typeFilter').value;
    
    let visibleRows;
    if (hasFilters) {
        visibleRows = document.querySelectorAll('.product-row[data-filtered="true"]');
    } else {
        visibleRows = document.querySelectorAll('.product-row');
    }
    
    const countElement = document.querySelector('.mini-card-header div');
    const originalText = countElement.innerHTML;
    const newText = originalText.replace(/\(\d+\)/, `(${visibleRows.length})`);
    countElement.innerHTML = newText;
}

// Sorting functionality
function initializeSorting() {
    const sortableHeaders = document.querySelectorAll('.sortable');
    
    sortableHeaders.forEach(header => {
        header.addEventListener('click', function() {
            const column = this.dataset.column;
            sortTable(column);
        });
    });
}

// Sort table by column
function sortTable(column) {
    const table = document.getElementById('productsTable');
    const tbody = table.querySelector('tbody');
    const rows = Array.from(tbody.querySelectorAll('.product-row'));
    
    // Determine sort direction
    if (currentSortColumn === column) {
        currentSortDirection = currentSortDirection === 'asc' ? 'desc' : 'asc';
    } else {
        currentSortDirection = 'asc';
        currentSortColumn = column;
    }
    
    // Sort rows
    rows.sort((a, b) => {
        let aValue, bValue;
        
        switch (column) {
            case 'name':
                aValue = a.dataset.name;
                bValue = b.dataset.name;
                break;
            case 'category':
                aValue = a.dataset.category || '';
                bValue = b.dataset.category || '';
                break;
            case 'purchase_price':
                aValue = parseFloat(a.dataset.purchasePrice);
                bValue = parseFloat(b.dataset.purchasePrice);
                break;
            case 'selling_price':
                aValue = parseFloat(a.dataset.sellingPrice);
                bValue = parseFloat(b.dataset.sellingPrice);
                break;
            default:
                return 0;
        }
        
        if (currentSortDirection === 'asc') {
            return aValue > bValue ? 1 : -1;
        } else {
            return aValue < bValue ? 1 : -1;
        }
    });
    
    // Reorder rows in table
    rows.forEach(row => tbody.appendChild(row));
    
    // Update sort indicators
    updateSortIndicators(column);
}

// Update sort indicators
function updateSortIndicators(activeColumn) {
    const sortableHeaders = document.querySelectorAll('.sortable');
    
    sortableHeaders.forEach(header => {
        const icon = header.querySelector('i');
        if (header.dataset.column === activeColumn) {
            icon.className = currentSortDirection === 'asc' ? 'bi bi-arrow-up ms-1' : 'bi bi-arrow-down ms-1';
        } else {
            icon.className = 'bi bi-arrow-down-up ms-1';
        }
    });
}

// Bulk actions functionality
function initializeBulkActions() {
    const selectAllCheckbox = document.getElementById('selectAll');
    const productCheckboxes = document.querySelectorAll('.product-checkbox');
    const bulkActions = document.getElementById('bulkActions');
    const selectedCount = document.getElementById('selectedCount');
    const bulkDelete = document.getElementById('bulkDelete');
    const bulkEdit = document.getElementById('bulkEdit');
    
    // Select all functionality
    selectAllCheckbox.addEventListener('change', function() {
        productCheckboxes.forEach(checkbox => {
            checkbox.checked = this.checked;
        });
        updateBulkActions();
    });
    
    // Individual checkbox change
    productCheckboxes.forEach(checkbox => {
        checkbox.addEventListener('change', function() {
            updateBulkActions();
            updateSelectAllState();
        });
    });
    
    // Bulk delete
    bulkDelete.addEventListener('click', function() {
        const selectedIds = getSelectedProductIds();
        if (selectedIds.length === 0) return;
        
        if (confirm(`هل أنت متأكد من حذف ${selectedIds.length} منتج؟`)) {
            // Implement bulk delete logic here
            console.log('Bulk delete:', selectedIds);
        }
    });
    
    // Bulk edit
    bulkEdit.addEventListener('click', function() {
        const selectedIds = getSelectedProductIds();
        if (selectedIds.length === 0) return;
        
        // Implement bulk edit logic here
        console.log('Bulk edit:', selectedIds);
    });
}

// Update bulk actions visibility
function updateBulkActions() {
    const selectedCount = document.querySelectorAll('.product-checkbox:checked').length;
    const bulkActions = document.getElementById('bulkActions');
    const selectedCountElement = document.getElementById('selectedCount');
    
    if (selectedCount > 0) {
        bulkActions.style.display = 'block';
        selectedCountElement.textContent = selectedCount;
    } else {
        bulkActions.style.display = 'none';
    }
}

// Update select all checkbox state
function updateSelectAllState() {
    const productCheckboxes = document.querySelectorAll('.product-checkbox');
    const selectAllCheckbox = document.getElementById('selectAll');
    const checkedCount = document.querySelectorAll('.product-checkbox:checked').length;
    
    if (checkedCount === 0) {
        selectAllCheckbox.indeterminate = false;
        selectAllCheckbox.checked = false;
    } else if (checkedCount === productCheckboxes.length) {
        selectAllCheckbox.indeterminate = false;
        selectAllCheckbox.checked = true;
    } else {
        selectAllCheckbox.indeterminate = true;
    }
}

// Get selected product IDs
function getSelectedProductIds() {
    const selectedCheckboxes = document.querySelectorAll('.product-checkbox:checked');
    return Array.from(selectedCheckboxes).map(checkbox => checkbox.value);
}

// Edit product function
function editProduct(product) {
    document.getElementById('edit_product_id').value = product.id;
    document.getElementById('edit_name').value = product.name;
    document.getElementById('edit_purchase_price').value = formatNumber(product.purchase_price);
    document.getElementById('edit_selling_price').value = formatNumber(product.selling_price);
    
    new bootstrap.Modal(document.getElementById('editProductModal')).show();
}

// Format currency function - Unified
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

// Confirm delete function
function confirmDelete(message) {
    return confirm(message);
}

// Format number with thousands separator
function formatNumber(num) {
    return num.toString().replace(/\B(?=(\d{3})+(?!\d))/g, ',');
}

// Parse number from formatted string
function parseNumber(str) {
    return parseFloat(str.replace(/,/g, '')) || 0;
}

// Keyboard shortcuts for price fields
document.addEventListener('DOMContentLoaded', function() {
    // Add keyboard shortcuts for price fields
    const priceFields = ['purchase_price', 'selling_price', 'edit_purchase_price', 'edit_selling_price'];
    
    priceFields.forEach(fieldId => {
        const field = document.getElementById(fieldId);
        if (field) {
            // Format on input
            field.addEventListener('input', function() {
                const value = this.value.replace(/[^\d.]/g, '');
                if (value) {
                    const num = parseFloat(value);
                    if (!isNaN(num)) {
                        this.value = formatNumber(num);
                    }
                }
            });
            
            // Keyboard shortcuts
            field.addEventListener('keydown', function(e) {
                // Ctrl + Enter to add 1000
                if (e.ctrlKey && e.key === 'Enter') {
                    e.preventDefault();
                    const currentValue = parseNumber(this.value);
                    this.value = formatNumber(currentValue + 1000);
                    this.dispatchEvent(new Event('change'));
                }
                // Shift + Enter to add 10000
                else if (e.shiftKey && e.key === 'Enter') {
                    e.preventDefault();
                    const currentValue = parseNumber(this.value);
                    this.value = formatNumber(currentValue + 10000);
                    this.dispatchEvent(new Event('change'));
                }
            });
        }
    });
});

// Export products function
function exportProducts() {
    const visibleRows = document.querySelectorAll('.product-row:not([style*="display: none"])');
    const products = [];
    
    visibleRows.forEach(row => {
        const product = {
            name: row.cells[1].querySelector('.fw-bold').textContent,
            purchase_price: row.cells[2].textContent.trim(),
            selling_price: row.cells[3].textContent.trim(),
            type: row.cells[4].textContent.trim()
        };
        products.push(product);
    });
    
    // Create CSV content
    const csvContent = [
        ['اسم المنتج', 'سعر الشراء', 'سعر البيع', 'النوع'],
        ...products.map(p => [p.name, p.purchase_price, p.selling_price, p.type])
    ].map(row => row.join(',')).join('\n');
    
    // Download CSV
    const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
    const link = document.createElement('a');
    const url = URL.createObjectURL(blob);
    link.setAttribute('href', url);
    link.setAttribute('download', 'products_export.csv');
    link.style.visibility = 'hidden';
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
}

// Pagination functionality
function initializePagination() {
    const itemsPerPageSelect = document.getElementById('itemsPerPage');
    
    if (itemsPerPageSelect) {
        itemsPerPageSelect.addEventListener('change', function() {
            itemsPerPage = parseInt(this.value);
            currentPage = 1;
            updatePagination();
            showCurrentPage();
        });
    }
    
    updatePagination();
}

// Update pagination controls
function updatePagination() {
    // Check if filters are applied
    const hasFilters = document.getElementById('searchInput').value || 
                     document.getElementById('typeFilter').value;
    
    let visibleRows;
    if (hasFilters) {
        visibleRows = document.querySelectorAll('.product-row[data-filtered="true"]');
    } else {
        visibleRows = document.querySelectorAll('.product-row');
    }
    
    totalItems = visibleRows.length;
    const totalPages = Math.ceil(totalItems / itemsPerPage);
    
    // Update total items display
    const totalItemsElement = document.getElementById('totalItems');
    if (totalItemsElement) {
        totalItemsElement.textContent = totalItems;
    }
    
    // Generate pagination HTML
    const pagination = document.getElementById('pagination');
    if (!pagination) return;
    
    let paginationHTML = '';
    
    // Previous button
    paginationHTML += `
        <li class="page-item ${currentPage === 1 ? 'disabled' : ''}">
            <a class="page-link" href="#" onclick="goToPage(${currentPage - 1})" ${currentPage === 1 ? 'tabindex="-1"' : ''}>
                <i class="bi bi-chevron-right"></i>
            </a>
        </li>
    `;
    
    // Page numbers
    const startPage = Math.max(1, currentPage - 2);
    const endPage = Math.min(totalPages, currentPage + 2);
    
    if (startPage > 1) {
        paginationHTML += `
            <li class="page-item">
                <a class="page-link" href="#" onclick="goToPage(1)">1</a>
            </li>
        `;
        if (startPage > 2) {
            paginationHTML += `<li class="page-item disabled"><span class="page-link">...</span></li>`;
        }
    }
    
    for (let i = startPage; i <= endPage; i++) {
        paginationHTML += `
            <li class="page-item ${i === currentPage ? 'active' : ''}">
                <a class="page-link" href="#" onclick="goToPage(${i})">${i}</a>
            </li>
        `;
    }
    
    if (endPage < totalPages) {
        if (endPage < totalPages - 1) {
            paginationHTML += `<li class="page-item disabled"><span class="page-link">...</span></li>`;
        }
        paginationHTML += `
            <li class="page-item">
                <a class="page-link" href="#" onclick="goToPage(${totalPages})">${totalPages}</a>
            </li>
        `;
    }
    
    // Next button
    paginationHTML += `
        <li class="page-item ${currentPage === totalPages ? 'disabled' : ''}">
            <a class="page-link" href="#" onclick="goToPage(${currentPage + 1})" ${currentPage === totalPages ? 'tabindex="-1"' : ''}>
                <i class="bi bi-chevron-left"></i>
            </a>
        </li>
    `;
    
    pagination.innerHTML = paginationHTML;
    
    // Show current page
    showCurrentPage();
}

// Go to specific page
function goToPage(page) {
    const totalPages = Math.ceil(totalItems / itemsPerPage);
    if (page < 1 || page > totalPages) return;
    
    currentPage = page;
    updatePagination();
    showCurrentPage();
}

// Show current page items
function showCurrentPage() {
    const allRows = document.querySelectorAll('.product-row');
    const filteredRows = Array.from(allRows).filter(row => row.dataset.filtered === 'true');
    const startIndex = (currentPage - 1) * itemsPerPage;
    const endIndex = startIndex + itemsPerPage;
    
    // If no filters are applied, show all products
    const hasFilters = document.getElementById('searchInput').value || 
                     document.getElementById('typeFilter').value;
    
    if (!hasFilters) {
        allRows.forEach((row, index) => {
            if (index >= startIndex && index < endIndex) {
                row.style.display = '';
            } else {
                row.style.display = 'none';
            }
        });
    } else {
        allRows.forEach(row => {
            if (row.dataset.filtered === 'true') {
                const visibleIndex = filteredRows.indexOf(row);
                if (visibleIndex >= startIndex && visibleIndex < endIndex) {
                    row.style.display = '';
                } else {
                    row.style.display = 'none';
                }
            } else {
                row.style.display = 'none';
            }
        });
    }
}
</script>

<?php include 'includes/footer.php'; ?>