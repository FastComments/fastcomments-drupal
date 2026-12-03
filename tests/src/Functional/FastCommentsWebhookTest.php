<?php

namespace Drupal\Tests\fastcomments\Functional;

use Drupal\Core\Test\AssertMailTrait;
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

  use AssertMailTrait;

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['fastcomments', 'node'];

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

  /**
   * Content authors get one email per comment, whatever events follow.
   */
  public function testOneEmailPerComment(): void {
    $this->config('fastcomments.settings')
      ->set('api_secret', 'webhook-secret')
      ->set('email_notifications', TRUE)
      ->save();
    $this->drupalCreateContentType(['type' => 'article']);
    $author = $this->drupalCreateUser();
    $node = $this->drupalCreateNode(['type' => 'article', 'uid' => $author->id()]);
    $comment = [
      'id' => 'comment-1',
      'urlId' => 'drupal-node-' . $node->id(),
      'commenterName' => 'Test',
      'commentHTML' => 'Hello',
      'date' => gmdate('Y-m-d\TH:i:s.v\Z'),
    ];

    $this->assertEmails(1, 'PUT', $comment);
    $mails = $this->getMails();
    $this->assertSame($author->getEmail(), $mails[0]['to']);

    // Edits, votes and deletes can all arrive as the same PUT.
    $this->assertEmails(1, 'PUT', ['commentHTML' => 'Edited'] + $comment);
    $this->assertEmails(1, 'PUT', ['votes' => 3] + $comment);
    $this->assertEmails(1, 'DELETE', $comment);

    $this->assertEmails(2, 'PUT', ['id' => 'comment-2'] + $comment);

    // A vote on a comment from before the module saw it is not a new comment.
    $old = ['id' => 'comment-3', 'date' => gmdate('Y-m-d\TH:i:s.v\Z', time() - 172800)] + $comment;
    $this->assertEmails(2, 'PUT', $old);

    // A delivery retried after a short outage still notifies.
    $late = ['id' => 'comment-4', 'date' => gmdate('Y-m-d\TH:i:s.v\Z', time() - 43200)] + $comment;
    $this->assertEmails(3, 'PUT', $late);

    // Without a usable id and date the comment cannot be told from an old one.
    foreach ([['id' => ['x']], ['id' => ''], ['date' => 'not a date'], ['date' => ['x']], ['date' => NULL]] as $bad) {
      $this->assertEmails(3, 'PUT', $bad + ['id' => 'comment-5'] + $comment);
    }
  }

  /**
   * Sends a signed webhook and asserts the total number of emails sent.
   *
   * @param int $count
   *   The expected total.
   * @param string $method
   *   The HTTP method.
   * @param array<string, mixed> $payload
   *   The comment.
   */
  protected function assertEmails(int $count, string $method, array $payload): void {
    $body = json_encode($payload);
    $this->assertSame(200, $this->sendWebhook($method, $body, $this->signedHeaders($body, 'webhook-secret'))->getStatusCode());
    // The web request collected the mail, so drop this process's copy.
    \Drupal::state()->resetCache();
    $this->assertCount($count, $this->getMails());
  }

}
