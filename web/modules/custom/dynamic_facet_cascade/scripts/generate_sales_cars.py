#!/usr/bin/env python3
import os
import json
import sys
import argparse

try:
    import requests
except ImportError:
    print("Error: The 'requests' library is required to run this script.")
    print("Please install it on your host using: pip install requests")
    sys.exit(1)

def main():
    print("=== AUTO SALES DATA GENERATOR VIA LOCAL OLLAMA ===")
    
    # Parse CLI Arguments
    parser = argparse.ArgumentParser(description="Automotive Sales Data Generator via local Ollama")
    parser.add_argument("--model", type=str, default="gemma4:latest", help="Ollama model name to use")
    args = parser.parse_args()
    
    # 1. Paths Setup
    script_dir = os.path.dirname(os.path.abspath(__file__))
    cars_dir = os.path.join(script_dir, '..', 'collections', 'cars')
    os.makedirs(cars_dir, exist_ok=True)
    sales_path = os.path.join(cars_dir, 'sales_cars.json')

    # 2. Ollama Configuration
    ollama_url = "http://localhost:11434/api/generate"
    model_name = args.model
    
    # Verify Ollama is running and check if the model exists
    try:
        tags_response = requests.get("http://localhost:11434/api/tags")
        if tags_response.status_code == 200:
            models_list = [m['name'] for m in tags_response.json().get('models', [])]
            if model_name not in models_list:
                print(f"Warning: Model '{model_name}' not found in local Ollama models.")
                # Check for partial match
                matched = [m for m in models_list if model_name in m]
                if matched:
                    model_name = matched[0]
                    print(f"Using closest match: {model_name}")
                elif "gemma4:latest" in models_list:
                    model_name = "gemma4:latest"
                    print("Falling back to gemma4:latest")
                elif models_list:
                    model_name = models_list[0]
                    print(f"Falling back to first available model: {model_name}")
                else:
                    raise Exception("No local models found in Ollama.")
            else:
                print(f"Using Ollama model: {model_name}")
        else:
            raise Exception("Ollama service returned non-200 code.")
    except Exception as e:
        print(f"CRITICAL ERROR: Cannot connect to Ollama REST API. Error: {e}")
        print("Please make sure Ollama is running (`ollama serve`) and accessible.")
        return

    # JSON Schema definition to enforce structured list outputs from Ollama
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
                        "image_description": {"type": "string"},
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
                        "image_description", "address"
                    ]
                }
            }
        },
        "required": ["cars"]
    }

    prompt = """Act as a professional automotive database generator for a premium car sales site.
Generate a comprehensive list of exactly 15 vehicle listings.
All vehicles MUST be real-world production models produced between 2020 and 2026 (such as Toyota RAV4, Ford Mustang, Tesla Model Y, BMW 3 Series, Honda Civic).
The years, brands (makes), models, and versions (trims) MUST correspond to real-world vehicles.
For each vehicle, generate realistic sales-related metadata:
- title: e.g. "2024 Toyota RAV4 XLE"
- brand: e.g. "Toyota"
- model: e.g. "RAV4"
- version: e.g. "XLE"
- year: e.g. "2024"
- mileage: integer, realistic odometer reading (e.g. 5000 to 75000)
- price: integer, realistic selling price in USD (e.g. 15000 to 95000)
- transmission: automatic, manual, or cvt
- paperwork: clean, salvage, rebuilt, or missing (mostly clean)
- vin: a realistic 17-character vehicle identification number
- color_r, color_g, color_b: integer values (0-255) representing the car color for generating a dummy image.
- image_description: a detailed visual description of the car photograph for a listing site (e.g. "A front three-quarter view of a metallic red compact SUV parked in a modern driveway at sunset")
- address: a realistic US address details including country_code ("US"), administrative_area (state abbreviation, e.g. "CA"), locality (city, e.g. "Los Angeles"), postal_code (e.g. "90001"), address_line1 (e.g. "100 Fig Street").
"""
    
    payload = {
        "model": model_name,
        "prompt": prompt,
        "format": schema,
        "stream": False,
        "options": {
            "temperature": 0.3
        }
    }
    
    try:
        print(f"Sending request to Ollama ({model_name})...")
        response = requests.post(ollama_url, json=payload, timeout=300)
        if response.status_code != 200:
            print(f"Error calling Ollama API (status code {response.status_code})")
            sys.exit(1)
            
        response_json = response.json()
        raw_text = response_json.get("response", "").strip()
        
        # Parse the JSON response
        try:
            data = json.loads(raw_text)
        except json.JSONDecodeError:
            # Fallback: clean markdown backticks if the model ignored instructions
            if "```" in raw_text:
                raw_text = raw_text.split("```")[1]
                if raw_text.startswith("json"):
                    raw_text = raw_text[4:]
                raw_text = raw_text.strip()
            data = json.loads(raw_text)
            
        cars = data.get("cars", [])
        print(f"Ollama returned {len(cars)} vehicle listings.")
        
        # Write to collections/cars/sales_cars.json
        with open(sales_path, 'w', encoding='utf-8') as f:
            json.dump(cars, f, indent=2, ensure_ascii=False)
            
        print(f"Successfully generated sales dataset at: {sales_path}")
            
    except Exception as ex:
        print(f"Failed to generate sales data: {ex}")
        sys.exit(1)

if __name__ == '__main__':
    main()
