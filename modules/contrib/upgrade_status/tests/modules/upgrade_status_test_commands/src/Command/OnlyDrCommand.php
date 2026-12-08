<?php

namespace Drupal\upgrade_status_test_commands\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * A dr command with the name and an alias as the first argument.
 */
#[AsCommand('us-test:dr-only|us-tdo', 'A command only for dr.')]
final class OnlyDrCommand extends Command {

  /**
   * {@inheritdoc}
   */
  protected function execute(InputInterface $input, OutputInterface $output): int {
    return Command::SUCCESS;
  }

}
