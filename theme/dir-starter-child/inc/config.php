<?php
/**
 * Reads directory-config.php (the one file with everything directory-specific) and offers small helpers.
 *
 *   dirs_cfg( 'site.name' )        one value (dot path); dirs_cfg( 'filters' ) a whole section; null when missing
 *   dirs_n( 'one' | 'many' )       the listing noun ("course" / "courses"); 'One' / 'Many' capitalised
 *   dirs_field( 'website' )        the GeoDirectory column for a theme role ('' when switched off)
 *   dirs_col( 'holes' )            true when that column exists in the detail table (so a missing field never breaks SQL)
 *   dirs_v( $row, 'website' )      a row's value for a role ('' when unset)
 *
 * A child-of-the-child or mu-plugin can change any value with the 'dirs_config' filter.
 */
defined( 'ABSPATH' ) || exit;

function dirs_config() {
	static $c = null;
	if ( null === $c ) {
		$c = include DIRS_DIR . '/directory-config.php';
		$c = (array) apply_filters( 'dirs_config', is_array( $c ) ? $c : array() );
	}
	return $c;
}

function dirs_cfg( $path, $default = null ) {
	$v = dirs_config();
	foreach ( explode( '.', (string) $path ) as $k ) {
		if ( ! is_array( $v ) || ! array_key_exists( $k, $v ) ) {
			return $default;
		}
		$v = $v[ $k ];
	}
	return $v;
}

/** Listing noun: dirs_n( 'one' ) "course", dirs_n( 'many' ) "courses", 'One' / 'Many' capitalised. */
function dirs_n( $k = 'many' ) {
	$lk = strtolower( $k );
	$w  = (string) dirs_cfg( 'nouns.' . $lk, 'one' === $lk ? 'listing' : 'listings' );
	if ( isset( $GLOBALS['dirs_noun_over'][ $lk ] ) ) { // 0.3.0: kind pages ("driving ranges"), non-golf venues ("venue")
		$w = (string) $GLOBALS['dirs_noun_over'][ $lk ];
	}
	return $k !== $lk ? dirs_ucfirst( $w ) : $w;
}

/** 0.3.1: "7 courses" from the config nouns, whatever page override is set (golf course types are always courses). */
function dirs_course_count( $n ) {
	return number_format_i18n( (int) $n ) . ' ' . (string) dirs_cfg( 1 === (int) $n ? 'nouns.one' : 'nouns.many', 1 === (int) $n ? 'listing' : 'listings' );
}
/** "1 course" / "12 courses". */
/** 0.3.33 (Carp lesson 5): "1 mile" / "2 miles", "1 course" / "3 courses" for any generated count. */
function dirs_plural( $n, $one, $many = '' ) {
	$many = '' !== $many ? $many : $one . 's';
	return ( is_numeric( $n ) && 1.0 === (float) $n ? $one : $many );
}
function dirs_miles_n( $n ) {
	return $n . ' ' . dirs_plural( $n, 'mile', 'miles' );
}
function dirs_count_noun( $n ) {
	return number_format_i18n( (int) $n ) . ' ' . ( 1 === (int) $n ? dirs_n( 'one' ) : dirs_n( 'many' ) );
}

function dirs_field( $role ) {
	return (string) dirs_cfg( 'fields.' . $role, '' );
}

function dirs_v( $r, $role ) {
	$f = dirs_field( $role );
	return ( '' !== $f && isset( $r[ $f ] ) ) ? trim( (string) $r[ $f ] ) : '';
}

/** Columns of the detail table (cached a day; cleared by dirs_flush_cache()). */
function dirs_cols() {
	static $cols = null;
	if ( null !== $cols ) {
		return $cols;
	}
	$cols = get_transient( 'dirs_cols' );
	if ( ! is_array( $cols ) || ! $cols ) {
		global $wpdb;
		$cols = array_flip( (array) $wpdb->get_col( 'SHOW COLUMNS FROM ' . dirs_table() ) ); // phpcs:ignore
		if ( $cols ) {
			set_transient( 'dirs_cols', $cols, DAY_IN_SECONDS );
		}
	}
	return $cols;
}
function dirs_col( $name ) {
	return '' !== (string) $name && preg_match( '/^[a-z0-9_]+$/i', (string) $name ) && isset( dirs_cols()[ $name ] );
}

/** Site name: Settings > General, else the config. */
function dirs_site_name() {
	$n = trim( wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ) );
	return '' !== $n ? $n : (string) dirs_cfg( 'site.name', 'Directory' );
}

/** User agent for outside services (Open-Meteo, postcodes.io). */
function dirs_user_agent() {
	return dirs_cfg( 'site.user_agent', 'DirectoryStarter/0.1' ) . ' (' . home_url( '/' ) . ')';
}

function dirs_ucfirst( $s ) {
	return mb_strtoupper( mb_substr( (string) $s, 0, 1 ) ) . mb_substr( (string) $s, 1 );
}

/** Short strip value: a stored multiselect number list "9,18" reads "9 and 18" ("9, 12 and 18"); anything else as stored. */
function dirs_strip_val( $v ) {
	$v = trim( (string) $v );
	if ( preg_match( '/^\d+(\s*,\s*\d+)+$/', $v ) ) {
		$p    = array_map( 'trim', explode( ',', $v ) );
		$last = array_pop( $p );
		return implode( ', ', $p ) . ' and ' . $last;
	}
	return $v;
}
