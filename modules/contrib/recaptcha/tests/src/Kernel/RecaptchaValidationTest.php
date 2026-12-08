<?php

declare(strict_types=1);

namespace Drupal\Tests\recaptcha\Kernel;

use Drupal\Core\Form\FormState;
use Drupal\Core\Logger\RfcLoggerTrait;
use Drupal\KernelTests\KernelTestBase;
use Drupal\recaptcha\ReCaptcha\RequestMethod\Drupal8Post;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Psr\Log\LoggerInterface;
use ReCaptcha\ReCaptcha;
use ReCaptcha\RequestParameters;
use Symfony\Component\HttpFoundation\Request;

/**
 * Tests server-side validation through the google/recaptcha library.
 *
 * The verification web service is replaced by a mocked HTTP client, so these
 * tests exercise ReCaptcha, Drupal8Post and Response from whichever
 * google/recaptcha version is installed, without network access.
 *
 * @group recaptcha
 */
#[Group('recaptcha')]
#[RunTestsInSeparateProcesses]
class RecaptchaValidationTest extends KernelTestBase implements LoggerInterface {

  use RfcLoggerTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['captcha', 'recaptcha'];

  /**
   * The requests sent to the mocked verification web service.
   *
   * @var array
   */
  protected array $requestHistory = [];

  /**
   * The messages logged to the 'reCAPTCHA web service' channel.
   *
   * @var string[]
   */
  protected array $loggedMessages = [];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installConfig(['recaptcha']);
    $this->config('recaptcha.settings')
      ->set('secret_key', 'test-secret-key')
      ->save();
    $this->container->get('logger.factory')->addLogger($this);
  }

  /**
   * {@inheritdoc}
   */
  public function log($level, string|\Stringable $message, array $context = []): void {
    if (($context['channel'] ?? '') === 'reCAPTCHA web service') {
      $placeholders = $this->container->get('logger.log_message_parser')
        ->parseMessagePlaceholders($message, $context);
      $this->loggedMessages[] = strtr((string) $message, $placeholders);
    }
  }

  /**
   * Tests that a successful verification response is accepted.
   */
  public function testValidResponseIsAccepted(): void {
    $this->mockSiteVerify(new Response(200, [], '{"success": true, "hostname": "localhost"}'));

    $this->assertTrue($this->validate('valid-token'));
    $this->assertCount(1, $this->requestHistory);
    $request = $this->requestHistory[0]['request'];
    $this->assertSame('POST', $request->getMethod());
    $this->assertSame(ReCaptcha::SITE_VERIFY_URL, (string) $request->getUri());
    $expected = new RequestParameters('test-secret-key', 'valid-token', '192.0.2.10', ReCaptcha::VERSION);
    $this->assertSame($expected->toQueryString(), (string) $request->getBody());
    $this->assertSame([], $this->loggedMessages);
  }

  /**
   * Tests that a rejected token is not accepted and the reason is logged.
   */
  public function testInvalidResponseIsRejected(): void {
    $this->mockSiteVerify(new Response(200, [], '{"success": false, "error-codes": ["invalid-input-response"]}'));

    $this->assertFalse($this->validate('invalid-token'));
    $this->assertSame(['The response parameter is invalid or malformed.'], $this->loggedMessages);
  }

  /**
   * Tests that a response for another hostname is rejected when verified.
   */
  public function testHostnameMismatchIsRejected(): void {
    $this->config('recaptcha.settings')->set('verify_hostname', TRUE)->save();
    $this->mockSiteVerify(new Response(200, [], '{"success": true, "hostname": "example.com"}'));

    $this->assertFalse($this->validate('valid-token'));
    $this->assertSame(['Expected hostname did not match.'], $this->loggedMessages);
  }

  /**
   * Tests that a failing verification web service rejects the token.
   */
  public function testServiceErrorIsRejected(): void {
    $this->mockSiteVerify(new Response(500));

    $this->assertFalse($this->validate('valid-token'));
    $this->assertSame(['Did not receive a 200 from the service.'], $this->loggedMessages);
  }

  /**
   * Tests that an empty token is rejected without calling the web service.
   */
  public function testEmptyResponseIsRejected(): void {
    $this->mockSiteVerify(new Response(200, [], '{"success": true}'));

    $this->assertFalse($this->validate(''));
    $this->assertSame([], $this->requestHistory);
  }

  /**
   * Replaces the HTTP client of the request method with a mocked one.
   *
   * @param \GuzzleHttp\Psr7\Response $response
   *   The response the mocked verification web service returns.
   */
  protected function mockSiteVerify(Response $response): void {
    $handler_stack = HandlerStack::create(new MockHandler([$response]));
    $handler_stack->push(Middleware::history($this->requestHistory));
    $this->container->set('recaptcha.drupal8post', new Drupal8Post(new Client(['handler' => $handler_stack])));
  }

  /**
   * Validates a reCAPTCHA token posted by the client.
   *
   * @param string $token
   *   The g-recaptcha-response value posted by the client.
   *
   * @return bool
   *   TRUE if the token was accepted, FALSE otherwise.
   */
  protected function validate(string $token): bool {
    $request_stack = $this->container->get('request_stack');
    $request = Request::create('https://localhost/', 'POST', ['g-recaptcha-response' => $token], [], [], ['REMOTE_ADDR' => '192.0.2.10']);
    $request->setSession($request_stack->getCurrentRequest()->getSession());
    $request_stack->push($request);
    return recaptcha_captcha_validation('', '', [], new FormState());
  }

}
