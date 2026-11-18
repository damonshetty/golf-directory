<?php
/**
 * Typo-tolerant listing search.
 *
 * - Compact JSON index of published venues: /wp-json/dirs/v1/search-index?v=<sig>
 *   { v, b (venue URL base), c [counties], t [type labels], r [[id, name, town, county#, outward postcode, type#, slug], ...],
 *     k (1.5.47 club hubs: { tw, ta, gw, l [[slug, name, waters, hub path, core, alt, type words, type initials, abbreviations, counties]] }),
 *     l (1.5.48 lakes: [[row index, lake name, distinctive words]]), lg (ignored lake words), a (1.5.48 areas: [[name, county, path, venues, 0 county / 1 town]]) }
 *   Built live from the database and cached (transient). The version <sig> is a checksum of the indexed columns of every
 *   published venue, re-checked at most once a minute and immediately when a venue is saved/deleted, so venues added by any
 *   route (admin, import, WP-CLI or SQL) appear without a manual rebuild. Browsers cache the index per version (HTTP cache only since 1.5.31).
 * - assets/js/fuzzy.js (matcher, no library) + assets/js/search.js (as-you-type suggestions, ARIA combobox) in both search boxes.
 * - dirs_fuzzy_suggest(): the same matcher in PHP, used for "Did you mean …?" on a search with no results.
 * Postcode, town and near-me search are untouched: the suggestions only act when the user picks one.
 * 1.5.48 (inc/search-plus.php): lake names, typo matches, areas and local postcode lookup.
 */
defined( 'ABSPATH' ) || exit;

/** SQL column expressions for the index: county (custom field, else GD region) and sub-unit names (fields.subunits). */
function dirs_sidx_cols() {
	$su = (string) dirs_field( 'subunits' );
	return array(
		'county' => dirs_col( 'county' ) ? 'd.county' : 'd.region',
		'subs'   => ( '' !== $su && dirs_col( $su ) ) ? 'd.`' . esc_sql( $su ) . '`' : "''",
	);
}

/** Checksum of what the index contains (published venues' ID, title, slug, town, county, postcode, type). */
function dirs_sidx_sig() {
	$sig = get_transient( 'dirs_sidx_sig' );
	if ( is_string( $sig ) && '' !== $sig ) {
		return $sig;
	}
	global $wpdb;
	$J   = dirs_join( true ); // 0.1.2: closed courses stay in the name index (findable by name)
	$X   = dirs_sidx_cols();
	$row = $wpdb->get_row( "SELECT COUNT(*) AS n, BIT_XOR(CRC32(CONCAT_WS('|', p.ID, p.post_title, p.post_name, d.city, {$X['county']}, d.zip, d.default_category, d.post_category, {$X['subs']}, d.region))) AS x FROM $J", ARRAY_A );
	// 1.5.47: the club index (club hubs, inc/club-search.php) rides in the same file, so its checksum is part of the version.
	$ch  = function_exists( 'dirs_club_search_index' ) ? dirs_club_search_index()['h'] : '';
	$gz  = DIRS_DIR . '/inc/data/uk-places-nations.php'; // 1.5.55: the places gazetteer rides in the index too
	$gn  = DIRS_DIR . '/inc/data/ni-places-osni.php'; // 0.1.2: NI towns and villages (OSNI)
	$gt  = DIRS_DIR . '/inc/data/uk-towns-osm.php'; // 0.3.4: UK cities and towns (OSM)
	$cl  = function_exists( 'dirs_closed_ids' ) ? implode( ',', dirs_closed_ids() ) : ''; // 0.1.2: area counts leave closed courses out
	$sig = substr( md5( ( $row['n'] ?? 0 ) . ':' . ( $row['x'] ?? 0 ) . ':9:' . $ch . ':' . ( is_file( $gz ) ? filemtime( $gz ) : 0 ) . ':' . ( is_file( $gn ) ? filemtime( $gn ) : 0 ) . ':' . ( is_file( $gt ) ? filemtime( $gt ) : 0 ) . ':' . md5( $cl ) ), 0, 10 ); // 0.3.31 ':9:' = island post town aliases (Arran -> Isle of Arran); 0.3.0 ':8:' = row labels show non-golf kinds; 0.1.2 ':7:' = rows carry a closed flag; 1.5.48: ':4:' = index with lakes, areas and search synonyms; 1.5.55 ':6:' = 1.5.59 NI short county aliases (Down, Antrim)
	set_transient( 'dirs_sidx_sig', $sig, MINUTE_IN_SECONDS );
	return $sig;
}

function dirs_sidx_flush() {
	delete_transient( 'dirs_sidx_sig' );
}
foreach ( array( 'save_post_gd_place', 'deleted_post', 'trashed_post', 'untrashed_post', 'transition_post_status', 'geodir_post_saved' ) as $dirs_h ) {
	add_action( $dirs_h, 'dirs_sidx_flush' );
}
unset( $dirs_h );

/** Outward code ("OX5 2RG" -> "OX5"); '' when the postcode is not a UK format. */
function dirs_outward( $zip ) {
	$z = strtoupper( preg_replace( '/\s+/', '', (string) $zip ) );
	return preg_match( '/^([A-Z]{1,2}\d[A-Z\d]?)(\d[A-Z]{2})$/', $z, $m ) ? $m[1] : ( preg_match( '/^[A-Z]{1,2}\d[A-Z\d]?$/', $z ) ? $z : '' );
}

/**
 * 1.5.48: file copy of a cached table, as a PHP file under wp-content/cache/dirs/ named by its version, so PHP's opcode
 * cache keeps it in memory and a search page reads it almost free (unserializing the transient took 3+ ms per table).
 * Falls back to the transient when the folder is not writable. Old versions are deleted when a new one is written.
 */
function dirs_fc_file( $name, $ver ) {
	return WP_CONTENT_DIR . '/cache/dirs/' . $name . '-' . preg_replace( '/[^a-z0-9]/', '', strtolower( (string) $ver ) ) . '.php';
}
function dirs_fc_get( $name, $ver ) {
	$f = dirs_fc_file( $name, $ver );
	if ( is_file( $f ) ) {
		$d = include $f;
		if ( is_array( $d ) ) {
			return $d;
		}
	}
	return null;
}
function dirs_fc_put( $name, $ver, $data ) {
	$dir = WP_CONTENT_DIR . '/cache/dirs';
	if ( ! wp_mkdir_p( $dir ) || ! is_writable( $dir ) ) {
		return;
	}
	if ( ! is_file( $dir . '/index.php' ) ) {
		@file_put_contents( $dir . '/index.php', "<?php\n// Silence is golden.\n" ); // phpcs:ignore
	}
	$f   = dirs_fc_file( $name, $ver );
	$tmp = $f . '.' . wp_generate_password( 6, false, false ) . '.tmp';
	if ( false === @file_put_contents( $tmp, "<?php\ndefined( 'ABSPATH' ) || exit;\nreturn " . var_export( $data, true ) . ";\n" ) ) { // phpcs:ignore
		return;
	}
	@rename( $tmp, $f ); // phpcs:ignore
	foreach ( (array) glob( $dir . '/' . $name . '-*.php' ) as $old ) {
		if ( $old !== $f ) {
			@unlink( $old ); // phpcs:ignore
		}
	}
}

function dirs_search_index() {
	static $mem = null; // 1.5.48: once per request, from the opcode-cached file copy when there is one
	$sig = dirs_sidx_sig();
	if ( null !== $mem && $mem['v'] === $sig ) {
		return $mem;
	}
	$fc = dirs_fc_get( 'sidx', $sig );
	if ( $fc && ( $fc['v'] ?? '' ) === $sig ) {
		return $mem = $fc;
	}
	$cached = get_transient( 'dirs_search_index' );
	if ( is_array( $cached ) && ( $cached['v'] ?? '' ) === $sig ) {
		dirs_fc_put( 'sidx', $sig, $cached );
		return $mem = $cached;
	}
	global $wpdb;
	$J     = dirs_join( true ); // 0.1.2: closed courses stay findable by name
	$X     = dirs_sidx_cols();
	$rows  = $wpdb->get_results( "SELECT p.ID, p.post_title, p.post_name, d.city, {$X['county']} AS county, d.zip, d.default_category, d.post_category, {$X['subs']} AS lake_names FROM $J ORDER BY p.post_title ASC, p.ID ASC", ARRAY_A ); // lake_names = the sub-unit names (historic key)
	$c     = array();
	$t     = array();
	$r     = array();
	$shut  = array_flip( function_exists( 'dirs_closed_ids' ) ? dirs_closed_ids() : array() );
	foreach ( $rows as $row ) {
		$county = trim( (string) $row['county'] );
		$type   = dirs_vtype( $row );
		if ( '' !== $county && ! isset( $c[ $county ] ) ) {
			$c[ $county ] = count( $c );
		}
		if ( '' !== $type && ! isset( $t[ $type ] ) ) {
			$t[ $type ] = count( $t );
		}
		$r[] = array(
			(int) $row['ID'],
			html_entity_decode( $row['post_title'], ENT_QUOTES, 'UTF-8' ),
			trim( (string) $row['city'] ),
			'' !== $county ? $c[ $county ] : -1,
			dirs_outward( $row['zip'] ),
			'' !== $type ? $t[ $type ] : -1,
			rawurldecode( (string) $row['post_name'] ),
			isset( $shut[ (int) $row['ID'] ] ) ? 1 : 0, // 0.1.2: closed now (suggested only when its name is typed)
		);
	}
	$base = trailingslashit( wp_make_link_relative( get_post_type_archive_link( 'gd_place' ) ?: home_url( '/' . dirs_places_path() . '/' ) ) );
	$idx  = array( 'v' => $sig, 'b' => $base, 'c' => array_keys( $c ), 't' => array_keys( $t ), 'r' => $r );
	if ( function_exists( 'dirs_sp_lake_rows' ) ) { // 1.5.48 SEARCH-UPGRADE: lakes (l, lg) and town/county pages (a), inc/search-plus.php
		$idx['l']  = dirs_sp_lake_rows( $rows );
		$idx['lg'] = dirs_sp_lake_generic();
		$idx['a']  = dirs_sp_area_rows();
	}
	if ( function_exists( 'dirs_club_search_index' ) ) { // 1.5.47: club hubs for the suggestions ("Club" rows)
		$k = dirs_club_search_index();
		unset( $k['h'] );
		$idx['k'] = $k;
	}
	set_transient( 'dirs_search_index', $idx, DAY_IN_SECONDS );
	dirs_fc_put( 'sidx', $sig, $idx );
	return $mem = $idx;
}

/** Venue URL from an index row (permalinks are /places/<slug>/; falls back to get_permalink for anything else). */
function dirs_sidx_url( $idx, $row ) {
	return '' !== $row[6] ? home_url( $idx['b'] . rawurlencode( $row[6] ) . '/' ) : get_permalink( $row[0] );
}

add_action( 'rest_api_init', function () {
	register_rest_route( 'dirs/v1', '/search-index', array(
		'methods'             => 'GET',
		'permission_callback' => '__return_true',
		'callback'            => function ( $req ) {
			$idx = dirs_search_index();
			$res = new WP_REST_Response( function_exists( 'dirs_sp_js_index' ) ? dirs_sp_js_index( $idx ) : $idx ); // 1.5.48: compact lakes / areas for the browser
			// Versioned URL: cache for a long time when ?v= is the current version, otherwise briefly.
			$res->header( 'Cache-Control', $req->get_param( 'v' ) === $idx['v'] ? 'public, max-age=2592000, immutable' : 'public, max-age=60' );
			$res->header( 'Vary', 'Accept-Encoding' );
			return $res;
		},
	) );
} );

/**
 * gzip the index response (Apache here only deflates text types); skipped if the client does not accept gzip.
 * 1.5.45 (REVIEW-1544 SHOULD-8): the map points feed too (about 5x smaller), unless the server already compresses it.
 */
add_filter( 'rest_pre_serve_request', function ( $served, $result, $request ) {
	if ( $served || ! in_array( $request->get_route(), array( '/dirs/v1/search-index', '/dirs/v1/points' ), true ) || headers_sent() || ! function_exists( 'gzencode' ) ) {
		return $served;
	}
	if ( ! ( $result instanceof WP_REST_Response ) || 200 !== $result->get_status() ) {
		return $served;
	}
	header( 'Vary: Accept-Encoding', false );
	if ( false === stripos( (string) ( $_SERVER['HTTP_ACCEPT_ENCODING'] ?? '' ), 'gzip' ) || ini_get( 'zlib.output_compression' ) ) {
		return $served;
	}
	$body = wp_json_encode( $result->get_data(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
	header( 'Content-Encoding: gzip' );
	header( 'Content-Type: application/json; charset=UTF-8' );
	echo gzencode( $body, 6 ); // phpcs:ignore
	return true;
}, 10, 3 );

/** Scripts: fuzzy matcher + suggestions, on every front-end page that has a search box (they are only ~10 KB and load the index on first use). */
add_action( 'wp_enqueue_scripts', function () {
	dirs_enqueue_js( 'dirs-fuzzy', 'assets/js/fuzzy.js' );
	dirs_enqueue_js( 'dirs-search', 'assets/js/search.js', array( 'dirs-fuzzy' ) );
	$v = dirs_sidx_sig();
	wp_localize_script( 'dirs-search', 'DIRSS', array(
		'v'    => $v,
		'url'  => add_query_arg( 'v', $v, rest_url( 'dirs/v1/search-index' ) ),
		'iw'   => function_exists( 'dirs_sp_intent_js' ) ? dirs_sp_intent_js() : array(), // intent words (directory-config.php search.intent)
		'syn'  => function_exists( 'dirs_sp_synonyms' ) ? array_fill_keys( array_keys( dirs_sp_synonyms() ), 1 ) : array(),
		// site-wide nouns (not a kind page's "driving ranges"): the suggestions search everything
		'noun' => dirs_ucfirst( (string) dirs_cfg( 'nouns.many', 'listings' ) ),
		'sub'  => (array) dirs_cfg( 'nouns.subunit', array( 'part', 'parts' ) ),
		'n1'   => (string) dirs_cfg( 'nouns.one', 'listing' ),
		'nm'   => (string) dirs_cfg( 'nouns.many', 'listings' ),
		'grp'  => function_exists( 'dirs_club_noun' ) ? array( dirs_club_noun(), dirs_club_noun( true ) ) : array( 'group', 'groups' ),
	) );
}, 25 );

/* ---------- matcher (same rules as assets/js/fuzzy.js) ---------- */

function dirs_fz_norm( $s ) {
	$s = html_entity_decode( (string) $s, ENT_QUOTES, 'UTF-8' );
	$s = function_exists( 'remove_accents' ) ? remove_accents( $s ) : $s;
	$s = mb_strtolower( $s, 'UTF-8' );
	$s = preg_replace( "/['’‘`´]/u", '', $s );
	$s = str_replace( '&', ' and ', $s );
	$s = preg_replace( '/[^a-z0-9]+/', ' ', $s );
	return trim( $s );
}
function dirs_fz_tokens( $s, $keep_stop = false ) {
	$out = array();
	foreach ( preg_split( '/\s+/', dirs_fz_norm( $s ), -1, PREG_SPLIT_NO_EMPTY ) as $w ) {
		if ( 'st' === $w ) {
			$w = 'saint';
		}
		if ( ! $keep_stop && in_array( $w, array( 'and', 'the', 'of' ), true ) ) {
			continue;
		}
		$out[] = $w;
	}
	return $out;
}
/** Optimal string alignment distance, stops early above $max. */
function dirs_fz_osa( $a, $b, $max ) {
	$la = strlen( $a );
	$lb = strlen( $b );
	if ( abs( $la - $lb ) > $max ) {
		return $max + 1;
	}
	$pp = array();
	$p  = range( 0, $lb );
	for ( $i = 1; $i <= $la; $i++ ) {
		$c   = array( $i );
		$min = $i;
		for ( $j = 1; $j <= $lb; $j++ ) {
			$cost = $a[ $i - 1 ] === $b[ $j - 1 ] ? 0 : 1;
			$v    = min( $p[ $j ] + 1, $c[ $j - 1 ] + 1, $p[ $j - 1 ] + $cost );
			if ( $i > 1 && $j > 1 && $a[ $i - 1 ] === $b[ $j - 2 ] && $a[ $i - 2 ] === $b[ $j - 1 ] ) {
				$v = min( $v, $pp[ $j - 2 ] + 1 );
			}
			$c[ $j ] = $v;
			$min     = min( $min, $v );
		}
		if ( $min > $max ) {
			return $max + 1;
		}
		$pp = $p;
		$p  = $c;
	}
	return $p[ $lb ];
}
function dirs_fz_subseq( $q, $t ) {
	$lq = strlen( $q );
	$lt = strlen( $t );
	if ( $lq >= $lt ) {
		return false;
	}
	for ( $i = 0, $j = 0; $j < $lt && $i < $lq; $j++ ) {
		if ( $q[ $i ] === $t[ $j ] ) {
			$i++;
		}
	}
	return $i === $lq;
}
function dirs_fz_maxed( $n ) {
	return $n <= 3 ? 0 : ( $n <= 5 ? 1 : ( $n <= 8 ? 2 : 3 ) );
}
/** Similarity of a query word to an index word: 1 exact, ~0.9 prefix, 0.73/0.61/0.49 for 1/2/3 typos. */
function dirs_fz_sim( $q, $t ) {
	if ( $q === $t ) {
		return 1.0;
	}
	$lq = strlen( $q );
	$lt = strlen( $t );
	if ( $lq >= 2 && $lt > $lq && 0 === strncmp( $t, $q, $lq ) ) {
		return 0.9 - min( 0.1, ( $lt - $lq ) * 0.01 );
	}
	if ( $lq < 4 || preg_match( '/\d/', $q . $t ) ) {
		return 0.0;
	}
	$m    = dirs_fz_maxed( $lq );
	$best = 0.0;
	if ( abs( $lt - $lq ) <= $m ) {
		$d = dirs_fz_osa( $q, $t, $m );
		if ( $d <= $m ) {
			$best = 0.85 - 0.12 * $d;
		}
	}
	if ( $lt > $lq ) {
		for ( $L = $lq - 1; $L <= $lq + 1; $L++ ) {
			if ( $L < 3 || $L >= $lt ) {
				continue;
			}
			$d = dirs_fz_osa( $q, substr( $t, 0, $L ), $m );
			if ( $d <= $m ) {
				$best = max( $best, 0.8 - 0.12 * $d );
			}
		}
	}
	if ( $best > 0 ) {
		if ( $q[0] !== $t[0] ) {
			$best -= 0.05;
		}
		// Ties: a dropped letter ("orchrd" -> orchard) or swapped letters ("lakse" -> lakes) beat a changed letter.
		if ( dirs_fz_subseq( $q, $t ) || dirs_fz_subseq( $t, $q ) || ( $lq === $lt && count_chars( $q, 1 ) === count_chars( $t, 1 ) ) ) {
			$best += 0.02;
		}
	}
	return $best;
}

/** Prepared matcher data for the index (vocabulary -> postings), built once per request. */
function dirs_fz_prepare( $idx ) {
	$vocab = array(); // token => list of [rec, weight, name position or -1]
	$recs  = array();
	$add   = function ( $tok, $ri, $w, $pos ) use ( &$vocab ) {
		$vocab[ $tok ][] = array( $ri, $w, $pos );
	};
	foreach ( $idx['r'] as $ri => $row ) {
		$nt = dirs_fz_tokens( $row[1] );
		foreach ( $nt as $i => $w ) {
			$add( $w, $ri, 1.0, $i );
			if ( isset( $nt[ $i + 1 ] ) ) {
				$add( $w . $nt[ $i + 1 ], $ri, 1.0, $i ); // "shear water" <-> "shearwater"
			}
		}
		foreach ( dirs_fz_tokens( $row[2] ) as $w ) {
			$add( $w, $ri, 0.85, -1 );
		}
		$county = $row[3] >= 0 ? $idx['c'][ $row[3] ] : '';
		foreach ( dirs_fz_tokens( $county ) as $w ) {
			$add( $w, $ri, 0.7, -1 );
		}
		if ( '' !== $row[4] ) {
			$add( strtolower( $row[4] ), $ri, 0.9, -1 );
		}
		$type = $row[5] >= 0 ? $idx['t'][ $row[5] ] : '';
		foreach ( dirs_fz_tokens( $type ) as $w ) {
			$add( $w, $ri, 0.5, -1 );
		}
		$recs[ $ri ] = max( 1, count( $nt ) );
	}
	return array( 'vocab' => $vocab, 'nlen' => $recs );
}

/** Best matches for $q: list of [row, score], best first. */
function dirs_fuzzy_suggest( $q, $limit = 5, $min = 0.5 ) {
	$idx = dirs_search_index();
	static $prep = null;
	if ( null === $prep || $prep['v'] !== $idx['v'] ) {
		$prep      = dirs_fz_prepare( $idx );
		$prep['v'] = $idx['v'];
	}
	$qt = dirs_fz_tokens( $q );
	if ( ! $qt ) {
		$qt = dirs_fz_tokens( $q, true );
	}
	$qt = array_slice( $qt, 0, 6 );
	if ( ! $qt ) {
		return array();
	}
	$variants = array( $qt );
	for ( $i = 0; $i + 1 < count( $qt ); $i++ ) { // "pans hill" -> "panshill"
		$v = $qt;
		array_splice( $v, $i, 2, array( $qt[ $i ] . $qt[ $i + 1 ] ) );
		$variants[] = $v;
	}
	$simc  = array();
	$score = array();
	foreach ( $variants as $vt ) {
		$nq  = count( $vt );
		$per = array(); // rec => [sum, matched tokens, name positions]
		foreach ( $vt as $k => $w ) {
			if ( ! isset( $simc[ $w ] ) ) {
				$hits = array();
				foreach ( $prep['vocab'] as $tok => $posts ) {
					$s = dirs_fz_sim( $w, (string) $tok );
					if ( $s > 0 ) {
						foreach ( $posts as $p ) {
							$sc = $s * $p[1];
							if ( ! isset( $hits[ $p[0] ] ) || $sc > $hits[ $p[0] ][0] ) {
								$hits[ $p[0] ] = array( $sc, $p[2] );
							}
						}
					}
				}
				$simc[ $w ] = $hits;
			}
			foreach ( $simc[ $w ] as $ri => $h ) {
				if ( ! isset( $per[ $ri ] ) ) {
					$per[ $ri ] = array( 0.0, 0, array(), false );
				}
				$per[ $ri ][0] += $h[0];
				$per[ $ri ][1]++;
				if ( $h[1] >= 0 ) {
					$per[ $ri ][2][ $h[1] ] = 1;
					if ( 0 === $k && 0 === $h[1] ) {
						$per[ $ri ][3] = true;
					}
				}
			}
		}
		foreach ( $per as $ri => $p ) {
			$miss = $nq - $p[1];
			if ( $miss > ( $nq >= 3 ? 1 : 0 ) ) {
				continue;
			}
			$s = $p[0] / $nq * ( $miss ? 0.85 : 1 );
			$s += 0.05 * min( 1, count( $p[2] ) / $prep['nlen'][ $ri ] ) + ( $p[3] ? 0.02 : 0 );
			if ( ! isset( $score[ $ri ] ) || $s > $score[ $ri ] ) {
				$score[ $ri ] = $s;
			}
		}
	}
	$score = array_filter( $score, function ( $s ) use ( $min ) { return $s >= $min; } );
	$ids   = array_keys( $score );
	usort( $ids, function ( $a, $b ) use ( $score, $idx ) {
		if ( abs( $score[ $a ] - $score[ $b ] ) > 1e-9 ) {
			return $score[ $b ] <=> $score[ $a ];
		}
		$la = mb_strlen( $idx["r"][ $a ][1] );
		$lb = mb_strlen( $idx["r"][ $b ][1] );
		return $la !== $lb ? $la <=> $lb : strcmp( $idx['r'][ $a ][1], $idx['r'][ $b ][1] );
	} );
	$out = array();
	foreach ( array_slice( $ids, 0, $limit ) as $ri ) {
		$out[] = array( $idx['r'][ $ri ], round( $score[ $ri ], 3 ) );
	}
	return $out;
}

/** "Did you mean …?" block for a keyword search with no results (listings empty state). */
function dirs_did_you_mean( $kw ) {
	if ( '' === trim( (string) $kw ) ) {
		return '';
	}
	$idx = dirs_search_index();
	$sug = dirs_fuzzy_suggest( $kw, 5 );
	if ( ! $sug ) {
		return '';
	}
	$top = $sug[0][1];
	$sug = array_filter( $sug, function ( $s ) use ( $top ) { return $s[1] >= $top - 0.15; } ); // only the close ones
	$li = '';
	foreach ( $sug as $s ) {
		$row  = $s[0];
		$meta = array_filter( array( $row[2], $row[3] >= 0 ? $idx['c'][ $row[3] ] : '' ) );
		$li  .= sprintf( '<li><a href="%s">%s</a>%s</li>', esc_url( dirs_sidx_url( $idx, $row ) ), esc_html( $row[1] ), $meta ? ' <span>' . esc_html( implode( ', ', $meta ) ) . '</span>' : '' );
	}
	return '<div class="ds-dym"><h2>Did you mean…?</h2><ul>' . $li . '</ul></div>';
}

/** Empty results: short message (+ "Did you mean" for a keyword search). 1.5.48: dirs_sp_no_results() (spelling, areas, nearest/popular venues). */
function dirs_no_results( $kw, $c = null ) {
	if ( function_exists( 'dirs_sp_no_results' ) ) {
		return dirs_sp_no_results( $kw, $c );
	}
	$im = DIRS_URI . '/assets/img/';
	return '<div class="ds-empty ds-nores">'
		. '<div class="ds-nores-t"><p class="ds-nores-h">' . esc_html( (string) dirs_cfg( 'copy.no_results', 'Nothing found.' ) ) . '</p>'
		. dirs_did_you_mean( $kw )
		. '<p><a href="' . esc_url( dirs_places_url() ) . ( '">See all ' . dirs_n( 'many' ) . '</a></p></div></div>' );
}

/* ---------- 404 page ---------- */
add_action( 'init', function () {
	register_block_type( 'dirs/not-found', array(
		'render_callback' => 'dirs_render_not_found',
		'supports'        => array( 'html' => false ),
	) );
} );
function dirs_render_not_found() {
	$im = DIRS_URI . '/assets/img/';
	ob_start();
	?>
<div class="ds ds-404"><div class="ds-wrap">
	<?php if ( is_readable( DIRS_DIR . '/assets/img/mascot-404.svg' ) ) : ?><img class="ds-mascot" src="<?php echo esc_url( $im . 'mascot-404.svg' ); ?>" width="280" height="280" alt="<?php echo esc_attr( dirs_img_alt( 'mascot_404' ) ); ?>"><?php endif; ?>
	<div class="ds-404-t">
		<?php $gone = $GLOBALS['dirs_gone_hit'] ?? null; if ( $gone ) : list( $gl, $gn ) = dirs_gone_place_link( $gone ); // 0.3.28: 410 for a venue deleted for good ?>
		<h1><?php echo esc_html( '' !== $gone['name'] ? $gone['name'] . ' is no longer listed.' : 'This venue is no longer listed.' ); ?></h1>
		<p>It has been removed from the directory for good. Search for another course, range or town<?php echo '' !== $gn ? esc_html( ', or see the other venues in ' . $gn ) : ''; ?>.</p>
		<?php else : ?>
		<h1>We can’t find that page.</h1>
		<p>Search for a name, town or postcode instead.</p>
		<?php endif; ?>
		<form class="ds-search ds-search-sm" role="search" action="<?php echo esc_url( dirs_search_url() ); ?>" method="get" data-ds-search>
			<input type="hidden" name="geodir_search" value="1"><input type="hidden" name="stype" value="gd_place"><input type="hidden" name="snear" value=""><input type="hidden" name="sgeo_lat" value=""><input type="hidden" name="sgeo_lon" value="">
			<label class="ds-sr" for="ds-s"><?php echo esc_html( (string) dirs_cfg( 'copy.search_placeholder', 'Search' ) ); ?></label><?php echo dirs_icon( 'search' ); // phpcs:ignore ?>
			<input id="ds-s" type="search" name="s" placeholder="<?php echo esc_attr( (string) dirs_cfg( 'copy.search_placeholder', 'Search' ) ); ?>" autocomplete="off">
			<button type="submit">Search</button>
		</form>
		<p class="ds-msg" role="status" aria-live="polite" hidden></p>
		<p class="ds-404-links"><?php if ( ! empty( $gone ) && '' !== $gn ) : ?><a class="ds-btn green" href="<?php echo esc_url( $gl ); ?>"><?php echo esc_html( 'Venues in ' . $gn ); ?></a> <?php endif; ?><a class="ds-btn<?php echo ! empty( $gone ) && '' !== $gn ? '' : ' green'; ?>" href="<?php echo esc_url( home_url( '/' ) ); ?>">Home</a> <a class="ds-btn" href="<?php echo esc_url( dirs_places_url() ); ?>">Browse venues</a></p>
	</div>
</div></div>
	<?php
	return ob_get_clean();
}
add_filter( 'pre_get_document_title', function ( $t ) {
	return is_404() ? 'Page not found – ' . get_bloginfo( 'name' ) : $t;
}, 2100 );

/**
 * Keyword ranking (review item 19): GeoDirectory's "Best match" scores any single word, so a search for "charity farm"
 * mixed Charity Farm with every other "… Farm" venue. Put venues in tiers first — whole phrase in the title, then
 * whole phrase in the description, then every word in the title — and keep GeoDirectory's score (then A–Z) inside a tier.
 */
function dirs_kw_tier_orderby( $orderby, $q ) {
	if ( is_admin() || ! $q->is_main_query() || ! isset( $_GET['geodir_search'] ) ) {
		return $orderby;
	}
	$sort = sanitize_key( $_GET['sort_by'] ?? '' );
	if ( '' !== $sort && 'search_best' !== $sort ) {
		return $orderby;
	}
	if ( ! empty( $_GET['sgeo_lat'] ) && '' === $sort ) {
		return $orderby; // location searches default to nearest first
	}
	$kw = trim( preg_replace( '/\s+/', ' ', (string) get_search_query( false ) ) );
	if ( '' === $kw ) {
		return $orderby;
	}
	global $wpdb;
	$like  = '%' . $wpdb->esc_like( $kw ) . '%';
	$words = array_filter( explode( ' ', $kw ), function ( $w ) { return strlen( $w ) > 1; } );
	$all   = array();
	foreach ( $words as $w ) {
		$all[] = $wpdb->prepare( "{$wpdb->posts}.post_title LIKE %s", '%' . $wpdb->esc_like( $w ) . '%' );
	}
	// 1.5.48: venues found through a lake name or a close spelling (inc/search-plus.php) rank just below a title match.
	//         Close spellings of a venue name first, then lake names.
	$xt    = function_exists( 'dirs_kw_extra' ) ? dirs_kw_extra( $kw ) : array( 'typo' => array(), 'lake' => array() );
	$typo  = array_map( 'intval', array_merge( array_keys( $xt['typo'] ), array_keys( $xt['syn'] ?? array() ) ) ); // + synonym venues (config search.synonyms)
	$lake  = array_map( 'intval', array_keys( $xt['lake'] ) );
	// 0.3.25 (Carp lesson): exact name > close spelling of a name > address town > nearby town > sub-unit name >
	// description phrase > every distinctive word in the name (partial name). Generic words (search.kw_generic) never count
	// for the partial-name tier of a multi-word query.
	$dw    = function_exists( 'dirs_kw_distinct' ) ? dirs_kw_distinct( $kw ) : array();
	if ( $dw ) {
		$all = array();
		foreach ( $dw as $w ) {
			$all[] = $wpdb->prepare( "{$wpdb->posts}.post_title LIKE %s", '%' . $wpdb->esc_like( $w ) . '%' );
		}
	}
	$ph    = function_exists( 'dirs_kw_town_phrase' ) ? dirs_kw_town_phrase( $kw ) : '';
	$dt    = dirs_table();
	$town  = '' !== $ph ? $wpdb->prepare( " WHEN `{$dt}`.`city` LIKE %s THEN 6", $wpdb->esc_like( $ph ) )
		. ( dirs_col( 'nearby_towns' ) ? $wpdb->prepare( " WHEN CONCAT(', ', `{$dt}`.`nearby_towns`, ',') LIKE %s THEN 5", '%, ' . $wpdb->esc_like( $ph ) . ',%' ) : '' ) : '';
	$tier  = $wpdb->prepare( "CASE WHEN {$wpdb->posts}.post_title = %s THEN 9 WHEN {$wpdb->posts}.post_title LIKE %s THEN 8", $kw, $like )
		. ( $typo ? " WHEN {$wpdb->posts}.ID IN (" . implode( ',', $typo ) . ') THEN 7' : '' )
		. $town
		. ( $lake ? " WHEN {$wpdb->posts}.ID IN (" . implode( ',', $lake ) . ') THEN 4' : '' )
		// One word: GeoDirectory's WHERE already matched it in the title or description, so a description tier adds
		// nothing but cost (a LIKE over every matching description); keep it for phrases ("charity farm").
		. ( false !== strpos( $kw, ' ' ) ? $wpdb->prepare( " WHEN {$wpdb->posts}.post_content LIKE %s THEN 3", $like ) : '' )
		. ( count( $all ) > ( $dw ? 0 : 1 ) ? ' WHEN ' . implode( ' AND ', $all ) . ' THEN 2' : '' ) . ' ELSE 0 END DESC';
	return $tier . ( '' !== trim( $orderby ) ? ', ' . $orderby : '' ) . ", {$wpdb->posts}.post_title ASC";
}
// 1.5.48: GeoDirectory's pre_get_posts runs remove_all_filters( 'posts_orderby' ), which had been dropping this filter on
// the search page since it was added; attach it after GeoDirectory has set up its own (as the price sort does).
add_action( 'geodir_after_pre_get_posts', function () {
	if ( ! has_filter( 'posts_orderby', 'dirs_kw_tier_orderby' ) ) {
		add_filter( 'posts_orderby', 'dirs_kw_tier_orderby', 20, 2 );
	}
} );
