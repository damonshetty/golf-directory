<?php
/**
 * 0.3.2 AI search readiness (Damon via Carp Directory, 8 Oct 2026). Everything here is built ONLY from stored, verified
 * fields; a fact that is not stored (or is hidden on the page) is left out, never guessed.
 *
 *   dirs_venue_summary( $row )       one or two plain sentences at the top of a listing page
 *   dirs_venue_checked_html( $row )  "Checked on 8 October 2026 on the club’s website (example.co.uk)", linked
 *   dirs_location_faqs( $loc, $ids ) factual questions and answers for county / town pages (+ FAQPage JSON-LD, same text)
 *   /llms.txt                        what the site is, where the data comes from and how facts are checked
 * The robots.txt bot policy lives in inc/sitemap.php; listing JSON-LD (one @graph block) in inc/venue.php.
 */
defined( 'ABSPATH' ) || exit;

/** "club" for a golf course listing, "venue" for everything else (config copy.owner_words). */
function dirs_owner_word( $r ) {
	$w = (array) dirs_cfg( 'copy.owner_words', array( 'golf' => 'club', '' => 'venue' ) );
	return (string) ( $w[ dirs_primary_kind( $r ) ] ?? ( $w[''] ?? 'venue' ) );
}

/** Last part of the city field ("Harrogate"). */
function dirs_row_town( $r ) {
	$parts = array_values( array_filter( array_map( 'trim', explode( ',', (string) ( $r['city'] ?? '' ) ) ), 'strlen' ) );
	return $parts ? (string) end( $parts ) : '';
}

/** "a, b and c" */
function dirs_and_list( $items ) {
	$items = array_values( array_filter( array_map( 'strval', (array) $items ), 'strlen' ) );
	if ( count( $items ) < 2 ) {
		return (string) ( $items[0] ?? '' );
	}
	$last = array_pop( $items );
	return implode( ', ', $items ) . ' and ' . $last;
}

/**
 * 0.3.9: join price notes with ', ' leaving out any comma-separated piece already said (case and spacing ignored), so a
 * fee note that already names the season is not followed by the same season again ("2026, April to October, 2026, April
 * to October" -> "2026, April to October").
 */
function dirs_join_notes( $parts ) {
	$out  = array();
	$seen = '';
	foreach ( (array) $parts as $p ) {
		foreach ( preg_split( '/\s*,\s*/', trim( (string) $p ) ) as $x ) {
			$k = strtolower( preg_replace( '/[^a-z0-9£]+/i', ' ', $x ) );
			$k = trim( $k );
			if ( '' === $k || false !== strpos( $seen, '|' . $k . '|' ) || ( strlen( $k ) > 3 && false !== strpos( $seen, $k ) ) ) {
				continue;
			}
			$out[] = trim( $x );
			$seen .= '|' . $k . '|';
		}
	}
	return implode( ', ', $out );
}
/** The date label that goes with a stored price: the club's own season label, else "checked October 2026". */
function dirs_price_date_label( $r ) {
	$season = dirs_v( $r, 'price_season' );
	if ( '' !== $season ) {
		$u = (bool) preg_match( '/undated|not dated/i', $season ); // 0.4.7: plain words, no "undated"
		$season = trim( (string) preg_replace( '/\s*\(([^()]*)\)/', ', $1', $u ? preg_replace( '/\s*\(the club doesn’t date this price list\)$/', '', dirs_season_display( $season ) ) : $season ) ); // no brackets inside brackets
		return $u ? trim( $season . ', not dated by the club', ' ,' ) : $season;
	}
	$pc = dirs_v( $r, 'prices_checked' );
	return preg_match( '/^\d{4}-\d\d-\d\d$/', $pc ) ? 'checked ' . wp_date( 'F Y', strtotime( $pc . ' 12:00:00' ) ) : '';
}

/**
 * Plain summary for the top of a listing page, e.g. "18-hole parkland course near Harrogate. Visitors welcome; green fee
 * from £45 (18 holes, weekday; 2026 summer rates). Book tee times online through the club’s own booking page."
 * Only stored facts that the page itself shows; golf-only facts never on a range / crazy golf listing; a price only with
 * its date or season label.
 */
function dirs_venue_summary( $r ) {
	$pk   = dirs_primary_kind( $r );
	$kx   = '' !== $pk ? (array) dirs_kind( $pk ) : array();
	$town = dirs_row_town( $r );
	$near = '' !== $town ? ( function_exists( 'dirs_is_island_town' ) && dirs_is_island_town( $town ) ? ' on the ' : ' near ' ) . $town : ''; // 0.3.31: "on the Isle of Arran"
	$own  = dirs_owner_word( $r );
	$out  = array();

	// 1. What and where.
	if ( '' === $pk || 'golf' === $pk || ! empty( $kx['golf_fallback'] ) ) {
		$holes = array_values( array_unique( array_filter( array_map( 'intval', explode( ',', (string) ( $r['holes'] ?? '' ) ) ) ) ) );
		rsort( $holes );
		$tk    = dirs_type_key( $r );
		$type  = '' !== $tk ? strtolower( (string) dirs_types()[ $tk ][0] ) : '';
		$subs  = dirs_subunits( $r );
		if ( 'golf' !== $pk && '' !== $pk ) {
			$noun = strtolower( (string) $kx['chip'] ) . ' course'; // "par 3 / pitch and putt course"
			$type = '';
		} else {
			$noun = 'course';
		}
		if ( count( $subs ) > 1 ) {
			$first = dirs_ucfirst( trim( ( '' !== $type ? $type . ' ' : '' ) . 'golf ' . $own ) ) . ' with ' . count( $subs ) . ' ' . dirs_plural( count( $subs ), 'course' ) . $near;
		} else {
			$hp    = $holes ? implode( ' and ', array_map( function ( $h ) { return $h . '-hole'; }, $holes ) ) : '';
			$first = trim( (string) preg_replace( '/\s+/', ' ', $hp . ' ' . $type . ' ' . $noun ) );
			$first = ( $hp || $type || 'course' !== $noun ) ? dirs_ucfirst( $first ) : 'Golf course';
			$first .= $near;
		}
	} else {
		$first = dirs_ucfirst( (string) ( $kx['one'] ?? $kx['chip'] ?? '' ) ) . $near;
	}
	// 0.3.30 (Damon, 19 Oct 2026): Facebook-only basic listing: "Crazy golf course in Bught Park, Inverness." + Facebook pointer.
	$fbonly = dirs_is_facebook_url( dirs_v( $r, 'website' ) );
	if ( $fbonly ) {
		$noun  = 'crazy' === $pk ? 'crazy golf course' : (string) ( $kx['one'] ?? $kx['chip'] ?? 'venue' );
		$place = trim( (string) strtok( (string) ( $r['street'] ?? '' ), ',' ) );
		$first = dirs_ucfirst( $noun ) . ( '' !== $place ? ' in ' . $place . ( '' !== $town && false === stripos( $place, $town ) ? ', ' . $town : '' ) : $near );
	}
	$out[] = $first . '.';
	if ( $fbonly ) {
		$out[] = 'See their Facebook page for opening times and prices.';
	}
	$also = array_diff( dirs_row_kinds( $r ), array( $pk ) );
	if ( $also ) {
		$out[] = 'Also on site: ' . dirs_and_list( array_map( function ( $k ) { return strtolower( (string) dirs_kind( $k )['chip'] ); }, $also ) ) . '.';
	}

	// 2. Closed: that is all the visitor needs.
	$ci = dirs_closure_info( $r );
	if ( $ci && 'full' === $ci['scope'] ) {
		$out[] = dirs_reopen_pending( $r ) ? dirs_reopen_sentence( (int) $r['post_id'] ) : $ci['chip'] . ': check the ' . $own . '’s website before you travel.';
		return implode( ' ', $out );
	}

	// 3. Access + from-price (with its date / season).
	$bits = array();
	$acc  = dirs_v( $r, 'access' );
	$st   = (array) ( dirs_cfg( 'status', array() )[ $acc ] ?? array() );
	if ( $st && dirs_is_golf( $r ) ) {
		$lab    = (string) $st[1];
		$bits[] = ( 'members' === $st[0] && false === stripos( $lab, 'only' ) ) ? $lab . ' only' : $lab;
	}
	$mp  = dirs_from_price( $r, $pk ? array( $pk ) : array() );
	$dl  = dirs_price_date_label( $r );
	$old = function_exists( 'dirs_fee_old_info' ) ? dirs_fee_old_info( $r ) : null;
	if ( $mp && ( '' !== $dl || $old ) ) {
		$note = trim( (string) $mp[2] );
		if ( $note === dirs_price_label( 'green_fee_from' ) ) {
			$note = '';
		}
		if ( $old ) {
			// 0.4.12 (FSR 29 Nov): never state an ended from-price as current. Sandiway pattern:
			// "last published green fee from £120 (Summer 2026, 1 April – 31 October, now ended)."
			$paren = dirs_join_notes( array( $note, $dl ) );
			if ( ! preg_match( '/now ended|not this year/i', $paren ) ) {
				$paren .= ( '' !== $paren ? ', ' : '' ) . ( false !== stripos( (string) $old['label'], 'not this year' ) ? $old['label'] : 'now ended' );
			}
			$bits[] = 'last published green fee from ' . dirs_money( $mp[0] ) . ( '' !== $paren ? ' (' . $paren . ')' : '' );
		} else {
			$lab    = $mp[1] === (string) dirs_cfg( 'prices.from_label', '' ) ? strtolower( $mp[1] ) : 'prices from';
			$bits[] = $lab . ' ' . dirs_money( $mp[0] ) . ' (' . dirs_join_notes( array( $note, $dl ) ) . ')'; // 0.3.9: no repeated season
		}
	}
	if ( $bits ) {
		$out[] = dirs_ucfirst( implode( '; ', $bits ) ) . '.';
	}
	if ( $old && $mp ) {
		$out[] = 'Check the current price on the club’s website before you go.';
	}

	// 4. Booking: only the vetted link the club itself publishes.
	if ( '' !== dirs_booking_url( $r ) ) {
		$out[] = ( 'golf' === $pk ? 'Book tee times online' : 'Book online' ) . ' through the ' . $own . '’s own booking page.';
	}
	return implode( ' ', $out );
}

/**
 * "Checked on 8 October 2026 on the club’s website (example.co.uk)" with the source linked. From the recorded
 * official-source check only (fields.last_checked; never the edit date) and the admin source type:
 * official_site / official_pdf / official_body / owner. The link is the official source page when it is on the
 * club's own website (or, for a PDF / operator, any valid URL), else the club's website. '' when no check is recorded.
 */
function dirs_venue_checked_parts( $r ) {
	$ymd = dirs_checked_date( (int) $r['post_id'] );
	if ( '' === $ymd ) {
		return null;
	}
	$own  = dirs_owner_word( $r );
	$date = wp_date( 'j F Y', strtotime( $ymd . ' 12:00:00' ) );
	$st   = (string) ( $r['source_type'] ?? '' );
	$web  = dirs_url_ok( dirs_v( $r, 'website' ) ) ? dirs_v( $r, 'website' ) : '';
	$src  = dirs_url_ok( dirs_v( $r, 'source_url' ) ) ? dirs_v( $r, 'source_url' ) : '';
	$same = $src && $web && dirs_domain( $src ) === dirs_domain( $web );
	if ( 'owner' === $st ) {
		return array( 'ymd' => $ymd, 'date' => $date, 'pre' => 'Confirmed in writing by the ' . $own . ' on ', 'name' => '', 'url' => '' );
	}
	if ( 'official_pdf' === $st ) {
		$url  = $src ? $src : $web;
		$name = 'the ' . $own . '’s own price list';
	} elseif ( 'news_open_data' === $st ) {   // 0.3.30: Facebook-only basic listing (location from news + open data)
		return array( 'ymd' => $ymd, 'date' => $date, 'pre' => 'Location checked on ', 'name' => 'news reports and open data' . ( $src ? ' (' . dirs_domain( $src ) . ')' : '' ), 'url' => $src );
	} elseif ( 'official_body' === $st ) {
		$url  = $src ? $src : $web;
		$name = 'the operator’s official website';
	} else {
		$url  = $same ? $src : $web;
		$name = 'the ' . $own . '’s website';
	}
	if ( $url ) {
		$name .= ' (' . dirs_domain( $url ) . ')';
	}
	return array( 'ymd' => $ymd, 'date' => $date, 'pre' => 'Checked on ', 'name' => $name, 'url' => $url );
}
function dirs_venue_checked_html( $r ) {
	$p = dirs_venue_checked_parts( $r );
	if ( ! $p ) {
		return '';
	}
	$t = '<time datetime="' . esc_attr( $p['ymd'] ) . '">' . esc_html( $p['date'] ) . '</time>';
	if ( '' === $p['name'] ) {
		return esc_html( $p['pre'] ) . $t;
	}
	$n = $p['url'] ? '<a href="' . esc_url( $p['url'] ) . '" rel="noopener" target="_blank">' . esc_html( $p['name'] ) . '<span class="ds-sr"> (opens in a new tab)</span></a>' : esc_html( $p['name'] );
	return esc_html( $p['pre'] ) . $t . ' on ' . $n;
}
function dirs_venue_checked_text( $r ) {
	$p = dirs_venue_checked_parts( $r );
	return $p ? $p['pre'] . $p['date'] . ( '' !== $p['name'] ? ' on ' . $p['name'] : '' ) : '';
}

/* ---------- county / town FAQs ---------- */

/** "Name A, Name B and 3 more" (at most $max names). */
function dirs_faq_names( $rows, $max = 5 ) {
	$names = array();
	foreach ( $rows as $r ) {
		$names[] = html_entity_decode( (string) ( $r['post_title'] ?? $r['title'] ?? '' ), ENT_QUOTES );
	}
	natcasesort( $names );
	$names = array_values( $names );
	if ( count( $names ) > $max ) {
		$more  = count( $names ) - $max;
		$names = array_slice( $names, 0, $max );
		return implode( ', ', $names ) . ' and ' . $more . ' more';
	}
	return dirs_and_list( $names );
}
function dirs_faq_count( $n, $one, $many ) {
	return number_format_i18n( $n ) . ' ' . ( 1 === (int) $n ? $one : $many );
}

/**
 * Factual Q&As for a county or town hub, computed from the listings on it (open listings only, as on the page).
 * array of array( question, answer ); empty on thin pages (fewer than places.thin_page_min listings or fewer than
 * config faq.min_questions answers). Each answer is plain text and is printed exactly as the FAQPage JSON-LD says.
 */
function dirs_location_faqs( $loc, $ids ) {
	static $cache = array();
	if ( ! $loc || ! in_array( $loc['type'], array( 'city', 'region' ), true ) || ! dirs_cfg( 'faq.enabled', true ) ) {
		return array();
	}
	$key = md5( wp_json_encode( array( $loc['country'], $loc['region'], $loc['city'], $ids ) ) );
	if ( isset( $cache[ $key ] ) ) {
		return $cache[ $key ];
	}
	$cache[ $key ] = array();
	if ( count( $ids ) < (int) dirs_cfg( 'places.thin_page_min', 3 ) ) {
		return array();
	}
	global $wpdb;
	$rows = (array) $wpdb->get_results( 'SELECT d.*, p.post_title FROM ' . dirs_table() . " d JOIN {$wpdb->posts} p ON p.ID = d.post_id WHERE d.post_id IN (" . implode( ',', array_map( 'intval', $ids ) ) . ')', ARRAY_A );
	$label  = $loc['label'];
	$by     = array();
	$golf   = array();
	foreach ( $rows as $r ) {
		foreach ( dirs_row_kinds( $r ) as $k ) {
			$by[ $k ][] = $r;
		}
		if ( dirs_row_has_kind( $r, 'golf' ) || dirs_row_has_kind( $r, 'pitch' ) ) {
			$golf[] = $r;
		}
	}
	$qa = array();

	// How many?
	$extra = array();
	foreach ( dirs_kinds() as $k => $x ) {
		if ( dirs_kind_is_course( $k ) || empty( $by[ $k ] ) ) {
			continue;
		}
		$extra[] = dirs_faq_count( count( $by[ $k ] ), (string) $x['one'], (string) $x['many'] );
	}
	if ( $golf ) {
		$a = 'We list ' . dirs_faq_count( count( $golf ), 'golf course', 'golf courses' ) . ' in ' . $label;
		$p3 = count( $by['pitch'] ?? array() );
		if ( $p3 ) {
			$a .= ', including ' . dirs_faq_count( $p3, 'par 3 or pitch and putt course', 'par 3 or pitch and putt courses' );
		}
		$a .= '.';
		if ( $extra ) {
			$a .= ' We also list ' . dirs_and_list( $extra ) . '.';
		}
		$qa[] = array( 'How many golf courses are there in ' . $label . '?', $a );
	} elseif ( $extra ) {
		$qa[] = array( 'What golf is there in ' . $label . '?', 'We list ' . dirs_and_list( $extra ) . ' in ' . $label . '.' );
	}
	if ( $extra && count( $rows ) < array_sum( array_map( 'count', $by ) ) ) {
		$qa[ count( $qa ) - 1 ][1] .= ' A venue with several activities is counted under each one.';
	}

	// Cheapest visitor green fee, with its season and the date it was read.
	// The cheapest of ALL stored green fees here; answered only when that one has the date it was read (an undated
	// cheaper fee elsewhere would make "the lowest we list" untrue).
	$best = null;
	foreach ( $golf as $r ) {
		$m = dirs_min_price( $r );
		if ( $m && ( ! $best || $m[0] < $best[1][0] ) ) {
			$best = array( $r, $m );
		}
	}
	if ( $best && ! preg_match( '/^\d{4}-\d\d-\d\d$/', dirs_v( $best[0], 'prices_checked' ) ) ) {
		$best = null;
	}
	if ( $best ) {
		list( $r, $m ) = $best;
		$note  = $m[1] === dirs_price_label( 'green_fee_from' ) ? '' : $m[1];
		$paren = dirs_join_notes( array( $note, '' !== dirs_v( $r, 'price_season' ) ? dirs_price_date_label( $r ) : '' ) ); // 0.3.9
		$qa[]  = array(
			'What is the cheapest green fee in ' . $label . '?',
			'The lowest visitor green fee we list in ' . $label . ' is ' . dirs_money( $m[0] ) . ' at ' . html_entity_decode( (string) $r['post_title'], ENT_QUOTES )
				. ( '' !== $paren ? ' (' . $paren . ')' : '' ) . ', checked on the club’s own price list on ' . wp_date( 'j F Y', strtotime( dirs_v( $r, 'prices_checked' ) . ' 12:00:00' ) ) . '.',
		);
	}

	// 0.3.50: budget golf (idea 1, "cheap golf in {county}"), dated green fees from the club's own price list only.
	$cap = (float) dirs_cfg( 'faq.budget_fee', 30 );
	$bud = array_values( array_filter( $golf, function ( $r ) use ( $cap ) {
		$m = dirs_min_price( $r );
		return $m && $m[0] < $cap && preg_match( '/^\d{4}-\d\d-\d\d$/', dirs_v( $r, 'prices_checked' ) );
	} ) );
	if ( $bud ) {
		$qa[] = array(
			'Where can I play golf for under ' . dirs_money( $cap ) . ' in ' . $label . '?',
			( 1 === count( $bud ) ? 'One course' : count( $bud ) . ' courses' ) . ' in ' . $label . ( 1 === count( $bud ) ? ' lists' : ' list' ) . ' a visitor green fee under ' . dirs_money( $cap ) . ' on ' . ( 1 === count( $bud ) ? 'its' : 'their' ) . ' own price list: ' . dirs_faq_names( $bud ) . '. Each listing shows the fee and the date we checked it.',
		);
	}

	// Pay and play.
	$pp = array_values( array_filter( $golf, function ( $r ) { return 'pay_and_play' === dirs_v( $r, 'access' ); } ) );
	if ( $pp ) {
		$qa[] = array(
			'Where can I play pay and play golf in ' . $label . '?',
			( 1 === count( $pp ) ? 'One course in ' . $label . ' is pay and play (no membership needed): ' : count( $pp ) . ' courses in ' . $label . ' are pay and play (no membership needed): ' ) . dirs_faq_names( $pp ) . '.',
		);
	}

	// Links courses.
	$lk = array_values( array_filter( $golf, function ( $r ) { return 'links' === dirs_type_key( $r ); } ) );
	if ( $lk ) {
		$qa[] = array( 'Are there links courses in ' . $label . '?', 'Yes. We list ' . dirs_faq_count( count( $lk ), 'links course', 'links courses' ) . ' in ' . $label . ': ' . dirs_faq_names( $lk ) . '.' );
	}

	// Driving ranges (tagged only when open to visitors, 0.3.1).
	if ( ! empty( $by['range'] ) && isset( dirs_kinds()['range'] ) ) {
		$qa[] = array( 'Are there driving ranges in ' . $label . '?', 'Yes. We list ' . dirs_faq_count( count( $by['range'] ), 'driving range', 'driving ranges' ) . ' open to visitors in ' . $label . ': ' . dirs_faq_names( $by['range'] ) . '.' );
	}

	// 0.3.48: online booking, from checked club booking links only (dirs_booking_url: allowlist + exact URL + host rule).
	$bk = array_values( array_filter( $golf, function ( $r ) { return '' !== dirs_booking_url( $r ); } ) );
	if ( $bk ) {
		$qa[] = array(
			'Can I book a tee time online in ' . $label . '?',
			'Yes. ' . ( 1 === count( $bk ) ? 'One course' : count( $bk ) . ' of the ' . count( $golf ) . ' courses' ) . ' we list in ' . $label . ' ' . ( 1 === count( $bk ) ? 'has its' : 'have their' ) . ' own online booking page: ' . dirs_faq_names( $bk ) . '. For the others, contact the club.',
		);
	}

	// 0.3.48: visitor times, only where the club itself publishes them.
	$vt = array_values( array_filter( $golf, function ( $r ) { return '' !== trim( (string) ( $r['visitor_times'] ?? '' ) ); } ) );
	if ( $vt ) {
		$qa[] = array(
			'When can visitors play golf in ' . $label . '?',
			( 1 === count( $vt ) ? 'One course' : count( $vt ) . ' courses' ) . ' in ' . $label . ' publish' . ( 1 === count( $vt ) ? 'es' : '' ) . ' visitor times on ' . ( 1 === count( $vt ) ? 'its' : 'their' ) . ' own website, and we show them on ' . ( 1 === count( $vt ) ? 'the listing' : 'each listing' ) . ': ' . dirs_faq_names( $vt ) . '. Times change with the season and competitions, so check with the club before you go.',
		);
	}

	// 0.3.52: the same facts feed the "At a glance" strip (dirs_location_glance_html), so the two never disagree.
	$GLOBALS['dirs_loc_facts'][ $key ] = array(
		'golf'  => count( $golf ),
		'pitch' => count( $by['pitch'] ?? array() ),
		'range' => count( $by['range'] ?? array() ),
		'best'  => $best,
		'bud'   => count( $bud ),
		'pp'    => count( $pp ),
		'bk'    => count( $bk ),
		'vt'    => count( $vt ),
	);
	if ( count( $qa ) < (int) dirs_cfg( 'faq.min_questions', 2 ) ) {
		return array();
	}
	$cache[ $key ] = $qa;
	return $qa;
}

function dirs_location_faq_html( $loc, $ids ) {
	$qa = dirs_location_faqs( $loc, $ids );
	if ( ! $qa ) {
		return '';
	}
	$h = '';
	foreach ( $qa as $x ) {
		$h .= '<div class="ds-faqi"><h3>' . esc_html( $x[0] ) . '</h3><p>' . esc_html( $x[1] ) . '</p></div>';
	}
	return '<section class="ds-faq" aria-labelledby="ds-faq-h"><h2 id="ds-faq-h">' . esc_html( 'Golf in ' . $loc['label'] . ': questions and answers' ) . '</h2>' . $h
		. '<p class="ds-meta">' . esc_html( 'Worked out from the listings on this page, each checked against the venue’s own website.' ) . '</p></section>';
}

/**
 * 0.3.52 (ideas-1101 #5): a short "At a glance" strip at the top of county and town /places/ pages (page 1, not thin,
 * same gate as the Q&As). Data only: counts from the listings on the page and the cheapest dated green fee from a
 * club's own price list. Nothing is shown for a fact we do not have.
 */
function dirs_location_glance_html( $loc, $ids ) {
	if ( ! dirs_cfg( 'faq.glance', true ) || ! dirs_location_faqs( $loc, $ids ) ) {
		return '';
	}
	$key = md5( wp_json_encode( array( $loc['country'], $loc['region'], $loc['city'], $ids ) ) );
	$f   = $GLOBALS['dirs_loc_facts'][ $key ] ?? null;
	if ( ! $f || ! $f['golf'] ) {
		return '';
	}
	$li = array( dirs_faq_count( $f['golf'], 'golf course', 'golf courses' ) . ( $f['pitch'] ? ' (' . dirs_faq_count( $f['pitch'], 'par 3 or pitch and putt', 'par 3 or pitch and putt' ) . ')' : '' ) );
	// The cheapest fee is already in the intro line above and, with its notes and date, in the Q&As; not repeated here
	// (review 0352: it made the strip three lines taller on a phone and pushed the search box below the fold).
	if ( $f['pp'] ) {
		$li[] = $f['pp'] . ' pay and play';
	}
	if ( $f['bk'] ) {
		$li[] = $f['bk'] . ' with online tee booking';
	}
	if ( $f['range'] ) {
		$li[] = dirs_faq_count( $f['range'], 'driving range', 'driving ranges' );
	}
	if ( count( $li ) < 2 ) {
		return '';
	}
	return '<div class="ds-glance"><h2 class="ds-glance-h">At a glance</h2><ul><li>' . implode( '</li><li>', array_map( 'esc_html', $li ) ) . '</li></ul></div>';
}

function dirs_location_faq_jsonld( $loc, $ids ) {
	$qa = dirs_location_faqs( $loc, $ids );
	if ( ! $qa ) {
		return null;
	}
	$main = array();
	foreach ( $qa as $x ) {
		$main[] = array( '@type' => 'Question', 'name' => $x[0], 'acceptedAnswer' => array( '@type' => 'Answer', 'text' => $x[1] ) );
	}
	return array( '@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => $main );
}

/* ---------- /llms.txt ---------- */

function dirs_llms_txt() {
	$d     = dirs_home_data();
	$name  = dirs_site_name();
	$lines = array( '# ' . $name, '', '> ' . wp_strip_all_tags( (string) dirs_cfg( 'site.tagline', '' ) ), '' );
	if ( '1' !== (string) get_option( 'blog_public' ) ) {
		$lines[] = 'Status: not launched yet. This is a test copy of the site; listings marked "(TEST)" are made up for testing.';
		$lines[] = '';
	}
	$lines[] = wp_strip_all_tags( (string) dirs_cfg( 'copy.home_description', '' ) );
	$lines[] = '';
	$cnt = array();
	foreach ( (array) dirs_cfg( 'home.stats', array() ) as $i => $s ) {
		$n = (int) ( $d['stats'][ $i ] ?? 0 );
		if ( $n ) {
			$cnt[] = number_format_i18n( $n ) . ' ' . $s[0];
		}
	}
	if ( $cnt ) {
		$lines[] = 'Listed now: ' . dirs_and_list( $cnt ) . ' (' . number_format_i18n( (int) $d['total'] ) . ' ' . dirs_cfg( 'home.stats_total', 'listings' ) . ' in total) across England, Wales, Scotland and Northern Ireland.';
		$lines[] = '';
	}
	$lines[] = '## How facts are checked';
	$lines[] = '- Every fact on a listing comes from the venue’s own website, its official price list or operator, or the owner in writing. Nothing is copied from other directories or booking sites.';
	$lines[] = '- Each listing page says when and where it was checked: "Checked on <date> on the club’s website (<domain>)", linked to the source.';
	$lines[] = '- Prices are shown with the club’s own season label and the date they were read. A fact the venue does not publish is left out, never guessed.';
	$lines[] = '- "Book a tee time" buttons only use booking links the club itself publishes. No paid placements; no reviews or star ratings.';
	$lines[] = '- Anyone can report a change from the listing page; changes are checked against the official source before they go live.';
	$lines[] = '';
	$lines[] = '## Data sources and licences';
	$lines[] = '- Venue facts: each venue’s own website (see the "Checked on" line on every listing).';
	foreach ( (array) dirs_cfg( 'credits', array() ) as $c ) {
		$lines[] = '- ' . html_entity_decode( wp_strip_all_tags( (string) $c ), ENT_QUOTES );
	}
	$lines[] = '';
	$lines[] = '## Main pages';
	$lines[] = '- [Home](' . home_url( '/' ) . '): search by course, town or postcode';
	$lines[] = '- [All listings](' . dirs_places_url() . ')';
	foreach ( dirs_kinds() as $k => $x ) {
		if ( ! empty( dirs_kind_term_ids()[ $k ] ) ) {
			$lines[] = '- [' . $x['label'] . '](' . dirs_kind_url( $k ) . ')';
		}
	}
	foreach ( dirs_countries() as $slug => $cn ) {
		$lines[] = '- [Golf in ' . $cn . '](' . dirs_country_url( $cn ) . '): by county or council area';
	}
	// 0.3.4: one line for the guides, only when at least one guide is live (5+ verified listings)
	if ( function_exists( 'dirs_guides_live_list' ) && dirs_guides_live_list() ) {
		$lines[] = '- [Guides](' . dirs_guide_url() . '): lists made from checked facts (' . count( dirs_guides_live_list() ) . ' now), each with its rules and order stated';
	}
	$lines[] = '';
	$lines[] = '## Using this content';
	$lines[] = '- Please link to the listing page you quote and give its "Checked on" date: green fees and visitor times change.';
	$lines[] = '- Listing pages carry schema.org JSON-LD (GolfCourse or SportsActivityLocation, BreadcrumbList) matching the visible page.';
	return implode( "\n", $lines ) . "\n";
}

add_action( 'parse_request', function () {
	$path = trim( (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH ), '/' ); // phpcs:ignore
	$home = trim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' );
	if ( ( '' !== $home ? $home . '/' : '' ) . 'llms.txt' !== $path ) {
		return;
	}
	status_header( 200 );
	header( 'Content-Type: text/plain; charset=utf-8' );
	if ( '1' !== (string) get_option( 'blog_public' ) ) {
		header( 'X-Robots-Tag: noindex, nofollow' ); // the whole site is noindex until launch
	}
	echo dirs_llms_txt(); // phpcs:ignore -- plain text
	exit;
}, 0 );
