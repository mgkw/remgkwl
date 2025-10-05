#!/usr/bin/env python3
"""
Migration script to delete old products and apply new ones from JSON to PostgreSQL
Each warehouse has its own specific price for products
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

def load_json_data(json_file_path):
    """Load product data from JSON file"""
    try:
        with open(json_file_path, 'r', encoding='utf-8') as file:
            data = json.load(file)
        print(f"Loaded {len(data)} products from JSON file")
        return data
    except Exception as e:
        print(f"Error loading JSON file: {e}")
        sys.exit(1)

def delete_existing_products(conn):
    """Delete all existing products and related data"""
    try:
        cursor = conn.cursor()
        
        # Delete in order to respect foreign key constraints
        print("Deleting existing product warehouse prices...")
        cursor.execute("DELETE FROM product_warehouse_prices")
        
        print("Deleting existing products...")
        cursor.execute("DELETE FROM products")
        
        # Reset auto-increment sequences
        cursor.execute("ALTER SEQUENCE products_id_seq RESTART WITH 1")
        
        conn.commit()
        print("Successfully deleted all existing products")
        
    except Exception as e:
        print(f"Error deleting existing products: {e}")
        conn.rollback()
        raise

def check_existing_tables(conn):
    """Check existing table structure"""
    try:
        cursor = conn.cursor()
        
        # Check if products table exists and get its structure
        cursor.execute("""
            SELECT column_name, data_type 
            FROM information_schema.columns 
            WHERE table_name = 'products'
            ORDER BY ordinal_position
        """)
        columns = cursor.fetchall()
        
        if columns:
            print("Existing products table structure:")
            for col in columns:
                print(f"  - {col[0]}: {col[1]}")
            return True
        else:
            print("Products table does not exist")
            return False
            
    except Exception as e:
        print(f"Error checking table structure: {e}")
        return False

def create_tables_if_not_exist(conn):
    """Create tables if they don't exist or modify existing ones"""
    try:
        cursor = conn.cursor()
        
        # Check if products table exists
        cursor.execute("""
            SELECT EXISTS (
                SELECT FROM information_schema.tables 
                WHERE table_name = 'products'
            )
        """)
        products_exists = cursor.fetchone()[0]
        
        if not products_exists:
            # Create products table
            cursor.execute("""
                CREATE TABLE products (
                    id SERIAL PRIMARY KEY,
                    name VARCHAR(255) NOT NULL UNIQUE,
                    base_purchase_price DECIMAL(10,2) NOT NULL,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                )
            """)
            print("Created products table")
        else:
            # Check if base_purchase_price column exists
            cursor.execute("""
                SELECT EXISTS (
                    SELECT FROM information_schema.columns 
                    WHERE table_name = 'products' AND column_name = 'base_purchase_price'
                )
            """)
            price_column_exists = cursor.fetchone()[0]
            
            if not price_column_exists:
                # Add the missing column
                cursor.execute("""
                    ALTER TABLE products 
                    ADD COLUMN base_purchase_price DECIMAL(10,2) NOT NULL DEFAULT 0
                """)
                print("Added base_purchase_price column to products table")
        
        # Check if product_warehouse_prices table exists
        cursor.execute("""
            SELECT EXISTS (
                SELECT FROM information_schema.tables 
                WHERE table_name = 'product_warehouse_prices'
            )
        """)
        prices_exists = cursor.fetchone()[0]
        
        if not prices_exists:
            # Create product_warehouse_prices table
            cursor.execute("""
                CREATE TABLE product_warehouse_prices (
                    id SERIAL PRIMARY KEY,
                    product_id INTEGER REFERENCES products(id) ON DELETE CASCADE,
                    warehouse_id INTEGER NOT NULL,
                    specific_purchase_price DECIMAL(10,2) NOT NULL,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    UNIQUE(product_id, warehouse_id)
                )
            """)
            print("Created product_warehouse_prices table")
        
        conn.commit()
        print("Tables created/verified successfully")
        
    except Exception as e:
        print(f"Error creating/modifying tables: {e}")
        conn.rollback()
        raise

def insert_products(conn, products_data):
    """Insert products and their warehouse prices"""
    try:
        cursor = conn.cursor()
        
        total_products = len(products_data)
        processed = 0
        
        for product_name, product_info in products_data.items():
            try:
                # Insert product with all required fields
                cursor.execute("""
                    INSERT INTO products (name, purchase_price, selling_price, base_purchase_price, quantity, min_quantity)
                    VALUES (%s, %s, %s, %s, %s, %s)
                    RETURNING id
                """, (product_name, product_info['base_purchase_price'], product_info['base_purchase_price'], product_info['base_purchase_price'], 0, 0))
                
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
                if processed % 100 == 0:
                    print(f"Processed {processed}/{total_products} products...")
                    
            except Exception as e:
                print(f"Error inserting product '{product_name}': {e}")
                continue
        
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
            SELECT p.name, p.base_purchase_price, 
                   COUNT(pwp.warehouse_id) as warehouse_count
            FROM products p
            LEFT JOIN product_warehouse_prices pwp ON p.id = pwp.product_id
            GROUP BY p.id, p.name, p.base_purchase_price
            ORDER BY p.name
            LIMIT 5
        """)
        sample_products = cursor.fetchall()
        
        print(f"\n=== Migration Verification ===")
        print(f"Total products: {product_count}")
        print(f"Total warehouse prices: {price_count}")
        print(f"\nSample products:")
        for product in sample_products:
            print(f"- {product['name']}: Base price {product['base_purchase_price']}, Warehouses: {product['warehouse_count']}")
        
        return True
        
    except Exception as e:
        print(f"Error verifying migration: {e}")
        return False

def main():
    """Main migration function"""
    print("Starting product migration to PostgreSQL...")
    print(f"Timestamp: {datetime.now()}")
    
    # Load JSON data
    json_file_path = "/Users/mac/Desktop/ndb/ products_with_warehouse_purchase_prices.json"
    products_data = load_json_data(json_file_path)
    
    # Connect to database
    conn = connect_to_database()
    
    try:
        # Check existing table structure
        check_existing_tables(conn)
        
        # Create tables if they don't exist or modify existing ones
        create_tables_if_not_exist(conn)
        
        # Delete existing products
        delete_existing_products(conn)
        
        # Insert new products
        insert_products(conn, products_data)
        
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
