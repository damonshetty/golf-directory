<?php
/**
 * 0.3.44 "Played it" checklist with badges. The venue page button stores a small record in this browser only
 * (localStorage "dirs-played": id, name, url, county, nation, kind, date). No cookie, no account, nothing sent.
 * /played/ explains the badges (server-rendered, indexable) and played.js fills in the visitor's own list.
 */
defined( 'ABSPATH' ) || exit;

function dirs_played_url() { return home_url( '/played/' ); }
/** Badge rules, shared by the page text and played.js: id => [ name, how to earn, test, target ]. */
function dirs_played_badges() {
	return array(
		'first'   => array( 'First tee', 'Tick your first venue', 'n', 1 ),
		'five'    => array( 'Five-round regular', 'Play 5 venues', 'n', 5 ),
		'ten'     => array( 'Double figures', 'Play 10 venues', 'n', 10 ),
		'25'      => array( 'Course collector', 'Play 25 venues', 'n', 25 ),
		'50'      => array( 'Half-century', 'Play 50 venues', 'n', 50 ),
		'100'     => array( 'Centurion', 'Play 100 venues', 'n', 100 ),
		'links'   => array( 'Links lover', 'Play 5 links courses', 'links', 5 ),
		'short'   => array( 'Short-game specialist', 'Play 3 par 3 or pitch and putt courses', 'short', 3 ),
		'county'  => array( 'County hopper', 'Play in 10 different counties', 'county', 10 ),
		'nations' => array( 'Home nations', 'Play in England, Scotland, Wales and Northern Ireland', 'nation', 4 ),
	);
}
function dirs_played_button( $r ) {
	$id = (int) $r['post_id'];
	$k  = function_exists( 'dirs_type_key' ) && 'links' === dirs_type_key( $r ) ? 'links' : ( in_array( 'pitch', (array) dirs_row_kinds( $r ), true ) ? 'short' : '' );
	return '<button type="button" class="ds-tbtn ds-played" data-ds-played="' . $id . '" data-name="' . esc_attr( html_entity_decode( $r['title'] ?? $r['post_title'] ?? '', ENT_QUOTES ) ) . '" data-u="' . esc_attr( wp_make_link_relative( get_permalink( $id ) ) ) . '" data-c="' . esc_attr( (string) ( $r['county'] ?? $r['region'] ?? '' ) ) . '" data-na="' . esc_attr( (string) ( $r['country'] ?? '' ) ) . '" data-k="' . esc_attr( $k ) . '" aria-pressed="false"><svg class="ds-ti" viewBox="0 0 48 48" aria-hidden="true" width="20" height="20"><path d="M14 40V8m0 2 20 6-20 6" fill="none" stroke="currentColor" stroke-width="3" stroke-linejoin="round"/></svg><span class="ds-tl">Played it</span></button>';
}
add_action( 'parse_request', function ( $wp ) {
	if ( preg_match( '#^played/?$#', (string) $wp->request ) ) {
		$wp->query_vars = array( 'dirs_played' => '1' );
	}
}, 5 );
add_filter( 'query_vars', function ( $v ) { $v[] = 'dirs_played'; return $v; } );
add_filter( 'dirs_lean_js', function ( $l ) { return $l || '' !== (string) get_query_var( 'dirs_played' ); } );

function dirs_played_render() {
	$h  = '<div class="ds gq tp"><div class="ds-wrap">' . dirs_quiz_crumbs( array( array( 'My played courses', '' ) ) );
	$h .= '<h1>Courses I’ve played</h1><p class="gq-lead">Tick <b>Played it</b> on any venue page to build your list and earn badges. Your list stays in this browser on this device: no account, no cookies, nothing sent to us.</p>';
	$h .= '<section aria-labelledby="pl-s"><h2 id="pl-s">Your progress</h2><p class="pl-sum" data-pl-sum role="status">Loading your list…</p><noscript><p class="ds-note-box">Your list needs JavaScript, because it is kept in your browser.</p></noscript></section>';
	$h .= '<section aria-labelledby="pl-b"><h2 id="pl-b">Badges</h2><ul class="pl-badges" data-pl-badges>';
	foreach ( dirs_played_badges() as $k => $b ) {
		$h .= '<li class="pl-b" data-b="' . esc_attr( $k ) . '" data-t="' . esc_attr( $b[2] ) . '" data-n="' . (int) $b[3] . '"><span class="pl-i" aria-hidden="true">&#9971;</span><b>' . esc_html( $b[0] ) . '</b><small>' . esc_html( $b[1] ) . '</small><span class="pl-st">Not yet</span></li>';
	}
	$h .= '</ul></section><section aria-labelledby="pl-l"><h2 id="pl-l">Your list</h2><ol class="pl-list" data-pl-list></ol>';
	$h .= '<p class="tp-act"><button type="button" class="gq-btn gq-btn2" data-pl-export>Copy my list</button> <button type="button" class="gq-btn gq-btn2" data-pl-clear>Clear my list</button></p></section>';
	$h .= '<p class="gq-more"><a href="' . esc_url( dirs_places_url() ) . '">Find courses to play ›</a>' . ( function_exists( 'dirs_trip_url' ) ? ' · <a href="' . esc_url( dirs_trip_url() ) . '">Plan a golf trip ›</a>' : '' ) . '</p>';
	return $h . '</div></div>';
}
add_action( 'template_redirect', function () {
	if ( '' === (string) get_query_var( 'dirs_played' ) ) {
		return;
	}
	$url = dirs_played_url();
	$ld  = array( '@context' => 'https://schema.org', '@graph' => array(
		array( '@type' => 'WebApplication', 'name' => 'Played it: golf course checklist', 'url' => $url, 'applicationCategory' => 'SportsApplication', 'operatingSystem' => 'Any', 'isAccessibleForFree' => true, 'offers' => array( '@type' => 'Offer', 'price' => 0, 'priceCurrency' => 'GBP' ) ),
		array( '@type' => 'BreadcrumbList', 'itemListElement' => array( array( '@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => home_url( '/' ) ), array( '@type' => 'ListItem', 'position' => 2, 'name' => 'My played courses' ) ) ),
	) );
	dirs_quiz_page( dirs_quiz_title( 'Golf courses I’ve played: checklist and badges' ), 'Tick off the UK golf courses you have played and earn badges: links courses, counties, all four home nations. Saved on your device only, no sign-up.', $url, dirs_played_render(), array( 'dirs-played' => array( 'assets/js/played.js', array( 'v' => 1 ) ) ), ! empty( $_GET ), $ld ); // phpcs:ignore
} );
