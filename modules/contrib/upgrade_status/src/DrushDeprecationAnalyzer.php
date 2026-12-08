<?php

declare(strict_types=1);

namespace Drupal\upgrade_status;

use Drupal\Core\Extension\Extension;

/**
 * The analyzer of the code of projects that only works with Drush 13.
 *
 * Drush 13 does not work with Drupal 12. Drush 15 does, and only adds commands
 * to vendor/bin/dr of Drupal core: the commands, hooks, listeners, command
 * info alterers and generators of modules are not loaded. This is not a
 * deprecation of Drupal core, so PHPStan can't find it.
 *
 * See CommandFinder::findDrushOnlyCode() for the code that is kept for
 * Drush 13 and is not reported.
 */
final class DrushDeprecationAnalyzer implements AnalyzerInterface {

  use ExtensionAnalyzerTrait;

  /**
   * The guide to move Drush commands to vendor/bin/dr.
   */
  private const GUIDE = 'https://www.drupal.org/docs/develop/drupal-apis/command-line-interface-cli-api/drush-command-porting-guide-to-the-new-dr-drupal-core-cli';

  /**
   * The documentation of event subscribers for the events of Symfony Console.
   */
  private const SUBSCRIBERS = 'https://www.drush.org/15.x/subscribers/';

  /**
   * The messages, keyed by the type of the code.
   *
   * MessageCategorizer::NEXT_MAJOR_MESSAGES has patterns for these messages,
   * apart from the one for generators.
   */
  private const MESSAGES = [
    'method' => 'The %s command is only for Drush. Move the command to a Symfony Console class in src/Command, for vendor/bin/dr in Drupal core. To keep the command in Drush 13, add a class in src/Drush/Commands that extends the new class. See ' . self::GUIDE . '.',
    CommandFinder::COMMAND => 'The %s command is only for Drush. Move the class to src/Command, for vendor/bin/dr in Drupal core. To keep the command in Drush 13, add a class in src/Drush/Commands that extends the moved class. See ' . self::GUIDE . '.',
    CommandFinder::HOOK => 'The %s hook for %s is only for Drush. Drush 15, the version for Drupal 12, does not load the hooks of modules. Use an event subscriber for the events of Symfony Console, which vendor/bin/dr dispatches. See ' . self::SUBSCRIBERS . '.',
    CommandFinder::LISTENER => 'The %s listener is only for Drush. Drush 15, the version for Drupal 12, does not load the listeners of modules. Use an event subscriber for the events of Symfony Console, which vendor/bin/dr dispatches. See ' . self::SUBSCRIBERS . '.',
    CommandFinder::COMMAND_INFO_ALTERER => 'The %s command info alterer is only for Drush. Drush 15, the version for Drupal 12, does not load the command info alterers of modules. Use an event subscriber for the events of Symfony Console, which vendor/bin/dr dispatches. See ' . self::SUBSCRIBERS . '.',
    CommandFinder::GENERATOR => 'The %s generator is only for Drush. Drush 15, the version for Drupal 12, has no generate command, and does not load the generators of modules.',
  ];

  /**
   * Constructs a new Drush analyzer.
   *
   * @param \Drupal\upgrade_status\CommandFinder $commandFinder
   *   The command finder.
   */
  public function __construct(
    private readonly CommandFinder $commandFinder,
  ) {}

  /**
   * Analyzes the code of a project for Drush.
   *
   * @param \Drupal\Core\Extension\Extension $extension
   *   The project to be analyzed.
   *
   * @return \Drupal\upgrade_status\DeprecationMessage[]
   *   A list of deprecation messages.
   */
  public function analyze(Extension $extension): array {
    // Drush 13 works with Drupal 11, so there is nothing to do before that.
    // On Drupal 12 this code is not loaded already, which is not about the
    // next major version.
    if (ProjectCollector::getDrupalCoreMajorVersion() !== 11) {
      return [];
    }
    $deprecations = [];
    foreach ($this->commandFinder->findDrushOnlyCode($extension) as $item) {
      $key = $item['method'] ? 'method' : $item['type'];
      // A hook without a target, or with *, is for all commands.
      $target = in_array($item['target'], [NULL, '*'], TRUE) ? 'all commands' : $item['target'];
      $message = sprintf(self::MESSAGES[$key], $item['name'], $target);
      $deprecations[] = new DeprecationMessage($message, $item['file'], $item['line'], 'DrushDeprecationAnalyzer');
    }
    return $deprecations;
  }

}
