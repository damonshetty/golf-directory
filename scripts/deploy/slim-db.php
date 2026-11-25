<?php
/**
 * Deploy 2026-11 (launch92): turn a SCRATCH COPY of the test database into the slim first-deploy database.
 * Keeps only the published launch-set courses (inc/data/launch-set.csv). Every other gd_place is deleted for good,
 * with its postmeta, GeoDirectory detail / review / attachment rows, term relationships and child posts. Town rows
 * with no remaining course are pruned, launch-hidden markers and saved-town backups are removed, ID-keyed options are
 * trimmed to the kept courses, caches / transients / test stats are cleared and the admin user's session tokens,
 * password hash and activation key are removed (the installer sets a fresh password on the live site).
 *
 *   wp eval-file scripts/deploy/slim-db.php [dry-run]     # REFUSES to run unless DB_NAME ends in _slim
 *
 * Direct SQL is used (not wp_delete_post) so the 410 "gone" hook does not fire: courses that were never deployed
 * should be a plain 404 on the new domain, not a 410.
 */
global $wpdb;
if ( ! preg_match( '/_slim$/', DB_NAME ) ) {
	WP_CLI::error( 'refusing: DB_NAME must end in _slim (got ' . DB_NAME . '). Run this on a scratch copy only.' );
}
$dry = in_array( 'dry-run', (array) $args, true );
$pt  = 'gd_place';
$T   = $wpdb->prefix . 'geodir_gd_place_detail';
$P   = $wpdb->posts;
$PM  = $wpdb->postmeta;

$f = DIRS_DIR . '/inc/data/launch-set.csv';
$fh = fopen( $f, 'r' );
$h = fgetcsv( $fh );
$col = array_search( 'post_id', (array) $h, true );
$keep = array();
while ( ( $r = fgetcsv( $fh ) ) !== false ) {
	$id = (int) ( $r[ false === $col ? 0 : $col ] ?? 0 );
	if ( $id > 0 ) {
		$keep[ $id ] = true;
	}
}
fclose( $fh );
if ( count( $keep ) < 1 ) {
	WP_CLI::error( 'empty launch set' );
}
$kin = implode( ',', array_map( 'intval', array_keys( $keep ) ) );
$pub = array_map( 'intval', $wpdb->get_col( "SELECT ID FROM $P WHERE post_type='$pt' AND post_status='publish'" ) );
$miss = array_diff( array_keys( $keep ), $pub );
if ( $miss ) {
	WP_CLI::error( 'launch-set courses not published: ' . implode( ',', $miss ) );
}
$drop = array_map( 'intval', $wpdb->get_col( "SELECT ID FROM $P WHERE post_type='$pt' AND ID NOT IN ($kin)" ) );
WP_CLI::log( sprintf( 'keep %d | delete %d gd_place rows', count( $keep ), count( $drop ) ) );
if ( $dry ) {
	return;
}
if ( $drop ) {
	$wpdb->query( "CREATE TEMPORARY TABLE slim_drop (ID BIGINT UNSIGNED PRIMARY KEY)" );
	foreach ( array_chunk( $drop, 500 ) as $c ) {
		$wpdb->query( 'INSERT INTO slim_drop VALUES (' . implode( '),(', $c ) . ')' );
	}
	// child posts (attachments, revisions) of dropped courses
	$wpdb->query( "INSERT IGNORE INTO slim_drop SELECT ID FROM $P WHERE post_parent IN (SELECT ID FROM (SELECT ID FROM slim_drop) x)" );
	$n = array();
	$n['postmeta'] = $wpdb->query( "DELETE pm FROM $PM pm JOIN slim_drop d ON d.ID = pm.post_id" );
	$n['term_rel'] = $wpdb->query( "DELETE tr FROM {$wpdb->term_relationships} tr JOIN slim_drop d ON d.ID = tr.object_id" );
	$n['detail']   = $wpdb->query( "DELETE t FROM $T t JOIN slim_drop d ON d.ID = t.post_id" );
	foreach ( array( 'geodir_attachments' => 'post_id', 'geodir_post_review' => 'post_id', 'geodir_post_reports' => 'post_id' ) as $tb => $c ) {
		$n[ $tb ] = $wpdb->query( "DELETE x FROM {$wpdb->prefix}$tb x JOIN slim_drop d ON d.ID = x.$c" );
	}
	$cids = $wpdb->get_col( "SELECT comment_ID FROM {$wpdb->comments} c JOIN slim_drop d ON d.ID = c.comment_post_ID" );
	if ( $cids ) {
		$ci = implode( ',', array_map( 'intval', $cids ) );
		$wpdb->query( "DELETE FROM {$wpdb->commentmeta} WHERE comment_id IN ($ci)" );
		$wpdb->query( "DELETE FROM {$wpdb->comments} WHERE comment_ID IN ($ci)" );
	}
	$n['comments'] = count( $cids );
	$n['posts']    = $wpdb->query( "DELETE p FROM $P p JOIN slim_drop d ON d.ID = p.ID" );
	WP_CLI::log( 'deleted: ' . wp_json_encode( $n ) );
}
// revisions / auto-drafts of anything
$wpdb->query( "DELETE pm FROM $PM pm JOIN $P p ON p.ID = pm.post_id WHERE p.post_type = 'revision' OR p.post_status = 'auto-draft'" );
$wpdb->query( "DELETE FROM $P WHERE post_type = 'revision' OR post_status = 'auto-draft'" );
// orphans (any table)
$wpdb->query( "DELETE pm FROM $PM pm LEFT JOIN $P p ON p.ID = pm.post_id WHERE p.ID IS NULL" );
$wpdb->query( "DELETE tr FROM {$wpdb->term_relationships} tr LEFT JOIN $P p ON p.ID = tr.object_id WHERE p.ID IS NULL" );
$wpdb->query( "DELETE t FROM $T t LEFT JOIN $P p ON p.ID = t.post_id WHERE p.ID IS NULL" );
// launch markers and the saved-town backup (those towns are not in this deploy)
$wpdb->query( $wpdb->prepare( "DELETE FROM $PM WHERE meta_key = %s", '_dirs_launch_hidden' ) );
delete_option( 'dirs_launch_saved_locations' );
// town rows with no course left (keeps the GD default row)
$pr = function_exists( 'dirs_prune_empty_locations' ) ? dirs_prune_empty_locations() : 0;
WP_CLI::log( "pruned town rows: $pr" );
// options keyed by post ID / listing post_id: keep only kept courses
foreach ( array( 'dirs_preview_booking_vetted' ) as $o ) {
	$v = get_option( $o );
	if ( is_array( $v ) ) {
		update_option( $o, array_intersect_key( $v, $keep ), false );
	}
}
foreach ( array( 'dirs_fee_fixlist', 'dirs_fee_recheck_log' ) as $o ) {
	$v = get_option( $o );
	if ( is_array( $v ) ) {
		update_option( $o, array_values( array_filter( $v, function ( $x ) use ( $keep ) { return isset( $x['post_id'], $keep[ (int) $x['post_id'] ] ); } ) ), false );
	}
}
$rq = get_option( 'dirs_reopen_queue' );
if ( is_array( $rq ) ) {
	update_option( 'dirs_reopen_queue', array_intersect_key( $rq, $keep ), false );
}
// a brand-new domain has no deleted-venue history: no 410 list
update_option( 'dirs_gone', array(), false );
// term counts
foreach ( array( 'gd_placecategory', 'gd_place_tags' ) as $tax ) {
	$tt = get_terms( array( 'taxonomy' => $tax, 'hide_empty' => false, 'fields' => 'tt_ids' ) );
	if ( ! is_wp_error( $tt ) && $tt ) {
		wp_update_term_count_now( $tt, $tax );
	}
}
// local test visitor stats, transients, caches
$wpdb->query( "TRUNCATE TABLE {$wpdb->prefix}ukgm_stats" );
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_%' OR option_name LIKE '\\_site\\_transient\\_%'" );
// users: no sessions, no local password hash, no activation key, no quick-draft pointer
$wpdb->query( "DELETE FROM {$wpdb->usermeta} WHERE meta_key IN ('session_tokens','wp_dashboard_quick_press_last_post_id','community-events-location')" );
$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->users} SET user_pass = %s, user_activation_key = ''", '*unset-' . wp_generate_password( 32, false ) ) );
// launch switches
update_option( 'blog_public', '0' );
delete_option( 'dirs_sitemap_preview' );
if ( function_exists( 'dirs_flush_cache' ) ) {
	dirs_flush_cache();
}
wp_cache_flush();
WP_CLI::success( 'slim done' );
