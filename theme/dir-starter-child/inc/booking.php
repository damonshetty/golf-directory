<?php
/**
 * "Book online" button and the own-site "Prices and booking" link.
 *
 * Only booking links that were checked by hand are shown. directory-config.php 'booking.allowlist' holds
 * post ID => the exact booking URL that was checked. If the stored URL changes (or a new listing gets one) the button
 * stays hidden until the new link is checked and added. Check each link on the listing's OWN website (the link must be
 * the club's own site or a booking provider the club links to from its own site). Keep notes of each check.
 *
 * The allowlist ships EMPTY on purpose: no button shows until the owner has approved each link.
 */
defined( 'ABSPATH' ) || exit;

/** post ID => exact checked URL. Filterable so a site can keep the list outside the theme ('dirs_booking_vetted'). */
function dirs_booking_vetted() {
	return (array) apply_filters( 'dirs_booking_vetted', (array) dirs_cfg( 'booking.allowlist', array() ) );
}

/** Checked booking URL for a listing row, or '' (unchecked, changed, invalid, or listing fully closed). */
function dirs_booking_url( $r ) {
	$id  = (int) ( $r['post_id'] ?? 0 );
	$url = dirs_v( $r, 'booking_url' );
	$v   = dirs_booking_vetted();
	if ( ! $id || '' === $url || ! isset( $v[ $id ] ) || $v[ $id ] !== $url || ! dirs_url_ok( $url ) ) {
		return '';
	}
	$ci = dirs_closure_info( $r );
	if ( $ci && 'full' === $ci['scope'] ) {
		return '';
	}
	return $url;
}

/** Small line under the button: who takes the booking (config booking.providers). */
function dirs_booking_note( $r, $url ) {
	$bd = preg_replace( '/^www\./', '', strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ) );
	foreach ( (array) dirs_cfg( 'booking.providers', array() ) as $frag => $note ) {
		if ( '' !== $frag && false !== strpos( $bd, strtolower( $frag ) ) ) {
			return (string) $note;
		}
	}
	return 'Books on the ' . dirs_n( 'one' ) . '’s own site';
}

/** The button (venue page). */
function dirs_booking_button( $r, $cls = '' ) {
	$url = dirs_booking_url( $r );
	if ( ! $url ) {
		return '';
	}
	$note = dirs_booking_note( $r, $url );
	$lab  = (string) dirs_cfg( 'booking.label', 'Book online' );
	return '<span class="ds-bookw ' . esc_attr( $cls ) . '"><a class="ds-btn ds-btn-book" href="' . esc_url( $url ) . '" rel="nofollow noopener" target="_blank">' . dirs_icon( 'ticket' ) . esc_html( $lab ) . '<span class="ds-sr"> (' . esc_html( $note ) . ', opens in a new tab)</span></a><span class="ds-booknote" aria-hidden="true">' . esc_html( $note ) . '</span></span>';
}

/**
 * Own-site prices / booking page: the prices_url field when it is on the same site as the website field and is not
 * just the home page (a deep link the visitor would not find quickly). '' otherwise. Never an outside provider.
 */
function dirs_prices_url( $r ) {
	$u = dirs_v( $r, 'prices_url' );
	$w = dirs_v( $r, 'website' );
	if ( '' === $u || '' === $w || ! dirs_url_ok( $u ) || ! dirs_url_ok( $w ) ) {
		return '';
	}
	if ( dirs_domain( $u ) !== dirs_domain( $w ) ) {
		return '';
	}
	$path = trim( (string) wp_parse_url( $u, PHP_URL_PATH ), '/' );
	if ( '' === $path && '' === (string) wp_parse_url( $u, PHP_URL_QUERY ) ) {
		return '';
	}
	return untrailingslashit( $u ) === untrailingslashit( $w ) ? '' : $u;
}
