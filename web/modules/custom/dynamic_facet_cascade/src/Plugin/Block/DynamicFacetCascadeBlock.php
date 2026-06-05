<?php

namespace Drupal\dynamic_facet_cascade\Plugin\Block;

use Drupal\Core\Block\BlockBase;
use Drupal\Core\Form\FormBuilderInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Provides a block for a specific Dynamic Facet Cascade preset.
 *
 * One block derivative is created per preset (see DynamicFacetCascadeBlockDeriver),
 * so each preset appears as a distinct, labelled entry in the Block Layout UI.
 *
 * @Block(
 *   id = "dynamic_facet_cascade_block",
 *   admin_label = @Translation("Dynamic Facet Cascade"),
 *   category = @Translation("Search"),
 *   deriver = "Drupal\dynamic_facet_cascade\Plugin\Deriver\DynamicFacetCascadeBlockDeriver"
 * )
 */
class DynamicFacetCascadeBlock extends BlockBase implements ContainerFactoryPluginInterface {

  protected FormBuilderInterface $formBuilder;

  public function __construct(array $configuration, $plugin_id, $plugin_definition, FormBuilderInterface $form_builder) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
    $this->formBuilder = $form_builder;
  }

  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    return new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get('form_builder')
    );
  }

  /**
   * {@inheritdoc}
   */
  public function build() {
    // The preset ID is the derivative ID (the part after the colon in the plugin ID).
    $preset_id = $this->getDerivativeId();
    if (!$preset_id) {
      return ['#markup' => $this->t('No preset configured for this block.')];
    }
    return $this->formBuilder->getForm(
      '\Drupal\dynamic_facet_cascade\Form\DynamicFacetCascadeForm',
      $preset_id
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getCacheMaxAge() {
    return 0;
  }

}
