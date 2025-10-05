<?php
require_once 'config/database.php';

echo "فحص بنية جداول قاعدة البيانات\n";
echo "================================\n";

try {
    $pdo = getDBConnection();
    
    // فحص أعمدة جدول product_warehouse_prices
    echo "أعمدة جدول product_warehouse_prices:\n";
    echo "====================================\n";
    $stmt = $pdo->query("SELECT column_name, data_type FROM information_schema.columns WHERE table_name = 'product_warehouse_prices' ORDER BY ordinal_position");
    $columns = $stmt->fetchAll();
    
    if (empty($columns)) {
        echo "❌ جدول product_warehouse_prices غير موجود\n\n";
        
        // البحث عن جداول مشابهة
        echo "البحث عن جداول المنتجات المتاحة:\n";
        echo "===============================\n";
        $stmt = $pdo->query("SELECT table_name FROM information_schema.tables WHERE table_name LIKE '%product%' ORDER BY table_name");
        $product_tables = $stmt->fetchAll();
        
        foreach ($product_tables as $table) {
            echo "- " . $table['table_name'] . "\n";
        }
    } else {
        foreach ($columns as $col) {
            echo "- {$col['column_name']} ({$col['data_type']})\n";
        }
    }
    
    echo "\n" . str_repeat("=", 50) . "\n";
    
    // فحص أعمدة جدول products
    echo "أعمدة جدول products:\n";
    echo "===================\n";
    $stmt = $pdo->query("SELECT column_name, data_type FROM information_schema.columns WHERE table_name = 'products' ORDER BY ordinal_position");
    $products_columns = $stmt->fetchAll();
    
    foreach ($products_columns as $col) {
        echo "- {$col['column_name']} ({$col['data_type']})\n";
    }
    
    echo "\n" . str_repeat("=", 50) . "\n";
    
    // فحص أعمدة جدول warehouses
    echo "أعمدة جدول warehouses:\n";
    echo "====================\n";
    $stmt = $pdo->query("SELECT column_name, data_type FROM information_schema.columns WHERE table_name = 'warehouses' ORDER BY ordinal_position");
    $warehouses_columns = $stmt->fetchAll();
    
    foreach ($warehouses_columns as $col) {
        echo "- {$col['column_name']} ({$col['data_type']})\n";
    }
    
    echo "\n" . str_repeat("=", 50) . "\n";
    
    // اقتراح الاستعلام الصحيح
    echo "الاستعلام المقترح:\n";
    echo "==================\n";
    echo "SELECT \n";
    echo "    p.id, p.name, p.description,\n";
    echo "    p.purchase_price, p.selling_price,\n";
    echo "    w.name as warehouse_name, w.id as warehouse_id,\n";
    echo "    u.username, u.id as user_id,\n";
    echo "    p.created_at, p.updated_at\n";
    echo "FROM products p \n";
    echo "LEFT JOIN warehouses w ON p.warehouse_id = w.id\n";
    echo "LEFT JOIN users u ON w.user_id = u.id\n";
    echo "ORDER BY p.name, w.name\n";
    
} catch (Exception $e) {
    echo "❌ خطأ: " . $e->getMessage() . "\n";
}
?>