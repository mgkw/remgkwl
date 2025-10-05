<?php
require_once 'config/database.php';

set_time_limit(300); // 5 دقائق

echo "<!DOCTYPE html>
<html lang='ar' dir='rtl'>
<head>
    <meta charset='UTF-8'>
    <meta name='viewport' content='width=device-width, initial-scale=1.0'>
    <title>ترحيل المنتجات بشكل صحيح</title>
    <link href='https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css' rel='stylesheet'>
    <link href='https://fonts.googleapis.com/css2?family=Cairo:wght@200;300;400;500;600;700;800;900&display=swap' rel='stylesheet'>
    <style>
        body {
            font-family: 'Cairo', sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            padding: 20px;
        }
        .container {
            background: white;
            border-radius: 15px;
            padding: 30px;
            box-shadow: 0 15px 35px rgba(0,0,0,0.1);
            max-width: 900px;
            margin: 30px auto;
        }
        .log-item {
            padding: 8px 12px;
            margin: 5px 0;
            border-radius: 5px;
            border-left: 4px solid;
        }
        .log-success {
            background: #d4edda;
            border-color: #28a745;
            color: #155724;
        }
        .log-info {
            background: #d1ecf1;
            border-color: #17a2b8;
            color: #0c5460;
        }
        .log-warning {
            background: #fff3cd;
            border-color: #ffc107;
            color: #856404;
        }
        .log-error {
            background: #f8d7da;
            border-color: #dc3545;
            color: #721c24;
        }
        .stats-card {
            background: #f8f9fa;
            padding: 15px;
            border-radius: 8px;
            margin: 10px 0;
        }
    </style>
</head>
<body>
<div class='container'>";

echo "<h2>🔄 ترحيل المنتجات بشكل صحيح</h2>";
echo "<hr>";

try {
    // الاتصال بقاعدة البيانات المحلية SQLite
    $sqlite_db = new PDO('sqlite:inventory (2).db');
    $sqlite_db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    echo "<div class='log-item log-success'>✅ تم الاتصال بقاعدة البيانات المحلية SQLite</div>";
    
    // الاتصال بقاعدة البيانات المركزية PostgreSQL
    $pgsql_db = getDBConnection();
    echo "<div class='log-item log-success'>✅ تم الاتصال بقاعدة البيانات المركزية PostgreSQL</div>";
    
    echo "<br><h4>🗑️ خطوة 1: حذف البيانات الحالية</h4>";
    
    // حذف الجداول المرتبطة أولاً (بترتيب صحيح)
    $tables_to_clear = [
        'product_user_prices',
        'list_items', 
        'transactions',
        'user_sessions',
        'lists',
        'products'
    ];
    
    foreach ($tables_to_clear as $table) {
        try {
            $pgsql_db->exec("DELETE FROM $table");
            echo "<div class='log-item log-warning'>🗑️ تم حذف جدول: $table</div>";
        } catch (PDOException $e) {
            echo "<div class='log-item log-info'>ℹ️ جدول $table: " . $e->getMessage() . "</div>";
        }
    }
    
    // إعادة تعيين التسلسلات
    $sequences = ['products_id_seq', 'product_user_prices_id_seq', 'list_items_id_seq', 'lists_id_seq', 'transactions_id_seq', 'user_sessions_id_seq'];
    foreach ($sequences as $seq) {
        try {
            $pgsql_db->exec("ALTER SEQUENCE $seq RESTART WITH 1");
        } catch (PDOException $e) {
            // تجاهل أخطاء التسلسلات غير الموجودة
        }
    }
    echo "<div class='log-item log-info'>🔄 تم إعادة تعيين التسلسلات</div>";
    
    echo "<br><h4>👥 خطوة 2: جلب المستخدمين</h4>";
    
    // جلب المستخدمين من PostgreSQL
    $users_query = "SELECT id, username, full_name FROM users ORDER BY id";
    $users_stmt = $pgsql_db->query($users_query);
    $users = $users_stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo "<div class='log-item log-info'>📊 عدد المستخدمين: " . count($users) . "</div>";
    
    // إنشاء مصفوفة للمستخدمين للوصول السريع
    $users_by_id = [];
    foreach ($users as $user) {
        $users_by_id[$user['id']] = $user;
    }
    
    echo "<br><h4>📦 خطوة 3: جلب المنتجات من SQLite</h4>";
    
    // جلب المنتجات من SQLite
    $sqlite_products_query = "SELECT * FROM product ORDER BY id";
    $sqlite_products = $sqlite_db->query($sqlite_products_query)->fetchAll(PDO::FETCH_ASSOC);
    
    echo "<div class='log-item log-info'>📊 عدد المنتجات في SQLite: " . count($sqlite_products) . "</div>";
    
    echo "<br><h4>🔄 خطوة 4: ترحيل المنتجات</h4>";
    
    $stats = [
        'products_added' => 0,
        'custom_prices_added' => 0,
        'errors' => 0,
        'user_products' => [],
        'global_products' => []
    ];
    
    $pgsql_db->beginTransaction();
    
    foreach ($sqlite_products as $product) {
        try {
            // التحقق من حالة الـ transaction
            if (!$pgsql_db->inTransaction()) {
                $pgsql_db->beginTransaction();
            }
            // تحديد نوع المنتج: خاص بالمستخدم أو عام
            $is_global = false; // افتراضياً خاص
            $owner_user_id = null;
            
            // إذا كان المنتج له created_by صالح، نجعله خاص بهذا المستخدم
            if (isset($product['created_by']) && isset($users_by_id[$product['created_by']])) {
                $is_global = false;
                $owner_user_id = $product['created_by'];
            } else {
                // إذا لم يكن له created_by صالح، نجعله عام
                $is_global = true;
                $owner_user_id = null;
            }
            
            // إضافة المنتج
            $insert_query = "INSERT INTO products 
                            (name, description, purchase_price, selling_price, 
                             quantity, min_quantity, category, barcode, 
                             is_global, user_id, created_by, created_at, updated_at)
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP)
                            RETURNING id";
            $insert_stmt = $pgsql_db->prepare($insert_query);
            $insert_stmt->execute([
                $product['name'],
                $product['description'] ?? '',
                $product['purchase_price'],
                $product['selling_price'],
                $product['min_quantity'] ?? 0, // quantity
                $product['min_quantity'] ?? 0, // min_quantity
                '', // category
                null, // barcode - null بدلاً من string فارغ
                $is_global ? 'true' : 'false', // تحويل boolean إلى string
                $owner_user_id,
                $product['created_by'] ?? 1, // created_by
                $product['created_at'] ?? date('Y-m-d H:i:s')
            ]);
            
            $result = $insert_stmt->fetch(PDO::FETCH_ASSOC);
            $product_id = $result['id'];
            
            if ($is_global) {
                $stats['global_products'][] = $product['name'];
                echo "<div class='log-item log-success'>🌍 منتج عام: {$product['name']}</div>";
            } else {
                $stats['user_products'][] = $product['name'];
                echo "<div class='log-item log-info'>👤 منتج خاص: {$product['name']} (المستخدم: {$users_by_id[$product['created_by']]['full_name']})</div>";
            }
            
            $stats['products_added']++;
            
            // إضافة أسعار مخصصة للمنتجات العامة
            if ($is_global) {
                // إضافة سعر مخصص للمستخدم الذي أنشأ المنتج (إذا كان موجوداً)
                if (isset($product['created_by']) && isset($users_by_id[$product['created_by']])) {
                    $custom_price_query = "INSERT INTO product_user_prices 
                                          (product_id, user_id, purchase_price, selling_price, is_active, created_at, updated_at)
                                          VALUES (?, ?, ?, ?, true, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)";
                    $custom_stmt = $pgsql_db->prepare($custom_price_query);
                    $custom_stmt->execute([
                        $product_id,
                        $product['created_by'],
                        $product['purchase_price'],
                        $product['selling_price']
                    ]);
                    $stats['custom_prices_added']++;
                }
                
                // إضافة سعر مخصص لجميع المستخدمين الآخرين (إذا كان هناك custom_price)
                if (isset($product['custom_price']) && $product['custom_price'] > 0) {
                    foreach ($users as $user) {
                        if ($user['id'] != $product['created_by']) {
                            $custom_price_query = "INSERT INTO product_user_prices 
                                                  (product_id, user_id, purchase_price, selling_price, is_active, created_at, updated_at)
                                                  VALUES (?, ?, ?, ?, true, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)";
                            $custom_stmt = $pgsql_db->prepare($custom_price_query);
                            $custom_stmt->execute([
                                $product_id,
                                $user['id'],
                                $product['purchase_price'],
                                $product['custom_price'] // استخدام custom_price كسعر بيع مخصص
                            ]);
                            $stats['custom_prices_added']++;
                        }
                    }
                }
            }
            
        } catch (Exception $e) {
            echo "<div class='log-item log-error'>❌ خطأ في معالجة {$product['name']}: " . $e->getMessage() . "</div>";
            $stats['errors']++;
            
            // إعادة بدء الـ transaction إذا فشلت
            if ($pgsql_db->inTransaction()) {
                $pgsql_db->rollBack();
            }
            $pgsql_db->beginTransaction();
        }
    }
    
    $pgsql_db->commit();
    
    echo "<br><h4>📊 الإحصائيات النهائية</h4>";
    echo "<div class='stats-card'>";
    echo "<div class='row'>";
    echo "<div class='col-md-6'>";
    echo "<p><strong>✅ إجمالي المنتجات:</strong> {$stats['products_added']}</p>";
    echo "<p><strong>🌍 المنتجات العامة:</strong> " . count($stats['global_products']) . "</p>";
    echo "<p><strong>👤 المنتجات الخاصة:</strong> " . count($stats['user_products']) . "</p>";
    echo "</div>";
    echo "<div class='col-md-6'>";
    echo "<p><strong>💰 الأسعار المخصصة:</strong> {$stats['custom_prices_added']}</p>";
    echo "<p><strong>❌ أخطاء:</strong> {$stats['errors']}</p>";
    echo "<p><strong>📦 الإجمالي:</strong> " . count($sqlite_products) . "</p>";
    echo "</div>";
    echo "</div>";
    echo "</div>";
    
    // عرض عينة من المنتجات
    echo "<div class='stats-card'>";
    echo "<h6>🌍 عينة من المنتجات العامة:</h6>";
    for ($i = 0; $i < min(5, count($stats['global_products'])); $i++) {
        echo "• {$stats['global_products'][$i]}<br>";
    }
    if (count($stats['global_products']) > 5) {
        echo "... و " . (count($stats['global_products']) - 5) . " منتج آخر";
    }
    echo "</div>";
    
    echo "<div class='stats-card'>";
    echo "<h6>👤 عينة من المنتجات الخاصة:</h6>";
    for ($i = 0; $i < min(5, count($stats['user_products'])); $i++) {
        echo "• {$stats['user_products'][$i]}<br>";
    }
    if (count($stats['user_products']) > 5) {
        echo "... و " . (count($stats['user_products']) - 5) . " منتج آخر";
    }
    echo "</div>";
    
    echo "<br><div class='alert alert-success'>";
    echo "<h5>✅ تم الترحيل بنجاح!</h5>";
    echo "<p>تم ترحيل المنتجات مع توزيعها الصحيح بين العامة والخاصة.</p>";
    echo "</div>";
    
    echo "<div class='d-grid gap-2'>";
    echo "<a href='products.php' class='btn btn-primary btn-lg'>📦 عرض المنتجات</a>";
    echo "<a href='product_prices.php' class='btn btn-warning btn-lg'>💰 عرض الأسعار المخصصة</a>";
    echo "</div>";
    
} catch (PDOException $e) {
    if (isset($pgsql_db) && $pgsql_db->inTransaction()) {
        $pgsql_db->rollBack();
    }
    echo "<div class='log-item log-error'>";
    echo "<h5>❌ خطأ في عملية الترحيل:</h5>";
    echo "<p>" . $e->getMessage() . "</p>";
    echo "</div>";
} catch (Exception $e) {
    echo "<div class='log-item log-error'>";
    echo "<h5>❌ خطأ عام:</h5>";
    echo "<p>" . $e->getMessage() . "</p>";
    echo "</div>";
}

echo "</div>"; // container
echo "</body></html>";
?>