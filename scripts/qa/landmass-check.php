<?php
/**
 * 0.3.7: checks dirs_landmass() against known towns in the OSM place list (inc/data/uk-towns-osm.php).
 * Run: sudo -u www-data wp --path=$WP_PATH eval-file scripts/qa/landmass-check.php
 * Each line: island key => towns (name|county) that must be on it; 'gb' = mainland towns that must NOT be on an island.
 */
$want = array(
	'isle-of-wight'  => array( 'Newport|Isle of Wight', 'Ryde|Isle of Wight', 'Cowes|Isle of Wight', 'East Cowes|Isle of Wight', 'Yarmouth|Isle of Wight', 'Totland|Isle of Wight', 'Bembridge|Isle of Wight', 'Ventnor|Isle of Wight' ),
	'arran'          => array( 'Brodick|North Ayrshire', 'Lamlash|North Ayrshire', 'Whiting Bay|North Ayrshire', 'Lochranza|North Ayrshire', 'Blackwaterfoot|North Ayrshire', 'Corrie|North Ayrshire', 'Catacol|North Ayrshire', 'Shiskine|North Ayrshire' ),
	'cumbrae'        => array( 'Millport|North Ayrshire' ),
	'bute'           => array( 'Rothesay|Argyll and Bute', 'Port Bannatyne|Argyll and Bute' ),
	'islay-jura'     => array( 'Bowmore|Argyll and Bute', 'Port Ellen|Argyll and Bute', 'Port Charlotte|Argyll and Bute', 'Portnahaven|Argyll and Bute', 'Port Askaig|Argyll and Bute', 'Craighouse|Argyll and Bute', 'Ballygrant|Argyll and Bute', 'Lagavulin|Argyll and Bute' ),
	'gigha'          => array( 'Ardminish|Argyll and Bute' ),
	'colonsay'       => array( 'Scalasaig|Argyll and Bute' ),
	'iona'           => array( "Baile Mòr|Argyll and Bute" ),
	'coll'           => array( 'Arinagour|Argyll and Bute' ),
	'tiree'          => array( 'Sgairinis|Argyll and Bute', 'Bhalla|Argyll and Bute', 'Crosabol|Argyll and Bute' ),
	'mull'           => array( 'Tobermory|Argyll and Bute', 'Craignure|Argyll and Bute', 'Salen|Argyll and Bute', 'Dervaig|Argyll and Bute', 'Calgary|Argyll and Bute', 'Fionnphort|Argyll and Bute', 'Bunessan|Argyll and Bute', 'Lochdon|Argyll and Bute', 'Lochbuie|Argyll and Bute', 'Pennyghael|Argyll and Bute' ),
	'orkney'         => array( 'Kirkwall|Orkney Islands', 'Stromness|Orkney Islands' ),
	'shetland'       => array( 'Lerwick|Shetland Islands', 'Scalloway|Shetland Islands' ),
	'isles-of-scilly' => array( 'Hugh Town|Cornwall' ),
	'gb'             => array( 'Lymington|Hampshire', 'Milford on Sea|Hampshire', 'Keyhaven|Hampshire', 'Calshot|Hampshire', 'Gosport|Hampshire', 'Portsmouth|Hampshire', 'Largs|North Ayrshire', 'Fairlie|North Ayrshire', 'West Kilbride|North Ayrshire', 'Ardrossan|North Ayrshire', 'Skelmorlie|North Ayrshire', 'Campbeltown|Argyll and Bute', 'Carradale|Argyll and Bute', 'Skipness|Argyll and Bute', 'Tayinloan|Argyll and Bute', 'Glenbarr|Argyll and Bute', 'Machrihanish|Argyll and Bute', 'Tarbert|Argyll and Bute', 'Tayvallich|Argyll and Bute', 'Crinan|Argyll and Bute', 'Kames|Argyll and Bute', 'Tighnabruaich|Argyll and Bute', 'Colintraive|Argyll and Bute', 'Oban|Argyll and Bute', 'Ellenabeich|Argyll and Bute', 'Balvicar|Argyll and Bute', 'Clachan-Seil|Argyll and Bute', 'Inveraray|Argyll and Bute', 'Lochaline|Highland', 'Bonnavoulin|Highland', 'Kilchoan|Highland', 'Strontian|Highland', 'Portree|Highland', 'Broadford|Highland', 'Dunvegan|Highland', 'Thurso|Highland', 'John o\' Groats|Highland', 'Dunnet|Highland', 'Penzance|Cornwall', 'Sennen|Cornwall', 'Holyhead|Isle of Anglesey', 'Beaumaris|Isle of Anglesey', 'Dunoon|Argyll and Bute', 'Innellan|Argyll and Bute' ),
);
$d    = include get_stylesheet_directory() . '/inc/data/uk-towns-osm.php';
$idx  = array();
foreach ( $d['p'] as $r ) {
	$idx[ $r[0] . '|' . $r[2] ][] = $r;
}
$bad = $ok = $miss = 0;
foreach ( $want as $key => $towns ) {
	foreach ( $towns as $t ) {
		if ( empty( $idx[ $t ] ) ) {
			echo "SKIP $t (not in the OSM list)\n";
			++$miss;
			continue;
		}
		foreach ( $idx[ $t ] as $r ) {
			$got = dirs_landmass( $r[4], $r[5], $r[2], $r[3] );
			if ( $got === $key ) {
				++$ok;
			} else {
				++$bad;
				echo "FAIL $t ({$r[4]}, {$r[5]}): want $key, got $got\n";
			}
		}
	}
}
// NI and the Isle of Man are their own groups whatever the coordinates
// The Western Isles are not in the OSM list under English names: fixed points (Stornoway, Tarbert (Harris), Leverburgh,
// Lochmaddy, Balivanich, Lochboisdale, Castlebay), with no county so only the outline decides.
foreach ( array( array( 58.209, -6.389, '', 'Scotland', 'western-isles' ), array( 57.898, -6.80, '', 'Scotland', 'western-isles' ), array( 57.77, -7.03, '', 'Scotland', 'western-isles' ), array( 57.597, -7.162, '', 'Scotland', 'western-isles' ), array( 57.47, -7.38, '', 'Scotland', 'western-isles' ), array( 57.155, -7.31, '', 'Scotland', 'western-isles' ), array( 56.955, -7.487, '', 'Scotland', 'western-isles' ),
	array( 57.42, -6.78, '', 'Scotland', 'gb' ), array( 57.41, -6.59, '', 'Scotland', 'gb' ), array( 58.6, -3.53, '', 'Scotland', 'gb' ),
	array( 55.2, -6.25, 'County Antrim', 'Northern Ireland', 'northern-ireland' ), array( 54.15, -4.48, '', 'Isle of Man', 'isle-of-man' ), array( 54.15, -4.48, '', '', 'isle-of-man' ) ) as $c ) {
	$got = dirs_landmass( $c[0], $c[1], $c[2], $c[3] );
	$got === $c[4] ? ++$ok : ( ++$bad && print( "FAIL {$c[3]} {$c[0]},{$c[1]}: want {$c[4]}, got $got\n" ) );
}
echo "landmass-check: $ok passed, $bad failed, $miss skipped\n";
