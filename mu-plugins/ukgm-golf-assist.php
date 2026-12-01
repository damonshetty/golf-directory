<?php
/**
 * Plugin Name: UK Golf Map — Ask Golf Assist
 * Description: Server-side proxy and widget for the private Golf Assist Q&A service. The access token never leaves the server. Off unless GOLF_ASSIST_ENABLED is true in wp-config.
 * Version: 0.3.5
 * Author: UK Golf Map
 */
defined( 'ABSPATH' ) || exit;

const UKGM_GA_MAX_QUESTION = 400;
const UKGM_GA_VERSION = '0.3.5';
const UKGM_GA_RATE_PER_HOUR = 10;
const UKGM_GA_TIMEOUT = 20;
const UKGM_GA_FALLBACK = 'Golf Assist is unavailable, browse the listings.';
const UKGM_GA_DISCLAIMER = 'AI answers come from our checked listings; check with the club before you go.';
const UKGM_GA_PLACEHOLDER = 'e.g. 9-hole courses in Cheshire';
const UKGM_GA_WELCOME = "Hi! I can help you find golf courses we've checked: green fees, visitor access, holes and courses by area. Try one of these:";
const UKGM_GA_SUGGESTIONS = array(
	'Good value clubs in Cheshire',
	'What is the green fee at Formby Golf Club?',
	'9-hole courses in Cheshire',
	'Which clubs in Merseyside have a re-checked green fee?',
);

/**
 * Read a wp-config constant, then an environment variable. Never logs the value.
 *
 * @param mixed $default Default when unset.
 * @return mixed
 */
function ukgm_ga_setting( $name, $default = '' ) {
	if ( defined( $name ) ) {
		return constant( $name );
	}
	$env = getenv( $name );
	return false !== $env ? $env : $default;
}

/**
 * Whether a wp-config flag is on. Missing / false / "off" stay off.
 *
 * @param mixed $v Raw constant or env value.
 */
function ukgm_ga_is_on( $v ) {
	if ( true === $v || 1 === $v ) {
		return true;
	}
	return is_string( $v ) && in_array( strtolower( $v ), array( '1', 'true', 'yes', 'on' ), true );
}

/** Off unless GOLF_ASSIST_ENABLED is explicitly true (live default is off). */
function ukgm_ga_enabled() {
	return ukgm_ga_is_on( ukgm_ga_setting( 'GOLF_ASSIST_ENABLED', false ) );
}

/** Off unless GOLF_ASSIST_POPUP is explicitly true. Does not affect the /ask/ shortcode page. */
function ukgm_ga_popup_enabled() {
	return ukgm_ga_is_on( ukgm_ga_setting( 'GOLF_ASSIST_POPUP', false ) );
}

/**
 * The dedicated Ask page (or any page that already embeds the shortcode).
 *
 * @param WP_Post|null $post Post to inspect; current post when omitted.
 */
function ukgm_ga_post_is_ask_page( $post = null ) {
	$post = $post ? $post : get_post();
	if ( ! $post ) {
		return false;
	}
	if ( in_array( $post->post_name, array( 'ask', 'ask-golf-assist' ), true ) ) {
		return true;
	}
	return has_shortcode( (string) $post->post_content, 'ukgm_golf_assist' );
}

function ukgm_ga_is_ask_page() {
	if ( ! is_singular() ) {
		return false;
	}
	return ukgm_ga_post_is_ask_page();
}

/** Site-wide chat bubble: only when the feature and the popup switch are on, and never on /ask/ or wp-admin. */
function ukgm_ga_should_show_popup() {
	if ( is_admin() || ! ukgm_ga_configured() || ! ukgm_ga_popup_enabled() ) {
		return false;
	}
	if ( ukgm_ga_is_ask_page() ) {
		return false;
	}
	// /wp-admin/ redirects to the front-end sign-in page; keep the bubble off there too.
	if ( is_page( array( 'sign-in', 'register', 'account' ) ) ) {
		return false;
	}
	if ( function_exists( 'is_login' ) && is_login() ) {
		return false;
	}
	return true;
}

function ukgm_ga_base_url() {
	return untrailingslashit( esc_url_raw( (string) ukgm_ga_setting( 'GOLF_ASSIST_URL', '' ) ) );
}

function ukgm_ga_configured() {
	return ukgm_ga_enabled() && ukgm_ga_base_url() && (string) ukgm_ga_setting( 'GOLF_ASSIST_TOKEN', '' ) !== '';
}

function ukgm_ga_sanitize_question( $raw ) {
	$q = trim( wp_strip_all_tags( (string) $raw ) );
	$q = preg_replace( '/\s+/u', ' ', $q );
	return is_string( $q ) ? $q : '';
}

function ukgm_ga_client_ip() {
	$ip = (string) ( $_SERVER['REMOTE_ADDR'] ?? '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	return $ip !== '' ? $ip : '0.0.0.0';
}

/** Transient key uses a hash of the IP, not the raw address. */
function ukgm_ga_rate_key() {
	return 'ukgm_ga_rl_' . hash( 'sha256', ukgm_ga_client_ip() );
}

/**
 * @return true|WP_Error
 */
function ukgm_ga_rate_allow() {
	$key   = ukgm_ga_rate_key();
	$count = (int) get_transient( $key );
	if ( $count >= UKGM_GA_RATE_PER_HOUR ) {
		return new WP_Error( 'ukgm_ga_rate', 'Too many questions. Please try again in a little while.', array( 'status' => 429 ) );
	}
	set_transient( $key, $count + 1, HOUR_IN_SECONDS );
	return true;
}

/**
 * Only https listing links, plus http on the local test site. Never javascript: or protocol-relative leftovers.
 *
 * @param array<string,mixed> $citation Citation from the API.
 * @return array{name:string,listing_url:string}|null
 */
function ukgm_ga_public_citation( $citation ) {
	if ( ! is_array( $citation ) ) {
		return null;
	}
	$name = trim( wp_strip_all_tags( (string) ( $citation['name'] ?? '' ) ) );
	$url  = trim( (string) ( $citation['listing_url'] ?? '' ) );
	if ( $name === '' || $url === '' || ! preg_match( '#^https?://#i', $url ) ) {
		return null;
	}
	$clean = esc_url_raw( $url, array( 'http', 'https' ) );
	if ( $clean === '' ) {
		return null;
	}
	return array(
		'name'        => $name,
		'listing_url' => $clean,
	);
}

/**
 * Browser-safe payload: answer text and citation links only.
 *
 * @param array<string,mixed> $body Decoded /api/ask response.
 * @return array{answer:string,citations:array<int,array{name:string,listing_url:string}>}
 */
function ukgm_ga_inner_response( $body ) {
	if ( isset( $body['response'] ) && is_array( $body['response'] ) ) {
		return $body['response'];
	}
	return is_array( $body ) ? $body : array();
}

/**
 * Browser-safe payload: answer text and citation links only.
 *
 * @param array<string,mixed> $body Decoded /api/ask response (envelope or inner AskResponse).
 * @return array{answer:string,citations:array<int,array{name:string,listing_url:string}>,suggestions:array<int,string>,unavailable:bool}
 */
function ukgm_ga_public_payload( $body ) {
	$inner  = ukgm_ga_inner_response( $body );
	$answer = trim( wp_strip_all_tags( (string) ( $inner['answer'] ?? '' ) ) );
	$cites  = array();
	if ( isset( $inner['citations'] ) && is_array( $inner['citations'] ) ) {
		foreach ( $inner['citations'] as $c ) {
			$one = ukgm_ga_public_citation( $c );
			if ( $one ) {
				$cites[] = $one;
			}
		}
	}
	$suggestions = array();
	if ( isset( $inner['suggestions'] ) && is_array( $inner['suggestions'] ) ) {
		$suggestions = ukgm_ga_public_suggestions( $inner['suggestions'] );
	} elseif ( isset( $body['suggestions'] ) && is_array( $body['suggestions'] ) ) {
		$suggestions = ukgm_ga_public_suggestions( $body['suggestions'] );
	}
	return array(
		'answer'       => $answer,
		'citations'    => $cites,
		'suggestions'  => $suggestions,
		'unavailable'  => false,
	);
}

function ukgm_ga_unavailable_payload() {
	return array(
		'answer'       => UKGM_GA_FALLBACK,
		'citations'    => array(),
		'suggestions'  => array(),
		'unavailable'  => true,
	);
}

/**
 * Browser-safe example questions for tappable chips. Tags stripped, length capped.
 *
 * @param mixed $raw Raw suggestions from the API or a config list.
 * @return array<int,string>
 */
function ukgm_ga_public_suggestions( $raw ) {
	$out = array();
	if ( ! is_array( $raw ) ) {
		return $out;
	}
	foreach ( $raw as $s ) {
		if ( ! is_string( $s ) && ! is_numeric( $s ) ) {
			continue;
		}
		$one = ukgm_ga_sanitize_question( $s );
		if ( $one === '' || strlen( $one ) > UKGM_GA_MAX_QUESTION ) {
			continue;
		}
		if ( preg_match( '/^(javascript|data|vbscript):/i', $one ) ) {
			continue;
		}
		$out[] = $one;
		if ( count( $out ) >= 8 ) {
			break;
		}
	}
	return $out;
}

/**
 * POST to Golf Assist. Retries once on a cold-start style failure (timeout, 502/503/504).
 *
 * @return array<string,mixed>|WP_Error
 */
function ukgm_ga_call( $question ) {
	$url   = ukgm_ga_base_url() . '/api/ask';
	$token = (string) ukgm_ga_setting( 'GOLF_ASSIST_TOKEN', '' );
	$args  = array(
		'timeout' => UKGM_GA_TIMEOUT,
		'headers' => array(
			'Content-Type'       => 'application/json; charset=utf-8',
			'Accept'             => 'application/json',
			'X-GolfAssist-Token' => $token,
		),
		'body'    => wp_json_encode(
			array(
				'question' => $question,
				'mode'     => 'llm',
			)
		),
	);

	$attempt = 0;
	$res     = null;
	while ( $attempt < 2 ) {
		++$attempt;
		$res = wp_remote_post( $url, $args );
		if ( ! ukgm_ga_should_retry( $res ) ) {
			break;
		}
	}

	if ( is_wp_error( $res ) ) {
		return $res;
	}
	$code = (int) wp_remote_retrieve_response_code( $res );
	$raw  = (string) wp_remote_retrieve_body( $res );
	if ( $code < 200 || $code >= 300 ) {
		return new WP_Error( 'ukgm_ga_upstream', 'Upstream error', array( 'status' => $code >= 400 ? $code : 502 ) );
	}
	$data = json_decode( $raw, true );
	if ( ! is_array( $data ) ) {
		return new WP_Error( 'ukgm_ga_bad_json', 'Bad response', array( 'status' => 502 ) );
	}
	return $data;
}

/**
 * @param array|WP_Error $res wp_remote_post result.
 */
function ukgm_ga_should_retry( $res ) {
	if ( is_wp_error( $res ) ) {
		$c = $res->get_error_code();
		return in_array( $c, array( 'http_request_failed', 'http_request_timeout' ), true )
			|| false !== stripos( (string) $res->get_error_message(), 'timed out' );
	}
	$code = (int) wp_remote_retrieve_response_code( $res );
	return in_array( $code, array( 408, 425, 429, 500, 502, 503, 504 ), true );
}

add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			'ukgm/v1',
			'/ask',
			array(
				'methods'             => 'POST',
				'permission_callback' => '__return_true',
				'callback'            => 'ukgm_ga_rest_ask',
				'args'                => array(
					'question' => array(
						'type'     => 'string',
						'required' => true,
					),
					'nonce'    => array(
						'type'     => 'string',
						'required' => false,
					),
				),
			)
		);
		// Fresh nonces when the HTML page (and its embedded tokens) has been left open past the
		// WordPress nonce lifetime (12–24 hours). A stale X-WP-Nonce makes core return
		// rest_cookie_invalid_nonce ("Cookie check failed") before our handler runs.
		// This is not a cookie-consent check; analytics Accept/Reject does not affect it.
		register_rest_route(
			'ukgm/v1',
			'/ask-boot',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'callback'            => 'ukgm_ga_rest_ask_boot',
			)
		);
	}
);

/**
 * @return WP_REST_Response|WP_Error
 */
function ukgm_ga_rest_ask_boot() {
	if ( ! ukgm_ga_configured() ) {
		return new WP_Error( 'ukgm_ga_off', 'Golf Assist is off.', array( 'status' => 404 ) );
	}
	$response = new WP_REST_Response(
		array(
			'nonce'     => wp_create_nonce( 'ukgm_golf_assist' ),
			'restNonce' => wp_create_nonce( 'wp_rest' ),
		)
	);
	$response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0, private' );
	return $response;
}

/**
 * @param WP_REST_Request $req Request.
 * @return WP_REST_Response|WP_Error
 */
function ukgm_ga_rest_ask( $req ) {
	if ( ! ukgm_ga_configured() ) {
		return new WP_Error( 'ukgm_ga_off', 'Golf Assist is off.', array( 'status' => 404 ) );
	}

	$nonce = (string) $req->get_param( 'nonce' );
	if ( $nonce === '' ) {
		$nonce = (string) $req->get_header( 'x-wp-nonce' );
	}
	if ( ! wp_verify_nonce( $nonce, 'ukgm_golf_assist' ) ) {
		return new WP_Error( 'ukgm_ga_nonce', 'Please refresh the page and try again.', array( 'status' => 403 ) );
	}

	$question = ukgm_ga_sanitize_question( $req->get_param( 'question' ) );
	if ( $question === '' ) {
		return new WP_Error( 'ukgm_ga_empty', 'Please type a question.', array( 'status' => 400 ) );
	}
	if ( strlen( $question ) > UKGM_GA_MAX_QUESTION ) {
		return new WP_Error( 'ukgm_ga_long', 'That question is too long. Please shorten it and try again.', array( 'status' => 400 ) );
	}

	$allowed = ukgm_ga_rate_allow();
	if ( is_wp_error( $allowed ) ) {
		return $allowed;
	}

	$up = ukgm_ga_call( $question );
	if ( is_wp_error( $up ) ) {
		return rest_ensure_response( ukgm_ga_unavailable_payload() );
	}
	$out = ukgm_ga_public_payload( $up );
	if ( $out['answer'] === '' ) {
		return rest_ensure_response( ukgm_ga_unavailable_payload() );
	}
	return rest_ensure_response( $out );
}

function ukgm_ga_enqueue() {
	if ( ! ukgm_ga_configured() ) {
		return;
	}
	$base = WPMU_PLUGIN_URL . '/ukgm-golf-assist';
	$ver  = UKGM_GA_VERSION;
	wp_enqueue_style( 'ukgm-golf-assist', $base . '/ukgm-golf-assist.css', array(), $ver );
	wp_enqueue_script( 'ukgm-golf-assist', $base . '/ukgm-golf-assist.js', array(), $ver, true );
	wp_localize_script(
		'ukgm-golf-assist',
		'ukgmGolfAssist',
		array(
			'restUrl'      => esc_url_raw( rest_url( 'ukgm/v1/ask' ) ),
			'bootUrl'      => esc_url_raw( rest_url( 'ukgm/v1/ask-boot' ) ),
			'nonce'        => wp_create_nonce( 'ukgm_golf_assist' ),
			'restNonce'    => wp_create_nonce( 'wp_rest' ),
			'maxLength'    => UKGM_GA_MAX_QUESTION,
			'fallback'     => UKGM_GA_FALLBACK,
			'welcome'      => UKGM_GA_WELCOME,
			'suggestions'  => UKGM_GA_SUGGESTIONS,
		)
	);
}

/**
 * @param array<string,string>|string $atts Shortcode attributes.
 */
function ukgm_ga_render_widget( $atts = array() ) {
	if ( ! ukgm_ga_configured() ) {
		return '';
	}
	ukgm_ga_enqueue();
	$atts    = shortcode_atts( array( 'title' => 'Ask Golf Assist' ), $atts, 'ukgm_golf_assist' );
	$title   = sanitize_text_field( $atts['title'] );
	$title_id = 'ukgm-ga-title-' . wp_unique_id();
	ob_start();
	?>
	<section class="ukgm-ga" aria-labelledby="<?php echo esc_attr( $title_id ); ?>">
		<h2 id="<?php echo esc_attr( $title_id ); ?>" class="ukgm-ga__title"><?php echo esc_html( $title ); ?></h2>
		<form class="ukgm-ga__form" action="#" method="post">
			<label class="ukgm-ga__label" for="ukgm-ga-q">Your question</label>
			<textarea class="ukgm-ga__q" id="ukgm-ga-q" name="question" rows="3" maxlength="<?php echo (int) UKGM_GA_MAX_QUESTION; ?>" required placeholder="<?php echo esc_attr( UKGM_GA_PLACEHOLDER ); ?>"></textarea>
			<p class="ukgm-ga__hint">Ask about a course, area, or green fee we have checked. Maximum <?php echo (int) UKGM_GA_MAX_QUESTION; ?> characters.</p>
			<button class="ukgm-ga__btn ds-btn green" type="submit">Ask</button>
		</form>
		<div class="ukgm-ga__out" aria-live="polite" hidden></div>
		<p class="ukgm-ga__note"><?php echo esc_html( UKGM_GA_DISCLAIMER ); ?></p>
	</section>
	<?php
	return (string) ob_get_clean();
}

add_shortcode( 'ukgm_golf_assist', 'ukgm_ga_render_widget' );

function ukgm_ga_register_block() {
	if ( ! function_exists( 'register_block_type' ) ) {
		return;
	}
	register_block_type(
		'ukgm/golf-assist',
		array(
			'api_version'     => 3,
			'title'           => 'Ask Golf Assist',
			'description'     => 'A question box that asks Golf Assist through a server-side proxy. The access token never reaches the browser.',
			'category'        => 'widgets',
			'icon'            => 'format-chat',
			'render_callback' => 'ukgm_ga_render_widget',
			'attributes'      => array(
				'title' => array(
					'type'    => 'string',
					'default' => 'Ask Golf Assist',
				),
			),
			'supports'        => array(
				'html' => false,
			),
		)
	);
}
add_action( 'init', 'ukgm_ga_register_block' );

/**
 * Ask Golf Assist pages stay noindex while launch indexing is off, and if the
 * page is later marked with _ukgm_noindex even after the site is opened.
 *
 * @param array<string,bool|string> $robots Robots directives.
 * @return array<string,bool|string>
 */
function ukgm_ga_should_noindex() {
	if ( ! is_singular() ) {
		return false;
	}
	$post = get_post();
	if ( ! $post ) {
		return false;
	}
	if ( get_post_meta( $post->ID, '_ukgm_noindex', true ) ) {
		return true;
	}
	return has_shortcode( (string) $post->post_content, 'ukgm_golf_assist' );
}

function ukgm_ga_robots( $robots ) {
	if ( ukgm_ga_should_noindex() ) {
		$robots['noindex'] = true;
		$robots['nofollow'] = true;
	}
	return $robots;
}
add_filter( 'wp_robots', 'ukgm_ga_robots', 20 );


/**
 * Popup CSS only (JS is lazy-loaded from the footer boot script).
 */
function ukgm_ga_enqueue_popup_style() {
	if ( ! ukgm_ga_should_show_popup() ) {
		return;
	}
	$base = WPMU_PLUGIN_URL . '/ukgm-golf-assist';
	wp_enqueue_style( 'ukgm-golf-assist', $base . '/ukgm-golf-assist.css', array(), UKGM_GA_VERSION );
}
add_action( 'wp_enqueue_scripts', 'ukgm_ga_enqueue_popup_style' );

/** Floating button label: "Ask about UK golf" on course pages that show the "Ask about this course" box. */
function ukgm_ga_popup_label() {
	if ( function_exists( 'ukgm_la_on' ) && ukgm_la_on() && is_singular( 'gd_place' ) ) {
		return 'Ask about UK golf';
	}
	return 'Ask Golf Assist';
}

/**
 * Markup for the floating launcher and dialog. Used in the footer and in tests.
 */
function ukgm_ga_popup_markup() {
	$title_id = 'ukgm-ga-dialog-title';
	$src      = WPMU_PLUGIN_URL . '/ukgm-golf-assist/ukgm-golf-assist-popup.js';
	$src      = add_query_arg( 'ver', UKGM_GA_VERSION, $src ); // bump with every popup JS change (cache)
	$cfg      = array(
		'restUrl'     => esc_url_raw( rest_url( 'ukgm/v1/ask' ) ),
		'bootUrl'     => esc_url_raw( rest_url( 'ukgm/v1/ask-boot' ) ),
		'nonce'       => wp_create_nonce( 'ukgm_golf_assist' ),
		'restNonce'   => wp_create_nonce( 'wp_rest' ),
		'maxLength'   => UKGM_GA_MAX_QUESTION,
		'fallback'    => UKGM_GA_FALLBACK,
		'scriptUrl'   => $src,
		'welcome'     => UKGM_GA_WELCOME,
		'suggestions' => UKGM_GA_SUGGESTIONS,
	);
	// 0.3.2 (FSR 28 Nov): a course page already has its own "Ask about this course" box, so the floating button there
	// says what it is for instead ("Ask about UK golf"), and the two never read as the same thing twice.
	$label = ukgm_ga_popup_label();
	ob_start();
	?>
	<div class="ukgm-ga-root" id="ukgm-ga-root">
		<button type="button" class="ukgm-ga-launcher" id="ukgm-ga-launcher" aria-haspopup="dialog" aria-expanded="false" aria-controls="ukgm-ga-dialog"><?php echo esc_html( $label ); ?></button>
		<div class="ukgm-ga-backdrop" id="ukgm-ga-backdrop" hidden></div>
		<div class="ukgm-ga-dialog" id="ukgm-ga-dialog" role="dialog" aria-modal="true" aria-labelledby="<?php echo esc_attr( $title_id ); ?>" hidden>
			<div class="ukgm-ga-dialog__head">
				<h2 id="<?php echo esc_attr( $title_id ); ?>" class="ukgm-ga-dialog__title"><?php echo esc_html( $label ); ?></h2>
				<button type="button" class="ukgm-ga-dialog__close" id="ukgm-ga-close" aria-label="<?php echo esc_attr( 'Close ' . $label ); ?>">Close</button>
			</div>
			<div class="ukgm-ga-dialog__log" id="ukgm-ga-log" aria-live="polite" aria-relevant="additions"></div>
			<form class="ukgm-ga-dialog__form" id="ukgm-ga-pop-form" action="#" method="post">
				<label class="ukgm-ga-dialog__label" for="ukgm-ga-pop-q">Your question</label>
				<textarea class="ukgm-ga-dialog__q" id="ukgm-ga-pop-q" name="question" rows="2" maxlength="<?php echo (int) UKGM_GA_MAX_QUESTION; ?>" required placeholder="<?php echo esc_attr( UKGM_GA_PLACEHOLDER ); ?>"></textarea>
				<button class="ukgm-ga-dialog__ask ds-btn green" id="ukgm-ga-pop-ask" type="submit">Ask</button>
			</form>
			<p class="ukgm-ga-dialog__note"><?php echo esc_html( UKGM_GA_DISCLAIMER ); ?></p>
		</div>
		<script type="application/json" id="ukgm-ga-popup-config"><?php echo wp_json_encode( $cfg, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_UNESCAPED_SLASHES ); ?></script>
	</div>
	<?php
	return (string) ob_get_clean();
}

function ukgm_ga_popup_footer() {
	if ( ! ukgm_ga_should_show_popup() ) {
		return;
	}
	echo ukgm_ga_popup_markup(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markup is escaped when built.
	?>
	<script>
	(function(){
		var cfgEl=document.getElementById('ukgm-ga-popup-config');
		var loaded=false;
		function load(){
			if(loaded) return;
			var cfg={};
			try{ cfg=JSON.parse(cfgEl?cfgEl.textContent:'{}'); }catch(e){ return; }
			if(!cfg.scriptUrl) return;
			loaded=true;
			var s=document.createElement('script');
			s.src=cfg.scriptUrl;
			s.defer=true;
			document.body.appendChild(s);
		}
		var btn=document.getElementById('ukgm-ga-launcher');
		if(btn){
			btn.addEventListener('click', function(){
				document.documentElement.setAttribute('data-ukgm-ga-open','1');
				load();
			});
		}
		if('requestIdleCallback' in window){ requestIdleCallback(load,{timeout:4000}); }
		else { window.addEventListener('load', function(){ setTimeout(load,1); }); }
	})();
	</script>
	<?php
}
add_action( 'wp_footer', 'ukgm_ga_popup_footer', 20 );

/* ------------------------------------------------------------------------------------------------------------------
 * 0.3.0 "Ask about this course" (UK Golf Map 0.4.3). A small box on each course page that asks Golf Assist's
 * listing-scoped endpoint POST {GOLF_ASSIST_LISTING_URL}/api/listings/{id}/ask. Answers come only from that listing's
 * checked facts, each with the official page and the date it was read; "not stated" otherwise. The endpoint never
 * calls a model. Off unless GOLF_ASSIST_LISTING_URL is set (the box test site points it at a local API on
 * 127.0.0.1:5077). Same nonce, length cap and per-IP hourly limit as the main widget; the token stays server-side.
 * ------------------------------------------------------------------------------------------------------------------ */
function ukgm_la_base_url() {
	return untrailingslashit( esc_url_raw( (string) ukgm_ga_setting( 'GOLF_ASSIST_LISTING_URL', '' ) ) );
}
function ukgm_la_on() {
	return '' !== ukgm_la_base_url();
}

add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			'ukgm/v1',
			'/listing-ask',
			array(
				'methods'             => 'POST',
				'permission_callback' => '__return_true',
				'callback'            => 'ukgm_la_rest',
				'args'                => array(
					'id'       => array( 'type' => 'integer', 'required' => true ),
					'question' => array( 'type' => 'string', 'required' => true ),
				),
			)
		);
	}
);

/** Only http(s) source links survive; anything else is dropped. */
function ukgm_la_clean_sources( $raw ) {
	$out = array();
	foreach ( (array) $raw as $s ) {
		$u = esc_url_raw( (string) ( $s['url'] ?? '' ), array( 'https', 'http' ) );
		$d = (string) ( $s['checked_on'] ?? '' );
		if ( '' !== $u && preg_match( '/^\d{4}-\d\d-\d\d$/', $d ) ) {
			$out[] = array( 'url' => $u, 'checked' => wp_date( 'j M Y', strtotime( $d . ' 12:00:00' ) ) );
		}
	}
	return array_slice( $out, 0, 4 );
}

function ukgm_la_rest( $req ) {
	if ( ! ukgm_la_on() ) {
		return new WP_Error( 'ukgm_la_off', 'Off.', array( 'status' => 404 ) );
	}
	$nonce = (string) $req->get_header( 'x-wp-nonce' );
	if ( ! wp_verify_nonce( $nonce, 'wp_rest' ) ) {
		return new WP_Error( 'ukgm_la_nonce', 'Please refresh the page and try again.', array( 'status' => 403 ) );
	}
	$id = (int) $req->get_param( 'id' );
	if ( $id <= 0 || 'gd_place' !== get_post_type( $id ) || 'publish' !== get_post_status( $id ) ) {
		return new WP_Error( 'ukgm_la_id', 'Unknown course.', array( 'status' => 404 ) );
	}
	$q = ukgm_ga_sanitize_question( $req->get_param( 'question' ) );
	if ( '' === $q || strlen( $q ) > UKGM_GA_MAX_QUESTION ) {
		return new WP_Error( 'ukgm_la_q', 'Please type a question of up to ' . UKGM_GA_MAX_QUESTION . ' characters.', array( 'status' => 400 ) );
	}
	$allowed = ukgm_ga_rate_allow();
	if ( is_wp_error( $allowed ) ) {
		return $allowed;
	}
	$headers = array( 'Content-Type' => 'application/json', 'Accept' => 'application/json' );
	$tok     = (string) ukgm_ga_setting( 'GOLF_ASSIST_LISTING_TOKEN', '' );
	if ( '' !== $tok ) {
		$headers['X-GolfAssist-Token'] = $tok;
	}
	$res = wp_remote_post( ukgm_la_base_url() . '/api/listings/' . $id . '/ask', array( 'timeout' => 8, 'headers' => $headers, 'body' => wp_json_encode( array( 'question' => $q ) ) ) );
	$body = is_wp_error( $res ) ? null : json_decode( (string) wp_remote_retrieve_body( $res ), true );
	if ( ! is_array( $body ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
		return rest_ensure_response( array( 'status' => 'Unavailable', 'text' => 'Golf Assist is unavailable. The facts are all on this page.', 'sources' => array() ) );
	}
	$text = (string) ( $body['text'] ?? '' );
	$text = preg_replace( '/\s*Source: .*$/s', '', $text ); // sources are shown as links below the answer
	return rest_ensure_response(
		array(
			'status'  => sanitize_key( (string) ( $body['status'] ?? '' ) ),
			'text'    => wp_strip_all_tags( $text ),
			'sources' => ukgm_la_clean_sources( $body['sources'] ?? array() ),
		)
	);
}

add_filter(
	'dirs_venue_ask_box',
	function ( $html, $r ) {
		if ( ! ukgm_la_on() || empty( $r['post_id'] ) ) {
			return $html;
		}
		$base = content_url( 'mu-plugins/ukgm-golf-assist' );
		wp_enqueue_style( 'ukgm-golf-assist', $base . '/ukgm-golf-assist.css', array(), UKGM_GA_VERSION );
		// 0.3.1: the 2 KB script is printed inline in the footer (no extra request; keeps the course page in its request budget).
		wp_register_script( 'ukgm-listing-ask', false, array(), UKGM_GA_VERSION, array( 'in_footer' => true ) );
		wp_enqueue_script( 'ukgm-listing-ask' );
		wp_localize_script( 'ukgm-listing-ask', 'UKGM_LA', array( 'endpoint' => esc_url_raw( rest_url( 'ukgm/v1/listing-ask' ) ), 'bootUrl' => esc_url_raw( rest_url( 'ukgm/v1/ask-boot' ) ), 'nonce' => wp_create_nonce( 'wp_rest' ) ) );
		$js = (string) @file_get_contents( __DIR__ . '/ukgm-golf-assist/ukgm-listing-ask.js' );
		if ( '' !== $js ) {
			wp_add_inline_script( 'ukgm-listing-ask', $js );
		}
		$name = html_entity_decode( (string) ( $r['post_title'] ?? 'this course' ), ENT_QUOTES );
		$chips = '';
		foreach ( array( 'What is the green fee?', 'Can visitors play?', 'Is there a dress code?' ) as $s ) {
			$chips .= '<button type="button" class="ukgm-la-chip" data-q="' . esc_attr( $s ) . '">' . esc_html( $s ) . '</button>';
		}
		return $html . '<section class="ds-box ukgm-la" aria-labelledby="ukgm-la-h" data-id="' . (int) $r['post_id'] . '">'
			. '<h2 id="ukgm-la-h">Ask about this course</h2>'
			. '<p class="ukgm-la-note">Answers come only from the facts on this page, with the club’s own page and the date we read it. If the club doesn’t say, we say so.</p>'
			. '<form class="ukgm-la-f"><label for="ukgm-la-q">Your question about ' . esc_html( $name ) . '</label>'
			. '<div class="ukgm-la-row"><input id="ukgm-la-q" name="q" type="text" maxlength="' . (int) UKGM_GA_MAX_QUESTION . '" autocomplete="off" required placeholder="e.g. Do I need a handicap certificate?">'
			. '<button type="submit" class="ukgm-la-go">Ask</button></div>'
			. '<div class="ukgm-la-chips" role="group" aria-label="Example questions">' . $chips . '</div></form>'
			. '<div class="ukgm-la-out" aria-live="polite"></div></section>';
	},
	10,
	2
);
