<?php
require_once 'includes/functions.php';
require_once 'config/database.php';

// التحقق من صلاحيات المالك
if (!isOwner()) {
    showMessage('ليس لديك صلاحة للوصول إلى هذه الصفحة', 'danger');
    redirect('dashboard.php');
}

$pageTitle = 'إدارة إعدادات الكشوفات - Owner Panel';

// معالجة تحديث الإعدادات
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_settings'])) {
    try {
        $pdo = getDBConnection();
        
        // التحقق من وجود جدول الإعدادات
        $stmt = $pdo->query("SELECT to_regclass('kashf_settings')");
        $table_exists = $stmt->fetchColumn();
        
        if (!$table_exists) {
            // إنشاء جدول الإعدادات
            $create_table = "CREATE TABLE kashf_settings (
                id SERIAL PRIMARY KEY,
                setting_key VARCHAR(100) UNIQUE NOT NULL,
                setting_value TEXT,
                description TEXT,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )";
            $pdo->exec($create_table);
        }
        
        // تحديث الإعدادات
        $settings = [
            'external_site_url' => $_POST['external_site_url'] ?? '',
            'login_username' => $_POST['login_username'] ?? '',
            'login_password' => $_POST['login_password'] ?? '',
            'login_endpoint' => $_POST['login_endpoint'] ?? '',
            'kashf_endpoint' => $_POST['kashf_endpoint'] ?? '',
            'timeout' => $_POST['timeout'] ?? '30',
            'ssl_verify' => $_POST['ssl_verify'] ?? '1',
            'cookie_path' => $_POST['cookie_path'] ?? '/tmp/kashf_cookies.txt',
            'fetch_timeout' => $_POST['fetch_timeout'] ?? '30',
            'max_retries' => $_POST['max_retries'] ?? '3',
            'user_agent' => $_POST['user_agent'] ?? 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36',
            'follow_redirects' => $_POST['follow_redirects'] ?? '1',
            'connection_timeout' => $_POST['connection_timeout'] ?? '10',
            'max_redirects' => $_POST['max_redirects'] ?? '5',
            'item_id_field' => $_POST['item_id_field'] ?? 'id',
            'quantity_field' => $_POST['quantity_field'] ?? 'quantity',
            'product_type_field' => $_POST['product_type_field'] ?? 'product_type'
        ];
        
        foreach ($settings as $key => $value) {
            $stmt = $pdo->prepare("
                INSERT INTO kashf_settings (setting_key, setting_value, description) 
                VALUES (?, ?, ?) 
                ON CONFLICT (setting_key) 
                DO UPDATE SET setting_value = EXCLUDED.setting_value, updated_at = CURRENT_TIMESTAMP
            ");
            
            $descriptions = [
                'external_site_url' => 'رابط الموقع الخارجي للكشوفات',
                'login_username' => 'اسم المستخدم لتسجيل الدخول',
                'login_password' => 'كلمة المرور لتسجيل الدخول',
                'login_endpoint' => 'نقطة تسجيل الدخول',
                'kashf_endpoint' => 'نقطة جلب تفاصيل الكشف',
                'timeout' => 'مهلة الاتصال (بالثواني)',
                'ssl_verify' => 'التحقق من شهادة SSL',
                'cookie_path' => 'مسار ملف الكوكيز',
                'fetch_timeout' => 'مهلة جلب البيانات (بالثواني)',
                'max_retries' => 'عدد المحاولات عند الفشل',
                'user_agent' => 'معلومات المتصفح المرسلة',
                'follow_redirects' => 'متابعة التوجيهات التلقائية',
                'connection_timeout' => 'مهلة إنشاء الاتصال (بالثواني)',
                'max_redirects' => 'عدد التوجيهات المسموح بها',
                'item_id_field' => 'اسم حقل معرف العنصر',
                'quantity_field' => 'اسم حقل الكمية',
                'product_type_field' => 'اسم حقل نوع البضاعة'
            ];
            
            $stmt->execute([$key, $value, $descriptions[$key] ?? '']);
        }
        
        showMessage('تم تحديث إعدادات الكشوفات بنجاح', 'success');
        
    } catch (PDOException $e) {
        showMessage('خطأ في تحديث الإعدادات: ' . $e->getMessage(), 'error');
    }
}

// جلب الإعدادات الحالية
try {
    $pdo = getDBConnection();
    $stmt = $pdo->query("SELECT setting_key, setting_value FROM kashf_settings");
    $settings = [];
    while ($row = $stmt->fetch()) {
        $settings[$row['setting_key']] = $row['setting_value'];
    }
} catch (PDOException $e) {
    $settings = [];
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

// دمج الإعدادات مع القيم الافتراضية
$current_settings = array_merge($default_settings, $settings);

include 'includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h2><i class="bi bi-gear me-2"></i>إدارة إعدادات الكشوفات</h2>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb">
                <li class="breadcrumb-item"><a href="admin_panel.php">لوحة الإدارة</a></li>
                <li class="breadcrumb-item active">إعدادات الكشوفات</li>
            </ol>
        </nav>
    </div>
    <div>
        <a href="admin_panel.php" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-right me-2"></i>العودة للوحة الإدارة
        </a>
    </div>
</div>

<!-- معلومات عامة -->
<div class="row mb-4">
    <div class="col-12">
        <div class="alert alert-info">
            <i class="bi bi-info-circle me-2"></i>
            <strong>معلومات:</strong> هذه الصفحة تتيح لك إدارة متغيرات الاتصال بالموقع الخارجي المسؤول عن الكشوفات. 
            يمكنك تعديل الروابط، بيانات الاعتماد، وإعدادات الاتصال.
        </div>
    </div>
</div>

<!-- نموذج الإعدادات -->
<div class="row">
    <div class="col-lg-8">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white border-0">
                <h5 class="mb-0">
                    <i class="bi bi-sliders me-2"></i>إعدادات الاتصال
                </h5>
            </div>
            <div class="card-body">
                <form method="POST">
                    <div class="row">
                        <!-- إعدادات الموقع -->
                        <div class="col-md-6 mb-3">
                            <label for="external_site_url" class="form-label">رابط الموقع الخارجي</label>
                            <input type="url" class="form-control" id="external_site_url" name="external_site_url" 
                                   value="<?php echo htmlspecialchars($current_settings['external_site_url']); ?>" 
                                   placeholder="https://alkarar-exp.com" required>
                            <div class="form-text">الرابط الأساسي للموقع الخارجي</div>
                        </div>
                        
                        <div class="col-md-6 mb-3">
                            <label for="timeout" class="form-label">مهلة الاتصال (ثانية)</label>
                            <input type="number" class="form-control" id="timeout" name="timeout" 
                                   value="<?php echo htmlspecialchars($current_settings['timeout']); ?>" 
                                   min="5" max="300" required>
                            <div class="form-text">مهلة انتظار الاستجابة</div>
                        </div>
                    </div>
                    
                    <hr>
                    
                    <!-- بيانات الاعتماد -->
                    <h6 class="mb-3"><i class="bi bi-shield-lock me-2"></i>بيانات الاعتماد</h6>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="login_username" class="form-label">اسم المستخدم</label>
                            <input type="text" class="form-control" id="login_username" name="login_username" 
                                   value="<?php echo htmlspecialchars($current_settings['login_username']); ?>" 
                                   placeholder="محمد" required>
                        </div>
                        
                        <div class="col-md-6 mb-3">
                            <label for="login_password" class="form-label">كلمة المرور</label>
                            <input type="password" class="form-control" id="login_password" name="login_password" 
                                   value="<?php echo htmlspecialchars($current_settings['login_password']); ?>" 
                                   placeholder="2000" required>
                        </div>
                    </div>
                    
                    <hr>
                    
                    <!-- نقاط الوصول -->
                    <h6 class="mb-3"><i class="bi bi-link-45deg me-2"></i>نقاط الوصول</h6>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="login_endpoint" class="form-label">نقطة تسجيل الدخول</label>
                            <input type="text" class="form-control" id="login_endpoint" name="login_endpoint" 
                                   value="<?php echo htmlspecialchars($current_settings['login_endpoint']); ?>" 
                                   placeholder="/login_db.php" required>
                            <div class="form-text">مسار صفحة تسجيل الدخول</div>
                        </div>
                        
                        <div class="col-md-6 mb-3">
                            <label for="kashf_endpoint" class="form-label">نقطة جلب الكشف</label>
                            <input type="text" class="form-control" id="kashf_endpoint" name="kashf_endpoint" 
                                   value="<?php echo htmlspecialchars($current_settings['kashf_endpoint']); ?>" 
                                   placeholder="/show_kshofat.php" required>
                            <div class="form-text">مسار صفحة عرض الكشف</div>
                        </div>
                    </div>
                    
                    <hr>
                    
                    <!-- إعدادات متقدمة -->
                    <h6 class="mb-3"><i class="bi bi-gear-wide me-2"></i>إعدادات متقدمة</h6>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="ssl_verify" class="form-label">التحقق من SSL</label>
                            <select class="form-select" id="ssl_verify" name="ssl_verify">
                                <option value="1" <?php echo $current_settings['ssl_verify'] == '1' ? 'selected' : ''; ?>>مفعل</option>
                                <option value="0" <?php echo $current_settings['ssl_verify'] == '0' ? 'selected' : ''; ?>>معطل</option>
                            </select>
                            <div class="form-text">التحقق من صحة شهادة SSL</div>
                        </div>
                        
                        <div class="col-md-6 mb-3">
                            <label for="cookie_path" class="form-label">مسار ملف الكوكيز</label>
                            <input type="text" class="form-control" id="cookie_path" name="cookie_path" 
                                   value="<?php echo htmlspecialchars($current_settings['cookie_path']); ?>" 
                                   placeholder="/tmp/kashf_cookies.txt" required>
                            <div class="form-text">مسار حفظ ملف الكوكيز</div>
                        </div>
                    </div>
                    
                    <hr>
                    
                    <!-- متغيرات الجلب -->
                    <h6 class="mb-3"><i class="bi bi-download me-2"></i>متغيرات الجلب</h6>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="fetch_timeout" class="form-label">مهلة جلب البيانات (ثانية)</label>
                            <input type="number" class="form-control" id="fetch_timeout" name="fetch_timeout" 
                                   value="<?php echo htmlspecialchars($current_settings['fetch_timeout'] ?? '30'); ?>" 
                                   min="5" max="300" required>
                            <div class="form-text">مهلة انتظار جلب البيانات</div>
                        </div>
                        
                        <div class="col-md-6 mb-3">
                            <label for="max_retries" class="form-label">عدد المحاولات</label>
                            <input type="number" class="form-control" id="max_retries" name="max_retries" 
                                   value="<?php echo htmlspecialchars($current_settings['max_retries'] ?? '3'); ?>" 
                                   min="1" max="10" required>
                            <div class="form-text">عدد المحاولات عند الفشل</div>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="user_agent" class="form-label">User Agent</label>
                            <input type="text" class="form-control" id="user_agent" name="user_agent" 
                                   value="<?php echo htmlspecialchars($current_settings['user_agent'] ?? 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36'); ?>" 
                                   placeholder="Mozilla/5.0..." required>
                            <div class="form-text">معلومات المتصفح المرسلة</div>
                        </div>
                        
                        <div class="col-md-6 mb-3">
                            <label for="follow_redirects" class="form-label">متابعة التوجيهات</label>
                            <select class="form-select" id="follow_redirects" name="follow_redirects">
                                <option value="1" <?php echo ($current_settings['follow_redirects'] ?? '1') == '1' ? 'selected' : ''; ?>>مفعل</option>
                                <option value="0" <?php echo ($current_settings['follow_redirects'] ?? '1') == '0' ? 'selected' : ''; ?>>معطل</option>
                            </select>
                            <div class="form-text">متابعة التوجيهات التلقائية</div>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="connection_timeout" class="form-label">مهلة الاتصال (ثانية)</label>
                            <input type="number" class="form-control" id="connection_timeout" name="connection_timeout" 
                                   value="<?php echo htmlspecialchars($current_settings['connection_timeout'] ?? '10'); ?>" 
                                   min="1" max="60" required>
                            <div class="form-text">مهلة إنشاء الاتصال</div>
                        </div>
                        
                        <div class="col-md-6 mb-3">
                            <label for="max_redirects" class="form-label">عدد التوجيهات القصوى</label>
                            <input type="number" class="form-control" id="max_redirects" name="max_redirects" 
                                   value="<?php echo htmlspecialchars($current_settings['max_redirects'] ?? '5'); ?>" 
                                   min="1" max="20" required>
                            <div class="form-text">عدد التوجيهات المسموح بها</div>
                        </div>
                    </div>
                    
                    <hr>
                    
                    <!-- إعدادات الحقول -->
                    <h6 class="mb-3"><i class="bi bi-list-ul me-2"></i>إعدادات الحقول</h6>
                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label for="item_id_field" class="form-label">حقل معرف العنصر</label>
                            <input type="text" class="form-control" id="item_id_field" name="item_id_field" 
                                   value="<?php echo htmlspecialchars($current_settings['item_id_field'] ?? 'id'); ?>" 
                                   placeholder="id" required>
                            <div class="form-text">اسم حقل معرف العنصر في البيانات</div>
                        </div>
                        
                        <div class="col-md-4 mb-3">
                            <label for="quantity_field" class="form-label">حقل الكمية</label>
                            <input type="text" class="form-control" id="quantity_field" name="quantity_field" 
                                   value="<?php echo htmlspecialchars($current_settings['quantity_field'] ?? 'quantity'); ?>" 
                                   placeholder="quantity" required>
                            <div class="form-text">اسم حقل الكمية في البيانات</div>
                        </div>
                        
                        <div class="col-md-4 mb-3">
                            <label for="product_type_field" class="form-label">حقل نوع البضاعة</label>
                            <input type="text" class="form-control" id="product_type_field" name="product_type_field" 
                                   value="<?php echo htmlspecialchars($current_settings['product_type_field'] ?? 'product_type'); ?>" 
                                   placeholder="product_type" required>
                            <div class="form-text">اسم حقل نوع البضاعة في البيانات</div>
                        </div>
                    </div>
                    
                    <div class="d-flex justify-content-between">
                        <button type="submit" name="update_settings" class="btn btn-primary">
                            <i class="bi bi-check-lg me-2"></i>حفظ الإعدادات
                        </button>
                        <button type="button" class="btn btn-outline-secondary" onclick="testConnection()">
                            <i class="bi bi-wifi me-2"></i>اختبار الاتصال
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <!-- معلومات إضافية -->
    <div class="col-lg-4">
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header bg-white border-0">
                <h6 class="mb-0">
                    <i class="bi bi-info-circle me-2"></i>معلومات النظام
                </h6>
            </div>
            <div class="card-body">
                <div class="mb-3">
                    <strong>الموقع الحالي:</strong><br>
                    <code><?php echo htmlspecialchars($current_settings['external_site_url']); ?></code>
                </div>
                <div class="mb-3">
                    <strong>حالة الاتصال:</strong><br>
                    <span id="connection_status" class="badge bg-secondary">غير محدد</span>
                </div>
                <div class="mb-3">
                    <strong>آخر تحديث:</strong><br>
                    <small class="text-muted"><?php echo date('Y-m-d H:i:s'); ?></small>
                </div>
            </div>
        </div>
        
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white border-0">
                <h6 class="mb-0">
                    <i class="bi bi-question-circle me-2"></i>مساعدة
                </h6>
            </div>
            <div class="card-body">
                <div class="mb-3">
                    <strong>كيفية الاستخدام:</strong>
                    <ol class="small">
                        <li>أدخل رابط الموقع الخارجي</li>
                        <li>أدخل بيانات الاعتماد</li>
                        <li>تأكد من صحة نقاط الوصول</li>
                        <li>احفظ الإعدادات</li>
                        <li>اختبر الاتصال</li>
                    </ol>
                </div>
                <div class="mb-3">
                    <strong>ملاحظات:</strong>
                    <ul class="small">
                        <li>تأكد من صحة بيانات الاعتماد</li>
                        <li>التحقق من SSL يزيد الأمان</li>
                        <li>مهلة الاتصال لا تقل عن 5 ثواني</li>
                        <li>متغيرات الجلب تحسن الأداء والموثوقية</li>
                        <li>عدد المحاولات يقلل من فشل الاتصال</li>
                        <li>User Agent يساعد في تجنب الحظر</li>
                    </ul>
                </div>
                
                <div class="mb-3">
                    <strong>متغيرات الجلب:</strong>
                    <ul class="small">
                        <li><strong>مهلة جلب البيانات:</strong> وقت انتظار الاستجابة</li>
                        <li><strong>عدد المحاولات:</strong> إعادة المحاولة عند الفشل</li>
                        <li><strong>User Agent:</strong> هوية المتصفح المرسلة</li>
                        <li><strong>متابعة التوجيهات:</strong> تتبع الروابط المؤقتة</li>
                        <li><strong>مهلة الاتصال:</strong> وقت إنشاء الاتصال</li>
                        <li><strong>عدد التوجيهات:</strong> حد أقصى للتوجيهات</li>
                    </ul>
                </div>
                
                <div class="mb-3">
                    <strong>إعدادات الحقول:</strong>
                    <ul class="small">
                        <li><strong>حقل معرف العنصر:</strong> اسم الحقل الذي يحتوي على معرف العنصر</li>
                        <li><strong>حقل الكمية:</strong> اسم الحقل الذي يحتوي على كمية البضاعة</li>
                        <li><strong>حقل نوع البضاعة:</strong> اسم الحقل الذي يحتوي على نوع البضاعة</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function testConnection() {
    const statusElement = document.getElementById('connection_status');
    statusElement.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>جاري الاختبار...';
    statusElement.className = 'badge bg-warning';
    
    // إرسال طلب AJAX لاختبار الاتصال
    fetch('api_test_kashf_connection.php')
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                if (data.test_result.connection_test && data.test_result.login_test) {
                    statusElement.innerHTML = 'متصل - تسجيل الدخول ناجح';
                    statusElement.className = 'badge bg-success';
                } else if (data.test_result.connection_test) {
                    statusElement.innerHTML = 'متصل - فشل تسجيل الدخول';
                    statusElement.className = 'badge bg-warning';
                } else {
                    statusElement.innerHTML = 'غير متصل';
                    statusElement.className = 'badge bg-danger';
                }
                
                // عرض تفاصيل إضافية
                if (data.test_result.response_time) {
                    statusElement.innerHTML += ` (${data.test_result.response_time}ms)`;
                }
            } else {
                statusElement.innerHTML = 'خطأ في الاختبار';
                statusElement.className = 'badge bg-danger';
            }
        })
        .catch(error => {
            statusElement.innerHTML = 'خطأ في الاتصال';
            statusElement.className = 'badge bg-danger';
            console.error('Error:', error);
        });
}
</script>

<?php include 'includes/footer.php'; ?>
