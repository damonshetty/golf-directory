<?php
/**
 * 0.3.2: TEST guide definitions for the guide-page template (inc/guides.php), stored in the option dirs_guides_extra so
 * nothing ships in the theme. Run AFTER search-test-courses.php + search-test-venues.php; check with
 * scripts/qa/ai-search-check.py --guide ... --guide-missing ... ; remove with "... guides-test.php delete".
 *   sudo -u www-data wp --path=$WP_PATH eval-file scripts/qa/guides-test.php [delete]
 */
if ( 'production' === wp_get_environment_type() ) {
	echo "Refusing: WP_ENVIRONMENT_TYPE is production.\n";
	return;
}
if ( in_array( 'delete', $args, true ) ) {
	delete_option( 'dirs_guides_extra' );
	echo "Deleted TEST guides.\n";
	return;
}
update_option( 'dirs_guides_extra', array(
	// live: every TEST links course is verified (last_checked + official source)
	'test-links-courses'        => array( 'title' => 'Links courses (TEST guide)', 'args' => array( 'type' => 'links' ), 'min' => 3 ),
	// live: driving ranges within 15 miles of Leeds city centre, cheapest first
	'test-ranges-near-leeds'    => array( 'title' => 'Driving ranges near Leeds (TEST guide)', 'args' => array( 'kind' => array( 'range' ) ), 'near' => array( 53.7997, -1.5492, 15, 'Leeds' ), 'sort' => 'price', 'min' => 2 ),
	// live: twilight fees in Leeds with the date they were read (Aireborough, dated by search-test-venues.php)
	'test-twilight-leeds'       => array( 'title' => 'Cheapest twilight golf in Leeds (TEST guide)', 'args' => array( 'town' => 'Leeds' ), 'sort' => 'fact', 'fact' => 'green_fee_twilight', 'min' => 1 ),
	// not live: only 1 dated twilight fee in the TEST data (Harlech's has no "prices checked" date, so it never counts)
	'test-twilight-golf'        => array( 'title' => 'Cheapest twilight golf (TEST guide)', 'args' => array(), 'sort' => 'fact', 'fact' => 'green_fee_twilight', 'min' => 2 ),
	// not live: fewer qualifying listings than the minimum
	'test-links-courses-wales'  => array( 'title' => 'Links courses in Wales (TEST guide)', 'args' => array( 'type' => 'links', 'nation' => 'wales' ), 'min' => 5 ),
), false );
echo "Saved 5 TEST guides.\n";
