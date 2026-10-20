<?php

namespace Drupal\fastcomments\Plugin\Block;

use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Provides a FastComments Recent Discussions block.
 */
#[Block(
  id: 'fastcomments_recent_discussions',
  admin_label: new TranslatableMarkup('FastComments Recent Discussions'),
  category: new TranslatableMarkup('FastComments'),
)]
class FastCommentsRecentDiscussionsBlock extends FastCommentsSimpleWidgetBlockBase {

  /**
   * {@inheritdoc}
   */
  public function defaultConfiguration(): array {
    return ['count' => 20];
  }

  /**
   * {@inheritdoc}
   */
  public function blockForm($form, FormStateInterface $form_state): array {
    $form['count'] = [
      '#type' => 'number',
      '#title' => $this->t('Number of discussions'),
      '#default_value' => $this->configuration['count'] ?? 20,
      '#min' => 1,
      '#max' => 50,
    ];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function blockSubmit($form, FormStateInterface $form_state): void {
    $this->configuration['count'] = $form_state->getValue('count');
  }

  /**
   * {@inheritdoc}
   */
  protected function getWidgetType(): string {
    return 'recent_discussions';
  }

  /**
   * {@inheritdoc}
   */
  protected function getCdnScriptPath(): string {
    return '/js/widget-recent-discussions-v2.min.js';
  }

  /**
   * {@inheritdoc}
   */
  protected function getExtraWidgetConfig(): array {
    return ['count' => (int) ($this->configuration['count'] ?? 20)];
  }

  /**
   * {@inheritdoc}
   */
  protected function getWidgetElementId(): string {
    return 'fastcomments-recent-discussions-' . md5((string) ($this->configuration['count'] ?? 20));
  }

}
