<?php
// MR round 3: fees left out of the ranked (cheapest / under-£20) guides because the club's wording does not make
// "adult visitor, weekday, 18 holes" clear. Usage: wp eval-file guide-basis-log.php OUT.csv
global $wpdb; $t = dirs_table(); $out = $args[0] ?? '/workspace/golf/research/guide-basis-excluded.csv';
$rows = $wpdb->get_results( "SELECT d.post_id, d.post_title, d.county, d.green_fee_from, d.green_fee_from_covers, d.prices_checked, d.prices_url FROM {$t} d JOIN {$wpdb->posts} p ON p.ID = d.post_id WHERE p.post_status = 'publish' AND d.green_fee_from REGEXP '^[0-9]+([.][0-9]+)?$' AND d.green_fee_from > 0 AND d.prices_checked REGEXP '^[0-9]{4}-[0-9]{2}-[0-9]{2}$' AND d.prices_url REGEXP '^https?://' AND NOT " . dirs_basis_sql( 'd' ) . ' ORDER BY d.county, d.post_title', ARRAY_A );
$f = fopen( $out, 'w' ); fputcsv( $f, array( 'post_id', 'course', 'county', 'fee', 'club_wording', 'reason', 'checked', 'price_page' ) );
foreach ( $rows as $r ) {
	$c = strtolower( (string) $r['green_fee_from_covers'] );
	if ( '' === $c ) { $why = 'no wording stored for what the fee covers'; }
	elseif ( preg_match( '/twilight|after [0-9]/', $c ) ) { $why = 'twilight rate'; }
	elseif ( preg_match( '/9[- ]?holes?/', $c ) ) { $why = '9-hole rate'; }
	elseif ( preg_match( '/junior|senior|student|under [0-9]/', $c ) ) { $why = 'not an adult rate'; }
	elseif ( ! preg_match( '/18[- ]?holes?/', $c ) ) { $why = '18 holes not stated'; }
	elseif ( ! preg_match( '/weekday|week day|midweek|mon(day)?\s*(to|-|–)\s*(thu|fri)/u', $c ) ) { $why = 'weekday not stated'; }
	else { $why = 'other basis (winter, society, with member, group or per pair)'; }
	fputcsv( $f, array( $r['post_id'], html_entity_decode( $r['post_title'], ENT_QUOTES ), $r['county'], $r['green_fee_from'], $r['green_fee_from_covers'], $why, $r['prices_checked'], $r['prices_url'] ) );
}
fclose( $f ); echo count( $rows ) . " left out -> $out\n";
