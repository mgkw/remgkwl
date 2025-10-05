<?php
// فحص حالة المستخدم ali
require_once 'config/database.php';

echo "فحص حالة المستخدم ali\n";
echo "===================\n";

try {
    $pdo = getDBConnection();
    
    // فحص المستخدم ali
    $stmt = $pdo->prepare("SELECT id, username, password, full_name, user_type, is_active FROM users WHERE username = ?");
    $stmt->execute(['ali']);
    $user = $user = $stmt->fetch();
    
    if ($user) {
        echo "بيانات المستخدم ali:\n";
        echo "==================\n";
        echo "ID: {$user['id']}\n";
        echo "Username: {$user['username']}\n";
        echo "Full Name: {$user['full_name']}\n";
        echo "User Type: {$user['user_type']}\n";
        echo "Is Active: " . ($user['is_active'] ? 'نعم' : 'لا') . "\n";
        
        // اختبار كلمة المرور
        $test_password = '123456';
        $is_valid = password_verify($test_password, $user['password']);
        echo "كلمة المرور صحيحة: " . ($is_valid ? 'نعم' : 'لا') . "\n";
        
        // إذا لم يكن مفعل، تفعيله
        if (!$user['is_active']) {
            echo "\nتفعيل المستخدم...\n";
            $stmt = $pdo->prepare("UPDATE users SET is_active = true WHERE username = ?");
            $result = $stmt->execute(['ali']);
            
            if ($result) {
                echo "✓ تم تفعيل المستخدم بنجاح\n";
            } else {
                echo "✗ فشل في تفعيل المستخدم\n";
            }
        }
        
    } else {
        echo "المستخدم 'ali' غير موجود!\n";
    }
    
} catch (PDOException $e) {
    echo "خطأ في الاتصال: " . $e->getMessage() . "\n";
}
?>
