<?php

namespace Drupal\dynamic_facet_cascade\Form;

use Drupal\Core\Ajax\AjaxResponse;
use Drupal\Core\Ajax\ReplaceCommand;
use Drupal\Core\Entity\EntityForm;
use Drupal\Core\Form\FormStateInterface;

/**
 * Form handler for the Dynamic Facet Cascade Preset add/edit forms.
 */
class DynamicFacetCascadePresetForm extends EntityForm {

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state) {
    $form = parent::buildForm($form, $form_state);
    $preset = $this->entity;

    // Determine the selected view path (user input or saved config).
    $selected_view_path = $form_state->getValue('search_view_path') ?: $preset->get('search_view_path');

    // Facets configured for the selected view — these are the only valid options
    // for both cascade levels and tab dominants. No field machine names needed.
    $facet_options = $this->getFacetsForView($selected_view_path);

    // -------------------------------------------------------------------------
    // Identity fields
    // -------------------------------------------------------------------------
    $form['label'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Label'),
      '#maxlength' => 255,
      '#default_value' => $preset->label(),
      '#description' => $this->t('User-friendly label for this preset.'),
      '#required' => TRUE,
    ];

    $form['id'] = [
      '#type' => 'machine_name',
      '#default_value' => $preset->id(),
      '#machine_name' => [
        'exists' => '\Drupal\dynamic_facet_cascade\Entity\DynamicFacetCascadePreset::load',
      ],
      '#disabled' => !$preset->isNew(),
    ];

    // -------------------------------------------------------------------------
    // General Settings
    // -------------------------------------------------------------------------
    $form['general'] = [
      '#type' => 'details',
      '#title' => $this->t('General Settings'),
      '#open' => TRUE,
    ];

    $form['general']['search_view_path'] = [
      '#type' => 'select',
      '#title' => $this->t('Search View Path'),
      '#description' => $this->t('Select the Search API view page that will display filtered results.'),
      '#options' => $this->getSearchApiViewOptions(),
      '#default_value' => $preset->get('search_view_path'),
      '#required' => TRUE,
      '#ajax' => [
        'callback' => '::viewPathAjaxCallback',
        'event' => 'change',
        'progress' => ['type' => 'throbber'],
      ],
    ];

    $form['general']['facet_value_type'] = [
      '#type' => 'select',
      '#title' => $this->t('Facet Value Type'),
      '#description' => $this->t('How the selected term is passed in the URL: as a numeric TID, its raw name, or a cleaned slug.'),
      '#options' => [
        'tid' => $this->t('Term ID (e.g. 123)'),
        'name' => $this->t('Term Name (e.g. Toyota)'),
        'slug' => $this->t('Clean URL Slug (e.g. toyota)'),
      ],
      '#default_value' => $preset->get('facet_value_type') ?: 'tid',
      '#required' => TRUE,
    ];

    $form['general']['cascade_existing_only'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Cascade on existing content only'),
      '#description' => $this->t('Filter dropdown options to only terms that appear in the current Search API index.'),
      '#default_value' => $preset->get('cascade_existing_only') ?: FALSE,
    ];

    // -------------------------------------------------------------------------
    // Cascade Levels
    // -------------------------------------------------------------------------

    // Sync levels from user input into FormState between AJAX rebuilds.
    $user_input = $form_state->getUserInput();
    if (isset($user_input['levels_container']['levels']) && is_array($user_input['levels_container']['levels'])) {
      $current_levels = $form_state->get('levels') ?: [];
      foreach ($user_input['levels_container']['levels'] as $i => $submitted) {
        if (isset($current_levels[$i])) {
          $current_levels[$i]['facet_id'] = $submitted['facet_id'] ?? '';
          $current_levels[$i]['label'] = $submitted['label'] ?? '';
        }
      }
      $form_state->set('levels', $current_levels);
    }

    $form['levels_container'] = [
      '#type' => 'details',
      '#title' => $this->t('Cascade Levels'),
      '#description' => $this->t('Define the ordered cascade chain (e.g. Make → Model → Version). Each level must be a taxonomy term reference field in the Search API index.'),
      '#open' => TRUE,
      '#prefix' => '<div id="dfc-levels-settings-wrapper">',
      '#suffix' => '</div>',
      '#tree' => TRUE,
    ];

    $num_levels = $form_state->get('num_levels');
    if ($num_levels === NULL) {
      $config_levels = $preset->getLevels() ?: [];
      $num_levels = count($config_levels);
      if ($num_levels === 0) {
        $num_levels = 2;
        $config_levels = [
          ['index_field' => '', 'label' => 'Make'],
          ['index_field' => '', 'label' => 'Model'],
        ];
      }
      $form_state->set('num_levels', $num_levels);
      $form_state->set('levels', $config_levels);
    }
    $levels = $form_state->get('levels') ?: [];

    $form['levels_container']['levels'] = ['#type' => 'container'];

    for ($i = 0; $i < $num_levels; $i++) {
      $level = $levels[$i] ?? ['index_field' => '', 'label' => ''];

      $level_label = !empty($level['label']) ? $level['label'] : $this->t('Level @n', ['@n' => $i + 1]);
      $form['levels_container']['levels'][$i] = [
        '#type' => 'details',
        '#title' => $this->t('Level @n: @label', ['@n' => $i + 1, '@label' => $level_label]),
        '#open' => TRUE,
      ];

      $empty_option = empty($facet_options)
        ? ['' => $this->t('— Select a Search API view first —')]
        : ['' => $this->t('— Select a facet —')];

      $form['levels_container']['levels'][$i]['facet_id'] = [
        '#type' => 'select',
        '#title' => $this->t('Facet'),
        '#description' => $this->t('Choose the Facets entity that drives this cascade level. The vocabulary, reference field, and URL alias are derived automatically.'),
        '#options' => $empty_option + $facet_options,
        '#default_value' => $level['facet_id'] ?? $level['index_field'] ?? '',
        '#required' => TRUE,
      ];

      $form['levels_container']['levels'][$i]['label'] = [
        '#type' => 'textfield',
        '#title' => $this->t('Form Label'),
        '#description' => $this->t('Label shown on the dropdown (e.g. "Make", "Model").'),
        '#default_value' => $level['label'] ?? '',
        '#required' => TRUE,
      ];

      if ($num_levels > 1) {
        $form['levels_container']['levels'][$i]['remove_level'] = [
          '#type' => 'submit',
          '#value' => $this->t('Remove Level @n', ['@n' => $i + 1]),
          '#name' => 'remove_level_' . $i,
          '#submit' => ['::removeLevelSubmit'],
          '#limit_validation_errors' => [],
          '#ajax' => [
            'callback' => '::levelsAjaxCallback',
            'wrapper' => 'dfc-levels-settings-wrapper',
          ],
          '#attributes' => ['style' => 'margin-top:10px;background:#fdd;color:#a00;'],
        ];
      }
    }

    $form['levels_container']['add_level'] = [
      '#type' => 'submit',
      '#value' => $this->t('Add Level'),
      '#submit' => ['::addLevelSubmit'],
      '#limit_validation_errors' => [],
      '#ajax' => [
        'callback' => '::levelsAjaxCallback',
        'wrapper' => 'dfc-levels-settings-wrapper',
      ],
      '#attributes' => ['style' => 'margin-top:15px;'],
    ];

    // -------------------------------------------------------------------------
    // Tabs
    // -------------------------------------------------------------------------

    // Sync tabs from user input between AJAX rebuilds.
    if (isset($user_input['tabs_container']['tabs']) && is_array($user_input['tabs_container']['tabs'])) {
      $current_tabs = $form_state->get('tabs') ?: [];
      foreach ($user_input['tabs_container']['tabs'] as $i => $submitted_tab) {
        if (isset($current_tabs[$i])) {
          $current_tabs[$i]['label']                = $submitted_tab['label'] ?? $current_tabs[$i]['label'];
          $current_tabs[$i]['dominant_facet_id']    = $submitted_tab['dominant_facet_id'] ?? $current_tabs[$i]['dominant_facet_id'] ?? '';
          $current_tabs[$i]['dominant_locked_term'] = $submitted_tab['dominant_locked_term'] ?? '';
          $current_tabs[$i]['dominant_hidden']      = !empty($submitted_tab['dominant_hidden']);
          if (isset($submitted_tab['dropdowns']) && is_array($submitted_tab['dropdowns'])) {
            foreach ($submitted_tab['dropdowns'] as $key => $drop_val) {
              $current_tabs[$i]['dropdowns'][$key]['enabled'] = isset($drop_val['enabled']) ? 1 : 0;
              $current_tabs[$i]['dropdowns'][$key]['weight'] = (int) ($drop_val['weight'] ?? 0);
            }
          }
        }
      }
      $form_state->set('tabs', $current_tabs);
    }

    $form['tabs_container'] = [
      '#type' => 'details',
      '#title' => $this->t('Tabs'),
      '#description' => $this->t('Define named variations of the search form. Each tab adds one independent "dominant" dimension (e.g. Year, Era) alongside the cascade.'),
      '#open' => TRUE,
      '#prefix' => '<div id="dfc-tabs-settings-wrapper">',
      '#suffix' => '</div>',
      '#tree' => TRUE,
    ];

    $num_tabs = $form_state->get('num_tabs');
    if ($num_tabs === NULL) {
      $config_tabs = $preset->get('tabs') ?: [];
      $num_tabs = count($config_tabs);
      if ($num_tabs === 0) {
        $num_tabs = 1;
        $default_drops = [];
        for ($l = 0; $l < $num_levels; $l++) {
          $default_drops['level_' . ($l + 1)] = ['enabled' => 1, 'weight' => $l];
        }
        $default_drops['dominant'] = ['enabled' => 1, 'weight' => $num_levels];
        $config_tabs = [[
          'label'               => 'By Year',
          'dominant_facet_id'   => '',
          'dominant_locked_term'=> '',
          'dominant_hidden'     => FALSE,
          'dropdowns'           => $default_drops,
        ]];
      }
      $form_state->set('num_tabs', $num_tabs);
      $form_state->set('tabs', $config_tabs);
    }
    $tabs = $form_state->get('tabs') ?: [];

    $form['tabs_container']['tabs'] = ['#type' => 'container'];

    // Radio options for dominant facet: all configured facets for the view.
    $dominant_radio_options = ['' => $this->t('— None —')] + $facet_options;

    for ($i = 0; $i < $num_tabs; $i++) {
      $tab = $tabs[$i] ?? [
        'label'               => '',
        'dominant_facet_id'   => '',
        'dominant_locked_term'=> '',
        'dominant_hidden'     => FALSE,
        'dropdowns'           => [],
      ];

      $tab_label = !empty($tab['label']) ? $tab['label'] : $this->t('Tab @n', ['@n' => $i + 1]);
      $form['tabs_container']['tabs'][$i] = [
        '#type' => 'details',
        '#title' => $this->t('Tab @n: @label', ['@n' => $i + 1, '@label' => $tab_label]),
        '#open' => TRUE,
      ];

      $form['tabs_container']['tabs'][$i]['label'] = [
        '#type' => 'textfield',
        '#title' => $this->t('Tab Label'),
        '#description' => $this->t('Label shown on the tab button (e.g. "By Year").'),
        '#default_value' => $tab['label'],
        '#required' => TRUE,
      ];

      $form['tabs_container']['tabs'][$i]['dominant_facet_id'] = [
        '#type'          => 'radios',
        '#title'         => $this->t('Dominant Dimension'),
        '#description'   => $this->t('The independent filter that defines this tab\'s theme (e.g. Year, Era). Select a configured Facet for the chosen view.'),
        '#options'       => $dominant_radio_options,
        '#default_value' => $tab['dominant_facet_id'] ?? $tab['dominant_field'] ?? '',
        '#ajax'          => [
          'callback' => '::tabsAjaxCallback',
          'wrapper'  => 'dfc-tabs-settings-wrapper',
          'event'    => 'change',
        ],
      ];

      // Dominant term pre-selection.
      $lock_name = 'tabs_container[tabs][' . $i . '][dominant_lock_enabled]';
      $form['tabs_container']['tabs'][$i]['dominant_lock_enabled'] = [
        '#type'          => 'checkbox',
        '#title'         => $this->t('Limit to a specific term'),
        '#description'   => $this->t('Pre-select or silently inject a specific term from the dominant vocabulary.'),
        '#default_value' => !empty($tab['dominant_locked_term']),
      ];
      $term_options = $this->getTermsForFacet($tab['dominant_facet_id'] ?? '');
      $form['tabs_container']['tabs'][$i]['dominant_locked_term'] = [
        '#type'          => 'select',
        '#title'         => $this->t('Term'),
        '#options'       => ['' => $this->t('— Select a term —')] + $term_options,
        '#default_value' => $tab['dominant_locked_term'] ?? '',
        '#states'        => ['visible' => [':input[name="' . $lock_name . '"]' => ['checked' => TRUE]]],
      ];
      $form['tabs_container']['tabs'][$i]['dominant_hidden'] = [
        '#type'          => 'checkbox',
        '#title'         => $this->t('Hide from search form (apply silently)'),
        '#description'   => $this->t('When checked, the dominant dropdown is not rendered but the locked term is always included in the search URL.'),
        '#default_value' => !empty($tab['dominant_hidden']),
        '#states'        => ['visible' => [':input[name="' . $lock_name . '"]' => ['checked' => TRUE]]],
      ];

      // Dropdowns: one row per cascade level + dominant.
      $form['tabs_container']['tabs'][$i]['dropdowns'] = [
        '#type' => 'fieldset',
        '#title' => $this->t('Exposed Dropdowns & Weights'),
      ];

      $dropdown_types = [];
      for ($l = 0; $l < $num_levels; $l++) {
        $level_label = !empty($levels[$l]['label']) ? $levels[$l]['label'] : $this->t('Level @n', ['@n' => $l + 1]);
        $dropdown_types['level_' . ($l + 1)] = $this->t('@label dropdown', ['@label' => $level_label]);
      }
      $dropdown_types['dominant'] = $this->t("Tab's dominant dimension");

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
          '#default_value' => $tab['dropdowns'][$key]['enabled'] ?? 1,
        ];
        $form['tabs_container']['tabs'][$i]['dropdowns'][$key]['weight'] = [
          '#type' => 'select',
          '#title' => $this->t('Weight'),
          '#options' => $weight_options,
          '#default_value' => (string) ($tab['dropdowns'][$key]['weight'] ?? 0),
        ];
      }

      if ($num_tabs > 1) {
        $form['tabs_container']['tabs'][$i]['remove_tab'] = [
          '#type' => 'submit',
          '#value' => $this->t('Remove Tab @n', ['@n' => $i + 1]),
          '#name' => 'remove_tab_' . $i,
          '#submit' => ['::removeTabSubmit'],
          '#limit_validation_errors' => [],
          '#ajax' => [
            'callback' => '::tabsAjaxCallback',
            'wrapper' => 'dfc-tabs-settings-wrapper',
          ],
          '#attributes' => ['style' => 'margin-top:10px;background:#fdd;color:#a00;'],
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
      '#attributes' => ['style' => 'margin-top:15px;'],
    ];

    return $form;
  }

  // ---------------------------------------------------------------------------
  // AJAX callbacks
  // ---------------------------------------------------------------------------

  /**
   * Replaces both containers when the Search View Path changes.
   */
  public function viewPathAjaxCallback(array &$form, FormStateInterface $form_state) {
    $response = new AjaxResponse();
    $response->addCommand(new ReplaceCommand('#dfc-levels-settings-wrapper', $form['levels_container']));
    $response->addCommand(new ReplaceCommand('#dfc-tabs-settings-wrapper', $form['tabs_container']));
    return $response;
  }

  public function tabsAjaxCallback(array &$form, FormStateInterface $form_state) {
    return $form['tabs_container'];
  }

  public function levelsAjaxCallback(array &$form, FormStateInterface $form_state) {
    return $form['levels_container'];
  }

  // ---------------------------------------------------------------------------
  // Add / Remove submit handlers
  // ---------------------------------------------------------------------------

  public function addLevelSubmit(array &$form, FormStateInterface $form_state) {
    $levels = $form_state->get('levels') ?: [];
    $levels[] = ['facet_id' => '', 'label' => ''];
    $form_state->set('levels', $levels);
    $form_state->set('num_levels', count($levels));
    $form_state->setRebuild(TRUE);
  }

  public function removeLevelSubmit(array &$form, FormStateInterface $form_state) {
    $triggering = $form_state->getTriggeringElement();
    if ($triggering && preg_match('/^remove_level_(\d+)$/', $triggering['#name'] ?? '', $m)) {
      $levels = $form_state->get('levels') ?: [];
      unset($levels[(int) $m[1]]);
      $levels = array_values($levels);
      $form_state->set('levels', $levels);
      $form_state->set('num_levels', max(1, count($levels)));
    }
    $form_state->setRebuild(TRUE);
  }

  public function addTabSubmit(array &$form, FormStateInterface $form_state) {
    $tabs = $form_state->get('tabs') ?: [];
    $num_levels = $form_state->get('num_levels') ?: 2;
    $default_drops = [];
    for ($l = 0; $l < $num_levels; $l++) {
      $default_drops['level_' . ($l + 1)] = ['enabled' => 1, 'weight' => $l];
    }
    $default_drops['dominant'] = ['enabled' => 1, 'weight' => $num_levels];
    $tabs[] = ['label' => '', 'dominant_facet_id' => '', 'dominant_locked_term' => '', 'dominant_hidden' => FALSE, 'dropdowns' => $default_drops];
    $form_state->set('tabs', $tabs);
    $form_state->set('num_tabs', count($tabs));
    $form_state->setRebuild(TRUE);
  }

  public function removeTabSubmit(array &$form, FormStateInterface $form_state) {
    $triggering = $form_state->getTriggeringElement();
    if ($triggering && preg_match('/^remove_tab_(\d+)$/', $triggering['#name'] ?? '', $m)) {
      $tabs = $form_state->get('tabs') ?: [];
      unset($tabs[(int) $m[1]]);
      $tabs = array_values($tabs);
      $form_state->set('tabs', $tabs);
      $form_state->set('num_tabs', max(1, count($tabs)));
    }
    $form_state->setRebuild(TRUE);
  }

  // ---------------------------------------------------------------------------
  // Save
  // ---------------------------------------------------------------------------

  /**
   * {@inheritdoc}
   */
  public function save(array $form, FormStateInterface $form_state) {
    $preset = $this->entity;

    // Cascade levels — store only facet_id + label.
    $cascade_levels = [];
    foreach ($form_state->getValue(['levels_container', 'levels']) ?: [] as $level_val) {
      $cascade_levels[] = [
        'facet_id' => $level_val['facet_id'],
        'label' => $level_val['label'],
      ];
    }
    $preset->set('cascade_levels', $cascade_levels);

    // Tabs — store only label + dominant_facet_id + dropdowns weights.
    $tabs_data = [];
    foreach ($form_state->getValue(['tabs_container', 'tabs']) ?: [] as $tab_val) {
      $dropdowns = [];
      foreach ($tab_val['dropdowns'] ?? [] as $key => $val) {
        $dropdowns[$key] = [
          'enabled' => !empty($val['enabled']) ? 1 : 0,
          'weight' => (int) ($val['weight'] ?? 0),
        ];
      }
      // dominant_lock_enabled is transient (drives #states); only persist the
      // term and hidden flag, clearing them when the checkbox is unchecked.
      $lock_enabled = !empty($tab_val['dominant_lock_enabled']);
      $tabs_data[] = [
        'label'               => $tab_val['label'],
        'dominant_facet_id'   => $tab_val['dominant_facet_id'] ?? '',
        'dominant_locked_term'=> $lock_enabled ? ($tab_val['dominant_locked_term'] ?? '') : '',
        'dominant_hidden'     => $lock_enabled && !empty($tab_val['dominant_hidden']),
        'dropdowns'           => $dropdowns,
      ];
    }
    $preset->set('tabs', $tabs_data);

    $status = $preset->save();

    $msg = $status === SAVED_NEW
      ? $this->t('Created the %label preset.', ['%label' => $preset->label()])
      : $this->t('Saved the %label preset.', ['%label' => $preset->label()]);
    $this->messenger()->addMessage($msg);

    $form_state->setRedirectUrl($preset->toUrl('collection'));
  }

  // ---------------------------------------------------------------------------
  // Helpers
  // ---------------------------------------------------------------------------

  /**
   * Returns a select-options array of Search API-backed view page displays.
   */
  protected function getSearchApiViewOptions(): array {
    $options = ['' => $this->t('— Select a Search API view —')];
    $views = \Drupal::entityTypeManager()->getStorage('view')->loadMultiple();
    foreach ($views as $view) {
      if (!str_starts_with((string) $view->get('base_table'), 'search_api_index_')) {
        continue;
      }
      foreach ($view->get('display') as $display_id => $display) {
        if (empty($display['display_options']['path'])) {
          continue;
        }
        $path = '/' . ltrim($display['display_options']['path'], '/');
        $options[$path] = sprintf('%s — %s (%s)', $view->label(), $display['display_plugin'] ?? $display_id, $path);
      }
    }
    return $options;
  }

  /**
   * Returns select options for Facets entities configured for the given view path.
   *
   * Keys are the Facets entity machine IDs; values show the label and URL alias.
   * This is the single source of truth — no field machine names needed.
   */
  protected function getFacetsForView(?string $view_path): array {
    if (empty($view_path) || !\Drupal::entityTypeManager()->hasDefinition('facets_facet')) {
      return [];
    }

    // Resolve view_id + display_id from path.
    $views = \Drupal::entityTypeManager()->getStorage('view')->loadMultiple();
    $view_id = NULL;
    $display_id = NULL;
    foreach ($views as $view) {
      foreach ($view->get('display') as $did => $display) {
        if (!empty($display['display_options']['path'])) {
          $path = '/' . ltrim($display['display_options']['path'], '/');
          if ($path === $view_path) {
            $view_id = $view->id();
            $display_id = $did;
            break 2;
          }
        }
      }
    }

    if (!$view_id) {
      return [];
    }

    $source_id = 'search_api:views_page__' . $view_id . '__' . $display_id;
    $options = [];
    $facets = \Drupal::entityTypeManager()->getStorage('facets_facet')->loadMultiple();
    foreach ($facets as $facet) {
      if ($facet->getFacetSourceId() === $source_id) {
        $alias = $facet->getUrlAlias() ?: $facet->id();
        $options[$facet->id()] = sprintf('%s (%s)', $facet->label(), $alias);
      }
    }
    return $options;
  }

  /**
   * Returns term options for a given Facets entity ID.
   *
   * Derives the vocabulary from the facet's field identifier, loads all terms,
   * and returns a [tid => label] map sorted alphabetically.
   */
  protected function getTermsForFacet(string $facet_id): array {
    if (empty($facet_id) || !\Drupal::entityTypeManager()->hasDefinition('facets_facet')) {
      return [];
    }
    $facet = \Drupal::entityTypeManager()->getStorage('facets_facet')->load($facet_id);
    if (!$facet) {
      return [];
    }
    // Resolve vocabulary via entity_field.manager (same approach as the frontend form).
    $field_name = $facet->getFieldIdentifier();
    $vocabulary = NULL;
    $field_map = \Drupal::service('entity_field.manager')->getFieldMap();
    foreach ($field_map as $entity_type => $fields) {
      if (!isset($fields[$field_name])) {
        continue;
      }
      foreach (array_keys($fields[$field_name]['bundles']) as $bundle) {
        try {
          $definitions = \Drupal::service('entity_field.manager')->getFieldDefinitions($entity_type, $bundle);
        }
        catch (\Exception $e) {
          continue;
        }
        if (!isset($definitions[$field_name])) {
          continue;
        }
        $def = $definitions[$field_name];
        if ($def->getType() !== 'entity_reference') {
          continue;
        }
        $settings = $def->getSettings();
        if (($settings['target_type'] ?? '') !== 'taxonomy_term') {
          continue;
        }
        $bundles_targets = $settings['handler_settings']['target_bundles'] ?? [];
        if (!empty($bundles_targets)) {
          $vocabulary = reset($bundles_targets);
          break 2;
        }
      }
    }
    if (!$vocabulary) {
      return [];
    }
    $options = [];
    foreach (\Drupal::entityTypeManager()->getStorage('taxonomy_term')->loadTree($vocabulary, 0) as $term) {
      $options[$term->tid] = $term->name;
    }
    asort($options);
    return $options;
  }

}
