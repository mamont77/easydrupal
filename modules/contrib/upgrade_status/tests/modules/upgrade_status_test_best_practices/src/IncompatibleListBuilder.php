<?php

declare(strict_types=1);

namespace Drupal\upgrade_status_test_best_practices;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityListBuilder;

/**
 * Code that has a fatal error in Drupal 12.
 */
class IncompatibleListBuilder extends EntityListBuilder {

  /**
   * {@inheritdoc}
   */
  protected function getDefaultOperations(EntityInterface $entity) {
    $cacheability = new CacheableMetadata();
    $cacheability->addCacheableDependency(new \stdClass());
    return parent::getDefaultOperations($entity);
  }

}
