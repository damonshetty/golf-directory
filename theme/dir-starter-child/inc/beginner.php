<?php
/**
 * 0.3.46 Beginner pathway (/start-golf/). Four steps from the lessons to a first round, each with the nearest
 * matching venues when a town or postcode is given: 1 learn the basics (/learn/ beginner lessons), 2 a driving range,
 * 3 a par 3 or pitch and putt, 4 a pay and play or visitors-welcome 9-hole course. Only checked venues; lessons=yes
 * is shown as "lessons listed". Server-rendered, no JS, no cookies. Bare page indexable; any ?from is noindex.
 */
defined( 'ABSPATH' ) || exit;

function dirs_begin_url( $args = array() ) { return add_query_arg( $args, home_url( '/start-golf/' ) ); }
add_action( 'parse_request', function ( $wp ) {
	if ( preg_match( '#^start-golf/?$#', (string) $wp->request ) ) {
		$wp->query_vars = array( 'dirs_begin' => '1' );
	}
}, 5 );
add_filter( 'query_vars', function ( $v ) { $v[] = 'dirs_begin'; return $v; } );
add_filter( 'dirs_lean_js', function ( $l ) { return $l || '' !== (string) get_query_var( 'dirs_begin' ); } );

/** Steps 2–4: key => [ heading, why, test(row) ]. */
function dirs_begin_steps() {
	return array(
		'range' => array( 'Hit balls at a driving range', 'No booking, no score, no one waiting behind you. Most ranges hire clubs and many have coaches.', function ( $r ) { return in_array( 'range', dirs_row_kinds( $r ), true ); } ),
		'pitch' => array( 'Play a par 3 or pitch and putt', 'Short holes, often with club hire. A relaxed first taste of playing a hole from tee to green.', function ( $r ) { return in_array( 'pitch', dirs_row_kinds( $r ), true ) || 'yes' === ( $r['par3_course'] ?? '' ); } ),
		'nine'  => array( 'Try a 9-hole pay and play course', 'A full-size course that welcomes visitors, in half the time of 18 holes.', function ( $r ) { return in_array( 'golf', dirs_row_kinds( $r ), true ) && in_array( (string) $r['holes'], array( '6', '9', '12' ), true ) && in_array( (string) $r['access_type'], array( 'pay_and_play', 'visitors_welcome' ), true ); } ),
	);
}
function dirs_begin_near( $near, $mi = 25, $n = 4 ) {
	global $wpdb;
	static $rows = null;
	if ( null === $rows ) {
		$rows = (array) $wpdb->get_results( 'SELECT d.* FROM ' . dirs_join() . " WHERE d.last_checked IS NOT NULL AND d.last_checked <> '' AND d.latitude <> '' AND ( d.course_status IS NULL OR d.course_status NOT IN ('closed','permanently_closed') )", ARRAY_A ); // phpcs:ignore
	}
	$out = array_fill_keys( array_keys( dirs_begin_steps() ), array() );
	foreach ( $rows as $r ) {
		$r['mi'] = dirs_near_mi( $near[0], $near[1], (float) $r['latitude'], (float) $r['longitude'] );
		if ( $r['mi'] > $mi ) {
			continue;
		}
		foreach ( dirs_begin_steps() as $k => $s ) {
			if ( $s[2]( $r ) ) {
				$out[ $k ][] = $r;
			}
		}
	}
	foreach ( $out as $k => $l ) {
		usort( $l, function ( $a, $b ) { return $a['mi'] <=> $b['mi']; } );
		$out[ $k ] = array_slice( $l, 0, $n );
	}
	return $out;
}
function dirs_begin_card( $r ) {
	$bits = array_filter( array( $r['city'], dirs_miles_away( $r['mi'] ), 'yes' === $r['lessons'] ? 'lessons listed' : '', 'pay_and_play' === $r['access_type'] ? 'pay and play' : '' ) );
	return '<li><a href="' . esc_url( get_permalink( (int) $r['post_id'] ) ) . '">' . esc_html( html_entity_decode( $r['post_title'], ENT_QUOTES ) ) . '</a> <small class="gq-meta">' . esc_html( implode( ' · ', $bits ) ) . '</small></li>';
}
function dirs_begin_render() {
	$g    = wp_unslash( $_GET ); // phpcs:ignore
	$from = trim( substr( sanitize_text_field( $g['from'] ?? '' ), 0, 60 ) );
	$near = '' !== $from ? dirs_geocode( $from ) : null;
	$h    = '<div class="ds gq tp bg"><div class="ds-wrap">' . dirs_quiz_crumbs( array( array( 'Start golf', '' ) ) );
	$h   .= '<h1>Start playing golf: a beginner’s path</h1><p class="gq-lead">Four easy steps from never having held a club to your first round. Add your town or postcode to see beginner-friendly places near you.</p>';
	$h   .= '<form class="gq-form tp-form" method="get" action="' . esc_url( dirs_begin_url() ) . '"><label class="gq-choice" for="bg-f"><span>Your town or postcode</span><input id="bg-f" name="from" value="' . esc_attr( $from ) . '" placeholder="e.g. Leeds or LS1" autocomplete="postal-code"></label><button class="gq-btn" type="submit">Show places near me</button></form>';
	if ( '' !== $from && ! $near ) {
		$h .= '<p role="status">We couldn’t find that place. Try a nearby town or the first part of a postcode.</p>';
	}
	$near_l = $near ? dirs_begin_near( $near ) : null;
	$h .= '<ol class="bg-steps"><li class="tp-c"><h2>1. Learn the basics</h2><p>Short lessons on etiquette, scoring and what to bring, each with a quick quiz.</p><ul>';
	foreach ( array_slice( array_filter( dirs_learn_lessons(), function ( $x ) { return 'beginner' === $x[0]; } ), 0, 4, true ) as $s => $L ) {
		$h .= '<li><a href="' . esc_url( dirs_learn_url( $s ) ) . '">' . esc_html( $L[1] ) . '</a></li>';
	}
	$h .= '</ul><p><a href="' . esc_url( dirs_learn_url() ) . '">All lessons ›</a></p></li>';
	$i = 2;
	foreach ( dirs_begin_steps() as $k => $s ) {
		$h .= '<li class="tp-c"><h2>' . $i++ . '. ' . esc_html( $s[0] ) . '</h2><p>' . esc_html( $s[1] ) . '</p>';
		if ( $near_l ) {
			$h .= $near_l[ $k ] ? '<p class="gq-meta">Nearest to ' . esc_html( $near[2] ) . ' (within 25 miles):</p><ul class="bg-near">' . implode( '', array_map( 'dirs_begin_card', $near_l[ $k ] ) ) . '</ul>' : '<p class="gq-meta">None within 25 miles of ' . esc_html( $near[2] ) . ' in our checked listings yet.</p>';
		}
		$kd = 'nine' === $k ? null : dirs_kind( $k );
		$h .= '<p><a href="' . esc_url( $kd ? dirs_term_url( $kd['slug'], 'gd_placecategory' ) : home_url( '/places/' ) ) . '">' . esc_html( 'nine' === $k ? 'Browse all courses ›' : 'All ' . $kd['plural'] . ' ›' ) . '</a></p></li>';
	}
	$h .= '</ol><p class="gq-note">Always check opening times, club hire and prices with the venue before you go. Next: <a href="' . esc_url( home_url( '/played/' ) ) . '">tick off the courses you play</a>.</p>';
	return $h . '</div></div>';
}
add_action( 'template_redirect', function () {
	if ( '' === (string) get_query_var( 'dirs_begin' ) ) {
		return;
	}
	$url = dirs_begin_url();
	$steps = array( 'Learn the basics' );
	foreach ( dirs_begin_steps() as $s ) { $steps[] = $s[0]; }
	$ld = array( '@context' => 'https://schema.org', '@graph' => array(
		array( '@type' => 'HowTo', 'name' => 'How to start playing golf', 'url' => $url, 'inLanguage' => 'en-GB', 'step' => array_map( function ( $t, $i ) { return array( '@type' => 'HowToStep', 'position' => $i + 1, 'name' => $t ); }, $steps, array_keys( $steps ) ) ),
		array( '@type' => 'BreadcrumbList', 'itemListElement' => array( array( '@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => home_url( '/' ) ), array( '@type' => 'ListItem', 'position' => 2, 'name' => 'Start golf' ) ) ),
	) );
	dirs_quiz_page( dirs_quiz_title( 'How to start playing golf: beginner ranges and par 3s near you' ), 'New to golf? A four-step beginner path: short lessons, then driving ranges, par 3 and pitch and putt, and 9-hole pay and play courses near your town or postcode.', $url, dirs_begin_render(), array(), ! empty( $_GET ), $ld ); // phpcs:ignore
} );
