<?php
/**
 * Guide pages: /guides/ (index) and /guides/{slug}/. 0.3.2, rebuilt in 0.3.4 to the carp rules
 * (/workspace/handover/guides.md, theme 1.5.68).
 *
 * A guide is a fixed rule on verified listing fields. Its rows come from the same SQL as the /places/ filters
 * (dirs_filter_sql()), so a guide never says anything the filters would not. No AI-written prose: the intro and the
 * "How this list is made" box are generated from the rule itself.
 *
 * Definitions (config guides.items, the option dirs_guides_extra for tests, and config guides.templates expanded per
 * county / nation / big city when guides.live is true or the option dirs_guides_preview is set):
 *   title  H1 and <title>. Never "best" (a title containing it is refused).
 *   args   the site's own filters (array( 'kind' => array( 'golf' ), 'access' => 'payplay', 'county' => 'Kent' ))
 *   near   array( lat, lon, miles, 'Leeds' ): straight-line distance from that point to EXACT pins only
 *          (pin_source in config venue.pin_confirmed); nearest first; 'limit' (default guides.near_limit)
 *   sort   'az' | 'price' (cheapest published price first) | 'fact' (cheapest value of 'fact') | 'dist' (near guides)
 *   fact   price field shown on every card and used by sort 'fact' ('green_fee_twilight'); needs its read date
 *   claim  a word the venue must use itself (in its name or in the description from its site): 'links'
 *   intro  optional extra factual sentence; min optional override of guides.min
 * A listing qualifies only when it matches the filters, is open (dirs_open_sql()), is not members / guests only
 * (guides.exclude_access), has a recorded official-source check (last_checked + source_type) and a published price.
 * Fewer than 'min' (5) qualifying listings => the guide does not exist (404, not in the index, sitemap or llms.txt).
 */
defined( 'ABSPATH' ) || exit;

function dirs_guides_path() {
	return trim( (string) dirs_cfg( 'guides.path', 'guides' ), '/' );
}
function dirs_guide_url( $slug = '' ) {
	return home_url( user_trailingslashit( dirs_guides_path() . ( '' !== $slug ? '/' . $slug : '' ) ) );
}
/** Template guides are published only when Damon switches them on (guides.live), or in a test preview. */
function dirs_guides_on() {
	// MR round 3: the test preview only ever works on a local test host, never on a public URL.
	return (bool) dirs_cfg( 'guides.live', false ) || ( (bool) get_option( 'dirs_guides_preview' ) && dirs_is_local_host() );
}
function dirs_is_local_host() {
	return in_array( (string) wp_parse_url( home_url(), PHP_URL_HOST ), array( 'localhost', '127.0.0.1' ), true );
}
/** Never "best" (no ratings, no opinion ranking). */
function dirs_guide_title_ok( $t ) {
	return '' !== trim( (string) $t ) && ! preg_match( '/\bbest\b/i', (string) $t );
}

/** Areas a template can be made for: county => list of array( name, country ); nation; city => array( name, lat, lon ). */
function dirs_guide_areas( $per ) {
	static $c = array();
	if ( isset( $c[ $per ] ) ) {
		return $c[ $per ];
	}
	global $wpdb;
	$out = array();
	if ( 'county' === $per ) {
		$col = dirs_col( 'county' ) ? 'county' : 'region';
		$min = max( 1, (int) dirs_cfg( 'guides.min', 5 ) );
		// only areas with at least 'min' listings of any kind can ever qualify: no point trying the rest
		$rows = (array) $wpdb->get_results( "SELECT {$col} AS a, country AS n, COUNT(*) AS c FROM " . dirs_table() . " WHERE post_status = 'publish' AND {$col} <> '' GROUP BY {$col}, country HAVING c >= {$min} ORDER BY {$col}", ARRAY_A ); // phpcs:ignore
		foreach ( $rows as $r ) {
			$out[] = array( 'name' => (string) $r['a'], 'args' => array( 'county' => (string) $r['a'] ), 'crumb' => (string) $r['n'] );
		}
	} elseif ( 'uk' === $per ) { // 0.3.58: one national guide (no area filter)
		$out[] = array( 'name' => 'the UK', 'args' => array(), 'crumb' => '' );
	} elseif ( 'nation' === $per ) {
		foreach ( dirs_countries() as $slug => $name ) {
			$out[] = array( 'name' => $name, 'args' => array( 'nation' => $slug ), 'crumb' => '' );
		}
	} elseif ( 'city' === $per && function_exists( 'dirs_near_resolve' ) ) {
		foreach ( (array) dirs_cfg( 'guides.cities', array() ) as $city ) {
			$r = dirs_near_resolve( (string) $city );
			if ( $r && 'point' === $r['type'] && '' === (string) ( $r['fix'] ?? '' ) ) {
				$out[] = array( 'name' => (string) $city, 'near' => array( (float) $r['lat'], (float) $r['lon'], (float) dirs_cfg( 'guides.near_miles', 25 ), (string) $city ), 'crumb' => (string) ( $r['nation'] ?? '' ) );
			}
		}
	}
	return $c[ $per ] = $out;
}
/** slug => definition: config items + test extras + (when switched on) the templates for every area. */
function dirs_guides_all() {
	static $all = null;
	if ( null !== $all ) {
		return $all;
	}
	$g = (array) dirs_cfg( 'guides.items', array() );
	$x = get_option( 'dirs_guides_extra', array() );
	$g = is_array( $x ) ? array_merge( $g, $x ) : $g;
	if ( dirs_guides_on() ) {
		$lt = (array) dirs_cfg( 'guides.live_templates', array() ); // 0.3.64: only the guide types Damon switched on
		foreach ( (array) dirs_cfg( 'guides.templates', array() ) as $tk => $t ) {
			if ( $lt && ! in_array( $tk, $lt, true ) ) {
				continue;
			}
			foreach ( dirs_guide_areas( (string) ( $t['per'] ?? '' ) ) as $a ) {
				$slug = sanitize_title( str_replace( '{area}', $a['name'], (string) $t['slug'] ) );
				if ( '' === $slug || isset( $g[ $slug ] ) ) {
					continue;
				}
				$d          = $t;
				$d['tpl']   = $tk;
				$d['area']  = $a['name'];
				$d['title'] = str_replace( '{area}', $a['name'], (string) $t['title'] );
				$d['args']  = array_merge( (array) ( $t['args'] ?? array() ), (array) ( $a['args'] ?? array() ) );
				if ( ! empty( $a['near'] ) ) {
					$d['near']  = $a['near'];
					$d['limit'] = (int) dirs_cfg( 'guides.near_limit', 15 );
				}
				$g[ $slug ] = $d;
			}
		}
	}
	$all = array();
	foreach ( $g as $slug => $d ) {
		if ( is_array( $d ) && preg_match( '/^[a-z0-9-]+$/', (string) $slug ) && dirs_guide_title_ok( $d['title'] ?? '' ) ) {
			$all[ (string) $slug ] = $d;
		}
	}
	return $all;
}

/** The kinds a guide is about (its 'kind' filter), for its prices. */
function dirs_guide_kinds( $def ) {
	$k = $def['args']['kind'] ?? array();
	return array_values( array_filter( is_array( $k ) ? $k : explode( ',', (string) $k ) ) );
}
/** The near point of a guide, or null. */
function dirs_guide_near( $def ) {
	return isset( $def['near'] ) && is_array( $def['near'] ) && count( $def['near'] ) >= 3 ? $def['near'] : null;
}

/** Qualifying rows for a guide (sorted, limited), each with 'mi' when the guide is "near" a place. */
function dirs_guide_rows( $def ) {
	global $wpdb;
	// MR round 3: 'any' = union of several rule sets (e.g. beginner-friendly: pay and play OR no handicap certificate OR
	// a driving range). Each row keeps the first reason it qualified ('_why'), shown on its card. A to Z.
	if ( ! empty( $def['any'] ) ) {
		$out = array();
		foreach ( (array) $def['any'] as $why => $a ) {
			$sub = $def; unset( $sub['any'] );
			$sub['args'] = array_merge( (array) ( $def['args'] ?? array() ), (array) $a );
			if ( count( dirs_parse_filters( $sub['args'] ) ) !== count( $sub['args'] ) ) {
				continue; // a rule that does not parse must never widen the list
			}
			foreach ( dirs_guide_rows( $sub ) as $r ) {
				if ( ! isset( $out[ $r['post_id'] ] ) ) { $r['_why'] = (string) $why; $out[ $r['post_id'] ] = $r; }
			}
		}
		$out = array_values( $out );
		usort( $out, function ( $a, $b ) { return strcasecmp( (string) $a['post_title'], (string) $b['post_title'] ); } );
		return $out;
	}
	$t  = 'd';
	$f  = dirs_parse_filters( (array) ( $def['args'] ?? array() ) );
	$lc = dirs_field( 'last_checked' );
	$st = dirs_col( 'source_type' ) ? 'source_type' : '';
	if ( ! dirs_col( $lc ) || '' === $st ) {
		return array();
	}
	$where  = " AND {$t}.{$lc} REGEXP '^[0-9]{4}-[0-9]{2}-[0-9]{2}' AND {$t}.{$st} IN ('official_site','official_pdf','official_body','owner')";
	$where .= dirs_filter_sql( $f, $t ) . dirs_open_sql( $t );
	$unc    = dirs_unclear_ids(); // 0.3.68: admin-only "unclear" flags stay out of rankings until checked
	$where .= $unc ? " AND {$t}.post_id NOT IN (" . implode( ',', $unc ) . ')' : '';
	// never members / guests only, whatever the filters say
	$acc = dirs_field( 'access' );
	$ex  = array_map( 'esc_sql', (array) dirs_cfg( 'guides.exclude_access', array() ) );
	if ( $ex && dirs_col( $acc ) ) {
		$where .= " AND ( {$t}.{$acc} IS NULL OR {$t}.{$acc} NOT IN ('" . implode( "','", $ex ) . "') )";
	}
	// every card shows a price: a published price of the guide's kind (golf: the headline green fee)
	$pk     = dirs_guide_kinds( $def ) ? dirs_guide_kinds( $def ) : array_keys( dirs_kinds() );
	$ng     = array_values( array_diff( $pk, array( 'golf' ) ) );
	$p1     = in_array( 'golf', $pk, true ) ? dirs_price_min_sql( $t, array( 'golf' ) ) : '999999';
	$p2     = $ng ? dirs_price_min_sql( $t, $ng ) : '999999';
	$pmin   = '999999' === $p2 ? $p1 : ( '999999' === $p1 ? $p2 : "LEAST({$p1}, {$p2})" );
	$where .= " AND {$pmin} < 999999";
	$fact   = (string) ( $def['fact'] ?? '' );
	$max    = (float) dirs_cfg( 'prices.max_sane', 100000 );
	if ( '' !== $fact ) {
		if ( ! dirs_col( $fact ) ) {
			return array();
		}
		$pc     = dirs_field( 'prices_checked' );
		if ( isset( $def['fact_max'] ) ) { // 0.3.58: e.g. "Golf under £20" (fact_max 19.99)
			$max = min( $max, (float) $def['fact_max'] );
		}
		$where .= " AND {$t}.{$fact} REGEXP '^[0-9]+([.][0-9]+)?$' AND {$t}.{$fact} > 0 AND {$t}.{$fact} <= {$max}";
		$where .= dirs_col( $pc ) ? " AND {$t}.{$pc} REGEXP '^[0-9]{4}-[0-9]{2}-[0-9]{2}$'" : ' AND 0';
	}
	// MR round 3: a 'basis' guide ranks one kind of fee only. The club's own wording of what the stored fee covers
	// (green_fee_from_covers) must say 18 holes AND weekday, and must not name another basis. Anything else is left out
	// and logged (scripts/qa/guide-basis-log.php), never guessed.
	$join  = '';
	$basis = 'adult_weekday_18' === ( $def['basis'] ?? '' );
	if ( $basis ) {
		// MR round 5 (PENDING Damon): a fee whose stated season has ended ranks only through the club's current-season
		// fee from its own price list (_dirs_cur_*, scripts/qa/season-current.php); without one it is left out and queued.
		global $wpdb;
		foreach ( array( 'se' => '_dirs_season_ended', 'cu' => '_dirs_cur_fee', 'cc' => '_dirs_cur_covers', 'cs' => '_dirs_cur_season', 'cr' => '_dirs_cur_src' ) as $al => $mk ) {
			$join .= " LEFT JOIN {$wpdb->postmeta} {$al} ON {$al}.post_id = {$t}.post_id AND {$al}.meta_key = '{$mk}'";
		}
		$where .= ' AND ( se.meta_value IS NULL OR ( cu.meta_value IS NOT NULL' . ( empty( $GLOBALS['dirs_guide_sim_notes'] ) ? " AND cr.meta_value LIKE 'recheck %'" : '' ) . ' ) )'; // sim flag: QA scripts only // MR round 6: only re-checked current fees rank
		$cov    = "LOWER(COALESCE(IF(se.meta_value IS NULL, {$t}.green_fee_from_covers, cc.meta_value), ''))";
		$where .= dirs_col( 'green_fee_from_covers' ) ? ' AND ' . dirs_basis_sql( $t, $cov ) : ' AND 0';
		if ( '' !== $fact ) {
			$fx    = "IF(se.meta_value IS NULL, {$t}.{$fact}, cu.meta_value)";
			$where = str_replace( array( "{$t}.{$fact} REGEXP", "{$t}.{$fact} > 0", "{$t}.{$fact} <= " ), array( "{$fx} REGEXP", "{$fx} > 0", "{$fx} <= " ), $where );
		}
	}
	// 0.3.55: a 'source_link' guide only takes rows whose price page (prices_url) is stored, so every row can link it.
	if ( ! empty( $def['source_link'] ) ) {
		$pu     = dirs_field( 'prices_url' );
		$where .= dirs_col( $pu ) ? " AND {$t}.{$pu} REGEXP '^https?://'" : ' AND 0';
	}
	// 0.3.5: 'claim' = the club's own words, stored in fields.links_wording from its official site, must use the word.
	// A match in the name or description alone never publishes (dirs_guide_claim_review() lists those for a person).
	$claim = (string) ( $def['claim'] ?? '' );
	if ( '' !== $claim ) {
		$wf     = dirs_field( 'links_wording' );
		$re     = '\\b' . preg_quote( strtolower( $claim ), '' ) . '\\b';
		$where .= dirs_col( $wf ) ? $wpdb->prepare( " AND {$t}.{$wf} REGEXP %s", $re ) : ' AND 0';
	}
	$sel  = "{$t}.*, p.post_title, p.post_content, p.post_modified" . ( $basis ? ', se.meta_value AS _se, cu.meta_value AS _cu, cc.meta_value AS _cc, cs.meta_value AS _cs' : '' );
	$near = dirs_guide_near( $def );
	if ( $near ) {
		$sel .= $wpdb->prepare( ", ( 3958.8 * 2 * ASIN( SQRT( POWER( SIN( RADIANS( {$t}.latitude - %f ) / 2 ), 2 ) + COS( RADIANS( %f ) ) * COS( RADIANS( {$t}.latitude ) ) * POWER( SIN( RADIANS( {$t}.longitude - %f ) / 2 ), 2 ) ) ) ) AS mi", (float) $near[0], (float) $near[0], (float) $near[1] );
		// exact pins only: an approximate (postcode / OpenStreetMap) pin could be miles out
		// 0.3.6: same rule as the venue page (dirs_pin_confirmed_sql: a country-only source counts only in its country)
		$where .= ' AND ' . dirs_pin_confirmed_sql( $t );
	}
	$sort = (string) ( $def['sort'] ?? ( $near ? 'dist' : 'az' ) );
	if ( 'fact' === $sort && '' !== $fact ) {
		$order = ( $basis ? "IF(se.meta_value IS NULL, {$t}.{$fact}, cu.meta_value)" : "{$t}.{$fact}" ) . ' + 0 ASC, p.post_title ASC';
	} elseif ( 'price' === $sort ) {
		$order = "{$pmin} ASC, p.post_title ASC";
	} elseif ( 'dist' === $sort && $near ) {
		$order = 'mi ASC, p.post_title ASC';
	} else {
		$order = 'p.post_title ASC';
	}
	$sql  = "SELECT {$sel} FROM " . dirs_table() . " {$t} JOIN {$wpdb->posts} p ON p.ID = {$t}.post_id WHERE {$t}.post_status = 'publish' AND p.post_status = 'publish' AND p.post_type = 'gd_place'{$where}";
	$sql  = str_replace( " JOIN {$wpdb->posts} p ON p.ID = {$t}.post_id WHERE", " JOIN {$wpdb->posts} p ON p.ID = {$t}.post_id{$join} WHERE", $sql );
	$rows = (array) $wpdb->get_results( $sql . " ORDER BY {$order}", ARRAY_A ); // phpcs:ignore -- built from config + prepared parts
	if ( $basis ) {
		foreach ( $rows as &$rw ) {
			if ( ! empty( $rw['_se'] ) && '' !== (string) $rw['_cu'] ) { // show the current-season fee the guide ranked on
				$rw['_old_fee']              = $rw['green_fee_from'];
				$rw['green_fee_from']        = $rw['_cu'];
				$rw['green_fee_from_covers'] = $rw['_cc'];
				$rw['price_season']          = dirs_cur_season_name( (string) $rw['_cs'] );
			}
		}
		unset( $rw );
	}
	if ( $near ) {
		$rows = array_values( array_filter( $rows, function ( $r ) use ( $near ) { return (float) $r['mi'] <= (float) $near[2]; } ) );
	}
	return array_slice( $rows, 0, max( 1, (int) ( $def['limit'] ?? ( $near ? dirs_cfg( 'guides.near_limit', 15 ) : 50 ) ) ) );
}

/**
 * 0.3.5: review list for a 'claim' guide: listings that match the guide's filters and have the word in their name or
 * description but no club wording recorded (fields.links_wording). For a person to check on the club's site; never
 * published from this. array of array( post_id, title, website, where the word was found ).
 */
function dirs_guide_claim_review( $claim = 'links', $args = array( 'type' => 'links' ) ) {
	global $wpdb;
	$t  = 'd';
	$wf = dirs_field( 'links_wording' );
	$re = '\\b' . preg_quote( strtolower( $claim ), '' ) . '\\b';
	$w  = dirs_filter_sql( dirs_parse_filters( $args ), $t ) . $wpdb->prepare( ' AND ( p.post_title REGEXP %s OR p.post_content REGEXP %s )', $re, $re );
	$w .= dirs_col( $wf ) ? " AND ( {$t}.{$wf} IS NULL OR {$t}.{$wf} = '' )" : '';
	$ws = dirs_field( 'website' );
	$rows = (array) $wpdb->get_results( "SELECT {$t}.post_id, p.post_title, p.post_content" . ( dirs_col( $ws ) ? ", {$t}.{$ws} AS site" : ", '' AS site" ) . ' FROM ' . dirs_table() . " {$t} JOIN {$wpdb->posts} p ON p.ID = {$t}.post_id WHERE p.post_status = 'publish' AND p.post_type = 'gd_place'{$w} ORDER BY p.post_title", ARRAY_A ); // phpcs:ignore
	$out = array();
	foreach ( $rows as $r ) {
		$out[] = array( (int) $r['post_id'], (string) $r['post_title'], (string) $r['site'], preg_match( '/\\b' . preg_quote( $claim, '/' ) . '\\b/i', (string) $r['post_title'] ) ? 'name' : 'description' );
	}
	return $out;
}

/** Live guide (enough verified qualifying listings) => array( def, rows ), else null. Cached per request. */
function dirs_guide_live( $slug ) {
	static $c = array();
	if ( array_key_exists( $slug, $c ) ) {
		return $c[ $slug ];
	}
	$all        = dirs_guides_all();
	$c[ $slug ] = null;
	if ( ! isset( $all[ $slug ] ) ) {
		return null;
	}
	$def  = $all[ $slug ];
	$rows = dirs_guide_rows( $def );
	if ( count( $rows ) < max( 1, (int) ( $def['min'] ?? dirs_cfg( 'guides.min', 5 ) ) ) ) {
		return null;
	}
	return $c[ $slug ] = array( $def, $rows );
}
/**
 * slug => array( title, lastmod Y-m-d, count, tpl ) of the guides that are live now (index, sitemap, llms.txt).
 * Cached in a transient keyed to the theme version and the listings (cleared by dirs_flush_cache()).
 */
function dirs_guides_live_list() {
	static $l = null;
	if ( null !== $l ) {
		return $l;
	}
	global $wpdb;
	$sig = md5( DIRS_VER . '|' . (int) dirs_guides_on() . '|' . wp_json_encode( array( dirs_cfg( 'guides', array() ), get_option( 'dirs_guides_extra', array() ) ) ) . '|' . $wpdb->get_var( "SELECT CONCAT(COUNT(*), MAX(post_modified_gmt)) FROM {$wpdb->posts} WHERE post_type = 'gd_place' AND post_status = 'publish'" ) );
	$tr  = get_transient( 'dirs_guides_v1' );
	if ( is_array( $tr ) && ( $tr['sig'] ?? '' ) === $sig ) {
		return $l = $tr['list'];
	}
	$l = array();
	foreach ( array_keys( dirs_guides_all() ) as $slug ) {
		$g = dirs_guide_live( $slug );
		if ( $g ) {
			$last = '';
			foreach ( $g[1] as $r ) {
				$d    = substr( (string) dirs_v( $r, 'last_checked' ), 0, 10 );
				$last = $d > $last ? $d : $last;
			}
			$l[ $slug ] = array( (string) $g[0]['title'], $last, count( $g[1] ), (string) ( $g[0]['tpl'] ?? '' ) );
		}
	}
	set_transient( 'dirs_guides_v1', array( 'sig' => $sig, 'list' => $l ), 12 * HOUR_IN_SECONDS );
	return $l;
}
/** Slugs of guides that are live now. */
function dirs_guides_live_slugs() {
	return array_keys( dirs_guides_live_list() );
}
add_action( 'save_post_gd_place', function () {
	delete_transient( 'dirs_guides_v1' );
} );

/** "Listed from the cheapest twilight green fee up." etc. (the order rule, stated on every guide). */
function dirs_guide_basis( $def ) {
	$fact = (string) ( $def['fact'] ?? '' );
	$sort = (string) ( $def['sort'] ?? ( dirs_guide_near( $def ) ? 'dist' : 'az' ) );
	if ( 'fact' === $sort && '' !== $fact ) {
		$lab = strtolower( dirs_price_label( $fact ) ?: str_replace( '_', ' ', $fact ) );
		return 'Listed from the cheapest ' . $lab . ( preg_match( '/fee|price/', $lab ) ? '' : ' green fee' ) . ' up, then A to Z.';
	}
	if ( 'price' === $sort ) {
		return 'Listed from the cheapest published price up, then A to Z.';
	}
	if ( 'dist' === $sort && dirs_guide_near( $def ) ) {
		return 'Listed nearest first, by straight-line distance from ' . dirs_guide_near( $def )[3] . ' town centre.';
	}
	return 'Listed A to Z.';
}
/**
 * 0.3.58 (MR round 2): for a county price draft, "X of Y golf courses in {area} have a dated visitor green fee" where
 * Y = published golf listings in the county (open, same kind filter) and X = those with a fee > 0 and an ISO prices_checked.
 */
function dirs_guide_dated_counts( $def ) {
	global $wpdb;
	$f   = dirs_parse_filters( (array) ( $def['args'] ?? array() ) );
	$sql = "SELECT COUNT(*) AS y, SUM( d.green_fee_from > 0 AND d.prices_checked REGEXP '^[0-9]{4}-[0-9]{2}-[0-9]{2}$' ) AS x FROM " . dirs_table() . " d JOIN {$wpdb->posts} p ON p.ID = d.post_id WHERE p.post_status = 'publish' AND p.post_type = 'gd_place'" . dirs_filter_sql( $f, 'd' ) . dirs_open_sql( 'd' );
	$r   = $wpdb->get_row( $sql, ARRAY_A );
	return array( (int) ( $r['x'] ?? 0 ), (int) ( $r['y'] ?? 0 ) );
}
/** 0.3.58: short intro for a price draft, only from stored facts (counts, lowest fee and its club, median). */
function dirs_guide_price_intro( $def, $rows ) {
	list( $x, $y ) = dirs_guide_dated_counts( $def );
	$fact = (string) $def['fact'];
	$fees = array();
	foreach ( $rows as $r ) { $fees[] = (float) $r[ $fact ]; }
	sort( $fees );
	$n   = count( $fees );
	$s   = ''; // MR round 3: the "X of Y have a dated fee" line now sits under the H1 on every guide
	if ( $n ) {
		$low = $rows[0];
		foreach ( $rows as $r ) { if ( (float) $r[ $fact ] < (float) $low[ $fact ] ) { $low = $r; } }
		$med = 0 === $n % 2 ? ( $fees[ $n / 2 - 1 ] + $fees[ $n / 2 ] ) / 2 : $fees[ ( $n - 1 ) / 2 ];
		// MR round 5: one data line, computed from the ranked fees
		$s  .= 'Lowest is ' . dirs_money( $fees[0] ) . ' at ' . html_entity_decode( (string) $low['post_title'], ENT_QUOTES ) . ( $n >= 3 ? '; half are ' . dirs_money( $med ) . ' or less' : '' ) . '.';
	}
	return $s;
}
/** Short factual intro: how many, where, when last checked. */
function dirs_guide_intro( $def, $rows ) {
	if ( ! empty( $def['source_link'] ) && '' !== (string) ( $def['fact'] ?? '' ) ) {
		return dirs_guide_price_intro( $def, $rows ); // MR round 5: replaces the two repeated lines
	}
	$latest = '';
	$pf     = '' !== (string) ( $def['fact'] ?? '' ) ? 'prices_checked' : 'last_checked'; // 0.3.55: a price guide dates its prices
	foreach ( $rows as $r ) {
		$d      = substr( (string) dirs_v( $r, $pf ), 0, 10 );
		$latest = $d > $latest ? $d : $latest;
	}
	$n    = count( $rows );
	$near = dirs_guide_near( $def );
	$s    = $n . ' ' . ( 1 === $n ? 'listing matches' : 'listings match' ) . ' the rules below' . ( $near ? ( 1 === $n ? ' (the nearest within ' : ' (the nearest ' . $n . ' within ' ) . dirs_miles_n( (int) $near[2] ) . ')' : '' )
		. ( 'prices_checked' === $pf ? ', each price read on the club’s own price list' : ', each checked on the venue’s own website' ) . ( $latest ? ' (most recently on ' . wp_date( 'j F Y', strtotime( $latest . ' 12:00:00' ) ) . ')' : '' ) . '.';
	return trim( ( $pre ?? '' ) . ( ! empty( $def['intro'] ) ? wp_strip_all_tags( (string) $def['intro'] ) . ' ' : '' ) . $s );
}
/** The "How this list is made" rules, generated from the definition (plain text lines). */
function dirs_guide_rules( $def ) {
	if ( ! empty( $def['rules'] ) ) {
		return (array) $def['rules'];
	}
	$f     = dirs_parse_filters( (array) ( $def['args'] ?? array() ) );
	$near  = dirs_guide_near( $def );
	$kinds = dirs_guide_kinds( $def );
	$noun  = 1 === count( $kinds ) ? (string) ( dirs_kind( $kinds[0] )['plural'] ?? dirs_n( 'many' ) ) : dirs_mixed_nouns()[1];
	$quals = array();
	foreach ( $f as $k => $v ) {
		if ( in_array( $k, array( 'kind', 'type', 'county', 'town', 'nation' ), true ) ) {
			continue;
		}
		foreach ( (array) $v as $x ) {
			$q = dirs_filter_qual( $k, 'yes' === $x ? null : $x );
			if ( '' !== $q ) {
				$quals[] = $q;
			}
		}
	}
	if ( isset( $f['type'] ) ) { // "links courses" (the course type says what they are)
		$tp   = array_map( function ( $x ) { return (string) ( dirs_cfg( 'types' )[ $x ][2] ?? $x ); }, (array) $f['type'] );
		$noun = dirs_and_list( $tp );
		unset( $f['type'] );
	}
	$where = isset( $f['county'] ) ? ' in ' . $f['county'] : ( isset( $f['town'] ) ? ' in ' . $f['town'] : ( isset( $f['nation'] ) ? ' in ' . dirs_countries()[ $f['nation'] ] : '' ) );
	if ( $near ) {
		$where = ' within ' . dirs_miles_n( (int) $near[2] ) . ' of ' . $near[3] . ' town centre in a straight line (the nearest ' . (int) ( $def['limit'] ?? dirs_cfg( 'guides.near_limit', 15 ) ) . ' are shown)';
	}
	$out   = array();
	$out[] = 'Includes ' . $noun . ( $quals ? ' ' . dirs_and_list( $quals ) : '' ) . $where . ', using the same rules as the filters on our listings page.';
	if ( ! empty( $def['claim'] ) ) {
		$out[] = 'Only courses whose own website calls them a “' . $def['claim'] . '” course; we record the club’s exact words.';
	}
	if ( $near ) {
		$out[] = 'Only listings whose map pin comes from the venue itself or an official source; approximate pins are left out.';
	}
	$out[] = 'Only listings whose details we have checked on the venue’s own website or price list, with the date of that check.';
	if ( ! empty( $def['fact'] ) ) {
		$out[] = 'Only listings with a ' . strtolower( dirs_price_label( (string) $def['fact'] ) ?: (string) $def['fact'] ) . ' price and the date it was read.';
	} else {
		$out[] = 'Only listings with a published price.';
	}
	$out[] = 'Closed venues and venues that are members or guests only are left out.';
	$out[] = dirs_guide_basis( $def );
	$mn    = (int) ( $def['min'] ?? dirs_cfg( 'guides.min', 5 ) );
	$out[] = 'A guide is only published when at least ' . $mn . ' ' . ( 1 === $mn ? 'listing qualifies' : 'listings qualify' ) . '. Nothing here is paid for, and there are no ratings.';
	return $out;
}
/** The filter or search page with the same rule (link from the box). */
function dirs_guide_same_url( $def ) {
	$near = dirs_guide_near( $def );
	$args = dirs_filter_args( dirs_parse_filters( (array) ( $def['args'] ?? array() ) ) );
	if ( $near && function_exists( 'dirs_search_url' ) ) {
		return add_query_arg( array_map( 'rawurlencode', array_merge( array( 'geodir_search' => 1, 'stype' => 'gd_place', 's' => '', 'snear' => $near[3] ), $args ) ), dirs_search_url() );
	}
	return dirs_places_url( $args );
}
/** The guide's extra card line: the guide's own price fact ("Twilight: £30 (read 8 Oct 2026)") and "Details checked Oct 2026". */
function dirs_guide_card_line( $def, $r ) {
	$fact = (string) ( $def['fact'] ?? '' );
	$bits = array();
	if ( 'adult_weekday_18' === ( $def['basis'] ?? '' ) && ! dirs_basis_day_stated( $r['green_fee_from_covers'] ?? '' ) ) {
		$bits[] = '<small class="ds-dayns">Day not stated</small>'; // MR round 4: never "any day"
	}
	if ( ! empty( $r['_why'] ) ) {
		$bits[] = '<b>Why it is here:</b> ' . esc_html( (string) $r['_why'] );
	}
	if ( '' !== $fact && null !== dirs_money( $r[ $fact ] ?? '' ) ) { // 0.3.25: never "Twilight: " with no or £0 value
		$pd     = dirs_v( $r, 'prices_checked' );
		if ( ! empty( $r['_old_fee'] ) && preg_match( '/^recheck (\d{4}-\d\d-\d\d)/', (string) get_post_meta( (int) $r['post_id'], '_dirs_cur_src', true ), $rc ) ) {
			$pd = $rc[1]; // MR round 5: current-season fee read on the club's site on this date
		}
		$flab   = 'adult_weekday_18' === ( $def['basis'] ?? '' ) ? 'Visitor green fee' : ( dirs_price_label( $fact ) ?: $fact );
		$bits[] = '<b>' . esc_html( $flab ) . ':</b> ' . esc_html( (string) dirs_money( $r[ $fact ] ) ) . ' <small>(' . esc_html( implode( ', ', array_filter( array( dirs_v( $r, 'price_season' ), 'read ' . wp_date( 'j M Y', strtotime( $pd . ' 12:00:00' ) ) ) ) ) ) . ')</small>';
	}
	// 0.3.55: 'source_link' guides link the club's own price page next to the fee (every row: fee, date, source).
	if ( ! empty( $def['source_link'] ) ) {
		$pu = (string) dirs_v( $r, 'prices_url' );
		if ( '' !== $pu && preg_match( '#^https?://#', $pu ) ) {
			$host   = preg_replace( '/^www\./', '', (string) wp_parse_url( $pu, PHP_URL_HOST ) );
			$bits[] = '<a href="' . esc_url( $pu ) . '" rel="nofollow noopener" target="_blank">' . esc_html( 'Price list on ' . $host ) . '<span class="ds-sr"> (opens in a new tab)</span></a>';
		}
	}
	// the card's own price line (dirs_price_rows) is always there: a guide only takes listings with a published price
	$ckd = substr( (string) dirs_v( $r, 'last_checked' ), 0, 10 );
	$ck  = preg_match( '/^\d{4}-\d\d-\d\d$/', $ckd ) ? wp_date( 'j M Y', strtotime( $ckd . ' 12:00:00' ) ) : ''; // MR round 5: exact date
	if ( '' !== $ck ) {
		$bits[] = esc_html( 'Details checked ' . $ck );
	}
	return $bits ? '<p class="ds-gfact">' . implode( ' <span aria-hidden="true">·</span> ', $bits ) . '</p>' : '';
}

add_filter( 'query_vars', function ( $v ) {
	$v[] = 'dirs_guide';
	return $v;
} );
add_action( 'parse_request', function ( $wp ) {
	if ( preg_match( '#^' . preg_quote( dirs_guides_path(), '#' ) . '(?:/([a-z0-9-]+))?/?$#', (string) $wp->request, $m ) ) {
		$wp->query_vars = array( 'dirs_guide' => '' !== ( $m[1] ?? '' ) ? $m[1] : '_index' );
	}
	if ( preg_match( '#^9-hole-golf/?$#', (string) $wp->request ) && dirs_nine_index_on() ) {
		$wp->query_vars = array( 'dirs_guide' => '_nine' );
	}
}, 5 );


/**
 * 0.3.65 (MR round 8): the only fee a 9-hole guide card may show. A 9-hole visitor fee (green_fee_9) with a dated
 * re-check on the club's own site: post meta _dirs_fee9 (price), _dirs_fee9_season (the club's season wording) and
 * _dirs_fee9_recheck = "YYYY-MM-DD https://club-site/page" (log: research/r8c/confirmed.tsv, excluded.csv).
 * Never the 18-hole headline price, never a fee whose season has ended. Returns array( money, date, url ) or null.
 */
function dirs_nine_fee( $r ) {
	$id = (int) ( $r['post_id'] ?? 0 );
	$m  = dirs_money( get_post_meta( $id, '_dirs_fee9', true ) ); // 0.3.66: re-checked 9-hole fee only (never green_fee_9 as imported)
	if ( ! $id || null === $m || get_post_meta( $id, '_dirs_fee9_season_ended', true ) ) { // the 9-hole fee's own season (the headline fee's _dirs_season_ended is separate)
		return null;
	}
	$end = (string) get_post_meta( $id, '_dirs_fee9_end', true ); // the club's stated season end, where it gives one
	if ( preg_match( '/^\d{4}-\d\d-\d\d$/', $end ) && $end < wp_date( 'Y-m-d' ) ) {
		return null; // season over: back to "check with the club" until re-checked
	}
	if ( ! preg_match( '#^(\d{4}-\d\d-\d\d) (https?://\S+)$#', trim( (string) get_post_meta( $id, '_dirs_fee9_recheck', true ) ), $x ) ) {
		return null;
	}
	$hs = preg_replace( '/^www\./', '', strtolower( (string) wp_parse_url( (string) dirs_v( $r, 'website' ), PHP_URL_HOST ) ) );
	$hp = preg_replace( '/^www\./', '', strtolower( (string) wp_parse_url( $x[2], PHP_URL_HOST ) ) );
	return ( '' !== $hs && $hs === $hp ) ? array( (string) $m, $x[1], $x[2], (string) get_post_meta( $id, '_dirs_fee9_season', true ) ) : null;
}
/** 9-hole card: no number (A to Z, not a ranking) and only the re-checked 9-hole fee, else "not published". */
function dirs_nine_card( $card, $r ) {
	$card = preg_replace( '#<span class="ds-num"[^>]*>\d+</span>#', '', $card, 1 );
	$card = preg_replace( '#<span class="ds-sr">\d+\. </span>#', '', $card, 1 );
	$f    = dirs_nine_fee( $r );
	if ( $f ) {
		$dd = esc_html( $f[0] ) . ' <small class="dz-fc"><span class="dz-dot" aria-hidden="true">· </span>' . esc_html( '' !== $f[3] ? $f[3] . ', ' : '' ) . 'read on <a href="' . esc_url( $f[2] ) . '" rel="nofollow noopener" target="_blank">the club’s site<span class="ds-sr"> (opens in a new tab)</span></a> ' . esc_html( wp_date( 'j M Y', strtotime( $f[1] . ' 12:00:00' ) ) ) . '</small>';
		$GLOBALS['dirs_nine_counts']['fee'] = ( $GLOBALS['dirs_nine_counts']['fee'] ?? 0 ) + 1;
		$new = '<div><dt>9-hole visitor fee</dt><dd>' . $dd . '</dd></div>';
	} else {
		// MR round 8b: small, muted line; the club's own green-fee page, else its home page
		$pu   = (string) dirs_v( $r, 'prices_url' );
		$site = preg_match( '#^https?://#', $pu ) ? $pu : (string) dirs_v( $r, 'website' );
		$txt  = '9-hole fee: check with the club';
		$new  = '<div class="ds-n9"><dt class="ds-sr">9-hole fee</dt><dd><small class="ds-n9-chk">' . ( preg_match( '#^https?://#', $site ) ? '<a href="' . esc_url( $site ) . '" rel="nofollow noopener" target="_blank">' . esc_html( $txt ) . '<span class="ds-sr"> (club’s own site, opens in a new tab)</span></a>' : esc_html( $txt ) ) . '</small></dd></div>';
		$GLOBALS['dirs_nine_counts']['none'] = ( $GLOBALS['dirs_nine_counts']['none'] ?? 0 ) + 1;
	}
	$n    = 0;
	if ( ! $f ) { // MR round 8b: the course name and holes lead; the muted "check with the club" line goes last
		$card = preg_replace( '#<div><dt>(?:Green fee from|Visitor green fee|From)</dt><dd>.*?</dd></div>#s', '', $card, 1 );
		$card = preg_replace( '#</dl>#', $new . '</dl>', $card, 1, $n );
	}
	$card = $n ? $card : preg_replace( '#<div><dt>(?:Green fee from|Visitor green fee|From)</dt><dd>.*?</dd></div>#s', $new, $card, 1, $n );
	if ( ! $n ) {
		$card = preg_replace( '#<dl class="ds-facts">#', '<dl class="ds-facts">' . $new, $card, 1 );
	}
	return $card;
}
add_action( 'wp_head', function () { // MR round 8b: small, muted "9-hole fee: check with the club"
	if ( '' !== (string) get_query_var( 'dirs_guide' ) ) {
		echo '<style>.ds-n9{background:none!important;padding:0!important;margin:2px 0 0!important;border:0!important}.ds-n9 dd{margin:0}.ds-n9-chk{font-size:.8rem;font-weight:400;color:#5b6660}.ds-n9-chk a{color:#5b6660;text-decoration:underline}</style>';
	}
}, 99 );
/** 0.3.65 (MR round 8): a /9-hole-golf/ index only once guides.nine_index_min (25) county 9-hole pages are live. */
function dirs_nine_pages() {
	return array_filter( dirs_guides_live_list(), function ( $x ) { return 'nine' === ( $x[3] ?? '' ); } );
}
function dirs_nine_index_on() {
	return count( dirs_nine_pages() ) >= (int) dirs_cfg( 'guides.nine_index_min', 25 );
}
function dirs_nine_index_url() {
	return home_url( user_trailingslashit( '9-hole-golf' ) );
}

/** Print a full page (header, main, footer) with the given head extras. */
function dirs_guide_page( $title, $desc, $url, $ld, $html ) {
	add_filter( 'pre_get_document_title', function () use ( $title ) { return $title . ' | ' . dirs_site_name(); }, 2000 );
	remove_action( 'wp_head', 'blockstrap_default_meta_description' );
	remove_action( 'wp_head', 'rel_canonical' );
	add_action( 'wp_head', function () use ( $title, $desc, $url, $ld ) {
		printf( '<meta name="description" content="%s">' . "\n", esc_attr( wp_html_excerpt( $desc, 230, '…' ) ) );
		printf( '<link rel="canonical" href="%s">' . "\n", esc_url( $url ) );
		printf( '<meta property="og:title" content="%s">' . "\n" . '<meta property="og:description" content="%s">' . "\n" . '<meta property="og:url" content="%s">' . "\n" . '<meta property="og:type" content="website">' . "\n", esc_attr( $title ), esc_attr( wp_html_excerpt( $desc, 230, '…' ) ), esc_url( $url ) );
		echo '<script type="application/ld+json">' . dirs_json_script( $ld ) . "</script>\n"; // phpcs:ignore -- hex-escaped JSON
	}, 3 );
	add_action( 'wp_enqueue_scripts', function () {
		dirs_enqueue_js( 'dirs-listings', 'assets/js/listings.js', array( 'dirs' ) );
	}, 30 );
	status_header( 200 );
	nocache_headers();
	$out  = do_blocks( '<!-- wp:template-part {"slug":"header","tagName":"header","className":"site-header ds-site-header"} /-->' );
	$out .= '<main class="wp-block-group ds-main" id="main">' . $html . '</main>';
	$out .= do_blocks( '<!-- wp:dirs/site-footer /-->' );
	echo '<!DOCTYPE html><html ' . get_language_attributes() . '><head><meta charset="' . esc_attr( get_bloginfo( 'charset' ) ) . '">'; // phpcs:ignore
	echo '<meta name="viewport" content="width=device-width, initial-scale=1">';
	echo '<title>' . esc_html( wp_get_document_title() ) . '</title>';
	wp_head();
	echo '</head><body class="' . esc_attr( implode( ' ', get_body_class( 'ds-listing-body ds-guide-page' ) ) ) . '">';
	wp_body_open();
	echo $out; // phpcs:ignore -- escaped when built
	wp_footer();
	echo '</body></html>';
	exit;
}

add_action( 'template_redirect', function () {
	$slug = (string) get_query_var( 'dirs_guide' );
	if ( '' === $slug ) {
		return;
	}
	$crumb_home = '<a href="' . esc_url( home_url( '/' ) ) . '">Home</a> <span aria-hidden="true">›</span> ';
	if ( '_nine' === $slug && dirs_nine_index_on() ) {
		$t  = '9-hole golf courses by county';
		$h  = '<div class="ds ds-list-page ds-guide"><div class="ds-wrap"><nav class="ds-crumb" aria-label="Breadcrumb">' . $crumb_home . '<span aria-current="page">' . esc_html( $t ) . '</span></nav><div class="ds-ttl"><h1>' . esc_html( $t ) . '</h1></div><ul>';
		foreach ( dirs_nine_pages() as $s9 => $x ) {
			$h .= '<li><a href="' . esc_url( dirs_guide_url( $s9 ) ) . '">' . esc_html( $x[0] ) . '</a> (' . (int) $x[2] . ')</li>';
		}
		dirs_guide_page( $t, 'County guides to 9-hole golf courses, each fact checked on the club’s own site.', dirs_nine_index_url(), array(), $h . '</ul></div></div>' );
	}
	$g          = '_index' === $slug ? null : dirs_guide_live( $slug );
	$live       = '_index' === $slug ? dirs_guides_live_list() : array();
	if ( ( '_index' === $slug && ! $live ) || ( '_index' !== $slug && ! $g ) ) {
		global $wp_query;
		$wp_query->set_404();
		status_header( 404 );
		nocache_headers();
		include get_query_template( '404' );
		exit;
	}
	if ( '_index' === $slug ) {
		$title = 'Guides: lists made from checked facts';
		$url   = dirs_guide_url();
		$desc  = count( $live ) . ' lists of ' . dirs_n( 'many' ) . ', each made from facts checked on the venues’ own websites, with the rules and the order stated on every list.';
		$li    = '';
		$items = array();
		foreach ( $live as $s => $x ) {
			$li     .= '<li><a href="' . esc_url( dirs_guide_url( $s ) ) . '">' . esc_html( $x[0] ) . '</a> <span>' . esc_html( $x[2] . ' listed' . ( $x[1] ? ', checked ' . dirs_month_label( $x[1] ) : '' ) ) . '</span></li>';
			$items[] = array( '@type' => 'ListItem', 'position' => count( $items ) + 1, 'url' => dirs_guide_url( $s ), 'name' => $x[0] );
		}
		$ld   = array( '@context' => 'https://schema.org', '@graph' => array(
			array( '@type' => 'ItemList', 'name' => $title, 'url' => $url, 'numberOfItems' => count( $items ), 'itemListElement' => $items ),
			array( '@type' => 'BreadcrumbList', 'itemListElement' => array(
				array( '@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => home_url( '/' ) ),
				array( '@type' => 'ListItem', 'position' => 2, 'name' => 'Guides' ),
			) ),
		) );
		$html = '<div class="ds ds-list-page ds-guide ds-guides"><div class="ds-wrap"><nav class="ds-crumb" aria-label="Breadcrumb">' . $crumb_home . '<span aria-current="page">Guides</span></nav>'
			. '<div class="ds-ttl"><h1>' . esc_html( $title ) . '</h1></div><p class="ds-intro">' . esc_html( $desc ) . '</p><ul class="ds-guidelist">' . $li . '</ul></div></div>';
		dirs_guide_page( $title, $desc, $url, $ld, $html );
	}
	list( $def, $rows ) = $g;
	$title = (string) $def['title'];
	$intro = dirs_guide_intro( $def, $rows );
	$url   = dirs_guide_url( $slug );
	$items = array();
	foreach ( $rows as $i => $r ) {
		$items[] = array( '@type' => 'ListItem', 'position' => $i + 1, 'url' => get_permalink( $r['post_id'] ), 'name' => html_entity_decode( (string) $r['post_title'], ENT_QUOTES ) );
	}
	$ld = array( '@context' => 'https://schema.org', '@graph' => array(
		array( '@type' => 'ItemList', 'name' => $title, 'url' => $url, 'numberOfItems' => count( $items ), 'itemListElement' => $items ),
		array( '@type' => 'BreadcrumbList', 'itemListElement' => array(
			array( '@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => home_url( '/' ) ),
			array( '@type' => 'ListItem', 'position' => 2, 'name' => 'Guides', 'item' => dirs_guide_url() ),
			array( '@type' => 'ListItem', 'position' => 3, 'name' => $title ),
		) ),
	) );
	$near = dirs_guide_near( $def );
	$ctx  = array( 'f' => dirs_parse_filters( (array) ( $def['args'] ?? array() ) ), 'loc' => (bool) $near, 'lat' => $near ? (float) $near[0] : null, 'lon' => $near ? (float) $near[1] : null, 'dist' => $near ? (float) $near[2] : 0 );
	$li   = '';
	foreach ( $rows as $i => $r ) {
		$card = dirs_result_card( $r, $i + 1, $ctx );
		if ( 'adult_weekday_18' === ( $def['basis'] ?? '' ) ) { // MR round 5: the ranked fee is named for what it is
			$card = str_replace( '<dt>Green fee from</dt>', '<dt>Visitor green fee</dt>', $card );
		}
		if ( 'nine' === ( $def['tpl'] ?? '' ) ) {
			$card = dirs_nine_card( $card, $r );
		}
		$li .= preg_replace( '#</li>$#', dirs_guide_card_line( $def, $r ) . '</li>', $card );
	}
	$rules = '';
	foreach ( dirs_guide_rules( $def ) as $x ) {
		$rules .= '<li>' . esc_html( $x ) . '</li>';
	}
	$html  = '<div class="ds ds-list-page ds-guide"><div class="ds-wrap">';
	$html .= '<nav class="ds-crumb" aria-label="Breadcrumb">' . $crumb_home . '<a href="' . esc_url( dirs_guide_url() ) . '">Guides</a> <span aria-hidden="true">›</span> <span aria-current="page">' . esc_html( $title ) . '</span></nav>';
	$basis = dirs_basis_label( $def );
	$html .= '<div class="ds-ttl"><h1>' . esc_html( $title ) . '</h1></div>' . ( $basis ? '<p class="ds-basis">' . esc_html( $basis ) . '</p>' : '' ) . ( '' !== ( $gdl = dirs_guide_dated_line( $def, $rows ) ) ? '<p class="ds-gdated">' . esc_html( $gdl ) . '</p>' : '' ) . '<p class="ds-intro">' . esc_html( $intro ) . '</p>';
	$html .= '<p class="ds-count" id="ds-count"><b>' . esc_html( count( $rows ) ) . '</b> in this guide</p>';
	$html .= 'nine' === ( $def['tpl'] ?? '' ) ? '<ul class="ds-list">' . $li . '</ul>' : '<ol class="ds-list">' . $li . '</ol>';
	$html .= '<section class="ds-guidehow" aria-labelledby="ds-gh"><h2 id="ds-gh">How this list is made</h2><ul>' . $rules . '</ul>'
		. '<p>Prices change, so check with the venue before you travel. <a href="' . esc_url( dirs_guide_same_url( $def ) ) . '">See the same search with all filters</a>.</p></section>';
	$html .= dirs_guide_more_html( $def, $slug );
	$html .= '</div></div>';
	dirs_guide_page( $title, $intro, $url, $ld, $html );
}, 5 );

/**
 * 0.3.58 (MR round 2): links from a county page to that county's guides. Nothing is shown unless guides are on
 * (guides.live, or the test preview), and only guides that pass guides.min (dirs_guides_live_list).
 */
function dirs_county_guides_html( $county, $skip = '' ) {
	if ( '' === $county || ! dirs_guides_on() ) {
		return '';
	}
	$all = dirs_guides_all();
	$li  = '';
	foreach ( dirs_guides_live_list() as $slug => $x ) {
		if ( $slug !== $skip && isset( $all[ $slug ] ) && 'county' === ( $all[ $slug ]['per'] ?? '' ) && 0 === strcasecmp( (string) ( $all[ $slug ]['area'] ?? '' ), $county ) ) {
			$li .= '<li><a href="' . esc_url( dirs_guide_url( $slug ) ) . '">' . esc_html( $x[0] ) . '</a></li>';
		}
	}
	return '' === $li ? '' : '<section class="ds-cguides" aria-labelledby="ds-cguides-h"><h2 id="ds-cguides-h">' . esc_html( 'Guides for ' . $county ) . '</h2><ul>' . $li . '</ul></section>';
}

/** MR round 3: SQL test for "adult visitor, weekday, 18 holes" from the club's own wording of the stored fee. */
function dirs_basis_sql( $t, $c = null ) {
	// MR round 4 (blended, PENDING Damon: research/decisions-pending.md):
	//  - never another basis (junior, twilight, 9/12/27 holes, winter, society, with member, group / per pair ...)
	//  - day: weekday stated, or no day named at all ("day not stated" on the page); a weekend or named-day rate is out
	//  - holes: 18 stated, or our data shows ONE 18-hole course and no other layout (holes_inferred, data only)
	$c = $c ? $c : "LOWER(COALESCE({$t}.green_fee_from_covers, ''))";
	return "( {$c} NOT REGEXP '" . dirs_basis_excl_re() . "'"
		. " AND ( {$c} REGEXP '" . dirs_basis_wd_re() . "' OR {$c} NOT REGEXP '" . dirs_basis_day_re() . "' )"
		. " AND ( {$c} REGEXP '18[- ]?holes?' OR " . dirs_single18_sql( $t ) . ' ) )';
}
function dirs_single18_sql( $t ) {
	return "( {$t}.holes = '18' AND {$t}.course_count = '1' AND COALESCE({$t}.par3_course, '') <> 'yes' AND COALESCE({$t}.course_fees, '') NOT LIKE '%\n%' )";
}
function dirs_basis_excl_re() { return 'junior|senior|student|under [0-9]|twilight|after [0-9]|[^0-9]9[- ]?holes?|^9[- ]?holes?|12[- ]?holes?|27[- ]?holes?|36[- ]?holes?|winter|society|county card|with (a )?member|member.s guest|group|2[- ]?ball|two[- ]ball|4[- ]?ball|per pair|couple|day ticket|all day|early bird|dawn|off[- ]?peak|midday|noon|[0-9] ?(am|pm)|[0-9][:.][0-9]{2}'; } // MR round 4: time-band rates (early bird, from 2pm, 10am-12pm) are a different basis
function dirs_basis_wd_re() { return 'weekday|week day|midweek|mon(day)?[ ]*(to|-|–)[ ]*(thu|fri)'; }
function dirs_basis_day_re() { return 'weekend|saturday|sunday|bank holiday|monday|tuesday|wednesday|thursday|friday|[[:<:]](mon|tue|tues|wed|thu|thur|thurs|fri|sat|sun)[[:>:]]'; }
/** true when the club's wording names the weekday basis; false = "day not stated" */
function dirs_basis_day_stated( $covers ) {
	return (bool) preg_match( '/' . str_replace( '/', '\/', dirs_basis_wd_re() ) . '/iu', (string) $covers );
}
function dirs_basis_label( $def ) {
	return 'adult_weekday_18' === ( $def['basis'] ?? '' ) ? 'Ranked on adult visitor 18-hole green fees (weekday, or day not stated) from each club’s own site.' : '';
}
/** MR round 3: "X of Y courses in [area] have a dated fee" + last updated, for every guide. */
function dirs_guide_dated_line( $def, $rows ) {
	$latest = '';
	foreach ( $rows as $r ) {
		foreach ( array( 'prices_checked', 'last_checked' ) as $f ) {
			$d = substr( (string) dirs_v( $r, $f ), 0, 10 );
			$latest = preg_match( '/^\d{4}-\d\d-\d\d$/', $d ) && $d > $latest ? $d : $latest;
		}
	}
	if ( 'nine' === ( $def['tpl'] ?? '' ) ) { // MR round 8b: no "X of Y have a dated fee" on 9-hole pages
		$n = 0;
		foreach ( $rows as $r ) { $n += dirs_nine_fee( $r ) ? 1 : 0; }
		return $n ? $n . ' of ' . count( $rows ) . ' courses list a checked 9-hole fee.' . ( '' !== $latest ? ' Last checked ' . wp_date( 'j M Y', strtotime( $latest . ' 12:00:00' ) ) . '.' : '' ) : '';
	}
	if ( dirs_guide_near( $def ) ) {
		$x = 0;
		foreach ( $rows as $r ) { $x += preg_match( '/^\d{4}-\d\d-\d\d$/', (string) dirs_v( $r, 'prices_checked' ) ) ? 1 : 0; }
		$s = $x . ' of the ' . count( $rows ) . ' courses in this guide have a dated fee.';
	} else {
		// every golf course in the area (not just this guide's subset), so the line reads the same on each guide
		$ga = array( 'kind' => array( 'golf' ) );
		if ( 'county' === ( $def['per'] ?? '' ) && ! empty( $def['args']['county'] ) ) { $ga['county'] = $def['args']['county']; }
		if ( 'nation' === ( $def['per'] ?? '' ) && ! empty( $def['args']['nation'] ) ) { $ga['nation'] = $def['args']['nation']; }
		list( $x, $y ) = dirs_guide_dated_counts( array( 'args' => $ga ) );
		$s = $x . ' of ' . $y . ' golf ' . ( 1 === $y ? 'course' : 'courses' ) . ' in ' . (string) ( $def['area'] ?? 'the UK' ) . ' ' . ( 1 === $x ? 'has' : 'have' ) . ' a dated fee.';
	}
	return $s . ( $latest ? ' Last checked ' . wp_date( 'j M Y', strtotime( $latest . ' 12:00:00' ) ) . '.' : '' );
}
/** MR round 3: "More golf in [county]" on a guide: that county's other live guides. */
function dirs_guide_more_html( $def, $slug ) {
	if ( 'county' !== ( $def['per'] ?? '' ) || empty( $def['area'] ) ) {
		return '';
	}
	$h = dirs_county_guides_html( (string) $def['area'], $slug );
	return '' === $h ? '' : str_replace( array( 'Guides for ', 'ds-cguides-h' ), array( 'More golf in ', 'ds-gmore-h' ), $h );
}
