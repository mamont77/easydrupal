<?php

namespace Drupal\device_geolocation\Hook;

use Drupal\device_geolocation\DeviceGeolocation;
use Drupal\device_geolocation\EventSubscriber\SmartIpEventSubscriber;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslationInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\smart_ip\SmartIp;
use Drupal\smart_ip\SmartIpLocationInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Symfony\Component\DependencyInjection\Attribute\AutowireServiceClosure;

/**
 * Hook implementations for device_geolocation.
 */
class DeviceGeolocationHooks {

  use StringTranslationTrait;

  public function __construct(
    protected readonly ConfigFactoryInterface $configFactory,
    protected readonly DateFormatterInterface $dateFormatter,
    // SmartIpLocation looks up the visitor's location when constructed, so
    // only build it for the hooks that need it.
    #[AutowireServiceClosure('smart_ip.smart_ip_location')]
    protected readonly \Closure $locationFactory,
    TranslationInterface $stringTranslation,
  ) {
    $this->stringTranslation = $stringTranslation;
  }

  /**
   * Implements hook_entity_insert().
   */
  #[Hook('entity_insert')]
  public function entityInsert(EntityInterface $entity): void {
    // Reset the timer for frequency of user's geolocation checking.
    SmartIp::setSession('device_geolocation_last_attempt', NULL);
  }

  /**
   * Implements hook_user_login().
   */
  #[Hook('user_login')]
  public function userLogin(AccountInterface $account): void {
    // Reset the timer for frequency of user's geolocation checking.
    SmartIp::setSession('device_geolocation_last_attempt', NULL);
  }

  /**
   * Implements hook_theme().
   */
  #[Hook('theme')]
  public function theme(): array {
    return [
      'device_geolocation_visitor_info' => [
        'variables' => [
          'location' => [],
        ],
        'initial preprocess' => static::class . ':preprocessVisitorInfo',
      ],
    ];
  }

  /**
   * Prepares variables for visitor's geolocation block templates.
   *
   * Default template: device-geolocation-visitor-info.html.twig.
   *
   * @param array $variables
   *   An associative array containing the visitor's location.
   */
  public function preprocessVisitorInfo(array &$variables): void {
    $blockData = [];
    foreach ($variables['location'] as $label => $value) {
      if (($label == 'isEuCountry' && !$value) || ($label == 'isGdprCountry' && !$value) || (!empty($value) && $label != 'regionCode' && $label != 'originalData' && $label != 'ipVersion')) {
        if ($label == 'source') {
          $value = match ($value) {
            SmartIpLocationInterface::GEOCODED_SMART_IP => $this->t('Google Map Geocoded Smart IP coordinates'),
            SmartIpLocationInterface::W3C => $this->t('Geocoded W3C coordinates'),
            default => $this->t('Smart IP geolocation'),
          };
        }
        elseif ($label == 'isEuCountry' || $label == 'isGdprCountry') {
          $value = $value ? $this->t('Yes') : $this->t('No');
        }
        elseif ($label == 'timestamp') {
          $value = $this->dateFormatter->format($value, 'long');
        }
        $label = preg_replace('/(?<=\\w)(?=[A-Z])/', " $1", $label);
        $label = str_replace('_', ' ', $label);
        $label = ucwords(mb_strtolower($label));
        $blockData[$label] = $value;
      }
    }
    $variables['location'] = $blockData;
  }

  /**
   * Implements hook_page_attachments().
   *
   * @throws \Exception
   */
  #[Hook('page_attachments')]
  public function pageAttachments(array &$page): void {
    if (!SmartIp::checkAllowedPage()) {
      // This page is not on the list to access user's geolocation.
      return;
    }
    $config = $this->configFactory->get(SmartIpEventSubscriber::configName());
    $useAjaxCheck = $config->get('use_ajax_check');
    if ($useAjaxCheck || DeviceGeolocation::isNeedUpdate()) {
      /** @var \Drupal\smart_ip\SmartIpLocation $location */
      $location = ($this->locationFactory)();
      // Send current user's geolocation to javascript.
      $page['#attached']['drupalSettings']['device_geolocation'] = $location->getData(FALSE);
      $debugMode = SmartIp::isUserDebugMode();
      // $debugMode = FALSE;
      $page['#attached']['drupalSettings']['device_geolocation']['debugMode'] = $debugMode;
      if ($useAjaxCheck) {
        // Add javascript app that checks if device geolocation needs refresh
        // via ajax call.
        $page['#attached']['library'][] = 'device_geolocation/drupal.device_geolocation.check';
        $page['#attached']['drupalSettings']['device_geolocation']['askGeolocate'] = FALSE;
      }
      else {
        $page['#attached']['drupalSettings']['device_geolocation']['askGeolocate'] = TRUE;
      }
      $param = '';
      $apiKey = $config->get('google_map_api_key');
      $languageRegion = $config->get('google_map_region');
      $languageVal = $config->get('google_map_language');
      if ($apiKey) {
        $param .= "key={$apiKey}";
      }
      if ($languageVal) {
        $param .= "&language={$languageVal}";
      }
      if ($languageRegion) {
        $param .= "&region={$languageRegion}";
      }
      $page['#attached']['html_head'][] = [
        [
          '#type' => 'html_tag',
          '#tag' => 'script',
          '#attributes' => [
            'src' => "//maps.googleapis.com/maps/api/js?{$param}",
            'async' => TRUE,
            'defer' => TRUE,
          ],
        ],
        'device_geolocation_google_map_lib',
      ];
      $page['#attached']['library'][] = 'device_geolocation/drupal.device_geolocation.core';
    }
  }

}
