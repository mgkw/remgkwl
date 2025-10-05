/* تحسينات الجداول للأجهزة المحمولة */

// دالة لتطبيق التحسينات على جميع الجداول
function initMobileTables() {
    const tables = document.querySelectorAll('table.table');
    
    tables.forEach(table => {
        // تجاهل الجداول التي تم تطبيق التحسينات عليها بالفعل
        if (table.closest('.table-mobile-wrapper')) {
            return;
        }
        
        // إنشاء wrapper للجدول
        const wrapper = document.createElement('div');
        wrapper.className = 'table-mobile-wrapper';
        
        // نقل الجدول داخل الـ wrapper
        table.parentNode.insertBefore(wrapper, table);
        wrapper.appendChild(table);
        
        // إضافة معالج للتمرير
        addScrollIndicator(wrapper);
        
        // إنشاء عرض الكروت للأجهزة الصغيرة
        createMobileCardView(table);
    });
}

// دالة لإضافة مؤشر التمرير
function addScrollIndicator(wrapper) {
    let scrollIndicatorTimeout;
    
    wrapper.addEventListener('scroll', function() {
        // إظهار مؤشر التمرير عند التحريك
        wrapper.style.setProperty('--scroll-indicator-opacity', '1');
        
        // إخفاء المؤشر بعد التوقف عن التحريك
        clearTimeout(scrollIndicatorTimeout);
        scrollIndicatorTimeout = setTimeout(() => {
            wrapper.style.setProperty('--scroll-indicator-opacity', '0');
        }, 1500);
    });
    
    // إضافة لمسة لطيفة للتمرير التلقائي
    let isScrolling = false;
    
    wrapper.addEventListener('touchstart', function() {
        isScrolling = true;
    });
    
    wrapper.addEventListener('touchend', function() {
        isScrolling = false;
        
        // تمرير تلقائي لطيف للعمود المناسب
        setTimeout(() => {
            if (!isScrolling) {
                smoothScrollToNearestColumn(wrapper);
            }
        }, 100);
    });
}

// دالة للتمرير السلس للعمود الأقرب
function smoothScrollToNearestColumn(wrapper) {
    const scrollLeft = wrapper.scrollLeft;
    const columnWidth = 150; // متوسط عرض العمود
    const nearestColumn = Math.round(scrollLeft / columnWidth) * columnWidth;
    
    wrapper.scrollTo({
        left: nearestColumn,
        behavior: 'smooth'
    });
}

// دالة لإنشاء عرض الكروت للأجهزة الصغيرة
function createMobileCardView(table) {
    const cardContainer = document.createElement('div');
    cardContainer.className = 'mobile-card-view';
    
    const headers = Array.from(table.querySelectorAll('thead th')).map(th => th.textContent.trim());
    const rows = table.querySelectorAll('tbody tr');
    
    rows.forEach(row => {
        const cells = row.querySelectorAll('td');
        if (cells.length === 0) return;
        
        const card = document.createElement('div');
        card.className = 'mobile-card';
        
        // رأس الكارد
        const cardHeader = document.createElement('div');
        cardHeader.className = 'mobile-card-header';
        cardHeader.innerHTML = `
            <span>${cells[0]?.textContent?.trim() || 'عنصر'}</span>
            <small class="text-muted">#${Array.from(rows).indexOf(row) + 1}</small>
        `;
        card.appendChild(cardHeader);
        
        // محتوى الكارد
        const cardBody = document.createElement('div');
        cardBody.className = 'mobile-card-body';
        
        cells.forEach((cell, index) => {
            if (index === 0) return; // تجاهل العمود الأول لأنه في الرأس
            
            const header = headers[index] || `حقل ${index}`;
            const value = cell.textContent.trim() || '-';
            
            // تجاهل الأعمدة الفارغة أو أعمدة الإجراءات
            if (cell.querySelector('.btn') || cell.querySelector('button')) {
                // نسخ أزرار الإجراءات
                const actionsDiv = document.createElement('div');
                actionsDiv.className = 'mobile-card-actions';
                actionsDiv.innerHTML = cell.innerHTML;
                card.appendChild(actionsDiv);
                return;
            }
            
            if (value && value !== '-') {
                const fieldDiv = document.createElement('div');
                fieldDiv.className = 'row mb-1';
                fieldDiv.innerHTML = `
                    <div class="col-5">
                        <small class="text-muted">${header}:</small>
                    </div>
                    <div class="col-7">
                        <span class="fw-medium">${value}</span>
                    </div>
                `;
                cardBody.appendChild(fieldDiv);
            }
        });
        
        card.appendChild(cardBody);
        cardContainer.appendChild(card);
    });
    
    // إدراج الكروت بعد الجدول
    table.closest('.table-mobile-wrapper').parentNode.insertBefore(cardContainer, table.closest('.table-mobile-wrapper').nextSibling);
}

// دالة لتحديث عرض الكروت عند تغيير البيانات
function updateMobileCardView(table) {
    const cardContainer = table.closest('.table-mobile-wrapper').parentNode.querySelector('.mobile-card-view');
    if (cardContainer) {
        cardContainer.remove();
        createMobileCardView(table);
    }
}

// دالة لإضافة تأثيرات التحميل
function showTableLoading(table) {
    const wrapper = table.closest('.table-mobile-wrapper');
    if (wrapper) {
        wrapper.classList.add('table-loading');
    }
}

function hideTableLoading(table) {
    const wrapper = table.closest('.table-mobile-wrapper');
    if (wrapper) {
        wrapper.classList.remove('table-loading');
    }
}

// تطبيق التحسينات عند تحميل الصفحة
document.addEventListener('DOMContentLoaded', function() {
    initMobileTables();
    
    // مراقبة إضافة جداول جديدة ديناميكياً
    const observer = new MutationObserver(function(mutations) {
        mutations.forEach(function(mutation) {
            mutation.addedNodes.forEach(function(node) {
                if (node.nodeType === 1) { // Element node
                    if (node.tagName === 'TABLE' && node.classList.contains('table')) {
                        initMobileTables();
                    } else if (node.querySelector && node.querySelector('table.table')) {
                        initMobileTables();
                    }
                }
            });
        });
    });
    
    observer.observe(document.body, {
        childList: true,
        subtree: true
    });
});

// دالة مساعدة لتطبيق التحسينات على جدول محدد
function enhanceTable(tableSelector) {
    const table = document.querySelector(tableSelector);
    if (table && !table.closest('.table-mobile-wrapper')) {
        initMobileTables();
    }
}

// دالة لإعادة تطبيق التحسينات بعد تحديث AJAX
function refreshMobileTables() {
    // إزالة التحسينات القديمة
    document.querySelectorAll('.mobile-card-view').forEach(el => el.remove());
    
    // إعادة تطبيق التحسينات
    initMobileTables();
}

// إتاحة الدوال عالمياً
window.enhanceTable = enhanceTable;
window.refreshMobileTables = refreshMobileTables;
window.showTableLoading = showTableLoading;
window.hideTableLoading = hideTableLoading;
window.updateMobileCardView = updateMobileCardView;