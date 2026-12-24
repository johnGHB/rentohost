(function () {
	'use strict';

	var root = document.getElementById('rh-pricing-calendar');
	if (!root) {
		return;
	}

	var i18n = window.rhPricingCal || {};
	var weekdays = i18n.weekdays || ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
	var today = startOfDay(new Date());
	var view = new Date(today.getFullYear(), today.getMonth(), 1);

	function startOfDay(date) {
		return new Date(date.getFullYear(), date.getMonth(), date.getDate());
	}

	function monthLabel(date) {
		return date.toLocaleString(undefined, { month: 'long', year: 'numeric' });
	}

	function sameDay(a, b) {
		return a.getFullYear() === b.getFullYear() && a.getMonth() === b.getMonth() && a.getDate() === b.getDate();
	}

	function renderMonth(year, month) {
		var first = new Date(year, month, 1);
		var days = new Date(year, month + 1, 0).getDate();
		var html = '<section class="rh-pricing-month">';
		html += '<h2>' + monthLabel(first) + '</h2>';
		html += '<table class="rh-pricing-grid"><thead><tr>';
		weekdays.forEach(function (day) {
			html += '<th scope="col">' + day + '</th>';
		});
		html += '</tr></thead><tbody><tr>';

		var cell = 0;
		for (var pad = 0; pad < first.getDay(); pad++) {
			html += '<td class="is-empty"></td>';
			cell++;
		}

		for (var day = 1; day <= days; day++) {
			if (cell > 0 && cell % 7 === 0) {
				html += '</tr><tr>';
			}
			var date = new Date(year, month, day);
			var classes = [];
			if (sameDay(date, today)) {
				classes.push('is-today');
			}
			if (date.getDay() === 0 || date.getDay() === 6) {
				classes.push('is-weekend');
			}
			html += '<td' + (classes.length ? ' class="' + classes.join(' ') + '"' : '') + '><span>' + day + '</span></td>';
			cell++;
		}

		while (cell % 7 !== 0) {
			html += '<td class="is-empty"></td>';
			cell++;
		}

		html += '</tr></tbody></table></section>';
		return html;
	}

	function render() {
		var next = new Date(view.getFullYear(), view.getMonth() + 1, 1);
		var html = '<div class="rh-cal-toolbar">';
		html += '<button type="button" class="button rh-pricing-prev" aria-label="' + (i18n.prev || 'Previous month') + '">&larr;</button>';
		html += '<strong class="rh-cal-month">' + monthLabel(view) + ' – ' + monthLabel(next) + '</strong>';
		html += '<button type="button" class="button rh-pricing-next" aria-label="' + (i18n.next || 'Next month') + '">&rarr;</button>';
		html += '<button type="button" class="button rh-pricing-today">' + (i18n.today || 'Today') + '</button>';
		html += '</div>';
		html += '<div class="rh-pricing-months">';
		html += renderMonth(view.getFullYear(), view.getMonth());
		html += renderMonth(next.getFullYear(), next.getMonth());
		html += '</div>';
		html += '<p class="description">' + (i18n.help || 'Use the form below to set range and weekday rates. The Calendar screen shows live inventory.') + '</p>';
		root.innerHTML = html;

		root.querySelector('.rh-pricing-prev').addEventListener('click', function () {
			view = new Date(view.getFullYear(), view.getMonth() - 1, 1);
			render();
		});
		root.querySelector('.rh-pricing-next').addEventListener('click', function () {
			view = new Date(view.getFullYear(), view.getMonth() + 1, 1);
			render();
		});
		root.querySelector('.rh-pricing-today').addEventListener('click', function () {
			view = new Date(today.getFullYear(), today.getMonth(), 1);
			render();
		});
	}

	render();
})();
