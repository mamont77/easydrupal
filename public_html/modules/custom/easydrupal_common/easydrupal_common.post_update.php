<?php

/**
 * @file
 * Post update functions for EasyDrupal Common.
 */

declare(strict_types=1);

use Drupal\Core\Field\FieldPurger;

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

/**
 * Delete the deprecated "Sourse Code" paragraphs and their field.
 *
 * Their code was moved into the article body. This runs before the
 * configuration import, so the import can uninstall GeSHi and Paragraphs:
 * modules cannot be uninstalled while their content or field data exists.
 *
 * cspell:ignore sourse
 */
function easydrupal_common_post_update_delete_source_code_paragraphs(): string {
  $entity_type_manager = \Drupal::entityTypeManager();
  $messages = [];

  $field_storage = $entity_type_manager->getStorage('field_storage_config')->load('node.field_sourse_code_paragraph');
  if ($field_storage) {
    $field_storage->delete();
    $messages[] = 'deleted the field_sourse_code_paragraph field';
  }

  if ($entity_type_manager->hasDefinition('paragraph')) {
    $storage = $entity_type_manager->getStorage('paragraph');
    // Access check is disabled: this is a system task that must see all
    // paragraphs.
    $ids = $storage->getQuery()->accessCheck(FALSE)->execute();
    foreach (array_chunk($ids, 50) as $chunk) {
      $storage->delete($storage->loadMultiple($chunk));
    }
    $messages[] = sprintf('deleted %d paragraphs', count($ids));

    $type = $entity_type_manager->getStorage('paragraphs_type')->load('sourse_code');
    if ($type) {
      $type->delete();
      $messages[] = 'deleted the sourse_code paragraph type';
    }
  }

  // Remove the data of deleted fields now instead of on later cron runs.
  $deleted_fields = \Drupal::service('entity_field.deleted_fields_repository');
  $purger = \Drupal::service(FieldPurger::class);
  for ($i = 0; $i < 100 && $deleted_fields->getFieldStorageDefinitions(); $i++) {
    $purger->purgeBatch(500);
  }
  if ($deleted_fields->getFieldStorageDefinitions()) {
    $messages[] = 'some field data is still pending deletion';
  }

  return $messages ? ucfirst(implode(', ', $messages)) . '.' : 'Nothing to delete.';
}
