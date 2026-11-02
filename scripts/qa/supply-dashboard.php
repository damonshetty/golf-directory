<?php
/** 0.3.57 Supply dashboard as CSV (same numbers as Tools > Supply dashboard). wp eval-file scripts/qa/supply-dashboard.php [OUT.csv] */
$s   = dirs_supply_stats();
$out = $args[0] ?? 'php://stdout';
$f   = fopen( $out, 'w' );
fputcsv( $f, array( 'county', 'courses', 'fee_pct', 'visitor_times_pct', 'booking_pct', 'photo_pct', 'claimed_pct', 'fee', 'visitor_times', 'booking', 'photo', 'claimed' ) );
$rows = array( 'All counties' => $s['total'] ) + $s['counties'];
foreach ( $rows as $c => $r ) {
	fputcsv( $f, array( $c, $r['n'], dirs_supply_pct( $r['fee'], $r['n'] ), dirs_supply_pct( $r['times'], $r['n'] ), dirs_supply_pct( $r['book'], $r['n'] ), dirs_supply_pct( $r['photo'], $r['n'] ), dirs_supply_pct( $r['claimed'], $r['n'] ), $r['fee'], $r['times'], $r['book'], $r['photo'], $r['claimed'] ) );
}
fclose( $f );
fwrite( STDERR, 'Data as of ' . $s['when'] . ', n=' . $s['total']['n'] . " golf courses\n" );
