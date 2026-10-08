<?php
/**
 * Site icon: assets/img/logo.svg (a neutral placeholder; replace it with your own square logo).
 * Optional PNGs in assets/icons/ (icon-192.png, apple-touch-icon.png) are used when present.
 * The web app manifest is served by WordPress at /?dirs_manifest=1 from directory-config.php (name, short_name, theme_color).
 * These tags replace WordPress's resized site icon tags on the front end.
 */
defined( 'ABSPATH' ) || exit;

function dirs_icon_tags() {
	$v = '?v=' . DIRS_VER;
	printf( '<link rel="icon" type="image/svg+xml" href="%s">' . "\n", esc_url( DIRS_URI . '/assets/img/logo.svg' . $v ) );
	if ( is_readable( DIRS_DIR . '/assets/icons/icon-192.png' ) ) {
		printf( '<link rel="icon" type="image/png" sizes="192x192" href="%s">' . "\n", esc_url( DIRS_URI . '/assets/icons/icon-192.png' . $v ) );
	}
	if ( is_readable( DIRS_DIR . '/assets/icons/apple-touch-icon.png' ) ) {
		printf( '<link rel="apple-touch-icon" sizes="180x180" href="%s">' . "\n", esc_url( DIRS_URI . '/assets/icons/apple-touch-icon.png' . $v ) );
	}
	printf( '<link rel="manifest" href="%s">' . "\n", esc_url( add_query_arg( 'dirs_manifest', '1', home_url( '/' ) ) ) );
	printf( '<meta name="theme-color" content="%s">' . "\n", esc_attr( (string) dirs_cfg( 'site.theme_color', '#2f7a4a' ) ) );
}
add_action( 'init', function () {
	remove_action( 'wp_head', 'wp_site_icon', 99 );
	if ( isset( $_GET['dirs_manifest'] ) ) { // phpcs:ignore
		$icons = array( array( 'src' => DIRS_URI . '/assets/img/logo.svg', 'sizes' => 'any', 'type' => 'image/svg+xml' ) );
		if ( is_readable( DIRS_DIR . '/assets/icons/icon-192.png' ) ) {
			$icons[] = array( 'src' => DIRS_URI . '/assets/icons/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png' );
		}
		header( 'Content-Type: application/manifest+json; charset=utf-8' );
		header( 'Cache-Control: public, max-age=86400' );
		echo wp_json_encode( array(
			'name'             => dirs_site_name(),
			'short_name'       => (string) dirs_cfg( 'site.short_name', dirs_site_name() ),
			'start_url'        => '/',
			'display'          => 'browser',
			'background_color' => '#ffffff',
			'theme_color'      => (string) dirs_cfg( 'site.theme_color', '#2f7a4a' ),
			'icons'            => $icons,
		), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		exit;
	}
}, 1 );
add_action( 'wp_head', 'dirs_icon_tags', 99 );
