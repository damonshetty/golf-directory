/* 0.3.44 /played/: list + badges from localStorage "dirs-played" (this browser only). */
( function () {
	var D = document, K = 'dirs-played';
	function get() { try { var v = JSON.parse( localStorage.getItem( K ) || '[]' ); return Array.isArray( v ) ? v : []; } catch ( e ) { return []; } }
	function esc( s ) { return String( s == null ? '' : s ).replace( /[&<>"']/g, function ( c ) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ c ]; } ); }
	function uniq( a, f ) { var o = {}; a.forEach( function ( x ) { if ( x[ f ] ) { o[ x[ f ] ] = 1; } } ); return Object.keys( o ).length; }
	function draw() {
		var L = get(), n = L.length;
		var have = { n: n, links: L.filter( function ( x ) { return x.k === 'links'; } ).length, short: L.filter( function ( x ) { return x.k === 'short'; } ).length, county: uniq( L, 'c' ), nation: uniq( L, 'na' ) };
		var got = 0;
		D.querySelectorAll( '[data-b]' ).forEach( function ( b ) {
			var t = +b.getAttribute( 'data-n' ), h = have[ b.getAttribute( 'data-t' ) ] || 0, on = h >= t;
			if ( on ) { got++; }
			b.classList.toggle( 'on', on );
			b.querySelector( '.pl-st' ).textContent = on ? 'Earned' : Math.min( h, t ) + ' of ' + t;
		} );
		var s = D.querySelector( '[data-pl-sum]' );
		if ( s ) { s.textContent = n ? 'You have played ' + n + ( n === 1 ? ' venue' : ' venues' ) + ' in ' + have.county + ( have.county === 1 ? ' county' : ' counties' ) + ', and earned ' + got + ' of ' + D.querySelectorAll( '[data-b]' ).length + ' badges.' : 'Nothing ticked yet. Open any venue page and press “Played it”.'; }
		var ol = D.querySelector( '[data-pl-list]' );
		if ( ol ) {
			ol.innerHTML = L.slice().reverse().map( function ( x ) {
				return '<li><a href="' + esc( x.u ) + '">' + esc( x.n ) + '</a> <small>' + esc( [ x.c, x.na ].filter( Boolean ).join( ', ' ) ) + ( x.d ? ' · ticked ' + esc( x.d ) : '' ) + '</small> <button type="button" class="pl-x" data-rm="' + esc( x.i ) + '">Remove<span class="ds-sr"> ' + esc( x.n ) + '</span></button></li>';
			} ).join( '' );
		}
	}
	D.addEventListener( 'click', function ( e ) {
		var b = e.target.closest( '[data-rm],[data-pl-clear],[data-pl-export]' );
		if ( ! b ) { return; }
		if ( b.hasAttribute( 'data-rm' ) ) { var id = +b.getAttribute( 'data-rm' ); localStorage.setItem( K, JSON.stringify( get().filter( function ( x ) { return +x.i !== id; } ) ) ); }
		if ( b.hasAttribute( 'data-pl-clear' ) && confirm( 'Clear your whole played list on this device?' ) ) { localStorage.removeItem( K ); }
		if ( b.hasAttribute( 'data-pl-export' ) && navigator.clipboard ) { navigator.clipboard.writeText( get().map( function ( x ) { return x.n + ' (' + location.origin + x.u + ')'; } ).join( '\n' ) ); b.textContent = 'Copied'; }
		draw();
	} );
	draw();
} )();
