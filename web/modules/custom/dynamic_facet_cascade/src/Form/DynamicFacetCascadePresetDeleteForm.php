<?php

namespace Drupal\dynamic_facet_cascade\Form;

use Drupal\Core\Entity\EntityDeleteForm;
use Drupal\Core\Url;

/**
 * Builds the form to delete Dynamic Facet Cascade Preset entities.
 */
class DynamicFacetCascadePresetDeleteForm extends EntityDeleteForm {

  /**
   * {@inheritdoc}
   */
  public function getCancelUrl() {
    return new Url('entity.dynamic_facet_cascade_preset.collection');
  }

  /**
   * {@inheritdoc}
   */
  public function getConfirmText() {
    return $this->t('Delete');
  }

  /**
   * {@inheritdoc}
   */
  public function getQuestion() {
    return $this->t('Are you sure you want to delete the configuration preset %name?', [
      '%name' => $this->entity->label(),
    ]);
  }

}
