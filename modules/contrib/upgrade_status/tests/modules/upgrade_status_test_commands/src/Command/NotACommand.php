<?php

namespace Drupal\upgrade_status_test_commands\Command;

use Symfony\Component\Console\Command\Command;

/**
 * Not a dr command: it has no attribute and is not a service with the tag.
 */
class NotACommand extends Command {

  /**
   * {@inheritdoc}
   */
  protected function configure(): void {
    $this->setName('us-test:not-a-command');
  }

}
