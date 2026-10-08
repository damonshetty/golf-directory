<?php
/**
 * 0.3.4: writes theme/dir-starter-child/inc/data/uk-towns-osm.php from the JSON made by build-uk-towns.py, with search keys
 * made by the theme's own normaliser (dirs_fz_tokens), so they always match what the site does with typed text.
 *   sudo -u www-data wp --path=/var/www/golf eval-file scripts/data/build-uk-towns.php /path/towns.json OUT.php "snapshot note"
 */
$args = isset( $args ) ? (array) $args : array();
list( $in, $out ) = array( $args[0] ?? '', $args[1] ?? '' );
$note = $args[2] ?? gmdate( 'j M Y' );
if ( ! is_readable( $in ) || '' === $out ) {
	WP_CLI::error( 'usage: build-uk-towns.php towns.json out.php [note]' );
}
$rows = json_decode( file_get_contents( $in ), true );
$rank = array( 'city' => 4, 'town' => 3, 'village' => 2 );
$norm = function ( $s ) { return implode( ' ', dirs_fz_tokens( $s, true ) ); };
$p    = array();
$k    = array();
$c    = array();
foreach ( $rows as $r ) {
	list( $name, $place, $county, $country, $lat, $lon, $al ) = $r;
	$i   = count( $p );
	$p[] = array( $name, $rank[ $place ], $county, $country, (float) $lat, (float) $lon );
	foreach ( array_unique( array_merge( array( $name ), (array) $al ) ) as $nm ) {
		$n = $norm( $nm );
		if ( '' !== $n && ! in_array( $i, $k[ $n ] ?? array(), true ) ) {
			$k[ $n ][] = $i;
		}
	}
	$cn = $norm( $county );
	if ( '' !== $cn && ! isset( $c[ $cn ] ) ) {
		$c[ $cn ] = array( $county, $country );
	}
}
ksort( $k );
ksort( $c );
$php  = "<?php\n/**\n * UK cities, towns and villages for the 'near' place search (0.3.4, inc/near.php). Generated: do not edit by hand.\n";
$php .= " * Source: OpenStreetMap place nodes (place=city|town|village), via the Overpass API, " . $note . ". County = the ceremonial\n";
$php .= " * county (England), principal area (Wales), council area (Scotland) or county (Northern Ireland) the node lies in.\n";
$php .= " * Contains data © OpenStreetMap contributors, ODbL 1.0 (https://www.openstreetmap.org/copyright). Credit it on the site\n";
$php .= " * (directory-config.php 'credits'). Any table derived from this file and published must stay under the ODbL.\n";
$php .= " * Rebuild: scripts/data/overpass-uk-places.sh, build-uk-towns.py, build-uk-towns.php (see DATA-LICENCES.md).\n";
$php .= " * p: rows array( name, rank 4 city / 3 town / 2 village, county, country, lat, lon ); k: search key => row numbers\n";
$php .= " * (names and Welsh / Gaelic names); c: county search key => array( county, country ).\n */\ndefined( 'ABSPATH' ) || exit;\n";
$q    = function ( $s ) { return "'" . str_replace( array( '\\', "'" ), array( '\\\\', "\\'" ), $s ) . "'"; };
$php .= "return array(\n'p' => array(\n";
foreach ( $p as $r ) {
	$php .= 'array(' . $q( $r[0] ) . ',' . $r[1] . ',' . $q( $r[2] ) . ',' . $q( $r[3] ) . ',' . $r[4] . ',' . $r[5] . "),\n";
}
$php .= "),\n'k' => array(\n";
foreach ( $k as $n => $ids ) {
	$php .= $q( $n ) . '=>array(' . implode( ',', $ids ) . "),\n";
}
$php .= "),\n'c' => array(\n";
foreach ( $c as $n => $v ) {
	$php .= $q( $n ) . '=>array(' . $q( $v[0] ) . ',' . $q( $v[1] ) . "),\n";
}
$php .= "),\n);\n";
file_put_contents( $out, $php );
WP_CLI::success( sprintf( '%d places, %d keys, %d counties -> %s (%s KB)', count( $p ), count( $k ), count( $c ), $out, round( filesize( $out ) / 1024 ) ) );
