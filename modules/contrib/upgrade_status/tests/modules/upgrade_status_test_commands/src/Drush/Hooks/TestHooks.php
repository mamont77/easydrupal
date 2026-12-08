<?php

namespace Drupal\upgrade_status_test_commands\Drush\Hooks;

use Consolidation\AnnotatedCommand\Hooks\HookManager;
use Drush\Attributes as CLI;
use Drush\Commands\DrushCommands;

/**
 * Drush hooks for commands of the module and for other commands.
 */
final class TestHooks extends DrushCommands {

  /**
   * A hook for a command of Drush.
   */
  #[CLI\Hook(type: HookManager::POST_COMMAND_HOOK, target: 'cache:rebuild')]
  public function postCacheRebuild(): void {
  }

  /**
   * A hook for all commands.
   */
  #[CLI\Hook(HookManager::INITIALIZE)]
  public function init(): void {
  }

  /**
   * A hook with an annotation for an event.
   *
   * @hook on-event cache-clear
   */
  public function cacheTypes(): void {
  }

  /**
   * A hook for a command of the module, by the alias.
   *
   * @hook validate us-ta
   */
  public function validateAttribute(): void {
  }

}
