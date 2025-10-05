#!/usr/bin/env python3
"""
Check remaining fields in the database
"""

import psycopg2
from psycopg2.extras import RealDictCursor

# Database connection string
DATABASE_URL = "postgresql://neondb_owner:npg_2lFIs9muKPon@ep-soft-band-adpktoh3-pooler.c-2.us-east-1.aws.neon.tech/mgkw?sslmode=require&channel_binding=require"

def check_remaining_fields():
    """Check what fields are still in the database"""
    try:
        conn = psycopg2.connect(DATABASE_URL)
        cursor = conn.cursor(cursor_factory=RealDictCursor)
        
        print("=== فحص الحقول المتبقية ===")
        
        # Get current table structure
        cursor.execute("""
            SELECT column_name, data_type, is_nullable, column_default
            FROM information_schema.columns 
            WHERE table_name = 'products'
            ORDER BY ordinal_position
        """)
        columns = cursor.fetchall()
        
        print("الحقول الموجودة حالياً:")
        for col in columns:
            print(f"- {col['column_name']}: {col['data_type']} (nullable: {col['is_nullable']})")
        
        # Analyze which fields might be old/unused
        print(f"\n=== تحليل الحقول ===")
        
        # Check if purchase_price and base_purchase_price are the same
        cursor.execute("""
            SELECT COUNT(*) as total,
                   COUNT(CASE WHEN purchase_price = base_purchase_price THEN 1 END) as same_price,
                   COUNT(CASE WHEN purchase_price != base_purchase_price THEN 1 END) as different_price
            FROM products
        """)
        price_analysis = cursor.fetchone()
        
        print(f"تحليل الأسعار:")
        print(f"- إجمالي المنتجات: {price_analysis['total']}")
        print(f"- منتجات بنفس السعر (purchase_price = base_purchase_price): {price_analysis['same_price']}")
        print(f"- منتجات بأسعار مختلفة: {price_analysis['different_price']}")
        
        # Check quantity and min_quantity usage
        cursor.execute("SELECT COUNT(*) FROM products WHERE quantity IS NOT NULL AND quantity > 0")
        quantity_used = cursor.fetchone()[0]
        
        cursor.execute("SELECT COUNT(*) FROM products WHERE min_quantity IS NOT NULL AND min_quantity > 0")
        min_quantity_used = cursor.fetchone()[0]
        
        print(f"\nتحليل الكميات:")
        print(f"- منتجات لها كمية: {quantity_used}")
        print(f"- منتجات لها حد أدنى للكمية: {min_quantity_used}")
        
        # Check timestamps
        cursor.execute("SELECT COUNT(*) FROM products WHERE created_at IS NOT NULL")
        created_at_used = cursor.fetchone()[0]
        
        cursor.execute("SELECT COUNT(*) FROM products WHERE updated_at IS NOT NULL")
        updated_at_used = cursor.fetchone()[0]
        
        print(f"\nتحليل الطوابع الزمنية:")
        print(f"- منتجات لها تاريخ إنشاء: {created_at_used}")
        print(f"- منتجات لها تاريخ تحديث: {updated_at_used}")
        
        # Suggest which fields might be redundant
        print(f"\n=== التوصيات ===")
        
        if price_analysis['same_price'] == price_analysis['total']:
            print("⚠️  purchase_price و base_purchase_price متطابقان - يمكن حذف أحدهما")
        
        if quantity_used == 0:
            print("⚠️  حقل quantity غير مستخدم - يمكن حذفه")
            
        if min_quantity_used == 0:
            print("⚠️  حقل min_quantity غير مستخدم - يمكن حذفه")
        
        conn.close()
        
    except Exception as e:
        print(f"خطأ في فحص الحقول: {e}")

if __name__ == "__main__":
    check_remaining_fields()
