<?php
// Cloudways Setup Script
// احذف هذا الملف بعد الانتهاء من الإعداد

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $db_host = $_POST['db_host'] ?? 'localhost';
    $db_name = $_POST['db_name'] ?? '';
    $db_user = $_POST['db_user'] ?? '';
    $db_pass = $_POST['db_pass'] ?? '';
    $db_port = $_POST['db_port'] ?? '5432';
    
    // إنشاء ملف إعدادات قاعدة البيانات
    $config_content = "<?php\n";
    $config_content .= "// إعدادات قاعدة البيانات - Cloudways\n";
    $config_content .= "define('DB_HOST', '{$db_host}');\n";
    $config_content .= "define('DB_PORT', '{$db_port}');\n";
    $config_content .= "define('DB_NAME', '{$db_name}');\n";
    $config_content .= "define('DB_USER', '{$db_user}');\n";
    $config_content .= "define('DB_PASS', '{$db_pass}');\n";
    $config_content .= "define('DB_CHARSET', 'utf8mb4');\n\n";
    $config_content .= "// إعدادات SSL\n";
    $config_content .= "define('DB_SSL_MODE', 'prefer');\n";
    $config_content .= "define('DB_CHANNEL_BINDING', 'disable');\n\n";
    $config_content .= "// إنشاء اتصال قاعدة البيانات\n";
    $config_content .= "function getDBConnection() {\n";
    $config_content .= "    try {\n";
    $config_content .= "        \$dsn = \"pgsql:host=\" . DB_HOST . \";port=\" . DB_PORT . \";dbname=\" . DB_NAME . \";sslmode=\" . DB_SSL_MODE . \";channel_binding=\" . DB_CHANNEL_BINDING;\n";
    $config_content .= "        \$pdo = new PDO(\$dsn, DB_USER, DB_PASS, [\n";
    $config_content .= "            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,\n";
    $config_content .= "            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,\n";
    $config_content .= "            PDO::ATTR_EMULATE_PREPARES => false,\n";
    $config_content .= "        ]);\n";
    $config_content .= "        return \$pdo;\n";
    $config_content .= "    } catch (PDOException \$e) {\n";
    $config_content .= "        error_log(\"خطأ في الاتصال بقاعدة البيانات: \" . \$e->getMessage());\n";
    $config_content .= "        die(\"خطأ في الاتصال بقاعدة البيانات\");\n";
    $config_content .= "    }\n";
    $config_content .= "}\n";
    $config_content .= "?>";
    
    if (!is_dir('config')) {
        mkdir('config', 0755, true);
    }
    
    if (file_put_contents('config/database.php', $config_content)) {
        echo "<div style='color: green; margin: 20px; font-family: Arial;'>✅ تم إنشاء ملف إعدادات قاعدة البيانات بنجاح!</div>";
        
        // اختبار الاتصال
        try {
            $dsn = "pgsql:host={$db_host};port={$db_port};dbname={$db_name};";
            $test_pdo = new PDO($dsn, $db_user, $db_pass);
            echo "<div style='color: green; margin: 20px; font-family: Arial;'>✅ تم اختبار الاتصال بقاعدة البيانات بنجاح!</div>";
        } catch (PDOException $e) {
            echo "<div style='color: red; margin: 20px; font-family: Arial;'>❌ فشل في الاتصال بقاعدة البيانات: " . $e->getMessage() . "</div>";
        }
        
        echo "<div style='margin: 20px; font-family: Arial;'>";
        echo "<a href='login.php' style='color: blue; text-decoration: none; background: #007bff; color: white; padding: 10px 20px; border-radius: 5px; display: inline-block;'>الذهاب لصفحة تسجيل الدخول</a>";
        echo "</div>";
        echo "<div style='color: red; margin: 20px; font-family: Arial;'>⚠️ <strong>مهم:</strong> احذف ملف setup_cloudways.php بعد الانتهاء من الإعداد!</div>";
    } else {
        echo "<div style='color: red; margin: 20px; font-family: Arial;'>❌ فشل في إنشاء ملف الإعدادات. تحقق من الأذونات.</div>";
    }
    exit;
}
?>
<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>إعداد 7!saby - Cloudways</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); min-height: 100vh; }
        .card { box-shadow: 0 15px 35px rgba(0,0,0,0.1); border: none; border-radius: 15px; }
        .card-header { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); border-radius: 15px 15px 0 0 !important; }
        .btn-primary { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); border: none; }
        .form-control:focus { border-color: #667eea; box-shadow: 0 0 0 0.2rem rgba(102, 126, 234, 0.25); }
    </style>
</head>
<body>
    <div class="container mt-5">
        <div class="row justify-content-center">
            <div class="col-md-8">
                <div class="card">
                    <div class="card-header text-white text-center">
                        <h4><i class="bi bi-cloud-upload"></i> إعداد قاعدة البيانات - Cloudways</h4>
                        <p class="mb-0">أدخل بيانات قاعدة البيانات الخاصة بـ Cloudways</p>
                    </div>
                    <div class="card-body p-4">
                        <div class="alert alert-info">
                            <h6><strong>تعليمات:</strong></h6>
                            <ul class="mb-0">
                                <li>احصل على بيانات قاعدة البيانات من لوحة تحكم Cloudways</li>
                                <li>إذا لم تنشئ قاعدة بيانات بعد، استخدم البيانات الخارجية الحالية</li>
                                <li>تأكد من أن قاعدة البيانات تدعم PostgreSQL</li>
                            </ul>
                        </div>
                        
                        <form method="POST">
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label for="db_host" class="form-label">عنوان الخادم</label>
                                    <input type="text" class="form-control" id="db_host" name="db_host" value="postgresql-202959-0.cloudclusters.net" required>
                                    <small class="text-muted">أو localhost إذا كانت قاعدة البيانات محلية</small>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label for="db_port" class="form-label">المنفذ</label>
                                    <input type="number" class="form-control" id="db_port" name="db_port" value="19988" required>
                                </div>
                            </div>
                            
                            <div class="mb-3">
                                <label for="db_name" class="form-label">اسم قاعدة البيانات</label>
                                <input type="text" class="form-control" id="db_name" name="db_name" value="mgkw" required>
                            </div>
                            
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label for="db_user" class="form-label">اسم المستخدم</label>
                                    <input type="text" class="form-control" id="db_user" name="db_user" value="bkmhdwxz" required>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label for="db_pass" class="form-label">كلمة المرور</label>
                                    <input type="password" class="form-control" id="db_pass" name="db_pass" value="Tz9AAPHpg2N1MRkjjgBkJnJOKXl8oA6O" required>
                                </div>
                            </div>
                            
                            <button type="submit" class="btn btn-primary w-100 py-2">
                                <i class="bi bi-check-circle"></i> إنشاء ملف الإعدادات واختبار الاتصال
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</body>
</html>