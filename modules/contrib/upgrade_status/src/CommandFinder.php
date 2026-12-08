<?php

namespace Drupal\upgrade_status;

use Drupal\Component\Serialization\Exception\InvalidDataTypeException;
use Drupal\Component\Serialization\Yaml;
use Drupal\Core\Extension\Extension;
use Drupal\Core\Extension\ModuleExtensionList;

/**
 * Finds the commands that the modules of projects define.
 *
 * Drush 13 and earlier versions load commands from the src/Drush directory
 * and from the drush.services.yml file of a module. Drush 15 does not: it
 * only adds commands to vendor/bin/dr of Drupal core, which loads commands
 * from the src/Command directory and from services with the console.command
 * tag. So a command of the first kind does not work after the update to
 * Drush 15, unless the module also has it in the second kind.
 *
 * Drush 13 also loads hooks, listeners, command info alterers and generators
 * of modules. Drush 15 loads none of these. vendor/bin/dr dispatches the
 * events of Symfony Console to the event subscribers of Drupal instead, and
 * has no generators.
 *
 * The files are read as text and never loaded, so commands are also found
 * when Drush is not there, and for modules that are not installed.
 */
class CommandFinder {

  /**
   * A command that Drush 13 and earlier versions load.
   */
  const DRUSH = 'drush';

  /**
   * A command that vendor/bin/dr loads.
   */
  const DR = 'dr';

  /**
   * A command that both load.
   */
  const BOTH = 'both';

  /**
   * A Drush command, in the result of ::findDrushOnlyCode().
   */
  const COMMAND = 'command';

  /**
   * A hook of Drush, in a class of Drush commands.
   */
  const HOOK = 'hook';

  /**
   * A listener of Drush.
   */
  const LISTENER = 'listener';

  /**
   * A command info alterer of Drush.
   */
  const COMMAND_INFO_ALTERER = 'command_info_alterer';

  /**
   * A generator for the generate command of Drush.
   */
  const GENERATOR = 'generator';

  /**
   * The values of the hook type constants of the HookManager class.
   *
   * The hook attribute often has a constant, like HookManager::INTERACT, and
   * the files are not loaded, so the values are here.
   *
   * @see \Consolidation\AnnotatedCommand\Hooks\HookManager
   */
  protected const HOOK_TYPES = [
    'REPLACE_COMMAND_HOOK' => 'replace-command',
    'PRE_COMMAND_EVENT' => 'pre-command-event',
    'COMMAND_EVENT' => 'command-event',
    'POST_COMMAND_EVENT' => 'post-command-event',
    'PRE_OPTION_HOOK' => 'pre-option',
    'OPTION_HOOK' => 'option',
    'POST_OPTION_HOOK' => 'post-option',
    'PRE_INITIALIZE' => 'pre-init',
    'INITIALIZE' => 'init',
    'POST_INITIALIZE' => 'post-init',
    'PRE_INTERACT' => 'pre-interact',
    'INTERACT' => 'interact',
    'POST_INTERACT' => 'post-interact',
    'PRE_ARGUMENT_VALIDATOR' => 'pre-validate',
    'ARGUMENT_VALIDATOR' => 'validate',
    'POST_ARGUMENT_VALIDATOR' => 'post-validate',
    'PRE_COMMAND_HOOK' => 'pre-command',
    'COMMAND_HOOK' => 'command',
    'POST_COMMAND_HOOK' => 'post-command',
    'PRE_PROCESS_RESULT' => 'pre-process',
    'PROCESS_RESULT' => 'process',
    'POST_PROCESS_RESULT' => 'post-process',
    'PRE_ALTER_RESULT' => 'pre-alter',
    'ALTER_RESULT' => 'alter',
    'POST_ALTER_RESULT' => 'post-alter',
    'STATUS_DETERMINER' => 'status',
    'EXTRACT_OUTPUT' => 'extract',
    'ON_EVENT' => 'on-event',
  ];

  public function __construct(
    protected readonly FileFinder $fileFinder,
    protected readonly ModuleExtensionList $moduleList,
    protected readonly string $root,
  ) {}

  /**
   * Finds the commands of projects, by whether the module is installed.
   *
   * Only an installed module has commands that can be in use. A project has
   * commands in both groups when only some of the modules are installed.
   *
   * @param \Drupal\Core\Extension\Extension[] $projects
   *   Projects from ProjectCollector::collectProjects(), keyed by name.
   *
   * @return array{installed: array<string, array>, uninstalled: array<string, array>}
   *   The projects with commands in installed modules, and the projects with
   *   commands in modules that are not installed. Both are in the order of
   *   the names of the projects, keyed by the machine name. Each project is
   *   an array with these keys:
   *   - name: The name of the project.
   *   - installed: Whether the module with the name of the project is
   *     installed.
   *   - tool: self::DRUSH, self::DR or self::BOTH when all commands have the
   *     same, or NULL.
   *   - commands: The commands in the order of the names, keyed by name. Each
   *     command is an array with these keys:
   *     - tool: self::DRUSH, self::DR or self::BOTH.
   *     - aliases: The aliases of the Drush command.
   *     - dr_aliases: The aliases of the dr command.
   *     - modules: The modules with the command that do not have the name of
   *       the project.
   */
  public function findProjectCommands(array $projects): array {
    uasort($projects, static fn (Extension $a, Extension $b): int => strcasecmp($a->info['name'] ?? $a->getName(), $b->info['name'] ?? $b->getName()));
    // A module belongs to the project with the longest path that contains it,
    // so a project in the directory of another project gets its own modules.
    $paths = [];
    foreach ($projects as $name => $project) {
      $paths[$name] = $project->getPath() . '/';
    }
    uasort($paths, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));

    $modules = $this->moduleList->getList();
    $found = [];
    foreach ($modules as $module => $extension) {
      $project = isset($projects[$module]) ? $module : NULL;
      foreach ($project === NULL ? $paths : [] as $name => $path) {
        if (str_starts_with($extension->getPath() . '/', $path)) {
          $project = $name;
          break;
        }
      }
      if ($project === NULL) {
        continue;
      }
      $group = empty($extension->status) ? 'uninstalled' : 'installed';
      foreach ($this->findCommands($this->root . '/' . $extension->getPath(), $module) as $definition) {
        $command = &$found[$group][$project][$definition['name']];
        $command ??= ['tools' => [], 'aliases' => [], 'dr_aliases' => [], 'modules' => []];
        $command['tools'][$definition['tool']] = TRUE;
        $key = $definition['tool'] === self::DRUSH ? 'aliases' : 'dr_aliases';
        $command[$key] = array_values(array_unique(array_merge($command[$key], $definition['aliases'])));
        if ($module !== $project && !in_array($module, $command['modules'], TRUE)) {
          $command['modules'][] = $module;
        }
        unset($command);
      }
    }

    $groups = ['installed' => [], 'uninstalled' => []];
    foreach ($groups as $group => $list) {
      foreach ($projects as $name => $project) {
        if (empty($found[$group][$name])) {
          continue;
        }
        $commands = $found[$group][$name];
        ksort($commands, SORT_STRING);
        foreach ($commands as &$command) {
          $command['tool'] = count($command['tools']) > 1 ? self::BOTH : (string) key($command['tools']);
          unset($command['tools']);
          sort($command['modules'], SORT_STRING);
        }
        unset($command);
        $tools = array_unique(array_column($commands, 'tool'));
        $groups[$group][$name] = [
          'name' => (string) ($project->info['name'] ?? $name),
          'installed' => !empty($modules[$name]->status),
          'tool' => count($tools) === 1 ? reset($tools) : NULL,
          'commands' => $commands,
        ];
      }
    }
    return $groups;
  }

  /**
   * Finds the code of a project that only works with Drush 13.
   *
   * These are not in the result:
   * - A Drush command with the name of a dr command of the project. The
   *   Drush command is then only there for Drush 13.
   * - A hook for a command of the project. The message for the command
   *   covers the hook, and a command for dr checks the input in the code of
   *   the command.
   * - Hooks, listeners and command info alterers, when the project has an
   *   event subscriber for the events of Symfony Console. These are then
   *   kept for Drush 13.
   *
   * @param \Drupal\Core\Extension\Extension $project
   *   The project.
   *
   * @return list<array{type: string, name: string, method: bool, target: ?string, file: string, line: int}>
   *   The code of all modules in the directory of the project, installed or
   *   not, in the order of the files and lines. Each item is an array with
   *   these keys:
   *   - type: self::COMMAND, self::HOOK, self::LISTENER,
   *     self::COMMAND_INFO_ALTERER or self::GENERATOR.
   *   - name: The name of the command, the type of the hook, or the name of
   *     the class without the namespace.
   *   - method: Whether the command is a method of a class, with the
   *     Command attribute of Drush or the command annotation. FALSE for a
   *     Symfony Console class, and for the other types.
   *   - target: The target of the hook, NULL if the hook has none, and for
   *     the other types.
   *   - file: The path of the file, from the root of Drupal.
   *   - line: The line in the file.
   */
  public function findDrushOnlyCode(Extension $project): array {
    $path = $project->getPath() . '/';
    $commands = [];
    $names = [];
    $dr = [];
    $other = [];
    $subscriber = FALSE;
    foreach ($this->moduleList->getList() as $module => $extension) {
      if (!str_starts_with($extension->getPath() . '/', $path)) {
        continue;
      }
      $root = $this->root . '/' . $extension->getPath();
      foreach ($this->findCommands($root, $module) as $command) {
        $names += array_fill_keys([$command['name'], ...$command['aliases']], TRUE);
        if ($command['tool'] === self::DR) {
          $dr[$command['name']] = TRUE;
        }
        else {
          $commands[] = [
            'type' => self::COMMAND,
            'name' => $command['name'],
            'method' => $command['method'],
            'target' => NULL,
            'file' => $command['file'],
            'line' => $command['line'],
          ];
        }
      }
      $other = array_merge($other, $this->findDrushExtensions($root, $module));
      $subscriber = $subscriber || $this->hasConsoleSubscriber($root);
    }

    $found = array_filter($commands, static fn (array $item): bool => !isset($dr[$item['name']]));
    foreach ($other as $item) {
      if ($item['type'] === self::GENERATOR || (!$subscriber && ($item['type'] !== self::HOOK || !isset($names[(string) $item['target']])))) {
        $found[] = $item;
      }
    }
    foreach ($found as &$item) {
      $item['file'] = substr($item['file'], strlen($this->root) + 1);
    }
    unset($item);
    usort($found, static fn (array $a, array $b): int => [$a['file'], $a['line']] <=> [$b['file'], $b['line']]);
    return $found;
  }

  /**
   * Finds the hooks, listeners, command info alterers and generators of Drush.
   *
   * @param string $root
   *   The path of the directory of the module.
   * @param string $module
   *   The machine name of the module.
   *
   * @return list<array{type: string, name: string, method: bool, target: ?string, file: string, line: int}>
   *   The code, with the keys of ::findDrushOnlyCode().
   */
  public function findDrushExtensions(string $root, string $module): array {
    $items = [];
    foreach ($this->getDrushCommandFiles($root, $module) as $file) {
      foreach (self::parseHooks((string) file_get_contents($file)) as $hook) {
        $items[] = [
          'type' => self::HOOK,
          'name' => $hook['type'],
          'method' => FALSE,
          'target' => $hook['target'],
          'file' => $file,
          'line' => $hook['line'],
        ];
      }
    }
    $classes = [
      self::LISTENER => $this->findDrushFiles($root, 'Listeners', '/Listeners?\.php$/', 3),
      self::COMMAND_INFO_ALTERER => $this->findDrushFiles($root, 'CommandInfoAlterers', '/CommandInfoAlterer\.php$/', 1),
      self::GENERATOR => $this->findDrushFiles($root, 'Generators', '/Generators?\.php$/', 1),
    ];
    foreach ($this->getTaggedClasses("$root/drush.services.yml", 'drush.command_info_alterer') as $class) {
      if ($file = $this->getClassFile($root, $module, $class)) {
        $classes[self::COMMAND_INFO_ALTERER][] = $file;
      }
    }
    foreach ($classes as $type => $files) {
      foreach (array_unique($files) as $file) {
        if ($class = self::parseClass((string) file_get_contents($file))) {
          $items[] = [
            'type' => $type,
            'name' => $class['name'],
            'method' => FALSE,
            'target' => NULL,
            'file' => $file,
            'line' => $class['line'],
          ];
        }
      }
    }
    return $items;
  }

  /**
   * Finds the commands of a module.
   *
   * @param string $root
   *   The path of the directory of the module.
   * @param string $module
   *   The machine name of the module.
   *
   * @return list<array{tool: string, name: string, aliases: list<string>, method: bool, file: string, line: int}>
   *   The commands. Each command is an array with these keys:
   *   - tool: self::DRUSH or self::DR.
   *   - name: The name of the command. A name that is not text in the file,
   *     like a constant of another class, is the code as written.
   *   - aliases: The aliases of the command.
   *   - method: Whether the command is a method of a class, with the
   *     Command attribute of Drush or the command annotation.
   *   - file: The path of the file with the command.
   *   - line: The line of the command in the file.
   */
  public function findCommands(string $root, string $module): array {
    $files = array_fill_keys($this->getDrushCommandFiles($root, $module), [self::DRUSH, TRUE, FALSE]);
    // A service with the tag is also a command when the class sets the name
    // in the code. Other classes need the attribute.
    foreach ($this->getTaggedClasses("$root/$module.services.yml", 'console.command') as $class) {
      if ($file = $this->getClassFile($root, $module, $class)) {
        $files[$file] = [self::DR, FALSE, TRUE];
      }
    }
    foreach ($this->findPhpFiles("$root/src/Command") as $file) {
      $files[$file] ??= [self::DR, FALSE, FALSE];
    }

    $commands = [];
    ksort($files, SORT_STRING);
    foreach ($files as $file => [$tool, $annotated, $configured]) {
      foreach (self::parseCommands((string) file_get_contents($file), $annotated, $configured) as $command) {
        $commands[] = ['tool' => $tool] + $command + ['file' => $file];
      }
    }
    return $commands;
  }

  /**
   * Gets the files with Drush commands and hooks of a module.
   *
   * @param string $root
   *   The path of the directory of the module.
   * @param string $module
   *   The machine name of the module.
   *
   * @return list<string>
   *   The paths of the files, in the order of the paths.
   */
  protected function getDrushCommandFiles(string $root, string $module): array {
    $files = $this->findDrushFiles($root, 'Commands', '/(Command|Hook)s?\.php$/', 1);
    $files = array_merge($files, $this->findDrushFiles($root, 'Hooks', '/(Command|Hook)s?\.php$/', 1, FALSE));
    foreach ($this->getTaggedClasses("$root/drush.services.yml", 'drush.command') as $class) {
      if ($file = $this->getClassFile($root, $module, $class)) {
        $files[] = $file;
      }
    }
    $files = array_unique($files);
    sort($files, SORT_STRING);
    return $files;
  }

  /**
   * Finds files in the src/Drush directory of a module, like Drush 13 does.
   *
   * Drush 13 loads the files with a name that matches a pattern, in the
   * src/Drush directory and in a directory below it, to a depth.
   *
   * @param string $root
   *   The path of the directory of the module.
   * @param string $location
   *   The name of the directory below src/Drush, like Commands.
   * @param string $pattern
   *   The regular expression for the names of the files.
   * @param int $depth
   *   The number of directories below the location to look in.
   * @param bool $base
   *   FALSE to leave out the files directly in src/Drush.
   *
   * @return list<string>
   *   The paths of the files.
   *
   * @see \Drush\Runtime\ServiceManager::discoverModuleCommands()
   */
  protected function findDrushFiles(string $root, string $location, string $pattern, int $depth, bool $base = TRUE): array {
    $directory = "$root/src/Drush";
    if (!$this->fileFinder->isDirectory($directory)) {
      return [];
    }
    $files = array_merge($base ? $this->fileFinder->getFiles($directory) : [], $this->findFilesToDepth("$directory/$location", $depth));
    return array_values(array_filter($files, static fn (string $file): bool => (bool) preg_match($pattern, basename($file))));
  }

  /**
   * Finds the files in a directory and in the directories below, to a depth.
   *
   * @param string $directory
   *   The path of the directory.
   * @param int $depth
   *   The number of directories below the directory to look in.
   *
   * @return list<string>
   *   The paths of the files. Empty if there is no such directory.
   */
  protected function findFilesToDepth(string $directory, int $depth): array {
    if (!$this->fileFinder->isDirectory($directory)) {
      return [];
    }
    $files = $this->fileFinder->getFiles($directory);
    foreach ($depth > 0 ? $this->fileFinder->getPaths($directory) : [] as $path) {
      if ($this->fileFinder->isDirectory($path)) {
        $files = array_merge($files, $this->findFilesToDepth($path, $depth - 1));
      }
    }
    return $files;
  }

  /**
   * Checks whether a module has an event subscriber for Symfony Console.
   *
   * The vendor/bin/dr command dispatches the events of Symfony Console, like
   * ConsoleEvents::COMMAND, to the event subscribers of Drupal. A subscriber
   * for these replaces the hooks and listeners of Drush.
   *
   * @param string $root
   *   The path of the directory of the module.
   *
   * @return bool
   *   TRUE when a PHP file outside the src/Drush directory uses the events.
   */
  protected function hasConsoleSubscriber(string $root): bool {
    if (!$this->fileFinder->isDirectory("$root/src")) {
      return FALSE;
    }
    foreach ($this->fileFinder->getPaths("$root/src") as $path) {
      if ($path === "$root/src/Drush") {
        continue;
      }
      $files = $this->fileFinder->isDirectory($path) ? $this->findPhpFiles($path) : (str_ends_with($path, '.php') ? [$path] : []);
      foreach ($files as $file) {
        $code = (string) file_get_contents($file);
        if (str_contains($code, 'Symfony\\Component\\Console\\ConsoleEvents') || str_contains($code, 'Symfony\\Component\\Console\\Event\\')) {
          return TRUE;
        }
      }
    }
    return FALSE;
  }

  /**
   * Finds the commands in the code of a PHP file.
   *
   * @param string $code
   *   The code.
   * @param bool $annotated
   *   TRUE to also find the commands of Drush that are methods, with a
   *   Command attribute of Drush or a command annotation.
   * @param bool $configured
   *   TRUE to also find a command that has no AsCommand attribute and sets
   *   the name with setName().
   *
   * @return list<array{name: string, aliases: list<string>, line: int, method: bool}>
   *   The commands, with the name, the aliases and the line of each, and
   *   whether the command is a method of a class.
   */
  public static function parseCommands(string $code, bool $annotated = FALSE, bool $configured = FALSE): array {
    $tokens = [];
    foreach (\PhpToken::tokenize($code) as $token) {
      if (!$token->is([T_WHITESPACE, T_COMMENT])) {
        $tokens[] = $token;
      }
    }
    $count = count($tokens);

    // Collect the string constants first: an attribute often uses one, like
    // name: self::NAME, and the constant is defined later in the class.
    $constants = [];
    foreach ($tokens as $i => $token) {
      if ($token->id !== T_CONST) {
        continue;
      }
      // The name is before the equals sign, with or without a type.
      for ($j = $i + 2; $j < $i + 4 && $j + 1 < $count; $j++) {
        $end = $tokens[$j + 2]->text ?? '';
        if ($tokens[$j]->text === '=' && $tokens[$j + 1]->id === T_CONSTANT_ENCAPSED_STRING && ($end === ';' || $end === ',')) {
          $constants[$tokens[$j - 1]->text] = self::unquote($tokens[$j + 1]->text);
        }
      }
    }

    $commands = [];
    $configured_command = NULL;
    foreach ($tokens as $i => $token) {
      if ($token->id === T_ATTRIBUTE) {
        foreach (self::readAttributes($tokens, $i) as $short_name => $arguments) {
          // AsCommand is the attribute of Symfony Console, with the name, the
          // description and the aliases. Command is the attribute of Drush,
          // with the name and the aliases.
          if ($short_name === 'AsCommand' || ($annotated && $short_name === 'Command')) {
            $name = $arguments['name'] ?? $arguments[0] ?? NULL;
            $aliases = $arguments['aliases'] ?? $arguments[$short_name === 'AsCommand' ? 2 : 1] ?? [];
            if ($name !== NULL) {
              $commands[] = self::buildCommand(self::evaluate($name, $constants), self::evaluate($aliases, $constants), $token->line, $short_name === 'Command');
            }
          }
        }
      }
      elseif ($annotated && $token->id === T_DOC_COMMENT && preg_match('/^(.*^[ \t]*(?:\/\*\*|\*)[ \t]*)@command[ \t]+(\S+)/ms', $token->text, $matches)) {
        $aliases = preg_match('/^[ \t]*\*[ \t]*@aliases[ \t]+(.+)$/m', $token->text, $alias_matches) ? $alias_matches[1] : '';
        $commands[] = self::buildCommand($matches[2], preg_split('/[\s,]+/', trim($aliases), -1, PREG_SPLIT_NO_EMPTY), $token->line + substr_count($matches[1], "\n"), TRUE);
      }
      elseif ($configured && self::isMethodCall($tokens, $i, 'setName', 'setAliases')) {
        $value = self::evaluate(self::readArguments($tokens, $i + 1)[0][0] ?? [], $constants);
        $configured_command ??= ['name' => NULL, 'aliases' => [], 'line' => $token->line];
        if ($token->text === 'setName') {
          $configured_command['name'] = is_string($value) ? $value : NULL;
          $configured_command['line'] = $token->line;
        }
        else {
          $configured_command['aliases'] = (array) $value;
        }
      }
    }
    // Without an attribute, the name comes from setName().
    if (!$commands && isset($configured_command['name'])) {
      $commands[] = self::buildCommand($configured_command['name'], $configured_command['aliases'], $configured_command['line'], FALSE);
    }
    // A method may have the annotation and the attribute for the same
    // command, to work with more versions of Drush.
    $unique = [];
    foreach ($commands as $command) {
      if ($command['name'] === '') {
        continue;
      }
      if (isset($unique[$command['name']])) {
        $unique[$command['name']]['aliases'] = array_values(array_unique(array_merge($unique[$command['name']]['aliases'], $command['aliases'])));
      }
      else {
        $unique[$command['name']] = $command;
      }
    }
    return array_values($unique);
  }

  /**
   * Checks whether a token is the name of a method in a call on an object.
   *
   * @param \PhpToken[] $tokens
   *   The tokens of the file, without whitespace and comments.
   * @param int $index
   *   The index of the token.
   * @param string ...$methods
   *   The names of the methods.
   *
   * @return bool
   *   TRUE for a call of one of the methods.
   */
  protected static function isMethodCall(array $tokens, int $index, string ...$methods): bool {
    return $tokens[$index]->id === T_STRING
      && in_array($tokens[$index]->text, $methods, TRUE)
      && $index > 0
      && $tokens[$index - 1]->id === T_OBJECT_OPERATOR
      && ($tokens[$index + 1]->text ?? '') === '(';
  }

  /**
   * Builds a command from the values in the code.
   *
   * @param string|array $name
   *   The name. It may have aliases after the name, separated by "|".
   * @param string|array $aliases
   *   The aliases.
   * @param int $line
   *   The line of the command.
   * @param bool $method
   *   Whether the command is a method of a class.
   *
   * @return array{name: string, aliases: list<string>, line: int, method: bool}
   *   The command.
   */
  protected static function buildCommand(string|array $name, string|array $aliases, int $line, bool $method): array {
    $names = explode('|', is_array($name) ? implode('|', $name) : $name);
    // A name that starts with "|" is a hidden command of Symfony Console.
    if ($names[0] === '' && count($names) > 1) {
      array_shift($names);
    }
    $name = array_shift($names);
    $aliases = array_merge($names, array_map('strval', (array) $aliases));
    return [
      'name' => $name,
      'aliases' => array_values(array_unique(array_diff($aliases, ['', $name]))),
      'line' => $line,
      'method' => $method,
    ];
  }

  /**
   * Finds the hooks of Drush in the code of a PHP file.
   *
   * @param string $code
   *   The code.
   *
   * @return list<array{type: string, target: ?string, line: int}>
   *   The hooks, with the type, the target and the line of each. The target
   *   is NULL for a hook without one.
   */
  public static function parseHooks(string $code): array {
    $tokens = [];
    foreach (\PhpToken::tokenize($code) as $token) {
      if (!$token->is([T_WHITESPACE, T_COMMENT])) {
        $tokens[] = $token;
      }
    }
    $hooks = [];
    foreach ($tokens as $i => $token) {
      if ($token->id === T_ATTRIBUTE) {
        foreach (self::readAttributes($tokens, $i) as $short_name => $arguments) {
          $type = $arguments['type'] ?? $arguments[0] ?? NULL;
          if ($short_name !== 'Hook' || $type === NULL) {
            continue;
          }
          $type = self::evaluate($type, []);
          $target = isset($arguments['target']) || isset($arguments[1]) ? self::evaluate($arguments['target'] ?? $arguments[1], []) : NULL;
          if (is_string($type)) {
            // A constant of HookManager, like HookManager::INTERACT.
            $constant = str_contains($type, '::') ? substr($type, strrpos($type, ':') + 1) : $type;
            $hooks[] = [
              'type' => self::HOOK_TYPES[$constant] ?? $type,
              'target' => is_string($target) && $target !== '' ? $target : NULL,
              'line' => $token->line,
            ];
          }
        }
      }
      elseif ($token->id === T_DOC_COMMENT && preg_match('/^(.*^[ \t]*(?:\/\*\*|\*)[ \t]*)@hook[ \t]+(\S+)(?:[ \t]+([^\s*]\S*))?/ms', $token->text, $matches)) {
        $hooks[] = [
          'type' => $matches[2],
          'target' => ($matches[3] ?? '') !== '' ? $matches[3] : NULL,
          'line' => $token->line + substr_count($matches[1], "\n"),
        ];
      }
    }
    return $hooks;
  }

  /**
   * Finds the class in the code of a PHP file.
   *
   * @param string $code
   *   The code.
   *
   * @return array{name: string, line: int}|null
   *   The name of the first class without the namespace, and the line of the
   *   name. NULL if the file has no class, or the class is abstract.
   */
  public static function parseClass(string $code): ?array {
    $tokens = [];
    foreach (\PhpToken::tokenize($code) as $token) {
      if (!$token->is([T_WHITESPACE, T_COMMENT, T_DOC_COMMENT])) {
        $tokens[] = $token;
      }
    }
    foreach ($tokens as $i => $token) {
      // Leave out ::class, and anonymous classes after "new".
      if ($token->id !== T_CLASS || !isset($tokens[$i + 1]) || $tokens[$i + 1]->id !== T_STRING) {
        continue;
      }
      for ($j = $i - 1; $j >= 0 && $tokens[$j]->is([T_FINAL, T_READONLY, T_ABSTRACT]); $j--) {
        if ($tokens[$j]->id === T_ABSTRACT) {
          return NULL;
        }
      }
      return ['name' => $tokens[$i + 1]->text, 'line' => $tokens[$i + 1]->line];
    }
    return NULL;
  }

  /**
   * Reads the attributes of an attribute group.
   *
   * @param \PhpToken[] $tokens
   *   The tokens of the file, without whitespace and comments.
   * @param int $index
   *   The index of the token that starts the group.
   *
   * @return array<string, array<int|string, \PhpToken[]>>
   *   The arguments of each attribute, keyed by the name of the attribute
   *   without the namespace. See ::readArguments() for the arguments.
   */
  protected static function readAttributes(array $tokens, int $index): array {
    $attributes = [];
    $index++;
    while (isset($tokens[$index]) && $tokens[$index]->is([T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED])) {
      $parts = explode('\\', $tokens[$index]->text);
      $short_name = end($parts);
      $index++;
      $arguments = [];
      if (($tokens[$index]->text ?? '') === '(') {
        [$arguments, $index] = self::readArguments($tokens, $index);
      }
      $attributes[$short_name] = $arguments;
      if (($tokens[$index]->text ?? '') !== ',') {
        break;
      }
      $index++;
    }
    return $attributes;
  }

  /**
   * Reads the arguments of a call or an attribute.
   *
   * @param \PhpToken[] $tokens
   *   The tokens of the file, without whitespace and comments.
   * @param int $index
   *   The index of the opening bracket.
   *
   * @return array{0: array<int|string, \PhpToken[]>, 1: int}
   *   The tokens of each argument, keyed by the name for named arguments and
   *   by the position for the others, and the index after the closing
   *   bracket.
   */
  protected static function readArguments(array $tokens, int $index): array {
    $arguments = [];
    $current = [];
    $depth = 0;
    $add = static function () use (&$arguments, &$current): void {
      if ($current) {
        // A named argument starts with the name and a colon.
        if (count($current) > 2 && $current[0]->id === T_STRING && $current[1]->text === ':') {
          $arguments[$current[0]->text] = array_slice($current, 2);
        }
        else {
          $arguments[] = $current;
        }
      }
      $current = [];
    };
    for ($count = count($tokens); $index < $count; $index++) {
      $token = $tokens[$index];
      // A bracket or a comma in a string is part of a longer token, with an
      // ID of 256 or higher, so it is not taken as code.
      $character = $token->id < 256 ? $token->text : '';
      // These tokens open a bracket but are longer than one character: #[ is
      // closed by ], and {$ and ${ in strings are closed by }.
      if ($token->is([T_ATTRIBUTE, T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES])) {
        $character = '{';
      }
      if (in_array($character, ['(', '[', '{'], TRUE)) {
        if ($depth++ === 0) {
          continue;
        }
      }
      elseif (in_array($character, [')', ']', '}'], TRUE)) {
        if (--$depth === 0) {
          $add();
          return [$arguments, $index + 1];
        }
      }
      elseif ($character === ',' && $depth === 1) {
        $add();
        continue;
      }
      $current[] = $token;
    }
    return [$arguments, $index];
  }

  /**
   * Gets the value of an expression in the code.
   *
   * @param \PhpToken[] $tokens
   *   The tokens of the expression.
   * @param array<string, string> $constants
   *   The constants of the file with text as the value, keyed by name.
   *
   * @return string|list<string>
   *   The value for text, for a constant of the same class and for an array
   *   of those. The code as written for anything else.
   */
  protected static function evaluate(array $tokens, array $constants): string|array {
    $count = count($tokens);
    if ($count === 1 && $tokens[0]->id === T_CONSTANT_ENCAPSED_STRING) {
      return self::unquote($tokens[0]->text);
    }
    if ($count === 3 && $tokens[1]->id === T_DOUBLE_COLON && in_array(strtolower($tokens[0]->text), ['self', 'static'], TRUE) && isset($constants[$tokens[2]->text])) {
      return $constants[$tokens[2]->text];
    }
    if ($count >= 2 && $tokens[0]->text === '[' && $tokens[$count - 1]->text === ']') {
      $values = [];
      foreach (self::readArguments($tokens, 0)[0] as $item) {
        $value = self::evaluate($item, $constants);
        $values = array_merge($values, (array) $value);
      }
      return $values;
    }
    return implode('', array_map(static fn (\PhpToken $token): string => $token->text, $tokens));
  }

  /**
   * Gets the text of a string in the code.
   *
   * @param string $string
   *   The string with the quotes.
   *
   * @return string
   *   The text.
   */
  protected static function unquote(string $string): string {
    $text = substr($string, 1, -1);
    return $string[0] === '"' ? stripcslashes($text) : strtr($text, ['\\\\' => '\\', "\\'" => "'"]);
  }

  /**
   * Finds the PHP files in a directory and in the directories below it.
   *
   * @param string $directory
   *   The path of the directory.
   *
   * @return list<string>
   *   The paths of the files. Empty if there is no such directory.
   */
  protected function findPhpFiles(string $directory): array {
    if (!$this->fileFinder->isDirectory($directory)) {
      return [];
    }
    return $this->fileFinder->findFiles($directory, static fn (string $name): bool => str_ends_with($name, '.php'));
  }

  /**
   * Gets the classes of the services with a tag in a services file.
   *
   * @param string $file
   *   The path of the services file.
   * @param string $tag
   *   The name of the tag.
   *
   * @return list<string>
   *   The names of the classes. Empty if there is no such file.
   */
  protected function getTaggedClasses(string $file, string $tag): array {
    if (!is_file($file)) {
      return [];
    }
    try {
      $services = Yaml::decode((string) file_get_contents($file))['services'] ?? [];
    }
    catch (InvalidDataTypeException) {
      return [];
    }
    $classes = [];
    foreach (is_array($services) ? $services : [] as $id => $service) {
      foreach (is_array($service) ? (array) ($service['tags'] ?? []) : [] as $service_tag) {
        if ((is_array($service_tag) ? ($service_tag['name'] ?? NULL) : $service_tag) === $tag) {
          // A service without a class has the class as the name.
          $classes[] = ltrim((string) ($service['class'] ?? $id), '\\');
        }
      }
    }
    return $classes;
  }

  /**
   * Gets the file of a class of an extension.
   *
   * @param string $root
   *   The path of the directory of the extension.
   * @param string $extension
   *   The machine name of the extension.
   * @param string $class
   *   The name of the class.
   *
   * @return string|null
   *   The path of the file, or NULL if the class is not in the namespace of
   *   the extension or the file does not exist.
   */
  protected function getClassFile(string $root, string $extension, string $class): ?string {
    $prefix = 'Drupal\\' . $extension . '\\';
    if (!str_starts_with($class, $prefix)) {
      return NULL;
    }
    $file = $root . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    return is_file($file) ? $file : NULL;
  }

}
