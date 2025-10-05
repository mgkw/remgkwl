<?php
require_once 'includes/functions.php';
require_once 'config/database.php';

// التحقق من تسجيل الدخول
if (!isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'غير مصرح بالوصول']);
    exit;
}

// إنشاء اتصال قاعدة البيانات
try {
    $pdo = getDBConnection();
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'خطأ في الاتصال بقاعدة البيانات: ' . $e->getMessage()
    ]);
    exit;
}

// التحقق من نوع الطلب
$action = $_GET['action'] ?? '';

if ($action === 'quick_search') {
    try {
        $search_term = $_GET['search'] ?? '';
        
        if (empty($search_term) || strlen($search_term) < 2) {
            echo json_encode([
                'success' => false,
                'message' => 'مصطلح البحث قصير جداً'
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }
        
        $current_user_id = getCurrentUserId();
        
        // استعلام سريع ومحدود للبحث
        $search_pattern = '%' . $search_term . '%';
        
        $stmt = $pdo->prepare("
            SELECT DISTINCT 
                p.id,
                p.name,
                pwp.specific_purchase_price as price,
                w.name as warehouse_name
            FROM products p
            JOIN product_warehouse_prices pwp ON p.id = pwp.product_id
            JOIN warehouses w ON pwp.warehouse_id = w.id
            WHERE w.user_id = ? 
            AND LOWER(p.name) LIKE LOWER(?)
            ORDER BY 
                CASE WHEN LOWER(p.name) LIKE LOWER(?) THEN 1 ELSE 2 END,
                p.name ASC
            LIMIT 30
        ");
        
        $exact_pattern = $search_term . '%';
        $stmt->execute([$current_user_id, $search_pattern, $exact_pattern]);
        $products = $stmt->fetchAll();
        
        $formatted_products = [];
        foreach ($products as $product) {
            $formatted_products[] = [
                'id' => $product['id'],
                'name' => $product['name'],
                'price' => floatval($product['price']),
                'warehouse_name' => $product['warehouse_name']
            ];
        }
        
        echo json_encode([
            'success' => true,
            'products' => $formatted_products,
            'count' => count($formatted_products)
        ], JSON_UNESCAPED_UNICODE);
        
    } catch (Exception $e) {
        error_log('خطأ في البحث السريع: ' . $e->getMessage());
        echo json_encode([
            'success' => false,
            'message' => 'حدث خطأ في البحث'
        ], JSON_UNESCAPED_UNICODE);
    }
} elseif ($action === 'get_price') {
    try {
        $product_name = $_GET['product_name'] ?? '';
        
        if (empty($product_name)) {
            echo json_encode([
                'success' => false,
                'message' => 'اسم المنتج مطلوب'
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }
        
        $current_user_id = $_SESSION['user_id'] ?? null;
        
        if (!$current_user_id) {
            echo json_encode([
                'success' => false,
                'message' => 'لم يتم العثور على معرف المستخدم'
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }
        
        // البحث عن سعر المنتج في المخزن
        $sql = "SELECT pwp.specific_purchase_price as price
                FROM products p 
                JOIN product_warehouse_prices pwp ON p.id = pwp.product_id
                JOIN warehouses w ON pwp.warehouse_id = w.id
                WHERE w.user_id = ? AND p.name = ?";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$current_user_id, $product_name]);
        $result = $stmt->fetch();
        
        if ($result) {
            echo json_encode([
                'success' => true,
                'price' => floatval($result['price'])
            ], JSON_UNESCAPED_UNICODE);
        } else {
            echo json_encode([
                'success' => false,
                'message' => 'لم يتم العثور على سعر للمنتج'
            ], JSON_UNESCAPED_UNICODE);
        }
        
    } catch (Exception $e) {
        echo json_encode([
            'success' => false,
            'message' => 'خطأ في جلب سعر المنتج: ' . $e->getMessage()
        ], JSON_UNESCAPED_UNICODE);
    }
} elseif ($action === 'get_suggestions') {
    try {
        // الحصول على معرف المستخدم الحالي
        $current_user_id = $_SESSION['user_id'] ?? null;
        
        if (!$current_user_id) {
            echo json_encode([
                'success' => false,
                'message' => 'لم يتم العثور على معرف المستخدم'
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }
        
        // جلب المنتجات المخصصة للمخزن مع الأسعار
        $sql_specialized = "SELECT DISTINCT p.name, p.id, pwp.specific_purchase_price as price
            FROM products p 
            JOIN product_warehouse_prices pwp ON p.id = pwp.product_id
            JOIN warehouses w ON pwp.warehouse_id = w.id
            WHERE w.user_id = ? AND p.name IS NOT NULL AND p.name != ''
            ORDER BY p.name ASC";
        
        $stmt = $pdo->prepare($sql_specialized);
        $stmt->execute([$current_user_id]);
        $specialized_products = $stmt->fetchAll();
        
        // جلب المنتجات غير المخصصة مع أسعار البيع
        $sql_unspecialized = "SELECT DISTINCT p.name, p.id, p.selling_price as price
            FROM products p 
            WHERE p.is_unspecialized = true AND p.name IS NOT NULL AND p.name != ''
            ORDER BY p.name ASC";
        
        $stmt = $pdo->prepare($sql_unspecialized);
        $stmt->execute();
        $unspecialized_products = $stmt->fetchAll();
        
        // جلب المنتجات التي تم إنشاؤها من داخل المخزن
        $sql_warehouse_created = "SELECT DISTINCT p.name, p.id
            FROM products p 
            WHERE p.is_warehouse_created = true AND p.created_by = ? AND p.name IS NOT NULL AND p.name != ''
            ORDER BY p.name ASC";
        
        $stmt = $pdo->prepare($sql_warehouse_created);
        $stmt->execute([$current_user_id]);
        $warehouse_products = $stmt->fetchAll();
        
        // دمج النتائج - عرض جميع المنتجات حتى لو كانت لها نفس الاسم
        $all_products = array_merge($specialized_products, $unspecialized_products, $warehouse_products);
        $unique_products = [];
        
        foreach ($all_products as $product) {
            // إضافة جميع المنتجات مع تمييزها بمعرف المنتج والسعر
            $display_name = $product['name'];
            if (isset($product['price']) && $product['price'] > 0) {
                $display_name .= ' (' . number_format($product['price'], 0) . ' د.ع)';
            }
            
            $unique_products[] = [
                'name' => $product['name'],
                'display_name' => $display_name,
                'id' => $product['id'],
                'price' => isset($product['price']) ? floatval($product['price']) : 0
            ];
        }
        
        // ترتيب النتائج
        usort($unique_products, function($a, $b) {
            return strcmp($a['name'], $b['name']);
        });
        
        // إزالة الحد الأقصى - جلب جميع المنتجات
        $suggestions = $unique_products;
        
        echo json_encode([
            'success' => true,
            'products' => $suggestions,
            'count' => count($suggestions)
        ], JSON_UNESCAPED_UNICODE);
        
    } catch (Exception $e) {
        echo json_encode([
            'success' => false,
            'message' => 'خطأ في جلب البيانات: ' . $e->getMessage()
        ], JSON_UNESCAPED_UNICODE);
    }
} elseif ($action === 'search') {
    $searchTerm = $_GET['q'] ?? '';
    
    if (empty($searchTerm)) {
        echo json_encode([
            'success' => false,
            'message' => 'يرجى إدخال مصطلح البحث'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
    
    try {
        // الحصول على معرف المستخدم الحالي
        $current_user_id = $_SESSION['user_id'] ?? null;
        
        if (!$current_user_id) {
            echo json_encode([
                'success' => false,
                'message' => 'لم يتم العثور على معرف المستخدم'
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }
        
        // تنظيف مصطلح البحث من المسافات الإضافية
        $searchTermClean = trim(preg_replace('/\s+/', ' ', $searchTerm));
        
        // البحث في المنتجات المخصصة للمخزن
        $sql_specialized = "SELECT DISTINCT p.name, p.id
            FROM products p 
            JOIN product_warehouse_prices pwp ON p.id = pwp.product_id
            JOIN warehouses w ON pwp.warehouse_id = w.id
            WHERE w.user_id = :user_id AND p.name IS NOT NULL AND p.name != '' 
            AND (p.name ILIKE :searchTerm OR p.name ILIKE :searchTermClean)
            ORDER BY p.name ASC";
        
        $stmt = $pdo->prepare($sql_specialized);
        $stmt->bindValue(':searchTerm', '%' . $searchTerm . '%', PDO::PARAM_STR);
        $stmt->bindValue(':searchTermClean', '%' . $searchTermClean . '%', PDO::PARAM_STR);
        $stmt->bindValue(':user_id', $current_user_id, PDO::PARAM_INT);
        $stmt->execute();
        $specialized_products = $stmt->fetchAll();
        
        // البحث في المنتجات غير المخصصة
        $sql_unspecialized = "SELECT DISTINCT p.name, p.id
            FROM products p 
            WHERE p.is_unspecialized = true AND p.name IS NOT NULL AND p.name != '' 
            AND (p.name ILIKE :searchTerm OR p.name ILIKE :searchTermClean)
            ORDER BY p.name ASC";
        
        $stmt = $pdo->prepare($sql_unspecialized);
        $stmt->bindValue(':searchTerm', '%' . $searchTerm . '%', PDO::PARAM_STR);
        $stmt->bindValue(':searchTermClean', '%' . $searchTermClean . '%', PDO::PARAM_STR);
        $stmt->execute();
        $unspecialized_products = $stmt->fetchAll();
        
        // البحث في المنتجات التي تم إنشاؤها من داخل المخزن
        $sql_warehouse_created = "SELECT DISTINCT p.name, p.id
            FROM products p 
            WHERE p.is_warehouse_created = true AND p.created_by = :user_id AND p.name IS NOT NULL AND p.name != '' 
            AND (p.name ILIKE :searchTerm OR p.name ILIKE :searchTermClean)
            ORDER BY p.name ASC";
        
        $stmt = $pdo->prepare($sql_warehouse_created);
        $stmt->bindValue(':searchTerm', '%' . $searchTerm . '%', PDO::PARAM_STR);
        $stmt->bindValue(':searchTermClean', '%' . $searchTermClean . '%', PDO::PARAM_STR);
        $stmt->bindValue(':user_id', $current_user_id, PDO::PARAM_INT);
        $stmt->execute();
        $warehouse_products = $stmt->fetchAll();
        
        // دمج النتائج - عرض جميع المنتجات حتى لو كانت لها نفس الاسم
        $all_products = array_merge($specialized_products, $unspecialized_products, $warehouse_products);
        $unique_products = [];
        
        foreach ($all_products as $product) {
            // إضافة جميع المنتجات مع تمييزها بمعرف المنتج والسعر
            $display_name = $product['name'];
            if (isset($product['price']) && $product['price'] > 0) {
                $display_name .= ' (' . number_format($product['price'], 0) . ' د.ع)';
            }
            
            $unique_products[] = [
                'name' => $product['name'],
                'display_name' => $display_name,
                'id' => $product['id'],
                'price' => isset($product['price']) ? floatval($product['price']) : 0
            ];
        }
        
        // ترتيب النتائج
        usort($unique_products, function($a, $b) {
            return strcmp($a['name'], $b['name']);
        });
        
        // إزالة الحد الأقصى - جلب جميع النتائج
        $suggestions = $unique_products;
        
        echo json_encode([
            'success' => true,
            'products' => $suggestions,
            'count' => count($suggestions),
            'searchTerm' => $searchTerm
        ], JSON_UNESCAPED_UNICODE);
        
    } catch (Exception $e) {
        echo json_encode([
            'success' => false,
            'message' => 'خطأ في البحث: ' . $e->getMessage()
        ], JSON_UNESCAPED_UNICODE);
    }
} elseif ($action === 'get_product_price') {
    $productId = $_GET['product_id'] ?? '';
    
    if (empty($productId)) {
        echo json_encode([
            'success' => false,
            'message' => 'يرجى تحديد معرف المنتج'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
    
    try {
        // الحصول على معرف المستخدم الحالي
        $current_user_id = $_SESSION['user_id'] ?? null;
        
        if (!$current_user_id) {
            echo json_encode([
                'success' => false,
                'message' => 'لم يتم العثور على معرف المستخدم'
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }
        
        // جلب سعر المنتج المخصص للمخزن
        $sql_specialized = "SELECT pwp.specific_purchase_price as price
            FROM products p 
            JOIN product_warehouse_prices pwp ON p.id = pwp.product_id
            JOIN warehouses w ON pwp.warehouse_id = w.id
            WHERE p.id = ? AND w.user_id = ?";
        
        $stmt = $pdo->prepare($sql_specialized);
        $stmt->execute([$productId, $current_user_id]);
        $specialized_product = $stmt->fetch();
        
        if ($specialized_product) {
            echo json_encode([
                'success' => true,
                'price' => number_format($specialized_product['price'], 2),
                'type' => 'specialized'
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }
        
        // جلب سعر المنتج غير المخصص
        $sql_unspecialized = "SELECT p.purchase_price as price
            FROM products p 
            WHERE p.id = ? AND p.is_unspecialized = true";
        
        $stmt = $pdo->prepare($sql_unspecialized);
        $stmt->execute([$productId]);
        $unspecialized_product = $stmt->fetch();
        
        if ($unspecialized_product) {
            echo json_encode([
                'success' => true,
                'price' => number_format($unspecialized_product['price'], 2),
                'type' => 'unspecialized'
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }
        
        // جلب سعر المنتج المنشأ من المخزن
        $sql_warehouse = "SELECT p.purchase_price as price
            FROM products p 
            WHERE p.id = ? AND p.is_warehouse_created = true AND p.created_by = ?";
        
        $stmt = $pdo->prepare($sql_warehouse);
        $stmt->execute([$productId, $current_user_id]);
        $warehouse_product = $stmt->fetch();
        
        if ($warehouse_product) {
            echo json_encode([
                'success' => true,
                'price' => number_format($warehouse_product['price'], 2),
                'type' => 'warehouse'
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }
        
        // إذا لم يتم العثور على المنتج
        echo json_encode([
            'success' => false,
            'message' => 'لم يتم العثور على سعر للمنتج'
        ], JSON_UNESCAPED_UNICODE);
        
    } catch (Exception $e) {
        echo json_encode([
            'success' => false,
            'message' => 'خطأ في جلب السعر: ' . $e->getMessage()
        ], JSON_UNESCAPED_UNICODE);
    }
} else {
    echo json_encode([
        'success' => false,
        'message' => 'إجراء غير صحيح'
    ], JSON_UNESCAPED_UNICODE);
}
?>
