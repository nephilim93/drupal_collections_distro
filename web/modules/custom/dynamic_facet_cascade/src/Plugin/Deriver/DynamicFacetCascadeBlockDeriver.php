<?php

namespace Drupal\dynamic_facet_cascade\Plugin\Deriver;

use Drupal\Component\Plugin\Derivative\DeriverBase;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Plugin\Discovery\ContainerDeriverInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Provides one block derivative per Dynamic Facet Cascade preset.
 *
 * Each derivative is keyed by the preset machine name and labeled with the
 * preset's human-readable label, so the Block Layout UI shows entries like
 * "Dynamic Facet Cascade: Cars Search" instead of a single generic block.
 */
class DynamicFacetCascadeBlockDeriver extends DeriverBase implements ContainerDeriverInterface {

  /**
   * The entity type manager.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected EntityTypeManagerInterface $entityTypeManager;

  /**
   * Constructs a DynamicFacetCascadeBlockDeriver object.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entity_type_manager
   *   The entity type manager, used to load the preset config entities.
   */
  public function __construct(EntityTypeManagerInterface $entity_type_manager) {
    $this->entityTypeManager = $entity_type_manager;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, $base_plugin_id) {
    return new static(
      $container->get('entity_type.manager')
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getDerivativeDefinitions($base_plugin_definition) {
    $this->derivatives = [];
    $presets = $this->entityTypeManager->getStorage('dynamic_facet_cascade_preset')->loadMultiple();
    foreach ($presets as $preset) {
      $this->derivatives[$preset->id()] = $base_plugin_definition;
      $this->derivatives[$preset->id()]['admin_label'] = $preset->label();
    }
    return $this->derivatives;
  }

}
