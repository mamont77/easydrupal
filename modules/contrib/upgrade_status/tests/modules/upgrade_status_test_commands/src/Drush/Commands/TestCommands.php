<?php

namespace Drupal\upgrade_status_test_commands\Drush\Commands;

use Drush\Attributes as CLI;
use Drush\Commands\DrushCommands;

/**
 * Drush commands that are methods of a command file.
 */
final class TestCommands extends DrushCommands {

  /**
   * A command with the attribute of Drush.
   */
  #[CLI\Command(name: 'us-test:attribute', aliases: ['us-ta'])]
  #[CLI\Usage(name: 'drush us-test:attribute', description: 'Runs the command.')]
  public function attribute(): void {
  }

  /**
   * A command with annotations.
   *
   * @command us-test:annotated
   * @aliases us-tan, us-tan2
   * @usage drush us-test:annotated
   *   Runs the command.
   */
  public function annotated(): void {
  }

  /**
   * Not a command: the @command annotation is only named in this text.
   */
  public function helper(): void {
  }

}
