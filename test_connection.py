#!/usr/bin/env python3
"""
Test database connection
"""

import psycopg2
import sys

# Database connection string
DATABASE_URL = "postgresql://neondb_owner:npg_2lFIs9muKPon@ep-soft-band-adpktoh3-pooler.c-2.us-east-1.aws.neon.tech/mgkw?sslmode=require&channel_binding=require"

def test_connection():
    """Test database connection"""
    try:
        print("Testing database connection...")
        conn = psycopg2.connect(DATABASE_URL)
        cursor = conn.cursor()
        
        # Test simple query
        cursor.execute("SELECT version()")
        version = cursor.fetchone()
        print(f"Database version: {version[0]}")
        
        # Check if products table exists
        cursor.execute("""
            SELECT EXISTS (
                SELECT FROM information_schema.tables 
                WHERE table_name = 'products'
            )
        """)
        table_exists = cursor.fetchone()[0]
        print(f"Products table exists: {table_exists}")
        
        if table_exists:
            # Get table structure
            cursor.execute("""
                SELECT column_name, data_type, is_nullable
                FROM information_schema.columns 
                WHERE table_name = 'products'
                ORDER BY ordinal_position
            """)
            columns = cursor.fetchall()
            print("Table structure:")
            for col in columns:
                print(f"  - {col[0]}: {col[1]} (nullable: {col[2]})")
        
        conn.close()
        print("Connection test successful!")
        return True
        
    except Exception as e:
        print(f"Connection test failed: {e}")
        return False

if __name__ == "__main__":
    test_connection()
