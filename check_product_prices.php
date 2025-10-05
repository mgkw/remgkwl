<?php
require_once 'config/database.php';

try {
    $pdo = getDBConnection();
    
    echo "=== فحص أسعار منتج 3 باية ===\n\n";
    
    // فحص جدول product_warehouse_prices
    $sql = "SELECT pwp.*, w.name as warehouse_name, p.name as product_name
            FROM product_warehouse_prices pwp
            JOIN warehouses w ON pwp.warehouse_id = w.id
            JOIN products p ON pwp.product_id = p.id
            WHERE p.id = 73
            ORDER BY w.name";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute();
    $warehouse_prices = $stmt->fetchAll();
    
    echo "أسعار المخازن المحددة:\n";
    foreach ($warehouse_prices as $price) {
        echo "المخزن: {$price['warehouse_name']}, السعر: {$price['specific_purchase_price']}\n";
    }
    
    // فحص جدول products
    $sql = "SELECT id, name, purchase_price FROM products WHERE id = 73";
    $stmt = $pdo->prepare($sql);
    $stmt->execute();
    $product = $stmt->fetch();
    
    echo "\nالسعر الأساسي في جدول المنتجات:\n";
    echo "المنتج: {$product['name']}, السعر الأساسي: {$product['purchase_price']}\n";
    
    // فحص الاستعلام المستخدم في admin_products.php
    echo "\n=== فحص الاستعلام المستخدم في admin_products.php ===\n";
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
            WHERE p.id = 73
            ORDER BY w.name";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute();
    $results = $stmt->fetchAll();
    
    echo "نتائج الاستعلام:\n";
    foreach ($results as $result) {
        $display_price = $result['specific_purchase_price'] ?? $result['purchase_price'] ?? 0;
        echo "المخزن: {$result['warehouse_name']}, السعر المعروض: {$display_price}\n";
    }
    
} catch (PDOException $e) {
    echo "خطأ: " . $e->getMessage() . "\n";
}
?>
