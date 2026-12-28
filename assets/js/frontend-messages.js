(function () {
	'use strict';

	var board = document.getElementById('rh-messages-board');
	var history = document.getElementById('rh-message-history');
	var scrollKey = 'rhMessagesScroll';

	if ('scrollRestoration' in window.history) {
		window.history.scrollRestoration = 'manual';
	}

	function rememberScroll() {
		try {
			sessionStorage.setItem(scrollKey, String(window.scrollY || window.pageYOffset || 0));
		} catch (e) {}
	}

	function restoreScroll() {
		var saved = null;
		try {
			saved = sessionStorage.getItem(scrollKey);
			sessionStorage.removeItem(scrollKey);
		} catch (e) {}
		if (saved !== null && saved !== '') {
			window.scrollTo(0, parseInt(saved, 10) || 0);
			return;
		}
		if (board && (window.location.hash === '#rh-messages-board' || /[?&]rh_thread=/.test(window.location.search))) {
			board.scrollIntoView({ block: 'start' });
		}
	}

	restoreScroll();

	if (history) {
		history.scrollTop = history.scrollHeight;
	}

	var list = document.getElementById('rh-message-thread-list');
	var active = document.querySelector('.rh-message-thread.is-active');
	if (active && list) {
		var top = active.offsetTop - list.offsetTop;
		if (top < list.scrollTop || top + active.offsetHeight > list.scrollTop + list.clientHeight) {
			list.scrollTop = Math.max(0, top - 8);
		}
	}

	document.querySelectorAll('.rh-message-thread, .rh-message-search-result').forEach(function (link) {
		link.addEventListener('click', rememberScroll);
	});

	var composer = document.querySelector('.rh-message-composer');
	if (composer) {
		composer.addEventListener('submit', rememberScroll);
	}

	var searchForm = document.querySelector('.rh-message-search');
	if (searchForm) {
		searchForm.addEventListener('submit', rememberScroll);
	}

	var newThreadForm = document.querySelector('.rh-message-new');
	if (newThreadForm) {
		newThreadForm.addEventListener('submit', rememberScroll);
	}

	var file = document.getElementById('rh-message-file');
	var name = document.getElementById('rh-message-file-name');
	if (file && name) {
		file.addEventListener('change', function () {
			name.textContent = file.files && file.files[0] ? file.files[0].name : '';
		});
	}

	var search = document.getElementById('rh-message-guest-search');
	var results = document.getElementById('rh-message-search-results');
	var threads = document.getElementById('rh-message-thread-list');
	var cfg = window.rhMessages || {};
	if (!search || !results || !threads || !cfg.rest) {
		return;
	}

	var timer = 0;
	var requestId = 0;

	function escapeHtml(text) {
		return String(text).replace(/[&<>"']/g, function (ch) {
			return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch];
		});
	}

	function startUrl(id, nonce) {
		var url = new URL(cfg.pageUrl || window.location.href, window.location.origin);
		url.searchParams.set('rh_guest', String(id));
		url.searchParams.set('_wpnonce', nonce);
		url.searchParams.delete('rh_guest_search');
		url.searchParams.delete('rh_thread');
		url.hash = 'rh-messages-board';
		return url.toString();
	}

	function showThreads() {
		results.hidden = true;
		results.innerHTML = '';
		threads.hidden = false;
	}

	function showMessage(text) {
		results.hidden = false;
		threads.hidden = true;
		results.innerHTML = '<p class="rh-muted rh-message-empty">' + escapeHtml(text) + '</p>';
	}

	function renderGuests(guests) {
		if (!guests.length) {
			showMessage(cfg.empty || 'No matching users or guests.');
			return;
		}
		results.hidden = false;
		threads.hidden = true;
		results.innerHTML = guests.map(function (guest) {
			return '<a class="rh-message-search-result" href="' + escapeHtml(startUrl(guest.id, guest.nonce)) + '">' +
				'<span class="rh-message-thread-name">' + escapeHtml(guest.name || '') + '</span>' +
				'<span class="rh-message-thread-preview">' + escapeHtml(guest.email || '') + '</span>' +
				'</a>';
		}).join('');
		results.querySelectorAll('.rh-message-search-result').forEach(function (link) {
			link.addEventListener('click', rememberScroll);
		});
	}

	function runSearch() {
		var query = search.value.trim();
		if (!query) {
			showThreads();
			return;
		}
		var current = ++requestId;
		fetch(cfg.rest + (cfg.rest.indexOf('?') >= 0 ? '&' : '?') + 'q=' + encodeURIComponent(query), {
			credentials: 'same-origin',
			headers: { 'X-WP-Nonce': cfg.nonce || '' }
		}).then(function (response) {
			if (!response.ok) {
				throw new Error('search');
			}
			return response.json();
		}).then(function (data) {
			if (current !== requestId) {
				return;
			}
			renderGuests(data && data.guests ? data.guests : []);
		}).catch(function () {
			if (current === requestId) {
				showMessage(cfg.error || 'Search could not be completed.');
			}
		});
	}

	search.addEventListener('input', function () {
		window.clearTimeout(timer);
		timer = window.setTimeout(runSearch, 200);
	});
})();
