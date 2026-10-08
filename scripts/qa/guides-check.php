<?php
/**
 * 0.3.4: checks of the guide templates (config guides.templates, inc/guides.php). Run with the TEST data and
 * scripts/qa/guides-test.php loaded (it switches on the template preview):
 *   sudo -u www-data wp --path=$WP_PATH eval-file scripts/qa/guides-check.php
 * Prints PASS / FAIL lines and a total; nothing is written.
 */
$fails = 0;
$ck    = function ( $ok, $msg ) use ( &$fails ) {
	echo ( $ok ? 'PASS ' : 'FAIL ' ), $msg, "\n";
	$fails += $ok ? 0 : 1;
};
$ck( false === (bool) dirs_cfg( 'guides.live', false ), 'config guides.live is false (template guides unpublished until real data)' );
$ck( (bool) get_option( 'dirs_guides_preview' ), 'template preview is on for this test (guides-test.php)' );
$ck( 5 === (int) dirs_cfg( 'guides.min', 0 ), 'guides.min is 5' );
$tpl = (array) dirs_cfg( 'guides.templates', array() );
foreach ( array( 'visitors', 'payplay', 'twilight', 'under30', 'links', 'golfnear', 'rangenear', 'crazynear' ) as $k ) {
	$ck( isset( $tpl[ $k ] ), "template $k exists" );
}
$all  = dirs_guides_all();
$cnt  = array();
foreach ( $all as $slug => $d ) {
	$cnt[ $d['tpl'] ?? '-' ] = ( $cnt[ $d['tpl'] ?? '-' ] ?? 0 ) + 1;
	if ( preg_match( '/\bbest\b/i', (string) $d['title'] ) ) {
		$ck( false, "no 'best' in titles: $slug" );
	}
	if ( ! empty( $d['tpl'] ) && ! empty( $d['near'] ) ) {
		if ( 25.0 !== (float) $d['near'][2] || 15 !== (int) $d['limit'] ) {
			$ck( false, "city guide $slug: 25 miles, nearest 15" );
		}
	}
}
$ck( ! isset( $all['test-best-links'] ), "a title with 'best' is refused" );
$cities = (array) dirs_cfg( 'guides.cities', array() );
$ck( count( dirs_guide_areas( 'city' ) ) === count( $cities ), 'every big city has a town centre (' . count( dirs_guide_areas( 'city' ) ) . ' of ' . count( $cities ) . ')' );
foreach ( array( 'golfnear', 'rangenear', 'crazynear' ) as $k ) {
	$ck( ( $cnt[ $k ] ?? 0 ) === count( $cities ), "$k: one guide per big city (" . ( $cnt[ $k ] ?? 0 ) . ')' );
}
$ck( ( $cnt['links'] ?? 0 ) === count( dirs_countries() ), 'links: one guide per nation' );
$nc = count( dirs_guide_areas( 'county' ) );
foreach ( array( 'visitors', 'payplay', 'twilight', 'under30' ) as $k ) {
	$ck( ( $cnt[ $k ] ?? 0 ) === $nc, "$k: one guide per county with 5+ listings ($nc)" );
}
$ck( isset( $all['golf-courses-near-london'], $all['driving-ranges-near-birmingham'], $all['crazy-golf-near-brighton'], $all['links-golf-courses-scotland'] ), 'expected template slugs exist' );
$lv = array_filter( array_keys( dirs_guides_live_list() ), function ( $s ) use ( $all ) { return ! empty( $all[ $s ]['tpl'] ); } );
$ck( ! $lv, 'no template guide is live with the TEST data (fewer than 5 qualifying): ' . implode( ', ', $lv ) );
// the 'links' rule must also require the club's own word
$ck( 'links' === ( $tpl['links']['claim'] ?? '' ), 'links guides need the club to say links' );
// 0.3.5: links guides publish only from links_wording; name matches are on the review list
$rv = array_map( function ( $r ) { return $r[1]; }, dirs_guide_claim_review() );
$ck( in_array( 'Rhosneigr Links Golf Club (TEST)', $rv, true ) && ! in_array( 'Harlech Links Golf Club (TEST)', $rv, true ), 'links review list: name-only match listed, club-worded one not (' . implode( ', ', $rv ) . ')' );
$lw = array_map( function ( $r ) { return $r['post_title']; }, dirs_guide_rows( array( 'title' => 'x', 'args' => array( 'type' => 'links' ), 'claim' => 'links' ) ) );
$ck( array( 'Harlech Links Golf Club (TEST)' ) === $lw, 'links rule counts only clubs with links_wording (' . implode( ', ', $lw ) . ')' );
// London centre is a real OSM place node, not a listing pin
$ln = $all['golf-courses-near-london']['near'] ?? array( 0, 0 );
$ck( abs( $ln[0] - 51.507 ) < 0.05 && abs( $ln[1] + 0.128 ) < 0.08, 'London centre ' . round( $ln[0], 4 ) . ', ' . round( $ln[1], 4 ) );
echo count( $all ), ' guide definitions; ', $fails ? "$fails FAILED\n" : "all passed\n";
