<?php
// MR round 5: find fees whose stated season end date has passed. Run: ./wp eval-file
// Writes postmeta _dirs_season_end (Y-m-d) + _dirs_season_ended=1, and research/r5/season-expired.csv.
global $wpdb;
$today = $argv_today ?? wp_date( 'Y-m-d' );
$rows = $wpdb->get_results( "SELECT post_id,post_title,green_fee_from,price_season,prices_checked,prices_url,course_fees FROM {$wpdb->prefix}geodir_gd_place_detail WHERE green_fee_from>0 AND price_season<>''", ARRAY_A );
$wpdb->query( "DELETE FROM {$wpdb->postmeta} WHERE meta_key IN ('_dirs_season_end','_dirs_season_ended')" );
$f = fopen( '/workspace/golf/research/r5/season-expired.csv', 'w' );
fputcsv( $f, array( 'post_id', 'club', 'fee', 'season', 'season_end', 'prices_checked', 'prices_url' ) );
$n = 0;
foreach ( $rows as $r ) {
	$end = dirs_season_end_date( $r['price_season'], $r['prices_checked'] );
	if ( ! $end ) { continue; }
	update_post_meta( $r['post_id'], '_dirs_season_end', $end );
	if ( $end < $today ) {
		update_post_meta( $r['post_id'], '_dirs_season_ended', 1 );
		fputcsv( $f, array( $r['post_id'], $r['post_title'], $r['green_fee_from'], $r['price_season'], $end, $r['prices_checked'], $r['prices_url'] ) );
		$n++;
	}
}
echo "dated-end " . count( $rows ) . " scanned, expired $n\n";
