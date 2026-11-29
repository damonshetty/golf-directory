<?php
/**
 * Listing tools
 * - "Info last checked: Sept 2026": only from the last_checked field (a recorded official-source check). Never post_modified.
 * - Directions: only for a confirmed pin (config venue.pin_confirmed); Google Maps dir link with lat,lng, swapped to
 *   maps.apple.com on Apple devices by dirs.js. No API key.
 * - Save (heart), Compare (up to 3) and Share buttons on venue pages and cards. Saved and compare lists live only in the
 *   visitor's browser (localStorage "dirs-saved", "dirs-compare"): no cookie, no account, nothing sent to the server.
 * - /saved/ lists saved venues from the cached search index (no extra request when the index is already cached).
 * - /compare/?v=1,2,3 shows a side-by-side table (the page reads the browser's compare list and adds ?v= itself).
 */
defined( 'ABSPATH' ) || exit;

/* ---------------- Last checked ---------------- */
/**
 * post ID => Y-m-d of the last RECORDED official-source check (config fields.last_checked). Never the post's edit date:
 * set this field only when someone has read the listing's own website (see the fact-check skill in the README).
 */
function dirs_checked_map() {
	static $m = null;
	if ( null === $m ) {
		global $wpdb;
		$m  = array();
		$lc = dirs_field( 'last_checked' );
		if ( dirs_col( $lc ) ) {
			foreach ( (array) $wpdb->get_results( 'SELECT post_id, ' . $lc . ' AS d FROM ' . dirs_table() . " WHERE {$lc} REGEXP '^[0-9]{4}-[0-9]{2}-[0-9]{2}'", ARRAY_A ) as $r ) { // phpcs:ignore
				$m[ (int) $r['post_id'] ] = substr( $r['d'], 0, 10 );
			}
		}
	}
	return $m;
}
/** Recorded official-source check date (Y-m-d) for a listing, or ''. */
function dirs_checked_date( $id ) {
	return (string) ( dirs_checked_map()[ (int) $id ] ?? '' );
}
/** "Sept 2026" style month (UK short forms). */
function dirs_month_label( $ymd ) {
	if ( ! preg_match( '/^(\d{4})-(\d\d)-\d\d$/', (string) $ymd, $m ) ) {
		return '';
	}
	$n = array( 1 => 'Jan', 'Feb', 'Mar', 'Apr', 'May', 'June', 'July', 'Aug', 'Sept', 'Oct', 'Nov', 'Dec' );
	return ( $n[ (int) $m[2] ] ?? '' ) ? $n[ (int) $m[2] ] . ' ' . $m[1] : '';
}
function dirs_checked_label( $id ) {
	return dirs_month_label( dirs_checked_date( $id ) );
}
/** 0.4.5: "18 Nov 2026" (the compare page shows the exact day each course was checked). */
function dirs_day_label( $ymd ) {
	$m = dirs_month_label( $ymd );
	return '' !== $m ? (int) substr( (string) $ymd, 8, 2 ) . ' ' . $m : '';
}

/* ---------------- Directions ---------------- */
/**
 * Directions only to a pin whose source is in config venue.pin_confirmed (official map, official postcode, owner ...).
 * 0.3.6: a source listed in venue.pin_country_only counts only in that country (sportni_checked: Northern Ireland).
 */
function dirs_pin_confirmed( $r ) {
	if ( ! is_numeric( $r['latitude'] ?? '' ) || ! is_numeric( $r['longitude'] ?? '' ) || ! (float) $r['latitude'] ) {
		return false;
	}
	$src = dirs_v( $r, 'pin_source' );
	if ( ! in_array( $src, (array) dirs_cfg( 'venue.pin_confirmed', array() ), true ) ) {
		return false;
	}
	$only = (array) dirs_cfg( 'venue.pin_country_only', array() );
	return ! isset( $only[ $src ] ) || in_array( strtolower( trim( (string) ( $r['country'] ?? '' ) ) ), array_map( 'strtolower', (array) $only[ $src ] ), true );
}

/** 0.3.6: may this listing's pin appear at all (maps, nearby map)? In venue.pin_strict_countries only a confirmed pin. */
function dirs_pin_shown( $r ) {
	if ( ! is_numeric( $r['latitude'] ?? '' ) || ! is_numeric( $r['longitude'] ?? '' ) ) {
		return false;
	}
	$strict = array_map( 'strtolower', (array) dirs_cfg( 'venue.pin_strict_countries', array() ) );
	return ! in_array( strtolower( trim( (string) ( $r['country'] ?? '' ) ) ), $strict, true ) || dirs_pin_confirmed( $r );
}

/** SQL for "this row's pin is confirmed" (detail table alias $a), the twin of dirs_pin_confirmed(); '0' if none can be. */
function dirs_pin_confirmed_sql( $a = 'd' ) {
	$a  = preg_replace( '/\W/', '', $a );
	$ps = (string) dirs_field( 'pin_source' );
	if ( '' === $ps || ! dirs_col( $ps ) ) {
		return '0';
	}
	$only = (array) dirs_cfg( 'venue.pin_country_only', array() );
	$ok   = array();
	foreach ( (array) dirs_cfg( 'venue.pin_confirmed', array() ) as $src ) {
		$ok[] = isset( $only[ $src ] )
			? "( {$a}.`$ps` = '" . esc_sql( $src ) . "' AND {$a}.country IN ('" . implode( "','", array_map( 'esc_sql', (array) $only[ $src ] ) ) . "') )"
			: "{$a}.`$ps` = '" . esc_sql( $src ) . "'";
	}
	return $ok ? "( {$a}.latitude <> '' AND ( " . implode( ' OR ', $ok ) . ' ) )' : '0';
}

/** SQL twin of dirs_pin_shown() for the detail table alias $a: " AND (...)", or '' when no country is strict. */
function dirs_pin_shown_sql( $a = 'd' ) {
	$strict = array_filter( (array) dirs_cfg( 'venue.pin_strict_countries', array() ) );
	if ( ! $strict ) {
		return '';
	}
	$a = preg_replace( '/\W/', '', $a );
	return " AND ( {$a}.country NOT IN ('" . implode( "','", array_map( 'esc_sql', $strict ) ) . "') OR " . dirs_pin_confirmed_sql( $a ) . ' )';
}
/** 0.3.6: GeoDirectory's own REST API (/wp-json/geodir/v2/places) gives no coordinates for a hidden pin either. */
add_filter( 'rest_prepare_' . dirs_cfg( 'site.post_type', 'gd_place' ), function ( $res, $post ) {
	if ( ! $res instanceof WP_REST_Response || ! $post ) {
		return $res;
	}
	global $wpdb;
	$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . dirs_table() . ' WHERE post_id = %d', (int) $post->ID ), ARRAY_A ); // phpcs:ignore
	if ( $row && ! dirs_pin_shown( $row ) ) {
		$d = $res->get_data();
		foreach ( array( 'latitude', 'longitude', 'mapview', 'mapzoom' ) as $k ) {
			unset( $d[ $k ] );
		}
		$res->set_data( $d );
	}
	return $res;
}, 20, 2 );

/** 0.3.6: and none in GeoDirectory's own map markers feed (/wp-json/geodir/v2/markers). */
add_filter( 'geodir_rest_markers_query_where', function ( $where, $request ) {
	if ( (string) ( $request['post_type'] ?? '' ) === (string) dirs_cfg( 'site.post_type', 'gd_place' ) && function_exists( 'dirs_pin_shown_sql' ) ) {
		$where .= dirs_pin_shown_sql( 'pd' );
	}
	return $where;
}, 20, 2 );

/** Label for a stored select value from the GeoDirectory field's own options ("not_required" -> "Not required"). */
function dirs_field_option_label( $field, $value ) {
	static $opts = array();
	if ( '' === (string) $value ) {
		return '';
	}
	if ( ! isset( $opts[ $field ] ) ) {
		global $wpdb;
		$opts[ $field ] = array();
		$ov = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT option_values FROM ' . $wpdb->prefix . "geodir_custom_fields WHERE post_type = 'gd_place' AND htmlvar_name = %s LIMIT 1", $field ) );
		foreach ( preg_split( '/\r?\n/', $ov ) as $line ) { // GeoDirectory stores one "value : Label" per line
			$kv = array_map( 'trim', explode( ' : ', trim( $line ), 2 ) );
			if ( 2 === count( $kv ) ) {
				$opts[ $field ][ $kv[0] ] = $kv[1];
			}
		}
	}
	if ( isset( $opts[ $field ][ $value ] ) ) {
		return (string) $opts[ $field ][ $value ];
	}
	// multiselect fields store "a,b": label each part when every part is a known option
	$parts = array_filter( array_map( 'trim', explode( ',', (string) $value ) ), 'strlen' );
	if ( count( $parts ) > 1 && ! array_diff( $parts, array_keys( $opts[ $field ] ) ) ) {
		return implode( ', ', array_map( function ( $p ) use ( $opts, $field ) { return $opts[ $field ][ $p ]; }, $parts ) );
	}
	return '';
}

/* ---------------- Icons (same outline style as icons.php) ---------------- */
function dirs_tool_icon( $k ) {
	$s = '<svg aria-hidden="true" focusable="false" class="fi" viewBox="0 0 48 48" fill="none" stroke="#3a2a12" stroke-width="2.6" stroke-linejoin="round" stroke-linecap="round">';
	$i = array(
		'heart'   => '<path class="hf" d="M24 41 C12 32 5 25 5 16.5 A9.5 9.5 0 0 1 24 12 A9.5 9.5 0 0 1 43 16.5 C43 25 36 32 24 41Z" fill="#fff"/><path d="M12 15 q2 -3 5 -3" stroke="#ffd0d8" stroke-width="2.4"/>',
		'compare' => '<rect class="cf" x="5" y="9" width="16" height="30" rx="4" fill="#fff"/><rect class="cf" x="27" y="9" width="16" height="30" rx="4" fill="#fff"/><path class="ck" d="M9 24 l4 4 l6 -8" stroke-width="3"/><path d="M31 18 H39 M31 24 H39 M31 30 H36"/>',
		'share'   => '<path d="M14 20 H10 V42 H38 V20 H34" fill="#bfe3f0"/><path d="M24 6 V30 M15 15 L24 6 L33 15" stroke-width="3"/>',
		'flag'    => '<path d="M12 44 V5" stroke-width="3.2"/><path d="M12 7 H38 L32 15 L38 23 H12 Z" fill="#ffb74a"/>',
		'copy'    => '<rect x="15" y="15" width="25" height="27" rx="4" fill="#fff"/><path d="M33 15 V8 A2 2 0 0 0 31 6 H10 A2 2 0 0 0 8 8 V33 A2 2 0 0 0 10 35 H15"/>',
		'mail'    => '<rect x="5" y="11" width="38" height="27" rx="4" fill="#fff4cc"/><path d="M6 13 L24 27 L42 13"/>',
		'chat'    => '<path d="M24 6 A18 18 0 0 0 8.5 33 L6 42 L15.5 39.5 A18 18 0 1 0 24 6Z" fill="#9be08f"/><path d="M17 17 c0 8 6 14 14 14 l2 -4 l-5 -2 l-2 2 c-3 -1 -5 -3 -6 -6 l2 -2 l-2 -5 Z" fill="#fff" stroke-width="2"/>',
	);
	return $s . ( $i[ $k ] ?? '' ) . '</svg>';
}

/* ---------------- Buttons ---------------- */
/** Save + Compare toggles for a card (the card itself is one big link; these sit above it). */
function dirs_card_tools( $id, $name ) {
	$id = (int) $id;
	$n  = esc_attr( html_entity_decode( $name, ENT_QUOTES ) );
	return '<span class="ds-ctools">'
		. '<button type="button" class="ds-tbtn ds-save" data-ds-save="' . $id . '" data-name="' . $n . '" aria-pressed="false">' . dirs_tool_icon( 'heart' ) . '<span class="ds-tl">Save</span><span class="ds-sr"> ' . $n . '</span></button>'
		. '<button type="button" class="ds-tbtn ds-cmp" data-ds-cmp="' . $id . '" data-name="' . $n . '" aria-pressed="false">' . dirs_tool_icon( 'compare' ) . '<span class="ds-tl">Compare</span><span class="ds-sr"> ' . $n . '</span></button>'
		. '</span>';
}
/** Share links that work without JavaScript (WhatsApp, email, copy). On phones dirs.js opens the phone's own share sheet instead. */
function dirs_share_box( $url, $title, $idp ) {
	$t = html_entity_decode( $title, ENT_QUOTES );
	return '<details class="ds-share" data-ds-share data-url="' . esc_attr( $url ) . '" data-title="' . esc_attr( $t ) . '">'
		. '<summary class="ds-tbtn">' . dirs_tool_icon( 'share' ) . '<span class="ds-tl">Share</span></summary>'
		. '<div class="ds-sharepop" id="' . esc_attr( $idp ) . ( '"><p class="ds-sharet">Share this ' . dirs_n( 'one' ) . '</p><ul>' )
		. '<li><a href="' . esc_url( 'https://wa.me/?text=' . rawurlencode( $t . ' ' . $url ) ) . '" rel="noopener nofollow" target="_blank">' . dirs_tool_icon( 'chat' ) . 'WhatsApp<span class="ds-sr"> (opens in a new tab)</span></a></li>'
		. '<li><a href="' . esc_attr( 'mailto:?subject=' . rawurlencode( $t ) . '&body=' . rawurlencode( $t . "\n" . $url ) ) . '">' . dirs_tool_icon( 'mail' ) . 'Email</a></li>'
		. '<li><button type="button" data-ds-copy="' . esc_attr( $url ) . '">' . dirs_tool_icon( 'copy' ) . 'Copy link</button></li>'
		. '</ul><p class="ds-sharemsg" role="status"></p></div></details>';
}
/** Venue page row: Save · Compare · Share · Report a change. */
function dirs_venue_tools( $r ) {
	$id   = (int) $r['post_id'];
	$name = html_entity_decode( $r['title'] ?? $r['post_title'] ?? '', ENT_QUOTES );
	$n    = esc_attr( $name );
	return '<div class="ds-vtools">'
		. '<button type="button" class="ds-tbtn ds-save" data-ds-save="' . $id . '" data-name="' . $n . '" aria-pressed="false">' . dirs_tool_icon( 'heart' ) . '<span class="ds-tl">Save</span></button>'
		. '<button type="button" class="ds-tbtn ds-cmp" data-ds-cmp="' . $id . '" data-name="' . $n . '" aria-pressed="false">' . dirs_tool_icon( 'compare' ) . '<span class="ds-tl">Compare</span></button>'
		. ( function_exists( 'dirs_played_button' ) ? dirs_played_button( $r ) : '' )
		. dirs_share_box( get_permalink( $id ), $name, 'ds-sharepop-' . $id )
		. '<a class="ds-tbtn ds-rep" href="' . esc_url( dirs_report_url( $id ) ) . '">' . dirs_tool_icon( 'flag' ) . '<span class="ds-tl">Report a change</span></a>'
		. '</div>';
}

/* ---------------- Pages: /saved/ and /compare/ ---------------- */
function dirs_is_tool_page() {
	return is_page( array( 'saved', 'compare' ) );
}
add_action( 'init', function () {
	register_block_type( 'dirs/saved', array( 'render_callback' => 'dirs_render_saved', 'supports' => array( 'html' => false ) ) );
	register_block_type( 'dirs/compare', array( 'render_callback' => 'dirs_render_compare', 'supports' => array( 'html' => false ) ) );
} );
add_filter( 'wp_robots', function ( $r ) {
	if ( dirs_is_tool_page() && ! ( is_page( 'compare' ) && ! dirs_compare_ids() && empty( $_GET ) ) ) { // phpcs:ignore -- 0.3.42 bare /compare/ indexable
		$r['noindex'] = true;
		$r['follow']  = true;
	}
	return $r;
} );
add_filter( 'body_class', function ( $cl ) {
	if ( dirs_is_tool_page() ) {
		$cl[] = 'ds-tool-body';
	}
	return $cl;
} );

function dirs_render_saved() {
	$h  = ( '<p class="ds-lead">' . dirs_n( 'Many' ) . ' you save with the heart button. They are kept only in this browser on this device: no account, nothing sent to us.</p>' );
	$h .= ( '<div class="ds-saved" data-ds-saved><p class="ds-savedmsg" role="status">Loading your saved ' . dirs_n( 'many' ) . '…</p><ul class="ds-savedl"></ul></div>' );
	$h .= ( '<noscript><p class="ds-note-box">Saved ' . dirs_n( 'many' ) . ' need JavaScript, because the list is kept in your browser.</p></noscript>' );
	$h .= '<p class="ds-aalt"><a href="' . esc_url( dirs_places_url() ) . ( '">Find ' . dirs_n( 'many' ) . '</a></p>' );
	return dirs_tool_shell( ( 'My saved ' . dirs_n( 'many' ) ), $h, 'heart', 'is-saved' );
}
function dirs_tool_shell( $title, $inner, $icon, $cls ) {
	return '<div class="ds ds-tool ' . esc_attr( $cls ) . '"><div class="ds-wrap"><div class="ds-ttl"><span class="ds-ttl-ic" aria-hidden="true">' . dirs_tool_icon( $icon ) . '</span><h1>' . esc_html( $title ) . '</h1></div>' . $inner . '</div></div>';
}

/** 0.3.42: example comparisons on the empty /compare/ page (well-known checked courses, plain links). */
function dirs_compare_examples() {
	$o = '';
	foreach ( (array) dirs_cfg( 'compare_examples', array() ) as $lab => $ids ) {
		$ok = array_filter( array_map( 'intval', (array) $ids ), function ( $i ) { return 'publish' === get_post_status( $i ); } );
		if ( count( $ok ) >= 2 ) {
			$o .= '<li><a href="' . esc_url( add_query_arg( 'v', implode( ',', $ok ), home_url( '/compare/' ) ) ) . '">' . esc_html( $lab ) . '</a></li>';
		}
	}
	$o .= function_exists( 'dirs_trip_url' ) ? '<li><a href="' . esc_url( dirs_trip_url() ) . '">Plan a golf trip, then compare its courses</a></li>' : '';
	return '<h2>Try a comparison</h2><ul class="ds-cmp-ex">' . $o . '</ul>';
}
/** 0.3.42: the bare /compare/ page is an indexable landing page; a filled comparison (?v=) stays noindex. */
/** 0.4.12: a filled compare title always names every course, never mid-name. Shorten by dropping "Golf Club"/"Golf Course" when needed; never cut. */
function dirs_compare_title( $ids ) {
	$sfx   = ' | ' . get_bloginfo( 'name' );
	$names = array_map( function ( $i ) { return html_entity_decode( get_the_title( $i ), ENT_QUOTES ); }, $ids );
	$fmt   = function ( $ns ) {
		$ns = array_values( $ns );
		if ( count( $ns ) <= 1 ) {
			return $ns ? $ns[0] : '';
		}
		return implode( ', ', array_slice( $ns, 0, -1 ) ) . ' and ' . $ns[ count( $ns ) - 1 ];
	};
	$t = 'Compare: ' . $fmt( $names ) . $sfx;
	$max = (int) dirs_cfg( 'seo.title_max', 59 );
	if ( mb_strlen( $t ) <= $max ) {
		return $t;
	}
	$short = array_map( function ( $n ) { return trim( preg_replace( '/\s+Golf (?:Club|Course)$/i', '', $n ) ); }, $names );
	return 'Compare: ' . $fmt( $short ) . $sfx; // may be over the usual cap; never truncated mid-name
}
add_filter( 'pre_get_document_title', function ( $t ) {
	if ( is_page( 'compare' ) ) {
		$ids = dirs_compare_ids();
		if ( $ids ) {
			$GLOBALS['dirs_title_nocut'] = true; // 0.4.12: dirs_seo_title_cap must not cut this mid-name
			return dirs_compare_title( $ids );
		}
		return 'Compare golf courses side by side: fees and visitor info | ' . get_bloginfo( 'name' );
	}
	return $t;
}, 2100 );
add_action( 'wp_head', function () {
	if ( ! is_page( 'compare' ) ) {
		return;
	}
	$ids = dirs_compare_ids();
	if ( ! $ids ) {
		printf( '<meta name="description" content="%s">' . "\n", esc_attr( 'Compare up to three UK golf courses side by side, including green fees, visitor times and facilities, each taken from the club’s own website.' ) );
	}
	$g = array( array( '@type' => 'WebPage', 'name' => 'Compare golf courses', 'url' => home_url( '/compare/' ) ), array( '@type' => 'BreadcrumbList', 'itemListElement' => array( array( '@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => home_url( '/' ) ), array( '@type' => 'ListItem', 'position' => 2, 'name' => 'Compare golf courses' ) ) ) );
	if ( $ids ) {
		$it = array();
		foreach ( $ids as $n => $i ) {
			$it[] = array( '@type' => 'ListItem', 'position' => $n + 1, 'name' => html_entity_decode( get_the_title( $i ), ENT_QUOTES ), 'url' => get_permalink( $i ) );
		}
		$g[] = array( '@type' => 'ItemList', 'name' => 'Compared courses', 'itemListElement' => $it );
	}
	echo '<script type="application/ld+json">' . wp_json_encode( array( '@context' => 'https://schema.org', '@graph' => $g ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "</script>\n"; // phpcs:ignore
}, 4 );

/** Ids from ?v=1,2,3 (published venues only, max 3, order kept). */
function dirs_compare_ids() {
	$raw = isset( $_GET['v'] ) ? (string) wp_unslash( $_GET['v'] ) : '';
	$ids = array();
	foreach ( preg_split( '/[^0-9]+/', $raw ) as $x ) {
		$x = (int) $x;
		if ( $x && ! in_array( $x, $ids, true ) && 'gd_place' === get_post_type( $x ) && 'publish' === get_post_status( $x ) ) {
			$ids[] = $x;
		}
		if ( count( $ids ) >= 3 ) {
			break;
		}
	}
	return $ids;
}
/** Short, consistent venue label for the phone compare view: "Sankey Brook (Newton-le-Willows AA)" -> "Sankey Brook". */
function dirs_short_venue( $name ) {
	$s = trim( preg_replace( '/\s*\([^)]*\)\s*$/u', '', (string) $name ) );
	$s = '' !== $s ? $s : (string) $name;
	if ( mb_strlen( $s ) > 22 ) {
		$cut = mb_substr( $s, 0, 21 );
		$sp  = mb_strrpos( $cut, ' ' );
		$s   = rtrim( ( $sp > 8 ? mb_substr( $cut, 0, $sp ) : $cut ), ' ,:;&–-' ) . '…';
	}
	return $s;
}
function dirs_yn_cell( $v ) {
	$v = strtolower( trim( (string) $v ) );
	return 'yes' === $v ? 'Yes' : ( 'no' === $v ? 'No' : '' );
}
function dirs_render_compare() {
	$ids = dirs_compare_ids();
	$nl  = '<span class="ds-nl">Not stated</span>'; // 0.4.5: "Not stated" (the club's own site doesn't say, or we haven't found it)
	if ( ! $ids ) {
		$h = ( '<p class="ds-lead">Tick <b>Compare</b> on up to 3 ' . dirs_n( 'many' ) . ', then come back here to see them side by side.</p>' )
			. '<p>Compare green fees (weekday, weekend and twilight), visitor times, handicap rules, holes, facilities and places to stay, all taken from each club’s own website. Your list stays in this browser only.</p>'
			. dirs_compare_examples()
			. ( '<div data-ds-compare-empty><p class="ds-note-box" role="status">No ' . dirs_n( 'many' ) . ' to compare yet.</p></div>' )
			. '<p class="ds-aalt"><a class="ds-btn green" href="' . esc_url( dirs_places_url() ) . ( '">Find ' . dirs_n( 'many' ) . '</a></p>' );
		return dirs_tool_shell( ( 'Compare ' . dirs_n( 'many' ) ), $h, 'compare', 'is-compare' );
	}
	$from = null;
	if ( isset( $_GET['from'] ) && preg_match( '/^(-?\d{1,2}\.\d{1,4}),(-?\d{1,3}\.\d{1,4})$/', (string) wp_unslash( $_GET['from'] ), $m ) ) {
		$from = array( (float) $m[1], (float) $m[2] );
	}
	// Rows from directory-config.php 'compare': label => field, or @price / @status / @book / @onsite.
	$rows = array();
	foreach ( (array) dirs_cfg( 'compare', array() ) as $lab => $src ) {
		$rows[ 'c' . md5( $lab ) ] = array( $lab, $src );
	}
	if ( $from ) {
		$rows = array( 'dist' => array( 'Distance', '@dist' ) ) + $rows;
	}
	$rows['chk'] = array( 'Info last checked', '@checked' );
	$cols = array();
	foreach ( $ids as $id ) {
		$r = dirs_venue_row( $id );
		if ( ! $r ) {
			continue;
		}
		$ci    = dirs_closure_info( $r );
		$cfull = $ci && 'full' === $ci['scope'];
		$c     = array();
		foreach ( $rows as $k => $x ) {
			$src = $x[1];
			if ( 0 === strpos( $src, '@fee:' ) ) { // 0.3.42: one official green fee column, as money
				$fk  = substr( $src, 5 );
				$val = ( dirs_is_golf( $r ) && isset( $r[ $fk ] ) && null !== $r[ $fk ] && (float) $r[ $fk ] > 0 ) ? esc_html( dirs_gbp( $r[ $fk ] ) ) : '';
				$c[ $k ] = $val;
				continue;
			}
			switch ( $src ) {
				case '@stays':
					$lab = array( 'hotel' => 'Hotel', 'lodges' => 'Lodges', 'stayplay' => 'Stay and play', 'spa' => 'Spa' );
					$val = esc_html( implode( ', ', array_filter( array_map( function ( $x ) use ( $lab ) { return $lab[ trim( $x ) ] ?? ''; }, explode( ',', (string) ( $r['stays'] ?? '' ) ) ) ) ) );
					break;
				case '@price':
					$mp  = dirs_from_price( $r, array() ); // 0.3.0: green fee, else the activity's "from" price
					$val = $mp ? esc_html( dirs_money( $mp[0] ) ) . ( '' !== $mp[2] ? ' <small>(' . esc_html( $mp[2] ) . ')</small>' : '' ) : '';
					break;
				case '@status':
					$val = $cfull ? 'Closed at present' : esc_html( dirs_book( $r ) );
					break;
				case '@book':
					$val = dirs_booking_url( $r ) ? 'Yes' : '';
					break;
				case '@onsite':
					$val = esc_html( implode( ', ', dirs_onsite_yes( $r ) ) ); // 0.2.0: includes the merged hire / practice fields
					break;
				case '@dist':
					$val = is_numeric( $r['latitude'] ) ? esc_html( dirs_miles_away( dirs_haversine( $from[0], $from[1], (float) $r['latitude'], (float) $r['longitude'] ) ) ) : '';
					break;
				case '@checked':
					$val = esc_html( dirs_day_label( dirs_checked_date( $id ) ) );
					break;
				default:
					// 0.3.0: golf-only facts (par, dress code...) stay blank for a driving range or crazy golf course
					$raw = ( ! dirs_is_golf( $r ) && in_array( $src, (array) dirs_cfg( 'venue.golf_only', array() ), true ) ) ? '' : trim( (string) ( $r[ $src ] ?? '' ) );
					$yn  = dirs_yn_cell( $raw );
					$opt = dirs_field_option_label( $src, $raw );
					$val = esc_html( '' !== $yn ? $yn : ( '' !== $opt ? $opt : dirs_note_text( $raw ) ) );
			}
			$c[ $k ] = $val;
		}
		$cols[] = array( 'r' => $r, 'c' => $c, 'id' => $id );
	}
	foreach ( $rows as $k => $x ) {
		$rows[ $k ] = $x[0];
	}
	$n    = count( $cols );
	$head = '<tr><th scope="col" class="ds-ctl"><span class="ds-sr">Detail</span></th>';
	foreach ( $cols as $x ) {
		$r     = $x['r'];
		$name  = html_entity_decode( $r['title'], ENT_QUOTES );
		$place = implode( ', ', array_filter( array( $r['city'] ?? '', $r['county'] ?? ( $r['region'] ?? '' ) ) ) );
		$head .= '<th scope="col"><a class="ds-cvn" href="' . esc_url( get_permalink( $x['id'] ) ) . '">' . esc_html( $name ) . '</a>' . ( $place ? '<span class="ds-cvl">' . esc_html( $place ) . '</span>' : '' )
			. ( dirs_checked_date( $x['id'] ) ? '<span class="ds-cmck">Checked ' . esc_html( dirs_day_label( dirs_checked_date( $x['id'] ) ) ) . '</span>' : '' )
			. '<button type="button" class="ds-cvx" data-ds-cmp-rm="' . (int) $x['id'] . '">Remove<span class="ds-sr"> ' . esc_html( $name ) . ' from the comparison</span></button></th>';
	}
	$head .= '</tr>';
	$body = '';
	foreach ( $rows as $k => $lab ) {
		$body .= '<tr><th scope="row">' . esc_html( $lab ) . '</th>';
		foreach ( $cols as $x ) {
			$v     = (string) ( $x['c'][ $k ] ?? '' );
			$body .= '<td>' . ( '' !== trim( wp_strip_all_tags( $v ) ) ? $v : $nl ) . '</td>';
		}
		$body .= '</tr>';
	}
	// 0.4.5: phones (under 600px): one card per course, stacked; inside it every fact is a row (label, value), the same
	// order as the table, "Not stated" for a gap, and the date we checked the club's own site under the name.
	// Replaces the 1.5.52 stacked-by-fact view (three short lines per fact were hard to read course by course).
	$cards = '';
	foreach ( $cols as $i => $x ) {
		$r     = $x['r'];
		$num   = $i + 1;
		$name  = html_entity_decode( $r['title'], ENT_QUOTES );
		$place = implode( ', ', array_filter( array( $r['city'] ?? '', $r['county'] ?? ( $r['region'] ?? '' ) ) ) );
		$chk   = dirs_day_label( dirs_checked_date( $x['id'] ) );
		$hid   = 'ds-cmc-' . (int) $x['id'];
		$dl    = '';
		foreach ( $rows as $k => $lab ) {
			if ( 'chk' === $k ) {
				continue; // shown under the name
			}
			$v   = (string) ( $x['c'][ $k ] ?? '' );
			$dl .= '<div class="ds-cmr"><dt>' . esc_html( $lab ) . '</dt><dd>' . ( '' !== trim( wp_strip_all_tags( $v ) ) ? $v : $nl ) . '</dd></div>';
		}
		$cards .= '<li class="ds-cmcard"><section aria-labelledby="' . $hid . '"><header class="ds-cmch"><span class="ds-cmb b' . $num . '" aria-hidden="true">' . $num . '</span><div class="ds-cmvt">'
			. '<h2 id="' . $hid . '" class="ds-cmh"><a class="ds-cvn" href="' . esc_url( get_permalink( $x['id'] ) ) . '">' . esc_html( $name ) . '</a></h2>'
			. ( $place ? '<span class="ds-cvl">' . esc_html( $place ) . '</span>' : '' )
			. '<span class="ds-cmck">' . ( '' !== $chk ? 'Checked on the club’s website ' . esc_html( $chk ) : 'Check date not recorded' ) . '</span></div>'
			. '<button type="button" class="ds-cvx" data-ds-cmp-rm="' . (int) $x['id'] . '">Remove<span class="ds-sr"> ' . esc_html( $name ) . '</span></button></header>'
			. '<dl class="ds-cmdl">' . $dl . '</dl></section></li>';
	}
	$h  = ( '<p class="ds-lead">From each ' . dirs_n( 'one' ) . '\'s own website, as listed on our ' . dirs_n( 'one' ) . ' pages. “Not stated” means we haven\'t found it on the club\'s own website, so check with the club.</p>' );
	$h .= $n > 1 ? '' : ( '<p class="ds-note-box">Add one or two more ' . dirs_n( 'many' ) . ' to compare them side by side.</p>' );
	$h .= ( '<div class="ds-cmstack"><ol class="ds-cmcards" aria-label="' . dirs_n( 'Many' ) . ' being compared">' ) . $cards . '</ol></div>';
	$h .= ( '<div class="ds-ctwrap" role="region" aria-label="' . dirs_n( 'One' ) . ' comparison table" tabindex="0"><table class="ds-ctbl n' ) . $n . '"><caption class="ds-sr">Comparing ' . $n . ( ' ' . dirs_n( 'one' ) ) . ( 1 === $n ? '' : 's' ) . '</caption><thead>' . $head . '</thead><tbody>' . $body . '</tbody></table></div>';
	$h .= '<p class="ds-abtns"><a class="ds-btn" href="' . esc_url( dirs_places_url() ) . ( '">Add another ' . dirs_n( 'one' ) . '</a><button type="button" class="ds-btn" data-ds-cmp-clear>Clear comparison</button></p>' );
	return dirs_tool_shell( ( 'Compare ' . dirs_n( 'many' ) ), $h, 'compare', 'is-compare' );
}
