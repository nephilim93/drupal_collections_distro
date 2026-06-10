#!/usr/bin/env python3
"""
expand_boats.py — Build a worldwide civilian boat/watercraft catalog.

Scope: vessels that appear on the buy/sell/trade/auction market.

Vocabularies populated:
  boat_brands        — manufacturers
  boat_models        — models (field_brand, field_boat_type, field_mission_type)
  boat_versions      — variants (field_model, multi-value)
  boat_types         — 14 fixed terms (already seeded)
  boat_mission_types — 22 fixed terms (already seeded)

Usage:
  python3 expand_boats.py                  # run all phases
  python3 expand_boats.py --phase 1        # brands only
  python3 expand_boats.py --phase 2        # models+versions only
  python3 expand_boats.py --brand "Sea Ray" # single brand
  python3 expand_boats.py --force
  python3 expand_boats.py --export-only
"""

import json, subprocess, re, time, argparse, sys
from pathlib import Path

OLLAMA_URL    = "http://localhost:11434/api/generate"
SCRIPT_DIR    = Path(__file__).parent
PROGRESS_FILE = SCRIPT_DIR / "boat_progress.json"
COLLECTIONS   = SCRIPT_DIR.parent / "collections" / "boats"
DRUPAL_ROOT   = Path(__file__).parent.parent.parent.parent.parent
DEFAULT_MODEL = "gemma4:latest"

BOAT_TYPES = [
    "Powerboats", "Sailboats", "Personal Watercraft", "Pontoons",
    "Center Console", "Bowriders", "Cuddy Cabins", "Inboards",
    "Outboards", "Trawlers", "Yachts", "Commercial Vessels",
    "Trailers", "Salvage",
]
MISSION_TYPES = [
    "Fishing", "Offshore Fishing", "Inshore Fishing", "Bass Fishing",
    "Water Sports", "Wakeboarding", "Wakesurfing", "Tubing",
    "Cruising", "Day Cruising", "Overnighting", "Sandbar Hopper",
    "Party Boat", "Family Fun", "Bluewater Sailing", "Coastal Cruising",
    "Dinghy Sailing", "High Performance", "Speedboat", "Crabbing",
    "Shrimping", "Utility",
]

# ── Helpers ────────────────────────────────────────────────────────────────────

def ollama(prompt: str, llm_model: str, retries: int = 3, timeout: int = 90) -> str:
    import urllib.request
    payload = json.dumps({
        "model": llm_model, "prompt": prompt, "stream": False,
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
                print(f"    ERROR: Ollama failed: {e}")
                return ""
            time.sleep(3)
    return ""


def parse_json_array(raw: str, context: str = "") -> list:
    raw = re.sub(r'```(?:json)?', '', raw).strip()
    try:
        r = json.loads(raw)
        if isinstance(r, list):
            return r
    except Exception:
        pass
    match = re.search(r'\[.*\]', raw, re.DOTALL)
    if match:
        try:
            r = json.loads(match.group())
            if isinstance(r, list):
                return r
        except Exception:
            pass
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
        print(f"    DRUSH ERROR: {result.stderr[:300]}")
    return result.stdout.strip()


def load_progress() -> dict:
    if PROGRESS_FILE.exists():
        return json.loads(PROGRESS_FILE.read_text())
    return {"brands_done": [], "models_done": {}}


def save_progress(p: dict):
    PROGRESS_FILE.write_text(json.dumps(p, indent=2))


def load_drupal_brands() -> list:
    raw = drush(r"""
$terms = \Drupal::entityTypeManager()->getStorage('taxonomy_term')->loadByProperties(['vid' => 'boat_brands']);
echo json_encode(array_map(fn($t) => ['tid' => (int)$t->id(), 'name' => $t->getName()], array_values($terms)));
""")
    return json.loads(raw)


# ── Phase 1: Brands ────────────────────────────────────────────────────────────

BRANDS_PROMPT = """List every boat and watercraft manufacturer whose vessels appear on the civilian buy/sell/trade/auction market.

Include:
- Powerboat manufacturers (Sea Ray, Chaparral, Cobalt, Regal, Four Winns, Glastron, Bayliner, Monterey, Chris-Craft, Larson, etc.)
- Sailboat manufacturers (Hunter, Catalina, Beneteau, Jeanneau, Dufour, Bavaria, Hanse, Hallberg-Rassy, Island Packet, etc.)
- Center console / fishing boats (Boston Whaler, Grady-White, Mako, Pursuit, Contender, Robalo, Ranger, Triton, etc.)
- Bass boats (Ranger, Skeeter, Tracker, Nitro, Stratos, Bassmaster, Bass Cat, Phoenix, Legend, Falcon, etc.)
- Pontoon boats (Bennington, Sun Tracker, Godfrey, Sylvan, Harris, Manitou, Lund, Legend, etc.)
- PWC / Jet Ski (Sea-Doo, Yamaha WaveRunner, Kawasaki Jet Ski, Honda Aquatrax)
- Inflatable / RIB (Zodiac, AB Inflatables, Avon, Highfield, Caribe, West Marine, etc.)
- Trawlers and cruisers (Nordhavn, Grand Banks, DeFever, Mainship, Krogen, Selene, etc.)
- Yachts / superyachts (Azimut, Sunseeker, Princess, Ferretti, Pershing, Fairline, Riviera, etc.)
- Deck boats, bowriders (Sweetwater, Tahoe, Chaparral, Yamaha, Crestliner, etc.)
- Jon boats / aluminum fishing (Alumacraft, Lund, Crestliner, Smoker Craft, MirroCraft, etc.)
- Commercial / workboats (C-Dory, Almar, Cape Horn, etc.)
- Canoe / kayak manufacturers sold used (Old Town, Perception, Wilderness Systems, etc.)
- International brands (Quicksilver, Capelli, Fiart, Apreamare, Absolute, etc.)

Return ONLY a JSON array of manufacturer name strings."""


def phase1_brands(llm_model: str, force: bool, progress: dict) -> list:
    print("\n=== Phase 1: Fetching boat manufacturer list ===")
    raw = ollama(BRANDS_PROMPT, llm_model)
    all_brands = parse_json_array(raw, "boat brands")
    all_brands = sorted(set(b.strip() for b in all_brands if isinstance(b, str) and b.strip()))
    print(f"LLM returned {len(all_brands)} brands")

    existing = {e["name"].lower(): e["tid"] for e in load_drupal_brands()}
    print(f"Existing Drupal brands: {len(existing)}")

    new_brands = [b for b in all_brands if b.lower() not in existing]
    print(f"New brands to create: {len(new_brands)}")

    if new_brands:
        brands_json = json.dumps(new_brands)
        result = drush(r"""
$names = json_decode('""" + brands_json.replace("'", "\\'") + r"""', TRUE);
$storage = \Drupal::entityTypeManager()->getStorage('taxonomy_term');
$created = 0;
foreach ($names as $name) {
  $storage->create(['vid' => 'boat_brands', 'name' => $name])->save();
  $created++;
}
echo json_encode(['created' => $created]);
""")
        print(f"Created {json.loads(result)['created']} new brand terms")

    brand_list = load_drupal_brands()
    print(f"Total brands in Drupal: {len(brand_list)}")
    return brand_list


# ── Phase 2: Models + Versions ─────────────────────────────────────────────────

def models_prompt(brand: str) -> str:
    types_str   = ", ".join(BOAT_TYPES)
    missions_str = ", ".join(MISSION_TYPES)
    return (
        f'List all boat/watercraft models produced by {brand} that appear on the civilian buy/sell/trade/auction market. '
        f'For each model provide: model name, main variants/versions (size, trim or series), one boat type, and applicable mission types. '
        f'Boat type MUST be exactly one of: {types_str}. '
        f'Mission types must be a subset of: {missions_str}. '
        f'Return ONLY a JSON array with this exact shape: '
        f'[{{"model":"Sundancer 320","versions":["320","350","380"],"type":"Powerboats","mission_types":["Cruising","Day Cruising","Overnighting"]}}]. '
        f'Rules: model name without brand prefix. versions are size/trim designations. '
        f'If no variants use ["Base"]. Return ONLY valid JSON, no explanations.'
    )


def phase2_brand(brand_name: str, brand_tid: int, llm_model: str, progress: dict, force: bool):
    if not force and brand_name in progress.get("models_done", {}):
        print(f"  [SKIP] {brand_name} (already processed)")
        return

    print(f"  Querying: {brand_name} (TID {brand_tid})")
    raw = ollama(models_prompt(brand_name), llm_model)
    entries = parse_json_array(raw, brand_name)

    valid = []
    for e in entries:
        if isinstance(e, str):
            valid.append({"model": e, "versions": ["Base"], "type": "Powerboats", "mission_types": []})
        elif isinstance(e, dict) and e.get("model"):
            v  = e.get("versions", ["Base"])
            t  = e.get("type", "")
            mt = e.get("mission_types", [])
            if not isinstance(v, list) or not v:
                v = ["Base"]
            if t not in BOAT_TYPES:
                t = "Powerboats"
            mt = [x for x in (mt if isinstance(mt, list) else []) if x in MISSION_TYPES]
            valid.append({
                "model": str(e["model"]).strip(),
                "versions": [str(x).strip() for x in v if str(x).strip()],
                "type": t,
                "mission_types": mt,
            })

    if not valid:
        print(f"    WARNING: no valid entries for {brand_name}")
        progress["models_done"][brand_name] = {"brand_tid": brand_tid, "count": 0}
        save_progress(progress)
        return

    print(f"    {len(valid)} models")

    payload = json.dumps({"brand_tid": brand_tid, "entries": valid,
                          "boat_types": BOAT_TYPES, "mission_types": MISSION_TYPES})

    result = drush(r"""
$data = json_decode('""" + payload.replace("\\", "\\\\").replace("'", "\\'") + r"""', TRUE);
$brand_tid     = $data['brand_tid'];
$entries       = $data['entries'];
$storage = \Drupal::entityTypeManager()->getStorage('taxonomy_term');

$type_map = [];
foreach ($storage->loadByProperties(['vid' => 'boat_types']) as $t) {
  $type_map[$t->getName()] = (int)$t->id();
}
$mission_map = [];
foreach ($storage->loadByProperties(['vid' => 'boat_mission_types']) as $t) {
  $mission_map[$t->getName()] = (int)$t->id();
}

$existing_models = [];
$q = $storage->getQuery()->accessCheck(FALSE)
  ->condition('vid', 'boat_models')->condition('field_brand', $brand_tid);
foreach ($storage->loadMultiple($q->execute()) as $m) {
  $existing_models[strtolower($m->getName())] = (int)$m->id();
}

$existing_versions = [];
foreach ($storage->loadByProperties(['vid' => 'boat_versions']) as $v) {
  $existing_versions[strtolower($v->getName())] = (int)$v->id();
}

$mc = 0; $ms = 0; $vc = 0; $vu = 0;

foreach ($entries as $entry) {
  $model_name   = trim($entry['model']);
  $version_names = $entry['versions'];
  $type_name    = $entry['type'];
  $mission_names = $entry['mission_types'];
  $key = strtolower($model_name);

  $type_tid = $type_map[$type_name] ?? null;
  $mission_tids = array_filter(array_map(fn($mn) => $mission_map[$mn] ?? null, $mission_names));
  $mission_refs = array_map(fn($tid) => ['target_id' => $tid], array_values($mission_tids));

  if (isset($existing_models[$key])) {
    $model_tid = $existing_models[$key];
    $mt = $storage->load($model_tid);
    if ($type_tid) $mt->set('field_boat_type', [['target_id' => $type_tid]]);
    if ($mission_refs) $mt->set('field_mission_type', $mission_refs);
    $mt->save();
    $ms++;
  } else {
    $fields = ['vid' => 'boat_models', 'name' => $model_name,
               'field_brand' => [['target_id' => $brand_tid]]];
    if ($type_tid) $fields['field_boat_type'] = [['target_id' => $type_tid]];
    if ($mission_refs) $fields['field_mission_type'] = $mission_refs;
    $mt = $storage->create($fields);
    $mt->save();
    $model_tid = (int)$mt->id();
    $existing_models[$key] = $model_tid;
    $mc++;
  }

  foreach ($version_names as $vname) {
    $vname = trim($vname);
    if (!$vname) continue;
    $vkey = strtolower($vname);
    if (isset($existing_versions[$vkey])) {
      $vt = $storage->load($existing_versions[$vkey]);
      $cur = array_column($vt->get('field_model')->getValue(), 'target_id');
      if (!in_array($model_tid, $cur)) {
        $cur[] = $model_tid;
        $vt->set('field_model', array_map(fn($id) => ['target_id' => $id], $cur));
        $vt->save();
        $vu++;
      }
    } else {
      $vt = $storage->create(['vid' => 'boat_versions', 'name' => $vname,
                              'field_model' => [['target_id' => $model_tid]]]);
      $vt->save();
      $existing_versions[$vkey] = (int)$vt->id();
      $vc++;
    }
  }
}
echo json_encode(['mc' => $mc, 'ms' => $ms, 'vc' => $vc, 'vu' => $vu]);
""")

    try:
        res = json.loads(result)
        print(f"    Models +{res['mc']} (updated {res['ms']}) | Versions +{res['vc']} updated {res['vu']}")
    except Exception:
        print(f"    ERROR parsing response: {repr(result[:200])}")
        res = {}

    progress["models_done"][brand_name] = {
        "brand_tid": brand_tid, "count": len(valid),
        "models_created": res.get("mc", 0),
    }
    save_progress(progress)


# ── Export JSON ────────────────────────────────────────────────────────────────

def export_json():
    print("\n=== Exporting JSON files to collections/boats/ ===")
    COLLECTIONS.mkdir(parents=True, exist_ok=True)

    (COLLECTIONS / "vocabulary_types.json").write_text(
        json.dumps([{"name": t} for t in BOAT_TYPES], indent=2))
    print(f"vocabulary_types.json: {len(BOAT_TYPES)} entries")

    (COLLECTIONS / "vocabulary_mission_types.json").write_text(
        json.dumps([{"name": m} for m in MISSION_TYPES], indent=2))
    print(f"vocabulary_mission_types.json: {len(MISSION_TYPES)} entries")

    brands_json = drush(r"""
$s = \Drupal::entityTypeManager()->getStorage('taxonomy_term');
$out = [];
foreach ($s->loadByProperties(['vid' => 'boat_brands']) as $t) {
  $out[] = ['name' => $t->getName(), 'description' => $t->getName() . ' Watercraft'];
}
usort($out, fn($a,$b) => strcmp($a['name'],$b['name']));
echo json_encode($out);
""")
    brands = json.loads(brands_json)
    (COLLECTIONS / "vocabulary_brands.json").write_text(json.dumps(brands, indent=2))
    print(f"vocabulary_brands.json: {len(brands)} entries")

    models_json = drush(r"""
$s = \Drupal::entityTypeManager()->getStorage('taxonomy_term');
$out = [];
foreach ($s->loadByProperties(['vid' => 'boat_models']) as $m) {
  $make_tid = $m->get('field_brand')->target_id;
  $make = $make_tid ? $s->load($make_tid) : null;
  $type_tid = $m->get('field_boat_type')->target_id;
  $type = $type_tid ? $s->load($type_tid) : null;
  $mission_tids = array_column($m->get('field_mission_type')->getValue(), 'target_id');
  $missions = array_values(array_filter(array_map(fn($tid) => ($t = $s->load($tid)) ? $t->getName() : '', $mission_tids)));
  $out[] = [
    'name' => $m->getName(),
    'parent_name' => $make ? $make->getName() : '',
    'type' => $type ? $type->getName() : '',
    'mission_types' => $missions,
  ];
}
usort($out, fn($a,$b) => strcmp($a['parent_name'].$a['name'], $b['parent_name'].$b['name']));
echo json_encode($out);
""")
    models = json.loads(models_json)
    (COLLECTIONS / "vocabulary_models.json").write_text(json.dumps(models, indent=2))
    print(f"vocabulary_models.json: {len(models)} entries")

    versions_json = drush(r"""
$s = \Drupal::entityTypeManager()->getStorage('taxonomy_term');
$out = [];
foreach ($s->loadByProperties(['vid' => 'boat_versions']) as $v) {
  $refs = $v->get('field_model')->getValue();
  if (empty($refs)) {
    $out[] = ['name' => $v->getName(), 'parent_name' => ''];
  } else {
    foreach ($refs as $ref) {
      $model = $s->load($ref['target_id']);
      if (!$model) continue;
      $out[] = ['name' => $v->getName(), 'parent_name' => $model->getName()];
    }
  }
}
usort($out, fn($a,$b) => strcmp($a['parent_name'].$a['name'], $b['parent_name'].$b['name']));
echo json_encode($out);
""")
    versions = json.loads(versions_json)
    (COLLECTIONS / "vocabulary_versions.json").write_text(json.dumps(versions, indent=2))
    print(f"vocabulary_versions.json: {len(versions)} entries (version×model pairs)")

    print("\nAll JSON files written to:", COLLECTIONS)


# ── Main ───────────────────────────────────────────────────────────────────────

def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--phase", choices=["1", "2", "all"], default="all")
    parser.add_argument("--brand", help="Process only this brand (phase 2)")
    parser.add_argument("--force", action="store_true")
    parser.add_argument("--model", default=DEFAULT_MODEL)
    parser.add_argument("--export-only", action="store_true")
    args = parser.parse_args()

    if args.export_only:
        export_json()
        return

    llm_model = args.model
    print(f"Using model: {llm_model}")
    progress = load_progress()

    if args.phase in ("1", "all") and not args.brand:
        brand_list = phase1_brands(llm_model, args.force, progress)
    else:
        brand_list = load_drupal_brands()

    if args.phase in ("2", "all"):
        print(f"\n=== Phase 2: Models + Versions ({len(brand_list)} brands) ===")

        if args.brand:
            target = next((b for b in brand_list if b["name"].lower() == args.brand.lower()), None)
            if not target:
                print(f"Brand '{args.brand}' not found.")
                sys.exit(1)
            brand_list = [target]

        for i, brand in enumerate(brand_list):
            print(f"\n[{i+1}/{len(brand_list)}] {brand['name']}")
            phase2_brand(brand["name"], brand["tid"], llm_model, progress, args.force)

        subprocess.run(["ddev", "drush", "search-api:index"], cwd=str(DRUPAL_ROOT), capture_output=True)
        subprocess.run(["ddev", "drush", "cr"], cwd=str(DRUPAL_ROOT), capture_output=True)

        counts = drush(r"""
$s = \Drupal::entityTypeManager()->getStorage('taxonomy_term');
echo json_encode([
  'brands'   => count($s->loadByProperties(['vid' => 'boat_brands'])),
  'models'   => count($s->loadByProperties(['vid' => 'boat_models'])),
  'versions' => count($s->loadByProperties(['vid' => 'boat_versions'])),
]);
""")
        c = json.loads(counts)
        print(f"\nDrupal totals — Brands: {c['brands']} | Models: {c['models']} | Versions: {c['versions']}")

    export_json()


if __name__ == "__main__":
    main()
