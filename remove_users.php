<?php
require_once 'config/database.php';

// قائمة المستخدمين المراد حذفهم
$usersToDelete = [
    'abbas',
    'ali', 
    'jred',
    'mahdi',
    'mgkw',
    'omar',
    'owner',
    'spongy'
];

try {
    $pdo = getDBConnection();
    
    echo "بدء عملية حذف المستخدمين...\n";
    
    // عرض المستخدمين الحاليين قبل الحذف
    echo "\nالمستخدمين الحاليين في قاعدة البيانات:\n";
    $stmt = $pdo->query("SELECT id, username, full_name, user_type, is_active FROM users ORDER BY username");
    $users = $stmt->fetchAll();
    
    foreach ($users as $user) {
        echo "- ID: {$user['id']}, Username: {$user['username']}, Name: {$user['full_name']}, Type: {$user['user_type']}, Active: " . ($user['is_active'] ? 'Yes' : 'No') . "\n";
    }
    
    echo "\nبدء حذف المستخدمين المحددين...\n";
    
    $deletedCount = 0;
    foreach ($usersToDelete as $username) {
        // التحقق من وجود المستخدم
        $stmt = $pdo->prepare("SELECT id, username FROM users WHERE username = ?");
        $stmt->execute([$username]);
        $user = $stmt->fetch();
        
        if ($user) {
            // حذف المستخدم
            $stmt = $pdo->prepare("DELETE FROM users WHERE username = ?");
            $stmt->execute([$username]);
            echo "تم حذف المستخدم: {$username} (ID: {$user['id']})\n";
            $deletedCount++;
        } else {
            echo "المستخدم غير موجود: {$username}\n";
        }
    }
    
    echo "\nتم حذف {$deletedCount} مستخدم بنجاح.\n";
    
    // عرض المستخدمين المتبقين
    echo "\nالمستخدمين المتبقين في قاعدة البيانات:\n";
    $stmt = $pdo->query("SELECT id, username, full_name, user_type, is_active FROM users ORDER BY username");
    $remainingUsers = $stmt->fetchAll();
    
    if (empty($remainingUsers)) {
        echo "لا يوجد مستخدمين في قاعدة البيانات.\n";
    } else {
        foreach ($remainingUsers as $user) {
            echo "- ID: {$user['id']}, Username: {$user['username']}, Name: {$user['full_name']}, Type: {$user['user_type']}, Active: " . ($user['is_active'] ? 'Yes' : 'No') . "\n";
        }
    }
    
} catch (PDOException $e) {
    echo "خطأ في قاعدة البيانات: " . $e->getMessage() . "\n";
} catch (Exception $e) {
    echo "خطأ عام: " . $e->getMessage() . "\n";
}
?>

