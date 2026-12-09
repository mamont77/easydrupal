<?php

namespace Drupal\smart_ip;

use Drupal\user\Entity\User;
use Drupal\Component\Utility\Tags;

/**
 * Smart IP static basic methods wrapper.
 *
 * @package Drupal\smart_ip
 */
class SmartIp {

  /**
   * EU member countries, keyed by ISO 3166 2-character country code.
   *
   * @see https://gist.github.com/henrik/1688572
   */
  public const EU_MEMBER_COUNTRIES = [
    'AT' => 'Austria',
    'BE' => 'Belgium',
    'BG' => 'Bulgaria',
    'HR' => 'Croatia',
    'CY' => 'Cyprus',
    'CZ' => 'Czech Republic',
    'DK' => 'Denmark',
    'EE' => 'Estonia',
    'FI' => 'Finland',
    'FR' => 'France',
    'DE' => 'Germany',
    'GR' => 'Greece',
    'HU' => 'Hungary',
    'IE' => 'Ireland, Republic of (EIRE)',
    'IT' => 'Italy',
    'LV' => 'Latvia',
    'LT' => 'Lithuania',
    'LU' => 'Luxembourg',
    'MT' => 'Malta',
    'NL' => 'Netherlands',
    'PL' => 'Poland',
    'PT' => 'Portugal',
    'RO' => 'Romania',
    'SK' => 'Slovakia',
    'SI' => 'Slovenia',
    'ES' => 'Spain',
    'SE' => 'Sweden',
  ];

  /**
   * Countries outside the EU that follow GDPR, keyed by country code.
   */
  public const ADDITIONAL_GDPR_COUNTRIES = [
    'GF' => 'French Guiana',
    'GP' => 'Guadeloupe',
    'MQ' => 'Martinique',
    'ME' => 'Montenegro',
    'YT' => 'Mayotte',
    'RE' => 'Réunion',
    'MF' => 'Saint Martin',
    'GI' => 'Gibraltar',
    'AX' => 'Åland Islands',
    'PM' => 'Saint Pierre and Miquelon',
    'GL' => 'Greenland',
    'BL' => 'Saint Barthélemy',
    'SX' => 'Sint Maarten',
    'AW' => 'Aruba',
    'CW' => 'Curacao',
    'WF' => 'Wallis and Futuna',
    'PF' => 'French Polynesia',
    'NC' => 'New Caledonia',
    'TF' => 'French Southern Territories',
    'AI' => 'Anguilla',
    'BM' => 'Bermuda',
    'IO' => 'British Indian Ocean Territory',
    'VG' => 'Virgin Islands, British',
    'KY' => 'Cayman Islands',
    'FK' => 'Falkland Islands (Malvinas)',
    'MS' => 'Montserrat',
    'PN' => 'Pitcairn',
    'SH' => 'Saint Helena',
    'GS' => 'South Georgia and the South Sandwich Islands',
    'TC' => 'Turks and Caicos Islands',
    'AD' => 'Andorra',
    'LI' => 'Liechtenstein',
    'MC' => 'Monaco',
    'SM' => 'San Marino',
    'VA' => 'Vatican City',
    'JE' => 'Jersey',
    'GG' => 'Guernsey',
  ];

  /**
   * Get the geolocation from the IP address.
   *
   * @param string|null $ip
   *   IP address to query for geolocation. It will use current user's IP
   *   address if empty.
   *
   * @return array
   *   Geolocation details of queried IP address.
   *
   * @throws \Exception
   */
  public static function query(?string $ip = NULL): array {
    $ip = trim((string) $ip);
    if (empty($ip)) {
      $ip = (string) \Drupal::request()->getClientIp();
    }
    // Skip querying if IP address is in exclude list.
    $excludedIps = \Drupal::configFactory()->get('smart_ip.settings')->get('excluded_ips');
    if (!empty($excludedIps)) {
      $patternsQuoted = preg_quote($excludedIps, '/');
      $patterns = '/^(' . preg_replace('/(\\r\\n?|\\n)/', '|', $patternsQuoted) . ')$/';
      if ((bool) preg_match($patterns, $ip)) {
        return [];
      }
    }
    // Use a static cache if this function is called more often
    // for the same ip on the same page.
    $cache = \Drupal::service('smart_ip.memory_cache');
    $cid = 'smart_ip:query:' . $ip;
    if ($cached = $cache->get($cid)) {
      return $cached->data;
    }
    /** @var \Drupal\smart_ip\GetLocationEvent $event */
    $event    = \Drupal::service('smart_ip.get_location_event');
    $location = $event->getLocation();
    $location->set('source', SmartIpLocationInterface::SMART_IP)
      ->set('ipAddress', $ip)
      ->set('ipVersion', self::ipAddressVersion($ip))
      ->set('timestamp', \Drupal::time()->getRequestTime());
    // Allow Smart IP source module populate the variable.
    \Drupal::service('event_dispatcher')->dispatch($event, SmartIpEvents::QUERY_IP);
    $result = $location->getData(FALSE);
    self::updateFields($result);
    $location->setData($result);
    // Allow other modules to modify the result via Symfony Event Dispatcher.
    \Drupal::service('event_dispatcher')->dispatch($event, SmartIpEvents::DATA_ACQUIRED);
    $result = $location->getData(FALSE);
    $cache->set($cid, $result);
    return $result;
  }

  /**
   * Checks if a country is an EU member or, optionally, follows GDPR.
   *
   * @param string $countryCode
   *   ISO 3166 2-character country code.
   * @param bool $euMemberOnly
   *   FALSE to also match countries outside the EU that follow GDPR.
   */
  public static function isEuGdprCountry(string $countryCode, bool $euMemberOnly = TRUE): bool {
    return isset(self::EU_MEMBER_COUNTRIES[$countryCode]) || (!$euMemberOnly && isset(self::ADDITIONAL_GDPR_COUNTRIES[$countryCode]));
  }

  /**
   * Update the values of location fields.
   *
   * @param array $fields
   *   Location fields.
   *
   * @throws \Exception
   */
  public static function updateFields(&$fields) {
    $coordinatesExist = isset($fields['latitude']) && isset($fields['longitude']);
    if ($coordinatesExist) {
      // If coordinates are (0, 0) there was no match.
      if ($fields['latitude'] === 0 && $fields['longitude'] === 0) {
        $fields['latitude']  = NULL;
        $fields['longitude'] = NULL;
      }
    }
    // Determine if EU member country.
    if (isset($fields['countryCode']) && (!isset($fields['isEuCountry']) || (isset($fields['isEuCountry']) && empty($fields['isEuCountry'])))) {
      $fields['isEuCountry'] = self::isEuGdprCountry($fields['countryCode']);
      if ($fields['isEuCountry']) {
        $fields['isGdprCountry'] = TRUE;
      }
    }
    // Determine if GDPR country.
    if (isset($fields['countryCode']) && (!isset($fields['isGdprCountry']) || (isset($fields['isGdprCountry']) && empty($fields['isGdprCountry'])))) {
      $fields['isGdprCountry'] = self::isEuGdprCountry($fields['countryCode'], FALSE);
    }
    // Update the format of time zone field according to user's preference.
    $config            = \Drupal::config('smart_ip.settings');
    $tzFormat          = $config->get('timezone_format');
    $geotimezoneExists = function_exists('geotimezone_query');
    if ($geotimezoneExists && empty($fields['timeZone']) && ($coordinatesExist || isset($fields['countryCode']))) {
      // Time zone is empty, get value from Geo Time Zone.
      $timeZone = geotimezone_query($fields, $tzFormat);
      if (is_array($timeZone)) {
        $fields['timeZone'] = !empty($timeZone) ? Tags::implode($timeZone) : '';
      }
      else {
        $fields['timeZone'] = $timeZone;
      }
    }
    elseif (!empty($fields['timeZone'])) {
      $a = strpos($fields['timeZone'], '+') === 0;
      $b = strpos($fields['timeZone'], '-') === 0;
      if ($geotimezoneExists && $tzFormat == 'identifier' && (strpos($fields['timeZone'], '+') === 0 || strpos($fields['timeZone'], '-') === 0) && ($coordinatesExist || isset($fields['countryCode']))) {
        // Convert to time zone identifier.
        $timeZone = geotimezone_query($fields, $tzFormat);
        if (is_array($timeZone)) {
          $fields['timeZone'] = !empty($timeZone) ? Tags::implode($timeZone) : '';
        }
        else {
          $fields['timeZone'] = $timeZone;
        }
      }
      elseif ($tzFormat == 'offset' && strpos($fields['timeZone'], '+') === FALSE) {
        // Convert to time zone offset.
        $time = new \DateTime('now', new \DateTimeZone($fields['timeZone']));
        $fields['timeZone'] = $time->format('P');
      }
    }
    // Make sure external data in UTF-8.
    if (!empty($fields)) {
      foreach ($fields as &$item) {
        if (is_string($item) && !mb_detect_encoding($item, 'UTF-8', TRUE)) {
          $item = mb_convert_encoding($item, 'UTF-8', 'ISO-8859-1');
        }
      }
    }
  }

  /**
   * Write session variable.
   *
   * @param string $key
   *   The session variable to write. Pass 'smart_ip' to write the smart_ip
   *   data.
   * @param mixed $value
   *   The value of session variable.
   */
  public static function setSession(string $key, mixed $value): void {
    if (function_exists('session_cache_set')) {
      session_cache_set($key, $value);
    }
    else {
      /** @var \Symfony\Component\HttpFoundation\Session\Session $session */
      $session = \Drupal::service('session');
      $session->set($key, $value);
    }
  }

  /**
   * Read session variable.
   *
   * @param string $key
   *   The session variable to read. Pass 'smart_ip' to read the smart_ip data.
   * @param mixed|null $default
   *   Default value if the session variable is not set.
   *
   * @return mixed
   *   Session value.
   */
  public static function getSession(string $key, mixed $default = NULL): mixed {
    if (function_exists('session_cache_get')) {
      $smartIpSession = session_cache_get($key);
    }
    else {
      /** @var \Symfony\Component\HttpFoundation\Session\Session $session */
      $session = \Drupal::service('session');
      // Make sure session is started before calling any functions.
      if ($session->isStarted()) {
        $smartIpSession = $session->get($key);
      }
      else {
        $smartIpSession = $default;
      }
    }
    if ($smartIpSession === NULL) {
      $smartIpSession = $default;
    }
    return $smartIpSession;
  }

  /**
   * Check if the current user is in debug mode.
   *
   * @param int|null $uid
   *   User ID.
   *
   * @return bool
   *   TRUE if the current user is in debug mode and FALSE if not.
   */
  public static function isUserDebugMode(?int $uid = NULL): bool {
    $inDebugMode = FALSE;
    $config      = \Drupal::config('smart_ip.settings');
    $user        = $uid ? User::load($uid) : \Drupal::currentUser();
    $userRoles   = $user->getRoles();
    $rolesDebug  = $config->get('roles_in_debug_mode');
    foreach ($userRoles as $userRole) {
      if (isset($rolesDebug[$userRole]) && $rolesDebug[$userRole]) {
        $inDebugMode = TRUE;
        break;
      }
    }
    return $inDebugMode;
  }

  /**
   * Update user's location if the IP address in session has changed.
   *
   * Only update if the IP address stored in session is not the same as the IP
   * address detected by the server or debug mode IP.
   *
   * @throws \Exception
   */
  public static function updateUserLocation(): void {
    // Check if the user permitted to share location.
    $shareLocation = self::getSession('smart_ip_user_share_location_permitted', TRUE);
    if ($shareLocation) {
      $config         = \Drupal::config('smart_ip.settings');
      $inDebugMode    = FALSE;
      $dontGeolocate  = TRUE;
      $debugModeIp    = '';
      $user           = \Drupal::currentUser();
      $userRoles      = $user->getRoles();
      $rolesDebug     = $config->get('roles_in_debug_mode');
      $rolesDebugIp   = $config->get('roles_in_debug_mode_ip');
      $rolesGeolocate = $config->get('roles_to_geolocate');
      foreach ($userRoles as $userRole) {
        if (isset($rolesGeolocate[$userRole]) && $rolesGeolocate[$userRole]) {
          // This user role is in the list of "Roles to Geolocate".
          $dontGeolocate = FALSE;
        }
        if ($userRole != 'authenticated' && isset($rolesDebug[$userRole]) && $rolesDebug[$userRole]) {
          // Prioritize other roles than 'authenticated'.
          $inDebugMode = TRUE;
          $debugModeIp = $rolesDebugIp[$userRole];
          break;
        }
      }
      if (!$dontGeolocate) {
        if ($inDebugMode) {
          // Use debug information instead of real information.
          $ip = $debugModeIp;
        }
        elseif ($user->isAuthenticated() && isset($rolesDebug['authenticated']) && $rolesDebug['authenticated']) {
          // The 'authenticated' role should be the last to check if it is in
          // debug mode then use debug information instead of real information.
          $ip = $rolesDebugIp['authenticated'];
        }
        else {
          $ip = \Drupal::request()->getClientIp();
        }
        $smartIpSession = self::getSession('smart_ip');
        if (!isset($smartIpSession['location']['ipAddress']) || $smartIpSession['location']['ipAddress'] != $ip) {
          /** @var \Drupal\smart_ip\SmartIpLocation $location */
          $location = \Drupal::service('smart_ip.smart_ip_location');
          $location->delete();
          $result = self::query($ip);
          self::userLocationFallback($result);
          $location->setData($result);
          $location->save();
        }
      }
    }
  }

  /**
   * Use server-provided geolocation as fallback if the location is empty.
   *
   * Uses server's mod_geoip, X-GeoIP and Cloudflare IP Geolocation.
   *
   * @param array $location
   *   Location details.
   */
  private static function userLocationFallback(array &$location): void {
    if (!isset($location['country']) && !isset($location['countryCode']) &&
      !isset($location['region']) && !isset($location['regionCode']) &&
      !isset($location['city']) && !isset($location['zip']) &&
      !isset($location['latitude']) && !isset($location['longitude'])) {
      if (function_exists('apache_note')) {
        if ($country = apache_note('GEOIP_COUNTRY_NAME')) {
          $location['country'] = $country;
        }
        if ($country_code = apache_note('GEOIP_COUNTRY_CODE')) {
          $location['countryCode'] = $country_code;
        }
        if ($region = apache_note('GEOIP_REGION_NAME')) {
          $location['region'] = $region;
        }
        if ($region_code = apache_note('GEOIP_REGION')) {
          $location['regionCode'] = $region_code;
        }
        if ($city = apache_note('GEOIP_CITY')) {
          $location['city'] = $city;
        }
        if ($zip = apache_note('GEOIP_POSTAL_CODE')) {
          $location['zip'] = $zip;
        }
        if ($latitude = apache_note('GEOIP_LATITUDE')) {
          $location['latitude'] = $latitude;
        }
        if ($longitude = apache_note('GEOIP_LONGITUDE')) {
          $location['longitude'] = $longitude;
        }
      }
      elseif (isset($_SERVER['HTTP_X_AKAMAI_EDGESCAPE'])) {
        parse_str(str_replace(',', '&', $_SERVER['HTTP_X_AKAMAI_EDGESCAPE']), $esHeader);
        if (isset($esHeader['country_code'])) {
          \Drupal::moduleHandler()->loadInclude('smart_ip', 'inc', 'includes/smart_ip.country_list');
          $countries               = country_get_predefined_list();
          $location['countryCode'] = $esHeader['country_code'];
          $location['country']     = $countries[$esHeader['country_code']];
        }
        if (isset($esHeader['region'])) {
          $location['region'] = $esHeader['region'];
        }
        if (isset($esHeader['region_code'])) {
          $location['regionCode'] = $esHeader['region_code'];
          $region = '';
          if (isset($esHeader['region_code']) && isset($esHeader['country_code'])) {
            $region = \Drupal::service(RegionLookup::class)->getRegion($esHeader['country_code'], $esHeader['region_code']);
          }
          $result['region'] = $region;
        }
        if (isset($esHeader['city'])) {
          $location['city'] = $esHeader['city'];
        }
        if (isset($esHeader['zip'])) {
          $location['zip'] = $esHeader['zip'];
        }
        if (isset($esHeader['lat'])) {
          $location['latitude'] = $esHeader['lat'];
        }
        if (isset($esHeader['long'])) {
          $location['longitude'] = $esHeader['long'];
        }
      }
      else {
        if (isset($_SERVER['GEOIP_COUNTRY_NAME'])) {
          $location['country'] = $_SERVER['GEOIP_COUNTRY_NAME'];
        }
        elseif (isset($_SERVER['HTTP_X_GEOIP_COUNTRY'])) {
          \Drupal::moduleHandler()->loadInclude('smart_ip', 'inc', 'includes/smart_ip.country_list');
          $countries = country_get_predefined_list();
          $location['country'] = $countries[$_SERVER['HTTP_X_GEOIP_COUNTRY']];
        }
        elseif (isset($_SERVER['HTTP_CF_IPCOUNTRY'])) {
          \Drupal::moduleHandler()->loadInclude('smart_ip', 'inc', 'includes/smart_ip.country_list');
          $countries = country_get_predefined_list();
          $location['country'] = $countries[$_SERVER['HTTP_CF_IPCOUNTRY']];
        }
        if (isset($_SERVER['GEOIP_COUNTRY_CODE'])) {
          $location['country'] = $_SERVER['GEOIP_COUNTRY_CODE'];
        }
        elseif (isset($_SERVER['HTTP_X_GEOIP_COUNTRY'])) {
          $location['countryCode'] = $_SERVER['HTTP_X_GEOIP_COUNTRY'];
        }
        elseif (isset($_SERVER['HTTP_CF_IPCOUNTRY'])) {
          $location['countryCode'] = $_SERVER['HTTP_CF_IPCOUNTRY'];
        }
        if (isset($_SERVER['GEOIP_REGION_NAME'])) {
          $location['region'] = $_SERVER['GEOIP_REGION_NAME'];
        }
        if (isset($_SERVER['GEOIP_REGION'])) {
          $location['regionCode'] = $_SERVER['GEOIP_REGION'];
        }
        if (isset($_SERVER['GEOIP_CITY'])) {
          $location['city'] = $_SERVER['GEOIP_CITY'];
        }
        if (isset($_SERVER['GEOIP_POSTAL_CODE'])) {
          $location['zip'] = $_SERVER['GEOIP_POSTAL_CODE'];
        }
        if (isset($_SERVER['GEOIP_LATITUDE'])) {
          $location['latitude'] = $_SERVER['GEOIP_LATITUDE'];
        }
        if (isset($_SERVER['GEOIP_LONGITUDE'])) {
          $location['longitude'] = $_SERVER['GEOIP_LONGITUDE'];
        }
      }
    }
  }

  /**
   * Check the page URL in allowed geolocate list.
   *
   * @return bool
   *   TRUE if the current page is allowed to geolocate, FALSE otherwise.
   */
  public static function checkAllowedPage(): bool {
    $pages = \Drupal::config('smart_ip.settings')->get('allowed_pages');
    if (empty($pages)) {
      // No pages specified then all pages are allowed.
      return TRUE;
    }
    else {
      $request = \Drupal::request();
      if ($request->query->has('geolocate_uri')) {
        // Handle "geolocate_uri" from ajax request.
        $url = $request->query->get('geolocate_uri');
      }
      else {
        $url = \Drupal::service('path.current')->getPath();
      }
      /** @var \Drupal\path_alias\AliasManagerInterface $aliasManager */
      $aliasManager = \Drupal::service('path_alias.manager');
      $pathAlias = $aliasManager->getAliasByPath($url);
      // Convert the Drupal path to lowercase.
      $path = mb_strtolower($pathAlias);
      /** @var \Drupal\Core\Path\PathMatcherInterface $pathMatcher */
      $pathMatcher = \Drupal::service('path.matcher');
      // Compare the lowercase internal and lowercase path alias (if any).
      $pageMatch = $pathMatcher->matchPath($path, $pages);
      if ($path != $url) {
        $pageMatch = $pageMatch || $pathMatcher->matchPath($url, $pages);
      }
      elseif ($path == $url) {
        $url = $aliasManager->getPathByAlias($url);
        $pageMatch = $pageMatch || $pathMatcher->matchPath($url, $pages);
      }
      return $pageMatch;
    }
  }

  /**
   * Determine IP address version.
   *
   * @param string|null $ipAddress
   *   IP address to check for version.
   *
   * @return int|null
   *   The IP address version: 4 or 6, or NULL if invalid.
   */
  public static function ipAddressVersion(?string $ipAddress = NULL): ?int {
    if (filter_var($ipAddress, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
      return 4;
    }
    elseif (filter_var($ipAddress, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
      return 6;
    }
    return NULL;
  }

}
