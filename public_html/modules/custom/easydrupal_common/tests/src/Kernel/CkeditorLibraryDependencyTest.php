<?php

declare(strict_types=1);

namespace Drupal\Tests\easydrupal_common\Kernel;

use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests that contrib CKEditor 5 plugin libraries load after the CKEditor DLL.
 *
 * Without a dependency on core/ckeditor5 these scripts can be emitted before
 * ckeditor5-dll.js, fail to register their plugins and break every editor.
 */
#[Group('easydrupal_common')]
final class CkeditorLibraryDependencyTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'filter',
    'editor',
    'ckeditor5',
    'ckeditor5_plugin_pack',
    'ckeditor5_premium_features',
    'ckeditor5_premium_features_wproofreader',
    'easydrupal_common',
  ];

  /**
   * Provides the libraries that must depend on core/ckeditor5.
   */
  public static function librariesProvider(): array {
    return [
      ['ckeditor5_plugin_pack', 'drupal_powered_by'],
      ['ckeditor5_premium_features', 'error-notifications'],
      ['ckeditor5_premium_features_wproofreader', 'wproofreader'],
    ];
  }

  /**
   * Tests that a CKEditor 5 plugin library depends on core/ckeditor5.
   */
  #[DataProvider('librariesProvider')]
  public function testLibraryDependsOnCkeditor(string $extension, string $name): void {
    $library = $this->container->get('library.discovery')
      ->getLibraryByName($extension, $name);
    $this->assertIsArray($library, "Library $extension/$name exists.");
    $this->assertContains('core/ckeditor5', $library['dependencies'] ?? []);
  }

}
