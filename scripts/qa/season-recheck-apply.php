<?php
// MR round 5: apply official-site re-checks (research/r5/season-recheck-*.csv) as current-season fees. Run after season-current.php.
$n = 0;
foreach ( glob( '/workspace/golf/research/r5/season-recheck-*.csv' ) as $file ) {
	$h = fopen( $file, 'r' ); $head = fgetcsv( $h );
	while ( $row = fgetcsv( $h ) ) {
		$r = array_combine( $head, $row );
		if ( '' === $r['current_fee'] ) { delete_post_meta( (int) $r['post_id'], '_dirs_cur_fee' ); continue; }
		update_post_meta( (int) $r['post_id'], '_dirs_cur_fee', $r['current_fee'] );
		update_post_meta( (int) $r['post_id'], '_dirs_cur_covers', $r['current_covers'] );
		update_post_meta( (int) $r['post_id'], '_dirs_cur_season', $r['current_season'] . ': £' . $r['current_fee'] );
		update_post_meta( (int) $r['post_id'], '_dirs_cur_src', 'recheck ' . $r['checked'] );
		$n++;
	}
}
echo "re-check fees applied $n\n";
