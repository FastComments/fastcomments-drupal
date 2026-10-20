<?php

namespace Drupal\Tests\fastcomments\Kernel;

use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the standalone widget blocks render without inline scripts.
 *
 * @group fastcomments
 */
#[RunTestsInSeparateProcesses]
class FastCommentsSimpleWidgetBlockTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'field', 'fastcomments'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installConfig(['system', 'fastcomments']);
    $this->config('fastcomments.settings')->set('tenant_id', 'tenant-1')->save();
  }

  /**
   * Builds a block plugin and returns its render array.
   *
   * @param string $pluginId
   *   The block plugin ID.
   * @param array<string, mixed> $configuration
   *   Block configuration.
   */
  protected function buildBlock(string $pluginId, array $configuration = []): array {
    return $this->container->get('plugin.manager.block')->createInstance($pluginId, $configuration)->build();
  }

  /**
   * Config travels via drupalSettings and the template has no inline script.
   */
  public function testRecentCommentsBlock(): void {
    $build = $this->buildBlock('fastcomments_recent_comments', ['count' => 7]);

    $this->assertSame('fastcomments_simple_widget', $build['#theme']);
    $this->assertSame('recent_comments', $build['#widget_type']);
    $this->assertContains('fastcomments/simple_widget', $build['#attached']['library']);

    $settings = $build['#attached']['drupalSettings']['fastcommentsSimpleWidgets'];
    $instance = $settings[$build['#widget_element_id']];
    $this->assertSame('recent_comments', $instance['widgetType']);
    $this->assertSame('tenant-1', $instance['config']['tenantId']);
    $this->assertSame(7, $instance['config']['count']);
    $this->assertSame('en', $instance['config']['locale']);

    $this->assertSame('https://cdn.fastcomments.com/js/widget-recent-comments-v2.min.js', $build['#attached']['html_head'][0][0]['#attributes']['src']);

    $html = (string) $this->container->get('renderer')->renderRoot($build);
    $this->assertStringContainsString('data-fastcomments-simple-widget="recent_comments"', $html);
    $this->assertStringContainsString('id="' . $build['#widget_element_id'] . '"', $html);
    $this->assertStringNotContainsString('<script', $html);
  }

  /**
   * Each block type maps to its own CDN script and element ID.
   */
  public function testBlockTypesAreDistinct(): void {
    $topPages = $this->buildBlock('fastcomments_top_pages');
    $discussions = $this->buildBlock('fastcomments_recent_discussions');

    $this->assertSame('top_pages', $topPages['#widget_type']);
    $this->assertSame('fastcomments-top-pages', $topPages['#widget_element_id']);
    $this->assertStringEndsWith('/js/widget-top-pages-v2.min.js', $topPages['#attached']['html_head'][0][0]['#attributes']['src']);
    $this->assertArrayNotHasKey('count', $topPages['#attached']['drupalSettings']['fastcommentsSimpleWidgets']['fastcomments-top-pages']['config']);

    $this->assertSame('recent_discussions', $discussions['#widget_type']);
    $this->assertStringEndsWith('/js/widget-recent-discussions-v2.min.js', $discussions['#attached']['html_head'][0][0]['#attributes']['src']);
    $this->assertSame(20, $discussions['#attached']['drupalSettings']['fastcommentsSimpleWidgets'][$discussions['#widget_element_id']]['config']['count']);
    $this->assertNotSame($topPages['#widget_element_id'], $discussions['#widget_element_id']);
  }

  /**
   * Blocks render nothing until a tenant ID is configured.
   */
  public function testBlocksAreEmptyWithoutTenant(): void {
    $this->config('fastcomments.settings')->set('tenant_id', '')->save();

    $this->assertSame([], $this->buildBlock('fastcomments_top_pages'));
    $this->assertSame([], $this->buildBlock('fastcomments_recent_comments'));
  }

}
