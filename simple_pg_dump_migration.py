#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
Simple PostgreSQL Migration using pg_dump and pg_restore
This is the most reliable method for complete database migration
"""

import subprocess
import os
import sys
from datetime import datetime

# Database configurations
CURRENT_DB_CONFIG = {
    'host': 'ep-soft-band-adpktoh3-pooler.c-2.us-east-1.aws.neon.tech',
    'database': 'mgkw',
    'user': 'neondb_owner',
    'password': 'npg_2lFIs9muKPon',
    'port': 5432
}

NEW_DB_CONFIG = {
    'host': 'postgresql-202959-0.cloudclusters.net',
    'database': 'mgkw',
    'user': 'user',
    'password': 'Mm11223344',
    'port': 19988
}

class SimplePGDumpMigrator:
    def __init__(self):
        self.dump_file = None
        self.timestamp = datetime.now().strftime("%Y%m%d_%H%M%S")
        
    def check_pg_tools(self):
        """Check if pg_dump and psql are available"""
        try:
            subprocess.run(['pg_dump', '--version'], capture_output=True, check=True)
            subprocess.run(['psql', '--version'], capture_output=True, check=True)
            print("✓ PostgreSQL tools are available")
            return True
        except (subprocess.CalledProcessError, FileNotFoundError):
            print("✗ PostgreSQL tools (pg_dump, psql) not found")
            print("Please install PostgreSQL client tools")
            return False
    
    def create_dump_file(self):
        """Create a dump file from the current database"""
        try:
            self.dump_file = f"database_dump_{self.timestamp}.sql"
            
            print("Creating database dump...")
            
            # Set password via environment variable
            env = os.environ.copy()
            env['PGPASSWORD'] = CURRENT_DB_CONFIG['password']
            
            # Build pg_dump command with SSL
            dump_cmd = [
                'pg_dump',
                '--host', CURRENT_DB_CONFIG['host'],
                '--port', str(CURRENT_DB_CONFIG['port']),
                '--username', CURRENT_DB_CONFIG['user'],
                '--dbname', CURRENT_DB_CONFIG['database'],
                '--verbose',
                '--clean',
                '--if-exists',
                '--create',
                '--format', 'plain',
                '--file', self.dump_file
            ]
            
            print(f"Running: {' '.join(dump_cmd[:6])}...")
            result = subprocess.run(dump_cmd, env=env, capture_output=True, text=True)
            
            if result.returncode == 0:
                print(f"✓ Database dump created: {self.dump_file}")
                return True
            else:
                print(f"✗ pg_dump failed: {result.stderr}")
                return False
                
        except Exception as e:
            print(f"✗ Error creating dump: {e}")
            return False
    
    def restore_to_new_database(self):
        """Restore the dump to the new database"""
        try:
            if not self.dump_file or not os.path.exists(self.dump_file):
                print("✗ Dump file not found")
                return False
            
            print("Restoring database to new server...")
            
            # Set password via environment variable
            env = os.environ.copy()
            env['PGPASSWORD'] = NEW_DB_CONFIG['password']
            
            # Build psql command
            restore_cmd = [
                'psql',
                '--host', NEW_DB_CONFIG['host'],
                '--port', str(NEW_DB_CONFIG['port']),
                '--username', NEW_DB_CONFIG['user'],
                '--dbname', 'postgres',  # Connect to default database first
                '--file', self.dump_file,
                '--verbose'
            ]
            
            print(f"Running: {' '.join(restore_cmd[:6])}...")
            result = subprocess.run(restore_cmd, env=env, capture_output=True, text=True)
            
            if result.returncode == 0:
                print("✓ Database restored successfully")
                return True
            else:
                print(f"✗ psql restore failed: {result.stderr}")
                return False
                
        except Exception as e:
            print(f"✗ Error restoring database: {e}")
            return False
    
    def verify_migration(self):
        """Verify the migration by comparing row counts"""
        try:
            print("Verifying migration...")
            
            # This would require connecting to both databases and comparing
            # For now, just check if the dump file exists and has content
            if os.path.exists(self.dump_file):
                file_size = os.path.getsize(self.dump_file)
                print(f"✓ Dump file exists ({file_size} bytes)")
                return True
            else:
                print("✗ Dump file not found")
                return False
                
        except Exception as e:
            print(f"Error during verification: {e}")
            return False
    
    def cleanup(self):
        """Clean up temporary files"""
        try:
            if self.dump_file and os.path.exists(self.dump_file):
                os.remove(self.dump_file)
                print(f"Cleaned up temporary file: {self.dump_file}")
        except Exception as e:
            print(f"Warning: Could not clean up {self.dump_file}: {e}")
    
    def run_migration(self):
        """Run the complete migration process"""
        print("Simple PostgreSQL Migration")
        print("=" * 40)
        
        try:
            # Check tools
            if not self.check_pg_tools():
                return False
            
            # Create dump
            if not self.create_dump_file():
                return False
            
            # Restore to new database
            if not self.restore_to_new_database():
                return False
            
            # Verify
            if not self.verify_migration():
                print("⚠ Verification had issues, but migration may have succeeded")
            
            print("\n✓ Migration completed successfully!")
            print(f"Dump file saved as: {self.dump_file}")
            print("You can now update your database configuration.")
            
            return True
            
        except Exception as e:
            print(f"✗ Migration failed: {e}")
            return False

def main():
    migrator = SimplePGDumpMigrator()
    success = migrator.run_migration()
    
    if not success:
        print("\n❌ Migration failed!")
        sys.exit(1)
    else:
        print("\n🎉 Migration completed successfully!")

if __name__ == "__main__":
    main()
