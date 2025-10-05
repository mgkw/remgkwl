<?php
/**
 * API للمزامنة المالية
 */

header('Content-Type: application/json');
require_once 'config/database.php';
require_once 'includes/functions.php';

// التحقق من تسجيل الدخول
if (!isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'غير مسموح']);
    exit();
}

try {
    $input = json_decode(file_get_contents('php://input'), true);
    
    if (!isset($input['action'])) {
        throw new Exception('لم يتم تحديد العملية المطلوبة');
    }
    
    switch ($input['action']) {
        case 'sync_all':
            $count = synchronizeAllLists();
            if ($count !== false) {
                echo json_encode([
                    'success' => true, 
                    'count' => $count,
                    'message' => "تمت مزامنة {$count} قائمة بنجاح"
                ]);
            } else {
                throw new Exception('فشلت عملية المزامنة');
            }
            break;
            
        case 'sync_single':
            if (!isset($input['list_id'])) {
                throw new Exception('معرف القائمة مطلوب');
            }
            
            $result = synchronizeListData($input['list_id']);
            if ($result) {
                echo json_encode([
                    'success' => true,
                    'message' => 'تمت مزامنة القائمة بنجاح'
                ]);
            } else {
                throw new Exception('فشلت مزامنة القائمة');
            }
            break;
            
        default:
            throw new Exception('عملية غير مدعومة');
    }
    
} catch (Exception $e) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}
?>