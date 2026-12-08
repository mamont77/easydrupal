<?php

namespace Drupal\upgrade_status_test_commands\Drush\Commands;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * A Drush command that is a class. The module has it for dr too.
 */
#[AsCommand(
  name: self::NAME,
  description: 'A command for Drush and for dr.',
  aliases: ['us-tb', 'us-tb-old'],
)]
final class BothCommand extends Command {

  const NAME = 'us-test:both';

  /**
   * {@inheritdoc}
   */
  protected function execute(InputInterface $input, OutputInterface $output): int {
    return Command::SUCCESS;
  }

}
