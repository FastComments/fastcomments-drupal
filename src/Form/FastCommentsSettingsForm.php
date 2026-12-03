<?php

namespace Drupal\fastcomments\Form;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\TypedConfigManagerInterface;
use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\fastcomments\Service\FastCommentsCredentials;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Configuration form for FastComments settings.
 */
class FastCommentsSettingsForm extends ConfigFormBase {

  /**
   * Constructs a FastCommentsSettingsForm.
   *
   * @param \Drupal\Core\Config\ConfigFactoryInterface $config_factory
   *   The config factory.
   * @param \Drupal\Core\Config\TypedConfigManagerInterface $typedConfigManager
   *   The typed config manager.
   * @param \Drupal\fastcomments\Service\FastCommentsCredentials $credentials
   *   The credentials resolver.
   */
  public function __construct(
    ConfigFactoryInterface $config_factory,
    TypedConfigManagerInterface $typedConfigManager,
    protected FastCommentsCredentials $credentials,
  ) {
    parent::__construct($config_factory, $typedConfigManager);
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('config.factory'),
      $container->get('config.typed'),
      $container->get('fastcomments.credentials'),
    );
  }

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames(): array {
    return ['fastcomments.settings'];
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'fastcomments_settings_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $form['tenant_id'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Tenant ID'),
      '#description' => $this->t('Your FastComments Tenant ID. Find this under <a href="https://fastcomments.com/auth/my-account/api" target="_blank">Settings &gt; API/SSO</a> (or <a href="https://eu.fastcomments.com/auth/my-account/api" target="_blank">EU</a>).'),
      '#config_target' => 'fastcomments.settings:tenant_id',
      '#required' => TRUE,
    ];

    $form['api_secret_group'] = [
      '#type' => 'details',
      '#title' => $this->t('API Secret'),
      '#open' => TRUE,
      '#description' => $this->t('Required for Secure SSO, webhook verification, and page sync. Find it under <a href="https://fastcomments.com/auth/my-account/api" target="_blank">Settings &gt; API/SSO</a> (or <a href="https://eu.fastcomments.com/auth/my-account/api" target="_blank">EU</a>).'),
    ];

    $form['api_secret_group']['api_secret_status'] = [
      '#type' => 'item',
      '#title' => $this->t('Current source'),
      '#markup' => $this->getSourceDescription(),
    ];

    if ($this->credentials->isKeyModuleAvailable()) {
      $form['api_secret_group']['api_secret_key'] = [
        '#type' => 'key_select',
        '#title' => $this->t('API Secret key'),
        '#description' => $this->t('A key managed by the Key module. When selected, it is used instead of any secret stored in configuration.'),
        '#key_filters' => ['type' => 'authentication'],
        '#empty_option' => $this->t('- None -'),
        '#config_target' => 'fastcomments.settings:api_secret_key',
      ];
    }

    $form['api_secret_group']['api_secret'] = [
      '#type' => 'password',
      '#title' => $this->t('API Secret'),
      '#description' => $this->getPlaintextDescription(),
      '#attributes' => ['autocomplete' => 'new-password'],
    ];

    if ($this->credentials->hasStoredConfigSecret()) {
      $form['api_secret_group']['api_secret_clear'] = [
        '#type' => 'checkbox',
        '#title' => $this->t('Remove the API Secret stored in configuration'),
      ];
    }

    $form['sso_mode'] = [
      '#type' => 'select',
      '#title' => $this->t('SSO Mode'),
      '#description' => $this->t('Single Sign-On mode. "Secure" uses HMAC verification (recommended). "Simple" passes user data without verification. "None" disables SSO.'),
      '#options' => [
        'none' => $this->t('None'),
        'simple' => $this->t('Simple'),
        'secure' => $this->t('Secure'),
      ],
      '#config_target' => 'fastcomments.settings:sso_mode',
    ];

    $form['commenting_style'] = [
      '#type' => 'select',
      '#title' => $this->t('Commenting Style'),
      '#description' => $this->t('The type of commenting widget to display.'),
      '#options' => [
        'comments' => $this->t('Live Comments'),
        'livechat' => $this->t('Streaming Chat'),
        'collabchat' => $this->t('Collab Chat'),
        'collabchat_comments' => $this->t('Collab Chat + Comments'),
      ],
      '#config_target' => 'fastcomments.settings:commenting_style',
    ];

    $form['cdn_url'] = [
      '#type' => 'textfield',
      '#title' => $this->t('CDN URL'),
      '#description' => $this->t('FastComments CDN URL. For EU data residency, use https://cdn-eu.fastcomments.com'),
      '#config_target' => 'fastcomments.settings:cdn_url',
      '#required' => TRUE,
    ];

    $form['site_url'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Site URL'),
      '#description' => $this->t('FastComments site URL. For EU data residency, use https://eu.fastcomments.com'),
      '#config_target' => 'fastcomments.settings:site_url',
      '#required' => TRUE,
    ];

    $form['email_notifications'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Email notifications'),
      '#description' => $this->t('Send an email to content authors when a new comment is posted on their content.'),
      '#config_target' => 'fastcomments.settings:email_notifications',
    ];

    $webhookUrl = Url::fromRoute('fastcomments.webhook', [], ['absolute' => TRUE])->toString();
    $form['webhook_url'] = [
      '#type' => 'markup',
      '#markup' => '<p>' . $this->t('To receive comment notifications, enable "Email notifications" above and add this webhook URL in your <a href="https://fastcomments.com/auth/my-account/manage-data/webhooks" target="_blank">FastComments dashboard</a> (or <a href="https://eu.fastcomments.com/auth/my-account/manage-data/webhooks" target="_blank">EU</a>): <code>@url</code>', ['@url' => $webhookUrl]) . '</p>',
    ];

    $form['field_setup_help'] = [
      '#type' => 'markup',
      '#markup' => '<p>' . $this->t('To enable FastComments on a content type, add the "FastComments" field via Structure &gt; Content types &gt; [type] &gt; Manage fields.') . '</p>',
    ];

    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    parent::validateForm($form, $form_state);

    if ($form_state->getValue('sso_mode') !== 'secure') {
      return;
    }

    $submitted = trim((string) $form_state->getValue('api_secret', ''));
    $keyId = (string) $form_state->getValue('api_secret_key', '');
    $clearing = (bool) $form_state->getValue('api_secret_clear', FALSE);
    $keepsExisting = !$clearing && $this->credentials->hasApiSecret();

    if ($submitted === '' && $keyId === '' && !$keepsExisting) {
      $form_state->setErrorByName('api_secret', $this->t('API Secret is required when SSO Mode is set to "Secure".'));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $config = $this->config('fastcomments.settings');
    $changed = FALSE;

    if ($form_state->getValue('api_secret_clear', FALSE)) {
      $config->set('api_secret', '');
      $changed = TRUE;
    }

    // A blank password field keeps the stored secret so the value never has
    // to be rendered back into the page.
    $submitted = trim((string) $form_state->getValue('api_secret', ''));
    if ($submitted !== '') {
      $config->set('api_secret', $submitted);
      $changed = TRUE;
    }

    if ($changed) {
      $config->save();
    }

    parent::submitForm($form, $form_state);
  }

  /**
   * Describes where the API secret currently comes from.
   */
  protected function getSourceDescription(): string {
    switch ($this->credentials->getApiSecretSource()) {
      case FastCommentsCredentials::SOURCE_KEY:
        return (string) $this->t('Provided by the Key module.');

      case FastCommentsCredentials::SOURCE_OVERRIDE:
        return (string) $this->t('Overridden in settings.php. Any value stored in configuration is ignored.');

      case FastCommentsCredentials::SOURCE_CONFIG:
        return (string) $this->t('Stored in configuration. It is included in configuration exports, so for production sites move it to the Key module or settings.php as described below.');

      default:
        return (string) $this->t('Not set. Secure SSO, webhook verification, and page sync are unavailable until a secret is provided.');
    }
  }

  /**
   * Describes the plaintext field and the alternatives to it.
   */
  protected function getPlaintextDescription(): string {
    $parts = [];
    if ($this->credentials->hasStoredConfigSecret()) {
      $parts[] = $this->t('A secret is stored in configuration. Leave this field blank to keep it, or enter a new value to replace it.');
    }
    else {
      $parts[] = $this->t('Stored in the fastcomments.settings configuration object.');
    }
    $parts[] = $this->t('To keep the secret out of exported configuration, set it in settings.php instead: <code>@override</code>', [
      '@override' => "\$config['fastcomments.settings']['api_secret'] = 'your-secret';",
    ]);
    if (!$this->credentials->isKeyModuleAvailable()) {
      $parts[] = $this->t('Alternatively, install the <a href="https://www.drupal.org/project/key" target="_blank">Key module</a> to select a managed key here.');
    }
    return implode(' ', $parts);
  }

}
