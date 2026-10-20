<?php

namespace Drupal\Tests\fastcomments\Functional;

use Drupal\Core\Url;
use Drupal\Tests\BrowserTestBase;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Psr\Http\Message\ResponseInterface;

/**
 * Tests webhook signature verification.
 *
 * @group fastcomments
 */
#[RunTestsInSeparateProcesses]
class FastCommentsWebhookTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['fastcomments'];

  /**
   * Sends a webhook request.
   *
   * @param string $method
   *   The HTTP method.
   * @param string $body
   *   The raw request body.
   * @param array<string, string> $headers
   *   Request headers.
   */
  protected function sendWebhook(string $method, string $body, array $headers = []): ResponseInterface {
    $url = Url::fromRoute('fastcomments.webhook')->setAbsolute()->toString();
    return $this->getHttpClient()->request($method, $url, [
      'body' => $body,
      'headers' => ['Content-Type' => 'application/json'] + $headers,
      'http_errors' => FALSE,
    ]);
  }

  /**
   * Builds valid signature headers for a body.
   *
   * @return array<string, string>
   *   The timestamp and signature headers.
   */
  protected function signedHeaders(string $body, string $secret): array {
    $timestamp = (string) (time() * 1000);
    return [
      'X-FastComments-Timestamp' => $timestamp,
      'X-FastComments-Signature' => 'sha256=' . hash_hmac('sha256', $timestamp . '.' . $body, $secret),
    ];
  }

  /**
   * Unsigned, badly signed, and unconfigured requests are rejected.
   */
  public function testSignatureVerification(): void {
    $body = json_encode(['urlId' => 'external-page', 'commenterName' => 'Test']);

    // No secret configured at all.
    $response = $this->sendWebhook('PUT', $body, $this->signedHeaders($body, 'anything'));
    $this->assertSame(500, $response->getStatusCode());

    $this->config('fastcomments.settings')->set('api_secret', 'webhook-secret')->save();

    $this->assertSame(403, $this->sendWebhook('PUT', $body)->getStatusCode());
    $this->assertSame(403, $this->sendWebhook('PUT', $body, $this->signedHeaders($body, 'wrong-secret'))->getStatusCode());

    $tampered = $this->signedHeaders($body, 'webhook-secret');
    $this->assertSame(403, $this->sendWebhook('PUT', $body . ' ', $tampered)->getStatusCode());

    $response = $this->sendWebhook('PUT', $body, $this->signedHeaders($body, 'webhook-secret'));
    $this->assertSame(200, $response->getStatusCode());
    $this->assertSame(['status' => 'ok'], json_decode((string) $response->getBody(), TRUE));

    $this->assertSame(200, $this->sendWebhook('DELETE', $body, $this->signedHeaders($body, 'webhook-secret'))->getStatusCode());

    $this->assertSame(405, $this->sendWebhook('GET', '', [])->getStatusCode());
  }

  /**
   * The secret used for verification follows settings.php overrides.
   */
  public function testOverriddenSecretIsUsed(): void {
    $this->config('fastcomments.settings')->set('api_secret', 'stored-secret')->save();
    $this->writeSettings([
      'config' => [
        'fastcomments.settings' => [
          'api_secret' => (object) ['value' => 'override-secret', 'required' => TRUE],
        ],
      ],
    ]);
    $body = json_encode(['urlId' => 'external-page']);

    $this->assertSame(403, $this->sendWebhook('PUT', $body, $this->signedHeaders($body, 'stored-secret'))->getStatusCode());
    $this->assertSame(200, $this->sendWebhook('PUT', $body, $this->signedHeaders($body, 'override-secret'))->getStatusCode());
  }

  /**
   * Valid signatures with unusable payloads are reported as bad requests.
   */
  public function testInvalidPayload(): void {
    $this->config('fastcomments.settings')->set('api_secret', 'webhook-secret')->save();

    $body = 'not json';
    $this->assertSame(400, $this->sendWebhook('PUT', $body, $this->signedHeaders($body, 'webhook-secret'))->getStatusCode());

    $body = json_encode(['commenterName' => 'No url id']);
    $this->assertSame(400, $this->sendWebhook('PUT', $body, $this->signedHeaders($body, 'webhook-secret'))->getStatusCode());

    // Unknown entity types in a drupal-* identifier are ignored, not errors.
    $body = json_encode(['urlId' => 'drupal-nonexistent_type-5']);
    $this->config('fastcomments.settings')->set('email_notifications', TRUE)->save();
    $this->assertSame(200, $this->sendWebhook('PUT', $body, $this->signedHeaders($body, 'webhook-secret'))->getStatusCode());
  }

}
