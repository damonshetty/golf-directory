<?php
/**
 * Listings / search results (GeoDirectory archive, category, tag and search pages).
 * Rendered by the dirs/listings block in templates/gd-archive.html and gd-search.html.
 * The current page of results is GeoDirectory's own main query; the full result set
 * (for the map, counts and intro) is the same SQL without the LIMIT, so every number agrees.
 */
defined( 'ABSPATH' ) || exit;

function dirs_is_listing() {
	if ( is_admin() ) {
		return false;
	}
	return is_post_type_archive( 'gd_place' ) || is_tax( array( 'gd_placecategory', 'gd_place_tags' ) ) || ( function_exists( 'geodir_is_page' ) && geodir_is_page( 'search' ) );
}

/* ---------- context ---------- */
function dirs_listing_ctx() {
	static $c = null;
	if ( null !== $c ) {
		return $c;
	}
	global $wp_the_query, $wpdb, $geodirectory;
	$q      = $wp_the_query;
	$f      = dirs_active_filters();
	$term   = get_queried_object();
	$term   = ( $term instanceof WP_Term ) ? $term : null;
	$search = function_exists( 'geodir_is_page' ) && geodir_is_page( 'search' );
	$latlon = ( $search && isset( $geodirectory->location ) ) ? $geodirectory->location->get_latlon() : array();
	$lat    = isset( $latlon['lat'] ) && '' !== $latlon['lat'] ? (float) $latlon['lat'] : null;
	$lon    = isset( $latlon['lon'] ) && '' !== $latlon['lon'] ? (float) $latlon['lon'] : null;
	$loc    = null !== $lat && null !== $lon;
	$kw     = $search ? trim( (string) get_search_query( false ) ) : '';
	$near   = $search ? trim( sanitize_text_field( wp_unslash( $_GET['snear'] ?? '' ) ) ) : '';
	$dist   = ( isset( $_GET['dist'] ) && (float) $_GET['dist'] > 0 ) ? (float) $_GET['dist'] : (float) geodir_get_option( 'search_radius', 7 );

	// Full result set in the order GeoDirectory returns it (same WHERE / ORDER BY, no LIMIT).
	$ids = array();
	if ( ! empty( $q->request ) ) {
		$t   = dirs_table();
		$sql = preg_replace( '/\s+LIMIT\s+\d+\s*(,\s*\d+)?\s*$/i', '', $q->request );
		$sql = str_replace( array( 'SQL_CALC_FOUND_ROWS', "{$wpdb->posts}.*", "{$t}.*" ), array( '', "{$wpdb->posts}.ID", "{$t}.latitude" ), $sql );
		$ids = array_map( 'intval', (array) $wpdb->get_col( $sql ) );
	}
	// 1.5.59: ambiguous place only (two Bangors) — area cards stay; no fuzzy free-text venue list.
	if ( ! empty( $GLOBALS['dirs_intent']['ambig_only'] ) ) {
		$ids = array();
	}
	$total = count( $ids );

	// Stats for the intro (only stored facts): lowest headline price and how many listings share it.
	$st = array( 'min' => null, 'min_n' => 0 );
	$open_ids = array_values( array_diff( $ids, dirs_closed_ids() ) ); // 0.1.2: a closed course's fee is not a "from" price
	if ( $open_ids && dirs_price_cols() ) {
		$ids_p = $open_ids;
		$mins = array_filter( array_map( 'floatval', (array) $wpdb->get_col( 'SELECT ' . dirs_price_min_sql( 'd' ) . ' FROM ' . dirs_table() . ' d WHERE d.post_id IN (' . implode( ',', $ids_p ) . ')' ) ), function ( $m ) { return $m < 999999; } ); // phpcs:ignore
		if ( $mins ) {
			$st['min']   = min( $mins );
			$st['min_n'] = count( array_filter( $mins, function ( $m ) use ( $st ) { return abs( $m - $st['min'] ) < 0.001; } ) );
		}
	}

	$c = compact( 'q', 'f', 'term', 'search', 'lat', 'lon', 'loc', 'kw', 'near', 'dist', 'ids', 'total', 'st' );
	$c['paged']    = max( 1, (int) get_query_var( 'paged' ) );
	$c['per_page'] = max( 1, (int) $q->get( 'posts_per_page' ) );
	$c['pages']    = max( 1, (int) ceil( $total / $c['per_page'] ) );
	$c['labels']   = dirs_listing_labels( $c );
	return $c;
}

/* ---------- headings, titles ---------- */
function dirs_county_names() {
	static $names = null;
	if ( null === $names ) {
		global $wpdb;
		$col   = dirs_col( 'county' ) ? 'county' : 'region';
		$names = array_map( 'strtolower', (array) $wpdb->get_col( "SELECT DISTINCT $col FROM " . dirs_table() . " WHERE $col <> ''" ) ); // phpcs:ignore
	}
	return $names;
}
/**
 * Headings from the active filters, all worded in directory-config.php:
 * base noun (nouns.all, or a type's plural phrase) + filter quals + place ("Links courses with buggy hire in Fife").
 * Facility-style 'checks' filters with 2+ ticks go after a colon, kept under 60 characters ("+N more").
 */
function dirs_listing_labels( $c ) {
	$f     = $c['f'];
	$base  = (string) dirs_cfg( 'nouns.all', dirs_n( 'many' ) );
	$mixed = ! empty( $GLOBALS['dirs_list_mixed'] ); // 0.3.1: "Golf in Wales: 6 places to play", not "Golf courses in Wales"
	if ( $mixed ) {
		$base = (string) dirs_cfg( 'nouns.activity', 'golf' );
	}
	$noun  = $base;
	$quals = array();
	$place = '';
	$crumb = array();
	$colon = array();
	if ( $c['term'] ) {
		$tn      = html_entity_decode( $c['term']->name, ENT_QUOTES );
		$crumb[] = array( $tn, get_term_link( $c['term'] ) );
		if ( 'gd_placecategory' === $c['term']->taxonomy ) {
			$noun = strtolower( $tn ) . ' ' . dirs_n( 'many' );
			foreach ( dirs_types() as $t ) {
				if ( $t[1] === $c['term']->slug ) {
					$noun = (string) $t[2];
				}
			}
			$tk = dirs_term_kind( $c['term'] ); // 0.3.0: "Driving ranges in Leeds"
			if ( '' !== $tk ) {
				$noun = dirs_kinds_phrase( array( $tk ) );
			}
		} elseif ( in_array( strtolower( $tn ), dirs_county_names(), true ) ) {
			$place = 'in ' . $tn;
		} else {
			$quals[] = 'tagged ' . $tn;
		}
	}
	foreach ( dirs_filter_defs() as $k => $d ) {
		if ( ! isset( $f[ $k ] ) ) {
			continue;
		}
		if ( 'category' === ( $d['rule'] ?? '' ) ) {
			if ( 'kinds' === ( $d['set'] ?? '' ) ) { // 0.3.0: venue kinds ("adventure golf, crazy golf and footgolf venues")
				$kv = array_values( array_diff( (array) $f[ $k ], array( dirs_term_kind( $c['term'] ) ) ) );
				if ( ! $kv ) {
					continue;
				}
				$tl = dirs_kinds_phrase( $kv );
			} else {
				$set = dirs_cat_set( $k );
				$tn  = array_map( function ( $x ) use ( $set ) { return (string) ( $set[ $x ][2] ?? $x ); }, (array) $f[ $k ] );
				$tl  = count( $tn ) > 1 ? implode( ', ', array_slice( $tn, 0, -1 ) ) . ' and ' . end( $tn ) : $tn[0];
			}
			if ( $base === $noun ) {
				$noun = $tl;
			} else {
				$quals[] = 'also listed as ' . $tl;
			}
		} elseif ( 'checks' === ( $d['ui'] ?? '' ) ) {
			foreach ( (array) $f[ $k ] as $v ) {
				$colon[] = '' !== dirs_filter_qual( $k, $v ) ? dirs_filter_qual( $k, $v ) : strtolower( dirs_filter_chip( $k, $v ) );
			}
		} else {
			$qq = dirs_filter_qual( $k, is_string( $f[ $k ] ) ? $f[ $k ] : null );
			if ( '' !== $qq ) {
				$quals[] = $qq;
			}
		}
	}
	if ( 1 === count( $colon ) ) {
		$quals[] = 'with ' . $colon[0];
		$colon   = array();
	}
	$lm = function_exists( 'dirs_lm_place_from_global' ) ? dirs_lm_place_from_global() : null;
	if ( $lm && ! $place ) {
		$place = 'in ' . $lm['label'];
	}
	if ( isset( $f['town'] ) ) {
		$place = 'in ' . $f['town'];
	} elseif ( isset( $f['county'] ) ) {
		$place = 'in ' . $f['county'];
	} elseif ( isset( $f['nation'] ) ) {
		$place = 'in ' . dirs_countries()[ $f['nation'] ];
	}
	$near          = '';
	$radius_phrase = '';
	if ( $c['loc'] ) {
		$near          = 'near ' . ( '' !== $c['near'] ? $c['near'] : 'you' );
		$radius_phrase = sprintf( 'within %s of %s', dirs_miles_n( dirs_num( $c['dist'] ) ), '' !== $c['near'] ? $c['near'] : 'your location' );
	}
	// "with A with B" -> "with A and B"
	for ( $qi = 1; $qi < count( $quals ); $qi++ ) {
		if ( 0 === strpos( $quals[ $qi ], 'with ' ) && preg_match( '/^(with|and) /', $quals[ $qi - 1 ] ) ) {
			$quals[ $qi ] = 'and ' . substr( $quals[ $qi ], 5 );
		}
	}
	$phrase = trim( preg_replace( '/\s+/', ' ', $noun . ' ' . implode( ' ', $quals ) . ' ' . $place . ( $near ? ' ' . $near : '' ) ) );
	if ( $c['loc'] && $base === $noun && ! $quals && ! $place && ! $colon ) {
		$phrase = (string) dirs_cfg( 'nouns.activity', $base ) . ' ' . $near; // "Golf near Leeds"
	}
	if ( $colon ) {
		$list = '';
		foreach ( $colon as $i => $w ) {
			$try  = '' === $list ? $w : $list . ', ' . $w;
			$rest = count( $colon ) - $i - 1;
			if ( mb_strlen( $phrase . ': ' . $try . ( $rest ? ' +' . $rest . ' more' : '' ) ) > 59 && '' !== $list ) {
				$list .= ' +' . ( count( $colon ) - $i ) . ' more';
				break;
			}
			$list = $try;
		}
		$phrase .= ': ' . $list;
	}
	$h1 = dirs_ucfirst( ( $mixed && $phrase === $base ) ? (string) dirs_cfg( 'nouns.mixed_all', $base ) : $phrase );
	if ( $c['loc'] && '' === $c['kw'] ) {
		$h1 .= ': ' . dirs_count_noun( $c['total'] ) . ' within ' . dirs_miles_n( dirs_num( $c['dist'] ) );
	} elseif ( ! empty( $GLOBALS['dirs_intent'] ) && '' === $c['kw'] ) {
		$h1 = ( $base === $phrase ? ( $mixed ? dirs_ucfirst( (string) dirs_cfg( 'nouns.mixed_all', $base ) ) : 'All ' . $base ) : $h1 ) . ': ' . dirs_count_noun( $c['total'] );
	}
	if ( '' === $c['kw'] && ! empty( $GLOBALS['dirs_near_ambig']['only'] ) && ! empty( $GLOBALS['dirs_near_ambig']['q'] ) ) {
		$h1 = sprintf( 'Which “%s”?', $GLOBALS['dirs_near_ambig']['q'] ); // 0.3.10: choice cards only, not "All golf courses: 0"
	}
	if ( '' !== $c['kw'] ) {
		$h1 = sprintf( 'Results for “%s”', $c['kw'] ) . ( $phrase !== $base ? ' – ' . $phrase : '' );
	}
	$intro_phrase = trim( preg_replace( '/\s+/', ' ', $noun . ' ' . implode( ' ', $quals ) . ( $colon ? ' with ' . implode( ', ', $colon ) : '' ) . ' ' . $place . ( $c['loc'] ? ' ' . $radius_phrase : '' ) ) );
	return array( 'h1' => $h1, 'phrase' => $phrase, 'intro_phrase' => $intro_phrase, 'crumb' => $crumb, 'radius_phrase' => $radius_phrase, 'base' => $base );
}
/** Removable chips for the active filters (above the results). */
function dirs_active_chips( $c ) {
	$f   = $c['f'];
	$out = array();
	$x   = function ( $label, $changes ) use ( &$out ) {
		$out[] = '<a class="ds-achip" href="' . esc_url( dirs_listing_url( $changes ) ) . '">' . esc_html( $label ) . '<span class="ds-sr"> – remove this filter</span><span class="x" aria-hidden="true">×</span></a>';
	};
	foreach ( dirs_filter_defs() as $k => $d ) {
		if ( ! isset( $f[ $k ] ) ) {
			continue;
		}
		if ( is_array( $f[ $k ] ) ) {
			foreach ( $f[ $k ] as $v ) {
				$rest = array_values( array_diff( $f[ $k ], array( $v ) ) );
				$x( dirs_filter_chip( $k, $v ), array( $k => $rest ? implode( ',', $rest ) : null ) );
			}
		} else {
			$x( dirs_filter_chip( $k, $f[ $k ] ), array( $k => null ) );
		}
	}
	return $out ? '<div class="ds-achips" aria-label="Active filters" role="group">' . implode( '', $out ) . '</div>' : '';
}
function dirs_num( $n ) {
	return ( floor( $n ) == $n ) ? (string) (int) $n : rtrim( rtrim( number_format( $n, 1 ), '0' ), '.' );
}
/** Old name kept for ported code: "12 courses". */
function dirs_venues( $n ) {
	return dirs_count_noun( $n );
}

function dirs_listing_intro( $c ) {
	$L = $c['labels'];
	$n = $c['total'];
	if ( ! $n ) {
		return '' !== $c['kw'] ? sprintf( 'No ' . esc_html( dirs_n( 'many' ) ) . ' match “%s”. Try a town, postcode or name, or remove a filter.', esc_html( $c['kw'] ) ) : 'No ' . esc_html( dirs_n( 'many' ) ) . ' match these filters. Remove a filter to see more.';
	}
	if ( '' !== $c['kw'] ) {
		$first = sprintf( 'We found %s matching “%s”%s.', esc_html( dirs_count_noun( $n ) ), esc_html( $c['kw'] ), $L['base'] !== $L['intro_phrase'] ? ' (' . esc_html( $L['intro_phrase'] ) . ')' : '' );
	} elseif ( ! empty( $GLOBALS['dirs_list_mixed'] ) && 0 === strpos( $L['intro_phrase'], $L['base'] ) ) {
		// 0.3.4: a mixed list counts places to play ("We list 32 places to play within 25 miles of Leeds"), not "32 golf".
		$first = sprintf( 'We list %s%s.', esc_html( dirs_count_noun( $n ) ), esc_html( substr( $L['intro_phrase'], strlen( $L['base'] ) ) ) );
	} else {
		$first = sprintf( 'We list %s %s.', number_format_i18n( $n ), esc_html( 1 === $n ? preg_replace( '/' . preg_quote( dirs_n( 'many' ), '/' ) . '\b/', dirs_n( 'one' ), $L['intro_phrase'], 1 ) : $L['intro_phrase'] ) );
	}
	if ( ! empty( $GLOBALS['dirs_area_intro'] ) && '' === $c['kw'] ) {
		$first = esc_html( (string) $GLOBALS['dirs_area_intro'] ); // 0.3.34: "1 course in Gravesend, and 17 more within 10 miles."
	}
	$out = array( $first );
	// 0.1.2: a town that is also in course names ("St Andrews"): say why those come first.
	$nc = function_exists( 'dirs_sp_named_clubs' ) ? dirs_sp_named_clubs() : array();
	if ( $nc && ! empty( $GLOBALS['dirs_intent']['place']['label'] ) ) {
		$pl    = (string) $GLOBALS['dirs_intent']['place']['label'];
		$out[] = sprintf( '%s with “%s” in the name %s first%s.', esc_html( ucfirst( 1 === count( $nc ) ? dirs_n( 'one' ) : dirs_n( 'many' ) ) ), esc_html( $pl ), 1 === count( $nc ) ? 'comes' : 'come', ! empty( $c['loc'] ) ? esc_html( sprintf( ', then every %s within %s miles of %s', dirs_n( 'one' ), number_format_i18n( (float) ( $_GET['dist'] ?? 25 ) ), $pl ) ) : '' ); // phpcs:ignore
	}
	if ( ! empty( $GLOBALS['dirs_geo_fail'] ) ) {
		array_unshift( $out, ! empty( $GLOBALS['dirs_geo_fail_ni'] )
			? sprintf( 'Distances from Northern Ireland postcodes such as “%s” aren’t available yet, so these are all the ' . esc_html( dirs_n( 'many' ) ) . ' in Northern Ireland.', esc_html( $GLOBALS['dirs_geo_fail'] ) )
			: sprintf( 'We couldn’t find “%s”, showing all ' . esc_html( dirs_n( 'many' ) ) . '.', esc_html( $GLOBALS['dirs_geo_fail'] ) ) );
	}
	if ( null !== $c['st']['min'] ) {
		$out[] = sprintf( 'The lowest price we have is %s, at %s.', esc_html( dirs_money( $c['st']['min'] ) ), esc_html( dirs_count_noun( $c['st']['min_n'] ) ) );
	}
	return implode( ' ', $out );
}

/* ---------- document title, meta description, robots, canonical, breadcrumbs ---------- */
function dirs_listing_title() {
	$c = dirs_listing_ctx();
	$h = $c['labels']['h1'];
	if ( ( $c['loc'] && '' === $c['kw'] ) || false !== strpos( $h, ': ' . dirs_count_noun( $c['total'] ) ) || ( 0 === (int) $c['total'] && ! empty( $GLOBALS['dirs_near_ambig']['only'] ) ) ) {
		$t = $h; // 0.3.1: the heading already has the count ("Golf in Wales: 5 places to play"), no "– 5 places to play" again
	} else {
		$t = $h . ( false !== strpos( $h, ':' ) ? ' – ' : ': ' ) . dirs_count_noun( $c['total'] ) . ( $c['loc'] ? ' within ' . dirs_miles_n( dirs_num( $c['dist'] ) ) : '' );
	}
	if ( $c['paged'] > 1 ) {
		$t .= ' (page ' . $c['paged'] . ')';
	}
	return $t . ' | ' . dirs_site_name();
}
function dirs_listing_meta_description() {
	$c  = dirs_listing_ctx();
	$d0 = $c['loc'] && '' === $c['kw'] ? preg_replace( '/:.*$/', '', $c['labels']['h1'] ) : $c['labels']['h1'];
	$d  = false !== strpos( $d0, ': ' . dirs_count_noun( $c['total'] ) ) ? $d0 . ' listed' : $d0 . ( false !== strpos( $d0, ':' ) ? ' – ' : ': ' ) . dirs_count_noun( $c['total'] ) . ' listed'; // 0.3.1: count once
	$d   .= '.';
	$tail = ' Prices, visitor details and a map are checked against each club’s own website.'; // 0.4.12: a complete sentence, never "…"
	if ( $c['loc'] && ! empty( $c['labels']['radius_phrase'] ) ) {
		$try = rtrim( $d, '.' ) . ' ' . trim( $c['labels']['radius_phrase'], " ." ) . '.' . $tail;
		if ( mb_strlen( $try ) <= (int) dirs_cfg( 'seo.desc_max', 155 ) ) {
			return $try;
		}
	}
	return $d . $tail;
}
/**
 * Indexable = no search, sort, radius or empty result; at most ONE filter, and that filter is marked 'indexable' in the
 * config (a single value for checks filters); place filters (town / county / nation) count as the one filter.
 * Thin pages (fewer than places.thin_page_min results) are noindex too. Everything else: noindex, follow.
 */
function dirs_listing_indexable( $c ) {
	if ( $c['search'] || ! empty( $_GET['sort_by'] ) || isset( $_GET['dist'] ) || $c['total'] < dirs_listing_index_min( $c ) ) { // phpcs:ignore
		return false;
	}
	$defs = dirs_filter_defs();
	$n    = 0;
	foreach ( $c['f'] as $k => $v ) {
		if ( in_array( $k, array( 'town', 'county', 'nation' ), true ) ) {
			++$n;
			continue;
		}
		if ( empty( $defs[ $k ]['indexable'] ) || ( is_array( $v ) && count( $v ) > 1 ) ) {
			return false;
		}
		++$n;
	}
	return $n <= 1;
}
/**
 * 0.3.26 (Carp rules): fewest results for an indexable list. A town list (/places/<c>/<r>/<t>/) needs
 * places.town_index_min of its own venues; a tag or category list narrowed to a county or town needs
 * places.tag_place_min; everything else places.thin_page_min.
 */
function dirs_listing_index_min( $c ) {
	$thin = max( 1, (int) dirs_cfg( 'places.thin_page_min', 1 ) );
	$locv = '' !== (string) get_query_var( 'region' ) || '' !== (string) get_query_var( 'city' );
	if ( $c['term'] && is_tax( 'gd_placecategory' ) ) { // 0.3.58: category archives, plain or narrowed to a place
		$thin = max( $thin, (int) dirs_cfg( 'places.category_min', 5 ) );
	}
	if ( $c['term'] && $locv ) {
		return max( $thin, (int) dirs_cfg( 'places.tag_place_min', 3 ) );
	}
	if ( ! $c['term'] && '' !== (string) get_query_var( 'city' ) ) {
		return max( 1, (int) dirs_cfg( 'places.town_index_min', 2 ) );
	}
	return $thin;
}
/**
 * 0.3.26: the canonical of an indexable list. Only real filters stay in the query (an unknown ?x= no longer makes its own
 * canonical), sort is dropped, and a lone ?town= / ?county= / ?nation= that is one Location Manager place points at
 * its clean /places/<c>/<r>/[<t>/] list (same venues, one URL).
 */
function dirs_listing_canonical( $c ) {
	$keep = array_merge( dirs_filter_keys(), array( 'town', 'county', 'nation' ) );
	$drop = array( 'sort_by' => null );
	foreach ( array_keys( $_GET ) as $k ) { // phpcs:ignore
		if ( ! in_array( $k, $keep, true ) ) {
			$drop[ $k ] = null;
		}
	}
	if ( function_exists( 'dirs_canon_listing' ) && '' !== ( $cx = dirs_canon_listing( $c ) ) ) {
		return $cx; // 0.3.41: category + county = county list, /places/<nation>/ = /location/<nation>/ (inc/canonical.php)
	}
	$f = $c['f'];
	// A lone category-rule filter (?type=links) lists exactly its category page (/places/category/links/): one URL.
	if ( ! $c['term'] && 1 === count( $f ) && 1 === (int) $c['paged'] ) {
		$k   = (string) key( $f );
		$v   = current( $f );
		$v   = is_array( $v ) ? ( 1 === count( $v ) ? (string) reset( $v ) : '' ) : (string) $v;
		$def = dirs_filter_defs()[ $k ] ?? array();
		if ( 'category' === ( $def['rule'] ?? '' ) && '' !== $v && ( $t = get_term_by( 'slug', $v, 'gd_placecategory' ) ) ) {
			$l = get_term_link( $t );
			if ( ! is_wp_error( $l ) ) {
				return $l;
			}
		}
	}
	// A town list whose venues are all of its county's venues (Cardiff in Cardiff) is the county list: one URL.
	if ( ! $c['term'] && ! $f && '' !== (string) get_query_var( 'city' ) && function_exists( 'dirs_ix_town_is_county' ) ) {
		$cr = dirs_ix_town_is_county( (string) get_query_var( 'country' ), (string) get_query_var( 'region' ), (string) get_query_var( 'city' ) );
		if ( '' !== $cr ) {
			return $c['paged'] > 1 ? trailingslashit( $cr ) . 'page/' . (int) $c['paged'] . '/' : $cr;
		}
	}
	if ( ! $c['term'] && 1 === count( $f ) && defined( 'GEODIR_LOCATIONS_TABLE' ) && function_exists( 'dirs_ix_places_url' ) ) {
		global $wpdb;
		$k = (string) key( $f );
		$v = is_array( current( $f ) ) ? '' : (string) current( $f );
		$L = GEODIR_LOCATIONS_TABLE;
		$rows = array();
		if ( 'town' === $k ) {
			$rows = $wpdb->get_col( $wpdb->prepare( "SELECT CONCAT(country_slug,'/',region_slug,'/',city_slug) FROM {$L} WHERE city = %s", $v ) ); // phpcs:ignore
		} elseif ( 'county' === $k && ! dirs_col( 'county' ) ) { // a separate county column is not the LM region: no mapping
			$rows = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT CONCAT(country_slug,'/',region_slug) FROM {$L} WHERE region = %s", $v ) ); // phpcs:ignore
		} elseif ( 'nation' === $k ) {
			$rows = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT country_slug FROM {$L} WHERE country_slug = %s", $v ) ); // phpcs:ignore
		}
		if ( 1 === count( (array) $rows ) && 1 === (int) $c['paged'] ) {
			return dirs_ix_places_url( $rows[0] );
		}
	}
	return dirs_listing_url( $drop, $c['paged'] );
}
function dirs_listing_base_url() {
	$c = dirs_listing_ctx();
	if ( $c['term'] ) {
		return get_term_link( $c['term'] );
	}
	return $c['search'] ? dirs_search_url() : dirs_places_url();
}
/** Current URL with page reset and optional changes (used for canonical, filters, pagination). */
function dirs_listing_url( $changes = array(), $page = 1 ) {
	$args = array();
	foreach ( $_GET as $k => $v ) {
		if ( in_array( $k, array( 'paged' ), true ) ) {
			continue;
		}
		$args[ $k ] = is_array( $v ) ? implode( ',', array_map( 'sanitize_text_field', wp_unslash( $v ) ) ) : sanitize_text_field( wp_unslash( $v ) ); // checks filters travel as "a,b"
	}
	foreach ( $changes as $k => $v ) {
		if ( null === $v ) {
			unset( $args[ $k ] );
		} else {
			$args[ $k ] = $v;
		}
	}
	$base = dirs_listing_base_url();
	if ( $page > 1 ) {
		$base = trailingslashit( $base ) . 'page/' . (int) $page . '/';
	}
	return $args ? $base . '?' . http_build_query( $args, '', '&', PHP_QUERY_RFC3986 ) : $base;
}
function dirs_listing_breadcrumbs( $c ) {
	$items = array( array( 'Home', home_url( '/' ) ), array( dirs_crumb_root(), dirs_crumb_root_url() ) );
	$lm = function_exists( 'dirs_lm_place_from_global' ) ? dirs_lm_place_from_global() : null;
	// 0.3.0: a kind's pages: Home › Driving ranges › England › West Yorkshire › Leeds (each a driving-range page).
	$ck = dirs_ctx_kind_one();
	if ( '' !== $ck ) {
		$items[1] = array( (string) dirs_kind( $ck )['label'], dirs_kind_url( $ck ) );
	}
	if ( $lm && '' !== $ck && '' !== dirs_term_kind( $c['term'] ) ) {
		$cs  = ! empty( $lm['country'] ) ? dirs_country_slug( $lm['country'] ) : '';
		$pl  = array( 'country_slug' => $cs );
		foreach ( array( 'country' => '', 'region' => 'region_slug', 'city' => 'city_slug' ) as $lk => $sk ) {
			if ( empty( $lm[ $lk ] ) || '' === $cs ) {
				continue;
			}
			if ( '' !== $sk ) {
				$pl[ $sk ] = (string) $lm[ $sk ];
			}
			$items[] = array( (string) $lm[ $lk ], dirs_kind_url( $ck, $pl ) );
		}
		$lm = null;
	}
	if ( '' !== $ck && '' !== dirs_term_kind( $c['term'] ) ) {
		$c['labels']['crumb'] = array(); // the kind itself is item 2 (no "Driving ranges › Driving ranges")
	}
	if ( $lm ) {
		if ( ! empty( $lm['country'] ) && function_exists( 'dirs_country_url' ) ) { 
			$items[] = array( $lm['country'], dirs_country_url( $lm['country'] ) );
		}
		if ( ! empty( $lm['region'] ) ) {
			$items[] = array( $lm['region'], function_exists( 'dirs_county_url' ) ? dirs_county_url( $lm['region'], $lm['country'] ?? '' ) : '' );
		}
		if ( ! empty( $lm['city'] ) ) {
			$items[] = array( $lm['city'], function_exists( 'dirs_town_url' ) ? dirs_town_url( $lm['city'], $lm['region'] ) : '' );
		}
	}
	foreach ( $c['labels']['crumb'] as $cr ) {
		// Avoid duplicating county/town when the term itself is a leftover county tag.
		if ( $lm && in_array( strtolower( $cr[0] ), array( strtolower( $lm['region'] ), strtolower( $lm['city'] ), strtolower( $lm['country'] ?? '' ) ), true ) ) {
			continue;
		}
		$items[] = $cr;
	}
	$is_plain_places = ! $c['term'] && ! $c['search'] && ! $c['f'];
	$is_plain_term   = $c['term'] && ! $c['f'] && ! $c['search'];
	if ( $c['search'] ) {
		$items[] = array( 'Search results', '' );
	} elseif ( ! $is_plain_places && ! $is_plain_term ) {
		$items[] = array( $c['labels']['h1'], '' );
	}
	$n = count( $items );
	// last item is the current page: no link
	$items[ $n - 1 ][1] = '';
	return $items;
}

add_action( 'wp', function () {
	if ( ! dirs_is_listing() ) {
		return;
	}
	add_filter( 'body_class', function ( $cl ) { $cl[] = 'ds-listing-body'; return $cl; } );
	// 0.3.0: "12 driving ranges", "View driving range" on a kind's pages; "venues" for several non-golf kinds.
	$ck = dirs_ctx_kinds();
	if ( 1 === count( $ck ) && 'golf' !== $ck[0] ) {
		dirs_noun_override( dirs_kind( $ck[0] )['one'], dirs_kind( $ck[0] )['many'] );
	} elseif ( count( $ck ) > 1 && ! array_filter( $ck, 'dirs_kind_is_course' ) ) {
		dirs_noun_override( 'venue', 'venues' );
	} elseif ( ! $ck || count( $ck ) > 1 || ! dirs_kind_is_course( $ck[0] ) ) {
		// 0.3.1 (decided 8 Oct, Damon may object): a list that mixes golf courses with ranges / footgolf / crazy golf
		// never calls them all "courses": "Golf near Leeds: 5 places to play". Golf-only lists keep "courses".
		$mx = dirs_query_has_noncourse( $GLOBALS['wp_query'] );
		if ( null === $mx ) { // unexpected SQL: judge by this page's rows
			$mx = false;
			foreach ( (array) $GLOBALS['wp_query']->posts as $p ) {
				$ks = dirs_row_kinds( array( 'post_category' => (string) geodir_get_post_meta( is_object( $p ) ? $p->ID : (int) $p, 'post_category', true ) ) );
				if ( ! array_filter( $ks, 'dirs_kind_is_course' ) ) {
					$mx = true;
					break;
				}
			}
		}
		if ( $mx ) {
			list( $m1, $m2 ) = dirs_mixed_nouns();
			dirs_noun_override( $m1, $m2 );
			$GLOBALS['dirs_list_mixed'] = true;
		}
	}
	remove_action( 'wp_head', 'blockstrap_default_meta_description' );
	remove_action( 'wp_head', array( 'GeoDir_SEO', 'output_description' ) );
	add_filter( 'pre_get_document_title', 'dirs_listing_title', 2000 );
	add_filter( 'wp_robots', function ( $r ) { // 0.3.25 (Carp lesson): search / thin listing pages: noindex, follow (also after launch)
		if ( ! dirs_listing_indexable( dirs_listing_ctx() ) ) {
			$r['noindex'] = true;
			if ( empty( $r['nofollow'] ) ) {
				$r['follow'] = true;
			}
		}
		return $r;
	}, 40 );
	add_action( 'wp_head', function () {
		$c = dirs_listing_ctx();
		printf( '<meta name="description" content="%s">' . "\n", esc_attr( dirs_listing_meta_description() ) );
		if ( dirs_listing_indexable( $c ) ) {
			$cu = dirs_listing_canonical( $c );
			printf( '<link rel="canonical" href="%s">' . "\n", esc_url( $cu ) );
		} // 0.3.25: not indexable (search / filtered / thin) -> noindex, follow through wp_robots below, one robots tag only
		if ( $c['paged'] > 1 ) {
			printf( '<link rel="prev" href="%s">' . "\n", esc_url( dirs_listing_url( array(), $c['paged'] - 1 ) ) );
		}
		if ( $c['paged'] < $c['pages'] ) {
			printf( '<link rel="next" href="%s">' . "\n", esc_url( dirs_listing_url( array(), $c['paged'] + 1 ) ) );
		}
		$list = array();
		foreach ( dirs_listing_breadcrumbs( $c ) as $i => $b ) {
			$it = array( '@type' => 'ListItem', 'position' => $i + 1, 'name' => $b[0] );
			if ( $b[1] ) {
				$it['item'] = $b[1];
			}
			$list[] = $it;
		}
		echo '<script type="application/ld+json">' . wp_json_encode( array( '@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => $list ), DIRS_JSON_SCRIPT ) . "</script>\n";
		// ItemList: the venues on this page, in the order shown (positions match the card numbers).
		$off   = ( $c['paged'] - 1 ) * $c['per_page'];
		$items = array();
		foreach ( array_slice( $c['ids'], $off, $c['per_page'] ) as $i => $pid ) {
			$items[] = array( '@type' => 'ListItem', 'position' => $off + $i + 1, 'url' => get_permalink( $pid ), 'name' => html_entity_decode( get_the_title( $pid ), ENT_QUOTES ) );
		}
		if ( $items ) {
			echo '<script type="application/ld+json">' . wp_json_encode( array( '@context' => 'https://schema.org', '@type' => 'ItemList', 'name' => wp_strip_all_tags( $c['labels']['h1'] ), 'numberOfItems' => $c['total'], 'itemListElement' => $items ), DIRS_JSON_SCRIPT ) . "</script>\n";
		}
	}, 3 );
	add_action( 'wp_enqueue_scripts', function () {
		dirs_enqueue_js( 'dirs-listings', 'assets/js/listings.js', array( 'dirs' ) );
	}, 30 );
} );

/* ---------- rendering ---------- */
function dirs_haversine( $la1, $lo1, $la2, $lo2 ) {
	$r = 3958.8;
	$a = sin( deg2rad( $la2 - $la1 ) / 2 ) ** 2 + cos( deg2rad( $la1 ) ) * cos( deg2rad( $la2 ) ) * sin( deg2rad( $lo2 - $lo1 ) / 2 ) ** 2;
	return 2 * $r * asin( min( 1, sqrt( $a ) ) );
}
function dirs_result_card( $r, $num, $c ) {
	list( $ic, $cls ) = dirs_type_icon( $r );
	$chips  = dirs_closure_chip( $r );
	$chips .= dirs_status_badge_html( $r ); // never repeats the closure chip (weather.php)
	if ( dirs_vtype( $r ) ) {
		$chips .= '<span class="ds-chip g">' . esc_html( dirs_vtype( $r ) ) . '</span>';
	}
	// 0.3.0: the venue's other activities ("Driving range" on a golf club with a range), not the page's own kind.
	$pk = dirs_primary_kind( $r );
	$xk = array_diff( dirs_row_kinds( $r ), array( $pk, 'golf' ), dirs_ctx_kinds() );
	foreach ( array_slice( array_values( $xk ), 0, 2 ) as $k ) {
		$chips .= '<span class="ds-chip k">' . esc_html( (string) dirs_kind( $k )['chip'] ) . '</span>';
	}
	if ( 'golf' !== $pk && in_array( 'golf', dirs_row_kinds( $r ), true ) && ! in_array( 'golf', dirs_ctx_kinds(), true ) ) {
		$chips .= '<span class="ds-chip k">' . esc_html( (string) dirs_kind( 'golf' )['chip'] ) . '</span>';
	}
	if ( dirs_booking_url( $r ) && ! dirs_is_closed( $r ) ) {
		$chips .= '<span class="ds-chip bk">' . dirs_icon( 'ticket' ) . esc_html( (string) dirs_cfg( 'booking.label', 'Book online' ) ) . '</span>';
	}
	// Ticked 'checks' options (up to 3), so each card shows why it matched.
	$fch = array();
	foreach ( dirs_filter_defs() as $k => $d ) {
		if ( 'checks' === ( $d['ui'] ?? '' ) && 'category' !== ( $d['rule'] ?? '' ) ) {
			foreach ( (array) ( $c['f'][ $k ] ?? array() ) as $v ) {
				$fch[] = dirs_filter_chip( $k, $v );
			}
		}
	}
	foreach ( array_slice( $fch, 0, 3 ) as $x ) {
		$chips .= '<span class="ds-chip fc">' . dirs_icon( 'check' ) . esc_html( $x ) . '</span>';
	}
	$facts = '';
	foreach ( dirs_price_rows( $r ) as $row ) {
		$facts .= '<div' . ( 'Prices' === $row[0] ? ' class="np"' : '' ) . '><dt>' . esc_html( $row[0] ) . '</dt><dd>' . wp_kses( $row[1], array( 'small' => array() ) ) . '</dd></div>';
	}
	$golf_only = dirs_is_golf( $r ) ? array() : (array) dirs_cfg( 'venue.golf_only', array() ); // 0.3.0: no "Par 64" on crazy golf
	foreach ( (array) dirs_cfg( 'venue.strip', array() ) as $fk => $fmt ) {
		if ( dirs_has( $r[ $fk ] ?? '' ) && ! in_array( $fk, $golf_only, true ) ) {
			$facts .= '<div><dd>' . esc_html( sprintf( $fmt, dirs_strip_val( $r[ $fk ] ) ) ) . '</dd></div>';
		}
	}
	$dist = '';
	if ( $c['loc'] && is_numeric( $r['latitude'] ) ) {
		$dist = '<span class="ds-dist">' . esc_html( dirs_miles_away( dirs_haversine( $c['lat'], $c['lon'], (float) $r['latitude'], (float) $r['longitude'] ) ) ) . '</span>';
	}
	$summary = trim( wp_strip_all_tags( (string) $r['post_content'] ) );
	$summary = '' !== $summary ? '<p class="ds-sum">' . esc_html( wp_trim_words( $summary, 45, '…' ) ) . '</p>' : '';
	$title   = html_entity_decode( $r['post_title'], ENT_QUOTES );
	return sprintf(
		'<li class="ds-row" id="v-%1$d" data-id="%1$d"><span class="ds-num" aria-hidden="true">%2$d</span><div class="ds-rh"><span class="ds-ticon %3$s" aria-hidden="true">%4$s</span><div class="ds-tt"><div class="ds-top"><h2><a class="ds-rlink" href="%5$s"><span class="ds-sr">%2$d. </span>%6$s</a></h2>%7$s</div><p class="ds-rloc">%8$s</p>%12$s</div></div><div class="ds-tags">%9$s</div>%10$s%11$s<div class="ds-rf">%13$s<span class="ds-vlink" aria-hidden="true">View %14$s ›</span></div></li>',
		(int) $r['post_id'], $num, esc_attr( $cls ), dirs_icon( $ic ), esc_url( get_permalink( $r['post_id'] ) ), esc_html( $title ), $dist, esc_html( dirs_place_line( $r ) ), $chips,
		$facts ? '<dl class="ds-facts">' . $facts . '</dl>' : '', $summary,
		dirs_sp_lake_note( $r['post_id'], $c ) . dirs_card_checked( $r ), // "Has a course called …" + MR round 3 "last checked" badge
		dirs_card_tools( $r['post_id'], $title ),
		// "View course" on a golf club even on the driving-ranges page; "View driving range" on a range.
		esc_html( ( '' !== $pk && 'golf' !== $pk ) ? (string) dirs_kind( $pk )['one'] : (string) dirs_cfg( 'nouns.one', 'listing' ) )
	);
}

/** MR round 3: "Checked Mon YYYY" on result cards: the date the listing was last checked on the venue's own website. */
function dirs_card_checked( $r ) {
	$d = substr( (string) dirs_v( $r, 'last_checked' ), 0, 10 );
	if ( ! preg_match( '/^\d{4}-\d\d-\d\d$/', $d ) ) {
		return '';
	}
	return '<p class="ds-lchk">Last checked <time datetime="' . esc_attr( $d ) . '">' . esc_html( wp_date( 'j M Y', strtotime( $d . ' 12:00:00' ) ) ) . '</time></p>';
}

/** Filter args as URL args (checks filters as "a,b"). */
function dirs_filter_args( $f ) {
	$a = array();
	foreach ( $f as $k => $v ) {
		$a[ $k ] = is_array( $v ) ? implode( ',', $v ) : $v;
	}
	return $a;
}
/** Query string for /dirs/v1/points so the map endpoint returns the same filtered set as the page. */
function dirs_points_query( $c ) {
	$a = dirs_filter_args( $c['f'] );
	if ( $c['term'] ) {
		$a['term'] = (int) $c['term']->term_id;
	}
	if ( $c['loc'] ) {
		$a['lat']  = round( $c['lat'], 5 );
		$a['lon']  = round( $c['lon'], 5 );
		$a['dist'] = $c['dist'];
	}
	return http_build_query( $a, '', '&', PHP_QUERY_RFC3986 );
}

/** $short: optional value => shorter label used on phones (narrow layout, swapped in by listings.js via data-short).
 *  $xs: optional value => shortest label for very narrow phones (≤380px, data-xs). */
function dirs_select( $name, $label, $opts, $cur, $any, $short = array(), $xs = array() ) {
	$h = sprintf( '<label class="ds-dd%s"><span class="ds-sr">%s</span><select name="%s" data-autosubmit>', '' !== (string) $cur ? ' on' : '', esc_html( $label ), esc_attr( $name ) );
	if ( null !== $any ) {
		$h .= '<option value="">' . esc_html( $any ) . '</option>';
	}
	foreach ( $opts as $v => $t ) {
		$h .= sprintf( '<option value="%s"%s%s>%s</option>', esc_attr( $v ), selected( (string) $cur, (string) $v, false ), ( isset( $short[ $v ] ) ? ' data-short="' . esc_attr( $short[ $v ] ) . '"' : '' ) . ( isset( $xs[ $v ] ) ? ' data-xs="' . esc_attr( $xs[ $v ] ) . '"' : '' ), esc_html( $t ) );
	}
	return $h . '</select></label>';
}

/** Yes/any filter as a checkbox toggle (ticked = yes). */
function dirs_toggle( $name, $label, $on, $any_hidden = false ) {
	return ( $any_hidden ? '<input type="hidden" name="' . esc_attr( $name ) . '" value="any">' : '' ) .
		'<label class="ds-tog' . ( $on ? ' on' : '' ) . '"><input type="checkbox" name="' . esc_attr( $name ) . '" value="yes"' . checked( $on, true, false ) . ' data-autosubmit><span>' . esc_html( $label ) . '</span></label>';
}

function dirs_render_listings() {
	if ( function_exists( 'dirs_is_country_hub' ) && dirs_is_country_hub() && function_exists( 'dirs_render_location_country' ) ) {
		$loc = dirs_country_hub_loc();
		return $loc ? dirs_render_location_country( $loc ) : '';
	}
	if ( ! dirs_is_listing() ) {
		return '';
	}
	global $wpdb;
	$c   = dirs_listing_ctx();
	$f   = $c['f'];
	$L   = $c['labels'];
	$q   = $c['q'];
	$off = ( $c['paged'] - 1 ) * $c['per_page'];

	// Page rows (GeoDirectory's own page of results, in its order).
	// (With a block theme GD swaps the main query's posts for its archive page, so slice the full ID list.)
	$page_ids = array_slice( $c['ids'], $off, $c['per_page'] );
	$rows     = array();
	if ( $page_ids ) {
		$res = $wpdb->get_results( 'SELECT d.*, p.post_title, p.post_content, p.post_modified FROM ' . dirs_table() . " d JOIN {$wpdb->posts} p ON p.ID = d.post_id WHERE d.post_id IN (" . implode( ',', $page_ids ) . ')', ARRAY_A );
		foreach ( $res as $r ) {
			$rows[ (int) $r['post_id'] ] = $r;
		}
	}
	// Numbers follow the position in the full result set.
	$pos   = array_flip( $c['ids'] );
	$cards = '';
	$pnum  = array();
	foreach ( $page_ids as $i => $id ) {
		if ( ! isset( $rows[ $id ] ) ) {
			continue;
		}
		$num         = isset( $pos[ $id ] ) ? $pos[ $id ] + 1 : $off + $i + 1;
		$pnum[ $id ] = $num;
		$cards      .= dirs_result_card( $rows[ $id ], $num, $c );
	}

	// Breadcrumbs.
	$bc = array();
	foreach ( dirs_listing_breadcrumbs( $c ) as $b ) {
		$bc[] = $b[1] ? '<a href="' . esc_url( $b[1] ) . '">' . esc_html( $b[0] ) . '</a>' : '<span aria-current="page">' . esc_html( $b[0] ) . '</span>';
	}

	// Search box (keeps the typed keyword or place).
	$sval = '' !== $c['kw'] ? $c['kw'] : $c['near'];
	if ( '' === (string) $sval && ! empty( $GLOBALS['dirs_near_ambig']['q'] ) ) {
		$sval = $GLOBALS['dirs_near_ambig']['q']; // 0.3.4: keep "Bangor" in the box while the visitor picks one
	}
	if ( ! empty( $GLOBALS['dirs_intent']['orig'] ) ) {
		$sval = $GLOBALS['dirs_intent']['orig']; // the words as typed
	}

	// Filter form, built from config 'filters'.
	$hidden = '';
	if ( $c['search'] ) {
		foreach ( array( 'geodir_search' => '1', 'stype' => 'gd_place', 's' => $c['kw'], 'snear' => $c['near'], 'sgeo_lat' => $c['loc'] ? $c['lat'] : '', 'sgeo_lon' => $c['loc'] ? $c['lon'] : '' ) as $k => $v ) {
			$hidden .= sprintf( '<input type="hidden" name="%s" value="%s">', esc_attr( $k ), esc_attr( $v ) );
		}
	}
	foreach ( array( 'town', 'county', 'nation' ) as $k ) {
		if ( isset( $f[ $k ] ) ) {
			$hidden .= sprintf( '<input type="hidden" name="%s" value="%s">', $k, esc_attr( $f[ $k ] ) );
		}
	}
	$nf    = 0;
	$parts = array( 'checks' => '', 'select' => '', 'toggle' => '' );
	$ctxk = dirs_ctx_kinds();
	foreach ( dirs_filter_defs() as $k => $d ) {
		$ui  = $d['ui'] ?? 'toggle';
		$cur = $f[ $k ] ?? null;
		// 0.3.0: golf-only filters (green fee, handicap...) are left off driving range / crazy golf pages (kept while active).
		if ( $ctxk && isset( $d['kinds'] ) && null === $cur && ! array_intersect( $ctxk, (array) $d['kinds'] ) ) {
			continue;
		}
		if ( 'checks' === $ui ) {
			$on  = (array) ( $cur ?? array() );
			$nf += count( $on );
			$cb  = '';
			$cnts = ! empty( $d['counts'] ) ? dirs_option_counts( $k, $c['ids'] ) : null; // 0.3.32
			foreach ( dirs_filter_options( $k ) as $ok => $ol ) {
				$ticked = in_array( (string) $ok, $on, true );
				if ( ! $ticked && ( in_array( (string) $ok, (array) ( $d['hide_options'] ?? array() ), true ) || ( null !== $cnts && empty( $cnts[ $ok ] ) ) ) ) {
					continue; // URL-only option, or nothing in this list has it
				}
				$cb .= sprintf( '<label class="ds-cb"><input type="checkbox" name="%s[]" value="%s"%s> %s%s</label>', esc_attr( $k ), esc_attr( $ok ), checked( $ticked, true, false ), esc_html( $ol ), null !== $cnts ? ' <span class="ds-cnt">(' . esc_html( number_format_i18n( (int) ( $cnts[ $ok ] ?? 0 ) ) ) . ')</span>' : '' );
			}
			if ( '' === $cb ) {
				continue;
			}
			$parts['checks'] .= '<details class="ds-dd ds-facd' . ( $on ? ' on' : '' ) . '"><summary>' . esc_html( $d['label'] ?? $k ) . ( $on ? ' (' . count( $on ) . ')' : '' ) . '</summary><div class="ds-facl"><p class="ds-note">' . esc_html( (string) ( $d['note'] ?? 'Tick one or more. Only ' . dirs_n( 'many' ) . ' where it is recorded.' ) ) . '</p>' . $cb . '<button type="submit" class="ds-apply-s">Apply</button></div></details>';
		} elseif ( 'select' === $ui ) {
			$nf += null !== $cur ? 1 : 0;
			$parts['select'] .= dirs_select( $k, (string) ( $d['label'] ?? $k ), dirs_filter_options( $k ), (string) ( $cur ?? '' ), (string) ( $d['any'] ?? 'Any' ) );
		} else {
			$nf += null !== $cur ? 1 : 0;
			$parts['toggle'] .= dirs_toggle( $k, (string) ( $d['label'] ?? $k ), null !== $cur );
		}
	}
	$sorts = dirs_sort_options( $c['loc'], '' !== $c['kw'] );
	$scur  = sanitize_key( $_GET['sort_by'] ?? '' ); // phpcs:ignore
	if ( '' === $scur || ! isset( $sorts[ $scur ] ) ) {
		$scur = $c['loc'] ? 'distance_asc' : ( '' !== $c['kw'] ? 'search_best' : 'az' );
	}
	$radius = '';
	if ( $c['loc'] ) {
		$ro = array();
		foreach ( array( 5, 10, 25, 50 ) as $m ) {
			$ro[ $m ] = 'Within ' . dirs_miles_n( $m );
		}
		$dcur = (string) dirs_num( $c['dist'] );
		if ( ! isset( $ro[ $dcur ] ) ) {
			$ro[ $dcur ] = 'Within ' . dirs_miles_n( $dcur );
		}
		$radius = dirs_select( 'dist', 'Distance', $ro, $dcur, null );
	}
	$clear = $nf ? '<a class="ds-clear" href="' . esc_url( dirs_listing_url( array_fill_keys( dirs_filter_keys(), null ) ) ) . '">Clear filters</a>' : '';
	$form  = '<form class="ds-filters" method="get" action="' . esc_url( dirs_listing_base_url() ) . '" data-ds-filters>' . $hidden
		. '<button type="button" class="ds-fbtn" aria-expanded="false" aria-controls="ds-fpanel">' . dirs_icon( 'filter' ) . 'Filters' . ( $nf ? ' <b>' . $nf . '</b>' : '' ) . '</button>'
		. '<div class="ds-fpanel" id="ds-fpanel" role="group" aria-labelledby="ds-fhead"><div class="ds-fhead"><p id="ds-fhead">Filters</p><button type="button" class="ds-fclose">Close<span class="ds-sr"> filters</span></button></div>'
		. $parts['select'] . ( '' !== $parts['toggle'] ? '<div class="ds-togs">' . $parts['toggle'] . '</div>' : '' ) . $parts['checks'] . $radius
		. '<div class="ds-factions"><button type="submit" class="ds-apply" data-kw="' . ( '' !== $c['kw'] ? '1' : '' ) . '">' . esc_html( '' !== $c['kw'] ? 'Show ' . dirs_n( 'many' ) : 'Show ' . dirs_count_noun( $c['total'] ) ) . '</button>' . $clear . '</div></div>'
		. '<div class="ds-sortw">' . dirs_select( 'sort_by', 'Sort by', $sorts, $scur, null, array( 'price_asc' => 'Cheapest' ), array( 'az' => 'A–Z', 'post_modified_desc' => 'Recent', 'search_best' => 'Best', 'price_asc' => 'Cheapest' ) ) . '</div>'
		. '</form>';

	// Count line.
	$from = $c['total'] ? $off + 1 : 0;
	$to   = min( $c['total'], $off + $c['per_page'] );
	$cnt  = ( 0 === (int) $c['total'] && ! empty( $GLOBALS['dirs_near_ambig']['only'] ) ) ? esc_html( 'Choose a place to see the ' . dirs_n( 'many' ) . ' near it' ) : '<b>' . esc_html( dirs_count_noun( $c['total'] ) ) . '</b>' . ( $c['loc'] ? ' within ' . dirs_miles_n( dirs_num( $c['dist'] ) ) : '' ) . ' · ' . esc_html( strtolower( $sorts[ $scur ] ) === 'distance' ? 'nearest first' : 'sorted by ' . strtolower( $sorts[ $scur ] ) );

	// Pagination (real links).
	$pag = '';
	if ( $c['pages'] > 1 ) {
		// 0.3.34 (indexing lesson #6): numbered paging. First, last, two either side, and every 10th page, so no page of a
		// long list is more than a few clicks from page 1 (was a next-only chain to depth 115).
		$want = array( 1, $c['pages'] );
		for ( $p = $c['paged'] - 2; $p <= $c['paged'] + 2; $p++ ) {
			$want[] = $p;
		}
		for ( $p = ( $c['pages'] <= 15 ? 1 : 10 ); $p < $c['pages']; $p += ( $c['pages'] <= 15 ? 1 : 10 ) ) { // up to 15 pages: every number
			$want[] = $p;
		}
		$want  = array_values( array_unique( array_filter( $want, function ( $p ) use ( $c ) { return $p >= 1 && $p <= $c['pages']; } ) ) );
		sort( $want );
		$links = array();
		if ( $c['paged'] > 1 ) {
			$links[] = '<a class="prev page-numbers" href="' . esc_url( dirs_listing_url( array(), $c['paged'] - 1 ) ) . '">‹ Previous</a>';
		}
		$last = 0;
		foreach ( $want as $p ) {
			if ( $last && $p > $last + 1 ) {
				$links[] = '<span class="page-numbers dots">…</span>';
			}
			$links[] = $p === (int) $c['paged'] ? '<span aria-current="page" class="page-numbers current">' . $p . '</span>' : '<a class="page-numbers" href="' . esc_url( dirs_listing_url( array(), $p ) ) . '">' . $p . '</a>';
			$last    = $p;
		}
		if ( $c['paged'] < $c['pages'] ) {
			$links[] = '<a class="next page-numbers" href="' . esc_url( dirs_listing_url( array(), $c['paged'] + 1 ) ) . '">Next ›</a>';
		}
		$pag = '<nav class="ds-pag" aria-label="Pages"><p>Showing ' . $from . '–' . $to . ' of ' . number_format_i18n( $c['total'] ) . '</p><ul><li>' . implode( '</li><li>', $links ) . '</li></ul></nav>';
		// JS may enhance this later (load next page in place + history.pushState), keeping these links as the fallback.
	} elseif ( $c['total'] ) {
		$pag = '<nav class="ds-pag" aria-label="Pages"><p>Showing ' . $from . '–' . $to . ' of ' . number_format_i18n( $c['total'] ) . '</p></nav>';
	}

	// 0.3.34 (indexing lesson #1): the plain /places/<c>/<r>/[<t>/] list is the canonical copy, so it carries the
	// "Near {Town}" and "What's here" sections and the "N in X, and M more within 10 miles" intro (was /location/ only).
	$area   = array( '', '', '', array() );
	$glance = '';
	if ( ! $c['term'] && ! $c['search'] && ! $f && 1 === (int) $c['paged'] && '' !== (string) get_query_var( 'region' ) && function_exists( 'dirs_area_sections' ) ) {
		$aloc = dirs_loc_from_slugs( (string) get_query_var( 'country' ), (string) get_query_var( 'region' ), (string) get_query_var( 'city' ) );
		if ( $aloc ) {
			$area = dirs_area_sections( $aloc, $c['ids'], $c['total'] + 1 );
			$glance = function_exists( 'dirs_location_glance_html' ) ? dirs_location_glance_html( $aloc, $c['ids'] ) : ''; // 0.3.52
			// 0.3.48: the factual Q&As (+ FAQPage JSON-LD with the same text) belong on this canonical copy too; they were
			// only on the non-canonical /location/ hub, and the JSON-LD was never printed anywhere.
			if ( function_exists( 'dirs_location_faq_html' ) ) {
				$area[2] .= dirs_location_faq_html( $aloc, $c['ids'] );
				$fld      = dirs_location_faq_jsonld( $aloc, $c['ids'] );
				if ( $fld ) {
					$area[2] .= '<script type="application/ld+json">' . wp_json_encode( $fld, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG ) . '</script>';
				}
			}
		}
	}

	$mapdata = array(
		'near'   => $area[3],
		'ids'    => $c['ids'],
		'page'   => (object) $pnum,
		'center' => $c['loc'] ? array( $c['lat'], $c['lon'] ) : null,
		'radius' => $c['loc'] ? $c['dist'] : null,
		'q'      => dirs_points_query( $c ),
	);

	// Filters kept when "Near me" switches to a distance search.
	$keepa = array_diff_key( dirs_filter_args( $f ), array_flip( array( 'town', 'county', 'nation' ) ) );
	$keep  = $keepa ? http_build_query( $keepa ) : '';
	$ph    = (string) dirs_cfg( 'copy.search_placeholder', 'Search' );

	ob_start();
	?>
<div class="ds ds-list-page">
	<div class="ds-wrap">
		<nav class="ds-crumb" aria-label="Breadcrumb"><?php echo implode( ' <span aria-hidden="true">›</span> ', $bc ); // phpcs:ignore ?></nav>
		<div class="ds-ttl"><span class="ds-ttl-ic" aria-hidden="true"><?php echo dirs_icon( 'pin' ); // phpcs:ignore ?></span><h1><?php echo esc_html( $L['h1'] ); ?></h1></div>
		<p class="ds-intro"><?php $GLOBALS['dirs_area_intro'] = $area[0]; echo dirs_listing_intro( $c ); // escaped inside // phpcs:ignore ?></p><?php echo $glance; // 0.3.52, escaped inside // phpcs:ignore ?>
		<div class="ds-lbar">
			<form class="ds-search ds-search-sm" role="search" action="<?php echo esc_url( dirs_search_url() ); ?>" method="get" data-ds-search>
				<input type="hidden" name="geodir_search" value="1"><input type="hidden" name="stype" value="gd_place"><input type="hidden" name="snear" value=""><input type="hidden" name="sgeo_lat" value=""><input type="hidden" name="sgeo_lon" value="">
				<label class="ds-sr" for="ds-s"><?php echo esc_html( $ph ); ?></label><?php echo dirs_icon( 'search' ); // phpcs:ignore ?>
				<input id="ds-s" type="search" name="s" value="<?php echo esc_attr( $sval ); ?>" data-ds-af placeholder="<?php echo esc_attr( $ph ); ?>" autocomplete="off">
				<button type="submit">Search</button>
			</form>
			<button type="button" class="ds-nearbtn" data-ds-near data-ds-keep="<?php echo esc_attr( $keep ); ?>"><?php echo dirs_icon( 'pin' ); // phpcs:ignore ?>Near me</button>
		</div>
		<?php if ( ! empty( $GLOBALS['dirs_near_ambig'] ) && function_exists( 'dirs_near_ambig_msg' ) ) : ?>
		<p class="ds-msg" role="status" aria-live="polite"><?php echo esc_html( dirs_near_ambig_msg() ); ?></p>
		<?php elseif ( ! empty( $GLOBALS['dirs_geo_fail'] ) ) : ?>
		<?php if ( ! empty( $GLOBALS['dirs_geo_fail_ni'] ) ) : ?>
		<p class="ds-msg" role="status" aria-live="polite">Distances from Northern Ireland postcodes aren’t available yet, so here are all the <?php echo esc_html( dirs_n( 'many' ) ); ?> in Northern Ireland. Type a town (for example “Enniskillen”) to see the nearest first.</p>
		<?php else : ?>
		<p class="ds-msg" role="status" aria-live="polite">We couldn’t find “<?php echo esc_html( $GLOBALS['dirs_geo_fail'] ); ?>”, showing all <?php echo esc_html( dirs_n( 'many' ) ); ?>. Check the postcode or try a nearby town.</p>
		<?php endif; ?>
		<?php else : ?>
		<p class="ds-msg" role="status" aria-live="polite" hidden></p>
		<?php endif; ?>
		<?php echo dirs_quick_chips( $c ); // escaped inside // phpcs:ignore ?>
		<?php echo dirs_stay_chips( $c ); // 0.3.32, escaped inside // phpcs:ignore ?>
		<?php echo dirs_sp_intent_note( $c, $keep ); // escaped inside // phpcs:ignore ?>
		<?php echo $form; // phpcs:ignore ?>
		<?php echo dirs_active_chips( $c ); // escaped inside // phpcs:ignore ?>
		<p class="ds-count" id="ds-count"><?php echo $cnt; // phpcs:ignore ?></p>
		<?php echo dirs_radius_links( $c ); // 0.3.38, escaped inside // phpcs:ignore ?>
		<?php echo dirs_near_town_line( $c ); // 0.3.38, escaped inside // phpcs:ignore ?>
		<?php if ( ! function_exists( 'dirs_maps_on' ) || dirs_maps_on() ) : ?>
		<button type="button" class="ds-maptog" aria-pressed="false"><span class="im"><?php echo dirs_icon( 'map' ); // phpcs:ignore ?>Map</span><span class="il"><?php echo dirs_icon( 'list' ); // phpcs:ignore ?>List</span></button>
		<?php endif; ?>
		<div class="ds-lay<?php echo ( function_exists( 'dirs_maps_on' ) && ! dirs_maps_on() ) ? ' ds-lay-nomap' : ''; ?>">
			<div class="ds-listcol">
				<?php echo ( $c['search'] && '' !== $c['kw'] && 1 === $c['paged'] && function_exists( 'dirs_club_search_html' ) ) ? dirs_club_search_html( $c['kw'] ) : ''; // group hubs first (escaped inside) // phpcs:ignore ?>
				<?php echo ( 1 === $c['paged'] && function_exists( 'dirs_near_cards' ) ) ? dirs_near_cards() : ''; // 0.3.4 choice cards for a typed place that is more than one place (escaped inside) // phpcs:ignore ?>
				<?php
				if ( $c['search'] && 1 === $c['paged'] && empty( $GLOBALS['dirs_near_ambig'] ) ) { // town / county / place cards (escaped inside)
					$ix = $GLOBALS['dirs_intent'] ?? array();
					$ca = dirs_filter_args( (array) ( $ix['f'] ?? array() ) );
					echo '' !== $c['kw'] ? dirs_sp_area_cards( $c['kw'], $ca ) : ( ! empty( $ix['card'] ) ? dirs_sp_area_cards( $ix['card'] ) : '' ); // phpcs:ignore
				}
				?>
				<?php echo dirs_sp_fix_note( $c ); // close spellings (escaped inside) // phpcs:ignore ?>
				<?php if ( $cards ) : ?>
				<ol class="ds-list" aria-labelledby="ds-count"><?php echo $cards; // phpcs:ignore ?></ol>
				<?php else : ?>
				<?php echo dirs_no_results( $c['kw'], $c ); // escaped inside // phpcs:ignore ?>
				<?php endif; ?>
				<?php echo $pag; // phpcs:ignore ?>
				<?php echo $area[1] . $area[2]; // 0.3.34 Near + What's here (escaped inside) // phpcs:ignore ?>
			</div>
			<?php if ( ! function_exists( 'dirs_maps_on' ) || dirs_maps_on() ) : ?>
			<aside class="ds-mapcol" aria-label="Map of results">
				<button type="button" class="ds-keyb" aria-expanded="false" aria-controls="ds-key">Key</button>
				<div class="ds-key" id="ds-key" hidden><span><i class="k1"></i>Results on this page (numbered)</span><span><i class="k2"></i>Other results (all pages)</span><span><i class="k1 kk"></i>Numbered results close together – select to spread out</span><span><i class="k3"></i>Group of other results – select to zoom in</span><?php echo $area[3] ? '<span><i class="k2 kn"></i>Nearby, in other towns (lighter)</span>' : ''; ?><?php echo dirs_kind_key_html(); // escaped inside // phpcs:ignore ?></div>
				<div class="ds-lmap" data-ds-lmap>
					<p class="ds-map-ph">Map of <?php echo esc_html( dirs_count_noun( $c['total'] ) ); ?> loads here.</p>
				</div>
			</aside>
			<?php endif; ?>
		</div>
	</div>
	<?php if ( ! function_exists( 'dirs_maps_on' ) || dirs_maps_on() ) : ?>
	<script type="application/json" id="ds-mapdata"><?php echo dirs_json_script( $mapdata ); ?></script>
	<?php endif; ?>
</div>
	<?php
	return ob_get_clean();
}

/**
 * 0.3.32: how many listings in $ids have each option of a 'checks' filter whose options map to a multiselect column
 * (index 3: array( column, values )). Same FIND_IN_SET test as dirs_filter_sql(), so a count always matches the list.
 */
function dirs_option_counts( $k, $ids ) {
	global $wpdb;
	$d   = dirs_filter_defs()[ $k ] ?? array();
	$out = array();
	$ids = array_filter( array_map( 'intval', (array) $ids ) );
	if ( ! $ids ) {
		return $out;
	}
	$sel = array();
	foreach ( (array) ( $d['options'] ?? array() ) as $ok => $o ) {
		$map = $o[3] ?? null;
		if ( ! is_array( $map ) || '@kind' === ( $map[0] ?? '' ) || ! dirs_col( (string) $map[0] ) ) {
			continue;
		}
		$or = array();
		foreach ( (array) $map[1] as $mv ) {
			$or[] = $wpdb->prepare( "FIND_IN_SET(%s, REPLACE(LOWER(d.{$map[0]}), ' ', '')) > 0", strtolower( (string) $mv ) ); // position, so > 0
		}
		$sel[] = 'SUM((' . implode( ' OR ', $or ) . ')) AS `' . sanitize_key( $ok ) . '`';
	}
	if ( ! $sel ) {
		return $out;
	}
	$row = $wpdb->get_row( 'SELECT ' . implode( ', ', $sel ) . ' FROM ' . dirs_table() . ' d WHERE d.post_id IN (' . implode( ',', $ids ) . ')', ARRAY_A ); // phpcs:ignore
	foreach ( (array) $row as $ok => $n ) {
		$out[ $ok ] = (int) $n;
	}
	return $out;
}
/** 0.3.32: "Places to stay" chip row with live counts for the current list; chips at 0 are hidden, no row when all are. */
function dirs_stay_chips( $c ) {
	$defs = dirs_filter_defs();
	if ( empty( $defs['stay'] ) || empty( $c['ids'] ) ) {
		return '';
	}
	$ctxk = function_exists( 'dirs_ctx_kinds' ) ? dirs_ctx_kinds() : array();
	$cur  = (array) ( $c['f']['stay'] ?? array() );
	if ( $ctxk && ! $cur && ! array_intersect( $ctxk, (array) $defs['stay']['kinds'] ) ) {
		return '';
	}
	$cnt = dirs_option_counts( 'stay', $c['ids'] );
	$h   = '';
	foreach ( dirs_filter_options( 'stay' ) as $ok => $ol ) {
		$on = in_array( (string) $ok, $cur, true );
		if ( ! $on && empty( $cnt[ $ok ] ) ) {
			continue;
		}
		$url = dirs_listing_url( array( 'stay' => $on ? null : (string) $ok ) );
		$h  .= '<a class="ds-qchip' . ( $on ? ' on' : '' ) . '" href="' . esc_url( $url ) . '"' . ( $on ? ' aria-current="true"' : '' ) . '><span>' . esc_html( $ol ) . '</span> <span class="ds-cnt">' . esc_html( number_format_i18n( (int) ( $cnt[ $ok ] ?? 0 ) ) ) . '</span>' . ( $on ? '<span class="ds-sr"> (on, select to turn off)</span><span class="x" aria-hidden="true">✓</span>' : '' ) . '</a>';
	}
	return '' !== $h ? '<nav class="ds-qchips ds-staychips" aria-label="Places to stay"><span class="ds-qlab">Places to stay</span>' . $h . '</nav>' : '';
}

/**
 * 0.3.38 (Damon 27 Oct, Carp parity): radius links on a location search, "Within: 5 · 10 · 15 · 25 · 50 miles" (plain links,
 * no JS; the current radius is marked). 15 is shown only for postcode searches (their default).
 */
function dirs_radius_links( $c ) {
	if ( empty( $c['loc'] ) ) {
		return '';
	}
	$cur  = (int) round( (float) $c['dist'] );
	$opts = array( 5, 10, 25, 50 );
	if ( ! in_array( $cur, $opts, true ) && $cur > 0 ) {
		$opts[] = $cur;
		sort( $opts );
	}
	$h = '';
	foreach ( $opts as $m ) {
		$on = $m === $cur;
		$h .= '<a class="ds-rad' . ( $on ? ' on' : '' ) . '" href="' . esc_url( dirs_listing_url( array( 'dist' => $m, 'sort_by' => 'distance_asc' ) ) ) . '"' . ( $on ? ' aria-current="true"' : '' ) . '>' . esc_html( dirs_miles_n( $m ) ) . '</a>';
	}
	return '<nav class="ds-rads" aria-label="Search radius"><span class="ds-rads-l">Within:</span>' . $h . '</nav>';
}

/**
 * 0.3.38 (Carp ukfd_nb_town_near_point): on a postcode or place search, the nearest town page (centre within 3 miles)
 * with its count and neighbours: "You're near Gravesend: 2 courses in town, plus 17 more within 10 miles."
 */
function dirs_near_town_line( $c ) {
	if ( empty( $c['loc'] ) || ! isset( $_GET['sgeo_lat'], $_GET['sgeo_lon'] ) || ! function_exists( 'dirs_area_near_info' ) ) { // phpcs:ignore
		return '';
	}
	$la   = (float) $_GET['sgeo_lat']; // phpcs:ignore
	$lo   = (float) $_GET['sgeo_lon']; // phpcs:ignore
	$near = strtolower( trim( explode( ',', (string) ( $c['near'] ?? '' ) )[0] ) );
	$best = null;
	$bd   = 3.0;
	foreach ( (array) ( dirs_search_index()['a'] ?? array() ) as $a ) {
		if ( 1 !== (int) $a[4] || isset( $a[8] ) ) {
			continue;
		}
		$path = trim( preg_replace( '#^/(?:location|places|' . preg_quote( dirs_places_path(), '#' ) . ')/#', '', untrailingslashit( (string) $a[2] ) . '/' ), '/' );
		$nb   = dirs_area_near_info( $path );
		if ( null === $nb[1] ) {
			continue;
		}
		$d = dirs_near_mi( $la, $lo, $nb[1], $nb[2] );
		if ( $d < $bd ) {
			$bd   = $d;
			$best = array( $a, $nb );
		}
	}
	if ( ! $best || strtolower( (string) $best[0][0] ) === $near ) {
		return ''; // no town page close by, or this is that town's own search (its page link is in the intro)
	}
	list( $a, $nb ) = $best;
	$txt = sprintf( '%s in town', dirs_count_noun( (int) $a[3] ) ) . ( $nb[0] ? sprintf( ', plus %s more within %s', number_format_i18n( $nb[0] ), dirs_miles_n( dirs_num( (float) dirs_cfg( 'places.town_near_miles', 10 ) ) ) ) : '' );
	return '<p class="ds-neartown">You\'re near <a href="' . esc_url( home_url( $a[2] ) ) . '">' . esc_html( $a[0] . ( '' !== (string) $a[1] ? ', ' . $a[1] : '' ) ) . '</a>: ' . esc_html( $txt ) . '.</p>';
}
