<?php
/**
 * 0.3.25 £0 guard (Carp lesson): GeoDirectory DECIMAL/FLOAT price fields save as 0.00 when left empty in wp-admin.
 * Display already ignores values <= 0 (dirs_money(), dirs_price_min_sql()); this makes the stored value NULL on every save
 * so schema, filters, sorts and exports never see a fake £0. overall_rating is GeoDirectory's own and is left alone.
 */
defined( 'ABSPATH' ) || exit;

/** Price-like numeric columns of the listing detail table (decimal/float, name has fee or price). */
function dirs_price_guard_cols() {
	static $cols = null;
	if ( null !== $cols ) {
		return $cols;
	}
	global $wpdb;
	$cols = array();
	foreach ( (array) $wpdb->get_results( 'SHOW COLUMNS FROM ' . dirs_table() ) as $c ) { // phpcs:ignore
		if ( preg_match( '/^(decimal|float|double)/i', $c->Type ) && preg_match( '/(fee|price)/i', $c->Field ) ) {
			$cols[] = $c->Field;
		}
	}
	return $cols;
}
/** Before save: '' or <= 0 becomes NULL. */
function dirs_price_guard_postarr( $postarr ) {
	foreach ( dirs_price_guard_cols() as $c ) {
		if ( array_key_exists( $c, $postarr ) ) {
			$v = trim( str_replace( array( ',', '£', ' ' ), '', (string) $postarr[ $c ] ) );
			if ( '' === $v || ! is_numeric( $v ) || (float) $v <= 0 ) {
				$postarr[ $c ] = null;
			}
		}
	}
	return $postarr;
}
add_filter( 'geodir_save_post_data', 'dirs_price_guard_postarr', 99 );
/** After save (belt and braces, whatever path wrote the row): any stored value <= 0 becomes NULL. */
function dirs_price_guard_after( $post_id ) {
	global $wpdb;
	$set = array();
	foreach ( dirs_price_guard_cols() as $c ) {
		$set[] = "`$c` = IF(`$c` <= 0, NULL, `$c`)";
	}
	if ( $set && $post_id ) {
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . dirs_table() . ' SET ' . implode( ', ', $set ) . ' WHERE post_id = %d', $post_id ) ); // phpcs:ignore
	}
}
add_action( 'geodir_post_saved', function ( $data, $gd_post, $post ) {
	dirs_price_guard_after( (int) ( is_object( $post ) ? $post->ID : ( $gd_post['ID'] ?? 0 ) ) );
}, 99, 3 );
add_action( 'save_post_gd_place', function ( $id ) {
	add_action( 'shutdown', function () use ( $id ) {
		dirs_price_guard_after( (int) $id );
	} );
} );
