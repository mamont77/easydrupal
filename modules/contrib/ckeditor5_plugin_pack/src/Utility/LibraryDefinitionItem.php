<?php

/*
 * Copyright (c) 2003-2026, CKSource Holding sp. z o.o. All rights reserved.
 * For licensing, see https://ckeditor.com/legal/ckeditor-oss-license
 */

declare(strict_types=1);

namespace Drupal\ckeditor5_plugin_pack\Utility;

use Drupal\Component\Utility\NestedArray;

/**
 * Provides the library definition item.
 */
class LibraryDefinitionItem {

  // Translations available through CKSource CDN.
  const AVAILABLE_TRANSLATIONS = [
    'ar', 'bg', 'bn', 'ca', 'cs', 'da', 'de', 'el', 'en-au', 'es', 'et', 'fi', 'fr', 'gl', 'he', 'hi', 'hr', 'hu',
    'id', 'it', 'ja', 'ko', 'lt', 'lv', 'ms', 'nl', 'no', 'pl', 'pt', 'pt-br', 'ro', 'ru', 'sk', 'sr', 'sr-latn', 'sv',
    'th', 'tr', 'uk', 'vi', 'zh', 'zh-cn',
  ];

  // Plugins that does not have any translations.
  const UNTRANSLATABLE_PLUGINS = [
    'mention',
  ];

  /**
   * Constructs the library instance.
   *
   * @param string $id
   *   The id of the library (will be prefixed with the module name).
   * @param string $baseDirectory
   *   The base directory to use when registering the files.
   * @param array $jsData
   *   The JS data to be passed to the definition.
   * @param array $cssData
   *   The CSS data to be passed to the definition.
   * @param array $dependencies
   *   The dependencies to be added to the definition.
   */
  public function __construct(
    protected string $id,
    protected string $baseDirectory = '',
    protected array $jsData = [],
    protected array $cssData = [],
    protected array $dependencies = [],
  ) {
  }

  /**
   * The library ID.
   *
   * @return string
   *   The ID.
   */
  public function id(): string {
    return $this->id;
  }

  /**
   * Adds the remote JS to the library.
   *
   * @param string $name
   *   The name of the library file without extension.
   */
  public function addRemoteJs(string $name): void {
    $files_with_langcodes = ["{$this->baseDirectory}{$name}/{$name}.js" => NULL];

    if (!in_array($name, $this::UNTRANSLATABLE_PLUGINS, TRUE) && \Drupal::moduleHandler()->moduleExists('language')) {
      $languages = $this->getAvailableTranslations();
      foreach ($languages as $language) {
        $files_with_langcodes["{$this->baseDirectory}{$name}/translations/{$language}.js"] = $language;
      }
    }

    foreach ($files_with_langcodes as $file_name => $langcode) {
      $this->jsData[$file_name] = [
        'type' => 'external',
        'minified' => 'true',
        'attributes' => [
          'crossorigin' => 'anonymous',
        ],
      ];
      if ($langcode !== NULL) {
        // Allows the core CKEditor 5 hook_js_alter() implementation to drop
        // translation files that do not match the current page language.
        $this->jsData[$file_name]['ckeditor5_langcode'] = $langcode;
      }
    }

  }

  /**
   * Adds the local JS to the library.
   *
   * @param string $name
   *   The name of the library file without extension.
   */
  public function addLocalJs(string $name): void {
    $this->jsData["{$this->baseDirectory}{$name}/{$name}.js"] = [
      'group' => JS_LIBRARY,
      'type' => 'file',
      'minified' => TRUE,
    ];

    // Core sets the editor UI language only when the locale module is enabled.
    if (in_array($name, $this::UNTRANSLATABLE_PLUGINS, TRUE) || !\Drupal::moduleHandler()->moduleExists('locale')) {
      return;
    }

    // Library definitions are cached per theme, not per language, so all
    // translation files are registered here. Each one is tagged with the
    // "ckeditor5_langcode" key, which makes the core CKEditor 5 hook_js_alter()
    // implementation keep only the file matching the current page language.
    $translations_path = "{$this->baseDirectory}{$name}/translations/";
    $translation_files = glob(DRUPAL_ROOT . $translations_path . '*.js') ?: [];
    foreach ($translation_files as $translation_file) {
      $langcode = basename($translation_file, '.js');
      $this->jsData[$translations_path . $langcode . '.js'] = [
        'group' => JS_LIBRARY,
        'type' => 'file',
        'minified' => TRUE,
        'preprocess' => TRUE,
        'ckeditor5_langcode' => $langcode,
      ];
    }
  }

  /**
   * Adds the dependency to the list of dependencies.
   *
   * @param string $name
   *   The dependency name.
   */
  public function addDependency(string $name): void {
    if (in_array($name, $this->dependencies, TRUE)) {
      return;
    }

    $this->dependencies[] = $name;
  }

  /**
   * Gets the full library definition data.
   *
   * @return array
   *   The definition.
   */
  public function getDefinition(): array {
    $definition = [
      'js' => $this->jsData,
      'css' => $this->cssData,
      'dependencies' => $this->dependencies,
    ];

    return NestedArray::mergeDeepArray([
      $this->getBaseDefinition(), array_filter($definition),
    ], TRUE);
  }

  /**
   * Gets base library definition.
   *
   * Provides some commonly used keys as remote,
   * license, and base dependencies.
   *
   * @return array
   *   The definition.
   */
  public function getBaseDefinition(): array {
    return [
      'remote' => 'https://ckeditor.com/',
      'license' => [
        'name' => 'GNU-GPL-2.0-or-later',
        'url' => 'https://raw.githubusercontent.com/ckeditor/ckeditor5/master/LICENSE.md'
      ],
      'dependencies' => [
        'core/ckeditor5',
      ],
    ];
  }

  /**
   * Gets langcodes of all enabled UI languages.
   *
   * @return array
   *   Array of ISO 639 language codes for all enabled UI languages.
   */
  private function getAvailableTranslations(): array {
    $languages = \Drupal::entityTypeManager()->getStorage('configurable_language')->loadMultiple();
    $langcodes = array_keys($languages);

    return array_intersect($this::AVAILABLE_TRANSLATIONS, $langcodes);
  }

}
