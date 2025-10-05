#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
Test connection to new database server
"""

import psycopg2
import sys

# Current database connection (source)
CURRENT_DB_CONFIG = {
    'host': 'ep-soft-band-adpktoh3-pooler.c-2.us-east-1.aws.neon.tech',
    'database': 'mgkw',
    'user': 'neondb_owner',
    'password': 'npg_2lFIs9muKPon',
    'port': 5432,
    'sslmode': 'require'
}

# New database connection (destination)
NEW_DB_CONFIG = {
    'host': 'postgresql-202959-0.cloudclusters.net',
    'database': 'user',  # Using 'user' as database name
    'user': 'user',
    'password': 'Mm11223344',
    'port': 19988
}

def test_current_connection():
    """Test connection to current database"""
    try:
        print("Testing connection to current database...")
        conn = psycopg2.connect(**CURRENT_DB_CONFIG)
        cursor = conn.cursor()
        cursor.execute("SELECT version();")
        version = cursor.fetchone()
        print(f"✓ Current database connected successfully")
        print(f"  PostgreSQL version: {version[0]}")
        
        # Get database size
        cursor.execute("SELECT pg_size_pretty(pg_database_size(current_database()));")
        size = cursor.fetchone()
        print(f"  Database size: {size[0]}")
        
        # Get table count
        cursor.execute("""
            SELECT COUNT(*) 
            FROM information_schema.tables 
            WHERE table_schema = 'public'
        """)
        table_count = cursor.fetchone()
        print(f"  Number of tables: {table_count[0]}")
        
        cursor.close()
        conn.close()
        return True
    except Exception as e:
        print(f"✗ Failed to connect to current database: {e}")
        return False

def test_new_connection():
    """Test connection to new database"""
    try:
        print("\nTesting connection to new database...")
        conn = psycopg2.connect(**NEW_DB_CONFIG)
        cursor = conn.cursor()
        cursor.execute("SELECT version();")
        version = cursor.fetchone()
        print(f"✓ New database connected successfully")
        print(f"  PostgreSQL version: {version[0]}")
        
        cursor.close()
        conn.close()
        return True
    except Exception as e:
        print(f"✗ Failed to connect to new database: {e}")
        return False

def get_current_tables():
    """Get list of all tables from current database"""
    try:
        conn = psycopg2.connect(**CURRENT_DB_CONFIG)
        cursor = conn.cursor()
        
        cursor.execute("""
            SELECT table_name 
            FROM information_schema.tables 
            WHERE table_schema = 'public'
            ORDER BY table_name
        """)
        tables = [row[0] for row in cursor.fetchall()]
        
        cursor.close()
        conn.close()
        return tables
    except Exception as e:
        print(f"Error getting tables: {e}")
        return []

if __name__ == "__main__":
    print("Database Migration - Connection Test")
    print("=" * 50)
    
    # Test current database
    current_ok = test_current_connection()
    
    # Test new database
    new_ok = test_new_connection()
    
    if current_ok and new_ok:
        print("\n✓ Both connections successful!")
        print("\nGetting table list from current database...")
        tables = get_current_tables()
        if tables:
            print(f"Found {len(tables)} tables:")
            for table in tables:
                print(f"  - {table}")
        else:
            print("No tables found or error occurred")
    else:
        print("\n✗ Connection test failed!")
        sys.exit(1)
