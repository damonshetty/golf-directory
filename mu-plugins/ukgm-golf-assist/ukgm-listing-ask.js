/* "Ask about this course" (ukgm-golf-assist 0.3.0). Plain DOM, no dependencies; text only (never innerHTML from the API). */
(function () {
  var box = document.querySelector('.ukgm-la'); if (!box || !window.UKGM_LA) return;
  var f = box.querySelector('form'), q = box.querySelector('#ukgm-la-q'), out = box.querySelector('.ukgm-la-out'), go = box.querySelector('.ukgm-la-go');
  function el(t, c, txt) { var e = document.createElement(t); if (c) e.className = c; if (txt) e.textContent = txt; return e; }
  function show(d) {
    out.textContent = '';
    var p = el('p', 'ukgm-la-a ukgm-la-' + (d.status || 'x').toLowerCase(), d.text || 'Sorry, something went wrong.');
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
  function ask(text) {
    if (!text) return; go.disabled = true; out.textContent = ''; out.appendChild(el('p', 'ukgm-la-wait', 'Checking this page’s facts…'));
    fetch(UKGM_LA.endpoint, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': UKGM_LA.nonce },
      body: JSON.stringify({ id: parseInt(box.getAttribute('data-id'), 10), question: text }) })
      .then(function (r) { return r.json().then(function (j) { return r.ok ? j : { status: 'error', text: j && j.message ? j.message : 'Please try again.' }; }); })
      .then(show, function () { show({ status: 'error', text: 'Golf Assist is unavailable. The facts are all on this page.' }); })
      .then(function () { go.disabled = false; });
  }
  f.addEventListener('submit', function (e) { e.preventDefault(); ask(q.value.trim()); });
  box.querySelectorAll('.ukgm-la-chip').forEach(function (b) { b.addEventListener('click', function () { q.value = b.getAttribute('data-q'); ask(q.value); }); });
})();
