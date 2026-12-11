<?php

/**
 * @file
 * Post update functions for EasyDrupal Common.
 */

declare(strict_types=1);

/**
 * Copy media categories into the Media Directories "directory" field.
 */
function easydrupal_common_post_update_media_categories_to_directory(array &$sandbox): string {
  $storage = \Drupal::entityTypeManager()->getStorage('media');

  if (!isset($sandbox['ids'])) {
    // Access check is disabled: this is a system task that must see all media.
    $sandbox['ids'] = array_values($storage->getQuery()
      ->accessCheck(FALSE)
      ->exists('field_media_categories')
      ->notExists('directory')
      ->sort('mid')
      ->execute());
    $sandbox['total'] = count($sandbox['ids']);
    $sandbox['updated'] = 0;
  }

  $batch = array_splice($sandbox['ids'], 0, 25);
  /** @var \Drupal\media\MediaInterface $media */
  foreach ($storage->loadMultiple($batch) as $media) {
    if (!$media->hasField('directory') || !$media->get('directory')->isEmpty()) {
      continue;
    }
    // The directory field is single-valued, so the first category wins.
    $tid = $media->get('field_media_categories')->target_id;
    if (!$tid) {
      continue;
    }
    $media->set('directory', $tid);
    // Keep the changed time and avoid creating a new revision.
    $media->setNewRevision(FALSE);
    $media->setSyncing(TRUE);
    $media->save();
    $sandbox['updated']++;
  }

  $sandbox['#finished'] = $sandbox['ids'] ? 1 - count($sandbox['ids']) / max($sandbox['total'], 1) : 1;

  return (string) t('Copied media categories to the directory field for @count of @total media items.', [
    '@count' => $sandbox['updated'],
    '@total' => $sandbox['total'],
  ]);
}
