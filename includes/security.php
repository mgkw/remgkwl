<?php
// ملف الحماية والأمان للتطبيق

// منع الوصول المباشر
if (!defined('SECURE_ACCESS')) {
    die('Access denied');
}

// إعدادات الأمان للإنتاج
if ($_SERVER['HTTP_HOST'] ?? false) {
    // فرض HTTPS في الإنتاج
    if (!isset($_SERVER['HTTPS']) || $_SERVER['HTTPS'] !== 'on') {
        if (strpos($_SERVER['HTTP_HOST'], 'localhost') === false && 
            strpos($_SERVER['HTTP_HOST'], '127.0.0.1') === false) {
            header('Location: https://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'], true, 301);
            exit();
        }
    }
    
    // حماية من clickjacking
    header('X-Frame-Options: SAMEORIGIN');
    
    // حماية من XSS
    header('X-XSS-Protection: 1; mode=block');
    
    // منع تخمين نوع المحتوى
    header('X-Content-Type-Options: nosniff');
    
    // سياسة المرجع
    header('Referrer-Policy: strict-origin-when-cross-origin');
    
    // HSTS للأمان
    if (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
}

// تنظيف البيانات المدخلة
function cleanInput($data) {
    $data = trim($data);
    $data = stripslashes($data);
    $data = htmlspecialchars($data, ENT_QUOTES, 'UTF-8');
    return $data;
}

// حماية من SQL injection
function sanitizeForDB($data) {
    return filter_var($data, FILTER_SANITIZE_STRING, FILTER_FLAG_NO_ENCODE_QUOTES);
}

// التحقق من IP المسموح (اختياري)
function checkAllowedIP() {
    // يمكن إضافة IPs مسموحة هنا إذا لزم الأمر
    return true;
}

// منع الهجمات المتكررة
function rateLimitCheck($action = 'general') {
    session_start();
    $key = 'rate_limit_' . $action . '_' . ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
    $now = time();
    
    if (!isset($_SESSION[$key])) {
        $_SESSION[$key] = ['count' => 1, 'start' => $now];
        return true;
    }
    
    $limit = $_SESSION[$key];
    
    // إعادة تعيين كل 5 دقائق
    if ($now - $limit['start'] > 300) {
        $_SESSION[$key] = ['count' => 1, 'start' => $now];
        return true;
    }
    
    // السماح بـ 100 طلب كل 5 دقائق
    if ($limit['count'] < 100) {
        $_SESSION[$key]['count']++;
        return true;
    }
    
    return false;
}

// إعداد الجلسة الآمنة
function secureSession() {
    if (session_status() === PHP_SESSION_NONE) {
        ini_set('session.cookie_httponly', 1);
        ini_set('session.use_only_cookies', 1);
        ini_set('session.cookie_secure', isset($_SERVER['HTTPS']));
        session_start();
    }
}

// تسجيل أحداث الأمان
function logSecurityEvent($event, $details = '') {
    $log = date('Y-m-d H:i:s') . " - " . $_SERVER['REMOTE_ADDR'] . " - $event - $details\n";
    error_log($log, 3, 'security.log');
}
?>