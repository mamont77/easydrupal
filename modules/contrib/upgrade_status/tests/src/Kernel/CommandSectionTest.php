<?php

declare(strict_types=1);

namespace Drupal\Tests\upgrade_status\Kernel;

use Drupal\Component\Gettext\PoItem;
use Drupal\Component\Utility\Html;
use Drupal\KernelTests\KernelTestBase;
use Drupal\language\Entity\ConfigurableLanguage;
use Drupal\upgrade_status\EnvironmentChecker;
use Drupal\upgrade_status\ProjectCollector;
use Drupal\upgrade_status\ReportBuilder;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the section of the report with the Drush and dr commands.
 *
 * @group upgrade_status
 */
#[RunTestsInSeparateProcesses]
#[Group('upgrade_status')]
final class CommandSectionTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'update',
    'upgrade_status',
    'upgrade_status_test_commands',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installConfig(['system', 'update']);
  }

  /**
   * Builds commands in the format of CommandFinder::findProjectCommands().
   *
   * @param bool $drush
   *   Whether Drush is detected on the site.
   *
   * @return array
   *   Two projects with commands in installed modules, and two with commands
   *   in modules that are not installed.
   */
  protected static function getCommands(bool $drush = TRUE): array {
    $command = static fn (string $tool, array $aliases = [], array $dr_aliases = [], array $modules = []): array => [
      'aliases' => $aliases,
      'dr_aliases' => $dr_aliases,
      'modules' => $modules,
      'tool' => $tool,
    ];
    return [
      'drush' => $drush,
      'installed' => [
        'alpha' => [
          'name' => 'Alpha & Co',
          'installed' => TRUE,
          'tool' => 'drush',
          'commands' => [
            'alpha:one' => $command('drush', ['a1']),
            'alpha:two' => $command('drush', ['a2', 'Alpha-Two'], [], ['alpha_extra']),
          ],
        ],
        'mixed' => [
          'name' => 'Mixed',
          'installed' => TRUE,
          'tool' => NULL,
          'commands' => [
            'mixed:both' => $command('both', ['mb'], ['mb']),
            'mixed:dr' => $command('dr', [], ['md']),
            'mixed:drush' => $command('drush'),
            'mixed:fewer' => $command('both', ['mf', 'mixed-fewer'], ['mf']),
            'mixed:none' => $command('both', ['mn'], []),
          ],
        ],
      ],
      'uninstalled' => [
        'alpha' => [
          'name' => 'Alpha & Co',
          'installed' => TRUE,
          'tool' => 'drush',
          'commands' => [
            'alpha:sub' => $command('drush', [], [], ['alpha_sub']),
          ],
        ],
        'omega' => [
          'name' => 'Omega',
          'installed' => FALSE,
          'tool' => 'dr',
          'commands' => [
            'omega:run' => $command('dr', [], ['o"r']),
          ],
        ],
      ],
    ];
  }

  /**
   * Tests the counts of the commands.
   */
  public function testCountCommands(): void {
    $counts = ReportBuilder::countCommands(self::getCommands());
    $this->assertSame(['stop' => 3, 'stop_projects' => 2, 'installed' => 7, 'uninstalled' => 2], $counts);
    $counts = ReportBuilder::countCommands(['installed' => [], 'uninstalled' => [], 'drush' => TRUE]);
    $this->assertSame(['stop' => 0, 'stop_projects' => 0, 'installed' => 0, 'uninstalled' => 0], $counts);
  }

  /**
   * Tests the section on the page.
   */
  public function testSection(): void {
    $builder = $this->container->get('upgrade_status.report_builder');
    $build = $builder->buildCommandSection(self::getCommands());
    $this->assertSame('drush', $build['#id']);
    $this->assertTrue($build['#open']);
    $html = (string) $this->container->get('renderer')->renderInIsolation($build);
    $xpath = new \DOMXPath(Html::load($html));
    $text = static fn (\DOMNode $node): string => trim((string) preg_replace('/\s+/', ' ', $node->textContent));
    $texts = static fn (string $query, ?\DOMNode $context = NULL): array => array_map($text, iterator_to_array($xpath->query($query, $context)));

    $this->assertSame(['Drush and dr commands 3 stop working'], $texts('//summary/h2'));
    $this->assertSame(['3 stop working'], $texts('//summary//span[contains(@class, "us-pill--warning")]'));
    $this->assertSame(['3 commands in 2 installed projects work only with Drush, and stop working with Drush 15. 2 more are in modules that are not installed.'], $texts('//summary//span[@class="us-section-summary"]'));
    $this->assertStringContainsString('Check whether your scripts use any of these, also by alias.', $html);
    $this->assertStringContainsString('<a href="https://www.drupal.org/docs/develop/drupal-apis/command-line-interface-cli-api/drush-command-porting-guide-to-the-new-dr-drupal-core-cli">guide to move commands to dr</a>', $html);

    // The filter and the checkbox are hidden until the script shows both. The
    // example in the filter is a command of the site.
    $toolbar = $xpath->query('//div[@data-us-commands-toolbar]')->item(0);
    $this->assertTrue($toolbar->hasAttribute('hidden'));
    $this->assertSame(['Find a command or alias'], $texts('label[1]', $toolbar));
    $this->assertSame('For example alpha:one', $xpath->query('.//input[@type="search"]', $toolbar)->item(0)->getAttribute('placeholder'));
    $this->assertSame(['Show 2 commands in modules that are not installed'], $texts('label[input[@type="checkbox"]]', $toolbar));

    // The lists of the two groups. The second is in a details element, which
    // works without the script.
    $lists = $xpath->query('//ul[@class="us-commands__projects"]');
    $this->assertCount(2, $lists);
    $this->assertSame('div', $lists->item(0)->parentNode->nodeName);
    $details = $lists->item(1)->parentNode;
    $this->assertSame('details', $details->nodeName);
    $this->assertFalse($details->hasAttribute('open'));
    $this->assertSame(['Show 2 commands in modules that are not installed'], $texts('summary', $details));
    $this->assertSame(['In modules that are not installed'], $texts('h3', $details));

    $projects = [];
    foreach ($lists as $index => $list) {
      foreach ($xpath->query('li', $list) as $project) {
        $commands = [];
        foreach ($xpath->query('ul/li', $project) as $command) {
          $commands[] = [
            'search' => $command->getAttribute('data-us-commands-search'),
            'lines' => $texts('span', $command),
          ];
        }
        $projects[$index][] = [
          'info' => $texts('div/*', $project),
          'filtered' => $xpath->query('.//span[@data-us-commands-count]', $project)->item(0)->getAttribute('data-us-commands-count'),
          'commands' => $commands,
        ];
      }
    }
    $this->assertSame([
      [
        // All commands of the project work with the same, so the project has
        // the pill.
        'info' => ['Alpha & Co', 'alpha · 2 commands', 'Only Drush'],
        'filtered' => '@matched of 2 commands',
        'commands' => [
          ['search' => 'alpha:one a1', 'lines' => ['alpha:one', 'Alias: a1']],
          // The text to search in is in lower case.
          [
            'search' => 'alpha:two a2 alpha-two',
            'lines' => ['alpha:two', 'Aliases: a2, Alpha-Two', 'In the alpha_extra module'],
          ],
        ],
      ],
      [
        // The commands differ, so each command has the pill.
        'info' => ['Mixed', 'mixed · 5 commands'],
        'filtered' => '@matched of 5 commands',
        'commands' => [
          // The same aliases for both are listed once.
          ['search' => 'mixed:both mb mb', 'lines' => ['mixed:both Drush and dr', 'Alias: mb']],
          ['search' => 'mixed:dr md', 'lines' => ['mixed:dr Only dr', 'Alias: md']],
          ['search' => 'mixed:drush', 'lines' => ['mixed:drush Only Drush']],
          [
            'search' => 'mixed:fewer mf mixed-fewer mf',
            'lines' => ['mixed:fewer Drush and dr', 'Aliases: mf, mixed-fewer', 'dr alias: mf'],
          ],
          ['search' => 'mixed:none mn', 'lines' => ['mixed:none Drush and dr', 'Alias: mn', 'No aliases for dr']],
        ],
      ],
    ], $projects[0]);
    $this->assertSame([
      [
        'info' => ['Alpha & Co', 'alpha · 1 command', 'Submodules not installed', 'Only Drush'],
        'filtered' => '@matched of 1 command',
        'commands' => [
          ['search' => 'alpha:sub', 'lines' => ['alpha:sub', 'In the alpha_sub module']],
        ],
      ],
      [
        'info' => ['Omega', 'omega · 1 command', 'Not installed', 'Only dr'],
        'filtered' => '@matched of 1 command',
        'commands' => [
          ['search' => 'omega:run o"r', 'lines' => ['omega:run', 'Alias: o"r']],
        ],
      ],
    ], $projects[1]);

    // The texts that the script shows are in attributes, with the quotes.
    $no_match = $xpath->query('//p[@data-us-commands-no-match]')->item(0);
    $this->assertTrue($no_match->hasAttribute('hidden'));
    $this->assertSame('No command matches "@query".', $no_match->getAttribute('data-us-commands-no-match'));
    $this->assertSame('No installed command matches "@query".', $no_match->getAttribute('data-us-commands-no-installed-match'));
    // Texts with a number have the plural forms, and the form to use for
    // each number that is possible: up to 2 commands in modules that are not
    // installed, and up to 9 commands in all.
    $this->assertSame([
      'forms' => [
        '1 match is in modules that are not installed.',
        '@count matches are in modules that are not installed.',
      ],
      'index' => [1, 0, 1],
    ], json_decode($no_match->getAttribute('data-us-commands-hidden-matches'), TRUE));
    $this->assertSame([
      'forms' => ['1 command shown', '@count commands shown'],
      'index' => [1, 0, 1, 1, 1, 1, 1, 1, 1, 1],
    ], json_decode($xpath->query('//span[@role="status"]')->item(0)->getAttribute('data-us-commands-status'), TRUE));
    $this->assertStringContainsString('Commands that are part of Drush or Drupal core are not listed.', $html);
  }

  /**
   * Tests the section on a site where Drush is not detected.
   */
  public function testWithoutDrush(): void {
    $builder = $this->container->get('upgrade_status.report_builder');
    $build = $builder->buildCommandSection(self::getCommands(FALSE));
    // The site most likely does not use Drush, so the section is closed, and
    // the count is not a warning.
    $this->assertFalse($build['#open']);
    $html = (string) $this->container->get('renderer')->renderInIsolation($build);
    $this->assertStringContainsString('<span class="us-pill us-pill--neutral">3 only for Drush</span>', $html);
    $this->assertStringNotContainsString('stop working</span>', $html);
    $summary = 'Drush was not detected on this site. In case you use Drush: 3 commands in 2 installed projects work only with Drush, and stop working with Drush 15. 2 more are in modules that are not installed.';
    $this->assertStringContainsString('<span class="us-section-summary">' . $summary . '</span>', $html);
    // All commands are still listed.
    $this->assertStringContainsString('data-us-commands-search="mixed:drush"', $html);

    $projects = $this->container->get('upgrade_status.project_collector')->collectProjects();
    $environment = $this->container->get('upgrade_status.environment_checker')->getChecks();
    $markdown = $builder->formatMarkdownReport($projects, $projects, $environment, [], self::getCommands(FALSE));
    $this->assertStringContainsString("## Drush and dr commands\n\n$summary\n", $markdown);

    // Without a command that stops working, Drush does not matter.
    $commands = self::getCommands(FALSE);
    unset($commands['installed']['alpha']);
    $commands['installed']['mixed']['commands'] = array_slice($commands['installed']['mixed']['commands'], 0, 2);
    $build = $builder->buildCommandSection($commands);
    $html = (string) $this->container->get('renderer')->renderInIsolation($build);
    $this->assertStringContainsString('<span class="us-pill us-pill--ok">None stop working</span>', $html);
    $this->assertStringNotContainsString('Drush was not detected', $html);
  }

  /**
   * Tests the plural forms of a language with more than two forms.
   */
  public function testPluralForms(): void {
    $this->enableModules(['language', 'locale']);
    $this->installSchema('locale', ['locales_source', 'locales_target', 'locales_location']);
    $this->installConfig(['language']);
    $language = ConfigurableLanguage::createFromLangcode('sl');
    $language->save();
    $this->container->get('language.default')->set($language);
    $this->container->get('language_manager')->reset();
    // Three forms: for 1, for 2, and for all other numbers.
    $this->container->get('locale.plural.formula')->setPluralFormula('sl', 3, [1 => 0, 2 => 1, 'default' => 2]);
    $storage = $this->container->get('locale.storage');
    foreach ([
      ['1 command shown', '@count commands shown', ['One shown', 'Both shown', '@count shown (many)']],
      [
        '1 match is in modules that are not installed.',
        '@count matches are in modules that are not installed.',
        ['@count match "elsewhere"', '@count matches &amp; more', 'Matches: @count'],
      ],
    ] as [$singular, $plural, $forms]) {
      $source = $storage->createString(['source' => $singular . PoItem::DELIMITER . $plural]);
      $source->save();
      $storage->createTranslation([
        'lid' => $source->lid,
        'language' => 'sl',
        'translation' => implode(PoItem::DELIMITER, $forms),
      ])->save();
    }
    // A kernel test has no request that sets the language, so set it on the
    // translation service.
    $this->container->get('string_translation')->setDefaultLangcode('sl');
    $this->container->get('string_translation')->reset();

    $build = $this->container->get('upgrade_status.report_builder')->buildCommandSection(self::getCommands());
    $texts = $build['commands']['#texts'];
    $this->assertSame([
      'forms' => ['One shown', 'Both shown', '@count shown (many)'],
      'index' => [2, 0, 1, 2, 2, 2, 2, 2, 2, 2],
    ], json_decode($texts['shown'], TRUE));
    // The forms are plain text, for the script.
    $this->assertSame([
      'forms' => ['@count match "elsewhere"', '@count matches & more', 'Matches: @count'],
      'index' => [2, 0, 1],
    ], json_decode($texts['hidden_matches'], TRUE));
    // The quotes are escaped in the attribute.
    $html = (string) $this->container->get('renderer')->renderInIsolation($build);
    $attribute = Html::load($html)->getElementsByTagName('p')->item(1)->getAttribute('data-us-commands-hidden-matches');
    $this->assertSame($texts['hidden_matches'], $attribute);
  }

  /**
   * Tests the section when no command stops working.
   */
  public function testNoneStopWorking(): void {
    $builder = $this->container->get('upgrade_status.report_builder');
    $renderer = $this->container->get('renderer');
    $commands = self::getCommands();
    unset($commands['installed']['alpha']);
    $commands['installed']['mixed']['commands'] = array_slice($commands['installed']['mixed']['commands'], 0, 2);

    $build = $builder->buildCommandSection($commands);
    $html = (string) $renderer->renderInIsolation($build);
    $this->assertStringContainsString('<span class="us-pill us-pill--ok">None stop working</span>', $html);
    $this->assertStringContainsString('All commands in installed modules work with dr. 2 more are in modules that are not installed.', $html);

    // Only modules that are not installed have commands. The checkbox still
    // shows those.
    $commands['installed'] = [];
    unset($commands['uninstalled']['alpha']);
    $build = $builder->buildCommandSection($commands);
    $html = (string) $renderer->renderInIsolation($build);
    $this->assertStringContainsString('None stop working', $html);
    $this->assertStringContainsString('Installed modules have no commands. 1 command is in a module that is not installed.', $html);
    $this->assertStringContainsString('Show 1 command in a module that is not installed', $html);
    $this->assertStringContainsString('placeholder="For example omega:run"', $html);
    $this->assertSame(1, substr_count($html, 'class="us-commands__projects"'));

    // All modules with commands are installed, so there is no checkbox.
    $commands = self::getCommands();
    $commands['uninstalled'] = [];
    $build = $builder->buildCommandSection($commands);
    $html = (string) $renderer->renderInIsolation($build);
    $this->assertStringContainsString('work only with Drush, and stop working with Drush 15.</span>', $html);
    $this->assertStringNotContainsString('type="checkbox"', $html);
    $this->assertStringNotContainsString('<details class="us-commands__uninstalled"', $html);
  }

  /**
   * Tests the section in the HTML and Markdown formats of the report.
   */
  public function testExports(): void {
    $projects = $this->container->get('upgrade_status.project_collector')->collectProjects();
    $environment = $this->container->get('upgrade_status.environment_checker')->getChecks();
    $builder = $this->container->get('upgrade_status.report_builder');

    $html = $builder->renderReport($projects, [], $environment, $environment['status'], [], NULL, self::getCommands());
    $this->assertStringContainsString('<details class="us-section upgrade-status-of-commands', $html);
    $this->assertStringContainsString('data-us-commands-search="mixed:fewer mf mixed-fewer mf"', $html);
    // The script of the section is in the document, allowed by the hash.
    $script = ReportBuilder::getExportScript();
    $this->assertStringContainsString("querySelectorAll('[data-us-commands]')", (string) $script['code']);
    $this->assertStringContainsString("script-src 'sha256-" . $script['hash'] . "'", $html);
    $this->assertStringContainsString('<script>' . $script['code'] . '</script>', $html);
    // The section is after the environment, before the groups of projects.
    $this->assertLessThan(strpos($html, 'upgrade-status-of-commands'), strpos($html, 'upgrade-status-of-environment'));

    // Without commands there is no section.
    $html = $builder->renderReport($projects, [], $environment, $environment['status']);
    $this->assertStringNotContainsString('upgrade-status-of-commands', $html);
    $this->assertStringNotContainsString('Drush and dr commands', $builder->formatMarkdownReport($projects, $projects, $environment, ['environment']));

    $markdown = $builder->formatMarkdownReport($projects, $projects, $environment, ['environment'], self::getCommands());
    $expected = <<<'MARKDOWN'
      ## Drush and dr commands

      3 commands in 2 installed projects work only with Drush, and stop working with Drush 15. 2 more are in modules that are not installed.

      Drush 13 does not work with Drupal 12. [Drush 15](https://weitzman.github.io/blog/drush-15) does, but has no `drush` command: all commands run with `dr` from Drupal core, and the commands that projects have only for Drush are not loaded. Check whether your scripts use any of these, also by alias. Maintainers can follow the [guide to move commands to dr](https://www.drupal.org/docs/develop/drupal-apis/command-line-interface-cli-api/drush-command-porting-guide-to-the-new-dr-drupal-core-cli).

      Commands are read from the code, including modules that are not installed. Commands that are part of Drush or Drupal core are not listed. A newer release of a project may have more commands for `dr`.

      - Alpha & Co (alpha): 2 commands. Only Drush.
        - `alpha:one`. Alias: a1.
        - `alpha:two`. Aliases: a2, Alpha-Two. In the alpha_extra module.
      - Mixed (mixed): 5 commands.
        - `mixed:both`. Drush and dr. Alias: mb.
        - `mixed:dr`. Only dr. Alias: md.
        - `mixed:drush`. Only Drush.
        - `mixed:fewer`. Drush and dr. Aliases: mf, mixed-fewer. dr alias: mf.
        - `mixed:none`. Drush and dr. Alias: mn. No aliases for dr.

      ### In modules that are not installed

      - Alpha & Co (alpha): 1 command. Submodules not installed. Only Drush.
        - `alpha:sub`. In the alpha_sub module.
      - Omega (omega): 1 command. Not installed. Only dr.
        - `omega:run`. Alias: o"r.
      MARKDOWN;
    $this->assertStringContainsString("\n\n" . $expected, $markdown);
    // The section is after the environment.
    $this->assertLessThan(strpos($markdown, '## Drush and dr commands'), strpos($markdown, '## Drupal core and hosting environment'));
  }

  /**
   * Tests that the commands are only for the report of a Drupal 11 site.
   */
  public function testGetCommands(): void {
    $projects = $this->container->get('upgrade_status.project_collector')->collectProjects();
    $commands = $this->container->get('upgrade_status.report_builder')->getCommands($projects);
    $this->assertTrue(EnvironmentChecker::isDrushInstalled());
    // Drush 15 is for Drupal 12. Drush 13 for Drupal 11 loads the Drush
    // commands, and a site on Drupal 12 has no Drush commands to lose.
    if (ProjectCollector::getDrupalCoreMajorVersion() !== 11) {
      $this->assertNull($commands);
      return;
    }
    // The test modules count as projects here, so their commands are listed.
    $this->assertTrue($commands['drush']);
    $project = $commands['installed']['upgrade_status_test_commands'];
    $this->assertSame('Upgrade status test commands', $project['name']);
    $this->assertNull($project['tool']);
    $this->assertSame([
      'us-test:annotated',
      'us-test:attribute',
      'us-test:both',
      'us-test:configured',
      'us-test:console',
      'us-test:dr-only',
      'us-test:legacy',
      'us-test:root',
    ], array_keys($project['commands']));
    $this->assertSame(['us-test-sub:run'], array_keys($commands['uninstalled']['upgrade_status_test_commands_sub']['commands']));
    $this->assertFalse($commands['uninstalled']['upgrade_status_test_commands_sub']['installed']);
    // Upgrade Status has the same commands for Drush and for dr.
    $this->assertSame('both', $commands['installed']['upgrade_status']['tool']);
  }

}
