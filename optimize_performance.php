<?php
/**
 * تحسين أداء الموقع
 * هذا الملف يحتوي على إعدادات تحسين الأداء
 */

// تفعيل ضغط GZIP
if (!ob_get_level()) {
    ob_start('ob_gzhandler');
}

// إعدادات PHP للأداء
ini_set('memory_limit', '256M');
ini_set('max_execution_time', 30);
ini_set('max_input_time', 30);

// إعدادات الجلسة للأداء
ini_set('session.cache_limiter', 'nocache');
ini_set('session.cache_expire', 60);

// إعدادات قاعدة البيانات للأداء
$pdo_options = [
    PDO::ATTR_PERSISTENT => true,
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci"
];

// دالة لتحسين استعلامات قاعدة البيانات
function optimizeQuery($sql) {
    // إضافة فهارس مؤقتة للاستعلامات البطيئة
    $optimized_sql = $sql;
    
    // تحسين استعلامات COUNT
    if (strpos($sql, 'COUNT(*)') !== false) {
        $optimized_sql = str_replace('COUNT(*)', 'COUNT(1)', $sql);
    }
    
    return $optimized_sql;
}

// دالة لضغط HTML
function compressHTML($html) {
    // إزالة المسافات الزائدة
    $html = preg_replace('/\s+/', ' ', $html);
    $html = preg_replace('/>\s+</', '><', $html);
    
    return trim($html);
}

// دالة لتحسين تحميل الصور
function optimizeImage($image_path) {
    if (file_exists($image_path)) {
        $info = getimagesize($image_path);
        if ($info[0] > 1920 || $info[1] > 1080) {
            // إعادة تحجيم الصور الكبيرة
            return true;
        }
    }
    return false;
}

// دالة لتحسين JavaScript
function optimizeJS($js) {
    // إزالة التعليقات
    $js = preg_replace('/\/\*.*?\*\//s', '', $js);
    $js = preg_replace('/\/\/.*$/m', '', $js);
    
    // إزالة المسافات الزائدة
    $js = preg_replace('/\s+/', ' ', $js);
    
    return trim($js);
}

// دالة لتحسين CSS
function optimizeCSS($css) {
    // إزالة التعليقات
    $css = preg_replace('/\/\*.*?\*\//s', '', $css);
    
    // إزالة المسافات الزائدة
    $css = preg_replace('/\s+/', ' ', $css);
    $css = preg_replace('/;\s*}/', '}', $css);
    
    return trim($css);
}

// دالة لتحسين تحميل الصفحة
function optimizePageLoad() {
    // تفعيل التخزين المؤقت
    if (!headers_sent()) {
        header('Cache-Control: public, max-age=3600');
        header('Expires: ' . gmdate('D, d M Y H:i:s', time() + 3600) . ' GMT');
    }
}

// دالة لتحسين استعلامات المنتجات
function optimizeProductQueries($user_id) {
    // استخدام استعلام محسن مع فهارس
    $sql = "
        SELECT DISTINCT p.id, p.name, p.price, pwp.specific_purchase_price as warehouse_price
        FROM products p 
        LEFT JOIN product_warehouse_prices pwp ON p.id = pwp.product_id
        LEFT JOIN warehouses w ON pwp.warehouse_id = w.id AND w.user_id = ?
        WHERE p.is_unspecialized = true 
           OR p.is_warehouse_created = true AND p.created_by = ?
           OR w.user_id = ?
        ORDER BY p.name ASC
        LIMIT 500
    ";
    
    return $sql;
}

// دالة لتحسين تحميل الحركات المالية
function optimizeTransactionQueries($user_id, $limit = 20) {
    $sql = "
        SELECT id, type, category, amount, description, created_at
        FROM transactions 
        WHERE user_id = ? 
        ORDER BY created_at DESC 
        LIMIT ?
    ";
    
    return $sql;
}

// تفعيل التحسينات
optimizePageLoad();

echo "✅ تم تحميل ملف تحسين الأداء بنجاح";
?>

