#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
التحقق النهائي من مطابقة الأسعار بين جميع المصادر
"""

import sqlite3
import psycopg2
import json
from typing import Dict, List, Any, Optional

class FinalPriceVerification:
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
    
    def get_local_unspecified_products(self) -> List[Dict[str, Any]]:
        """الحصول على المنتجات غير المخصصة من قاعدة البيانات المحلية"""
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
    
    def get_postgresql_unspecified_products(self) -> List[Dict[str, Any]]:
        """الحصول على المنتجات غير المخصصة من PostgreSQL"""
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
    
    def get_json_products(self) -> List[Dict[str, Any]]:
        """الحصول على المنتجات من ملف JSON"""
        try:
            json_path = "/Users/mac/Desktop/ndb 4/ products_with_warehouse_purchase_prices.json"
            with open(json_path, 'r', encoding='utf-8') as file:
                data = json.load(file)
            
            products = []
            for name, product_data in data.items():
                product = {
                    'name': name,
                    'purchase_price': product_data.get('base_purchase_price', 0),
                    'warehouses': product_data.get('warehouses', [])
                }
                products.append(product)
            
            return products
            
        except FileNotFoundError:
            print(f"❌ ملف JSON غير موجود")
            return []
        except json.JSONDecodeError as e:
            print(f"❌ خطأ في تحليل JSON: {e}")
            return []
    
    def compare_products(self, source1_name: str, source1_products: List[Dict], 
                        source2_name: str, source2_products: List[Dict]) -> Dict[str, Any]:
        """مقارنة المنتجات بين مصدرين"""
        results = {
            'source1_name': source1_name,
            'source2_name': source2_name,
            'source1_count': len(source1_products),
            'source2_count': len(source2_products),
            'matches': 0,
            'mismatches': 0,
            'missing_in_source2': 0,
            'missing_in_source1': 0,
            'price_differences': [],
            'details': []
        }
        
        # إنشاء قاموس للمنتجات للبحث السريع
        source1_dict = {product['name']: product for product in source1_products}
        source2_dict = {product['name']: product for product in source2_products}
        
        # فحص المنتجات الموجودة في المصدر الأول
        for product in source1_products:
            product_name = product['name']
            
            if product_name in source2_dict:
                source2_product = source2_dict[product_name]
                
                # مقارنة الأسعار
                price1 = float(product.get('purchase_price', 0) or 0)
                price2 = float(source2_product.get('purchase_price', 0) or 0)
                
                # التحقق من المطابقة (مع هامش خطأ صغير)
                price_match = abs(price1 - price2) < 0.01
                
                if price_match:
                    results['matches'] += 1
                    results['details'].append({
                        'name': product_name,
                        'status': 'match',
                        'price1': price1,
                        'price2': price2
                    })
                else:
                    results['mismatches'] += 1
                    results['price_differences'].append({
                        'name': product_name,
                        'price1': price1,
                        'price2': price2,
                        'difference': price1 - price2
                    })
                    results['details'].append({
                        'name': product_name,
                        'status': 'mismatch',
                        'price1': price1,
                        'price2': price2
                    })
            else:
                results['missing_in_source2'] += 1
                results['details'].append({
                    'name': product_name,
                    'status': 'missing_in_source2',
                    'price1': product.get('purchase_price', 0)
                })
        
        # فحص المنتجات الموجودة في المصدر الثاني فقط
        for product in source2_products:
            product_name = product['name']
            if product_name not in source1_dict:
                results['missing_in_source1'] += 1
                results['details'].append({
                    'name': product_name,
                    'status': 'missing_in_source1',
                    'price2': product.get('purchase_price', 0)
                })
        
        return results
    
    def print_comparison_results(self, results: Dict[str, Any]):
        """طباعة نتائج المقارنة"""
        print(f"\n🔍 مقارنة {results['source1_name']} مع {results['source2_name']}:")
        print(f"   {results['source1_name']}: {results['source1_count']} منتج")
        print(f"   {results['source2_name']}: {results['source2_count']} منتج")
        print(f"   ✅ مطابق: {results['matches']}")
        print(f"   ❌ غير مطابق: {results['mismatches']}")
        print(f"   📤 مفقود في {results['source2_name']}: {results['missing_in_source2']}")
        print(f"   📥 مفقود في {results['source1_name']}: {results['missing_in_source1']}")
        
        # عرض الاختلافات في الأسعار
        if results['price_differences']:
            print(f"\n💰 الاختلافات في الأسعار (أول 5):")
            for i, diff in enumerate(results['price_differences'][:5], 1):
                print(f"   {i}. {diff['name']}")
                print(f"      {results['source1_name']}: {diff['price1']:,.2f}")
                print(f"      {results['source2_name']}: {diff['price2']:,.2f}")
                print(f"      الفرق: {diff['difference']:,.2f}")
    
    def run_comprehensive_verification(self):
        """تشغيل التحقق الشامل"""
        print("🔍 التحقق النهائي من مطابقة الأسعار")
        print("=" * 60)
        
        # الحصول على البيانات من جميع المصادر
        print("\n📱 جاري الحصول على البيانات من قاعدة البيانات المحلية...")
        local_products = self.get_local_unspecified_products()
        print(f"✅ تم العثور على {len(local_products)} منتج غير مخصص")
        
        print("\n🐘 جاري الحصول على البيانات من PostgreSQL...")
        pg_products = self.get_postgresql_unspecified_products()
        print(f"✅ تم العثور على {len(pg_products)} منتج غير مخصص")
        
        print("\n📄 جاري الحصول على البيانات من ملف JSON...")
        json_products = self.get_json_products()
        print(f"✅ تم العثور على {len(json_products)} منتج")
        
        # مقارنات متعددة
        print("\n🔄 جاري المقارنات...")
        
        # مقارنة المحلي مع PostgreSQL
        local_vs_pg = self.compare_products(
            "قاعدة البيانات المحلية", local_products,
            "PostgreSQL", pg_products
        )
        self.print_comparison_results(local_vs_pg)
        
        # مقارنة المحلي مع JSON
        local_vs_json = self.compare_products(
            "قاعدة البيانات المحلية", local_products,
            "ملف JSON", json_products
        )
        self.print_comparison_results(local_vs_json)
        
        # مقارنة PostgreSQL مع JSON
        pg_vs_json = self.compare_products(
            "PostgreSQL", pg_products,
            "ملف JSON", json_products
        )
        self.print_comparison_results(pg_vs_json)
        
        # ملخص نهائي
        print(f"\n📊 الملخص النهائي:")
        print(f"   قاعدة البيانات المحلية: {len(local_products)} منتج")
        print(f"   PostgreSQL: {len(pg_products)} منتج")
        print(f"   ملف JSON: {len(json_products)} منتج")
        
        # تحليل النتائج
        total_matches = local_vs_pg['matches'] + local_vs_json['matches'] + pg_vs_json['matches']
        total_mismatches = local_vs_pg['mismatches'] + local_vs_json['mismatches'] + pg_vs_json['mismatches']
        
        print(f"\n🎯 تحليل النتائج:")
        print(f"   إجمالي المطابقات: {total_matches}")
        print(f"   إجمالي عدم المطابقة: {total_mismatches}")
        
        if total_mismatches == 0:
            print(f"   ✅ جميع الأسعار مطابقة تماماً!")
        else:
            print(f"   ⚠️ يوجد {total_mismatches} اختلاف في الأسعار")
        
        print(f"\n✅ تم الانتهاء من التحقق الشامل!")

def main():
    """الدالة الرئيسية"""
    local_db = "/Users/mac/Desktop/ndb 4/inventory (2).db"
    
    verifier = FinalPriceVerification(local_db)
    verifier.run_comprehensive_verification()

if __name__ == "__main__":
    main()
