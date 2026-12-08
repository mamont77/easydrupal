<?php

declare(strict_types=1);

namespace Drupal\upgrade_status_test_best_practices;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\DependencyInjection\DependencySerializationTrait;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\Logger\LoggerChannelInterface;
use Symfony\Component\Yaml\Yaml;

/**
 * Code that is not a best practice, but works in the next major version.
 */
class BestPractices {

  use DependencySerializationTrait;

  /**
   * An entity storage.
   */
  protected EntityStorageInterface $storage;

  /**
   * A logger.
   */
  protected LoggerChannelInterface $logger;

  /**
   * A private property.
   */
  private string $name = '';

  public function __construct(
    EntityTypeManagerInterface $entity_type_manager,
    LoggerChannelFactoryInterface $logger_factory,
    EntityStorageInterface $injected_storage,
  ) {
    $this->storage = $entity_type_manager->getStorage('user');
    $this->logger = $logger_factory->get('upgrade_status_test_best_practices');
  }

  /**
   * Calls functions and methods that are not recommended.
   */
  public function call(): void {
    Yaml::parse('a: b');
    // phpcs:ignore Drupal.Functions.DiscouragedFunctions.Discouraged
    fnmatch('*', $this->name);
    AccessResult::allowedIf('a' === 'b');
    unset($this->logger);
  }

  /**
   * Implements hook_form_alter().
   */
  #[Hook('form_alter')]
  public function formAlter(array $form): void {
  }

  /**
   * Implements hook_entity_operation().
   */
  #[Hook('entity_operation')]
  public function entityOperation(EntityInterface $entity): array {
    return [];
  }

  /**
   * Implements hook_entity_operation_alter().
   */
  #[Hook('entity_operation_alter')]
  public function entityOperationAlter(array &$operations, EntityInterface $entity): void {
  }

}
