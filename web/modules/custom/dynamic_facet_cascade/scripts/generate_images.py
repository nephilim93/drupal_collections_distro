#!/usr/bin/env python3
"""
generate_images.py — Generate contextually accurate images for Drupal car nodes.

Two-phase pipeline:
  Phase 1: Use gemma4 (Ollama) to build a rich image prompt from each node's
           taxonomy vocabulary terms (brand, model, version, type, year, era).
  Phase 2: Render images locally using Stable Diffusion XL via diffusers + ROCm.

Images are saved to Drupal's managed file system and attached to field_images.
Deduplication: nodes sharing the same brand+model+type+year reuse one image.
Fully resumable via progress JSON.

Usage:
  python3 generate_images.py                   # run all phases (1 then 2)
  python3 generate_images.py --phase 1         # prompts only (no GPU needed)
  python3 generate_images.py --phase 2         # render from saved prompts
  python3 generate_images.py --nid 524         # single node
  python3 generate_images.py --limit 10        # first N nodes (test run)
  python3 generate_images.py --force           # re-generate even if done
  python3 generate_images.py --model sdxl-turbo  # speed (default: sdxl)
"""

import json
import os
import re
import subprocess
import sys
import time
import argparse
import hashlib
import urllib.request
from pathlib import Path

# ── Paths ──────────────────────────────────────────────────────────────────────
SCRIPT_DIR    = Path(__file__).parent
DRUPAL_ROOT   = SCRIPT_DIR.parent.parent.parent.parent.parent
FILES_DIR     = DRUPAL_ROOT / "web" / "sites" / "default" / "files" / "car_images"
PROGRESS_FILE = SCRIPT_DIR / "image_progress.json"
OLLAMA_URL    = "http://localhost:11434/api/generate"
PROMPT_MODEL  = "qwen2.5-coder:14b"  # gemma4 variants return empty; qwen works

# SD model choices
SD_MODELS = {
    "sdxl":         "stabilityai/stable-diffusion-xl-base-1.0",
    "sdxl-turbo":   "stabilityai/sdxl-turbo",
    "sd21":         "stabilityai/stable-diffusion-2-1",
}

# ── Progress ───────────────────────────────────────────────────────────────────

def load_progress() -> dict:
    if PROGRESS_FILE.exists():
        return json.loads(PROGRESS_FILE.read_text())
    return {"prompts": {}, "images": {}, "nodes_done": {}}


def save_progress(p: dict):
    PROGRESS_FILE.write_text(json.dumps(p, indent=2))


# ── Drupal helpers ─────────────────────────────────────────────────────────────

def drush(php: str) -> str:
    r = subprocess.run(
        ["ddev", "drush", "php:eval", php],
        capture_output=True, text=True, cwd=str(DRUPAL_ROOT),
    )
    if r.returncode != 0 and r.stderr:
        print(f"    DRUSH ERROR: {r.stderr[:300]}")
    return r.stdout.strip()


def load_all_car_nodes() -> list[dict]:
    raw = drush(r"""
$storage = \Drupal::entityTypeManager()->getStorage('node');
$nids = $storage->getQuery()->accessCheck(FALSE)->condition('type','car')->execute();
$out = [];
foreach ($storage->loadMultiple($nids) as $n) {
  $brand   = $n->get('field_brand')->entity;
  $model   = $n->get('field_model')->entity;
  $version = $n->get('field_version')->entity;
  $type    = $n->get('field_car_type')->entity;
  $year    = $n->get('field_year')->entity;
  $era     = $n->get('field_era')->entity;
  $out[] = [
    'nid'     => (int)$n->id(),
    'brand'   => $brand   ? $brand->getName()   : '',
    'model'   => $model   ? $model->getName()   : '',
    'version' => $version ? $version->getName() : '',
    'type'    => $type    ? $type->getName()    : '',
    'year'    => $year    ? $year->getName()    : '',
    'era'     => $era     ? $era->getName()     : '',
  ];
}
echo json_encode($out);
""")
    return json.loads(raw)


def attach_image_to_node(nid: int, file_path: str) -> bool:
    """Create a Drupal managed file and attach it to the node's field_images."""
    rel_path = os.path.relpath(file_path, str(DRUPAL_ROOT / "web" / "sites" / "default" / "files"))
    uri = "public://" + rel_path.replace("\\", "/")
    php = r"""
$nid      = """ + str(nid) + r""";
$uri      = '""" + uri + r"""';
$abs_path = \Drupal::service('file_system')->realpath($uri);
if (!$abs_path || !file_exists($abs_path)) {
  echo json_encode(['ok' => false, 'error' => 'file not found: ' . $uri]);
  return;
}
$file = \Drupal\file\Entity\File::create([
  'uri'    => $uri,
  'status' => 1,
  'uid'    => 1,
]);
$file->save();
$node = \Drupal::entityTypeManager()->getStorage('node')->load($nid);
$node->set('field_images', [['target_id' => $file->id(), 'alt' => $node->getTitle()]]);
$node->save();
echo json_encode(['ok' => true, 'fid' => (int)$file->id()]);
"""
    result = drush(php)
    try:
        r = json.loads(result)
        return r.get("ok", False)
    except Exception:
        print(f"    ERROR attaching image: {repr(result[:200])}")
        return False


# ── Phase 1: Prompt generation via gemma4 ─────────────────────────────────────

PROMPT_SYSTEM = (
    "You write precise, professional automotive stock photography prompts. "
    "Output exactly one sentence. No explanation. No quotes around it."
)


def build_prompt_for_node(node: dict) -> str:
    brand   = node["brand"]   or "car"
    model   = node["model"]   or ""
    version = node["version"] or ""
    ctype   = node["type"]    or "vehicle"
    year    = node["year"]    or ""
    era     = node["era"]     or ""

    version_str = f" {version}" if version and version.lower() not in ("base", "standard") else ""
    year_str    = f"{year} " if year else ""
    era_str     = f", {era} era styling" if era and era not in ("2020s", "2010s") else ""

    user_msg = (
        f"Write a professional automotive stock photo prompt for a "
        f"{year_str}{brand} {model}{version_str} ({ctype}{era_str}). "
        f"Include: exact body color (choose a realistic popular color for this model), "
        f"shooting angle (3/4 front or side), background (studio white or outdoor scenic), "
        f"lighting style. One sentence, highly specific, photorealistic."
    )

    payload = json.dumps({
        "model": PROMPT_MODEL,
        "prompt": user_msg,
        "system": PROMPT_SYSTEM,
        "stream": False,
        "options": {"temperature": 0.4, "num_predict": 120},
    }).encode()

    for attempt in range(3):
        try:
            req = urllib.request.Request(
                OLLAMA_URL, data=payload,
                headers={"Content-Type": "application/json"}, method="POST",
            )
            with urllib.request.urlopen(req, timeout=60) as resp:
                raw = json.loads(resp.read())["response"].strip()
                # Strip any stray quotes the model adds
                raw = raw.strip('"\'')
                return raw
        except Exception as e:
            if attempt == 2:
                print(f"    Ollama error: {e}")
                # Fallback deterministic prompt
                return (
                    f"Professional studio photograph of a {year_str}{brand} {model}{version_str}, "
                    f"{ctype}, silver, 3/4 front angle, white background, sharp focus, "
                    f"automotive advertising style, 8k."
                )
            time.sleep(2)
    return ""


def phase1_prompts(nodes: list[dict], progress: dict, force: bool) -> dict:
    print(f"\n=== Phase 1: Generating prompts for {len(nodes)} nodes via gemma4 ===")
    prompts = progress.get("prompts", {})

    # Deduplicate by combo key so we only call LLM once per unique combo
    combo_map: dict[str, str] = {}  # combo_key -> prompt
    for combo_key, prompt in prompts.items():
        combo_map[combo_key] = prompt

    done = 0
    for i, node in enumerate(nodes):
        key = f"{node['brand']}|{node['model']}|{node['type']}|{node['year']}"
        if not force and key in combo_map:
            continue

        print(f"  [{i+1}/{len(nodes)}] {node['brand']} {node['model']} {node['year']} ({node['type']})")
        prompt = build_prompt_for_node(node)
        print(f"    → {prompt[:100]}...")
        combo_map[key] = prompt
        done += 1

        if done % 20 == 0:
            progress["prompts"] = combo_map
            save_progress(progress)

    progress["prompts"] = combo_map
    save_progress(progress)
    print(f"Phase 1 done. {len(combo_map)} unique prompts.")
    return combo_map


# ── Phase 2: Image generation via diffusers + ROCm ────────────────────────────

def unload_ollama_models():
    """Tell Ollama to evict all loaded models from VRAM before we load diffusers."""
    try:
        resp = urllib.request.urlopen("http://localhost:11434/api/ps", timeout=5)
        ps = json.loads(resp.read())
        loaded = [m["name"] for m in ps.get("models", [])]
    except Exception:
        loaded = []

    for name in loaded:
        print(f"  Unloading Ollama model: {name}")
        payload = json.dumps({"model": name, "keep_alive": 0, "prompt": "", "stream": False}).encode()
        try:
            req = urllib.request.Request(
                OLLAMA_URL, data=payload,
                headers={"Content-Type": "application/json"}, method="POST",
            )
            urllib.request.urlopen(req, timeout=30)
        except Exception as e:
            print(f"    Warning: could not unload {name}: {e}")

    if loaded:
        time.sleep(3)  # give Ollama a moment to release VRAM
        print(f"  Unloaded {len(loaded)} Ollama model(s).")
    else:
        print("  No Ollama models were loaded.")


def load_pipeline(model_key: str):
    """Unload Ollama models, then load the SD pipeline onto the AMD GPU."""
    try:
        import torch
        from diffusers import (
            StableDiffusionXLPipeline,
            AutoPipelineForText2Image,
            DPMSolverMultistepScheduler,
        )
    except ImportError:
        print("ERROR: diffusers/torch not installed in this environment.")
        print("Run: pip install torch diffusers transformers accelerate")
        sys.exit(1)

    print("Freeing VRAM: unloading Ollama models...")
    unload_ollama_models()

    import torch as _torch
    _torch.cuda.empty_cache()

    model_id = SD_MODELS.get(model_key, SD_MODELS["sdxl"])
    is_turbo = "turbo" in model_key

    print(f"Loading {model_id} ...")
    print(f"  Device: {'cuda' if torch.cuda.is_available() else 'cpu'}")

    if is_turbo:
        pipe = AutoPipelineForText2Image.from_pretrained(
            model_id,
            torch_dtype=torch.float16,
            variant="fp16",
        )
    else:
        pipe = StableDiffusionXLPipeline.from_pretrained(
            model_id,
            torch_dtype=torch.float16,
            variant="fp16",
            use_safetensors=True,
        )
        pipe.scheduler = DPMSolverMultistepScheduler.from_config(
            pipe.scheduler.config,
            use_karras_sigmas=True,
        )

    if torch.cuda.is_available():
        pipe = pipe.to("cuda")
        pipe.enable_attention_slicing()
    else:
        print("WARNING: No CUDA/ROCm device found. Running on CPU — will be very slow.")
        pipe = pipe.to("cpu")

    return pipe, is_turbo


def generate_image(pipe, prompt: str, is_turbo: bool, output_path: Path) -> bool:
    """Render one image and save to output_path."""
    try:
        import torch
        negative = (
            "blurry, low quality, watermark, text, logo, deformed, "
            "cartoon, illustration, painting, bad anatomy, ugly, duplicate"
        )
        with torch.inference_mode():
            if is_turbo:
                result = pipe(
                    prompt=prompt,
                    num_inference_steps=4,
                    guidance_scale=0.0,
                    width=896, height=512,
                )
            else:
                result = pipe(
                    prompt=prompt + ", professional automotive photography, studio quality, 8k",
                    negative_prompt=negative,
                    num_inference_steps=25,
                    guidance_scale=7.5,
                    width=896, height=512,
                )
        img = result.images[0]
        output_path.parent.mkdir(parents=True, exist_ok=True)
        img.save(str(output_path), "JPEG", quality=92)
        return True
    except Exception as e:
        print(f"    ERROR generating image: {e}")
        return False


def phase2_images(nodes: list[dict], combo_map: dict, progress: dict,
                  force: bool, model_key: str):
    print(f"\n=== Phase 2: Rendering {len(nodes)} nodes with {model_key} ===")
    FILES_DIR.mkdir(parents=True, exist_ok=True)

    images_done = progress.get("images", {})    # combo_key -> file_path
    nodes_done  = progress.get("nodes_done", {}) # str(nid) -> True

    # Load model once
    pipe, is_turbo = load_pipeline(model_key)

    for i, node in enumerate(nodes):
        nid = node["nid"]
        if not force and str(nid) in nodes_done:
            continue

        key = f"{node['brand']}|{node['model']}|{node['type']}|{node['year']}"
        prompt = combo_map.get(key, "")
        if not prompt:
            print(f"  [{i+1}] NID {nid}: no prompt, skipping")
            continue

        print(f"  [{i+1}/{len(nodes)}] NID {nid}: {node['brand']} {node['model']} {node['year']}")

        # Reuse image if same combo was already rendered
        if not force and key in images_done and Path(images_done[key]).exists():
            img_path = images_done[key]
            print(f"    Reusing existing image: {Path(img_path).name}")
        else:
            # Generate unique filename from key hash
            khash = hashlib.md5(key.encode()).hexdigest()[:8]
            safe_brand = re.sub(r'[^a-z0-9]', '_', node['brand'].lower())[:20]
            safe_model = re.sub(r'[^a-z0-9]', '_', node['model'].lower())[:20]
            fname = f"car_{safe_brand}_{safe_model}_{khash}.jpg"
            out_path = FILES_DIR / fname

            print(f"    Prompt: {prompt[:80]}...")
            ok = generate_image(pipe, prompt, is_turbo, out_path)
            if not ok:
                continue

            img_path = str(out_path)
            images_done[key] = img_path
            progress["images"] = images_done
            save_progress(progress)
            print(f"    Saved: {fname}")

        # Attach to Drupal node
        ok = attach_image_to_node(nid, img_path)
        if ok:
            nodes_done[str(nid)] = True
            progress["nodes_done"] = nodes_done
            save_progress(progress)
            print(f"    Attached to node {nid} ✓")
        else:
            print(f"    WARNING: failed to attach image to node {nid}")

    print(f"\nPhase 2 done. {len(nodes_done)} nodes updated.")


# ── Main ───────────────────────────────────────────────────────────────────────

def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--phase", choices=["1", "2", "all"], default="all")
    parser.add_argument("--nid", type=int, help="Process a single node ID")
    parser.add_argument("--limit", type=int, help="Process only first N nodes")
    parser.add_argument("--force", action="store_true", help="Re-generate even if already done")
    parser.add_argument("--model", choices=list(SD_MODELS.keys()), default="sdxl-turbo",
                        help="SD model to use (default: sdxl-turbo for speed)")
    args = parser.parse_args()

    progress = load_progress()

    print("Loading car nodes from Drupal...")
    nodes = load_all_car_nodes()
    print(f"Found {len(nodes)} car nodes.")

    if args.nid:
        nodes = [n for n in nodes if n["nid"] == args.nid]
        if not nodes:
            print(f"Node {args.nid} not found.")
            sys.exit(1)

    if args.limit:
        nodes = nodes[: args.limit]

    # Phase 1
    if args.phase in ("1", "all"):
        combo_map = phase1_prompts(nodes, progress, args.force)
    else:
        combo_map = progress.get("prompts", {})

    # Phase 2
    if args.phase in ("2", "all"):
        phase2_images(nodes, combo_map, progress, args.force, args.model)

    print("\nDone.")


if __name__ == "__main__":
    main()
