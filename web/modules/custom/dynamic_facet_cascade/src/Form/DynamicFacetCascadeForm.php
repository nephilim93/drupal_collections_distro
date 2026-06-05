<?php

namespace Drupal\dynamic_facet_cascade\Form;

use Drupal\Component\Utility\Html;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\taxonomy\Entity\Term;

/**
 * Provides a dynamic cascading search form.
 */
class DynamicFacetCascadeForm extends FormBase {

  /**
   * Per-request cache for resolved level configs (vocabulary, reference_field,
   * url_alias). Keyed by "$preset_id:$level_idx".
   *
   * @var array
   */
  protected array $levelConfigCache = [];

  /**
   * Per-request cache for resolved view info. Keyed by path.
   *
   * @var array
   */
  protected array $viewCache = [];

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
        '#attributes' => ['class' => ['dfc-tabs-wrapper']],
      ];
      $form['tabs_wrapper']['active_tab'] = [
        '#type' => 'hidden',
        '#default_value' => $active_tab_val,
        '#attributes' => ['class' => ['dfc-active-tab-input']],
      ];
      $form['tabs_wrapper']['nav'] = [
        '#type' => 'html_tag',
        '#tag' => 'div',
        '#attributes' => ['class' => ['dfc-tabs-nav'], 'role' => 'tablist'],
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
      $form['tabs_wrapper']['panes'] = [
        '#type' => 'container',
        '#attributes' => ['class' => ['dfc-tab-panes']],
      ];
    }

    $facet_value_type = $preset->get('facet_value_type') ?: 'tid';
    $is_fresh = !$form_state->isProcessingInput();
    $user_input = $form_state->getUserInput();
    $levels = $preset->getLevels();
    $num_levels = count($levels);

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
          'class' => ['dfc-dropdowns-grid'],
        ],
      ];

      // Resolve dominant facet entity (new: dominant_facet_id; compat: dominant_field).
      $dominant_facet_id = $tab['dominant_facet_id'] ?? $tab['dominant_field'] ?? '';
      $dominant_alias   = '';
      $dominant_vocab   = '';
      $dominant_field_id = '';
      if ($dominant_facet_id && \Drupal::entityTypeManager()->hasDefinition('facets_facet')) {
        $dom_facet = \Drupal::entityTypeManager()->getStorage('facets_facet')->load($dominant_facet_id);
        if ($dom_facet) {
          $dominant_field_id = $dom_facet->getFieldIdentifier();
          $dominant_alias    = $dom_facet->getUrlAlias() ?: $dom_facet->id();
          $dominant_vocab    = $this->vocabFromFieldName($dominant_field_id) ?? '';
        }
      }

      // Resolve current values (POST → form state cache → URL params on fresh load).
      $dominant_val = $this->resolveFormValue(
        $form_state, $user_input,
        "tab_{$tab_idx}_dominant",
        $is_fresh, $dominant_alias, $facet_value_type, $dominant_vocab
      );

      $level_vals = [];
      for ($l = 0; $l < $num_levels; $l++) {
        $level_cfg = $this->resolveLevelConfig($preset, $l);
        $level_vals[$l] = $this->resolveFormValue(
          $form_state, $user_input,
          "tab_{$tab_idx}_level_" . ($l + 1),
          $is_fresh, $level_cfg['url_alias'], $facet_value_type, $level_cfg['vocabulary'] ?? ''
        );
      }

      // Reset downstream cascade levels when an upstream level is cleared.
      for ($l = 0; $l < $num_levels; $l++) {
        if ($l > 0 && empty($level_vals[$l - 1])) {
          for ($k = $l; $k < $num_levels; $k++) {
            $form_state->setValue("tab_{$tab_idx}_level_" . ($k + 1), '');
            $level_vals[$k] = NULL;
          }
          break;
        }
      }

      // 1. Dominant dropdown (or hidden injection when a term is locked).
      $locked_term = $tab['dominant_locked_term'] ?? '';
      $is_hidden   = !empty($tab['dominant_hidden']);

      if (!empty($tab['dropdowns']['dominant']['enabled']) && $dominant_facet_id) {
        if ($locked_term && $is_hidden) {
          // ── Hidden injection ──────────────────────────────────────────────
          // Browsers DO submit hidden inputs; submitForm() reads this value via
          // $form_state->getValue("tab_{$tab_idx}_dominant") unchanged.
          $pane_element['dropdowns_wrapper']["tab_{$tab_idx}_dominant"] = [
            '#type'  => 'hidden',
            '#value' => $locked_term,
          ];
        }
        else {
          // ── Visible dropdown (empty or pre-selected) ──────────────────────
          $dom_options = $dominant_vocab
            ? $this->loadVocabularyOptions($dominant_vocab)
            : [];

          // cascade_existing_only: filter dominant to terms with indexed content.
          if ($preset->get('cascade_existing_only') && !empty($dom_options) && !empty($dominant_field_id)) {
            $conditions = [];
            for ($l = 0; $l < $num_levels; $l++) {
              $pcfg = $this->resolveLevelConfig($preset, $l);
              if (!empty($level_vals[$l]) && !empty($pcfg['field_id'])) {
                $conditions[$pcfg['field_id']] = $level_vals[$l];
              }
            }
            $dom_options = $this->filterOptionsByIndex($preset, $dominant_field_id, $conditions, $dom_options);
          }

          // When a term is locked but visible, use it as the effective default
          // (user can still change to another option).
          $effective_default = ($locked_term && !$is_hidden) ? $locked_term : ($dominant_val ?? '');

          $pane_element['dropdowns_wrapper']["tab_{$tab_idx}_dominant"] = [
            '#type'          => 'select',
            '#title'         => $tab['label'],
            '#options'       => ['' => $this->t('— Select —')] + $dom_options,
            '#default_value' => $effective_default,
            '#validated'     => TRUE,
            '#ajax'          => [
              'callback' => '::updateDropdownsCallback',
              'wrapper'  => "dfc-tab-{$tab_idx}-dropdowns-wrapper",
              'event'    => 'change',
            ],
          ];
        }
      }

      // 2. Cascade levels.
      //
      // Dominant type filter: if the active dominant term belongs to a vocabulary
      // that is referenced by the level's vocabulary (e.g. car_types → field_car_type
      // on car_models), apply it as an extra condition so only relevant terms show.
      // Works for both locked/hidden dominants and user-selected visible ones.
      $effective_dominant_tid = $dominant_val ?? ($locked_term ?: NULL);
      // Pre-compute dominant → level type conditions once per tab.
      // Key: level vocabulary; value: [field => tid] or [].
      $dominant_type_conditions_cache = [];

      for ($l = 0; $l < $num_levels; $l++) {
        $level_key = 'level_' . ($l + 1);
        if (empty($tab['dropdowns'][$level_key]['enabled'])) {
          continue;
        }

        $level_cfg = $this->resolveLevelConfig($preset, $l);
        $level_vocab = $level_cfg['vocabulary'] ?? '';
        $level_options = [];
        $level_enabled = FALSE;

        // Compute type conditions for this level's vocabulary.
        // discoverReferenceField(level_vocab, dominant_vocab) finds the field
        // on level_vocab terms that points to dominant_vocab (e.g. field_car_type).
        $type_conditions = [];
        if (!empty($effective_dominant_tid) && !empty($dominant_vocab) && !empty($level_vocab)) {
          $cache_key_tc = $level_vocab . '|' . $dominant_vocab;
          if (!isset($dominant_type_conditions_cache[$cache_key_tc])) {
            $type_ref = $this->discoverReferenceField($level_vocab, $dominant_vocab);
            $dominant_type_conditions_cache[$cache_key_tc] = $type_ref ? [$type_ref => $effective_dominant_tid] : [];
          }
          $type_conditions = $dominant_type_conditions_cache[$cache_key_tc];
        }

        if ($l === 0) {
          $level_options = $this->loadVocabularyOptions($level_vocab, '', NULL, $type_conditions);
          $level_enabled = TRUE;
        }
        elseif (!empty($level_vals[$l - 1])) {
          $level_options = $this->loadVocabularyOptions(
            $level_vocab,
            $level_cfg['reference_field'] ?? '',
            $level_vals[$l - 1],
            $type_conditions
          );
          $level_enabled = TRUE;
        }

        // cascade_existing_only: filter to terms that exist in the SA index,
        // applying all active parent cascade values + the active dominant value.
        if ($level_enabled && $preset->get('cascade_existing_only') && !empty($level_options)) {
          $conditions = [];
          for ($p = 0; $p < $l; $p++) {
            $pcfg = $this->resolveLevelConfig($preset, $p);
            if (!empty($level_vals[$p]) && !empty($pcfg['field_id'])) {
              $conditions[$pcfg['field_id']] = $level_vals[$p];
            }
          }
          if (!empty($dominant_val) && !empty($dominant_field_id)) {
            $conditions[$dominant_field_id] = $dominant_val;
          }
          $level_options = $this->filterOptionsByIndex($preset, $level_cfg['field_id'], $conditions, $level_options);
        }

        $pane_element['dropdowns_wrapper']["tab_{$tab_idx}_level_" . ($l + 1)] = [
          '#type' => 'select',
          '#title' => $levels[$l]['label'] ?: $this->t('Level @n', ['@n' => $l + 1]),
          '#options' => ['' => $this->t('— Select —')] + $level_options,
          '#default_value' => $level_vals[$l] ?? '',
          '#disabled' => !$level_enabled,
          '#validated' => TRUE,
        ];

        if ($l < $num_levels - 1) {
          $pane_element['dropdowns_wrapper']["tab_{$tab_idx}_level_" . ($l + 1)]['#ajax'] = [
            'callback' => '::updateDropdownsCallback',
            'wrapper' => "dfc-tab-{$tab_idx}-dropdowns-wrapper",
            'event' => 'change',
          ];
        }
      }

      if ($has_multiple_tabs) {
        $form['tabs_wrapper']['panes'][$tab_id . '_pane'] = $pane_element;
      }
      else {
        $form[$tab_id . '_pane'] = $pane_element;
      }
    }

    if ($has_multiple_tabs) {
      $form['#attached']['library'][] = 'dynamic_facet_cascade/tabs';
    }

    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Search'),
    ];

    return $form;
  }

  /**
   * AJAX callback — returns the dropdowns_wrapper for the triggering tab.
   */
  public function updateDropdownsCallback(array &$form, FormStateInterface $form_state) {
    $triggering = $form_state->getTriggeringElement();
    if ($triggering && isset($triggering['#name'])) {
      if (preg_match('/^tab_(\d+)_/', $triggering['#name'], $m)) {
        $ti = $m[1];
        if (isset($form['tabs_wrapper']['panes']['tab_' . $ti . '_pane']['dropdowns_wrapper'])) {
          return $form['tabs_wrapper']['panes']['tab_' . $ti . '_pane']['dropdowns_wrapper'];
        }
        if (isset($form['tab_' . $ti . '_pane']['dropdowns_wrapper'])) {
          return $form['tab_' . $ti . '_pane']['dropdowns_wrapper'];
        }
      }
    }
    return $form;
  }

  // ---------------------------------------------------------------------------
  // Runtime derivation helpers
  // ---------------------------------------------------------------------------

  /**
   * Resolves view_id and display_id from a view page path.
   * Kept for use in filterOptionsByIndex(); not needed for URL building.
   */
  protected function getViewFromPath(string $path): array {
    if (isset($this->viewCache[$path])) {
      return $this->viewCache[$path];
    }
    $result = ['view_id' => '', 'display_id' => ''];
    $views = \Drupal::entityTypeManager()->getStorage('view')->loadMultiple();
    foreach ($views as $view) {
      foreach ($view->get('display') as $did => $display) {
        if (!empty($display['display_options']['path'])) {
          $p = '/' . ltrim($display['display_options']['path'], '/');
          if ($p === $path) {
            $result = ['view_id' => $view->id(), 'display_id' => $did];
            break 2;
          }
        }
      }
    }
    $this->viewCache[$path] = $result;
    return $result;
  }

  /**
   * Resolves the taxonomy vocabulary for a given SA index field ID.
   *
   * Walks the entity field manager to find an entity_reference field pointing
   * to taxonomy_term, then returns the first target bundle (vocabulary).
   */
  protected function getVocabularyFromIndexField(string $view_id, string $display_id, string $field_id): ?string {
    // Load the index.
    $views = \Drupal::entityTypeManager()->getStorage('view')->loadMultiple();
    $index = NULL;
    foreach ($views as $view) {
      if ($view->id() !== $view_id) {
        continue;
      }
      $base = (string) $view->get('base_table');
      if (str_starts_with($base, 'search_api_index_')) {
        $index_id = substr($base, strlen('search_api_index_'));
        $index = \Drupal::entityTypeManager()->getStorage('search_api_index')->load($index_id);
      }
      break;
    }
    if (!$index || !$index->getField($field_id)) {
      return NULL;
    }

    $prop_path = $index->getField($field_id)->getPropertyPath();
    return $this->vocabFromFieldName($prop_path);
  }

  /**
   * Helper: vocabulary from a field property path / field name.
   */
  protected function vocabFromFieldName(string $field_name): ?string {
    $field_manager = \Drupal::service('entity_field.manager');
    // getFieldMap() returns [entity_type => [field_name => ['type' => ..., 'bundles' => [...]]]]
    $all_fields = $field_manager->getFieldMap();
    foreach ($all_fields as $entity_type => $fields) {
      if (!isset($fields[$field_name])) {
        continue;
      }
      foreach (array_keys($fields[$field_name]['bundles']) as $bundle) {
        try {
          $definitions = $field_manager->getFieldDefinitions($entity_type, $bundle);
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
        $bundles = $settings['handler_settings']['target_bundles'] ?? [];
        if (!empty($bundles)) {
          return reset($bundles);
        }
      }
    }
    return NULL;
  }

  /**
   * Finds the entity_reference field on $child_vocab terms that points to $parent_vocab.
   */
  protected function discoverReferenceField(string $child_vocab, string $parent_vocab): ?string {
    if (empty($child_vocab) || empty($parent_vocab)) {
      return NULL;
    }
    $field_manager = \Drupal::service('entity_field.manager');
    try {
      $definitions = $field_manager->getFieldDefinitions('taxonomy_term', $child_vocab);
    }
    catch (\Exception $e) {
      return NULL;
    }
    foreach ($definitions as $field_name => $def) {
      if ($def->getType() !== 'entity_reference') {
        continue;
      }
      $settings = $def->getSettings();
      if (($settings['target_type'] ?? '') !== 'taxonomy_term') {
        continue;
      }
      $bundles = $settings['handler_settings']['target_bundles'] ?? [];
      if (in_array($parent_vocab, $bundles, TRUE)) {
        return $field_name;
      }
    }
    return NULL;
  }

  /**
   * Returns cached resolved config for a cascade level.
   *
   * Returns ['vocabulary' => ..., 'reference_field' => ..., 'url_alias' => ...]
   */
  protected function resolveLevelConfig(\Drupal\dynamic_facet_cascade\Entity\DynamicFacetCascadePreset $preset, int $level_idx): array {
    $cache_key = $preset->id() . ':' . $level_idx;
    if (isset($this->levelConfigCache[$cache_key])) {
      return $this->levelConfigCache[$cache_key];
    }

    $levels = $preset->getLevels();
    $level = $levels[$level_idx] ?? [];

    // Backward-compat: old format already has vocabulary/reference_field.
    if (!empty($level['vocabulary'])) {
      $result = [
        'vocabulary'      => $level['vocabulary'],
        'reference_field' => $level['reference_field'] ?? '',
        'url_alias'       => !empty($level['facet_key']) ? $this->parseAliasFromKey($level['facet_key']) : ($level['index_field'] ?? $level['vocabulary']),
        'field_id'        => $level['index_field'] ?? '',
      ];
      $this->levelConfigCache[$cache_key] = $result;
      return $result;
    }

    // New format: resolve everything from the Facets entity.
    $facet_id = $level['facet_id'] ?? $level['index_field'] ?? '';
    $vocabulary = NULL;
    $url_alias = '';
    $field_id = '';

    if ($facet_id && \Drupal::entityTypeManager()->hasDefinition('facets_facet')) {
      $facet = \Drupal::entityTypeManager()->getStorage('facets_facet')->load($facet_id);
      if ($facet) {
        $field_id = $facet->getFieldIdentifier();
        $url_alias = $facet->getUrlAlias() ?: $facet->id();
        $vocabulary = $this->vocabFromFieldName($field_id);
      }
    }

    // Backward-compat: old format stored vocabulary directly.
    if (!$vocabulary && !empty($level['vocabulary'])) {
      $vocabulary = $level['vocabulary'];
      $url_alias = $this->parseAliasFromKey($level['facet_key'] ?? '');
    }

    // Auto-discover the entity reference field that links this level's vocabulary
    // to the previous level's vocabulary.
    $reference_field = '';
    if ($level_idx > 0 && $vocabulary) {
      $parent_cfg = $this->resolveLevelConfig($preset, $level_idx - 1);
      $parent_vocab = $parent_cfg['vocabulary'] ?? '';
      if ($parent_vocab) {
        $reference_field = $this->discoverReferenceField($vocabulary, $parent_vocab) ?? '';
      }
    }

    $result = [
      'vocabulary'      => $vocabulary ?? '',
      'reference_field' => $reference_field,
      'url_alias'       => $url_alias,
      'field_id'        => $field_id,
    ];
    $this->levelConfigCache[$cache_key] = $result;
    return $result;
  }

  /**
   * Extracts the facet alias from a legacy facet_key string like 'f[0]=brand'.
   */
  protected function parseAliasFromKey(string $facet_key): string {
    if (strpos($facet_key, '=') !== FALSE) {
      return explode('=', $facet_key, 2)[1];
    }
    return $facet_key;
  }

  // ---------------------------------------------------------------------------
  // Taxonomy option loading
  // ---------------------------------------------------------------------------

  /**
   * Loads select options for a taxonomy vocabulary.
   *
   * When $reference_field and $parent_tid are both provided, loads only terms
   * that have $reference_field pointing to $parent_tid (entity_reference mode).
   * Otherwise loads root-level terms (hierarchical or flat vocabulary).
   */
  /**
   * @param string   $vocabulary       Vocabulary machine name.
   * @param string   $reference_field  Field on the terms that links to parent level.
   * @param mixed    $parent_tid       TID to filter by via $reference_field.
   * @param array    $extra_conditions Additional field => value conditions applied to the
   *                                   term query (e.g. ['field_car_type' => $pickup_tid]).
   *                                   Only used when loading via entity query (not loadTree).
   */
  protected function loadVocabularyOptions(string $vocabulary, string $reference_field = '', $parent_tid = NULL, array $extra_conditions = []): array {
    if (empty($vocabulary)) {
      return [];
    }
    $term_storage = \Drupal::entityTypeManager()->getStorage('taxonomy_term');
    $options = [];

    // Use entity query when we have a parent reference or extra conditions to apply.
    if ((!empty($reference_field) && $parent_tid !== NULL) || !empty($extra_conditions)) {
      $query = $term_storage->getQuery();
      $query->accessCheck(FALSE);
      $query->condition('vid', $vocabulary);
      if (!empty($reference_field) && $parent_tid !== NULL) {
        $query->condition($reference_field, $parent_tid);
      }
      foreach ($extra_conditions as $field => $value) {
        if (!empty($value)) {
          $query->condition($field, $value);
        }
      }
      $tids = $query->execute();
      if (!empty($tids)) {
        foreach ($term_storage->loadMultiple($tids) as $term) {
          $options[$term->id()] = $term->label();
        }
        asort($options);
      }
    }
    else {
      foreach ($term_storage->loadTree($vocabulary, 0, 1) as $term) {
        $options[$term->tid] = $term->name;
      }
    }
    return $options;
  }

  /**
   * Filters $options to only terms present in the Search API index.
   *
   * Uses the Search API facets API to find which TIDs have indexed content.
   */
  /**
   * Loads the Search API index for a preset's configured view.
   */
  protected function getIndexForPreset(\Drupal\dynamic_facet_cascade\Entity\DynamicFacetCascadePreset $preset): ?\Drupal\search_api\IndexInterface {
    $view_info = $this->getViewFromPath($preset->get('search_view_path') ?? '');
    if (empty($view_info['view_id'])) {
      return NULL;
    }
    $view = \Drupal::entityTypeManager()->getStorage('view')->load($view_info['view_id']);
    if (!$view) {
      return NULL;
    }
    $base = (string) $view->get('base_table');
    if (!str_starts_with($base, 'search_api_index_')) {
      return NULL;
    }
    return \Drupal::entityTypeManager()
      ->getStorage('search_api_index')
      ->load(substr($base, strlen('search_api_index_')));
  }

  /**
   * Filters vocabulary term options to only those with indexed content.
   *
   * Runs a zero-result SA facets query against the preset's index. Any
   * conditions supplied (field_id => active_tid) are applied before the facet
   * is requested, so results reflect the intersection of all active selections.
   *
   * Called for:
   *  - Each enabled cascade level (conditions = active parents + active dominant)
   *  - The dominant dropdown (conditions = active cascade level values)
   *
   * @param \Drupal\dynamic_facet_cascade\Entity\DynamicFacetCascadePreset $preset
   * @param string $target_field_id
   *   SA index field to request facets for (e.g. 'field_brand').
   * @param array $conditions
   *   Active filter conditions keyed by SA field ID (e.g. ['field_year' => '3']).
   * @param array $options
   *   Current select options [tid => label] to filter down.
   *
   * @return array
   *   Filtered options. Falls back to $options on any error.
   */
  protected function filterOptionsByIndex(
    \Drupal\dynamic_facet_cascade\Entity\DynamicFacetCascadePreset $preset,
    string $target_field_id,
    array $conditions,
    array $options
  ): array {
    if (empty($target_field_id) || empty($options)) {
      return $options;
    }

    $index = $this->getIndexForPreset($preset);
    if (!$index || !$index->getField($target_field_id)) {
      return $options;
    }

    try {
      $query = $index->query();
      $query->range(0, 0);

      // Filter to published content if the index tracks status.
      if ($index->getField('status')) {
        $query->addCondition('status', 1);
      }

      // Apply all supplied parent/sibling conditions.
      foreach ($conditions as $field_id => $value) {
        if (!empty($value) && $index->getField($field_id)) {
          $query->addCondition($field_id, $value);
        }
      }

      // Request facets for the target field so we know which TIDs exist.
      $query->setOption('search_api_facets', [
        $target_field_id => [
          'field'    => $target_field_id,
          'limit'    => -1,
          'operator' => 'and',
          'min_count' => 1,
          'missing'  => FALSE,
        ],
      ]);

      $results   = $query->execute();
      $facet_data = $results->getExtraData('search_api_facets', [])[$target_field_id] ?? [];

      // Solr returns filter values wrapped in quotes ("69"); strip them.
      $allowed = [];
      foreach ($facet_data as $fv) {
        $val = trim($fv['filter'], '"');
        if ($val !== '') {
          $allowed[] = $val;
        }
      }

      $filtered = [];
      foreach ($options as $tid => $name) {
        if (in_array((string) $tid, $allowed, TRUE)) {
          $filtered[$tid] = $name;
        }
      }
      return $filtered;
    }
    catch (\Exception $e) {
      \Drupal::logger('dynamic_facet_cascade')->error(
        'cascade_existing_only query failed: @msg',
        ['@msg' => $e->getMessage()]
      );
      return $options;
    }
  }

  // ---------------------------------------------------------------------------
  // Value resolution helpers (POST → form state → URL params)
  // ---------------------------------------------------------------------------

  /**
   * Resolves a form field value from the best available source.
   *
   * Priority: current POST input → cached form state → URL query params (fresh).
   */
  protected function resolveFormValue(
    FormStateInterface $form_state,
    array $user_input,
    string $form_key,
    bool $is_fresh,
    string $url_alias,
    string $facet_value_type,
    string $vocabulary
  ): ?string {
    if (array_key_exists($form_key, $user_input)) {
      $raw = $user_input[$form_key];
      return ($raw !== NULL && $raw !== '') ? (string) $raw : NULL;
    }
    $val = $form_state->getValue($form_key);
    if ($val !== NULL && $val !== '') {
      return (string) $val;
    }
    if ($is_fresh && $url_alias !== '') {
      return $this->getValueFromUrl($url_alias, $facet_value_type, $vocabulary);
    }
    return NULL;
  }

  /**
   * Reads a facet value from the current URL query string using the URL alias.
   *
   * Looks for "alias:value" inside the f[] array parameter.
   */
  protected function getValueFromUrl(string $url_alias, string $facet_value_type, string $vocabulary): ?string {
    if (empty($url_alias)) {
      return NULL;
    }
    $query = \Drupal::request()->query->all();
    $prefix = $url_alias . ':';
    foreach ((array) ($query['f'] ?? []) as $fv) {
      if (strpos($fv, $prefix) === 0) {
        return $this->urlValueToTid(substr($fv, strlen($prefix)), $facet_value_type, $vocabulary);
      }
    }
    // Also handle simple key=value format for backward compat.
    $raw = $query[$url_alias] ?? NULL;
    if ($raw !== NULL && $raw !== '') {
      return $this->urlValueToTid((string) $raw, $facet_value_type, $vocabulary);
    }
    return NULL;
  }

  /**
   * Converts a raw URL value to a taxonomy term ID string.
   */
  protected function urlValueToTid(string $raw, string $facet_value_type, string $vocabulary): ?string {
    if ($raw === '') {
      return NULL;
    }
    if ($facet_value_type === 'tid') {
      return is_numeric($raw) ? $raw : NULL;
    }
    if (!empty($vocabulary)) {
      foreach (\Drupal::entityTypeManager()->getStorage('taxonomy_term')->loadTree($vocabulary, 0) as $term) {
        $compare = $facet_value_type === 'slug'
          ? Html::cleanCssIdentifier(strtolower($term->name))
          : $term->name;
        if ($compare === $raw) {
          return (string) $term->tid;
        }
      }
    }
    return NULL;
  }

  // ---------------------------------------------------------------------------
  // Form submit
  // ---------------------------------------------------------------------------

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    $preset_id = $form_state->get('preset_id');
    if (!$preset_id) {
      return;
    }
    $preset = \Drupal::entityTypeManager()->getStorage('dynamic_facet_cascade_preset')->load($preset_id);
    if (!$preset) {
      return;
    }

    $search_path = $preset->get('search_view_path') ?: '/';
    $tabs = $preset->get('tabs') ?: [];
    $active_tab_val = $form_state->getValue('active_tab') ?: 'tab_0';
    $active_idx = preg_match('/^tab_(\d+)$/', $active_tab_val, $m) ? (int) $m[1] : 0;

    $tab = $tabs[$active_idx] ?? NULL;
    if (!$tab) {
      return;
    }

    $facet_value_type = $preset->get('facet_value_type') ?: 'tid';
    $query_f = [];
    $levels = $preset->getLevels();

    foreach ($tab['dropdowns'] ?? [] as $key => $settings) {
      if (empty($settings['enabled'])) {
        continue;
      }

      $form_key = "tab_{$active_idx}_{$key}";
      $val = $form_state->getValue($form_key);
      if (empty($val)) {
        continue;
      }

      // Convert TID to label/slug if the preset requests it.
      $final_val = $val;
      if ($facet_value_type !== 'tid') {
        $term = Term::load($val);
        if ($term) {
          $final_val = $facet_value_type === 'name'
            ? $term->label()
            : Html::cleanCssIdentifier(strtolower($term->label()));
        }
      }

      // Resolve the URL alias directly from the Facets entity for this dropdown.
      $alias = '';
      if ($key === 'dominant') {
        $facet_id = $tab['dominant_facet_id'] ?? $tab['dominant_field'] ?? '';
      }
      elseif (preg_match('/^level_(\d+)$/', $key, $m)) {
        $level_idx = (int) $m[1] - 1;
        $facet_id = $levels[$level_idx]['facet_id'] ?? $levels[$level_idx]['index_field'] ?? '';
      }
      else {
        continue;
      }

      if (!empty($facet_id) && \Drupal::entityTypeManager()->hasDefinition('facets_facet')) {
        $facet_entity = \Drupal::entityTypeManager()->getStorage('facets_facet')->load($facet_id);
        if ($facet_entity) {
          $alias = $facet_entity->getUrlAlias() ?: $facet_entity->id();
        }
      }

      if ($alias !== '') {
        $query_f[] = "$alias:$final_val";
      }
    }

    $query = [];
    if (!empty($query_f)) {
      $query['f'] = $query_f;
    }

    $url = strpos($search_path, 'http') === 0
      ? Url::fromUri($search_path, ['query' => $query])
      : Url::fromUserInput($search_path, ['query' => $query]);

    $form_state->setRedirectUrl($url);
  }

}
