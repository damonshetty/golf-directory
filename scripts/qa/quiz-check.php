<?php
/* 0.3.35 checks quizzes and lessons. Run: wp eval-file scripts/qa/quiz-check.php */
$GLOBALS["f"] = 0; $GLOBALS["n"] = 0; $lv = array();
function qk( $ok, $m ) { $GLOBALS["n"]++; if ( ! $ok ) { $GLOBALS["f"]++; echo "FAIL $m\n"; } }
foreach ( array_keys( dirs_quiz_sets() ) as $set ) {
	$qs = dirs_quiz_questions( $set );
	qk( count( $qs ) >= 8 && count( $qs ) <= 12, "$set has " . count( $qs ) );
	echo "$set: " . count( $qs ) . " questions\n";
	foreach ( $qs as $i => $q ) {
		qk( ! empty( $q['q'] ) && count( $q['o'] ) >= 2 && isset( $q['o'][ $q['a'] ] ), "$set#$i answer index" );
		qk( ! empty( $q['s'] ) && preg_match( '#^https://#', $q['s'] ) && ! empty( $q['sn'] ), "$set#$i source" );
		qk( false === stripos( wp_json_encode( $q ), 'coming soon' ), "$set#$i coming soon" );
	}
}
foreach ( dirs_learn_lessons() as $slug => $l ) {
	qk( 3 === count( $l[5] ), "$slug check has 3" );
	foreach ( $l[5] as $i => $q ) { qk( isset( $q[1][ $q[2] ] ), "$slug#$i answer" ); }
	foreach ( (array) $l[2] as $k ) { qk( (bool) dirs_quiz_src( $k ), "$slug source $k" ); }
	$lv[ $l[0] ] = ( $lv[ $l[0] ] ?? 0 ) + 1;
}
echo 'Lessons per level: ' . wp_json_encode( $lv ) . "\n";
foreach ( array( 'quizzes/', 'quizzes/easy/', 'learn/', 'games/guess-the-course/' ) as $p ) {
	$r = wp_remote_get( home_url( $p ) ); $b = wp_remote_retrieve_body( $r );
	preg_match( '#<title>([^<]*)#', $b, $m );
	qk( 200 === wp_remote_retrieve_response_code( $r ), "$p 200" );
	qk( isset( $m[1] ) && mb_strlen( html_entity_decode( $m[1] ) ) <= 60, "$p title" );
	qk( false !== strpos( $b, 'rel="canonical"' ) && false !== strpos( $b, 'name="description"' ), "$p canonical/desc" );
}
echo ( $GLOBALS["f"] ? "FAILED " . $GLOBALS["f"] : "PASS" ) . " (" . $GLOBALS["n"] . " checks)\n"; exit( $GLOBALS["f"] ? 1 : 0 );
