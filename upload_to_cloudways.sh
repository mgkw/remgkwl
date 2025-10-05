#!/bin/bash
# Upload to Cloudways Script
# سكريبت رفع الملفات إلى Cloudways

echo "🚀 بدء رفع الملفات إلى Cloudways..."

# بيانات الاتصال
HOST="170.64.203.124"
USER="master_ewsywnmpqe"
PASS="NCtNq6JQQ3yr"
REMOTE_DIR="/home/master/applications/kjrtpzkbdn/public_html/"

# رفع ملف .htaccess الجديد
echo "📤 رفع ملف .htaccess الجديد..."
scp .htaccess $USER@$HOST:$REMOTE_DIR

# رفع ملف fix_htaccess.php
echo "📤 رفع ملف fix_htaccess.php..."
scp fix_htaccess.php $USER@$HOST:$REMOTE_DIR

# رفع ملف htaccess_new.txt
echo "📤 رفع ملف htaccess_new.txt..."
scp htaccess_new.txt $USER@$HOST:$REMOTE_DIR

echo "✅ تم رفع الملفات بنجاح!"
echo ""
echo "📋 الخطوات التالية:"
echo "1. اذهب إلى: https://phpstack-1530468-5899760.cloudwaysapps.com/fix_htaccess.php"
echo "2. انقر 'إصلاح ملف .htaccess الآن'"
echo "3. احذف ملف fix_htaccess.php بعد الانتهاء"
echo ""
echo "أو استخدم SFTP لرفع الملفات يدوياً"
