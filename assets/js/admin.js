(function ($) {
	'use strict';
	$(function () {
		$('.rh-select-gallery').on('click', function (e) {
			e.preventDefault();
			var button = $(this);
			var input = button.siblings('.rh-gallery-ids');
			var preview = button.closest('.rh-metabox').find('.rh-gallery-preview');
			var selected = (input.val() || '').split(',').filter(Boolean).map(function (id) {
				return parseInt(id, 10);
			});
			var frame = wp.media({
				title: 'Select gallery images',
				multiple: true,
				library: { type: 'image' }
			});
			frame.on('open', function () {
				var selection = frame.state().get('selection');
				selected.forEach(function (id) {
					var att = wp.media.attachment(id);
					att.fetch();
					selection.add(att);
				});
			});
			frame.on('select', function () {
				var ids = [];
				var html = '';
				frame.state().get('selection').each(function (att) {
					ids.push(att.id);
					var url = (att.attributes.sizes && att.attributes.sizes.thumbnail)
						? att.attributes.sizes.thumbnail.url
						: att.attributes.url;
					html += '<img src="' + url + '" alt="" />';
				});
				input.val(ids.join(','));
				preview.html(html);
			});
			frame.open();
		});
	});
})(jQuery);
