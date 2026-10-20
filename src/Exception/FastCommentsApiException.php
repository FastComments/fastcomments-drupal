<?php

namespace Drupal\fastcomments\Exception;

use Psr\Http\Message\ResponseInterface;

/**
 * Thrown when a FastComments API call cannot be completed.
 */
class FastCommentsApiException extends \RuntimeException {

  /**
   * Creates an exception describing an unexpected HTTP response.
   *
   * @param string $method
   *   The HTTP method.
   * @param string $path
   *   The API path.
   * @param \Psr\Http\Message\ResponseInterface $response
   *   The response received.
   */
  public static function fromResponse(string $method, string $path, ResponseInterface $response): self {
    return new self(sprintf(
      'FastComments API %s %s returned HTTP %d.',
      $method,
      $path,
      $response->getStatusCode(),
    ));
  }

}
