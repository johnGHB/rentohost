(function () {
	'use strict';
	var root = document.getElementById('rh-pricing-calendar');
	if (!root) {
		return;
	}
	var now = new Date();
	var y = now.getFullYear();
	var m = now.getMonth();
	var first = new Date(y, m, 1);
	var last = new Date(y, m + 1, 0);
	var html = '<table class="rh-occupancy"><thead><tr>';
	['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'].forEach(function (d) {
		html += '<th>' + d + '</th>';
	});
	html += '</tr></thead><tbody><tr>';
	for (var i = 0; i < first.getDay(); i++) {
		html += '<td></td>';
	}
	for (var d = 1; d <= last.getDate(); d++) {
		if ((first.getDay() + d - 1) % 7 === 0 && d !== 1) {
			html += '</tr><tr>';
		}
		html += '<td>' + d + '</td>';
	}
	html += '</tr></tbody></table>';
	html += '<p class="description">Use the form below to set range and weekday rates. The occupancy screen shows live inventory.</p>';
	root.innerHTML = html;
})();
