(function () {
	'use strict';

	var SELECTOR = '.rh-app input[type="number"], .rh-admin input[type="number"], .post-type-rh_condo_unit input[type="number"]';

	function syncButtons(input) {
		var wrap = input.closest('.rh-number-stepper');
		if (!wrap) {
			return;
		}
		var disabled = input.disabled || input.readOnly;
		wrap.querySelectorAll('button').forEach(function (button) {
			button.disabled = disabled;
		});
	}

	function stepInput(input, direction) {
		if (input.disabled || input.readOnly) {
			return;
		}
		var step = parseFloat(input.step);
		if (!step || step <= 0) {
			step = 1;
		}
		if (step === 1) {
			var current = parseFloat(input.value);
			if (isNaN(current)) {
				current = input.min !== '' ? parseFloat(input.min) : 0;
			}
			var whole = direction > 0 ? Math.floor(current) + 1 : Math.ceil(current) - 1;
			if (input.min !== '' && whole < parseFloat(input.min)) {
				whole = parseFloat(input.min);
			}
			if (input.max !== '' && whole > parseFloat(input.max)) {
				whole = parseFloat(input.max);
			}
			input.value = String(whole);
		} else {
			try {
				if (direction > 0) {
					input.stepUp();
				} else {
					input.stepDown();
				}
			} catch (err) {
				var next = (parseFloat(input.value) || 0) + direction * step;
				if (input.min !== '' && next < parseFloat(input.min)) {
					next = parseFloat(input.min);
				}
				if (input.max !== '' && next > parseFloat(input.max)) {
					next = parseFloat(input.max);
				}
				input.value = String(next);
			}
		}
		input.dispatchEvent(new Event('input', { bubbles: true }));
		input.dispatchEvent(new Event('change', { bubbles: true }));
		syncButtons(input);
	}

	function clampMin(input) {
		if (!input || input.min === '') {
			return;
		}
		var min = parseFloat(input.min);
		var value = parseFloat(input.value);
		if (!isNaN(min) && !isNaN(value) && value < min) {
			input.value = String(min);
		}
	}

	function clampMax(input) {
		if (!input || input.max === '') {
			return;
		}
		var max = parseFloat(input.max);
		var value = parseFloat(input.value);
		if (!isNaN(max) && !isNaN(value) && value > max) {
			input.value = String(max);
		}
	}

	function snapStep(input) {
		if (!input) {
			return;
		}
		var step = parseFloat(input.step);
		if (!step || step === 1) {
			return;
		}
		var value = parseFloat(input.value);
		if (isNaN(value)) {
			return;
		}
		var min = input.min !== '' ? parseFloat(input.min) : 0;
		var snapped = Math.round((value - min) / step) * step + min;
		if (input.min !== '' && snapped < parseFloat(input.min)) {
			snapped = parseFloat(input.min);
		}
		if (input.max !== '' && snapped > parseFloat(input.max)) {
			snapped = parseFloat(input.max);
		}
		var decimals = (String(step).split('.')[1] || '').length;
		input.value = String(Number(snapped.toFixed(decimals)));
	}

	function preventNegative(input) {
		if (!input || input.dataset.rhMinGuard === '1') {
			return;
		}
		if (input.min === '' || parseFloat(input.min) < 0) {
			return;
		}
		input.dataset.rhMinGuard = '1';
		input.addEventListener('keydown', function (event) {
			if (event.key === '-' || event.key === 'Minus' || event.key === 'Subtract') {
				event.preventDefault();
			}
		});
		input.addEventListener('input', function () {
			clampMin(input);
			clampMax(input);
		});
		input.addEventListener('change', function () {
			clampMin(input);
			clampMax(input);
			snapStep(input);
		});
		input.addEventListener('paste', function () {
			window.setTimeout(function () {
				clampMin(input);
				clampMax(input);
			}, 0);
		});
	}

	function enhance(input) {
		if (!input || input.dataset.rhStepper === '1' || input.closest('.rh-number-stepper')) {
			return;
		}
		input.dataset.rhStepper = '1';
		preventNegative(input);

		var wrap = document.createElement('span');
		wrap.className = 'rh-number-stepper';
		input.parentNode.insertBefore(wrap, input);
		wrap.appendChild(input);

		var controls = document.createElement('span');
		controls.className = 'rh-number-stepper-btns';

		var up = document.createElement('button');
		up.type = 'button';
		up.className = 'rh-number-stepper-up';
		up.setAttribute('aria-label', 'Increase');
		up.tabIndex = -1;
		up.textContent = '▲';

		var down = document.createElement('button');
		down.type = 'button';
		down.className = 'rh-number-stepper-down';
		down.setAttribute('aria-label', 'Decrease');
		down.tabIndex = -1;
		down.textContent = '▼';

		up.addEventListener('click', function (event) {
			event.preventDefault();
			stepInput(input, 1);
			input.focus();
		});
		down.addEventListener('click', function (event) {
			event.preventDefault();
			stepInput(input, -1);
			input.focus();
		});

		controls.appendChild(up);
		controls.appendChild(down);
		wrap.appendChild(controls);
		syncButtons(input);
	}

	function enhanceAll(root) {
		(root || document).querySelectorAll(SELECTOR).forEach(enhance);
	}

	function normalizeFormNumbers(form) {
		if (!form || !form.querySelectorAll) {
			return;
		}
		form.querySelectorAll('input[type="number"]').forEach(function (input) {
			clampMin(input);
			clampMax(input);
			snapStep(input);
		});
	}

	function start() {
		enhanceAll(document);
		document.addEventListener('click', function (event) {
			var button = event.target.closest('button, input[type="submit"]');
			if (!button || 'submit' !== (button.getAttribute('type') || button.type)) {
				return;
			}
			normalizeFormNumbers(button.form);
		}, true);
		if (!window.MutationObserver) {
			return;
		}
		var observer = new MutationObserver(function (mutations) {
			mutations.forEach(function (mutation) {
				if (mutation.type === 'attributes' && mutation.target.matches && mutation.target.matches('input[type="number"]')) {
					syncButtons(mutation.target);
					return;
				}
				mutation.addedNodes.forEach(function (node) {
					if (node.nodeType !== 1) {
						return;
					}
					if (node.matches && node.matches(SELECTOR)) {
						enhance(node);
					}
					if (node.querySelectorAll) {
						enhanceAll(node);
					}
				});
			});
		});
		observer.observe(document.documentElement, {
			childList: true,
			subtree: true,
			attributes: true,
			attributeFilter: ['disabled', 'readonly']
		});
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', start);
	} else {
		start();
	}
})();
