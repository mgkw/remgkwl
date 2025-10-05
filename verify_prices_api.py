#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
سكريبت للتحقق من مطابقة الأسعار بين قاعدة البيانات المحلية وAPI المنتجات
"""

import sqlite3
import psycopg2
import requests
import json
from typing import Dict, List, Any, Optional, Tuple
import time

class PriceVerifier:
    def __init__(self, local_db_path: str, api_url: str = "http://localhost/products.php"):
        self.local_db_path = local_db_path
        self.api_url = api_url
        
        # إعدادات قاعدة البيانات PostgreSQL
        self.pg_config = {
            'host': 'postgresql-202959-0.cloudclusters.net',
            'port': '19988',
            'database': 'mgkw',
            'user': 'user',
            'password': 'Mm11223344'
        }
    
    def get_local_products(self) -> List[Dict[str, Any]]:
        """الحصول على المنتجات غير المخصصة من قاعدة البيانات المحلية"""
        try:
            conn = sqlite3.connect(self.local_db_path)
            cursor = conn.cursor()
            
            query = """
            SELECT id, name, purchase_price, selling_price, profit_margin, 
                   created_at, updated_at
            FROM product 
            WHERE warehouse_id IS NULL
            ORDER BY name
            """
            
            cursor.execute(query)
            products = []
            
            for row in cursor.fetchall():
                product = {
                    'id': row[0],
                    'name': row[1],
                    'purchase_price': row[2],
                    'selling_price': row[3],
                    'profit_margin': row[4],
                    'created_at': row[5],
                    'updated_at': row[6]
                }
                products.append(product)
            
            conn.close()
            return products
            
        except sqlite3.Error as e:
            print(f"❌ خطأ في قاعدة البيانات المحلية: {e}")
            return []
    
    def get_api_products(self) -> List[Dict[str, Any]]:
        """الحصول على المنتجات من API"""
        try:
            print(f"🌐 جاري الاتصال بـ API: {self.api_url}")
            response = requests.get(self.api_url, timeout=30)
            
            if response.status_code == 200:
                data = response.json()
                if isinstance(data, list):
                    return data
                elif isinstance(data, dict) and 'products' in data:
                    return data['products']
                else:
                    print(f"⚠️ تنسيق غير متوقع للبيانات من API")
                    return []
            else:
                print(f"❌ خطأ في API: {response.status_code}")
                return []
                
        except requests.exceptions.RequestException as e:
            print(f"❌ خطأ في الاتصال بـ API: {e}")
            return []
        except json.JSONDecodeError as e:
            print(f"❌ خطأ في تحليل JSON من API: {e}")
            return []
    
    def get_postgresql_products(self) -> List[Dict[str, Any]]:
        """الحصول على المنتجات من قاعدة البيانات PostgreSQL"""
        try:
            conn = psycopg2.connect(**self.pg_config)
            cursor = conn.cursor()
            
            query = """
            SELECT id, name, purchase_price, selling_price, profit_margin, 
                   created_at, updated_at
            FROM product 
            WHERE warehouse_id IS NULL
            ORDER BY name
            """
            
            cursor.execute(query)
            products = []
            
            for row in cursor.fetchall():
                product = {
                    'id': row[0],
                    'name': row[1],
                    'purchase_price': float(row[2]) if row[2] else 0,
                    'selling_price': float(row[3]) if row[3] else 0,
                    'profit_margin': float(row[4]) if row[4] else 0,
                    'created_at': row[5],
                    'updated_at': row[6]
                }
                products.append(product)
            
            conn.close()
            return products
            
        except psycopg2.Error as e:
            print(f"❌ خطأ في قاعدة البيانات PostgreSQL: {e}")
            return []
    
    def compare_products(self, local_products: List[Dict], api_products: List[Dict]) -> Dict[str, Any]:
        """مقارنة المنتجات بين المصادر المختلفة"""
        results = {
            'total_local': len(local_products),
            'total_api': len(api_products),
            'matches': 0,
            'mismatches': 0,
            'missing_in_api': 0,
            'missing_in_local': 0,
            'price_differences': [],
            'details': []
        }
        
        # إنشاء قاموس للمنتجات المحلية للبحث السريع
        local_dict = {product['name']: product for product in local_products}
        api_dict = {product['name']: product for product in api_products}
        
        # فحص المنتجات الموجودة في كلا المصدرين
        for local_product in local_products:
            product_name = local_product['name']
            
            if product_name in api_dict:
                api_product = api_dict[product_name]
                
                # مقارنة الأسعار
                local_purchase = local_product['purchase_price']
                api_purchase = api_product.get('purchase_price', 0)
                
                local_selling = local_product['selling_price']
                api_selling = api_product.get('selling_price', 0)
                
                # التحقق من المطابقة (مع هامش خطأ صغير)
                purchase_match = abs(local_purchase - api_purchase) < 0.01
                selling_match = abs(local_selling - api_selling) < 0.01
                
                if purchase_match and selling_match:
                    results['matches'] += 1
                    results['details'].append({
                        'name': product_name,
                        'status': 'match',
                        'local_purchase': local_purchase,
                        'api_purchase': api_purchase,
                        'local_selling': local_selling,
                        'api_selling': api_selling
                    })
                else:
                    results['mismatches'] += 1
                    results['price_differences'].append({
                        'name': product_name,
                        'local_purchase': local_purchase,
                        'api_purchase': api_purchase,
                        'purchase_diff': local_purchase - api_purchase,
                        'local_selling': local_selling,
                        'api_selling': api_selling,
                        'selling_diff': local_selling - api_selling
                    })
                    results['details'].append({
                        'name': product_name,
                        'status': 'mismatch',
                        'local_purchase': local_purchase,
                        'api_purchase': api_purchase,
                        'local_selling': local_selling,
                        'api_selling': api_selling
                    })
            else:
                results['missing_in_api'] += 1
                results['details'].append({
                    'name': product_name,
                    'status': 'missing_in_api',
                    'local_purchase': local_product['purchase_price'],
                    'local_selling': local_product['selling_price']
                })
        
        # فحص المنتجات الموجودة في API فقط
        for api_product in api_products:
            product_name = api_product['name']
            if product_name not in local_dict:
                results['missing_in_local'] += 1
                results['details'].append({
                    'name': product_name,
                    'status': 'missing_in_local',
                    'api_purchase': api_product.get('purchase_price', 0),
                    'api_selling': api_product.get('selling_price', 0)
                })
        
        return results
    
    def verify_prices(self) -> Dict[str, Any]:
        """التحقق من الأسعار بين جميع المصادر"""
        print("🔍 بدء التحقق من الأسعار...")
        
        # الحصول على البيانات من المصادر المختلفة
        print("\n📱 جاري الحصول على البيانات من قاعدة البيانات المحلية...")
        local_products = self.get_local_products()
        print(f"✅ تم العثور على {len(local_products)} منتج في قاعدة البيانات المحلية")
        
        print("\n🌐 جاري الحصول على البيانات من API...")
        api_products = self.get_api_products()
        print(f"✅ تم العثور على {len(api_products)} منتج في API")
        
        print("\n🐘 جاري الحصول على البيانات من PostgreSQL...")
        pg_products = self.get_postgresql_products()
        print(f"✅ تم العثور على {len(pg_products)} منتج في PostgreSQL")
        
        # مقارنة البيانات
        print("\n🔄 جاري مقارنة البيانات...")
        
        # مقارنة المحلي مع API
        local_vs_api = self.compare_products(local_products, api_products)
        
        # مقارنة المحلي مع PostgreSQL
        local_vs_pg = self.compare_products(local_products, pg_products)
        
        # مقارنة API مع PostgreSQL
        api_vs_pg = self.compare_products(api_products, pg_products)
        
        return {
            'local_vs_api': local_vs_api,
            'local_vs_pg': local_vs_pg,
            'api_vs_pg': api_vs_pg,
            'summary': {
                'local_count': len(local_products),
                'api_count': len(api_products),
                'pg_count': len(pg_products)
            }
        }
    
    def print_results(self, results: Dict[str, Any]):
        """طباعة النتائج"""
        print("\n" + "="*80)
        print("📊 نتائج التحقق من الأسعار")
        print("="*80)
        
        # ملخص عام
        summary = results['summary']
        print(f"\n📈 ملخص عام:")
        print(f"   قاعدة البيانات المحلية: {summary['local_count']} منتج")
        print(f"   API: {summary['api_count']} منتج")
        print(f"   PostgreSQL: {summary['pg_count']} منتج")
        
        # مقارنة المحلي مع API
        print(f"\n🔍 مقارنة قاعدة البيانات المحلية مع API:")
        local_vs_api = results['local_vs_api']
        print(f"   ✅ مطابق: {local_vs_api['matches']}")
        print(f"   ❌ غير مطابق: {local_vs_api['mismatches']}")
        print(f"   📤 مفقود في API: {local_vs_api['missing_in_api']}")
        print(f"   📥 مفقود في المحلي: {local_vs_api['missing_in_local']}")
        
        # مقارنة المحلي مع PostgreSQL
        print(f"\n🔍 مقارنة قاعدة البيانات المحلية مع PostgreSQL:")
        local_vs_pg = results['local_vs_pg']
        print(f"   ✅ مطابق: {local_vs_pg['matches']}")
        print(f"   ❌ غير مطابق: {local_vs_pg['mismatches']}")
        print(f"   📤 مفقود في PostgreSQL: {local_vs_pg['missing_in_api']}")
        print(f"   📥 مفقود في المحلي: {local_vs_pg['missing_in_local']}")
        
        # مقارنة API مع PostgreSQL
        print(f"\n🔍 مقارنة API مع PostgreSQL:")
        api_vs_pg = results['api_vs_pg']
        print(f"   ✅ مطابق: {api_vs_pg['matches']}")
        print(f"   ❌ غير مطابق: {api_vs_pg['mismatches']}")
        print(f"   📤 مفقود في PostgreSQL: {api_vs_pg['missing_in_api']}")
        print(f"   📥 مفقود في API: {api_vs_pg['missing_in_local']}")
        
        # عرض الاختلافات في الأسعار
        if local_vs_api['price_differences']:
            print(f"\n💰 الاختلافات في الأسعار (المحلي vs API):")
            for diff in local_vs_api['price_differences'][:10]:  # أول 10 اختلافات
                print(f"   📦 {diff['name']}")
                print(f"      سعر الشراء: {diff['local_purchase']} vs {diff['api_purchase']} (فرق: {diff['purchase_diff']:.2f})")
                print(f"      سعر البيع: {diff['local_selling']} vs {diff['api_selling']} (فرق: {diff['selling_diff']:.2f})")
        
        if local_vs_pg['price_differences']:
            print(f"\n💰 الاختلافات في الأسعار (المحلي vs PostgreSQL):")
            for diff in local_vs_pg['price_differences'][:10]:  # أول 10 اختلافات
                print(f"   📦 {diff['name']}")
                print(f"      سعر الشراء: {diff['local_purchase']} vs {diff['api_purchase']} (فرق: {diff['purchase_diff']:.2f})")
                print(f"      سعر البيع: {diff['local_selling']} vs {diff['api_selling']} (فرق: {diff['selling_diff']:.2f})")

def main():
    """الدالة الرئيسية"""
    local_db = "/Users/mac/Desktop/ndb 4/inventory (2).db"
    api_url = "http://localhost/products.php"  # يمكن تغيير هذا حسب إعداداتك
    
    verifier = PriceVerifier(local_db, api_url)
    
    print("🔍 مدير التحقق من الأسعار")
    print("=" * 50)
    
    # التحقق من الأسعار
    results = verifier.verify_prices()
    
    # طباعة النتائج
    verifier.print_results(results)
    
    print(f"\n✅ تم الانتهاء من التحقق من الأسعار!")

if __name__ == "__main__":
    main()
