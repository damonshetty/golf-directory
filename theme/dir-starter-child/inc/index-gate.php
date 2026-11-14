<?php
/**
 * 0.3.69: launch noindex gate (Carp deranking lessons, research/index-waves/README.md).
 *
 * Master switch seo.index_gate.enabled stays OFF: every front-end page is noindex, as now. A localhost-only
 * override (option dirs_index_gate_override or env DIRS_INDEX_GATE = on|off) is for the QA script and is
 * ignored on any non-local host.
 *
 * When the switch is ON:
 *  - Course listings are indexable only if they are in the wave-1 allowlist (inc/data/wave1.csv) and still
 *    published, checked, and not a (TEST) fixture. Thin / non-wave courses stay searchable on the site.
 *  - Hubs: the home page, plus country and county pages that have at least seo.index_gate.hub_min (5)
 *    allowlisted courses. Town pages stay noindex.
 *  - Guides that already pass the 5-course minimum (dirs_guides_live_list), and the guides index when any
 *    of those exist. The /9-hole-golf/ index stays behind its own 25-county gate.
 *  - Everything else is noindex. The sitemap lists only those indexable URLs.
 *
 * Canonical URLs are not changed by this file.
 */
defined( 'ABSPATH' ) || exit;

/** True when the launch index gate is on (config, or a localhost-only override). */
function dirs_index_gate_on() {
	$over = dirs_index_gate_override();
	if ( null !== $over ) {
		return $over;
	}
	return (bool) dirs_cfg( 'seo.index_gate.enabled', false );
}

/**
 * Localhost-only override: 'on' / 'off' from option dirs_index_gate_override or env DIRS_INDEX_GATE.
 * Returns true/false, or null to use the config switch. Never honoured off localhost.
 */
function dirs_index_gate_override() {
	if ( ! function_exists( 'dirs_is_local_host' ) || ! dirs_is_local_host() ) {
		return null;
	}
	$v = getenv( 'DIRS_INDEX_GATE' );
	if ( false === $v || '' === $v ) {
		$v = get_option( 'dirs_index_gate_override', '' );
	}
	$v = strtolower( trim( (string) $v ) );
	if ( in_array( $v, array( 'on', '1', 'true' ), true ) ) {
		return true;
	}
	if ( in_array( $v, array( 'off', '0', 'false' ), true ) ) {
		return false;
	}
	return null;
}

/** Allowlisted wave-1 post IDs that are still published, checked, and not a (TEST) fixture. */
function dirs_gate_wave1_ids() {
	static $m = null;
	if ( null !== $m ) {
		return $m;
	}
	$ids = dirs_gate_wave1_file_ids();
	if ( ! $ids ) {
		return $m = array();
	}
	global $wpdb;
	$in  = implode( ',', array_map( 'intval', array_keys( $ids ) ) );
	$ok  = $wpdb->get_col( 'SELECT d.post_id FROM ' . dirs_join( true ) . " WHERE d.post_id IN ({$in}) AND d.last_checked IS NOT NULL AND d.last_checked <> '' AND p.post_title NOT LIKE '%(TEST)%' ORDER BY d.post_id" ); // phpcs:ignore
	return $m = array_flip( array_map( 'intval', (array) $ok ) );
}

/** Raw post_id set from the wave-1 CSV (no DB check). */
function dirs_gate_wave1_file_ids() {
	static $m = null;
	if ( null !== $m ) {
		return $m;
	}
	$m    = array();
	$rel  = (string) dirs_cfg( 'seo.index_gate.wave_file', 'inc/data/wave1.csv' );
	$path = DIRS_DIR . '/' . ltrim( $rel, '/' );
	if ( ! is_readable( $path ) ) {
		return $m;
	}
	$fh = fopen( $path, 'r' );
	if ( ! $fh ) {
		return $m;
	}
	$header = fgetcsv( $fh );
	$col    = 0;
	if ( is_array( $header ) ) {
		$idx = array_search( 'post_id', $header, true );
		if ( false !== $idx ) {
			$col = (int) $idx;
		} elseif ( isset( $header[0] ) && ! ctype_digit( (string) $header[0] ) ) {
			// header row without a post_id name: skip it, already consumed
			$col = 0;
		} else {
			rewind( $fh );
		}
	}
	while ( ( $row = fgetcsv( $fh ) ) !== false ) {
		$id = (int) ( $row[ $col ] ?? 0 );
		if ( $id > 0 ) {
			$m[ $id ] = true;
		}
	}
	fclose( $fh );
	return $m;
}

/** Allowlisted-course counts keyed by "country_slug" and "country_slug/region_slug". */
function dirs_gate_hub_counts() {
	static $m = null;
	if ( null !== $m ) {
		return $m;
	}
	$m    = array();
	$ids  = array_keys( dirs_gate_wave1_ids() );
	if ( ! $ids || ! defined( 'GEODIR_LOCATIONS_TABLE' ) ) {
		return $m;
	}
	global $wpdb;
	$in = implode( ',', array_map( 'intval', $ids ) );
	$L  = GEODIR_LOCATIONS_TABLE;
	$sql = "SELECT l.country_slug c, l.region_slug r, COUNT(DISTINCT d.post_id) n
		FROM " . dirs_table() . " d
		JOIN {$wpdb->posts} p ON p.ID = d.post_id AND p.post_status = 'publish'
		JOIN {$L} l ON l.country = d.country AND l.region = d.region
		WHERE d.post_id IN ({$in}) AND d.post_status = 'publish'
		GROUP BY l.country_slug, l.region_slug";
	foreach ( (array) $wpdb->get_results( $sql, ARRAY_A ) as $row ) { // phpcs:ignore
		$c = (string) $row['c'];
		$r = (string) $row['r'];
		$n = (int) $row['n'];
		$m[ $c . '/' . $r ] = $n;
		$m[ $c ]            = ( $m[ $c ] ?? 0 ) + $n;
	}
	return $m;
}

function dirs_gate_hub_min() {
	return max( 1, (int) dirs_cfg( 'seo.index_gate.hub_min', 5 ) );
}

function dirs_gate_hub_ok( $country_slug, $region_slug = '' ) {
	$k = $country_slug . ( '' !== $region_slug ? '/' . $region_slug : '' );
	return (int) ( dirs_gate_hub_counts()[ $k ] ?? 0 ) >= dirs_gate_hub_min();
}

/** True when the current front-end request may be indexed once the gate is ON. */
function dirs_gate_current_indexable() {
	if ( is_admin() || is_feed() || is_404() || is_search() || is_robots() || is_trackback() ) {
		return false;
	}
	if ( function_exists( 'geodir_is_page' ) && geodir_is_page( 'search' ) ) {
		return false;
	}
	if ( is_paged() || ( isset( $_GET['pg'] ) && (int) $_GET['pg'] > 1 ) ) { // phpcs:ignore
		return false;
	}

	if ( is_front_page() ) {
		return true;
	}

	$pt = dirs_cfg( 'site.post_type', 'gd_place' );
	if ( is_singular( $pt ) ) {
		return isset( dirs_gate_wave1_ids()[ (int) get_queried_object_id() ] );
	}

	$g = (string) get_query_var( 'dirs_guide' );
	if ( '' !== $g ) {
		if ( '_index' === $g ) {
			return (bool) dirs_guides_live_list();
		}
		if ( '_nine' === $g ) {
			return function_exists( 'dirs_nine_index_on' ) && dirs_nine_index_on();
		}
		return isset( dirs_guides_live_list()[ $g ] );
	}

	if ( function_exists( 'dirs_is_location_hub' ) && dirs_is_location_hub() ) {
		$loc = dirs_location_ctx();
		if ( ! $loc ) {
			return false;
		}
		if ( 'country' === $loc['type'] ) {
			return dirs_gate_hub_ok( $loc['country_slug'] );
		}
		if ( 'region' === $loc['type'] ) {
			return dirs_gate_hub_ok( $loc['country_slug'], $loc['region_slug'] );
		}
		return false; // towns, and any other depth
	}

	// Canonical county list: /places/{country}/{region}/ with no town, filter, category or search.
	if ( function_exists( 'dirs_is_listing' ) && dirs_is_listing() ) {
		$co = (string) get_query_var( 'country' );
		$re = (string) get_query_var( 'region' );
		$ci = (string) get_query_var( 'city' );
		if ( '' === $co || '' === $re || '' !== $ci || is_tax() ) {
			return false;
		}
		if ( function_exists( 'dirs_active_filters' ) && dirs_active_filters() ) {
			return false;
		}
		return dirs_gate_hub_ok( $co, $re );
	}

	return false;
}

/**
 * Pages sitemap when the gate is ON: home, the guides index (if any live guide exists), each live guide,
 * and the 9-hole index only once its own gate is on.
 */
function dirs_gate_pages_sitemap() {
	$list = array();
	$home = (int) get_option( 'page_on_front' );
	if ( $home ) {
		$list[] = array(
			'loc'     => home_url( '/' ),
			'lastmod' => get_post_modified_time( 'c', true, $home ),
		);
	}
	if ( function_exists( 'dirs_guides_live_list' ) && dirs_guides_live_list() ) {
		$gl     = dirs_guides_live_list();
		$latest = max( array_map( function ( $x ) { return (string) $x[1]; }, $gl ) );
		$list[] = array( 'loc' => dirs_guide_url(), 'lastmod' => '' !== $latest ? $latest : gmdate( 'Y-m-d' ) );
		foreach ( $gl as $slug => $x ) {
			$list[] = array( 'loc' => dirs_guide_url( $slug ), 'lastmod' => '' !== $x[1] ? $x[1] : gmdate( 'Y-m-d' ) );
		}
		if ( function_exists( 'dirs_nine_index_on' ) && dirs_nine_index_on() ) {
			$list[] = array( 'loc' => dirs_nine_index_url(), 'lastmod' => gmdate( 'Y-m-d' ) );
		}
	}
	return $list;
}

/** Every URL the gate would put in the sitemap (for the QA script). */
function dirs_gate_expected_sitemap_urls() {
	$out = array();
	foreach ( dirs_gate_pages_sitemap() as $e ) {
		$out[] = $e['loc'];
	}
	foreach ( array_keys( dirs_gate_wave1_ids() ) as $id ) {
		$u = get_permalink( $id );
		if ( $u ) {
			$out[] = $u;
		}
	}
	$min = dirs_gate_hub_min();
	foreach ( dirs_gate_hub_counts() as $k => $n ) {
		if ( $n < $min || false === strpos( $k, '/' ) ) {
			continue;
		}
		$out[] = dirs_ix_places_url( $k );
	}
	foreach ( dirs_gate_hub_counts() as $k => $n ) {
		if ( $n < $min || false !== strpos( $k, '/' ) ) {
			continue;
		}
		$out[] = home_url( user_trailingslashit( 'location/' . $k ) );
	}
	$norm = array();
	foreach ( $out as $u ) {
		$norm[ untrailingslashit( $u ) ] = true;
	}
	return array_keys( $norm );
}

/* ---------- robots: OFF = everything noindex; ON = allowlist only ---------- */
add_filter( 'wp_robots', function ( $r ) {
	if ( is_admin() ) {
		return $r;
	}
	if ( ! dirs_index_gate_on() || ! dirs_gate_current_indexable() ) {
		$r['noindex'] = true;
		unset( $r['index'] );
		return $r;
	}
	unset( $r['noindex'], $r['nofollow'] );
	if ( empty( $r['follow'] ) ) {
		$r['follow'] = true;
	}
	return $r;
}, PHP_INT_MAX - 1 );

/* ---------- sitemap: only indexable URLs while the switch is on ---------- */
add_filter( 'wp_sitemaps_posts_query_args', function ( $args, $post_type ) {
	if ( ! dirs_index_gate_on() ) {
		return $args;
	}
	if ( dirs_cfg( 'site.post_type', 'gd_place' ) === $post_type ) {
		$ids              = array_keys( dirs_gate_wave1_ids() );
		$args['post__in'] = $ids ? $ids : array( 0 );
		$args['orderby']  = 'ID';
	}
	if ( 'page' === $post_type ) {
		$front            = (int) get_option( 'page_on_front' );
		$args['post__in'] = $front ? array( $front ) : array( 0 );
	}
	return $args;
}, 20, 2 );

add_filter( 'wp_sitemaps_taxonomies', function ( $tax ) {
	return dirs_index_gate_on() ? array() : $tax;
}, 20 );

add_filter( 'geodir_location_sitemaps_locations_pre_url_list', function ( $list, $type, $page ) {
	if ( ! dirs_index_gate_on() ) {
		return $list;
	}
	if ( ! in_array( $type, array( 'country', 'region' ), true ) ) {
		return array();
	}
	$out = array();
	$min = dirs_gate_hub_min();
	foreach ( dirs_gate_hub_counts() as $k => $n ) {
		if ( $n < $min ) {
			continue;
		}
		$depth = substr_count( $k, '/' );
		if ( 'country' === $type && 0 === $depth ) {
			$out[] = array( 'loc' => home_url( user_trailingslashit( 'location/' . $k ) ) );
		} elseif ( 'region' === $type && 1 === $depth ) {
			$out[] = array( 'loc' => dirs_ix_places_url( $k ) );
		}
	}
	usort( $out, function ( $a, $b ) { return strcmp( $a['loc'], $b['loc'] ); } );
	$max = (int) wp_sitemaps_get_max_urls( 'location' );
	return array_slice( $out, max( 0, (int) $page - 1 ) * $max, $max );
}, 20, 3 );
