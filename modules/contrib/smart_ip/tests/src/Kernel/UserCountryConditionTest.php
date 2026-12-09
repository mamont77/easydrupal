<?php

declare(strict_types=1);

namespace Drupal\Tests\smart_ip\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\smart_ip\Plugin\Condition\UserCountry;
use Drupal\smart_ip\SmartIpLocation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the country condition used for block and path visibility.
 */
#[CoversClass(UserCountry::class)]
#[Group('smart_ip')]
#[RunTestsInSeparateProcesses]
final class UserCountryConditionTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['smart_ip'];

  /**
   * Tests visitors are matched against the selected countries.
   */
  public function testEvaluate(): void {
    $this->assertCondition(['US', 'CA'], FALSE, 'US', TRUE);
    $this->assertCondition(['US', 'CA'], FALSE, 'DE', FALSE);
    $this->assertCondition(['US', 'CA'], TRUE, 'US', FALSE);
    $this->assertCondition(['US', 'CA'], TRUE, 'DE', TRUE);
    // No countries selected means every visitor passes.
    $this->assertCondition([], FALSE, 'DE', TRUE);
    // An unlocatable visitor sees the block rather than being hidden from it.
    $this->assertCondition(['US'], FALSE, NULL, TRUE);
    $this->assertCondition(['US'], TRUE, NULL, TRUE);
  }

  /**
   * Asserts what the condition returns for a visitor in the given country.
   */
  private function assertCondition(array $countries, bool $negate, ?string $visitor_country, bool $expected): void {
    $this->container->set('smart_ip.smart_ip_location', new SmartIpLocation($visitor_country === NULL ? [] : ['countryCode' => $visitor_country]));
    $condition = $this->container->get('plugin.manager.condition')->createInstance('countries', [
      'countries' => array_combine($countries, $countries) ?: [],
      'negate' => $negate,
    ]);
    $this->assertSame($expected, $condition->evaluate());
  }

}
