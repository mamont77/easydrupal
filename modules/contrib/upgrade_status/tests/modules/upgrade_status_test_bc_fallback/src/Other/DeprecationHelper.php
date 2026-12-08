<?php

declare(strict_types=1);

namespace Drupal\upgrade_status_test_bc_fallback\Other;

/**
 * Has the name of the deprecation helper, in another namespace.
 */
final class DeprecationHelper {

  /**
   * Has the name of the method of the deprecation helper.
   */
  public static function backwardsCompatibleCall(string $current_version, string $deprecated_version, callable $current_callable, callable $deprecated_callable): mixed {
    return $deprecated_callable();
  }

}
