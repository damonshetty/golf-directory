<?php
/**
 * Clearly FAKE sample listings for a throwaway test site (smoke tests, screenshots of the layout). Never run on a real site.
 *   sudo -u www-data wp --path=$WP_PATH eval-file scripts/qa/sample-listings.php           # create
 *   sudo -u www-data wp --path=$WP_PATH eval-file scripts/qa/sample-listings.php delete    # remove them again
 * Names end in "(TEST)", websites use example.com/.invalid, pins sit on town centres (not on any real course).
 */
if ( 'production' === wp_get_environment_type() ) {
	echo "Refusing: WP_ENVIRONMENT_TYPE is production.\n";
	return;
}
$pt = 'gd_place';
if ( in_array( 'delete', $args, true ) ) {
	foreach ( get_posts( array( 'post_type' => $pt, 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'all' ) ) as $p ) {
		if ( false !== strpos( $p->post_title, '(TEST)' ) ) {
			wp_delete_post( $p->ID, true );
			// GeoDirectory can leave the detail row behind when deleting from WP-CLI: remove it too.
			$GLOBALS['wpdb']->delete( $GLOBALS['wpdb']->prefix . 'geodir_' . $pt . '_detail', array( 'post_id' => $p->ID ) );
			echo "Deleted {$p->ID} {$p->post_title}\n";
		}
	}
	return;
}
$cat = function ( $slug ) {
	$t = get_term_by( 'slug', $slug, 'gd_placecategory' );
	return $t ? (int) $t->term_id : 0;
};
$rows = array(
	array( 'Example Parkland Golf Club (TEST)', 'parkland', 'Leeds', 'West Yorkshire', 'England', 'LS1 1AA', 53.7997, -1.5492, array(
		'access_type' => 'visitors_welcome', 'holes' => '18', 'par' => 71, 'yardage' => 6420, 'handicap_certificate' => 'not_required',
		'green_fee_weekday' => 45, 'green_fee_weekend' => 55, 'green_fee_twilight' => 30, 'driving_range' => 'yes', 'buggy_hire' => 'yes',
		'pro_shop' => 'yes', 'bar_food' => 'yes', 'course_names' => "Old Course\nAcademy Nine", 'booking_url' => 'https://example.com/book',
	) ),
	array( 'Sample Links Golf Club (TEST)', 'links', 'Whitby', 'North Yorkshire', 'England', 'YO21 1AA', 54.4858, -0.6206, array(
		'access_type' => 'visitors_some_days', 'holes' => '18', 'par' => 72, 'handicap_certificate' => 'weekends',
		'green_fee_weekday' => 85, 'green_fee_weekend' => 110, 'buggy_hire' => 'yes', 'trolley_hire' => 'yes',
	) ),
	array( 'Demo Pay and Play Golf Centre (TEST)', 'par-3', 'Leeds', 'West Yorkshire', 'England', 'LS2 1AA', 53.8067, -1.5550, array(
		'access_type' => 'pay_and_play', 'holes' => '9', 'par' => 27, 'handicap_certificate' => 'not_required',
		'green_fee_weekday' => 12, 'green_fee_9' => 12, 'green_fee_junior' => 6, 'driving_range' => 'yes', 'club_hire' => 'yes', 'lessons' => 'yes',
	) ),
	array( 'Placeholder Heath Golf Club (TEST)', 'heathland', 'York', 'North Yorkshire', 'England', 'YO1 1AA', 53.9590, -1.0815, array(
		'access_type' => 'members_guests', 'holes' => '9,18', 'course_count' => 2, 'course_names' => 'Heath Course; Short Course',
	) ),
	array( 'Test Moorland Golf Club (TEST)', 'moorland', 'Perth', 'Perth and Kinross', 'Scotland', 'PH1 1AA', 56.3950, -3.4308, array(
		'access_type' => 'visitors_welcome', 'holes' => '18', 'green_fee_weekday' => 40, 'green_fee_weekend' => 50, 'accommodation' => 'yes',
	) ),
);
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
		'post_content'     => 'Sample listing for testing the directory layout. Not a real place.',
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
		'email'            => 'info@example.invalid',
		'phone'            => '01632 960000',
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
	echo "OK  $id $name\n";
}
