<?php

namespace Drupal\fastcomments\Plugin\Block;

use Drupal\Core\Block\BlockBase;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Base class for standalone widget blocks (recent comments, top pages).
 *
 * Subclasses name the widget type, the CDN script, and the widget config. The
 * config reaches the browser through drupalSettings and
 * js/fastcomments-simple-widget.js picks the init function from an allowlist.
 */
abstract class FastCommentsSimpleWidgetBlockBase extends BlockBase implements ContainerFactoryPluginInterface {

  /**
   * Constructs a FastCommentsSimpleWidgetBlockBase.
   *
   * @param array<string, mixed> $configuration
   *   The plugin configuration.
   * @param string $plugin_id
   *   The plugin ID.
   * @param mixed $plugin_definition
   *   The plugin definition.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory.
   * @param \Drupal\Core\Language\LanguageManagerInterface $languageManager
   *   The language manager.
   */
  public function __construct(
    array $configuration,
    $plugin_id,
    $plugin_definition,
    protected ConfigFactoryInterface $configFactory,
    protected LanguageManagerInterface $languageManager,
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    return new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get('config.factory'),
      $container->get('language_manager'),
    );
  }

  /**
   * Returns the widget type key used by the JavaScript allowlist.
   */
  abstract protected function getWidgetType(): string;

  /**
   * Returns the CDN script path for this widget, starting with a slash.
   */
  abstract protected function getCdnScriptPath(): string;

  /**
   * Returns widget-specific config merged over tenantId and locale.
   *
   * @return array<string, mixed>
   *   Extra config entries.
   */
  protected function getExtraWidgetConfig(): array {
    return [];
  }

  /**
   * Returns the DOM element ID for this widget instance.
   */
  protected function getWidgetElementId(): string {
    return 'fastcomments-' . str_replace('_', '-', $this->getWidgetType());
  }

  /**
   * {@inheritdoc}
   */
  public function build(): array {
    $config = $this->configFactory->get('fastcomments.settings');
    $tenant_id = $config->get('tenant_id');

    if (empty($tenant_id)) {
      return [];
    }

    $cdn_url = rtrim($config->get('cdn_url') ?: 'https://cdn.fastcomments.com', '/');
    $widget_type = $this->getWidgetType();
    $widget_element_id = $this->getWidgetElementId();

    $widget_config = [
      'tenantId' => $tenant_id,
      'locale' => $this->languageManager->getCurrentLanguage()->getId(),
    ] + $this->getExtraWidgetConfig();

    return [
      '#theme' => 'fastcomments_simple_widget',
      '#widget_element_id' => $widget_element_id,
      '#widget_type' => $widget_type,
      '#attached' => [
        'library' => [
          'fastcomments/styling',
          'fastcomments/simple_widget',
        ],
        'drupalSettings' => [
          'fastcommentsSimpleWidgets' => [
            $widget_element_id => [
              'widgetType' => $widget_type,
              'config' => $widget_config,
            ],
          ],
        ],
        'html_head' => [
          [
            [
              '#type' => 'html_tag',
              '#tag' => 'script',
              '#attributes' => [
                'src' => $cdn_url . $this->getCdnScriptPath(),
              ],
            ],
            'fastcomments_cdn_script_' . $widget_type,
          ],
        ],
      ],
      '#cache' => [
        'contexts' => ['languages:language_interface'],
        'tags' => ['config:fastcomments.settings'],
      ],
    ];
  }

}
