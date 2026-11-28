<?php
/**
 * Directory Starter – BlockStrap child theme for GeoDirectory directory sites.
 *
 * Everything site-specific (names, nouns, fields, filters, types, search words, credits) is in
 * directory-config.php; read README.md at the repo root before changing anything here.
 *
 * - Site header (all pages) and homepage sections are server-rendered blocks (dirs/*).
 * - Homepage data (counts, recent listings, county/town lists, map points) comes live from
 *   published gd_place posts; see inc/data.php.
 * - Listing filters (?type=links, ?fac=driving_range, ?town=Name...) are defined in the config
 *   and applied to GeoDirectory's own result pages (inc/filters.php), so counts and pages match.
 */
defined( 'ABSPATH' ) || exit;

/** 0.4.1: home-only indexing (only the front page indexable, home-only sitemap; blog_public stays 0), inc/index-gate.php. */
/** 0.4.0: Google Analytics 4 behind a cookie consent banner (Consent Mode v2; nothing sent before Accept); inc/consent.php. */
/** 0.3.73: listing URLs /golf/; /location/ and /places/ 301 in one hop; no 404 slug guessing. */
define( 'DIRS_VER', '0.4.1' );
/**
 * 0.3.4 SECURITY: flags for every JSON printed inside a <script> (JSON-LD, map data). JSON_HEX_TAG stops "</script>"
 * in visitor text from closing the block; HEX_AMP/APOS/QUOT keep & ' " out of the markup too. Always use these (or
 * dirs_json_script()) for inline JSON; visitor search text reaches the breadcrumb and ItemList names.
 */
define( 'DIRS_JSON_SCRIPT', JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );
/** JSON for inside a <script> element (see DIRS_JSON_SCRIPT). */
function dirs_json_script( $data ) {
	return (string) wp_json_encode( $data, DIRS_JSON_SCRIPT );
}
define( 'DIRS_DIR', get_stylesheet_directory() );
define( 'DIRS_URI', get_stylesheet_directory_uri() );

require_once DIRS_DIR . '/inc/config.php'; // directory-config.php loader: dirs_cfg(), dirs_n(), dirs_field()...
require_once DIRS_DIR . '/inc/design.php'; // design directions (branding mock-ups): ?design=a|b|c or option dirs_design; default = current look
require_once DIRS_DIR . '/inc/speed.php'; // .min assets, lean pages
require_once DIRS_DIR . '/inc/data.php';
require_once DIRS_DIR . '/inc/reopen.php';
require_once DIRS_DIR . '/inc/kinds.php'; // 0.3.0 venue kinds: golf, driving range, par 3, footgolf, crazy golf
require_once DIRS_DIR . '/inc/price-guard.php'; // 0.3.25: empty / £0 price saves store NULL
require_once DIRS_DIR . '/inc/image-alt.php'; // 0.3.27: Settings > Image alt text (theme images)
require_once DIRS_DIR . '/inc/render.php';
require_once DIRS_DIR . '/inc/filters.php';
require_once DIRS_DIR . '/inc/seo.php';
require_once DIRS_DIR . '/inc/sitemap.php';
require_once DIRS_DIR . '/inc/indexing.php'; // 0.3.26 Carp lessons: one sitemap, location canonicals, search noindex,follow, /places/ alias 301s
require_once DIRS_DIR . '/inc/listings.php';
require_once DIRS_DIR . '/inc/location.php';
require_once DIRS_DIR . '/inc/notes.php';
require_once DIRS_DIR . '/inc/venue.php';
require_once DIRS_DIR . '/inc/reviews.php'; // 0.3.0: reviews / ratings / comments off (undecided)
require_once DIRS_DIR . '/inc/clubs.php';
require_once DIRS_DIR . '/inc/booking.php';
require_once DIRS_DIR . '/inc/weather.php'; // weather box + status badges
require_once DIRS_DIR . '/inc/maps.php'; // 0.3.71: osm-test / stadia / hidden map switch
require_once DIRS_DIR . '/inc/account.php';
require_once DIRS_DIR . '/inc/reports.php';
require_once DIRS_DIR . '/inc/search.php';
require_once DIRS_DIR . '/inc/club-search.php';
require_once DIRS_DIR . '/inc/search-plus.php'; // sub-unit names, postcodes, typos, intent
require_once DIRS_DIR . '/inc/search-guard.php'; // 0.3.25: generic-word guard, nearby towns, ranking
require_once DIRS_DIR . '/inc/near.php'; // 0.3.4 typed places in the location box: our towns first (OSM centres), choice cards, close spellings
require_once DIRS_DIR . '/inc/landmass.php'; // 0.3.7: islands / nations, so "nearby" never crosses the sea
require_once DIRS_DIR . '/inc/venue-tools.php'; // last checked, save, compare, share, directions
require_once DIRS_DIR . '/inc/privacy.php';
require_once DIRS_DIR . '/inc/consent.php'; // 0.4.0: GA4 + consent banner (off with DIRS_GA_ENABLED false)
require_once DIRS_DIR . '/inc/hardening.php'; // 0.3.40: Carp 1.6.33 users/author/GD REST lock
require_once DIRS_DIR . '/inc/favicon.php';
require_once DIRS_DIR . '/inc/ai-search.php'; // 0.3.2: listing summary, "Checked on" line, place FAQs, /llms.txt
require_once DIRS_DIR . '/inc/guides.php'; // 0.3.2: guide pages, live only with enough verified listings
require_once DIRS_DIR . '/inc/index-gate.php'; // 0.3.69: launch noindex gate (wave-1 allowlist, master switch off). 0.3.70: utility / faceted URLs always noindex, follow, clean canonical, out of the sitemap.
require_once DIRS_DIR . '/inc/season.php'; // 0.3.61: season end dates (MR round 5)
require_once DIRS_DIR . '/inc/gone.php'; // 0.3.28: 410 Gone for venues deleted for good (option dirs_gone)
require_once DIRS_DIR . '/inc/launch.php'; // 0.3.74: launch waves (only the launch set is published): hidden course + empty area URLs are 404s
require_once DIRS_DIR . '/inc/quizzes.php'; // 0.3.35: /quizzes/ hub, sourced quizzes, Which course suits you?, daily Guess the course
require_once DIRS_DIR . '/inc/canonical.php'; // 0.3.41: canonical / duplicate audit fixes
require_once DIRS_DIR . '/inc/trip.php';
require_once DIRS_DIR . '/inc/deals.php';
require_once DIRS_DIR . '/inc/fee-queue.php'; // 0.3.58 fee re-check queue + source-link fix list (admin, report only)
require_once DIRS_DIR . '/inc/supply.php'; // 0.3.57 supply side: dashboard, suggest form, badge, claim flow, photo queue (off)
require_once DIRS_DIR . '/inc/beginner.php'; // 0.3.46 beginner pathway
require_once DIRS_DIR . '/inc/played.php'; // 0.3.44: Played it checklist + badges (device only) // 0.3.43: /golf-deals/ twilight and deals (official prices only) // 0.3.41: /trip-planner/ (OSM POIs precomputed, ODbL)
require_once DIRS_DIR . '/inc/learn.php'; // 0.3.35: /learn/ interactive lessons (R&A Rules), progress on device only

/** Icon helper: inline SVG from inc/icons.php */
function dirs_icon( $name ) {
	static $icons = null;
	if ( null === $icons ) {
		$icons = include DIRS_DIR . '/inc/icons.php';
	}
	return isset( $icons[ $name ] ) ? $icons[ $name ] : ( '' !== (string) $name ? $icons['pin'] : '' );
}

/** Styles and scripts */
add_action( 'wp_enqueue_scripts', function () {
	list( $cu, $cv ) = dirs_asset( 'assets/css/dirs.css' );
	wp_enqueue_style( 'dirs', $cu, array(), $cv );
	dirs_enqueue_js( 'dirs', 'assets/js/dirs.js' );
	$maps = function_exists( 'dirs_maps_js' ) ? dirs_maps_js() : array();
	wp_localize_script( 'dirs', 'DIRS', array_merge( array(
		'searchUrl' => dirs_search_url(),
		'pointsUrl' => rest_url( 'dirs/v1/points' ),
		'countUrl'  => rest_url( 'dirs/v1/count' ),
		'vendor'    => DIRS_URI . '/assets/vendor/',
		'ver'       => DIRS_VER,
		'saved'     => home_url( '/saved/' ),
		'compare'   => home_url( '/compare/' ),
		'one'       => dirs_n( 'one' ),
		'many'      => dirs_n( 'many' ),
	), $maps ) );
}, 20 );

/** Preload the two fonts and, on the homepage, the hero image */
add_action( 'wp_head', function () {
	// listings.js (deferred) hides the no-JS "Apply" button; flag JS before first paint so the filter pills don't shift (CLS).
	// On every page, so the Save / Compare buttons (JavaScript only) show without a jump.
	echo "<script>document.documentElement.classList.add('ds-js')</script>\n";
	// Tried preloading only Nunito, but Baloo 2 (every page's H1) then swapped in late and moved the layout
	// (Lighthouse CLS 0.05 on venue pages). Both files are small Latin subsets (38 KB + 16 KB), so both stay preloaded.
	foreach ( array( 'nunito-400-900.woff2', 'baloo2-800.woff2' ) as $f ) {
		printf( '<link rel="preload" href="%s" as="font" type="font/woff2" crossorigin>' . "\n", esc_url( DIRS_URI . '/assets/fonts/' . $f ) );
	}
	if ( is_front_page() ) {
		// 0.3.39: the LCP element is the hero's CSS background, which the browser only finds after the CSS loads.
		// Preload whichever hero the active skin really paints (the cartoon skin never used hero.webp).
		if ( function_exists( 'dirs_design' ) && 'cartoon' === dirs_design() ) {
			$b = DIRS_URI . '/assets/img/brand/';
			printf( '<link rel="preload" as="image" href="%s" fetchpriority="high">' . "\n", esc_url( $b . 'cartoon-hero.svg?v=0323' ) );
			printf( '<link rel="preload" as="image" href="%s" media="(min-width:981px)">' . "\n", esc_url( $b . 'cartoon-golfer.webp?v=0339' ) );
			printf( '<link rel="preload" as="image" href="%s" media="(max-width:980px)">' . "\n", esc_url( $b . 'cartoon-golfer-s.webp?v=0339' ) );
		} elseif ( is_readable( DIRS_DIR . '/assets/img/hero.webp' ) ) {
			printf( '<link rel="preload" as="image" href="%s" fetchpriority="high">' . "\n", esc_url( DIRS_URI . '/assets/img/hero.webp' ) );
		}
	}
}, 2 );

/** Server-rendered blocks (header, footer, homepage sections) */
add_action( 'init', function () {
	$blocks = array(
		'site-header' => 'dirs_render_header',
		'site-footer' => 'dirs_render_footer',
		'home-hero'   => 'dirs_render_home_hero',
		'home-types'  => 'dirs_render_home_types',
		'home-map'    => 'dirs_render_home_map',
		'home-recent' => 'dirs_render_home_recent',
		'home-places' => 'dirs_render_home_places',
		'listings'    => 'dirs_render_listings',
		'location'    => 'dirs_render_location',
		'venue'       => 'dirs_render_venue',
	);
	foreach ( $blocks as $name => $cb ) {
		register_block_type( 'dirs/' . $name, array(
			'render_callback' => function () use ( $cb ) { return call_user_func( $cb ); },
			'supports'        => array( 'html' => false ),
		) );
	}
} );

/** Editor: show the server-rendered output instead of "unsupported block" */
add_action( 'enqueue_block_editor_assets', function () {
	wp_enqueue_script( 'dirs-editor', DIRS_URI . '/assets/js/editor.js', array( 'wp-blocks', 'wp-element', 'wp-server-side-render' ), DIRS_VER, true );
} );

/** REST: all listing map points (cached) */
add_action( 'rest_api_init', function () {
	register_rest_route( 'dirs/v1', '/points', array(
		'methods'             => 'GET',
		'permission_callback' => '__return_true',
		'callback'            => function ( $req ) {
			// Same filters as the listing pages (config 'filters', plus town, county, nation), plus term, lat/lon/dist.
			$r = new WP_REST_Response( dirs_map_points_filtered( $req ) );
			$r->header( 'Cache-Control', 'public, max-age=3600' );
			return $r;
		},
	) );
	register_rest_route( 'dirs/v1', '/count', array(
		'methods'             => 'GET',
		'permission_callback' => '__return_true',
		'callback'            => function ( $req ) {
			$r = new WP_REST_Response( array( 'n' => dirs_filtered_count( $req ) ) );
			$r->header( 'Cache-Control', 'public, max-age=600' );
			return $r;
		},
	) );
} );

/** Clear cached homepage data when a listing changes */
foreach ( array( 'save_post_gd_place', 'deleted_post', 'trashed_post', 'untrashed_post' ) as $hook ) {
	add_action( $hook, 'dirs_flush_cache' );
}

/** Hide the empty "Uncategorized" category on the front end */
add_filter( 'get_terms_args', function ( $args, $taxonomies ) {
	static $busy = false;
	if ( $busy || is_admin() || ! in_array( 'gd_placecategory', (array) $taxonomies, true ) ) {
		return $args;
	}
	$busy = true; // get_term_by() runs get_terms() again; avoid recursion
	$u    = get_term_by( 'slug', 'uncategorized', 'gd_placecategory' );
	$busy = false;
	if ( $u && empty( $args['include'] ) ) {
		$ex              = $args['exclude'] ?? array();
		$ex              = is_array( $ex ) ? $ex : wp_parse_id_list( $ex );
		$args['exclude'] = array_merge( $ex, array( (int) $u->term_id ) );
	}
	return $args;
}, 10, 2 );

/**
 * Front-end trimming:
 * - Font Awesome CDN stylesheet is not loaded on the front end; the few GeoDirectory icons it drew
 *   (review stars, clock, spinner, ellipsis, info) are inline-SVG CSS masks in dirs.css (self-hosted subset).
 * - WordPress emoji script/styles removed (the site uses no emoji images).
 * - jquery-migrate dropped on the front end (GeoDirectory and Bootstrap scripts run without it; checked in headless Chrome).
 */
add_action( 'wp_enqueue_scripts', function () {
	wp_dequeue_style( 'font-awesome' );
	wp_deregister_style( 'font-awesome' );
}, 9999 );
add_action( 'wp_print_styles', function () {
	if ( ! is_admin() ) {
		wp_dequeue_style( 'font-awesome' );
	}
}, 9999 );
add_filter( 'wp_resource_hints', function ( $urls, $type ) {
	if ( 'dns-prefetch' === $type && ! is_admin() ) {
		$urls = array_values( array_filter( $urls, function ( $u ) { return false === strpos( is_array( $u ) ? ( $u['href'] ?? '' ) : $u, 'fontawesome' ); } ) );
	}
	return $urls;
}, 10, 2 );
add_action( 'init', function () {
	/* Drop unused discovery / feed / shortlink tags (REST API stays enabled). */
	remove_action( 'wp_head', 'feed_links', 2 );
	remove_action( 'wp_head', 'feed_links_extra', 3 );
	remove_action( 'wp_head', 'rsd_link' );
	remove_action( 'wp_head', 'wlwmanifest_link' );
	remove_action( 'wp_head', 'wp_shortlink_wp_head' );
	remove_action( 'wp_head', 'wp_oembed_add_discovery_links' );
	remove_action( 'wp_head', 'rest_output_link_wp_head' );
	remove_action( 'template_redirect', 'rest_output_link_header', 11 );
	remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
	remove_action( 'wp_print_styles', 'print_emoji_styles' );
	remove_action( 'admin_print_scripts', 'print_emoji_detection_script' );
	remove_action( 'admin_print_styles', 'print_emoji_styles' );
	remove_filter( 'the_content_feed', 'wp_staticize_emoji' );
	remove_filter( 'comment_text_rss', 'wp_staticize_emoji' );
	remove_filter( 'wp_mail', 'wp_staticize_emoji_for_email' );
	remove_action( 'wp_enqueue_scripts', 'wp_enqueue_emoji_styles' );
	add_filter( 'emoji_svg_url', '__return_false' );
} );
add_action( 'wp_default_scripts', function ( $scripts ) {
	if ( ! is_admin() && isset( $scripts->registered['jquery'] ) ) {
		$scripts->registered['jquery']->deps = array_diff( $scripts->registered['jquery']->deps, array( 'jquery-migrate' ) );
	}
} );

/** Sentence case for GeoDirectory's review headings/buttons (plugin strings, changed on output only). */
add_filter( 'gettext', function ( $t, $text, $domain ) {
	if ( is_admin() || 'geodirectory' !== $domain ) {
		return $t;
	}
	$map = array( 'Leave a Review.' => 'Leave a review', 'Leave a Reply' => 'Leave a reply', 'Post Review' => 'Post review', 'Leave a Review' => 'Leave a review' );
	return $map[ $text ] ?? $t;
}, 10, 3 );

/** 0.3.71: legal and other pages can use the TBC tokens; they update from the brand block. */
add_filter( 'the_content', function ( $c ) {
	return function_exists( 'dirs_brand_tokens' ) ? dirs_brand_tokens( $c ) : $c;
}, 12 );
