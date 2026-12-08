<?php

declare(strict_types=1);

namespace Drupal\Tests\upgrade_status_test_best_practices\Kernel;

use Drupal\KernelTests\KernelTestBase;

/**
 * A test class with a name that does not end in Test.
 */
class BestPracticesTestCase extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  public static $modules = ['system'];

  /**
   * Counts with another assertion than recommended.
   */
  public function testCount(): void {
    $this->assertSame(1, count(static::$modules));
  }

}
