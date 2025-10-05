#!/usr/bin/env python3
"""
Fixed migration script for products
"""

import json
import psycopg2
from psycopg2.extras import RealDictCursor
import sys

# Database connection string
DATABASE_URL = "postgresql://neondb_owner:npg_2lFIs9muKPon@ep-soft-band-adpktoh3-pooler.c-2.us-east-1.aws.neon.tech/mgkw?sslmode=require&channel_binding=require"

def load_json_data():
    """Load product data from JSON file"""
    try:
        with open("/Users/mac/Desktop/ndb/ products_with_warehouse_purchase_prices.json", 'r', encoding='utf-8') as file:
            data = json.load(file)
        return data
    except Exception as e:
        print(f"Error loading JSON: {e}")
        return {}

def insert_products():
    """Insert products with correct field names"""
    try:
        # Load JSON data
        products_data = load_json_data()
        if not products_data:
            print("No data loaded")
            return False
        
        # Connect to database
        conn = psycopg2.connect(DATABASE_URL)
        cursor = conn.cursor()
        
        print(f"Starting migration of {len(products_data)} products...")
        
        # Clear existing data first
        print("Clearing existing data...")
        cursor.execute("DELETE FROM product_warehouse_prices")
        cursor.execute("DELETE FROM products")
        
        # Insert products
        processed = 0
        for product_name, product_info in products_data.items():
            try:
                # Insert product with correct field names
                cursor.execute("""
                    INSERT INTO products (name, base_purchase_price, created_by, status, is_active)
                    VALUES (%s, %s, %s, %s, %s)
                    RETURNING id
                """, (
                    product_name, 
                    product_info['base_purchase_price'], 
                    1,  # admin user
                    'active',
                    True  # Use Python True, not SQL true
                ))
                
                product_id = cursor.fetchone()[0]
                
                # Insert warehouse-specific prices
                warehouses = product_info.get('warehouses', [])
                for warehouse in warehouses:
                    warehouse_id = warehouse['warehouse_id']
                    specific_price = warehouse['specific_purchase_price']
                    
                    cursor.execute("""
                        INSERT INTO product_warehouse_prices 
                        (product_id, warehouse_id, specific_purchase_price)
                        VALUES (%s, %s, %s)
                    """, (product_id, warehouse_id, specific_price))
                
                processed += 1
                if processed % 100 == 0:
                    print(f"Processed {processed} products...")
                    
            except Exception as e:
                print(f"Error inserting product '{product_name}': {e}")
                continue
        
        conn.commit()
        print(f"Successfully processed {processed} products")
        
        # Verify results
        cursor.execute("SELECT COUNT(*) FROM products")
        product_count = cursor.fetchone()[0]
        cursor.execute("SELECT COUNT(*) FROM product_warehouse_prices")
        price_count = cursor.fetchone()[0]
        
        print(f"Final results:")
        print(f"  Products: {product_count}")
        print(f"  Warehouse prices: {price_count}")
        
        conn.close()
        return True
        
    except Exception as e:
        print(f"Migration failed: {e}")
        return False

if __name__ == "__main__":
    insert_products()
