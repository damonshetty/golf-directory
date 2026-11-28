<?php
/**
 * 1.5.31 (LEGAL-PAGES): keep the site free of non-essential cookies / browser storage, so no cookie banner is needed
 * (0.4.0: Google Analytics 4 was added behind an opt-in consent banner, inc/consent.php; everything else here still holds.
 * The only browser storage that consent adds before Accept is the choice itself, localStorage "dirs-consent".)
 * (ICO "Guidance on the use of storage and access technologies", final 29 Apr 2026).
 *
 * - GeoDirectory's "recently viewed" script writes the list of venues you looked at to localStorage (gd_recently_viewed)
 *   on every venue page. The site never shows a "recently viewed" widget, so this storage served no purpose: removed.
 * - GeoDirectory sets a _gd_logged_out_post_author cookie on the Add a venue page for signed-out visitors (for guest
 *   submissions). Guests cannot submit here (inc/account.php asks them to sign in), so the cookie is not set.
 * - Visitor statistics (Independent Analytics, no cookies) can be switched off per browser with the button on the
 *   Privacy page ([data-ds-stats-optout], assets/js/dirs.js). The choice is kept in localStorage "dirs-stats-optout",
 *   which mu-plugins/dirs-iawp-privacy.php checks before sending anything (the PECR "simple means of objecting").
 */
defined( 'ABSPATH' ) || exit;

/* Drop GeoDirectory's recently-viewed inline script (attached to the 'geodir' handle). */
add_action( 'wp_print_scripts', function () {
	$s = wp_scripts();
	if ( empty( $s->registered['geodir'] ) || empty( $s->registered['geodir']->extra['after'] ) ) {
		return;
	}
	$s->registered['geodir']->extra['after'] = array_values( array_filter( (array) $s->registered['geodir']->extra['after'], function ( $js ) {
		return false === strpos( (string) $js, 'gd_recently_viewed' );
	} ) );
}, 1 );

/* No guest-author cookie: guests cannot submit venues on this site. */
add_action( 'init', function () {
	if ( class_exists( 'GeoDir_Post_Data' ) ) {
		remove_action( 'pre_get_posts', array( 'GeoDir_Post_Data', 'setup_guest_cookie' ), 1 );
	}
}, 99 );
