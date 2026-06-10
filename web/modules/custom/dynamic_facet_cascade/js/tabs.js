/**
 * @file
 * Tab switching behavior for the Dynamic Facet Cascade block.
 */

(($, Drupal, once) => {
  Drupal.behaviors.dfcTabs = {
    attach(context) {
      once('dfc-tabs', '.dfc-tabs-wrapper', context).forEach((wrapper) => {
        const $wrapper = $(wrapper);
        const $tabs = $wrapper.find('.dfc-tab');
        const $panes = $wrapper.find('.dfc-tab-pane');
        const hiddenInput = wrapper.querySelector('.dfc-active-tab-input');

        $tabs.on('click', (e) => {
          e.preventDefault();
          const $clickedTab = $(e.currentTarget);
          const targetPane = $clickedTab.data('tab-target');

          // Toggle active class on tabs.
          $tabs.removeClass('active').attr('aria-selected', 'false');
          $clickedTab.addClass('active').attr('aria-selected', 'true');

          // Toggle visibility on panes.
          $panes.hide().removeClass('active');
          const $activePane = $wrapper.find(`[data-tab-pane="${targetPane}"]`);
          $activePane.show().addClass('active');

          // Sync value with the hidden tracking element.
          if (hiddenInput) {
            hiddenInput.value = targetPane;
          }
        });

        // Set initial state from existing input value or first tab.
        const activeTab =
          (hiddenInput && hiddenInput.value) ||
          $tabs.first().data('tab-target');
        if (activeTab) {
          $wrapper
            .find(`.dfc-tab[data-tab-target="${activeTab}"]`)
            .trigger('click');
        }
      });
    },
  };
})(jQuery, Drupal, once);
