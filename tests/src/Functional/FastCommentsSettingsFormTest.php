<?php

namespace Drupal\Tests\fastcomments\Functional;

use Drupal\Core\Url;
use Drupal\Tests\BrowserTestBase;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the settings form's handling of the API secret.
 *
 * @group fastcomments
 */
#[RunTestsInSeparateProcesses]
class FastCommentsSettingsFormTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['fastcomments'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->drupalLogin($this->drupalCreateUser([
      'administer fastcomments',
      'administer site configuration',
    ]));
  }

  /**
   * Returns the stored api_secret value.
   */
  protected function storedSecret(): string {
    return (string) $this->config('fastcomments.settings')->get('api_secret');
  }

  /**
   * Submits the settings form with the given values.
   *
   * @param array<string, mixed> $edit
   *   Form values.
   */
  protected function submitSettings(array $edit): void {
    $this->drupalGet('/admin/config/content/fastcomments');
    $this->submitForm($edit + ['tenant_id' => 'tenant-1'], 'Save configuration');
  }

  /**
   * The secret is never echoed, blank keeps it, and clearing removes it.
   */
  public function testSecretLifecycle(): void {
    $this->drupalGet('/admin/config/content/fastcomments');
    $this->assertSession()->elementAttributeContains('css', '#edit-api-secret', 'type', 'password');
    $this->assertSession()->fieldNotExists('api_secret_clear');
    $this->assertSession()->pageTextContains('Not set.');

    $this->submitSettings(['api_secret' => 'first-secret']);
    $this->assertSession()->pageTextContains('The configuration options have been saved.');
    $this->assertSame('first-secret', $this->storedSecret());
    $this->assertSession()->responseNotContains('first-secret');
    $this->assertSession()->fieldExists('api_secret_clear');
    $this->assertSession()->pageTextContains('Stored in configuration.');

    // Blank keeps the existing secret.
    $this->submitSettings(['api_secret' => '']);
    $this->assertSame('first-secret', $this->storedSecret());

    // A new value replaces it.
    $this->submitSettings(['api_secret' => 'second-secret']);
    $this->assertSame('second-secret', $this->storedSecret());

    // The status report nudges toward safer storage.
    $this->drupalGet('/admin/reports/status');
    $this->assertSession()->pageTextContains('FastComments API Secret');
    $this->assertSession()->pageTextContains('Stored in configuration');
    $this->assertSession()->pageTextContains('included in configuration exports');

    // Clearing removes it.
    $this->submitSettings(['api_secret_clear' => TRUE]);
    $this->assertSame('', $this->storedSecret());
    $this->assertSession()->fieldNotExists('api_secret_clear');
    $this->assertSession()->pageTextContains('Not set.');
  }

  /**
   * The webhook help links to the US and EU webhook pages.
   */
  public function testWebhookHelp(): void {
    $this->drupalGet('/admin/config/content/fastcomments');

    $this->assertSession()->elementExists('css', 'a[href="https://fastcomments.com/auth/my-account/manage-data/webhooks"]');
    $this->assertSession()->elementExists('css', 'a[href="https://eu.fastcomments.com/auth/my-account/manage-data/webhooks"]');
    $this->assertSession()->responseNotContains('my-account/manage-webhooks');

    $this->assertSession()->pageTextContains('enable "Email notifications" above');
    $this->assertSession()->pageTextContains(Url::fromRoute('fastcomments.webhook')->setAbsolute()->toString());
  }

  /**
   * Secure SSO requires a secret from some source.
   */
  public function testSecureSsoValidation(): void {
    $this->submitSettings(['sso_mode' => 'secure', 'api_secret' => '']);
    $this->assertSession()->pageTextContains('API Secret is required when SSO Mode is set to "Secure".');
    $this->assertSame('none', $this->config('fastcomments.settings')->get('sso_mode'));

    $this->submitSettings(['sso_mode' => 'secure', 'api_secret' => 'sso-secret']);
    $this->assertSame('secure', $this->config('fastcomments.settings')->get('sso_mode'));

    // Keeping the stored secret satisfies secure mode.
    $this->submitSettings(['sso_mode' => 'secure', 'api_secret' => '']);
    $this->assertSession()->pageTextNotContains('API Secret is required');

    // Clearing it while in secure mode is rejected.
    $this->submitSettings(['sso_mode' => 'secure', 'api_secret_clear' => TRUE]);
    $this->assertSession()->pageTextContains('API Secret is required when SSO Mode is set to "Secure".');
    $this->assertSame('sso-secret', $this->storedSecret());
  }

  /**
   * A settings.php override is reported and satisfies secure SSO.
   */
  public function testSettingsOverrideIsReported(): void {
    $this->writeSettings([
      'config' => [
        'fastcomments.settings' => [
          'api_secret' => (object) ['value' => 'override-secret', 'required' => TRUE],
        ],
      ],
    ]);

    $this->drupalGet('/admin/config/content/fastcomments');
    $this->assertSession()->pageTextContains('Overridden in settings.php.');
    $this->assertSession()->responseNotContains('override-secret');

    $this->submitSettings(['sso_mode' => 'secure']);
    $this->assertSession()->pageTextNotContains('API Secret is required');
    $this->assertSame('secure', $this->config('fastcomments.settings')->get('sso_mode'));
    $this->assertSame('', $this->storedSecret());

    $this->drupalGet('/admin/reports/status');
    $this->assertSession()->pageTextContains('Overridden in settings.php');
  }

}
