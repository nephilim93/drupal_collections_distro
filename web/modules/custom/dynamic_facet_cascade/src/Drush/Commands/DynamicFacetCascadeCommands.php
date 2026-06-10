<?php

namespace Drupal\dynamic_facet_cascade\Drush\Commands;

use Drush\Commands\DrushCommands;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\taxonomy\Entity\Vocabulary;
use Drupal\taxonomy\Entity\Term;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\field\Entity\FieldConfig;
use Drupal\node\Entity\NodeType;
use Drupal\node\Entity\Node;
use Drupal\search_api\Entity\Server;
use Drupal\search_api\Entity\Index;
use Drupal\search_api\Item\Field;
use Drupal\file\Entity\File;
use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\Entity\Entity\EntityFormDisplay;


/**
 * Drush commands for Dynamic Facet Cascading Pre Filter.
 */
class DynamicFacetCascadeCommands extends DrushCommands {

  /**
   * The entity type manager.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected $entityTypeManager;

  /**
   * Constructs a new DynamicFacetCascadeCommands object.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entity_type_manager
   *   The entity type manager.
   */
  public function __construct(EntityTypeManagerInterface $entity_type_manager) {
    parent::__construct();
    $this->entityTypeManager = $entity_type_manager;
  }

  /**
   * Imports demo taxonomy data for testing the cascading filter.
   *
   * @param string $type
   *   The hierarchy setup: 'hierarchical' or 'entity_reference'.
   *
   * @command dynamic-facet-cascade:import-demo
   * @aliases dfc-import,dfci
   * @usage drush dfc-import hierarchical
   *   Imports a single vocabulary containing a nested hierarchy (Toyota -> Corolla -> LE).
   * @usage drush dfc-import entity_reference
   *   Imports separate vocabularies linked by entity reference fields.
   */
  public function importDemo($type = 'hierarchical') {
    if (!in_array($type, ['hierarchical', 'entity_reference'])) {
      $this->logger()->error('Invalid type. Please specify "hierarchical" or "entity_reference".');
      return;
    }

    $this->output()->writeln(sprintf('Starting demo import for type: %s...', $type));

    // Ensure Year vocabulary is created.
    $this->createVocabulary('car_years', 'Car Years');
    $this->importYears();

    if ($type === 'hierarchical') {
      $this->createVocabulary('car_hierarchy', 'Car Hierarchy');
      $this->importHierarchicalData();
    }
    else {
      $this->createVocabulary('car_brands', 'Car Brands');
      $this->createVocabulary('car_models', 'Car Models');
      $this->createVocabulary('car_versions', 'Car Versions');

      // Create Entity Reference Fields.
      $this->createEntityReferenceField('field_brand', 'taxonomy_term', 'car_models', 'Brand Reference', 'car_brands');
      $this->createEntityReferenceField('field_model', 'taxonomy_term', 'car_versions', 'Model Reference', 'car_models');

      $this->importEntityReferenceData();
    }

    $this->logger()->success('Demo data import complete.');
  }

  /**
   * Create a multi-value entity reference field programmatically.
   */
  protected function createEntityReferenceFieldMultiple($field_name, $entity_type, $bundle, $label, $target_vocabulary) {
    if (!FieldStorageConfig::loadByName($entity_type, $field_name)) {
      FieldStorageConfig::create([
        'field_name' => $field_name,
        'entity_type' => $entity_type,
        'type' => 'entity_reference',
        'cardinality' => -1,
        'settings' => ['target_type' => 'taxonomy_term'],
      ])->save();
    }
    if (!FieldConfig::loadByName($entity_type, $bundle, $field_name)) {
      FieldConfig::create([
        'field_name' => $field_name,
        'entity_type' => $entity_type,
        'bundle' => $bundle,
        'label' => $label,
        'settings' => [
          'handler' => 'default:taxonomy_term',
          'handler_settings' => ['target_bundles' => [$target_vocabulary => $target_vocabulary]],
        ],
      ])->save();
    }
  }

  /**
   * Helper to create a vocabulary if it doesn't exist.
   */
  protected function createVocabulary($vid, $name) {
    if (!Vocabulary::load($vid)) {
      $vocab = Vocabulary::create([
        'vid' => $vid,
        'name' => $name,
      ]);
      $vocab->save();
      $this->output()->writeln(sprintf('Created vocabulary: %s (%s)', $name, $vid));
    }
  }

  /**
   * Create an entity reference field programmatically.
   */
  protected function createEntityReferenceField($field_name, $entity_type, $bundle, $label, $target_vocabulary) {
    // Check and create storage.
    if (!FieldStorageConfig::loadByName($entity_type, $field_name)) {
      FieldStorageConfig::create([
        'field_name' => $field_name,
        'entity_type' => $entity_type,
        'type' => 'entity_reference',
        'settings' => [
          'target_type' => 'taxonomy_term',
        ],
      ])->save();
      $this->output()->writeln(sprintf('Created field storage: %s', $field_name));
    }

    // Check and create instance.
    if (!FieldConfig::loadByName($entity_type, $bundle, $field_name)) {
      FieldConfig::create([
        'field_name' => $field_name,
        'entity_type' => $entity_type,
        'bundle' => $bundle,
        'label' => $label,
        'settings' => [
          'handler' => 'default:taxonomy_term',
          'handler_settings' => [
            'target_bundles' => [
              $target_vocabulary => $target_vocabulary,
            ],
          ],
        ],
      ])->save();
      $this->output()->writeln(sprintf('Attached field %s to bundle %s (targeting %s)', $field_name, $bundle, $target_vocabulary));
    }
  }

  /**
   * Import years.
   */
  protected function importYears() {
    $vid = 'car_years';
    // Only import if vocabulary is empty.
    $tids = $this->entityTypeManager->getStorage('taxonomy_term')->getQuery()
      ->accessCheck(FALSE)
      ->condition('vid', $vid)
      ->range(0, 1)
      ->execute();

    if (!empty($tids)) {
      $this->output()->writeln('Years vocabulary already populated.');
      return;
    }

    for ($year = 2026; $year >= 1990; $year--) {
      Term::create([
        'vid' => $vid,
        'name' => (string) $year,
      ])->save();
    }
    $this->output()->writeln('Imported years from 1990 to 2026.');
  }

  /**
   * Import Hierarchical nested data.
   */
  protected function importHierarchicalData() {
    $vid = 'car_hierarchy';

    // Verify if empty.
    $tids = $this->entityTypeManager->getStorage('taxonomy_term')->getQuery()
      ->accessCheck(FALSE)
      ->condition('vid', $vid)
      ->range(0, 1)
      ->execute();

    if (!empty($tids)) {
      $this->output()->writeln('Hierarchy vocabulary already populated.');
      return;
    }

    $data = [
      'Toyota' => [
        'Corolla' => ['LE', 'SE', 'XSE'],
        'Camry' => ['LE', 'SE', 'XLE'],
        'RAV4' => ['LE', 'XLE', 'Limited'],
      ],
      'Ford' => [
        'F-150' => ['XL', 'XLT', 'Lariat'],
        'Mustang' => ['EcoBoost', 'GT', 'Dark Horse'],
      ],
      'Honda' => [
        'Civic' => ['LX', 'Sport', 'EX'],
        'Accord' => ['EX', 'Sport', 'Touring'],
      ],
    ];

    foreach ($data as $brand => $models) {
      $brand_term = Term::create([
        'vid' => $vid,
        'name' => $brand,
        'parent' => 0,
      ]);
      $brand_term->save();

      foreach ($models as $model => $versions) {
        $model_term = Term::create([
          'vid' => $vid,
          'name' => $model,
          'parent' => $brand_term->id(),
        ]);
        $model_term->save();

        foreach ($versions as $version) {
          Term::create([
            'vid' => $vid,
            'name' => $version,
            'parent' => $model_term->id(),
          ])->save();
        }
      }
    }
    $this->output()->writeln('Hierarchical taxonomy imported successfully.');
  }

  /**
   * Import Entity Reference data.
   */
  protected function importEntityReferenceData() {
    // Verify if empty.
    $tids = $this->entityTypeManager->getStorage('taxonomy_term')->getQuery()
      ->accessCheck(FALSE)
      ->condition('vid', 'car_brands')
      ->range(0, 1)
      ->execute();

    if (!empty($tids)) {
      $this->output()->writeln('Entity reference vocabularies already populated.');
      return;
    }

    $data = [
      'Toyota' => [
        'Corolla' => ['LE', 'SE', 'XSE'],
        'Camry' => ['LE', 'SE', 'XLE'],
        'RAV4' => ['LE', 'XLE', 'Limited'],
      ],
      'Ford' => [
        'F-150' => ['XL', 'XLT', 'Lariat'],
        'Mustang' => ['EcoBoost', 'GT', 'Dark Horse'],
      ],
      'Honda' => [
        'Civic' => ['LX', 'Sport', 'EX'],
        'Accord' => ['EX', 'Sport', 'Touring'],
      ],
    ];

    foreach ($data as $brand => $models) {
      $brand_term = Term::create([
        'vid' => 'car_brands',
        'name' => $brand,
      ]);
      $brand_term->save();

      foreach ($models as $model => $versions) {
        $model_term = Term::create([
          'vid' => 'car_models',
          'name' => $model,
          'field_brand' => $brand_term->id(),
        ]);
        $model_term->save();

        foreach ($versions as $version) {
          Term::create([
            'vid' => 'car_versions',
            'name' => $version,
            'field_model' => $model_term->id(),
          ])->save();
        }
      }
    }
    $this->output()->writeln('Separate Entity Reference taxonomies imported successfully.');
  }

  /**
   * Imports sample car nodes using the taxonomy terms.
   *
   * @command dynamic-facet-cascade:import-nodes
   * @aliases dfc-nodes,dfcn
   * @usage drush dfc-nodes
   */
  public function importNodes() {
    $this->output()->writeln('Creating "Car" content type and attaching reference fields...');

    // Create Content Type.
    if (!NodeType::load('car')) {
      $node_type = NodeType::create([
        'type' => 'car',
        'name' => 'Car',
        'description' => 'A content type to represent automobiles for dynamic facet search.',
      ]);
      $node_type->save();
      $this->output()->writeln('Created "Car" content type.');
    }

    // Ensure vocabularies exist.
    $this->createVocabulary('car_brands', 'Car Brands');
    $this->createVocabulary('car_models', 'Car Models');
    $this->createVocabulary('car_versions', 'Car Versions');
    $this->createVocabulary('car_years', 'Car Years');
    $this->createVocabulary('car_eras', 'Car Eras');
    $this->createVocabulary('car_types', 'Car Types');

    // Attach taxonomy reference fields.
    $this->createEntityReferenceField('field_car_hierarchy', 'node', 'car', 'Car Hierarchy', 'car_hierarchy');
    $this->createEntityReferenceField('field_brand', 'node', 'car', 'Brand', 'car_brands');
    $this->createEntityReferenceField('field_model', 'node', 'car', 'Model', 'car_models');
    $this->createEntityReferenceField('field_version', 'node', 'car', 'Version', 'car_versions');
    $this->createEntityReferenceField('field_year', 'node', 'car', 'Year', 'car_years');
    $this->createEntityReferenceField('field_era', 'node', 'car', 'Era', 'car_eras');
    $this->createEntityReferenceField('field_car_type', 'node', 'car', 'Car Type', 'car_types');

    // Attach image and address fields.
    $this->createImageField('field_images', 'node', 'car', 'Images', -1);
    $this->createAddressField('field_address', 'node', 'car', 'Location');
    // Attach sales fields.
    $this->createIntegerField('field_mileage', 'node', 'car', 'Mileage');
    $this->createIntegerField('field_price', 'node', 'car', 'Price');
    $this->createListStringField('field_transmission', 'node', 'car', 'Transmission', [
      'automatic' => 'Automatic',
      'manual' => 'Manual',
      'cvt' => 'CVT',
    ]);
    $this->createListStringField('field_paperwork', 'node', 'car', 'Paperwork / Title Status', [
      'clean' => 'Clean Title',
      'salvage' => 'Salvage Title',
      'rebuilt' => 'Rebuilt Title',
      'missing' => 'Missing Title',
    ]);
    $this->createStringField('field_vin', 'node', 'car', 'VIN', 17);

    // Configure form display to make sure all fields are editable/uploadable.
    $form_display = EntityFormDisplay::load('node.car.default');
    if (!$form_display) {
      $form_display = EntityFormDisplay::create([
        'targetEntityType' => 'node',
        'bundle' => 'car',
        'mode' => 'default',
        'status' => TRUE,
      ]);
    }
    $form_display->setComponent('field_brand', ['type' => 'options_select', 'weight' => 1])
      ->setComponent('field_model', ['type' => 'options_select', 'weight' => 2])
      ->setComponent('field_version', ['type' => 'options_select', 'weight' => 3])
      ->setComponent('field_year', ['type' => 'options_select', 'weight' => 4])
      ->setComponent('field_era', ['type' => 'options_select', 'weight' => 5])
      ->setComponent('field_car_type', ['type' => 'options_select', 'weight' => 6])
      ->setComponent('field_price', ['type' => 'number', 'weight' => 7])
      ->setComponent('field_mileage', ['type' => 'number', 'weight' => 8])
      ->setComponent('field_transmission', ['type' => 'options_buttons', 'weight' => 9])
      ->setComponent('field_paperwork', ['type' => 'options_select', 'weight' => 10])
      ->setComponent('field_vin', ['type' => 'string_textfield', 'weight' => 11])
      ->setComponent('field_address', ['type' => 'address_default', 'weight' => 12])
      ->setComponent('field_images', [
        'type' => 'image_image',
        'weight' => 13,
        'settings' => [
          'progress_indicator' => 'throbber',
          'preview_image_style' => 'thumbnail',
        ],
      ])
      ->save();

    // Clean up existing car nodes to start fresh.
    $storage = $this->entityTypeManager->getStorage('node');
    $nids = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('type', 'car')
      ->execute();
    if (!empty($nids)) {
      $nodes = $storage->loadMultiple($nids);
      $storage->delete($nodes);
      $this->output()->writeln(sprintf('Deleted %d existing car nodes.', count($nids)));
    }

    $this->output()->writeln('Creating sample car content with cover images and address data...');

    // Resolve JSON path for Ollama-generated sales cars.
    $module_handler = \Drupal::service('module_handler');
    $module_path = $module_handler->getModule('dynamic_facet_cascade')->getPath();
    $json_path = \Drupal::root() . '/' . $module_path . '/collections/cars/sales_cars_500.json';
    if (!file_exists($json_path)) {
      $json_path = \Drupal::root() . '/' . $module_path . '/collections/cars/sales_cars.json';
    }

    $cars = [];
    if (file_exists($json_path)) {
      $cars = json_decode(file_get_contents($json_path), TRUE);
    }

    if (empty($cars)) {
      $this->output()->writeln('sales_cars_500.json not found or empty. Using default fallback cars.');
      $cars = [
        [
          'title' => 'Toyota Corolla LE 2024',
          'brand' => 'Toyota',
          'model' => 'Corolla',
          'version' => 'LE',
          'year' => '2024',
          'mileage' => 15000,
          'price' => 22000,
          'transmission' => 'cvt',
          'paperwork' => 'clean',
          'vin' => '1HGFC123456789012',
          'car_type' => 'sedan',
          'address' => [
            'country_code' => 'US',
            'administrative_area' => 'CA',
            'locality' => 'Los Angeles',
            'postal_code' => '90001',
            'address_line1' => '100 Fig Street',
          ],
        ],
        [
          'title' => 'Ford Mustang GT 2026',
          'brand' => 'Ford',
          'model' => 'Mustang',
          'version' => 'GT',
          'year' => '2026',
          'mileage' => 500,
          'price' => 45000,
          'transmission' => 'manual',
          'paperwork' => 'clean',
          'vin' => '1FTE1234567890123',
          'car_type' => 'sports',
          'address' => [
            'country_code' => 'US',
            'administrative_area' => 'MI',
            'locality' => 'Detroit',
            'postal_code' => '48201',
            'address_line1' => '300 Woodward Ave',
          ],
        ],
      ];
    }

    foreach ($cars as $car) {
      $node_data = [
        'type' => 'car',
        'title' => $car['title'],
        'status' => 1,
      ];

      // Get or create reference terms.
      $brand_tid = $this->getOrCreateTerm($car['brand'], 'car_brands');
      $node_data['field_brand'] = $brand_tid;

      $model_tid = $this->getOrCreateTerm($car['model'], 'car_models', ['field_brand' => $brand_tid]);
      $node_data['field_model'] = $model_tid;

      $version_tid = $this->getOrCreateTerm($car['version'], 'car_versions', ['field_model' => $model_tid]);
      $node_data['field_version'] = $version_tid;

      $year_tid = $this->getOrCreateTerm($car['year'], 'car_years');
      $node_data['field_year'] = $year_tid;

      $era_name = $this->getEraForYear((int) $car['year']);
      if ($era_name) {
        $era_tid = $this->getOrCreateTerm($era_name, 'car_eras');
        $node_data['field_era'] = $era_tid;
      }

      $car_type_name = ucfirst(strtolower($car['car_type'] ?? 'sedan'));
      if ($car_type_name === 'Suv') {
        $car_type_name = 'SUV';
      }
      $car_type_tid = $this->getOrCreateTerm($car_type_name, 'car_types');
      $node_data['field_car_type'] = $car_type_tid;

      // Fill sales fields.
      if (isset($car['mileage'])) {
        $node_data['field_mileage'] = $car['mileage'];
      }
      if (isset($car['price'])) {
        $node_data['field_price'] = $car['price'];
      }
      if (isset($car['transmission'])) {
        $node_data['field_transmission'] = $car['transmission'];
      }
      if (isset($car['paperwork'])) {
        $node_data['field_paperwork'] = $car['paperwork'];
      }
      if (isset($car['vin'])) {
        $node_data['field_vin'] = $car['vin'];
      }

      // Copy actual category photo to public://car_images with a unique filename.
      $car_type = $car['car_type'] ?? 'sedan';
      $filename = sprintf('car_%s_%s.jpg', strtolower(str_replace(' ', '_', $car['brand'] . '_' . $car['model'])), substr(md5($car['vin'] ?? $car['title']), 0, 8));
      
      $cover_file = $this->createRealCarImage($car_type, $filename, $car['title']);

      $node_data['field_images'] = [
        [
          'target_id' => $cover_file->id(),
          'alt' => sprintf('Photo of %s', $car['title']),
        ],
      ];

      // Map address field data.
      $node_data['field_address'] = [
        'country_code' => $car['address']['country_code'] ?? 'US',
        'administrative_area' => $car['address']['administrative_area'] ?? 'CA',
        'locality' => $car['address']['locality'] ?? 'Los Angeles',
        'postal_code' => $car['address']['postal_code'] ?? '90001',
        'address_line1' => $car['address']['address_line1'] ?? '100 Main Street',
      ];

      $node = Node::create($node_data);
      $node->save();
      $this->output()->writeln(sprintf('Created car node with photo & address: %s', $car['title']));
    }

    $this->logger()->success('Sample car nodes created successfully.');
  }


  /**
   * Helper to create an image field programmatically.
   */
  protected function createImageField($field_name, $entity_type, $bundle, $label, $cardinality = -1) {
    if (!FieldStorageConfig::loadByName($entity_type, $field_name)) {
      FieldStorageConfig::create([
        'field_name' => $field_name,
        'entity_type' => $entity_type,
        'type' => 'image',
        'cardinality' => $cardinality,
        'settings' => [
          'uri_scheme' => 'public',
        ],
      ])->save();
      $this->output()->writeln(sprintf('Created field storage: %s', $field_name));
    }

    if (!FieldConfig::loadByName($entity_type, $bundle, $field_name)) {
      FieldConfig::create([
        'field_name' => $field_name,
        'entity_type' => $entity_type,
        'bundle' => $bundle,
        'label' => $label,
        'settings' => [
          'file_directory' => 'car_images',
          'file_extensions' => 'png gif jpg jpeg',
          'alt_field' => TRUE,
          'alt_field_required' => FALSE,
        ],
      ])->save();
      $this->output()->writeln(sprintf('Attached field %s to bundle %s', $field_name, $bundle));
    }
  }

  /**
   * Helper to create an address field programmatically.
   */
  protected function createAddressField($field_name, $entity_type, $bundle, $label) {
    if (!FieldStorageConfig::loadByName($entity_type, $field_name)) {
      FieldStorageConfig::create([
        'field_name' => $field_name,
        'entity_type' => $entity_type,
        'type' => 'address',
        'cardinality' => 1,
      ])->save();
      $this->output()->writeln(sprintf('Created field storage: %s', $field_name));
    }

    if (!FieldConfig::loadByName($entity_type, $bundle, $field_name)) {
      FieldConfig::create([
        'field_name' => $field_name,
        'entity_type' => $entity_type,
        'bundle' => $bundle,
        'label' => $label,
      ])->save();
      $this->output()->writeln(sprintf('Attached field %s to bundle %s', $field_name, $bundle));
    }
  }

  /**
   * Helper to create an integer field programmatically.
   */
  protected function createIntegerField($field_name, $entity_type, $bundle, $label) {
    if (!FieldStorageConfig::loadByName($entity_type, $field_name)) {
      FieldStorageConfig::create([
        'field_name' => $field_name,
        'entity_type' => $entity_type,
        'type' => 'integer',
        'cardinality' => 1,
      ])->save();
      $this->output()->writeln(sprintf('Created field storage: %s', $field_name));
    }

    if (!FieldConfig::loadByName($entity_type, $bundle, $field_name)) {
      FieldConfig::create([
        'field_name' => $field_name,
        'entity_type' => $entity_type,
        'bundle' => $bundle,
        'label' => $label,
      ])->save();
      $this->output()->writeln(sprintf('Attached field %s to bundle %s', $field_name, $bundle));
    }
  }

  /**
   * Helper to create a string field programmatically.
   */
  protected function createStringField($field_name, $entity_type, $bundle, $label, $max_length = 255) {
    if (!FieldStorageConfig::loadByName($entity_type, $field_name)) {
      FieldStorageConfig::create([
        'field_name' => $field_name,
        'entity_type' => $entity_type,
        'type' => 'string',
        'cardinality' => 1,
        'settings' => [
          'max_length' => $max_length,
          'is_ascii' => FALSE,
          'case_sensitive' => FALSE,
        ],
      ])->save();
      $this->output()->writeln(sprintf('Created field storage: %s', $field_name));
    }

    if (!FieldConfig::loadByName($entity_type, $bundle, $field_name)) {
      FieldConfig::create([
        'field_name' => $field_name,
        'entity_type' => $entity_type,
        'bundle' => $bundle,
        'label' => $label,
      ])->save();
      $this->output()->writeln(sprintf('Attached field %s to bundle %s', $field_name, $bundle));
    }
  }

  /**
   * Helper to create a list string field programmatically.
   */
  protected function createListStringField($field_name, $entity_type, $bundle, $label, array $allowed_values) {
    if (!FieldStorageConfig::loadByName($entity_type, $field_name)) {
      FieldStorageConfig::create([
        'field_name' => $field_name,
        'entity_type' => $entity_type,
        'type' => 'list_string',
        'cardinality' => 1,
        'settings' => [
          'allowed_values' => $allowed_values,
        ],
      ])->save();
      $this->output()->writeln(sprintf('Created field storage: %s', $field_name));
    }

    if (!FieldConfig::loadByName($entity_type, $bundle, $field_name)) {
      FieldConfig::create([
        'field_name' => $field_name,
        'entity_type' => $entity_type,
        'bundle' => $bundle,
        'label' => $label,
      ])->save();
      $this->output()->writeln(sprintf('Attached field %s to bundle %s', $field_name, $bundle));
    }
  }

  /**
   * Creates a dummy image file with the specified color.
   */
  protected function createDummyImage($filename, $r, $g, $b) {
    $directory = 'public://car_images';
    \Drupal::service('file_system')->prepareDirectory($directory, FileSystemInterface::CREATE_DIRECTORY | FileSystemInterface::MODIFY_PERMISSIONS);
    $filepath = $directory . '/' . $filename;
    
    // Check if file already exists in repository to avoid duplicate files.
    $files = $this->entityTypeManager->getStorage('file')->loadByProperties(['uri' => $filepath]);
    if (!empty($files)) {
      return reset($files);
    }

    // Generate image using GD.
    $im = imagecreatetruecolor(200, 200);
    $color = imagecolorallocate($im, $r, $g, $b);
    imagefill($im, 0, 0, $color);
    
    // Add text label
    $white = imagecolorallocate($im, 255, 255, 255);
    imagestring($im, 4, 10, 90, str_replace('.jpg', '', $filename), $white);

    ob_start();
    imagejpeg($im);
    $data = ob_get_clean();
    imagedestroy($im);

    $file = \Drupal::service('file.repository')->writeData($data, $filepath, FileSystemInterface::EXISTS_REPLACE);
    $file->setPermanent();
    $file->save();

    return $file;
  }

  /**
   * Helper to copy an actual car photo to public://car_images and create a file entity.
   */
  protected function createRealCarImage($car_type, $filename, $title) {
    $file_system = \Drupal::service('file_system');
    
    // Check if the car_type matches one of our downloaded images.
    $allowed_types = ['sedan', 'suv', 'sports', 'pickup', 'hatchback', 'electric'];
    if (!in_array($car_type, $allowed_types)) {
      $car_type = 'sedan'; // Fallback
    }

    $source = 'public://car_photos/' . $car_type . '.jpg';
    $destination_dir = 'public://car_images';
    $file_system->prepareDirectory($destination_dir, \Drupal\Core\File\FileSystemInterface::CREATE_DIRECTORY | \Drupal\Core\File\FileSystemInterface::MODIFY_PERMISSIONS);
    
    $destination = $destination_dir . '/' . $filename;
    
    // If it already exists in Drupal, load and return it.
    $files = $this->entityTypeManager->getStorage('file')->loadByProperties(['uri' => $destination]);
    if (!empty($files)) {
      return reset($files);
    }
    
    // Check if source exists.
    if (file_exists($source)) {
      try {
        $uri = $file_system->copy($source, $destination, \Drupal\Core\File\FileSystemInterface::EXISTS_REPLACE);
        if ($uri) {
          $file = $this->entityTypeManager->getStorage('file')->create([
            'uri' => $uri,
            'uid' => 1,
            'status' => 1,
          ]);
          $file->save();
          return $file;
        }
      } catch (\Exception $e) {
        $this->output()->writeln('Error copying image: ' . $e->getMessage());
      }
    }
    
    // Fallback to dummy color image if real photo is not found.
    return $this->createDummyImage($filename, 100, 100, 100);
  }

  /**
   * Helper to lookup taxonomy term ID by name and vocabulary.
   */
  protected function getTermIdByName($name, $vid) {
    $terms = $this->entityTypeManager->getStorage('taxonomy_term')->loadByProperties([
      'name' => $name,
      'vid' => $vid,
    ]);
    if (!empty($terms)) {
      $term = reset($terms);
      return $term->id();
    }
    return NULL;
  }

  /**
   * Configures Search API Solr Server and Index programmatically.
   *
   * @command dynamic-facet-cascade:setup-solr
   * @aliases dfc-solr,dfcs
   * @usage drush dfc-solr
   */
  public function setupSolr() {
    $this->output()->writeln('Setting up Search API Solr server and index...');

    // Create or update server.
    $server = Server::load('solr_server');
    if (!$server) {
      $server = Server::create([
        'id' => 'solr_server',
        'name' => 'Solr Server',
        'status' => TRUE,
        'backend' => 'search_api_solr',
      ]);
    }
    $server->set('backend_config', [
      'connector' => 'solr_cloud_basic_auth',
      'connector_config' => [
        'scheme' => 'http',
        'host' => 'solr',
        'port' => '8983',
        'path' => '/',
        'core' => 'dev',
        'username' => 'solr',
        'password' => 'SolrRocks',
      ],
    ]);
    $server->save();
    $this->output()->writeln('Configured Solr Server "solr_server" with Basic Auth.');

    // Delete existing index to start fresh and avoid schema mismatch / fields conflicts.
    $index = Index::load('car_index');
    if ($index) {
      $index->delete();
      $this->output()->writeln('Removed existing "car_index".');
    }

    // Create index.
    $index = Index::create([
      'id' => 'car_index',
      'name' => 'Car Index',
      'status' => TRUE,
      'server' => 'solr_server',
      'tracker_settings' => [
        'default' => [],
      ],
      'datasource_settings' => [
        'entity:node' => [
          'bundles' => [
            'default' => FALSE,
            'selected' => ['car'],
          ],
        ],
      ],
      'field_settings' => [
        'nid' => [
          'label' => 'nid',
          'datasource_id' => 'entity:node',
          'property_path' => 'nid',
          'type' => 'integer',
        ],
        'title' => [
          'label' => 'title',
          'datasource_id' => 'entity:node',
          'property_path' => 'title',
          'type' => 'text',
        ],
        'field_car_hierarchy' => [
          'label' => 'field_car_hierarchy',
          'datasource_id' => 'entity:node',
          'property_path' => 'field_car_hierarchy',
          'type' => 'integer',
        ],
        'field_brand' => [
          'label' => 'field_brand',
          'datasource_id' => 'entity:node',
          'property_path' => 'field_brand',
          'type' => 'integer',
        ],
        'field_model' => [
          'label' => 'field_model',
          'datasource_id' => 'entity:node',
          'property_path' => 'field_model',
          'type' => 'integer',
        ],
        'field_version' => [
          'label' => 'field_version',
          'datasource_id' => 'entity:node',
          'property_path' => 'field_version',
          'type' => 'integer',
        ],
        'field_year' => [
          'label' => 'field_year',
          'datasource_id' => 'entity:node',
          'property_path' => 'field_year',
          'type' => 'integer',
        ],
        'field_era' => [
          'label' => 'field_era',
          'datasource_id' => 'entity:node',
          'property_path' => 'field_era',
          'type' => 'integer',
        ],
        'field_car_type' => [
          'label' => 'field_car_type',
          'datasource_id' => 'entity:node',
          'property_path' => 'field_car_type',
          'type' => 'integer',
        ],
        // Address components
        'field_address_locality' => [
          'label' => 'Location - City',
          'datasource_id' => 'entity:node',
          'property_path' => 'field_address:locality',
          'type' => 'string',
        ],
        'field_address_administrative_area' => [
          'label' => 'Location - State',
          'datasource_id' => 'entity:node',
          'property_path' => 'field_address:administrative_area',
          'type' => 'string',
        ],
        'field_address_country_code' => [
          'label' => 'Location - Country',
          'datasource_id' => 'entity:node',
          'property_path' => 'field_address:country_code',
          'type' => 'string',
        ],
        'field_address_address_line1' => [
          'label' => 'Location - Address Line 1',
          'datasource_id' => 'entity:node',
          'property_path' => 'field_address:address_line1',
          'type' => 'string',
        ],
        'field_mileage' => [
          'label' => 'field_mileage',
          'datasource_id' => 'entity:node',
          'property_path' => 'field_mileage',
          'type' => 'integer',
        ],
        'field_price' => [
          'label' => 'field_price',
          'datasource_id' => 'entity:node',
          'property_path' => 'field_price',
          'type' => 'integer',
        ],
        'field_transmission' => [
          'label' => 'field_transmission',
          'datasource_id' => 'entity:node',
          'property_path' => 'field_transmission',
          'type' => 'string',
        ],
        'field_paperwork' => [
          'label' => 'field_paperwork',
          'datasource_id' => 'entity:node',
          'property_path' => 'field_paperwork',
          'type' => 'string',
        ],
        'field_vin' => [
          'label' => 'field_vin',
          'datasource_id' => 'entity:node',
          'property_path' => 'field_vin',
          'type' => 'string',
        ],
      ],
      'options' => [
        'cron_limit' => 100,
        'index_directly' => TRUE,
      ],
    ]);
    $index->save();
    $this->output()->writeln('Created Search API Index "car_index" with fields.');

    $this->logger()->success('Solr Search API setup completed.');
  }

  /**
   * Imports car models from JSON file.
   *
   * @param array $options
   *   An associative array of options whose keys are the option names.
   *
   * @option collection
   *   The collection type ('cars', 'airplanes', 'boats').
   *
   * @command dynamic-facet-cascade:import-models
   * @aliases dfc-import-models,dfcim
   * @usage drush dfc-import-models --collection=airplanes
   */
  public function importModels(array $options = ['collection' => 'cars']) {
    $collection = $options['collection'] ?? 'cars';
    $valid_collections = ['cars', 'airplanes', 'boats'];
    if (!in_array($collection, $valid_collections)) {
      $this->logger()->error(sprintf('Invalid collection "%s". Allowed collections: %s', $collection, implode(', ', $valid_collections)));
      return;
    }

    // Singular prefix mapping
    $prefix_map = [
      'cars' => 'car',
      'airplanes' => 'airplane',
      'boats' => 'boat',
    ];
    $prefix = $prefix_map[$collection];
    $label_prefix = ucfirst($prefix);

    $brands_vid = $prefix . '_brands';
    $models_vid = $prefix . '_models';
    $eras_vid = $prefix . '_eras';
    $types_vid = $prefix . '_types';

    $brands_label = $label_prefix . ' Brands';
    $models_label = $label_prefix . ' Models';
    $eras_label = $label_prefix . ' Eras';
    $types_label = $label_prefix . ' Types';

    $this->output()->writeln(sprintf('Starting import of %s models from JSON...', $collection));

    // Collection-specific vocabulary IDs.
    $mission_types_vid = $prefix . '_mission_types';

    // 1. Ensure vocabularies exist.
    $this->createVocabulary($brands_vid, $brands_label);
    $this->createVocabulary($models_vid, $models_label);
    $this->createVocabulary($eras_vid, $eras_label);
    $this->createVocabulary($types_vid, $types_label);
    $this->createVocabulary($mission_types_vid, $label_prefix . ' Mission Types');

    // 2. Ensure field_brand reference field is created on models.
    $this->createEntityReferenceField('field_brand', 'taxonomy_term', $models_vid, 'Brand Reference', $brands_vid);
    // For airplanes/boats: ensure type and mission_type fields exist.
    if ($collection === 'airplanes') {
      $this->createEntityReferenceField('field_airplane_type', 'taxonomy_term', $models_vid, 'Aircraft Type', $types_vid);
      $this->createEntityReferenceFieldMultiple('field_mission_type', 'taxonomy_term', $models_vid, 'Mission Type', $mission_types_vid);
    }
    if ($collection === 'boats') {
      $this->createEntityReferenceField('field_boat_type', 'taxonomy_term', $models_vid, 'Boat Type', $types_vid);
      $this->createEntityReferenceFieldMultiple('field_mission_type', 'taxonomy_term', $models_vid, 'Mission Type', $mission_types_vid);
    }

    // 3. Resolve module path.
    $module_handler = \Drupal::service('module_handler');
    $module_path = $module_handler->getModule('dynamic_facet_cascade')->getPath();

    // 4. Import Types
    $types_filepath = \Drupal::root() . '/' . $module_path . '/collections/' . $collection . '/vocabulary_types.json';
    if (file_exists($types_filepath)) {
      $types_data = json_decode(file_get_contents($types_filepath), TRUE);
      if (is_array($types_data)) {
        $type_storage = $this->entityTypeManager->getStorage('taxonomy_term');
        $types_created = 0;
        foreach ($types_data as $type_item) {
          $type_name = trim($type_item['name']);
          $type_desc = isset($type_item['description']) ? trim($type_item['description']) : "$type_name $label_prefix Type";

          $existing = $type_storage->loadByProperties([
            'name' => $type_name,
            'vid' => $types_vid,
          ]);
          if (empty($existing)) {
            $term = Term::create([
              'name' => $type_name,
              'vid' => $types_vid,
              'langcode' => 'en',
              'status' => 1,
              'description' => [
                'value' => $type_desc,
                'format' => 'plain_text',
              ],
            ]);
            $term->save();
            $types_created++;
          }
        }
        if ($types_created > 0) {
          $this->logger()->success(sprintf('Imported %d new types into "%s" vocabulary.', $types_created, $types_vid));
        }
      }
    }

    // 4b. Import Mission Types (airplanes only)
    $mission_filepath = \Drupal::root() . '/' . $module_path . '/collections/' . $collection . '/vocabulary_mission_types.json';
    if (file_exists($mission_filepath)) {
      $mission_data = json_decode(file_get_contents($mission_filepath), TRUE);
      if (is_array($mission_data)) {
        $mission_storage = $this->entityTypeManager->getStorage('taxonomy_term');
        $missions_created = 0;
        foreach ($mission_data as $item) {
          $name = trim($item['name']);
          if (empty($name)) {
            continue;
          }
          $existing = $mission_storage->loadByProperties(['name' => $name, 'vid' => $mission_types_vid]);
          if (empty($existing)) {
            Term::create(['name' => $name, 'vid' => $mission_types_vid, 'langcode' => 'en', 'status' => 1])->save();
            $missions_created++;
          }
        }
        if ($missions_created > 0) {
          $this->logger()->success(sprintf('Imported %d new mission types into "%s".', $missions_created, $mission_types_vid));
        }
      }
    }

    // 5. Import Eras
    $eras_filepath = \Drupal::root() . '/' . $module_path . '/collections/' . $collection . '/vocabulary_eras.json';
    if (file_exists($eras_filepath)) {
      $eras_data = json_decode(file_get_contents($eras_filepath), TRUE);
      if (is_array($eras_data)) {
        $era_storage = $this->entityTypeManager->getStorage('taxonomy_term');
        $eras_created = 0;
        foreach ($eras_data as $era) {
          $era_name = trim($era['name']);
          $era_desc = isset($era['description']) ? trim($era['description']) : "$label_prefix produced between " . $era_name;

          $existing = $era_storage->loadByProperties([
            'name' => $era_name,
            'vid' => $eras_vid,
          ]);
          if (empty($existing)) {
            $term = Term::create([
              'name' => $era_name,
              'vid' => $eras_vid,
              'langcode' => 'en',
              'status' => 1,
              'description' => [
                'value' => $era_desc,
                'format' => 'plain_text',
              ],
            ]);
            $term->save();
            $eras_created++;
          }
        }
        if ($eras_created > 0) {
          $this->logger()->success(sprintf('Imported %d new eras into "%s" vocabulary.', $eras_created, $eras_vid));
        }
      }
    }

    // 5. Import Brands
    $brands_filepath = \Drupal::root() . '/' . $module_path . '/collections/' . $collection . '/vocabulary_brands.json';
    if (file_exists($brands_filepath)) {
      $brands_data = json_decode(file_get_contents($brands_filepath), TRUE);
      if (is_array($brands_data)) {
        $brand_storage = $this->entityTypeManager->getStorage('taxonomy_term');
        $brands_created = 0;
        foreach ($brands_data as $brand) {
          $brand_name = trim($brand['name']);
          $brand_desc = isset($brand['description']) ? trim($brand['description']) : "$brand_name $label_prefix Brand";

          if (empty($brand_name)) {
            continue;
          }

          $existing = $brand_storage->loadByProperties([
            'name' => $brand_name,
            'vid' => $brands_vid,
          ]);
          if (empty($existing)) {
            $term = Term::create([
              'name' => $brand_name,
              'vid' => $brands_vid,
              'langcode' => 'en',
              'status' => 1,
              'description' => [
                'value' => $brand_desc,
                'format' => 'plain_text',
              ],
            ]);
            $term->save();
            $brands_created++;
          }
        }
        if ($brands_created > 0) {
          $this->logger()->success(sprintf('Imported %d new brands into "%s" vocabulary.', $brands_created, $brands_vid));
        }
      }
    }

    // 6. Import Models
    $models_filepath = \Drupal::root() . '/' . $module_path . '/collections/' . $collection . '/vocabulary_models.json';
    if (!file_exists($models_filepath)) {
      $this->logger()->error(sprintf('Missing vocabulary models JSON file at: %s', $models_filepath));
      return;
    }

    $models_data = json_decode(file_get_contents($models_filepath), TRUE);
    if (!is_array($models_data)) {
      $this->logger()->error('Invalid JSON structure in vocabulary_models.json');
      return;
    }

    $term_storage = $this->entityTypeManager->getStorage('taxonomy_term');
    $brand_storage = $this->entityTypeManager->getStorage('taxonomy_term');

    // Clean up the models vocabulary first to avoid leftover split models.
    $tids = $term_storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('vid', $models_vid)
      ->execute();
    if (!empty($tids)) {
      $terms = $term_storage->loadMultiple($tids);
      $term_storage->delete($terms);
      $this->output()->writeln(sprintf('Deleted %d existing models to rebuild from JSON.', count($tids)));
    }

    $processed = 0;
    $models_created = 0;
    $brands_created_on_the_fly = 0;

    // Build type and mission lookup maps for airplanes and boats.
    $type_map = [];
    $mission_map = [];
    if ($collection === 'airplanes' || $collection === 'boats') {
      foreach ($term_storage->loadByProperties(['vid' => $types_vid]) as $t) {
        $type_map[$t->getName()] = $t->id();
      }
      foreach ($term_storage->loadByProperties(['vid' => $mission_types_vid]) as $t) {
        $mission_map[$t->getName()] = $t->id();
      }
    }

    foreach ($models_data as $model) {
      $name = trim($model['name']);
      $parent_name = trim($model['parent_name']);
      $desc = isset($model['description']) ? trim($model['description']) : "$parent_name $name Lineup";

      if (empty($name)) {
        continue;
      }

      // Resolve Brand Term ID
      $brand_id = NULL;
      if (!empty($parent_name)) {
        $parent_terms = $brand_storage->loadByProperties([
          'name' => $parent_name,
          'vid' => $brands_vid,
        ]);

        if (!empty($parent_terms)) {
          $parent_term = reset($parent_terms);
          $brand_id = $parent_term->id();
        }
        else {
          // Create parent brand term dynamically if it doesn't exist.
          $new_brand = Term::create([
            'name' => $parent_name,
            'vid' => $brands_vid,
            'langcode' => 'en',
            'status' => 1,
            'description' => [
              'value' => "$parent_name $label_prefix Brand",
              'format' => 'plain_text',
            ],
          ]);
          $new_brand->save();
          $brand_id = $new_brand->id();
          $brands_created_on_the_fly++;
          $this->output()->writeln(sprintf('Created missing brand: %s', $parent_name));
        }
      }

      // Check if model term already exists linked to this brand.
      $query = $term_storage->getQuery()
        ->accessCheck(FALSE)
        ->condition('vid', $models_vid)
        ->condition('name', $name);
      if ($brand_id) {
        $query->condition('field_brand', $brand_id);
      }
      $existing_tids = $query->execute();

      if (empty($existing_tids)) {
        $fields = [
          'name' => $name,
          'vid' => $models_vid,
          'field_brand' => $brand_id,
          'langcode' => 'en',
          'status' => 1,
          'description' => ['value' => $desc, 'format' => 'plain_text'],
        ];
        // Airplane/boat-specific: set type and mission_type from JSON.
        if ($collection === 'airplanes' || $collection === 'boats') {
          $type_name = $model['type'] ?? '';
          $type_field = ($collection === 'boats') ? 'field_boat_type' : 'field_airplane_type';
          if ($type_name && isset($type_map[$type_name])) {
            $fields[$type_field] = [['target_id' => $type_map[$type_name]]];
          }
          $mission_names = $model['mission_types'] ?? [];
          $mission_refs = [];
          foreach ($mission_names as $mn) {
            if (isset($mission_map[$mn])) {
              $mission_refs[] = ['target_id' => $mission_map[$mn]];
            }
          }
          if ($mission_refs) {
            $fields['field_mission_type'] = $mission_refs;
          }
        }
        Term::create($fields)->save();
        $models_created++;
      }

      $processed++;

      // Free memory every 100 iterations.
      if ($processed % 100 === 0) {
        $this->output()->writeln(sprintf('Processed %d models...', $processed));
        $term_storage->resetCache();
        gc_collect_cycles();
      }
    }

    $this->logger()->success(sprintf('Import complete. Created %d new models (and %d brands on the fly). Total records processed: %d.', $models_created, $brands_created_on_the_fly, $processed));
  }

  /**
   * Imports car versions from JSON and links them to models.
   *
   * @param array $options
   *   An associative array of options whose keys are the option names.
   *
   * @option collection
   *   The collection type ('cars', 'airplanes', 'boats').
   *
   * @command dynamic-facet-cascade:import-versions
   * @aliases dfc-import-versions,dfciv
   * @usage drush dfc-import-versions --collection=airplanes
   */
  public function importVersions(array $options = ['collection' => 'cars']) {
    $collection = $options['collection'] ?? 'cars';
    $valid_collections = ['cars', 'airplanes', 'boats'];
    if (!in_array($collection, $valid_collections)) {
      $this->logger()->error(sprintf('Invalid collection "%s". Allowed collections: %s', $collection, implode(', ', $valid_collections)));
      return;
    }

    // Singular prefix mapping
    $prefix_map = [
      'cars' => 'car',
      'airplanes' => 'airplane',
      'boats' => 'boat',
    ];
    $prefix = $prefix_map[$collection];
    $label_prefix = ucfirst($prefix);

    $brands_vid = $prefix . '_brands';
    $models_vid = $prefix . '_models';
    $versions_vid = $prefix . '_versions';

    $brands_label = $label_prefix . ' Brands';
    $models_label = $label_prefix . ' Models';
    $versions_label = $label_prefix . ' Versions';

    $this->output()->writeln(sprintf('Starting import of %s versions from JSON...', $collection));

    // 1. Ensure vocabularies exist.
    $this->createVocabulary($brands_vid, $brands_label);
    $this->createVocabulary($models_vid, $models_label);
    $this->createVocabulary($versions_vid, $versions_label);

    // 2. Ensure fields exist.
    $this->createEntityReferenceField('field_brand', 'taxonomy_term', $models_vid, 'Brand Reference', $brands_vid);
    $this->createEntityReferenceField('field_model', 'taxonomy_term', $versions_vid, 'Model Reference', $models_vid);

    // 3. Clean up the versions vocabulary first.
    $term_storage = $this->entityTypeManager->getStorage('taxonomy_term');
    $tids = $term_storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('vid', $versions_vid)
      ->execute();
    if (!empty($tids)) {
      $terms = $term_storage->loadMultiple($tids);
      $term_storage->delete($terms);
      $this->output()->writeln(sprintf('Deleted %d existing versions to rebuild from JSON.', count($tids)));
    }

    // 4. Resolve path.
    $module_handler = \Drupal::service('module_handler');
    $module_path = $module_handler->getModule('dynamic_facet_cascade')->getPath();
    $versions_filepath = \Drupal::root() . '/' . $module_path . '/collections/' . $collection . '/vocabulary_versions.json';

    if (!file_exists($versions_filepath)) {
      $this->logger()->error(sprintf('Missing versions JSON file at: %s', $versions_filepath));
      return;
    }

    $versions_data = json_decode(file_get_contents($versions_filepath), TRUE);
    if (!is_array($versions_data)) {
      $this->logger()->error('Invalid JSON structure in vocabulary_versions.json');
      return;
    }

    $processed = 0;
    $versions_created = 0;
    $versions_updated = 0;
    $models_created_on_the_fly = 0;

    // In-memory maps to avoid repeated DB queries.
    $version_name_map = [];  // lowercase name => tid (for deduplication)
    $model_name_map   = [];  // lowercase name => tid

    // Seed model map from existing terms.
    foreach ($term_storage->loadByProperties(['vid' => $models_vid]) as $mt) {
      $model_name_map[strtolower(trim($mt->label()))] = $mt->id();
    }

    foreach ($versions_data as $version_item) {
      $version_name = trim($version_item['name']);
      $parent_model_name = trim($version_item['parent_name']);

      if (empty($version_name) || empty($parent_model_name)) {
        continue;
      }

      // Resolve model term ID.
      $model_key = strtolower($parent_model_name);
      if (isset($model_name_map[$model_key])) {
        $model_term_id = $model_name_map[$model_key];
      }
      else {
        // Create missing model.
        $model_term = Term::create([
          'name' => $parent_model_name,
          'vid' => $models_vid,
          'langcode' => 'en',
          'status' => 1,
        ]);
        $model_term->save();
        $model_term_id = $model_term->id();
        $model_name_map[$model_key] = $model_term_id;
        $models_created_on_the_fly++;
      }

      // Deduplicate versions by name: reuse existing term, add model to field_model.
      $version_key = strtolower($version_name);
      if (isset($version_name_map[$version_key])) {
        $vterm = $term_storage->load($version_name_map[$version_key]);
        $current_refs = array_column($vterm->get('field_model')->getValue(), 'target_id');
        if (!in_array($model_term_id, $current_refs)) {
          $current_refs[] = $model_term_id;
          $vterm->set('field_model', array_map(fn($id) => ['target_id' => $id], $current_refs));
          $vterm->save();
          $versions_updated++;
        }
      }
      else {
        $vterm = Term::create([
          'name' => $version_name,
          'vid' => $versions_vid,
          'field_model' => [['target_id' => $model_term_id]],
          'langcode' => 'en',
          'status' => 1,
        ]);
        $vterm->save();
        $version_name_map[$version_key] = $vterm->id();
        $versions_created++;
      }

      $processed++;
      if ($processed % 200 === 0) {
        $this->output()->writeln(sprintf('Processed %d version rows...', $processed));
        $term_storage->resetCache();
        gc_collect_cycles();
      }
    }

    $this->logger()->success(sprintf(
      'Import complete. Created %d versions, updated %d (multi-model), %d models on the fly. Total rows: %d.',
      $versions_created, $versions_updated, $models_created_on_the_fly, $processed
    ));
  }

  /**
   * Classifies existing car content using the taxonomy vocabularies.
   *
   * @command dynamic-facet-cascade:classify-content
   * @aliases dfc-classify,dfcc
   * @usage drush dfc-classify
   */
  public function classifyContent() {
    $this->output()->writeln('Starting classification of existing car content...');

    // 1. Ensure field_era exists on node type car
    $this->createVocabulary('car_eras', 'Car Eras');
    $this->createEntityReferenceField('field_era', 'node', 'car', 'Era', 'car_eras');

    $node_storage = $this->entityTypeManager->getStorage('node');
    $term_storage = $this->entityTypeManager->getStorage('taxonomy_term');

    // Load all car nodes
    $nids = $node_storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('type', 'car')
      ->execute();

    if (empty($nids)) {
      $this->logger()->warning('No car nodes found to classify.');
      return;
    }

    $nodes = $node_storage->loadMultiple($nids);
    $this->output()->writeln(sprintf('Found %d car nodes to process.', count($nodes)));

    // Load brands, models, versions, years, eras into memory for fast lookup
    $brands = $term_storage->loadByProperties(['vid' => 'car_brands']);
    $brands_map = [];
    foreach ($brands as $b) {
      $brands_map[strtolower($b->label())] = $b->id();
    }

    $years = $term_storage->loadByProperties(['vid' => 'car_years']);
    $years_map = [];
    foreach ($years as $y) {
      $years_map[trim($y->label())] = $y->id();
    }

    $eras = $term_storage->loadByProperties(['vid' => 'car_eras']);
    $eras_map = [];
    foreach ($eras as $e) {
      $eras_map[trim($e->label())] = $e->id();
    }

    $processed = 0;
    foreach ($nodes as $node) {
      $title = trim($node->label());
      $this->output()->writeln(sprintf('Processing node: "%s"', $title));

      // Extract 4-digit year
      $year = NULL;
      if (preg_match('/\b(19\d{2}|20\d{2})\b/', $title, $matches)) {
        $year = $matches[1];
      }

      // Extract brand name prefix
      $brand_name = NULL;
      $brand_id = NULL;
      // Titles are "YEAR BRAND MODEL VERSION" — strip the year first so brand
      // lookup can match at the start of the remaining string.
      $title_for_brand = $year ? trim(str_replace($year, '', $title)) : $title;
      foreach ($brands_map as $b_name => $bid) {
        if (stripos($title_for_brand, $b_name) === 0) {
          $brand_name = $b_name;
          $brand_id = $bid;
          break;
        }
      }

      if (!$brand_id) {
        $this->logger()->warning(sprintf('Could not infer brand from title: "%s". Skipping.', $title));
        continue;
      }

      // Strip brand name and year from title to get remaining "{Model} {Version}"
      $remaining = $title;
      $remaining = preg_replace('/' . preg_quote($brand_name, '/') . '/i', '', $remaining, 1);
      if ($year) {
        $remaining = str_replace($year, '', $remaining);
      }
      $remaining = trim(preg_replace('/\s+/', ' ', $remaining));

      // -----------------------------------------------------------------------
      // Taxonomy-aware matching: try every (model, version) pair for this brand
      // and find the one whose concatenation best matches $remaining.
      // This correctly handles versions like "Cross XSE" where the sub-model
      // name is part of the version string, not a separate model entry.
      // -----------------------------------------------------------------------
      $model_id = NULL;
      $model_name = NULL;
      $matched_version_name = NULL;

      // Load all models for this brand.
      $brand_model_tids = $term_storage->getQuery()
        ->accessCheck(FALSE)
        ->condition('vid', 'car_models')
        ->condition('field_brand', $brand_id)
        ->execute();

      $best_match_len = 0;

      foreach ($term_storage->loadMultiple($brand_model_tids) as $model_term) {
        $m_name = $model_term->label();
        $m_lower = strtolower($m_name);
        $remaining_lower = strtolower($remaining);

        // Load versions for this model.
        $ver_tids = $term_storage->getQuery()
          ->accessCheck(FALSE)
          ->condition('vid', 'car_versions')
          ->condition('field_model', $model_term->id())
          ->execute();

        foreach ($term_storage->loadMultiple($ver_tids) as $ver_term) {
          $v_name = $ver_term->label();
          $candidate = $m_lower . ' ' . strtolower($v_name);
          $candidate_len = strlen($candidate);

          // Exact match wins; longer exact matches beat shorter ones.
          if ($remaining_lower === $candidate && $candidate_len > $best_match_len) {
            $best_match_len = $candidate_len;
            $model_id = $model_term->id();
            $model_name = $m_name;
            $matched_version_name = $v_name;
          }
        }

        // Also try matching just the model name (no version suffix) for cases
        // where the title only contains brand + model (e.g. "Toyota Camry").
        if ($remaining_lower === $m_lower && strlen($m_lower) > $best_match_len) {
          $best_match_len = strlen($m_lower);
          $model_id = $model_term->id();
          $model_name = $m_name;
          $matched_version_name = NULL;
        }
      }

      // -----------------------------------------------------------------------
      // Fallback: no taxonomy match — derive model/version from string parsing.
      // Load all version labels (longest-first) and look for a suffix match.
      // -----------------------------------------------------------------------
      if ($model_id === NULL) {
        $all_ver_tids = $term_storage->getQuery()
          ->accessCheck(FALSE)
          ->condition('vid', 'car_versions')
          ->execute();
        $ver_suffix_map = [];
        foreach ($term_storage->loadMultiple($all_ver_tids) as $vt) {
          $lbl = trim($vt->label());
          $ver_suffix_map[strtolower($lbl)] = $lbl;
        }
        foreach (['Lariat', 'Sport', 'LE', 'XLE', 'SE', 'XSE', 'GT', 'LX', 'EX', 'Touring', 'Limited', 'XL', 'XLT'] as $cv) {
          $ver_suffix_map[strtolower($cv)] = $cv;
        }
        uksort($ver_suffix_map, fn($a, $b) => strlen($b) <=> strlen($a));

        foreach ($ver_suffix_map as $lower_v => $v_name) {
          if (preg_match('/\b' . preg_quote($v_name, '/') . '$/i', $remaining)) {
            $matched_version_name = $v_name;
            break;
          }
        }

        $model_name = $remaining;
        if ($matched_version_name !== NULL) {
          $model_name = trim(substr($remaining, 0, -strlen($matched_version_name)));
        }
        if (empty($model_name)) {
          $model_name = $remaining;
        }

        // Lookup or create model term.
        $fb_model_tids = $term_storage->getQuery()
          ->accessCheck(FALSE)
          ->condition('vid', 'car_models')
          ->condition('name', $model_name)
          ->condition('field_brand', $brand_id)
          ->execute();
        if (!empty($fb_model_tids)) {
          $model_id = reset($fb_model_tids);
        }
        else {
          $new_model = Term::create([
            'name' => $model_name,
            'vid' => 'car_models',
            'field_brand' => $brand_id,
            'langcode' => 'en',
            'status' => 1,
          ]);
          $new_model->save();
          $model_id = $new_model->id();
          $this->output()->writeln(sprintf('  [Fallback] Created model term: "%s" (%d)', $model_name, $model_id));
        }
      }

      if ($matched_version_name === NULL) {
        $matched_version_name = 'Base';
      }

      $version_id = NULL;
      $v_tids = $term_storage->getQuery()
        ->accessCheck(FALSE)
        ->condition('vid', 'car_versions')
        ->condition('name', $matched_version_name)
        ->condition('field_model', $model_id)
        ->execute();
      if (!empty($v_tids)) {
        $version_id = reset($v_tids);
      }
      else {
        // Create version
        $v_term = Term::create([
          'name' => $matched_version_name,
          'vid' => 'car_versions',
          'field_model' => $model_id,
          'langcode' => 'en',
          'status' => 1,
        ]);
        $v_term->save();
        $version_id = $v_term->id();
        $this->output()->writeln(sprintf('  Created version term: "%s" (%d)', $matched_version_name, $version_id));
      }

      // Lookup or create year term
      $year_id = NULL;
      if ($year) {
        if (isset($years_map[$year])) {
          $year_id = $years_map[$year];
        }
        else {
          $y_term = Term::create([
            'name' => $year,
            'vid' => 'car_years',
          ]);
          $y_term->save();
          $year_id = $y_term->id();
          $years_map[$year] = $year_id;
          $this->output()->writeln(sprintf('  Created year term: "%s" (%d)', $year, $year_id));
        }
      }

      // Determine Era
      $era_id = NULL;
      if ($year) {
        $era_name = $this->getEraForYear((int) $year);
        if ($era_name) {
          if (isset($eras_map[$era_name])) {
            $era_id = $eras_map[$era_name];
          }
          else {
            $e_term = Term::create([
              'name' => $era_name,
              'vid' => 'car_eras',
            ]);
            $e_term->save();
            $era_id = $e_term->id();
            $eras_map[$era_name] = $era_id;
            $this->output()->writeln(sprintf('  Created era term: "%s" (%d)', $era_name, $era_id));
          }
        }
      }

      // Set fields on the node
      $node->set('field_brand', $brand_id);
      $node->set('field_model', $model_id);
      $node->set('field_version', $version_id);
      if ($year_id) {
        $node->set('field_year', $year_id);
      }
      if ($era_id) {
        $node->set('field_era', $era_id);
      }
      $node->save();
      $processed++;

      $this->output()->writeln(sprintf('  Classified successfully: Brand=%d, Model=%d, Version=%d, Year=%s, Era=%s', 
        $brand_id, $model_id, $version_id, $year_id ?: 'N/A', $era_id ?: 'N/A'));
    }

    $this->logger()->success(sprintf('Content classification complete. Successfully classified %d nodes.', $processed));

    // Re-index Search API
    $this->output()->writeln('Triggering Search API indexing...');
    $index = Index::load('car_index');
    if ($index) {
      $index->reindex();
      $index->indexItems();
      $this->logger()->success('Search API index "car_index" updated and re-indexed.');
    }
  }

  /**
   * Helper to get or create a taxonomy term.
   */
  protected function getOrCreateTerm($name, $vid, array $extra_fields = []) {
    $term_storage = $this->entityTypeManager->getStorage('taxonomy_term');
    $query = $term_storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('vid', $vid)
      ->condition('name', $name);
    
    // If referencing model/brand, add those conditions to uniquely locate it
    foreach ($extra_fields as $field_name => $val) {
      $query->condition($field_name, $val);
    }

    $tids = $query->execute();
    if (!empty($tids)) {
      return reset($tids);
    }

    $values = [
      'vid' => $vid,
      'name' => $name,
    ];
    foreach ($extra_fields as $field_name => $val) {
      $values[$field_name] = $val;
    }
    $term = Term::create($values);
    $term->save();
    return $term->id();
  }

  /**
   * Helper to map a year to its era string.
   */
  protected function getEraForYear($year) {
    if ($year >= 1950 && $year <= 1954) return '1950-1954';
    if ($year >= 1955 && $year <= 1959) return '1955-1959';
    if ($year >= 1960 && $year <= 1964) return '1960-1964';
    if ($year >= 1965 && $year <= 1969) return '1965-1969';
    if ($year >= 1970 && $year <= 1974) return '1970-1974';
    if ($year >= 1975 && $year <= 1979) return '1975-1979';
    if ($year >= 1980 && $year <= 1984) return '1980-1984';
    if ($year >= 1985 && $year <= 1989) return '1985-1989';
    if ($year >= 1990 && $year <= 1994) return '1990-1994';
    if ($year >= 1995 && $year <= 1999) return '1995-1999';
    if ($year >= 2000 && $year <= 2004) return '2000-2004';
    if ($year >= 2005 && $year <= 2009) return '2005-2009';
    if ($year >= 2010 && $year <= 2014) return '2010-2014';
    if ($year >= 2015 && $year <= 2019) return '2015-2019';
    if ($year >= 2020 && $year <= 2026) return '2020-2026';
    return NULL;
  }

}

