# Dynamic Facet Cascading Pre Filter

The **Dynamic Facet Cascading Pre Filter** module provides an AJAX-driven search block that offers dependent cascading dropdown filtering (e.g. Brand -> Model -> Version -> Year) and redirects users to a Search API Solr view with pre-applied facet filters.

This is extremely useful for websites requiring a structured vehicle search, directory filtering, or complex multi-level taxonomy classification.

---

## Compatibility
This module is fully compatible with:
- **Drupal 9.2+**
- **Drupal 10.x**
- **Drupal 11.x**
- **Drush 10 / 11 / 12 / 13**

---

## Requirements
This module depends on the following contrib modules:
- [Search API](https://www.drupal.org/project/search_api) (`search_api`)
- [Facets](https://www.drupal.org/project/facets) (`facets`)



## Taxonomy Support
The module supports two types of taxonomy structures:

### A. Single Hierarchical Vocabulary
- A single vocabulary (e.g., *Car Hierarchy*) contains all levels nested as parents and children:
  ```
  - Toyota (Level 1)
    -- Corolla (Level 2)
      --- LE (Level 3)
  ```

### B. Separate Vocabularies (Entity Reference)
- Each level has its own vocabulary (e.g. *Car Brands*, *Car Models*, *Car Versions*).
- Dependent levels contain an **Entity Reference** field that links back to their parent vocabulary term:
  - *Car Models* terms have a field (e.g., `field_brand`) referencing terms in *Car Brands*.
  - *Car Versions* terms have a field (e.g., `field_model`) referencing terms in *Car Models*.

---

## Configuration

Navigate to the administration settings at `/admin/config/search/dynamic-facet-cascade`.

### General Settings
- **Search View Path**: The path to your Solr Search View (e.g., `/search` or `/search/node`).
- **Hierarchy Type**: Choose either *Single Hierarchical Vocabulary* or *Separate Vocabularies*.
- **Facet Value Type**: Choose how the selected term is passed to the URL query parameters:
  - **Term ID**: Passes numeric TID (e.g. `?f[0]=brand:123`).
  - **Term Name**: Passes raw name (e.g. `?f[0]=brand:Toyota`).
  - **Clean URL Slug**: Passes a lowercase, clean slug (e.g. `?f[0]=brand:toyota`).

### Level 1 - 4 Settings
For each hierarchy level, configure:
- **Vocabulary**: The taxonomy vocabulary used for the level.
- **Form Label**: The label displayed on the dropdown select element (e.g., *Make*, *Model*).
- **Facet URL Key**: The URL parameter format utilized by your Facet blocks. Examples:
  - `f[0]=brand` (translates to `?f[0]=brand:value`)
  - `brand` (translates to `?brand=value`)
- **Entity Reference Field** (Levels 2 & 3 only): The machine name of the reference field linking the term to its parent (only required when using the *Separate Vocabularies* hierarchy type).

---

## Drush Commands
The module provides automated testing and setup commands to jumpstart development.

### 1. Import Demo Taxonomy Data
Populates vocabularies with realistic automobile data (Toyota, Ford, Honda, etc.):
- **Hierarchical Structure**:
  ```bash
  drush dynamic-facet-cascade:import hierarchical
  # Alias: drush dfc-import hierarchical
  ```
- **Entity Reference Structure**:
  ```bash
  drush dynamic-facet-cascade:import entity_reference
  # Alias: drush dfc-import entity_reference
  ```

### 2. Create Sample Nodes
Generates a custom **Car** content type, attaches the reference fields, and creates sample node records linked to the imported taxonomy terms:
```bash
drush dynamic-facet-cascade:import-nodes
# Alias: drush dfc-nodes
```

### 3. Programmatic Search API & Solr Setup
Configures the Search API Server (`solr_server`) using Solr Cloud with Basic Authentication (`solr`/`SolrRocks`) and configures the Index (`car_index`) with all necessary reference fields:
```bash
drush dynamic-facet-cascade:setup-solr
# Alias: drush dfc-solr
```

---

## Block Placement
1. Navigate to **Block Layout** (`/admin/structure/block`).
2. Click **Place block** next to your preferred region (e.g., *Content* or *Sidebar*).
3. Search for **Dynamic Facet Cascading Pre Filter Block** and place it.
4. Set visibility options (e.g. restrict to the front page `<front>`) and save.

---

## Technical Overview
- **AJAX Dependent Loading**: The block renders the Level 1 dropdown. Once selected, an AJAX request retrieves child/dependent options for Level 2, and then Level 3, updating only the `cascade_container` wrapper.
- **Caching**: Caching is disabled (`getCacheMaxAge() = 0`) on the block plugin to prevent state conflicts when AJAX operations alter form options dynamically.
- **Form Submission & Redirection**: Upon submission, the form parses selected values, resolves them according to the *Facet Value Type* setting, constructs the query parameters according to the *Facet URL Key* setting, and redirects the user to the configured *Search View Path*.
