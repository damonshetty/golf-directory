<?php
/**
 * 0.3.43 Twilight and deals finder (/golf-deals/). Official prices only: a deal is listed only when the price or the
 * sentence describing it comes from our check of the club's own website (green_fee_* fields or price_notes, with
 * prices_url or source_type = official_site). Nothing is estimated. Server-rendered, no JS, no cookies.
 */
defined( 'ABSPATH' ) || exit;

function dirs_deals_url( $args = array() ) { return add_query_arg( $args, home_url( '/golf-deals/' ) ); }
function dirs_deals_types() {
	return array(
		'twilight' => array( 'Twilight golf', 'green_fee_twilight', '/twilight[^.;]*/i', 'Late-day green fees, usually from mid-afternoon.' ),
		'nine'     => array( '9-hole rounds', 'green_fee_9', '/\b9[- ]holes?[^.;]*|nine holes[^.;]*/i', 'A shorter, cheaper round when time is tight.' ),
		'junior'   => array( 'Junior green fees', 'green_fee_junior', '/junior[^.;]*/i', 'Reduced rates for young golfers.' ),
		'society'  => array( 'Society and group rates', '', '/societ(y|ies)[^.;]*/i', 'Rates for golf societies and groups, as the club publishes them.' ),
	);
}
add_action( 'parse_request', function ( $wp ) {
	if ( preg_match( '#^golf-deals/?$#', (string) $wp->request ) ) {
		$wp->query_vars = array( 'dirs_deals' => '1' );
	}
}, 5 );
add_filter( 'query_vars', function ( $v ) { $v[] = 'dirs_deals'; return $v; } );
add_filter( 'dirs_lean_js', function ( $l ) { return $l || '' !== (string) get_query_var( 'dirs_deals' ); } );

/** All official deals of one type, cheapest first (price may be null for a sentence-only deal). */
function dirs_deals_find( $type, $near = null, $mi = 25 ) {
	global $wpdb;
	$T = dirs_deals_types()[ $type ];
	$w = " AND ( d.prices_url <> '' OR d.source_type = 'official_site' )";
	$w .= $T[1] ? " AND ( d.`{$T[1]}` > 0 OR d.price_notes REGEXP '" . esc_sql( trim( $T[2], '/i' ) ) . "' )" : " AND d.price_notes REGEXP '" . esc_sql( trim( $T[2], '/i' ) ) . "'";
	$rows = $wpdb->get_results( 'SELECT d.* FROM ' . dirs_join() . " WHERE d.last_checked IS NOT NULL AND d.last_checked <> ''" . $w, ARRAY_A ); // phpcs:ignore
	$out  = array();
	foreach ( (array) $rows as $r ) {
		if ( $near ) {
			if ( ! is_numeric( $r['latitude'] ) ) {
				continue;
			}
			$r['mi'] = dirs_near_mi( $near[0], $near[1], (float) $r['latitude'], (float) $r['longitude'] );
			if ( $r['mi'] > $mi ) {
				continue;
			}
		}
		$p          = $T[1] && null !== $r[ $T[1] ] && (float) $r[ $T[1] ] > 0 ? (float) $r[ $T[1] ] : null;
		$r['deal']  = $p;
		$r['quote'] = preg_match( $T[2], (string) $r['price_notes'], $m ) ? trim( $m[0] ) : '';
		if ( '' !== $r['quote'] && ( preg_match( '/\b(no|not|none|unavailable|closed)\b/i', $r['quote'] ) || ( null === $p && false === strpos( $r['quote'], '£' ) ) ) ) {
			$r['quote'] = ''; // 0.3.43: only a quoted price counts; never "no twilight rate"
		}
		if ( null === $p && '' === $r['quote'] ) {
			continue;
		}
		$out[] = $r;
	}
	usort( $out, function ( $a, $b ) {
		return ( $a['deal'] ?? 9999 ) <=> ( $b['deal'] ?? 9999 ) ?: strcmp( $a['post_title'], $b['post_title'] );
	} );
	return $out;
}

function dirs_deals_render() {
	$g    = wp_unslash( $_GET ); // phpcs:ignore
	$type = isset( dirs_deals_types()[ $g['deal'] ?? '' ] ) ? $g['deal'] : 'twilight';
	$from = trim( substr( sanitize_text_field( $g['from'] ?? '' ), 0, 60 ) );
	$mi   = min( 50, max( 5, (int) ( $g['r'] ?? 25 ) ) );
	$T    = dirs_deals_types()[ $type ];
	$h    = '<div class="ds gq tp"><div class="ds-wrap">' . dirs_quiz_crumbs( array( array( 'Golf deals', '' ) ) );
	$h   .= '<h1>Twilight golf and green fee deals</h1><p class="gq-lead">Cheaper ways to play: twilight, 9-hole, junior and society rates, taken only from each club’s own website.</p>';
	$h   .= '<form class="gq-form tp-form" method="get" action="' . esc_url( dirs_deals_url() ) . '"><label class="gq-choice" for="dl-t"><span>Deal</span><select id="dl-t" name="deal">';
	foreach ( dirs_deals_types() as $k => $x ) {
		$h .= '<option value="' . esc_attr( $k ) . '"' . selected( $type, $k, false ) . '>' . esc_html( $x[0] ) . '</option>';
	}
	$h .= '</select></label><label class="gq-choice" for="dl-f"><span>Near (optional)</span><input id="dl-f" name="from" value="' . esc_attr( $from ) . '" placeholder="Town or postcode"></label><label class="gq-choice" for="dl-r"><span>Within</span><select id="dl-r" name="r">';
	foreach ( array( 10, 25, 50 ) as $m ) {
		$h .= '<option value="' . $m . '"' . selected( $mi, $m, false ) . '>' . $m . ' miles</option>';
	}
	$h   .= '</select></label><button class="gq-btn" type="submit">Find deals</button></form>';
	$near = null;
	if ( '' !== $from ) {
		$near = dirs_geocode( $from );
		if ( ! $near ) {
			return $h . '<p role="status">We couldn’t find that place. Try a nearby town or the first part of a postcode.</p></div></div>';
		}
	}
	$rows = dirs_deals_find( $type, $near, $mi );
	$h   .= '<section class="gq-res" aria-labelledby="dl-h"><h2 id="dl-h">' . esc_html( count( $rows ) . ' ' . dirs_plural( count( $rows ), 'club', 'clubs' ) . ' with ' . strtolower( $T[0] ) . ( $near ? ' within ' . $mi . ' miles of ' . $near[2] : ' across the UK' ) ) . '</h2><p class="gq-meta">' . esc_html( $T[3] . ' Cheapest first.' ) . '</p>';
	if ( ! $rows ) {
		$h .= '<p>No clubs near there publish this deal on their own site yet. Try a bigger distance.</p>';
	}
	$h .= '<ol class="dl-list">';
	foreach ( $rows as $r ) {
		$h .= '<li class="tp-c"><h3><a href="' . esc_url( get_permalink( (int) $r['post_id'] ) ) . '">' . esc_html( html_entity_decode( $r['post_title'], ENT_QUOTES ) ) . '</a>' . ( null !== $r['deal'] ? ' <span class="dl-p">' . esc_html( dirs_gbp( $r['deal'] ) ) . '</span>' : '' ) . '</h3>';
		$h .= '<p class="gq-meta">' . esc_html( implode( ', ', array_filter( array( $r['city'], $r['county'] ?? $r['region'] ) ) ) . ( isset( $r['mi'] ) ? ' · ' . dirs_miles_away( $r['mi'] ) : '' ) . ( ( $r['green_fee_weekday'] ?? 0 ) > 0 && 'society' !== $type ? ' · weekday ' . dirs_gbp( $r['green_fee_weekday'] ) : '' ) ) . '</p>';
		if ( '' !== $r['quote'] ) {
			$h .= '<p>“' . esc_html( ucfirst( $r['quote'] ) ) . '”</p>';
		}
		$src = $r['prices_url'] ? $r['prices_url'] : $r['source_url'];
		$h  .= '<p class="tp-links">' . ( $src ? '<a href="' . esc_url( $src ) . '" rel="nofollow noopener">Prices on the club’s site</a> · ' : '' ) . '<span class="gq-meta">' . esc_html( $r['prices_checked'] ? 'Price check: ' . $r['prices_checked'] : 'Checked ' . dirs_month_label( substr( $r['last_checked'], 0, 10 ) ) ) . ( $r['price_season'] ? ' · ' . $r['price_season'] : '' ) . '</span></p></li>';
	}
	$h .= '</ol><p class="gq-note">We only list prices the club publishes on its own website. Prices change with the season; always check with the club before you book.</p></section>';
	return $h . '</div></div>';
}

add_action( 'template_redirect', function () {
	if ( '' === (string) get_query_var( 'dirs_deals' ) ) {
		return;
	}
	$url = dirs_deals_url();
	$ld  = array( '@context' => 'https://schema.org', '@graph' => array(
		array( '@type' => 'CollectionPage', 'name' => 'Twilight golf and green fee deals', 'url' => $url, 'inLanguage' => 'en-GB' ),
		array( '@type' => 'BreadcrumbList', 'itemListElement' => array( array( '@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => home_url( '/' ) ), array( '@type' => 'ListItem', 'position' => 2, 'name' => 'Golf deals' ) ) ),
	) );
	dirs_quiz_page( dirs_quiz_title( 'Twilight golf and green fee deals in the UK' ), 'Cheaper golf in the UK: twilight, 9-hole, junior and society green fees, taken only from each club’s own website and checked.', $url, dirs_deals_render(), array(), ! empty( $_GET ), $ld ); // phpcs:ignore
} );
