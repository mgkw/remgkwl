#!/usr/bin/env python3
"""
Update products data with missing fields
"""

import psycopg2
from psycopg2.extras import RealDictCursor

# Database connection string
DATABASE_URL = "postgresql://neondb_owner:npg_2lFIs9muKPon@ep-soft-band-adpktoh3-pooler.c-2.us-east-1.aws.neon.tech/mgkw?sslmode=require&channel_binding=require"

def update_products_data():
    """Update products with missing field values"""
    try:
        conn = psycopg2.connect(DATABASE_URL)
        cursor = conn.cursor()
        
        print("=== تحديث بيانات المنتجات ===")
        
        # Update products with default values
        print("تحديث المنتجات بالقيم الافتراضية...")
        
        # Set created_by to admin (user ID 1)
        cursor.execute("""
            UPDATE products 
            SET created_by = 1, 
                updated_by = 1,
                status = 'active',
                is_active = true
            WHERE created_by IS NULL
        """)
        updated_count = cursor.rowcount
        print(f"✅ تم تحديث {updated_count} منتج")
        
        # Verify the update
        cursor.execute("SELECT COUNT(*) FROM products WHERE created_by IS NOT NULL")
        products_with_creator = cursor.fetchone()[0]
        
        cursor.execute("SELECT COUNT(*) FROM products WHERE status = 'active'")
        active_products = cursor.fetchone()[0]
        
        cursor.execute("SELECT COUNT(*) FROM products WHERE is_active = true")
        active_products_bool = cursor.fetchone()[0]
        
        print(f"\nالنتائج:")
        print(f"  - المنتجات مع منشئ: {products_with_creator}")
        print(f"  - المنتجات النشطة (status): {active_products}")
        print(f"  - المنتجات النشطة (is_active): {active_products_bool}")
        
        # Show sample data
        print(f"\nعينة من البيانات:")
        cursor.execute("""
            SELECT p.id, p.name, p.base_purchase_price, p.status, p.is_active,
                   u.username as created_by_user
            FROM products p
            LEFT JOIN users u ON p.created_by = u.id
            ORDER BY p.id
            LIMIT 5
        """)
        sample_products = cursor.fetchall()
        
        for product in sample_products:
            print(f"  {product[0]}: {product[1]} - {product[2]} - {product[3]} - {product[4]} - {product[5]}")
        
        conn.commit()
        print("\n✅ تم تحديث بيانات المنتجات بنجاح")
        
        conn.close()
        
    except Exception as e:
        print(f"خطأ في تحديث بيانات المنتجات: {e}")

if __name__ == "__main__":
    update_products_data()
