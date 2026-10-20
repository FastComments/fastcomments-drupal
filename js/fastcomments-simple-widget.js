/**
 * @file
 * Initializes standalone FastComments widgets (recent comments, top pages).
 *
 * Config is passed via drupalSettings.fastcommentsSimpleWidgets keyed by
 * element ID. The CDN script for each widget is attached server-side.
 */
(function (Drupal, drupalSettings, once) {
  /**
   * Allowlist of widget types to the global init function the CDN exposes.
   */
  const INIT_FUNCTIONS = {
    recent_comments: 'FastCommentsRecentCommentsV2',
    recent_discussions: 'FastCommentsRecentDiscussionsV2',
    top_pages: 'FastCommentsTopPagesV2',
  };

  function initWidget(element, instance) {
    const fnName = INIT_FUNCTIONS[instance.widgetType];
    if (!fnName) {
      return;
    }
    let attempts = 0;
    function tryInit() {
      const init = window[fnName];
      if (typeof init === 'function') {
        init(element, instance.config);
      } else if (++attempts < 200) {
        setTimeout(tryInit, attempts < 50 ? 50 : 500);
      }
    }
    tryInit();
  }

  Drupal.behaviors.fastcommentsSimpleWidget = {
    attach(context, settings) {
      const widgets = settings.fastcommentsSimpleWidgets;
      if (!widgets) {
        return;
      }
      Object.keys(widgets).forEach((elementId) => {
        const element = document.getElementById(elementId);
        if (!element) {
          return;
        }
        once('fastcomments-simple-widget', element).forEach((el) => {
          initWidget(el, widgets[elementId]);
        });
      });
    },
  };
})(Drupal, drupalSettings, once);
