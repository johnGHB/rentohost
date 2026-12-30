(function () {
	'use strict';

	function money(amount) {
		var value = Number(amount || 0).toFixed(2);
		if (!window.rhApp) {
			return value;
		}
		return rhApp.position === 'after' ? value + rhApp.symbol : rhApp.symbol + value;
	}

	function escapeHtml(value) {
		return String(value).replace(/[&<>"']/g, function (ch) {
			return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[ch];
		});
	}

	function appendLinkedText(el, text) {
		var value = String(text || '');
		var re = /\b((?:https?:\/\/|www\.)[^\s<]+)/gi;
		var last = 0;
		var match;
		while ((match = re.exec(value))) {
			if (match.index > last) {
				el.appendChild(document.createTextNode(value.slice(last, match.index)));
			}
			var raw = match[1];
			var trail = '';
			while (raw && /[.,;:!?)]$/.test(raw)) {
				trail = raw.slice(-1) + trail;
				raw = raw.slice(0, -1);
			}
			var href = /^www\./i.test(raw) ? 'https://' + raw : raw;
			if (raw && /^https?:\/\//i.test(href)) {
				var link = document.createElement('a');
				link.href = href;
				link.target = '_blank';
				link.rel = 'noopener noreferrer';
				link.textContent = raw;
				el.appendChild(link);
			} else {
				el.appendChild(document.createTextNode(match[1]));
				trail = '';
			}
			if (trail) {
				el.appendChild(document.createTextNode(trail));
			}
			last = match.index + match[1].length;
		}
		if (last < value.length) {
			el.appendChild(document.createTextNode(value.slice(last)));
		}
	}

	function qs(root, sel) {
		return root.querySelector(sel);
	}

	function showAlert(root, message, scope) {
		var top = qs(root, '.rh-alert');
		var local = scope ? qs(scope, '.rh-alert') : null;
		var el = local || top;
		if (top && local) {
			top.hidden = true;
			top.textContent = '';
		}
		if (!el) {
			return;
		}
		el.hidden = !message;
		el.textContent = message || '';
	}

	function request(path, options) {
		options = options || {};
		var headers = {
			'Content-Type': 'application/json'
		};
		if (rhApp.restNonce) {
			headers['X-WP-Nonce'] = rhApp.restNonce;
		}
		if (options.body && options.body.nonce) {
			headers['X-RH-Nonce'] = options.body.nonce;
		}
		return fetch(rhApp.rest + path, {
			method: options.method || 'GET',
			credentials: 'same-origin',
			headers: headers,
			body: options.body ? JSON.stringify(options.body) : undefined
		}).then(function (res) {
			return res.json().then(function (data) {
				if (!res.ok) {
					var msg = (data && data.message) || rhApp.i18n.error;
					var error = new Error(msg);
					error.code = (data && data.code) || '';
					throw error;
				}
				return data;
			});
		});
	}

	function refreshNonce() {
		return request('nonce').then(function (data) {
			if (data && data.nonce) {
				rhApp.nonce = data.nonce;
			}
			if (data && data.restNonce) {
				rhApp.restNonce = data.restNonce;
			}
			return rhApp.nonce;
		});
	}

	function renderResults(root, payload, stay) {
		var wrap = qs(root, '.rh-results');
		wrap.hidden = false;
		wrap.innerHTML = '';
		if (!payload.results || !payload.results.length) {
			showAlert(root, rhApp.i18n.none);
			return;
		}
		payload.results.forEach(function (item) {
			var card = document.createElement('article');
			card.className = 'rh-card';
			var media = document.createElement('div');
			media.className = 'rh-card-media';
			if (item.thumbnail) {
				media.style.backgroundImage = 'url(' + item.thumbnail + ')';
			}
			var body = document.createElement('div');
			body.className = 'rh-card-body';
			var title = document.createElement('h3');
			title.textContent = item.title;
			var meta = document.createElement('ul');
			meta.className = 'rh-meta rh-condo-details';
			(item.details || []).forEach(function (line) {
				var li = document.createElement('li');
				appendLinkedText(li, line);
				meta.appendChild(li);
			});
			body.appendChild(title);
			body.appendChild(meta);
			var price = document.createElement('div');
			price.className = 'rh-card-price';
			var strong = document.createElement('strong');
			strong.textContent = money(item.quote.grand_total);
			var small = document.createElement('span');
			small.textContent = item.quote.nights + ' ' + (item.quote.nights === 1 ? rhApp.i18n.night : rhApp.i18n.nights);
			var btn = document.createElement('button');
			btn.type = 'button';
			btn.className = 'rh-btn rh-btn-primary';
			btn.textContent = (rhApp.i18n && rhApp.i18n.select) || 'Book Now';
			btn.addEventListener('click', function () {
				var counts = currentStayCounts(root, stay);
				var occupancyError = occupancyMessage(root, counts.adults, counts.children, item);
				if (occupancyError) {
					showAlert(root, occupancyError);
					return;
				}
				var searchForm = qs(root, '.rh-search-form');
				var nightsError = stayLimitMessage(
					root,
					(searchForm && searchForm.check_in.value) || stay.check_in,
					(searchForm && searchForm.check_out.value) || stay.check_out,
					item
				);
				if (nightsError) {
					showAlert(root, nightsError);
					return;
				}
				stay.adults = counts.adults;
				stay.children = counts.children;
				openCheckout(root, item, stay);
			});
			price.appendChild(strong);
			price.appendChild(small);
			price.appendChild(btn);
			card.appendChild(media);
			card.appendChild(body);
			card.appendChild(price);
			wrap.appendChild(card);
		});
	}

	function taxLines(quote) {
		var html = '';
		var lines = quote.taxes || [];
		var shown = false;
		lines.forEach(function (line) {
			if (Number(line.amount) <= 0) {
				return;
			}
			shown = true;
			var labels = {
				base: rhApp.i18n.taxBase,
				state: rhApp.i18n.taxState,
				county: rhApp.i18n.taxCounty,
				city: rhApp.i18n.taxCity,
				property: rhApp.i18n.taxProperty,
				lodging: rhApp.i18n.taxLodging
			};
			var label = labels[line.key] || line.label || rhApp.i18n.tax;
			if (Number(line.rate) > 0) {
				label += ' (' + Number(line.rate) + '%)';
			}
			html += '<li><span>' + escapeHtml(label) + '</span><span>' + money(line.amount) + '</span></li>';
		});
		if (!shown && Number(quote.tax_total) > 0) {
			html += '<li><span>' + rhApp.i18n.tax + '</span><span>' + money(quote.tax_total) + '</span></li>';
		}
		return html;
	}

	function feeTypeLabel(required) {
		return required ? (rhApp.i18n.feeMandatory || 'Mandatory') : (rhApp.i18n.feeOptional || 'Optional add-on');
	}

	function feeCalcLabel(calculation) {
		var labels = {
			fixed: rhApp.i18n.feeFixed || 'Fixed per stay',
			per_night: rhApp.i18n.feePerNight || 'Per night',
			per_person: rhApp.i18n.feePerPerson || 'Per person',
			per_night_person: rhApp.i18n.feePerNightPerson || 'Per person / night',
			percent_per_stay: rhApp.i18n.feePercentPerStay || 'Percent per stay'
		};
		return labels[calculation] || calculation || labels.fixed;
	}

	function feeMeta(fee) {
		if (fee.paypal_fee) {
			return (Number(rhApp.paypalFeePercent || 3)) + '%';
		}
		if (fee.stripe_fee) {
			return (Number(rhApp.stripeFeePercent || 3)) + '%';
		}
		if (fee.venmo_fee) {
			return (Number(rhApp.venmoFeePercent || 3)) + '%';
		}
		var meta = feeTypeLabel(!!Number(fee.required)) + ' · ' + feeCalcLabel(fee.calculation);
		if (Number(fee.coverage) > 0) {
			meta += ' · ' + (rhApp.i18n.coverage || 'Coverage') + ' ' + money(fee.coverage);
		}
		return meta;
	}

	function feeLines(quote) {
		var html = '';
		var lines = quote.fees || [];
		if (!lines.length) {
			if (Number(quote.fees_total) > 0) {
				html += '<li><span>' + rhApp.i18n.fees + '</span><span>' + money(quote.fees_total) + '</span></li>';
			}
			return html;
		}
		lines.forEach(function (fee) {
			html += '<li class="rh-fee"><span>' + escapeHtml(fee.name || rhApp.i18n.fees) +
				'<small class="rh-fee-meta">' + escapeHtml(feeMeta(fee)) + '</small></span><span>' +
				money(fee.amount) + '</span></li>';
		});
		return html;
	}

	function calculatedFeeAmount(fee, stay, nights, staySubtotal) {
		var amount = Number(fee.amount || 0);
		var guests = Number(stay.adults || 0) + Number(stay.children || 0);
		if (fee.calculation === 'per_night') {
			return amount * nights;
		}
		if (fee.calculation === 'per_person') {
			return amount * guests;
		}
		if (fee.calculation === 'per_night_person') {
			return amount * nights * guests;
		}
		if (fee.calculation === 'percent_per_stay') {
			var percent = Math.max(0, Math.min(100, amount));
			return Math.round(Number(staySubtotal || 0) * (percent / 100) * 100) / 100;
		}
		return amount;
	}

	function totalsList(quote) {
		var html = '<ul class="rh-totals">';
		html += '<li><span>' + rhApp.i18n.subtotal + '</span><span>' + money(quote.subtotal) + '</span></li>';
		if (Number(quote.promotion_discount) > 0) {
			var promoLabel = rhApp.i18n.promotion || 'Special Promotion';
			if (Number(quote.promotion_percent) > 0) {
				promoLabel += ' ' + String(quote.promotion_percent) + '%';
			}
			html += '<li><span>' + escapeHtml(promoLabel) + '</span><span>-' + money(quote.promotion_discount) + '</span></li>';
		}
		if (Number(quote.coupon_discount) > 0) {
			var couponLabel = (rhApp.i18n.coupon || 'Coupon') + (quote.coupon_code ? ' ' + quote.coupon_code : '');
			html += '<li><span>' + escapeHtml(couponLabel) + '</span><span>-' + money(quote.coupon_discount) + '</span></li>';
		}
		html += feeLines(quote);
		html += taxLines(quote);
		html += '<li class="rh-grand"><span>' + rhApp.i18n.total + '</span><span>' + money(quote.grand_total) + '</span></li>';
		html += '<li><span>' + rhApp.i18n.due + '</span><span>' + money(quote.amount_due) + '</span></li>';
		html += '</ul>';
		return html;
	}

	function openCheckout(root, item, stay, errorMessage) {
		var box = qs(root, '.rh-checkout');
		box.hidden = false;
		box.innerHTML = '<div class="rh-alert" hidden></div>';
		showAlert(root, '');
		var extras = '';
		request('quote', {
			method: 'POST',
			body: {
				accommodation_id: item.id,
				check_in: stay.check_in,
				check_out: stay.check_out,
				adults: stay.adults,
				children: stay.children,
				fee_ids: []
			}
		}).then(function (data) {
			(data.optional_fees || []).forEach(function (fee) {
				var detail = feeMeta(fee) + ' · ' + money(calculatedFeeAmount(fee, stay, Number(data.quote.nights || 1), Number(data.quote.subtotal || 0)));
				if (fee.description) {
					detail += ' · ' + fee.description;
				}
				extras += '<label><input type="checkbox" name="fee" value="' + fee.id + '" /> <span>' +
					escapeHtml(fee.name) + '<small class="rh-fee-meta">' + escapeHtml(detail) + '</small></span></label>';
			});
			var loggedInGuest = !!(rhApp.guest && rhApp.guest.id);
			var identityFields = loggedInGuest ? '' :
				'<div class="rh-field"><label>' + (rhApp.i18n.firstName || 'First name') + ' <span class="rh-required" aria-hidden="true">*</span></label><input name="first_name" required aria-required="true" autocomplete="given-name" /></div>' +
				'<div class="rh-field"><label>' + (rhApp.i18n.lastName || 'Last name') + ' <span class="rh-required" aria-hidden="true">*</span></label><input name="last_name" required aria-required="true" autocomplete="family-name" /></div>' +
				'<div class="rh-field"><label>' + rhApp.i18n.email + ' <span class="rh-required" aria-hidden="true">*</span></label><input type="email" name="email" required aria-required="true" autocomplete="email" /></div>' +
				'<div class="rh-field"><label>' + rhApp.i18n.phone + '</label><input name="phone" autocomplete="tel" /></div>';
			box.innerHTML =
				'<h3>' + item.title + '</h3>' +
				'<div class="rh-extras">' + extras + '</div>' +
				'<form class="rh-guest">' +
				identityFields +
				'<div class="rh-field"><label>' + rhApp.i18n.notes + '</label><textarea name="notes" rows="3"></textarea></div>' +
				'<div class="rh-coupon-apply">' +
				'<div class="rh-field"><label>' + (rhApp.i18n.couponCode || 'Coupon code') + '</label><input name="coupon_code" autocomplete="off" /></div>' +
				'<button type="button" class="rh-btn rh-btn-ghost rh-apply-coupon">' + (rhApp.i18n.applyCoupon || 'Apply') + '</button>' +
				'</div>' +
				'<div class="rh-quote">' + totalsList(data.quote) + '</div>' +
				'<div class="rh-actions">' +
				'<button type="button" class="rh-btn rh-btn-ghost rh-back">' + rhApp.i18n.back + '</button>' +
				'<button type="submit" class="rh-btn rh-btn-primary">' + rhApp.i18n.confirm + '</button>' +
				'</div>' +
				'<div class="rh-alert" hidden></div></form>';

			function selectedFees() {
				return Array.prototype.map.call(box.querySelectorAll('input[name="fee"]:checked'), function (el) {
					return parseInt(el.value, 10);
				});
			}

			function couponCode() {
				var input = box.querySelector('input[name="coupon_code"]');
				return input ? input.value.trim() : '';
			}

			function refreshQuote() {
				return request('quote', {
					method: 'POST',
					body: {
						accommodation_id: item.id,
						check_in: stay.check_in,
						check_out: stay.check_out,
						adults: stay.adults,
						children: stay.children,
						fee_ids: selectedFees(),
						coupon_code: couponCode()
					}
				}).then(function (fresh) {
					box.querySelector('.rh-quote').innerHTML = totalsList(fresh.quote);
					return fresh.quote;
				});
			}

			box.querySelectorAll('input[name="fee"]').forEach(function (el) {
				el.addEventListener('change', function () {
					refreshQuote().catch(function (err) {
						showAlert(root, err.message, box);
					});
				});
			});

			box.querySelector('.rh-apply-coupon').addEventListener('click', function () {
				showAlert(root, '', box);
				refreshQuote().catch(function (err) {
					showAlert(root, err.message, box);
				});
			});

			box.querySelector('.rh-back').addEventListener('click', function () {
				abandonCheckout(root, false);
			});

			box.querySelector('.rh-guest').addEventListener('submit', function (ev) {
				ev.preventDefault();
				var form = ev.currentTarget;
				var counts = currentStayCounts(root, stay);
				var occupancyError = occupancyMessage(root, counts.adults, counts.children, item);
				if (occupancyError) {
					showAlert(root, occupancyError, box);
					return;
				}
				var searchForm = qs(root, '.rh-search-form');
				var nightsError = stayLimitMessage(
					root,
					(searchForm && searchForm.check_in.value) || stay.check_in,
					(searchForm && searchForm.check_out.value) || stay.check_out,
					item
				);
				if (nightsError) {
					showAlert(root, nightsError, box);
					return;
				}
				stay.adults = counts.adults;
				stay.children = counts.children;
				if (!loggedInGuest) {
					form.first_name.value = form.first_name.value.trim();
					form.last_name.value = form.last_name.value.trim();
					form.email.value = form.email.value.trim();
					if (!form.reportValidity()) {
						return;
					}
				}
				refreshQuote().then(function () {
					return refreshNonce();
				}).then(function (nonce) {
					return request('checkout', {
						method: 'POST',
						body: {
							nonce: nonce,
							accommodation_id: item.id,
							check_in: stay.check_in,
							check_out: stay.check_out,
							adults: stay.adults,
							children: stay.children,
							fee_ids: selectedFees(),
							coupon_code: couponCode(),
							guest: {
								first_name: loggedInGuest ? (rhApp.guest.first_name || '') : form.first_name.value,
								last_name: loggedInGuest ? (rhApp.guest.last_name || '') : form.last_name.value,
								email: loggedInGuest ? rhApp.guest.email : form.email.value,
								phone: loggedInGuest ? (rhApp.guest.phone || '') : form.phone.value,
								notes: form.notes.value
							}
						}
					});
				}).then(function (result) {
					return afterCheckout(root, box, result, item, stay);
				}).catch(function (err) {
					showAlert(root, err.message, box);
				});
			});
			if (errorMessage) {
				showAlert(root, errorMessage, box);
			}
		}).catch(function (err) {
			showAlert(root, err.message, box);
		});
	}

	function reservationCode(root) {
		return root.getAttribute('data-reservation-code') || '';
	}

	function setReservationCode(root, code) {
		if (code) {
			root.setAttribute('data-reservation-code', code);
			return;
		}
		root.removeAttribute('data-reservation-code');
	}

	function discardReservation(code, paymentCancelled) {
		if (!code) {
			return Promise.resolve();
		}
		return refreshNonce().then(function (nonce) {
			return request('checkout/discard', {
				method: 'POST',
				body: {
					nonce: nonce,
					code: code,
					payment_cancelled: !!paymentCancelled
				}
			});
		});
	}

	function discardCurrentReservation(root) {
		var code = reservationCode(root);
		if (!code) {
			return Promise.resolve();
		}
		return discardReservation(code).then(function () {
			setReservationCode(root, '');
		});
	}

	var payAwayKey = 'rhPayAway';
	var abandonedBusy = false;

	function rememberPayAway(code, venmoUrl) {
		try {
			sessionStorage.setItem(payAwayKey, JSON.stringify({
				code: code,
				url: window.location.href,
				venmo: venmoUrl || ''
			}));
		} catch (err) {
			return;
		}
	}

	function readPayAway() {
		try {
			var raw = sessionStorage.getItem(payAwayKey);
			return raw ? JSON.parse(raw) : null;
		} catch (err) {
			return null;
		}
	}

	function clearPayAway() {
		try {
			sessionStorage.removeItem(payAwayKey);
		} catch (err) {
			return;
		}
	}

	function isGatewayBackNavigation(persisted) {
		if (persisted) {
			return true;
		}
		try {
			var entries = performance.getEntriesByType && performance.getEntriesByType('navigation');
			if (entries && entries[0] && 'back_forward' === entries[0].type) {
				return true;
			}
		} catch (err) {
			// Ignore browsers that do not expose navigation timing.
		}
		if (window.performance && performance.navigation && 2 === performance.navigation.type) {
			return true;
		}
		return /(?:paypal\.com|stripe\.com)/i.test(document.referrer || '');
	}

	function lookupReservation(code) {
		return request('reservation/' + encodeURIComponent(code)).catch(function () {
			return null;
		});
	}

	function showAvailabilityScreens() {
		document.querySelectorAll('[data-rh-wizard="search"]').forEach(function (root) {
			setReservationCode(root, '');
			returnToAvailability(root);
		});
	}

	function showVenmoReturn(pending) {
		var i18n = rhApp.i18n || {};
		document.querySelectorAll('[data-reservation-code]').forEach(function (root) {
			var box = qs(root, '.rh-checkout');
			if (!box || root.getAttribute('data-reservation-code') !== pending.code) {
				return;
			}
			setReservationCode(root, '');
			box.innerHTML = '<div class="rh-confirm-card">' + reservationHeading(pending.code) +
				'<p>' + escapeHtml(i18n.venmoKept || 'This reservation is still pending. Open the Venmo payment page to finish paying or to cancel it.') + '</p>' +
				(pending.venmo ? '<div class="rh-actions"><a class="rh-btn rh-btn-primary" href="' + escapeHtml(pending.venmo) + '">' + escapeHtml(i18n.venmoReturn || 'Go to Venmo payment') + '</a></div>' : '') +
				'</div>';
		});
	}

	function handleAbandonedGateway(persisted) {
		var pending = readPayAway();
		if (!window.rhApp || abandonedBusy || !pending || !pending.code) {
			return;
		}
		if (document.querySelector('[data-rh-wizard="confirm"]')) {
			// The guest came back through the payment return link, so going Back later is not a cancellation.
			clearPayAway();
			return;
		}
		if (document.querySelector('[data-rh-venmo]') || !isGatewayBackNavigation(persisted)) {
			return;
		}
		abandonedBusy = true;
		lookupReservation(pending.code).then(function (row) {
			if (row && 'pending' === row.status && 'venmo' === row.gateway) {
				// Venmo does not report payments, so going Back keeps the reservation pending.
				clearPayAway();
				abandonedBusy = false;
				showVenmoReturn(pending);
				return null;
			}
			if (!row || 'pending' !== row.status || Number(row.amount_paid) > 0) {
				clearPayAway();
				abandonedBusy = false;
				return null;
			}
			return discardReservation(pending.code, true).then(function () {
				clearPayAway();
				if (document.querySelector('.rh-account')) {
					var accountUrl = new URL(window.location.href);
					if (accountUrl.searchParams.has('rh_pay')) {
						accountUrl.searchParams.delete('rh_pay');
						window.history.replaceState(null, '', accountUrl.toString());
					}
					window.location.reload();
					return;
				}
				if (document.querySelector('[data-rh-wizard="search"]')) {
					showAvailabilityScreens();
					abandonedBusy = false;
					return;
				}
				if (pending.url) {
					window.location.replace(pending.url);
					return;
				}
				abandonedBusy = false;
			}, function (err) {
				clearPayAway();
				throw err;
			});
		}).catch(function () {
			abandonedBusy = false;
		});
	}

	function returnToAvailability(root) {
		var checkout = qs(root, '.rh-checkout');
		var results = qs(root, '.rh-results');
		if (checkout) {
			checkout.hidden = true;
			checkout.innerHTML = '';
		}
		if (results) {
			results.hidden = true;
			results.innerHTML = '';
		}
		showAlert(root, '');
		var form = qs(root, '.rh-search-form');
		if (form && form.scrollIntoView) {
			form.scrollIntoView({ block: 'start' });
		}
	}

	function abandonCheckout(root, toAvailability) {
		var box = qs(root, '.rh-checkout');
		return discardCurrentReservation(root).then(function () {
			if (toAvailability) {
				returnToAvailability(root);
				return;
			}
			if (box) {
				box.hidden = true;
			}
			showAlert(root, '');
		}).catch(function (err) {
			showAlert(root, err.message, box);
		});
	}

	function reservationHeading(code) {
		var label = (rhApp.i18n && rhApp.i18n.reservationId) || 'Reservation ID';
		return '<h3>' + escapeHtml(label) + ': ' + escapeHtml(code || '') + '</h3>';
	}

	function afterCheckout(root, box, result, item, stay) {
		var reservation = result.reservation;
		setReservationCode(root, reservation.code);
		if (reservation.status === 'confirmed' || Number(reservation.amount_due) <= 0) {
			setReservationCode(root, '');
			box.innerHTML = '<div class="rh-confirm-card">' + reservationHeading(reservation.code) + '<p>' + reservation.accommodation_title + '</p><p>' + reservation.check_in + ' → ' + reservation.check_out + '</p></div>';
			return;
		}
		var buttons = '<button type="button" class="rh-btn rh-btn-ghost rh-back">' + ((rhApp.i18n && rhApp.i18n.back) || 'Back') + '</button>';
		if (rhApp.stripe) {
			buttons += '<button type="button" class="rh-btn rh-btn-primary" data-pay="stripe">' + ((rhApp.i18n && rhApp.i18n.payStripe) || 'Pay Now (Stripe)') + '</button>';
		}
		if (rhApp.paypal) {
			buttons += '<button type="button" class="rh-btn rh-btn-primary" data-pay="paypal">' + ((rhApp.i18n && rhApp.i18n.payPaypal) || 'Pay Now (PayPal)') + '</button>';
		}
		if (false !== reservation.venmo_available) {
			buttons += '<button type="button" class="rh-btn rh-btn-primary" data-pay="venmo">' + ((rhApp.i18n && rhApp.i18n.payVenmo) || 'Pay Now (Venmo)') + '</button>';
		}
		buttons += '<button type="button" class="rh-btn rh-btn-primary" data-pay="zelle">' + ((rhApp.i18n && rhApp.i18n.payZelle) || 'Pay Now (Zelle)') + '</button>';
		if (!buttons) {
			buttons = '<p>' + rhApp.i18n.arrival + '</p>';
		}
		box.innerHTML = reservationHeading(reservation.code) + '<div class="rh-quote">' + totalsList(result.quote) + '</div><div class="rh-actions">' + buttons + '</div><div class="rh-alert" hidden></div><div class="rh-paypal-note" hidden></div><div class="rh-zelle-note" hidden></div>';

		function hidePaypalNote() {
			var paypalNote = box.querySelector('.rh-paypal-note');
			if (paypalNote) {
				paypalNote.hidden = true;
				paypalNote.innerHTML = '';
			}
		}

		function displayVenmoId(id) {
			var value = String(id || '').trim();
			if (!value) {
				return '';
			}
			if (value.indexOf('@') !== -1 || /^\d{10,}$/.test(value)) {
				return value;
			}
			return '@' === value.charAt(0) ? value : '@' + value;
		}

		function gatewayPayId(method, payload) {
			if ('paypal' === method) {
				return String((payload && payload.paypal_id) || rhApp.paypalId || '').trim();
			}
			if ('venmo' === method) {
				return displayVenmoId((payload && payload.venmo_id) || rhApp.venmo || '');
			}
			return '';
		}

		function showGatewayNote(method, percent, payId) {
			var paypalNote = box.querySelector('.rh-paypal-note');
			if (!paypalNote) {
				return;
			}
			var template = 'stripe' === method
				? ((rhApp.i18n && rhApp.i18n.stripeFee) || 'A %s% Stripe transaction fee will be added to your total balance.')
				: ('venmo' === method
					? ((rhApp.i18n && rhApp.i18n.venmoFee) || 'A %s% Venmo transaction fee will be added to your total balance.')
					: ((rhApp.i18n && rhApp.i18n.paypalFee) || 'A %s% PayPal transaction fee will be added to your total balance.'));
			var copy = '';
			if (Number(percent) > 0) {
				copy += '<p>' + escapeHtml(template.replace('%s', String(percent))) + '</p>';
			}
			if (payId && ('paypal' === method || 'venmo' === method)) {
				var payTemplate = 'venmo' === method
					? ((rhApp.i18n && rhApp.i18n.payVenmoId) || 'Make payment to %s.')
					: ((rhApp.i18n && rhApp.i18n.payPaypalId) || 'Make payment to %s.');
				copy += '<p>' + escapeHtml(payTemplate.replace('%s', payId)) + '</p>';
			}
			paypalNote.hidden = false;
			paypalNote.innerHTML = '<div class="rh-paypal-copy">' + copy + '</div>' +
				'<div class="rh-paypal-actions">' +
				'<button type="button" class="rh-btn rh-btn-primary rh-paypal-continue">' +
				escapeHtml((rhApp.i18n && rhApp.i18n.continuePaypal) || 'Continue') + '</button>' +
				'<button type="button" class="rh-btn rh-btn-ghost rh-paypal-cancel">' +
				escapeHtml((rhApp.i18n && rhApp.i18n.cancelPaypal) || 'Cancel') + '</button>' +
				'</div>';
			paypalNote.querySelector('.rh-paypal-continue').addEventListener('click', function () {
				startPay(method);
			});
			paypalNote.querySelector('.rh-paypal-cancel').addEventListener('click', function () {
				if (root.classList.contains('rh-account')) {
					closeAccountCheckout(root);
					return;
				}
				abandonCheckout(root, true);
			});
		}

		function startPay(method) {
			showAlert(root, '', box);
			var note = box.querySelector('.rh-zelle-note');
			if (note) {
				note.hidden = true;
				note.textContent = '';
			}
			if ('paypal' !== method && 'stripe' !== method && 'venmo' !== method) {
				hidePaypalNote();
			}
			refreshNonce().then(function (nonce) {
				return request('checkout/pay', {
					method: 'POST',
					body: {
						nonce: nonce,
						code: reservation.code,
						payment_method: method
					}
				});
			}).then(function (pay) {
				if (pay.quote) {
					box.querySelector('.rh-quote').innerHTML = totalsList(pay.quote);
				}
				if (pay.reservation) {
					reservation = pay.reservation;
				}
				if (pay.redirect) {
					rememberPayAway(reservation.code, 'venmo' === pay.method ? pay.redirect : '');
					window.location.href = pay.redirect;
					return;
				}
				if (pay.method === 'zelle') {
					showZelleNote(box, reservation, pay);
				}
			}).catch(function (err) {
				if (root.classList.contains('rh-account') || 'rh_payment_review' === err.code || 'rh_venmo_unavailable' === err.code) {
					showAlert(root, err.message, box);
					return;
				}
				openCheckout(root, item, stay, err.message);
			});
		}

		box.querySelector('.rh-back').addEventListener('click', function () {
			if (root.classList.contains('rh-account')) {
				closeAccountCheckout(root);
				return;
			}
			abandonCheckout(root, false);
		});

		box.querySelectorAll('[data-pay]').forEach(function (btn) {
			btn.addEventListener('click', function () {
				var method = btn.getAttribute('data-pay');
				if ('paypal' === method || 'stripe' === method || 'venmo' === method) {
					showAlert(root, '', box);
					var zelleNote = box.querySelector('.rh-zelle-note');
					if (zelleNote) {
						zelleNote.hidden = true;
						zelleNote.textContent = '';
					}
					var feePath = 'checkout/paypal-fee';
					if ('stripe' === method) {
						feePath = 'checkout/stripe-fee';
					} else if ('venmo' === method) {
						feePath = 'checkout/venmo-fee';
					}
					refreshNonce().then(function (nonce) {
						return request(feePath, {
							method: 'POST',
							body: {
								nonce: nonce,
								code: reservation.code
							}
						});
					}).then(function (payload) {
						if (payload.quote) {
							box.querySelector('.rh-quote').innerHTML = totalsList(payload.quote);
						}
						if (payload.reservation) {
							reservation = payload.reservation;
						}
						var percent = rhApp.paypalFeePercent || 3;
						if ('stripe' === method) {
							percent = payload.stripe_fee_percent != null ? payload.stripe_fee_percent : (rhApp.stripeFeePercent || 3);
						} else if ('venmo' === method) {
							percent = payload.venmo_fee_percent != null ? payload.venmo_fee_percent : (rhApp.venmoFeePercent || 3);
						} else if (payload.paypal_fee_percent != null) {
							percent = payload.paypal_fee_percent;
						}
						var payId = gatewayPayId(method, payload);
						if (Number(percent) > 0 || (('paypal' === method || 'venmo' === method) && payId)) {
							showGatewayNote(method, percent, payId);
							return;
						}
						startPay(method);
					}).catch(function (err) {
						showAlert(root, err.message, box);
					});
					return;
				}
				startPay(method);
			});
		});
	}

	function showZelleNote(box, reservation, pay) {
		var note = box.querySelector('.rh-zelle-note');
		if (!note) {
			return;
		}
		var amount = money(pay.amount_due || reservation.amount_due);
		var identity = pay.identity || rhApp.zelle || '';
		var template = rhApp.i18n.zellePay || 'Pay %1$s with Zelle to %2$s. Include reservation code %3$s in the memo. This reservation stays pending until the payment is confirmed.';
		var bank = (rhApp.i18n && rhApp.i18n.zelleBank) || 'Zelle is offered from your bank or financial institution.';
		note.hidden = false;
		note.textContent = template.replace('%1$s', amount).replace('%2$s', identity).replace('%3$s', reservation.code) + ' ' + bank;
	}

	function occupancyLimits(root, item) {
		if (item && (item.max_adults || item.max_guests)) {
			return {
				adults: Number(item.max_adults || 0),
				children: Number(item.max_children || 0),
				guests: Number(item.max_guests || 0)
			};
		}
		return {
			adults: Number(root.getAttribute('data-max-adults') || 0),
			children: Number(root.getAttribute('data-max-children') || 0),
			guests: Number(root.getAttribute('data-max-guests') || 0)
		};
	}

	function occupancyMessage(root, adults, children, item) {
		var limits = occupancyLimits(root, item);
		if (!limits.adults && !limits.guests) {
			return '';
		}
		var messages = [];
		var i18n = (window.rhApp && rhApp.i18n) || {};
		if (limits.adults && adults > limits.adults) {
			messages.push((i18n.maxAdults || 'This condo allows up to %d adults.').replace('%d', String(limits.adults)));
		}
		if (children > limits.children) {
			messages.push((i18n.maxChildren || 'This condo allows up to %d children.').replace('%d', String(limits.children)));
		}
		if (limits.guests && (adults + children) > limits.guests) {
			messages.push((i18n.maxGuests || 'This condo allows up to %d guests.').replace('%d', String(limits.guests)));
		}
		return messages.join(' ');
	}

	function stayNights(checkIn, checkOut) {
		if (!checkIn || !checkOut) {
			return 0;
		}
		var start = new Date(checkIn + 'T00:00:00');
		var end = new Date(checkOut + 'T00:00:00');
		if (isNaN(start.getTime()) || isNaN(end.getTime()) || end <= start) {
			return 0;
		}
		return Math.round((end.getTime() - start.getTime()) / 86400000);
	}

	function maxNightsMessage(root, checkIn, checkOut) {
		var maxNights = Number(root.getAttribute('data-max-nights') || 0);
		if (maxNights <= 0) {
			return '';
		}
		var nights = stayNights(checkIn, checkOut);
		if (nights > maxNights) {
			var i18n = (window.rhApp && rhApp.i18n) || {};
			return (i18n.maxNights || 'This stay cannot exceed %d night(s).').replace('%d', String(maxNights));
		}
		return '';
	}

	function maxReservationDate(root) {
		return (root && root.getAttribute('data-max-date')) || '';
	}

	function maxDateMessage(root, checkIn, checkOut) {
		var maxDate = maxReservationDate(root);
		if (!maxDate || (!checkIn && !checkOut)) {
			return '';
		}
		if ((checkIn && checkIn > maxDate) || (checkOut && checkOut > maxDate)) {
			var i18n = (window.rhApp && rhApp.i18n) || {};
			return (i18n.maxDate || 'Reservations cannot extend beyond %s.').replace('%s', maxDate);
		}
		return '';
	}

	function stayLimitMessage(root, checkIn, checkOut, item) {
		return minNightsMessage(root, checkIn, checkOut, item) || maxNightsMessage(root, checkIn, checkOut) || maxDateMessage(root, checkIn, checkOut);
	}

	function gapOverrideMap(root, item) {
		var map = {};
		var dates = [];
		if (item && item.gap_overrides) {
			dates = item.gap_overrides;
		} else {
			var raw = {};
			try {
				raw = JSON.parse((root && root.getAttribute('data-gap-overrides')) || '{}') || {};
			} catch (err) {
				raw = {};
			}
			var condoId = (item && item.id) || (root && root.getAttribute('data-condo-id')) || '';
			if (condoId && raw[condoId]) {
				dates = raw[condoId];
			} else if (condoId && raw[String(condoId)]) {
				dates = raw[String(condoId)];
			} else {
				Object.keys(raw).forEach(function (id) {
					(raw[id] || []).forEach(function (date) {
						map[date] = map[date] || [];
						map[date].push(String(id));
					});
				});
				return map;
			}
		}
		(dates || []).forEach(function (date) {
			map[date] = true;
		});
		return map;
	}

	function stayCoveredByGapOverride(root, checkIn, checkOut, item) {
		var nights = [];
		var cursor = checkIn;
		while (cursor && checkOut && cursor < checkOut) {
			nights.push(cursor);
			cursor = addDays(cursor, 1);
		}
		if (!nights.length) {
			return false;
		}
		var condoId = (item && item.id) || (root && root.getAttribute('data-condo-id')) || '';
		var overrides = gapOverrideMap(root, item);
		if (condoId) {
			return nights.every(function (night) {
				return !!overrides[night];
			});
		}
		var units = null;
		nights.forEach(function (night) {
			var ids = overrides[night] || [];
			units = units === null ? ids.slice() : units.filter(function (id) {
				return ids.indexOf(id) !== -1;
			});
		});
		return !!(units && units.length);
	}

	function minNightsMessage(root, checkIn, checkOut, item) {
		var minNights = Number((item && item.min_nights) || root.getAttribute('data-min-nights') || 0);
		if (minNights <= 0) {
			return '';
		}
		var nights = stayNights(checkIn, checkOut);
		if (nights > 0 && nights < minNights) {
			if (stayCoveredByGapOverride(root, checkIn, checkOut, item)) {
				return '';
			}
			var i18n = (window.rhApp && rhApp.i18n) || {};
			return (i18n.minNights || 'This stay requires at least %d night(s).').replace('%d', String(minNights));
		}
		return '';
	}

	function currentStayCounts(root, stay) {
		var form = qs(root, '.rh-search-form');
		return {
			adults: Math.max(1, Number((form && form.adults.value) || stay.adults || 1)),
			children: Math.max(0, Number((form && form.children.value) || stay.children || 0))
		};
	}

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

	function parseYmd(value) {
		if (!value) {
			return null;
		}
		var parts = String(value).split('-');
		if (parts.length !== 3) {
			return null;
		}
		return new Date(Number(parts[0]), Number(parts[1]) - 1, Number(parts[2]));
	}

	function addDays(value, days) {
		var date = parseYmd(value);
		if (!date) {
			return '';
		}
		date.setDate(date.getDate() + days);
		return ymd(date);
	}

	function reservedMap(dates) {
		var map = {};
		(dates || []).forEach(function (date) {
			map[date] = true;
		});
		return map;
	}

	function stayHasReservedNight(reserved, checkIn, checkOut) {
		var cursor = checkIn;
		while (cursor && checkOut && cursor < checkOut) {
			if (reserved[cursor]) {
				return true;
			}
			cursor = addDays(cursor, 1);
		}
		return false;
	}

	function stayHasGapDay(gapDays, checkIn, checkOut) {
		var cursor = checkIn;
		while (cursor && checkOut && cursor < checkOut) {
			if (gapDays[cursor]) {
				return true;
			}
			cursor = addDays(cursor, 1);
		}
		return false;
	}

	function initAvailabilityCalendars(root) {
		var wrap = qs(root, '[data-rh-availability]');
		var form = qs(root, '.rh-search-form');
		if (!wrap || !form) {
			return;
		}
		var i18n = (window.rhApp && rhApp.i18n) || {};
		var weekdays = i18n.weekdays || ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
		var condoId = root.getAttribute('data-condo-id') || '';
		var query = 'availability';
		if (condoId) {
			query += '?condo_id=' + encodeURIComponent(condoId);
		}
		request(query).then(function (payload) {
			var units = {};
			var overrides = {};
			(payload.units || []).forEach(function (unit) {
				units[String(unit.id)] = unit;
				overrides[String(unit.id)] = unit.gap_overrides || [];
			});
			if (root) {
				root.setAttribute('data-gap-overrides', JSON.stringify(overrides));
			}
			wrap.querySelectorAll('.rh-availability-cal').forEach(function (cal) {
				var unit = units[cal.getAttribute('data-condo-id')] || {};
				renderAvailabilityCalendar(root, form, cal, unit, payload.today, weekdays, i18n);
			});
		}).catch(function () {
			wrap.hidden = true;
		});
	}

	function renderAvailabilityCalendar(root, form, cal, unit, todayValue, weekdays, i18n) {
		var reserved = reservedMap(unit.reserved);
		var gapDays = reservedMap(unit.gap_days);
		var today = parseYmd(todayValue) || startOfDay(new Date());
		var view = new Date(today.getFullYear(), today.getMonth(), 1);
		var rangeStart = form.check_in.value || '';
		var rangeEnd = form.check_out.value || '';
		var title = cal.getAttribute('data-title') || unit.title || unit.name || '';
		var selectingEnd = false;

		function paintSelection() {
			cal.querySelectorAll('.rh-pricing-grid td[data-date]').forEach(function (cell) {
				var date = cell.getAttribute('data-date');
				var inStay = !!(rangeStart && rangeEnd && date >= rangeStart && date < rangeEnd);
				var isStart = date === rangeStart;
				var isEnd = date === rangeEnd;
				var markEnd = isStart || isEnd;
				cell.classList.toggle('is-selected', inStay || markEnd);
				cell.classList.toggle('is-range-start', isStart);
				cell.classList.toggle('is-range-end', isEnd);
				if (markEnd) {
					cell.style.setProperty('background', '#1b365d', 'important');
					cell.style.setProperty('color', '#fff', 'important');
					cell.style.setProperty('box-shadow', 'inset 0 0 0 2px #1b365d', 'important');
					cell.style.setProperty('font-weight', '600', 'important');
				} else {
					cell.style.removeProperty('background');
					cell.style.removeProperty('color');
					cell.style.removeProperty('box-shadow');
					cell.style.removeProperty('font-weight');
				}
			});
		}

		function syncForm() {
			if (rangeStart) {
				form.check_in.value = rangeStart;
				form.check_out.min = rangeStart;
			}
			if (rangeEnd) {
				form.check_out.value = rangeEnd;
			}
			root.dispatchEvent(new CustomEvent('rh-stay-change'));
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
				var key = ymd(date);
				var classes = [];
				if (sameDay(date, today)) {
					classes.push('is-today');
				}
				if (date.getDay() === 0 || date.getDay() === 6) {
					classes.push('is-weekend');
				}
				var maxDate = maxReservationDate(root);
				if (date < today || (maxDate && key > maxDate)) {
					classes.push('is-past');
				}
				if (reserved[key]) {
					classes.push('is-reserved');
				} else if (gapDays[key] && date >= today && (!maxDate || key <= maxDate)) {
					classes.push('is-gap-day');
				} else if (date >= today && (!maxDate || key <= maxDate)) {
					classes.push('is-available');
				}
				html += '<td data-date="' + key + '"' + (classes.length ? ' class="' + classes.join(' ') + '"' : '') + '><span>' + day + '</span></td>';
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
			var html = '';
			if (title) {
				html += '<h3>' + escapeHtml(title) + '</h3>';
			}
			html += '<div class="rh-cal-toolbar">';
			html += '<button type="button" class="rh-cal-nav rh-pricing-prev" aria-label="' + (i18n.prev || 'Previous month') + '">&larr;</button>';
			html += '<strong class="rh-cal-month">' + monthLabel(view) + ' – ' + monthLabel(next) + '</strong>';
			html += '<button type="button" class="rh-cal-nav rh-pricing-next" aria-label="' + (i18n.next || 'Next month') + '">&rarr;</button>';
			html += '<button type="button" class="rh-cal-nav rh-pricing-today">' + (i18n.today || 'Today') + '</button>';
			html += '</div>';
			html += '<div class="rh-pricing-months">';
			html += renderMonth(view.getFullYear(), view.getMonth());
			html += renderMonth(next.getFullYear(), next.getMonth());
			html += '</div>';
			html += '<p class="rh-cal-legend"><span><i class="rh-cal-swatch is-available"></i>' + (i18n.available || 'Available') + '</span>';
			html += '<span><i class="rh-cal-swatch is-reserved"></i>' + (i18n.reserved || 'Reserved or blocked') + '</span>';
			html += '<span><i class="rh-cal-swatch is-gap-day"></i>' + (i18n.gapDay || 'Gap day') + '</span></p>';
			html += '<p class="rh-cal-help">' + (i18n.calHelp || 'Click a check-in date and a check-out date on the calendar.') + '</p>';
			cal.innerHTML = html;

			cal.querySelector('.rh-pricing-prev').addEventListener('click', function () {
				view = new Date(view.getFullYear(), view.getMonth() - 1, 1);
				render();
			});
			cal.querySelector('.rh-pricing-next').addEventListener('click', function () {
				view = new Date(view.getFullYear(), view.getMonth() + 1, 1);
				render();
			});
			cal.querySelector('.rh-pricing-today').addEventListener('click', function () {
				view = new Date(today.getFullYear(), today.getMonth(), 1);
				render();
			});
			paintSelection();
		}

		function selectDate(date) {
			var clicked = parseYmd(date);
			if (!clicked || clicked < today) {
				return;
			}
			var horizonError = maxDateMessage(root, date, date);
			if (horizonError) {
				showAlert(root, horizonError);
				return;
			}
			if (!selectingEnd || !rangeStart) {
				if (reserved[date]) {
					showAlert(root, i18n.calReserved || 'Those dates include a reserved or blocked night.');
					return;
				}
				if (gapDays[date]) {
					showAlert(root, minNightsMessage(root, date, addDays(date, 1)) || (i18n.calGapDay || 'Those dates include a gap day that cannot be reserved.'));
					return;
				}
				horizonError = maxDateMessage(root, date, addDays(date, 1));
				if (horizonError) {
					showAlert(root, horizonError);
					return;
				}
				rangeStart = date;
				rangeEnd = addDays(date, 1);
				selectingEnd = true;
				showAlert(root, '');
				syncForm();
				paintSelection();
				return;
			}
			var checkIn = rangeStart;
			var checkOut = date;
			if (checkOut <= checkIn) {
				if (reserved[date]) {
					showAlert(root, i18n.calReserved || 'Those dates include a reserved or blocked night.');
					return;
				}
				if (gapDays[date]) {
					showAlert(root, minNightsMessage(root, date, addDays(date, 1)) || (i18n.calGapDay || 'Those dates include a gap day that cannot be reserved.'));
					return;
				}
				horizonError = maxDateMessage(root, date, addDays(date, 1));
				if (horizonError) {
					showAlert(root, horizonError);
					return;
				}
				rangeStart = date;
				rangeEnd = addDays(date, 1);
				syncForm();
				paintSelection();
				return;
			}
			horizonError = maxDateMessage(root, checkIn, checkOut);
			if (horizonError) {
				showAlert(root, horizonError);
				return;
			}
			if (stayHasReservedNight(reserved, checkIn, checkOut)) {
				showAlert(root, i18n.calReserved || 'Those dates include a reserved or blocked night.');
				return;
			}
			if (stayHasGapDay(gapDays, checkIn, checkOut)) {
				showAlert(root, minNightsMessage(root, checkIn, checkOut) || (i18n.calGapDay || 'Those dates include a gap day that cannot be reserved.'));
				return;
			}
			rangeEnd = checkOut;
			selectingEnd = false;
			showAlert(root, '');
			syncForm();
			paintSelection();
		}

		function pickCalendarDate(ev) {
			var cell = ev.target.closest('td[data-date]');
			if (!cell || !cal.contains(cell)) {
				return;
			}
			selectDate(cell.getAttribute('data-date'));
			paintSelection();
		}

		var lastTouchPick = 0;
		cal.addEventListener('pointerup', function (ev) {
			if (ev.pointerType === 'mouse') {
				return;
			}
			lastTouchPick = Date.now();
			pickCalendarDate(ev);
		});
		cal.addEventListener('click', function (ev) {
			if (Date.now() - lastTouchPick < 700) {
				ev.preventDefault();
				return;
			}
			pickCalendarDate(ev);
		});

		function readFormStay() {
			rangeStart = form.check_in.value || '';
			rangeEnd = form.check_out.value || '';
			selectingEnd = false;
			paintSelection();
		}

		form.check_in.addEventListener('change', readFormStay);
		form.check_out.addEventListener('change', readFormStay);
		root.addEventListener('rh-stay-change', function () {
			rangeStart = form.check_in.value || '';
			rangeEnd = form.check_out.value || '';
			paintSelection();
		});

		render();
	}

	function bindSearch(root) {
		var form = qs(root, '.rh-search-form');
		if (!form) {
			return;
		}
		initAvailabilityCalendars(root);
		form.check_in.addEventListener('change', function () {
			if (!form.check_in.value) {
				return;
			}
			form.check_out.min = form.check_in.value;
			var maxDate = maxReservationDate(root);
			if (maxDate) {
				form.check_in.max = maxDate;
				form.check_out.max = maxDate;
			}
			if (!form.check_out.value || form.check_out.value <= form.check_in.value) {
				form.check_out.value = addDays(form.check_in.value, 1);
			}
			var limitError = maxDateMessage(root, form.check_in.value, form.check_out.value);
			if (limitError) {
				showAlert(root, limitError);
			}
		});
		form.addEventListener('submit', function (ev) {
			ev.preventDefault();
			showAlert(root, '');
			qs(root, '.rh-checkout').hidden = true;
			qs(root, '.rh-results').hidden = true;
			var stay = {
				check_in: form.check_in.value,
				check_out: form.check_out.value,
				adults: form.adults.value,
				children: form.children.value
			};
			var occupancyError = occupancyMessage(root, Number(stay.adults || 0), Number(stay.children || 0));
			if (occupancyError) {
				showAlert(root, occupancyError);
				return;
			}
			var nightsError = stayLimitMessage(root, stay.check_in, stay.check_out);
			if (nightsError) {
				showAlert(root, nightsError);
				return;
			}
			var condoId = root.getAttribute('data-condo-id') || '';
			var query = 'search?check_in=' + encodeURIComponent(stay.check_in) +
				'&check_out=' + encodeURIComponent(stay.check_out) +
				'&adults=' + encodeURIComponent(stay.adults) +
				'&children=' + encodeURIComponent(stay.children);
			if (condoId) {
				query += '&condo_id=' + encodeURIComponent(condoId);
			}
			request(query).then(function (payload) {
				renderResults(root, payload, stay);
			}).catch(function (err) {
				showAlert(root, err.message);
			});
		});
	}

	function closeAccountCheckout(root) {
		var box = qs(root, '.rh-checkout');
		if (box) {
			box.hidden = true;
			box.innerHTML = '';
		}
		root.querySelectorAll('.rh-account-head, .rh-account-card').forEach(function (el) {
			el.hidden = false;
		});
		setReservationCode(root, '');
		showAlert(root, '');
	}

	function openAccountCheckout(root, code) {
		var box = qs(root, '.rh-checkout');
		if (!box) {
			return;
		}
		showAlert(root, '');
		refreshNonce().then(function (nonce) {
			return request('checkout/resume', {
				method: 'POST',
				body: {
					nonce: nonce,
					code: code
				}
			});
		}).then(function (result) {
			root.querySelectorAll('.rh-account-head, .rh-account-card').forEach(function (el) {
				el.hidden = true;
			});
			box.hidden = false;
			afterCheckout(root, box, result, {
				id: result.reservation.accommodation_id,
				title: result.reservation.accommodation_title
			}, {
				check_in: result.reservation.check_in,
				check_out: result.reservation.check_out,
				adults: result.reservation.adults,
				children: result.reservation.children
			});
			if (box.scrollIntoView) {
				box.scrollIntoView({ block: 'start' });
			}
		}).catch(function (err) {
			showAlert(root, err.message);
		});
	}

	function bindAccount(root) {
		var box = qs(root, '.rh-checkout');
		if (!box) {
			return;
		}
		root.querySelectorAll('.rh-account-pay').forEach(function (btn) {
			btn.addEventListener('click', function () {
				openAccountCheckout(root, btn.getAttribute('data-code') || '');
			});
		});
		var payCode = '';
		try {
			payCode = new URLSearchParams(window.location.search).get('rh_pay') || '';
		} catch (err) {
			payCode = '';
		}
		if (payCode) {
			openAccountCheckout(root, payCode);
		}
	}

	function placePendingBanner() {
		var banner = document.getElementById('rh-pending-home');
		if (!banner) {
			return;
		}
		var menu = document.querySelector('.header-bar') ||
			document.querySelector('nav.top-navigation-right') ||
			document.querySelector('#masthead .main-navigation') ||
			document.querySelector('#masthead');
		if (menu && menu.parentNode) {
			menu.parentNode.insertBefore(banner, menu.nextSibling);
		}
		banner.hidden = false;
	}

	function bindConfirm(root) {
		var code = root.getAttribute('data-code');
		var i18n = rhApp.i18n || {};
		var returned = false;
		var tries = 0;
		var maxTries = 20;
		try {
			var payFrom = new URLSearchParams(window.location.search).get('rh_pay') || '';
			returned = 'paypal' === payFrom || 'stripe' === payFrom;
		} catch (err) {
			returned = false;
		}
		function isWaiting(row) {
			return returned && 'pending' === row.status && !(Number(row.amount_paid) > 0) && ('paypal' === row.gateway || 'stripe' === row.gateway);
		}
		function paymentNote(row) {
			if (row.venmo_expired) {
				return i18n.venmoExpired || 'The Venmo payment deadline passed, so this reservation expired. If you already paid, contact us with your reservation code.';
			}
			if ('pending' !== row.status) {
				return '';
			}
			if (Number(row.amount_paid) > 0) {
				return i18n.payReview || 'We received your payment and are reviewing this reservation. Please do not pay again. We will contact you shortly.';
			}
			if (row.reopened) {
				return i18n.reopened || 'We are reviewing this reservation. Please contact us with any questions about payment.';
			}
			if ('venmo' === row.gateway && !row.venmo_reported) {
				return i18n.venmoUnreported || 'Your reservation is pending. Use the link in your Venmo payment email to report your payment before the deadline.';
			}
			if ('venmo' === row.gateway) {
				return i18n.venmoPending || 'Your reservation is pending while we verify your Venmo payment. We will email you once it is confirmed.';
			}
			if (isWaiting(row)) {
				return tries < maxTries
					? (i18n.payWaiting || 'We are waiting for your payment to be confirmed. This page will update automatically.')
					: (i18n.payDelayed || 'Your payment has not been confirmed yet. If you paid, please do not pay again. We will email you once your reservation is confirmed.');
			}
			return '';
		}
		function paint(row) {
			var card = qs(root, '.rh-confirm-card');
			var note = paymentNote(row);
			var loading = code ? qs(root, ':scope > .rh-muted') : null;
			if (loading) {
				loading.hidden = true;
			}
			card.hidden = false;
			card.innerHTML = '<h3>' + row.code + '</h3><p>' + row.status + '</p>' + (note ? '<p class="rh-zelle-note" role="status">' + escapeHtml(note) + '</p>' : '') + '<p>' + row.accommodation + '</p><p>' + row.check_in + ' → ' + row.check_out + '</p>' + totalsList({
				subtotal: row.subtotal,
				coupon_code: row.coupon_code,
				coupon_discount: row.coupon_discount,
				promotion_percent: row.promotion_percent,
				promotion_discount: row.promotion_discount,
				fees: row.fees,
				fees_total: row.fees_total,
				taxes: row.taxes,
				tax_total: row.tax_total,
				grand_total: row.grand_total,
				amount_due: row.amount_due
			});
		}
		function poll(row) {
			if (!isWaiting(row) || tries >= maxTries) {
				return;
			}
			window.setTimeout(function () {
				tries++;
				lookupReservation(row.code).then(function (next) {
					next = next || row;
					if (!isWaiting(next) || tries >= maxTries) {
						paint(next);
						return;
					}
					poll(next);
				});
			}, 3000);
		}
		function load(value) {
			request('reservation/' + encodeURIComponent(value)).then(function (row) {
				paint(row);
				poll(row);
			}).catch(function (err) {
				showAlert(root, err.message);
			});
		}
		if (code) {
			load(code);
		}
		var form = qs(root, '.rh-lookup-form');
		if (form) {
			form.addEventListener('submit', function (ev) {
				ev.preventDefault();
				load(form.code.value);
			});
		}
	}

	function bindReviewFilter(root) {
		var select = root.querySelector('.rh-review-filter');
		if (!select) {
			return;
		}
		var items = root.querySelectorAll('.rh-review');
		var empty = root.querySelector('.rh-review-filter-empty');
		var limit = parseInt(root.getAttribute('data-rh-review-limit'), 10) || 0;
		function apply() {
			var shown = 0;
			var last = null;
			items.forEach(function (item) {
				var match = (!select.value || item.getAttribute('data-rh-unit') === select.value) && (!limit || shown < limit);
				item.hidden = !match;
				item.classList.remove('is-last');
				if (match) {
					shown++;
					last = item;
				}
			});
			if (last) {
				last.classList.add('is-last');
			}
			if (empty) {
				empty.hidden = shown > 0;
			}
		}
		function reset() {
			select.value = '';
			apply();
		}
		select.addEventListener('change', apply);
		window.addEventListener('pageshow', function (ev) {
			if (!ev.persisted) {
				reset();
			}
		});
		reset();
	}

	document.addEventListener('DOMContentLoaded', function () {
		document.querySelectorAll('.rh-comments-list').forEach(bindReviewFilter);
		if (!window.rhApp) {
			return;
		}
		document.querySelectorAll('[data-rh-wizard="search"]').forEach(bindSearch);
		document.querySelectorAll('[data-rh-wizard="confirm"]').forEach(bindConfirm);
		document.querySelectorAll('.rh-account').forEach(bindAccount);
		placePendingBanner();
		handleAbandonedGateway(false);
	});
	window.addEventListener('pageshow', function (ev) {
		handleAbandonedGateway(!!ev.persisted);
	});
})();
