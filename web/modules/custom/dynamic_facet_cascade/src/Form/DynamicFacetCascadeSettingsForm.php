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

    // Sync current inputs with form state tabs cache to prevent wiping out inputs during AJAX rebuilds
    $user_input = $form_state->getUserInput();
    if (isset($user_input['tabs_container']['tabs']) && is_array($user_input['tabs_container']['tabs'])) {
      $current_tabs = $form_state->get('tabs') ?: [];
      foreach ($user_input['tabs_container']['tabs'] as $i => $submitted_tab) {
        if (isset($current_tabs[$i])) {
          $current_tabs[$i]['label'] = $submitted_tab['label'] ?? $current_tabs[$i]['label'];
          $current_tabs[$i]['vocabulary'] = $submitted_tab['vocabulary'] ?? $current_tabs[$i]['vocabulary'];
          $current_tabs[$i]['facet_select'] = $submitted_tab['facet_select'] ?? $current_tabs[$i]['facet_select'];
          $current_tabs[$i]['facet_key'] = $submitted_tab['facet_key'] ?? $current_tabs[$i]['facet_key'];
          
          if (isset($submitted_tab['dropdowns']) && is_array($submitted_tab['dropdowns'])) {
            foreach ($submitted_tab['dropdowns'] as $key => $drop_val) {
              $current_tabs[$i]['dropdowns'][$key]['enabled'] = isset($drop_val['enabled']) ? 1 : 0;
              $current_tabs[$i]['dropdowns'][$key]['weight'] = isset($drop_val['weight']) ? (int) $drop_val['weight'] : 0;
            }
          }
        }
      }
      $form_state->set('tabs', $current_tabs);
    }

    // Tabs Configuration Section
    $form['tabs_container'] = [
      '#type' => 'details',
      '#title' => $this->t('Tabs Configurations'),
      '#description' => $this->t('Define search tabs (e.g. By Year, By Era) to display under the cascade block.'),
      '#open' => TRUE,
      '#prefix' => '<div id="dfc-tabs-settings-wrapper">',
      '#suffix' => '</div>',
      '#tree' => TRUE,
    ];

    $num_tabs = $form_state->get('num_tabs');
    if ($num_tabs === NULL) {
      $config_tabs = $config->get('tabs') ?: [];
      $num_tabs = count($config_tabs);
      if ($num_tabs === 0) {
        $num_tabs = 1;
        $config_tabs = [
          [
            'label' => 'By Year',
            'vocabulary' => '',
            'facet_select' => '',
            'facet_key' => '',
            'dropdowns' => [
              'level_1' => ['enabled' => 1, 'weight' => 0],
              'level_2' => ['enabled' => 1, 'weight' => 1],
              'level_3' => ['enabled' => 1, 'weight' => 2],
              'dominant' => ['enabled' => 1, 'weight' => 3],
            ],
          ]
        ];
      }
      $form_state->set('num_tabs', $num_tabs);
      $form_state->set('tabs', $config_tabs);
    }
    $tabs = $form_state->get('tabs') ?: [];

    $form['tabs_container']['tabs'] = [
      '#type' => 'container',
    ];

    for ($i = 0; $i < $num_tabs; $i++) {
      $tab = isset($tabs[$i]) ? $tabs[$i] : [
        'label' => '',
        'vocabulary' => '',
        'facet_select' => '',
        'facet_key' => '',
        'dropdowns' => [
          'level_1' => ['enabled' => 1, 'weight' => 0],
          'level_2' => ['enabled' => 1, 'weight' => 1],
          'level_3' => ['enabled' => 1, 'weight' => 2],
          'dominant' => ['enabled' => 1, 'weight' => 3],
        ],
      ];

      $form['tabs_container']['tabs'][$i] = [
        '#type' => 'details',
        '#title' => $this->t('Tab @num: @label', [
          '@num' => $i + 1,
          '@label' => !empty($tab['label']) ? $tab['label'] : $this->t('New Tab'),
        ]),
        '#open' => TRUE,
      ];

      $form['tabs_container']['tabs'][$i]['label'] = [
        '#type' => 'textfield',
        '#title' => $this->t('Tab Label'),
        '#default_value' => $tab['label'],
        '#required' => TRUE,
        '#description' => $this->t('The label displayed on the frontend tab button (e.g., "By Year").'),
      ];

      $form['tabs_container']['tabs'][$i]['vocabulary'] = [
        '#type' => 'select',
        '#title' => $this->t('Dominant Vocabulary'),
        '#options' => $vocab_options,
        '#default_value' => $tab['vocabulary'],
        '#required' => TRUE,
        '#description' => $this->t('The independent taxonomy vocabulary for this tab (e.g., Year or Era).'),
      ];

      $saved_select = $tab['facet_select'] ?? '';
      $saved_key = $tab['facet_key'] ?? '';

      $default_select = '';
      if ($saved_select !== NULL && $saved_select !== '') {
        $default_select = $saved_select;
      } elseif (!empty($saved_key)) {
        $default_select = isset($facet_options[$saved_key]) ? $saved_key : '_custom';
      }

      $form['tabs_container']['tabs'][$i]['facet_select'] = [
        '#type' => 'select',
        '#title' => $this->t('Dominant Vocabulary Facet'),
        '#options' => [
          '' => $this->t('- Select Facet -'),
        ] + $facet_options + [
          '_custom' => $this->t('- Custom / Manual Key -'),
        ],
        '#default_value' => $default_select,
        '#description' => $this->t('Choose the corresponding Search API Facet. If not listed, ensure it is created at admin/config/search/facets.'),
      ];

      $form['tabs_container']['tabs'][$i]['facet_key'] = [
        '#type' => 'textfield',
        '#title' => $this->t('Custom Facet URL Key'),
        '#description' => $this->t('The URL query parameter format (e.g., year or f[0]=year).'),
        '#default_value' => $saved_key,
        '#states' => [
          'visible' => [
            ':input[name="tabs_container[tabs][' . $i . '][facet_select]"]' => ['value' => '_custom'],
          ],
          'required' => [
            ':input[name="tabs_container[tabs][' . $i . '][facet_select]"]' => ['value' => '_custom'],
          ],
        ],
      ];

      $form['tabs_container']['tabs'][$i]['dropdowns'] = [
        '#type' => 'fieldset',
        '#title' => $this->t('Exposed Dropdowns & Weights'),
        '#description' => $this->t('Configure which dropdowns are visible under this tab and their layout order (lower weights display first).'),
      ];

      $dropdown_types = [
        'level_1' => $this->t('Level 1 Dropdown (e.g., Make)'),
        'level_2' => $this->t('Level 2 Dropdown (e.g., Model)'),
        'level_3' => $this->t('Level 3 Dropdown (e.g., Version)'),
        'dominant' => $this->t("Tab's Dominant Vocabulary"),
      ];

      $weight_options = [];
      for ($w = -10; $w <= 10; $w++) {
        $weight_options[$w] = (string) $w;
      }

      foreach ($dropdown_types as $key => $title) {
        $form['tabs_container']['tabs'][$i]['dropdowns'][$key] = [
          '#type' => 'container',
          '#attributes' => ['class' => ['container-inline']],
        ];

        $form['tabs_container']['tabs'][$i]['dropdowns'][$key]['enabled'] = [
          '#type' => 'checkbox',
          '#title' => $title,
          '#default_value' => isset($tab['dropdowns'][$key]['enabled']) ? $tab['dropdowns'][$key]['enabled'] : 1,
        ];

        $form['tabs_container']['tabs'][$i]['dropdowns'][$key]['weight'] = [
          '#type' => 'select',
          '#title' => $this->t('Weight'),
          '#options' => $weight_options,
          '#default_value' => isset($tab['dropdowns'][$key]['weight']) ? (string) $tab['dropdowns'][$key]['weight'] : '0',
        ];
      }

      if ($num_tabs > 1) {
        $form['tabs_container']['tabs'][$i]['remove_tab'] = [
          '#type' => 'submit',
          '#value' => $this->t('Remove Tab @num', ['@num' => $i + 1]),
          '#name' => 'remove_tab_' . $i,
          '#submit' => ['::removeTabSubmit'],
          '#limit_validation_errors' => [],
          '#ajax' => [
            'callback' => '::tabsAjaxCallback',
            'wrapper' => 'dfc-tabs-settings-wrapper',
          ],
          '#attributes' => ['style' => 'margin-top: 10px; background-color: #fdd; color: #a00;'],
        ];
      }
    }

    $form['tabs_container']['add_tab'] = [
      '#type' => 'submit',
      '#value' => $this->t('Add Tab'),
      '#submit' => ['::addTabSubmit'],
      '#limit_validation_errors' => [],
      '#ajax' => [
        'callback' => '::tabsAjaxCallback',
        'wrapper' => 'dfc-tabs-settings-wrapper',
      ],
      '#attributes' => ['style' => 'margin-top: 15px;'],
    ];

    return parent::buildForm($form, $form_state);
  }

  /**
   * AJAX callback for tabs actions.
   */
  public function tabsAjaxCallback(array &$form, FormStateInterface $form_state) {
    return $form['tabs_container'];
  }

  /**
   * Submit handler for the "Add Tab" button.
   */
  public function addTabSubmit(array &$form, FormStateInterface $form_state) {
    $tabs = $form_state->get('tabs') ?: [];
    $num_tabs = $form_state->get('num_tabs') ?: 1;

    $tabs[] = [
      'label' => '',
      'vocabulary' => '',
      'facet_select' => '',
      'facet_key' => '',
      'dropdowns' => [
        'level_1' => ['enabled' => 1, 'weight' => 0],
        'level_2' => ['enabled' => 1, 'weight' => 1],
        'level_3' => ['enabled' => 1, 'weight' => 2],
        'dominant' => ['enabled' => 1, 'weight' => 3],
      ],
    ];

    $form_state->set('tabs', $tabs);
    $form_state->set('num_tabs', $num_tabs + 1);
    $form_state->setRebuild(TRUE);
  }

  /**
   * Submit handler for the "Remove Tab" button.
   */
  public function removeTabSubmit(array &$form, FormStateInterface $form_state) {
    $triggering_element = $form_state->getTriggeringElement();
    if ($triggering_element && isset($triggering_element['#name'])) {
      if (preg_match('/^remove_tab_(\d+)$/', $triggering_element['#name'], $matches)) {
        $index_to_remove = (int) $matches[1];
        $tabs = $form_state->get('tabs') ?: [];
        $num_tabs = $form_state->get('num_tabs') ?: 1;

        if (isset($tabs[$index_to_remove])) {
          unset($tabs[$index_to_remove]);
          $tabs = array_values($tabs);
          $form_state->set('tabs', $tabs);
          $form_state->set('num_tabs', max(1, $num_tabs - 1));
        }
      }
    }
    $form_state->setRebuild(TRUE);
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
      ->set('level_3_reference_field', $form_state->getValue('level_3_reference_field'));

    // Save dynamic tabs settings
    $tabs_data = [];
    $submitted_tabs = $form_state->getValue(['tabs_container', 'tabs']) ?: [];
    foreach ($submitted_tabs as $i => $tab_val) {
      $dropdowns = [];
      foreach (['level_1', 'level_2', 'level_3', 'dominant'] as $drop_key) {
        $dropdowns[$drop_key] = [
          'enabled' => !empty($tab_val['dropdowns'][$drop_key]['enabled']) ? 1 : 0,
          'weight' => (int) ($tab_val['dropdowns'][$drop_key]['weight'] ?? 0),
        ];
      }

      $tabs_data[] = [
        'label' => $tab_val['label'],
        'vocabulary' => $tab_val['vocabulary'],
        'facet_select' => $tab_val['facet_select'],
        'facet_key' => $tab_val['facet_key'],
        'dropdowns' => $dropdowns,
      ];
    }
    $config->set('tabs', $tabs_data);
    $config->save();

    parent::submitForm($form, $form_state);
  }

}
