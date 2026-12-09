<?php

namespace Drupal\smart_ip\Hook;

use Drupal\smart_ip\DatabaseFileEvent;
use Drupal\smart_ip\SmartIpLocationInterface;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Component\Serialization\Json;
use Drupal\smart_ip\SmartIpEvents;
use Drupal\smart_ip\SmartIp;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslationInterface;
use Drupal\user\UserDataInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireServiceClosure;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Hook implementations for smart_ip.
 */
class SmartIpHooks {
  use StringTranslationTrait;

  public function __construct(
    protected readonly TimeInterface $time,
    protected readonly ConfigFactoryInterface $configFactory,
    protected readonly EventDispatcherInterface $eventDispatcher,
    #[Autowire(service: 'smart_ip.database_file_event')]
    protected readonly DatabaseFileEvent $databaseFileEvent,
    // SmartIpLocation looks up the visitor's location when constructed, so
    // only build it for the hooks that need it.
    #[AutowireServiceClosure('smart_ip.smart_ip_location')]
    protected readonly \Closure $locationFactory,
    TranslationInterface $stringTranslation,
    // Absent when the user module isn't installed, e.g. in kernel tests; only
    // needed for user entity inserts.
    protected readonly ?UserDataInterface $userData = NULL,
  ) {
    $this->stringTranslation = $stringTranslation;
  }

  /**
   * Implements hook_help().
   */
  #[Hook('help')]
  public function help($route_name, RouteMatchInterface $route_match): string {
    switch ($route_name) {
      case 'help.page.smart_ip':
        return '<p>' . $this->t("Smart IP identify visitor's geographical location (longitude/latitude),\n        country, region, city and postal code based on the IP address of the user.\n        These information will be stored at session variable (&#36;_SESSION) with\n        array key 'smart_ip' and Drupal user data service using the parameters\n        'smart_ip' as module and 'geoip_location' as name of the user but\n        optionally it can be disabled (by role) at Smart IP admin page. Other\n        modules can use the function\n        \\Drupal\\smart_ip\\SmartIp::query(&#36;ipAddress) that returns an array\n        containing the visitor's ISO 3166 2-character country code, longitude,\n        latitude, region, city and postal code. It provides a feature for you to\n        perform your own IP lookup and admin spoofing of an arbitrary IP for\n        testing purposes.") . '</p>';

      case 'smart_ip.settings':
        $output = '<p>' . $this->t('Configure the Smart IP settings') . '</p>';
        return $output;
    }
    return '';
  }

  /**
   * Implements hook_entity_insert().
   *
   * Save new user's geolocation upon registration.
   */
  #[Hook('entity_insert')]
  public function entityInsert(EntityInterface $entity): void {
    if ($entity->getEntityTypeId() == 'user') {
      $is_new = $entity->getCreatedTime() == $this->time->getRequestTime();
      if ($is_new) {
        $save_user_location = $this->configFactory->get('smart_ip.settings')->get('save_user_location_creation');
        if ($save_user_location) {
          $data['location'] = SmartIp::query();
          // Determine if saving location details of visitor from EU countries
          // are permitted.
          $euVisitorsDontSave = $this->configFactory->get('smart_ip.settings')->get('eu_visitor_dont_save') && ($data['location']['isGdprCountry'] ?? FALSE);
          if (!$euVisitorsDontSave) {
            $this->userData->set('smart_ip', $entity->id(), 'geoip_location_original', $data);
          }
        }
      }
    }
  }

  /**
   * Implements hook_cron().
   */
  #[Hook('cron')]
  public function cron(): void {
    // Allow Smart IP source module to act on cron run.
    $this->eventDispatcher->dispatch($this->databaseFileEvent, SmartIpEvents::CRON_RUN);
  }

  /**
   * Implements hook_page_attachments().
   */
  #[Hook('page_attachments')]
  public function pageAttachments(array &$page): void {
    if (!SmartIp::checkAllowedPage()) {
      // This page is not on the list to access user's geolocation.
      return;
    }
    /** @var \Drupal\smart_ip\SmartIpLocation $location */
    $location = ($this->locationFactory)();
    $data['location'] = $location->getData(FALSE);
    $value = Json::encode($data);
    // Make user geolocation available to javascript via
    // "drupalSettings.smartIp".
    $page['#attached']['drupalSettings']['smartIp'] = $value;
    $page['#attached']['drupalSettings']['smartIpSrc'] = [
      'smartIp' => SmartIpLocationInterface::SMART_IP,
      'geocodedSmartIp' => SmartIpLocationInterface::GEOCODED_SMART_IP,
      'w3c' => SmartIpLocationInterface::W3C,
    ];
  }

}
