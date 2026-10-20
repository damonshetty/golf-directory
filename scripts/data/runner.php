<?php
/**
 * Golf data runner (0.3.32, Carp deploy lesson). Fills EMPTY fields only, matched by post ID + exact title, and writes
 * revert SQL for every change before it is made.
 *   sudo -u www-data HOME=/tmp wp --path=/var/www/golf eval-file scripts/data/runner.php changes.json [apply] [revert=/path.sql] [self-delete]
 * changes.json: [ { "post_id": 123, "title": "Exact Post Title", "set": { "stays": "hotel,spa", "stays_source": "..." } } ]
 * Without "apply" it is a dry run (prints what would change). A field that already holds a value is never overwritten
 * (logged as SKIP-FILLED). A wrong ID/title pair is refused (SKIP-NOMATCH). Columns must exist in the detail table.
 * "self-delete" removes this file after an applied run (for a live host).
 */
global $wpdb;
$file  = $args[0] ?? '';
$apply = in_array( 'apply', $args, true );
$rev   = '';
foreach ( $args as $a ) {
	if ( 0 === strpos( $a, 'revert=' ) ) { $rev = substr( $a, 7 ); }
}
$list = is_readable( $file ) ? json_decode( file_get_contents( $file ), true ) : null;
if ( ! is_array( $list ) ) { echo "Bad or missing JSON: $file\n"; return; }
if ( $apply && '' === $rev ) { $rev = dirname( realpath( $file ) ) . '/revert-' . gmdate( 'Ymd-His' ) . '.sql'; }
$t    = $wpdb->prefix . 'geodir_gd_place_detail';
$cols = $wpdb->get_col( "SHOW COLUMNS FROM $t" );
$n    = array( 'set' => 0, 'filled' => 0, 'nomatch' => 0, 'badcol' => 0 );
$sql  = array( '-- revert for ' . basename( $file ) . ' made ' . gmdate( 'c' ) . ' (UTC). Restores the empty values the runner filled.' );
foreach ( $list as $c ) {
	$id  = (int) ( $c['post_id'] ?? 0 );
	$row = $id ? $wpdb->get_row( $wpdb->prepare( "SELECT d.*, p.post_title AS _pt FROM $t d JOIN {$wpdb->posts} p ON p.ID = d.post_id WHERE d.post_id = %d", $id ), ARRAY_A ) : null;
	if ( ! $row || html_entity_decode( $row['_pt'], ENT_QUOTES ) !== html_entity_decode( (string) ( $c['title'] ?? '' ), ENT_QUOTES ) ) {
		echo "SKIP-NOMATCH $id " . ( $c['title'] ?? '' ) . "\n"; $n['nomatch']++; continue;
	}
	foreach ( (array) ( $c['set'] ?? array() ) as $f => $v ) {
		if ( ! in_array( $f, $cols, true ) ) { echo "SKIP-BADCOL $id $f\n"; $n['badcol']++; continue; }
		$old = $row[ $f ];
		if ( null !== $old && '' !== trim( (string) $old ) ) { echo "SKIP-FILLED $id $f\n"; $n['filled']++; continue; }
		$sql[] = $wpdb->prepare( "UPDATE $t SET `$f` = " . ( null === $old ? 'NULL' : "''" ) . ' WHERE post_id = %d AND `' . $f . '` = %s;', $id, (string) $v );
		if ( $apply ) {
			$wpdb->update( $t, array( $f => (string) $v ), array( 'post_id' => $id ) );
			clean_post_cache( $id );
		}
		echo ( $apply ? 'SET' : 'WOULD-SET' ) . " $id $f\n"; $n['set']++;
	}
}
if ( $apply ) { file_put_contents( $rev, implode( "\n", $sql ) . "\n" ); echo "Revert SQL: $rev\n"; }
echo ( $apply ? 'Applied' : 'Dry run' ) . ': ' . json_encode( $n ) . "\n";
if ( $apply && in_array( 'self-delete', $args, true ) ) { @unlink( __FILE__ ); echo "Runner removed itself.\n"; }
