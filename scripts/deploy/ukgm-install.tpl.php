<?php
/**
 * UK Golf Map - ONE-TIME first installer ({{TAG}}). For an EMPTY web space (IONOS Web Hosting Plus, no SSH).
 *
 * Upload to the web root (the folder the domain points at), next to:
 *   {{SITE_ZIP}}  {{SQL_GZ}}  SHA256SUMS.txt  ukgm-install-config.php (filled in from ukgm-install-config.sample.php)
 * Then open, in order (TOKEN = the value in the local token file; never paste it in chat, git or screenshots):
 *   /ukgm-install.php?t=TOKEN&step=check      PHP, extensions, file hashes, config, DB login, DB empty
 *   /ukgm-install.php?t=TOKEN&step=extract    unzip WordPress core + plugins + themes + mu-plugins into this folder
 *   /ukgm-install.php?t=TOKEN&step=config     write wp-config.php (DB login, fresh salts, hardening); deletes ukgm-install-config.php
 *   /ukgm-install.php?t=TOKEN&step=import     import the slim database (refuses if WordPress tables already exist)
 *   /ukgm-install.php?t=TOKEN&step=replace    replace __GOLF_SITE_HOST__ with the configured host (serialised-safe)
 *                                             (&host=NEW to override; &from=OLDHOST&host=NEW to move from a temporary host)
 *   /ukgm-install.php?t=TOKEN&step=admin      set the admin e-mail and a fresh random password (shown ONCE: save it in the vault)
 *   /ukgm-install.php?t=TOKEN&step=finish     keep noindex (blog_public=0), flush caches, then DELETE this runner and every upload
 *   /ukgm-install.php?t=TOKEN&step=cleanup    abort at any point: delete this runner, the config file and the uploads
 * Every step is safe to re-run except import (which refuses once tables exist unless &overwrite=1).
 * The runner refuses after {{TTL_DAYS}} days from packing, or with a wrong token. It never sends anything anywhere.
 */
error_reporting( E_ALL & ~E_DEPRECATED & ~E_NOTICE );
ini_set( 'display_errors', '0' );
@set_time_limit( 600 );
header( 'Content-Type: text/plain; charset=utf-8' );
header( 'X-Robots-Tag: noindex, nofollow' );
header( 'Cache-Control: no-store' );

define( 'UKGM_TAG', '{{TAG}}' );
define( 'UKGM_TOKEN_SHA', '{{TOKEN_SHA}}' );
define( 'UKGM_PACKED', {{PACKED}} );
define( 'UKGM_TTL', {{TTL_DAYS}} * 86400 );
define( 'UKGM_SITE_ZIP', '{{SITE_ZIP}}' );
define( 'UKGM_SQL_GZ', '{{SQL_GZ}}' );
define( 'UKGM_PLACEHOLDER', '__GOLF_SITE_HOST__' );
define( 'UKGM_PREFIX', 'wp_' );
define( 'UKGM_DIR', __DIR__ );

function ukgm_out( $ok, $lines ) {
	echo ( $ok ? 'OK' : 'FAIL' ) . ' ' . UKGM_TAG . "\n" . implode( "\n", (array) $lines ) . "\n";
	exit;
}
function ukgm_deny( $why, $code = 403 ) {
	http_response_code( $code );
	echo 'ERROR ' . $why . "\n";
	exit;
}
$t = isset( $_GET['t'] ) ? (string) $_GET['t'] : '';
if ( '' === $t || ! hash_equals( UKGM_TOKEN_SHA, hash( 'sha256', $t ) ) ) {
	ukgm_deny( 'forbidden' );
}
if ( time() > UKGM_PACKED + UKGM_TTL ) {
	ukgm_deny( 'expired: build a fresh package and token' );
}
$step = isset( $_GET['step'] ) ? preg_replace( '/[^a-z]/', '', (string) $_GET['step'] ) : 'check';

/* pinned sha256 of the uploads (also listed in SHA256SUMS.txt) */
function ukgm_pins() {
	return array(
{{PINS}}
	);
}
function ukgm_cfg() {
	$f = UKGM_DIR . '/ukgm-install-config.php';
	if ( ! is_readable( $f ) ) {
		return null;
	}
	$c = include $f;
	return is_array( $c ) ? $c : null;
}
function ukgm_host_ok( $h ) {
	return (bool) preg_match( '/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+$/', (string) $h );
}
/** DB login: from the install config before step config, from wp-config.php after. */
function ukgm_db_creds() {
	$c = ukgm_cfg();
	if ( $c ) {
		return array( $c['db_host'] ?? '', $c['db_user'] ?? '', $c['db_password'] ?? '', $c['db_name'] ?? '' );
	}
	$w = UKGM_DIR . '/wp-config.php';
	if ( is_readable( $w ) ) {
		$s = file_get_contents( $w );
		$v = array();
		foreach ( array( 'DB_HOST', 'DB_USER', 'DB_PASSWORD', 'DB_NAME' ) as $k ) {
			$v[ $k ] = preg_match( "/define\(\s*'" . $k . "',\s*'((?:[^'\\\\]|\\\\.)*)'\s*\)/", $s, $m ) ? stripcslashes( $m[1] ) : '';
		}
		return array( $v['DB_HOST'], $v['DB_USER'], $v['DB_PASSWORD'], $v['DB_NAME'] );
	}
	return null;
}
function ukgm_db() {
	$c = ukgm_db_creds();
	if ( ! $c || '' === $c[0] || '' === $c[3] ) {
		return null;
	}
	mysqli_report( MYSQLI_REPORT_OFF );
	$host = $c[0];
	$port = null;
	$sock = null;
	if ( preg_match( '/^(.+):(\d+)$/', $host, $m ) ) {
		$host = $m[1];
		$port = (int) $m[2];
	} elseif ( preg_match( '/^(.*):(\/.+)$/', $host, $m ) ) {
		$host = '' === $m[1] ? 'localhost' : $m[1];
		$sock = $m[2];
	}
	$db = @mysqli_connect( $host, $c[1], $c[2], $c[3], $port, $sock );
	if ( ! $db ) {
		return null;
	}
	mysqli_set_charset( $db, 'utf8mb4' );
	return $db;
}
function ukgm_tables( $db ) {
	$out = array();
	$r   = mysqli_query( $db, "SHOW TABLES LIKE '" . UKGM_PREFIX . "%'" );
	while ( $r && ( $row = mysqli_fetch_row( $r ) ) ) {
		$out[] = $row[0];
	}
	return $out;
}
function ukgm_upload_files() {
	return array( 'ukgm-install.php', 'ukgm-install-config.php', 'ukgm-install-config.sample.php', UKGM_SITE_ZIP, UKGM_SQL_GZ, 'SHA256SUMS.txt', 'token.txt', 'golf-theme-runner.php' );
}
function ukgm_delete_uploads() {
	$out = array();
	foreach ( ukgm_upload_files() as $f ) {
		$p = UKGM_DIR . '/' . $f;
		if ( is_file( $p ) ) {
			@unlink( $p );
			$out[] = $f . ( is_file( $p ) ? ' STILL PRESENT - delete it by SFTP' : ' deleted' );
		}
	}
	return $out;
}

/* serialised-safe replace (same idea as wp search-replace): unserialise, replace in every string, serialise again */
function ukgm_is_serialized( $s ) {
	$s = trim( $s );
	if ( 'N;' === $s ) {
		return true;
	}
	return (bool) preg_match( '/^([adObis]):/', $s ) && ( 'b:0;' === $s || false !== @unserialize( $s, array( 'allowed_classes' => false ) ) );
}
function ukgm_rep( $from, $to, $data, &$objects ) {
	if ( is_string( $data ) ) {
		if ( false !== strpos( $data, $from ) && ukgm_is_serialized( $data ) ) {
			$u = @unserialize( $data, array( 'allowed_classes' => false ) );
			$r = ukgm_rep( $from, $to, $u, $objects );
			return serialize( $r );
		}
		return str_replace( $from, $to, $data );
	}
	if ( is_array( $data ) ) {
		$o = array();
		foreach ( $data as $k => $v ) {
			$o[ is_string( $k ) ? str_replace( $from, $to, $k ) : $k ] = ukgm_rep( $from, $to, $v, $objects );
		}
		return $o;
	}
	if ( is_object( $data ) ) {
		// Classes are not loaded here, so objects are left as they are and counted; the step then fails if any
		// placeholder is left (the slim export was checked to have none inside serialised objects).
		if ( false !== strpos( serialize( $data ), $from ) ) {
			++$objects;
		}
		return $data;
	}
	return $data;
}

/* ------------------------------------------------------------------ steps */
if ( 'check' === $step ) {
	$ok = true;
	$L  = array( 'packed ' . gmdate( 'Y-m-d H:i', UKGM_PACKED ) . ' UTC, expires ' . gmdate( 'Y-m-d H:i', UKGM_PACKED + UKGM_TTL ) . ' UTC' );
	$L[] = 'php ' . PHP_VERSION . ( version_compare( PHP_VERSION, '8.1', '>=' ) ? ' ok' : ' TOO OLD (need 8.1+, 8.3 tested)' );
	if ( version_compare( PHP_VERSION, '8.1', '<' ) ) {
		$ok = false;
	}
	foreach ( array( 'mysqli', 'zip', 'zlib', 'json', 'mbstring', 'openssl', 'curl', 'gd' ) as $e ) {
		$have = extension_loaded( $e );
		$L[] = 'ext ' . $e . ( $have ? ' ok' : ' MISSING' );
		if ( ! $have && in_array( $e, array( 'mysqli', 'zip', 'zlib', 'json' ), true ) ) {
			$ok = false;
		}
	}
	$L[] = 'web root writable ' . ( is_writable( UKGM_DIR ) ? 'yes' : 'NO' );
	$ok  = $ok && is_writable( UKGM_DIR );
	$L[] = 'https ' . ( ( ! empty( $_SERVER['HTTPS'] ) && 'off' !== $_SERVER['HTTPS'] ) || ( $_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '' ) === 'https' ? 'yes' : 'NO (turn on the SSL certificate before going further)' );
	foreach ( ukgm_pins() as $f => $sha ) {
		$p = UKGM_DIR . '/' . $f;
		if ( ! is_file( $p ) ) {
			$L[] = 'MISSING ' . $f;
			if ( UKGM_SITE_ZIP === $f && is_dir( UKGM_DIR . '/wp-includes' ) ) {
				$L[count( $L ) - 1] .= ' (already extracted?)';
				continue;
			}
			if ( UKGM_SQL_GZ === $f && ( $db0 = ukgm_db() ) && ukgm_tables( $db0 ) ) {
				$L[count( $L ) - 1] .= ' (already imported?)';
				continue;
			}
			$ok = false;
		} elseif ( ! hash_equals( $sha, hash_file( 'sha256', $p ) ) ) {
			$L[] = 'HASH MISMATCH ' . $f . ' (re-upload it in binary mode)';
			$ok  = false;
		} else {
			$L[] = 'sha256 ok ' . $f;
		}
	}
	$c = ukgm_cfg();
	if ( $c ) {
		$L[] = 'install config present; host ' . ( ukgm_host_ok( $c['host'] ?? '' ) ? $c['host'] : 'INVALID' );
		$L[] = 'admin email ' . ( filter_var( $c['admin_email'] ?? '', FILTER_VALIDATE_EMAIL ) ? 'ok' : 'INVALID' );
		$ok  = $ok && ukgm_host_ok( $c['host'] ?? '' ) && filter_var( $c['admin_email'] ?? '', FILTER_VALIDATE_EMAIL );
	} else {
		$L[] = is_file( UKGM_DIR . '/wp-config.php' ) ? 'install config gone, wp-config.php present (config step done)' : 'MISSING ukgm-install-config.php';
		$ok  = $ok && is_file( UKGM_DIR . '/wp-config.php' );
	}
	$db = ukgm_db();
	if ( $db ) {
		$tb  = ukgm_tables( $db );
		$L[] = 'db login ok; server ' . mysqli_get_server_info( $db ) . '; ' . count( $tb ) . ' ' . UKGM_PREFIX . ' tables';
	} else {
		$L[] = 'DB LOGIN FAILED (check db_host / db_user / db_password / db_name from the IONOS database page)';
		$ok  = false;
	}
	ukgm_out( $ok, $L );
}

if ( 'extract' === $step ) {
	$zip = UKGM_DIR . '/' . UKGM_SITE_ZIP;
	if ( is_dir( UKGM_DIR . '/wp-includes' ) && empty( $_GET['overwrite'] ) ) {
		ukgm_out( false, array( 'wp-includes already exists: refusing to overwrite (add &overwrite=1 only if this is a failed earlier extract)' ) );
	}
	if ( ! is_file( $zip ) || ! hash_equals( ukgm_pins()[ UKGM_SITE_ZIP ], hash_file( 'sha256', $zip ) ) ) {
		ukgm_out( false, array( 'site zip missing or hash mismatch' ) );
	}
	$z = new ZipArchive();
	if ( true !== $z->open( $zip ) ) {
		ukgm_out( false, array( 'cannot open zip' ) );
	}
	$n = $z->numFiles;
	if ( ! $z->extractTo( UKGM_DIR ) ) {
		$z->close();
		ukgm_out( false, array( 'extract failed (disk quota? permissions?)' ) );
	}
	$z->close();
	@unlink( $zip );
	ukgm_out( is_file( UKGM_DIR . '/wp-includes/version.php' ), array( "extracted $n entries", 'site zip deleted', 'next: step=config' ) );
}

if ( 'config' === $step ) {
	$c = ukgm_cfg();
	if ( ! $c ) {
		ukgm_out( is_file( UKGM_DIR . '/wp-config.php' ), array( 'no install config; wp-config.php ' . ( is_file( UKGM_DIR . '/wp-config.php' ) ? 'already written' : 'MISSING' ) ) );
	}
	if ( ! ukgm_db() ) {
		ukgm_out( false, array( 'DB login failed: fix ukgm-install-config.php and re-upload it' ) );
	}
	if ( ! ukgm_host_ok( $c['host'] ?? '' ) ) {
		ukgm_out( false, array( 'host invalid (host only, e.g. ukgolfmap.co.uk, no https://)' ) );
	}
	$q    = function ( $v ) { return "'" . addcslashes( (string) $v, "'\\" ) . "'"; };
	$salt = '';
	foreach ( array( 'AUTH_KEY', 'SECURE_AUTH_KEY', 'LOGGED_IN_KEY', 'NONCE_KEY', 'AUTH_SALT', 'SECURE_AUTH_SALT', 'LOGGED_IN_SALT', 'NONCE_SALT' ) as $k ) {
		$salt .= "define( '$k', " . $q( rtrim( strtr( base64_encode( random_bytes( 48 ) ), '+/', '-_' ), '=' ) ) . " );\n";
	}
	$cfg = "<?php\n// UK Golf Map live wp-config.php, written by ukgm-install.php " . UKGM_TAG . ' on ' . gmdate( 'Y-m-d H:i' ) . " UTC.\n"
		. "// Contains the database password: never commit, copy into chat or screenshot this file.\n"
		. "define( 'DB_NAME', " . $q( $c['db_name'] ) . " );\n"
		. "define( 'DB_USER', " . $q( $c['db_user'] ) . " );\n"
		. "define( 'DB_PASSWORD', " . $q( $c['db_password'] ) . " );\n"
		. "define( 'DB_HOST', " . $q( $c['db_host'] ) . " );\n"
		. "define( 'DB_CHARSET', 'utf8mb4' );\ndefine( 'DB_COLLATE', '' );\n"
		. $salt
		. "\$table_prefix = '" . UKGM_PREFIX . "';\n"
		. "define( 'WP_ENVIRONMENT_TYPE', 'production' );\n"
		. "define( 'WP_DEBUG', false );\ndefine( 'WP_DEBUG_DISPLAY', false );\n"
		. "define( 'FORCE_SSL_ADMIN', true );\ndefine( 'DISALLOW_FILE_EDIT', true );\n"
		. "define( 'WP_POST_REVISIONS', 10 );\ndefine( 'AUTOMATIC_UPDATER_DISABLED', false );\ndefine( 'WP_AUTO_UPDATE_CORE', 'minor' );\n"
		. "// Optional, add later (never in git): DIRS_STADIA_KEY, DIRS_REPORT_EMAIL, GOLF_GD_LICENCE_KEY\n"
		. "if ( ! defined( 'ABSPATH' ) ) {\n\tdefine( 'ABSPATH', __DIR__ . '/' );\n}\nrequire_once ABSPATH . 'wp-settings.php';\n";
	if ( false === file_put_contents( UKGM_DIR . '/wp-config.php', $cfg, LOCK_EX ) ) {
		ukgm_out( false, array( 'could not write wp-config.php' ) );
	}
	@chmod( UKGM_DIR . '/wp-config.php', 0600 );
	// keep host + admin e-mail (not secret) for the later steps, then delete the file holding the DB password
	file_put_contents( UKGM_DIR . '/.ukgm-install-state.php', '<?php return ' . var_export( array( 'host' => $c['host'], 'admin_email' => $c['admin_email'] ), true ) . ';' );
	@unlink( UKGM_DIR . '/ukgm-install-config.php' );
	ukgm_out( true, array( 'wp-config.php written (fresh salts, production, FORCE_SSL_ADMIN, DISALLOW_FILE_EDIT)', 'ukgm-install-config.php ' . ( is_file( UKGM_DIR . '/ukgm-install-config.php' ) ? 'STILL PRESENT - delete by SFTP' : 'deleted' ), 'next: step=import' ) );
}
function ukgm_state() {
	$f = UKGM_DIR . '/.ukgm-install-state.php';
	$s = is_readable( $f ) ? include $f : null;
	return is_array( $s ) ? $s : ( ukgm_cfg() ?: array() );
}

if ( 'import' === $step ) {
	$db = ukgm_db();
	if ( ! $db ) {
		ukgm_out( false, array( 'DB login failed' ) );
	}
	if ( ukgm_tables( $db ) && empty( $_GET['overwrite'] ) ) {
		ukgm_out( false, array( 'WordPress tables already exist in this database: refusing (add &overwrite=1 only for a failed earlier import on this NEW site)' ) );
	}
	$gz = UKGM_DIR . '/' . UKGM_SQL_GZ;
	if ( ! is_file( $gz ) || ! hash_equals( ukgm_pins()[ UKGM_SQL_GZ ], hash_file( 'sha256', $gz ) ) ) {
		ukgm_out( false, array( 'SQL file missing or hash mismatch' ) );
	}
	$fh  = gzopen( $gz, 'rb' );
	$buf = '';
	$n   = 0;
	$err = array();
	mysqli_query( $db, 'SET FOREIGN_KEY_CHECKS=0' );
	mysqli_query( $db, "SET SQL_MODE='NO_AUTO_VALUE_ON_ZERO'" );
	while ( ! gzeof( $fh ) ) {
		$line = gzgets( $fh, 1 << 24 );
		if ( false === $line ) {
			break;
		}
		if ( '' === $buf && ( 0 === strpos( $line, '--' ) || '' === trim( $line ) || 0 === strpos( $line, '/*M!' ) ) ) {
			continue;
		}
		$buf .= $line;
		if ( ';' === substr( rtrim( $line ), -1 ) ) {
			if ( ! mysqli_query( $db, $buf ) ) {
				$err[] = substr( mysqli_error( $db ), 0, 200 );
				if ( count( $err ) > 5 ) {
					break;
				}
			}
			++$n;
			$buf = '';
		}
	}
	gzclose( $fh );
	$posts = 0;
	$r     = mysqli_query( $db, 'SELECT COUNT(*) FROM ' . UKGM_PREFIX . "posts WHERE post_type='gd_place' AND post_status='publish'" );
	if ( $r ) {
		$posts = (int) mysqli_fetch_row( $r )[0];
	}
	if ( ! $err ) {
		@unlink( $gz );
	}
	ukgm_out( ! $err && 92 === $posts, array_merge( array( "statements $n", "published courses $posts (expected 92)", $err ? 'SQL file kept for a retry' : 'SQL file deleted', 'next: step=replace' ), $err ) );
}

if ( 'replace' === $step ) {
	$st   = ukgm_state();
	$host = $st['host'] ?? '';
	if ( isset( $_GET['host'] ) ) {
		$host = strtolower( (string) $_GET['host'] );
	}
	if ( ! ukgm_host_ok( $host ) ) {
		ukgm_out( false, array( 'no valid host (set it in the install config, or add &host=ukgolfmap.co.uk)' ) );
	}
	$db = ukgm_db();
	if ( ! $db ) {
		ukgm_out( false, array( 'DB login failed' ) );
	}
	$from = UKGM_PLACEHOLDER;
	if ( isset( $_GET['from'] ) ) { // moving from a temporary host to the final one (placeholder already gone)
		$from = strtolower( (string) $_GET['from'] );
		if ( ! ukgm_host_ok( $from ) || $from === $host ) {
			ukgm_out( false, array( 'from must be the old host only, e.g. &from=s123.test-domain.example' ) );
		}
	}
	$cells = 0;
	$objects = 0;
	$per = array();
	foreach ( ukgm_tables( $db ) as $tb ) {
		$pk = array();
		$r  = mysqli_query( $db, "SHOW KEYS FROM `$tb` WHERE Key_name = 'PRIMARY'" );
		while ( $r && ( $k = mysqli_fetch_assoc( $r ) ) ) {
			$pk[] = $k['Column_name'];
		}
		if ( ! $pk ) {
			continue;
		}
		$cols = array();
		$r    = mysqli_query( $db, "SHOW COLUMNS FROM `$tb`" );
		while ( $r && ( $c = mysqli_fetch_assoc( $r ) ) ) {
			if ( preg_match( '/char|text|blob|json/i', $c['Type'] ) ) {
				$cols[] = $c['Field'];
			}
		}
		foreach ( $cols as $col ) {
			$sel = 'SELECT `' . implode( '`,`', $pk ) . "`, `$col` FROM `$tb` WHERE LOCATE('" . $from . "', `$col`) > 0";
			$r   = mysqli_query( $db, $sel );
			while ( $r && ( $row = mysqli_fetch_assoc( $r ) ) ) {
				$new = ukgm_rep( $from, $host, (string) $row[ $col ], $objects );
				if ( $new === $row[ $col ] ) {
					continue;
				}
				$where = array();
				foreach ( $pk as $p ) {
					$where[] = "`$p` = '" . mysqli_real_escape_string( $db, (string) $row[ $p ] ) . "'";
				}
				mysqli_query( $db, "UPDATE `$tb` SET `$col` = '" . mysqli_real_escape_string( $db, $new ) . "' WHERE " . implode( ' AND ', $where ) );
				++$cells;
				$per[ "$tb.$col" ] = ( $per[ "$tb.$col" ] ?? 0 ) + 1;
			}
		}
	}
	$left = 0;
	foreach ( ukgm_tables( $db ) as $tb ) {
		$r = mysqli_query( $db, "SHOW COLUMNS FROM `$tb`" );
		while ( $r && ( $c = mysqli_fetch_assoc( $r ) ) ) {
			if ( preg_match( '/char|text|blob|json/i', $c['Type'] ) ) {
				$q = mysqli_query( $db, "SELECT COUNT(*) FROM `$tb` WHERE LOCATE('" . $from . "', `{$c['Field']}`) > 0" );
				$left += $q ? (int) mysqli_fetch_row( $q )[0] : 0;
			}
		}
	}
	$hv = mysqli_fetch_row( mysqli_query( $db, 'SELECT option_value FROM ' . UKGM_PREFIX . "options WHERE option_name = 'home'" ) )[0] ?? '';
	$L  = array( "from $from", "host $host", "cells changed $cells (serialised objects left untouched: $objects)", "left ($from) $left", "home = $hv" );
	foreach ( $per as $k => $v ) {
		$L[] = "  $k: $v";
	}
	ukgm_out( 0 === $left && 'https://' . $host === $hv, $L );
}

/* steps below load WordPress */
if ( in_array( $step, array( 'admin', 'finish' ), true ) ) {
	if ( ! is_file( UKGM_DIR . '/wp-config.php' ) ) {
		ukgm_out( false, array( 'run step=config first' ) );
	}
	require UKGM_DIR . '/wp-load.php';
	header( 'Content-Type: text/plain; charset=utf-8' );
}

if ( 'admin' === $step ) {
	$st    = ukgm_state();
	$email = (string) ( $st['admin_email'] ?? '' );
	if ( ! is_email( $email ) ) {
		ukgm_out( false, array( 'admin e-mail missing or invalid in the install config' ) );
	}
	$admins = get_users( array( 'role' => 'administrator', 'number' => 1, 'orderby' => 'ID' ) );
	if ( ! $admins ) {
		ukgm_out( false, array( 'no administrator user found' ) );
	}
	$u = $admins[0];
	if ( get_option( 'ukgm_install_admin_set' ) && empty( $_GET['again'] ) ) {
		ukgm_out( false, array( 'admin password already set by this runner (add &again=1 to make a new one)' ) );
	}
	$pw = wp_generate_password( 24, true, false );
	wp_set_password( $pw, $u->ID );
	wp_update_user( array( 'ID' => $u->ID, 'user_email' => $email ) );
	update_option( 'admin_email', $email );
	delete_option( 'new_admin_email' );
	update_option( 'ukgm_install_admin_set', gmdate( 'c' ), false );
	ukgm_out( true, array( 'admin login: ' . $u->user_login, 'admin password (shown ONCE, save it in the password vault now, never in chat): ' . $pw, 'admin e-mail set', 'log in at ' . wp_login_url(), 'next: step=finish' ) );
}

if ( 'finish' === $step ) {
	update_option( 'blog_public', '0' );
	delete_option( 'dirs_sitemap_preview' );
	delete_option( 'ukgm_install_admin_set' );
	global $wpdb;
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_%' OR option_name LIKE '\\_site\\_transient\\_%'" );
	flush_rewrite_rules( false );
	if ( function_exists( 'dirs_flush_cache' ) ) {
		dirs_flush_cache();
	}
	wp_cache_flush();
	$gate = function_exists( 'dirs_cfg' ) ? ( dirs_cfg( 'seo.index_gate.enabled', false ) ? 'ON - WRONG' : 'off' ) : '?';
	$maps = function_exists( 'dirs_cfg' ) ? (string) dirs_cfg( 'maps.mode', '' ) : '?';
	$L    = array( 'blog_public ' . get_option( 'blog_public' ), 'index gate ' . $gate, 'maps.mode ' . $maps, 'home ' . home_url( '/' ),
		'published courses ' . (int) wp_count_posts( 'gd_place' )->publish );
	@unlink( UKGM_DIR . '/.ukgm-install-state.php' );
	$L = array_merge( $L, ukgm_delete_uploads() );
	ukgm_out( '0' === (string) get_option( 'blog_public' ) && 'off' === $gate, $L );
}

if ( 'cleanup' === $step ) {
	@unlink( UKGM_DIR . '/.ukgm-install-state.php' );
	ukgm_out( true, array_merge( array( 'aborted: uploads removed (anything already extracted or imported stays)' ), ukgm_delete_uploads() ) );
}
ukgm_deny( 'unknown step', 400 );
