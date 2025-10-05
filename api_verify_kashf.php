<?php
/**
 * API للتحقق من وجود رقم الكشف في القوائم السابقة
 */

header('Content-Type: application/json; charset=utf-8');

// تضمين ملف الاتصال بقاعدة البيانات
require_once 'config/database.php';

// إنشاء اتصال قاعدة البيانات
$pdo = getDBConnection();

try {
    // التحقق من وجود رقم الكشف في الطلب
    if (!isset($_GET['kashf_number']) || empty($_GET['kashf_number'])) {
        echo json_encode([
            'success' => false,
            'message' => 'يرجى إدخال رقم الكشف'
        ]);
        exit;
    }
    
    $kashf_number = sanitize($_GET['kashf_number']);
    $current_list_id = isset($_GET['list_id']) ? intval($_GET['list_id']) : 0;
    
    // التحقق من وجود حقل kashf_number في الجدول
    try {
        $pdo->exec("ALTER TABLE lists ADD COLUMN IF NOT EXISTS kashf_number VARCHAR(50)");
    } catch (PDOException $e) {
        // تجاهل الخطأ إذا كان الحقل موجوداً
    }
    
    // البحث عن الكشف في القوائم السابقة
    $sql = "SELECT id, name, created_at, kashf_number FROM lists WHERE kashf_number = ?";
    $params = [$kashf_number];
    
    // استبعاد القائمة الحالية إذا تم تمريرها
    if ($current_list_id > 0) {
        $sql .= " AND id != ?";
        $params[] = $current_list_id;
    }
    
    $sql .= " ORDER BY created_at DESC";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $existing_lists = $stmt->fetchAll();
    
    if (empty($existing_lists)) {
        // الكشف غير موجود في القوائم السابقة
        echo json_encode([
            'success' => true,
            'exists' => false,
            'message' => 'رقم الكشف غير موجود في القوائم السابقة - يمكن المتابعة',
            'data' => null
        ]);
    } else {
        // الكشف موجود في قائمة سابقة
        $list_info = $existing_lists[0]; // أحدث قائمة
        
        echo json_encode([
            'success' => true,
            'exists' => true,
            'message' => "رقم الكشف موجود في قائمة سابقة",
            'data' => [
                'list_id' => $list_info['id'],
                'list_name' => $list_info['name'],
                'created_at' => $list_info['created_at'],
                'kashf_number' => $list_info['kashf_number']
            ],
            'all_lists' => $existing_lists
        ]);
    }
    
} catch (PDOException $e) {
    error_log("Database error in api_verify_kashf.php: " . $e->getMessage());
    echo json_encode([
        'success' => false,
        'message' => 'خطأ في قاعدة البيانات: ' . $e->getMessage()
    ]);
} catch (Exception $e) {
    error_log("General error in api_verify_kashf.php: " . $e->getMessage());
    echo json_encode([
        'success' => false,
        'message' => 'خطأ عام: ' . $e->getMessage()
    ]);
}

/**
 * تنظيف البيانات
 */
function sanitize($data) {
    return htmlspecialchars(strip_tags(trim($data)));
}
?>
