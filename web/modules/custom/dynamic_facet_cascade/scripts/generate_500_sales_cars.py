#!/usr/bin/env python3
import os
import json
import sys
import argparse
import time

try:
    import requests
except ImportError:
    print("Error: The 'requests' library is required to run this script.")
    print("Please install it on your host using: pip install requests")
    sys.exit(1)

def main():
    print("=== AUTO SALES DATA GENERATOR VIA LOCAL OLLAMA (500 NODES) ===")
    
    # Parse CLI Arguments
    parser = argparse.ArgumentParser(description="Automotive Sales Data Generator via local Ollama")
    parser.add_argument("--model", type=str, default="gemma4:latest", help="Ollama model name to use")
    args = parser.parse_args()
    
    # 1. Paths Setup
    script_dir = os.path.dirname(os.path.abspath(__file__))
    cars_dir = os.path.join(script_dir, '..', 'collections', 'cars')
    os.makedirs(cars_dir, exist_ok=True)
    sales_path = os.path.join(cars_dir, 'sales_cars_500.json')

    # 2. Ollama Configuration
    ollama_url = "http://localhost:11434/api/generate"
    model_name = args.model
    
    # Verify Ollama is running
    try:
        tags_response = requests.get("http://localhost:11434/api/tags")
        if tags_response.status_code == 200:
            models_list = [m['name'] for m in tags_response.json().get('models', [])]
            if model_name not in models_list:
                # Check for partial match
                matched = [m for m in models_list if model_name in m]
                if matched:
                    model_name = matched[0]
                elif "gemma4:latest" in models_list:
                    model_name = "gemma4:latest"
                elif models_list:
                    model_name = models_list[0]
        else:
            raise Exception("Ollama service returned non-200 code.")
    except Exception as e:
        print(f"CRITICAL ERROR: Cannot connect to Ollama REST API. Error: {e}")
        print("Please make sure Ollama is running (`ollama serve`) and accessible.")
        return

    # JSON Schema definition
    schema = {
        "type": "object",
        "properties": {
            "cars": {
                "type": "array",
                "items": {
                    "type": "object",
                    "properties": {
                        "title": {"type": "string"},
                        "brand": {"type": "string"},
                        "model": {"type": "string"},
                        "version": {"type": "string"},
                        "year": {"type": "string"},
                        "mileage": {"type": "integer"},
                        "price": {"type": "integer"},
                        "transmission": {"type": "string", "enum": ["automatic", "manual", "cvt"]},
                        "paperwork": {"type": "string", "enum": ["clean", "salvage", "rebuilt", "missing"]},
                        "vin": {"type": "string"},
                        "color_r": {"type": "integer"},
                        "color_g": {"type": "integer"},
                        "color_b": {"type": "integer"},
                        "car_type": {"type": "string", "enum": ["sedan", "suv", "sports", "pickup", "hatchback", "electric"]},
                        "address": {
                            "type": "object",
                            "properties": {
                                "country_code": {"type": "string"},
                                "administrative_area": {"type": "string"},
                                "locality": {"type": "string"},
                                "postal_code": {"type": "string"},
                                "address_line1": {"type": "string"}
                            },
                            "required": ["country_code", "administrative_area", "locality", "postal_code", "address_line1"]
                        }
                    },
                    "required": [
                        "title", "brand", "model", "version", "year", 
                        "mileage", "price", "transmission", "paperwork", 
                        "vin", "color_r", "color_g", "color_b", 
                        "car_type", "address"
                    ]
                }
            }
        },
        "required": ["cars"]
    }

    # Load existing progress if any
    all_cars = []
    if os.path.exists(sales_path):
        try:
            with open(sales_path, 'r', encoding='utf-8') as f:
                all_cars = json.load(f)
            print(f"Loaded {len(all_cars)} existing vehicle entries from {sales_path}")
        except Exception as e:
            print(f"Warning: Could not load existing file: {e}. Starting fresh.")

    # Define the 20 batches
    batches = [
        {"id": 1, "theme": "Japanese Sedans and Economy Cars (Toyota, Honda, Nissan)"},
        {"id": 2, "theme": "Japanese SUVs and Crossovers (Toyota, Subaru, Mazda)"},
        {"id": 3, "theme": "American Pickup Trucks and Utility Vehicles (Ford, Chevy, GMC)"},
        {"id": 4, "theme": "American Muscle Cars and Sports Cars (Ford, Chevy, Dodge)"},
        {"id": 5, "theme": "German Luxury Sedans (BMW, Mercedes-Benz, Audi)"},
        {"id": 6, "theme": "German Luxury SUVs (Porsche, BMW, Audi)"},
        {"id": 7, "theme": "Italian and European Sports Cars (Porsche, Ferrari, Alfa Romeo)"},
        {"id": 8, "theme": "Korean Modern Commuter Cars (Hyundai, Kia)"},
        {"id": 9, "theme": "Korean Modern SUVs and Vans (Hyundai, Kia)"},
        {"id": 10, "theme": "Premium Electric Vehicles (Tesla, Rivian, Lucid)"},
        {"id": 11, "theme": "Mainstream Electric and Hybrid Vehicles (Nissan Leaf, Toyota Prius, Chevy Bolt)"},
        {"id": 12, "theme": "Rugged Offroad Vehicles (Jeep Wrangler, Ford Bronco, Land Rover)"},
        {"id": 13, "theme": "British and Swedish Luxury Vehicles (Jaguar, Land Rover, Volvo)"},
        {"id": 14, "theme": "Subaru All-Wheel Drive Wagons and Sedans (Outback, Forester, Impreza)"},
        {"id": 15, "theme": "Sporty Hatchbacks and Compacts (Volkswagen Golf, Honda Civic, Mazda 3)"},
        {"id": 16, "theme": "Luxury Sedans and Executive Coupes (Lexus, Genesis, Infiniti)"},
        {"id": 17, "theme": "Large and Family SUVs (GMC Yukon, Chevy Tahoe, Ford Expedition)"},
        {"id": 18, "theme": "Compact SUVs and Crossovers (Hyundai Tucson, Kia Sportage, Nissan Rogue)"},
        {"id": 19, "theme": "Vintage and Classic Modern Cars (2000-2015 era collector cars like Mazda Miata, Honda S2000)"},
        {"id": 20, "theme": "Diverse Mix of Top-Selling Commuter Cars (Toyota Corolla, Ford Focus, Honda Accord)"}
    ]

    # Calculate starting batch index based on existing entries
    start_batch_idx = len(all_cars) // 20
    print(f"Skipping the first {start_batch_idx} batches that are already completed.")

    for i in range(start_batch_idx, len(batches)):
        batch = batches[i]
        print(f"\n--- Batch {batch['id']}/20: {batch['theme']} ---")
        prompt = f"""Act as a professional automotive database generator.
Generate a comprehensive list of exactly 25 vehicle listings.
Theme of this batch: {batch['theme']}.
All vehicles MUST be real-world production models produced between 2020 and 2026 (or very late classic collectable models if relevant to the theme).
The years, brands (makes), models, and versions (trims) MUST correspond to real-world vehicles.
For each vehicle, generate realistic sales-related metadata:
- title: e.g. \"2024 Toyota RAV4 XLE\"
- brand: e.g. \"Toyota\"
- model: e.g. \"RAV4\"
- version: e.g. \"XLE\"
- year: e.g. \"2024\"
- mileage: integer, realistic odometer reading (e.g. 500 to 120000)
- price: integer, realistic selling price in USD (e.g. 8000 to 150000)
- transmission: automatic, manual, or cvt
- paperwork: clean, salvage, rebuilt, or missing (mostly clean)
- vin: a realistic 17-character vehicle identification number
- color_r, color_g, color_b: integer values (0-255) representing the car color
- car_type: MUST be one of: sedan, suv, sports, pickup, hatchback, electric
- address: a realistic US address details including country_code (\"US\"), administrative_area (state abbreviation, e.g. \"CA\"), locality (city, e.g. \"Los Angeles\"), postal_code (e.g. \"90001\"), address_line1 (e.g. \"100 Fig Street\").
"""
        payload = {
            "model": model_name,
            "prompt": prompt,
            "format": schema,
            "stream": False,
            "options": {
                "temperature": 0.3,
                "num_predict": 8192
            }
        }
        
        retries = 3
        while retries > 0:
            try:
                print(f"Sending batch {batch['id']} request to Ollama...")
                start_time = time.time()
                response = requests.post(ollama_url, json=payload, timeout=240)
                elapsed = time.time() - start_time
                print(f"Ollama responded in {elapsed:.2f} seconds.")
                
                if response.status_code != 200:
                    retries -= 1
                    continue
                    
                response_json = response.json()
                raw_text = response_json.get("response", "").strip()
                
                try:
                    data = json.loads(raw_text)
                except json.JSONDecodeError:
                    if "```" in raw_text:
                        raw_text = raw_text.split("```")[1]
                        if raw_text.startswith("json"):
                            raw_text = raw_text[4:]
                        raw_text = raw_text.strip()
                    data = json.loads(raw_text)
                    
                cars = data.get("cars", [])
                print(f"Successfully generated {len(cars)} vehicles for this batch.")
                all_cars.extend(cars)
                
                # Save progress after each batch
                with open(sales_path, 'w', encoding='utf-8') as f:
                    json.dump(all_cars, f, indent=2, ensure_ascii=False)
                print(f"Saved progress. Total entries: {len(all_cars)}")
                break
            except Exception as ex:
                print(f"Error in batch {batch['id']} (retrying, {retries-1} left): {ex}")
                retries -= 1
                time.sleep(2)
        
        if retries == 0:
            print(f"Critical: Failed to generate batch {batch['id']} after 3 attempts.")
            sys.exit(1)

    print(f"\nCompleted primary batches. Total generated vehicles: {len(all_cars)}")
    
    # If we didn't reach 500 nodes, keep generating mixed batches until we do.
    extra_batch_id = 21
    while len(all_cars) < 500:
        print(f"\n--- Extra Batch {extra_batch_id}: Dynamic Mixed Vehicles (Target: 500, Current: {len(all_cars)}) ---")
        prompt = """Act as a professional automotive database generator.
Generate a comprehensive list of exactly 25 vehicle listings.
All vehicles MUST be real-world production models produced between 2020 and 2026.
Ensure they are a diverse mix of brands and models, and do not repeat previous ones if possible.
For each vehicle, generate realistic sales-related metadata:
- title: e.g. "2024 Toyota RAV4 XLE"
- brand: e.g. "Toyota"
- model: e.g. "RAV4"
- version: e.g. "XLE"
- year: e.g. "2024"
- mileage: integer, realistic odometer reading (e.g. 500 to 120000)
- price: integer, realistic selling price in USD (e.g. 8000 to 150000)
- transmission: automatic, manual, or cvt
- paperwork: clean, salvage, rebuilt, or missing (mostly clean)
- vin: a realistic 17-character vehicle identification number
- color_r, color_g, color_b: integer values (0-255) representing the car color
- car_type: MUST be one of: sedan, suv, sports, pickup, hatchback, electric
- address: a realistic US address details including country_code "US", administrative_area (state abbreviation, e.g. "CA"), locality (city, e.g. "Los Angeles"), postal_code (e.g. "90001"), address_line1 (e.g. "100 Fig Street").
"""
        payload = {
            "model": model_name,
            "prompt": prompt,
            "format": schema,
            "stream": False,
            "options": {
                "temperature": 0.5,
                "num_predict": 8192
            }
        }
        
        retries = 3
        while retries > 0:
            try:
                print(f"Sending extra batch {extra_batch_id} request to Ollama...")
                start_time = time.time()
                response = requests.post(ollama_url, json=payload, timeout=240)
                elapsed = time.time() - start_time
                print(f"Ollama responded in {elapsed:.2f} seconds.")
                
                if response.status_code != 200:
                    retries -= 1
                    continue
                    
                response_json = response.json()
                raw_text = response_json.get("response", "").strip()
                
                try:
                    data = json.loads(raw_text)
                except json.JSONDecodeError:
                    if "```" in raw_text:
                        raw_text = raw_text.split("```")[1]
                        if raw_text.startswith("json"):
                            raw_text = raw_text[4:]
                        raw_text = raw_text.strip()
                    data = json.loads(raw_text)
                    
                cars = data.get("cars", [])
                print(f"Successfully generated {len(cars)} vehicles for extra batch {extra_batch_id}.")
                all_cars.extend(cars)
                
                # Save progress
                with open(sales_path, 'w', encoding='utf-8') as f:
                    json.dump(all_cars, f, indent=2, ensure_ascii=False)
                print(f"Saved progress. Total entries: {len(all_cars)}")
                break
            except Exception as ex:
                print(f"Error in extra batch {extra_batch_id} (retrying, {retries-1} left): {ex}")
                retries -= 1
                time.sleep(2)
        
        if retries == 0:
            print(f"Warning: Failed to generate extra batch {extra_batch_id}, stopping to avoid infinite loop.")
            break
            
        extra_batch_id += 1

    print(f"\nFinal count of generated vehicles: {len(all_cars)}")

if __name__ == '__main__':
    main()
