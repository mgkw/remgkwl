#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
سكريبت لتحديث المنتجات غير المخصصة من قاعدة البيانات المحلية
"""

import sqlite3
import json
from typing import Dict, List, Any, Optional

class UnspecifiedProductsUpdater:
    def __init__(self, db_path: str, json_path: str):
        self.db_path = db_path
        self.json_path = json_path
        self.json_data = self.load_json_data()
    
    def load_json_data(self) -> Dict[str, Any]:
        """تحميل البيانات من ملف JSON"""
        try:
            with open(self.json_path, 'r', encoding='utf-8') as file:
                return json.load(file)
        except FileNotFoundError:
            print(f"❌ الملف {self.json_path} غير موجود")
            return {}
        except json.JSONDecodeError as e:
            print(f"❌ خطأ في تحليل JSON: {e}")
            return {}
    
    def get_unspecified_products_from_db(self) -> List[Dict[str, Any]]:
        """الحصول على المنتجات غير المخصصة من قاعدة البيانات"""
        try:
            conn = sqlite3.connect(self.db_path)
            cursor = conn.cursor()
            
            # الحصول على المنتجات غير المخصصة (warehouse_id IS NULL)
            query = """
            SELECT id, name, purchase_price, selling_price, profit_margin, 
                   min_quantity, created_at, updated_at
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
                    'min_quantity': row[5],
                    'created_at': row[6],
                    'updated_at': row[7]
                }
                products.append(product)
            
            conn.close()
            return products
            
        except sqlite3.Error as e:
            print(f"❌ خطأ في قاعدة البيانات: {e}")
            return []
    
    def get_warehouse_products_from_db(self) -> List[Dict[str, Any]]:
        """الحصول على المنتجات المخصصة للمستودعات من قاعدة البيانات"""
        try:
            conn = sqlite3.connect(self.db_path)
            cursor = conn.cursor()
            
            # الحصول على المنتجات المخصصة للمستودعات
            query = """
            SELECT p.id, p.name, p.purchase_price, p.warehouse_id, w.name as warehouse_name
            FROM product p
            LEFT JOIN warehouse w ON p.warehouse_id = w.id
            WHERE p.warehouse_id IS NOT NULL
            ORDER BY p.name, p.warehouse_id
            """
            
            cursor.execute(query)
            products = []
            
            for row in cursor.fetchall():
                product = {
                    'id': row[0],
                    'name': row[1],
                    'purchase_price': row[2],
                    'warehouse_id': row[3],
                    'warehouse_name': row[4]
                }
                products.append(product)
            
            conn.close()
            return products
            
        except sqlite3.Error as e:
            print(f"❌ خطأ في قاعدة البيانات: {e}")
            return []
    
    def update_json_with_unspecified_products(self):
        """تحديث ملف JSON بالمنتجات غير المخصصة"""
        unspecified_products = self.get_unspecified_products_from_db()
        updated_count = 0
        added_count = 0
        
        print(f"🔄 معالجة {len(unspecified_products)} منتج غير مخصص...")
        
        for product in unspecified_products:
            product_name = product['name']
            purchase_price = product['purchase_price']
            
            # التحقق من وجود المنتج في JSON
            if product_name in self.json_data:
                # تحديث السعر الأساسي إذا كان مختلفاً
                if self.json_data[product_name]['base_purchase_price'] != purchase_price:
                    self.json_data[product_name]['base_purchase_price'] = purchase_price
                    updated_count += 1
                    print(f"✓ تم تحديث السعر الأساسي لـ '{product_name}' إلى {purchase_price}")
            else:
                # إضافة منتج جديد
                self.json_data[product_name] = {
                    "base_purchase_price": purchase_price,
                    "warehouses": []
                }
                added_count += 1
                print(f"✓ تم إضافة منتج جديد '{product_name}' بسعر {purchase_price}")
        
        print(f"✅ تم تحديث {updated_count} منتج موجود")
        print(f"✅ تم إضافة {added_count} منتج جديد")
        
        return updated_count + added_count
    
    def update_json_with_warehouse_products(self):
        """تحديث ملف JSON بالمنتجات المخصصة للمستودعات"""
        warehouse_products = self.get_warehouse_products_from_db()
        updated_count = 0
        
        print(f"🏪 معالجة {len(warehouse_products)} منتج مخصص للمستودعات...")
        
        for product in warehouse_products:
            product_name = product['name']
            warehouse_id = product['warehouse_id']
            purchase_price = product['purchase_price']
            
            # التأكد من وجود المنتج في JSON
            if product_name not in self.json_data:
                self.json_data[product_name] = {
                    "base_purchase_price": purchase_price,
                    "warehouses": []
                }
            
            # إضافة أو تحديث سعر المستودع
            warehouse_found = False
            for warehouse in self.json_data[product_name]['warehouses']:
                if warehouse['warehouse_id'] == warehouse_id:
                    warehouse['specific_purchase_price'] = purchase_price
                    warehouse_found = True
                    break
            
            if not warehouse_found:
                self.json_data[product_name]['warehouses'].append({
                    'warehouse_id': warehouse_id,
                    'specific_purchase_price': purchase_price
                })
                updated_count += 1
                print(f"✓ تم إضافة سعر المستودع {warehouse_id} لـ '{product_name}': {purchase_price}")
        
        print(f"✅ تم تحديث {updated_count} سعر مستودع")
        return updated_count
    
    def save_json_data(self) -> bool:
        """حفظ البيانات في ملف JSON"""
        try:
            with open(self.json_path, 'w', encoding='utf-8') as file:
                json.dump(self.json_data, file, ensure_ascii=False, indent=2)
            return True
        except Exception as e:
            print(f"❌ خطأ في حفظ البيانات: {e}")
            return False
    
    def get_statistics(self):
        """الحصول على إحصائيات البيانات"""
        total_products = len(self.json_data)
        products_with_warehouses = sum(
            1 for product in self.json_data.values() 
            if product.get("warehouses", [])
        )
        
        warehouse_counts = {}
        total_warehouse_entries = 0
        
        for product in self.json_data.values():
            for warehouse in product.get("warehouses", []):
                warehouse_id = warehouse["warehouse_id"]
                warehouse_counts[warehouse_id] = warehouse_counts.get(warehouse_id, 0) + 1
                total_warehouse_entries += 1
        
        return {
            "total_products": total_products,
            "products_with_warehouses": products_with_warehouses,
            "warehouse_counts": warehouse_counts,
            "total_warehouse_entries": total_warehouse_entries
        }
    
    def show_statistics(self):
        """عرض إحصائيات البيانات"""
        stats = self.get_statistics()
        
        print(f"\n📊 إحصائيات البيانات:")
        print(f"   إجمالي المنتجات: {stats['total_products']}")
        print(f"   المنتجات مع مستودعات: {stats['products_with_warehouses']}")
        print(f"   إجمالي مدخلات المستودعات: {stats['total_warehouse_entries']}")
        print(f"   توزيع المستودعات: {stats['warehouse_counts']}")

def main():
    """الدالة الرئيسية"""
    db_path = "/Users/mac/Desktop/ndb 4/inventory (2).db"
    json_path = "/Users/mac/Desktop/ndb 4/ products_with_warehouse_purchase_prices.json"
    
    updater = UnspecifiedProductsUpdater(db_path, json_path)
    
    print("🔄 مدير تحديث المنتجات غير المخصصة")
    print("=" * 50)
    
    # عرض الإحصائيات الحالية
    updater.show_statistics()
    
    # تحديث المنتجات غير المخصصة
    print(f"\n🔧 تحديث المنتجات غير المخصصة...")
    unspecified_count = updater.update_json_with_unspecified_products()
    
    # تحديث المنتجات المخصصة للمستودعات
    print(f"\n🏪 تحديث المنتجات المخصصة للمستودعات...")
    warehouse_count = updater.update_json_with_warehouse_products()
    
    # حفظ التغييرات
    if updater.save_json_data():
        print(f"\n✅ تم حفظ جميع التغييرات بنجاح!")
    else:
        print(f"\n❌ خطأ في حفظ البيانات!")
    
    # عرض الإحصائيات النهائية
    print(f"\n📊 الإحصائيات النهائية:")
    updater.show_statistics()

if __name__ == "__main__":
    main()
