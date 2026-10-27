<?php
/**
 * 0.3.40 (Carp lesson 8, 1.6.33): don't publish account names or GeoDirectory's full data API to the public.
 * - wp/v2/users answers 401 unless the visitor can list users; ?author=N and /author/x/ are 404 when signed out
 *   (no redirect, so the login name isn't leaked); oEmbed carries no author; the users sitemap is off.
 * - geodir/v2 answers 401 to the public except what GeoDirectory's maps need (markers, categories, tags, locations).
 */
defined( 'ABSPATH' ) || exit;

add_filter( 'rest_pre_dispatch', function ( $res, $server, $req ) {
	$r = (string) $req->get_route();
	if ( current_user_can( 'list_users' ) ) {
		return $res;
	}
	if ( preg_match( '#^/wp/v2/users#', $r ) ) {
		return new WP_Error( 'rest_forbidden', 'Not available.', array( 'status' => 401 ) );
	}
	if ( preg_match( '#^/geodir/v2(/|$)#', $r ) && ! preg_match( '#^/geodir/v2/(markers|[a-z_]*categories|[a-z_]*tags|locations)(/|$)#', $r ) && ! current_user_can( 'edit_posts' ) ) {
		return new WP_Error( 'rest_forbidden', 'Not available.', array( 'status' => 401 ) );
	}
	return $res;
}, 10, 3 );

add_filter( 'rest_endpoints', function ( $e ) {
	if ( current_user_can( 'list_users' ) ) {
		return $e;
	}
	foreach ( array_keys( $e ) as $k ) {
		if ( 0 === strpos( $k, '/wp/v2/users' ) ) {
			unset( $e[ $k ] );
		}
	}
	return $e;
} );

add_action( 'template_redirect', function () {
	if ( is_user_logged_in() ) {
		return;
	}
	if ( isset( $_GET['author'] ) || is_author() ) {
		global $wp_query;
		$wp_query->set_404();
		status_header( 404 );
		nocache_headers();
	}
}, 0 );
add_filter( 'redirect_canonical', function ( $to ) {
	return ( isset( $_GET['author'] ) && ! is_user_logged_in() ) ? false : $to;
} );

add_filter( 'oembed_response_data', function ( $d ) {
	unset( $d['author_name'], $d['author_url'] );
	return $d;
} );
add_filter( 'wp_sitemaps_add_provider', function ( $p, $name ) {
	return 'users' === $name ? false : $p;
}, 10, 2 );
