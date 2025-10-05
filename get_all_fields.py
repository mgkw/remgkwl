#!/usr/bin/env python3
"""
Get all fields from all remaining tables
"""

import psycopg2
from psycopg2.extras import RealDictCursor

# Database connection string
DATABASE_URL = "postgresql://neondb_owner:npg_2lFIs9muKPon@ep-soft-band-adpktoh3-pooler.c-2.us-east-1.aws.neon.tech/mgkw?sslmode=require&channel_binding=require"

def get_all_table_fields():
    """Get all fields from all tables"""
    try:
        conn = psycopg2.connect(DATABASE_URL)
        cursor = conn.cursor(cursor_factory=RealDictCursor)
        
        print("=== جميع الحقول في قاعدة البيانات ===")
        
        # Get all tables
        cursor.execute("""
            SELECT table_name 
            FROM information_schema.tables 
            WHERE table_schema = 'public' 
            ORDER BY table_name
        """)
        tables = cursor.fetchall()
        
        for table in tables:
            table_name = table['table_name']
            print(f"\n📋 جدول: {table_name}")
            print("=" * 50)
            
            # Get columns for this table
            cursor.execute("""
                SELECT 
                    column_name,
                    data_type,
                    is_nullable,
                    column_default,
                    character_maximum_length
                FROM information_schema.columns 
                WHERE table_name = %s
                ORDER BY ordinal_position
            """, (table_name,))
            
            columns = cursor.fetchall()
            
            if columns:
                for col in columns:
                    nullable = "NULL" if col['is_nullable'] == 'YES' else "NOT NULL"
                    default = f" DEFAULT {col['column_default']}" if col['column_default'] else ""
                    max_length = f"({col['character_maximum_length']})" if col['character_maximum_length'] else ""
                    
                    print(f"  • {col['column_name']}: {col['data_type']}{max_length} {nullable}{default}")
            else:
                print("  (لا توجد حقول)")
        
        # Summary
        print(f"\n=== ملخص قاعدة البيانات ===")
        cursor.execute("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = 'public'")
        total_tables = cursor.fetchone()[0]
        
        cursor.execute("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = 'public'")
        total_columns = cursor.fetchone()[0]
        
        print(f"إجمالي الجداول: {total_tables}")
        print(f"إجمالي الحقول: {total_columns}")
        
        # Get table sizes
        print(f"\n=== أحجام الجداول ===")
        for table in tables:
            table_name = table['table_name']
            try:
                cursor.execute(f"SELECT COUNT(*) FROM {table_name}")
                row_count = cursor.fetchone()[0]
                print(f"  {table_name}: {row_count:,} صف")
            except Exception as e:
                print(f"  {table_name}: خطأ في العد - {e}")
        
        conn.close()
        
    except Exception as e:
        print(f"خطأ في جلب الحقول: {e}")

if __name__ == "__main__":
    get_all_table_fields()
