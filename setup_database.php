<?php
require_once 'config/database.php';

try {
    $pdo = getDBConnection();
    echo "<h2>بدء إعداد قاعدة البيانات...</h2>";

    // إنشاء جدول المستخدمين
    $sql_users = "
    CREATE TABLE IF NOT EXISTS users (
        id SERIAL PRIMARY KEY,
        username VARCHAR(50) UNIQUE NOT NULL,
        email VARCHAR(100) UNIQUE NOT NULL,
        password VARCHAR(255) NOT NULL,
        full_name VARCHAR(100) NOT NULL,
        role VARCHAR(20) DEFAULT 'user' CHECK (role IN ('owner', 'user')),
        is_active BOOLEAN DEFAULT true,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )";
    
    $pdo->exec($sql_users);
    echo "✅ تم إنشاء جدول المستخدمين<br>";

    // إنشاء جدول المنتجات
    $sql_products = "
    CREATE TABLE IF NOT EXISTS products (
        id SERIAL PRIMARY KEY,
        name VARCHAR(200) NOT NULL,
        description TEXT,
        purchase_price DECIMAL(10,2) NOT NULL,
        selling_price DECIMAL(10,2) NOT NULL,
        quantity INTEGER DEFAULT 0,
        min_quantity INTEGER DEFAULT 0,
        category VARCHAR(100),
        barcode VARCHAR(50),
        user_id INTEGER REFERENCES users(id) ON DELETE CASCADE,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )";
    
    $pdo->exec($sql_products);
    echo "✅ تم إنشاء جدول المنتجات<br>";

    // إنشاء جدول القوائم
    $sql_lists = "
    CREATE TABLE IF NOT EXISTS lists (
        id SERIAL PRIMARY KEY,
        name VARCHAR(200) NOT NULL,
        description TEXT,
        user_id INTEGER REFERENCES users(id) ON DELETE CASCADE,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )";
    
    $pdo->exec($sql_lists);
    echo "✅ تم إنشاء جدول القوائم<br>";

    // إنشاء جدول عناصر القوائم
    $sql_list_items = "
    CREATE TABLE IF NOT EXISTS list_items (
        id SERIAL PRIMARY KEY,
        list_id INTEGER REFERENCES lists(id) ON DELETE CASCADE,
        product_name VARCHAR(200) NOT NULL,
        purchase_price DECIMAL(10,2) NOT NULL,
        quantity INTEGER NOT NULL DEFAULT 1,
        total_price DECIMAL(10,2) GENERATED ALWAYS AS (purchase_price * quantity) STORED,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )";
    
    $pdo->exec($sql_list_items);
    echo "✅ تم إنشاء جدول عناصر القوائم<br>";

    // إنشاء جدول الحركات المالية
    $sql_transactions = "
    CREATE TABLE IF NOT EXISTS transactions (
        id SERIAL PRIMARY KEY,
        type VARCHAR(20) NOT NULL CHECK (type IN ('income', 'expense')),
        category VARCHAR(50),
        amount DECIMAL(10,2) NOT NULL,
        description TEXT,
        user_id INTEGER REFERENCES users(id) ON DELETE CASCADE,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )";
    
    $pdo->exec($sql_transactions);
    echo "✅ تم إنشاء جدول الحركات المالية<br>";

    // إنشاء جدول الجلسات
    $sql_sessions = "
    CREATE TABLE IF NOT EXISTS user_sessions (
        id SERIAL PRIMARY KEY,
        user_id INTEGER REFERENCES users(id) ON DELETE CASCADE,
        session_token VARCHAR(255) UNIQUE NOT NULL,
        expires_at TIMESTAMP NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )";
    
    $pdo->exec($sql_sessions);
    echo "✅ تم إنشاء جدول الجلسات<br>";

    // إنشاء فهارس لتحسين الأداء
    $indexes = [
        "CREATE INDEX IF NOT EXISTS idx_users_username ON users(username)",
        "CREATE INDEX IF NOT EXISTS idx_users_email ON users(email)",
        "CREATE INDEX IF NOT EXISTS idx_products_user_id ON products(user_id)",
        "CREATE INDEX IF NOT EXISTS idx_products_name ON products(name)",
        "CREATE INDEX IF NOT EXISTS idx_lists_user_id ON lists(user_id)",
        "CREATE INDEX IF NOT EXISTS idx_list_items_list_id ON list_items(list_id)",
        "CREATE INDEX IF NOT EXISTS idx_transactions_user_id ON transactions(user_id)",
        "CREATE INDEX IF NOT EXISTS idx_transactions_type ON transactions(type)",
        "CREATE INDEX IF NOT EXISTS idx_transactions_created_at ON transactions(created_at)",
        "CREATE INDEX IF NOT EXISTS idx_sessions_token ON user_sessions(session_token)",
        "CREATE INDEX IF NOT EXISTS idx_sessions_user_id ON user_sessions(user_id)"
    ];

    foreach ($indexes as $index) {
        $pdo->exec($index);
    }
    echo "✅ تم إنشاء الفهارس<br>";

    // إدراج مستخدم المالك الافتراضي
    $check_owner = $pdo->prepare("SELECT COUNT(*) FROM users WHERE user_type = 'owner'");
    $check_owner->execute();
    $owner_count = $check_owner->fetchColumn();

    if ($owner_count == 0) {
        $owner_password = password_hash('admin123', PASSWORD_DEFAULT);
        $insert_owner = $pdo->prepare("
            INSERT INTO users (username, email, password, full_name, user_type) 
            VALUES (?, ?, ?, ?, ?)
        ");
        $insert_owner->execute(['admin', 'admin@motdirect.com', $owner_password, 'مدير النظام', 'owner']);
        echo "✅ تم إنشاء حساب المالك الافتراضي (admin/admin123)<br>";
    }

    echo "<h3 style='color: green;'>🎉 تم إعداد قاعدة البيانات بنجاح!</h3>";
    echo "<p><strong>بيانات الدخول الافتراضية:</strong></p>";
    echo "<ul>";
    echo "<li>اسم المستخدم: admin</li>";
    echo "<li>كلمة المرور: admin123</li>";
    echo "<li>الدور: مالك النظام</li>";
    echo "</ul>";
    echo "<p><a href='login.php' class='btn btn-primary'>انتقل إلى صفحة تسجيل الدخول</a></p>";

} catch (PDOException $e) {
    echo "<h3 style='color: red;'>❌ خطأ في إعداد قاعدة البيانات:</h3>";
    echo "<p>" . $e->getMessage() . "</p>";
}
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>إعداد قاعدة البيانات</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@200;300;400;500;600;700;800;900&display=swap" rel="stylesheet">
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
        }
    </style>
</head>
<body>
    <div class="container">
        <?php
        // الكود أعلاه
        ?>
    </div>
</body>
</html>