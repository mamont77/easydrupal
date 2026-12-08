<?php

namespace Drupal\upgrade_status_test_commands\Drush\Listeners\Sub;

use Drush\Event\ConsoleDefinitionsEvent;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * A listener of Drush, in a directory below Listeners.
 */
#[AsEventListener(method: 'alter')]
final class TestListener {

  /**
   * Changes the definitions of commands.
   */
  public function alter(ConsoleDefinitionsEvent $event): void {
  }

}
