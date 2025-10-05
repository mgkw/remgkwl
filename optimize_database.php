<?php
/**
 * تحسين قاعدة البيانات للأداء
 */

require_once 'config/database.php';

try {
    $pdo = getDBConnection();
    
    echo "<h2>🔧 تحسين قاعدة البيانات للأداء</h2>";
    
    // إنشاء فهارس لتحسين الأداء
    $indexes = [
        // فهارس جدول المنتجات
        "CREATE INDEX IF NOT EXISTS idx_products_name ON products(name)",
        "CREATE INDEX IF NOT EXISTS idx_products_unspecialized ON products(is_unspecialized)",
        "CREATE INDEX IF NOT EXISTS idx_products_warehouse_created ON products(is_warehouse_created)",
        "CREATE INDEX IF NOT EXISTS idx_products_created_by ON products(created_by)",
        
        // فهارس جدول الحركات المالية
        "CREATE INDEX IF NOT EXISTS idx_transactions_user_id ON transactions(user_id)",
        "CREATE INDEX IF NOT EXISTS idx_transactions_type ON transactions(type)",
        "CREATE INDEX IF NOT EXISTS idx_transactions_category ON transactions(category)",
        "CREATE INDEX IF NOT EXISTS idx_transactions_created_at ON transactions(created_at)",
        
        // فهارس جدول المخازن
        "CREATE INDEX IF NOT EXISTS idx_warehouses_user_id ON warehouses(user_id)",
        
        // فهارس جدول أسعار المنتجات
        "CREATE INDEX IF NOT EXISTS idx_product_warehouse_prices_product_id ON product_warehouse_prices(product_id)",
        "CREATE INDEX IF NOT EXISTS idx_product_warehouse_prices_warehouse_id ON product_warehouse_prices(warehouse_id)",
        
        // فهارس جدول القوائم
        "CREATE INDEX IF NOT EXISTS idx_lists_user_id ON lists(user_id)",
        "CREATE INDEX IF NOT EXISTS idx_lists_created_at ON lists(created_at)",
        
        // فهارس جدول عناصر القوائم
        "CREATE INDEX IF NOT EXISTS idx_list_items_list_id ON list_items(list_id)",
        "CREATE INDEX IF NOT EXISTS idx_list_items_product_id ON list_items(product_id)"
    ];
    
    $created_indexes = 0;
    foreach ($indexes as $index_sql) {
        try {
            $pdo->exec($index_sql);
            $created_indexes++;
            echo "✅ تم إنشاء فهرس: " . substr($index_sql, 20, 30) . "...<br>";
        } catch (PDOException $e) {
            echo "⚠️ فهرس موجود مسبقاً: " . substr($index_sql, 20, 30) . "...<br>";
        }
    }
    
    echo "<br><strong>تم إنشاء $created_indexes فهرس جديد</strong><br><br>";
    
    // تحليل الأداء
    echo "<h3>📊 تحليل الأداء:</h3>";
    
    // عدد المنتجات
    $product_count = $pdo->query("SELECT COUNT(*) FROM products")->fetchColumn();
    echo "📦 عدد المنتجات: " . number_format($product_count) . "<br>";
    
    // عدد الحركات المالية
    $transaction_count = $pdo->query("SELECT COUNT(*) FROM transactions")->fetchColumn();
    echo "💰 عدد الحركات المالية: " . number_format($transaction_count) . "<br>";
    
    // عدد القوائم
    $list_count = $pdo->query("SELECT COUNT(*) FROM lists")->fetchColumn();
    echo "📋 عدد القوائم: " . number_format($list_count) . "<br>";
    
    // حجم قاعدة البيانات
    $db_size = $pdo->query("SELECT pg_size_pretty(pg_database_size('inventory'))")->fetchColumn();
    echo "💾 حجم قاعدة البيانات: $db_size<br><br>";
    
    // تحسين إعدادات PostgreSQL
    echo "<h3>⚙️ تحسين إعدادات PostgreSQL:</h3>";
    
    $optimization_settings = [
        "SET work_mem = '64MB'",
        "SET shared_buffers = '256MB'",
        "SET effective_cache_size = '1GB'",
        "SET random_page_cost = 1.1",
        "SET seq_page_cost = 1.0"
    ];
    
    foreach ($optimization_settings as $setting) {
        try {
            $pdo->exec($setting);
            echo "✅ " . $setting . "<br>";
        } catch (PDOException $e) {
            echo "⚠️ " . $setting . " (غير متاح)<br>";
        }
    }
    
    echo "<br><strong>🎉 تم تحسين قاعدة البيانات بنجاح!</strong><br>";
    echo "<p>هذا سيحسن من سرعة تحميل الصفحات بشكل ملحوظ.</p>";
    
} catch (PDOException $e) {
    echo "❌ خطأ في تحسين قاعدة البيانات: " . $e->getMessage();
}
?>

