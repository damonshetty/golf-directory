<?php
// TEMPORARY local QA helper (carp-lessons-1018): with request header "X-Dirs-QA: 1" show the robots meta the site would
// print once public, so page-level noindex rules can be tested while blog_public stays 0. Delete after QA.
if ( '1' === ( $_SERVER['HTTP_X_DIRS_QA'] ?? '' ) ) {
	add_action( 'init', function () { remove_filter( 'wp_robots', 'wp_robots_noindex' ); remove_filter( 'wp_robots', 'wp_robots_noindex_embeds' ); }, 1 );
}
