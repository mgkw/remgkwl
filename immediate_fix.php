<?php
// إصلاح فوري لأداء الموقع
require_once 'performance_boost.php';

// تحسين تحميل الصفحة
if (!headers_sent()) {
    header('Cache-Control: public, max-age=3600');
    header('Expires: ' . gmdate('D, d M Y H:i:s', time() + 3600) . ' GMT');
}

// تحسين الذاكرة
ini_set('memory_limit', '512M');
ini_set('max_execution_time', 60);

// تفعيل ضغط GZIP
if (!ob_get_level()) {
    ob_start('ob_gzhandler');
}

echo "✅ تم تطبيق التحسينات الفورية";
?>