<?php

namespace Drupal\fastcomments\Hook;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\Display\EntityViewDisplayInterface;
use Drupal\Core\Entity\EntityFieldManagerInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityMalformedException;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\Requirement\RequirementSeverity;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;
use Drupal\fastcomments\Exception\FastCommentsApiException;
use Drupal\fastcomments\Plugin\Field\FieldType\FastCommentsItem;
use Drupal\fastcomments\Service\FastCommentsApiClient;
use Drupal\fastcomments\Service\FastCommentsCredentials;
use Psr\Log\LoggerInterface;

/**
 * Hook implementations for the FastComments module.
 */
class FastCommentsHooks {

  use StringTranslationTrait;

  /**
   * Legacy requirement severity values, matching REQUIREMENT_* in install.inc.
   */
  private const SEVERITY_INFO = -1;
  private const SEVERITY_OK = 0;
  private const SEVERITY_WARNING = 1;

  /**
   * The fastcomments logger channel.
   */
  protected LoggerInterface $logger;

  /**
   * Constructs a FastCommentsHooks instance.
   *
   * @param \Drupal\Core\Entity\EntityFieldManagerInterface $entityFieldManager
   *   The entity field manager.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory.
   * @param \Drupal\fastcomments\Service\FastCommentsApiClient $apiClient
   *   The FastComments API client.
   * @param \Drupal\fastcomments\Service\FastCommentsCredentials $credentials
   *   The credentials resolver.
   * @param \Drupal\Core\Logger\LoggerChannelFactoryInterface $loggerFactory
   *   The logger channel factory.
   */
  public function __construct(
    protected EntityFieldManagerInterface $entityFieldManager,
    protected EntityTypeManagerInterface $entityTypeManager,
    protected ConfigFactoryInterface $configFactory,
    protected FastCommentsApiClient $apiClient,
    protected FastCommentsCredentials $credentials,
    LoggerChannelFactoryInterface $loggerFactory,
  ) {
    $this->logger = $loggerFactory->get('fastcomments');
  }

  /**
   * Implements hook_runtime_requirements().
   *
   * Also reached from fastcomments_requirements() on cores without
   * hook_runtime_requirements.
   *
   * @return array<string, array<string, mixed>>
   *   Status report entries.
   */
  #[Hook('runtime_requirements')]
  public function runtimeRequirements(): array {
    $requirements = [];
    $tenant_id = $this->configFactory->get('fastcomments.settings')->get('tenant_id');
    $settings_url = Url::fromRoute('fastcomments.settings')->toString();

    $requirements['fastcomments_tenant_id'] = [
      'title' => $this->t('FastComments'),
    ];
    if (empty($tenant_id)) {
      $requirements['fastcomments_tenant_id']['value'] = $this->t('Not configured');
      $requirements['fastcomments_tenant_id']['description'] = $this->t('FastComments Tenant ID is not set. <a href=":url">Configure FastComments</a> to enable the commenting widget.', [
        ':url' => $settings_url,
      ]);
      $requirements['fastcomments_tenant_id']['severity'] = $this->severity(self::SEVERITY_WARNING);
    }
    else {
      $requirements['fastcomments_tenant_id']['value'] = $this->t('Configured (Tenant ID: @id)', ['@id' => $tenant_id]);
      $requirements['fastcomments_tenant_id']['severity'] = $this->severity(self::SEVERITY_OK);
    }

    $requirements['fastcomments_api_secret'] = [
      'title' => $this->t('FastComments API Secret'),
    ];
    switch ($this->credentials->getApiSecretSource()) {
      case FastCommentsCredentials::SOURCE_KEY:
        $requirements['fastcomments_api_secret']['value'] = $this->t('Provided by the Key module');
        $requirements['fastcomments_api_secret']['severity'] = $this->severity(self::SEVERITY_OK);
        break;

      case FastCommentsCredentials::SOURCE_OVERRIDE:
        $requirements['fastcomments_api_secret']['value'] = $this->t('Overridden in settings.php');
        $requirements['fastcomments_api_secret']['severity'] = $this->severity(self::SEVERITY_OK);
        break;

      case FastCommentsCredentials::SOURCE_CONFIG:
        $requirements['fastcomments_api_secret']['value'] = $this->t('Stored in configuration');
        $requirements['fastcomments_api_secret']['description'] = $this->t('The FastComments API Secret is stored in the fastcomments.settings configuration object, so it is included in configuration exports. Move it to the <a href=":key">Key module</a> or override it in settings.php with <code>@override</code>. See the <a href=":url">FastComments settings</a>.', [
          ':key' => 'https://www.drupal.org/project/key',
          '@override' => "\$config['fastcomments.settings']['api_secret']",
          ':url' => $settings_url,
        ]);
        $requirements['fastcomments_api_secret']['severity'] = $this->severity(self::SEVERITY_WARNING);
        break;

      default:
        $requirements['fastcomments_api_secret']['value'] = $this->t('Not set');
        $requirements['fastcomments_api_secret']['description'] = $this->t('Secure SSO, webhook verification, and page sync are unavailable until an API Secret is provided in the <a href=":url">FastComments settings</a>.', [
          ':url' => $settings_url,
        ]);
        $requirements['fastcomments_api_secret']['severity'] = $this->severity(self::SEVERITY_INFO);
    }

    return $requirements;
  }

  /**
   * Converts a legacy severity integer to what the running core expects.
   *
   * Cores from 11.2 expect RequirementSeverity enums; older cores take the
   * REQUIREMENT_* integers.
   */
  private function severity(int $level): int|RequirementSeverity {
    return enum_exists(RequirementSeverity::class) ? RequirementSeverity::from($level) : $level;
  }

  /**
   * Implements hook_help().
   */
  #[Hook('help')]
  public function help(string $route_name, RouteMatchInterface $route_match): ?string {
    switch ($route_name) {
      case 'help.page.fastcomments':
        $output = '<h2>' . $this->t('About') . '</h2>';
        $output .= '<p>' . $this->t('The FastComments module integrates the <a href="https://fastcomments.com" target="_blank">FastComments</a> commenting widget with your Drupal site, replacing native comments with a fast, real-time commenting system.') . '</p>';
        $output .= '<h2>' . $this->t('Setup') . '</h2>';
        $output .= '<ol>';
        $output .= '<li>' . $this->t('Go to <a href=":settings">FastComments settings</a> and enter your Tenant ID.', [':settings' => '/admin/config/content/fastcomments']) . '</li>';
        $output .= '<li>' . $this->t('Add the "FastComments" field to your content types via Structure &gt; Content types &gt; Manage fields.') . '</li>';
        $output .= '<li>' . $this->t('Optionally, enable SSO to sync Drupal user accounts with FastComments.') . '</li>';
        $output .= '</ol>';
        $output .= '<h2>' . $this->t('API Secret storage') . '</h2>';
        $output .= '<p>' . $this->t('The API Secret can be stored in configuration, provided by the <a href="https://www.drupal.org/project/key" target="_blank">Key module</a>, or set in settings.php with <code>@override</code>. The status report warns when the secret is stored in exportable configuration.', ['@override' => "\$config['fastcomments.settings']['api_secret']"]) . '</p>';
        $output .= '<h2>' . $this->t('Widget blocks') . '</h2>';
        $output .= '<p>' . $this->t('Several widget blocks are available under Structure &gt; Block layout:') . '</p>';
        $output .= '<ul>';
        $output .= '<li>' . $this->t('<strong>FastComments Widget</strong> &ndash; The main commenting widget. Attaches to the current page entity.') . '</li>';
        $output .= '<li>' . $this->t('<strong>FastComments Live Chat</strong> &ndash; A real-time streaming chat widget.') . '</li>';
        $output .= '<li>' . $this->t('<strong>FastComments Collab Chat</strong> &ndash; Text-selection annotation and discussion.') . '</li>';
        $output .= '<li>' . $this->t('<strong>FastComments Image Chat</strong> &ndash; Coordinate-based annotation on images.') . '</li>';
        $output .= '<li>' . $this->t('<strong>FastComments Recent Comments</strong> &ndash; Displays recent comments across your site.') . '</li>';
        $output .= '<li>' . $this->t('<strong>FastComments Recent Discussions</strong> &ndash; Displays recently active discussions.') . '</li>';
        $output .= '<li>' . $this->t('<strong>FastComments Top Pages</strong> &ndash; Shows pages with the most comments.') . '</li>';
        $output .= '</ul>';
        return $output;
    }
    return NULL;
  }

  /**
   * Implements hook_theme().
   */
  #[Hook('theme')]
  public function theme(): array {
    return [
      'fastcomments_widget' => [
        'variables' => [
          'commenting_style' => 'comments',
          'widget_element_id' => 'fastcomments-widget',
          'noscript_url' => '',
          'show_noscript' => TRUE,
        ],
        'template' => 'fastcomments-widget',
      ],
      'fastcomments_simple_widget' => [
        'variables' => [
          'widget_element_id' => '',
          'widget_type' => '',
        ],
        'template' => 'fastcomments-simple-widget',
      ],
    ];
  }

  /**
   * Implements hook_entity_extra_field_info().
   */
  #[Hook('entity_extra_field_info')]
  public function entityExtraFieldInfo(): array {
    $extra = [];

    $field_map = $this->entityFieldManager->getFieldMap();
    foreach ($field_map as $entity_type_id => $fields) {
      foreach ($fields as $field_info) {
        if ($field_info['type'] !== 'fastcomments_comment') {
          continue;
        }
        foreach ($field_info['bundles'] as $bundle) {
          $extra[$entity_type_id][$bundle]['display']['fastcomments_comment_count'] = [
            'label' => $this->t('FastComments Comment Count'),
            'description' => $this->t('Displays the comment count from FastComments.'),
            'weight' => 100,
            'visible' => FALSE,
          ];
        }
      }
    }

    return $extra;
  }

  /**
   * Implements hook_views_data_alter().
   */
  #[Hook('views_data_alter')]
  public function viewsDataAlter(array &$data): void {
    foreach ($this->entityFieldManager->getFieldMap() as $entity_type_id => $fields) {
      $has_fc_field = FALSE;
      foreach ($fields as $field_info) {
        if ($field_info['type'] === 'fastcomments_comment') {
          $has_fc_field = TRUE;
          break;
        }
      }
      if (!$has_fc_field) {
        continue;
      }

      $entity_type = $this->entityTypeManager->getDefinition($entity_type_id, FALSE);
      if ($entity_type === NULL) {
        continue;
      }

      $base_table = $entity_type->getDataTable() ?: $entity_type->getBaseTable();
      if ($base_table === NULL || !isset($data[$base_table])) {
        continue;
      }

      $data[$base_table]['fastcomments_count'] = [
        'title' => $this->t('FastComments Comment Count'),
        'help' => $this->t('Displays the comment count from FastComments.'),
        'field' => [
          'id' => 'fastcomments_count',
        ],
      ];
    }
  }

  /**
   * Implements hook_entity_view().
   */
  #[Hook('entity_view')]
  public function entityView(array &$build, EntityInterface $entity, EntityViewDisplayInterface $display, string $view_mode): void {
    if (!$display->getComponent('fastcomments_comment_count')) {
      return;
    }

    if (!$entity instanceof ContentEntityInterface) {
      return;
    }

    $values = FastCommentsItem::getFieldValues($entity);
    if ($values === NULL || $values['status'] !== 1) {
      return;
    }

    $identifier = $values['identifier'];
    if (empty($identifier)) {
      $identifier = 'drupal-' . $entity->getEntityTypeId() . '-' . $entity->id();
    }

    $config = $this->configFactory->get('fastcomments.settings');
    $tenant_id = $config->get('tenant_id');
    if (empty($tenant_id)) {
      return;
    }

    $cdn_url = rtrim($config->get('cdn_url') ?: 'https://cdn.fastcomments.com', '/');

    $build['fastcomments_comment_count'] = [
      '#type' => 'html_tag',
      '#tag' => 'span',
      '#attributes' => [
        'class' => ['fast-comments-count'],
        'data-fast-comments-url-id' => $identifier,
      ],
      '#attached' => [
        'library' => ['fastcomments/comment_count'],
        'drupalSettings' => [
          'fastcomments' => [
            'tenantId' => $tenant_id,
            'cdnUrl' => $cdn_url,
          ],
        ],
      ],
    ];
  }

  /**
   * Implements hook_entity_update().
   */
  #[Hook('entity_update')]
  public function entityUpdate(EntityInterface $entity): void {
    $urlId = $this->getSyncUrlId($entity);
    if ($urlId === NULL || !$entity instanceof ContentEntityInterface) {
      return;
    }

    $data = ['title' => $entity->label()];
    if ($entity->hasLinkTemplate('canonical')) {
      try {
        $data['url'] = $entity->toUrl('canonical', ['absolute' => TRUE])->toString();
      }
      catch (EntityMalformedException $e) {
        // An entity without a usable URL still gets its title synced.
      }
    }

    // Entity saves must never fail because FastComments is unreachable.
    try {
      $page = $this->apiClient->getPageByUrlId($urlId);
      if ($page !== NULL) {
        $this->apiClient->updatePage($page['id'], $data);
      }
    }
    catch (FastCommentsApiException $e) {
      $this->logger->error('Could not sync @type @id to FastComments: @message', [
        '@type' => $entity->getEntityTypeId(),
        '@id' => $entity->id(),
        '@message' => $e->getMessage(),
      ]);
    }
  }

  /**
   * Implements hook_entity_delete().
   */
  #[Hook('entity_delete')]
  public function entityDelete(EntityInterface $entity): void {
    $urlId = $this->getSyncUrlId($entity);
    if ($urlId === NULL) {
      return;
    }

    // Entity deletes must never fail because FastComments is unreachable.
    try {
      $page = $this->apiClient->getPageByUrlId($urlId);
      if ($page !== NULL) {
        $this->apiClient->deletePage($page['id']);
      }
    }
    catch (FastCommentsApiException $e) {
      $this->logger->error('Could not delete @type @id from FastComments: @message', [
        '@type' => $entity->getEntityTypeId(),
        '@id' => $entity->id(),
        '@message' => $e->getMessage(),
      ]);
    }
  }

  /**
   * Implements hook_mail().
   */
  #[Hook('mail')]
  public function mail(string $key, array &$message, array $params): void {
    if ($key === 'new_comment') {
      $message['subject'] = $this->t('New comment on @title', ['@title' => $params['entity_title']]);
      $message['body'][] = $this->t('@name left a comment:', ['@name' => $params['commenter_name']]);
      $message['body'][] = $params['comment_text'];
      if (!empty($params['entity_url'])) {
        $message['body'][] = $this->t('View: @url', ['@url' => $params['entity_url']]);
      }
    }
  }

  /**
   * Returns the FastComments URL ID for an entity that should be synced.
   *
   * @return string|null
   *   The URL ID, or NULL when the entity has no FastComments field or the
   *   API client is not configured.
   */
  private function getSyncUrlId(EntityInterface $entity): ?string {
    if (!$entity instanceof ContentEntityInterface) {
      return NULL;
    }

    $values = FastCommentsItem::getFieldValues($entity);
    if ($values === NULL || !$this->apiClient->isConfigured()) {
      return NULL;
    }

    $identifier = $values['identifier'];
    return $identifier !== '' ? $identifier : 'drupal-' . $entity->getEntityTypeId() . '-' . $entity->id();
  }

}
