#!/usr/bin/env python3
import os
import json
import random
import string

def generate_random_vin():
    chars = string.ascii_uppercase + string.digits
    # Exclude I, O, Q which are not allowed in VINs
    chars = chars.replace('I', '').replace('O', '').replace('Q', '')
    return ''.join(random.choices(chars, k=17))

def main():
    script_dir = os.path.dirname(os.path.abspath(__file__))
    cars_dir = os.path.join(script_dir, '..', 'collections', 'cars')
    sales_path = os.path.join(cars_dir, 'sales_cars_500.json')
    
    if not os.path.exists(sales_path):
        print(f"Error: {sales_path} does not exist. Run the Ollama generator to seed some cars first.")
        return
        
    with open(sales_path, 'r', encoding='utf-8') as f:
        seeds = json.load(f)
        
    if not seeds:
        print("Error: seed file is empty.")
        return
        
    print(f"Loaded {len(seeds)} seed vehicles from Ollama generation.")
    
    cities = [
        ("NY", "New York", "10001"),
        ("CA", "Los Angeles", "90001"),
        ("IL", "Chicago", "60601"),
        ("TX", "Houston", "77001"),
        ("AZ", "Phoenix", "85001"),
        ("PA", "Philadelphia", "19101"),
        ("TX", "San Antonio", "78201"),
        ("CA", "San Diego", "92101"),
        ("TX", "Dallas", "75201"),
        ("CA", "San Jose", "95101"),
        ("TX", "Austin", "78701"),
        ("FL", "Jacksonville", "32201"),
        ("CA", "San Francisco", "94101"),
        ("IN", "Indianapolis", "46201"),
        ("OH", "Columbus", "43201"),
        ("TX", "Fort Worth", "76101"),
        ("NC", "Charlotte", "28201"),
        ("MI", "Detroit", "48201"),
        ("TX", "El Paso", "79901"),
        ("WA", "Seattle", "98101"),
        ("CO", "Denver", "80201"),
        ("DC", "Washington", "20001"),
        ("MA", "Boston", "02101"),
        ("MD", "Baltimore", "21201"),
        ("TN", "Nashville", "37201"),
        ("OR", "Portland", "97201"),
        ("NV", "Las Vegas", "89101"),
        ("GA", "Atlanta", "30301"),
        ("FL", "Miami", "33101"),
        ("LA", "New Orleans", "70101")
    ]
    
    transmissions = ["automatic", "manual", "cvt"]
    paperworks = ["clean", "salvage", "rebuilt", "missing"]
    
    # We want exactly 500 items
    target_count = 500
    all_cars = list(seeds)
    
    # Track unique combinations to avoid exact duplicates
    vins = {car['vin'] for car in all_cars}
    
    attempts = 0
    while len(all_cars) < target_count and attempts < 10000:
        attempts += 1
        # Select a random seed car
        seed = random.choice(seeds)
        
        # Determine a new year slightly modified
        try:
            year_int = int(seed['year'])
        except ValueError:
            year_int = 2024
        
        year_offset = random.choice([-2, -1, 0, 1, 2])
        new_year = str(max(2018, min(2026, year_int + year_offset)))
        
        # New mileage and price (newer cars are pricier, older/high mileage cars are cheaper)
        new_mileage = random.randint(500, 130000)
        
        price_factor = 1.0
        if int(new_year) < 2024:
            price_factor -= (2024 - int(new_year)) * 0.08
        if new_mileage > 50000:
            price_factor -= (new_mileage - 50000) / 100000 * 0.15
            
        price_factor = max(0.4, price_factor)
        new_price = int(seed['price'] * price_factor)
        
        # Generate new title matching the new year
        new_title = seed['title'].replace(seed['year'], new_year)
        
        # Generate unique VIN
        new_vin = generate_random_vin()
        while new_vin in vins:
            new_vin = generate_random_vin()
        vins.add(new_vin)
        
        # Random city
        state, city, zip_code = random.choice(cities)
        
        new_car = {
            "title": new_title,
            "brand": seed['brand'],
            "model": seed['model'],
            "version": seed['version'],
            "year": new_year,
            "mileage": new_mileage,
            "price": new_price,
            "transmission": random.choice(transmissions) if random.random() > 0.8 else seed['transmission'],
            "paperwork": random.choices(paperworks, weights=[85, 8, 5, 2])[0],
            "vin": new_vin,
            "color_r": random.randint(0, 255) if random.random() > 0.7 else seed['color_r'],
            "color_g": random.randint(0, 255) if random.random() > 0.7 else seed['color_g'],
            "color_b": random.randint(0, 255) if random.random() > 0.7 else seed['color_b'],
            "car_type": seed.get('car_type', 'sedan'),
            "address": {
                "country_code": "US",
                "administrative_area": state,
                "locality": city,
                "postal_code": zip_code,
                "address_line1": f"{random.randint(100, 9900)} {random.choice(['Main St', 'Oak Ave', 'Pine Rd', 'Maple Dr', 'Fig St', 'Broadway'])}"
            }
        }
        
        all_cars.append(new_car)
        
    print(f"Scaled dataset from {len(seeds)} to {len(all_cars)} items.")
    
    with open(sales_path, 'w', encoding='utf-8') as f:
        json.dump(all_cars, f, indent=2, ensure_ascii=False)
    print(f"Successfully wrote {len(all_cars)} cars to {sales_path}")

if __name__ == '__main__':
    main()
