<?php
/**
 * 0.3.1: keep the venue-kind categories in line with the theme config 'kinds' (label + slug). Idempotent.
 * A term still on one of a kind's 'old_slugs' is renamed to the current slug and label (its listings keep it; the
 * theme 301s the old URLs). Missing kinds are left to make-categories.php.
 *   sudo -u www-data wp --path=$WP_PATH eval-file scripts/setup/kind-terms.php
 */
if ( ! function_exists( 'dirs_kinds' ) ) {
	echo "Theme not active (dirs_kinds missing)\n";
	return;
}
$n = 0;
foreach ( dirs_kinds() as $k => $x ) {
	$t = get_term_by( 'slug', $x['slug'], 'gd_placecategory' );
	if ( ! $t ) {
		foreach ( (array) ( $x['old_slugs'] ?? array() ) as $old ) {
			$t = get_term_by( 'slug', $old, 'gd_placecategory' );
			if ( $t ) {
				break;
			}
		}
	}
	if ( ! $t ) {
		echo "MISSING $k ({$x['slug']}): run make-categories.php\n";
		continue;
	}
	if ( $t->slug !== $x['slug'] || html_entity_decode( $t->name, ENT_QUOTES ) !== $x['label'] ) {
		$r = wp_update_term( $t->term_id, 'gd_placecategory', array( 'name' => $x['label'], 'slug' => $x['slug'] ) );
		echo is_wp_error( $r ) ? "ERR $k: " . $r->get_error_message() . "\n" : "RENAMED term {$t->term_id}: {$t->slug} -> {$x['slug']} ({$x['label']})\n";
		$n++;
	}
}
if ( $n ) {
	foreach ( array( 'dirs_home_data_v2', 'dirs_home_data_v3', 'dirs_map_points_v2' ) as $tr ) {
		delete_transient( $tr );
	}
	if ( function_exists( 'dirs_flush_cache' ) ) {
		dirs_flush_cache();
	}
}
echo "Kind terms: $n renamed\n";
