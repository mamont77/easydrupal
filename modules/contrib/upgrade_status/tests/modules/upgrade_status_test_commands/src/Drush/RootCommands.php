<?php

namespace Drupal\upgrade_status_test_commands\Drush;

use Drush\Attributes as CLI;
use Drush\Commands\DrushCommands;

/**
 * Drush commands in a file directly in the src/Drush directory.
 */
final class RootCommands extends DrushCommands {

  /**
   * A command in the src/Drush directory.
   */
  #[CLI\Command(name: 'us-test:root')]
  public function root(): void {
  }

}
