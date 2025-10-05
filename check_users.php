<?php
// فحص بيانات المستخدمين في قاعدة البيانات الجديدة
require_once 'config/database.php';

echo "فحص بيانات المستخدمين\n";
echo "==================\n";

try {
    $pdo = getDBConnection();
    
    // فحص جدول المستخدمين
    $stmt = $pdo->query("SELECT COUNT(*) FROM users");
    $user_count = $stmt->fetchColumn();
    echo "عدد المستخدمين: $user_count\n\n";
    
    if ($user_count > 0) {
        // عرض بيانات المستخدمين
        $stmt = $pdo->query("SELECT id, username, email, created_at FROM users ORDER BY id");
        $users = $stmt->fetchAll();
        
        echo "بيانات المستخدمين:\n";
        echo "================\n";
        foreach ($users as $user) {
            echo "ID: {$user['id']} | Username: {$user['username']} | Email: {$user['email']} | Created: {$user['created_at']}\n";
        }
        
        // فحص كلمات المرور
        echo "\nفحص كلمات المرور:\n";
        echo "================\n";
        $stmt = $pdo->query("SELECT username, password FROM users LIMIT 5");
        $passwords = $stmt->fetchAll();
        
        foreach ($passwords as $pwd) {
            $password_preview = substr($pwd['password'], 0, 10) . '...';
            echo "Username: {$pwd['username']} | Password: $password_preview\n";
        }
        
    } else {
        echo "لا توجد مستخدمين في قاعدة البيانات!\n";
        echo "يجب إنشاء مستخدم جديد.\n";
    }
    
} catch (PDOException $e) {
    echo "خطأ في الاتصال: " . $e->getMessage() . "\n";
}
?>
