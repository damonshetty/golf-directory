<?php
/**
 * 0.3.53 Data story metric (Marketing Research brief feature 5): "% of courses publishing visitor green fees".
 *   wp eval-file scripts/qa/fee-metric.php
 * DEFINITION (printed with the number): of the published listings that are golf courses (kind golf, incl. par 3 /
 * pitch and putt; ranges, crazy golf etc. only are excluded), the share for which we found a visitor green fee on the
 * club's OWN website (green_fee_from > 0 with a prices_url). It measures what we have checked so far, not every club in
 * the UK: a club we have not yet checked counts as "not publishing". Re-runs straight from the database.
 */
global $wpdb;
$rows = $wpdb->get_results( 'SELECT d.* FROM ' . dirs_table() . " d JOIN {$wpdb->posts} p ON p.ID = d.post_id WHERE p.post_status = 'publish'", ARRAY_A );
$golf = 0; $pub = 0; $dated = 0; $latest = '';
foreach ( $rows as $r ) {
	if ( ! dirs_row_has_kind( $r, 'golf' ) && ! dirs_row_has_kind( $r, 'pitch' ) ) { continue; }
	$golf++;
	if ( (float) $r['green_fee_from'] > 0 && '' !== (string) $r['prices_url'] ) {
		$pub++;
		if ( preg_match( '/^\d{4}-\d\d-\d\d$/', (string) $r['prices_checked'] ) ) { $dated++; $latest = max( $latest, (string) $r['prices_checked'] ); }
	}
}
printf( "As of %s: %d of %d golf courses we list (%.1f%%) publish a visitor green fee on their own website; %d of those (%.1f%% of courses) with a price-list check date.\n", wp_date( 'j F Y' ), $pub, $golf, $golf ? 100 * $pub / $golf : 0, $dated, $golf ? 100 * $dated / $golf : 0 );
// 0.3.58 (MR round 2): the date of the data and n, on their own line for quoting.
printf( "Data: test-site database, latest price check %s, report run %s; n = %d golf course listings.\n", $latest ? $latest : 'none', wp_date( 'Y-m-d H:i T' ), $golf );
echo "Definition: published golf course listings (kind golf or par 3/pitch and putt); 'publishing' = a visitor green fee found on the club's own site with its source URL stored. Clubs not yet checked count as not publishing.\n";
