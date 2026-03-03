(function (Drupal) {
  'use strict';

  /**
   * Fix the view url ajax
   * 
   * @see https://drupal.stackexchange.com/a/219269
   *
   * @param {Drupal.views.ajaxView } instance
   *   A ajaxView object instance with urls to fix.
   *
   * @returns {Drupal.views.ajaxView}
   *   The fixed ajaxView instance.
   */
  function fixViewsAjaxUrl(instance) {
    let url = instance.element_settings.url;

    // Find if this is a directory view.
    // if (instance.settings.view_name == 'localgov_directory_channel' || instance.settings.view_name == 'recurring_events_search') {
    if (instance.settings.view_name == 'localgov_directory_channel') {

      // Get all exposed filters input element names.
      let fields = [];
      instance.$exposed_form[0].querySelectorAll('[name]').forEach(function(item) {
        fields.push(item.name);
      });

      // Remove element fields from the query string of the url.
      fields.forEach(function(item) { 
        const regex = new RegExp(encodeURI(item) + '=[^&]+&?', 'g');
        url = url.replaceAll(regex, '');
      });

      // Replace the view instance url with the fixed url.
      instance.element_settings.url = url;
      if (instance.exposedFormAjax) {
        instance.exposedFormAjax[0].url = url;
        instance.exposedFormAjax[0].element_settings = instance.element_settings;
        instance.exposedFormAjax[0].options.url = url;
      }
      if (instance.refreshViewAjax) {
        instance.refreshViewAjax.url = url;
        instance.refreshViewAjax.element_settings = instance.element_settings;
        instance.refreshViewAjax.options.url = url;
      }
    }
    return instance;
  }

  Drupal.behaviors['BhccDirectoriesfixViewsAjaxUrls'] = {
    attach: function (context) {

      // Attach this to the document so we only attach our proxy to the 
      // Drupal.views.instances object once.
      const document = once(
        'BhccDirectoriesfixViewsAjaxUrls',
        'body',
        context,
      );

      // Only execute this code block once (only one document).
      document.forEach(function() {

        // Only act if Drupal.views.instances is available.
        // @todo monitor for insertions of the views.instance object itself as
        // it might not always be present.
        if (Drupal.views && Drupal.views.instances) {

          // Save a reference to the original object
          const originalInstances = Drupal.views.instances;

          // Create a proxy around it
          Drupal.views.instances = new Proxy(originalInstances, {
            set(target, prop, value) {
              if (typeof prop === 'string' && prop.startsWith('views_dom_id:')) {
                value = fixViewsAjaxUrl(value);
              }
              target[prop] = value;
              return true;
            }
          });
        }
      });
    }
  };
})(Drupal);
