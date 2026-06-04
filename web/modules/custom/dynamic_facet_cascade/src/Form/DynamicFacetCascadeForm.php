<?php

namespace Drupal\dynamic_facet_cascade\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\taxonomy\Entity\Term;
use Drupal\Component\Utility\Html;
use Drupal\Core\Url;

/**
 * Provides a dynamic cascading search form.
 */
class DynamicFacetCascadeForm extends FormBase {

  /**
   * {@inheritdoc}
   */
  public function getFormId() {
    return 'dynamic_facet_cascade_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, $preset_id = NULL) {
    if ($preset_id) {
      $form_state->set('preset_id', $preset_id);
    }
    else {
      $preset_id = $form_state->get('preset_id');
    }

    $preset = NULL;
    if ($preset_id) {
      $preset = \Drupal::entityTypeManager()->getStorage('dynamic_facet_cascade_preset')->load($preset_id);
    }

    if (!$preset) {
      $form['empty_message'] = [
        '#markup' => $this->t('Please configure search tabs and presets under admin/config/search/dynamic-facet-cascade.'),
      ];
      return $form;
    }

    $tabs = $preset->get('tabs') ?: [];

    if (empty($tabs)) {
      $form['empty_message'] = [
        '#markup' => $this->t('Please configure search tabs for the selected preset.'),
      ];
      return $form;
    }

    $active_tab_val = $form_state->getValue('active_tab') ?: 'tab_0';
    $has_multiple_tabs = count($tabs) > 1;

    if ($has_multiple_tabs) {
      $form['tabs_wrapper'] = [
        '#type' => 'container',
        '#attributes' => [
          'class' => ['dfc-tabs-wrapper'],
        ],
      ];

      $form['tabs_wrapper']['active_tab'] = [
        '#type' => 'hidden',
        '#default_value' => $active_tab_val,
        '#attributes' => [
          'class' => ['dfc-active-tab-input'],
        ],
      ];

      // Tab navigation
      $form['tabs_wrapper']['nav'] = [
        '#type' => 'html_tag',
        '#tag' => 'div',
        '#attributes' => [
          'class' => ['dfc-tabs-nav'],
          'role' => 'tablist',
        ],
      ];

      foreach ($tabs as $tab_idx => $tab) {
        $tab_id = 'tab_' . $tab_idx;
        $is_active = ($tab_id === $active_tab_val);

        $form['tabs_wrapper']['nav'][$tab_id] = [
          '#type' => 'html_tag',
          '#tag' => 'button',
          '#value' => $tab['label'],
          '#attributes' => [
            'class' => $is_active ? ['dfc-tab', 'active'] : ['dfc-tab'],
            'data-tab-target' => $tab_id,
            'role' => 'tab',
            'aria-selected' => $is_active ? 'true' : 'false',
            'type' => 'button',
          ],
        ];
      }

      // Tab Panes container
      $form['tabs_wrapper']['panes'] = [
        '#type' => 'container',
        '#attributes' => [
          'class' => ['dfc-tab-panes'],
        ],
      ];
    }

    foreach ($tabs as $tab_idx => $tab) {
      $tab_id = 'tab_' . $tab_idx;
      $is_active = ($tab_id === $active_tab_val);

      $pane_element = [
        '#type' => 'container',
        '#attributes' => [
          'class' => $is_active ? ['dfc-tab-pane', 'active'] : ['dfc-tab-pane'],
          'data-tab-pane' => $tab_id,
        ],
      ];

      $pane_element['dropdowns_wrapper'] = [
        '#type' => 'container',
        '#attributes' => [
          'id' => "dfc-tab-{$tab_idx}-dropdowns-wrapper",
        ],
      ];

      $dominant_val = $form_state->getValue("tab_{$tab_idx}_dominant");
      $level_1_val = $form_state->getValue("tab_{$tab_idx}_level_1");
      $level_2_val = $form_state->getValue("tab_{$tab_idx}_level_2");
      $level_3_val = $form_state->getValue("tab_{$tab_idx}_level_3");

      // Cascading dependency reset logic
      if (empty($dominant_val) && !empty($tab['dropdowns']['dominant']['enabled']) && !empty($tab['vocabulary'])) {
        $form_state->setValue("tab_{$tab_idx}_level_1", '');
        $form_state->setValue("tab_{$tab_idx}_level_2", '');
        $form_state->setValue("tab_{$tab_idx}_level_3", '');
        $level_1_val = '';
        $level_2_val = '';
        $level_3_val = '';
      }
      if (empty($level_1_val)) {
        $form_state->setValue("tab_{$tab_idx}_level_2", '');
        $form_state->setValue("tab_{$tab_idx}_level_3", '');
        $level_2_val = '';
        $level_3_val = '';
      }
      if (empty($level_2_val)) {
        $form_state->setValue("tab_{$tab_idx}_level_3", '');
        $level_3_val = '';
      }

      // 1. Dominant (Level 0) - Render first at the top
      if (!empty($tab['dropdowns']['dominant']['enabled']) && !empty($tab['vocabulary'])) {
        $pane_element['dropdowns_wrapper']["tab_{$tab_idx}_dominant"] = [
          '#type' => 'select',
          '#title' => $tab['label'],
          '#options' => ['' => $this->t('- Select -')] + $this->getOptionsForLevel($preset, 'dominant', $form_state, $tab_idx, NULL, $tab['vocabulary']),
          '#default_value' => $dominant_val ?: '',
          '#ajax' => [
            'callback' => '::updateDropdownsCallback',
            'wrapper' => "dfc-tab-{$tab_idx}-dropdowns-wrapper",
            'event' => 'change',
          ],
        ];
      }

      // 2. Level 1
      if (!empty($tab['dropdowns']['level_1']['enabled'])) {
        $level_1_options = $this->getOptionsForLevel($preset, 1, $form_state, $tab_idx);
        $level_1_enabled = empty($tab['dropdowns']['dominant']['enabled']) || empty($tab['vocabulary']) || !empty($dominant_val);
        $pane_element['dropdowns_wrapper']["tab_{$tab_idx}_level_1"] = [
          '#type' => 'select',
          '#title' => $preset->get('level_1_label') ?: $this->t('Make'),
          '#options' => ['' => $this->t('- Select -')] + $level_1_options,
          '#default_value' => $level_1_val ?: '',
          '#disabled' => !$level_1_enabled,
          '#ajax' => [
            'callback' => '::updateDropdownsCallback',
            'wrapper' => "dfc-tab-{$tab_idx}-dropdowns-wrapper",
            'event' => 'change',
          ],
        ];
      }

      // 3. Level 2
      if (!empty($tab['dropdowns']['level_2']['enabled'])) {
        $level_2_options = [];
        $level_2_enabled = FALSE;
        $level_1_enabled = empty($tab['dropdowns']['dominant']['enabled']) || empty($tab['vocabulary']) || !empty($dominant_val);
        if ($level_1_enabled && !empty($level_1_val)) {
          $level_2_options = $this->getOptionsForLevel($preset, 2, $form_state, $tab_idx, $level_1_val);
          $level_2_enabled = TRUE;
        }
        $pane_element['dropdowns_wrapper']["tab_{$tab_idx}_level_2"] = [
          '#type' => 'select',
          '#title' => $preset->get('level_2_label') ?: $this->t('Model'),
          '#options' => ['' => $this->t('- Select -')] + $level_2_options,
          '#default_value' => $level_2_val ?: '',
          '#disabled' => !$level_2_enabled,
          '#ajax' => [
            'callback' => '::updateDropdownsCallback',
            'wrapper' => "dfc-tab-{$tab_idx}-dropdowns-wrapper",
            'event' => 'change',
          ],
        ];
      }

      // 4. Level 3
      $level_3_vid = $preset->get('level_3_vocabulary');
      if (!empty($tab['dropdowns']['level_3']['enabled']) && !empty($level_3_vid)) {
        $level_3_options = [];
        $level_3_enabled = FALSE;
        $level_1_enabled = empty($tab['dropdowns']['dominant']['enabled']) || empty($tab['vocabulary']) || !empty($dominant_val);
        $level_2_enabled = $level_1_enabled && !empty($level_1_val);
        if ($level_2_enabled && !empty($level_2_val)) {
          $level_3_options = $this->getOptionsForLevel($preset, 3, $form_state, $tab_idx, $level_2_val);
          $level_3_enabled = TRUE;
        }
        $pane_element['dropdowns_wrapper']["tab_{$tab_idx}_level_3"] = [
          '#type' => 'select',
          '#title' => $preset->get('level_3_label') ?: $this->t('Version'),
          '#options' => ['' => $this->t('- Select -')] + $level_3_options,
          '#default_value' => $level_3_val ?: '',
          '#disabled' => !$level_3_enabled,
        ];
      }

      if ($has_multiple_tabs) {
        $form['tabs_wrapper']['panes'][$tab_id . '_pane'] = $pane_element;
      } else {
        $form[$tab_id . '_pane'] = $pane_element;
      }
    }

    if ($has_multiple_tabs) {
      $form['#attached']['library'][] = 'dynamic_facet_cascade/tabs';
    }

    $form['actions'] = [
      '#type' => 'actions',
    ];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Search'),
    ];

    return $form;
  }

  /**
   * AJAX callback to update dependent dropdowns.
   */
  public function updateDropdownsCallback(array &$form, FormStateInterface $form_state) {
    $triggering_element = $form_state->getTriggeringElement();
    if ($triggering_element && isset($triggering_element['#name'])) {
      if (preg_match('/^tab_(\d+)_/', $triggering_element['#name'], $matches)) {
        $tab_idx = $matches[1];
        if (isset($form['tabs_wrapper']['panes']['tab_' . $tab_idx . '_pane']['dropdowns_wrapper'])) {
          return $form['tabs_wrapper']['panes']['tab_' . $tab_idx . '_pane']['dropdowns_wrapper'];
        }
        if (isset($form['tab_' . $tab_idx . '_pane']['dropdowns_wrapper'])) {
          return $form['tab_' . $tab_idx . '_pane']['dropdowns_wrapper'];
        }
      }
    }
    return $form;
  }

  /**
   * Helper to load options for a level.
   */
  protected function getOptionsForLevel($preset, $level, FormStateInterface $form_state, $tab_idx, $parent_id = NULL, $vocab_id = NULL) {
    if ($level === 'dominant') {
      $vid = $vocab_id;
    } else {
      $vid = $preset->get('level_' . $level . '_vocabulary');
    }

    if (empty($vid)) {
      return [];
    }

    // 1. Get baseline options.
    $baseline_options = [];
    $hierarchy_type = $preset->get('hierarchy_type') ?: 'hierarchical';

    if ($hierarchy_type === 'hierarchical' && $level !== 'dominant') {
      $hierarchical_vid = $preset->get('level_1_vocabulary');
      if (!empty($hierarchical_vid)) {
        $terms = \Drupal::entityTypeManager()->getStorage('taxonomy_term')->loadTree($hierarchical_vid, $parent_id ?: 0, 1);
        foreach ($terms as $term) {
          $baseline_options[$term->tid] = $term->name;
        }
      }
    }
    else {
      if ($level === 1 || $level === 'dominant' || empty($parent_id)) {
        $terms = \Drupal::entityTypeManager()->getStorage('taxonomy_term')->loadTree($vid, 0, 1);
        foreach ($terms as $term) {
          $baseline_options[$term->tid] = $term->name;
        }
      }
      else {
        $reference_field = $preset->get('level_' . $level . '_reference_field');
        if (!empty($reference_field)) {
          $term_storage = \Drupal::entityTypeManager()->getStorage('taxonomy_term');
          $query = $term_storage->getQuery();
          $query->accessCheck(FALSE);
          $query->condition('vid', $vid);
          $query->condition($reference_field, $parent_id);
          $tids = $query->execute();
          if (!empty($tids)) {
            $terms = $term_storage->loadMultiple($tids);
            foreach ($terms as $term) {
              $baseline_options[$term->id()] = $term->label();
            }
            asort($baseline_options);
          }
        }
      }
    }

    // 2. Filter options by Search API if cascade_existing_only is enabled.
    if ($preset->get('cascade_existing_only') && !empty($baseline_options)) {
      $tabs = $preset->get('tabs') ?: [];
      $tab = $tabs[$tab_idx] ?? NULL;
      if ($tab) {
        $target_info = $this->getSearchApiInfoForLevel($preset, $tab, $level);
        if ($target_info) {
          /** @var \Drupal\search_api\IndexInterface $index */
          $index = $target_info['index'];
          $target_field = $target_info['field'];

          try {
            $query = $index->query();
            $query->range(0, 0);

            if ($index->getField('status')) {
              $query->addCondition('status', 1);
            }

            // Apply active conditions for all parent levels.
            $levels_to_check = [];
            if ($level === 1) {
              $levels_to_check = ['dominant'];
            }
            elseif ($level === 2) {
              $levels_to_check = ['dominant', 1];
            }
            elseif ($level === 3) {
              $levels_to_check = ['dominant', 1, 2];
            }

            foreach ($levels_to_check as $prev_level) {
              $is_enabled = !empty($tab['dropdowns'][$prev_level]['enabled']);
              if ($prev_level === 'dominant') {
                $is_enabled = $is_enabled && !empty($tab['vocabulary']);
              }

              if ($is_enabled) {
                $prev_form_key = "tab_{$tab_idx}_{$prev_level}";
                $prev_val = $form_state->getValue($prev_form_key);
                if (!empty($prev_val)) {
                  $prev_info = $this->getSearchApiInfoForLevel($preset, $tab, $prev_level);
                  if ($prev_info) {
                    $query->addCondition($prev_info['field'], $prev_val);
                  }
                }
              }
            }

            // Request facets for target field.
            $query->setOption('search_api_facets', [
              $target_field => [
                'field' => $target_field,
                'limit' => -1,
                'operator' => 'and',
                'min_count' => 1,
                'missing' => FALSE,
              ],
            ]);

            $results = $query->execute();
            $facets = $results->getExtraData('search_api_facets', []);
            $facet_values = $facets[$target_field] ?? [];

            $allowed_tids = [];
            foreach ($facet_values as $fv) {
              $val = trim($fv['filter'], '"');
              if ($val !== '') {
                $allowed_tids[] = $val;
              }
            }

            $filtered_options = [];
            foreach ($baseline_options as $tid => $name) {
              if (in_array((string) $tid, $allowed_tids)) {
                $filtered_options[$tid] = $name;
              }
            }
            return $filtered_options;
          }
          catch (\Exception $e) {
            \Drupal::logger('dynamic_facet_cascade')->error('Error querying Search API facets: @msg', [
              '@msg' => $e->getMessage(),
            ]);
          }
        }
      }
    }

    return $baseline_options;
  }

  /**
   * Resolves Search API Index and Field Identifier for a given level.
   */
  protected function getSearchApiInfoForLevel($preset, $tab, $level) {
    $facet_select = '';
    if ($level === 'dominant') {
      $facet_select = $tab['facet_select'] ?? '';
    } else {
      $facet_select = $preset->get('level_' . $level . '_facet_select');
    }

    if (!empty($facet_select) && $facet_select !== '_custom') {
      if (\Drupal::entityTypeManager()->hasDefinition('facets_facet')) {
        $facet = \Drupal::entityTypeManager()->getStorage('facets_facet')->load($facet_select);
        if ($facet) {
          $facet_source = $facet->getFacetSource();
          if ($facet_source && method_exists($facet_source, 'getIndex')) {
            $index = $facet_source->getIndex();
            if ($index) {
              return [
                'index' => $index,
                'field' => $facet->getFieldIdentifier(),
              ];
            }
          }
        }
      }
    }
    return NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    $preset_id = $form_state->get('preset_id');
    $preset = NULL;
    if ($preset_id) {
      $preset = \Drupal::entityTypeManager()->getStorage('dynamic_facet_cascade_preset')->load($preset_id);
    }

    if (!$preset) {
      return;
    }

    $search_path = $preset->get('search_view_path') ?: '/';
    $tabs = $preset->get('tabs') ?: [];
    $active_tab_val = $form_state->getValue('active_tab') ?: 'tab_0';

    if (preg_match('/^tab_(\d+)$/', $active_tab_val, $matches)) {
      $active_idx = (int) $matches[1];
    } else {
      $active_idx = 0;
    }

    $tab = $tabs[$active_idx] ?? NULL;
    if (!$tab) {
      return;
    }

    $query = [];
    $facet_value_type = $preset->get('facet_value_type') ?: 'tid';
    $facet_values_f = [];

    $dropdowns_config = $tab['dropdowns'] ?? [];
    foreach ($dropdowns_config as $key => $settings) {
      if (empty($settings['enabled'])) {
        continue;
      }

      $form_key = "tab_{$active_idx}_{$key}";
      $val = $form_state->getValue($form_key);
      if (empty($val)) {
        continue;
      }

      $final_val = $val;
      if ($facet_value_type !== 'tid') {
        $term = Term::load($val);
        if ($term) {
          if ($facet_value_type === 'name') {
            $final_val = $term->label();
          }
          elseif ($facet_value_type === 'slug') {
            $final_val = Html::cleanCssIdentifier(strtolower($term->label()));
          }
        }
      }

      if ($key === 'dominant') {
        $facet_select = $tab['facet_select'] ?? '';
        $facet_key = $tab['facet_key'] ?? '';
      } else {
        $facet_select = $preset->get($key . '_facet_select');
        $facet_key = $preset->get($key . '_facet_key');
      }

      $facet_entity = NULL;
      if (!empty($facet_select) && $facet_select !== '_custom') {
        if (\Drupal::entityTypeManager()->hasDefinition('facets_facet')) {
          $facet_entity = \Drupal::entityTypeManager()->getStorage('facets_facet')->load($facet_select);
        }
      }

      if ($facet_entity) {
        $alias = $facet_entity->getUrlAlias() ?: $facet_entity->id();
        $facet_values_f[] = "$alias:$final_val";
      }
      elseif (!empty($facet_key)) {
        if (strpos($facet_key, '=') !== FALSE) {
          list($param, $facet_id) = explode('=', $facet_key, 2);
          $formatted_val = "$facet_id:$final_val";
          if (preg_match('/^([^\[]+)\[([^\]]*)\]$/', $param, $matches)) {
            $param_name = $matches[1];
            $index = $matches[2];
            if ($index === '') {
              $query[$param_name][] = $formatted_val;
            }
            else {
              $query[$param_name][$index] = $formatted_val;
            }
          }
          else {
            $query[$param] = $formatted_val;
          }
        }
        else {
          if (preg_match('/^([^\[]+)\[([^\]]*)\]$/', $facet_key, $matches)) {
            $param_name = $matches[1];
            $index = $matches[2];
            if ($index === '') {
              $query[$param_name][] = $final_val;
            }
            else {
              $query[$param_name][$index] = $final_val;
            }
          }
          else {
            $query[$facet_key] = $final_val;
          }
        }
      }
    }

    if (!empty($facet_values_f)) {
      if (!isset($query['f'])) {
        $query['f'] = [];
      }
      foreach ($facet_values_f as $fv) {
        $query['f'][] = $fv;
      }
    }

    if (strpos($search_path, 'http') === 0) {
      $url = Url::fromUri($search_path, ['query' => $query]);
    }
    else {
      $url = Url::fromUserInput($search_path, ['query' => $query]);
    }

    $form_state->setRedirectUrl($url);
  }

}
