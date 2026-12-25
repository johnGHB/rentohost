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

		$(document).on('click', '.rh-insert-text-image, .rh-insert-image-text', function (e) {
			e.preventDefault();
			if (typeof wp === 'undefined' || !wp.media) {
				return;
			}
			var tag = $(this).hasClass('rh-insert-text-image') ? 'rbh_text_image' : 'rbh_image_text';
			var frame = wp.media({
				title: 'Select image',
				button: { text: 'Use this image' },
				multiple: false,
				library: { type: 'image' }
			});
			frame.on('select', function () {
				var att = frame.state().get('selection').first().toJSON();
				var alt = String(att.alt || '').replace(/"/g, '');
				var shortcode = '[' + tag + ' id="' + att.id + '"' + (alt ? ' alt="' + alt + '"' : '') + ']Enter text here[/' + tag + ']';
				if (wp.media.editor && typeof wp.media.editor.insert === 'function') {
					wp.media.editor.insert(shortcode);
				} else if (typeof window.send_to_editor === 'function') {
					window.send_to_editor(shortcode);
				}
			});
			frame.open();
		});

		var rules = document.getElementById('rh-cancel-rules');
		var addRule = document.getElementById('rh-add-cancel-rule');
		var template = document.getElementById('rh-cancel-rule-template');
		if (rules && addRule && template) {
			var nextIndex = rules.querySelectorAll('.rh-cancel-rule').length;
			addRule.addEventListener('click', function () {
				var html = template.innerHTML.replace(/__i__/g, String(nextIndex));
				nextIndex += 1;
				rules.insertAdjacentHTML('beforeend', html);
			});
			rules.addEventListener('click', function (event) {
				var button = event.target.closest('.rh-remove-cancel-rule');
				if (!button) {
					return;
				}
				var row = button.closest('.rh-cancel-rule');
				if (row) {
					row.remove();
				}
			});
		}
	});
})(jQuery);
