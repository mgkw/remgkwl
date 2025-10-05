<?php
// فحص حالة البيانات بعد النقل
require_once 'config/database.php';

echo "فحص البيانات المنقولة\n";
echo "====================\n";

try {
    $pdo = getDBConnection();
    
    // الحصول على قائمة بجميع الجداول
    $stmt = $pdo->query("
        SELECT table_name 
        FROM information_schema.tables 
        WHERE table_schema = 'public'
        ORDER BY table_name
    ");
    $tables = $stmt->fetchAll(PDO::FETCH_COLUMN);
    
    echo "الجداول الموجودة:\n";
    echo "================\n";
    
    $total_rows = 0;
    foreach ($tables as $table) {
        try {
            $stmt = $pdo->query("SELECT COUNT(*) FROM \"$table\"");
            $count = $stmt->fetchColumn();
            $total_rows += $count;
            echo "✓ $table: $count صف\n";
        } catch (Exception $e) {
            echo "✗ خطأ في $table: " . $e->getMessage() . "\n";
        }
    }
    
    echo "\nإجمالي الصفوف: $total_rows\n";
    
    if ($total_rows == 0) {
        echo "\n⚠️ تحذير: لا توجد بيانات في قاعدة البيانات الجديدة!\n";
        echo "قد تحتاج إلى إعادة تشغيل عملية النقل.\n";
    } else {
        echo "\n✓ تم نقل البيانات بنجاح!\n";
    }
    
} catch (PDOException $e) {
    echo "✗ خطأ في الاتصال: " . $e->getMessage() . "\n";
}
?>
