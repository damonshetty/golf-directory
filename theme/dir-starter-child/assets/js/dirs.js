/* Directory starter: mobile menu, Near me, lazy listings map. No dependencies. (Postcodes: server side since 1.5.48.) */
( function () {
	var C = window.DIRS || {};

	/* 1.5.32: tidy the address bar if a suggestion's #ds-q= fragment is still there (stats off, signed in) */
	if ( /^#ds-q=/.test( location.hash ) && window.history && history.replaceState ) { window.DIRSQ = location.hash; history.replaceState( null, '', location.pathname + location.search ); } /* DIRSQ: kept in memory for the counter */

	/* Mobile menu */
	document.querySelectorAll( '.ds-burger' ).forEach( function ( b ) {
		var panel = document.getElementById( b.getAttribute( 'aria-controls' ) );
		if ( ! panel ) { return; }
		function set( open ) { b.setAttribute( 'aria-expanded', open ? 'true' : 'false' ); b.setAttribute( 'aria-label', open ? 'Close menu' : 'Open menu' ); panel.hidden = ! open; }
		b.addEventListener( 'click', function () { set( panel.hidden ); } );
		document.addEventListener( 'keydown', function ( e ) { if ( e.key === 'Escape' && ! panel.hidden ) { set( false ); b.focus(); } } );
		document.addEventListener( 'click', function ( e ) { if ( ! panel.hidden && ! panel.contains( e.target ) && ! b.contains( e.target ) ) { set( false ); } } );
	} );

	/* 1.5.31 Privacy page: switch visitor statistics off/on in this browser (key read by mu-plugins/dirs-iawp-privacy.php) */
	document.querySelectorAll( '[data-ds-stats-optout]' ).forEach( function ( b ) {
		var K = 'dirs-stats-optout', out = document.getElementById( b.getAttribute( 'aria-describedby' ) );
		function off() { try { return window.localStorage.getItem( K ) === '1'; } catch ( e ) { return false; } }
		function show() {
			b.textContent = off() ? 'Turn visitor statistics back on' : 'Turn off visitor statistics in this browser';
			if ( out ) { out.textContent = off() ? 'Visitor statistics are off in this browser.' : 'Visitor statistics are on in this browser.'; }
		}
		b.hidden = false;
		b.addEventListener( 'click', function () {
			try { if ( off() ) { window.localStorage.removeItem( K ); } else { window.localStorage.setItem( K, '1' ); } } catch ( e ) { if ( out ) { out.textContent = 'Your browser is blocking site storage, so statistics cannot be switched off here. Turning on Do Not Track or Global Privacy Control also works.'; } return; }
			show();
		} );
		show();
	} );

	/* GeoDirectory search URL with coordinates (GD core reads sgeo_lat / sgeo_lon; dist = radius in miles).
	   1.5.31: rounded to 3 decimals (about 100 m) so the address bar and server logs never hold a precise location. */
	function nearUrl( lat, lon, label, keep ) {
		var p = new URLSearchParams( { geodir_search: '1', stype: 'gd_place', s: '', snear: label || '', sgeo_lat: lat.toFixed( 3 ), sgeo_lon: lon.toFixed( 3 ), dist: '25' } );
		/* keep the page's filters so results are sorted by distance within them */
		if ( keep ) { new URLSearchParams( keep ).forEach( function ( v, k ) { p.set( k, v ); } ); }
		return ( C.searchUrl || '/search/' ).split( '?' )[ 0 ] + '?' + p.toString();
	}
	function say( msg ) {
		var m = document.querySelector( '.ds-msg' );
		if ( m ) { m.textContent = msg; m.hidden = ! msg; }
	}

	/* Near me */
	document.querySelectorAll( '[data-ds-near]' ).forEach( function ( b ) {
		b.addEventListener( 'click', function () {
			if ( ! navigator.geolocation ) { say( 'Your browser cannot share your location. Search by town or postcode instead.' ); return; }
			say( 'Finding your location…' );
			navigator.geolocation.getCurrentPosition( function ( pos ) {
				window.location.href = nearUrl( pos.coords.latitude, pos.coords.longitude, '', b.getAttribute( 'data-ds-keep' ) || '' );
			}, function () {
				say( 'Location not available. Search by town or postcode instead.' );
			}, { enableHighAccuracy: false, timeout: 10000, maximumAge: 600000 } );
		} );
	} );
	/* 1.5.50: a typed "… near me" search asks for the location once, straight away (the visitor asked for it); nothing else does. */
	var nauto = document.querySelector( '[data-ds-near-auto]' );
	if ( nauto && ! /[?&]sgeo_lat=-?\d/.test( location.search ) ) { nauto.click(); }

	/* 1.5.48 SEARCH-UPGRADE: a postcode typed in the search box is no longer looked up from the browser (postcodes.io);
	   the form submits as normal and the server places it with its own postcode table (inc/search-plus.php), so the
	   postcode and the visitor's IP address go to no outside service. */

	/* Venue map: Leaflet + markercluster loaded only when the map is near the viewport */
	var box = document.querySelector( '[data-ds-map]' );
	if ( ! box ) { return; }
	function css( h ) { var l = document.createElement( 'link' ); l.rel = 'stylesheet'; l.href = h; document.head.appendChild( l ); }
	function js( s ) { return new Promise( function ( ok, bad ) { var t = document.createElement( 'script' ); t.src = s; t.onload = ok; t.onerror = bad; document.head.appendChild( t ); } ); }
	function esc( s ) { return String( s ).replace( /[&<>"']/g, function ( c ) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ c ]; } ); }
	var started = false;
	function start() {
		if ( started ) { return; } started = true;
		var v = C.vendor, q = '?ver=' + C.ver;
		css( v + 'leaflet.css' + q ); css( v + 'MarkerCluster.css' + q );
		var pts = fetch( C.pointsUrl ).then( function ( r ) { return r.json(); } );
		js( v + 'leaflet.js' + q ).then( function () { return js( v + 'leaflet.markercluster.js' + q ); } ).then( function () { return pts; } ).then( function ( data ) {
			box.innerHTML = '';
			L.Marker.mergeOptions( { keyboard: false } ); /* pins and clusters are not tab stops; the venue list is the keyboard route */
			var map = L.map( box, { scrollWheelZoom: false, zoomSnap: 0.25 } );
			L.tileLayer( C.tileUrl || 'https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 18, attribution: C.tileAttr || '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap contributors</a>' } ).addTo( map );
			var group = L.markerClusterGroup( { showCoverageOnHover: false, maxClusterRadius: 60, iconCreateFunction: function ( c ) {
				var n = c.getChildCount(), col = n < 40 ? '#f2b632' : ( n < 100 ? '#ff9a6b' : '#ff6b4a' ), s = n < 40 ? 34 : ( n < 100 ? 42 : 50 );
				return L.divIcon( { html: '<div class="ds-clu" style="width:' + s + 'px;height:' + s + 'px;background:' + col + '">' + n + '</div>', className: '', iconSize: [ s, s ] } );
			} } );
			/* 0.3.0: p[ 6 ] = kind marker letter (g golf, r range, p par 3, f footgolf, c crazy golf) */
			var dots = {}, dotFor = function ( k ) { k = /^[a-z]$/.test( k || '' ) ? k : ''; return dots[ k ] || ( dots[ k ] = L.divIcon( { html: '<div class="ds-dot' + ( k ? ' m-' + k : '' ) + '"></div>', className: '', iconSize: [ 14, 14 ] } ) ); };
			data.forEach( function ( p ) {
				group.addLayer( L.marker( [ p[ 0 ], p[ 1 ] ], { icon: dotFor( p[ 6 ] ), title: p[ 2 ], alt: p[ 2 ] } ).bindPopup( '<a href="' + esc( p[ 3 ] ) + '">' + esc( p[ 2 ] ) + '</a>' + ( p[ 4 ] ? '<br>' + esc( p[ 4 ] ) : '' ) ) );
			} );
			map.addLayer( group );
			map.fitBounds( group.getBounds(), { paddingTopLeft: [ 60, 60 ], paddingBottomRight: [ 24, 24 ] } ); // 0.3.33: clear of the zoom buttons
		} ).catch( function () {
			box.querySelector( '.ds-map-ph' ) && ( box.querySelector( '.ds-map-ph' ).firstChild.textContent = 'The map could not load. ' );
		} );
	}
	if ( 'IntersectionObserver' in window ) {
		var io = new IntersectionObserver( function ( en ) { if ( en.some( function ( x ) { return x.isIntersecting; } ) ) { io.disconnect(); start(); } }, { rootMargin: '400px' } );
		io.observe( box );
	} else { start(); }
} )();

/* Account page: ask once more before deleting an account */
( function () {
	document.querySelectorAll( 'form[data-ds-confirm]' ).forEach( function ( f ) {
		f.addEventListener( 'submit', function ( e ) { if ( ! window.confirm( f.getAttribute( 'data-ds-confirm' ) ) ) { e.preventDefault(); } } );
	} );
} )();

/* Desktop only: put the cursor in the search box on search pages (home hero, /places/, search results, town/county
   lists; inputs marked data-ds-af), in every skin. Never on phones/tablets (touch or narrow screens) so no keyboard pops
   up, never when the visitor is already in another field, a modal/dialog is open, or the URL jumps to an anchor.
   A pre-filled query keeps its text with the cursor at the end. */
( function () {
	var i = document.querySelector( '#ds-s[data-ds-af]' ), a = document.activeElement, m = window.matchMedia;
	// 0.3.39: matchMedia instead of innerWidth, and the offsetParent check + focus wait for the next frame, so this
	// no longer forces a synchronous layout while the page is still parsing (Lighthouse "forced reflow").
	if ( ! i || ! m || ! m( '(min-width: 900px)' ).matches || m( '(pointer: coarse)' ).matches || m( '(max-width: 768px)' ).matches || ! m( '(hover: hover) and (pointer: fine)' ).matches ) { return; }
	if ( location.hash || ( a && a !== document.body && a !== document.documentElement ) ) { return; }
	( window.requestAnimationFrame || setTimeout )( function () {
		var b = document.activeElement;
		if ( b && b !== document.body && b !== document.documentElement ) { return; }
		if ( document.querySelector( 'dialog[open], [aria-modal="true"]:not([hidden])' ) || i.disabled || ! i.offsetParent ) { return; }
		i.focus( { preventScroll: true } );
		try { var n = i.value.length; n && i.setSelectionRange( n, n ); } catch ( e ) {}
	} );
} )();

/* 1.5.51 VENUE-FEATURES: Save (heart) and Compare lists, kept ONLY in this browser (localStorage "dirs-saved" /
   "dirs-compare": venue IDs, no cookie, no account, nothing sent anywhere). Share (phone share sheet, else WhatsApp /
   email / copy links). Directions open Apple Maps on Apple devices. */
( function () {
	var C = window.DIRS || {}, KS = 'dirs-saved', KC = 'dirs-compare', MAXC = 3, D = document;
	function get( k ) { try { var v = JSON.parse( localStorage.getItem( k ) || '[]' ); return Array.isArray( v ) ? v.map( Number ).filter( function ( x ) { return x > 0; } ) : []; } catch ( e ) { return []; } }
	function put( k, a ) { try { if ( a.length ) { localStorage.setItem( k, JSON.stringify( a ) ); } else { localStorage.removeItem( k ); } return true; } catch ( e ) { return false; } }
	function esc( s ) { return String( s ).replace( /[&<>"']/g, function ( c ) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ c ]; } ); }
	var live, tt;
	function toast( t ) {
		var el = D.getElementById( 'ds-toast' );
		if ( ! el ) { el = D.createElement( 'div' ); el.id = 'ds-toast'; el.className = 'ds-toast'; el.setAttribute( 'role', 'status' ); D.body.appendChild( el ); }
		el.textContent = t; el.classList.add( 'on' );
		clearTimeout( tt ); tt = setTimeout( function () { el.classList.remove( 'on' ); }, 3200 );
	}
	var ok = null; /* can this browser keep the lists? tested only when the visitor first presses a button (nothing is written on page load) */
	function store() { if ( ok === null ) { ok = put( 'dirs-t', [ 1 ] ) && put( 'dirs-t', [] ); } return ok; }
	function cmpUrl( ids ) {
		var u = ( C.compare || '/compare/' ) + ( ids.length ? '?v=' + ids.join( ',' ) : '' );
		var m = /[?&]sgeo_lat=(-?\d+\.?\d*)&?.*?sgeo_lon=(-?\d+\.?\d*)/.exec( location.search ) || /[?&]from=(-?\d+\.\d+),(-?\d+\.\d+)/.exec( location.search );
		return ids.length && m ? u + '&from=' + ( +m[ 1 ] ).toFixed( 3 ) + ',' + ( +m[ 2 ] ).toFixed( 3 ) : u; /* distance on the compare page when the visitor searched near a place */
	}
	var onCompare = !! D.querySelector( '.ds-tool.is-compare' );
	function bar( c ) {
		var b = D.getElementById( 'ds-cbar' );
		if ( ! c.length || onCompare ) { if ( b ) { b.hidden = true; } D.body.classList.remove( 'ds-hascbar' ); return; }
		if ( ! b ) {
			b = D.createElement( 'div' ); b.id = 'ds-cbar'; b.className = 'ds-cbar'; b.setAttribute( 'role', 'region' ); b.setAttribute( 'aria-label', 'Compare ' + ( C.many || 'listings' ) );
			b.innerHTML = '<a class="ds-cbar-go"></a><span class="ds-cbar-h"></span><button type="button" class="ds-cbar-x" data-ds-cmp-clear>Clear<span class="ds-sr"> comparison</span></button>';
			D.body.appendChild( b );
		}
		b.hidden = false; D.body.classList.add( 'ds-hascbar' );
		var a = b.querySelector( '.ds-cbar-go' );
		a.href = cmpUrl( c ); a.textContent = 'Compare (' + c.length + ')';
		b.querySelector( '.ds-cbar-h' ).textContent = c.length < MAXC ? 'Tick up to ' + MAXC : 'Up to ' + MAXC + ' chosen';
	}
	function sync() {
		var s = get( KS ), c = get( KC );
		D.querySelectorAll( '[data-ds-save]' ).forEach( function ( b ) {
			var on = s.indexOf( +b.getAttribute( 'data-ds-save' ) ) > -1, l = b.querySelector( '.ds-tl' );
			if ( b.getAttribute( 'aria-pressed' ) !== String( on ) ) { b.setAttribute( 'aria-pressed', String( on ) ); }
			if ( l ) { l.textContent = on ? 'Saved' : 'Save'; }
		} );
		D.querySelectorAll( '[data-ds-cmp]' ).forEach( function ( b ) {
			var on = c.indexOf( +b.getAttribute( 'data-ds-cmp' ) ) > -1;
			if ( b.getAttribute( 'aria-pressed' ) !== String( on ) ) { b.setAttribute( 'aria-pressed', String( on ) ); }
		} );
		D.querySelectorAll( '[data-ds-savedn]' ).forEach( function ( n ) { n.textContent = s.length > 99 ? '99+' : String( s.length ); n.hidden = ! s.length; } );
		D.querySelectorAll( '[data-ds-savedlink] .ds-sr' ).forEach( function ( n ) { n.textContent = 'My saved ' + ( C.many || 'listings' ) + ( s.length ? ' (' + s.length + ' saved)' : '' ); } );
		bar( c );
	}
	D.addEventListener( 'click', function ( e ) {
		var t = e.target.closest ? e.target.closest( '[data-ds-save],[data-ds-cmp],[data-ds-cmp-rm],[data-ds-cmp-clear],[data-ds-copy]' ) : null;
		if ( ! t ) { return; }
		if ( t.hasAttribute( 'data-ds-copy' ) ) { copy( t ); return; }
		if ( ! store() && ! t.hasAttribute( 'data-ds-cmp-rm' ) ) { toast( 'Your browser is blocking site storage, so this can’t be kept. Private browsing can do this.' ); return; }
		var id, a, i, nm = t.getAttribute( 'data-name' ) || 'Listing';
		if ( t.hasAttribute( 'data-ds-save' ) ) {
			id = +t.getAttribute( 'data-ds-save' ); a = get( KS ); i = a.indexOf( id );
			if ( i > -1 ) { a.splice( i, 1 ); toast( 'Removed from your saved ' + ( C.many || 'listings' ) ); } else { a.unshift( id ); toast( 'Saved. Find it under the heart at the top.' ); }
			put( KS, a.slice( 0, 500 ) ); sync();
			if ( D.querySelector( '[data-ds-saved]' ) && i > -1 ) { var li = t.closest( 'li' ); if ( li ) { var nx = li.nextElementSibling || li.previousElementSibling; li.remove(); var f = nx && nx.querySelector( '[data-ds-save]' ); ( f || D.querySelector( 'h1' ) ).focus && ( f || D.querySelector( 'h1' ) ).focus(); } savedEmpty(); }
		} else if ( t.hasAttribute( 'data-ds-cmp' ) ) {
			id = +t.getAttribute( 'data-ds-cmp' ); a = get( KC ); i = a.indexOf( id );
			if ( i > -1 ) { a.splice( i, 1 ); toast( 'Removed from compare' ); }
			else if ( a.length >= MAXC ) { toast( 'You can compare up to ' + MAXC + ' ' + ( C.many || 'listings' ) + '. Untick one first.' ); return; }
			else { a.push( id ); toast( a.length > 1 ? 'Added. Compare (' + a.length + ') is at the bottom of the screen.' : 'Added to compare. Tick one or two more.' ); }
			put( KC, a ); sync();
		} else if ( t.hasAttribute( 'data-ds-cmp-rm' ) ) {
			id = +t.getAttribute( 'data-ds-cmp-rm' ); a = get( KC ).filter( function ( x ) { return x !== id; } ); put( KC, a );
			var shown = ( new URLSearchParams( location.search ).get( 'v' ) || '' ).split( ',' ).map( Number ).filter( function ( x ) { return x > 0 && x !== id; } );
			location.href = cmpUrl( shown );
		} else if ( t.hasAttribute( 'data-ds-cmp-clear' ) ) {
			put( KC, [] ); sync(); toast( 'Comparison cleared' );
			if ( onCompare ) { location.href = C.compare || '/compare/'; }
		}
	} );
	window.addEventListener( 'storage', function ( e ) { if ( e.key === KS || e.key === KC ) { sync(); } } );
	window.addEventListener( 'pageshow', function ( e ) { if ( e.persisted ) { sync(); } } );

	/* Compare page: no ?v= yet, so show the venues ticked in this browser */
	if ( D.querySelector( '[data-ds-compare-empty]' ) && get( KC ).length ) { location.replace( cmpUrl( get( KC ) ) ); }

	/* Saved page: names and places from the venue search list (the same cached file the search box uses) */
	var sv = D.querySelector( '[data-ds-saved]' );
	function savedEmpty() {
		if ( ! sv || sv.querySelector( 'li' ) ) { return; }
		sv.querySelector( '.ds-savedmsg' ).innerHTML = ok !== false ? 'You haven’t saved any ' + ( C.many || 'listings' ) + ' yet. Tap <b>Save</b> (the heart) on a ' + ( C.one || 'listing' ) + ' page or in search results and it will appear here.' : 'Your browser is blocking site storage (private browsing can do this), so venues can’t be saved here.';
	}
	if ( sv ) {
		var ids = get( KS ), msg = sv.querySelector( '.ds-savedmsg' );
		if ( ! ids.length ) { savedEmpty(); }
		else {
			var url = ( window.DIRSS && window.DIRSS.url ) || '';
			( url ? fetch( url ).then( function ( r ) { return r.json(); } ) : Promise.reject() ).then( function ( x ) {
				var by = {}, h = '';
				x.r.forEach( function ( r ) { by[ r[ 0 ] ] = r; } );
				var keep = ids.filter( function ( id ) { return by[ id ]; } );
				keep.forEach( function ( id ) {
					var r = by[ id ], place = [ r[ 2 ], x.c[ r[ 3 ] ] ].filter( Boolean ).join( ', ' ), ty = x.t[ r[ 5 ] ] || '';
					h += '<li class="ds-svc"><div class="ds-svt"><a class="ds-svn" href="' + esc( x.b + r[ 6 ] + '/' ) + '">' + esc( r[ 1 ] ) + '</a><span class="ds-svl">' + esc( place ) + ( ty ? ' · ' + esc( ty ) : '' ) + '</span></div>'
						+ '<span class="ds-ctools"><button type="button" class="ds-tbtn ds-save" data-ds-save="' + id + '" data-name="' + esc( r[ 1 ] ) + '" aria-pressed="true">' + heart + '<span class="ds-tl">Saved</span><span class="ds-sr"> ' + esc( r[ 1 ] ) + ' (press to remove)</span></button>'
						+ '<button type="button" class="ds-tbtn ds-cmp" data-ds-cmp="' + id + '" data-name="' + esc( r[ 1 ] ) + '" aria-pressed="false">' + cmpi + '<span class="ds-tl">Compare</span><span class="ds-sr"> ' + esc( r[ 1 ] ) + '</span></button></span></li>';
				} );
				if ( keep.length !== ids.length ) { put( KS, keep ); } /* venues no longer listed drop out */
				sv.querySelector( '.ds-savedl' ).innerHTML = h;
				msg.textContent = keep.length ? keep.length + ' saved ' + ( keep.length === 1 ? ( C.one || 'listing' ) : ( C.many || 'listings' ) ) + ', newest first.' : '';
				sync(); savedEmpty();
			} ).catch( function () { msg.textContent = 'Your saved ' + ( C.many || 'listings' ) + ' could not load. Please refresh the page.'; } );
		}
	}
	var hb = D.querySelector( '.ds-svd svg' ), heart = hb ? hb.outerHTML : '', cb = D.querySelector( '.ds-cmp svg' ), cmpi = cb ? cb.outerHTML : '';
	if ( ! cmpi && sv ) { cmpi = '<svg aria-hidden="true" focusable="false" class="fi" viewBox="0 0 48 48" fill="none" stroke="#3a2a12" stroke-width="2.6" stroke-linejoin="round" stroke-linecap="round"><rect class="cf" x="5" y="9" width="16" height="30" rx="4" fill="#fff"/><rect class="cf" x="27" y="9" width="16" height="30" rx="4" fill="#fff"/><path class="ck" d="M9 24 l4 4 l6 -8" stroke-width="3"/><path d="M31 18 H39 M31 24 H39 M31 30 H36"/></svg>'; }

	/* Share: the phone's own share sheet; on computers the WhatsApp / email / copy links in the box */
	function copy( b ) {
		var u = b.getAttribute( 'data-ds-copy' ), m = b.closest( '.ds-sharepop' ), out = m && m.querySelector( '.ds-sharemsg' );
		function done( okc ) { if ( out ) { out.textContent = okc ? 'Link copied.' : 'Press and hold to copy: ' + u; } }
		if ( navigator.clipboard && window.isSecureContext ) { navigator.clipboard.writeText( u ).then( function () { done( true ); }, function () { done( fallback( u ) ); } ); } else { done( fallback( u ) ); }
	}
	function fallback( u ) {
		var t = D.createElement( 'textarea' ); t.value = u; t.setAttribute( 'readonly', '' ); t.style.cssText = 'position:fixed;top:0;left:0;opacity:0';
		D.body.appendChild( t ); t.select(); var r = false; try { r = D.execCommand( 'copy' ); } catch ( e ) {} t.remove(); return r;
	}
	var phone = navigator.share && window.matchMedia && matchMedia( '(pointer: coarse)' ).matches;
	D.querySelectorAll( '[data-ds-share]' ).forEach( function ( d ) {
		var s = d.querySelector( 'summary' );
		s.setAttribute( 'aria-haspopup', 'true' );
		s.addEventListener( 'click', function ( e ) {
			if ( ! phone ) { return; }
			e.preventDefault();
			navigator.share( { title: d.getAttribute( 'data-title' ), url: d.getAttribute( 'data-url' ) } ).catch( function ( er ) { if ( er && er.name !== 'AbortError' ) { d.open = true; } } );
		} );
		d.addEventListener( 'keydown', function ( e ) { if ( e.key === 'Escape' && d.open ) { d.open = false; s.focus(); } } );
	} );
	D.addEventListener( 'click', function ( e ) { D.querySelectorAll( '[data-ds-share][open]' ).forEach( function ( d ) { if ( ! d.contains( e.target ) ) { d.open = false; } } ); } );

	/* Directions: Apple Maps on iPhone, iPad and Mac (the server link is Google Maps with the pin's lat,lng) */
	if ( /iPhone|iPad|iPod|Macintosh/.test( navigator.userAgent ) ) {
		D.querySelectorAll( 'a[href^="https://www.google.com/maps/dir/"]' ).forEach( function ( a ) {
			var d = new URL( a.href ).searchParams.get( 'destination' );
			if ( ! d || ! /^-?\d+\.?\d*,-?\d+\.?\d*$/.test( d ) ) { return; }
			a.href = 'https://maps.apple.com/?daddr=' + d + '&dirflg=d';
			var sr = a.querySelector( '.ds-sr' ); if ( sr ) { sr.textContent = sr.textContent.replace( 'Google Maps', 'Apple Maps' ); }
		} );
	}
	sync();
} )();

/* 0.3.44 "Played it" toggle on venue pages: localStorage "dirs-played" (this browser only, no cookie, nothing sent). */
( function () {
	var D = document, K = 'dirs-played', b = D.querySelector( '[data-ds-played]' );
	if ( ! b ) { return; }
	function get() { try { var v = JSON.parse( localStorage.getItem( K ) || '[]' ); return Array.isArray( v ) ? v : []; } catch ( e ) { return []; } }
	var id = +b.getAttribute( 'data-ds-played' ), lab = b.querySelector( '.ds-tl' );
	function sync() { var on = get().some( function ( x ) { return +x.i === id; } ); b.setAttribute( 'aria-pressed', on ? 'true' : 'false' ); lab.textContent = on ? 'Played' : 'Played it'; }
	b.addEventListener( 'click', function () {
		var L = get(), on = L.some( function ( x ) { return +x.i === id; } );
		L = on ? L.filter( function ( x ) { return +x.i !== id; } ) : L.concat( [ { i: id, n: b.getAttribute( 'data-name' ), u: b.getAttribute( 'data-u' ), c: b.getAttribute( 'data-c' ), na: b.getAttribute( 'data-na' ), k: b.getAttribute( 'data-k' ), d: new Date().toISOString().slice( 0, 10 ) } ] );
		try { localStorage.setItem( K, JSON.stringify( L ) ); } catch ( e ) {}
		sync();
	} );
	sync();
} )();

/* 0.3.48 (front-end lesson 7): press "/" to jump to the search box (skipped while typing in a field). */
( function () {
	function box() {
		var l = document.querySelectorAll( 'input[type="search"]' );
		for ( var i = 0; i < l.length; i++ ) {
			if ( l[ i ].offsetParent !== null ) { return l[ i ]; }
		}
		return null;
	}
	document.addEventListener( 'keydown', function ( e ) {
		if ( e.key !== '/' || e.ctrlKey || e.metaKey || e.altKey || e.defaultPrevented ) { return; }
		var t = e.target, tg = t && t.tagName;
		if ( tg === 'INPUT' || tg === 'TEXTAREA' || tg === 'SELECT' || ( t && t.isContentEditable ) ) { return; }
		var b = box();
		if ( b ) { e.preventDefault(); b.focus(); b.select(); }
	} );
	var b0 = document.querySelectorAll( 'input[type="search"]' );
	for ( var j = 0; j < b0.length; j++ ) { b0[ j ].setAttribute( 'aria-keyshortcuts', '/' ); }
}() );
