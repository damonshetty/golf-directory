<?php
/**
 * 0.4.0 Google Analytics 4 behind a cookie consent banner (Consent Mode v2).
 *
 * Rules (UK PECR / ICO "Guidance on the use of storage and access technologies"):
 * - Before the visitor presses Accept, NOTHING is sent to Google and gtag.js is not downloaded. Only an inline
 *   gtag('consent','default', all denied) is set up. After Reject: no Google request at all.
 * - Accept and Reject are the same size and style. Nothing is pre-ticked. The choice is kept in the browser's
 *   localStorage ("dirs-consent", 180 days), and the footer "Cookie settings" link reopens the banner to change it.
 * - Accept: consent update analytics_storage=granted (ad_storage, ad_user_data, ad_personalization stay denied),
 *   then gtag.js is added and gtag('config', ID) runs. Withdrawing later deletes the _ga cookies and stops sending.
 * - Our own QA traffic (header X-UKGM-Check: 1 or cookie ukgm_check=1) gets no banner and no GA. Logged-in users do get
 *   the banner (so the site can be reviewed); set DIRS_GA_SKIP_LOGGED_IN to true to leave them out of GA.
 * - The cookieless ukgm-stats counter (mu-plugin) is separate and keeps running with no cookies.
 *
 * Switches (wp-config.php constants win over options):
 *   DIRS_GA_ENABLED  true|false          (option dirs_ga_enabled '1'|'0'; default on)  -> false = no banner, no GA, no footer link
 *   DIRS_GA_ID       'G-XXXXXXXXXX'      (option dirs_ga_id; default below)
 *   DIRS_GA_SKIP_LOGGED_IN true|false    (default false)
 * e.g. switch it off from the shell: wp option update dirs_ga_enabled 0
 */
defined( 'ABSPATH' ) || exit;

const DIRS_GA_DEFAULT_ID = 'G-5NZRRLP5PY';

/** The GA4 measurement ID, or '' when the configured value is not a valid G- ID. */
function dirs_ga_id() {
	$id = defined( 'DIRS_GA_ID' ) ? (string) DIRS_GA_ID : (string) get_option( 'dirs_ga_id', DIRS_GA_DEFAULT_ID );
	return preg_match( '/^G-[A-Z0-9]{4,14}$/', $id ) ? $id : '';
}

/** Our own site checks (curl / Lighthouse / QA with X-UKGM-Check: 1 or ukgm_check=1) never get GA. */
function dirs_ga_own_check() {
	if ( function_exists( 'ukgm_stats_own_check' ) ) {
		return ukgm_stats_own_check();
	}
	return '1' === (string) ( $_SERVER['HTTP_X_UKGM_CHECK'] ?? '' ) || '1' === (string) ( $_COOKIE['ukgm_check'] ?? '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
}

/** True when this request should carry the consent banner / GA code. */
function dirs_ga_on() {
	static $on = null;
	if ( null !== $on ) {
		return $on;
	}
	if ( is_admin() || is_feed() || is_embed() || is_customize_preview() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
		return $on = false;
	}
	$enabled = defined( 'DIRS_GA_ENABLED' ) ? (bool) DIRS_GA_ENABLED : '0' !== (string) get_option( 'dirs_ga_enabled', '1' );
	if ( ! $enabled || '' === dirs_ga_id() || dirs_ga_own_check() ) {
		return $on = false;
	}
	if ( defined( 'DIRS_GA_SKIP_LOGGED_IN' ) && DIRS_GA_SKIP_LOGGED_IN && is_user_logged_in() ) {
		return $on = false;
	}
	return $on = (bool) apply_filters( 'dirs_ga_on', true );
}

/** File contents of a theme asset, preferring a .min copy that is not older than its source (like dirs_asset()). */
function dirs_cc_read( $rel ) {
	$src = DIRS_DIR . '/' . $rel;
	$min = preg_replace( '/\.(js|css)$/', '.min.$1', $src );
	$use = ( is_readable( $min ) && ( ! is_readable( $src ) || filemtime( $min ) >= filemtime( $src ) ) ) ? $min : $src;
	return is_readable( $use ) ? (string) file_get_contents( $use ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
}

/* Head: banner CSS + the consent script (defaults denied; loads gtag.js only after Accept). */
add_action( 'wp_head', function () {
	if ( ! dirs_ga_on() ) {
		return;
	}
	$js = dirs_cc_read( 'assets/js/consent.js' );
	if ( '' === $js ) {
		return;
	}
	echo '<style id="dirs-cc-css">' . dirs_cc_read( 'assets/css/consent.css' ) . "</style>\n"; // phpcs:ignore WordPress.Security.EscapeOutput
	echo '<script id="dirs-cc-js">window.dirsCC=' . dirs_json_script( array( 'id' => dirs_ga_id() ) ) . ';' . $js . "</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput
}, 2 );

/**
 * 0.4.9: where "Cookie settings" and the banner's policy link go: the published Cookie policy page, else the Privacy
 * Policy's cookie section, else '' (nothing published yet). A real page only, never a 404.
 */
function dirs_cookie_policy_url() {
	foreach ( array( 'cookie-policy' => '', 'privacy-policy' => '#analytics' ) as $slug => $frag ) {
		$p = get_page_by_path( $slug );
		if ( $p && 'publish' === $p->post_status ) {
			return get_permalink( $p ) . $frag;
		}
	}
	return '';
}
/** The banner markup (hidden until the script decides to show it). Printed once, early in <body>. */
function dirs_cc_banner() {
	static $done = false;
	if ( $done || ! dirs_ga_on() ) {
		return;
	}
	$done = true;
	$cu   = dirs_cookie_policy_url();
	$link = '' !== $cu
		? '<a href="' . esc_url( $cu ) . '">Read our cookie policy</a>'
		: '<span>Our cookie policy is coming soon.</span>';
	?>
<div id="dirs-cc" class="dirs-cc" role="region" aria-labelledby="dirs-cc-t" tabindex="-1" hidden>
	<div class="dirs-cc-txt">
		<h2 id="dirs-cc-t">Cookies and visit counts</h2>
		<p>May we use Google Analytics cookies to see which pages people find useful? They stay off unless you accept, and the site works the same either way. <?php echo $link; // phpcs:ignore ?></p>
		<p id="dirs-cc-cur" class="dirs-cc-cur"></p>
	</div>
	<div class="dirs-cc-btns">
		<button type="button" data-dirs-cc="accept">Accept analytics cookies</button>
		<button type="button" data-dirs-cc="reject">Reject analytics cookies</button>
	</div>
</div>
<div id="dirs-cc-live" class="dirs-cc-sr" role="status" aria-live="polite"></div>
<script>window.dirsCCstart&&dirsCCstart()</script>
	<?php
}
add_action( 'wp_body_open', 'dirs_cc_banner', 5 );
add_action( 'wp_footer', 'dirs_cc_banner', 1 ); // fallback for templates that do not call wp_body_open()
