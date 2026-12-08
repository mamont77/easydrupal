<?php

declare(strict_types=1);

namespace Drupal\AiBestPractices\Composer;

use Drupal\AiBestPractices\Console\AiBestPracticesApplication;

/**
 * Pure composer.json edits applied when the package is removed from a consumer project.
 */
final class ComposerConsumerRollback
{
    /**
     * Removes our Composer script keys (`drupal-ai`, legacy `abp`), this package's
     * `config.allow-plugins` entry, and prunes empty `scripts`, `allow-plugins`, and `config` objects.
     * Object input preserves JSON object/array types in unrelated properties.
     *
     * @param array<string, mixed>|\stdClass $data
     *
     * @return array<string, mixed>|\stdClass
     */
    public static function stripPluginFromComposerData(array|\stdClass $data): array|\stdClass
    {
        $preserveObjects = $data instanceof \stdClass;
        $data = (array) $data;
        if (isset($data['scripts']) && (\is_array($data['scripts']) || $data['scripts'] instanceof \stdClass)) {
            $scripts = (array) $data['scripts'];
            unset($scripts['abp'], $scripts[AiBestPracticesApplication::COMPOSER_SCRIPT_NAME]);
            if ([] === $scripts) {
                unset($data['scripts']);
            } else {
                $data['scripts'] = $preserveObjects ? (object) $scripts : $scripts;
            }
        }

        if (!isset($data['config']) || (!\is_array($data['config']) && !$data['config'] instanceof \stdClass)) {
            return $preserveObjects ? (object) $data : $data;
        }

        $config = (array) $data['config'];
        if (isset($config['allow-plugins']) && (\is_array($config['allow-plugins']) || $config['allow-plugins'] instanceof \stdClass)) {
            $allowed = (array) $config['allow-plugins'];
            unset($allowed[ComposerProjectSynchronizer::PACKAGE_NAME]);
            if ([] === $allowed) {
                unset($config['allow-plugins']);
            } else {
                $config['allow-plugins'] = $preserveObjects ? (object) $allowed : $allowed;
            }
        }

        if ([] === $config) {
            unset($data['config']);
        } else {
            $data['config'] = $preserveObjects ? (object) $config : $config;
        }

        return $preserveObjects ? (object) $data : $data;
    }
}
