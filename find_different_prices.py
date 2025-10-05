#!/usr/bin/env python3
"""
Find products with different prices across warehouses
"""

import psycopg2
from psycopg2.extras import RealDictCursor

# Database connection string
DATABASE_URL = "postgresql://neondb_owner:npg_2lFIs9muKPon@ep-soft-band-adpktoh3-pooler.c-2.us-east-1.aws.neon.tech/mgkw?sslmode=require&channel_binding=require"

def find_different_prices():
    """Find products with different warehouse prices"""
    try:
        conn = psycopg2.connect(DATABASE_URL)
        cursor = conn.cursor(cursor_factory=RealDictCursor)
        
        # Find products with different warehouse prices
        cursor.execute("""
            SELECT 
                p.name,
                p.base_purchase_price,
                pwp.warehouse_id,
                pwp.specific_purchase_price
            FROM products p
            JOIN product_warehouse_prices pwp ON p.id = pwp.product_id
            WHERE p.id IN (
                SELECT product_id 
                FROM product_warehouse_prices 
                GROUP BY product_id 
                HAVING COUNT(DISTINCT specific_purchase_price) > 1
            )
            ORDER BY p.name, pwp.warehouse_id
        """)
        
        results = cursor.fetchall()
        
        if not results:
            print("لا توجد منتجات بأسعار مختلفة في المخازن")
            return
        
        print("=== منتجات بأسعار مختلفة في المخازن ===\n")
        
        current_product = None
        for row in results:
            if current_product != row['name']:
                if current_product is not None:
                    print()  # Empty line between products
                
                current_product = row['name']
                print(f"📦 {row['name']}")
                print(f"   السعر الأساسي: {row['base_purchase_price']:,.0f}")
                print("   أسعار المخازن:")
            
            print(f"     🏪 مخزن {row['warehouse_id']}: {row['specific_purchase_price']:,.0f}")
        
        # Summary statistics
        cursor.execute("""
            SELECT 
                COUNT(DISTINCT p.id) as products_with_different_prices,
                COUNT(pwp.id) as total_warehouse_prices,
                AVG(pwp.specific_purchase_price) as avg_price,
                MIN(pwp.specific_purchase_price) as min_price,
                MAX(pwp.specific_purchase_price) as max_price
            FROM products p
            JOIN product_warehouse_prices pwp ON p.id = pwp.product_id
            WHERE p.id IN (
                SELECT product_id 
                FROM product_warehouse_prices 
                GROUP BY product_id 
                HAVING COUNT(DISTINCT specific_purchase_price) > 1
            )
        """)
        
        stats = cursor.fetchone()
        
        print(f"\n=== إحصائيات ===")
        print(f"عدد المنتجات بأسعار مختلفة: {stats['products_with_different_prices']}")
        print(f"إجمالي أسعار المخازن: {stats['total_warehouse_prices']}")
        print(f"متوسط السعر: {stats['avg_price']:,.0f}")
        print(f"أقل سعر: {stats['min_price']:,.0f}")
        print(f"أعلى سعر: {stats['max_price']:,.0f}")
        
        # Find products with biggest price differences
        cursor.execute("""
            SELECT 
                p.name,
                p.base_purchase_price,
                MIN(pwp.specific_purchase_price) as min_warehouse_price,
                MAX(pwp.specific_purchase_price) as max_warehouse_price,
                MAX(pwp.specific_purchase_price) - MIN(pwp.specific_purchase_price) as price_difference
            FROM products p
            JOIN product_warehouse_prices pwp ON p.id = pwp.product_id
            WHERE p.id IN (
                SELECT product_id 
                FROM product_warehouse_prices 
                GROUP BY product_id 
                HAVING COUNT(DISTINCT specific_purchase_price) > 1
            )
            GROUP BY p.id, p.name, p.base_purchase_price
            ORDER BY price_difference DESC
            LIMIT 10
        """)
        
        biggest_differences = cursor.fetchall()
        
        print(f"\n=== أكبر الاختلافات في الأسعار ===")
        for i, row in enumerate(biggest_differences, 1):
            print(f"{i}. {row['name']}")
            print(f"   السعر الأساسي: {row['base_purchase_price']:,.0f}")
            print(f"   أقل سعر مخزن: {row['min_warehouse_price']:,.0f}")
            print(f"   أعلى سعر مخزن: {row['max_warehouse_price']:,.0f}")
            print(f"   الفرق: {row['price_difference']:,.0f}")
            print()
        
        conn.close()
        
    except Exception as e:
        print(f"خطأ: {e}")

if __name__ == "__main__":
    find_different_prices()
