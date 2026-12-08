<?php

namespace Drupal\upgrade_status_test_commands\Drush\Commands;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * A Drush command that is a class. The module has no dr command for it.
 */
#[AsCommand(name: 'us-test:console', aliases: ['us-tco'])]
final class ConsoleOnlyCommand extends Command {

  /**
   * {@inheritdoc}
   */
  protected function execute(InputInterface $input, OutputInterface $output): int {
    return Command::SUCCESS;
  }

}
