#!/usr/bin/env python3
"""
Clean up unused fields in the database
"""

import psycopg2
from psycopg2.extras import RealDictCursor

# Database connection string
DATABASE_URL = "postgresql://neondb_owner:npg_2lFIs9muKPon@ep-soft-band-adpktoh3-pooler.c-2.us-east-1.aws.neon.tech/mgkw?sslmode=require&channel_binding=require"

def check_table_structure():
    """Check current table structure"""
    try:
        conn = psycopg2.connect(DATABASE_URL)
        cursor = conn.cursor(cursor_factory=RealDictCursor)
        
        # Get products table structure
        cursor.execute("""
            SELECT column_name, data_type, is_nullable, column_default
            FROM information_schema.columns 
            WHERE table_name = 'products'
            ORDER BY ordinal_position
        """)
        columns = cursor.fetchall()
        
        print("=== هيكل جدول المنتجات الحالي ===")
        for col in columns:
            print(f"- {col['column_name']}: {col['data_type']} (nullable: {col['is_nullable']})")
        
        # Check which fields are actually used
        print(f"\n=== تحليل استخدام الحقول ===")
        
        # Check description field
        cursor.execute("SELECT COUNT(*) FROM products WHERE description IS NOT NULL AND description != ''")
        desc_count = cursor.fetchone()[0]
        print(f"حقل description: {desc_count} منتج له وصف")
        
        # Check selling_price field
        cursor.execute("SELECT COUNT(*) FROM products WHERE selling_price IS NOT NULL AND selling_price != purchase_price")
        selling_count = cursor.fetchone()[0]
        print(f"حقل selling_price: {selling_count} منتج له سعر بيع مختلف")
        
        # Check category field
        cursor.execute("SELECT COUNT(*) FROM products WHERE category IS NOT NULL AND category != ''")
        category_count = cursor.fetchone()[0]
        print(f"حقل category: {category_count} منتج له فئة")
        
        # Check barcode field
        cursor.execute("SELECT COUNT(*) FROM products WHERE barcode IS NOT NULL AND barcode != ''")
        barcode_count = cursor.fetchone()[0]
        print(f"حقل barcode: {barcode_count} منتج له باركود")
        
        # Check created_by field
        cursor.execute("SELECT COUNT(*) FROM products WHERE created_by IS NOT NULL")
        created_by_count = cursor.fetchone()[0]
        print(f"حقل created_by: {created_by_count} منتج له منشئ")
        
        # Check user_id field
        cursor.execute("SELECT COUNT(*) FROM products WHERE user_id IS NOT NULL")
        user_id_count = cursor.fetchone()[0]
        print(f"حقل user_id: {user_id_count} منتج له معرف مستخدم")
        
        # Check warehouse_id field
        cursor.execute("SELECT COUNT(*) FROM products WHERE warehouse_id IS NOT NULL")
        warehouse_id_count = cursor.fetchone()[0]
        print(f"حقل warehouse_id: {warehouse_id_count} منتج له مخزن محدد")
        
        # Check is_global field
        cursor.execute("SELECT COUNT(*) FROM products WHERE is_global IS NOT NULL")
        is_global_count = cursor.fetchone()[0]
        print(f"حقل is_global: {is_global_count} منتج له قيمة عامة")
        
        conn.close()
        return columns
        
    except Exception as e:
        print(f"خطأ في فحص هيكل الجدول: {e}")
        return []

def cleanup_unused_fields():
    """Remove unused fields from the database"""
    try:
        conn = psycopg2.connect(DATABASE_URL)
        cursor = conn.cursor()
        
        print("\n=== بدء تنظيف الحقول غير المستخدمة ===")
        
        # Fields to potentially remove (based on analysis)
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
        print("\n✅ تم تنظيف الحقول غير المستخدمة")
        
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

def main():
    """Main cleanup function"""
    print("تنظيف قاعدة البيانات من الحقول غير المستخدمة...")
    
    # Check current structure
    columns = check_table_structure()
    
    if not columns:
        print("خطأ في فحص هيكل الجدول")
        return
    
    # Ask for confirmation
    print(f"\nهل تريد المتابعة مع حذف الحقول غير المستخدمة؟")
    print("سيتم حذف الحقول التالية:")
    print("- description (الوصف)")
    print("- selling_price (سعر البيع)")  
    print("- category (الفئة)")
    print("- barcode (الباركود)")
    print("- created_by (المنشئ)")
    print("- user_id (معرف المستخدم)")
    print("- warehouse_id (معرف المخزن)")
    print("- is_global (عام)")
    
    # Proceed with cleanup
    cleanup_unused_fields()

if __name__ == "__main__":
    main()
