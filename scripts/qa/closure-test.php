<?php
/**
 * 0.3.9: closure rule test (config closures.* + dirs_venue_closures / dirs_closure_info).
 * Run: sudo -u www-data wp --path=$WP_PATH eval-file scripts/qa/closure-test.php
 * Part 1: synthetic sentences (price notes / opening hours / description) => expected scope ('' = not a closure).
 * Part 2: the real venues that were wrongly hidden must be open and out of dirs_closed_ids().
 */
$cases = array(
	// timed / recurring: not closures (Fakenham, Kyles of Bute, Henlow wording)
	array( 'price_notes', 'Course closed on racedays (one or two a month in the racing season).', '' ),
	array( 'price_notes', 'course closed for competitions Wed 10am-2pm (Apr-mid Sep) and Sun 9:30am-1:30pm (Apr-mid Oct).', '' ),
	array( 'price_notes', 'Course closed Sundays 8am-11.30am for member competitions.', '' ),
	array( 'open_hours', 'Monday to Sunday 8:45am - 8pm (closed Sundays 8am-11.30am)', '' ),
	array( 'price_notes', 'Course closed on Saturday mornings for club competitions.', '' ),
	array( 'price_notes', 'Course closed until 10am on Tuesdays.', 'full' ), // not in the schedule list: still counted (safe side)
	// part of the venue closed: partial (Solent Meads wording)
	array( 'price_notes', '9-hole Fun Course closed until further notice.', 'partial' ),
	array( 'price_notes', 'The back nine closed for drainage work.', 'partial' ),
	array( 'post_content', 'The par 3 course is closed.', 'partial' ),
	// real closures: still full
	array( 'post_content', 'The course is permanently closed.', 'full' ),
	array( 'post_content', 'The club has permanently closed.', 'full' ),
	array( 'price_notes', 'Course closed until further notice.', 'full' ),
	array( 'post_content', 'Course closed for the winter.', 'full' ),
	array( 'post_content', 'The course is closed for the season.', 'full' ),
	array( 'price_notes', 'Course closed on Sundays until further notice.', 'full' ), // a schedule word + "until further notice" = closed
	array( 'post_content', 'Course closed.', 'full' ),
	// no closure words
	array( 'price_notes', 'Clubhouse closed Mondays.', '' ),
	array( 'price_notes', 'Green fees from £30 weekdays.', '' ),
);
$bad = $ok = 0;
foreach ( $cases as $i => $c ) {
	$r = array( 'post_id' => 0, 'post_content' => '', dirs_field( 'price_notes' ) => '', dirs_field( 'open_hours' ) => '' );
	$k = 'post_content' === $c[0] ? 'post_content' : dirs_field( $c[0] );
	$r[ $k ] = $c[1];
	$ci  = dirs_closure_info( $r );
	$got = $ci ? $ci['scope'] : '';
	if ( $got === $c[2] ) {
		++$ok;
	} else {
		++$bad;
		echo "FAIL case $i: '{$c[1]}' expected '" . $c[2] . "' got '$got'\n";
	}
}
// Part 2: real listings
global $wpdb;
$shut = array_flip( dirs_closed_ids() );
foreach ( array( 'Fakenham Golf Club', 'Solent Meads Golf Centre', 'Kyles of Bute Golf Club', 'Henlow Golf Club' ) as $name ) {
	$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'gd_place' AND post_status = 'publish' AND post_title = %s", $name ) );
	if ( ! $id ) {
		echo "SKIP $name (not on this site)\n";
		continue;
	}
	$row = $wpdb->get_row( $wpdb->prepare( 'SELECT d.*, p.post_content FROM ' . dirs_table() . " d JOIN {$wpdb->posts} p ON p.ID = d.post_id WHERE d.post_id = %d", $id ), ARRAY_A );
	$ci  = dirs_closure_info( $row );
	if ( isset( $shut[ $id ] ) || ( $ci && 'full' === $ci['scope'] ) ) {
		++$bad;
		echo "FAIL $name ($id) is hidden as closed\n";
	} else {
		++$ok;
	}
}
printf( "closure-test: %d ok, %d failed; closed listings on site: %d\n", $ok, $bad, count( $shut ) );
