<?php
/**
 * Listing detail page (single gd_place): data, SEO (title, description, JSON-LD) and the dirs/venue block.
 * Only stored facts are shown. Admin-only fields (research notes, pin source, source URLs) are never printed;
 * pin_source only decides whether directions are offered.
 * Sections, chips, facts and On-site rows come from directory-config.php ('venue', 'prices', 'status').
 */
defined( 'ABSPATH' ) || exit;

function dirs_is_venue() {
	return is_singular( 'gd_place' );
}

function dirs_venue_row( $id = 0 ) {
	static $cache = array();
	global $wpdb;
	$id = $id ? (int) $id : (int) get_queried_object_id();
	if ( ! isset( $cache[ $id ] ) ) {
		$cache[ $id ] = $wpdb->get_row( $wpdb->prepare( 'SELECT d.*, p.post_content, p.post_title AS title, p.post_status AS pstatus FROM ' . dirs_table() . " d JOIN {$wpdb->posts} p ON p.ID = d.post_id WHERE d.post_id = %d", $id ), ARRAY_A );
	}
	return $cache[ $id ];
}

/**
 * Format-only URL check for links we print. Do NOT use wp_http_validate_url() here: it does a live DNS lookup and
 * rejects hosts that resolve to private/reserved IPs, so behind a proxy or fake-IP DNS it fails for every listing and
 * hides every website link (and costs a DNS lookup per link per page view). We never fetch these URLs.
 */
function dirs_url_ok( $u ) {
	$u = trim( (string) $u );
	if ( '' === $u || strlen( $u ) > 2000 || ! preg_match( '#^https?://#i', $u ) || preg_match( '/\s/', $u ) ) {
		return false;
	}
	$h = wp_parse_url( $u, PHP_URL_HOST );
	return is_string( $h ) && (bool) preg_match( '/^([a-z0-9](?:[a-z0-9-]*[a-z0-9])?\.)+[a-z]{2,}$/i', $h ) && ! dirs_host_bad( $h );
}
/**
 * 0.3.25 (Carp lesson): hosts the website health pass confirmed dead-and-taken-over (parked, for sale, casino, malware).
 * Option dirs_bad_hosts = array( host => reason ), written by scripts/qa/site-health-apply.php. Their website, booking
 * and prices links are never shown; the listing stays. Remove a host from the option once the club's real site is back.
 */
function dirs_host_bad( $h ) {
	static $bad = null;
	if ( null === $bad ) {
		$bad = (array) get_option( 'dirs_bad_hosts', array() );
	}
	$h = strtolower( preg_replace( '/^www\./i', '', (string) $h ) );
	return isset( $bad[ $h ] );
}

function dirs_has( $v ) {
	return null !== $v && '' !== trim( (string) $v );
}
function dirs_date( $s ) {
	$t = strtotime( (string) $s );
	return $t ? wp_date( 'j F Y', $t, wp_timezone() ) : '';
}
/** "official website" when the stored source is the listing's own site (source_type field, optional). */
function dirs_venue_source( $r ) {
	$st = (string) ( $r['source_type'] ?? '' );
	return 0 === strpos( $st, 'official' ) ? 'official website' : '';
}
/** 0.3.30 (Damon, 19 Oct 2026): Facebook-only venues store their Facebook page in the website field; label it as such. */
function dirs_is_facebook_url( $url ) {
	return (bool) preg_match( '#^https?://([a-z0-9-]+\.)?(facebook\.com|fb\.com|fb\.me)(/|$)#i', trim( (string) $url ) );
}
function dirs_domain( $url ) {
	$h = wp_parse_url( (string) $url, PHP_URL_HOST );
	return $h ? preg_replace( '/^www\./', '', strtolower( $h ) ) : '';
}
/** Named sub-units (courses, lakes, pitches): one per line, ';' or ',' separated. */
function dirs_subunits( $r ) {
	$raw = dirs_v( $r, 'subunits' );
	return '' === $raw ? array() : array_values( array_filter( array_map( 'trim', preg_split( '/[\n;]+|,(?![^()]*\))/', $raw ) ) ) );
}

/** 0.3.3: '71.2' -> 1, '132' -> 0 (decimals as stored, max 2). */
function dirs_decimals( $v ) {
	$v = trim( (string) $v );
	return false === strpos( $v, '.' ) ? 0 : min( 2, strlen( substr( $v, strpos( $v, '.' ) + 1 ) ) );
}

/** 0.3.3: opening hours as display lines: the stored line breaks are kept, each line cleaned of research wording. */
function dirs_hours_lines( $txt ) {
	$out = array();
	foreach ( preg_split( '/\r\n|\r|\n/', (string) $txt ) as $line ) {
		$line = trim( dirs_clean_research( wp_strip_all_tags( $line ) ) );
		if ( '' !== $line ) {
			$out[] = $line;
		}
	}
	return $out;
}

/* ---------- closures ---------- */
/** Sentences from stored text that report a closure (quoted as stored, never rewritten). */
function dirs_venue_closures( $r ) {
	$full = (string) dirs_cfg( 'closures.full', '' );
	$part = (string) dirs_cfg( 'closures.partial', '' );
	$sch  = (string) dirs_cfg( 'closures.schedule', '' ); // 0.3.9
	$sub  = (string) dirs_cfg( 'closures.subunit', '' );  // 0.3.9
	$out  = array();
	foreach ( array( 'post_content', dirs_field( 'price_notes' ), dirs_field( 'open_hours' ) ) as $k ) {
		if ( '' === $k || ! isset( $r[ $k ] ) ) {
			continue;
		}
		foreach ( preg_split( '/(?<=[.;!])\s+|\s*\n\s*/u', wp_strip_all_tags( (string) $r[ $k ] ) ) as $s ) { // 0.3.3: a line break ends a sentence too
			$s = trim( $s );
			if ( '' === $s ) {
				continue;
			}
			// 0.3.9: timed / recurring closures ("closed on racedays", "closed Sundays 8am-11.30am") are not closures,
			// unless the same sentence also says it is permanent, until further notice or for the season.
			if ( '' !== $sch && preg_match( '~' . $sch . '~i', $s ) && ! preg_match( '~permanently|until further notice|for the (winter|season)|indefinitely~i', $s ) ) {
				continue;
			}
			if ( '' !== $sub && preg_match( '~' . $sub . '~i', $s ) ) {
				$out[] = array( rtrim( $s, ';' ), 'partial' ); // 0.3.9: a named part closed, the main course stays open
			} elseif ( '' !== $full && preg_match( '~' . $full . '~i', $s ) ) {
				$out[] = array( rtrim( $s, ';' ), 'full' );
			} elseif ( '' !== $part && preg_match( '~' . $part . '~i', $s ) ) {
				$out[] = array( rtrim( $s, ';' ), 'partial' );
			}
		}
	}
	return $out;
}
/**
 * Closure summary: scope 'full' (whole listing closed) or 'partial'; chip text; the stored sentences; from = Y-m-d when
 * the notice gives a start date, else the last-checked date for full closures. null when no closure is stored.
 */
function dirs_closure_info( $r ) {
	static $cache = array();
	$key = (int) ( $r['post_id'] ?? 0 );
	if ( $key && array_key_exists( $key, $cache ) ) {
		return $cache[ $key ];
	}
	$sent = dirs_venue_closures( $r );
	$info = null;
	// An explicit status field (config fields.status + 'course_status' labels) wins over the text regex.
	$sv = dirs_v( $r, 'status' );
	$sl = (array) dirs_cfg( 'course_status', array() );
	if ( 'temporarily_closed' === $sv && $key && dirs_reopen_passed( $key ) ) {
		$sv = ''; // 0.3.68: the club's stated re-open date has come
	}
	if ( '' !== $sv && isset( $sl[ $sv ] ) ) {
		$perm = 'permanently_closed' === $sv;
		$from = ( preg_match( '/^\d{4}-\d\d-\d\d/', dirs_v( $r, 'last_checked' ) ) ) ? substr( dirs_v( $r, 'last_checked' ), 0, 10 ) : '';
		$rs   = ( 'temporarily_closed' === $sv && $key ) ? dirs_reopen_sentence( $key ) : '';
		$info = array( 'scope' => 'full', 'chip' => (string) $sl[ $sv ][0], 'sentences' => array_values( array_unique( array_merge( array( '' !== $rs ? $rs : (string) $sl[ $sv ][1] ), array_column( $sent, 0 ) ) ) ), 'from' => $from, 'permanent' => $perm );
		if ( $key ) {
			$cache[ $key ] = $info;
		}
		return $info;
	}
	if ( $sent ) {
		$full = in_array( 'full', array_column( $sent, 1 ), true );
		$text = implode( ' ', array_column( $sent, 0 ) );
		$from = '';
		if ( preg_match( '/\bfrom\s+(\d{1,2}\s+(?:January|February|March|April|May|June|July|August|September|October|November|December)\s+20\d\d)/i', $text, $dm ) ) {
			$t    = strtotime( $dm[1] );
			$from = $t ? gmdate( 'Y-m-d', $t ) : '';
		}
		if ( ! $from && $full && preg_match( '/^\d{4}-\d\d-\d\d/', dirs_v( $r, 'last_checked' ) ) ) {
			$from = substr( dirs_v( $r, 'last_checked' ), 0, 10 );
		}
		$chip = $full ? ( preg_match( '/permanently/i', $text ) ? 'Permanently closed' : 'Closed' ) : 'Partly closed';
		$info = array( 'scope' => $full ? 'full' : 'partial', 'chip' => $chip, 'sentences' => array_values( array_unique( array_column( $sent, 0 ) ) ), 'from' => $from );
	}
	if ( $key ) {
		$cache[ $key ] = $info;
	}
	return $info;
}
function dirs_closure_lc( $chip ) {
	return lcfirst( $chip );
}
/** Red closure chip for cards and the venue header ('' when no closure). */
function dirs_closure_chip( $r ) {
	$ci = dirs_closure_info( $r );
	return $ci ? '<span class="ds-chip x">' . dirs_icon( 'close' ) . esc_html( $ci['chip'] ) . '</span>' : '';
}

function dirs_venue_nearby( $r, $n = 4 ) {
	global $wpdb;
	if ( ! is_numeric( $r['latitude'] ) ) {
		return array();
	}
	$la  = (float) $r['latitude'];
	$lo  = (float) $r['longitude'];
	$cap = (float) dirs_cfg( 'venue.nearby_max_miles', 30 );
	$sql = $wpdb->prepare(
		'SELECT d.*, p.post_content, ( 3958.8 * 2 * ASIN( SQRT( POWER( SIN( RADIANS( d.latitude - %f ) / 2 ), 2 ) + COS( RADIANS( %f ) ) * COS( RADIANS( d.latitude ) ) * POWER( SIN( RADIANS( d.longitude - %f ) / 2 ), 2 ) ) ) ) AS mi FROM ' . dirs_join() . ' WHERE d.post_id <> %d AND d.latitude <> \'\'' . dirs_pin_shown_sql( 'd' ) . ' HAVING mi <= %f ORDER BY mi ASC LIMIT 60', // 0.3.6: no hidden NI pins on the nearby map
		$la, $la, $lo, (int) $r['post_id'], $cap
	);
	// 0.3.7: same landmass only (no NI <-> GB, island <-> mainland), within venue.nearby_max_miles; never padded
	$home = function_exists( 'dirs_row_landmass' ) ? dirs_row_landmass( $r ) : '';
	$out  = array();
	foreach ( (array) $wpdb->get_results( $sql, ARRAY_A ) as $row ) {
		if ( '' === $home || dirs_row_landmass( $row ) === $home ) {
			$out[] = $row;
			if ( count( $out ) >= $n ) {
				break;
			}
		}
	}
	return $out;
}

/** 0.3.74: published, open courses in this course's county (cached per request). */
function dirs_venue_county_count( $r ) {
	static $m = array();
	global $wpdb;
	$k = strtolower( ( $r['country'] ?? '' ) . '|' . ( $r['region'] ?? '' ) );
	if ( ! isset( $m[ $k ] ) ) {
		$m[ $k ] = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . dirs_join() . ' WHERE d.country = %s AND d.region = %s', (string) ( $r['country'] ?? '' ), (string) ( $r['region'] ?? '' ) ) ); // phpcs:ignore
	}
	return $m[ $k ];
}

/** 0.3.74: live guides for this course's county (guide args county = the course's county / region), A-Z, max 3. */
function dirs_venue_guides( $r ) {
	if ( ! function_exists( 'dirs_guides_live_list' ) || ! function_exists( 'dirs_guides_all' ) ) {
		return array();
	}
	$cty = array_filter( array_map( 'strtolower', array( trim( (string) ( $r['county'] ?? '' ) ), trim( (string) ( $r['region'] ?? '' ) ) ) ) );
	if ( ! $cty ) {
		return array();
	}
	$all = dirs_guides_all();
	$out = array();
	foreach ( dirs_guides_live_list() as $slug => $g ) {
		$a = strtolower( trim( (string) ( $all[ $slug ]['args']['county'] ?? '' ) ) );
		if ( '' !== $a && in_array( $a, $cty, true ) ) {
			$out[ $slug ] = (string) $g[0];
		}
	}
	asort( $out );
	return array_slice( $out, 0, 3, true );
}

/**
 * 0.3.74 internal links under "Nearby": up to 4 more courses of the same type (Links, Parkland, Driving range...) from
 * the same within-30-miles pool that are not already in the nearby list, and the county's live guides. Plain links.
 */
function dirs_venue_more_links( $r, $pool, $shown ) {
	$type = dirs_vtype( $r );
	$sim  = '';
	if ( '' !== $type ) {
		$n = 0;
		foreach ( array_slice( (array) $pool, (int) $shown ) as $x ) {
			if ( dirs_vtype( $x ) !== $type ) {
				continue;
			}
			$sim .= '<li><a href="' . esc_url( get_permalink( $x['post_id'] ) ) . '">' . esc_html( html_entity_decode( $x['post_title'], ENT_QUOTES ) ) . '</a> <span>' . esc_html( dirs_miles_n( number_format( (float) $x['mi'], 1 ) ) ) . '</span></li>';
			if ( ++$n >= 4 ) {
				break;
			}
		}
	}
	$gd = '';
	foreach ( dirs_venue_guides( $r ) as $slug => $title ) {
		$gd .= '<li><a href="' . esc_url( dirs_guide_url( $slug ) ) . '">' . esc_html( $title ) . '</a></li>';
	}
	if ( '' === $sim && '' === $gd ) {
		return '';
	}
	$k     = dirs_type_key( $r );
	$label = ( '' !== $k && 'golf' === ( dirs_primary_kind( $r ) ?: 'golf' ) && isset( dirs_types()[ $k ][2] ) ) ? (string) dirs_types()[ $k ][2] : strtolower( $type ) . ' ' . dirs_n( 'many' );
	$h     = '<section class="ds-sec ds-vmore">';
	if ( '' !== $sim ) {
		$h .= '<div><h2>' . esc_html( 'More ' . $label . ' nearby' ) . '</h2><ul>' . $sim . '</ul></div>';
	}
	if ( '' !== $gd ) {
		$cty = trim( (string) ( $r['county'] ?? ( $r['region'] ?? '' ) ) );
		$h  .= '<div><h2>' . esc_html( 'Golf guides for ' . $cty ) . '</h2><ul>' . $gd . '</ul></div>';
	}
	return $h . '</section>';
}

function dirs_directions_url( $r ) {
	// 1.5.51: only to a confirmed pin (official map / official postcode / grid ref ...); none for approximate OSM pins.
	// dirs.js swaps this for maps.apple.com on Apple devices.
	if ( ! dirs_pin_confirmed( $r ) ) {
		return '';
	}
	$dest = round( (float) $r['latitude'], 6 ) . ',' . round( (float) $r['longitude'], 6 );
	return 'https://www.google.com/maps/dir/?api=1&destination=' . rawurlencode( $dest );
}
function dirs_tel( $p ) {
	$d = preg_replace( '/[^\d+]/', '', (string) $p );
	return strlen( $d ) >= 9 ? 'tel:' . $d : '';
}

/** UK phone number in the usual spaced format ("07700 900123", "0121 496 0000", "020 7946 0000", "01632 960123"; Ofcom drama numbers); anything else as stored. */
function dirs_phone_display( $p ) {
	$raw = trim( (string) $p );
	$d   = preg_replace( '/\D/', '', preg_replace( '/^\s*\+44\s*\(?0?\)?/', '0', $raw ) );
	if ( ! preg_match( '/^[\d\s()+-]+$/', $raw ) || 11 !== strlen( $d ) || '0' !== $d[0] ) {
		return $raw;
	}
	if ( preg_match( '/^(02\d)(\d{4})(\d{4})$/', $d, $m ) || preg_match( '/^(01\d1|011\d|0[389]\d\d)(\d{3})(\d{4})$/', $d, $m ) ) {
		return $m[1] . ' ' . $m[2] . ' ' . $m[3];
	}
	return substr( $d, 0, 5 ) . ' ' . substr( $d, 5 ); // mobiles (07) and 5-digit area codes
}

/* ---------- SEO ---------- */
function dirs_venue_title() {
	$r = dirs_venue_row();
	return $r ? dirs_venue_title_for( $r ) : '';
}

/**
 * 0.3.33 (Carp lesson 1) <title>: the first that fits in seo.title_max (60):
 *   "{Name}, {Town}: {Type} | {Site}"  ->  "{Name}, {Town} | {Site}"  ->  "{Name}, {Town}"  ->  "{Name}".
 * {Type} is the main kind's 'title' label (Golf Course, Driving Range, Par 3 / Pitch and Putt...); a closed venue shows
 * its closure chip instead ("Permanently closed") so the status is never lost. The venue name is never cut: an over-long
 * name is printed whole and dirs_seo_title_cap() leaves it alone ($GLOBALS['dirs_title_nocut']).
 */
function dirs_venue_title_parts( $r ) {
	$name  = html_entity_decode( $r['title'] ?? $r['post_title'] ?? '', ENT_QUOTES );
	$parts = array_values( array_filter( array_map( 'trim', explode( ',', (string) ( $r['city'] ?? '' ) ) ), 'strlen' ) );
	$town  = $parts ? end( $parts ) : '';
	$head  = $name . ( '' !== $town && false === stripos( $name, $town ) ? ', ' . $town : '' );
	$pk    = dirs_primary_kind( $r );
	$kx    = '' !== $pk ? (array) dirs_kind( $pk ) : array();
	$type  = (string) ( $kx['title'] ?? ( $kx['chip'] ?? '' ) );
	$ci    = dirs_closure_info( $r );
	return array( $name, $head, $ci ? (string) $ci['chip'] : $type, (bool) $ci );
}
function dirs_venue_title_for( $r ) {
	list( $name, $head, $type ) = dirs_venue_title_parts( $r );
	$max  = (int) dirs_cfg( 'seo.title_max', 60 );
	$site = dirs_site_name();
	$try  = array();
	if ( '' !== $type ) {
		$try[] = $head . ': ' . $type . ' | ' . $site;
		$try[] = $name . ': ' . $type . ' | ' . $site; // 0.4.7 (FSR polish): keep ": Golf Course" (drop the town first)
	}
	$try[] = $head . ' | ' . $site;
	$try[] = $head;
	foreach ( $try as $t ) {
		if ( mb_strlen( $t ) <= $max ) {
			return $t;
		}
	}
	$GLOBALS['dirs_title_nocut'] = true; // never cut the venue name
	return $name;
}
/** og:title / twitter:title: longer and descriptive, "{Name}, {Town}: {Type}, {key fact}" (up to seo.og_title_max, 95). */
function dirs_venue_og_title_for( $r ) {
	list( $name, $head, $type, $closed ) = dirs_venue_title_parts( $r );
	$where = function_exists( 'dirs_place_line' ) ? (string) dirs_place_line( $r ) : '';
	$base  = $name . ( '' !== $where && false === stripos( $name, $where ) ? ', ' . $where : '' );
	if ( mb_strlen( $base ) > (int) dirs_cfg( 'seo.og_title_max', 95 ) ) {
		$base = $head;
	}
	$fact = '';
	if ( ! $closed ) {
		$mp   = function_exists( 'dirs_fee_old_info' ) && dirs_fee_old_info( $r ) ? null : dirs_from_price( $r, array() ); // 0.4.7: no out-of-date fee
		$fact = $mp ? $mp[1] . ' ' . dirs_money( $mp[0] ) : dirs_book( $r );
	}
	$out = $base;
	foreach ( array( $type, '' !== $fact ? lcfirst( $fact ) : '' ) as $i => $bit ) {
		if ( '' === $bit ) {
			continue;
		}
		$cand = $out . ( $out === $base ? ': ' . $bit : ', ' . $bit );
		if ( mb_strlen( $cand ) <= (int) dirs_cfg( 'seo.og_title_max', 95 ) ) {
			$out = $cand;
		}
	}
	return $out;
}

function dirs_venue_description( $r = null ) {
	$r = $r ? $r : dirs_venue_row(); // 0.4.7: a row can be passed (listing-check export)
	if ( ! $r ) {
		return '';
	}
	$name  = html_entity_decode( $r['title'], ENT_QUOTES );
	$where = dirs_place_line( $r );
	$kind  = implode( ', ', array_filter( array( dirs_vtype( $r ), lcfirst( dirs_book( $r ) ) ) ) );
	$also  = array_diff( dirs_row_kinds( $r ), array( dirs_primary_kind( $r ) ) ); // 0.3.0: "also driving range, footgolf"
	if ( $also ) {
		$kind .= ( '' !== $kind ? '; also ' : 'Also ' ) . strtolower( implode( ', ', array_map( function ( $k ) { return (string) dirs_kind( $k )['chip']; }, $also ) ) );
	}
	$s     = $name . ( $where ? ', ' . $where : '' ) . ( $kind ? ': ' . $kind . '.' : '.' );
	$ci    = dirs_closure_info( $r );
	if ( $ci ) {
		$s = $name . ( $where ? ', ' . $where : '' ) . ': ' . dirs_closure_lc( $ci['chip'] ) . '. Check the ' . dirs_n( 'one' ) . '’s website before you travel.';
		if ( dirs_reopen_pending( $r ) ) { $s = $name . ( $where ? ', ' . $where : '' ) . ': ' . lcfirst( dirs_reopen_sentence( (int) $r['post_id'] ) ); }
	}
	$old = function_exists( 'dirs_fee_old_info' ) ? dirs_fee_old_info( $r ) : null;
	$mp  = $old ? null : dirs_from_price( $r, array() ); // 0.4.7 (FSR MUST 2): an out-of-date fee never goes in the snippet
	if ( $mp ) {
		// 0.3.4: "Green fee from £95 (weekday, 18 holes, Summer 2026)": what it covers and the club's season label.
		$pn = array( $mp[2] );
		if ( $mp[1] === (string) dirs_cfg( 'prices.from_label', '' ) && ! $ci ) {
			$pn[] = (string) preg_replace( '/^current$/i', '', trim( (string) preg_replace( '/\s*\([^)]*\)/', '', dirs_season_display( dirs_v( $r, 'price_season' ) ) ) ) ); // 0.4.7: no "undated" in snippets
		}
		// 0.4.7 (FSR polish): the fee sentence is shortened to fit the description limit (season, then what it covers),
		// so the snippet never ends mid-bracket.
		$lim = (int) dirs_cfg( 'seo.desc_max', 150 );
		foreach ( array( $pn, array( $pn[0] ), array() ) as $try ) {
			$tp  = function_exists( 'dirs_join_notes' ) ? dirs_join_notes( $try ) : implode( ', ', array_filter( $try, 'strlen' ) ); // 0.3.9
			$fee = ' ' . $mp[1] . ' ' . dirs_money( $mp[0] ) . ( '' !== $tp ? ' (' . $tp . ')' : '' ) . '.';
			if ( mb_strlen( $s . $fee ) <= $lim ) {
				break;
			}
		}
		$s .= $fee;
	}
	$go = dirs_is_golf( $r ) ? array() : (array) dirs_cfg( 'venue.golf_only', array() );
	foreach ( (array) dirs_cfg( 'venue.strip', array() ) as $f => $fmt ) {
		if ( dirs_has( $r[ $f ] ?? '' ) && ! in_array( $f, $go, true ) ) {
			$s .= ' ' . sprintf( $fmt, dirs_strip_val( $r[ $f ] ) ) . '.';
		}
	}
	$yes = array_map( 'strtolower', dirs_onsite_yes( $r ) );
	if ( $yes ) {
		$s .= ' ' . dirs_ucfirst( implode( ', ', array_slice( $yes, 0, 4 ) ) ) . '.';
	}
	// 0.3.40 (SEO audit): 113 listings had descriptions under 70 characters. When the page shows a recorded
	// official-source check, say so (true for every such page) so the snippet isn't just name + town.
	if ( mb_strlen( $s ) < 90 && ! $ci && function_exists( 'dirs_checked_date' ) && '' !== (string) dirs_checked_date( (int) $r['post_id'] ) ) {
		$s .= ' Contact details and visitor info checked on the ' . dirs_n( 'one' ) . '’s own website.';
	}
	// 0.4.7 (FSR polish): never cut mid-phrase. Whole sentences are kept while they fit; only a first sentence that is
	// longer than the limit on its own is shortened, at a comma, with "…".
	if ( mb_strlen( $s ) > 230 ) {
		$parts = preg_split( '/(?<=\.)\s+(?=[A-Z])/u', $s );
		$keep  = '';
		foreach ( $parts as $p ) {
			if ( mb_strlen( trim( $keep . ' ' . $p ) ) > 230 ) {
				break;
			}
			$keep = trim( $keep . ' ' . $p );
		}
		$s = '' !== $keep ? $keep : preg_replace( '/,[^,]*$/u', '', mb_substr( $s, 0, 228 ) ) . '…';
	}
	return $s;
}

function dirs_venue_crumbs( $r ) {
	// 0.3.75 (review: Fulneck's crumb 2 "Courses" pointed at its town page): Location Manager filters the gd_place archive
	// link with the listing's own town on a listing page, so the directory root is built from the path. The town now has
	// its own crumb after the county: Home › Courses › West Yorkshire › Pudsey › Fulneck Golf Club.
	$c     = array( array( 'Home', home_url( '/' ) ), array( dirs_crumb_root(), dirs_crumb_root_url() ) );
	$pk    = dirs_primary_kind( $r ); // 0.3.0: Home › Driving ranges › West Yorkshire › name
	if ( '' !== $pk && 'golf' !== $pk && ! empty( dirs_kind_term_ids()[ $pk ] ) ) {
		$c[1] = array( (string) dirs_kind( $pk )['label'], dirs_kind_url( $pk ) );
	}
	// 0.4.2: the country crumb is always shown (it was skipped for England), so a course page's trail matches its county
	// page: Home › Golf courses › England › West Yorkshire › Pudsey › Fulneck Golf Club.
	if ( dirs_has( $r['country'] ?? '' ) ) {
		$c[] = array( $r['country'], dirs_country_url( $r['country'] ) );
	}
	$cty = (string) ( $r['county'] ?? ( $r['region'] ?? '' ) );
	$cu  = '';
	if ( dirs_has( $cty ) ) {
		$cu  = dirs_county_url( $cty, $r['country'] ?? '' );
		$c[] = array( $cty, $cu );
	}
	$town = trim( (string) ( $r['city'] ?? '' ) );
	if ( '' !== $town && strtolower( $town ) !== strtolower( $cty ) && function_exists( 'dirs_town_url' ) ) {
		$tu = dirs_town_url( $town, (string) ( $r['region'] ?? $cty ) );
		if ( $tu && $tu !== $cu && false === strpos( $tu, '?' ) ) {
			$c[] = array( $town, $tu );
		}
	}
	$c[] = array( html_entity_decode( $r['title'] ?? $r['post_title'] ?? '', ENT_QUOTES ), get_permalink( $r['post_id'] ) );
	return $c;
}

/**
 * schema.org openingHours only when the stored text is one clean weekly rule, e.g. "Mon-Sun 8am-7.30pm",
 * "Mon-Sat 8am-5pm; Sun 7am-5pm", "7am-7pm daily". Anything with seasons, dusk, exceptions or notes returns ''.
 */
function dirs_opening_hours_ld( $txt ) {
	$txt = trim( (string) preg_replace( '/\s*[\r\n]+\s*/', '; ', trim( (string) $txt ) ) ); // 0.3.3: one rule per line
	$txt = preg_replace( '/;\s*;/', ';', rtrim( $txt, '; ' ) );
	if ( '' === $txt || preg_match( '/dusk|dawn|sun(?:rise|set)|dark|summer|winter|season|close|except|gate|café|cafe|shop|\(|[A-Z][a-z]{2}\s*[-–]\s*(?:Oct|Sep|Mar|Apr)/i', $txt ) ) {
		return '';
	}
	$days = array( 'mon' => 'Mo', 'tue' => 'Tu', 'wed' => 'We', 'thu' => 'Th', 'fri' => 'Fr', 'sat' => 'Sa', 'sun' => 'Su' );
	$time = function ( $t ) {
		if ( ! preg_match( '/^(\d{1,2})(?:[:.](\d{2}))?\s*(am|pm)?$/i', trim( $t ), $m ) ) {
			return null;
		}
		$h = (int) $m[1];
		$i = isset( $m[2] ) && '' !== $m[2] ? (int) $m[2] : 0;
		$ap = strtolower( $m[3] ?? '' );
		if ( '' === $ap && ! isset( $m[2] ) ) {
			return null; // bare "7" is not clean
		}
		if ( 'pm' === $ap && $h < 12 ) {
			$h += 12;
		} elseif ( 'am' === $ap && 12 === $h ) {
			$h = 0;
		}
		return ( $h > 23 || $i > 59 ) ? null : sprintf( '%02d:%02d', $h, $i );
	};
	$out = array();
	foreach ( array_map( 'trim', explode( ';', $txt ) ) as $part ) {
		if ( preg_match( '/^(?:(mon|tue|wed|thu|fri|sat|sun)[a-z]*\s*[-–]\s*(mon|tue|wed|thu|fri|sat|sun)[a-z]*|(mon|tue|wed|thu|fri|sat|sun)[a-z]*)\s+(\S+)\s*[-–]\s*(\S+)$/i', $part, $m ) ) {
			$d = '' !== $m[1] ? $days[ strtolower( $m[1] ) ] . '-' . $days[ strtolower( $m[2] ) ] : $days[ strtolower( $m[3] ) ];
			$a = $time( $m[4] );
			$b = $time( $m[5] );
		} elseif ( preg_match( '/^(\S+)\s*[-–]\s*(\S+)\s+daily$/i', $part, $m ) || preg_match( '/^daily\s+(\S+)\s*[-–]\s*(\S+)$/i', $part, $m ) ) {
			$d = 'Mo-Su';
			$a = $time( $m[1] );
			$b = $time( $m[2] );
		} else {
			return '';
		}
		if ( ! $a || ! $b ) {
			return '';
		}
		$out[] = $d . ' ' . $a . '-' . $b;
	}
	return 1 === count( $out ) ? $out[0] : $out;
}

function dirs_venue_jsonld( $r ) {
	$url  = get_permalink( $r['post_id'] );
	$desc = trim( wp_strip_all_tags( (string) $r['post_content'] ) );
	$ld   = array(
		'@context' => 'https://schema.org',
		'@type'    => (string) ( dirs_kind( dirs_primary_kind( $r ) )['schema'] ?? dirs_cfg( 'venue.jsonld_type', 'LocalBusiness' ) ),
		'@id'      => $url . '#venue',
		'name'     => html_entity_decode( $r['title'], ENT_QUOTES ),
		'url'      => $url,
	);
	if ( ! $desc ) {
		$desc = dirs_venue_summary( $r ); // 0.3.2: the visible summary line when there is no About text
	}
	if ( $desc ) {
		$ld['description'] = $desc;
	}
	$addr = array( '@type' => 'PostalAddress' );
	foreach ( array( 'streetAddress' => 'street', 'addressLocality' => 'city', 'addressRegion' => 'region', 'postalCode' => 'zip' ) as $k => $f ) {
		if ( dirs_has( $r[ $f ] ?? '' ) ) {
			$addr[ $k ] = trim( $r[ $f ] );
		}
	}
	if ( isset( $addr['streetAddress'], $addr['addressLocality'] ) ) { // 0.3.75: the town is addressLocality, not part of the street too
		$st = dirs_addr_join( array( $addr['streetAddress'] ), array( $addr['addressLocality'], $addr['addressRegion'] ?? '' ) );
		if ( '' !== $st ) {
			$addr['streetAddress'] = $st;
		}
	}
	$addr['addressCountry'] = (string) dirs_cfg( 'site.country_code', 'GB' );
	$ld['address']          = $addr;
	if ( dirs_pin_confirmed( $r ) ) { // 0.3.2: no coordinates for an approximate pin (the page says it is approximate)
		$ld['geo'] = array( '@type' => 'GeoCoordinates', 'latitude' => (float) $r['latitude'], 'longitude' => (float) $r['longitude'] );
	}
	if ( '' !== dirs_v( $r, 'phone' ) ) {
		$ld['telephone'] = dirs_v( $r, 'phone' );
	}
	if ( '' !== dirs_v( $r, 'email' ) && is_email( dirs_v( $r, 'email' ) ) ) {
		$ld['email'] = dirs_v( $r, 'email' );
	}
	$same = array();
	foreach ( array( dirs_field( 'website' ), 'facebook', 'instagram' ) as $k ) {
		if ( '' !== $k && dirs_has( $r[ $k ] ?? '' ) && dirs_url_ok( trim( $r[ $k ] ) ) ) {
			$same[] = trim( $r[ $k ] );
		}
	}
	if ( $same ) {
		$ld['sameAs'] = $same;
	}
	$pr = array();
	foreach ( (array) dirs_cfg( 'prices.headline', array() ) as $k ) {
		if ( null !== dirs_money( $r[ $k ] ?? '' ) ) {
			$pr[] = (float) str_replace( array( ',', dirs_cfg( 'site.currency', '£' ) ), '', (string) $r[ $k ] );
		}
	}
	foreach ( dirs_kind_prices( $r ) as $kp ) { // 0.3.0: driving range / crazy golf "from" prices
		$pr[] = (float) $kp[4];
	}
	$feeold = function_exists( 'dirs_fee_old_info' ) && dirs_fee_old_info( $r ); // 0.4.7: no priceRange / Offer from an out-of-date fee
	if ( $pr && ! $feeold && ! dirs_reopen_pending( $r ) ) { // 0.3.68: no priceRange while temporarily closed
		$lo               = dirs_money( min( $pr ) );
		$hi               = dirs_money( max( $pr ) );
		$ld['priceRange'] = $lo === $hi ? $lo : $lo . '–' . $hi;
	}
	// 0.3.58 (MR round 2 nice-to-have): the visitor fee shown in Key facts, with the date we checked the club's own price
	// list. Only when that date is a real checked date (same rule as the visible "checked" label).
	$gf  = dirs_money( $r['green_fee_from'] ?? '' );
	$pcd = (string) dirs_v( $r, 'prices_checked' );
	if ( null !== $gf && ! $feeold && preg_match( '/^\d{4}-\d\d-\d\d$/', $pcd ) ) {
		$offer = array(
			'@type'         => 'Offer',
			'name'          => 'Visitor green fee' . ( '' !== dirs_fee_covers( $r ) ? ' (' . dirs_fee_covers( $r ) . ')' : '' ), // 0.4.7: says what it buys
			'price'         => number_format( (float) str_replace( array( ',', dirs_cfg( 'site.currency', '£' ) ), '', (string) $r['green_fee_from'] ), 2, '.', '' ),
			'priceCurrency' => 'GBP',
			'description'   => 'Visitor green fee on the club\'s own price list, checked ' . $pcd . '.', // 0.4.7: not always the lowest (9-hole fees)
		);
		$pu = (string) dirs_v( $r, 'prices_url' );
		if ( '' !== $pu ) {
			$offer['url'] = esc_url_raw( $pu );
		}
		$ld['makesOffer'] = $offer;
	}
	$oh = dirs_opening_hours_ld( dirs_v( $r, 'open_hours' ) );
	if ( $oh ) {
		$ld['openingHours'] = $oh;
	}
	$ci = dirs_closure_info( $r );
	if ( $ci && 'full' === $ci['scope'] && $ci['from'] ) {
		$ld['specialOpeningHoursSpecification'] = array( '@type' => 'OpeningHoursSpecification', 'opens' => '00:00', 'closes' => '00:00', 'validFrom' => $ci['from'] );
		unset( $ld['openingHours'] );
	}
	$bc = array();
	$i  = 1;
	foreach ( dirs_venue_crumbs( $r ) as $c ) {
		$item = array( '@type' => 'ListItem', 'position' => $i++, 'name' => $c[0] );
		if ( $c[1] ) {
			$item['item'] = $c[1];
		}
		$bc[] = $item;
	}
	return array( $ld, array( '@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => $bc ) );
}
/**
 * 0.3.2: ONE JSON-LD block per listing page: { @context, @graph: [ venue, BreadcrumbList ] }. GeoDirectory's own schema
 * is removed (see the 'wp' hook below). Only what the page shows; never review / rating markup.
 */
function dirs_venue_jsonld_graph( $r ) {
	$g = array();
	foreach ( dirs_venue_jsonld( $r ) as $x ) {
		unset( $x['@context'], $x['aggregateRating'], $x['review'] );
		$g[] = $x;
	}
	// 0.3.40 (Carp lesson 3, 1.5.67): a WebPage node whose dateModified is the recorded official-source check date
	// (the visible "Checked on" line), not post_modified. Left out when no check is recorded.
	$url = get_permalink( $r['post_id'] );
	$wp  = array( '@type' => 'WebPage', '@id' => $url, 'url' => $url, 'name' => html_entity_decode( wp_strip_all_tags( wp_get_document_title() ), ENT_QUOTES, 'UTF-8' ), 'inLanguage' => 'en-GB', 'about' => array( '@id' => $url . '#venue' ) );
	$ymd = function_exists( 'dirs_checked_date' ) ? (string) dirs_checked_date( (int) $r['post_id'] ) : '';
	if ( preg_match( '/^\d{4}-\d\d-\d\d$/', $ymd ) ) {
		$wp['dateModified'] = $ymd;
	}
	array_unshift( $g, $wp );
	return array( '@context' => 'https://schema.org', '@graph' => $g );
}

add_action( 'wp', function () {
	if ( ! dirs_is_venue() || ! dirs_venue_row() ) {
		return;
	}
	remove_action( 'wp_head', 'blockstrap_default_meta_description' );
	remove_action( 'wp_head', array( 'GeoDir_SEO', 'output_description' ) );
	remove_action( 'wp_head', array( 'GeoDir_Post_Data', 'schema' ), 10 );
	add_filter( 'pre_get_document_title', 'dirs_venue_title', 2000 );
	add_filter( 'body_class', function ( $cl ) { $cl[] = 'ds-venue-body'; return $cl; } );
	$pk = dirs_primary_kind( dirs_venue_row() ); // 0.3.0: a driving range / crazy golf page says "venue", not "course"
	if ( '' !== $pk && ! dirs_kind_is_course( $pk ) ) {
		dirs_noun_override( 'venue', 'venues' );
	}
	add_action( 'wp_head', function () {
		$r = dirs_venue_row();
		printf( '<meta name="description" content="%s">' . "\n", esc_attr( dirs_venue_description() ) );
		echo '<script type="application/ld+json">' . wp_json_encode( dirs_venue_jsonld_graph( $r ), DIRS_JSON_SCRIPT ) . "</script>\n";
	}, 3 );
	add_action( 'wp_enqueue_scripts', function () {
		dirs_enqueue_js( 'dirs-venue', 'assets/js/venue.js', array( 'dirs' ) );
	}, 20 );
}, 20 );

/* ---------- under-18s (0.3.36, Damon 27 Oct 2026) ---------- */
/**
 * Under-18s key-facts line. junior_policy is a short summary in our own words of the club's own published rule; the club
 * page link comes from junior_source ("URL (YYYY-MM-DD)", admin only). Never worded as law. Unknown -> contact the club.
 */
function dirs_junior_item( $r ) {
	$pol = trim( wp_strip_all_tags( (string) ( $r['junior_policy'] ?? '' ) ) );
	$src = trim( (string) ( $r['junior_source'] ?? '' ) );
	$url = preg_match( '#^(https?://\S+)#', $src, $m ) ? $m[1] : '';
	$dt  = preg_match( '/\((\d{4}-\d\d)-\d\d\)/', $src, $d ) ? wp_date( 'M Y', strtotime( $d[1] . '-15 12:00:00' ) ) : '';
	if ( '' === $pol ) {
		return dirs_kl_item( 'rules', 'Under-18s', esc_html( (string) dirs_cfg( 'copy.junior_fallback', 'Please contact the club for under-18 rules.' ) ) );
	}
	$h = '<span class="ds-jp">Club rule: ' . esc_html( $pol ) . '</span>';
	if ( $url && dirs_url_ok( $url ) ) {
		$h .= '<br><a class="ds-rlink2" href="' . esc_url( $url ) . '" rel="noopener" target="_blank">See the club’s own page<span class="ds-sr"> (opens in a new tab)</span></a>';
	}
	if ( $dt ) {
		$h .= ' <small class="ds-meta">Checked in ' . esc_html( $dt ) . '</small>';
	}
	return dirs_kl_item( 'rules', 'Under-18s', $h );
}

/* ---------- render ---------- */
/** Key facts item: icon inside the <dt> so the <dl> only holds div > dt + dd (valid structure). */
function dirs_kl_item( $icon, $label, $dd_html ) {
	// 0.3.75: a long value (dress code, visitor times) spans both columns of the key-facts grid instead of a tall narrow column
	$wide = mb_strlen( trim( wp_strip_all_tags( (string) $dd_html ) ) ) > 36 ? ' ds-it-w' : '';
	return '<div class="ds-it' . $wide . '"><dt>' . dirs_icon( $icon ) . esc_html( $label ) . '</dt><dd>' . $dd_html . '</dd></div>';
}

/**
 * 0.2.0: "yes" items from the merged multiselect fields (config venue.onsite_multi), e.g. hire = buggies,trolleys.
 * Returns a list of array( label, note ). A value with array( label, notes field ) carries that field as its note
 * ("Buggy hire, with conditions" + "Medical certificate needed").
 */
function dirs_onsite_multi_items( $r ) {
	$out = array();
	foreach ( (array) dirs_cfg( 'venue.onsite_multi', array() ) as $f => $map ) {
		$raw = trim( (string) ( $r[ $f ] ?? '' ) );
		if ( '' === $raw || ! dirs_col( $f ) ) {
			continue;
		}
		$have = array_filter( array_map( 'trim', explode( ',', strtolower( $raw ) ) ) );
		foreach ( (array) $map as $val => $x ) {
			if ( ! in_array( strtolower( (string) $val ), $have, true ) ) {
				continue;
			}
			$lab  = is_array( $x ) ? (string) $x[0] : (string) $x;
			$note = ( is_array( $x ) && ! empty( $x[1] ) ) ? dirs_note_text( (string) ( $r[ $x[1] ] ?? '' ) ) : '';
			$out[] = array( $lab, $note );
		}
	}
	return $out;
}
/** Labels of everything confirmed on site (yes/no fields at 'yes' + merged fields). Used by the description and Compare. */
function dirs_onsite_yes( $r ) {
	$yes = array();
	foreach ( dirs_onsite_multi_items( $r ) as $it ) {
		$yes[] = $it[0];
	}
	foreach ( (array) dirs_cfg( 'venue.onsite', array() ) as $f => $lab ) {
		if ( 'accommodation' === $f && '' !== trim( (string) ( $r['stays'] ?? '' ) ) ) {
			continue; // 0.3.32: the stays tags say it more precisely
		}
		$v = strtolower( trim( (string) ( $r[ $f ] ?? '' ) ) );
		if ( 'yes' === $v ) {
			$yes[] = $lab;
		} elseif ( 'members' === $v ) { // 0.3.1: members-only facility (never tags a venue kind)
			$yes[] = $lab . ' (members only)';
		}
	}
	return $yes;
}

/** "On site" list: merged fields + config venue.onsite yes/no fields. Blank = not stated = not shown. */
function dirs_onsite_html( $r, &$gaps = null ) {
	$li = '';
	foreach ( dirs_onsite_multi_items( $r ) as $it ) {
		$li .= '<li class="ds-f y">' . dirs_icon( 'check' ) . '<span><b>' . esc_html( $it[0] ) . '</b>' . ( '' !== $it[1] ? '<small>' . esc_html( $it[1] ) . '</small>' : '' ) . '</span></li>';
	}
	foreach ( (array) dirs_cfg( 'venue.onsite', array() ) as $f => $lab ) {
		if ( 'accommodation' === $f && '' !== trim( (string) ( $r['stays'] ?? '' ) ) ) {
			continue; // 0.3.32: the stays tags say it more precisely
		}
		$v = strtolower( trim( (string) ( $r[ $f ] ?? '' ) ) );
		if ( 'yes' === $v ) {
			$li .= '<li class="ds-f y">' . dirs_icon( 'check' ) . '<span><b>' . esc_html( $lab ) . '</b></span></li>';
		} elseif ( 'members' === $v ) {
			$li .= '<li class="ds-f y">' . dirs_icon( 'check' ) . '<span><b>' . esc_html( $lab ) . '</b><small>Members only</small></span></li>';
		} elseif ( 'no' === $v ) {
			$li .= '<li class="ds-f n">' . dirs_icon( 'close' ) . '<span><b>No ' . esc_html( strtolower( $lab ) ) . '</b></span></li>';
		} elseif ( '' !== $v && dirs_col( $f ) ) {
			$li .= '<li class="ds-f y">' . dirs_icon( 'check' ) . '<span><b>' . esc_html( $lab ) . '</b><small>' . esc_html( dirs_note_text( $r[ $f ] ) ) . '</small></span></li>';
		} elseif ( is_array( $gaps ) && dirs_col( $f ) ) {
			$gaps[] = strtolower( $lab );
		}
	}
	return '' !== $li ? '<section class="ds-box" aria-labelledby="ds-os-h"><h2 id="ds-os-h">' . dirs_icon( 'check' ) . 'On site</h2><ul class="ds-osl">' . $li . '</ul><p class="ds-meta">Only what the ' . esc_html( dirs_n( 'one' ) ) . ' itself says. Blank means not stated.</p></section>' : '';
}

function dirs_render_venue() {
	if ( ! dirs_is_venue() ) {
		return is_admin() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ? '<p>' . esc_html( dirs_n( 'One' ) . ' details appear here on each ' . dirs_n( 'one' ) . ' page.' ) . '</p>' : '';
	}
	$r = dirs_venue_row();
	if ( ! $r ) {
		return '';
	}
	$id   = (int) $r['post_id'];
	$name = html_entity_decode( $r['title'], ENT_QUOTES );
	list( $ic, $icls ) = dirs_type_icon( $r );

	/* crumbs */
	$crs = dirs_venue_crumbs( $r );
	$cr  = array();
	foreach ( $crs as $i => $c ) {
		$cr[] = $i === count( $crs ) - 1 ? '<span aria-current="page">' . esc_html( $c[0] ) . '</span>' : ( $c[1] ? '<a href="' . esc_url( $c[1] ) . '">' . esc_html( $c[0] ) . '</a>' : esc_html( $c[0] ) );
	}

	/* trust line: recorded official-source check only, never the edit date. 0.3.2: "Checked on 8 October 2026 on the
	   club’s website (example.co.uk)", naming and linking the source (inc/ai-search.php). */
	$trust = dirs_venue_checked_html( $r );
	// 0.4.7 (FSR: Sandiway hero "checked 18 Nov", price list "checked 8 Oct"): when the price list was read on an earlier
	// day than the rest of the listing, the hero says so, so the two dates never look like a contradiction.
	$tpc = (string) dirs_v( $r, 'prices_checked' );
	$tlc = function_exists( 'dirs_checked_date' ) ? (string) dirs_checked_date( (int) $r['post_id'] ) : '';
	if ( $trust && preg_match( '/^\d{4}-\d\d-\d\d$/', $tpc ) && preg_match( '/^\d{4}-\d\d-\d\d$/', $tlc ) && $tpc < $tlc && dirs_venue_prices( $r ) ) {
		$trust .= ' · prices from its price list read on <time datetime="' . esc_attr( $tpc ) . '">' . esc_html( wp_date( 'j F Y', strtotime( $tpc . ' 12:00:00' ) ) ) . '</time>';
	}
	$summ  = dirs_venue_summary( $r ); // 0.3.2: plain summary from verified fields only

	/* summary strip */
	$ci    = dirs_closure_info( $r );
	$cfull = $ci && 'full' === $ci['scope'];
	$strip = array();
	$mp    = dirs_from_price( $r, array() );
	if ( $mp ) {
		$strip[] = $mp[1] . ' ' . dirs_money( $mp[0] ) . ( ( '' !== $mp[2] && $mp[1] !== (string) dirs_cfg( 'prices.from_label', 'From' ) ) ? ' (' . $mp[2] . ')' : '' );
	}
	$golf_only = dirs_is_golf( $r ) ? array() : (array) dirs_cfg( 'venue.golf_only', array() ); // 0.3.0
	foreach ( (array) dirs_cfg( 'venue.strip', array() ) as $f => $fmt ) {
		if ( dirs_has( $r[ $f ] ?? '' ) && ! in_array( $f, $golf_only, true ) ) {
			$strip[] = sprintf( $fmt, dirs_strip_val( $r[ $f ] ) );
		}
	}
	$subs = dirs_subunits( $r );
	if ( count( $subs ) > 1 ) {
		$su      = (array) dirs_cfg( 'nouns.subunit', array( 'part', 'parts' ) );
		$strip[] = count( $subs ) . ' ' . $su[1];
	}
	if ( '' !== dirs_v( $r, 'open_hours' ) && ! $cfull ) {
		$strip[] = trim( explode( ';', (string) ( dirs_hours_lines( dirs_v( $r, 'open_hours' ) )[0] ?? '' ) )[0] );
	}

	/* chips: closure, status badge, type, config chips */
	$chips  = dirs_closure_chip( $r );
	$chips .= dirs_status_badge_html( $r );
	if ( dirs_vtype( $r ) ) {
		$chips .= '<span class="ds-chip g">' . esc_html( dirs_vtype( $r ) ) . '</span>';
	}
	// 0.3.0: every other activity here ("Driving range", "Footgolf"), each linking to its kind's page.
	foreach ( array_diff( dirs_row_kinds( $r ), array( dirs_primary_kind( $r ) ) ) as $k ) {
		$chips .= '<a class="ds-chip k" href="' . esc_url( dirs_kind_url( $k ) ) . '">' . esc_html( (string) dirs_kind( $k )['chip'] ) . '</a>';
	}
	foreach ( (array) dirs_cfg( 'venue.chips', array() ) as $f => $map ) {
		$v = trim( (string) ( $r[ $f ] ?? '' ) );
		if ( in_array( $f, $golf_only, true ) ) {
			continue;
		}
		if ( '' !== $v && isset( $map[ $v ] ) && ! $cfull ) {
			$chips .= '<span class="ds-chip ' . esc_attr( $map[ $v ][1] ?? '' ) . '">' . esc_html( $map[ $v ][0] ) . '</span>';
		}
	}

	/* actions: Book online (vetted) first, then website, call, directions */
	$web  = dirs_url_ok( dirs_v( $r, 'website' ) ) ? dirs_v( $r, 'website' ) : '';
	$tel  = dirs_tel( dirs_v( $r, 'phone' ) );
	$dir  = dirs_directions_url( $r );
	$acts = '';
	if ( $web ) {
		$acts .= '<a class="ds-btn green" href="' . esc_url( $web ) . '" rel="noopener" target="_blank">' . dirs_icon( 'globe' ) . ( dirs_is_facebook_url( $web ) ? 'Facebook page' : 'Official website' ) . '<span class="ds-sr"> (opens in a new tab)</span></a>';
	}
	if ( $tel ) {
		$acts .= '<a class="ds-btn' . ( $cfull ? ' off' : '' ) . '" href="' . esc_attr( $tel ) . '">' . dirs_icon( 'phone' ) . 'Call ' . esc_html( dirs_phone_display( dirs_v( $r, 'phone' ) ) ) . '</a>';
	}
	if ( $dir ) {
		$acts .= '<a class="ds-btn" href="' . esc_url( $dir ) . '" rel="noopener" target="_blank">' . dirs_icon( 'pin' ) . 'Directions<span class="ds-sr"> (Google Maps, opens in a new tab)</span></a>';
	}
	$cacts = $acts; // contact card keeps website / call / directions only
	$bookb = dirs_booking_button( $r );
	if ( $bookb ) {
		$acts = $bookb . $acts;
	}

	/* closure notice */
	$notice = '';
	if ( $ci ) {
		$notice = '<section class="ds-notice" role="note" aria-labelledby="ds-closed-h"><h2 id="ds-closed-h">' . ( $cfull ? 'Closed' : 'Closure notice' ) . '</h2>'
			. implode( '', array_map( function ( $s ) { return '<p>' . esc_html( $s ) . '</p>'; }, $ci['sentences'] ) )
			. '<p class="ds-meta">Check the ' . esc_html( dirs_n( 'one' ) ) . '’s website before you travel.</p></section>';
	}

	/* about + sub-units */
	$gaps   = array();
	$about  = trim( wp_strip_all_tags( (string) $r['post_content'] ) );
	$abouth = '';
	if ( $about || $subs ) {
		$su     = (array) dirs_cfg( 'nouns.subunit', array( 'part', 'parts' ) );
		$abouth = '<section class="ds-box" aria-labelledby="ds-about-h"><h2 id="ds-about-h">' . dirs_icon( $ic ) . esc_html( dirs_is_golf( $r ) ? (string) dirs_cfg( 'copy.about_heading', 'About' ) : 'About this ' . dirs_n( 'one' ) ) . '</h2>'
			. ( $about ? wpautop( esc_html( $about ) ) : '' )
			. ( count( $subs ) > 1 ? '<h3 class="ds-sub3">' . esc_html( dirs_ucfirst( $su[1] ) ) . '</h3><ul class="ds-lakes">' . implode( '', array_map( function ( $l ) { return '<li>' . esc_html( $l ) . '</li>'; }, $subs ) ) . '</ul>' : '' )
			. '</section>';
	}

	/* on site */
	$fach = dirs_onsite_html( $r, $gaps );

	/* rules */
	$rulesh = '';
	if ( '' !== dirs_v( $r, 'rules' ) ) {
		$items = dirs_note_bullets( dirs_v( $r, 'rules' ) );
		if ( $items ) {
			$rulesh = '<section class="ds-box" aria-labelledby="ds-rules-h"><h2 id="ds-rules-h">' . dirs_icon( 'rules' ) . esc_html( (string) dirs_cfg( 'venue.rules_heading', 'Rules' ) ) . '</h2><ul class="ds-bl">'
				. implode( '', array_map( function ( $x ) { return '<li>' . esc_html( $x ) . '</li>'; }, $items ) )
				. '</ul><p class="ds-meta">Check with the ' . esc_html( dirs_n( 'one' ) ) . ' before you go.</p></section>';
		}
	}

	/* prices and booking: own-site prices page + "also run by" line */
	$links = '';
	$pu    = dirs_prices_url( $r );
	if ( $pu && ! $cfull && $pu !== dirs_booking_url( $r ) ) {
		$links .= '<a class="ds-btn" href="' . esc_url( $pu ) . '" rel="noopener" target="_blank">' . dirs_icon( 'ticket' ) . esc_html( (string) dirs_cfg( 'booking.prices_label', 'Prices and booking' ) ) . '<span class="ds-sr"> (opens in a new tab)</span></a>';
	}
	$alsoh = function_exists( 'dirs_club_also_html' ) ? dirs_club_also_html( $r ) : '';
	$links .= function_exists( 'dirs_partner_links_html' ) ? dirs_partner_links_html( $r ) : ''; // 0.2.0: OFF unless config affiliate.enabled
	$tickh = ( $links || $alsoh ) ? '<section class="ds-box" aria-labelledby="ds-tk-h"><h2 id="ds-tk-h">' . dirs_icon( 'ticket' ) . 'Prices and booking</h2>' . $alsoh . ( $links ? '<div class="ds-vacts2">' . $links . '</div>' : '' ) . '</section>' : '';

	if ( '' === dirs_v( $r, 'email' ) ) {
		$gaps[] = 'email';
	}
	if ( '' === dirs_v( $r, 'phone' ) ) {
		$gaps[] = 'phone';
	}
	if ( ! dirs_venue_prices( $r ) ) {
		$gaps[] = 'prices';
	}
	// 0.2.0: unknowns are hidden (decision 8 Oct 2026); the gaps line only comes back with config venue.show_gaps = true.
	$gaph = ( $gaps && dirs_cfg( 'venue.show_gaps', false ) ) ? '<p class="ds-gapline"><b>Not yet listed:</b> ' . esc_html( implode( ', ', array_unique( $gaps ) ) ) . '. Know these? <a class="ds-rlink2" href="' . esc_url( dirs_report_url( $id ) ) . '">Report a change</a></p>' : '';

	/* key facts: price table */
	$ph = '';
	foreach ( dirs_venue_prices( $r ) as $g => $rows ) {
		$ph .= '<tr class="ds-pg"><th colspan="2" scope="colgroup">' . esc_html( $g ) . '</th></tr>';
		foreach ( $rows as $p ) {
			$ph .= '<tr><th scope="row">' . esc_html( $p[0] ) . '</th><td>' . esc_html( $p[1] ) . '</td></tr>';
		}
	}
	$oldf = function_exists( 'dirs_fee_old_info' ) ? dirs_fee_old_info( $r ) : null;
	$ph = '' !== $ph ? '<table class="ds-pt"><caption class="ds-sr">Prices</caption><tbody>' . $ph . '</tbody></table>' : '<p class="ds-np">' . esc_html( (string) dirs_cfg( dirs_is_golf( $r ) ? 'copy.no_price' : 'copy.no_price_other', 'Prices: see website' ) ) . '</p>';
	// 0.3.58 (MR round 2): ONE fee line: "From £30 · checked 1 November 2026 · price list on club.co.uk", and the
	// season as its own label. The source link is the club's own price page (prices_url).
	if ( dirs_venue_prices( $r ) ) {
		$pc   = dirs_v( $r, 'prices_checked' );
		$pcl  = preg_match( '/^\d{4}-\d\d-\d\d$/', $pc ) ? wp_date( 'j F Y', strtotime( $pc . ' 12:00:00' ) ) : '';
		$pss  = dirs_season_display( trim( (string) preg_replace( '/\s*\(((?:(?!undated|not dated)[^()])*)\)/i', ', $1', dirs_v( $r, 'price_season' ) ) ) ); // 0.4.7: plain words
		$fp   = dirs_from_price( $r, array() );
		$pu   = dirs_v( $r, 'prices_url' );
		$bits = array();
		if ( $fp ) { $bits[] = esc_html( 'From ' . dirs_money( $fp[0] ) ); }
		if ( $pcl ) { $bits[] = '<span>checked <time datetime="' . esc_attr( $pc ) . '">' . esc_html( $pcl ) . '</time></span>'; }
		if ( preg_match( '#^https?://#i', $pu ) ) { $bits[] = '<a href="' . esc_url( $pu ) . '" rel="noopener" target="_blank">price list on ' . esc_html( preg_replace( '/^www\./', '', (string) wp_parse_url( $pu, PHP_URL_HOST ) ) ) . '<span class="ds-sr"> (opens in a new tab)</span></a>'; }
		if ( $pcl || $pss ) {
			$ph .= '<p class="ds-meta ds-pdate">' . implode( ' · ', $bits ) . ( '' !== $pss ? ' <span class="ds-season">' . esc_html( $pss ) . '</span>' : '' ) . '</p>';
		}
	}
	if ( $oldf ) { // 0.4.7 (FSR MUST 2): out-of-date official prices stay on show, with a clear note first
		$ph = '<p class="ds-oldfee" role="note">' . esc_html( $oldf['note'] ) . '</p>' . $ph;
	}
	if ( '' !== dirs_book( $r ) ) {
		$ph .= '<dl class="ds-acc"><dt>Access</dt><dd>' . esc_html( (string) ( dirs_cfg( 'status', array() )[ dirs_v( $r, 'access' ) ][2] ?? dirs_book( $r ) ) ) . '</dd></dl>';
	}
	if ( '' !== dirs_v( $r, 'price_notes' ) ) {
		list( $pn, $pdrop ) = dirs_note_safe_parts( dirs_v( $r, 'price_notes' ) ); // unsafe sentences are left out, the rest is shown
		$pn = dirs_price_notes_display( $r, $pn ); // 0.4.7: the lead names the fee it describes
		$webl = $web ? '<a href="' . esc_url( $web ) . '" rel="noopener" target="_blank">see the ' . esc_html( dirs_n( 'one' ) ) . '’s website<span class="ds-sr"> (opens in a new tab)</span></a>' : 'see the ' . esc_html( dirs_n( 'one' ) ) . '’s website';
		$ph  .= '' === $pn ? '<p class="ds-rawna">Full price details: ' . $webl . '</p>' : '<details class="ds-raw"><summary>Full price details</summary><p>' . esc_html( $pn ) . '</p>' . ( $pdrop ? '<p class="ds-rawna">More price details: ' . $webl . '</p>' : '' ) . '</details>';
	}
	$kl = '';
	foreach ( (array) dirs_cfg( 'venue.facts', array() ) as $f => $x ) {
		if ( dirs_has( $r[ $f ] ?? '' ) && ! in_array( $f, $golf_only, true ) ) { // 0.3.0: no par / dress code on a driving range
			// array( label, icon[, format] ): with a format ('%s yards') the value is a short value, not a sentence
			$fv  = trim( (string) $r[ $f ] );
			$fv  = isset( $x[2] ) ? dirs_fact_short( $fv, $x[2] ) : dirs_note_text( $fv ); // 0.3.3: '71.2' keeps its decimal
			$kl .= dirs_kl_item( $x[1] ?? 'rules', $x[0], esc_html( $fv ) );
		}
	}
	if ( '' !== dirs_v( $r, 'open_hours' ) ) {
		$ohl = dirs_hours_lines( dirs_v( $r, 'open_hours' ) ); // 0.3.3: one line per stored line, each escaped
		if ( $ohl ) {
			$ohl[0] = $cfull ? 'Closed at present (see the notice above). Usual hours: ' . $ohl[0] : $ohl[0];
			$kl    .= dirs_kl_item( 'clock', 'Open times', '<span class="ds-hours">' . implode( '<br>', array_map( 'esc_html', $ohl ) ) . '</span>' );
		}
	}
	$kl .= dirs_junior_item( $r ); // 0.3.36: Under-18s line (club rule from the official site, else contact the club)
	$grp = dirs_v( $r, 'group' );
	if ( '' !== $grp && html_entity_decode( $grp ) !== $name ) {
		$gw  = (array) dirs_cfg( 'nouns.group', array( 'owner', 'owners' ) );
		$kl .= dirs_kl_item( 'club', dirs_ucfirst( $gw[0] ) . ' or owner', esc_html( $grp ) );
	}
	$kl  .= dirs_kl_item( 'rules', $trust ? 'Last checked' : 'Something out of date?', ( $trust ? esc_html( (string) dirs_venue_checked_parts( $r )['date'] ) . '<br>' : '' ) . '<a class="ds-rlink2" href="' . esc_url( dirs_report_url( $id ) ) . '">Report a change</a>' . ( function_exists( 'dirs_claim_url' ) ? '<br><span class="ds-claimln">Run this club? <a href="' . esc_url( dirs_claim_url( $id ) ) . '">Claim this listing</a> · <a href="' . esc_url( dirs_badge_url( $id ) ) . '">Get a badge</a></span>' : '' ) );
	$kfh  = '<section class="ds-box ds-kf" data-ds="key-facts" aria-labelledby="ds-kf-h"><h2 id="ds-kf-h">' . dirs_icon( 'ticket' ) . 'Key facts</h2><div class="ds-kfin">' . $ph . '</div><dl class="ds-kl">' . $kl . '</dl></section>';

	/* contact */
	$addr = dirs_addr_join( array( $r['street'] ?? '', $r['city'] ?? '', $r['zip'] ?? '' ) ); // 0.3.75: town once
	$ct   = '';
	if ( '' !== dirs_v( $r, 'phone' ) ) {
		$ct .= '<dt>Phone</dt><dd>' . ( $tel ? '<a href="' . esc_attr( $tel ) . '">' . esc_html( dirs_phone_display( dirs_v( $r, 'phone' ) ) ) . '</a>' : esc_html( dirs_v( $r, 'phone' ) ) ) . '</dd>';
	}
	if ( '' !== dirs_v( $r, 'email' ) && is_email( dirs_v( $r, 'email' ) ) ) {
		$ct .= '<dt>Email</dt><dd><a href="mailto:' . esc_attr( dirs_v( $r, 'email' ) ) . '">' . esc_html( dirs_v( $r, 'email' ) ) . '</a></dd>';
	}
	if ( $addr ) {
		$ct .= '<dt>Address</dt><dd>' . esc_html( $addr ) . '</dd>';
	}
	$soc = array();
	foreach ( array( 'facebook' => 'Facebook', 'instagram' => 'Instagram' ) as $k => $lab ) {
		if ( dirs_has( $r[ $k ] ?? '' ) && dirs_url_ok( trim( $r[ $k ] ) ) ) {
			$soc[] = '<a href="' . esc_url( trim( $r[ $k ] ) ) . '" rel="noopener" target="_blank">' . $lab . '<span class="ds-sr"> (opens in a new tab)</span></a>';
		}
	}
	if ( $soc ) {
		$ct .= '<dt>Social</dt><dd>' . implode( ' · ', $soc ) . '</dd>';
	}
	$cth = '<section class="ds-box ds-contact" aria-labelledby="ds-ct-h"><h2 id="ds-ct-h">' . dirs_icon( 'phone' ) . 'Contact</h2>' . ( $ct ? '<dl class="ds-cdl">' . $ct . '</dl>' : '' ) .
		( $cacts ? '<div class="ds-cacts">' . $cacts . '</div>' : '' ) . ( $web ? '<p class="ds-url">' . esc_html( dirs_domain( $web ) ) . '</p>' : '' ) . '</section>';

	/* nearby + map data */
	// 0.3.74: venue.nearby_count (8) closest published courses; the rest of the same pool feeds "similar nearby".
	$nbpool = dirs_venue_nearby( $r, 60 );
	$near   = array_slice( $nbpool, 0, max( 1, (int) dirs_cfg( 'venue.nearby_count', 8 ) ) );
	$nbh   = '';
	$mnear = array();
	foreach ( $near as $i => $n ) {
		$num = $i + 1;
		list( $nic, $ncls ) = dirs_type_icon( $n );
		$facts = '';
		foreach ( dirs_price_rows( $n ) as $row ) {
			$facts .= '<div><dt>' . esc_html( $row[0] ) . '</dt><dd>' . wp_kses( $row[1], array( 'small' => array() ) ) . '</dd></div>';
		}
		$nch  = '<span class="ds-chip">' . esc_html( dirs_miles_n( number_format( (float) $n['mi'], 1 ) ) ) . '</span>' . dirs_closure_chip( $n ) . dirs_status_badge_html( $n ) . ( dirs_vtype( $n ) ? '<span class="ds-chip g">' . esc_html( dirs_vtype( $n ) ) . '</span>' : '' );
		$nurl = get_permalink( $n['post_id'] );
		$nt   = html_entity_decode( $n['post_title'], ENT_QUOTES );
		$nbh .= '<li class="ds-nbc"><span class="ds-nnum" aria-hidden="true">' . $num . '</span><div class="ds-rh"><span class="ds-ticon ' . esc_attr( $ncls ) . '" aria-hidden="true">' . dirs_icon( $nic ) . '</span><div><h3><a class="ds-rlink" href="' . esc_url( $nurl ) . '"><span class="ds-sr">' . $num . '. </span>' . esc_html( $nt ) . '</a></h3><p class="ds-rloc">' . esc_html( dirs_place_line( $n ) ) . '</p></div></div><div class="ds-tags">' . $nch . '</div>' . ( $facts ? '<dl class="ds-facts">' . $facts . '</dl>' : '' ) . '<div class="ds-rf">' . dirs_card_tools( $n['post_id'], $nt ) . '<span class="ds-vlink" aria-hidden="true">View ' . esc_html( dirs_n( 'one' ) ) . ' ›</span></div></li>';
		$mnear[] = array( (float) $n['latitude'], (float) $n['longitude'], $nt, $nurl, $num );
	}

	$has_lat = is_numeric( $r['latitude'] ?? '' ) && is_numeric( $r['longitude'] ?? '' );
	// 0.3.7: fewer than venue.nearby_min nearby (same landmass, within the cap) = a "More in <county>" link, no padding
	$nbcap  = (int) dirs_cfg( 'venue.nearby_max_miles', 30 );
	$nbisl  = function_exists( 'dirs_row_landmass' ) ? ( dirs_landmass_islands()[ dirs_row_landmass( $r ) ][0] ?? '' ) : '';
	$nbsub  = $near
		? 'Closest ' . dirs_n( 'many' ) . ' by straight-line distance, any owner, within ' . dirs_miles_n( $nbcap ) . ( '' !== $nbisl ? ' on ' . $nbisl : '' ) . '.'
		: 'No other ' . dirs_n( 'many' ) . ' within ' . dirs_miles_n( $nbcap ) . ( '' !== $nbisl ? ' on ' . $nbisl : '' ) . '.';
	$nbmore = '';
	$nbcty  = trim( (string) ( $r['county'] ?? ( $r['region'] ?? '' ) ) );
	// 0.3.74: only when the county list has more than this course (a one-course county page would just loop back here).
	if ( $has_lat && count( $near ) < (int) dirs_cfg( 'venue.nearby_min', 3 ) && '' !== $nbcty && dirs_venue_county_count( $r ) > 1 ) {
		$nbmore = '<p class="ds-nbmore"><a class="ds-rlink2" href="' . esc_url( dirs_county_url( $nbcty, (string) ( $r['country'] ?? '' ) ) ) . '">' . esc_html( 'More ' . dirs_n( 'many' ) . ' in ' . $nbcty ) . ' ›</a></p>';
	}
	$has_geo = dirs_pin_shown( $r ); // 0.3.6: false for a medium / low / unchecked pin in venue.pin_strict_countries (NI)
	// 0.3.7: a confirmed pin says where it came from (venue.pin_notes); only a genuinely approximate pin says "approximate"
	$pinnote = (string) ( dirs_cfg( 'venue.pin_notes', array() )[ dirs_v( $r, 'pin_source' ) ] ?? 'Pin checked against an official source.' );
	$pinlink = '';
	if ( ! dirs_pin_confirmed( $r ) ) {
		// Approximate pin = no maps link at all. Point to the listing's own website instead (never a personal contact).
		$pinnote = 'Pin position is approximate, so we don’t give map directions.';
		$pweb    = $web && ! preg_match( '#^https?://([^/]+\.)?(facebook|fb|instagram|twitter|x|tiktok|wa|whatsapp)\.(com|me)\b#i', $web ) ? $web : '';
		if ( $pweb ) {
			$pinlink = '<a class="ds-btn green ds-pinweb" href="' . esc_url( $pweb ) . '" rel="noopener" target="_blank">' . dirs_icon( 'globe' ) . esc_html( 'Check the ' . dirs_n( 'one' ) . '’s website for directions' ) . '<span class="ds-sr"> (opens in a new tab)</span></a>';
		}
	}
	$loch = '';
	if ( $has_geo ) {
		$map_on  = ! function_exists( 'dirs_maps_on' ) || dirs_maps_on();
		$map_h   = '';
		if ( $map_on ) {
			$map_h = '<div class="ds-vmap" data-ds-vmap role="region" aria-label="' . esc_attr( 'Map of ' . $name . ' and nearby ' . dirs_n( 'many' ) ) . '"><p class="ds-map-ph"><span class="ds-map-js">Loading the map…</span><span class="ds-map-nojs">The map needs JavaScript. Use the Directions button for a route.</span></p></div>'
				. '<div class="ds-mleg"><span><i class="m1"></i>' . esc_html( $name ) . '</span>' . ( $mnear ? '<span><i class="m2"></i>' . esc_html( 'Nearby ' . dirs_n( 'many' ) . ' (numbered as below)' ) . '</span>' : '' ) . '</div>'
				. '<script type="application/json" id="ds-vmapdata">' . wp_json_encode( array( 'main' => array( (float) $r['latitude'], (float) $r['longitude'], $name ), 'near' => $mnear ), DIRS_JSON_SCRIPT ) . '</script>';
		}
		$addr_h = $addr ? '<p class="ds-loc-addr">' . dirs_icon( 'pin' ) . ' ' . esc_html( $addr ) . '</p>' : '';
		$loch = '<section class="ds-box" aria-labelledby="ds-loc-h"><h2 id="ds-loc-h">' . dirs_icon( 'pin' ) . 'Location</h2>'
			. $addr_h . $map_h
			. '<p class="ds-meta">' . esc_html( $pinnote ) . '</p>' . $pinlink . ( $dir ? '<a class="ds-btn" href="' . esc_url( $dir ) . '" rel="noopener" target="_blank">' . dirs_icon( 'pin' ) . 'Directions<span class="ds-sr"> (Google Maps, opens in a new tab)</span></a>' : '' )
			. '</section>';
	}
	if ( $has_lat && ! $has_geo ) { // 0.3.6: no map, no pin, no directions until the pin is checked
		$loch = '<section class="ds-box" aria-labelledby="ds-loc-h"><h2 id="ds-loc-h">' . dirs_icon( 'pin' ) . 'Location</h2>'
			. '<p class="ds-meta ds-nopin">' . esc_html( 'We don’t show a map pin for this ' . dirs_n( 'one' ) . ' yet: its position has not been checked against the official address.' ) . '</p>' . $pinlink . '</section>';
	}

	/* reviews (GeoDirectory's own reviews + form, printed once) */
	$rev = '';
	if ( dirs_reviews_on() && ( comments_open( $id ) || get_comments_number( $id ) ) ) { // 0.3.0: off while undecided
		$rv = do_shortcode( '[gd_single_reviews]' );
		if ( trim( wp_strip_all_tags( $rv, true ) ) !== '' ) {
			$rev = '<section class="ds-box ds-reviews" aria-labelledby="ds-rev-h"><h2 id="ds-rev-h">' . dirs_icon( 'rules' ) . 'Reviews</h2>' . $rv . '</section>';
		}
	}

	/* mobile bar */
	$mbar = '';
	if ( $tel || $dir || $web ) {
		$callb = $tel ? '<a class="' . ( $ci ? ( $cfull ? 'off' : '' ) : 'g' ) . '" href="' . esc_attr( $tel ) . '">' . dirs_icon( 'phone' ) . 'Call</a>' : '';
		$dirb  = $dir ? '<a href="' . esc_url( $dir ) . '" rel="noopener" target="_blank">' . dirs_icon( 'pin' ) . 'Directions<span class="ds-sr"> (opens in a new tab)</span></a>' : '';
		$webb  = $web ? '<a' . ( $ci ? ' class="g"' : '' ) . ' href="' . esc_url( $web ) . '" rel="noopener" target="_blank">' . dirs_icon( 'globe' ) . 'Website<span class="ds-sr"> (opens in a new tab)</span></a>' : '';
		$mbar  = '<nav class="ds-mbar" aria-label="Quick actions">' . ( $ci ? $webb . $dirb . $callb : $callb . $dirb . $webb ) . '</nav>';
	}
	$first    = array_values( dirs_countries() )[0] ?? '';
	$addrline = trim( dirs_addr_join( array( $r['street'] ?? '', $r['city'] ?? '', $r['county'] ?? ( $r['region'] ?? '' ), ( $first !== ( $r['country'] ?? $first ) ) ? $r['country'] : '' ) ) . ' ' . trim( (string) ( $r['zip'] ?? '' ) ) ); // 0.3.75: "Hoylake, Wirral, Hoylake" -> town once
	$banner   = is_readable( DIRS_DIR . '/assets/img/venue-strip.svg' );

	ob_start();
	?>
	<div class="ds ds-venue<?php echo $mbar ? ' has-mbar' : ''; ?>">
		<div class="ds-wrap">
			<nav class="ds-crumb" aria-label="Breadcrumb"><?php echo implode( ' <span aria-hidden="true">›</span> ', $cr ); // phpcs:ignore ?></nav>
			<div class="ds-vg">
				<div class="ds-vmain">
					<header class="ds-vh">
						<div class="ds-ttl"><span class="ds-ticon <?php echo esc_attr( $icls ); ?>" aria-hidden="true"><?php echo dirs_icon( $ic ); // phpcs:ignore ?></span><h1><?php echo esc_html( $name ); ?></h1></div>
						<?php if ( '' !== $summ ) : ?><p class="ds-summary"><?php echo esc_html( $summ ); ?></p><?php endif; ?>
						<?php echo $notice; // phpcs:ignore ?>
						<?php if ( '' !== $addrline ) : ?><p class="ds-addr"><?php echo dirs_icon( 'pin' ); // phpcs:ignore ?><span><?php echo esc_html( $addrline ); ?></span></p><?php endif; ?>
						<?php if ( $trust ) : ?><p class="ds-trust"><span><?php echo $trust; // phpcs:ignore -- escaped in dirs_venue_checked_html() ?></span></p><?php endif; ?>
						<?php if ( $strip ) : ?><p class="ds-strip"><?php echo implode( '', array_map( function ( $x ) { return '<span>' . esc_html( $x ) . '</span>'; }, $strip ) ); // phpcs:ignore ?></p><?php endif; ?>
						<?php if ( $chips ) : ?><div class="ds-tags ds-vchips"><?php echo $chips; // phpcs:ignore ?></div><?php endif; ?>
						<?php if ( $acts ) : ?><div class="ds-vacts"><?php echo $acts; // phpcs:ignore ?></div><?php endif; ?>
						<?php if ( $bookb ) : ?><div class="ds-vbookm"><?php echo $bookb; // phpcs:ignore -- phones: header buttons are replaced by the bottom bar ?></div><?php endif; ?>
						<?php echo dirs_venue_tools( $r ); // Save / Compare / Share / Report a change // phpcs:ignore ?>
					</header>
					<?php if ( $banner ) : ?><div class="ds-banner" role="img" aria-label="<?php echo esc_attr( 'Illustration – no photos of this ' . dirs_n( 'one' ) . ' yet' ); ?>"></div><?php endif; ?>
					<?php echo $abouth . $fach . $rulesh . $tickh . $gaph . $loch . $rev . (string) apply_filters( 'dirs_venue_ask_box', '', $r ); // 0.4.3: "Ask about this course" (mu-plugin ukgm-golf-assist) // phpcs:ignore ?>
				</div>
				<aside class="ds-vside" aria-label="Key facts and contact"><?php echo $kfh . $cth . dirs_weather_box( $r ); // phpcs:ignore ?></aside>
			</div>
			<?php if ( $nbh || $nbmore ) : ?>
			<section class="ds-sec ds-nearby" aria-labelledby="ds-nb-h"><h2 id="ds-nb-h"><?php echo esc_html( 'Nearby ' . dirs_n( 'many' ) ); ?></h2><p class="ds-sub"><?php echo esc_html( $nbsub ); ?></p><?php echo $nbh ? '<ol class="ds-nbs">' . $nbh . '</ol>' : ''; // phpcs:ignore ?><?php echo $nbmore; // phpcs:ignore ?></section>
			<?php endif; ?>
			<?php echo dirs_venue_more_links( $r, $nbpool, count( $near ) ); // 0.3.74: similar courses nearby + area guides // phpcs:ignore ?>
		</div>
		<?php echo $mbar; // phpcs:ignore ?>
	</div>
	<?php
	return ob_get_clean();
}

/**
 * 0.3.75 (review: "Green 6, 800"): a short key-fact value in its format ('%s yards'). Numbers get thousands
 * separators; a list "9,18" gets a space after its commas, but a thousands comma ("6,800") is left alone; and the unit
 * word is not added twice ("1,127 yards yards").
 */
/**
 * 0.3.76 (bug from 0.3.75: "club terms, Aug 2,022"): thousands commas only on real lengths. A 4-5 digit number gets a
 * comma when a length word follows it (yards / yds / yd / metres / meters / m), or - in a length field ($len) - when it
 * is not year-like (a month or year word before it, a "/" or "-digits" after it, or a 19xx/20xx value with no unit).
 * Never touches years, phone numbers (leading 0 or 5+ digit runs with spaces), postcodes or prices (£ before it).
 */
function dirs_length_commas( $s, $len = false ) {
	return (string) preg_replace_callback(
		'/(?<![\d,.£$€\/:-])(?<!\d )(\d{4,5})(?![\d,.\/]|-\d|\s\d)(\s*(?:yards?|yds?|metres?|meters?|m)\b)?/iu',
		function ( $m ) use ( $len ) {
			$n    = $m[1];
			$unit = isset( $m[2] ) && '' !== $m[2];
			if ( '0' === $n[0] ) { return $m[0]; } // phone / code
			if ( ! $unit ) {
				if ( ! $len ) { return $m[0]; }
				if ( preg_match( '/^(19|20)\d\d$/', $n ) ) { return $m[0]; } // a year in a length field ("2026 card")
			}
			return number_format_i18n( (float) $n ) . ( $unit ? $m[2] : '' );
		},
		(string) $s
	);
}

function dirs_fact_short( $fv, $fmt ) {
	$fv = trim( (string) $fv );
	$is_len = false !== stripos( (string) $fmt, 'yard' ) || false !== stripos( (string) $fmt, 'metre' );
	if ( is_numeric( $fv ) ) {
		$fv = ( $is_len || (float) $fv < 1000 ) ? number_format_i18n( (float) $fv, dirs_decimals( $fv ) ) : $fv;
	} else {
		$fv = (string) preg_replace( '/,(?!\s)(?!(?<=\d,)\d{3}(?!\d))/', ', ', $fv );
		$fv = dirs_length_commas( $fv, $is_len );
	}
	$unit = trim( str_replace( '%s', '', (string) $fmt ) );
	if ( '' !== $unit && ( false !== stripos( $fv, rtrim( $unit, 's' ) ) || ( $is_len && preg_match( '/\d\s*(yds?|metres?|meters?|m)\b/i', $fv ) ) ) ) { // 0.3.76: "6,800 yds" not "yds yards
		return $fv;
	}
	if ( preg_match( '/^(.*\d)\s*(\([^()]*\))$/s', $fv, $m ) ) { // "6,169 (18 holes)" -> "6,169 yards (18 holes)"
		return sprintf( $fmt, $m[1] ) . ' ' . $m[2];
	}
	return sprintf( $fmt, $fv );
}

/**
 * 0.3.75 (review: "Hoylake, Wirral, Hoylake", "Porthcawl … Porthcawl"): join address parts with ", ", each
 * comma-separated piece once (case- and space-insensitive). Pieces listed in $skip are left out as well.
 */
function dirs_addr_join( $parts, $skip = array() ) {
	$norm = function ( $x ) { return strtolower( (string) preg_replace( '/[^a-z0-9]+/i', '', remove_accents( (string) $x ) ) ); };
	$seen = array();
	foreach ( (array) $skip as $x ) {
		if ( '' !== $norm( $x ) ) { $seen[ $norm( $x ) ] = true; }
	}
	$out = array();
	foreach ( (array) $parts as $p ) {
		foreach ( explode( ',', (string) $p ) as $seg ) {
			$seg = trim( $seg );
			$k   = $norm( $seg );
			if ( '' === $k || isset( $seen[ $k ] ) ) {
				continue;
			}
			$seen[ $k ] = true;
			$out[]      = $seg;
		}
	}
	return implode( ', ', $out );
}
