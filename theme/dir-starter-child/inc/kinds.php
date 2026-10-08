<?php
/**
 * 0.3.0: venue kinds (config 'kinds'): golf courses, driving ranges, par 3 / pitch and putt, footgolf / adventure golf,
 * crazy / mini golf. Each kind is a top-level GeoDirectory category, so it has its own archive page and per-place pages
 * (/places/category/driving-ranges/england/west-yorkshire/leeds/). A multi-activity venue is one listing in every kind it
 * offers (decision 8 Oct 2026). Course types (config 'types': parkland, links...) are separate categories, golf only.
 *
 *   dirs_row_kinds( $row )     kind keys of a listing row (config order); a listing in no kind is a golf course
 *   dirs_primary_kind( $row )  its main activity (the default category when that is a kind, else 'golf', else lowest rank)
 *   dirs_ctx_kinds()           kinds this listing page is about: a kind category page and/or ?kind=
 *   dirs_kind_prices( $row )   "from" prices per kind with what they buy ("£6", "50 balls")
 *   dirs_kinds_sync( $id )     on save: practice / yes fields add their kind; a listing with no kind becomes a golf course
 */
defined( 'ABSPATH' ) || exit;

function dirs_kinds() {
	return (array) dirs_cfg( 'kinds', array() );
}
function dirs_kind( $k ) {
	return dirs_kinds()[ (string) $k ] ?? null;
}
/** Kinds in the same tuple shape as dirs_types(): key => array( label, category slug, plural phrase, icon ). */
function dirs_kind_tuples() {
	static $t = null;
	if ( null === $t ) {
		$t = array();
		foreach ( dirs_kinds() as $k => $x ) {
			$t[ $k ] = array( (string) $x['label'], (string) $x['slug'], (string) $x['plural'], (string) ( $x['icon'] ?? 'pin' ) );
		}
	}
	return $t;
}
/** The option set of a 'category' filter: config 'set' => 'kinds', else the course types. */
function dirs_cat_set( $fk ) {
	$d = dirs_filter_defs()[ $fk ] ?? array();
	return 'kinds' === ( $d['set'] ?? '' ) ? dirs_kind_tuples() : dirs_types();
}
/** Kind key => term ID (one query per request; kinds whose category does not exist yet are left out). */
function dirs_kind_term_ids() {
	static $m = null;
	if ( null !== $m ) {
		return $m;
	}
	$m     = array();
	$slugs = array();
	foreach ( dirs_kinds() as $k => $x ) {
		$slugs[ (string) $x['slug'] ] = $k;
	}
	if ( ! $slugs || ! taxonomy_exists( 'gd_placecategory' ) ) {
		return $m;
	}
	$terms = get_terms( array( 'taxonomy' => 'gd_placecategory', 'slug' => array_keys( $slugs ), 'hide_empty' => false ) );
	foreach ( is_wp_error( $terms ) ? array() : $terms as $t ) {
		$m[ $slugs[ $t->slug ] ] = (int) $t->term_id;
	}
	$m = array_merge( array_intersect_key( array_fill_keys( array_values( $slugs ), 0 ), $m ), $m ); // config order
	return $m;
}
function dirs_kind_by_slug( $slug ) {
	foreach ( dirs_kinds() as $k => $x ) {
		if ( $x['slug'] === $slug ) {
			return $k;
		}
	}
	return '';
}
/** Kind keys of a listing row (from post_category), in config order. No kind = a golf course (data before 0.3.0). */
function dirs_row_kinds( $r ) {
	$ids = array_flip( array_filter( array_map( 'intval', explode( ',', (string) ( $r['post_category'] ?? '' ) ) ) ) );
	$out = array();
	foreach ( dirs_kind_term_ids() as $k => $tid ) {
		if ( isset( $ids[ $tid ] ) ) {
			$out[] = $k;
		}
	}
	return $out ? $out : ( isset( dirs_kinds()['golf'] ) ? array( 'golf' ) : array() );
}
function dirs_row_has_kind( $r, $k ) {
	return in_array( $k, dirs_row_kinds( $r ), true );
}
/** Main activity: the default category when it is a kind, else golf, else the lowest config rank. */
function dirs_primary_kind( $r ) {
	$ks = dirs_row_kinds( $r );
	if ( ! $ks ) {
		return '';
	}
	$def = (int) ( $r['default_category'] ?? 0 );
	foreach ( dirs_kind_term_ids() as $k => $tid ) {
		if ( $def && $tid === $def && in_array( $k, $ks, true ) ) {
			return $k;
		}
	}
	if ( in_array( 'golf', $ks, true ) ) {
		return 'golf';
	}
	usort( $ks, function ( $a, $b ) {
		return (int) ( dirs_kind( $a )['rank'] ?? 99 ) <=> (int) ( dirs_kind( $b )['rank'] ?? 99 );
	} );
	return $ks[0];
}
/**
 * Is this listing a golf course (kind 'golf', or a kind marked golf_fallback: par 3 / pitch and putt courses have a par,
 * green fees and sometimes a dress code)? Golf-only facts (config venue.golf_only) show only then.
 */
function dirs_is_golf( $r ) {
	foreach ( dirs_row_kinds( $r ) as $k ) {
		if ( 'golf' === $k || ! empty( dirs_kind( $k )['golf_fallback'] ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Kinds this listing page is about: the kind category being browsed (/places/category/driving-ranges/...) plus ?kind=.
 * Empty on every other page (home, location hubs, venues, all-venue results).
 */
function dirs_ctx_kinds() {
	static $c = null;
	if ( null !== $c ) {
		return $c;
	}
	$k = array_values( (array) ( dirs_active_filters()['kind'] ?? array() ) );
	$t = function_exists( 'get_queried_object' ) ? get_queried_object() : null;
	if ( $t instanceof WP_Term && 'gd_placecategory' === $t->taxonomy ) {
		$tk = dirs_kind_by_slug( $t->slug );
		if ( '' !== $tk && ! in_array( $tk, $k, true ) ) {
			array_unshift( $k, $tk );
		}
	}
	if ( did_action( 'wp' ) || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
		$c = $k; // before the main query is set up the term is not known yet: do not cache
	}
	return $k;
}
/** The one kind of this page ('' when none or several). */
function dirs_ctx_kind_one() {
	$k = dirs_ctx_kinds();
	return 1 === count( $k ) ? (string) $k[0] : '';
}
/** Kind key of a kind category term ('' for course types and tags). */
function dirs_term_kind( $term ) {
	return ( $term instanceof WP_Term && 'gd_placecategory' === $term->taxonomy ) ? dirs_kind_by_slug( $term->slug ) : '';
}
/** Heading phrase for one or more kinds: "driving ranges", "adventure golf, crazy golf and footgolf" (config kind_combos). */
function dirs_kinds_phrase( $keys ) {
	$keys = array_values( array_unique( array_filter( (array) $keys, function ( $k ) { return null !== dirs_kind( $k ); } ) ) );
	if ( ! $keys ) {
		return '';
	}
	$s = $keys;
	sort( $s );
	$combo = (string) ( dirs_cfg( 'kind_combos', array() )[ implode( ',', $s ) ] ?? '' );
	if ( '' !== $combo ) {
		return $combo;
	}
	$p = array_map( function ( $k ) { return (string) dirs_kind( $k )['plural']; }, $keys );
	return count( $p ) > 1 ? implode( ', ', array_slice( $p, 0, -1 ) ) . ' and ' . end( $p ) : $p[0];
}
/** Kind category page URL, optionally for a place (country / region / city slugs, as Location Manager builds them). */
function dirs_kind_url( $k, $place = array() ) {
	$x = dirs_kind( $k );
	if ( ! $x ) {
		return dirs_places_url();
	}
	$path = trim( (string) dirs_cfg( 'places.places_path', 'places' ), '/' ) . '/category/' . $x['slug'] . '/';
	foreach ( array( 'country_slug', 'region_slug', 'city_slug' ) as $p ) {
		if ( empty( $place[ $p ] ) ) {
			break;
		}
		$path .= $place[ $p ] . '/';
	}
	return home_url( user_trailingslashit( untrailingslashit( $path ) ) );
}

/* ---------- prices (0.3.0: "from £X" + what it buys, per kind) ---------- */
/** array( value, "£6", unit ) for a kind's from-price on this row, or null. Golf uses the green fee fields ('prices'). */
function dirs_kind_price( $r, $k ) {
	$x = dirs_kind( $k );
	if ( ! $x || empty( $x['price'] ) ) {
		return null;
	}
	$raw = str_replace( array( ',', dirs_cfg( 'site.currency', '£' ) ), '', (string) ( $r[ $x['price'] ] ?? '' ) );
	$m   = dirs_money( $raw );
	if ( ! $m ) {
		return null;
	}
	$unit = trim( wp_strip_all_tags( (string) ( $r[ (string) ( $x['unit'] ?? '' ) ] ?? '' ) ) );
	return array( (float) $raw, $m, $unit );
}
/** Every kind price of a row: list of array( kind, chip label, "£6", unit, value ), in config order. */
function dirs_kind_prices( $r ) {
	$out = array();
	foreach ( dirs_row_kinds( $r ) as $k ) {
		$p = dirs_kind_price( $r, $k );
		if ( $p ) {
			$out[] = array( $k, (string) dirs_kind( $k )['chip'], $p[1], $p[2], $p[0] );
		}
	}
	return $out;
}
/** "£6 (50 balls)" as HTML (unit in <small>). */
function dirs_kind_price_html( $p ) {
	return esc_html( $p[1] ) . ( '' !== $p[2] ? ' <small>(' . esc_html( $p[2] ) . ')</small>' : '' );
}
/** Price columns used for "from" stats and the cheapest-first sort on a page of these kinds ('' = golf headline). */
function dirs_kind_price_cols( $kinds ) {
	$cols = array();
	$golf = false;
	foreach ( (array) $kinds as $k ) {
		$x = dirs_kind( $k );
		if ( ! $x ) {
			continue;
		}
		if ( 'golf' === $k || ! empty( $x['golf_fallback'] ) ) {
			$golf = true;
		}
		if ( ! empty( $x['price'] ) && dirs_col( $x['price'] ) ) {
			$cols[] = (string) $x['price'];
		}
	}
	return array( $cols, $golf );
}

/* ---------- nouns on kind pages and non-golf venue pages ---------- */
/** Use a kind's nouns ("12 driving ranges", "View driving range") for the rest of this request; null resets. */
function dirs_noun_override( $one = null, $many = null ) {
	$GLOBALS['dirs_noun_over'] = null === $one ? null : array( 'one' => (string) $one, 'many' => (string) $many );
}

/* ---------- save: kinds from the facility fields ---------- */
/**
 * Add the kinds a listing's own facts imply (config kind_sync: range bays -> driving range, par 3 course -> par 3,
 * footgolf / adventure golf -> footgolf); a listing with no kind at all becomes a golf course (as it was before 0.3.0).
 * Only ever adds (never removes a category someone set). Updates the term relationships and GeoDirectory's
 * post_category column together. Returns the kind keys added.
 */
function dirs_kinds_sync( $post_id ) {
	global $wpdb;
	$post_id = (int) $post_id;
	$tids    = dirs_kind_term_ids();
	if ( ! $post_id || ! $tids || 'gd_place' !== get_post_type( $post_id ) ) {
		return array();
	}
	$cols = array( 'post_category', 'default_category' );
	foreach ( (array) dirs_cfg( 'kind_sync', array() ) as $map ) {
		foreach ( array_keys( (array) $map ) as $f ) {
			if ( dirs_col( $f ) ) {
				$cols[] = $f;
			}
		}
	}
	$row = $wpdb->get_row( $wpdb->prepare( 'SELECT `' . implode( '`, `', array_unique( $cols ) ) . '` FROM ' . dirs_table() . ' WHERE post_id = %d', $post_id ), ARRAY_A ); // phpcs:ignore
	if ( ! $row ) {
		return array();
	}
	$terms = wp_get_object_terms( $post_id, 'gd_placecategory', array( 'fields' => 'ids' ) );
	$terms = is_wp_error( $terms ) ? array() : array_map( 'intval', $terms );
	$pcids = array_values( array_filter( array_map( 'intval', explode( ',', (string) $row['post_category'] ) ) ) );
	$ids   = array_values( array_unique( array_filter( array_merge( $terms, $pcids ) ) ) );
	$have  = array_keys( array_intersect( $tids, $ids ) );
	$add   = array();
	foreach ( (array) dirs_cfg( 'kind_sync', array() ) as $k => $map ) {
		if ( in_array( $k, $have, true ) || empty( $tids[ $k ] ) ) {
			continue;
		}
		foreach ( (array) $map as $f => $vals ) {
			$v = array_filter( array_map( 'trim', explode( ',', strtolower( str_replace( ' ', '', (string) ( $row[ $f ] ?? '' ) ) ) ) ) );
			if ( array_intersect( array_map( 'strtolower', (array) $vals ), $v ) ) {
				$add[] = $k;
				break;
			}
		}
	}
	if ( ! $have && ! empty( $tids['golf'] ) ) {
		array_unshift( $add, 'golf' ); // no kind before: it is a golf course (and keeps being one when a range is added)
	}
	if ( ! $add && ! array_diff( $ids, $terms ) && ! array_diff( $ids, $pcids ) ) {
		return array(); // nothing to add, terms and post_category agree
	}
	foreach ( $add as $k ) {
		$ids[] = $tids[ $k ];
	}
	$ids = array_values( array_unique( $ids ) );
	wp_set_object_terms( $post_id, $ids, 'gd_placecategory', false );
	$set = array( 'post_category' => ',' . implode( ',', $ids ) . ',' );
	if ( empty( $row['default_category'] ) ) {
		$set['default_category'] = $ids[0];
	}
	$wpdb->update( dirs_table(), $set, array( 'post_id' => $post_id ) );
	clean_object_term_cache( $post_id, 'gd_place' );
	return $add ? $add : array( '' ); // non-empty: something was written
}
add_action( 'geodir_post_saved', function ( $postarr, $gd_post = array() ) {
	$id = is_array( $gd_post ) ? (int) ( $gd_post['ID'] ?? 0 ) : 0;
	if ( ! $id && is_array( $postarr ) ) {
		$id = (int) ( $postarr['post_id'] ?? 0 );
	}
	if ( $id && dirs_kinds_sync( $id ) ) {
		dirs_flush_cache();
	}
}, 30, 2 );

/** Map key lines for the kind colours of the dots (only kinds that have a category). */
function dirs_kind_key_html() {
	$h = '';
	foreach ( array_keys( dirs_kind_term_ids() ) as $k ) {
		$x  = dirs_kind( $k );
		$h .= '<span><i class="k2 m-' . esc_attr( (string) $x['marker'] ) . '"></i>' . esc_html( (string) $x['label'] ) . '</span>';
	}
	return $h;
}

/**
 * /places/?kind=range (one kind, nothing else) is the same list as the kind's own category page: send it there (301), so
 * each kind has one URL. ?type=pitch (a type that became a kind) goes the same way.
 */
add_action( 'template_redirect', function () {
	if ( is_admin() || ! is_post_type_archive( 'gd_place' ) || is_tax() || is_paged() ) {
		return;
	}
	$g = array_diff_key( $_GET, array( 'kind' => 1, 'type' => 1 ) ); // phpcs:ignore
	if ( $g ) {
		return;
	}
	$f = dirs_active_filters();
	if ( 1 === count( $f ) && 1 === count( (array) ( $f['kind'] ?? array() ) ) ) {
		$k = (string) $f['kind'][0];
		if ( ! empty( dirs_kind_term_ids()[ $k ] ) ) {
			wp_safe_redirect( dirs_kind_url( $k ), 301 );
			exit;
		}
	}
}, 2 );

/** URL for filter args: one kind alone is the kind's own page, anything else the filtered list. */
function dirs_args_url( $args ) {
	$args = (array) $args;
	$kl   = isset( $args['kind'] ) ? ( is_array( $args['kind'] ) ? $args['kind'] : explode( ',', (string) $args['kind'] ) ) : array();
	if ( 1 === count( $args ) && 1 === count( $kl ) && ! empty( dirs_kind_term_ids()[ (string) $kl[0] ] ) ) {
		return dirs_kind_url( (string) $kl[0] );
	}
	return dirs_places_url( $args );
}

/* ---------------------------------------------------------------- 0.3.1 */

/** 0.3.1: old kind slugs (config 'old_slugs') 301 to the current one: /places/category/crazy-mini-golf/… -> …/crazy-mini-adventure-golf/… */
add_action( 'template_redirect', function () {
	if ( is_admin() || ! is_404() ) {
		return;
	}
	$uri = (string) wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ); // phpcs:ignore
	foreach ( dirs_kinds() as $x ) {
		foreach ( (array) ( $x['old_slugs'] ?? array() ) as $old ) {
			$new = preg_replace( '#/category/' . preg_quote( (string) $old, '#' ) . '(/|\?|$)#', '/category/' . $x['slug'] . '$1', $uri, 1, $hit );
			if ( $hit ) {
				wp_safe_redirect( home_url( $new ), 301 );
				exit;
			}
		}
	}
}, 1 );

/** 0.3.1: golf courses and par 3 / pitch and putt are "courses"; ranges, footgolf and crazy golf never are. */
function dirs_kind_is_course( $k ) {
	return 'golf' === $k || ! empty( dirs_kind( $k )['golf_fallback'] );
}
/** SQL condition on a post_category column: the listing is NOT a course (only range / footgolf / crazy golf kinds). '0' when none can be. */
function dirs_noncourse_sql( $col ) {
	$c = array();
	$n = array();
	foreach ( dirs_kind_term_ids() as $k => $id ) {
		if ( dirs_kind_is_course( $k ) ) {
			$c[] = (int) $id;
		} else {
			$n[] = (int) $id;
		}
	}
	if ( ! $n ) {
		return '0';
	}
	$like = function ( $id ) use ( $col ) {
		return "CONCAT(',', $col, ',') LIKE '%,$id,%'";
	};
	return '(' . implode( ' OR ', array_map( $like, $n ) ) . ')' . ( $c ? ' AND NOT (' . implode( ' OR ', array_map( $like, $c ) ) . ')' : '' );
}
/** True when the site lists anything that is not a golf course (home / location page counts say "places to play"). */
function dirs_site_mixed() {
	$d = dirs_home_data();
	return ! empty( $d['noncourse'] );
}
/** "place to play" / "places to play" for counts that mix courses with ranges / footgolf / crazy golf. */
function dirs_mixed_nouns() {
	$m = (array) dirs_cfg( 'nouns.mixed', array( 'place to play', 'places to play' ) );
	return array( (string) ( $m[0] ?? 'place to play' ), (string) ( $m[1] ?? 'places to play' ) );
}
/**
 * Does the full result set of a listing query (all pages) include a listing that is not a course? Runs the main query
 * again without LIMIT, selecting only the ID and categories (computed columns stay for HAVING / ORDER BY).
 * Returns null when the SQL has an unexpected shape (callers then look at the current page only).
 */
function dirs_query_has_noncourse( $q ) {
	global $wpdb;
	if ( ! $q instanceof WP_Query || ! $q->found_posts ) {
		return false;
	}
	$cond = dirs_noncourse_sql( 'q.dirs_pc' );
	if ( '0' === $cond ) {
		return false;
	}
	$sql = (string) $q->request;
	$pc  = '(SELECT dd.post_category FROM ' . dirs_table() . ' dd WHERE dd.post_id = ' . $wpdb->posts . '.ID) AS dirs_pc';
	$sql = preg_replace( '/^\s*SELECT\s+(?:SQL_CALC_FOUND_ROWS\s+)?(?:DISTINCT\s+)?(' . preg_quote( $wpdb->posts, '/' ) . '\.\*\s*,\s*\S+\.\*|' . preg_quote( $wpdb->posts, '/' ) . '\.ID)/i', 'SELECT ' . $wpdb->posts . '.ID AS dirs_id, ' . $pc, $sql, 1, $n );
	if ( ! $n ) {
		return null;
	}
	$sql = preg_replace( '/\s+LIMIT\s+\d+(\s*,\s*\d+)?\s*$/i', '', $sql );
	$sup = $wpdb->suppress_errors( true );
	$v   = $wpdb->get_var( "SELECT 1 FROM ( $sql ) q WHERE $cond LIMIT 1" ); // phpcs:ignore
	$err = $wpdb->last_error;
	$wpdb->suppress_errors( $sup );
	return '' !== $err ? null : ! empty( $v );
}
/** 0.3.1: home and location pages count every kind together: "Places to play on the map", "12 places to play in Kent". */
add_action( 'wp', function () {
	if ( is_admin() || ! ( is_front_page() || ( function_exists( 'dirs_is_location_hub' ) && dirs_is_location_hub() ) ) ) {
		return;
	}
	if ( dirs_site_mixed() ) {
		list( $m1, $m2 ) = dirs_mixed_nouns();
		dirs_noun_override( $m1, $m2 );
	}
}, 20 );
