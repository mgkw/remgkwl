<?php
// فحص مشكلة تسجيل الدخول
require_once 'config/database.php';

echo "فحص مشكلة تسجيل الدخول\n";
echo "====================\n";

try {
    $pdo = getDBConnection();
    
    // فحص المستخدم ali بالتفصيل
    $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ?");
    $stmt->execute(['ali']);
    $user = $stmt->fetch();
    
    if ($user) {
        echo "بيانات المستخدم ali:\n";
        echo "==================\n";
        echo "ID: {$user['id']}\n";
        echo "Username: {$user['username']}\n";
        echo "Email: {$user['email']}\n";
        echo "Password Hash: {$user['password']}\n";
        echo "Created: {$user['created_at']}\n";
        
        // اختبار كلمة المرور
        $test_password = '123456';
        $is_valid = password_verify($test_password, $user['password']);
        echo "\nاختبار كلمة المرور '123456': " . ($is_valid ? "صحيح" : "خطأ") . "\n";
        
        // اختبار كلمات مرور أخرى محتملة
        $test_passwords = ['123456', 'password', 'admin', 'ali', '123', '0000'];
        echo "\nاختبار كلمات مرور مختلفة:\n";
        foreach ($test_passwords as $pwd) {
            $is_valid = password_verify($pwd, $user['password']);
            echo "كلمة المرور '$pwd': " . ($is_valid ? "✓ صحيح" : "✗ خطأ") . "\n";
        }
        
    } else {
        echo "المستخدم 'ali' غير موجود!\n";
    }
    
    // فحص جميع المستخدمين
    echo "\nجميع المستخدمين:\n";
    echo "==============\n";
    $stmt = $pdo->query("SELECT id, username, email, created_at FROM users ORDER BY id");
    $users = $stmt->fetchAll();
    
    foreach ($users as $u) {
        echo "ID: {$u['id']} | Username: {$u['username']} | Email: {$u['email']}\n";
    }
    
    // إنشاء مستخدم جديد للاختبار
    echo "\nإنشاء مستخدم جديد للاختبار:\n";
    echo "==========================\n";
    
    $new_username = 'test';
    $new_password = '123456';
    $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
    
    // حذف المستخدم إذا كان موجود
    $stmt = $pdo->prepare("DELETE FROM users WHERE username = ?");
    $stmt->execute([$new_username]);
    
    // إنشاء مستخدم جديد
    $stmt = $pdo->prepare("INSERT INTO users (username, password, email, created_at) VALUES (?, ?, ?, NOW())");
    $result = $stmt->execute([$new_username, $hashed_password, 'test@example.com']);
    
    if ($result) {
        echo "✓ تم إنشاء مستخدم جديد:\n";
        echo "Username: $new_username\n";
        echo "Password: $new_password\n";
    } else {
        echo "✗ فشل في إنشاء مستخدم جديد\n";
    }
    
} catch (PDOException $e) {
    echo "خطأ في الاتصال: " . $e->getMessage() . "\n";
}
?>
