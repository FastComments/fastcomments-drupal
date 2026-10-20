<?php

namespace Drupal\fastcomments\Service;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\File\FileUrlGeneratorInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\Core\Url;
use Drupal\file\FileInterface;
use Drupal\user\UserInterface;

/**
 * Handles SSO configuration for the FastComments widget.
 */
class FastCommentsSsoService {

  /**
   * Constructs a FastCommentsSsoService.
   *
   * @param \Drupal\Core\Session\AccountProxyInterface $currentUser
   *   The current user.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Drupal\Core\File\FileUrlGeneratorInterface $fileUrlGenerator
   *   The file URL generator.
   * @param \Drupal\Core\Extension\ModuleHandlerInterface $moduleHandler
   *   The module handler.
   * @param \Drupal\fastcomments\Service\FastCommentsCredentials $credentials
   *   The credentials resolver.
   */
  public function __construct(
    protected AccountProxyInterface $currentUser,
    protected ConfigFactoryInterface $configFactory,
    protected EntityTypeManagerInterface $entityTypeManager,
    protected FileUrlGeneratorInterface $fileUrlGenerator,
    protected ModuleHandlerInterface $moduleHandler,
    protected FastCommentsCredentials $credentials,
  ) {}

  /**
   * Build SSO config based on the configured mode.
   *
   * @return array<string, mixed>|null
   *   SSO config array, or NULL if SSO is disabled.
   */
  public function buildSsoConfig(): ?array {
    $sso_mode = $this->getSsoMode();

    if ($sso_mode === 'secure') {
      return $this->buildSecureSso();
    }
    if ($sso_mode === 'simple') {
      return $this->buildSimpleSso();
    }

    return NULL;
  }

  /**
   * Returns the SSO mode from config.
   *
   * @return string
   *   The SSO mode: 'none', 'simple', or 'secure'.
   */
  public function getSsoMode(): string {
    $mode = $this->configFactory->get('fastcomments.settings')->get('sso_mode');
    return is_string($mode) && $mode !== '' ? $mode : 'none';
  }

  /**
   * Returns the SSO config key name for the widget config.
   *
   * @return string|null
   *   'sso' for secure, 'simpleSSO' for simple, NULL for none.
   */
  public function getSsoConfigKey(): ?string {
    $mode = $this->getSsoMode();
    if ($mode === 'secure') {
      return 'sso';
    }
    if ($mode === 'simple') {
      return 'simpleSSO';
    }
    return NULL;
  }

  /**
   * Build Secure SSO config using HMAC-SHA256.
   *
   * @return array{timestamp: int, loginURL: string, logoutURL: string, userDataJSONBase64?: string, verificationHash?: string}
   *   SSO config with timestamp, verification hash, and user data.
   */
  protected function buildSecureSso(): array {
    $api_secret = $this->credentials->getApiSecret();
    $timestamp = time() * 1000;

    $login_url = Url::fromRoute('user.login', [], ['absolute' => TRUE])->toString();
    $logout_url = Url::fromRoute('user.logout', [], ['absolute' => TRUE])->toString();

    $result = [
      'timestamp' => $timestamp,
      'loginURL' => $login_url,
      'logoutURL' => $logout_url,
    ];

    if ($this->currentUser->isAuthenticated() && $api_secret !== '') {
      $user_data = [
        'id' => (string) $this->currentUser->id(),
        'email' => $this->currentUser->getEmail(),
        'username' => $this->currentUser->getDisplayName(),
        'isAdmin' => $this->currentUser->hasPermission('administer fastcomments'),
        'optedInNotifications' => TRUE,
      ];

      $avatar_url = $this->getUserAvatarUrl();
      if ($avatar_url !== NULL) {
        $user_data['avatar'] = $avatar_url;
      }

      $this->moduleHandler->alter('fastcomments_user_data', $user_data, $this->currentUser);
      $user_data_json_base64 = base64_encode(json_encode($user_data));
      $verification_hash = hash_hmac('sha256', $timestamp . $user_data_json_base64, $api_secret);

      $result['userDataJSONBase64'] = $user_data_json_base64;
      $result['verificationHash'] = $verification_hash;
    }

    return $result;
  }

  /**
   * Build Simple SSO config (client-side user data, no HMAC).
   *
   * @return array{loginURL?: string, username?: string, email?: string, avatar?: string}
   *   Simple SSO config with username, email, and avatar for logged-in users,
   *   or loginURL for anonymous users.
   */
  protected function buildSimpleSso(): array {
    $login_url = Url::fromRoute('user.login', [], ['absolute' => TRUE])->toString();

    if (!$this->currentUser->isAuthenticated()) {
      return [
        'loginURL' => $login_url,
      ];
    }

    $sso = [
      'username' => $this->currentUser->getDisplayName(),
      'email' => $this->currentUser->getEmail(),
    ];

    $avatar_url = $this->getUserAvatarUrl();
    if ($avatar_url !== NULL) {
      $sso['avatar'] = $avatar_url;
    }

    $this->moduleHandler->alter('fastcomments_user_data', $sso, $this->currentUser);

    return $sso;
  }

  /**
   * Get the current user's avatar URL from the user_picture field.
   *
   * @return string|null
   *   The absolute avatar URL, or NULL if no picture is set.
   */
  protected function getUserAvatarUrl(): ?string {
    $user = $this->entityTypeManager->getStorage('user')->load($this->currentUser->id());
    if (!$user instanceof UserInterface || !$user->hasField('user_picture') || $user->get('user_picture')->isEmpty()) {
      return NULL;
    }
    $file = $user->get('user_picture')->entity;
    if (!$file instanceof FileInterface) {
      return NULL;
    }
    return $this->fileUrlGenerator->generateAbsoluteString($file->getFileUri());
  }

}
