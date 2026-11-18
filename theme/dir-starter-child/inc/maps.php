<?php
/**
 * 0.3.71 map tiles: osm-test (local), stadia (paid key in wp-config), or hidden (no canvases;
 * listing pages still show the address and a directions link).
 */
defined( 'ABSPATH' ) || exit;

/** One of osm-test, stadia, hidden. Stadia without a key becomes hidden. */
function dirs_maps_mode() {
	$m = strtolower( trim( (string) dirs_cfg( 'maps.mode', 'osm-test' ) ) );
	if ( ! in_array( $m, array( 'osm-test', 'stadia', 'hidden' ), true ) ) {
		$m = 'osm-test';
	}
	if ( 'stadia' === $m && '' === dirs_maps_stadia_key() && ! dirs_cfg( 'maps.stadia_domain_auth', false ) ) {
		return 'hidden';
	}
	return $m;
}

function dirs_maps_on() {
	return 'hidden' !== dirs_maps_mode();
}

/**
 * Stadia API key from wp-config (DIRS_STADIA_KEY) or, as a last resort, config maps.stadia_key.
 * The committed config value must stay empty. Never log or print the key.
 */
function dirs_maps_stadia_key() {
	if ( defined( 'DIRS_STADIA_KEY' ) && is_string( DIRS_STADIA_KEY ) && '' !== DIRS_STADIA_KEY ) {
		return DIRS_STADIA_KEY;
	}
	return trim( (string) dirs_cfg( 'maps.stadia_key', '' ) );
}

/**
 * Tile layer for Leaflet: url, attribution, maxZoom.
 * The Stadia URL may include the key (domain-restricted at their end); it is not written to git.
 */
function dirs_maps_tile() {
	$osm = array(
		'url'     => 'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
		'attr'    => 'Map data &copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap contributors</a>',
		'maxZoom' => 18,
	);
	if ( 'stadia' !== dirs_maps_mode() ) {
		return $osm;
	}
	$key   = dirs_maps_stadia_key();
	$style = preg_replace( '/[^a-z0-9_\-]/i', '', (string) dirs_cfg( 'maps.stadia_style', 'osm_bright' ) );
	$style = $style ? $style : 'osm_bright';
	$url   = 'https://tiles.stadiamaps.com/tiles/' . $style . '/{z}/{x}/{y}{r}.png';
	if ( '' !== $key ) {
		$url = add_query_arg( 'api_key', $key, $url );
	}
	return array(
		'url'     => $url,
		'attr'    => '&copy; <a href="https://stadiamaps.com/">Stadia Maps</a>, &copy; <a href="https://openmaptiles.org/">OpenMapTiles</a>, &copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>',
		'maxZoom' => 20,
	);
}

/** Values for wp_localize_script (DIRS.tileUrl / tileAttr / mapMode). */
function dirs_maps_js() {
	if ( ! dirs_maps_on() ) {
		return array( 'mapMode' => 'hidden', 'tileUrl' => '', 'tileAttr' => '' );
	}
	$t = dirs_maps_tile();
	return array(
		'mapMode' => dirs_maps_mode(),
		'tileUrl' => $t['url'],
		'tileAttr'=> $t['attr'],
	);
}

add_filter( 'body_class', function ( $cl ) {
	if ( ! dirs_maps_on() ) {
		$cl[] = 'ds-nomap';
	}
	return $cl;
} );
