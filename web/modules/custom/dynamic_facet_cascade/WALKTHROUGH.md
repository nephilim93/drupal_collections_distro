# Dynamic Facet Cascade — Code Walkthrough

This document explains how the module is built, file by file and concept by
concept. It is written for a junior Drupal developer: every time the module
uses a Drupal API or pattern, the *why* is explained, not just the *what*.

Read it next to the code — file paths are given for everything.

---

## 1. What the module does (in one minute)

A site has a search results page built as a **Views page display on top of
a Search API index** (e.g. `/car-search`) with **Facets** configured on it
(Brand, Model, Version, Year…). Facets normally appear *on* the search page
as checkbox/link widgets. This Views ↔ Search API pairing is the module's
foundation: everything a preset points at is resolved from that view.

This module provides a **block you can place anywhere** (typically the front
page) that shows a chain of dependent dropdowns:

```
[ Year ▾ ]  [ Make ▾ ]  →  [ Model ▾ ]  →  [ Version ▾ ]   [ Search ]
```

- Selecting a **Make** loads only that make's **Models** (via AJAX).
- Selecting a **Model** loads only that model's **Versions**.
- Pressing **Search** redirects to the view with the standard Facets URL
  format: `/car-search?f[0]=brand:25619&f[1]=model:27024`.

So the block is a *pre-filter*: it never runs the search itself, it just
builds a facet URL and sends the user there. The Views page (backed by the
Search API index) and the Facets module do the actual searching/filtering —
without such a view the module has nothing to redirect to.

One extra concept: **tabs**. A preset can define several tabs ("By Year",
"By Type"), each with its own *dominant* dropdown (the tab's theme — Year,
Type…) while sharing the same cascade chain.

---

## 2. The user-facing flow vs. the admin flow

There are two completely separate UIs in this module:

| Flow  | Who    | Entry point | Code |
|-------|--------|-------------|------|
| Admin | Site builder | `/admin/config/search/dynamic-facet-cascade` | `DynamicFacetCascadePresetForm` (config entity form) |
| Frontend | Visitor | Any page with the block | `DynamicFacetCascadeBlock` → `DynamicFacetCascadeForm` |

The bridge between them is the **preset**: a config entity the admin creates,
which the frontend reads at render time.

---

## 3. File map

```
dynamic_facet_cascade/
├── dynamic_facet_cascade.info.yml          Module identity + dependencies
├── dynamic_facet_cascade.routing.yml       Admin routes (CRUD for presets)
├── dynamic_facet_cascade.links.menu.yml    Entry under Config → Search
├── dynamic_facet_cascade.links.action.yml  "Add Preset" button on the listing
├── dynamic_facet_cascade.libraries.yml     The "tabs" JS/CSS library
├── drush.services.yml                      (site-only) registers the Drush command
├── config/
│   ├── install/…preset.test_preset.yml     A sample preset shipped with install
│   └── schema/…schema.yml                  Typed schema for the config entity
├── css/tabs.css                            Tab styling
├── js/tabs.js                              Tab switching behavior
├── src/
│   ├── Entity/DynamicFacetCascadePreset.php          The config entity
│   ├── DynamicFacetCascadePresetListBuilder.php      Admin listing table
│   ├── Form/DynamicFacetCascadePresetForm.php        Admin add/edit form
│   ├── Form/DynamicFacetCascadePresetDeleteForm.php  Delete confirmation
│   ├── Form/DynamicFacetCascadeForm.php              THE frontend form (core of the module)
│   ├── Plugin/Block/DynamicFacetCascadeBlock.php     Block plugin
│   ├── Plugin/Deriver/DynamicFacetCascadeBlockDeriver.php  One block per preset
│   └── Drush/Commands/…                    (site-only) demo-content importer
├── scripts/, collections/                  (site-only) demo data generators + JSON catalogs
└── README.md / HISTORY.md
```

"Site-only" files exist in this dev-site copy but are not part of the
module that would be published on drupal.org.

---

## 4. The config entity: `DynamicFacetCascadePreset`

**File:** `src/Entity/DynamicFacetCascadePreset.php`

### Why a config entity?

Drupal has two entity families:

- **Content entities** (nodes, terms, users): live in the database, created
  by editors, usually many thousands.
- **Config entities** (views, fields, facets… and our presets): live in
  config storage, created by site builders, exported to YAML with
  `drush config:export`, deployable between environments.

A preset is *site configuration* ("my front page search widget setup"), so a
config entity is the right tool. You get for free: YAML export/import, an
admin UI scaffold (list builder + forms declared in the annotation), and
cache tags.

### The annotation

Look at the `@ConfigEntityType` annotation at the top of the class. It wires
everything together **declaratively**:

- `handlers.list_builder` / `handlers.form` → which classes render the admin
  listing and the add/edit/delete forms. Drupal instantiates them for you.
- `config_prefix = "preset"` → exported config files are named
  `dynamic_facet_cascade.preset.<id>.yml`.
- `config_export` → exactly which properties get exported. If you add a
  property and forget to list it here, it silently won't save. (Classic
  gotcha.)
- `links` → URI templates used by `$entity->toUrl('edit-form')` etc. They
  must match `dynamic_facet_cascade.routing.yml`.

### What a preset stores

```yaml
search_view_path: /car-search        # where the Search button redirects
facet_value_type: tid                # how values appear in the URL: tid|name|slug
cascade_existing_only: true          # filter options to indexed content only
cascade_levels:                      # the ordered chain
  - { facet_id: brand,   label: Make }
  - { facet_id: model,   label: Model }
  - { facet_id: version, label: Version }
tabs:
  - label: 'By Year'
    dominant_facet_id: year          # this tab's own "theme" dropdown
    dominant_locked_term: ''         # optionally pin it to one term
    dominant_hidden: false           # optionally pin it AND hide it
    dropdowns: { ... enabled/weight per dropdown ... }
```

**Key design decision:** each level stores only a **Facets entity ID**
(`facet_id: brand`). It does *not* store vocabulary names, field names, or
URL aliases. All of that is *derived at runtime* from the Facets entity
(section 8). This keeps the config minimal and means renaming a facet's URL
alias never breaks a preset.

### The schema file

**File:** `config/schema/dynamic_facet_cascade.schema.yml`

Every config entity needs a schema describing its data types. Drupal uses it
for config validation, translation, and typed access. The pattern
`dynamic_facet_cascade.preset.*` matches every preset. If you add a new
property to the entity, add it to `config_export` in the annotation **and**
to this schema — both, always.

---

## 5. The block: plugin + deriver

### Why a deriver?

**Files:** `src/Plugin/Block/DynamicFacetCascadeBlock.php`,
`src/Plugin/Deriver/DynamicFacetCascadeBlockDeriver.php`

A naive implementation would create one generic block with a "choose preset"
setting. Instead, the block annotation declares a **deriver**:

```php
 * @Block(
 *   id = "dynamic_facet_cascade_block",
 *   deriver = "Drupal\dynamic_facet_cascade\Plugin\Deriver\DynamicFacetCascadeBlockDeriver"
 * )
```

At plugin-discovery time, Drupal calls
`DynamicFacetCascadeBlockDeriver::getDerivativeDefinitions()`, which loads
all presets and returns one block definition **per preset**, labelled with
the preset's label. The Block Layout UI then shows:

- *Dynamic Facet Cascade: Cars Search*
- *Dynamic Facet Cascade: Boats Search*

Each derivative's plugin ID is `dynamic_facet_cascade_block:<preset_id>` —
the part after the colon is the **derivative ID**, which the block reads
back at render time with `$this->getDerivativeId()`. That's the whole trick:
the block knows which preset it represents from its own plugin ID, no
settings form needed. This is the same pattern core uses for menu blocks
(one derivative per menu).

### What the block does

Almost nothing — and that's deliberate:

```php
public function build() {
  $preset_id = $this->getDerivativeId();
  return $this->formBuilder->getForm(
    '\Drupal\dynamic_facet_cascade\Form\DynamicFacetCascadeForm',
    $preset_id
  );
}
```

It delegates all rendering to the Form API. Extra arguments passed to
`getForm()` arrive as extra parameters in the form's `buildForm()` — that's
how the preset ID travels from block to form.

### Cacheability — read this twice

The block implements `getCacheContexts()` and `getCacheTags()`:

- **Context `url.query_args`** — the form pre-selects dropdowns from the
  current URL (`?f[0]=brand:25619`), so two URLs with different query
  strings must produce two different cached copies of the block. A cache
  *context* says "vary by this".
- **Tag from the preset entity** (`config:dynamic_facet_cascade.preset.X`) —
  when an admin edits the preset, this tag is invalidated and every cached
  copy of the block is discarded. A cache *tag* says "flush when this
  changes".
- **Tag `taxonomy_term_list`** — dropdown options come from taxonomy, so
  adding/removing terms must also invalidate the block.

An earlier version returned `getCacheMaxAge() = 0` ("never cache me").
That works, but it punches a hole in every page the block is on, hurting
anonymous-traffic performance. Contexts + tags give correctness *and*
caching. Prefer them over max-age 0 in almost every case.

### Dependency injection in plugins

The block implements `ContainerFactoryPluginInterface`. That interface tells
Drupal: "construct me through `create(ContainerInterface $container, ...)`".
Inside `create()` we pull services (`form_builder`, `entity_type.manager`)
from the container and hand them to the constructor.

Why not just call `\Drupal::formBuilder()` inline? Three reasons:
1. **Testability** — you can pass mocks to the constructor in a unit test.
2. **Explicit dependencies** — the constructor documents what the class needs.
3. **drupal.org policy** — code review for the security advisory program
   flags static `\Drupal::` calls in classes that support injection.

You'll see the same pattern in every class of this module: forms use
`ContainerInjectionInterface::create()`, the deriver uses
`ContainerDeriverInterface::create()`.

---

## 6. The frontend form: `DynamicFacetCascadeForm`

**File:** `src/Form/DynamicFacetCascadeForm.php` — the heart of the module.
Everything else is scaffolding around this class.

### High-level structure of `buildForm()`

```
buildForm($form, $form_state, $preset_id)
 ├─ Store/recover preset_id in $form_state   (survives AJAX rebuilds)
 ├─ Load the preset entity
 ├─ If multiple tabs: build tab nav buttons + hidden "active_tab" input
 └─ For each tab:
     ├─ Resolve the dominant facet (vocabulary, URL alias, index field)
     ├─ Resolve current values: POST input → form state → URL params
     ├─ Reset child levels whose parent is empty
     ├─ Build the dominant <select> (or a hidden input if locked+hidden)
     └─ For each cascade level:
         ├─ Level 1: all root terms of its vocabulary
         ├─ Level N: terms referencing the selected level N-1 term
         ├─ Optionally filter by the dominant ("type filter", section 8)
         ├─ Optionally filter to indexed content (section 9)
         └─ Attach #ajax so changing it rebuilds the next level
```

### How the AJAX cascade works

Each non-final dropdown declares:

```php
'#ajax' => [
  'callback' => '::updateDropdownsCallback',
  'wrapper'  => "dfc-tab-{$tab_idx}-dropdowns-wrapper",
  'event'    => 'change',
],
```

The Form API AJAX cycle, step by step (worth memorizing — it confuses
everyone at first):

1. User changes "Make". Drupal's JS POSTs the **whole form** to the server.
2. The server **rebuilds the entire form**: `buildForm()` runs again, this
   time with the user's input available. So when the code builds the
   "Model" dropdown, the selected Make is already in
   `$form_state->getUserInput()`, and the Model options are filtered by it.
3. `updateDropdownsCallback()` is called *after* the rebuild. It does **not**
   compute anything — it just picks which part of the rebuilt form to send
   back (the `dropdowns_wrapper` container of the tab that triggered).
4. The JS replaces the element with id `wrapper` with that HTML.

So the "logic" of the cascade lives in `buildForm()`, not in the callback.
This is the standard Drupal pattern: *AJAX callbacks select, builds compute.*

### Value resolution: `resolveFormValue()`

A dropdown's current value can come from three places, in priority order:

1. **POST user input** — what the user just selected (during AJAX).
2. **Form state values** — preserved values from earlier rebuilds.
3. **URL query parameters** — only on a fresh GET. If the visitor arrives at
   `?f[0]=brand:25619`, the Make dropdown is pre-selected with Audi. Helper
   chain: `getValueFromUrl()` parses the Facets `f[]` format, and
   `urlValueToTid()` converts a name/slug back to a term ID when the preset
   uses `facet_value_type: name|slug`.

This is what makes the block feel "sticky" when users come back from the
search page.

### Validation — a security lesson

The `<select>` elements deliberately do **not** set `'#validated' => TRUE`.

Background: Drupal core automatically validates that a submitted select
value is one of the rendered `#options` ("illegal choice" protection). The
`#validated => TRUE` flag *disables* that check, and an early version of
this module used it as a shortcut around the dynamic option problem.

Why that's dangerous: anyone can POST arbitrary values with curl. Without
the check, a forged term ID flows into the Search API conditions and the
redirect URL. The module now relies on core's protection, which works
naturally here because step 2 of the AJAX cycle rebuilds each level's
options from the *submitted parent value* — so for any honest submission the
selected value is always in the rebuilt option list, while a forged one is
rejected with "The submitted value X in the Model element is not allowed."

Lesson: if you ever feel you need `#validated => TRUE`, treat it as a smell.
Restructure the build so options are derivable from input instead.

### Access control on term queries

`loadVocabularyOptions()` uses two query strategies:

- An **entity query** with `->accessCheck(TRUE)` when filtering by parent or
  type. `accessCheck(TRUE)` makes the query respect publication status and
  term access for the current user. (`accessCheck(FALSE)` would leak
  unpublished terms to anonymous visitors — another thing security review
  flags.)
- `TermStorage::loadTree()` for the unfiltered top level — fast flat load.
  `loadTree()` performs **no access checks at all**, so the code manually
  skips rows with `status = 0`.

### `submitForm()` — building the redirect

On submit the form never searches. It:

1. Finds the active tab (from the hidden `active_tab` input).
2. For each enabled dropdown with a value: converts the TID to the
   configured `facet_value_type`, looks up the facet's **URL alias** from
   the Facets entity, and appends `"alias:value"` to an `f` array.
3. Redirects: `$form_state->setRedirectUrl()` to
   `search_view_path` + `?f[0]=...&f[1]=...` — exactly the URL format the
   Facets module's query-string processor understands. That's the entire
   integration contract with Facets: just URLs.

---

## 7. The admin form: `DynamicFacetCascadePresetForm`

**File:** `src/Form/DynamicFacetCascadePresetForm.php`

Extends `EntityForm`, so `$this->entity` is the preset being edited and
`save()` persists it. The interesting parts:

- **View picker** — `getSearchApiViewOptions()` lists only views whose
  `base_table` starts with `search_api_index_`, i.e. views actually backed
  by a Search API index. Only those can have facets.
- **Facet pickers** — `getFacetsForView()` matches Facets entities by their
  `facet_source_id` (`search_api:views_page__{view}__{display}`), so the
  admin can only pick facets that genuinely belong to the chosen view. This
  is how the module guarantees the runtime derivation in section 8 will work.
- **Add/Remove Level and Tab buttons** — classic Form API repeatable
  pattern: a counter (`num_levels`, `num_tabs`) lives in `$form_state`
  storage; the submit handlers (`addLevelSubmit()` etc.) bump the counter
  and call `$form_state->setRebuild()`; an AJAX callback returns the
  container so the page updates without a full reload. User input is synced
  into form state at the top of `buildForm()` so typing isn't lost when the
  structure changes.
- **Machine name widget** — the `id` field uses `#type => machine_name`
  with an `exists` callback; Drupal auto-generates `my_preset` from
  "My Preset" and prevents duplicates.

---

## 8. Runtime derivation — the module's cleverest part

The preset stores only Facets entity IDs. At render time the frontend form
derives everything else. Follow `resolveLevelConfig()`:

1. Load the Facets entity for the level's `facet_id`.
2. `$facet->getFieldIdentifier()` → the Search API **index field** (e.g.
   `field_brand`) — used for content-filter queries (section 9).
3. `$facet->getUrlAlias()` → the URL alias (e.g. `brand`) — used when
   building the redirect URL.
4. `vocabFromFieldName($field_id)` → walks Drupal's **field map**
   (`EntityFieldManager::getFieldMap()`) to find the field's definition and
   reads its `target_bundles` setting → the taxonomy **vocabulary** behind
   the facet (e.g. `car_brands`).
5. `discoverReferenceField($child_vocab, $parent_vocab)` → inspects the
   field definitions *on the child vocabulary's terms* and returns the
   entity-reference field pointing at the parent vocabulary (e.g. the
   `field_brand` field on `car_models` terms). This is how level N knows how
   to filter by level N-1 **without any field name ever being configured** —
   it is discovered from site structure.

The same discovery powers the optional **type filter**: if the dominant
vocabulary (e.g. `car_types`) is referenced by a level vocabulary (e.g.
`car_models` has a term-reference field to `car_types`), selecting a type
automatically narrows the models. No configuration; it simply works if the
fields exist.

Results are memoized per request in `$levelConfigCache` / `$viewCache`
because AJAX rebuilds call these resolvers repeatedly.

**Convention over configuration** is the theme: the site's field structure
*is* the configuration.

---

## 9. `cascade_existing_only` — content-based filtering

Without it, dropdowns show every taxonomy term (fine for curated catalogs).
With it, `filterOptionsByIndex()` removes options that would lead to zero
search results:

1. Resolve the preset's view → its `base_table` → the **Search API index**
   (`getIndexForPreset()`).
2. Build an index query with `range(0, 0)` — we want **zero rows**, only
   facet counts. Cheap.
3. Add the current selections as conditions (`status = 1`, parent levels,
   dominant), so counts reflect the live context.
4. Request facets on the target field via the `search_api_facets` query
   option, `min_count = 1`.
5. Keep only options whose TID appears in the returned facet values. (Solr
   wraps values in quotes — `"42"` — hence the `trim($fv['filter'], '"')`.)
6. **Fail open**: on any backend exception, log it and return the unfiltered
   options. A Solr hiccup should degrade to "too many options", never to an
   empty, broken dropdown.

---

## 10. The tabs UI: library, JS, CSS

**Files:** `dynamic_facet_cascade.libraries.yml`, `js/tabs.js`, `css/tabs.css`

The form attaches the library only when a preset has 2+ tabs:

```php
$form['#attached']['library'][] = 'dynamic_facet_cascade/tabs';
```

`js/tabs.js` is a textbook **Drupal behavior**:

- `Drupal.behaviors.dfcTabs.attach()` runs on initial load *and after every
  AJAX response* — that's why behaviors exist; a bare
  `$(document).ready()` would not re-run and freshly-AJAXed markup would be
  dead.
- `once('dfc-tabs', '.dfc-tabs-wrapper', context)` guarantees each wrapper
  is initialized a single time, even though `attach()` runs repeatedly.
- Clicking a tab toggles `.active` on buttons/panes and writes the tab ID
  into the hidden `.dfc-active-tab-input`. The *server* reads that hidden
  input on submit to know which tab's dropdowns to turn into the URL.
  All panes' inputs are always present in the POST; the hidden input
  decides which set counts.

---

## 11. Routing, menu links, action links

Three small YAML files, three different jobs — a common point of confusion:

- **`routing.yml`** — defines the URLs and what they do. The four routes use
  `_entity_list` and `_entity_form` defaults, so no controller class is
  needed; Drupal's generic entity controllers do the work. All routes
  require the `administer site configuration` permission.
- **`links.menu.yml`** — puts an entry in the admin *menu tree* (under
  Configuration → Search and metadata) pointing at the collection route.
- **`links.action.yml`** — renders the "+ Add Preset" button at the top of
  the listing page (`appears_on` that route).

A route makes a page exist; menu/action links make it *findable*.

---

## 12. Site-only extras (not part of the publishable module)

This dev-site copy contains demo tooling the drupal.org module won't ship:

- **`src/Drush/Commands/DynamicFacetCascadeCommands.php`** + 
  **`drush.services.yml`** — a Drush command that imports demo catalogs
  (vocabularies, terms, nodes) from the JSON files in `collections/`.
- **`collections/`** — generated catalogs (cars, boats, airplanes) used to
  populate a believable demo: brands → models → versions with references.
- **`scripts/`** — Python generators that produced those JSON catalogs.

If you only want to learn the module, you can ignore all three.

---

## 13. Patterns worth stealing for your own modules

1. **Config entity + block deriver** for "admin defines N widgets, each
   placeable as its own block".
2. **AJAX callbacks select, builds compute** — never put logic in the
   callback.
3. **Derive, don't store** — store stable IDs (a Facets entity ID), derive
   volatile details (aliases, field names, vocabularies) at runtime.
4. **Cache contexts/tags instead of max-age 0.**
5. **Fail open on backend errors** for non-critical UX features, with a log
   entry so you still find out.
6. **Constructor DI everywhere**; no `\Drupal::` in classes that support
   injection.
7. Never disable core's option validation (`#validated => TRUE`) to work
   around dynamic options — rebuild the options from input instead.

## 14. Suggested reading order for the code

1. `dynamic_facet_cascade.info.yml` + `routing.yml` (30 seconds each)
2. `src/Entity/DynamicFacetCascadePreset.php` — the data model
3. `src/Plugin/Deriver/DynamicFacetCascadeBlockDeriver.php` (tiny)
4. `src/Plugin/Block/DynamicFacetCascadeBlock.php` (small)
5. `src/Form/DynamicFacetCascadeForm.php` — slowly, with section 6 open
6. `src/Form/DynamicFacetCascadePresetForm.php` — the admin side
7. `js/tabs.js` — finish with the easy one
