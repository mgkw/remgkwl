#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
سكريبت للتحقق من استعلامات المنتجات وعرض جميع الحقول
"""

import sqlite3
import psycopg2
import json
from typing import Dict, List, Any, Optional

class ProductsAPIChecker:
    def __init__(self, local_db_path: str):
        self.local_db_path = local_db_path
        
        # إعدادات قاعدة البيانات PostgreSQL
        self.pg_config = {
            'host': 'postgresql-202959-0.cloudclusters.net',
            'port': '19988',
            'database': 'mgkw',
            'user': 'user',
            'password': 'Mm11223344'
        }
    
    def check_local_database_structure(self):
        """فحص هيكل قاعدة البيانات المحلية"""
        print("🔍 فحص هيكل قاعدة البيانات المحلية...")
        
        try:
            conn = sqlite3.connect(self.local_db_path)
            cursor = conn.cursor()
            
            # فحص جدول المنتجات
            cursor.execute("PRAGMA table_info(product)")
            columns = cursor.fetchall()
            
            print(f"\n📋 أعمدة جدول product في قاعدة البيانات المحلية:")
            for col in columns:
                print(f"   {col[1]} ({col[2]}) - {'NOT NULL' if col[3] else 'NULL'}")
            
            # فحص البيانات
            cursor.execute("SELECT COUNT(*) FROM product")
            total_products = cursor.fetchone()[0]
            
            cursor.execute("SELECT COUNT(*) FROM product WHERE warehouse_id IS NULL")
            unspecified_products = cursor.fetchone()[0]
            
            cursor.execute("SELECT COUNT(*) FROM product WHERE warehouse_id IS NOT NULL")
            specified_products = cursor.fetchone()[0]
            
            print(f"\n📊 إحصائيات قاعدة البيانات المحلية:")
            print(f"   إجمالي المنتجات: {total_products}")
            print(f"   المنتجات غير المخصصة: {unspecified_products}")
            print(f"   المنتجات المخصصة: {specified_products}")
            
            conn.close()
            return True
            
        except sqlite3.Error as e:
            print(f"❌ خطأ في قاعدة البيانات المحلية: {e}")
            return False
    
    def check_postgresql_structure(self):
        """فحص هيكل قاعدة البيانات PostgreSQL"""
        print("\n🔍 فحص هيكل قاعدة البيانات PostgreSQL...")
        
        try:
            conn = psycopg2.connect(**self.pg_config)
            cursor = conn.cursor()
            
            # فحص وجود الجداول
            cursor.execute("""
                SELECT table_name 
                FROM information_schema.tables 
                WHERE table_schema = 'public' 
                AND table_name IN ('products', 'product', 'warehouses', 'users')
                ORDER BY table_name
            """)
            tables = cursor.fetchall()
            
            print(f"\n📋 الجداول الموجودة في PostgreSQL:")
            for table in tables:
                print(f"   ✅ {table[0]}")
            
            # فحص جدول المنتجات إذا كان موجوداً
            if any('products' in table for table in tables):
                cursor.execute("""
                    SELECT column_name, data_type, is_nullable
                    FROM information_schema.columns 
                    WHERE table_name = 'products'
                    ORDER BY ordinal_position
                """)
                columns = cursor.fetchall()
                
                print(f"\n📋 أعمدة جدول products في PostgreSQL:")
                for col in columns:
                    print(f"   {col[0]} ({col[1]}) - {'NULL' if col[2] == 'YES' else 'NOT NULL'}")
            
            conn.close()
            return True
            
        except psycopg2.Error as e:
            print(f"❌ خطأ في قاعدة البيانات PostgreSQL: {e}")
            return False
    
    def get_unspecified_products_local(self) -> List[Dict[str, Any]]:
        """الحصول على المنتجات غير المخصصة من قاعدة البيانات المحلية"""
        try:
            conn = sqlite3.connect(self.local_db_path)
            cursor = conn.cursor()
            
            query = """
            SELECT 
                id, name, description, purchase_price, selling_price, 
                profit_margin, min_quantity, created_at, updated_at,
                warehouse_id, created_by, is_warehouse_created
            FROM product 
            WHERE warehouse_id IS NULL
            ORDER BY name
            LIMIT 10
            """
            
            cursor.execute(query)
            columns = [description[0] for description in cursor.description]
            products = []
            
            for row in cursor.fetchall():
                product = dict(zip(columns, row))
                products.append(product)
            
            conn.close()
            return products
            
        except sqlite3.Error as e:
            print(f"❌ خطأ في قاعدة البيانات المحلية: {e}")
            return []
    
    def get_unspecified_products_postgresql(self) -> List[Dict[str, Any]]:
        """الحصول على المنتجات غير المخصصة من PostgreSQL"""
        try:
            conn = psycopg2.connect(**self.pg_config)
            cursor = conn.cursor()
            
            # محاولة استعلامات مختلفة
            queries = [
                # استعلام 1: جدول products
                """
                SELECT 
                    id, name, description, purchase_price, selling_price, 
                    profit_margin, min_quantity, created_at, updated_at,
                    warehouse_id, created_by, is_warehouse_created
                FROM products 
                WHERE warehouse_id IS NULL
                ORDER BY name
                LIMIT 10
                """,
                # استعلام 2: جدول product
                """
                SELECT 
                    id, name, description, purchase_price, selling_price, 
                    profit_margin, min_quantity, created_at, updated_at,
                    warehouse_id, created_by, is_warehouse_created
                FROM product 
                WHERE warehouse_id IS NULL
                ORDER BY name
                LIMIT 10
                """,
                # استعلام 3: مع is_unspecialized
                """
                SELECT 
                    id, name, description, purchase_price, selling_price, 
                    profit_margin, min_quantity, created_at, updated_at,
                    warehouse_id, created_by, is_warehouse_created
                FROM products 
                WHERE is_unspecialized = true
                ORDER BY name
                LIMIT 10
                """
            ]
            
            for i, query in enumerate(queries, 1):
                try:
                    print(f"\n🔄 محاولة الاستعلام {i}...")
                    cursor.execute(query)
                    columns = [desc[0] for desc in cursor.description]
                    products = []
                    
                    for row in cursor.fetchall():
                        product = dict(zip(columns, row))
                        products.append(product)
                    
                    print(f"✅ نجح الاستعلام {i} - تم العثور على {len(products)} منتج")
                    conn.close()
                    return products
                    
                except psycopg2.Error as e:
                    print(f"❌ فشل الاستعلام {i}: {e}")
                    continue
            
            conn.close()
            return []
            
        except psycopg2.Error as e:
            print(f"❌ خطأ في قاعدة البيانات PostgreSQL: {e}")
            return []
    
    def compare_products_data(self, local_products: List[Dict], pg_products: List[Dict]):
        """مقارنة بيانات المنتجات"""
        print(f"\n🔄 مقارنة البيانات:")
        print(f"   قاعدة البيانات المحلية: {len(local_products)} منتج")
        print(f"   PostgreSQL: {len(pg_products)} منتج")
        
        if local_products and pg_products:
            # مقارنة أول منتج كمثال
            local_first = local_products[0]
            pg_first = pg_products[0]
            
            print(f"\n📦 مقارنة أول منتج:")
            print(f"   المحلي: {local_first.get('name', 'غير محدد')}")
            print(f"   PostgreSQL: {pg_first.get('name', 'غير محدد')}")
            
            # مقارنة الأسعار
            local_price = local_first.get('purchase_price', 0)
            pg_price = pg_first.get('purchase_price', 0)
            
            print(f"   سعر الشراء المحلي: {local_price}")
            print(f"   سعر الشراء PostgreSQL: {pg_price}")
            print(f"   الفرق: {abs(local_price - pg_price):.2f}")
    
    def display_product_fields(self, products: List[Dict], source: str):
        """عرض جميع حقول المنتجات"""
        if not products:
            print(f"\n❌ لا توجد منتجات في {source}")
            return
        
        print(f"\n📋 حقول المنتجات في {source}:")
        print("=" * 60)
        
        # عرض أول منتج مع جميع الحقول
        first_product = products[0]
        for field, value in first_product.items():
            print(f"   {field}: {value}")
        
        print(f"\n📊 إحصائيات {source}:")
        print(f"   إجمالي المنتجات: {len(products)}")
        
        # تحليل الأسعار
        prices = [p.get('purchase_price', 0) for p in products if p.get('purchase_price')]
        if prices:
            print(f"   أقل سعر: {min(prices):,.2f}")
            print(f"   أعلى سعر: {max(prices):,.2f}")
            print(f"   متوسط السعر: {sum(prices)/len(prices):,.2f}")
    
    def run_full_check(self):
        """تشغيل فحص شامل"""
        print("🔍 فحص شامل لاستعلامات المنتجات")
        print("=" * 60)
        
        # فحص هيكل قواعد البيانات
        self.check_local_database_structure()
        self.check_postgresql_structure()
        
        # الحصول على المنتجات غير المخصصة
        print(f"\n📱 جاري الحصول على المنتجات غير المخصصة من قاعدة البيانات المحلية...")
        local_products = self.get_unspecified_products_local()
        self.display_product_fields(local_products, "قاعدة البيانات المحلية")
        
        print(f"\n🐘 جاري الحصول على المنتجات غير المخصصة من PostgreSQL...")
        pg_products = self.get_unspecified_products_postgresql()
        self.display_product_fields(pg_products, "PostgreSQL")
        
        # مقارنة البيانات
        self.compare_products_data(local_products, pg_products)
        
        print(f"\n✅ تم الانتهاء من الفحص الشامل!")

def main():
    """الدالة الرئيسية"""
    local_db = "/Users/mac/Desktop/ndb 4/inventory (2).db"
    
    checker = ProductsAPIChecker(local_db)
    checker.run_full_check()

if __name__ == "__main__":
    main()
