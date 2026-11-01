<?php
/**
 * 0.3.56 Sitemap and booking-link check (MR brief feature 4). REPORT ONLY. Pair with scripts/qa/title-sitemap-audit.py
 * (status / canonical / title per sitemap URL) and scripts/qa/linkcheck.py (internal + outbound crawl). No routine.
 *   wp eval-file scripts/qa/sitemap-booking-check.php [OUT.csv] [seed]
 * 1. Exactly one sitemap index (/wp-sitemap.xml; /sitemap.xml and /sitemap_index.xml must not be a second one).
 * 2. Venue URLs in the sitemap = published venues the site lets be indexed (dirs_ix_* rules via the sitemap filter
 *    itself are not re-implemented: the expected number is published gd_place minus those the theme marks noindex).
 * 3. Every stored booking_url: flagged when its host is not an approved booking host (config booking.hosts) nor the
 *    club's own domain, or it is not on the vetted list (such links are never shown; the report says which and why).
 */
global $wpdb;
$out = $args[0] ?? '/workspace/golf/research/sitemap-booking-check.csv';
$get = function ( $u ) { $r = wp_remote_get( $u, array( 'timeout' => 30, 'redirection' => 0 ) ); return array( (int) wp_remote_retrieve_response_code( $r ), (string) wp_remote_retrieve_body( $r ), (string) wp_remote_retrieve_header( $r, 'location' ) ); };
list( $c, $idx ) = $get( home_url( '/wp-sitemap.xml' ) );
preg_match_all( '#<loc>([^<]+)</loc>#', $idx, $m );
$urls = array(); $venue = 0;
foreach ( $m[1] as $sm ) {
	list( , $b ) = $get( $sm ); preg_match_all( '#<loc>([^<]+)</loc>#', $b, $mm );
	$urls = array_merge( $urls, $mm[1] );
	if ( false !== strpos( $sm, 'posts-gd_place' ) ) { $venue += count( $mm[1] ); }
}
$alt = array();
foreach ( array( '/sitemap.xml', '/sitemap_index.xml' ) as $p ) { list( $ac, $ab, $al ) = $get( home_url( $p ) ); $alt[] = $p . ' ' . $ac . ( $al ? ' -> ' . $al : '' ) . ( 200 === $ac && false !== strpos( $ab, '<sitemapindex' ) ? ' SECOND INDEX' : '' ); }
$pub = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'gd_place' AND post_status = 'publish'" );
$noix = 0;
if ( function_exists( 'dirs_venue_noindex' ) ) {
	foreach ( $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'gd_place' AND post_status = 'publish'" ) as $id ) { $noix += dirs_venue_noindex( (int) $id ) ? 1 : 0; }
}
printf( "sitemap index %d, %d sub-sitemaps, %d URLs (%d unique); venues in sitemap %d, published venues %d%s\n", $c, count( $m[1] ), count( $urls ), count( array_unique( $urls ) ), $venue, $pub, function_exists( 'dirs_venue_noindex' ) ? ", theme-noindexed $noix, expected " . ( $pub - $noix ) : '' );
echo 'other sitemap paths: ' . implode( ' | ', $alt ) . "\n";
// booking links
$rows = $wpdb->get_results( 'SELECT d.*, p.post_title FROM ' . dirs_table() . " d JOIN {$wpdb->posts} p ON p.ID = d.post_id WHERE p.post_status = 'publish' AND d.booking_url <> ''", ARRAY_A );
if ( in_array( 'seed', $args, true ) ) { // made-up row (never stored) to prove the host flag fires
	$rows[] = array( 'post_id' => -1, 'post_title' => 'SEED unapproved host', 'booking_url' => 'https://tee-times.not-approved.example/book', 'website' => 'https://www.example-club.co.uk/' );
}
$vet = function_exists( 'dirs_booking_vetted' ) ? dirs_booking_vetted() : array();
$f = fopen( $out, 'w' ); fputcsv( $f, array( 'post_id', 'name', 'problem', 'booking_url', 'website' ), ',', '"', '\\' );
$n = array( 'stored' => count( $rows ), 'shown' => 0, 'host_not_approved' => 0, 'not_vetted' => 0, 'bad_format' => 0 );
foreach ( $rows as $r ) {
	$u = (string) $r['booking_url']; $p = array();
	if ( ! dirs_url_ok( $u ) ) { $p[] = 'bad_format'; }
	elseif ( ! dirs_booking_host_ok( $u, (string) $r['website'] ) ) { $p[] = 'host_not_approved'; }
	if ( ! isset( $vet[ (int) $r['post_id'] ] ) || $vet[ (int) $r['post_id'] ] !== $u ) { $p[] = 'not_vetted'; }
	foreach ( $p as $x ) { $n[ $x ]++; }
	if ( $r['post_id'] > 0 && '' !== dirs_booking_url( $r ) ) { $n['shown']++; }
	if ( $p ) { fputcsv( $f, array( $r['post_id'], html_entity_decode( $r['post_title'], ENT_QUOTES ), implode( ' ', $p ), $u, $r['website'] ), ',', '"', '\\' ); }
}
fclose( $f );
echo 'booking links: ' . http_build_query( $n, '', ', ' ) . " | report $out\n";
