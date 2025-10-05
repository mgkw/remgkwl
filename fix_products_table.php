<?php
// إصلاح قاعدة البيانات - إنشاء جدول products إذا لم يكن موجوداً
require_once 'config/database.php';

echo "إصلاح قاعدة البيانات - جدول المنتجات\n";
echo "=====================================\n";

try {
    $pdo = getDBConnection();
    
    // فحص إذا كان جدول products موجود
    $check_sql = "SELECT table_name FROM information_schema.tables WHERE table_name = 'products'";
    $stmt = $pdo->query($check_sql);
    $products_table_exists = $stmt->rowCount() > 0;
    
    if (!$products_table_exists) {
        echo "جدول products غير موجود، سيتم إنشاؤه...\n";
        
        // إنشاء جدول products
        $create_products = "
        CREATE TABLE products (
            id SERIAL PRIMARY KEY,
            name VARCHAR(255) NOT NULL,
            description TEXT,
            purchase_price DECIMAL(10,2) DEFAULT 0,
            selling_price DECIMAL(10,2) DEFAULT 0,
            user_id INTEGER REFERENCES users(id),
            warehouse_id INTEGER REFERENCES warehouses(id),
            category VARCHAR(100),
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )";
        
        $pdo->exec($create_products);
        echo "✓ تم إنشاء جدول products بنجاح\n";
        
        // نسخ البيانات من جدول product إلى products
        echo "نسخ البيانات من جدول product...\n";
        
        $copy_sql = "
        INSERT INTO products (id, name, description, purchase_price, selling_price, user_id, warehouse_id, created_at)
        SELECT id, name, description, purchase_price, selling_price, created_by, warehouse_id, created_at
        FROM product
        ";
        
        $pdo->exec($copy_sql);
        echo "✓ تم نسخ البيانات بنجاح\n";
        
        // تحديث sequence
        $pdo->exec("SELECT setval('products_id_seq', (SELECT MAX(id) FROM products))");
        echo "✓ تم تحديث sequence\n";
        
    } else {
        echo "جدول products موجود بالفعل\n";
    }
    
    // عرض إحصائيات
    $product_count = $pdo->query("SELECT COUNT(*) FROM product")->fetchColumn();
    $products_count = $pdo->query("SELECT COUNT(*) FROM products")->fetchColumn();
    
    echo "\nالإحصائيات:\n";
    echo "============\n";
    echo "عدد المنتجات في جدول product: $product_count\n";
    echo "عدد المنتجات في جدول products: $products_count\n";
    
    echo "\n✅ تم إصلاح قاعدة البيانات بنجاح!\n";
    
} catch (PDOException $e) {
    echo "❌ خطأ: " . $e->getMessage() . "\n";
}
?>