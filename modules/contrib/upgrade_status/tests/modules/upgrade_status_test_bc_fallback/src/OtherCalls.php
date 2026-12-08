<?php

declare(strict_types=1);

namespace Drupal\upgrade_status_test_bc_fallback;

use Drupal\Core\Database\Connection;
use Drupal\upgrade_status_test_bc_fallback\Other\DeprecationHelper;

/**
 * Calls methods that are not the one of the deprecation helper.
 */
final class OtherCalls {

  /**
   * Uses deprecated code in calls that are reported.
   */
  public function run(Connection $database): array {
    $first = $this->backwardsCompatibleCall(\Drupal::VERSION, '11.2.0', fn() => 1, fn() => $database->query('SELECT 1')->fetchAll(\PDO::FETCH_ASSOC));
    $second = self::backwardsCompatibleCall(\Drupal::VERSION, '11.2.0', fn() => 1, fn() => $_SESSION['upgrade_status_test_self']);
    $third = DeprecationHelper::backwardsCompatibleCall(\Drupal::VERSION, '11.2.0', fn() => 1, fn() => $database->query('SELECT 1')->fetchAll(\PDO::FETCH_OBJ));
    $fourth = Other::backwardsCompatibleCall(\Drupal::VERSION, '11.2.0', fn() => 1, fn() => $_SESSION['upgrade_status_test_other']);
    return [$first, $second, $third, $fourth];
  }

  /**
   * Has the name of the method of the deprecation helper.
   */
  public static function backwardsCompatibleCall(string $current_version, string $deprecated_version, callable $current_callable, callable $deprecated_callable): mixed {
    return $deprecated_callable();
  }

}
