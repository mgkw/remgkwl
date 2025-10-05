#!/bin/bash
# SFTP Upload Script
# سكريبت رفع الملفات عبر SFTP

echo "🚀 بدء رفع الملفات عبر SFTP..."

# إنشاء ملف أوامر SFTP
cat > sftp_commands.txt << 'EOF'
cd /home/master/applications/kjrtpzkbdn/public_html/
put fix_htaccess.php
put htaccess_new.txt
put .htaccess
quit
EOF

echo "📤 رفع الملفات..."
sftp -b sftp_commands.txt master_ewsywnmpqe@170.64.203.124

echo "✅ تم رفع الملفات!"
echo ""
echo "📋 الخطوات التالية:"
echo "1. اذهب إلى: https://phpstack-1530468-5899760.cloudwaysapps.com/fix_htaccess.php"
echo "2. انقر 'إصلاح ملف .htaccess الآن'"
echo "3. احذف ملف fix_htaccess.php بعد الانتهاء"

# تنظيف الملفات المؤقتة
rm sftp_commands.txt
