/* Listing page: lazy Leaflet map (main pin + numbered nearby venues). */
( function () {
	var box = document.querySelector( '[data-ds-vmap]' ), dataEl = document.getElementById( 'ds-vmapdata' );
	if ( ! box || ! dataEl || ! window.DIRS ) { return; }
	var D = JSON.parse( dataEl.textContent ), C = window.DIRS, started = false;
	function js( s ) { return new Promise( function ( ok, bad ) { var t = document.createElement( 'script' ); t.src = s; t.onload = ok; t.onerror = bad; document.head.appendChild( t ); } ); }
	function css( h ) { var l = document.createElement( 'link' ); l.rel = 'stylesheet'; l.href = h; document.head.appendChild( l ); }
	function esc( s ) { return String( s ).replace( /[&<>"']/g, function ( c ) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ c ]; } ); }
	function start() {
		if ( started ) { return; } started = true;
		var q = '?ver=' + C.ver;
		css( C.vendor + 'leaflet.css' + q );
		( window.L && L.map ? Promise.resolve() : js( C.vendor + 'leaflet.js' + q ) ).then( build ).catch( function () {
			var ph = box.querySelector( '.ds-map-ph' ); if ( ph ) { ph.textContent = 'The map could not load.'; }
		} );
	}
	function build() {
		box.innerHTML = '';
		var main = L.latLng( D.main[ 0 ], D.main[ 1 ] );
		L.Marker.mergeOptions( { keyboard: false } ); /* pins are not tab stops; the nearby list below is the keyboard route */
		var map = L.map( box, { scrollWheelZoom: false, zoomSnap: 0.25 } );
		L.tileLayer( C.tileUrl || 'https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 18, attribution: C.tileAttr || 'Map data &copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap contributors</a>' } ).addTo( map );
		var pts = [ main ].concat( D.near.map( function ( n ) { return L.latLng( n[ 0 ], n[ 1 ] ); } ) );
		map.fitBounds( L.latLngBounds( pts ), { paddingTopLeft: [ 64, 60 ], paddingBottomRight: [ 40, 30 ], maxZoom: 14 } ); // 1.5.45 (REVIEW-1544 NICE-5): clear of the zoom buttons (top left)
		/* main listing: large pin with a white dot, drawn above the nearby pins */
		var mainIcon = L.divIcon( { className: '', html: '<div class="ds-vpin"><svg viewBox="-22 -58 44 60" aria-hidden="true"><path d="M0 0 C0 0 -19 -21 -19 -34 A19 19 0 0 1 19 -34 C19 -21 0 0 0 0Z" fill="#2f7a4a" stroke="#3a2a12" stroke-width="2.4"/><circle cx="0" cy="-34" r="9" fill="#fff" stroke="#3a2a12" stroke-width="1.4"/></svg></div>', iconSize: [ 58, 78 ], iconAnchor: [ 29, 76 ] } );
		L.marker( main, { icon: mainIcon, zIndexOffset: 3000, keyboard: false, title: D.main[ 2 ] } ).addTo( map );
		var layer = L.layerGroup().addTo( map );
		function drawNear() {
			layer.clearLayers();
			var mp = map.latLngToLayerPoint( main );
			D.near.forEach( function ( n ) {
				var ll = L.latLng( n[ 0 ], n[ 1 ] ), p = map.latLngToLayerPoint( ll ), at = ll;
				/* too close to the main pin body (about 58 x 78 px above its point): move it sideways with a leader line */
				if ( Math.abs( p.x - mp.x ) < 42 && p.y > mp.y - 90 && p.y < mp.y + 18 ) {
					var side = p.x >= mp.x ? 1 : -1, tp = L.point( mp.x + side * ( 54 + n[ 4 ] * 4 ), Math.min( Math.max( p.y, mp.y - 60 ), mp.y + 4 ) - ( n[ 4 ] % 2 ) * 22 );
					at = map.layerPointToLatLng( tp );
					L.polyline( [ ll, at ], { color: '#3a2a12', weight: 2, interactive: false } ).addTo( layer );
					L.circleMarker( ll, { radius: 3.5, color: '#3a2a12', fillColor: '#3a2a12', fillOpacity: 1, interactive: false } ).addTo( layer );
				}
				L.marker( at, { icon: L.divIcon( { className: '', html: '<div class="ds-npin">' + n[ 4 ] + '</div>', iconSize: [ 28, 28 ], iconAnchor: [ 14, 14 ] } ), title: n[ 4 ] + '. ' + n[ 2 ], alt: n[ 4 ] + '. ' + n[ 2 ], riseOnHover: true } )
					.bindPopup( '<a href="' + esc( n[ 3 ] ) + '">' + n[ 4 ] + '. ' + esc( n[ 2 ] ) + '</a>' ).addTo( layer );
			} );
		}
		drawNear();
		map.on( 'zoomend', drawNear );
	}
	if ( 'IntersectionObserver' in window ) {
		var io = new IntersectionObserver( function ( es ) { if ( es.some( function ( e ) { return e.isIntersecting; } ) ) { io.disconnect(); start(); } }, { rootMargin: '600px' } );
		io.observe( box );
	} else { start(); }
} )();

/* On site: on phones, rows after the first 5 sit behind "More facilities" and notes clamp to 2 lines until opened (all rows show without JS and on wider screens). */
( function () {
	var btn = document.querySelector( '.ds-osfold' ), box = btn && btn.closest( '.ds-onsite' );
	if ( ! btn || ! box ) { return; }
	var less = btn.textContent, more = btn.getAttribute( 'data-more' );
	function set( open ) {
		box.classList.toggle( 'ds-osc', ! open );
		btn.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
		btn.textContent = open ? less : more;
	}
	btn.hidden = false;
	set( false );
	btn.addEventListener( 'click', function () {
		var open = btn.getAttribute( 'aria-expanded' ) !== 'true';
		set( open );
	} );
} )();

/* On site, desktop: a stay note clamped to 2 lines (it sits beside type tags) gets a "Show more" toggle. */
( function () {
	var mq = window.matchMedia( '(min-width: 1024px)' );
	document.querySelectorAll( '.ds-os-i .ds-ostags' ).forEach( function ( tags ) {
		var li = tags.closest( '.ds-os-i' ), sm = li && li.querySelector( '.ds-os-t small' );
		if ( ! sm ) { return; }
		var btn = null;
		var check = function () {
			if ( btn || ! mq.matches || sm.scrollHeight <= sm.clientHeight + 1 ) { return; }
			btn = document.createElement( 'button' );
			btn.type = 'button'; btn.className = 'ds-osnm'; btn.setAttribute( 'aria-expanded', 'false' );
			btn.textContent = 'Show more';
			btn.addEventListener( 'click', function () {
				var open = li.classList.toggle( 'ds-osfull' );
				btn.textContent = open ? 'Show less' : 'Show more'; btn.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
			} );
			( li.querySelector( '.ds-os-t b' ) || sm ).insertAdjacentElement( 'afterend', btn ); // beside the heading: no extra line
		};
		check();
		( mq.addEventListener ? mq.addEventListener( 'change', check ) : mq.addListener( check ) );
	} );
} )();

/* 0.3.47: phones: the fixed quick-actions bar (Call / Directions / Website) covered the in-page action buttons
   ("Report a change" etc.) on first view. Slide the bar away while those buttons are on screen; it comes back once
   they scroll out, so there is always one set of actions visible and nothing is hidden underneath. */
( function dsMbarInit() {
	if ( document.readyState === 'loading' ) { document.addEventListener( 'DOMContentLoaded', dsMbarInit ); return; }
	var bar = document.querySelector( '.ds-mbar' ), acts = document.querySelectorAll( '.ds-vbookm, .ds-vtools, .ds-vacts' ), on = new Set();
	if ( ! bar || ! acts.length || ! ( 'IntersectionObserver' in window ) ) { return; }
	var io = new IntersectionObserver( function ( es ) {
		es.forEach( function ( e ) { if ( e.isIntersecting ) { on.add( e.target ); } else { on.delete( e.target ); } } );
		document.body.classList.toggle( 'ds-vacts-on', on.size > 0 );
	}, { rootMargin: '0px 0px -90px 0px' } );
	acts.forEach( function ( a ) { io.observe( a ); } ); /* hidden copies (display:none) never intersect */
} )();
