<?php
/**
 * 0.3.71: launch-switch QA on the local test site (localhost:8083).
 *
 * Run: /workspace/golf/stack/wp eval-file /workspace/golf/repo/scripts/qa/launch-switches-check.php
 *
 * Checks the committed launch defaults: weather off (no dead UI), maps.mode is
 * osm-test locally, brand set to UK Golf Map, index gate off, blog_public=0,
 * report-a-change still an admin-only queue. Then fetches a few pages.
 */
defined( 'ABSPATH' ) || exit;

$fails = 0;
$base  = 'http://localhost:8083';
$ck    = function ( $ok, $msg ) use ( &$fails ) {
	echo ( $ok ? 'PASS ' : 'FAIL ' ), $msg, "\n";
	$fails += $ok ? 0 : 1;
};

$ck( false === (bool) dirs_cfg( 'weather.enabled', true ), 'weather.enabled is false' );
$ck( '' === (string) dirs_cfg( 'weather.fallback', 'x' ), 'weather.fallback is empty (no Met Office link box)' );
$ck( 'osm-test' === dirs_maps_mode(), 'maps.mode is osm-test on the test site (dirs_maps_mode=' . dirs_maps_mode() . ')' );
$ck( dirs_maps_on(), 'maps are on locally (osm-test)' );
$ck( '' === dirs_maps_stadia_key(), 'no Stadia key is committed or defined on the test site' );
$ck( false === (bool) dirs_cfg( 'seo.index_gate.enabled', true ), 'seo.index_gate.enabled is false' );
$ck( '0' === (string) get_option( 'blog_public' ), 'blog_public=0 (Discourage search engines is on)' );
// 0.3.75: brand is now set (UK Golf Map, Damon's rebrand) - check the values instead of the old TBC placeholders.
$ck( dirs_brand_is_set( 'name' ) && 'UK Golf Map' === dirs_brand_name(), 'brand.name is UK Golf Map' );
$ck( dirs_brand_is_set( 'contact' ), 'brand.contact is set' );
$ck( dirs_brand_is_set( 'privacy' ), 'brand.privacy is set' );
$ck( dirs_brand_is_set( 'signoff' ), 'brand.signoff is set' );
$ck( dirs_brand_is_set( 'domain' ) && 'ukgolfmap.co.uk' === dirs_brand( 'domain', '' ), 'brand.domain is ukgolfmap.co.uk' );
$ck( 'UK Golf Map' === dirs_supply_name(), 'supply name reads from brand' );
$ck( false === strpos( dirs_brand( 'privacy', '' ), 'TBC' ), 'privacy helper returns real wording, not the placeholder' );

$fetch = function ( $path ) use ( $base ) {
	$url = $base . $path;
	$res = wp_remote_get( $url, array( 'timeout' => 60, 'redirection' => 3, 'headers' => array( 'User-Agent' => 'dirs-qa-launch-switches' ) ) );
	if ( is_wp_error( $res ) ) {
		return array( 0, '', $url );
	}
	return array( (int) wp_remote_retrieve_response_code( $res ), (string) wp_remote_retrieve_body( $res ), $url );
};

// Home: 200, no weather box, map present in osm-test (test default), no TBC brand text.
list( $code, $html, $url ) = $fetch( '/' );
$ck( 200 === $code, "home $url is $code" );
$ck( false === strpos( $html, 'ds-wx' ) && false === strpos( $html, 'data-ds="weather-link"' ), 'home has no weather box or placeholder' );
$ck( false !== strpos( $html, 'data-ds-map' ) || false !== strpos( $html, 'ds-map' ), 'home still has a map in osm-test mode' );
$ck( false !== strpos( $html, 'body' ) && false === strpos( $html, 'class="ds-nomap' ) && false === strpos( $html, ' ds-nomap' ), 'home body is not ds-nomap in osm-test mode' );

// A listing: no weather UI. Map + address + directions should still be present (osm-test).
$venue = $GLOBALS['wpdb']->get_row( "SELECT p.post_name, d.latitude, d.longitude, d.street, d.city FROM " . dirs_join( true ) . " WHERE d.last_checked IS NOT NULL AND d.last_checked <> '' AND p.post_title NOT LIKE '%(TEST)%' AND d.latitude IS NOT NULL AND d.latitude <> 0 LIMIT 1", ARRAY_A ); // phpcs:ignore
$ck( (bool) $venue, 'found a checked listing with a pin to fetch' );
if ( $venue ) {
	list( $code, $html, $url ) = $fetch( '/golf/' . $venue['post_name'] . '/' );
	$ck( 200 === $code, "listing $url is $code" );
	$ck( false === strpos( $html, 'ds-wx' ) && false === strpos( $html, 'Weather this week' ) && false === strpos( $html, 'data-ds="weather-link"' ) && false === strpos( $html, 'ds-wx-ph' ), 'listing has no weather box, link or placeholder' );
	$ck( false !== strpos( $html, 'data-ds-vmap' ), 'listing still has a map canvas in osm-test mode' );
	$ck( false !== strpos( $html, 'Directions' ), 'listing still has a Directions link' );
}

// Trip planner: no weather UI.
list( $code, $html, $url ) = $fetch( '/trip-planner/' );
$ck( 200 === $code, "trip planner $url is $code" );
$ck( false === stripos( $html, 'ds-wx' ) && false === stripos( $html, 'Weather this week' ) && false === stripos( $html, 'Met Office forecast' ), 'trip planner has no weather UI' );

// Hidden-mode unit check: temporarily filter config in this process only (never written, never left on).
$filter = function ( $c ) {
	$c['maps']['mode'] = 'hidden';
	return $c;
};
add_filter( 'dirs_config', $filter, 99 );
dirs_config( true );
$ck( 'hidden' === dirs_maps_mode() && ! dirs_maps_on(), 'maps.mode=hidden turns maps off (process-only override)' );
remove_filter( 'dirs_config', $filter, 99 );
dirs_config( true );
$ck( 'osm-test' === dirs_maps_mode() && dirs_maps_on(), 'maps mode restores to osm-test after the override is removed' );

echo $fails ? "FAIL $fails launch-switch checks\n" : "PASS all launch-switch checks\n";
exit( $fails ? 1 : 0 );
