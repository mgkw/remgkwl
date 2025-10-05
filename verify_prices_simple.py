#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
سكريبت مبسط للتحقق من الأسعار في قاعدة البيانات المحلية
"""

import sqlite3
import json
from typing import Dict, List, Any, Optional

class SimplePriceVerifier:
    def __init__(self, local_db_path: str):
        self.local_db_path = local_db_path
    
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
                    'selling_price': 0,  # لا يوجد في JSON
                    'profit_margin': 0,  # لا يوجد في JSON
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
    
    def compare_products(self, local_products: List[Dict], json_products: List[Dict]) -> Dict[str, Any]:
        """مقارنة المنتجات بين قاعدة البيانات المحلية وملف JSON"""
        results = {
            'total_local': len(local_products),
            'total_json': len(json_products),
            'matches': 0,
            'mismatches': 0,
            'missing_in_json': 0,
            'missing_in_local': 0,
            'price_differences': [],
            'details': []
        }
        
        # إنشاء قاموس للمنتجات للبحث السريع
        local_dict = {product['name']: product for product in local_products}
        json_dict = {product['name']: product for product in json_products}
        
        # فحص المنتجات الموجودة في كلا المصدرين
        for local_product in local_products:
            product_name = local_product['name']
            
            if product_name in json_dict:
                json_product = json_dict[product_name]
                
                # مقارنة الأسعار
                local_purchase = local_product['purchase_price']
                json_purchase = json_product.get('purchase_price', 0)
                
                # التحقق من المطابقة (مع هامش خطأ صغير)
                purchase_match = abs(local_purchase - json_purchase) < 0.01
                
                if purchase_match:
                    results['matches'] += 1
                    results['details'].append({
                        'name': product_name,
                        'status': 'match',
                        'local_purchase': local_purchase,
                        'json_purchase': json_purchase
                    })
                else:
                    results['mismatches'] += 1
                    results['price_differences'].append({
                        'name': product_name,
                        'local_purchase': local_purchase,
                        'json_purchase': json_purchase,
                        'purchase_diff': local_purchase - json_purchase
                    })
                    results['details'].append({
                        'name': product_name,
                        'status': 'mismatch',
                        'local_purchase': local_purchase,
                        'json_purchase': json_purchase
                    })
            else:
                results['missing_in_json'] += 1
                results['details'].append({
                    'name': product_name,
                    'status': 'missing_in_json',
                    'local_purchase': local_product['purchase_price']
                })
        
        # فحص المنتجات الموجودة في JSON فقط
        for json_product in json_products:
            product_name = json_product['name']
            if product_name not in local_dict:
                results['missing_in_local'] += 1
                results['details'].append({
                    'name': product_name,
                    'status': 'missing_in_local',
                    'json_purchase': json_product.get('purchase_price', 0)
                })
        
        return results
    
    def analyze_price_trends(self, products: List[Dict]) -> Dict[str, Any]:
        """تحليل اتجاهات الأسعار"""
        if not products:
            return {}
        
        prices = [p['purchase_price'] for p in products if p['purchase_price'] > 0]
        
        if not prices:
            return {}
        
        return {
            'count': len(prices),
            'min_price': min(prices),
            'max_price': max(prices),
            'avg_price': sum(prices) / len(prices),
            'price_ranges': {
                '0-1000': len([p for p in prices if 0 <= p <= 1000]),
                '1000-5000': len([p for p in prices if 1000 < p <= 5000]),
                '5000-10000': len([p for p in prices if 5000 < p <= 10000]),
                '10000-50000': len([p for p in prices if 10000 < p <= 50000]),
                '50000+': len([p for p in prices if p > 50000])
            }
        }
    
    def verify_prices(self) -> Dict[str, Any]:
        """التحقق من الأسعار"""
        print("🔍 بدء التحقق من الأسعار...")
        
        # الحصول على البيانات من المصادر المختلفة
        print("\n📱 جاري الحصول على البيانات من قاعدة البيانات المحلية...")
        local_products = self.get_local_products()
        print(f"✅ تم العثور على {len(local_products)} منتج في قاعدة البيانات المحلية")
        
        print("\n📄 جاري الحصول على البيانات من ملف JSON...")
        json_products = self.get_json_products()
        print(f"✅ تم العثور على {len(json_products)} منتج في ملف JSON")
        
        # مقارنة البيانات
        print("\n🔄 جاري مقارنة البيانات...")
        comparison_results = self.compare_products(local_products, json_products)
        
        # تحليل اتجاهات الأسعار
        print("\n📊 جاري تحليل اتجاهات الأسعار...")
        local_trends = self.analyze_price_trends(local_products)
        json_trends = self.analyze_price_trends(json_products)
        
        return {
            'comparison': comparison_results,
            'local_trends': local_trends,
            'json_trends': json_trends,
            'summary': {
                'local_count': len(local_products),
                'json_count': len(json_products)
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
        print(f"   ملف JSON: {summary['json_count']} منتج")
        
        # نتائج المقارنة
        comparison = results['comparison']
        print(f"\n🔍 نتائج المقارنة:")
        print(f"   ✅ مطابق: {comparison['matches']}")
        print(f"   ❌ غير مطابق: {comparison['mismatches']}")
        print(f"   📤 مفقود في JSON: {comparison['missing_in_json']}")
        print(f"   📥 مفقود في المحلي: {comparison['missing_in_local']}")
        
        # تحليل اتجاهات الأسعار - قاعدة البيانات المحلية
        if results['local_trends']:
            print(f"\n📊 تحليل الأسعار - قاعدة البيانات المحلية:")
            trends = results['local_trends']
            print(f"   إجمالي المنتجات: {trends['count']}")
            print(f"   أقل سعر: {trends['min_price']:,.2f}")
            print(f"   أعلى سعر: {trends['max_price']:,.2f}")
            print(f"   متوسط السعر: {trends['avg_price']:,.2f}")
            print(f"   توزيع الأسعار:")
            for range_name, count in trends['price_ranges'].items():
                print(f"     {range_name}: {count} منتج")
        
        # تحليل اتجاهات الأسعار - ملف JSON
        if results['json_trends']:
            print(f"\n📊 تحليل الأسعار - ملف JSON:")
            trends = results['json_trends']
            print(f"   إجمالي المنتجات: {trends['count']}")
            print(f"   أقل سعر: {trends['min_price']:,.2f}")
            print(f"   أعلى سعر: {trends['max_price']:,.2f}")
            print(f"   متوسط السعر: {trends['avg_price']:,.2f}")
            print(f"   توزيع الأسعار:")
            for range_name, count in trends['price_ranges'].items():
                print(f"     {range_name}: {count} منتج")
        
        # عرض الاختلافات في الأسعار
        if comparison['price_differences']:
            print(f"\n💰 الاختلافات في الأسعار (أول 10):")
            for i, diff in enumerate(comparison['price_differences'][:10]):
                print(f"   {i+1}. {diff['name']}")
                print(f"      المحلي: {diff['local_purchase']:,.2f}")
                print(f"      JSON: {diff['json_purchase']:,.2f}")
                print(f"      الفرق: {diff['purchase_diff']:,.2f}")
        
        # عرض المنتجات المفقودة
        missing_in_json = [d for d in comparison['details'] if d['status'] == 'missing_in_json']
        if missing_in_json:
            print(f"\n📤 المنتجات المفقودة في JSON (أول 10):")
            for i, product in enumerate(missing_in_json[:10]):
                print(f"   {i+1}. {product['name']} - سعر: {product['local_purchase']:,.2f}")
        
        missing_in_local = [d for d in comparison['details'] if d['status'] == 'missing_in_local']
        if missing_in_local:
            print(f"\n📥 المنتجات المفقودة في قاعدة البيانات المحلية (أول 10):")
            for i, product in enumerate(missing_in_local[:10]):
                print(f"   {i+1}. {product['name']} - سعر: {product['json_purchase']:,.2f}")

def main():
    """الدالة الرئيسية"""
    local_db = "/Users/mac/Desktop/ndb 4/inventory (2).db"
    
    verifier = SimplePriceVerifier(local_db)
    
    print("🔍 مدير التحقق من الأسعار المبسط")
    print("=" * 50)
    
    # التحقق من الأسعار
    results = verifier.verify_prices()
    
    # طباعة النتائج
    verifier.print_results(results)
    
    print(f"\n✅ تم الانتهاء من التحقق من الأسعار!")

if __name__ == "__main__":
    main()
