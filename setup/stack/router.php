<?php
// Pretty-permalink router for php -S (stands in for Apache .htaccess).
$root = __DIR__ . '/www';
$path = urldecode( parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH ) );
$file = $root . $path;
if ( $path !== '/' && is_file( $file ) && ! preg_match( '/\.php$/', $path ) ) {
	// Static files: long cache + gzip for text types (Apache mod_deflate/mod_expires stand-in, config/htaccess-browser-cache.txt).
	$ext = strtolower( pathinfo( $file, PATHINFO_EXTENSION ) );
	$types = array( 'css' => 'text/css; charset=UTF-8', 'js' => 'application/javascript; charset=UTF-8', 'svg' => 'image/svg+xml', 'json' => 'application/json', 'xml' => 'application/xml', 'txt' => 'text/plain; charset=UTF-8',
		'woff2' => 'font/woff2', 'woff' => 'font/woff', 'webp' => 'image/webp', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif', 'ico' => 'image/x-icon', 'avif' => 'image/avif' );
	if ( ! isset( $types[ $ext ] ) ) { return false; }
	ini_set( 'zlib.output_compression', '0' );
	header( 'Content-Type: ' . $types[ $ext ] );
	header( 'Cache-Control: public, max-age=31536000' );
	header( 'Vary: Accept-Encoding' );
	$body = file_get_contents( $file );
	if ( in_array( $ext, array( 'css', 'js', 'svg', 'json', 'xml', 'txt' ), true ) && false !== strpos( (string) ( $_SERVER['HTTP_ACCEPT_ENCODING'] ?? '' ), 'gzip' ) ) {
		$body = gzencode( $body, 6 ); header( 'Content-Encoding: gzip' );
	}
	header( 'Content-Length: ' . strlen( $body ) );
	echo $body; return true;
}
if ( is_dir( $file ) && is_file( rtrim( $file, '/' ) . '/index.php' ) ) { $file = rtrim( $file, '/' ) . '/index.php'; }
if ( is_file( $file ) && preg_match( '/\.php$/', $file ) ) {
	$_SERVER['SCRIPT_FILENAME'] = $file; $_SERVER['SCRIPT_NAME'] = substr( $file, strlen( $root ) ); $_SERVER['PHP_SELF'] = $_SERVER['SCRIPT_NAME'];
	chdir( dirname( $file ) ); require $file; return;
}
$_SERVER['SCRIPT_FILENAME'] = $root . '/index.php'; $_SERVER['SCRIPT_NAME'] = '/index.php'; $_SERVER['PHP_SELF'] = '/index.php';
chdir( $root ); require $root . '/index.php';
