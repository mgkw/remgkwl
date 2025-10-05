<?php
require_once 'includes/functions.php';
require_once 'config/database.php';

// التحقق من تسجيل الدخول
if (!isLoggedIn()) {
    redirect('login.php');
}

$pageTitle = 'الملف الشخصي';

try {
    $pdo = getDBConnection();
    
    // جلب معلومات المستخدم
    $sql = "SELECT * FROM users WHERE id = ?";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$_SESSION['user_id']]);
    $user = $stmt->fetch();
    
    if (!$user) {
        showMessage('المستخدم غير موجود', 'error');
        redirect('login.php');
    }
    
    // معالجة تحديث الملف الشخصي
    if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] == 'update_profile') {
        $full_name = sanitize($_POST['full_name']);
        $email = sanitize($_POST['email']);
        $phone = sanitize($_POST['phone']);
        
        $sql = "UPDATE users SET full_name = ?, email = ?, phone = ? WHERE id = ?";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$full_name, $email, $phone, $_SESSION['user_id']]);
        
        $_SESSION['full_name'] = $full_name;
        showMessage('تم تحديث الملف الشخصي بنجاح', 'success');
        
        // إعادة تحميل بيانات المستخدم
        $sql = "SELECT * FROM users WHERE id = ?";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$_SESSION['user_id']]);
        $user = $stmt->fetch();
    }
    
    // معالجة تغيير كلمة المرور
    if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] == 'change_password') {
        $current_password = $_POST['current_password'];
        $new_password = $_POST['new_password'];
        $confirm_password = $_POST['confirm_password'];
        
        if (password_verify($current_password, $user['password'])) {
            if ($new_password === $confirm_password) {
                if (strlen($new_password) >= 6) {
                    $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                    $sql = "UPDATE users SET password = ? WHERE id = ?";
                    $stmt = $pdo->prepare($sql);
                    $stmt->execute([$hashed_password, $_SESSION['user_id']]);
                    showMessage('تم تغيير كلمة المرور بنجاح', 'success');
                } else {
                    showMessage('كلمة المرور الجديدة يجب أن تكون 6 أحرف على الأقل', 'error');
                }
            } else {
                showMessage('كلمة المرور الجديدة غير متطابقة', 'error');
            }
        } else {
            showMessage('كلمة المرور الحالية غير صحيحة', 'error');
        }
    }
    
} catch (PDOException $e) {
    showMessage('خطأ في تحميل البيانات: ' . $e->getMessage(), 'error');
    $user = null;
}

include 'includes/header.php';
?>

<?php if ($user): ?>
<div class="row">
    <div class="col-md-8">
        <!-- معلومات الملف الشخصي -->
        <div class="card mb-4">
            <div class="card-header">
                <h5 class="mb-0">معلومات الملف الشخصي</h5>
            </div>
            <div class="card-body">
                <form method="POST">
                    <input type="hidden" name="action" value="update_profile">
                    
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="username" class="form-label">اسم المستخدم</label>
                                <input type="text" class="form-control" id="username" value="<?php echo htmlspecialchars($user['username']); ?>" readonly>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="user_type" class="form-label">نوع المستخدم</label>
                                <input type="text" class="form-control" id="user_type" 
                                       value="<?php echo $user['user_type'] == 'owner' ? 'مالك' : 'مستخدم'; ?>" readonly>
                            </div>
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label for="full_name" class="form-label">الاسم الكامل *</label>
                        <input type="text" class="form-control" id="full_name" name="full_name" 
                               value="<?php echo htmlspecialchars($user['full_name']); ?>" required>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="email" class="form-label">البريد الإلكتروني</label>
                                <input type="email" class="form-control" id="email" name="email" 
                                       value="<?php echo htmlspecialchars($user['email'] ?? ''); ?>">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="phone" class="form-label">رقم الهاتف</label>
                                <input type="text" class="form-control" id="phone" name="phone" 
                                       value="<?php echo htmlspecialchars($user['phone'] ?? ''); ?>">
                            </div>
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">تاريخ الانضمام</label>
                        <input type="text" class="form-control" value="<?php echo formatDate($user['created_at']); ?>" readonly>
                    </div>
                    
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-check-circle me-2"></i>حفظ التغييرات
                    </button>
                </form>
            </div>
        </div>
        
        <!-- تغيير كلمة المرور -->
        <div class="card">
            <div class="card-header">
                <h5 class="mb-0">تغيير كلمة المرور</h5>
            </div>
            <div class="card-body">
                <form method="POST">
                    <input type="hidden" name="action" value="change_password">
                    
                    <div class="mb-3">
                        <label for="current_password" class="form-label">كلمة المرور الحالية *</label>
                        <input type="password" class="form-control" id="current_password" name="current_password" required>
                    </div>
                    
                    <div class="mb-3">
                        <label for="new_password" class="form-label">كلمة المرور الجديدة *</label>
                        <input type="password" class="form-control" id="new_password" name="new_password" required>
                    </div>
                    
                    <div class="mb-3">
                        <label for="confirm_password" class="form-label">تأكيد كلمة المرور الجديدة *</label>
                        <input type="password" class="form-control" id="confirm_password" name="confirm_password" required>
                    </div>
                    
                    <button type="submit" class="btn btn-warning">
                        <i class="bi bi-key me-2"></i>تغيير كلمة المرور
                    </button>
                </form>
            </div>
        </div>
    </div>
    
    <div class="col-md-4">
        <!-- معلومات إضافية -->
        <div class="card">
            <div class="card-header">
                <h5 class="mb-0">معلومات إضافية</h5>
            </div>
            <div class="card-body">
                <div class="text-center mb-3">
                    <i class="bi bi-person-circle fa-5x text-primary"></i>
                </div>
                
                <div class="mb-3">
                    <strong>الحالة:</strong>
                    <span class="badge bg-<?php echo $user['is_active'] ? 'success' : 'danger'; ?> ms-2">
                        <?php echo $user['is_active'] ? 'نشط' : 'غير نشط'; ?>
                    </span>
                </div>
                
                <div class="mb-3">
                    <strong>آخر تحديث:</strong>
                    <br>
                    <small class="text-muted"><?php echo formatDate($user['updated_at']); ?></small>
                </div>
                
                <hr>
                
                <div class="text-center">
                    <h6>إحصائيات سريعة</h6>
                    <p class="text-muted">سيتم إضافة إحصائيات المستخدم هنا</p>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
// التحقق من تطابق كلمة المرور
document.getElementById('confirm_password').addEventListener('input', function() {
    const newPassword = document.getElementById('new_password').value;
    const confirmPassword = this.value;
    
    if (newPassword !== confirmPassword) {
        this.setCustomValidity('كلمة المرور غير متطابقة');
    } else {
        this.setCustomValidity('');
    }
});

document.getElementById('new_password').addEventListener('input', function() {
    const confirmPassword = document.getElementById('confirm_password');
    if (confirmPassword.value) {
        confirmPassword.dispatchEvent(new Event('input'));
    }
});
</script>

<?php else: ?>
<div class="alert alert-danger">
    <h4>خطأ</h4>
    <p>لا يمكن تحميل معلومات المستخدم.</p>
    <a href="login.php" class="btn btn-primary">تسجيل الدخول مرة أخرى</a>
</div>
<?php endif; ?>

<?php include 'includes/footer.php'; ?>
