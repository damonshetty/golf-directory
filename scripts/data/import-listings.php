<?php
/**
 * Import the fact-checked listings from an import snapshot (scripts/data/import-snapshot.py) into the LOCAL test site.
 *   sudo -u www-data wp --path=$WP_PATH eval-file scripts/data/import-listings.php /workspace/golf/import/snapshot-X/venues.jsonl
 *   sudo -u www-data wp --path=$WP_PATH eval-file scripts/data/import-listings.php delete     # remove every imported listing
 * Refuses on production. Back up first (scripts/db/backup.sh). One listing per venue (club): categories from the venue
 * type (+ links when links_wording is set), kinds synced from the facts (dirs_kinds_sync), Location Manager places from
 * city / region / country on save. Listings stay unreviewed (_dirs_owner_reviewed unset), so they are noindex.
 * Booking links go to option dirs_preview_booking_vetted (read by the theme, config booking.vetted_option). Every post gets meta
 * _dirs_import = snapshot name, so 'delete' removes exactly these (never "(TEST)" fixtures, never anything else).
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
	$ids = $wpdb->get_col( "SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_dirs_import'" );
	foreach ( $ids as $id ) {
		wp_delete_post( (int) $id, true );
		$wpdb->delete( $det, array( 'post_id' => $id ) );
		$wpdb->delete( $wpdb->prefix . 'geodir_attachments', array( 'post_id' => $id ) );
	}
	delete_option( 'dirs_preview_booking_vetted' );
	$flush();
	echo 'Deleted ' . count( $ids ) . " imported listings (run search-test-courses.php delete afterwards to drop unused location rows).\n";
	return;
}
$file = '';
foreach ( $args as $a ) {
	if ( '.jsonl' === substr( $a, -6 ) ) {
		$file = $a;
	}
}
if ( ! $file || ! is_readable( $file ) ) {
	echo "Usage: ... import-listings.php /path/venues.jsonl\n";
	return;
}
$snap  = basename( dirname( $file ) );
$terms = array();
foreach ( get_terms( array( 'taxonomy' => $pt . 'category', 'hide_empty' => false ) ) as $t ) {
	$terms[ $t->slug ] = (int) $t->term_id;
}
// Region = the county the theme's place list uses (ceremonial county in England, principal area in Wales, council area
// in Scotland, county in NI), so county pages, town search and "More in <county>" line up. The master's county is
// often the council area (Barnet, Leeds, "Gwynedd - Gwynedd"): each (country, master county) takes the county most of
// its venues' nearest same-country towns lie in (inc/data/uk-towns-osm.php). A single venue keeps its own vote.
$lines  = file( $file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES );
$towns  = is_readable( DIRS_DIR . '/inc/data/uk-towns-osm.php' ) ? ( include DIRS_DIR . '/inc/data/uk-towns-osm.php' ) : array();
$tp     = array();
foreach ( (array) ( $towns['p'] ?? array() ) as $t ) {
	$tp[ $t[3] ][] = $t;
}
$vote   = array();
$own    = array();
foreach ( $lines as $i => $line ) {
	$v = json_decode( $line, true );
	if ( ! is_array( $v ) || empty( $tp[ $v['nation'] ] ) ) {
		continue;
	}
	$best = null;
	$bd   = INF;
	$cl   = cos( deg2rad( (float) $v['lat'] ) );
	foreach ( $tp[ $v['nation'] ] as $t ) {
		$d = ( $t[4] - $v['lat'] ) ** 2 + ( ( $t[5] - $v['lon'] ) * $cl ) ** 2;
		if ( $d < $bd ) {
			$bd   = $d;
			$best = $t[2];
		}
	}
	$k = $v['nation'] . '|' . $v['region'];
	$vote[ $k ][ $best ] = ( $vote[ $k ][ $best ] ?? 0 ) + 1;
	$own[ $i ] = $best;
}
// Static council area -> county map (England: ceremonial county; Scotland: council area as spelt in the place list).
$cmap = array();
foreach ( array(
	'Greater London'      => 'Barking and Dagenham|Barnet|Bexley|Brent|Bromley|Camden|Croydon|Ealing|Enfield|Greenwich|Hackney|Hammersmith and Fulham|Haringey|Harrow|Havering|Hillingdon|Hounslow|Islington|Kensington and Chelsea|Kingston upon Thames|Lambeth|Lewisham|Merton|Newham|Redbridge|Richmond upon Thames|Southwark|Sutton|Tower Hamlets|Waltham Forest|Wandsworth|Westminster|City of London|City of Westminster',
	'South Yorkshire'     => 'Barnsley|Doncaster|Rotherham|Sheffield',
	'West Yorkshire'      => 'Bradford|Calderdale|Kirklees|Leeds|Wakefield',
	'Greater Manchester'  => 'Bolton|Bury|Manchester|Oldham|Rochdale|Salford|Stockport|Tameside|Trafford|Wigan',
	'Merseyside'          => 'Knowsley|Liverpool|Sefton|St. Helens|St Helens|Wirral',
	'Tyne and Wear'       => 'Gateshead|Newcastle upon Tyne|North Tyneside|South Tyneside|Sunderland',
	'West Midlands'       => 'Birmingham|Coventry|Dudley|Sandwell|Solihull|Walsall|City of Wolverhampton|Wolverhampton',
	'Somerset'            => 'Bath and North East Somerset|North Somerset',
	'Gloucestershire'     => 'South Gloucestershire',
	'Bristol'             => 'City of Bristol',
	'Bedfordshire'        => 'Bedford|Central Bedfordshire|Luton',
	'Lancashire'          => 'Blackburn with Darwen|Blackpool',
	'Dorset'              => 'Bournemouth, Christchurch and Poole',
	'Berkshire'           => 'Bracknell Forest|West Berkshire|Windsor and Maidenhead|Wokingham|Reading|Slough',
	'Cheshire'            => 'Cheshire East|Cheshire West and Chester|Halton|Warrington',
	'Derbyshire'          => 'City of Derby',
	'East Riding of Yorkshire' => 'City of Kingston upon Hull',
	'Leicestershire'      => 'City of Leicester',
	'Nottinghamshire'     => 'City of Nottingham',
	'Cambridgeshire'      => 'City of Peterborough',
	'Devon'               => 'City of Plymouth|Torbay',
	'Hampshire'           => 'City of Portsmouth|City of Southampton',
	'Staffordshire'       => 'City of Stoke-on-Trent',
	'Herefordshire'       => 'County of Herefordshire',
	'Cumbria'             => 'Cumberland|Westmorland and Furness',
	'County Durham'       => 'Darlington|Hartlepool|Stockton-on-Tees',
	'North Yorkshire'     => 'Middlesbrough|Redcar and Cleveland|York',
	'Kent'                => 'Medway',
	'Buckinghamshire'     => 'Milton Keynes',
	'Lincolnshire'        => 'North East Lincolnshire|North Lincolnshire',
	'Northamptonshire'    => 'North Northamptonshire|West Northamptonshire',
	'Essex'               => 'Southend-on-Sea|Thurrock',
	'Wiltshire'           => 'Swindon',
	'Shropshire'          => 'Telford and Wrekin',
	'East Sussex'         => 'The City of Brighton and Hove|Brighton and Hove',
	'Aberdeen City'       => 'Aberdeen',
	'Glasgow City'        => 'Glasgow',
	'Dundee City'         => 'Dundee',
	'Na h-Eileanan Siar'  => 'Na h-Eileanan an Iar',
	'County Antrim'       => 'Antrim',
	'County Armagh'       => 'Armagh',
	'County Down'         => 'Down',
	'County Fermanagh'    => 'Fermanagh',
	'County Tyrone'       => 'Tyrone',
	'County Derry / Londonderry' => 'Londonderry|Derry|County Londonderry',
) as $to => $froms ) {
	foreach ( explode( '|', $froms ) as $f ) {
		$cmap[ strtolower( $f ) ] = $to;
	}
}
$known = array();
foreach ( (array) ( $towns['p'] ?? array() ) as $t ) {
	$known[ $t[3] ][ strtolower( $t[2] ) ] = $t[2];
}
$region_of = function ( $i, $v ) use ( $vote, $own, $cmap, $known ) {
	$r = (string) $v['region'];
	if ( 'Wales' === $v['nation'] && false !== strpos( $r, ' - ' ) ) {
		$r = preg_replace( '/^the\s+/i', '', trim( substr( $r, strrpos( $r, ' - ' ) + 3 ) ) ); // "Bro Morgannwg - the Vale of Glamorgan"
	}
	$r = $cmap[ strtolower( $r ) ] ?? $r;
	if ( empty( $known[ $v['nation'] ] ) || isset( $known[ $v['nation'] ][ strtolower( $r ) ] ) ) {
		return $known[ $v['nation'] ][ strtolower( $r ) ] ?? $r;
	}
	// not a county of this country in the place list (e.g. a border venue): the nearest same-country town's county
	return $own[ $i ] ?? $r;
};
$cols    = array_flip( $wpdb->get_col( "SHOW COLUMNS FROM $det" ) );
$vetted  = (array) get_option( 'dirs_preview_booking_vetted', array() );
$n       = array( 'ok' => 0, 'exists' => 0, 'err' => 0, 'fixed' => 0 );
$done    = array_flip( $wpdb->get_col( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s", '_dirs_club_id' ) ) );
wp_defer_term_counting( true );
foreach ( $lines as $i => $line ) {
	$v = json_decode( $line, true );
	if ( ! is_array( $v ) ) {
		continue;
	}
	$v['region'] = $region_of( $i, $v );
	$v['fields']['county'] = $v['region'];
	// The page prints street, town, county and postcode: drop those (and the nation) from the end of the street line so
	// they are not shown twice ("Rock, Wadebridge, Cornwall" + Cornwall; "36 Golf Links Road, Newcastle, Co Down").
	$drop = array();
	foreach ( array( $v['city'], $v['region'], $v['nation'], $v['zip'], preg_replace( '/^County /', '', $v['region'] ) ) as $x ) {
		$x = strtolower( trim( (string) $x ) );
		if ( '' !== $x ) {
			$drop[ $x ] = 1;
			$drop[ 'co ' . $x ] = 1;
			$drop[ 'co. ' . $x ] = 1;
			$drop[ 'county ' . $x ] = 1;
		}
	}
	$parts = array_map( 'trim', explode( ',', (string) $v['street'] ) );
	// 0.3.31: a street that is only the town ("Isle of Jura" with the town Isle of Jura) is dropped too.
	while ( $parts && ( isset( $drop[ strtolower( end( $parts ) ) ] ) || '' === end( $parts ) ) ) {
		array_pop( $parts );
	}
	$v['street'] = implode( ', ', $parts );
	if ( isset( $done[ $v['club_id'] ] ) ) {
		++$n['exists'];
		continue;
	}
	$cats = array();
	foreach ( (array) $v['cats'] as $s ) {
		if ( isset( $terms[ $s ] ) ) {
			$cats[] = $terms[ $s ];
		}
	}
	$f   = (array) $v['fields'];
	$arr = array_merge( array(
		'post_type'        => $pt,
		'post_status'      => 'publish',
		'post_title'       => wp_strip_all_tags( $v['title'] ),
		'post_content'     => '',
		'post_category'    => $cats,
		'tax_input'        => array( $pt . 'category' => $cats ),
		'default_category' => $cats[0] ?? 0,
		'street'           => $v['street'],
		'city'             => $v['city'],
		'region'           => $v['region'],
		'country'          => $v['nation'],
		'zip'              => $v['zip'],
		'latitude'         => $v['lat'],
		'longitude'        => $v['lon'],
	), $f );
	$id = wp_insert_post( wp_slash( $arr ), true );
	if ( is_wp_error( $id ) || ! $id ) {
		++$n['err'];
		echo 'ERR ' . $v['club_id'] . ' ' . $v['title'] . ': ' . ( is_wp_error( $id ) ? $id->get_error_message() : 'no id' ) . "\n";
		continue;
	}
	wp_set_object_terms( $id, $cats, $pt . 'category' );
	update_post_meta( $id, '_dirs_import', $snap );
	update_post_meta( $id, '_dirs_club_id', $v['club_id'] );
	update_post_meta( $id, '_dirs_master_ids', implode( ',', (array) $v['master_ids'] ) );
	// GeoDirectory sanitises some values on save (multiselect options, text lengths): store the checked value as is.
	$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $det WHERE post_id = %d", $id ), ARRAY_A );
	$set = array();
	foreach ( $f as $k => $val ) {
		if ( isset( $cols[ $k ] ) && $row && 'county' !== $k && (string) $row[ $k ] !== (string) $val && ( 'holes' === $k || '' === (string) $row[ $k ] ) ) {
			$set[ $k ] = $val;
		}
	}
	if ( $set ) {
		$wpdb->update( $det, $set, array( 'post_id' => $id ) );
		++$n['fixed'];
	}
	if ( function_exists( 'dirs_kinds_sync' ) ) {
		dirs_kinds_sync( $id );
	}
	if ( ! empty( $f['booking_url'] ) ) {
		$vetted[ $id ] = $f['booking_url'];
	}
	$done[ $v['club_id'] ] = 1;
	++$n['ok'];
	if ( 0 === $n['ok'] % 100 ) {
		echo "... {$n['ok']}\n";
		update_option( 'dirs_preview_booking_vetted', $vetted, false );
		wp_cache_flush();
	}
}
wp_defer_term_counting( false );
update_option( 'dirs_preview_booking_vetted', $vetted, false );
$flush();
printf( "Imported %d, already there %d, errors %d, values restored after save %d, booking links %d (snapshot %s)\n", $n['ok'], $n['exists'], $n['err'], $n['fixed'], count( $vetted ), $snap );
