/* Directory starter: typo-tolerant listing matcher (no library). Same rules as dirs_fuzzy_suggest() in inc/search.php.
   Words are lower-cased, accents and apostrophes removed, "&" = "and", "St" = "Saint", word order ignored. */
( function ( root ) {
	var STOP = { and: 1, the: 1, of: 1 };
	function norm( s ) {
		s = String( s || '' );
		if ( s.normalize ) { s = s.normalize( 'NFD' ).replace( /[\u0300-\u036f]/g, '' ); }
		return s.toLowerCase().replace( /['\u2019\u2018`\u00b4]/g, '' ).replace( /&/g, ' and ' ).replace( /[^a-z0-9]+/g, ' ' ).trim();
	}
	function tokens( s, keepStop ) {
		var out = [], w = norm( s ).split( ' ' );
		for ( var i = 0; i < w.length; i++ ) {
			var t = w[ i ];
			if ( ! t ) { continue; }
			if ( t === 'st' ) { t = 'saint'; }
			if ( ! keepStop && STOP[ t ] ) { continue; }
			out.push( t );
		}
		return out;
	}
	function osa( a, b, max ) {
		var la = a.length, lb = b.length, i, j;
		if ( Math.abs( la - lb ) > max ) { return max + 1; }
		var pp = [], p = [], c;
		for ( j = 0; j <= lb; j++ ) { p[ j ] = j; }
		for ( i = 1; i <= la; i++ ) {
			c = [ i ]; var min = i;
			for ( j = 1; j <= lb; j++ ) {
				var cost = a.charCodeAt( i - 1 ) === b.charCodeAt( j - 1 ) ? 0 : 1;
				var v = Math.min( p[ j ] + 1, c[ j - 1 ] + 1, p[ j - 1 ] + cost );
				if ( i > 1 && j > 1 && a[ i - 1 ] === b[ j - 2 ] && a[ i - 2 ] === b[ j - 1 ] ) { v = Math.min( v, pp[ j - 2 ] + 1 ); }
				c[ j ] = v; if ( v < min ) { min = v; }
			}
			if ( min > max ) { return max + 1; }
			pp = p; p = c;
		}
		return p[ lb ];
	}
	function maxEd( n ) { return n <= 3 ? 0 : ( n <= 5 ? 1 : ( n <= 8 ? 2 : 3 ) ); }
	var DIGIT = /\d/;
	function subseq( q, t ) {
		if ( q.length >= t.length ) { return false; }
		for ( var i = 0, j = 0; j < t.length && i < q.length; j++ ) { if ( q[ i ] === t[ j ] ) { i++; } }
		return i === q.length;
	}
	function sameLetters( q, t ) { return q.length === t.length && q.split( '' ).sort().join( '' ) === t.split( '' ).sort().join( '' ); }
	function sim( q, t ) {
		if ( q === t ) { return 1; }
		var lq = q.length, lt = t.length;
		if ( lq >= 2 && lt > lq && t.lastIndexOf( q, 0 ) === 0 ) { return 0.9 - Math.min( 0.1, ( lt - lq ) * 0.01 ); }
		if ( lq < 4 || DIGIT.test( q + t ) ) { return 0; }
		var m = maxEd( lq ), best = 0, d;
		if ( Math.abs( lt - lq ) <= m ) { d = osa( q, t, m ); if ( d <= m ) { best = 0.85 - 0.12 * d; } }
		if ( lt > lq ) {
			for ( var L = lq - 1; L <= lq + 1; L++ ) {
				if ( L < 3 || L >= lt ) { continue; }
				d = osa( q, t.slice( 0, L ), m );
				if ( d <= m ) { best = Math.max( best, 0.8 - 0.12 * d ); }
			}
		}
		if ( best > 0 ) {
			if ( q[ 0 ] !== t[ 0 ] ) { best -= 0.05; }
			/* ties: a dropped letter ("orchrd" -> orchard) or swapped letters ("lakse" -> lakes) beat a changed letter */
			if ( subseq( q, t ) || subseq( t, q ) || sameLetters( q, t ) ) { best += 0.02; }
		}
		return best;
	}
	/* idx = { c: [counties], t: [types], r: [[id, name, town, county#, outward, type#, slug]] } */
	function prepare( idx ) {
		var vocab = Object.create( null ), keys = [], nlen = [];
		function add( tok, ri, w, pos ) { if ( ! vocab[ tok ] ) { vocab[ tok ] = []; keys.push( tok ); } vocab[ tok ].push( [ ri, w, pos ] ); }
		idx.r.forEach( function ( row, ri ) {
			var nt = tokens( row[ 1 ] ), i;
			for ( i = 0; i < nt.length; i++ ) { add( nt[ i ], ri, 1, i ); if ( i + 1 < nt.length ) { add( nt[ i ] + nt[ i + 1 ], ri, 1, i ); } }
			tokens( row[ 2 ] ).forEach( function ( w ) { add( w, ri, 0.85, -1 ); } );
			if ( row[ 3 ] >= 0 ) { tokens( idx.c[ row[ 3 ] ] ).forEach( function ( w ) { add( w, ri, 0.7, -1 ); } ); }
			if ( row[ 4 ] ) { add( row[ 4 ].toLowerCase(), ri, 0.9, -1 ); }
			if ( row[ 5 ] >= 0 ) { tokens( idx.t[ row[ 5 ] ] ).forEach( function ( w ) { add( w, ri, 0.5, -1 ); } ); }
			nlen[ ri ] = Math.max( 1, nt.length );
		} );
		return { idx: idx, vocab: vocab, keys: keys, nlen: nlen, cache: Object.create( null ) };
	}
	function hitsFor( P, w ) {
		if ( P.cache[ w ] ) { return P.cache[ w ]; }
		var hits = Object.create( null );
		for ( var k = 0; k < P.keys.length; k++ ) {
			var tok = P.keys[ k ], s = sim( w, tok );
			if ( s <= 0 ) { continue; }
			var posts = P.vocab[ tok ];
			for ( var j = 0; j < posts.length; j++ ) {
				var p = posts[ j ], sc = s * p[ 1 ], h = hits[ p[ 0 ] ];
				if ( ! h || sc > h[ 0 ] ) { hits[ p[ 0 ] ] = [ sc, p[ 2 ] ]; }
			}
		}
		var n = 0; for ( var x in P.cache ) { n++; } if ( n > 200 ) { P.cache = Object.create( null ); }
		return ( P.cache[ w ] = hits );
	}
	/* Returns [{ row, score }], best first. */
	function search( P, q, limit, min ) {
		limit = limit || 8; min = min == null ? 0.5 : min;
		var qt = tokens( q ); if ( ! qt.length ) { qt = tokens( q, true ); }
		qt = qt.slice( 0, 6 );
		if ( ! qt.length ) { return []; }
		var variants = [ qt ], i;
		for ( i = 0; i + 1 < qt.length; i++ ) { var v = qt.slice(); v.splice( i, 2, qt[ i ] + qt[ i + 1 ] ); variants.push( v ); }
		var score = Object.create( null );
		variants.forEach( function ( vt ) {
			var nq = vt.length, per = Object.create( null );
			vt.forEach( function ( w, k ) {
				var hits = hitsFor( P, w );
				for ( var ri in hits ) {
					var h = hits[ ri ], p = per[ ri ] || ( per[ ri ] = [ 0, 0, {}, 0, false ] );
					p[ 0 ] += h[ 0 ]; p[ 1 ]++;
					if ( h[ 1 ] >= 0 ) { if ( ! p[ 2 ][ h[ 1 ] ] ) { p[ 2 ][ h[ 1 ] ] = 1; p[ 3 ]++; } if ( k === 0 && h[ 1 ] === 0 ) { p[ 4 ] = true; } }
				}
			} );
			for ( var ri in per ) {
				var p = per[ ri ], miss = nq - p[ 1 ];
				if ( miss > ( nq >= 3 ? 1 : 0 ) ) { continue; }
				var s = p[ 0 ] / nq * ( miss ? 0.85 : 1 ) + 0.05 * Math.min( 1, p[ 3 ] / P.nlen[ ri ] ) + ( p[ 4 ] ? 0.02 : 0 );
				if ( ! ( ri in score ) || s > score[ ri ] ) { score[ ri ] = s; }
			}
		} );
		var R = P.idx.r, ids = [];
		for ( var r in score ) { if ( score[ r ] >= min ) { ids.push( +r ); } }
		ids.sort( function ( a, b ) {
			var d = score[ b ] - score[ a ];
			if ( Math.abs( d ) > 1e-9 ) { return d; }
			var la = R[ a ][ 1 ].length, lb = R[ b ][ 1 ].length;
			return la !== lb ? la - lb : ( R[ a ][ 1 ] < R[ b ][ 1 ] ? -1 : ( R[ a ][ 1 ] > R[ b ][ 1 ] ? 1 : 0 ) );
		} );
		return ids.slice( 0, limit ).map( function ( ri ) { return { row: R[ ri ], score: Math.round( score[ ri ] * 1000 ) / 1000 }; } );
	}
	/* 1.5.47 club hubs. K = idx.k = { tw: type words, ta: type initials, gw: general words, l: [[slug, name, waters, path, core, alt, types, initials, abbrevs, counties]] }.
	   Same rules as dirs_club_search_match() in inc/club-search.php. Returns [{ club, score }] (max 2). */
	function inArr( a, v ) { return a.indexOf( v ) !== -1; }
	function cwsim( t, w, prefix ) {
		if ( t === w ) { return 1; }
		var lt = t.length, lw = w.length;
		if ( prefix && lt >= 3 && lw > lt && w.lastIndexOf( t, 0 ) === 0 ) { return 0.9; }
		if ( lt >= 5 && ! DIGIT.test( t + w ) ) {
			var max = lt >= 8 ? 2 : 1;
			if ( Math.abs( lt - lw ) <= max ) { var d = osa( t, w, max ); if ( d <= max ) { return d === 1 ? 0.85 : 0.75; } }
		}
		return 0;
	}
	function clubSearch( K, q, suggest ) {
		if ( ! K || ! K.l ) { return []; }
		/* words as typed (no St -> Saint), without and/the/of: same as dirs_club_stoks() */
		var qt = norm( q ).split( ' ' ).filter( function ( w ) { return w && ! STOP[ w ]; } ).slice( 0, 8 );
		if ( ! qt.length ) { return []; }
		/* as you type, a half-typed last word ("telford a", "colne w", "telford ang") is ignored until it is complete */
		if ( suggest && qt.length > 1 ) {
			var last = qt[ qt.length - 1 ];
			if ( ! inArr( K.tw, last ) && ! inArr( K.ta, last ) && ( last.length < 3 || K.tw.some( function ( w ) { return w.lastIndexOf( last, 0 ) === 0; } ) ) ) { qt.pop(); }
		}
		var joined = qt.join( '' ), core = [], typ = [], out = [];
		qt.forEach( function ( t ) { if ( inArr( K.tw, t ) || inArr( K.ta, t ) ) { typ.push( t ); } else { core.push( t ); } } );
		K.l.forEach( function ( e ) {
			var score = 0, typo = false;
			if ( joined.length >= 3 && inArr( e[ 8 ], joined ) ) { score = 1.2; } else if ( core.length ) {
				var best = null, bty = false;
				[ e[ 4 ], e[ 5 ] ].forEach( function ( set ) {
					if ( ! set || ! set.length ) { return; }
					var used = {}, nu = 0, uw = [], sum = 0, ok = true, ty = false, nc = core.length;
					for ( var i = 0; i < nc; i++ ) {
						var m = 0, mj = -1;
						for ( var j = 0; j < set.length; j++ ) {
							if ( used[ j ] ) { continue; }
							var s = cwsim( core[ i ], set[ j ], suggest && i === nc - 1 && ! typ.length );
							if ( s > m ) { m = s; mj = j; }
						}
						if ( m <= 0 ) { ok = false; break; }
						used[ mj ] = 1; nu++; uw.push( set[ mj ] ); sum += m; ty = ty || m < 0.9;
					}
					if ( ! ok ) { return; }
					var cov = nu / set.length;
					if ( cov < 1 && uw.every( function ( w ) { return inArr( K.gw, w ); } ) ) { return; }
					var sc = ( sum / nc ) * ( 0.75 + 0.25 * cov );
					if ( best === null || sc > best ) { best = sc; bty = ty; }
				} );
				if ( best === null ) { return; }
				typ.forEach( function ( t ) { best += ( inArr( e[ 6 ], t ) || inArr( e[ 7 ], t ) ) ? 0.05 : -0.08; } );
				score = best; typo = bty;
			}
			if ( score >= 0.6 ) { out.push( { club: e, score: Math.round( score * 1000 ) / 1000, typo: typo } ); }
		} );
		/* a spelling-slip match ("harrington" -> Warrington) only shows when no club matched the words as typed */
		if ( out.some( function ( x ) { return ! x.typo; } ) ) { out = out.filter( function ( x ) { return ! x.typo; } ); }
		out.sort( function ( a, b ) { var d = b.score - a.score; if ( Math.abs( d ) > 1e-9 ) { return d; } return ( b.club[ 2 ] - a.club[ 2 ] ) || ( a.club[ 1 ] < b.club[ 1 ] ? -1 : ( a.club[ 1 ] > b.club[ 1 ] ? 1 : 0 ) ); } );
		if ( ! out.length ) { return []; }
		var top = out[ 0 ].score;
		return out.filter( function ( x ) { return x.score >= top - 0.1; } ).slice( 0, 2 );
	}
	/* 1.5.48 lake names. Same rules as dirs_sp_lake_match() in inc/search-plus.php.
	   idx.l = [[row index, lake name, the part of a combined name it stands for (0 = the whole name)]], idx.lg = ignored lake words. Returns { rowIndex: [lake names] } ({} when more than 6 venues). */
	function lwm( t, w, prefix ) {
		if ( t === w ) { return true; }
		var lt = t.length, lw = w.length;
		if ( prefix && lt >= 3 && lw > lt && w.lastIndexOf( t, 0 ) === 0 ) { return true; }
		return lt >= 6 && t[ 0 ] === w[ 0 ] && Math.abs( lt - lw ) <= 1 && osa( t, w, 1 ) <= 1;
	}
	function lakeSearch( P, q, suggest ) {
		var idx = P.idx, out = {}, n = 0;
		if ( ! idx.l || ! idx.l.length ) { return out; }
		if ( ! P.lg ) {
			P.lg = {}; ( idx.lg || [] ).forEach( function ( w ) { P.lg[ w ] = 1; } );
			/* distinctive words of each lake name (same as dirs_sp_lake_rows(): not ignored, 3+ letters, no digits, sorted, once each) */
			P.lc = idx.l.map( function ( e ) {
				var seen = {}, c = [];
				tokens( e[ 2 ] ? e[ 2 ] : e[ 1 ] ).forEach( function ( w ) { if ( ! P.lg[ w ] && w.length >= 3 && ! DIGIT.test( w ) && ! seen[ w ] ) { seen[ w ] = 1; c.push( w ); } } );
				return c.sort();
			} );
		}
		var qt0 = tokens( q ), qc = qt0.filter( function ( t ) { return ! P.lg[ t ]; } ), nq = qc.length;
		suggest = suggest && nq > 0 && qt0[ qt0.length - 1 ] === qc[ nq - 1 ]; /* a prefix only for the word still being typed */
		if ( ! nq || nq > 4 || ! qc.some( function ( t ) { return t.length >= ( suggest ? 3 : 4 ); } ) ) { return out; }
		idx.l.forEach( function ( e, k ) {
			var lc = P.lc[ k ], i, j, ok = true, vt = null;
			for ( j = 0; j < lc.length && ok; j++ ) {
				var hit = false;
				for ( i = 0; i < nq; i++ ) { if ( lwm( qc[ i ], lc[ j ], suggest && i === nq - 1 ) ) { hit = true; break; } }
				ok = hit;
			}
			for ( i = 0; i < nq && ok; i++ ) {
				var t = qc[ i ], p = suggest && i === nq - 1, h = false;
				for ( j = 0; j < lc.length; j++ ) { if ( lwm( t, lc[ j ], p ) ) { h = true; break; } }
				if ( ! h ) {
					if ( ! vt ) { var row = idx.r[ e[ 0 ] ]; vt = tokens( row[ 1 ] ).concat( tokens( row[ 2 ] ) ); }
					for ( j = 0; j < vt.length; j++ ) { if ( t === vt[ j ] || ( p && t.length >= 2 && vt[ j ].lastIndexOf( t, 0 ) === 0 ) ) { h = true; break; } }
				}
				ok = h;
			}
			if ( ok ) { if ( ! out[ e[ 0 ] ] ) { out[ e[ 0 ] ] = []; n++; } out[ e[ 0 ] ].push( e[ 1 ] ); }
		} );
		if ( n > 6 ) { return {}; }
		var qt = tokens( q );
		Object.keys( out ).forEach( function ( ri ) { /* "brasenose two": keep the names that contain every typed word */
			var full = out[ ri ].filter( function ( nm ) { var nt = tokens( nm ); return qt.every( function ( t ) { return nt.indexOf( t ) >= 0; } ); } );
			if ( full.length ) { out[ ri ] = full; }
		} );
		return out;
	}
	/* 1.5.48 town and county pages. Same rules as dirs_sp_area_match(). 1.5.55: all four nations (dirs_sp_js_index()):
	   countries [name, -2, slug|0, venues]; counties [name, -1, slug|0, venues, country row (none = England)]; towns [name,
	   county row, slug|0, venues]; places without a page [name, -3, parent, radius, lat, lon, country row]; aliases [alias, -4,
	   target row]. idx.ab = '/golf/', idx.su = the search page.
	   Returns [{ area: [name, county, path, venues, kind 0 county / 1 town / 2 country / 3 place, country, lat, lon, canonical], score }]. */
	function areaRank( a ) { return [ 1, 2, 0, 3 ][ a[ 4 ] ]; }
	function areaList( P ) {
		var idx = P.idx;
		if ( ! P.areas && idx.a ) {
			var A = idx.a, ab = idx.ab || '/golf/', pb = idx.pb || ab, eng = -1; /* 0.3.73: countries, counties and towns on /golf/ */
			var sl = function ( a ) { return a[ 2 ] === 0 ? norm( a[ 0 ] ).replace( / /g, '-' ) : a[ 2 ]; }; /* slug 0 = name in lower case with hyphens */
			A.forEach( function ( a, k ) { if ( a[ 1 ] === -2 && a[ 0 ] === 'England' ) { eng = k; } } );
			var cty = function ( a ) { return a.length > 4 ? a[ 4 ] : eng; }; /* a county's country row */
			var ex = function ( a ) {
				if ( a[ 1 ] === -2 ) { return [ a[ 0 ], '', ab + sl( a ) + '/', a[ 3 ], 2, a[ 0 ] ]; }
				if ( a[ 1 ] === -1 ) { var c = A[ cty( a ) ] || [ 'England' ]; return [ a[ 0 ], '', pb + sl( c ) + '/' + sl( a ) + '/', a[ 3 ], 0, c[ 0 ] ]; }
				if ( a[ 1 ] === -3 ) { return [ a[ 0 ], a[ 2 ], '', a[ 3 ], 3, ( A[ a[ 6 ] ] || [ '' ] )[ 0 ], a[ 4 ], a[ 5 ] ]; }
				if ( a[ 1 ] === -4 ) { var o = ex( A[ a[ 2 ] ] ), t = o.slice( 0, 8 ); while ( t.length < 8 ) { t.push( null ); } t[ 8 ] = t[ 0 ]; t[ 0 ] = a[ 0 ]; if ( o[ 10 ] ) { t[ 9 ] = null; t[ 10 ] = o[ 10 ]; } return t; }
				var k = A[ a[ 1 ] ], kc = A[ cty( k ) ] || [ 'England' ];
				return a.length > 4 ? [ a[ 0 ], k[ 0 ], pb + sl( kc ) + '/' + sl( k ) + '/' + sl( a ) + '/', a[ 3 ], 1, kc[ 0 ], a[ 5 ], a[ 6 ], null, null, a[ 4 ] ] : [ a[ 0 ], k[ 0 ], pb + sl( kc ) + '/' + sl( k ) + '/' + sl( a ) + '/', a[ 3 ], 1, kc[ 0 ] ]; /* 0.3.38: + lat, lon, near count */
			};
			P.areas = A.map( ex );
			P.an = P.areas.map( function ( a ) { return tokens( a[ 0 ], true ).join( ' ' ); } );
		}
		return P.areas || [];
	}
	function areaSearch( P, q, suggest, max ) {
		var idx = P.idx, n = tokens( q, true ).join( ' ' ), ln = n.length, out = [];
		if ( ln < 3 || ! idx.a || ! idx.a.length ) { return out; }
		areaList( P );
		P.areas.forEach( function ( a, k ) {
			var an = P.an[ k ], s = 0, mx = ln >= 7 ? 2 : 1;
			if ( an === n ) { s = 1; } else if ( suggest && ln >= 4 && an.length > ln && an.lastIndexOf( n, 0 ) === 0 ) { s = 0.9; } else if ( ln >= 5 && ( an[ 0 ] === n[ 0 ] || ( an[ 1 ] && n[ 1 ] && an[ 1 ] === n[ 1 ] ) ) && osa( n, an, mx ) <= mx ) { s = 0.8; }
			if ( s ) { out.push( { area: a, score: s } ); }
		} );
		if ( out.some( function ( x ) { return x.score === 1; } ) ) { out = out.filter( function ( x ) { return x.score === 1; } ); }
		out.sort( function ( x, y ) { return ( y.score - x.score ) || ( areaRank( x.area ) - areaRank( y.area ) ) || ( y.area[ 3 ] - x.area[ 3 ] ); } );
		return out.slice( 0, max || 3 );
	}
	var api = { norm: norm, tokens: tokens, osa: osa, sim: sim, prepare: prepare, search: search, clubSearch: clubSearch, lakeSearch: lakeSearch, areaSearch: areaSearch, areaRank: areaRank, areaList: areaList };
	if ( typeof module === 'object' && module.exports ) { module.exports = api; } else { root.DIRSFuzzy = api; }
} )( this );
