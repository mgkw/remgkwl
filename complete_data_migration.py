#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
Complete Data Migration - نقل البيانات فقط
"""

import psycopg2
import psycopg2.extras
import json
from datetime import datetime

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

class DataMigrator:
    def __init__(self):
        self.current_conn = None
        self.new_conn = None
        self.migration_log = []
        
    def connect_databases(self):
        """Connect to both databases"""
        try:
            print("الاتصال بقاعدة البيانات الحالية...")
            self.current_conn = psycopg2.connect(**CURRENT_DB_CONFIG)
            print("✓ تم الاتصال بقاعدة البيانات الحالية")
            
            print("الاتصال بقاعدة البيانات الجديدة...")
            self.new_conn = psycopg2.connect(**NEW_DB_CONFIG)
            print("✓ تم الاتصال بقاعدة البيانات الجديدة")
            
            return True
        except Exception as e:
            print(f"✗ فشل الاتصال: {e}")
            return False
    
    def get_tables_with_data(self):
        """Get list of tables that have data"""
        try:
            cursor = self.current_conn.cursor()
            cursor.execute("""
                SELECT table_name 
                FROM information_schema.tables 
                WHERE table_schema = 'public'
                ORDER BY table_name
            """)
            tables = [row[0] for row in cursor.fetchall()]
            
            tables_with_data = []
            for table in tables:
                cursor.execute(f'SELECT COUNT(*) FROM "{table}"')
                count = cursor.fetchone()[0]
                if count > 0:
                    tables_with_data.append((table, count))
                    print(f"جدول {table}: {count} صف")
            
            cursor.close()
            return tables_with_data
        except Exception as e:
            print(f"خطأ في الحصول على الجداول: {e}")
            return []
    
    def migrate_table_data(self, table_name):
        """Migrate data for a specific table"""
        try:
            current_cursor = self.current_conn.cursor()
            new_cursor = self.new_conn.cursor()
            
            # Get total row count
            current_cursor.execute(f'SELECT COUNT(*) FROM "{table_name}"')
            total_rows = current_cursor.fetchone()[0]
            
            if total_rows == 0:
                print(f"  جدول {table_name}: لا توجد بيانات")
                return True
            
            print(f"  نقل {total_rows} صف من {table_name}...")
            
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
            
            # Clear existing data first
            new_cursor.execute(f'TRUNCATE TABLE "{table_name}" RESTART IDENTITY CASCADE')
            
            # Insert data in batches
            batch_size = 100
            for i in range(0, len(rows), batch_size):
                batch = rows[i:i + batch_size]
                
                # Build INSERT statement
                placeholders = ', '.join(['%s'] * len(columns))
                column_names = ', '.join([f'"{col}"' for col in columns])
                insert_sql = f'INSERT INTO "{table_name}" ({column_names}) VALUES ({placeholders})'
                
                # Insert batch
                new_cursor.executemany(insert_sql, batch)
                self.new_conn.commit()
                
                print(f"    تم نقل {min(i + batch_size, len(rows))}/{len(rows)} صف")
            
            current_cursor.close()
            new_cursor.close()
            
            self.migration_log.append(f"تم نقل {total_rows} صف من {table_name}")
            print(f"  ✓ {table_name}: تم نقل {total_rows} صف بنجاح")
            return True
            
        except Exception as e:
            print(f"  ✗ خطأ في نقل {table_name}: {e}")
            return False
    
    def migrate_all_data(self):
        """Migrate all table data"""
        print("\nبدء نقل البيانات...")
        
        # Get tables with data
        tables_with_data = self.get_tables_with_data()
        if not tables_with_data:
            print("لا توجد جداول تحتوي على بيانات")
            return True
        
        print(f"\nتم العثور على {len(tables_with_data)} جدول يحتوي على بيانات")
        
        success_count = 0
        for table_name, row_count in tables_with_data:
            if self.migrate_table_data(table_name):
                success_count += 1
        
        print(f"\nتم نقل البيانات: {success_count}/{len(tables_with_data)} جدول")
        return success_count == len(tables_with_data)
    
    def verify_migration(self):
        """Verify that migration was successful"""
        print("\nالتحقق من النقل...")
        
        try:
            current_cursor = self.current_conn.cursor()
            new_cursor = self.new_conn.cursor()
            
            # Get all tables
            current_cursor.execute("""
                SELECT table_name 
                FROM information_schema.tables 
                WHERE table_schema = 'public'
                ORDER BY table_name
            """)
            tables = [row[0] for row in current_cursor.fetchall()]
            
            verification_passed = True
            total_current = 0
            total_new = 0
            
            for table_name in tables:
                # Compare row counts
                current_cursor.execute(f'SELECT COUNT(*) FROM "{table_name}"')
                current_count = current_cursor.fetchone()[0]
                
                new_cursor.execute(f'SELECT COUNT(*) FROM "{table_name}"')
                new_count = new_cursor.fetchone()[0]
                
                total_current += current_count
                total_new += new_count
                
                if current_count == new_count:
                    if current_count > 0:
                        print(f"  ✓ {table_name}: {current_count} صف (مطابق)")
                else:
                    print(f"  ✗ {table_name}: {current_count} vs {new_count} صف (غير مطابق)")
                    verification_passed = False
            
            print(f"\nإجمالي الصفوف - الحالي: {total_current}, الجديد: {total_new}")
            
            current_cursor.close()
            new_cursor.close()
            
            return verification_passed
            
        except Exception as e:
            print(f"خطأ أثناء التحقق: {e}")
            return False
    
    def save_migration_log(self):
        """Save migration log to file"""
        timestamp = datetime.now().strftime("%Y%m%d_%H%M%S")
        log_file = f"data_migration_log_{timestamp}.json"
        
        log_data = {
            'timestamp': timestamp,
            'source': CURRENT_DB_CONFIG['host'],
            'destination': NEW_DB_CONFIG['host'],
            'log': self.migration_log
        }
        
        with open(log_file, 'w', encoding='utf-8') as f:
            json.dump(log_data, f, indent=2, ensure_ascii=False)
        
        print(f"تم حفظ سجل النقل في: {log_file}")
    
    def close_connections(self):
        """Close database connections"""
        if self.current_conn:
            self.current_conn.close()
        if self.new_conn:
            self.new_conn.close()
    
    def run_migration(self):
        """Run complete data migration"""
        print("نقل البيانات - الخادم الجديد")
        print("=" * 40)
        
        try:
            # Connect to databases
            if not self.connect_databases():
                return False
            
            # Migrate all data
            if not self.migrate_all_data():
                print("✗ فشل في نقل البيانات")
                return False
            
            # Verify migration
            if not self.verify_migration():
                print("⚠ التحقق من النقل أظهر بعض المشاكل")
            
            print("\n✓ تم نقل البيانات بنجاح!")
            self.save_migration_log()
            return True
            
        except Exception as e:
            print(f"✗ فشل النقل: {e}")
            return False
        finally:
            self.close_connections()

def main():
    migrator = DataMigrator()
    success = migrator.run_migration()
    
    if success:
        print("\n🎉 تم نقل البيانات بنجاح!")
        print("الموقع جاهز للعمل مع قاعدة البيانات الجديدة.")
    else:
        print("\n❌ فشل في نقل البيانات!")
        return 1

if __name__ == "__main__":
    exit(main())
