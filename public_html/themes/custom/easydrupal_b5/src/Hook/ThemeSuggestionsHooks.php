<?php

declare(strict_types=1);

namespace Drupal\easydrupal_b5\Hook;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\node\NodeInterface;

/**
 * Template suggestions used by the theme's templates.
 *
 * These replace the suggestions that the twigsuggest module used to provide.
 */
class ThemeSuggestionsHooks {

  public function __construct(
    protected RouteMatchInterface $routeMatch,
    protected EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * Implements hook_theme_suggestions_page_alter().
   *
   * Adds page__node__BUNDLE, used by the landing page template.
   */
  #[Hook('theme_suggestions_page_alter')]
  public function pageAlter(array &$suggestions, array $variables): void {
    $parameter = match ($this->routeMatch->getRouteName()) {
      'entity.node.canonical' => 'node',
      'entity.node.revision' => 'node_revision',
      'entity.node.preview' => 'node_preview',
      default => NULL,
    };
    $node = $parameter ? $this->routeMatch->getParameter($parameter) : NULL;
    if ($node instanceof NodeInterface) {
      $suggestions[] = 'page__node__' . $node->bundle();
    }
  }

  /**
   * Implements hook_theme_suggestions_field_alter().
   *
   * Adds suggestions per view mode, e.g.
   * field--node--project--field-project-url--full.html.twig.
   */
  #[Hook('theme_suggestions_field_alter')]
  public function fieldAlter(array &$suggestions, array $variables): void {
    $element = $variables['element'];
    $field_name = $element['#field_name'];
    $view_mode = $element['#view_mode'];
    $entity_type = $element['#entity_type'];

    $suggestions[] = 'field__' . $field_name . '__' . $view_mode;
    $suggestions[] = 'field__' . $entity_type . '__' . $field_name . '__' . $view_mode;
    $suggestions[] = 'field__' . $entity_type . '__' . $element['#bundle'] . '__' . $field_name . '__' . $view_mode;
  }

  /**
   * Implements hook_theme_suggestions_block_alter().
   *
   * Adds block__REGION, e.g. block--sidebar-second.html.twig.
   */
  #[Hook('theme_suggestions_block_alter')]
  public function blockAlter(array &$suggestions, array $variables): void {
    if (empty($variables['elements']['#id'])) {
      return;
    }
    /** @var \Drupal\block\BlockInterface|null $block */
    $block = $this->entityTypeManager->getStorage('block')->load($variables['elements']['#id']);
    if ($block) {
      $suggestions[] = 'block__' . $block->getRegion();
    }
  }

}
