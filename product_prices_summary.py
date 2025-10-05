#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
Comprehensive summary of product prices and purchase data
"""

import sqlite3
import csv
from datetime import datetime

def generate_summary_report():
    """Generate comprehensive summary report of product prices"""
    
    conn = sqlite3.connect('inventory (2).db')
    cursor = conn.cursor()
    
    print("=" * 80)
    print("تقرير شامل لبيانات المنتجات والأسعار")
    print("=" * 80)
    
    # 1. Basic statistics
    cursor.execute("SELECT COUNT(*) FROM product")
    total_products = cursor.fetchone()[0]
    
    cursor.execute("SELECT COUNT(*) FROM warehouse")
    total_warehouses = cursor.fetchone()[0]
    
    cursor.execute("SELECT COUNT(*) FROM user")
    total_users = cursor.fetchone()[0]
    
    cursor.execute("SELECT COUNT(*) FROM purchase_item")
    total_purchase_items = cursor.fetchone()[0]
    
    print(f"\n📊 الإحصائيات الأساسية:")
    print(f"- إجمالي المنتجات: {total_products}")
    print(f"- إجمالي المخازن: {total_warehouses}")
    print(f"- إجمالي المستخدمين: {total_users}")
    print(f"- إجمالي عناصر المشتريات: {total_purchase_items}")
    
    # 2. Products with and without purchases
    cursor.execute("""
        SELECT 
            COUNT(DISTINCT p.id) as products_with_purchases
        FROM product p
        INNER JOIN purchase_item pi ON p.id = pi.product_id
    """)
    products_with_purchases = cursor.fetchone()[0]
    products_without_purchases = total_products - products_with_purchases
    
    print(f"\n📦 حالة المنتجات:")
    print(f"- منتجات لها مشتريات: {products_with_purchases}")
    print(f"- منتجات بدون مشتريات: {products_without_purchases}")
    
    # 3. Warehouse and user distribution
    print(f"\n🏪 توزيع المخازن والمستخدمين:")
    cursor.execute("SELECT name FROM warehouse ORDER BY name")
    warehouses = cursor.fetchall()
    for i, (warehouse,) in enumerate(warehouses, 1):
        print(f"  {i}. {warehouse}")
    
    print(f"\n👥 المستخدمين:")
    cursor.execute("SELECT username FROM user ORDER BY username")
    users = cursor.fetchall()
    for i, (user,) in enumerate(users, 1):
        print(f"  {i}. {user}")
    
    # 4. Price analysis
    print(f"\n💰 تحليل الأسعار:")
    cursor.execute("""
        SELECT 
            MIN(purchase_price) as min_base_price,
            MAX(purchase_price) as max_base_price,
            AVG(purchase_price) as avg_base_price
        FROM product
    """)
    price_stats = cursor.fetchone()
    print(f"- أقل سعر أساسي: {price_stats[0]:,.0f}")
    print(f"- أعلى سعر أساسي: {price_stats[1]:,.0f}")
    print(f"- متوسط السعر الأساسي: {price_stats[2]:,.0f}")
    
    # 5. Recent purchases
    print(f"\n📅 آخر المشتريات:")
    cursor.execute("""
        SELECT 
            p.name,
            w.name as warehouse,
            u.username,
            pi.unit_price,
            pur.purchase_date
        FROM purchase_item pi
        JOIN purchase pur ON pi.purchase_id = pur.id
        JOIN product p ON pi.product_id = p.id
        JOIN warehouse w ON pur.warehouse_id = w.id
        JOIN user u ON pur.created_by = u.id
        ORDER BY pur.purchase_date DESC
        LIMIT 10
    """)
    recent_purchases = cursor.fetchall()
    
    for i, (product, warehouse, user, price, date) in enumerate(recent_purchases, 1):
        print(f"  {i}. {product} | {warehouse} | {user} | {price:,.0f} | {date}")
    
    # 6. Products with multiple prices
    print(f"\n🔄 المنتجات بأكثر من سعر:")
    cursor.execute("""
        SELECT 
            p.name,
            COUNT(DISTINCT pi.unit_price) as price_variations,
            MIN(pi.unit_price) as min_price,
            MAX(pi.unit_price) as max_price
        FROM product p
        JOIN purchase_item pi ON p.id = pi.product_id
        GROUP BY p.id, p.name
        HAVING COUNT(DISTINCT pi.unit_price) > 1
        ORDER BY price_variations DESC
        LIMIT 10
    """)
    price_variations = cursor.fetchall()
    
    for product, variations, min_price, max_price in price_variations:
        print(f"  - {product}: {variations} أسعار مختلفة (من {min_price:,.0f} إلى {max_price:,.0f})")
    
    conn.close()
    
    print(f"\n✅ تم إنشاء التقرير بنجاح!")
    print(f"📁 الملفات المصدرة:")
    print(f"  - product_prices_export_*.csv (جميع بيانات المشتريات)")
    print(f"  - latest_prices_export_*.csv (آخر أسعار لكل منتج ومخزن ومستخدم)")

if __name__ == "__main__":
    generate_summary_report()
