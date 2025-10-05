#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
Check available databases on new server and create if needed
"""

import psycopg2
import sys

# New database connection (destination)
NEW_DB_CONFIG = {
    'host': 'postgresql-202959-0.cloudclusters.net',
    'database': 'postgres',  # Connect to default postgres database first
    'user': 'user',
    'password': 'Mm11223344',
    'port': 19988
}

def check_databases():
    """Check available databases on new server"""
    try:
        print("Connecting to new database server...")
        conn = psycopg2.connect(**NEW_DB_CONFIG)
        cursor = conn.cursor()
        
        # List all databases
        cursor.execute("SELECT datname FROM pg_database WHERE datistemplate = false;")
        databases = [row[0] for row in cursor.fetchall()]
        print(f"Available databases: {databases}")
        
        cursor.close()
        conn.close()
        return databases
    except Exception as e:
        print(f"Error checking databases: {e}")
        return []

def create_database(db_name):
    """Create a new database"""
    try:
        print(f"Creating database '{db_name}'...")
        conn = psycopg2.connect(**NEW_DB_CONFIG)
        conn.autocommit = True
        cursor = conn.cursor()
        
        # Check if database exists
        cursor.execute("SELECT 1 FROM pg_database WHERE datname = %s", (db_name,))
        exists = cursor.fetchone()
        
        if exists:
            print(f"Database '{db_name}' already exists")
        else:
            cursor.execute(f"CREATE DATABASE {db_name}")
            print(f"✓ Database '{db_name}' created successfully")
        
        cursor.close()
        conn.close()
        return True
    except Exception as e:
        print(f"Error creating database: {e}")
        return False

if __name__ == "__main__":
    print("Database Setup - New Server")
    print("=" * 40)
    
    # Check available databases
    databases = check_databases()
    
    # Create target database
    target_db = "mgkw"  # Use same name as current database
    if create_database(target_db):
        print(f"\n✓ Database '{target_db}' is ready for migration")
    else:
        print(f"\n✗ Failed to create database '{target_db}'")
        sys.exit(1)
