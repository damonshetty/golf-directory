<?php
/**
 * Location Manager hub pages (/location/{country}/{county or council area}/[{town}/]) for England, Wales, Scotland and
 * Northern Ireland (1.5.55 NATIONS; England only before).
 * Replaces the Blockstrap GD location pattern with ds-row listings + clustered map.
 */
defined( 'ABSPATH' ) || exit;

/** True on GeoDirectory Location Manager location pages. */
function dirs_is_location_hub() {
	return ! is_admin() && function_exists( 'geodir_is_page' ) && geodir_is_page( 'location' );
}

/**
 * Current LM location as a structured array (or null).
 *
 * @return array{country:string,region:string,city:string,country_slug:string,region_slug:string,city_slug:string,label:string,places_url:string,type:string}|null
 */
function dirs_location_ctx() {
	static $ctx = null;
	static $done = false;
	if ( $done ) {
		return $ctx;
	}
	$done = true;
	$ctx = null;
	if ( ! dirs_is_location_hub() ) {
		return null;
	}
	global $geodirectory;
	$l = isset( $geodirectory->location ) ? $geodirectory->location : null;
	if ( ! $l ) {
		return null;
	}
	if ( empty( $l->region ) ) {
		// Country level (/location/england/): hub listing every county.
		$country = trim( (string) ( $l->country ?? '' ) );
		if ( '' === $country && ! empty( $l->country_slug ) ) {
			$country = ucwords( str_replace( '-', ' ', (string) $l->country_slug ) );
		}
		if ( '' === $country ) {
			return null;
		}
		$ctx = array(
			'country'      => $country,
			'region'       => '',
			'city'         => '',
			'country_slug' => (string) ( $l->country_slug ?? sanitize_title( $country ) ),
			'region_slug'  => '',
			'city_slug'    => '',
			'label'        => $country,
			'places_url'   => home_url( user_trailingslashit( 'places/' . ( $l->country_slug ?? sanitize_title( $country ) ) ) ),
			'type'         => 'country',
		);
		return $ctx;
	}
	$city   = trim( (string) ( $l->city ?? '' ) );
	$region = trim( (string) $l->region );
	$label  = '' !== $city ? $city : $region;
	$type   = '' !== $city ? 'city' : 'region';
	$cslug  = (string) ( $l->country_slug ?? 'england' );
	$places = '' !== $city
		? home_url( user_trailingslashit( 'places/' . $cslug . '/' . $l->region_slug . '/' . $l->city_slug ) )
		: home_url( user_trailingslashit( 'places/' . $cslug . '/' . $l->region_slug ) );
	$cname  = trim( (string) ( $l->country ?? '' ) );
	if ( '' === $cname ) {
		$cname = dirs_countries()[ $cslug ] ?? 'England';
	}
	$ctx = array(
		'country'      => $cname,
		'region'       => $region,
		'city'         => $city,
		'country_slug' => $cslug,
		'region_slug'  => (string) ( $l->region_slug ?? sanitize_title( $region ) ),
		'city_slug'    => (string) ( $l->city_slug ?? '' ),
		'label'        => $label,
		'places_url'   => $places,
		'type'         => $type,
	);
	return $ctx;
}

/** LM location from global when on listing/category archives (for breadcrumbs / titles). */
function dirs_lm_place_from_global() {
	global $geodirectory;
	$l = isset( $geodirectory->location ) ? $geodirectory->location : null;
	if ( ! $l ) {
		return null;
	}
	$city   = trim( (string) ( $l->city ?? '' ) );
	$region = trim( (string) ( $l->region ?? '' ) );
	if ( '' === $region && '' === $city ) {
		// 1.5.55: country level (/places/wales/) names the nation.
		$cn = trim( (string) ( $l->country ?? '' ) );
		if ( '' === $cn && ! empty( $l->country_slug ) ) {
			$cn = dirs_countries()[ (string) $l->country_slug ] ?? '';
		}
		if ( '' === $cn ) {
			return null;
		}
		return array( 'region' => '', 'city' => '', 'region_slug' => '', 'city_slug' => '', 'label' => $cn, 'type' => 'country', 'country' => $cn );
	}
	return array(
		'country'     => trim( (string) ( $l->country ?? '' ) ),
		'region'      => $region,
		'city'        => $city,
		'region_slug' => (string) ( $l->region_slug ?? sanitize_title( $region ) ),
		'city_slug'   => (string) ( $l->city_slug ?? '' ),
		'label'       => '' !== $city ? $city : $region,
		'type'        => '' !== $city ? 'city' : 'region',
	);
}

/** Published venue IDs for the current location hub (ordered by title). */
function dirs_location_venue_ids( $loc ) {
	global $wpdb;
	$t = dirs_table();
	if ( 'city' === $loc['type'] && '' !== $loc['city'] ) {
		return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare(
			"SELECT d.post_id FROM {$t} d JOIN {$wpdb->posts} p ON p.ID = d.post_id
			 WHERE d.post_status = 'publish' AND p.post_status = 'publish'" . dirs_open_sql( 'd' ) . " AND d.country = %s AND d.region = %s AND d.city = %s
			 ORDER BY p.post_title ASC",
			$loc['country'],
			$loc['region'],
			$loc['city']
		) ) );
	}
	if ( 'country' === $loc['type'] ) {
		return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare(
			"SELECT d.post_id FROM {$t} d JOIN {$wpdb->posts} p ON p.ID = d.post_id
			 WHERE d.post_status = 'publish' AND p.post_status = 'publish'" . dirs_open_sql( 'd' ) . " AND d.country = %s
			 ORDER BY p.post_title ASC",
			$loc['country']
		) ) );
	}
	return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare(
		"SELECT d.post_id FROM {$t} d JOIN {$wpdb->posts} p ON p.ID = d.post_id
		 WHERE d.post_status = 'publish' AND p.post_status = 'publish'" . dirs_open_sql( 'd' ) . " AND d.country = %s AND d.region = %s
		 ORDER BY p.post_title ASC",
		$loc['country'],
		$loc['region']
	) ) );
}

/**
 * Non-zero category counts for venues in this location.
 *
 * @return array<int,array{term:WP_Term,count:int,url:string}>
 */
function dirs_location_category_counts( $loc, $ids ) {
	if ( ! $ids ) {
		return array();
	}
	global $wpdb;
	$t    = dirs_table();
	$rows = $wpdb->get_col( 'SELECT post_category FROM ' . $t . ' WHERE post_id IN (' . implode( ',', array_map( 'intval', $ids ) ) . ')' );
	$raw  = array();
	foreach ( $rows as $csv ) {
		foreach ( array_filter( array_map( 'intval', explode( ',', (string) $csv ) ) ) as $tid ) {
			$raw[ $tid ] = ( $raw[ $tid ] ?? 0 ) + 1;
		}
	}
	if ( ! $raw ) {
		return array();
	}
	$terms = get_terms( array(
		'taxonomy'   => 'gd_placecategory',
		'hide_empty' => false,
		'include'    => array_keys( $raw ),
	) );
	if ( is_wp_error( $terms ) || ! $terms ) {
		return array();
	}
	$out = array();
	foreach ( $terms as $term ) {
		$n = (int) ( $raw[ (int) $term->term_id ] ?? 0 );
		if ( $n < 1 ) {
			continue;
		}
		$path = 'country' === $loc['type']
			? 'places/category/' . $term->slug . '/' . $loc['country_slug'] . '/'
			: 'places/category/' . $term->slug . '/' . $loc['country_slug'] . '/' . $loc['region_slug'] . '/';
		if ( 'city' === $loc['type'] && '' !== $loc['city_slug'] ) {
			$path .= $loc['city_slug'] . '/';
		}
		$out[] = array(
			'term'  => $term,
			'count' => $n,
			'url'   => home_url( user_trailingslashit( $path ) ),
		);
	}
	usort( $out, function ( $a, $b ) {
		return $b['count'] <=> $a['count'];
	} );
	return $out;
}

/**
 * 0.3.0: the place's tiles in two rows: what there is to play ("Driving ranges in Leeds: 3 driving ranges"), then the
 * golf course types (parkland, links...). Each tile opens the category page for this place.
 */
function dirs_location_types_html( $cats, $label ) {
	$kt = array();
	$tt = array();
	foreach ( $cats as $c ) {
		$k = dirs_term_kind( $c['term'] );
		$x = '' !== $k ? dirs_kind( $k ) : null;
		$n = (int) $c['count'];
		// 0.3.34 (indexing lesson #4): a place x type page under places.tag_place_min is thin (noindex): plain tile, no link.
		$lnk = $n >= (int) dirs_cfg( 'places.tag_place_min', 5 );
		$tile = sprintf(
			$lnk ? '<a class="ds-loctype%s" href="%s">%s<span class="ds-loctype-n">%s</span><span class="ds-loctype-m">in %s</span><span class="ds-loctype-c">%s</span></a>' : '<span class="ds-loctype ds-loctype-nl%s"%s>%s<span class="ds-loctype-n">%s</span><span class="ds-loctype-m">in %s</span><span class="ds-loctype-c">%s</span></span>',
			$x ? ' kd ti-k-' . esc_attr( $k ) : '',
			$lnk ? esc_url( $c['url'] ) : '',
			$x ? '<span class="ds-loctype-i" aria-hidden="true">' . dirs_icon( (string) $x['icon'] ) . '</span>' : '',
			esc_html( html_entity_decode( $c['term']->name, ENT_QUOTES ) ),
			esc_html( $label ),
			esc_html( $x ? number_format_i18n( $n ) . ' ' . ( 1 === $n ? $x['one'] : $x['many'] ) : dirs_course_count( $n ) ) // 1.5.45: "7 courses" (0.3.1: types are golf courses)
		);
		if ( $x ) {
			$kt[ (int) ( $x['rank'] ?? 99 ) * 1000 + count( $kt ) ] = $tile;
		} else {
			$tt[] = $tile;
		}
	}
	ksort( $kt );
	$h = '';
	if ( $kt ) {
		$h .= '<section class="ds-loc-types ds-loc-kinds" aria-labelledby="ds-loc-kinds-h"><h2 id="ds-loc-kinds-h">What’s here in ' . esc_html( $label ) . '</h2><div class="ds-loctypes">' . implode( '', $kt ) . '</div></section>';
	}
	if ( $tt ) {
		$h .= '<section class="ds-loc-types" aria-labelledby="ds-loc-types-h"><h2 id="ds-loc-types-h">' . esc_html( $kt ? 'Golf course types in ' : 'Browse by type in ' ) . esc_html( $label ) . '</h2><div class="ds-loctypes">' . implode( '', $tt ) . '</div></section>';
	}
	return $h;
}

/**
 * Counties (LM regions) with published venue counts, for the country hub.
 *
 * @return array<int,array{name:string,count:int,url:string}>
 */
function dirs_location_counties( $loc ) {
	global $wpdb;
	$t    = dirs_table();
	$rows = $wpdb->get_results( $wpdb->prepare(
		"SELECT d.region AS name, COUNT(*) AS n FROM {$t} d JOIN {$wpdb->posts} p ON p.ID = d.post_id
		 WHERE d.post_status = 'publish' AND p.post_status = 'publish'" . dirs_open_sql( 'd' ) . " AND d.country = %s AND d.region <> ''
		 GROUP BY d.region ORDER BY d.region ASC",
		$loc['country']
	), ARRAY_A );
	$out = array();
	foreach ( (array) $rows as $r ) {
		$out[] = array(
			'name'  => (string) $r['name'],
			'count' => (int) $r['n'],
			'url'   => dirs_county_url( (string) $r['name'], $loc['country'] ),
		);
	}
	return $out;
}

/** Canonical URL of a location hub. */
function dirs_location_canonical( $loc ) {
	if ( 'country' === $loc['type'] ) {
		return home_url( user_trailingslashit( 'location/' . $loc['country_slug'] ) ); // country hub: own content, self-canonical
	}
	// 0.3.34 (indexing lessons #2/#7/#9): every county / town link goes to the /places/ copy (the canonical one), and a
	// town that is the whole of its same-name county (Cardiff in Cardiff) links straight to the county.
	if ( '' !== (string) $loc['city_slug'] ) {
		$tw = function_exists( 'dirs_ix_town_is_county' ) ? dirs_ix_town_is_county( $loc['country_slug'], $loc['region_slug'], $loc['city_slug'] ) : '';
		return '' !== $tw ? $tw : dirs_ix_places_url( $loc['country_slug'] . '/' . $loc['region_slug'] . '/' . $loc['city_slug'] );
	}
	return dirs_ix_places_url( $loc['country_slug'] . '/' . $loc['region_slug'] );
}

/**
 * 0.3.26 (Carp lesson, its 1.6.6 ukfd_ix_location_twin): the canonical a hub PRINTS. County and town hubs
 * (/location/<c>/<r>/[<t>/]) duplicate the /places/<c>/<r>/[<t>/] list, so they point there (the URL in the sitemap);
 * the country hub (/location/<c>/, a county index with its own content) stays self-canonical. ?pg=2+ hub pages print
 * none (noindex, follow). Hub links and pagination keep using dirs_location_canonical().
 */
function dirs_location_seo_canonical( $loc ) {
	if ( ! empty( $_GET['pg'] ) && (int) $_GET['pg'] > 1 ) { // phpcs:ignore
		return '';
	}
	if ( 'city' === $loc['type'] && function_exists( 'dirs_ix_town_is_county' ) ) {
		$cr = dirs_ix_town_is_county( $loc['country_slug'], $loc['region_slug'], $loc['city_slug'] );
		if ( '' !== $cr ) {
			return $cr; // the town is the whole county (Cardiff in Cardiff): one URL
		}
	}
	return 'country' === $loc['type'] ? dirs_location_canonical( $loc ) : (string) $loc['places_url'];
}

function dirs_location_title( $loc, $total ) {
	return sprintf( (string) dirs_cfg( 'copy.place_title', '%s' ), $loc['label'] ) . ' | ' . dirs_site_name();
}

function dirs_location_meta_description( $loc, $total ) {
	if ( 'country' === $loc['type'] ) {
		$nc = count( dirs_location_counties( $loc ) );
		return sprintf(
			( '%s ' . dirs_n( 'many' ) . ' across %s, in %s %s. ' . dirs_cfg( 'copy.place_detail', '' ) ),
			number_format_i18n( $total ),
			$loc['country'],
			number_format_i18n( $nc ),
			dirs_area_word( $loc['country'], true, $nc )
		);
	}
	if ( 'city' === $loc['type'] ) {
		return sprintf(
			( '%s ' . dirs_n( 'many' ) . ' in %s, %s, %s. ' . dirs_cfg( 'copy.place_detail', '' ) ),
			number_format_i18n( $total ),
			$loc['city'],
			$loc['region'],
			$loc['country']
		);
	}
	return sprintf(
		( '%s ' . dirs_n( 'many' ) . ' in %s, %s. ' . dirs_cfg( 'copy.place_detail', '' ) ),
		number_format_i18n( $total ),
		$loc['region'],
		$loc['country']
	);
}

add_action( 'wp', function () {
	if ( ! dirs_is_location_hub() ) {
		return;
	}
	$loc = dirs_location_ctx();
	if ( ! $loc ) {
		return;
	}
	$ids   = dirs_location_venue_ids( $loc );
	$total = count( $ids );

	add_filter( 'body_class', function ( $cl ) {
		$cl[] = 'ds-listing-body';
		$cl[] = 'ds-location-hub';
		return $cl;
	} );
	// Thin location pages (town or county with fewer than places.thin_page_min listings) are noindex, follow.
	// The whole site stays noindex (Settings > Reading) until the owner says it can launch.
	// 0.3.26 (Carp rule): a town with fewer than places.town_index_min of its own venues, a county under thin_page_min,
	// and every ?pg=2+ page of a hub (the indexable series is the /places/ twin's /page/N/) are noindex, follow.
	$min = 'city' === $loc['type'] ? (int) dirs_cfg( 'places.town_index_min', 2 ) : (int) dirs_cfg( 'places.thin_page_min', 3 );
	if ( ( in_array( $loc['type'], array( 'city', 'region' ), true ) && $total < $min ) || ! empty( $_GET['pg'] ) && (int) $_GET['pg'] > 1 ) { // phpcs:ignore
		add_filter( 'wp_robots', function ( $r ) {
			$r['noindex'] = true;
			if ( empty( $r['nofollow'] ) ) { // while the whole site is noindex, nofollow (Settings > Reading), leave that as it is
				$r['follow'] = true;
			}
			return $r;
		}, 20 );
	}
	remove_action( 'wp_head', 'blockstrap_default_meta_description' );
	if ( class_exists( 'GeoDir_SEO' ) ) {
		remove_action( 'wp_head', array( 'GeoDir_SEO', 'output_description' ) );
	}
	// 1.5.45 (REVIEW-1544 NICE-1): ours below is the only canonical (core's and Location Manager's are dropped).
	add_action( 'wp_head', function () {
		remove_action( 'wp_head', 'rel_canonical' );
		remove_action( 'wp_head', 'geodir_location_rel_canonical', 9 );
	}, 0 );
	// LM SEO titles / metas — our copy wins.
	add_filter( 'pre_get_document_title', function () use ( $loc, $total ) {
		return dirs_location_title( $loc, $total );
	}, 2000 );

	add_action( 'wp_head', function () use ( $loc, $total, $ids ) {
		printf( '<meta name="description" content="%s">' . "\n", esc_attr( dirs_location_meta_description( $loc, $total ) ) );
		$canon = dirs_location_seo_canonical( $loc );
		if ( '' !== $canon ) {
			printf( '<link rel="canonical" href="%s">' . "\n", esc_url( $canon ) );
		}

		$crumbs = array(
			array( '@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => home_url( '/' ) ),
			array( '@type' => 'ListItem', 'position' => 2, 'name' => dirs_n( 'Many' ), 'item' => home_url( '/places/' ) ) /* 1.5.55: all venues (the archive link carries the current location here) */,
		);
		$pos = 3;
		if ( 'country' === $loc['type'] ) {
			$crumbs[] = array( '@type' => 'ListItem', 'position' => $pos++, 'name' => $loc['country'] );
		} else {
			// 1.5.55: Home > Venues > country > county / council area > town.
			$crumbs[] = array( '@type' => 'ListItem', 'position' => $pos++, 'name' => $loc['country'], 'item' => dirs_country_url( $loc['country'] ) );
			if ( 'city' === $loc['type'] ) {
				$crumbs[] = array( '@type' => 'ListItem', 'position' => $pos++, 'name' => $loc['region'], 'item' => dirs_county_url( $loc['region'], $loc['country'] ) );
				$crumbs[] = array( '@type' => 'ListItem', 'position' => $pos++, 'name' => $loc['city'] );
			} else {
				$crumbs[] = array( '@type' => 'ListItem', 'position' => $pos++, 'name' => $loc['region'] );
			}
		}
		echo '<script type="application/ld+json">' . wp_json_encode( array(
			'@context'        => 'https://schema.org',
			'@type'           => 'BreadcrumbList',
			'itemListElement' => $crumbs,
		), DIRS_JSON_SCRIPT ) . "</script>\n";

		$place = array(
			'@context' => 'https://schema.org',
			'@type'    => 'Place',
			'name'     => $loc['label'],
			'url'      => $canon,
			'address'  => array_filter( array(
				'@type'           => 'PostalAddress',
				'addressRegion'   => '' !== $loc['region'] ? $loc['region'] : null,
				'addressLocality' => '' !== $loc['city'] ? $loc['city'] : null,
				'addressCountry'  => 'GB',
			) ),
		);
		echo '<script type="application/ld+json">' . wp_json_encode( $place, DIRS_JSON_SCRIPT ) . "</script>\n";

		if ( 'country' === $loc['type'] ) {
			$items = array();
			foreach ( dirs_location_counties( $loc ) as $i => $c ) {
				$items[] = array( '@type' => 'ListItem', 'position' => $i + 1, 'url' => $c['url'], 'name' => $c['name'] );
			}
			if ( $items ) {
				echo '<script type="application/ld+json">' . wp_json_encode( array(
					'@context'        => 'https://schema.org',
					'@type'           => 'ItemList',
					'name'            => ucfirst( dirs_area_word( $loc['country'] ) ) . ' in ' . $loc['country'],
					'numberOfItems'   => count( $items ),
					'itemListElement' => $items,
				), DIRS_JSON_SCRIPT ) . "</script>\n";
			}
			return;
		}
		// 0.3.50: no FAQPage here; it is printed once, on the canonical /places/ copy (inc/listings.php).
		$per  = 10;
		$pg   = max( 1, (int) ( $_GET['pg'] ?? 1 ) );
		$off  = ( $pg - 1 ) * $per;
		$page = array_slice( $ids, $off, $per );
		$items = array();
		foreach ( $page as $i => $pid ) {
			$items[] = array(
				'@type'    => 'ListItem',
				'position' => $off + $i + 1,
				'url'      => get_permalink( $pid ),
				'name'     => html_entity_decode( get_the_title( $pid ), ENT_QUOTES ),
			);
		}
		if ( $items ) {
			echo '<script type="application/ld+json">' . wp_json_encode( array(
				'@context'        => 'https://schema.org',
				'@type'           => 'ItemList',
				'name'            => dirs_n( 'Many' ) . ' in ' . $loc['label'],
				'numberOfItems'   => $total,
				'itemListElement' => $items,
			), DIRS_JSON_SCRIPT ) . "</script>\n";
		}
	}, 3 );

	add_action( 'wp_enqueue_scripts', function () {
		dirs_enqueue_js( 'dirs-listings', 'assets/js/listings.js', array( 'dirs' ) );
	}, 30 );
} );

/**
 * 0.3.10 (decided 9 Oct, Damon may object): a town page also lists the venues within places.town_near_miles (5) of the
 * town centre that are filed under another town ("Also near Newton-le-Willows": Haydock Park, Alder Root, Golborne…),
 * nearest first, at most places.town_near_max (8), same landmass, no hidden NI pins. The town's own count, title, FAQ
 * and the thin-page noindex rule still use only the town's own venues, so a village page with one course is still thin.
 */
function dirs_location_also_near( $loc, $ids, $max = null ) {
	global $wpdb;
	$mi = (float) dirs_cfg( 'places.town_near_miles', 10 );
	if ( 'city' !== $loc['type'] || $mi <= 0 || ! function_exists( 'dirs_near_osm_centre' ) ) {
		return array( null, array() );
	}
	$ll = $ids ? $wpdb->get_row( 'SELECT latitude, longitude FROM ' . dirs_table() . ' WHERE post_id = ' . (int) $ids[0] . " AND latitude <> ''", ARRAY_N ) : null; // phpcs:ignore
	$c  = dirs_near_osm_centre( $loc['city'], $loc['country'], $loc['region'], $ll ? (float) $ll[0] : null, $ll ? (float) $ll[1] : null );
	if ( ! $c && ! $ll ) {
		return array( null, array() );
	}
	$la  = $c ? (float) $c[0] : (float) $ll[0];
	$lo  = $c ? (float) $c[1] : (float) $ll[1];
	$sql = $wpdb->prepare(
		'SELECT d.*, p.post_title, p.post_content, p.post_modified, ( 3958.8 * 2 * ASIN( SQRT( POWER( SIN( RADIANS( d.latitude - %f ) / 2 ), 2 ) + COS( RADIANS( %f ) ) * COS( RADIANS( d.latitude ) ) * POWER( SIN( RADIANS( d.longitude - %f ) / 2 ), 2 ) ) ) ) AS mi FROM ' . dirs_table() . " d JOIN {$wpdb->posts} p ON p.ID = d.post_id WHERE p.post_status = 'publish' AND d.latitude <> ''" . dirs_open_sql( 'd' ) . dirs_pin_shown_sql( 'd' ) . ' HAVING mi <= %f ORDER BY mi ASC LIMIT 600',
		$la, $la, $lo, $mi
	);
	$own  = array_flip( array_map( 'intval', $ids ) );
	$home = ( $ids && function_exists( 'dirs_row_landmass' ) ) ? dirs_row_landmass( (array) $wpdb->get_row( 'SELECT * FROM ' . dirs_table() . ' WHERE post_id = ' . (int) $ids[0], ARRAY_A ) ) : ''; // phpcs:ignore
	$out  = array();
	$max  = null === $max ? (int) dirs_cfg( 'places.town_near_max', 0 ) : (int) $max; // 0 = all within the radius
	foreach ( (array) $wpdb->get_results( $sql, ARRAY_A ) as $row ) { // phpcs:ignore
		if ( isset( $own[ (int) $row['post_id'] ] ) || ( '' !== $home && dirs_row_landmass( $row ) !== $home ) ) {
			continue;
		}
		$out[] = $row;
		if ( $max > 0 && count( $out ) >= $max ) {
			break;
		}
	}
	return array( array( $la, $lo ), $out );
}

/** 0.3.34: a Location Manager place by slugs, in the dirs_location_ctx() shape, or null. */
function dirs_loc_from_slugs( $cs, $rs, $ts = '' ) {
	global $wpdb;
	if ( ! defined( 'GEODIR_LOCATIONS_TABLE' ) || '' === $cs || '' === $rs ) {
		return null;
	}
	$sql = 'SELECT country, region, city, country_slug, region_slug, city_slug FROM ' . GEODIR_LOCATIONS_TABLE . ' WHERE country_slug = %s AND region_slug = %s' . ( '' !== $ts ? ' AND city_slug = %s' : '' ) . ' LIMIT 1';
	$a   = '' !== $ts ? array( $cs, $rs, $ts ) : array( $cs, $rs );
	$l   = $wpdb->get_row( $wpdb->prepare( $sql, $a ), ARRAY_A ); // phpcs:ignore
	if ( ! $l ) {
		return null;
	}
	$city = '' !== $ts ? (string) $l['city'] : '';
	return array(
		'country'      => (string) $l['country'],
		'region'       => (string) $l['region'],
		'city'         => $city,
		'country_slug' => $cs,
		'region_slug'  => $rs,
		'city_slug'    => $ts,
		'label'        => '' !== $city ? $city : (string) $l['region'],
		'places_url'   => dirs_ix_places_url( $cs . '/' . $rs . ( '' !== $ts ? '/' . $ts : '' ) ),
		'type'         => '' !== $city ? 'city' : 'region',
	);
}

/**
 * 0.3.34 (Carp lesson 2): the ONE count function for an area ('england/kent' or 'england/kent/gravesend'). own = its own
 * open venues (same as the sitemap / thin rule and the search suggestions); near = venues filed under other towns within
 * places.town_near_miles of a town's centre (towns only, and only when $with_near). Cached per theme version.
 *
 * @return array{own:int,near:int,miles:float}
 */
function dirs_area_counts( $path, $with_near = true ) {
	$path = trim( (string) $path, '/' );
	$mi   = (float) dirs_cfg( 'places.town_near_miles', 10 );
	$out  = array( 'own' => function_exists( 'dirs_ix_loc_count' ) ? dirs_ix_loc_count( $path ) : 0, 'near' => 0, 'miles' => $mi );
	$p    = explode( '/', $path );
	if ( ! $with_near || 3 !== count( $p ) ) {
		return $out;
	}
	static $mem = null;
	if ( null === $mem ) {
		$mem = get_transient( 'dirs_area_near_v1' );
		$mem = ( is_array( $mem ) && ( $mem['_v'] ?? '' ) === DIRS_VER . '|' . $mi ) ? $mem : array( '_v' => DIRS_VER . '|' . $mi );
	}
	if ( ! isset( $mem[ $path ] ) ) {
		$loc          = dirs_loc_from_slugs( $p[0], $p[1], $p[2] );
		$mem[ $path ] = $loc ? count( dirs_location_also_near( $loc, dirs_location_venue_ids( $loc ), 0 )[1] ) : 0;
		set_transient( 'dirs_area_near_v1', $mem, 12 * HOUR_IN_SECONDS );
	}
	$out['near'] = (int) $mem[ $path ];
	return $out;
}

/**
 * 0.3.38: [ other venues within the town radius, centre lat, centre lon ] for a town path (country/region/city), the
 * same numbers as the town page. Cached with dirs_area_counts() data (12 h, keyed by version + radius + index checksum).
 */
function dirs_area_near_info( $path ) {
	$path = trim( (string) $path, '/' );
	$p    = explode( '/', $path );
	if ( 3 !== count( $p ) ) {
		return array( 0, null, null );
	}
	$mi  = (float) dirs_cfg( 'places.town_near_miles', 10 );
	$ver = DIRS_VER . '|' . $mi . '|' . ( function_exists( 'dirs_sidx_sig' ) ? dirs_sidx_sig() : '' );
	if ( ! isset( $GLOBALS['dirs_area_near'] ) ) {
		$m = get_transient( 'dirs_area_near_v2' );
		$GLOBALS['dirs_area_near'] = ( is_array( $m ) && ( $m['_v'] ?? '' ) === $ver ) ? $m : array( '_v' => $ver );
	}
	$mem =& $GLOBALS['dirs_area_near'];
	if ( ! isset( $mem[ $path ] ) ) {
		$loc = dirs_loc_from_slugs( $p[0], $p[1], $p[2] );
		$r   = $loc ? dirs_location_also_near( $loc, dirs_location_venue_ids( $loc ), 0 ) : array( null, array() );
		$mem[ $path ] = array( count( $r[1] ), $r[0] ? round( $r[0][0], 4 ) : null, $r[0] ? round( $r[0][1], 4 ) : null );
		if ( empty( $GLOBALS['dirs_area_near_dirty'] ) ) {
			$GLOBALS['dirs_area_near_dirty'] = true;
			add_action( 'shutdown', function () { set_transient( 'dirs_area_near_v2', $GLOBALS['dirs_area_near'], 12 * HOUR_IN_SECONDS ); } );
		}
	}
	return $mem[ $path ];
}

/** 0.3.34: "2 places to play in Gravesend, and 48 more within 10 miles." (correct plurals). */
function dirs_area_intro_line( $label, $own, $near, $mi ) {
	$s = sprintf( '%s in %s', dirs_count_noun( $own ), $label );
	if ( $near > 0 ) {
		$s .= sprintf( ', and %s more within %s', number_format_i18n( $near ), dirs_miles_n( dirs_num( $mi ) ) );
	}
	return $s . '.';
}

/**
 * 0.3.34 (indexing lesson #1): the "Also near" and "What's here" sections, shared by the /places/ list (the canonical copy)
 * and the /location/ hub. Returns [ intro line, near section html, kinds/types html, map pins for the near venues ].
 */
function dirs_area_sections( $loc, $ids, $first_num ) {
	$cnt   = dirs_area_counts( $loc['country_slug'] . '/' . $loc['region_slug'] . ( 'city' === $loc['type'] ? '/' . $loc['city_slug'] : '' ), 'city' === $loc['type'] );
	$own   = $cnt['own'] ? $cnt['own'] : count( $ids );
	$show  = max( 1, (int) dirs_cfg( 'places.town_near_show', 24 ) );
	list( $nc, $near ) = dirs_location_also_near( $loc, $ids, $show );
	$nall  = max( count( $near ), (int) $cnt['near'] );
	$intro = 'city' === $loc['type'] ? dirs_area_intro_line( $loc['label'], $own, $nall, $cnt['miles'] ) : '';
	$html  = '';
	$pins  = array();
	if ( $near ) {
		$nctx   = array( 'f' => array(), 'loc' => true, 'lat' => $nc[0], 'lon' => $nc[1], 'dist' => 0 );
		$ncards = '';
		foreach ( $near as $j => $row ) {
			$ncards .= dirs_result_card( $row, $first_num + $j, $nctx );
			$pins[]  = array( (float) $row['latitude'], (float) $row['longitude'], (string) $row['post_title'], get_permalink( (int) $row['post_id'] ), dirs_miles_away( (float) $row['mi'] ) );
		}
		$mi   = dirs_miles_n( dirs_num( $cnt['miles'] ) );
		$more = '';
		if ( $nall > count( $near ) ) {
			$more = '<p class="ds-loc-nearmore">' . esc_html( sprintf( 'Showing the nearest %s of %s within %s.', number_format_i18n( count( $near ) ), number_format_i18n( $nall ), $mi ) ) . '</p>';
		}
		$html = '<section class="ds-loc-near" aria-labelledby="ds-loc-near-h"><h2 id="ds-loc-near-h">' . esc_html( sprintf( 'Near %s (within %s), nearest first', $loc['city'], $mi ) ) . '</h2><ol class="ds-list ds-list-near" aria-labelledby="ds-loc-near-h">' . $ncards . '</ol>' . $more . '</section>'; // cards escaped inside
	}
	$types = dirs_location_types_html( dirs_location_category_counts( $loc, $ids ), $loc['label'] );
	if ( 'region' === $loc['type'] ) {
		$types .= function_exists( 'dirs_county_guides_html' ) ? dirs_county_guides_html( (string) $loc['region'] ) : ''; // 0.3.58: only while guides are on
		$types .= dirs_area_towns_html( $loc ); // 0.3.34: every venue within 3 clicks of home (home > county > town > venue)
	}
	return array( $intro, $html, $types, $pins );
}

/** 0.3.34: the county's indexable towns (places.town_index_min+ own venues), A–Z, each linking its /places/ page. */
function dirs_area_towns_html( $loc ) {
	global $wpdb;
	if ( ! defined( 'GEODIR_LOCATIONS_TABLE' ) ) {
		return '';
	}
	$min  = max( 1, (int) dirs_cfg( 'places.town_index_min', 2 ) );
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT DISTINCT city, city_slug FROM ' . GEODIR_LOCATIONS_TABLE . " WHERE country_slug = %s AND region_slug = %s AND city_slug <> '' ORDER BY city", $loc['country_slug'], $loc['region_slug'] ), ARRAY_A ); // phpcs:ignore
	$li   = '';
	foreach ( (array) $rows as $r ) {
		$path = $loc['country_slug'] . '/' . $loc['region_slug'] . '/' . $r['city_slug'];
		$n    = dirs_area_counts( $path, false )['own'];
		if ( $n < $min || '' !== dirs_ix_town_is_county( $loc['country_slug'], $loc['region_slug'], $r['city_slug'] ) ) {
			continue;
		}
		$li .= sprintf( '<li><a href="%s">%s</a> <span>%s</span></li>', esc_url( dirs_ix_places_url( $path ) ), esc_html( $r['city'] ), esc_html( number_format_i18n( $n ) ) );
	}
	return '' !== $li ? '<section class="ds-loc-towns ds-home-cty" aria-labelledby="ds-loc-towns-h"><h2 id="ds-loc-towns-h">' . esc_html( 'Towns in ' . $loc['region'] ) . '</h2><ul>' . $li . '</ul></section>' : '';
}

function dirs_render_location() {
	if ( ! dirs_is_location_hub() ) {
		return '';
	}
	$loc = dirs_location_ctx();
	if ( ! $loc ) {
		return '<div class="ds ds-wrap"><p>Location not found.</p></div>';
	}
	if ( 'country' === $loc['type'] ) {
		return dirs_render_location_country( $loc );
	}
	global $wpdb;
	$ids   = dirs_location_venue_ids( $loc );
	$total = count( $ids );
	$per   = 10;
	$pg    = max( 1, (int) ( $_GET['pg'] ?? 1 ) );
	$pages = max( 1, (int) ceil( max( 1, $total ) / $per ) );
	if ( $pg > $pages ) {
		$pg = $pages;
	}
	$off      = ( $pg - 1 ) * $per;
	$page_ids = array_slice( $ids, $off, $per );

	$rows = array();
	if ( $page_ids ) {
		$res = $wpdb->get_results( 'SELECT d.*, p.post_title, p.post_content, p.post_modified FROM ' . dirs_table() . " d JOIN {$wpdb->posts} p ON p.ID = d.post_id WHERE d.post_id IN (" . implode( ',', $page_ids ) . ')', ARRAY_A );
		foreach ( $res as $r ) {
			$rows[ (int) $r['post_id'] ] = $r;
		}
	}
	$card_ctx = array( 'f' => array(), 'loc' => false, 'lat' => null, 'lon' => null, 'dist' => 0 );
	$pos      = array_flip( $ids );
	$cards    = '';
	$pnum     = array();
	foreach ( $page_ids as $i => $id ) {
		if ( ! isset( $rows[ $id ] ) ) {
			continue;
		}
		$num         = isset( $pos[ $id ] ) ? $pos[ $id ] + 1 : $off + $i + 1;
		$pnum[ $id ] = $num;
		$cards      .= dirs_result_card( $rows[ $id ], $num, $card_ctx );
	}

	$cats = dirs_location_category_counts( $loc, $ids );

	// Breadcrumbs.
	$bc = array(
		'<a href="' . esc_url( home_url( '/' ) ) . '">Home</a>',
		'<a href="' . esc_url( home_url( '/places/' ) ) . '">' . esc_html( dirs_n( 'Many' ) ) . '</a>',
	);
	$bc[] = '<a href="' . esc_url( dirs_country_url( $loc['country'] ) ) . '">' . esc_html( $loc['country'] ) . '</a>'; // 1.5.55
	if ( 'city' === $loc['type'] ) {
		$bc[] = '<a href="' . esc_url( dirs_county_url( $loc['region'], $loc['country'] ) ) . '">' . esc_html( $loc['region'] ) . '</a>';
		$bc[] = '<span aria-current="page">' . esc_html( $loc['city'] ) . '</span>';
	} else {
		$bc[] = '<span aria-current="page">' . esc_html( $loc['region'] ) . '</span>';
	}

	$h1 = sprintf( (string) dirs_cfg( 'copy.place_title', '%s' ), $loc['label'] );
	if ( 'city' === $loc['type'] && $total <= 5 ) {
		$intro = sprintf(
			'We list <b>%s</b> near %s, %s%s.',
			esc_html( dirs_venues( $total ) ),
			esc_html( $loc['city'] ),
			esc_html( $loc['region'] ),
			'England' !== $loc['country'] ? ', ' . esc_html( $loc['country'] ) : ''
		);
	} else {
		$intro = sprintf(
			( 'We list <b>%s</b> in %s%s. ' . esc_html( dirs_cfg( 'copy.place_detail', '' ) ) ),
			esc_html( dirs_venues( $total ) ),
			esc_html( $loc['label'] ),
			'England' !== $loc['country'] ? ', ' . esc_html( $loc['country'] ) : ''
		);
	}
	$intro .= dirs_location_licence_note( $loc ); // 1.5.55: licence / permit line for Wales, Scotland and Northern Ireland

	$map_caption = ( 'city' === $loc['type'] )
		? sprintf( (string) dirs_cfg( 'copy.map_caption', 'Map of listings in %s' ), $loc['city'] . ' and nearby' )
		: sprintf( (string) dirs_cfg( 'copy.map_caption', 'Map of listings in %s' ), $loc['region'] );

	$from = $total ? $off + 1 : 0;
	$to   = min( $total, $off + $per );
	$h2   = $total <= $per
		? sprintf( ( dirs_n( 'Many' ) . ' in %s (%s)' ), $loc['label'], number_format_i18n( $total ) )
		: sprintf( ( dirs_n( 'Many' ) . ' in %s (%s–%s of %s)' ), $loc['label'], number_format_i18n( $from ), number_format_i18n( $to ), number_format_i18n( $total ) );

	$base_url = 'country' === $loc['type'] ? dirs_location_canonical( $loc ) : home_url( user_trailingslashit( 'location/' . $loc['country_slug'] . '/' . $loc['region_slug'] . ( '' !== $loc['city_slug'] ? '/' . $loc['city_slug'] : '' ) ) ); // this hub's own ?pg= pages (noindex, follow)

	$pag = '';
	if ( $pages > 1 ) {
		$links = array();
		for ( $p = 1; $p <= $pages; $p++ ) {
			$url = $p > 1 ? add_query_arg( 'pg', $p, $base_url ) : $base_url;
			if ( $p === $pg ) {
				$links[] = '<span aria-current="page">' . $p . '</span>';
			} else {
				$links[] = '<a href="' . esc_url( $url ) . '">' . $p . '</a>';
			}
		}
		$pag = '<nav class="ds-pag" aria-label="Pages"><p>Showing ' . $from . '–' . $to . ' of ' . number_format_i18n( $total ) . '</p><ul><li>' . implode( '</li><li>', $links ) . '</li></ul></nav>';
	} elseif ( $total ) {
		$pag = '<nav class="ds-pag" aria-label="Pages"><p>Showing ' . $from . '–' . $to . ' of ' . number_format_i18n( $total ) . '</p></nav>';
	}

	// Always offer View all N (parity even when the hub already lists every venue) + filters.
	$view_all = sprintf(
		( '<p class="ds-loc-all"><a class="ds-btn green" href="%s">View all %s ' . dirs_n( 'many' ) . '</a> <a class="ds-loc-filt" href="%s">Browse with filters</a></p>' ),
		esc_url( $loc['places_url'] ),
		esc_html( number_format_i18n( $total ) ),
		esc_url( $loc['places_url'] )
	);


	list( $aintro, $near_html, $cat_html, $near_pins ) = dirs_area_sections( $loc, $ids, $total + 1 ); // 0.3.34 shared with /places/
	if ( '' !== $aintro ) {
		$intro = esc_html( $aintro ) . ' ' . $intro;
	}

	$pq = array();
	if ( 'city' === $loc['type'] ) {
		$pq['town']   = $loc['city'];
		$pq['county'] = $loc['region'];
	} else {
		$pq['county'] = $loc['region'];
	}
	$mapdata = array(
		'ids'    => $ids,
		'page'   => (object) $pnum,
		'center' => null,
		'radius' => null,
		'q'      => http_build_query( $pq, '', '&', PHP_QUERY_RFC3986 ),
		'near'   => $near_pins,
	);

	ob_start();
	?>
<div class="ds ds-list-page ds-loc-page">
	<div class="ds-wrap">
		<nav class="ds-crumb" aria-label="Breadcrumb"><?php echo implode( ' <span aria-hidden="true">›</span> ', $bc ); // phpcs:ignore ?></nav>
		<div class="ds-ttl"><span class="ds-ttl-ic" aria-hidden="true"><?php echo dirs_icon( 'pin' ); ?></span><h1><?php echo esc_html( $h1 ); ?></h1></div>
		<p class="ds-intro"><?php echo $intro; // phpcs:ignore ?></p>
		<p class="ds-count" id="ds-loc-count"><b><?php echo esc_html( dirs_venues( $total ) ); ?></b> in <?php echo esc_html( $loc['label'] ); ?></p>

<?php if ( ! function_exists( 'dirs_maps_on' ) || dirs_maps_on() ) : ?>
				<p class="ds-skipmap"><a href="#ds-loc-list">Skip map · list</a></p>
		<aside class="ds-loc-mapwrap" aria-label="<?php echo esc_attr( $map_caption ); ?>">
			<p class="ds-loc-mapcap"><?php echo esc_html( $map_caption ); ?></p>
			<button type="button" class="ds-keyb" aria-expanded="false" aria-controls="ds-key">Key</button>
			<div class="ds-key" id="ds-key" hidden><span><i class="k1"></i>Results on this page (numbered)</span><span><i class="k2"></i>Other results (all pages)</span><span><i class="k1 kk"></i>Numbered results close together – select to spread out</span><span><i class="k3"></i>Group of other results – select to zoom in</span></div>
			<div class="ds-lmap ds-loc-map" data-ds-lmap>
				<p class="ds-map-ph"><?php echo esc_html( $map_caption ); ?> loads here.</p>
			</div>
		</aside>

		<?php endif; ?>

		<div id="ds-loc-list" class="ds-loc-list" tabindex="-1">
			<h2 id="ds-loc-h2"><?php echo esc_html( $h2 ); ?></h2>
			<?php if ( $cards ) : ?>
			<ol class="ds-list" aria-labelledby="ds-loc-h2"><?php echo $cards; // phpcs:ignore ?></ol>
			<?php else : ?>
			<p><?php echo esc_html( 'No ' . dirs_n( 'many' ) . ' listed in this location yet.' ); ?></p>
			<?php endif; ?>
			<?php echo $pag; // phpcs:ignore ?>
			<?php echo $view_all; // phpcs:ignore ?>
		</div>
		<?php echo $near_html; // 0.3.10 "Also near" (escaped above) // phpcs:ignore ?>

		<?php echo $cat_html; // phpcs:ignore ?>
		<?php // 0.3.50: FAQs only on the canonical /places/ copy (inc/listings.php), never on this /location/ hub. ?>
	</div>
	<?php if ( ! function_exists( 'dirs_maps_on' ) || dirs_maps_on() ) : ?>
	<script type="application/json" id="ds-mapdata"><?php echo dirs_json_script( $mapdata ); ?></script>
	<?php endif; ?>
</div>
	<?php
	return ob_get_clean();
}

/**
 * Country hub (/location/england/): county list with counts, all-venue map, category tiles.
 */
function dirs_render_location_country( $loc ) {
	$ids      = dirs_location_venue_ids( $loc );
	$total    = count( $ids );
	$counties = dirs_location_counties( $loc );
	$cats     = dirs_location_category_counts( $loc, $ids );

	$bc = array(
		'<a href="' . esc_url( home_url( '/' ) ) . '">Home</a>',
		'<a href="' . esc_url( home_url( '/places/' ) ) . '">' . esc_html( dirs_n( 'Many' ) ) . '</a>',
		'<span aria-current="page">' . esc_html( $loc['country'] ) . '</span>',
	);
	$aw = dirs_area_word( $loc['country'], true, count( $counties ) );
	$map_caption = sprintf( (string) dirs_cfg( 'copy.map_caption', 'Map of listings in %s' ), $loc['country'] );

	$list = '';
	foreach ( $counties as $c ) {
		// 1.5.45 (REVIEW-1544 SHOULD-7): the whole row is the link (44px+ tap target).
		$list .= sprintf(
			'<li><a href="%s"><span class="ds-cty-name">%s</span> <span class="ds-cty-n">%s</span></a></li>',
			esc_url( $c['url'] ),
			esc_html( $c['name'] ),
			esc_html( dirs_venues( $c['count'] ) )
		);
	}

	$cat_html = dirs_location_types_html( $cats, $loc['country'] ); // 0.3.0: kinds first, then course types

	$mapdata = array(
		'ids'    => $ids,
		'page'   => (object) array(),
		'center' => null,
		'radius' => null,
		'q'      => '',
	);

	ob_start();
	?>
<div class="ds ds-list-page ds-loc-page ds-loc-country">
	<div class="ds-wrap">
		<nav class="ds-crumb" aria-label="Breadcrumb"><?php echo implode( ' <span aria-hidden="true">›</span> ', $bc ); // phpcs:ignore ?></nav>
		<div class="ds-ttl"><span class="ds-ttl-ic" aria-hidden="true"><?php echo dirs_icon( 'pin' ); ?></span><h1><?php echo esc_html( sprintf( (string) dirs_cfg( 'copy.place_title', '%s' ), $loc['country'] ) ); ?></h1></div>
		<p class="ds-intro"><?php printf( ( 'We list <b>%s</b> across %s, in %s %s. Choose %s to see its ' . dirs_n( 'many' ) . '. ' . esc_html( dirs_cfg( 'copy.place_detail', '' ) ) . '%s' ), esc_html( dirs_venues( $total ) ), esc_html( $loc['country'] ), esc_html( number_format_i18n( count( $counties ) ) ), esc_html( $aw ), 'Scotland' === $loc['country'] ? 'a council area' : 'a county', dirs_location_licence_note( $loc ) ); // phpcs:ignore ?></p>
		<?php echo dirs_country_switcher( $loc['country'] ); // 1.5.55: replaces "Wales, Scotland and Northern Ireland are coming soon" // phpcs:ignore ?>
		<p class="ds-count" id="ds-loc-count"><b><?php echo esc_html( dirs_venues( $total ) ); ?></b> in <?php echo esc_html( $loc['country'] ); ?></p>

<?php if ( ! function_exists( 'dirs_maps_on' ) || dirs_maps_on() ) : ?>
				<p class="ds-skipmap"><a href="#ds-loc-list">Skip map · <?php echo esc_html( 'Scotland' === $loc['country'] ? 'council area' : 'county' ); ?> list</a></p>
		<aside class="ds-loc-mapwrap" aria-label="<?php echo esc_attr( $map_caption ); ?>">
			<p class="ds-loc-mapcap"><?php echo esc_html( $map_caption ); ?></p>
			<button type="button" class="ds-keyb" aria-expanded="false" aria-controls="ds-key">Key</button>
			<div class="ds-key" id="ds-key" hidden><span><i class="k2"></i><?php echo esc_html( dirs_n( 'One' ) ); ?></span><span><i class="k3"></i>Group – select to zoom in</span></div>
			<div class="ds-lmap ds-loc-map" data-ds-lmap>
				<p class="ds-map-ph"><?php echo esc_html( $map_caption ); ?> loads here.</p>
			</div>
		</aside>

		<?php endif; ?>

		<div id="ds-loc-list" class="ds-loc-list" tabindex="-1">
			<h2 id="ds-loc-h2"><?php echo esc_html( sprintf( '%s in %s (%s)', ucfirst( $aw ), $loc['country'], number_format_i18n( count( $counties ) ) ) ); ?></h2>
			<ul class="ds-cty-list" aria-labelledby="ds-loc-h2"><?php echo $list; // phpcs:ignore ?></ul>
			<?php // 1.5.55: /places/{country}/ (England is no longer every venue). ?>
			<p class="ds-loc-all"><a class="ds-btn green" href="<?php echo esc_url( $loc['places_url'] ); ?>">View all <?php echo esc_html( number_format_i18n( $total ) ); ?> venues, with filters</a></p>
		</div>

		<?php echo $cat_html; // phpcs:ignore ?>
	</div>
	<?php if ( ! function_exists( 'dirs_maps_on' ) || dirs_maps_on() ) : ?>
	<script type="application/json" id="ds-mapdata"><?php echo dirs_json_script( $mapdata ); ?></script>
	<?php endif; ?>
</div>
	<?php
	return ob_get_clean();
}

/* ---------- Location hygiene: only published venues make Location Manager towns ---------- */

/**
 * Remove LM towns that have no published venue (e.g. created by a draft or a revision).
 * Deletes only the location row and its SEO row; never the posts (LM's own delete_location() would delete them).
 *
 * @return int Number of locations removed.
 */
function dirs_prune_empty_locations() {
	global $wpdb;
	if ( ! defined( 'GEODIR_LOCATIONS_TABLE' ) ) {
		return 0;
	}
	$t    = dirs_table();
	$rows = $wpdb->get_results(
		'SELECT l.* FROM ' . GEODIR_LOCATIONS_TABLE . " l
		 LEFT JOIN ( SELECT DISTINCT d.country, d.region, d.city FROM {$t} d
		             JOIN {$wpdb->posts} p ON p.ID = d.post_id AND p.post_type = 'gd_place' AND p.post_status = 'publish' ) v
		   ON v.country = l.country AND v.region = l.region AND v.city = l.city
		 WHERE v.city IS NULL AND l.is_default <> '1'"
	);
	$n = 0;
	foreach ( (array) $rows as $loc ) {
		if ( $wpdb->delete( GEODIR_LOCATIONS_TABLE, array( 'location_id' => (int) $loc->location_id ), array( '%d' ) ) ) {
			if ( defined( 'GEODIR_LOCATION_SEO_TABLE' ) && ! empty( $loc->city_slug ) ) {
				$wpdb->delete( GEODIR_LOCATION_SEO_TABLE, array(
					'country_slug' => $loc->country_slug,
					'region_slug'  => $loc->region_slug,
					'city_slug'    => $loc->city_slug,
				) );
			}
			++$n;
		}
	}
	if ( $n ) {
		if ( function_exists( 'wp_cache_flush_group' ) ) {
			wp_cache_flush_group( 'gd_post_save_location' );
		}
	}
	return $n;
}

/** LM "merge post locations": only published venues may add towns. */
add_filter( 'geodir_location_skip_merge_post_locations', function ( $skip, $post_type ) {
	if ( $skip || 'gd_place' !== $post_type || ! function_exists( 'geodir_location_insert_city' ) ) {
		return $skip;
	}
	global $wpdb;
	$t    = dirs_table();
	$rows = $wpdb->get_results(
		"SELECT d.post_id, d.country, d.region, d.city, d.latitude, d.longitude FROM {$t} d
		 JOIN {$wpdb->posts} p ON p.ID = d.post_id AND p.post_type = 'gd_place' AND p.post_status = 'publish'
		 LEFT JOIN " . GEODIR_LOCATIONS_TABLE . " l ON l.country = d.country AND l.region = d.region AND l.city = d.city
		 WHERE l.location_id IS NULL AND d.city <> '' AND d.region <> '' AND d.country <> ''
		 GROUP BY d.country, d.region, d.city"
	);
	foreach ( (array) $rows as $row ) {
		geodir_location_insert_city( (array) $row );
	}
	dirs_prune_empty_locations();
	return true;
}, 10, 2 );

/* Saving a draft, a revision, or unpublishing/deleting a venue can leave an empty town: prune at the end of the request. */
function dirs_flag_location_prune() {
	$GLOBALS['dirs_prune_locations'] = true;
}
add_action( 'transition_post_status', function ( $new, $old, $post ) {
	if ( $post && in_array( $post->post_type, array( 'gd_place', 'revision' ), true ) && ( 'publish' !== $new || 'publish' !== $old ) ) {
		dirs_flag_location_prune();
	}
}, 10, 3 );
add_filter( 'geodir_save_post_data', function ( $postarr, $gd_post = array(), $post = null ) {
	if ( $post && ( 'revision' === $post->post_type || 'publish' !== $post->post_status ) ) {
		dirs_flag_location_prune();
	}
	return $postarr;
}, 20, 3 );
add_action( 'deleted_post', function ( $post_id, $post = null ) {
	if ( $post && 'gd_place' === $post->post_type ) {
		dirs_flag_location_prune();
	}
}, 10, 2 );
add_action( 'shutdown', function () {
	if ( ! empty( $GLOBALS['dirs_prune_locations'] ) ) {
		dirs_prune_empty_locations();
	}
}, 5 );

/**
 * 1.5.55: the four UK nations with venue counts, the current one marked (country hubs and the home page).
 * Only nations with at least one published venue are linked.
 * 1.5.59: always from live dirs_country_counts() (same source as home ds-nations) — not the 12h home_data cache.
 */
function dirs_country_switcher( $current = '', $label = 'UK nations' ) {
	$li = '';
	foreach ( dirs_country_counts() as $name => $n ) {
		if ( $name === $current ) {
			$li .= '<li><span aria-current="page"><b>' . esc_html( $name ) . '</b> <span class="ds-cty-n">' . esc_html( dirs_venues( $n ) ) . '</span></span></li>';
		} else {
			$li .= '<li><a href="' . esc_url( dirs_country_url( $name ) ) . '"><b>' . esc_html( $name ) . '</b> <span class="ds-cty-n">' . esc_html( dirs_venues( $n ) ) . '</span></a></li>';
		}
	}
	return '<nav class="ds-nations" aria-label="' . esc_attr( $label ) . '"><p class="ds-nations-h">' . esc_html( $label ) . '</p><ul>' . $li . '</ul></nav>';
}

/** Extra sentence for a country's location pages (config copy.country_notes; '' when none). */
function dirs_location_licence_note( $loc ) {
	$n = (string) ( dirs_cfg( 'copy.country_notes', array() )[ $loc['country'] ?? '' ] ?? '' );
	return '' !== $n ? ' ' . esc_html( $n ) : '';
}

/*
 * /location/ (no country) → the England hub; an unknown country → England; a removed or unknown town → its county hub.
 * 1.5.55: Wales, Scotland and Northern Ireland have their own hubs (they were redirected to England before).
 * Runs before Location Manager's own fallback redirect to /location/.
 */
add_action( 'template_redirect', function () {
	if ( is_admin() || ! defined( 'GEODIR_LOCATIONS_TABLE' ) ) {
		return;
	}
	$path  = trim( (string) wp_parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH ), '/' );
	$parts = explode( '/', $path );
	if ( 'location' !== ( $parts[0] ?? '' ) ) {
		return;
	}
	global $wpdb;
	$england = home_url( user_trailingslashit( 'location/england' ) );
	if ( 1 === count( $parts ) ) {
		wp_safe_redirect( $england, 301, 'DIRS' );
		exit;
	}
	if ( in_array( $parts[1], array( 'near', 'me', 'page' ), true ) ) {
		return;
	}
	$country = sanitize_title( $parts[1] );
	$known   = array_map( 'strval', (array) $wpdb->get_col( 'SELECT DISTINCT country_slug FROM ' . GEODIR_LOCATIONS_TABLE ) );
	if ( ! in_array( $country, $known, true ) ) {
		// 1.5.59: /location/uk/ (and bare UK aliases) → home country browse, not England.
		if ( in_array( $country, array( 'uk', 'united-kingdom', 'great-britain', 'gb' ), true ) ) {
			wp_safe_redirect( home_url( '/' ), 301, 'DIRS' );
			exit;
		}
		$calias = dirs_ix_country_aliases();
		$to     = isset( $calias[ $country ] ) && in_array( $calias[ $country ], $known, true ) ? home_url( user_trailingslashit( 'location/' . $calias[ $country ] ) ) : $england;
		wp_safe_redirect( $to, 301, 'DIRS' );
		exit;
	}
	if ( count( $parts ) < 3 || '' === $parts[2] || 'page' === $parts[2] ) {
		return;
	}
	$region = sanitize_title( $parts[2] );
	$has_region = (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT location_id FROM ' . GEODIR_LOCATIONS_TABLE . ' WHERE country_slug = %s AND region_slug = %s LIMIT 1', $country, $region ) );
	if ( ! $has_region ) {
		// 1.5.45 (REVIEW-1544 NICE-4): known aliases → the right county (one 301); anything else is a real 404.
		// 0.3.26: alias table shared with the /places/ redirects (inc/indexing.php); only an existing target is used.
		$real  = dirs_ix_region_resolve( $country, $region );
		$alias = '' !== $real ? array( $region => $real ) : array();
		if ( isset( $alias[ $region ] ) ) {
			$tail = ( count( $parts ) >= 4 && '' !== $parts[3] && 'page' !== $parts[3] ) ? '/' . sanitize_title( $parts[3] ) : '';
			$tgt  = 'location/' . $country . '/' . $alias[ $region ];
			if ( $tail && ! $wpdb->get_var( $wpdb->prepare( 'SELECT location_id FROM ' . GEODIR_LOCATIONS_TABLE . ' WHERE country_slug = %s AND region_slug = %s AND city_slug = %s LIMIT 1', $country, $alias[ $region ], ltrim( $tail, '/' ) ) ) ) {
				$tail = '';
			}
			wp_safe_redirect( home_url( user_trailingslashit( $tgt . $tail ) ), 301, 'DIRS' );
			exit;
		}
		global $wp_query;
		$wp_query->set_404();
		status_header( 404 );
		nocache_headers();
		include get_query_template( '404' );
		exit;
	}
	if ( count( $parts ) >= 4 && '' !== $parts[3] && 'page' !== $parts[3] ) {
		$city = sanitize_title( $parts[3] );
		$has_city = (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT location_id FROM ' . GEODIR_LOCATIONS_TABLE . ' WHERE country_slug = %s AND region_slug = %s AND city_slug = %s LIMIT 1', $country, $region, $city ) );
		if ( ! $has_city ) {
			wp_safe_redirect( home_url( user_trailingslashit( 'location/' . $country . '/' . $region ) ), 301, 'DIRS' );
			exit;
		}
	}
}, 0 );

/**
 * 0.1.1: one spelling per county, as on the carp site (its 1.5.56 renamed the LM region "County Londonderry" to
 * "County Derry / Londonderry"; search aliases point at that name). When a listing is saved, a region or county typed
 * as a known alias ("County Londonderry", "Co. Armagh", "Down", "Anglesey", "Highlands") is stored under its canonical
 * name, so Location Manager never creates a second county page and search aliases always find it. Runs before Location
 * Manager (priority 10) builds the location rows. Country-level aliases are ignored; only exact (case-insensitive) matches.
 */
function dirs_canonical_region( $name, $country ) {
	$k = strtolower( trim( preg_replace( '/\s+/', ' ', (string) $name ) ) );
	if ( '' === $k || ! function_exists( 'dirs_sp_area_aliases' ) ) {
		return (string) $name;
	}
	$al = dirs_sp_area_aliases();
	if ( 'Northern Ireland' === $country ) {
		foreach ( array( 'Londonderry', 'Derry', 'County Derry/Londonderry', 'Co. Derry/Londonderry', 'Co Derry/Londonderry', 'Derry/Londonderry' ) as $x ) {
			$al[ $x ] = array( 'County Derry / Londonderry', 'Northern Ireland' );
		}
	}
	foreach ( $al as $from => $to ) {
		if ( strtolower( $from ) === $k && $to[1] === $country && $to[0] !== $to[1] ) {
			return (string) $to[0];
		}
	}
	return (string) $name;
}
add_filter( 'geodir_save_post_data', function ( $postarr, $gd_post = array(), $post = null, $update = false ) {
	$country = (string) ( $postarr['country'] ?? ( is_array( $gd_post ) ? ( $gd_post['country'] ?? '' ) : '' ) );
	foreach ( array( 'region', 'county' ) as $k ) {
		if ( isset( $postarr[ $k ] ) && '' !== (string) $postarr[ $k ] ) {
			$postarr[ $k ] = dirs_canonical_region( $postarr[ $k ], $country );
		}
	}
	return $postarr;
}, 5, 4 );
// Same URL as the carp site: the county page keeps the slug county-londonderry under its display name
// "County Derry / Londonderry" (the /location/ alias redirects above point at that slug).
add_filter( 'geodir_location_slug_check', function ( $slug ) {
	return 'county-derry-londonderry' === $slug ? 'county-londonderry' : $slug;
} );
