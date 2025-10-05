<?php
require_once 'config/database.php';

try {
    // الاتصال بقاعدة البيانات المحلية SQLite
    $sqlite = new PDO('sqlite:inventory (2).db');
    $sqlite->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    // الاتصال بقاعدة البيانات PostgreSQL
    $pdo = getDBConnection();
    
    echo "🔄 بدء عملية نقل البيانات الحقيقية من SQLite إلى PostgreSQL...\n\n";
    
    // حذف جميع البيانات من PostgreSQL
    echo "🗑️ حذف البيانات الموجودة من PostgreSQL...\n";
    $tables = ['transactions', 'list_items', 'lists', 'products', 'users'];
    foreach ($tables as $table) {
        $pdo->exec("DELETE FROM $table");
        echo "  ✅ تم حذف جدول $table\n";
    }
    
    // إعادة تعيين التسلسل
    $pdo->exec("ALTER SEQUENCE users_id_seq RESTART WITH 1");
    $pdo->exec("ALTER SEQUENCE products_id_seq RESTART WITH 1");
    $pdo->exec("ALTER SEQUENCE lists_id_seq RESTART WITH 1");
    $pdo->exec("ALTER SEQUENCE list_items_id_seq RESTART WITH 1");
    $pdo->exec("ALTER SEQUENCE transactions_id_seq RESTART WITH 1");
    echo "  ✅ تم إعادة تعيين التسلسل\n\n";
    
    // نقل المستخدمين
    echo "👥 نقل المستخدمين...\n";
    $stmt = $sqlite->query("SELECT * FROM user");
    $users = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $insertUser = $pdo->prepare("INSERT INTO users (username, password, full_name, email, phone, user_type, is_active, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
    
    foreach ($users as $user) {
        // تحويل role إلى user_type
        $userType = ($user['role'] == 'admin' || $user['role'] == 'manager') ? 'owner' : 'user';
        
        $insertUser->execute([
            $user['username'],
            $user['password_hash'], // استخدام password_hash كما هو
            $user['username'], // استخدام username كـ full_name
            $user['username'] . '@motdirect.com', // إنشاء email
            null, // لا يوجد phone في البيانات الأصلية
            $userType,
            $user['is_active'] ? true : false,
            $user['created_at'],
            $user['created_at'] // استخدام created_at كـ updated_at
        ]);
    }
    echo "  ✅ تم نقل " . count($users) . " مستخدم\n";
    
    // نقل المنتجات
    echo "📦 نقل المنتجات...\n";
    $stmt = $sqlite->query("SELECT p.*, i.quantity FROM product p LEFT JOIN inventory i ON p.id = i.product_id");
    $products = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $insertProduct = $pdo->prepare("INSERT INTO products (name, description, purchase_price, selling_price, quantity, min_quantity, category, barcode, created_by, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    
    foreach ($products as $product) {
        $insertProduct->execute([
            $product['name'],
            $product['description'],
            $product['purchase_price'],
            $product['selling_price'],
            $product['quantity'] ?: 0, // استخدام كمية المخزن أو 0
            $product['min_quantity'] ?: 0,
            'عام', // فئة افتراضية
            null, // لا يوجد barcode في البيانات الأصلية
            $product['created_by'],
            $product['created_at'],
            $product['updated_at']
        ]);
    }
    echo "  ✅ تم نقل " . count($products) . " منتج\n";
    
    // نقل المبيعات كقوائم
    echo "📋 نقل المبيعات كقوائم...\n";
    $stmt = $sqlite->query("SELECT * FROM sale ORDER BY sale_date");
    $sales = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $insertList = $pdo->prepare("INSERT INTO lists (name, description, total_amount, status, created_by, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?)");
    
    foreach ($sales as $sale) {
        $insertList->execute([
            'فاتورة ' . $sale['invoice_number'],
            'عميل: ' . $sale['customer_name'],
            $sale['total_amount'],
            'completed',
            $sale['created_by'],
            $sale['sale_date'],
            $sale['sale_date']
        ]);
    }
    echo "  ✅ تم نقل " . count($sales) . " فاتورة كقائمة\n";
    
    // نقل عناصر المبيعات
    echo "🛒 نقل عناصر المبيعات...\n";
    $stmt = $sqlite->query("SELECT si.*, s.sale_date FROM sale_item si JOIN sale s ON si.sale_id = s.id");
    $saleItems = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $insertListItem = $pdo->prepare("INSERT INTO list_items (list_id, product_id, quantity, unit_price, total_price, created_at) VALUES (?, ?, ?, ?, ?, ?)");
    
    foreach ($saleItems as $item) {
        $insertListItem->execute([
            $item['sale_id'], // استخدام sale_id كـ list_id
            $item['product_id'],
            $item['quantity'],
            $item['unit_price'],
            $item['total_price'],
            $item['sale_date']
        ]);
    }
    echo "  ✅ تم نقل " . count($saleItems) . " عنصر مبيعات\n";
    
    // نقل الحركات المالية من المبيعات
    echo "💰 نقل الحركات المالية...\n";
    $stmt = $sqlite->query("SELECT * FROM sale");
    $sales = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $insertTransaction = $pdo->prepare("INSERT INTO transactions (type, category, amount, description, reference_id, reference_type, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
    
    foreach ($sales as $sale) {
        $insertTransaction->execute([
            'income',
            'مبيعات',
            $sale['total_amount'],
            'فاتورة ' . $sale['invoice_number'] . ' - عميل: ' . $sale['customer_name'],
            $sale['id'],
            'list',
            $sale['created_by'],
            $sale['sale_date']
        ]);
    }
    echo "  ✅ تم نقل " . count($sales) . " حركة مالية\n";
    
    echo "\n🎉 تم نقل جميع البيانات الحقيقية بنجاح!\n";
    
    // عرض ملخص البيانات المنقولة
    echo "\n📊 ملخص البيانات المنقولة:\n";
    echo "  👥 المستخدمين: " . count($users) . "\n";
    echo "  📦 المنتجات: " . count($products) . "\n";
    echo "  📋 القوائم (فواتير): " . count($sales) . "\n";
    echo "  🛒 عناصر القوائم: " . count($saleItems) . "\n";
    echo "  💰 الحركات المالية: " . count($sales) . "\n";
    
    // عرض عينة من البيانات
    echo "\n🔍 عينة من البيانات المنقولة:\n";
    
    // عينة من المستخدمين
    $stmt = $pdo->query("SELECT username, user_type FROM users LIMIT 5");
    $sampleUsers = $stmt->fetchAll();
    echo "  👥 المستخدمين:\n";
    foreach ($sampleUsers as $user) {
        echo "    - {$user['username']} ({$user['user_type']})\n";
    }
    
    // عينة من المنتجات
    $stmt = $pdo->query("SELECT name, selling_price, quantity FROM products LIMIT 5");
    $sampleProducts = $stmt->fetchAll();
    echo "  📦 المنتجات:\n";
    foreach ($sampleProducts as $product) {
        echo "    - {$product['name']} - {$product['selling_price']} دينار عراقي - الكمية: {$product['quantity']}\n";
    }
    
    // إحصائيات مالية
    $stmt = $pdo->query("SELECT SUM(amount) as total FROM transactions WHERE type = 'income'");
    $totalIncome = $stmt->fetchColumn();
    echo "  💰 إجمالي المبيعات: " . number_format($totalIncome, 2) . " دينار عراقي\n";
    
} catch (PDOException $e) {
    echo "❌ خطأ في نقل البيانات: " . $e->getMessage() . "\n";
} catch (Exception $e) {
    echo "❌ خطأ عام: " . $e->getMessage() . "\n";
}
?>
