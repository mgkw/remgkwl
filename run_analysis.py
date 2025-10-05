#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
سكريبت تشغيل تحليل البيانات المحلية
"""

import sys
import os

def check_requirements():
    """التحقق من المتطلبات"""
    try:
        import pandas
        import psycopg2
        print("✅ جميع المكتبات متوفرة")
        return True
    except ImportError as e:
        print(f"❌ مكتبة مفقودة: {e}")
        print("قم بتشغيل: pip install -r requirements.txt")
        return False

def main():
    """الدالة الرئيسية"""
    print("🐍 تشغيل تحليل البيانات المحلية")
    print("=" * 40)
    
    # التحقق من المتطلبات
    if not check_requirements():
        return
    
    # التحقق من وجود قاعدة البيانات المحلية
    if not os.path.exists('inventory (2).db'):
        print("❌ قاعدة البيانات المحلية غير موجودة: inventory (2).db")
        return
    
    # تشغيل التحليل
    try:
        from analyze_and_migrate import LocalDataAnalyzer
        
        analyzer = LocalDataAnalyzer()
        
        if len(sys.argv) > 1 and sys.argv[1] == '--analyze':
            print("🔍 وضع التحليل فقط...")
            if analyzer.connect_local():
                analyzer.analyze_products()
                analyzer.analyze_users()
                analyzer.analyze_warehouses()
        else:
            print("🚀 وضع التحليل والترحيل الكامل...")
            analyzer.run_full_analysis_and_migration()
            
    except Exception as e:
        print(f"❌ خطأ في التشغيل: {e}")
        import traceback
        traceback.print_exc()

if __name__ == "__main__":
    main()
