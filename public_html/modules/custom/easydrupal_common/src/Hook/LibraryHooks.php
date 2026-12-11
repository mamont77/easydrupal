<?php

declare(strict_types=1);

namespace Drupal\easydrupal_common\Hook;

use Drupal\Core\Hook\Attribute\Hook;

/**
 * Library hook implementations for easydrupal_common.
 */
final class LibraryHooks {

  /**
   * Contrib CKEditor 5 plugin libraries that miss a core/ckeditor5 dependency.
   *
   * Their scripts are built against the CKEditor 5 DLL. Without the
   * dependency Drupal may print them before ckeditor5-dll.js, so their plugins
   * never register and every editor fails with a "plugin not found" error.
   */
  private const CKEDITOR5_LIBRARIES = [
    'ckeditor5_plugin_pack' => ['drupal_powered_by'],
    'ckeditor5_premium_features' => ['error-notifications'],
    'ckeditor5_premium_features_wproofreader' => ['wproofreader'],
  ];

  /**
   * Implements hook_library_info_alter().
   */
  #[Hook('library_info_alter')]
  public function libraryInfoAlter(array &$libraries, string $extension): void {
    foreach (self::CKEDITOR5_LIBRARIES[$extension] ?? [] as $name) {
      if (!isset($libraries[$name])) {
        continue;
      }
      $dependencies = $libraries[$name]['dependencies'] ?? [];
      if (!in_array('core/ckeditor5', $dependencies, TRUE)) {
        array_unshift($dependencies, 'core/ckeditor5');
        $libraries[$name]['dependencies'] = $dependencies;
      }
    }
  }

}
