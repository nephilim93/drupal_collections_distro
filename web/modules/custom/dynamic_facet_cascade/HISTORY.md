# Project History: Dynamic Facet Cascading Pre Filter

> [!NOTE]
> **Last Active Session ID:** `faa475ab-5dfb-4ab8-b856-0ccf7c121dd5` (June 3, 2026)

This file documents the major milestones, architectural refactors, and feature additions of the `dynamic_facet_cascade` custom Drupal module.

---

## [2026-06-03] Milestone 3: Taxonomy Consolidation & Level 0 Cascade

### Accomplishments
1. **Dominant Vocabulary Level 0 Cascade**:
   * Refactored the frontend search form block layout so that the tab's dominant vocabulary (e.g., By Year or By Era) is rendered at the very top (Level 0).
   * Implemented conditional locking: the Make dropdown (Level 1) is disabled by default and unlocks only when a selection is made in the Level 0 dropdown. Subsequent levels (Model -> Version) unlock in sequence.
   * Added clean cascading reset: when a parent dropdown is cleared, all child dropdowns below it are automatically cleared and disabled.

2. **Taxonomy Consolidation & Cleanup**:
   * Identified and merged **71 split model terms** in the taxonomy JSON files (such as `CT6-V` merged into `CT6`, `Civic Type R` merged into `Civic`, and `Golf R` merged into `Golf`).
   * Moved the model suffixes (e.g., `V`, `Type R`, `GT`) into the version vocabulary under their consolidated base models.
   * Updated the Drush import commands to clear the active taxonomy vocabularies before rebuilding from JSON to ensure full alignment with the cleaned files.
   * Re-imported all terms and re-classified existing content nodes, followed by rebuilding and re-indexing the Search API Solr environment.

---

## [2026-06-03] Milestone 2: Config Entity Preset Architecture

### Accomplishments
1. **Modular Preset System**:
   * Replaced the global settings configuration with a custom Config Entity type (`dynamic_facet_cascade_preset`).
   * Enabled full CRUD support (Add, Edit, Delete, List) under `/admin/config/search/dynamic-facet-cascade` using standard Drupal 10 entity forms and list builders.
2. **Block Instance Support**:
   * Modified the Block Plugin configuration to allow placing multiple blocks on the same page, each reading settings from a selected preset.
   * Dynamically built search forms per block based on the block's active preset configuration.
3. **Configuration Data Migration**:
   * Programmatically migrated the legacy global settings into a default `cars_search` preset and updated the active block configuration to point to it.

---

## [2026-06-03] Milestone 1: Multi-tab Search & Solr Integration

### Accomplishments
1. **Multi-tab Architecture**:
   * Designed the dynamic multi-tab structure with customizable labels (e.g., By Year, By Era).
   * Integrated AJAX state rebuilding per tab to ensure separate form states and option loading.
2. **Search API & Solr Server Integration**:
   * Created Drush commands to automatically spin up a Solr server (`solr_server`) using Solr Cloud, build the search index (`car_index`), map all reference fields, and trigger content re-indexing.
