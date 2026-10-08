<?php
/**
 * 0.3.7: which landmass a point is on, so "nearby" never crosses the sea (an NI course never lists Welsh or Scottish
 * venues; Isle of Wight, Isle of Man, Orkney, Shetland, the Western Isles, Scilly and the Clyde / Hebridean islands stay
 * apart from the mainland). Islands joined by a bridge or causeway (Anglesey, Skye, Seil, Eriska, Hayling, Walney ...)
 * count as mainland.
 *
 * Rules, in order:
 * 1. Country outside Great Britain (Northern Ireland, Isle of Man, Jersey, Guernsey) = its own group.
 * 2. A whole-island county (config-free list below) = that island group.
 * 3. An island outline (box or polygon of lon/lat points, drawn to stay in the sea between island and mainland) whose
 *    'counties' list includes the row's county (or the row has no county) = that island group. The county guard keeps
 *    Morvern (Highland) off Mull (Argyll and Bute) and Kintyre (Argyll and Bute) off Arran (North Ayrshire).
 * 4. Anything else in England / Scotland / Wales = 'gb'.
 * Checked against the OSM town list (inc/data/uk-towns-osm.php) by scripts/qa/landmass-check.php.
 */
defined( 'ABSPATH' ) || exit;

function dirs_landmass_islands() {
	return array(
		// key => array( label, counties ('' = any), outline: box array( lat_min, lat_max, lon_min, lon_max ) or polygon list of array( lon, lat ) )
		'isle-of-wight'  => array( 'Isle of Wight', array( 'Isle of Wight', 'Hampshire' ), array( array( -1.60, 50.66 ), array( -1.52, 50.71 ), array( -1.42, 50.73 ), array( -1.30, 50.775 ), array( -1.20, 50.75 ), array( -1.10, 50.73 ), array( -1.05, 50.67 ), array( -1.17, 50.57 ), array( -1.30, 50.56 ), array( -1.52, 50.64 ) ) ),
		'isles-of-scilly' => array( 'Isles of Scilly', array( 'Isles of Scilly', 'Cornwall' ), array( 49.85, 50.00, -6.50, -6.20 ) ),
		'isle-of-man'    => array( 'Isle of Man', '', array( 54.03, 54.42, -4.85, -4.30 ) ),
		'orkney'         => array( 'Orkney', array( 'Orkney Islands', 'Orkney' ), array( 58.70, 59.42, -3.45, -2.35 ) ),
		'shetland'       => array( 'Shetland', array( 'Shetland Islands', 'Shetland' ), array( 59.48, 60.90, -2.15, -0.70 ) ),
		'western-isles'  => array( 'Western Isles', array( 'Na h-Eileanan an Iar', 'Na h-Eileanan Siar', 'Western Isles', 'Outer Hebrides', 'Comhairle nan Eilean Siar' ), array( array( -7.75, 56.75 ), array( -7.00, 56.75 ), array( -7.00, 57.75 ), array( -6.10, 57.75 ), array( -6.10, 58.55 ), array( -7.20, 58.55 ), array( -7.20, 57.75 ), array( -7.75, 57.75 ) ) ),
		'arran'          => array( 'Arran', array( 'North Ayrshire' ), array( 55.40, 55.725, -5.42, -5.03 ) ),
		'cumbrae'        => array( 'Great Cumbrae', array( 'North Ayrshire' ), array( 55.735, 55.81, -4.96, -4.895 ) ),
		'bute'           => array( 'Bute', array( 'Argyll and Bute' ), array( 55.72, 55.915, -5.19, -5.00 ) ),
		'gigha'          => array( 'Gigha', array( 'Argyll and Bute' ), array( 55.64, 55.73, -5.78, -5.705 ) ),
		'colonsay'       => array( 'Colonsay', array( 'Argyll and Bute' ), array( 55.98, 56.12, -6.30, -6.10 ) ),
		'iona'           => array( 'Iona', array( 'Argyll and Bute' ), array( 56.30, 56.36, -6.45, -6.38 ) ),
		'coll'           => array( 'Coll', array( 'Argyll and Bute' ), array( 56.57, 56.72, -6.70, -6.40 ) ),
		'tiree'          => array( 'Tiree', array( 'Argyll and Bute' ), array( 56.42, 56.56, -7.00, -6.70 ) ),
		'islay-jura'     => array( 'Islay and Jura', array( 'Argyll and Bute' ), array( array( -6.60, 55.57 ), array( -6.00, 55.57 ), array( -5.88, 55.80 ), array( -5.80, 55.95 ), array( -5.72, 56.08 ), array( -5.66, 56.16 ), array( -5.85, 56.16 ), array( -6.05, 55.98 ), array( -6.60, 55.90 ) ) ),
		'mull'           => array( 'Mull', array( 'Argyll and Bute' ), array( array( -6.45, 56.27 ), array( -5.80, 56.27 ), array( -5.75, 56.36 ), array( -5.62, 56.42 ), array( -5.62, 56.70 ), array( -6.45, 56.70 ) ) ),
	);
}

/** Ray-casting point-in-polygon; $poly = list of array( lon, lat ). */
function dirs_landmass_in_poly( $lat, $lon, $poly ) {
	$in = false;
	$n  = count( $poly );
	for ( $i = 0, $j = $n - 1; $i < $n; $j = $i++ ) {
		list( $xi, $yi ) = $poly[ $i ];
		list( $xj, $yj ) = $poly[ $j ];
		if ( ( $yi > $lat ) !== ( $yj > $lat ) && $lon < ( $xj - $xi ) * ( $lat - $yi ) / ( ( $yj - $yi ) ?: 1e-12 ) + $xi ) {
			$in = ! $in;
		}
	}
	return $in;
}

/** Counties that are a whole island group (lower case => key). */
function dirs_landmass_whole_counties() {
	return array(
		'isle of wight'             => 'isle-of-wight',
		'isles of scilly'           => 'isles-of-scilly',
		'orkney islands'            => 'orkney',
		'orkney'                    => 'orkney',
		'shetland islands'          => 'shetland',
		'shetland'                  => 'shetland',
		'na h-eileanan an iar'      => 'western-isles',
		'na h-eileanan siar'        => 'western-isles',
		'western isles'             => 'western-isles',
		'outer hebrides'            => 'western-isles',
		'comhairle nan eilean siar' => 'western-isles',
	);
}

/** Landmass key for a point: 'gb', an island key from dirs_landmass_islands(), or the slug of a non-GB country. */
function dirs_landmass( $lat, $lon, $county = '', $country = '' ) {
	$country = trim( (string) $country );
	$county  = strtolower( trim( (string) $county ) );
	if ( '' !== $country && ! in_array( strtolower( $country ), array( 'england', 'scotland', 'wales' ), true ) ) {
		return sanitize_title( $country );
	}
	$whole = dirs_landmass_whole_counties();
	if ( isset( $whole[ $county ] ) ) {
		return $whole[ $county ];
	}
	$lat = (float) $lat;
	$lon = (float) $lon;
	foreach ( dirs_landmass_islands() as $key => $isl ) {
		list( , $counties, $shape ) = $isl;
		if ( is_array( $counties ) && '' !== $county && ! in_array( $county, array_map( 'strtolower', $counties ), true ) ) {
			continue;
		}
		$hit = is_array( $shape[0] )
			? dirs_landmass_in_poly( $lat, $lon, $shape )
			: ( $lat >= $shape[0] && $lat <= $shape[1] && $lon >= $shape[2] && $lon <= $shape[3] );
		if ( $hit ) {
			return $key;
		}
	}
	return 'gb';
}

/** Landmass of a listing row (latitude / longitude / county or region / country). */
function dirs_row_landmass( $r ) {
	return dirs_landmass( $r['latitude'] ?? 0, $r['longitude'] ?? 0, (string) ( $r['county'] ?? ( $r['region'] ?? '' ) ), (string) ( $r['country'] ?? '' ) );
}
