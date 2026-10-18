<?php
/**
 * Maintenance page (WordPress drop-in, wp-content/maintenance.php). Shown while a .maintenance file exists (updates).
 * 503 + Retry-After 60, noindex. No database, no WordPress functions.
 */
require_once __DIR__ . '/dirs-error-page.php';
dirs_static_page( 503, 'Just tidying the greens', 'We’re making a quick update to the site. It should be back in about a minute, so please try again shortly.', 60 );
exit;
