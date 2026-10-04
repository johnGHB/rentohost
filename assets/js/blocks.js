(function (blocks, element, i18n) {
	'use strict';
	var el = element.createElement;
	var __ = i18n.__;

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
})(window.wp.blocks, window.wp.element, window.wp.i18n);
