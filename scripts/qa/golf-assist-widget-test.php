<?php
/**
 * Ask Golf Assist widget and proxy tests. Run on the local site:
 *   /workspace/golf/stack/wp eval-file /workspace/golf/repo/scripts/qa/golf-assist-widget-test.php
 *
 * Does not print tokens. Does not call Azure unless UKGM_GA_LIVE_TEST=1 is set.
 */
defined( 'ABSPATH' ) || exit;

$fail = 0;
$say  = function ( $ok, $msg ) use ( &$fail ) {
	echo ( $ok ? 'OK  ' : 'FAIL' ) . ' ' . $msg . "\n";
	if ( ! $ok ) {
		++$fail;
	}
};

$say( function_exists( 'ukgm_ga_enabled' ), 'plugin functions loaded' );
$say( UKGM_GA_MAX_QUESTION === 400, 'max question length is 400' );
$say( UKGM_GA_RATE_PER_HOUR === 10, 'rate limit is 10 per hour' );
$say( UKGM_GA_TIMEOUT === 20, 'upstream timeout is 20 seconds' );

$say( ukgm_ga_sanitize_question( "  Hello   <script>x</script>  world  " ) === 'Hello world', 'questions are trimmed and tags stripped' );
$say( '' === ukgm_ga_sanitize_question( '   ' ), 'blank questions become empty' );

$bad = ukgm_ga_public_citation( array( 'name' => 'X', 'listing_url' => 'javascript:alert(1)' ) );
$say( null === $bad, 'javascript: listing URLs are dropped' );
$okc = ukgm_ga_public_citation(
	array(
		'name'        => '<b>Formby</b>',
		'listing_url' => 'https://ukgolfmap.co.uk/places/formby-golf-club/',
	)
);
$say( is_array( $okc ) && 'Formby' === $okc['name'] && 0 === strpos( $okc['listing_url'], 'https://' ), 'https listing citations are kept and names are stripped' );

$payload = ukgm_ga_public_payload(
	array(
		'answer'          => '<p>Hello</p> more',
		'usage'           => array( 'estimated_cost_gbp' => 1.23 ),
		'citations'       => array(
			array(
				'name'        => 'Formby Golf Club',
				'listing_url' => 'https://ukgolfmap.co.uk/places/formby-golf-club/',
				'official_url'=> 'https://example.com',
			),
		),
	)
);
$say( 'Hello more' === $payload['answer'], 'answer text is escaped of tags' );
$say( 1 === count( $payload['citations'] ) && ! isset( $payload['usage'] ), 'only public citation fields are returned (no usage)' );

$env = ukgm_ga_public_payload( array( 'answer_id' => 'x', 'usage' => array( 'estimated_cost_gbp' => 0 ), 'response' => array( 'answer' => 'From the envelope.', 'citations' => array( array( 'name' => 'Formby Golf Club', 'listing_url' => 'https://ukgolfmap.co.uk/places/formby-golf-club/' ) ) ) ) );
$say( 'From the envelope.' === $env['answer'] && 1 === count( $env['citations'] ), 'API envelope (response.answer) is unwrapped' );

$sug = ukgm_ga_public_payload(
	array(
		'response' => array(
			'answer'      => 'Hi! Try one of these:',
			'citations'   => array(),
			'suggestions' => array(
				'Good value clubs in Cheshire',
				'<script>alert(1)</script>9-hole courses in Cheshire',
				'javascript:alert(1)',
				array( 'nope' ),
				'',
			),
		),
	)
);
$say(
	isset( $sug['suggestions'] )
	&& 2 === count( $sug['suggestions'] )
	&& 'Good value clubs in Cheshire' === $sug['suggestions'][0]
	&& '9-hole courses in Cheshire' === $sug['suggestions'][1],
	'suggestions are passed through, tags are stripped, and javascript: is dropped'
);

$say( isset( UKGM_GA_SUGGESTIONS[0] ) && in_array( 'Good value clubs in Cheshire', UKGM_GA_SUGGESTIONS, true ) && in_array( 'Which clubs in Merseyside have a re-checked green fee?', UKGM_GA_SUGGESTIONS, true ), 'default welcome suggestions include Cheshire and Merseyside examples' );

$fb = ukgm_ga_unavailable_payload();
$say( false !== strpos( $fb['answer'], 'browse the listings' ) && true === $fb['unavailable'] && isset( $fb['suggestions'] ) && array() === $fb['suggestions'], 'fallback wording is in place and suggestions are empty' );

$widget = ukgm_ga_render_widget();
if ( ukgm_ga_configured() ) {
	$say( false !== strpos( $widget, 'Ask Golf Assist' ), 'shortcode renders a heading when enabled' );
	$say( false !== strpos( $widget, esc_html( UKGM_GA_DISCLAIMER ) ), 'disclaimer is in the markup' );
	$say( false !== strpos( $widget, 'Cheshire' ) && false === strpos( $widget, 'Southport' ), 'shortcode placeholder uses a launch-area example' );
	$say( false === strpos( $widget, 'X-GolfAssist-Token' ) && false === strpos( strtolower( $widget ), 'golf_assist_token' ), 'token is not in the widget HTML' );
} else {
	$say( '' === $widget, 'shortcode renders nothing when the feature is off or unconfigured' );
	echo "NOTE Golf Assist is not configured on this site; live proxy tests skipped.\n";
}


$say( function_exists( 'ukgm_ga_is_on' ) && ! ukgm_ga_is_on( false ) && ! ukgm_ga_is_on( '' ) && ! ukgm_ga_is_on( 'off' ), 'unset or off flags stay off' );
$say( ukgm_ga_is_on( true ) && ukgm_ga_is_on( 1 ) && ukgm_ga_is_on( 'true' ) && ukgm_ga_is_on( 'YES' ), 'on flags are accepted' );

$ask_page = get_page_by_path( 'ask-golf-assist' );
if ( ! $ask_page ) {
	$ask_page = get_page_by_path( 'ask' );
}
$say( $ask_page && ukgm_ga_post_is_ask_page( $ask_page ), 'the Ask Golf Assist page is treated as the ask page' );
$signin = get_page_by_path( 'sign-in' );
$say( $signin && ! ukgm_ga_post_is_ask_page( $signin ), 'the sign-in page is not treated as the ask page' );


$listings = get_posts( array( 'post_type' => 'gd_place', 'name' => 'formby-golf-club', 'post_status' => 'publish', 'numberposts' => 1 ) );
if ( $listings ) {
	$say( ! ukgm_ga_post_is_ask_page( $listings[0] ), 'a listing page is not treated as the ask page' );
} else {
	echo "NOTE no Formby listing in this database; listing ask-page test skipped.\n";
}

$markup = ukgm_ga_popup_markup();
$say( false !== strpos( $markup, 'role="dialog"' ) && false !== strpos( $markup, 'aria-modal="true"' ), 'popup markup uses an accessible dialog' );
$say( false !== strpos( $markup, 'id="ukgm-ga-close"' ) && false !== strpos( $markup, 'Ask Golf Assist' ), 'popup has a close button and the Ask Golf Assist label' );
$say( false !== strpos( $markup, esc_html( UKGM_GA_DISCLAIMER ) ), 'popup includes the disclaimer' );
$say( false !== strpos( $markup, 'Cheshire' ) && false === strpos( $markup, 'Southport' ), 'popup placeholder uses a launch-area example' );
$say( false === strpos( $markup, 'X-GolfAssist-Token' ) && false === strpos( strtolower( $markup ), 'golf_assist_token' ) && false === strpos( $markup, 'GOLF_ASSIST_TOKEN' ), 'token is not in the popup markup' );
$say( false !== strpos( $markup, 'ukgm-golf-assist-popup.js' ), 'popup boot config points at the lazy-loaded script' );
$say( false !== strpos( $markup, 'Good value clubs in Cheshire' ) && false !== strpos( $markup, 'Merseyside' ) && false !== strpos( $markup, 'welcome' ), 'popup config includes welcome suggestion chips' );

if ( ukgm_ga_configured() && ukgm_ga_popup_enabled() ) {
	$say( true, 'popup switch is on for the local site' );
} else {
	echo "NOTE GOLF_ASSIST_POPUP is off or the feature is unconfigured; that is the intended default until it is switched on.\n";
}

echo $fail ? "FAILED $fail\n" : "ALL OK\n";
exit( $fail ? 1 : 0 );
