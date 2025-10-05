#!/usr/bin/env python3
"""
Delete unused tables from the database
"""

import psycopg2

# Database connection string
DATABASE_URL = "postgresql://neondb_owner:npg_2lFIs9muKPon@ep-soft-band-adpktoh3-pooler.c-2.us-east-1.aws.neon.tech/mgkw?sslmode=require&channel_binding=require"

def delete_unused_tables():
    """Delete the specified unused tables"""
    try:
        conn = psycopg2.connect(DATABASE_URL)
        cursor = conn.cursor()
        
        print("=== حذف الجداول غير المستخدمة ===")
        
        # Tables to delete
        tables_to_delete = [
            'area',           # المناطق
            'city',           # المدن
            'audit_log',      # سجل التدقيق
            'custom_prices',  # الأسعار المخصصة
            'kshofat',        # الخصومات
            'kshofat_expenses', # مصاريف الخصومات
            'document_sequences' # تسلسل المستندات
        ]
        
        # Check which tables exist first
        print("فحص الجداول الموجودة...")
        cursor.execute("""
            SELECT table_name 
            FROM information_schema.tables 
            WHERE table_schema = 'public' 
            AND table_name IN %s
        """, (tuple(tables_to_delete),))
        
        existing_tables = [row[0] for row in cursor.fetchall()]
        print(f"الجداول الموجودة: {existing_tables}")
        
        # Delete tables
        for table in tables_to_delete:
            if table in existing_tables:
                try:
                    print(f"حذف جدول {table}...")
                    cursor.execute(f"DROP TABLE IF EXISTS {table} CASCADE")
                    print(f"✅ تم حذف جدول {table}")
                except Exception as e:
                    print(f"❌ خطأ في حذف جدول {table}: {e}")
            else:
                print(f"⚠️  جدول {table} غير موجود")
        
        conn.commit()
        print("\n✅ تم حذف الجداول المطلوبة")
        
        # Show remaining tables
        print(f"\n=== الجداول المتبقية ===")
        cursor.execute("""
            SELECT table_name 
            FROM information_schema.tables 
            WHERE table_schema = 'public' 
            ORDER BY table_name
        """)
        remaining_tables = cursor.fetchall()
        
        for table in remaining_tables:
            print(f"- {table[0]}")
        
        conn.close()
        
    except Exception as e:
        print(f"خطأ في حذف الجداول: {e}")

if __name__ == "__main__":
    delete_unused_tables()
