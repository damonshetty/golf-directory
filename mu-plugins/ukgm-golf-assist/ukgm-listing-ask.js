/* "Ask about this course" (ukgm-golf-assist 0.3.5). Plain DOM, no dependencies; text only (never innerHTML from the API). */
(function () {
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
  var box = document.querySelector('.ukgm-la'); if (!box || !window.UKGM_LA) return;
  var f = box.querySelector('form'), q = box.querySelector('#ukgm-la-q'), out = box.querySelector('.ukgm-la-out'), go = box.querySelector('.ukgm-la-go');
  function el(t, c, txt) { var e = document.createElement(t); if (c) e.className = c; if (txt) e.textContent = txt; return e; }
  function show(d) {
    out.textContent = '';
    var p = el('p', 'ukgm-la-a ukgm-la-' + (d.status || 'x').toLowerCase());
    ukgmLinkText(p, d.text || 'Sorry, something went wrong.', []);
    out.appendChild(p);
    if (d.sources && d.sources.length) {
      var s = el('p', 'ukgm-la-src', 'Source: ');
      d.sources.forEach(function (x, i) {
        if (i) s.appendChild(document.createTextNode('; '));
        var a = el('a', '', x.url.replace(/^https?:\/\/(www\.)?/, '').replace(/\/$/, '')); a.href = x.url; a.rel = 'nofollow noopener'; a.target = '_blank';
        s.appendChild(a); s.appendChild(document.createTextNode(', checked ' + x.checked));
      });
      out.appendChild(s);
    }
  }
  function isStale(j) { return !!(j && (j.code === 'rest_cookie_invalid_nonce' || j.code === 'ukgm_la_nonce')); }
  function postAsk(text) {
    return fetch(UKGM_LA.endpoint, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': UKGM_LA.nonce },
      body: JSON.stringify({ id: parseInt(box.getAttribute('data-id'), 10), question: text }) })
      .then(function (r) {
        return r.json().then(function (j) {
          if (r.ok) return j;
          return { _err: j || {}, status: 'error', text: (j && j.message) ? j.message : 'Please try again.' };
        });
      });
  }
  function refreshNonce() {
    var url = UKGM_LA.bootUrl || (UKGM_LA.endpoint || '').replace(/\/listing-ask\/?$/, '/ask-boot');
    return fetch(url, { method: 'GET', credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } })
      .then(function (r) { if (!r.ok) throw new Error('boot'); return r.json(); })
      .then(function (body) {
        if (body && body.restNonce) UKGM_LA.nonce = String(body.restNonce);
        else throw new Error('boot');
      });
  }
  function ask(text) {
    if (!text) return; go.disabled = true; out.textContent = ''; out.appendChild(el('p', 'ukgm-la-wait', 'Checking this page’s facts…'));
    postAsk(text)
      .then(function (j) {
        if (isStale(j) || isStale(j && j._err)) {
          return refreshNonce().then(function () { return postAsk(text); }).catch(function () { return j; });
        }
        return j;
      })
      .then(function (j) {
        if (isStale(j) || isStale(j && j._err)) show({ status: 'error', text: 'Please refresh the page and try again.' });
        else show(j);
      }, function () { show({ status: 'error', text: 'Golf Assist is unavailable. The facts are all on this page.' }); })
      .then(function () { go.disabled = false; });
  }
  f.addEventListener('submit', function (e) { e.preventDefault(); ask(q.value.trim()); });
  box.querySelectorAll('.ukgm-la-chip').forEach(function (b) { b.addEventListener('click', function () { q.value = b.getAttribute('data-q'); ask(q.value); }); });
})();
