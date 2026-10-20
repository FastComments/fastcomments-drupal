<?php

namespace Drupal\Tests\fastcomments\Kernel;

use Drupal\fastcomments\Service\FastCommentsCredentials;
use Drupal\key\Entity\Key;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests API secret resolution across config, overrides, and the Key module.
 *
 * @coversDefaultClass \Drupal\fastcomments\Service\FastCommentsCredentials
 * @group fastcomments
 */
#[RunTestsInSeparateProcesses]
class FastCommentsCredentialsTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'field', 'key', 'fastcomments'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installConfig(['fastcomments']);
  }

  /**
   * {@inheritdoc}
   */
  protected function tearDown(): void {
    unset($GLOBALS['config']['fastcomments.settings']);
    parent::tearDown();
  }

  /**
   * Returns the credentials service.
   */
  protected function credentials(): FastCommentsCredentials {
    return $this->container->get('fastcomments.credentials');
  }

  /**
   * @covers ::getApiSecret
   * @covers ::hasApiSecret
   * @covers ::getApiSecretSource
   */
  public function testNoSecret(): void {
    $this->assertSame('', $this->credentials()->getApiSecret());
    $this->assertFalse($this->credentials()->hasApiSecret());
    $this->assertFalse($this->credentials()->hasStoredConfigSecret());
    $this->assertSame(FastCommentsCredentials::SOURCE_NONE, $this->credentials()->getApiSecretSource());
  }

  /**
   * @covers ::getApiSecret
   * @covers ::getApiSecretSource
   * @covers ::hasStoredConfigSecret
   */
  public function testSecretFromConfig(): void {
    $this->config('fastcomments.settings')->set('api_secret', 'from-config')->save();

    $this->assertSame('from-config', $this->credentials()->getApiSecret());
    $this->assertTrue($this->credentials()->hasApiSecret());
    $this->assertTrue($this->credentials()->hasStoredConfigSecret());
    $this->assertSame(FastCommentsCredentials::SOURCE_CONFIG, $this->credentials()->getApiSecretSource());
  }

  /**
   * A settings.php override wins over the stored value and is reported as such.
   *
   * @covers ::getApiSecret
   * @covers ::getApiSecretSource
   */
  public function testSecretFromSettingsOverride(): void {
    $this->config('fastcomments.settings')->set('api_secret', 'from-config')->save();
    $GLOBALS['config']['fastcomments.settings']['api_secret'] = 'from-settings';
    $this->container->get('config.factory')->reset('fastcomments.settings');

    $this->assertSame('from-settings', $this->credentials()->getApiSecret());
    $this->assertSame(FastCommentsCredentials::SOURCE_OVERRIDE, $this->credentials()->getApiSecretSource());
    // The stored value still exists, so the form can offer to remove it.
    $this->assertTrue($this->credentials()->hasStoredConfigSecret());
  }

  /**
   * A settings.php override also works when nothing is stored in config.
   *
   * @covers ::getApiSecret
   * @covers ::getApiSecretSource
   */
  public function testSettingsOverrideWithoutStoredValue(): void {
    $GLOBALS['config']['fastcomments.settings']['api_secret'] = 'from-settings';
    $this->container->get('config.factory')->reset('fastcomments.settings');

    $this->assertSame('from-settings', $this->credentials()->getApiSecret());
    $this->assertSame(FastCommentsCredentials::SOURCE_OVERRIDE, $this->credentials()->getApiSecretSource());
    $this->assertFalse($this->credentials()->hasStoredConfigSecret());
  }

  /**
   * A Key module key wins over both config and overrides.
   *
   * @covers ::getApiSecret
   * @covers ::getApiSecretSource
   * @covers ::isKeyModuleAvailable
   */
  public function testSecretFromKeyModule(): void {
    $this->assertTrue($this->credentials()->isKeyModuleAvailable());

    Key::create([
      'id' => 'fastcomments_api',
      'label' => 'FastComments API',
      'key_type' => 'authentication',
      'key_provider' => 'config',
      'key_provider_settings' => ['key_value' => 'from-key'],
      'key_input' => 'text_field',
    ])->save();

    $this->config('fastcomments.settings')
      ->set('api_secret', 'from-config')
      ->set('api_secret_key', 'fastcomments_api')
      ->save();

    $this->assertSame('from-key', $this->credentials()->getApiSecret());
    $this->assertSame(FastCommentsCredentials::SOURCE_KEY, $this->credentials()->getApiSecretSource());
  }

  /**
   * A dangling key reference falls back to the stored secret.
   *
   * @covers ::getApiSecret
   */
  public function testMissingKeyFallsBackToConfig(): void {
    $this->config('fastcomments.settings')
      ->set('api_secret', 'from-config')
      ->set('api_secret_key', 'does_not_exist')
      ->save();

    $this->assertSame('from-config', $this->credentials()->getApiSecret());
    $this->assertSame(FastCommentsCredentials::SOURCE_CONFIG, $this->credentials()->getApiSecretSource());
  }

}
