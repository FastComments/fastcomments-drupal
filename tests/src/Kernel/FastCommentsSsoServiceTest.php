<?php

namespace Drupal\Tests\fastcomments\Kernel;

use Drupal\fastcomments\Service\FastCommentsSsoService;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests SSO payload generation.
 *
 * @coversDefaultClass \Drupal\fastcomments\Service\FastCommentsSsoService
 * @group fastcomments
 */
#[RunTestsInSeparateProcesses]
class FastCommentsSsoServiceTest extends KernelTestBase {

  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'field', 'fastcomments'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installConfig(['fastcomments']);
    $this->container->get('router.builder')->rebuild();
  }

  /**
   * {@inheritdoc}
   */
  protected function tearDown(): void {
    unset($GLOBALS['config']['fastcomments.settings']);
    parent::tearDown();
  }

  /**
   * Returns the SSO service.
   */
  protected function sso(): FastCommentsSsoService {
    return $this->container->get('fastcomments.sso_service');
  }

  /**
   * @covers ::buildSsoConfig
   * @covers ::getSsoConfigKey
   */
  public function testNoneModeProducesNothing(): void {
    $this->assertNull($this->sso()->buildSsoConfig());
    $this->assertNull($this->sso()->getSsoConfigKey());
  }

  /**
   * @covers ::buildSsoConfig
   */
  public function testSimpleModeForAuthenticatedUser(): void {
    $this->config('fastcomments.settings')->set('sso_mode', 'simple')->save();
    $user = $this->createUser([], 'simple_user', FALSE, ['mail' => 'simple@example.com']);
    $this->setCurrentUser($user);

    $config = $this->sso()->buildSsoConfig();

    $this->assertSame('simpleSSO', $this->sso()->getSsoConfigKey());
    $this->assertSame('simple_user', $config['username']);
    $this->assertSame('simple@example.com', $config['email']);
    $this->assertArrayNotHasKey('verificationHash', $config);
  }

  /**
   * Secure SSO signs with the resolved secret, including settings overrides.
   *
   * @covers ::buildSsoConfig
   */
  public function testSecureModeSignsWithResolvedSecret(): void {
    $this->config('fastcomments.settings')
      ->set('sso_mode', 'secure')
      ->set('api_secret', 'stored-secret')
      ->save();
    $GLOBALS['config']['fastcomments.settings']['api_secret'] = 'override-secret';
    $this->container->get('config.factory')->reset('fastcomments.settings');

    $user = $this->createUser(['administer fastcomments'], 'secure_user', FALSE, ['mail' => 'secure@example.com']);
    $this->setCurrentUser($user);

    $config = $this->sso()->buildSsoConfig();

    $this->assertSame('sso', $this->sso()->getSsoConfigKey());
    $this->assertStringContainsString('/user/login', $config['loginURL']);
    $this->assertStringContainsString('/user/logout', $config['logoutURL']);

    $userData = json_decode(base64_decode($config['userDataJSONBase64']), TRUE);
    $this->assertSame((string) $user->id(), $userData['id']);
    $this->assertSame('secure@example.com', $userData['email']);
    $this->assertTrue($userData['isAdmin']);

    $expected = hash_hmac('sha256', $config['timestamp'] . $config['userDataJSONBase64'], 'override-secret');
    $this->assertSame($expected, $config['verificationHash']);
    $this->assertNotSame(hash_hmac('sha256', $config['timestamp'] . $config['userDataJSONBase64'], 'stored-secret'), $config['verificationHash']);
  }

  /**
   * Anonymous visitors get login URLs but no signed user data.
   *
   * @covers ::buildSsoConfig
   */
  public function testSecureModeForAnonymous(): void {
    $this->config('fastcomments.settings')
      ->set('sso_mode', 'secure')
      ->set('api_secret', 'stored-secret')
      ->save();

    $config = $this->sso()->buildSsoConfig();

    $this->assertArrayHasKey('timestamp', $config);
    $this->assertArrayHasKey('loginURL', $config);
    $this->assertArrayNotHasKey('userDataJSONBase64', $config);
    $this->assertArrayNotHasKey('verificationHash', $config);
  }

  /**
   * Without a secret, secure mode never emits unsigned user data.
   *
   * @covers ::buildSsoConfig
   */
  public function testSecureModeWithoutSecretOmitsUserData(): void {
    $this->config('fastcomments.settings')->set('sso_mode', 'secure')->save();
    $this->setCurrentUser($this->createUser([], 'no_secret_user'));

    $config = $this->sso()->buildSsoConfig();

    $this->assertArrayNotHasKey('userDataJSONBase64', $config);
  }

}
