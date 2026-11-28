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
 * Canonical URLs of main (clean) pages are not changed by this file.
 *
 * 0.3.70: faceted / utility URLs are always noindex, follow, with a canonical to the clean main
 * page, and are never in the sitemap, whether the gate is ON or OFF: query-string URLs (filters,
 * sort, s=, near/me, distance and any other query), archive page 2+, feeds, author/date/tag
 * archives, attachment pages, and GeoDirectory category+location lists that duplicate a location list.
 */
defined( 'ABSPATH' ) || exit;

/**
 * 0.4.1 HOME-ONLY mode: only the front page may be indexed; every other URL stays noindex and the sitemap lists just the
 * home URL. It needs no database change: blog_public stays 0 (so core keeps its noindex headers on feeds, wp-json and
 * robots.txt), and this file replaces the meta robots value. Switch: wp-config.php DIRS_INDEX_HOME_ONLY (true|false),
 * else option dirs_index_home_only ('1'|'0'), else config seo.index_gate.home_only. Off = everything noindex again.
 */
function dirs_index_home_only() {
	if ( defined( 'DIRS_INDEX_HOME_ONLY' ) ) {
		return (bool) DIRS_INDEX_HOME_ONLY;
	}
	$o = (string) get_option( 'dirs_index_home_only', '' );
	if ( '1' === $o || '0' === $o ) {
		return '1' === $o;
	}
	return (bool) dirs_cfg( 'seo.index_gate.home_only', false );
}

/** True when the launch index gate is on (config, home-only mode, or a localhost-only override). */
function dirs_index_gate_on() {
	$over = dirs_index_gate_override();
	if ( null !== $over ) {
		return $over;
	}
	return dirs_index_home_only() || (bool) dirs_cfg( 'seo.index_gate.enabled', false );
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
	$ids = dirs_index_home_only() ? array() : dirs_gate_wave1_file_ids(); // 0.4.1: no courses in home-only mode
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
	if ( function_exists( 'dirs_is_utility_url' ) && dirs_is_utility_url() ) {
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
	if ( dirs_index_home_only() ) { // 0.4.1: nothing but the front page
		return false;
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

	// 0.3.74: the country hub moved to the listing archive /golf/{country}/ in 0.3.73; same hub_min rule as before.
	if ( function_exists( 'dirs_is_country_hub' ) && dirs_is_country_hub() ) {
		return dirs_gate_hub_ok( (string) get_query_var( 'country' ) );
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
	if ( dirs_index_home_only() ) { // 0.4.1: the home URL only
		return $list;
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
		$out[] = dirs_ix_places_url( $k );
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
			$out[] = array( 'loc' => dirs_ix_places_url( $k ) );
		} elseif ( 'region' === $type && 1 === $depth ) {
			$out[] = array( 'loc' => dirs_ix_places_url( $k ) );
		}
	}
	usort( $out, function ( $a, $b ) { return strcmp( $a['loc'], $b['loc'] ); } );
	$max = (int) wp_sitemaps_get_max_urls( 'location' );
	return array_slice( $out, max( 0, (int) $page - 1 ) * $max, $max );
}, 20, 3 );


/* ---------- 0.3.70: utility / faceted URLs (always, gate ON or OFF) ---------- */

/**
 * True when the current front-end request is a faceted or utility URL: it must be noindex, follow,
 * canonicalise to the clean main page, and stay out of the sitemap.
 */
function dirs_is_utility_url() {
	if ( is_admin() ) {
		return false;
	}
	if ( is_feed() || is_author() || is_date() || is_attachment() || is_tag() ) {
		return true;
	}
	if ( is_paged() || ( isset( $_GET['pg'] ) && (int) $_GET['pg'] > 1 ) ) { // phpcs:ignore
		return true;
	}
	$path = (string) wp_parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH ); // phpcs:ignore
	if ( preg_match( '#/page/[0-9]+/?$#', $path ) ) {
		return true;
	}
	if ( dirs_request_has_query_string() ) {
		return true;
	}
	// GD category (or tag) + location lists that are a duplicate of the plain location list.
	if ( function_exists( 'dirs_is_listing' ) && dirs_is_listing() && function_exists( 'dirs_canon_listing' ) && function_exists( 'dirs_listing_ctx' ) ) {
		$c  = dirs_listing_ctx();
		$cx = dirs_canon_listing( $c );
		if ( '' !== $cx ) {
			$cur = home_url( user_trailingslashit( $path ? $path : '/' ) );
			if ( untrailingslashit( $cx ) !== untrailingslashit( $cur ) ) {
				return true;
			}
		}
	}
	return false;
}

/** True when the requested URL itself carries a non-empty query string (not WP rewrite vars). */
function dirs_request_has_query_string() {
	$q = (string) wp_parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_QUERY ); // phpcs:ignore
	if ( '' === $q ) {
		return false;
	}
	parse_str( $q, $args );
	foreach ( (array) $args as $v ) {
		if ( '' !== $v && null !== $v && array() !== $v ) {
			return true;
		}
	}
	return false;
}

/** The clean main-page URL a utility request should point its canonical at. */
function dirs_utility_canonical() {
	if ( is_attachment() ) {
		$parent = wp_get_post_parent_id( get_queried_object_id() );
		$u      = $parent ? get_permalink( $parent ) : '';
		return $u ? $u : home_url( '/' );
	}
	if ( is_feed() ) {
		$path = (string) wp_parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH ); // phpcs:ignore
		$path = preg_replace( '#/(feed|rdf|rss|rss2|atom)/?$#', '/', $path );
		$path = $path ? $path : '/';
		return home_url( user_trailingslashit( $path ) );
	}
	if ( is_author() || is_date() || is_tag() ) {
		return home_url( '/' );
	}
	if ( function_exists( 'dirs_is_location_hub' ) && dirs_is_location_hub() && function_exists( 'dirs_location_ctx' ) ) {
		$loc = dirs_location_ctx();
		if ( $loc && function_exists( 'dirs_location_canonical' ) ) {
			return dirs_location_canonical( $loc );
		}
	}
	if ( function_exists( 'dirs_is_listing' ) && dirs_is_listing() && function_exists( 'dirs_listing_ctx' ) ) {
		$c           = dirs_listing_ctx();
		$c['paged']  = 1;
		$c['f']      = array();
		if ( function_exists( 'dirs_canon_listing' ) && '' !== ( $cx = dirs_canon_listing( $c ) ) ) {
			return $cx;
		}
		if ( is_singular() ) {
			$u = get_permalink( get_queried_object_id() );
			if ( $u ) {
				return $u;
			}
		}
	}
	if ( is_singular() ) {
		$u = get_permalink( get_queried_object_id() );
		if ( $u ) {
			return $u;
		}
	}
	if ( is_front_page() && ! is_paged() && ! is_search() ) {
		return home_url( '/' );
	}
	$path = (string) wp_parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH ); // phpcs:ignore
	$path = preg_replace( '#/page/[0-9]+/?$#', '/', $path );
	$path = $path ? $path : '/';
	return home_url( user_trailingslashit( $path ) );
}

/** True when a sitemap <loc> is a utility / faceted URL and must be dropped. */
function dirs_sitemap_loc_is_utility( $url ) {
	$p = wp_parse_url( (string) $url );
	if ( ! empty( $p['query'] ) ) {
		return true;
	}
	$path = trim( (string) ( $p['path'] ?? '' ), '/' );
	if ( preg_match( '#(?:^|/)page/[0-9]+$#', $path ) ) {
		return true;
	}
	if ( preg_match( '#(?:^|/)(feed|rdf|rss|rss2|atom)$#', $path ) ) {
		return true;
	}
	if ( preg_match( '#^author/#', $path ) || preg_match( '#^[0-9]{4}(/[0-9]{2}){0,2}$#', $path ) ) {
		return true;
	}
	if ( false !== strpos( $path, '/attachment/' ) || preg_match( '#(^|/)report-a-change$#', $path ) ) {
		return true;
	}
	return false;
}

/* Robots: always noindex, follow (leave pre-launch nofollow from blog_public = 0 in place). */
add_filter( 'wp_robots', function ( $r ) {
	if ( is_admin() || ! dirs_is_utility_url() ) {
		return $r;
	}
	$r['noindex'] = true;
	unset( $r['index'] );
	if ( empty( $r['nofollow'] ) ) {
		$r['follow'] = true;
	}
	return $r;
}, PHP_INT_MAX - 2 );

add_filter( 'get_canonical_url', function ( $url ) {
	if ( dirs_is_utility_url() ) {
		$u = dirs_utility_canonical();
		if ( $u ) {
			return $u;
		}
	}
	return $url;
}, 100 );

/* Feeds already send X-Robots-Tag; keep it, and add follow when the site is public. */
add_action( 'template_redirect', function () {
	if ( is_feed() && ! headers_sent() ) {
		$tag = ( '0' === (string) get_option( 'blog_public' ) ) ? 'noindex, nofollow' : 'noindex, follow';
		header( 'X-Robots-Tag: ' . $tag, true );
	}
}, 11 );

/* Strip utility URLs from every sitemap urlset (core, Location Manager, extra lists). */
add_action( 'template_redirect', function () {
	$path = (string) wp_parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH ); // phpcs:ignore
	if ( ! preg_match( '#/wp-sitemap#', $path ) ) {
		return;
	}
	ob_start( function ( $xml ) {
		if ( false === strpos( (string) $xml, '<url>' ) ) {
			return $xml;
		}
		return preg_replace_callback(
			'#<url>.*?</url>#s',
			function ( $m ) {
				if ( preg_match( '#<loc>([^<]+)</loc>#', $m[0], $l ) && dirs_sitemap_loc_is_utility( html_entity_decode( $l[1], ENT_QUOTES, 'UTF-8' ) ) ) {
					return '';
				}
				return $m[0];
			},
			(string) $xml
		);
	} );
}, 0 );
