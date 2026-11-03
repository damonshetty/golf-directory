<?php
/**
 * 0.3.68 (MR round 8 final).
 * Re-open dates: a temporarily closed listing can store the club's stated re-open date as post meta
 *   _dirs_reopen = "YYYY-MM-DD https://club-site/page" (the page that states it; same host as the listing's website).
 *   Until that date: no price anywhere (cards, venue page, meta, schema); the notice reads
 *   "Temporarily closed, re-opens 24 April 2027 (per the club's site)". From that date the listing counts as open again
 *   (no code or data change needed), a daily job sets course_status back to open, and the fee joins the re-check queue.
 * Admin-only flags: _dirs_unclear = "holes" (etc.) keeps a listing out of every guide ranking until it is checked.
 *   Shown only on Tools > Fee re-check queue; nothing public.
 */
defined( 'ABSPATH' ) || exit;

/** array( 'Y-m-d', url ) or null. */
function dirs_reopen( $id ) {
	$v = trim( (string) get_post_meta( (int) $id, '_dirs_reopen', true ) );
	return preg_match( '#^(\d{4}-\d\d-\d\d) (https?://\S+)$#', $v, $m ) ? array( $m[1], $m[2] ) : null;
}
/** Re-open date has come: the stored temporary closure no longer applies. */
function dirs_reopen_passed( $id ) {
	$ro = dirs_reopen( $id );
	return $ro && $ro[0] <= wp_date( 'Y-m-d' );
}
/** Temporarily closed with a future re-open date (prices hidden). */
function dirs_reopen_pending( $r ) {
	$id = (int) ( $r['post_id'] ?? 0 );
	$ro = $id ? dirs_reopen( $id ) : null;
	return $ro && $ro[0] > wp_date( 'Y-m-d' ) && 'temporarily_closed' === dirs_v( $r, 'status' );
}
function dirs_reopen_sentence( $id ) {
	$ro = dirs_reopen( $id );
	return $ro ? 'Temporarily closed, re-opens ' . wp_date( 'j F Y', strtotime( $ro[0] . ' 12:00:00' ) ) . ' (per the club’s site).' : '';
}
/** Seconds the closed-IDs cache may live: never past the next re-open date. */
function dirs_reopen_ttl( $ttl ) {
	global $wpdb;
	$d = $wpdb->get_var( $wpdb->prepare( "SELECT MIN(LEFT(meta_value,10)) FROM {$wpdb->postmeta} WHERE meta_key = '_dirs_reopen' AND LEFT(meta_value,10) > %s", wp_date( 'Y-m-d' ) ) );
	if ( $d ) {
		$s = strtotime( $d . ' 00:00:00 ' . wp_timezone_string() ) - time();
		$ttl = max( 60, min( $ttl, $s ) );
	}
	return $ttl;
}
/** IDs flagged unclear (admin only), kept out of rankings. */
function dirs_unclear_ids() {
	global $wpdb;
	return array_map( 'intval', (array) $wpdb->get_col( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_dirs_unclear' AND meta_value <> ''" ) );
}
/** Daily: listings whose re-open date has come go back to open and into the re-check queue. */
function dirs_reopen_run() {
	global $wpdb;
	$t   = dirs_table();
	$sf  = (string) dirs_cfg( 'fields.status', 'course_status' );
	$ids = $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_dirs_reopen' AND LEFT(meta_value,10) <= %s", wp_date( 'Y-m-d' ) ) );
	$q   = (array) get_option( 'dirs_reopen_queue', array() );
	foreach ( $ids as $id ) {
		$id = (int) $id;
		if ( 'temporarily_closed' === (string) $wpdb->get_var( $wpdb->prepare( "SELECT `$sf` FROM $t WHERE post_id = %d", $id ) ) ) { // phpcs:ignore
			$wpdb->update( $t, array( $sf => 'open' ), array( 'post_id' => $id ) );
			$q[ $id ]['reopened'] = wp_date( 'Y-m-d' );
		}
		delete_post_meta( $id, '_dirs_reopen' );
	}
	if ( $ids ) {
		update_option( 'dirs_reopen_queue', $q, false );
		delete_transient( 'dirs_closed_ids' );
		delete_transient( 'dirs_guides_v1' );
	}
}
add_action( 'dirs_reopen_daily', 'dirs_reopen_run' );
add_action( 'init', function () {
	if ( ! wp_next_scheduled( 'dirs_reopen_daily' ) ) {
		wp_schedule_event( strtotime( 'tomorrow 00:05 ' . wp_timezone_string() ), 'daily', 'dirs_reopen_daily' );
	}
} );
/** Queue a fee re-check for the re-open date (admin list on Tools > Fee re-check queue). */
function dirs_reopen_queue_add( $id, $date, $url ) {
	$q        = (array) get_option( 'dirs_reopen_queue', array() );
	$q[ $id ] = array( 'due' => $date, 'src' => $url, 'added' => wp_date( 'Y-m-d' ) );
	update_option( 'dirs_reopen_queue', $q, false );
}
