<?php
/**
 * Create GeoDirectory custom fields for gd_place from a JSON file. Idempotent: keys that already exist are skipped.
 *   sudo -u www-data wp --path=$WP_PATH eval-file scripts/setup/make-fields.php setup/fields-golf.json
 * JSON: a list of objects with htmlvar_name, frontend_title, field_type (text, select, multiselect, textarea, url, email,
 * phone...), field_icon, frontend_desc, sort_order and optionally data_type (VARCHAR default, TEXT, INT, FLOAT),
 * decimal_point, option_values (array of "value : Label" lines), extra, validation_pattern, for_admin_use, show_in.
 * Defaults: post_type gd_place, active, not required, shown on the detail page ([detail]).
 */
global $wpdb;
$file = $args[0] ?? '';
$defs = is_readable( $file ) ? json_decode( file_get_contents( $file ), true ) : null;
if ( ! $defs ) {
	echo "Bad or missing JSON: $file\n";
	return;
}
$table = $wpdb->prefix . 'geodir_custom_fields';
$ok = $skip = $err = 0;
foreach ( $defs as $d ) {
	$exists = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $table WHERE post_type = 'gd_place' AND htmlvar_name = %s", $d['htmlvar_name'] ) );
	if ( $exists ) {
		echo "SKIP (exists) {$d['htmlvar_name']}\n";
		$skip++;
		continue;
	}
	$f = array_merge( array(
		'post_type'      => 'gd_place',
		'is_active'      => 1,
		'is_required'    => 0,
		'for_admin_use'  => 0,
		'show_in'        => '[detail]',
		'data_type'      => 'VARCHAR',
		'field_type_key' => $d['field_type'],
		'admin_title'    => $d['frontend_title'],
	), $d );
	if ( isset( $f['option_values'] ) && is_array( $f['option_values'] ) ) {
		$f['option_values'] = implode( "\n", $f['option_values'] );
	}
	$r = geodir_custom_field_save( $f );
	if ( is_wp_error( $r ) ) {
		echo "ERR {$d['htmlvar_name']}: " . $r->get_error_message() . "\n";
		$err++;
	} else {
		echo "OK  {$d['htmlvar_name']} (id $r)\n";
		$ok++;
	}
}
delete_transient( 'dirs_cols' );
echo "Fields: $ok created, $skip skipped, $err errors\n";
