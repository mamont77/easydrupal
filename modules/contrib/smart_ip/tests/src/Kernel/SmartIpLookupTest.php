<?php

declare(strict_types=1);

namespace Drupal\Tests\smart_ip\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\smart_ip\RegionLookup;
use Drupal\smart_ip\SmartIp;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

// cspell:ignore canillo

/**
 * Tests the region and EU/GDPR country lookups.
 */
#[CoversClass(RegionLookup::class)]
#[CoversClass(SmartIp::class)]
#[Group('smart_ip')]
#[RunTestsInSeparateProcesses]
final class SmartIpLookupTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['smart_ip'];

  /**
   * Tests the region name lookup.
   */
  public function testRegionLookup(): void {
    $lookup = $this->container->get(RegionLookup::class);
    $this->assertSame('Canillo', $lookup->getRegion('AD', '02'));
    $this->assertSame('', $lookup->getRegion('ZZ', '99'));
  }

  /**
   * Tests the EU member and GDPR country checks.
   */
  public function testIsEuGdprCountry(): void {
    $this->assertTrue(SmartIp::isEuGdprCountry('FR'));
    $this->assertTrue(SmartIp::isEuGdprCountry('FR', FALSE));
    $this->assertFalse(SmartIp::isEuGdprCountry('MC'));
    $this->assertTrue(SmartIp::isEuGdprCountry('MC', FALSE));
    $this->assertFalse(SmartIp::isEuGdprCountry('US', FALSE));
  }

  /**
   * Tests the deprecated module functions keep their return values.
   */
  #[IgnoreDeprecations]
  public function testDeprecatedFunctions(): void {
    $this->expectUserDeprecationMessage('smart_ip_get_region_static() is deprecated in smart_ip:5.0.0 and is removed from smart_ip:6.0.0. Use \Drupal\smart_ip\RegionLookup::getRegion() instead. See https://www.drupal.org/project/smart_ip/issues/3603171');
    $this->expectUserDeprecationMessage('smart_ip_is_eu_gdpr_country() is deprecated in smart_ip:5.0.0 and is removed from smart_ip:6.0.0. Use \Drupal\smart_ip\SmartIp::isEuGdprCountry() instead. See https://www.drupal.org/project/smart_ip/issues/3603171');
    $this->expectUserDeprecationMessage('coordinates_dd_to_dms() is deprecated in smart_ip:5.0.0 and is removed from smart_ip:6.0.0. There is no replacement. See https://www.drupal.org/project/smart_ip/issues/3603171');

    $this->assertSame(['AD' => ['02' => 'Canillo']], smart_ip_get_region_static('AD', '02'));
    $this->assertSame('France', smart_ip_is_eu_gdpr_country('FR'));
    $this->assertNull(smart_ip_is_eu_gdpr_country('MC'));
    $this->assertSame('Monaco', smart_ip_is_eu_gdpr_country('MC', FALSE));
    $this->assertSame([12.0, 30.0, 0.0, TRUE], coordinates_dd_to_dms(-12.5));
  }

}
