<?php
/**
 * 0.3.0: temporary FAKE non-golf venues (12) for the venue-kind tests (scripts/qa/search-tests-kinds-030.csv): driving
 * ranges, par 3 / pitch and putt, footgolf, crazy / mini / adventure golf, one multi-activity golf centre, one members
 * club whose range and academy course are members only (0.3.1) and one closed crazy golf venue. Run AFTER search-test-courses.php (the kind counts in the CSV include those 23 courses).
 * Local test site only. Names end in "(TEST)", websites are example.com, pins sit on town centres.
 *   sudo -u www-data wp --path=$WP_PATH eval-file scripts/qa/search-test-venues.php
 * Remove with search-test-courses.php delete (it deletes every "(TEST)" listing and the location rows they used).
 */
if ( 'production' === wp_get_environment_type() ) {
	echo "Refusing: WP_ENVIRONMENT_TYPE is production.\n";
	return;
}
global $wpdb;
$pt  = 'gd_place';
$cat = function ( $slug ) {
	$t = get_term_by( 'slug', $slug, 'gd_placecategory' );
	return $t ? (int) $t->term_id : 0;
};
$today = gmdate( 'Y-m-d' );
// name, categories (first = default), city, region, country, zip, lat, lon, fields
$rows = array(
	array( 'Leeds Driving Range Centre (TEST)', array( 'driving-ranges' ), 'Leeds', 'West Yorkshire', 'England', 'LS9 8AA', 53.7990, -1.5300, array( 'range_price_from' => 6, 'range_price_unit' => '50 balls', 'prices_checked' => $today, 'open_hours' => 'Mon-Sun 8am-9pm', 'par' => 30, 'dress_code' => 'No football shirts', 'handicap_limit' => 28, 'handicap_certificate' => 'required', 'practice' => 'range_bays', 'course_rating' => '68.0' ) ),
	array( 'Roundhay Pitch and Putt (TEST)', array( 'par-3' ), 'Leeds', 'West Yorkshire', 'England', 'LS8 2AA', 53.8360, -1.4990, array( 'pitch_price_from' => 5, 'pitch_price_unit' => 'per round', 'prices_checked' => $today, 'holes' => '18', 'par' => 54, 'open_hours' => 'Daily 9am-6pm' ) ),
	array( 'Newquay Crazy Golf (TEST)', array( 'crazy-mini-adventure-golf' ), 'Newquay', 'Cornwall', 'England', 'TR7 1AA', 50.4150, -5.0730, array( 'crazy_price_from' => 7.5, 'crazy_price_unit' => 'adult, 18 holes', 'prices_checked' => $today, 'holes' => '18', 'open_hours' => 'Daily 10am-6pm' ) ),
	array( 'Falmouth Mini Golf (TEST)', array( 'crazy-mini-adventure-golf' ), 'Falmouth', 'Cornwall', 'England', 'TR11 3AA', 50.1530, -5.0710, array() ),
	array( 'St Ives Adventure Golf (TEST)', array( 'crazy-mini-adventure-golf' ), 'St Ives', 'Cornwall', 'England', 'TR26 1AA', 50.2110, -5.4800, array( 'crazy_price_from' => 8, 'crazy_price_unit' => 'per game', 'prices_checked' => $today, 'adventure_golf' => 'yes' ) ), // 0.3.1: adventure golf = crazy golf
	array( 'Kent Footgolf Park (TEST)', array( 'footgolf' ), 'Sevenoaks', 'Kent', 'England', 'TN13 2AA', 51.2800, 0.1850, array( 'footgolf' => 'yes', 'footgolf_price_from' => 10, 'footgolf_price_unit' => 'adult, 9 holes', 'prices_checked' => $today ) ),
	array( 'Cardiff Bay Driving Range (TEST)', array( 'driving-ranges' ), 'Cardiff', 'Cardiff', 'Wales', 'CF10 4AA', 51.4640, -3.1650, array( 'range_price_from' => 5, 'range_price_unit' => '40 balls', 'prices_checked' => $today ) ),
	array( 'Glasgow Golf Range (TEST)', array( 'driving-ranges' ), 'Glasgow', 'Glasgow City', 'Scotland', 'G2 1AA', 55.8640, -4.2570, array() ),
	array( 'Belfast Pitch and Putt (TEST)', array( 'par-3' ), 'Belfast', 'County Antrim', 'Northern Ireland', 'BT2 1AA', 54.5950, -5.9280, array( 'pitch_price_from' => 4, 'pitch_price_unit' => 'per round', 'prices_checked' => $today ) ),
	array( 'Harrogate Golf Centre (TEST)', array( 'golf-courses', 'parkland', 'driving-ranges', 'footgolf' ), 'Harrogate', 'North Yorkshire', 'England', 'HG1 1AA', 53.9920, -1.5410, array( 'access_type' => 'pay_and_play', 'holes' => '18', 'par' => 70, 'dress_code' => 'Smart casual', 'green_fee_from' => 35, 'price_season' => 'Summer 2026', 'range_price_from' => 4, 'range_price_unit' => '30 balls', 'footgolf_price_from' => 9, 'footgolf_price_unit' => 'per game', 'prices_checked' => $today, 'practice' => 'range_bays', 'footgolf' => 'yes', 'course_rating' => '70.1 (white)', 'slope_rating' => '125 (white)', 'society_deals' => 'Society packages from £30 per person in 2026' ) ),
	// 0.3.1: members-only range and academy course: listed as a golf club, never under Driving ranges or Par 3 (no kind_sync).
	array( 'Alwoodley Members Golf Club (TEST)', array( 'parkland' ), 'Leeds', 'West Yorkshire', 'England', 'LS17 8AA', 53.8680, -1.5370, array( 'access_type' => 'members_guests', 'holes' => '18', 'practice' => 'range_members', 'par3_course' => 'members' ) ),
	array( 'Skegness Crazy Golf (TEST)', array( 'crazy-mini-adventure-golf' ), 'Skegness', 'Lincolnshire', 'England', 'PE25 1AA', 53.1440, 0.3370, array( 'crazy_price_from' => 6, 'crazy_price_unit' => 'per game', 'course_status' => 'permanently_closed' ) ),
);
foreach ( $rows as $r ) {
	list( $name, $cats, $city, $region, $country, $zip, $lat, $lon, $f ) = $r;
	if ( get_posts( array( 'post_type' => $pt, 'post_status' => 'any', 'title' => $name, 'fields' => 'ids', 'numberposts' => 1 ) ) ) {
		echo "SKIP (exists) $name\n";
		continue;
	}
	$ids = array_values( array_filter( array_map( $cat, $cats ) ) );
	$arr = array_merge( array(
		'post_type'        => $pt,
		'post_status'      => 'publish',
		'post_title'       => $name,
		'post_content'     => 'Temporary test listing for the venue-kind tests. Not a real venue.',
		'post_category'    => $ids,
		'tax_input'        => array( $pt . 'category' => $ids ),
		'default_category' => $ids[0],
		'street'           => '1 Example Street',
		'city'             => $city,
		'region'           => $region,
		'country'          => $country,
		'zip'              => $zip,
		'latitude'         => $lat,
		'longitude'        => $lon,
		'county'           => $region,
		'website'          => 'https://example.com/',
		'last_checked'     => $today,
		'source_url'       => 'https://example.com/',
		'source_type'      => 'official_site',
		'pin_source'       => 'postcode',
	), $f );
	$id = wp_insert_post( $arr, true );
	if ( is_wp_error( $id ) ) {
		echo "ERR $name: " . $id->get_error_message() . "\n";
		continue;
	}
	wp_set_object_terms( $id, $ids, $pt . 'category' );
	$wpdb->update( $wpdb->prefix . 'geodir_gd_place_detail', array( 'post_category' => ',' . implode( ',', $ids ) . ',', 'default_category' => $ids[0] ), array( 'post_id' => $id ) );
	if ( function_exists( 'dirs_kinds_sync' ) ) {
		dirs_kinds_sync( $id );
	}
	echo "OK  $id $name\n";
}
// 0.3.2: date the green fees of the Leeds TEST courses so the Leeds questions and answers can quote "the lowest visitor
// green fee" (only answered when the cheapest fee there has the date it was read).
foreach ( array( 'Aireborough Parkland Golf Club (TEST)', 'Kirkstall Pay and Play Golf Centre (TEST)', 'Wetherby Lane Golf Club (TEST)' ) as $dn ) {
	$wl = get_posts( array( 'post_type' => $pt, 'post_status' => 'any', 'title' => $dn, 'fields' => 'ids', 'numberposts' => 1 ) );
	if ( $wl ) {
		$wpdb->update( $wpdb->prefix . 'geodir_gd_place_detail', array( 'prices_checked' => $today, 'price_season' => '2026 season' ), array( 'post_id' => (int) $wl[0] ) );
	}
}
// 0.3.3: ratings print without a sentence full stop ("71.2", not "71.2."); opening hours keep their line breaks.
$ab = get_posts( array( 'post_type' => $pt, 'post_status' => 'any', 'title' => 'Aireborough Parkland Golf Club (TEST)', 'fields' => 'ids', 'numberposts' => 1 ) );
if ( $ab ) {
	$wpdb->update( $wpdb->prefix . 'geodir_gd_place_detail', array( 'course_rating' => '71.2', 'slope_rating' => '132', 'open_hours' => "Mon-Fri 8am-6pm\nSat-Sun 7am-6pm" ), array( 'post_id' => (int) $ab[0] ) );
}
foreach ( (array) $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE '\_transient\_dirs\_%' OR option_name LIKE '\_transient\_timeout\_dirs\_%' OR option_name LIKE 'dirs\_sidx%' OR option_name LIKE 'dirs\_search\_%' OR option_name LIKE 'dirs\_club\_%'" ) as $o ) {
	delete_option( $o );
}
wp_cache_flush();
