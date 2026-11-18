<?php
/**
 * 0.3.41 canonical / duplicate audit (research/canonical-audit-1027.md; Carp seo-1642 lessons).
 *  - Category + county/nation list with exactly the same venues as the plain county/nation list (77 golf-courses
 *    pairs): canonical = that location list. Distinct, non-thin category + county lists are self-canonical and go
 *    into the sitemap (dirs_canon_catloc_sitemap()).
 *  - 0.3.73: one URL per area under /golf/. Country hubs are /golf/{country}/; counties and towns are
 *    /golf/{country}/{county}/[{town}/]. /location/... and /places/... 301 in one hop to that equivalent.
 *  - Home /page/N/ 301s to / (static front page: core printed a canonical to a 404 "/N/").
 *  - 0.3.72: a slashless /page/N 301s in one hop to the slashed URL (query string kept). Front-page
 *    /page/N goes straight to /. A country hub /golf/{country}/page/N 301s to the hub.
 *  - /golf/tags/<x>/ with no such tag: 301 to the category of that slug (GD bounced it to a 404), else 404.
 *  - /add-listing/golf/: self-canonical (core said /add-listing/, which 302s back) and noindex, follow.
 *    /add-listing/places/ 301s to /add-listing/golf/.
 *  - /blog/ with no posts, feeds and ?replytocom: noindex, follow.
 */
defined( 'ABSPATH' ) || exit;

/** Slug path -> array( country name, region name ) from Location Manager. */
function dirs_canon_loc_names( $c, $r = '' ) {
	if ( ! defined( 'GEODIR_LOCATIONS_TABLE' ) ) {
		return null;
	}
	global $wpdb;
	$L = GEODIR_LOCATIONS_TABLE;
	return '' === $r
		? $wpdb->get_row( $wpdb->prepare( "SELECT country, '' AS region FROM {$L} WHERE country_slug = %s LIMIT 1", $c ), ARRAY_N ) // phpcs:ignore
		: $wpdb->get_row( $wpdb->prepare( "SELECT country, region FROM {$L} WHERE country_slug = %s AND region_slug = %s LIMIT 1", $c, $r ), ARRAY_N ); // phpcs:ignore
}
/** Open venues in a county (or nation) overall and in one category. Cached per request. */
function dirs_canon_counts( $term_id, $country, $region ) {
	static $m = array();
	$k = $term_id . '|' . $country . '|' . $region;
	if ( isset( $m[ $k ] ) ) {
		return $m[ $k ];
	}
	global $wpdb;
	$w   = $wpdb->prepare( ' WHERE d.country = %s', $country ) . ( '' !== $region ? $wpdb->prepare( ' AND d.region = %s', $region ) : '' );
	$all = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . dirs_join() . $w ); // phpcs:ignore
	$cat = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . dirs_join() . $w . $wpdb->prepare( ' AND d.post_category LIKE %s', '%,' . (int) $term_id . ',%' ) ); // phpcs:ignore
	return $m[ $k ] = array( $all, $cat );
}
/** Canonical for a /golf/ list, or '' to keep the normal one. Called from dirs_listing_canonical(). */
function dirs_canon_listing( $c ) {
	if ( $c['f'] || (int) $c['paged'] > 1 || '' !== (string) get_query_var( 'city' ) ) {
		return '';
	}
	$co = (string) get_query_var( 'country' );
	$re = (string) get_query_var( 'region' );
	if ( '' === $co ) {
		return '';
	}
	if ( ! $c['term'] ) {
		// Country archive with no region: the /golf/{country}/ hub is self-canonical.
		return '' === $re ? dirs_ix_places_url( $co ) : '';
	}
	$n = dirs_canon_loc_names( $co, $re );
	if ( ! $n || 'gd_placecategory' !== ( $c['term']->taxonomy ?? '' ) ) {
		return '';
	}
	list( $all, $cat ) = dirs_canon_counts( (int) $c['term']->term_id, $n[0], $n[1] );
	if ( $all > 0 && $all === $cat ) {
		return '' === $re ? dirs_ix_places_url( $co ) : dirs_ix_places_url( $co . '/' . $re );
	}
	return '';
}
/** Distinct, non-thin category + county lists for the sitemap. */
function dirs_canon_catloc_sitemap() {
	$c = get_transient( 'dirs_canon_catloc_v3' );
	if ( is_array( $c ) ) {
		return $c;
	}
	global $wpdb;
	$min  = max( (int) dirs_cfg( 'places.thin_page_min', 3 ), (int) dirs_cfg( 'places.tag_place_min', 3 ), (int) dirs_cfg( 'places.category_min', 5 ) ); // 0.3.58
	$out  = array();
	$L    = GEODIR_LOCATIONS_TABLE;
	$regs = $wpdb->get_results( "SELECT DISTINCT country, region, country_slug, region_slug FROM {$L}", ARRAY_A ); // phpcs:ignore
	$regs[] = null;
	foreach ( (array) $wpdb->get_results( "SELECT DISTINCT country, '' AS region, country_slug, '' AS region_slug FROM {$L}", ARRAY_A ) as $x ) { // phpcs:ignore -- nations too
		$regs[] = $x;
	}
	$regs  = array_filter( $regs );
	$terms = get_terms( array( 'taxonomy' => 'gd_placecategory', 'hide_empty' => true ) );
	foreach ( (array) $regs as $g ) {
		foreach ( (array) $terms as $t ) {
			list( $all, $cat ) = dirs_canon_counts( (int) $t->term_id, $g['country'], $g['region'] );
			if ( $cat >= $min && $cat < $all ) {
				$out[] = home_url( '/' . dirs_places_path() . '/category/' . $t->slug . '/' . $g['country_slug'] . '/' . ( '' !== $g['region_slug'] ? $g['region_slug'] . '/' : '' ) );
			}
		}
	}
	set_transient( 'dirs_canon_catloc_v3', $out, 6 * HOUR_IN_SECONDS );
	return $out;
}
add_action( 'save_post_gd_place', function () { delete_transient( 'dirs_canon_catloc_v3' ); } );

/**
 * 0.3.73: resolve a legacy /location/... or /places/... path to the one canonical /golf/... URL.
 *
 * One pattern, not a list of paths. Applies nation/county aliases, town-is-county, venue old-slugs
 * and /page/N in the same hop. Returns array( url, not_found ). not_found is a real 404 (unknown county).
 * null means this is not a legacy prefix.
 *
 * @return array{url:string,not_found:bool}|null
 */
function dirs_legacy_golf_target( $trim ) {
	$base = dirs_places_path();
	if ( ! preg_match( '#^(location|places)(?:/(.*))?$#', $trim, $m ) ) {
		return null;
	}
	$kind = $m[1];
	$rest = trim( (string) ( $m[2] ?? '' ), '/' );
	$page = 0;
	if ( preg_match( '#^(.*?)/page/(\d+)$#', $rest, $pm ) ) {
		$rest = $pm[1];
		$page = (int) $pm[2];
	} elseif ( preg_match( '#^page/(\d+)$#', $rest, $pm ) ) {
		$rest = '';
		$page = (int) $pm[1];
	}
	if ( 'location' === $kind && $page < 2 && isset( $_GET['pg'] ) && (int) $_GET['pg'] > 1 ) { // phpcs:ignore
		$page = (int) $_GET['pg']; // phpcs:ignore
	}

	if ( 'location' === $kind && '' === $rest ) {
		return array( 'url' => dirs_ix_places_url( 'england' ), 'not_found' => false );
	}
	if ( 'places' === $kind && '' === $rest ) {
		$url = home_url( user_trailingslashit( $base ) );
		if ( $page > 1 ) {
			$url .= 'page/' . $page . '/';
		}
		return array( 'url' => $url, 'not_found' => false );
	}

	$parts = explode( '/', $rest );
	$first = $parts[0] ?? '';

	if ( in_array( $first, array( 'category', 'tags', 'tag' ), true ) ) {
		if ( 'tag' === $first ) {
			$parts[0] = 'tags';
		}
		$url = home_url( user_trailingslashit( $base . '/' . implode( '/', $parts ) ) );
		if ( $page > 1 ) {
			$url .= 'page/' . $page . '/';
		}
		return array( 'url' => $url, 'not_found' => false );
	}

	if ( 1 === count( $parts ) && in_array( $first, array( 'uk', 'united-kingdom', 'great-britain', 'gb' ), true ) ) {
		return array( 'url' => ( 'location' === $kind ? home_url( '/' ) : home_url( user_trailingslashit( $base ) ) ), 'not_found' => false );
	}

	$c = sanitize_title( $first );
	if ( $c && ! dirs_ix_loc_exists( $c ) ) {
		$c = dirs_ix_country_aliases()[ $c ] ?? '';
	}
	if ( '' !== $c && dirs_ix_loc_exists( $c ) ) {
		$tgt = array( $c );
		if ( ! empty( $parts[1] ) && 'page' !== $parts[1] ) {
			$r = dirs_ix_region_resolve( $c, sanitize_title( $parts[1] ) );
			if ( '' === $r ) {
				return array( 'url' => '', 'not_found' => true );
			}
			$tgt[] = $r;
			if ( ! empty( $parts[2] ) && 'page' !== $parts[2] ) {
				$town = sanitize_title( $parts[2] );
				if ( dirs_ix_loc_exists( $c, $r, $town ) ) {
					$tw = function_exists( 'dirs_ix_town_is_county' ) ? dirs_ix_town_is_county( $c, $r, $town ) : '';
					if ( '' !== $tw ) {
						$url = $tw;
						if ( $page > 1 ) {
							$url .= 'page/' . $page . '/';
						}
						return array( 'url' => $url, 'not_found' => false );
					}
					$tgt[] = $town;
				}
			}
		}
		$url = dirs_ix_places_url( implode( '/', $tgt ) );
		if ( 1 === count( $tgt ) ) {
			return array( 'url' => $url, 'not_found' => false );
		}
		if ( $page > 1 ) {
			$url .= 'page/' . $page . '/';
		}
		return array( 'url' => $url, 'not_found' => false );
	}

	if ( 'places' === $kind ) {
		if ( 1 === count( $parts ) && function_exists( 'dirs_current_venue_url' ) ) {
			$cur = dirs_current_venue_url( $first );
			if ( $cur ) {
				return array( 'url' => $cur, 'not_found' => false );
			}
		}
		$url = home_url( user_trailingslashit( $base . '/' . $rest ) );
		if ( $page > 1 ) {
			$url .= 'page/' . $page . '/';
		}
		return array( 'url' => $url, 'not_found' => false );
	}

	return array( 'url' => dirs_ix_places_url( 'england' ), 'not_found' => false );
}

/* ---------- redirects ---------- */
add_action( 'template_redirect', function () {
	$uri   = (string) ( $_SERVER['REQUEST_URI'] ?? '' ); // phpcs:ignore
	$path  = (string) wp_parse_url( $uri, PHP_URL_PATH );
	$query = (string) wp_parse_url( $uri, PHP_URL_QUERY );
	$base  = dirs_places_path();
	$trim  = trim( $path, '/' );

	if ( preg_match( '#^page/\d+$#', $trim ) && 'page' === get_option( 'show_on_front' ) ) {
		wp_safe_redirect( home_url( '/' ), 301, 'DIRS' );
		exit;
	}

	if ( preg_match( '#^add-listing/places/?$#', $trim ) && 'places' !== $base ) {
		$qs = '' !== $query ? '?' . $query : '';
		wp_safe_redirect( home_url( user_trailingslashit( 'add-listing/' . $base ) ) . $qs, 301, 'DIRS' );
		exit;
	}

	$legacy = dirs_legacy_golf_target( $trim );
	if ( is_array( $legacy ) ) {
		if ( ! empty( $legacy['not_found'] ) ) {
			global $wp_query;
			$wp_query->set_404();
			status_header( 404 );
			nocache_headers();
			include get_query_template( '404' );
			exit;
		}
		$qs = $query;
		if ( 0 === strpos( $trim, 'location' ) ) {
			parse_str( $query, $qarr );
			unset( $qarr['pg'] );
			$qs = $qarr ? http_build_query( $qarr, '', '&', PHP_QUERY_RFC3986 ) : '';
		}
		$to   = $legacy['url'] . ( '' !== $qs ? ( false === strpos( $legacy['url'], '?' ) ? '?' : '&' ) . $qs : '' );
		$here = home_url( user_trailingslashit( $path ) ) . ( '' !== $query ? '?' . $query : '' );
		if ( untrailingslashit( $to ) !== untrailingslashit( $here ) ) {
			wp_safe_redirect( $to, 301, 'DIRS' );
			exit;
		}
	}

	if ( preg_match( '#^' . preg_quote( $base, '#' ) . '/([a-z0-9-]+)/page/(\d+)$#', $trim, $cm ) && function_exists( 'dirs_ix_loc_exists' ) && dirs_ix_loc_exists( $cm[1] ) ) {
		$qs = '' !== $query ? '?' . $query : '';
		wp_safe_redirect( dirs_ix_places_url( $cm[1] ) . $qs, 301, 'DIRS' );
		exit;
	}

	if ( preg_match( '#/page/([0-9]+)$#', $path ) ) {
		$qs = '' !== $query ? '?' . $query : '';
		wp_safe_redirect( home_url( user_trailingslashit( $path ) ) . $qs, 301, 'DIRS' );
		exit;
	}

	if ( preg_match( '#^' . preg_quote( $base, '#' ) . '/tags/([a-z0-9-]+)$#', $trim, $m ) && ! term_exists( $m[1], 'gd_place_tags' ) ) {
		$t = get_term_by( 'slug', $m[1], 'gd_placecategory' );
		if ( $t && ! is_wp_error( $l = get_term_link( $t ) ) ) {
			wp_safe_redirect( $l, 301 );
			exit;
		}
		global $wp_query;
		$wp_query->set_404();
		status_header( 404 );
	}
}, 0 );

/* 0.3.73: never guess a venue from a 404 or an old slug on a utility path (/badge/, /park/, /links/, /add-listing/foo/). Venue renames under /golf/{slug}/ are handled in inc/clubs.php. */
add_filter( 'do_redirect_guess_404_permalink', '__return_false' );
add_filter( 'pre_redirect_guess_404_permalink', '__return_false' );
add_action( 'init', function () {
	remove_action( 'template_redirect', 'wp_old_slug_redirect' );
} );

/* ---------- robots + canonical for utility pages ---------- */
function dirs_canon_noindex( $r ) {
	$r['noindex'] = true;
	unset( $r['index'] );
	if ( empty( $r['nofollow'] ) ) {
		$r['follow'] = true;
	}
	return $r;
}
add_filter( 'wp_robots', function ( $r ) {
	if ( is_page( 'add-listing' ) || ( is_home() && get_option( 'page_for_posts' ) && (int) get_queried_object_id() === (int) get_option( 'page_for_posts' ) && ! have_posts() ) ) {
		return dirs_canon_noindex( $r );
	}
	if ( isset( $_GET['replytocom'] ) ) { // phpcs:ignore
		unset( $r['nofollow'] );
		return dirs_canon_noindex( $r );
	}
	return $r;
}, 40 );
add_filter( 'get_canonical_url', function ( $url ) {
	if ( is_page( 'add-listing' ) ) {
		$p = trim( (string) wp_parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH ), '/' ); // phpcs:ignore
		return home_url( user_trailingslashit( $p ) );
	}
	return $url;
}, 99 );
add_action( 'template_redirect', function () {
	if ( is_feed() && ! headers_sent() ) {
		header( 'X-Robots-Tag: noindex, follow', true );
	}
} );
