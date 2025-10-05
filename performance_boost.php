<?php
/**
 * تحسين أداء الموقع - ملف التحميل السريع
 */

// بدء قياس الوقت
$start_time = microtime(true);

// إعدادات PHP للأداء
ini_set('memory_limit', '512M');
ini_set('max_execution_time', 60);
ini_set('max_input_time', 60);
ini_set('default_socket_timeout', 30);

// تفعيل ضغط الإخراج
if (extension_loaded('zlib') && !ob_get_level()) {
    ob_start('ob_gzhandler');
}

// إعدادات الجلسة للأداء
ini_set('session.cache_limiter', 'nocache');
ini_set('session.cache_expire', 120);
ini_set('session.gc_maxlifetime', 3600);

// دالة لتحسين استعلامات قاعدة البيانات
function getOptimizedConnection() {
    static $pdo = null;
    
    if ($pdo === null) {
        try {
            require_once 'config/database.php';
            $pdo = getDBConnection();
            
            // تحسين إعدادات PostgreSQL
            $pdo->exec("SET work_mem = '128MB'");
            $pdo->exec("SET shared_buffers = '256MB'");
            $pdo->exec("SET effective_cache_size = '1GB'");
            
        } catch (PDOException $e) {
            error_log("Database connection error: " . $e->getMessage());
            return null;
        }
    }
    
    return $pdo;
}

// دالة لتحسين تحميل المنتجات
function getProductsOptimized($user_id, $limit = 100) {
    $pdo = getOptimizedConnection();
    if (!$pdo) return [];
    
    $sql = "
        SELECT DISTINCT p.id, p.name, p.price, pwp.specific_purchase_price as warehouse_price
        FROM products p 
        LEFT JOIN product_warehouse_prices pwp ON p.id = pwp.product_id
        LEFT JOIN warehouses w ON pwp.warehouse_id = w.id AND w.user_id = ?
        WHERE p.is_unspecialized = true 
           OR p.is_warehouse_created = true AND p.created_by = ?
           OR w.user_id = ?
        ORDER BY p.name ASC
        LIMIT ?
    ";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$user_id, $user_id, $user_id, $limit]);
    return $stmt->fetchAll();
}

// دالة لتحسين تحميل الحركات المالية
function getTransactionsOptimized($user_id, $limit = 20) {
    $pdo = getOptimizedConnection();
    if (!$pdo) return [];
    
    $sql = "
        SELECT id, type, category, amount, description, created_at
        FROM transactions 
        WHERE user_id = ? 
        ORDER BY created_at DESC 
        LIMIT ?
    ";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$user_id, $limit]);
    return $stmt->fetchAll();
}

// دالة لضغط HTML
function compressHTML($html) {
    $html = preg_replace('/\s+/', ' ', $html);
    $html = preg_replace('/>\s+</', '><', $html);
    return trim($html);
}

// دالة لتحسين تحميل الصفحة
function optimizePageLoad() {
    if (!headers_sent()) {
        header('Cache-Control: public, max-age=3600');
        header('Expires: ' . gmdate('D, d M Y H:i:s', time() + 3600) . ' GMT');
    }
}

// تفعيل التحسينات
optimizePageLoad();

// قياس وقت التحميل
$load_time = microtime(true) - $start_time;
if ($load_time > 0.1) {
    error_log("Slow page load: " . $load_time . " seconds");
}
?>