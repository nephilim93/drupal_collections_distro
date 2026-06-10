<?php

namespace Drupal\dynamic_facet_cascade\Plugin\Block;

use Drupal\Core\Block\BlockBase;
use Drupal\Core\Cache\Cache;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormBuilderInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Provides a block for a specific Dynamic Facet Cascade preset.
 *
 * One block derivative is created per preset (see
 * DynamicFacetCascadeBlockDeriver), so each preset appears as a distinct,
 * labelled entry in the Block Layout UI.
 *
 * @Block(
 *   id = "dynamic_facet_cascade_block",
 *   admin_label = @Translation("Dynamic Facet Cascade"),
 *   category = @Translation("Search"),
 *   deriver = "Drupal\dynamic_facet_cascade\Plugin\Deriver\DynamicFacetCascadeBlockDeriver"
 * )
 */
class DynamicFacetCascadeBlock extends BlockBase implements ContainerFactoryPluginInterface {

  /**
   * The form builder.
   *
   * @var \Drupal\Core\Form\FormBuilderInterface
   */
  protected FormBuilderInterface $formBuilder;

  /**
   * The entity type manager.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected EntityTypeManagerInterface $entityTypeManager;

  /**
   * Constructs a DynamicFacetCascadeBlock object.
   *
   * @param array $configuration
   *   The plugin configuration.
   * @param string $plugin_id
   *   The plugin ID for the plugin instance.
   * @param mixed $plugin_definition
   *   The plugin implementation definition.
   * @param \Drupal\Core\Form\FormBuilderInterface $form_builder
   *   The form builder, used to render the cascade form.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entity_type_manager
   *   The entity type manager, used to load the preset for cache metadata.
   */
  public function __construct(array $configuration, $plugin_id, $plugin_definition, FormBuilderInterface $form_builder, EntityTypeManagerInterface $entity_type_manager) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
    $this->formBuilder = $form_builder;
    $this->entityTypeManager = $entity_type_manager;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    return new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get('form_builder'),
      $container->get('entity_type.manager')
    );
  }

  /**
   * {@inheritdoc}
   */
  public function build() {
    // The preset ID is the derivative ID (the part after the colon in the
    // plugin ID).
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
   *
   * The form pre-populates its dropdowns from facet URL query parameters,
   * so the rendered block varies by query string.
   */
  public function getCacheContexts() {
    return Cache::mergeContexts(parent::getCacheContexts(), ['url.query_args']);
  }

  /**
   * {@inheritdoc}
   *
   * Invalidated when the preset config changes or when taxonomy terms are
   * added/removed (term lists feed the dropdown options).
   */
  public function getCacheTags() {
    $tags = Cache::mergeTags(parent::getCacheTags(), ['taxonomy_term_list']);
    $preset_id = $this->getDerivativeId();
    if ($preset_id) {
      $preset = $this->entityTypeManager->getStorage('dynamic_facet_cascade_preset')->load($preset_id);
      if ($preset) {
        $tags = Cache::mergeTags($tags, $preset->getCacheTags());
      }
    }
    return $tags;
  }

}
