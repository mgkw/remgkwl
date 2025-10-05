#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
تحليل البيانات المحلية وتطبيق نظام المخازن والمستخدمين
"""

import sqlite3
import pandas as pd
import json
import psycopg2
from datetime import datetime
import sys

class LocalDataAnalyzer:
    def __init__(self, local_db_path='inventory (2).db'):
        self.local_db_path = local_db_path
        self.conn_local = None
        self.conn_remote = None
        
    def connect_local(self):
        """الاتصال بقاعدة البيانات المحلية"""
        try:
            self.conn_local = sqlite3.connect(self.local_db_path)
            print("✅ تم الاتصال بقاعدة البيانات المحلية")
            return True
        except Exception as e:
            print(f"❌ خطأ في الاتصال المحلي: {e}")
            return False
    
    def connect_remote(self):
        """الاتصال بقاعدة البيانات المركزية"""
        try:
            # إعدادات قاعدة البيانات المركزية
            self.conn_remote = psycopg2.connect(
                host="ep-soft-band-adpktoh3-pooler.c-2.us-east-1.aws.neon.tech",
                database="mgkw",
                user="neondb_owner",
                password="npg_2lFIs9muKPon",
                sslmode="require"
            )
            print("✅ تم الاتصال بقاعدة البيانات المركزية")
            return True
        except Exception as e:
            print(f"❌ خطأ في الاتصال المركزي: {e}")
            return False
    
    def analyze_products(self):
        """تحليل المنتجات"""
        print("\n📦 تحليل المنتجات...")
        
        # جلب معلومات الجدول
        cursor = self.conn_local.execute("PRAGMA table_info(product)")
        columns_info = cursor.fetchall()
        
        print("حقول جدول المنتجات:")
        for col in columns_info:
            print(f"  - {col[1]} ({col[2]}) - Nullable: {not col[3]}")
        
        # إحصائيات المنتجات
        stats_query = """
        SELECT 
            COUNT(*) as total_products,
            COUNT(DISTINCT created_by) as unique_users,
            COUNT(CASE WHEN custom_price IS NOT NULL AND custom_price != '' THEN 1 END) as with_custom_price,
            AVG(purchase_price) as avg_purchase_price,
            AVG(selling_price) as avg_selling_price,
            MIN(purchase_price) as min_purchase_price,
            MAX(purchase_price) as max_purchase_price
        FROM product
        """
        
        stats = self.conn_local.execute(stats_query).fetchone()
        print(f"\n📊 إحصائيات المنتجات:")
        print(f"  - إجمالي المنتجات: {stats[0]}")
        print(f"  - عدد المستخدمين: {stats[1]}")
        print(f"  - منتجات بأسعار مخصصة: {stats[2]}")
        print(f"  - متوسط سعر الشراء: {stats[3]:.2f}")
        print(f"  - متوسط سعر البيع: {stats[4]:.2f}")
        
        return stats
    
    def analyze_users(self):
        """تحليل المستخدمين"""
        print("\n👥 تحليل المستخدمين...")
        
        # توزيع المنتجات حسب المستخدمين
        user_products_query = """
        SELECT 
            created_by,
            COUNT(*) as product_count,
            AVG(purchase_price) as avg_purchase,
            AVG(selling_price) as avg_selling,
            MIN(purchase_price) as min_price,
            MAX(purchase_price) as max_price
        FROM product 
        GROUP BY created_by 
        ORDER BY product_count DESC
        """
        
        user_stats = pd.read_sql_query(user_products_query, self.conn_local)
        print("توزيع المنتجات حسب المستخدمين:")
        print(user_stats.to_string(index=False))
        
        return user_stats
    
    def analyze_warehouses(self):
        """تحليل المخازن"""
        print("\n🏪 تحليل المخازن...")
        
        try:
            # تحليل جدول المخازن
            df_warehouses = pd.read_sql_query("SELECT * FROM warehouse", self.conn_local)
            print("المخازن:")
            print(df_warehouses.to_string())
            
            # تحليل المنتجات حسب المخزن
            warehouse_products_query = """
            SELECT 
                w.name as warehouse_name,
                COUNT(p.id) as product_count,
                AVG(p.purchase_price) as avg_purchase,
                AVG(p.selling_price) as avg_selling
            FROM warehouse w
            LEFT JOIN product p ON w.id = p.warehouse_id
            GROUP BY w.id, w.name
            ORDER BY product_count DESC
            """
            
            warehouse_stats = pd.read_sql_query(warehouse_products_query, self.conn_local)
            print("\nالمنتجات حسب المخزن:")
            print(warehouse_stats.to_string(index=False))
            
            return warehouse_stats
            
        except Exception as e:
            print(f"⚠️ لا يوجد جدول مخازن أو خطأ: {e}")
            return None
    
    def get_remote_users(self):
        """جلب المستخدمين من قاعدة البيانات المركزية"""
        print("\n👤 جلب المستخدمين من قاعدة البيانات المركزية...")
        
        try:
            query = "SELECT id, username, full_name FROM users ORDER BY id"
            df_users = pd.read_sql_query(query, self.conn_remote)
            print("المستخدمين المتاحين:")
            print(df_users.to_string(index=False))
            return df_users
        except Exception as e:
            print(f"❌ خطأ في جلب المستخدمين: {e}")
            return None
    
    def create_warehouses_for_users(self):
        """إنشاء مخازن للمستخدمين"""
        print("\n🏪 إنشاء مخازن للمستخدمين...")
        
        try:
            # جلب المستخدمين
            users = self.get_remote_users()
            if users is None:
                return False
            
            # إنشاء مخازن للمستخدمين
            cursor = self.conn_remote.cursor()
            
            for _, user in users.iterrows():
                warehouse_name = f"مخزن {user['full_name']}"
                
                # التحقق من وجود المخزن
                check_query = "SELECT id FROM warehouses WHERE user_id = %s"
                cursor.execute(check_query, (user['id'],))
                existing = cursor.fetchone()
                
                if not existing:
                    # إنشاء المخزن
                    insert_query = """
                    INSERT INTO warehouses (name, user_id, location, created_at)
                    VALUES (%s, %s, %s, %s)
                    RETURNING id
                    """
                    cursor.execute(insert_query, (
                        warehouse_name,
                        user['id'],
                        f"موقع {user['full_name']}",
                        datetime.now()
                    ))
                    warehouse_id = cursor.fetchone()[0]
                    print(f"✅ تم إنشاء مخزن: {warehouse_name} (ID: {warehouse_id})")
                else:
                    print(f"ℹ️ المخزن موجود مسبقاً: {warehouse_name}")
            
            self.conn_remote.commit()
            return True
            
        except Exception as e:
            print(f"❌ خطأ في إنشاء المخازن: {e}")
            self.conn_remote.rollback()
            return False
    
    def migrate_products(self):
        """ترحيل المنتجات"""
        print("\n📦 ترحيل المنتجات...")
        
        try:
            # جلب المنتجات من قاعدة البيانات المحلية
            products_query = "SELECT * FROM product ORDER BY id"
            df_products = pd.read_sql_query(products_query, self.conn_local)
            
            print(f"عدد المنتجات المراد ترحيلها: {len(df_products)}")
            
            # جلب المستخدمين والمخازن
            users = self.get_remote_users()
            if users is None:
                return False
            
            # جلب المخازن
            warehouses_query = "SELECT id, user_id, name FROM warehouses"
            df_warehouses = pd.read_sql_query(warehouses_query, self.conn_remote)
            
            cursor = self.conn_remote.cursor()
            
            stats = {
                'migrated': 0,
                'errors': 0,
                'user_products': 0,
                'global_products': 0
            }
            
            for _, product in df_products.iterrows():
                try:
                    # تحديد نوع المنتج
                    is_global = False
                    warehouse_id = None
                    user_id = None
                    
                    # البحث عن المستخدم المقابل
                    if product['created_by'] in users['id'].values:
                        user_id = product['created_by']
                        # البحث عن مخزن المستخدم
                        user_warehouse = df_warehouses[df_warehouses['user_id'] == user_id]
                        if not user_warehouse.empty:
                            warehouse_id = user_warehouse.iloc[0]['id']
                    else:
                        # منتج عام
                        is_global = True
                    
                    # إدراج المنتج
                    insert_query = """
                    INSERT INTO products (
                        name, description, purchase_price, selling_price,
                        quantity, min_quantity, category, barcode,
                        is_global, user_id, warehouse_id, created_by, created_at, updated_at
                    ) VALUES (%s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s)
                    """
                    
                    cursor.execute(insert_query, (
                        product['name'],
                        product['description'] or '',
                        float(product['purchase_price']),
                        float(product['selling_price']),
                        int(product.get('quantity', 0)),
                        int(product['min_quantity'] or 0),
                        '',  # category
                        None,  # barcode
                        is_global,
                        int(user_id) if user_id else None,
                        int(warehouse_id) if warehouse_id else None,
                        int(product['created_by']),
                        product['created_at'] or datetime.now(),
                        datetime.now()
                    ))
                    
                    if is_global:
                        stats['global_products'] += 1
                    else:
                        stats['user_products'] += 1
                        stats['user_products'] += 1
                    
                    stats['migrated'] += 1
                    
                    if stats['migrated'] % 100 == 0:
                        print(f"تم ترحيل {stats['migrated']} منتج...")
                
                except Exception as e:
                    print(f"❌ خطأ في ترحيل المنتج {product['name']}: {e}")
                    stats['errors'] += 1
            
            self.conn_remote.commit()
            
            print(f"\n📊 إحصائيات الترحيل:")
            print(f"  - تم ترحيل: {stats['migrated']} منتج")
            print(f"  - منتجات خاصة: {stats['user_products']}")
            print(f"  - منتجات عامة: {stats['global_products']}")
            print(f"  - أخطاء: {stats['errors']}")
            
            return True
            
        except Exception as e:
            print(f"❌ خطأ في ترحيل المنتجات: {e}")
            self.conn_remote.rollback()
            return False
    
    def create_warehouse_tables(self):
        """إنشاء جداول المخازن"""
        print("\n🔧 إنشاء جداول المخازن...")
        
        try:
            # إعادة بدء الـ connection
            if self.conn_remote:
                self.conn_remote.close()
            self.conn_remote = psycopg2.connect(
                host="ep-soft-band-adpktoh3-pooler.c-2.us-east-1.aws.neon.tech",
                database="mgkw",
                user="neondb_owner",
                password="npg_2lFIs9muKPon",
                sslmode="require"
            )
            
            cursor = self.conn_remote.cursor()
            
            # إنشاء جدول المخازن
            create_warehouses_table = """
            CREATE TABLE IF NOT EXISTS warehouses (
                id SERIAL PRIMARY KEY,
                name VARCHAR(200) NOT NULL,
                user_id INTEGER REFERENCES users(id) ON DELETE CASCADE,
                location VARCHAR(200),
                description TEXT,
                is_active BOOLEAN DEFAULT true,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
            """
            cursor.execute(create_warehouses_table)
            
            # إضافة عمود warehouse_id إلى جدول المنتجات
            try:
                cursor.execute("ALTER TABLE products ADD COLUMN warehouse_id INTEGER REFERENCES warehouses(id)")
                print("✅ تم إضافة عمود warehouse_id إلى جدول المنتجات")
            except:
                print("ℹ️ عمود warehouse_id موجود مسبقاً")
            
            # إنشاء فهارس
            indexes = [
                "CREATE INDEX IF NOT EXISTS idx_warehouses_user_id ON warehouses(user_id)",
                "CREATE INDEX IF NOT EXISTS idx_products_warehouse_id ON products(warehouse_id)"
            ]
            
            for index in indexes:
                try:
                    cursor.execute(index)
                except:
                    pass  # تجاهل أخطاء الفهارس الموجودة
            
            self.conn_remote.commit()
            print("✅ تم إنشاء جداول المخازن بنجاح")
            return True
            
        except Exception as e:
            print(f"❌ خطأ في إنشاء جداول المخازن: {e}")
            if self.conn_remote:
                self.conn_remote.rollback()
            return False
    
    def run_full_analysis_and_migration(self):
        """تشغيل التحليل والترحيل الكامل"""
        print("🚀 بدء التحليل والترحيل الكامل...")
        print("=" * 50)
        
        # الاتصال بقاعدة البيانات المحلية
        if not self.connect_local():
            return False
        
        # الاتصال بقاعدة البيانات المركزية
        if not self.connect_remote():
            return False
        
        try:
            # 1. تحليل البيانات المحلية
            print("\n🔍 المرحلة 1: تحليل البيانات المحلية")
            product_stats = self.analyze_products()
            user_stats = self.analyze_users()
            warehouse_stats = self.analyze_warehouses()
            
            # 2. إنشاء جداول المخازن
            print("\n🔧 المرحلة 2: إنشاء جداول المخازن")
            if not self.create_warehouse_tables():
                return False
            
            # 3. إنشاء مخازن للمستخدمين
            print("\n🏪 المرحلة 3: إنشاء مخازن للمستخدمين")
            if not self.create_warehouses_for_users():
                return False
            
            # 4. ترحيل المنتجات
            print("\n📦 المرحلة 4: ترحيل المنتجات")
            if not self.migrate_products():
                return False
            
            print("\n🎉 تم الانتهاء من التحليل والترحيل بنجاح!")
            return True
            
        except Exception as e:
            print(f"❌ خطأ عام: {e}")
            return False
        
        finally:
            if self.conn_local:
                self.conn_local.close()
            if self.conn_remote:
                self.conn_remote.close()

def main():
    """الدالة الرئيسية"""
    print("🐍 نظام تحليل وترحيل البيانات المحلية")
    print("=" * 50)
    
    analyzer = LocalDataAnalyzer()
    
    if len(sys.argv) > 1 and sys.argv[1] == '--analyze-only':
        # تحليل فقط
        if analyzer.connect_local():
            analyzer.analyze_products()
            analyzer.analyze_users()
            analyzer.analyze_warehouses()
    else:
        # تحليل وترحيل كامل
        analyzer.run_full_analysis_and_migration()

if __name__ == "__main__":
    main()
