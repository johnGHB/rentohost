(function () {
	'use strict';

	var cfg = window.rhMenu || {};
	var url = cfg.messagesUrl || '/getmycode/';
	var label = cfg.messagesLabel || 'Messages';

	function menuHasMessages(menu) {
		return Array.prototype.some.call(menu.querySelectorAll('a'), function (link) {
			return isMessagesLink(link);
		});
	}

	function isMessagesLink(link) {
		var text = (link.textContent || '').replace(/\s+/g, ' ').trim().toLowerCase();
		var href = (link.getAttribute('href') || '').toLowerCase();
		return text === 'messages' || href.indexOf('getmycode') !== -1 || /\/messages\/?$/.test(href);
	}

	function accountItem(menu) {
		var items = menu.children;
		for (var i = 0; i < items.length; i++) {
			var text = (items[i].textContent || '').replace(/\s+/g, ' ').trim().toLowerCase();
			if (text === 'my account' || text === 'account') {
				return items[i];
			}
		}
		return null;
	}

	function addMessages(menu) {
		if (!menu || menuHasMessages(menu)) {
			return;
		}
		var item = document.createElement('li');
		item.className = 'menu-item rh-messages-nav';
		var link = document.createElement('a');
		link.href = url;
		var span = document.createElement('span');
		span.className = 'menu-text';
		span.textContent = label;
		link.appendChild(span);
		item.appendChild(link);
		var account = accountItem(menu);
		if (account) {
			menu.insertBefore(item, account);
		} else {
			menu.appendChild(item);
		}
	}

	function messagesItems() {
		return Array.prototype.filter.call(document.querySelectorAll('.menu-item'), function (item) {
			var link = item.querySelector('a');
			return link && isMessagesLink(link);
		});
	}

	function setUnread(unread) {
		messagesItems().forEach(function (item) {
			item.classList.add('rh-messages-nav');
			item.classList.toggle('is-unread', !!unread);
		});
	}

	function refreshUnread() {
		if (!cfg.loggedIn || !cfg.unreadRest) {
			setUnread(false);
			return;
		}
		fetch(cfg.unreadRest, {
			credentials: 'same-origin',
			headers: { 'X-WP-Nonce': cfg.nonce || '' }
		}).then(function (response) {
			if (!response.ok) {
				throw new Error('unread');
			}
			return response.json();
		}).then(function (data) {
			setUnread(data && data.unread);
		}).catch(function () {});
	}

	function pointMessagesLinks() {
		messagesItems().forEach(function (item) {
			var link = item.querySelector('a');
			if (link && url) {
				link.setAttribute('href', url);
			}
		});
	}

	function addAboutMeShortcut() {
		var toggle = document.querySelector('#site-navigation .menu-toggle-wrapper');
		var link = document.querySelector('#site-navigation .rh-aboutme-nav-inner.is-mobile');
		link = link ? link.closest('a') : null;
		if (!toggle || !link || toggle.querySelector('.rh-aboutme-shortcut')) {
			return;
		}
		var shortcut = link.cloneNode(true);
		shortcut.className = 'rh-aboutme-shortcut';
		shortcut.querySelector('.rh-aboutme-nav-inner').classList.remove('is-mobile');
		toggle.classList.add('rh-aboutme-toggle');
		toggle.appendChild(shortcut);
	}

	function restoreMessages() {
		addAboutMeShortcut();
		document.querySelectorAll('#top-navigation-right, #top-navigation-right-mobile, nav.top-navigation-right ul, #site-navigation ul.nav-menu').forEach(addMessages);
		pointMessagesLinks();
		refreshUnread();
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', restoreMessages);
	} else {
		restoreMessages();
	}
})();
