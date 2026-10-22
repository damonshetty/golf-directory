<?php
/**
 * 0.3.4 NEAR: a place typed into the location box (?snear= without coordinates: shared links, no-JS forms, links from other
 * sites, "Bangor NI"), ported from Everything Carp 1.5.70 (inc/near.php) and widened for golf:
 *
 *   1. our own table first, all four nations: town / county / country pages (Location Manager), the Wales / Scotland / NI
 *      gazetteer (uk-places-nations.php, OSM; ni-places-osni.php, OSNI) and the UK cities, towns and villages from
 *      OpenStreetMap place nodes (inc/data/uk-towns-osm.php, ODbL). Nation or county hints are understood ("Bangor NI",
 *      "Bangor, County Down", "Newport Wales", "Richmond, North Yorkshire").
 *   2. postcodes.io for an exact place name we do not have (GB only, cached).
 *   3. a close spelling of one of our towns or counties last, with a "Closest match to …" note.
 *
 * Never a guess: a name that is more than one place (Bangor, Newport, Newcastle, Moira, Richmond, Holywood…) gives choice
 * cards with the county and nation. Places count as "more than one" when they are over 10 miles apart and of similar size
 * (a city and a town, a town and a village, two villages; not the city of Leeds and the village of Leeds in Kent).
 * Centres are real town centres (OSM place nodes), not the first listing's pin. A county or nation typed on its own opens
 * that area (its page, or the area filter with other filters). Postcodes are not handled here: GB ones use the local
 * table (dirs_pc_locate), and Northern Ireland (BT) postcodes are never given a distance (no LPS licence): see filters.php.
 */
defined( 'ABSPATH' ) || exit;

/** Miles between two points (great circle). */
function dirs_near_mi( $la1, $lo1, $la2, $lo2 ) {
	$r = M_PI / 180;
	$a = pow( sin( ( $la2 - $la1 ) * $r / 2 ), 2 ) + cos( $la1 * $r ) * cos( $la2 * $r ) * pow( sin( ( $lo2 - $lo1 ) * $r / 2 ), 2 );
	return 3958.8 * 2 * asin( min( 1, sqrt( $a ) ) );
}

/** Normalised name (same tokens as the search index). */
function dirs_near_norm( $s ) {
	return implode( ' ', dirs_fz_tokens( (string) $s, true ) );
}

/** The OSM towns table: array( 'p' => rows, 'k' => key => row numbers, 'c' => county key => array( county, country ) ). */
function dirs_near_towns() {
	static $t = null;
	if ( null === $t ) {
		$f = DIRS_DIR . '/inc/data/uk-towns-osm.php';
		$t = is_readable( $f ) ? (array) include $f : array();
		$t += array( 'p' => array(), 'k' => array(), 'c' => array() );
	}
	return $t;
}

/** Normalised name => area rows (every row, aliases included), from the search index. */
function dirs_near_rows() {
	static $m = null;
	if ( null !== $m ) {
		return $m;
	}
	$m   = array();
	$idx = dirs_search_index();
	$AN  = function_exists( 'dirs_sp_vdata' ) ? dirs_sp_vdata()['an'] : array();
	foreach ( $idx['a'] ?? array() as $i => $a ) {
		$n = $AN[ $i ] ?? dirs_near_norm( $a[0] );
		if ( '' !== $n ) {
			$m[ $n ][] = $a;
		}
	}
	return $m;
}

/** County name without "County" / "Co", normalised ("County Down" => "down"). */
function dirs_near_cty( $s ) {
	return trim( preg_replace( '/^(county|co) /', '', dirs_near_norm( $s ) ) );
}
/** Is county $p the hinted county $cty (normalised by dirs_near_cty)? */
function dirs_near_same_cty( $p, $cty ) {
	if ( '' === $cty ) {
		return true;
	}
	$p = dirs_near_cty( $p );
	if ( '' === $p ) {
		return false;
	}
	if ( $p === $cty ) {
		return true;
	}
	$pt = explode( ' ', $p );
	$ct = explode( ' ', $cty );
	return ! array_diff( $ct, $pt ) || ! array_diff( $pt, $ct ); // "londonderry" in "derry londonderry"
}

/** Location Manager town point (from its listings): array( lat, lon ) or null. Used only when OSM has no centre. */
function dirs_near_lm( $city, $region, $country ) {
	static $m = null;
	if ( null === $m ) {
		global $wpdb;
		$m = array();
		foreach ( (array) $wpdb->get_results( "SELECT city, region, country, latitude, longitude FROM {$wpdb->prefix}geodir_post_locations WHERE latitude <> '' AND longitude <> ''", ARRAY_N ) as $r ) {
			$k = strtolower( $r[0] . '|' . $r[1] . '|' . $r[2] );
			if ( ! isset( $m[ $k ] ) ) {
				$m[ $k ] = array( (float) $r[3], (float) $r[4] );
			}
		}
	}
	return $m[ strtolower( $city . '|' . $region . '|' . $country ) ] ?? null;
}

/**
 * Real town centre from OpenStreetMap for a town name in a nation: the one in the same county, else the one nearest the
 * given point (within 15 miles), else the only one in that nation. array( lat, lon, rank ) or null.
 */
function dirs_near_osm_centre( $name, $country, $county = '', $lat = null, $lon = null ) {
	$T    = dirs_near_towns();
	$best = null;
	$bd   = 1e9;
	$in   = array();
	foreach ( $T['k'][ dirs_near_norm( $name ) ] ?? array() as $i ) {
		$p = $T['p'][ $i ];
		if ( $p[3] === $country ) {
			$in[] = $p;
		}
	}
	foreach ( $in as $p ) {
		$d = null !== $lat ? dirs_near_mi( $lat, $lon, $p[4], $p[5] ) : 0;
		$c = '' !== (string) $county && dirs_near_same_cty( $p[2], dirs_near_cty( $county ) );
		$score = ( $c ? 0 : 1000 ) + $d - $p[1]; // same county first, then nearest, then the bigger place
		if ( ( $c || ( null !== $lat && $d <= 15 ) || ( null === $lat && '' === (string) $county && 1 === count( $in ) ) ) && $score < $bd ) {
			$bd   = $score;
			$best = array( $p[4], $p[5], $p[1] );
		}
	}
	return $best;
}

/** Hint words => nation ("NI", "N Ireland", "Cymru", "Scotland"; country typos from dirs_sp_area_aliases too). '' = UK. */
function dirs_near_nation_words() {
	static $m = null;
	if ( null !== $m ) {
		return $m;
	}
	$m = array( 'uk' => '', 'gb' => '', 'united kingdom' => '', 'great britain' => '', 'britain' => '', 'n i' => 'Northern Ireland', 'ulster' => 'Northern Ireland' );
	foreach ( dirs_countries() as $c ) {
		$m[ dirs_near_norm( $c ) ] = $c;
	}
	foreach ( dirs_sp_area_aliases() as $al => $to ) {
		if ( $to[0] === $to[1] ) {
			$m[ dirs_near_norm( $al ) ] = $to[1];
		}
	}
	return $m;
}

/** County / council area names we know: normalised name => array( name, country, page path or '' ). */
function dirs_near_counties() {
	static $m = null;
	if ( null !== $m ) {
		return $m;
	}
	$m = array();
	foreach ( dirs_near_rows() as $n => $rows ) {
		foreach ( $rows as $a ) {
			if ( 0 === (int) $a[4] || ( 3 === (int) $a[4] && '' === (string) $a[1] ) ) { // county page, or a gazetteer council area
				$m[ $n ] = $m[ $n ] ?? array( (string) ( $a[8] ?? $a[0] ), (string) $a[5], 0 === (int) $a[4] ? (string) $a[2] : '' );
			}
		}
	}
	foreach ( dirs_near_towns()['c'] as $n => $c ) {
		$m[ $n ] = $m[ $n ] ?? array( $c[0], $c[1], '' );
	}
	foreach ( dirs_sp_area_aliases() as $al => $to ) { // "Co Down", "County Derry", "Anglesey"
		if ( $to[0] !== $to[1] ) {
			$t = dirs_near_norm( $to[0] );
			if ( isset( $m[ $t ] ) && ! isset( $m[ dirs_near_norm( $al ) ] ) ) {
				$m[ dirs_near_norm( $al ) ] = $m[ $t ];
			}
		}
	}
	return $m;
}

/** A nation or county hint: array( 'nation' => name|'', 'county' => normalised county|'' ) or null. */
function dirs_near_hint( $h ) {
	$n = dirs_near_norm( $h );
	if ( '' === $n ) {
		return null;
	}
	$NW = dirs_near_nation_words();
	if ( isset( $NW[ $n ] ) ) {
		return array( 'nation' => $NW[ $n ], 'county' => '' );
	}
	$C = dirs_near_counties();
	$k = isset( $C[ $n ] ) ? $n : ( isset( $C[ 'county ' . $n ] ) ? 'county ' . $n : null ); // "Down" => County Down
	if ( null !== $k ) {
		return array( 'nation' => $C[ $k ][1], 'county' => dirs_near_cty( $C[ $k ][0] ) );
	}
	return null;
}

/** Split "Name, hint" / "Name hint" into name and hint (the hint must be a nation or county). array( name, hint|null ). */
function dirs_near_split( $q ) {
	if ( false !== strpos( $q, ',' ) ) {
		$parts = array_map( 'trim', explode( ',', $q ) );
		$name  = array_shift( $parts );
		$hint  = null;
		foreach ( array_reverse( $parts ) as $p ) { // "Bangor, County Down, Northern Ireland": the most specific known one
			$h = dirs_near_hint( $p );
			if ( $h && ( ! $hint || '' !== $h['county'] ) ) {
				$hint = $h;
			}
		}
		return array( $name, $hint );
	}
	$tk = dirs_fz_tokens( $q, true );
	for ( $l = min( 3, count( $tk ) - 1 ); $l >= 1; $l-- ) {
		$h = dirs_near_hint( implode( ' ', array_slice( $tk, -$l ) ) );
		if ( $h ) {
			return array( implode( ' ', array_slice( $tk, 0, count( $tk ) - $l ) ), $h );
		}
	}
	return array( $q, null );
}

/** Does a place / area sit inside a hint? */
function dirs_near_fits( $country, $county, $hint ) {
	return ! $hint || ( ( '' === $hint['nation'] || $hint['nation'] === $country ) && dirs_near_same_cty( $county, $hint['county'] ) );
}

/**
 * Everything called exactly $norm: array( 'places' => list of place, 'areas' => list of area ). A place is
 * array( name, rank, county, country, lat, lon, page path ); an area is array( name, 'county'|'nation', country, page path ).
 * Places of one name and nation within 10 miles of each other are one place (a town page and its OSM node).
 */
function dirs_near_lookup( $norm, $hint = null ) {
	$T = dirs_near_towns();
	if ( ! isset( dirs_near_rows()[ $norm ] ) && ! isset( $T['k'][ $norm ] ) ) {
		// 0.3.10: postal / everyday names that are not an OSM place name: "Wootton Bassett" (now Royal Wootton Bassett),
		// "Thornton-Cleveleys" (the post town of Thornton and Cleveleys: Cleveleys, the bigger centre).
		$al = array( 'thornton cleveleys' => 'cleveleys' );
		if ( isset( $al[ $norm ] ) ) {
			$norm = $al[ $norm ];
		} elseif ( isset( $T['k'][ 'royal ' . $norm ] ) ) {
			$norm = 'royal ' . $norm;
		}
	}
	$places = array();
	$areas  = array();
	foreach ( dirs_near_rows()[ $norm ] ?? array() as $a ) {
		$k    = (int) $a[4];
		$name = (string) ( $a[8] ?? $a[0] );
		if ( 2 === $k ) {
			$areas[] = array( (string) $a[5], 'nation', (string) $a[5], (string) $a[2] );
		} elseif ( 0 === $k || ( 3 === $k && '' === (string) $a[1] ) ) {
			$areas[] = array( $name, 'county', (string) $a[5], 0 === $k ? (string) $a[2] : '' );
		} elseif ( 1 === $k ) {
			$lm = dirs_near_lm( $name, (string) $a[1], (string) $a[5] );
			$c  = dirs_near_osm_centre( $name, (string) $a[5], (string) $a[1], $lm[0] ?? null, $lm[1] ?? null );
			$pt = $c ?: $lm;
			if ( $pt ) {
				$places[] = array( $name, $c ? max( 3, $c[2] ) : 3, (string) $a[1], (string) $a[5], (float) $pt[0], (float) $pt[1], (string) $a[2] );
			} elseif ( '' !== (string) $a[1] ) {
				$areas[] = array( (string) $a[1], 'county', (string) $a[5], '' ); // a town page without any centre: its county
			}
		} elseif ( 3 === $k && isset( $a[6], $a[7] ) ) {
			$places[] = array( $name, 3, (string) $a[1], (string) $a[5], (float) $a[6], (float) $a[7], '' );
		}
	}
	foreach ( $T['k'][ $norm ] ?? array() as $i ) {
		$p        = $T['p'][ $i ];
		$places[] = array( $p[0], (int) $p[1], $p[2], $p[3], (float) $p[4], (float) $p[5], '' );
	}
	$C = dirs_near_counties();
	if ( isset( $C[ $norm ] ) ) {
		$areas[] = array( $C[ $norm ][0], 'county', $C[ $norm ][1], $C[ $norm ][2] );
	}
	$NW = dirs_near_nation_words();
	if ( isset( $NW[ $norm ] ) && '' !== $NW[ $norm ] ) {
		$areas[] = array( $NW[ $norm ], 'nation', $NW[ $norm ], '' );
	}
	// Merge: pages first, bigger places first; same nation within 10 miles = one place (keep the page, OSM centre, top rank).
	usort( $places, function ( $x, $y ) { return ( '' === $x[6] ) <=> ( '' === $y[6] ) ?: $y[1] <=> $x[1]; } );
	$out = array();
	foreach ( $places as $p ) {
		if ( ! dirs_near_fits( $p[3], $p[2], $hint ) ) {
			continue;
		}
		foreach ( $out as &$o ) {
			if ( $o[3] === $p[3] && dirs_near_mi( $o[4], $o[5], $p[4], $p[5] ) < 10 ) {
				$o[1] = max( $o[1], $p[1] );
				if ( '' === $o[2] ) {
					$o[2] = $p[2];
				}
				continue 2;
			}
		}
		unset( $o );
		$out[] = $p;
	}
	unset( $o );
	$ua = array();
	foreach ( $areas as $a ) {
		if ( ( ! $hint || '' === $hint['nation'] || $hint['nation'] === $a[2] ) && ! isset( $ua[ $a[1] . '|' . $a[2] ] ) ) {
			$ua[ $a[1] . '|' . $a[2] ] = $a;
		} elseif ( isset( $ua[ $a[1] . '|' . $a[2] ] ) && '' === $ua[ $a[1] . '|' . $a[2] ][3] && '' !== $a[3] ) {
			$ua[ $a[1] . '|' . $a[2] ][3] = $a[3]; // keep the page
		}
	}
	return array( 'places' => $out, 'areas' => array_values( $ua ) );
}

/**
 * Which places of one name are real alternatives: rank within one step of the biggest (city + town, town + village);
 * with a nation / county hint, or more than 5 left, only the biggest. Sorted biggest first.
 */
function dirs_near_significant( $places, $hinted ) {
	if ( ! $places ) {
		return array();
	}
	usort( $places, function ( $x, $y ) { return $y[1] <=> $x[1] ?: strcmp( $x[3] . $x[2], $y[3] . $y[2] ); } );
	$top  = $places[0][1];
	$keep = array_values( array_filter( $places, function ( $p ) use ( $top, $hinted ) { return $p[1] >= ( $hinted ? $top : $top - 1 ); } ) );
	if ( count( $keep ) > 5 ) {
		$keep = array_values( array_filter( $keep, function ( $p ) use ( $top ) { return $p[1] === $top; } ) );
	}
	return array_slice( $keep, 0, 6 );
}

/** 0.3.5: is any published listing within $mi miles of this point? (listing pins cached per request) */
function dirs_near_has_listing( $lat, $lon, $mi ) {
	static $pts = null;
	if ( null === $pts ) {
		global $wpdb;
		$pts = (array) $wpdb->get_results( 'SELECT latitude AS a, longitude AS o FROM ' . dirs_table() . " WHERE post_status = 'publish' AND latitude <> '' AND latitude IS NOT NULL", ARRAY_N ); // phpcs:ignore
	}
	foreach ( $pts as $p ) {
		if ( abs( (float) $p[0] - $lat ) < 0.2 && dirs_near_mi( $lat, $lon, (float) $p[0], (float) $p[1] ) <= $mi ) {
			return true;
		}
	}
	return false;
}

/** Cities and towns whose name starts with the typed name and more words ("Newcastle" => Newcastle upon Tyne). */
function dirs_near_prefixed( $norm, $hint ) {
	$T   = dirs_near_towns();
	$pre = $norm . ' ';
	$out = array();
	foreach ( $T['k'] as $k => $ids ) {
		if ( 0 !== strncmp( $k, $pre, strlen( $pre ) ) ) {
			continue;
		}
		foreach ( $ids as $i ) {
			$p = $T['p'][ $i ];
			if ( $p[1] >= 3 && dirs_near_fits( $p[3], $p[2], $hint ) && dirs_near_norm( $p[0] ) === $k ) {
				$out[] = array( $p[0], (int) $p[1], $p[2], $p[3], (float) $p[4], (float) $p[5], '' );
			}
		}
	}
	return $out;
}

/** A choice card option: array( name, where (county, nation), lat, lon, radius, nation, page path ). */
function dirs_near_opt( $p ) {
	$w = array();
	if ( '' !== (string) $p[2] && dirs_near_norm( $p[2] ) !== dirs_near_norm( $p[0] ) ) {
		$w[] = $p[2];
	}
	$w[] = $p[3];
	return array( $p[0], implode( ', ', $w ), round( $p[4], 4 ), round( $p[5], 4 ), 25, $p[3], $p[6] );
}

/**
 * Place a typed location. Returns null to leave it to dirs_geocode() (postcodes, names nobody has), or one of:
 *   array( 'type' => 'point',  'lat', 'lon', 'label', 'where', 'dist', 'fix' => typed text when a close spelling was used )
 *   array( 'type' => 'county' | 'nation', 'label', 'nation', 'url' => page path or '' )
 *   array( 'type' => 'ambig',  'opts' => list of dirs_near_opt(), 'fix' )
 * 'hinted' => a nation / county hint was used; 'multi' => the bare name is more than one place; 'src' => table|pcio.
 */
function dirs_near_resolve( $q ) {
	static $memo = array();
	$q = trim( preg_replace( '/\s+/', ' ', (string) $q ) );
	if ( isset( $memo[ $q ] ) ) {
		return $memo[ $q ];
	}
	$memo[ $q ] = null;
	if ( '' === $q || mb_strlen( $q ) > 60 || ( function_exists( 'dirs_pc_parse' ) && dirs_pc_parse( $q ) ) ) {
		return null;
	}
	$full = dirs_near_norm( $q );
	if ( strlen( $full ) < 2 ) {
		return null;
	}
	$NW = dirs_near_nation_words();
	if ( isset( $NW[ $full ] ) ) {
		return $memo[ $q ] = '' === $NW[ $full ] ? null : array( 'type' => 'nation', 'label' => $NW[ $full ], 'nation' => $NW[ $full ], 'url' => '', 'hinted' => false, 'multi' => false, 'fix' => '' );
	}
	$ni_short = dirs_sp_ni_short_counties(); // a bare NI county ("Antrim", "Down") is the county, as in the search box
	if ( isset( $ni_short[ $full ] ) ) {
		return $memo[ $q ] = array( 'type' => 'county', 'label' => $ni_short[ $full ], 'nation' => 'Northern Ireland', 'url' => dirs_near_counties()[ dirs_near_norm( $ni_short[ $full ] ) ][2] ?? '', 'hinted' => false, 'multi' => false, 'fix' => '' );
	}
	$hint = null;
	$name = $q;
	$L    = dirs_near_lookup( $full );
	if ( ! $L['places'] && ! $L['areas'] ) {
		list( $name, $hint ) = dirs_near_split( $q );
		if ( $hint && '' !== dirs_near_norm( $name ) ) {
			$L = dirs_near_lookup( dirs_near_norm( $name ), $hint );
		} else {
			$hint = null;
			$name = $q;
		}
	}
	$norm = dirs_near_norm( $name );
	$fix  = '';
	$src  = 'table';
	if ( ! $L['places'] && ! $L['areas'] ) {
		// Not in our table: postcodes.io exact name (GB), then a close spelling of one of our towns or counties.
		if ( ! $hint && function_exists( 'dirs_geocode' ) ) {
			$g = dirs_geocode( $q );
			if ( $g ) {
				return $memo[ $q ] = array( 'type' => 'point', 'lat' => (float) $g[0], 'lon' => (float) $g[1], 'label' => (string) $g[2], 'where' => '', 'dist' => 25, 'fix' => '', 'hinted' => false, 'multi' => false, 'src' => 'pcio' );
			}
		}
		if ( strlen( $norm ) < 5 && false === strpos( $norm, ' ' ) ) {
			return null;
		}
		unset( $GLOBALS['dirs_area_fuzzy'], $GLOBALS['dirs_area_fuzzy_ambig'] );
		$a = dirs_sp_area_resolve( $norm );
		if ( $a ) {
			$L   = dirs_near_lookup( dirs_near_norm( $a[8] ?? $a[0] ), $hint );
			$fix = $q;
		} elseif ( ! empty( $GLOBALS['dirs_area_fuzzy_ambig'] ) ) {
			$L   = dirs_near_lookup( dirs_near_norm( $GLOBALS['dirs_area_fuzzy_ambig'][0][8] ?? $GLOBALS['dirs_area_fuzzy_ambig'][0][0] ), $hint );
			$fix = $q;
		}
		unset( $GLOBALS['dirs_area_fuzzy'], $GLOBALS['dirs_area_fuzzy_ambig'] );
		// "Edinbrugh" is closest to the council area "City of Edinburgh": the city itself is what was meant.
		// Same for "Glasgo" -> "Glasgow City".
		$cn = $L['areas'] ? preg_replace( '/^city of | city$/', '', dirs_near_norm( $L['areas'][0][0] ) ) : '';
		if ( ! $L['places'] && '' !== $cn && dirs_near_norm( $L['areas'][0][0] ) !== $cn ) {
			$cL = dirs_near_lookup( $cn, $hint );
			if ( $cL['places'] ) {
				$L = $cL;
			}
		}
		if ( ! $L['places'] && ! $L['areas'] ) {
			return null;
		}
		$norm = dirs_near_norm( $L['places'][0][0] ?? $L['areas'][0][0] );
	}
	// A town beats a county or nation of the same name in the same nation ("Cardiff" the city, not the council area).
	$tn    = array_unique( array_column( $L['places'], 3 ) );
	$areas = array_values( array_filter( $L['areas'], function ( $a ) use ( $tn ) { return ! in_array( $a[2], $tn, true ); } ) );
	if ( ! $L['places'] && $areas ) {
		$a = $areas[0];
		return $memo[ $q ] = array( 'type' => $a[1], 'label' => $a[0], 'nation' => $a[2], 'url' => $a[3], 'hinted' => (bool) $hint, 'multi' => count( $areas ) > 1, 'fix' => $fix );
	}
	// 0.3.5 (decided 8 Oct, Damon may object): the choices are the towns and cities of that name, plus a village only when
	// at least one listing is within 10 miles of it; at most 5, cities first, then towns, then villages. Hinted names keep
	// the old rule (top rank only). One place left => that place, with a note naming the others ("add the county").
	$also = array();
	if ( $hint ) {
		$places = array_slice( dirs_near_significant( $L['places'], true ), 0, 5 );
	} else {
		$cand = $L['places'];
		foreach ( dirs_near_prefixed( $norm, $hint ) as $p ) { // "Newcastle": Newcastle upon Tyne, -under-Lyme, Emlyn too
			foreach ( $cand as $o ) {
				if ( $o[3] === $p[3] && dirs_near_mi( $o[4], $o[5], $p[4], $p[5] ) < 10 ) {
					continue 2;
				}
			}
			$cand[] = $p;
		}
		// rank first (city, town, village: OSM has no reliable population for all), then the exact name before longer ones
		$ex = function ( $p ) use ( $norm ) { return dirs_near_norm( $p[0] ) === $norm ? 1 : 0; };
		$by = function ( $x, $y ) use ( $ex ) { return $y[1] <=> $x[1] ?: ( $ex( $y ) <=> $ex( $x ) ?: strcmp( $x[0] . $x[3] . $x[2], $y[0] . $y[3] . $y[2] ) ); };
		usort( $cand, $by );
		$places = array_values( array_filter( $cand, function ( $p ) { return $p[1] >= 3 || dirs_near_has_listing( $p[4], $p[5], 10 ); } ) );
		// 0.3.10: a village only becomes a choice card when no town or city of exactly that name exists. "Newton-le-Willows"
		// is the Merseyside town (its own page), with "also a Newton-le-Willows in North Yorkshire" as a note, not two cards
		// and 0 results. The villages still count for Bangor-style choices when every place of that name is a village.
		$towns = array_filter( $places, function ( $p ) use ( $ex ) { return $p[1] >= 3 && $ex( $p ); } );
		if ( $towns ) {
			$places = array_values( array_filter( $places, function ( $p ) { return $p[1] >= 3; } ) );
		}
		if ( ! $places ) { // only villages, none with a listing near: the biggest of them, as before
			$places = dirs_near_significant( $cand, false );
		}
		$places = array_slice( $places, 0, 5 );
		if ( 1 === count( $places ) ) {
			foreach ( $cand as $o ) {
				if ( $o !== $places[0] && dirs_near_norm( $o[0] ) === dirs_near_norm( $places[0][0] ) && count( $also ) < 3 ) {
					$also[] = dirs_near_opt( $o );
				}
			}
		}
	}
	$multi = count( $places ) > 1 || (bool) $also;
	if ( $hint && ! $multi ) {
		$multi = count( dirs_near_significant( dirs_near_lookup( $norm )['places'], false ) ) > 1;
	}
	if ( count( $places ) > 1 ) {
		if ( ! $hint ) {
			usort( $places, $by ); // cities first, exact names before longer ones
		} else {
			usort( $places, function ( $x, $y ) { return $y[1] <=> $x[1] ?: strcmp( $x[0] . $x[3] . $x[2], $y[0] . $y[3] . $y[2] ); } );
		}
		return $memo[ $q ] = array( 'type' => 'ambig', 'opts' => array_map( 'dirs_near_opt', $places ), 'hinted' => (bool) $hint, 'multi' => true, 'fix' => $fix );
	}
	if ( ! $places ) {
		return null;
	}
	$p = $places[0];
	$o = dirs_near_opt( $p );
	return $memo[ $q ] = array( 'type' => 'point', 'lat' => $p[4], 'lon' => $p[5], 'label' => $p[0], 'where' => $o[1], 'dist' => 25, 'fix' => $fix, 'hinted' => (bool) $hint, 'multi' => $multi, 'nation' => $p[3], 'src' => $src, 'also' => $also );
}

/** The current page's filters, to keep on the choice-card links (type, facilities, price…). Sanitised. */
function dirs_near_keep_args() {
	$skip = array( 'geodir_search', 'stype', 's', 'snear', 'sgeo_lat', 'sgeo_lon', 'dist', 'paged', 'sort_by' );
	$out  = array();
	foreach ( $_GET as $k => $v ) { // phpcs:ignore WordPress.Security.NonceVerification
		if ( in_array( $k, $skip, true ) || ! preg_match( '/^[a-z_]{2,20}$/', (string) $k ) ) {
			continue;
		}
		$out[ $k ] = is_array( $v ) ? implode( ',', array_map( 'sanitize_text_field', wp_unslash( $v ) ) ) : sanitize_text_field( wp_unslash( $v ) );
	}
	return $out;
}

/** Search URL for one choice. */
function dirs_near_opt_url( $o, $keep = array() ) {
	$label = $o[0] . ( '' !== $o[1] ? ', ' . $o[1] : '' );
	return add_query_arg( array_map( 'rawurlencode', array_merge( array( 'geodir_search' => '1', 'stype' => 'gd_place', 's' => '', 'snear' => $label, 'sgeo_lat' => (string) $o[2], 'sgeo_lon' => (string) $o[3], 'dist' => (string) $o[4] ), $keep ) ), dirs_search_url() );
}

/** Choice cards for a name that is more than one place (same look as the search Area cards). Everything escaped here. */
function dirs_near_cards( $x = null, $keep = null ) {
	$x = $x ?? ( $GLOBALS['dirs_near_ambig'] ?? null );
	if ( ! $x || empty( $x['opts'] ) ) {
		return '';
	}
	$keep = null === $keep ? dirs_near_keep_args() : $keep;
	$li   = '';
	foreach ( $x['opts'] as $o ) {
		$li .= sprintf(
			'<li class="ds-row ds-clubhit ds-areahit ds-nearopt"><div class="ds-rh"><span class="ds-ticon" aria-hidden="true">%1$s</span><div class="ds-tt"><div class="ds-top"><h2><a class="ds-rlink" href="%2$s">%3$s</a></h2></div><p class="ds-rloc">%4$s</p></div></div><div class="ds-tags"><span class="ds-chip g">Place</span></div><div class="ds-rf"><span class="ds-vlink" aria-hidden="true">Search here ›</span></div></li>',
			dirs_icon( 'pin' ),
			esc_url( dirs_near_opt_url( $o, $keep ) ),
			esc_html( $o[0] . ( '' !== $o[1] ? ', ' . $o[1] : '' ) ),
			esc_html( ucfirst( dirs_n( 'many' ) ) . ' within ' . dirs_miles_n( $o[4] ) . ' of ' . $o[0] . ' town centre' )
		);
	}
	return '<section class="ds-clubhits ds-areahits ds-nearopts" aria-label="' . esc_attr( 'Places called ' . ( $x['q'] ?? '' ) ) . '"><ul class="ds-list">' . $li . '</ul></section>';
}

/** The message under the search box for a name that is more than one place (plain text: escape when printing). */
function dirs_near_ambig_msg( $x = null ) {
	$x = $x ?? ( $GLOBALS['dirs_near_ambig'] ?? null );
	if ( ! $x || empty( $x['opts'] ) ) {
		return '';
	}
	$eg    = $x['opts'][0];
	$ex    = '' !== $eg[1] ? ' or add the county, for example “' . $eg[0] . ', ' . explode( ', ', $eg[1] )[0] . '”' : '';
	$names = array_unique( array_map( function ( $o ) { return $o[0]; }, $x['opts'] ) );
	$all   = empty( $x['only'] ) ? ' Showing all ' . dirs_n( 'many' ) . ' until then.' : '';
	if ( '' !== (string) ( $x['fix'] ?? '' ) && 1 === count( $names ) ) { // "Bangorr": both Bangors
		return sprintf( 'Closest match to “%s”: there is more than one “%s”. Choose a place below%s.', $x['q'], reset( $names ), $ex ) . $all;
	}
	return sprintf( 'There is more than one “%s”. Choose a place below%s.', 1 === count( $names ) ? reset( $names ) : $x['q'], $ex ) . $all;
}
