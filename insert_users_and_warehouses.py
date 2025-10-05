#!/usr/bin/env python3
"""
Insert users and link them to their warehouses
"""

import psycopg2
from psycopg2.extras import RealDictCursor

# Database connection string
DATABASE_URL = "postgresql://neondb_owner:npg_2lFIs9muKPon@ep-soft-band-adpktoh3-pooler.c-2.us-east-1.aws.neon.tech/mgkw?sslmode=require&channel_binding=require"

def insert_users_and_warehouses():
    """Insert users and link them to warehouses"""
    try:
        conn = psycopg2.connect(DATABASE_URL)
        cursor = conn.cursor()
        
        print("=== إدخال المستخدمين وربطهم بالمخازن ===")
        
        # First, check existing warehouses
        cursor.execute("SELECT id, name FROM warehouses ORDER BY id")
        warehouses = cursor.fetchall()
        
        print(f"المخازن الموجودة:")
        for warehouse in warehouses:
            print(f"  {warehouse[0]}: {warehouse[1]}")
        
        # Define users with their warehouse assignments
        users_data = [
            {
                'username': 'admin',
                'password': 'admin123',  # In real app, this should be hashed
                'full_name': 'مدير النظام',
                'email': 'admin@company.com',
                'phone': '01000000000',
                'role': 'admin',
                'warehouse_id': 1  # Main warehouse
            },
            {
                'username': 'warehouse1',
                'password': 'warehouse1',
                'full_name': 'مدير مخزن 1',
                'email': 'warehouse1@company.com',
                'phone': '01000000001',
                'role': 'warehouse_manager',
                'warehouse_id': 1
            },
            {
                'username': 'warehouse2',
                'password': 'warehouse2',
                'full_name': 'مدير مخزن 2',
                'email': 'warehouse2@company.com',
                'phone': '01000000002',
                'role': 'warehouse_manager',
                'warehouse_id': 2
            },
            {
                'username': 'warehouse3',
                'password': 'warehouse3',
                'full_name': 'مدير مخزن 3',
                'email': 'warehouse3@company.com',
                'phone': '01000000003',
                'role': 'warehouse_manager',
                'warehouse_id': 3
            },
            {
                'username': 'warehouse4',
                'password': 'warehouse4',
                'full_name': 'مدير مخزن 4',
                'email': 'warehouse4@company.com',
                'phone': '01000000004',
                'role': 'warehouse_manager',
                'warehouse_id': 4
            },
            {
                'username': 'warehouse5',
                'password': 'warehouse5',
                'full_name': 'مدير مخزن 5',
                'email': 'warehouse5@company.com',
                'phone': '01000000005',
                'role': 'warehouse_manager',
                'warehouse_id': 5
            },
            {
                'username': 'warehouse6',
                'password': 'warehouse6',
                'full_name': 'مدير مخزن 6',
                'email': 'warehouse6@company.com',
                'phone': '01000000006',
                'role': 'warehouse_manager',
                'warehouse_id': 6
            },
            {
                'username': 'warehouse7',
                'password': 'warehouse7',
                'full_name': 'مدير مخزن 7',
                'email': 'warehouse7@company.com',
                'phone': '01000000007',
                'role': 'warehouse_manager',
                'warehouse_id': 7
            },
            {
                'username': 'cashier',
                'password': 'cashier123',
                'full_name': 'أمين الصندوق',
                'email': 'cashier@company.com',
                'phone': '01000000008',
                'role': 'cashier',
                'warehouse_id': None  # Cashier doesn't need specific warehouse
            },
            {
                'username': 'sales',
                'password': 'sales123',
                'full_name': 'مندوب المبيعات',
                'email': 'sales@company.com',
                'phone': '01000000009',
                'role': 'sales',
                'warehouse_id': None  # Sales can access all warehouses
            }
        ]
        
        # Insert users
        print(f"\nإدخال {len(users_data)} مستخدم...")
        for user_data in users_data:
            try:
                cursor.execute("""
                    INSERT INTO users (username, password, full_name, email, phone, role)
                    VALUES (%s, %s, %s, %s, %s, %s)
                    RETURNING id
                """, (
                    user_data['username'],
                    user_data['password'],
                    user_data['full_name'],
                    user_data['email'],
                    user_data['phone'],
                    user_data['role']
                ))
                
                user_id = cursor.fetchone()[0]
                print(f"✅ تم إنشاء المستخدم: {user_data['full_name']} (ID: {user_id})")
                
                # Link user to warehouse if specified
                if user_data['warehouse_id']:
                    cursor.execute("""
                        UPDATE warehouses 
                        SET user_id = %s 
                        WHERE id = %s
                    """, (user_id, user_data['warehouse_id']))
                    print(f"  🔗 مرتبط بمخزن {user_data['warehouse_id']}")
                
            except Exception as e:
                print(f"❌ خطأ في إنشاء المستخدم {user_data['username']}: {e}")
        
        # Insert roles
        print(f"\nإدخال الأدوار...")
        roles_data = [
            {
                'name': 'admin',
                'display_name': 'مدير النظام',
                'description': 'صلاحيات كاملة على النظام',
                'permissions': '{"all": true}'
            },
            {
                'name': 'warehouse_manager',
                'display_name': 'مدير مخزن',
                'description': 'إدارة مخزن محدد',
                'permissions': '{"warehouse": true, "products": true, "inventory": true}'
            },
            {
                'name': 'cashier',
                'display_name': 'أمين الصندوق',
                'description': 'إدارة الصندوق والمعاملات المالية',
                'permissions': '{"cashbox": true, "transactions": true, "customers": true}'
            },
            {
                'name': 'sales',
                'display_name': 'مندوب المبيعات',
                'description': 'إدارة المبيعات والعملاء',
                'permissions': '{"sales": true, "customers": true, "lists": true}'
            }
        ]
        
        for role_data in roles_data:
            try:
                cursor.execute("""
                    INSERT INTO roles (name, display_name, description, permissions)
                    VALUES (%s, %s, %s, %s)
                """, (
                    role_data['name'],
                    role_data['display_name'],
                    role_data['description'],
                    role_data['permissions']
                ))
                print(f"✅ تم إنشاء الدور: {role_data['display_name']}")
            except Exception as e:
                print(f"❌ خطأ في إنشاء الدور {role_data['name']}: {e}")
        
        conn.commit()
        print("\n✅ تم إدخال المستخدمين والأدوار بنجاح")
        
        # Show final results
        print(f"\n=== النتائج النهائية ===")
        
        # Show users
        cursor.execute("SELECT id, username, full_name, role FROM users ORDER BY id")
        users = cursor.fetchall()
        print(f"المستخدمين ({len(users)}):")
        for user in users:
            print(f"  {user[0]}: {user[1]} - {user[2]} ({user[3]})")
        
        # Show warehouse assignments
        cursor.execute("""
            SELECT w.id, w.name, u.username, u.full_name 
            FROM warehouses w 
            LEFT JOIN users u ON w.user_id = u.id 
            ORDER BY w.id
        """)
        warehouse_assignments = cursor.fetchall()
        print(f"\nتخصيص المخازن:")
        for assignment in warehouse_assignments:
            if assignment[2]:
                print(f"  مخزن {assignment[0]} ({assignment[1]}): {assignment[2]} - {assignment[3]}")
            else:
                print(f"  مخزن {assignment[0]} ({assignment[1]}): غير مخصص")
        
        # Show roles
        cursor.execute("SELECT name, display_name, description FROM roles ORDER BY id")
        roles = cursor.fetchall()
        print(f"\nالأدوار ({len(roles)}):")
        for role in roles:
            print(f"  {role[0]}: {role[1]} - {role[2]}")
        
        conn.close()
        
    except Exception as e:
        print(f"خطأ في إدخال المستخدمين: {e}")

if __name__ == "__main__":
    insert_users_and_warehouses()
