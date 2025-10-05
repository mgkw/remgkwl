#!/usr/bin/env python3
"""
Final migration script - simplified and robust
"""

import json
import psycopg2
from psycopg2.extras import RealDictCursor
import sys
from datetime import datetime

# Database connection string
DATABASE_URL = "postgresql://neondb_owner:npg_2lFIs9muKPon@ep-soft-band-adpktoh3-pooler.c-2.us-east-1.aws.neon.tech/mgkw?sslmode=require&channel_binding=require"

def connect_to_database():
    """Connect to PostgreSQL database"""
    try:
        conn = psycopg2.connect(DATABASE_URL)
        return conn
    except Exception as e:
        print(f"Error connecting to database: {e}")
        sys.exit(1)

def load_json_data():
    """Load product data from JSON file"""
    try:
        with open("/Users/mac/Desktop/ndb/ products_with_warehouse_purchase_prices.json", 'r', encoding='utf-8') as file:
            data = json.load(file)
        print(f"Loaded {len(data)} products from JSON file")
        return data
    except Exception as e:
        print(f"Error loading JSON file: {e}")
        sys.exit(1)

def clear_database(conn):
    """Clear existing data safely"""
    try:
        cursor = conn.cursor()
        
        print("Clearing existing data...")
        
        # Clear tables in correct order (respecting foreign keys)
        cursor.execute("DELETE FROM product_warehouse_prices")
        cursor.execute("DELETE FROM products")
        
        # Reset sequences
        cursor.execute("ALTER SEQUENCE products_id_seq RESTART WITH 1")
        cursor.execute("ALTER SEQUENCE product_warehouse_prices_id_seq RESTART WITH 1")
        
        conn.commit()
        print("Database cleared successfully")
        
    except Exception as e:
        print(f"Error clearing database: {e}")
        conn.rollback()
        raise

def insert_products_batch(conn, products_data):
    """Insert products in batches"""
    try:
        cursor = conn.cursor()
        
        total_products = len(products_data)
        processed = 0
        
        print(f"Starting to insert {total_products} products...")
        
        for product_name, product_info in products_data.items():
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
                
                # Commit every 50 products
                if processed % 50 == 0:
                    conn.commit()
                    print(f"Processed {processed}/{total_products} products...")
                    
            except Exception as e:
                print(f"Error inserting product '{product_name}': {e}")
                conn.rollback()
                continue
        
        # Final commit
        conn.commit()
        print(f"Successfully inserted {processed} products with warehouse prices")
        
    except Exception as e:
        print(f"Error inserting products: {e}")
        conn.rollback()
        raise

def verify_migration(conn):
    """Verify the migration was successful"""
    try:
        cursor = conn.cursor(cursor_factory=RealDictCursor)
        
        # Count products
        cursor.execute("SELECT COUNT(*) as product_count FROM products")
        product_count = cursor.fetchone()['product_count']
        
        # Count warehouse prices
        cursor.execute("SELECT COUNT(*) as price_count FROM product_warehouse_prices")
        price_count = cursor.fetchone()['price_count']
        
        # Get sample data
        cursor.execute("""
            SELECT p.name, p.purchase_price, p.base_purchase_price, 
                   COUNT(pwp.warehouse_id) as warehouse_count
            FROM products p
            LEFT JOIN product_warehouse_prices pwp ON p.id = pwp.product_id
            GROUP BY p.id, p.name, p.purchase_price, p.base_purchase_price
            ORDER BY p.name
            LIMIT 5
        """)
        sample_products = cursor.fetchall()
        
        print(f"\n=== Migration Results ===")
        print(f"Total products: {product_count}")
        print(f"Total warehouse prices: {price_count}")
        print(f"\nSample products:")
        for product in sample_products:
            print(f"- {product['name']}: Purchase={product['purchase_price']}, Base={product['base_purchase_price']}, Warehouses={product['warehouse_count']}")
        
        return True
        
    except Exception as e:
        print(f"Error verifying migration: {e}")
        return False

def main():
    """Main migration function"""
    print("Starting product migration to PostgreSQL...")
    print(f"Timestamp: {datetime.now()}")
    
    # Load JSON data
    products_data = load_json_data()
    
    # Connect to database
    conn = connect_to_database()
    
    try:
        # Clear existing data
        clear_database(conn)
        
        # Insert new products
        insert_products_batch(conn, products_data)
        
        # Verify migration
        verify_migration(conn)
        
        print("\n✅ Migration completed successfully!")
        
    except Exception as e:
        print(f"\n❌ Migration failed: {e}")
        sys.exit(1)
        
    finally:
        conn.close()

if __name__ == "__main__":
    main()
