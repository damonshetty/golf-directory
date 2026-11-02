<?php
// MR round 5: for listings whose fee season has ended, read a current-season (winter) 18-hole adult rate from the
// price notes we transcribed from the club's own price list. Strict: the segment must name winter / low / off season
// that is running now, and give an 18-hole price. Writes _dirs_cur_fee / _dirs_cur_season / _dirs_cur_covers.
global $wpdb;
$today = wp_date( 'Y-m-d' );
$wpdb->query( "DELETE FROM {$wpdb->postmeta} WHERE meta_key IN ('_dirs_cur_fee','_dirs_cur_season','_dirs_cur_covers','_dirs_cur_src')" );
$rows = $wpdb->get_results( "SELECT d.post_id,d.post_title,d.green_fee_from,d.price_season,d.price_notes,d.prices_checked,d.prices_url FROM {$wpdb->prefix}geodir_gd_place_detail d JOIN {$wpdb->postmeta} m ON m.post_id=d.post_id AND m.meta_key='_dirs_season_ended'", ARRAY_A );
$f = fopen( '/workspace/golf/research/r5/season-current.csv', 'w' );
fputcsv( $f, array( 'post_id', 'club', 'old_fee', 'old_season', 'current_fee', 'current_season_text', 'status', 'prices_url' ) );
$hit = 0;
foreach ( $rows as $r ) {
	$notes = (string) $r['price_notes'];
	$cur = null; $seg = '';
	foreach ( preg_split( '/(?<=[.;])\s+/', $notes ) as $sg ) {
		if ( ! preg_match( '/\b(winter|low season|off[- ]season|off[- ]peak season|november|nov)\b/i', $sg ) ) { continue; }
		if ( preg_match( '/junior|twilight|society|member|9 holes £|after \d|before \d/i', $sg ) && ! preg_match( '/18 holes/i', $sg ) ) { continue; }
		if ( preg_match( '/\b2025\b|march 2026|mar 2026|feb(ruary)? 2026/i', $sg ) ) { continue; } // last winter's rate
		// MR round 6 spot-check fixes: two-digit years of last winter ("25/26", "November 25 - March 26"), a list headed
		// 2025-26 elsewhere in the notes, and a second course's price (par 3)
		if ( preg_match( '/\b25\s*[\/-]\s*26\b|\b(nov|dec|oct)[a-z]*\.?\s+25\b|\b(jan|feb|mar)[a-z]*\.?\s+26\b|\'25\b|par[ -]?3/i', $sg ) ) { continue; }
		if ( preg_match( '/2025\s*[\/-]\s*(20)?26/', $notes ) && ! preg_match( '/2026\s*[\/-]\s*(20)?27|\b2027\b|\b26\s*[\/-]\s*27\b/', $sg ) ) { continue; }
		// MR round 7: a two-column season table (two season names before the first price, several prices) cannot be
		// read reliably; and a price list with no current or upcoming season year (2026, 2027, 26/27) may be stale
		$fp = strpos( $sg, '£' );
		if ( empty( $GLOBALS['r7_off'] ) && false !== $fp && preg_match_all( '/\b(summer|winter|high|low|peak|off[- ]peak|shoulder)\b/i', substr( $sg, 0, $fp ) ) >= 2 && preg_match_all( '/£/', $sg ) >= 2 ) { continue; }
		if ( empty( $GLOBALS['r7_off'] ) && ! preg_match( '/\b202[67]\b|\b26\s*[\/-]\s*27\b/', $sg . ' ' . (string) ( $r['price_season'] ?? '' ) ) ) { continue; }
		if ( preg_match_all( '/£\s?(\d+(?:\.\d\d)?)/', $sg, $pm, PREG_OFFSET_CAPTURE ) ) {
			foreach ( $pm[1] as $p ) {
				$before = strtolower( substr( $sg, max( 0, $p[1] - 28 ), 28 ) );
				if ( preg_match( '/9 holes|junior|twilight|county card|member|society|after|before|buggy|under|student|senior|weekend|sat|sun|fri/', $before ) ) { continue; }
				$pre = strtolower( substr( $sg, 0, $p[1] ) );
				if ( ! preg_match( '/winter|low season|off[- ]season|\bnov/', $pre ) || preg_match( '/package|lodge|meal|buggy|stay|monthly|changes/', $pre ) ) { break; }
				if ( preg_match_all( '/\b(jan|feb|mar|apr|may|jun|jul|aug|sep|oct|nov|dec)[a-z]*/', $pre, $mn ) && ! in_array( end( $mn[1] ), array( 'nov', 'dec', 'jan', 'feb', 'mar' ), true ) ) { break; }
				$cur = $p[0]; $seg = trim( $sg ); break 2;
			}
		}
	}
	$status = $cur ? 'current fee from price notes' : 'recheck';
	if ( $cur ) {
		$hit++;
		update_post_meta( $r['post_id'], '_dirs_cur_fee', $cur );
		update_post_meta( $r['post_id'], '_dirs_cur_season', mb_substr( $seg, 0, 200 ) );
		update_post_meta( $r['post_id'], '_dirs_cur_src', 'notes' );
		// the club's own wording minus the season name and dates (the season is the point, not another basis)
		$cov = preg_replace( '/\([^)]*\)|\b(winter|low|off[- ]?peak|off|shoulder)( season| rates?| green fees?)?\b|\b(from|to|until)?\s*\d{1,2}(st|nd|rd|th)?\s+(jan|feb|mar|apr|may|jun|jul|aug|sep|oct|nov|dec)[a-z]*\.?\s*(20\d\d)?|\b(jan|feb|mar|apr|may|jun|jul|aug|sep|oct|nov|dec)[a-z]*\s*(-|–|to)\s*(mid\s+)?(jan|feb|mar|apr|may|jun|jul|aug|sep|oct|nov|dec)[a-z]*\s*(20\d\d)?/i', ' ', $seg );
		$cov = trim( preg_replace( '/\s+/', ' ', $cov ), ' :;,.-' );
		if ( 0 ) $cov = preg_match( '/weekend|sat|sun/i', substr( $seg, 0, strpos( $seg, '£' ) ?: 0 ) ) && ! preg_match( '/mon|weekday|midweek/i', $seg ) ? 'weekend' : ( preg_match( '/mon|weekday|midweek/i', $seg ) ? 'weekday, 18 holes' : '18 holes' );
		update_post_meta( $r['post_id'], '_dirs_cur_covers', $cov );
	}
	fputcsv( $f, array( $r['post_id'], $r['post_title'], $r['green_fee_from'], $r['price_season'], $cur, $seg, $status, $r['prices_url'] ) );
}
echo "expired " . count( $rows ) . ", current fee found in notes $hit\n";
