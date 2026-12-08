<?php

namespace Drupal\upgrade_status_test_commands\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * A dr command. The module has it for Drush too, with one more alias.
 */
#[AsCommand(
  name: 'us-test:both',
  description: 'A command for Drush and for dr.',
  aliases: ['us-tb'],
)]
final class BothCommand extends Command {

  /**
   * {@inheritdoc}
   */
  protected function execute(InputInterface $input, OutputInterface $output): int {
    return Command::SUCCESS;
  }

}
