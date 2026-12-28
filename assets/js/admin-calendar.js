(function () {
	'use strict';

	var root = document.getElementById('rh-pricing-calendar');
	if (root) {
		initPricingCalendar(root);
	}
	initOccupancyCalendar();

	function initPricingCalendar(root) {

	var i18n = window.rhPricingCal || {};
	var weekdays = i18n.weekdays || ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
	var reserved = {};
	(i18n.reserved || []).forEach(function (date) {
		reserved[date] = true;
	});
	var today = startOfDay(new Date());
	var view = restorePricingView(today);
	var accommodationId = root.getAttribute('data-accommodation') || '';
	var rangeStart = '';
	var rangeEnd = '';
	var selectingEnd = false;
	var startInput = document.querySelector('.rh-form-grid input[name="start_date"]');
	var endInput = document.querySelector('.rh-form-grid input[name="end_date"]');
	var ruleForm = document.getElementById('rh-pricing-rule-form');

	function startOfDay(date) {
		return new Date(date.getFullYear(), date.getMonth(), date.getDate());
	}

	function monthLabel(date) {
		return date.toLocaleString(undefined, { month: 'long', year: 'numeric' });
	}

	function sameDay(a, b) {
		return a.getFullYear() === b.getFullYear() && a.getMonth() === b.getMonth() && a.getDate() === b.getDate();
	}

	function ymd(date) {
		var month = String(date.getMonth() + 1);
		var day = String(date.getDate());
		if (month.length < 2) {
			month = '0' + month;
		}
		if (day.length < 2) {
			day = '0' + day;
		}
		return date.getFullYear() + '-' + month + '-' + day;
	}

	function orderedRange() {
		if (!rangeStart) {
			return { from: '', to: '' };
		}
		if (!rangeEnd) {
			return { from: rangeStart, to: rangeStart };
		}
		return rangeStart <= rangeEnd
			? { from: rangeStart, to: rangeEnd }
			: { from: rangeEnd, to: rangeStart };
	}

	function paintSelection() {
		var range = orderedRange();
		root.querySelectorAll('.rh-pricing-grid td[data-date]').forEach(function (cell) {
			var date = cell.getAttribute('data-date');
			cell.classList.toggle('is-selected', !!(range.from && date >= range.from && date <= range.to));
			cell.classList.toggle('is-range-start', date === range.from);
			cell.classList.toggle('is-range-end', date === range.to);
		});
	}

	function syncInputs() {
		var range = orderedRange();
		if (startInput) {
			startInput.value = range.from;
		}
		if (endInput) {
			endInput.value = rangeEnd ? range.to : '';
			if (range.from) {
				endInput.min = range.from;
			} else {
				endInput.removeAttribute('min');
			}
		}
	}

	function readInputs() {
		rangeStart = startInput && startInput.value ? startInput.value : '';
		rangeEnd = endInput && endInput.value ? endInput.value : '';
		selectingEnd = false;
		paintSelection();
	}

	function fillEndFromStart() {
		if (!startInput || !endInput || !startInput.value) {
			readInputs();
			return;
		}
		endInput.value = startInput.value;
		endInput.min = startInput.value;
		readInputs();
	}

	function selectDate(date) {
		if (!selectingEnd || !rangeStart) {
			rangeStart = date;
			rangeEnd = date;
			selectingEnd = true;
		} else {
			rangeEnd = date;
			selectingEnd = false;
		}
		syncInputs();
		paintSelection();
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
			if (reserved[ymd(date)]) {
				classes.push('is-reserved');
			}
			html += '<td data-date="' + ymd(date) + '"' + (classes.length ? ' class="' + classes.join(' ') + '"' : '') + '><span>' + day + '</span></td>';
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
		html += '<p class="description">' + (i18n.help || 'Click a start date and an end date on the calendar to fill the rule below.') + '</p>';
		root.innerHTML = html;

		root.querySelector('.rh-pricing-prev').addEventListener('click', function () {
			view = new Date(view.getFullYear(), view.getMonth() - 1, 1);
			savePricingView();
			render();
		});
		root.querySelector('.rh-pricing-next').addEventListener('click', function () {
			view = new Date(view.getFullYear(), view.getMonth() + 1, 1);
			savePricingView();
			render();
		});
		root.querySelector('.rh-pricing-today').addEventListener('click', function () {
			view = new Date(today.getFullYear(), today.getMonth(), 1);
			savePricingView();
			render();
		});
		paintSelection();
	}

	root.addEventListener('click', function (ev) {
		var cell = ev.target.closest('td[data-date]');
		if (!cell || !root.contains(cell)) {
			return;
		}
		selectDate(cell.getAttribute('data-date'));
	});

	if (startInput) {
		startInput.addEventListener('change', fillEndFromStart);
		startInput.addEventListener('input', fillEndFromStart);
	}
	if (endInput) {
		endInput.addEventListener('change', readInputs);
		endInput.addEventListener('input', readInputs);
	}

	function syncRangeWeekdays() {
		if (!ruleForm) {
			return;
		}
		var typeSelect = ruleForm.querySelector('select[name="rule_type"]');
		var isRange = !typeSelect || typeSelect.value === 'range';
		ruleForm.querySelectorAll('input[name="days[]"]').forEach(function (input) {
			if (isRange) {
				input.checked = true;
				input.disabled = true;
			} else {
				input.disabled = false;
			}
		});
	}

	if (ruleForm) {
		var typeSelect = ruleForm.querySelector('select[name="rule_type"]');
		if (typeSelect) {
			typeSelect.addEventListener('change', syncRangeWeekdays);
		}
		syncRangeWeekdays();
	}

	function currentScroll() {
		return window.pageYOffset || document.documentElement.scrollTop || 0;
	}

	function pricingViewKey() {
		return 'rhPricingView:' + accommodationId;
	}

	function restorePricingView(fallback) {
		try {
			var raw = sessionStorage.getItem('rhPricingView:' + (root.getAttribute('data-accommodation') || ''));
			if (raw && /^\d{4}-\d{2}$/.test(raw)) {
				var parts = raw.split('-');
				return new Date(parseInt(parts[0], 10), parseInt(parts[1], 10) - 1, 1);
			}
		} catch (e) {}
		return new Date(fallback.getFullYear(), fallback.getMonth(), 1);
	}

	function savePricingView() {
		try {
			sessionStorage.setItem(pricingViewKey(), ymd(view).slice(0, 7));
		} catch (e) {}
	}

	function savePricingScroll() {
		try {
			sessionStorage.setItem('rhPricingScroll', String(currentScroll()));
		} catch (e) {}
	}

	function savePricingPlace() {
		savePricingView();
		savePricingScroll();
	}

	function restorePricingScroll() {
		var raw = null;
		try {
			raw = sessionStorage.getItem('rhPricingScroll');
		} catch (e) {
			return;
		}
		if (null === raw) {
			return;
		}
		var y = parseInt(raw, 10);
		if (isNaN(y)) {
			return;
		}
		window.scrollTo(0, y);
	}

	function clearPricingScroll() {
		try {
			sessionStorage.removeItem('rhPricingScroll');
		} catch (e) {}
	}

	document.querySelectorAll('.rh-pricing-edit').forEach(function (link) {
		link.addEventListener('click', savePricingPlace);
	});
	if (ruleForm) {
		ruleForm.addEventListener('submit', savePricingPlace);
	}
	document.querySelectorAll('.rh-rule-actions form').forEach(function (form) {
		form.addEventListener('submit', savePricingPlace);
	});

	readInputs();
	render();
	restorePricingScroll();
	window.requestAnimationFrame(function () {
		restorePricingScroll();
		clearPricingScroll();
	});
	}

	function initOccupancyCalendar() {
		var cal = document.getElementById('rh-occupancy-calendar');
		var modal = document.getElementById('rh-rate-modal');
		var errorModal = document.getElementById('rh-rate-error-modal');
		var channelModal = document.getElementById('rh-channel-modal');
		if (!cal || !modal) {
			return;
		}

		var cfg = window.rhCalendar || {};
		var scroller = cal.querySelector('.rh-airbnb-scroll');
		var monthLabel = document.querySelector('.rh-calendar-page .rh-cal-month');
		var drag = null;
		var pending = null;
		var scrollRaf = 0;
		var lastX = 0;
		var focusMonth = cal.getAttribute('data-month') || '';

		function money(amount) {
			var value = String(Math.round(Number(amount || 0)));
			return cfg.position === 'after' ? value + (cfg.symbol || '$') : (cfg.symbol || '$') + value;
		}

		function cellsFor(unitId) {
			return Array.prototype.slice.call(cal.querySelectorAll('.rh-airbnb-cell[data-unit="' + unitId + '"]'));
		}

		function cellFromPoint(row, clientX) {
			var cells = row.querySelectorAll('.rh-airbnb-cell');
			var chosen = null;
			for (var i = 0; i < cells.length; i++) {
				var rect = cells[i].getBoundingClientRect();
				if (clientX >= rect.left && clientX <= rect.right) {
					return cells[i];
				}
				if (clientX > rect.right) {
					chosen = cells[i];
				}
				if (!chosen && clientX < rect.left) {
					chosen = cells[i];
				}
			}
			return chosen;
		}

		function clearSelection() {
			cal.querySelectorAll('.rh-airbnb-cell.is-selected').forEach(function (cell) {
				cell.classList.remove('is-selected');
			});
		}

		function paintSelection(unitId, start, end) {
			var from = start < end ? start : end;
			var to = start < end ? end : start;
			clearSelection();
			cellsFor(unitId).forEach(function (cell) {
				var date = cell.getAttribute('data-date');
				if (date >= from && date <= to) {
					cell.classList.add('is-selected');
				}
			});
		}

		function revealCell(cell) {
			if (!cell || !scroller) {
				return;
			}
			var pad = stickyPad();
			var box = cell.getBoundingClientRect();
			var view = scroller.getBoundingClientRect();
			if (box.left < view.left + pad) {
				scroller.scrollLeft -= (view.left + pad - box.left);
			} else if (box.right > view.right) {
				scroller.scrollLeft += (box.right - view.right);
			}
		}

		function stickyPad() {
			var sticky = cal.querySelector('.rh-airbnb-unit') || cal.querySelector('.rh-airbnb-corner');
			return sticky ? sticky.getBoundingClientRect().width : 200;
		}

		function monthStartCell(month) {
			return cal.querySelector('.rh-airbnb-date[data-month="' + month + '"]');
		}

		function shiftMonth(month, delta) {
			var parts = String(month || '').split('-');
			var year = parseInt(parts[0], 10);
			var mon = parseInt(parts[1], 10);
			if (!year || !mon) {
				return '';
			}
			var date = new Date(year, mon - 1 + delta, 1);
			var nextMonth = String(date.getMonth() + 1);
			if (nextMonth.length < 2) {
				nextMonth = '0' + nextMonth;
			}
			return date.getFullYear() + '-' + nextMonth;
		}

		function visibleMonth() {
			if (!scroller) {
				return focusMonth;
			}
			var view = scroller.getBoundingClientRect();
			var x = view.left + stickyPad() + 12;
			var months = cal.querySelectorAll('.rh-airbnb-month[data-month]');
			var chosen = focusMonth;
			for (var i = 0; i < months.length; i++) {
				var rect = months[i].getBoundingClientRect();
				if (rect.left <= x && rect.right > x) {
					return months[i].getAttribute('data-month') || chosen;
				}
				if (rect.left > x) {
					break;
				}
				chosen = months[i].getAttribute('data-month') || chosen;
			}
			return chosen;
		}

		function syncMonthLabel() {
			if (!monthLabel) {
				return;
			}
			var month = visibleMonth();
			var band = month ? cal.querySelector('.rh-airbnb-month[data-month="' + month + '"]') : null;
			if (band && band.getAttribute('data-label')) {
				monthLabel.textContent = band.getAttribute('data-label');
			}
		}

		function scrollToMonth(month) {
			var cell = monthStartCell(month);
			if (!cell || !scroller) {
				return false;
			}
			var view = scroller.getBoundingClientRect();
			var box = cell.getBoundingClientRect();
			scroller.scrollLeft += box.left - (view.left + stickyPad());
			focusMonth = month;
			syncMonthLabel();
			return true;
		}

		function scrollToDate(date) {
			var cell = date ? cal.querySelector('.rh-airbnb-date[data-date="' + date + '"]') : null;
			if (!cell || !scroller) {
				return false;
			}
			var view = scroller.getBoundingClientRect();
			var box = cell.getBoundingClientRect();
			var pad = stickyPad();
			var visible = Math.max(0, view.width - pad);
			var cellCenter = box.left + (box.width / 2);
			var viewCenter = view.left + pad + (visible / 2);
			scroller.scrollLeft += cellCenter - viewCenter;
			focusMonth = String(date).slice(0, 7);
			syncMonthLabel();
			return true;
		}

		function todayDate() {
			var link = document.querySelector('.rh-calendar-page .rh-cal-today');
			return link ? (link.getAttribute('data-date') || '') : '';
		}

		function wantsTodayCenter() {
			try {
				return new URLSearchParams(window.location.search).get('today') === '1';
			} catch (err) {
				return /(?:\?|&)today=1(?:&|$)/.test(window.location.search || '');
			}
		}

		function edgeScroll() {
			if (!drag || !scroller) {
				scrollRaf = 0;
				return;
			}
			var margin = 64;
			var delta = 0;
			if (lastX <= margin) {
				delta = -36;
			} else if (lastX >= window.innerWidth - margin) {
				delta = 36;
			}
			if (delta) {
				var before = scroller.scrollLeft;
				scroller.scrollLeft += delta;
				if (scroller.scrollLeft !== before) {
					updateDrag(lastX);
					syncMonthLabel();
				}
			}
			scrollRaf = window.requestAnimationFrame(edgeScroll);
		}

		function updateDrag(clientX) {
			if (!drag) {
				return;
			}
			var cell = cellFromPoint(drag.row, clientX);
			if (!cell) {
				return;
			}
			drag.end = cell.getAttribute('data-date');
			drag.moved = drag.moved || drag.end !== drag.start;
			paintSelection(drag.unitId, drag.start, drag.end);
			revealCell(cell);
		}

		function showRateError(message) {
			if (!errorModal) {
				window.alert(message);
				return;
			}
			errorModal.querySelector('.rh-error-text').textContent = message;
			errorModal.hidden = false;
		}

		function hideRateError() {
			if (errorModal) {
				errorModal.hidden = true;
			}
		}

		function channelStayFrom(node) {
			if (!node || node.getAttribute('data-channel') !== '1') {
				return null;
			}
			return {
				source: node.getAttribute('data-channel-source') || '',
				label: node.getAttribute('data-channel-label') || '',
				checkIn: node.getAttribute('data-check-in') || '',
				checkOut: node.getAttribute('data-check-out') || '',
				nights: node.getAttribute('data-nights') || '',
				uid: node.getAttribute('data-uid') || ''
			};
		}

		function hideChannelDetails() {
			if (channelModal) {
				channelModal.hidden = true;
			}
		}

		function showChannelDetails(unitName, stay) {
			if (!channelModal || !stay) {
				return;
			}
			clearSelection();
			channelModal.querySelector('.rh-channel-unit').textContent = unitName || '';
			channelModal.querySelector('.rh-channel-source').textContent = stay.source || '';
			channelModal.querySelector('.rh-channel-label').textContent = stay.label || '';
			channelModal.querySelector('.rh-channel-stay').textContent = stay.checkIn && stay.checkOut
				? stay.checkIn + ' → ' + stay.checkOut
				: (stay.checkIn || stay.checkOut || '');
			channelModal.querySelector('.rh-channel-nights').textContent = stay.nights || '';
			var uidRow = channelModal.querySelector('.rh-channel-uid-row');
			var uidValue = channelModal.querySelector('.rh-channel-uid');
			if (uidRow && uidValue) {
				uidValue.textContent = stay.uid || '';
				uidRow.hidden = !stay.uid;
			}
			channelModal.hidden = false;
		}

		function openModal(unitId, unitName, start, end) {
			var from = start < end ? start : end;
			var to = start < end ? end : start;
			var startCell = cal.querySelector('.rh-airbnb-cell[data-unit="' + unitId + '"][data-date="' + from + '"]');
			pending = { unitId: unitId, start: from, end: to };
			modal.hidden = false;
			modal.querySelector('.rh-rate-unit').textContent = unitName;
			modal.querySelector('.rh-rate-range').textContent = from === to ? from : from + ' → ' + to;
			var rawPrice = startCell ? parseFloat(startCell.getAttribute('data-price')) : NaN;
			modal.querySelector('.rh-rate-price').value = isNaN(rawPrice) ? '' : String(Math.round(rawPrice));
			modal.querySelector('.rh-rate-flat-rate').checked = false;
			if (modal.querySelector('.rh-rate-repeat-yearly')) {
				modal.querySelector('.rh-rate-repeat-yearly').checked = true;
			}
			if (modal.querySelector('.rh-rate-priority')) {
				modal.querySelector('.rh-rate-priority').value = '100';
			}
			modal.querySelector('.rh-rate-error').hidden = true;
			modal.querySelector('.rh-rate-price').focus();
		}

		function closeModal() {
			modal.hidden = true;
			pending = null;
			clearSelection();
		}

		function dateCoveredBySaved(date, data) {
			if (!data.repeat_yearly) {
				return date >= data.start_date && date <= data.end_date;
			}
			if (date < data.start_date) {
				return false;
			}
			var nightMd = date.slice(5);
			var startMd = String(data.start_date).slice(5);
			var endMd = String(data.end_date).slice(5);
			if (startMd <= endMd) {
				return nightMd >= startMd && nightMd <= endMd;
			}
			return nightMd >= startMd || nightMd <= endMd;
		}

		function applySaved(data) {
			cellsFor(String(data.unit_id)).forEach(function (cell) {
				var date = cell.getAttribute('data-date');
				if (dateCoveredBySaved(date, data)) {
					cell.setAttribute('data-price', String(data.price));
					var label = cell.querySelector('.rh-airbnb-price');
					if (label) {
						label.textContent = data.formatted || money(data.price);
					}
				}
			});
		}

		cal.addEventListener('pointerdown', function (ev) {
			if (ev.button !== 0) {
				return;
			}
			var row = ev.target.closest('.rh-airbnb-row');
			if (!row || ev.target.closest('.rh-airbnb-unit')) {
				return;
			}
			var cell = ev.target.closest('.rh-airbnb-cell') || cellFromPoint(row, ev.clientX);
			if (!cell) {
				return;
			}
			drag = {
				row: row,
				unitId: row.getAttribute('data-unit'),
				unitName: row.getAttribute('data-unit-name') || '',
				start: cell.getAttribute('data-date'),
				end: cell.getAttribute('data-date'),
				moved: false,
				bar: ev.target.closest('.rh-airbnb-bar')
			};
			lastX = ev.clientX;
			paintSelection(drag.unitId, drag.start, drag.end);
			if (scroller) {
				scroller.setPointerCapture && ev.pointerId != null && cal.setPointerCapture(ev.pointerId);
			}
			if (!scrollRaf) {
				scrollRaf = window.requestAnimationFrame(edgeScroll);
			}
			ev.preventDefault();
		});

		window.addEventListener('pointermove', function (ev) {
			if (!drag) {
				return;
			}
			lastX = ev.clientX;
			updateDrag(ev.clientX);
		});

		window.addEventListener('pointerup', function (ev) {
			if (!drag) {
				return;
			}
			var current = drag;
			drag = null;
			if (scrollRaf) {
				window.cancelAnimationFrame(scrollRaf);
				scrollRaf = 0;
			}
			if (!current.moved && current.bar && current.bar.href) {
				clearSelection();
				window.location.href = current.bar.href;
				return;
			}
			if (!current.moved && current.bar) {
				var channelStay = channelStayFrom(current.bar);
				if (channelStay) {
					showChannelDetails(current.unitName, channelStay);
					ev.preventDefault();
					return;
				}
			}
			openModal(current.unitId, current.unitName, current.start, current.end);
			ev.preventDefault();
		});

		if (scroller) {
			scroller.addEventListener('scroll', syncMonthLabel);
			if (!(wantsTodayCenter() && scrollToDate(todayDate()))) {
				scrollToMonth(focusMonth);
			}
		}

		document.querySelectorAll('.rh-calendar-page .rh-cal-prev, .rh-calendar-page .rh-cal-next, .rh-calendar-page .rh-cal-today').forEach(function (link) {
			link.addEventListener('click', function (ev) {
				if (link.classList.contains('rh-cal-today')) {
					if (scrollToDate(link.getAttribute('data-date') || todayDate())) {
						ev.preventDefault();
					}
					return;
				}
				var target = focusMonth;
				if (link.classList.contains('rh-cal-prev')) {
					target = shiftMonth(visibleMonth(), -1);
				} else if (link.classList.contains('rh-cal-next')) {
					target = shiftMonth(visibleMonth(), 1);
				}
				if (target && scrollToMonth(target)) {
					ev.preventDefault();
				}
			});
		});

		modal.querySelector('.rh-rate-cancel').addEventListener('click', closeModal);
		modal.addEventListener('click', function (ev) {
			if (ev.target === modal) {
				closeModal();
			}
		});
		if (errorModal) {
			errorModal.querySelector('.rh-error-close').addEventListener('click', hideRateError);
			errorModal.addEventListener('click', function (ev) {
				if (ev.target === errorModal) {
					hideRateError();
				}
			});
		}
		if (channelModal) {
			channelModal.querySelector('.rh-channel-close').addEventListener('click', hideChannelDetails);
			channelModal.addEventListener('click', function (ev) {
				if (ev.target === channelModal) {
					hideChannelDetails();
				}
			});
		}
		modal.querySelector('.rh-rate-save').addEventListener('click', function () {
			if (!pending) {
				return;
			}
			var price = Math.round(parseFloat(modal.querySelector('.rh-rate-price').value));
			var error = modal.querySelector('.rh-rate-error');
			if (isNaN(price) || price < 0) {
				error.hidden = false;
				error.textContent = (cfg.i18n && cfg.i18n.price) || 'Enter a rate of 0 or more.';
				return;
			}
			var priorityInput = modal.querySelector('.rh-rate-priority');
			var priority = priorityInput ? parseFloat(priorityInput.value) : 100;
			if (isNaN(priority) || priority < 0 || priority > 100) {
				error.hidden = false;
				error.textContent = (cfg.i18n && cfg.i18n.priority) || 'Enter a priority from 0 to 100 in steps of 10.';
				return;
			}
			priority = Math.max(0, Math.min(100, Math.round(priority / 10) * 10));
			if (priorityInput) {
				priorityInput.value = String(priority);
			}
			var body = new URLSearchParams();
			body.set('action', 'rh_set_calendar_rate');
			body.set('nonce', cfg.nonce || '');
			body.set('unit_id', pending.unitId);
			body.set('start_date', pending.start);
			body.set('end_date', pending.end);
			body.set('price', String(price));
			body.set('flat_rate', modal.querySelector('.rh-rate-flat-rate').checked ? '1' : '0');
			body.set('repeat_yearly', modal.querySelector('.rh-rate-repeat-yearly') && modal.querySelector('.rh-rate-repeat-yearly').checked ? '1' : '0');
			body.set('priority', String(priority));
			fetch(cfg.ajax || window.ajaxurl, {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
				body: body.toString()
			}).then(function (res) {
				return res.json();
			}).then(function (payload) {
				if (!payload || !payload.success) {
					var message = (payload && payload.data && payload.data.message) || ((cfg.i18n && cfg.i18n.saveError) || 'Could not save the rate.');
					throw new Error(message);
				}
				applySaved(payload.data);
				closeModal();
			}).catch(function (err) {
				error.hidden = false;
				error.textContent = err.message;
			});
		});
	}
})();

