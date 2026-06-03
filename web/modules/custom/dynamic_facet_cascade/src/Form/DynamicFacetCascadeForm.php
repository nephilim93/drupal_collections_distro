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
  public function buildForm(array $form, FormStateInterface $form_state) {
    $config = $this->config('dynamic_facet_cascade.settings');

    // Get current selections from form_state.
    $level_1_val = $form_state->getValue('level_1');
    $level_2_val = $form_state->getValue('level_2');

    // Level 1 options.
    $level_1_options = $this->getOptionsForLevel(1);

    $form['level_1'] = [
      '#type' => 'select',
      '#title' => $config->get('level_1_label') ?: $this->t('Make'),
      '#options' => ['' => $this->t('- Select -')] + $level_1_options,
      '#default_value' => $level_1_val ?: '',
      '#ajax' => [
        'callback' => '::updateDropdownsCallback',
        'wrapper' => 'dynamic-cascade-ajax-wrapper',
        'event' => 'change',
      ],
    ];

    // Cascade container for dependent fields.
    $form['cascade_container'] = [
      '#type' => 'container',
      '#attributes' => ['id' => 'dynamic-cascade-ajax-wrapper'],
    ];

    // Level 2 dropdown.
    $level_2_options = [];
    $level_2_enabled = FALSE;
    if (!empty($level_1_val)) {
      $level_2_options = $this->getOptionsForLevel(2, $level_1_val);
      $level_2_enabled = TRUE;
    }

    $form['cascade_container']['level_2'] = [
      '#type' => 'select',
      '#title' => $config->get('level_2_label') ?: $this->t('Model'),
      '#options' => ['' => $this->t('- Select -')] + $level_2_options,
      '#default_value' => $level_2_val ?: '',
      '#disabled' => !$level_2_enabled,
      '#ajax' => [
        'callback' => '::updateDropdownsCallback',
        'wrapper' => 'dynamic-cascade-ajax-wrapper',
        'event' => 'change',
      ],
    ];

    // Level 3 dropdown (if configured).
    $level_3_vid = $config->get('level_3_vocabulary');
    if (!empty($level_3_vid)) {
      $level_3_options = [];
      $level_3_enabled = FALSE;
      if (!empty($level_2_val)) {
        $level_3_options = $this->getOptionsForLevel(3, $level_2_val);
        $level_3_enabled = TRUE;
      }

      $form['cascade_container']['level_3'] = [
        '#type' => 'select',
        '#title' => $config->get('level_3_label') ?: $this->t('Version'),
        '#options' => ['' => $this->t('- Select -')] + $level_3_options,
        '#default_value' => $form_state->getValue('level_3') ?: '',
        '#disabled' => !$level_3_enabled,
      ];
    }

    // Level 4 (independent, e.g. Year) and Era (independent)
    $level_4_vid = $config->get('level_4_vocabulary');
    $era_vid = $config->get('era_vocabulary');

    if (!empty($level_4_vid) && !empty($era_vid)) {
      // Both are configured, render tabs!
      $form['tabs_wrapper'] = [
        '#type' => 'container',
        '#attributes' => [
          'class' => ['dfc-tabs-wrapper'],
        ],
      ];

      $form['tabs_wrapper']['active_tab'] = [
        '#type' => 'hidden',
        '#default_value' => 'year',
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

      $form['tabs_wrapper']['nav']['tab_year'] = [
        '#type' => 'html_tag',
        '#tag' => 'button',
        '#value' => $config->get('level_4_label') ?: $this->t('By Year'),
        '#attributes' => [
          'class' => ['dfc-tab', 'active'],
          'data-tab-target' => 'year',
          'role' => 'tab',
          'aria-selected' => 'true',
          'type' => 'button',
        ],
      ];

      $form['tabs_wrapper']['nav']['tab_era'] = [
        '#type' => 'html_tag',
        '#tag' => 'button',
        '#value' => $config->get('era_label') ?: $this->t('By Era'),
        '#attributes' => [
          'class' => ['dfc-tab'],
          'data-tab-target' => 'era',
          'role' => 'tab',
          'aria-selected' => 'false',
          'type' => 'button',
        ],
      ];

      // Tab Panes container
      $form['tabs_wrapper']['panes'] = [
        '#type' => 'container',
        '#attributes' => [
          'class' => ['dfc-tab-panes'],
        ],
      ];

      // Year pane
      $form['tabs_wrapper']['panes']['year_pane'] = [
        '#type' => 'container',
        '#attributes' => [
          'class' => ['dfc-tab-pane', 'active'],
          'data-tab-pane' => 'year',
        ],
      ];
      $form['tabs_wrapper']['panes']['year_pane']['level_4'] = [
        '#type' => 'select',
        '#title' => $config->get('level_4_label') ?: $this->t('Year'),
        '#options' => ['' => $this->t('- Select -')] + $this->getOptionsForLevel(4),
        '#default_value' => $form_state->getValue('level_4') ?: '',
      ];

      // Era pane
      $form['tabs_wrapper']['panes']['era_pane'] = [
        '#type' => 'container',
        '#attributes' => [
          'class' => ['dfc-tab-pane'],
          'data-tab-pane' => 'era',
        ],
      ];
      $form['tabs_wrapper']['panes']['era_pane']['era'] = [
        '#type' => 'select',
        '#title' => $config->get('era_label') ?: $this->t('Era'),
        '#options' => ['' => $this->t('- Select -')] + $this->getOptionsForLevel('era'),
        '#default_value' => $form_state->getValue('era') ?: '',
      ];

      // Attach the asset library
      $form['#attached']['library'][] = 'dynamic_facet_cascade/tabs';
    }
    elseif (!empty($level_4_vid)) {
      // Only Year configured
      $form['level_4'] = [
        '#type' => 'select',
        '#title' => $config->get('level_4_label') ?: $this->t('Year'),
        '#options' => ['' => $this->t('- Select -')] + $this->getOptionsForLevel(4),
        '#default_value' => $form_state->getValue('level_4') ?: '',
      ];
    }
    elseif (!empty($era_vid)) {
      // Only Era configured
      $form['era'] = [
        '#type' => 'select',
        '#title' => $config->get('era_label') ?: $this->t('Era'),
        '#options' => ['' => $this->t('- Select -')] + $this->getOptionsForLevel('era'),
        '#default_value' => $form_state->getValue('era') ?: '',
      ];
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
    return $form['cascade_container'];
  }

  /**
   * Helper to load options for a level.
   */
  protected function getOptionsForLevel($level, $parent_id = NULL) {
    $config = $this->config('dynamic_facet_cascade.settings');
    $vid = ($level === 'era') ? $config->get('era_vocabulary') : $config->get('level_' . $level . '_vocabulary');
    if (empty($vid)) {
      return [];
    }

    $hierarchy_type = $config->get('hierarchy_type') ?: 'hierarchical';

    if ($hierarchy_type === 'hierarchical' && $level !== 4 && $level !== 'era') {
      // In hierarchical, levels 1, 2, 3 use the Level 1 vocabulary.
      $hierarchical_vid = $config->get('level_1_vocabulary');
      if (empty($hierarchical_vid)) {
        return [];
      }

      $terms = \Drupal::entityTypeManager()->getStorage('taxonomy_term')->loadTree($hierarchical_vid, $parent_id ?: 0, 1);
      $options = [];
      foreach ($terms as $term) {
        $options[$term->tid] = $term->name;
      }
      return $options;
    }
    else {
      // Entity Reference setup or independent levels (Year / Era).
      if ($level === 1 || $level === 4 || $level === 'era' || empty($parent_id)) {
        $terms = \Drupal::entityTypeManager()->getStorage('taxonomy_term')->loadTree($vid, 0, 1);
        $options = [];
        foreach ($terms as $term) {
          $options[$term->tid] = $term->name;
        }
        return $options;
      }

      // Load by entity reference field.
      $reference_field = $config->get('level_' . $level . '_reference_field');
      if (empty($reference_field)) {
        return [];
      }

      $term_storage = \Drupal::entityTypeManager()->getStorage('taxonomy_term');
      $query = $term_storage->getQuery();
      $query->accessCheck(FALSE);
      $query->condition('vid', $vid);
      $query->condition($reference_field, $parent_id);
      $tids = $query->execute();

      if (empty($tids)) {
        return [];
      }

      $terms = $term_storage->loadMultiple($tids);
      $options = [];
      foreach ($terms as $term) {
        $options[$term->id()] = $term->label();
      }
      // Sort alphabetically.
      asort($options);
      return $options;
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    $config = $this->config('dynamic_facet_cascade.settings');
    $search_path = $config->get('search_view_path') ?: '/';

    $query = [];
    $facet_value_type = $config->get('facet_value_type') ?: 'tid';

    // Determine active levels to process
    $levels_to_process = [1, 2, 3];

    // Check if we are using tabs
    $level_4_vid = $config->get('level_4_vocabulary');
    $era_vid = $config->get('era_vocabulary');

    $active_tab = $form_state->getValue('active_tab');

    if (!empty($level_4_vid) && !empty($era_vid)) {
      if ($active_tab === 'era') {
        $levels_to_process[] = 'era';
      }
      else {
        $levels_to_process[] = 4;
      }
    }
    elseif (!empty($level_4_vid)) {
      $levels_to_process[] = 4;
    }
    elseif (!empty($era_vid)) {
      $levels_to_process[] = 'era';
    }

    $facet_values_f = [];

    foreach ($levels_to_process as $level) {
      $form_key = ($level === 'era') ? 'era' : 'level_' . $level;
      $val = $form_state->getValue($form_key);
      if (empty($val)) {
        continue;
      }

      // Resolve final query value based on value type setting (TID, Name, Slug)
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

      // Get configured facet key or entity select
      $config_prefix = ($level === 'era') ? 'era' : 'level_' . $level;
      $facet_select = $config->get($config_prefix . '_facet_select');
      $facet_key = $config->get($config_prefix . '_facet_key');

      // Resolve facet key from select if it's set and not '_custom'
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
        // Fallback to legacy custom manual query parsing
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

    // Merge standard facet_values_f under 'f' parameter array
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
