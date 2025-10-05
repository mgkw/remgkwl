#!/usr/bin/env python3
"""
Clean up database including dependent views
"""

import psycopg2

# Database connection string
DATABASE_URL = "postgresql://neondb_owner:npg_2lFIs9muKPon@ep-soft-band-adpktoh3-pooler.c-2.us-east-1.aws.neon.tech/mgkw?sslmode=require&channel_binding=require"

def cleanup_database_with_views():
    """Remove unused fields and dependent views"""
    try:
        conn = psycopg2.connect(DATABASE_URL)
        cursor = conn.cursor()
        
        print("=== تنظيف قاعدة البيانات مع الـ Views ===")
        
        # First, check for dependent views
        cursor.execute("""
            SELECT viewname 
            FROM pg_views 
            WHERE schemaname = 'public' 
            AND viewname LIKE '%product%'
        """)
        views = cursor.fetchall()
        
        if views:
            print(f"الـ Views الموجودة: {[v[0] for v in views]}")
            
            # Drop dependent views
            for view in views:
                view_name = view[0]
                try:
                    print(f"حذف view {view_name}...")
                    cursor.execute(f"DROP VIEW IF EXISTS {view_name} CASCADE")
                    print(f"✅ تم حذف view {view_name}")
                except Exception as e:
                    print(f"❌ خطأ في حذف view {view_name}: {e}")
        
        # Now remove unused fields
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
        
        print(f"\nحذف الحقول غير المستخدمة...")
        for field in fields_to_remove:
            try:
                print(f"حذف حقل {field}...")
                cursor.execute(f"ALTER TABLE products DROP COLUMN IF EXISTS {field} CASCADE")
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
        
        # Show remaining views
        cursor.execute("""
            SELECT viewname 
            FROM pg_views 
            WHERE schemaname = 'public'
        """)
        remaining_views = cursor.fetchall()
        
        if remaining_views:
            print(f"\nالـ Views المتبقية: {[v[0] for v in remaining_views]}")
        else:
            print(f"\nلا توجد views متبقية")
        
        conn.close()
        
    except Exception as e:
        print(f"خطأ في تنظيف قاعدة البيانات: {e}")

if __name__ == "__main__":
    cleanup_database_with_views()
