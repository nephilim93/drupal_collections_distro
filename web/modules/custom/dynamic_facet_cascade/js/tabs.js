(function ($, Drupal, once) {
  Drupal.behaviors.dfcTabs = {
    attach: function (context, settings) {
      once('dfc-tabs', '.dfc-tabs-wrapper', context).forEach(function (wrapper) {
        var $wrapper = $(wrapper);
        var $tabs = $wrapper.find('.dfc-tab');
        var $panes = $wrapper.find('.dfc-tab-pane');
        var $hiddenInput = $wrapper.find('.dfc-active-tab-input');

        $tabs.on('click', function (e) {
          e.preventDefault();
          var $clickedTab = $(this);
          var targetPane = $clickedTab.data('tab-target');

          // Toggle active class on tabs
          $tabs.removeClass('active').attr('aria-selected', 'false');
          $clickedTab.addClass('active').attr('aria-selected', 'true');

          // Toggle visibility on panes
          $panes.hide().removeClass('active');
          var $activePane = $wrapper.find('[data-tab-pane="' + targetPane + '"]');
          $activePane.show().addClass('active');

          // Sync value with the hidden tracking element
          $hiddenInput.val(targetPane);
        });

        // Set initial state from existing input value or first tab
        var activeTab = $hiddenInput.val() || $tabs.first().data('tab-target');
        if (activeTab) {
          $wrapper.find('.dfc-tab[data-tab-target="' + activeTab + '"]').trigger('click');
        }
      });
    }
  };
})(jQuery, Drupal, once);
