<?php

/*
 * Copyright (c) 2003-2026, CKSource Holding sp. z o.o. All rights reserved.
 * For licensing, see https://ckeditor.com/legal/ckeditor-oss-license
 */

/**
 * @file
 * Post update functions for CKEditor 5 Plugin Pack.
 */

/**
 * Add the missing allow_html_embed setting.
 */
function ckeditor5_plugin_pack_post_update_add_allow_html_embed(): void {
  $config = \Drupal::configFactory()->getEditable('ckeditor5_plugin_pack.settings');
  if ($config->get('allow_html_embed') === NULL) {
    $config->set('allow_html_embed', FALSE)->save();
  }
}
