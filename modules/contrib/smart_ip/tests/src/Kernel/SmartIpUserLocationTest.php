<?php

declare(strict_types=1);

namespace Drupal\Tests\smart_ip\Kernel;

use Drupal\Core\Session\UserSession;
use Drupal\KernelTests\KernelTestBase;
use Drupal\smart_ip\GetLocationEvent;
use Drupal\smart_ip\SmartIp;
use Drupal\smart_ip\SmartIpEvents;
use Drupal\smart_ip\SmartIpLocation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

/**
 * Tests per-user location lookup, debug IPs and storage.
 */
#[CoversClass(SmartIp::class)]
#[CoversClass(SmartIpLocation::class)]
#[Group('smart_ip')]
#[RunTestsInSeparateProcesses]
final class SmartIpUserLocationTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['smart_ip', 'user', 'system'];

  /**
   * IPs the stub data source was asked about.
   *
   * @var string[]
   */
  private array $lookups = [];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installConfig(['smart_ip']);
    $this->installSchema('user', ['users_data']);
    // getSession() ignores a session that was never started.
    $session = new Session(new MockArraySessionStorage());
    $session->start();
    $this->container->set('session', $session);
    // The stub maps the queried IP to a country so tests can tell them apart.
    $this->container->get('event_dispatcher')->addListener(SmartIpEvents::QUERY_IP, function (GetLocationEvent $event): void {
      $ip = $event->getLocation()->get('ipAddress');
      $this->lookups[] = $ip;
      $event->getLocation()->setData(['countryCode' => $ip === '8.8.8.8' ? 'US' : 'DE', 'city' => 'City ' . $ip]);
    });
    $request = Request::create('/', 'GET', [], [], [], ['REMOTE_ADDR' => '7.7.7.7']);
    $request->setSession($this->container->get('session'));
    $this->container->get('request_stack')->push($request);
  }

  /**
   * Switches the current user.
   */
  private function actAs(int $uid, array $roles): void {
    $this->container->get('current_user')->setAccount(new UserSession(['uid' => $uid, 'roles' => $roles]));
  }

  /**
   * Tests anonymous not geolocated by default.
   */
  public function testAnonymousNotGeolocatedByDefault(): void {
    $this->actAs(0, ['anonymous']);
    SmartIp::updateUserLocation();
    $this->assertSame([], $this->lookups);
  }

  /**
   * Tests role to geolocate stores location in session and user data.
   */
  public function testRoleToGeolocateStoresLocationInSessionAndUserData(): void {
    $this->actAs(5, ['authenticated']);
    SmartIp::updateUserLocation();
    $this->assertSame(['7.7.7.7'], $this->lookups);
    $this->assertSame('7.7.7.7', SmartIp::getSession('smart_ip')['location']['ipAddress']);
    $stored = $this->container->get('user.data')->get('smart_ip', 5, 'geoip_location');
    $this->assertSame('DE', $stored['location']['countryCode']);
  }

  /**
   * Tests unchanged ip is not looked up again.
   */
  public function testUnchangedIpIsNotLookedUpAgain(): void {
    $this->actAs(5, ['authenticated']);
    SmartIp::updateUserLocation();
    SmartIp::updateUserLocation();
    $this->assertSame(['7.7.7.7'], $this->lookups);
  }

  /**
   * Tests changed ip triggers new lookup.
   */
  public function testChangedIpTriggersNewLookup(): void {
    $this->actAs(5, ['authenticated']);
    SmartIp::updateUserLocation();
    $request = Request::create('/', 'GET', [], [], [], ['REMOTE_ADDR' => '8.8.8.8']);
    $request->setSession($this->container->get('session'));
    $this->container->get('request_stack')->push($request);
    SmartIp::updateUserLocation();
    $this->assertSame(['7.7.7.7', '8.8.8.8'], $this->lookups);
    $this->assertSame('US', SmartIp::getSession('smart_ip')['location']['countryCode']);
  }

  /**
   * Tests opted out user is not geolocated.
   */
  public function testOptedOutUserIsNotGeolocated(): void {
    $this->actAs(5, ['authenticated']);
    SmartIp::setSession('smart_ip_user_share_location_permitted', FALSE);
    SmartIp::updateUserLocation();
    $this->assertSame([], $this->lookups);
  }

  /**
   * Tests role not listed is not geolocated.
   */
  public function testRoleNotListedIsNotGeolocated(): void {
    $this->config('smart_ip.settings')->set('roles_to_geolocate', ['editor' => 'editor'])->save();
    $this->actAs(5, ['authenticated']);
    SmartIp::updateUserLocation();
    $this->assertSame([], $this->lookups);
  }

  /**
   * Tests debug ip of specific role beats authenticated and real ip.
   */
  public function testDebugIpOfSpecificRoleBeatsAuthenticatedAndRealIp(): void {
    $this->config('smart_ip.settings')
      ->set('roles_to_geolocate', ['authenticated' => 'authenticated'])
      ->set('roles_in_debug_mode', ['authenticated' => TRUE, 'editor' => TRUE])
      ->set('roles_in_debug_mode_ip', ['authenticated' => '1.1.1.1', 'editor' => '8.8.8.8'])
      ->save();
    $this->actAs(5, ['authenticated', 'editor']);
    SmartIp::updateUserLocation();
    $this->assertSame(['8.8.8.8'], $this->lookups);
  }

  /**
   * Tests authenticated debug ip used when no other debug role.
   */
  public function testAuthenticatedDebugIpUsedWhenNoOtherDebugRole(): void {
    $this->config('smart_ip.settings')
      ->set('roles_in_debug_mode', ['authenticated' => TRUE])
      ->set('roles_in_debug_mode_ip', ['authenticated' => '1.1.1.1'])
      ->save();
    $this->actAs(5, ['authenticated']);
    SmartIp::updateUserLocation();
    $this->assertSame(['1.1.1.1'], $this->lookups);
  }

  /**
   * Tests is user debug mode.
   */
  public function testIsUserDebugMode(): void {
    $this->config('smart_ip.settings')->set('roles_in_debug_mode', ['editor' => TRUE, 'authenticated' => FALSE])->save();
    $this->actAs(5, ['authenticated']);
    $this->assertFalse(SmartIp::isUserDebugMode());
    $this->actAs(5, ['authenticated', 'editor']);
    $this->assertTrue(SmartIp::isUserDebugMode());
  }

  /**
   * Tests location set get and unknown keys.
   */
  public function testLocationSetGetAndUnknownKeys(): void {
    $location = new SmartIpLocation(['city' => 'Paris', 'bogus' => 'x']);
    $this->assertSame('Paris', $location->get('city'));
    $this->assertNull($location->get('bogus'));
    $this->assertSame(['city' => 'Paris'], $location->getData());
    $location->set('countryCode', 'FR');
    $this->assertSame('FR', $location->get('countryCode'));
  }

  /**
   * Tests location save reads back and delete clears.
   */
  public function testLocationSaveReadsBackAndDeleteClears(): void {
    $this->actAs(5, ['authenticated']);
    (new SmartIpLocation(['city' => 'Paris', 'countryCode' => 'FR']))->save();
    $fresh = new SmartIpLocation();
    $this->assertSame('Paris', $fresh->get('city'));

    // Without the session copy the user data copy is used.
    SmartIp::setSession('smart_ip', NULL);
    $this->assertSame('Paris', (new SmartIpLocation())->get('city'));

    $fresh->delete();
    $this->assertNull($this->container->get('user.data')->get('smart_ip', 5, 'geoip_location'));
    $this->assertNull(SmartIp::getSession('smart_ip'));
  }

  /**
   * Tests anonymous save only touches session.
   */
  public function testAnonymousSaveOnlyTouchesSession(): void {
    $this->actAs(0, ['anonymous']);
    (new SmartIpLocation(['city' => 'Paris']))->save();
    $this->assertSame('Paris', SmartIp::getSession('smart_ip')['location']['city']);
    $this->assertSame('0', (string) $this->container->get('database')->select('users_data')->countQuery()->execute()->fetchField());
  }

  /**
   * Tests gdpr visitor not saved when configured.
   */
  public function testGdprVisitorNotSavedWhenConfigured(): void {
    $this->config('smart_ip.settings')->set('eu_visitor_dont_save', TRUE)->save();
    $this->actAs(5, ['authenticated']);
    (new SmartIpLocation(['countryCode' => 'DE', 'isGdprCountry' => TRUE]))->save();
    $this->assertNull(SmartIp::getSession('smart_ip'));
    (new SmartIpLocation(['countryCode' => 'US', 'isGdprCountry' => FALSE]))->save();
    $this->assertSame('US', SmartIp::getSession('smart_ip')['location']['countryCode']);
  }

  /**
   * Tests opted out user location not saved.
   */
  public function testOptedOutUserLocationNotSaved(): void {
    $this->actAs(5, ['authenticated']);
    SmartIp::setSession('smart_ip_user_share_location_permitted', FALSE);
    (new SmartIpLocation(['city' => 'Paris']))->save();
    $this->assertNull(SmartIp::getSession('smart_ip'));
  }

}
