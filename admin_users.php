<?php
require_once 'includes/functions.php';
require_once 'config/database.php';

// التحقق من صلاحيات المالك
if (!isOwner()) {
    showMessage('ليس لديك صلاحية للوصول إلى هذه الصفحة', 'danger');
    redirect('dashboard.php');
}

$pageTitle = 'إدارة المستخدمين - Owner Panel';

try {
    $pdo = getDBConnection();
    
    // معالجة إضافة مستخدم جديد
    if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] == 'add_user') {
        $username = sanitize($_POST['username']);
        $password = password_hash($_POST['password'], PASSWORD_DEFAULT);
        $full_name = sanitize($_POST['full_name']);
        $role = sanitize($_POST['role']);
        $warehouse_name = sanitize($_POST['warehouse_name']);
        
        if ($username && $full_name && $role) {
            // إضافة المستخدم
            $sql = "INSERT INTO users (username, password, full_name, role, is_active) VALUES (?, ?, ?, ?, true)";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$username, $password, $full_name, $role]);
            $user_id = $pdo->lastInsertId();
            
            // إضافة مخزن إذا تم تحديده
            if ($warehouse_name && $role !== 'owner') {
                $sql = "INSERT INTO warehouses (name, user_id, is_active) VALUES (?, ?, true)";
                $stmt = $pdo->prepare($sql);
                $stmt->execute([$warehouse_name, $user_id]);
            }
            
            showMessage('تم إنشاء المستخدم والمخزن بنجاح', 'success');
        }
    }
    
    // معالجة تعديل المستخدم
    if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] == 'edit_user') {
        $user_id = $_POST['user_id'];
        $username = sanitize($_POST['username']);
        $full_name = sanitize($_POST['full_name']);
        $role = sanitize($_POST['role']);
        $is_active = isset($_POST['is_active']) ? 1 : 0;
        
        $sql = "UPDATE users SET username = ?, full_name = ?, role = ?, is_active = ? WHERE id = ?";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$username, $full_name, $role, $is_active, $user_id]);
        
        showMessage('تم تحديث بيانات المستخدم بنجاح', 'success');
    }
    
    // جلب جميع المستخدمين مع مخازنهم
    $sql = "SELECT u.*, 
                   (SELECT COUNT(*) FROM warehouses w WHERE w.user_id = u.id) as warehouses_count,
                   (SELECT w.name FROM warehouses w WHERE w.user_id = u.id LIMIT 1) as warehouse_name,
                   (SELECT w.id FROM warehouses w WHERE w.user_id = u.id LIMIT 1) as warehouse_id
            FROM users u 
            ORDER BY u.created_at DESC";
    $stmt = $pdo->query($sql);
    $users = $stmt->fetchAll();
    
} catch (PDOException $e) {
    showMessage('خطأ في تحميل البيانات: ' . $e->getMessage(), 'error');
    $users = [];
}

include 'includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h2><i class="bi bi-people me-2"></i>إدارة المستخدمين</h2>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb">
                <li class="breadcrumb-item"><a href="admin_panel.php">لوحة الإدارة</a></li>
                <li class="breadcrumb-item active">إدارة المستخدمين</li>
            </ol>
        </nav>
    </div>
    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addUserModal">
        <i class="bi bi-person-plus me-2"></i>إضافة مستخدم جديد
    </button>
</div>

<!-- قائمة المستخدمين -->
<div class="card">
    <div class="card-header">
        <h5 class="mb-0">قائمة المستخدمين (<?php echo count($users); ?>)</h5>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover mb-0 table-mobile-enhanced" id="adminUsersTable">
                <thead class="table-light">
                    <tr>
                        <th>ID</th>
                        <th>اسم المستخدم</th>
                        <th>الاسم الكامل</th>
                        <th>الدور</th>
                        <th>المخازن</th>
                        <th>الحالة</th>
                        <th>تاريخ الإنشاء</th>
                        <th>الإجراءات</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($users as $user): ?>
                    <tr>
                        <td><?php echo $user['id']; ?></td>
                        <td>
                            <strong><?php echo htmlspecialchars($user['username']); ?></strong>
                        </td>
                        <td><?php echo htmlspecialchars($user['full_name']); ?></td>
                        <td>
                            <span class="badge bg-<?php echo $user['role'] == 'owner' ? 'danger' : ($user['role'] == 'admin' ? 'warning' : 'info'); ?>">
                                <?php echo $user['role']; ?>
                            </span>
                        </td>
                        <td>
                            <?php if ($user['warehouses_count'] > 0): ?>
                                <div class="d-flex align-items-center">
                                    <span class="badge bg-success me-2"><?php echo $user['warehouses_count']; ?> مخزن</span>
                                    <div>
                                        <div class="fw-bold text-dark"><?php echo htmlspecialchars($user['warehouse_name']); ?></div>
                                        <small class="text-muted">ID: <?php echo $user['warehouse_id']; ?></small>
                                    </div>
                                </div>
                            <?php else: ?>
                                <span class="text-muted">لا يوجد</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <span class="badge bg-<?php echo $user['is_active'] ? 'success' : 'secondary'; ?>">
                                <?php echo $user['is_active'] ? 'نشط' : 'غير نشط'; ?>
                            </span>
                        </td>
                        <td>
                            <small><?php echo date('Y-m-d', strtotime($user['created_at'])); ?></small>
                        </td>
                        <td>
                            <div class="btn-group" role="group">
                                <button type="button" class="btn btn-sm btn-outline-primary" 
                                        onclick="editUser(<?php echo htmlspecialchars(json_encode($user)); ?>)">
                                    <i class="bi bi-pencil"></i>
                                </button>
                                <a href="admin_warehouses.php?user_id=<?php echo $user['id']; ?>" 
                                   class="btn btn-sm btn-outline-info" title="إدارة المخازن">
                                    <i class="bi bi-building"></i>
                                </a>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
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
                    <input type="hidden" name="action" value="add_user">
                    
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
                        <label for="role" class="form-label">الدور *</label>
                        <select class="form-select" id="role" name="role" required>
                            <option value="">اختر الدور</option>
                            <option value="admin">مدير</option>
                            <option value="user">مستخدم</option>
                            <option value="cashier">أمين صندوق</option>
                        </select>
                    </div>
                    
                    <div class="mb-3">
                        <label for="warehouse_name" class="form-label">اسم المخزن</label>
                        <input type="text" class="form-control" id="warehouse_name" name="warehouse_name" 
                               placeholder="اختياري - سيتم إنشاء مخزن للمستخدم">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">إلغاء</button>
                    <button type="submit" class="btn btn-primary">إنشاء المستخدم</button>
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
                    <input type="hidden" name="action" value="edit_user">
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
                        <label for="edit_role" class="form-label">الدور *</label>
                        <select class="form-select" id="edit_role" name="role" required>
                            <option value="admin">مدير</option>
                            <option value="user">مستخدم</option>
                            <option value="cashier">أمين صندوق</option>
                            <option value="owner">مالك</option>
                        </select>
                    </div>
                    
                    <div class="mb-3">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="edit_is_active" name="is_active">
                            <label class="form-check-label" for="edit_is_active">
                                الحساب نشط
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
    document.getElementById('edit_role').value = user.role;
    document.getElementById('edit_is_active').checked = user.is_active == 1;
    
    new bootstrap.Modal(document.getElementById('editUserModal')).show();
}
</script>

<?php include 'includes/footer.php'; ?>