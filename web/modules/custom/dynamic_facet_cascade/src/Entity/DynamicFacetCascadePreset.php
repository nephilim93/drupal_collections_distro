<?php

namespace Drupal\dynamic_facet_cascade\Entity;

use Drupal\Core\Config\Entity\ConfigEntityBase;

/**
 * Defines the Dynamic Facet Cascade Preset config entity.
 *
 * One preset = one block variant in the Block Layout UI. A preset describes:
 *  - Which Search API view to redirect to on submit.
 *  - The ordered cascade chain (Brand → Model → Version), each pointing to a
 *    configured Facets entity. All runtime details (vocabulary, reference
 *    field, URL alias) are derived from the Facets entity — not stored here.
 *  - One or more named tabs, each with an independent "dominant" dimension
 *    (e.g. Year, Era) and per-tab dropdown visibility/weight settings.
 *
 * Config is exported under the "dynamic_facet_cascade.preset.*" key and can be
 * deployed via config:import / Features like any Drupal config entity.
 *
 * @ConfigEntityType(
 *   id = "dynamic_facet_cascade_preset",
 *   label = @Translation("Dynamic Facet Cascade Preset"),
 *   handlers = {
 *     "list_builder" = "Drupal\dynamic_facet_cascade\DynamicFacetCascadePresetListBuilder",
 *     "form" = {
 *       "add" = "Drupal\dynamic_facet_cascade\Form\DynamicFacetCascadePresetForm",
 *       "edit" = "Drupal\dynamic_facet_cascade\Form\DynamicFacetCascadePresetForm",
 *       "delete" = "Drupal\dynamic_facet_cascade\Form\DynamicFacetCascadePresetDeleteForm"
 *     }
 *   },
 *   config_prefix = "preset",
 *   admin_permission = "administer site configuration",
 *   entity_keys = {
 *     "id" = "id",
 *     "label" = "label"
 *   },
 *   links = {
 *     "canonical" = "/admin/config/search/dynamic-facet-cascade/{dynamic_facet_cascade_preset}",
 *     "add-form" = "/admin/config/search/dynamic-facet-cascade/add",
 *     "edit-form" = "/admin/config/search/dynamic-facet-cascade/{dynamic_facet_cascade_preset}/edit",
 *     "delete-form" = "/admin/config/search/dynamic-facet-cascade/{dynamic_facet_cascade_preset}/delete",
 *     "collection" = "/admin/config/search/dynamic-facet-cascade"
 *   },
 *   config_export = {
 *     "id",
 *     "label",
 *     "search_view_path",
 *     "facet_value_type",
 *     "cascade_existing_only",
 *     "cascade_levels",
 *     "tabs"
 *   }
 * )
 */
class DynamicFacetCascadePreset extends ConfigEntityBase {

  /**
   * Machine name, also used as the block derivative ID.
   *
   * @var string
   */
  protected $id;

  /**
   * Human-readable label shown in the Block Layout UI.
   *
   * @var string
   */
  protected $label;

  /**
   * Path of the Search API view page to redirect to on submit.
   *
   * E.g. "/search" or "/vehicles/search".
   *
   * @var string
   */
  public $search_view_path;

  /**
   * How selected term IDs are encoded in the redirect URL.
   *
   * One of: 'tid' (numeric TID), 'name' (raw label), 'slug' (CSS-clean slug).
   *
   * @var string
   */
  public $facet_value_type;

  /**
   * Whether dropdown options are limited to terms with indexed content.
   *
   * When TRUE, options are filtered against the Search API index
   * (content-based cascade mode). When FALSE (default), all taxonomy terms
   * are shown regardless of content (taxonomy-based cascade mode — faster,
   * curated catalogs).
   *
   * @var bool
   */
  public $cascade_existing_only;

  /**
   * Ordered list of cascade level definitions.
   *
   * Current format (stored since Facets-entity refactor):
   *   [['facet_id' => 'car_brand', 'label' => 'Make'], ...]
   *
   * Legacy format (saved before the refactor — transparently supported):
   *   [['vocabulary' => 'car_brands', 'reference_field' => 'field_brand',
   *     'index_field' => 'field_brand', 'facet_key' => 'f[0]=brand',
   *     'label' => 'Make'], ...]
   *
   * All runtime details (vocabulary, reference_field, url_alias) are derived
   * from the Facets entity at request time — not stored here. Re-saving via
   * the admin form upgrades a legacy preset to the current format.
   *
   * @var array
   */
  public $cascade_levels;

  /**
   * Tab variation definitions.
   *
   * Each element:
   * [
   *   'label'                => 'By Year',
   *   'dominant_facet_id'    => 'car_year',       // Facets entity ID
   *   'dominant_locked_term' => '',                // TID or '' for open
   *   'dominant_hidden'      => FALSE,             // silent injection flag
   *   'dropdowns' => [
   *     'dominant'  => ['enabled' => 1, 'weight' => 2],
   *     'level_1'   => ['enabled' => 1, 'weight' => 0],
   *     'level_2'   => ['enabled' => 1, 'weight' => 1],
   *   ],
   * ]
   *
   * @var array
   */
  public $tabs;

  /**
   * Returns the cascade levels configuration array.
   *
   * Handles the transition between old and new config formats:
   * - Current format: ['facet_id', 'label']
   * - Old format: ['vocabulary', 'reference_field', 'index_field', ...]
   *
   * Old-format presets are returned as-is (they still work at runtime via the
   * backward-compat paths in DynamicFacetCascadeForm::resolveLevelConfig()).
   * They only need a re-save to be upgraded to the new format.
   *
   * @return array
   *   The stored cascade_levels array, or [] if not set.
   */
  public function getLevels(): array {
    $stored = $this->get('cascade_levels');
    if (is_array($stored) && !empty($stored)) {
      return $stored;
    }
    return [];
  }

  /**
   * Returns the dominant Facets entity ID for a given tab index.
   *
   * Supports both the current key ('dominant_facet_id') and the legacy key
   * ('dominant_field') written by earlier versions of the module.
   *
   * @param int $tab_idx
   *   Zero-based tab index.
   *
   * @return string|null
   *   Facets entity machine name, or NULL if not set.
   */
  public function getTabDominantFacetId(int $tab_idx): ?string {
    $tabs = $this->get('tabs') ?: [];
    return $tabs[$tab_idx]['dominant_facet_id'] ?? $tabs[$tab_idx]['dominant_field'] ?? NULL;
  }

}
