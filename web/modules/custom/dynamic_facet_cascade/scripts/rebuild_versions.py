#!/usr/bin/env python3
"""
Rebuild car_versions taxonomy with multi-value field_model references.

Steps:
1. Query Ollama for trim levels per model
2. Build canonical version map: name -> [model_tids]
3. Apply to Drupal via drush (create/update terms, update nodes)
"""

import json
import subprocess
import sys
import time
import argparse
import re

OLLAMA_URL = "http://localhost:11434/api/generate"
MODEL = "gemma4:latest"


def ollama(prompt: str, retries: int = 3) -> str:
    import urllib.request
    payload = json.dumps({
        "model": MODEL,
        "prompt": prompt,
        "stream": False,
        "options": {"temperature": 0.1, "num_predict": 1024},
    }).encode()
    for attempt in range(retries):
        try:
            req = urllib.request.Request(
                OLLAMA_URL,
                data=payload,
                headers={"Content-Type": "application/json"},
                method="POST",
            )
            with urllib.request.urlopen(req, timeout=60) as resp:
                return json.loads(resp.read())["response"].strip()
        except Exception as e:
            if attempt == retries - 1:
                raise
            time.sleep(2)
    return ""


def get_versions_for_model(brand: str, model: str) -> list[str]:
    prompt = (
        f"List all official trim levels (versions) for the {brand} {model}. "
        f"Return ONLY a JSON array of short trim designation strings, no explanations. "
        f"Examples: [\"Base\", \"LE\", \"XLE\", \"SE\", \"Limited\", \"Sport\", \"Touring\", \"Platinum\"]. "
        f"Do NOT include body styles (Sedan/Coupe/Hatchback) unless they ARE the trim name. "
        f"Do NOT include the brand or model name in the trim strings. "
        f"If unknown, return [\"Base\"]. "
        f"Return ONLY valid JSON array, nothing else."
    )
    raw = ollama(prompt)
    # Strip markdown code fences if present
    raw = re.sub(r'```(?:json)?', '', raw).strip()
    # Try full parse first
    try:
        trims = json.loads(raw)
        if isinstance(trims, list):
            return [str(t).strip() for t in trims if str(t).strip()]
    except Exception:
        pass
    # Find outermost [...] — greedy
    match = re.search(r'\[.*\]', raw, re.DOTALL)
    if match:
        try:
            trims = json.loads(match.group())
            return [str(t).strip() for t in trims if str(t).strip()]
        except json.JSONDecodeError:
            pass
    # Truncated JSON fallback: extract quoted strings from partial response
    strings = re.findall(r'"([^"]+)"', raw)
    if strings:
        return [s.strip() for s in strings if s.strip()]
    if raw:
        print(f"    WARNING: unparseable response for {brand} {model}: {repr(raw[:100])}")
    return ["Base"]


def drush_eval(php: str) -> str:
    result = subprocess.run(
        ["ddev", "drush", "php:eval", php],
        capture_output=True, text=True, cwd="/home/chema/www/dynamic_facet_cascade_drupal"
    )
    return result.stdout.strip()


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--dry-run", action="store_true")
    parser.add_argument("--brand", help="Only process this brand name")
    parser.add_argument("--limit", type=int, default=0, help="Max models to process (0=all)")
    args = parser.parse_args()

    # ── Step 1: Load models from Drupal ───────────────────────────────────────
    print("Loading models from Drupal...")
    models_json = drush_eval(r"""
$storage = \Drupal::entityTypeManager()->getStorage('taxonomy_term');
$models = $storage->loadByProperties(['vid' => 'car_models']);
$out = [];
foreach ($models as $m) {
  $brand_tid = $m->get('field_brand')->target_id;
  $brand = $brand_tid ? $storage->load($brand_tid) : null;
  if (!$brand) continue;
  $out[] = ['tid' => (int)$m->id(), 'name' => $m->getName(), 'brand' => $brand->getName(), 'brand_tid' => (int)$brand_tid];
}
echo json_encode($out);
""")
    models = json.loads(models_json)

    if args.brand:
        models = [m for m in models if m["brand"].lower() == args.brand.lower()]
        print(f"Filtered to brand '{args.brand}': {len(models)} models")

    if args.limit:
        models = models[:args.limit]

    print(f"Processing {len(models)} models\n")

    # ── Step 2: Load existing version terms ───────────────────────────────────
    print("Loading existing version terms...")
    versions_json = drush_eval(r"""
$storage = \Drupal::entityTypeManager()->getStorage('taxonomy_term');
$terms = $storage->loadByProperties(['vid' => 'car_versions']);
$out = [];
foreach ($terms as $t) {
  $out[] = ['tid' => (int)$t->id(), 'name' => $t->getName()];
}
echo json_encode($out);
""")
    existing = {v["name"]: v["tid"] for v in json.loads(versions_json)}
    print(f"Existing version terms: {len(existing)}\n")

    # ── Step 3: Query LLM and build version map ────────────────────────────────
    # version_map: name -> set of model_tids
    version_map: dict[str, set] = {}
    # Pre-populate from existing terms (preserve their current field_model links)
    # We'll re-derive these from nodes too, but start fresh and let LLM drive it

    for i, m in enumerate(models):
        brand, model_name, model_tid = m["brand"], m["name"], m["tid"]
        print(f"[{i+1}/{len(models)}] {brand} {model_name} (TID {model_tid})")

        trims = get_versions_for_model(brand, model_name)
        print(f"    -> {trims}")

        for trim in trims:
            if trim not in version_map:
                version_map[trim] = set()
            version_map[trim].add(model_tid)

    print(f"\nVersion map built: {len(version_map)} unique version names")

    if args.dry_run:
        for name, tids in sorted(version_map.items()):
            print(f"  {name}: {len(tids)} models")
        return

    # ── Step 4: Apply to Drupal ────────────────────────────────────────────────
    # Serialize version_map for PHP: {name: [tid, tid, ...]}
    serialized = {name: sorted(list(tids)) for name, tids in version_map.items()}
    version_map_json = json.dumps(serialized)

    print("\nApplying to Drupal (create/update version terms)...")
    result = drush_eval(r"""
$version_map = json_decode('""" + version_map_json.replace("'", "\\'") + r"""', TRUE);
$storage = \Drupal::entityTypeManager()->getStorage('taxonomy_term');

$existing = [];
foreach ($storage->loadByProperties(['vid' => 'car_versions']) as $t) {
  $existing[$t->getName()] = $t;
}

$created = 0;
$updated = 0;

foreach ($version_map as $name => $model_tids) {
  if (isset($existing[$name])) {
    $term = $existing[$name];
    // Merge new model_tids with any already stored
    $current = array_column($term->get('field_model')->getValue(), 'target_id');
    $merged = array_unique(array_merge($current, $model_tids));
    $values = array_map(fn($tid) => ['target_id' => $tid], $merged);
    $term->set('field_model', $values);
    $term->save();
    $updated++;
  } else {
    $values = array_map(fn($tid) => ['target_id' => $tid], $model_tids);
    $term = $storage->create([
      'vid' => 'car_versions',
      'name' => $name,
      'field_model' => $values,
    ]);
    $term->save();
    $created++;
  }
}

echo json_encode(['created' => $created, 'updated' => $updated]);
""")
    res = json.loads(result)
    print(f"Created: {res['created']} terms, Updated: {res['updated']} terms")

    # ── Step 5: Fix nodes – match each node's version to correct TID ──────────
    print("\nFixing node version references...")
    fix_result = drush_eval(r"""
$node_storage = \Drupal::entityTypeManager()->getStorage('node');
$term_storage = \Drupal::entityTypeManager()->getStorage('taxonomy_term');

// Build lookup: model_tid -> [version_name -> version_tid]
$all_versions = $term_storage->loadByProperties(['vid' => 'car_versions']);
$model_version_map = []; // model_tid -> [name_lower -> tid]
foreach ($all_versions as $vt) {
  $model_refs = $vt->get('field_model')->getValue();
  foreach ($model_refs as $ref) {
    $mid = $ref['target_id'];
    $model_version_map[$mid][strtolower($vt->getName())] = $vt->id();
  }
}

// Load all nodes that have field_version set
$nids = $node_storage->getQuery()
  ->accessCheck(FALSE)
  ->condition('field_version', NULL, 'IS NOT NULL')
  ->execute();

$fixed = 0;
$unfixable = 0;

foreach ($node_storage->loadMultiple($nids) as $node) {
  $model_tid = $node->get('field_model')->target_id;
  if (!$model_tid || !isset($model_version_map[$model_tid])) {
    continue;
  }

  $current_vtid = $node->get('field_version')->target_id;
  $current_vterm = $term_storage->load($current_vtid);
  if (!$current_vterm) {
    // Deleted term - try to match by title
    $title = $node->label();
    $best_tid = null;
    foreach ($model_version_map[$model_tid] as $vname => $vtid) {
      if (stripos($title, $vname) !== false) {
        $best_tid = $vtid;
        break;
      }
    }
    if ($best_tid) {
      $node->set('field_version', $best_tid);
      $node->save();
      $fixed++;
    } else {
      $unfixable++;
    }
    continue;
  }

  // Check current version is valid for this model
  $current_name_lower = strtolower($current_vterm->getName());
  if (isset($model_version_map[$model_tid][$current_name_lower])) {
    $correct_tid = $model_version_map[$model_tid][$current_name_lower];
    if ($correct_tid != $current_vtid) {
      $node->set('field_version', $correct_tid);
      $node->save();
      $fixed++;
    }
  }
}

echo json_encode(['fixed' => $fixed, 'unfixable' => $unfixable]);
""")
    fix_res = json.loads(fix_result)
    print(f"Nodes fixed: {fix_res['fixed']}, Unfixable: {fix_res['unfixable']}")

    print("\nDone. Run: ddev drush search-api:index && ddev drush cr")


if __name__ == "__main__":
    main()
