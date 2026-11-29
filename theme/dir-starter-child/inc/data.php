<?php
/**
 * Data helpers: tables, cached homepage data, map points, URLs, places, prices and types.
 * Everything directory-specific comes from directory-config.php (dirs_cfg()).
 *
 * Homepage counts use the same SQL as the listing filters (dirs_filter_sql()), so a tile that says "12" opens a page
 * with 12 results. Cached 12 hours; cleared whenever a listing is saved or deleted (dirs_flush_cache()).
 */
defined( 'ABSPATH' ) || exit;

function dirs_table() {
	global $wpdb;
	return $wpdb->prefix . 'geodir_gd_place_detail';
}

/**
 * Published listings joined to their posts. 0.1.2: temporarily and permanently closed courses (dirs_closed_ids()) are left
 * out of browse lists, maps and counts; pass $with_closed = true where a closed course must still be found (name search
 * index, club pages).
 */
function dirs_join( $with_closed = false ) {
	global $wpdb;
	return dirs_table() . " d JOIN {$wpdb->posts} p ON p.ID = d.post_id AND p.post_type = 'gd_place' AND p.post_status = 'publish'" . ( $with_closed ? '' : dirs_open_sql( 'd' ) );
}

/**
 * 0.1.2: IDs of listings closed now: course_status temporarily / permanently closed, or a full closure in the text (the same
 * rule as the red "Closed" chip, dirs_closure_info()). A partial closure ("back nine closed") does not count. Cached.
 */
function dirs_closed_ids() {
	static $mem = null;
	if ( null !== $mem ) {
		return $mem;
	}
	$c = get_transient( 'dirs_closed_ids' );
	if ( is_array( $c ) ) {
		return $mem = $c;
	}
	global $wpdb;
	$t    = dirs_table();
	$cols = array( 'd.post_id', 'p.post_content', 'd.last_checked' );
	$or   = array( "p.post_content LIKE '%closed%'" );
	$sf   = (string) dirs_cfg( 'fields.status', '' );
	if ( '' !== $sf && dirs_col( $sf ) ) {
		$cols[] = "d.`$sf`";
		$vals   = array_map( function ( $v ) use ( $wpdb ) { return $wpdb->prepare( '%s', $v ); }, array_keys( (array) dirs_cfg( 'course_status', array() ) ) );
		if ( $vals ) {
			$or[] = "d.`$sf` IN (" . implode( ',', $vals ) . ')';
		}
	}
	foreach ( array( 'price_notes', 'open_hours' ) as $k ) {
		$fk = dirs_field( $k );
		if ( '' !== $fk && dirs_col( $fk ) ) {
			$cols[] = "d.`$fk`";
			$or[]   = "d.`$fk` LIKE '%closed%'";
		}
	}
	if ( ! dirs_col( 'last_checked' ) ) {
		$cols = array_diff( $cols, array( 'd.last_checked' ) );
	}
	$rows = (array) $wpdb->get_results( 'SELECT ' . implode( ', ', $cols ) . " FROM $t d JOIN {$wpdb->posts} p ON p.ID = d.post_id AND p.post_type = 'gd_place' AND p.post_status = 'publish' WHERE " . implode( ' OR ', $or ), ARRAY_A ); // phpcs:ignore
	$ids  = array();
	foreach ( $rows as $r ) {
		$ci = dirs_closure_info( $r );
		if ( $ci && 'full' === $ci['scope'] ) {
			$ids[] = (int) $r['post_id'];
		}
	}
	sort( $ids );
	set_transient( 'dirs_closed_ids', $ids, dirs_reopen_ttl( 12 * HOUR_IN_SECONDS ) ); // 0.3.68: expires by the next re-open date
	return $mem = $ids;
}
/** 0.1.2: " AND {alias}.post_id NOT IN (closed)" ('' when nothing is closed). $keep: IDs to keep even when closed. */
function dirs_open_sql( $a = 'd', $keep = array() ) {
	$ids = array_diff( dirs_closed_ids(), array_map( 'intval', (array) $keep ) );
	return $ids ? " AND {$a}.post_id NOT IN (" . implode( ',', array_map( 'intval', $ids ) ) . ')' : '';
}
/** 0.1.2: is this listing row closed now (whole course)? */
function dirs_is_closed( $r ) {
	$ci = dirs_closure_info( $r );
	return $ci && 'full' === $ci['scope'];
}

function dirs_flush_cache() {
	foreach ( array( 'dirs_home_data_v1', 'dirs_map_points_v1', 'dirs_map_points_v3', 'dirs_home_data_v2', 'dirs_home_data_v3', 'dirs_map_points_v2', 'dirs_club_groups_v1', 'dirs_club_sidx_v1', 'dirs_sidx_sig', 'dirs_cols', 'dirs_sp_popular', 'dirs_closed_ids', 'dirs_guides_v1', 'dirs_ix_loc_counts' ) as $k ) {
		delete_transient( $k );
	}
}
add_action( 'save_post_gd_place', 'dirs_flush_cache' );
add_action( 'deleted_post', 'dirs_flush_cache' );
add_action( 'geodir_after_custom_field_save', 'dirs_flush_cache' );

/**
 * The theme groups areas by the 'county' column (a plain text field holding the Location Manager region). When it is
 * empty on save it is filled from the region, so listings added through the GeoDirectory form need nothing extra.
 */
add_action( 'geodir_post_saved', function ( $postarr, $gd_post ) {
	global $wpdb;
	$id = is_array( $gd_post ) ? (int) ( $gd_post['ID'] ?? 0 ) : 0;
	if ( ! $id || ! dirs_col( 'county' ) || ! dirs_col( 'region' ) ) {
		return;
	}
	$wpdb->query( $wpdb->prepare( 'UPDATE ' . dirs_table() . " SET county = region WHERE post_id = %d AND ( county IS NULL OR county = '' )", $id ) ); // phpcs:ignore
}, 20, 2 );

function dirs_term_id( $slug, $tax = 'gd_placecategory' ) {
	$t = get_term_by( 'slug', $slug, $tax );
	return $t ? (int) $t->term_id : 0;
}

/** Number of published listings for a set of filter args (same parsing and SQL as the listing pages). */
function dirs_count_args( $args ) {
	global $wpdb;
	$f = dirs_parse_filters( (array) $args );
	return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . dirs_join() . ' WHERE 1=1' . dirs_filter_sql( $f, 'd' ) ); // phpcs:ignore
}

function dirs_home_data() {
	$cached = get_transient( 'dirs_home_data_v3' );
	if ( is_array( $cached ) ) {
		return $cached;
	}
	global $wpdb;
	$J = dirs_join();
	$d = array( 'total' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM $J" ) );
	$d['tiles'] = array();
	foreach ( (array) dirs_cfg( 'home.tiles', array() ) as $i => $t ) {
		$d['tiles'][ $i ] = dirs_count_args( $t[2] ?? array() );
	}
	$d['stats'] = array();
	foreach ( (array) dirs_cfg( 'home.stats', array() ) as $i => $s ) {
		$d['stats'][ $i ] = dirs_count_args( $s[1] ?? array() );
	}
	$d['types'] = array();
	foreach ( dirs_types() as $k => $t ) {
		$d['types'][ $k ] = dirs_count_args( array( 'type' => $k ) );
	}
	$d['kinds'] = array(); // 0.3.0: venue kinds (a multi-activity venue counts under each of its kinds)
	foreach ( array_keys( dirs_kind_term_ids() ) as $k ) {
		$d['kinds'][ $k ] = dirs_count_args( array( 'kind' => $k ) );
	}
	// 0.3.1: open listings that are not golf courses (ranges / footgolf / crazy golf only): > 0 = counts say "places to play".
	$nc = function_exists( 'dirs_noncourse_sql' ) ? dirs_noncourse_sql( 'd.post_category' ) : '0';
	$d['noncourse'] = '0' === $nc ? 0 : (int) $wpdb->get_var( "SELECT COUNT(*) FROM $J WHERE $nc" ); // phpcs:ignore
	$cty = dirs_col( 'county' ) ? 'county' : 'region';
	$d['counties'] = $wpdb->get_results( "SELECT d.$cty AS name, COUNT(*) AS n FROM $J WHERE d.$cty <> '' GROUP BY d.$cty ORDER BY n DESC, d.$cty ASC LIMIT 12", ARRAY_A ); // phpcs:ignore
	$d['towns']    = $wpdb->get_results( "SELECT d.city AS name, d.$cty AS county, COUNT(*) AS n FROM $J WHERE d.city <> '' GROUP BY d.city, d.$cty ORDER BY n DESC, d.city ASC LIMIT 12", ARRAY_A ); // phpcs:ignore

	// Recently checked: newest recorded official-source check (last_checked field, never the edit date),
	// one listing per type, never a fully closed one.
	$recent = array();
	$lc     = dirs_field( 'last_checked' );
	if ( dirs_col( $lc ) ) {
		$rows = $wpdb->get_results( "SELECT p.ID, p.post_title, p.post_content, p.post_modified, d.* FROM $J WHERE d.$lc REGEXP '^[0-9]{4}-[0-9]{2}-[0-9]{2}' ORDER BY d.$lc DESC, p.post_modified DESC LIMIT 200", ARRAY_A ); // phpcs:ignore
		$seen = array();
		foreach ( (array) $rows as $r ) {
			$tk = dirs_type_key( $r );
			if ( isset( $seen[ $tk ] ) ) {
				continue;
			}
			$ci = dirs_closure_info( $r );
			if ( $ci && 'full' === $ci['scope'] ) {
				continue;
			}
			$seen[ $tk ] = 1;
			$recent[]    = $r;
			if ( 3 === count( $recent ) ) {
				break;
			}
		}
	}
	$d['recent']  = $recent;
	$d['nations'] = dirs_country_counts();
	set_transient( 'dirs_home_data_v3', $d, 12 * HOUR_IN_SECONDS );
	return $d;
}

/**
 * Map points: [lat, lon, title, url, town, post ID, kind marker] for every published listing with coordinates.
 * 0.3.0: the marker is the main kind's config 'marker' letter (g golf, r range, p par 3, f footgolf, c crazy golf).
 */
function dirs_map_point( $r ) {
	$pk = dirs_primary_kind( $r );
	return array( round( (float) $r['latitude'], 5 ), round( (float) $r['longitude'], 5 ), html_entity_decode( $r['post_title'], ENT_QUOTES ), get_permalink( $r['ID'] ), (string) $r['city'], (int) $r['ID'], (string) ( dirs_kind( $pk )['marker'] ?? '' ) );
}
function dirs_map_points() {
	$cached = get_transient( 'dirs_map_points_v3' );
	if ( is_array( $cached ) ) {
		return $cached;
	}
	global $wpdb;
	$J    = dirs_join();
	$rows = $wpdb->get_results( "SELECT p.ID, p.post_title, d.latitude, d.longitude, d.city, d.post_category, d.default_category FROM $J WHERE d.latitude <> '' AND d.longitude <> ''" . dirs_pin_shown_sql( 'd' ), ARRAY_A ); // phpcs:ignore 0.3.6: hidden NI pins left out
	$out  = array_map( 'dirs_map_point', (array) $rows );
	set_transient( 'dirs_map_points_v3', $out, 12 * HOUR_IN_SECONDS );
	return $out;
}

/** WHERE parts shared by the map-points and count endpoints (term, radius). */
function dirs_req_where( $req ) {
	global $wpdb;
	$where = '';
	$term  = (int) $req->get_param( 'term' );
	$lat   = $req->get_param( 'lat' );
	$lon   = $req->get_param( 'lon' );
	$dist  = (float) $req->get_param( 'dist' );
	if ( $term ) {
		$t = get_term( $term );
		if ( $t && ! is_wp_error( $t ) && 'gd_placecategory' === $t->taxonomy ) {
			$where .= $wpdb->prepare( " AND CONCAT(',', d.post_category, ',') LIKE %s", '%,' . $term . ',%' );
		} elseif ( $t && ! is_wp_error( $t ) && 'gd_place_tags' === $t->taxonomy ) {
			$where .= $wpdb->prepare( " AND p.ID IN (SELECT object_id FROM {$wpdb->term_relationships} tr JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id WHERE tt.term_id = %d)", $term );
		}
	}
	if ( is_numeric( $lat ) && is_numeric( $lon ) && $dist > 0 ) {
		$where .= $wpdb->prepare( " AND d.latitude <> '' AND ( 3958.8 * 2 * ASIN( SQRT( POWER( SIN( RADIANS( d.latitude - %f ) / 2 ), 2 ) + COS( RADIANS( %f ) ) * COS( RADIANS( d.latitude ) ) * POWER( SIN( RADIANS( d.longitude - %f ) / 2 ), 2 ) ) ) ) <= %f", (float) $lat, (float) $lat, (float) $lon, $dist );
	}
	return $where;
}

/** Map points for the current listing filters; no parameters = every listing (cached). */
function dirs_map_points_filtered( $req ) {
	$f    = dirs_active_filters(); // the REST request carries the same query args as the listing page
	$idsp = (string) $req->get_param( 'ids' );
	if ( '' !== $idsp ) { // group hubs: exact IDs
		$want = array_flip( array_filter( array_map( 'intval', explode( ',', $idsp ) ) ) );
		return array_values( array_filter( dirs_map_points(), function ( $p ) use ( $want ) { return isset( $want[ (int) $p[5] ] ); } ) );
	}
	$extra = dirs_req_where( $req );
	if ( ! $f && '' === $extra ) {
		return dirs_map_points();
	}
	global $wpdb;
	$rows = $wpdb->get_results( 'SELECT p.ID, p.post_title, d.latitude, d.longitude, d.city, d.post_category, d.default_category FROM ' . dirs_join() . " WHERE d.latitude <> '' AND d.longitude <> ''" . dirs_pin_shown_sql( 'd' ) . dirs_filter_sql( $f, 'd' ) . $extra, ARRAY_A ); // phpcs:ignore
	return array_map( 'dirs_map_point', (array) $rows );
}

/** "Show N courses" in the filter panel: same rules as the results page, without a keyword. */
function dirs_filtered_count( $req ) {
	global $wpdb;
	return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . dirs_join() . ' WHERE 1=1' . dirs_filter_sql( dirs_active_filters(), 'd' ) . dirs_req_where( $req ) ); // phpcs:ignore
}

/* ---------- URLs ---------- */
/** Listing archive path segment (`/golf/`). */
function dirs_places_path() {
	return trim( (string) dirs_cfg( 'places.places_path', 'golf' ), '/' );
}
function dirs_search_url() {
	return function_exists( 'geodir_search_page_base_url' ) ? geodir_search_page_base_url() : home_url( '/search/' );
}
function dirs_places_url( $args = array() ) {
	$base = function_exists( 'get_post_type_archive_link' ) ? get_post_type_archive_link( 'gd_place' ) : home_url( '/' . dirs_places_path() . '/' );
	if ( ! $args ) {
		return $base;
	}
	return $base . ( false === strpos( $base, '?' ) ? '?' : '&' ) . http_build_query( $args, '', '&', PHP_QUERY_RFC3986 );
}
function dirs_term_url( $slug, $tax ) {
	$t = get_term_by( 'slug', $slug, $tax );
	if ( ! $t ) {
		return dirs_places_url();
	}
	$l = get_term_link( $t );
	return is_wp_error( $l ) ? dirs_places_url() : $l;
}

/* ---------- places (Location Manager countries / regions / cities) ---------- */
/** "Town, County" on cards; outside the first country the country is added ("Holywood, County Down, Northern Ireland"). */
function dirs_place_line( $r ) {
	$c     = trim( (string) ( $r['country'] ?? '' ) );
	$first = array_values( dirs_countries() )[0] ?? '';
	$town = trim( (string) ( $r['city'] ?? '' ) );
	$cty  = trim( (string) ( $r['county'] ?? ( $r['region'] ?? '' ) ) );
	if ( dirs_county_repeats_town( $cty, $town ) ) {
		$cty = ''; // 0.3.1: "Cardiff, Wales", not "Cardiff, Cardiff, Wales" (also Glasgow City, City of Edinburgh, Aberdeen City)
	}
	return implode( ', ', array_filter( array( $town, $cty, ( '' !== $c && $first !== $c ) ? $c : '' ) ) );
}
/** 0.3.1: is the county / council area just the town again ("Cardiff" / "Cardiff", "Glasgow" / "Glasgow City", "Derry/Londonderry" / "County Londonderry")? */
function dirs_county_repeats_town( $county, $town ) {
	$norm = function ( $s ) {
		$s = strtolower( trim( html_entity_decode( (string) $s, ENT_QUOTES ) ) );
		$s = preg_replace( array( '/^(the\s+)?(city and county of|city of|county borough of|royal borough of|borough of|county|co\.?)\s+/', '/\s+(city|city council|council|county borough|borough|district)$/' ), '', $s );
		return trim( preg_replace( '/\s+/', ' ', $s ) );
	};
	$c = $norm( $county );
	if ( '' === $c || '' === trim( (string) $town ) ) {
		return false;
	}
	foreach ( array_merge( array( $town ), explode( '/', (string) $town ) ) as $t ) {
		if ( $norm( $t ) === $c ) {
			return true;
		}
	}
	return false;
}
/** 0.4.2: label of breadcrumb item 2 (the all-venues page), matching that page's H1. */
function dirs_crumb_root() {
	return (string) dirs_cfg( 'copy.crumb_root', dirs_n( 'Many' ) );
}
/** 0.4.4: link of breadcrumb item 2 -- always the plain all-venues page. dirs_places_url() can carry the current
 *  location (GeoDirectory rewrites the archive link on location pages), which made item 2 on a county page link
 *  back to that county page, visible crumb and BreadcrumbList alike. */
function dirs_crumb_root_url() {
	return home_url( '/' . dirs_places_path() . '/' );
}
/** Country slug => name, in the order shown on the site (config places.countries). */
function dirs_countries() {
	$o = array();
	foreach ( (array) dirs_cfg( 'places.countries', array() ) as $name => $x ) {
		$o[ $x[0] ] = $name;
	}
	return $o;
}
function dirs_country_slug( $name ) {
	$k = array_search( (string) $name, dirs_countries(), true );
	return false === $k ? sanitize_title( (string) $name ) : $k;
}
/** What a country calls its second-level areas ("counties", "council areas"). */
function dirs_area_word( $country, $plural = true, $n = null ) {
	if ( null !== $n ) {
		$plural = 1 !== (int) $n;
	}
	$w = (string) ( dirs_cfg( 'places.countries', array() )[ $country ][1] ?? 'areas' );
	return $plural ? $w : preg_replace( array( '/ies$/', '/s$/' ), array( 'y', '' ), $w );
}
/** Published listings per country: name => count, in config order, empty countries left out. */
function dirs_country_counts() {
	static $out = null;
	if ( null !== $out ) {
		return $out;
	}
	global $wpdb;
	$raw = array();
	foreach ( (array) $wpdb->get_results( 'SELECT d.country, COUNT(*) AS n FROM ' . dirs_join() . " WHERE d.country <> '' GROUP BY d.country", ARRAY_A ) as $r ) { // phpcs:ignore
		$raw[ $r['country'] ] = (int) $r['n'];
	}
	$out = array();
	foreach ( dirs_countries() as $name ) {
		if ( ! empty( $raw[ $name ] ) ) {
			$out[ $name ] = $raw[ $name ];
		}
	}
	return $out;
}
/** Country hub URL (/golf/{country}/). */
function dirs_country_url( $country ) {
	return home_url( user_trailingslashit( dirs_places_path() . '/' . dirs_country_slug( $country ) ) );
}
/** County / region page (0.3.34: /places/{country}/{region}/ via dirs_location_canonical()); falls back to the ?county= filter. */
function dirs_county_url( $county, $country = '' ) {
	global $wpdb;
	$county = trim( (string) $county );
	if ( '' === $county ) {
		return dirs_places_url();
	}
	$first = array_keys( dirs_countries() )[0] ?? '';
	$row   = '' !== $country
		? $wpdb->get_row( $wpdb->prepare( 'SELECT country_slug, region_slug FROM ' . $wpdb->prefix . 'geodir_post_locations WHERE region = %s AND country = %s LIMIT 1', $county, $country ) )
		: $wpdb->get_row( $wpdb->prepare( 'SELECT country_slug, region_slug FROM ' . $wpdb->prefix . 'geodir_post_locations WHERE region = %s ORDER BY country_slug = %s DESC LIMIT 1', $county, $first ) );
	if ( $row && $row->region_slug ) {
		return dirs_location_canonical( array( 'type' => 'region', 'country_slug' => $row->country_slug, 'region_slug' => $row->region_slug, 'city' => '', 'city_slug' => '' ) ); // 0.3.34: /places/ (canonical copy)
	}
	return dirs_places_url( array( 'county' => $county ) );
}
/** Town page (0.3.34: /places/{country}/{region}/{city}/ via dirs_location_canonical(); a same-name county twin -> the county). $county keeps same-name towns apart. */
function dirs_town_url( $town, $county = '' ) {
	global $wpdb;
	$town = trim( (string) $town );
	if ( '' === $town ) {
		return dirs_places_url();
	}
	$first = array_keys( dirs_countries() )[0] ?? '';
	$row   = '' !== trim( (string) $county )
		? $wpdb->get_row( $wpdb->prepare( 'SELECT country_slug, region_slug, city_slug FROM ' . $wpdb->prefix . 'geodir_post_locations WHERE region = %s AND city = %s LIMIT 1', $county, $town ) )
		: $wpdb->get_row( $wpdb->prepare( 'SELECT country_slug, region_slug, city_slug FROM ' . $wpdb->prefix . 'geodir_post_locations WHERE city = %s ORDER BY country_slug = %s DESC LIMIT 1', $town, $first ) );
	if ( $row && $row->city_slug ) {
		return dirs_location_canonical( array( 'type' => 'city', 'country_slug' => $row->country_slug, 'region_slug' => $row->region_slug, 'city' => $town, 'city_slug' => $row->city_slug ) ); // 0.3.34: /places/, a county twin -> its county
	}
	$args = array( 'town' => $town );
	if ( '' !== trim( (string) $county ) ) {
		$args['county'] = $county;
	}
	return dirs_places_url( $args );
}
/** Common links: every listing, add a listing, and one per type. */
function dirs_links() {
	$l = array(
		'places' => dirs_places_url(),
		'add'    => function_exists( 'geodir_add_listing_page_url' ) ? geodir_add_listing_page_url( 'gd_place' ) : home_url( '/add-listing/' ),
	);
	foreach ( dirs_types() as $k => $t ) {
		$l[ 'type_' . $k ] = dirs_places_url( array( 'type' => $k ) );
	}
	foreach ( array_keys( dirs_kind_term_ids() ) as $k ) {
		$l[ 'kind_' . $k ] = dirs_kind_url( $k );
	}
	return $l;
}

/* ---------- money ---------- */
function dirs_money( $v ) {
	if ( null === $v || '' === trim( (string) $v ) ) {
		return null;
	}
	$v = str_replace( array( ',', dirs_cfg( 'site.currency', '£' ), ' ' ), '', (string) $v );
	if ( ! is_numeric( $v ) || (float) $v <= 0 || (float) $v > (float) dirs_cfg( 'prices.max_sane', 100000 ) ) {
		return null;
	}
	$f = (float) $v;
	$c = (string) dirs_cfg( 'site.currency', '£' );
	return floor( $f ) == $f ? $c . (int) $f : $c . number_format( $f, 2 );
}
/** Old name kept so ported code reads the same. */
function dirs_gbp( $v ) {
	return dirs_money( $v );
}

/* ---------- types (GeoDirectory categories) ---------- */
/** URL key => array( label, category slug, plural phrase, icon ). */
function dirs_types() {
	return (array) dirs_cfg( 'types', array() );
}
/** The listing's type key: its default category if that is a configured type, else the first configured one it has. */
function dirs_type_key( $r ) {
	static $by_id = null;
	if ( null === $by_id ) {
		$by_id = array();
		foreach ( dirs_types() as $k => $t ) {
			$id = dirs_term_id( $t[1] );
			if ( $id ) {
				$by_id[ $id ] = $k;
			}
		}
	}
	$def = (int) ( $r['default_category'] ?? 0 );
	if ( $def && isset( $by_id[ $def ] ) ) {
		return $by_id[ $def ];
	}
	foreach ( array_filter( array_map( 'intval', explode( ',', (string) ( $r['post_category'] ?? '' ) ) ) ) as $id ) {
		if ( isset( $by_id[ $id ] ) ) {
			return $by_id[ $id ];
		}
	}
	return '';
}
/**
 * Type label for a listing ("Links"), '' when it has none. 0.3.0: a listing whose main kind is not golf shows that kind
 * ("Driving range", "Crazy, mini and adventure golf") instead.
 */
function dirs_vtype( $r ) {
	$pk = dirs_primary_kind( $r );
	if ( '' !== $pk && 'golf' !== $pk ) {
		return (string) dirs_kind( $pk )['chip'];
	}
	$k = dirs_type_key( $r );
	return '' !== $k ? (string) dirs_types()[ $k ][0] : '';
}
/** array( icon name, css class ) for a listing card (0.3.0: the main kind's icon when it is not golf). */
function dirs_type_icon( $r ) {
	$pk = dirs_primary_kind( $r );
	if ( '' !== $pk && 'golf' !== $pk ) {
		return array( (string) ( dirs_kind( $pk )['icon'] ?? 'pin' ), 'ti-k-' . $pk );
	}
	$k = dirs_type_key( $r );
	return '' !== $k ? array( (string) ( dirs_types()[ $k ][3] ?? 'pin' ), 'ti-' . $k ) : array( 'pin', 'ti-none' );
}

/* ---------- access / status wording ---------- */
/** Short access label ("Visitors welcome") from the status map; '' when unknown. */
function dirs_book( $r ) {
	$v = dirs_v( $r, 'access' );
	return '' !== $v ? (string) ( dirs_cfg( 'status', array() )[ $v ][1] ?? '' ) : '';
}

/* ---------- prices ---------- */
/** Headline price columns that exist in the table. */
function dirs_price_cols() {
	return array_values( array_filter( (array) dirs_cfg( 'prices.headline', array() ), 'dirs_col' ) );
}
/**
 * SQL for the lowest headline price on table alias $t (999999 when none). Shared by the price filters and the sort.
 * 0.3.0: on a page about kinds without golf ($kinds, default this page's), their own "from" columns (plus the green fee
 * for a kind with golf_fallback: par 3 courses priced as green fees).
 */
function dirs_price_min_sql( $t, $kinds = null ) {
	$m    = array();
	$max  = (float) dirs_cfg( 'prices.max_sane', 100000 );
	$cols = dirs_price_cols();
	$kinds = null === $kinds ? dirs_ctx_kinds() : (array) $kinds;
	if ( $kinds && ! in_array( 'golf', $kinds, true ) ) {
		list( $kc, $golf ) = dirs_kind_price_cols( $kinds );
		if ( $kc ) {
			$cols = $golf ? array_merge( $kc, $cols ) : $kc;
		}
	}
	foreach ( $cols as $k ) {
		$m[] = "IF({$t}.{$k} REGEXP '^[0-9]+([.][0-9]+)?$' AND {$t}.{$k} > 0 AND {$t}.{$k} <= {$max}, {$t}.{$k} + 0, 999999)";
	}
	if ( ! $m ) {
		return '999999';
	}
	return 1 === count( $m ) ? $m[0] : 'LEAST(' . implode( ', ', $m ) . ')';
}
/** array( value, label ) of the lowest headline price, or null. */
function dirs_min_price( $r ) {
	$best = null;
	foreach ( (array) dirs_cfg( 'prices.headline', array() ) as $k ) {
		$v = str_replace( array( ',', dirs_cfg( 'site.currency', '£' ) ), '', (string) ( $r[ $k ] ?? '' ) );
		if ( null !== dirs_money( $v ) && ( null === $best || (float) $v < $best[0] ) ) {
			// 0.3.4: the "from" fee is described by what it covers ("weekday, 18 holes"), never by its own label again
			// ("Green fee from £95 (Visitor green fee, from)").
			$best = array( (float) $v, 'green_fee_from' === $k ? dirs_fee_covers( $r ) : dirs_price_label( $k ) );
		}
	}
	return $best;
}
/** 0.3.4: what the "from" green fee buys, as the club says it ("weekday, 18 holes"), or ''. Short plain text only. */
function dirs_fee_covers( $r ) {
	$c = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( dirs_v( $r, 'fee_covers' ) ) ) );
	// 0.3.75 (review): the covers text is often shown in brackets ("From £138 (18 holes, …)"), so its own brackets become
	// commas: "winter (Jan-Feb and Nov-Dec 2026)" -> "winter, Jan-Feb and Nov-Dec 2026" (no "…2026))").
	$c = trim( (string) preg_replace( array( '/\s*\(([^()]*)\)/', '/,\s*,/' ), array( ', $1', ',' ), $c ), " ,\t" );
	return mb_strlen( $c ) > 60 ? '' : $c;
}
/**
 * 0.4.7 (FSR 28 Nov polish): the club's season label in plain words. "current (undated)", "(undated 'from' prices)",
 * ", undated" -> "current (the club doesn't date this price list)". Everything else is the club's own wording.
 */
function dirs_season_display( $s ) {
	$s = (string) $s;
	if ( ! preg_match( '/undated|not dated/i', $s ) ) {
		return trim( $s );
	}
	$s = preg_replace( array( '/\s*\((?:current,?\s*)?(?:year not stated,\s*)?(?:undated|not dated)[^()]*\)/i', '/,?\s*\b(?:current,\s*)?(?:undated|not dated)\b/i', '/\(\s*\)/' ), '', $s );
	$s = trim( (string) $s, " ,;\t" );
	return ( '' === $s ? 'current' : $s ) . ' (the club doesn’t date this price list)';
}
/** The day a person read the price list (YYYY-MM-DD), also from "date not given, seen on the club's site on 2026-11-18". */
function dirs_prices_checked_ymd( $r ) {
	$pc = (string) dirs_v( $r, 'prices_checked' );
	if ( preg_match( '/^(\d{4}-\d\d-\d\d)/', $pc, $m ) || preg_match( '/seen on the [a-z]+\W?s (?:own )?site on (\d{4}-\d\d-\d\d)/i', $pc, $m ) ) {
		return $m[1];
	}
	return '';
}
/**
 * 0.4.7 (FSR 28 Nov, MUST 1: Marsden "From £12" over "The from price is for: …18 holes…"): the stored price notes open
 * with "The from price is for: <what green_fee_from buys>". When the page's "From" price is a different, cheaper fee
 * (the 9-hole fee), that lead names the stored green_fee_from by its amount instead, so it never contradicts the From.
 */
function dirs_price_notes_display( $r, $text ) {
	$text = (string) $text;
	if ( ! preg_match( '/^\s*The from price is for:\s*/i', $text, $m ) ) {
		return $text;
	}
	$cur = (string) dirs_cfg( 'site.currency', '£' );
	$gf  = dirs_money( $r['green_fee_from'] ?? '' ) ? (float) str_replace( array( ',', $cur ), '', (string) $r['green_fee_from'] ) : null;
	$fp  = dirs_from_price( $r, array() );
	if ( null === $gf || ! $fp || abs( (float) $fp[0] - $gf ) < 0.005 ) {
		return $text;
	}
	return 'The ' . dirs_money( $gf ) . ' fee is for: ' . substr( $text, strlen( $m[0] ) );
}
/** Hole count a fee text names (9 or 18), or 0: "9 holes", "nine-hole", "18 Holes", "twice round" (18). */
function dirs_text_holes( $t ) {
	$t = strtolower( (string) $t );
	$t = preg_replace( '/\(\s*9[- ]hole course\s*\)|9[- ]hole (?:short )?course/', ' ', $t ); // "18 holes (9-hole course)" buys 18
	$n = preg_match( '/\b(9|nine)[- ]holes?\b/', $t );
	$e = preg_match( '/\b(18|eighteen)[- ]holes?\b|twice round/', $t );
	return $n && ! $e ? 9 : ( $e && ! $n ? 18 : 0 );
}

/** 0.4.12 (FSR 29 Nov): true when a cheaper public visitor fee exists than $from (twilight, 9 holes, another column, or a visitor amount in the price notes). Junior, member, hire and deposit amounts are ignored. */
function dirs_has_cheaper_public_fee( $r, $from ) {
	if ( null === $from ) {
		return false;
	}
	$cur = (string) dirs_cfg( 'site.currency', '£' );
	foreach ( array( 'green_fee_twilight', 'green_fee_9', 'green_fee_weekday', 'green_fee_weekend' ) as $k ) {
		if ( ! dirs_money( $r[ $k ] ?? '' ) ) {
			continue;
		}
		$v = (float) str_replace( array( ',', $cur ), '', (string) $r[ $k ] );
		if ( $v < (float) $from - 0.005 ) {
			return true;
		}
	}
	$notes = (string) ( $r['price_notes'] ?? '' );
	if ( ! preg_match_all( '/£\s*([\d,]+(?:\.\d+)?)/', $notes, $mm, PREG_OFFSET_CAPTURE ) ) {
		return false;
	}
	foreach ( $mm[1] as $hit ) {
		$v = (float) str_replace( ',', '', $hit[0] );
		if ( $v >= (float) $from - 0.005 ) {
			continue;
		}
		$pre = strtolower( substr( $notes, max( 0, $hit[1] - 55 ), 55 ) );
		if ( preg_match( '/junior|child|under[- ]?\d|member|buggy|trolley|hire|deposit|society|with a member|guest of a member/i', $pre ) ) {
			continue;
		}
		return true;
	}
	return false;
}
function dirs_price_label( $k ) {
	foreach ( (array) dirs_cfg( 'prices.groups', array() ) as $rows ) {
		if ( isset( $rows[ $k ] ) ) {
			return (string) $rows[ $k ];
		}
	}
	return '';
}
/**
 * 0.3.0: the headline "from" price of a row for a page about $kinds (null = this page's kinds):
 * the cheapest price of one of the page's kinds, else the golf green fee, else the first kind price (config rank).
 * array( value, label ("Green fee from" / "From"), note (which fee / what it buys) ) or null.
 */
function dirs_from_price( $r, $kinds = null ) {
	if ( dirs_reopen_pending( $r ) ) {
		return null; // 0.3.68: no price while temporarily closed with a stated re-open date
	}
	$kinds = null === $kinds ? dirs_ctx_kinds() : (array) $kinds;
	$kp    = dirs_kind_prices( $r );
	$kl    = (string) dirs_cfg( 'prices.kind_from_label', 'From' );
	$note  = function ( $p ) use ( $kp ) {
		return count( $kp ) > 1 ? trim( strtolower( (string) dirs_kind( $p[0] )['chip'] ) . ( '' !== $p[3] ? ', ' . $p[3] : '' ) ) : $p[3];
	};
	$best = null;
	foreach ( $kp as $p ) {
		if ( in_array( $p[0], $kinds, true ) && ( ! $best || $p[4] < $best[4] ) ) {
			$best = $p;
		}
	}
	if ( $best ) {
		return array( $best[4], $kl, $note( $best ) );
	}
	$m = dirs_min_price( $r );
	if ( $m ) {
		return array( $m[0], (string) dirs_cfg( 'prices.from_label', 'From' ), $m[1] );
	}
	usort( $kp, function ( $a, $b ) {
		return (int) ( dirs_kind( $a[0] )['rank'] ?? 99 ) <=> (int) ( dirs_kind( $b[0] )['rank'] ?? 99 );
	} );
	return $kp ? array( $kp[0][4], $kl, $note( $kp[0] ) ) : null;
}
/** Card / compare price rows: array( label, html ). One neutral line when nothing is stored. */
function dirs_price_rows( $r ) {
	if ( isset( $r['post_content'] ) && dirs_is_closed( $r ) ) {
		return array(); // 0.1.2: no "Green fee from" on a closed course (the red Closed chip says why)
	}
	$m = dirs_from_price( $r );
	if ( $m ) {
		return array( array( $m[1], esc_html( dirs_money( $m[0] ) ) . ( '' !== $m[2] ? ' <small>(' . esc_html( $m[2] ) . ')</small>' : '' ) ) );
	}
	return array( array( 'Prices', esc_html( (string) dirs_cfg( dirs_is_golf( $r ) ? 'copy.no_price' : 'copy.no_price_other', 'see website' ) ) ) );
}
/** Venue page price table: group heading => list of array( label, "£45" ). Empty groups left out. */
function dirs_venue_prices( $r ) {
	$out = array();
	if ( dirs_reopen_pending( $r ) ) {
		return $out; // 0.3.68
	}
	// 0.3.75 (review: Marsden "Cheapest £15" above "9 holes £12"; Fulneck led with 18-hole fees): the headline "From"
	// fee (cheapest public visitor fee, config prices.headline) is the first row, and "Cheapest" only labels the fee that
	// really is the cheapest. A green_fee_from that is not the cheapest is labelled by what it covers.
	$hm   = dirs_min_price( $r );
	$hv   = $hm ? (float) $hm[0] : null;
	$head = (array) dirs_cfg( 'prices.headline', array() );
	foreach ( (array) dirs_cfg( 'prices.groups', array() ) as $g => $rows ) {
		$first = array();
		$rest  = array();
		foreach ( $rows as $k => $label ) {
			$m = dirs_money( $r[ $k ] ?? '' );
			if ( ! $m ) {
				continue;
			}
			$v     = (float) str_replace( array( ',', dirs_cfg( 'site.currency', '£' ) ), '', (string) $r[ $k ] );
			$gf    = dirs_money( $r['green_fee_from'] ?? '' ) ? (float) str_replace( array( ',', dirs_cfg( 'site.currency', '£' ) ), '', (string) $r['green_fee_from'] ) : null;
			if ( 'green_fee_from' !== $k && in_array( $k, $head, true ) && null !== $gf && abs( $v - $gf ) < 0.005 ) {
				continue; // same fee as the "from" row (Harwood "midweek £40" and "18 holes, weekday £40"): shown once
			}
			$isMin = null !== $hv && in_array( $k, $head, true ) && abs( $v - $hv ) < 0.005;
			if ( 'green_fee_from' === $k ) {
				$cv = dirs_fee_covers( $r );
				if ( $isMin && dirs_has_cheaper_public_fee( $r, $v ) ) {
					$label = 'Standard visitor green fee'; // 0.4.12: any cheaper public visitor fee (twilight, PM, notes), not only twilight
				}
				if ( $isMin ) {
					$label .= '' !== $cv ? ': ' . $cv : '';
				} else {
					$label = '' !== $cv ? dirs_ucfirst( $cv ) : 'Visitor green fee';
				}
			}
			if ( $isMin && ! $first ) {
				$first[] = array( $label, $m );
			} else {
				$rest[] = array( $label, $m );
			}
		}
		if ( $first || $rest ) {
			$out[ $g ] = array_merge( $first, $rest );
		}
	}
	// 0.2.0: per-course "from" prices at a multi-course venue (config prices.subunit_field, "Course | 95 | season").
	foreach ( dirs_course_fees( $r ) as $cf ) {
		$cs = trim( (string) preg_replace( '/\s*\(([^()]*)\)/', ', $1', $cf[2] ), ' ,' ); // 0.3.75: no "(… (fairway mats))"
		if ( preg_match( '/undated|not dated/i', $cs ) ) { // 0.4.7: plain words
			$cs = trim( (string) preg_replace( '/\s*\(the club doesn’t date this price list\)$/', '', dirs_season_display( $cs ) ), ' ,' );
			$cs = trim( (string) preg_replace( '/^current,?\s*/i', '', $cs ) . ', not dated by the club', ' ,' );
		}
		$out[ (string) dirs_cfg( 'prices.subunit_group', 'By course' ) ][] = array( $cf[0] . ( '' !== $cs ? ' (' . $cs . ')' : '' ), $cf[1] );
	}
	// 0.3.0: driving range / par 3 / footgolf / crazy golf "from" prices with what they buy ("£6 (50 balls)").
	foreach ( dirs_kind_prices( $r ) as $p ) {
		$out[ (string) dirs_cfg( 'prices.kind_group', 'Activity prices (from)' ) ][] = array( $p[1], $p[2] . ( '' !== $p[3] ? ' (' . $p[3] . ')' : '' ) );
	}
	return $out;
}
/** 0.2.0: array( course name, "£95", season ) per valid line of the course fees field. Bad or members-only lines are skipped. */
function dirs_course_fees( $r ) {
	$f = (string) dirs_cfg( 'prices.subunit_field', '' );
	if ( '' === $f || '' === trim( (string) ( $r[ $f ] ?? '' ) ) ) {
		return array();
	}
	$out = array();
	foreach ( preg_split( '/\r\n|\n|\r/', (string) $r[ $f ] ) as $line ) {
		$p = array_map( 'trim', explode( '|', $line ) );
		if ( count( $p ) < 2 || '' === $p[0] || preg_match( '/\bmembers?\b/i', $line ) ) {
			continue;
		}
		$m = dirs_money( str_replace( array( ',', dirs_cfg( 'site.currency', '£' ) ), '', $p[1] ) );
		if ( $m ) {
			$out[] = array( $p[0], $m, (string) ( $p[2] ?? '' ) );
		}
	}
	return $out;
}


/**
 * 0.3.73: keep GeoDirectory's CPT / category / tag rewrite slugs in line with places.places_path.
 * Runs once when they drift (first request after a rename), then flush_rewrite_rules.
 */
function dirs_sync_gd_listing_slug( $flush = false ) {
	if ( ! function_exists( 'geodir_get_option' ) ) {
		return false;
	}
	$want = dirs_places_path();
	$s    = get_option( 'geodir_settings', array() );
	$cur  = $s['post_types']['gd_place']['rewrite']['slug'] ?? '';
	if ( $cur === $want ) {
		return false;
	}
	if ( isset( $s['post_types']['gd_place'] ) ) {
		$s['post_types']['gd_place']['has_archive']     = $want;
		$s['post_types']['gd_place']['rewrite']['slug'] = $want;
	}
	if ( isset( $s['taxonomies']['gd_placecategory'] ) ) {
		$s['taxonomies']['gd_placecategory']['listing_slug']            = $want;
		$s['taxonomies']['gd_placecategory']['args']['rewrite']['slug'] = $want;
	}
	if ( isset( $s['taxonomies']['gd_place_tags'] ) ) {
		$s['taxonomies']['gd_place_tags']['listing_slug']            = $want . '/tags';
		$s['taxonomies']['gd_place_tags']['args']['rewrite']['slug'] = $want . '/tags';
	}
	update_option( 'geodir_settings', $s );
	if ( $flush ) {
		flush_rewrite_rules( false );
	}
	return true;
}
// Update the option before GeoDirectory registers the CPT (init 10); flush after, once, if it drifted.
add_action( 'plugins_loaded', function () {
	$GLOBALS['dirs_listing_slug_flushed'] = dirs_sync_gd_listing_slug( false );
}, 20 );
add_action( 'init', function () {
	if ( ! empty( $GLOBALS['dirs_listing_slug_flushed'] ) ) {
		flush_rewrite_rules( false );
	}
}, 20 );
