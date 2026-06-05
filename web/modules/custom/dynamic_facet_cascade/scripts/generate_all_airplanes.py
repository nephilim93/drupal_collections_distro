#!/usr/bin/env python3
import os
import json
import sys

try:
    import requests
except ImportError:
    print("Error: The 'requests' library is required to run this script.")
    print("Please install it on your host using: pip install requests")
    print("Note: If you are running inside DDEV, please run this script on your host machine instead.")
    sys.exit(1)

import argparse

def main():
    print("=== COMMERCIAL AIRPLANE TAXONOMY GENERATOR VIA LOCAL OLLAMA ===")
    
    # Parse CLI Arguments
    parser = argparse.ArgumentParser(description="Commercial Airplane Taxonomy Generator via local Ollama")
    parser.add_argument("--model", type=str, default="gemma4:latest", help="Ollama model name to use")
    args = parser.parse_args()
    
    # 1. Paths Setup
    script_dir = os.path.dirname(os.path.abspath(__file__))
    airplanes_dir = os.path.join(script_dir, '..', 'collections', 'airplanes')
    os.makedirs(airplanes_dir, exist_ok=True)
    
    brands_path = os.path.join(airplanes_dir, 'vocabulary_brands.json')
    models_path = os.path.join(airplanes_dir, 'vocabulary_models.json')
    versions_path = os.path.join(airplanes_dir, 'vocabulary_versions.json')
    years_path = os.path.join(airplanes_dir, 'vocabulary_years.json')
    eras_path = os.path.join(airplanes_dir, 'vocabulary_eras.json')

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

    # 3. Load existing datasets if they exist, otherwise start fresh
    def load_or_create(path):
        if os.path.exists(path):
            try:
                with open(path, 'r', encoding='utf-8') as f:
                    return json.load(f)
            except Exception as e:
                print(f"Error loading {path}: {e}. Starting fresh.")
        return []

    brands_list = load_or_create(brands_path)
    models_list = load_or_create(models_path)
    versions_list = load_or_create(versions_path)
    years_list = load_or_create(years_path)
    eras_list = load_or_create(eras_path)

    # 4. Sets for checking uniqueness
    seen_brands = {item['name'].lower().strip() for item in brands_list if 'name' in item and item['name']}
    seen_models = {f"{item['parent_name'].lower().strip()}|{item['name'].lower().strip()}" for item in models_list if 'parent_name' in item and 'name' in item and item['parent_name'] and item['name']}
    seen_versions = {f"{item['parent_name'].lower().strip()}|{item['name'].lower().strip()}" for item in versions_list if 'parent_name' in item and 'name' in item and item['parent_name'] and item['name']}
    seen_years = {str(item['name']).strip() for item in years_list if 'name' in item and item['name']}
    seen_eras = {item['name'].lower().strip() for item in eras_list if 'name' in item and item['name']}

    # Ensure all years from 1950 to 2026 are present in years list
    for yr in range(1950, 2027):
        yr_str = str(yr)
        if yr_str not in seen_years:
            years_list.append({"name": yr_str, "description": f"Calendar Year {yr_str}"})
            seen_years.add(yr_str)
            
    # Sort years
    years_list = sorted(years_list, key=lambda x: int(x['name']))

    # 5. Define generation eras for aviation history
    eras = [
        (1950, 1959, "Jet Age Pioneer Era"),
        (1960, 1969, "Golden Jet Era"),
        (1970, 1979, "Widebody Revolution"),
        (1980, 1989, "Glass Cockpit & Twin-Engine Era"),
        (1990, 1999, "Global Consolidation & Regional Jets"),
        (2000, 2009, "E-Enabled Flight Decks & Next-Gen"),
        (2010, 2019, "Composite & Ultra-Efficient Era"),
        (2020, 2026, "Modern Decarbonization & Post-Pandemic Era")
    ]

    # Ensure eras are defined in vocabulary_eras.json
    for start_yr, end_yr, title in eras:
        era_name = f"{start_yr}-{end_yr}"
        if era_name.lower().strip() not in seen_eras:
            eras_list.append({
                "name": era_name,
                "description": f"{title} ({start_yr}-{end_yr})"
            })
            seen_eras.add(era_name.lower().strip())

    # JSON Schema definition to enforce structured list outputs from Ollama
    schema = {
        "type": "object",
        "properties": {
            "airplanes": {
                "type": "array",
                "items": {
                    "type": "object",
                    "properties": {
                        "brand": {"type": "string"}, # Manufacturer
                        "model": {"type": "string"}, # Model Family
                        "version": {"type": "string"}, # Variant/Version
                        "description": {"type": "string"}
                    },
                    "required": ["brand", "model", "version", "description"]
                }
            }
        },
        "required": ["airplanes"]
    }

    # Stats tracking
    new_brands_count = 0
    new_models_count = 0
    new_versions_count = 0

    # 6. Generation Loop
    for start_yr, end_yr, title in eras:
        print(f"\n--- Querying Ollama for era {start_yr}-{end_yr} ({title}) ---")
        
        prompt = f"""Act as a professional commercial aviation database generator.
Generate a comprehensive, highly authentic list of at least 30 real-world commercial airplane models and their actual versions/variants/models produced between {start_yr} and {end_yr} (e.g., Boeing 737-800, Airbus A320-200, Embraer E190).
STRICT RULES:
1. NEVER use "Standard" as a version. Use the actual marketed variant designation (e.g. "737-800", "A320neo", "E175").
2. Encode sub-variants and engine/range variants IN the version field — not as a separate model.
   - Boeing 737 → versions "737-800", "737 MAX 8", "737 MAX 10"   (NOT separate models)
   - Airbus A320 → versions "A320-200", "A320neo", "A321XLR"      (NOT separate models)
   - ATR 72 → versions "ATR 72-600", "ATR 72-500"
   - Embraer E-Jet → versions "E170", "E175", "E190", "E195"      (all under one model)
3. Every entry must be a real aircraft that entered service between {start_yr} and {end_yr}.
4. Include diverse manufacturers across eras: Boeing, Airbus, Embraer, Bombardier, ATR, de Havilland, Fokker, McDonnell Douglas, Douglas, Lockheed, Tupolev, Ilyushin, COMAC, Mitsubishi SpaceJet etc.
5. Do NOT invent aircraft. Use official commercial designations only.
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
            response = requests.post(ollama_url, json=payload, timeout=120)
            if response.status_code != 200:
                print(f"Error calling Ollama API (status code {response.status_code})")
                continue
                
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
                
            airplanes = data.get("airplanes", [])
            print(f" -> Ollama returned {len(airplanes)} aircraft.")
            
            # 7. Process generated airplanes
            for a in airplanes:
                brand = str(a.get("brand", "")).strip()
                model = str(a.get("model", "")).strip()
                version = str(a.get("version", "")).strip()
                desc = str(a.get("description", "")).strip()
                
                if not brand or not model or not version:
                    continue
                if brand.lower() == 'nan' or model.lower() == 'nan' or version.lower() == 'nan':
                    continue
                    
                brand_lower = brand.lower()
                model_lower = model.lower()
                version_lower = version.lower()
                
                # Check Brand (Manufacturer)
                if brand_lower not in seen_brands:
                    brands_list.append({
                        "name": brand,
                        "parent_name": "",
                        "description": f"{brand} Commercial Aircraft Manufacturer"
                    })
                    seen_brands.add(brand_lower)
                    new_brands_count += 1
                    print(f"    [Brand] Added Manufacturer: {brand}")
                    
                # Check Model
                model_key = f"{brand_lower}|{model_lower}"
                if model_key not in seen_models:
                    models_list.append({
                        "name": model,
                        "parent_name": brand,
                        "description": f"{brand} {model} Aircraft Family"
                    })
                    seen_models.add(model_key)
                    new_models_count += 1
                    print(f"    [Model] Added Model: {brand} {model}")
                    
                # Check Version/Variant
                version_key = f"{model_lower}|{version_lower}"
                if version_key not in seen_versions:
                    versions_list.append({
                        "name": version,
                        "parent_name": model,
                        "description": desc if desc else f"{brand} {model} {version} variant"
                    })
                    seen_versions.add(version_key)
                    new_versions_count += 1
                    
        except Exception as ex:
            print(f"Failed to process era {start_yr}-{end_yr}: {ex}")

    # 8. Save updated datasets
    with open(brands_path, 'w', encoding='utf-8') as f:
        json.dump(brands_list, f, indent=2, ensure_ascii=False)
    with open(models_path, 'w', encoding='utf-8') as f:
        json.dump(models_list, f, indent=2, ensure_ascii=False)
    with open(versions_path, 'w', encoding='utf-8') as f:
        json.dump(versions_list, f, indent=2, ensure_ascii=False)
    with open(years_path, 'w', encoding='utf-8') as f:
        json.dump(years_list, f, indent=2, ensure_ascii=False)
    with open(eras_path, 'w', encoding='utf-8') as f:
        json.dump(eras_list, f, indent=2, ensure_ascii=False)

    print("\n=== GENERATION RUN COMPLETE ===")
    print(f"New Manufacturers created: {new_brands_count}")
    print(f"New Models created: {new_models_count}")
    print(f"New Variants created: {new_versions_count}")
    print(f"Total Manufacturers in JSON: {len(brands_list)}")
    print(f"Total Models in JSON: {len(models_list)}")
    print(f"Total Variants in JSON: {len(versions_list)}")
    print(f"Total Years in JSON: {len(years_list)}")
    print(f"Total Eras in JSON: {len(eras_list)}")

if __name__ == '__main__':
    main()
