<?php

namespace Drupal\dynamic_facet_cascade\Plugin\Block;

use Drupal\Core\Block\BlockBase;
use Drupal\Core\Form\FormBuilderInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Provides a 'Dynamic Facet Cascading Pre Filter' block.
 *
 * @Block(
 *   id = "dynamic_facet_cascade_block",
 *   admin_label = @Translation("Dynamic Facet Cascading Pre Filter Block"),
 *   category = @Translation("Search")
 * )
 */
class DynamicFacetCascadeBlock extends BlockBase implements ContainerFactoryPluginInterface {

  /**
   * The form builder service.
   *
   * @var \Drupal\Core\Form\FormBuilderInterface
   */
  protected $formBuilder;

  /**
   * Constructs a new DynamicFacetCascadeBlock.
   *
   * @param array $configuration
   *   A configuration array containing information about the plugin instance.
   * @param string $plugin_id
   *   The plugin_id for the plugin instance.
   * @param mixed $plugin_definition
   *   The plugin implementation definition.
   * @param \Drupal\Core\Form\FormBuilderInterface $form_builder
   *   The form builder service.
   */
  public function __construct(array $configuration, $plugin_id, $plugin_definition, FormBuilderInterface $form_builder) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
    $this->formBuilder = $form_builder;
  }

  /**
   * {@inheritdoc}
   */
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
  public function blockForm($form, FormStateInterface $form_state) {
    $form = parent::blockForm($form, $form_state);
    $config = $this->getConfiguration();

    // Load all configuration presets.
    $presets = \Drupal::entityTypeManager()->getStorage('dynamic_facet_cascade_preset')->loadMultiple();
    $options = [];
    foreach ($presets as $preset) {
      $options[$preset->id()] = sprintf('%s (%s)', $preset->label(), $preset->get('search_view_path'));
    }

    $form['preset'] = [
      '#type' => 'select',
      '#title' => $this->t('Configuration Preset'),
      '#description' => $this->t('Select the configuration preset to display in this block.'),
      '#options' => $options,
      '#default_value' => $config['preset'] ?? '',
      '#required' => TRUE,
      '#empty_option' => $this->t('- Select -'),
    ];

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function blockSubmit($form, FormStateInterface $form_state) {
    parent::blockSubmit($form, $form_state);
    $this->setConfigurationValue('preset', $form_state->getValue('preset'));
  }

  /**
   * {@inheritdoc}
   */
  public function build() {
    $config = $this->getConfiguration();
    $preset_id = $config['preset'] ?? NULL;
    if (!$preset_id) {
      return [
        '#markup' => $this->t('Please configure this block and select a preset.'),
      ];
    }
    return $this->formBuilder->getForm('\Drupal\dynamic_facet_cascade\Form\DynamicFacetCascadeForm', $preset_id);
  }

  /**
   * {@inheritdoc}
   */
  public function getCacheMaxAge() {
    // Disable caching for this block as options depend on AJAX and dynamic taxonomy states.
    return 0;
  }

}
