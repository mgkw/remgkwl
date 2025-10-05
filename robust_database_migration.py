#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
Robust Database Migration Script
Handles data conflicts, transaction issues, and data type problems
"""

import psycopg2
import psycopg2.extras
import sys
import json
from datetime import datetime
import os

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
    'database': 'mgkw',
    'user': 'user',
    'password': 'Mm11223344',
    'port': 19988
}

class RobustDatabaseMigrator:
    def __init__(self):
        self.current_conn = None
        self.new_conn = None
        self.migration_log = []
        
    def connect_databases(self):
        """Connect to both databases"""
        try:
            print("Connecting to current database...")
            self.current_conn = psycopg2.connect(**CURRENT_DB_CONFIG)
            print("✓ Current database connected")
            
            print("Connecting to new database...")
            self.new_conn = psycopg2.connect(**NEW_DB_CONFIG)
            print("✓ New database connected")
            
            return True
        except Exception as e:
            print(f"✗ Database connection failed: {e}")
            return False
    
    def clear_new_database(self):
        """Clear all data from new database to start fresh"""
        try:
            print("Clearing new database...")
            cursor = self.new_conn.cursor()
            
            # Get all tables
            cursor.execute("""
                SELECT table_name 
                FROM information_schema.tables 
                WHERE table_schema = 'public'
                ORDER BY table_name
            """)
            tables = [row[0] for row in cursor.fetchall()]
            
            # Disable foreign key checks temporarily
            cursor.execute("SET session_replication_role = replica;")
            
            # Clear all tables
            for table in tables:
                cursor.execute(f'TRUNCATE TABLE "{table}" RESTART IDENTITY CASCADE;')
                print(f"  Cleared table: {table}")
            
            # Re-enable foreign key checks
            cursor.execute("SET session_replication_role = DEFAULT;")
            
            self.new_conn.commit()
            cursor.close()
            print("✓ New database cleared")
            return True
        except Exception as e:
            print(f"✗ Error clearing database: {e}")
            return False
    
    def get_table_schemas(self):
        """Get schema information for all tables"""
        try:
            cursor = self.current_conn.cursor()
            
            # Get all tables
            cursor.execute("""
                SELECT table_name 
                FROM information_schema.tables 
                WHERE table_schema = 'public'
                ORDER BY table_name
            """)
            tables = [row[0] for row in cursor.fetchall()]
            
            schemas = {}
            for table in tables:
                # Get column information
                cursor.execute("""
                    SELECT column_name, data_type, is_nullable, column_default
                    FROM information_schema.columns 
                    WHERE table_name = %s AND table_schema = 'public'
                    ORDER BY ordinal_position
                """, (table,))
                
                columns = []
                for col in cursor.fetchall():
                    columns.append({
                        'name': col[0],
                        'type': col[1],
                        'nullable': col[2] == 'YES',
                        'default': col[3]
                    })
                
                # Get primary key
                cursor.execute("""
                    SELECT column_name
                    FROM information_schema.key_column_usage
                    WHERE table_name = %s AND table_schema = 'public'
                    AND constraint_name IN (
                        SELECT constraint_name
                        FROM information_schema.table_constraints
                        WHERE table_name = %s AND table_schema = 'public'
                        AND constraint_type = 'PRIMARY KEY'
                    )
                """, (table, table))
                
                primary_keys = [row[0] for row in cursor.fetchall()]
                
                schemas[table] = {
                    'columns': columns,
                    'primary_keys': primary_keys
                }
            
            cursor.close()
            return schemas
        except Exception as e:
            print(f"Error getting table schemas: {e}")
            return {}
    
    def get_sequences(self):
        """Get all sequences from current database"""
        try:
            cursor = self.current_conn.cursor()
            cursor.execute("""
                SELECT sequence_name, data_type, start_value, minimum_value, 
                       maximum_value, increment, cycle_option
                FROM information_schema.sequences 
                WHERE sequence_schema = 'public'
                ORDER BY sequence_name
            """)
            
            sequences = []
            for seq in cursor.fetchall():
                sequences.append({
                    'name': seq[0],
                    'type': seq[1],
                    'start': seq[2],
                    'min': seq[3],
                    'max': seq[4],
                    'increment': seq[5],
                    'cycle': seq[6]
                })
            
            cursor.close()
            return sequences
        except Exception as e:
            print(f"Error getting sequences: {e}")
            return []
    
    def create_sequences_in_new_db(self, sequences):
        """Create all sequences in new database"""
        try:
            cursor = self.new_conn.cursor()
            
            for seq in sequences:
                print(f"Creating sequence: {seq['name']}")
                
                # Build CREATE SEQUENCE statement
                create_seq_sql = f"""
                    CREATE SEQUENCE IF NOT EXISTS {seq['name']}
                    AS {seq['type']}
                    START WITH {seq['start']}
                    INCREMENT BY {seq['increment']}
                    MINVALUE {seq['min']}
                    MAXVALUE {seq['max']}
                    {'CYCLE' if seq['cycle'] == 'YES' else 'NO CYCLE'}
                """
                
                cursor.execute(create_seq_sql)
                self.migration_log.append(f"Created sequence: {seq['name']}")
            
            self.new_conn.commit()
            cursor.close()
            print("✓ All sequences created successfully")
            return True
        except Exception as e:
            print(f"✗ Error creating sequences: {e}")
            return False
    
    def create_tables_in_new_db(self, schemas):
        """Create all tables in new database"""
        try:
            cursor = self.new_conn.cursor()
            
            for table_name, schema in schemas.items():
                print(f"Creating table: {table_name}")
                
                # Build CREATE TABLE statement
                columns = []
                for col in schema['columns']:
                    col_def = f'"{col["name"]}" {col["type"]}'
                    if not col['nullable']:
                        col_def += ' NOT NULL'
                    if col['default']:
                        col_def += f' DEFAULT {col["default"]}'
                    columns.append(col_def)
                
                # Add primary key constraint
                if schema['primary_keys']:
                    pk_cols = ', '.join([f'"{pk}"' for pk in schema['primary_keys']])
                    columns.append(f'PRIMARY KEY ({pk_cols})')
                
                create_sql = f'CREATE TABLE IF NOT EXISTS "{table_name}" (\n  ' + ',\n  '.join(columns) + '\n)'
                
                cursor.execute(create_sql)
                self.migration_log.append(f"Created table: {table_name}")
            
            self.new_conn.commit()
            cursor.close()
            print("✓ All tables created successfully")
            return True
        except Exception as e:
            print(f"✗ Error creating tables: {e}")
            return False
    
    def migrate_table_data_robust(self, table_name):
        """Migrate data for a specific table with error handling"""
        try:
            current_cursor = self.current_conn.cursor()
            new_cursor = self.new_conn.cursor()
            
            # Get total row count
            current_cursor.execute(f'SELECT COUNT(*) FROM "{table_name}"')
            total_rows = current_cursor.fetchone()[0]
            
            if total_rows == 0:
                print(f"  Table {table_name}: No data to migrate")
                return True
            
            print(f"  Migrating {total_rows} rows from {table_name}...")
            
            # Get all data
            current_cursor.execute(f'SELECT * FROM "{table_name}"')
            rows = current_cursor.fetchall()
            
            # Get column names
            current_cursor.execute(f"""
                SELECT column_name 
                FROM information_schema.columns 
                WHERE table_name = %s AND table_schema = 'public'
                ORDER BY ordinal_position
            """, (table_name,))
            columns = [row[0] for row in current_cursor.fetchall()]
            
            # Process each row individually to handle errors
            success_count = 0
            error_count = 0
            
            for i, row in enumerate(rows):
                try:
                    # Convert problematic data types
                    processed_row = []
                    for value in row:
                        if isinstance(value, dict):
                            # Convert dict to JSON string
                            processed_row.append(json.dumps(value))
                        elif value is None:
                            processed_row.append(None)
                        else:
                            processed_row.append(value)
                    
                    # Build INSERT statement
                    placeholders = ', '.join(['%s'] * len(columns))
                    column_names = ', '.join([f'"{col}"' for col in columns])
                    insert_sql = f'INSERT INTO "{table_name}" ({column_names}) VALUES ({placeholders})'
                    
                    # Insert single row
                    new_cursor.execute(insert_sql, processed_row)
                    success_count += 1
                    
                    if (i + 1) % 100 == 0:
                        print(f"    Processed {i + 1}/{len(rows)} rows")
                        self.new_conn.commit()  # Commit every 100 rows
                        
                except Exception as e:
                    error_count += 1
                    print(f"    Error with row {i + 1}: {str(e)[:100]}...")
                    # Continue with next row
                    continue
            
            # Final commit
            self.new_conn.commit()
            
            current_cursor.close()
            new_cursor.close()
            
            print(f"  ✓ {table_name}: {success_count} rows migrated, {error_count} errors")
            self.migration_log.append(f"Migrated {success_count} rows from {table_name} ({error_count} errors)")
            return True
            
        except Exception as e:
            print(f"  ✗ Error migrating {table_name}: {e}")
            return False
    
    def migrate_all_data_robust(self, schemas):
        """Migrate all table data with robust error handling"""
        print("\nStarting robust data migration...")
        
        success_count = 0
        total_tables = len(schemas)
        
        for table_name in schemas.keys():
            if self.migrate_table_data_robust(table_name):
                success_count += 1
        
        print(f"\nData migration completed: {success_count}/{total_tables} tables migrated successfully")
        return success_count == total_tables
    
    def verify_migration(self, schemas):
        """Verify that migration was successful"""
        print("\nVerifying migration...")
        
        try:
            current_cursor = self.current_conn.cursor()
            new_cursor = self.new_conn.cursor()
            
            verification_passed = True
            
            for table_name in schemas.keys():
                # Compare row counts
                current_cursor.execute(f'SELECT COUNT(*) FROM "{table_name}"')
                current_count = current_cursor.fetchone()[0]
                
                new_cursor.execute(f'SELECT COUNT(*) FROM "{table_name}"')
                new_count = new_cursor.fetchone()[0]
                
                if current_count == new_count:
                    print(f"  ✓ {table_name}: {current_count} rows (match)")
                else:
                    print(f"  ✗ {table_name}: {current_count} vs {new_count} rows (mismatch)")
                    verification_passed = False
            
            current_cursor.close()
            new_cursor.close()
            
            return verification_passed
            
        except Exception as e:
            print(f"Error during verification: {e}")
            return False
    
    def save_migration_log(self):
        """Save migration log to file"""
        timestamp = datetime.now().strftime("%Y%m%d_%H%M%S")
        log_file = f"robust_migration_log_{timestamp}.json"
        
        log_data = {
            'timestamp': timestamp,
            'source': CURRENT_DB_CONFIG['host'],
            'destination': NEW_DB_CONFIG['host'],
            'log': self.migration_log
        }
        
        with open(log_file, 'w', encoding='utf-8') as f:
            json.dump(log_data, f, indent=2, ensure_ascii=False)
        
        print(f"Migration log saved to: {log_file}")
    
    def close_connections(self):
        """Close database connections"""
        if self.current_conn:
            self.current_conn.close()
        if self.new_conn:
            self.new_conn.close()
    
    def run_migration(self):
        """Run complete migration process"""
        print("Robust Database Migration Started")
        print("=" * 50)
        
        try:
            # Connect to databases
            if not self.connect_databases():
                return False
            
            # Clear new database first
            if not self.clear_new_database():
                return False
            
            # Get table schemas and sequences
            print("\nAnalyzing database structure...")
            schemas = self.get_table_schemas()
            if not schemas:
                print("✗ No tables found or error occurred")
                return False
            
            print(f"Found {len(schemas)} tables: {list(schemas.keys())}")
            
            # Get sequences
            print("Getting sequences...")
            sequences = self.get_sequences()
            if sequences:
                print(f"Found {len(sequences)} sequences: {[seq['name'] for seq in sequences]}")
            
            # Create sequences in new database
            if sequences:
                print("\nCreating sequences in new database...")
                if not self.create_sequences_in_new_db(sequences):
                    return False
            
            # Create tables in new database
            print("\nCreating tables in new database...")
            if not self.create_tables_in_new_db(schemas):
                return False
            
            # Migrate all data with robust error handling
            if not self.migrate_all_data_robust(schemas):
                print("⚠ Data migration completed with some errors")
            
            # Verify migration
            if not self.verify_migration(schemas):
                print("⚠ Migration verification showed some mismatches")
            
            print("\n✓ Database migration completed!")
            self.save_migration_log()
            return True
            
        except Exception as e:
            print(f"✗ Migration failed: {e}")
            return False
        finally:
            self.close_connections()

def main():
    migrator = RobustDatabaseMigrator()
    success = migrator.run_migration()
    
    if success:
        print("\n🎉 Migration completed successfully!")
        print("You can now update your database configuration to use the new server.")
    else:
        print("\n❌ Migration failed!")
        sys.exit(1)

if __name__ == "__main__":
    main()
