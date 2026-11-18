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
echo $fail ? "{$fail} FAILED\n" : 'all ' . ( count( $cases ) + 2 ) . " passed\n";
if ( $fail ) {
	exit( 1 );
}
