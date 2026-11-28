/*
 * Cookie consent + Google Analytics 4 (Consent Mode v2). 0.4.0. Printed inline in <head> by inc/consent.php with
 * window.dirsCC = {id: "G-XXXX"} set just before it. Nothing is sent to Google, and gtag.js is not even downloaded,
 * until the visitor presses Accept. Reject (or no choice) = no Google request at all.
 * The choice is kept in localStorage "dirs-consent" ({v,a:1|0,t}) for 180 days, then asked again.
 */
(function (C) {
	var K = 'dirs-consent', MAX = 180 * 864e5, id = C.id, w = window, d = document, on = 0, loaded = 0, mem = null, last = null, opener = null;
	w.dataLayer = w.dataLayer || [];
	function gtag() { w.dataLayer.push(arguments); }
	w.gtag = w.gtag || gtag;
	// Consent Mode v2: everything denied until Accept. (wait_for_update only matters once gtag.js is loaded.)
	gtag('consent', 'default', { ad_storage: 'denied', ad_user_data: 'denied', ad_personalization: 'denied', analytics_storage: 'denied', wait_for_update: 500 });

	function read() {
		try {
			var s = JSON.parse(w.localStorage.getItem(K));
			if (s && s.v === 1 && (s.a === 1 || s.a === 0) && Date.now() - s.t < MAX) { return s.a; }
		} catch (e) { /* storage blocked */ }
		return mem;
	}
	function save(a) {
		mem = a;
		try { w.localStorage.setItem(K, JSON.stringify({ v: 1, a: a, t: Date.now() })); } catch (e) { /* kept for this page only */ }
	}
	function wipe() { // remove the GA cookies (_ga, _ga_<id>) on this host and its parent domains
		var h = location.hostname.split('.'), names = d.cookie.split(';').map(function (c) { return c.split('=')[0].trim(); }).filter(function (n) { return /^_ga($|_)|^_gid$|^_gat/.test(n); });
		names.forEach(function (n) {
			for (var i = 0; i < h.length - 1 || i === 0; i++) {
				var dom = h.slice(i).join('.');
				d.cookie = n + '=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=/; domain=' + dom;
				d.cookie = n + '=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=/; domain=.' + dom;
			}
			d.cookie = n + '=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=/';
		});
	}
	function apply(a) {
		if (a === 1) {
			w['ga-disable-' + id] = false;
			gtag('consent', 'update', { analytics_storage: 'granted' }); // ad_storage, ad_user_data, ad_personalization stay denied
			if (!loaded) {
				loaded = 1;
				gtag('js', new Date());
				gtag('config', id, { allow_google_signals: false, allow_ad_personalization_signals: false, cookie_expires: 34128000, cookie_flags: 'SameSite=Lax' });
				var s = d.createElement('script');
				s.async = true;
				s.src = 'https://www.googletagmanager.com/gtag/js?id=' + encodeURIComponent(id);
				d.head.appendChild(s);
			}
		} else {
			w['ga-disable-' + id] = true;
			gtag('consent', 'update', { analytics_storage: 'denied' });
			wipe();
		}
	}

	last = read();
	var gpc = w.navigator.globalPrivacyControl === true || w.navigator.doNotTrack === '1'; // already said "no": no banner, nothing sent
	if (last === 1) { apply(1); }

	function ready(fn) { d.readyState === 'loading' ? d.addEventListener('DOMContentLoaded', fn) : fn(); }
	var started = 0;
	// Called by a tiny inline script right after the banner markup (so the banner, and the Ask Golf Assist button that
	// sits above it, are placed before the first paint: no layout shift). DOMContentLoaded is the fallback.
	function start() {
		var b = d.getElementById('dirs-cc'), live = d.getElementById('dirs-cc-live'), cur = d.getElementById('dirs-cc-cur'), root = d.documentElement;
		if (started || !b) { return; }
		started = 1;
		function size() { root.style.setProperty('--dirs-cc-h', b.hidden ? '0px' : b.offsetHeight + 'px'); }
		function show(focus) {
			if (cur) { cur.textContent = last === 1 ? 'Analytics cookies are currently on.' : (last === 0 || gpc ? 'Analytics cookies are currently off.' : ''); }
			b.hidden = false;
			root.classList.add('dirs-cc-on');
			size();
			if (focus) { b.focus(); }
		}
		function hide() { b.hidden = true; root.classList.remove('dirs-cc-on'); size(); }
		function choose(a) {
			save(a);
			last = a;
			apply(a);
			hide();
			if (live) { live.textContent = a ? 'Analytics cookies are on.' : 'Analytics cookies are off.'; }
			if (opener) { opener.focus(); opener = null; }
		}
		b.addEventListener('click', function (e) {
			var t = e.target.closest ? e.target.closest('[data-dirs-cc]') : null;
			if (t) { choose(t.getAttribute('data-dirs-cc') === 'accept' ? 1 : 0); }
		});
		b.addEventListener('keydown', function (e) { if (e.key === 'Escape' && last !== null) { hide(); if (opener) { opener.focus(); opener = null; } } }); // reopened: Esc keeps the old choice
		d.addEventListener('click', function (e) {
			var a = e.target.closest ? e.target.closest('[data-dirs-cc-open]') : null;
			if (a) { e.preventDefault(); opener = a; show(true); }
		});
		w.addEventListener('resize', size);
		if (d.fonts && d.fonts.ready) { d.fonts.ready.then(size); }
		if (last === null && !gpc) { show(false); }
	}
	w.dirsCCstart = start;
	ready(function () {
		start();
		Array.prototype.forEach.call(d.querySelectorAll('[data-dirs-cc-open]'), function (a) { a.hidden = false; });
	});
})(window.dirsCC);
