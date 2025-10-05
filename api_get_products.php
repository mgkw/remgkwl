<?php
require_once 'config/database.php';
require_once 'includes/functions.php';

// منع الكاش للأجهزة المحمولة
header('Cache-Control: no-cache, no-store, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: Thu, 01 Jan 1970 00:00:00 GMT');

// التحقق من تسجيل الدخول
if (!isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'غير مخول']);
    exit;
}

// تحسين الأداء للأجهزة المحمولة
if (isset($_SERVER['HTTP_USER_AGENT']) && 
    preg_match('/iPhone|iPad|iPod|Android/i', $_SERVER['HTTP_USER_AGENT'])) {
    ini_set('memory_limit', '256M');
    set_time_limit(30);
}

header('Content-Type: application/json');

try {
    $pdo = getDBConnection();
    $user_id = $_SESSION['user_id']; // استخدام session مباشرة
    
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
    $stmt->execute([$user_id]);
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
    $stmt->execute([$user_id]);
    $warehouse_products = $stmt->fetchAll();
    
    // دمج النتائج
    $all_products = array_merge($specialized_products, $unspecialized_products, $warehouse_products);
    
    // تحويل البيانات إلى التنسيق المطلوب
    $unique_products = [];
    
    foreach ($all_products as $product) {
        $unique_products[] = [
            'id' => $product['id'],
            'name' => $product['name'],
            'price' => floatval($product['warehouse_purchase_price']),
            'purchase_price' => floatval($product['warehouse_purchase_price']),
            'warehouse_purchase_price' => floatval($product['warehouse_purchase_price']),
            'warehouse_selling_price' => floatval($product['warehouse_selling_price']),
            'product_type' => $product['product_type'],
            'created_by_name' => $product['created_by_name'] ?? '',
            'description' => $product['description'] ?? '',
            'category' => $product['category'] ?? '',
            'barcode' => $product['barcode'] ?? '',
            'quantity' => intval($product['quantity'] ?? 0),
            'min_quantity' => intval($product['min_quantity'] ?? 0),
            'is_global' => $product['is_global'] ?? 'false',
            'is_unspecialized' => $product['is_unspecialized'] ?? false,
            'is_warehouse_created' => $product['is_warehouse_created'] ?? false,
            'created_at' => $product['created_at'] ?? '',
            'updated_at' => $product['updated_at'] ?? ''
        ];
    }
    
    echo json_encode([
        'success' => true,
        'products' => $unique_products,
        'count' => count($unique_products),
        'breakdown' => [
            'specialized' => count($specialized_products),
            'unspecialized' => count($unspecialized_products),
            'warehouse_created' => count($warehouse_products),
            'unique' => count($unique_products)
        ]
    ]);
    
} catch (Exception $e) {
    error_log('خطأ في جلب المنتجات: ' . $e->getMessage());
    echo json_encode([
        'success' => false,
        'message' => 'حدث خطأ في جلب المنتجات: ' . $e->getMessage()
    ]);
}
?>