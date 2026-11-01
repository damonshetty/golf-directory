<?php
/**
 * 0.3.35 Golf quizzes and games (Damon, 27 Oct 2026; local only until he says yes). Lessons from Carp's quiz/games.
 *  /quizzes/                      hub: quizzes + the daily game + "Which course suits you?" (no "Coming soon" cards)
 *  /quizzes/{easy|medium|hard|rules-for-beginners}/   ~10 sourced questions each (inc/quiz-data.php)
 *  /quizzes/which-course/         short form -> real directory venues near a town or postcode (server-side, nothing stored)
 *  /games/guess-the-course/       daily puzzle, same course for everyone each UK day (assets/js/guess.js)
 *  /games/guess-the-course/data.json   the checked course list the game guesses from (GET only)
 *  /games/                        301 -> /quizzes/
 * No accounts, cookies or analytics on these pages; quiz scores, streaks and the sound setting stay in the visitor's
 * browser (localStorage). No prizes, chat or real people's names. Art is drawn SVG; sound is off by default.
 */
defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/quiz-data.php';

function dirs_quiz_url( $slug = '' ) { return home_url( '/quizzes/' . ( $slug ? $slug . '/' : '' ) ); }
function dirs_game_url() { return home_url( '/games/guess-the-course/' ); }

add_action( 'parse_request', function ( $wp ) {
	$r = (string) $wp->request;
	if ( preg_match( '#^quizzes(?:/([a-z0-9-]+))?/?$#', $r, $m ) ) {
		$wp->query_vars = array( 'dirs_quiz' => $m[1] ?? '' ? $m[1] : '_index' );
	} elseif ( preg_match( '#^games(?:/(guess-the-course)(/data\.json)?)?/?$#', $r, $m ) ) {
		$wp->query_vars = array( 'dirs_quiz' => empty( $m[1] ) ? '_games' : ( empty( $m[2] ) ? '_guess' : '_guessdata' ) );
	}
}, 5 );
add_filter( 'query_vars', function ( $v ) { $v[] = 'dirs_quiz'; return $v; } );
add_filter( 'dirs_lean_js', function ( $l ) { return $l || '' !== (string) get_query_var( 'dirs_quiz' ); } );

/* ---------- shared bits ---------- */
function dirs_quiz_crumbs( $items ) {
	$h = '<nav class="ds-crumb" aria-label="Breadcrumb"><a href="' . esc_url( home_url( '/' ) ) . '">Home</a> <span aria-hidden="true">›</span> ';
	$n = count( $items );
	foreach ( $items as $i => $it ) {
		$h .= $i < $n - 1 ? '<a href="' . esc_url( $it[1] ) . '">' . esc_html( $it[0] ) . '</a> <span aria-hidden="true">›</span> ' : '<span aria-current="page">' . esc_html( $it[0] ) . '</span>';
	}
	return $h . '</nav>';
}
/** Small drawn SVG art (no photos): flag on a green, a scorecard, a compass, a signpost. */
function dirs_quiz_art( $k, $w = 72 ) {
	$a = array(
		'flag'  => '<ellipse cx="40" cy="62" rx="34" ry="10" fill="#3f8f4f"/><ellipse cx="44" cy="62" rx="5" ry="2" fill="#123"/><path d="M44 62V12" stroke="#333" stroke-width="3"/><path d="M45 13l22 8-22 8z" fill="#d6452f"/><circle cx="22" cy="58" r="4" fill="#fff" stroke="#999"/>',
		'card'  => '<rect x="12" y="8" width="56" height="62" rx="6" fill="#fff" stroke="#28553a" stroke-width="3"/><path d="M20 22h40M20 34h40M20 46h40M20 58h24" stroke="#28553a" stroke-width="3" stroke-linecap="round"/><path d="M50 52l6 6 10-14" stroke="#1f7a3a" stroke-width="4" fill="none" stroke-linecap="round"/>',
		'pin'   => '<circle cx="40" cy="40" r="30" fill="#e8f3ea" stroke="#28553a" stroke-width="3"/><path d="M40 16l7 24h-14z" fill="#d6452f"/><path d="M40 64l-7-24h14z" fill="#28553a"/><circle cx="40" cy="40" r="4" fill="#fff"/>',
		'sign'  => '<path d="M38 74V10" stroke="#6b4a24" stroke-width="5"/><path d="M14 16h44l8 8-8 8H14z" fill="#3f8f4f"/><path d="M62 40H18l-8 8 8 8h44z" fill="#e0a92a"/>',
	);
	return '<svg class="gq-art" viewBox="0 0 80 80" width="' . (int) $w . '" height="' . (int) $w . '" aria-hidden="true" focusable="false">' . ( $a[ $k ] ?? $a['flag'] ) . '</svg>';
}
/** Print a full page; no analytics, title under 60, description, canonical, optional robots noindex. */
function dirs_quiz_page( $title, $desc, $url, $html, $js = array(), $noindex = false, $ld = null ) {
	add_filter( 'pre_get_document_title', function () use ( $title ) { return $title; }, 2000 );
	remove_action( 'wp_head', 'blockstrap_default_meta_description' );
	remove_action( 'wp_head', 'rel_canonical' );
	if ( $noindex ) {
		add_filter( 'wp_robots', function ( $r ) { $r['noindex'] = true; unset( $r['index'] ); if ( empty( $r['nofollow'] ) ) { $r['follow'] = true; } return $r; }, 999 );
	}
	add_action( 'wp_head', function () use ( $title, $desc, $url, $ld ) {
		printf( '<meta name="description" content="%s">' . "\n", esc_attr( $desc ) );
		printf( '<link rel="canonical" href="%s">' . "\n", esc_url( $url ) );
		printf( '<meta property="og:title" content="%s">' . "\n" . '<meta property="og:description" content="%s">' . "\n" . '<meta property="og:url" content="%s">' . "\n" . '<meta property="og:type" content="website">' . "\n", esc_attr( $title ), esc_attr( $desc ), esc_url( $url ) );
		if ( $ld ) {
			echo '<script type="application/ld+json">' . dirs_json_script( $ld ) . "</script>\n"; // phpcs:ignore
		}
	}, 3 );
	add_action( 'wp_enqueue_scripts', function () use ( $js ) {
		list( $u, $v ) = dirs_asset( 'assets/css/games.css' );
		wp_enqueue_style( 'dirs-games', $u, array(), $v );
		foreach ( $js as $h => $x ) {
			dirs_enqueue_js( $h, $x[0], array() );
			if ( ! empty( $x[1] ) ) {
				wp_add_inline_script( $h, 'window.GQ=' . dirs_json_script( $x[1] ) . ';', 'before' );
			}
		}
	}, 30 );
	status_header( 200 );
	nocache_headers();
	$out  = do_blocks( '<!-- wp:template-part {"slug":"header","tagName":"header","className":"site-header ds-site-header"} /-->' );
	$out .= '<main class="wp-block-group ds-main" id="main">' . $html . '</main>';
	$out .= do_blocks( '<!-- wp:dirs/site-footer /-->' );
	echo '<!DOCTYPE html><html ' . get_language_attributes() . '><head><meta charset="' . esc_attr( get_bloginfo( 'charset' ) ) . '">'; // phpcs:ignore
	echo '<meta name="viewport" content="width=device-width, initial-scale=1">';
	echo '<title>' . esc_html( wp_get_document_title() ) . '</title>';
	wp_head();
	echo '</head><body class="' . esc_attr( implode( ' ', get_body_class( 'ds-listing-body ds-games-page' ) ) ) . '">';
	wp_body_open();
	echo $out; // phpcs:ignore -- escaped when built
	wp_footer();
	echo '</body></html>';
	exit;
}
function dirs_quiz_title( $t ) {
	$full = $t . ' | ' . dirs_site_name();
	return mb_strlen( $full ) <= (int) dirs_cfg( 'seo.title_max', 59 ) ? $full : $t;
}

/* ---------- Guess the course: the checked pool ---------- */
/**
 * Golf courses with checked official-site data only: main kind golf, holes known, a pin, a county, source_type
 * official_site and a last-checked date; closed venues excluded. Row: [id, name, town, county, nation, holes, courses,
 * links 0/1, lat, lon]. Ordered by post id so the daily pick is stable. Cached 6 hours.
 */
function dirs_guess_pool() {
	$c = get_transient( 'dirs_guess_pool_v1' );
	if ( is_array( $c ) ) {
		return $c;
	}
	global $wpdb;
	$rows = $wpdb->get_results( 'SELECT d.post_id, d.post_title, d.city, d.county, d.country, d.holes, d.course_count, d.latitude, d.longitude, d.post_category, d.default_category FROM ' . dirs_join() . " WHERE d.source_type = 'official_site' AND d.last_checked IS NOT NULL AND d.last_checked <> '' AND d.holes IS NOT NULL AND d.holes <> '' AND d.county <> '' AND d.latitude <> '' AND d.longitude <> '' ORDER BY d.post_id", ARRAY_A ); // phpcs:ignore
	$nat  = array( 'England', 'Scotland', 'Wales', 'Northern Ireland' );
	$out  = array();
	foreach ( (array) $rows as $r ) {
		if ( 'golf' !== dirs_primary_kind( $r ) ) {
			continue;
		}
		$h = max( array_map( 'intval', explode( ',', (string) $r['holes'] ) ) );
		$n = array_search( $r['country'], $nat, true );
		if ( $h < 9 || false === $n ) {
			continue;
		}
		$out[] = array( (int) $r['post_id'], html_entity_decode( $r['post_title'], ENT_QUOTES ), (string) $r['city'], (string) $r['county'], (int) $n, $h, max( 1, (int) $r['course_count'] ), 'links' === dirs_type_key( $r ) ? 1 : 0, round( (float) $r['latitude'], 3 ), round( (float) $r['longitude'], 3 ) );
	}
	set_transient( 'dirs_guess_pool_v1', $out, 6 * HOUR_IN_SECONDS );
	return $out;
}
add_action( 'save_post_gd_place', function () { delete_transient( 'dirs_guess_pool_v1' ); } );

/* ---------- Which course suits you? ---------- */
function dirs_suits_wants() {
	return array(
		'course' => array( 'A full golf course', 'golf' ),
		'short'  => array( 'A short course (par 3 or pitch and putt)', 'pitch' ),
		'range'  => array( 'A driving range to practise', 'range' ),
		'fun'    => array( 'Fun for the family (crazy golf or footgolf)', 'crazy,footgolf' ),
	);
}
/** Up to $max open venues within 25 miles of $lat/$lon matching the answers, nearest first, each with reasons. */
function dirs_suits_find( $lat, $lon, $want, $budget, $stay, $links, $max = 6 ) {
	global $wpdb;
	$dl  = 25 / 69.0;
	$dn  = 25 / ( 69.0 * max( 0.2, cos( deg2rad( $lat ) ) ) );
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT d.post_id, d.post_title, d.city, d.county, d.holes, d.green_fee_from, d.stays, d.latitude, d.longitude, d.post_category, d.default_category, d.last_checked FROM ' . dirs_join() . ' WHERE d.latitude BETWEEN %f AND %f AND d.longitude BETWEEN %f AND %f', $lat - $dl, $lat + $dl, $lon - $dn, $lon + $dn ), ARRAY_A ); // phpcs:ignore
	$kinds = explode( ',', dirs_suits_wants()[ $want ][1] ?? 'golf' );
	$out   = array();
	foreach ( (array) $rows as $r ) {
		$rk = dirs_row_kinds( $r );
		if ( ! array_intersect( $kinds, $rk ) ) {
			continue;
		}
		$why = array();
		if ( 'course' === $want ) {
			if ( 'golf' !== dirs_primary_kind( $r ) ) {
				continue;
			}
			if ( $budget && ( null === $r['green_fee_from'] || (float) $r['green_fee_from'] > $budget ) ) {
				continue;
			}
			if ( $links && 'links' !== dirs_type_key( $r ) ) {
				continue;
			}
			if ( $r['holes'] ) {
				$why[] = str_replace( ',', ' and ', $r['holes'] ) . ' holes';
			}
			if ( null !== $r['green_fee_from'] && (float) $r['green_fee_from'] > 0 ) {
				$why[] = 'green fees from ' . dirs_gbp( $r['green_fee_from'] );
			}
			if ( $links ) {
				$why[] = 'links';
			}
		}
		if ( $stay ) {
			if ( '' === (string) $r['stays'] ) {
				continue;
			}
			$why[] = 'places to stay on site';
		}
		$mi    = dirs_near_mi( $lat, $lon, (float) $r['latitude'], (float) $r['longitude'] );
		if ( $mi > 25 ) {
			continue;
		}
		$out[] = array( 'id' => (int) $r['post_id'], 'name' => html_entity_decode( $r['post_title'], ENT_QUOTES ), 'town' => $r['city'], 'mi' => $mi, 'why' => $why, 'chk' => (string) $r['last_checked'], 'kind' => dirs_vtype( $r ) );
	}
	usort( $out, function ( $a, $b ) { return $a['mi'] <=> $b['mi']; } );
	return array_slice( $out, 0, $max );
}

/* ---------- renderers ---------- */
function dirs_quiz_render_hub() {
	$h  = '<div class="ds gq"><div class="ds-wrap">' . dirs_quiz_crumbs( array( array( 'Quizzes and games', '' ) ) );
	$h .= '<h1>Golf quizzes and games</h1><p class="gq-lead">Free golf quizzes and a daily course puzzle. Play on your phone, with no sign-up.</p>';
	$h .= '<div class="gq-intro"><p>Test what you know about the Rules of Golf, The Open and famous UK courses. Every answer links to where it comes from: The R&amp;A’s Rules of Golf, The Open’s own history pages, the clubs’ own websites, or the facts we have checked for this directory.</p><p>There are no accounts, chat, prizes or adverts. Scores and streaks are saved on your own device only.</p></div>';
	$h .= '<a class="gq-feature" href="' . esc_url( dirs_game_url() ) . '">' . dirs_quiz_art( 'pin', 80 ) . '<span><span class="gq-tag">New puzzle every day</span><b class="gq-ft">Guess the course</b><span>Find today’s mystery course in six guesses using distance, direction, county and holes.</span><span class="gq-go">Play today’s puzzle ›</span></span></a>';
	$h .= '<h2>Quizzes</h2><ul class="gq-cards">';
	foreach ( dirs_quiz_sets() as $s => $x ) {
		$n  = count( dirs_quiz_questions( $s ) );
		$h .= '<li><a href="' . esc_url( dirs_quiz_url( $s ) ) . '">' . dirs_quiz_art( 'rules-for-beginners' === $s ? 'flag' : 'card', 56 ) . '<span><b>' . esc_html( $x['title'] ) . '</b><span>' . esc_html( $x['blurb'] ) . '</span><span class="gq-meta">' . esc_html( $n . ' ' . dirs_plural( $n, 'question', 'questions' ) ) . '</span></span></a></li>';
	}
	$h .= '<li><a href="' . esc_url( dirs_quiz_url( 'which-course' ) ) . '">' . dirs_quiz_art( 'sign', 56 ) . '<span><b>Which course suits you?</b><span>Answer three quick questions and we’ll suggest real venues near you.</span><span class="gq-meta">3 questions</span></span></a></li>';
	$h .= '</ul>';
	if ( function_exists( 'dirs_learn_url' ) ) {
		$h .= '<h2>Learn the rules</h2><a class="gq-feature" href="' . esc_url( dirs_learn_url() ) . '">' . dirs_quiz_art( 'flag', 80 ) . '<span><b class="gq-ft">Learn golf: interactive lessons</b><span>' . esc_html( count( dirs_learn_lessons() ) ) . ' short lessons for beginners, improvers and advanced players, each with a drill and a 3-question check.</span><span class="gq-go">Start learning ›</span></span></a>';
	}
	return $h . '</div></div>';
}

function dirs_quiz_render_set( $s ) {
	$x  = dirs_quiz_sets()[ $s ];
	$qs = dirs_quiz_questions( $s );
	$h  = '<div class="ds gq"><div class="ds-wrap">' . dirs_quiz_crumbs( array( array( 'Quizzes and games', dirs_quiz_url() ), array( $x['short'], '' ) ) );
	$h .= '<div class="gq-head"><h1>' . esc_html( $x['title'] ) . '</h1><div class="gq-tools"><button type="button" class="gq-ib" data-snd aria-pressed="false" aria-label="Sound off" hidden>🔇</button><button type="button" class="gq-ib" data-how aria-label="How to play" hidden>?</button></div></div>';
	$h .= '<p class="gq-lead">' . esc_html( $x['blurb'] . ' ' . count( $qs ) . ' ' . dirs_plural( count( $qs ), 'question', 'questions' ) . ', each with its source.' ) . '</p>';
	if ( 'rules-for-beginners' === $s ) {
		$h .= '<p class="gq-note">New to golf? Clubs often run junior and beginner sessions, and each club has its own junior rules. Check the club’s website before you go.</p>';
	}
	$h .= '<div class="gq-quiz" data-quiz="' . esc_attr( $s ) . '"><p class="gq-prog" aria-live="polite"></p><ol class="gq-qs">';
	foreach ( $qs as $i => $q ) {
		$h .= '<li class="gq-q" data-a="' . (int) $q['a'] . '"><fieldset><legend><span class="gq-qn">Question ' . ( $i + 1 ) . '</span> ' . esc_html( $q['q'] ) . '</legend><ul class="gq-opts">';
		foreach ( $q['o'] as $j => $o ) {
			$h .= '<li><button type="button" class="gq-opt" data-i="' . (int) $j . '" disabled>' . esc_html( $o ) . '</button></li>';
		}
		$h .= '</ul><details class="gq-ans"><summary>Show the answer</summary><p><b>Answer: ' . esc_html( $q['o'][ $q['a'] ] ) . '.</b> ' . esc_html( $q['e'] ) . '</p><p class="gq-src">Source: <a href="' . esc_url( $q['s'] ) . '" rel="noopener" target="_blank">' . esc_html( $q['sn'] ) . '</a>' . ( ! empty( $q['l'] ) ? ' · <a href="' . esc_url( $q['l'] ) . '">Our listing</a>' : '' ) . '</p></details></fieldset></li>';
	}
	$h .= '</ol><div class="gq-end" hidden></div></div>';
	$h .= dirs_quiz_how( 'quiz' );
	$h .= '<p class="gq-more"><a href="' . esc_url( dirs_quiz_url() ) . '">More quizzes and games ›</a></p>';
	return $h . '</div></div>';
}

function dirs_quiz_how( $which ) {
	if ( 'quiz' === $which ) {
		$b = '<ol><li>Read the question and tap the answer you think is right.</li><li>You’ll see <b>✓ Correct</b> or <b>✗ Not quite</b> straight away, with the right answer, a short explanation and a link to the source.</li><li>Tap <b>Next question</b> to carry on. Your score shows at the end.</li></ol><p>Your best score is saved on this device only. Sound is off unless you turn it on.</p>';
		$t = 'Start the quiz';
	} else {
		$b = '<ol><li>There’s one mystery golf course each day, the same for everyone. We tell you which nation it’s in.</li><li>Type a course name and pick it from the list. You have <b>6 guesses</b>.</li><li>Each guess shows how far away the mystery course is and which way to go (for example <b>32 mi ↗ NE</b>).</li><li>It also shows whether the <b>county</b>, the number of <b>holes</b>, the number of <b>courses</b> and <b>links</b> match:<br><b>✓</b> match &nbsp; <b>≈</b> same nation, different county &nbsp; <b>↑</b> mystery has more &nbsp; <b>↓</b> mystery has fewer &nbsp; <b>✗</b> no match &nbsp; <b>★</b> within 25 miles</li></ol><p>Every clue comes from facts we checked on the clubs’ own websites. Win to keep your streak going. Stats stay on this device.</p>';
		$t = 'Let’s play';
	}
	return '<dialog class="gq-dlg" id="gq-how" aria-labelledby="gq-how-h"><div class="gq-dtop">' . dirs_quiz_art( 'quiz' === $which ? 'card' : 'pin', 56 ) . '<h2 id="gq-how-h">How to play</h2></div>' . $b . '<button type="button" class="gq-btn" data-close>' . esc_html( $t ) . '</button></dialog>';
}

function dirs_quiz_render_guess() {
	$h  = '<div class="ds gq"><div class="ds-wrap">' . dirs_quiz_crumbs( array( array( 'Quizzes and games', dirs_quiz_url() ), array( 'Guess the course', '' ) ) );
	$h .= '<div class="gq-head"><h1>Guess the course <small id="gg-no"></small></h1><div class="gq-tools"><button type="button" class="gq-ib" data-snd aria-pressed="false" aria-label="Sound off">🔇</button><button type="button" class="gq-ib" id="gg-st" aria-label="Your stats">📊</button><button type="button" class="gq-ib" data-how aria-label="How to play">?</button></div></div>';
	$h .= '<p class="gq-lead">One mystery UK golf course a day. Six guesses. <span id="gg-hint"></span></p>';
	$h .= '<div class="gg-in"><label for="gg-q" class="gq-lbl">Your guess</label><div class="gg-row"><input id="gg-q" type="text" autocomplete="off" spellcheck="false" placeholder="Start typing a course name" role="combobox" aria-expanded="false" aria-controls="gg-list" aria-autocomplete="list" disabled><button type="button" class="gq-btn" id="gg-go" disabled>Guess</button></div><ul id="gg-list" role="listbox" hidden></ul><p class="gg-left" id="gg-left" aria-live="polite">Loading today’s puzzle…</p></div>';
	$h .= '<div class="gg-tbl" role="table" aria-label="Your guesses"><div class="gg-tr gg-th" role="row"><span role="columnheader">Course</span><span role="columnheader">Distance</span><span role="columnheader">County</span><span role="columnheader">Holes</span><span role="columnheader">Courses</span><span role="columnheader">Links</span></div><div id="gg-rows" role="rowgroup" aria-live="polite"></div></div>';
	$h .= '<div class="gq-end" id="gg-done" hidden></div><noscript><p>Guess the course needs JavaScript turned on.</p></noscript>';
	$h .= '<p class="gq-note">Clues use facts checked on each club’s own website. Your streak is saved on this device only.</p>';
	$h .= dirs_quiz_how( 'guess' );
	$h .= '<dialog class="gq-dlg" id="gg-stats" aria-labelledby="gg-stats-h"><h2 id="gg-stats-h">Your stats</h2><div id="gg-stbody"></div><button type="button" class="gq-btn" data-close>Close</button></dialog>';
	$h .= '<p class="gq-more"><a href="' . esc_url( dirs_quiz_url() ) . '">More quizzes and games ›</a></p>';
	return $h . '</div></div>';
}

function dirs_quiz_render_suits( &$noindex ) {
	$near   = isset( $_GET['near'] ) ? sanitize_text_field( wp_unslash( $_GET['near'] ) ) : ''; // phpcs:ignore
	$want   = isset( $_GET['want'] ) && isset( dirs_suits_wants()[ $_GET['want'] ] ) ? (string) $_GET['want'] : ''; // phpcs:ignore
	$budget = isset( $_GET['budget'] ) ? min( 500, max( 0, (int) $_GET['budget'] ) ) : 0; // phpcs:ignore
	$stay   = ! empty( $_GET['stay'] ); // phpcs:ignore
	$links  = ! empty( $_GET['links'] ); // phpcs:ignore
	$noindex = '' !== $near || '' !== $want;
	$h  = '<div class="ds gq"><div class="ds-wrap">' . dirs_quiz_crumbs( array( array( 'Quizzes and games', dirs_quiz_url() ), array( 'Which course suits you?', '' ) ) );
	$h .= '<h1>Which course suits you?</h1><p class="gq-lead">Three quick questions, then we’ll suggest real venues from our directory near you.</p>';
	$h .= '<form class="gq-form" method="get" action="' . esc_url( dirs_quiz_url( 'which-course' ) ) . '">';
	$h .= '<fieldset><legend>1. What would you like to play?</legend>';
	foreach ( dirs_suits_wants() as $k => $w ) {
		$h .= '<label class="gq-choice"><input type="radio" name="want" value="' . esc_attr( $k ) . '"' . checked( $want ? $want : 'course', $k, false ) . '> <span>' . esc_html( $w[0] ) . '</span></label>';
	}
	$h .= '</fieldset><fieldset><legend>2. Anything else? <span class="gq-opt-l">(optional)</span></legend>';
	$h .= '<label class="gq-choice" for="gq-b"><span>Top green fee (courses only)</span><select id="gq-b" name="budget"><option value="0">Any price</option>';
	foreach ( array( 25, 40, 60, 100 ) as $b ) {
		$h .= '<option value="' . $b . '"' . selected( $budget, $b, false ) . '>Up to £' . $b . '</option>';
	}
	$h .= '</select></label><label class="gq-choice"><input type="checkbox" name="links" value="1"' . checked( $links, true, false ) . '> <span>A links course</span></label><label class="gq-choice"><input type="checkbox" name="stay" value="1"' . checked( $stay, true, false ) . '> <span>Somewhere to stay on site</span></label></fieldset>';
	$h .= '<fieldset><legend><label for="gq-near">3. Where are you? Town or postcode</label></legend><input id="gq-near" name="near" type="text" value="' . esc_attr( $near ) . '" placeholder="For example Gravesend or CT1" autocomplete="off" required maxlength="60"></fieldset>';
	$h .= '<button class="gq-btn" type="submit">Find my courses</button><p class="gq-note">Your answers are only used to find venues for this page. We don’t save them or set cookies.</p></form>';
	if ( '' !== $near ) {
		$g = dirs_geocode( $near );
		$h .= '<section class="gq-res" aria-labelledby="gq-res-h"><h2 id="gq-res-h">';
		if ( ! $g ) {
			$h .= 'We couldn’t find that place</h2><p>Try a nearby town or the first part of a postcode, such as CT1.</p>';
		} else {
			$res = dirs_suits_find( (float) $g[0], (float) $g[1], $want ? $want : 'course', $budget, $stay, $links );
			if ( ! $res ) {
				$h .= 'Nothing matched within 25 miles of ' . esc_html( $g[2] ) . '</h2><p>Try fewer options, a higher green fee, or a different place.</p>';
			} else {
				$h .= esc_html( 'Our suggestions near ' . $g[2] ) . '</h2><ol class="gq-picks">';
				foreach ( $res as $i => $r ) {
					$h .= '<li><a href="' . esc_url( get_permalink( $r['id'] ) ) . '"><b>' . esc_html( $r['name'] ) . '</b></a><span class="gq-meta">' . esc_html( ltrim( $r['kind'] . ( $r['town'] ? ', ' . $r['town'] : '' ), ', ' ) . ' · ' . dirs_miles_away( $r['mi'] ) ) . '</span>' . ( $r['why'] ? '<span>' . esc_html( ucfirst( implode( ', ', $r['why'] ) ) ) . '</span>' : '' ) . ( $r['chk'] ? '<span class="gq-meta">Checked in ' . esc_html( dirs_month_label( substr( $r['chk'], 0, 10 ) ) ) . '</span>' : '' ) . ( 0 === $i ? '<span class="gq-tag">Best match</span>' : '' ) . '</li>';
				}
				$h .= '</ol><p class="gq-note">Nearest first. Prices and facts come from each venue’s own website; check with the venue before you go.</p>';
			}
		}
		$h .= '</section>';
	}
	$h .= '<p class="gq-more"><a href="' . esc_url( dirs_quiz_url() ) . '">More quizzes and games ›</a></p>';
	return $h . '</div></div>';
}

/* ---------- router ---------- */
add_action( 'template_redirect', function () {
	$v = (string) get_query_var( 'dirs_quiz' );
	if ( '' === $v ) {
		return;
	}
	if ( '_games' === $v ) {
		wp_safe_redirect( dirs_quiz_url(), 301 );
		exit;
	}
	if ( '_guessdata' === $v ) {
		$pool = dirs_guess_pool();
		status_header( 200 );
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'X-Robots-Tag: noindex' );
		header( 'Cache-Control: public, max-age=3600' );
		echo wp_json_encode( array( 'v' => 1, 'nations' => array( 'England', 'Scotland', 'Wales', 'Northern Ireland' ), 'c' => $pool ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		exit;
	}
	$crumb = function ( $name, $url, $mid = true ) {
		$l = array( array( '@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => home_url( '/' ) ) );
		if ( $mid ) {
			$l[] = array( '@type' => 'ListItem', 'position' => 2, 'name' => 'Quizzes and games', 'item' => dirs_quiz_url() );
		}
		$l[] = array( '@type' => 'ListItem', 'position' => count( $l ) + 1, 'name' => $name );
		return array( '@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => $l );
	};
	if ( '_index' === $v ) {
		dirs_quiz_page( dirs_quiz_title( 'Golf quizzes and games' ), 'Free golf quizzes on the rules, The Open and UK courses, plus a daily Guess the course puzzle. Every answer is sourced. No sign-up needed.', dirs_quiz_url(), dirs_quiz_render_hub(), array(), false, $crumb( 'Quizzes and games', '', false ) );
	}
	if ( '_guess' === $v ) {
		dirs_quiz_page( dirs_quiz_title( 'Guess the course: daily golf puzzle' ), 'A free daily golf puzzle: find the mystery UK course in six guesses using distance, direction, county and holes. Same course for everyone each day.', dirs_game_url(), dirs_quiz_render_guess(), array( 'dirs-guess' => array( 'assets/js/guess.js', array( 'data' => home_url( '/games/guess-the-course/data.json' ), 'site' => wp_parse_url( home_url( '/games/guess-the-course/' ), PHP_URL_HOST ) . '/games/guess-the-course/', 'home' => home_url( '/' ) ) ) ), false, $crumb( 'Guess the course', '' ) );
	}
	if ( 'which-course' === $v ) {
		$noidx = false;
		$html  = dirs_quiz_render_suits( $noidx );
		dirs_quiz_page( dirs_quiz_title( 'Which golf course suits you?' ), 'Answer three quick questions and get real golf courses, driving ranges or crazy golf near your town or postcode, from our checked directory.', dirs_quiz_url( 'which-course' ), $html, array(), $noidx, $crumb( 'Which course suits you?', '' ) );
	}
	$sets = dirs_quiz_sets();
	if ( isset( $sets[ $v ] ) ) {
		$x = $sets[ $v ];
		$n = count( dirs_quiz_questions( $v ) );
		dirs_quiz_page( dirs_quiz_title( $x['title'] ), $x['title'] . ': ' . $n . ' free questions. ' . $x['blurb'] . ' Every answer links to an official source.', dirs_quiz_url( $v ), dirs_quiz_render_set( $v ), array( 'dirs-quiz' => array( 'assets/js/quiz.js', array( 'id' => $v ) ) ), false, $crumb( $x['short'], '' ) );
	}
	global $wp_query;
	$wp_query->set_404();
	status_header( 404 );
	nocache_headers();
	include get_query_template( '404' );
	exit;
}, 4 );
