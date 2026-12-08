<?php

namespace Drupal\upgrade_status_test_commands\Drush\Generators;

use DrupalCodeGenerator\Asset\AssetCollection;
use DrupalCodeGenerator\Attribute\Generator;

/**
 * A generator for the generate command of Drush.
 */
#[Generator(name: 'us-test:generator')]
final class TestGenerator extends BaseGenerator {

  /**
   * {@inheritdoc}
   */
  protected function generate(array &$vars, AssetCollection $assets): void {
  }

}
