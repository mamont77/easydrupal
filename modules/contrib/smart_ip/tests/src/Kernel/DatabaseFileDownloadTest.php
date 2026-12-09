<?php

declare(strict_types=1);

namespace Drupal\Tests\smart_ip\Kernel;

use Drupal\Core\Http\ClientFactory;
use Drupal\KernelTests\KernelTestBase;
use Drupal\smart_ip\DatabaseFileUtilityBase;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests downloading and extracting a data source database archive.
 */
#[CoversClass(DatabaseFileUtilityBase::class)]
#[Group('smart_ip')]
#[RunTestsInSeparateProcesses]
final class DatabaseFileDownloadTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'smart_ip',
    'system',
  ];

  /**
   * Tests a gzipped tarball, as MaxMind ships it, is extracted.
   */
  public function testTarball(): void {
    $build = $this->buildDirectory();
    $tar = new \PharData("$build/test.tar");
    $tar->buildFromDirectory($build);
    $tar->compress(\Phar::GZ);
    $this->assertDownload(file_get_contents("$build/test.tar.gz"));
  }

  /**
   * Tests a zip archive, as IP2Location ships it, is extracted.
   */
  public function testZip(): void {
    $build = $this->buildDirectory();
    $zip = new \PharData("$build/test.zip", 0, NULL, \Phar::ZIP);
    $zip->buildFromDirectory($build);
    $this->assertDownload(file_get_contents("$build/test.zip"));
  }

  /**
   * Creates a directory holding the database file in a subfolder.
   */
  private function buildDirectory(): string {
    $build = sys_get_temp_dir() . '/smart_ip_' . $this->randomMachineName();
    mkdir("$build/db", 0777, TRUE);
    file_put_contents("$build/db/test.mmdb", 'database');
    return $build;
  }

  /**
   * Serves the archive and asserts the database file ends up in place.
   */
  private function assertDownload(string $body): void {
    $this->setSetting('file_private_path', $this->siteDirectory . '/private');
    $this->container->get('kernel')->rebuildContainer();
    $this->container = $this->container->get('kernel')->getContainer();

    $client = new Client(['handler' => HandlerStack::create(new MockHandler([new Response(200, [], $body)]))]);
    $factory = $this->createStub(ClientFactory::class);
    $factory->method('fromOptions')->willReturn($client);
    $this->container->set('http_client_factory', $factory);

    $utility = new class() extends DatabaseFileUtilityBase {

      /**
       * Exposes the protected download.
       */
      public static function download(string $url, string $file): bool {
        return (bool) static::requestDatabaseFile($url, $file, 'test');
      }

      /**
       * {@inheritdoc}
       */
      public static function getFilename(): string {
        return 'test.mmdb';
      }

    };
    $this->assertTrue($utility::download('https://example.com/test.archive', 'test.mmdb'));
    $this->assertSame('database', file_get_contents('private://smart_ip/test.mmdb'));
  }

}
