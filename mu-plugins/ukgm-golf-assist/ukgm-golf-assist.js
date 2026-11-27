(function () {
	function ready(fn) {
		if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', fn);
		else fn();
	}

	function text(el, value) {
		el.textContent = value == null ? '' : String(value);
	}

	function show(out, ok, answer, citations, unavailable) {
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
		text(ans, answer);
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
			form.addEventListener('submit', function (ev) {
				ev.preventDefault();
				var q = (input.value || '').replace(/\s+/g, ' ').trim();
				if (!q) {
					show(out, false, 'Please type a question.');
					input.focus();
					return;
				}
				if (cfg.maxLength && q.length > cfg.maxLength) {
					show(out, false, 'That question is too long. Please shorten it and try again.');
					return;
				}
				btn.disabled = true;
				show(out, true, 'Asking Golf Assist…');
				var headers = {
					'Content-Type': 'application/json',
					Accept: 'application/json',
				};
				// WordPress checks X-WP-Nonce as a wp_rest nonce. Our own action nonce goes in the body.
				if (cfg.restNonce) headers['X-WP-Nonce'] = cfg.restNonce;
				fetch(cfg.restUrl, {
					method: 'POST',
					credentials: 'same-origin',
					headers: headers,
					body: JSON.stringify({ question: q, nonce: cfg.nonce || '' }),
				})
					.then(function (r) {
						return r.json().then(function (body) {
							return { ok: r.ok, status: r.status, body: body };
						});
					})
					.then(function (res) {
						var body = res.body || {};
						if (body.code && body.message) {
							show(out, false, body.message);
							return;
						}
						show(out, res.ok, body.answer, body.citations, body.unavailable);
					})
					.catch(function () {
						show(out, false, cfg.fallback);
					})
					.then(function () {
						btn.disabled = false;
					});
			});
		});
	});
})();
