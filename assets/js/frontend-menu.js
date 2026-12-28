(function () {
	'use strict';

	var cfg = window.rhMenu || {};
	var url = cfg.messagesUrl || '/getmycode/';
	var label = cfg.messagesLabel || 'Messages';

	function menuHasMessages(menu) {
		return Array.prototype.some.call(menu.querySelectorAll('a'), function (link) {
			var text = (link.textContent || '').replace(/\s+/g, ' ').trim().toLowerCase();
			var href = (link.getAttribute('href') || '').toLowerCase();
			return text === 'messages' || href.indexOf('getmycode') !== -1 || /\/messages\/?$/.test(href);
		});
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

	function restoreMessages() {
		document.querySelectorAll('#top-navigation-right, #top-navigation-right-mobile, nav.top-navigation-right ul, #site-navigation ul.nav-menu').forEach(addMessages);
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', restoreMessages);
	} else {
		restoreMessages();
	}
})();
