#!/usr/bin/env python3
"""
Final cleanup of old/unused fields
"""

import psycopg2
from psycopg2.extras import RealDictCursor

# Database connection string
DATABASE_URL = "postgresql://neondb_owner:npg_2lFIs9muKPon@ep-soft-band-adpktoh3-pooler.c-2.us-east-1.aws.neon.tech/mgkw?sslmode=require&channel_binding=require"

def final_cleanup():
    """Remove old/unused fields"""
    try:
        conn = psycopg2.connect(DATABASE_URL)
        cursor = conn.cursor()
        
        print("=== التنظيف النهائي للحقول القديمة ===")
        
        # Check current data before cleanup
        cursor.execute("SELECT COUNT(*) FROM products")
        total_products = cursor.fetchone()[0]
        print(f"إجمالي المنتجات: {total_products}")
        
        # Check if purchase_price and base_purchase_price are identical
        cursor.execute("""
            SELECT COUNT(*) as same_price
            FROM products 
            WHERE purchase_price = base_purchase_price
        """)
        same_price_count = cursor.fetchone()[0]
        
        if same_price_count == total_products:
            print("✅ purchase_price و base_purchase_price متطابقان - يمكن حذف purchase_price")
            
            # Remove purchase_price since it's redundant
            try:
                cursor.execute("ALTER TABLE products DROP COLUMN purchase_price")
                print("✅ تم حذف حقل purchase_price")
            except Exception as e:
                print(f"❌ خطأ في حذف purchase_price: {e}")
        
        # Check quantity field usage
        cursor.execute("SELECT COUNT(*) FROM products WHERE quantity IS NOT NULL AND quantity > 0")
        quantity_used = cursor.fetchone()[0]
        
        if quantity_used == 0:
            print("✅ حقل quantity غير مستخدم - يمكن حذفه")
            try:
                cursor.execute("ALTER TABLE products DROP COLUMN quantity")
                print("✅ تم حذف حقل quantity")
            except Exception as e:
                print(f"❌ خطأ في حذف quantity: {e}")
        else:
            print(f"⚠️  حقل quantity مستخدم في {quantity_used} منتج - سيتم الاحتفاظ به")
        
        # Check min_quantity field usage
        cursor.execute("SELECT COUNT(*) FROM products WHERE min_quantity IS NOT NULL AND min_quantity > 0")
        min_quantity_used = cursor.fetchone()[0]
        
        if min_quantity_used == 0:
            print("✅ حقل min_quantity غير مستخدم - يمكن حذفه")
            try:
                cursor.execute("ALTER TABLE products DROP COLUMN min_quantity")
                print("✅ تم حذف حقل min_quantity")
            except Exception as e:
                print(f"❌ خطأ في حذف min_quantity: {e}")
        else:
            print(f"⚠️  حقل min_quantity مستخدم في {min_quantity_used} منتج - سيتم الاحتفاظ به")
        
        conn.commit()
        print("\n✅ تم التنظيف النهائي")
        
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
        
        # Verify data integrity
        cursor.execute("SELECT COUNT(*) FROM products")
        final_count = cursor.fetchone()[0]
        print(f"\nإجمالي المنتجات بعد التنظيف: {final_count}")
        
        # Check warehouse prices
        cursor.execute("SELECT COUNT(*) FROM product_warehouse_prices")
        warehouse_prices_count = cursor.fetchone()[0]
        print(f"إجمالي أسعار المخازن: {warehouse_prices_count}")
        
        conn.close()
        
    except Exception as e:
        print(f"خطأ في التنظيف النهائي: {e}")

if __name__ == "__main__":
    final_cleanup()
