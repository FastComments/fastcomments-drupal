<?php

namespace Drupal\fastcomments\Plugin\Block;

use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Provides a FastComments Top Pages block.
 */
#[Block(
  id: 'fastcomments_top_pages',
  admin_label: new TranslatableMarkup('FastComments Top Pages'),
  category: new TranslatableMarkup('FastComments'),
)]
class FastCommentsTopPagesBlock extends FastCommentsSimpleWidgetBlockBase {

  /**
   * {@inheritdoc}
   */
  protected function getWidgetType(): string {
    return 'top_pages';
  }

  /**
   * {@inheritdoc}
   */
  protected function getCdnScriptPath(): string {
    return '/js/widget-top-pages-v2.min.js';
  }

}
