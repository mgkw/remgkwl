#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
سكريبت للتحقق من المنتجات في PostgreSQL مع الاستعلامات الصحيحة
"""

import psycopg2
from typing import Dict, List, Any, Optional

class PostgreSQLProductsChecker:
    def __init__(self):
        # إعدادات قاعدة البيانات PostgreSQL
        self.pg_config = {
            'host': 'postgresql-202959-0.cloudclusters.net',
            'port': '19988',
            'database': 'mgkw',
            'user': 'user',
            'password': 'Mm11223344'
        }
    
    def check_products_structure(self):
        """فحص هيكل جدول المنتجات"""
        try:
            conn = psycopg2.connect(**self.pg_config)
            cursor = conn.cursor()
            
            # فحص الأعمدة الموجودة
            cursor.execute("""
                SELECT column_name, data_type, is_nullable, column_default
                FROM information_schema.columns 
                WHERE table_name = 'products'
                ORDER BY ordinal_position
            """)
            columns = cursor.fetchall()
            
            print("📋 أعمدة جدول products في PostgreSQL:")
            for col in columns:
                nullable = "NULL" if col[2] == 'YES' else "NOT NULL"
                default = f" DEFAULT {col[3]}" if col[3] else ""
                print(f"   {col[0]} ({col[1]}) - {nullable}{default}")
            
            conn.close()
            return True
            
        except psycopg2.Error as e:
            print(f"❌ خطأ في فحص الهيكل: {e}")
            return False
    
    def get_unspecialized_products(self) -> List[Dict[str, Any]]:
        """الحصول على المنتجات غير المخصصة"""
        try:
            conn = psycopg2.connect(**self.pg_config)
            cursor = conn.cursor()
            
            # استعلام محسن للمنتجات غير المخصصة
            query = """
            SELECT 
                id, name, category, description, is_active,
                created_at, updated_at, created_by, updated_by,
                purchase_price, selling_price, is_unspecialized,
                is_warehouse_created, is_global, user_id,
                quantity, min_quantity, barcode
            FROM products 
            WHERE is_unspecialized = true
            ORDER BY name
            LIMIT 20
            """
            
            cursor.execute(query)
            columns = [desc[0] for desc in cursor.description]
            products = []
            
            for row in cursor.fetchall():
                product = dict(zip(columns, row))
                products.append(product)
            
            conn.close()
            return products
            
        except psycopg2.Error as e:
            print(f"❌ خطأ في الحصول على المنتجات: {e}")
            return []
    
    def get_all_products(self) -> List[Dict[str, Any]]:
        """الحصول على جميع المنتجات"""
        try:
            conn = psycopg2.connect(**self.pg_config)
            cursor = conn.cursor()
            
            query = """
            SELECT 
                id, name, category, description, is_active,
                created_at, updated_at, created_by, updated_by,
                purchase_price, selling_price, is_unspecialized,
                is_warehouse_created, is_global, user_id,
                quantity, min_quantity, barcode
            FROM products 
            ORDER BY name
            LIMIT 20
            """
            
            cursor.execute(query)
            columns = [desc[0] for desc in cursor.description]
            products = []
            
            for row in cursor.fetchall():
                product = dict(zip(columns, row))
                products.append(product)
            
            conn.close()
            return products
            
        except psycopg2.Error as e:
            print(f"❌ خطأ في الحصول على جميع المنتجات: {e}")
            return []
    
    def get_products_statistics(self):
        """الحصول على إحصائيات المنتجات"""
        try:
            conn = psycopg2.connect(**self.pg_config)
            cursor = conn.cursor()
            
            # إحصائيات عامة
            cursor.execute("SELECT COUNT(*) FROM products")
            total_products = cursor.fetchone()[0]
            
            cursor.execute("SELECT COUNT(*) FROM products WHERE is_unspecialized = true")
            unspecified_products = cursor.fetchone()[0]
            
            cursor.execute("SELECT COUNT(*) FROM products WHERE is_warehouse_created = true")
            warehouse_products = cursor.fetchone()[0]
            
            cursor.execute("SELECT COUNT(*) FROM products WHERE is_global = true")
            global_products = cursor.fetchone()[0]
            
            print(f"\n📊 إحصائيات المنتجات في PostgreSQL:")
            print(f"   إجمالي المنتجات: {total_products}")
            print(f"   المنتجات غير المخصصة: {unspecified_products}")
            print(f"   المنتجات المخصصة للمخزن: {warehouse_products}")
            print(f"   المنتجات العامة: {global_products}")
            
            # إحصائيات الأسعار
            cursor.execute("""
                SELECT 
                    COUNT(*) as count,
                    MIN(purchase_price) as min_price,
                    MAX(purchase_price) as max_price,
                    AVG(purchase_price) as avg_price
                FROM products 
                WHERE purchase_price IS NOT NULL AND purchase_price > 0
            """)
            price_stats = cursor.fetchone()
            
            if price_stats[0] > 0:
                print(f"\n💰 إحصائيات الأسعار:")
                print(f"   عدد المنتجات مع أسعار: {price_stats[0]}")
                print(f"   أقل سعر: {price_stats[1]:,.2f}")
                print(f"   أعلى سعر: {price_stats[2]:,.2f}")
                print(f"   متوسط السعر: {price_stats[3]:,.2f}")
            
            conn.close()
            return True
            
        except psycopg2.Error as e:
            print(f"❌ خطأ في الحصول على الإحصائيات: {e}")
            return False
    
    def display_product_details(self, products: List[Dict[str, Any]], title: str):
        """عرض تفاصيل المنتجات"""
        if not products:
            print(f"\n❌ لا توجد منتجات في {title}")
            return
        
        print(f"\n📋 {title} ({len(products)} منتج):")
        print("=" * 80)
        
        for i, product in enumerate(products[:5], 1):  # أول 5 منتجات
            print(f"\n{i}. {product.get('name', 'غير محدد')}")
            print(f"   ID: {product.get('id', 'غير محدد')}")
            print(f"   سعر الشراء: {product.get('purchase_price', 'غير محدد')}")
            print(f"   سعر البيع: {product.get('selling_price', 'غير محدد')}")
            print(f"   غير مخصص: {product.get('is_unspecialized', 'غير محدد')}")
            print(f"   مخصص للمخزن: {product.get('is_warehouse_created', 'غير محدد')}")
            print(f"   عام: {product.get('is_global', 'غير محدد')}")
            print(f"   المستخدم: {product.get('user_id', 'غير محدد')}")
            print(f"   الكمية: {product.get('quantity', 'غير محدد')}")
            print(f"   الحد الأدنى: {product.get('min_quantity', 'غير محدد')}")
            print(f"   الباركود: {product.get('barcode', 'غير محدد')}")
            print(f"   النشط: {product.get('is_active', 'غير محدد')}")
            print(f"   تاريخ الإنشاء: {product.get('created_at', 'غير محدد')}")
            print(f"   تاريخ التحديث: {product.get('updated_at', 'غير محدد')}")
    
    def run_comprehensive_check(self):
        """تشغيل فحص شامل"""
        print("🔍 فحص شامل للمنتجات في PostgreSQL")
        print("=" * 60)
        
        # فحص الهيكل
        print("\n🔍 فحص هيكل قاعدة البيانات...")
        self.check_products_structure()
        
        # الحصول على الإحصائيات
        print("\n📊 جاري الحصول على الإحصائيات...")
        self.get_products_statistics()
        
        # الحصول على المنتجات غير المخصصة
        print("\n📱 جاري الحصول على المنتجات غير المخصصة...")
        unspecified_products = self.get_unspecialized_products()
        self.display_product_details(unspecified_products, "المنتجات غير المخصصة")
        
        # الحصول على جميع المنتجات
        print("\n📦 جاري الحصول على جميع المنتجات...")
        all_products = self.get_all_products()
        self.display_product_details(all_products, "جميع المنتجات")
        
        print(f"\n✅ تم الانتهاء من الفحص الشامل!")

def main():
    """الدالة الرئيسية"""
    checker = PostgreSQLProductsChecker()
    checker.run_comprehensive_check()

if __name__ == "__main__":
    main()
