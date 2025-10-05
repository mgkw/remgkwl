#!/usr/bin/env python3
"""
Simple migration script to test with a few products
"""

import json
import psycopg2
from psycopg2.extras import RealDictCursor
import sys

# Database connection string
DATABASE_URL = "postgresql://neondb_owner:npg_2lFIs9muKPon@ep-soft-band-adpktoh3-pooler.c-2.us-east-1.aws.neon.tech/mgkw?sslmode=require&channel_binding=require"

def load_json_data():
    """Load a few products from JSON file"""
    try:
        with open("/Users/mac/Desktop/ndb/ products_with_warehouse_purchase_prices.json", 'r', encoding='utf-8') as file:
            data = json.load(file)
        
        # Take only first 3 products for testing
        test_products = dict(list(data.items())[:3])
        print(f"Testing with {len(test_products)} products")
        return test_products
    except Exception as e:
        print(f"Error loading JSON: {e}")
        return {}

def test_migration():
    """Test migration with a few products"""
    try:
        # Load test data
        products_data = load_json_data()
        if not products_data:
            print("No test data loaded")
            return False
        
        # Connect to database
        conn = psycopg2.connect(DATABASE_URL)
        cursor = conn.cursor()
        
        # Clear existing data
        print("Clearing existing data...")
        cursor.execute("DELETE FROM product_warehouse_prices")
        cursor.execute("DELETE FROM products")
        
        # Insert test products
        print("Inserting test products...")
        for product_name, product_info in products_data.items():
            print(f"Inserting: {product_name}")
            
            # Insert product
            cursor.execute("""
                INSERT INTO products (name, purchase_price, selling_price, base_purchase_price, quantity, min_quantity)
                VALUES (%s, %s, %s, %s, %s, %s)
                RETURNING id
            """, (product_name, product_info['base_purchase_price'], product_info['base_purchase_price'], product_info['base_purchase_price'], 0, 0))
            
            product_id = cursor.fetchone()[0]
            print(f"  Product ID: {product_id}")
            
            # Insert warehouse prices
            warehouses = product_info.get('warehouses', [])
            for warehouse in warehouses:
                warehouse_id = warehouse['warehouse_id']
                specific_price = warehouse['specific_purchase_price']
                
                cursor.execute("""
                    INSERT INTO product_warehouse_prices 
                    (product_id, warehouse_id, specific_purchase_price)
                    VALUES (%s, %s, %s)
                """, (product_id, warehouse_id, specific_price))
                print(f"  Warehouse {warehouse_id}: {specific_price}")
        
        conn.commit()
        print("Test migration completed successfully!")
        
        # Verify results
        cursor.execute("SELECT COUNT(*) FROM products")
        product_count = cursor.fetchone()[0]
        cursor.execute("SELECT COUNT(*) FROM product_warehouse_prices")
        price_count = cursor.fetchone()[0]
        
        print(f"Results: {product_count} products, {price_count} warehouse prices")
        
        conn.close()
        return True
        
    except Exception as e:
        print(f"Test migration failed: {e}")
        return False

if __name__ == "__main__":
    test_migration()