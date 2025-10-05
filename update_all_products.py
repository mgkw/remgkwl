#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
سكريبت لتحديث جميع المنتجات في ملف JSON
"""

import json
import random
from typing import Dict, List, Any

class AllProductsUpdater:
    def __init__(self, json_file_path: str):
        self.json_file_path = json_file_path
        self.data = self.load_data()
    
    def load_data(self) -> Dict[str, Any]:
        """تحميل البيانات من ملف JSON"""
        try:
            with open(self.json_file_path, 'r', encoding='utf-8') as file:
                return json.load(file)
        except FileNotFoundError:
            print(f"❌ الملف {self.json_file_path} غير موجود")
            return {}
        except json.JSONDecodeError as e:
            print(f"❌ خطأ في تحليل JSON: {e}")
            return {}
    
    def save_data(self) -> bool:
        """حفظ البيانات في ملف JSON"""
        try:
            with open(self.json_file_path, 'w', encoding='utf-8') as file:
                json.dump(self.data, file, ensure_ascii=False, indent=2)
            return True
        except Exception as e:
            print(f"❌ خطأ في حفظ البيانات: {e}")
            return False
    
    def update_all_products(self, price_increase_percentage: float = 0.1):
        """
        تحديث جميع المنتجات بزيادة في الأسعار
        
        Args:
            price_increase_percentage: نسبة الزيادة في الأسعار (0.1 = 10%)
        """
        updated_count = 0
        
        print(f"🔄 بدء تحديث جميع المنتجات بزيادة {price_increase_percentage*100}%...")
        
        for product_name, product_data in self.data.items():
            # تحديث السعر الأساسي
            if 'base_purchase_price' in product_data:
                old_price = product_data['base_purchase_price']
                new_price = old_price * (1 + price_increase_percentage)
                product_data['base_purchase_price'] = round(new_price, 2)
                updated_count += 1
                
                # تحديث أسعار المستودعات
                if 'warehouses' in product_data and product_data['warehouses']:
                    for warehouse in product_data['warehouses']:
                        if 'specific_purchase_price' in warehouse:
                            old_warehouse_price = warehouse['specific_purchase_price']
                            new_warehouse_price = old_warehouse_price * (1 + price_increase_percentage)
                            warehouse['specific_purchase_price'] = round(new_warehouse_price, 2)
        
        print(f"✅ تم تحديث {updated_count} منتج بنجاح!")
        return updated_count
    
    def add_warehouse_to_all_products(self, warehouse_id: int, price_multiplier: float = 1.0):
        """
        إضافة مستودع جديد لجميع المنتجات
        
        Args:
            warehouse_id: معرف المستودع الجديد
            price_multiplier: مضاعف السعر بالنسبة للسعر الأساسي
        """
        added_count = 0
        
        print(f"🏪 إضافة المستودع {warehouse_id} لجميع المنتجات...")
        
        for product_name, product_data in self.data.items():
            if 'base_purchase_price' in product_data and 'warehouses' in product_data:
                base_price = product_data['base_purchase_price']
                new_warehouse_price = base_price * price_multiplier
                
                # التحقق من وجود المستودع مسبقاً
                warehouse_exists = any(
                    w['warehouse_id'] == warehouse_id 
                    for w in product_data['warehouses']
                )
                
                if not warehouse_exists:
                    product_data['warehouses'].append({
                        'warehouse_id': warehouse_id,
                        'specific_purchase_price': round(new_warehouse_price, 2)
                    })
                    added_count += 1
        
        print(f"✅ تم إضافة المستودع {warehouse_id} لـ {added_count} منتج!")
        return added_count
    
    def normalize_warehouse_prices(self):
        """توحيد أسعار المستودعات بناءً على السعر الأساسي"""
        normalized_count = 0
        
        print("🔧 توحيد أسعار المستودعات...")
        
        for product_name, product_data in self.data.items():
            if 'base_purchase_price' in product_data and 'warehouses' in product_data:
                base_price = product_data['base_purchase_price']
                
                for warehouse in product_data['warehouses']:
                    if 'specific_purchase_price' in warehouse:
                        # جعل سعر المستودع مساوياً للسعر الأساسي
                        warehouse['specific_purchase_price'] = base_price
                        normalized_count += 1
        
        print(f"✅ تم توحيد أسعار {normalized_count} مستودع!")
        return normalized_count
    
    def get_statistics(self):
        """الحصول على إحصائيات البيانات"""
        total_products = len(self.data)
        products_with_warehouses = sum(
            1 for product in self.data.values() 
            if product.get("warehouses", [])
        )
        
        warehouse_counts = {}
        total_warehouse_entries = 0
        
        for product in self.data.values():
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
    json_file = "/Users/mac/Desktop/ndb 4/ products_with_warehouse_purchase_prices.json"
    updater = AllProductsUpdater(json_file)
    
    print("🔄 مدير تحديث جميع المنتجات")
    print("=" * 50)
    
    # عرض الإحصائيات الحالية
    updater.show_statistics()
    
    # تحديث جميع المنتجات بزيادة 5%
    print(f"\n🔧 تحديث جميع المنتجات...")
    updated_count = updater.update_all_products(price_increase_percentage=0.05)
    
    # إضافة مستودع جديد (مستودع 8) لجميع المنتجات
    print(f"\n🏪 إضافة مستودع جديد...")
    added_count = updater.add_warehouse_to_all_products(warehouse_id=8, price_multiplier=1.1)
    
    # توحيد أسعار المستودعات
    print(f"\n🔧 توحيد أسعار المستودعات...")
    normalized_count = updater.normalize_warehouse_prices()
    
    # حفظ التغييرات
    if updater.save_data():
        print(f"\n✅ تم حفظ جميع التغييرات بنجاح!")
    else:
        print(f"\n❌ خطأ في حفظ البيانات!")
    
    # عرض الإحصائيات النهائية
    print(f"\n📊 الإحصائيات النهائية:")
    updater.show_statistics()

if __name__ == "__main__":
    main()
