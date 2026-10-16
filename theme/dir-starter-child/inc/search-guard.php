<?php
/**
 * 0.3.25 search guards (Carp lessons, Everything Carp 1.5.7x):
 *  - Generic words (config search.kw_generic: golf, club, course, park, range...) cannot bring in results on their own in
 *    a search of more than one word: "haydock park golf club" finds Haydock Park Golf Club and venues around Haydock, not
 *    every "... Park" or "... Golf Club" (1,883 before). A query of only generic words is left as it was.
 *  - Nearby towns (field nearby_towns, from the pin, GeoNames cities5000) and the address town match the distinctive
 *    words as a phrase, so "sycamores leigh" or "haydock golf" find venues people associate with that town.
 *  - Ranking (dirs_kw_tier_orderby): exact name > close spelling of a name > address town > nearby town > sub-unit name
 *    > description phrase > every distinctive word in the name (partial name).
 */
defined( 'ABSPATH' ) || exit;

function dirs_kw_generic_words() {
	return array_map( 'strtolower', (array) dirs_cfg( 'search.kw_generic', array() ) );
}
/** Lower-case words of a query (letters/digits; apostrophes dropped). */
function dirs_kw_words( $kw ) {
	$kw = strtolower( remove_accents( (string) $kw ) );
	$kw = preg_replace( "/['’]/u", '', $kw );
	return array_values( array_filter( preg_split( '/[^a-z0-9&]+/', $kw ) ) );
}
/** The distinctive words of a multi-word query, or array() when the guard does not apply (one word / all generic). */
function dirs_kw_distinct( $kw ) {
	$w = dirs_kw_words( $kw );
	if ( count( $w ) < 2 ) {
		return array();
	}
	$g = dirs_kw_generic_words();
	$d = array_values( array_filter( $w, function ( $x ) use ( $g ) {
		return ! in_array( $x, $g, true );
	} ) );
	return ( $d && count( $d ) < count( $w ) ) ? $d : array();
}
/* GeoDirectory ORs one title LIKE per word: drop the generic ones when the query has a distinctive word. */
add_filter( 'geodir_search_title_keyword_part', function ( $part, $word, $words ) {
	if ( is_admin() || ! isset( $_GET['geodir_search'] ) ) { // phpcs:ignore
		return $part;
	}
	$d = dirs_kw_distinct( get_search_query( false ) );
	if ( $d && in_array( strtolower( (string) $word ), dirs_kw_generic_words(), true ) ) {
		return '';
	}
	return $part;
}, 10, 3 );
/* Term names (categories) match per word too: same guard. */
add_filter( 'geodir_search_terms_where', function ( $where ) {
	if ( is_admin() || ! isset( $_GET['geodir_search'] ) || ! dirs_kw_distinct( get_search_query( false ) ) ) { // phpcs:ignore
		return $where;
	}
	global $wpdb;
	return $wpdb->prepare( " AND ({$wpdb->terms}.name LIKE %s) ", $wpdb->esc_like( get_search_query( false ) ) );
} );
/* Address town and nearby towns match the distinctive words as one phrase. */
add_filter( 'geodir_search_better_search_terms_parts', function ( $terms, $s ) {
	if ( is_admin() || ! isset( $_GET['geodir_search'] ) ) { // phpcs:ignore
		return $terms;
	}
	// GeoDirectory's own per-word title LIKEs (before the _search_title ones): drop the generic words here too.
	if ( dirs_kw_distinct( get_search_query( false ) ) ) {
		foreach ( dirs_kw_generic_words() as $g ) {
			$terms = preg_replace( "/\\s*OR\\s+[`\\w.]*post_title`? LIKE '(?:(?:\\{[0-9a-f]+\\}|%) )?" . preg_quote( $g, '/' ) . "(?:\\{[0-9a-f]+\\}|%)'/i", '', $terms );
		}
	}
	$ph = dirs_kw_town_phrase( get_search_query( false ) );
	if ( '' !== $ph && mb_strlen( $ph ) >= 3 ) {
		global $wpdb;
		$t      = dirs_table();
		$terms .= $wpdb->prepare( " OR `{$t}`.`city` LIKE %s", $wpdb->esc_like( $ph ) )
			. ( dirs_col( 'nearby_towns' ) ? $wpdb->prepare( " OR CONCAT(', ', `{$t}`.`nearby_towns`, ',') LIKE %s", '%, ' . $wpdb->esc_like( $ph ) . ',%' ) : '' );
	}
	return $terms;
}, 20, 2 );
/** The phrase a town match uses: the distinctive words of a multi-word query with generic words, else ''. */
function dirs_kw_town_phrase( $kw ) {
	$w = dirs_kw_words( $kw );
	$d = dirs_kw_distinct( $kw );
	if ( $d ) {
		return implode( ' ', $d );
	}
	// One word: a town is already a place search (intent / choice cards for "Bangor"), so no town expansion here.
	return '';
}
