<?php
/**
 * MR round 5: the end date of a fee's stated season, read from the club's own season wording
 * ("1 April - 31 October 2026", "Summer (Apr - Oct)", "October 2026"). Null when no end is stated
 * (e.g. "2026", "current (undated)"), so nothing is ever guessed as expired.
 */
defined( 'ABSPATH' ) || exit;

function dirs_season_months() {
	return array( 'jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'may' => 5, 'jun' => 6, 'jul' => 7, 'aug' => 8, 'sep' => 9, 'oct' => 10, 'nov' => 11, 'dec' => 12 );
}

function dirs_season_end_date( $season, $checked = '' ) {
	$M  = '(jan|feb|mar|apr|may|jun|jul|aug|sep|oct|nov|dec)[a-z]*\.?';
	$s  = strtolower( (string) $season );
	$s  = preg_replace( '/(\d{1,2})(st|nd|rd|th)\b/', '$1', $s );
	$s  = preg_replace( "/'(\d\d)\b/", '20$1', $s );
	$s  = preg_replace( '/\bmay (change|vary|be)\b|\([^)]*not given[^)]*\)/', ' ', $s );
	if ( ! preg_match( '/^\s*winter/', $s ) && preg_match( '/winter(?: season| rates?)?(?: apply)?(?: from)?\s+(\d{1,2})\s+(jan|feb|mar|apr|may|jun|jul|aug|sep|oct|nov|dec)[a-z]*\s*(20\d\d)?/', $s, $w ) ) {
		$wy = ! empty( $w[3] ) ? $w[3] : ( preg_match( '/20\d\d/', $s, $yy ) ? $yy[0] : '2026' );
		$ts = strtotime( $w[1] . ' ' . $w[2] . ' ' . $wy . ' -1 day' );
		if ( $ts && (int) gmdate( 'n', $ts ) >= 8 ) { return gmdate( 'Y-m-d', $ts ); } // summer fee ends the day winter starts
	}
	if ( ! preg_match( '/^\s*winter/', $s ) && preg_match( '/\bwinter[^)]{0,12}?\(?\s*(sep|oct|nov|dec)[a-z]*\s*(-|–|to)\s*(jan|feb|mar|apr)/', $s, $w ) ) {
		$wm = dirs_season_months()[ $w[1] ];
		$wy = preg_match( '/20\d\d/', $s, $yy ) ? (int) $yy[0] : 2026;
		return gmdate( 'Y-m-d', gmmktime( 12, 0, 0, $wm, 0, $wy ) ); // summer fee ends the month before winter starts
	}
	$parts = explode( ';', $s ); // the first clause naming a month is the fee's own season
	$s     = $parts[0];
	foreach ( $parts as $pt ) { if ( preg_match( '/\b(jan|feb|mar|apr|may|jun|jul|aug|sep|oct|nov|dec)/', $pt ) ) { $s = $pt; break; } }
	$s     = trim( $s );
	// notes about the page, not the season: "page updated 8 Apr 2026", "prices correct as of …", "from 1 April 2026"
	$s  = preg_replace( '/\b(page |list )?(last )?(updated|as of|correct as of|correct|dated|price list,?)\s+(\d{1,2}\s+)?[a-z]+\.?\s*(20\d\d)?/', ' ', $s );
	$s  = preg_replace( '/\b(with effect from)\s+\d{1,2}\s+[a-z]+\s*(20\d\d)?/', ' ', $s );
	$s  = preg_replace( '/\b(monday|tuesday|wednesday|thursday|friday|saturday|sunday)\s+/', '', $s );
	$s  = preg_replace( '/(?<!\d)(\d{1,2})\s*-\s*(\d{1,2})\s+([a-z]{3})/', '$1 $3 - $2 $3', $s ); // "1 - 31 October"
	$s  = preg_replace( '/([a-z]{3,})\s*\/\s*([a-z]{3,})/', '$1 & $2', $s ); // "March/October"
	$s  = preg_replace( '/(\d{1,2} [a-z]+)\s*\/\s*(\d{1,2} [a-z]+)/', '$1 - $2', $s ); // "30th April / 31 October"
	$s  = str_replace( '/24', ' 24', $s );
	if ( preg_match( '/^\s*(summer|20\d\d|spring)[^(]*\(winter (season|rates) from (\d{1,2}) ([a-z]{3})[a-z]*\s*(20\d\d)?/', $s, $w ) ) {
		$ts = strtotime( $w[3] . ' ' . $w[4] . ' ' . ( $w[5] ?? '' ? $w[5] : ( preg_match( '/20\d\d/', $s, $yy ) ? $yy[0] : '2026' ) ) . ' -1 day' );
		return $ts ? gmdate( 'Y-m-d', $ts ) : null;
	}
	if ( ! preg_match( '/^\s*winter/', $s ) ) {
		$s = preg_replace( '/\([^)]*\b(winter|half price|nov[a-z]*\s*-\s*mar)[^)]*\)/', ' ', $s );
	}
	$s  = preg_replace( '/^\s*(jan|feb)[a-z]* 20\d\d green fees/', '2026 green fees', $s );
	$s  = preg_replace( '/\b\d{2}\.\d{2}\.\d{4}\b/', '', $s );
	$D  = '(?:(\d{1,2})\s+)?' . $M . '(?:\s*(20\d\d))?';
	$mo = dirs_season_months();
	$cy = preg_match( '/^(\d{4})/', (string) $checked, $c ) ? (int) $c[1] : (int) wp_date( 'Y' );
	$yr = preg_match( '/\b(20\d\d)\b/', $s, $y ) ? (int) $y[1] : $cy;
	$sm = null;
	$R = '/' . $D . '\s*(?:-|–|—|to|until)\s*(?:the\s+)?(?:end\s+)?' . $D . '/';
	if ( false !== strpos( $s, '&' ) && preg_match_all( $R, $s, $all, PREG_SET_ORDER ) > 1 ) {
		$m = end( $all ); $sm = $mo[ $m[2] ]; $em = $mo[ $m[5] ]; $ed = $m[4] ?? '';
		$ey = ! empty( $m[6] ) ? (int) $m[6] : ( ! empty( $m[3] ) ? (int) $m[3] : $yr );
		if ( empty( $m[6] ) && $sm > $em ) { $ey++; }
	} elseif ( preg_match( '/' . $D . '\s*(?:-|–|—|to|until)\s*(?:the\s+)?(?:end\s+)?' . $D . '/', $s, $m ) ) {
		// m: 1 sday 2 smon 3 syear 4 eday 5 emon 6 eyear
		$sm = $mo[ $m[2] ];
		$em = $mo[ $m[5] ];
		$ed = $m[4] ?? '';
		$ey = ! empty( $m[6] ) ? (int) $m[6] : ( ! empty( $m[3] ) ? (int) $m[3] : $yr );
		if ( empty( $m[6] ) && $sm > $em ) { $ey++; }
	} elseif ( preg_match( '/\b(?:until|valid until|to)\s+' . $D . '/', $s, $m ) ) {
		$em = $mo[ $m[2] ];
		$ed = $m[1] ?? '';
		$ey = ! empty( $m[3] ) ? (int) $m[3] : $yr;
	} elseif ( preg_match_all( '/(?<![\d ]\d )(?<!\d )\b' . $M . '/', $s, $mm ) && ! preg_match( '/\d{1,2}\s+' . $M . '/', $s ) && ! preg_match( '/\b(from|onwards)\s+(\d|jan|feb|mar|apr|may|jun|jul|aug|sep|oct|nov|dec)/', $s ) ) {
		// month bands with no day: "October 2026", "April & October", "October rate"
		$em = $mo[ end( $mm[1] ) ];
		$ed = '';
		$ey = preg_match( '/' . end( $mm[1] ) . '[a-z]*\.?\s*(20\d\d)/', $s, $yy ) ? (int) $yy[1] : $yr;
		if ( empty( $yy ) && preg_match( '/(20\d\d)\s*[\/-]\s*(20)?\d\d/', $s, $two ) ) { $ey = (int) $two[1] + ( $em < 4 ? 1 : 0 ); }
	} else {
		return null;
	}
	$ed = '' !== (string) $ed ? (int) $ed : (int) gmdate( 't', gmmktime( 12, 0, 0, $em, 1, $ey ) );
	return sprintf( '%04d-%02d-%02d', $ey, $em, $ed );
}

/**
 * 0.4.7 (FSR 28 Nov, MUST 2): "Summer 2026 rate, now ended" (short, cards) or, with $long, the dates the club gives:
 * "Summer 2026 rate (1 April – 31 October 2026), now ended". Wording only; the dates come from the club's own season text.
 */
function dirs_season_ended_label( $season, $pid = 0, $long = false ) {
	$end  = $pid ? (string) get_post_meta( (int) $pid, '_dirs_season_end', true ) : '';
	$yr   = preg_match( '/^(\d{4})-(\d\d)/', $end, $e ) ? ( (int) $e[2] <= 3 && preg_match( '/winter/i', (string) $season ) ? ( $e[1] - 1 ) . '/' . substr( $e[1], 2 ) : $e[1] ) : '2026';
	$name = preg_match( '/\b(summer|winter|high season|peak|mid season|low season)\b/i', (string) strtok( (string) $season, ';' ), $m ) ? ucfirst( strtolower( $m[1] ) ) . ' ' : '';
	$rng  = $long ? dirs_season_range_text( (string) $season, $end ) : '';
	return $name . $yr . ' rate' . ( '' !== $rng ? ' (' . $rng . ')' : '' ) . ', now ended';
}

/** "1st April - 31st October" + end 2026-10-31 -> "1 April – 31 October 2026"; no range stated -> "until 31 October 2026". */
function dirs_season_range_text( $season, $end = '' ) {
	$full = array( 'jan' => 'January', 'feb' => 'February', 'mar' => 'March', 'apr' => 'April', 'may' => 'May', 'jun' => 'June', 'jul' => 'July', 'aug' => 'August', 'sep' => 'September', 'oct' => 'October', 'nov' => 'November', 'dec' => 'December' );
	$s    = preg_replace( '/(\d{1,2})\s*(st|nd|rd|th)\b/i', '$1', (string) $season );
	$D    = '(\d{1,2})\s+(jan|feb|mar|apr|may|jun|jul|aug|sep|oct|nov|dec)[a-z]*\.?(?:\s*(20\d\d|\d\d)\b)?';
	$ey   = preg_match( '/^(\d{4})-(\d\d)-(\d\d)$/', (string) $end, $em ) ? $em[1] : '';
	if ( preg_match( '/' . $D . '\s*(?:-|–|—|to|until)\s*(?:the\s+)?' . $D . '/i', $s, $m ) ) {
		$y2 = ! empty( $m[6] ) ? ( 2 === strlen( $m[6] ) ? '20' . $m[6] : $m[6] ) : $ey;
		return (int) $m[1] . ' ' . $full[ strtolower( $m[2] ) ] . ' – ' . (int) $m[4] . ' ' . $full[ strtolower( $m[5] ) ] . ( '' !== $y2 ? ' ' . $y2 : '' );
	}
	if ( '' !== $ey ) {
		return 'until ' . (int) $em[3] . ' ' . array_values( $full )[ (int) $em[2] - 1 ] . ' ' . $ey;
	}
	return '';
}

/**
 * The stored "from" fee's season is over: the season-end job set _dirs_season_ended, or the stored end date
 * (_dirs_season_end, from the club's own season wording) is before today. 0.4.7: the date check means a fee whose season
 * ends on 31 Dec is shown as ended from 1 Jan without waiting for the job.
 */
function dirs_season_ended( $post_id ) {
	if ( get_post_meta( (int) $post_id, '_dirs_season_ended', true ) ) {
		return true;
	}
	$end = (string) get_post_meta( (int) $post_id, '_dirs_season_end', true );
	return (bool) preg_match( '/^\d{4}-\d\d-\d\d$/', $end ) && $end < wp_date( 'Y-m-d' );
}

/**
 * 0.4.7 (FSR 28 Nov, MUST 2; Damon's rule): an official price that is out of date still shows, but only with a clear
 * note, and it is never used in the title, meta description, og:title, JSON-LD priceRange/Offer or the trip ranking.
 * Out of date = its season has ended (above), or every year the club's price text names is before this year
 * (Delamere "May – September 2025"). array( 'label' => short, 'note' => full sentence, 'reason' => why ) or null.
 */
function dirs_fee_old_info( $r ) {
	$pid    = (int) ( $r['post_id'] ?? 0 );
	$season = function_exists( 'dirs_v' ) ? (string) dirs_v( $r, 'price_season' ) : (string) ( $r['price_season'] ?? '' );
	$advice = 'Check the current price on the club’s website before you go.';
	if ( $pid && dirs_season_ended( $pid ) && ( '' !== $season || '' !== (string) get_post_meta( $pid, '_dirs_season_end', true ) ) ) {
		$long = dirs_season_ended_label( $season, $pid, true );
		return array( 'label' => dirs_season_ended_label( $season, $pid ), 'note' => $long . '. ' . $advice, 'reason' => 'season ended ' . (string) get_post_meta( $pid, '_dirs_season_end', true ) );
	}
	$txt = '' !== trim( $season ) ? $season : (string) ( function_exists( 'dirs_v' ) ? dirs_v( $r, 'price_notes' ) : ( $r['price_notes'] ?? '' ) );
	if ( preg_match_all( '/\b(20\d\d)\b/', $txt, $yy ) ) {
		$y = max( array_map( 'intval', $yy[1] ) );
		if ( $y < (int) wp_date( 'Y' ) ) {
			$rng = preg_match( '/((?:jan|feb|mar|apr|may|jun|jul|aug|sep|oct|nov|dec)[a-z]*\.?\s*(?:-|–|—|to)\s*(?:jan|feb|mar|apr|may|jun|jul|aug|sep|oct|nov|dec)[a-z]*\.?)\s*' . $y . '/i', $txt, $rm ) ? preg_replace( '/\s*(?:-|–|—|to)\s*/', ' – ', $rm[1] ) . ' ' . $y : '';
			$lab = $y . ' prices' . ( '' !== $rng ? ' (' . $rng . ')' : '' );
			return array( 'label' => $y . ' prices, not this year’s', 'note' => $lab . ', not this year’s. ' . $advice, 'reason' => 'prices dated ' . $y );
		}
	}
	return null;
}

/** "Winter (1 Nov - 31 Mar): 18 holes £70" -> "Winter (1 Nov - 31 Mar)": the season words before the first price. */
function dirs_cur_season_name( $seg ) {
	$pre = trim( (string) strtok( (string) $seg, '£' ), " :,-–" );
	$pre = preg_replace( '/\s*(:|,)?\s*(18 holes|single|midweek|weekdays?|mon[a-z-]*)\s*$/i', '', $pre );
	return '' !== $pre ? ucfirst( $pre ) : 'Current season';
}
