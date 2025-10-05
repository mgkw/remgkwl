#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
Script to export latest purchase prices per product, warehouse, and user
"""

import sqlite3
import csv
import json
from datetime import datetime

def export_latest_prices():
    """Export latest purchase prices for each product per warehouse and user"""
    
    # Connect to database
    conn = sqlite3.connect('inventory (2).db')
    cursor = conn.cursor()
    
    # Query to get latest purchase price for each product per warehouse and user
    query = """
    SELECT 
        p.id as product_id,
        p.name as product_name,
        p.purchase_price as base_purchase_price,
        w.name as warehouse,
        u.username as user,
        latest_purchases.unit_price as latest_purchase_price,
        pur.purchase_date as latest_purchase_date,
        pur.supplier_name
    FROM product p
    LEFT JOIN (
        SELECT 
            pi.product_id,
            pi.unit_price,
            pi.purchase_id,
            ROW_NUMBER() OVER (PARTITION BY pi.product_id, pur.warehouse_id, pur.created_by ORDER BY pur.purchase_date DESC) as rn
        FROM purchase_item pi
        JOIN purchase pur ON pi.purchase_id = pur.id
    ) latest_purchases ON p.id = latest_purchases.product_id AND latest_purchases.rn = 1
    LEFT JOIN purchase pur ON latest_purchases.purchase_id = pur.id
    LEFT JOIN warehouse w ON pur.warehouse_id = w.id
    LEFT JOIN user u ON pur.created_by = u.id
    ORDER BY p.id, w.name, u.username;
    """
    
    cursor.execute(query)
    results = cursor.fetchall()
    
    # Get column names
    column_names = [description[0] for description in cursor.description]
    
    # Export to CSV
    csv_filename = f"latest_prices_export_{datetime.now().strftime('%Y%m%d_%H%M%S')}.csv"
    with open(csv_filename, 'w', newline='', encoding='utf-8') as csvfile:
        writer = csv.writer(csvfile)
        writer.writerow(column_names)
        writer.writerows(results)
    
    # Export to JSON
    json_filename = f"latest_prices_export_{datetime.now().strftime('%Y%m%d_%H%M%S')}.json"
    data = []
    for row in results:
        data.append(dict(zip(column_names, row)))
    
    with open(json_filename, 'w', encoding='utf-8') as jsonfile:
        json.dump(data, jsonfile, ensure_ascii=False, indent=2, default=str)
    
    # Print summary
    print(f"تم تصدير {len(results)} سجل (آخر أسعار الشراء لكل منتج ومخزن ومستخدم)")
    print(f"ملف CSV: {csv_filename}")
    print(f"ملف JSON: {json_filename}")
    
    # Show sample data
    print("\nعينة من البيانات (آخر أسعار الشراء):")
    print("-" * 120)
    for i, row in enumerate(results[:15]):
        if row[3] and row[4]:  # Only show records with warehouse and user
            print(f"{i+1}. المنتج: {row[1]} | السعر الأساسي: {row[2]} | المخزن: {row[3]} | المستخدم: {row[4]} | آخر سعر شراء: {row[5]} | التاريخ: {row[6]}")
    
    # Statistics
    products_with_purchases = len([r for r in results if r[3] and r[4]])
    products_without_purchases = len([r for r in results if not r[3] or not r[4]])
    
    print(f"\nإحصائيات:")
    print(f"- المنتجات التي لها مشتريات: {products_with_purchases}")
    print(f"- المنتجات بدون مشتريات: {products_without_purchases}")
    
    conn.close()
    return csv_filename, json_filename

if __name__ == "__main__":
    export_latest_prices()
