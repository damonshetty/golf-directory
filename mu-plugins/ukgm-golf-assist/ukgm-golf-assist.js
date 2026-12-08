(function () {
	function ready(fn) {
		if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', fn);
		else fn();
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
		wrap.className = 'ukgm-ga-suggestions';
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

	function show(out, ok, answer, citations, unavailable, suggestions, onPick) {
		out.hidden = false;
		out.replaceChildren();
		if (!ok || unavailable) {
			var p = document.createElement('p');
			p.className = 'ukgm-ga__status';
			text(p, (answer && String(answer)) || (window.ukgmGolfAssist && ukgmGolfAssist.fallback) || 'Golf Assist is unavailable, browse the listings.');
			out.appendChild(p);
			return;
		}
		var ans = document.createElement('p');
		ans.className = 'ukgm-ga__answer';
		ukgmLinkText(ans, answer, citations);
		out.appendChild(ans);
		if (citations && citations.length) {
			var ul = document.createElement('ul');
			ul.className = 'ukgm-ga__cites';
			citations.forEach(function (c) {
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
			if (ul.childNodes.length) out.appendChild(ul);
		}
		var chips = suggestionChips(suggestions, onPick);
		if (chips) out.appendChild(chips);
	}

	ready(function () {
		var cfg = window.ukgmGolfAssist;
		if (!cfg || !cfg.restUrl) return;
		document.querySelectorAll('.ukgm-ga').forEach(function (root) {
			var form = root.querySelector('.ukgm-ga__form');
			var input = root.querySelector('.ukgm-ga__q');
			var btn = root.querySelector('.ukgm-ga__btn');
			var out = root.querySelector('.ukgm-ga__out');
			if (!form || !input || !btn || !out) return;

			function ask(q) {
				q = (q || '').replace(/\s+/g, ' ').trim();
				if (!q) {
					show(out, false, 'Please type a question.');
					input.focus();
					return;
				}
				if (cfg.maxLength && q.length > cfg.maxLength) {
					show(out, false, 'That question is too long. Please shorten it and try again.');
					return;
				}
				input.value = q;
				btn.disabled = true;
				show(out, true, 'Asking Golf Assist…');
				// WordPress checks X-WP-Nonce as a wp_rest nonce. Our own action nonce goes in the body.
				// 0.3.5: retry once with /ask-boot if that header is stale ("Cookie check failed").
				function postAsk() {
					var h = {
						'Content-Type': 'application/json',
						Accept: 'application/json',
					};
					if (cfg.restNonce) h['X-WP-Nonce'] = cfg.restNonce;
					return fetch(cfg.restUrl, {
						method: 'POST',
						credentials: 'same-origin',
						headers: h,
						body: JSON.stringify({ question: q, nonce: cfg.nonce || '' }),
					}).then(function (r) {
						return r.json().then(function (body) {
							return { ok: r.ok, status: r.status, body: body || {} };
						});
					});
				}
				function isStale(body) {
					return !!(body && (body.code === 'rest_cookie_invalid_nonce' || body.code === 'ukgm_ga_nonce'));
				}
				function refreshNonces() {
					var url = cfg.bootUrl || String(cfg.restUrl || '').replace(/\/ask\/?$/, '/ask-boot');
					return fetch(url, { method: 'GET', credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } })
						.then(function (r) { if (!r.ok) throw new Error('boot'); return r.json(); })
						.then(function (body) {
							if (!body || !body.nonce) throw new Error('boot');
							cfg.nonce = String(body.nonce);
							if (body.restNonce) cfg.restNonce = String(body.restNonce);
						});
				}
				postAsk()
					.then(function (res) {
						if (isStale(res.body)) {
							return refreshNonces().then(postAsk).catch(function () { return res; });
						}
						return res;
					})
					.then(function (res) {
						var body = res.body || {};
						if (isStale(body)) {
							show(out, false, 'Please refresh the page and try again.');
							return;
						}
						if (body.code && body.message) {
							show(out, false, body.message);
							return;
						}
						show(out, res.ok, body.answer, body.citations, body.unavailable, body.suggestions, ask);
					})
					.catch(function () {
						show(out, false, cfg.fallback);
					})
					.then(function () {
						btn.disabled = false;
					});
			}

			if (cfg.welcome || (cfg.suggestions && cfg.suggestions.length)) {
				show(out, true, cfg.welcome || 'Try one of these:', null, false, cfg.suggestions, ask);
			}

			form.addEventListener('submit', function (ev) {
				ev.preventDefault();
				ask(input.value);
			});
		});
	});
})();
