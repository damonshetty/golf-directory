<?php
/**
 * Database connection error page (WordPress drop-in, wp-content/db-error.php). Loaded by dead_db() when the database
 * cannot be reached. No database, no WordPress functions. 503 + Retry-After so search engines come back later.
 */
require_once __DIR__ . '/dirs-error-page.php';
dirs_static_page( 503, 'We’ll be back on the tee shortly', 'Our course list is having a quick breather and can’t load right now. Nothing you did caused this. Please try again in a minute or two.', 300 );
exit;
