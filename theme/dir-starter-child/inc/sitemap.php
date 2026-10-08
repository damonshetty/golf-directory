<?php
/**
 * XML sitemap (WordPress core wp-sitemap.xml, trimmed):
 *  - listings (gd_place, owner-reviewed only: inc/seo.php), place categories, key pages + the /places/ archive
 *  - county/town Location Manager URLs come from GeoDirectory Location Manager (option location_sitemaps_locations)
 *  - amenity place tags listed; county listing is via Location Manager /location/ URLs
 *  - no users, no blog posts, no GD template pages, no search/filter URLs; every entry has lastmod
 *  - robots.txt gets a Sitemap: line
 * Core only serves sitemaps when the site is public (Settings > Reading). Locally (home host
 * localhost / 127.0.0.1) we enable the sitemap without changing blog_public, so production still
 * follows the normal setting. Optional preview option: dirs_sitemap_preview=1.
 */
defined( 'ABSPATH' ) || exit;

add_filter( 'wp_sitemaps_enabled', function ( $on ) {
	if ( $on || (bool) get_option( 'dirs_sitemap_preview' ) ) {
		return true;
	}
	$host = wp_parse_url( home_url(), PHP_URL_HOST );
	return in_array( $host, array( 'localhost', '127.0.0.1' ), true );
} );

add_filter( 'wp_sitemaps_add_provider', function ( $provider, $name ) {
	return 'users' === $name ? false : $provider;
}, 10, 2 );

add_filter( 'wp_sitemaps_post_types', function ( $types ) {
	return array_intersect_key( $types, array_flip( array( 'gd_place', 'page' ) ) );
} );

/** Key pages only: the front page and real content pages (GD template pages, add-listing, search, location are excluded). */
function dirs_sitemap_pages() {
	$ids = array_filter( array( (int) get_option( 'page_on_front' ) ) );
	foreach ( array( 'terms-and-conditions', 'about', 'privacy-policy', 'contact' ) as $slug ) {
		$p = get_page_by_path( $slug );
		if ( $p && 'publish' === $p->post_status ) {
			$ids[] = (int) $p->ID;
		}
	}
	return $ids ? $ids : array( 0 );
}
add_filter( 'wp_sitemaps_posts_query_args', function ( $args, $post_type ) {
	if ( 'page' === $post_type ) {
		$args['post__in'] = dirs_sitemap_pages();
	}
	return $args;
}, 10, 2 );

add_filter( 'wp_sitemaps_taxonomies', function ( $tax ) {
	// Categories + remaining place tags (amenity tags). County listing is via Location Manager URLs.
	return array_intersect_key( $tax, array_flip( array( 'gd_placecategory', 'gd_place_tags' ) ) );
} );

/* lastmod */
add_filter( 'wp_sitemaps_posts_entry', function ( $entry, $post ) {
	$entry['lastmod'] = get_post_modified_time( 'c', true, $post );
	return $entry;
}, 10, 2 );
function dirs_term_lastmod( $term_id, $taxonomy ) {
	global $wpdb;
	$d = $wpdb->get_var( $wpdb->prepare(
		"SELECT MAX(p.post_modified_gmt) FROM {$wpdb->posts} p JOIN {$wpdb->term_relationships} tr ON tr.object_id = p.ID JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id WHERE tt.term_id = %d AND tt.taxonomy = %s AND p.post_status = 'publish' AND p.post_type = 'gd_place'",
		$term_id, $taxonomy
	) );
	return $d ? gmdate( 'c', strtotime( $d . ' UTC' ) ) : '';
}
add_filter( 'wp_sitemaps_taxonomies_entry', function ( $entry, $term_id, $taxonomy ) {
	$lm = dirs_term_lastmod( $term_id, $taxonomy );
	if ( $lm ) {
		$entry['lastmod'] = $lm;
	}
	return $entry;
}, 10, 3 );

/* The /places/ archive as an extra URL in the pages sitemap. */
add_filter( 'wp_sitemaps_posts_pre_url_list', function ( $list, $post_type, $page ) {
	if ( 'page' !== $post_type || 1 !== (int) $page ) {
		return $list;
	}
	remove_all_filters( 'wp_sitemaps_posts_pre_url_list' );
	$provider = wp_sitemaps_get_server()->registry->get_provider( 'posts' );
	$list     = $provider->get_url_list( 1, 'page' );
	$arch     = get_post_type_archive_link( 'gd_place' );
	if ( $arch ) {
		global $wpdb;
		$lm     = $wpdb->get_var( "SELECT MAX(post_modified_gmt) FROM {$wpdb->posts} WHERE post_type = 'gd_place' AND post_status = 'publish'" );
		$list[] = array( 'loc' => $arch, 'lastmod' => gmdate( 'c', strtotime( $lm . ' UTC' ) ) );
	}
	// Group hubs (2+ listings).
	if ( function_exists( 'dirs_club_hub_index' ) ) {
		foreach ( array_keys( dirs_club_hub_index() ) as $slug ) {
			$list[] = array(
				'loc'     => home_url( user_trailingslashit( dirs_club_path() . '/' . $slug ) ),
				'lastmod' => gmdate( 'c' ),
			);
		}
	}
	return $list;
}, 10, 3 );

/* robots.txt: reference the sitemap (core only adds it when the site is public). */
add_filter( 'robots_txt', function ( $out, $public ) {
	$line = 'Sitemap: ' . home_url( '/wp-sitemap.xml' );
	if ( false === strpos( $out, $line ) ) {
		$out = rtrim( $out ) . "\n\n" . $line . "\n";
	}
	return $out;
}, 20, 2 );
