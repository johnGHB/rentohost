(function () {
	'use strict';

	function start() {
	var cal = document.getElementById('rh-month-calendar');
	if (!cal) {
		return;
	}

	var cfg = window.rhCalendar || {};
	var panelPrice = document.querySelector('.rh-month-cal-price');
	var selectedLabel = document.querySelector('.rh-month-cal-selected');
	var error = document.querySelector('.rh-month-cal-error');
	var submit = document.querySelector('.rh-month-cal-submit');
	var clear = document.querySelector('.rh-month-cal-clear');
	var overrideWrap = document.querySelector('.rh-month-cal-override');
	var overrideToggle = document.querySelector('.rh-month-cal-override-toggle');
	var monthLabel = document.querySelector('.rh-month-calendar-page .rh-cal-month');
	var channelModal = document.getElementById('rh-channel-modal');
	var importButton = document.getElementById('rh-month-cal-import');
	var importModal = document.getElementById('rh-month-cal-import-modal');
	var importCancel = document.getElementById('rh-month-cal-import-cancel');
	var selected = [];
	var anchor = '';
	var unitId = cal.getAttribute('data-unit') || '';
	var unitName = '';
	var unitSelect = document.querySelector('.rh-month-cal-unit select');
	if (unitSelect && unitSelect.options[unitSelect.selectedIndex]) {
		unitName = unitSelect.options[unitSelect.selectedIndex].text;
	}

	function money(amount) {
		var value = String(Math.round(Number(amount || 0)));
		return cfg.position === 'after' ? value + (cfg.symbol || '$') : (cfg.symbol || '$') + value;
	}

	function days() {
		return Array.prototype.slice.call(cal.querySelectorAll('.rh-month-day[data-date]'));
	}

	function datesBetween(start, end) {
		var from = start < end ? start : end;
		var to = start < end ? end : start;
		return days().map(function (day) {
			return day.getAttribute('data-date');
		}).filter(function (date) {
			return date >= from && date <= to;
		});
	}

	function paint() {
		days().forEach(function (day) {
			day.classList.toggle('is-selected', selected.indexOf(day.getAttribute('data-date')) !== -1);
		});
		if (selectedLabel) {
			if (!selected.length) {
				selectedLabel.textContent = (cfg.i18n && cfg.i18n.select) || 'Select one or more dates on the calendar.';
			} else if (selected.length === 1) {
				selectedLabel.textContent = selected[0];
			} else if (isContiguous(selected)) {
				selectedLabel.textContent = selected[0] + ' → ' + selected[selected.length - 1] + ' (' + selected.length + ' dates)';
			} else {
				selectedLabel.textContent = selected.length + ' dates selected';
			}
		}
		syncOverrideToggle();
	}

	function selectedGapDays() {
		return selected.map(function (date) {
			return cal.querySelector('.rh-month-day[data-date="' + date + '"]');
		}).filter(function (day) {
			return day && day.getAttribute('data-short-gap') === '1';
		});
	}

	function syncOverrideToggle() {
		if (!overrideWrap || !overrideToggle) {
			return;
		}
		var gaps = selectedGapDays();
		if (!gaps.length) {
			overrideWrap.hidden = true;
			overrideToggle.setAttribute('aria-pressed', 'false');
			return;
		}
		var allOn = gaps.every(function (day) {
			return day.getAttribute('data-override') === '1';
		});
		overrideWrap.hidden = false;
		overrideToggle.setAttribute('aria-pressed', allOn ? 'true' : 'false');
	}

	function setGapOverrideLabel(day, enabled) {
		if (!day) {
			return;
		}
		day.setAttribute('data-override', enabled ? '1' : '0');
		day.classList.toggle('is-gap-override', enabled);
		var label = day.querySelector('.rh-month-override');
		if (enabled) {
			if (!label) {
				label = document.createElement('span');
				label.className = 'rh-month-override';
				label.textContent = 'Override Gap Day';
				var price = day.querySelector('.rh-month-price');
				if (price && price.nextSibling) {
					day.insertBefore(label, price.nextSibling);
				} else {
					day.appendChild(label);
				}
			}
			return;
		}
		if (label) {
			label.remove();
		}
	}

	function isContiguous(dates) {
		if (dates.length < 2) {
			return true;
		}
		var ordered = dates.slice().sort();
		var cursor = new Date(ordered[0] + 'T12:00:00');
		for (var i = 1; i < ordered.length; i++) {
			cursor.setDate(cursor.getDate() + 1);
			var next = cursor.getFullYear() + '-' + String(cursor.getMonth() + 1).padStart(2, '0') + '-' + String(cursor.getDate()).padStart(2, '0');
			if (next !== ordered[i]) {
				return false;
			}
		}
		return true;
	}

	function fillPrice() {
		if (!panelPrice || !selected.length || panelPrice.value !== '') {
			return;
		}
		var first = cal.querySelector('.rh-month-day[data-date="' + selected[0] + '"]');
		var raw = first ? parseFloat(first.getAttribute('data-price')) : NaN;
		panelPrice.value = isNaN(raw) ? '' : String(Math.round(raw));
	}

	function selectDates(dates, nextAnchor) {
		selected = dates.slice().sort();
		anchor = nextAnchor || selected[0] || '';
		paint();
		fillPrice();
		if (error) {
			error.hidden = true;
		}
	}

	function monthSection(month) {
		return cal.querySelector('.rh-month-cal-month[data-month="' + month + '"]');
	}

	function monthsPerRow() {
		if ((cal.getAttribute('data-view') || 'month') !== 'year') {
			return 1;
		}
		var cols = window.getComputedStyle(cal).gridTemplateColumns;
		if (!cols || cols === 'none') {
			return 1;
		}
		return Math.max(1, cols.split(' ').filter(Boolean).length);
	}

	function rowAnchor(month) {
		var sections = Array.prototype.slice.call(cal.querySelectorAll('.rh-month-cal-month'));
		var index = -1;
		for (var i = 0; i < sections.length; i++) {
			if (sections[i].getAttribute('data-month') === month) {
				index = i;
				break;
			}
		}
		if (index < 0) {
			return monthSection(month);
		}
		var per = monthsPerRow();
		return sections[Math.floor(index / per) * per] || sections[index];
	}

	function scrollWithinCalendar(el, align, smooth) {
		if (!el) {
			return;
		}
		var calRect = cal.getBoundingClientRect();
		var elRect = el.getBoundingClientRect();
		var next = cal.scrollTop + (elRect.top - calRect.top);
		if (align === 'center') {
			next -= (cal.clientHeight - elRect.height) / 2;
		}
		next = Math.max(0, next);
		if (smooth) {
			cal.scrollTo({ top: next, behavior: 'smooth' });
		} else {
			cal.scrollTop = next;
		}
	}

	function scrollToMonth(month, smooth) {
		var section = rowAnchor(month);
		var labeled = monthSection(month) || section;
		if (!section) {
			return false;
		}
		scrollWithinCalendar(section, 'start', smooth !== false);
		if (monthLabel) {
			monthLabel.textContent = labeled.getAttribute('data-label') || monthLabel.textContent;
		}
		return true;
	}

	function visibleMonth() {
		var sections = cal.querySelectorAll('.rh-month-cal-month');
		var top = cal.getBoundingClientRect().top + 12;
		var current = cal.getAttribute('data-month') || '';
		for (var i = 0; i < sections.length; i++) {
			if (sections[i].getBoundingClientRect().bottom > top) {
				current = sections[i].getAttribute('data-month') || current;
				break;
			}
		}
		return current;
	}

	function shiftMonth(month, delta) {
		var parts = String(month || '').split('-');
		var year = parseInt(parts[0], 10);
		var mon = parseInt(parts[1], 10);
		if (isNaN(year) || isNaN(mon)) {
			return '';
		}
		mon += delta;
		while (mon < 1) {
			mon += 12;
			year -= 1;
		}
		while (mon > 12) {
			mon -= 12;
			year += 1;
		}
		return year + '-' + String(mon).padStart(2, '0');
	}

	function channelStayFrom(day) {
		if (!day || day.getAttribute('data-channel') !== '1') {
			return null;
		}
		return {
			source: day.getAttribute('data-channel-source') || '',
			label: day.getAttribute('data-channel-label') || '',
			checkIn: day.getAttribute('data-check-in') || '',
			checkOut: day.getAttribute('data-check-out') || '',
			nights: day.getAttribute('data-nights') || '',
			uid: day.getAttribute('data-uid') || ''
		};
	}

	function showChannelDetails(stay) {
		if (!channelModal || !stay) {
			return;
		}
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

	function hideChannelDetails() {
		if (channelModal) {
			channelModal.hidden = true;
		}
	}

	cal.addEventListener('click', function (ev) {
		var day = ev.target.closest('.rh-month-day[data-date]');
		if (!day) {
			return;
		}
		var date = day.getAttribute('data-date');
		if (ev.target.closest('.rh-month-feed') && day.getAttribute('data-channel') === '1') {
			showChannelDetails(channelStayFrom(day));
			return;
		}
		if (ev.shiftKey && anchor) {
			var merged = selected.slice();
			datesBetween(anchor, date).forEach(function (item) {
				if (merged.indexOf(item) === -1) {
					merged.push(item);
				}
			});
			selectDates(merged, anchor);
			return;
		}
		var next = selected.slice();
		var index = next.indexOf(date);
		if (index === -1) {
			next.push(date);
		} else {
			next.splice(index, 1);
		}
		selectDates(next, date);
	});

	document.addEventListener('click', function (ev) {
		if (!selected.length) {
			return;
		}
		if (ev.target.closest('#rh-month-calendar')) {
			return;
		}
		if (ev.target.closest('.rh-month-cal-panel')) {
			return;
		}
		if (channelModal && ev.target.closest('#rh-channel-modal')) {
			return;
		}
		if (importModal && ev.target.closest('#rh-month-cal-import-modal')) {
			return;
		}
		if (ev.target.closest('.rh-month-cal-today')) {
			return;
		}
		selectDates([], '');
	});

	cal.addEventListener('scroll', function () {
		if (!monthLabel) {
			return;
		}
		var section = monthSection(visibleMonth());
		if (section) {
			monthLabel.textContent = section.getAttribute('data-label') || monthLabel.textContent;
		}
	});

	document.querySelectorAll('.rh-month-calendar-page .rh-month-cal-prev, .rh-month-calendar-page .rh-month-cal-next, .rh-month-calendar-page .rh-month-cal-today').forEach(function (link) {
		link.addEventListener('click', function (ev) {
			if (link.classList.contains('rh-month-cal-today')) {
				var today = link.getAttribute('data-date') || '';
				var day = today ? cal.querySelector('.rh-month-day[data-date="' + today + '"]') : null;
				if (day) {
					scrollWithinCalendar(day, 'center', true);
					selectDates([today], today);
					ev.preventDefault();
				} else if (scrollToMonth(link.getAttribute('data-month') || '')) {
					ev.preventDefault();
				}
				return;
			}
			var target = link.getAttribute('data-month') || '';
			var step = monthsPerRow();
			if (link.classList.contains('rh-month-cal-prev')) {
				target = shiftMonth(visibleMonth(), -step);
			} else if (link.classList.contains('rh-month-cal-next')) {
				target = shiftMonth(visibleMonth(), step);
			}
			if (target && scrollToMonth(target)) {
				ev.preventDefault();
			}
		});
	});

	if (clear) {
		clear.addEventListener('click', function () {
			if (panelPrice) {
				panelPrice.value = '';
			}
			if (error) {
				error.hidden = true;
			}
		});
	}

	if (overrideToggle) {
		overrideToggle.addEventListener('click', function () {
			var gaps = selectedGapDays();
			if (!gaps.length) {
				return;
			}
			var enable = overrideToggle.getAttribute('aria-pressed') !== 'true';
			var body = new URLSearchParams();
			body.set('action', 'rh_set_gap_override');
			body.set('nonce', cfg.nonce || '');
			body.set('unit_id', unitId);
			body.set('enabled', enable ? '1' : '0');
			gaps.forEach(function (day) {
				body.append('dates[]', day.getAttribute('data-date'));
			});
			fetch(cfg.ajax || window.ajaxurl, {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
				body: body.toString()
			}).then(function (res) {
				return res.json();
			}).then(function (payload) {
				if (!payload || !payload.success) {
					var message = (payload && payload.data && payload.data.message) || ((cfg.i18n && cfg.i18n.overrideError) || 'Could not save the gap day override.');
					throw new Error(message);
				}
				var data = payload.data || {};
				(data.dates || []).forEach(function (date) {
					setGapOverrideLabel(cal.querySelector('.rh-month-day[data-date="' + date + '"]'), !!Number(data.enabled));
				});
				if (error) {
					error.hidden = true;
				}
				syncOverrideToggle();
			}).catch(function (err) {
				if (error) {
					error.hidden = false;
					error.textContent = err.message;
				}
			});
		});
	}

	if (submit) {
		submit.addEventListener('click', function () {
			if (!selected.length) {
				if (error) {
					error.hidden = false;
					error.textContent = (cfg.i18n && cfg.i18n.select) || 'Select one or more dates on the calendar.';
				}
				return;
			}
			var price = Math.round(parseFloat(panelPrice ? panelPrice.value : ''));
			if (isNaN(price) || price < 0) {
				if (error) {
					error.hidden = false;
					error.textContent = (cfg.i18n && cfg.i18n.price) || 'Enter a rate of 0 or more.';
				}
				return;
			}
			var body = new URLSearchParams();
			body.set('action', 'rh_set_calendar_rate');
			body.set('nonce', cfg.nonce || '');
			body.set('unit_id', unitId);
			body.set('price', String(price));
			selected.forEach(function (date) {
				body.append('dates[]', date);
			});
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
				var data = payload.data || {};
				(data.dates || selected).forEach(function (date) {
					var day = cal.querySelector('.rh-month-day[data-date="' + date + '"]');
					if (!day) {
						return;
					}
					day.setAttribute('data-price', String(data.price));
					var label = day.querySelector('.rh-month-price');
					if (label) {
						label.textContent = data.formatted || money(data.price);
					}
				});
				if (error) {
					error.hidden = true;
				}
				selectDates([], '');
			}).catch(function (err) {
				if (error) {
					error.hidden = false;
					error.textContent = err.message;
				}
			});
		});
	}

	if (importButton && importModal) {
		importButton.addEventListener('click', function () {
			importModal.hidden = false;
			var select = importModal.querySelector('select[name="source_unit_id"]');
			if (select) {
				select.focus();
			}
		});
		if (importCancel) {
			importCancel.addEventListener('click', function () {
				importModal.hidden = true;
			});
		}
		importModal.addEventListener('click', function (ev) {
			if (ev.target === importModal) {
				importModal.hidden = true;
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

	window.scrollTo(0, 0);
	if (window.location.search.indexOf('today=1') !== -1) {
		var todayDay = cal.querySelector('.rh-month-day.is-today');
		if (todayDay) {
			scrollWithinCalendar(todayDay, 'center', false);
		}
	} else {
		scrollToMonth(cal.getAttribute('data-month') || '', false);
	}
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', start);
	} else {
		start();
	}
})();
