<?php
/**
 * Search upgrades (all generic; words come from directory-config.php 'search').
 *
 * 1. Sub-unit names: a query naming one named part of a listing (a course, lake, pitch...; fields.subunits) finds that
 *    listing, with a "Has a course called ..." note. Generic words (search.subunit_generic) never match on their own,
 *    a name shared by more than 4 listings is left out, and a query matching more than 6 listings this way adds none.
 * 2. Postcodes: full, partial ("OX29 7", "OX29 7XX") or outward ("OX29") UK postcodes are placed with a local table of
 *    sector / district centres (inc/data/uk-postcode-centroids.php, ONS-derived, OGL v3), so a postcode search sends
 *    nothing to any outside service. "Near me" asks for the browser location only when tapped.
 * 3. Typos: when a typed word is in no listing name, town, county or sub-unit name, close spellings of listing names
 *    are added (at most 3 listings, within 0.08 of the best score, every unknown word close to a name word).
 * 4. Quick filter chips (search.chips) under the search box and on results.
 * 5. No results: "Did you mean ...?", the closest county and town pages, and the nearest or most viewed listings.
 * 6. Town, county and country pages in the suggestions ("Area" tag), with aliases (Welsh names, NI counties, typos).
 * 7. Query intent: "links golf near leeds", "cheap golf in kent" become filters + a place (search.intent).
 */
defined( 'ABSPATH' ) || exit;

/* ---------- 2. Postcodes (local table) ---------- */

/** 0.3.38: default radius for a postcode search (Carp parity: 15 miles; config search.postcode_miles). */
function dirs_pc_miles() {
	return (int) dirs_cfg( 'search.postcode_miles', 15 );
}

/** array( outward, sector digit or '', label ) for a full, partial or outward UK postcode; null otherwise. */
function dirs_pc_parse( $q ) {
	$z = strtoupper( trim( preg_replace( '/\s+/', ' ', (string) $q ) ) );
	if ( preg_match( '/^([A-Z]{1,2}\d[A-Z\d]?)$/', $z, $m ) ) {
		return array( $m[1], '', $m[1] );
	}
	if ( preg_match( '/^([A-Z]{1,2}\d[A-Z\d]?) (\d)([A-Z]{0,2})$/', $z, $m ) ) {
		return array( $m[1], $m[2], $z );
	}
	if ( preg_match( '/^([A-Z]{1,2}\d[A-Z\d]?)(\d)([A-Z]{2})$/', $z, $m ) ) {
		return array( $m[1], $m[2], $m[1] . ' ' . $m[2] . $m[3] );
	}
	return null;
}

/** array( lat, lon, label ) from the postcode sector (or district) centre; null when the postcode is unknown. */
function dirs_pc_locate( $q ) {
	$p = dirs_pc_parse( $q );
	if ( ! $p ) {
		return null;
	}
	static $T = null;
	if ( null === $T ) {
		$T = include DIRS_DIR . '/inc/data/uk-postcode-centroids.php'; // Great Britain only (OGL v3)
		// Northern Ireland (BT) centres are NOT shipped: LPS data, commercial use needs an LPS licence. If the owner has one,
		// build inc/data/ni-postcode-centroids.php (same format) with scripts/data/build-postcode-centroids.py --include-ni.
		if ( is_readable( DIRS_DIR . '/inc/data/ni-postcode-centroids.php' ) ) {
			$N = include DIRS_DIR . '/inc/data/ni-postcode-centroids.php';
			$T = array( 'd' => $T['d'] + (array) ( $N['d'] ?? array() ), 's' => $T['s'] + (array) ( $N['s'] ?? array() ) );
		}
	}
	if ( '' !== $p[1] && isset( $T['s'][ $p[0] . $p[1] ] ) ) {
		$ll = $T['s'][ $p[0] . $p[1] ];
	} elseif ( isset( $T['d'][ $p[0] ] ) ) {
		$ll = $T['d'][ $p[0] ];
	} else {
		return null;
	}
	return array( (float) $ll[0], (float) $ll[1], $p[2] );
}

/** "0.4 miles away", "1 mile away", "12 miles away". */
function dirs_miles_away( $mi ) {
	if ( $mi < 0.05 ) {
		return 'Under 0.1 miles away'; // 1.5.50: not "0.0 miles"
	}
	$v = $mi < 10 ? round( $mi, 1 ) : round( $mi );
	$s = $mi < 10 ? number_format( $v, 1 ) : number_format( $v );
	return ( '1.0' === $s || '1' === $s ? '1 mile' : $s . ' miles' ) . ' away';
}

/* ---------- index parts (built inside dirs_search_index()) ---------- */

/** Words ignored in lake names (generic parts). Typed on their own they never match a lake. */
function dirs_sp_lake_generic() {
	return array_merge( (array) dirs_cfg( 'search.subunit_generic', array() ), array( 'one', 'two', 'three', 'four', 'five', 'first', 'second', 'third', 'no', 'number', 'upper', 'lower', 'main', 'big', 'little', 'small' ) );
}

/** Lake entries for the index: [venue row index, lake name, distinctive words, part of a combined name]; names shared by more than 4 venues are left out. */
function dirs_sp_lake_rows( $rows ) {
	$G    = array_flip( dirs_sp_lake_generic() );
	$cand = array();
	$df   = array();
	foreach ( $rows as $ri => $row ) {
		$seen = array();
		foreach ( array_filter( array_map( 'trim', preg_split( '/[\n;]+|,(?![^()]*\))/', (string) ( $row['lake_names'] ?? '' ) ) ) ) as $name ) {
			$name = html_entity_decode( preg_replace( '/\s*\([^)]*\)\s*/', ' ', $name ), ENT_QUOTES, 'UTF-8' );
			$name = trim( preg_replace( '/\s+/', ' ', $name ) );
			if ( '' === $name || mb_strlen( $name ) > 60 ) {
				continue;
			}
			// "Hardwick Lake and Smiths Pool" holds two lakes: each part matches on its own (the full name is shown).
			foreach ( preg_split( '/\s+(?:and|&)\s+|\s*[\/,+]\s*/i', $name ) as $part ) {
			$core = array();
			foreach ( dirs_fz_tokens( $part ) as $w ) {
				if ( ! isset( $G[ $w ] ) && strlen( $w ) >= 3 && ! preg_match( '/\d/', $w ) ) {
					$core[ $w ] = 1;
				}
			}
			$core = array_keys( $core );
			if ( ! $core || ! array_filter( $core, function ( $w ) { return strlen( $w ) >= 4; } ) ) {
				continue;
			}
			sort( $core );
			$key = implode( ' ', $core );
			if ( ! isset( $seen[ $key ] ) ) { // "Brasenose One" and "Brasenose Two" count once for this venue
				$seen[ $key ] = 1;
				$df[ $key ]   = ( $df[ $key ] ?? 0 ) + 1;
			}
			$cand[] = array( $ri, $name, $key, $part );
			}
		}
	}
	return array_values( array_filter( $cand, function ( $e ) use ( $df ) { return $df[ $e[2] ] <= 4; } ) );
}

/**
 * Areas: [0 name, 1 county ('' for a county or country; for a place, its council area / county), 2 path ('' for a place),
 * 3 venues (for a place without a page: the search radius in miles), 4 kind, 5 country, 6 lat, 7 lon, 8 canonical name and
 * 9 target row (alias rows only)].
 * Kinds: 0 county / council area page, 1 town page, 2 country page (1.5.55), 3 place without a page (1.5.55 gazetteer:
 * inc/data/uk-places-nations.php; searched within 25 miles of its centre). An alias row ("Ynys Môn", "Co. Fermanagh",
 * "Caerdydd") is a copy of its target row with the alias as the name, the target's name in [8] and its row in [9].
 */
function dirs_sp_area_rows() {
	global $wpdb;
	$J   = dirs_join();
	$cnt = array();
	$cc  = array();
	$nc  = array();
	foreach ( $wpdb->get_results( "SELECT d.country, d.region, d.city, COUNT(*) AS n FROM $J GROUP BY d.country, d.region, d.city", ARRAY_A ) as $r ) {
		$rk = strtolower( $r['country'] . '|' . $r['region'] );
		$cnt[ $rk . '|' . strtolower( $r['city'] ) ] = (int) $r['n'];
		$cc[ $rk ] = ( $cc[ $rk ] ?? 0 ) + (int) $r['n'];
		$nc[ strtolower( $r['country'] ) ] = ( $nc[ strtolower( $r['country'] ) ] ?? 0 ) + (int) $r['n'];
	}
	// 0.3.34: countries link their /location/ hub; counties and towns their /places/ copy (dirs_location_canonical()).
	$rel  = function ( $p ) { return wp_make_link_relative( false === strpos( $p, '/' ) ? home_url( user_trailingslashit( 'location/' . $p ) ) : dirs_ix_places_url( $p ) ); };
	$own  = function ( $p, $n ) { return function_exists( 'dirs_area_counts' ) ? dirs_area_counts( $p, false )['own'] : $n; }; // same count as the page
	$out  = array();
	$done = array();
	foreach ( dirs_countries() as $slug => $name ) {
		if ( ! empty( $nc[ strtolower( $name ) ] ) ) {
			$out[] = array( $name, '', $rel( $slug ), $nc[ strtolower( $name ) ], 2, $name );
		}
	}
	$locs = $wpdb->get_results( "SELECT country, country_slug, region, region_slug, city, city_slug FROM {$wpdb->prefix}geodir_post_locations WHERE country_slug IN ('england','wales','scotland','northern-ireland') ORDER BY FIELD(country_slug,'england','wales','scotland','northern-ireland'), region, city", ARRAY_A );
	foreach ( $locs as $l ) {
		$rk = strtolower( $l['country'] . '|' . $l['region'] );
		if ( ! isset( $done[ $rk ] ) && ! empty( $cc[ $rk ] ) && '' !== $l['region_slug'] ) {
			$done[ $rk ] = 1;
			$out[]       = array( $l['region'], '', $rel( $l['country_slug'] . '/' . $l['region_slug'] ), $own( $l['country_slug'] . '/' . $l['region_slug'], $cc[ $rk ] ), 0, $l['country'] );
		}
	}
	foreach ( $locs as $l ) {
		$n = $cnt[ strtolower( $l['country'] . '|' . $l['region'] . '|' . $l['city'] ) ] ?? 0;
		if ( $n && '' !== $l['city_slug'] && ! ( function_exists( 'dirs_ix_town_is_county' ) && '' !== dirs_ix_town_is_county( $l['country_slug'], $l['region_slug'], $l['city_slug'] ) ) ) { // 0.3.34: no county twins
			$out[] = array( $l['city'], $l['region'], $rel( $l['country_slug'] . '/' . $l['region_slug'] . '/' . $l['city_slug'] ), $own( $l['country_slug'] . '/' . $l['region_slug'] . '/' . $l['city_slug'], $n ), 1, $l['country'] );
		}
	}
	// 1.5.55: places in Wales, Scotland and Northern Ireland without a page of their own, and the aliases.
	$key = function ( $name, $country ) { return implode( ' ', dirs_fz_tokens( $name, true ) ) . '|' . $country; };
	$at  = array(); // name|country => row index (pages win; then towns, then council areas)
	foreach ( $out as $i => $a ) {
		$k = $key( $a[0], $a[5] );
		if ( ! isset( $at[ $k ] ) ) {
			$at[ $k ] = $i;
		}
	}
	$alias = array();
	$gz    = function_exists( 'dirs_uk_places' ) ? dirs_uk_places() : array();
	usort( $gz, function ( $x, $y ) { return ( 'town' === $y[1] ) <=> ( 'town' === $x[1] ); } );
	foreach ( $gz as $g ) { // [name, kind, parent, country, lat, lon, aliases]
		$k = $key( $g[0], $g[3] );
		if ( ! isset( $at[ $k ] ) ) {
			$at[ $k ] = count( $out );
			$out[]    = array( $g[0], (string) $g[2], '', (int) ( $g[7] ?? 25 ), 3, $g[3], (float) $g[4], (float) $g[5] );
		}
		foreach ( (array) ( $g[6] ?? array() ) as $al ) {
			$alias[] = array( $al, $at[ $k ], $g[3] );
		}
	}
	// 0.3.31: island post towns ("Isle of Arran") are also found by the island's own name ("Arran", "Lewis").
	foreach ( $out as $i => $a ) {
		if ( 1 === (int) $a[4] && dirs_is_island_town( $a[0] ) ) {
			$alias[] = array( preg_replace( '/^isles? of /i', '', $a[0] ), $i, $a[5] );
		}
	}
	foreach ( dirs_sp_area_aliases() as $al => $to ) { // countries and NI counties ("NI", "Cymru", "Co. Fermanagh")
		$alias[] = array( $al, $at[ $key( $to[0], $to[1] ) ] ?? null, $to[1] );
	}
	foreach ( $alias as $al ) {
		$k = $key( $al[0], $al[2] );
		if ( null === $al[1] ) {
			continue; // no target (no venues there yet)
		}
		$t = $out[ $al[1] ];
		// 1.5.59: NI short county aliases beat a same-named town/place row ("Antrim" town vs County Antrim).
		if ( isset( $at[ $k ] ) ) {
			$exist = $out[ $at[ $k ] ];
			if ( dirs_sp_area_rank( $t ) >= dirs_sp_area_rank( $exist ) ) {
				continue; // existing row is equal or better (country/county/town page)
			}
			// Replace the weaker row's slot in the name map with an alias pointing at the county.
			$at[ $k ] = count( $out );
			$out[]    = array( $al[0], $t[1], $t[2], $t[3], $t[4], $t[5], $t[6] ?? null, $t[7] ?? null, $t[0], $al[1] );
			continue;
		}
		$at[ $k ] = count( $out );
		$out[]    = array( $al[0], $t[1], $t[2], $t[3], $t[4], $t[5], $t[6] ?? null, $t[7] ?? null, $t[0], $al[1] );
	}
	return $out;
}
/**
 * 0.3.31: Royal Mail post towns that are a whole island ("Isle of Arran", "Isles of Scilly"). A search for one of these
 * (or the bare island name) lists the venues filed under that town, not everything within 25 miles across the sea.
 * Islands that are their own council area (Isle of Wight, Anglesey) are counties and are not listed here.
 */
function dirs_island_post_towns() {
	return array( 'isle of arran', 'isle of bute', 'isle of cumbrae', 'isle of mull', 'isle of iona', 'isle of tiree', 'isle of coll',
		'isle of colonsay', 'isle of islay', 'isle of jura', 'isle of gigha', 'isle of skye', 'isle of raasay', 'isle of eigg',
		'isle of rum', 'isle of canna', 'isle of muck', 'isle of lewis', 'isle of harris', 'isle of scalpay', 'isle of north uist',
		'isle of benbecula', 'isle of south uist', 'isle of barra', 'isles of scilly' );
}
function dirs_is_island_town( $name ) {
	return in_array( strtolower( trim( preg_replace( '/\s+/', ' ', (string) $name ) ) ), dirs_island_post_towns(), true );
}
/** 1.5.57: alias => array( target name, country ). Country typos, Ireland→NI, NI county forms, Welsh names. "Derry"/"Londonderry" alone stay the city (gazetteer). */

/** 1.5.59: bare NI county tokens that must resolve to the county hub (not a same-named town). */
function dirs_sp_ni_short_counties() {
	return array(
		'down' => 'County Down',
		'antrim' => 'County Antrim',
		'armagh' => 'County Armagh',
		'tyrone' => 'County Tyrone',
		'fermanagh' => 'County Fermanagh',
	);
}
function dirs_sp_area_aliases() {
	$ni = 'Northern Ireland';
	$derry = 'County Derry / Londonderry';
	$w = 'Wales';
	$s = 'Scotland';
	$e = 'England';
	return array(
		'NI'                  => array( $ni, $ni ),
		'N Ireland'           => array( $ni, $ni ),
		'N. Ireland'          => array( $ni, $ni ),
		'Norn Iron'           => array( $ni, $ni ),
		'Ireland'             => array( $ni, $ni ),
		'Northern Irland'     => array( $ni, $ni ),
		'Nothern Ireland'     => array( $ni, $ni ),
		'Northen Ireland'     => array( $ni, $ni ),
		'Nortern Ireland'     => array( $ni, $ni ),
		'Northern Ireleand'   => array( $ni, $ni ),
		'Northern Irelands'   => array( $ni, $ni ),
		'Nothren Ireland'     => array( $ni, $ni ),
		'Scottland'           => array( $s, $s ),
		'Scotalnd'            => array( $s, $s ),
		'Scotand'             => array( $s, $s ),
		'Scotladn'            => array( $s, $s ),
		'Walse'               => array( $w, $w ),
		'Walesa'              => array( $w, $w ),
		'Waels'               => array( $w, $w ),
		'Engand'              => array( $e, $e ),
		'Englnd'              => array( $e, $e ),
		'Engalnd'             => array( $e, $e ),
		'Enlgand'             => array( $e, $e ),
		'Cymru'               => array( $w, $w ),
		'Alba'                => array( $s, $s ),
		'Antrim'              => array( 'County Antrim', $ni ),
		'Co Antrim'           => array( 'County Antrim', $ni ),
		'Co. Antrim'          => array( 'County Antrim', $ni ),
		'Antrimm'             => array( 'County Antrim', $ni ),
		'Armagh'              => array( 'County Armagh', $ni ),
		'Co Armagh'           => array( 'County Armagh', $ni ),
		'Co. Armagh'          => array( 'County Armagh', $ni ),
		'Down'                => array( 'County Down', $ni ),
		'Co Down'             => array( 'County Down', $ni ),
		'Co. Down'            => array( 'County Down', $ni ),
		'Fermanagh'           => array( 'County Fermanagh', $ni ),
		'Co Fermanagh'        => array( 'County Fermanagh', $ni ),
		'Co. Fermanagh'       => array( 'County Fermanagh', $ni ),
		'Fermanaugh'          => array( 'County Fermanagh', $ni ),
		'Tyrone'              => array( 'County Tyrone', $ni ),
		'Co Tyrone'           => array( 'County Tyrone', $ni ),
		'Co. Tyrone'          => array( 'County Tyrone', $ni ),
		'County Londonderry'  => array( $derry, $ni ),
		'Co Londonderry'      => array( $derry, $ni ),
		'Co. Londonderry'     => array( $derry, $ni ),
		'County Derry'        => array( $derry, $ni ),
		'Co Derry'            => array( $derry, $ni ),
		'Co. Derry'           => array( $derry, $ni ),
		'Ynys Mon'            => array( 'Isle of Anglesey', $w ),
		'Ynys Môn'            => array( 'Isle of Anglesey', $w ),
		'Anglesey'            => array( 'Isle of Anglesey', $w ),
		'Caerdydd'            => array( 'Cardiff', $w ),
		'Abertawe'            => array( 'Swansea', $w ),
		'Gwwynedd'            => array( 'Gwynedd', $w ),
		'Gwyned'              => array( 'Gwynedd', $w ),
		'Highlands'           => array( 'Highland', $s ),
		// 0.3.31: island short names: Wight is a county page; Sheppey's post town is Sheerness (ME12).
		'Wight'               => array( 'Isle of Wight', $e ),
		'Sheppey'             => array( 'Sheerness', $e ),
		'Isle of Sheppey'     => array( 'Sheerness', $e ),
	);
}
/** 1.5.55: gazetteer rows [name, kind, parent, country, lat, lon, aliases] (inc/data/uk-places-nations.php). */
function dirs_uk_places() {
	static $d = null;
	if ( null === $d ) {
		$f = DIRS_DIR . '/inc/data/uk-places-nations.php';
		$d = is_file( $f ) ? (array) include $f : array();
		// 0.1.2: Northern Ireland towns and villages from the OSNI gazetteer (OGL), so "Newry" or "Ballycastle" finds the
		// place and the courses near it with no course in that town (scripts/data/build-ni-places.py).
		$ni = DIRS_DIR . '/inc/data/ni-places-osni.php';
		if ( is_file( $ni ) ) {
			$d = array_merge( $d, (array) include $ni );
		}
		// 0.3.4: UK cities and towns from OpenStreetMap place nodes (inc/data/uk-towns-osm.php, ODbL), all four nations, so
		// "Brighton" or "Birmingham" is a place with a real centre (suggestions, close spellings, "golf near …"). Villages
		// in that file are used only by the location box (inc/near.php), never as suggestions. A name already in the files
		// above (same nation, within 10 miles) keeps that row.
		if ( function_exists( 'dirs_near_towns' ) ) {
			$have = array();
			foreach ( $d as $g ) {
				$have[ implode( ' ', dirs_fz_tokens( $g[0], true ) ) . '|' . $g[3] ][] = array( (float) $g[4], (float) $g[5] );
			}
			foreach ( dirs_near_towns()['p'] as $p ) {
				if ( $p[1] < 3 ) {
					continue;
				}
				$k = implode( ' ', dirs_fz_tokens( $p[0], true ) ) . '|' . $p[3];
				foreach ( $have[ $k ] ?? array() as $ll ) {
					if ( dirs_near_mi( $ll[0], $ll[1], $p[4], $p[5] ) < 10 ) {
						continue 2;
					}
				}
				$have[ $k ][] = array( $p[4], $p[5] );
				$d[]          = array( $p[0], 'town', $p[2], $p[3], $p[4], $p[5], array(), 25 );
			}
		}
	}
	return $d;
}
/** 1.5.55: rank for sorting areas: country, county, town page, place without a page. */
function dirs_sp_area_rank( $a ) {
	return array( 1, 2, 0, 3 )[ (int) $a[4] ] ?? 4;
}
/** 1.5.55: where an area row leads: its page, or for a place without one a search within 25 miles of it (with $args). */
function dirs_sp_area_url( $a, $args = array() ) {
	if ( '' !== (string) $a[2] ) {
		return home_url( $a[2] );
	}
	return add_query_arg( array_merge( array( 'geodir_search' => 1, 'stype' => 'gd_place', 's' => '', 'snear' => rawurlencode( ( $a[8] ?? $a[0] ) . ( '' !== (string) $a[1] ? ', ' . $a[1] : '' ) ), 'sgeo_lat' => round( (float) $a[6], 4 ), 'sgeo_lon' => round( (float) $a[7], 4 ), 'dist' => (int) $a[3] ?: 25 ), $args ), dirs_search_url() );
}
/** 1.5.55: "Gwynedd, Wales" style context for an area row (county / parent and the nation outside England). */
function dirs_sp_area_where( $a ) {
	$bits = array();
	if ( 2 !== (int) $a[4] && '' !== (string) $a[1] ) {
		$bits[] = $a[1];
	}
	if ( 2 !== (int) $a[4] && 'England' !== $a[5] ) {
		$bits[] = $a[5];
	}
	return implode( ', ', $bits );
}
/** 1.5.55: what kind of page / search an area row is, in words. */
function dirs_sp_area_kind( $a ) {
	switch ( (int) $a[4] ) {
		case 2:
			return 'Country';
		case 0:
			return ucfirst( dirs_area_word( $a[5], false ) );
		case 1:
			return 'Town';
		default:
			return 'Place';
	}
}

/**
 * The index as sent to the browser: lakes without their word lists (fuzzy.js rebuilds them from the name and lg), and
 * areas as [name, county row index or -1, slug (0 = the name in lower case with hyphens), venues] with the path base in ab.
 */
function dirs_sp_js_index( $idx ) {
	if ( empty( $idx['l'] ) && empty( $idx['a'] ) ) {
		return $idx;
	}
	$idx['l'] = array_map( function ( $e ) { return array( $e[0], $e[1], ( $e[3] ?? $e[1] ) === $e[1] ? 0 : $e[3] ); }, $idx['l'] ?? array() );
	// 1.5.55: all four nations. Countries [name, -2, slug|0, venues]; counties [name, -1, slug|0, venues(, country row
	// when not England)]; towns [name, county row, slug|0, venues]; places without a page [name, -3, parent, 0, lat, lon,
	// country row] (venues = the search radius); aliases [alias, -4, target row]. Paths are ab + country / county / town slugs.
	$base = trailingslashit( wp_make_link_relative( home_url( user_trailingslashit( 'location' ) ) ) );
	$a    = array();
	$map  = array(); // server row => browser row
	$crow = array(); // country name => row
	$krow = array(); // country|county => row
	$sl   = function ( $name, $slug ) { return str_replace( ' ', '-', dirs_fz_norm( $name ) ) === $slug ? 0 : $slug; };
	foreach ( $idx['a'] ?? array() as $i => $e ) {
		if ( isset( $e[8] ) ) {
			continue; // aliases last
		}
		$parts = explode( '/', trim( preg_replace( '#^/(?:location|' . preg_quote( trim( (string) dirs_cfg( 'places.places_path', 'places' ), '/' ), '#' ) . ')/#', '', untrailingslashit( (string) $e[2] ) . '/' ), '/' ) ); // 0.3.34
		if ( 2 === $e[4] ) {
			$crow[ $e[0] ] = $map[ $i ] = count( $a );
			$a[]           = array( $e[0], -2, $sl( $e[0], $parts[0] ), $e[3] );
		} elseif ( 0 === $e[4] && isset( $crow[ $e[5] ] ) ) {
			$krow[ $e[5] . '|' . $e[0] ] = $map[ $i ] = count( $a );
			$row = array( $e[0], -1, $sl( $e[0], $parts[1] ?? '' ), $e[3] );
			if ( 'England' !== $e[5] ) {
				$row[] = $crow[ $e[5] ];
			}
			$a[] = $row;
		} elseif ( 1 === $e[4] && isset( $krow[ $e[5] . '|' . $e[1] ] ) ) {
			$map[ $i ] = count( $a );
			$row       = array( $e[0], $krow[ $e[5] . '|' . $e[1] ], $sl( $e[0], $parts[2] ?? '' ), $e[3] );
			if ( function_exists( 'dirs_area_near_info' ) && 3 === count( $parts ) ) { // 0.3.38: [near, lat, lon] for "plus N more within 10 miles"
				$nb = dirs_area_near_info( implode( '/', $parts ) );
				if ( null !== $nb[1] ) {
					array_push( $row, (int) $nb[0], round( (float) $nb[1], 3 ), round( (float) $nb[2], 3 ) );
				}
			}
			$a[]       = $row;
		} elseif ( 3 === $e[4] ) {
			$map[ $i ] = count( $a );
			$a[]       = array( $e[0], -3, $e[1], $e[3], round( $e[6], 3 ), round( $e[7], 3 ), $crow[ $e[5] ] ?? -1 );
		}
	}
	foreach ( $idx['a'] ?? array() as $e ) {
		if ( isset( $e[8], $map[ $e[9] ] ) ) {
			$a[] = array( $e[0], -4, $map[ $e[9] ] );
		}
	}
	$idx['a']  = $a;
	$idx['ab'] = $base; // country hubs
	$idx['pb'] = trailingslashit( wp_make_link_relative( dirs_ix_places_url( '' ) ) ); // 0.3.34: county and town pages (/places/)
	$idx['su'] = wp_make_link_relative( dirs_search_url() );
	$idx['nbm'] = (float) dirs_cfg( 'places.town_near_miles', 10 ); // 0.3.38
	// Search synonyms for the suggestions: [[queries], label, type page path, venues].
	$sy = array();
	foreach ( array_unique( dirs_sp_synonyms() ) as $type ) {
		$ti = array_search( $type, $idx['t'], true );
		if ( false === $ti ) {
			continue;
		}
		$tk = '';
		foreach ( dirs_types() as $k => $t ) {
			$tk = $t[0] === $type ? $k : $tk;
		}
		$n = 0;
		foreach ( $idx['r'] as $row ) {
			$n += $row[5] === $ti ? 1 : 0;
		}
		$sy[] = array( array_keys( dirs_sp_synonyms(), $type, true ), dirs_ucfirst( (string) ( dirs_types()[ $tk ][2] ?? $type ) ), wp_make_link_relative( dirs_places_url( array( 'type' => $tk ) ) ), $n );
	}
	$idx['sy'] = $sy;
	return $idx;
}

/* ---------- 1. Lake-name matching (same rules as lakeSearch() in assets/js/fuzzy.js) ---------- */

/** Word match for lake names: exact, prefix of the last typed word (suggestions), or one slip in a word of 6+ letters. */
function dirs_sp_wmatch( $t, $w, $prefix ) {
	if ( $t === $w ) {
		return true;
	}
	$lt = strlen( $t );
	$lw = strlen( $w );
	if ( $prefix && $lt >= 3 && $lw > $lt && 0 === strncmp( $w, $t, $lt ) ) {
		return true;
	}
	return $lt >= 6 && $t[0] === $w[0] && abs( $lt - $lw ) <= 1 && dirs_fz_osa( $t, $w, 1 ) <= 1;
}

/** Venues with a lake named by the query: row index => [lake names]. Empty when more than 6 venues would match. */
function dirs_sp_lake_match( $q, $suggest = false ) {
	$idx = dirs_search_index();
	if ( empty( $idx['l'] ) ) {
		return array();
	}
	$G  = array_flip( $idx['lg'] );
	$qt = dirs_fz_tokens( $q );
	$qc = array_values( array_filter( $qt, function ( $t ) use ( $G ) { return ! isset( $G[ $t ] ); } ) );
	$nq = count( $qc );
	$suggest = $suggest && $qc && end( $qt ) === end( $qc ); // a prefix only for the word still being typed
	if ( ! $nq || $nq > 4 || ! array_filter( $qc, function ( $t ) use ( $suggest ) { return strlen( $t ) >= ( $suggest ? 3 : 4 ); } ) ) {
		return array();
	}
	$L = $idx['l'];
	if ( ! $suggest ) { // only lakes with a word the query can match (same rule as dirs_sp_wmatch without prefixes)
		$VD = dirs_sp_vdata();
		$ci = array();
		foreach ( $qc as $t ) {
			foreach ( $VD['lw'][ $t ] ?? array() as $i ) {
				$ci[ $i ] = 1;
			}
			if ( strlen( $t ) >= 6 ) {
				foreach ( $VD['ll'][ $t[0] ] ?? array() as $w ) {
					$w = (string) $w;
					if ( $w !== $t && dirs_sp_wmatch( $t, $w, false ) ) {
						foreach ( $VD['lw'][ $w ] as $i ) {
							$ci[ $i ] = 1;
						}
					}
				}
			}
		}
		ksort( $ci );
		$L = array_intersect_key( $L, $ci );
	}
	$out = array();
	foreach ( $L as $e ) {
		$lc = explode( ' ', $e[2] );
		$ok = true;
		foreach ( $lc as $w ) { // every distinctive word of the lake name is typed
			$hit = false;
			foreach ( $qc as $i => $t ) {
				if ( dirs_sp_wmatch( $t, $w, $suggest && $i === $nq - 1 ) ) {
					$hit = true;
					break;
				}
			}
			if ( ! $hit ) {
				$ok = false;
				break;
			}
		}
		if ( ! $ok ) {
			continue;
		}
		$vt = null;
		foreach ( $qc as $i => $t ) { // and every typed word is in the lake name, the venue name or its town
			$p   = $suggest && $i === $nq - 1;
			$hit = false;
			foreach ( $lc as $w ) {
				if ( dirs_sp_wmatch( $t, $w, $p ) ) {
					$hit = true;
					break;
				}
			}
			if ( ! $hit ) {
				if ( null === $vt ) {
					$row = $idx['r'][ $e[0] ];
					$vt  = array_merge( dirs_fz_tokens( $row[1] ), dirs_fz_tokens( $row[2] ) );
				}
				foreach ( $vt as $w ) {
					if ( $t === $w || ( $p && strlen( $t ) >= 2 && 0 === strpos( $w, $t ) ) ) {
						$hit = true;
						break;
					}
				}
			}
			if ( ! $hit ) {
				$ok = false;
				break;
			}
		}
		if ( $ok ) {
			$out[ $e[0] ][] = $e[1];
		}
	}
	if ( count( $out ) > 6 ) {
		return array();
	}
	// "brasenose two": of Brasenose One / Brasenose Two, keep the names that contain every typed word.
	foreach ( $out as $ri => $names ) {
		$full = array_values( array_filter( $names, function ( $n ) use ( $qt ) { return ! array_diff( $qt, dirs_fz_tokens( $n ) ); } ) );
		if ( $full ) {
			$out[ $ri ] = $full;
		}
	}
	return $out;
}

/* ---------- 3. Typo-forgiving venue names ---------- */

/** Every word the matcher knows (venue names, towns, counties, outward codes, types, lake names, common search words). Cached per index version. */
function dirs_sp_vocab() {
	return dirs_sp_vdata()['t'];
}
/**
 * The cached word tables (once per request): t = known words, n = venue-name word => rows, nl / tl = those words by
 * first and by second letter (so a close-spelling check skips most words), an = area names normalised, lw = lake
 * word => lake entries, ll = lake words by first letter.
 */
function dirs_sp_vdata() {
	static $mem = null;
	$idx = dirs_search_index();
	if ( null !== $mem && $mem['v'] === $idx['v'] ) {
		return $mem;
	}
	$fc = dirs_fc_get( 'spv', $idx['v'] . 'k5' );
	if ( $fc && ( $fc['v'] ?? '' ) === $idx['v'] && 5 === ( $fc['k'] ?? 0 ) ) {
		return $mem = $fc;
	}
	$c = get_transient( 'dirs_sp_vocab' );
	if ( ! is_array( $c ) || ( $c['v'] ?? '' ) !== $idx['v'] || 5 !== ( $c['k'] ?? 0 ) ) {
		$set = array();
		$add = function ( $s ) use ( &$set ) {
			foreach ( dirs_fz_tokens( $s, true ) as $w ) {
				$set[ $w ] = 1;
			}
		};
		$np = array(); // venue-name word => row indices (typo matching)
		foreach ( $idx['r'] as $ri => $row ) {
			foreach ( dirs_fz_tokens( $row[1] ) as $w ) {
				$np[ $w ][] = $ri;
			}
			$add( $row[1] );
			$add( $row[2] );
			if ( '' !== $row[4] ) {
				$set[ strtolower( $row[4] ) ] = 1;
			}
		}
		array_map( $add, $idx['c'] );
		array_map( $add, $idx['t'] );
		foreach ( $idx['l'] ?? array() as $e ) {
			$add( $e[1] );
		}
		foreach ( $idx['a'] ?? array() as $a ) {
			$add( $a[0] );
		}
		foreach ( dirs_types() + dirs_kind_tuples() as $t ) {
			$add( $t[0] . ' ' . $t[2] );
		}
		$add( implode( ' ', (array) dirs_cfg( 'search.vocab', array() ) ) . ' ' . implode( ' ', array_keys( (array) dirs_cfg( 'search.intent', array() ) ) ) . ' near me cheap ' . dirs_n( 'one' ) . ' ' . dirs_n( 'many' ) );
		$by = function ( $words ) {
			$o = array( array(), array() );
			foreach ( $words as $w ) {
				$w = (string) $w;
				if ( isset( $w[1] ) ) {
					$o[0][ $w[0] ][] = $w;
					$o[1][ $w[1] ][] = $w;
				}
			}
			return $o;
		};
		$an = array();
		foreach ( $idx['a'] ?? array() as $i => $a ) {
			$an[ $i ] = implode( ' ', dirs_fz_tokens( $a[0], true ) );
		}
		$lw = array();
		$ll = array();
		foreach ( $idx['l'] ?? array() as $i => $e ) {
			foreach ( array_unique( explode( ' ', (string) $e[2] ) ) as $w ) {
				if ( '' !== $w ) {
					$lw[ $w ][] = $i;
					$ll[ $w[0] ][ $w ] = 1;
				}
			}
		}
		$c = array( 'v' => $idx['v'], 'k' => 5, 't' => $set, 'n' => $np, 'nl' => $by( array_keys( $np ) ), 'tl' => $by( array_keys( $set ) ), 'an' => $an, 'lw' => $lw, 'll' => array_map( 'array_keys', $ll ), 'rn' => array_map( function ( $row ) { return ' ' . dirs_fz_norm( $row[1] ) . ' '; }, $idx['r'] ) );
		set_transient( 'dirs_sp_vocab', $c, DAY_IN_SECONDS );
	}
	dirs_fc_put( 'spv', $idx['v'] . 'k5', $c );
	return $mem = $c;
}
/** Venue-name word => row indices (loaded with dirs_sp_vocab()). */
function dirs_sp_name_postings() {
	return dirs_sp_vdata()['n'];
}
/** Words from a dirs_sp_vdata() letter table that could be close to $t (same first or second letter). */
function dirs_sp_cands( $tab, $t ) {
	if ( ! isset( $t[1] ) ) {
		return array();
	}
	return array_unique( array_merge( $tab[0][ $t[0] ] ?? array(), $tab[1][ $t[1] ] ?? array() ) );
}
/** Cheap pre-check before the edit distance: similar length and the same first or second letter. */
function dirs_sp_near( $t, $w ) {
	return abs( strlen( $t ) - strlen( $w ) ) <= 2 && isset( $w[1] ) && ( $t[0] === $w[0] || $t[1] === $w[1] );
}

/**
 * Close spellings of venue names: array( array( post ID => score ), corrected query or '' ).
 * Each unknown word must be close (dirs_fz_sim >= 0.6) to a word in the venue name; every known word must be in the
 * venue's name or town. A correction that is a county or town name adds no venues (the no-results page offers it).
 */
function dirs_sp_typo_match( $q ) {
	$none = array( array(), '' );
	$qt   = dirs_fz_tokens( $q );
	if ( ! $qt || count( $qt ) > 5 ) {
		return $none;
	}
	$V   = dirs_sp_vocab();
	$unk = array_values( array_unique( array_filter( $qt, function ( $t ) use ( $V ) { return ! isset( $V[ $t ] ); } ) ) );
	if ( ! $unk ) {
		return $none; // every word is known: the normal search handles it
	}
	foreach ( $unk as $t ) {
		if ( strlen( $t ) < 4 || preg_match( '/\d/', $t ) ) {
			return $none;
		}
	}
	$VD   = dirs_sp_vdata();
	$NP   = $VD['n'];
	$idx  = dirs_search_index();
	$cand = null;
	$bestw = array();
	foreach ( $unk as $t ) {
		$hit = array(); // row => [sim, word]
		foreach ( dirs_sp_cands( $VD['nl'], $t ) as $w ) {
			if ( ! dirs_sp_near( $t, $w ) ) {
				continue;
			}
			$s = dirs_fz_sim( $t, $w );
			if ( $s < 0.6 ) {
				continue;
			}
			foreach ( $NP[ $w ] as $ri ) {
				if ( ! isset( $hit[ $ri ] ) || $s > $hit[ $ri ][0] ) {
					$hit[ $ri ] = array( $s, $w );
				}
			}
		}
		$bestw[ $t ] = $hit;
		$cand        = null === $cand ? array_keys( $hit ) : array_values( array_intersect( $cand, array_keys( $hit ) ) );
		if ( ! $cand ) {
			return $none;
		}
	}
	$known = array_values( array_diff( $qt, $unk ) );
	$score = array();
	foreach ( $cand as $ri ) {
		$row = $idx['r'][ $ri ];
		$vt  = array_flip( array_merge( dirs_fz_tokens( $row[1] ), dirs_fz_tokens( $row[2] ) ) );
		$sum = 0.0;
		foreach ( $known as $t ) {
			if ( ! isset( $vt[ $t ] ) ) {
				continue 2;
			}
			$sum += 1;
		}
		foreach ( $unk as $t ) {
			$sum += $bestw[ $t ][ $ri ][0];
		}
		$score[ $ri ] = round( $sum / count( $qt ), 3 );
	}
	if ( ! $score ) {
		return $none;
	}
	arsort( $score );
	$top = reset( $score );
	$out = array();
	$fix = array();
	foreach ( $score as $ri => $sc ) {
		if ( $sc < $top - 0.08 || count( $out ) >= 3 ) {
			break;
		}
		$out[ (int) $idx['r'][ $ri ][0] ] = $sc;
		foreach ( $unk as $t ) {
			$fix[ $t ] = $fix[ $t ] ?? $bestw[ $t ][ $ri ][1];
		}
	}
	$fixq = implode( ' ', array_map( function ( $t ) use ( $fix ) { return $fix[ $t ] ?? $t; }, $qt ) );
	if ( dirs_sp_area_match( $fixq, false, 1 ) && 1 === dirs_sp_area_match( $fixq, false, 1 )[0][1] ) {
		return $none; // "essexx" -> Essex: a place, not a venue name
	}
	return array( $out, $fixq );
}

/** Spelling correction for any query (no-results page): each unknown word -> the closest known word; '' when nothing changes. */
function dirs_sp_spell( $q ) {
	$qt = dirs_fz_tokens( $q, true );
	if ( ! $qt || count( $qt ) > 6 ) {
		return '';
	}
	$V   = dirs_sp_vocab();
	$out = array();
	$chg = false;
	foreach ( $qt as $t ) {
		if ( isset( $V[ $t ] ) || strlen( $t ) < 4 || preg_match( '/\d/', $t ) ) {
			$out[] = $t;
			continue;
		}
		$best = 0.0;
		$bw   = '';
		foreach ( dirs_sp_cands( dirs_sp_vdata()['tl'], $t ) as $w ) {
			$w = (string) $w;
			if ( ! dirs_sp_near( $t, $w ) ) {
				continue;
			}
			$s = dirs_fz_sim( $t, $w );
			if ( $s > $best || ( $s === $best && '' !== $bw && strlen( $w ) < strlen( $bw ) ) ) {
				$best = $s;
				$bw   = $w;
			}
		}
		if ( $best >= 0.6 ) {
			$out[] = $bw;
			$chg   = true;
		} else {
			$out[] = $t;
		}
	}
	return $chg ? implode( ' ', $out ) : '';
}

/**
 * Search synonyms (search only; no labels change): these whole queries also find every listing of a type.
 * Config search.synonyms: phrase => type key, e.g. 'seaside golf' => 'links'. Stored here as phrase => type label.
 */
function dirs_sp_synonyms() {
	$o = array();
	foreach ( (array) dirs_cfg( 'search.synonyms', array() ) as $ph => $tk ) {
		if ( isset( dirs_types()[ $tk ] ) ) {
			$o[ implode( ' ', dirs_fz_tokens( $ph, true ) ) ] = (string) dirs_types()[ $tk ][0];
		}
	}
	return $o;
}
/** Venue IDs for a synonym query (from the cached index: no extra database query), else empty. */
function dirs_sp_synonym_ids( $kw ) {
	$type = dirs_sp_synonyms()[ implode( ' ', dirs_fz_tokens( $kw, true ) ) ] ?? '';
	if ( '' === $type ) {
		return array();
	}
	$idx = dirs_search_index();
	$ti  = array_search( $type, $idx['t'], true );
	if ( false === $ti ) {
		return array();
	}
	$ids = array();
	foreach ( $idx['r'] as $row ) {
		if ( $row[5] === $ti ) {
			$ids[ (int) $row[0] ] = 1;
		}
	}
	return $ids;
}

/** Extra venues for a keyword search: lake-name, typo and synonym matches (memoised per request). */
function dirs_kw_extra( $kw ) {
	static $memo = array();
	$kw = trim( preg_replace( '/\s+/', ' ', (string) $kw ) );
	if ( isset( $memo[ $kw ] ) ) {
		return $memo[ $kw ];
	}
	$r = array( 'lake' => array(), 'typo' => array(), 'fix' => '', 'syn' => array() );
	if ( '' !== $kw && mb_strlen( $kw ) <= 60 && ! dirs_pc_parse( $kw ) ) {
		$r['syn'] = dirs_sp_synonym_ids( $kw );
		$idx      = dirs_search_index();
		foreach ( dirs_sp_lake_match( $kw ) as $ri => $names ) {
			$r['lake'][ (int) $idx['r'][ $ri ][0] ] = $names;
		}
		if ( ! $r['syn'] ) { // a synonym is not a misspelling ("game" is not "gate")
			list( $r['typo'], $r['fix'] ) = dirs_sp_typo_match( $kw );
		}
	}
	return $memo[ $kw ] = $r;
}
function dirs_kw_extra_ids( $kw ) {
	$x = dirs_kw_extra( $kw );
	return array_values( array_unique( array_merge( array_keys( $x['lake'] ), array_keys( $x['typo'] ), array_keys( $x['syn'] ) ) ) );
}

/* GeoDirectory keyword search: OR the lake / typo venues into the keyword clause (filters, radius and status still apply). */
add_filter( 'geodir_search_better_search_terms_parts', function ( $terms, $s ) {
	if ( is_admin() || ! isset( $_GET['geodir_search'] ) ) {
		return $terms;
	}
	$ids = dirs_kw_extra_ids( get_search_query( false ) );
	if ( $ids ) {
		global $wpdb;
		$terms .= " OR {$wpdb->posts}.ID IN (" . implode( ',', array_map( 'intval', $ids ) ) . ') ';
	}
	return $terms;
}, 10, 2 );

/** Result card note: "Has a lake called Oxlease Lake". */
function dirs_sp_lake_note( $pid, $c ) {
	if ( empty( $c['search'] ) || '' === (string) ( $c['kw'] ?? '' ) ) { // cards on venue / location pages have no search context
		return '';
	}
	$names = dirs_kw_extra( $c['kw'] )['lake'][ (int) $pid ] ?? array();
	if ( ! $names ) {
		return '';
	}
	$names = array_slice( $names, 0, 2 );
	$su = (array) dirs_cfg( 'nouns.subunit', array( 'part', 'parts' ) );
	return '<p class="ds-lakehit">' . dirs_icon( 'pin' ) . '<span>' . ( 1 === count( $names ) ? 'Has a ' . esc_html( $su[0] ) . ' called ' : 'Has ' . esc_html( $su[1] ) . ' called ' ) . '<b>' . implode( '</b> and <b>', array_map( 'esc_html', $names ) ) . '</b></span></p>';
}

/** Above the results: place typo note, synonym note, or venue-name close spellings. */
function dirs_sp_fix_note( $c ) {
	if ( 1 !== (int) ( $c['paged'] ?? 1 ) ) {
		return '';
	}
	if ( ! empty( $GLOBALS['dirs_near_fix'] ) ) { // 0.3.4: a close spelling typed in the location box ("Enniskilen")
		$nf = $GLOBALS['dirs_near_fix'];
		return '<p class="ds-fixq ds-nearfix">Closest match to “' . esc_html( $nf['from'] ) . '”: showing ' . esc_html( dirs_n( 'many' ) ) . ' near <b>' . esc_html( $nf['to'] . ( '' !== (string) $nf['where'] ? ', ' . $nf['where'] : '' ) ) . '</b>.</p>';
	}
	if ( ! empty( $GLOBALS['dirs_near_also'] ) ) { // 0.3.5: "Holywood" = the town; name the villages and keep the county hint
		$na  = $GLOBALS['dirs_near_also'];
		$oth = array();
		foreach ( $na['also'] as $o ) {
			$oth[] = '<a href="' . esc_url( dirs_near_opt_url( $o, dirs_near_keep_args() ) ) . '">' . esc_html( $o[0] . ', ' . $o[1] ) . '</a>';
		}
		return '<p class="ds-fixq ds-nearalso">Showing ' . esc_html( dirs_n( 'many' ) ) . ' near <b>' . esc_html( $na['label'] . ( '' !== $na['where'] ? ', ' . $na['where'] : '' ) ) . '</b>. Also called ' . esc_html( $na['label'] ) . ': ' . implode( '; ', $oth ) . ' (or add the county, for example “' . esc_html( $na['label'] . ', ' . explode( ', ', $na['also'][0][1] )[0] ) . '”).</p>';
	}
	$ix = $GLOBALS['dirs_intent'] ?? null;
	if ( ! empty( $ix['place_fix'] ) ) {
		$from = $ix['place_fix']['from'];
		$to   = $ix['place_fix']['to'];
		if ( dirs_fz_norm( $from ) !== dirs_fz_norm( $to ) ) {
			return '<p class="ds-fixq">Showing results for <b>' . esc_html( $to ) . '</b> (from “' . esc_html( $from ) . '”).</p>';
		}
	}
	if ( empty( $c['search'] ) || '' === (string) ( $c['kw'] ?? '' ) ) {
		return '';
	}
	$x = dirs_kw_extra( $c['kw'] );
	if ( $x['syn'] ) {
		$type = dirs_sp_synonyms()[ implode( ' ', dirs_fz_tokens( $c['kw'], true ) ) ] ?? '';
		foreach ( dirs_types() as $k => $t ) {
			if ( $t[0] === $type ) {
				return '<p class="ds-fixq">Including all ' . esc_html( number_format_i18n( count( $x['syn'] ) ) ) . ' <a href="' . esc_url( dirs_places_url( array( 'type' => $k ) ) ) . '">' . esc_html( $t[2] ) . '</a> for “' . esc_html( $c['kw'] ) . '”.</p>';
			}
		}
	}
	if ( ! $x['typo'] || '' === $x['fix'] || dirs_fz_norm( $x['fix'] ) === dirs_fz_norm( $c['kw'] ) ) {
		return '';
	}
	return '<p class="ds-fixq">Including close spellings of “' . esc_html( $c['kw'] ) . '”, such as <a href="' . esc_url( add_query_arg( array( 'geodir_search' => 1, 'stype' => 'gd_place', 's' => rawurlencode( $x['fix'] ) ), dirs_search_url() ) ) . '">' . esc_html( $x['fix'] ) . '</a>.</p>';
}

/* ---------- 6. Areas (towns and counties) ---------- */

/** Areas named by the query: list of [area entry, score], best first. */
function dirs_sp_area_match( $q, $suggest = false, $max = 3 ) {
	static $memo = array();
	$mk = $q . '|' . (int) $suggest . '|' . $max;
	if ( isset( $memo[ $mk ] ) ) {
		return $memo[ $mk ];
	}
	return $memo[ $mk ] = dirs_sp_area_match_run( $q, $suggest, $max );
}
function dirs_sp_area_match_run( $q, $suggest, $max ) {
	$idx = dirs_search_index();
	$n   = implode( ' ', dirs_fz_tokens( $q, true ) );
	if ( strlen( $n ) < 3 || empty( $idx['a'] ) ) {
		return array();
	}
	$AN  = dirs_sp_vdata()['an'];
	$ln  = strlen( $n );
	$out = array();
	foreach ( $idx['a'] as $i => $a ) {
		$an = $AN[ $i ] ?? implode( ' ', dirs_fz_tokens( $a[0], true ) );
		if ( '' === $an ) {
			continue;
		}
		$s  = 0;
		if ( $an === $n ) {
			$s = 1;
		} elseif ( $suggest && $ln >= 4 && strlen( $an ) > $ln && 0 === strncmp( $an, $n, $ln ) ) {
			$s = 0.9;
		} elseif ( $ln >= 5 && ( $an[0] === $n[0] || ( isset( $an[1], $n[1] ) && $an[1] === $n[1] ) ) && dirs_fz_osa( $n, $an, $ln >= 7 ? 2 : 1 ) <= ( $ln >= 7 ? 2 : 1 ) ) {
			$s = 0.8;
		}
		if ( $s ) {
			$out[] = array( $a, $s );
		}
	}
	if ( array_filter( $out, function ( $x ) { return 1 === $x[1]; } ) ) {
		$out = array_filter( $out, function ( $x ) { return 1 === $x[1]; } );
	}
	usort( $out, function ( $x, $y ) {
		return $y[1] <=> $x[1] ?: ( dirs_sp_area_rank( $x[0] ) <=> dirs_sp_area_rank( $y[0] ) ?: $y[0][3] <=> $x[0][3] ); // 1.5.55: country, county, town, place
	} );
	return array_slice( array_values( $out ), 0, $max );
}

/**
 * Results page, page 1: a card for a country, county or town page whose name is the whole query ("Kent", "Witney", "Wales"),
 * after any club card. 1.5.55: places without a page ("Bangor") get a card that searches within 25 miles of them, with the
 * nation named, so the two Bangors (Gwynedd, Wales and County Down, Northern Ireland) stay apart. $args ride along on those.
 */
function dirs_sp_area_cards( $kw, $args = array(), $skip = '' ) {
	$hits = array_filter( dirs_sp_area_match( $kw, false, 3 ), function ( $x ) { return 1 === $x[1]; } );
	if ( ! $hits ) {
		$amb = dirs_sp_area_ambig();
		foreach ( dirs_fz_tokens( $kw, true ) as $t ) {
			foreach ( $amb[ $t ] ?? array() as $a ) {
				$hits[] = array( $a, 1 );
			}
		}
	}
	if ( ! $hits ) { // 1.5.57: unique or ambiguous close spellings ("Enniskilen", "Bangorr")
		$a = dirs_sp_area_resolve( implode( ' ', dirs_fz_tokens( $kw, true ) ) );
		if ( $a ) {
			$hits[] = array( $a, 0.8 );
		} elseif ( ! empty( $GLOBALS['dirs_area_fuzzy_ambig'] ) ) {
			foreach ( $GLOBALS['dirs_area_fuzzy_ambig'] as $row ) {
				$hits[] = array( $row, 0.8 );
			}
		}
	}
	if ( ! $hits ) {
		return '';
	}
	$li = '';
	foreach ( $hits as $h ) {
		$a     = $h[0];
		$where = dirs_sp_area_where( $a );
		$name  = $a[8] ?? $a[0];
		if ( '' !== $skip && $skip === dirs_sp_area_url( $a ) ) {
			continue; // the page already shows this place's search
		}
		if ( 3 === (int) $a[4] ) {
			$title = $name . ( '' !== $where ? ', ' . $where : '' ) . ( ': ' . dirs_n( 'many' ) . ' within ' ) . dirs_miles_n( (int) $a[3] ?: 25 );
			$sub   = 'Search within ' . dirs_miles_n( (int) $a[3] ?: 25 ) . ' of ' . $name . ( '' !== $where ? ' (' . $where . ')' : '' );
			$cta   = 'Search here ›';
		} else {
			$title = $name . ': ' . strtolower( dirs_sp_area_kind( $a ) ) . ' page with ' . ( 1 === (int) $a[3] ? ( 'its 1 ' . dirs_n( 'one' ) ) : 'all ' . number_format_i18n( $a[3] ) . ( ' ' . dirs_n( 'many' ) ) );
			$sub   = 2 === (int) $a[4] ? ( 'Every ' . dirs_n( 'one' ) . ' in ' ) . $name . ', UK, by ' . dirs_area_word( $a[5], false ) . ', with a map'
				: ( 1 === (int) $a[4] ? $name . ', ' . $where . ( ': ' . dirs_n( 'many' ) . ', map and nearby towns' ) : ( 'Every ' . dirs_n( 'one' ) . ' in ' ) . $name . ( 'England' !== $a[5] ? ', ' . $a[5] : '' ) . ', by town, with a map' );
			$cta   = 'View area ›';
		}
		$li .= sprintf(
			'<li class="ds-row ds-clubhit ds-areahit"><div class="ds-rh"><span class="ds-ticon" aria-hidden="true">%1$s</span><div class="ds-tt"><div class="ds-top"><h2><a class="ds-rlink" href="%2$s">%3$s</a></h2></div><p class="ds-rloc">%4$s</p></div></div><div class="ds-tags"><span class="ds-chip g">Area</span></div><div class="ds-rf"><span class="ds-vlink" aria-hidden="true">%5$s</span></div></li>',
			dirs_icon( 'pin' ),
			esc_url( 3 === (int) $a[4] ? dirs_sp_area_url( $a, $args ) : dirs_sp_area_url( $a ) ),
			esc_html( $title ),
			esc_html( $sub ),
			esc_html( $cta )
		);
	}
	if ( '' === $li ) {
		return '';
	}
	return '<section class="ds-clubhits ds-areahits" aria-label="Matching ' . ( count( $hits ) > 1 ? 'places' : 'place' ) . '"><ul class="ds-list">' . $li . '</ul></section>';
}

/* ---------- 5. No-results helpers ---------- */

/** Nearest venues to a point (no filters): rows [ID, title, city, county, miles]. */
function dirs_sp_nearest( $lat, $lon, $n = 4 ) {
	global $wpdb;
	$J = dirs_join();
	return $wpdb->get_results( $wpdb->prepare( "SELECT p.ID, p.post_title, d.city, d.county, ( 3958.8 * 2 * ASIN( SQRT( POWER( SIN( RADIANS( d.latitude - %f ) / 2 ), 2 ) + COS( RADIANS( %f ) ) * COS( RADIANS( d.latitude ) ) * POWER( SIN( RADIANS( d.longitude - %f ) / 2 ), 2 ) ) ) ) AS mi FROM $J WHERE d.latitude <> '' AND d.longitude <> '' ORDER BY mi ASC LIMIT %d", $lat, $lat, $lon, $n ), ARRAY_A );
}

/** Most viewed venues in the last 60 days (visitor statistics), topped up with recently updated venues; cached 12 hours. */
function dirs_sp_popular( $n = 4 ) {
	$c = get_transient( 'dirs_sp_popular' );
	if ( is_array( $c ) ) {
		return array_slice( $c, 0, $n );
	}
	global $wpdb;
	$J   = dirs_join();
	$ids = array();
	$vt  = $wpdb->prefix . 'independent_analytics_views';
	$rt  = $wpdb->prefix . 'independent_analytics_resources';
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $vt ) ) === $vt ) {
		$ids = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT r.singular_id FROM $vt v JOIN $rt r ON r.id = v.resource_id JOIN {$wpdb->posts} p ON p.ID = r.singular_id AND p.post_type = 'gd_place' AND p.post_status = 'publish' WHERE v.viewed_at >= %s GROUP BY r.singular_id ORDER BY COUNT(*) DESC LIMIT 8", gmdate( 'Y-m-d H:i:s', time() - 60 * DAY_IN_SECONDS ) ) ) );
	}
	if ( count( $ids ) < 8 ) {
		$more = array_map( 'intval', (array) $wpdb->get_col( "SELECT p.ID FROM $J ORDER BY p.post_modified DESC LIMIT 12" ) );
		$ids  = array_slice( array_values( array_unique( array_merge( $ids, $more ) ) ), 0, 8 );
	}
	$rows = array();
	if ( $ids ) {
		$by = array();
		foreach ( $wpdb->get_results( "SELECT p.ID, p.post_title, d.city, d.county FROM $J WHERE p.ID IN (" . implode( ',', $ids ) . ')', ARRAY_A ) as $r ) {
			$by[ (int) $r['ID'] ] = $r;
		}
		foreach ( $ids as $id ) {
			if ( isset( $by[ $id ] ) ) {
				$rows[] = $by[ $id ];
			}
		}
	}
	set_transient( 'dirs_sp_popular', $rows, 12 * HOUR_IN_SECONDS );
	return array_slice( $rows, 0, $n );
}

/** Empty results: never a dead end. */
function dirs_sp_no_results( $kw, $c = null ) {
	$kw   = trim( (string) $kw );
	$im   = DIRS_URI . '/assets/img/';
	$secs = '';
	$ambig = ! empty( $GLOBALS['dirs_intent']['ambig_only'] );
	$surl = function ( $s ) { return add_query_arg( array( 'geodir_search' => 1, 'stype' => 'gd_place', 's' => rawurlencode( $s ) ), dirs_search_url() ); };
	$li   = function ( $url, $name, $meta ) { return '<li><a href="' . esc_url( $url ) . '">' . esc_html( $name ) . '</a>' . ( '' !== $meta ? ' <span>' . esc_html( $meta ) . '</span>' : '' ) . '</li>'; };
	if ( '' !== $kw && ! $ambig ) {
		$fix = dirs_sp_spell( $kw );
		if ( '' !== $fix ) {
			$secs .= '<p class="ds-dymq">Did you mean <a href="' . esc_url( $surl( $fix ) ) . '">' . esc_html( $fix ) . '</a>?</p>';
		}
		$secs .= str_replace( '<h2>Did you mean…?</h2>', ( '<h2>' . dirs_n( 'Many' ) . ' with a similar name</h2>' ), dirs_did_you_mean( $kw ) );
		$areas = dirs_sp_area_match( $kw, false, 3 );
		if ( ! $areas && '' !== $fix ) {
			$areas = dirs_sp_area_match( $fix, false, 3 );
		}
		if ( ! $areas ) {
			foreach ( dirs_fz_tokens( $kw ) as $t ) {
				if ( strlen( $t ) >= 4 ) {
					$areas = array_merge( $areas, dirs_sp_area_match( $t, false, 2 ) );
				}
			}
			$areas = array_slice( $areas, 0, 3 );
		}
		if ( $areas ) {
			$l = '';
			foreach ( $areas as $a ) {
				$a  = $a[0];
				$w  = dirs_sp_area_where( $a ); // 1.5.55: every nation; places without a page search within 25 miles
				$l .= $li( dirs_sp_area_url( $a ), $a[8] ?? $a[0], 3 === (int) $a[4] ? 'Within ' . dirs_miles_n( (int) $a[3] ?: 25 ) . ( '' !== $w ? ' · ' . $w : '' ) : dirs_sp_area_kind( $a ) . ( '' !== $w ? ' in ' . $w : '' ) . ' · ' . dirs_venues( $a[3] ) );
			}
			$secs .= '<div class="ds-dym"><h2>Places with a similar name</h2><ul>' . $l . '</ul></div>';
		}
	}
	$loc = $c && ! empty( $c['loc'] );
	$vs  = $loc ? dirs_sp_nearest( $c['lat'], $c['lon'], 4 ) : dirs_sp_popular( 4 );
	if ( $vs ) {
		$l = '';
		foreach ( $vs as $r ) {
			$meta = implode( ', ', array_filter( array( $r['city'], $r['county'] ) ) );
			if ( $loc ) {
				$meta = dirs_miles_away( (float) $r['mi'] ) . ( '' !== $meta ? ' · ' . $meta : '' );
			}
			$l .= $li( get_permalink( $r['ID'] ), html_entity_decode( $r['post_title'], ENT_QUOTES ), $meta );
		}
		$h = $loc ? ( '' !== ( $c['near'] ?? '' ) ? ( 'Nearest ' . dirs_n( 'many' ) . ' to ' ) . $c['near'] : ( 'Nearest ' . dirs_n( 'many' ) . ' to you' ) ) : ( 'Popular ' . dirs_n( 'many' ) );
		$secs .= '<div class="ds-dym"><h2>' . esc_html( $h ) . '</h2><ul>' . $l . '</ul></div>';
	}
	$links = array();
	if ( $c && ! empty( $c['f'] ) && array_intersect( array_keys( $c['f'] ), dirs_filter_keys() ) ) {
		$links[] = '<a class="ds-btn green" href="' . esc_url( dirs_listing_url( array_fill_keys( dirs_filter_keys(), null ) ) ) . '">Clear filters</a>';
	}
	if ( $loc && isset( $c['dist'] ) && $c['dist'] < 50 ) {
		$links[] = '<a class="ds-btn" href="' . esc_url( dirs_listing_url( array( 'dist' => 50 ) ) ) . '">Search within 50 miles</a>';
	}
	$links[] = '<a class="ds-btn" href="' . esc_url( dirs_places_url() ) . ( '">See all ' . dirs_n( 'many' ) . '</a>' );
	$nat = array(); // 1.5.55: browse by area in all four nations
	foreach ( dirs_countries() as $slug => $name ) {
		if ( dirs_country_counts()[ $name ] ?? 0 ) {
			$nat[] = '<a href="' . esc_url( dirs_country_url( $name ) ) . '">' . esc_html( $name ) . '</a>';
		}
	}
	$empty_h = $ambig ? ( 'Pick one of the places above to see its ' . dirs_n( 'many' ) . '.' ) : (string) dirs_cfg( 'copy.no_results', 'Nothing found. Try a different spelling or widen your filters.' );
	return '<div class="ds-empty ds-nores">'
		. ( is_readable( DIRS_DIR . '/assets/img/mascot-noresults.svg' ) ? '<img class="ds-mascot" src="' . esc_url( $im . 'mascot-noresults.svg' ) . '" width="200" height="200" alt="' . esc_attr( dirs_img_alt( 'mascot_nr' ) ) . '" decoding="async">' : '' )
		. '<div class="ds-nores-t"><p class="ds-nores-h">' . esc_html( $empty_h ) . '</p>'
		. $secs
		. '<p class="ds-nores-links">' . implode( ' ', $links ) . '</p>'
		. ( $nat ? '<p class="ds-nores-nat">Browse by county or council area: ' . implode( ' · ', $nat ) . '</p>' : '' ) . '</div></div>';
}

/* ---------- 4. Quick filter chips ---------- */

/** Quick filter chips from config search.chips ($c = listing context; null = plain links to the listings page). */
function dirs_quick_chips( $c = null ) {
	$f = $c ? ( $c['f'] ?? array() ) : array();
	$h = '';
	foreach ( (array) dirs_cfg( 'search.chips', array() ) as $x ) {
		$args = dirs_filter_args( dirs_parse_filters( (array) $x[1] ) );
		$on   = $args && ! array_diff_assoc( $args, dirs_filter_args( $f ) );
		if ( $c ) {
			$url = dirs_listing_url( $on ? array_fill_keys( array_keys( $args ), null ) : $args );
		} else {
			$url = dirs_args_url( $args ); // 0.3.0: one kind = its own page
		}
		$h .= '<a class="ds-qchip' . ( $on ? ' on' : '' ) . '" href="' . esc_url( $url ) . '"' . ( $on ? ' aria-current="true"' : '' ) . '><span>' . esc_html( $x[0] ) . '</span>' . ( $on ? '<span class="ds-sr"> (on, select to turn off)</span><span class="x" aria-hidden="true">✓</span>' : '' ) . '</a>';
	}
	return '' !== $h ? '<nav class="ds-qchips" aria-label="Quick filters">' . $h . '</nav>' : '';
}

/* ---------- 7. Query intent: "links golf near leeds", "cheap golf in kent", "golf with buggy hire" ---------- */

/**
 * Typed words, as normalised phrases (dirs_fz_norm) => array( kind, value ).
 * Kinds: fill (dropped), nm (near me), f (a filter: value = array( filter key, option )).
 * Phrases come from directory-config.php search.filler / search.intent; the same table goes to assets/js/search.js
 * (DIRSS.intent) for the suggestion row, so PHP and JS never disagree.
 */
function dirs_sp_intent_words() {
	static $w = null;
	if ( null !== $w ) {
		return $w;
	}
	$w = array();
	foreach ( array_merge( array( 'where', 'to', 'for', 'with', 'in', 'near', 'around', 'at', 'a', 'an', 'the', 'and', 'of', 'on', 'some', 'any', 'or', 'best', 'good', 'top', 'uk', 'places', 'place' ), (array) dirs_cfg( 'search.filler', array() ), array( (string) dirs_cfg( 'nouns.one', 'listing' ), (string) dirs_cfg( 'nouns.many', 'listings' ) ) ) as $p ) {
		$w[ dirs_fz_norm( $p ) ] = array( 'fill', '' );
	}
	// 0.1.1 (carp 1.5.50 'ign'): words with no verified field to filter on ("junior", "society"). Dropped, never guessed:
	// "junior golf leeds" runs the Leeds search; a query of only such words stays a plain text search.
	foreach ( (array) dirs_cfg( 'search.ignore', array() ) as $p ) {
		$w[ dirs_fz_norm( $p ) ] = array( 'ign', '' );
	}
	foreach ( array( 'near me', 'nearby', 'near by', 'close to me', 'close by', 'around me', 'local' ) as $p ) {
		$w[ $p ] = array( 'nm', '' );
	}
	$defs = dirs_filter_defs();
	foreach ( (array) dirs_cfg( 'search.intent', array() ) as $p => $x ) {
		if ( isset( $defs[ $x[0] ] ) ) {
			$w[ dirs_fz_norm( $p ) ] = array( 'f', array( (string) $x[0], (string) $x[1] ) );
		}
	}
	return $w;
}
/**
 * The intent table for assets/js/search.js (DIRSS.iw): phrase => array( kind, value, label ).
 * kind: fill, nm (near me), ty (a type: label = plural type name, used as the noun), q (a qualifier phrase).
 */
function dirs_sp_intent_js() {
	$o = array();
	foreach ( dirs_sp_intent_words() as $p => $x ) {
		if ( 'f' !== $x[0] ) {
			$o[ $p ] = array( 'ign' === $x[0] ? 'fill' : $x[0], '', '' ); // the suggestion row drops ignored words like filler
			continue;
		}
		list( $fk, $fv ) = $x[1];
		$d = dirs_filter_defs()[ $fk ] ?? array();
		$set = 'category' === ( $d['rule'] ?? '' ) ? dirs_cat_set( $fk ) : array();
		if ( 'kinds' === ( $d['set'] ?? '' ) && '' !== dirs_kinds_phrase( explode( ',', $fv ) ) ) {
			$o[ $p ] = array( 'ty', $fv, dirs_ucfirst( dirs_kinds_phrase( explode( ',', $fv ) ) ) ); // 0.3.0: "Driving ranges near Leeds"
		} elseif ( isset( $set[ $fv ] ) ) {
			$o[ $p ] = array( 'ty', $fv, dirs_ucfirst( (string) $set[ $fv ][2] ) );
		} else {
			$q = dirs_filter_qual( $fk, $fv );
			$o[ $p ] = array( 'q', $fk . ':' . $fv, '' !== $q ? $q : 'with ' . strtolower( dirs_filter_chip( $fk, $fv ) ) );
		}
	}
	return $o;
}

/**
 * Area by normalised name: name => area row. 1.5.55: country first, then county, then the town page with most venues, then
 * a place without a page. dirs_sp_area_ambig() lists names that are towns / places in more than one nation ("Bangor").
 */
function dirs_sp_area_names() {
	static $m = null;
	if ( null !== $m ) {
		return $m;
	}
	$m   = array();
	$idx = dirs_search_index();
	$AN  = dirs_sp_vdata()['an'];
	foreach ( $idx['a'] ?? array() as $i => $a ) {
		$n = $AN[ $i ] ?? '';
		if ( '' === $n ) {
			continue;
		}
		if ( ! isset( $m[ $n ] ) || dirs_sp_area_rank( $a ) < dirs_sp_area_rank( $m[ $n ] ) || ( dirs_sp_area_rank( $a ) === dirs_sp_area_rank( $m[ $n ] ) && $a[3] > $m[ $n ][3] ) ) {
			$m[ $n ] = $a;
		}
	}
	return $m;
}
/** 1.5.55: normalised name => rows, for names that are a town or place (no county / country of that name) in more than one nation. */
function dirs_sp_area_ambig() {
	static $m = null;
	if ( null !== $m ) {
		return $m;
	}
	$all = array();
	$idx = dirs_search_index();
	$AN  = dirs_sp_vdata()['an'];
	foreach ( $idx['a'] ?? array() as $i => $a ) {
		if ( '' !== ( $AN[ $i ] ?? '' ) ) {
			$all[ $AN[ $i ] ][] = $a;
		}
	}
	$m = array();
	foreach ( $all as $n => $rows ) {
		$nations = array_unique( array_column( $rows, 5 ) );
		$top     = array_filter( $rows, function ( $a ) { return in_array( (int) $a[4], array( 0, 2 ), true ); } );
		if ( count( $nations ) > 1 && ! $top ) {
			$m[ $n ] = $rows;
		}
	}
	return $m;
}

/**
 * Split a typed query into place, filters and leftover words. Returns null when the query should stay a plain keyword
 * search: a single listing word, a town on its own ("witney"), a postcode on its own, a search synonym,
 * or a name search (the whole query is in a listing, group or sub-unit name).
 * Otherwise array( 'orig', 'kw', 'f' => GET filters, 'place' => array( type town|county|pc, label, lat, lon, area ) | null,
 * 'nm' => near me, 'only_fill' ).
 */

/**
 * 1.5.57: resolve a normalised place phrase to one area row.
 * Exact name first; else a unique high-confidence fuzzy hit (score >= 0.8).
 * Returns null when ambiguous (e.g. two Bangors). Sets $GLOBALS['dirs_area_fuzzy'] when corrected.
 */
function dirs_sp_area_resolve( $norm ) {
	$norm = trim( (string) $norm );
	if ( '' === $norm || strlen( $norm ) < 3 ) {
		return null;
	}
	$A = dirs_sp_area_names();
	// 1.5.59: bare NI county token always prefers the county hub row.
	$ni_short = dirs_sp_ni_short_counties();
	if ( isset( $ni_short[ $norm ] ) ) {
		$want = implode( ' ', dirs_fz_tokens( $ni_short[ $norm ], true ) );
		if ( isset( $A[ $want ] ) ) {
			$a = $A[ $want ];
			if ( $want !== $norm ) {
				$GLOBALS['dirs_area_fuzzy'] = array( $norm, $a[8] ?? $a[0] );
			}
			return $a;
		}
	}
	if ( isset( $A[ $norm ] ) ) {
		$a   = $A[ $norm ];
		$can = implode( ' ', dirs_fz_tokens( $a[8] ?? $a[0], true ) );
		if ( $can !== $norm ) {
			$GLOBALS['dirs_area_fuzzy'] = array( $norm, $a[8] ?? $a[0] );
		}
		return $a;
	}
	if ( strlen( $norm ) < 5 && false === strpos( $norm, ' ' ) ) {
		return null;
	}
	$hits = array_values( array_filter( dirs_sp_area_match( $norm, false, 6 ), function ( $x ) {
		return $x[1] >= 0.8;
	} ) );
	if ( ! $hits ) {
		return null;
	}
	// 0.3.15: a real place of exactly that name beats a close spelling of another town ("Haydock" is the St Helens village
	// next to Haydock Park Golf Club, not a typo for Baldock). OSM town, or a village with a venue within 10 miles; one
	// place only (a name that is several places is left alone, never guessed). Returned as a place row (kind 3, 25 miles).
	$g = dirs_sp_gazetteer_place( $norm );
	if ( $g ) {
		return $g;
	}
	// A name that is several real places ("Ashley", "Botley", "Brook"): no correction to another town either; the near
	// search gives its choice cards. Alternative names of the same place ("Belffast", "Breichin") still resolve.
	if ( dirs_sp_gazetteer_blocks( $norm, $hits[0][0] ) ) {
		return null;
	}
	$top  = $hits[0][1];
	$tops = array_values( array_filter( $hits, function ( $x ) use ( $top ) {
		return abs( $x[1] - $top ) < 0.01;
	} ) );
	// 0.3.15: among equal close spellings, the fewest edits wins ("Harogate": Harrogate, 1 edit, not Margate, 2).
	if ( $top < 1 && count( $tops ) > 1 ) {
		$ed = array();
		foreach ( $tops as $i => $h ) {
			$ed[ $i ] = dirs_fz_osa( $norm, implode( ' ', dirs_fz_tokens( $h[0][0], true ) ), 3 );
		}
		$min  = min( $ed );
		$tops = array_values( array_filter( $tops, function ( $i ) use ( $ed, $min ) { return $ed[ $i ] === $min; }, ARRAY_FILTER_USE_KEY ) );
	}
	$by = array();
	foreach ( $tops as $h ) {
		$a          = $h[0];
		$key        = ( $a[8] ?? $a[0] ) . '|' . $a[5] . '|' . (int) $a[4];
		$by[ $key ] = $a;
	}
	if ( 1 === count( $by ) ) {
		$a = reset( $by );
		$GLOBALS['dirs_area_fuzzy'] = array( $norm, $a[8] ?? $a[0] );
		return $a;
	}
	// 0.1.1: one name, one nation, two rows (a council area shown as "Edinburgh" and the town Edinburgh; Cardiff the
	// county and Cardiff the town): resolve exactly as typing that name correctly would, instead of giving up.
	// Names shared across nations (the two Bangors) stay ambiguous below.
	$shown = array_unique( array_map( function ( $a ) {
		return implode( ' ', dirs_fz_tokens( $a[0], true ) );
	}, array_values( $by ) ) );
	$nats  = array_unique( array_map( function ( $a ) {
		return (string) $a[5];
	}, array_values( $by ) ) );
	if ( 1 === count( $shown ) && 1 === count( $nats ) && isset( $A[ reset( $shown ) ] ) && ! isset( dirs_sp_area_ambig()[ reset( $shown ) ] ) ) {
		$a = $A[ reset( $shown ) ];
		$GLOBALS['dirs_area_fuzzy'] = array( $norm, $a[8] ?? $a[0] );
		return $a;
	}
	$names = array_unique( array_map( function ( $a ) {
		return implode( ' ', dirs_fz_tokens( $a[8] ?? $a[0], true ) );
	}, array_values( $by ) ) );
	if ( 1 === count( $names ) ) {
		$GLOBALS['dirs_area_fuzzy_ambig'] = array_values( $by );
		$GLOBALS['dirs_area_fuzzy']         = array( $norm, reset( $names ) );
	}
	return null;
}

/**
 * 0.3.15: an exact place name from the near table (inc/near.php: OSM towns and villages) as an area place row
 * [name, county, '', 25, 3, country, lat, lon], or null. Towns always; a village only with a venue within 10 miles.
 * Only one place of that name (after the near search's own merging), and never a corrected spelling.
 */
function dirs_sp_gazetteer_place( $norm ) {
	if ( ! function_exists( 'dirs_near_lookup' ) || ! function_exists( 'dirs_near_resolve' ) ) {
		return null;
	}
	$L = dirs_near_lookup( $norm );
	if ( ! $L['places'] || $L['areas'] ) {
		return null;
	}
	$r = dirs_near_resolve( $norm );
	if ( ! $r || 'point' !== $r['type'] || '' !== (string) $r['fix'] || ! empty( $r['also'] ) || ! empty( $r['multi'] ) || dirs_near_norm( (string) $r['label'] ) !== $norm ) {
		return null;
	}
	$p = null;
	foreach ( $L['places'] as $c ) {
		if ( abs( $c[4] - $r['lat'] ) < 1e-6 && abs( $c[5] - $r['lon'] ) < 1e-6 ) {
			$p = $c;
		}
	}
	if ( ! $p || ( $p[1] < 3 && ! dirs_near_has_listing( $p[4], $p[5], 10 ) ) ) {
		return null;
	}
	return array( (string) $p[0], (string) $p[2], '', 25, 3, (string) $p[3], (float) $p[4], (float) $p[5] );
}

/**
 * 0.3.15: is $norm the exact name of a real place (a town, or a village with a venue within 10 miles) that is not the
 * fuzzy area row $a (no place of $a's name within 10 miles of it)? Then a close spelling must not replace it.
 */
function dirs_sp_gazetteer_blocks( $norm, $a ) {
	if ( ! function_exists( 'dirs_near_lookup' ) ) {
		return false;
	}
	$L = dirs_near_lookup( $norm );
	if ( ! $L['places'] || $L['areas'] ) {
		return false;
	}
	$to = dirs_near_lookup( dirs_near_norm( (string) ( $a[8] ?? $a[0] ) ) )['places'];
	foreach ( $L['places'] as $p ) {
		if ( $p[1] < 3 && ! dirs_near_has_listing( $p[4], $p[5], 10 ) ) {
			continue;
		}
		$same = false;
		foreach ( $to as $t ) {
			if ( $t[3] === $p[3] && dirs_near_mi( $t[4], $t[5], $p[4], $p[5] ) < 10 ) {
				$same = true;
			}
		}
		if ( ! $same ) {
			return true;
		}
	}
	return false;
}

function dirs_sp_intent( $q ) {
	static $memo = array();
	$q = trim( preg_replace( '/\s+/', ' ', (string) $q ) );
	if ( isset( $memo[ $q ] ) ) {
		return $memo[ $q ];
	}
	$memo[ $q ] = null;
	unset( $GLOBALS['dirs_area_fuzzy'], $GLOBALS['dirs_area_fuzzy_ambig'] );
	$n = dirs_fz_norm( $q );
	if ( '' === $n || mb_strlen( $q ) > 80 || dirs_pc_parse( $q ) || isset( dirs_sp_synonyms()[ $n ] ) ) {
		return null;
	}
	$tk = explode( ' ', $n );
	if ( count( $tk ) > 10 ) {
		return null;
	}
	$W     = dirs_sp_intent_words();
	$defs  = dirs_filter_defs();
	$A     = dirs_sp_area_names();
	$AMB   = dirs_sp_area_ambig(); // 1.5.55: "Bangor" (Gwynedd, Wales and County Down, NI) stays a word; both are offered as cards
	$f     = array();
	$kw    = array();
	$place = null;
	$nm    = false;
	$nfill = 0;
	$nign  = 0;
	$nint  = 0;
	$amb_p = false;
	$nt    = count( $tk );
	for ( $i = 0; $i < $nt; ) {
		// Postcode: "OX29", "OX29 7", "OX29 7XX" (only when the postcode table knows it).
		if ( ! $place && preg_match( '/^[a-z]{1,2}\d[a-z\d]?$/', $tk[ $i ] ) ) {
			$two = $i + 1 < $nt ? $tk[ $i ] . ' ' . $tk[ $i + 1 ] : '';
			$use = ( '' !== $two && preg_match( '/^\d[a-z]{0,2}$/', $tk[ $i + 1 ] ) && dirs_pc_locate( $two ) ) ? $two : ( dirs_pc_locate( $tk[ $i ] ) ? $tk[ $i ] : '' );
			if ( '' !== $use ) {
				$g     = dirs_pc_locate( $use );
				$place = array( 'type' => 'pc', 'label' => $g[2], 'lat' => $g[0], 'lon' => $g[1], 'dist' => dirs_pc_miles() ); // 0.3.38: 15 miles (Carp)
				$i    += substr_count( $use, ' ' ) + 1;
				continue;
			}
		}
		// Longest phrase (up to 4 words) that is a place or a known word; a known word wins a tie ("hook up" over Hook).
		$best = 0;
		$kind = '';
		for ( $l = min( 4, $nt - $i ); $l >= 1; $l-- ) {
			$p = implode( ' ', array_slice( $tk, $i, $l ) );
			if ( isset( $W[ $p ] ) ) {
				$best = $l;
				$kind = 'w';
				break;
			}
			if ( ! $place && isset( $A[ $p ] ) ) {
				$best = $l;
				$kind = 'a';
				break;
			}
			// 1.5.57: close spelling of a country / county / town (or ambiguous Bangor-style hits).
			// 1.5.59: also exact short NI county tokens ("Down", "Antrim") — strlen 4–7 singles.
			if ( ! $place && ( $l > 1 || strlen( $p ) >= 5 || isset( dirs_sp_ni_short_counties()[ $p ] ) || ( 1 === $l && strlen( $p ) >= 4 && isset( $A[ $p ] ) ) ) ) {
				$ra = dirs_sp_area_resolve( $p );
				if ( $ra || ! empty( $GLOBALS['dirs_area_fuzzy_ambig'] ) ) {
					$best = $l;
					$kind = 'af';
					break;
				}
			}
		}
		if ( ! $best ) {
			$kw[] = $tk[ $i ];
			++$i;
			continue;
		}
		$p  = implode( ' ', array_slice( $tk, $i, $best ) );
		$i += $best;
		if ( 'a' === $kind || 'af' === $kind ) {
			if ( isset( $AMB[ $p ] ) ) {
				$kw[]  = $p;
				$amb_p = true;
				continue;
			}
			$a = ( 'af' === $kind ) ? dirs_sp_area_resolve( $p ) : ( $A[ $p ] ?? null );
			if ( ! $a ) {
				if ( ! empty( $GLOBALS['dirs_area_fuzzy_ambig'] ) ) {
					$kw[]  = $p;
					$amb_p = true;
					continue;
				}
				$kw[] = $p;
				continue;
			}
			$label = $a[8] ?? $a[0];
			if ( implode( ' ', dirs_fz_tokens( $label, true ) ) !== $p ) {
				$GLOBALS['dirs_area_fuzzy'] = array( $p, $label );
			}
			// 1.5.55/1.5.57: county / town / country / place
			$place = array( 'type' => array( 'county', 'town', 'country', 'place' )[ (int) $a[4] ], 'label' => $label, 'area' => $a );
			if ( 'place' === $place['type'] ) {
				$place['lat']  = (float) $a[6];
				$place['lon']  = (float) $a[7];
				$place['dist'] = (int) $a[3] ?: 25;
			}
			continue;
		}
		list( $k, $v ) = $W[ $p ];
		if ( 'fill' === $k || 'ign' === $k ) {
			++$nfill;
			$nign += 'ign' === $k ? 1 : 0;
			continue;
		}
		++$nint;
		if ( 'nm' === $k ) {
			$nm = true;
		} elseif ( 'f' === $k ) {
			list( $fk, $fv ) = $v;
			$ui              = $defs[ $fk ]['ui'] ?? 'toggle';
			if ( 'checks' === $ui ) {
				$f[ $fk ][ $fv ] = $fv;
			} elseif ( 'toggle' === $ui ) {
				$f[ $fk ] = 'yes';
			} elseif ( ! isset( $f[ $fk ] ) ) {
				$f[ $fk ] = $fv;
			}
		}
	}
	if ( $nm && $place ) {
		$nm = false; // "links near me witney": the town wins
	}
	$kws = implode( ' ', $kw );
	// 1.5.59: keep intent for ambiguous place names ("Bangor") so ambig_only can suppress fuzzy free-text.
	if ( ! $place && ! $nm && ! $f && ( '' !== $kws || $nign ) && ! $amb_p ) {
		return null; // only filler dropped, or words we have no field for: plain text search
	}
	// A nation name is always the nation ("England", not "Forestry England"). 0.1.1 (golf): a county or council area typed on
	// its own is always that area too, because clubs are often named after their county ("Royal County Down", "County
	// Armagh GC", "The Berkshire"): bare "Down" / "Armagh" must open the county, as on the carp site (1.5.59), and the
	// club still appears in it. Towns keep the carp rule below (a club named after the town wins: "Cardiff" -> keyword).
	if ( $place && ! $f && ! $nm && '' === $kws && ! $nfill && ! in_array( $place['type'], array( 'country', 'county' ), true ) ) {
		// 1.5.55 NATIONS: a place on its own ("Fife", "Wales", "Kent", "Belfast") runs the place search (country / county
		// filter, or within 25 miles of a town), with the area card on top, unless the words are a venue, club or lake name.
		// 0.1.2 (golf): a town that is also in course names ("St Andrews", "Sevenoaks") runs the town search with those
		// courses first (wherever they are), then every course within 25 miles. Only when the name match is a club or
		// course-within-a-club we cannot tie to listings does it stay a name search, as before.
		$pad   = ' ' . $n . ' ';
		$idx   = dirs_search_index();
		$clubs = array();
		foreach ( dirs_sp_vdata()['rn'] as $ri => $rn ) {
			if ( false !== strpos( $rn, $pad ) && isset( $idx['r'][ $ri ] ) ) {
				$clubs[] = (int) $idx['r'][ $ri ][0];
			}
		}
		$named = (bool) $clubs;
		$clubs = array_values( array_diff( $clubs, function_exists( 'dirs_closed_ids' ) ? dirs_closed_ids() : array() ) ); // a closed course never tops a town search
		if ( ! $clubs ) {
			if ( ! $named && ( ( function_exists( 'dirs_club_search_match' ) && dirs_club_search_match( $q ) ) || dirs_sp_lake_match( $q ) ) ) {
				return null;
			}
		} elseif ( count( $clubs ) > 12 ) {
			return null; // a word in many names ("Royal") is a name search, not a town with clubs on top
		} else {
			$place['clubs'] = array_values( array_unique( $clubs ) );
		}
	} elseif ( $place && ! $nm && '' === $kws && ! $nign && ! in_array( $place['type'], array( 'country', 'county' ), true ) ) {
		// 0.3.15: the same "courses named after the town first" with filler or type words around it ("Haydock golf",
		// "Haydock golf course", "St Andrews links"): ordering only; the search stays the town search either way.
		$pad   = ' ' . dirs_fz_norm( (string) $place['label'] ) . ' ';
		$idx   = dirs_search_index();
		$clubs = array();
		foreach ( dirs_sp_vdata()['rn'] as $ri => $rn ) {
			if ( false !== strpos( $rn, $pad ) && isset( $idx['r'][ $ri ] ) ) {
				$clubs[] = (int) $idx['r'][ $ri ][0];
			}
		}
		$clubs = array_values( array_unique( array_diff( $clubs, function_exists( 'dirs_closed_ids' ) ? dirs_closed_ids() : array() ) ) );
		if ( $clubs && count( $clubs ) <= 12 ) {
			$place['clubs'] = $clubs;
		}
	}
	if ( '' !== $kws ) {
		$pad = ' ' . $n . ' ';
		foreach ( dirs_sp_vdata()['rn'] as $rn ) {
			if ( false !== strpos( $rn, $pad ) ) {
				return null; // the whole query is in a listing name
			}
		}
		if ( ! $amb_p && ( ( function_exists( 'dirs_club_search_match' ) && dirs_club_search_match( $q ) ) || dirs_sp_lake_match( $q ) ) ) {
			return null; // not for "links bangor" (a close sub-unit name must not hide the two Bangor cards)
		}
	}
	if ( $place && 'town' === $place['type'] ) {
		global $wpdb;
		$ll = $wpdb->get_row( $wpdb->prepare( "SELECT latitude, longitude FROM {$wpdb->prefix}geodir_post_locations WHERE city = %s AND region = %s AND country = %s AND latitude <> '' LIMIT 1", $place['area'][8] ?? $place['area'][0], $place['area'][1], $place['area'][5] ), ARRAY_N );
		// 0.3.4: the real town centre (OpenStreetMap place node) when we have one, not the first listing's pin.
		$oc = function_exists( 'dirs_near_osm_centre' ) ? dirs_near_osm_centre( $place['area'][8] ?? $place['area'][0], (string) $place['area'][5], (string) $place['area'][1], $ll ? (float) $ll[0] : null, $ll ? (float) $ll[1] : null ) : null;
		if ( $oc ) {
			$ll = array( $oc[0], $oc[1] );
		}
		if ( ! $ll ) {
			$place = array( 'type' => 'county', 'label' => $place['area'][1], 'area' => null, 'clubs' => $place['clubs'] ?? array() ); // no town centre: use its county
		} else {
			$place['lat'] = (float) $ll[0];
			$place['lon'] = (float) $ll[1];
		}
	}
	foreach ( $f as $k => $v ) {
		if ( is_array( $v ) ) {
			$f[ $k ] = array_values( $v );
		}
	}
	$fuzzy = $GLOBALS['dirs_area_fuzzy'] ?? null;
	// 1.5.59: whole query is an ambiguous place name (two Bangors) — show area cards only, no fuzzy free-text venues.
	$ambig_only = $amb_p && ! $place && ! $nm && ! $f && '' !== $kws && ! $nint;
	return $memo[ $q ] = array(
		'orig'       => $q,
		'kw'         => $kws,
		'f'          => $f,
		'place'      => $place,
		'nm'         => $nm,
		'only_fill'  => ! $place && ! $nm && ! $f && '' === $kws,
		'card'       => $place && ! empty( $place['area'] ) && in_array( $place['type'], array( 'county', 'town', 'country' ), true ) ? $place['label'] : '',
		'place_fix' => ( $fuzzy && $place ) ? array( 'from' => $q, 'to' => $place['label'] ) : null,
		'ambig_only' => $ambig_only,
	);
}

/**
 * parse_request (inc/filters.php, before the postcode / near handling): apply dirs_sp_intent() to ?s= as if the visitor had
 * used the filters and location box. Filters already in the URL win. The original words stay in the search box.
 */
function dirs_sp_apply_intent( $wp ) {
	if ( ! isset( $_REQUEST['s'] ) ) {
		return;
	}
	$located = ! empty( $_REQUEST['snear'] ) || ! empty( $_REQUEST['sgeo_lat'] );
	// 0.3.4: a place with its nation or county typed in the search box ("Bangor NI", "Newport Wales", "Richmond, North
	// Yorkshire") is placed like the location box when the bare name is more than one place or is in Northern Ireland.
	$sq = trim( (string) wp_unslash( $_REQUEST['s'] ) );
	// 0.3.4: a bare place name that is more than one place ("Holywood", "Richmond", "Newport") typed in the search box:
	// choice cards with county and nation, no listings until one is picked (as the two Bangors). Not when the words are in
	// a listing name ("Holywood Golf Club" is found by name).
	// 0.3.31: the bare name of an island post town ("Arran", "Isle of Mull") goes to the intent parser below, which lists
	// the venues on that island, instead of the near search's 25-mile circle (which reaches the mainland).
	$isl = false;
	if ( ! $located && '' !== $sq && mb_strlen( $sq ) <= 60 && function_exists( 'dirs_fz_tokens' ) ) {
		$an  = dirs_sp_area_names();
		$nq  = implode( ' ', dirs_fz_tokens( $sq, true ) );
		$isl = isset( $an[ $nq ] ) && 1 === (int) $an[ $nq ][4] && dirs_is_island_town( $an[ $nq ][8] ?? $an[ $nq ][0] );
	}
	if ( ! $isl && ! $located && function_exists( 'dirs_near_resolve' ) && '' !== $sq && mb_strlen( $sq ) <= 60 && ! dirs_pc_parse( $sq ) ) {
		$sn = dirs_near_norm( $sq );
		$in = false;
		$sf = trim( dirs_fz_norm( $sq ) );
		foreach ( dirs_sp_vdata()['rn'] as $rn ) {
			if ( '' !== $sf && false !== strpos( $rn, ' ' . $sf . ' ' ) ) {
				$in = true;
				break;
			}
		}
		$nr = ( '' !== $sn && dirs_near_lookup( $sn )['places'] ) ? dirs_near_resolve( $sq ) : null;
		// 0.3.29: the words are in a listing name ("Hythe Golf Club"), but the name alone is two or more towns of exactly
		// that name (Hythe, Kent and Hythe, Hampshire) and the intent parser would just take the one with listings: still
		// the choice cards, as for a name with no listing. Otherwise a listing-name match keeps the name search (as before).
		if ( $in && $nr ) {
			$exact = 'ambig' === $nr['type'] ? count( array_filter( $nr['opts'], function ( $o ) use ( $sn ) { return dirs_near_norm( (string) $o[0] ) === $sn; } ) ) : 0;
			$xin   = $exact >= 2 ? dirs_sp_intent( $sq ) : null;
			if ( ! ( $xin && ! empty( $xin['place'] ) && 'town' === ( $xin['place']['type'] ?? '' ) && dirs_near_norm( (string) $xin['place']['label'] ) === $sn && '' === trim( (string) $xin['kw'] ) && empty( $xin['f'] ) ) ) {
				$nr = null;
			}
		}
		// 0.3.10: a real place our table lacks ("Broughty Ferry", "Great Malvern", "Blaydon"): postcodes.io's exact place
		// name (cached, as the location box does), only when the intent parser cannot place the whole name itself.
		if ( ! $in && '' !== $sn && ! $nr && ! dirs_near_lookup( $sn )['areas'] && strlen( $sn ) >= 4 && function_exists( 'dirs_geocode' ) ) {
			$xg = dirs_sp_intent( $sq );
			if ( ! $xg || ( empty( $xg['f'] ) && ! $xg['nm'] && ( ! $xg['place'] || '' !== trim( (string) $xg['kw'] ) ) ) ) {
				$g = dirs_geocode( $sq );
				if ( $g && dirs_near_norm( (string) $g[2] ) === $sn ) {
					$_GET['snear']       = $_REQUEST['snear'] = $sq;
					$_GET['s']           = $_REQUEST['s'] = '';
					$wp->query_vars['s'] = '';
					return;
				}
			}
		}
		if ( $nr && 'ambig' === $nr['type'] && '' === (string) $nr['fix'] && empty( $nr['hinted'] ) ) {
			$GLOBALS['dirs_near_ambig'] = array( 'q' => $sq, 'opts' => $nr['opts'], 'fix' => '', 'only' => true );
			$GLOBALS['dirs_intent']     = array( 'orig' => $sq, 'kw' => '', 'f' => array(), 'place' => null, 'nm' => false, 'only_fill' => false, 'card' => '', 'place_fix' => null, 'ambig_only' => true );
			$_GET['s']           = $_REQUEST['s'] = '';
			$wp->query_vars['s'] = '';
			return;
		}
		// 0.3.10: the whole query is exactly one place in our gazetteer ("Purley on Thames", "Beggar's Bush", "Burton-in-Kendal")
		// that the word-by-word intent parser would split into a keyword plus a different town ("bush" near Biggar): the near
		// search for that place. Only when the words are no filter words and the intent did not already place that exact name.
		$pt1      = $nr && 'point' === $nr['type'] && empty( $nr['also'] ) && '' === (string) $nr['fix'];
		$xi       = $pt1 ? dirs_sp_intent( $sq ) : null;
		$exact_pt = $pt1 && ! $xi ? true : $xi && ( empty( $xi['f'] ) || false !== strpos( $sn, ' ' ) ) && ! $xi['nm'] && ( ! $xi['place'] || dirs_near_norm( (string) $xi['place']['label'] ) !== $sn || '' !== trim( (string) $xi['kw'] ) );
		// 0.3.5: one town of that name plus villages elsewhere ("Holywood"): the near search, with its "also" note
		if ( $nr && 'point' === $nr['type'] && '' === (string) $nr['fix'] && ( ! empty( $nr['also'] ) || $exact_pt ) ) {
			$_GET['snear']       = $_REQUEST['snear'] = $sq;
			$_GET['s']           = $_REQUEST['s'] = '';
			$wp->query_vars['s'] = '';
			return;
		}
	}
	if ( ! $isl && ! $located && function_exists( 'dirs_near_resolve' ) && '' !== $sq && mb_strlen( $sq ) <= 60 && ! dirs_pc_parse( $sq ) && ! isset( dirs_near_rows()[ dirs_near_norm( $sq ) ] ) ) {
		$sp = dirs_near_split( $sq );
		if ( $sp[1] && '' !== dirs_near_norm( $sp[0] ) && dirs_near_lookup( dirs_near_norm( $sp[0] ), $sp[1] )['places'] ) { // exact names only here
			$nr = dirs_near_resolve( $sq );
			if ( $nr && ! empty( $nr['hinted'] ) && in_array( $nr['type'], array( 'point', 'ambig' ), true ) && ( ! empty( $nr['multi'] ) || 'Northern Ireland' === ( $nr['nation'] ?? '' ) ) ) {
				$_GET['snear'] = $_REQUEST['snear'] = $sq;
				$_GET['s']     = $_REQUEST['s'] = '';
				$wp->query_vars['s'] = '';
				return; // parse_request places it (inc/filters.php)
			}
		}
	}
	$x       = dirs_sp_intent( wp_unslash( (string) $_REQUEST['s'] ) );
	if ( ! $x ) {
		return;
	}
	// 0.3.0: the location box is already filled ("driving range" + near "Leeds"): still apply pure filter words
	// (kinds, types, access), but only when nothing else is left to search for and no place was typed.
	if ( $located && ( $x['place'] || ! $x['f'] || '' !== trim( (string) $x['kw'] ) ) ) {
		return;
	}
	$set = function ( $k, $v ) {
		$_GET[ $k ]     = $v;
		$_REQUEST[ $k ] = $v;
	};
	foreach ( $x['f'] as $k => $v ) {
		if ( is_array( $v ) ) {
			$cur = isset( $_GET[ $k ] ) ? ( is_array( $_GET[ $k ] ) ? $_GET[ $k ] : explode( ',', (string) $_GET[ $k ] ) ) : array();
			$set( $k, implode( ',', array_unique( array_filter( array_merge( $cur, $v ) ) ) ) );
		} elseif ( empty( $_GET[ $k ] ) ) {
			$set( $k, $v );
		}
	}
	$p = $x['place'];
	if ( $p && 'country' === $p['type'] ) { // "Wales", "NI", "links Scotland" => ?nation=
		if ( empty( $_GET['nation'] ) ) {
			$set( 'nation', dirs_country_slug( $p['label'] ) );
		}
	} elseif ( $p && 'county' === $p['type'] ) {
		if ( empty( $_GET['county'] ) ) {
			$set( 'county', $p['label'] );
		}
	} elseif ( $p && 'town' === $p['type'] && dirs_is_island_town( $p['label'] ) && '' !== dirs_place_known( 'town', $p['label'] ) ) {
		// 0.3.31: an island post town ("Arran", "Isle of Mull"): the venues on the island, not a 25-mile circle that
		// takes in the mainland across the water.
		if ( empty( $_GET['town'] ) ) {
			$set( 'town', dirs_place_known( 'town', $p['label'] ) );
		}
	} elseif ( $p ) {
		$set( 'snear', $p['label'] );
		$set( 'sgeo_lat', (string) round( $p['lat'], 5 ) );
		$set( 'sgeo_lon', (string) round( $p['lon'], 5 ) );
		if ( empty( $_GET['dist'] ) ) {
			$set( 'dist', (string) ( $p['dist'] ?? 25 ) );
		}
		foreach ( array( 'sgeo_lat', 'sgeo_lon', 'snear', 'dist' ) as $qv ) {
			$wp->query_vars[ $qv ] = $_REQUEST[ $qv ];
		}
	}
	$set( 's', $x['kw'] );
	$wp->query_vars['s'] = $x['kw'];
	$GLOBALS['dirs_intent'] = $x;
}

/** A located search from a typed town: venues in the town itself first, then by distance. */
add_action( 'geodir_after_pre_get_posts', function () {
	if ( ! has_filter( 'posts_orderby', 'dirs_sp_town_first' ) ) {
		add_filter( 'posts_orderby', 'dirs_sp_town_first', 30, 2 );
	}
} );
/** 1.5.59: ambiguous place name only (two Bangors) — show area cards, suppress fuzzy free-text venue list. */
add_filter( 'the_posts', function ( $posts, $q ) {
	$x = $GLOBALS['dirs_intent'] ?? null;
	if ( ! $x || empty( $x['ambig_only'] ) || ! $q instanceof WP_Query ) {
		return $posts;
	}
	if ( ! $q->get( 'geodir_search' ) && empty( $_GET['geodir_search'] ) ) {
		return $posts;
	}
	$q->found_posts   = 0;
	$q->post_count    = 0;
	$q->max_num_pages = 0;
	return array();
}, 50, 2 );
/**
 * 0.1.2: a town that is also in course names ("St Andrews"): those courses are part of the results wherever they are
 * (GeoDirectory's radius box and HAVING distance are widened to keep them) and come first.
 */
function dirs_sp_named_clubs() {
	$x = $GLOBALS['dirs_intent'] ?? null;
	return ( $x && ! empty( $x['place']['clubs'] ) ) ? array_map( 'intval', $x['place']['clubs'] ) : array();
}
add_filter( 'posts_clauses', function ( $cl, $q ) {
	$ids = dirs_sp_named_clubs();
	if ( ! $ids || ! $q instanceof WP_Query || ! $q->is_main_query() ) {
		return $cl;
	}
	global $wpdb;
	$t   = dirs_table();
	$in  = implode( ',', $ids );
	$cl['where'] = preg_replace( '/AND\s*\(\s*latitude BETWEEN ([-\d.]+) AND ([-\d.]+)\s*\)\s*AND\s*\(\s*longitude BETWEEN ([-\d.]+) AND ([-\d.]+)\s*\)/', "AND ( ( latitude BETWEEN $1 AND $2 AND longitude BETWEEN $3 AND $4 ) OR {$t}.post_id IN ($in) )", $cl['where'] );
	foreach ( array( 'where', 'groupby' ) as $k ) {
		$cl[ $k ] = preg_replace( '/HAVING\s+distance\s*<=\s*([\d.]+)/', "HAVING ( distance <= $1 OR {$wpdb->posts}.ID IN ($in) )", (string) $cl[ $k ] );
	}
	if ( in_array( $_REQUEST['sort_by'] ?? 'distance_asc', array( '', 'distance_asc' ), true ) ) { // phpcs:ignore
		$cl['orderby'] = "CASE WHEN {$wpdb->posts}.ID IN ($in) THEN 0 ELSE 1 END ASC" . ( '' !== trim( (string) $cl['orderby'] ) ? ', ' . $cl['orderby'] : '' );
	}
	return $cl;
}, 100000, 2 );
function dirs_sp_town_first( $orderby, $q ) {
	$x = $GLOBALS['dirs_intent'] ?? null;
	if ( ! $x || ! $q->is_main_query() || empty( $x['place'] ) || ! in_array( $x['place']['type'], array( 'town', 'place' ), true ) || ! in_array( $_REQUEST['sort_by'] ?? 'distance_asc', array( '', 'distance_asc' ), true ) ) {
		return $orderby;
	}
	global $wpdb;
	return $wpdb->prepare( 'CASE WHEN ' . dirs_table() . '.city = %s THEN 0 ELSE 1 END ASC', $x['place']['label'] ) . ( '' !== trim( $orderby ) ? ', ' . $orderby : '' );
}

/** Under the search box: "Add a town or postcode" (no place given) or the Near me prompt ("golf near me"). */
function dirs_sp_intent_note( $c, $keep ) {
	$x = $GLOBALS['dirs_intent'] ?? null;
	if ( ! $x || ! empty( $c['loc'] ) || ! empty( $x['place'] ) ) {
		return '';
	}
	if ( ! empty( $x['ambig_only'] ) ) {
		return ( '<p class="ds-nudge">More than one place matches that name — pick one of the areas above to see its ' . dirs_n( 'many' ) . '.</p>' );
	}
	if ( $x['nm'] ) {
		return ( '<div class="ds-nearp ds-intentp"><p><b>' . dirs_n( 'Many' ) . ' near you?</b> Tap Near me to sort these by distance. Your browser asks first, and your location is only used for this search.</p><button type="button" class="ds-btn green" data-ds-near data-ds-near-auto data-ds-keep="' ) . esc_attr( $keep ) . '">' . dirs_icon( 'pin' ) . 'Near me</button></div>';
	}
	return '<p class="ds-nudge">Add a town or postcode to see the nearest first, for example “Leeds” or “LS1”.</p>';
}
