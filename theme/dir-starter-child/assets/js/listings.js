/* Listings: filters, mobile filter panel, list/map toggle, results map (Leaflet + markercluster, lazy). */
( function () {
	var C = window.DIRS || {};
	var N1 = C.one || 'result', NM = C.many || 'results';
	var mq = window.matchMedia( '(max-width: 760px)' );
	var body = document.body;

	/* ---- filters ---- */
	var form = document.querySelector( '[data-ds-filters]' );
	if ( form ) {
		body.classList.add( 'ds-js' );
		var fbtn = form.querySelector( '.ds-fbtn' ), panel = form.querySelector( '.ds-fpanel' );
		form.addEventListener( 'submit', function () {
			// Drop empty fields so result URLs stay short and clean.
			Array.prototype.forEach.call( form.elements, function ( el ) { if ( el.tagName === 'SELECT' && el.name && ! el.value ) { el.disabled = true; } } );
		} );
		/* Phones: options with data-short (e.g. "Cheapest day ticket" -> "Cheapest") use the short label so the Sort button isn't cut off;
		   very narrow phones (≤380px) use data-xs where given ("A–Z", "Recent", "Best"). Desktop keeps the full labels. */
		var mqxs = window.matchMedia( '(max-width: 380px)' );
		var shorts = form.querySelectorAll( 'option[data-short], option[data-xs]' );
		var shortLabels = function () {
			Array.prototype.forEach.call( shorts, function ( o ) {
				if ( ! o.dataset.full ) { o.dataset.full = o.textContent; }
				o.textContent = ( mqxs.matches && o.dataset.xs ) || ( mq.matches && o.dataset.short ) || o.dataset.full;
			} );
		};
		if ( shorts.length ) {
			shortLabels();
			[ mq, mqxs ].forEach( function ( m ) { m.addEventListener ? m.addEventListener( 'change', shortLabels ) : m.addListener( shortLabels ); } );
		}
		form.querySelectorAll( '[data-autosubmit]' ).forEach( function ( s ) {
			s.addEventListener( 'change', function () {
				var inPanel = panel.contains( s );
				if ( mq.matches && inPanel ) { return; } // mobile panel: wait for "Apply filters"
				form.requestSubmit ? form.requestSubmit() : form.submit();
			} );
		} );
		/* Phone filter sheet: a modal dialog while open (role=dialog, aria-modal, page behind inert, Tab kept inside).
		   Ticks are staged until "Show N results"; Close / Escape put the panel back as it was (the page's filters). */
		var apply = form.querySelector( '.ds-apply' );
		var live = document.createElement( 'span' );
		live.className = 'ds-sr'; live.setAttribute( 'aria-live', 'polite' ); live.id = 'ds-flive';
		panel.appendChild( live );
		var inerted = [], snap = null, applyTxt = '';
		var setInert = function ( on ) {
			if ( on ) {
				for ( var el = panel; el && el !== body; el = el.parentNode ) {
					Array.prototype.forEach.call( el.parentNode.children, function ( sib ) {
						if ( sib !== el && ! sib.inert && [ 'SCRIPT', 'STYLE', 'LINK' ].indexOf( sib.tagName ) < 0 ) { sib.inert = true; inerted.push( sib ); }
					} );
				}
			} else {
				inerted.forEach( function ( x ) { x.inert = false; } );
				inerted = [];
			}
		};
		var fields = function () { return Array.prototype.filter.call( panel.querySelectorAll( 'input, select' ), function ( el ) { return el.name && el.type !== 'hidden'; } ); };
		var takeSnap = function () { return fields().map( function ( el ) { return [ el, el.type === 'checkbox' || el.type === 'radio' ? el.checked : el.value ]; } ); };
		var syncUi = function () {
			form.querySelectorAll( '.ds-tog input' ).forEach( function ( cb ) { cb.closest( '.ds-tog' ).classList.toggle( 'on', cb.checked ); } );
			panel.querySelectorAll( '.ds-facd' ).forEach( function ( d ) {
				var sm = d.querySelector( 'summary' ), n = d.querySelectorAll( 'input[type=checkbox]:checked' ).length;
				if ( ! sm.getAttribute( 'data-base' ) ) { sm.setAttribute( 'data-base', sm.textContent.replace( /\s*\(\d+\)\s*$/, '' ) ); }
				sm.textContent = sm.getAttribute( 'data-base' ) + ( n ? ' (' + n + ')' : '' );
				d.classList.toggle( 'on', n > 0 );
			} );
			panel.querySelectorAll( '.ds-dd select' ).forEach( function ( sel ) { var w = sel.closest( '.ds-dd' ); if ( w && ! w.classList.contains( 'ds-sortw' ) ) { w.classList.toggle( 'on', sel.value !== '' ); } } );
		};
		if ( fbtn ) {
			var toggle = function ( open, keep ) {
				fbtn.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
				form.classList.toggle( 'is-open', open );
				body.classList.toggle( 'ds-fopen', open ); /* hides the floating Map button and locks page scroll while the sheet is open */
				if ( open ) {
					panel.setAttribute( 'role', 'dialog' ); panel.setAttribute( 'aria-modal', 'true' ); panel.setAttribute( 'aria-labelledby', 'ds-fhead' );
					snap = takeSnap(); applyTxt = apply ? apply.textContent : '';
					setInert( true );
					var first = panel.querySelector( 'input:not([type=hidden]), select, summary' ); first && first.focus();
				} else {
					if ( ! keep && snap ) { /* not applied: back to the page's filters */
						snap.forEach( function ( x ) { if ( x[0].type === 'checkbox' || x[0].type === 'radio' ) { x[0].checked = x[1]; } else { x[0].value = x[1]; } } );
						syncUi(); if ( apply ) { apply.textContent = applyTxt; } live.textContent = '';
					}
					snap = null;
					setInert( false );
					panel.setAttribute( 'role', 'group' ); panel.removeAttribute( 'aria-modal' );
					fbtn.focus();
				}
			};
			fbtn.addEventListener( 'click', function () { toggle( fbtn.getAttribute( 'aria-expanded' ) !== 'true' ); } );
			var fclose = form.querySelector( '.ds-fclose' );
			if ( fclose ) { fclose.addEventListener( 'click', function () { toggle( false ); } ); }
			document.addEventListener( 'keydown', function ( e ) {
				if ( ! form.classList.contains( 'is-open' ) ) { return; }
				if ( e.key === 'Escape' ) { e.preventDefault(); toggle( false ); return; }
				if ( e.key === 'Tab' ) { /* keep Tab inside the sheet (inert covers the page; this also wraps last -> first) */
					var f = Array.prototype.filter.call( panel.querySelectorAll( 'a[href], button, input:not([type=hidden]), select, summary' ), function ( x ) { return ! x.disabled && x.offsetParent !== null; } );
					if ( ! f.length ) { return; }
					if ( e.shiftKey && document.activeElement === f[0] ) { e.preventDefault(); f[ f.length - 1 ].focus(); }
					else if ( ! e.shiftKey && document.activeElement === f[ f.length - 1 ] ) { e.preventDefault(); f[0].focus(); }
				}
			} );
			form.addEventListener( 'submit', function () { if ( form.classList.contains( 'is-open' ) ) { snap = null; } } );
			mq.addEventListener && mq.addEventListener( 'change', function () { if ( ! mq.matches && form.classList.contains( 'is-open' ) ) { toggle( false ); } } );
		}
		panel.addEventListener( 'change', syncUi );
		/* Type / Facilities pop-ups. Desktop: one open at a time; closing it (click outside, its own button, opening the
		   other) applies changed ticks like the other filters; Escape puts the ticks back, closes it and returns focus to its button;
		   ticking keeps it open. Phone sheet: only "one open at a time" (ticks wait for "Show N results", Escape closes the sheet). */
		var dds = Array.prototype.slice.call( panel.querySelectorAll( 'details.ds-facd' ) );
		var ticks = function ( d ) { return Array.prototype.map.call( d.querySelectorAll( 'input[type=checkbox]' ), function ( c ) { return c.checked; } ); };
		dds.forEach( function ( d ) {
			d.addEventListener( 'toggle', function () {
				if ( d.open ) {
					d._snap = ticks( d );
					dds.forEach( function ( o ) { if ( o !== d && o.open ) { o.open = false; } } );
				} else if ( ! mq.matches && d._snap && ticks( d ).join() !== d._snap.join() ) {
					d._snap = null;
					form.requestSubmit ? form.requestSubmit() : form.submit();
				}
			} );
		} );
		document.addEventListener( 'click', function ( e ) {
			if ( mq.matches ) { return; }
			dds.forEach( function ( d ) { if ( d.open && ! d.contains( e.target ) ) { d.open = false; } } );
		} );
		document.addEventListener( 'keydown', function ( e ) {
			if ( e.key !== 'Escape' || mq.matches ) { return; }
			dds.forEach( function ( d ) {
				if ( ! d.open ) { return; }
				e.preventDefault();
				var cb = d.querySelectorAll( 'input[type=checkbox]' );
				( d._snap || [] ).forEach( function ( v, i ) { if ( cb[ i ] ) { cb[ i ].checked = v; } } );
				syncUi();
				d.open = false;
				d.querySelector( 'summary' ).focus();
			} );
		} );
		/* Phones: the floating Map button must not sit on top of the active-filter chips (e.g. their second row on load):
		   while any chip is inside the bottom band the button uses, the button steps aside. */
		var achips = document.querySelector( '.ds-achips' );
		if ( achips && 'IntersectionObserver' in window ) {
			var band = function () { return '-' + Math.max( 0, window.innerHeight - 96 ) + 'px 0px 0px 0px'; };
			var mk = function () {
				var io = new IntersectionObserver( function ( en ) { body.classList.toggle( 'ds-fabaside', en.some( function ( x ) { return x.isIntersecting; } ) ); }, { rootMargin: band() } );
				achips.querySelectorAll( '.ds-achip' ).forEach( function ( c ) { io.observe( c ); } );
				return io;
			};
			var obs = mk();
			window.addEventListener( 'resize', function () { obs.disconnect(); obs = mk(); } );
		}
		/* toggles: pill state */
		form.querySelectorAll( '.ds-tog input' ).forEach( function ( cb ) {
			cb.addEventListener( 'change', function () { cb.closest( '.ds-tog' ).classList.toggle( 'on', cb.checked ); } );
		} );
		/* "Show N results": live count for the choices in the panel (not for keyword searches, which the count endpoint can't match) */
		var md = document.getElementById( 'ds-mapdata' ), timer = null, seq = 0;
		if ( apply && ! apply.getAttribute( 'data-kw' ) && C.countUrl ) {
			var base = {};
			try { ( new URLSearchParams( ( JSON.parse( md ? md.textContent : '{}' ).q ) || '' ) ).forEach( function ( v, k ) { if ( [ 'term', 'lat', 'lon', 'dist', 'town', 'county' ].indexOf( k ) >= 0 ) { base[ k ] = v; } } ); } catch ( e ) {}
			var recount = function () {
				var p = new URLSearchParams();
				Object.keys( base ).forEach( function ( k ) { p.set( k, base[ k ] ); } );
				Array.prototype.forEach.call( form.elements, function ( el ) {
					if ( ! el.name || el.disabled || [ 'sort_by', 'geodir_search', 'stype', 's', 'snear', 'sgeo_lat', 'sgeo_lon' ].indexOf( el.name ) >= 0 ) { return; }
					if ( ( el.type === 'checkbox' || el.type === 'radio' ) && ! el.checked ) { return; }
					if ( el.type === 'hidden' && el.value === 'any' ) { return; }
					if ( el.value === '' ) { return; }
					if ( el.name === 'dist' ) { p.set( 'dist', el.value ); return; }
					el.name.slice( -2 ) === '[]' ? p.append( el.name, el.value ) : p.set( el.name, el.value );
				} );
				var my = ++seq;
				fetch( C.countUrl + ( C.countUrl.indexOf( '?' ) < 0 ? '?' : '&' ) + p.toString() ).then( function ( r ) { return r.json(); } ).then( function ( j ) {
					if ( my !== seq || ! j || typeof j.n !== 'number' ) { return; }
					apply.textContent = 'Show ' + j.n.toLocaleString( 'en-GB' ) + ' ' + ( j.n === 1 ? N1 : NM );
					if ( form.classList.contains( 'is-open' ) ) { live.textContent = j.n.toLocaleString( 'en-GB' ) + ( j.n === 1 ? ' ' + N1 + ' matches' : ' ' + NM + ' match' ) + ' these filters'; }
				} ).catch( function () {} );
			};
			panel.addEventListener( 'change', function () { clearTimeout( timer ); timer = setTimeout( recount, 150 ); } );
		}
	}

	/* ---- map ---- */
	var box = document.querySelector( '[data-ds-lmap]' ), dataEl = document.getElementById( 'ds-mapdata' );
	if ( ! box || ! dataEl ) { return; }
	var D = JSON.parse( dataEl.textContent || '{}' ), map = null, markers = {}, numGroup = null, started = false, readyCbs = [];
	var keyb = document.querySelector( '.ds-keyb' ), key = document.getElementById( 'ds-key' );
	if ( keyb && key ) {
		keyb.addEventListener( 'click', function () { var o = key.hidden; key.hidden = ! o; keyb.setAttribute( 'aria-expanded', o ? 'true' : 'false' ); } );
	}
	function js( s ) { return new Promise( function ( ok, bad ) { var t = document.createElement( 'script' ); t.src = s; t.onload = ok; t.onerror = bad; document.head.appendChild( t ); } ); }
	function css( h ) { var l = document.createElement( 'link' ); l.rel = 'stylesheet'; l.href = h; document.head.appendChild( l ); }
	function esc( s ) { return String( s ).replace( /[&<>"']/g, function ( c ) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ c ]; } ); }
	var refit = null; /* 0.3.47: refit pins when the map is shown at a new size (phones: the map was fitted while hidden, Devon opened at zoom 5) */
	function ready( cb ) { map ? cb() : readyCbs.push( cb ); }

	function start() {
		if ( started ) { return; } started = true;
		var v = C.vendor, q = '?ver=' + C.ver;
		css( v + 'leaflet.css' + q ); css( v + 'MarkerCluster.css' + q );
		var pts = fetch( C.pointsUrl + ( D.q ? ( C.pointsUrl.indexOf( '?' ) < 0 ? '?' : '&' ) + D.q : '' ) ).then( function ( r ) { return r.json(); } );
		var lf = ( window.L && L.map ) ? Promise.resolve() : js( v + 'leaflet.js' + q );
		lf.then( function () { return L.markerClusterGroup ? null : js( v + 'leaflet.markercluster.js' + q ); } ).then( function () { return pts; } ).then( build ).catch( function () {
			var ph = box.querySelector( '.ds-map-ph' ); if ( ph ) { ph.textContent = 'The map could not load.'; }
		} );
	}

	function build( all ) {
		var byId = {}; all.forEach( function ( p ) { byId[ p[ 5 ] ] = p; } );
		box.innerHTML = '';
		L.Marker.mergeOptions( { keyboard: false } ); /* pins and clusters are not tab stops; each numbered pin matches a result card, which is the keyboard route */
		map = L.map( box, { scrollWheelZoom: false, zoomSnap: 0.25, keyboard: true } );
		map.invalidateSize(); /* box may have just been sized (hubs) */
		L.tileLayer( C.tileUrl || 'https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 18, attribution: C.tileAttr || 'Map data &copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap contributors</a>' } ).addTo( map );
		var others = L.markerClusterGroup( { showCoverageOnHover: false, maxClusterRadius: 50, iconCreateFunction: function ( c ) {
			var n = c.getChildCount(), s = n < 10 ? 30 : ( n < 100 ? 36 : 44 );
			return L.divIcon( { html: '<div class="ds-clu ds-clu-o" style="width:' + s + 'px;height:' + s + 'px">' + n + '</div>', className: '', iconSize: [ s, s ] } );
		} } );
		numGroup = L.markerClusterGroup( { showCoverageOnHover: false, maxClusterRadius: D.hub ? 1 : 22, /* 1.5.41: club hubs show every numbered pin */ spiderfyDistanceMultiplier: 1.8, zoomToBoundsOnClick: false, iconCreateFunction: function ( c ) {
			var nums = c.getAllChildMarkers().map( function ( m ) { return m.options.ufNum; } ).sort( function ( a, b ) { return a - b; } );
			var lab = nums.length <= 3 ? nums.join( ',' ) : nums[ 0 ] + '–' + nums[ nums.length - 1 ], w = Math.max( 34, lab.length * 8 + 16 );
			return L.divIcon( { html: '<div class="ds-clu ds-clu-n" data-n="' + nums.length + '" title="Results ' + nums.join( ', ' ) + ' – select to spread out" style="width:' + w + 'px">' + lab + '</div>', className: '', iconSize: [ w, 34 ] } );
		} } );
		numGroup.on( 'clusterclick', function ( e ) { e.layer.spiderfy(); } );
		/* 0.3.0: p[ 6 ] = kind marker letter (g golf, r range, p par 3, f footgolf, c crazy golf): coloured dots / pin badges */
		var dots = {}, dotFor = function ( k ) { k = /^[a-z]$/.test( k || '' ) ? k : ''; return dots[ k ] || ( dots[ k ] = L.divIcon( { html: '<div class="ds-dot2' + ( k ? ' m-' + k : '' ) + '"></div>', className: '', iconSize: [ 12, 12 ] } ) ); };
		var pts = [], fitPts = null;
		( D.ids || [] ).forEach( function ( id ) {
			var p = byId[ id ]; if ( ! p ) { return; }
			var num = D.page && D.page[ id ];
			pts.push( [ p[ 0 ], p[ 1 ] ] );
			if ( num ) {
				var m = L.marker( [ p[ 0 ], p[ 1 ] ], { icon: L.divIcon( { html: '<div class="ds-pin' + ( /^[a-z]$/.test( p[ 6 ] || '' ) ? ' m-' + p[ 6 ] : '' ) + '"><span>' + num + '</span></div>', className: '', iconSize: [ 30, 40 ], iconAnchor: [ 15, 40 ] } ), title: num + '. ' + p[ 2 ], alt: num + '. ' + p[ 2 ], ufNum: num, zIndexOffset: 500 } );
				m.on( 'click', function () { pick( id, num, p ); } );
				markers[ id ] = m; numGroup.addLayer( m );
			} else {
				others.addLayer( L.marker( [ p[ 0 ], p[ 1 ] ], { icon: dotFor( p[ 6 ] ), title: p[ 2 ], alt: p[ 2 ] } ).bindPopup( '<a href="' + esc( p[ 3 ] ) + '">' + esc( p[ 2 ] ) + '</a>' + ( p[ 4 ] ? '<br>' + esc( p[ 4 ] ) : '' ) ) );
			}
		} );
		/* 0.3.34: venues near the town but filed under other towns: lighter pins, inside the fitted view */
		var nearIc = L.divIcon( { html: '<div class="ds-dot2 ds-dot-near"></div>', className: '', iconSize: [ 12, 12 ] } ), nearLayer = L.layerGroup();
		( D.near || [] ).forEach( function ( p ) {
			pts.push( [ p[ 0 ], p[ 1 ] ] );
			nearLayer.addLayer( L.marker( [ p[ 0 ], p[ 1 ] ], { icon: nearIc, title: p[ 2 ] + ' (' + p[ 4 ] + ')', alt: p[ 2 ], opacity: 0.6 } ).bindPopup( '<a href="' + esc( p[ 3 ] ) + '">' + esc( p[ 2 ] ) + '</a><br>' + esc( p[ 4 ] ) ) );
		} );
		if ( D.center ) {
			map.fitBounds( L.latLng( D.center ).toBounds( D.radius * 1609.34 * 2 ), { paddingTopLeft: [ 60, 60 ], paddingBottomRight: [ 24, 24 ] } );
			L.circle( D.center, { radius: D.radius * 1609.34, color: '#2f7a4a', weight: 2, dashArray: '7 6', fillColor: '#2f7a4a', fillOpacity: 0.05, interactive: false } ).addTo( map );
			L.circleMarker( D.center, { radius: 5, color: '#23301f', fillColor: '#23301f', fillOpacity: 1, interactive: false } ).addTo( map );
		} else if ( pts.length ) {
			fitPts = function () {
				map.fitBounds( L.latLngBounds( pts ), { paddingTopLeft: [ 60, 60 ], paddingBottomRight: [ 30, 16 ], maxZoom: 13, animate: false } );
				if ( ! D.hub || pts.length < 2 ) { return; }
				/* 1.5.42 hubs: nudge zoom in (up to +1) while very close pins overlap and every pin still fits */
				var sz = map.getSize(), z0 = map.getZoom(), best = z0;
				var gap = function ( z ) {
					var px = pts.map( function ( q ) { return map.project( q, z ); } ), c = map.project( map.getCenter(), z ), min = 1e9, fits = true;
					px.forEach( function ( a, i ) {
						var x = a.x - c.x + sz.x / 2, y = a.y - c.y + sz.y / 2;
						if ( x < 18 || x > sz.x - 18 || y < 46 || y > sz.y - 6 ) { fits = false; }
						for ( var j = i + 1; j < px.length; j++ ) { min = Math.min( min, a.distanceTo( px[ j ] ) ); }
					} );
					return { min: min, fits: fits };
				};
				for ( var z = z0 + 0.25; z <= Math.min( z0 + 1, 13 ); z += 0.25 ) {
					if ( gap( best ).min >= 36 ) { break; }
					var g = gap( z ); if ( ! g.fits ) { break; } best = z;
				}
				if ( best !== z0 ) { map.setZoom( best, { animate: false } ); }
			}; /* room for the 40px pin above its anchor */ /* 1.5.41: room for the 40px pin above its anchor */
			fitPts();
			var fitSz = map.getSize(), moved = false;
			map.on( 'dragstart', function () { moved = true; } );
			refit = function () { var z = map.getSize(); if ( ! moved && ( z.x !== fitSz.x || z.y !== fitSz.y ) && z.x > 0 && z.y > 0 ) { fitSz = z; fitPts(); } };
		} else {
			map.setView( [ 54.2, -2.5 ], 5.5 );
		}
		map.addLayer( nearLayer ); map.addLayer( others ); map.addLayer( numGroup ); // after the view is set (markercluster needs a zoom)
		var n = ( D.ids || [] ).length;
		box.setAttribute( 'role', 'region' ); // aria-label needs a role on a div (WCAG 4.1.2)
		box.setAttribute( 'aria-label', 'Map of ' + n + ' ' + ( n === 1 ? N1 : NM ) + '. Numbered pins match the numbered results.' );
		readyCbs.forEach( function ( cb ) { cb(); } ); readyCbs = [];
		var sz0 = map.getSize();
		setTimeout( function () { map.invalidateSize(); var sz1 = map.getSize(); if ( fitPts && ( sz1.x !== sz0.x || sz1.y !== sz0.y ) ) { fitPts(); } }, 60 );
	}

	function markerEl( id ) {
		var m = markers[ id ]; if ( ! m || ! numGroup ) { return null; }
		var vis = numGroup.getVisibleParent( m );
		return vis && vis.getElement ? vis.getElement() : null;
	}
	function hl( id, on ) {
		ready( function () {
			var el = markerEl( id ); if ( el ) { el.classList.toggle( 'is-hl', on ); }
			if ( markers[ id ] ) { markers[ id ].setZIndexOffset( on ? 2000 : 500 ); }
		} );
	}
	/* card <-> pin */
	document.querySelectorAll( '.ds-row' ).forEach( function ( row ) {
		var id = row.getAttribute( 'data-id' );
		row.addEventListener( 'mouseenter', function () { hl( id, true ); } );
		row.addEventListener( 'mouseleave', function () { hl( id, false ); } );
		row.addEventListener( 'focusin', function () { hl( id, true ); } );
		row.addEventListener( 'focusout', function () { hl( id, false ); } );
	} );
	var sel = null;
	function pick( id, num, p ) {
		if ( body.classList.contains( 'ds-mapview' ) ) {
			if ( ! sel ) { sel = document.createElement( 'a' ); sel.className = 'ds-sel'; box.parentNode.appendChild( sel ); }
			var row = document.getElementById( 'v-' + id ), loc = row ? row.querySelector( '.ds-rloc' ) : null, dist = row ? row.querySelector( '.ds-dist' ) : null;
			sel.href = p[ 3 ];
			sel.innerHTML = '<span class="ds-num">' + num + '</span><span><b>' + esc( p[ 2 ] ) + '</b><small>' + esc( ( loc ? loc.textContent : p[ 4 ] ) + ( dist ? ' · ' + dist.textContent : '' ) ) + '</small></span>';
			return;
		}
		var r = document.getElementById( 'v-' + id );
		if ( r ) {
			r.scrollIntoView( { behavior: 'smooth', block: 'center' } );
			r.classList.add( 'is-picked' ); setTimeout( function () { r.classList.remove( 'is-picked' ); }, 1600 );
			var a = r.querySelector( '.ds-rlink' ); a && a.focus( { preventScroll: true } );
		}
	}

	/* list / map toggle (mobile) */
	var tog = document.querySelector( '.ds-maptog' );
	function setView( mapOn ) {
		body.classList.toggle( 'ds-mapview', mapOn );
		if ( tog ) { tog.setAttribute( 'aria-pressed', mapOn ? 'true' : 'false' ); }
		if ( mapOn ) {
			window.scrollTo( 0, 0 );
			var col = document.querySelector( '.ds-mapcol' );
			document.documentElement.style.setProperty( '--ds-top', Math.round( col.getBoundingClientRect().top ) + 'px' );
			start();
			ready( function () { map.invalidateSize(); if ( refit ) { refit(); } } );
		} else if ( sel ) { sel.remove(); sel = null; }
	}
	if ( tog ) { tog.addEventListener( 'click', function () { setView( ! body.classList.contains( 'ds-mapview' ) ); } ); }
	/* 0.3.75 (review: on phones the floating Map button sat on top of the chips and the cards' Book buttons): it shows once
	   the result count has scrolled off the top, hides while the visitor scrolls down the list, comes back as soon as they
	   scroll up or reach the end, and always shows in map view. Passive scroll listener, one rAF per frame, no layout reads
	   other than the count's position. */
	( function () {
		var cnt = document.getElementById( 'ds-count' );
		if ( ! tog || ! cnt || ! window.requestAnimationFrame ) { body.classList.add( 'ds-fab-on' ); return; }
		var lastY = window.pageYOffset, queued = false;
		function upd() {
			queued = false;
			var y = window.pageYOffset, past = cnt.getBoundingClientRect().bottom < 0,
				end = y + window.innerHeight >= document.documentElement.scrollHeight - 120,
				on = body.classList.contains( 'ds-mapview' ) || ( past && ( y < lastY - 4 || end ) ) || ( past && body.classList.contains( 'ds-fab-on' ) && Math.abs( y - lastY ) <= 4 );
			body.classList.toggle( 'ds-fab-on', on );
			lastY = y;
		}
		window.addEventListener( 'scroll', function () { if ( ! queued ) { queued = true; requestAnimationFrame( upd ); } }, { passive: true } );
		upd();
	} )();
	window.addEventListener( 'resize', function () { if ( map ) { map.invalidateSize(); if ( refit ) { refit(); } } } );

	/* lazy init:
	 *  - Desktop (>760): start when idle (map column always visible).
	 *  - Places mobile: start only when .ds-maptog turns on map view.
	 *  - Location hubs (and any page with [data-ds-lmap] but no maptog): map is inline
	 *    on narrow viewports too — start when the box intersects the viewport.
	 */
	function startWhenVisible() {
		if ( ! ( 'IntersectionObserver' in window ) ) {
			( window.requestIdleCallback || function ( f ) { setTimeout( f, 200 ); } )( function () { start(); ready( function () { map && map.invalidateSize(); } ); } );
			return;
		}
		var io = new IntersectionObserver( function ( entries ) {
			if ( ! entries.some( function ( e ) { return e.isIntersecting; } ) ) { return; }
			io.disconnect();
			( window.requestIdleCallback || function ( f ) { setTimeout( f, 50 ); } )( function () {
				start();
				ready( function () { map && map.invalidateSize(); } );
			} );
		}, { rootMargin: '120px 0px', threshold: 0.01 } );
		io.observe( box );
	}
	if ( ! mq.matches ) {
		( window.requestIdleCallback || function ( f ) { setTimeout( f, 200 ); } )( start );
	} else if ( ! tog || body.classList.contains( 'ds-location-hub' ) ) {
		startWhenVisible();
	}
	mq.addEventListener && mq.addEventListener( 'change', function ( e ) {
		if ( ! e.matches ) {
			setView( false );
			start();
			ready( function () { map.invalidateSize(); } );
		} else if ( ! tog || body.classList.contains( 'ds-location-hub' ) ) {
			startWhenVisible();
		}
	} );
} )();
