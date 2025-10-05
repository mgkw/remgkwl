<?php
// إعداد كلمات مرور بسيطة لجميع المستخدمين
require_once 'config/database.php';

echo "إعداد كلمات مرور بسيطة للمستخدمين\n";
echo "===============================\n";

try {
    $pdo = getDBConnection();
    
    // كلمة المرور الموحدة
    $new_password = '123456';
    $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
    
    // الحصول على جميع المستخدمين
    $stmt = $pdo->query("SELECT id, username, role FROM users WHERE is_active = true");
    $users = $stmt->fetchAll();
    
    echo "المستخدمون الموجودون:\n";
    echo "==================\n";
    
    foreach ($users as $user) {
        // تحديث كلمة المرور
        $update_stmt = $pdo->prepare("UPDATE users SET password = ? WHERE id = ?");
        $result = $update_stmt->execute([$hashed_password, $user['id']]);
        
        if ($result) {
            echo "✓ Username: {$user['username']} | Role: {$user['role']} | Password: $new_password\n";
        } else {
            echo "✗ فشل تحديث: {$user['username']}\n";
        }
    }
    
    echo "\n=== بيانات الدخول ===\n";
    echo "كلمة المرور لجميع المستخدمين: 123456\n\n";
    
    echo "🔑 للوصول إلى لوحة الإدارة استخدم:\n";
    echo "Username: owner\n";
    echo "Password: 123456\n";
    echo "Role: Owner (صلاحيات كاملة)\n\n";
    
    echo "👤 المستخدمون الآخرون:\n";
    foreach ($users as $user) {
        if ($user['username'] != 'owner') {
            echo "- Username: {$user['username']} | Role: {$user['role']}\n";
        }
    }
    
    echo "\n🌐 للوصول إلى النظام:\n";
    echo "http://localhost:8000/login.php\n";
    
} catch (PDOException $e) {
    echo "خطأ: " . $e->getMessage() . "\n";
}
?>