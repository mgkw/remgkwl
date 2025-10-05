<?php
// إعادة تعيين كلمة مرور المستخدم
require_once 'config/database.php';

echo "إعادة تعيين كلمة مرور المستخدم\n";
echo "==========================\n";

try {
    $pdo = getDBConnection();
    
    // كلمة المرور الجديدة
    $new_password = '123456';
    $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
    
    // تحديث كلمة مرور المستخدم ali
    $stmt = $pdo->prepare("UPDATE users SET password = ? WHERE username = ?");
    $result = $stmt->execute([$hashed_password, 'ali']);
    
    if ($result) {
        echo "✓ تم تحديث كلمة مرور المستخدم 'ali' بنجاح\n";
        echo "كلمة المرور الجديدة: $new_password\n";
    } else {
        echo "✗ فشل في تحديث كلمة المرور\n";
    }
    
    // تحديث كلمة مرور المستخدم admin أيضاً
    $stmt = $pdo->prepare("UPDATE users SET password = ? WHERE username = ?");
    $result = $stmt->execute([$hashed_password, 'admin']);
    
    if ($result) {
        echo "✓ تم تحديث كلمة مرور المستخدم 'admin' بنجاح\n";
    }
    
    // التحقق من التحديث
    echo "\nالتحقق من التحديث:\n";
    echo "================\n";
    $stmt = $pdo->query("SELECT username, password FROM users WHERE username IN ('ali', 'admin')");
    $users = $stmt->fetchAll();
    
    foreach ($users as $user) {
        $password_preview = substr($user['password'], 0, 10) . '...';
        echo "Username: {$user['username']} | Password: $password_preview\n";
    }
    
    echo "\nيمكنك الآن تسجيل الدخول باستخدام:\n";
    echo "اسم المستخدم: ali\n";
    echo "كلمة المرور: 123456\n";
    
} catch (PDOException $e) {
    echo "خطأ في الاتصال: " . $e->getMessage() . "\n";
}
?>
