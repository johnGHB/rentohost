(function ($) {
	'use strict';
	$(function () {
		var $promoPeriod = $('.rh-promotion-period');
		var $promoRestart = $('.rh-promotion-restart');
		var savedPromoPeriod = $promoPeriod.val();
		function syncPromotionDates() {
			var option = $promoPeriod.find('option:selected');
			var samePeriod = $promoPeriod.val() === savedPromoPeriod;
			var prefix = samePeriod && $promoRestart.find('input').is(':checked') ? 'data-fresh-' : 'data-';
			$promoRestart.prop('hidden', !samePeriod);
			$('.rh-promotion-dates').prop('hidden', !option.attr(prefix + 'start'));
			$('.rh-promotion-start').text(option.attr(prefix + 'start'));
			$('.rh-promotion-end').text(option.attr(prefix + 'end'));
		}
		if ($promoPeriod.length) {
			$promoPeriod.add($promoRestart.find('input')).on('change', syncPromotionDates);
			syncPromotionDates();
		}

		function legacyCopy(text) {
			var field = document.createElement('textarea');
			var copied = false;
			field.value = text;
			field.setAttribute('readonly', '');
			field.style.position = 'fixed';
			field.style.top = '0';
			field.style.opacity = '0';
			document.body.appendChild(field);
			field.select();
			try {
				copied = document.execCommand('copy');
			} catch (err) {
				copied = false;
			}
			document.body.removeChild(field);
			return copied;
		}

		$('.rh-copy-link').on('click', function () {
			var button = this;
			var text = button.getAttribute('data-copy');
			if (!button.hasAttribute('data-label')) {
				button.setAttribute('data-label', button.textContent);
			}
			function done(copied) {
				button.textContent = button.getAttribute(copied ? 'data-copied' : 'data-failed');
				button.focus({ preventScroll: true });
				clearTimeout(button.rhCopyTimer);
				button.rhCopyTimer = setTimeout(function () {
					button.textContent = button.getAttribute('data-label');
				}, 2000);
			}
			if (navigator.clipboard && window.isSecureContext) {
				navigator.clipboard.writeText(text).then(function () {
					done(true);
				}, function () {
					done(legacyCopy(text));
				});
			} else {
				done(legacyCopy(text));
			}
		});

		$('.rh-channel-color-select select').on('change', function () {
			$(this).siblings('.rh-channel-color-swatch').css('background', this.value);
		});

		function galleryIds(input) {
			var ids = [];
			(input.val() || '').split(',').forEach(function (value) {
				var id = parseInt(value, 10);
				if (id > 0 && ids.indexOf(id) === -1) {
					ids.push(id);
				}
			});
			return ids;
		}

		function addGalleryMedia(frame, ids, preview) {
			frame.state().get('selection').each(function (att) {
				var id = parseInt(att.id, 10);
				if (id > 0 && ids.indexOf(id) === -1) {
					ids.push(id);
					preview.append(galleryThumb(att));
				}
			});
			return ids;
		}

		function galleryThumb(att) {
			var sizes = att.attributes.sizes;
			return $('<img alt="" />').attr('src', sizes && sizes.thumbnail ? sizes.thumbnail.url : att.attributes.url);
		}

		function galleryFrame(button, multiple) {
			return wp.media({
				title: button.attr('data-title'),
				button: { text: button.attr('data-button') },
				multiple: multiple,
				library: { type: 'image' }
			});
		}

		$('.rh-aboutme-photo-field').each(function () {
			var field = $(this);
			var input = field.find('.rh-aboutme-photo-id');
			var preview = field.find('.rh-aboutme-photo-preview');
			var select = field.find('.rh-aboutme-photo-select');
			var remove = field.find('.rh-aboutme-photo-remove');
			function setPhoto(id, src) {
				input.val(id);
				if (src) {
					preview.attr('src', src);
				} else {
					preview.removeAttr('src');
				}
				preview.add(remove).prop('hidden', !src);
			}
			select.on('click', function () {
				if (typeof wp === 'undefined' || !wp.media) {
					return;
				}
				var frame = galleryFrame(select, false);
				frame.on('select', function () {
					var att = frame.state().get('selection').first().toJSON();
					setPhoto(att.id, att.sizes && att.sizes.thumbnail ? att.sizes.thumbnail.url : att.url);
				});
				frame.open();
			});
			remove.on('click', function () {
				setPhoto(0, '');
				select.trigger('focus');
			});
		});

		$('.rh-add-gallery').on('click', function (e) {
			e.preventDefault();
			var button = $(this);
			var input = button.siblings('.rh-gallery-ids');
			var preview = button.closest('.rh-metabox').find('.rh-gallery-preview');
			var frame = galleryFrame(button, 'add');
			var existing = galleryIds(input);
			var library = frame.state('library').get('library');
			library.filters.rhGallery = function (att) {
				return existing.indexOf(parseInt(att.id, 10)) === -1;
			};
			library.remove(library.filter(function (att) {
				return !library.filters.rhGallery(att);
			}));
			frame.on('select', function () {
				input.val(addGalleryMedia(frame, galleryIds(input), preview).join(','));
			});
			frame.open();
		});

		function editGallery(button) {
			var input = button.siblings('.rh-gallery-ids');
			var preview = button.closest('.rh-metabox').find('.rh-gallery-preview');
			var selected = galleryIds(input);
			var frame = galleryFrame(button, true);
			frame.on('open', function () {
				var selection = frame.state().get('selection');
				selected.forEach(function (id) {
					var att = wp.media.attachment(id);
					att.fetch();
					selection.add(att);
				});
			});
			frame.on('select', function () {
				preview.empty();
				input.val(addGalleryMedia(frame, [], preview).join(','));
			});
			frame.open();
		}

		$('.rh-edit-gallery').on('click', function (e) {
			e.preventDefault();
			var button = $(this);
			var help = button.data('rhHelp');
			if (!help) {
				help = button.closest('.rh-metabox').find('.rh-gallery-help')[0];
				if (!help || typeof help.showModal !== 'function') {
					editGallery(button);
					return;
				}
				button.data('rhHelp', help);
				document.body.appendChild(help);
				$(help).find('.rh-gallery-help-cancel').on('click', function () {
					help.close();
				});
				$(help).find('.rh-gallery-help-continue').on('click', function () {
					help.close();
					editGallery(button);
				});
				$(help).on('click', function (ev) {
					var box = help.getBoundingClientRect();
					if (ev.target === help && (ev.clientX < box.left || ev.clientX > box.right || ev.clientY < box.top || ev.clientY > box.bottom)) {
						help.close();
					}
				});
			}
			help.showModal();
		});

		$(document).on('click', '.rh-insert-text-image, .rh-insert-image-text', function (e) {
			e.preventDefault();
			if (typeof wp === 'undefined' || !wp.media) {
				return;
			}
			var tag = $(this).hasClass('rh-insert-text-image') ? 'rbh_text_image' : 'rbh_image_text';
			var frame = wp.media({
				title: 'Select image',
				button: { text: 'Use this image' },
				multiple: false,
				library: { type: 'image' }
			});
			frame.on('select', function () {
				var att = frame.state().get('selection').first().toJSON();
				var alt = String(att.alt || '').replace(/"/g, '');
				var shortcode = '[' + tag + ' id="' + att.id + '"' + (alt ? ' alt="' + alt + '"' : '') + ']Enter text here[/' + tag + ']';
				if (wp.media.editor && typeof wp.media.editor.insert === 'function') {
					wp.media.editor.insert(shortcode);
				} else if (typeof window.send_to_editor === 'function') {
					window.send_to_editor(shortcode);
				}
			});
			frame.open();
		});

		var rules = document.getElementById('rh-cancel-rules');
		var addRule = document.getElementById('rh-add-cancel-rule');
		var template = document.getElementById('rh-cancel-rule-template');
		if (rules && addRule && template) {
			var nextIndex = rules.querySelectorAll('.rh-cancel-rule').length;
			addRule.addEventListener('click', function () {
				var html = template.innerHTML.replace(/__i__/g, String(nextIndex));
				nextIndex += 1;
				rules.insertAdjacentHTML('beforeend', html);
			});
			rules.addEventListener('click', function (event) {
				var button = event.target.closest('.rh-remove-cancel-rule');
				if (!button) {
					return;
				}
				var row = button.closest('.rh-cancel-rule');
				if (row) {
					row.remove();
				}
			});
		}

		var coupons = document.getElementById('rh-coupons');
		var addCoupon = document.getElementById('rh-add-coupon');
		var couponTemplate = document.getElementById('rh-coupon-template');
		function setCouponGroupEnabled(group, enabled) {
			if (!group) {
				return;
			}
			group.querySelectorAll('input, select').forEach(function (field) {
				field.disabled = !enabled;
			});
		}
		function syncCouponExpiry(row) {
			if (!row) {
				return;
			}
			var type = row.querySelector('.rh-coupon-expiry-type');
			var period = row.querySelector('.rh-coupon-period');
			var date = row.querySelector('.rh-coupon-date');
			var start = row.querySelector('.rh-coupon-start');
			var range = row.querySelector('.rh-coupon-range');
			var value = type ? type.value : 'period';
			var isPeriod = value === 'period';
			var isDate = value === 'date';
			var isRange = value === 'range';
			if (period) {
				period.hidden = !isPeriod;
			}
			if (date) {
				date.hidden = !isDate;
			}
			if (start) {
				start.hidden = !isPeriod;
			}
			if (range) {
				range.hidden = !isRange;
			}
			setCouponGroupEnabled(period, isPeriod);
			setCouponGroupEnabled(date, isDate);
			setCouponGroupEnabled(range, isRange);
		}
		function syncCouponDiscount(row) {
			if (!row) {
				return;
			}
			var type = row.querySelector('.rh-coupon-discount-type');
			var percent = row.querySelector('.rh-coupon-percent');
			var fixed = row.querySelector('.rh-coupon-fixed');
			var isFixed = type && type.value === 'fixed';
			if (percent) {
				percent.hidden = isFixed;
			}
			if (fixed) {
				fixed.hidden = !isFixed;
			}
			setCouponGroupEnabled(percent, !isFixed);
			setCouponGroupEnabled(fixed, isFixed);
		}
		function syncCouponRow(row) {
			syncCouponExpiry(row);
			syncCouponDiscount(row);
		}
		if (coupons && addCoupon && couponTemplate) {
			var nextCoupon = coupons.querySelectorAll('.rh-coupon').length;
			coupons.querySelectorAll('.rh-coupon').forEach(syncCouponRow);
			addCoupon.addEventListener('click', function () {
				var html = couponTemplate.innerHTML.replace(/__i__/g, String(nextCoupon));
				nextCoupon += 1;
				coupons.insertAdjacentHTML('beforeend', html);
				syncCouponRow(coupons.lastElementChild);
			});
			coupons.addEventListener('change', function (event) {
				if (event.target.classList.contains('rh-coupon-expiry-type')) {
					syncCouponExpiry(event.target.closest('.rh-coupon'));
				}
				if (event.target.classList.contains('rh-coupon-discount-type')) {
					syncCouponDiscount(event.target.closest('.rh-coupon'));
				}
			});
			coupons.addEventListener('click', function (event) {
				var button = event.target.closest('.rh-remove-coupon');
				if (!button) {
					return;
				}
				var row = button.closest('.rh-coupon');
				if (row) {
					row.remove();
				}
			});
		}

		function currentScroll() {
			return window.pageYOffset || document.documentElement.scrollTop || 0;
		}
		function saveFeesScroll() {
			try {
				sessionStorage.setItem('rhFeesScroll', String(currentScroll()));
			} catch (e) {}
		}
		function restoreFeesScroll() {
			var raw = null;
			try {
				raw = sessionStorage.getItem('rhFeesScroll');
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
		function clearFeesScroll() {
			try {
				sessionStorage.removeItem('rhFeesScroll');
			} catch (e) {}
		}
		document.querySelectorAll('.rh-fees-edit').forEach(function (link) {
			link.addEventListener('click', saveFeesScroll);
		});
		restoreFeesScroll();
		window.requestAnimationFrame(function () {
			restoreFeesScroll();
			clearFeesScroll();
		});

		var bulkForm = document.getElementById('rh-reservations-bulk');
		var selectAll = document.getElementById('rh-reservations-all');
		var i18n = (window.rhAdmin && window.rhAdmin.i18n) || {};
		function reservationChecks() {
			return document.querySelectorAll('input[name="reservation_ids[]"]');
		}
		if (selectAll) {
			selectAll.addEventListener('change', function () {
				reservationChecks().forEach(function (input) {
					input.checked = selectAll.checked;
				});
			});
		}
		var refundModal = document.getElementById('rh-refund-modal');
		var refundReady = false;
		function closeRefundModal() {
			if (refundModal) {
				refundModal.hidden = true;
			}
		}
		function openRefundModal() {
			if (!refundModal) {
				return;
			}
			var amount = document.getElementById('rh-refund-amount');
			var description = document.getElementById('rh-refund-description');
			var error = document.getElementById('rh-refund-error');
			if (amount) {
				amount.value = '';
			}
			if (description) {
				description.value = '';
			}
			if (error) {
				error.hidden = true;
				error.textContent = '';
			}
			refundModal.hidden = false;
			if (amount) {
				amount.focus();
			}
		}
		if (bulkForm) {
			bulkForm.addEventListener('submit', function (ev) {
				var action = bulkForm.querySelector('[name="rh_bulk_action"]');
				var checked = document.querySelectorAll('input[name="reservation_ids[]"]:checked');
				if (!action || !action.value) {
					ev.preventDefault();
					window.alert(i18n.bulkAction || 'Select an action.');
					return;
				}
				if ('create' === action.value) {
					return;
				}
				if (!checked.length) {
					ev.preventDefault();
					window.alert(i18n.bulkNone || 'Select at least one reservation.');
					return;
				}
				if ('refund' === action.value && !refundReady) {
					ev.preventDefault();
					openRefundModal();
					return;
				}
				if ('delete' === action.value && !window.confirm(i18n.bulkDelete || 'Delete the selected reservations? This cannot be undone.')) {
					ev.preventDefault();
				}
			});
		}
		if (refundModal && bulkForm) {
			var refundCancel = refundModal.querySelector('.rh-refund-cancel');
			var refundSubmit = refundModal.querySelector('.rh-refund-submit');
			if (refundCancel) {
				refundCancel.addEventListener('click', closeRefundModal);
			}
			refundModal.addEventListener('click', function (ev) {
				if (ev.target === refundModal) {
					closeRefundModal();
				}
			});
			if (refundSubmit) {
				refundSubmit.addEventListener('click', function () {
					var amountInput = document.getElementById('rh-refund-amount');
					var descriptionInput = document.getElementById('rh-refund-description');
					var amountValue = document.getElementById('rh-refund-amount-value');
					var descriptionValue = document.getElementById('rh-refund-description-value');
					var error = document.getElementById('rh-refund-error');
					var amount = amountInput ? parseFloat(amountInput.value) : NaN;
					var description = descriptionInput ? descriptionInput.value.trim() : '';
					if (!(amount > 0) || !description) {
						if (error) {
							error.hidden = false;
							error.textContent = i18n.refundNeed || 'Enter a refund amount and description.';
						}
						return;
					}
					if (amountValue) {
						amountValue.value = String(amount);
					}
					if (descriptionValue) {
						descriptionValue.value = description;
					}
					refundReady = true;
					closeRefundModal();
					if (typeof bulkForm.requestSubmit === 'function') {
						bulkForm.requestSubmit();
					} else {
						bulkForm.submit();
					}
				});
			}
		}
		var createForm = document.getElementById('rh-create-reservation');
		if (createForm) {
			var unitSelect = createForm.querySelector('[name="unit_id"]');
			var createHint = document.getElementById('rh-create-hint');
			function syncCreateHint() {
				if (!createHint) {
					return;
				}
				createHint.hidden = !(unitSelect && unitSelect.value);
			}
			if (unitSelect) {
				unitSelect.addEventListener('change', syncCreateHint);
			}
			syncCreateHint();
			createForm.addEventListener('submit', function (ev) {
				var unit = createForm.querySelector('[name="unit_id"]');
				if (!unit || !unit.value) {
					ev.preventDefault();
					window.alert(i18n.createUnit || 'Select a condo unit.');
				}
			});
		}

		var importButton = document.getElementById('rh-import-prices');
		var importModal = document.getElementById('rh-import-prices-modal');
		var importCancel = document.getElementById('rh-import-prices-cancel');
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

		var deleteAll = document.getElementById('rh-delete-all-rules');
		if (deleteAll) {
			deleteAll.addEventListener('submit', function (ev) {
				if (!window.confirm('Delete all price rules for this condo unit?')) {
					ev.preventDefault();
				}
			});
		}
	});
})(jQuery);
