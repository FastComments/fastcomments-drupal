<?php

namespace Drupal\Tests\fastcomments\Unit;

use Drupal\fastcomments\Exception\FastCommentsApiException;
use Drupal\fastcomments\Service\FastCommentsApiClient;
use Drupal\fastcomments\Service\FastCommentsCredentials;
use Drupal\Tests\UnitTestCase;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;

/**
 * Tests the FastComments API client.
 *
 * @coversDefaultClass \Drupal\fastcomments\Service\FastCommentsApiClient
 * @group fastcomments
 */
class FastCommentsApiClientTest extends UnitTestCase {

  /**
   * Queued HTTP responses.
   */
  protected MockHandler $mockHandler;

  /**
   * Requests the client sent, as recorded by the history middleware.
   *
   * @var array<int, array{request: \Psr\Http\Message\RequestInterface}>
   */
  protected array $history = [];

  /**
   * Builds a client backed by a mock HTTP handler.
   *
   * @param array<string, mixed> $settings
   *   Overrides for fastcomments.settings.
   */
  protected function createClient(array $settings = []): FastCommentsApiClient {
    $settings += [
      'tenant_id' => 'tenant-1',
      'api_secret' => 'secret-1',
      'site_url' => 'https://fc.example.com/',
    ];
    $configFactory = $this->getConfigFactoryStub(['fastcomments.settings' => $settings]);

    $this->mockHandler = new MockHandler();
    $this->history = [];
    $stack = HandlerStack::create($this->mockHandler);
    $stack->push(Middleware::history($this->history));
    $http = new Client(['handler' => $stack]);

    return new FastCommentsApiClient($http, $configFactory, new FastCommentsCredentials($configFactory));
  }

  /**
   * @covers ::getPageByUrlId
   */
  public function testGetPageByUrlIdReturnsNestedPage(): void {
    $client = $this->createClient();
    $this->mockHandler->append(new Response(200, [], json_encode(['page' => ['id' => 'p1', 'title' => 'Hello']])));

    $page = $client->getPageByUrlId('drupal-node-1');

    $this->assertSame('p1', $page['id']);
    $this->assertSame('Hello', $page['title']);

    $request = $this->history[0]['request'];
    $this->assertSame('GET', $request->getMethod());
    $this->assertSame('fc.example.com', $request->getUri()->getHost());
    $this->assertSame('/api/v1/pages/by-url-id', $request->getUri()->getPath());
    parse_str($request->getUri()->getQuery(), $query);
    $this->assertSame('drupal-node-1', $query['urlId']);
    $this->assertSame('tenant-1', $query['tenantId']);
    // The secret goes in a header so it can never leak through a logged URL.
    $this->assertSame('secret-1', $request->getHeaderLine('x-api-key'));
    $this->assertArrayNotHasKey('API_KEY', $query);
    $this->assertStringNotContainsString('secret-1', (string) $request->getUri());
  }

  /**
   * @covers ::getPageByUrlId
   */
  public function testGetPageByUrlIdReturnsRootLevelPage(): void {
    $client = $this->createClient();
    $this->mockHandler->append(new Response(200, [], json_encode(['id' => 'p2'])));

    $this->assertSame('p2', $client->getPageByUrlId('x')['id']);
  }

  /**
   * @covers ::getPageByUrlId
   */
  public function testGetPageByUrlIdReturnsNullWhenMissing(): void {
    $client = $this->createClient();
    $this->mockHandler->append(new Response(200, [], json_encode(['status' => 'success'])));
    $this->mockHandler->append(new Response(404, [], ''));

    $this->assertNull($client->getPageByUrlId('x'));
    $this->assertNull($client->getPageByUrlId('x'));
  }

  /**
   * @covers ::getPageByUrlId
   */
  public function testGetPageByUrlIdThrowsOnServerError(): void {
    $client = $this->createClient();
    $this->mockHandler->append(new Response(500, [], 'boom'));

    $this->expectException(FastCommentsApiException::class);
    $this->expectExceptionMessage('returned HTTP 500');
    $client->getPageByUrlId('x');
  }

  /**
   * @covers ::getPageByUrlId
   */
  public function testGetPageByUrlIdThrowsOnNonJsonBody(): void {
    $client = $this->createClient();
    $this->mockHandler->append(new Response(200, [], '<html>'));

    $this->expectException(FastCommentsApiException::class);
    $client->getPageByUrlId('x');
  }

  /**
   * @covers ::updatePage
   */
  public function testUpdatePageSendsPatch(): void {
    $client = $this->createClient();
    $this->mockHandler->append(new Response(200, [], '{}'));

    $client->updatePage('p1', ['title' => 'New']);

    $request = $this->history[0]['request'];
    $this->assertSame('PATCH', $request->getMethod());
    $this->assertSame('/api/v1/pages/p1', $request->getUri()->getPath());
    $this->assertSame(['title' => 'New'], json_decode((string) $request->getBody(), TRUE));
  }

  /**
   * @covers ::updatePage
   */
  public function testUpdatePageThrowsOnRejectedStatus(): void {
    $client = $this->createClient();
    $this->mockHandler->append(new Response(403, [], '{}'));

    $this->expectException(FastCommentsApiException::class);
    $this->expectExceptionMessage('PATCH /api/v1/pages/p1 returned HTTP 403');
    $client->updatePage('p1', ['title' => 'New']);
  }

  /**
   * @covers ::deletePage
   */
  public function testDeletePageSendsDelete(): void {
    $client = $this->createClient();
    $this->mockHandler->append(new Response(200, [], '{}'));

    $client->deletePage('p1');

    $request = $this->history[0]['request'];
    $this->assertSame('DELETE', $request->getMethod());
    $this->assertSame('/api/v1/pages/p1', $request->getUri()->getPath());
  }

  /**
   * @covers ::deletePage
   */
  public function testTransportErrorsAreWrapped(): void {
    $client = $this->createClient();
    // Guzzle's cURL errors embed the full request URI, so mimic that here to
    // prove the secret cannot ride along into a logged message.
    $this->mockHandler->append(function (Request $request) {
      return new ConnectException('cURL error 7: refused for ' . $request->getUri(), $request);
    });

    try {
      $client->deletePage('p1');
      $this->fail('Expected a FastCommentsApiException.');
    }
    catch (FastCommentsApiException $e) {
      $this->assertInstanceOf(ConnectException::class, $e->getPrevious());
      $this->assertStringContainsString('refused', $e->getMessage());
      $this->assertStringContainsString('tenantId=tenant-1', $e->getMessage());
      $this->assertStringNotContainsString('secret-1', $e->getMessage());
    }
  }

  /**
   * @covers ::isConfigured
   * @covers ::getPageByUrlId
   */
  public function testUnconfiguredClientThrowsWithoutRequesting(): void {
    $client = $this->createClient(['api_secret' => '']);

    $this->assertFalse($client->isConfigured());
    try {
      $client->getPageByUrlId('x');
      $this->fail('Expected a FastCommentsApiException.');
    }
    catch (FastCommentsApiException $e) {
      $this->assertCount(0, $this->history);
    }
  }

  /**
   * @covers ::isConfigured
   */
  public function testIsConfiguredNeedsTenantAndSecret(): void {
    $this->assertTrue($this->createClient()->isConfigured());
    $this->assertFalse($this->createClient(['tenant_id' => ''])->isConfigured());
  }

}
