/**
 * Qowwa Forms for HubSpot — front end (no dependencies, no jQuery).
 *
 * - inline validation with accessible error messages (aria-invalid, aria-describedby)
 * - fresh nonce and time token fetched on first interaction (works behind full-page caches)
 * - sends the visitor's page URL, title and HubSpot cookie (hutk) for attribution
 * - dataLayer events: hscf_form_start, hscf_form_submit
 * - optional redirect after success (data-redirect), e.g. a thank-you page
 * - optional CAPTCHA (Turnstile or reCAPTCHA v3), only when the page contains .hscf-captcha
 *
 * @since 1.1.0
 */
(function () {
	'use strict';

	var cfg = window.hscfFrontend || {};
	var t = cfg.i18n || {};
	var dl = (window.dataLayer = window.dataLayer || []);
	// Spam-trap field names (per site since 1.2.0; "hscf_hp" for pages cached before that).
	var traps = cfg.hp && cfg.hp.length ? cfg.hp : ['hscf_hp'];

	function isTrap(name) {
		return traps.indexOf(name) !== -1;
	}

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
		if (!el.willValidate || isTrap(el.name)) return true;
		var ok = el.checkValidity();
		setError(form, el, ok ? '' : fieldMessage(el));
		return ok;
	}

	function controls(form) {
		return Array.prototype.filter.call(form.elements, function (el) {
			return el.name && !isTrap(el.name) && el.type !== 'hidden' && el.type !== 'submit';
		});
	}

	function fetchNonce(form, formId) {
		if (form._hscfNonce) return form._hscfNonce;
		var tf = form.elements.hscf_t;
		var url = cfg.ajax_url + '?action=hscf_nonce&form_id=' + encodeURIComponent(formId || '') +
			'&t=' + encodeURIComponent(tf ? tf.value : '');
		form._hscfNonce = fetch(url, { credentials: 'same-origin', cache: 'no-store' })
			.then(function (r) { return r.json(); })
			.then(function (j) {
				if (!j || !j.success || !j.data) return;
				if (j.data.nonce) form.elements.nonce.value = j.data.nonce;
				if (j.data.t && tf) tf.value = j.data.t;
			})
			.catch(function () { /* keep the nonce printed in the page */ });
		return form._hscfNonce;
	}

	// Resolve with test()'s first truthy result, or reject after ms.
	function waitFor(test, ms, message) {
		return new Promise(function (resolve, reject) {
			var end = Date.now() + ms;
			(function poll() {
				var v;
				try { v = test(); } catch (err) { reject(err); return; }
				if (v) resolve(v);
				else if (Date.now() > end) reject(new Error(typeof message === 'function' ? message() : message));
				else setTimeout(poll, 150);
			})();
		});
	}

	/**
	 * CAPTCHA of one form: null when there is none, otherwise
	 * token() → Promise<string>, and reset() because every token works only once.
	 */
	function setupCaptcha(form) {
		var el = form.querySelector('.hscf-captcha');
		if (!el) return null;
		var key = el.getAttribute('data-sitekey');

		if (el.getAttribute('data-provider') === 'recaptcha3') {
			return {
				token: function () {
					return waitFor(function () { return window.grecaptcha && window.grecaptcha.ready; }, 8000, t.captcha_load)
						.then(function () {
							return new Promise(function (resolve, reject) {
								var fail = function () { reject(new Error(t.captcha_load)); };
								setTimeout(fail, 10000);
								window.grecaptcha.ready(function () {
									// Tokens last two minutes, so ask for one only now. A wrong site key throws here.
									try {
										window.grecaptcha.execute(key, { action: 'hscf_submit' }).then(resolve, fail);
									} catch (err) {
										fail();
									}
								});
							});
						});
				},
				reset: function () {}
			};
		}

		var id = null;
		var interactive = false; // the visitor has to tick the box
		waitFor(function () { return window.turnstile && window.turnstile.render; }, 30000, '')
			.then(function () {
				id = window.turnstile.render(el, {
					sitekey: key,
					size: 'flexible',
					'response-field': false,
					'before-interactive-callback': function () { interactive = true; },
					'after-interactive-callback': function () { interactive = false; }
				});
			})
			.catch(function () { /* reported when the visitor submits */ });

		return {
			token: function () {
				return waitFor(function () {
					if (interactive) throw new Error(t.captcha);
					return id && window.turnstile.getResponse(id);
				}, 8000, function () { return id ? t.captcha : t.captcha_load; });
			},
			reset: function () {
				interactive = false;
				if (id) window.turnstile.reset(id);
			}
		};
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
		var captcha = setupCaptcha(form);

		form.addEventListener('focusin', function () {
			fetchNonce(form, formId);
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
			['action', 'nonce', 'form_id', 'hscf_v', 'hscf_t'].concat(traps).forEach(function (n) {
				var el = form.elements[n];
				if (el && typeof el.value === 'string') data.append(n, el.value);
			});
			data.append('page_uri', window.location.href);
			data.append('page_name', document.title);
			data.append('hutk', cookie('hubspotutk'));

			button.disabled = true;
			button.setAttribute('aria-busy', 'true');
			button.textContent = t.sending || buttonText;

			var posted = false;
			fetchNonce(form, formId)
				.then(function () {
					return captcha ? captcha.token() : '';
				})
				.then(function (token) {
					if (token) data.set('hscf_c', token);
					data.set('nonce', form.elements.nonce.value);
					if (form.elements.hscf_t) data.set('hscf_t', form.elements.hscf_t.value);
					posted = true;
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
					if (captcha && posted) captcha.reset();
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
