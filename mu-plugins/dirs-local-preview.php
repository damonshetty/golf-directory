<?php
/**
 * Plugin Name: Directory local preview (booking links from the import)
 * Description: LOCAL TEST SITE ONLY. Never active on production (wp_get_environment_type() check).
 *
 * The import (scripts/data/import-listings.php) stores the checked booking links as option
 * 'dirs_preview_booking_vetted' (post ID => exact URL from the club's own site, host on the approved list). This feeds
 * the theme's 'dirs_booking_vetted' filter, so "Book a tee time" shows for those listings on the preview.
 * The booking hosts approved in plan decisions 18 and 32 are added to config booking.hosts here until they are copied
 * into directory-config.php. GolfNow is never added (decisions 16, 32).
 */
defined( 'ABSPATH' ) || exit;
if ( 'production' === wp_get_environment_type() ) {
	return;
}
add_filter( 'dirs_booking_vetted', function ( $v ) {
	$o = get_option( 'dirs_preview_booking_vetted', array() );
	if ( is_array( $o ) ) {
		foreach ( $o as $id => $url ) {
			if ( ! isset( $v[ (int) $id ] ) && is_string( $url ) && false === stripos( $url, 'golfnow' ) ) {
				$v[ (int) $id ] = $url;
			}
		}
	}
	return $v;
} );
add_filter( 'dirs_config', function ( $c ) {
	if ( isset( $c['booking']['hosts'] ) && is_array( $c['booking']['hosts'] ) ) {
		$c['booking']['hosts'] = array_values( array_unique( array_merge( $c['booking']['hosts'], array(
			'e-s-p.com', 'yourgolfbooking.com', 'clubnet.golfgraffix.com', 'golf.chesfielddownsgolf.co.uk', 'book.mysimpleerb.com',
			'teetimes4you.com', 'masterscoreboard.co.uk', // decision 18
			'windleshamgolf.clubhouseonline-e3.com', 'meongolf.theelitevenueselection.co.uk', 'golf.charthampark.com', // decision 32
		) ) ) );
	}
	return $c;
}, 5 );
