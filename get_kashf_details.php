<?php
/**
 * صفحة جلب تفاصيل الكشف من الموقع الخارجي
 * الباخرة للتوصيل السريع
 */

// بيانات تسجيل الدخول
define('EXTERNAL_SITE', 'https://alkarar-exp.com');
define('LOGIN_USERNAME', 'محمد');
define('LOGIN_PASSWORD', '2000');

/**
 * تسجيل الدخول والحصول على Session
 */
function loginToExternalSite() {
    $ch = curl_init();
    
    // إعدادات cURL
    curl_setopt($ch, CURLOPT_URL, EXTERNAL_SITE . '/login_db.php');
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query([
        'username' => LOGIN_USERNAME,
        'password' => LOGIN_PASSWORD
    ]));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    curl_setopt($ch, CURLOPT_COOKIEJAR, '/tmp/kashf_cookies.txt');
    curl_setopt($ch, CURLOPT_COOKIEFILE, '/tmp/kashf_cookies.txt');
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
    curl_setopt($ch, CURLOPT_HEADER, true);
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    return ($httpCode == 200 || $httpCode == 302);
}

/**
 * جلب تفاصيل الكشف
 */
function getKashfDetails($kashfId) {
    $ch = curl_init();
    
    curl_setopt($ch, CURLOPT_URL, EXTERNAL_SITE . '/show_kshofat.php?kshofat_id=' . $kashfId);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_COOKIEFILE, '/tmp/kashf_cookies.txt');
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    
    $html = curl_exec($ch);
    curl_close($ch);
    
    return parseKashfDetails($html);
}

/**
 * استخراج تفاصيل الكشف من HTML
 */
function parseKashfDetails($html) {
    $details = [
        'summary' => [],
        'items' => []
    ];
    
    // استخراج الملخص
    preg_match('/المبلغ الكلي : ([0-9,]+)/', $html, $totalAmount);
    preg_match('/اجرة التوصيل : ([0-9,]+)/', $html, $deliveryFee);
    preg_match('/المبلغ الصافي : ([0-9,]+)/', $html, $netAmount);
    preg_match('/عدد الوصولات : ([0-9]+)/', $html, $itemsCount);
    
    $details['summary'] = [
        'total_amount' => isset($totalAmount[1]) ? $totalAmount[1] : '0',
        'delivery_fee' => isset($deliveryFee[1]) ? $deliveryFee[1] : '0',
        'net_amount' => isset($netAmount[1]) ? $netAmount[1] : '0',
        'items_count' => isset($itemsCount[1]) ? $itemsCount[1] : '0'
    ];
    
    // استخراج العناصر من الجدول
    preg_match_all('/<tr[^>]*id="(\d+)"[^>]*>(.*?)<\/tr>/s', $html, $rows, PREG_SET_ORDER);
    
    foreach ($rows as $row) {
        $rowId = $row[1];
        $rowContent = $row[2];
        
        // استخراج البيانات من الخلايا
        preg_match_all('/<td[^>]*>(.*?)<\/td>/s', $rowContent, $cells);
        
        if (isset($cells[1]) && count($cells[1]) >= 20) {
            $item = [
                'id' => $rowId,
                'index' => strip_tags($cells[1][1]),
                'receipt_number' => strip_tags($cells[1][2]),
                'client_name' => strip_tags($cells[1][3]),
                'delivery_person' => strip_tags($cells[1][4]),
                'city' => strip_tags($cells[1][5]),
                'area' => strip_tags($cells[1][6]),
                'customer_phone' => strip_tags($cells[1][7]),
                'total_amount' => strip_tags($cells[1][8]),
                'delivery_fee' => strip_tags($cells[1][9]),
                'net_amount' => strip_tags($cells[1][10]),
                'customer_name' => strip_tags($cells[1][11]),
                'order_number' => strip_tags($cells[1][12]),
                'client_phone' => strip_tags($cells[1][13]),
                'status' => strip_tags($cells[1][14]),
                'status_type' => strip_tags($cells[1][15]),
                'download' => strip_tags($cells[1][16]),
                'product_type' => strip_tags($cells[1][17]), // نوع البضاعة
                'quantity' => strip_tags($cells[1][18]), // العدد
                'notes' => strip_tags($cells[1][19])
            ];
            
            $details['items'][] = $item;
        }
    }
    
    return $details;
}

// معالجة الطلب
$kashfId = isset($_GET['kashf_id']) ? intval($_GET['kashf_id']) : 0;
$format = isset($_GET['format']) ? $_GET['format'] : 'html';

if ($kashfId > 0) {
    // تسجيل الدخول
    if (loginToExternalSite()) {
        // جلب التفاصيل
        $details = getKashfDetails($kashfId);
        
        // عرض النتائج
        if ($format == 'json') {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode($details, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
            exit;
        }
    } else {
        $error = "فشل تسجيل الدخول في الموقع الخارجي";
    }
}

?>
<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>جلب تفاصيل الكشف - الباخرة للتوصيل السريع</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <style>
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            padding: 20px;
        }
        .main-card {
            background: white;
            border-radius: 20px;
            box-shadow: 0 20px 60px rgba(0,0,0,0.3);
            padding: 30px;
            margin-bottom: 30px;
        }
        .summary-card {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 20px;
        }
        .summary-item {
            background: rgba(255,255,255,0.2);
            border-radius: 10px;
            padding: 15px;
            margin-bottom: 10px;
        }
        .summary-item h5 {
            margin: 0;
            font-size: 14px;
            opacity: 0.9;
        }
        .summary-item h3 {
            margin: 5px 0 0 0;
            font-weight: bold;
        }
        .item-card {
            background: #f8f9fa;
            border-radius: 15px;
            padding: 20px;
            margin-bottom: 15px;
            border-right: 5px solid #667eea;
            transition: transform 0.3s, box-shadow 0.3s;
        }
        .item-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 30px rgba(0,0,0,0.15);
        }
        .badge-custom {
            font-size: 16px;
            padding: 8px 15px;
        }
        .search-form {
            background: white;
            border-radius: 15px;
            padding: 25px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.2);
            margin-bottom: 30px;
        }
        .btn-gradient {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border: none;
            color: white;
            padding: 12px 30px;
            border-radius: 25px;
            font-weight: bold;
            transition: transform 0.3s;
        }
        .btn-gradient:hover {
            transform: scale(1.05);
            color: white;
        }
        .product-highlight {
            background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            font-weight: bold;
            font-size: 1.2em;
        }
    </style>
</head>
<body>

<div class="container">
    <!-- نموذج البحث -->
    <div class="search-form">
        <h2 class="text-center mb-4">
            <i class="bi bi-search"></i>
            جلب تفاصيل الكشف من الموقع الخارجي
        </h2>
        <form method="GET" class="row g-3">
            <div class="col-md-8">
                <label class="form-label">رقم الكشف</label>
                <input type="number" name="kashf_id" class="form-control form-control-lg" 
                       placeholder="أدخل رقم الكشف (مثال: 12413)" 
                       value="<?php echo $kashfId > 0 ? $kashfId : ''; ?>" required>
            </div>
            <div class="col-md-4">
                <label class="form-label">صيغة العرض</label>
                <select name="format" class="form-select form-select-lg">
                    <option value="html">عرض HTML</option>
                    <option value="json">عرض JSON</option>
                </select>
            </div>
            <div class="col-12 text-center">
                <button type="submit" class="btn btn-gradient btn-lg">
                    <i class="bi bi-download"></i>
                    جلب التفاصيل
                </button>
            </div>
        </form>
    </div>

    <?php if (isset($error)): ?>
        <div class="alert alert-danger">
            <i class="bi bi-exclamation-triangle"></i>
            <?php echo $error; ?>
        </div>
    <?php endif; ?>

    <?php if (isset($details) && !empty($details['items'])): ?>
        <!-- ملخص الكشف -->
        <div class="summary-card">
            <h3 class="text-center mb-4">
                <i class="bi bi-clipboard-data"></i>
                ملخص الكشف رقم <?php echo $kashfId; ?>
            </h3>
            
            <?php if (!empty($details['items']) && !empty($details['items'][0]['client_name'])): ?>
            <div class="mb-4 pb-3 border-bottom">
                <div class="d-flex align-items-center justify-content-center">
                    <i class="bi bi-person-circle me-3" style="font-size: 36px; color: white;"></i>
                    <div>
                        <h6 class="mb-1" style="opacity: 0.9;">العميل</h6>
                        <h4 class="mb-0"><?php echo $details['items'][0]['client_name']; ?></h4>
                    </div>
                </div>
            </div>
            <?php endif; ?>
            
            <div class="row">
                <div class="col-md-3">
                    <div class="summary-item">
                        <h5>المبلغ الكلي</h5>
                        <h3><?php echo $details['summary']['total_amount']; ?> د.ع</h3>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="summary-item">
                        <h5>أجرة التوصيل</h5>
                        <h3><?php echo $details['summary']['delivery_fee']; ?> د.ع</h3>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="summary-item">
                        <h5>المبلغ الصافي</h5>
                        <h3><?php echo $details['summary']['net_amount']; ?> د.ع</h3>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="summary-item">
                        <h5>عدد الوصولات</h5>
                        <h3><?php echo $details['summary']['items_count']; ?></h3>
                    </div>
                </div>
            </div>
        </div>

        <!-- جدول البضائع (نمط Excel) -->
        <div class="main-card">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h3 class="mb-0">
                    <i class="bi bi-table"></i>
                    تفاصيل البضائع
                </h3>
                <small class="text-muted">
                    <i class="bi bi-arrow-left-right me-1"></i>اسحب لليسار لعرض المزيد
                </small>
            </div>

            <div class="table-responsive table-scroll-excel" style="max-height: 600px; overflow-y: auto; overflow-x: auto; border-radius: 10px; box-shadow: 0 0 20px rgba(0,0,0,0.1); cursor: grab;">
                <table class="table table-bordered table-hover mb-0 excel-table">
                    <thead class="table-primary" style="position: sticky; top: 0; z-index: 10;">
                        <tr>
                            <th class="text-center" style="width: 60px;">#</th>
                            <th class="text-center" style="width: 140px;">رقم الوصل</th>
                            <th style="min-width: 300px;">نوع البضاعة</th>
                            <th class="text-center" style="width: 120px;">العدد</th>
                            <th class="text-center" style="width: 180px;">السعر الصافي</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        $totalQuantity = 0;
                        foreach ($details['items'] as $item): 
                            $totalQuantity += intval($item['quantity'] ?: 0);
                        ?>
                            <tr class="excel-row">
                                <td class="text-center fw-bold" style="background-color: #f8f9fa;">
                                    <?php echo $item['index']; ?>
                                </td>
                                <td class="text-center">
                                    <span class="badge bg-info text-dark">
                                        <?php echo $item['receipt_number']; ?>
                                    </span>
                                </td>
                                <td>
                                    <i class="bi bi-box text-primary me-2"></i>
                                    <strong><?php echo $item['product_type'] ? $item['product_type'] : 'غير محدد'; ?></strong>
                                </td>
                                <td class="text-center">
                                    <span class="badge bg-secondary">
                                        <?php echo $item['quantity'] ? $item['quantity'] : '0'; ?> قطعة
                                    </span>
                                </td>
                                <td class="text-end text-success fw-bold" style="background-color: #e8f5e9;">
                                    <?php echo $item['net_amount']; ?> د.ع
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot class="table-light" style="position: sticky; bottom: 0; z-index: 10;">
                        <tr class="fw-bold" style="background-color: #e3f2fd;">
                            <td colspan="2" class="text-end" style="font-size: 16px;">الإجمالي:</td>
                            <td class="text-center" style="background-color: #bbdefb;">
                                <?php echo $details['summary']['items_count']; ?> وصولات
                            </td>
                            <td class="text-center" style="background-color: #bbdefb;">
                                <?php echo $totalQuantity; ?> قطعة
                            </td>
                            <td class="text-end text-success" style="background-color: #c8e6c9; font-size: 16px;">
                                <?php echo $details['summary']['net_amount']; ?> د.ع
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
        
        <style>
            .excel-table {
                border-collapse: collapse !important;
            }
            .excel-table th {
                background: linear-gradient(135deg, #667eea 0%, #764ba2 100%) !important;
                color: white !important;
                font-weight: 600 !important;
                text-align: center !important;
                padding: 12px 8px !important;
                border: 1px solid #dee2e6 !important;
            }
            .excel-table td {
                border: 1px solid #dee2e6 !important;
                padding: 10px 8px !important;
                vertical-align: middle !important;
            }
            .excel-row:hover {
                background-color: #f0f8ff !important;
                transform: scale(1.01);
                box-shadow: 0 2px 8px rgba(0,0,0,0.1);
                transition: all 0.2s ease;
            }
            .excel-row {
                transition: all 0.2s ease;
            }
            .table-scroll-excel {
                scrollbar-width: thin;
                scrollbar-color: #667eea #e9ecef;
            }
            .table-scroll-excel::-webkit-scrollbar {
                height: 10px;
                width: 10px;
            }
            .table-scroll-excel::-webkit-scrollbar-track {
                background: #e9ecef;
                border-radius: 10px;
            }
            .table-scroll-excel::-webkit-scrollbar-thumb {
                background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
                border-radius: 10px;
            }
            .table-scroll-excel::-webkit-scrollbar-thumb:hover {
                background: linear-gradient(135deg, #5568d3 0%, #63408b 100%);
            }
            .table-scroll-excel:active {
                cursor: grabbing !important;
            }
        </style>
        
        <script>
            // تفعيل السحب بالماوس
            document.addEventListener('DOMContentLoaded', function() {
                const scrollContainer = document.querySelector('.table-scroll-excel');
                if (!scrollContainer) return;
                
                let isDown = false;
                let startX;
                let scrollLeft;
                
                scrollContainer.addEventListener('mousedown', (e) => {
                    isDown = true;
                    scrollContainer.style.cursor = 'grabbing';
                    startX = e.pageX - scrollContainer.offsetLeft;
                    scrollLeft = scrollContainer.scrollLeft;
                });
                
                scrollContainer.addEventListener('mouseleave', () => {
                    isDown = false;
                    scrollContainer.style.cursor = 'grab';
                });
                
                scrollContainer.addEventListener('mouseup', () => {
                    isDown = false;
                    scrollContainer.style.cursor = 'grab';
                });
                
                scrollContainer.addEventListener('mousemove', (e) => {
                    if (!isDown) return;
                    e.preventDefault();
                    const x = e.pageX - scrollContainer.offsetLeft;
                    const walk = (x - startX) * 2;
                    scrollContainer.scrollLeft = scrollLeft - walk;
                });
            });
        </script>

        <!-- زر تصدير JSON -->
        <div class="text-center">
            <a href="?kashf_id=<?php echo $kashfId; ?>&format=json" class="btn btn-outline-light btn-lg" target="_blank">
                <i class="bi bi-filetype-json"></i>
                تصدير JSON
            </a>
        </div>
    <?php elseif ($kashfId > 0 && !isset($error)): ?>
        <div class="alert alert-warning text-center">
            <i class="bi bi-info-circle"></i>
            لم يتم العثور على بيانات للكشف رقم <?php echo $kashfId; ?>
        </div>
    <?php endif; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
