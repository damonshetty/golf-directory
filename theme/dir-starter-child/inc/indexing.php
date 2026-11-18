<?php
/**
 * 0.3.26 Carp lessons (18 Oct 2026, Everything Carp 1.6.6 / 1.6.11, sections 7-10 of its lessons doc), golf version.
 *
 *  - ONE XML sitemap: WordPress core /wp-sitemap.xml (golf has no Yoast; adding it would add a plugin, its front-end
 *    output and a second sitemap system to switch off again). /sitemap.xml, /sitemap_index.xml and /sitemap-index.xml
 *    301 to it in one hop, so a Search Console submission of any of the usual names lands on the one index.
 *  - robots.txt: exactly ONE "Sitemap:" line (home URL + seo.sitemap_path), added last; every other Sitemap line removed.
 *    Built from home_url(), so it follows the live domain after the launch search-replace (no hard-coded host).
 *  - Location Manager sitemaps list canonical, indexable URLs only: country hubs /location/<country>/, county and town
 *    lists at /places/<country>/<county>/[<town>/] (the /location/ twins canonicalise there, inc/location.php), and only
 *    counties with >= places.thin_page_min and towns with >= places.town_index_min of their own open venues.
 *  - Search (?s= and /search/): noindex, follow (core printed noindex, nofollow; links on search pages should be followed).
 *  - Single-hop 301s on /places/ 404s: nation and county spellings (ni, cymru, durham, derry...), a removed town -> its
 *    county list, bare /places/tag/<x>/ -> /places/tags/<x>/. Never touches a URL that already resolves.
 */
defined( 'ABSPATH' ) || exit;

/** Nation slug aliases (shared by /location/ and /places/ redirects). */
function dirs_ix_country_aliases() {
	return array( 'ni' => 'northern-ireland', 'n-ireland' => 'northern-ireland', 'cymru' => 'wales', 'alba' => 'scotland' );
}
/** County / council-area slug aliases per nation; a redirect only happens when the target exists. */
function dirs_ix_region_aliases() {
	return array(
		'england'          => array(
			'county-durham'   => 'durham', // either spelling can be the stored one: only an existing target is used
			'co-durham'       => 'county-durham',
			'durham'          => 'county-durham',
			'london'          => 'greater-london',
			'manchester'      => 'greater-manchester',
			'east-yorkshire'  => 'east-riding-of-yorkshire',
			'east-riding'     => 'east-riding-of-yorkshire',
			'city-of-bristol' => 'bristol',
		),
		'wales'            => array( 'anglesey' => 'isle-of-anglesey', 'ynys-mon' => 'isle-of-anglesey', 'merthyr' => 'merthyr-tydfil', 'caerffili' => 'caerphilly', 'sir-gar' => 'carmarthenshire' ),
		'scotland'         => array( 'highlands' => 'highland', 'kingdom-of-fife' => 'fife' ),
		'northern-ireland' => array(
			'antrim' => 'county-antrim', 'co-antrim' => 'county-antrim', 'armagh' => 'county-armagh', 'co-armagh' => 'county-armagh',
			'down' => 'county-down', 'co-down' => 'county-down', 'fermanagh' => 'county-fermanagh', 'co-fermanagh' => 'county-fermanagh',
			'tyrone' => 'county-tyrone', 'co-tyrone' => 'county-tyrone', 'londonderry' => 'county-londonderry', 'co-londonderry' => 'county-londonderry',
			'derry' => 'county-londonderry', 'co-derry' => 'county-londonderry', 'county-derry' => 'county-londonderry',
		),
	);
}
/** True when a Location Manager country / region / town slug path exists. */
function dirs_ix_loc_exists( $c, $r = '', $t = '' ) {
	global $wpdb;
	if ( ! defined( 'GEODIR_LOCATIONS_TABLE' ) ) {
		return false;
	}
	$sql = 'SELECT location_id FROM ' . GEODIR_LOCATIONS_TABLE . ' WHERE country_slug = %s';
	$a   = array( $c );
	if ( '' !== $r ) {
		$sql .= ' AND region_slug = %s';
		$a[]  = $r;
	}
	if ( '' !== $t ) {
		$sql .= ' AND city_slug = %s';
		$a[]  = $t;
	}
	return (bool) $wpdb->get_var( $wpdb->prepare( $sql . ' LIMIT 1', $a ) ); // phpcs:ignore
}
/** The existing region slug for $r in $c (itself, or its alias), or ''. */
function dirs_ix_region_resolve( $c, $r ) {
	if ( dirs_ix_loc_exists( $c, $r ) ) {
		return $r;
	}
	$a = dirs_ix_region_aliases()[ $c ][ $r ] ?? '';
	return ( '' !== $a && dirs_ix_loc_exists( $c, $a ) ) ? $a : '';
}

/**
 * Open published venues per Location Manager place, by slug path: 'c/r' => [n, lastmod] and 'c/r/t' => [n, lastmod],
 * plus 'c' => [n, lastmod]. Same matching as the hubs (dirs_location_venue_ids: country / region / city names).
 */
function dirs_ix_loc_counts() {
	static $m = null;
	if ( null !== $m ) {
		return $m;
	}
	$m = get_transient( 'dirs_ix_loc_counts' );
	if ( is_array( $m ) && ( $m['_v'] ?? '' ) === DIRS_VER ) {
		return $m;
	}
	global $wpdb;
	$m = array( '_v' => DIRS_VER );
	if ( ! defined( 'GEODIR_LOCATIONS_TABLE' ) ) {
		return $m;
	}
	$t    = dirs_table();
	$L    = GEODIR_LOCATIONS_TABLE;
	$open = dirs_open_sql( 'd' );
	$q    = array(
		"SELECT l.country_slug c, l.region_slug r, l.city_slug t, COUNT(DISTINCT d.post_id) n, MAX(p.post_modified_gmt) lm FROM {$L} l JOIN {$t} d ON d.country = l.country AND d.region = l.region AND d.city = l.city JOIN {$wpdb->posts} p ON p.ID = d.post_id WHERE d.post_status = 'publish' AND p.post_status = 'publish'{$open} GROUP BY l.country_slug, l.region_slug, l.city_slug",
		"SELECT x.c, x.r, '' t, COUNT(DISTINCT d.post_id) n, MAX(p.post_modified_gmt) lm FROM (SELECT DISTINCT country, region, country_slug c, region_slug r FROM {$L}) x JOIN {$t} d ON d.country = x.country AND d.region = x.region JOIN {$wpdb->posts} p ON p.ID = d.post_id WHERE d.post_status = 'publish' AND p.post_status = 'publish'{$open} GROUP BY x.c, x.r",
		"SELECT x.c, '' r, '' t, COUNT(DISTINCT d.post_id) n, MAX(p.post_modified_gmt) lm FROM (SELECT DISTINCT country, country_slug c FROM {$L}) x JOIN {$t} d ON d.country = x.country JOIN {$wpdb->posts} p ON p.ID = d.post_id WHERE d.post_status = 'publish' AND p.post_status = 'publish'{$open} GROUP BY x.c",
	);
	foreach ( $q as $sql ) {
		foreach ( (array) $wpdb->get_results( $sql, ARRAY_A ) as $row ) { // phpcs:ignore
			$k       = implode( '/', array_filter( array( $row['c'], $row['r'], $row['t'] ), 'strlen' ) );
			$m[ $k ] = array( (int) $row['n'], (string) $row['lm'] );
		}
	}
	set_transient( 'dirs_ix_loc_counts', $m, 10 * MINUTE_IN_SECONDS );
	return $m;
}
/** Own open venues of a slug path ('england/merseyside/st-helens'). */
function dirs_ix_loc_count( $path ) {
	return (int) ( dirs_ix_loc_counts()[ trim( $path, '/' ) ][0] ?? 0 );
}
/**
 * 0.3.26: a town whose own venues are ALL of its county's venues (Cardiff in Cardiff: same list twice) -> the county's
 * /places/ URL, else ''. Its town pages canonicalise there and it stays out of the sitemap.
 */
function dirs_ix_town_is_county( $c, $r, $t ) {
	$nt = dirs_ix_loc_count( "$c/$r/$t" );
	return ( $nt > 0 && $nt === dirs_ix_loc_count( "$c/$r" ) ) ? dirs_ix_places_url( "$c/$r" ) : '';
}
/** /golf/<path>/ URL. */
function dirs_ix_places_url( $path ) {
	return home_url( user_trailingslashit( dirs_places_path() . '/' . trim( $path, '/' ) ) );
}

/* ---------- sitemap: one index ---------- */
add_action( 'template_redirect', function () {
	$path = trim( (string) wp_parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH ), '/' ); // phpcs:ignore
	if ( in_array( $path, array( 'sitemap.xml', 'sitemap_index.xml', 'sitemap-index.xml' ), true ) ) {
		wp_safe_redirect( home_url( (string) dirs_cfg( 'seo.sitemap_path', '/wp-sitemap.xml' ) ), 301, 'DIRS' );
		exit;
	}
}, -1 );

/* Location Manager sitemaps: canonical, indexable location URLs only. */
add_filter( 'geodir_location_sitemaps_locations_pre_url_list', function ( $list, $type, $page ) {
	if ( ! in_array( $type, array( 'country', 'region', 'city' ), true ) ) {
		return array(); // neighbourhoods etc.: not used
	}
	$min_r = (int) dirs_cfg( 'places.thin_page_min', 3 );
	$min_t = (int) dirs_cfg( 'places.town_index_min', 2 );
	$out   = array();
	foreach ( dirs_ix_loc_counts() as $k => $v ) {
		if ( '_v' === $k ) {
			continue;
		}
		$depth = substr_count( $k, '/' );
		$lm    = '' !== $v[1] ? gmdate( 'c', strtotime( $v[1] . ' UTC' ) ) : '';
		if ( 'country' === $type && 0 === $depth && $v[0] >= $min_r ) { // 0.3.74: a one-course nation is thin (noindex) too
			$out[] = array( 'loc' => dirs_ix_places_url( $k ), 'lastmod' => $lm ); // country hub (own content, self-canonical)
		} elseif ( 'region' === $type && 1 === $depth && $v[0] >= $min_r ) {
			$out[] = array( 'loc' => dirs_ix_places_url( $k ), 'lastmod' => $lm );
		} elseif ( 'city' === $type && 2 === $depth && $v[0] >= $min_t && $v[0] !== (int) ( dirs_ix_loc_counts()[ dirname( $k ) ][0] ?? -1 ) ) {
			$out[] = array( 'loc' => dirs_ix_places_url( $k ), 'lastmod' => $lm );
		}
	}
	usort( $out, function ( $a, $b ) { return strcmp( $a['loc'], $b['loc'] ); } );
	$max = (int) wp_sitemaps_get_max_urls( 'location' );
	return array_slice( $out, max( 0, (int) $page - 1 ) * $max, $max );
}, 10, 3 );

/* robots.txt: one Sitemap line, last (runs after every other robots_txt filter). */
add_filter( 'robots_txt', function ( $out ) {
	$out = preg_replace( '/^\s*Sitemap:.*$\R?/mi', '', (string) $out );
	return rtrim( $out ) . "\n\nSitemap: " . home_url( (string) dirs_cfg( 'seo.sitemap_path', '/wp-sitemap.xml' ) ) . "\n";
}, PHP_INT_MAX );

/* ---------- search: noindex, follow ---------- */
remove_filter( 'wp_robots', 'wp_robots_noindex_search' );
add_filter( 'wp_robots', function ( $r ) {
	if ( is_search() || ( function_exists( 'geodir_is_page' ) && geodir_is_page( 'search' ) ) ) {
		$r['noindex'] = true;
		if ( empty( $r['nofollow'] ) ) { // pre-launch (blog_public = 0) stays noindex, nofollow
			$r['follow'] = true;
		}
	}
	return $r;
} );

/* ---------- same-named towns: the county goes into the title ---------- */
/** True when more than one Location Manager town has this name (Aberdeen, Newport, Bangor...). */
function dirs_ix_town_shared( $city ) {
	static $shared = null;
	if ( null === $shared ) {
		global $wpdb;
		$shared = defined( 'GEODIR_LOCATIONS_TABLE' ) ? array_flip( array_map( 'strtolower', (array) $wpdb->get_col( 'SELECT city FROM ' . GEODIR_LOCATIONS_TABLE . " WHERE city <> '' GROUP BY city HAVING COUNT(*) > 1" ) ) ) : array(); // phpcs:ignore
	}
	return isset( $shared[ strtolower( trim( (string) $city ) ) ] );
}
/** Town + county of the current /places/<c>/<r>/<t>/ list or /location/ town hub, or null. */
function dirs_ix_current_town() {
	if ( function_exists( 'dirs_location_ctx' ) && ( $loc = dirs_location_ctx() ) && 'city' === $loc['type'] ) {
		return array( $loc['city'], $loc['region'] );
	}
	$c = (string) get_query_var( 'country' );
	$r = (string) get_query_var( 'region' );
	$t = (string) get_query_var( 'city' );
	if ( '' === $t || '' === $r || ! defined( 'GEODIR_LOCATIONS_TABLE' ) || is_singular() ) {
		return null;
	}
	global $wpdb;
	$row = $wpdb->get_row( $wpdb->prepare( 'SELECT city, region FROM ' . GEODIR_LOCATIONS_TABLE . ' WHERE country_slug = %s AND region_slug = %s AND city_slug = %s LIMIT 1', $c, $r, $t ) ); // phpcs:ignore
	return $row ? array( (string) $row->city, (string) $row->region ) : null;
}
add_filter( 'pre_get_document_title', function ( $title ) {
	if ( '' === (string) $title || is_admin() ) {
		return $title;
	}
	$tc = dirs_ix_current_town();
	// A town named like its own county (Newport, Newport) keeps its plain name: the other same-named towns get theirs.
	if ( ! $tc || ! dirs_ix_town_shared( $tc[0] ) || 0 === strcasecmp( $tc[0], $tc[1] ) || false !== stripos( $title, $tc[0] . ', ' . $tc[1] ) ) {
		return $title;
	}
	$p = stripos( $title, $tc[0] );
	return false === $p ? $title : substr_replace( $title, $tc[0] . ', ' . $tc[1], $p, strlen( $tc[0] ) );
}, 2500 );

/* ---------- single-hop 301s for /places/ spellings that 404 ---------- */
add_action( 'template_redirect', function () {
	if ( is_admin() || ! is_404() || ! defined( 'GEODIR_LOCATIONS_TABLE' ) ) {
		return;
	}
	$base  = dirs_places_path();
	$path  = trim( (string) wp_parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH ), '/' ); // phpcs:ignore
	$parts = array_map( 'sanitize_title', explode( '/', $path ) );
	if ( $base !== ( $parts[0] ?? '' ) || count( $parts ) < 2 || array_intersect( $parts, array( 'page', 'feed', 'category', 'tags' ) ) ) {
		return;
	}
	$to = '';
	if ( 'tag' === $parts[1] ) { // never link /places/tag/x/ (GD sends it somewhere odd): one hop to /places/tags/x/
		if ( ! empty( $parts[2] ) && term_exists( $parts[2], 'gd_place_tags' ) ) {
			$to = home_url( user_trailingslashit( $base . '/tags/' . $parts[2] ) );
		}
	} elseif ( count( $parts ) <= 4 ) {
		$c = $parts[1];
		if ( in_array( $c, array( 'uk', 'united-kingdom', 'great-britain', 'gb' ), true ) && 2 === count( $parts ) ) {
			$to = home_url( user_trailingslashit( $base ) );
		} else {
			if ( ! dirs_ix_loc_exists( $c ) ) {
				$c = dirs_ix_country_aliases()[ $c ] ?? '';
			}
			if ( '' !== $c && dirs_ix_loc_exists( $c ) ) {
				$tgt = array( $c );
				if ( ! empty( $parts[2] ) ) {
					$r = dirs_ix_region_resolve( $c, $parts[2] );
					if ( '' === $r ) {
						return; // unknown county: a real 404
					}
					$tgt[] = $r;
					if ( ! empty( $parts[3] ) && dirs_ix_loc_exists( $c, $r, $parts[3] ) ) {
						$tgt[] = $parts[3];
					} // a removed or unknown town -> its county list
				}
				// 0.3.74: never redirect to an area with no published course (it is a 404 itself).
				$to = dirs_ix_loc_count( implode( '/', $tgt ) ) > 0 ? dirs_ix_places_url( implode( '/', $tgt ) ) : '';
			}
		}
	}
	if ( '' !== $to && untrailingslashit( $to ) !== untrailingslashit( home_url( $path ) ) ) {
		wp_safe_redirect( $to, 301, 'DIRS' );
		exit;
	}
}, 1 );

/**
 * 0.3.34 (indexing lesson #9): a town that is the whole of its same-name county (Cardiff in Cardiff, Aberdeen in
 * Aberdeen City...) 301s to the county's /places/ page, from /places/ and from /location/, keeping any query string.
 * dirs_location_canonical() already links the county, so nothing links the twin.
 */
add_action( 'template_redirect', function () {
	if ( is_admin() ) {
		return;
	}
	$path  = trim( (string) wp_parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH ), '/' ); // phpcs:ignore
	$parts = explode( '/', $path );
	$base  = trim( (string) dirs_places_path(), '/' );
	if ( ! in_array( $parts[0] ?? '', array( $base, 'location' ), true ) || count( $parts ) < 4 || in_array( $parts[1], array( 'category', 'tags', 'page' ), true ) || 'page' === $parts[3] ) {
		return;
	}
	$to = dirs_ix_town_is_county( sanitize_title( $parts[1] ), sanitize_title( $parts[2] ), sanitize_title( $parts[3] ) );
	if ( '' === $to ) {
		return;
	}
	$qs = (string) wp_parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_QUERY ); // phpcs:ignore
	wp_safe_redirect( $to . ( '' !== $qs ? '?' . $qs : '' ), 301, 'DIRS' );
	exit;
}, 0 );
