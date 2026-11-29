<?php
/**
 * Design directions, round 2 (Carp Directory review, 8 Oct 2026). Loaded by inc/design.php; runs ONLY when a design
 * skin is active (dirs_design() !== ''), on the finished HTML, so the default look and the data are untouched.
 *
 *  1. Booking: "Book a tee time" comes only from dirs_booking_button() (allowlist + exact URL + host rule, inc/booking.php).
 *     Where there is no checked link, the first action is "Contact the club" (jumps to the contact box), then Website.
 *  2. Every "Green fee from £X" says what it covers: "From £30 · weekday, 18 holes, 2026 summer rates". When the stored
 *     figure does not say (the researched green_fee_from), it says the season and links to the fee table instead.
 *  3. No Sign in / Register / Add a course in the skins (accounts and submissions undecided). Save and Compare stay:
 *     they are kept in this browser only (localStorage), no account.
 *  5. Fonts: the base theme's Nunito / Baloo 2 preloads (and the default hero image preload) are dropped on skin pages,
 *     which use their own fonts (preloaded by inc/design.php) with metric-matched fallbacks (assets/css/design-*.css).
 */
defined( 'ABSPATH' ) || exit;

/**
 * What a headline price covers, from the stored note and the row: array( text, known ). $note is the label the theme
 * printed ("18 holes, weekday", "9 holes", "Visitor green fee, from", "driving range, 60 balls"...).
 */
function dirs_design_fee_cover( $r, $note ) {
	$note  = trim( html_entity_decode( (string) $note, ENT_QUOTES ), " ()\t\n" );
	$map   = array(
		'18 holes, weekday' => 'weekday, 18 holes',
		'18 holes, weekend' => 'weekend, 18 holes',
		'9 holes'           => '9 holes',
	);
	$flab  = function_exists( 'dirs_price_label' ) ? dirs_price_label( 'green_fee_from' ) : '';
	$golf  = in_array( $note, array_merge( array_keys( $map ), array( 'Visitor green fee, from', $flab, '' ) ), true );
	$cover = $map[ $note ] ?? '';
	if ( 'Visitor green fee, from' === $note || $flab === $note || '' === $note ) {
		// The researched figure is "the cheapest current-season public visitor green fee". 0.3.4: the field
		// green_fee_from_covers ("weekday, 18 holes", fields.fee_covers) says what it buys when the club says so.
		$cover = function_exists( 'dirs_fee_covers' ) ? dirs_fee_covers( $r ) : '';
	} elseif ( ! $golf ) {
		$cover = $note; // activity prices already say what they buy ("60 balls", "adult, 18 holes")
	}
	$season = (string) preg_replace( '/^current$/i', '', trim( (string) preg_replace( '/\s*\([^)]*\)/', '', dirs_season_display( (string) ( $r['price_season'] ?? '' ) ) ) ) ); // 0.4.7
	if ( ! empty( $r['post_id'] ) && empty( $r['_old_fee'] ) && function_exists( 'dirs_season_ended' ) && dirs_season_ended( $r['post_id'] ) ) {
		// MR round 5: the price stays on show (old official prices are never hidden), named as last season's rate
		return array( implode( ', ', array_filter( array( $cover, dirs_season_ended_label( (string) ( $r['price_season'] ?? '' ), (int) ( $r['post_id'] ?? 0 ) ) ) ) ), '' !== $cover );
	}
	$pc     = (string) ( $r['prices_checked'] ?? '' );
	$year   = preg_match( '/^(\d{4})-\d\d-\d\d$/', $pc, $m ) ? $m[1] : '';
	if ( '' === $season && '' !== $year ) {
		$season = 'checked ' . wp_date( 'M Y', strtotime( $pc . ' 12:00:00' ) );
	} elseif ( '' !== $season && '' !== $year && ! preg_match( '/\b(19|20)\d\d\b|undated|not dated|no date/i', $season ) ) { // 0.3.75: never "undated 2026
		$season .= ' ' . $year;
	}
	if ( '' !== $cover && '' !== $season && ( false !== stripos( $cover, $season ) || false !== stripos( $season, $cover ) ) ) { // MR round 4: no "Summer rates …, Summer rates …"
		$text = strlen( $cover ) >= strlen( $season ) ? $cover : $season;
		return array( $text, true );
	}
	$text = implode( ', ', array_filter( array( $cover, $season ) ) );
	return array( $text, '' !== $cover );
}

/** "£30 <small>(9 holes)</small>" (card) -> "£30 <small class="dz-fc"><span class="dz-dot" aria-hidden="true">· </span>9 holes, 2026 summer rates</small>". */
function dirs_design_fee_dd( $dd, $r ) {
	if ( ! $r || ! preg_match( '#^\s*(£[\d.,]+)\s*(?:<small>(.*?)</small>)?\s*$#s', $dd, $m ) ) {
		return $dd;
	}
	$pid = (int) ( $r['post_id'] ?? 0 );
	$cu  = $pid && function_exists( 'dirs_season_ended' ) && dirs_season_ended( $pid ) ? (string) get_post_meta( $pid, '_dirs_cur_fee', true ) : '';
	if ( '' !== $cu && (float) str_replace( array( '£', ',' ), '', $m[1] ) === (float) $cu ) {
		// MR round 5: a guide ranked this card on the club's current-season fee; say which season it is
		$txt = implode( ', ', array_filter( array( trim( (string) preg_replace( array( '/£\s?[\d.,]+/', '/\s+/' ), array( '', ' ' ), (string) get_post_meta( $pid, '_dirs_cur_covers', true ) ), ' ,;/' ), dirs_cur_season_name( (string) get_post_meta( $pid, '_dirs_cur_season', true ) ) ) ) );
		return $m[1] . ' <small class="dz-fc"><span class="dz-dot" aria-hidden="true">· </span>' . esc_html( $txt ) . '</small>';
	}
	list( $txt, $known ) = dirs_design_fee_cover( $r, $m[2] ?? '' );
	if ( ! $known ) {
		$txt = implode( ' · ', array_filter( array( $txt, 'fee table on the listing' ) ) );
	}
	return $m[1] . ( '' !== $txt ? ' <small class="dz-fc"><span class="dz-dot" aria-hidden="true">· </span>' . esc_html( $txt ) . '</small>' : '' );
}

/** Listing ID from a listing permalink (/places/<slug>/): GeoDirectory permalinks are not resolved by url_to_postid(). */
function dirs_design_url_id( $url ) {
	$path = trim( (string) wp_parse_url( html_entity_decode( (string) $url ), PHP_URL_PATH ), '/' );
	$slug = sanitize_title( basename( $path ) );
	if ( '' === $slug ) {
		return 0;
	}
	$p = get_page_by_path( $slug, OBJECT, function_exists( 'dirs_post_type' ) ? dirs_post_type() : 'gd_place' );
	return $p ? (int) $p->ID : (int) url_to_postid( $url );
}

/**
 * 0.3.8: run $re (anchored at ^) once on each chunk of $html that starts with $tag, so a pattern never scans further than
 * the next row. A chunk where PCRE fails (null) is kept unchanged; the page is never emptied.
 */
function dirs_design_each( $html, $tag, $re, $cb ) {
	if ( false === strpos( $html, $tag ) ) {
		return $html;
	}
	$parts = explode( $tag, $html );
	$out   = array_shift( $parts );
	foreach ( $parts as $p ) {
		$c    = preg_replace_callback( $re, $cb, $tag . $p, 1 );
		$out .= null === $c ? $tag . $p : $c;
	}
	return $out;
}

function dirs_design_round2( $html ) {
	if ( '' === dirs_design() ) {
		return $html;
	}
	/* 3. header and footer: no Sign in / Register / Your account / Add a course in the mock-ups */
	$html = preg_replace( '#<div class="ds-acts">.*?</div>#s', '', $html, 1 );
	$html = preg_replace( '#<li><a class="ds-pill[^"]*" href="[^"]*(?:sign-in|register|wp-login\.php|/account/|action=logout)[^"]*"[^>]*>.*?</a></li>#s', '', $html );
	$html = preg_replace( '#<a class="ds-btn-gold" href="[^"]*add-listing[^"]*">.*?</a>#s', '', $html );
	$html = preg_replace( '#<a href="[^"]*add-listing[^"]*">[^<]*</a>#', '', $html );

	/* 5. fonts: drop the base theme's preloads that a skin never uses */
	if ( 'cartoon' !== dirs_design() ) { // the cartoon skin uses the base theme's own Nunito / Baloo 2
		$html = preg_replace( '#<link rel="preload" href="[^"]*/assets/fonts/(?:nunito-400-900|baloo2-800)\.woff2"[^>]*>\s*#', '', $html );
	}
	$html = preg_replace( '#<link rel="preload" as="image" href="[^"]*/assets/img/hero\.webp"[^>]*>\s*#', '', $html );

	/* 2. what the "from" price covers: result rows (data-id) and home cards (link) */
	// 0.3.8: per row / card (split at each opening tag) instead of one tempered pattern over the whole page: with ~2,000
	// real listings that pattern hit PCRE's backtrack limit, preg_replace_callback() returned null and /places/ was blank.
	$html = dirs_design_each( $html, '<li class="ds-row"', '#^(<li class="ds-row"[^>]*data-id="(\d+)".*?<dt>(?:Green fee from|Visitor green fee|From)</dt><dd>)(.*?)(</dd>)#s', function ( $m ) {
		return $m[1] . dirs_design_fee_dd( $m[3], dirs_venue_row( (int) $m[2] ) ) . $m[4];
	} );
	$html = dirs_design_each( $html, '<a class="ds-card"', '#^(<a class="ds-card" href="([^"]+)">.*?<dt>(?:Green fee from|Visitor green fee|From)</dt><dd>)(.*?)(</dd>)#s', function ( $m ) {
		$id = dirs_design_url_id( $m[2] );
		return $m[1] . ( $id ? dirs_design_fee_dd( $m[3], dirs_venue_row( $id ) ) : $m[3] ) . $m[4];
	} );
	// compare page: one column per ?v= listing (same order); left alone if the counts do not line up
	if ( isset( $_GET['v'] ) && preg_match( '#<tr><th scope="row">Green fee from</th>(.*?)</tr>#s', $html, $cm ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		$ids = array_values( array_filter( array_map( 'absint', explode( ',', sanitize_text_field( wp_unslash( $_GET['v'] ) ) ) ) ) ); // phpcs:ignore WordPress.Security.NonceVerification
		$ids = array_values( array_filter( $ids, function ( $i ) { return (bool) dirs_venue_row( $i ); } ) );
		if ( preg_match_all( '#<td>(.*?)</td>#s', $cm[1], $tds ) && count( $tds[1] ) === count( $ids ) ) {
			$cells = '';
			foreach ( $tds[1] as $i => $td ) {
				$cells .= '<td>' . ( false !== strpos( $td, '£' ) ? dirs_design_fee_dd( $td, dirs_venue_row( $ids[ $i ] ) ) : $td ) . '</td>';
			}
			$html = str_replace( $cm[0], '<tr><th scope="row">Green fee from</th>' . $cells . '</tr>', $html );
		}
		// 0.4.12: phone compare cards use <div class="ds-cmr"><dt>Green fee from</dt><dd>£120</dd></div>, not a table row.
		$html = dirs_design_each( $html, '<li class="ds-cmcard"', '#^(<li class="ds-cmcard".*?<dt>Green fee from</dt><dd>)(.*?)(</dd>)#s', function ( $m ) {
			if ( ! preg_match( '/href="([^"]+)"/', $m[0], $hm ) ) {
				return $m[0];
			}
			$id = dirs_design_url_id( $hm[1] );
			return $m[1] . ( $id && false !== strpos( $m[2], '£' ) ? dirs_design_fee_dd( $m[2], dirs_venue_row( $id ) ) : $m[2] ) . $m[3];
		} );
	}
	if ( false !== strpos( $html, '<aside class="ds-vside"' ) && is_singular() ) {
		$r  = dirs_venue_row( get_queried_object_id() );
		$mp = $r ? dirs_from_price( $r, array() ) : null;
		if ( $mp ) {
			list( $txt, $known ) = dirs_design_fee_cover( $r, $mp[2] );
			// 0.3.58 (MR round 2): no date or season in the strip; the one dated fee line sits under the fee table.
			$season = (string) preg_replace( '/^current$/i', '', trim( (string) preg_replace( '/\s*\([^)]*\)/', '', dirs_season_display( (string) ( $r['price_season'] ?? '' ) ) ) ) );
			$txt    = trim( (string) preg_replace( '/(^|,\s*|\s*·\s*)checked [A-Z][a-z]{2} \d{4}/', '', (string) $txt ), ' ,·' );
			$ended  = function_exists( 'dirs_season_ended' ) && dirs_season_ended( $r['post_id'] ?? 0 );
			// 0.4.12: don't strip a short season token ("October") out of the cover — Howley was
			// "From £50 · Visitor, , Summer 2026 rates, Summer 2026 rate (until 31 October 2026), now ended".
			if ( ! $ended && '' !== $season && false !== strpos( $txt, $season ) ) {
				$txt = trim( str_replace( $season, '', $txt ), ' ,·' );
				$txt = trim( (string) preg_replace( '/(^|,\s*)(?:19|20)\d\d$/', '', $txt ), ' ,·' ); // 0.3.75: the season's added year ("9 holes, 2026") goes with it
			}
			if ( $ended ) {
				$lab = dirs_season_ended_label( (string) ( $r['price_season'] ?? '' ), (int) ( $r['post_id'] ?? 0 ), true ); // 0.4.7: with its dates
				$keep = array();
				foreach ( preg_split( '/\s*,\s*/', (string) $txt ) as $bit ) {
					$bit = trim( $bit, " ,·" );
					if ( '' === $bit || preg_match( '/^visitors?$/i', $bit ) ) {
						continue;
					}
					if ( preg_match( '/now ended/i', $bit ) ) {
						continue;
					}
					// drop "Summer 2026 rates" when the label already says "Summer 2026 rate (…), now ended".
					// Don't use the date in brackets (Howley: "October" must stay; "until 31 October 2026" is the range).
					$core = strtolower( preg_replace( '/\([^)]*\)/', '', $lab ) );
					$stem = strtolower( preg_replace( '/s$/', '', $bit ) );
					if ( '' !== $stem && false !== strpos( $core, $stem ) ) {
						continue;
					}
					$keep[] = $bit;
				}
				$txt = implode( ', ', array_filter( array( implode( ', ', $keep ), $lab ) ) );
} elseif ( function_exists( 'dirs_fee_old_info' ) && ( $oi = dirs_fee_old_info( $r ) ) ) { // phpcs:ignore -- 0.4.7: prices from an earlier year
				$txt = implode( ', ', array_filter( array( $txt, $oi['label'] ) ) );
			}
			// MR round 6: a current-season fee shows on the listing with its basis and the date we read it; only
			// re-checked ones rank in guides (auto-read ones are labelled as read from the club's price notes)
			$cf = (string) get_post_meta( (int) ( $r['post_id'] ?? 0 ), '_dirs_cur_fee', true );
			if ( '' !== $cf && dirs_season_ended( $r['post_id'] ?? 0 ) ) {
				$src = (string) get_post_meta( (int) $r['post_id'], '_dirs_cur_src', true );
				$rd  = 0 === strpos( $src, 'recheck ' ) ? strtotime( substr( $src, 8 ) ) : ( preg_match( '/\d{4}-\d{2}-\d{2}/', (string) ( $r['prices_checked'] ?? '' ) . ' ' . (string) ( $r['last_checked'] ?? '' ), $dm ) ? strtotime( $dm[0] ) : 0 );
				$cov = trim( (string) preg_replace( array( '/£\s?[\d.,]+/', '/\s+/' ), array( '', ' ' ), (string) get_post_meta( (int) $r['post_id'], '_dirs_cur_covers', true ) ), ' ,;/' );
				$nm  = dirs_cur_season_name( (string) get_post_meta( (int) $r['post_id'], '_dirs_cur_season', true ) );
				$txt .= ' · ' . trim( ( $nm ?: 'Current' ) . ' £' . ( floor( (float) $cf ) == (float) $cf ? (int) $cf : number_format( (float) $cf, 2 ) ) . ( '' !== $cov ? ' (' . $cov . ')' : '' ) ) . ( $rd ? ', ' . ( 0 === strpos( $src, 'recheck ' ) ? 're-checked ' : 'read from club price notes ' ) . gmdate( 'j M Y', $rd ) : '' );
			}
			// 0.4.7 (FSR polish): "From £15 · 9 holes" next to the course's own "9 holes" chip said it twice
			if ( preg_match( '#<p class="ds-strip">.*?<span>(\d+ holes)</span>#s', $html, $hc ) && 0 === strcasecmp( trim( $txt ), $hc[1] ) ) {
				$txt = '';
			}
			$add = $known ? esc_html( $txt ) : implode( ' · ', array_filter( array( esc_html( $txt ), '<a href="#ds-kf-h">see fee table</a>' ) ) );
			// venue strip: "Green fee from £95" -> "From £95 · 2026 season · see fee table"
			$html = preg_replace( '#(<p class="ds-strip"><span>)(?:Green fee from|From) (£[\d.,]+)(?: \([^)<]*\))?(</span>)#', '$1From $2' . ( '' !== $add ? ' <small class="dz-fc"><span class="dz-dot" aria-hidden="true">· </span>' . $add . '</small>' : '' ) . '$3', $html, 1 );
		}
		// the one-line summary: its "green fee from £X" links to the fee table (text unchanged)
		$html = preg_replace( '#(<p class="ds-summary">[^<]*?)((?:green fee|prices) from £[\d.,]+)#i', '$1<a class="dz-feel" href="#ds-kf-h">$2</a>', $html, 1 );

		/* 1. no checked booking link: "Contact the club" first (never a booking-style button), Website next */
		if ( false === strpos( $html, 'ds-btn-book' ) && false !== strpos( $html, 'id="ds-ct-h"' ) ) {
			$who  = false !== strpos( $html, 'Visitor green fees' ) || ( $r && function_exists( 'dirs_is_golf' ) && dirs_is_golf( $r ) ) ? 'club' : 'venue';
			$btn  = '<a class="ds-btn ds-btn-contact" href="#ds-ct-h">' . ( function_exists( 'dirs_icon' ) ? dirs_icon( 'phone' ) : '' ) . 'Contact the ' . $who . '</a>';
			$html = preg_replace( '#<div class="ds-vacts">#', '<div class="ds-vacts">' . $btn, $html, 1 );
			// phones hide .ds-vacts (bottom bar instead): same button where a checked booking button would sit
			$html = preg_replace( '#(<div class="ds-vtools">)#', '<div class="ds-vbookm dz-contactm">' . $btn . '</div>$1', $html, 1 );
			// the own-site prices link is not a checked booking link: do not call that box "booking"
			$html = str_replace( 'Prices and booking</h2>', 'Prices</h2>', $html );
			$html = str_replace( 'Prices and booking on the', 'Prices on the', $html );
		}
	}
	return $html;
}
