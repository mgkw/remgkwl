<?php
require_once 'config/database.php';

// بدء الجلسة
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// التحقق من تسجيل الدخول
function isLoggedIn() {
    return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
}

// التحقق من دور المالك
function isOwner() {
    return isLoggedIn() && ((isset($_SESSION['role']) && $_SESSION['role'] === 'owner') || 
           (isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'owner') ||
           (isset($_SESSION['user_type']) && $_SESSION['user_type'] === 'owner'));
}

// تسجيل دخول المستخدم
function loginUser($username, $password) {
    try {
        $pdo = getDBConnection();
        $stmt = $pdo->prepare("SELECT id, username, password, full_name, role, is_active FROM users WHERE username = ? AND is_active = true");
        $stmt->execute([$username]);
        $user = $stmt->fetch();
        
        if ($user) {
            // اختبار كلمة المرور الجديدة (bcrypt)
            $password_valid = password_verify($password, $user['password']);
            
            // إذا فشل، اختبار الطريقة القديمة (SHA256)
            if (!$password_valid) {
                $password_valid = (hash('sha256', $password) === $user['password']);
            }
            
            if ($password_valid) {
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['username'] = $user['username'];
                $_SESSION['full_name'] = $user['full_name'];
                $_SESSION['user_type'] = $user['role'];
                $_SESSION['role'] = $user['role']; // للتوافق مع الكود القديم
                return true;
            }
        }
        return false;
    } catch (PDOException $e) {
        return false;
    }
}

// تسجيل خروج المستخدم
function logoutUser() {
    // مسح جميع متغيرات الجلسة
    $_SESSION = array();
    
    // حذف ملف الجلسة
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params["path"], $params["domain"],
            $params["secure"], $params["httponly"]
        );
    }
    
    // تدمير الجلسة
    session_destroy();
    
    // إعادة التوجيه إلى صفحة تسجيل الدخول مع منع التخزين المؤقت
    header('Cache-Control: no-cache, no-store, must-revalidate');
    header('Pragma: no-cache');
    header('Expires: 0');
    header('Location: login.php');
    exit();
}

// عرض الرسائل
function displayMessage() {
    if (isset($_SESSION['message'])) {
        $message = $_SESSION['message'];
        $type = $_SESSION['message_type'] ?? 'info';
        echo "<div class='alert alert-{$type} alert-dismissible fade show' role='alert'>";
        echo $message;
        echo "<button type='button' class='btn-close' data-bs-dismiss='alert'></button>";
        echo "</div>";
        unset($_SESSION['message'], $_SESSION['message_type']);
    }
}

// تعيين رسالة
function setMessage($message, $type = 'info') {
    $_SESSION['message'] = $message;
    $_SESSION['message_type'] = $type;
}

// عرض رسالة (للتوافق مع الكود القديم)
function showMessage($message, $type = 'info') {
    setMessage($message, $type);
}

// تنسيق العملة الموحد
function formatCurrency($amount) {
    if (!$amount || $amount == 0) return '0 د.ع';
    
    // تحويل إلى رقم للتأكد من المعالجة الصحيحة
    $amount = floatval($amount);
    
    // فرض استخدام locale الإنجليزية للأرقام
    $originalLocale = setlocale(LC_NUMERIC, 0);
    setlocale(LC_NUMERIC, 'C');
    
    // تنسيق الرقم بفواصل الآلاف
    if ($amount == intval($amount)) {
        // للأرقام الصحيحة: 27,500 د.ع
        $formatted = number_format($amount, 0, '.', ',') . ' د.ع';
    } else {
        // للأرقام العشرية: 27,500.50 د.ع
        $formatted = number_format($amount, 2, '.', ',') . ' د.ع';
    }
    
    // استعادة locale الأصلية
    setlocale(LC_NUMERIC, $originalLocale);
    
    // تحويل أي أرقام عربية لإنجليزية (إضافية للأمان)
    $arabicNumbers = ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'];
    $englishNumbers = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];
    $formatted = str_replace($arabicNumbers, $englishNumbers, $formatted);
    
    return $formatted;
}

// تنسيق التاريخ
function formatDate($date) {
    if (empty($date) || $date === null) {
        return 'غير محدد';
    }
    $timestamp = strtotime($date);
    if ($timestamp === false) {
        return 'تاريخ غير صحيح';
    }
    return date('F d, Y g:i A', $timestamp);
}

// تنسيق التاريخ العربي
function formatDateArabic($date) {
    if (empty($date) || $date === null) {
        return 'غير محدد';
    }
    
    $months = [
        1 => 'يناير', 2 => 'فبراير', 3 => 'مارس', 4 => 'أبريل',
        5 => 'مايو', 6 => 'يونيو', 7 => 'يوليو', 8 => 'أغسطس',
        9 => 'سبتمبر', 10 => 'أكتوبر', 11 => 'نوفمبر', 12 => 'ديسمبر'
    ];
    
    $timestamp = strtotime($date);
    if ($timestamp === false) {
        return 'تاريخ غير صحيح';
    }
    
    $day = date('j', $timestamp);
    $month = $months[(int)date('n', $timestamp)];
    $year = date('Y', $timestamp);
    $time = date('H:i', $timestamp);
    
    return "{$day} {$month} {$year} - {$time}";
}

// تنظيف البيانات
function sanitizeInput($data) {
    return htmlspecialchars(strip_tags(trim($data)));
}

// دالة مختصرة للتنظيف (للتوافق مع الكود القديم)
function sanitize($data) {
    return sanitizeInput($data);
}

// التحقق من صحة البريد الإلكتروني
function isValidEmail($email) {
    return filter_var($email, FILTER_VALIDATE_EMAIL);
}

// إنشاء رمز عشوائي
function generateRandomString($length = 10) {
    return substr(str_shuffle(str_repeat($x='0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ', ceil($length/strlen($x)) )),1,$length);
}

// الحصول على إحصائيات المستخدم
function getUserStats($user_id = null) {
    try {
        $pdo = getDBConnection();
        $user_id = $user_id ?? $_SESSION['user_id'];
        
        $stats = [];
        
        // عدد المنتجات (نفس استعلام products.php)
        // جلب المنتجات المخصصة
        $sql_specialized = "SELECT COUNT(*) FROM products p 
            JOIN product_warehouse_prices pwp ON p.id = pwp.product_id
            JOIN warehouses w ON pwp.warehouse_id = w.id
            WHERE w.user_id = ?";
        $stmt = $pdo->prepare($sql_specialized);
        $stmt->execute([$user_id]);
        $specialized_count = $stmt->fetchColumn();
        
        // جلب المنتجات غير المخصصة
        $sql_unspecialized = "SELECT COUNT(*) FROM products WHERE is_unspecialized = true";
        $stmt = $pdo->prepare($sql_unspecialized);
        $stmt->execute();
        $unspecialized_count = $stmt->fetchColumn();
        
        // جلب المنتجات المنشأة من المخزن
        $sql_warehouse_created = "SELECT COUNT(*) FROM products WHERE is_warehouse_created = true AND created_by = ?";
        $stmt = $pdo->prepare($sql_warehouse_created);
        $stmt->execute([$user_id]);
        $warehouse_count = $stmt->fetchColumn();
        
        $stats['products_count'] = $specialized_count + $unspecialized_count + $warehouse_count;
        
        // عدد القوائم
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM lists WHERE created_by = ?");
        $stmt->execute([$user_id]);
        $stats['lists_count'] = $stmt->fetchColumn();
        
        // إجمالي الدخل
        $stmt = $pdo->prepare("SELECT COALESCE(SUM(amount), 0) FROM transactions WHERE user_id = ? AND type = 'income'");
        $stmt->execute([$user_id]);
        $stats['total_income'] = $stmt->fetchColumn();
        
        // إجمالي المصروفات
        $stmt = $pdo->prepare("SELECT COALESCE(SUM(amount), 0) FROM transactions WHERE user_id = ? AND type = 'expense'");
        $stmt->execute([$user_id]);
        $stats['total_expenses'] = $stmt->fetchColumn();
        
        // صافي الربح
        $stats['net_profit'] = $stats['total_income'] - $stats['total_expenses'];
        
        return $stats;
    } catch (PDOException $e) {
        return false;
    }
}

// الحصول على إحصائيات المالك (جميع المستخدمين)
function getOwnerStats() {
    try {
        $pdo = getDBConnection();
        
        $stats = [];
        
        // عدد المستخدمين
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE role = 'user'");
        $stmt->execute();
        $stats['users_count'] = $stmt->fetchColumn();
        
        // عدد المنتجات الإجمالي
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM products");
        $stmt->execute();
        $stats['products_count'] = $stmt->fetchColumn();
        
        // إجمالي الدخل
        $stmt = $pdo->prepare("SELECT COALESCE(SUM(amount), 0) FROM transactions WHERE type = 'income'");
        $stmt->execute();
        $stats['total_income'] = $stmt->fetchColumn();
        
        // إجمالي المصروفات
        $stmt = $pdo->prepare("SELECT COALESCE(SUM(amount), 0) FROM transactions WHERE type = 'expense'");
        $stmt->execute();
        $stats['total_expenses'] = $stmt->fetchColumn();
        
        // صافي الربح
        $stats['net_profit'] = $stats['total_income'] - $stats['total_expenses'];
        
        return $stats;
    } catch (PDOException $e) {
        return false;
    }
}

// التحقق من الصلاحيات
function hasPermission($action) {
    if (!isLoggedIn()) {
        return false;
    }
    
    if (isOwner()) {
        return true; // المالك له جميع الصلاحيات
    }
    
    // صلاحيات المستخدم العادي
    $userPermissions = [
        'view_own_data' => true,
        'edit_own_data' => true,
        'manage_own_products' => true,
        'manage_own_lists' => true,
        'manage_own_transactions' => true,
        'view_other_users' => false,
        'manage_users' => false,
        'view_all_reports' => false
    ];
    
    return isset($userPermissions[$action]) ? $userPermissions[$action] : false;
}

// إعادة التوجيه البسيط
function redirect($url) {
    // التأكد من عدم وجود مخرجات قبل التوجيه
    if (ob_get_level()) {
        ob_end_clean();
    }
    
    header("Location: $url");
    exit();
}

// إعادة التوجيه مع رسالة
function redirectWithMessage($url, $message, $type = 'info') {
    setMessage($message, $type);
    
    // التأكد من عدم وجود مخرجات قبل التوجيه
    if (ob_get_level()) {
        ob_end_clean();
    }
    
    header("Location: $url");
    exit();
}

// التحقق من وجود الملف
function requireLogin() {
    if (!isLoggedIn()) {
        redirectWithMessage('login.php', 'يجب تسجيل الدخول أولاً', 'warning');
    }
}

// التحقق من صلاحيات المالك
function requireOwner() {
    requireLogin();
    if (!isOwner()) {
        redirectWithMessage('dashboard.php', 'ليس لديك صلاحية للوصول إلى هذه الصفحة', 'danger');
    }
}

// حساب الأرباح لقائمة معينة
function calculateProfit($list_id) {
    try {
        $pdo = getDBConnection();
        
        // جلب بيانات القائمة
        $sql = "SELECT net_amount, total_amount FROM lists WHERE id = ?";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$list_id]);
        $list = $stmt->fetch();
        
        if (!$list) {
            return 0;
        }
        
        // تحويل المبلغ الصافي إلى رقم
        $net_value = 0;
        $net_amount_str = $list['net_amount'] ?? '0';
        if (preg_match('/^[0-9]+\.?[0-9]*$/', $net_amount_str)) {
            $net_value = floatval($net_amount_str);
        } elseif (preg_match('/^[0-9,]+\.?[0-9]*$/', $net_amount_str)) {
            $net_value = floatval(str_replace(',', '', $net_amount_str));
        }
        
        $total_amount = $list['total_amount'] ?? 0;
        return $net_value - $total_amount;
        
    } catch (Exception $e) {
        error_log("Error calculating profit: " . $e->getMessage());
        return 0;
    }
}

// تحديث الأرباح في قاعدة البيانات
function updateProfitInDatabase($list_id) {
    try {
        $pdo = getDBConnection();
        
        $profit = calculateProfit($list_id);
        $profit_formatted = formatCurrency($profit);
        
        $sql = "UPDATE lists SET profit_amount = ? WHERE id = ?";
        $stmt = $pdo->prepare($sql);
        return $stmt->execute([$profit_formatted, $list_id]);
        
    } catch (Exception $e) {
        error_log("Error updating profit in database: " . $e->getMessage());
        return false;
    }
}

// مزامنة جميع البيانات المالية لقائمة معينة
function synchronizeListData($list_id) {
    try {
        $pdo = getDBConnection();
        
        // حساب المجموع الفعلي من list_items
        $items_stmt = $pdo->prepare("SELECT COALESCE(SUM(total_price), 0) as actual_total FROM list_items WHERE list_id = ?");
        $items_stmt->execute([$list_id]);
        $actual_total = $items_stmt->fetch()['actual_total'];
        
        // حساب الربح الصحيح
        $profit = calculateProfit($list_id);
        $profit_formatted = formatCurrency($profit);
        
        // تحديث جميع البيانات
        $sql = "UPDATE lists SET 
                total_amount = ?, 
                profit_amount = ? 
                WHERE id = ?";
        $stmt = $pdo->prepare($sql);
        return $stmt->execute([$actual_total, $profit_formatted, $list_id]);
        
    } catch (Exception $e) {
        error_log("Error synchronizing list data: " . $e->getMessage());
        return false;
    }
}

// مزامنة جميع القوائم في النظام
function synchronizeAllLists() {
    try {
        $pdo = getDBConnection();
        
        // جلب جميع القوائم
        $stmt = $pdo->query("SELECT id FROM lists");
        $lists = $stmt->fetchAll();
        
        $synchronized_count = 0;
        foreach ($lists as $list) {
            if (synchronizeListData($list['id'])) {
                $synchronized_count++;
            }
        }
        
        return $synchronized_count;
        
    } catch (Exception $e) {
        error_log("Error synchronizing all lists: " . $e->getMessage());
        return false;
    }
}
?>