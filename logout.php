<?php
require_once 'includes/functions.php';

// التحقق من أن المستخدم مسجل دخول
if (!isLoggedIn()) {
    header('Location: login.php');
    exit();
}

// تسجيل خروج المستخدم
logoutUser();
?>