#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
سكريبت لتحديث جميع المنتجات غير المخصصة في PostgreSQL
"""

import sqlite3
import psycopg2
import json
from typing import Dict, List, Any, Optional

class AllUnspecifiedProductsUpdater:
    def __init__(self, local_db_path: str):
        self.local_db_path = local_db_path
        self.pg_config = {
            'host': 'postgresql-202959-0.cloudclusters.net',
            'port': '19988',
            'database': 'mgkw',
            'user': 'user',
            'password': 'Mm11223344'
        }
    
    def get_all_local_products(self) -> List[Dict[str, Any]]:
        """الحصول على جميع المنتجات غير المخصصة من قاعدة البيانات المحلية"""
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
    
    def get_all_postgresql_products(self) -> List[Dict[str, Any]]:
        """الحصول على جميع المنتجات غير المخصصة من PostgreSQL"""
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
    
    def update_all_products_in_postgresql(self, local_products: List[Dict]) -> Dict[str, int]:
        """تحديث جميع المنتجات في PostgreSQL"""
        updated_count = 0
        not_found_count = 0
        error_count = 0
        
        try:
            conn = psycopg2.connect(**self.pg_config)
            cursor = conn.cursor()
            
            print(f"🔄 بدء تحديث جميع المنتجات في PostgreSQL...")
            print(f"📊 إجمالي المنتجات المراد تحديثها: {len(local_products)}")
            
            for i, local_product in enumerate(local_products, 1):
                product_name = local_product['name']
                new_purchase_price = local_product['purchase_price']
                new_selling_price = local_product['selling_price']
                
                try:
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
                        print(f"✓ [{i}/{len(local_products)}] تم تحديث '{product_name}': {old_purchase_price} → {new_purchase_price}")
                    else:
                        not_found_count += 1
                        print(f"❌ [{i}/{len(local_products)}] لم يتم العثور على '{product_name}' في PostgreSQL")
                
                except Exception as e:
                    error_count += 1
                    print(f"⚠️ [{i}/{len(local_products)}] خطأ في تحديث '{product_name}': {e}")
                    continue
            
            conn.commit()
            conn.close()
            
            return {
                'updated': updated_count,
                'not_found': not_found_count,
                'errors': error_count,
                'total': len(local_products)
            }
            
        except psycopg2.Error as e:
            print(f"❌ خطأ في تحديث PostgreSQL: {e}")
            return {'updated': 0, 'not_found': 0, 'errors': len(local_products), 'total': len(local_products)}
    
    def verify_all_updates(self, local_products: List[Dict]) -> Dict[str, Any]:
        """التحقق من جميع التحديثات"""
        try:
            conn = psycopg2.connect(**self.pg_config)
            cursor = conn.cursor()
            
            matches = 0
            mismatches = 0
            price_differences = []
            
            print(f"\n🔍 التحقق من التحديثات...")
            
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
                'price_differences': price_differences[:10]  # أول 10 اختلافات
            }
            
        except psycopg2.Error as e:
            print(f"❌ خطأ في التحقق من التحديثات: {e}")
            return {'matches': 0, 'mismatches': 0, 'price_differences': []}
    
    def run_complete_update(self):
        """تشغيل التحديث الشامل"""
        print("🔄 تحديث جميع المنتجات غير المخصصة")
        print("=" * 60)
        
        # الحصول على جميع المنتجات من قاعدة البيانات المحلية
        print("\n📱 جاري الحصول على جميع المنتجات من قاعدة البيانات المحلية...")
        local_products = self.get_all_local_products()
        print(f"✅ تم العثور على {len(local_products)} منتج غير مخصص")
        
        # الحصول على جميع المنتجات من PostgreSQL
        print("\n🐘 جاري الحصول على جميع المنتجات من PostgreSQL...")
        pg_products = self.get_all_postgresql_products()
        print(f"✅ تم العثور على {len(pg_products)} منتج غير مخصص")
        
        # تحديث جميع المنتجات
        print(f"\n🔄 جاري تحديث جميع المنتجات...")
        update_results = self.update_all_products_in_postgresql(local_products)
        
        # عرض نتائج التحديث
        print(f"\n📊 نتائج التحديث:")
        print(f"   ✅ تم تحديث: {update_results['updated']} منتج")
        print(f"   ❌ لم يتم العثور على: {update_results['not_found']} منتج")
        print(f"   ⚠️ أخطاء: {update_results['errors']} منتج")
        print(f"   📊 إجمالي: {update_results['total']} منتج")
        
        # التحقق من التحديثات
        verification_results = self.verify_all_updates(local_products)
        
        print(f"\n🔍 نتائج التحقق:")
        print(f"   ✅ مطابق: {verification_results['matches']}")
        print(f"   ❌ غير مطابق: {verification_results['mismatches']}")
        
        # عرض الاختلافات المتبقية
        if verification_results['price_differences']:
            print(f"\n💰 الاختلافات المتبقية (أول 10):")
            for i, diff in enumerate(verification_results['price_differences'], 1):
                print(f"   {i}. {diff['name']}")
                print(f"      المحلي: {diff['local_price']:,.2f}")
                print(f"      PostgreSQL: {diff['pg_price']:,.2f}")
                print(f"      الفرق: {diff['difference']:,.2f}")
        
        # الخلاصة النهائية
        success_rate = (update_results['updated'] / update_results['total']) * 100 if update_results['total'] > 0 else 0
        match_rate = (verification_results['matches'] / update_results['updated']) * 100 if update_results['updated'] > 0 else 0
        
        print(f"\n📈 معدلات النجاح:")
        print(f"   تحديث ناجح: {success_rate:.1f}%")
        print(f"   مطابقة الأسعار: {match_rate:.1f}%")
        
        if success_rate >= 90 and match_rate >= 95:
            print(f"\n🎉 تم تحديث جميع المنتجات بنجاح!")
        elif success_rate >= 70:
            print(f"\n✅ تم تحديث معظم المنتجات بنجاح!")
        else:
            print(f"\n⚠️ يحتاج مراجعة إضافية")
        
        print(f"\n✅ تم الانتهاء من عملية التحديث الشامل!")

def main():
    """الدالة الرئيسية"""
    local_db = "/Users/mac/Desktop/ndb 4/inventory (2).db"
    
    updater = AllUnspecifiedProductsUpdater(local_db)
    updater.run_complete_update()

if __name__ == "__main__":
    main()
