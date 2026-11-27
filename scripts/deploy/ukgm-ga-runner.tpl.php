<?php
/**
 * UK Golf Map — one-time Ask Golf Assist deploy runner ({{TAG}}).
 * Upload to the WordPress root with {{ZIP}} , SHA256SUMS.txt and ukgm-ga-config.php, then:
 *   /ukgm-ga-runner.php?t=TOKEN&step=check | backup | deploy | config | page | enable | cleanup
 * Deploys only the ukgm-golf-assist mu-plugin (no local helpers, no theme, no database import).
 * Adds GOLF_ASSIST_* constants to wp-config.php (ENABLED false on config, true on enable).
 * Creates /ask/ with [ukgm_golf_assist] and noindex. Deletes itself and uploads after cleanup or enable?cleanup=1.
 * Refuses after {{TTL_DAYS}} days or with a wrong token. Never prints the Golf Assist token.
 */
header( 'Content-Type: text/plain; charset=utf-8' );
header( 'X-Robots-Tag: noindex, nofollow' );
header( 'Cache-Control: no-store' );
define( 'UKGM_GA_RUNNER', true );
define( 'GOLF_RUNNER_SHA', '{{TOKEN_SHA}}' );
define( 'GOLF_RUNNER_ZIP', '{{ZIP}}' );
define( 'GOLF_RUNNER_ZIP_SHA', '{{ZIP_SHA}}' );
define( 'GOLF_RUNNER_PACKED', {{PACKED}} );
define( 'GOLF_RUNNER_TTL', {{TTL_DAYS}} * 86400 );
define( 'GOLF_RUNNER_PHP', 'ukgm-golf-assist.php' );
define( 'GOLF_RUNNER_DIR', 'ukgm-golf-assist' );

function ukgm_ga_runner_deny( $why, $code = 403 ) {
	http_response_code( $code );
	echo 'ERROR ' . $why . "\n";
	exit;
}
$t = isset( $_GET['t'] ) ? (string) $_GET['t'] : '';
if ( '' === $t || ! hash_equals( GOLF_RUNNER_SHA, hash( 'sha256', $t ) ) ) {
	ukgm_ga_runner_deny( 'forbidden' );
}
if ( time() > GOLF_RUNNER_PACKED + GOLF_RUNNER_TTL ) {
	ukgm_ga_runner_deny( 'expired' );
}
if ( ! is_readable( __DIR__ . '/wp-load.php' ) ) {
	ukgm_ga_runner_deny( 'wp-load.php not found', 500 );
}
require __DIR__ . '/wp-load.php';
header( 'Content-Type: text/plain; charset=utf-8' );

$step = isset( $_GET['step'] ) ? preg_replace( '/[^a-z]/', '', (string) $_GET['step'] ) : 'check';
$zip  = ABSPATH . GOLF_RUNNER_ZIP;
$mu   = WP_CONTENT_DIR . '/mu-plugins';

function ukgm_ga_runner_cleanup() {
	$out  = array();
	$files = array( 'ukgm-ga-runner.php', GOLF_RUNNER_ZIP, 'SHA256SUMS.txt', 'token.txt', 'ukgm-ga-config.php' );
	foreach ( $files as $f ) {
		$p = ABSPATH . $f;
		if ( is_file( $p ) ) {
			@unlink( $p );
			$out[] = $f . ( is_file( $p ) ? ' STILL PRESENT' : ' deleted' );
		}
	}
	return $out;
}

function ukgm_ga_runner_zip_ok( $zip ) {
	return is_readable( $zip ) && hash_equals( GOLF_RUNNER_ZIP_SHA, hash_file( 'sha256', $zip ) );
}

function ukgm_ga_runner_plugin_present() {
	return is_readable( WP_CONTENT_DIR . '/mu-plugins/' . GOLF_RUNNER_PHP )
		&& is_readable( WP_CONTENT_DIR . '/mu-plugins/' . GOLF_RUNNER_DIR . '/ukgm-golf-assist.js' )
		&& is_readable( WP_CONTENT_DIR . '/mu-plugins/' . GOLF_RUNNER_DIR . '/ukgm-golf-assist.css' );
}

function ukgm_ga_runner_backup_path() {
	$stamp = gmdate( 'Ymd-His' );
	$parent = dirname( untrailingslashit( ABSPATH ) );
	$candidates = array(
		$parent . '/ukgm-ga-wp-config-bak-' . $stamp,
		WP_CONTENT_DIR . '/upgrade/.ukgm-ga-wp-config-bak-' . $stamp,
	);
	foreach ( $candidates as $dest ) {
		$dir = dirname( $dest );
		if ( is_dir( $dir ) && is_writable( $dir ) ) {
			return $dest;
		}
	}
	return $candidates[1];
}

function ukgm_ga_runner_has_block( $src ) {
	return is_string( $src ) && strpos( $src, '/* BEGIN GOLF ASSIST */' ) !== false;
}

function ukgm_ga_runner_upsert_defines( $enabled ) {
	$cfg_path = ABSPATH . 'ukgm-ga-config.php';
	if ( ! is_readable( $cfg_path ) ) {
		ukgm_ga_runner_deny( 'ukgm-ga-config.php missing', 400 );
	}
	$cfg = include $cfg_path;
	if ( ! is_array( $cfg ) || empty( $cfg['url'] ) || empty( $cfg['token'] ) ) {
		ukgm_ga_runner_deny( 'ukgm-ga-config.php incomplete', 400 );
	}
	$url   = untrailingslashit( esc_url_raw( (string) $cfg['url'] ) );
	$token = (string) $cfg['token'];
	if ( $url === '' || $token === '' ) {
		ukgm_ga_runner_deny( 'ukgm-ga-config.php empty', 400 );
	}
	$wp = ABSPATH . 'wp-config.php';
	if ( ! is_readable( $wp ) || ! is_writable( $wp ) ) {
		ukgm_ga_runner_deny( 'wp-config.php not writable', 500 );
	}
	$src = (string) file_get_contents( $wp );
	$src = preg_replace( '/\n?\/\* BEGIN GOLF ASSIST \*\/.*?\/\* END GOLF ASSIST \*\/\n?/s', "\n", $src );
	$en    = $enabled ? 'true' : 'false';
	$url_e = var_export( $url, true );
	$tok_e = var_export( $token, true );
	$block = "/* BEGIN GOLF ASSIST */\ndefine( 'GOLF_ASSIST_ENABLED', {$en} );\ndefine( 'GOLF_ASSIST_URL', {$url_e} );\ndefine( 'GOLF_ASSIST_TOKEN', {$tok_e} );\n/* END GOLF ASSIST */\n";
	$needles = array( "/* That's all, stop editing!", "/* That's all, stop editing", "That's all, stop editing!" );
	$placed  = false;
	foreach ( $needles as $needle ) {
		if ( strpos( $src, $needle ) !== false ) {
			$src    = str_replace( $needle, $block . "\n" . $needle, $src );
			$placed = true;
			break;
		}
	}
	if ( ! $placed && preg_match( '/require(?:_once)?\s+ABSPATH\s*\.\s*[\'\"]wp-settings\.php[\'\"]\s*;/', $src ) ) {
		$src    = preg_replace( '/require(?:_once)?\s+ABSPATH\s*\.\s*[\'\"]wp-settings\.php[\'\"]\s*;/', $block . "\n$0", $src, 1 );
		$placed = true;
	}
	if ( ! $placed ) {
		$src .= "\n" . $block;
	}
	if ( false === file_put_contents( $wp, $src, LOCK_EX ) ) {
		ukgm_ga_runner_deny( 'could not write wp-config.php', 500 );
	}
	@chmod( $wp, 0600 );
	return $en;
}

if ( 'check' === $step ) {
	$ok   = ukgm_ga_runner_zip_ok( $zip );
	$cfg  = is_readable( ABSPATH . 'ukgm-ga-config.php' );
	$cur  = ukgm_ga_runner_plugin_present() ? 'present' : 'absent';
	$en   = defined( 'GOLF_ASSIST_ENABLED' ) ? ( GOLF_ASSIST_ENABLED ? 'true' : 'false' ) : 'unset';
	echo ( $ok && $cfg ? "CHECK OK\n" : "CHECK FAIL\n" )
		. 'zip ' . ( is_readable( $zip ) ? ( $ok ? 'sha256 ok' : 'HASH MISMATCH' ) : 'MISSING' ) . "\n"
		. 'config ' . ( $cfg ? 'present' : 'MISSING' ) . "\n"
		. 'mu-plugin ' . $cur . "\n"
		. 'GOLF_ASSIST_ENABLED ' . $en . "\n"
		. 'blog_public ' . get_option( 'blog_public' ) . "\n"
		. 'home ' . get_option( 'home' ) . "\n";
	exit;
}

if ( 'cleanup' === $step ) {
	echo "CLEANUP\n" . implode( "\n", ukgm_ga_runner_cleanup() ) . "\n";
	exit;
}

if ( 'backup' === $step ) {
	$src = ABSPATH . 'wp-config.php';
	if ( ! is_readable( $src ) ) {
		ukgm_ga_runner_deny( 'wp-config.php missing', 500 );
	}
	$dest = ukgm_ga_runner_backup_path();
	$dir  = dirname( $dest );
	if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
		ukgm_ga_runner_deny( 'backup dir not writable', 500 );
	}
	if ( ! copy( $src, $dest ) ) {
		ukgm_ga_runner_deny( 'backup copy failed', 500 );
	}
	@chmod( $dest, 0600 );
	$outside = ( strpos( $dest, ABSPATH ) !== 0 );
	echo "BACKUP OK\npath " . $dest . "\noutside_webroot " . ( $outside ? 'yes' : 'no' ) . "\nbytes " . filesize( $dest ) . "\n";
	exit;
}

if ( 'deploy' === $step ) {
	if ( ! class_exists( 'ZipArchive' ) ) {
		ukgm_ga_runner_deny( 'ziparchive missing', 500 );
	}
	if ( ! ukgm_ga_runner_zip_ok( $zip ) ) {
		ukgm_ga_runner_deny( 'zip missing or hash mismatch', 400 );
	}
	if ( ! is_dir( $mu ) && ! wp_mkdir_p( $mu ) ) {
		ukgm_ga_runner_deny( 'mu-plugins not writable', 500 );
	}
	$z = new ZipArchive();
	if ( true !== $z->open( $zip ) ) {
		ukgm_ga_runner_deny( 'zip open failed', 500 );
	}
	for ( $i = 0; $i < $z->numFiles; $i++ ) {
		$name = $z->getNameIndex( $i );
		if ( ! is_string( $name ) || $name === '' || strpos( $name, '..' ) !== false ) {
			$z->close();
			ukgm_ga_runner_deny( 'zip has a bad path', 400 );
		}
		if ( $name !== GOLF_RUNNER_PHP && 0 !== strpos( $name, GOLF_RUNNER_DIR . '/' ) ) {
			$z->close();
			ukgm_ga_runner_deny( 'zip has an unexpected path', 400 );
		}
	}
	if ( ! $z->extractTo( $mu ) ) {
		$z->close();
		ukgm_ga_runner_deny( 'extract failed', 500 );
	}
	$z->close();
	if ( ! ukgm_ga_runner_plugin_present() ) {
		ukgm_ga_runner_deny( 'files missing after extract', 500 );
	}
	if ( function_exists( 'dirs_flush_cache' ) ) {
		dirs_flush_cache();
	}
	wp_cache_flush();
	echo "DEPLOY OK\nmu-plugin present\n";
	exit;
}

if ( 'config' === $step ) {
	$en = ukgm_ga_runner_upsert_defines( false );
	echo "CONFIG OK\nGOLF_ASSIST_ENABLED {$en}\nconstants written (token not printed)\n";
	exit;
}

if ( 'page' === $step ) {
	$existing = get_page_by_path( 'ask' );
	$body     = '[ukgm_golf_assist]';
	if ( $existing instanceof WP_Post ) {
		$id = (int) $existing->ID;
		if ( ! has_shortcode( (string) $existing->post_content, 'ukgm_golf_assist' ) ) {
			$new = trim( (string) $existing->post_content . "\n\n" . $body );
			wp_update_post( array( 'ID' => $id, 'post_content' => $new, 'post_status' => 'publish' ) );
		} elseif ( 'publish' !== $existing->post_status ) {
			wp_update_post( array( 'ID' => $id, 'post_status' => 'publish' ) );
		}
		$action = 'updated';
	} else {
		$id = wp_insert_post(
			array(
				'post_title'   => 'Ask Golf Assist',
				'post_name'    => 'ask',
				'post_status'  => 'publish',
				'post_type'    => 'page',
				'post_content' => $body,
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			ukgm_ga_runner_deny( 'page create failed', 500 );
		}
		$action = 'created';
	}
	update_post_meta( (int) $id, '_ukgm_noindex', '1' );
	flush_rewrite_rules( false );
	$link = get_permalink( $id );
	echo "PAGE OK\naction {$action}\nid {$id}\nurl {$link}\nnoindex 1\n";
	exit;
}

if ( 'enable' === $step ) {
	$en = ukgm_ga_runner_upsert_defines( true );
	if ( function_exists( 'dirs_flush_cache' ) ) {
		dirs_flush_cache();
	}
	wp_cache_flush();
	echo "ENABLE OK\nGOLF_ASSIST_ENABLED {$en}\n";
	exit;
}

ukgm_ga_runner_deny( 'unknown step', 400 );
