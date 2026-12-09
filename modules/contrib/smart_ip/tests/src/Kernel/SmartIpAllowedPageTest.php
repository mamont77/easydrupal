<?php

declare(strict_types=1);

namespace Drupal\Tests\smart_ip\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\path_alias\Entity\PathAlias;
use Drupal\smart_ip\SmartIp;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

/**
 * Tests which pages are allowed to trigger geolocation.
 */
#[CoversClass(SmartIp::class)]
#[Group('smart_ip')]
#[RunTestsInSeparateProcesses]
final class SmartIpAllowedPageTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['smart_ip', 'path_alias', 'system'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    // The alias prefix list only knows path roots set by a router rebuild.
    $this->container->get('state')->set('router.path_roots', ['node']);
    $this->installEntitySchema('path_alias');
    PathAlias::create(['path' => '/node/5', 'alias' => '/About-Us'])->save();
  }

  /**
   * Builds a request, with a session so the kernel teardown can pop it.
   */
  private function request(string $path): Request {
    $request = Request::create($path);
    $request->setSession(new Session(new MockArraySessionStorage()));
    return $request;
  }

  /**
   * Tests check allowed page.
   */
  #[DataProvider('pagesProvider')]
  public function testCheckAllowedPage(?string $pages, string $path, bool $expected): void {
    $this->config('smart_ip.settings')->set('allowed_pages', $pages)->save();
    $this->container->get('request_stack')->push($this->request($path));
    $this->assertSame($expected, SmartIp::checkAllowedPage());
  }

  /**
   * Data provider for testCheckAllowedPage().
   */
  public static function pagesProvider(): array {
    return [
      'no restriction' => [NULL, '/anything', TRUE],
      'exact internal path' => ['/node/5', '/node/5', TRUE],
      'other path' => ['/node/5', '/node/6', FALSE],
      'wildcard' => ["/user/*\n/node/5", '/user/3/edit', TRUE],
      'alias matches case-insensitively' => ['/about-us', '/node/5', TRUE],
    ];
  }

  /**
   * Tests geolocate uri from ajax request is used.
   */
  public function testGeolocateUriFromAjaxRequestIsUsed(): void {
    $this->config('smart_ip.settings')->set('allowed_pages', '/node/6')->save();
    $this->container->get('request_stack')->push($this->request('/node/5?geolocate_uri=/node/6'));
    $this->assertTrue(SmartIp::checkAllowedPage());
  }

}
