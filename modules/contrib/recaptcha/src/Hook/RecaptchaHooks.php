<?php

namespace Drupal\recaptcha\Hook;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\Render\RendererInterface;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Template\Attribute;
use Drupal\Core\Url;

/**
 * Hook implementations for recaptcha.
 */
class RecaptchaHooks {
  use StringTranslationTrait;

  /**
   * Constructs a RecaptchaHooks object.
   *
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory.
   * @param \Drupal\Core\Render\RendererInterface $renderer
   *   The renderer.
   * @param \Drupal\Core\Language\LanguageManagerInterface $languageManager
   *   The language manager.
   */
  public function __construct(
    protected ConfigFactoryInterface $configFactory,
    protected RendererInterface $renderer,
    protected LanguageManagerInterface $languageManager,
  ) {
  }

  /**
   * Implements hook_help().
   */
  #[Hook('help')]
  public function help($route_name, RouteMatchInterface $route_match) {
    switch ($route_name) {
      case 'help.page.recaptcha':
        $output = '';
        $output .= '<h3>' . $this->t('About') . '</h3>';
        $output .= '<p>' . $this->t('Google <a href=":url">reCAPTCHA</a> is a free service to protect your website from spam and abuse. reCAPTCHA uses an advanced risk analysis engine and adaptive CAPTCHAs to keep automated software from engaging in abusive activities on your site. It does this while letting your valid users pass through with ease.', [
          ':url' => 'https://www.google.com/recaptcha',
        ]) . '</p>';
        $output .= '<h3>' . $this->t('Uses') . '</h3>';
        $output .= '<dl>';
        $output .= '<dt>' . $this->t('Protects and defends') . '</dt>';
        $output .= '<dd>' . $this->t('reCAPTCHA is built for security. Armed with state of the art technology, it always stays at the forefront of spam and abuse fighting trends. reCAPTCHA is on guard for you, so you can rest easy.') . '</dd>';
        $output .= '</dl>';
        $output .= '<h3>' . $this->t('Configuration') . '</h3>';
        $output .= '<ol>';
        $output .= '<li>' . $this->t('Enable reCAPTCHA and CAPTCHA modules in Administration > Extend') . '</li>';
        $output .= '<li>' . $this->t('You will now find a reCAPTCHA tab in the CAPTCHA administration page available at: Administration > Configuration > People > CAPTCHA module settings > reCAPTCHA') . '</li>';
        $output .= '<li>' . $this->t('Register your web site at <a href=":url">https://www.google.com/recaptcha/admin/create</a>', [
          ':url' => 'https://www.google.com/recaptcha/admin/create',
        ]) . '</li>';
        $output .= '<li>' . $this->t('Input the site and private keys into the reCAPTCHA settings.') . '</li>';
        $output .= '<li>' . $this->t('Visit the Captcha administration page and set where you want the reCAPTCHA form to be presented: Administration > Configuration > People > CAPTCHA module settings') . '</li>';
        $output .= '</ol>';
        return $output;
    }
  }

  /**
   * Implements hook_theme().
   */
  #[Hook('theme')]
  public function theme() {
    return [
      'recaptcha_widget_noscript' => [
        'variables' => [
          'widget' => NULL,
        ],
        'template' => 'recaptcha-widget-noscript',
        'initial preprocess' => static::class . ':preprocessRecaptchaWidgetNoscript',
      ],
    ];
  }

  /**
   * Prepares variables for recaptcha-widget-noscript templates.
   *
   * @param array $variables
   *   An associative array containing:
   *   - widget: An array with the sitekey, language and
   *     recaptcha_src_fallback.
   */
  public function preprocessRecaptchaWidgetNoscript(array &$variables): void {
    $variables['sitekey'] = $variables['widget']['sitekey'];
    $variables['language'] = $variables['widget']['language'];
    $variables['url'] = Url::fromUri($variables['widget']['recaptcha_src_fallback'], [
      'query' => [
        'k' => $variables['widget']['sitekey'],
        'hl' => $variables['widget']['language'],
      ],
      'absolute' => TRUE,
    ])->toString();
  }

  /**
   * Implements hook_captcha().
   */
  #[Hook('captcha')]
  public function captcha($op, $captcha_type = '') {
    switch ($op) {
      case 'list':
        return [
          'reCAPTCHA',
        ];

      case 'generate':
        $captcha = [];
        if ($captcha_type == 'reCAPTCHA') {
          $config = $this->configFactory->get('recaptcha.settings');
          $recaptcha_site_key = $config->get('site_key');
          $recaptcha_secret_key = $config->get('secret_key');
          $recaptcha_use_globally = $config->get('use_globally');
          if (!empty($recaptcha_site_key) && !empty($recaptcha_secret_key)) {
            // Build the reCAPTCHA captcha form if site_key and secret_key are
            // configured. Captcha requires TRUE to be returned in solution.
            $captcha['solution'] = TRUE;
            $captcha['captcha_validate'] = 'recaptcha_captcha_validation';
            $captcha['form']['captcha_response'] = [
              '#type' => 'hidden',
            ];
            // As the validate callback does not depend on sid or solution, this
            // captcha type can be displayed on cached pages.
            $captcha['cacheable'] = TRUE;
            $noscript = '';
            if ($config->get('widget.noscript')) {
              // Check if reCAPTCHA use globally is enabled.
              $recaptcha_src_fallback = 'https://www.google.com/recaptcha/api/fallback';
              if ($recaptcha_use_globally) {
                $recaptcha_src_fallback = 'https://www.recaptcha.net/recaptcha/api/fallback';
              }
              $recaptcha_widget_noscript = [
                '#theme' => 'recaptcha_widget_noscript',
                '#widget' => [
                  'sitekey' => $recaptcha_site_key,
                  'recaptcha_src_fallback' => $recaptcha_src_fallback,
                  'language' => $this->languageManager->getCurrentLanguage()->getId(),
                ],
              ];
              $noscript = $this->renderer->render($recaptcha_widget_noscript);
            }
            $attributes = [
              'class' => 'g-recaptcha',
              'data-sitekey' => $recaptcha_site_key,
              'data-theme' => $config->get('widget.theme'),
              'data-type' => $config->get('widget.type'),
              'data-size' => $config->get('widget.size'),
            ];
            // Filter out any empty elements from the attributes.
            $attributes = array_filter($attributes);
            $captcha['form']['recaptcha_widget'] = [
              '#markup' => '<div' . new Attribute($attributes) . '></div>',
              '#suffix' => $noscript,
              '#attached' => [
                'library' => [
                  'recaptcha/recaptcha',
                  'recaptcha/google.recaptcha_' . $this->languageManager->getCurrentLanguage()->getId(),
                ],
              ],
              '#cache' => [
                'tags' => [
                  'library_info',
                ],
                'contexts' => [
                  'languages',
                ],
              ],
            ];
          }
          else {
            // Fallback to Math captcha as reCAPTCHA is not configured.
            $captcha = captcha_captcha('generate', 'Math');
          }
          // If module configuration changes the form cache needs to be
          // refreshed.
          $this->renderer->addCacheableDependency($captcha['form'], $config);
        }
        return $captcha;
    }
  }

  /**
   * Implements hook_library_info_build().
   */
  #[Hook('library_info_build')]
  public function libraryInfoBuild() {
    $libraries = [];
    $languages = $this->languageManager->getLanguages();
    $config = $this->configFactory->get('recaptcha.settings');
    $use_globally = $config->get('use_globally');
    $recaptcha_src = 'https://www.google.com/recaptcha/api.js';
    if ($use_globally) {
      $recaptcha_src = 'https://www.recaptcha.net/recaptcha/api.js';
    }
    foreach ($languages as $lang => $language) {
      $url = Url::fromUri($recaptcha_src, [
        'query' => [
          'hl' => $lang,
          'render' => 'explicit',
          'onload' => 'drupalRecaptchaOnload',
        ],
        'absolute' => TRUE,
      ])->toString();
      $libraries['google.recaptcha_' . $lang] = [
        'version' => '1.x',
        'header' => TRUE,
        'js' => [
          $url => [
            'type' => 'external',
            'minified' => TRUE,
            'attributes' => [
              'async' => TRUE,
              'defer' => TRUE,
            ],
          ],
        ],
      ];
    }
    return $libraries;
  }

}
