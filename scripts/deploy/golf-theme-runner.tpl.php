<?php
/**
 * UK Golf Map theme-update runner ({{TAG}}), for LATER theme releases on the live site (not the first install).
 * Upload to the WordPress root with {{THEME_ZIP}} and SHA256SUMS.txt, then:
 *   /golf-theme-runner.php?t=TOKEN&step=check | deploy | cleanup
 * Theme code only: never imports or replaces the database. Keeps the old theme as dir-starter-child-bak-<stamp>.
 * Deletes itself, the zip and SHA256SUMS.txt after deploy or cleanup. Refuses after {{TTL_DAYS}} days or with a wrong token.
 */
header( 'Content-Type: text/plain; charset=utf-8' );
header( 'X-Robots-Tag: noindex, nofollow' );
header( 'Cache-Control: no-store' );
define( 'GOLF_RUNNER_SHA', '{{TOKEN_SHA}}' );
define( 'GOLF_RUNNER_NEW', '{{THEME_VERSION}}' );
define( 'GOLF_RUNNER_ZIP', '{{THEME_ZIP}}' );
define( 'GOLF_RUNNER_ZIP_SHA', '{{THEME_ZIP_SHA}}' );
define( 'GOLF_RUNNER_SLUG', 'dir-starter-child' );
define( 'GOLF_RUNNER_PACKED', {{PACKED}} );
define( 'GOLF_RUNNER_TTL', {{TTL_DAYS}} * 86400 );

function golf_runner_deny( $why, $code = 403 ) {
	http_response_code( $code );
	echo 'ERROR ' . $why . "\n";
	exit;
}
$t = isset( $_GET['t'] ) ? (string) $_GET['t'] : '';
if ( '' === $t || ! hash_equals( GOLF_RUNNER_SHA, hash( 'sha256', $t ) ) ) {
	golf_runner_deny( 'forbidden' );
}
if ( time() > GOLF_RUNNER_PACKED + GOLF_RUNNER_TTL ) {
	golf_runner_deny( 'expired' );
}
if ( ! is_readable( __DIR__ . '/wp-load.php' ) ) {
	golf_runner_deny( 'wp-load.php not found', 500 );
}
require __DIR__ . '/wp-load.php';
header( 'Content-Type: text/plain; charset=utf-8' );

$step  = isset( $_GET['step'] ) ? preg_replace( '/[^a-z]/', '', (string) $_GET['step'] ) : 'check';
$theme = WP_CONTENT_DIR . '/themes/' . GOLF_RUNNER_SLUG;
$zip   = ABSPATH . GOLF_RUNNER_ZIP;

function golf_runner_version() {
	$css = WP_CONTENT_DIR . '/themes/' . GOLF_RUNNER_SLUG . '/style.css';
	return ( is_readable( $css ) && preg_match( '/^Version:\s*(.+)$/mi', (string) file_get_contents( $css ), $m ) ) ? trim( $m[1] ) : '';
}
function golf_runner_cleanup() {
	$out = array();
	foreach ( array( 'golf-theme-runner.php', GOLF_RUNNER_ZIP, 'SHA256SUMS.txt', 'token.txt' ) as $f ) {
		$p = ABSPATH . $f;
		if ( is_file( $p ) ) {
			@unlink( $p );
			$out[] = $f . ( is_file( $p ) ? ' STILL PRESENT' : ' deleted' );
		}
	}
	return $out;
}

if ( 'check' === $step ) {
	$ok  = is_readable( $zip ) && hash_equals( GOLF_RUNNER_ZIP_SHA, hash_file( 'sha256', $zip ) );
	$cur = golf_runner_version();
	echo ( $ok ? "CHECK OK\n" : "CHECK FAIL\n" ) . 'packed theme ' . GOLF_RUNNER_NEW . "\nlive theme " . ( '' !== $cur ? $cur : '(none)' )
		. "\nzip " . ( is_readable( $zip ) ? ( $ok ? 'sha256 ok' : 'HASH MISMATCH' ) : 'MISSING' ) . "\nblog_public " . get_option( 'blog_public' ) . "\n";
	exit;
}
if ( 'cleanup' === $step ) {
	echo "CLEANUP\n" . implode( "\n", golf_runner_cleanup() ) . "\n";
	exit;
}
if ( 'deploy' === $step ) {
	if ( ! class_exists( 'ZipArchive' ) ) {
		golf_runner_deny( 'ziparchive missing', 500 );
	}
	if ( ! is_readable( $zip ) || ! hash_equals( GOLF_RUNNER_ZIP_SHA, hash_file( 'sha256', $zip ) ) ) {
		golf_runner_deny( 'zip missing or hash mismatch', 400 );
	}
	$bak = $theme . '-bak-' . gmdate( 'Ymd-His' );
	if ( is_dir( $theme ) && ! rename( $theme, $bak ) ) {
		golf_runner_deny( 'could not back up the current theme', 500 );
	}
	$z = new ZipArchive();
	if ( true !== $z->open( $zip ) || ! $z->extractTo( WP_CONTENT_DIR . '/themes/' ) ) {
		if ( is_dir( $bak ) && ! is_dir( $theme ) ) {
			rename( $bak, $theme );
		}
		golf_runner_deny( 'extract failed, old theme restored', 500 );
	}
	$z->close();
	$now = golf_runner_version();
	if ( GOLF_RUNNER_NEW !== $now ) {
		echo "DEPLOY FAIL version is $now, expected " . GOLF_RUNNER_NEW . "\nbackup " . basename( $bak ) . "\n";
		exit;
	}
	if ( function_exists( 'dirs_flush_cache' ) ) {
		dirs_flush_cache();
	}
	wp_cache_flush();
	echo 'DEPLOY OK ' . GOLF_RUNNER_NEW . "\nbackup " . basename( $bak ) . "\n" . implode( "\n", golf_runner_cleanup() ) . "\n";
	exit;
}
golf_runner_deny( 'unknown step', 400 );
