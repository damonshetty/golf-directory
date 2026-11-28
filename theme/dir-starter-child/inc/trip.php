<?php
/**
 * 0.3.41 Golf trip planner (/trip-planner/). Server-rendered from GET params so a plan is shareable by URL and
 * printable without JS. Courses, fees, visitor info and stays come from our checked venue data only. Nearby food,
 * drink, attractions and leisure are precomputed from local OpenStreetMap extracts (scripts/data/build-osm-poi.py,
 * © OpenStreetMap contributors, ODbL) – never live Overpass calls. Events stay hidden until an official organiser
 * source is approved (config trip.events = false). No accounts, cookies or storage.
 */
defined( 'ABSPATH' ) || exit;

function dirs_trip_url( $args = array() ) { return add_query_arg( $args, home_url( '/trip-planner/' ) ); }
function dirs_trip_budgets() { return array( 'any' => array( 'Any price', 0 ), 'mid' => array( 'Up to £60 a round', 60 ), 'low' => array( 'Up to £30 a round', 30 ) ); }
function dirs_trip_poi_cats() {
	return array( 'pub' => 'Pubs and bars', 'food' => 'Restaurants', 'cafe' => 'Cafés', 'attraction' => 'Attractions', 'leisure' => 'Leisure and entertainment' );
}
/** Precomputed POIs per venue id: [ cat, name, metres, osm id ]. */
function dirs_trip_poi( $id ) {
	static $d = null;
	if ( null === $d ) {
		$f = DIRS_DIR . '/inc/data/trip-poi.php';
		$d = is_readable( $f ) ? include $f : array();
	}
	return $d[ (int) $id ] ?? array();
}
add_action( 'parse_request', function ( $wp ) {
	if ( preg_match( '#^trip-planner/?$#', (string) $wp->request ) ) {
		$wp->query_vars = array( 'dirs_trip' => '1' );
	}
}, 5 );
add_filter( 'query_vars', function ( $v ) { $v[] = 'dirs_trip'; return $v; } );
add_filter( 'dirs_lean_js', function ( $l ) { return $l || '' !== (string) get_query_var( 'dirs_trip' ); } );

/** Read and clamp the request. Drive time is estimated from straight-line miles (x1.3 road factor at 30 mph). */
function dirs_trip_args() {
	$g    = wp_unslash( $_GET ); // phpcs:ignore
	$from = trim( substr( sanitize_text_field( $g['from'] ?? '' ), 0, 60 ) );
	$mode = ( $g['by'] ?? 'mi' ) === 'dt' ? 'dt' : 'mi';
	$r    = min( 50, max( 5, (int) ( $g['r'] ?? 20 ) ) );
	$dt   = min( 90, max( 15, (int) ( $g['dt'] ?? 40 ) ) );
	$days = min( 5, max( 1, (int) ( $g['days'] ?? 2 ) ) );
	$bud  = isset( dirs_trip_budgets()[ $g['budget'] ?? '' ] ) ? $g['budget'] : 'any';
	$mi   = 'dt' === $mode ? round( $dt / 60 * 30 / 1.3, 1 ) : $r;
	return compact( 'from', 'mode', 'r', 'dt', 'days', 'bud', 'mi' );
}
function dirs_trip_drive( $mi ) { return max( 5, (int) ( round( $mi * 1.3 / 30 * 60 / 5 ) * 5 ) ); }

function dirs_trip_find( $lat, $lon, $a ) {
	global $wpdb;
	$R  = (float) $a['mi'];
	$dl = $R / 69.0;
	$dn = $R / ( 69.0 * max( 0.2, cos( deg2rad( $lat ) ) ) );
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT d.* FROM ' . dirs_join() . " WHERE d.latitude BETWEEN %f AND %f AND d.longitude BETWEEN %f AND %f AND d.last_checked IS NOT NULL AND d.last_checked <> ''", $lat - $dl, $lat + $dl, $lon - $dn, $lon + $dn ), ARRAY_A ); // phpcs:ignore
	$cap  = dirs_trip_budgets()[ $a['bud'] ][1];
	$c    = array();
	$s    = array();
	foreach ( (array) $rows as $r ) {
		$mi = dirs_near_mi( $lat, $lon, (float) $r['latitude'], (float) $r['longitude'] );
		if ( $mi > $R ) {
			continue;
		}
		$r['mi'] = $mi;
		if ( '' !== (string) $r['stays'] ) {
			$s[] = $r;
		}
		if ( 'golf' !== dirs_primary_kind( $r ) ) {
			continue;
		}
		$fee = null !== $r['green_fee_weekday'] ? (float) $r['green_fee_weekday'] : ( null !== $r['green_fee_from'] ? (float) $r['green_fee_from'] : null );
		if ( $cap && ( null === $fee || $fee <= 0 || $fee > $cap || '' === dirs_prices_checked_ymd( $r ) || ( function_exists( 'dirs_fee_old_info' ) && dirs_fee_old_info( $r ) ) ) ) { // 0.4.6: budget only on hand-checked fees; 0.4.7: never on an out-of-date one
			continue;
		}
		// 0.4.6: no API = no ranking. Listed A to Z (the old score ranked on visitor notes, booking links and
		// unchecked fees; the trip API now ranks on hand-checked fees only).
		$c[] = $r;
	}
	usort( $c, function ( $x, $y ) { return strcasecmp( $x['post_title'], $y['post_title'] ); } );
	usort( $s, function ( $x, $y ) { return $x['mi'] <=> $y['mi']; } );
	return array( array_slice( $c, 0, $a['days'] + 3 ), array_slice( $s, 0, 6 ) );
}

/**
 * 0.4.6: the plan comes from the Golf Assist trip API (DirectoryKit.Trips, GET /api/trips/plan) when DIRS_TRIP_API is
 * defined (wp-config; e.g. the local Golf Assist on the test box). The API says WHY each course is listed and ranks
 * ONLY on hand-checked green fees (prices_checked dated after a person read the club's price list): never on
 * distance, visitor notes, booking links, approximate pins or auto-read / undated prices.
 * No API (not configured, down, slow): the same courses are listed A to Z with no ranking (dirs_trip_find, below).
 */
function dirs_trip_api_plan( $g, $a ) {
	if ( ! defined( 'DIRS_TRIP_API' ) || '' === (string) DIRS_TRIP_API ) {
		return null;
	}
	$cap = (int) dirs_trip_budgets()[ $a['bud'] ][1];
	$url = add_query_arg( array_filter( array( 'lat' => round( (float) $g[0], 5 ), 'lon' => round( (float) $g[1], 5 ), 'r' => $a['mi'], 'days' => $a['days'], 'budget' => $cap ?: null, 'base' => (string) $g[2] ) ), rtrim( (string) DIRS_TRIP_API, '/' ) . '/api/trips/plan' );
	$key = 'dirs_tp_' . md5( $url );
	$hit = get_transient( $key );
	if ( is_array( $hit ) ) {
		return $hit;
	}
	$res = wp_remote_get( $url, array( 'timeout' => 4, 'redirection' => 0, 'headers' => array( 'Accept' => 'application/json' ) ) );
	if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
		return null;
	}
	$j = json_decode( (string) wp_remote_retrieve_body( $res ), true );
	if ( ! is_array( $j ) || ! isset( $j['days'], $j['ranked'], $j['unranked'] ) ) {
		return null;
	}
	set_transient( $key, $j, 10 * MINUTE_IN_SECONDS );
	return $j;
}
/** Venue rows (as dirs_trip_find returns them) for plan items, with the API's distance. */
function dirs_trip_rows_for( $items ) {
	global $wpdb;
	$ids = array_values( array_filter( array_map( function ( $i ) { return (int) ( $i['id'] ?? 0 ); }, (array) $items ) ) );
	if ( ! $ids ) {
		return array();
	}
	$rows = $wpdb->get_results( 'SELECT d.* FROM ' . dirs_join() . ' WHERE d.post_id IN (' . implode( ',', $ids ) . ')', ARRAY_A ); // phpcs:ignore -- ints only
	$by   = array();
	foreach ( (array) $rows as $r ) {
		$by[ (int) $r['post_id'] ] = $r;
	}
	$o = array();
	foreach ( (array) $items as $i ) {
		$id = (int) ( $i['id'] ?? 0 );
		if ( isset( $by[ $id ] ) ) {
			$o[] = $by[ $id ] + array( 'mi' => (float) ( $i['distance_miles'] ?? 0 ), 'why' => (array) ( $i['reasons'] ?? array() ), 'care' => (array) ( $i['cautions'] ?? array() ), 'rank' => $i['rank'] ?? null );
		}
	}
	return $o;
}
function dirs_trip_why_html( $r ) {
	if ( empty( $r['why'] ) && empty( $r['care'] ) ) {
		return '';
	}
	$h = '<div class="tp-why"><p class="tp-whyh">Why it’s on your plan</p><ul>';
	foreach ( (array) $r['why'] as $w ) {
		$h .= '<li>' . esc_html( (string) $w ) . '</li>';
	}
	foreach ( (array) $r['care'] as $w ) {
		$h .= '<li class="tp-care"><span class="ds-sr">Note: </span>' . esc_html( (string) $w ) . '</li>';
	}
	return $h . '</ul></div>';
}

function dirs_trip_fees( $r ) {
	$o = array();
	foreach ( array( 'green_fee_weekday' => 'Weekday', 'green_fee_weekend' => 'Weekend', 'green_fee_twilight' => 'Twilight', 'green_fee_9' => '9 holes' ) as $k => $l ) {
		if ( isset( $r[ $k ] ) && null !== $r[ $k ] && (float) $r[ $k ] > 0 ) {
			$o[] = $l . ' ' . dirs_gbp( $r[ $k ] );
		}
	}
	// 0.4.6: the "from" price shows whenever it differs from the weekday fee (it is often the price the plan ranks on)
	if ( null !== $r['green_fee_from'] && (float) $r['green_fee_from'] > 0 && (float) $r['green_fee_from'] !== (float) ( $r['green_fee_weekday'] ?? 0 ) ) {
		// 0.4.7 (FSR polish): a day limit on the from fee goes with it ("From £15 (Mondays only)")
		$cv = function_exists( 'dirs_fee_covers' ) ? dirs_fee_covers( $r ) : '';
		$dl = preg_match( '/\b((?:mon|tues|wednes|thurs|fri|satur|sun)days)\s+only\b/i', $cv, $dm ) ? $dm[1] . ' only' : ( preg_match( '/\b((?:mon|tues|wednes|thurs|fri|satur|sun)days)\b/i', $cv, $dm ) ? $dm[1] . ' only' : '' );
		array_unshift( $o, 'From ' . dirs_gbp( $r['green_fee_from'] ) . ( '' !== $dl ? ' (' . $dl . ')' : '' ) );
	}
	return implode( ' · ', $o );
}

function dirs_trip_course_html( $r, $day = 0 ) {
	$u   = get_permalink( (int) $r['post_id'] );
	$nm  = html_entity_decode( $r['post_title'], ENT_QUOTES );
	$h   = '<article class="tp-c">' . ( $day ? '<p class="gq-tag">Day ' . (int) $day . '</p>' : '' );
	$h  .= '<h3><a href="' . esc_url( $u ) . '">' . esc_html( $nm ) . '</a></h3>';
	$h  .= '<p class="gq-meta">' . esc_html( ltrim( dirs_vtype( $r ) . ( $r['city'] ? ', ' . $r['city'] : '' ), ', ' ) . ' · ' . dirs_miles_away( $r['mi'] ) . ' · about ' . dirs_trip_drive( $r['mi'] ) . ' min drive (approx.)' ) . '</p><dl class="tp-dl">';
	if ( $r['holes'] ) {
		$h .= '<dt>Holes</dt><dd>' . esc_html( str_replace( ',', ' and ', $r['holes'] ) ) . '</dd>';
	}
	if ( '' !== ( $f = dirs_trip_fees( $r ) ) ) {
		$h .= '<dt>Green fees</dt><dd>' . esc_html( $f ) . ( $r['price_season'] ? ' <small>(' . esc_html( trim( (string) preg_replace( '/\s*\(the club doesn’t date this price list\)$/', ', not dated by the club', dirs_season_display( $r['price_season'] ) ) ) ) . ')</small>' : '' ) . ( function_exists( 'dirs_fee_old_info' ) && ( $oi = dirs_fee_old_info( $r ) ) ? '<br><small class="tp-old">' . esc_html( $oi['note'] ) . '</small>' : '' ) . '</dd>';
	}
	if ( '' !== (string) $r['visitor_times'] ) {
		$h .= '<dt>Visitors</dt><dd>' . esc_html( $r['visitor_times'] ) . '</dd>';
	}
	if ( '' !== (string) $r['visitor_rules'] ) {
		$h .= '<dt>Rules</dt><dd>' . esc_html( $r['visitor_rules'] ) . '</dd>';
	}
	$h .= '</dl>' . dirs_trip_why_html( $r ); // 0.4.6: why it's listed, before the nearby places
	$poi = dirs_trip_poi( $r['post_id'] );
	if ( $poi && $day ) {
		$by = array();
		foreach ( $poi as $p ) {
			$by[ $p[0] ][] = $p;
		}
		$h .= '<details class="tp-poi" open><summary>Nearby after your round</summary><ul>';
		foreach ( dirs_trip_poi_cats() as $k => $l ) {
			if ( empty( $by[ $k ] ) ) {
				continue;
			}
			$it = array();
			foreach ( array_slice( $by[ $k ], 0, 3 ) as $p ) {
				$it[] = '<a href="' . esc_url( 'https://www.openstreetmap.org/' . ( 'w' === $p[3][0] ? 'way' : 'node' ) . '/' . substr( $p[3], 1 ) ) . '" rel="nofollow noopener">' . esc_html( $p[1] ) . '</a> <small>' . esc_html( $p[2] < 1000 ? ( round( $p[2] / 100 ) * 100 ) . ' m' : round( $p[2] / 1609, 1 ) . ' mi' ) . '</small>';
			}
			$h .= '<li><b>' . esc_html( $l ) . ':</b> ' . implode( ', ', $it ) . '</li>';
		}
		$h .= '</ul></details>';
	}
	$links = array( '<a href="' . esc_url( $u ) . '">Full details</a>' );
	if ( $r['booking_url'] ) {
		$links[] = '<a href="' . esc_url( $r['booking_url'] ) . '" rel="nofollow noopener">Book on the club’s site</a>';
	}
	if ( $r['last_checked'] ) {
		$links[] = '<span class="gq-meta">Checked ' . esc_html( dirs_month_label( substr( $r['last_checked'], 0, 10 ) ) ) . '</span>';
	}
	return $h . '<p class="tp-links">' . implode( ' · ', $links ) . '</p></article>';
}

function dirs_trip_render() {
	$a  = dirs_trip_args();
	$h  = '<div class="ds gq tp"><div class="ds-wrap">' . dirs_quiz_crumbs( array( array( 'Golf trip planner', '' ) ) );
	$h .= '<h1>Golf trip planner</h1><p class="gq-lead">Plan a golf break: courses that take visitors, their green fees, places to stay and things to do nearby. Free, with no sign-up.</p>';
	$h .= '<form class="gq-form tp-form" method="get" action="' . esc_url( dirs_trip_url() ) . '">';
	$h .= '<label class="gq-choice" for="tp-f"><span>Base town or postcode</span><input id="tp-f" name="from" required value="' . esc_attr( $a['from'] ) . '" placeholder="e.g. St Andrews or CT1" autocomplete="off"></label>';
	$h .= '<fieldset><legend>How far will you travel?</legend><label class="gq-choice"><input type="radio" name="by" value="mi"' . checked( $a['mode'], 'mi', false ) . '> <span>Within <select name="r" aria-label="Miles">';
	foreach ( array( 10, 15, 20, 30, 40, 50 ) as $m ) {
		$h .= '<option' . selected( $a['r'], $m, false ) . '>' . $m . '</option>';
	}
	$h .= '</select> miles</span></label><label class="gq-choice"><input type="radio" name="by" value="dt"' . checked( $a['mode'], 'dt', false ) . '> <span>Up to <select name="dt" aria-label="Minutes">';
	foreach ( array( 20, 30, 40, 60, 90 ) as $m ) {
		$h .= '<option' . selected( $a['dt'], $m, false ) . '>' . $m . '</option>';
	}
	$h .= '</select> minutes’ drive (approx.)</span></label></fieldset>';
	$h .= '<label class="gq-choice" for="tp-d"><span>Days of golf</span><select id="tp-d" name="days">';
	for ( $i = 1; $i <= 5; $i++ ) {
		$h .= '<option' . selected( $a['days'], $i, false ) . '>' . $i . '</option>';
	}
	$h .= '</select></label><label class="gq-choice" for="tp-b"><span>Budget per round</span><select id="tp-b" name="budget">';
	foreach ( dirs_trip_budgets() as $k => $b ) {
		$h .= '<option value="' . esc_attr( $k ) . '"' . selected( $a['bud'], $k, false ) . '>' . esc_html( $b[0] ) . '</option>';
	}
	$h .= '</select></label><button class="gq-btn" type="submit">Plan my trip</button></form>';

	if ( '' !== $a['from'] ) {
		$g  = dirs_geocode( $a['from'] );
		$h .= '<section class="gq-res tp-plan" aria-labelledby="tp-h">';
		if ( ! $g ) {
			$h .= '<h2 id="tp-h">We couldn’t find that place</h2><p>Try a nearby town or the first part of a postcode, such as CT1.</p></section>';
		} else {
			list( $cs, $ss ) = dirs_trip_find( (float) $g[0], (float) $g[1], $a );
			$api             = dirs_trip_api_plan( $g, $a );
			$unr             = array();
			if ( $api ) {
				$plan_rows = dirs_trip_rows_for( $api['days'] );
				$day_ids   = array_map( function ( $r ) { return (int) $r['post_id']; }, $plan_rows );
				$cs        = array_merge( $plan_rows, array_values( array_filter( dirs_trip_rows_for( $api['ranked'] ), function ( $r ) use ( $day_ids ) { return ! in_array( (int) $r['post_id'], $day_ids, true ); } ) ) );
				$unr       = array_values( array_filter( dirs_trip_rows_for( $api['unranked'] ), function ( $r ) use ( $day_ids ) { return ! in_array( (int) $r['post_id'], $day_ids, true ); } ) );
			}
			$h .= '<h2 id="tp-h">' . esc_html( sprintf( 'Your %d-day golf trip from %s', $a['days'], $g[2] ) ) . '</h2>';
			$h .= '<p class="gq-meta">' . esc_html( 'Courses within ' . $a['mi'] . ' miles' . ( 'dt' === $a['mode'] ? ' (about ' . $a['dt'] . ' minutes’ drive, estimated from straight-line distance)' : '' ) . ' · ' . dirs_trip_budgets()[ $a['bud'] ][0] ) . '</p>';
			$h .= '<p class="gq-note tp-rule">' . esc_html( $api ? (string) $api['ranking_rule'] : 'Listed A to Z. We only rank courses on green fees checked on each club’s own price list, and that ranking isn’t available right now.' ) . '</p>';
			$h .= '<p class="tp-act"><button type="button" class="gq-btn" onclick="window.print()">Print this plan</button> <a href="' . esc_url( dirs_trip_url( array_filter( array( 'from' => $a['from'], 'by' => $a['mode'], 'r' => $a['r'], 'dt' => $a['dt'], 'days' => $a['days'], 'budget' => $a['bud'] ) ) ) ) . '">Link to share this plan</a></p>';
			if ( ! $cs ) {
				$h .= '<p>No checked courses matched. Try a bigger distance or a higher budget.</p>';
			} else {
				$plan = $api ? dirs_trip_rows_for( $api['days'] ) : array_slice( $cs, 0, $a['days'] );
				foreach ( $plan as $i => $r ) {
					$h .= dirs_trip_course_html( $r, $i + 1 );
				}
				if ( count( $plan ) < $a['days'] ) {
					$h .= '<p>We found ' . count( $plan ) . ' matching ' . esc_html( dirs_plural( count( $plan ), 'course', 'courses' ) ) . ' – try a bigger distance for more days.</p>';
				}
				if ( count( $plan ) >= 2 ) {
					$h .= '<p class="tp-act"><a class="gq-btn gq-btn2" href="' . esc_url( add_query_arg( 'v', implode( ',', array_map( function ( $r ) { return (int) $r['post_id']; }, array_slice( $plan, 0, 3 ) ) ), home_url( '/compare/' ) ) ) . '">Compare these courses side by side</a></p>';
				}
				$alt = $api ? array_slice( $cs, count( $plan ) ) : array_slice( $cs, $a['days'] );
				$li  = function ( $r ) {
					$why = ! empty( $r['rank'] ) ? 'Ranked #' . (int) $r['rank'] . ' on its checked green fee' : '';
					foreach ( (array) ( $r['why'] ?? array() ) as $w ) {
						if ( 0 === strpos( (string) $w, 'Not ranked: ' ) ) {
							$why = (string) $w;
						}
					}
					return '<li><a href="' . esc_url( get_permalink( (int) $r['post_id'] ) ) . '">' . esc_html( html_entity_decode( $r['post_title'], ENT_QUOTES ) ) . '</a> <small>' . esc_html( dirs_miles_away( $r['mi'] ) . ( ( $f = dirs_trip_fees( $r ) ) ? ' · ' . $f : '' ) . ( '' !== $why ? ' · ' . $why : '' ) ) . '</small></li>';
				};
				if ( $alt ) {
					$h .= '<h3>' . ( $api ? 'Other ranked options' : 'Other options' ) . '</h3><ul class="tp-alt">' . implode( '', array_map( $li, $alt ) ) . '</ul>';
				}
				if ( $unr ) {
					$h .= '<h3>Also in range, not ranked</h3><p class="gq-note">Their green fee hasn’t been checked on the club’s own price list yet (or only a 9-hole fee is published), so we don’t rank them. A to Z.</p><ul class="tp-alt">' . implode( '', array_map( $li, $unr ) ) . '</ul>';
				}
				if ( $api && ! empty( $api['excluded'] ) ) {
					$ex = array();
					foreach ( (array) $api['excluded'] as $e ) {
						$ex[] = (int) $e['count'] . ' ' . (string) $e['reason'];
					}
					$h .= '<p class="gq-note">Left out: ' . esc_html( implode( '; ', $ex ) ) . '.</p>';
				}
			}
			$h .= '<h3>Places to stay at golf venues</h3>';
			if ( $ss ) {
				$lab = array( 'hotel' => 'hotel', 'lodges' => 'lodges', 'stayplay' => 'stay and play', 'spa' => 'spa' );
				$h  .= '<ul class="tp-alt">';
				foreach ( $ss as $r ) {
					$t  = array_filter( array_map( function ( $x ) use ( $lab ) { return $lab[ trim( $x ) ] ?? ''; }, explode( ',', $r['stays'] ) ) );
					$h .= '<li><a href="' . esc_url( get_permalink( (int) $r['post_id'] ) ) . '">' . esc_html( html_entity_decode( $r['post_title'], ENT_QUOTES ) ) . '</a> <small>' . esc_html( ucfirst( implode( ', ', $t ) ) . ' · ' . dirs_miles_away( $r['mi'] ) ) . '</small></li>';
				}
				$h .= '</ul><p class="gq-note">On-site accommodation as listed on each venue’s own website.</p>';
			} else {
				$h .= '<p>None of the golf venues in range lists on-site accommodation.</p>';
			}
			if ( dirs_cfg( 'trip', array() )['events'] ?? false ) {
				$h .= '<h3>Events</h3><p>Coming soon.</p>';
			}
			$h .= '<p class="gq-note tp-credit">Nearby places: data © <a href="https://www.openstreetmap.org/copyright" rel="nofollow noopener">OpenStreetMap contributors</a>, ODbL. Drive times are rough estimates. Prices and visitor info come from each club’s own website; always check with the club before you travel.</p></section>';
		}
	}
	return $h . '</div></div>';
}

add_action( 'template_redirect', function () {
	if ( '' === (string) get_query_var( 'dirs_trip' ) ) {
		return;
	}
	$a   = dirs_trip_args();
	$url = dirs_trip_url();
	$ld  = array(
		'@context' => 'https://schema.org',
		'@graph'   => array(
			array( '@type' => 'WebApplication', 'name' => 'Golf trip planner', 'url' => $url, 'applicationCategory' => 'TravelApplication', 'operatingSystem' => 'Any', 'isAccessibleForFree' => true, 'offers' => array( '@type' => 'Offer', 'price' => 0, 'priceCurrency' => 'GBP' ) ),
			array( '@type' => 'BreadcrumbList', 'itemListElement' => array( array( '@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => home_url( '/' ) ), array( '@type' => 'ListItem', 'position' => 2, 'name' => 'Golf trip planner' ) ) ),
		),
	);
	dirs_quiz_page( dirs_quiz_title( 'Golf trip planner: plan a UK golf break' ), 'Plan a UK golf break in seconds: courses that welcome visitors, green fees from the clubs’ own sites, on-site places to stay and things to do nearby.', $url, dirs_trip_render(), array(), '' !== $a['from'], $ld );
} );
