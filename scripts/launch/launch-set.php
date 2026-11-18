<?php
/**
 * 0.3.74 launch waves: only the courses in the launch set (config launch.set_file, inc/data/launch-set.csv) are
 * published. Reversible: every course this script hides is a draft with post meta _dirs_launch_hidden = date, and every
 * Location Manager town row that empties is saved in option dirs_launch_saved_locations before it is pruned.
 *
 *   wp eval-file scripts/launch/launch-set.php status
 *   wp eval-file scripts/launch/launch-set.php apply [dry-run]   # make the site match the set (hide others, publish
 *                                                                   # any hidden course that is now in the set)
 *   wp eval-file scripts/launch/launch-set.php restore-all [dry-run]  # undo everything: publish every hidden course
 *
 * Status is changed with direct SQL on wp_posts and the GeoDirectory detail table (post_status only), so
 * post_modified, slugs, old-slug redirects and every field stay exactly as they were. Caches are flushed after.
 * Only courses that were 'publish' are ever hidden; drafts / trash made by hand are never touched or published.
 */
global $wpdb;
$cmd  = $args[0] ?? 'status';
$dry  = ( in_array( 'dry-run', $args, true ) || in_array( '--dry-run', $args, true ) );
$pt   = dirs_cfg( 'site.post_type', 'gd_place' );
$T    = dirs_table();
$L    = defined( 'GEODIR_LOCATIONS_TABLE' ) ? GEODIR_LOCATIONS_TABLE : $wpdb->prefix . 'geodir_post_locations';
$MK   = '_dirs_launch_hidden';
$OPT  = 'dirs_launch_saved_locations';

function dirs_ls_set() {
	$f = DIRS_DIR . '/' . ltrim( (string) dirs_cfg( 'launch.set_file', 'inc/data/launch-set.csv' ), '/' );
	if ( ! is_readable( $f ) ) {
		WP_CLI::error( "launch set not readable: $f" );
	}
	$fh  = fopen( $f, 'r' );
	$h   = fgetcsv( $fh );
	$col = array_search( 'post_id', (array) $h, true );
	$ids = array();
	while ( ( $r = fgetcsv( $fh ) ) !== false ) {
		$id = (int) ( $r[ false === $col ? 0 : $col ] ?? 0 );
		if ( $id > 0 ) {
			$ids[ $id ] = true;
		}
	}
	fclose( $fh );
	if ( count( $ids ) < 1 ) {
		WP_CLI::error( 'launch set is empty: refusing to hide every course' );
	}
	return $ids;
}
function dirs_ls_status( $ids, $st ) {
	global $wpdb;
	if ( ! $ids ) {
		return;
	}
	$in = implode( ',', array_map( 'intval', $ids ) );
	$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->posts} SET post_status = %s WHERE ID IN ($in)", $st ) ); // phpcs:ignore
	$wpdb->query( $wpdb->prepare( 'UPDATE ' . dirs_table() . " SET post_status = %s WHERE post_id IN ($in)", $st ) ); // phpcs:ignore
	foreach ( $ids as $id ) {
		clean_post_cache( (int) $id );
	}
}
function dirs_ls_flush() {
	global $wpdb;
	if ( function_exists( 'dirs_flush_cache' ) ) {
		dirs_flush_cache();
	}
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_%' OR option_name LIKE '\\_site\\_transient\\_%'" ); // phpcs:ignore
	foreach ( (array) glob( WP_CONTENT_DIR . '/cache/dirs/*.php' ) as $f ) {
		if ( 'index.php' !== basename( $f ) ) {
			@unlink( $f ); // phpcs:ignore
		}
	}
	foreach ( array( 'gd_placecategory', 'gd_place_tags' ) as $tax ) {
		$tt = get_terms( array( 'taxonomy' => $tax, 'hide_empty' => false, 'fields' => 'tt_ids' ) );
		if ( ! is_wp_error( $tt ) && $tt ) {
			wp_update_term_count_now( $tt, $tax );
		}
	}
	wp_cache_flush();
}
/** Save the town rows that are about to be pruned (no published venue), then prune. */
function dirs_ls_prune( $dry ) {
	global $wpdb;
	$L   = defined( 'GEODIR_LOCATIONS_TABLE' ) ? GEODIR_LOCATIONS_TABLE : $wpdb->prefix . 'geodir_post_locations';
	$T   = dirs_table();
	$rows = $wpdb->get_results( "SELECT l.* FROM {$L} l LEFT JOIN ( SELECT DISTINCT d.country, d.region, d.city FROM {$T} d JOIN {$wpdb->posts} p ON p.ID = d.post_id AND p.post_type = 'gd_place' AND p.post_status = 'publish' ) v ON v.country = l.country AND v.region = l.region AND v.city = l.city WHERE v.city IS NULL", ARRAY_A ); // phpcs:ignore
	$saved = get_option( 'dirs_launch_saved_locations', array() );
	$saved = is_array( $saved ) ? $saved : array();
	foreach ( $rows as $r ) {
		$saved[ (int) $r['location_id'] ] = $r;
	}
	WP_CLI::log( sprintf( 'town rows with no published course: %d (saved: %d total)', count( $rows ), count( $saved ) ) );
	if ( $dry ) {
		return;
	}
	update_option( 'dirs_launch_saved_locations', $saved, false );
	$n = dirs_prune_empty_locations(); // keeps the GeoDirectory default location row (is_default = 1)
	WP_CLI::log( "pruned town rows: $n" );
}
/** Put back saved town rows that have a published course again (same location_id and slugs). */
function dirs_ls_unprune( $dry ) {
	global $wpdb;
	$L     = defined( 'GEODIR_LOCATIONS_TABLE' ) ? GEODIR_LOCATIONS_TABLE : $wpdb->prefix . 'geodir_post_locations';
	$T     = dirs_table();
	$saved = get_option( 'dirs_launch_saved_locations', array() );
	$saved = is_array( $saved ) ? $saved : array();
	$live  = array();
	foreach ( (array) $wpdb->get_results( "SELECT DISTINCT d.country, d.region, d.city FROM {$T} d JOIN {$wpdb->posts} p ON p.ID = d.post_id AND p.post_type = 'gd_place' AND p.post_status = 'publish'", ARRAY_A ) as $v ) { // phpcs:ignore
		$live[ strtolower( $v['country'] . '|' . $v['region'] . '|' . $v['city'] ) ] = true;
	}
	$back = 0;
	foreach ( $saved as $id => $r ) {
		if ( ! isset( $live[ strtolower( $r['country'] . '|' . $r['region'] . '|' . $r['city'] ) ] ) ) {
			continue;
		}
		$exists = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$L} WHERE location_id = %d OR ( country_slug = %s AND region_slug = %s AND city_slug = %s )", $id, $r['country_slug'], $r['region_slug'], $r['city_slug'] ) ); // phpcs:ignore
		if ( ! $dry ) {
			if ( ! $exists ) {
				$wpdb->insert( $L, $r );
			}
			unset( $saved[ $id ] );
		}
		++$back;
	}
	if ( ! $dry ) {
		update_option( 'dirs_launch_saved_locations', $saved, false );
	}
	WP_CLI::log( "town rows restored: $back (still saved: " . count( $saved ) . ')' );
}

$pub    = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_status = 'publish'", $pt ) ) );
$hidden = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT p.ID FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = %s WHERE p.post_type = %s AND p.post_status = 'draft'", $MK, $pt ) ) );

if ( 'status' === $cmd ) {
	$set = dirs_ls_set();
	WP_CLI::log( sprintf( 'launch set: %d | published: %d | hidden by launch set: %d | set members not published: %s', count( $set ), count( $pub ), count( $hidden ), implode( ',', array_diff( array_keys( $set ), $pub ) ) ?: 'none' ) );
	WP_CLI::log( sprintf( 'saved town rows: %d | location rows: %d', count( (array) get_option( $OPT, array() ) ), (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$L}" ) ) ); // phpcs:ignore
	return;
}
if ( 'apply' === $cmd ) {
	$set    = dirs_ls_set();
	$hide   = array_values( array_diff( $pub, array_keys( $set ) ) );
	$show   = array_values( array_intersect( $hidden, array_keys( $set ) ) );
	$miss   = array_values( array_diff( array_keys( $set ), $pub, $show ) );
	WP_CLI::log( sprintf( 'to hide: %d | to publish again: %d | in the set but not a hidden/published course (left alone): %s', count( $hide ), count( $show ), implode( ',', $miss ) ?: 'none' ) );
	if ( $dry ) {
		dirs_ls_prune( true );
		return;
	}
	$day = gmdate( 'Y-m-d' );
	dirs_ls_status( $show, 'publish' );
	foreach ( $show as $id ) {
		delete_post_meta( $id, $MK );
	}
	dirs_ls_status( $hide, 'draft' );
	foreach ( $hide as $id ) {
		update_post_meta( $id, $MK, $day );
	}
	dirs_ls_unprune( false );
	dirs_ls_prune( false );
	dirs_ls_flush();
	$log = '/workspace/golf/trackers/launch-hidden-' . gmdate( 'Ymd-Hi' ) . '.csv';
	if ( $hide && is_dir( dirname( $log ) ) ) {
		file_put_contents( $log, "post_id\n" . implode( "\n", $hide ) . "\n" );
		WP_CLI::log( "hidden IDs listed in $log" );
	}
	WP_CLI::success( sprintf( 'hidden %d, published again %d', count( $hide ), count( $show ) ) );
	return;
}
if ( 'restore-all' === $cmd ) {
	WP_CLI::log( sprintf( 'to publish again: %d', count( $hidden ) ) );
	if ( $dry ) {
		return;
	}
	dirs_ls_status( $hidden, 'publish' );
	foreach ( $hidden as $id ) {
		delete_post_meta( $id, $MK );
	}
	dirs_ls_unprune( false );
	dirs_ls_flush();
	WP_CLI::success( sprintf( 'published again %d', count( $hidden ) ) );
	return;
}
WP_CLI::error( "unknown command '$cmd' (status | apply | restore-all, add dry-run)" );
