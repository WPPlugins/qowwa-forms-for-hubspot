/**
 * Qowwa Forms for HubSpot — front end (no dependencies, no jQuery).
 *
 * - inline validation with accessible error messages (aria-invalid, aria-describedby)
 * - fresh nonce fetched on first interaction (works behind full-page caches)
 * - sends the visitor's page URL, title and HubSpot cookie (hutk) for attribution
 * - dataLayer events: hscf_form_start, hscf_form_submit
 * - optional redirect after success (data-redirect), e.g. a thank-you page
 *
 * @since 1.1.0
 */
(function () {
	'use strict';

	var cfg = window.hscfFrontend || {};
	var t = cfg.i18n || {};
	var dl = (window.dataLayer = window.dataLayer || []);

	function cookie(name) {
		var m = document.cookie.match('(?:^|; )' + name.replace(/[.$?*|{}()[\]\\/+^]/g, '\\$&') + '=([^;]*)');
		return m ? decodeURIComponent(m[1]) : '';
	}

	function fieldMessage(el) {
		var v = el.validity;
		if (v.valueMissing) {
			return el.tagName === 'SELECT' || el.type === 'radio' ? t.choose : t.required;
		}
		if (v.typeMismatch && el.type === 'email') return t.email;
		if (v.typeMismatch && el.type === 'url') return t.url;
		return el.validationMessage || t.invalid;
	}

	function errorBox(form, el) {
		var ids = (el.getAttribute('aria-describedby') || '').split(/\s+/);
		for (var i = 0; i < ids.length; i++) {
			if (/-error$/.test(ids[i])) return form.querySelector('#' + CSS.escape(ids[i]));
		}
		return null;
	}

	function setError(form, el, msg) {
		var group = el.type === 'radio' ? form.querySelectorAll('input[type="radio"][name="' + CSS.escape(el.name) + '"]') : [el];
		Array.prototype.forEach.call(group, function (x) {
			if (msg) x.setAttribute('aria-invalid', 'true');
			else x.removeAttribute('aria-invalid');
		});
		var box = errorBox(form, el);
		if (box) {
			box.textContent = msg || '';
			box.hidden = !msg;
		}
	}

	function validate(form, el) {
		if (!el.willValidate || el.name === 'hscf_hp') return true;
		var ok = el.checkValidity();
		setError(form, el, ok ? '' : fieldMessage(el));
		return ok;
	}

	function controls(form) {
		return Array.prototype.filter.call(form.elements, function (el) {
			return el.name && el.name !== 'hscf_hp' && el.type !== 'hidden' && el.type !== 'submit';
		});
	}

	function fetchNonce(form) {
		if (form._hscfNonce) return form._hscfNonce;
		form._hscfNonce = fetch(cfg.ajax_url + '?action=hscf_nonce', { credentials: 'same-origin', cache: 'no-store' })
			.then(function (r) { return r.json(); })
			.then(function (j) {
				if (j && j.success && j.data && j.data.nonce) form.elements.nonce.value = j.data.nonce;
			})
			.catch(function () { /* keep the nonce printed in the page */ });
		return form._hscfNonce;
	}

	function showMessage(box, kind, text) {
		box.className = 'hscf-message ' + kind;
		box.textContent = text;
		box.hidden = false;
	}

	function init(wrapper) {
		var form = wrapper.querySelector('form.hscf-form');
		if (!form || form._hscfReady) return;
		form._hscfReady = true;
		form.noValidate = true; // we show our own, accessible messages

		var button = form.querySelector('.hscf-submit');
		var box = form.querySelector('.hscf-message');
		var buttonText = button ? button.textContent : '';
		var formId = wrapper.getAttribute('data-form-id') || '';
		var formName = wrapper.getAttribute('data-form-name') || document.title;
		var started = false;

		form.addEventListener('focusin', function () {
			fetchNonce(form);
			if (!started) {
				started = true;
				dl.push({ event: 'hscf_form_start', hscf_form_id: formId, hscf_form_name: formName });
			}
		});
		// Validate a field when the visitor leaves it, and clear its error as soon as it's fixed.
		form.addEventListener('focusout', function (e) {
			if (e.target.name && e.target.value !== '') validate(form, e.target);
		});
		form.addEventListener('input', function (e) {
			if (e.target.getAttribute('aria-invalid') === 'true') validate(form, e.target);
		});
		form.addEventListener('change', function (e) {
			if (e.target.getAttribute('aria-invalid') === 'true') validate(form, e.target);
		});

		form.addEventListener('submit', function (e) {
			e.preventDefault();
			box.hidden = true;

			var firstBad = null;
			controls(form).forEach(function (el) {
				if (!validate(form, el) && !firstBad) firstBad = el;
			});
			if (firstBad) {
				showMessage(box, 'error', t.fix);
				firstBad.focus();
				return;
			}

			var data = new FormData();
			controls(form).forEach(function (el) {
				if ((el.type === 'radio' || el.type === 'checkbox') && !el.checked) return;
				data.append('form_data[' + el.name + ']', el.value);
			});
			['action', 'nonce', 'form_id', 'hscf_v', 'hscf_hp'].forEach(function (n) {
				if (form.elements[n]) data.append(n, form.elements[n].value);
			});
			data.append('page_uri', window.location.href);
			data.append('page_name', document.title);
			data.append('hutk', cookie('hubspotutk'));

			button.disabled = true;
			button.setAttribute('aria-busy', 'true');
			button.textContent = t.sending || buttonText;

			fetchNonce(form)
				.then(function () {
					data.set('nonce', form.elements.nonce.value);
					return fetch(cfg.ajax_url, { method: 'POST', body: data, credentials: 'same-origin' });
				})
				.then(function (r) { return r.json(); })
				.then(function (res) {
					if (!res || !res.success) {
						throw new Error((res && res.data && res.data.message) || t.network);
					}
					var redirect = wrapper.getAttribute('data-redirect');
					var done = function () {
						if (redirect) {
							window.location.assign(redirect);
							return;
						}
						showMessage(box, 'success', wrapper.getAttribute('data-success') || res.data.message);
						form.reset();
						box.focus();
					};
					var evt = { event: 'hscf_form_submit', hscf_form_id: formId, hscf_form_name: formName };
					// Let GTM send the conversion before the page changes (max 1.5 s).
					if (redirect && window.google_tag_manager) {
						var left = false;
						var go = function () { if (!left) { left = true; done(); } };
						evt.eventCallback = go;
						evt.eventTimeout = 1500;
						setTimeout(go, 1600);
						dl.push(evt);
					} else {
						dl.push(evt);
						done();
					}
				})
				.catch(function (err) {
					showMessage(box, 'error', err && err.message ? err.message : t.network);
					box.focus();
				})
				.then(function () {
					button.disabled = false;
					button.removeAttribute('aria-busy');
					button.textContent = buttonText;
				});
		});
	}

	function boot() {
		Array.prototype.forEach.call(document.querySelectorAll('.hscf-form-wrapper'), init);
	}
	if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
	else boot();
	// Forms added later (Elementor popups, tabs) can be initialised with: window.hscfInit()
	window.hscfInit = boot;
})();
