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

$fb = ukgm_ga_unavailable_payload();
$say( false !== strpos( $fb['answer'], 'browse the listings' ) && true === $fb['unavailable'], 'fallback wording is in place' );

$widget = ukgm_ga_render_widget();
if ( ukgm_ga_configured() ) {
	$say( false !== strpos( $widget, 'Ask Golf Assist' ), 'shortcode renders a heading when enabled' );
	$say( false !== strpos( $widget, esc_html( UKGM_GA_DISCLAIMER ) ), 'disclaimer is in the markup' );
	$say( false === strpos( $widget, 'X-GolfAssist-Token' ) && false === strpos( strtolower( $widget ), 'golf_assist_token' ), 'token is not in the widget HTML' );
} else {
	$say( '' === $widget, 'shortcode renders nothing when the feature is off or unconfigured' );
	echo "NOTE Golf Assist is not configured on this site; live proxy tests skipped.\n";
}

echo $fail ? "FAILED $fail\n" : "ALL OK\n";
exit( $fail ? 1 : 0 );
