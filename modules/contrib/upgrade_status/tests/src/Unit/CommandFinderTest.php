<?php

namespace Drupal\Tests\upgrade_status\Unit;

use Drupal\Core\Extension\Extension;
use Drupal\Core\Extension\ModuleExtensionList;
use Drupal\Tests\UnitTestCase;
use Drupal\upgrade_status\CommandFinder;
use Drupal\upgrade_status\FileFinder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use org\bovigo\vfs\vfsStream;

/**
 * Tests finding the Drush and dr commands of projects.
 *
 * @group upgrade_status
 */
#[Group('upgrade_status')]
final class CommandFinderTest extends UnitTestCase {

  /**
   * Tests finding the commands in the code of a file.
   *
   * @param string $code
   *   The code of the file, without the opening tag.
   * @param bool $annotated
   *   Whether to find the commands of Drush that are methods.
   * @param bool $configured
   *   Whether to find a command that sets the name with setName().
   * @param array $expected
   *   The aliases of each command, keyed by the name.
   *
   * @dataProvider providerParseCommands
   */
  #[DataProvider('providerParseCommands')]
  public function testParseCommands(string $code, bool $annotated, bool $configured, array $expected): void {
    $commands = [];
    foreach (CommandFinder::parseCommands("<?php\n" . $code, $annotated, $configured) as $command) {
      $commands[$command['name']] = $command['aliases'];
    }
    $this->assertSame($expected, $commands);
  }

  /**
   * Provides code with commands.
   */
  public static function providerParseCommands(): array {
    $cases = [];

    $cases['AsCommand with named arguments'] = [
      <<<'PHP'
      #[AsCommand(
        name: 'example:run',
        description: 'Runs (the example), with [brackets].',
        aliases: ['ex-run', 'exr'],
      )]
      final class RunCommand {}
      PHP,
      FALSE, FALSE,
      ['example:run' => ['ex-run', 'exr']],
    ];

    $cases['AsCommand with positional arguments and the full name'] = [
      <<<'PHP'
      #[\Symfony\Component\Console\Attribute\AsCommand('example:run', 'Runs the example.', ['exr'])]
      final class RunCommand {}
      PHP,
      FALSE, FALSE,
      ['example:run' => ['exr']],
    ];

    $cases['AsCommand with aliases in the name'] = [
      <<<'PHP'
      #[AsCommand(name: 'example:run|exr|ex-run')]
      final class RunCommand {}
      PHP,
      FALSE, FALSE,
      ['example:run' => ['exr', 'ex-run']],
    ];

    $cases['hidden AsCommand'] = [
      <<<'PHP'
      #[AsCommand(name: '|example:run')]
      final class RunCommand {}
      PHP,
      FALSE, FALSE,
      ['example:run' => []],
    ];

    $cases['name and aliases in constants of the class'] = [
      <<<'PHP'
      #[AsCommand(name: self::NAME, aliases: [self::ALIAS, static::OTHER])]
      final class RunCommand {
        const NAME = 'example:run';
        public const string ALIAS = "exr";
        protected const OTHER = 'ex-run', UNUSED = 'no';
      }
      PHP,
      FALSE, FALSE,
      ['example:run' => ['exr', 'ex-run']],
    ];

    $cases['name in a constant of another class'] = [
      <<<'PHP'
      #[AsCommand(name: Names::RUN)]
      final class RunCommand {}
      PHP,
      FALSE, FALSE,
      ['Names::RUN' => []],
    ];

    $cases['AsCommand next to another attribute'] = [
      <<<'PHP'
      #[Deprecated('Use (something) else, please'), AsCommand(name: 'example:run')]
      final class RunCommand {}
      PHP,
      FALSE, FALSE,
      ['example:run' => []],
    ];

    $drush = <<<'PHP'
      final class ExampleCommands extends DrushCommands {

        #[CLI\Command(name: 'example:attribute', aliases: ['exa'])]
        #[CLI\Argument(name: 'name', description: 'The name: a text, with a comma.')]
        public function attribute($name) {}

        #[Command('example:short', ['exs'])]
        public function short() {}

        /**
         * Runs the example.
         *
         * @command example:annotated
         * @param string $name
         *   The name.
         * @aliases exn, ex-annotated  exn2
         */
        public function annotated($name) {}

        /**
         * Runs with the annotation and the attribute.
         *
         * @command example:both
         * @aliases exb
         */
        #[CLI\Command(name: 'example:both', aliases: ['exb', 'ex-both'])]
        public function both() {}

        /**
         * Not a command, the @command annotation is only in this text.
         */
        public function helper() {
          $this->setName('example:not-a-name');
        }

      }
      PHP;
    $cases['commands of Drush that are methods'] = [
      $drush,
      TRUE, FALSE,
      [
        'example:attribute' => ['exa'],
        'example:short' => ['exs'],
        'example:annotated' => ['exn', 'ex-annotated', 'exn2'],
        'example:both' => ['exb', 'ex-both'],
      ],
    ];
    $cases['methods of Drush are not commands for dr'] = [$drush, FALSE, FALSE, []];

    $configured = <<<'PHP'
      class RunCommand extends Command {
        protected function configure(): void {
          $this
            ->setName('example:run')
            ->setAliases(['exr'])
            ->setDescription("Runs {$this->what} (the example)");
        }
      }
      PHP;
    $cases['name set in the code'] = [$configured, FALSE, TRUE, ['example:run' => ['exr']]];
    $cases['name set in the code of a class that is not a service'] = [$configured, FALSE, FALSE, []];
    $cases['the attribute has priority over the name set in the code'] = [
      "#[AsCommand('example:attribute')]\n" . $configured,
      FALSE, TRUE,
      ['example:attribute' => []],
    ];

    $cases['no commands'] = [
      <<<'PHP'
      #[Hook('cron')]
      function example_cron() {
        $name = 'AsCommand';
        $object->setName();
      }
      PHP,
      TRUE, TRUE,
      [],
    ];
    $cases['code that ends in an attribute'] = ['#[AsCommand(name: ', TRUE, TRUE, []];

    return $cases;
  }

  /**
   * Tests finding the commands of a module.
   */
  public function testFindCommands(): void {
    $root = dirname(__DIR__, 2) . '/modules/upgrade_status_test_commands';
    $finder = new CommandFinder(new FileFinder(), $this->createStub(ModuleExtensionList::class), '');
    $commands = [];
    foreach ($finder->findCommands($root, 'upgrade_status_test_commands') as $command) {
      $form = $command['method'] ? 'method' : 'class';
      $commands[] = implode(' ', [$command['tool'], $command['name'], implode(',', $command['aliases']), $form]);
    }
    sort($commands);
    $this->assertSame([
      'dr us-test:both us-tb class',
      // The class is a service with the tag, and sets the name in the code.
      'dr us-test:configured us-tc class',
      'dr us-test:dr-only us-tdo class',
      'drush us-test:annotated us-tan,us-tan2 method',
      'drush us-test:attribute us-ta method',
      'drush us-test:both us-tb,us-tb-old class',
      'drush us-test:console us-tco class',
      // A command of a service in the drush.services.yml file.
      'drush us-test:legacy  method',
      // A command in a file directly in the src/Drush directory.
      'drush us-test:root  method',
    ], $commands);
    // Not found: us-test:not-loaded is in a file that Drush does not load,
    // us-test:not-a-command has no attribute and is not a service, and
    // us-test-sub:run is in another module.
    $this->assertStringNotContainsString('us-test:not', implode("\n", $commands));

    // A directory without commands.
    $this->assertSame([], $finder->findCommands($root . '/src', 'src'));
  }

  /**
   * Tests the lines of the commands in a file.
   */
  public function testCommandLines(): void {
    $code = <<<'PHP'
    <?php
    final class ExampleCommands extends DrushCommands {

      #[CLI\Command(name: 'example:attribute')]
      public function attribute(): void {}

      /**
       * A command with annotations.
       *
       * @command example:annotated
       */
      public function annotated(): void {}

      /**
       * A command with both, for more versions of Drush.
       *
       * @command example:both
       */
      #[CLI\Command(name: 'example:both')]
      public function both(): void {}

    }
    PHP;
    $this->assertSame(
      ['example:attribute' => 4, 'example:annotated' => 10, 'example:both' => 17],
      array_column(CommandFinder::parseCommands($code, TRUE), 'line', 'name'),
    );

    $code = <<<'PHP'
    <?php
    final class RunCommand extends Command {

      protected function configure(): void {
        $this
          ->setAliases(['exr'])
          ->setName('example:run');
      }

    }
    PHP;
    $this->assertSame(['example:run' => 7], array_column(CommandFinder::parseCommands($code, FALSE, TRUE), 'line', 'name'));
  }

  /**
   * Tests finding the code of a project that only works with Drush 13.
   */
  public function testFindDrushOnlyCode(): void {
    $root = dirname(__DIR__, 3);
    $path = 'tests/modules/upgrade_status_test_commands';
    $sub_path = "$path/modules/upgrade_status_test_commands_sub";
    $main = new Extension($root, 'module', "$path/upgrade_status_test_commands.info.yml");
    $main->status = 1;
    // The module is not installed. The commands of the module are still code
    // of the project.
    $sub = new Extension($root, 'module', "$sub_path/upgrade_status_test_commands_sub.info.yml");
    $sub->status = 0;
    $without = new Extension($root, 'module', 'tests/modules/upgrade_status_test_error/upgrade_status_test_error.info.yml');

    $module_list = $this->createStub(ModuleExtensionList::class);
    $module_list->method('getList')->willReturn([
      'upgrade_status_test_commands' => $main,
      'upgrade_status_test_commands_sub' => $sub,
      'upgrade_status_test_error' => $without,
    ]);
    $finder = new CommandFinder(new FileFinder(), $module_list, $root);

    $items = [];
    foreach ($finder->findDrushOnlyCode($main) as $item) {
      $items[] = $item['file'] . ':' . $item['line'] . ' ' . $item['type'] . ' ' . $item['name'] . ' ' . ($item['target'] ?? '-') . ($item['method'] ? ' method' : '');
    }
    // us-test:both is not one of these: the project has the command for dr
    // too. The commands that are only for dr are not here either. The hook
    // for us-ta is for a command of the project, and the abstract generator
    // is not a generator.
    $drush = "$path/src/Drush";
    $this->assertSame([
      "$sub_path/src/Drush/Commands/SubCommands.php:16 command us-test-sub:run - method",
      "$path/src/Commands/LegacyCommands.php:15 command us-test:legacy - method",
      "$drush/CommandInfoAlterers/TestCommandInfoAlterer.php:11 command_info_alterer TestCommandInfoAlterer -",
      "$drush/Commands/ConsoleOnlyCommand.php:13 command us-test:console -",
      "$drush/Commands/TestCommands.php:16 command us-test:attribute - method",
      "$drush/Commands/TestCommands.php:24 command us-test:annotated - method",
      "$drush/Generators/TestGenerator.php:12 generator TestGenerator -",
      "$drush/Hooks/TestHooks.php:17 hook post-command cache:rebuild",
      "$drush/Hooks/TestHooks.php:24 hook init -",
      "$drush/Hooks/TestHooks.php:31 hook on-event cache-clear",
      "$drush/Listeners/Sub/TestListener.php:12 listener TestListener -",
      "$drush/RootCommands.php:16 command us-test:root - method",
    ], $items);

    // The submodule as a separate project, and a project without commands.
    $this->assertSame(['us-test-sub:run'], array_column($finder->findDrushOnlyCode($sub), 'name'));
    $this->assertSame([], $finder->findDrushOnlyCode($without));
  }

  /**
   * Tests the files that Drush 13 loads, and the code that is kept for it.
   */
  public function testFindDrushOnlyCodeKept(): void {
    $hooks = "<?php\nfinal class ExampleHooks extends DrushCommands {\n  #[CLI\\Hook(type: HookManager::PRE_COMMAND_HOOK, target: 'cache:rebuild')]\n  public function pre(): void {}\n}\n";
    $class = "<?php\nfinal class %s {}\n";
    $subscriber = "<?php\nuse Symfony\\Component\\Console\\ConsoleEvents;\nfinal class ConsoleSubscriber {}\n";
    $drush = [
      'Commands' => [
        // Drush 13 loads files with these names, also in a directory below.
        'ExampleHooks.php' => $hooks,
        'Deeper' => ['DeeperHook.php' => $hooks, 'Deepest' => ['DeepestHooks.php' => $hooks]],
        'ExampleHelper.php' => $hooks,
      ],
      'Listeners' => ['A' => ['B' => ['C' => ['ExampleListener.php' => sprintf($class, 'ExampleListener')]]]],
      'Generators' => ['ExampleGenerator.php' => sprintf($class, 'ExampleGenerator')],
      'ExampleAlterer.php' => sprintf($class, 'ExampleAlterer'),
    ];
    vfsStream::setup('root', NULL, [
      'example' => [
        'example.info.yml' => '',
        'drush.services.yml' => "services:\n  example.alterer:\n    class: Drupal\\example\\Drush\\ExampleAlterer\n    tags:\n      - { name: drush.command_info_alterer }\n",
        'src' => ['Drush' => $drush],
      ],
      'example_subscriber' => [
        'example_subscriber.info.yml' => '',
        'src' => [
          'Drush' => $drush,
          'EventSubscriber' => ['ConsoleSubscriber.php' => $subscriber],
        ],
      ],
    ]);
    $root = 'vfs://root';
    $example = new Extension($root, 'module', 'example/example.info.yml');
    $with_subscriber = new Extension($root, 'module', 'example_subscriber/example_subscriber.info.yml');
    $module_list = $this->createStub(ModuleExtensionList::class);
    $module_list->method('getList')->willReturn([
      'example' => $example,
      'example_subscriber' => $with_subscriber,
    ]);
    $finder = new CommandFinder(new FileFinder(), $module_list, $root);

    $items = static fn (Extension $project): array => array_map(static fn (array $item): string => $item['file'] . ' ' . $item['type'] . ' ' . $item['name'], $finder->findDrushOnlyCode($project));
    // Not found: ExampleHelper.php has a name that Drush 13 does not load,
    // and DeepestHooks.php is two directories below Commands. The listener
    // is three directories below Listeners.
    $this->assertSame([
      'example/src/Drush/Commands/Deeper/DeeperHook.php hook pre-command',
      'example/src/Drush/Commands/ExampleHooks.php hook pre-command',
      'example/src/Drush/ExampleAlterer.php command_info_alterer ExampleAlterer',
      'example/src/Drush/Generators/ExampleGenerator.php generator ExampleGenerator',
      'example/src/Drush/Listeners/A/B/C/ExampleListener.php listener ExampleListener',
    ], $items($example));
    // With an event subscriber for the events of Symfony Console, the hooks,
    // listeners and command info alterers are kept for Drush 13. The
    // generators have nothing to replace them.
    $this->assertSame([
      'example_subscriber/src/Drush/Generators/ExampleGenerator.php generator ExampleGenerator',
    ], $items($with_subscriber));
  }

  /**
   * Tests that the dr command can be in another module of the project.
   */
  public function testFindDrushOnlyCommandsInModules(): void {
    $drush = "<?php\nfinal class ExampleCommands extends DrushCommands {\n  #[CLI\\Command(name: '%s')]\n  public function run(): void {}\n  #[CLI\\Command(name: '%s')]\n  public function more(): void {}\n}\n";
    $dr = "<?php\n#[AsCommand(name: '%s')]\nfinal class RunCommand extends Command {}\n";
    vfsStream::setup('root', NULL, [
      'example' => [
        'example.info.yml' => '',
        'src' => ['Drush' => ['Commands' => ['ExampleCommands.php' => sprintf($drush, 'example:run', 'example:sub')]]],
        'modules' => [
          'example_sub' => [
            'example_sub.info.yml' => '',
            'src' => [
              'Command' => [
                'RunCommand.php' => sprintf($dr, 'example:run'),
                'SubCommand.php' => sprintf($dr, 'example:sub'),
              ],
            ],
          ],
        ],
      ],
      // The path starts with the path of the first module, and the module is
      // not in that directory.
      'example_other' => [
        'example_other.info.yml' => '',
        'src' => [
          'Command' => ['RunCommand.php' => sprintf($dr, 'example:other')],
          'Drush' => ['Commands' => ['ExampleCommands.php' => sprintf($drush, 'example:other', 'example:more')]],
        ],
      ],
    ]);
    $root = 'vfs://root';
    $example = new Extension($root, 'module', 'example/example.info.yml');
    $other = new Extension($root, 'module', 'example_other/example_other.info.yml');
    $module_list = $this->createStub(ModuleExtensionList::class);
    $module_list->method('getList')->willReturn([
      'example' => $example,
      'example_sub' => new Extension($root, 'module', 'example/modules/example_sub/example_sub.info.yml'),
      'example_other' => $other,
    ]);
    $finder = new CommandFinder(new FileFinder(), $module_list, $root);

    $this->assertSame([], $finder->findDrushOnlyCode($example));
    $this->assertSame([
      [
        'type' => CommandFinder::COMMAND,
        'name' => 'example:more',
        'method' => TRUE,
        'target' => NULL,
        'file' => 'example_other/src/Drush/Commands/ExampleCommands.php',
        'line' => 5,
      ],
    ], $finder->findDrushOnlyCode($other));
  }

  /**
   * Tests grouping the commands by project and by installed modules.
   */
  public function testFindProjectCommands(): void {
    $root = dirname(__DIR__, 3);
    $path = 'tests/modules';
    $extension = static function (string $directory, string $name, int $status, string $label) use ($root, $path): Extension {
      $extension = new Extension($root, 'module', "$path/$directory/$name.info.yml");
      $extension->info = ['name' => $label];
      $extension->status = $status;
      return $extension;
    };
    $main = $extension('upgrade_status_test_commands', 'upgrade_status_test_commands', 1, 'Zebra commands');
    $sub = $extension('upgrade_status_test_commands/modules/upgrade_status_test_commands_sub', 'upgrade_status_test_commands_sub', 0, 'Submodule');
    $without = $extension('upgrade_status_test_error', 'upgrade_status_test_error', 1, 'No commands');
    // A module with commands that is not in one of the projects, like the
    // modules of Drupal core.
    $other = new Extension($root, 'module', 'upgrade_status.info.yml');
    $other->status = 1;

    $module_list = $this->createStub(ModuleExtensionList::class);
    $module_list->method('getList')->willReturn([
      'upgrade_status_test_commands' => $main,
      'upgrade_status_test_commands_sub' => $sub,
      'upgrade_status_test_error' => $without,
      'upgrade_status' => $other,
    ]);
    $finder = new CommandFinder(new FileFinder(), $module_list, $root);
    $groups = $finder->findProjectCommands([
      'upgrade_status_test_commands' => $main,
      'upgrade_status_test_error' => $without,
    ]);

    $command = static fn (string $tool, array $aliases, array $dr_aliases, array $modules): array => [
      'aliases' => $aliases,
      'dr_aliases' => $dr_aliases,
      'modules' => $modules,
      'tool' => $tool,
    ];
    $this->assertSame(['installed', 'uninstalled'], array_keys($groups));
    $this->assertSame([
      'upgrade_status_test_commands' => [
        'name' => 'Zebra commands',
        'installed' => TRUE,
        // The commands of the project do not all work with the same.
        'tool' => NULL,
        'commands' => [
          'us-test:annotated' => $command('drush', ['us-tan', 'us-tan2'], [], []),
          'us-test:attribute' => $command('drush', ['us-ta'], [], []),
          // The command is there for both, matched by the name.
          'us-test:both' => $command('both', ['us-tb', 'us-tb-old'], ['us-tb'], []),
          'us-test:configured' => $command('dr', [], ['us-tc'], []),
          'us-test:console' => $command('drush', ['us-tco'], [], []),
          'us-test:dr-only' => $command('dr', [], ['us-tdo'], []),
          'us-test:legacy' => $command('drush', [], [], []),
          'us-test:root' => $command('drush', [], [], []),
        ],
      ],
    ], $groups['installed']);
    // The submodule is not installed, so the command of the submodule is in
    // the other group, for the same project.
    $this->assertSame([
      'upgrade_status_test_commands' => [
        'name' => 'Zebra commands',
        'installed' => TRUE,
        'tool' => 'drush',
        'commands' => [
          'us-test-sub:run' => $command('drush', ['us-tsr'], [], ['upgrade_status_test_commands_sub']),
        ],
      ],
    ], $groups['uninstalled']);

    // A module with the name of a project is that project, also in the
    // directory of another project. The projects are in the order of the
    // names.
    $sub->info['name'] = 'alpha commands';
    $main->status = 0;
    $groups = $finder->findProjectCommands([
      'upgrade_status_test_commands' => $main,
      'upgrade_status_test_commands_sub' => $sub,
    ]);
    $this->assertSame([], $groups['installed']);
    $this->assertSame(['upgrade_status_test_commands_sub', 'upgrade_status_test_commands'], array_keys($groups['uninstalled']));
    $this->assertFalse($groups['uninstalled']['upgrade_status_test_commands']['installed']);
    $this->assertSame([], $groups['uninstalled']['upgrade_status_test_commands_sub']['commands']['us-test-sub:run']['modules']);
    $this->assertArrayNotHasKey('us-test-sub:run', $groups['uninstalled']['upgrade_status_test_commands']['commands']);
  }

}
