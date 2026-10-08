<?php
/**
 * Create GeoDirectory place categories from a CSV (slug,name,description). Idempotent.
 *   sudo -u www-data wp --path=$WP_PATH eval-file scripts/setup/make-categories.php setup/categories-golf.csv
 * The slugs must match 'types' or 'kinds' (venue categories, 0.3.0) in the theme's directory-config.php.
 */
$file = $args[0] ?? '';
if ( ! is_readable( $file ) ) {
	echo "Missing CSV: $file\n";
	return;
}
$h = fopen( $file, 'r' );
$head = fgetcsv( $h, 0, ',', '"', '\\' );
$n = 0;
while ( ( $row = fgetcsv( $h, 0, ',', '"', '\\' ) ) !== false ) {
	if ( count( $row ) < 2 ) {
		continue;
	}
	$r = array_combine( array_slice( $head, 0, count( $row ) ), $row );
	if ( get_term_by( 'slug', $r['slug'], 'gd_placecategory' ) ) {
		echo "SKIP (exists) {$r['slug']}\n";
		continue;
	}
	$t = wp_insert_term( $r['name'], 'gd_placecategory', array( 'slug' => $r['slug'], 'description' => $r['description'] ?? '' ) );
	echo is_wp_error( $t ) ? "ERR {$r['slug']}: " . $t->get_error_message() . "\n" : "OK  {$r['slug']} (term {$t['term_id']})\n";
	$n++;
}
fclose( $h );
echo "Categories created: $n\n";
