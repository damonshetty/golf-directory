<?php
/**
 * Plugin Name: Directory Starter – local mail logger (LOCAL ONLY)
 * Description: A local test box usually cannot send email. When the site address is localhost / 127.0.0.1 (any port),
 *              every wp_mail() call is appended to DIRS_MAIL_LOG_DIR/mail.log (default /var/www/dirs-mail, outside the
 *              web root) instead of being sent. On any other host it does nothing.
 *              REMOVE this file on a real host and set up proper sending (SMTP / transactional email service).
 */
defined( 'ABSPATH' ) || exit;

add_filter( 'pre_wp_mail', function ( $return, $atts ) {
	$host = wp_parse_url( home_url(), PHP_URL_HOST );
	if ( ! in_array( $host, array( 'localhost', '127.0.0.1' ), true ) ) {
		return $return; // not a local box: leave sending to WordPress
	}
	$to   = is_array( $atts['to'] ) ? implode( ', ', $atts['to'] ) : $atts['to'];
	$line = str_repeat( '=', 70 ) . "\n"
		. 'Date: ' . wp_date( 'Y-m-d H:i:s T' ) . "\n"
		. 'To: ' . $to . "\n"
		. 'Subject: ' . $atts['subject'] . "\n\n"
		. $atts['message'] . "\n";
	$dir = defined( 'DIRS_MAIL_LOG_DIR' ) ? DIRS_MAIL_LOG_DIR : '/var/www/dirs-mail';
	if ( is_dir( $dir ) && is_writable( $dir ) ) {
		file_put_contents( $dir . '/mail.log', $line, FILE_APPEND | LOCK_EX );
	}
	return true; // treat as sent
}, 10, 2 );
