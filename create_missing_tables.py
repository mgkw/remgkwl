#!/usr/bin/env python3
"""
Create missing tables that are referenced in queries
"""

import psycopg2
from psycopg2.extras import RealDictCursor

# Database connection string
DATABASE_URL = "postgresql://neondb_owner:npg_2lFIs9muKPon@ep-soft-band-adpktoh3-pooler.c-2.us-east-1.aws.neon.tech/mgkw?sslmode=require&channel_binding=require"

def create_missing_tables():
    """Create missing tables"""
    try:
        conn = psycopg2.connect(DATABASE_URL)
        cursor = conn.cursor()
        
        print("=== إنشاء الجداول المفقودة ===")
        
        # 1. Create product_user_prices table
        print("إنشاء جدول product_user_prices...")
        cursor.execute("""
            CREATE TABLE IF NOT EXISTS product_user_prices (
                id SERIAL PRIMARY KEY,
                product_id INTEGER NOT NULL REFERENCES products(id) ON DELETE CASCADE,
                user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
                purchase_price DECIMAL(10,2),
                selling_price DECIMAL(10,2),
                is_active BOOLEAN DEFAULT true,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                UNIQUE(product_id, user_id)
            )
        """)
        print("✅ تم إنشاء جدول product_user_prices")
        
        # 2. Create product_categories table
        print("إنشاء جدول product_categories...")
        cursor.execute("""
            CREATE TABLE IF NOT EXISTS product_categories (
                id SERIAL PRIMARY KEY,
                name VARCHAR(100) NOT NULL,
                description TEXT,
                parent_id INTEGER REFERENCES product_categories(id),
                is_active BOOLEAN DEFAULT true,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        """)
        print("✅ تم إنشاء جدول product_categories")
        
        # 3. Create product_sequences table
        print("إنشاء جدول product_sequences...")
        cursor.execute("""
            CREATE TABLE IF NOT EXISTS product_sequences (
                id SERIAL PRIMARY KEY,
                prefix VARCHAR(10) DEFAULT 'PRD',
                current_number INTEGER DEFAULT 0,
                suffix VARCHAR(10) DEFAULT '',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        """)
        print("✅ تم إنشاء جدول product_sequences")
        
        # 4. Create sale_invoices table
        print("إنشاء جدول sale_invoices...")
        cursor.execute("""
            CREATE TABLE IF NOT EXISTS sale_invoices (
                id SERIAL PRIMARY KEY,
                invoice_number VARCHAR(50) NOT NULL,
                invoice_date DATE NOT NULL,
                status VARCHAR(20) DEFAULT 'draft',
                subtotal DECIMAL(10,2) DEFAULT 0,
                discount_amount DECIMAL(10,2) DEFAULT 0,
                discount_percentage DECIMAL(5,2) DEFAULT 0,
                total_amount DECIMAL(10,2) DEFAULT 0,
                notes TEXT,
                created_by INTEGER REFERENCES users(id),
                posted_by INTEGER REFERENCES users(id),
                posted_at TIMESTAMP,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                user_id INTEGER REFERENCES users(id)
            )
        """)
        print("✅ تم إنشاء جدول sale_invoices")
        
        # 5. Create sale_invoice_items table
        print("إنشاء جدول sale_invoice_items...")
        cursor.execute("""
            CREATE TABLE IF NOT EXISTS sale_invoice_items (
                id SERIAL PRIMARY KEY,
                invoice_id INTEGER REFERENCES sale_invoices(id) ON DELETE CASCADE,
                product_id INTEGER REFERENCES products(id),
                product_name VARCHAR(200) NOT NULL,
                product_code VARCHAR(50),
                quantity DECIMAL(10,2) DEFAULT 1,
                unit_price DECIMAL(10,2) NOT NULL,
                line_total DECIMAL(10,2) NOT NULL,
                notes TEXT,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        """)
        print("✅ تم إنشاء جدول sale_invoice_items")
        
        # 6. Create return_invoices table
        print("إنشاء جدول return_invoices...")
        cursor.execute("""
            CREATE TABLE IF NOT EXISTS return_invoices (
                id SERIAL PRIMARY KEY,
                return_number VARCHAR(50) NOT NULL,
                return_date DATE NOT NULL,
                customer_id INTEGER REFERENCES customers(id),
                original_invoice_id INTEGER REFERENCES sale_invoices(id),
                status VARCHAR(20) DEFAULT 'draft',
                subtotal DECIMAL(10,2) DEFAULT 0,
                total_amount DECIMAL(10,2) DEFAULT 0,
                return_reason TEXT,
                notes TEXT,
                created_by INTEGER REFERENCES users(id),
                posted_by INTEGER REFERENCES users(id),
                posted_at TIMESTAMP,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        """)
        print("✅ تم إنشاء جدول return_invoices")
        
        # 7. Create return_invoice_items table
        print("إنشاء جدول return_invoice_items...")
        cursor.execute("""
            CREATE TABLE IF NOT EXISTS return_invoice_items (
                id SERIAL PRIMARY KEY,
                return_invoice_id INTEGER REFERENCES return_invoices(id) ON DELETE CASCADE,
                original_item_id INTEGER REFERENCES sale_invoice_items(id),
                product_id INTEGER REFERENCES products(id),
                product_name VARCHAR(200) NOT NULL,
                product_code VARCHAR(50),
                quantity DECIMAL(10,2) DEFAULT 1,
                unit_price DECIMAL(10,2) NOT NULL,
                line_total DECIMAL(10,2) NOT NULL,
                return_reason TEXT,
                notes TEXT,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        """)
        print("✅ تم إنشاء جدول return_invoice_items")
        
        # 8. Create vouchers table
        print("إنشاء جدول vouchers...")
        cursor.execute("""
            CREATE TABLE IF NOT EXISTS vouchers (
                id SERIAL PRIMARY KEY,
                voucher_number VARCHAR(50) NOT NULL,
                voucher_date DATE NOT NULL,
                voucher_type VARCHAR(20) NOT NULL,
                customer_id INTEGER REFERENCES customers(id),
                amount DECIMAL(10,2) NOT NULL,
                payment_method VARCHAR(30) DEFAULT 'cash',
                reference_number VARCHAR(100),
                bank_name VARCHAR(100),
                description TEXT,
                notes TEXT,
                created_by INTEGER REFERENCES users(id),
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        """)
        print("✅ تم إنشاء جدول vouchers")
        
        conn.commit()
        print("\n✅ تم إنشاء جميع الجداول المفقودة بنجاح")
        
        # Show all tables
        print(f"\n=== جميع الجداول ===")
        cursor.execute("""
            SELECT table_name 
            FROM information_schema.tables 
            WHERE table_schema = 'public' 
            ORDER BY table_name
        """)
        tables = cursor.fetchall()
        
        for table in tables:
            print(f"✅ {table[0]}")
        
        conn.close()
        
    except Exception as e:
        print(f"خطأ في إنشاء الجداول: {e}")

if __name__ == "__main__":
    create_missing_tables()
