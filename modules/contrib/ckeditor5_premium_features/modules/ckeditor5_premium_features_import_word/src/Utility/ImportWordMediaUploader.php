<?php

/*
 * Copyright (c) 2003-2026, CKSource Holding sp. z o.o. All rights reserved.
 * For licensing, see https://ckeditor.com/legal/ckeditor-oss-license
 */

declare(strict_types=1);

namespace Drupal\ckeditor5_premium_features_import_word\Utility;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\File\FileExists;
use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\Lock\LockBackendInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\editor\EditorInterface;
use Drupal\file\FileInterface;
use Drupal\file\Plugin\Field\FieldType\FileFieldItemList;
use Drupal\file\Plugin\Field\FieldType\FileItem;
use Drupal\file\Validation\FileValidatorInterface;
use Drupal\media\MediaInterface;

/**
 * Helper for upload image and creating new media entity.
 */
class ImportWordMediaUploader {

  const DEFAULT_UPLOAD_DIR = 'cke5-word-import-images';

  /**
   * Image MIME types that can be uploaded, mapped to the file extension used.
   */
  const ALLOWED_MIME_TYPES = [
    'image/png' => 'png',
    'image/jpeg' => 'jpg',
    'image/gif' => 'gif',
    'image/webp' => 'webp',
  ];

  /**
   * Constructs a new ImportWordMediaUploader.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Drupal\Core\File\FileSystemInterface $fileSystem
   *   The file system.
   * @param \Drupal\Core\Lock\LockBackendInterface $lock
   *   The lock backend.
   * @param \Drupal\Core\Session\AccountInterface $currentUser
   *   The current user.
   * @param \Drupal\file\Validation\FileValidatorInterface $fileValidator
   *   The file validator.
   */
  public function __construct(
    protected EntityTypeManagerInterface $entityTypeManager,
    protected FileSystemInterface $fileSystem,
    protected LockBackendInterface $lock,
    protected AccountInterface $currentUser,
    protected FileValidatorInterface $fileValidator,
  ) {
  }

  /**
   * Handles media entity creation.
   *
   * @param \Drupal\editor\EditorInterface $editor
   *   The editor.
   * @param string $base64Content
   *   The image as a base64 encoded data URI.
   *
   * @return string
   *   The media uuid.
   *
   * @throws \Exception
   */
  public function createMedia(EditorInterface $editor, string $base64Content): string {
    $settings = $editor->getSettings();
    if (!in_array('importWord', $settings['toolbar']['items'], TRUE)) {
      throw new \Exception('Import Word plugin not enabled', 400);
    }
    if (empty($settings['plugins']['ckeditor5_premium_features_import_word__import_word']['upload_media']['enabled'])) {
      throw new \Exception('Import Word plugin not enabled', 400);
    }
    $config = $settings['plugins']['ckeditor5_premium_features_import_word__import_word']['upload_media'];
    $uploadDir = $config['image_destination_dir'] ?? self::DEFAULT_UPLOAD_DIR;

    if (empty($config['media_bundle'])) {
      throw new \Exception('No media bundle provided', 400);
    }
    $bundle = $config['media_bundle'];
    if (empty($config['media_field_name'])) {
      throw new \Exception('No media field provided', 400);
    }
    $mediaFileFieldName = $config['media_field_name'];

    /** @var \Drupal\media\MediaInterface $media */
    $media = $this->entityTypeManager->getStorage('media')->create(['bundle' => $bundle]);
    $fieldItems = $media->hasField($mediaFileFieldName) ? $media->get($mediaFileFieldName) : NULL;
    if (!$fieldItems instanceof FileFieldItemList) {
      throw new \Exception('Invalid media field provided', 400);
    }
    $fieldItem = $fieldItems->appendItem();
    if (!$fieldItem instanceof FileItem) {
      throw new \Exception('Invalid media field provided', 400);
    }
    // Validate the image against the same rules as the media field's widget.
    $validators = $fieldItem->getUploadValidators();
    $validators['FileIsImage'] = [];

    [$imageContent, $mimeType] = $this->decodeImage($base64Content);
    $file = $this->createFileEntity($imageContent, $mimeType, $uploadDir, $validators);

    $this->saveMediaEntity($media, $mediaFileFieldName, $file);

    return $media->uuid();
  }

  /**
   * Creates new file entity.
   *
   * @param string $imageContent
   *   Binary image content.
   * @param string $mimeType
   *   The image MIME type, one of the self::ALLOWED_MIME_TYPES keys.
   * @param string $destinationDir
   *   Destination where the image will be put.
   * @param array $validators
   *   File validators to check the image against.
   *
   * @return \Drupal\file\FileInterface
   *   New file entity.
   *
   * @throws \Exception
   */
  private function createFileEntity(string $imageContent, string $mimeType, string $destinationDir, array $validators): FileInterface {
    $filename = 'image_' . bin2hex(random_bytes(5)) . '.' . self::ALLOWED_MIME_TYPES[$mimeType];
    // Write to the temporary directory first, so that an invalid file never
    // reaches the destination directory.
    $tempUri = $this->fileSystem->saveData($imageContent, 'temporary://' . $filename, FileExists::Rename);

    /**
     * @var \Drupal\file\FileInterface $file
     */
    $file = $this->entityTypeManager->getStorage('file')->create([
      'uri' => $tempUri,
      'filename' => $filename,
      'filemime' => $mimeType,
      'filesize' => strlen($imageContent),
      'uid' => $this->currentUser->id(),
    ]);
    $violations = $this->fileValidator->validate($file, $validators);
    if (count($violations) > 0) {
      $this->fileSystem->delete($tempUri);
      throw new \Exception('Image validation failed: ' . $violations->get(0)->getMessage(), 400);
    }

    $destination = "public://{$destinationDir}";
    $this->fileSystem->prepareDirectory($destination, FileSystemInterface::CREATE_DIRECTORY);
    $file->setFileUri($this->fileSystem->move($tempUri, $destination . '/' . $filename, FileExists::Rename));
    $file->setFilename(basename($file->getFileUri()));
    $file->setPermanent();
    $file->save();
    return $file;
  }

  /**
   * Saves the media entity with the image.
   *
   * @param \Drupal\media\MediaInterface $media
   *   New, unsaved media entity.
   * @param string $mediaFileFieldName
   *   Field name in media bundle.
   * @param \Drupal\file\FileInterface $file
   *   File entity.
   *
   * @throws \Drupal\Core\Entity\EntityStorageException
   */
  private function saveMediaEntity(MediaInterface $media, string $mediaFileFieldName, FileInterface $file): void {
    $media->setName('import-word-file-' . $file->getFilename());
    $media->set($mediaFileFieldName, $file);
    $media->save();
  }

  /**
   * Decodes a base64 data URI with an allowed image type.
   *
   * @param string $dataUri
   *   Base64 encoded data URI, e.g. "data:image/png;base64,...".
   *
   * @return array
   *   The binary image content and its MIME type detected from the content.
   *
   * @throws \Exception
   */
  private function decodeImage(string $dataUri): array {
    [$header, $data] = explode(',', $dataUri, 2) + ['', ''];
    if (!preg_match('#^data:image/[a-z0-9.+-]+;base64$#i', $header)) {
      throw new \Exception('Wrong base64 data provided', 400);
    }
    $imageContent = base64_decode($data, TRUE);
    if (!$imageContent) {
      throw new \Exception('Wrong base64 data provided', 400);
    }
    // Do not trust the declared type, detect it from the content instead.
    $imageInfo = @getimagesizefromstring($imageContent);
    $mimeType = $imageInfo['mime'] ?? '';
    if (!isset(self::ALLOWED_MIME_TYPES[$mimeType])) {
      throw new \Exception('Unsupported image type', 400);
    }
    return [$imageContent, $mimeType];
  }

}
