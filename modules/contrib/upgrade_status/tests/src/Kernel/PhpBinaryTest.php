<?php

namespace Drupal\Tests\upgrade_status\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\upgrade_status\PhpStanAnalyzer;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\Process\PhpExecutableFinder;

/**
 * Tests finding the PHP binary that runs PHPStan.
 *
 * @group upgrade_status
 */
#[RunTestsInSeparateProcesses]
#[Group('upgrade_status')]
final class PhpBinaryTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['upgrade_status'];

  /**
   * Tests the PHP binary from settings.php and the checks of the binary.
   */
  public function testPhpBinary(): void {
    $analyzer = $this->container->get('upgrade_status.phpstan_analyzer');
    $method = new \ReflectionMethod($analyzer, 'findPhpPath');

    // Without the setting, the binary that runs the tests is found.
    $this->assertSame(realpath(PHP_BINARY), realpath($method->invoke($analyzer)));

    // The setting is used first.
    $this->setSetting('upgrade_status_php_binary', PHP_BINARY);
    $this->assertSame(PHP_BINARY, $method->invoke($analyzer));

    // Another binary is run once to get its version, which is then kept,
    // because the report page prepares the environment on every view.
    $link = sys_get_temp_dir() . '/upgrade_status_test_php_' . $this->databasePrefix;
    symlink(PHP_BINARY, $link);
    try {
      $this->setSetting('upgrade_status_php_binary', $link);
      $this->assertSame($link, $method->invoke($analyzer));
      $cid = 'upgrade_status:php_binary:' . hash('sha256', implode(':', [$link, filemtime($link), filesize($link)]));
      $this->assertSame(PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION, $this->container->get('cache.default')->get($cid)->data);
    }
    finally {
      unlink($link);
    }

    // Something that is not PHP is not used.
    $not_php = $this->root . '/index.php';
    $this->setSetting('upgrade_status_php_binary', $not_php);
    try {
      $method->invoke($analyzer);
      $this->fail('A file that is not PHP was used as the PHP binary.');
    }
    catch (\Exception $e) {
      $this->assertSame("The PHP binary $not_php is not a working PHP command line binary. Set \$settings['upgrade_status_php_binary'] in settings.php to the PHP command line binary, like /usr/bin/php.", $e->getMessage());
    }
  }

  /**
   * Tests the message when the PHP binary is not found.
   */
  public function testPhpBinaryNotFound(): void {
    // On the command line, Symfony always finds the binary that runs the
    // tests. On a web server, Symfony returns an empty string when nothing is
    // found, and FALSE for a wrong PHP_BINARY or PHP_PATH environment
    // variable.
    foreach (['', FALSE] as $result) {
      $finder = new class($result) extends PhpExecutableFinder {

        public function __construct(private readonly string|false $result) {
          parent::__construct();
        }

        /**
         * {@inheritdoc}
         */
        public function find(bool $includeArgs = TRUE): string|false {
          return $this->result;
        }

      };
      $analyzer = new PhpStanAnalyzer(
        $this->container->get('logger.channel.upgrade_status'),
        $this->container->get('file_system'),
        $this->container->get('extension.list.module'),
        $this->container->get('cache.default'),
        $this->container->get('upgrade_status.file_finder'),
        $finder,
      );
      $method = new \ReflectionMethod($analyzer, 'findPhpPath');
      try {
        $method->invoke($analyzer);
        $this->fail('No exception for a PHP binary that was not found.');
      }
      catch (\Exception $e) {
        $this->assertSame("The PHP binary was not found. Set \$settings['upgrade_status_php_binary'] in settings.php to the PHP command line binary, like /usr/bin/php.", $e->getMessage());
      }
    }
  }

}
