<?php

namespace Drupal\upgrade_status_test_commands\Drush\Commands;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;

/**
 * Not a Drush command: the name of the file does not end in Command.php.
 */
#[AsCommand(name: 'us-test:not-loaded')]
final class NotLoaded extends Command {
}
