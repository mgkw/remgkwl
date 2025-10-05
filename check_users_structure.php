<?php
// فحص هيكل جدول المستخدمين
require_once 'config/database.php';

echo "فحص هيكل جدول المستخدمين\n";
echo "======================\n";

try {
    $pdo = getDBConnection();
    
    // فحص هيكل الجدول
    $stmt = $pdo->query("
        SELECT column_name, data_type, is_nullable, column_default
        FROM information_schema.columns 
        WHERE table_name = 'users' AND table_schema = 'public'
        ORDER BY ordinal_position
    ");
    $columns = $stmt->fetchAll();
    
    echo "حقول جدول المستخدمين:\n";
    echo "===================\n";
    foreach ($columns as $col) {
        $nullable = $col['is_nullable'] == 'YES' ? 'NULL' : 'NOT NULL';
        echo "{$col['column_name']}: {$col['data_type']} $nullable\n";
    }
    
    // فحص بيانات المستخدم ali
    echo "\nبيانات المستخدم ali:\n";
    echo "==================\n";
    $stmt = $pdo->query("SELECT * FROM users WHERE username = 'ali'");
    $user = $stmt->fetch();
    
    if ($user) {
        foreach ($user as $key => $value) {
            if ($key !== 'password') {
                echo "$key: $value\n";
            } else {
                echo "$key: " . substr($value, 0, 20) . "...\n";
            }
        }
    }
    
    // إنشاء مستخدم جديد مع جميع الحقول المطلوبة
    echo "\nإنشاء مستخدم جديد مع جميع الحقول:\n";
    echo "================================\n";
    
    $new_username = 'testuser';
    $new_password = '123456';
    $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
    
    // حذف المستخدم إذا كان موجود
    $stmt = $pdo->prepare("DELETE FROM users WHERE username = ?");
    $stmt->execute([$new_username]);
    
    // إنشاء مستخدم جديد مع جميع الحقول
    $stmt = $pdo->prepare("
        INSERT INTO users (username, password, full_name, email, role, is_active, created_at, updated_at) 
        VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())
    ");
    $result = $stmt->execute([
        $new_username, 
        $hashed_password, 
        'Test User', 
        'test@example.com', 
        'user', 
        true
    ]);
    
    if ($result) {
        echo "✓ تم إنشاء مستخدم جديد:\n";
        echo "Username: $new_username\n";
        echo "Password: $new_password\n";
        echo "Full Name: Test User\n";
        echo "Role: user\n";
    } else {
        echo "✗ فشل في إنشاء مستخدم جديد\n";
    }
    
} catch (PDOException $e) {
    echo "خطأ في الاتصال: " . $e->getMessage() . "\n";
}
?>
