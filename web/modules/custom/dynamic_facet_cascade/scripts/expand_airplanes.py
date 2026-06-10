#!/usr/bin/env python3
"""
expand_airplanes.py — Build a worldwide civilian aircraft catalog.

Scope: aircraft that appear on the buy/sell/trade/auction market only.
       (GA, LSA, experimental kits, warbirds, helicopters, turboprops, bizjets)

Vocabularies populated:
  airplane_brands       — manufacturers
  airplane_models       — models (field_brand, field_airplane_type, field_mission_type)
  airplane_versions     — variants (field_model, multi-value)
  airplane_types        — 11 fixed terms (already seeded)
  airplane_mission_types — 19 fixed terms (already seeded)

Progress saved to airplane_progress.json — fully resumable.

Usage:
  python3 expand_airplanes.py                  # run all phases
  python3 expand_airplanes.py --phase 1        # makes only
  python3 expand_airplanes.py --phase 2        # models+versions only
  python3 expand_airplanes.py --make Cessna    # single make test
  python3 expand_airplanes.py --force          # re-query existing
  python3 expand_airplanes.py --export-only    # skip LLM, just export JSONs
"""

import json, subprocess, re, time, argparse, sys
from pathlib import Path

OLLAMA_URL  = "http://localhost:11434/api/generate"
SCRIPT_DIR  = Path(__file__).parent
PROGRESS_FILE = SCRIPT_DIR / "airplane_progress.json"
COLLECTIONS = SCRIPT_DIR.parent / "collections" / "airplanes"
DRUPAL_ROOT = Path(__file__).parent.parent.parent.parent.parent
DEFAULT_MODEL = "gemma4:latest"

AIRPLANE_TYPES = [
    "Piston Single", "Piston Twin", "Turboprop", "Jet Aircraft",
    "Light Sport Aircraft", "Experimental", "Floatplanes",
    "Helicopters", "Warbirds", "Incomplete Projects", "Salvage",
]
MISSION_TYPES = [
    "Backcountry", "Bush", "Cross-Country", "High-Performance", "Fast",
    "Trainer", "Budget", "Time-Builder", "Weekend Cruiser", "Heavy Hauler",
    "Hauler", "Commuter", "Amphibious", "Seaplane", "STOL",
    "Vintage", "Classic", "Aerobatic", "Aerobatics",
]

# ── Helpers ────────────────────────────────────────────────────────────────────

def ollama(prompt: str, llm_model: str, retries: int = 3, timeout: int = 90) -> str:
    import urllib.request
    payload = json.dumps({
        "model": llm_model,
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
    return {"makes_done": [], "models_done": {}}


def save_progress(p: dict):
    PROGRESS_FILE.write_text(json.dumps(p, indent=2))


# ── Phase 1: Makes ─────────────────────────────────────────────────────────────

MAKES_PROMPT = """List every aircraft manufacturer that has produced aircraft available on the civilian buy/sell/trade/auction market since 1950.

Include:
- General aviation manufacturers (Cessna, Piper, Beechcraft, Mooney, Cirrus, Diamond, etc.)
- Light sport aircraft makers (Flight Design, Pipistrel, CTLS, Tecnam, etc.)
- Experimental/homebuilt kit manufacturers (Van's Aircraft, Kitfox, Zenith, Glasair, Lancair, Sonex, Zenith, etc.)
- Warbird/vintage producers (North American, Stearman, Fairchild, de Havilland, Piper, etc. — include historical)
- Helicopter manufacturers (Robinson, Bell, Enstrom, Schweizer, Hughes, MD Helicopters, Hiller, etc.)
- Turboprop manufacturers (Daher TBM, Pilatus, Piper, Beechcraft King Air, Cessna Caravan, etc.)
- Business jet manufacturers (Cessna Citation, Learjet, Hawker, Gulfstream, Dassault Falcon, Embraer, Bombardier, HondaJet, etc.)
- Amphibian/floatplane specialists (Lake Aircraft, Grumman, Found, Icon, etc.)
- International makers sold in civilian markets (Socata, Robin, Zlin, Sling, Aeroprakt, etc.)

Do NOT include: commercial airliner makers (Boeing 737, Airbus A320 class), military-only.

Return ONLY a JSON array of manufacturer name strings."""


def phase1_makes(llm_model: str, force: bool, progress: dict) -> list:
    print("\n=== Phase 1: Fetching aircraft manufacturer list ===")
    raw = ollama(MAKES_PROMPT, llm_model)
    all_makes = parse_json_array(raw, "aircraft makes")
    all_makes = sorted(set(m.strip() for m in all_makes if isinstance(m, str) and m.strip()))
    print(f"LLM returned {len(all_makes)} makes")

    existing_json = drush(r"""
$terms = \Drupal::entityTypeManager()->getStorage('taxonomy_term')->loadByProperties(['vid' => 'airplane_brands']);
echo json_encode(array_map(fn($t) => ['tid' => (int)$t->id(), 'name' => $t->getName()], array_values($terms)));
""")
    existing = {e["name"].lower(): e["tid"] for e in json.loads(existing_json)}
    print(f"Existing Drupal makes: {len(existing)}")

    new_makes = [m for m in all_makes if m.lower() not in existing]
    print(f"New makes to create: {len(new_makes)}")

    if new_makes:
        makes_json = json.dumps(new_makes)
        result = drush(r"""
$names = json_decode('""" + makes_json.replace("'", "\\'") + r"""', TRUE);
$storage = \Drupal::entityTypeManager()->getStorage('taxonomy_term');
$created = 0;
foreach ($names as $name) {
  $storage->create(['vid' => 'airplane_brands', 'name' => $name])->save();
  $created++;
}
echo json_encode(['created' => $created]);
""")
        res = json.loads(result)
        print(f"Created {res['created']} new make terms")

    all_json = drush(r"""
$terms = \Drupal::entityTypeManager()->getStorage('taxonomy_term')->loadByProperties(['vid' => 'airplane_brands']);
echo json_encode(array_map(fn($t) => ['tid' => (int)$t->id(), 'name' => $t->getName()], array_values($terms)));
""")
    make_list = json.loads(all_json)
    print(f"Total makes in Drupal: {len(make_list)}")
    return make_list


# ── Phase 2: Models + Versions ─────────────────────────────────────────────────

def models_prompt(make: str) -> str:
    types_str   = ", ".join(AIRPLANE_TYPES)
    missions_str = ", ".join(MISSION_TYPES)
    return (
        f'List all aircraft models produced by {make} that appear on the civilian buy/sell/trade/auction market. '
        f'Include production aircraft, certified kits, and warbirds/vintage sold as civilian aircraft. '
        f'For each model provide: model name, main variants/versions, one aircraft type, and applicable mission types. '
        f'Aircraft type MUST be exactly one of: {types_str}. '
        f'Mission types must be a subset of: {missions_str}. '
        f'Return ONLY a JSON array with this exact shape: '
        f'[{{"model":"172 Skyhawk","versions":["Standard","SP","S","Nav III"],"type":"Piston Single","mission_types":["Cross-Country","Trainer","Time-Builder"]}}]. '
        f'Rules: model name without brand prefix. versions are variant designations. '
        f'If no variants exist use ["Base"]. Return ONLY valid JSON, no explanations.'
    )


def phase2_make(make_name: str, make_tid: int, llm_model: str, progress: dict, force: bool):
    if not force and make_name in progress.get("models_done", {}):
        print(f"  [SKIP] {make_name} (already processed)")
        return

    print(f"  Querying: {make_name} (TID {make_tid})")
    raw = ollama(models_prompt(make_name), llm_model)
    entries = parse_json_array(raw, make_name)

    valid = []
    for e in entries:
        if isinstance(e, str):
            valid.append({"model": e, "versions": ["Base"], "type": "Piston Single", "mission_types": []})
        elif isinstance(e, dict) and e.get("model"):
            v   = e.get("versions", ["Base"])
            t   = e.get("type", "")
            mt  = e.get("mission_types", [])
            if not isinstance(v, list) or not v:
                v = ["Base"]
            if t not in AIRPLANE_TYPES:
                t = "Piston Single"
            mt = [x for x in (mt if isinstance(mt, list) else []) if x in MISSION_TYPES]
            valid.append({
                "model": str(e["model"]).strip(),
                "versions": [str(x).strip() for x in v if str(x).strip()],
                "type": t,
                "mission_types": mt,
            })

    if not valid:
        print(f"    WARNING: no valid entries for {make_name}")
        progress["models_done"][make_name] = {"make_tid": make_tid, "count": 0}
        save_progress(progress)
        return

    print(f"    {len(valid)} models")

    payload = json.dumps({"make_tid": make_tid, "entries": valid,
                          "airplane_types": AIRPLANE_TYPES, "mission_types": MISSION_TYPES})

    result = drush(r"""
$data = json_decode('""" + payload.replace("\\", "\\\\").replace("'", "\\'") + r"""', TRUE);
$make_tid      = $data['make_tid'];
$entries       = $data['entries'];
$allowed_types = $data['airplane_types'];
$allowed_missions = $data['mission_types'];
$storage = \Drupal::entityTypeManager()->getStorage('taxonomy_term');

// Build type name->tid map
$type_map = [];
foreach ($storage->loadByProperties(['vid' => 'airplane_types']) as $t) {
  $type_map[$t->getName()] = (int)$t->id();
}
// Build mission name->tid map
$mission_map = [];
foreach ($storage->loadByProperties(['vid' => 'airplane_mission_types']) as $t) {
  $mission_map[$t->getName()] = (int)$t->id();
}

// Existing models for this make
$existing_models = [];
$q = $storage->getQuery()->accessCheck(FALSE)
  ->condition('vid', 'airplane_models')
  ->condition('field_brand', $make_tid);
foreach ($storage->loadMultiple($q->execute()) as $m) {
  $existing_models[strtolower($m->getName())] = (int)$m->id();
}

// All existing versions
$existing_versions = [];
foreach ($storage->loadByProperties(['vid' => 'airplane_versions']) as $v) {
  $existing_versions[strtolower($v->getName())] = (int)$v->id();
}

$mc = 0; $ms = 0; $vc = 0; $vu = 0;

foreach ($entries as $entry) {
  $model_name  = trim($entry['model']);
  $version_names = $entry['versions'];
  $type_name   = $entry['type'];
  $mission_names = $entry['mission_types'];
  $key = strtolower($model_name);

  $type_tid = isset($type_map[$type_name]) ? $type_map[$type_name] : null;
  $mission_tids = array_filter(array_map(fn($mn) => $mission_map[$mn] ?? null, $mission_names));
  $mission_refs = array_map(fn($tid) => ['target_id' => $tid], array_values($mission_tids));

  if (isset($existing_models[$key])) {
    $model_tid = $existing_models[$key];
    // Update type/mission on existing term
    $mt = $storage->load($model_tid);
    if ($type_tid) $mt->set('field_airplane_type', [['target_id' => $type_tid]]);
    if ($mission_refs) $mt->set('field_mission_type', $mission_refs);
    $mt->save();
    $ms++;
  } else {
    $fields = [
      'vid' => 'airplane_models',
      'name' => $model_name,
      'field_brand' => [['target_id' => $make_tid]],
    ];
    if ($type_tid) $fields['field_airplane_type'] = [['target_id' => $type_tid]];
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
      $vt = $storage->create(['vid' => 'airplane_versions', 'name' => $vname,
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

    progress["models_done"][make_name] = {"make_tid": make_tid, "count": len(valid),
                                          "models_created": res.get("mc", 0)}
    save_progress(progress)


# ── Export JSON ────────────────────────────────────────────────────────────────

def export_json():
    print("\n=== Exporting JSON files to collections/airplanes/ ===")
    COLLECTIONS.mkdir(parents=True, exist_ok=True)

    # Types
    types_out = [{"name": t} for t in AIRPLANE_TYPES]
    (COLLECTIONS / "vocabulary_types.json").write_text(json.dumps(types_out, indent=2))
    print(f"vocabulary_types.json: {len(types_out)} entries")

    # Mission types
    missions_out = [{"name": m} for m in MISSION_TYPES]
    (COLLECTIONS / "vocabulary_mission_types.json").write_text(json.dumps(missions_out, indent=2))
    print(f"vocabulary_mission_types.json: {len(missions_out)} entries")

    # Makes
    makes_json = drush(r"""
$s = \Drupal::entityTypeManager()->getStorage('taxonomy_term');
$makes = $s->loadByProperties(['vid' => 'airplane_brands']);
$out = [];
foreach ($makes as $t) {
  $out[] = ['name' => $t->getName(), 'description' => $t->getName() . ' Aircraft'];
}
usort($out, fn($a,$b) => strcmp($a['name'],$b['name']));
echo json_encode($out);
""")
    makes = json.loads(makes_json)
    (COLLECTIONS / "vocabulary_brands.json").write_text(json.dumps(makes, indent=2))
    print(f"vocabulary_brands.json: {len(makes)} entries")

    # Models
    models_json = drush(r"""
$s = \Drupal::entityTypeManager()->getStorage('taxonomy_term');
$models = $s->loadByProperties(['vid' => 'airplane_models']);
$out = [];
foreach ($models as $m) {
  $make_tid = $m->get('field_brand')->target_id;
  $make = $make_tid ? $s->load($make_tid) : null;
  $type_tid = $m->get('field_airplane_type')->target_id;
  $type = $type_tid ? $s->load($type_tid) : null;
  $mission_tids = array_column($m->get('field_mission_type')->getValue(), 'target_id');
  $missions = array_map(fn($tid) => ($t = $s->load($tid)) ? $t->getName() : '', $mission_tids);
  $out[] = [
    'name' => $m->getName(),
    'parent_name' => $make ? $make->getName() : '',
    'type' => $type ? $type->getName() : '',
    'mission_types' => array_values(array_filter($missions)),
  ];
}
usort($out, fn($a,$b) => strcmp($a['parent_name'].$a['name'], $b['parent_name'].$b['name']));
echo json_encode($out);
""")
    models = json.loads(models_json)
    (COLLECTIONS / "vocabulary_models.json").write_text(json.dumps(models, indent=2))
    print(f"vocabulary_models.json: {len(models)} entries")

    # Versions — one entry per (version × model) pair
    versions_json = drush(r"""
$s = \Drupal::entityTypeManager()->getStorage('taxonomy_term');
$versions = $s->loadByProperties(['vid' => 'airplane_versions']);
$out = [];
foreach ($versions as $v) {
  $model_refs = $v->get('field_model')->getValue();
  if (empty($model_refs)) {
    $out[] = ['name' => $v->getName(), 'parent_name' => ''];
  } else {
    foreach ($model_refs as $ref) {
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
    parser.add_argument("--make", help="Process only this make (phase 2)")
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

    # Phase 1
    if args.phase in ("1", "all") and not args.make:
        make_list = phase1_makes(llm_model, args.force, progress)
    else:
        raw = drush(r"""
$terms = \Drupal::entityTypeManager()->getStorage('taxonomy_term')->loadByProperties(['vid' => 'airplane_brands']);
echo json_encode(array_map(fn($t) => ['tid' => (int)$t->id(), 'name' => $t->getName()], array_values($terms)));
""")
        make_list = json.loads(raw)

    # Phase 2
    if args.phase in ("2", "all"):
        print(f"\n=== Phase 2: Models + Versions ({len(make_list)} makes) ===")

        if args.make:
            target = next((m for m in make_list if m["name"].lower() == args.make.lower()), None)
            if not target:
                print(f"Make '{args.make}' not found.")
                sys.exit(1)
            make_list = [target]

        for i, make in enumerate(make_list):
            print(f"\n[{i+1}/{len(make_list)}] {make['name']}")
            phase2_make(make["name"], make["tid"], llm_model, progress, args.force)

        subprocess.run(["ddev", "drush", "search-api:index"], cwd=str(DRUPAL_ROOT), capture_output=True)
        subprocess.run(["ddev", "drush", "cr"], cwd=str(DRUPAL_ROOT), capture_output=True)

        counts = drush(r"""
$s = \Drupal::entityTypeManager()->getStorage('taxonomy_term');
echo json_encode([
  'makes'    => count($s->loadByProperties(['vid' => 'airplane_brands'])),
  'models'   => count($s->loadByProperties(['vid' => 'airplane_models'])),
  'versions' => count($s->loadByProperties(['vid' => 'airplane_versions'])),
]);
""")
        c = json.loads(counts)
        print(f"\nDrupal totals — Makes: {c['makes']} | Models: {c['models']} | Versions: {c['versions']}")

    export_json()


if __name__ == "__main__":
    main()
