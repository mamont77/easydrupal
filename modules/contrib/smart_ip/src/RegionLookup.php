<?php

declare(strict_types=1);

namespace Drupal\smart_ip;

use Drupal\Core\Extension\ModuleHandlerInterface;

/**
 * Looks up region names by FIPS region code.
 */
class RegionLookup {

  /**
   * Region names, keyed by country code and region code.
   *
   * @var array<string, array<string, string>>
   */
  protected array $regions = [];

  public function __construct(
    protected ModuleHandlerInterface $moduleHandler,
  ) {}

  /**
   * Gets a region name.
   *
   * @param string $countryCode
   *   ISO 3166 2-character country code.
   * @param string $regionCode
   *   Region code (FIPS).
   *
   * @return string
   *   The region name, or an empty string if it is unknown.
   */
  public function getRegion(string $countryCode, string $regionCode): string {
    if (!isset($this->regions[$countryCode][$regionCode])) {
      $this->moduleHandler->loadInclude('smart_ip', 'inc', 'includes/smart_ip.region_lookup');
      $this->regions[$countryCode][$regionCode] = smart_ip_get_region($countryCode, $regionCode);
    }
    return $this->regions[$countryCode][$regionCode];
  }

}
