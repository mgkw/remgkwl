#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
سكريبت لتحديث الأسعار في PostgreSQL لتتم المطابقة مع قاعدة البيانات المحلية
"""

import sqlite3
import psycopg2
import json
from typing import Dict, List, Any, Optional

class PostgreSQLPriceUpdater:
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
    
    def get_local_products(self) -> List[Dict[str, Any]]:
        """الحصول على المنتجات من قاعدة البيانات المحلية"""
        try:
            conn = sqlite3.connect(self.local_db_path)
            cursor = conn.cursor()
            
            query = """
            SELECT 
                id, name, purchase_price, selling_price, profit_margin,
                created_at, updated_at
            FROM product 
            WHERE warehouse_id IS NULL
            ORDER BY name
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
    
    def get_postgresql_products(self) -> List[Dict[str, Any]]:
        """الحصول على المنتجات من PostgreSQL"""
        try:
            conn = psycopg2.connect(**self.pg_config)
            cursor = conn.cursor()
            
            query = """
            SELECT 
                id, name, purchase_price, selling_price,
                created_at, updated_at
            FROM products 
            WHERE is_unspecialized = true
            ORDER BY name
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
            print(f"❌ خطأ في PostgreSQL: {e}")
            return []
    
    def update_postgresql_prices(self, local_products: List[Dict]) -> int:
        """تحديث الأسعار في PostgreSQL"""
        updated_count = 0
        
        try:
            conn = psycopg2.connect(**self.pg_config)
            cursor = conn.cursor()
            
            print(f"🔄 بدء تحديث الأسعار في PostgreSQL...")
            
            for local_product in local_products:
                product_name = local_product['name']
                new_purchase_price = local_product['purchase_price']
                new_selling_price = local_product['selling_price']
                
                # البحث عن المنتج في PostgreSQL
                cursor.execute("""
                    SELECT id, purchase_price, selling_price 
                    FROM products 
                    WHERE name = %s AND is_unspecialized = true
                """, (product_name,))
                
                result = cursor.fetchone()
                
                if result:
                    product_id, old_purchase_price, old_selling_price = result
                    
                    # تحديث الأسعار
                    cursor.execute("""
                        UPDATE products 
                        SET purchase_price = %s, selling_price = %s, updated_at = CURRENT_TIMESTAMP
                        WHERE id = %s
                    """, (new_purchase_price, new_selling_price, product_id))
                    
                    updated_count += 1
                    print(f"✓ تم تحديث '{product_name}': {old_purchase_price} → {new_purchase_price}")
                else:
                    print(f"❌ لم يتم العثور على '{product_name}' في PostgreSQL")
            
            conn.commit()
            conn.close()
            
            print(f"\n✅ تم تحديث {updated_count} منتج في PostgreSQL!")
            return updated_count
            
        except psycopg2.Error as e:
            print(f"❌ خطأ في تحديث PostgreSQL: {e}")
            return 0
    
    def verify_updates(self, local_products: List[Dict]) -> Dict[str, Any]:
        """التحقق من التحديثات"""
        try:
            conn = psycopg2.connect(**self.pg_config)
            cursor = conn.cursor()
            
            matches = 0
            mismatches = 0
            price_differences = []
            
            for local_product in local_products:
                product_name = local_product['name']
                local_price = local_product['purchase_price']
                
                cursor.execute("""
                    SELECT purchase_price 
                    FROM products 
                    WHERE name = %s AND is_unspecialized = true
                """, (product_name,))
                
                result = cursor.fetchone()
                
                if result:
                    pg_price = float(result[0]) if result[0] else 0
                    price_diff = abs(local_price - pg_price)
                    
                    if price_diff < 0.01:
                        matches += 1
                    else:
                        mismatches += 1
                        price_differences.append({
                            'name': product_name,
                            'local_price': local_price,
                            'pg_price': pg_price,
                            'difference': price_diff
                        })
            
            conn.close()
            
            return {
                'matches': matches,
                'mismatches': mismatches,
                'price_differences': price_differences
            }
            
        except psycopg2.Error as e:
            print(f"❌ خطأ في التحقق من التحديثات: {e}")
            return {'matches': 0, 'mismatches': 0, 'price_differences': []}
    
    def run_update_process(self):
        """تشغيل عملية التحديث"""
        print("🔄 تحديث الأسعار في PostgreSQL")
        print("=" * 50)
        
        # الحصول على البيانات من قاعدة البيانات المحلية
        print("\n📱 جاري الحصول على البيانات من قاعدة البيانات المحلية...")
        local_products = self.get_local_products()
        print(f"✅ تم العثور على {len(local_products)} منتج")
        
        # الحصول على البيانات من PostgreSQL
        print("\n🐘 جاري الحصول على البيانات من PostgreSQL...")
        pg_products = self.get_postgresql_products()
        print(f"✅ تم العثور على {len(pg_products)} منتج")
        
        # تحديث الأسعار
        print("\n🔄 جاري تحديث الأسعار...")
        updated_count = self.update_postgresql_prices(local_products)
        
        # التحقق من التحديثات
        print("\n🔍 جاري التحقق من التحديثات...")
        verification_results = self.verify_updates(local_products)
        
        # عرض النتائج
        print(f"\n📊 نتائج التحديث:")
        print(f"   تم تحديث: {updated_count} منتج")
        print(f"   مطابق: {verification_results['matches']}")
        print(f"   غير مطابق: {verification_results['mismatches']}")
        
        if verification_results['price_differences']:
            print(f"\n💰 الاختلافات المتبقية (أول 5):")
            for i, diff in enumerate(verification_results['price_differences'][:5], 1):
                print(f"   {i}. {diff['name']}")
                print(f"      المحلي: {diff['local_price']:,.2f}")
                print(f"      PostgreSQL: {diff['pg_price']:,.2f}")
                print(f"      الفرق: {diff['difference']:,.2f}")
        
        print(f"\n✅ تم الانتهاء من عملية التحديث!")

def main():
    """الدالة الرئيسية"""
    local_db = "/Users/mac/Desktop/ndb 4/inventory (2).db"
    
    updater = PostgreSQLPriceUpdater(local_db)
    updater.run_update_process()

if __name__ == "__main__":
    main()
