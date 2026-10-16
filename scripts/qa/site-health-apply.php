<?php
/**
 * 0.3.25: apply a site-health.py report. Hosts with verdict "bad" (hijacked: parked / for sale / casino / spam) go into
 * option dirs_bad_hosts (host => reason, date); the theme then hides the website, booking and prices links of every
 * listing on that host (dirs_url_ok / dirs_booking_url). Listings stay; facts read from the bad site (phone above all)
 * are flagged for review: post meta _dirs_review_flag = "site-hijacked YYYY-MM-DD: check phone/prices/hours".
 * NOT added to Damon's to-do list (standing rule: hacked sites are dropped, not handed to him).
 *   sudo -u www-data wp --path=/var/www/golf eval-file scripts/qa/site-health-apply.php /path/report.csv [dry]
 */
$csv = $args[0] ?? '';
$dry = in_array( 'dry', $args, true );
if ( ! is_readable( $csv ) ) {
	WP_CLI::error( 'report CSV?' );
}
$f   = fopen( $csv, 'r' );
$h   = fgetcsv( $f, 0, ',', '"', '\\' );
$bad = (array) get_option( 'dirs_bad_hosts', array() );
$n   = array( 'bad' => 0, 'hosts' => 0, 'flagged' => 0 );
while ( $row = fgetcsv( $f, 0, ',', '"', '\\' ) ) {
	$r = array_combine( $h, $row );
	if ( 'bad' !== $r['verdict'] ) {
		continue;
	}
	$n['bad']++;
	$host = strtolower( preg_replace( '/^www\./i', '', (string) wp_parse_url( $r['website'], PHP_URL_HOST ) ) );
	if ( ! isset( $bad[ $host ] ) ) {
		$n['hosts']++;
	}
	$bad[ $host ] = array( 'reason' => $r['signals'], 'date' => gmdate( 'Y-m-d' ), 'post_id' => (int) $r['post_id'] );
	$flag = 'site-hijacked ' . gmdate( 'Y-m-d' ) . ': website link hidden (' . $r['signals'] . '); check phone' . ( 'True' === $r['phone_from_site'] ? ' (read from that site)' : '' ) . ', prices, hours';
	if ( ! $dry ) {
		update_post_meta( (int) $r['post_id'], '_dirs_review_flag', $flag );
	}
	$n['flagged']++;
	WP_CLI::log( $r['post_id'] . ' ' . $r['slug'] . ' -> ' . $host . ' (' . $r['signals'] . ')' );
}
if ( ! $dry ) {
	update_option( 'dirs_bad_hosts', $bad, false );
	if ( function_exists( 'dirs_flush_cache' ) ) {
		dirs_flush_cache();
	}
}
WP_CLI::success( ( $dry ? '[dry run] ' : '' ) . json_encode( $n ) . ', hosts in list now ' . count( $bad ) );
