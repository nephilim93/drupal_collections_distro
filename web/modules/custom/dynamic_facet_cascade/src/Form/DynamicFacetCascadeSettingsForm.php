<?php

namespace Drupal\dynamic_facet_cascade\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\taxonomy\Entity\Vocabulary;

/**
 * Configure settings for Dynamic Facet Cascading Pre Filter.
 */
class DynamicFacetCascadeSettingsForm extends ConfigFormBase {

  /**
   * {@inheritdoc}
   */
  public function getFormId() {
    return 'dynamic_facet_cascade_settings_form';
  }

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames() {
    return ['dynamic_facet_cascade.settings'];
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state) {
    $config = $this->config('dynamic_facet_cascade.settings');

    // Get all taxonomy vocabularies.
    $vocabularies = Vocabulary::loadMultiple();
    $vocab_options = ['' => $this->t('- None -')];
    foreach ($vocabularies as $vocab) {
      $vocab_options[$vocab->id()] = $vocab->label();
    }

    // Get all configured search facets.
    $facet_options = [];
    if (\Drupal::entityTypeManager()->hasDefinition('facets_facet')) {
      $facets = \Drupal::entityTypeManager()->getStorage('facets_facet')->loadMultiple();
      foreach ($facets as $facet) {
        $facet_options[$facet->id()] = sprintf('%s (%s)', $facet->label(), $facet->getUrlAlias() ?: $facet->id());
      }
    }

    $form['general'] = [
      '#type' => 'details',
      '#title' => $this->t('General Settings'),
      '#open' => TRUE,
    ];

    $form['general']['search_view_path'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Search View Path'),
      '#description' => $this->t('The path to the Solr index Search View (e.g., /search-results or /cars).'),
      '#default_value' => $config->get('search_view_path'),
      '#required' => TRUE,
    ];

    $form['general']['hierarchy_type'] = [
      '#type' => 'select',
      '#title' => $this->t('Hierarchy Type'),
      '#description' => $this->t('Choose how the dependent dropdowns are structured in taxonomy.'),
      '#options' => [
        'hierarchical' => $this->t('Single Hierarchical Vocabulary (Parent -> Child -> Grandchild)'),
        'entity_reference' => $this->t('Separate Vocabularies linked by Entity Reference fields'),
      ],
      '#default_value' => $config->get('hierarchy_type') ?: 'hierarchical',
      '#required' => TRUE,
    ];

    $form['general']['facet_value_type'] = [
      '#type' => 'select',
      '#title' => $this->t('Facet Value Type'),
      '#description' => $this->t('Select whether to send the taxonomy term ID, its raw Name, or a cleaned URL Slug to the facet query parameter.'),
      '#options' => [
        'tid' => $this->t('Term ID (e.g. 123)'),
        'name' => $this->t('Term Name (e.g. Toyota)'),
        'slug' => $this->t('Clean URL Slug (e.g. toyota)'),
      ],
      '#default_value' => $config->get('facet_value_type') ?: 'tid',
      '#required' => TRUE,
    ];

    // Helper to generate facet select/key elements.
    $add_facet_fields = function (&$group, $level_name, $level_id) use ($config, $facet_options) {
      $saved_select = $config->get($level_id . '_facet_select');
      $saved_key = $config->get($level_id . '_facet_key');

      // Detect if there's an existing custom key but no select saved yet (backward compat).
      $default_select = '';
      if ($saved_select !== NULL) {
        $default_select = $saved_select;
      } elseif (!empty($saved_key)) {
        $default_select = isset($facet_options[$saved_key]) ? $saved_key : '_custom';
      }

      $group[$level_id . '_facet_select'] = [
        '#type' => 'select',
        '#title' => $this->t('Facet for @level', ['@level' => $level_name]),
        '#options' => [
          '' => $this->t('- Select Facet -'),
        ] + $facet_options + [
          '_custom' => $this->t('- Custom / Manual Key -'),
        ],
        '#default_value' => $default_select,
        '#description' => $this->t('Choose the corresponding Search API Facet. If not listed, ensure it is created at admin/config/search/facets.'),
      ];

      $group[$level_id . '_facet_key'] = [
        '#type' => 'textfield',
        '#title' => $this->t('Custom Facet URL Key'),
        '#description' => $this->t('The URL query parameter format (e.g., brand or f[0]=brand).'),
        '#default_value' => $saved_key,
        '#states' => [
          'visible' => [
            ':input[name="' . $level_id . '_facet_select"]' => ['value' => '_custom'],
          ],
          'required' => [
            ':input[name="' . $level_id . '_facet_select"]' => ['value' => '_custom'],
          ],
        ],
      ];
    };

    // Level 1 Config
    $form['level_1'] = [
      '#type' => 'details',
      '#title' => $this->t('Level 1 Settings (e.g., Brand/Make)'),
      '#open' => TRUE,
    ];
    $form['level_1']['level_1_vocabulary'] = [
      '#type' => 'select',
      '#title' => $this->t('Vocabulary'),
      '#options' => $vocab_options,
      '#default_value' => $config->get('level_1_vocabulary'),
      '#required' => TRUE,
    ];
    $form['level_1']['level_1_label'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Form Label'),
      '#default_value' => $config->get('level_1_label') ?: $this->t('Make'),
      '#required' => TRUE,
    ];
    $add_facet_fields($form['level_1'], $this->t('Level 1'), 'level_1');

    // Level 2 Config
    $form['level_2'] = [
      '#type' => 'details',
      '#title' => $this->t('Level 2 Settings (e.g., Model)'),
      '#open' => TRUE,
    ];
    $form['level_2']['level_2_vocabulary'] = [
      '#type' => 'select',
      '#title' => $this->t('Vocabulary'),
      '#options' => $vocab_options,
      '#default_value' => $config->get('level_2_vocabulary'),
      '#required' => TRUE,
    ];
    $form['level_2']['level_2_label'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Form Label'),
      '#default_value' => $config->get('level_2_label') ?: $this->t('Model'),
      '#required' => TRUE,
    ];
    $add_facet_fields($form['level_2'], $this->t('Level 2'), 'level_2');
    $form['level_2']['level_2_reference_field'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Entity Reference Field'),
      '#description' => $this->t('The machine name of the field on Level 2 terms that references the Level 1 term (e.g., field_make). Only used for Separate Vocabularies.'),
      '#default_value' => $config->get('level_2_reference_field'),
      '#states' => [
        'visible' => [
          ':input[name="hierarchy_type"]' => ['value' => 'entity_reference'],
        ],
        'required' => [
          ':input[name="hierarchy_type"]' => ['value' => 'entity_reference'],
        ],
      ],
    ];

    // Level 3 Config
    $form['level_3'] = [
      '#type' => 'details',
      '#title' => $this->t('Level 3 Settings (e.g., Version)'),
      '#open' => TRUE,
    ];
    $form['level_3']['level_3_vocabulary'] = [
      '#type' => 'select',
      '#title' => $this->t('Vocabulary'),
      '#options' => $vocab_options,
      '#default_value' => $config->get('level_3_vocabulary'),
    ];
    $form['level_3']['level_3_label'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Form Label'),
      '#default_value' => $config->get('level_3_label') ?: $this->t('Version'),
    ];
    $add_facet_fields($form['level_3'], $this->t('Level 3'), 'level_3');
    $form['level_3']['level_3_reference_field'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Entity Reference Field'),
      '#description' => $this->t('The machine name of the field on Level 3 terms that references the Level 2 term (e.g., field_model). Only used for Separate Vocabularies.'),
      '#default_value' => $config->get('level_3_reference_field'),
      '#states' => [
        'visible' => [
          ':input[name="hierarchy_type"]' => ['value' => 'entity_reference'],
        ],
      ],
    ];

    // Level 4 Config (Independent, e.g. Year)
    $form['level_4'] = [
      '#type' => 'details',
      '#title' => $this->t('Level 4 Settings (Independent, e.g., Year)'),
      '#open' => TRUE,
    ];
    $form['level_4']['level_4_vocabulary'] = [
      '#type' => 'select',
      '#title' => $this->t('Vocabulary'),
      '#options' => $vocab_options,
      '#default_value' => $config->get('level_4_vocabulary'),
    ];
    $form['level_4']['level_4_label'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Form Label'),
      '#default_value' => $config->get('level_4_label') ?: $this->t('Year'),
    ];
    $add_facet_fields($form['level_4'], $this->t('Level 4'), 'level_4');

    // Era Settings
    $form['era'] = [
      '#type' => 'details',
      '#title' => $this->t('Era Settings (Optional, for Year / Era Tabs)'),
      '#open' => TRUE,
    ];
    $form['era']['era_vocabulary'] = [
      '#type' => 'select',
      '#title' => $this->t('Era Vocabulary'),
      '#options' => $vocab_options,
      '#default_value' => $config->get('era_vocabulary'),
    ];
    $form['era']['era_label'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Form Label'),
      '#default_value' => $config->get('era_label') ?: $this->t('Era'),
    ];
    $add_facet_fields($form['era'], $this->t('Era'), 'era');

    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    $config = $this->config('dynamic_facet_cascade.settings');

    $config
      ->set('search_view_path', $form_state->getValue('search_view_path'))
      ->set('hierarchy_type', $form_state->getValue('hierarchy_type'))
      ->set('facet_value_type', $form_state->getValue('facet_value_type'))
      
      ->set('level_1_vocabulary', $form_state->getValue('level_1_vocabulary'))
      ->set('level_1_label', $form_state->getValue('level_1_label'))
      ->set('level_1_facet_select', $form_state->getValue('level_1_facet_select'))
      ->set('level_1_facet_key', $form_state->getValue('level_1_facet_key'))

      ->set('level_2_vocabulary', $form_state->getValue('level_2_vocabulary'))
      ->set('level_2_label', $form_state->getValue('level_2_label'))
      ->set('level_2_facet_select', $form_state->getValue('level_2_facet_select'))
      ->set('level_2_facet_key', $form_state->getValue('level_2_facet_key'))
      ->set('level_2_reference_field', $form_state->getValue('level_2_reference_field'))

      ->set('level_3_vocabulary', $form_state->getValue('level_3_vocabulary'))
      ->set('level_3_label', $form_state->getValue('level_3_label'))
      ->set('level_3_facet_select', $form_state->getValue('level_3_facet_select'))
      ->set('level_3_facet_key', $form_state->getValue('level_3_facet_key'))
      ->set('level_3_reference_field', $form_state->getValue('level_3_reference_field'))

      ->set('level_4_vocabulary', $form_state->getValue('level_4_vocabulary'))
      ->set('level_4_label', $form_state->getValue('level_4_label'))
      ->set('level_4_facet_select', $form_state->getValue('level_4_facet_select'))
      ->set('level_4_facet_key', $form_state->getValue('level_4_facet_key'))

      ->set('era_vocabulary', $form_state->getValue('era_vocabulary'))
      ->set('era_label', $form_state->getValue('era_label'))
      ->set('era_facet_select', $form_state->getValue('era_facet_select'))
      ->set('era_facet_key', $form_state->getValue('era_facet_key'))
      ->save();

    parent::submitForm($form, $form_state);
  }

}
