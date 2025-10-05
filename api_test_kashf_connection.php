<?php
/**
 * API لاختبار الاتصال بالموقع الخارجي للكشوفات
 */

header('Content-Type: application/json; charset=utf-8');

// التحقق من الصلاحيات
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'owner') {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'غير مخول']);
    exit;
}

require_once 'config/database.php';

try {
    $pdo = getDBConnection();
    
    // جلب الإعدادات من قاعدة البيانات
    $stmt = $pdo->query("SELECT setting_key, setting_value FROM kashf_settings");
    $settings = [];
    while ($row = $stmt->fetch()) {
        $settings[$row['setting_key']] = $row['setting_value'];
    }
    
    // القيم الافتراضية
    $default_settings = [
        'external_site_url' => 'https://alkarar-exp.com',
        'login_username' => 'محمد',
        'login_password' => '2000',
        'login_endpoint' => '/login_db.php',
        'kashf_endpoint' => '/show_kshofat.php',
        'timeout' => '30',
        'ssl_verify' => '1',
        'cookie_path' => '/tmp/kashf_cookies.txt'
    ];
    
    $current_settings = array_merge($default_settings, $settings);
    
    // اختبار الاتصال
    $test_result = testKashfConnection($current_settings);
    
    echo json_encode([
        'success' => true,
        'settings' => $current_settings,
        'test_result' => $test_result
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'خطأ في اختبار الاتصال: ' . $e->getMessage()
    ]);
}

/**
 * اختبار الاتصال بالموقع الخارجي
 */
function testKashfConnection($settings) {
    $result = [
        'connection_test' => false,
        'login_test' => false,
        'response_time' => 0,
        'error' => null
    ];
    
    $start_time = microtime(true);
    
    try {
        // اختبار الاتصال الأساسي
        $ch = curl_init();
        
        curl_setopt($ch, CURLOPT_URL, $settings['external_site_url']);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, intval($settings['timeout']));
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, $settings['ssl_verify'] == '1');
        curl_setopt($ch, CURLOPT_NOBODY, true); // HEAD request فقط
        
        $response = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        
        $result['response_time'] = round((microtime(true) - $start_time) * 1000, 2);
        
        if ($error) {
            $result['error'] = $error;
            return $result;
        }
        
        if ($http_code >= 200 && $http_code < 400) {
            $result['connection_test'] = true;
            
            // اختبار تسجيل الدخول
            $login_result = testLogin($settings);
            $result['login_test'] = $login_result['success'];
            if (!$login_result['success']) {
                $result['error'] = $login_result['error'];
            }
        } else {
            $result['error'] = "HTTP Error: $http_code";
        }
        
    } catch (Exception $e) {
        $result['error'] = $e->getMessage();
    }
    
    return $result;
}

/**
 * اختبار تسجيل الدخول
 */
function testLogin($settings) {
    try {
        $ch = curl_init();
        
        curl_setopt($ch, CURLOPT_URL, $settings['external_site_url'] . $settings['login_endpoint']);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query([
            'username' => $settings['login_username'],
            'password' => $settings['login_password']
        ]));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, intval($settings['timeout']));
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, $settings['ssl_verify'] == '1');
        curl_setopt($ch, CURLOPT_HEADER, true);
        
        $response = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        
        if ($error) {
            return ['success' => false, 'error' => $error];
        }
        
        if ($http_code == 200 || $http_code == 302) {
            return ['success' => true];
        } else {
            return ['success' => false, 'error' => "Login failed with HTTP $http_code"];
        }
        
    } catch (Exception $e) {
        return ['success' => false, 'error' => $e->getMessage()];
    }
}
?>
