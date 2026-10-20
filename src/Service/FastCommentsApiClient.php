<?php

namespace Drupal\fastcomments\Service;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\fastcomments\Exception\FastCommentsApiException;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use Psr\Http\Message\ResponseInterface;

/**
 * API client for the FastComments Pages API.
 *
 * Every method throws FastCommentsApiException when the API cannot be reached
 * or answers with an unexpected status, so callers decide how to handle it.
 */
class FastCommentsApiClient {

  /**
   * Constructs a FastCommentsApiClient.
   *
   * @param \GuzzleHttp\ClientInterface $httpClient
   *   The HTTP client.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory.
   * @param \Drupal\fastcomments\Service\FastCommentsCredentials $credentials
   *   The credentials resolver.
   */
  public function __construct(
    protected ClientInterface $httpClient,
    protected ConfigFactoryInterface $configFactory,
    protected FastCommentsCredentials $credentials,
  ) {}

  /**
   * Returns whether a tenant ID and API secret are both available.
   */
  public function isConfigured(): bool {
    return $this->credentials->getTenantId() !== '' && $this->credentials->hasApiSecret();
  }

  /**
   * Fetches a page by its URL ID.
   *
   * @param string $urlId
   *   The URL identifier for the page.
   *
   * @return array{id: string, title?: string, url?: string}|null
   *   The page data, or NULL when FastComments has no page for this URL ID.
   *
   * @throws \Drupal\fastcomments\Exception\FastCommentsApiException
   */
  public function getPageByUrlId(string $urlId): ?array {
    $path = '/api/v1/pages/by-url-id';
    $response = $this->request('GET', $path, ['query' => ['urlId' => $urlId]]);

    if ($response->getStatusCode() === 404) {
      return NULL;
    }
    if ($response->getStatusCode() !== 200) {
      throw FastCommentsApiException::fromResponse('GET', $path, $response);
    }

    $data = json_decode((string) $response->getBody(), TRUE);
    if (!is_array($data)) {
      throw new FastCommentsApiException(sprintf('FastComments API GET %s returned a non-JSON body.', $path));
    }

    // The API nests the page under a 'page' key; older responses put it at
    // the root.
    if (isset($data['page']) && is_array($data['page']) && !empty($data['page']['id'])) {
      return $data['page'];
    }
    if (!empty($data['id'])) {
      return $data;
    }

    return NULL;
  }

  /**
   * Updates a page.
   *
   * @param string $pageId
   *   The page ID.
   * @param array{title?: string, url?: string, isClosed?: bool} $data
   *   The fields to update.
   *
   * @throws \Drupal\fastcomments\Exception\FastCommentsApiException
   */
  public function updatePage(string $pageId, array $data): void {
    $path = '/api/v1/pages/' . $pageId;
    $response = $this->request('PATCH', $path, ['json' => $data]);
    if ($response->getStatusCode() !== 200) {
      throw FastCommentsApiException::fromResponse('PATCH', $path, $response);
    }
  }

  /**
   * Deletes a page.
   *
   * @param string $pageId
   *   The page ID.
   *
   * @throws \Drupal\fastcomments\Exception\FastCommentsApiException
   */
  public function deletePage(string $pageId): void {
    $path = '/api/v1/pages/' . $pageId;
    $response = $this->request('DELETE', $path);
    if ($response->getStatusCode() !== 200) {
      throw FastCommentsApiException::fromResponse('DELETE', $path, $response);
    }
  }

  /**
   * Sends an authenticated request to the FastComments API.
   *
   * @param string $method
   *   The HTTP method.
   * @param string $path
   *   The API path, starting with a slash.
   * @param array<string, mixed> $options
   *   Guzzle request options. Any 'query' entries are merged with the tenant
   *   ID; the API secret travels in the x-api-key header so it never appears
   *   in a URL, and therefore never in a logged transport error.
   *
   * @throws \Drupal\fastcomments\Exception\FastCommentsApiException
   */
  private function request(string $method, string $path, array $options = []): ResponseInterface {
    if (!$this->isConfigured()) {
      throw new FastCommentsApiException('FastComments tenant ID and API secret must be configured before calling the API.');
    }

    $query = isset($options['query']) && is_array($options['query']) ? $options['query'] : [];
    $options['query'] = $query + ['tenantId' => $this->credentials->getTenantId()];
    $headers = isset($options['headers']) && is_array($options['headers']) ? $options['headers'] : [];
    $options['headers'] = $headers + ['x-api-key' => $this->credentials->getApiSecret()];
    $options['http_errors'] = FALSE;

    try {
      return $this->httpClient->request($method, $this->getBaseUrl() . $path, $options);
    }
    catch (GuzzleException $e) {
      throw new FastCommentsApiException(sprintf('FastComments API %s %s failed: %s', $method, $path, $e->getMessage()), 0, $e);
    }
  }

  /**
   * Returns the FastComments base URL without a trailing slash.
   */
  private function getBaseUrl(): string {
    $siteUrl = $this->configFactory->get('fastcomments.settings')->get('site_url');
    if (is_string($siteUrl) && $siteUrl !== '') {
      return rtrim($siteUrl, '/');
    }
    return 'https://fastcomments.com';
  }

}
