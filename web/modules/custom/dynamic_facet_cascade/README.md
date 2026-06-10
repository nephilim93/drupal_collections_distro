# Dynamic Facet Cascade — Pre-Filter Block

A Drupal module that places a configurable block of cascading AJAX dropdowns in front of a search results page built with **Views on top of a Search API index**. Users make sequential selections (e.g. Make → Model → Version) and are redirected to that Views page pre-filtered with the chosen facet values appended to the URL.

The module is heavily tied to **Views**: the redirect target must be a Views *page display* whose base table is a Search API index, and the facets it pre-fills must use that display as their facet source (`search_api:views_page__{view}__{display}`). The preset admin form only offers views that satisfy this, and the optional content-based cascade mode queries the same index the view is built on.

---

## Table of Contents

1. [Overview](#overview)
2. [Architecture](#architecture)
3. [Requirements](#requirements)
4. [Installation](#installation)
5. [Configuration](#configuration)
   - [Step 1 — Create a Preset](#step-1--create-a-preset)
   - [Step 2 — Cascade Levels](#step-2--cascade-levels)
   - [Step 3 — Tabs](#step-3--tabs)
   - [Step 4 — Place the Block](#step-4--place-the-block)
6. [Cascade Modes](#cascade-modes)
7. [URL Format](#url-format)
8. [Tabs & the Dominant Dimension](#tabs--the-dominant-dimension)
9. [Dominant Term Pre-Selection](#dominant-term-pre-selection)
10. [Drush Commands](#drush-commands)
11. [Collection Data Pipeline](#collection-data-pipeline)
12. [Image Generation](#image-generation)
13. [Developer Reference](#developer-reference)

---

## Overview

**Problem**: Search API + Facets provides powerful filtering, but users face an overwhelming wall of checkboxes or dropdowns with hundreds of options. There is no native way to scope the selection progressively (e.g. "first pick a brand, then only see models for that brand").

**Solution**: This module adds a pre-filter block that sits above the search view. Each dropdown only reveals options relevant to the parent selection, creating a guided search funnel. On submit, the block builds a Facets-compatible URL (`?f[]=brand:toyota&f[]=model:corolla`) and redirects to the view.

### Example flow

```
[Make ▾ Toyota] → [Model ▾ Corolla] → [Version ▾ LE] → [Search]
                         ↑ only Toyota models         ↑ only Corolla versions
```

---

## Architecture

### Config entity: `DynamicFacetCascadePreset`

All configuration lives in a single config entity (`dynamic_facet_cascade_preset`). One preset = one block variant. A preset stores:

| Field | Purpose |
|---|---|
| `search_view_path` | The `/path` of the Search API view page to redirect to |
| `facet_value_type` | How TIDs are passed in the URL: `tid` / `name` / `slug` |
| `cascade_existing_only` | Cascade mode switch (see [Cascade Modes](#cascade-modes)) |
| `cascade_levels` | Ordered chain of cascade levels (Make → Model → Version) |
| `tabs` | Tab variations — each tab adds an independent "dominant" dimension |

### Block derivation

The module uses a [deriver](src/Plugin/Deriver/DynamicFacetCascadeBlockDeriver.php) to expose one block per preset in the Block Layout UI. The block renders the [frontend form](src/Form/DynamicFacetCascadeForm.php).

### Taxonomy-based cascade (default)

Each cascade level corresponds to a taxonomy vocabulary. Terms in child vocabularies reference parent-level terms via an `entity_reference` field:

```
car_brands vocab    car_models vocab                  car_versions vocab
─────────────────   ──────────────────────────────    ──────────────────────────────
Toyota              Corolla  (field_brand → Toyota)   LE  (field_model → Corolla)
Honda               Camry    (field_brand → Toyota)   SE  (field_model → Corolla)
Nissan              Civic    (field_brand → Honda)    LX  (field_model → Civic)
```

`loadVocabularyOptions()` queries `field_model WHERE field_model = $selected_parent_tid` to filter each level. The reference field between adjacent levels is **auto-discovered** by inspecting field definitions — no manual configuration needed.

### Content-based cascade (`cascade_existing_only`)

When enabled, dropdown options are further filtered to only show terms that actually appear in the Search API index with indexed content. Uses the Search API facets API (`search_api_facets` query option) with a zero-result range query.

### Runtime derivation

Nothing about a level's vocabulary, reference field, or URL alias is stored in the preset config. All of it is **derived at runtime** from the configured Facets entity:

```
Facets entity ID
    → facet->getFieldIdentifier()          → e.g. "field_brand"
    → vocabFromFieldName("field_brand")    → e.g. "car_brands"
    → discoverReferenceField(child, parent)→ e.g. "field_brand" on car_models
    → facet->getUrlAlias()                 → e.g. "brand"
```

This means renaming a field or vocabulary only requires updating the Facets entity — the preset auto-adapts.

---

## Requirements

- Drupal 10 or 11
- [Search API](https://www.drupal.org/project/search_api) with a configured index
- **Views** (Drupal core): the search results page **must** be a Views page display whose base table is a Search API index — the preset form only lists such views
- [Facets](https://www.drupal.org/project/facets) with facet entities attached to that Views display (facet source `search_api:views_page__…`)
- Taxonomy vocabularies with entity reference fields linking parent → child levels

---

## Installation

```bash
# Place module in web/modules/custom/dynamic_facet_cascade
drush en dynamic_facet_cascade
drush cr
```

---

## Configuration

All preset management lives at **Admin → Configuration → Search and Metadata → Dynamic Facet Cascade** (`/admin/config/search/dynamic-facet-cascade`).

### Step 1 — Create a Preset

1. Click **Add Preset**.
2. Enter a **Label** (human-readable) and **Machine name** (used as the block ID).
3. **Search View Path**: pick the Search API view page that displays results. Only views backed by a Search API index appear in the list.
4. **Facet Value Type**: how the selected term is encoded in the redirect URL:
   - `tid` — numeric term ID (`?f[]=brand:42`). Most performant; safe for all term names.
   - `name` — raw term label (`?f[]=brand:Toyota`). Requires Facets configured to accept names.
   - `slug` — CSS-cleaned lowercase label (`?f[]=brand:toyota`). Human-friendly URLs.
5. **Cascade on existing content only**: see [Cascade Modes](#cascade-modes).

### Step 2 — Cascade Levels

Define the ordered chain. Each level maps to one Facets entity configured for the chosen view.

| Setting | Notes |
|---|---|
| **Facet** | Select from Facets entities attached to the chosen view. The module derives the vocabulary, URL alias, and inter-level reference field automatically. |
| **Form Label** | Label shown on the dropdown in the block (e.g. "Make", "Model", "Version"). |

Click **Add Level** / **Remove Level** to adjust the chain. A minimum of two levels is recommended.

> **Order matters.** Level 1 filters Level 2, Level 2 filters Level 3, etc. Arrange from broadest to most specific.

### Step 3 — Tabs

Tabs allow multiple named search variations in one block. Each tab adds an independent **dominant dimension** — a dropdown that is orthogonal to the cascade chain (e.g. Year or Era).

| Setting | Notes |
|---|---|
| **Tab Label** | Text shown on the tab button (e.g. "By Year"). |
| **Dominant Dimension** | A Facets entity whose selected value is included in the redirect URL alongside the cascade values. |
| **Exposed Dropdowns & Weights** | Check/uncheck which dropdowns appear on this tab. Weight controls left-to-right order. |

A single-tab preset renders no tab buttons — just the dropdowns.

### Step 4 — Place the Block

1. Go to **Structure → Block Layout**.
2. Find **Dynamic Facet Cascade: [Preset Label]** in the block list.
3. Place it in a region above your search view.
4. No special block settings needed — all config is in the preset.

---

## Cascade Modes

### Taxonomy-based (default, `cascade_existing_only = false`)

Options come directly from the taxonomy database. A selected Make shows all Models that reference that Make via `field_brand`, regardless of whether any nodes exist for those models. Fast and consistent — great for curated catalogs.

### Content-based (`cascade_existing_only = true`)

Each dropdown is additionally filtered against the live Search API index. A Model only appears if at least one indexed, published node references that Model. Slower (runs a Search API query per page load) but always accurate for sparse or frequently changing catalogs.

Choose content-based mode when your taxonomy is comprehensive (thousands of brands/models) but only a fraction have actual listings — otherwise users see options that lead to empty results.

---

## URL Format

On submit, the block builds a `?f[]=alias:value` query string and redirects to the configured view path:

```
/search?f[]=year:2023&f[]=brand:toyota&f[]=model:corolla&f[]=version:le
         ↑ dominant     ↑ level 1        ↑ level 2         ↑ level 3
```

The alias for each parameter comes from the Facets entity's **URL alias** setting. The value format depends on the preset's **Facet Value Type**.

On page load, the block reads any existing `f[]` parameters from the URL and pre-populates the dropdowns, so the user can refine an existing search without losing context.

---

## Tabs & the Dominant Dimension

The dominant dimension is an independent facet that defines a tab's theme. It is not part of the cascade chain — it filters results directly without cascading down. Common dominant dimensions:

- **Year** — "By Year" tab where year filters results but doesn't change which brands/models appear
- **Era** — "By Era" tab (1950s, 1960s, etc.)
- **Type** — "By Type" tab where selecting SUV or Sedan pre-scopes the cascade

When `cascade_existing_only` is on, the dominant also participates: selecting a dominant value additionally filters cascade options to only those with content matching that dominant term.

---

## Dominant Term Pre-Selection

Each tab's dominant can be pre-configured to always represent a specific term:

### Visible pre-selection

The dominant dropdown renders with the configured term already selected. The user can change it. Useful as a smart default (e.g. default year = current year).

### Hidden injection

The dominant dropdown is not rendered at all. The locked term is silently included in the redirect URL on every submit. Useful for segment-specific blocks:

- A "SUVs" block where `car_type = SUV` is always applied, invisible to the user
- A "Classics" block where `era = 1960s` is always injected

Configure via the **Limit to a specific term** checkbox on each tab in the preset form.

---

## Drush Commands

### `drush dfc-import [hierarchical|entity_reference]`

Imports demo taxonomy data for testing. Two modes:

- `hierarchical` — single `car_hierarchy` vocabulary with nested parent/child terms
- `entity_reference` — separate `car_brands`, `car_models`, `car_versions` vocabularies linked by entity reference fields (recommended for production)

### `drush dfc-import-models --collection=[cars|airplanes|boats]`

Imports brand, model, type, and mission-type terms from the JSON files in `collections/{collection}/`. Creates vocabularies and entity reference fields automatically if they don't exist.

```bash
drush dfc-import-models --collection=cars
drush dfc-import-models --collection=airplanes
drush dfc-import-models --collection=boats
```

### `drush dfc-import-versions --collection=[cars|airplanes|boats]`

Imports version terms with multi-value `field_model` references. Deduplicates by version name — if "LE" already exists, adds the new model TID to `field_model` rather than creating a duplicate term.

```bash
drush dfc-import-versions --collection=cars
```

### `drush dfc-classify`

Classifies existing nodes by inspecting their titles and assigning taxonomy term references (`field_brand`, `field_model`, `field_version`, `field_car_type`, `field_year`, `field_era`).

### `drush dfc-setup`

Full one-shot setup: creates vocabularies, entity reference fields, a Search API index, Facets entities, and a sample preset. Intended for clean environments and local development.

---

## Collection Data Pipeline

The module ships three ready-to-import vehicle catalogs in `collections/`:

| Collection | Brands | Models | Versions |
|---|---|---|---|
| `cars/` | 205 | 2,037 | 4,708 pairs |
| `airplanes/` | 138 | 668 | 1,147 pairs |
| `boats/` | 111 | 404 | 1,012 pairs |

Each collection directory contains:

```
collections/{collection}/
  vocabulary_brands.json        [{name, description}]
  vocabulary_models.json        [{name, parent_name(brand), type, mission_types}]
  vocabulary_versions.json      [{name, parent_name(model)}]  ← version×model pairs
  vocabulary_types.json         [{name}]
  vocabulary_mission_types.json [{name}]   (airplanes + boats only)
```

### Expanding the catalog with LLM

The `scripts/` directory contains Python scripts that query a local Ollama LLM model to generate and extend catalog data:

| Script | Purpose |
|---|---|
| `expand_catalog.py` | Worldwide car brands + models + versions |
| `expand_airplanes.py` | Civilian aircraft catalog (buyable/sellable) |
| `expand_boats.py` | Watercraft catalog |
| `rebuild_versions.py` | Re-queries LLM per model, rebuilds versions with multi-value `field_model` |

All scripts are two-phase (brands → models+versions) and fully resumable via `*_progress.json` sidecar files.

```bash
# Expand car catalog
python3 scripts/expand_catalog.py

# Single brand re-run
python3 scripts/expand_catalog.py --brand Toyota --force

# Boats — phase 1 (brands) only
python3 scripts/expand_boats.py --phase 1
```

> Scripts use `qwen2.5-coder:14b` via Ollama (`http://localhost:11434`).

### Multi-value version deduplication

Version terms are shared across models: one "LE" term can reference Corolla, Camry, and RAV4 simultaneously via a multi-value `field_model` field (cardinality = unlimited). The cascade query `condition('field_model', $selected_model_tid)` still filters correctly because it matches any value in the multi-value field. This dramatically reduces version vocabulary size while preserving correct cascade behavior.

---

## Image Generation

`scripts/generate_images.py` generates contextually accurate images for content nodes using a fully local two-model pipeline — no cloud APIs or tokens required:

| Step | Tool | Role |
|---|---|---|
| Prompt | qwen2.5-coder:14b (Ollama) | Reads node taxonomy terms → writes a precise photographic description |
| Render | SDXL-Turbo (diffusers + ROCm) | Renders the image on the local AMD GPU |
| Attach | Drupal managed files API | Saves JPEG, creates file entity, attaches to `field_images` |

```bash
# One-time setup (Python 3.12 venv required — 3.14 has no PyTorch wheels)
~/.local/bin/uv venv ~/imggen-venv --python 3.12
source ~/imggen-venv/bin/activate
pip install torch torchvision --index-url https://download.pytorch.org/whl/rocm6.3
pip install diffusers transformers accelerate safetensors Pillow

# Phase 1: generate prompts only (CPU, no GPU needed)
HSA_OVERRIDE_GFX_VERSION=10.3.0 python3 scripts/generate_images.py --phase 1

# Phase 2: render images (downloads SDXL-Turbo ~7 GB on first run)
HSA_OVERRIDE_GFX_VERSION=10.3.0 python3 scripts/generate_images.py --phase 2

# Test on 5 nodes before full run
HSA_OVERRIDE_GFX_VERSION=10.3.0 python3 scripts/generate_images.py --limit 5

# Single node by ID
HSA_OVERRIDE_GFX_VERSION=10.3.0 python3 scripts/generate_images.py --nid 524
```

Images are deduplicated by `brand|model|type|year` — 500 nodes with 292 unique combos generate 292 images; the rest reuse the same file. The script is fully resumable via `scripts/image_progress.json`.

> **VRAM note**: The script automatically calls Ollama's `keep_alive: 0` API before loading the diffusion pipeline to free VRAM. On a 16 GB GPU with Ollama holding ~10 GB, this is required before loading SDXL-Turbo (~7 GB).

---

## Developer Reference

### Key classes

| Class | Role |
|---|---|
| `DynamicFacetCascadePreset` | Config entity; stores all preset data |
| `DynamicFacetCascadePresetForm` | Admin add/edit form |
| `DynamicFacetCascadeForm` | Frontend search block form (user-facing) |
| `DynamicFacetCascadeBlock` | Block plugin — renders `DynamicFacetCascadeForm` |
| `DynamicFacetCascadeBlockDeriver` | Creates one block derivative per preset |
| `DynamicFacetCascadeCommands` | Drush commands for setup and data import |

### Adding a new collection type

1. Create vocabularies: `{type}_brands`, `{type}_models`, `{type}_versions`
2. Create entity reference fields: `field_brand` on models, `field_model` (cardinality = -1) on versions
3. (Optional) Create `{type}_types` and `{type}_mission_types` vocabularies with corresponding `field_{type}_type` and `field_mission_type` fields on models
4. Add JSON files in `collections/{type}/`
5. Extend `importModels()` in `DynamicFacetCascadeCommands.php` to handle the new type-specific fields (follow the `airplanes` / `boats` pattern)
6. Run `drush dfc-import-models --collection={type}` then `drush dfc-import-versions --collection={type}`

### Config schema

Preset config is defined in `config/schema/dynamic_facet_cascade.schema.yml`. Adding new fields to a preset requires:

1. Adding the field to the schema YAML
2. Adding it to `config_export` in the `@ConfigEntityType` annotation on `DynamicFacetCascadePreset`
3. Adding a public property to `DynamicFacetCascadePreset`
4. Handling it in `DynamicFacetCascadePresetForm::buildForm()` and `::save()`
5. Reading it in `DynamicFacetCascadeForm::buildForm()` where relevant

### Backward compatibility

The module transparently supports presets saved with earlier config shapes:

- Old `dominant_field` key on tabs → read as `dominant_facet_id`
- Old `facet_key` string (e.g. `f[0]=brand`) → alias parsed via `parseAliasFromKey()`
- Old format with `vocabulary` stored directly on levels → returned as-is from `getLevels()`; re-save via admin form to upgrade to the current Facets-entity-based format

### Caching

`DynamicFacetCascadeBlock::getCacheMaxAge()` returns `0` — the block is intentionally uncached because dropdown options depend on live form state and URL parameters that change per request. In high-traffic environments, consider caching vocabulary option arrays at the application level via `\Drupal::cache()`.
