(function () {
	var STORAGE_KEY = 'ukgmGaHistory';
	var MAX_TURNS = 12;

	function $(id) {
		return document.getElementById(id);
	}

	function cfg() {
		if (window.ukgmGolfAssist && window.ukgmGolfAssist.restUrl) return window.ukgmGolfAssist;
		var el = $('ukgm-ga-popup-config');
		if (!el) return null;
		try {
			return JSON.parse(el.textContent || '{}');
		} catch (e) {
			return null;
		}
	}

	function text(el, value) {
		el.textContent = value == null ? '' : String(value);
	}

	// 0.3.4 (30 Nov 2026): links inside answer text are labelled anchors, never bare URLs. Built with the DOM only
	// (textContent, never innerHTML); only http(s) links; outside links open in a new tab with rel="noopener nofollow".
	// The source list under the answer is unchanged. Keep this block identical in ukgm-golf-assist.js,
	// ukgm-golf-assist-popup.js and ukgm-listing-ask.js (scripts/qa/golf-assist-links-check.py checks it).
	var UKGM_URL_RE = /\bhttps?:\/\/[^\s<>"'|]+/gi;
	function ukgmSafeUrl(raw) {
		try {
			var u = new URL(raw, window.location.href);
			return u.protocol === 'https:' || u.protocol === 'http:' ? u : null;
		} catch (e) {
			return null;
		}
	}
	function ukgmSameUrl(a, b) {
		var x = ukgmSafeUrl(a), y = ukgmSafeUrl(b);
		return !!(x && y && x.host === y.host && x.pathname.replace(/\/$/, '') === y.pathname.replace(/\/$/, ''));
	}
	function ukgmLinkLabel(u, raw, before, citations) {
		if (/(official site|website)\s*:\s*$/i.test(before)) return 'Club website';
		if (/book[^:]*:\s*$/i.test(before)) return 'Booking';
		if (/(green fees?|prices?|price list|fees?)\s*:\s*$/i.test(before)) return 'Green fees';
		var name = '';
		(citations || []).forEach(function (c) {
			if (!name && c && c.name && c.listing_url && ukgmSameUrl(c.listing_url, raw)) name = String(c.name);
		});
		if (name) return before.indexOf(name) !== -1 ? 'Course page' : name;
		if (u.host === window.location.host) return 'Course page';
		return u.hostname.replace(/^www\./i, '');
	}
	function ukgmLinkText(el, value, citations) {
		var s = value == null ? '' : String(value);
		var last = 0, m;
		el.textContent = '';
		UKGM_URL_RE.lastIndex = 0;
		while ((m = UKGM_URL_RE.exec(s))) {
			var raw = m[0].replace(/[.,;:!?)\]]+$/, '');
			var end = m.index + raw.length;
			var before = s.slice(s.lastIndexOf('\n', m.index - 1) + 1, m.index);
			el.appendChild(document.createTextNode(s.slice(last, m.index)));
			var u = ukgmSafeUrl(raw);
			if (u) {
				var a = document.createElement('a');
				a.href = u.href;
				a.textContent = ukgmLinkLabel(u, raw, before, citations);
				if (u.host !== window.location.host) {
					a.target = '_blank';
					a.rel = 'noopener nofollow';
				}
				el.appendChild(a);
			}
			last = end;
			UKGM_URL_RE.lastIndex = end || 1;
		}
		el.appendChild(document.createTextNode(s.slice(last)));
	}

	function suggestionChips(suggestions, onPick) {
		if (typeof onPick !== 'function') return null;
		var list = (suggestions || []).map(function (s) { return String(s || '').trim(); }).filter(Boolean).slice(0, 8);
		if (!list.length) return null;
		var wrap = document.createElement('div');
		wrap.className = 'ukgm-ga-suggestions ukgm-ga-dialog__suggestions';
		wrap.setAttribute('role', 'group');
		wrap.setAttribute('aria-label', 'Suggested questions');
		list.forEach(function (q) {
			var btn = document.createElement('button');
			btn.type = 'button';
			btn.className = 'ukgm-ga-chip';
			btn.setAttribute('aria-label', 'Ask: ' + q);
			text(btn, q);
			btn.addEventListener('click', function () { onPick(q); });
			wrap.appendChild(btn);
		});
		return wrap;
	}


	function loadHistory() {
		try {
			var raw = sessionStorage.getItem(STORAGE_KEY);
			var list = raw ? JSON.parse(raw) : [];
			return Array.isArray(list) ? list : [];
		} catch (e) {
			return [];
		}
	}

	function saveHistory(list) {
		try {
			sessionStorage.setItem(STORAGE_KEY, JSON.stringify(list.slice(-MAX_TURNS)));
		} catch (e) {
			/* session-only; ignore quota / private mode */
		}
	}

	function focusables(root) {
		if (!root) return [];
		var nodes = root.querySelectorAll(
			'a[href], button:not([disabled]), textarea:not([disabled]), input:not([disabled]):not([type="hidden"]), select:not([disabled]), [tabindex]:not([tabindex="-1"])'
		);
		return Array.prototype.filter.call(nodes, function (el) {
			if (el.hasAttribute('hidden') || el.closest('[hidden]')) return false;
			if (el.getAttribute('aria-hidden') === 'true') return false;
			return el.getClientRects().length > 0;
		});
	}

	function citeList(citations) {
		var ul = document.createElement('ul');
		ul.className = 'ukgm-ga-dialog__cites';
		(citations || []).forEach(function (c) {
			if (!c || !c.name || !c.listing_url) return;
			if (!/^https?:\/\//i.test(c.listing_url)) return;
			var li = document.createElement('li');
			var a = document.createElement('a');
			a.href = c.listing_url;
			a.rel = 'noopener noreferrer';
			text(a, c.name);
			li.appendChild(a);
			ul.appendChild(li);
		});
		return ul.childNodes.length ? ul : null;
	}

	function addMessage(log, item, opts) {
		opts = opts || {};
		var article = document.createElement('article');
		var isUser = item.role === 'user';
		article.className = 'ukgm-ga-dialog__msg ' + (isUser ? 'ukgm-ga-dialog__msg--user' : 'ukgm-ga-dialog__msg--assist');
		if (opts.thinking) article.className += ' ukgm-ga-dialog__msg--thinking';
		if (opts.id) article.id = opts.id;
		var who = document.createElement('span');
		who.className = 'ukgm-ga-dialog__who';
		text(who, isUser ? 'You' : 'Golf Assist');
		var body = document.createElement('p');
		body.className = 'ukgm-ga-dialog__text' + (opts.thinking ? ' ukgm-ga-dialog__thinking' : '');
		if (isUser || opts.thinking) text(body, item.text);
		else ukgmLinkText(body, item.text, item.citations);
		article.appendChild(who);
		article.appendChild(body);
		if (!isUser) {
			var cites = citeList(item.citations);
			if (cites) article.appendChild(cites);
			var chips = suggestionChips(item.suggestions, opts.onPick);
			if (chips) article.appendChild(chips);
		}
		log.appendChild(article);
		log.scrollTop = log.scrollHeight;
		return article;
	}

	function renderHistory(log, history, settings, onPick) {
		log.replaceChildren();
		if (!history.length) {
			addMessage(log, {
				role: 'assistant',
				text: (settings && settings.welcome) || 'Hi! I can help you find golf courses we\'ve checked: green fees, visitor access, holes and courses by area. Try one of these:',
				suggestions: (settings && settings.suggestions) || [],
			}, { onPick: onPick });
			return;
		}
		history.forEach(function (item) {
			if (!item || !item.role || !item.text) return;
			addMessage(log, item, { onPick: onPick });
		});
	}

	var lastFocus = null;
	var inerted = [];

	function setBackgroundInert(on) {
		inerted.forEach(function (el) {
			if (on) {
				el.setAttribute('inert', '');
				el.setAttribute('aria-hidden', 'true');
			} else {
				el.removeAttribute('inert');
				el.removeAttribute('aria-hidden');
			}
		});
	}

	function openPanel(ui) {
		if (!ui.dialog.hasAttribute('hidden') && !ui.dialog.hidden) {
			ui.input && ui.input.focus();
			return;
		}
		lastFocus = document.activeElement;
		ui.dialog.hidden = false;
		ui.backdrop.hidden = false;
		ui.launcher.setAttribute('aria-expanded', 'true');
		document.body.style.overflow = 'hidden';
		setBackgroundInert(true);
		document.documentElement.removeAttribute('data-ukgm-ga-open');
		var list = focusables(ui.dialog);
		var target = ui.input || ui.close || list[0];
		if (target) target.focus();
	}

	function closePanel(ui) {
		if (ui.dialog.hidden) return;
		ui.dialog.hidden = true;
		ui.backdrop.hidden = true;
		ui.launcher.setAttribute('aria-expanded', 'false');
		document.body.style.overflow = '';
		setBackgroundInert(false);
		document.documentElement.removeAttribute('data-ukgm-ga-open');
		if (lastFocus && typeof lastFocus.focus === 'function') lastFocus.focus();
		else ui.launcher.focus();
	}

	// 0.3.5: a stale X-WP-Nonce (page left open past the 12–24h WordPress nonce lifetime, or a
	// login/cache mismatch) makes core return rest_cookie_invalid_nonce ("Cookie check failed")
	// before our handler. Refresh tokens once from /ask-boot; this is not a consent-cookie check.
	function bootUrl(settings) {
		if (settings && settings.bootUrl) return settings.bootUrl;
		return String((settings && settings.restUrl) || '').replace(/\/ask\/?$/, '/ask-boot');
	}
	function isStaleNonceError(body) {
		return !!(body && (body.code === 'rest_cookie_invalid_nonce' || body.code === 'ukgm_ga_nonce' || body.code === 'ukgm_la_nonce'));
	}
	function refreshNonces(settings) {
		return fetch(bootUrl(settings), {
			method: 'GET',
			credentials: 'same-origin',
			cache: 'no-store',
			headers: { Accept: 'application/json' },
		}).then(function (r) {
			if (!r.ok) throw new Error('boot');
			return r.json();
		}).then(function (body) {
			if (!body || !body.nonce) throw new Error('boot');
			settings.nonce = String(body.nonce);
			if (body.restNonce) settings.restNonce = String(body.restNonce);
			return settings;
		});
	}
	function postAsk(settings, q) {
		var headers = { 'Content-Type': 'application/json', Accept: 'application/json' };
		if (settings.restNonce) headers['X-WP-Nonce'] = settings.restNonce;
		return fetch(settings.restUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: headers,
			body: JSON.stringify({ question: q, nonce: settings.nonce || '' }),
		}).then(function (r) {
			return r.json().then(function (body) {
				return { ok: r.ok, body: body || {} };
			});
		});
	}

	function ask(ui, settings, preset) {
		var q = (preset != null ? String(preset) : (ui.input.value || '')).replace(/\s+/g, ' ').trim();
		if (!q) {
			ui.input.focus();
			return;
		}
		if (settings.maxLength && q.length > settings.maxLength) {
			addMessage(ui.log, { role: 'assistant', text: 'That question is too long. Please shorten it and try again.' });
			return;
		}
		var history = loadHistory();
		history.push({ role: 'user', text: q });
		addMessage(ui.log, { role: 'user', text: q });
		ui.input.value = '';
		ui.askBtn.disabled = true;
		var thinking = addMessage(
			ui.log,
			{ role: 'assistant', text: 'Golf Assist is thinking…' },
			{ thinking: true, id: 'ukgm-ga-thinking' }
		);
		function finish(item) {
			if (thinking && thinking.parentNode) thinking.parentNode.removeChild(thinking);
			addMessage(ui.log, item, { onPick: function (s) { ask(ui, settings, s); } });
			history.push(item);
			saveHistory(history);
			ui.askBtn.disabled = false;
			ui.input.focus();
		}
		function toItem(res) {
			var body = (res && res.body) || {};
			var fallback = settings.fallback || 'Golf Assist is unavailable, browse the listings.';
			if (isStaleNonceError(body)) {
				return { role: 'assistant', text: 'Please refresh the page and try again.', unavailable: true };
			}
			if (body.code && body.message) {
				return { role: 'assistant', text: String(body.message), unavailable: true };
			}
			if (!res.ok || body.unavailable || !body.answer) {
				return { role: 'assistant', text: fallback, unavailable: true };
			}
			return { role: 'assistant', text: String(body.answer), citations: body.citations || [], suggestions: body.suggestions || [] };
		}
		postAsk(settings, q)
			.then(function (res) {
				if (isStaleNonceError(res.body)) {
					return refreshNonces(settings).then(function () {
						return postAsk(settings, q);
					}).catch(function () {
						return res;
					});
				}
				return res;
			})
			.then(function (res) {
				finish(toItem(res));
			})
			.catch(function () {
				finish({
					role: 'assistant',
					text: settings.fallback || 'Golf Assist is unavailable, browse the listings.',
					unavailable: true,
				});
			});
	}

	function init() {
		var settings = cfg();
		var dialog = $('ukgm-ga-dialog');
		var launcher = $('ukgm-ga-launcher');
		var backdrop = $('ukgm-ga-backdrop');
		var closeBtn = $('ukgm-ga-close');
		var form = $('ukgm-ga-pop-form');
		var input = $('ukgm-ga-pop-q');
		var askBtn = $('ukgm-ga-pop-ask');
		var log = $('ukgm-ga-log');
		if (!settings || !settings.restUrl || !dialog || !launcher || !form || !input || !askBtn || !log || !closeBtn) return;
		if (dialog.getAttribute('data-ukgm-ready') === '1') return;
		dialog.setAttribute('data-ukgm-ready', '1');

		var root = $('ukgm-ga-root');
		inerted = Array.prototype.filter.call(document.body.children, function (el) {
			return el !== root;
		});

		var ui = { dialog: dialog, launcher: launcher, backdrop: backdrop, close: closeBtn, form: form, input: input, askBtn: askBtn, log: log };
		function pick(q) { ask(ui, settings, q); }
		renderHistory(log, loadHistory(), settings, pick);

		launcher.addEventListener('click', function (ev) {
			ev.preventDefault();
			openPanel(ui);
		});
		closeBtn.addEventListener('click', function () {
			closePanel(ui);
		});
		if (backdrop) {
			backdrop.addEventListener('click', function () {
				closePanel(ui);
			});
		}
		form.addEventListener('submit', function (ev) {
			ev.preventDefault();
			ask(ui, settings);
		});
		dialog.addEventListener('keydown', function (ev) {
			if (ev.key === 'Escape') {
				ev.preventDefault();
				closePanel(ui);
				return;
			}
			if (ev.key !== 'Tab' || dialog.hidden) return;
			var list = focusables(dialog);
			if (!list.length) return;
			var first = list[0];
			var last = list[list.length - 1];
			if (ev.shiftKey && document.activeElement === first) {
				ev.preventDefault();
				last.focus();
			} else if (!ev.shiftKey && document.activeElement === last) {
				ev.preventDefault();
				first.focus();
			}
		});

		if (document.documentElement.getAttribute('data-ukgm-ga-open') === '1') {
			openPanel(ui);
		}
	}

	if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
	else init();
})();
