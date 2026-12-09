<?php

declare(strict_types=1);

namespace Drupal\Tests\device_geolocation\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\smart_ip\SmartIpLocationInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the visitor's geolocation info theme hook.
 */
#[Group('device_geolocation')]
#[RunTestsInSeparateProcesses]
final class VisitorInfoTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['device_geolocation', 'smart_ip', 'system', 'user'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installConfig(['system']);
  }

  /**
   * Tests the location labels and values are prepared for display.
   */
  public function testVisitorInfo(): void {
    $build = [
      '#theme' => 'device_geolocation_visitor_info',
      '#location' => [
        'source' => SmartIpLocationInterface::W3C,
        'countryCode' => 'FR',
        'regionCode' => '11',
        'isEuCountry' => FALSE,
        'timestamp' => 86400,
      ],
    ];
    $output = (string) $this->container->get('renderer')->renderInIsolation($build);

    $this->assertStringContainsString('<dt>Source</dt>', $output);
    $this->assertStringContainsString('<dd>Geocoded W3C coordinates</dd>', $output);
    $this->assertStringContainsString('<dt>Country Code</dt>', $output);
    $this->assertStringContainsString('<dt>Is Eu Country</dt>', $output);
    $this->assertStringContainsString('<dd>No</dd>', $output);
    $this->assertStringContainsString('<dd>' . $this->container->get('date.formatter')->format(86400, 'long') . '</dd>', $output);
    $this->assertStringNotContainsString('Region Code', $output);
  }

}
