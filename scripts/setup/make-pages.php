<?php
/**
 * Create the starter pages. Idempotent (an existing page with the slug is left alone).
 *   sudo -u www-data wp --path=$WP_PATH eval-file scripts/setup/make-pages.php setup/content [fresh]
 * fresh (used by install-local-site.sh on a brand-new site only): pages WordPress or GeoDirectory created on install
 *   with the same slug (privacy-policy, terms-and-conditions) are overwritten with the starter text and status.
 *   Never use fresh on a site with real content.
 * - Home (the dirs/home-* blocks; set as the static front page)
 * - Tool pages the theme renders itself: saved, compare, report-a-change, sign-in, register, account
 * - Legal pages from setup/content/legal/*.html, created as DRAFTS with placeholder text. They stay drafts (and out of
 *   the footer) until the owner has filled in and approved the real wording.
 */
$dir = rtrim( $args[0] ?? '', '/' );
$GLOBALS['dirs_fresh'] = in_array( 'fresh', $args, true );
function dirs_mk_page( $slug, $title, $content, $status = 'publish' ) {
	$p = get_page_by_path( $slug, OBJECT, 'page' );
	if ( $p && ! empty( $GLOBALS['dirs_fresh'] ) ) {
		wp_update_post( array( 'ID' => $p->ID, 'post_title' => $title, 'post_content' => $content, 'post_status' => $status ) );
		echo "OK  /$slug/ (replaced install default; $status, id {$p->ID})\n";
		return (int) $p->ID;
	}
	if ( $p ) {
		echo "SKIP (exists) /$slug/ ({$p->post_status})\n";
		return (int) $p->ID;
	}
	$id = wp_insert_post( array( 'post_type' => 'page', 'post_name' => $slug, 'post_title' => $title, 'post_content' => $content, 'post_status' => $status ), true );
	echo is_wp_error( $id ) ? "ERR /$slug/: " . $id->get_error_message() . "\n" : "OK  /$slug/ ($status, id $id)\n";
	return is_wp_error( $id ) ? 0 : (int) $id;
}
$home = dirs_mk_page( 'home', 'Home', (string) file_get_contents( $dir . '/home.html' ) );
if ( $home ) {
	update_option( 'show_on_front', 'page' );
	update_option( 'page_on_front', $home );
}
$tools = array(
	'saved'           => array( 'Saved', 'saved' ),
	'compare'         => array( 'Compare', 'compare' ),
	'report-a-change' => array( 'Report a change', 'report-change' ),
	'sign-in'         => array( 'Sign in', 'sign-in' ),
	'register'        => array( 'Register', 'register' ),
	'account'         => array( 'Your account', 'account' ),
);
foreach ( $tools as $slug => $x ) {
	dirs_mk_page( $slug, $x[0], '<!-- wp:dirs/' . $x[1] . ' /-->' );
}
foreach ( glob( $dir . '/legal/*.html' ) as $f ) {
	$slug  = basename( $f, '.html' );
	$html  = (string) file_get_contents( $f );
	$title = preg_match( '/<!--\s*title:\s*(.*?)\s*-->/', $html, $m ) ? $m[1] : ucwords( str_replace( '-', ' ', $slug ) );
	dirs_mk_page( $slug, $title, $html, 'draft' );
}
