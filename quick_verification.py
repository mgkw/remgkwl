#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
سكريبت سريع للتحقق من نتائج التحديث
"""

import sqlite3
import psycopg2
from typing import Dict, List, Any

def quick_verification():
    """التحقق السريع من النتائج"""
    
    # إعدادات قاعدة البيانات المحلية
    local_db = "/Users/mac/Desktop/ndb 4/inventory (2).db"
    
    # إعدادات PostgreSQL
    pg_config = {
        'host': 'postgresql-202959-0.cloudclusters.net',
        'port': '19988',
        'database': 'mgkw',
        'user': 'user',
        'password': 'Mm11223344'
    }
    
    try:
        # الحصول على عينة من قاعدة البيانات المحلية
        conn_local = sqlite3.connect(local_db)
        cursor_local = conn_local.cursor()
        cursor_local.execute("""
            SELECT name, purchase_price 
            FROM product 
            WHERE warehouse_id IS NULL 
            ORDER BY name 
            LIMIT 10
        """)
        local_products = cursor_local.fetchall()
        conn_local.close()
        
        # الحصول على عينة من PostgreSQL
        conn_pg = psycopg2.connect(**pg_config)
        cursor_pg = conn_pg.cursor()
        cursor_pg.execute("""
            SELECT name, purchase_price 
            FROM products 
            WHERE is_unspecialized = true 
            ORDER BY name 
            LIMIT 10
        """)
        pg_products = cursor_pg.fetchall()
        conn_pg.close()
        
        print("🔍 التحقق السريع من النتائج:")
        print("=" * 50)
        
        print(f"\n📱 قاعدة البيانات المحلية (أول 10):")
        for name, price in local_products:
            print(f"   {name}: {price:,.2f}")
        
        print(f"\n🐘 PostgreSQL (أول 10):")
        for name, price in pg_products:
            price_float = float(price) if price else 0
            print(f"   {name}: {price_float:,.2f}")
        
        # مقارنة سريعة
        print(f"\n🔄 مقارنة سريعة:")
        matches = 0
        for local_name, local_price in local_products:
            for pg_name, pg_price in pg_products:
                if local_name == pg_name:
                    pg_price_float = float(pg_price) if pg_price else 0
                    diff = abs(local_price - pg_price_float)
                    if diff < 0.01:
                        matches += 1
                        print(f"   ✅ {local_name}: مطابق")
                    else:
                        print(f"   ❌ {local_name}: {local_price:,.2f} vs {pg_price_float:,.2f} (فرق: {diff:,.2f})")
                    break
        
        print(f"\n📊 النتائج:")
        print(f"   مطابق: {matches}/{len(local_products)}")
        
        if matches == len(local_products):
            print(f"   ✅ جميع الأسعار مطابقة!")
        else:
            print(f"   ⚠️ يوجد {len(local_products) - matches} اختلاف")
        
    except Exception as e:
        print(f"❌ خطأ: {e}")

if __name__ == "__main__":
    quick_verification()
