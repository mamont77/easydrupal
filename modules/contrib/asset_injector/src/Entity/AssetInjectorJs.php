<?php

namespace Drupal\asset_injector\Entity;

use Drupal\asset_injector\AssetInjectorAccessControlHandler;
use Drupal\asset_injector\AssetInjectorListBuilder;
use Drupal\asset_injector\Form\AssetInjectorDeleteForm;
use Drupal\asset_injector\Form\AssetInjectorDisableForm;
use Drupal\asset_injector\Form\AssetInjectorEnableForm;
use Drupal\asset_injector\Form\AssetInjectorJsDuplicateForm;
use Drupal\asset_injector\Form\AssetInjectorJsForm;
use Drupal\Core\Entity\Attribute\ConfigEntityType;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Defines the JS Injector entity.
 */
#[ConfigEntityType(
  id: 'asset_injector_js',
  label: new TranslatableMarkup('JS Injector'),
  config_prefix: 'js',
  entity_keys: [
    'id' => 'id',
    'label' => 'label',
    'status' => 'status',
  ],
  handlers: [
    'access' => AssetInjectorAccessControlHandler::class,
    'list_builder' => AssetInjectorListBuilder::class,
    'form' => [
      'add' => AssetInjectorJsForm::class,
      'edit' => AssetInjectorJsForm::class,
      'delete' => AssetInjectorDeleteForm::class,
      'enable' => AssetInjectorEnableForm::class,
      'disable' => AssetInjectorDisableForm::class,
      'duplicate' => AssetInjectorJsDuplicateForm::class,
    ],
  ],
  links: [
    'canonical' => '/admin/config/development/asset-injector/js/[asset_injector_js]',
    'edit-form' => '/admin/config/development/asset-injector/js/[asset_injector_js]',
    'delete-form' => '/admin/config/development/asset-injector/js/[asset_injector_js]/delete',
    'enable' => '/admin/config/development/asset-injector/js/[asset_injector_js]/enable',
    'disable' => '/admin/config/development/asset-injector/js/[asset_injector_js]/disable',
    'collection' => '/admin/structure/conditions_group',
  ],
  admin_permission: 'administer js assets injector',
  list_cache_tags: ['library_info'],
  config_export: [
    'id',
    'label',
    'code',
    'conditions_require_all',
    'conditions',
    'contexts',
    'header',
    'preprocess',
    'jquery',
    'noscript',
    'noscriptRegion',
  ]
)]
class AssetInjectorJs extends AssetInjectorBase {

  /**
   * Load JS in the header of the page.
   *
   * @var bool
   */
  public $header;

  /**
   * Preprocess JS before adding.
   *
   * @var bool
   */
  public $preprocess = TRUE;

  /**
   * Require jquery.
   *
   * @var string
   */
  public $jquery = FALSE;

  /**
   * Code for <noscript> tag.
   *
   * @var string
   */
  public $noscript;

  /**
   * Region to insert <noscript> code into.
   *
   * @var array
   */
  public $noscriptRegion = [];

  /**
   * Gets the file extension of the asset.
   *
   * @return string
   *   JS extension.
   */
  public function extension(): string {
    return 'js';
  }

  /**
   * {@inheritdoc}
   */
  public function libraryInfo(): array {
    $path = $this->filePathRelativeToDrupalRoot();
    $library_info = [
      'header' => $this->header,
      'js' => [
        $path => [
          'preprocess' => $this->preprocess,
        ],
      ],
    ];

    if ($this->jquery) {
      $library_info['dependencies'] = ['core/jquery'];
    }
    return $library_info;
  }

}
