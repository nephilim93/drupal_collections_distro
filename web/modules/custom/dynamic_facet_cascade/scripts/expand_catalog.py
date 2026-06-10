#!/usr/bin/env python3
"""
expand_catalog.py — Build a full worldwide car catalog (1950–present).

Phase 1: Query LLM for all worldwide automotive brands (including racing/concept).
Phase 2: For each brand, get all models + trim levels in one LLM call.
         Create/update Drupal taxonomy terms for brands, models, and versions.

Progress is saved to catalog_progress.json so the script is fully resumable.

Usage:
  python3 expand_catalog.py                        # run all phases
  python3 expand_catalog.py --phase 1              # brands only
  python3 expand_catalog.py --phase 2              # models+versions only
  python3 expand_catalog.py --brand Toyota         # single brand
  python3 expand_catalog.py --force                # re-query existing brands/models
  python3 expand_catalog.py --model gemma4:26b     # use larger model
"""

import json
import subprocess
import re
import time
import argparse
import sys
from pathlib import Path

OLLAMA_URL = "http://localhost:11434/api/generate"
SCRIPT_DIR = Path(__file__).parent
PROGRESS_FILE = SCRIPT_DIR / "catalog_progress.json"
DRUPAL_ROOT = Path(__file__).parent.parent.parent.parent.parent  # project root

DEFAULT_MODEL = "gemma4:latest"


# ── Helpers ────────────────────────────────────────────────────────────────────

def ollama(prompt: str, model: str, retries: int = 3, timeout: int = 90) -> str:
    import urllib.request
    payload = json.dumps({
        "model": model,
        "prompt": prompt,
        "stream": False,
        "options": {"temperature": 0.1, "num_predict": 2048},
    }).encode()
    for attempt in range(retries):
        try:
            req = urllib.request.Request(
                OLLAMA_URL, data=payload,
                headers={"Content-Type": "application/json"}, method="POST",
            )
            with urllib.request.urlopen(req, timeout=timeout) as resp:
                return json.loads(resp.read())["response"].strip()
        except Exception as e:
            if attempt == retries - 1:
                print(f"    ERROR: Ollama failed after {retries} attempts: {e}")
                return ""
            time.sleep(3)
    return ""


def parse_json_array(raw: str, context: str = "") -> list:
    """Robustly extract a JSON array from LLM output."""
    raw = re.sub(r'```(?:json)?', '', raw).strip()
    # Try direct parse
    try:
        result = json.loads(raw)
        if isinstance(result, list):
            return result
    except Exception:
        pass
    # Find outermost [...]
    match = re.search(r'\[.*\]', raw, re.DOTALL)
    if match:
        try:
            result = json.loads(match.group())
            if isinstance(result, list):
                return result
        except Exception:
            pass
    # Truncated: extract quoted strings as fallback
    strings = re.findall(r'"([^"\\]{1,80})"', raw)
    if strings:
        return strings
    if raw and context:
        print(f"    WARNING: could not parse JSON for {context}: {repr(raw[:120])}")
    return []


def drush(php: str) -> str:
    result = subprocess.run(
        ["ddev", "drush", "php:eval", php],
        capture_output=True, text=True, cwd=str(DRUPAL_ROOT)
    )
    if result.returncode != 0 and result.stderr:
        print(f"    DRUSH ERROR: {result.stderr[:200]}")
    return result.stdout.strip()


def load_progress() -> dict:
    if PROGRESS_FILE.exists():
        return json.loads(PROGRESS_FILE.read_text())
    return {"brands_done": [], "brands_skipped": [], "models_done": {}}


def save_progress(p: dict):
    PROGRESS_FILE.write_text(json.dumps(p, indent=2))


# ── Phase 1: Brands ────────────────────────────────────────────────────────────

BRAND_PROMPT = """List every automotive brand or manufacturer that has produced road cars, concept cars, or racing cars sold or shown to the public since 1950, from any country in the world.

Include:
- Mass market brands (Toyota, Ford, VW, etc.)
- Luxury brands (Rolls-Royce, Bentley, Maybach, etc.)
- Sports/supercar brands (Ferrari, Lamborghini, McLaren, Pagani, Koenigsegg, Bugatti, etc.)
- Racing-derived road car brands (Radical, Ariel, KTM, Caterham, etc.)
- Concept/limited-production brands (Rimac, Pininfarina, etc.)
- Historical defunct brands (DeSoto, Studebaker, AMC, Pontiac, Oldsmobile, Saab, Lancia active periods, etc.)
- Asian brands (BYD, NIO, Xpeng, Li Auto, Geely, Chery, Great Wall, SAIC, Tata, Mahindra, Maruti, etc.)
- European brands (Alfa Romeo, Fiat, Lancia, Renault, Peugeot, Citroën, DS, Skoda, SEAT, Dacia, Opel, Vauxhall, etc.)
- Australian brands (Holden, HSV, etc.)
- South American brands (Fiat Brazil variants, etc.)
- Niche/kit car brands (Lotus, Morgan, TVR, Noble, Ginetta, etc.)

Return ONLY a JSON array of brand name strings, nothing else. Use the most commonly known English name for each brand."""


def phase1_brands(model: str, force: bool, progress: dict) -> list[str]:
    print("\n=== Phase 1: Fetching worldwide brand list ===")
    raw = ollama(BRAND_PROMPT, model)
    all_brands = parse_json_array(raw, "worldwide brands")
    all_brands = sorted(set(b.strip() for b in all_brands if isinstance(b, str) and b.strip()))
    print(f"LLM returned {len(all_brands)} brands")

    # Load existing Drupal brands
    existing_json = drush(r"""
$terms = \Drupal::entityTypeManager()->getStorage('taxonomy_term')->loadByProperties(['vid' => 'car_brands']);
echo json_encode(array_map(fn($t) => ['tid' => (int)$t->id(), 'name' => $t->getName()], array_values($terms)));
""")
    existing = {e["name"].lower(): e["tid"] for e in json.loads(existing_json)}
    print(f"Existing Drupal brands: {len(existing)}")

    new_brands = [b for b in all_brands if b.lower() not in existing]
    print(f"New brands to create: {len(new_brands)}")

    if new_brands and not force:
        # Batch-create all new brands
        brands_json = json.dumps(new_brands)
        result = drush(r"""
$names = json_decode('""" + brands_json.replace("'", "\\'") + r"""', TRUE);
$storage = \Drupal::entityTypeManager()->getStorage('taxonomy_term');
$created = 0;
foreach ($names as $name) {
  $term = $storage->create(['vid' => 'car_brands', 'name' => $name]);
  $term->save();
  $created++;
}
echo json_encode(['created' => $created]);
""")
        res = json.loads(result)
        print(f"Created {res['created']} new brand terms")

    # Return full list of brands (name -> tid) after creation
    all_json = drush(r"""
$terms = \Drupal::entityTypeManager()->getStorage('taxonomy_term')->loadByProperties(['vid' => 'car_brands']);
echo json_encode(array_map(fn($t) => ['tid' => (int)$t->id(), 'name' => $t->getName()], array_values($terms)));
""")
    brand_list = json.loads(all_json)
    print(f"Total brands in Drupal: {len(brand_list)}")
    return brand_list


# ── Phase 2: Models + Versions ─────────────────────────────────────────────────

def models_prompt(brand: str) -> str:
    return (
        f'List all car models (and significant variants) produced by {brand} from 1950 to present, '
        f'including concept cars, racing cars, and limited editions. '
        f'For each model also list its main trim levels/versions. '
        f'Return ONLY a JSON array of objects with this exact shape: '
        f'[{{"model": "Model Name", "versions": ["Trim1", "Trim2"]}}]. '
        f'Rules: '
        f'- "model" should be the short model name without the brand prefix. '
        f'- "versions" should be trim designations only (not body styles like Sedan/Coupe unless that IS the trim). '
        f'- If trim levels are unknown or not applicable, use ["Base"]. '
        f'- Do NOT nest objects. Do NOT add explanations. Return ONLY valid JSON.'
    )


def phase2_brand(brand_name: str, brand_tid: int, model: str, progress: dict, force: bool):
    if not force and brand_name in progress.get("models_done", {}):
        print(f"  [SKIP] {brand_name} (already processed)")
        return

    print(f"  Querying: {brand_name} (TID {brand_tid})")
    raw = ollama(models_prompt(brand_name), model)
    entries = parse_json_array(raw, brand_name)

    # Validate and normalise entries
    valid = []
    for e in entries:
        if isinstance(e, str):
            valid.append({"model": e, "versions": ["Base"]})
        elif isinstance(e, dict) and e.get("model"):
            v = e.get("versions", ["Base"])
            if not isinstance(v, list) or not v:
                v = ["Base"]
            valid.append({"model": str(e["model"]).strip(), "versions": [str(x).strip() for x in v if str(x).strip()]})

    if not valid:
        print(f"    WARNING: no valid entries for {brand_name}")
        progress["models_done"][brand_name] = {"brand_tid": brand_tid, "count": 0}
        save_progress(progress)
        return

    print(f"    {len(valid)} models retrieved")

    # Apply to Drupal
    payload = json.dumps({"brand_tid": brand_tid, "entries": valid})
    result = drush(r"""
$data = json_decode('""" + payload.replace("\\", "\\\\").replace("'", "\\'") + r"""', TRUE);
$brand_tid = $data['brand_tid'];
$entries = $data['entries'];
$storage = \Drupal::entityTypeManager()->getStorage('taxonomy_term');

// Load existing models for this brand
$existing_models = [];
$q = $storage->getQuery()->accessCheck(FALSE)
  ->condition('vid', 'car_models')
  ->condition('field_brand', $brand_tid);
foreach ($storage->loadMultiple($q->execute()) as $m) {
  $existing_models[strtolower($m->getName())] = (int)$m->id();
}

// Load ALL existing version terms (name -> tid)
$existing_versions = [];
foreach ($storage->loadByProperties(['vid' => 'car_versions']) as $v) {
  $existing_versions[strtolower($v->getName())] = (int)$v->id();
}

$models_created = 0;
$models_skipped = 0;
$versions_created = 0;
$versions_updated = 0;

foreach ($entries as $entry) {
  $model_name = trim($entry['model']);
  $version_names = $entry['versions'];
  $model_name_lower = strtolower($model_name);

  // Get or create model term
  if (isset($existing_models[$model_name_lower])) {
    $model_tid = $existing_models[$model_name_lower];
    $models_skipped++;
  } else {
    $model_term = $storage->create([
      'vid' => 'car_models',
      'name' => $model_name,
      'field_brand' => [['target_id' => $brand_tid]],
    ]);
    $model_term->save();
    $model_tid = (int)$model_term->id();
    $existing_models[$model_name_lower] = $model_tid;
    $models_created++;
  }

  // Handle version terms
  foreach ($version_names as $vname) {
    $vname = trim($vname);
    if (!$vname) continue;
    $vname_lower = strtolower($vname);

    if (isset($existing_versions[$vname_lower])) {
      // Update: add model_tid to field_model if not already there
      $vterm = $storage->load($existing_versions[$vname_lower]);
      $current_refs = array_column($vterm->get('field_model')->getValue(), 'target_id');
      if (!in_array($model_tid, $current_refs)) {
        $current_refs[] = $model_tid;
        $vterm->set('field_model', array_map(fn($tid) => ['target_id' => $tid], $current_refs));
        $vterm->save();
        $versions_updated++;
      }
    } else {
      // Create new version term
      $vterm = $storage->create([
        'vid' => 'car_versions',
        'name' => $vname,
        'field_model' => [['target_id' => $model_tid]],
      ]);
      $vterm->save();
      $existing_versions[$vname_lower] = (int)$vterm->id();
      $versions_created++;
    }
  }
}

echo json_encode([
  'models_created' => $models_created,
  'models_skipped' => $models_skipped,
  'versions_created' => $versions_created,
  'versions_updated' => $versions_updated,
]);
""")

    try:
        res = json.loads(result)
        print(f"    Models +{res['models_created']} (skipped {res['models_skipped']}) | "
              f"Versions +{res['versions_created']} updated {res['versions_updated']}")
    except Exception:
        print(f"    ERROR parsing Drupal response: {repr(result[:200])}")
        res = {}

    progress["models_done"][brand_name] = {
        "brand_tid": brand_tid,
        "count": len(valid),
        "models_created": res.get("models_created", 0),
    }
    save_progress(progress)


# ── Main ───────────────────────────────────────────────────────────────────────

def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--phase", choices=["1", "2", "all"], default="all")
    parser.add_argument("--brand", help="Process only this brand name (phase 2)")
    parser.add_argument("--force", action="store_true", help="Re-process already-done brands")
    parser.add_argument("--model", default=DEFAULT_MODEL, help="Ollama model to use")
    args = parser.parse_args()

    global model
    model = args.model
    print(f"Using model: {model}")

    progress = load_progress()

    # ── Phase 1 ──
    if args.phase in ("1", "all") and not args.brand:
        brand_list = phase1_brands(model, args.force, progress)
    else:
        # Load existing brands from Drupal
        all_json = drush(r"""
$terms = \Drupal::entityTypeManager()->getStorage('taxonomy_term')->loadByProperties(['vid' => 'car_brands']);
echo json_encode(array_map(fn($t) => ['tid' => (int)$t->id(), 'name' => $t->getName()], array_values($terms)));
""")
        brand_list = json.loads(all_json)

    # ── Phase 2 ──
    if args.phase in ("2", "all"):
        print(f"\n=== Phase 2: Models + Versions ({len(brand_list)} brands) ===")

        if args.brand:
            # Single brand mode
            target = next((b for b in brand_list if b["name"].lower() == args.brand.lower()), None)
            if not target:
                print(f"Brand '{args.brand}' not found in Drupal. Run phase 1 first.")
                sys.exit(1)
            brand_list = [target]

        for i, brand in enumerate(brand_list):
            print(f"\n[{i+1}/{len(brand_list)}] {brand['name']}")
            phase2_brand(brand["name"], brand["tid"], model, progress, args.force)

        print("\n=== Phase 2 complete. Re-indexing Search API... ===")
        subprocess.run(["ddev", "drush", "search-api:index"], cwd=str(DRUPAL_ROOT),
                       capture_output=True)
        subprocess.run(["ddev", "drush", "cr"], cwd=str(DRUPAL_ROOT),
                       capture_output=True)

        # Final counts
        counts = drush(r"""
$s = \Drupal::entityTypeManager()->getStorage('taxonomy_term');
echo json_encode([
  'brands'   => count($s->loadByProperties(['vid' => 'car_brands'])),
  'models'   => count($s->loadByProperties(['vid' => 'car_models'])),
  'versions' => count($s->loadByProperties(['vid' => 'car_versions'])),
]);
""")
        c = json.loads(counts)
        print(f"\nFinal counts — Brands: {c['brands']} | Models: {c['models']} | Versions: {c['versions']}")
        print(f"Progress saved to: {PROGRESS_FILE}")


if __name__ == "__main__":
    main()
