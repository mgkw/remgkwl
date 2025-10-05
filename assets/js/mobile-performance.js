/**
 * تحسينات الأداء للأجهزة المحمولة
 * خاص بحل مشاكل الكاش على iPhone و iPad
 */

(function() {
    'use strict';

    // كشف نوع الجهاز
    const deviceInfo = {
        isMobile: /iPhone|iPad|iPod|Android/i.test(navigator.userAgent),
        isIOS: /iPhone|iPad|iPod/i.test(navigator.userAgent),
        isAndroid: /Android/i.test(navigator.userAgent),
        isTouch: 'ontouchstart' in window
    };

    // إعدادات الأداء حسب نوع الجهاز
    const performanceSettings = {
        ios: {
            maxProducts: 1000,
            searchDelay: 300,
            memoryCleanupInterval: 15000,
            maxSearchResults: 20
        },
        android: {
            maxProducts: 1500,
            searchDelay: 200,
            memoryCleanupInterval: 30000,
            maxSearchResults: 30
        },
        desktop: {
            maxProducts: 5000,
            searchDelay: 100,
            memoryCleanupInterval: 60000,
            maxSearchResults: 50
        }
    };

    // تطبيق الإعدادات المناسبة
    function applyPerformanceSettings() {
        let settings;
        
        if (deviceInfo.isIOS) {
            settings = performanceSettings.ios;
            console.log('تطبيق إعدادات iOS للأداء');
        } else if (deviceInfo.isAndroid) {
            settings = performanceSettings.android;
            console.log('تطبيق إعدادات Android للأداء');
        } else {
            settings = performanceSettings.desktop;
            console.log('تطبيق إعدادات Desktop للأداء');
        }

        // تطبيق الإعدادات على النافذة العامة
        window.mobilePerformanceSettings = settings;
        window.mobileDeviceInfo = deviceInfo;
        
        return settings;
    }

    // منع الكاش للأجهزة المحمولة
    function preventCaching() {
        if (!deviceInfo.isMobile) return;

        // حذف جميع أنواع التخزين المؤقت
        if ('caches' in window) {
            caches.keys().then(names => {
                names.forEach(name => {
                    caches.delete(name);
                    console.log('تم حذف كاش:', name);
                });
            });
        }

        // إزالة localStorage و sessionStorage للأجهزة المحمولة
        if (deviceInfo.isIOS) {
            try {
                localStorage.clear();
                sessionStorage.clear();
                console.log('تم مسح التخزين المحلي للـ iOS');
            } catch(e) {
                console.log('لا يمكن مسح التخزين المحلي');
            }
        }

        // منع التحديث التلقائي للصفحة
        window.addEventListener('beforeunload', function(e) {
            if (deviceInfo.isMobile) {
                e.preventDefault();
                e.returnValue = '';
            }
        });
    }

    // تنظيف الذاكرة المتقدم
    function advancedMemoryCleanup() {
        if (!deviceInfo.isMobile) return;

        const settings = window.mobilePerformanceSettings || performanceSettings.ios;

        setInterval(() => {
            try {
                // إزالة العناصر المؤقتة
                const tempElements = document.querySelectorAll('[data-temporary="true"]');
                tempElements.forEach(el => el.remove());

                // إزالة event listeners غير المستخدمة
                const unusedElements = document.querySelectorAll('.product-suggestion:not(.active)');
                if (unusedElements.length > 50) {
                    for (let i = 50; i < unusedElements.length; i++) {
                        unusedElements[i].remove();
                    }
                }

                // تنظيف المتغيرات العامة غير المستخدمة
                if (window.allProducts && window.allProducts.length > settings.maxProducts) {
                    window.allProducts = window.allProducts.slice(0, settings.maxProducts);
                    console.log('تم تقليل عدد المنتجات في الذاكرة');
                }

                // فرض جمع القمامة إذا كان متاحاً
                if (window.gc) {
                    window.gc();
                }

                console.log('تم تنظيف الذاكرة - وقت:', new Date().toLocaleTimeString());

            } catch (error) {
                console.error('خطأ في تنظيف الذاكرة:', error);
            }
        }, settings.memoryCleanupInterval);
    }

    // تحسين أداء البحث للأجهزة المحمولة
    function optimizeSearchPerformance() {
        if (!deviceInfo.isMobile) return;

        // إضافة debounce للبحث
        window.debouncedSearch = function(func, delay) {
            let timeout;
            return function(...args) {
                clearTimeout(timeout);
                timeout = setTimeout(() => func.apply(this, args), delay);
            };
        };

        // تحسين scroll للنتائج الطويلة
        window.optimizeScrolling = function(container) {
            if (!container) return;

            let ticking = false;
            container.addEventListener('scroll', function() {
                if (!ticking) {
                    requestAnimationFrame(() => {
                        // تحسين العرض أثناء التمرير
                        ticking = false;
                    });
                    ticking = true;
                }
            });
        };
    }

    // مراقبة استخدام الذاكرة
    function monitorMemoryUsage() {
        if (!deviceInfo.isMobile || !window.performance || !window.performance.memory) return;

        setInterval(() => {
            const memory = window.performance.memory;
            const usedMB = (memory.usedJSHeapSize / 1024 / 1024).toFixed(2);
            const totalMB = (memory.totalJSHeapSize / 1024 / 1024).toFixed(2);
            
            console.log(`استخدام الذاكرة: ${usedMB}MB / ${totalMB}MB`);

            // تحذير إذا تجاوز استخدام الذاكرة 100MB
            if (memory.usedJSHeapSize > 100 * 1024 * 1024) {
                console.warn('استخدام ذاكرة عالي - تنظيف فوري');
                
                // تنظيف فوري
                if (window.allProducts && window.allProducts.length > 500) {
                    window.allProducts = window.allProducts.slice(0, 500);
                }
                
                if (window.gc) window.gc();
            }
        }, 10000); // كل 10 ثوان
    }

    // تهيئة جميع التحسينات
    function initializeMobileOptimizations() {
        console.log('بدء تحسينات الأجهزة المحمولة...');
        
        applyPerformanceSettings();
        preventCaching();
        optimizeSearchPerformance();
        
        if (deviceInfo.isMobile) {
            advancedMemoryCleanup();
            monitorMemoryUsage();
        }

        // إشارة أن التحسينات جاهزة
        window.mobileOptimizationsReady = true;
        console.log('تحسينات الأجهزة المحمولة جاهزة');
    }

    // تشغيل التحسينات عند تحميل الصفحة
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initializeMobileOptimizations);
    } else {
        initializeMobileOptimizations();
    }

    // تصدير الدوال للاستخدام العام
    window.MobilePerformance = {
        deviceInfo,
        settings: window.mobilePerformanceSettings,
        preventCaching,
        cleanup: advancedMemoryCleanup,
        monitor: monitorMemoryUsage
    };

})();