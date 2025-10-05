#!/bin/bash
# Enhanced Cloudways Deployment Script

echo "🚀 بدء عملية النشر على Cloudways..."

# التحقق من وجود Git
if ! command -v git &> /dev/null; then
    echo "❌ Git غير مثبت. يرجى تثبيت Git أولاً."
    exit 1
fi

# التحقق من وجود المشروع في Git
if [ ! -d ".git" ]; then
    echo "📦 تهيئة Git repository..."
    git init
    git remote add origin https://github.com/yourusername/mot-direct.git
fi

# إضافة جميع التغييرات
echo "📝 إضافة التغييرات..."
git add .

# طلب رسالة الـ commit
echo "أدخل وصف التحديث (أو اضغط Enter للاستخدام الافتراضي):"
read commit_message

# استخدام رسالة افتراضية إذا لم يتم إدخال شيء
if [ -z "$commit_message" ]; then
    commit_message="Deploy to Cloudways - $(date '+%Y-%m-%d %H:%M:%S')"
fi

# إنشاء commit
echo "💾 إنشاء commit..."
git commit -m "$commit_message"

# رفع التحديثات إلى GitHub
echo "📤 رفع التحديثات إلى GitHub..."
git push origin main

echo "✅ تم رفع التحديث بنجاح إلى GitHub"
echo ""
echo "📋 الخطوات التالية:"
echo "1. اذهب إلى لوحة تحكم Cloudways"
echo "2. انتقل إلى Application Management"
echo "3. انقر على 'Git' tab"
echo "4. انقر 'Pull' لتطبيق التحديث"
echo "5. تأكد من تحديث ملف .env إذا لزم الأمر"
echo ""

# عرض آخر commits
echo "📜 آخر التحديثات:"
git log --oneline -n 5

echo ""
echo "🔧 نصائح إضافية:"
echo "- تأكد من تحديث إعدادات قاعدة البيانات في ملف .env"
echo "- احذف setup_cloudways.php بعد الانتهاء من الإعداد"
echo "- فعّل SSL Certificate في Cloudways"
echo "- راجع سجلات الأخطاء إذا واجهت مشاكل"