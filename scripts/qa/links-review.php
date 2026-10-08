<?php
/**
 * 0.3.5: the links review list (CSV on stdout): links-type listings whose name or description says "links" but whose
 * club wording (field links_wording) is empty. Check each on the club's own website; fill links_wording with its exact
 * words only if it calls the course a links. Nothing here publishes anything.
 *   sudo -u www-data wp --path=$WP_PATH eval-file scripts/qa/links-review.php > links-review.csv
 */
$fh = fopen( 'php://output', 'w' );
fputcsv( $fh, array( 'post_id', 'listing', 'website', 'word_found_in', 'action' ), ',', '"', '' );
foreach ( dirs_guide_claim_review( 'links', array( 'type' => 'links' ) ) as $r ) {
	fputcsv( $fh, array( $r[0], html_entity_decode( $r[1], ENT_QUOTES ), $r[2], $r[3], 'check the club site; fill links_wording with its exact words, or leave empty' ), ',', '"', '' );
}
