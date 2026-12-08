<?php

namespace Drupal\upgrade_status_test_commands\Drush\CommandInfoAlterers;

use Consolidation\AnnotatedCommand\CommandInfoAltererInterface;
use Consolidation\AnnotatedCommand\Parser\CommandInfo;

/**
 * A command info alterer of Drush.
 */
final class TestCommandInfoAlterer implements CommandInfoAltererInterface {

  /**
   * {@inheritdoc}
   */
  public function alterCommandInfo(CommandInfo $commandInfo, $commandFileInstance): void {
  }

}
