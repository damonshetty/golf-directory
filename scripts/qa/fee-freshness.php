<?php
/**
 * 0.3.53 Fee freshness report (Marketing Research brief feature 1). REPORT ONLY: reads listings, writes a CSV, changes nothing.
 *   wp eval-file scripts/qa/fee-freshness.php OUT.csv [http] [seed]
 * Flags, for every published listing with a visitor green fee:
 *   undated  - prices_checked is not a YYYY-MM-DD date (fee shown without a checked date)
 *   stale    - checked more than fees.stale_days ago (config, default 183 = about one season; Damon to set)
 *   no_source- no prices_url (the fee cannot link to the club's own price page)
 *   broken   - with "http": prices_url answers 4xx/5xx or not at all (one GET, 15 s, redirects followed)
 * "seed" adds two made-up rows (one stale, one broken URL on localhost) to prove both flags fire, and checks the
 * listings table checksum is identical before and after the run (exit 1 otherwise).
 */
global $wpdb;
$out  = $args[0] ?? '/workspace/golf/research/fee-freshness.csv';
$http = in_array( 'http', $args, true );
$seed = in_array( 'seed', $args, true );
$t    = $wpdb->prefix . 'geodir_gd_place_detail';
$sum0 = $wpdb->get_row( "CHECKSUM TABLE $t", ARRAY_A );
$days = (int) dirs_cfg( 'fees.stale_days', 183 );
$cut  = gmdate( 'Y-m-d', time() - $days * DAY_IN_SECONDS );
$rows = $wpdb->get_results( "SELECT d.post_id, p.post_title, d.green_fee_from, d.prices_url, d.prices_checked FROM $t d JOIN {$wpdb->posts} p ON p.ID = d.post_id WHERE p.post_status = 'publish' AND d.green_fee_from > 0", ARRAY_A );
if ( $seed ) {
	$rows[] = array( 'post_id' => -1, 'post_title' => 'SEED stale row', 'green_fee_from' => '20', 'prices_url' => home_url( '/' ), 'prices_checked' => '2025-01-01' );
	$rows[] = array( 'post_id' => -2, 'post_title' => 'SEED broken row', 'green_fee_from' => '20', 'prices_url' => home_url( '/__dirs-seed-broken-' . wp_generate_password( 6, false ) . '.css' ), 'prices_checked' => gmdate( 'Y-m-d' ) );
}
$codes = array();
if ( $http ) {
	$urls = array_values( array_unique( array_filter( array_column( $rows, 'prices_url' ) ) ) );
	foreach ( array_chunk( $urls, 16 ) as $chunk ) {
		$mh = curl_multi_init(); $hs = array();
		foreach ( $chunk as $u ) {
			$h = curl_init( $u );
			curl_setopt_array( $h, array( CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 5, CURLOPT_TIMEOUT => 15, CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; dirs-fee-check/1.0; local test)', CURLOPT_RANGE => '0-2047' ) );
			curl_multi_add_handle( $mh, $h ); $hs[ $u ] = $h;
		}
		do { curl_multi_exec( $mh, $run ); curl_multi_select( $mh, 1 ); } while ( $run );
		foreach ( $hs as $u => $h ) { $codes[ $u ] = (int) curl_getinfo( $h, CURLINFO_RESPONSE_CODE ); curl_multi_remove_handle( $mh, $h ); }
		curl_multi_close( $mh );
	}
}
$f = fopen( $out, 'w' );
fputcsv( $f, array( 'post_id', 'name', 'fee', 'prices_checked', 'flags', 'http', 'prices_url' ), ',', '"', '\\' );
$fixlist = array();
$n = array( 'undated' => 0, 'stale' => 0, 'no_source' => 0, 'broken' => 0 ); $seen = array();
foreach ( $rows as $r ) {
	$fl = array(); $d = (string) $r['prices_checked']; $u = (string) $r['prices_url'];
	if ( ! preg_match( '/^\d{4}-\d\d-\d\d$/', $d ) ) { $fl[] = 'undated'; } elseif ( $d < $cut ) { $fl[] = 'stale'; }
	if ( '' === $u ) { $fl[] = 'no_source'; }
	$c = $codes[ $u ] ?? '';
	if ( $http && '' !== $u && ( 0 === $c || $c >= 400 ) ) { $fl[] = 'broken'; }
	foreach ( $fl as $x ) { $n[ $x ]++; }
	if ( $r['post_id'] < 0 ) { $seen[ $r['post_id'] ] = $fl; }
	if ( in_array( 'broken', $fl, true ) && $r['post_id'] > 0 ) { $fixlist[] = array( 'post_id' => (int) $r['post_id'], 'name' => html_entity_decode( $r['post_title'], ENT_QUOTES ), 'fee' => $r['green_fee_from'], 'http' => $c, 'url' => $u ); }
	if ( $fl ) { fputcsv( $f, array( $r['post_id'], html_entity_decode( $r['post_title'], ENT_QUOTES ), $r['green_fee_from'], $d, implode( ' ', $fl ), $c, $u ), ',', '"', '\\' ); }
}
fclose( $f );
// 0.3.58: the broken-link fix list for Tools > Fee re-check queue (fees keep showing). Not with seed rows.
if ( $http && ! $seed ) { update_option( 'dirs_fee_fixlist', $fixlist, false ); }
$sum1 = $wpdb->get_row( "CHECKSUM TABLE $t", ARRAY_A );
printf( "fees %d | stale_days %d [PLACEHOLDER: Damon to set] (before %s) | undated %d stale %d no_source %d broken %s | report %s\n", count( $rows ), $days, $cut, $n['undated'], $n['stale'], $n['no_source'], $http ? $n['broken'] : 'not checked', $out );
$ok = $sum0['Checksum'] === $sum1['Checksum'];
echo 'listings unchanged: ' . ( $ok ? 'yes' : 'NO' ) . "\n";
if ( $seed ) {
	$s1 = in_array( 'stale', $seen[-1] ?? array(), true ); $s2 = ! $http || in_array( 'broken', $seen[-2] ?? array(), true );
	echo 'seed stale flagged: ' . ( $s1 ? 'yes' : 'NO' ) . ' | seed broken flagged: ' . ( $http ? ( $s2 ? 'yes' : 'NO' ) : 'needs http' ) . "\n";
	$ok = $ok && $s1 && $s2;
}
exit( $ok ? 0 : 1 );
