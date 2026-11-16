<?php
/**
 * 0.3.57+ Supply side (Venue Growth, /workspace/supply-growth/Golf-Directory/builder-ideas.md). Test site only.
 *  1. Tools > Supply dashboard (admin only): per county, % of golf listings with a fee, visitor times, booking link,
 *     photo, claimed listing. Same numbers from the CLI: wp eval-file scripts/qa/supply-dashboard.php
 *  2. /suggest-a-course/: "suggest a missing course or report a change". Feeds the Listing reports queue
 *     (status New). Nothing publishes automatically. Honeypot, signed time trap, nonce, hashed-IP rate limit,
 *     optional Turnstile. Personal data: only an optional reply email. 18+ confirmation, privacy placeholder.
 *  3. /club-badge/?venue=ID: "Visitors welcome on [name]" HTML snippet + SVG (/?dirs_badge=svg). Name = brand.name.
 *  4. /claim-listing/?venue=ID: club proves control of an email address on the domain of its OWN website
 *     (the listing's official website). Proposed edits go to the Listing reports queue; the listing is never changed
 *     automatically. Claims are approved by hand in wp-admin (Listing claims). Emails are NEVER sent: dirs_supply_mail()
 *     appends them to supply.mail_log.
 *  5. Photo upload on the verified claim page (supply.photos, OFF by default): permission tick + licence text and
 *     credit stored with each image, "Photo queue" for approval. Pending images are never shown on the site.
 */
defined( 'ABSPATH' ) || exit;

function dirs_supply_name() { return function_exists( 'dirs_brand_name' ) ? dirs_brand_name() : (string) dirs_cfg( 'brand.name', '[GOLF NAME TBC]' ); }
function dirs_supply_signoff() { return function_exists( 'dirs_brand' ) ? dirs_brand( 'signoff', '[SIGN-OFF TBC]' ) : (string) dirs_cfg( 'brand.signoff', '[SIGN-OFF TBC]' ); }
function dirs_supply_photos_on() { return (bool) dirs_cfg( 'supply.photos', false ); }
function dirs_supply_pages() { return array( 'suggest-a-course', 'claim-listing', 'club-badge' ); }
function dirs_is_supply_page( $slug = '' ) {
	return is_page( $slug ? $slug : dirs_supply_pages() );
}

/** Log an email instead of sending it. Never calls wp_mail(). */
function dirs_supply_mail( $to, $subject, $lines ) {
	$f = (string) dirs_cfg( 'supply.mail_log', '' );
	if ( '' === $f ) { return false; }
	$d = dirname( $f );
	if ( ! is_dir( $d ) ) { wp_mkdir_p( $d ); }
	$body = str_repeat( '=', 70 ) . "\nDate: " . wp_date( 'Y-m-d H:i:s T' ) . "\nTo: " . $to . "\nSubject: " . $subject . "\n(NOT SENT: logged only)\n\n" . implode( "\n\n", (array) $lines ) . "\n\n" . dirs_supply_signoff() . "\n" . dirs_supply_name() . "\n";
	return false !== @file_put_contents( $f, $body, FILE_APPEND | LOCK_EX );
}
function dirs_supply_admin_to() { return function_exists( 'dirs_report_recipient' ) ? dirs_report_recipient() : (string) get_option( 'admin_email' ); }

/* ================================================================ shared */
function dirs_supply_is_golf( $r ) {
	return dirs_row_has_kind( $r, 'golf' ) || dirs_row_has_kind( $r, 'pitch' );
}
function dirs_supply_host( $url ) {
	$h = strtolower( (string) wp_parse_url( (string) $url, PHP_URL_HOST ) );
	return preg_replace( '/^www\d?\./', '', $h );
}
/** Email domain belongs to the club's own website domain (same host, or one is a subdomain of the other). */
function dirs_supply_email_ok( $email, $website, $official = '' ) {
	$email = strtolower( trim( (string) $email ) );
	if ( ! is_email( $email ) ) { return false; }
	$ed = substr( strrchr( $email, '@' ), 1 );
	$wd = dirs_supply_host( $website );
	if ( '' === $wd || in_array( $ed, (array) dirs_cfg( 'supply.free_mail', array() ), true ) ) { return false; }
	if ( in_array( $wd, (array) dirs_cfg( 'supply.free_mail', array() ), true ) ) { return false; }
	// Also the domain of the official contact email published on the club's own site (e.g. site and mail on different domains).
	if ( is_email( $official ) && strtolower( substr( strrchr( $official, '@' ), 1 ) ) === $ed ) { return true; }
	return $ed === $wd || str_ends_with( $wd, '.' . $ed ) || str_ends_with( $ed, '.' . $wd );
}
function dirs_supply_e( $f, $m ) { $GLOBALS['dirs_supply_err'][ $f ] = $m; }
$GLOBALS['dirs_supply_err'] = array();
$GLOBALS['dirs_supply_val'] = array();
function dirs_supply_errs_html( $names ) {
	$err = $GLOBALS['dirs_supply_err'];
	if ( ! $err ) { return ''; }
	$li = '';
	foreach ( $err as $f => $m ) {
		$li .= isset( $names[ $f ] ) ? '<li><a href="#ds-s-' . esc_attr( $f ) . '">' . esc_html( $names[ $f ] . ': ' . $m ) . '</a></li>' : '<li>' . esc_html( $m ) . '</li>';
	}
	return '<div class="ds-note-box err ds-rerrs" role="alert" tabindex="-1" id="ds-s-errs"><b>Please fix ' . ( count( $err ) > 1 ? 'these' : 'this' ) . ':</b><ul>' . $li . '</ul></div><script>document.getElementById("ds-s-errs").focus();</script>';
}
/** One labelled field. $type: text|url|email|textarea */
function dirs_supply_fld( $f, $label, $type, $req, $help = '', $val = '', $max = 190 ) {
	$err = $GLOBALS['dirs_supply_err'][ $f ] ?? '';
	$ds  = trim( ( $help ? 'ds-s-' . $f . '-h ' : '' ) . ( $err ? 'ds-s-' . $f . '-e' : '' ) );
	$a   = ' id="ds-s-' . esc_attr( $f ) . '" name="' . esc_attr( $f ) . '" maxlength="' . (int) $max . '"' . ( $req ? ' required' : '' ) . ( $err ? ' aria-invalid="true"' : '' ) . ( $ds ? ' aria-describedby="' . esc_attr( $ds ) . '"' : '' );
	$in  = 'textarea' === $type ? '<textarea rows="5"' . $a . '>' . esc_textarea( $val ) . '</textarea>'
		: '<input type="' . esc_attr( $type ) . '"' . $a . ( 'url' === $type ? ' inputmode="url" placeholder="https://"' : '' ) . ( 'email' === $type ? ' inputmode="email" autocomplete="email"' : ' autocomplete="off"' ) . ' value="' . esc_attr( $val ) . '">';
	return '<p class="ds-fld' . ( $err ? ' has-err' : '' ) . '"><label for="ds-s-' . esc_attr( $f ) . '">' . esc_html( $label ) . ' <span class="' . ( $req ? 'ds-req">(required)' : 'ds-opt">(optional)' ) . '</span></label>'
		. ( $help ? '<span class="ds-help" id="ds-s-' . esc_attr( $f ) . '-h">' . esc_html( $help ) . '</span>' : '' )
		. ( $err ? '<span class="ds-ferr" id="ds-s-' . esc_attr( $f ) . '-e"><span class="ds-sr">Error: </span>' . esc_html( $err ) . '</span>' : '' ) . $in . '</p>';
}
function dirs_supply_tick( $f, $label, $checked ) {
	$err = $GLOBALS['dirs_supply_err'][ $f ] ?? '';
	return '<p class="ds-fld ds-stick' . ( $err ? ' has-err' : '' ) . '">' . ( $err ? '<span class="ds-ferr" id="ds-s-' . esc_attr( $f ) . '-e"><span class="ds-sr">Error: </span>' . esc_html( $err ) . '</span>' : '' )
		. '<span class="ds-chk"><input type="checkbox" id="ds-s-' . esc_attr( $f ) . '" name="' . esc_attr( $f ) . '" value="1"' . checked( $checked, true, false ) . ( $err ? ' aria-invalid="true" aria-describedby="ds-s-' . esc_attr( $f ) . '-e"' : '' ) . '><label for="ds-s-' . esc_attr( $f ) . '">' . $label . '</label></span></p>';
}
function dirs_supply_spam_fields() {
	return '<input type="hidden" name="dirs_t" value="' . esc_attr( dirs_timetrap() ) . '">'
		. '<div class="ds-hp" aria-hidden="true"><label for="ds-s-website2">Leave this empty</label><input id="ds-s-website2" type="text" name="website2" value="" tabindex="-1" autocomplete="off"></div>'
		. ( dirs_turnstile_on() ? '<div class="cf-turnstile" data-sitekey="' . esc_attr( DIRS_TURNSTILE_SITE ) . '" data-appearance="interaction-only"></div>' : '' );
}
/** Common spam gate. Returns 'bot' (pretend success), 'err' (message set) or 'ok'. */
function dirs_supply_spam_gate( $nonce_action ) {
	if ( '' !== trim( (string) ( $_POST['website2'] ?? '' ) ) ) { return 'bot'; }
	if ( ! wp_verify_nonce( $_POST['_dirs'] ?? '', $nonce_action ) ) { dirs_supply_e( 'form', 'This form has expired. Please check it and send it again.' ); return 'err'; }
	if ( ! dirs_report_rate_ok() ) { dirs_supply_e( 'form', 'You have sent several forms in a short time. Please try again later.' ); return 'err'; }
	if ( ! dirs_report_time_ok( $_POST['dirs_t'] ?? '' ) ) { dirs_supply_e( 'form', 'That was sent very quickly. Please check it and send it again.' ); return 'err'; }
	if ( ! apply_filters( 'dirs_report_spam_ok', dirs_turnstile_ok(), $_POST ) ) { dirs_supply_e( 'form', 'Please confirm you are not a robot and send it again.' ); return 'err'; }
	return 'ok';
}
function dirs_supply_privacy_line() {
	$pp  = get_page_by_path( 'privacy-policy' );
	$lnk = ( $pp && 'publish' === $pp->post_status ) ? '<a href="' . esc_url( get_permalink( $pp ) ) . '">privacy notice</a>' : 'privacy notice';
	return '<p class="ds-help ds-spriv">You must be 18 or over to use this form. We keep only what you type here, and your email only if you give it, to reply about this. See our ' . $lnk . ': ' . esc_html( function_exists( 'dirs_brand' ) ? dirs_brand( 'privacy', '[PRIVACY NOTICE TBC]' ) : (string) dirs_cfg( 'brand.privacy', '[PRIVACY NOTICE TBC]' ) ) . '.</p>';
}

/* ================================================================ pages: setup */
add_action( 'init', function () {
	register_block_type( 'dirs/suggest-course', array( 'render_callback' => 'dirs_render_suggest', 'supports' => array( 'html' => false ) ) );
	register_block_type( 'dirs/claim-listing', array( 'render_callback' => 'dirs_render_claim', 'supports' => array( 'html' => false ) ) );
	register_block_type( 'dirs/club-badge', array( 'render_callback' => 'dirs_render_badge', 'supports' => array( 'html' => false ) ) );
	register_post_type( 'dirs_claim', array(
		'labels' => array( 'name' => 'Listing claims', 'singular_name' => 'Listing claim', 'menu_name' => 'Listing claims', 'all_items' => 'All claims', 'edit_item' => 'Claim' ),
		'public' => false, 'show_ui' => true, 'show_in_rest' => false, 'exclude_from_search' => true, 'publicly_queryable' => false,
		'menu_icon' => 'dashicons-yes-alt', 'supports' => array( 'title' ), 'capability_type' => 'post',
		'capabilities' => array( 'create_posts' => 'do_not_allow' ), 'map_meta_cap' => true,
	) );
	foreach ( dirs_claim_statuses() as $k => $lab ) {
		register_post_status( $k, array( 'label' => $lab, 'public' => false, 'internal' => false, 'protected' => true, 'show_in_admin_all_list' => true, 'show_in_admin_status_list' => true,
			/* translators: %s count */ 'label_count' => _n_noop( $lab . ' <span class="count">(%s)</span>', $lab . ' <span class="count">(%s)</span>' ) ) );
	}
} );
function dirs_claim_statuses() {
	return array( 'dirs_unverified' => 'Email not verified', 'dirs_verified' => 'Verified, awaiting approval', 'dirs_approved' => 'Approved', 'dirs_crejected' => 'Rejected' );
}
add_filter( 'wp_robots', function ( $r ) {
	if ( dirs_is_supply_page() ) { $r['noindex'] = true; $r['follow'] = true; }
	return $r;
} );
add_action( 'template_redirect', function () {
	if ( dirs_is_supply_page() ) { nocache_headers(); }
}, 0 );
add_action( 'wp_enqueue_scripts', function () {
	if ( dirs_turnstile_on() && dirs_is_supply_page( array( 'suggest-a-course', 'claim-listing' ) ) ) {
		wp_enqueue_script( 'cf-turnstile', 'https://challenges.cloudflare.com/turnstile/v0/api.js', array(), null, array( 'strategy' => 'async', 'in_footer' => true ) );
	}
}, 30 );

/* ================================================================ 1. dashboard */
function dirs_supply_stats() {
	global $wpdb;
	$rows    = $wpdb->get_results( 'SELECT d.* FROM ' . dirs_table() . " d JOIN {$wpdb->posts} p ON p.ID = d.post_id WHERE p.post_status = 'publish' AND p.post_type = 'gd_place'", ARRAY_A );
	$claimed = array_flip( array_map( 'intval', $wpdb->get_col( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_dirs_claimed' AND meta_value = '1'" ) ) );
	$thumbs  = array_flip( array_map( 'intval', $wpdb->get_col( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_thumbnail_id' AND meta_value > 0" ) ) );
	$out = array();
	$tot = array( 'n' => 0, 'fee' => 0, 'times' => 0, 'book' => 0, 'photo' => 0, 'claimed' => 0 );
	$golf = array();
	foreach ( $rows as $r ) {
		if ( ! dirs_supply_is_golf( $r ) ) { continue; }
		$c = trim( (string) $r['county'] );
		$c = '' !== $c ? $c : '(no county)';
		$out[ $c ] = $out[ $c ] ?? array( 'n' => 0, 'fee' => 0, 'times' => 0, 'book' => 0, 'photo' => 0, 'claimed' => 0 );
		$id  = (int) $r['post_id'];
		$has = array(
			'fee'     => (float) $r['green_fee_from'] > 0,
			'times'   => '' !== trim( (string) $r['visitor_times'] ),
			'book'    => '' !== trim( (string) $r['booking_url'] ),
			'photo'   => '' !== trim( (string) $r['featured_image'] ) || isset( $thumbs[ $id ] ),
			'claimed' => isset( $claimed[ $id ] ),
		);
		$out[ $c ]['n']++; $tot['n']++; $golf[] = $r;
		foreach ( $has as $k => $v ) { if ( $v ) { $out[ $c ][ $k ]++; $tot[ $k ]++; } }
	}
	uasort( $out, function ( $a, $b ) { return $b['n'] <=> $a['n']; } );
	return array( 'counties' => $out, 'total' => $tot, 'rows' => $golf, 'when' => wp_date( 'j M Y, H:i T' ) );
}
function dirs_supply_pct( $a, $n ) { return $n ? round( 100 * $a / $n ) : 0; }
add_action( 'admin_menu', function () {
	add_management_page( 'Supply dashboard', 'Supply dashboard', 'manage_options', 'dirs-supply', 'dirs_supply_dashboard_page' );
	if ( dirs_supply_photos_on() ) {
		add_management_page( 'Photo queue', 'Photo queue', 'manage_options', 'dirs-photos', 'dirs_photo_queue_page' );
	}
} );
function dirs_supply_dashboard_page() {
	if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Not allowed.' ); }
	$s    = dirs_supply_stats();
	$cols = array( 'fee' => 'Green fee', 'times' => 'Visitor times', 'book' => 'Booking link', 'photo' => 'Photo', 'claimed' => 'Claimed' );
	$sort = sanitize_key( $_GET['sort'] ?? 'n' );
	$c    = $s['counties'];
	if ( isset( $cols[ $sort ] ) ) {
		uasort( $c, function ( $a, $b ) use ( $sort ) { return ( $a[ $sort ] / max( 1, $a['n'] ) ) <=> ( $b[ $sort ] / max( 1, $b['n'] ) ) ?: $b['n'] <=> $a['n']; } );
	}
	$bar = function ( $a, $n ) {
		$p = dirs_supply_pct( $a, $n );
		return '<td style="white-space:nowrap"><span style="display:inline-block;width:60px;height:8px;background:#e2e4e7;vertical-align:middle;margin-right:6px"><span style="display:block;height:8px;width:' . (int) round( $p * 0.6 ) . 'px;background:' . ( $p < 25 ? '#b32d2e' : ( $p < 60 ? '#996800' : '#00a32a' ) ) . '"></span></span><b>' . (int) $p . '%</b> <span class="description">(' . (int) $a . ')</span></td>';
	};
	echo '<div class="wrap"><h1>Supply dashboard</h1><p>Published golf course listings (golf and par 3 / pitch and putt) per county: the share with each fact. Use it to choose which counties to contact first. Data as of ' . esc_html( $s['when'] ) . '. Sort by the weakest column to see where we need clubs most.</p>';
	echo '<p>Sort: <a href="' . esc_url( remove_query_arg( 'sort' ) ) . '">most courses</a>';
	foreach ( $cols as $k => $l ) { echo ' · <a href="' . esc_url( add_query_arg( 'sort', $k ) ) . '">lowest ' . esc_html( strtolower( $l ) ) . '</a>'; }
	echo '</p><table class="widefat striped"><thead><tr><th scope="col">County</th><th scope="col">Courses</th>';
	foreach ( $cols as $l ) { echo '<th scope="col">' . esc_html( $l ) . '</th>'; }
	echo '</tr></thead><tbody>';
	$t = $s['total'];
	echo '<tr style="font-weight:600"><th scope="row">All counties</th><td>' . (int) $t['n'] . '</td>';
	foreach ( $cols as $k => $l ) { echo $bar( $t[ $k ], $t['n'] ); } // phpcs:ignore
	echo '</tr>';
	foreach ( $c as $name => $r ) {
		echo '<tr><th scope="row">' . esc_html( $name ) . '</th><td>' . (int) $r['n'] . '</td>';
		foreach ( $cols as $k => $l ) { echo $bar( $r[ $k ], $r['n'] ); } // phpcs:ignore
		echo '</tr>';
	}
	// VG round 1: top 20 golf courses with no visitor times. Basis (no visit/popularity data is held): courses with an
	// online booking link first (busiest visitor intent), then a dated visitor fee, then an official website, then A to Z.
	$miss = array();
	foreach ( $s['rows'] as $r ) {
		if ( '' === trim( (string) $r['visitor_times'] ) ) { $miss[] = $r; }
	}
	usort( $miss, function ( $a, $b ) {
		$k = function ( $r ) { return array( '' === trim( (string) $r['booking_url'] ) ? 1 : 0, preg_match( '/^\d{4}-\d\d-\d\d$/', (string) $r['prices_checked'] ) ? 0 : 1, '' === trim( (string) $r['website'] ) ? 1 : 0, strtolower( (string) $r['post_title'] ) ); };
		return $k( $a ) <=> $k( $b );
	} );
	echo '</tbody></table><h2>Top 20 courses missing visitor times</h2><p>' . (int) count( $miss ) . ' golf courses have no visitor times. Order: online booking link first, then a dated visitor green fee, then an official website, then A to Z (we hold no visit or popularity figures). Fill these from each club\'s own website.</p><table class="widefat striped"><thead><tr><th scope="col">#</th><th scope="col">Course</th><th scope="col">County</th><th scope="col">Booking link</th><th scope="col">Dated fee</th><th scope="col">Official site</th></tr></thead><tbody>';
	foreach ( array_slice( $miss, 0, 20 ) as $i => $r ) {
		echo '<tr><td>' . ( $i + 1 ) . '</td><td><a href="' . esc_url( get_edit_post_link( (int) $r['post_id'] ) ) . '">' . esc_html( html_entity_decode( (string) $r['post_title'], ENT_QUOTES ) ) . '</a></td><td>' . esc_html( (string) $r['county'] ) . '</td><td>' . ( '' !== trim( (string) $r['booking_url'] ) ? 'Yes' : 'No' ) . '</td><td>' . esc_html( preg_match( '/^\d{4}/', (string) $r['prices_checked'] ) ? (string) $r['prices_checked'] : 'No' ) . '</td><td>' . ( '' !== trim( (string) $r['website'] ) ? '<a href="' . esc_url( (string) $r['website'] ) . '" rel="noopener">Open</a>' : 'No' ) . '</td></tr>';
	}
	echo '</tbody></table><p class="description">Fee = a visitor green fee from the club\'s own site. Photo = a featured image (none yet). Claimed = a claim approved in Listing claims.</p></div>';
}

/* ================================================================ 2. suggest a missing course / report a change */
/* VG round 1: course picker lookup for "a change to a listed course" (published names + town only, 10 max). */
add_action( 'init', function () {
	if ( ! isset( $_GET['dirs_cq'] ) ) { return; }
	global $wpdb;
	$q = trim( sanitize_text_field( wp_unslash( $_GET['dirs_cq'] ) ) );
	$o = array();
	if ( mb_strlen( $q ) >= 3 && mb_strlen( $q ) <= 80 ) {
		$like = '%' . $wpdb->esc_like( $q ) . '%';
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT d.post_id, d.post_title, d.city, d.county FROM ' . dirs_table() . " d JOIN {$wpdb->posts} p ON p.ID = d.post_id WHERE p.post_status = 'publish' AND p.post_type = 'gd_place' AND d.post_title LIKE %s ORDER BY d.post_title LIMIT 10", $like ), ARRAY_A ) as $r ) { // phpcs:ignore
			$o[] = array( 'id' => (int) $r['post_id'], 'n' => html_entity_decode( (string) $r['post_title'], ENT_QUOTES ), 't' => trim( (string) $r['city'] . ( '' !== (string) $r['county'] ? ', ' . $r['county'] : '' ), ', ' ) );
		}
	}
	nocache_headers();
	header( 'X-Robots-Tag: noindex' );
	wp_send_json( $o );
}, 1 );
add_action( 'template_redirect', function () {
	if ( ! dirs_is_supply_page( 'suggest-a-course' ) || 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || 'suggest' !== ( $_POST['dirs_form'] ?? '' ) ) { return; }
	$v = array(
		'kind'   => in_array( $_POST['kind'] ?? '', array( 'missing', 'change' ), true ) ? $_POST['kind'] : '',
		'cname'  => trim( sanitize_text_field( wp_unslash( $_POST['cname'] ?? '' ) ) ),
		'ctown'  => trim( sanitize_text_field( wp_unslash( $_POST['ctown'] ?? '' ) ) ),
		'curl'   => trim( sanitize_text_field( wp_unslash( $_POST['curl'] ?? '' ) ) ),
		'cdet'   => trim( sanitize_textarea_field( wp_unslash( $_POST['cdet'] ?? '' ) ) ),
		'cemail' => trim( sanitize_text_field( wp_unslash( $_POST['cemail'] ?? '' ) ) ),
		'adult'  => ! empty( $_POST['adult'] ),
		'cq'     => trim( sanitize_text_field( wp_unslash( $_POST['cq'] ?? '' ) ) ),
		'cvenue' => absint( $_POST['cvenue'] ?? 0 ),
	);
	if ( $v['cvenue'] && ( 'change' !== $v['kind'] || 'gd_place' !== get_post_type( $v['cvenue'] ) || 'publish' !== get_post_status( $v['cvenue'] ) ) ) {
		$v['cvenue'] = 0; // picker only counts for a change to a published listing
	}
	$GLOBALS['dirs_supply_val'] = $v;
	$g = dirs_supply_spam_gate( 'dirs_suggest' );
	if ( 'bot' === $g ) { wp_safe_redirect( add_query_arg( 'sent', 1, home_url( '/suggest-a-course/' ) ) ); exit; }
	if ( 'err' === $g ) { return; }
	if ( ! $v['kind'] ) { dirs_supply_e( 'kind', 'Choose what you are telling us about.' ); }
	if ( mb_strlen( $v['cname'] ) < 3 || mb_strlen( $v['cname'] ) > 150 ) { dirs_supply_e( 'cname', 'Enter the course name.' ); }
	if ( mb_strlen( $v['ctown'] ) < 2 || mb_strlen( $v['ctown'] ) > 120 ) { dirs_supply_e( 'ctown', 'Enter the town or county.' ); }
	if ( '' !== $v['curl'] && ( ! preg_match( '#^https?://[^\s/]+\.[^\s]+$#i', $v['curl'] ) || mb_strlen( $v['curl'] ) > 500 ) ) { dirs_supply_e( 'curl', 'Enter a full web address starting with https://, or leave this empty.' ); }
	if ( mb_strlen( $v['cdet'] ) < 10 ) { dirs_supply_e( 'cdet', 'Tell us a little more (at least 10 characters).' ); } elseif ( mb_strlen( $v['cdet'] ) > 3000 ) { dirs_supply_e( 'cdet', 'Please keep this under 3,000 characters.' ); }
	if ( '' !== $v['cemail'] && ! is_email( $v['cemail'] ) ) { dirs_supply_e( 'cemail', 'Enter a valid email address, or leave this empty.' ); }
	if ( ! $v['adult'] ) { dirs_supply_e( 'adult', 'Please confirm you are 18 or over.' ); }
	if ( $GLOBALS['dirs_supply_err'] ) { return; }
	$what = 'missing' === $v['kind'] ? 'Missing course' : 'Change';
	$rid  = wp_insert_post( array(
		'post_type' => 'dirs_report', 'post_status' => 'dirs_new',
		'post_title' => mb_substr( $what . ': ' . $v['cname'] . ' (' . $v['ctown'] . ')', 0, 180 ),
		'post_content' => ( $v['cvenue'] ? 'Listed course picked: ' . html_entity_decode( get_the_title( $v['cvenue'] ), ENT_QUOTES ) . ' (#' . $v['cvenue'] . ")\n" : '' ) . "Course: {$v['cname']}\nTown or county: {$v['ctown']}\nOfficial website: " . ( $v['curl'] ? $v['curl'] : '(none given)' ) . "\n\n" . $v['cdet'],
		'meta_input' => array( '_dirs_venue_id' => (int) $v['cvenue'], '_dirs_types' => array( 'other' ), '_dirs_kind' => $v['kind'], '_dirs_source' => $v['curl'], '_dirs_owner' => 'no', '_dirs_email' => $v['cemail'] ),
	), true );
	if ( is_wp_error( $rid ) || ! $rid ) { dirs_supply_e( 'form', 'Sorry, something went wrong. Please try again.' ); return; }
	dirs_report_rate_ok( true );
	dirs_supply_mail( dirs_supply_admin_to(), '[' . dirs_supply_name() . '] ' . $what . ' suggested: ' . $v['cname'], array( 'A suggestion is waiting in Listing reports. Check the course\'s official website before adding or changing anything.', admin_url( 'post.php?post=' . $rid . '&action=edit' ) ) );
	wp_safe_redirect( add_query_arg( 'sent', 1, home_url( '/suggest-a-course/' ) ) );
	exit;
}, 5 );
function dirs_render_suggest() {
	$t = 'Suggest a course or a change';
	if ( ! empty( $_GET['sent'] ) && 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
		return dirs_acct_shell( $t, '<div class="ds-acard ds-rthanks" role="status"><h2>Thank you</h2><p>We have your suggestion. We check every suggestion against the course\'s own website before anything goes on ' . esc_html( dirs_supply_name() ) . ', so nothing appears straight away.</p><p class="ds-abtns"><a class="ds-btn green" href="' . esc_url( dirs_places_url() ) . '">Find a course</a></p></div>', 'is-report' );
	}
	$v = $GLOBALS['dirs_supply_val'];
	$k = $v['kind'] ?? ( isset( $_GET['change'] ) ? 'change' : 'missing' );
	$h = dirs_supply_errs_html( array( 'kind' => 'What is it about', 'cname' => 'Course name', 'ctown' => 'Town or county', 'curl' => 'Official website', 'cdet' => 'Details', 'cemail' => 'Your email', 'adult' => '18 or over' ) )
		. '<p class="ds-lead">Know a course we have missed, or something that has changed? Tell us here. We check it against the course\'s own website first; nothing is published automatically. Already listed? The quickest way is the <b>Report a change</b> link on its page.</p>'
		. '<form class="ds-acard ds-aform ds-rform" method="post" action="' . esc_url( home_url( '/suggest-a-course/' ) ) . '" novalidate><input type="hidden" name="dirs_form" value="suggest">' . wp_nonce_field( 'dirs_suggest', '_dirs', false, false ) . dirs_supply_spam_fields()
		. '<fieldset class="ds-rfs' . ( isset( $GLOBALS['dirs_supply_err']['kind'] ) ? ' has-err' : '' ) . '"><legend>What is it about?</legend><div class="ds-rrad">'
		. '<span class="ds-chk"><input id="ds-s-kind" type="radio" name="kind" value="missing"' . checked( 'missing', $k, false ) . '><label for="ds-s-kind">A course that is missing</label></span>'
		. '<span class="ds-chk"><input id="ds-s-kind2" type="radio" name="kind" value="change"' . checked( 'change', $k, false ) . '><label for="ds-s-kind2">A change to a listed course</label></span></div></fieldset>'
		. '<p class="ds-fld ds-spick" id="ds-spick"' . ( 'change' === $k ? '' : ' hidden' ) . '><label for="ds-s-q">Find the listed course <span class="ds-opt">(optional)</span></label><span class="ds-help" id="ds-s-qh">Start typing its name, then pick it from the list. Can\'t find it? Just fill in the name below.</span><input id="ds-s-q" type="text" name="cq" list="ds-s-ql" autocomplete="off" maxlength="150" aria-describedby="ds-s-qh" value="' . esc_attr( $v['cq'] ?? '' ) . '"><datalist id="ds-s-ql"></datalist><input type="hidden" name="cvenue" id="ds-s-v" value="' . (int) ( $v['cvenue'] ?? 0 ) . '"></p>'
		. dirs_supply_fld( 'cname', 'Course name', 'text', true, '', $v['cname'] ?? '', 150 )
		. dirs_supply_fld( 'ctown', 'Town or county', 'text', true, '', $v['ctown'] ?? '', 120 )
		. dirs_supply_fld( 'curl', 'Course\'s official website', 'url', false, 'Helps us check it quickly.', $v['curl'] ?? '', 500 )
		. dirs_supply_fld( 'cdet', 'Details', 'textarea', true, 'For example: visitors welcome, 9 holes, or the new green fee. No personal names or phone numbers, please.', $v['cdet'] ?? '', 3000 )
		. dirs_supply_fld( 'cemail', 'Your email', 'email', false, 'Only if you would like a reply. We don\'t use it for anything else.', $v['cemail'] ?? '', 190 )
		. dirs_supply_tick( 'adult', 'I am 18 or over', ! empty( $v['adult'] ) )
		. dirs_supply_privacy_line()
		. '<button type="submit" class="ds-btn green ds-abig">Send suggestion</button></form>'
		. '<script>(function(){var p=document.getElementById("ds-spick"),q=document.getElementById("ds-s-q"),l=document.getElementById("ds-s-ql"),v=document.getElementById("ds-s-v"),m={},t;if(!p)return;function sh(){var c=document.getElementById("ds-s-kind2");p.hidden=!(c&&c.checked);}document.querySelectorAll("input[name=kind]").forEach(function(r){r.addEventListener("change",sh);});sh();q.addEventListener("input",function(){var s=q.value.trim();if(m[s]){v.value=m[s].id;var n=document.getElementById("ds-s-cname"),w=document.getElementById("ds-s-ctown");if(n)n.value=m[s].n;if(w&&!w.value)w.value=m[s].t;return;}v.value=0;clearTimeout(t);if(s.length<3)return;t=setTimeout(function(){fetch("/?dirs_cq="+encodeURIComponent(s)).then(function(r){return r.json();}).then(function(a){l.innerHTML="";a.forEach(function(x){var k=x.n+" ("+x.t+")";m[k]=x;var o=document.createElement("option");o.value=k;l.appendChild(o);});}).catch(function(){});},250);});})();</script>';
	return dirs_acct_shell( $t, $h, 'is-report' );
}
/* Show the kind in the reports list. */
add_action( 'manage_dirs_report_posts_custom_column', function ( $col, $id ) {
	if ( 'dirs_types' === $col ) {
		$k = get_post_meta( $id, '_dirs_kind', true );
		if ( $k ) { echo ' <b>' . esc_html( 'missing' === $k ? 'Missing course' : ( 'claim' === $k ? 'Verified club edit' : 'Suggested change' ) ) . '</b>'; }
	}
}, 20, 2 );

/* ================================================================ 3. badge */
add_action( 'init', function () {
	if ( 'svg' !== ( $_GET['dirs_badge'] ?? '' ) ) { return; }
	$n = dirs_supply_name();
	$w = dirs_badge_w();
	header( 'Content-Type: image/svg+xml; charset=utf-8' );
	header( 'Cache-Control: public, max-age=86400' );
	header( 'X-Robots-Tag: noindex' );
	$x = function ( $s ) { return htmlspecialchars( $s, ENT_XML1 | ENT_QUOTES, 'UTF-8' ); };
	echo '<svg xmlns="http://www.w3.org/2000/svg" width="' . $w . '" height="56" viewBox="0 0 ' . $w . ' 56" role="img" aria-label="' . $x( 'Visitors welcome on ' . $n ) . '">'
		. '<title>' . $x( 'Visitors welcome on ' . $n ) . '</title>'
		. '<rect x="1" y="1" width="' . ( $w - 2 ) . '" height="54" rx="10" fill="#fff" stroke="#1d6b3a" stroke-width="2"/>'
		. '<circle cx="28" cy="28" r="15" fill="#1d6b3a"/><path d="M25 18v20M25 18l9 4-9 4" stroke="#fff" stroke-width="2.4" fill="none" stroke-linecap="round" stroke-linejoin="round"/>'
		. '<text x="52" y="24" font-family="Arial,Helvetica,sans-serif" font-size="13" font-weight="700" fill="#1d6b3a">Visitors welcome</text>'
		. '<text x="52" y="41" font-family="Arial,Helvetica,sans-serif" font-size="12" fill="#222">on ' . $x( $n ) . '</text></svg>';
	exit;
}, 1 );
function dirs_badge_w() { return max( 200, 52 + (int) ceil( ( mb_strlen( dirs_supply_name() ) + 3 ) * 7.2 ) + 16 ); }
function dirs_badge_snippet( $venue ) {
	$alt = 'Visitors welcome on ' . dirs_supply_name();
	return '<a href="' . esc_url( get_permalink( $venue ) ) . '" title="' . esc_attr( html_entity_decode( get_the_title( $venue ), ENT_QUOTES ) . ' on ' . dirs_supply_name() ) . '"><img src="' . esc_url( home_url( '/?dirs_badge=svg' ) ) . '" alt="' . esc_attr( $alt ) . '" width="' . dirs_badge_w() . '" height="56" loading="lazy"></a>';
}
function dirs_render_badge() {
	$t = 'Visitors welcome badge';
	$venue = dirs_report_venue( (int) ( $_GET['venue'] ?? 0 ) );
	if ( ! $venue ) {
		return dirs_acct_shell( $t, dirs_notice( 'info', 'Open your club\'s page and use its <b>Get a badge</b> link to get the code for your website.' ) . '<p class="ds-aalt"><a href="' . esc_url( dirs_places_url() ) . '">Find your club</a></p>', 'is-report' );
	}
	$name = html_entity_decode( get_the_title( $venue ), ENT_QUOTES );
	$snip = dirs_badge_snippet( $venue );
	$h = '<p class="ds-lead">A free badge for <b>' . esc_html( $name ) . '</b>\'s website. It tells visiting golfers the club welcomes them and links to your listing on ' . esc_html( dirs_supply_name() ) . '. No sign-up, no cost.</p>'
		. '<div class="ds-acard"><h2>Preview</h2><p class="ds-badge-prev">' . $snip . '</p>'
		. '<p class="ds-fld"><label for="ds-badge-code">Copy this code into your website</label><span class="ds-help" id="ds-badge-h">Paste it where your site allows HTML, for example a footer or "Visitors" page.</span><textarea id="ds-badge-code" rows="5" readonly aria-describedby="ds-badge-h" onclick="this.select()">' . esc_textarea( $snip ) . '</textarea></p>'
		. '<p class="ds-help">Please only add the badge if visitors are welcome at ' . esc_html( $name ) . '. Something wrong on the listing? <a href="' . esc_url( dirs_report_url( $venue->ID ) ) . '">Report a change</a> or <a href="' . esc_url( dirs_claim_url( $venue->ID ) ) . '">claim this listing</a>.</p></div>'
		. '<p class="ds-aalt"><a href="' . esc_url( get_permalink( $venue ) ) . '">Back to ' . esc_html( $name ) . '</a></p>';
	return dirs_acct_shell( $t, $h, 'is-report' );
}

/* ================================================================ 4. claim this listing */
function dirs_claim_url( $vid = 0, $args = array() ) {
	$u = home_url( '/claim-listing/' );
	return add_query_arg( array_merge( $vid ? array( 'venue' => (int) $vid ) : array(), $args ), $u );
}
function dirs_badge_url( $vid ) { return add_query_arg( 'venue', (int) $vid, home_url( '/club-badge/' ) ); }
/** Domains a claim email may use: the website's, plus the official contact email's (if not free mail). */
function dirs_claim_domains( $vid ) {
	$r  = dirs_venue_row( (int) $vid );
	$d  = array( dirs_supply_host( (string) ( $r['website'] ?? '' ) ) );
	$em = strtolower( trim( (string) ( $r['email'] ?? '' ) ) );
	if ( is_email( $em ) ) { $d[] = substr( strrchr( $em, '@' ), 1 ); }
	return array_values( array_unique( array_diff( array_filter( $d ), (array) dirs_cfg( 'supply.free_mail', array() ) ) ) );
}
function dirs_claim_venue_site( $vid ) {
	$r = dirs_venue_row( (int) $vid );
	return $r ? (string) ( $r['website'] ?? '' ) : '';
}
/** Valid claim post for an id + raw key and the stage it must be in, else null. */
function dirs_claim_get( $cid, $key, $statuses ) {
	$c = get_post( (int) $cid );
	if ( ! $c || 'dirs_claim' !== $c->post_type || ! in_array( $c->post_status, (array) $statuses, true ) ) { return null; }
	$hash = (string) get_post_meta( $c->ID, '_dirs_key', true );
	$exp  = (int) get_post_meta( $c->ID, '_dirs_key_exp', true );
	if ( '' === $hash || '' === (string) $key || ! hash_equals( $hash, hash_hmac( 'sha256', (string) $key, wp_salt( 'auth' ) ) ) || time() > $exp ) { return null; }
	return $c;
}
add_action( 'template_redirect', function () {
	if ( ! dirs_is_supply_page( 'claim-listing' ) ) { return; }
	// Verification link: mark verified (once), then show the edit form.
	if ( 'GET' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) && isset( $_GET['claim'], $_GET['k'] ) ) {
		$c = dirs_claim_get( $_GET['claim'], sanitize_text_field( wp_unslash( $_GET['k'] ) ), array( 'dirs_unverified', 'dirs_verified', 'dirs_approved' ) );
		if ( $c && 'dirs_unverified' === $c->post_status ) {
			wp_update_post( array( 'ID' => $c->ID, 'post_status' => 'dirs_verified' ) );
			update_post_meta( $c->ID, '_dirs_verified_at', wp_date( 'Y-m-d H:i' ) );
			update_post_meta( $c->ID, '_dirs_key_exp', time() + 7 * DAY_IN_SECONDS ); // edit window
			dirs_supply_mail( dirs_supply_admin_to(), '[' . dirs_supply_name() . '] Listing claim verified: ' . html_entity_decode( get_the_title( (int) get_post_meta( $c->ID, '_dirs_venue_id', true ) ), ENT_QUOTES ), array( 'A club verified an email on its own website domain. Approve or reject the claim in wp-admin:', admin_url( 'post.php?post=' . $c->ID . '&action=edit' ) ) );
		}
		$GLOBALS['dirs_claim_ok'] = $c;
		return;
	}
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) { return; }
	$form = $_POST['dirs_form'] ?? '';
	if ( 'claim' === $form ) {
		$vid   = (int) ( $_POST['venue'] ?? 0 );
		$venue = dirs_report_venue( $vid );
		$em    = strtolower( trim( sanitize_text_field( wp_unslash( $_POST['cemail'] ?? '' ) ) ) );
		$GLOBALS['dirs_supply_val'] = array( 'cemail' => $em, 'adult' => ! empty( $_POST['adult'] ), 'role' => ! empty( $_POST['role'] ) );
		$g = dirs_supply_spam_gate( 'dirs_claim_' . $vid );
		if ( 'bot' === $g ) { wp_safe_redirect( dirs_claim_url( $vid, array( 'sent' => 1 ) ) ); exit; }
		if ( 'err' === $g ) { return; }
		if ( ! $venue ) { dirs_supply_e( 'form', 'We could not find that club.' ); return; }
		$site = dirs_claim_venue_site( $vid );
		if ( ! is_email( $em ) ) { dirs_supply_e( 'cemail', 'Enter a valid email address.' ); }
		elseif ( ! dirs_supply_email_ok( $em, $site, (string) ( dirs_venue_row( $vid )['email'] ?? '' ) ) ) { dirs_supply_e( 'cemail', 'Use an email address on the club\'s own domain (@' . implode( ' or @', dirs_claim_domains( $vid ) ) . '). Personal addresses can\'t be used to claim a listing.' ); }
		if ( empty( $_POST['role'] ) ) { dirs_supply_e( 'role', 'Please confirm you work for or run the club.' ); }
		if ( empty( $_POST['adult'] ) ) { dirs_supply_e( 'adult', 'Please confirm you are 18 or over.' ); }
		if ( $GLOBALS['dirs_supply_err'] ) { return; }
		$key = wp_generate_password( 32, false, false );
		$cid = wp_insert_post( array(
			'post_type' => 'dirs_claim', 'post_status' => 'dirs_unverified', 'post_title' => mb_substr( html_entity_decode( get_the_title( $venue ), ENT_QUOTES ) . ' – ' . $em, 0, 180 ),
			'meta_input' => array( '_dirs_venue_id' => $vid, '_dirs_email' => $em, '_dirs_key' => hash_hmac( 'sha256', $key, wp_salt( 'auth' ) ), '_dirs_key_exp' => time() + HOUR_IN_SECONDS * (int) dirs_cfg( 'supply.claim_hours', 48 ), '_dirs_site_host' => implode( ', ', dirs_claim_domains( $vid ) ) ),
		), true );
		if ( is_wp_error( $cid ) || ! $cid ) { dirs_supply_e( 'form', 'Sorry, something went wrong. Please try again.' ); return; }
		dirs_report_rate_ok( true );
		dirs_supply_mail( $em, 'Confirm your listing on ' . dirs_supply_name(), array(
			'Hello,', 'Someone asked to manage the listing for ' . html_entity_decode( get_the_title( $venue ), ENT_QUOTES ) . ' on ' . dirs_supply_name() . ' using this email address.',
			'To confirm, open this link within ' . (int) dirs_cfg( 'supply.claim_hours', 48 ) . " hours:\n" . dirs_claim_url( 0, array( 'claim' => $cid, 'k' => $key ) ),
			'If this wasn\'t you, ignore this email and nothing will change.',
		) );
		wp_safe_redirect( dirs_claim_url( $vid, array( 'sent' => 1 ) ) );
		exit;
	}
	if ( 'claim_edit' === $form ) {
		$cid = (int) ( $_POST['claim'] ?? 0 );
		$key = sanitize_text_field( wp_unslash( $_POST['k'] ?? '' ) );
		$c   = dirs_claim_get( $cid, $key, array( 'dirs_verified', 'dirs_approved' ) );
		$GLOBALS['dirs_claim_ok'] = $c;
		if ( ! $c ) { dirs_supply_e( 'form', 'This link has expired. Please start the claim again from your club\'s page.' ); return; }
		if ( ! wp_verify_nonce( $_POST['_dirs'] ?? '', 'dirs_claim_edit_' . $cid ) ) { dirs_supply_e( 'form', 'This form has expired. Please send it again.' ); return; }
		$vid  = (int) get_post_meta( $cid, '_dirs_venue_id', true );
		$row  = dirs_venue_row( $vid );
		$prop = array();
		$GLOBALS['dirs_supply_val'] = array();
		foreach ( dirs_claim_fields() as $f => $meta ) {
			if ( ! isset( $_POST[ $f ] ) ) { continue; } // field not sent: no change
			$val = 'textarea' === $meta[1] ? trim( sanitize_textarea_field( wp_unslash( $_POST[ $f ] ?? '' ) ) ) : trim( sanitize_text_field( wp_unslash( $_POST[ $f ] ?? '' ) ) );
			$GLOBALS['dirs_supply_val'][ $f ] = $val;
			if ( 'url' === $meta[1] && '' !== $val && ! preg_match( '#^https?://[^\s/]+\.[^\s]+$#i', $val ) ) { dirs_supply_e( $f, 'Enter a full web address starting with https://.' ); }
			if ( 'money' === $meta[1] && '' !== $val && ! preg_match( '/^\d{1,4}(\.\d{1,2})?$/', ltrim( $val, '£' ) ) ) { dirs_supply_e( $f, 'Enter an amount in pounds, for example 45 or 45.50.' ); }
			if ( mb_strlen( $val ) > 1000 ) { dirs_supply_e( $f, 'Please keep this under 1,000 characters.' ); }
			$cur = (string) ( $row[ $f ] ?? '' );
			if ( 'money' === $meta[1] ) { $val = ltrim( $val, '£' ); $cur = (float) $cur > 0 ? rtrim( rtrim( number_format( (float) $cur, 2, '.', '' ), '0' ), '.' ) : ''; }
			if ( $val !== $cur ) { $prop[ $f ] = array( 'old' => $cur, 'new' => $val ); }
		}
		$photos = dirs_supply_photos_on() ? dirs_photo_take_uploads( $cid, $vid ) : array();
		if ( $GLOBALS['dirs_supply_err'] ) { return; }
		if ( ! $prop && ! $photos ) { dirs_supply_e( 'form', 'Nothing has changed yet. Edit a field, then send it.' ); return; }
		if ( $prop ) {
			$lines = array();
			foreach ( $prop as $f => $p ) { $lines[] = dirs_claim_fields()[ $f ][0] . ":\n  now: " . ( '' !== $p['old'] ? $p['old'] : '(empty)' ) . "\n  club says: " . ( '' !== $p['new'] ? $p['new'] : '(remove)' ); }
			$rid = wp_insert_post( array(
				'post_type' => 'dirs_report', 'post_status' => 'dirs_new',
				'post_title' => mb_substr( html_entity_decode( get_the_title( $vid ), ENT_QUOTES ) . ' – verified club edit', 0, 180 ),
				'post_content' => "Sent by an address on the club's own domain (" . get_post_meta( $cid, '_dirs_email', true ) . "), claim #$cid. Still check it against the club's website.\n\n" . implode( "\n\n", $lines ),
				'meta_input' => array( '_dirs_venue_id' => $vid, '_dirs_types' => array( 'other' ), '_dirs_kind' => 'claim', '_dirs_claim_id' => $cid, '_dirs_proposed' => $prop, '_dirs_owner' => 'yes', '_dirs_email' => (string) get_post_meta( $cid, '_dirs_email', true ), '_dirs_source' => dirs_claim_venue_site( $vid ) ),
			), true );
			dirs_supply_mail( dirs_supply_admin_to(), '[' . dirs_supply_name() . '] Verified club edit: ' . html_entity_decode( get_the_title( $vid ), ENT_QUOTES ), array( 'Waiting in Listing reports (nothing has changed on the site):', admin_url( 'post.php?post=' . (int) $rid . '&action=edit' ) ) );
		}
		wp_safe_redirect( add_query_arg( array( 'claim' => $cid, 'k' => $key, 'saved' => 1 ), home_url( '/claim-listing/' ) ) );
		exit;
	}
}, 5 );
/** Editable fields: column => [label, type, help]. */
function dirs_claim_fields() {
	return array(
		'visitor_times'      => array( 'When visitors can play', 'textarea', 'For example: weekdays after 10am, weekends after 2pm.' ),
		'visitor_rules'      => array( 'Visitor rules', 'textarea', 'Handicap certificate, dress code, booking ahead.' ),
		'green_fee_weekday'  => array( 'Weekday visitor green fee (£)', 'money', '' ),
		'green_fee_weekend'  => array( 'Weekend visitor green fee (£)', 'money', '' ),
		'prices_url'         => array( 'Page on your website with your prices', 'url', '' ),
		'booking_url'        => array( 'Your online tee booking page', 'url', 'Only a page your own website links to.' ),
		'website'            => array( 'Club website', 'url', '' ),
	);
}
function dirs_render_claim() {
	$t = 'Claim this listing';
	$c = $GLOBALS['dirs_claim_ok'] ?? null;
	if ( isset( $_GET['claim'] ) || isset( $_POST['claim'] ) ) {
		if ( ! $c ) {
			return dirs_acct_shell( $t, dirs_supply_errs_html( array() ) . dirs_notice( 'info', 'This link has expired or is not valid. Please start again from your club\'s page.' ), 'is-report' );
		}
		return dirs_acct_shell( 'Update your listing', dirs_render_claim_edit( $c ), 'is-report' );
	}
	$vid   = (int) ( $_REQUEST['venue'] ?? 0 );
	$venue = dirs_report_venue( $vid );
	if ( ! $venue ) {
		return dirs_acct_shell( $t, dirs_notice( 'info', 'Open your club\'s page and use its <b>Claim this listing</b> link.' ) . '<p class="ds-aalt"><a href="' . esc_url( dirs_places_url() ) . '">Find your club</a></p>', 'is-report' );
	}
	$name = html_entity_decode( get_the_title( $venue ), ENT_QUOTES );
	$host = dirs_supply_host( dirs_claim_venue_site( $vid ) );
	if ( ! empty( $_GET['sent'] ) && 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
		return dirs_acct_shell( $t, '<div class="ds-acard ds-rthanks" role="status"><h2>Check your email</h2><p>If that address is on the club\'s own website domain, we have sent it a link. Open it to update <b>' . esc_html( $name ) . '</b>. Changes are checked before they appear.</p><p class="ds-abtns"><a class="ds-btn" href="' . esc_url( get_permalink( $venue ) ) . '">Back to ' . esc_html( $name ) . '</a></p></div>', 'is-report' );
	}
	$v = $GLOBALS['dirs_supply_val'];
	$h = dirs_supply_errs_html( array( 'cemail' => 'Club email', 'role' => 'Your role', 'adult' => '18 or over' ) )
		. '<p class="ds-lead">Run <b>' . esc_html( $name ) . '</b>? Claim the listing to send us updates to green fees, visitor times and booking links. It\'s free.</p>'
		. '<p class="ds-claimnext"><b>What happens next:</b> we email a link to the club address you give. The link expires in ' . (int) dirs_cfg( 'supply.claim_hours', 48 ) . ' hours. Open it to send your changes, and we check every change by hand before it appears.</p>'
		. '<p class="ds-claimalt">No club email? Contact us at ' . esc_html( function_exists( 'dirs_brand' ) ? dirs_brand( 'contact', '[CONTACT EMAIL TBC]' ) : (string) dirs_cfg( 'brand.contact', '[CONTACT EMAIL TBC]' ) ) . '.</p>';
	if ( '' === $host ) {
		return dirs_acct_shell( $t, $h . dirs_notice( 'info', 'We don\'t have this club\'s website yet, so we can\'t check a club email address. Please <a href="' . esc_url( dirs_report_url( $vid ) ) . '">report a change</a> with a link to your website instead.' ), 'is-report' );
	}
	$h .= '<form class="ds-acard ds-aform ds-rform" method="post" action="' . esc_url( dirs_claim_url( $vid ) ) . '" novalidate><input type="hidden" name="dirs_form" value="claim"><input type="hidden" name="venue" value="' . (int) $vid . '">' . wp_nonce_field( 'dirs_claim_' . $vid, '_dirs', false, false ) . dirs_supply_spam_fields()
		. dirs_supply_fld( 'cemail', 'Club email address', 'email', true, 'It must end in @' . implode( ' or @', dirs_claim_domains( $vid ) ) . ', the club\'s own domain. We send a link there to check it.', $v['cemail'] ?? '', 190 )
		. dirs_supply_tick( 'role', 'I work for or run ' . esc_html( $name ), ! empty( $v['role'] ) )
		. dirs_supply_tick( 'adult', 'I am 18 or over', ! empty( $v['adult'] ) )
		. dirs_supply_privacy_line()
		. '<button type="submit" class="ds-btn green ds-abig">Send link</button></form>'
		. '<p class="ds-aalt"><a href="' . esc_url( get_permalink( $venue ) ) . '">Back to ' . esc_html( $name ) . '</a></p>';
	return dirs_acct_shell( $t, $h, 'is-report' );
}
function dirs_render_claim_edit( $c ) {
	$vid  = (int) get_post_meta( $c->ID, '_dirs_venue_id', true );
	$row  = dirs_venue_row( $vid );
	$name = html_entity_decode( get_the_title( $vid ), ENT_QUOTES );
	$key  = sanitize_text_field( wp_unslash( $_REQUEST['k'] ?? '' ) );
	$v    = $GLOBALS['dirs_supply_val'];
	$h    = dirs_supply_errs_html( array_map( function ( $m ) { return $m[0]; }, dirs_claim_fields() ) );
	if ( ! empty( $_GET['saved'] ) && 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
		$h .= '<div class="ds-note-box ok" role="status"><b>Thank you.</b> We have your changes. We check them against your website before they appear on the listing.</div>';
	}
	$h .= '<p class="ds-lead">Your email is confirmed for <b>' . esc_html( $name ) . '</b>. Change anything that is out of date below. We check every change against your website before it appears; nothing updates straight away.</p>'
		. '<form class="ds-acard ds-aform ds-rform" method="post" enctype="multipart/form-data" action="' . esc_url( home_url( '/claim-listing/' ) ) . '" novalidate><input type="hidden" name="dirs_form" value="claim_edit"><input type="hidden" name="claim" value="' . (int) $c->ID . '"><input type="hidden" name="k" value="' . esc_attr( $key ) . '">' . wp_nonce_field( 'dirs_claim_edit_' . $c->ID, '_dirs', false, false );
	foreach ( dirs_claim_fields() as $f => $m ) {
		$cur = (string) ( $row[ $f ] ?? '' );
		if ( 'money' === $m[1] ) { $cur = (float) $cur > 0 ? rtrim( rtrim( number_format( (float) $cur, 2, '.', '' ), '0' ), '.' ) : ''; }
		$h .= dirs_supply_fld( $f, $m[0], 'money' === $m[1] ? 'text' : ( 'url' === $m[1] ? 'url' : $m[1] ), false, $m[2], $v[ $f ] ?? $cur, 'textarea' === $m[1] ? 1000 : 500 );
	}
	if ( dirs_supply_photos_on() ) { $h .= dirs_photo_fields(); }
	$h .= '<button type="submit" class="ds-btn green ds-abig">Send changes for checking</button></form><p class="ds-aalt"><a href="' . esc_url( get_permalink( $vid ) ) . '">Back to ' . esc_html( $name ) . '</a> · <a href="' . esc_url( dirs_badge_url( $vid ) ) . '">Get a visitors badge</a></p>';
	return $h;
}
/* Admin: claims list + status box. Approving sets _dirs_claimed on the venue (dashboard "Claimed"). */
add_filter( 'manage_dirs_claim_posts_columns', function () {
	return array( 'cb' => '<input type="checkbox">', 'title' => 'Claim', 'dirs_venue' => 'Venue', 'dirs_host' => 'Club domain', 'dirs_status' => 'Status', 'date' => 'Received' );
} );
add_action( 'manage_dirs_claim_posts_custom_column', function ( $col, $id ) {
	$v = (int) get_post_meta( $id, '_dirs_venue_id', true );
	if ( 'dirs_venue' === $col ) { echo $v ? '<a href="' . esc_url( get_permalink( $v ) ) . '" target="_blank" rel="noopener">' . esc_html( get_the_title( $v ) ) . '</a>' : '–'; }
	if ( 'dirs_host' === $col ) { echo esc_html( (string) get_post_meta( $id, '_dirs_site_host', true ) ); }
	if ( 'dirs_status' === $col ) { echo esc_html( dirs_claim_statuses()[ get_post_status( $id ) ] ?? get_post_status( $id ) ); }
}, 10, 2 );
add_action( 'add_meta_boxes_dirs_claim', function () {
	remove_meta_box( 'submitdiv', 'dirs_claim', 'side' );
	remove_meta_box( 'slugdiv', 'dirs_claim', 'normal' );
	add_meta_box( 'dirs_claim_box', 'Claim', function ( $post ) {
		$v = (int) get_post_meta( $post->ID, '_dirs_venue_id', true );
		echo '<p><b>Venue:</b> <a href="' . esc_url( get_permalink( $v ) ) . '" target="_blank" rel="noopener">' . esc_html( get_the_title( $v ) ) . '</a> (#' . $v . ')<br><b>Email:</b> ' . esc_html( (string) get_post_meta( $post->ID, '_dirs_email', true ) ) . '<br><b>Club website domain:</b> ' . esc_html( (string) get_post_meta( $post->ID, '_dirs_site_host', true ) ) . '<br><b>Email verified:</b> ' . esc_html( (string) get_post_meta( $post->ID, '_dirs_verified_at', true ) ?: 'not yet' ) . '</p><p class="description">Approve only once the email is verified and the domain is the one on the club\'s own website. Approving marks the listing as claimed; it never changes any listing facts.</p>';
	}, 'dirs_claim', 'normal', 'high' );
	add_meta_box( 'dirs_claim_status', 'Status', function ( $post ) {
		wp_nonce_field( 'dirs_claim_status', '_dirs_cs' );
		echo '<p><select name="post_status" style="width:100%" aria-label="Status">';
		foreach ( dirs_claim_statuses() as $k => $l ) { echo '<option value="' . esc_attr( $k ) . '"' . selected( $post->post_status, $k, false ) . '>' . esc_html( $l ) . '</option>'; }
		echo '</select></p><p><input type="submit" name="save" class="button button-primary" value="Save status"></p>';
	}, 'dirs_claim', 'side', 'high' );
} );
add_filter( 'wp_insert_post_data', function ( $data, $postarr ) {
	if ( 'dirs_claim' !== $data['post_type'] || in_array( $data['post_status'], array( 'trash', 'auto-draft', 'inherit' ), true ) ) { return $data; }
	$old = ! empty( $postarr['ID'] ) ? get_post_status( $postarr['ID'] ) : '';
	if ( ! isset( dirs_claim_statuses()[ $data['post_status'] ] ) ) { $data['post_status'] = isset( dirs_claim_statuses()[ $old ] ) ? $old : 'dirs_unverified'; }
	if ( 'dirs_approved' === $data['post_status'] && 'dirs_unverified' === $old ) { $data['post_status'] = 'dirs_unverified'; } // can't approve before the email is verified
	return $data;
}, 20, 2 );
add_action( 'transition_post_status', function ( $new, $old, $post ) {
	if ( 'dirs_claim' !== $post->post_type ) { return; }
	$v = (int) get_post_meta( $post->ID, '_dirs_venue_id', true );
	if ( ! $v ) { return; }
	if ( 'dirs_approved' === $new ) { update_post_meta( $v, '_dirs_claimed', '1' ); }
	elseif ( 'dirs_approved' === $old ) { delete_post_meta( $v, '_dirs_claimed' ); }
}, 10, 3 );

/* ================================================================ 5. photos (OFF by default) */
function dirs_photo_fields() {
	$v = $GLOBALS['dirs_supply_val'];
	return '<fieldset class="ds-rfs"><legend>Add photos <span class="ds-opt">(optional, up to 3)</span></legend>'
		. '<p class="ds-fld"><label for="ds-s-photos">Photos (JPEG, PNG or WebP, up to ' . (int) dirs_cfg( 'supply.photo_max_mb', 5 ) . ' MB each)</label><input id="ds-s-photos" type="file" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple></p>'
		. dirs_supply_fld( 'pcredit', 'Credit', 'text', false, 'How to credit the photo, for example the club name or photographer.', $v['pcredit'] ?? '', 120 )
		. dirs_supply_tick( 'pperm', esc_html( str_replace( '[GOLF NAME TBC]', dirs_supply_name(), (string) dirs_cfg( 'supply.photo_licence', '' ) ) ), ! empty( $v['pperm'] ) )
		. '</fieldset>';
}
/** Store uploads as private attachments with permission + licence; returns attachment ids. Nothing is shown until approved. */
function dirs_photo_take_uploads( $cid, $vid ) {
	$f = $_FILES['photos'] ?? null;
	if ( ! $f || empty( $f['name'] ) || ! array_filter( (array) $f['name'] ) ) { return array(); }
	$GLOBALS['dirs_supply_val']['pcredit'] = trim( sanitize_text_field( wp_unslash( $_POST['pcredit'] ?? '' ) ) );
	$GLOBALS['dirs_supply_val']['pperm']   = ! empty( $_POST['pperm'] );
	if ( empty( $_POST['pperm'] ) ) { dirs_supply_e( 'pperm', 'Tick the box to confirm you have permission and agree to the licence.' ); return array(); }
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	$ids = array();
	$lic = str_replace( '[GOLF NAME TBC]', dirs_supply_name(), (string) dirs_cfg( 'supply.photo_licence', '' ) );
	foreach ( array_slice( array_keys( (array) $f['name'] ), 0, 3 ) as $i ) {
		if ( UPLOAD_ERR_OK !== (int) $f['error'][ $i ] ) { continue; }
		if ( $f['size'][ $i ] > MB_IN_BYTES * (int) dirs_cfg( 'supply.photo_max_mb', 5 ) ) { dirs_supply_e( 'photos', 'Each photo must be under ' . (int) dirs_cfg( 'supply.photo_max_mb', 5 ) . ' MB.' ); continue; }
		$chk = wp_check_filetype_and_ext( $f['tmp_name'][ $i ], $f['name'][ $i ], array( 'jpg|jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp' ) );
		if ( empty( $chk['type'] ) || ! @getimagesize( $f['tmp_name'][ $i ] ) ) { dirs_supply_e( 'photos', 'Photos must be JPEG, PNG or WebP images.' ); continue; }
		$one = array( 'name' => 'club-' . $vid . '-' . wp_generate_password( 8, false ) . '.' . $chk['ext'], 'type' => $chk['type'], 'tmp_name' => $f['tmp_name'][ $i ], 'error' => 0, 'size' => $f['size'][ $i ] );
		$up  = wp_handle_upload( $one, array( 'test_form' => false, 'action' => 'dirs_photo' ) );
		if ( ! empty( $up['error'] ) ) { continue; }
		$aid = wp_insert_attachment( array( 'post_mime_type' => $up['type'], 'post_title' => 'Pending club photo – ' . html_entity_decode( get_the_title( $vid ), ENT_QUOTES ), 'post_status' => 'private' ), $up['file'] );
		if ( ! $aid ) { continue; }
		wp_update_attachment_metadata( $aid, wp_generate_attachment_metadata( $aid, $up['file'] ) );
		foreach ( array( '_dirs_photo_status' => 'pending', '_dirs_photo_venue' => $vid, '_dirs_photo_claim' => $cid, '_dirs_photo_licence' => $lic, '_dirs_photo_permission' => wp_date( 'Y-m-d H:i:s T' ) . ' by ' . get_post_meta( $cid, '_dirs_email', true ), '_dirs_photo_credit' => $GLOBALS['dirs_supply_val']['pcredit'] ) as $k => $val ) {
			update_post_meta( $aid, $k, $val );
		}
		$ids[] = $aid;
	}
	if ( $ids ) {
		dirs_supply_mail( dirs_supply_admin_to(), '[' . dirs_supply_name() . '] ' . count( $ids ) . ' club photo(s) to approve', array( admin_url( 'tools.php?page=dirs-photos' ) ) );
	}
	return $ids;
}
function dirs_photo_queue_page() {
	if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Not allowed.' ); }
	if ( isset( $_POST['dirs_photo'], $_POST['act'] ) && check_admin_referer( 'dirs_photo_q' ) ) {
		$aid = (int) $_POST['dirs_photo'];
		if ( 'pending' === get_post_meta( $aid, '_dirs_photo_status', true ) ) {
			if ( 'approve' === $_POST['act'] ) {
				update_post_meta( $aid, '_dirs_photo_status', 'approved' );
				wp_update_post( array( 'ID' => $aid, 'post_status' => 'inherit', 'post_parent' => (int) get_post_meta( $aid, '_dirs_photo_venue', true ) ) );
				update_post_meta( (int) get_post_meta( $aid, '_dirs_photo_venue', true ), '_thumbnail_id', $aid );
			} else {
				update_post_meta( $aid, '_dirs_photo_status', 'rejected' );
			}
		}
	}
	$q = get_posts( array( 'post_type' => 'attachment', 'post_status' => array( 'private', 'inherit' ), 'meta_key' => '_dirs_photo_status', 'meta_value' => 'pending', 'numberposts' => 50 ) );
	echo '<div class="wrap"><h1>Photo queue</h1><p>Club photos waiting for approval. Pending photos are never shown on the site. Check the permission and licence before approving.</p>';
	if ( ! $q ) { echo '<p>No photos waiting.</p>'; }
	foreach ( $q as $a ) {
		$v = (int) get_post_meta( $a->ID, '_dirs_photo_venue', true );
		echo '<div style="display:flex;gap:16px;border:1px solid #ccd0d4;background:#fff;padding:12px;margin:10px 0">' . wp_get_attachment_image( $a->ID, 'thumbnail' ) . '<div><p><b>' . esc_html( get_the_title( $v ) ) . '</b> (#' . $v . ')<br>Credit: ' . esc_html( (string) get_post_meta( $a->ID, '_dirs_photo_credit', true ) ?: '–' ) . '<br>Permission: ' . esc_html( (string) get_post_meta( $a->ID, '_dirs_photo_permission', true ) ) . '<br>Licence: <i>' . esc_html( (string) get_post_meta( $a->ID, '_dirs_photo_licence', true ) ) . '</i></p><form method="post">' . wp_nonce_field( 'dirs_photo_q', '_wpnonce', true, false ) . '<input type="hidden" name="dirs_photo" value="' . (int) $a->ID . '"><button class="button button-primary" name="act" value="approve">Approve</button> <button class="button" name="act" value="reject">Reject</button></form></div></div>';
	}
	echo '</div>';
}
/* Pending / rejected club photos are never served as attachment pages. */
add_action( 'template_redirect', function () {
	if ( is_attachment() && in_array( get_post_meta( get_queried_object_id(), '_dirs_photo_status', true ), array( 'pending', 'rejected' ), true ) ) {
		status_header( 404 ); nocache_headers(); include get_query_template( '404' ); exit;
	}
} );
