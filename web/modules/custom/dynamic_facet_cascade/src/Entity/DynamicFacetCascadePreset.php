<?php

namespace Drupal\dynamic_facet_cascade\Entity;

use Drupal\Core\Config\Entity\ConfigEntityBase;

/**
 * Defines the Dynamic Facet Cascade Preset entity.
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

  /** @var string */
  protected $id;

  /** @var string */
  protected $label;

  /** @var string */
  public $search_view_path;

  /** @var string */
  public $facet_value_type;

  /** @var bool */
  public $cascade_existing_only;

  /**
   * Ordered cascade level definitions.
   *
   * Each element: ['facet_id' => 'brand', 'label' => 'Make']
   * The facet_id references a configured Facets entity for the selected view.
   * All other details (field, vocabulary, URL alias) are derived at runtime.
   *
   * @var array
   */
  public $cascade_levels;

  /**
   * Tab variation definitions.
   *
   * @var array
   */
  public $tabs;

  /**
   * Returns the cascade levels configuration.
   *
   * New format: [['index_field' => ..., 'label' => ...], ...]
   *
   * Backward-compat: if a level was saved in the old format (has 'vocabulary'
   * but no 'index_field') it is returned as-is so old presets don't crash on
   * read. They just need to be re-saved via the admin form to upgrade.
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
   */
  public function getTabDominantFacetId(int $tab_idx): ?string {
    $tabs = $this->get('tabs') ?: [];
    // Support both new (dominant_facet_id) and old (dominant_field) keys.
    return $tabs[$tab_idx]['dominant_facet_id'] ?? $tabs[$tab_idx]['dominant_field'] ?? NULL;
  }

}
