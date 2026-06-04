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
 *     "hierarchy_type",
 *     "facet_value_type",
 *     "level_1_vocabulary",
 *     "level_1_label",
 *     "level_1_facet_select",
 *     "level_1_facet_key",
 *     "level_2_vocabulary",
 *     "level_2_label",
 *     "level_2_facet_select",
 *     "level_2_facet_key",
 *     "level_2_reference_field",
 *     "level_3_vocabulary",
 *     "level_3_label",
 *     "level_3_facet_select",
 *     "level_3_facet_key",
 *     "level_3_reference_field",
 *     "tabs",
 *     "cascade_existing_only"
 *   }
 * )
 */
class DynamicFacetCascadePreset extends ConfigEntityBase {

  /**
   * The Preset ID.
   *
   * @var string
   */
  protected $id;

  /**
   * The Preset label.
   *
   * @var string
   */
  protected $label;

  /**
   * The Search View Path.
   *
   * @var string
   */
  public $search_view_path;

  /**
   * The Hierarchy Type.
   *
   * @var string
   */
  public $hierarchy_type;

  /**
   * The Facet Value Type.
   *
   * @var string
   */
  public $facet_value_type;

  /**
   * Cascade on existing content only setting.
   *
   * @var bool
   */
  public $cascade_existing_only;

  /**
   * Level 1 settings.
   */
  public $level_1_vocabulary;
  public $level_1_label;
  public $level_1_facet_select;
  public $level_1_facet_key;

  /**
   * Level 2 settings.
   */
  public $level_2_vocabulary;
  public $level_2_label;
  public $level_2_facet_select;
  public $level_2_facet_key;
  public $level_2_reference_field;

  /**
   * Level 3 settings.
   */
  public $level_3_vocabulary;
  public $level_3_label;
  public $level_3_facet_select;
  public $level_3_facet_key;
  public $level_3_reference_field;

  /**
   * The tabs settings.
   *
   * @var array
   */
  public $tabs;

}
