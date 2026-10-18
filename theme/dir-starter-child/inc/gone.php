<?php
/**
 * 0.3.28 (18 Oct 2026, approved by Damon): 410 Gone for venues deleted for good.
 *
 * - Option dirs_gone (not autoloaded): slug => array( name, city, region, country, date ). Written when a gd_place is
 *   permanently deleted (before_delete_post; trashing does nothing, and the __trashed suffix is undone). Closed venues
 *   are NOT deleted: they stay live with their closure status, as before.
 * - /places/<slug>/ that 404s and is in the list -> HTTP 410 with the branded 404 page in "no longer listed" wording,
 *   a search box and a link to its town (or county / nation) list when that still exists. Still noindex, follow.
 * - Never 410 when a redirect applies: runs at template_redirect 100, after core old-slug 301s (10) and the /places/
 *   alias 301s (1); dirs_gone_add() also refuses a slug that is live, has an old-slug redirect or is a location slug.
 * - A new listing published with the same slug takes it off the list.
 * - WP-CLI: wp eval 'dirs_gone_add( "slug", "Name", "Town", "County", "England" );'  /  dirs_gone_remove( "slug" )
 *           wp eval 'print_r( dirs_gone_list() );'
 */
defined( 'ABSPATH' ) || exit;

function dirs_gone_list() {
	$g = get_option( 'dirs_gone', array() );
	return is_array( $g ) ? $g : array();
}

/** Why a slug cannot be marked gone ('' = it can). */
function dirs_gone_blocker( $slug, $exclude = 0 ) {
	global $wpdb;
	$pt = dirs_cfg( 'site.post_type', 'gd_place' );
	if ( '' === $slug ) {
		return 'empty slug';
	}
	if ( $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_name = %s AND post_type = %s AND ID <> %d AND post_status IN ('publish','private','draft','pending','future') LIMIT 1", $slug, $pt, (int) $exclude ) ) ) {
		return 'a listing with this slug exists';
	}
	if ( $wpdb->get_var( $wpdb->prepare( "SELECT pm.post_id FROM {$wpdb->postmeta} pm JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key = '_wp_old_slug' AND pm.meta_value = %s AND p.post_type = %s AND p.post_status = 'publish' LIMIT 1", $slug, $pt ) ) ) {
		return 'this slug already redirects (old slug of a live listing)';
	}
	if ( function_exists( 'dirs_ix_loc_exists' ) && ( dirs_ix_loc_exists( $slug ) || isset( dirs_ix_country_aliases()[ $slug ] ) || in_array( $slug, array( 'uk', 'united-kingdom', 'great-britain', 'gb', 'tag', 'tags', 'page', 'feed', 'category' ), true ) ) ) {
		return 'this is a location or alias slug (redirect / list page)';
	}
	return '';
}

function dirs_gone_add( $slug, $name = '', $city = '', $region = '', $country = '', $exclude = 0 ) {
	$slug = sanitize_title( preg_replace( '/__trashed(-\d+)?$/', '', (string) $slug ) );
	$why  = dirs_gone_blocker( $slug, $exclude );
	if ( '' !== $why ) {
		return new WP_Error( 'dirs_gone', $why );
	}
	$g          = dirs_gone_list();
	$g[ $slug ] = array(
		'name'    => sanitize_text_field( $name ),
		'city'    => sanitize_text_field( $city ),
		'region'  => sanitize_text_field( $region ),
		'country' => sanitize_text_field( $country ),
		'date'    => gmdate( 'Y-m-d' ),
	);
	update_option( 'dirs_gone', $g, false );
	return true;
}

function dirs_gone_remove( $slug ) {
	$g = dirs_gone_list();
	if ( ! isset( $g[ $slug ] ) ) {
		return false;
	}
	unset( $g[ $slug ] );
	update_option( 'dirs_gone', $g, false );
	return true;
}

/* Permanent delete of a listing: remember its slug + place (the detail row still exists at this point). */
add_action( 'before_delete_post', function ( $id, $post = null ) {
	$post = $post ? $post : get_post( $id );
	if ( ! $post || dirs_cfg( 'site.post_type', 'gd_place' ) !== $post->post_type || in_array( $post->post_status, array( 'auto-draft', 'draft', 'inherit' ), true ) ) {
		return;
	}
	$slug = (string) get_post_meta( $id, '_wp_desired_post_slug', true );
	if ( '' === $slug ) {
		$slug = (string) $post->post_name;
	}
	global $wpdb;
	$t = $wpdb->prefix . 'geodir_' . $post->post_type . '_detail';
	$r = $wpdb->get_row( $wpdb->prepare( "SELECT city, region, country FROM {$t} WHERE post_id = %d", $id ), ARRAY_A ); // phpcs:ignore
	$r = $r ? $r : array( 'city' => '', 'region' => '', 'country' => '' );
	dirs_gone_add( $slug, $post->post_title, $r['city'], $r['region'], $r['country'], $id );
}, 10, 2 );

/* A new live listing with that slug takes it off the list. */
add_action( 'transition_post_status', function ( $new, $old, $post ) {
	if ( 'publish' === $new && dirs_cfg( 'site.post_type', 'gd_place' ) === $post->post_type && isset( dirs_gone_list()[ $post->post_name ] ) ) {
		dirs_gone_remove( $post->post_name );
	}
}, 10, 3 );

/** The nearest list page that still exists for a gone venue: town, else county, else nation, else all venues. */
function dirs_gone_place_link( $row ) {
	global $wpdb;
	if ( defined( 'GEODIR_LOCATIONS_TABLE' ) && ! empty( $row['country'] ) ) {
		$tries = array();
		if ( ! empty( $row['city'] ) && ! empty( $row['region'] ) ) {
			$tries[] = array( 'country = %s AND region = %s AND city = %s', array( $row['country'], $row['region'], $row['city'] ), 3, $row['city'] );
		}
		if ( ! empty( $row['region'] ) ) {
			$tries[] = array( 'country = %s AND region = %s', array( $row['country'], $row['region'] ), 2, $row['region'] );
		}
		$tries[] = array( 'country = %s', array( $row['country'] ), 1, $row['country'] );
		foreach ( $tries as $t ) {
			$l = $wpdb->get_row( $wpdb->prepare( 'SELECT country_slug, region_slug, city_slug FROM ' . GEODIR_LOCATIONS_TABLE . ' WHERE ' . $t[0] . ' LIMIT 1', $t[1] ), ARRAY_A ); // phpcs:ignore
			if ( $l ) {
				$p = array_slice( array( $l['country_slug'], $l['region_slug'], $l['city_slug'] ), 0, $t[2] );
				return array( dirs_ix_places_url( implode( '/', $p ) ), $t[3] );
			}
		}
	}
	return array( dirs_places_url(), '' );
}

$GLOBALS['dirs_gone_hit'] = null;
add_action( 'template_redirect', function () {
	if ( is_admin() || ! is_404() ) {
		return;
	}
	$base  = dirs_cfg( 'places.places_path', 'places' );
	$path  = trim( (string) wp_parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH ), '/' ); // phpcs:ignore
	$parts = explode( '/', $path );
	if ( 2 !== count( $parts ) || $base !== $parts[0] ) {
		return;
	}
	$g = dirs_gone_list();
	$s = sanitize_title( $parts[1] );
	if ( ! isset( $g[ $s ] ) ) {
		return;
	}
	$GLOBALS['dirs_gone_hit'] = $g[ $s ];
	status_header( 410 );
	nocache_headers(); // robots: the 404 rule in seo.php / wp_robots already prints noindex (one robots signal only)
}, 100 );

add_filter( 'pre_get_document_title', function ( $t ) {
	return ! empty( $GLOBALS['dirs_gone_hit'] ) ? 'No longer listed – ' . get_bloginfo( 'name' ) : $t;
}, 2200 );
