<?php
/**
 * 0.3.35 Golf quiz questions. Every answer is sourced: The R&A Rules of Golf, The Open's own site, St Andrews Links,
 * Muirfield (The Honourable Company of Edinburgh Golfers), the National Library of Scotland, or a club's own website as
 * recorded in the directory's checked data ('dir' => post_id: tests/quiz-check.php confirms the fact still matches).
 * No unsourced 'fun facts', no real people's names. Each row: q, o (options), a (index of the right option in o),
 * e (explanation), s (source URL), sn (source name).
 */
defined( 'ABSPATH' ) || exit;

function dirs_quiz_src( $k ) {
	$rog = 'https://www.randa.org/en/rog/the-rules-of-golf/';
	$m   = array(
		'r1'  => array( $rog . 'rule-1', 'The R&A, Rules of Golf, Rule 1' ),
		'r2'  => array( $rog . 'rule-2', 'The R&A, Rules of Golf, Rule 2' ),
		'r21' => array( $rog . 'rule-21', 'The R&A, Rules of Golf, Rule 21' ),
		'r3'  => array( $rog . 'rule-3', 'The R&A, Rules of Golf, Rule 3' ),
		'r4'  => array( $rog . 'rule-4', 'The R&A, Rules of Golf, Rule 4' ),
		'r5'  => array( $rog . 'rule-5', 'The R&A, Rules of Golf, Rule 5' ),
		'r6'  => array( $rog . 'rule-6', 'The R&A, Rules of Golf, Rule 6' ),
		'r10' => array( $rog . 'rule-10', 'The R&A, Rules of Golf, Rule 10' ),
		'r12' => array( $rog . 'rule-12', 'The R&A, Rules of Golf, Rule 12' ),
		'r13' => array( $rog . 'rule-13', 'The R&A, Rules of Golf, Rule 13' ),
		'r14' => array( $rog . 'rule-14', 'The R&A, Rules of Golf, Rule 14' ),
		'r16' => array( $rog . 'rule-16', 'The R&A, Rules of Golf, Rule 16' ),
		'r17' => array( $rog . 'rule-17', 'The R&A, Rules of Golf, Rule 17' ),
		'r18' => array( $rog . 'rule-18', 'The R&A, Rules of Golf, Rule 18' ),
		'r19' => array( $rog . 'rule-19', 'The R&A, Rules of Golf, Rule 19' ),
		'o1860' => array( 'https://www.theopen.com/previous-opens/1st-open-prestwick-1860', 'The Open: 1st Open, Prestwick 1860' ),
		'oabout' => array( 'https://www.theopen.com/about', 'The Open: About (history of the Claret Jug)' ),
		'sa18'  => array( 'https://standrews.com/articles/a_history_of_the_old_course__reversed_', 'St Andrews Links: history of the Old Course' ),
		'hceg'  => array( 'https://www.muirfield.org.uk/history-old/', 'Muirfield: history of the Honourable Company' ),
		'nls'   => array( 'https://digital.nls.uk/golf-in-scotland/rules/index.html', 'National Library of Scotland: first rules of golf' ),
	);
	return $m[ $k ];
}

function dirs_quiz_sets() {
	return array(
		'easy'   => array( 'title' => 'Easy golf quiz', 'short' => 'Easy', 'blurb' => 'Basic rules, The Open and famous UK courses. A good warm-up.' ),
		'medium' => array( 'title' => 'Medium golf quiz', 'short' => 'Medium', 'blurb' => 'Penalty areas, relief, pace of play and golf history.' ),
		'hard'   => array( 'title' => 'Hard golf quiz', 'short' => 'Hard', 'blurb' => 'Dates, early rules and Open history for real golf buffs.' ),
		'rules-for-beginners' => array( 'title' => 'Golf rules for beginners and juniors', 'short' => 'Beginner and junior rules', 'blurb' => 'The key rules and manners every new golfer should know.' ),
	);
}

/** Questions for one set (rows as described above). */
function dirs_quiz_questions( $set ) {
	$Q = array(
		'easy' => array(
			array( 'q' => 'What is the most clubs you may carry during a round?', 'o' => array( '12', '14', '16', '18' ), 'a' => 1, 'e' => 'A player must not start a round with, or have during the round, more than 14 clubs.', 'src' => 'r4' ),
			array( 'q' => 'How long can you search for your ball before it counts as lost?', 'o' => array( '1 minute', '3 minutes', '5 minutes', '10 minutes' ), 'a' => 1, 'e' => 'A ball is lost if it is not found in three minutes after the player or their caddie begins to search for it.', 'src' => 'r18' ),
			array( 'q' => 'Your ball goes out of bounds. What must you do?', 'o' => array( 'Drop where it went out, no penalty', 'Add one penalty stroke and play again from where you last played', 'Add two penalty strokes and drop near the green', 'Carry on with no penalty' ), 'a' => 1, 'e' => 'If a ball is lost or out of bounds, the player must take stroke-and-distance relief: add one penalty stroke and play from where the previous stroke was made.', 'src' => 'r18' ),
			array( 'q' => 'When you take relief, from what height do you drop the ball?', 'o' => array( 'Shoulder height', 'Waist height', 'Knee height', 'Ankle height' ), 'a' => 2, 'e' => 'A ball must be dropped straight down from knee height.', 'src' => 'r14' ),
			array( 'q' => 'Can you putt with the flagstick left in the hole?', 'o' => array( 'Yes, and normally there is no penalty if the ball hits it', 'No, it must always be taken out', 'Only on the last hole', 'Only if the hole is over 30 feet away' ), 'a' => 0, 'e' => 'The player may leave the flagstick in or have it removed, deciding before the stroke. There is normally no penalty if a ball in motion hits the flagstick.', 'src' => 'r13' ),
			array( 'q' => 'Where was the first Open played, in 1860?', 'o' => array( 'St Andrews', 'Prestwick', 'Muirfield', 'Carnoustie' ), 'a' => 1, 'e' => 'The first Open was played at Prestwick, on the Ayrshire coast of Scotland, on 17 October 1860.', 'src' => 'o1860' ),
			array( 'q' => 'What is the proper name of the Claret Jug?', 'o' => array( 'The Open Cup', 'The Golf Champion Trophy', 'The Silver Club', 'The Links Trophy' ), 'a' => 1, 'e' => 'The Claret Jug’s proper name is the Golf Champion Trophy. It is presented to each year’s winner of The Open.', 'src' => 'oabout' ),
			array( 'q' => 'Which course set the 18-hole round that courses around the world now follow?', 'o' => array( 'The Old Course, St Andrews', 'Royal Portrush', 'Prestwick', 'Sunningdale' ), 'a' => 0, 'e' => 'When the Old Course was cut from 22 to 18 holes in 1764, it became the standard bearer for courses around the world.', 'src' => 'sa18' ),
			array( 'q' => 'Penalty areas are marked in which colours?', 'o' => array( 'White or blue', 'Red or yellow', 'Green or black', 'Orange or purple' ), 'a' => 1, 'e' => 'Penalty areas are defined as either red or yellow, and the colour affects your relief options.', 'src' => 'r17' ),
			array( 'q' => 'How many courses does Carnoustie Golf Links have?', 'o' => array( '1', '2', '3', '5' ), 'a' => 2, 'e' => 'Carnoustie Golf Links has three courses, as listed on its own website and in our checked listing.', 'dir' => 20852, 'field' => array( 'course_count', '3' ) ),
		),
		'medium' => array(
			array( 'q' => 'In which year was the first Open played?', 'o' => array( '1744', '1860', '1873', '1920' ), 'a' => 1, 'e' => 'The first Open was played at Prestwick on 17 October 1860.', 'src' => 'o1860' ),
			array( 'q' => 'What did the winner of the early Opens receive?', 'o' => array( 'A silver claret jug', 'A leather Challenge Belt', 'A gold medal only', 'A silver club' ), 'a' => 1, 'e' => 'When The Open began in 1860, the winner was presented with the Challenge Belt, made of Moroccan leather with a silver buckle.', 'src' => 'oabout' ),
			array( 'q' => 'In which year was The Open not played, after the Belt was won outright?', 'o' => array( '1861', '1871', '1881', '1891' ), 'a' => 1, 'e' => 'The Belt became a winner’s property after three wins in a row in 1870. With no prize to present, The Open was not played in 1871.', 'src' => 'oabout' ),
			array( 'q' => 'Lateral relief (within two club-lengths) is allowed from which kind of penalty area?', 'o' => array( 'Yellow only', 'Red only', 'Both red and yellow', 'Neither' ), 'a' => 1, 'e' => 'Lateral relief is an option for a red penalty area only.', 'src' => 'r17' ),
			array( 'q' => 'You declare your ball unplayable in a bush. What is the usual penalty?', 'o' => array( 'No penalty', 'One stroke', 'Two strokes', 'Loss of the hole' ), 'a' => 1, 'e' => 'Unplayable ball relief normally costs one penalty stroke, using one of three options.', 'src' => 'r19' ),
			array( 'q' => 'What is the recommended most time to take for a stroke when it is your turn?', 'o' => array( '20 seconds', '40 seconds', '60 seconds', '2 minutes' ), 'a' => 1, 'e' => 'It is recommended that a player makes the stroke in no more than 40 seconds, and usually more quickly than that.', 'src' => 'r5' ),
			array( 'q' => 'In which form of play are you encouraged to play “ready golf” (out of turn, safely)?', 'o' => array( 'Match play', 'Stroke play', 'Both', 'Neither' ), 'a' => 1, 'e' => 'In stroke play there is no penalty for playing out of turn, and players are allowed and encouraged to play ready golf in a safe and responsible way.', 'src' => 'r6' ),
			array( 'q' => 'Free relief for a ball embedded in its own pitch-mark is allowed where?', 'o' => array( 'In a bunker', 'In a penalty area', 'In the general area', 'Anywhere on the course' ), 'a' => 2, 'e' => 'Relief for an embedded ball is allowed only when the ball is embedded in the general area.', 'src' => 'r16' ),
			array( 'q' => 'How many holes did the Old Course at St Andrews have before 1764?', 'o' => array( '9', '12', '18', '22' ), 'a' => 3, 'e' => 'In 1764 the course had 22 holes. That year the members decided to reduce it to 18.', 'src' => 'sa18' ),
			array( 'q' => 'Royal Portrush Golf Club is in which county?', 'o' => array( 'County Down', 'County Antrim', 'County Londonderry', 'County Armagh' ), 'a' => 1, 'e' => 'Royal Portrush is in Portrush, County Antrim, as recorded in our checked listing from the club’s own website.', 'dir' => 18983, 'field' => array( 'county', 'County Antrim' ) ),
			array( 'q' => 'How many courses does Gleneagles list?', 'o' => array( '2', '3', '4', '6' ), 'a' => 2, 'e' => 'Gleneagles has four courses (three 18-hole courses and a 9-hole course), as recorded in our checked listing from its own website.', 'dir' => 20854, 'field' => array( 'course_count', '4' ) ),
		),
		'hard' => array(
			array( 'q' => 'How many holes did Prestwick’s course have for the first Open in 1860?', 'o' => array( '9', '12', '18', '22' ), 'a' => 1, 'e' => 'The first Open was played over Prestwick’s 12-hole course.', 'src' => 'o1860' ),
			array( 'q' => 'How many professionals played in the first Open?', 'o' => array( '8', '16', '32', '64' ), 'a' => 0, 'e' => 'Eight professionals assembled for the first Open in 1860, playing for the Belt rather than prize money.', 'src' => 'o1860' ),
			array( 'q' => 'In which year was the Claret Jug first presented to a winner?', 'o' => array( '1860', '1870', '1873', '1927' ), 'a' => 2, 'e' => 'The Golf Champion Trophy, hallmarked 1873, was first presented to the 1873 winner.', 'src' => 'oabout' ),
			array( 'q' => 'Where was the Claret Jug made?', 'o' => array( 'London', 'Edinburgh', 'Glasgow', 'Birmingham' ), 'a' => 1, 'e' => 'It was made by Mackay Cunningham & Company of Edinburgh.', 'src' => 'oabout' ),
			array( 'q' => 'How much did each of the three host clubs pay towards the new trophy in 1872?', 'o' => array( '£5', '£10', '£25', '£100' ), 'a' => 1, 'e' => 'Prestwick, the Honourable Company of Edinburgh Golfers and The Royal and Ancient Golf Club each contributed £10.', 'src' => 'oabout' ),
			array( 'q' => 'In which year was all responsibility for The Open handed to The Royal and Ancient Golf Club?', 'o' => array( '1860', '1897', '1920', '1954' ), 'a' => 2, 'e' => 'In 1920 all responsibility for The Open was handed over to The Royal and Ancient Golf Club.', 'src' => 'oabout' ),
			array( 'q' => 'How many “Articles and Laws in Playing at Golf” were in the earliest known written rules (1744)?', 'o' => array( '10', '13', '18', '21' ), 'a' => 1, 'e' => 'The Gentlemen Golfers drew up 13 Articles and Laws in Playing at Golf, the earliest known written rules.', 'src' => 'nls' ),
			array( 'q' => 'The 1744 rules were written for a competition on which links?', 'o' => array( 'Leith Links', 'St Andrews Links', 'Prestwick', 'Musselburgh' ), 'a' => 0, 'e' => 'Edinburgh Town Council gave a silver club for a new annual competition on Leith Links, and the golfers wrote the rules for it.', 'src' => 'nls' ),
			array( 'q' => 'In which year did the Old Course at St Andrews go from 22 holes to 18?', 'o' => array( '1744', '1764', '1834', '1860' ), 'a' => 1, 'e' => 'The decision was made on 4 October 1764 by the Society of St Andrews Golfers.', 'src' => 'sa18' ),
			array( 'q' => 'How many double greens does the Old Course have today?', 'o' => array( '4', '7', '9', '11' ), 'a' => 1, 'e' => 'The current layout has seven double greens and four single greens.', 'src' => 'sa18' ),
			array( 'q' => 'In which year did the Honourable Company buy the land that became Muirfield?', 'o' => array( '1744', '1836', '1891', '1920' ), 'a' => 2, 'e' => 'In 1891 the Honourable Company bought The Howes at Dirleton, which became Muirfield.', 'src' => 'hceg' ),
			array( 'q' => 'In stroke play, what happens if you return a score for a hole lower than you actually took?', 'o' => array( 'One-stroke penalty', 'Two-stroke penalty', 'Disqualification', 'Nothing if it was a mistake' ), 'a' => 2, 'e' => 'If a returned hole score is lower than the actual score, the player is disqualified (with an exception for penalties they did not know about).', 'src' => 'r3' ),
		),
		'rules-for-beginners' => array(
			array( 'q' => 'Who is responsible for applying your penalties if you break a rule?', 'o' => array( 'Only a referee', 'You are', 'The club professional', 'Nobody, unless someone complains' ), 'a' => 1, 'e' => 'You are responsible for applying your own penalties if you breach a rule.', 'src' => 'r1' ),
			array( 'q' => 'What is one of the central principles of golf?', 'o' => array( 'Always move your ball to a better spot', 'Play the course as you find it and the ball as it lies', 'Only count your good shots', 'The fastest player always goes first' ), 'a' => 1, 'e' => 'Rule 1 starts with: play the course as you find it and play the ball as it lies.', 'src' => 'r1' ),
			array( 'q' => 'Playing in the spirit of the game means…', 'o' => array( 'Winning at all costs', 'Acting with integrity and showing consideration to others', 'Never speaking on the course', 'Using as many clubs as you like' ), 'a' => 1, 'e' => 'All players are expected to act with integrity and show consideration to others.', 'src' => 'r1' ),
			array( 'q' => 'You must start each hole by playing from where?', 'o' => array( 'Anywhere near the tee', 'Inside the teeing area', 'The middle of the fairway', 'Wherever your group agrees' ), 'a' => 1, 'e' => 'A player must start each hole by playing a ball from anywhere inside the teeing area.', 'src' => 'r6' ),
			array( 'q' => 'After everyone has teed off, who usually plays next?', 'o' => array( 'The youngest player', 'The player whose ball is farthest from the hole', 'The player whose ball is nearest the hole', 'Whoever is ready, in match play' ), 'a' => 1, 'e' => 'After the tee shots, the order of play is based on which ball is farthest from the hole.', 'src' => 'r6' ),
			array( 'q' => 'In a bunker, can you touch the sand with your club in a practice swing?', 'o' => array( 'Yes, always', 'No', 'Only once', 'Only if the sand is wet' ), 'a' => 1, 'e' => 'You must not touch the sand with your club in a practice swing or in the backswing for your stroke.', 'src' => 'r12' ),
			array( 'q' => 'On the putting green, may you repair ball marks and spike marks?', 'o' => array( 'Yes', 'No, never', 'Only after you have putted', 'Only your own ball marks' ), 'a' => 0, 'e' => 'You may repair damage on the putting green, such as ball marks and shoe damage like spike marks.', 'src' => 'r13' ),
			array( 'q' => 'During a competition, may you give advice to another player in it?', 'o' => array( 'Yes, any time', 'No', 'Only on the green', 'Only if they ask' ), 'a' => 1, 'e' => 'During a round, a player must not give advice to anyone in the competition who is playing on the course.', 'src' => 'r10' ),
			array( 'q' => 'Does the 14-club limit include clubs your caddie carries for you?', 'o' => array( 'Yes', 'No', 'Only putters', 'Only in match play' ), 'a' => 0, 'e' => 'The limit includes all clubs carried by or for the player.', 'src' => 'r4' ),
			array( 'q' => 'Your putt hits the flagstick you left in the hole. What is the penalty?', 'o' => array( 'One stroke', 'Two strokes', 'No penalty', 'You must replay the putt' ), 'a' => 2, 'e' => 'If you putt with the flagstick left in and the ball hits it, there is normally no penalty.', 'src' => 'r13' ),
		),
	);
	$rows = $Q[ $set ] ?? array();
	foreach ( $rows as &$r ) {
		if ( ! empty( $r['dir'] ) ) {
			$r['s']  = dirs_quiz_dir_src( (int) $r['dir'] );
			// 0.3.74: a course waiting for a later launch wave keeps its club-website source but gets no "Our listing" link.
			$pub     = 'publish' === get_post_status( (int) $r['dir'] );
			$r['sn'] = get_the_title( (int) $r['dir'] ) . ( $pub ? ' (club website, from our checked listing)' : ' (club website)' );
			$r['l']  = $pub ? get_permalink( (int) $r['dir'] ) : '';
			if ( ! $pub ) {
				$r['e'] = preg_replace( array( '/ and in our checked listing/u', '/in our checked listing from (the club’s|its) own website/u' ), array( '', 'on $1 own website' ), $r['e'] );
			}
		} else {
			list( $r['s'], $r['sn'] ) = dirs_quiz_src( $r['src'] );
		}
	}
	return $rows;
}
/** The club's own source URL stored on its checked listing. */
function dirs_quiz_dir_src( $id ) {
	global $wpdb;
	return (string) $wpdb->get_var( $wpdb->prepare( 'SELECT source_url FROM ' . dirs_table() . ' WHERE post_id = %d', $id ) ); // phpcs:ignore
}
