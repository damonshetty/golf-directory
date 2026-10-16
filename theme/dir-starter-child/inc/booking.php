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
	$v   = (array) dirs_cfg( 'booking.allowlist', array() );
	$opt = (string) dirs_cfg( 'booking.vetted_option', '' ); // 0.3.9: links from the import (was the local mu-plugin)
	if ( '' !== $opt ) {
		$o = get_option( $opt, array() );
		foreach ( is_array( $o ) ? $o : array() as $id => $url ) {
			if ( ! isset( $v[ (int) $id ] ) && is_string( $url ) && false === stripos( $url, 'golfnow' ) ) {
				$v[ (int) $id ] = $url;
			}
		}
	}
	return (array) apply_filters( 'dirs_booking_vetted', $v );
}

/** Checked booking URL for a listing row, or '' (unchecked, changed, invalid, or listing fully closed). */
function dirs_booking_url( $r ) {
	$id  = (int) ( $r['post_id'] ?? 0 );
	$url = dirs_v( $r, 'booking_url' );
	$v   = dirs_booking_vetted();
	if ( ! $id || '' === $url || ! isset( $v[ $id ] ) || $v[ $id ] !== $url || ! dirs_url_ok( $url ) || ! dirs_booking_host_ok( $url, dirs_v( $r, 'website' ) ) || ( '' !== dirs_v( $r, 'website' ) && dirs_host_bad( (string) wp_parse_url( dirs_v( $r, 'website' ), PHP_URL_HOST ) ) ) ) { // 0.3.25: no booking link for a hijacked club site
		return '';
	}
	$ci = dirs_closure_info( $r );
	if ( $ci && 'full' === $ci['scope'] ) {
		return '';
	}
	return $url;
}

/**
 * 0.2.0: the booking URL's host must be an approved booking host (config booking.hosts: 'example.com' = that host and its
 * subdomains) or on the listing's own website domain. Necessary, not sufficient: the exact URL must also be vetted above.
 * An empty hosts list means "no host rule" (other directories built from this template).
 */
function dirs_booking_host_ok( $url, $website = '' ) {
	$hosts = (array) dirs_cfg( 'booking.hosts', array() );
	if ( ! $hosts ) {
		return true;
	}
	$h = preg_replace( '/^www\./', '', strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ) );
	if ( '' === $h ) {
		return false;
	}
	$wd = '' !== $website && dirs_url_ok( $website ) ? dirs_domain( $website ) : '';
	if ( '' !== $wd && ( $h === $wd || substr( $h, -strlen( '.' . $wd ) ) === '.' . $wd ) ) {
		return true; // the club's own site, or a subdomain of it (members.example-club.co.uk)
	}
	foreach ( $hosts as $a ) {
		$a = preg_replace( '/^www\./', '', strtolower( trim( (string) $a ) ) );
		if ( '' !== $a && ( $h === $a || substr( $h, -strlen( '.' . $a ) ) === '.' . $a ) ) {
			return true;
		}
	}
	return false;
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

/**
 * 0.2.0: partner (affiliate) links, switched OFF in config ('affiliate.enabled' false) until Damon says yes. Never shown
 * before or instead of the club's own booking button, never used as a price. Lines: "Partner | URL | price seen | date".
 */
function dirs_partner_links_html( $r ) {
	$a = (array) dirs_cfg( 'affiliate', array() );
	if ( empty( $a['enabled'] ) || empty( $a['field'] ) || ! dirs_col( (string) $a['field'] ) ) {
		return '';
	}
	$ci = dirs_closure_info( $r );
	if ( $ci && 'full' === $ci['scope'] ) {
		return '';
	}
	$hosts = array_map( 'strtolower', (array) ( $a['hosts'] ?? array() ) );
	$li    = '';
	foreach ( preg_split( '/\r\n|\n|\r/', (string) ( $r[ $a['field'] ] ?? '' ) ) as $line ) {
		$p = array_map( 'trim', explode( '|', $line ) );
		if ( count( $p ) < 2 || '' === $p[0] || ! dirs_url_ok( $p[1] ) ) {
			continue;
		}
		$h  = preg_replace( '/^www\./', '', strtolower( (string) wp_parse_url( $p[1], PHP_URL_HOST ) ) );
		$ok = false;
		foreach ( $hosts as $x ) {
			$x = preg_replace( '/^www\./', '', $x );
			if ( '' !== $x && ( $h === $x || substr( $h, -strlen( '.' . $x ) ) === '.' . $x ) ) {
				$ok = true;
				break;
			}
		}
		if ( $ok ) {
			$li .= '<li><a href="' . esc_url( $p[1] ) . '" rel="sponsored nofollow noopener" target="_blank">' . esc_html( $p[0] ) . '<span class="ds-sr"> (opens in a new tab)</span></a> <span class="ds-chip">' . esc_html( (string) ( $a['ad_label'] ?? 'Ad' ) ) . '</span></li>';
		}
	}
	return '' !== $li ? '<div class="ds-partners"><h3 class="ds-sub3">' . esc_html( (string) ( $a['heading'] ?? 'Also bookable on' ) ) . '</h3><ul>' . $li . '</ul></div>' : '';
}
