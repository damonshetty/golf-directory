<?php
/**
 * 0.3.41 canonical / duplicate audit (research/canonical-audit-1027.md; Carp seo-1642 lessons).
 *  - Category + county/nation list with exactly the same venues as the plain county/nation list (77 golf-courses
 *    pairs): canonical = that location list. Distinct, non-thin category + county lists are self-canonical and go
 *    into the sitemap (dirs_canon_catloc_sitemap()).
 *  - /places/<nation>/ is canonical to /location/<nation>/ (the hub in the sitemap; same venues).
 *  - Home /page/N/ 301s to / (static front page: core printed a canonical to a 404 "/N/").
 *  - /location/<c>/<r>[/<t>]/page/N/ (404) 301s to its /places/ twin page N (the twin is the canonical).
 *  - 0.3.72: a slashless /page/N 301s in one hop to the slashed URL (query string kept). Front-page
 *    /page/N goes straight to /; a slashless /location/.../page/N goes straight to /places/.../page/N/.
 *  - /places/tags/<x>/ with no such tag: 301 to the category of that slug (GD bounced it to a 404), else 404.
 *  - /add-listing/places/: self-canonical (core said /add-listing/, which 302s back) and noindex, follow.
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
/** Canonical for a /places/ list, or '' to keep the normal one. Called from dirs_listing_canonical(). */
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
		return '' === $re ? home_url( '/location/' . $co . '/' ) : '';
	}
	$n = dirs_canon_loc_names( $co, $re );
	if ( ! $n || 'gd_placecategory' !== ( $c['term']->taxonomy ?? '' ) ) {
		return '';
	}
	list( $all, $cat ) = dirs_canon_counts( (int) $c['term']->term_id, $n[0], $n[1] );
	if ( $all > 0 && $all === $cat ) {
		return '' === $re ? home_url( '/location/' . $co . '/' ) : dirs_ix_places_url( $co . '/' . $re );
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
				$out[] = home_url( '/' . dirs_cfg( 'places.places_path', 'places' ) . '/category/' . $t->slug . '/' . $g['country_slug'] . '/' . ( '' !== $g['region_slug'] ? $g['region_slug'] . '/' : '' ) );
			}
		}
	}
	set_transient( 'dirs_canon_catloc_v3', $out, 6 * HOUR_IN_SECONDS );
	return $out;
}
add_action( 'save_post_gd_place', function () { delete_transient( 'dirs_canon_catloc_v3' ); } );

/* ---------- redirects ---------- */
add_action( 'template_redirect', function () {
	$uri   = (string) ( $_SERVER['REQUEST_URI'] ?? '' ); // phpcs:ignore
	$path  = (string) wp_parse_url( $uri, PHP_URL_PATH );
	$query = (string) wp_parse_url( $uri, PHP_URL_QUERY );
	$qs    = '' !== $query ? '?' . $query : '';
	$base  = dirs_cfg( 'places.places_path', 'places' );

	// 0.3.72: slashless /page/N 301s in one hop to the slashed URL (or the front page / the /places/ twin).
	if ( preg_match( '#/page/([0-9]+)$#', $path, $m ) ) {
		$trim = trim( $path, '/' );
		if ( preg_match( '#^page/\d+$#', $trim ) && 'page' === get_option( 'show_on_front' ) ) {
			wp_safe_redirect( home_url( '/' ), 301, 'DIRS' );
			exit;
		}
		if ( preg_match( '#^location/([a-z0-9-]+/[a-z0-9-]+(?:/[a-z0-9-]+)?)/page/(\d+)$#', $trim, $lm ) ) {
			wp_safe_redirect( dirs_ix_places_url( $lm[1] ) . 'page/' . (int) $lm[2] . '/' . $qs, 301, 'DIRS' );
			exit;
		}
		wp_safe_redirect( home_url( user_trailingslashit( $path ) ) . $qs, 301, 'DIRS' );
		exit;
	}

	$path = trim( $path, '/' );
	if ( preg_match( '#^page/\d+$#', $path ) && 'page' === get_option( 'show_on_front' ) ) {
		wp_safe_redirect( home_url( '/' ), 301, 'DIRS' );
		exit;
	}
	if ( preg_match( '#^location/([a-z0-9-]+/[a-z0-9-]+(?:/[a-z0-9-]+)?)/page/(\d+)$#', $path, $m ) && is_404() ) {
		wp_safe_redirect( dirs_ix_places_url( $m[1] ) . 'page/' . (int) $m[2] . '/', 301 );
		exit;
	}
	if ( preg_match( '#^' . preg_quote( $base, '#' ) . '/tags/([a-z0-9-]+)$#', $path, $m ) && ! term_exists( $m[1], 'gd_place_tags' ) ) {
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
