<?php
/**
 * Accounts:
 * - /register/  sign-up with email confirmation (account works only after the emailed link is clicked)
 * - /sign-in/   sign in, resend confirmation, confirm link handler, "account deleted" message
 * - /account/   edit details, change email (confirmed by link), change password, list suggestions, delete account
 * - Spam: honeypot + signed time-trap on the sign-up form; Cloudflare Turnstile is wired in but only
 *   switches on when DIRS_TURNSTILE_SITE and DIRS_TURNSTILE_SECRET are defined (wp-config.php).
 * - Listing suggestions: signed-in users only, always saved as "pending"; non-editors cannot edit existing listings.
 * - Subscribers get no wp-admin and no admin bar.
 * No extra cookies: only WordPress's own login cookies after signing in.
 */
defined( 'ABSPATH' ) || exit;

const DIRS_PW_MIN      = 10;
const DIRS_CONFIRM_TTL = 2 * DAY_IN_SECONDS;

function dirs_acct_url( $which, $args = array() ) {
	$slug = array( 'register' => 'register', 'signin' => 'sign-in', 'account' => 'account' )[ $which ];
	$u    = home_url( '/' . $slug . '/' );
	return $args ? add_query_arg( $args, $u ) : $u;
}
function dirs_is_acct_page( $which = '' ) {
	if ( ! is_page() ) {
		return false;
	}
	$slug = get_post_field( 'post_name', get_queried_object_id() );
	$map  = array( 'register' => 'register', 'sign-in' => 'signin', 'account' => 'account' );
	return isset( $map[ $slug ] ) && ( '' === $which || $map[ $slug ] === $which );
}
function dirs_turnstile_on() {
	return defined( 'DIRS_TURNSTILE_SITE' ) && defined( 'DIRS_TURNSTILE_SECRET' ) && DIRS_TURNSTILE_SITE && DIRS_TURNSTILE_SECRET;
}
function dirs_flash( $key = null ) {
	$msgs = array(
		'checkmail'    => array( 'ok', 'Nearly done. We have sent a link to your email address. Click it to switch on your account, then sign in. The link works for 48 hours.' ),
		'confirmed'    => array( 'ok', 'Thanks, your email address is confirmed. You can sign in now.' ),
		'badlink'      => array( 'err', 'That link is not valid or has run out. Sign in to send a new one, or register again.' ),
		'resent'       => array( 'ok', 'If that address has an account waiting to be confirmed, we have sent a new link.' ),
		'deleted'      => array( 'ok', 'Your account has been deleted.' ),
		'loggedout'    => array( 'ok', 'You have signed out.' ),
		'details'      => array( 'ok', 'Your details have been saved.' ),
		'emailsent'    => array( 'ok', 'We have sent a link to your new email address. Your email will change when you click it.' ),
		'emailchanged' => array( 'ok', 'Your email address has been changed.' ),
		'password'     => array( 'ok', 'Your password has been changed.' ),
		'lostsent'     => array( 'ok', 'If that email address has an account, we have sent a link to reset the password. The link works for 24 hours.' ),
		'needlogin'    => array( 'info', ( 'Please sign in to suggest a ' . dirs_n( 'one' ) . '.' ) ),
	);
	if ( null === $key ) {
		$key = isset( $_GET['msg'] ) ? sanitize_key( $_GET['msg'] ) : '';
	}
	return $msgs[ $key ] ?? null;
}
function dirs_notice( $type, $text ) {
	$role = 'err' === $type ? 'alert' : 'status';
	return sprintf( '<div class="ds-note-box %s" role="%s">%s</div>', esc_attr( $type ), $role, wp_kses( $text, array( 'a' => array( 'href' => array() ), 'b' => array() ) ) );
}

/* ---------------- Settings: registration on, subscriber role ---------------- */
add_filter( 'pre_option_users_can_register', function () { return '1'; } );
add_filter( 'pre_option_default_role', function () { return 'subscriber'; } );

/* ---------------- Tokens (email confirmation / email change) ---------------- */
function dirs_make_token( $user_id, $purpose, $extra = '' ) {
	$key = wp_generate_password( 32, false );
	update_user_meta( $user_id, 'dirs_tok_' . $purpose, array(
		'h' => hash_hmac( 'sha256', $key, wp_salt( 'auth' ) ),
		'x' => time() + DIRS_CONFIRM_TTL,
		'e' => $extra,
	) );
	return $key;
}
function dirs_check_token( $user_id, $purpose, $key ) {
	$t = get_user_meta( $user_id, 'dirs_tok_' . $purpose, true );
	if ( ! is_array( $t ) || empty( $t['h'] ) || time() > (int) $t['x'] ) {
		return false;
	}
	return hash_equals( $t['h'], hash_hmac( 'sha256', (string) $key, wp_salt( 'auth' ) ) ) ? $t : false;
}

function dirs_mail( $to, $subject, $lines ) {
	$body = implode( "\n\n", $lines ) . "\n\n– " . dirs_site_name() . "\n" . home_url( '/' ) . "\n";
	return wp_mail( $to, $subject, $body );
}
function dirs_send_confirm( $user ) {
	$key  = dirs_make_token( $user->ID, 'confirm' );
	$link = add_query_arg( array( 'confirm' => $user->ID, 'k' => $key ), dirs_acct_url( 'signin' ) );
	return dirs_mail( $user->user_email, 'Confirm your ' . dirs_site_name() . ' account', array(
		'Hello ' . $user->display_name . ',',
		'Please confirm your email address to switch on your account:',
		$link,
		'The link works for 48 hours. If you did not sign up, ignore this email and the account will be removed.',
	) );
}

/* ---------------- Block unconfirmed accounts at sign-in ---------------- */
add_filter( 'authenticate', function ( $user ) {
	if ( $user instanceof WP_User && get_user_meta( $user->ID, 'dirs_pending', true ) ) {
		return new WP_Error( 'dirs_unconfirmed', 'Please confirm your email address first. Check your inbox for our link, or <a href="' . esc_url( dirs_acct_url( 'signin', array( 'resend' => 1 ) ) ) . '">send a new link</a>.' );
	}
	return $user;
}, 99 );
// Setting a password from a reset email also proves the address.
add_action( 'after_password_reset', function ( $user ) {
	delete_user_meta( $user->ID, 'dirs_pending' );
	delete_user_meta( $user->ID, 'dirs_tok_confirm' );
} );

/* ---------------- Unconfirmed accounts are removed after 7 days ---------------- */
add_action( 'init', function () {
	if ( ! wp_next_scheduled( 'dirs_prune_unconfirmed' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'dirs_prune_unconfirmed' );
	}
} );
add_action( 'dirs_prune_unconfirmed', function () {
	require_once ABSPATH . 'wp-admin/includes/user.php';
	foreach ( get_users( array( 'meta_key' => 'dirs_pending', 'role' => 'subscriber', 'fields' => 'all' ) ) as $u ) {
		if ( strtotime( $u->user_registered . ' UTC' ) < time() - 7 * DAY_IN_SECONDS && ! count_user_posts( $u->ID, 'gd_place' ) ) {
			wp_delete_user( $u->ID );
		}
	}
} );

/* ---------------- Core URLs point to the themed pages ---------------- */
add_filter( 'login_url', function ( $url, $redirect ) {
	return dirs_acct_url( 'signin', $redirect ? array( 'redirect_to' => rawurlencode( $redirect ) ) : array() );
}, 10, 2 );
add_filter( 'lostpassword_url', function () { return dirs_acct_url( 'signin', array( 'lost' => 1 ) ); } );
add_filter( 'register_url', function () { return dirs_acct_url( 'register' ); } );
add_action( 'login_init', function () {
	$action = $_REQUEST['action'] ?? 'login';
	if ( 'lostpassword' === $action && 'GET' === $_SERVER['REQUEST_METHOD'] ) {
		wp_safe_redirect( dirs_acct_url( 'signin', array( 'lost' => 1 ) ) );
		exit;
	}
	if ( 'register' === $action ) {
		wp_safe_redirect( dirs_acct_url( 'register' ) );
		exit;
	}
	if ( 'login' === $action && 'GET' === $_SERVER['REQUEST_METHOD'] && empty( $_GET['interim-login'] ) ) {
		$args = array();
		if ( ! empty( $_GET['redirect_to'] ) ) {
			$args['redirect_to'] = rawurlencode( wp_unslash( $_GET['redirect_to'] ) );
		}
		if ( ! empty( $_GET['loggedout'] ) ) {
			$args['msg'] = 'loggedout';
		}
		if ( ! empty( $_GET['password'] ) && 'changed' === $_GET['password'] ) {
			$args['msg'] = 'password';
		}
		wp_safe_redirect( dirs_acct_url( 'signin', $args ) );
		exit;
	}
} );
add_filter( 'logout_redirect', function ( $to, $requested ) {
	return $requested ? $to : dirs_acct_url( 'signin', array( 'msg' => 'loggedout' ) );
}, 10, 2 );

/* wp-login.php (password reset screens) in the site's colours */
add_action( 'login_enqueue_scripts', function () {
	$logo = esc_url( DIRS_URI . '/assets/img/logo.svg' );
	echo '<style>
	body.login{background:#fff8e7;font-family:Nunito,Arial,sans-serif;color:#1f2a1c}
	.login h1 a{background:url(' . $logo . ') center/84px no-repeat;width:96px;height:96px;border-radius:50%}
	.login form{border:3px solid #2b2417;border-radius:20px;box-shadow:0 5px 0 #2b2417;padding:24px}
	.login label{font-weight:700;font-size:15px}
	.login input[type=text],.login input[type=password],.login input[type=email]{border:2.5px solid #2b2417;border-radius:12px;min-height:44px;font-size:16px}
	.wp-core-ui .button-primary{background:#2e7d4f;border:2.5px solid #2b2417;border-radius:999px;box-shadow:0 3px 0 #2b2417;font-weight:800;min-height:44px;padding:0 22px;text-shadow:none}
	.wp-core-ui .button-primary:hover,.wp-core-ui .button-primary:focus{background:#256a42;border-color:#2b2417}
	.login #nav a,.login #backtoblog a{color:#1f5f3a;font-weight:700}
	.login .message,.login .notice,.login #login_error{border-radius:12px;border-left-width:6px}
	body.login #login h1 a{background-image:url(' . $logo . ')!important;background-size:84px!important;width:96px!important;height:96px!important}
	body.login .button.button-primary{background:#2f7a4a!important;border:2.5px solid #3a2a12!important;border-radius:999px!important;box-shadow:0 3px 0 #3a2a12!important;color:#fff!important;font-weight:800!important;min-height:44px!important;padding:0 22px!important}
	body.login form{border:3px solid #3a2a12!important;border-radius:20px!important;box-shadow:0 5px 0 #3a2a12!important}
	body.login input[type=text],body.login input[type=password],body.login input[type=email]{border:2.5px solid #3a2a12!important;border-radius:12px!important}
	body.login input:focus{box-shadow:0 0 0 3px #1b66c9!important;outline:none}
	body.login .message{border-left-color:#2f7a4a!important}
	</style>';
} );
add_filter( 'login_display_language_dropdown', '__return_false' );
add_filter( 'login_headerurl', function () { return home_url( '/' ); } );
add_filter( 'login_headertext', function () { return dirs_site_name(); } );

/* ---------------- No wp-admin / admin bar for subscribers ---------------- */
add_action( 'admin_init', function () {
	if ( wp_doing_ajax() || ( defined( 'DOING_CRON' ) && DOING_CRON ) || ! is_user_logged_in() ) {
		return;
	}
	if ( ! current_user_can( 'edit_posts' ) && 'admin-post.php' !== ( $GLOBALS['pagenow'] ?? '' ) ) {
		wp_safe_redirect( dirs_acct_url( 'account' ) );
		exit;
	}
} );
add_filter( 'show_admin_bar', function ( $show ) {
	return current_user_can( 'edit_posts' ) ? $show : false;
} );

/* ---------------- Listing suggestions: pending only, no edits by non-editors ---------------- */
function dirs_is_editor() {
	return current_user_can( 'edit_others_posts' );
}
// GeoDirectory setting is "pending"; this keeps it that way even if the setting is changed.
add_filter( 'geodir_get_option_default_status', function ( $v ) { return dirs_is_editor() ? $v : 'pending'; } );
add_filter( 'geodir_ajax_update_post_data', function ( $data, $is_revision ) {
	if ( ! dirs_is_editor() ) {
		$data['post_status'] = 'pending';
	}
	return $data;
}, 99, 2 );
add_filter( 'geodir_validate_ajax_save_post_data', function ( $valid, $data, $is_revision ) {
	if ( dirs_is_editor() || is_wp_error( $valid ) ) {
		return $valid;
	}
	if ( ! is_user_logged_in() ) {
		return new WP_Error( 'dirs_login', ( 'Please sign in to suggest a ' . dirs_n( 'one' ) . '.' ) );
	}
	$id = ! empty( $data['post_parent'] ) ? (int) $data['post_parent'] : (int) ( $data['ID'] ?? 0 );
	$st = $id ? get_post_status( $id ) : 'auto-draft';
	if ( $is_revision || ! in_array( $st, array( 'auto-draft', 'draft' ), true ) ) {
		return new WP_Error( 'dirs_noedit', 'Listings can only be changed by the site team. Please email us with any corrections.' );
	}
	return $valid;
}, 99, 3 );
// Front-end "edit listing" only for the site team (own unsent drafts excepted).
add_filter( 'geodir_listing_belong_to_current_user', function ( $belong, $listing_id ) {
	if ( ! $belong || dirs_is_editor() ) {
		return $belong;
	}
	return in_array( get_post_status( $listing_id ), array( 'auto-draft', 'draft' ), true );
}, 99, 2 );
// Safety net: a signed-in non-editor can never publish or change a listing directly.
add_filter( 'wp_insert_post_data', function ( $data, $postarr ) {
	if ( 'gd_place' !== ( $data['post_type'] ?? '' ) || ! is_user_logged_in() || dirs_is_editor() ) {
		return $data;
	}
	if ( ! empty( $postarr['ID'] ) ) {
		$old = get_post_status( (int) $postarr['ID'] );
		if ( $old && ! in_array( $old, array( 'auto-draft', 'draft' ), true ) ) {
			wp_die( 'Listings can only be changed by the site team.', 403 );
		}
	}
	if ( in_array( $data['post_status'], array( 'publish', 'future', 'private' ), true ) ) {
		$data['post_status'] = 'pending';
	}
	return $data;
}, 99, 2 );
// Add-listing page for signed-out visitors: plain prompt instead of GeoDirectory's login box.
add_filter( 'render_block', function ( $html, $block ) {
	if ( 'geodirectory/geodir-widget-add-listing' !== ( $block['blockName'] ?? '' ) || is_user_logged_in() ) {
		return $html;
	}
	$here = get_permalink();
	return ( '<div class="ds-acard ds-signprompt"><h2>Sign in to suggest a ' . dirs_n( 'one' ) . '</h2><p>You need a free account to suggest a ' . dirs_n( 'one' ) . '. We check every suggestion before it goes on the site.</p><p class="ds-abtns"><a class="ds-btn green" href="' ) . esc_url( dirs_acct_url( 'signin', array( 'redirect_to' => rawurlencode( $here ) ) ) ) . '">Sign in</a><a class="ds-btn" href="' . esc_url( dirs_acct_url( 'register' ) ) . '">Create an account</a></p></div>';
}, 10, 2 );

/* ---------------- Search engines: keep account pages out ---------------- */
add_filter( 'wp_robots', function ( $r ) {
	if ( dirs_is_acct_page() ) {
		$r['noindex'] = true;
		$r['follow']  = true;
	}
	return $r;
} );
add_action( 'template_redirect', function () {
	if ( dirs_is_acct_page() ) {
		nocache_headers();
	}
}, 0 );

/* ---------------- Form helpers ---------------- */
function dirs_form_field( $name, $label, $type = 'text', $val = '', $attrs = '', $help = '', $id = '' ) {
	$id = $id ? $id : 'ds-' . $name;
	$hd = $help ? ' aria-describedby="' . $id . '-h"' : '';
	return sprintf(
		'<p class="ds-fld"><label for="%1$s">%2$s</label><input id="%1$s" name="%3$s" type="%4$s" value="%5$s" %6$s%7$s>%8$s</p>',
		esc_attr( $id ), esc_html( $label ), esc_attr( $name ), esc_attr( $type ), esc_attr( $val ), $attrs, $hd,
		$help ? '<span class="ds-help" id="' . esc_attr( $id ) . '-h">' . esc_html( $help ) . '</span>' : ''
	);
}
function dirs_timetrap() {
	$t = time();
	return $t . '.' . substr( hash_hmac( 'sha256', (string) $t, wp_salt( 'nonce' ) ), 0, 20 );
}
function dirs_timetrap_ok( $v ) {
	$p = explode( '.', (string) $v );
	if ( 2 !== count( $p ) || ! hash_equals( substr( hash_hmac( 'sha256', $p[0], wp_salt( 'nonce' ) ), 0, 20 ), $p[1] ) ) {
		return false;
	}
	$age = time() - (int) $p[0];
	return $age >= 3 && $age <= DAY_IN_SECONDS;
}
function dirs_turnstile_ok() {
	if ( ! dirs_turnstile_on() ) {
		return true;
	}
	$r = wp_remote_post( 'https://challenges.cloudflare.com/turnstile/v0/siteverify', array(
		'timeout' => 8,
		'body'    => array( 'secret' => DIRS_TURNSTILE_SECRET, 'response' => sanitize_text_field( wp_unslash( $_POST['cf-turnstile-response'] ?? '' ) ) ),
	) );
	$d = is_wp_error( $r ) ? array() : json_decode( wp_remote_retrieve_body( $r ), true );
	return ! empty( $d['success'] );
}
add_action( 'wp_enqueue_scripts', function () {
	if ( dirs_turnstile_on() && dirs_is_acct_page( 'register' ) ) {
		wp_enqueue_script( 'cf-turnstile', 'https://challenges.cloudflare.com/turnstile/v0/api.js', array(), null, array( 'strategy' => 'async', 'in_footer' => true ) );
	}
}, 30 );
function dirs_safe_redirect_to( $fallback ) {
	$r = isset( $_REQUEST['redirect_to'] ) ? wp_unslash( $_REQUEST['redirect_to'] ) : '';
	$r = rawurldecode( $r );
	$r = wp_validate_redirect( $r, '' );
	if ( ! $r || false !== strpos( $r, 'wp-login.php' ) || false !== strpos( $r, '/sign-in/' ) || false !== strpos( $r, '/register/' ) ) {
		return $fallback;
	}
	return $r;
}

/* ---------------- POST handlers + link handlers ---------------- */
$GLOBALS['dirs_form_err'] = array();
$GLOBALS['dirs_form_val'] = array();
function dirs_err( $form, $msg ) {
	$GLOBALS['dirs_form_err'][ $form ][] = $msg;
}

add_action( 'template_redirect', function () {
	if ( ! dirs_is_acct_page() ) {
		return;
	}
	$page = dirs_is_acct_page( 'register' ) ? 'register' : ( dirs_is_acct_page( 'signin' ) ? 'signin' : 'account' );

	// Signed-in people don't need the register / sign-in pages.
	if ( is_user_logged_in() && in_array( $page, array( 'register', 'signin' ), true ) && empty( $_GET['confirm'] ) && empty( $_GET['newemail'] ) ) {
		wp_safe_redirect( dirs_safe_redirect_to( dirs_acct_url( 'account' ) ) );
		exit;
	}
	if ( 'account' === $page && ! is_user_logged_in() && empty( $_GET['newemail'] ) ) {
		wp_safe_redirect( dirs_acct_url( 'signin', array( 'redirect_to' => rawurlencode( dirs_acct_url( 'account' ) ) ) ) );
		exit;
	}

	// Email confirmation link.
	if ( 'signin' === $page && ! empty( $_GET['confirm'] ) ) {
		$uid = absint( $_GET['confirm'] );
		if ( $uid && get_user_meta( $uid, 'dirs_pending', true ) && dirs_check_token( $uid, 'confirm', wp_unslash( $_GET['k'] ?? '' ) ) ) {
			delete_user_meta( $uid, 'dirs_pending' );
			delete_user_meta( $uid, 'dirs_tok_confirm' );
			wp_safe_redirect( dirs_acct_url( 'signin', array( 'msg' => 'confirmed' ) ) );
		} elseif ( $uid && get_userdata( $uid ) && ! get_user_meta( $uid, 'dirs_pending', true ) ) {
			wp_safe_redirect( dirs_acct_url( 'signin', array( 'msg' => 'confirmed' ) ) ); // already confirmed
		} else {
			wp_safe_redirect( dirs_acct_url( 'signin', array( 'msg' => 'badlink' ) ) );
		}
		exit;
	}
	// New-email confirmation link.
	if ( 'account' === $page && ! empty( $_GET['newemail'] ) ) {
		$uid = absint( $_GET['newemail'] );
		$t   = $uid ? dirs_check_token( $uid, 'email', wp_unslash( $_GET['k'] ?? '' ) ) : false;
		if ( $t && is_email( $t['e'] ) && ! email_exists( $t['e'] ) ) {
			wp_update_user( array( 'ID' => $uid, 'user_email' => $t['e'] ) );
			delete_user_meta( $uid, 'dirs_tok_email' );
			$m = 'emailchanged';
		} else {
			$m = 'badlink';
		}
		wp_safe_redirect( is_user_logged_in() ? dirs_acct_url( 'account', array( 'msg' => $m ) ) : dirs_acct_url( 'signin', array( 'msg' => 'emailchanged' === $m ? 'emailchanged' : 'badlink' ) ) );
		exit;
	}

	if ( 'POST' !== $_SERVER['REQUEST_METHOD'] || empty( $_POST['dirs_form'] ) ) {
		return;
	}
	$form = sanitize_key( $_POST['dirs_form'] );
	if ( ! wp_verify_nonce( $_POST['_dirs'] ?? '', 'dirs_' . $form ) ) {
		dirs_err( $form, 'The form ran out of time. Please try again.' );
		return;
	}
	$P = wp_unslash( $_POST );

	switch ( $form ) {
		case 'register':
			$name  = trim( sanitize_text_field( $P['fullname'] ?? '' ) );
			$email = trim( sanitize_email( $P['email'] ?? '' ) );
			$pw    = (string) ( $P['password'] ?? '' );
			$GLOBALS['dirs_form_val']['register'] = array( 'name' => $name, 'email' => $email );
			// Spam checks: hidden field must be empty and the form must take at least 3 seconds.
			if ( '' !== trim( (string) ( $P['website'] ?? '' ) ) || ! dirs_timetrap_ok( $P['dirs_t'] ?? '' ) ) {
				dirs_err( 'register', 'Sorry, that did not work. Please wait a few seconds and try again.' );
				return;
			}
			if ( ! dirs_turnstile_ok() ) {
				dirs_err( 'register', 'Please complete the check below the form.' );
				return;
			}
			if ( '' === $name || mb_strlen( $name ) > 60 ) {
				dirs_err( 'register', 'Enter your name (up to 60 characters).' );
			}
			if ( ! is_email( $email ) ) {
				dirs_err( 'register', 'Enter a valid email address.' );
			}
			if ( mb_strlen( $pw ) < DIRS_PW_MIN ) {
				dirs_err( 'register', 'Choose a password of at least ' . DIRS_PW_MIN . ' characters.' );
			}
			if ( empty( $P['terms'] ) ) {
				dirs_err( 'register', 'Please tick to confirm you have read the privacy notice.' );
			}
			if ( ! empty( $GLOBALS['dirs_form_err']['register'] ) ) {
				return;
			}
			$existing = get_user_by( 'email', $email );
			if ( $existing ) {
				// Same message either way, so the form does not reveal who has an account.
				if ( get_user_meta( $existing->ID, 'dirs_pending', true ) ) {
					dirs_send_confirm( $existing );
				} else {
					dirs_mail( $email, 'Someone tried to register with your email', array(
						'Hello,',
						'Someone (probably you) tried to create a ' . dirs_site_name() . ' account with this email address, but you already have one.',
						'Sign in: ' . dirs_acct_url( 'signin' ),
						'Forgotten your password? Reset it here: ' . wp_lostpassword_url(),
					) );
				}
				wp_safe_redirect( dirs_acct_url( 'signin', array( 'msg' => 'checkmail' ) ) );
				exit;
			}
			$base  = sanitize_user( strtolower( strtok( $email, '@' ) ), true );
			$base  = $base ? substr( $base, 0, 40 ) : 'member';
			$login = $base;
			$i     = 1;
			while ( username_exists( $login ) ) {
				$login = $base . ( ++$i );
			}
			$uid = wp_insert_user( array(
				'user_login'   => $login,
				'user_email'   => $email,
				'user_pass'    => $pw,
				'display_name' => $name,
				'first_name'   => $name,
				'nickname'     => $name,
				'role'         => 'subscriber',
			) );
			if ( is_wp_error( $uid ) ) {
				dirs_err( 'register', 'Sorry, we could not create the account. Please try again.' );
				return;
			}
			update_user_meta( $uid, 'dirs_pending', 1 );
			update_user_meta( $uid, 'show_admin_bar_front', 'false' );
			dirs_send_confirm( get_userdata( $uid ) );
			wp_safe_redirect( dirs_acct_url( 'signin', array( 'msg' => 'checkmail' ) ) );
			exit;

		case 'signin':
			$login = trim( sanitize_text_field( $P['log'] ?? '' ) );
			$GLOBALS['dirs_form_val']['signin'] = array( 'log' => $login );
			if ( '' === $login || '' === (string) ( $P['pwd'] ?? '' ) ) {
				dirs_err( 'signin', 'Enter your email address and password.' );
				return;
			}
			$u = wp_signon( array( 'user_login' => $login, 'user_password' => (string) $P['pwd'], 'remember' => ! empty( $P['rememberme'] ) ), is_ssl() );
			if ( is_wp_error( $u ) ) {
				if ( 'dirs_unconfirmed' === $u->get_error_code() ) {
					dirs_err( 'signin', $u->get_error_message() );
				} else {
					dirs_err( 'signin', 'That email address and password do not match. Check them and try again, or reset your password.' );
				}
				return;
			}
			wp_safe_redirect( dirs_safe_redirect_to( user_can( $u, 'edit_posts' ) && empty( $_REQUEST['redirect_to'] ) ? admin_url() : dirs_acct_url( 'account' ) ) );
			exit;

		case 'lost':
			$login = trim( sanitize_text_field( $P['user_login'] ?? '' ) );
			if ( '' !== $login ) {
				retrieve_password( $login ); // core: emails a reset link; result not shown, so the form does not reveal who has an account
			}
			wp_safe_redirect( dirs_acct_url( 'signin', array( 'msg' => 'lostsent' ) ) );
			exit;

		case 'resend':
			$email = sanitize_email( $P['email'] ?? '' );
			$u     = $email ? get_user_by( 'email', $email ) : false;
			if ( $u && get_user_meta( $u->ID, 'dirs_pending', true ) ) {
				dirs_send_confirm( $u );
			}
			wp_safe_redirect( dirs_acct_url( 'signin', array( 'msg' => 'resent' ) ) );
			exit;
	}

	// Account forms (signed in).
	$me = wp_get_current_user();
	if ( ! $me->exists() ) {
		return;
	}
	switch ( $form ) {
		case 'details':
			$name  = trim( sanitize_text_field( $P['fullname'] ?? '' ) );
			$email = trim( sanitize_email( $P['email'] ?? '' ) );
			if ( '' === $name || mb_strlen( $name ) > 60 ) {
				dirs_err( 'details', 'Enter your name (up to 60 characters).' );
				return;
			}
			$m = 'details';
			if ( strtolower( $email ) !== strtolower( $me->user_email ) ) {
				if ( ! is_email( $email ) ) {
					dirs_err( 'details', 'Enter a valid email address.' );
					return;
				}
				if ( ! wp_check_password( (string) ( $P['pwd'] ?? '' ), $me->user_pass, $me->ID ) ) {
					dirs_err( 'details', 'To change your email address, enter your current password.' );
					return;
				}
				if ( ! email_exists( $email ) ) {
					$key  = dirs_make_token( $me->ID, 'email', $email );
					$link = add_query_arg( array( 'newemail' => $me->ID, 'k' => $key ), dirs_acct_url( 'account' ) );
					dirs_mail( $email, 'Confirm your new email address', array( 'Hello ' . $name . ',', 'Click this link to use this email address for your ' . dirs_site_name() . ' account:', $link, 'The link works for 48 hours. If you did not ask for this, ignore this email.' ) );
					dirs_mail( $me->user_email, 'Your email address is being changed', array( 'Hello ' . $name . ',', 'Someone asked to change the email address on your ' . dirs_site_name() . ' account to ' . $email . '. It will only change if the link sent to that address is clicked.', 'If this was not you, change your password: ' . wp_lostpassword_url() ) );
				}
				$m = 'emailsent';
			}
			wp_update_user( array( 'ID' => $me->ID, 'display_name' => $name, 'first_name' => $name, 'nickname' => $name ) );
			wp_safe_redirect( dirs_acct_url( 'account', array( 'msg' => $m ) ) );
			exit;

		case 'password':
			$cur = (string) ( $P['pwd'] ?? '' );
			$new = (string) ( $P['new_pwd'] ?? '' );
			if ( ! wp_check_password( $cur, $me->user_pass, $me->ID ) ) {
				dirs_err( 'password', 'Your current password is not right.' );
				return;
			}
			if ( mb_strlen( $new ) < DIRS_PW_MIN ) {
				dirs_err( 'password', 'Choose a new password of at least ' . DIRS_PW_MIN . ' characters.' );
				return;
			}
			if ( $new !== (string) ( $P['new_pwd2'] ?? '' ) ) {
				dirs_err( 'password', 'The two new passwords do not match.' );
				return;
			}
			wp_set_password( $new, $me->ID ); // signs out everywhere
			wp_set_auth_cookie( $me->ID, false, is_ssl() );
			dirs_mail( $me->user_email, 'Your password has been changed', array( 'Hello ' . $me->display_name . ',', 'The password for your ' . dirs_site_name() . ' account was just changed.', 'If this was not you, reset it now: ' . wp_lostpassword_url() ) );
			wp_safe_redirect( dirs_acct_url( 'account', array( 'msg' => 'password' ) ) );
			exit;

		case 'delete':
			if ( user_can( $me, 'edit_others_posts' ) ) {
				dirs_err( 'delete', 'Site team accounts cannot be deleted here.' );
				return;
			}
			if ( 'DELETE' !== trim( (string) ( $P['confirm_word'] ?? '' ) ) || empty( $P['confirm_tick'] ) ) {
				dirs_err( 'delete', 'To delete your account, tick the box and type DELETE in capitals.' );
				return;
			}
			if ( ! wp_check_password( (string) ( $P['pwd'] ?? '' ), $me->user_pass, $me->ID ) ) {
				dirs_err( 'delete', 'Your password is not right.' );
				return;
			}
			dirs_delete_account( $me->ID );
			wp_safe_redirect( dirs_acct_url( 'signin', array( 'msg' => 'deleted' ) ) );
			exit;
	}
} );

/**
 * Delete an account: unsent/pending suggestions are deleted, published listings stay (reassigned to the
 * site admin, as the details come from official sources), reviews are kept but anonymised.
 */
function dirs_delete_account( $uid ) {
	require_once ABSPATH . 'wp-admin/includes/user.php';
	global $wpdb;
	$u = get_userdata( $uid );
	foreach ( get_posts( array( 'post_type' => 'gd_place', 'author' => $uid, 'post_status' => array( 'pending', 'draft', 'auto-draft', 'private', 'trash' ), 'numberposts' => -1, 'fields' => 'ids' ) ) as $pid ) {
		wp_delete_post( $pid, true );
	}
	$wpdb->update( $wpdb->comments, array( 'user_id' => 0, 'comment_author' => 'Former member', 'comment_author_email' => '', 'comment_author_url' => '', 'comment_author_IP' => '', 'comment_agent' => '' ), array( 'user_id' => $uid ) );
	if ( $u ) {
		$wpdb->update( $wpdb->comments, array( 'comment_author' => 'Former member', 'comment_author_email' => '', 'comment_author_IP' => '', 'comment_agent' => '' ), array( 'comment_author_email' => $u->user_email ) );
	}
	$admins   = get_users( array( 'role' => 'administrator', 'number' => 1, 'orderby' => 'ID', 'fields' => 'ID' ) );
	$reassign = $admins ? (int) $admins[0] : null;
	wp_logout();
	wp_delete_user( $uid, $reassign );
	clean_comment_cache( array() );
}

/* ---------------- Page output ---------------- */
function dirs_form_errors( $form ) {
	$e = $GLOBALS['dirs_form_err'][ $form ] ?? array();
	if ( ! $e ) {
		return '';
	}
	return dirs_notice( 'err', count( $e ) > 1 ? '<b>Please fix these:</b> ' . implode( ' ', array_map( 'esc_html', $e ) ) : $e[0] );
}
function dirs_flash_html() {
	$f = dirs_flash();
	return $f ? dirs_notice( $f[0], esc_html( $f[1] ) ) : '';
}
function dirs_acct_shell( $title, $inner, $cls = '' ) {
	return '<div class="ds ds-acct ' . esc_attr( $cls ) . '"><div class="ds-wrap"><div class="ds-acct-in"><div class="ds-ttl"><span class="ds-ttl-ic" aria-hidden="true">' . dirs_icon( 'user' ) . '</span><h1>' . esc_html( $title ) . '</h1></div>' . $inner . '</div></div></div>';
}

function dirs_render_register() {
	$v   = $GLOBALS['dirs_form_val']['register'] ?? array();
	$pp  = get_page_by_path( 'privacy-policy' );
	$ppl = ( $pp && 'publish' === $pp->post_status ) ? '<a href="' . esc_url( get_permalink( $pp ) ) . '">privacy notice</a>' : 'privacy notice';
	$h   = dirs_form_errors( 'register' );
	$h  .= ( '<p class="ds-lead">A free account lets you suggest ' . dirs_n( 'many' ) . '. We check every suggestion before it goes on the site.</p>' );
	$h  .= '<form class="ds-acard ds-aform" method="post" action="' . esc_url( dirs_acct_url( 'register' ) ) . '" novalidate>'
		. '<input type="hidden" name="dirs_form" value="register">' . wp_nonce_field( 'dirs_register', '_dirs', false, false )
		. '<input type="hidden" name="dirs_t" value="' . esc_attr( dirs_timetrap() ) . '">'
		. dirs_form_field( 'fullname', 'Your name', 'text', $v['name'] ?? '', 'required maxlength="60" autocomplete="name"', 'Shown with any reviews you post.' )
		. dirs_form_field( 'email', 'Email address', 'email', $v['email'] ?? '', 'required autocomplete="email" inputmode="email"', 'We send a link here to switch on your account.' )
		. dirs_form_field( 'password', 'Password', 'password', '', 'required minlength="' . DIRS_PW_MIN . '" autocomplete="new-password"', 'At least ' . DIRS_PW_MIN . ' characters.' )
		// Honeypot: hidden from people and screen readers; bots tend to fill it in.
		. '<div class="ds-hp" aria-hidden="true"><label for="ds-website">Leave this empty</label><input id="ds-website" type="text" name="website" value="" tabindex="-1" autocomplete="off"></div>'
		. '<p class="ds-chk"><input id="ds-terms" type="checkbox" name="terms" value="1" required><label for="ds-terms">I have read the ' . $ppl . '.</label></p>'
		. ( dirs_turnstile_on() ? '<div class="cf-turnstile" data-sitekey="' . esc_attr( DIRS_TURNSTILE_SITE ) . '" data-appearance="interaction-only"></div>' : '' )
		. '<button type="submit" class="ds-btn green ds-abig">Create account</button>'
		. '</form>'
		. '<p class="ds-aalt">Already have an account? <a href="' . esc_url( dirs_acct_url( 'signin' ) ) . '">Sign in</a></p>';
	return dirs_acct_shell( 'Create an account', $h, 'is-register' );
}

function dirs_render_signin() {
	if ( ! empty( $_GET['lost'] ) ) {
		$h = '<p class="ds-lead">Enter your email address and we will send you a link to choose a new password.</p>'
			. '<form class="ds-acard ds-aform" method="post" action="' . esc_url( dirs_acct_url( 'signin' ) ) . '">'
			. '<input type="hidden" name="dirs_form" value="lost">' . wp_nonce_field( 'dirs_lost', '_dirs', false, false )
			. dirs_form_field( 'user_login', 'Email address', 'text', '', 'required autocomplete="email" autocapitalize="off"' )
			. '<button type="submit" class="ds-btn green ds-abig">Send reset link</button></form>'
			. '<p class="ds-aalt"><a href="' . esc_url( dirs_acct_url( 'signin' ) ) . '">Back to sign in</a></p>';
		return dirs_acct_shell( 'Reset your password', $h, 'is-signin' );
	}
	if ( ! empty( $_GET['resend'] ) ) {
		$h = '<p class="ds-lead">Enter the email address you signed up with and we will send a new confirmation link.</p>'
			. '<form class="ds-acard ds-aform" method="post" action="' . esc_url( dirs_acct_url( 'signin' ) ) . '">'
			. '<input type="hidden" name="dirs_form" value="resend">' . wp_nonce_field( 'dirs_resend', '_dirs', false, false )
			. dirs_form_field( 'email', 'Email address', 'email', '', 'required autocomplete="email"' )
			. '<button type="submit" class="ds-btn green ds-abig">Send link</button></form>'
			. '<p class="ds-aalt"><a href="' . esc_url( dirs_acct_url( 'signin' ) ) . '">Back to sign in</a></p>';
		return dirs_acct_shell( 'Send a new link', $h, 'is-signin' );
	}
	$v  = $GLOBALS['dirs_form_val']['signin'] ?? array();
	$rt = isset( $_REQUEST['redirect_to'] ) ? rawurldecode( wp_unslash( $_REQUEST['redirect_to'] ) ) : '';
	$h  = dirs_flash_html() . dirs_form_errors( 'signin' );
	$h .= '<form class="ds-acard ds-aform" method="post" action="' . esc_url( dirs_acct_url( 'signin' ) ) . '">'
		. '<input type="hidden" name="dirs_form" value="signin">' . wp_nonce_field( 'dirs_signin', '_dirs', false, false )
		. ( $rt ? '<input type="hidden" name="redirect_to" value="' . esc_attr( $rt ) . '">' : '' )
		. dirs_form_field( 'log', 'Email address', 'text', $v['log'] ?? '', 'required autocomplete="username" autocapitalize="off"' )
		. dirs_form_field( 'pwd', 'Password', 'password', '', 'required autocomplete="current-password"' )
		. '<p class="ds-chk"><input id="ds-remember" type="checkbox" name="rememberme" value="1"><label for="ds-remember">Keep me signed in on this device</label></p>'
		. '<button type="submit" class="ds-btn green ds-abig">Sign in</button>'
		. '<p class="ds-aforgot"><a href="' . esc_url( wp_lostpassword_url() ) . '">Forgotten your password?</a></p>'
		. '</form>'
		. '<p class="ds-aalt">New here? <a href="' . esc_url( dirs_acct_url( 'register' ) ) . '">Create an account</a></p>';
	return dirs_acct_shell( 'Sign in', $h, 'is-signin' );
}

function dirs_render_account() {
	$me = wp_get_current_user();
	if ( ! $me->exists() ) {
		return dirs_acct_shell( 'Your account', '<p><a href="' . esc_url( dirs_acct_url( 'signin' ) ) . '">Sign in</a> to see your account.</p>' );
	}
	$pend = get_user_meta( $me->ID, 'dirs_tok_email', true );
	$h    = dirs_flash_html();
	$h   .= '<p class="ds-lead">Signed in as <b>' . esc_html( $me->display_name ) . '</b> (' . esc_html( $me->user_email ) . '). <a href="' . esc_url( wp_logout_url( dirs_acct_url( 'signin', array( 'msg' => 'loggedout' ) ) ) ) . '">Sign out</a></p>';
	$h   .= '<nav class="ds-atoc" aria-label="Account sections"><a href="#ds-a-details">Your details</a><a href="#ds-a-pass">Password</a><a href="#ds-a-subs">Your suggestions</a><a href="#ds-a-del">Delete account</a></nav>';

	// Details.
	$h .= '<section class="ds-acard" id="ds-a-details" aria-labelledby="ds-a-details-h"><h2 id="ds-a-details-h">Your details</h2>' . dirs_form_errors( 'details' )
		. '<form class="ds-aform" method="post" action="' . esc_url( dirs_acct_url( 'account' ) ) . '#ds-a-details">'
		. '<input type="hidden" name="dirs_form" value="details">' . wp_nonce_field( 'dirs_details', '_dirs', false, false )
		. dirs_form_field( 'fullname', 'Your name', 'text', $me->display_name, 'required maxlength="60" autocomplete="name"' )
		. dirs_form_field( 'email', 'Email address', 'email', $me->user_email, 'required autocomplete="email"', is_array( $pend ) && ! empty( $pend['e'] ) && time() < (int) $pend['x'] ? 'Waiting for you to confirm ' . $pend['e'] . '.' : 'If you change it, we send a link to the new address to confirm it.' )
		. dirs_form_field( 'pwd', 'Current password (only needed to change email)', 'password', '', 'autocomplete="current-password"', '', 'ds-d-pwd' )
		. '<button type="submit" class="ds-btn green">Save details</button></form></section>';

	// Password.
	$h .= '<section class="ds-acard" id="ds-a-pass" aria-labelledby="ds-a-pass-h"><h2 id="ds-a-pass-h">Change password</h2>' . dirs_form_errors( 'password' )
		. '<form class="ds-aform" method="post" action="' . esc_url( dirs_acct_url( 'account' ) ) . '#ds-a-pass">'
		. '<input type="hidden" name="dirs_form" value="password">' . wp_nonce_field( 'dirs_password', '_dirs', false, false )
		. '<input type="text" name="username" value="' . esc_attr( $me->user_email ) . '" autocomplete="username" hidden>'
		. dirs_form_field( 'pwd', 'Current password', 'password', '', 'required autocomplete="current-password"', '', 'ds-p-pwd' )
		. dirs_form_field( 'new_pwd', 'New password', 'password', '', 'required minlength="' . DIRS_PW_MIN . '" autocomplete="new-password"', 'At least ' . DIRS_PW_MIN . ' characters.' )
		. dirs_form_field( 'new_pwd2', 'New password again', 'password', '', 'required minlength="' . DIRS_PW_MIN . '" autocomplete="new-password"' )
		. '<button type="submit" class="ds-btn green">Change password</button></form></section>';

	// Suggestions.
	$subs = get_posts( array( 'post_type' => 'gd_place', 'author' => $me->ID, 'post_status' => array( 'publish', 'pending', 'draft' ), 'numberposts' => 50, 'orderby' => 'date', 'order' => 'DESC' ) );
	$lab  = array( 'publish' => 'Live', 'pending' => 'Waiting for review', 'draft' => 'Not sent' );
	$rows = '';
	foreach ( $subs as $s ) {
		$t     = esc_html( get_the_title( $s ) ?: '(no name)' );
		$rows .= '<li>' . ( 'publish' === $s->post_status ? '<a href="' . esc_url( get_permalink( $s ) ) . '">' . $t . '</a>' : $t ) . ' <span class="ds-chip' . ( 'publish' === $s->post_status ? ' g' : ' y' ) . '">' . esc_html( $lab[ $s->post_status ] ) . '</span> <span class="ds-muted">' . esc_html( get_the_date( 'j M Y', $s ) ) . '</span></li>';
	}
	$h .= ( '<section class="ds-acard" id="ds-a-subs" aria-labelledby="ds-a-subs-h"><h2 id="ds-a-subs-h">Your ' . dirs_n( 'one' ) . ' suggestions</h2>' )
		. ( $rows ? '<ul class="ds-asubs">' . $rows . '</ul>' : ( '<p>You have not suggested any ' . dirs_n( 'many' ) . ' yet.</p>' ) )
		. '<p class="ds-note">We check every suggestion before it goes on the site. To correct a live listing, please email us.</p>'
		. '<p><a class="ds-btn-gold" href="' . esc_url( dirs_links()['add'] ) . '">' . dirs_icon( 'plus' ) . ( 'Suggest a ' . dirs_n( 'one' ) . '</a></p></section>' );

	// Delete.
	if ( ! user_can( $me, 'edit_others_posts' ) ) {
		$h .= '<section class="ds-acard ds-adel" id="ds-a-del" aria-labelledby="ds-a-del-h"><h2 id="ds-a-del-h">Delete your account</h2>' . dirs_form_errors( 'delete' )
			. ( '<p>This deletes your account, your name, email address and password, and any suggestions still waiting for review. ' . dirs_n( 'Many' ) . ' already live stay on the site. Reviews you posted stay but show "Former member" instead of your name. <b>This cannot be undone.</b></p>' )
			. '<form class="ds-aform" method="post" action="' . esc_url( dirs_acct_url( 'account' ) ) . '#ds-a-del" data-ds-confirm="Delete your account for good? This cannot be undone.">'
			. '<input type="hidden" name="dirs_form" value="delete">' . wp_nonce_field( 'dirs_delete', '_dirs', false, false )
			. '<p class="ds-chk"><input id="ds-dtick" type="checkbox" name="confirm_tick" value="1" required><label for="ds-dtick">I understand my account will be deleted for good</label></p>'
			. dirs_form_field( 'confirm_word', 'Type DELETE to confirm', 'text', '', 'required autocomplete="off" autocapitalize="characters" pattern="DELETE"' )
			. dirs_form_field( 'pwd', 'Your password', 'password', '', 'required autocomplete="current-password"', '', 'ds-x-pwd' )
			. '<button type="submit" class="ds-btn ds-btn-danger">Delete my account</button></form></section>';
	} else {
		$h .= '<section class="ds-acard" id="ds-a-del" aria-labelledby="ds-a-del-h"><h2 id="ds-a-del-h">Delete account</h2><p>Site team accounts are managed in the WordPress dashboard.</p></section>';
	}
	return dirs_acct_shell( 'Your account', $h, 'is-account' );
}

add_action( 'init', function () {
	foreach ( array( 'register' => 'dirs_render_register', 'sign-in' => 'dirs_render_signin', 'account' => 'dirs_render_account' ) as $n => $cb ) {
		register_block_type( 'dirs/' . $n, array( 'render_callback' => function () use ( $cb ) { return call_user_func( $cb ); }, 'supports' => array( 'html' => false ) ) );
	}
} );

/* Add-listing page heading (template gd-add-listing.html) */
add_action( 'init', function () {
	register_block_type( 'dirs/add-intro', array(
		'render_callback' => function () {
			$h = '<div class="ds-acct-in ds-add-in"><div class="ds-ttl"><span class="ds-ttl-ic" aria-hidden="true">' . dirs_icon( 'plus' ) . ( '</span><h1>Suggest a ' . dirs_n( 'one' ) . '</h1></div>' );
			if ( is_user_logged_in() ) {
				$h .= ( '<p class="ds-lead">' . esc_html( (string) dirs_cfg( 'copy.add_intro', '' ) ) . '</p>' );
			}
			return $h . '</div>';
		},
		'supports'        => array( 'html' => false ),
	) );
} );
