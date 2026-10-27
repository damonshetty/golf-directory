<?php
/**
 * Listing filters, all defined in directory-config.php ('filters'). They narrow GeoDirectory's own archive/search
 * query (no separate results engine), so page counts, cards, map markers and homepage counts all agree.
 *
 * URL forms: toggle ?twilight=yes · select ?holes=18 · checks ?type=links,parkland or ?fac[]=driving_range&fac[]=buggy_hire
 * Built in: ?town=Leeds (city) · ?county=Kent (county column) · ?nation=wales (country)
 * Sorts:    ?sort_by=az | post_modified_desc | distance_asc | search_best | price_asc (lowest headline price; none last)
 *
 * 0.3.0: ?kind=range,crazy (config filter 'kind', 'set' => 'kinds') narrows to venue kinds; ?type=pitch is read as ?kind=pitch.
 * Rules (config 'rule'): category, equals, in, findinset, like, nonempty, yes, price_band, price_max, booking.
 * 0.3.2: a 'yes' option can point at a venue kind (index 3 array( '@kind', 'crazy' )); ?society=yes (society deals).
 * A filter on a column that does not exist matches nothing (" AND 0"), so a missing field never breaks a page.
 */
defined( 'ABSPATH' ) || exit;

function dirs_filter_defs() {
	return (array) dirs_cfg( 'filters', array() );
}
/** Option key => label for a filter (types, or kinds with 'set' => 'kinds', for the 'category' rule). */
function dirs_filter_options( $k ) {
	$d = dirs_filter_defs()[ $k ] ?? array();
	if ( 'category' === ( $d['rule'] ?? '' ) ) {
		return array_map( function ( $x ) { return (string) $x[0]; }, dirs_cat_set( $k ) );
	}
	$o = array();
	foreach ( (array) ( $d['options'] ?? array() ) as $ok => $x ) {
		$o[ (string) $ok ] = is_array( $x ) ? (string) $x[0] : (string) $x;
	}
	return $o;
}
/** Heading phrase for one active value ("with 18 holes"). */
function dirs_filter_qual( $k, $v = null ) {
	$d = dirs_filter_defs()[ $k ] ?? array();
	if ( null !== $v && isset( $d['options'][ $v ] ) && is_array( $d['options'][ $v ] ) && ! empty( $d['options'][ $v ][2] ) ) {
		return (string) $d['options'][ $v ][2];
	}
	return (string) ( $d['qual'] ?? '' );
}
/** Chip label for one active value. */
function dirs_filter_chip( $k, $v = null ) {
	$d = dirs_filter_defs()[ $k ] ?? array();
	if ( null !== $v && 'yes' !== $v ) {
		return dirs_filter_options( $k )[ $v ] ?? (string) $v;
	}
	return (string) ( $d['chip'] ?? ( $d['label'] ?? $k ) );
}
function dirs_sort_options( $located, $keyword ) {
	$o = array();
	if ( $located ) {
		$o['distance_asc'] = 'Distance';
	}
	if ( $keyword ) {
		$o['search_best'] = 'Best match';
	}
	$o['az'] = 'Name A–Z';
	if ( dirs_price_cols() ) {
		$ck = dirs_ctx_kinds(); // 0.3.0: a driving range / crazy golf page sorts by its own "from" prices
		$o['price_asc'] = ( $ck && ! in_array( 'golf', $ck, true ) ) ? (string) dirs_cfg( 'prices.kind_sort_label', 'Cheapest first' ) : (string) dirs_cfg( 'prices.sort_label', 'Cheapest first' );
	}
	$o['post_modified_desc'] = 'Recently updated';
	return $o;
}

/** Filters from an args array (the URL, a home tile, an intent). Unknown keys and values are ignored. */
function dirs_parse_filters( $src ) {
	$f = array();
	// 0.3.0: a course type that became a venue kind (par 3 / pitch and putt): old ?type=pitch links read as ?kind=pitch.
	if ( isset( $src['type'] ) && isset( dirs_filter_defs()['kind'] ) ) {
		$tl = array_map( 'sanitize_key', is_array( $src['type'] ) ? wp_unslash( $src['type'] ) : explode( ',', (string) wp_unslash( $src['type'] ) ) );
		$mv = array_values( array_intersect( $tl, array_diff( array_keys( dirs_kinds() ), array_keys( dirs_types() ) ) ) );
		if ( $mv ) {
			$kl          = $src['kind'] ?? array();
			$kl          = is_array( $kl ) ? wp_unslash( $kl ) : array_filter( explode( ',', (string) wp_unslash( $kl ) ) );
			$src['kind'] = array_values( array_unique( array_merge( array_map( 'sanitize_key', $kl ), $mv ) ) );
			$src['type'] = array_values( array_diff( $tl, $mv ) );
		}
	}
	foreach ( dirs_filter_defs() as $k => $d ) {
		if ( ! isset( $src[ $k ] ) || '' === $src[ $k ] || array() === $src[ $k ] ) {
			continue;
		}
		$raw = $src[ $k ];
		$ui  = $d['ui'] ?? 'toggle';
		if ( 'toggle' === $ui ) {
			if ( 'yes' === $raw ) {
				$f[ $k ] = 'yes';
			}
		} elseif ( 'select' === $ui ) {
			$v = is_string( $raw ) || is_numeric( $raw ) ? sanitize_text_field( wp_unslash( (string) $raw ) ) : '';
			if ( isset( dirs_filter_options( $k )[ $v ] ) ) {
				$f[ $k ] = $v;
			}
		} else { // checks
			$list = is_array( $raw ) ? wp_unslash( $raw ) : explode( ',', (string) wp_unslash( $raw ) );
			$list = array_values( array_unique( array_intersect( array_map( 'sanitize_key', $list ), array_map( 'strval', array_keys( dirs_filter_options( $k ) ) ) ) ) );
			if ( $list ) {
				$f[ $k ] = $list;
			}
		}
	}
	foreach ( array( 'town', 'county' ) as $k ) {
		if ( ! empty( $src[ $k ] ) && is_string( $src[ $k ] ) ) {
			// 0.3.5: only towns / counties in our place lists, in their own spelling (never visitor text in a heading)
			$kn = dirs_place_known( $k, sanitize_text_field( wp_unslash( $src[ $k ] ) ) );
			if ( '' !== $kn ) {
				$f[ $k ] = $kn;
			}
		}
	}
	if ( ! empty( $src['nation'] ) && is_string( $src['nation'] ) && isset( dirs_countries()[ sanitize_title( wp_unslash( $src['nation'] ) ) ] ) ) {
		$f['nation'] = sanitize_title( wp_unslash( $src['nation'] ) );
	}
	return $f;
}
function dirs_active_filters() {
	static $f = null;
	if ( null === $f ) {
		$f = dirs_parse_filters( $_GET ); // phpcs:ignore WordPress.Security.NonceVerification
	}
	return $f;
}
/** The filter keys with a value-carrying UI (for "Clear filters" links). */
function dirs_filter_keys() {
	return array_keys( dirs_filter_defs() );
}

add_filter( 'geodir_main_query_posts_where', function ( $where, $query, $post_type ) {
	if ( 'gd_place' !== $post_type ) {
		return $where;
	}
	$f = dirs_active_filters();
	return $f ? $where . dirs_filter_sql( $f, dirs_table() ) : $where;
}, 20, 3 );

/**
 * 0.1.2: closed courses (temporarily or permanently, dirs_closed_ids()) stay out of browse and filtered results. A name
 * search (words left after the search intent, and no filters) still finds them, with the red Closed chip; so do courses
 * named after a typed town ("St Andrews") at the top of that town's results.
 */
function dirs_show_closed() {
	$kw  = trim( (string) wp_unslash( $_REQUEST['s'] ?? '' ) ); // phpcs:ignore
	$opt = array_diff_key( dirs_active_filters(), array( 'town' => 1, 'county' => 1, 'nation' => 1 ) );
	return '' !== $kw && ! $opt;
}
add_filter( 'geodir_main_query_posts_where', function ( $where, $query, $post_type ) {
	if ( 'gd_place' !== $post_type || dirs_show_closed() ) {
		return $where;
	}
	return $where . dirs_open_sql( dirs_table(), function_exists( 'dirs_sp_named_clubs' ) ? dirs_sp_named_clubs() : array() );
}, 21, 3 );

/** SQL (" AND ...") for the filters on detail-table alias $t. Shared by results, map points, counts and home tiles. */
function dirs_filter_sql( $f, $t ) {
	global $wpdb;
	$where = '';
	$defs  = dirs_filter_defs();
	$col   = function ( $c ) use ( $t ) {
		return dirs_col( $c ) ? "{$t}.{$c}" : '';
	};
	foreach ( $f as $k => $val ) {
		if ( ! isset( $defs[ $k ] ) ) {
			continue;
		}
		$d    = $defs[ $k ];
		$rule = $d['rule'] ?? 'equals';
		$opt  = ( is_string( $val ) && isset( $d['options'][ $val ] ) && is_array( $d['options'][ $val ] ) ) ? $d['options'][ $val ] : null;
		switch ( $rule ) {
			case 'category':
				$or = array();
				$set = dirs_cat_set( $k );
				foreach ( (array) $val as $tk ) {
					$tid = dirs_term_id( (string) ( $set[ $tk ][1] ?? '' ) );
					if ( $tid ) {
						$or[] = $wpdb->prepare( "CONCAT(',', {$t}.post_category, ',') LIKE %s", '%,' . $tid . ',%' );
					}
				}
				$where .= $or ? ' AND (' . implode( ' OR ', $or ) . ')' : ' AND 0';
				break;
			case 'equals':
			case 'in':
			case 'findinset':
			case 'like':
				$c = $col( (string) ( $d['field'] ?? '' ) );
				if ( '' === $c ) {
					$where .= ' AND 0';
					break;
				}
				$vals = 'toggle' === ( $d['ui'] ?? '' ) ? (array) ( $d['values'] ?? array( 'yes' ) ) : ( $opt && null !== ( $opt[1] ?? null ) ? (array) $opt[1] : array( (string) $val ) );
				$or   = array();
				foreach ( $vals as $v ) {
					if ( 'findinset' === $rule ) {
						$or[] = $wpdb->prepare( "FIND_IN_SET(%s, REPLACE({$c}, ' ', ''))", str_replace( ' ', '', (string) $v ) );
					} elseif ( 'like' === $rule ) {
						$or[] = $wpdb->prepare( "{$c} LIKE %s", '%' . $wpdb->esc_like( (string) $v ) . '%' );
					} else {
						$or[] = $wpdb->prepare( "{$c} = %s", (string) $v );
					}
				}
				$where .= ' AND (' . implode( ' OR ', $or ) . ')';
				break;
			case 'nonempty':
				$c      = $col( (string) ( $d['field'] ?? '' ) );
				$where .= '' === $c ? ' AND 0' : " AND ({$c} IS NOT NULL AND {$c} <> '' AND {$c} <> '0' AND LOWER({$c}) <> 'no')";
				break;
			case 'yes': // checks: each ticked option key is a column that must hold a confirmed 'yes'
				foreach ( is_array( $val ) ? $val : array( (string) ( $d['field'] ?? $k ) ) as $ck ) {
					// 0.2.0: an option can map to values in a merged multiselect column (index 3: array( column, values ))
					$or = array();
					$c  = $col( (string) $ck );
					if ( '' !== $c ) {
						$or[] = "LOWER({$c}) = 'yes'";
					}
					$map = $d['options'][ $ck ][3] ?? null;
					if ( is_array( $map ) && '@kind' === ( $map[0] ?? '' ) ) {
						// 0.3.2: array( '@kind', kind key ): the listing is tagged into that venue kind (category).
						$kt = (int) ( dirs_kind_term_ids()[ (string) ( $map[1] ?? '' ) ] ?? 0 );
						if ( $kt ) {
							$or[] = $wpdb->prepare( "CONCAT(',', {$t}.post_category, ',') LIKE %s", '%,' . $kt . ',%' );
						}
					} elseif ( is_array( $map ) && '' !== $col( (string) ( $map[0] ?? '' ) ) ) {
						$mc = $col( (string) $map[0] );
						foreach ( (array) ( $map[1] ?? array() ) as $mv ) {
							$or[] = $wpdb->prepare( "FIND_IN_SET(%s, REPLACE(LOWER({$mc}), ' ', ''))", strtolower( str_replace( ' ', '', (string) $mv ) ) );
						}
					}
					$where .= $or ? ' AND (' . implode( ' OR ', $or ) . ')' : ' AND 0';
				}
				break;
			case 'price_band':
				$b      = $opt ? (array) $opt[1] : array( 0, 0 );
				$where .= ' AND ' . dirs_price_min_sql( $t ) . ' BETWEEN ' . (float) $b[0] . ' AND ' . (float) $b[1];
				break;
			case 'price_max':
				$where .= ' AND ' . dirs_price_min_sql( $t ) . ' <= ' . (float) ( $d['max'] ?? 0 );
				break;
			case 'booking': // the same vetted links as the "Book online" button
				$bu    = dirs_field( 'booking_url' );
				$pairs = array();
				foreach ( dirs_booking_vetted() as $pid => $url ) {
					$pairs[] = $wpdb->prepare( '%s', (int) $pid . '|' . $url );
				}
				$where .= ( $pairs && dirs_col( $bu ) ) ? " AND CONCAT({$t}.post_id, '|', {$t}.{$bu}) IN (" . implode( ',', $pairs ) . ')' : ' AND 0';
				break;
		}
	}
	if ( isset( $f['town'] ) ) {
		$where .= $wpdb->prepare( " AND {$t}.city = %s", $f['town'] );
	}
	if ( isset( $f['county'] ) ) {
		$where .= $wpdb->prepare( ' AND ' . $t . '.' . ( dirs_col( 'county' ) ? 'county' : 'region' ) . ' = %s', $f['county'] );
	}
	if ( isset( $f['nation'] ) ) {
		$where .= $wpdb->prepare( " AND {$t}.country = %s", dirs_countries()[ $f['nation'] ] );
	}
	return $where;
}

/**
 * Server-side geocoding for ?snear= without coordinates (no-JS searches, shared links, typed postcodes).
 * postcodes.io: full postcode, outcode, or an exact place name (city/town/village). Results are cached in an option
 * (30 days; failures 1 day), so each place is looked up once.
 * Returns array( lat, lon, label ) or null.
 */
function dirs_geocode( $q ) {
	$q   = trim( preg_replace( '/\s+/', ' ', (string) $q ) );
	$key = strtoupper( $q );
	if ( '' === $q || mb_strlen( $q ) > 60 ) {
		return null;
	}
	// 1.5.48 SEARCH-UPGRADE: postcodes (full, partial or outward) come from the local sector/district table, never postcodes.io.
	if ( function_exists( 'dirs_pc_parse' ) && dirs_pc_parse( $q ) ) {
		return dirs_pc_locate( $q );
	}
	$cache = get_option( 'dirs_geocode_cache', array() );
	if ( isset( $cache[ $key ] ) && ( time() - $cache[ $key ]['t'] ) < ( $cache[ $key ]['r'] ? 30 : 1 ) * DAY_IN_SECONDS ) {
		return $cache[ $key ]['r'];
	}
	$get = function ( $path ) {
		$res = wp_remote_get( 'https://api.postcodes.io/' . $path, array( 'timeout' => 5, 'user-agent' => dirs_user_agent() ) );
		if ( is_wp_error( $res ) ) {
			return false; // network error: not cached
		}
		$j = json_decode( wp_remote_retrieve_body( $res ), true );
		return 200 === (int) wp_remote_retrieve_response_code( $res ) && ! empty( $j['result'] ) ? $j['result'] : null;
	};
	$r   = null;
	$err = false;
	if ( preg_match( '/^([A-Z]{1,2}\d[A-Z\d]?)\s*(\d[A-Z]{2})$/i', $q, $m ) ) {
		$j = $get( 'postcodes/' . rawurlencode( strtoupper( $m[1] . $m[2] ) ) );
		$err = false === $j;
		if ( $j && isset( $j['latitude'] ) ) {
			$r = array( (float) $j['latitude'], (float) $j['longitude'], $j['postcode'] );
		}
	} elseif ( preg_match( '/^[A-Z]{1,2}\d[A-Z\d]?$/i', $q ) ) {
		$j = $get( 'outcodes/' . rawurlencode( strtoupper( $q ) ) );
		$err = false === $j;
		if ( $j && isset( $j['latitude'] ) ) {
			$r = array( (float) $j['latitude'], (float) $j['longitude'], $j['outcode'] );
		}
	} elseif ( preg_match( '/^[\p{L} .\'’-]{2,}$/u', $q ) ) {
		$j = $get( 'places?limit=20&q=' . rawurlencode( $q ) );
		$err = false === $j;
		$rank = array( 'City' => 1, 'Town' => 2, 'Village' => 3, 'Suburban Area' => 4, 'Hamlet' => 5, 'Other Settlement' => 6 );
		$best = null;
		foreach ( (array) $j as $p ) {
			if ( 0 !== strcasecmp( $p['name_1'] ?? '', $q ) || ! isset( $rank[ $p['local_type'] ?? '' ] ) ) {
				continue; // exact name only; no guessing from partial matches
			}
			if ( ! $best || $rank[ $p['local_type'] ] < $rank[ $best['local_type'] ] ) {
				$best = $p;
			}
		}
		if ( $best ) {
			$r = array( (float) $best['latitude'], (float) $best['longitude'], $best['name_1'] );
		}
	}
	if ( ! $err ) {
		$cache[ $key ] = array( 't' => time(), 'r' => $r );
		if ( count( $cache ) > 2000 ) {
			$cache = array_slice( $cache, -1500, null, true );
		}
		update_option( 'dirs_geocode_cache', $cache, false );
	}
	return $r;
}

/** Only allow known sort keys; default to name A–Z when there is no location or keyword. */
add_action( 'parse_request', function ( $wp ) {
	if ( isset( $_REQUEST['sort_by'] ) ) {
		$ok = array( 'az', 'post_modified_desc', 'distance_asc', 'search_best', 'price_asc' );
		if ( ! in_array( $_REQUEST['sort_by'], $ok, true ) ) {
			unset( $_REQUEST['sort_by'], $_GET['sort_by'] );
		}
	}
	$GLOBALS['dirs_geo_fail'] = '';
	if ( isset( $_REQUEST['geodir_search'] ) ) {
		// Typed intent ("links near leeds", "cheap golf with buggy hire"): place + filters + leftover words.
		if ( function_exists( 'dirs_sp_apply_intent' ) ) {
			dirs_sp_apply_intent( $wp );
		}
		// A postcode typed into the keyword box (no JavaScript): search near it instead.
		$sq = trim( (string) wp_unslash( $_REQUEST['s'] ?? '' ) );
		// 1.5.48: also a partial postcode ("OX29 7", "OX29 7XX").
		if ( '' !== $sq && empty( $_REQUEST['snear'] ) && ( function_exists( 'dirs_pc_parse' ) ? dirs_pc_parse( $sq ) : preg_match( '/^[A-Z]{1,2}\d[A-Z\d]?(?:\s*\d[A-Z]{2})?$/i', $sq ) ) ) {
			$_REQUEST['snear'] = $_GET['snear'] = $sq;
			$_REQUEST['s']     = $_GET['s'] = '';
			if ( isset( $wp->query_vars['s'] ) ) {
				$wp->query_vars['s'] = '';
			}
		}
		$near = trim( sanitize_text_field( wp_unslash( $_REQUEST['snear'] ?? '' ) ) );
		if ( '' !== $near && ( empty( $_REQUEST['sgeo_lat'] ) || empty( $_REQUEST['sgeo_lon'] ) ) ) {
			// 0.3.4 NEAR (inc/near.php): our own towns first (all four nations, OSM town centres), then postcodes.io exact
			// names, then close spellings with a note. Names that are more than one place get choice cards, never a guess.
			// Postcodes and names nobody has go to dirs_geocode() exactly as before.
			$r    = function_exists( 'dirs_near_resolve' ) ? dirs_near_resolve( $near ) : null;
			$g    = null;
			$dist = '25';
			if ( $r && 'point' === $r['type'] ) {
				$g    = array( $r['lat'], $r['lon'], $r['label'] );
				$dist = (string) ( (int) $r['dist'] ?: 25 );
				if ( '' !== (string) ( $r['fix'] ?? '' ) && dirs_fz_norm( $r['fix'] ) !== dirs_fz_norm( $r['label'] ) ) {
					$GLOBALS['dirs_near_fix'] = array( 'from' => $near, 'to' => $r['label'], 'where' => (string) ( $r['where'] ?? '' ) );
				}
				if ( ! empty( $r['also'] ) ) { // 0.3.5: other places of that name (villages with no listing near them)
					$GLOBALS['dirs_near_also'] = array( 'label' => $r['label'], 'where' => (string) ( $r['where'] ?? '' ), 'also' => $r['also'] );
				}
			} elseif ( $r && in_array( $r['type'], array( 'county', 'nation' ), true ) ) {
				// A county or nation typed on its own ("Kent", "Fermanagh", "Wales"): that area, not a same-named hamlet.
				// A plain location search opens the area's page when there is one; with other filters, the area filter.
				$plain = ! array_diff( array_keys( $_GET ), array( 'geodir_search', 'stype', 's', 'snear', 'sgeo_lat', 'sgeo_lon', 'dist', 'sort_by', 'design' ) ); // phpcs:ignore
				if ( $plain && '' === trim( (string) ( $_REQUEST['s'] ?? '' ) ) && '' !== (string) $r['url'] && empty( $GLOBALS['dirs_intent'] ) ) {
					wp_safe_redirect( home_url( $r['url'] ), 302 );
					exit;
				}
				$fk = 'county' === $r['type'] ? 'county' : 'nation';
				if ( empty( $_GET[ $fk ] ) ) {
					$_REQUEST[ $fk ] = $_GET[ $fk ] = 'county' === $r['type'] ? $r['label'] : dirs_country_slug( $r['label'] );
				}
				if ( '' !== (string) ( $r['fix'] ?? '' ) ) {
					$GLOBALS['dirs_near_fix'] = array( 'from' => $near, 'to' => $r['label'], 'where' => '' );
				}
				unset( $_REQUEST['snear'], $_GET['snear'] );
				$wp->query_vars['snear'] = '';
				$near = '';
			} elseif ( $r && 'ambig' === $r['type'] ) {
				$GLOBALS['dirs_near_ambig'] = array( 'q' => $near, 'opts' => $r['opts'], 'fix' => (string) ( $r['fix'] ?? '' ) );
				unset( $_REQUEST['snear'], $_GET['snear'] ); // all listings, with a card for each place of that name
				$wp->query_vars['snear'] = '';
				$near = '';
			} else {
				$g = dirs_geocode( $near );
				if ( $g && function_exists( 'dirs_pc_parse' ) && dirs_pc_parse( $near ) ) {
					$dist = (string) dirs_pc_miles(); // 0.3.38: postcodes search 15 miles by default (Carp parity)
				}
			}
			if ( '' === $near ) {
				// handled above (area filter or choice cards)
			} elseif ( $g ) {
				$_REQUEST['sgeo_lat'] = $_GET['sgeo_lat'] = (string) round( $g[0], 5 );
				$_REQUEST['sgeo_lon'] = $_GET['sgeo_lon'] = (string) round( $g[1], 5 );
				$_REQUEST['snear']    = $_GET['snear'] = $g[2];
				if ( empty( $_REQUEST['dist'] ) ) {
					$_REQUEST['dist'] = $_GET['dist'] = $dist;
				}
				// GeoDirectory reads these through get_query_var() too, and WP has already parsed the query vars.
				foreach ( array( 'sgeo_lat', 'sgeo_lon', 'snear', 'dist' ) as $qv ) {
					$wp->query_vars[ $qv ] = $_REQUEST[ $qv ];
				}
			} else {
				$GLOBALS['dirs_geo_fail'] = $near;
				unset( $_REQUEST['snear'], $_GET['snear'] ); // show all venues rather than an unfiltered "near" page
				// 0.1.1: a Northern Ireland postcode (BT) when the site has no NI postcode table (LPS licence needed, see
				// inc/search-plus.php dirs_pc_locate): show Northern Ireland's listings rather than the whole UK.
				if ( preg_match( '/^BT\d/i', $near ) && empty( $_GET['nation'] ) && isset( dirs_countries()['northern-ireland'] ) ) {
					$_REQUEST['nation']         = $_GET['nation'] = 'northern-ireland';
					$GLOBALS['dirs_geo_fail_ni'] = true;
				}
			}
		}
	}
	$located = ! empty( $_REQUEST['sgeo_lat'] ) && ! empty( $_REQUEST['sgeo_lon'] );
	if ( $located && empty( $_REQUEST['sort_by'] ) ) {
		$_REQUEST['sort_by'] = 'distance_asc';
	}
	$keyword = isset( $_REQUEST['s'] ) && '' !== trim( (string) $_REQUEST['s'] );
	if ( empty( $_REQUEST['sort_by'] ) && ! $located && ! $keyword ) {
		$_REQUEST['sort_by'] = 'az'; // read by GeoDirectory's posts_orderby
	}
}, 1 );

/**
 * 0.3.5 (decided 8 Oct, Damon may object): the canonical name of a town or county in our place lists, or ''.
 * Towns: listing towns (Location Manager), then the town tables (inc/near.php: OSM / OSNI / gazetteer, exact name).
 * Counties: listing counties, then county / council area names and their aliases ("Co Down").
 */
function dirs_place_known( $kind, $v ) {
	static $own = array();
	global $wpdb;
	$v = trim( (string) $v );
	if ( '' === $v || mb_strlen( $v ) > 80 ) {
		return '';
	}
	$col = 'town' === $kind ? 'city' : ( dirs_col( 'county' ) ? 'county' : 'region' );
	if ( ! isset( $own[ $kind ] ) ) {
		$own[ $kind ] = array();
		foreach ( (array) $wpdb->get_col( "SELECT DISTINCT {$col} FROM " . dirs_table() . " WHERE post_status = 'publish' AND {$col} <> ''" ) as $n ) { // phpcs:ignore
			$own[ $kind ][ dirs_fz_norm( $n ) ] = (string) $n;
		}
	}
	$n = dirs_fz_norm( $v );
	if ( isset( $own[ $kind ][ $n ] ) ) {
		return $own[ $kind ][ $n ];
	}
	if ( ! function_exists( 'dirs_near_lookup' ) ) {
		return '';
	}
	$nn = dirs_near_norm( $v );
	if ( 'town' === $kind ) {
		foreach ( dirs_near_lookup( $nn )['places'] as $p ) {
			if ( dirs_near_norm( $p[0] ) === $nn ) {
				return (string) $p[0];
			}
		}
		return '';
	}
	$c = dirs_near_counties()[ $nn ] ?? null;
	return $c ? (string) $c[0] : '';
}
/**
 * 0.3.5: ?town= / ?county= that is not in our place lists: never echoed. A name the near search can place (a close
 * spelling, a postcode-free place) goes to the search page's near flow ("Closest match to …"); anything else is a 404.
 */
add_action( 'template_redirect', function () {
	if ( is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
		return;
	}
	foreach ( array( 'town', 'county' ) as $k ) {
		if ( ! isset( $_GET[ $k ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			continue;
		}
		$orig = is_string( $_GET[ $k ] ) ? trim( wp_unslash( $_GET[ $k ] ) ) : null; // phpcs:ignore
		if ( '' === $orig ) {
			continue; // an empty ?town= is simply no filter
		}
		// Markup or an array that sanitises to nothing is not a town either: 404, not the unfiltered list.
		$raw = null === $orig ? '' : trim( sanitize_text_field( $orig ) );
		if ( '' !== $raw && '' !== dirs_place_known( $k, $raw ) ) {
			continue;
		}
		$r = ( '' !== $raw && function_exists( 'dirs_near_resolve' ) && mb_strlen( $raw ) <= 60 ) ? dirs_near_resolve( $raw ) : null;
		if ( $r ) {
			$args = array();
			foreach ( $_GET as $ak => $av ) { // phpcs:ignore
				if ( ! in_array( $ak, array( 'town', 'county', 's', 'snear', 'sgeo_lat', 'sgeo_lon', 'paged' ), true ) && preg_match( '/^[a-z_]{2,20}$/', (string) $ak ) && is_string( $av ) ) {
					$args[ $ak ] = sanitize_text_field( wp_unslash( $av ) );
				}
			}
			$args = array_merge( $args, array( 'geodir_search' => '1', 'stype' => 'gd_place', 's' => '', 'snear' => $raw ) );
			wp_safe_redirect( add_query_arg( array_map( 'rawurlencode', $args ), dirs_search_url() ), 302 );
			exit;
		}
		global $wp_query;
		$wp_query->set_404();
		status_header( 404 );
		nocache_headers();
		include get_query_template( '404' );
		exit;
	}
}, 0 );

/**
 * A location or keyword typed onto the /places/ archive URL (e.g. /places/?snear=DN9+3NT or ?s=DN9 3NT)
 * is sent to the GeoDirectory search page, which is where the postcode/radius search runs.
 */
add_action( 'template_redirect', function () {
	if ( is_admin() || ! is_post_type_archive( 'gd_place' ) || is_tax() ) {
		return;
	}
	$near = isset( $_GET['snear'] ) ? trim( wp_unslash( $_GET['snear'] ) ) : '';
	$s    = isset( $_GET['s'] ) ? trim( wp_unslash( $_GET['s'] ) ) : '';
	if ( '' === $near && '' === $s ) {
		return;
	}
	$args = array_map( 'wp_unslash', $_GET );
	$args['stype']          = 'gd_place';
	$args['geodir_search']  = 1;
	if ( ! isset( $args['s'] ) ) {
		$args['s'] = '';
	}
	wp_safe_redirect( add_query_arg( array_map( 'rawurlencode_deep', $args ), home_url( '/search/' ) ), 302 );
	exit;
}, 1 );

/**
 * Cheapest-first sort (?sort_by=price_asc): lowest headline price (config prices.headline); listings without a price stay
 * in the list, after the priced ones, A–Z. Runs after GeoDirectory's own ordering and replaces it.
 */
function dirs_price_sort_orderby( $orderby, $q ) {
	if ( is_admin() || ! $q->is_main_query() || 'price_asc' !== sanitize_key( $_GET['sort_by'] ?? '' ) ) { // phpcs:ignore
		return $orderby;
	}
	global $wpdb;
	$min = dirs_price_min_sql( dirs_table() );
	return "({$min} >= 999999) ASC, {$min} ASC, {$wpdb->posts}.post_title ASC";
}
// GeoDirectory's pre_get_posts calls remove_all_filters( 'posts_orderby' ), so attach after it has set up its own.
add_action( 'geodir_after_pre_get_posts', function ( $q ) {
	if ( ! has_filter( 'posts_orderby', 'dirs_price_sort_orderby' ) ) {
		add_filter( 'posts_orderby', 'dirs_price_sort_orderby', 50, 2 );
	}
} );
