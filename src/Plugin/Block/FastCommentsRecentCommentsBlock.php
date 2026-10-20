<?php

namespace Drupal\fastcomments\Plugin\Block;

use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Provides a FastComments Recent Comments block.
 */
#[Block(
  id: 'fastcomments_recent_comments',
  admin_label: new TranslatableMarkup('FastComments Recent Comments'),
  category: new TranslatableMarkup('FastComments'),
)]
class FastCommentsRecentCommentsBlock extends FastCommentsSimpleWidgetBlockBase {

  /**
   * {@inheritdoc}
   */
  public function defaultConfiguration(): array {
    return ['count' => 5];
  }

  /**
   * {@inheritdoc}
   */
  public function blockForm($form, FormStateInterface $form_state): array {
    $form['count'] = [
      '#type' => 'number',
      '#title' => $this->t('Number of comments'),
      '#default_value' => $this->configuration['count'] ?? 5,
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
    return 'recent_comments';
  }

  /**
   * {@inheritdoc}
   */
  protected function getCdnScriptPath(): string {
    return '/js/widget-recent-comments-v2.min.js';
  }

  /**
   * {@inheritdoc}
   */
  protected function getExtraWidgetConfig(): array {
    return ['count' => (int) ($this->configuration['count'] ?? 5)];
  }

  /**
   * {@inheritdoc}
   */
  protected function getWidgetElementId(): string {
    return 'fastcomments-recent-comments-' . md5((string) ($this->configuration['count'] ?? 5));
  }

}
