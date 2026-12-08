<?php

namespace Drupal\upgrade_status_test_commands_sub\Drush\Commands;

use Drush\Attributes\Command;
use Drush\Commands\DrushCommands;

/**
 * Drush commands of a submodule.
 */
final class SubCommands extends DrushCommands {

  /**
   * A command with the attribute of Drush, without the namespace alias.
   */
  #[Command('us-test-sub:run', ['us-tsr'])]
  public function run(): void {
  }

}
