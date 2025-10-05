<?php
/**
 * سكريبت لمزامنة المبالغ الإجمالية في جدول القوائم
 * يقوم بتحديث total_amount بناءً على مجموع list_items
 */

require_once 'config/database.php';
require_once 'includes/functions.php';

try {
    $pdo = getDBConnection();
    $pdo->beginTransaction();
    
    echo "بدء عملية مزامنة المبالغ الإجمالية...\n";
    
    // جلب جميع القوائم
    $stmt = $pdo->query("SELECT id, name, total_amount FROM lists ORDER BY created_at DESC");
    $lists = $stmt->fetchAll();
    
    $updated_count = 0;
    
    foreach ($lists as $list) {
        // حساب المجموع الفعلي من list_items
        $items_stmt = $pdo->prepare("SELECT COALESCE(SUM(total_price), 0) as actual_total FROM list_items WHERE list_id = ?");
        $items_stmt->execute([$list['id']]);
        $actual_total = $items_stmt->fetch()['actual_total'];
        
        // إذا كان هناك اختلاف، قم بالتحديث
        if ($actual_total != $list['total_amount']) {
            $update_stmt = $pdo->prepare("UPDATE lists SET total_amount = ? WHERE id = ?");
            $update_stmt->execute([$actual_total, $list['id']]);
            
            echo "تم تحديث القائمة '{$list['name']}': من {$list['total_amount']} إلى {$actual_total}\n";
            $updated_count++;
        } else {
            echo "القائمة '{$list['name']}': لا تحتاج تحديث (المبلغ: {$actual_total})\n";
        }
    }
    
    $pdo->commit();
    echo "\nتمت عملية المزامنة بنجاح. تم تحديث {$updated_count} قائمة.\n";
    
} catch (Exception $e) {
    if (isset($pdo)) {
        $pdo->rollBack();
    }
    echo "خطأ في المزامنة: " . $e->getMessage() . "\n";
}
?>