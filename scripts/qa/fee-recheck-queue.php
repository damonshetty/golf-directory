<?php
/** 0.3.58 Fee re-check queue as CSV (same order as Tools > Fee re-check queue). wp eval-file scripts/qa/fee-recheck-queue.php OUT.csv */
$q = dirs_fee_queue();
$f = fopen( $args[0] ?? 'php://stdout', 'w' );
fputcsv( $f, array( 'pos', 'county', 'county_has_draft', 'post_id', 'name', 'fee', 'booking', 'prices_url', 'website', 'stored_date_text' ) );
foreach ( $q as $r ) {
	fputcsv( $f, array( $r['pos'], $r['county'], $r['draft'] ? 'yes' : 'no', $r['post_id'], html_entity_decode( $r['post_title'], ENT_QUOTES ), $r['green_fee_from'], '' !== (string) $r['booking_url'] ? 'yes' : 'no', $r['prices_url'], $r['website'], $r['prices_checked'] ) );
}
fclose( $f );
fwrite( STDERR, count( $q ) . " undated fees queued\n" );
