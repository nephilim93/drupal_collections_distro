<?php

namespace Drupal\dynamic_facet_cascade;

use Drupal\Core\Config\Entity\ConfigEntityListBuilder;
use Drupal\Core\Entity\EntityInterface;

/**
 * Provides a listing of Dynamic Facet Cascade Preset entities.
 */
class DynamicFacetCascadePresetListBuilder extends ConfigEntityListBuilder {

  /**
   * {@inheritdoc}
   */
  public function buildHeader() {
    $header['label'] = $this->t('Preset');
    $header['id'] = $this->t('Machine name');
    $header['search_view_path'] = $this->t('Search View Path');
    return $header + parent::buildHeader();
  }

  /**
   * {@inheritdoc}
   */
  public function buildRow(EntityInterface $entity) {
    $row['label'] = $entity->label();
    $row['id'] = $entity->id();
    $row['search_view_path'] = $entity->get('search_view_path');
    return $row + parent::buildRow($entity);
  }

}
