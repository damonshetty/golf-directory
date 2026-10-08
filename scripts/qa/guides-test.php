<?php
/**
 * 0.3.2 / 0.3.4: TEST guide definitions for the guide pages (inc/guides.php), stored in the option dirs_guides_extra so
 * nothing ships in the theme, plus the option dirs_guides_preview so the template guides (config guides.templates) are
 * built for a test run while config guides.live stays false. Run AFTER search-test-courses.php + search-test-venues.php;
 * check with scripts/qa/search-test.py scripts/qa/search-tests-guides-034.csv and ai-search-check.py --guide ...;
 * remove both options with "... guides-test.php delete".
 *   sudo -u www-data wp --path=$WP_PATH eval-file scripts/qa/guides-test.php [delete]
 */
if ( 'production' === wp_get_environment_type() ) {
	echo "Refusing: WP_ENVIRONMENT_TYPE is production.\n";
	return;
}
if ( in_array( 'delete', $args, true ) ) {
	delete_option( 'dirs_guides_extra' );
	delete_option( 'dirs_guides_preview' );
	delete_transient( 'dirs_guides_v1' );
	echo "Deleted TEST guides and the template preview.\n";
	return;
}
update_option( 'dirs_guides_extra', array(
	// live: every TEST links course is verified and priced (last_checked + official source + green fee)
	'test-links-courses'        => array( 'title' => 'Links courses (TEST guide)', 'args' => array( 'type' => 'links' ), 'sort' => 'price', 'min' => 3 ),
	// not live: the Leeds TEST venues only have approximate pins, and near guides use exact pins only
	'test-ranges-near-leeds'    => array( 'title' => 'Driving ranges near Leeds (TEST guide)', 'args' => array( 'kind' => array( 'range' ) ), 'near' => array( 53.7997, -1.5492, 25, 'Leeds' ), 'min' => 1 ),
	// live: Harlech Links has an exact pin (os_access_point); Old Harlech next door has none, so it is left out
	'test-golf-near-harlech'    => array( 'title' => 'Golf courses near Harlech (TEST guide)', 'args' => array( 'kind' => array( 'golf' ) ), 'near' => array( 52.8580, -4.1080, 25, 'Harlech' ), 'min' => 1 ),
	// live: twilight fees in Leeds with the date they were read (Aireborough, dated by search-test-venues.php)
	'test-twilight-leeds'       => array( 'title' => 'Twilight green fees in Leeds (TEST guide)', 'args' => array( 'town' => 'Leeds' ), 'sort' => 'fact', 'fact' => 'green_fee_twilight', 'min' => 1 ),
	// not live: only 1 dated twilight fee in the TEST data (Harlech's has no "prices checked" date, so it never counts)
	'test-twilight-golf'        => array( 'title' => 'Twilight green fees (TEST guide)', 'args' => array(), 'sort' => 'fact', 'fact' => 'green_fee_twilight', 'min' => 2 ),
	// not live: fewer qualifying listings than the minimum
	'test-links-courses-wales'  => array( 'title' => 'Links courses in Wales (TEST guide)', 'args' => array( 'type' => 'links', 'nation' => 'wales' ), 'min' => 5 ),
	// live: Leeds golf; the members-only TEST club (Alwoodley Members) is never in a guide
	'test-golf-leeds'           => array( 'title' => 'Golf in Leeds (TEST guide)', 'args' => array( 'town' => 'Leeds' ), 'sort' => 'price', 'min' => 1 ),
	// refused: "best" in a title
	'test-best-links'           => array( 'title' => 'Best links courses (TEST guide)', 'args' => array( 'type' => 'links' ), 'min' => 1 ),
	// live: the links rule (0.3.5: club wording in links_wording; Harlech only, Rhosneigr's name match is review-only), min 1
	'test-links-claim-wales'    => array( 'title' => 'Links golf courses in Wales (TEST guide)', 'args' => array( 'type' => 'links', 'nation' => 'wales' ), 'claim' => 'links', 'sort' => 'price', 'min' => 1 ),
), false );
update_option( 'dirs_guides_preview', 1, false );
delete_transient( 'dirs_guides_v1' );
echo "Saved 9 TEST guides; template guides previewed.\n";
