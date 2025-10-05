<?php
require_once 'includes/functions.php';
require_once 'config/database.php';

// التحقق من تسجيل الدخول
if (!isLoggedIn()) {
    redirect('login.php');
}

$pageTitle = 'طباعة القائمة';

// التحقق من وجود معرف القائمة
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    showMessage('معرف القائمة غير صحيح', 'error');
    redirect('lists.php');
}

$list_id = intval($_GET['id']);

try {
    $pdo = getDBConnection();
    
    // جلب بيانات القائمة مع حساب المجاميع من list_items
    $sql = "SELECT l.*, u.full_name as created_by_name,
                   (SELECT COUNT(*) FROM list_items li WHERE li.list_id = l.id) as items_count,
                   (SELECT COALESCE(SUM(li.total_price), 0) FROM list_items li WHERE li.list_id = l.id) as calculated_total
            FROM lists l 
            LEFT JOIN users u ON l.created_by = u.id 
            WHERE l.id = ?";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$list_id]);
    $list = $stmt->fetch();
    
    if (!$list) {
        showMessage('القائمة غير موجودة', 'error');
        redirect('lists.php');
    }
    
    // جلب عناصر القائمة
    $sql = "SELECT * FROM list_items WHERE list_id = ? ORDER BY id";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$list_id]);
    $items = $stmt->fetchAll();
    
    // حساب المجموع الكلي
    $total_amount = array_sum(array_column($items, 'total_price'));
    
    // حساب الأرباح تلقائياً
    $profit = calculateProfit($list_id);
    $formatted_profit = formatCurrency($profit);
    
} catch (PDOException $e) {
    showMessage('خطأ في تحميل البيانات: ' . $e->getMessage(), 'error');
    redirect('lists.php');
}

// معالجة تحديث اسم الوكيل
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] == 'update_agent') {
    $agent_name = sanitize($_POST['agent_name']);
    $warehouse_name = sanitize($_POST['warehouse_name']);
    $list_name = sanitize($_POST['list_name']);
    
    try {
        // تحديث بيانات القائمة في قاعدة البيانات
        $update_sql = "UPDATE lists SET client_name = ?, name = ? WHERE id = ?";
        $update_stmt = $pdo->prepare($update_sql);
        $update_stmt->execute([$agent_name, $list_name, $list_id]);
        
        // حفظ البيانات في الجلسة للطباعة
        $_SESSION['print_agent_name'] = $agent_name;
        $_SESSION['print_warehouse_name'] = $warehouse_name;
        
        // إعادة جلب البيانات المحدثة
        $list['client_name'] = $agent_name;
        $list['name'] = $list_name;
        
        showMessage('تم حفظ التغييرات بنجاح', 'success');
        
        // إعادة توجيه لتجنب إعادة الإرسال
        header("Location: print_list.php?id=" . $list_id);
        exit();
        
    } catch (PDOException $e) {
        showMessage('خطأ في حفظ التغييرات: ' . $e->getMessage(), 'error');
    }
}

// جلب البيانات المحفوظة من الجلسة
$agent_name = $_SESSION['print_agent_name'] ?? $list['client_name'] ?? 'غير محدد';
$warehouse_name = $_SESSION['print_warehouse_name'] ?? 'المخزن الرئيسي';

// جلب الأسعار المؤقتة من الجلسة
$temp_prices = $_SESSION['temp_prices'] ?? [];
$temp_percentage = $_SESSION['temp_percentage'] ?? null;

// حساب المبلغ الإجمالي المحدث
$print_total = $total_amount; // القيمة الافتراضية
if (!empty($temp_prices)) {
    $print_total = 0;
    foreach ($items as $item) {
        $item_id = $item['id'];
        $original_price = floatval($item['unit_price'] ?? 0);
        $temp_price = isset($temp_prices[$item_id]) ? floatval($temp_prices[$item_id]) : $original_price;
        $quantity = intval($item['quantity'] ?? 0);
        $print_total += $temp_price * $quantity;
    }
}
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $pageTitle; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@300;400;600;700;900&display=swap" rel="stylesheet">
    <style>
        * {
            font-family: 'Cairo', sans-serif !important;
        }
        
        @media print {
            @page {
                size: A4;
                margin: 10mm;
                orientation: portrait;
            }
            
            .no-print {
                display: none !important;
            }
            
            body {
                font-family: 'Cairo', sans-serif !important;
                font-size: 10px !important;
                line-height: 1.4 !important;
                color: #000 !important;
                background: white !important;
                width: 100% !important;
                max-width: 210mm !important;
                margin: 0 auto !important;
            }
            
            .print-header {
                border-bottom: 3px solid #000 !important;
                margin-bottom: 15px !important;
                padding: 15px !important;
            }
            
            .print-content {
                margin: 0 !important;
                padding: 0 !important;
            }
            
            .table {
                font-size: 9px !important;
                margin-bottom: 0 !important;
                border-collapse: collapse !important;
                width: 100% !important;
            }
            
            .table th, .table td {
                padding: 4px 3px !important;
                border: 1px solid #000 !important;
                font-family: 'Cairo', sans-serif !important;
            }
            
            .print-footer {
                margin-top: 20px !important;
                border-top: 2px solid #000 !important;
                padding: 15px !important;
            }
            
            .thank-you-message {
                text-align: center !important;
                padding: 5px !important;
                background: transparent !important;
                border: none !important;
            }
            
            .thank-you-text h4 {
                font-size: 10px !important;
                font-weight: 700 !important;
                margin-bottom: 3px !important;
                color: #000 !important;
            }
            
            .thank-you-text p {
                font-size: 8px !important;
                margin-bottom: 5px !important;
                color: #495057 !important;
            }
            
            .company-signature {
                background: transparent !important;
                padding: 0 !important;
                border: none !important;
                display: inline-block !important;
            }
            
            .company-signature strong {
                font-size: 8px !important;
                font-weight: 700 !important;
                color: #000 !important;
            }
            
            .company-signature small {
                font-size: 6px !important;
                color: #6c757d !important;
            }
            
            .company-name {
                direction: ltr !important;
                unicode-bidi: bidi-override !important;
                font-family: 'Inter', 'Segoe UI', 'Roboto', 'Helvetica Neue', Arial, sans-serif !important;
                text-transform: uppercase !important;
            }
            
            .total-row {
                font-weight: bold !important;
                background-color: #f0f0f0 !important;
                color: #000 !important;
            }
            
            .total-row td {
                color: #000 !important;
                font-weight: bold !important;
            }
            
            /* إخفاء الحقول المخفية في الطباعة */
            .info-row[style*="display: none"] {
                display: none !important;
            }
        }
        
        .print-header {
            background: linear-gradient(135deg, #ffffff 0%, #f8f9fa 50%, #e9ecef 100%);
            color: #212529;
            padding: 35px;
            border: 3px solid #000;
            margin-bottom: 30px;
            position: relative;
            overflow: hidden;
            box-shadow: 0 8px 16px rgba(0,0,0,0.15);
        }
        
        .print-header::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 6px;
            background: linear-gradient(90deg, #000 0%, #333 25%, #666 50%, #333 75%, #000 100%);
        }
        
        .print-header::after {
            content: '';
            position: absolute;
            bottom: 0;
            left: 0;
            right: 0;
            height: 3px;
            background: linear-gradient(90deg, #000 0%, #666 50%, #000 100%);
        }
        
        .company-info {
            text-align: center;
            margin-bottom: 25px;
            position: relative;
        }
        
        .company-name {
            font-size: 36px;
            font-weight: 900;
            margin-bottom: 12px;
            color: #000;
            text-shadow: 2px 2px 4px rgba(0,0,0,0.2);
            letter-spacing: 2px;
            position: relative;
            direction: ltr !important;
            unicode-bidi: bidi-override !important;
            font-family: 'Inter', 'Segoe UI', 'Roboto', 'Helvetica Neue', Arial, sans-serif !important;
            text-transform: uppercase !important;
        }
        
        .company-name::after {
            content: '';
            position: absolute;
            bottom: -8px;
            left: 50%;
            transform: translateX(-50%);
            width: 100px;
            height: 3px;
            background: linear-gradient(90deg, transparent 0%, #000 50%, transparent 100%);
        }
        
        .company-tagline {
            font-size: 18px;
            font-weight: 500;
            color: #495057;
            font-style: italic;
            margin-top: 15px;
            position: relative;
        }
        
        .list-info {
            background: linear-gradient(135deg, rgba(255, 255, 255, 0.95) 0%, rgba(248, 249, 250, 0.9) 100%);
            padding: 25px;
            border: 2px solid #000;
            margin-top: 25px;
            border-radius: 12px;
            box-shadow: 0 4px 8px rgba(0,0,0,0.15);
            position: relative;
        }
        
        .list-info::before {
            content: '';
            position: absolute;
            top: -2px;
            left: -2px;
            right: -2px;
            bottom: -2px;
            background: linear-gradient(45deg, #000, #333, #000);
            border-radius: 12px;
            z-index: -1;
        }
        
        .info-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
            padding: 12px 15px;
            background: rgba(255, 255, 255, 0.7);
            border-radius: 8px;
            border: 1px solid #dee2e6;
            transition: all 0.3s ease;
        }
        
        .info-row:hover {
            background: rgba(248, 249, 250, 0.9);
            transform: translateX(5px);
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        
        .info-row:last-child {
            margin-bottom: 0;
        }
        
        .info-label {
            font-weight: 700;
            min-width: 150px;
            color: #495057;
            font-size: 15px;
            position: relative;
        }
        
        .info-label::after {
            content: ':';
            margin-right: 8px;
            color: #000;
            font-weight: 900;
        }
        
        .info-value {
            font-weight: 600;
            color: #000;
            font-size: 15px;
            background: rgba(0, 0, 0, 0.05);
            padding: 4px 12px;
            border-radius: 6px;
            border: 1px solid #dee2e6;
        }
        
        .print-content {
            background: white;
            padding: 25px;
            border: 2px solid #000;
            border-radius: 8px;
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        }
        
        .table {
            margin-bottom: 0;
            border-collapse: collapse;
            width: 100%;
        }
        
        .table th {
            background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
            font-weight: 700;
            text-align: center;
            border: 2px solid #000;
            padding: 12px 8px;
            font-size: 13px;
            color: #000;
        }
        
            .table td {
                text-align: center;
                border: 1px solid #000;
                vertical-align: middle;
                padding: 10px 8px;
                font-size: 12px;
            }
            
            .table td.text-start {
                text-align: center !important;
            }
        
        .table td.text-start {
            text-align: center !important;
        }
        
        .table tbody tr:nth-child(even) {
            background-color: #f8f9fa;
        }
        
        .table tbody tr:hover {
            background-color: #e9ecef;
        }
        
        .total-row {
            background: linear-gradient(135deg, #f0f0f0 0%, #e9ecef 100%);
            color: #000;
            font-weight: 700;
            border: 2px solid #000;
            font-size: 14px;
        }
        
        .total-row td {
            color: #000;
            font-weight: 700;
        }
        
        .print-footer {
            margin-top: 30px;
            padding: 20px;
            background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
            border: 2px solid #000;
            border-radius: 8px;
        }
        
        .signature-section {
            display: flex;
            justify-content: space-between;
            margin-top: 40px;
        }
        
        .signature-box {
            text-align: center;
            border-top: 1px solid #000;
            width: 200px;
            padding-top: 10px;
        }
        
        .agent-edit-form {
            background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
            padding: 25px;
            border: 2px solid #000;
            border-radius: 8px;
            margin-bottom: 25px;
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        }
        
        .agent-edit-form h4 {
            color: #000;
            font-weight: 700;
            margin-bottom: 20px;
            border-bottom: 2px solid #000;
            padding-bottom: 10px;
        }
        
        .form-label {
            font-weight: 600;
            color: #495057;
            margin-bottom: 8px;
        }
        
        .form-control {
            border: 2px solid #dee2e6;
            border-radius: 6px;
            padding: 10px 12px;
            font-family: 'Cairo', sans-serif;
            font-size: 14px;
        }
        
        .form-control:focus {
            border-color: #000;
            box-shadow: 0 0 0 0.2rem rgba(0,0,0,0.25);
        }
        
        .btn {
            font-family: 'Cairo', sans-serif;
            font-weight: 600;
            border-radius: 6px;
            padding: 10px 20px;
        }
        
        .btn-sm {
            padding: 6px 12px;
            font-size: 12px;
        }
        
        .toggle-btn {
            transition: all 0.3s ease;
        }
        
        .toggle-btn:hover {
            transform: translateY(-1px);
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        
        .thank-you-message {
            text-align: center;
            padding: 10px;
            background: transparent;
            border: none;
            margin-top: 10px;
        }
        
        .thank-you-text h4 {
            color: #000;
            font-weight: 700;
            font-size: 12px;
            margin-bottom: 5px;
            text-shadow: 1px 1px 2px rgba(0,0,0,0.1);
        }
        
        .thank-you-text p {
            color: #495057;
            font-size: 10px;
            margin-bottom: 8px;
            font-style: italic;
        }
        
        .company-signature {
            background: transparent;
            padding: 0;
            border: none;
            display: inline-block;
        }
        
        .company-signature strong {
            color: #000;
            font-size: 10px;
            font-weight: 700;
        }
        
        .company-signature small {
            color: #6c757d;
            font-size: 8px;
        }
        
        /* تنسيق جدول تعديل الأسعار */
        .price-input {
            border: 2px solid #dee2e6;
            border-radius: 6px;
            padding: 6px 8px;
            font-size: 13px;
            font-weight: 600;
            text-align: center;
            transition: all 0.3s ease;
        }
        
        .price-input:focus {
            border-color: #0d6efd;
            box-shadow: 0 0 0 0.2rem rgba(13, 110, 253, 0.25);
            background-color: #f8f9ff;
        }
        
        .price-input:hover {
            border-color: #6c757d;
        }
        
        .new-total-price {
            font-weight: 700;
            color: #0d6efd;
            text-align: center;
        }
        
        .table-sm th, .table-sm td {
            padding: 8px 6px;
            vertical-align: middle;
        }
        
        .table-sm thead th {
            background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
            font-weight: 700;
            color: #495057;
            border: 2px solid #000;
        }
        
        .table-sm tbody tr:hover {
            background-color: #f8f9ff;
        }
        
        .table-sm tbody tr:nth-child(even) {
            background-color: #f8f9fa;
        }
    </style>
</head>
<body>
    <div class="container-fluid">
        <!-- نموذج تعديل معلومات الطباعة -->
        <div class="agent-edit-form no-print" style="display: none;">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h4><i class="bi bi-pencil-square me-2"></i>تعديل معلومات الطباعة</h4>
                <button type="button" class="btn btn-outline-secondary btn-sm toggle-btn" onclick="toggleEditForm()">
                    <i class="bi bi-eye-slash me-1"></i>إخفاء
                </button>
            </div>
            <div id="editForm" style="display: block;">
                <form method="POST" class="mb-3">
                    <input type="hidden" name="action" value="update_agent">
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label"><i class="bi bi-person me-1"></i>اسم الوكيل/العميل</label>
                                <input type="text" class="form-control" name="agent_name" id="agent_name_input" 
                                       value="<?php echo htmlspecialchars($agent_name); ?>" required>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label"><i class="bi bi-building me-1"></i>اسم المخزن</label>
                                <input type="text" class="form-control" name="warehouse_name" id="warehouse_name_input" 
                                       value="<?php echo htmlspecialchars($warehouse_name); ?>" required>
                            </div>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label"><i class="bi bi-list-ul me-1"></i>رقم القائمة</label>
                                <input type="text" class="form-control" name="list_name" id="list_name_input" 
                                       value="<?php echo htmlspecialchars($list['name']); ?>" required>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label"><i class="bi bi-currency-dollar me-1"></i>المبلغ الإجمالي</label>
                                <input type="text" class="form-control" name="total_amount" 
                                       value="<?php echo formatCurrency($total_amount); ?>" readonly>
                            </div>
                        </div>
                    </div>
                    
                    <!-- قسم تعديل أسعار المنتجات -->
                    <div class="row" id="price-edit-section" style="display: none;">
                        <div class="col-12">
                            <div class="mb-3">
                                <label class="form-label"><i class="bi bi-sliders me-1"></i>تعديل أسعار المنتجات</label>
                                <div class="alert alert-info">
                                    <i class="bi bi-info-circle me-2"></i>
                                    <strong>ملاحظة:</strong> يمكنك تعديل أسعار المنتجات الفردية أو تطبيق نسبة تغيير على جميع المنتجات
                                </div>
                                
                                <!-- نسبة التغيير العامة -->
                                <div class="row mb-3">
                                    <div class="col-md-4">
                                        <label class="form-label">نسبة التغيير العامة (%)</label>
                                        <input type="number" class="form-control" id="global_percentage" 
                                               step="0.01" placeholder="أدخل النسبة (+/-)">
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label">المبلغ الجديد</label>
                                        <input type="text" class="form-control" id="new_total_amount" 
                                               readonly placeholder="سيتم حسابها تلقائياً">
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label">الإجراءات</label>
                                        <div class="d-flex gap-2">
                                            <button type="button" class="btn btn-outline-warning btn-sm" onclick="resetPrices()">
                                                <i class="bi bi-arrow-clockwise me-1"></i>إعادة تعيين
                                            </button>
                                            <button type="button" class="btn btn-outline-info btn-sm" onclick="applyDiscount(10)">
                                                <i class="bi bi-percent me-1"></i>خصم 10%
                                            </button>
                                        </div>
                                    </div>
                                </div>
                                
                                <!-- جدول المنتجات مع إمكانية التعديل -->
                                <div class="table-responsive">
                                    <table class="table table-sm table-bordered">
                                        <thead>
                                            <tr>
                                                <th>المنتج</th>
                                                <th style="width: 15%;">الكمية</th>
                                                <th style="width: 20%;">السعر الحالي</th>
                                                <th style="width: 20%;">السعر الجديد</th>
                                                <th style="width: 15%;">المجموع الجديد</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($items as $index => $item): ?>
                                            <tr>
                                                <td><?php echo htmlspecialchars($item['product_name'] ?? 'غير محدد'); ?></td>
                                                <td><?php echo $item['quantity'] ?? 0; ?></td>
                                                <td><?php echo formatCurrency($item['unit_price'] ?? 0); ?></td>
                                                <td>
                                                    <input type="text" class="form-control form-control-sm price-input formatted-number" 
                                                           data-original-price="<?php echo $item['unit_price'] ?? 0; ?>"
                                                           data-quantity="<?php echo $item['quantity'] ?? 0; ?>"
                                                           value="<?php echo number_format($item['unit_price'] ?? 0, 0, '.', ','); ?>"
                                                           placeholder="0">
                                                </td>
                                                <td class="new-total-price"><?php echo formatCurrency($item['total_price'] ?? 0); ?></td>
                                            </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="d-flex gap-2">
                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-check-circle me-2"></i>حفظ التغييرات
                        </button>
                        <button type="button" class="btn btn-secondary" onclick="toggleEditForm()">
                            <i class="bi bi-x-circle me-2"></i>إلغاء
                        </button>
                        <button type="button" class="btn btn-warning" onclick="toggleField('price-edit-section')">
                            <i class="bi bi-sliders me-2"></i>تعديل الأسعار
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- أزرار التحكم -->
        <div class="d-flex justify-content-between mb-4 no-print">
            <div>
                <a href="view_list.php?id=<?php echo $list_id; ?>" class="btn btn-secondary">
                    <i class="bi bi-arrow-right me-2"></i>العودة للقائمة
                </a>
                <button type="button" class="btn btn-info ms-2" onclick="toggleEditForm()">
                    <i class="bi bi-pencil-square me-2"></i>تعديل التفاصيل
                </button>
            </div>
            <div>
                <div class="btn-group me-2" role="group">
                    <button type="button" class="btn btn-outline-primary btn-sm" onclick="toggleField('list-name-row')">
                        <i class="bi bi-list-ul me-1"></i>رقم القائمة
                    </button>
                    <button type="button" class="btn btn-outline-primary btn-sm" onclick="toggleField('agent-name-row')">
                        <i class="bi bi-person me-1"></i>اسم الوكيل
                    </button>
                    <button type="button" class="btn btn-outline-primary btn-sm" onclick="toggleField('warehouse-name-row')">
                        <i class="bi bi-building me-1"></i>اسم المخزن
                    </button>
                    <button type="button" class="btn btn-outline-primary btn-sm" onclick="toggleField('date-row')">
                        <i class="bi bi-calendar me-1"></i>التاريخ
                    </button>
                    <button type="button" class="btn btn-outline-primary btn-sm" onclick="toggleField('total-amount-row')">
                        <i class="bi bi-currency-dollar me-1"></i>المبلغ
                    </button>
                    <button type="button" class="btn btn-outline-primary btn-sm" onclick="toggleField('profit-row')">
                        <i class="bi bi-graph-up me-1"></i>الأرباح
                    </button>
                    <button type="button" class="btn btn-outline-warning btn-sm" onclick="toggleField('price-edit-section')">
                        <i class="bi bi-sliders me-1"></i>تعديل الأسعار
                    </button>
                </div>
                <button type="button" class="btn btn-success btn-lg" onclick="window.print()">
                    <i class="bi bi-printer me-2"></i>طباعة القائمة
                </button>
            </div>
        </div>

        <!-- محتوى الطباعة -->
        <div class="print-content">
            <!-- رأس الطباعة -->
            <div class="print-header">
                <div class="company-info">
                    <div class="company-logo mb-2">
                        <i class="bi bi-box-seam-fill" style="font-size: 2rem; color: #000;"></i>
                    </div>
                    <div class="company-name" style="direction: ltr; unicode-bidi: bidi-override; font-family: 'Inter', 'Segoe UI', 'Roboto', 'Helvetica Neue', Arial, sans-serif; font-weight: 700; letter-spacing: 0.5px; text-transform: uppercase;">7!saby</div>
                    <div class="company-tagline">نظام إدارة المخازن والمبيعات</div>
                </div>
                
                <div class="list-info">
                    <div class="info-row" id="list-name-row">
                        <span class="info-label">رقم القائمة:</span>
                        <span class="info-value"><?php echo htmlspecialchars($list['name']); ?></span>
                    </div>
                    <div class="info-row" id="agent-name-row">
                        <span class="info-label">اسم الوكيل:</span>
                        <span class="info-value"><?php echo htmlspecialchars($agent_name); ?></span>
                    </div>
                    <div class="info-row" id="warehouse-name-row">
                        <span class="info-label">اسم المخزن:</span>
                        <span class="info-value"><?php echo htmlspecialchars($warehouse_name); ?></span>
                    </div>
                    <div class="info-row" id="date-row">
                        <span class="info-label">التاريخ:</span>
                        <span class="info-value"><?php echo date('Y-m-d H:i'); ?></span>
                    </div>
                    <div class="info-row" id="total-amount-row">
                        <span class="info-label">المبلغ الإجمالي:</span>
                        <span class="info-value"><?php echo formatCurrency($total_amount); ?></span>
                    </div>
                    <div class="info-row" id="profit-row">
                        <span class="info-label">الأرباح:</span>
                        <span class="info-value">
                            <?php 
                            if ($profit < 0) {
                                echo number_format(abs($profit)) . ' د.ع -';
                            } else {
                                echo $formatted_profit;
                            }
                            ?>
                        </span>
                    </div>
                </div>
            </div>

            <!-- جدول المنتجات -->
            <div class="table-responsive">
                <table class="table table-bordered">
                    <thead>
                        <tr>
                            <th style="width: 5%;">#</th>
                            <th style="width: 45%;">اسم المنتج</th>
                            <th style="width: 15%;">الكمية</th>
                            <th style="width: 15%;">سعر الوحدة</th>
                            <th style="width: 20%;">المجموع</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($items) > 0): ?>
                            <?php foreach ($items as $index => $item): ?>
                            <tr>
                                <td><?php echo $index + 1; ?></td>
                                <td>
                                    <strong><?php echo htmlspecialchars($item['product_name'] ?? 'غير محدد'); ?></strong>
                                </td>
                                <td><?php echo $item['quantity'] ?? 0; ?></td>
                                <td><?php echo formatCurrency($item['unit_price'] ?? 0); ?></td>
                                <td class="fw-bold">
                                    <?php echo formatCurrency($item['total_price'] ?? 0); ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="5" class="text-center text-muted">
                                    لا توجد منتجات في هذه القائمة
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                    <tfoot>
                        <tr class="total-row">
                            <td colspan="4" class="text-end fw-bold">المجموع الكلي:</td>
                            <td class="text-center fw-bold">
                                <?php echo formatCurrency($total_amount); ?>
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            <!-- رسالة الشكر -->
            <div class="print-footer">
                <div class="thank-you-message">
                    <div class="thank-you-text">
                        <h4>شكراً لاختياركم لنا</h4>
                    </div>
                </div>
            </div>

        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // طباعة تلقائية عند تحميل الصفحة إذا كان هناك معامل print
        if (window.location.search.includes('print=1')) {
            window.onload = function() {
                setTimeout(function() {
                    window.print();
                }, 500);
            };
        }

        // وظيفة لإظهار/إخفاء نموذج التعديل
        function toggleEditForm() {
            const editFormContainer = document.querySelector('.agent-edit-form');
            
            if (!editFormContainer) {
                console.warn('Edit form container not found');
                return;
            }
            
            if (editFormContainer.style.display === 'none' || editFormContainer.style.display === '') {
                editFormContainer.style.display = 'block';
            } else {
                editFormContainer.style.display = 'none';
            }
        }

        // إخفاء/إظهار الحقول
        function toggleField(fieldId) {
            const field = document.getElementById(fieldId);
            const button = document.querySelector(`button[onclick="toggleField('${fieldId}')"]`);
            
            if (!field || !button) {
                console.warn(`Element with ID '${fieldId}' or its button not found`);
                return;
            }
            
            if (field.style.display === 'none') {
                field.style.display = 'flex';
                button.classList.remove('btn-outline-danger');
                button.classList.add('btn-outline-primary');
                button.innerHTML = button.innerHTML.replace('bi-eye-slash', 'bi-eye');
            } else {
                field.style.display = 'none';
                button.classList.remove('btn-outline-primary');
                button.classList.add('btn-outline-danger');
                button.innerHTML = button.innerHTML.replace('bi-eye', 'bi-eye-slash');
            }
        }

        // تأكيد قبل الحفظ
        function confirmSave() {
            return confirm('هل أنت متأكد من حفظ التغييرات؟');
        }
        
        // إدارة تعديل أسعار المنتجات
        document.addEventListener('DOMContentLoaded', function() {
            const globalPercentageInput = document.getElementById('global_percentage');
            const newTotalAmountInput = document.getElementById('new_total_amount');
            const priceInputs = document.querySelectorAll('.price-input');
            const originalTotal = <?php echo $total_amount; ?>;
            
            // تحديث المبلغ الإجمالي عند تغيير الأسعار
            function updateTotalAmount() {
                let newTotal = 0;
                priceInputs.forEach(input => {
                    const quantity = parseFloat(input.dataset.quantity) || 0;
                    const newPrice = parseFloat(input.value) || 0;
                    newTotal += quantity * newPrice;
                });
                newTotalAmountInput.value = newTotal.toFixed(2) + ' د.ع';
            }
            
            // تطبيق نسبة التغيير العامة على جميع المنتجات
            if (globalPercentageInput) {
                globalPercentageInput.addEventListener('input', function() {
                    const percentage = parseFloat(this.value) || 0;
                    priceInputs.forEach(input => {
                        const originalPrice = parseFloat(input.dataset.originalPrice) || 0;
                        const newPrice = originalPrice * (1 + (percentage / 100));
                        input.value = formatNumber(newPrice);
                        updateTotalAmount();
                    });
                });
            }
            
            // تحديث السعر الفردي
            priceInputs.forEach(input => {
                input.addEventListener('input', function() {
                    const quantity = parseFloat(this.dataset.quantity) || 0;
                    const newPrice = parseFloat(this.value) || 0;
                    const newTotal = quantity * newPrice;
                    
                    // تحديث المجموع في نفس الصف
                    const row = this.closest('tr');
                    const totalCell = row.querySelector('.new-total-price');
                    if (totalCell) {
                        totalCell.textContent = newTotal.toFixed(2) + ' د.ع';
                    }
                    
                    updateTotalAmount();
                });
            });
            
            // تهيئة المبلغ الإجمالي الأولي
            updateTotalAmount();
            
            // تطبيق تنسيق الأرقام على حقول الأسعار
            applyNumberFormatting();
        });
        
        // تطبيق تنسيق الأرقام بفواصل الآلاف
        function applyNumberFormatting() {
            document.querySelectorAll('.formatted-number').forEach(input => {
                input.addEventListener('input', function() {
                    const cursorPosition = this.selectionStart;
                    const value = parseFormattedNumber(this.value);
                    this.value = formatNumber(value);
                    
                    // الحفاظ على موضع المؤشر
                    const newPosition = Math.min(cursorPosition, this.value.length);
                    this.setSelectionRange(newPosition, newPosition);
                    
                    // تحديث الحسابات
                    updateTotalAmount();
                });
                
                input.addEventListener('blur', function() {
                    const value = parseFormattedNumber(this.value);
                    this.value = formatNumber(value);
                    updateTotalAmount();
                });
            });
        }
        
        // تنسيق الأرقام بفواصل الآلاف
        function formatNumber(num) {
            if (!num || num === 0) return '0';
            return parseFloat(num).toLocaleString('en-US', {
                minimumFractionDigits: 0,
                maximumFractionDigits: 2
            });
        }
        
        // تحويل النص المنسق إلى رقم
        function parseFormattedNumber(str) {
            if (!str) return 0;
            return parseFloat(str.replace(/[,\s]/g, '')) || 0;
        }
        
        // إعادة تعيين الأسعار إلى القيم الأصلية
        function resetPrices() {
            const priceInputs = document.querySelectorAll('.price-input');
            const globalPercentageInput = document.getElementById('global_percentage');
            
            priceInputs.forEach(input => {
                const originalPrice = parseFloat(input.dataset.originalPrice) || 0;
                input.value = formatNumber(originalPrice);
            });
            
            if (globalPercentageInput) {
                globalPercentageInput.value = '';
            }
            
            // تحديث المبلغ الإجمالي
            updateTotalAmount();
        }
        
        // تطبيق خصم معين
        function applyDiscount(percentage) {
            const globalPercentageInput = document.getElementById('global_percentage');
            if (globalPercentageInput) {
                globalPercentageInput.value = -percentage;
                globalPercentageInput.dispatchEvent(new Event('input'));
            }
        }
        
        // دالة تنسيق العملة الموحد
        function formatCurrency(amount) {
            if (!amount || amount === 0) return '0 د.ع';
            
            const numAmount = parseFloat(amount);
            if (isNaN(numAmount)) return '0 د.ع';
            
            // تنسيق الرقم بفواصل الآلاف
            if (numAmount == Math.floor(numAmount)) {
                // للأرقام الصحيحة: 27,500 د.ع
                return numAmount.toLocaleString('en-US', {
                    minimumFractionDigits: 0,
                    maximumFractionDigits: 0
                }) + ' د.ع';
            } else {
                // للأرقام العشرية: 27,500.50 د.ع
                return numAmount.toLocaleString('en-US', {
                    minimumFractionDigits: 2,
                    maximumFractionDigits: 2
                }) + ' د.ع';
            }
        }
        
        // تحديث المبلغ الإجمالي (دالة عامة)
        function updateTotalAmount() {
            const priceInputs = document.querySelectorAll('.price-input');
            const newTotalAmountInput = document.getElementById('new_total_amount');
            
            let newTotal = 0;
            priceInputs.forEach(input => {
                const quantity = parseFloat(input.dataset.quantity) || 0;
                const newPrice = parseFormattedNumber(input.value) || 0;
                newTotal += quantity * newPrice;
                
                // تحديث المجموع في نفس الصف
                const row = input.closest('tr');
                const totalCell = row.querySelector('.new-total-price');
                if (totalCell) {
                    totalCell.textContent = formatCurrency(quantity * newPrice);
                }
            });
            
            if (newTotalAmountInput) {
                newTotalAmountInput.value = formatCurrency(newTotal);
            }
        }
    </script>
</body>
</html>
