(function (blocks, element, blockEditor, components, i18n) {
	'use strict';
	var el = element.createElement;
	var __ = i18n.__;
	var MediaUpload = blockEditor.MediaUpload;
	var MediaUploadCheck = blockEditor.MediaUploadCheck;
	var RichText = blockEditor.RichText;
	var InspectorControls = blockEditor.InspectorControls;
	var useBlockProps = blockEditor.useBlockProps;
	var Button = components.Button;
	var PanelBody = components.PanelBody;
	var TextControl = components.TextControl;

	blocks.registerBlockType('rentbyhosting/search-wizard', {
		apiVersion: 3,
		title: __('RentByHosting Search Wizard', 'rentbyhosting'),
		icon: 'calendar-alt',
		category: 'widgets',
		description: __('Date, occupancy, and booking checkout wizard.', 'rentbyhosting'),
		edit: function () {
			return el('div', { className: 'rh-block-preview' }, __('RentByHosting Search Wizard — guests will see the booking form on the front end.', 'rentbyhosting'));
		},
		save: function () {
			return null;
		}
	});

	blocks.registerBlockType('rentbyhosting/confirmation', {
		apiVersion: 3,
		title: __('RentByHosting Confirmation', 'rentbyhosting'),
		icon: 'yes-alt',
		category: 'widgets',
		description: __('Reservation lookup and payment return page.', 'rentbyhosting'),
		edit: function () {
			return el('div', { className: 'rh-block-preview' }, __('RentByHosting confirmation lookup.', 'rentbyhosting'));
		},
		save: function () {
			return null;
		}
	});

	function mediaTextEdit(layout) {
		return function (props) {
			var attributes = props.attributes;
			var setAttributes = props.setAttributes;
			var blockProps = useBlockProps({ className: 'rh-media-text-editor' });
			var imageUrl = attributes.url || '';
			var copy = el(RichText, {
				tagName: 'div',
				className: 'rh-media-text-copy',
				value: attributes.text || '',
				placeholder: __('Write text…', 'rentbyhosting'),
				onChange: function (value) {
					setAttributes({ text: value });
				}
			});
			var figure = el(
				'figure',
				{ className: 'rh-media-text-image' },
				imageUrl
					? el('img', { src: imageUrl, alt: attributes.alt || '' })
					: el('div', { className: 'rh-media-text-placeholder' }, __('Select an image from the media library.', 'rentbyhosting'))
			);
			var columns = 'image-text' === layout ? [figure, copy] : [copy, figure];

			return el(
				'div',
				blockProps,
				el(
					InspectorControls,
					{},
					el(
						PanelBody,
						{ title: __('Image', 'rentbyhosting') },
						el(TextControl, {
							label: __('Alt text', 'rentbyhosting'),
							value: attributes.alt || '',
							onChange: function (value) {
								setAttributes({ alt: value });
							}
						})
					)
				),
				el(
					'div',
					{ className: 'rh-media-text-actions' },
					el(
						MediaUploadCheck,
						{},
						el(MediaUpload, {
							onSelect: function (media) {
								setAttributes({
									id: media.id || 0,
									url: media.url || '',
									alt: media.alt || attributes.alt || ''
								});
							},
							allowedTypes: ['image'],
							value: attributes.id || 0,
							render: function (obj) {
								return el(
									Button,
									{
										variant: imageUrl ? 'secondary' : 'primary',
										onClick: obj.open
									},
									imageUrl ? __('Replace image', 'rentbyhosting') : __('Select image', 'rentbyhosting')
								);
							}
						})
					),
					imageUrl
						? el(
							Button,
							{
								variant: 'link',
								isDestructive: true,
								onClick: function () {
									setAttributes({ id: 0, url: '', alt: '' });
								}
							},
							__('Remove image', 'rentbyhosting')
						)
						: null
				),
				el(
					'div',
					{ className: 'rh-app rh-media-text rh-media-text-' + layout },
					columns
				)
			);
		};
	}

	var mediaTextAttributes = {
		id: { type: 'number', default: 0 },
		url: { type: 'string', default: '' },
		alt: { type: 'string', default: '' },
		text: { type: 'string', default: '' }
	};

	blocks.registerBlockType('rentbyhosting/text-image', {
		apiVersion: 3,
		title: __('Text + Image', 'rentbyhosting'),
		icon: 'align-pull-left',
		category: 'widgets',
		description: __('Text on the left and an image on the right. Select the image from the media library. Same layout as [rbh_text_image].', 'rentbyhosting'),
		attributes: mediaTextAttributes,
		edit: mediaTextEdit('text-image'),
		save: function () {
			return null;
		}
	});

	blocks.registerBlockType('rentbyhosting/image-text', {
		apiVersion: 3,
		title: __('Image + Text', 'rentbyhosting'),
		icon: 'align-pull-right',
		category: 'widgets',
		description: __('Image on the left and text on the right. Select the image from the media library. Same layout as [rbh_image_text].', 'rentbyhosting'),
		attributes: mediaTextAttributes,
		edit: mediaTextEdit('image-text'),
		save: function () {
			return null;
		}
	});
})(window.wp.blocks, window.wp.element, window.wp.blockEditor, window.wp.components, window.wp.i18n);
