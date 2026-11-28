<?php
/**
 * XML sitemap (WordPress core wp-sitemap.xml, trimmed):
 *  - listings (gd_place, owner-reviewed only: inc/seo.php), place categories, key pages + the /places/ archive
 *  - county/town Location Manager URLs come from GeoDirectory Location Manager (option location_sitemaps_locations);
 *    0.3.26: the list itself is built in inc/indexing.php (canonical /places/ URLs, indexable places only)
 *  - amenity place tags listed; county listing is via Location Manager /location/ URLs
 *  - no users, no blog posts, no GD template pages, no search/filter URLs; every entry has lastmod
 *  - robots.txt gets a Sitemap: line and (0.3.2) the bot policy (search + AI search allowed, AI training / SEO scrapers blocked)
 * Core only serves sitemaps when the site is public (Settings > Reading). Locally (home host
 * localhost / 127.0.0.1) we enable the sitemap without changing blog_public, so production still
 * follows the normal setting. Optional preview option: dirs_sitemap_preview=1.
 */
defined( 'ABSPATH' ) || exit;

add_filter( 'wp_sitemaps_enabled', function ( $on ) {
	if ( $on || (bool) get_option( 'dirs_sitemap_preview' ) ) {
		return true;
	}
	if ( function_exists( 'dirs_index_home_only' ) && dirs_index_home_only() ) { // 0.4.1: home-only sitemap, blog_public stays 0
		return true;
	}
	$host = wp_parse_url( home_url(), PHP_URL_HOST );
	return in_array( $host, array( 'localhost', '127.0.0.1' ), true );
} );

add_filter( 'wp_sitemaps_add_provider', function ( $provider, $name ) {
	if ( 'geodirlocations' === $name && function_exists( 'dirs_index_home_only' ) && dirs_index_home_only() ) { // 0.4.1: no county/town sitemaps while only the home page is indexable
		return false;
	}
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

/* 0.3.34 (indexing lesson #3): no empty or thin category pages in the sitemap (fewer open venues than places.thin_page_min,
   the same rule that makes the page noindex). */
add_filter( 'wp_sitemaps_taxonomies_query_args', function ( $args, $taxonomy ) {
	if ( 'gd_placecategory' !== $taxonomy ) {
		return $args;
	}
	global $wpdb;
	$min  = max( 1, (int) dirs_cfg( 'places.thin_page_min', 3 ), (int) dirs_cfg( 'places.category_min', 5 ) ); // 0.3.58
	$drop = array();
	foreach ( get_terms( array( 'taxonomy' => $taxonomy, 'hide_empty' => false, 'fields' => 'ids' ) ) as $tid ) {
		$n = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . dirs_join() . ' WHERE FIND_IN_SET(' . (int) $tid . ', d.post_category)' ); // phpcs:ignore
		if ( $n < $min ) {
			$drop[] = (int) $tid;
		}
	}
	if ( $drop ) {
		$args['exclude'] = array_merge( (array) ( $args['exclude'] ?? array() ), $drop );
	}
	return $args;
}, 10, 2 );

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
	if ( function_exists( 'dirs_index_gate_on' ) && dirs_index_gate_on() && function_exists( 'dirs_gate_pages_sitemap' ) ) {
		return dirs_gate_pages_sitemap();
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
	// 0.3.2 / 0.3.4: the guide index and every live guide (enough verified qualifying listings, inc/guides.php), with
	// lastmod = the latest venue check in that guide. None are live until real checked data is imported.
	if ( function_exists( 'dirs_guides_live_list' ) && dirs_guides_live_list() ) {
		$gl     = dirs_guides_live_list();
		$latest = max( array_map( function ( $x ) { return (string) $x[1]; }, $gl ) );
		$list[] = array( 'loc' => dirs_guide_url(), 'lastmod' => '' !== $latest ? $latest : gmdate( 'Y-m-d' ) );
		foreach ( $gl as $slug => $x ) {
			$list[] = array( 'loc' => dirs_guide_url( $slug ), 'lastmod' => '' !== $x[1] ? $x[1] : gmdate( 'Y-m-d' ) );
		}
		if ( function_exists( 'dirs_nine_index_on' ) && dirs_nine_index_on() ) { // 0.3.65: only from 25 county pages
			$list[] = array( 'loc' => dirs_nine_index_url(), 'lastmod' => gmdate( 'Y-m-d' ) );
		}
	}
	// 0.3.37: quizzes, the daily game, the course finder and the /learn/ lessons.
	if ( function_exists( 'dirs_quiz_url' ) ) {
		foreach ( array( dirs_quiz_url(), dirs_quiz_url( 'easy' ), dirs_quiz_url( 'medium' ), dirs_quiz_url( 'hard' ), dirs_quiz_url( 'rules-for-beginners' ), dirs_quiz_url( 'which-course' ), dirs_game_url() ) as $u ) {
			$list[] = array( 'loc' => $u );
		}
	}
	if ( function_exists( 'dirs_learn_url' ) ) {
		$list[] = array( 'loc' => dirs_learn_url() );
		foreach ( dirs_learn_lessons() as $slug => $x ) {
			$list[] = array( 'loc' => dirs_learn_url( is_string( $slug ) ? $slug : (string) ( $x['slug'] ?? '' ) ) );
		}
	}
	if ( function_exists( 'dirs_canon_catloc_sitemap' ) ) { // 0.3.41: distinct category + county lists
		foreach ( dirs_canon_catloc_sitemap() as $u ) {
			$list[] = array( 'loc' => $u );
		}
	}
	if ( function_exists( 'dirs_trip_url' ) ) {
		$list[] = array( 'loc' => dirs_trip_url() ); // 0.3.41
		$list[] = array( 'loc' => home_url( '/compare/' ) ); // 0.3.42
		$list[] = array( 'loc' => home_url( '/golf-deals/' ) ); // 0.3.43
		$list[] = array( 'loc' => home_url( '/played/' ) ); // 0.3.44
		$list[] = array( 'loc' => home_url( '/start-golf/' ) ); // 0.3.46
	}
	return $list;
}, 10, 3 );

/*
 * 0.3.2 robots.txt bot policy (carp 1.5.66 snippet, /workspace/handover/robots-bot-policy.md; approved by Damon for carp
 * 8 Oct 2026 and asked for golf; REVIEW BEFORE LAUNCH, see trackers/launch-day-checklist.md).
 * Search engines and AI search tools that cite and link back are explicitly allowed (admin area still excluded, because a
 * named group replaces the "User-agent: *" group for that bot). AI-training crawlers and SEO/data scrapers get
 * Disallow: /, one group per bot so simple parsers read it too. Core's "User-agent: *" group is kept and the Sitemap line
 * (filter below, priority 20) stays last. This does NOT change the pre-launch noindex (blog_public = 0 -> meta robots
 * noindex, nofollow), which stays until Damon approves indexing. robots.txt is honour-only: Cloudflare bot protection /
 * host rate limiting at launch. User-agent tokens checked 8 Oct 2026 (carp); recheck before launch.
 */
function dirs_robots_allowed_bots() {
	return apply_filters( 'dirs_robots_allowed_bots', array(
		'Googlebot', 'Bingbot', 'DuckDuckBot', 'Applebot', // search engines
		'OAI-SearchBot', 'ChatGPT-User', 'PerplexityBot', // AI search / answer tools that cite and link
	) );
}
function dirs_robots_blocked_bots() {
	return apply_filters( 'dirs_robots_blocked_bots', array(
		// AI model training / data collection
		'GPTBot', 'CCBot', 'ClaudeBot', 'anthropic-ai', 'Google-Extended', 'Applebot-Extended', 'Bytespider',
		'Amazonbot', 'meta-externalagent', 'FacebookBot', 'cohere-ai', 'Diffbot', 'omgili', 'ImagesiftBot',
		// SEO / backlink / data scrapers
		'AhrefsBot', 'SemrushBot', 'MJ12bot', 'DotBot', 'BLEXBot', 'DataForSeoBot', 'PetalBot',
	) );
}
add_filter( 'robots_txt', function ( $out, $public ) {
	if ( false !== strpos( $out, '# dirs bot policy' ) ) {
		return $out;
	}
	$path = rtrim( (string) wp_parse_url( site_url(), PHP_URL_PATH ), '/' );
	$txt  = "# dirs bot policy: search engines and AI search allowed; AI training and SEO scrapers blocked.\n";
	$txt .= "# Google ranking only depends on Googlebot; Google-Extended is an AI-training control, not a search crawler.\n\n";
	// Blocked groups first: Google/Bing pick the most specific group whatever the order, but simple substring parsers
	// would otherwise read "Applebot-Extended" as "Applebot".
	$txt .= "# AI training crawlers and SEO/data scrapers: blocked\n";
	foreach ( dirs_robots_blocked_bots() as $ua ) {
		$txt .= 'User-agent: ' . $ua . "\nDisallow: /\n\n";
	}
	$txt .= "# Search engines and AI search tools: allowed (admin excluded)\n";
	foreach ( dirs_robots_allowed_bots() as $ua ) {
		$txt .= 'User-agent: ' . $ua . "\n";
	}
	// Specific rules first, then Allow: /, so first-match parsers agree with Google/Bing longest-match.
	$txt .= 'Allow: ' . $path . "/wp-admin/admin-ajax.php\n";
	$txt .= 'Disallow: ' . $path . "/wp-admin/\n";
	$txt .= "Allow: /\n\n";
	$txt .= "# Everyone else\n";
	return $txt . ltrim( $out );
}, 10, 2 );

/* robots.txt Sitemap line: 0.3.26 moved to inc/indexing.php (one line, last, from seo.sitemap_path). */
