<?php

namespace Drupal\dynamic_facet_cascade\Form;

use Drupal\search_api\IndexInterface;
use Drupal\dynamic_facet_cascade\Entity\DynamicFacetCascadePreset;
use Drupal\Component\Utility\Html;
use Drupal\Core\Entity\EntityFieldManagerInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Frontend search form rendered by the DynamicFacetCascadeBlock.
 *
 * Renders a set of cascading AJAX select dropdowns driven by a preset config
 * entity. On submit, converts selections to facet URL parameters and redirects
 * to the configured Search API view.
 *
 * Cascade mechanics (taxonomy-based mode, cascade_existing_only = FALSE):
 *   Level 1 options → all root terms in vocabulary_1
 *   Level 2 options → terms in vocabulary_2 WHERE field_brand = $level_1_tid
 *   Level 3 options → terms in vocabulary_3 WHERE field_model = $level_2_tid
 *
 * The inter-level reference field (e.g. field_brand, field_model) is
 * auto-discovered from Drupal's field definitions — it is never stored in
 * the preset config.
 *
 * Cascade mechanics (content-based mode, cascade_existing_only = TRUE):
 *   Same as above, but each level is additionally filtered via a Search API
 *   facets query to only show terms that have indexed published content.
 */
class DynamicFacetCascadeForm extends FormBase {

  /**
   * Per-request cache for resolved level configs.
   *
   * Holds vocabulary, reference_field, url_alias and field_id, keyed by
   * "$preset_id:$level_index". Avoids redundant Facets entity loads and
   * field manager traversals within a single page request when the form
   * rebuilds via AJAX.
   *
   * @var array
   */
  protected array $levelConfigCache = [];

  /**
   * Per-request cache for resolved view info (view_id, display_id).
   *
   * Keyed by the view page path string.
   *
   * @var array
   */
  protected array $viewCache = [];

  /**
   * The entity type manager.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected EntityTypeManagerInterface $entityTypeManager;

  /**
   * The entity field manager.
   *
   * @var \Drupal\Core\Entity\EntityFieldManagerInterface
   */
  protected EntityFieldManagerInterface $entityFieldManager;

  /**
   * Constructs a DynamicFacetCascadeForm object.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entity_type_manager
   *   The entity type manager, used to load presets, facets and terms.
   * @param \Drupal\Core\Entity\EntityFieldManagerInterface $entity_field_manager
   *   The entity field manager, used to discover term reference fields.
   * @param \Symfony\Component\HttpFoundation\RequestStack $request_stack
   *   The request stack, used to read facet values from the current URL.
   */
  public function __construct(EntityTypeManagerInterface $entity_type_manager, EntityFieldManagerInterface $entity_field_manager, RequestStack $request_stack) {
    $this->entityTypeManager = $entity_type_manager;
    $this->entityFieldManager = $entity_field_manager;
    $this->requestStack = $request_stack;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    return new static(
      $container->get('entity_type.manager'),
      $container->get('entity_field.manager'),
      $container->get('request_stack')
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId() {
    return 'dynamic_facet_cascade_form';
  }

  /**
   * {@inheritdoc}
   *
   * @param array $form
   *   An associative array containing the structure of the form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current state of the form.
   * @param string|null $preset_id
   *   Machine name of the DynamicFacetCascadePreset config entity to render.
   *   Passed by DynamicFacetCascadeBlock; also stored in form state so AJAX
   *   rebuilds can retrieve it without a URL argument.
   */
  public function buildForm(array $form, FormStateInterface $form_state, $preset_id = NULL) {
    // Store preset_id in form state on the first build so AJAX rebuilds
    // (which don't receive the $preset_id argument) can still load the preset.
    if ($preset_id) {
      $form_state->set('preset_id', $preset_id);
    }
    else {
      $preset_id = $form_state->get('preset_id');
    }

    $preset = NULL;
    if ($preset_id) {
      $preset = $this->entityTypeManager->getStorage('dynamic_facet_cascade_preset')->load($preset_id);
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

    // Track which tab is active — updated client-side via the hidden input and
    // the tabs.js library when the user clicks a tab button.
    $active_tab_val = $form_state->getValue('active_tab') ?: 'tab_0';
    $has_multiple_tabs = count($tabs) > 1;

    // Only render tab nav + panes wrapper when there is more than one tab;
    // a single-tab preset renders the dropdowns directly on the form element.
    if ($has_multiple_tabs) {
      $form['tabs_wrapper'] = [
        '#type' => 'container',
        '#attributes' => ['class' => ['dfc-tabs-wrapper']],
      ];
      // Hidden input keeps the active tab ID across AJAX rebuilds and
      // form submit.
      $form['tabs_wrapper']['active_tab'] = [
        '#type' => 'hidden',
        '#default_value' => $active_tab_val,
        '#attributes' => ['class' => ['dfc-active-tab-input']],
      ];
      // Tab nav buttons — purely presentational; tabs.js sets the hidden input.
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
            // type=button prevents accidental form submission on click.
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
    // $is_fresh is TRUE on the initial page load (no POST data). Used to
    // pre-populate dropdowns from URL parameters when the user arrives from
    // a faceted search result or external link.
    $is_fresh = !$form_state->isProcessingInput();
    $user_input = $form_state->getUserInput();
    $levels = $preset->getLevels();
    $num_levels = count($levels);

    // Build each tab pane independently. Tabs share the same cascade level
    // definitions but each has its own dominant facet and dropdown state.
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
      // The dropdowns_wrapper is the AJAX replace target —
      // updateDropdownsCallback returns only this container so only the
      // dropdowns re-render on change, not the entire form.
      $pane_element['dropdowns_wrapper'] = [
        '#type' => 'container',
        '#attributes' => [
          'id' => "dfc-tab-{$tab_idx}-dropdowns-wrapper",
          'class' => ['dfc-dropdowns-grid'],
        ],
      ];

      // ── Resolve dominant facet ───────────────────────────────────────
      // Supports both the current key (dominant_facet_id) and the legacy key
      // (dominant_field) so old presets don't crash after a module upgrade.
      $dominant_facet_id = $tab['dominant_facet_id'] ?? $tab['dominant_field'] ?? '';
      $dominant_alias    = '';
      $dominant_vocab    = '';
      $dominant_field_id = '';
      if ($dominant_facet_id && $this->entityTypeManager->hasDefinition('facets_facet')) {
        $dom_facet = $this->entityTypeManager->getStorage('facets_facet')->load($dominant_facet_id);
        if ($dom_facet) {
          // field_id used for Search API conditions; alias used for URL params.
          $dominant_field_id = $dom_facet->getFieldIdentifier();
          $dominant_alias    = $dom_facet->getUrlAlias() ?: $dom_facet->id();
          // Derive vocabulary from the field so we can load term options.
          $dominant_vocab = $this->vocabFromFieldName($dominant_field_id) ?? '';
        }
      }

      // ── Resolve current values from input / form state / URL ────────
      // Priority: POST user input → form state cache → URL params (fresh).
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

      // ── Reset downstream levels when a parent is cleared ───────────────────
      // If level N is empty, levels N+1…end must also be emptied so users don't
      // submit orphaned downstream selections (e.g. a Model without a Make).
      for ($l = 0; $l < $num_levels; $l++) {
        if ($l > 0 && empty($level_vals[$l - 1])) {
          for ($k = $l; $k < $num_levels; $k++) {
            $form_state->setValue("tab_{$tab_idx}_level_" . ($k + 1), '');
            $level_vals[$k] = NULL;
          }
          break;
        }
      }

      // ── 1. Dominant dropdown (or hidden injection) ─────────────────────────
      $locked_term = $tab['dominant_locked_term'] ?? '';
      $is_hidden   = !empty($tab['dominant_hidden']);

      if (!empty($tab['dropdowns']['dominant']['enabled']) && $dominant_facet_id) {
        if ($locked_term && $is_hidden) {
          // Hidden mode: browsers submit hidden inputs, so submitForm() reads
          // this value via $form_state->getValue("tab_{$tab_idx}_dominant")
          // without any special handling. The user never sees or touches it.
          $pane_element['dropdowns_wrapper']["tab_{$tab_idx}_dominant"] = [
            '#type'  => 'hidden',
            '#value' => $locked_term,
          ];
        }
        else {
          // Visible dropdown — open or pre-selected.
          $dom_options = $dominant_vocab
            ? $this->loadVocabularyOptions($dominant_vocab)
            : [];

          // cascade_existing_only: filter dominant options to terms that have
          // indexed content, applying any currently active cascade level values
          // as conditions so the dominant reflects the current cascade context.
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

          // When locked but visible, the locked term acts as a default
          // that the user is free to override — it is NOT injected
          // silently in this mode.
          $effective_default = ($locked_term && !$is_hidden) ? $locked_term : ($dominant_val ?? '');

          $pane_element['dropdowns_wrapper']["tab_{$tab_idx}_dominant"] = [
            '#type'          => 'select',
            '#title'         => $tab['label'],
            '#options'       => ['' => $this->t('— Select —')] + $dom_options,
            '#default_value' => $effective_default,
            '#ajax'          => [
              'callback' => '::updateDropdownsCallback',
              'wrapper'  => "dfc-tab-{$tab_idx}-dropdowns-wrapper",
              'event'    => 'change',
            ],
          ];
        }
      }

      // ── 2. Cascade level dropdowns ─────────────────────────────────────────
      //
      // Each level's options depend on the selection in the previous level.
      // The dominant can additionally act as a "type" filter when its
      // vocabulary is referenced by the level vocabulary (e.g. car_types →
      // field_car_type on car_models). This allows a "By Type" tab to
      // restrict cascade options to only brands/models that match the
      // selected type.
      //
      // The type filter is detected automatically via discoverReferenceField();
      // no explicit configuration is needed.
      // Dominant TID to use for type filtering — works for both locked/hidden
      // and user-selected visible dominants.
      $effective_dominant_tid = $dominant_val ?? ($locked_term ?: NULL);

      // Cache for type conditions keyed by "$level_vocab|$dominant_vocab" so we
      // only call discoverReferenceField() once per unique vocabulary pair.
      $dominant_type_conditions_cache = [];

      for ($l = 0; $l < $num_levels; $l++) {
        $level_key = 'level_' . ($l + 1);
        if (empty($tab['dropdowns'][$level_key]['enabled'])) {
          continue;
        }

        $level_cfg     = $this->resolveLevelConfig($preset, $l);
        $level_vocab   = $level_cfg['vocabulary'] ?? '';
        $level_options = [];
        $level_enabled = FALSE;

        // Discover whether the dominant vocabulary is referenced by this
        // level's vocabulary. E.g. car_models has field_car_type →
        // car_types, so when the dominant is car_types we can filter
        // models by selected type.
        $type_conditions = [];
        if (!empty($effective_dominant_tid) && !empty($dominant_vocab) && !empty($level_vocab)) {
          $cache_key_tc = $level_vocab . '|' . $dominant_vocab;
          if (!isset($dominant_type_conditions_cache[$cache_key_tc])) {
            $type_ref = $this->discoverReferenceField($level_vocab, $dominant_vocab);
            $dominant_type_conditions_cache[$cache_key_tc] = $type_ref
              ? [$type_ref => $effective_dominant_tid]
              : [];
          }
          $type_conditions = $dominant_type_conditions_cache[$cache_key_tc];
        }

        if ($l === 0) {
          // Level 1 is always enabled; no parent to filter by, but type
          // conditions from the dominant still apply if discovered.
          $level_options = $this->loadVocabularyOptions($level_vocab, '', NULL, $type_conditions);
          $level_enabled = TRUE;
        }
        elseif (!empty($level_vals[$l - 1])) {
          // Level N is enabled only when level N-1 has a selection.
          // reference_field is the entity_reference field on this level's
          // vocabulary pointing to the parent vocabulary (e.g. field_brand).
          $level_options = $this->loadVocabularyOptions(
            $level_vocab,
            $level_cfg['reference_field'] ?? '',
            $level_vals[$l - 1],
            $type_conditions
          );
          $level_enabled = TRUE;
        }

        // cascade_existing_only: apply a Search API facets query to filter
        // down to only terms that have actual indexed content given the
        // current selections. Conditions include all active parent levels
        // plus the dominant.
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
          '#type'          => 'select',
          '#title'         => $levels[$l]['label'] ?: $this->t('Level @n', ['@n' => $l + 1]),
          '#options'       => ['' => $this->t('— Select —')] + $level_options,
          '#default_value' => $level_vals[$l] ?? '',
          '#disabled'      => !$level_enabled,
        ];

        // All levels except the last trigger an AJAX rebuild so the next level
        // immediately reflects the new parent selection.
        if ($l < $num_levels - 1) {
          $pane_element['dropdowns_wrapper']["tab_{$tab_idx}_level_" . ($l + 1)]['#ajax'] = [
            'callback' => '::updateDropdownsCallback',
            'wrapper'  => "dfc-tab-{$tab_idx}-dropdowns-wrapper",
            'event'    => 'change',
          ];
        }
      }

      // Attach to the correct parent element depending on single- vs multi-tab.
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
      '#type'  => 'submit',
      '#value' => $this->t('Search'),
    ];

    return $form;
  }

  /**
   * AJAX callback returning the dropdowns_wrapper of the triggering tab.
   *
   * Only that tab's dropdowns re-render. The triggering element name always
   * follows the pattern "tab_{N}_{field_name}", so we extract N to find the
   * right pane.
   */
  public function updateDropdownsCallback(array &$form, FormStateInterface $form_state) {
    $triggering = $form_state->getTriggeringElement();
    if ($triggering && isset($triggering['#name'])) {
      if (preg_match('/^tab_(\d+)_/', $triggering['#name'], $m)) {
        $ti = $m[1];
        // Check multi-tab structure first, then single-tab fallback.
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
   * Resolves the Views view_id and display_id from a page path.
   *
   * Used by filterOptionsByIndex() to locate the Search API index backing the
   * configured view. Results are cached per request to avoid repeated entity
   * storage traversals.
   *
   * @param string $path
   *   The page path, e.g. "/search".
   *
   * @return array
   *   Array with 'view_id' and 'display_id' keys (empty strings if no
   *   matching view display was found).
   */
  protected function getViewFromPath(string $path): array {
    if (isset($this->viewCache[$path])) {
      return $this->viewCache[$path];
    }
    $result = ['view_id' => '', 'display_id' => ''];
    $views = $this->entityTypeManager->getStorage('view')->loadMultiple();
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
   * Resolves the taxonomy vocabulary for a given Search API index field ID.
   *
   * Walks the Views → Search API index chain to find the property path for the
   * field, then delegates to vocabFromFieldName().
   *
   * Not called in the hot path — used only when building the dominant options
   * in content-based mode.
   */
  protected function getVocabularyFromIndexField(string $view_id, string $display_id, string $field_id): ?string {
    $views = $this->entityTypeManager->getStorage('view')->loadMultiple();
    $index = NULL;
    foreach ($views as $view) {
      if ($view->id() !== $view_id) {
        continue;
      }
      $base = (string) $view->get('base_table');
      if (str_starts_with($base, 'search_api_index_')) {
        $index_id = substr($base, strlen('search_api_index_'));
        $index = $this->entityTypeManager->getStorage('search_api_index')->load($index_id);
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
   * Returns the taxonomy vocabulary machine name for an entity_reference field.
   *
   * Iterates all entity types and bundles using the field, then inspects the
   * field definition's target_type and target_bundles settings.
   *
   * @param string $field_name
   *   The field machine name, e.g. "field_brand".
   *
   * @return string|null
   *   The vocabulary machine name (e.g. "car_brands"), or NULL if the field
   *   is not a taxonomy term reference.
   */
  protected function vocabFromFieldName(string $field_name): ?string {
    $field_manager = $this->entityFieldManager;
    // getFieldMap() returns:
    // [entity_type => [field_name => ['type', 'bundles']]].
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
   * Finds the reference field on $child_vocab pointing to $parent_vocab.
   *
   * Used in two contexts:
   *  1. Auto-discovering the inter-level reference field (e.g. field_brand on
   *     car_models points to car_brands → used to filter Level 2 by Level 1).
   *  2. Detecting whether the dominant vocabulary is referenced by a level
   *     vocabulary (e.g. field_car_type on car_models → enables type
   *     filtering).
   *
   * @param string $child_vocab
   *   The child vocabulary machine name, e.g. "car_models".
   * @param string $parent_vocab
   *   The parent vocabulary machine name, e.g. "car_brands".
   *
   * @return string|null
   *   Field name (e.g. "field_brand") or NULL if not found.
   */
  protected function discoverReferenceField(string $child_vocab, string $parent_vocab): ?string {
    if (empty($child_vocab) || empty($parent_vocab)) {
      return NULL;
    }
    $field_manager = $this->entityFieldManager;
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
   * Returns the fully resolved config for a cascade level, cached per request.
   *
   * Resolves all runtime-derived details from the stored Facets entity ID:
   *   - vocabulary — the taxonomy vocabulary to query options from
   *   - reference_field — field on this vocabulary pointing to the parent
   *     vocabulary
   *   - url_alias — Facets URL alias used when building the redirect URL
   *   - field_id — Search API index field ID for content-based filtering.
   *
   * Supports two formats for backward compatibility:
   *   - New format: level stores only 'facet_id' → all details derived here
   *   - Old format: level stores 'vocabulary', 'reference_field', etc.
   *     directly.
   *
   * @return array
   *   Array with 'vocabulary', 'reference_field', 'url_alias' and 'field_id'
   *   keys.
   */
  protected function resolveLevelConfig(DynamicFacetCascadePreset $preset, int $level_idx): array {
    $cache_key = $preset->id() . ':' . $level_idx;
    if (isset($this->levelConfigCache[$cache_key])) {
      return $this->levelConfigCache[$cache_key];
    }

    $levels = $preset->getLevels();
    $level  = $levels[$level_idx] ?? [];

    // Old format: vocabulary and reference_field already stored — return as-is.
    // These presets still work; they just need a re-save to upgrade.
    if (!empty($level['vocabulary'])) {
      $result = [
        'vocabulary'      => $level['vocabulary'],
        'reference_field' => $level['reference_field'] ?? '',
        'url_alias'       => !empty($level['facet_key'])
          ? $this->parseAliasFromKey($level['facet_key'])
          : ($level['index_field'] ?? $level['vocabulary']),
        'field_id'        => $level['index_field'] ?? '',
      ];
      $this->levelConfigCache[$cache_key] = $result;
      return $result;
    }

    // New format: derive everything from the Facets entity.
    $facet_id   = $level['facet_id'] ?? $level['index_field'] ?? '';
    $vocabulary = NULL;
    $url_alias  = '';
    $field_id   = '';

    if ($facet_id && $this->entityTypeManager->hasDefinition('facets_facet')) {
      $facet = $this->entityTypeManager->getStorage('facets_facet')->load($facet_id);
      if ($facet) {
        $field_id   = $facet->getFieldIdentifier();
        $url_alias  = $facet->getUrlAlias() ?: $facet->id();
        $vocabulary = $this->vocabFromFieldName($field_id);
      }
    }

    // Final compat fallback: old format may have stored vocabulary directly.
    if (!$vocabulary && !empty($level['vocabulary'])) {
      $vocabulary = $level['vocabulary'];
      $url_alias  = $this->parseAliasFromKey($level['facet_key'] ?? '');
    }

    // Auto-discover the entity reference field linking this level's vocabulary
    // to the previous level's vocabulary (e.g. field_brand on car_models).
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
   * Extracts the facet URL alias from a legacy facet_key string.
   *
   * Old presets stored the full query parameter pattern (e.g. "f[0]=brand");
   * we need just the alias portion after the "=" sign.
   *
   * @param string $facet_key
   *   The legacy facet key, e.g. "f[0]=brand" or "brand".
   *
   * @return string
   *   The alias portion, e.g. "brand".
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
   * Two query strategies:
   *
   * 1. Entity query (when $reference_field + $parent_tid are provided, or
   *    when $extra_conditions are given): runs an entity query with
   *    conditions so only matching terms are returned. Correct for
   *    hierarchical cascades and type filtering.
   *
   * 2. loadTree() (no parent or extra conditions): loads root-level terms
   *    (depth = 1). Correct for the top level of the cascade chain.
   *
   * @param string $vocabulary
   *   Vocabulary machine name.
   * @param string $reference_field
   *   Field linking this vocab to the parent vocab
   *   (e.g. "field_brand"). Empty for top level.
   * @param mixed $parent_tid
   *   TID to filter by via $reference_field.
   *   NULL for top level.
   * @param array $extra_conditions
   *   Additional field => value conditions to apply (e.g.
   *   ['field_car_type' => $type_tid] from the dominant type filter). Only
   *   applied when using entity query mode.
   *
   * @return array
   *   Options as [tid => label], sorted alphabetically.
   */
  protected function loadVocabularyOptions(string $vocabulary, string $reference_field = '', $parent_tid = NULL, array $extra_conditions = []): array {
    if (empty($vocabulary)) {
      return [];
    }
    $term_storage = $this->entityTypeManager->getStorage('taxonomy_term');
    $options = [];

    if ((!empty($reference_field) && $parent_tid !== NULL) || !empty($extra_conditions)) {
      // Entity query mode — needed when filtering by parent or by type.
      $query = $term_storage->getQuery();
      $query->accessCheck(TRUE);
      $query->condition('vid', $vocabulary);
      if (!empty($reference_field) && $parent_tid !== NULL) {
        // Matches any value when the reference field is multi-value.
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
      // loadTree() mode — efficient flat load for top-level (depth = 1).
      foreach ($term_storage->loadTree($vocabulary, 0, 1) as $term) {
        // loadTree() does not check access — skip unpublished terms.
        if (isset($term->status) && !(int) $term->status) {
          continue;
        }
        $options[$term->tid] = $term->name;
      }
    }
    return $options;
  }

  /**
   * Loads the Search API index associated with a preset's configured view.
   *
   * Resolves: preset → search_view_path → view entity → base_table →
   * "search_api_index_{id}" → index entity.
   *
   * @return \Drupal\search_api\IndexInterface|null
   *   The Search API index, or NULL if it could not be resolved.
   */
  protected function getIndexForPreset(DynamicFacetCascadePreset $preset): ?IndexInterface {
    $view_info = $this->getViewFromPath($preset->get('search_view_path') ?? '');
    if (empty($view_info['view_id'])) {
      return NULL;
    }
    $view = $this->entityTypeManager->getStorage('view')->load($view_info['view_id']);
    if (!$view) {
      return NULL;
    }
    $base = (string) $view->get('base_table');
    if (!str_starts_with($base, 'search_api_index_')) {
      return NULL;
    }
    return $this->entityTypeManager
      ->getStorage('search_api_index')
      ->load(substr($base, strlen('search_api_index_')));
  }

  /**
   * Filters vocabulary term options to only those with indexed content.
   *
   * Executes a zero-result Search API query (`range(0, 0)`) with facets
   * requested for $target_field_id. Any conditions in $conditions are applied
   * first so the facet counts reflect the currently active filter context.
   *
   * Solr returns facet filter values wrapped in quotes (e.g. `"42"`); these are
   * stripped before comparing against option TIDs.
   *
   * Falls back to the original $options array on any query exception so a
   * backend error never silently empties a dropdown.
   *
   * @param \Drupal\dynamic_facet_cascade\Entity\DynamicFacetCascadePreset $preset
   *   The preset config entity.
   * @param string $target_field_id
   *   SA index field to request facets for.
   * @param array $conditions
   *   Active filter conditions [field_id => tid].
   * @param array $options
   *   Current [tid => label] options to filter.
   *
   * @return array
   *   Filtered [tid => label] options.
   */
  protected function filterOptionsByIndex(
    DynamicFacetCascadePreset $preset,
    string $target_field_id,
    array $conditions,
    array $options,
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
      // Zero results — we only need facet counts, not actual documents.
      $query->range(0, 0);

      // Restrict to published content when the index tracks status.
      if ($index->getField('status')) {
        $query->addCondition('status', 1);
      }

      // Apply all active parent/sibling selections as query conditions.
      foreach ($conditions as $field_id => $value) {
        if (!empty($value) && $index->getField($field_id)) {
          $query->addCondition($field_id, $value);
        }
      }

      // Request facets for the target field — this is what tells us which
      // term IDs actually have content under the current conditions.
      $query->setOption('search_api_facets', [
        $target_field_id => [
          'field'    => $target_field_id,
      // Return all values, not just top N.
          'limit'    => -1,
          'operator' => 'and',
      // Only terms with ≥1 result.
          'min_count' => 1,
          'missing'  => FALSE,
        ],
      ]);

      $results    = $query->execute();
      $facet_data = $results->getExtraData('search_api_facets', [])[$target_field_id] ?? [];

      // Strip surrounding quotes that Solr adds to filter values.
      $allowed = [];
      foreach ($facet_data as $fv) {
        $val = trim($fv['filter'], '"');
        if ($val !== '') {
          $allowed[] = $val;
        }
      }

      // Keep only options whose TID appears in the index result set.
      $filtered = [];
      foreach ($options as $tid => $name) {
        if (in_array((string) $tid, $allowed, TRUE)) {
          $filtered[$tid] = $name;
        }
      }
      return $filtered;
    }
    catch (\Exception $e) {
      $this->getLogger('dynamic_facet_cascade')->error(
        'cascade_existing_only query failed: @msg',
        ['@msg' => $e->getMessage()]
      );
      // Fail open: return unfiltered options rather than showing an empty
      // dropdown.
      return $options;
    }
  }

  // ---------------------------------------------------------------------------
  // Value resolution helpers (POST → form state → URL params)
  // ---------------------------------------------------------------------------

  /**
   * Resolves a form field value from the best available source.
   *
   * Called for both the dominant and each cascade level on every buildForm()
   * invocation (initial load and every AJAX rebuild).
   *
   * Priority:
   *  1. Current POST user input — takes precedence during AJAX rebuilds.
   *  2. Cached form state value — preserves selections across AJAX rebuilds
   *     for fields not in the current POST payload.
   *  3. URL query parameters — only on the initial page load ($is_fresh = TRUE)
   *     so a user arriving from a faceted results page sees the dropdowns
   *     pre-populated to match the URL.
   *
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current state of the form.
   * @param array $user_input
   *   The raw user input from the form state.
   * @param string $form_key
   *   The form element key, e.g. "tab_0_level_1".
   * @param bool $is_fresh
   *   TRUE when no POST data exists (first render).
   * @param string $url_alias
   *   Facets URL alias (e.g. "brand") for URL lookup.
   * @param string $facet_value_type
   *   One of "tid", "name" or "slug" — controls URL→TID conversion.
   * @param string $vocabulary
   *   Vocabulary to search when converting URL values to TIDs.
   *
   * @return string|null
   *   The TID string if found, or NULL.
   */
  protected function resolveFormValue(
    FormStateInterface $form_state,
    array $user_input,
    string $form_key,
    bool $is_fresh,
    string $url_alias,
    string $facet_value_type,
    string $vocabulary,
  ): ?string {
    // Check POST input first — this reflects the user's current interaction.
    if (array_key_exists($form_key, $user_input)) {
      $raw = $user_input[$form_key];
      return ($raw !== NULL && $raw !== '') ? (string) $raw : NULL;
    }
    // Fall back to previously cached form state (survives AJAX rebuilds).
    $val = $form_state->getValue($form_key);
    if ($val !== NULL && $val !== '') {
      return (string) $val;
    }
    // On initial load, try to read from the current URL (e.g. arrived from
    // a search result page with facets already applied).
    if ($is_fresh && $url_alias !== '') {
      return $this->getValueFromUrl($url_alias, $facet_value_type, $vocabulary);
    }
    return NULL;
  }

  /**
   * Reads a facet value from the current URL query string.
   *
   * Looks for "alias:value" entries inside the `f[]` array parameter,
   * which is the standard Facets URL format. Also handles a simple
   * `?alias=value` fallback for backward compatibility with old URL shapes.
   *
   * @param string $url_alias
   *   The facet URL alias, e.g. "brand".
   * @param string $facet_value_type
   *   One of "tid", "name" or "slug".
   * @param string $vocabulary
   *   Used to resolve name/slug values to TIDs.
   *
   * @return string|null
   *   TID string or NULL if not found in URL.
   */
  protected function getValueFromUrl(string $url_alias, string $facet_value_type, string $vocabulary): ?string {
    if (empty($url_alias)) {
      return NULL;
    }
    $query  = $this->getRequest()->query->all();
    $prefix = $url_alias . ':';
    // Standard Facets format: f[]=brand:42 or f[]=brand:toyota.
    foreach ((array) ($query['f'] ?? []) as $fv) {
      if (strpos($fv, $prefix) === 0) {
        return $this->urlValueToTid(substr($fv, strlen($prefix)), $facet_value_type, $vocabulary);
      }
    }
    // Legacy fallback: ?brand=42.
    $raw = $query[$url_alias] ?? NULL;
    if ($raw !== NULL && $raw !== '') {
      return $this->urlValueToTid((string) $raw, $facet_value_type, $vocabulary);
    }
    return NULL;
  }

  /**
   * Converts a raw URL value to a taxonomy term ID string.
   *
   * TID mode: the raw value is already the TID — just validate it's numeric.
   * Name mode: load all terms in the vocabulary and find by exact name match.
   * Slug mode: same as name but compare against the CSS-cleaned lowercase name.
   *
   * @param string $raw
   *   Raw URL value (e.g. "42", "Toyota", "toyota").
   * @param string $facet_value_type
   *   One of "tid", "name" or "slug".
   * @param string $vocabulary
   *   Vocabulary to search for name/slug lookups.
   *
   * @return string|null
   *   TID string or NULL if no match.
   */
  protected function urlValueToTid(string $raw, string $facet_value_type, string $vocabulary): ?string {
    if ($raw === '') {
      return NULL;
    }
    if ($facet_value_type === 'tid') {
      return is_numeric($raw) ? $raw : NULL;
    }
    // Name/slug: walk all terms in the vocabulary to find a match.
    if (!empty($vocabulary)) {
      foreach ($this->entityTypeManager->getStorage('taxonomy_term')->loadTree($vocabulary, 0) as $term) {
        if (isset($term->status) && !(int) $term->status) {
          continue;
        }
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
   * Builds the redirect URL from the active tab's dropdown selections.
   *
   * For each enabled dropdown in the active tab:
   *  1. Read the selected TID from form state.
   *  2. Convert to the preset's facet_value_type (tid / name / slug).
   *  3. Look up the Facets entity to get its URL alias.
   *  4. Append "alias:value" to the f[] query parameter array.
   *
   * The resulting URL is always relative to the preset's configured
   * search_view_path, e.g.:
   *   /search?f[]=brand:toyota&f[]=model:corolla&f[]=year:2023
   *
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    $preset_id = $form_state->get('preset_id');
    if (!$preset_id) {
      return;
    }
    $preset = $this->entityTypeManager->getStorage('dynamic_facet_cascade_preset')->load($preset_id);
    if (!$preset) {
      return;
    }

    $search_path    = $preset->get('search_view_path') ?: '/';
    $tabs           = $preset->get('tabs') ?: [];
    $active_tab_val = $form_state->getValue('active_tab') ?: 'tab_0';
    // Extract the numeric tab index from the "tab_N" string.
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

      // Convert TID to the configured value format for the URL.
      $final_val = $val;
      if ($facet_value_type !== 'tid') {
        $term = $this->entityTypeManager->getStorage('taxonomy_term')->load($val);
        if ($term) {
          $final_val = $facet_value_type === 'name'
            ? $term->label()
            : Html::cleanCssIdentifier(strtolower($term->label()));
        }
      }

      // Resolve which Facets entity this dropdown corresponds to, then get
      // its URL alias. 'dominant' maps to the tab's dominant_facet_id;
      // 'level_N' maps to the Nth cascade level's facet_id.
      $alias = '';
      if ($key === 'dominant') {
        $facet_id = $tab['dominant_facet_id'] ?? $tab['dominant_field'] ?? '';
      }
      elseif (preg_match('/^level_(\d+)$/', $key, $m)) {
        $level_idx = (int) $m[1] - 1;
        $facet_id  = $levels[$level_idx]['facet_id'] ?? $levels[$level_idx]['index_field'] ?? '';
      }
      else {
        continue;
      }

      if (!empty($facet_id) && $this->entityTypeManager->hasDefinition('facets_facet')) {
        $facet_entity = $this->entityTypeManager->getStorage('facets_facet')->load($facet_id);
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

    // Build the redirect URL — supports both absolute URIs and
    // Drupal-internal paths.
    $url = strpos($search_path, 'http') === 0
      ? Url::fromUri($search_path, ['query' => $query])
      : Url::fromUserInput($search_path, ['query' => $query]);

    $form_state->setRedirectUrl($url);
  }

}
