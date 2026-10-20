<?php

namespace Drupal\fastcomments\Service;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\key\KeyRepositoryInterface;

/**
 * Resolves the FastComments API secret from wherever the site stores it.
 *
 * Resolution order:
 * 1. A Key module key referenced by fastcomments.settings:api_secret_key.
 * 2. fastcomments.settings:api_secret, which honors settings.php config
 *    overrides ($config['fastcomments.settings']['api_secret']).
 */
class FastCommentsCredentials {

  /**
   * The secret comes from a Key module key.
   */
  public const SOURCE_KEY = 'key';

  /**
   * The secret comes from a settings.php config override.
   */
  public const SOURCE_OVERRIDE = 'override';

  /**
   * The secret is stored in exportable configuration.
   */
  public const SOURCE_CONFIG = 'config';

  /**
   * No secret is available.
   */
  public const SOURCE_NONE = 'none';

  /**
   * Constructs a FastCommentsCredentials service.
   *
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory.
   * @param \Drupal\key\KeyRepositoryInterface|null $keyRepository
   *   The Key module repository, or NULL when the Key module is not installed.
   */
  public function __construct(
    protected ConfigFactoryInterface $configFactory,
    protected ?KeyRepositoryInterface $keyRepository = NULL,
  ) {}

  /**
   * Returns the API secret, or an empty string when none is configured.
   */
  public function getApiSecret(): string {
    $fromKey = $this->getSecretFromKey();
    if ($fromKey !== NULL) {
      return $fromKey;
    }
    $value = $this->configFactory->get('fastcomments.settings')->get('api_secret');
    return is_string($value) ? $value : '';
  }

  /**
   * Returns whether an API secret is available from any source.
   */
  public function hasApiSecret(): bool {
    return $this->getApiSecret() !== '';
  }

  /**
   * Returns the tenant ID, or an empty string when not configured.
   */
  public function getTenantId(): string {
    $value = $this->configFactory->get('fastcomments.settings')->get('tenant_id');
    return is_string($value) ? $value : '';
  }

  /**
   * Returns which storage the API secret is resolved from.
   *
   * @return string
   *   One of the SOURCE_* constants.
   */
  public function getApiSecretSource(): string {
    if ($this->getSecretFromKey() !== NULL) {
      return self::SOURCE_KEY;
    }
    $config = $this->configFactory->get('fastcomments.settings');
    $value = $config->get('api_secret');
    if (!is_string($value) || $value === '') {
      return self::SOURCE_NONE;
    }
    return $config->hasOverrides('api_secret') ? self::SOURCE_OVERRIDE : self::SOURCE_CONFIG;
  }

  /**
   * Returns whether a non-empty secret is stored in exportable configuration.
   *
   * This ignores overrides and keys so the settings form can report what is
   * physically stored.
   */
  public function hasStoredConfigSecret(): bool {
    $value = $this->configFactory->getEditable('fastcomments.settings')->get('api_secret');
    return is_string($value) && $value !== '';
  }

  /**
   * Returns whether the Key module is available for secret storage.
   */
  public function isKeyModuleAvailable(): bool {
    return $this->keyRepository !== NULL;
  }

  /**
   * Reads the secret from the configured Key module key, if any.
   */
  private function getSecretFromKey(): ?string {
    if ($this->keyRepository === NULL) {
      return NULL;
    }
    $keyId = $this->configFactory->get('fastcomments.settings')->get('api_secret_key');
    if (!is_string($keyId) || $keyId === '') {
      return NULL;
    }
    $key = $this->keyRepository->getKey($keyId);
    if ($key === NULL) {
      return NULL;
    }
    $value = $key->getKeyValue();
    return (is_string($value) && $value !== '') ? $value : NULL;
  }

}
