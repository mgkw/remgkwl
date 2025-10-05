#!/usr/bin/env python3
"""
Simple database cleanup script
"""

import psycopg2

# Database connection string
DATABASE_URL = "postgresql://neondb_owner:npg_2lFIs9muKPon@ep-soft-band-adpktoh3-pooler.c-2.us-east-1.aws.neon.tech/mgkw?sslmode=require&channel_binding=require"

def cleanup_database():
    """Remove unused fields from products table"""
    try:
        conn = psycopg2.connect(DATABASE_URL)
        cursor = conn.cursor()
        
        print("=== تنظيف قاعدة البيانات ===")
        
        # Fields to remove (unused fields)
        fields_to_remove = [
            'description',
            'selling_price', 
            'category',
            'barcode',
            'created_by',
            'user_id',
            'warehouse_id',
            'is_global'
        ]
        
        for field in fields_to_remove:
            try:
                print(f"حذف حقل {field}...")
                cursor.execute(f"ALTER TABLE products DROP COLUMN IF EXISTS {field}")
                print(f"✅ تم حذف حقل {field}")
            except Exception as e:
                print(f"❌ خطأ في حذف حقل {field}: {e}")
        
        conn.commit()
        print("\n✅ تم تنظيف قاعدة البيانات بنجاح")
        
        # Show final structure
        print(f"\n=== الهيكل النهائي ===")
        cursor.execute("""
            SELECT column_name, data_type, is_nullable
            FROM information_schema.columns 
            WHERE table_name = 'products'
            ORDER BY ordinal_position
        """)
        final_columns = cursor.fetchall()
        
        for col in final_columns:
            print(f"- {col[0]}: {col[1]} (nullable: {col[2]})")
        
        conn.close()
        
    except Exception as e:
        print(f"خطأ في تنظيف قاعدة البيانات: {e}")

if __name__ == "__main__":
    cleanup_database()
