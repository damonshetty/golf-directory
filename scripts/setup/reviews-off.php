<?php
/**
 * 0.3.0 (Damon, 8 Oct 2026): reviews, ratings and visitor comments are undecided, so they are switched off. Idempotent.
 *   sudo -u www-data wp --path=$WP_PATH eval-file scripts/setup/reviews-off.php
 * - GeoDirectory: disable_reviews = 1 on every GeoDirectory post type (no rating stars, no review form);
 * - WordPress: default_comment_status / default_ping_status = closed; comment and ping status closed on every post and page.
 * Existing comments are NOT deleted (the theme hides them while config reviews.enabled is false).
 * Run by install-local-site.sh and rebuild-golf-site.sh (after the DB restore). Undo: set disable_reviews to 0 for the
 * post type, open comments again, and set reviews.enabled => true in directory-config.php.
 */
global $wpdb;
$pts = function_exists( 'geodir_get_option' ) ? (array) geodir_get_option( 'post_types', array() ) : array();
$chg = 0;
foreach ( $pts as $pt => $x ) {
	if ( empty( $x['disable_reviews'] ) ) {
		$pts[ $pt ]['disable_reviews'] = 1;
		++$chg;
	}
}
if ( $chg ) {
	geodir_update_option( 'post_types', $pts );
}
foreach ( array( 'default_comment_status', 'default_ping_status' ) as $o ) {
	if ( 'closed' !== get_option( $o ) ) {
		update_option( $o, 'closed' );
		++$chg;
	}
}
$n = (int) $wpdb->query( "UPDATE {$wpdb->posts} SET comment_status = 'closed', ping_status = 'closed' WHERE comment_status <> 'closed' OR ping_status <> 'closed'" );
if ( $n ) {
	clean_post_cache( 0 );
	wp_cache_flush();
}
$left = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->comments}" );
echo 'Reviews off: GeoDirectory post types ' . implode( ', ', array_keys( $pts ) ) . " disable_reviews = 1; comments closed on $n more posts; $chg setting(s) changed; $left existing comment(s) kept but hidden.\n";
