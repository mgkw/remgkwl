<?php
require_once 'includes/functions.php';
require_once 'config/database.php';

$pageTitle = 'تسجيل الدخول';

// إذا كان المستخدم مسجل دخول بالفعل، إعادة توجيه
if (isLoggedIn()) {
    header('Cache-Control: no-cache, no-store, must-revalidate');
    header('Pragma: no-cache');
    header('Expires: 0');
    redirect('dashboard.php');
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $username = sanitizeInput($_POST['username']);
    $password = $_POST['password'];
    
    if (empty($username) || empty($password)) {
        $error = 'يرجى إدخال اسم المستخدم وكلمة المرور';
    } else {
        if (loginUser($username, $password)) {
            showMessage('تم تسجيل الدخول بنجاح', 'success');
            redirect('dashboard.php');
        } else {
            $error = 'اسم المستخدم أو كلمة المرور غير صحيحة';
        }
    }
}
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $pageTitle; ?></title>
    
    <!-- Bootstrap 5.3 RTL CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.rtl.min.css" rel="stylesheet">
    <!-- Bootstrap Icons -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
    <!-- Google Fonts - Inter -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    
    <style>
        /* CSS Variables for Dark Theme */
        :root {
            --bs-primary: #6c757d;
            --bs-primary-rgb: 108, 117, 125;
            --bs-secondary: #495057;
            --bs-success: #198754;
            --bs-danger: #dc3545;
            --bs-warning: #ffc107;
            --bs-info: #0dcaf0;
            --bs-light: #212830;
            --bs-dark: #151b23;
            --bs-body-font-family: 'Inter', system-ui, -apple-system, sans-serif;
            
            /* Dark theme colors */
            --primary-blue: #6c757d;
            --bg-primary: #212830;
            --bg-card: #2c3340;
            --bg-hover: #495057;
            --text-dark: #ffffff;
            --text-muted: #adb5bd;
            --border-light: #495057;
        }
        
        body {
            background: linear-gradient(135deg, var(--bg-primary) 0%, var(--bs-dark) 100%);
            min-height: 100vh;
            font-family: var(--bs-body-font-family);
            color: var(--text-dark);
        }
        
        /* Fix for brand name direction */
        .brand-name {
            direction: ltr !important;
            unicode-bidi: bidi-override !important;
            font-family: 'Inter', 'Segoe UI', 'Roboto', 'Helvetica Neue', Arial, sans-serif !important;
            font-weight: 700 !important;
            letter-spacing: 0.5px !important;
            text-transform: uppercase !important;
            color: var(--text-dark) !important;
        }
        
        .login-container {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        .login-card {
            background: var(--bg-card);
            backdrop-filter: blur(10px);
            border: 1px solid var(--border-light);
            border-radius: 20px;
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.3);
            max-width: 400px;
            width: 100%;
            color: var(--text-dark);
        }
        
        .login-header {
            text-align: center;
            padding: 2rem 2rem 1rem;
        }
        
        .login-title {
            font-size: 2rem;
            font-weight: 700;
            color: var(--text-dark);
            margin-bottom: 0.5rem;
        }
        
        .login-subtitle {
            color: var(--text-muted);
            font-size: 0.95rem;
            font-weight: 500;
        }
        
        .login-body {
            padding: 0 2rem 2rem;
        }
        
        .form-floating {
            margin-bottom: 1.5rem;
        }
        
        .form-floating > .form-control {
            height: calc(3.5rem + 2px);
            padding: 1rem 0.75rem;
            font-size: 1rem;
            border-radius: 12px;
            border: 2px solid var(--border-light);
            background-color: var(--bg-primary);
            color: var(--text-dark);
            transition: all 0.3s ease;
        }
        
        .form-floating > .form-control:focus {
            border-color: var(--primary-blue);
            background-color: var(--bg-primary);
            color: var(--text-dark);
            box-shadow: 0 0 0 0.25rem rgba(var(--bs-primary-rgb), 0.25);
        }
        
        .form-floating > .form-control::placeholder {
            color: var(--text-muted);
        }
        
        .form-floating > label {
            padding: 1rem 0.75rem;
            font-weight: 500;
            color: var(--text-muted);
        }
        
        .btn-login {
            width: 100%;
            height: 3.5rem;
            font-size: 1.1rem;
            font-weight: 600;
            border-radius: 12px;
            background: linear-gradient(135deg, var(--primary-blue) 0%, var(--bg-hover) 100%);
            border: none;
            color: var(--text-dark);
            transition: all 0.3s ease;
        }
        
        .btn-login:hover {
            background: linear-gradient(135deg, var(--bg-hover) 0%, var(--primary-blue) 100%);
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(var(--bs-primary-rgb), 0.3);
        }
        
        .btn-login:active {
            transform: translateY(0);
        }
        
        .login-footer {
            text-align: center;
            padding: 1rem 2rem 2rem;
            border-top: 1px solid var(--border-light);
            margin-top: 1rem;
        }
        
        /* زر إظهار كلمة المرور */
        .btn-toggle-password {
            color: var(--text-muted);
            text-decoration: none;
            transition: color 0.3s ease;
        }
        
        .btn-toggle-password:hover {
            color: var(--primary-blue);
        }
        
        .btn-toggle-password:focus {
            outline: none;
            box-shadow: none;
        }
        
        .alert {
            border-radius: 12px;
            border: none;
            font-weight: 500;
        }
        
        .alert-danger {
            background: rgba(220, 53, 69, 0.1);
            color: var(--bs-danger);
            border: 1px solid rgba(220, 53, 69, 0.2);
        }
        
        /* تحديث أيقونة تسجيل الدخول */
        .login-icon .bi {
            color: var(--text-dark) !important;
        }
        
        /* إضافة قواعد شاملة للتصميم الداكن */
        .form-floating > .form-control::-webkit-input-placeholder {
            color: var(--text-muted) !important;
        }
        
        .form-floating > .form-control::-moz-placeholder {
            color: var(--text-muted) !important;
        }
        
        .form-floating > .form-control:-ms-input-placeholder {
            color: var(--text-muted) !important;
        }
        
        /* إصلاح ألوان النصوص */
        .login-card * {
            color: var(--text-dark);
        }
        
        .login-card .text-primary {
            color: var(--primary-blue) !important;
        }
        
        .login-card .text-secondary {
            color: var(--text-muted) !important;
        }
        
        /* Responsive */
        @media (max-width: 576px) {
            .login-card {
                margin: 1rem;
                max-width: none;
            }
            
            .login-header,
            .login-body,
            .login-footer {
                padding-left: 1.5rem;
                padding-right: 1.5rem;
            }
            
            .login-title {
                font-size: 1.75rem;
            }
        }
    </style>
</head>
<body>
    <div class="login-container">
        <div class="login-card">
            <div class="login-header">
                <div class="login-icon mb-3">
                    <i class="bi bi-box-seam-fill" style="font-size: 3rem; color: var(--text-dark);"></i>
                </div>
                <h1 class="login-title brand-name">7!saby</h1>
            </div>
            
            <div class="login-body">
                <?php if ($error): ?>
                    <div class="alert alert-danger" role="alert">
                        <i class="bi bi-exclamation-triangle-fill me-2"></i>
                        <?php echo $error; ?>
                    </div>
                <?php endif; ?>
                
                <form method="POST" novalidate>
                    <div class="form-floating">
                        <input type="text" class="form-control" id="username" name="username" 
                               placeholder=" " value="<?php echo htmlspecialchars($username ?? ''); ?>" required>
                        <label for="username">
                            <i class="bi bi-person me-2"></i>اسم المستخدم
                        </label>
                    </div>
                    
                    <div class="form-floating position-relative">
                        <input type="password" class="form-control" id="password" name="password" 
                               placeholder=" " required>
                        <label for="password">
                            <i class="bi bi-lock me-2"></i>كلمة المرور
                        </label>
                        <button type="button" class="btn btn-link btn-toggle-password position-absolute top-50 end-0 translate-middle-y me-3 p-0 border-0 bg-transparent" 
                                onclick="togglePassword()" style="z-index: 10;" title="إظهار/إخفاء كلمة المرور">
                            <i class="bi bi-eye" id="togglePasswordIcon"></i>
                        </button>
                    </div>
                    
                    <button type="submit" class="btn btn-primary btn-login">
                        <i class="bi bi-box-arrow-in-right me-2"></i>
                        تسجيل الدخول
                    </button>
                </form>
            </div>
            
        </div>
    </div>
    
    <!-- Bootstrap 5.3 JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    
    <script>
        // تحسين تجربة المستخدم
        document.addEventListener('DOMContentLoaded', function() {
            // إزالة رسائل الخطأ عند البدء بالكتابة
            const inputs = document.querySelectorAll('.form-control');
            inputs.forEach(input => {
                input.addEventListener('input', function() {
                    const alert = document.querySelector('.alert-danger');
                    if (alert) {
                        alert.style.opacity = '0';
                        setTimeout(() => alert.remove(), 300);
                    }
                });
            });
            
            // تحسين التركيز على الحقول
            inputs.forEach(input => {
                input.addEventListener('focus', function() {
                    this.parentElement.classList.add('focused');
                });
                
                input.addEventListener('blur', function() {
                    if (!this.value) {
                        this.parentElement.classList.remove('focused');
                    }
                });
            });
        });
        
        // دالة إظهار/إخفاء كلمة المرور
        function togglePassword() {
            const passwordInput = document.getElementById('password');
            const toggleIcon = document.getElementById('togglePasswordIcon');
            
            if (passwordInput.type === 'password') {
                passwordInput.type = 'text';
                toggleIcon.className = 'bi bi-eye-slash';
            } else {
                passwordInput.type = 'password';
                toggleIcon.className = 'bi bi-eye';
            }
        }
    </script>
</body>
</html>