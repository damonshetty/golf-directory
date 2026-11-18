<?php
/**
 * 0.3.74 launch waves (approved by Damon 18 Nov 2026: "Only the 92 rechecked courses go live").
 *
 * Only the courses in config launch.set_file are published; the rest are drafts marked _dirs_launch_hidden, set and
 * undone by scripts/launch/launch-set.php (apply | restore-all | status). Every list, count, map, search index, REST
 * response and sitemap already reads published courses only, so this file only closes the two URL gaps:
 *
 *  - A hidden course URL is a plain 404 (never the WordPress 301 to /?post_type=gd_place&p=ID that core makes for a
 *    draft it finds by slug). 404 rather than 410: the course is coming back in a later wave, and a 404 that later
 *    becomes a 200 needs nothing undone (410 tells search engines to drop it for good). The site is noindex until
 *    launch, so none of these URLs has ever been indexed.
 *  - An area list (/golf/{country}/[{county}/[{town}/]], also with a category) with no published course is a 404, not
 *    an empty "0 courses" page. Pruned town rows already 404 / 301 to their county; this covers the GeoDirectory
 *    default town (never pruned) and its county.
 */
defined( 'ABSPATH' ) || exit;

/** True when a post is a course hidden by the launch set. */
function dirs_launch_hidden( $post ) {
	$post = get_post( $post );
	return $post && dirs_cfg( 'site.post_type', 'gd_place' ) === $post->post_type && 'publish' !== $post->post_status && '' !== (string) get_post_meta( $post->ID, '_dirs_launch_hidden', true );
}

add_filter( 'redirect_canonical', function ( $to ) {
	if ( ! is_404() || ! is_string( $to ) ) {
		return $to;
	}
	$id = (int) get_query_var( 'p' );
	if ( ! $id ) {
		parse_str( (string) wp_parse_url( $to, PHP_URL_QUERY ), $q );
		$id = (int) ( $q['p'] ?? 0 );
	}
	if ( $id && 'publish' !== get_post_status( $id ) && dirs_cfg( 'site.post_type', 'gd_place' ) === get_post_type( $id ) ) {
		return false; // a draft / hidden course: stay a 404
	}
	return $to;
}, 5 );

/* GeoDirectory's 404 rescue 301s a slug it finds with get_page_by_path(), drafts included: not for a course that is not
   published (it would send /golf/<hidden-course>/ to /?post_type=gd_place&p=ID). Other rescues (old category / tag
   URLs) still run. */
add_filter( 'geodir_get_option_enable_404_rescue', function ( $on ) {
	if ( ! $on || ! is_404() ) {
		return $on;
	}
	global $wp;
	$seg  = explode( '/', trim( (string) ( $wp->request ?? '' ), '/' ) );
	$slug = sanitize_title( (string) end( $seg ) );
	$pt   = dirs_cfg( 'site.post_type', 'gd_place' );
	if ( '' === $slug || count( $seg ) < 2 ) {
		return $on;
	}
	$p = get_page_by_path( $slug, OBJECT, $pt );
	return ( $p && 'publish' !== $p->post_status ) ? 0 : $on;
} );

add_action( 'template_redirect', function () {
	if ( is_admin() || is_404() || is_singular() || is_search() || ( function_exists( 'geodir_is_page' ) && geodir_is_page( 'search' ) ) || ! function_exists( 'dirs_ix_loc_count' ) ) {
		return;
	}
	if ( ! is_post_type_archive( 'gd_place' ) && ! is_tax( array( 'gd_placecategory', 'gd_place_tags' ) ) ) {
		return;
	}
	$path = implode( '/', array_filter( array( (string) get_query_var( 'country' ), (string) get_query_var( 'region' ), (string) get_query_var( 'city' ) ), 'strlen' ) );
	if ( '' === $path || dirs_ix_loc_count( $path ) > 0 ) {
		return;
	}
	global $wp_query;
	$wp_query->set_404();
	status_header( 404 );
	nocache_headers();
}, 0 );
