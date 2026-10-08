<?php
/**
 * "Report a change".
 * - Listing pages link to /report-a-change/?venue=ID (under the H1 trust line, in Key facts, and in the "Not yet listed" line).
 * - The page (slug report-a-change, template page-report-a-change.html, block dirs/report-change) shows a short form.
 * - Reports are saved as the private post type dirs_report ("Listing reports" in wp-admin) with status
 *   New / Checked / Fixed / Rejected and the venue ID in meta. Listing data is NEVER changed automatically.
 * - Spam: honeypot, signed minimum time-to-submit, per-IP rate limit (only an HMAC hash of the IP is kept, in a
 *   short-lived transient, never on the report), WordPress nonce. Cloudflare Turnstile switches on with the same
 *   DIRS_TURNSTILE_SITE / DIRS_TURNSTILE_SECRET constants as the sign-up form; extra checks can hook
 *   the 'dirs_report_spam_ok' filter and the 'dirs_report_form_extra' action.
 * - Each report emails dirs_report_recipient() (DIRS_REPORT_EMAIL in wp-config.php, else admin email; locally captured by mu-plugins/dirs-local-mail-log.php).
 */
defined( 'ABSPATH' ) || exit;

/**
 * 1.5.52: who receives report-a-change emails. Set it in wp-config.php on the live site, e.g.
 *   define( 'DIRS_REPORT_EMAIL', 'reports@example.co.uk' );
 * Falls back to the older DIRS_REPORT_TO constant, then the site admin email. Only ever used as the
 * wp_mail() recipient: never printed on a page, in markup, JSON, headers sent to the visitor or the report record.
 */
function dirs_report_recipient() {
	foreach ( array( 'DIRS_REPORT_EMAIL', 'DIRS_REPORT_TO' ) as $c ) {
		if ( defined( $c ) && is_email( trim( (string) constant( $c ) ) ) ) {
			return trim( (string) constant( $c ) );
		}
	}
	return (string) get_option( 'admin_email' );
}
const DIRS_REPORT_MIN_SECS  = 4;   // minimum time from page load to submit
const DIRS_REPORT_RATE_HOUR = 5;   // reports per IP per hour
const DIRS_REPORT_RATE_DAY  = 15;  // reports per IP per day

function dirs_report_types() {
	return (array) dirs_cfg( 'reports.types', array( 'other' => 'Something else' ) );
}
function dirs_report_statuses() {
	return array( 'dirs_new' => 'New', 'dirs_checked' => 'Checked', 'dirs_fixed' => 'Fixed', 'dirs_rejected' => 'Rejected' );
}
function dirs_report_url( $venue_id = 0 ) {
	$u = home_url( '/report-a-change/' );
	return $venue_id ? add_query_arg( 'venue', (int) $venue_id, $u ) : $u;
}
function dirs_is_report_page() {
	return is_page( 'report-a-change' );
}
/** Published venue post for a report, or null. */
function dirs_report_venue( $id ) {
	$p = get_post( (int) $id );
	return ( $p && 'gd_place' === $p->post_type && 'publish' === $p->post_status ) ? $p : null;
}

/* ---------------- Post type + statuses ---------------- */
add_action( 'init', function () {
	register_post_type( 'dirs_report', array(
		'labels'              => array(
			'name'               => ( dirs_n( 'One' ) . ' reports' ),
			'singular_name'      => ( dirs_n( 'One' ) . ' report' ),
			'menu_name'          => ( dirs_n( 'One' ) . ' reports' ),
			'all_items'          => 'All reports',
			'edit_item'          => ( dirs_n( 'One' ) . ' report' ),
			'search_items'       => 'Search reports',
			'not_found'          => 'No reports yet.',
			'not_found_in_trash' => 'No reports in the bin.',
		),
		'public'              => false,
		'publicly_queryable'  => false,
		'exclude_from_search' => true,
		'show_ui'             => true,
		'show_in_menu'        => true,
		'show_in_nav_menus'   => false,
		'show_in_admin_bar'   => false,
		'show_in_rest'        => false,
		'has_archive'         => false,
		'rewrite'             => false,
		'query_var'           => false,
		'menu_position'       => 26,
		'menu_icon'           => 'dashicons-flag',
		'supports'            => array( 'title' ),
		'capability_type'     => 'post',
		'capabilities'        => array( 'create_posts' => 'do_not_allow' ),
		'map_meta_cap'        => true,
	) );
	foreach ( dirs_report_statuses() as $k => $lab ) {
		register_post_status( $k, array(
			'label'                     => $lab,
			'public'                    => false,
			'internal'                  => false,
			'protected'                 => true,
			'exclude_from_search'       => true,
			'show_in_admin_all_list'    => true,
			'show_in_admin_status_list' => true,
			/* translators: %s: number of reports */
			'label_count'               => _n_noop( $lab . ' <span class="count">(%s)</span>', $lab . ' <span class="count">(%s)</span>' ),
		) );
	}
	register_block_type( 'dirs/report-change', array( 'render_callback' => 'dirs_render_report', 'supports' => array( 'html' => false ) ) );
} );

/* ---------------- Admin: menu badge, columns, report box, status box ---------------- */
function dirs_report_new_count() {
	$c = wp_count_posts( 'dirs_report' );
	return (int) ( $c->dirs_new ?? 0 );
}
add_action( 'admin_menu', function () {
	global $menu;
	$n = dirs_report_new_count();
	if ( ! $n || ! is_array( $menu ) ) {
		return;
	}
	foreach ( $menu as $i => $m ) {
		if ( 'edit.php?post_type=dirs_report' === ( $m[2] ?? '' ) ) {
			$menu[ $i ][0] .= ' <span class="awaiting-mod count-' . $n . '"><span class="pending-count" aria-hidden="true">' . $n . '</span><span class="screen-reader-text">' . $n . ' new</span></span>';
		}
	}
}, 99 );
add_filter( 'manage_dirs_report_posts_columns', function () {
	return array( 'cb' => '<input type="checkbox">', 'title' => 'Report', 'dirs_venue' => 'Venue', 'dirs_types' => "What's changed", 'dirs_owner' => 'Owner?', 'dirs_status' => 'Status', 'date' => 'Received' );
} );
add_action( 'manage_dirs_report_posts_custom_column', function ( $col, $id ) {
	if ( 'dirs_venue' === $col ) {
		$v = (int) get_post_meta( $id, '_dirs_venue_id', true );
		echo $v ? '<a href="' . esc_url( get_permalink( $v ) ) . '" target="_blank" rel="noopener">' . esc_html( get_the_title( $v ) ) . '</a> <span class="description">(#' . $v . ')</span>' : '–';
	} elseif ( 'dirs_types' === $col ) {
		echo esc_html( implode( ', ', array_intersect_key( dirs_report_types(), array_flip( (array) get_post_meta( $id, '_dirs_types', true ) ) ) ) );
	} elseif ( 'dirs_owner' === $col ) {
		echo 'yes' === get_post_meta( $id, '_dirs_owner', true ) ? '<b>Yes</b>' : 'No';
	} elseif ( 'dirs_status' === $col ) {
		echo esc_html( dirs_report_statuses()[ get_post_status( $id ) ] ?? get_post_status( $id ) );
	}
}, 10, 2 );
add_filter( 'post_row_actions', function ( $a, $post ) {
	if ( 'dirs_report' === $post->post_type ) {
		unset( $a['inline hide-if-no-js'], $a['view'] );
	}
	return $a;
}, 10, 2 );
add_filter( 'display_post_states', function ( $states, $post ) {
	return 'dirs_report' === $post->post_type ? array() : $states;
}, 10, 2 );
add_filter( 'bulk_actions-edit-dirs_report', function ( $a ) {
	unset( $a['edit'] );
	return $a;
} );
add_action( 'add_meta_boxes_dirs_report', function ( $post ) {
	remove_meta_box( 'submitdiv', 'dirs_report', 'side' );
	remove_meta_box( 'slugdiv', 'dirs_report', 'normal' );
	add_meta_box( 'dirs_report_box', 'Report', 'dirs_report_admin_box', 'dirs_report', 'normal', 'high' );
	add_meta_box( 'dirs_report_status', 'Status', 'dirs_report_status_box', 'dirs_report', 'side', 'high' );
} );
function dirs_report_admin_box( $post ) {
	$v   = (int) get_post_meta( $post->ID, '_dirs_venue_id', true );
	$src = (string) get_post_meta( $post->ID, '_dirs_source', true );
	$em  = (string) get_post_meta( $post->ID, '_dirs_email', true );
	$rows = array(
		'Venue'          => $v ? '<a href="' . esc_url( get_permalink( $v ) ) . '" target="_blank" rel="noopener">' . esc_html( get_the_title( $v ) ) . '</a> (#' . $v . ') · <a href="' . esc_url( admin_url( 'post.php?post=' . $v . '&action=edit' ) ) . ( '">edit ' . dirs_n( 'one' ) . '</a>' ) : '–',
		"What's changed" => esc_html( implode( ', ', array_intersect_key( dirs_report_types(), array_flip( (array) get_post_meta( $post->ID, '_dirs_types', true ) ) ) ) ),
		'Details'        => nl2br( esc_html( $post->post_content ) ),
		'Official source' => $src ? '<a href="' . esc_url( $src ) . '" target="_blank" rel="noopener nofollow">' . esc_html( $src ) . '</a>' : '–',
		'Owner or runs the club' => 'yes' === get_post_meta( $post->ID, '_dirs_owner', true ) ? 'Yes (not verified)' : 'No',
		'Reply email'    => $em ? '<a href="mailto:' . esc_attr( $em ) . '">' . esc_html( $em ) . '</a>' : '– (none given)',
		'Received'       => esc_html( get_the_date( 'j M Y, H:i', $post ) ),
	);
	echo '<table class="form-table" role="presentation"><tbody>';
	foreach ( $rows as $k => $h ) {
		echo '<tr><th scope="row">' . esc_html( $k ) . '</th><td>' . $h . '</td></tr>'; // phpcs:ignore -- escaped above
	}
	echo ( '</tbody></table><p class="description">Check the ' . dirs_n( 'one' ) . '\'s official website before changing anything. This report never changes the ' . dirs_n( 'one' ) . ' by itself.</p>' );
}
function dirs_report_status_box( $post ) {
	wp_nonce_field( 'dirs_report_status', '_dirs_rs' );
	echo '<input type="hidden" name="original_post_status" value="' . esc_attr( $post->post_status ) . '">';
	echo '<p><label for="dirs-rstatus"><b>Status</b></label><br><select id="dirs-rstatus" name="post_status" style="width:100%">';
	foreach ( dirs_report_statuses() as $k => $lab ) {
		echo '<option value="' . esc_attr( $k ) . '"' . selected( $post->post_status, $k, false ) . '>' . esc_html( $lab ) . '</option>';
	}
	echo '</select></p><p><input type="submit" name="save" class="button button-primary" value="Save status"></p>';
	if ( current_user_can( 'delete_post', $post->ID ) ) {
		echo '<p><a class="submitdelete" style="color:#b32d2e" href="' . esc_url( get_delete_post_link( $post->ID ) ) . '">Move to bin</a></p>';
	}
}
/* Only our four statuses are allowed for reports (also stops "publish"/"draft" slipping in from the edit form). */
add_filter( 'wp_insert_post_data', function ( $data, $postarr ) {
	if ( 'dirs_report' !== $data['post_type'] ) {
		return $data;
	}
	if ( in_array( $data['post_status'], array( 'trash', 'auto-draft', 'inherit' ), true ) ) {
		return $data;
	}
	if ( ! isset( dirs_report_statuses()[ $data['post_status'] ] ) ) {
		$old                 = ! empty( $postarr['ID'] ) ? get_post_status( $postarr['ID'] ) : '';
		$data['post_status'] = isset( dirs_report_statuses()[ $old ] ) ? $old : 'dirs_new';
	}
	return $data;
}, 20, 2 );
/* Restoring from the bin goes back to "New"-style status instead of draft. */
add_filter( 'wp_untrash_post_status', function ( $status, $post_id, $previous ) {
	return 'dirs_report' === get_post_type( $post_id ) ? ( isset( dirs_report_statuses()[ $previous ] ) ? $previous : 'dirs_new' ) : $status;
}, 10, 3 );

/* ---------------- Front end: page setup ---------------- */
add_filter( 'wp_robots', function ( $r ) {
	if ( dirs_is_report_page() ) {
		$r['noindex'] = true;
	}
	return $r;
} );
add_action( 'template_redirect', function () {
	if ( dirs_is_report_page() ) {
		nocache_headers();
	}
}, 0 );
add_action( 'wp_enqueue_scripts', function () {
	if ( dirs_turnstile_on() && dirs_is_report_page() ) {
		wp_enqueue_script( 'cf-turnstile', 'https://challenges.cloudflare.com/turnstile/v0/api.js', array(), null, array( 'strategy' => 'async', 'in_footer' => true ) );
	}
}, 30 );

/* ---------------- Submit handler ---------------- */
$GLOBALS['dirs_report_err'] = array();
$GLOBALS['dirs_report_val'] = array();
function dirs_report_ip_key() {
	$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : '';
	return substr( hash_hmac( 'sha256', $ip, wp_salt( 'auth' ) ), 0, 32 ); // hash only; the IP itself is never stored
}
function dirs_report_rate_ok( $bump = false ) {
	$k  = dirs_report_ip_key();
	$h  = (int) get_transient( 'dirs_rr_h_' . $k );
	$d  = (int) get_transient( 'dirs_rr_d_' . $k );
	if ( $bump ) {
		set_transient( 'dirs_rr_h_' . $k, $h + 1, HOUR_IN_SECONDS );
		set_transient( 'dirs_rr_d_' . $k, $d + 1, DAY_IN_SECONDS );
		return true;
	}
	return $h < DIRS_REPORT_RATE_HOUR && $d < DIRS_REPORT_RATE_DAY;
}
function dirs_report_time_ok( $v ) {
	$p = explode( '.', (string) $v );
	if ( 2 !== count( $p ) || ! hash_equals( substr( hash_hmac( 'sha256', $p[0], wp_salt( 'nonce' ) ), 0, 20 ), $p[1] ) ) {
		return false;
	}
	$age = time() - (int) $p[0];
	return $age >= DIRS_REPORT_MIN_SECS && $age <= DAY_IN_SECONDS;
}
function dirs_report_e( $field, $msg ) {
	$GLOBALS['dirs_report_err'][ $field ] = $msg;
}
add_action( 'template_redirect', function () {
	if ( ! dirs_is_report_page() || 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || 'report' !== ( $_POST['dirs_form'] ?? '' ) ) {
		return;
	}
	$vid   = (int) ( $_POST['venue'] ?? 0 );
	$venue = dirs_report_venue( $vid );
	$types = array_values( array_intersect( array_keys( dirs_report_types() ), array_map( 'sanitize_key', (array) wp_unslash( $_POST['types'] ?? array() ) ) ) );
	$det   = trim( sanitize_textarea_field( wp_unslash( $_POST['details'] ?? '' ) ) );
	$src   = trim( sanitize_text_field( wp_unslash( $_POST['source'] ?? '' ) ) );
	$own   = sanitize_key( wp_unslash( $_POST['owner'] ?? '' ) );
	$em    = trim( sanitize_text_field( wp_unslash( $_POST['email'] ?? '' ) ) );
	$GLOBALS['dirs_report_val'] = compact( 'types', 'det', 'src', 'own', 'em' );

	// Honeypot filled in: act as if it worked, save nothing.
	if ( '' !== trim( (string) ( $_POST['website'] ?? '' ) ) ) {
		wp_safe_redirect( add_query_arg( array( 'venue' => $vid, 'sent' => 1 ), dirs_report_url() ) );
		exit;
	}
	if ( ! $venue ) {
		dirs_report_e( 'form', ( 'We could not find that ' . dirs_n( 'one' ) . '. Please go back to the ' . dirs_n( 'one' ) . ' page and use its "Report a change" link.' ) );
		return;
	}
	if ( ! wp_verify_nonce( $_POST['_dirs'] ?? '', 'dirs_report_' . $vid ) ) {
		dirs_report_e( 'form', 'This form has expired. Please check your report and send it again.' );
		return;
	}
	if ( ! dirs_report_rate_ok() ) {
		dirs_report_e( 'form', 'You have sent several reports in a short time. Please try again later.' );
		return;
	}
	if ( ! dirs_report_time_ok( $_POST['dirs_t'] ?? '' ) ) {
		dirs_report_e( 'form', 'That was sent very quickly. Please check your report and send it again.' );
		return;
	}
	if ( ! $types ) {
		dirs_report_e( 'types', "Choose at least one thing that has changed." );
	}
	if ( mb_strlen( $det ) < 10 ) {
		dirs_report_e( 'details', 'Tell us what has changed (at least 10 characters).' );
	} elseif ( mb_strlen( $det ) > 3000 ) {
		dirs_report_e( 'details', 'Please keep the details under 3,000 characters.' );
	}
	if ( '' !== $src && ( ! dirs_url_ok( $src ) || ! preg_match( '#^https?://#i', $src ) || mb_strlen( $src ) > 500 ) ) {
		dirs_report_e( 'source', 'Enter a full web address starting with https://, or leave this empty.' );
	}
	if ( ! in_array( $own, array( 'yes', 'no' ), true ) ) {
		dirs_report_e( 'owner', 'Choose yes or no.' );
	}
	if ( '' !== $em && ! is_email( $em ) ) {
		dirs_report_e( 'email', 'Enter a valid email address, or leave this empty.' );
	}
	if ( ! apply_filters( 'dirs_report_spam_ok', dirs_turnstile_ok(), $_POST ) ) {
		dirs_report_e( 'form', 'Please confirm you are not a robot and send the report again.' );
	}
	if ( $GLOBALS['dirs_report_err'] ) {
		return;
	}
	$labels = array_intersect_key( dirs_report_types(), array_flip( $types ) );
	$title  = html_entity_decode( get_the_title( $venue ), ENT_QUOTES ) . ' – ' . implode( ', ', $labels );
	$rid    = wp_insert_post( array(
		'post_type'    => 'dirs_report',
		'post_status'  => 'dirs_new',
		'post_title'   => mb_substr( $title, 0, 180 ),
		'post_content' => $det,
		'post_author'  => get_current_user_id(),
		'meta_input'   => array(
			'_dirs_venue_id' => $vid,
			'_dirs_types'    => $types,
			'_dirs_source'   => $src,
			'_dirs_owner'    => $own,
			'_dirs_email'    => $em,
		),
	), true );
	if ( is_wp_error( $rid ) || ! $rid ) {
		dirs_report_e( 'form', 'Sorry, something went wrong saving your report. Please try again.' );
		return;
	}
	dirs_report_rate_ok( true );
	dirs_mail( dirs_report_recipient(), '[' . dirs_site_name() . '] Change reported: ' . html_entity_decode( get_the_title( $venue ), ENT_QUOTES ), array(
		( 'Someone has reported a change on a ' . dirs_n( 'one' ) . ' page. Check it against the ' . dirs_n( 'one' ) . '\'s official website before changing anything.' ),
		( dirs_n( 'One' ) . ': ' ) . html_entity_decode( get_the_title( $venue ), ENT_QUOTES ) . ' (#' . $vid . ")\n" . get_permalink( $venue ),
		"What's changed: " . implode( ', ', $labels ),
		"Details:\n" . $det,
		'Official source: ' . ( $src ? $src : '(none given)' ),
		'Owner or runs the club: ' . ( 'yes' === $own ? 'yes (not verified)' : 'no' ),
		'Reply email: ' . ( $em ? $em : '(none given)' ),
		"Open the report in wp-admin:\n" . admin_url( 'post.php?post=' . $rid . '&action=edit' ),
	) );
	wp_safe_redirect( add_query_arg( array( 'venue' => $vid, 'sent' => 1 ), dirs_report_url() ) );
	exit;
}, 5 );

/* ---------------- Page output ---------------- */
function dirs_report_ferr( $f ) {
	$e = $GLOBALS['dirs_report_err'][ $f ] ?? '';
	return $e ? '<span class="ds-ferr" id="ds-r-' . esc_attr( $f ) . '-e"><span class="ds-sr">Error: </span>' . esc_html( $e ) . '</span>' : '';
}
function dirs_report_inv( $f, $help = '' ) {
	$e  = ! empty( $GLOBALS['dirs_report_err'][ $f ] );
	$ds = trim( ( $help ? $help . ' ' : '' ) . ( $e ? 'ds-r-' . $f . '-e' : '' ) );
	return ( $e ? ' aria-invalid="true"' : '' ) . ( $ds ? ' aria-describedby="' . esc_attr( $ds ) . '"' : '' );
}
function dirs_render_report() {
	$vid   = (int) ( $_REQUEST['venue'] ?? 0 );
	$venue = dirs_report_venue( $vid );
	if ( ! $venue ) {
		$h = dirs_notice( 'info', ( 'To report a change, open the ' . dirs_n( 'one' ) . '\'s page and use its <b>Report a change</b> link.' ) )
			. '<p class="ds-aalt"><a href="' . esc_url( dirs_places_url() ) . ( '">Find a ' . dirs_n( 'one' ) . '</a></p>' );
		return dirs_acct_shell( 'Report a change', $h, 'is-report' );
	}
	$vname = html_entity_decode( get_the_title( $venue ), ENT_QUOTES );
	$vurl  = get_permalink( $venue );
	$row   = function_exists( 'dirs_venue_row' ) ? dirs_venue_row( $vid ) : null;
	$vloc  = $row ? implode( ', ', array_filter( array( $row['city'] ?? '', $row['county'] ?? '' ) ) ) : '';
	$vbox  = ( '<div class="ds-rvenue"><span class="ds-rv-l">' . dirs_n( 'One' ) . '</span><b>' ) . esc_html( $vname ) . '</b>' . ( $vloc ? '<span class="ds-rv-loc">' . esc_html( $vloc ) . '</span>' : '' ) . '</div>';

	if ( ! empty( $_GET['sent'] ) && 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
		$h = '<div class="ds-acard ds-rthanks" role="status"><h2>Thank you</h2><p>Your report about <b>' . esc_html( $vname ) . ( '</b> has been sent. We check every report against the ' . dirs_n( 'one' ) . '\'s official website before changing anything, so it may take a little while to show on the site.</p>' )
			. '<p class="ds-abtns"><a class="ds-btn green" href="' . esc_url( $vurl ) . '">Back to ' . esc_html( $vname ) . '</a><a class="ds-btn" href="' . esc_url( dirs_places_url() ) . ( '">Find another ' . dirs_n( 'one' ) . '</a></p></div>' );
		return dirs_acct_shell( 'Report a change', $h, 'is-report' );
	}

	$v   = $GLOBALS['dirs_report_val'];
	$err = $GLOBALS['dirs_report_err'];
	$h   = '';
	if ( $err ) {
		$names = array( 'types' => "What's changed", 'details' => 'Details', 'source' => 'Link to the official source', 'owner' => 'Owner or club', 'email' => 'Email', 'form' => '' );
		$ids   = array( 'types' => 'ds-r-t-prices', 'details' => 'ds-r-details', 'source' => 'ds-r-source', 'owner' => 'ds-r-own-yes', 'email' => 'ds-r-email' );
		$li    = '';
		foreach ( $err as $f => $m ) {
			$li .= 'form' === $f ? '<li>' . esc_html( $m ) . '</li>' : '<li><a href="#' . esc_attr( $ids[ $f ] ) . '">' . esc_html( $names[ $f ] ) . ': ' . esc_html( $m ) . '</a></li>';
		}
		$h .= '<div class="ds-note-box err ds-rerrs" role="alert" tabindex="-1" id="ds-r-errs"><b>Please fix ' . ( count( $err ) > 1 ? 'these' : 'this' ) . ':</b><ul>' . $li . '</ul></div>';
	}
	$h .= ( '<p class="ds-lead">Spotted something out of date? Tell us what has changed. We check every report against the ' . dirs_n( 'one' ) . '\'s official website before changing anything.</p>' );
	$cb = '';
	foreach ( dirs_report_types() as $k => $lab ) {
		$cb .= '<span class="ds-chk"><input id="ds-r-t-' . esc_attr( $k ) . '" type="checkbox" name="types[]" value="' . esc_attr( $k ) . '"' . checked( in_array( $k, $v['types'] ?? array(), true ), true, false ) . '><label for="ds-r-t-' . esc_attr( $k ) . '">' . esc_html( $lab ) . '</label></span>';
	}
	$own = $v['own'] ?? '';
	$h  .= '<form class="ds-acard ds-aform ds-rform" method="post" action="' . esc_url( dirs_report_url( $vid ) ) . '" novalidate>'
		. ( '<input type="hidden" name="dirs_form" value="report"><input type="hidden" name="venue" value="' ) . (int) $vid . '">'
		. wp_nonce_field( 'dirs_report_' . $vid, '_dirs', false, false )
		. '<input type="hidden" name="dirs_t" value="' . esc_attr( dirs_timetrap() ) . '">'
		. $vbox
		. '<fieldset class="ds-rfs' . ( isset( $err['types'] ) ? ' has-err' : '' ) . '"' . ( isset( $err['types'] ) ? ' aria-describedby="ds-r-types-e"' : '' ) . '><legend>What has changed? <span class="ds-req">(choose one or more)</span></legend>' . dirs_report_ferr( 'types' ) . '<div class="ds-rgrid">' . $cb . '</div></fieldset>'
		. '<p class="ds-fld' . ( isset( $err['details'] ) ? ' has-err' : '' ) . ( '"><label for="ds-r-details">Details <span class="ds-req">(required)</span></label><span class="ds-help" id="ds-r-details-h">For example the new price, the new opening times, or what the ' . dirs_n( 'one' ) . ' says now.</span>' ) . dirs_report_ferr( 'details' )
		. '<textarea id="ds-r-details" name="details" rows="5" required maxlength="3000"' . dirs_report_inv( 'details', 'ds-r-details-h' ) . '>' . esc_textarea( $v['det'] ?? '' ) . '</textarea></p>'
		. '<p class="ds-fld' . ( isset( $err['source'] ) ? ' has-err' : '' ) . ( '"><label for="ds-r-source">Link to the official source <span class="ds-opt">(optional)</span></label><span class="ds-help" id="ds-r-source-h">The ' . dirs_n( 'one' ) . ' or club page that shows the change, if there is one.</span>' ) . dirs_report_ferr( 'source' )
		. '<input id="ds-r-source" name="source" type="url" inputmode="url" autocomplete="url" placeholder="https://" maxlength="500" value="' . esc_attr( $v['src'] ?? '' ) . '"' . dirs_report_inv( 'source', 'ds-r-source-h' ) . '></p>'
		. '<fieldset class="ds-rfs' . ( isset( $err['owner'] ) ? ' has-err' : '' ) . '"' . ( isset( $err['owner'] ) ? ' aria-describedby="ds-r-owner-e"' : '' ) . '><legend>Are you the owner, or do you run the club?</legend>' . dirs_report_ferr( 'owner' )
		. '<div class="ds-rrad"><span class="ds-chk"><input id="ds-r-own-yes" type="radio" name="owner" value="yes"' . checked( 'yes', $own, false ) . '><label for="ds-r-own-yes">Yes</label></span><span class="ds-chk"><input id="ds-r-own-no" type="radio" name="owner" value="no"' . checked( 'no', $own, false ) . '><label for="ds-r-own-no">No</label></span></div></fieldset>'
		. '<p class="ds-fld' . ( isset( $err['email'] ) ? ' has-err' : '' ) . '"><label for="ds-r-email">Your email <span class="ds-opt">(optional)</span></label><span class="ds-help" id="ds-r-email-h">Only if you would like a reply. We don\'t use it for anything else.</span>' . dirs_report_ferr( 'email' )
		. '<input id="ds-r-email" name="email" type="email" inputmode="email" autocomplete="email" maxlength="190" value="' . esc_attr( $v['em'] ?? '' ) . '"' . dirs_report_inv( 'email', 'ds-r-email-h' ) . '></p>'
		// Honeypot: hidden from people and screen readers; bots tend to fill it in.
		. '<div class="ds-hp" aria-hidden="true"><label for="ds-r-website">Leave this empty</label><input id="ds-r-website" type="text" name="website" value="" tabindex="-1" autocomplete="off"></div>'
		. ( dirs_turnstile_on() ? '<div class="cf-turnstile" data-sitekey="' . esc_attr( DIRS_TURNSTILE_SITE ) . '" data-appearance="interaction-only"></div>' : '' );
	ob_start();
	do_action( 'dirs_report_form_extra', $vid ); // e.g. a future Turnstile widget or other check
	$h .= ob_get_clean()
		. '<button type="submit" class="ds-btn green ds-abig">Send report</button>'
		. '</form>'
		. '<p class="ds-aalt"><a href="' . esc_url( $vurl ) . '">Back to ' . esc_html( $vname ) . '</a></p>';
	if ( $err ) {
		$h .= '<script>document.getElementById("ds-r-errs")&&document.getElementById("ds-r-errs").focus();</script>';
	}
	return dirs_acct_shell( 'Report a change', $h, 'is-report' );
}
