<?php
/**
 * 0.2.0: facilities use the merged 'hire' / 'practice' fields; one course has per-course fees and one buggies-with-conditions.
 * Temporary FAKE courses (23) for the search tests (scripts/qa/search-tests-*.csv), spread across all four nations.
 * Local test site only. Names end in "(TEST)", websites are example.com, pins sit on town centres (not on any course).
 *   sudo -u www-data wp --path=$WP_PATH eval-file scripts/qa/search-test-courses.php          # create
 *   sudo -u www-data wp --path=$WP_PATH eval-file scripts/qa/search-test-courses.php delete   # remove them cleanly
 * Delete removes the posts, their GeoDirectory detail rows, and any Location Manager location / SEO / neighbourhood
 * rows that no remaining listing uses (never the default location), then flushes the theme's search caches.
 * Two rows use non-canonical county spellings on purpose ("County Londonderry", "Co. Armagh") to test that saving
 * stores them as "County Derry / Londonderry" and "County Armagh" (inc/location.php dirs_canonical_region()).
 */
if ( 'production' === wp_get_environment_type() ) {
	echo "Refusing: WP_ENVIRONMENT_TYPE is production.\n";
	return;
}
global $wpdb;
$pt  = 'gd_place';
$det = $wpdb->prefix . 'geodir_' . $pt . '_detail';
$flush = function () use ( $wpdb ) {
	foreach ( (array) $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE '\_transient\_dirs\_%' OR option_name LIKE '\_transient\_timeout\_dirs\_%' OR option_name LIKE 'dirs\_sidx%' OR option_name LIKE 'dirs\_search\_%' OR option_name LIKE 'dirs\_club\_%'" ) as $o ) {
		delete_option( $o );
	}
	wp_cache_flush();
	if ( function_exists( 'dirs_club_flush' ) ) {
		dirs_club_flush();
	}
};
if ( in_array( 'delete', $args, true ) ) {
	$n = 0;
	foreach ( get_posts( array( 'post_type' => $pt, 'post_status' => 'any', 'numberposts' => -1 ) ) as $p ) {
		if ( false === strpos( $p->post_title, '(TEST)' ) ) {
			continue;
		}
		wp_delete_post( $p->ID, true );
		$wpdb->delete( $det, array( 'post_id' => $p->ID ) ); // WP-CLI deletes can leave the detail row behind
		$wpdb->delete( $wpdb->prefix . 'geodir_attachments', array( 'post_id' => $p->ID ) );
		$wpdb->delete( $wpdb->prefix . 'geodir_post_review', array( 'post_id' => $p->ID ) );
		echo "Deleted {$p->ID} {$p->post_title}\n";
		++$n;
	}
	// Location Manager rows no listing uses any more (the default location is always kept).
	$lt = $wpdb->prefix . 'geodir_post_locations';
	$gone = (array) $wpdb->get_results( "SELECT l.location_id, l.country, l.region, l.city, l.country_slug, l.region_slug, l.city_slug FROM $lt l WHERE l.is_default = 0 AND NOT EXISTS ( SELECT 1 FROM $det d WHERE d.city = l.city AND d.region = l.region AND d.country = l.country )", ARRAY_A );
	foreach ( $gone as $l ) {
		$wpdb->delete( $lt, array( 'location_id' => $l['location_id'] ) );
		$wpdb->delete( $wpdb->prefix . 'geodir_post_neighbourhood', array( 'hood_location_id' => $l['location_id'] ) );
		echo "Removed location {$l['location_id']} {$l['city']}, {$l['region']}, {$l['country']}\n";
	}
	// 0.3.0: Location Manager's per-place category count cache (filled by page views during the tests): reset the counts
	// (LM's own reset, recomputed on the next view) and drop rows for places that no longer have a location row.
	$tm = $wpdb->prefix . 'geodir_term_meta';
	if ( $wpdb->get_var( "SHOW TABLES LIKE '$tm'" ) === $tm ) {
		$wpdb->query( "UPDATE $tm SET term_count = '', review_count = ''" );
		$tmn = (int) $wpdb->query( "DELETE m FROM $tm m WHERE NOT EXISTS ( SELECT 1 FROM $lt l WHERE l.country_slug = m.country_slug AND ( m.location_type = 'country' OR l.region_slug = m.region_slug ) AND ( m.location_type <> 'city' OR l.city_slug = m.location_name ) )" );
		echo "Location count cache reset ($tmn unused rows removed).\n";
	}
	$seo = $wpdb->prefix . 'geodir_location_seo';
	$wpdb->query( "DELETE s FROM $seo s WHERE NOT EXISTS ( SELECT 1 FROM $lt l WHERE l.country_slug = s.country_slug AND ( s.region_slug = '' OR l.region_slug = s.region_slug ) AND ( s.city_slug = '' OR l.city_slug = s.city_slug ) )" );
	$flush();
	echo "Deleted $n TEST courses, " . count( $gone ) . " location rows.\n";
	return;
}
$cat = function ( $slug ) {
	$t = get_term_by( 'slug', $slug, 'gd_placecategory' );
	return $t ? (int) $t->term_id : 0;
};
// name, category, city, region (as typed), country, zip, lat, lon, fields
$rows = array(
	array( 'Aireborough Parkland Golf Club (TEST)', 'parkland', 'Leeds', 'West Yorkshire', 'England', 'LS1 1UR', 53.7997, -1.5492, array( 'access_type' => 'visitors_welcome', 'holes' => '18', 'par' => 71, 'handicap_certificate' => 'not_required', 'green_fee_weekday' => 45, 'green_fee_weekend' => 55, 'green_fee_twilight' => 30, 'practice' => 'range_bays', 'hire' => 'buggies,trolleys', 'course_names' => "Aireborough Old Course\nWharfemead Academy Nine", 'course_fees' => "Aireborough Old Course | 45 | Summer 2026\nWharfemead Academy Nine | 12" ) ),
	array( 'Kirkstall Pay and Play Golf Centre (TEST)', 'par-3', 'Leeds', 'West Yorkshire', 'England', 'LS5 3AA', 53.8200, -1.6040, array( 'access_type' => 'pay_and_play', 'holes' => '9', 'par' => 27, 'handicap_certificate' => 'not_required', 'green_fee_weekday' => 12, 'green_fee_9' => 12, 'practice' => 'range_bays', 'footgolf' => 'yes', 'hire' => 'clubs' ) ),
	array( 'Sevenoaks Heath Golf Club (TEST)', 'heathland', 'Sevenoaks', 'Kent', 'England', 'TN13 1AA', 51.2724, 0.1909, array( 'access_type' => 'members_guests', 'holes' => '18', 'green_fee_weekday' => 70, 'pin_source' => 'sportni_checked' ) ),
	array( 'Downham Market Golf Club (TEST)', 'parkland', 'Downham Market', 'Norfolk', 'England', 'PE38 9AA', 52.6029, 0.3836, array( 'access_type' => 'visitors_welcome', 'holes' => '18', 'green_fee_weekday' => 35 ) ),
	array( 'Southport Links Golf Club (TEST)', 'links', 'Southport', 'Merseyside', 'England', 'PR8 1AA', 53.6475, -3.0053, array( 'access_type' => 'visitors_some_days', 'holes' => '18', 'handicap_certificate' => 'required', 'green_fee_weekday' => 95, 'green_fee_weekend' => 120 ) ),
	array( 'Cardiff Parkland Golf Club (TEST)', 'parkland', 'Cardiff', 'Cardiff', 'Wales', 'CF10 1AA', 51.4816, -3.1791, array( 'access_type' => 'visitors_welcome', 'holes' => '18', 'green_fee_weekday' => 40, 'practice' => 'range_bays' ) ),
	array( 'Harlech Links Golf Club (TEST)', 'links', 'Harlech', 'Gwynedd', 'Wales', 'LL46 2AA', 52.8590, -4.1090, array( 'access_type' => 'visitors_welcome', 'holes' => '18', 'green_fee_from' => 90, 'green_fee_from_covers' => 'weekday, 18 holes', 'links_wording' => 'championship links course', 'green_fee_weekday' => 90, 'green_fee_twilight' => 50, 'pin_source' => 'os_access_point' ) ),
	array( 'Menai Pay and Play Golf (TEST)', 'parkland', 'Bangor', 'Gwynedd', 'Wales', 'LL57 1AA', 53.2274, -4.1293, array( 'access_type' => 'pay_and_play', 'holes' => '9', 'green_fee_weekday' => 15, 'green_fee_9' => 15 ) ),
	array( 'Rhosneigr Links Golf Club (TEST)', 'links', 'Rhosneigr', 'Isle of Anglesey', 'Wales', 'LL64 5AA', 53.2280, -4.5040, array( 'access_type' => 'visitors_welcome', 'holes' => '18', 'green_fee_weekday' => 45 ) ),
	array( 'St Andrews Test Links (TEST)', 'links', 'St Andrews', 'Fife', 'Scotland', 'KY16 9AA', 56.3398, -2.7967, array( 'access_type' => 'visitors_welcome', 'holes' => '18', 'green_fee_weekday' => 150, 'hire' => 'buggies_conditions', 'hire_notes' => 'Medical certificate needed' ) ),
	array( 'Braid Hills Public Golf (TEST)', 'parkland', 'Edinburgh', 'City of Edinburgh', 'Scotland', 'EH1 1AA', 55.9533, -3.1883, array( 'access_type' => 'pay_and_play', 'holes' => '18', 'green_fee_weekday' => 25 ) ),
	array( 'Nairn Dunbar Test Links (TEST)', 'links', 'Nairn', 'Highland', 'Scotland', 'IV12 4AA', 57.5860, -3.8690, array( 'access_type' => 'visitors_welcome', 'holes' => '18', 'green_fee_weekday' => 80, 'practice' => 'range_bays,practice_ground' ) ),
	// 0.3.6 pins: Royal County Down = sportni_checked (shown, Directions); Belfast Parkland = postcode, Armagh = os_access_point
	// (GB-only source, so unchecked in NI), Enniskillen = osm_approximate: all hidden in NI; Sevenoaks Heath = sportni_checked
	// outside NI = approximate (pin shown, no Directions).
	array( 'Belfast Parkland Golf Club (TEST)', 'parkland', 'Belfast', 'County Antrim', 'Northern Ireland', 'BT1 1AA', 54.5973, -5.9301, array( 'access_type' => 'visitors_welcome', 'holes' => '18', 'green_fee_weekday' => 40 ) ),
	array( 'Royal County Down Test Links (TEST)', 'links', 'Newcastle', 'County Down', 'Northern Ireland', 'BT33 0AA', 54.2167, -5.8833, array( 'access_type' => 'visitors_some_days', 'holes' => '18', 'green_fee_weekday' => 200, 'pin_source' => 'sportni_checked' ) ),
	array( 'Carnalea Golf Club (TEST)', 'parkland', 'Bangor', 'County Down', 'Northern Ireland', 'BT19 1AA', 54.6600, -5.6700, array( 'access_type' => 'visitors_welcome', 'holes' => '18', 'green_fee_weekday' => 35 ) ),
	array( 'Foyle Golf Centre (TEST)', 'par-3', 'Derry/Londonderry', 'County Londonderry', 'Northern Ireland', 'BT48 6AA', 54.9966, -7.3086, array( 'access_type' => 'pay_and_play', 'holes' => '9', 'green_fee_weekday' => 14, 'green_fee_9' => 14, 'practice' => 'range_bays', 'footgolf' => 'yes' ) ),
	array( 'Armagh City Golf Club (TEST)', 'parkland', 'Armagh', 'Co. Armagh', 'Northern Ireland', 'BT61 7AA', 54.3503, -6.6528, array( 'access_type' => 'visitors_welcome', 'holes' => '18', 'green_fee_weekday' => 30, 'pin_source' => 'os_access_point' ) ),
	array( 'Enniskillen Lakeside Golf (TEST)', 'parkland', 'Enniskillen', 'County Fermanagh', 'Northern Ireland', 'BT74 6AA', 54.3438, -7.6315, array( 'access_type' => 'visitors_welcome', 'holes' => '18', 'green_fee_weekday' => 28, 'pin_source' => 'osm_approximate' ) ),
	// 0.1.2: a club named after a town 50+ miles away (town search shows it first); an exact course name holding a town
	// ("Royal Portrush"); two closed courses (left out of browse/filter results and counts, found by name).
	array( 'St Andrews Park Golf Club (TEST)', 'parkland', 'Glasgow', 'Glasgow City', 'Scotland', 'G1 1AA', 55.8609, -4.2514, array( 'access_type' => 'members_guests', 'holes' => '18', 'green_fee_weekday' => 60 ) ),
	array( 'Royal Portrush Test Links (TEST)', 'links', 'Portrush', 'County Antrim', 'Northern Ireland', 'BT56 8AA', 55.2045, -6.6529, array( 'access_type' => 'visitors_some_days', 'holes' => '18', 'green_fee_weekday' => 250 ) ),
	array( 'Wetherby Lane Golf Club (TEST)', 'parkland', 'Leeds', 'West Yorkshire', 'England', 'LS2 7AA', 53.8050, -1.5550, array( 'access_type' => 'visitors_welcome', 'holes' => '9', 'green_fee_weekday' => 20, 'green_fee_9' => 20, 'practice' => 'range_bays', 'course_status' => 'temporarily_closed' ) ),
	array( 'Old Harlech Golf Club (TEST)', 'parkland', 'Harlech', 'Gwynedd', 'Wales', 'LL46 2AB', 52.8600, -4.1100, array( 'access_type' => 'visitors_welcome', 'holes' => '9', 'green_fee_weekday' => 25, 'post_content' => 'Temporary test listing for the search tests. Not a real course. This course is permanently closed.' ) ),
	array( 'Omagh Test Golf Club (TEST)', 'parkland', 'Omagh', 'County Tyrone', 'Northern Ireland', 'BT78 1AA', 54.5977, -7.3100, array( 'access_type' => 'visitors_welcome', 'holes' => '18', 'green_fee_weekday' => 25, 'handicap_certificate' => 'not_required' ) ),
);
// 0.3.7 "islands": extra rows for the nearby-across-the-sea tests (search-tests-nearby-037.csv), loaded on top of the
// usual fixtures with `... search-test-courses.php islands` (so the older sets' counts never change); "delete" removes them.
if ( in_array( 'islands', $args, true ) ) {
	$rows = array(
		array( 'Brodick Test Golf Club (TEST)', 'parkland', 'Brodick', 'North Ayrshire', 'Scotland', 'KA27 8DL', 55.5784, -5.1561, array( 'access_type' => 'visitors_welcome', 'holes' => '18', 'green_fee_weekday' => 40, 'pin_source' => 'official_site' ) ),
		array( 'Largs Test Golf Club (TEST)', 'parkland', 'Largs', 'North Ayrshire', 'Scotland', 'KA30 8EU', 55.7950, -4.8650, array( 'access_type' => 'visitors_welcome', 'holes' => '18', 'green_fee_weekday' => 45, 'pin_source' => 'official_map' ) ),
		array( 'Cowes Test Golf Club (TEST)', 'parkland', 'Cowes', 'Isle of Wight', 'England', 'PO31 8BB', 50.7550, -1.3100, array( 'access_type' => 'visitors_welcome', 'holes' => '9', 'green_fee_weekday' => 20, 'pin_source' => 'owner' ) ),
		array( 'Lymington Test Golf Club (TEST)', 'parkland', 'Lymington', 'Hampshire', 'England', 'SO41 9AA', 50.7600, -1.5500, array( 'access_type' => 'visitors_welcome', 'holes' => '18', 'green_fee_weekday' => 35 ) ),
	);
}
foreach ( $rows as $r ) {
	list( $name, $type, $city, $region, $country, $zip, $lat, $lon, $f ) = $r;
	if ( get_posts( array( 'post_type' => $pt, 'post_status' => 'any', 'title' => $name, 'fields' => 'ids', 'numberposts' => 1 ) ) ) {
		echo "SKIP (exists) $name\n";
		continue;
	}
	$c   = $cat( $type );
	$arr = array_merge( array(
		'post_type'        => $pt,
		'post_status'      => 'publish',
		'post_title'       => $name,
		'post_content'     => 'Temporary test listing for the search tests. Not a real course.',
		'post_category'    => array( $c ),
		'tax_input'        => array( $pt . 'category' => array( $c ) ),
		'default_category' => $c,
		'street'           => '1 Example Street',
		'city'             => $city,
		'region'           => $region,
		'country'          => $country,
		'zip'              => $zip,
		'latitude'         => $lat,
		'longitude'        => $lon,
		'county'           => $region,
		'website'          => 'https://example.com/',
		'last_checked'     => gmdate( 'Y-m-d' ),
		'source_url'       => 'https://example.com/',
		'source_type'      => 'official_site',
		'pin_source'       => 'postcode',
	), $f );
	$id = wp_insert_post( $arr, true );
	if ( is_wp_error( $id ) ) {
		echo "ERR $name: " . $id->get_error_message() . "\n";
		continue;
	}
	wp_set_object_terms( $id, array( $c ), $pt . 'category' );
	if ( function_exists( 'dirs_kinds_sync' ) ) {
		dirs_kinds_sync( $id ); // 0.3.0: venue kinds from the facts (golf; range bays -> driving range; footgolf -> footgolf)
	}
	echo "OK  $id $name\n";
}
$flush();
