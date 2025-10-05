#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
Script to export product data with specific purchase prices per warehouse and user
"""

import sqlite3
import csv
import json
from datetime import datetime

def export_product_prices():
    """Export product data with specific purchase prices for each warehouse and user"""
    
    # Connect to database
    conn = sqlite3.connect('inventory (2).db')
    cursor = conn.cursor()
    
    # Main query to get all product data with specific purchase prices
    query = """
    SELECT 
        p.id as product_id,
        p.name as product_name,
        p.purchase_price as base_purchase_price,
        w.name as warehouse,
        u.username as user,
        pi.unit_price as specific_purchase_price,
        pur.purchase_date,
        pur.supplier_name,
        pi.quantity as purchase_quantity,
        pi.total_price as total_purchase_price
    FROM product p
    LEFT JOIN purchase_item pi ON p.id = pi.product_id
    LEFT JOIN purchase pur ON pi.purchase_id = pur.id
    LEFT JOIN warehouse w ON pur.warehouse_id = w.id
    LEFT JOIN user u ON pur.created_by = u.id
    ORDER BY p.id, w.name, u.username, pur.purchase_date DESC;
    """
    
    cursor.execute(query)
    results = cursor.fetchall()
    
    # Get column names
    column_names = [description[0] for description in cursor.description]
    
    # Export to CSV
    csv_filename = f"product_prices_export_{datetime.now().strftime('%Y%m%d_%H%M%S')}.csv"
    with open(csv_filename, 'w', newline='', encoding='utf-8') as csvfile:
        writer = csv.writer(csvfile)
        writer.writerow(column_names)
        writer.writerows(results)
    
    # Export to JSON
    json_filename = f"product_prices_export_{datetime.now().strftime('%Y%m%d_%H%M%S')}.json"
    data = []
    for row in results:
        data.append(dict(zip(column_names, row)))
    
    with open(json_filename, 'w', encoding='utf-8') as jsonfile:
        json.dump(data, jsonfile, ensure_ascii=False, indent=2, default=str)
    
    # Print summary
    print(f"تم تصدير {len(results)} سجل")
    print(f"ملف CSV: {csv_filename}")
    print(f"ملف JSON: {json_filename}")
    
    # Show sample data
    print("\nعينة من البيانات:")
    print("-" * 100)
    for i, row in enumerate(results[:10]):
        print(f"{i+1}. المنتج: {row[1]} | السعر الأساسي: {row[2]} | المخزن: {row[3]} | المستخدم: {row[4]} | السعر المخصص: {row[5]}")
    
    conn.close()
    return csv_filename, json_filename

if __name__ == "__main__":
    export_product_prices()
