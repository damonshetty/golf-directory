<?php
/**
 * 0.3.0 (Damon, 8 Oct 2026): reviews, ratings and visitor comments are UNDECIDED, so none of it is on the site.
 * Config 'reviews' => array( 'enabled' => false ) (directory-config.php). While off:
 * - comments and pings are closed everywhere (no review form, no comment form, wp-comments-post.php and the REST API
 *   refuse new ones) and existing comments are not printed or counted on the front end;
 * - venue pages have no Reviews section, no stars and no GeoDirectory review script (they become "lean" pages);
 * - the database side (GeoDirectory gd_place disable_reviews = 1, comment status closed on every post, default comment
 *   and ping status closed) is applied by scripts/setup/reviews-off.php, which install-local-site.sh and
 *   rebuild-golf-site.sh run. Nothing is deleted: turning reviews on later is a config change plus that setting.
 */
defined( 'ABSPATH' ) || exit;

function dirs_reviews_on() {
	return (bool) dirs_cfg( 'reviews.enabled', true );
}

add_action( 'init', function () {
	if ( dirs_reviews_on() ) {
		return;
	}
	add_filter( 'comments_open', '__return_false', 99 );
	add_filter( 'pings_open', '__return_false', 99 );
	add_filter( 'rest_allow_anonymous_comments', '__return_false', 99 );
	add_filter( 'rest_pre_insert_comment', function () {
		return new WP_Error( 'dirs_reviews_off', 'Comments are closed.', array( 'status' => 403 ) );
	}, 99 );
	if ( ! is_admin() ) {
		add_filter( 'comments_array', '__return_empty_array', 99 );
		add_filter( 'get_comments_number', '__return_zero', 99 );
		add_filter( 'feed_links_show_comments_feed', '__return_false' );
	}
}, 1 );

// No GeoDirectory review JS on venue pages (the theme's venue page is otherwise fully its own vanilla JS).
add_filter( 'dirs_lean_js', function ( $lean ) {
	return $lean || ( ! dirs_reviews_on() && is_singular( 'gd_place' ) );
} );
