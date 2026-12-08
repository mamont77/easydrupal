<?php

namespace Drupal\upgrade_status_test_commands\Command\Sub;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * A dr command that is a service with the tag and sets the name in the code.
 */
class ConfiguredCommand extends Command {

  /**
   * {@inheritdoc}
   */
  protected function configure(): void {
    $this
      ->setName('us-test:configured')
      ->setAliases(['us-tc'])
      ->setDescription('A command (with brackets, and a comma) in the text.');
  }

  /**
   * {@inheritdoc}
   */
  protected function execute(InputInterface $input, OutputInterface $output): int {
    return Command::SUCCESS;
  }

}
