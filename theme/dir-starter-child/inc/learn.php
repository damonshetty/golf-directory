<?php
/**
 * 0.3.35 /learn/ (Damon, 27 Oct 2026; local only). Beginner, Improver and Advanced lessons: a short guide, an interactive
 * drawn-SVG drill, and a 3-question check. Content is from The R&A's Rules of Golf only (each lesson links its rule).
 * Swing technique (grip, stance) is left out on purpose until we have an official R&A / England Golf source for it.
 * Progress is kept in the visitor's browser (localStorage 'gq_learn_v1'); nothing is sent or stored on the server.
 */
defined( 'ABSPATH' ) || exit;

function dirs_learn_url( $slug = '' ) { return home_url( '/learn/' . ( $slug ? $slug . '/' : '' ) ); }
function dirs_learn_levels() {
	return array( 'beginner' => 'Beginner', 'improver' => 'Improver', 'advanced' => 'Advanced' );
}
/** Drawn hole used by several drills (tee bottom left, green top right). */
function dirs_learn_hole() {
	return '<rect width="320" height="200" rx="12" fill="#cfe8c9"/><path d="M30 180 C80 120 150 120 200 70 S280 30 290 30" stroke="#8fcf86" stroke-width="46" fill="none" stroke-linecap="round"/><rect x="16" y="166" width="34" height="22" rx="4" fill="#6fb36a"/><ellipse cx="282" cy="34" rx="30" ry="20" fill="#5fae5a"/><ellipse cx="236" cy="70" rx="16" ry="9" fill="#efe0b0"/><path d="M120 120 q30 -14 50 6 q-10 22 -46 12z" fill="#7cc0e6" stroke="#c0392b" stroke-width="3" stroke-dasharray="6 4"/><path d="M284 34V8" stroke="#333" stroke-width="2"/><path d="M285 9l14 5-14 5z" fill="#d6452f"/>';
}
function dirs_learn_lessons() {
	$hole = dirs_learn_hole();
	return array(
		'areas-of-the-course' => array( 'beginner', 'The five areas of the course', 'r2',
			array( 'Every course is made of five defined areas, and the Rules can be different in each one. Knowing where your ball is tells you which rules apply.', 'The general area is everywhere except the other four: the teeing area you start from, penalty areas (water, usually), bunkers and the putting green of the hole you are playing.' ),
			array( 'hot', 'Tap each part of the hole to learn its name.', $hole, array(
				array( 33, 177, 'Teeing area', 'Where you start the hole. You must play your first shot from inside it.' ),
				array( 150, 128, 'Penalty area', 'Water or other areas marked red or yellow. Special relief options apply.' ),
				array( 236, 70, 'Bunker', 'A prepared area of sand. You must not touch the sand with your club in a practice swing.' ),
				array( 282, 40, 'Putting green', 'Where the hole is. You may repair ball marks and spike marks here.' ),
				array( 90, 150, 'General area', 'All of the course except the other four areas.' ),
			) ),
			array(
				array( 'How many defined areas does a course have?', array( '3', '5', '9' ), 1, 'The Rules define five areas of the course.' ),
				array( 'Which area covers most of the course?', array( 'The general area', 'The putting green', 'The teeing area' ), 0, 'The general area is all of the course except the other four areas.' ),
				array( 'Why does it matter which area your ball is in?', array( 'It changes your score', 'Different rules can apply', 'It doesn’t matter' ), 1, 'It is important to know the area where the ball lies because some rules apply only in certain areas.' ),
			) ),
		'order-and-pace' => array( 'beginner', 'Who plays next, and pace of play', 'r6',
			array( 'At the first tee in match play, the honour goes by the draw, or by agreement or a coin toss. After the tee shots, the ball farthest from the hole is usually played first.', 'In stroke play, ready golf is encouraged: play out of turn when it is safe. The R&A recommends taking no more than 40 seconds for a stroke when it is your turn.' ),
			array( 'pick', 'Three balls are on the fairway. Tap the one that should usually be played next.', $hole, array(
				array( 230, 50, 'Ball A', 0, 'Ball A is nearest the hole, so it is usually played last.' ),
				array( 160, 95, 'Ball B', 0, 'Ball B is not the farthest from the hole.' ),
				array( 70, 160, 'Ball C', 1, 'Right: Ball C is farthest from the hole, so it is usually played first.' ),
			) ),
			array(
				array( 'After the tee shots, whose ball is usually played first?', array( 'The nearest to the hole', 'The farthest from the hole', 'The best player’s' ), 1, 'The order of play is based on which ball is farthest from the hole.' ),
				array( 'What is the recommended most time for a stroke?', array( '40 seconds', '2 minutes', 'No limit' ), 0, 'It is recommended to make the stroke in no more than 40 seconds, usually quicker.' ),
				array( 'In stroke play, is playing out of turn safely (“ready golf”) allowed?', array( 'Yes, it is encouraged', 'No, it costs a stroke', 'Only on par 3s' ), 0, 'There is no penalty, and ready golf is encouraged in stroke play.' ),
			), 'r5' ),
		'counting-your-score' => array( 'beginner', 'Counting your score', 'r3',
			array( 'Your score for a hole is the number of strokes you made plus any penalty strokes. In stroke play you add up every hole to get your total.', 'You are responsible for your own score. If you return a hole score lower than you actually took, you are disqualified.' ),
			array( 'calc', 'score', 'Add your strokes and penalties for a hole.' ),
			array(
				array( 'You hit 5 shots and take a 1-stroke penalty. Your score is…', array( '5', '6', '7' ), 1, 'Score = strokes made + penalty strokes = 6.' ),
				array( 'Who is responsible for applying your penalties?', array( 'You', 'Your marker only', 'The club' ), 0, 'Players apply their own penalties (Rule 1).' ),
				array( 'Returning a hole score lower than you took means…', array( 'A 1-stroke penalty', 'Disqualification', 'Nothing' ), 1, 'A returned score lower than the actual score means disqualification.' ),
			), 'r1' ),
		'dropping-a-ball' => array( 'improver', 'Taking relief: how to drop', 'r14',
			array( 'When a rule gives you relief, you drop a ball straight down from knee height, without throwing or spinning it.', 'It must land in and stay in the relief area: one or two club-lengths from the reference point (the rule tells you which), in the right area of the course and not nearer the hole.' ),
			array( 'pick', 'The cross marks your reference point. Tap where you may drop.', $hole . '<path d="M146 112l8 8m0-8l-8 8" stroke="#222" stroke-width="3"/>', array(
				array( 190, 92, 'Zone 1', 0, 'Zone 1 is nearer the hole than the reference point, so it is not allowed.' ),
				array( 130, 132, 'Zone 2', 1, 'Right: Zone 2 is within the club-length limit and not nearer the hole.' ),
				array( 60, 60, 'Zone 3', 0, 'Zone 3 is much more than two club-lengths away.' ),
			) ),
			array(
				array( 'From what height do you drop?', array( 'Shoulder', 'Knee', 'Waist' ), 1, 'A ball must be dropped straight down from knee height.' ),
				array( 'May the relief area be nearer the hole than the reference point?', array( 'Yes', 'No' ), 1, 'It must not be nearer the hole than the reference point.' ),
				array( 'How big is a relief area?', array( 'One or two club-lengths, as the rule says', 'Five paces', 'Anywhere you like' ), 0, 'The size is one or two club-lengths, depending on the rule.' ),
			) ),
		'penalty-areas' => array( 'improver', 'Red and yellow penalty areas', 'r17',
			array( 'Penalty areas are marked red or yellow. You may play the ball as it lies with no penalty, or take relief for one penalty stroke.', 'From both colours you may take stroke-and-distance or back-on-the-line relief. A red penalty area also allows lateral relief, within two club-lengths of where the ball last crossed its edge.' ),
			array( 'hot', 'Tap each option to learn it.', $hole, array(
				array( 60, 165, 'Stroke and distance', 'Play again from where you made your last stroke. One penalty stroke. Red or yellow.' ),
				array( 100, 110, 'Back on the line', 'Go back on a line from the hole through where the ball crossed the edge. One penalty stroke. Red or yellow.' ),
				array( 175, 112, 'Lateral relief', 'Within two club-lengths of where the ball crossed the edge, not nearer the hole. One penalty stroke. Red only.' ),
			) ),
			array(
				array( 'Which penalty areas allow lateral relief?', array( 'Red only', 'Yellow only', 'Both' ), 0, 'Lateral relief is for red penalty areas only.' ),
				array( 'Can you play the ball as it lies in a penalty area?', array( 'Yes, no penalty', 'No' ), 0, 'You may play it as it lies without penalty.' ),
				array( 'Taking relief from a penalty area usually costs…', array( 'No strokes', 'One stroke', 'Two strokes' ), 1, 'Each relief option costs one penalty stroke.' ),
			) ),
		'lost-ball-and-provisional' => array( 'improver', 'Lost balls, out of bounds and provisionals', 'r18',
			array( 'A ball is lost if it is not found within three minutes of starting to search. If it is lost or out of bounds, add one penalty stroke and play again from where you last played (stroke and distance).', 'To save time, if your ball might be lost outside a penalty area or out of bounds, you may play a provisional ball. You must announce it first.' ),
			array( 'pick', 'Your tee shot heads for thick trees and might be lost. What is the quickest correct choice?', $hole, array(
				array( 60, 60, 'Search for 10 minutes', 0, 'Too long: a ball is lost after three minutes of searching.' ),
				array( 33, 150, 'Announce and play a provisional', 1, 'Right: announce it, then play a provisional ball to save walking back.' ),
				array( 200, 140, 'Drop where you think it went in', 0, 'Not allowed for a lost ball: you must take stroke-and-distance relief.' ),
			) ),
			array(
				array( 'How long may you search before a ball is lost?', array( '1 minute', '3 minutes', '5 minutes' ), 1, 'Three minutes from when the search begins.' ),
				array( 'Ball out of bounds: what is the penalty?', array( 'None', 'One stroke plus playing again from the last spot', 'Two strokes, drop by the fence' ), 1, 'Stroke-and-distance relief: one penalty stroke.' ),
				array( 'Before playing a provisional ball you must…', array( 'Announce it', 'Ask the club', 'Change clubs' ), 0, 'A provisional ball must be announced before it is played.' ),
			) ),
		'stableford-scoring' => array( 'advanced', 'Stableford scoring', 'r21',
			array( 'In Stableford, you score points on each hole by comparing your score with a fixed target, usually par: 2 points for par, 1 for one over, 3 for one under, 4 for two under and 5 for three under. Two or more over scores 0.', 'If you can’t score a point, you are encouraged to pick up to help the pace of play. Not holing out simply scores 0 for that hole.' ),
			array( 'calc', 'stableford', 'Pick the par and your score to see your points.' ),
			array(
				array( 'Par on a hole scores how many Stableford points?', array( '1', '2', '3' ), 1, 'Par (the fixed target) scores 2 points.' ),
				array( 'You take 7 on a par 4. Points?', array( '0', '1', '2' ), 0, 'Three over par scores 0 points.' ),
				array( 'What does not holing out score?', array( 'Disqualification', '0 points for that hole', 'A 2-stroke penalty' ), 1, 'A player who doesn’t hole out gets zero points for the hole.' ),
			) ),
		'match-play' => array( 'advanced', 'Match play', 'r3',
			array( 'In match play you play hole by hole against an opponent. You win a hole by taking fewer strokes (including penalty strokes). Same score and the hole is tied (halved).', 'You win the match when you lead by more holes than are left to play, or your opponent concedes.' ),
			array( 'pick', 'You are 3 holes up with 2 holes to play. What is the result?', $hole, array(
				array( 80, 60, 'Keep playing', 0, 'No need: your lead is bigger than the holes left.' ),
				array( 180, 150, 'You have won the match', 1, 'Right: you lead by more holes than remain, so the match is won (3 and 2).' ),
				array( 270, 120, 'It is tied', 0, 'Not tied: you lead by three.' ),
			) ),
			array(
				array( 'You win a hole when you…', array( 'Take fewer strokes than your opponent', 'Hit the longest drive', 'Reach the green first' ), 0, 'Fewer strokes, including penalty strokes.' ),
				array( 'A tied hole is also called…', array( 'Halved', 'Squared', 'Lost' ), 0, 'A tied hole is also known as halved.' ),
				array( 'When is a match won?', array( 'After 9 holes', 'When you lead by more holes than remain', 'When you make a birdie' ), 1, 'A lead greater than the holes left wins the match.' ),
			) ),
		'unplayable-ball' => array( 'advanced', 'Unplayable ball: your options', 'r19',
			array( 'You may decide your ball is unplayable anywhere except in a penalty area. Each relief option costs one penalty stroke.', 'Options: stroke and distance; back-on-the-line relief; or lateral relief within two club-lengths. In a bunker, back-on-the-line or lateral relief keeps you in the bunker, or for two penalty strokes you may go back on the line outside it.' ),
			array( 'hot', 'Tap each option.', $hole . '<circle cx="236" cy="70" r="5" fill="#fff" stroke="#333"/>', array(
				array( 60, 165, 'Stroke and distance', 'Play again from where your last stroke was made.' ),
				array( 200, 100, 'Back on the line', 'Go back as far as you like on a line from the hole through the ball.' ),
				array( 258, 92, 'Lateral relief', 'Within two club-lengths of the ball, not nearer the hole.' ),
			) ),
			array(
				array( 'Where can’t you declare a ball unplayable?', array( 'A bunker', 'A penalty area', 'The general area' ), 1, 'Unplayable ball relief is not allowed in a penalty area.' ),
				array( 'Unplayable relief usually costs…', array( 'One stroke', 'Two strokes', 'Nothing' ), 0, 'Normally one penalty stroke.' ),
				array( 'In a bunker, going back on the line outside the bunker costs…', array( 'One stroke', 'Two strokes total' ), 1, 'That extra option costs a total of two penalty strokes.' ),
			) ),
	);
}

add_action( 'parse_request', function ( $wp ) {
	if ( preg_match( '#^learn(?:/([a-z0-9-]+))?/?$#', (string) $wp->request, $m ) ) {
		$wp->query_vars = array( 'dirs_learn' => ! empty( $m[1] ) ? $m[1] : '_index' );
	}
}, 5 );
add_filter( 'query_vars', function ( $v ) { $v[] = 'dirs_learn'; return $v; } );
add_filter( 'dirs_lean_js', function ( $l ) { return $l || '' !== (string) get_query_var( 'dirs_learn' ); } );

function dirs_learn_beginner_links() {
	$o = array();
	foreach ( array( 'pitch' => 'Par 3 and pitch and putt courses', 'range' => 'Driving ranges' ) as $k => $t ) {
		$x = dirs_kind( $k );
		if ( $x ) {
			$o[] = '<a href="' . esc_url( dirs_term_url( $x['slug'], 'gd_placecategory' ) ) . '">' . esc_html( $t ) . '</a>';
		}
	}
	$o[] = '<a href="' . esc_url( dirs_quiz_url( 'which-course' ) . '?want=short' ) . '">Find a short course near you</a>';
	return '<p class="gq-note gl-venues"><b>Good places to start:</b> ' . implode( ' · ', $o ) . '. Short courses and ranges are a friendly first step.</p>';
}

function dirs_learn_render_ia( $ia ) {
	$h = '<section class="gl-ia" aria-label="Try it"><h2>Try it</h2>';
	if ( 'calc' === $ia[0] ) {
		$h .= '<p>' . esc_html( $ia[2] ) . '</p><div class="gl-calc" data-calc="' . esc_attr( $ia[1] ) . '">';
		if ( 'score' === $ia[1] ) {
			$h .= '<label>Strokes made <input type="number" min="1" max="20" value="5" data-k="s"></label><label>Penalty strokes <input type="number" min="0" max="10" value="1" data-k="p"></label>';
		} else {
			$h .= '<label>Par <select data-k="par"><option>3</option><option selected>4</option><option>5</option></select></label><label>Your score <input type="number" min="1" max="15" value="5" data-k="s"></label>';
		}
		return $h . '<p class="gl-out" aria-live="polite"></p></div><noscript><p>This calculator needs JavaScript.</p></noscript></section>';
	}
	$h .= '<p>' . esc_html( $ia[1] ) . '</p><div class="gl-fig gl-' . esc_attr( $ia[0] ) . '"><svg viewBox="0 0 320 200" role="img" aria-label="Drawing of a golf hole: tee bottom left, green top right, water in the middle, bunker by the green">' . $ia[2] . '</svg>';
	foreach ( $ia[3] as $i => $p ) {
		$style = 'left:' . round( $p[0] / 3.2, 1 ) . '%;top:' . round( $p[1] / 2, 1 ) . '%';
		$h    .= '<button type="button" class="gl-spot" style="' . $style . '" data-i="' . (int) $i . '"' . ( 'pick' === $ia[0] ? ' data-ok="' . (int) $p[3] . '"' : '' ) . '><span>' . esc_html( $p[2] ) . '</span></button>';
	}
	$h .= '</div><ul class="gl-notes">';
	foreach ( $ia[3] as $i => $p ) {
		$h .= '<li data-i="' . (int) $i . '"><b>' . esc_html( $p[2] ) . ':</b> ' . esc_html( 'pick' === $ia[0] ? $p[4] : $p[3] ) . '</li>';
	}
	return $h . '</ul></section>';
}

function dirs_learn_render_lesson( $slug, $L ) {
	list( $lv, $title, $src ) = $L;
	$lvn = dirs_learn_levels()[ $lv ];
	$all = array_keys( array_filter( dirs_learn_lessons(), function ( $x ) use ( $lv ) { return $x[0] === $lv; } ) );
	$pos = array_search( $slug, $all, true );
	$h   = '<div class="ds gq gl"><div class="ds-wrap">' . dirs_quiz_crumbs( array( array( 'Learn golf', dirs_learn_url() ), array( $lvn, dirs_learn_url() . '#' . $lv ), array( $title, '' ) ) );
	$h  .= '<p class="gq-tag">' . esc_html( $lvn . ' · lesson ' . ( $pos + 1 ) . ' of ' . count( $all ) ) . '</p><h1>' . esc_html( $title ) . '</h1><div class="gl-guide">';
	foreach ( $L[3] as $p ) {
		$h .= '<p>' . esc_html( $p ) . '</p>';
	}
	$srcs = array_filter( array( $src, $L[6] ?? '' ) );
	$h   .= '<p class="gq-src">Source: ' . implode( ' · ', array_map( function ( $k ) { list( $u, $n ) = dirs_quiz_src( $k ); return '<a href="' . esc_url( $u ) . '" rel="noopener" target="_blank">' . esc_html( $n ) . '</a>'; }, $srcs ) ) . '</p></div>';
	$h   .= dirs_learn_render_ia( $L[4] );
	$h   .= '<section class="gl-check gq-quiz" data-lesson="' . esc_attr( $slug ) . '"><h2>Quick check</h2><ol class="gq-qs">';
	foreach ( $L[5] as $i => $q ) {
		$h .= '<li class="gq-q" data-a="' . (int) $q[2] . '"><fieldset><legend><span class="gq-qn">Question ' . ( $i + 1 ) . ' of 3</span> ' . esc_html( $q[0] ) . '</legend><ul class="gq-opts">';
		foreach ( $q[1] as $j => $o ) {
			$h .= '<li><button type="button" class="gq-opt" data-i="' . (int) $j . '" disabled>' . esc_html( $o ) . '</button></li>';
		}
		$h .= '</ul><details class="gq-ans"><summary>Show the answer</summary><p><b>Answer: ' . esc_html( $q[1][ $q[2] ] ) . '.</b> ' . esc_html( $q[3] ) . '</p></details></fieldset></li>';
	}
	$h .= '</ol><p class="gl-res" aria-live="polite"></p></section>';
	if ( 'beginner' === $lv ) {
		$h .= dirs_learn_beginner_links();
	}
	$nx = $all[ $pos + 1 ] ?? null;
	$h .= '<p class="gq-more">' . ( $nx ? '<a class="gq-btn" href="' . esc_url( dirs_learn_url( $nx ) ) . '">Next lesson: ' . esc_html( dirs_learn_lessons()[ $nx ][1] ) . ' ›</a> ' : '' ) . '<a href="' . esc_url( dirs_learn_url() ) . '">All lessons ›</a></p>';
	return $h . '</div></div>';
}

function dirs_learn_render_hub() {
	$h  = '<div class="ds gq gl"><div class="ds-wrap">' . dirs_quiz_crumbs( array( array( 'Learn golf', '' ) ) );
	$h .= '<h1>Learn golf: free interactive lessons</h1><p class="gq-lead">Short lessons on the Rules of Golf, from your first round to Stableford and match play. Each has a drawing to try and a 3-question check.</p>';
	$h .= '<div class="gq-intro"><p>Every lesson is based on The R&amp;A’s Rules of Golf and links to the rule it covers. Your progress is saved on this device only: no sign-up, no cookies.</p></div><p class="gl-prog-all" aria-live="polite"></p>';
	foreach ( dirs_learn_levels() as $lv => $name ) {
		$ls  = array_filter( dirs_learn_lessons(), function ( $x ) use ( $lv ) { return $x[0] === $lv; } );
		$h  .= '<h2 id="' . esc_attr( $lv ) . '">' . esc_html( $name ) . ' <small>' . count( $ls ) . ' ' . dirs_plural( count( $ls ), 'lesson', 'lessons' ) . '</small></h2><ul class="gq-cards">';
		foreach ( $ls as $s => $x ) {
			$h .= '<li><a href="' . esc_url( dirs_learn_url( $s ) ) . '" data-lesson="' . esc_attr( $s ) . '">' . dirs_quiz_art( 'beginner' === $lv ? 'flag' : ( 'improver' === $lv ? 'card' : 'pin' ), 48 ) . '<span><b>' . esc_html( $x[1] ) . '</b><span class="gq-meta gl-st">Not started</span></span></a></li>';
		}
		$h .= '</ul>';
		if ( 'beginner' === $lv ) {
			$h .= dirs_learn_beginner_links();
		}
	}
	return $h . '<p class="gq-more"><a href="' . esc_url( dirs_quiz_url() ) . '">Golf quizzes and games ›</a></p></div></div>';
}

add_action( 'template_redirect', function () {
	$v = (string) get_query_var( 'dirs_learn' );
	if ( '' === $v ) {
		return;
	}
	$js = array( 'dirs-learn' => array( 'assets/js/learn.js', array( 'v' => 1 ) ) );
	if ( '_index' === $v ) {
		$n = count( dirs_learn_lessons() );
		dirs_quiz_page( dirs_quiz_title( 'Learn golf: free interactive lessons' ), 'Free interactive golf lessons for beginners, improvers and advanced players: ' . $n . ' short lessons on the Rules of Golf, each with a drill and a quick check.', dirs_learn_url(), dirs_learn_render_hub(), $js );
	}
	$L = dirs_learn_lessons()[ $v ] ?? null;
	if ( $L ) {
		$g = $L[3][0];
		dirs_quiz_page( dirs_quiz_title( $L[1] ), wp_html_excerpt( $L[1] . ': ' . $g, 155, '…' ), dirs_learn_url( $v ), dirs_learn_render_lesson( $v, $L ), $js );
	}
	global $wp_query;
	$wp_query->set_404();
	status_header( 404 );
	nocache_headers();
	include get_query_template( '404' );
	exit;
}, 4 );
