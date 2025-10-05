<?php
require_once 'includes/functions.php';

// إذا كان المستخدم مسجل دخول، توجيهه للوحة التحكم
if (isLoggedIn()) {
    header('Location: dashboard.php');
    exit();
}

// إذا لم يكن مسجل دخول، توجيهه لصفحة تسجيل الدخول
header('Location: login.php');
exit();
?>