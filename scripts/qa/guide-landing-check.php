<?php
/**
 * 0.3.54 Filter landing page check (MR brief feature 2). Turns the template preview on (option dirs_guides_preview),
 * lists every guide that would be generated, and checks: at least max(3, guides.min) listings; the count in the page's
 * intro and the number of cards equal dirs_guide_rows() (the DB). Leaves the preview as it found it.
 *   wp eval-file scripts/qa/guide-landing-check.php [tpl1,tpl2]
 */
$was = get_option( 'dirs_guides_preview' );
update_option( 'dirs_guides_preview', 1 ); delete_transient( 'dirs_guides_v1' );
$only = isset( $args[0] ) ? explode( ',', $args[0] ) : array();
$min  = max( 3, (int) dirs_cfg( 'guides.min', 5 ) );
$bad  = 0; $by = array(); $all = dirs_guides_all();
foreach ( $all as $slug => $def ) {
	$tpl = (string) ( $def['tpl'] ?? '' );
	if ( $only && ! in_array( $tpl, $only, true ) ) { continue; }
	$rows = dirs_guide_rows( $def );
	$n    = count( $rows );
	$m    = max( 1, (int) ( $def['min'] ?? dirs_cfg( 'guides.min', 5 ) ) );
	if ( $n < $m ) { continue; } // not generated (404)
	$by[ $tpl ][] = "$slug ($n)";
	$html = wp_remote_retrieve_body( wp_remote_get( dirs_guide_url( $slug ), array( 'timeout' => 30 ) ) );
	preg_match( '/(\d+) listings? match/', $html, $mm );
	$cards = preg_match_all( '/class="ds-gfact"/', $html );
	$ok = $n >= $min && (int) ( $mm[1] ?? -1 ) === $n && $cards === $n;
	if ( ! $ok ) { $bad++; echo "FAIL $slug db=$n intro=" . ( $mm[1] ?? '?' ) . " cards=$cards\n"; }
}
foreach ( $by as $t => $l ) { echo "$t: " . count( $l ) . ' pages: ' . implode( ', ', $l ) . "\n"; }
if ( ! $was ) { delete_option( 'dirs_guides_preview' ); } delete_transient( 'dirs_guides_v1' );
echo $bad ? "$bad FAIL\n" : "all OK (min $min)\n";
