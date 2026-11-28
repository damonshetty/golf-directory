<?php
/** Server-side rendering for the dirs/* blocks. Wording from directory-config.php; every number comes from dirs_home_data(). */
defined( 'ABSPATH' ) || exit;

function dirs_img( $file ) {
	return esc_url( DIRS_URI . '/assets/img/' . $file );
}

/** Is this nav link the current page? (path + query compare) */
function dirs_is_current( $url ) {
	$req = wp_parse_url( home_url( add_query_arg( array() ) ) );
	$u   = wp_parse_url( $url );
	$rp  = untrailingslashit( $req['path'] ?? '' );
	$up  = untrailingslashit( $u['path'] ?? '' );
	return $rp === $up && ( $req['query'] ?? '' ) === ( $u['query'] ?? '' );
}

/** Logo: assets/img/logo.svg (replace with your own; keep it square). */
function dirs_logo_html( $size = 56, $lazy = false ) {
	return sprintf( '<img class="ds-logo" src="%s" width="%d" height="%d" alt="%s"%s>', dirs_img( 'logo.svg' ), (int) $size, (int) $size, esc_attr( dirs_logo_alt() ), $lazy ? ' loading="lazy"' : '' );
}

/* ---------------- Header (every page) ---------------- */
function dirs_render_header() {
	$L    = dirs_links();
	$over = is_front_page();
	$nav  = array( array( ( 'Find a ' . (string) dirs_cfg( 'nouns.one', 'listing' ) ), $L['places'] ) ); // 0.3.1: the header never changes noun
	foreach ( (array) dirs_cfg( 'home.nav', array() ) as $x ) { // array( label, query args )
		$nav[] = array( $x[0], dirs_places_url( $x[1] ) );
	}
	$items = '';
	$done  = false;
	foreach ( $nav as $n ) {
		$cur    = ! $done && dirs_is_current( $n[1] );
		$done   = $done || $cur;
		$items .= sprintf( '<li><a class="ds-pill%s" href="%s"%s>%s</a></li>', $cur ? ' is-on' : '', esc_url( $n[1] ), $cur ? ' aria-current="page"' : '', esc_html( $n[0] ) );
	}
	// Account links: signed out = Sign in + Register; signed in = Your account (+ Sign out in the mobile menu and on the account page).
	$here = home_url( add_query_arg( array() ) );
	if ( is_user_logged_in() ) {
		$aon   = function_exists( 'dirs_is_acct_page' ) && dirs_is_acct_page( 'account' );
		$acct  = sprintf( '<a class="ds-pill ds-me%s" href="%s"%s>%s<span>Your account</span></a>', $aon ? ' is-on' : '', esc_url( dirs_acct_url( 'account' ) ), $aon ? ' aria-current="page"' : '', dirs_icon( 'user' ) );
		$macct = '<li>' . $acct . '</li><li><a class="ds-pill" href="' . esc_url( wp_logout_url( dirs_acct_url( 'signin', array( 'msg' => 'loggedout' ) ) ) ) . '">Sign out</a></li>';
	} else {
		$sin   = dirs_is_acct_page( 'signin' );
		$reg   = dirs_is_acct_page( 'register' );
		$si    = sprintf( '<a class="ds-pill%s" href="%s"%s>Sign in</a>', $sin ? ' is-on' : '', esc_url( ( $sin || $reg ) ? dirs_acct_url( 'signin' ) : wp_login_url( $here ) ), $sin ? ' aria-current="page"' : '' );
		$rg    = sprintf( '<a class="ds-pill ds-reg%s" href="%s"%s>Register</a>', $reg ? ' is-on' : '', esc_url( dirs_acct_url( 'register' ) ), $reg ? ' aria-current="page"' : '' );
		$acct  = '<span class="ds-accg">' . $si . $rg . '</span>';
		$macct = '<li>' . $si . '</li><li>' . $rg . '</li>';
	}
	$add = sprintf( '<a class="ds-btn-gold" href="%s">%s%s</a>', esc_url( $L['add'] ), dirs_icon( 'plus' ), esc_html( (string) dirs_cfg( 'copy.add_listing', 'Add a ' . dirs_n( 'one' ) ) ) );
	ob_start();
	?>
<div class="ds-hdr <?php echo $over ? 'is-over' : 'is-bar'; ?>">
	<div class="ds-wrap ds-hdr-in">
		<a class="ds-brand" href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php echo dirs_logo_html( 56 ); // phpcs:ignore ?><span><?php echo esc_html( dirs_site_name() ); ?></span></a>
		<nav class="ds-nav" aria-label="Main"><ul><?php echo $items; // phpcs:ignore ?></ul></nav>
		<a class="ds-svd<?php echo is_page( 'saved' ) ? ' is-on' : ''; ?>" href="<?php echo esc_url( home_url( '/saved/' ) ); ?>" rel="nofollow" data-ds-savedlink<?php echo is_page( 'saved' ) ? ' aria-current="page"' : ''; ?>><?php echo dirs_tool_icon( 'heart' ); // phpcs:ignore ?><span class="ds-sr">My saved <?php echo esc_html( dirs_n( 'many' ) ); ?></span><span class="ds-svdn" data-ds-savedn hidden></span></a>
		<div class="ds-acts"><?php echo $acct . $add; // phpcs:ignore ?></div>
		<button class="ds-burger" type="button" aria-expanded="false" aria-controls="ds-mnav" aria-label="Open menu"><span class="b"><?php echo dirs_icon( 'burger' ); ?></span><span class="x"><?php echo dirs_icon( 'close' ); ?></span></button>
	</div>
	<nav id="ds-mnav" class="ds-mnav" aria-label="Main (mobile)" hidden>
		<ul><?php echo $items . $macct; // phpcs:ignore ?></ul>
		<?php echo $add; // phpcs:ignore ?>
	</nav>
</div>
	<?php
	return ob_get_clean();
}

/* ---------------- Footer ---------------- */
function dirs_footer_link( $label, $slug ) {
	$p = get_page_by_path( $slug );
	// Link only published pages that are not placeholder text; otherwise plain text until the page is written.
	if ( $p && 'publish' === $p->post_status && false === stripos( $p->post_content, 'ENTER YOUR SITE' ) && false === stripos( $p->post_content, 'DRAFT PLACEHOLDER' ) ) {
		return sprintf( '<a href="%s">%s</a>', esc_url( get_permalink( $p ) ), esc_html( $label ) );
	}
	return sprintf( '<span class="ds-soon" title="Page not published yet">%s</span>', esc_html( $label ) );
}
/** Data credits (config 'credits'): map, postcodes, places, weather. Allowed HTML: links only. */
function dirs_credits_html() {
	$c = array_filter( (array) dirs_cfg( 'credits', array() ) );
	if ( ! dirs_cfg( 'weather.enabled', false ) ) {
		unset( $c['weather'] );
	}
	if ( function_exists( 'dirs_maps_on' ) && ! dirs_maps_on() ) {
		unset( $c['map'] );
	} elseif ( function_exists( 'dirs_maps_mode' ) && 'stadia' === dirs_maps_mode() ) {
		$c['map'] = '&copy; <a href="https://stadiamaps.com/">Stadia Maps</a>, &copy; <a href="https://openmaptiles.org/">OpenMapTiles</a>, &copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>';
	}
	return $c ? '<p class="ds-osm">' . implode( ' · ', array_map( function ( $x ) { return wp_kses( $x, array( 'a' => array( 'href' => array(), 'rel' => array() ) ) ); }, $c ) ) . '</p>' : '';
}
function dirs_render_footer() {
	$L     = dirs_links();
	$legal = '';
	foreach ( (array) dirs_cfg( 'legal.pages', array() ) as $slug => $label ) {
		$legal .= dirs_footer_link( $label, $slug );
	}
	ob_start();
	?>
<footer class="ds-foot">
	<div class="ds-wrap ds-fin">
		<a class="ds-brand ds-fb" href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php echo dirs_logo_html( 42, true ); // phpcs:ignore ?><span><?php echo esc_html( dirs_site_name() ); ?></span></a>
		<nav aria-label="Footer"><a href="<?php echo esc_url( $L['add'] ); ?>"><?php echo esc_html( (string) dirs_cfg( 'copy.add_listing', 'Add a ' . dirs_n( 'one' ) ) ); ?></a><?php echo $legal; // phpcs:ignore ?><?php if ( function_exists( 'dirs_ga_on' ) && dirs_ga_on() ) : // 0.4.0: only when the GA consent banner is on (inc/consent.php) ?><a href="<?php echo esc_url( function_exists( 'dirs_cookie_policy_url' ) ? dirs_cookie_policy_url() : home_url( '/privacy-policy/#analytics' ) ); ?>" data-dirs-cc-open hidden>Cookie settings</a><?php endif; ?></nav>
		<?php echo dirs_credits_html(); // phpcs:ignore ?>
	</div>
	<p class="ds-wrap ds-srcline"><?php echo esc_html( (string) dirs_cfg( 'copy.source_line', '' ) ); ?></p>
	<p class="ds-wrap ds-srcline ds-junior-note"><?php echo esc_html( (string) dirs_cfg( 'copy.junior_note', 'There’s no general UK law on adult accompaniment for golf; each club sets its own rules.' ) ); ?></p><?php // 0.3.36 ?>
</footer>
	<?php
	return ob_get_clean();
}

/* ---------------- Homepage: hero + search ---------------- */
function dirs_stats_html( $d ) {
	// 0.3.1 (decided 8 Oct, Damon may object): each count says what it is ("20 golf courses", "9 driving ranges",
	// "4 crazy golf"); the total ("31 places to play") only when the site lists more than golf courses. No zero counts.
	$h  = '';
	$sn = (array) dirs_cfg( 'home.stats', array() );
	$first = isset( $sn[0] ) ? (int) ( $d['stats'][0] ?? 0 ) : 0;
	if ( ! $sn || (int) $d['total'] > $first ) {
		$h .= sprintf( '<span><b>%s</b>%s</span>', number_format_i18n( $d['total'] ), esc_html( $sn ? (string) dirs_cfg( 'home.stats_total', 'places to play' ) : dirs_n( 'many' ) . ' listed' ) );
	}
	foreach ( $sn as $i => $s ) {
		$n = (int) ( $d['stats'][ $i ] ?? 0 );
		if ( $n < 1 ) {
			continue;
		}
		$h .= sprintf( '<a href="%s"><b>%s</b>%s</a>', esc_url( dirs_args_url( $s[1] ) ), number_format_i18n( $n ), esc_html( $s[0] ) );
	}
	return $h;
}
function dirs_render_home_hero() {
	$d    = dirs_home_data();
	$im   = DIRS_URI . '/assets/img/';
	$hero = is_readable( DIRS_DIR . '/assets/img/hero.webp' );
	$ph   = (string) dirs_cfg( 'copy.search_placeholder', 'Search names, towns or postcodes' );
	$chip = '';
	foreach ( array_slice( (array) dirs_cfg( 'search.chips', array() ), 0, 6 ) as $x ) {
		$chip .= '<a href="' . esc_url( dirs_args_url( $x[1] ) ) . '">' . esc_html( $x[0] ) . '</a>';
	}
	ob_start();
	?>
<section class="ds ds-hero<?php echo $hero ? '' : ' ds-hero-plain'; ?>" aria-labelledby="ds-h1">
	<?php if ( $hero ) : // add assets/img/hero.webp (1280x720) for a photo hero; without it a plain colour band is used ?>
	<img class="ds-hero-bg" src="<?php echo esc_url( $im . 'hero.webp' ); ?>" width="1280" height="720" alt="<?php echo esc_attr( dirs_img_alt( 'hero_alt' ) ); ?>" fetchpriority="high" decoding="async">
	<?php endif; ?>
	<div class="ds-wrap ds-hc"><div class="ds-in">
		<h1 id="ds-h1"><?php echo esc_html( (string) dirs_cfg( 'copy.home_h1', '' ) ); ?></h1>
		<p class="ds-lead"><?php echo esc_html( (string) dirs_cfg( 'copy.home_lead', '' ) ); ?></p>
		<form class="ds-search" role="search" action="<?php echo esc_url( dirs_search_url() ); ?>" method="get" data-ds-search>
			<input type="hidden" name="geodir_search" value="1">
			<input type="hidden" name="stype" value="gd_place">
			<input type="hidden" name="snear" value="">
			<input type="hidden" name="sgeo_lat" value="">
			<input type="hidden" name="sgeo_lon" value="">
			<label class="ds-sr" for="ds-s"><?php echo esc_html( $ph ); ?></label>
			<?php echo dirs_icon( 'search' ); ?>
			<input id="ds-s" type="search" name="s" placeholder="<?php echo esc_attr( $ph ); ?>" autocomplete="off"<?php echo is_front_page() ? ' data-ds-af' : ''; ?>>
			<button type="submit">Search</button>
		</form>
		<p class="ds-msg" role="status" aria-live="polite" hidden></p>
		<button type="button" class="ds-loc" data-ds-near><?php echo dirs_icon( 'pin' ); ?>Use my location</button>
		<div class="ds-chips">
			<button type="button" class="ds-nm" data-ds-near><?php echo dirs_icon( 'pin' ); ?>Near me</button>
			<?php echo $chip; // phpcs:ignore ?>
		</div>
		<div class="ds-stats"><?php echo dirs_stats_html( $d ); // phpcs:ignore ?></div>
	</div></div>
</section>
<div class="ds ds-mstats"><?php echo dirs_stats_html( $d ); // phpcs:ignore ?></div>
	<?php
	return ob_get_clean();
}

/* ---------------- Browse by type (config home.tiles, then every configured type) ---------------- */
function dirs_render_home_types() {
	$d = dirs_home_data();
	$h = '';
	$i = 0;
	$seen = array();
	// 0.3.0: what to play (venue kinds), with live counts; each tile opens the kind's own page.
	$kh = '';
	foreach ( dirs_kinds() as $k => $x ) {
		$n = (int) ( $d['kinds'][ $k ] ?? 0 );
		if ( $n < 1 ) {
			continue; // no listings of this kind yet
		}
		$kh .= sprintf( '<a class="ds-type kd ti-k-%s" href="%s">%s<span class="nm">%s</span><small>%s</small><b class="n">%s</b></a>', esc_attr( $k ), esc_url( dirs_kind_url( $k ) ), dirs_icon( (string) $x['icon'] ), esc_html( (string) $x['label'] ), esc_html( (string) ( $x['sub'] ?? '' ) ), esc_html( number_format_i18n( $n ) . ' ' . ( 1 === $n ? $x['one'] : $x['many'] ) ) );
	}
	$kinds = '' === $kh ? '' : '<section class="ds ds-wrap ds-sec ds-kinds"><h2>' . esc_html( (string) dirs_cfg( 'home.kinds_heading', 'What do you want to play?' ) ) . '</h2><p class="ds-sub">' . esc_html( (string) dirs_cfg( 'home.kinds_sub', 'Live counts from our listings' ) ) . '</p><div class="ds-types">' . $kh . '</div></section>';
	foreach ( (array) dirs_cfg( 'home.tiles', array() ) as $k => $t ) {
		$seen[] = dirs_places_url( $t[2] );
		$h .= sprintf( '<a class="ds-type t%d" href="%s">%s<span class="nm">%s</span><small>%s</small><b class="n">%s</b></a>', ( $i++ % 8 ) + 1, esc_url( dirs_places_url( $t[2] ) ), dirs_icon( $t[3] ?? 'pin' ), esc_html( $t[0] ), esc_html( $t[1] ), esc_html( dirs_course_count( (int) ( $d['tiles'][ $k ] ?? 0 ) ) ) );
	}
	foreach ( dirs_types() as $k => $t ) {
		if ( empty( $d['types'][ $k ] ) || in_array( dirs_places_url( array( 'type' => $k ) ), $seen, true ) ) {
			continue; // no listings yet, or already a tile above
		}
		$h .= sprintf( '<a class="ds-type t%d" href="%s">%s<span class="nm">%s</span><small>%s</small><b class="n">%s</b></a>', ( $i++ % 8 ) + 1, esc_url( dirs_places_url( array( 'type' => $k ) ) ), dirs_icon( $t[3] ?? 'pin' ), esc_html( dirs_ucfirst( (string) $t[2] ) ), esc_html( $t[0] ), esc_html( dirs_course_count( (int) $d['types'][ $k ] ) ) );
	}
	return $kinds . dirs_render_home_play() . ( '' === $h ? '' : '<section class="ds ds-wrap ds-sec"><h2>' . esc_html( '' !== $kinds ? 'Golf courses by type' : 'Browse by type' ) . '</h2><p class="ds-sub">Live counts from our listings</p><div class="ds-types">' . $h . '</div></section>' );
}

/* ---------------- 0.3.37 Play and learn box (Damon 27 Oct): quizzes, daily game, course finder, lessons. No JS. ---------------- */
function dirs_render_home_play() {
	if ( ! function_exists( 'dirs_quiz_url' ) || ! function_exists( 'dirs_learn_url' ) ) {
		return '';
	}
	$cards = array(
		array( 'q', dirs_quiz_url(), 'Rules quizzes', 'Easy, medium and hard, plus one for beginners and juniors.', 'Take a quiz' ),
		array( 'd', dirs_game_url(), 'Guess the course', 'A new mystery UK course every day. Six guesses.', 'Play today' ),
		array( 'w', dirs_quiz_url( 'which-course' ), 'Which course suits you?', 'Answer a few questions and get courses near you.', 'Find my course' ),
		array( 'l', dirs_learn_url(), 'Learn golf', 'Short, interactive lessons for Beginner, Improver and Advanced.', 'Start learning' ),
	);
	$em = array( 'q' => '?', 'd' => '&#9971;', 'w' => '&#10148;', 'l' => '&#9733;' );
	$h  = '';
	foreach ( $cards as $c ) {
		$h .= sprintf( '<a class="ds-play-c ds-play-%1$s" href="%2$s"><span class="ds-play-i" aria-hidden="true">%3$s</span><b>%4$s</b><small>%5$s</small><span class="ds-play-go">%6$s &rsaquo;</span></a>', $c[0], esc_url( $c[1] ), $em[ $c[0] ], esc_html( $c[2] ), esc_html( $c[3] ), esc_html( $c[4] ) );
	}
	return '<section class="ds ds-wrap ds-sec ds-play" aria-labelledby="ds-play-h"><h2 id="ds-play-h">Play and learn</h2><p class="ds-sub">Free golf quizzes, a daily puzzle and lessons. No sign-up needed.</p><div class="ds-play-g">' . $h . '</div>' . dirs_render_home_tools() . '</section>';
}

/** 0.3.41: planning tools under the Play and learn cards (plain links, no JS). */
function dirs_render_home_tools() {
	$t = apply_filters( 'dirs_home_tools', function_exists( 'dirs_trip_url' ) ? array( array( dirs_trip_url(), 'Golf trip planner', 'Courses, fees, stays and things to do for a golf break' ), array( home_url( '/compare/' ), 'Compare courses', 'Up to 3 courses side by side: fees, visitors, stays' ), array( home_url( '/golf-deals/' ), 'Twilight and deals', 'Twilight, 9-hole, junior and society rates from clubs’ own sites' ), array( home_url( '/start-golf/' ), 'Start golf', 'Beginner path: ranges, par 3s and 9-hole courses near you' ), array( home_url( '/played/' ), 'Played it', 'Tick off courses you’ve played and earn badges' ) ) : array() );
	if ( ! $t ) {
		return '';
	}
	$h = '';
	foreach ( $t as $x ) {
		$h .= '<li><a href="' . esc_url( $x[0] ) . '"><b>' . esc_html( $x[1] ) . '</b> <small>' . esc_html( $x[2] ) . '</small></a></li>';
	}
	return '<h3 class="ds-play-th">Plan your golf</h3><ul class="ds-play-t">' . $h . '</ul>';
}

/* ---------------- Listings on the map (Leaflet + markercluster, loaded when scrolled near) ---------------- */
function dirs_render_home_map() {
	$d    = dirs_home_data();
	$L    = dirs_links();
	$many = dirs_n( 'many' );
	$map  = ! function_exists( 'dirs_maps_on' ) || dirs_maps_on();
	$top  = '';
	foreach ( array_slice( $d['counties'], 0, 4 ) as $c ) {
		$top .= sprintf( '<a href="%s"><span>%s<small>%s</small></span><b>%d</b></a>', esc_url( dirs_county_url( $c['name'] ) ), esc_html( $c['name'] ), esc_html( $many ), (int) $c['n'] );
	}
	ob_start();
	?>
<section class="ds ds-wrap ds-sec" id="map"><div class="ds-mapstrip<?php echo $map ? '' : ' ds-mapstrip-nomap'; ?>">
	<div>
		<h2><?php echo dirs_icon( 'map' ); ?><?php echo $map ? esc_html( dirs_n( 'Many' ) . ' on the map' ) : esc_html( 'Browse by county' ); ?></h2>
		<p class="ds-t"><?php echo $map
			? esc_html( 'Every ' . dirs_n( 'one' ) . ' with a location is on the map. Zoom in, then select a pin to open it.' )
			: esc_html( 'Pick a county, or see every ' . dirs_n( 'one' ) . ' as a list.' ); ?></p>
		<div class="ds-topc"><?php echo $top; // phpcs:ignore ?></div>
		<div class="ds-mrow"><a class="ds-btn green" href="<?php echo esc_url( $L['places'] ); ?>"><?php echo dirs_icon( 'pin' ); ?>See all <?php echo esc_html( $many ); ?></a>
			<?php if ( $map ) : ?>
			<div class="ds-legend" aria-hidden="true"><span><i style="background:#f2b632"></i>under 40</span><span><i style="background:#ff9a6b"></i>40–99</span><span><i style="background:#ff6b4a"></i>100+</span></div>
			<div class="ds-legend ds-klegend" aria-hidden="true"><?php foreach ( array_keys( dirs_kind_term_ids() ) as $kk ) : if ( ! empty( $d['kinds'][ $kk ] ) ) : ?><span><i class="m-<?php echo esc_attr( (string) dirs_kind( $kk )['marker'] ); ?>"></i><?php echo esc_html( (string) dirs_kind( $kk )['label'] ); ?></span><?php endif; endforeach; ?></div>
			<?php endif; ?></div>
	</div>
	<?php if ( $map ) : ?>
	<div class="ds-map" data-ds-map role="region" aria-label="Map of <?php echo esc_attr( dirs_count_noun( (int) $d['total'] ) ); ?>">
		<p class="ds-map-ph"><span class="ds-map-js">Loading the map…</span><span class="ds-map-nojs">The map needs JavaScript.</span> <a href="<?php echo esc_url( $L['places'] ); ?>">See all <?php echo esc_html( $many ); ?> as a list</a>.</p>
	</div>
	<?php endif; ?>
</div></section>
	<?php
	return ob_get_clean();
}

/* ---------------- Recently checked ---------------- */
function dirs_card( $r ) {
	list( $ic, $cls ) = dirs_type_icon( $r );
	$rows             = dirs_price_rows( $r );
	$pk               = dirs_primary_kind( $r );
	$vn               = ( '' !== $pk && 'golf' !== $pk ) ? (string) dirs_kind( $pk )['one'] : (string) dirs_cfg( 'nouns.one', 'listing' );
	$kv               = '';
	foreach ( $rows as $row ) {
		$kv .= '<dt>' . esc_html( $row[0] ) . '</dt><dd>' . wp_kses( $row[1], array( 'small' => array() ) ) . '</dd>';
	}
	$ci    = isset( $r['post_content'] ) ? dirs_closure_info( $r ) : null;
	$cfull = $ci && 'full' === $ci['scope'];
	$chips = $ci ? dirs_closure_chip( $r ) : '';
	if ( dirs_vtype( $r ) ) {
		$chips .= '<span class="ds-chip g">' . esc_html( dirs_vtype( $r ) ) . '</span>';
	}
	if ( dirs_book( $r ) && ! $cfull ) {
		$chips .= '<span class="ds-chip y">' . esc_html( dirs_book( $r ) ) . '</span>';
	}
	if ( ! $ci ) {
		$chips .= dirs_status_badge_html( $r );
	}
	$place = dirs_place_line( $r );
	// "info last checked" month, never post_modified; no date at all when none is recorded.
	$cd  = function_exists( 'dirs_checked_date' ) ? dirs_checked_date( (int) $r['ID'] ) : '';
	$chk = $cd ? '<span class="ds-upd">Checked in <time datetime="' . esc_attr( substr( $cd, 0, 7 ) ) . '">' . esc_html( dirs_month_label( $cd ) ) . '</time></span>' : '<span></span>';
	return sprintf(
		( '<a class="ds-card" href="%s"><div class="ds-uh"><span class="ds-ticon %s" aria-hidden="true">%s</span><div><h3>%s</h3><p>%s</p></div></div><div class="ds-tags">%s</div><dl class="ds-kv">%s</dl><div class="ds-cf">%s<span class="ds-vlink">View ' . esc_html( $vn ) . ' ›</span></div></a>' ),
		esc_url( get_permalink( $r['ID'] ) ), $cls, dirs_icon( $ic ), esc_html( html_entity_decode( $r['post_title'], ENT_QUOTES ) ), esc_html( $place ), $chips, $kv,
		$chk
	);
}
function dirs_render_home_recent() {
	$d = dirs_home_data();
	$h = '';
	foreach ( $d['recent'] as $r ) {
		$h .= dirs_card( $r );
	}
	return ( '<section class="ds ds-wrap ds-sec"><h2>Recently checked</h2><p class="ds-sub">' . dirs_n( 'Many' ) . ' whose details we most recently checked against their official website</p><div class="ds-cards">' ) . $h . '</div></section>';
}

/* ---------------- Counties and towns ---------------- */
function dirs_render_home_places() {
	$d  = dirs_home_data();
	$cl = '';
	foreach ( $d['counties'] as $c ) {
		$cl .= sprintf( '<li><a href="%s">%s</a> <span>%d</span></li>', esc_url( dirs_county_url( $c['name'] ) ), esc_html( $c['name'] ), (int) $c['n'] );
	}
	$tl = '';
	foreach ( $d['towns'] as $t ) {
		$tl .= sprintf( '<li><a href="%s">%s</a>, %s <span>%d</span></li>', esc_url( dirs_town_url( $t['name'], $t['county'] ) ), esc_html( $t['name'] ), esc_html( $t['county'] ), (int) $t['n'] );
	}
	// The countries first (each links to its country page).
	$nat = function_exists( 'dirs_country_switcher' ) ? dirs_country_switcher( '', 'Browse by country' ) : '';
	return ( '<section class="ds ds-wrap ds-sec"><h2>' . dirs_n( 'Many' ) . ' by country, county and town</h2>' ) . dirs_home_featured_html() . $nat . '<div class="ds-places"><div><h3>Top counties</h3><ul>' . $cl . '</ul></div><div><h3>Top towns</h3><ul>' . $tl . '</ul></div></div>' . dirs_home_all_counties_html() . '</section>';
}

/**
 * 0.3.74: "Featured areas" (config home.featured_areas: county slug paths) - each county page with its published course
 * count and its strongest towns (most courses, towns of 2+ first, max home.featured_towns). A county with no published
 * course is left out, so the block follows the launch waves on its own.
 */
function dirs_home_featured_html() {
	global $wpdb;
	$paths = (array) dirs_cfg( 'home.featured_areas', array() );
	if ( ! $paths || ! function_exists( 'dirs_ix_loc_counts' ) || ! defined( 'GEODIR_LOCATIONS_TABLE' ) ) {
		return '';
	}
	$m    = dirs_ix_loc_counts();
	$max  = (int) dirs_cfg( 'home.featured_towns', 3 );
	$out  = '';
	foreach ( $paths as $path ) {
		$path = trim( (string) $path, '/' );
		$n    = (int) ( $m[ $path ][0] ?? 0 );
		if ( $n < 1 || 1 !== substr_count( $path, '/' ) ) {
			continue;
		}
		list( $c, $r ) = explode( '/', $path );
		$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT region, city, city_slug FROM ' . GEODIR_LOCATIONS_TABLE . " WHERE country_slug = %s AND region_slug = %s AND city_slug <> ''", $c, $r ), ARRAY_A ); // phpcs:ignore
		if ( ! $rows ) {
			continue;
		}
		$towns = array();
		foreach ( $rows as $t ) {
			$tp = $path . '/' . $t['city_slug'];
			$tn = (int) ( $m[ $tp ][0] ?? 0 );
			if ( $tn > 0 && '' === dirs_ix_town_is_county( $c, $r, $t['city_slug'] ) ) {
				$towns[] = array( $t['city'], $tp, $tn );
			}
		}
		usort( $towns, function ( $a, $b ) { return ( $b[2] <=> $a[2] ) ?: strcmp( $a[0], $b[0] ); } );
		$tl = '';
		foreach ( array_slice( $towns, 0, $max ) as $t ) {
			$tl .= sprintf( '<li><a href="%s">%s</a> <span>%s</span></li>', esc_url( dirs_ix_places_url( $t[1] ) ), esc_html( $t[0] ), esc_html( number_format_i18n( $t[2] ) ) );
		}
		$out .= sprintf(
			'<li class="ds-feat-a"><a class="ds-feat-c" href="%s">%s</a> <span>%s</span>%s</li>',
			esc_url( dirs_ix_places_url( $path ) ),
			esc_html( (string) $rows[0]['region'] ),
			esc_html( sprintf( _n( '%s course', '%s courses', $n, 'dirs' ), number_format_i18n( $n ) ) ),
			'' !== $tl ? '<ul>' . $tl . '</ul>' : ''
		);
	}
	return ( '' !== $out ? '<div class="ds-feat"><h3>Featured areas</h3><ul class="ds-feat-l">' . $out . '</ul></div>' : '' ) . dirs_home_famous_html();
}

/** 0.3.75: "Famous courses" links (config home.famous_courses, published listings only), name + town. */
function dirs_home_famous_html() {
	$li = '';
	foreach ( (array) dirs_cfg( 'home.famous_courses', array() ) as $id ) {
		$id = (int) $id;
		if ( $id < 1 || 'publish' !== get_post_status( $id ) ) {
			continue;
		}
		$r    = function_exists( 'dirs_venue_row' ) ? dirs_venue_row( $id ) : null;
		$town = $r ? trim( (string) ( $r['city'] ?? '' ) ) : '';
		$li  .= sprintf( '<li><a href="%s">%s</a>%s</li>', esc_url( get_permalink( $id ) ), esc_html( html_entity_decode( get_the_title( $id ), ENT_QUOTES ) ), '' !== $town ? ' <span>' . esc_html( $town ) . '</span>' : '' );
	}
	return '' !== $li ? '<div class="ds-feat ds-famous"><h3>Famous courses</h3><ul class="ds-famous-l">' . $li . '</ul></div>' : '';
}

/**
 * 0.3.34 (indexing lesson #6): every county / council area with venues, by nation, each linking its /places/ page
 * (the canonical copy), so every venue is at most three clicks from the home page.
 */
function dirs_home_all_counties_html() {
	global $wpdb;
	if ( ! defined( 'GEODIR_LOCATIONS_TABLE' ) || ! function_exists( 'dirs_ix_loc_counts' ) ) {
		return '';
	}
	$m     = dirs_ix_loc_counts();
	$rows  = $wpdb->get_results( 'SELECT DISTINCT country, country_slug, region, region_slug FROM ' . GEODIR_LOCATIONS_TABLE . " WHERE region_slug <> '' ORDER BY region", ARRAY_A ); // phpcs:ignore
	$by    = array();
	$total = 0;
	foreach ( (array) $rows as $r ) {
		$k = $r['country_slug'] . '/' . $r['region_slug'];
		$n = (int) ( $m[ $k ][0] ?? 0 );
		if ( $n < max( 1, (int) dirs_cfg( 'places.thin_page_min', 3 ) ) || isset( $by[ $r['country'] ][ $k ] ) ) { // indexable counties only (the sitemap set)
			continue;
		}
		$by[ $r['country'] ][ $k ] = sprintf( '<li><a href="%s">%s</a> <span>%s</span></li>', esc_url( dirs_ix_places_url( $k ) ), esc_html( $r['region'] ), esc_html( number_format_i18n( $n ) ) );
		++$total;
	}
	$h = '';
	foreach ( array_keys( dirs_countries() ) as $cs ) {
		$name = dirs_countries()[ $cs ];
		if ( ! empty( $by[ $name ] ) ) {
			$h .= '<h3>' . esc_html( $name ) . '</h3><ul>' . implode( '', $by[ $name ] ) . '</ul>';
		}
	}
	return $h ? '<details class="ds-home-cty"><summary>' . esc_html( sprintf( 'All %s counties and council areas', number_format_i18n( $total ) ) ) . '</summary>' . $h . '</details>' : '';
}
