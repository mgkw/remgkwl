// Custom JavaScript

document.addEventListener('DOMContentLoaded', function() {
    // إخفاء الرسائل تلقائياً بعد 5 ثوان
    setTimeout(function() {
        const alerts = document.querySelectorAll('.alert');
        alerts.forEach(function(alert) {
            const bsAlert = new bootstrap.Alert(alert);
            bsAlert.close();
        });
    }, 5000);
    
    // تحديث الوقت الحالي
    updateTime();
    setInterval(updateTime, 60000);
    
    // إضافة تأثيرات الحركة للكروت
    addCardAnimations();
    
    // تحسين تجربة المستخدم للنماذج
    enhanceForms();
    
    // إضافة تأثيرات للجداول
    enhanceTables();
});

// دالة تحديث الوقت
function updateTime() {
    const now = new Date();
    const timeString = now.toLocaleString('en-US', {
        year: 'numeric',
        month: 'long',
        day: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
        hour12: true
    });
    const timeElement = document.getElementById('current-time');
    if (timeElement) {
        timeElement.textContent = timeString;
    }
}

// دالة تأكيد الحذف
function confirmDelete(message = 'هل أنت متأكد من الحذف؟') {
    return confirm(message);
}

// دالة إضافة تأثيرات الحركة للكروت
function addCardAnimations() {
    const cards = document.querySelectorAll('.card');
    cards.forEach(function(card) {
        card.addEventListener('mouseenter', function() {
            this.style.transform = 'translateY(-5px)';
            this.style.boxShadow = '0 8px 15px rgba(0,0,0,0.2)';
        });
        
        card.addEventListener('mouseleave', function() {
            this.style.transform = 'translateY(0)';
            this.style.boxShadow = '0 4px 6px rgba(0,0,0,0.1)';
        });
    });
}

// دالة تحسين تجربة المستخدم للنماذج
function enhanceForms() {
    // إضافة تأثيرات للحقول
    const formControls = document.querySelectorAll('.form-control');
    formControls.forEach(function(control) {
        control.addEventListener('focus', function() {
            this.parentElement.classList.add('focused');
        });
        
        control.addEventListener('blur', function() {
            if (!this.value) {
                this.parentElement.classList.remove('focused');
            }
        });
    });
    
    // تحسين تجربة كلمة المرور
    const passwordFields = document.querySelectorAll('input[type="password"]');
    passwordFields.forEach(function(field) {
        const toggleButton = document.createElement('button');
        toggleButton.type = 'button';
        toggleButton.className = 'btn btn-outline-secondary btn-sm position-absolute';
        toggleButton.style.right = '10px';
        toggleButton.style.top = '50%';
        toggleButton.style.transform = 'translateY(-50%)';
        toggleButton.innerHTML = '<i class="bi bi-eye"></i>';
        
        const parent = field.parentElement;
        parent.style.position = 'relative';
        parent.appendChild(toggleButton);
        
        toggleButton.addEventListener('click', function() {
            if (field.type === 'password') {
                field.type = 'text';
                this.innerHTML = '<i class="bi bi-eye-slash"></i>';
            } else {
                field.type = 'password';
                this.innerHTML = '<i class="bi bi-eye"></i>';
            }
        });
    });
}

// دالة تحسين الجداول
function enhanceTables() {
    const tables = document.querySelectorAll('.table');
    tables.forEach(function(table) {
        // إضافة تأثير hover للصفوف
        const rows = table.querySelectorAll('tbody tr');
        rows.forEach(function(row) {
            row.addEventListener('mouseenter', function() {
                this.style.backgroundColor = '#f8f9fa';
            });
            
            row.addEventListener('mouseleave', function() {
                this.style.backgroundColor = '';
            });
        });
    });
}

// دالة تحميل البيانات بشكل تدريجي
function loadDataWithAnimation(container, data) {
    container.innerHTML = '';
    data.forEach(function(item, index) {
        setTimeout(function() {
            const element = createDataElement(item);
            element.style.opacity = '0';
            element.style.transform = 'translateY(20px)';
            container.appendChild(element);
            
            setTimeout(function() {
                element.style.transition = 'all 0.3s ease';
                element.style.opacity = '1';
                element.style.transform = 'translateY(0)';
            }, 100);
        }, index * 100);
    });
}

// دالة إنشاء عنصر البيانات
function createDataElement(item) {
    const div = document.createElement('div');
    div.className = 'data-item';
    div.innerHTML = item.content;
    return div;
}

// دالة إظهار رسالة تحميل
function showLoading(message = 'جاري التحميل...') {
    const loadingDiv = document.createElement('div');
    loadingDiv.id = 'loading-overlay';
    loadingDiv.className = 'position-fixed top-0 start-0 w-100 h-100 d-flex justify-content-center align-items-center';
    loadingDiv.style.backgroundColor = 'rgba(0,0,0,0.5)';
    loadingDiv.style.zIndex = '9999';
    loadingDiv.innerHTML = `
        <div class="text-center text-white">
            <div class="spinner-border mb-3" role="status">
                <span class="visually-hidden">Loading...</span>
            </div>
            <p>${message}</p>
        </div>
    `;
    document.body.appendChild(loadingDiv);
}

// دالة إخفاء رسالة التحميل
function hideLoading() {
    const loadingDiv = document.getElementById('loading-overlay');
    if (loadingDiv) {
        loadingDiv.remove();
    }
}

// دالة إظهار رسالة نجاح
function showSuccess(message) {
    showAlert(message, 'success');
}

// دالة إظهار رسالة خطأ
function showError(message) {
    showAlert(message, 'danger');
}

// دالة إظهار رسالة تحذير
function showWarning(message) {
    showAlert(message, 'warning');
}

// دالة إظهار رسالة معلومات
function showInfo(message) {
    showAlert(message, 'info');
}

// دالة إظهار التنبيهات
function showAlert(message, type) {
    const alertDiv = document.createElement('div');
    alertDiv.className = `alert alert-${type} alert-dismissible fade show position-fixed`;
    alertDiv.style.top = '20px';
    alertDiv.style.right = '20px';
    alertDiv.style.zIndex = '9999';
    alertDiv.style.minWidth = '300px';
    alertDiv.innerHTML = `
        ${message}
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    `;
    
    document.body.appendChild(alertDiv);
    
    // إزالة التنبيه تلقائياً بعد 5 ثوان
    setTimeout(function() {
        if (alertDiv.parentNode) {
            alertDiv.remove();
        }
    }, 5000);
}

// دالة تنسيق الأرقام
function formatNumber(number) {
    return new Intl.NumberFormat('en-US').format(number);
}

// دالة تنسيق العملة الموحد
function formatCurrency(amount) {
    if (!amount || amount === 0) return '0 د.ع';
    
    // تحويل إلى رقم للتأكد من المعالجة الصحيحة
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

// دالة تنسيق التاريخ
function formatDate(date) {
    return new Intl.DateTimeFormat('en-US', {
        year: 'numeric',
        month: 'long',
        day: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
        hour12: true
    }).format(new Date(date));
}

// دالة التحقق من صحة البريد الإلكتروني
function isValidEmail(email) {
    const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
    return emailRegex.test(email);
}

// دالة التحقق من صحة رقم الهاتف
function isValidPhone(phone) {
    const phoneRegex = /^[\+]?[0-9\s\-\(\)]{10,}$/;
    return phoneRegex.test(phone);
}

// دالة إضافة تأثير الكتابة
function typeWriter(element, text, speed = 50) {
    let i = 0;
    element.innerHTML = '';
    
    function type() {
        if (i < text.length) {
            element.innerHTML += text.charAt(i);
            i++;
            setTimeout(type, speed);
        }
    }
    
    type();
}

// دالة إضافة تأثير العد
function countUp(element, start, end, duration = 2000) {
    const startTime = performance.now();
    const range = end - start;
    
    function updateCount(currentTime) {
        const elapsed = currentTime - startTime;
        const progress = Math.min(elapsed / duration, 1);
        const current = Math.floor(start + (range * progress));
        
        element.textContent = formatNumber(current);
        
        if (progress < 1) {
            requestAnimationFrame(updateCount);
        }
    }
    
    requestAnimationFrame(updateCount);
}

// دالة إضافة تأثير التمرير السلس
function smoothScrollTo(element) {
    element.scrollIntoView({
        behavior: 'smooth',
        block: 'start'
    });
}

// دالة إضافة تأثير الظهور التدريجي
function fadeInElements() {
    const elements = document.querySelectorAll('.fade-in');
    const observer = new IntersectionObserver(function(entries) {
        entries.forEach(function(entry) {
            if (entry.isIntersecting) {
                entry.target.style.opacity = '1';
                entry.target.style.transform = 'translateY(0)';
            }
        });
    });
    
    elements.forEach(function(element) {
        element.style.opacity = '0';
        element.style.transform = 'translateY(20px)';
        element.style.transition = 'all 0.6s ease';
        observer.observe(element);
    });
}

// تهيئة التأثيرات عند تحميل الصفحة
document.addEventListener('DOMContentLoaded', function() {
    fadeInElements();
});

// دالة طباعة التقرير
function printReport() {
    window.print();
}

// دالة تصدير البيانات كـ CSV
function exportToCSV(data, filename) {
    const csv = convertToCSV(data);
    const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
    const link = document.createElement('a');
    const url = URL.createObjectURL(blob);
    link.setAttribute('href', url);
    link.setAttribute('download', filename);
    link.style.visibility = 'hidden';
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
}

// دالة تحويل البيانات إلى CSV
function convertToCSV(data) {
    if (!data || data.length === 0) return '';
    
    const headers = Object.keys(data[0]);
    const csvContent = [
        headers.join(','),
        ...data.map(row => headers.map(header => `"${row[header] || ''}"`).join(','))
    ].join('\n');
    
    return csvContent;
}

// دالة إضافة تأثير الضغط على الأزرار
function addButtonPressEffect() {
    const buttons = document.querySelectorAll('.btn');
    buttons.forEach(function(button) {
        button.addEventListener('mousedown', function() {
            this.style.transform = 'scale(0.95)';
        });
        
        button.addEventListener('mouseup', function() {
            this.style.transform = 'scale(1)';
        });
        
        button.addEventListener('mouseleave', function() {
            this.style.transform = 'scale(1)';
        });
    });
}

// تهيئة تأثيرات الأزرار
document.addEventListener('DOMContentLoaded', function() {
    addButtonPressEffect();
});
