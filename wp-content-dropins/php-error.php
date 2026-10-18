<?php
/**
 * Critical error page (WordPress drop-in, wp-content/php-error.php). Shown by WP_Fatal_Error_Handler instead of the
 * default "There has been a critical error" screen. Visitors never see technical details (the error goes to the log
 * and, on a real host, the recovery-mode email). Status 500, noindex.
 */
require_once __DIR__ . '/dirs-error-page.php';
dirs_static_page( 500, 'Oops, that one landed in the bunker', 'Something went wrong on our side while loading this page. We’ve logged it and will get it fixed. Please try again, or head back to the home page.' );
exit;
