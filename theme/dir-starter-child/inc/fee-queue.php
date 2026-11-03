<?php
/**
 * 0.3.58 (Marketing Research round 2) Tools > Fee re-check queue (admin only, report only).
 *  - Re-check queue: published listings showing a visitor green fee whose prices_checked is not a YYYY-MM-DD date.
 *    Order: counties that have a "Cheapest visitor golf" county draft first (by draft size), then the rest by size;
 *    within a county, courses with a booking link first, then A to Z. A date is added ONLY after the fee is confirmed
 *    on the club's own price page (directory-listing-fact-check), via scripts/qa/fee-recheck-apply.php.
 *  - Fix list: fees whose source link failed on the last http freshness run (option dirs_fee_fixlist, written by
 *    scripts/qa/fee-freshness.php ... http). These fees KEEP showing; only the link needs fixing.
 * CLI: wp eval-file scripts/qa/fee-recheck-queue.php OUT.csv
 */
defined( 'ABSPATH' ) || exit;

function dirs_fee_queue() {
	global $wpdb;
	$rows = $wpdb->get_results( 'SELECT d.post_id, p.post_title, d.county, d.green_fee_from, d.prices_checked, d.prices_url, d.booking_url, d.website FROM ' . dirs_table() . " d JOIN {$wpdb->posts} p ON p.ID = d.post_id WHERE p.post_status = 'publish' AND p.post_type = 'gd_place' AND d.green_fee_from > 0 AND ( d.prices_checked IS NULL OR d.prices_checked NOT REGEXP '^[0-9]{4}-[0-9]{2}-[0-9]{2}$' )", ARRAY_A );
	$draft = array();
	foreach ( dirs_guides_all() as $slug => $def ) {
		if ( 'cheapest' === ( $def['tpl'] ?? '' ) && ! empty( $def['area'] ) ) {
			$n = count( dirs_guide_rows( $def ) );
			if ( $n >= (int) dirs_cfg( 'guides.min', 5 ) ) { $draft[ $def['area'] ] = $n; }
		}
	}
	$size = array_count_values( array_map( function ( $r ) { return (string) $r['county']; }, $rows ) );
	usort( $rows, function ( $a, $b ) use ( $draft, $size ) {
		$da = isset( $draft[ $a['county'] ] ); $db = isset( $draft[ $b['county'] ] );
		if ( $da !== $db ) { return $da ? -1 : 1; }
		if ( $a['county'] !== $b['county'] ) {
			$sa = $da ? $draft[ $a['county'] ] : $size[ $a['county'] ]; $sb = $db ? $draft[ $b['county'] ] : $size[ $b['county'] ];
			return $sb <=> $sa ?: strcmp( $a['county'], $b['county'] );
		}
		$ba = '' !== (string) $a['booking_url']; $bb = '' !== (string) $b['booking_url'];
		if ( $ba !== $bb ) { return $ba ? -1 : 1; }
		return strcasecmp( $a['post_title'], $b['post_title'] );
	} );
	foreach ( $rows as $i => &$r ) { $r['pos'] = $i + 1; $r['draft'] = isset( $draft[ $r['county'] ] ); }
	return $rows;
}
add_action( 'admin_menu', function () {
	add_management_page( 'Fee re-check queue', 'Fee re-check queue', 'manage_options', 'dirs-fee-queue', 'dirs_fee_queue_page' );
} );
function dirs_fee_queue_page() {
	if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Not allowed.' ); }
	$q   = dirs_fee_queue();
	$fix = (array) get_option( 'dirs_fee_fixlist', array() );
	$log = (array) get_option( 'dirs_fee_recheck_log', array() );
	$e   = 'esc_html';
	echo '<div class="wrap"><h1>Fee re-check queue</h1><p>' . count( $q ) . ' fees are shown without a checked date. Re-check each on the club\'s own price page; add the date only once the fee is confirmed. Counties with a cheapest-golf draft come first, then courses with a booking link. Data as of ' . $e( wp_date( 'j M Y, H:i T' ) ) . '.</p>';
	if ( $log ) {
		echo '<p><b>Re-checked so far:</b> ' . count( $log ) . ' (latest ' . $e( (string) end( $log )['when'] ) . ').</p>';
	}
	echo '<table class="widefat striped"><thead><tr><th scope="col">#</th><th scope="col">County</th><th scope="col">Course</th><th scope="col">Fee shown</th><th scope="col">Booking link</th><th scope="col">Price page</th><th scope="col">Stored date text</th></tr></thead><tbody>';
	foreach ( array_slice( $q, 0, 200 ) as $r ) {
		$pu = (string) $r['prices_url'];
		echo '<tr><td>' . (int) $r['pos'] . '</td><td>' . $e( $r['county'] ) . ( $r['draft'] ? ' <span class="description">(draft)</span>' : '' ) . '</td><td><a href="' . esc_url( get_permalink( $r['post_id'] ) ) . '" target="_blank" rel="noopener">' . $e( html_entity_decode( $r['post_title'], ENT_QUOTES ) ) . '</a></td><td>£' . $e( rtrim( rtrim( (string) $r['green_fee_from'], '0' ), '.' ) ) . '</td><td>' . ( '' !== (string) $r['booking_url'] ? 'Yes' : '–' ) . '</td><td>' . ( $pu ? '<a href="' . esc_url( $pu ) . '" target="_blank" rel="noopener nofollow">' . $e( preg_replace( '/^www\./', '', (string) wp_parse_url( $pu, PHP_URL_HOST ) ) ) . '</a>' : '–' ) . '</td><td>' . $e( mb_substr( (string) $r['prices_checked'], 0, 60 ) ) . '</td></tr>';
	}
	echo '</tbody></table>' . ( count( $q ) > 200 ? '<p class="description">First 200 shown; the CSV has all.</p>' : '' );
	echo '<h2>Source links to fix (' . count( $fix ) . ')</h2><p>The fee still shows on these listings; only the link to the club\'s price page failed on the last check. Some 403 / 503 answers are bot blocks: open the page in a browser first.</p>';
	echo '<table class="widefat striped"><thead><tr><th scope="col">Course</th><th scope="col">Fee</th><th scope="col">Answer</th><th scope="col">Link</th></tr></thead><tbody>';
	foreach ( $fix as $r ) {
		echo '<tr><td><a href="' . esc_url( get_permalink( (int) $r['post_id'] ) ) . '" target="_blank" rel="noopener">' . $e( (string) $r['name'] ) . '</a></td><td>£' . $e( (string) $r['fee'] ) . '</td><td>' . $e( (string) ( $r['http'] ?: 'no answer' ) ) . '</td><td>' . $e( (string) $r['url'] ) . '</td></tr>';
	}
	echo '</tbody></table>';
	// 0.3.68: re-open re-checks and admin-only "unclear" flags
	$rq = (array) get_option( 'dirs_reopen_queue', array() );
	echo '<h2>Re-check on re-open (' . count( $rq ) . ')</h2><table class="widefat striped"><thead><tr><th scope="col">Course</th><th scope="col">Re-check due</th><th scope="col">Re-opened</th><th scope="col">Source</th></tr></thead><tbody>';
	foreach ( $rq as $id => $x ) {
		echo '<tr><td><a href="' . esc_url( get_permalink( (int) $id ) ) . '">' . $e( get_the_title( (int) $id ) ) . '</a></td><td>' . $e( (string) ( $x['due'] ?? '' ) ) . '</td><td>' . $e( (string) ( $x['reopened'] ?? '–' ) ) . '</td><td>' . $e( (string) ( $x['src'] ?? '' ) ) . '</td></tr>';
	}
	echo '</tbody></table><h2>Unclear flags, kept out of rankings</h2><table class="widefat striped"><thead><tr><th scope="col">Course</th><th scope="col">Flag</th><th scope="col">Note</th></tr></thead><tbody>';
	foreach ( dirs_unclear_ids() as $id ) {
		echo '<tr><td><a href="' . esc_url( get_permalink( $id ) ) . '">' . $e( get_the_title( $id ) ) . '</a></td><td>unclear: ' . $e( (string) get_post_meta( $id, '_dirs_unclear', true ) ) . '</td><td>' . $e( (string) get_post_meta( $id, '_dirs_unclear_note', true ) ) . '</td></tr>';
	}
	echo '</tbody></table></div>';
}
