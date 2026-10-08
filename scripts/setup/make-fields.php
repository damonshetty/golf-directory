<?php
/**
 * Create GeoDirectory custom fields for gd_place from a JSON file. Idempotent: keys that already exist are skipped.
 *   sudo -u www-data wp --path=$WP_PATH eval-file scripts/setup/make-fields.php setup/fields-golf.json
 * JSON: a list of objects with htmlvar_name, frontend_title, field_type (text, select, multiselect, textarea, url, email,
 * phone...), field_icon, frontend_desc, sort_order and optionally data_type (VARCHAR default, TEXT, INT, FLOAT),
 * decimal_point, option_values (array of "value : Label" lines), extra, validation_pattern, for_admin_use, show_in.
 * Defaults: post_type gd_place, active, not required, shown on the detail page ([detail]).
 * 0.2.0 options (after the JSON path):
 *   update            also refresh option_values / titles / description / for_admin_use of fields that already exist
 *   drop=a,b,c        delete these fields (and their columns) if present - only for fields removed from the JSON
 *   e.g. ... make-fields.php setup/fields-golf.json update drop=buggy_hire,trolley_hire
 */
global $wpdb;
$file = $args[0] ?? '';
$defs = is_readable( $file ) ? json_decode( file_get_contents( $file ), true ) : null;
if ( ! $defs ) {
	echo "Bad or missing JSON: $file\n";
	return;
}
$table  = $wpdb->prefix . 'geodir_custom_fields';
$update = in_array( 'update', $args, true );
$drop   = array();
foreach ( $args as $a ) {
	if ( 0 === strpos( $a, 'drop=' ) ) {
		$drop = array_filter( array_map( 'trim', explode( ',', substr( $a, 5 ) ) ) );
	}
}
$ok = $skip = $err = $upd = $del = 0;
$in_json = wp_list_pluck( $defs, 'htmlvar_name' );
foreach ( $drop as $h ) {
	if ( in_array( $h, $in_json, true ) ) {
		echo "REFUSE drop $h: it is still in the JSON\n";
		continue;
	}
	$fid = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $table WHERE post_type = 'gd_place' AND htmlvar_name = %s", $h ) );
	if ( $fid && class_exists( 'GeoDir_Settings_Cpt_Cf' ) ) {
		$r = GeoDir_Settings_Cpt_Cf::delete_custom_field( $fid );
		echo ( is_wp_error( $r ) ? 'ERR drop ' . $h . ': ' . $r->get_error_message() : "DROP $h (id $fid)" ) . "\n";
		$del++;
	}
}
foreach ( $defs as $d ) {
	$exists = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $table WHERE post_type = 'gd_place' AND htmlvar_name = %s", $d['htmlvar_name'] ) );
	if ( $exists ) {
		if ( $update ) {
			$set = array(
				'frontend_title' => $d['frontend_title'],
				'admin_title'    => $d['frontend_title'],
				'frontend_desc'  => $d['frontend_desc'] ?? '',
				'for_admin_use'  => (int) ( $d['for_admin_use'] ?? 0 ),
			);
			if ( isset( $d['option_values'] ) ) {
				$set['option_values'] = is_array( $d['option_values'] ) ? implode( "\n", $d['option_values'] ) : (string) $d['option_values'];
			}
			$wpdb->update( $table, $set, array( 'id' => $exists ) );
			echo "UPD  {$d['htmlvar_name']}\n";
			$upd++;
			continue;
		}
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
echo "Fields: $ok created, $upd updated, $del dropped, $skip skipped, $err errors\n";
