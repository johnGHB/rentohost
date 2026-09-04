(function (blocks, element, i18n) {
	'use strict';
	var el = element.createElement;
	var __ = i18n.__;

	blocks.registerBlockType('rentohost/search-wizard', {
		apiVersion: 3,
		title: __('RentoHost Search Wizard', 'rentohost'),
		icon: 'calendar-alt',
		category: 'widgets',
		description: __('Date, occupancy, and booking checkout wizard.', 'rentohost'),
		edit: function () {
			return el('div', { className: 'rh-block-preview' }, __('RentoHost Search Wizard — guests will see the booking form on the front end.', 'rentohost'));
		},
		save: function () {
			return null;
		}
	});

	blocks.registerBlockType('rentohost/confirmation', {
		apiVersion: 3,
		title: __('RentoHost Confirmation', 'rentohost'),
		icon: 'yes-alt',
		category: 'widgets',
		description: __('Reservation lookup and payment return page.', 'rentohost'),
		edit: function () {
			return el('div', { className: 'rh-block-preview' }, __('RentoHost confirmation lookup.', 'rentohost'));
		},
		save: function () {
			return null;
		}
	});
})(window.wp.blocks, window.wp.element, window.wp.i18n);
