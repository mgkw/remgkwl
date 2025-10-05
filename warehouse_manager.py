#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
Interactive warehouse data manager for products_with_warehouse_purchase_prices.json
"""

import json
import os
from typing import Dict, List, Any, Optional

class WarehouseManager:
    def __init__(self, json_file_path: str):
        self.json_file_path = json_file_path
        self.data = self.load_data()
    
    def load_data(self) -> Dict[str, Any]:
        """Load data from JSON file"""
        try:
            with open(self.json_file_path, 'r', encoding='utf-8') as file:
                return json.load(file)
        except FileNotFoundError:
            print(f"File {self.json_file_path} not found. Creating new file.")
            return {}
        except json.JSONDecodeError as e:
            print(f"Error parsing JSON: {e}")
            return {}
    
    def save_data(self) -> bool:
        """Save data to JSON file"""
        try:
            with open(self.json_file_path, 'w', encoding='utf-8') as file:
                json.dump(self.data, file, ensure_ascii=False, indent=2)
            return True
        except Exception as e:
            print(f"Error saving data: {e}")
            return False
    
    def update_product(self, product_name: str, base_price: float = None, warehouse_updates: List[Dict] = None):
        """
        Update product information
        
        Args:
            product_name: Name of the product
            base_price: New base purchase price (optional)
            warehouse_updates: List of warehouse updates [{"warehouse_id": int, "price": float}] (optional)
        """
        if product_name not in self.data:
            self.data[product_name] = {
                "base_purchase_price": base_price or 0.0,
                "warehouses": []
            }
        
        if base_price is not None:
            self.data[product_name]["base_purchase_price"] = base_price
            print(f"✓ Updated base price for '{product_name}' to {base_price}")
        
        if warehouse_updates:
            for update in warehouse_updates:
                warehouse_id = update["warehouse_id"]
                price = update["price"]
                
                # Check if warehouse already exists
                warehouse_found = False
                for warehouse in self.data[product_name]["warehouses"]:
                    if warehouse["warehouse_id"] == warehouse_id:
                        warehouse["specific_purchase_price"] = price
                        warehouse_found = True
                        break
                
                if not warehouse_found:
                    self.data[product_name]["warehouses"].append({
                        "warehouse_id": warehouse_id,
                        "specific_purchase_price": price
                    })
                
                print(f"✓ Updated warehouse {warehouse_id} price for '{product_name}' to {price}")
    
    def get_product_info(self, product_name: str) -> Optional[Dict[str, Any]]:
        """Get information about a product"""
        return self.data.get(product_name)
    
    def search_products(self, search_term: str) -> List[str]:
        """Search for products containing the search term"""
        search_term = search_term.lower()
        return [
            name for name in self.data.keys() 
            if search_term in name.lower()
        ]
    
    def show_product_details(self, product_name: str):
        """Display detailed information about a product"""
        product_info = self.get_product_info(product_name)
        if not product_info:
            print(f"❌ Product '{product_name}' not found")
            return
        
        print(f"\n📦 Product: {product_name}")
        print(f"💰 Base Price: {product_info['base_purchase_price']}")
        print(f"🏪 Warehouses ({len(product_info['warehouses'])}):")
        
        if product_info['warehouses']:
            for warehouse in product_info['warehouses']:
                print(f"   - Warehouse {warehouse['warehouse_id']}: {warehouse['specific_purchase_price']}")
        else:
            print("   - No warehouse-specific prices")
    
    def show_summary(self):
        """Show summary of all data"""
        total_products = len(self.data)
        products_with_warehouses = sum(
            1 for product in self.data.values() 
            if product.get("warehouses", [])
        )
        
        warehouse_counts = {}
        for product in self.data.values():
            for warehouse in product.get("warehouses", []):
                warehouse_id = warehouse["warehouse_id"]
                warehouse_counts[warehouse_id] = warehouse_counts.get(warehouse_id, 0) + 1
        
        print(f"\n📊 Data Summary:")
        print(f"   Total Products: {total_products}")
        print(f"   Products with Warehouses: {products_with_warehouses}")
        print(f"   Warehouse Distribution: {warehouse_counts}")

def main():
    """Interactive main function"""
    json_file = "/Users/mac/Desktop/ndb 4/ products_with_warehouse_purchase_prices.json"
    manager = WarehouseManager(json_file)
    
    print("🏪 Warehouse Data Manager")
    print("=" * 50)
    
    # Show current summary
    manager.show_summary()
    
    # Example usage
    print("\n🔧 Example Operations:")
    
    # Update a product with new data
    product_name = "منضدة ام 50"
    new_base_price = 45000.0
    warehouse_updates = [
        {"warehouse_id": 1, "price": 50000.0},
        {"warehouse_id": 2, "price": 48000.0},
        {"warehouse_id": 3, "price": 47000.0}
    ]
    
    print(f"\n📝 Updating product: {product_name}")
    manager.update_product(product_name, new_base_price, warehouse_updates)
    
    # Show updated product details
    manager.show_product_details(product_name)
    
    # Save changes
    if manager.save_data():
        print("\n✅ Data saved successfully!")
    else:
        print("\n❌ Error saving data!")
    
    # Show final summary
    manager.show_summary()

if __name__ == "__main__":
    main()
