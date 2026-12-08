<?php

namespace Drupal\Tests\upgrade_status\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\upgrade_status\DeprecationMessage;
use Drupal\upgrade_status\ProjectCollector;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests finding the code of a project that only works with Drush 13.
 *
 * @group upgrade_status
 */
#[RunTestsInSeparateProcesses]
#[Group('upgrade_status')]
final class DrushDeprecationAnalyzerTest extends KernelTestBase {

  /**
   * Modules to test.
   *
   * @var array
   */
  protected static $modules = [
    'upgrade_status',
  ];

  /**
   * The name of the test module.
   */
  private const MODULE = 'upgrade_status_test_commands';

  /**
   * Tests which commands are reported.
   */
  public function testCommands(): void {
    $extension = $this->container->get('extension.list.module')->get(self::MODULE);
    $path = $extension->getPath();
    $analyzer = $this->container->get('upgrade_status.drush_deprecation_analyzer');

    $deprecations = $analyzer->analyze($extension);
    // Drush 13 works with Drupal 11, and Drupal 12 has no Drush commands of
    // modules already.
    if (ProjectCollector::getDrupalCoreMajorVersion() !== 11) {
      $this->assertSame([], $deprecations);
      return;
    }

    $guide = 'https://www.drupal.org/docs/develop/drupal-apis/command-line-interface-cli-api/drush-command-porting-guide-to-the-new-dr-drupal-core-cli';
    $method = static fn (string $name): string => "The $name command is only for Drush. Move the command to a Symfony Console class in src/Command, for vendor/bin/dr in Drupal core. To keep the command in Drush 13, add a class in src/Drush/Commands that extends the new class. See $guide.";
    $class = "The us-test:console command is only for Drush. Move the class to src/Command, for vendor/bin/dr in Drupal core. To keep the command in Drush 13, add a class in src/Drush/Commands that extends the moved class. See $guide.";
    $subscriber = 'Use an event subscriber for the events of Symfony Console, which vendor/bin/dr dispatches. See https://www.drush.org/15.x/subscribers/.';
    $hook = static fn (string $type, string $target): string => "The $type hook for $target is only for Drush. Drush 15, the version for Drupal 12, does not load the hooks of modules. $subscriber";
    $drush = "$path/src/Drush";
    // us-test:both is not reported: the project has the command for dr too,
    // so the Drush command is only kept for Drush 13. The submodule is not
    // installed, and the command of the submodule is reported too.
    $this->assertSame(
      [
        "$path/modules/upgrade_status_test_commands_sub/src/Drush/Commands/SubCommands.php:16 " . $method('us-test-sub:run'),
        "$path/src/Commands/LegacyCommands.php:15 " . $method('us-test:legacy'),
        "$drush/CommandInfoAlterers/TestCommandInfoAlterer.php:11 The TestCommandInfoAlterer command info alterer is only for Drush. Drush 15, the version for Drupal 12, does not load the command info alterers of modules. $subscriber",
        "$drush/Commands/ConsoleOnlyCommand.php:13 $class",
        "$drush/Commands/TestCommands.php:16 " . $method('us-test:attribute'),
        "$drush/Commands/TestCommands.php:24 " . $method('us-test:annotated'),
        "$drush/Generators/TestGenerator.php:12 The TestGenerator generator is only for Drush. Drush 15, the version for Drupal 12, has no generate command, and does not load the generators of modules.",
        "$drush/Hooks/TestHooks.php:17 " . $hook('post-command', 'cache:rebuild'),
        "$drush/Hooks/TestHooks.php:24 " . $hook('init', 'all commands'),
        "$drush/Hooks/TestHooks.php:31 " . $hook('on-event', 'cache-clear'),
        "$drush/Listeners/Sub/TestListener.php:12 The TestListener listener is only for Drush. Drush 15, the version for Drupal 12, does not load the listeners of modules. $subscriber",
        "$drush/RootCommands.php:16 " . $method('us-test:root'),
      ],
      array_map(static fn (DeprecationMessage $message): string => $message->getFile() . ':' . $message->getLine() . ' ' . $message->getMessage(), $deprecations),
    );
    foreach ($deprecations as $deprecation) {
      $this->assertSame('DrushDeprecationAnalyzer', $deprecation->getAnalyzer());
    }

    // A project without commands.
    $this->assertSame([], $analyzer->analyze($this->container->get('extension.list.module')->get('upgrade_status_test_error')));
  }

  /**
   * Tests the category of the message.
   */
  public function testCategory(): void {
    $categorizer = $this->container->get('upgrade_status.message_categorizer');
    $text = 'The us-test:legacy command is only for Drush. Move the command to a Symfony Console class in src/Command, for vendor/bin/dr in Drupal core.';

    // The fix works on all Drupal versions, so the message is in the same
    // category as a deprecation that can be fixed now.
    $custom = $this->container->get('extension.list.module')->get(self::MODULE);
    $this->assertFalse(ProjectCollector::isContributed($custom));
    $this->assertSame([$text, 'safe'], $categorizer->categorize($text, $custom));

    $contrib = clone $custom;
    $contrib->info['upgrade_status_type'] = ProjectCollector::TYPE_CONTRIB;
    $this->assertTrue(ProjectCollector::isContributed($contrib));
    $this->assertSame([$text, 'old'], $categorizer->categorize($text, $contrib));

    // The messages for hooks, listeners and command info alterers are in the
    // same category. Generators have nothing to move to, so the message for
    // a generator is to check manually.
    foreach ([
      'The post-command hook for cache:rebuild is only for Drush.',
      'The init hook for all commands is only for Drush.',
      'The TestListener listener is only for Drush.',
      'The TestCommandInfoAlterer command info alterer is only for Drush.',
    ] as $other) {
      $this->assertSame([$other, 'safe'], $categorizer->categorize($other, $custom));
    }
    $generator = 'The TestGenerator generator is only for Drush.';
    $this->assertSame([$generator, 'uncategorized'], $categorizer->categorize($generator, $custom));

    // With this message only, the next step of the project is to fix
    // manually, and the message is counted as an error.
    $result = $categorizer->categorizeResults([
      'data' => [
        'files' => ['src/Drush/Commands/TestCommands.php' => ['messages' => [['message' => $text, 'line' => 16]]]],
        'totals' => [],
      ],
    ], $custom);
    $this->assertSame(ProjectCollector::NEXT_MANUAL, $result['data']['totals']['upgrade_status_next']);
    $this->assertSame(1, $result['data']['totals']['upgrade_status_split']['error']);
    $this->assertArrayNotHasKey('warning', $result['data']['totals']['upgrade_status_split']);
  }

}
