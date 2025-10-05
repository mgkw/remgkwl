#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
سكريبت لتحديث أسعار المنتجات في قاعدة البيانات المحلية
"""

import sqlite3
import json
from typing import Dict, List, Any, Optional

class DatabasePriceUpdater:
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
    
    def update_product_prices_in_db(self):
        """تحديث أسعار المنتجات في قاعدة البيانات من ملف JSON"""
        updated_count = 0
        not_found_count = 0
        
        try:
            conn = sqlite3.connect(self.db_path)
            cursor = conn.cursor()
            
            print(f"🔄 بدء تحديث أسعار المنتجات في قاعدة البيانات...")
            
            for product_name, product_data in self.json_data.items():
                base_price = product_data.get('base_purchase_price', 0)
                
                if base_price > 0:
                    # البحث عن المنتج في قاعدة البيانات
                    cursor.execute("""
                        SELECT id, purchase_price, selling_price, profit_margin 
                        FROM product 
                        WHERE name = ?
                    """, (product_name,))
                    
                    result = cursor.fetchone()
                    
                    if result:
                        product_id, old_purchase_price, old_selling_price, old_profit_margin = result
                        
                        # حساب سعر البيع الجديد بناءً على هامش الربح
                        if old_profit_margin > 0:
                            new_selling_price = base_price * (1 + old_profit_margin / 100)
                        else:
                            # إذا لم يكن هناك هامش ربح، استخدم هامش افتراضي 20%
                            new_selling_price = base_price * 1.2
                        
                        # تحديث الأسعار
                        cursor.execute("""
                            UPDATE product 
                            SET purchase_price = ?, selling_price = ?, updated_at = CURRENT_TIMESTAMP
                            WHERE id = ?
                        """, (base_price, new_selling_price, product_id))
                        
                        updated_count += 1
                        print(f"✓ تم تحديث '{product_name}': {old_purchase_price} → {base_price}")
                    else:
                        not_found_count += 1
                        print(f"❌ لم يتم العثور على '{product_name}' في قاعدة البيانات")
            
            conn.commit()
            conn.close()
            
            print(f"\n✅ تم تحديث {updated_count} منتج بنجاح!")
            print(f"❌ لم يتم العثور على {not_found_count} منتج")
            
            return updated_count
            
        except sqlite3.Error as e:
            print(f"❌ خطأ في قاعدة البيانات: {e}")
            return 0
    
    def update_warehouse_product_prices_in_db(self):
        """تحديث أسعار المنتجات المخصصة للمستودعات في قاعدة البيانات"""
        updated_count = 0
        
        try:
            conn = sqlite3.connect(self.db_path)
            cursor = conn.cursor()
            
            print(f"\n🏪 تحديث أسعار المنتجات المخصصة للمستودعات...")
            
            for product_name, product_data in self.json_data.items():
                warehouses = product_data.get('warehouses', [])
                
                for warehouse in warehouses:
                    warehouse_id = warehouse.get('warehouse_id')
                    warehouse_price = warehouse.get('specific_purchase_price', 0)
                    
                    if warehouse_id and warehouse_price > 0:
                        # البحث عن المنتج في المستودع المحدد
                        cursor.execute("""
                            SELECT id, purchase_price, selling_price, profit_margin 
                            FROM product 
                            WHERE name = ? AND warehouse_id = ?
                        """, (product_name, warehouse_id))
                        
                        result = cursor.fetchone()
                        
                        if result:
                            product_id, old_purchase_price, old_selling_price, old_profit_margin = result
                            
                            # حساب سعر البيع الجديد
                            if old_profit_margin > 0:
                                new_selling_price = warehouse_price * (1 + old_profit_margin / 100)
                            else:
                                new_selling_price = warehouse_price * 1.2
                            
                            # تحديث الأسعار
                            cursor.execute("""
                                UPDATE product 
                                SET purchase_price = ?, selling_price = ?, updated_at = CURRENT_TIMESTAMP
                                WHERE id = ?
                            """, (warehouse_price, new_selling_price, product_id))
                            
                            updated_count += 1
                            print(f"✓ تم تحديث '{product_name}' في المستودع {warehouse_id}: {old_purchase_price} → {warehouse_price}")
            
            conn.commit()
            conn.close()
            
            print(f"\n✅ تم تحديث {updated_count} منتج مخصص للمستودعات!")
            
            return updated_count
            
        except sqlite3.Error as e:
            print(f"❌ خطأ في قاعدة البيانات: {e}")
            return 0
    
    def get_database_statistics(self):
        """الحصول على إحصائيات قاعدة البيانات"""
        try:
            conn = sqlite3.connect(self.db_path)
            cursor = conn.cursor()
            
            # إجمالي المنتجات
            cursor.execute("SELECT COUNT(*) FROM product")
            total_products = cursor.fetchone()[0]
            
            # المنتجات غير المخصصة
            cursor.execute("SELECT COUNT(*) FROM product WHERE warehouse_id IS NULL")
            unspecified_products = cursor.fetchone()[0]
            
            # المنتجات المخصصة للمستودعات
            cursor.execute("SELECT COUNT(*) FROM product WHERE warehouse_id IS NOT NULL")
            warehouse_products = cursor.fetchone()[0]
            
            # توزيع المستودعات
            cursor.execute("""
                SELECT warehouse_id, COUNT(*) 
                FROM product 
                WHERE warehouse_id IS NOT NULL 
                GROUP BY warehouse_id 
                ORDER BY warehouse_id
            """)
            warehouse_distribution = dict(cursor.fetchall())
            
            conn.close()
            
            return {
                "total_products": total_products,
                "unspecified_products": unspecified_products,
                "warehouse_products": warehouse_products,
                "warehouse_distribution": warehouse_distribution
            }
            
        except sqlite3.Error as e:
            print(f"❌ خطأ في قاعدة البيانات: {e}")
            return {}
    
    def show_statistics(self):
        """عرض إحصائيات قاعدة البيانات"""
        stats = self.get_database_statistics()
        
        if stats:
            print(f"\n📊 إحصائيات قاعدة البيانات:")
            print(f"   إجمالي المنتجات: {stats['total_products']}")
            print(f"   المنتجات غير المخصصة: {stats['unspecified_products']}")
            print(f"   المنتجات المخصصة للمستودعات: {stats['warehouse_products']}")
            print(f"   توزيع المستودعات: {stats['warehouse_distribution']}")

def main():
    """الدالة الرئيسية"""
    db_path = "/Users/mac/Desktop/ndb 4/inventory (2).db"
    json_path = "/Users/mac/Desktop/ndb 4/ products_with_warehouse_purchase_prices.json"
    
    updater = DatabasePriceUpdater(db_path, json_path)
    
    print("🔄 مدير تحديث أسعار قاعدة البيانات")
    print("=" * 50)
    
    # عرض الإحصائيات الحالية
    updater.show_statistics()
    
    # تحديث أسعار المنتجات غير المخصصة
    print(f"\n🔧 تحديث أسعار المنتجات غير المخصصة...")
    unspecified_count = updater.update_product_prices_in_db()
    
    # تحديث أسعار المنتجات المخصصة للمستودعات
    print(f"\n🏪 تحديث أسعار المنتجات المخصصة للمستودعات...")
    warehouse_count = updater.update_warehouse_product_prices_in_db()
    
    # عرض الإحصائيات النهائية
    print(f"\n📊 الإحصائيات النهائية:")
    updater.show_statistics()
    
    print(f"\n✅ تم الانتهاء من تحديث الأسعار!")
    print(f"   المنتجات غير المخصصة: {unspecified_count}")
    print(f"   المنتجات المخصصة للمستودعات: {warehouse_count}")

if __name__ == "__main__":
    main()
