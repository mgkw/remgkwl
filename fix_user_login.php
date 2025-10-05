<?php
// إصلاح مشكلة تسجيل الدخول
require_once 'config/database.php';

echo "إصلاح مشكلة تسجيل الدخول\n";
echo "====================\n";

try {
    $pdo = getDBConnection();
    
    // فحص الأعمدة الصحيحة
    $stmt = $pdo->query("
        SELECT column_name, data_type, is_nullable
        FROM information_schema.columns 
        WHERE table_name = 'users' AND table_schema = 'public'
        ORDER BY ordinal_position
    ");
    $columns = $stmt->fetchAll();
    
    echo "أعمدة جدول المستخدمين:\n";
    echo "===================\n";
    foreach ($columns as $col) {
        echo "{$col['column_name']}: {$col['data_type']}\n";
    }
    
    // فحص المستخدم ali بالأعمدة الصحيحة
    echo "\nفحص المستخدم ali:\n";
    echo "================\n";
    $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ?");
    $stmt->execute(['ali']);
    $user = $stmt->fetch();
    
    if ($user) {
        echo "بيانات المستخدم ali:\n";
        foreach ($user as $key => $value) {
            if ($key !== 'password') {
                echo "$key: $value\n";
            } else {
                echo "$key: " . substr($value, 0, 20) . "...\n";
            }
        }
        
        // اختبار كلمة المرور
        $test_password = '123456';
        $is_valid = password_verify($test_password, $user['password']);
        echo "\nكلمة المرور '123456' صحيحة: " . ($is_valid ? 'نعم' : 'لا') . "\n";
        
        // التأكد من أن المستخدم مفعل
        if (isset($user['is_active']) && !$user['is_active']) {
            echo "تفعيل المستخدم...\n";
            $stmt = $pdo->prepare("UPDATE users SET is_active = true WHERE username = ?");
            $stmt->execute(['ali']);
            echo "✓ تم تفعيل المستخدم\n";
        }
        
    } else {
        echo "المستخدم 'ali' غير موجود!\n";
    }
    
} catch (PDOException $e) {
    echo "خطأ في الاتصال: " . $e->getMessage() . "\n";
}
?>
