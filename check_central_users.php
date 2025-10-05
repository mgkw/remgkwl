<?php
// التحقق من المستخدمين في قاعدة البيانات المركزية
require_once 'config/database.php';

echo "مستخدمو قاعدة البيانات المركزية\n";
echo "=================================\n";

try {
    $pdo = getDBConnection();
    
    // جلب جميع المستخدمين
    $sql = "SELECT id, username, role FROM users WHERE is_active = true ORDER BY role, username";
    $stmt = $pdo->query($sql);
    $users = $stmt->fetchAll();
    
    echo "المستخدمون المتاحون:\n";
    echo "==================\n";
    
    $owner_found = false;
    foreach ($users as $user) {
        $role_badge = '';
        switch ($user['role']) {
            case 'owner':
                $role_badge = '👑 OWNER';
                $owner_found = true;
                break;
            case 'admin':
                $role_badge = '🛡️ ADMIN';
                break;
            case 'user':
                $role_badge = '👤 USER';
                break;
            case 'cashier':
                $role_badge = '💰 CASHIER';
                break;
            default:
                $role_badge = '❓ ' . strtoupper($user['role']);
        }
        
        echo "- Username: {$user['username']} | Role: $role_badge\n";
    }
    
    if (!$owner_found) {
        echo "\n⚠️ تحذير: لا يوجد مستخدم بدور Owner في القاعدة المركزية\n";
        echo "سيتم إنشاء مستخدم Owner...\n";
        
        // إنشاء مستخدم Owner
        $password_hash = password_hash('123456', PASSWORD_DEFAULT);
        $create_owner = "INSERT INTO users (username, password, role, is_active, created_at) VALUES (?, ?, ?, ?, NOW())";
        $stmt = $pdo->prepare($create_owner);
        $stmt->execute(['owner', $password_hash, 'owner', true]);
        
        echo "✅ تم إنشاء مستخدم Owner بنجاح!\n";
    }
    
    echo "\n🔑 بيانات الدخول للوحة الإدارة:\n";
    echo "============================\n";
    echo "Username: owner\n";
    echo "Password: 123456\n";
    echo "Role: Owner (صلاحيات كاملة)\n";
    
    echo "\n🌐 رابط النظام:\n";
    echo "==============\n";
    echo "http://localhost:8080/login.php\n";
    
} catch (PDOException $e) {
    echo "❌ خطأ: " . $e->getMessage() . "\n";
}
?>