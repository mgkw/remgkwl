#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
تحليل البيانات المحلية لفهم هيكل المنتجات والمخازن
"""

import sqlite3
import pandas as pd
import json
from collections import defaultdict

def analyze_local_database():
    """تحليل قاعدة البيانات المحلية"""
    
    # الاتصال بقاعدة البيانات المحلية
    conn = sqlite3.connect('inventory (2).db')
    
    print("🔍 تحليل قاعدة البيانات المحلية...")
    print("=" * 50)
    
    # 1. تحليل جدول المنتجات
    print("\n📦 تحليل جدول المنتجات:")
    print("-" * 30)
    
    # جلب معلومات الجدول
    cursor = conn.execute("PRAGMA table_info(product)")
    columns_info = cursor.fetchall()
    
    print("حقول جدول المنتجات:")
    for col in columns_info:
        print(f"  - {col[1]} ({col[2]}) - Nullable: {not col[3]}")
    
    # جلب عينة من البيانات
    df_products = pd.read_sql_query("SELECT * FROM product LIMIT 10", conn)
    print(f"\nعينة من المنتجات (10 منتجات):")
    print(df_products.to_string())
    
    # إحصائيات المنتجات
    stats_query = """
    SELECT 
        COUNT(*) as total_products,
        COUNT(DISTINCT created_by) as unique_users,
        COUNT(CASE WHEN custom_price IS NOT NULL AND custom_price != '' THEN 1 END) as with_custom_price,
        AVG(purchase_price) as avg_purchase_price,
        AVG(selling_price) as avg_selling_price,
        MIN(purchase_price) as min_purchase_price,
        MAX(purchase_price) as max_purchase_price
    FROM product
    """
    
    stats = conn.execute(stats_query).fetchone()
    print(f"\n📊 إحصائيات المنتجات:")
    print(f"  - إجمالي المنتجات: {stats[0]}")
    print(f"  - عدد المستخدمين: {stats[1]}")
    print(f"  - منتجات بأسعار مخصصة: {stats[2]}")
    print(f"  - متوسط سعر الشراء: {stats[3]:.2f}")
    print(f"  - متوسط سعر البيع: {stats[4]:.2f}")
    print(f"  - أقل سعر شراء: {stats[5]}")
    print(f"  - أعلى سعر شراء: {stats[6]}")
    
    # 2. تحليل توزيع المنتجات حسب المستخدمين
    print("\n👥 توزيع المنتجات حسب المستخدمين:")
    print("-" * 40)
    
    user_products_query = """
    SELECT 
        created_by,
        COUNT(*) as product_count,
        AVG(purchase_price) as avg_purchase,
        AVG(selling_price) as avg_selling,
        MIN(purchase_price) as min_price,
        MAX(purchase_price) as max_price
    FROM product 
    GROUP BY created_by 
    ORDER BY product_count DESC
    """
    
    user_stats = pd.read_sql_query(user_products_query, conn)
    print(user_stats.to_string(index=False))
    
    # 3. تحليل جدول المستخدمين
    print("\n👤 تحليل جدول المستخدمين:")
    print("-" * 30)
    
    try:
        df_users = pd.read_sql_query("SELECT * FROM user LIMIT 10", conn)
        print("عينة من المستخدمين:")
        print(df_users.to_string())
        
        user_count = conn.execute("SELECT COUNT(*) FROM user").fetchone()[0]
        print(f"\nإجمالي المستخدمين: {user_count}")
        
    except Exception as e:
        print(f"خطأ في قراءة جدول المستخدمين: {e}")
    
    # 4. تحليل جدول المخازن
    print("\n🏪 تحليل جدول المخازن:")
    print("-" * 30)
    
    try:
        df_warehouses = pd.read_sql_query("SELECT * FROM warehouse", conn)
        print("المخازن:")
        print(df_warehouses.to_string())
        
        # تحليل المنتجات حسب المخزن
        warehouse_products_query = """
        SELECT 
            w.name as warehouse_name,
            COUNT(p.id) as product_count,
            AVG(p.purchase_price) as avg_purchase,
            AVG(p.selling_price) as avg_selling
        FROM warehouse w
        LEFT JOIN product p ON w.id = p.warehouse_id
        GROUP BY w.id, w.name
        ORDER BY product_count DESC
        """
        
        warehouse_stats = pd.read_sql_query(warehouse_products_query, conn)
        print("\nالمنتجات حسب المخزن:")
        print(warehouse_stats.to_string(index=False))
        
    except Exception as e:
        print(f"خطأ في قراءة جدول المخازن: {e}")
    
    # 5. تحليل العلاقات
    print("\n🔗 تحليل العلاقات:")
    print("-" * 25)
    
    # المنتجات مع معلومات المستخدم والمخزن
    detailed_query = """
    SELECT 
        p.name,
        p.purchase_price,
        p.selling_price,
        p.created_by,
        p.warehouse_id,
        u.username as user_name,
        w.name as warehouse_name
    FROM product p
    LEFT JOIN user u ON p.created_by = u.id
    LEFT JOIN warehouse w ON p.warehouse_id = w.id
    LIMIT 10
    """
    
    try:
        detailed_df = pd.read_sql_query(detailed_query, conn)
        print("المنتجات مع تفاصيل المستخدم والمخزن:")
        print(detailed_df.to_string())
    except Exception as e:
        print(f"خطأ في تحليل العلاقات: {e}")
    
    # 6. إنشاء تقرير JSON للتحليل
    print("\n📄 إنشاء تقرير التحليل...")
    
    analysis_report = {
        "database_info": {
            "total_products": stats[0],
            "unique_users": stats[1],
            "products_with_custom_price": stats[2],
            "avg_purchase_price": float(stats[3]) if stats[3] else 0,
            "avg_selling_price": float(stats[4]) if stats[4] else 0
        },
        "user_distribution": user_stats.to_dict('records'),
        "columns_info": [{"name": col[1], "type": col[2], "nullable": not col[3]} for col in columns_info]
    }
    
    # حفظ التقرير
    with open('local_data_analysis.json', 'w', encoding='utf-8') as f:
        json.dump(analysis_report, f, ensure_ascii=False, indent=2)
    
    print("✅ تم حفظ تقرير التحليل في: local_data_analysis.json")
    
    # 7. توصيات للتطبيق
    print("\n💡 توصيات للتطبيق:")
    print("-" * 25)
    
    print("1. هيكل المنتجات:")
    print("   - كل منتج له مستخدم مالك (created_by)")
    print("   - كل منتج له مخزن (warehouse_id)")
    print("   - أسعار ثابتة (purchase_price, selling_price)")
    print("   - لا توجد أسعار مخصصة حالياً")
    
    print("\n2. التطبيق المقترح:")
    print("   - إنشاء مخازن للمستخدمين")
    print("   - ربط المنتجات بالمخازن")
    print("   - السماح بأسعار مخصصة مستقبلاً")
    print("   - إدارة المخزون لكل مخزن")
    
    conn.close()
    return analysis_report

def generate_migration_strategy():
    """إنشاء استراتيجية الترحيل"""
    
    strategy = {
        "migration_steps": [
            "1. إنشاء مخازن للمستخدمين",
            "2. ترحيل المنتجات مع ربطها بالمخازن",
            "3. إنشاء نظام إدارة المخزون",
            "4. إضافة نظام الأسعار المخصصة"
        ],
        "database_structure": {
            "warehouses": {
                "id": "SERIAL PRIMARY KEY",
                "name": "VARCHAR(200) NOT NULL",
                "user_id": "INTEGER REFERENCES users(id)",
                "location": "VARCHAR(200)",
                "created_at": "TIMESTAMP DEFAULT CURRENT_TIMESTAMP"
            },
            "products": {
                "id": "SERIAL PRIMARY KEY",
                "name": "VARCHAR(200) NOT NULL",
                "description": "TEXT",
                "purchase_price": "DECIMAL(10,2) NOT NULL",
                "selling_price": "DECIMAL(10,2) NOT NULL",
                "quantity": "INTEGER DEFAULT 0",
                "min_quantity": "INTEGER DEFAULT 0",
                "warehouse_id": "INTEGER REFERENCES warehouses(id)",
                "user_id": "INTEGER REFERENCES users(id)",
                "is_global": "BOOLEAN DEFAULT false",
                "created_at": "TIMESTAMP DEFAULT CURRENT_TIMESTAMP"
            }
        }
    }
    
    with open('migration_strategy.json', 'w', encoding='utf-8') as f:
        json.dump(strategy, f, ensure_ascii=False, indent=2)
    
    print("✅ تم إنشاء استراتيجية الترحيل في: migration_strategy.json")
    return strategy

if __name__ == "__main__":
    print("🚀 بدء تحليل البيانات المحلية...")
    
    try:
        # تحليل البيانات
        analysis = analyze_local_database()
        
        # إنشاء استراتيجية الترحيل
        strategy = generate_migration_strategy()
        
        print("\n🎉 تم الانتهاء من التحليل بنجاح!")
        print("📁 الملفات المُنشأة:")
        print("   - local_data_analysis.json")
        print("   - migration_strategy.json")
        
    except Exception as e:
        print(f"❌ خطأ في التحليل: {e}")
        import traceback
        traceback.print_exc()
