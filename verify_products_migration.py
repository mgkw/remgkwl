#!/usr/bin/env python3
"""
Verify that all products and their warehouse prices were migrated correctly
"""

import json
import psycopg2
from psycopg2.extras import RealDictCursor

# Database connection string
DATABASE_URL = "postgresql://neondb_owner:npg_2lFIs9muKPon@ep-soft-band-adpktoh3-pooler.c-2.us-east-1.aws.neon.tech/mgkw?sslmode=require&channel_binding=require"

def load_json_data():
    """Load original JSON data"""
    try:
        with open("/Users/mac/Desktop/ndb/ products_with_warehouse_purchase_prices.json", 'r', encoding='utf-8') as file:
            data = json.load(file)
        return data
    except Exception as e:
        print(f"Error loading JSON: {e}")
        return {}

def get_database_products(conn):
    """Get all products and their warehouse prices from database"""
    try:
        cursor = conn.cursor(cursor_factory=RealDictCursor)
        
        # Get all products with their warehouse prices
        cursor.execute("""
            SELECT 
                p.name,
                p.base_purchase_price,
                pwp.warehouse_id,
                pwp.specific_purchase_price
            FROM products p
            LEFT JOIN product_warehouse_prices pwp ON p.id = pwp.product_id
            ORDER BY p.name, pwp.warehouse_id
        """)
        
        products = {}
        for row in cursor.fetchall():
            product_name = row['name']
            if product_name not in products:
                products[product_name] = {
                    'base_purchase_price': float(row['base_purchase_price']),
                    'warehouses': []
                }
            
            if row['warehouse_id'] is not None:
                products[product_name]['warehouses'].append({
                    'warehouse_id': row['warehouse_id'],
                    'specific_purchase_price': float(row['specific_purchase_price'])
                })
        
        return products
    except Exception as e:
        print(f"Error getting database products: {e}")
        return {}

def compare_data(json_data, db_data):
    """Compare JSON data with database data"""
    print("=== مقارنة البيانات ===")
    
    # Check total products
    json_count = len(json_data)
    db_count = len(db_data)
    print(f"عدد المنتجات في JSON: {json_count}")
    print(f"عدد المنتجات في قاعدة البيانات: {db_count}")
    
    # Check for missing products
    json_products = set(json_data.keys())
    db_products = set(db_data.keys())
    
    missing_in_db = json_products - db_products
    extra_in_db = db_products - json_products
    
    if missing_in_db:
        print(f"\nمنتجات مفقودة في قاعدة البيانات ({len(missing_in_db)}):")
        for product in list(missing_in_db)[:10]:  # Show first 10
            print(f"  - {product}")
        if len(missing_in_db) > 10:
            print(f"  ... و {len(missing_in_db) - 10} منتج آخر")
    
    if extra_in_db:
        print(f"\nمنتجات إضافية في قاعدة البيانات ({len(extra_in_db)}):")
        for product in list(extra_in_db)[:10]:  # Show first 10
            print(f"  - {product}")
        if len(extra_in_db) > 10:
            print(f"  ... و {len(extra_in_db) - 10} منتج آخر")
    
    # Check warehouse prices for common products
    common_products = json_products & db_products
    print(f"\nمنتجات مشتركة: {len(common_products)}")
    
    # Sample comparison for first few products
    print(f"\nعينة من المقارنة:")
    sample_products = list(common_products)[:5]
    
    for product_name in sample_products:
        json_product = json_data[product_name]
        db_product = db_data[product_name]
        
        print(f"\n--- {product_name} ---")
        print(f"السعر الأساسي - JSON: {json_product['base_purchase_price']}, DB: {db_product['base_purchase_price']}")
        
        json_warehouses = {w['warehouse_id']: w['specific_purchase_price'] for w in json_product.get('warehouses', [])}
        db_warehouses = {w['warehouse_id']: w['specific_purchase_price'] for w in db_product.get('warehouses', [])}
        
        print(f"عدد المخازن - JSON: {len(json_warehouses)}, DB: {len(db_warehouses)}")
        
        # Check warehouse prices
        all_warehouses = set(json_warehouses.keys()) | set(db_warehouses.keys())
        for warehouse_id in sorted(all_warehouses):
            json_price = json_warehouses.get(warehouse_id, 'N/A')
            db_price = db_warehouses.get(warehouse_id, 'N/A')
            status = "✅" if json_price == db_price else "❌"
            print(f"  مخزن {warehouse_id}: JSON={json_price}, DB={db_price} {status}")

def main():
    """Main verification function"""
    print("التحقق من صحة هجرة المنتجات...")
    
    # Load JSON data
    json_data = load_json_data()
    if not json_data:
        print("خطأ في تحميل ملف JSON")
        return
    
    # Connect to database
    try:
        conn = psycopg2.connect(DATABASE_URL)
    except Exception as e:
        print(f"خطأ في الاتصال بقاعدة البيانات: {e}")
        return
    
    try:
        # Get database data
        db_data = get_database_products(conn)
        if not db_data:
            print("خطأ في جلب البيانات من قاعدة البيانات")
            return
        
        # Compare data
        compare_data(json_data, db_data)
        
    finally:
        conn.close()

if __name__ == "__main__":
    main()
