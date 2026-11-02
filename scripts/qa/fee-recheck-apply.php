<?php
// Sets prices_checked for fees CONFIRMED on the club's own price page (recheck-batch1-confirmed.csv). Logs to option.
global $wpdb; $t = dirs_table(); $f = fopen( $args[0], 'r' ); fgetcsv( $f ); $n = 0; $log = (array) get_option( 'dirs_fee_recheck_log', array() );
while ( $r = fgetcsv( $f ) ) {
	list( $id, $name, $fee, $field, $old, $new, $src ) = $r;
	$cur = $wpdb->get_row( $wpdb->prepare( "SELECT green_fee_from, prices_checked FROM $t WHERE post_id = %d", $id ), ARRAY_A );
	if ( ! $cur || abs( (float) $cur['green_fee_from'] - (float) $fee ) > 0.001 || preg_match( '/^\d{4}-\d\d-\d\d$/', (string) $cur['prices_checked'] ) ) { echo "skip $id\n"; continue; }
	$wpdb->update( $t, array( 'prices_checked' => $new ), array( 'post_id' => (int) $id ) ); $n++;
	$log[] = array( 'post_id' => (int) $id, 'old' => $old, 'new' => $new, 'source' => $src, 'when' => wp_date( 'Y-m-d H:i' ) );
}
update_option( 'dirs_fee_recheck_log', $log, false ); dirs_flush_cache(); echo "dated $n\n";
