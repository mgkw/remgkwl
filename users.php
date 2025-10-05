<?php
require_once 'includes/functions.php';
require_once 'config/database.php';

// التحقق من تسجيل الدخول والصلاحيات
if (!isLoggedIn() || !isOwner()) {
    redirect('login.php');
}

$pageTitle = 'إدارة المستخدمين';

try {
    $pdo = getDBConnection();
    
    // معالجة إضافة مستخدم جديد
    if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] == 'add') {
        $username = sanitize($_POST['username']);
        $password = $_POST['password'];
        $full_name = sanitize($_POST['full_name']);
        $email = sanitize($_POST['email']);
        $phone = sanitize($_POST['phone']);
        $user_type = sanitize($_POST['user_type']);
        
        if (empty($username) || empty($password) || empty($full_name)) {
            showMessage('يرجى ملء جميع الحقول المطلوبة', 'error');
        } else {
            $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
            $sql = "INSERT INTO users (username, password, full_name, email, phone, user_type) 
                    VALUES (?, ?, ?, ?, ?, ?)";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$username, $hashedPassword, $full_name, $email, $phone, $user_type]);
            showMessage('تم إضافة المستخدم بنجاح', 'success');
        }
    }
    
    // معالجة تحديث المستخدم
    if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] == 'edit') {
        $user_id = $_POST['user_id'];
        $username = sanitize($_POST['username']);
        $full_name = sanitize($_POST['full_name']);
        $email = sanitize($_POST['email']);
        $phone = sanitize($_POST['phone']);
        $user_type = sanitize($_POST['user_type']);
        $is_active = isset($_POST['is_active']) ? 1 : 0;
        
        $sql = "UPDATE users SET username = ?, full_name = ?, email = ?, phone = ?, user_type = ?, is_active = ? WHERE id = ?";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$username, $full_name, $email, $phone, $user_type, $is_active, $user_id]);
        showMessage('تم تحديث المستخدم بنجاح', 'success');
    }
    
    // معالجة حذف المستخدم
    if (isset($_GET['delete'])) {
        $user_id = $_GET['delete'];
        $sql = "DELETE FROM users WHERE id = ? AND id != ?"; // منع حذف المالك
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$user_id, $_SESSION['user_id']]);
        showMessage('تم حذف المستخدم بنجاح', 'success');
    }
    
    // جلب قائمة المستخدمين
    $sql = "SELECT * FROM users ORDER BY created_at DESC";
    $stmt = $pdo->query($sql);
    $users = $stmt->fetchAll();
    
} catch (PDOException $e) {
    showMessage('خطأ في تحميل البيانات: ' . $e->getMessage(), 'error');
    $users = [];
}

include 'includes/header.php';
?>

<!-- Content Header المضغوط -->
<div class="row g-3 mb-3">
    <div class="col-12">
        <div class="mini-card">
            <div class="mini-card-header d-flex justify-content-between align-items-center">
                <div>
                    <i class="bi bi-people me-2"></i>
                    إدارة المستخدمين (<?php echo count($users); ?>)
                </div>
                <button type="button" class="btn btn-sm btn-header-action" data-bs-toggle="modal" data-bs-target="#addUserModal">
                    <i class="bi bi-person-plus me-1"></i>إضافة
                </button>
            </div>
            <div class="mini-card-body p-0">
                <?php if (empty($users)): ?>
                    <div class="text-center py-4">
                        <i class="bi bi-people text-muted fs-1"></i>
                        <p class="text-muted mb-0 mt-2">لا توجد مستخدمين</p>
                    </div>
                <?php else: ?>
                    <div class="compact-table-container">
                        <?php foreach ($users as $index => $user): ?>
                        <div class="compact-table-row <?php echo $index % 2 == 0 ? 'even' : 'odd'; ?>">
                            <div class="row align-items-center g-2 p-3">
                                <div class="col-md-3">
                                    <div class="d-flex align-items-center">
                                        <div class="user-avatar">
                                            <i class="bi bi-person-circle"></i>
                                        </div>
                                        <div class="ms-2">
                                            <div class="fw-bold"><?php echo htmlspecialchars($user['username']); ?></div>
                                            <small class="text-muted"><?php echo htmlspecialchars($user['full_name']); ?></small>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div>
                                        <small class="text-muted d-block">البريد الإلكتروني</small>
                                        <span class="small"><?php echo htmlspecialchars($user['email'] ?? '-'); ?></span>
                                    </div>
                                </div>
                                <div class="col-md-2">
                                    <div>
                                        <small class="text-muted d-block">الهاتف</small>
                                        <span class="small"><?php echo htmlspecialchars($user['phone'] ?? '-'); ?></span>
                                    </div>
                                </div>
                                <div class="col-md-2">
                                    <div class="d-flex flex-column gap-1">
                                        <span class="badge badge-<?php echo $user['user_type'] == 'owner' ? 'danger' : 'primary'; ?> small">
                                            <?php echo $user['user_type'] == 'owner' ? 'مالك' : 'مستخدم'; ?>
                                        </span>
                                        <span class="badge badge-<?php echo $user['is_active'] ? 'success' : 'danger'; ?> small">
                                            <?php echo $user['is_active'] ? 'نشط' : 'غير نشط'; ?>
                                        </span>
                                    </div>
                                </div>
                                <div class="col-md-2 text-end">
                                    <div class="btn-group" role="group">
                                        <button type="button" class="btn btn-sm btn-outline-primary" 
                                                onclick="editUser(<?php echo htmlspecialchars(json_encode($user)); ?>)"
                                                title="تعديل">
                                            <i class="bi bi-pencil"></i>
                                        </button>
                                        <?php if ($user['id'] != $_SESSION['user_id']): ?>
                                        <a href="?delete=<?php echo $user['id']; ?>" 
                                           class="btn btn-sm btn-outline-danger"
                                           onclick="return confirmDelete('هل أنت متأكد من حذف هذا المستخدم؟')"
                                           title="حذف">
                                            <i class="bi bi-trash"></i>
                                        </a>
                                        <?php endif; ?>
                                    </div>
                                    <div class="mt-1">
                                        <small class="text-muted"><?php echo date('d/m/Y', strtotime($user['created_at'])); ?></small>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Modal إضافة مستخدم -->
<div class="modal fade" id="addUserModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">إضافة مستخدم جديد</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <input type="hidden" name="action" value="add">
                    
                    <div class="mb-3">
                        <label for="username" class="form-label">اسم المستخدم *</label>
                        <input type="text" class="form-control" id="username" name="username" required>
                    </div>
                    
                    <div class="mb-3">
                        <label for="password" class="form-label">كلمة المرور *</label>
                        <input type="password" class="form-control" id="password" name="password" required>
                    </div>
                    
                    <div class="mb-3">
                        <label for="full_name" class="form-label">الاسم الكامل *</label>
                        <input type="text" class="form-control" id="full_name" name="full_name" required>
                    </div>
                    
                    <div class="mb-3">
                        <label for="email" class="form-label">البريد الإلكتروني</label>
                        <input type="email" class="form-control" id="email" name="email">
                    </div>
                    
                    <div class="mb-3">
                        <label for="phone" class="form-label">رقم الهاتف</label>
                        <input type="text" class="form-control" id="phone" name="phone">
                    </div>
                    
                    <div class="mb-3">
                        <label for="user_type" class="form-label">نوع المستخدم</label>
                        <select class="form-select" id="user_type" name="user_type" required>
                            <option value="user">مستخدم</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">إلغاء</button>
                    <button type="submit" class="btn btn-primary">إضافة</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal تعديل مستخدم -->
<div class="modal fade" id="editUserModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">تعديل المستخدم</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <input type="hidden" name="action" value="edit">
                    <input type="hidden" name="user_id" id="edit_user_id">
                    
                    <div class="mb-3">
                        <label for="edit_username" class="form-label">اسم المستخدم *</label>
                        <input type="text" class="form-control" id="edit_username" name="username" required>
                    </div>
                    
                    <div class="mb-3">
                        <label for="edit_full_name" class="form-label">الاسم الكامل *</label>
                        <input type="text" class="form-control" id="edit_full_name" name="full_name" required>
                    </div>
                    
                    <div class="mb-3">
                        <label for="edit_email" class="form-label">البريد الإلكتروني</label>
                        <input type="email" class="form-control" id="edit_email" name="email">
                    </div>
                    
                    <div class="mb-3">
                        <label for="edit_phone" class="form-label">رقم الهاتف</label>
                        <input type="text" class="form-control" id="edit_phone" name="phone">
                    </div>
                    
                    <div class="mb-3">
                        <label for="edit_user_type" class="form-label">نوع المستخدم</label>
                        <select class="form-select" id="edit_user_type" name="user_type" required>
                            <option value="user">مستخدم</option>
                        </select>
                    </div>
                    
                    <div class="mb-3">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="edit_is_active" name="is_active">
                            <label class="form-check-label" for="edit_is_active">
                                نشط
                            </label>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">إلغاء</button>
                    <button type="submit" class="btn btn-primary">حفظ التغييرات</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function editUser(user) {
    document.getElementById('edit_user_id').value = user.id;
    document.getElementById('edit_username').value = user.username;
    document.getElementById('edit_full_name').value = user.full_name;
    document.getElementById('edit_email').value = user.email || '';
    document.getElementById('edit_phone').value = user.phone || '';
    document.getElementById('edit_user_type').value = user.user_type;
    document.getElementById('edit_is_active').checked = user.is_active;
    
    new bootstrap.Modal(document.getElementById('editUserModal')).show();
}
</script>

<?php include 'includes/footer.php'; ?>
