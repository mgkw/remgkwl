#!/usr/bin/env python3
"""
Create essential tables for the system
"""

import psycopg2

# Database connection string
DATABASE_URL = "postgresql://neondb_owner:npg_2lFIs9muKPon@ep-soft-band-adpktoh3-pooler.c-2.us-east-1.aws.neon.tech/mgkw?sslmode=require&channel_binding=require"

def create_essential_tables():
    """Create essential tables for the system"""
    try:
        conn = psycopg2.connect(DATABASE_URL)
        cursor = conn.cursor()
        
        print("=== إنشاء الجداول الأساسية ===")
        
        # 1. Users table
        print("إنشاء جدول المستخدمين...")
        cursor.execute("""
            CREATE TABLE IF NOT EXISTS users (
                id SERIAL PRIMARY KEY,
                username VARCHAR(50) UNIQUE NOT NULL,
                password VARCHAR(255) NOT NULL,
                full_name VARCHAR(100) NOT NULL,
                email VARCHAR(100),
                phone VARCHAR(20),
                role VARCHAR(20) DEFAULT 'user',
                is_active BOOLEAN DEFAULT true,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        """)
        print("✅ تم إنشاء جدول users")
        
        # 2. Roles table
        print("إنشاء جدول الأدوار...")
        cursor.execute("""
            CREATE TABLE IF NOT EXISTS roles (
                id SERIAL PRIMARY KEY,
                name VARCHAR(50) UNIQUE NOT NULL,
                display_name VARCHAR(100) NOT NULL,
                description TEXT,
                permissions JSONB DEFAULT '{}',
                is_active BOOLEAN DEFAULT true,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        """)
        print("✅ تم إنشاء جدول roles")
        
        # 3. Lists table
        print("إنشاء جدول القوائم...")
        cursor.execute("""
            CREATE TABLE IF NOT EXISTS lists (
                id SERIAL PRIMARY KEY,
                name VARCHAR(100) NOT NULL,
                description TEXT,
                total_amount DECIMAL(10,2) DEFAULT 0,
                status VARCHAR(20) DEFAULT 'draft',
                created_by INTEGER REFERENCES users(id),
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        """)
        print("✅ تم إنشاء جدول lists")
        
        # 4. List Items table
        print("إنشاء جدول عناصر القوائم...")
        cursor.execute("""
            CREATE TABLE IF NOT EXISTS list_items (
                id SERIAL PRIMARY KEY,
                list_id INTEGER REFERENCES lists(id) ON DELETE CASCADE,
                product_id INTEGER REFERENCES products(id),
                quantity INTEGER NOT NULL,
                unit_price DECIMAL(10,2) NOT NULL,
                total_price DECIMAL(10,2) NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        """)
        print("✅ تم إنشاء جدول list_items")
        
        # 5. Cashbox table
        print("إنشاء جدول الصندوق...")
        cursor.execute("""
            CREATE TABLE IF NOT EXISTS cashbox (
                id SERIAL PRIMARY KEY,
                business_date DATE NOT NULL,
                opening_balance DECIMAL(10,2) DEFAULT 0,
                total_receipts DECIMAL(10,2) DEFAULT 0,
                total_payments DECIMAL(10,2) DEFAULT 0,
                closing_balance DECIMAL(10,2) DEFAULT 0,
                is_closed BOOLEAN DEFAULT false,
                closed_by INTEGER REFERENCES users(id),
                closed_at TIMESTAMP,
                notes TEXT,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        """)
        print("✅ تم إنشاء جدول cashbox")
        
        # 6. Transactions table (for receipts and payments)
        print("إنشاء جدول المعاملات...")
        cursor.execute("""
            CREATE TABLE IF NOT EXISTS transactions (
                id SERIAL PRIMARY KEY,
                type VARCHAR(20) NOT NULL, -- 'receipt' or 'payment'
                category VARCHAR(50) NOT NULL,
                amount DECIMAL(10,2) NOT NULL,
                description TEXT,
                reference_id INTEGER,
                reference_type VARCHAR(20),
                created_by INTEGER REFERENCES users(id),
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        """)
        print("✅ تم إنشاء جدول transactions")
        
        # 7. Customers table
        print("إنشاء جدول العملاء...")
        cursor.execute("""
            CREATE TABLE IF NOT EXISTS customers (
                id SERIAL PRIMARY KEY,
                name VARCHAR(100) NOT NULL,
                phone VARCHAR(20),
                address TEXT,
                current_balance DECIMAL(10,2) DEFAULT 0,
                is_active BOOLEAN DEFAULT true,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        """)
        print("✅ تم إنشاء جدول customers")
        
        # 8. Customer Ledger table
        print("إنشاء جدول دفتر العملاء...")
        cursor.execute("""
            CREATE TABLE IF NOT EXISTS customer_ledger (
                id SERIAL PRIMARY KEY,
                customer_id INTEGER REFERENCES customers(id),
                transaction_date DATE NOT NULL,
                transaction_type VARCHAR(30) NOT NULL,
                reference_id INTEGER,
                reference_number VARCHAR(50),
                debit_amount DECIMAL(10,2) DEFAULT 0,
                credit_amount DECIMAL(10,2) DEFAULT 0,
                running_balance DECIMAL(10,2) NOT NULL,
                description TEXT,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        """)
        print("✅ تم إنشاء جدول customer_ledger")
        
        conn.commit()
        print("\n✅ تم إنشاء جميع الجداول الأساسية بنجاح")
        
        # Show final table structure
        print(f"\n=== الجداول النهائية ===")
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
    create_essential_tables()
