/*!
 * Small Images Compressor and Modernizer
 * SPDX-License-Identifier: GPL-3.0-or-later
 * Copyright (C) 2026 Marko Idžan (https://idzan.hr), with contributions from Claude (Anthropic)
 */
/* Small Images Compressor and Modernizer – admin. No dependencies. */
(function () {
	'use strict';
	if (typeof SICM === 'undefined') { return; }

	function post(data) {
		var body = new FormData();
		body.append('nonce', SICM.nonce);
		Object.keys(data).forEach(function (k) { body.append(k, data[k]); });
		return fetch(SICM.ajax, { method: 'POST', credentials: 'same-origin', body: body })
			.then(function (r) { return r.json(); });
	}

	// Single image buttons (Media Library list, attachment modal / edit screen).
	document.addEventListener('click', function (e) {
		var btn = e.target.closest('[data-sicm-action]');
		if (!btn) { return; }
		e.preventDefault();
		var box = btn.closest('.sicm-status-box');
		if (!box || box.classList.contains('is-busy')) { return; }
		box.classList.add('is-busy');
		box.querySelectorAll('button').forEach(function (b) { b.disabled = true; });
		btn.textContent = SICM.i18n.working;
		post({ action: 'sicm_single', id: box.getAttribute('data-id'), do: btn.getAttribute('data-sicm-action') })
			.then(function (res) {
				if (res && res.data && res.data.html) {
					box.outerHTML = res.data.html;
				}
				if (!res.success && res.data && res.data.message) {
					window.alert(res.data.message);
				}
			})
			.catch(function (err) {
				box.classList.remove('is-busy');
				window.alert(SICM.i18n.error + ' ' + err);
			});
	});

	// Bulk page.
	var wrap = document.querySelector('.sicm-bulk');
	if (!wrap) { return; }
	var bar = wrap.querySelector('.sicm-bar');
	var status = wrap.querySelector('.sicm-status');
	var log = wrap.querySelector('.sicm-log');
	var pauseBtn = wrap.querySelector('[data-sicm-pause]');
	var cards = document.querySelector('.sicm-cards');
	var running = false;
	var paused = false;

	function setButtons(busy) {
		wrap.querySelectorAll('[data-sicm-bulk]').forEach(function (b) { b.disabled = busy; });
		pauseBtn.hidden = !busy;
	}

	function step(mode, skip) {
		if (paused) {
			running = false;
			setButtons(false);
			status.textContent = SICM.i18n.paused;
			return;
		}
		post({ action: 'sicm_bulk', mode: mode, skip: skip })
			.then(function (res) {
				if (!res || !res.success) { throw new Error(res && res.data ? res.data.message : 'error'); }
				var d = res.data;
				d.log.forEach(function (row) {
					var li = document.createElement('li');
					li.textContent = row.text;
					li.className = row.ok ? 'ok' : 'fail';
					log.insertBefore(li, log.firstChild);
				});
				bar.style.width = (mode === 'restore' ? 100 - d.percent : d.percent) + '%';
				if (cards) { cards.innerHTML = d.stats; }
				if (d.remaining > 0 && d.log.length) {
					status.textContent = SICM.i18n.working;
					step(mode, d.skip);
				} else {
					running = false;
					setButtons(false);
					status.textContent = SICM.i18n.done;
				}
			})
			.catch(function (err) {
				running = false;
				setButtons(false);
				status.textContent = SICM.i18n.error + ' ' + err.message + ' – click again to continue.';
			});
	}

	wrap.addEventListener('click', function (e) {
		var btn = e.target.closest('[data-sicm-bulk]');
		if (btn && !running) {
			var mode = btn.getAttribute('data-sicm-bulk');
			if (mode === 'restore' && !window.confirm(SICM.i18n.confirm)) { return; }
			running = true;
			paused = false;
			setButtons(true);
			status.textContent = SICM.i18n.working;
			step(mode, '');
		}
		if (e.target === pauseBtn) {
			paused = true;
			pauseBtn.hidden = true;
		}
	});
})();
