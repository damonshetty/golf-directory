<?php
/**
 * 0.3.74: the note formatter (inc/notes.php dirs_fn_money) only adds a £ to real prices: a number after a fee label
 * ("Visitor 40"), or before "per day / a day / off" in a clause that talks about a fee. Counts stay plain numbers:
 * "8 a day", "18 holes", "1 round", "1 day ticket £35", "6816 off the blues", "9.30 to dusk".
 * Run: wp eval-file scripts/qa/notes-money-test.php   (exit 1 on any failure)
 */
$cases = array(
	// counts: never a £
	array( 'Tee times limited to 8 a day', 'Tee times limited to 8 a day.' ),
	array( 'Visitors limited to 8 a day', 'Visitors limited to 8 a day.' ),
	array( 'Weekday 18 holes £38, weekend 18 holes £42', 'Weekday 18 holes £38, weekend 18 holes £42.' ),
	array( 'Visitor 18 holes, weekdays until 12pm', 'Visitor 18 holes, weekdays until 12pm.' ),
	array( 'From price buys: Adult 9 holes, Mon-Fri', 'From price buys: Adult 9 holes, Mon-Fri.' ),
	array( 'The from price is for: Adult 9 holes, Mon-Fri', 'The from price is for: Adult 9 holes, Mon-Fri.' ), // 0.3.75 wording
	array( 'Visitor 1 round, Monday to Thursday', 'Visitor 1 round, Monday to Thursday.' ),
	array( 'Casual Play 1 day ticket £35', 'Casual Play 1 day ticket £35.' ),
	array( 'Yardage of 6816 off the blues', 'Yardage of 6816 off the blues.' ),
	array( 'Open every day 9.30 to dusk', 'Open every day 9.30 to dusk.' ),
	array( 'Adult 9 or 18 holes £35', 'Adult 9 or 18 holes £35.' ),
	array( 'Weekday 18 £50', 'Weekday 18 £50.' ),
	// real prices: still get their £
	array( 'Visitor 40, weekend 45', 'Visitor £40, weekend £45.' ),
	array( 'Buggy hire 30 a day', 'Buggy hire £30 a day.' ),
	array( 'Green fee 25 per day', 'Green fee £25 per day.' ),
	array( 'County Card holders get 10 off the green fee', 'County Card holders get £10 off the green fee.' ),
	array( 'Membership 650 pa', 'Membership £650 pa.' ),
	array( 'Lessons 20 per person', 'Lessons £20 per person.' ),
	array( 'Twilight 25', 'Twilight £25.' ),
	array( 'Juniors 10', 'Juniors £10.' ),
	array( 'Weekend 18 holes £40 pp', 'Weekend 18 holes £40 pp.' ),
);
$fail = 0;
foreach ( $cases as $c ) {
	list( $out ) = dirs_format_notes( $c[0], 'sentences' );
	$ok = ( $out === $c[1] );
	$fail += $ok ? 0 : 1;
	echo ( $ok ? 'ok   ' : 'FAIL ' ), $c[0], ( $ok ? '' : "\n     got:  {$out}\n     want: {$c[1]}" ), "\n";
}
// Safety: counts that now stay plain must not make the whole clause "unsafe" (hidden) in strict price notes.
foreach ( array( 'Weekday 18 holes £38, weekend 18 holes £42' => 'Weekday 18 holes £38, weekend 18 holes £42.', 'Visitor 18 holes, weekdays until 12pm. Sundays £45' => 'Visitor 18 holes, weekdays until 12pm. Sundays £45.' ) as $in => $want ) {
	list( $out, $drop ) = dirs_note_safe_parts( $in );
	$ok = ( $out === $want && ! $drop );
	$fail += $ok ? 0 : 1;
	echo ( $ok ? 'ok   ' : 'FAIL ' ), 'strict: ', $in, ( $ok ? '' : "\n     got:  {$out}" ), "\n";
}
// 0.3.76: key-fact formatter - thousands commas only on real lengths, never on years, phones, postcodes or prices.
$fcases = array(
	array( '28 men / 36 ladies (or equivalent standard) (club terms, Aug 2022)', '%s', '28 men / 36 ladies (or equivalent standard) (club terms, Aug 2022)' ),
	array( 'Smart casual, no jeans (club terms, Aug 2022)', '%s', 'Smart casual, no jeans (club terms, Aug 2022)' ),
	array( 'Handicap certificate for 2026/27', '%s', 'Handicap certificate for 2026/27' ),
	array( '6800 yards', '%s yards', '6,800 yards' ),
	array( '6,800 yds', '%s yards', '6,800 yds' ),
	array( '6800', '%s yards', '6,800 yards' ),
	array( 'White 6169 (18 holes)', '%s yards', 'White 6,169 yards (18 holes)' ),
	array( 'Black 7217; Blue 7019', '%s yards', 'Black 7,217; Blue 7,019 yards' ),
	array( '6169 (2026 card)', '%s yards', '6,169 yards (2026 card)' ),
	array( '5500 metres', '%s', '5,500 metres' ),
	array( 'Call 01204 812345 to book', '%s', 'Call 01204 812345 to book' ),
	array( 'Ring 0161 4567890', '%s', 'Ring 0161 4567890' ),
	array( 'Postcode HD7 6NN, PR4 1234', '%s', 'Postcode HD7 6NN, PR4 1234' ),
	array( 'Membership £1250 a year', '%s', 'Membership £1250 a year' ),
	array( 'Max 54 since 2020', '%s', 'Max 54 since 2020' ),
	array( '2026', '%s', '2026' ),
);
foreach ( $fcases as $c ) {
	$out = dirs_fact_short( $c[0], $c[1] );
	$ok  = ( $out === $c[2] );
	$fail += $ok ? 0 : 1;
	echo ( $ok ? 'ok   ' : 'FAIL ' ), 'fact: ', $c[0], ( $ok ? '' : "\n     got:  {$out}\n     want: {$c[2]}" ), "\n";
}
echo $fail ? "{$fail} FAILED\n" : 'all ' . ( count( $cases ) + 2 + count( $fcases ) ) . " passed\n";
if ( $fail ) {
	exit( 1 );
}
