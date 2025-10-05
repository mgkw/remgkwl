#!/usr/bin/env python3
"""
Keep only the main tables: products, product_warehouse_prices, warehouses
Delete all other tables
"""

import psycopg2

# Database connection string
DATABASE_URL = "postgresql://neondb_owner:npg_2lFIs9muKPon@ep-soft-band-adpktoh3-pooler.c-2.us-east-1.aws.neon.tech/mgkw?sslmode=require&channel_binding=require"

def keep_main_tables_only():
    """Keep only the main tables and delete the rest"""
    try:
        conn = psycopg2.connect(DATABASE_URL)
        cursor = conn.cursor()
        
        print("=== الاحتفاظ بالجداول الرئيسية فقط ===")
        
        # Main tables to keep
        main_tables = ['products', 'product_warehouse_prices', 'warehouses']
        
        # Get all tables
        cursor.execute("""
            SELECT table_name 
            FROM information_schema.tables 
            WHERE table_schema = 'public' 
            ORDER BY table_name
        """)
        all_tables = [row[0] for row in cursor.fetchall()]
        
        print(f"الجداول الموجودة: {len(all_tables)}")
        print(f"الجداول الرئيسية المحتفظ بها: {main_tables}")
        
        # Tables to delete
        tables_to_delete = [table for table in all_tables if table not in main_tables]
        print(f"الجداول المراد حذفها: {len(tables_to_delete)}")
        
        # Delete tables
        deleted_count = 0
        for table in tables_to_delete:
            try:
                print(f"حذف جدول {table}...")
                cursor.execute(f"DROP TABLE IF EXISTS {table} CASCADE")
                print(f"✅ تم حذف جدول {table}")
                deleted_count += 1
            except Exception as e:
                print(f"❌ خطأ في حذف جدول {table}: {e}")
        
        conn.commit()
        print(f"\n✅ تم حذف {deleted_count} جدول")
        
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
            print(f"✅ {table[0]}")
        
        # Show data counts
        print(f"\n=== بيانات الجداول الرئيسية ===")
        for table in main_tables:
            try:
                cursor.execute(f"SELECT COUNT(*) FROM {table}")
                count = cursor.fetchone()[0]
                print(f"  {table}: {count:,} صف")
            except Exception as e:
                print(f"  {table}: خطأ في العد - {e}")
        
        conn.close()
        
    except Exception as e:
        print(f"خطأ في حذف الجداول: {e}")

if __name__ == "__main__":
    keep_main_tables_only()
