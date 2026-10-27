/* Directory starter: as-you-type listing suggestions for the search boxes (ARIA 1.2 combobox + listbox).
   The index (/wp-json/dirs/v1/search-index) is fetched on first use (1.5.31: kept in memory only; the browser's HTTP cache
   keeps the versioned file, so nothing is written to localStorage).
   Typing and pressing Enter still submits the normal search (postcodes, towns, keywords); a suggestion is only
   followed when it is picked with the arrow keys + Enter, or clicked. */
( function () {
	var C = window.DIRSS || {}, F = window.DIRSFuzzy;
	if ( ! F || ! C.url ) { return; }
	var KEY = 'dirs-sidx', MIN = 2, P = null, loading = null;
	var POSTCODE = /^[A-Z]{1,2}[0-9][A-Z0-9]?(\s+[0-9][A-Z]{0,2}|[0-9][A-Z]{2})?$/i; /* full, partial ("OX29 7") or outward; same shapes as dirs_pc_parse() */

	function load() {
		if ( loading ) { return loading; }
		try { window.localStorage.removeItem( KEY ); } catch ( e ) { /* tidy up the copy older versions stored */ }
		loading = fetch( C.url, { credentials: 'same-origin' } ).then( function ( r ) { if ( ! r.ok ) { throw new Error( 'index ' + r.status ); } return r.json(); } ).then( function ( d ) {
			P = F.prepare( d ); return P;
		} ).catch( function () { loading = null; return null; } );
		return loading;
	}
	/* Query intent for the suggestion row ("Links courses near Leeds"). The server does the real work
	   (dirs_sp_intent() in inc/search-plus.php); the word table comes from directory-config.php via DIRSS.iw:
	   phrase => [ kind, value, label ], kind fill | nm | ty (a type; label = noun) | q (label = qualifier phrase). */
	var IW = C.iw || {};
	var SYN = C.syn || {};
	var NOUN = C.noun || 'Results';
	var SUB = C.sub || [ 'part', 'parts' ];
	var N1 = C.n1 || 'listing', NM = C.nm || 'listings', GRP = C.grp || [ 'group', 'groups' ];
	function ucf( w ) { return w.charAt( 0 ).toUpperCase() + w.slice( 1 ); }
	function intent( p, q ) {
		var n = F.norm( q ), tk = n ? n.split( ' ' ) : [];
		if ( ! tk.length || tk.length > 10 || SYN[ n ] || POSTCODE.test( q.trim() ) ) { return null; }
		if ( ! p.areaNames ) { /* 1.5.55: normalised name => [label, near (town / place), ambiguous]; country, county, town, place */
			p.areaNames = {}; var by = {};
			( F.areaList ? F.areaList( p ) : [] ).forEach( function ( a ) { var k = F.norm( a[ 0 ] ); ( by[ k ] = by[ k ] || [] ).push( a ); } );
			Object.keys( by ).forEach( function ( k ) {
				var rows = by[ k ].slice().sort( function ( x, y ) { return ( F.areaRank( x ) - F.areaRank( y ) ) || ( y[ 3 ] - x[ 3 ] ); } ), b = rows[ 0 ], nat = {};
				rows.forEach( function ( a ) { nat[ a[ 5 ] ] = 1; } );
				var amb = Object.keys( nat ).length > 1 && ! rows.some( function ( a ) { return a[ 4 ] === 0 || a[ 4 ] === 2; } ); /* "Bangor": Wales and NI */
				p.areaNames[ k ] = [ b[ 8 ] || b[ 0 ], b[ 4 ] === 1 || b[ 4 ] === 3, amb ];
			} );
		}
		var place = null, nm = false, sp = '', ty = '', quals = [], seen = {}, kw = [], nf = 0, nint = 0, amb = false;
		for ( var i = 0; i < tk.length; ) {
			if ( ! place && /^[a-z]{1,2}\d[a-z\d]?$/.test( tk[ i ] ) ) {
				var two = i + 1 < tk.length && /^\d[a-z]{0,2}$/.test( tk[ i + 1 ] );
				place = 'near ' + ( two ? tk[ i ] + ' ' + tk[ i + 1 ] : tk[ i ] ).toUpperCase(); i += two ? 2 : 1; continue;
			}
			var best = 0, hit = null, isA = false;
			for ( var l = Math.min( 4, tk.length - i ); l >= 1; l-- ) {
				var ph = tk.slice( i, i + l ).join( ' ' );
				if ( IW[ ph ] ) { best = l; hit = IW[ ph ]; break; }
				if ( ! place && p.areaNames[ ph ] ) { best = l; hit = p.areaNames[ ph ]; isA = true; break; }
			}
			if ( ! best ) { kw.push( tk[ i ] ); i++; continue; }
			i += best;
			if ( isA && hit[ 2 ] ) { amb = true; kw.push( tk.slice( i - best, i ).join( ' ' ) ); continue; } /* both Bangors are shown as Area rows */
			if ( isA ) { place = ( hit[ 1 ] ? 'near ' : 'in ' ) + hit[ 0 ]; continue; }
			if ( hit[ 0 ] === 'fill' ) { nf++; continue; }
			nint++;
			if ( hit[ 0 ] === 'nm' ) { nm = true; } else if ( hit[ 0 ] === 'ty' ) { ty = ty || hit[ 2 ]; } else if ( ! seen[ hit[ 1 ] ] ) { seen[ hit[ 1 ] ] = 1; quals.push( hit[ 2 ] ); }
		}
		if ( place ) { nm = false; }
		var has = sp || ty || quals.length;
		if ( ! place && ! nm && ! has ) { return null; } /* plain keyword (or only filler: no row needed) */
		if ( place && ! has && ! nm && ! kw.length && ! nf ) { return null; } /* a place on its own: the Area row covers it */
		if ( kw.length ) {
			var pad = ' ' + n + ' ';
			p.rn = p.rn || p.idx.r.map( function ( row ) { return ' ' + F.norm( row[ 1 ] ) + ' '; } );
			for ( var r = 0; r < p.rn.length; r++ ) { if ( p.rn[ r ].indexOf( pad ) >= 0 ) { return null; } }
		}
		var noun = ty || NOUN;
		var qs = quals.map( function ( x, k ) { return k && /^with /.test( x ) && /^(with|and) /.test( quals[ k - 1 ] ) ? 'and ' + x.slice( 5 ) : x; } );
		return { label: [ noun ].concat( qs, place ? [ place ] : [], nm ? [ 'near you' ] : [] ).join( ' ' ) + ( kw.length ? ' matching “' + kw.join( ' ' ) + '”' : '' ), kw: kw.length, amb: amb };
	}
	function esc( s ) { return String( s ).replace( /[&<>"']/g, function ( c ) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ c ]; } ); }
	/* Bold the words of the name that match a typed word (exact or prefix only; fuzzy matches are shown plain). */
	function mark( name, q ) {
		var qt = F.tokens( q, true );
		return name.split( /(\s+)/ ).map( function ( w ) {
			var n = F.norm( w ).replace( / /g, '' );
			var hit = n && qt.some( function ( t ) { return t.length >= 2 && n.lastIndexOf( t, 0 ) === 0; } );
			return hit ? '<mark>' + esc( w ) + '</mark>' : esc( w );
		} ).join( '' );
	}

	var n = 0;
	document.querySelectorAll( 'form[data-ds-search]' ).forEach( function ( form ) {
		var input = form.querySelector( 'input[name="s"]' );
		if ( ! input ) { return; }
		n++;
		var lid = 'ds-sugg-' + n, sid = 'ds-sugg-st-' + n;
		var list = document.createElement( 'ul' );
		list.id = lid; list.className = 'ds-sugg'; list.setAttribute( 'role', 'listbox' ); list.setAttribute( 'aria-label', 'Suggested ' + GRP[ 1 ] + ', places and ' + NM ); list.hidden = true;
		var status = document.createElement( 'p' );
		status.id = sid; status.className = 'ds-sr'; status.setAttribute( 'role', 'status' ); status.setAttribute( 'aria-live', 'polite' );
		form.classList.add( 'has-sugg' );
		form.appendChild( list ); form.appendChild( status );
		input.setAttribute( 'role', 'combobox' );
		input.setAttribute( 'aria-autocomplete', 'list' );
		input.setAttribute( 'aria-expanded', 'false' );
		input.setAttribute( 'aria-controls', lid );
		var hint = document.createElement( 'span' );
		hint.id = 'ds-sugg-h-' + n; hint.className = 'ds-sr'; hint.textContent = 'Suggestions appear as you type. Use the up and down arrows to choose one.';
		form.appendChild( hint );
		input.setAttribute( 'aria-describedby', ( input.getAttribute( 'aria-describedby' ) ? input.getAttribute( 'aria-describedby' ) + ' ' : '' ) + hint.id );

		var items = [], active = -1, lastQ = '', timer = 0, seq = 0, held = false, heldT = 0;
		/* 1.5.48: touch the box's attributes only when they really change (rewriting them on every keystroke could make
		   the browser / phone keyboard restart its key handling, which ended a held Backspace after one character). */
		function attr( a, v ) { if ( input.getAttribute( a ) !== v ) { input.setAttribute( a, v ); } }
		function unattr( a ) { if ( input.hasAttribute( a ) ) { input.removeAttribute( a ); } }
		function setActive( i ) {
			active = i;
			items.forEach( function ( li, k ) { li.setAttribute( 'aria-selected', k === i ? 'true' : 'false' ); li.classList.toggle( 'is-active', k === i ); } );
			if ( i >= 0 && items[ i ] ) {
				attr( 'aria-activedescendant', items[ i ].id );
				var li = items[ i ], top = li.offsetTop, bot = top + li.offsetHeight;
				if ( top < list.scrollTop ) { list.scrollTop = top; } else if ( bot > list.scrollTop + list.clientHeight ) { list.scrollTop = bot - list.clientHeight; }
			} else { unattr( 'aria-activedescendant' ); }
		}
		function close() {
			if ( ! list.hidden ) { list.hidden = true; } attr( 'aria-expanded', 'false' ); if ( active !== -1 || input.hasAttribute( 'aria-activedescendant' ) ) { setActive( -1 ); }
		}
		/* The list is position:fixed under the box, so the hero's overflow:hidden cannot clip it. */
		function place() {
			if ( list.hidden ) { return; }
			var r = form.getBoundingClientRect(), vh = window.visualViewport ? window.visualViewport.height : window.innerHeight;
			list.style.left = Math.max( 8, r.left ) + 'px';
			list.style.width = Math.min( r.width, document.documentElement.clientWidth - 16 ) + 'px';
			list.style.top = ( r.bottom + 8 ) + 'px';
			list.style.maxHeight = Math.max( 150, Math.min( 440, vh - r.bottom - 16 ) ) + 'px';
		}
		var raf = 0;
		function schedule() { if ( ! raf ) { raf = window.requestAnimationFrame( function () { raf = 0; place(); } ); } }
		window.addEventListener( 'scroll', schedule, { passive: true } );
		window.addEventListener( 'resize', schedule );
		if ( window.visualViewport ) { window.visualViewport.addEventListener( 'resize', schedule ); }
		function open() { if ( items.length ) { list.hidden = false; attr( 'aria-expanded', 'true' ); place(); } }
		function addRow( cls, href, html ) {
			var k = items.length, li = document.createElement( 'li' );
			li.id = lid + '-' + k; li.setAttribute( 'role', 'option' ); li.setAttribute( 'aria-selected', 'false' );
			if ( cls ) { li.className = cls; }
			li.setAttribute( 'data-href', href );
			li.innerHTML = html;
			li.addEventListener( 'mousedown', function ( e ) { e.preventDefault(); } ); /* keep focus in the box */
			li.addEventListener( 'click', function () { go( k ); } );
			li.addEventListener( 'mousemove', function () { if ( active !== k ) { setActive( k ); } } );
			list.appendChild( li ); items.push( li );
		}
		function plural( n, one, many ) { return n + ' ' + ( n === 1 ? one : many ); }
		/* groups first, then town / county pages ("Area"), then listings (a sub-unit match says "Has a <subunit> called …") */
		function render( q, venues, clubs, areas, lakeById, it ) {
			list.innerHTML = ''; items = []; active = -1; unattr( 'aria-activedescendant' );
			var idx = P.idx, nq = F.norm( q );
			/* "links golf leeds" => one row that runs the search as place + filters */
			if ( it ) { addRow( 'is-pc is-intent', '', '<span class="nm">' + esc( it.label ) + '</span><span class="mt">Search with these filters<span class="ty pc">Search</span></span>' ); }
			/* search synonyms (config search.synonyms => a type page), first */
			( idx.sy || [] ).forEach( function ( s ) {
				if ( s[ 0 ].indexOf( nq ) >= 0 ) { addRow( 'is-area is-type', s[ 2 ], '<span class="nm">' + esc( s[ 1 ] ) + '</span><span class="mt">' + esc( ucf( NM ) + ' · ' + plural( s[ 3 ], N1, NM ) ) + '<span class="ty area">Type</span></span>' ); }
			} );
			( clubs || [] ).forEach( function ( r ) {
				var e = r.club;
				addRow( 'is-club', e[ 3 ], '<span class="nm">' + mark( e[ 1 ], q ) + '</span><span class="mt">' + esc( ucf( GRP[ 0 ] ) + ' page · ' + plural( e[ 2 ], N1, NM ) + ( e[ 9 ] ? ' · ' + e[ 9 ] : '' ) ) + '<span class="ty club">' + esc( ucf( GRP[ 0 ] ) ) + '</span></span>' );
			} );
			( areas || [] ).forEach( function ( r ) {
				/* every nation. "Town page · 3 courses · Gwynedd, Wales"; a place without a page searches within 25 miles */
				var a = r.area, where = [], nm = a[ 8 ] ? a[ 8 ] + ' (' + a[ 0 ] + ')' : a[ 0 ], href = a[ 2 ], kind;
				if ( a[ 4 ] !== 2 && a[ 1 ] ) { where.push( a[ 1 ] ); }
				if ( a[ 4 ] !== 2 && a[ 5 ] && a[ 5 ] !== 'England' ) { where.push( a[ 5 ] ); }
				if ( a[ 4 ] === 3 ) {
					var su = idx.su || '/';
					href = su + ( su.indexOf( '?' ) >= 0 ? '&' : '?' ) + 'geodir_search=1&stype=gd_place&s=&snear=' + encodeURIComponent( ( a[ 8 ] || a[ 0 ] ) + ( a[ 1 ] ? ', ' + a[ 1 ] : '' ) ) + '&sgeo_lat=' + a[ 6 ] + '&sgeo_lon=' + a[ 7 ] + '&dist=' + ( a[ 3 ] || 25 );
					kind = 'Search within ' + ( a[ 3 ] || 25 ) + ( 1 == ( a[ 3 ] || 25 ) ? ' mile' : ' miles' );
				} else {
					kind = ( a[ 4 ] === 2 ? 'Country page' : ( a[ 4 ] === 1 ? 'Town page' : ( a[ 5 ] === 'Scotland' ? 'Council area page' : 'County page' ) ) ) + ' · ' + plural( a[ 3 ], N1, NM ) + ( a[ 4 ] === 1 && a[ 10 ] ? ' in town, plus ' + a[ 10 ] + ' more within ' + plural( idx.nbm || 10, 'mile', 'miles' ) : '' ); /* 0.3.38 (Carp 1.6.26) */
				}
				addRow( 'is-area', href, '<span class="nm">' + mark( nm, q ) + '</span><span class="mt">' + esc( kind + ( where.length ? ' · ' + where.join( ', ' ) : '' ) ) + '<span class="ty area">Area</span></span>' );
				/* 0.3.38: a town page with neighbours also gets a "within 10 miles, nearest first" distance search row */
				if ( a[ 4 ] === 1 && a[ 10 ] && a[ 6 ] != null ) {
					var su2 = idx.su || '/', nbm = idx.nbm || 10, tn = a[ 8 ] || a[ 0 ];
					addRow( 'is-pc is-near', su2 + ( su2.indexOf( '?' ) >= 0 ? '&' : '?' ) + 'geodir_search=1&stype=gd_place&s=&snear=' + encodeURIComponent( tn + ( a[ 1 ] ? ', ' + a[ 1 ] : '' ) ) + '&sgeo_lat=' + a[ 6 ] + '&sgeo_lon=' + a[ 7 ] + '&dist=' + nbm + '&sort_by=distance_asc', '<span class="nm">' + esc( ucf( NM ) + ' within ' + plural( nbm, 'mile', 'miles' ) + ' of ' + tn ) + '</span><span class="mt">' + esc( 'Nearest first, with the distance on each ' + N1 ) + '<span class="ty pc">Nearby</span></span>' );
				}
			} );
			venues.forEach( function ( row ) {
				var meta = [], lk = lakeById[ row[ 0 ] ];
				if ( row[ 2 ] ) { meta.push( row[ 2 ] ); }
				if ( row[ 3 ] >= 0 && idx.c[ row[ 3 ] ] !== row[ 2 ] ) { meta.push( idx.c[ row[ 3 ] ] ); }
				/* 0.3.38: the nation for Wales / Scotland / NI venues ("Harlech, Gwynedd, Wales"); England left out like the area rows */
				if ( ! P.cnat ) { P.cnat = {}; ( idx.a || [] ).forEach( function ( a ) { if ( a[ 1 ] === -1 && a[ 4 ] != null && idx.a[ a[ 4 ] ] ) { P.cnat[ a[ 0 ] ] = idx.a[ a[ 4 ] ][ 0 ]; } } ); }
				if ( row[ 3 ] >= 0 && P.cnat[ idx.c[ row[ 3 ] ] ] ) { meta.push( P.cnat[ idx.c[ row[ 3 ] ] ] ); }
				var type = row[ 5 ] >= 0 ? idx.t[ row[ 5 ] ] : '';
				var note = lk ? '<span class="lk">' + esc( ( lk.length > 1 ? 'Has ' + SUB[ 1 ] + ' called ' + lk.slice( 0, 2 ).join( ' and ' ) : 'Has a ' + SUB[ 0 ] + ' called ' + lk[ 0 ] ) ) + '</span>' : '';
				addRow( lk ? 'is-lake' : '', row[ 6 ] ? idx.b + encodeURIComponent( row[ 6 ] ) + '/' : '/?p=' + row[ 0 ], '<span class="nm">' + mark( row[ 1 ], q ) + '</span>' + note + '<span class="mt">' + esc( meta.join( ', ' ) ) + ( type ? '<span class="ty">' + esc( type ) + '</span>' : '' ) + ( row[ 7 ] ? '<span class="ty shut">Closed</span>' : '' ) + '</span>' );
			} );
			var bits = it ? [ 'a search with filters' ] : [], nc = ( clubs || [] ).length, na = ( areas || [] ).length;
			if ( nc ) { bits.push( plural( nc, 'club', 'clubs' ) ); }
			if ( na ) { bits.push( plural( na, 'area page', 'area pages' ) ); }
			if ( venues.length ) { bits.push( plural( venues.length, N1 + ' suggestion', N1 + ' suggestions' ) ); }
			status.textContent = bits.length ? bits.join( ', ' ) + ' available.' : ( q.length >= MIN ? 'No suggestions.' : '' );
			if ( items.length ) { open(); } else { close(); }
		}
		/* 1.5.48: a postcode gets one row that runs the distance search (the server places it; nothing is sent elsewhere) */
		function renderPostcode( q ) {
			list.innerHTML = ''; items = []; active = -1; unattr( 'aria-activedescendant' );
			addRow( 'is-pc', '', '<span class="nm">' + esc( ucf( NM ) ) + ' near ' + esc( q.toUpperCase() ) + '</span><span class="mt">Nearest first, with the distance on each ' + esc( N1 ) + '<span class="ty pc">Postcode</span></span>' );
			status.textContent = 'Search near this postcode available.';
			open();
		}
		function go( k ) {
			var li = items[ k ]; if ( ! li ) { return; }
			close();
			if ( li.classList.contains( 'is-pc' ) ) { if ( form.requestSubmit ) { form.requestSubmit(); } else { form.submit(); } return; }
			/* 1.5.32 stats: the typed words ride along in the #fragment (never sent to the server, not stored); the daily counter
			   on the venue page reads them, adds 1 to that search term's daily total, and removes the fragment. */
			var q = input.value.trim().slice( 0, 80 );
			if ( li.classList.contains( 'is-club' ) || li.classList.contains( 'is-area' ) ) { window.location.href = li.getAttribute( 'data-href' ); return; } /* club hub / area page: no venue stats fragment */
			window.location.href = li.getAttribute( 'data-href' ) + ( q ? '#ds-q=' + encodeURIComponent( q ) : '' );
		}
		function update() {
			var q = input.value.trim();
			if ( q === lastQ ) { return; }
			lastQ = q;
			if ( q.length < MIN ) { items = []; list.innerHTML = ''; status.textContent = ''; close(); return; }
			if ( POSTCODE.test( q ) && /\d/.test( q ) ) { ++seq; renderPostcode( q ); return; } /* postcodes: distance search */
			var my = ++seq;
			load().then( function ( p ) {
				if ( ! p || my !== seq ) { return; }
				var res = F.search( p, q, 8, q.length < 4 ? 0.8 : 0.5 ), top = res.length ? res[ 0 ].score : 0;
				var clubs = F.clubSearch ? F.clubSearch( p.idx.k, q, true ) : [];
				var areas = F.areaSearch ? F.areaSearch( p, q, true, 3 ) : [], aseen = {};
				areas = areas.filter( function ( r ) { var a = r.area, k = ( a[ 8 ] || a[ 0 ] ) + '|' + a[ 2 ] + '|' + a[ 6 ]; if ( aseen[ k ] ) { return false; } aseen[ k ] = 1; return true; } ).slice( 0, 2 ); /* an alias and its place once */

				var lakes = F.lakeSearch ? F.lakeSearch( p, q, true ) : {};
				res = res.filter( function ( r ) { return r.score >= top - 0.15; } ); /* drop weak tail matches */
				var lakeById = {}, seen = {}, venues = [];
				var qw = F.norm( q ).split( ' ' ).filter( Boolean ), it = intent( p, q ), isPlace = !! ( p.areaNames && p.areaNames[ F.norm( q ) ] );
				/* 0.1.2: a closed course (row[7]) is suggested only when its name is typed, never for a town ("Harlech", "Leeds") */
				function named( row ) { var n = ' ' + F.norm( row[ 1 ] ) + ' '; return ! isPlace && qw.every( function ( w, i ) { return n.indexOf( ' ' + w + ( i === qw.length - 1 ? '' : ' ' ) ) >= 0; } ); }
				function add( row ) { if ( ! seen[ row[ 0 ] ] && ( ! row[ 7 ] || named( row ) ) ) { seen[ row[ 0 ] ] = 1; venues.push( row ); } }
				res.forEach( function ( r ) { if ( r.score >= 0.7 ) { add( r.row ); } } ); /* good venue-name matches first, then lake names */
				Object.keys( lakes ).forEach( function ( ri ) { var row = p.idx.r[ ri ]; lakeById[ row[ 0 ] ] = lakes[ ri ]; add( row ); } );
				res.forEach( function ( r ) { add( r.row ); } );
				if ( it && it.kw && clubs.length ) { it = null; } /* "telford aa": a club, not a place + keyword */
				if ( it && ! it.amb ) { areas = []; } /* the row already names the place (1.5.55: not when it could be either Bangor) */
				render( q, venues.slice( 0, Math.max( 0, 8 - clubs.length - areas.length - ( it ? 1 : 0 ) ) ), clubs, areas, lakeById, it );
			} );
		}
		input.addEventListener( 'focus', function () { load(); } );
		/* 1.5.48: holding Backspace / Delete deletes continuously. The list is not rebuilt between key repeats (only once
		   the key is let go), and deleting on a phone keyboard waits a little longer before refreshing it. */
		function release() { if ( ! held ) { return; } held = false; clearTimeout( heldT ); clearTimeout( timer ); timer = setTimeout( update, 60 ); }
		input.addEventListener( 'input', function ( e ) {
			clearTimeout( timer );
			if ( held ) { return; }
			timer = setTimeout( update, e && e.inputType && e.inputType.indexOf( 'delete' ) === 0 ? 250 : 60 );
		} );
		input.addEventListener( 'keyup', function ( e ) { if ( held && ( e.key === 'Backspace' || e.key === 'Delete' || e.key === 'Del' ) ) { release(); } } );
		input.addEventListener( 'keydown', function ( e ) {
			var k = e.key;
			if ( k === 'Backspace' || k === 'Delete' || k === 'Del' ) {
				held = true; clearTimeout( heldT ); heldT = setTimeout( release, 3000 ); /* in case the key-up is never seen */
				return;
			}
			if ( held ) { release(); }
			if ( k === 'ArrowDown' || k === 'Down' ) {
				if ( list.hidden ) { lastQ = ''; update(); open(); if ( items.length ) { setActive( 0 ); } } else { setActive( active + 1 >= items.length ? 0 : active + 1 ); }
				e.preventDefault();
			} else if ( k === 'ArrowUp' || k === 'Up' ) {
				if ( ! list.hidden ) { setActive( active <= 0 ? items.length - 1 : active - 1 ); e.preventDefault(); }
			} else if ( k === 'Enter' ) {
				if ( ! list.hidden && active >= 0 ) { e.preventDefault(); go( active ); } else { close(); }
			} else if ( k === 'Escape' || k === 'Esc' ) {
				if ( ! list.hidden ) { e.preventDefault(); e.stopPropagation(); close(); } else if ( input.value ) { input.value = ''; lastQ = ''; }
			} else if ( k === 'Tab' ) { close(); }
		} );
		input.addEventListener( 'blur', function () { if ( held ) { held = false; clearTimeout( heldT ); } setTimeout( close, 120 ); } );
		document.addEventListener( 'click', function ( e ) { if ( ! form.contains( e.target ) ) { close(); } } );
	} );
} )();
