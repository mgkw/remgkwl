<?php
require_once 'config/database.php';

set_time_limit(300); // 5 دقائق

echo "<!DOCTYPE html>
<html lang='ar' dir='rtl'>
<head>
    <meta charset='UTF-8'>
    <meta name='viewport' content='width=device-width, initial-scale=1.0'>
    <title>ترحيل الأسعار</title>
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

echo "<h2>🔄 ترحيل الأسعار من قاعدة البيانات المحلية</h2>";
echo "<hr>";

try {
    // الاتصال بقاعدة البيانات المحلية SQLite
    $sqlite_db = new PDO('sqlite:inventory (2).db');
    $sqlite_db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    echo "<div class='log-item log-success'>✅ تم الاتصال بقاعدة البيانات المحلية SQLite</div>";
    
    // الاتصال بقاعدة البيانات المركزية PostgreSQL
    $pgsql_db = getDBConnection();
    echo "<div class='log-item log-success'>✅ تم الاتصال بقاعدة البيانات المركزية PostgreSQL</div>";
    
    echo "<br><h4>📋 خطوة 1: جلب المستخدمين</h4>";
    
    // جلب المستخدمين من PostgreSQL
    $users_query = "SELECT id, username, full_name FROM users ORDER BY id";
    $users_stmt = $pgsql_db->query($users_query);
    $users = $users_stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo "<div class='log-item log-info'>📊 عدد المستخدمين: " . count($users) . "</div>";
    
    // عرض قائمة المستخدمين
    echo "<div class='stats-card'><strong>المستخدمين المتاحين:</strong><ul>";
    foreach ($users as $user) {
        echo "<li>ID: {$user['id']} - {$user['full_name']} (@{$user['username']})</li>";
    }
    echo "</ul></div>";
    
    echo "<br><h4>📦 خطوة 2: جلب المنتجات من SQLite</h4>";
    
    // جلب المنتجات من SQLite (الجدول اسمه product وليس products)
    $sqlite_products_query = "SELECT * FROM product ORDER BY id";
    $sqlite_products = $sqlite_db->query($sqlite_products_query)->fetchAll(PDO::FETCH_ASSOC);
    
    echo "<div class='log-item log-info'>📊 عدد المنتجات في SQLite: " . count($sqlite_products) . "</div>";
    
    // عرض عينة من المنتجات
    echo "<div class='stats-card'>";
    echo "<strong>عينة من المنتجات:</strong><br>";
    for ($i = 0; $i < min(5, count($sqlite_products)); $i++) {
        $p = $sqlite_products[$i];
        echo "• {$p['name']} - شراء: {$p['purchase_price']} - بيع: {$p['selling_price']}<br>";
    }
    if (count($sqlite_products) > 5) {
        echo "... و " . (count($sqlite_products) - 5) . " منتج آخر";
    }
    echo "</div>";
    
    echo "<br><h4>🔄 خطوة 3: ترحيل المنتجات والأسعار</h4>";
    
    $stats = [
        'products_added' => 0,
        'products_updated' => 0,
        'products_skipped' => 0,
        'custom_prices_added' => 0,
        'errors' => 0
    ];
    
    $pgsql_db->beginTransaction();
    
    foreach ($sqlite_products as $product) {
        try {
            // التحقق من وجود المنتج في PostgreSQL (بناءً على الاسم)
            $check_query = "SELECT id, user_id FROM products WHERE name = ?";
            $check_stmt = $pgsql_db->prepare($check_query);
            $check_stmt->execute([$product['name']]);
            $existing = $check_stmt->fetch(PDO::FETCH_ASSOC);
            
            $product_id = null;
            
            if ($existing) {
                // المنتج موجود - نحدث الأسعار فقط
                $product_id = $existing['id'];
                
                // تحديث الأسعار الأساسية
                $update_query = "UPDATE products 
                                SET purchase_price = ?, 
                                    selling_price = ?, 
                                    quantity = COALESCE(quantity, 0),
                                    updated_at = CURRENT_TIMESTAMP
                                WHERE id = ?";
                $update_stmt = $pgsql_db->prepare($update_query);
                $update_stmt->execute([
                    $product['purchase_price'],
                    $product['selling_price'],
                    $product_id
                ]);
                
                echo "<div class='log-item log-info'>🔄 تم تحديث: {$product['name']}</div>";
                $stats['products_updated']++;
                
            } else {
                // المنتج غير موجود - نضيفه كمنتج عام
                $insert_query = "INSERT INTO products 
                                (name, description, purchase_price, selling_price, 
                                 quantity, min_quantity, category, barcode, 
                                 is_global, user_id, created_by, created_at, updated_at)
                                VALUES (?, ?, ?, ?, ?, ?, ?, ?, true, NULL, ?, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
                                RETURNING id";
                $insert_stmt = $pgsql_db->prepare($insert_query);
                $insert_stmt->execute([
                    $product['name'],
                    $product['description'] ?? '',
                    $product['purchase_price'],
                    $product['selling_price'],
                    0, // quantity - سنتركه 0 افتراضياً
                    $product['min_quantity'] ?? 0,
                    '', // category - فارغ افتراضياً
                    '', // barcode - فارغ افتراضياً
                    1 // created_by - المستخدم الأول (admin)
                ]);
                
                $result = $insert_stmt->fetch(PDO::FETCH_ASSOC);
                $product_id = $result['id'];
                
                echo "<div class='log-item log-success'>✅ تم إضافة: {$product['name']}</div>";
                $stats['products_added']++;
            }
            
            // إضافة أسعار مخصصة للمستخدم الذي أنشأ المنتج في SQLite
            if ($product_id && isset($product['created_by']) && !empty($product['created_by'])) {
                // البحث عن المستخدم المقابل
                $user_match = null;
                foreach ($users as $user) {
                    if ($user['id'] == $product['created_by']) {
                        $user_match = $user;
                        break;
                    }
                }
                
                if ($user_match) {
                    // إضافة سعر مخصص لهذا المستخدم
                    $custom_price_query = "INSERT INTO product_user_prices 
                                          (product_id, user_id, purchase_price, selling_price, is_active, created_at, updated_at)
                                          VALUES (?, ?, ?, ?, true, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
                                          ON CONFLICT (product_id, user_id) 
                                          DO UPDATE SET 
                                            purchase_price = EXCLUDED.purchase_price,
                                            selling_price = EXCLUDED.selling_price,
                                            updated_at = CURRENT_TIMESTAMP";
                    $custom_stmt = $pgsql_db->prepare($custom_price_query);
                    $custom_stmt->execute([
                        $product_id,
                        $user_match['id'],
                        $product['purchase_price'],
                        $product['selling_price']
                    ]);
                    
                    echo "<div class='log-item log-warning'>💰 تم إضافة سعر مخصص للمستخدم: {$user_match['full_name']}</div>";
                    $stats['custom_prices_added']++;
                }
            }
            
            // إضافة سعر مخصص لجميع المستخدمين الآخرين (إذا كان هناك custom_price)
            if ($product_id && isset($product['custom_price']) && $product['custom_price'] > 0) {
                foreach ($users as $user) {
                    if ($user['id'] != $product['created_by']) {
                        $custom_price_query = "INSERT INTO product_user_prices 
                                              (product_id, user_id, purchase_price, selling_price, is_active, created_at, updated_at)
                                              VALUES (?, ?, ?, ?, true, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
                                              ON CONFLICT (product_id, user_id) 
                                              DO UPDATE SET 
                                                purchase_price = EXCLUDED.purchase_price,
                                                selling_price = EXCLUDED.selling_price,
                                                updated_at = CURRENT_TIMESTAMP";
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
            
        } catch (Exception $e) {
            echo "<div class='log-item log-error'>❌ خطأ في معالجة {$product['name']}: " . $e->getMessage() . "</div>";
            $stats['errors']++;
        }
    }
    
    $pgsql_db->commit();
    
    echo "<br><h4>📊 الإحصائيات النهائية</h4>";
    echo "<div class='stats-card'>";
    echo "<div class='row'>";
    echo "<div class='col-md-6'>";
    echo "<p><strong>✅ منتجات جديدة:</strong> {$stats['products_added']}</p>";
    echo "<p><strong>🔄 منتجات محدثة:</strong> {$stats['products_updated']}</p>";
    echo "<p><strong>💰 أسعار مخصصة:</strong> {$stats['custom_prices_added']}</p>";
    echo "</div>";
    echo "<div class='col-md-6'>";
    echo "<p><strong>⏭️ منتجات متجاوزة:</strong> {$stats['products_skipped']}</p>";
    echo "<p><strong>❌ أخطاء:</strong> {$stats['errors']}</p>";
    echo "<p><strong>📦 الإجمالي:</strong> " . count($sqlite_products) . "</p>";
    echo "</div>";
    echo "</div>";
    echo "</div>";
    
    echo "<br><div class='alert alert-success'>";
    echo "<h5>✅ تم الترحيل بنجاح!</h5>";
    echo "<p>تم ترحيل المنتجات والأسعار من قاعدة البيانات المحلية إلى المركزية.</p>";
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