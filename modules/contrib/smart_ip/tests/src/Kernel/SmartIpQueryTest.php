<?php

declare(strict_types=1);

namespace Drupal\Tests\smart_ip\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\smart_ip\GetLocationEvent;
use Drupal\smart_ip\SmartIp;
use Drupal\smart_ip\SmartIpEvents;
use Drupal\smart_ip\SmartIpLocationInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Request;

/**
 * Tests the SmartIp::query() lookup flow with a stubbed data source.
 */
#[CoversClass(SmartIp::class)]
#[Group('smart_ip')]
#[RunTestsInSeparateProcesses]
final class SmartIpQueryTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['smart_ip'];

  /**
   * IPs the stub data source was asked about.
   *
   * @var string[]
   */
  private array $lookups = [];

  /**
   * Registers a stub data source that answers with the given fields.
   */
  private function stubSource(array $fields): void {
    $this->container->get('event_dispatcher')->addListener(SmartIpEvents::QUERY_IP, function (GetLocationEvent $event) use ($fields): void {
      $this->lookups[] = $event->getLocation()->get('ipAddress');
      $event->getLocation()->setData($fields);
    });
  }

  /**
   * Tests query populates location.
   */
  public function testQueryPopulatesLocation(): void {
    $this->stubSource(['countryCode' => 'DE', 'country' => 'Germany', 'timeZone' => 'Europe/Berlin']);
    $result = SmartIp::query('1.2.3.4');
    $this->assertSame(SmartIpLocationInterface::SMART_IP, $result['source']);
    $this->assertSame('1.2.3.4', $result['ipAddress']);
    $this->assertSame(4, $result['ipVersion']);
    $this->assertSame('DE', $result['countryCode']);
    $this->assertSame(\Drupal::time()->getRequestTime(), $result['timestamp']);
    $this->assertTrue($result['isEuCountry']);
    $this->assertTrue($result['isGdprCountry']);
  }

  /**
   * Tests query uses client ip when empty.
   */
  public function testQueryUsesClientIpWhenEmpty(): void {
    $this->stubSource(['countryCode' => 'US']);
    $request = Request::create('/', 'GET', [], [], [], ['REMOTE_ADDR' => '9.9.9.9']);
    $request->setSession($this->container->get('session'));
    $this->container->get('request_stack')->push($request);
    $result = SmartIp::query();
    $this->assertSame('9.9.9.9', $result['ipAddress']);
    $this->assertFalse($result['isEuCountry']);
  }

  /**
   * Tests query is statically cached per ip.
   */
  public function testQueryIsStaticallyCachedPerIp(): void {
    $this->stubSource(['countryCode' => 'US']);
    SmartIp::query('1.2.3.4');
    SmartIp::query('1.2.3.4');
    SmartIp::query('5.6.7.8');
    $this->assertSame(['1.2.3.4', '5.6.7.8'], $this->lookups);
  }

  /**
   * Tests excluded ips skip lookup.
   */
  public function testExcludedIpsSkipLookup(): void {
    $this->config('smart_ip.settings')->set('excluded_ips', "10.0.0.1\n192.168.1.1")->save();
    $this->stubSource(['countryCode' => 'US']);
    $this->assertSame([], SmartIp::query('10.0.0.1'));
    $this->assertSame([], SmartIp::query('192.168.1.1'));
    $this->assertSame([], $this->lookups);
    $this->assertNotSame([], SmartIp::query('10.0.0.11'));
    $this->assertSame(['10.0.0.11'], $this->lookups);
  }

  /**
   * Tests excluded ip dot is literal.
   */
  public function testExcludedIpDotIsLiteral(): void {
    $this->config('smart_ip.settings')->set('excluded_ips', '10.0.0.1')->save();
    $this->stubSource(['countryCode' => 'US']);
    $this->assertNotSame([], SmartIp::query('10x0x0x1'));
  }

  /**
   * Tests data acquired listeners can alter result.
   */
  public function testDataAcquiredListenersCanAlterResult(): void {
    $this->stubSource(['countryCode' => 'US']);
    $this->container->get('event_dispatcher')->addListener(SmartIpEvents::DATA_ACQUIRED, function (GetLocationEvent $event): void {
      $event->getLocation()->set('city', 'Altered');
    });
    $this->assertSame('Altered', SmartIp::query('1.2.3.4')['city']);
  }

  /**
   * Tests get location event exposes configured source.
   */
  public function testGetLocationEventExposesConfiguredSource(): void {
    $this->config('smart_ip.settings')->set('data_source', 'stub_source')->save();
    $event = $this->container->get('smart_ip.get_location_event');
    $this->assertSame('stub_source', $event->getDataSource());
  }

  /**
   * Tests zero coordinates mean no match.
   */
  public function testZeroCoordinatesMeanNoMatch(): void {
    // A source reporting (0, 0) must not make query() throw.
    $this->stubSource(['countryCode' => 'US', 'latitude' => 0, 'longitude' => 0]);
    $result = SmartIp::query('1.2.3.4');
    $this->assertNull($result['latitude'] ?? NULL);
    $this->assertNull($result['longitude'] ?? NULL);
  }

  /**
   * Tests ip address version.
   */
  #[DataProvider('ipVersionProvider')]
  public function testIpAddressVersion(?string $ip, ?int $expected): void {
    $this->assertSame($expected, SmartIp::ipAddressVersion($ip));
  }

  /**
   * Data provider for testIpAddressVersion().
   */
  public static function ipVersionProvider(): array {
    return [
      'v4' => ['1.2.3.4', 4],
      'v6' => ['2001:db8::1', 6],
      'garbage' => ['not-an-ip', NULL],
      'null' => [NULL, NULL],
    ];
  }

  /**
   * Tests update fields eu and timezone.
   */
  public function testUpdateFieldsEuAndTimezone(): void {
    // cspell:ignore xfcrich
    $fields = ['countryCode' => 'FR', 'timeZone' => 'Europe/Paris', 'city' => "Z\xfcrich"];
    SmartIp::updateFields($fields);
    $this->assertTrue($fields['isEuCountry']);
    $this->assertTrue($fields['isGdprCountry']);
    $this->assertSame('Z' . "\u{fc}" . 'rich', $fields['city']);

    $this->config('smart_ip.settings')->set('timezone_format', 'offset')->save();
    $fields = ['countryCode' => 'GL', 'timeZone' => 'Asia/Kolkata'];
    SmartIp::updateFields($fields);
    $this->assertSame('+05:30', $fields['timeZone']);
    $this->assertFalse($fields['isEuCountry']);
    $this->assertTrue($fields['isGdprCountry']);
  }

}
