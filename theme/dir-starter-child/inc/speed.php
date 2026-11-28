<?php
/**
 * SPEED pass (theme 1.5.53). Front end only; wp-admin and the block editor are untouched.
 *
 * - dirs_asset(): the theme's own CSS/JS are served as .min copies (built by scripts/build-assets.sh) when the .min file
 *   exists and is not older than its source; otherwise, or with SCRIPT_DEBUG on, the readable source file is used.
 * - "Lean" pages (dirs_lean_js(): home, listings/search, county/town hubs, club hubs, compare, saved, report a change,
 *   sign in, register, 404) are fully rendered by this theme and its own vanilla JS, so they no longer load
 *   jQuery, the Bootstrap bundle (+ AyeCode UI's 28 KB inline helpers), geodirectory.min.js, geodir-map.min.js or the
 *   GeoDirectory / Location Manager footer location scripts (~35 KB of inline JS). Nothing on those pages uses them.
 * - Venue pages keep jQuery + geodirectory.min.js (the review form's star rating and its "select a rating" check need
 *   them) but load them in the footer instead of blocking the first paint, and drop the Bootstrap bundle, geodir-map.min.js
 *   (the venue map is the theme's own lazy Leaflet map) and the location scripts.
 * - Lean pages and venue pages use assets/css/aui-lean.css (the part of AyeCode UI's 458 KB Bootstrap stylesheet those
 *   pages use; scripts/speed/build-aui-lean.js) instead of the full file. Every other page keeps the full stylesheet.
 * - BlockStrap's block-editor.css is not loaded on the front end (its one front-end rule is copied into dirs.css), and
 *   BlockStrap's 2.7 KB style.css is printed inline instead of being a separate render-blocking request.
 * Override per page with the 'dirs_lean_js' / 'dirs_lean_css' filters (return false to get the plugin defaults back).
 */
defined( 'ABSPATH' ) || exit;

/** [url, version] for a theme asset, preferring its .min copy. $rel like 'assets/js/dirs.js'. */
function dirs_asset( $rel ) {
	$src = DIRS_DIR . '/' . ltrim( $rel, '/' );
	$min = preg_replace( '/\.(js|css)$/', '.min.$1', $src );
	$use = $src;
	if ( ! ( defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ) && $min !== $src && is_readable( $min ) && ( ! is_readable( $src ) || filemtime( $min ) >= filemtime( $src ) ) ) {
		$use = $min;
	}
	return array( DIRS_URI . '/' . substr( $use, strlen( DIRS_DIR ) + 1 ), is_readable( $use ) ? (string) filemtime( $use ) : DIRS_VER );
}
/** wp_enqueue_script() for a theme JS file via dirs_asset(). */
function dirs_enqueue_js( $handle, $rel, $deps = array(), $args = array( 'strategy' => 'defer', 'in_footer' => true ) ) {
	list( $u, $v ) = dirs_asset( $rel );
	wp_enqueue_script( $handle, $u, $deps, $v, $args );
}

function dirs_lean_js() {
	static $lean = null;
	if ( null !== $lean ) {
		return $lean;
	}
	if ( is_admin() || wp_doing_ajax() || is_customize_preview() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
		return $lean = false;
	}
	$lean = is_front_page() || is_404()
		|| ( function_exists( 'dirs_is_listing' ) && dirs_is_listing() )
		|| ( function_exists( 'dirs_is_location_hub' ) && dirs_is_location_hub() )
		|| get_query_var( 'dirs_club' )
		|| get_query_var( 'dirs_guide' ) // 0.3.55: guide pages use the same cards (review: they loaded full AUI + jQuery, perf 94)
		|| is_page( array( 'saved', 'compare', 'report-a-change', 'sign-in', 'register', 'suggest-a-course', 'claim-listing', 'club-badge' ) )
		|| is_page( array( 'privacy-policy', 'cookie-policy', 'contact', 'about', 'terms-and-conditions', 'how-we-check' ) ); // 0.4.11: plain text pages (FSR legal drafts loaded full AUI + jQuery, perf 94)
	return $lean = (bool) apply_filters( 'dirs_lean_js', $lean );
}
function dirs_lean_css() {
	if ( is_admin() ) {
		return false;
	}
	return (bool) apply_filters( 'dirs_lean_css', dirs_lean_js() || is_singular( 'gd_place' ) );
}

add_action( 'wp_enqueue_scripts', function () {
	$styles = wp_styles();
	// BlockStrap: editor-only stylesheet off the front end; small theme stylesheet printed inline (wp_maybe_inline_styles).
	wp_dequeue_style( 'blockstrap-style-admin' );
	$bs = get_template_directory() . '/assets/css/style.css';
	if ( isset( $styles->registered['blockstrap-style'] ) && is_readable( $bs ) && filesize( $bs ) < 8000 ) {
		wp_style_add_data( 'blockstrap-style', 'path', $bs );
	}
	// AyeCode UI: lean Bootstrap subset on the theme's own pages (inline colour rules stay attached to the handle).
	if ( dirs_lean_css() && isset( $styles->registered['ayecode-ui'] ) && is_readable( DIRS_DIR . '/assets/css/aui-lean.css' ) ) {
		list( $u, $v )                          = dirs_asset( 'assets/css/aui-lean.css' );
		$styles->registered['ayecode-ui']->src = $u;
		$styles->registered['ayecode-ui']->ver = $v;
	}
	// 0.3.75: WordPress's block-library common.css (a few hundred bytes of block helpers) is one more render-blocking
	// request on every page; on the theme's own pages it is printed inline instead. If the file is missing from the
	// install (the local test stack has no wp-includes/css/dist), it is dropped rather than requested as a 404.
	if ( dirs_lean_css() && isset( $styles->registered['wp-block-library'] ) ) {
		$src = (string) $styles->registered['wp-block-library']->src;
		$abs = ABSPATH . ltrim( (string) preg_replace( '#^https?://[^/]+#', '', $src ), '/' );
		if ( '' !== $src && 0 === strpos( $src, '/wp-includes/' ) ) {
			$abs = ABSPATH . ltrim( $src, '/' );
		}
		if ( is_readable( $abs ) && filesize( $abs ) < 8000 ) {
			wp_style_add_data( 'wp-block-library', 'path', $abs );
		} else {
			wp_dequeue_style( 'wp-block-library' );
		}
	}
	$scripts = wp_scripts();
	// 0.3.39: reviews/comments are off on this site, so WordPress's threaded-reply helper has nothing to do.
	if ( ! is_singular() || ! comments_open() ) {
		wp_dequeue_script( 'comment-reply' );
	}
	if ( dirs_lean_js() ) {
		foreach ( array( 'geodir-map', 'geodir', 'bootstrap-js-bundle', 'jquery' ) as $h ) {
			wp_dequeue_script( $h );
		}
	} elseif ( is_singular( 'gd_place' ) ) {
		wp_dequeue_script( 'geodir-map' );
		wp_dequeue_script( 'bootstrap-js-bundle' ); // + AUI's inline helpers: nothing on a venue page uses Bootstrap's JS (no modals, dropdowns, tooltips or carousels)
		foreach ( array( 'jquery-core', 'jquery', 'geodir' ) as $h ) {
			if ( isset( $scripts->registered[ $h ] ) ) {
				$scripts->add_data( $h, 'group', 1 ); // footer: no longer render-blocking
			}
		}
	}
}, 9999 );

// GeoDirectory's legacy location helpers and Location Manager's location-switcher script (both inline, both jQuery,
// ~31 KB) are printed on every page but only serve GeoDirectory's own maps/search widgets, which these pages don't use.
add_action( 'wp', function () {
	if ( ! ( dirs_lean_js() || is_singular( 'gd_place' ) ) ) {
		return;
	}
	remove_action( 'wp_footer', array( 'GeoDir_Frontend_Scripts', 'js_location_functions' ) );
	remove_action( 'wp_footer', 'geodir_location_autocomplete_script' );
}, 99 );
