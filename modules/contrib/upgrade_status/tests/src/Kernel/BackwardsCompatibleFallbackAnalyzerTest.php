<?php

namespace Drupal\Tests\upgrade_status\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\upgrade_status\DeprecationMessage;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests ignoring the deprecated callable of backwardsCompatibleCall().
 *
 * @group upgrade_status
 */
#[RunTestsInSeparateProcesses]
#[Group('upgrade_status')]
final class BackwardsCompatibleFallbackAnalyzerTest extends KernelTestBase {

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
  private const MODULE = 'upgrade_status_test_bc_fallback';

  /**
   * Tests which fetch modes are reported.
   *
   * @covers \Drupal\upgrade_status\FetchModeDeprecationAnalyzer::analyze
   */
  public function testFetchModes(): void {
    $extension = $this->container->get('extension.list.module')->get(self::MODULE);
    $file = $extension->getPath() . '/' . self::MODULE . '.module';
    $class_file = $extension->getPath() . '/src/OtherCalls.php';

    $deprecations = $this->container->get('upgrade_status.fetch_mode_deprecation_analyzer')->analyze($extension);

    $message = '\PDO::%s is passed as a fetch mode. Deprecated in drupal:11.2.0 and is removed from drupal:12.0.0. Use \Drupal\Core\Database\Statement\FetchAs::%s instead. See https://www.drupal.org/node/3488338.';
    // Nothing is reported in the deprecated callables, in the first function
    // and the second function. In the third function, the current callable is
    // reported, and so are the uses outside of the calls. The class calls other
    // methods than the one of the deprecation helper.
    $this->assertEqualsCanonicalizing(
      [
        "$file:69 " . sprintf($message, 'FETCH_ASSOC', 'Associative'),
        "$file:71 " . sprintf($message, 'FETCH_COLUMN', 'Column'),
        "$file:73 " . sprintf($message, 'FETCH_CLASS', 'ClassObject'),
        "$file:76 " . sprintf($message, 'FETCH_NUM', 'List'),
        "$class_file:19 " . sprintf($message, 'FETCH_ASSOC', 'Associative'),
        "$class_file:21 " . sprintf($message, 'FETCH_OBJ', 'Object'),
      ],
      $this->formatMessages($deprecations),
    );
  }

  /**
   * Tests which uses of $_SESSION are reported.
   *
   * @covers \Drupal\upgrade_status\SessionDeprecationAnalyzer::analyze
   */
  public function testSessionKeys(): void {
    $extension = $this->container->get('extension.list.module')->get(self::MODULE);
    $file = $extension->getPath() . '/' . self::MODULE . '.module';
    $class_file = $extension->getPath() . '/src/OtherCalls.php';

    $deprecations = $this->container->get('upgrade_status.session_deprecation_analyzer')->analyze($extension);

    $deprecated = ' Deprecated in drupal:11.2.0 and is removed from drupal:12.0.0. Use the get(), set() and remove() methods of $request->getSession() instead. See https://www.drupal.org/node/3518527.';
    $message = static fn (string $key): string => "\$_SESSION['upgrade_status_test_$key'] is used directly." . $deprecated;
    $this->assertEqualsCanonicalizing(
      [
        "$file:70 " . $message('current'),
        "$file:70 " . $message('current_read'),
        "$file:74 " . $message('after'),
        "$class_file:20 " . $message('self'),
        "$class_file:22 " . $message('other'),
      ],
      $this->formatMessages($deprecations),
    );
  }

  /**
   * Formats deprecation messages with their file and line.
   *
   * @param \Drupal\upgrade_status\DeprecationMessage[] $deprecations
   *   The deprecation messages.
   *
   * @return string[]
   *   The messages, each starting with its file and line.
   */
  private function formatMessages(array $deprecations): array {
    return array_map(static fn (DeprecationMessage $message): string => $message->getFile() . ':' . $message->getLine() . ' ' . $message->getMessage(), $deprecations);
  }

}
