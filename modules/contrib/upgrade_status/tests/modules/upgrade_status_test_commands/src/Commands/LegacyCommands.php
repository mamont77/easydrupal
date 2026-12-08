<?php

namespace Drupal\upgrade_status_test_commands\Commands;

use Drush\Commands\DrushCommands;

/**
 * Drush commands of a service in the drush.services.yml file.
 */
class LegacyCommands extends DrushCommands {

  /**
   * A command of a service.
   *
   * @command us-test:legacy
   */
  public function legacy(): void {
  }

}
