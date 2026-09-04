(function ($) {
	'use strict';
	$(function () {
		$('.rh-select-gallery').on('click', function (e) {
			e.preventDefault();
			var input = $(this).siblings('.rh-gallery-ids');
			var frame = wp.media({
				title: 'Select gallery images',
				multiple: true,
				library: { type: 'image' }
			});
			frame.on('select', function () {
				var ids = frame.state().get('selection').map(function (att) {
					return att.id;
				});
				input.val(ids.join(','));
			});
			frame.open();
		});
	});
})(jQuery);
