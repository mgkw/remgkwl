#!/usr/bin/env python3
"""
Check products table structure and fix any issues
"""

import psycopg2
from psycopg2.extras import RealDictCursor

# Database connection string
DATABASE_URL = "postgresql://neondb_owner:npg_2lFIs9muKPon@ep-soft-band-adpktoh3-pooler.c-2.us-east-1.aws.neon.tech/mgkw?sslmode=require&channel_binding=require"

def check_products_structure():
    """Check products table structure"""
    try:
        conn = psycopg2.connect(DATABASE_URL)
        cursor = conn.cursor(cursor_factory=RealDictCursor)
        
        print("=== فحص هيكل جدول المنتجات ===")
        
        # Get products table structure
        cursor.execute("""
            SELECT column_name, data_type, is_nullable, column_default
            FROM information_schema.columns 
            WHERE table_name = 'products'
            ORDER BY ordinal_position
        """)
        columns = cursor.fetchall()
        
        print("حقول جدول المنتجات:")
        for col in columns:
            print(f"  - {col['column_name']}: {col['data_type']} (nullable: {col['is_nullable']})")
        
        # Check if created_by column exists
        column_names = [col['column_name'] for col in columns]
        
        if 'created_by' in column_names:
            print("\n✅ حقل created_by موجود")
        else:
            print("\n❌ حقل created_by غير موجود")
            print("إضافة حقل created_by...")
            
            try:
                cursor.execute("ALTER TABLE products ADD COLUMN created_by INTEGER REFERENCES users(id)")
                print("✅ تم إضافة حقل created_by")
            except Exception as e:
                print(f"❌ خطأ في إضافة حقل created_by: {e}")
        
        # Check other common fields that might be missing
        missing_fields = []
        common_fields = ['updated_by', 'status', 'is_active']
        
        for field in common_fields:
            if field not in column_names:
                missing_fields.append(field)
        
        if missing_fields:
            print(f"\nالحقول المفقودة: {missing_fields}")
            
            # Add missing fields
            for field in missing_fields:
                try:
                    if field == 'updated_by':
                        cursor.execute("ALTER TABLE products ADD COLUMN updated_by INTEGER REFERENCES users(id)")
                    elif field == 'status':
                        cursor.execute("ALTER TABLE products ADD COLUMN status VARCHAR(20) DEFAULT 'active'")
                    elif field == 'is_active':
                        cursor.execute("ALTER TABLE products ADD COLUMN is_active BOOLEAN DEFAULT true")
                    
                    print(f"✅ تم إضافة حقل {field}")
                except Exception as e:
                    print(f"❌ خطأ في إضافة حقل {field}: {e}")
        
        conn.commit()
        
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
            print(f"  - {col['column_name']}: {col['data_type']} (nullable: {col['is_nullable']})")
        
        conn.close()
        
    except Exception as e:
        print(f"خطأ في فحص هيكل الجدول: {e}")

if __name__ == "__main__":
    check_products_structure()
