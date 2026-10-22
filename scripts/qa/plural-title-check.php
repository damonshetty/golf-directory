<?php
/**
 * 0.3.33 QA (Carp lessons 1 + 5): singular/plural helpers, venue title tiers, and a crawl of sample pages for
 * "1 courses"-style counts. Run: sudo -u www-data HOME=/tmp wp --path=/var/www/golf eval-file scripts/qa/plural-title-check.php
 */
$ok = 0; $bad = 0;
$t = function ( $name, $cond, $info = '' ) use ( &$ok, &$bad ) {
	$cond ? $ok++ : $bad++;
	echo ( $cond ? 'ok   ' : 'FAIL ' ) . $name . ( $info ? ' :: ' . $info : '' ) . "\n";
};
$t( 'miles 1', '1 mile' === dirs_miles_n( 1 ) );
$t( 'miles 1.0', '1.0 mile' === dirs_miles_n( '1.0' ) );
$t( 'miles 2', '2 miles' === dirs_miles_n( 2 ) );
$t( 'miles 0.5', '0.5 miles' === dirs_miles_n( '0.5' ) );
$t( 'away 1', '1 mile away' === dirs_miles_away( 1.0 ) );
$t( 'plural course', '1 course' === '1 ' . dirs_plural( 1, 'course' ) && '3 courses' === '3 ' . dirs_plural( 3, 'course' ) );
$t( 'count_noun 1', 1 === preg_match( '/^1 [a-z ]+$/', dirs_count_noun( 1 ) ) && 's' !== substr( dirs_count_noun( 1 ), -1 ), dirs_count_noun( 1 ) );
$t( 'count_noun 2', 's' === substr( dirs_count_noun( 2 ), -1 ), dirs_count_noun( 2 ) );

// Titles: every published venue fits 60 unless it is the bare full name; the name is never cut.
global $wpdb;
$rows = $wpdb->get_results( "SELECT post_id FROM {$wpdb->prefix}geodir_gd_place_detail WHERE post_status='publish'" );
$long = 0; $cut = 0; $tiers = array( 'type' => 0, 'site' => 0, 'head' => 0, 'name' => 0 );
$site = dirs_site_name();
foreach ( $rows as $o ) {
	$r = (array) geodir_get_post_info( $o->post_id );
	$r['post_id'] = (int) $o->post_id;
	$GLOBALS['dirs_title_nocut'] = false;
	$ti   = dirs_venue_title_for( $r );
	$name = html_entity_decode( $r['post_title'], ENT_QUOTES );
	if ( 0 !== strpos( $ti, $name ) ) { $cut++; echo "FAIL name not whole: $ti\n"; }
	if ( mb_strlen( $ti ) > 60 && $ti !== $name ) { $long++; echo "FAIL over 60: $ti\n"; }
	if ( false !== strpos( $ti, ': ' ) && str_ends_with( $ti, ' | ' . $site ) ) { $tiers['type']++; }
	elseif ( str_ends_with( $ti, ' | ' . $site ) ) { $tiers['site']++; }
	elseif ( $ti === $name ) { $tiers['name']++; }
	else { $tiers['head']++; }
	$og = dirs_venue_og_title_for( $r );
	if ( mb_strlen( $og ) < mb_strlen( $ti ) - mb_strlen( ' | ' . $site ) ) { echo "note og shorter: $og\n"; }
}
$t( 'titles: name never cut (' . count( $rows ) . ' venues)', 0 === $cut );
$t( 'titles: <=60 unless bare long name', 0 === $long, json_encode( $tiers ) );

// Crawl: no "1 courses" / "1 miles" style counts on sample pages.
$urls = array( '/', '/places/', '/places/england/kent/', '/places/scotland/', '/places/mid-kent-golf-club/', '/search/?geodir_search=1&stype=gd_place&s=&snear=Gravesend', '/places/category/driving-ranges/', '/places/inverness-crazy-golf/' );
$re = '/(?<![\d.,])1(?:\.0)? (courses|venues|places|miles|results|listings|ranges|driving ranges|clubs|towns|reviews|bays)\b/';
foreach ( $urls as $u ) {
	$b = wp_remote_retrieve_body( wp_remote_get( 'http://localhost:8081' . $u, array( 'timeout' => 60 ) ) );
	$txt = html_entity_decode( wp_strip_all_tags( $b ), ENT_QUOTES );
	$t( 'page ' . $u, '' !== $b && ! preg_match( $re, $txt, $m ), $m[0] ?? '' );
}
echo "\n$ok ok, $bad failed\n";
