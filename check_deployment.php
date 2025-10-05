<?php
// Cloudways Deployment Check
// فحص سريع للتأكد من جاهزية المشروع للنشر

echo "<!DOCTYPE html>";
echo "<html lang='ar' dir='rtl'>";
echo "<head>";
echo "<meta charset='UTF-8'>";
echo "<meta name='viewport' content='width=device-width, initial-scale=1.0'>";
echo "<title>فحص جاهزية النشر</title>";
echo "<link href='https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.rtl.min.css' rel='stylesheet'>";
echo "<style>";
echo "body { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); min-height: 100vh; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }";
echo ".check-container { background: rgba(255,255,255,0.95); border-radius: 15px; box-shadow: 0 8px 32px rgba(0,0,0,0.1); }";
echo ".check-item { padding: 10px; margin: 5px 0; border-radius: 8px; }";
echo ".check-pass { background: rgba(40, 167, 69, 0.1); color: #28a745; border-left: 4px solid #28a745; }";
echo ".check-fail { background: rgba(220, 53, 69, 0.1); color: #dc3545; border-left: 4px solid #dc3545; }";
echo ".check-warning { background: rgba(255, 193, 7, 0.1); color: #ffc107; border-left: 4px solid #ffc107; }";
echo "</style>";
echo "</head>";
echo "<body>";
echo "<div class='container mt-5'>";
echo "<div class='row justify-content-center'>";
echo "<div class='col-md-10'>";
echo "<div class='check-container p-4'>";
echo "<h2 class='text-center mb-4'>🔍 فحص جاهزية النشر على Cloudways</h2>";

$checks = [];
$allPassed = true;

// فحص الملفات الأساسية
$requiredFiles = [
    'index.php' => 'الملف الرئيسي',
    'login.php' => 'صفحة تسجيل الدخول',
    'dashboard.php' => 'لوحة التحكم',
    'config/database.php' => 'إعدادات قاعدة البيانات',
    'includes/functions.php' => 'الوظائف الأساسية',
    '.htaccess' => 'إعدادات الخادم',
    'cloudways.env' => 'إعدادات البيئة'
];

foreach ($requiredFiles as $file => $description) {
    if (file_exists($file)) {
        $checks[] = "<div class='check-item check-pass'>✅ $description ($file)</div>";
    } else {
        $checks[] = "<div class='check-item check-fail'>❌ $description ($file) - مفقود</div>";
        $allPassed = false;
    }
}

// فحص المجلدات
$requiredDirs = [
    'config' => 'مجلد الإعدادات',
    'includes' => 'مجلد الوظائف',
    'assets' => 'مجلد الأصول'
];

foreach ($requiredDirs as $dir => $description) {
    if (is_dir($dir)) {
        $checks[] = "<div class='check-item check-pass'>✅ $description ($dir)</div>";
    } else {
        $checks[] = "<div class='check-item check-fail'>❌ $description ($dir) - مفقود</div>";
        $allPassed = false;
    }
}

// فحص إعدادات PHP
$phpChecks = [
    'PHP Version' => phpversion(),
    'Memory Limit' => ini_get('memory_limit'),
    'Max Execution Time' => ini_get('max_execution_time'),
    'Upload Max Filesize' => ini_get('upload_max_filesize'),
    'Post Max Size' => ini_get('post_max_size')
];

foreach ($phpChecks as $check => $value) {
    $checks[] = "<div class='check-item check-pass'>ℹ️ $check: $value</div>";
}

// فحص امتدادات PHP المطلوبة
$requiredExtensions = ['pdo', 'pdo_pgsql', 'json', 'mbstring', 'openssl'];
foreach ($requiredExtensions as $ext) {
    if (extension_loaded($ext)) {
        $checks[] = "<div class='check-item check-pass'>✅ امتداد PHP: $ext</div>";
    } else {
        $checks[] = "<div class='check-item check-fail'>❌ امتداد PHP: $ext - غير مثبت</div>";
        $allPassed = false;
    }
}

// فحص قاعدة البيانات
try {
    require_once 'config/database.php';
    $pdo = getDBConnection();
    $checks[] = "<div class='check-item check-pass'>✅ اتصال قاعدة البيانات: نجح</div>";
} catch (Exception $e) {
    $checks[] = "<div class='check-item check-fail'>❌ اتصال قاعدة البيانات: فشل - " . $e->getMessage() . "</div>";
    $allPassed = false;
}

// عرض النتائج
foreach ($checks as $check) {
    echo $check;
}

// النتيجة النهائية
echo "<hr>";
if ($allPassed) {
    echo "<div class='alert alert-success text-center'>";
    echo "<h4>🎉 المشروع جاهز للنشر على Cloudways!</h4>";
    echo "<p>جميع الفحوصات نجحت. يمكنك الآن رفع المشروع إلى Cloudways.</p>";
    echo "</div>";
    
    echo "<div class='text-center mt-4'>";
    echo "<h5>📋 الخطوات التالية:</h5>";
    echo "<ol class='text-start'>";
    echo "<li>ارفع جميع الملفات إلى مجلد public_html في Cloudways</li>";
    echo "<li>انسخ ملف cloudways.env إلى .env</li>";
    echo "<li>حدّث إعدادات قاعدة البيانات في ملف .env</li>";
    echo "<li>فعّل SSL Certificate في Cloudways</li>";
    echo "<li>احذف setup_cloudways.php بعد الانتهاء من الإعداد</li>";
    echo "</ol>";
    echo "</div>";
} else {
    echo "<div class='alert alert-danger text-center'>";
    echo "<h4>⚠️ المشروع غير جاهز للنشر</h4>";
    echo "<p>يوجد مشاكل يجب حلها قبل النشر. راجع القائمة أعلاه.</p>";
    echo "</div>";
}

echo "</div>";
echo "</div>";
echo "</div>";
echo "</div>";
echo "</body>";
echo "</html>";
?>
