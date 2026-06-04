import json
import os
import re

def get_version_suffix(merged_name, base_name):
    if merged_name.lower().startswith(base_name.lower()):
        suffix = merged_name[len(base_name):].strip()
        suffix = re.sub(r'^[-/\s]+', '', suffix)
        return suffix
    return merged_name

def main():
    script_dir = os.path.dirname(os.path.abspath(__file__))
    models_file = os.path.join(script_dir, '..', 'collections', 'cars', 'vocabulary_models.json')
    versions_file = os.path.join(script_dir, '..', 'collections', 'cars', 'vocabulary_versions.json')

    with open(models_file, 'r') as f:
        models = json.load(f)
    with open(versions_file, 'r') as f:
        versions = json.load(f)

    # We want to iteratively find merge candidates until no more candidates can be found.
    # Group models by brand
    brand_models = {}
    for m in models:
        brand = m['parent_name']
        if brand not in brand_models:
            brand_models[brand] = []
        brand_models[brand].append(m)

    version_suffixes = ['V', 'GT', 'Sport', 'Type R', 'R', 'S', 'Blackwing', 'EV', 'Hybrid', 'Plug-in Hybrid', 'PHEV', 'Lariat', 'Limited', 'Sportback', 'TourX']

    # Keep track of parent chain
    # parent_map[model_name] = parent_model_name
    parent_map = {}
    
    # We loop to find all merges
    for brand, m_list in brand_models.items():
        model_names = {m['name']: m for m in m_list}
        for m in m_list:
            name = m['name']
            for suffix in version_suffixes:
                pattern = rf'^(.+?)([-\s]+{re.escape(suffix)})$'
                match = re.match(pattern, name, re.IGNORECASE)
                if match:
                    base_name = match.group(1).strip()
                    if base_name in model_names:
                        parent_map[name] = base_name
                        break

    # Resolve final base model for every model
    def resolve_base(name):
        curr = name
        visited = set()
        while curr in parent_map:
            if curr in visited:
                break
            visited.add(curr)
            curr = parent_map[curr]
        return curr

    # Build final resolution map
    merged_models = set(parent_map.keys())
    
    print(f"Resolving {len(merged_models)} model merges...")

    # Filter out merged models from models list
    new_models = []
    removed_count = 0
    for m in models:
        name = m['name']
        if name in merged_models:
            removed_count += 1
            continue
        new_models.append(m)

    # Process versions
    new_versions = []
    versions_updated = 0
    
    for v in versions:
        parent_model = v['parent_name']
        final_model = resolve_base(parent_model)
        
        if final_model != parent_model:
            # We are merging parent_model into final_model.
            # Get the suffix
            suffix = get_version_suffix(parent_model, final_model)
            
            orig_name = v['name']
            if orig_name == 'Standard':
                new_name = suffix
            else:
                new_name = f"{suffix} {orig_name}"
                
            v['name'] = new_name
            v['parent_name'] = final_model
            
            # Extract brand from description prefix or use it directly
            desc = v.get('description', '')
            # Update description if it exists
            if desc:
                v['description'] = f"{final_model} {new_name} Variant"
            
            versions_updated += 1
            
        new_versions.append(v)

    # Deduplicate versions under the same model
    # To prevent duplicate Standard versions under the same model
    unique_versions = []
    seen_versions = set()
    for v in new_versions:
        key = (v['parent_name'].lower(), v['name'].lower())
        if key not in seen_versions:
            seen_versions.add(key)
            unique_versions.append(v)
        else:
            # Skip duplicate
            pass

    # Save files
    with open(models_file, 'w') as f:
        json.dump(new_models, f, indent=2)
    with open(versions_file, 'w') as f:
        json.dump(unique_versions, f, indent=2)

    print(f"Cleaned up {removed_count} models.")
    print(f"Updated {versions_updated} versions.")
    print(f"Total versions count in JSON went from {len(versions)} to {len(unique_versions)}")

if __name__ == '__main__':
    main()
