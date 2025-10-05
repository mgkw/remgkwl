#!/usr/bin/env python3
"""
Complete the migration for remaining products
"""

import json
import psycopg2
from psycopg2.extras import RealDictCursor
import sys

# Database connection string
DATABASE_URL = "postgresql://neondb_owner:npg_2lFIs9muKPon@ep-soft-band-adpktoh3-pooler.c-2.us-east-1.aws.neon.tech/mgkw?sslmode=require&channel_binding=require"

def get_existing_products(conn):
    """Get list of existing product names"""
    try:
        cursor = conn.cursor()
        cursor.execute("SELECT name FROM products")
        existing_names = {row[0] for row in cursor.fetchall()}
        return existing_names
    except Exception as e:
        print(f"Error getting existing products: {e}")
        return set()

def complete_migration():
    """Complete migration for remaining products"""
    try:
        # Load JSON data
        with open("/Users/mac/Desktop/ndb/ products_with_warehouse_purchase_prices.json", 'r', encoding='utf-8') as file:
            all_products = json.load(file)
        
        print(f"Total products in JSON: {len(all_products)}")
        
        # Connect to database
        conn = psycopg2.connect(DATABASE_URL)
        cursor = conn.cursor()
        
        # Get existing products
        existing_names = get_existing_products(conn)
        print(f"Existing products in database: {len(existing_names)}")
        
        # Find missing products
        missing_products = {name: data for name, data in all_products.items() if name not in existing_names}
        print(f"Missing products: {len(missing_products)}")
        
        if not missing_products:
            print("All products are already migrated!")
            return True
        
        # Insert missing products
        processed = 0
        for product_name, product_info in missing_products.items():
            try:
                # Insert product
                cursor.execute("""
                    INSERT INTO products (name, purchase_price, selling_price, base_purchase_price, quantity, min_quantity)
                    VALUES (%s, %s, %s, %s, %s, %s)
                    RETURNING id
                """, (
                    product_name, 
                    product_info['base_purchase_price'], 
                    product_info['base_purchase_price'], 
                    product_info['base_purchase_price'], 
                    0, 
                    0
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
                        ON CONFLICT (product_id, warehouse_id) 
                        DO UPDATE SET specific_purchase_price = EXCLUDED.specific_purchase_price
                    """, (product_id, warehouse_id, specific_price))
                
                processed += 1
                
                # Commit every 100 products
                if processed % 100 == 0:
                    conn.commit()
                    print(f"Processed {processed} missing products...")
                    
            except Exception as e:
                print(f"Error inserting product '{product_name}': {e}")
                conn.rollback()
                continue
        
        # Final commit
        conn.commit()
        print(f"Successfully completed migration for {processed} additional products")
        
        # Final verification
        cursor.execute("SELECT COUNT(*) FROM products")
        total_products = cursor.fetchone()[0]
        cursor.execute("SELECT COUNT(*) FROM product_warehouse_prices")
        total_prices = cursor.fetchone()[0]
        
        print(f"\nFinal Results:")
        print(f"Total products: {total_products}")
        print(f"Total warehouse prices: {total_prices}")
        
        conn.close()
        return True
        
    except Exception as e:
        print(f"Error completing migration: {e}")
        return False

if __name__ == "__main__":
    complete_migration()
