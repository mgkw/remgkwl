<?php
/**
 * API لجلب تفاصيل الكشف من الموقع الخارجي
 * يستخدم مع AJAX
 */

header('Content-Type: application/json; charset=utf-8');

require_once 'config/database.php';

/**
 * جلب إعدادات الكشف من قاعدة البيانات
 */
function getKashfSettings() {
    try {
        $pdo = getDBConnection();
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
            'cookie_path' => '/tmp/kashf_cookies.txt',
            'fetch_timeout' => '30',
            'max_retries' => '3',
            'user_agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36',
            'follow_redirects' => '1',
            'connection_timeout' => '10',
            'max_redirects' => '5',
            'item_id_field' => 'id',
            'quantity_field' => 'quantity',
            'product_type_field' => 'product_type'
        ];
        
        return array_merge($default_settings, $settings);
    } catch (Exception $e) {
        // في حالة فشل الاتصال بقاعدة البيانات، استخدم القيم الافتراضية
        return [
            'external_site_url' => 'https://alkarar-exp.com',
            'login_username' => 'محمد',
            'login_password' => '2000',
            'login_endpoint' => '/login_db.php',
            'kashf_endpoint' => '/show_kshofat.php',
            'timeout' => '30',
            'ssl_verify' => '1',
            'cookie_path' => '/tmp/kashf_cookies.txt',
            'fetch_timeout' => '30',
            'max_retries' => '3',
            'user_agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36',
            'follow_redirects' => '1',
            'connection_timeout' => '10',
            'max_redirects' => '5',
            'item_id_field' => 'id',
            'quantity_field' => 'quantity',
            'product_type_field' => 'product_type'
        ];
    }
}

// جلب الإعدادات
$settings = getKashfSettings();

/**
 * تسجيل الدخول
 */
function loginToExternalSite($settings) {
    $ch = curl_init();
    
    curl_setopt($ch, CURLOPT_URL, $settings['external_site_url'] . $settings['login_endpoint']);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query([
        'username' => $settings['login_username'],
        'password' => $settings['login_password']
    ]));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, $settings['follow_redirects'] == '1');
    curl_setopt($ch, CURLOPT_COOKIEJAR, $settings['cookie_path']);
    curl_setopt($ch, CURLOPT_COOKIEFILE, $settings['cookie_path']);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, $settings['ssl_verify'] == '1');
    curl_setopt($ch, CURLOPT_HEADER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, $settings['timeout']);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, $settings['connection_timeout']);
    curl_setopt($ch, CURLOPT_USERAGENT, $settings['user_agent']);
    curl_setopt($ch, CURLOPT_MAXREDIRS, $settings['max_redirects']);
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    return ($httpCode == 200 || $httpCode == 302);
}

/**
 * جلب تفاصيل الكشف
 */
function getKashfDetails($kashfId, $settings) {
    $ch = curl_init();
    
    curl_setopt($ch, CURLOPT_URL, $settings['external_site_url'] . $settings['kashf_endpoint'] . '?kshofat_id=' . $kashfId);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_COOKIEFILE, $settings['cookie_path']);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, $settings['ssl_verify'] == '1');
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, $settings['follow_redirects'] == '1');
    curl_setopt($ch, CURLOPT_TIMEOUT, $settings['fetch_timeout']);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, $settings['connection_timeout']);
    curl_setopt($ch, CURLOPT_USERAGENT, $settings['user_agent']);
    curl_setopt($ch, CURLOPT_MAXREDIRS, $settings['max_redirects']);
    
    $html = curl_exec($ch);
    curl_close($ch);
    
    return parseKashfDetails($html, $settings);
}

/**
 * استخراج التفاصيل
 */
function parseKashfDetails($html, $settings) {
    $details = [
        'success' => false,
        'summary' => [],
        'items' => []
    ];
    
    // استخراج الملخص
    preg_match('/المبلغ الكلي : ([0-9,]+)/', $html, $totalAmount);
    preg_match('/اجرة التوصيل : ([0-9,]+)/', $html, $deliveryFee);
    preg_match('/المبلغ الصافي : ([0-9,]+)/', $html, $netAmount);
    preg_match('/عدد الوصولات : ([0-9]+)/', $html, $itemsCount);
    
    if (isset($totalAmount[1])) {
        $details['success'] = true;
        $details['summary'] = [
            'total_amount' => $totalAmount[1],
            'delivery_fee' => isset($deliveryFee[1]) ? $deliveryFee[1] : '0',
            'net_amount' => isset($netAmount[1]) ? $netAmount[1] : '0',
            'items_count' => isset($itemsCount[1]) ? $itemsCount[1] : '0'
        ];
    }
    
    // استخراج العناصر
    preg_match_all('/<tr[^>]*id="(\d+)"[^>]*>(.*?)<\/tr>/s', $html, $rows, PREG_SET_ORDER);
    
    foreach ($rows as $row) {
        $rowId = $row[1];
        $rowContent = $row[2];
        
        preg_match_all('/<td[^>]*>(.*?)<\/td>/s', $rowContent, $cells);
        
        if (isset($cells[1]) && count($cells[1]) >= 18) {
            $productType = strip_tags($cells[1][17]);
            $quantity = strip_tags($cells[1][18]);
            
            $item = [
                $settings['item_id_field'] => $rowId,
                'index' => strip_tags($cells[1][1]),
                'receipt_number' => strip_tags($cells[1][2]),
                'client_name' => strip_tags($cells[1][3]),
                'total_amount' => strip_tags($cells[1][8]),
                'delivery_fee' => strip_tags($cells[1][9]),
                'net_amount' => strip_tags($cells[1][10]),
                $settings['product_type_field'] => $productType ? $productType : 'غير محدد',
                $settings['quantity_field'] => $quantity ? $quantity : '0'
            ];
            
            $details['items'][] = $item;
        }
    }
    
    return $details;
}

// معالجة الطلب
$kashfId = isset($_GET['kashf_id']) ? intval($_GET['kashf_id']) : 0;

if ($kashfId > 0) {
    // تسجيل الدخول
    if (loginToExternalSite($settings)) {
        $details = getKashfDetails($kashfId, $settings);
        echo json_encode($details, JSON_UNESCAPED_UNICODE);
    } else {
        echo json_encode([
            'success' => false,
            'error' => 'فشل تسجيل الدخول'
        ], JSON_UNESCAPED_UNICODE);
    }
} else {
    echo json_encode([
        'success' => false,
        'error' => 'رقم كشف غير صحيح'
    ], JSON_UNESCAPED_UNICODE);
}
