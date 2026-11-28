<?php
/**
 * Design directions (branding mock-ups, 8 Oct 2026). Switchable "skins" that never change the default look.
 *
 *   ?design=aplus  A+ = A with B's booking button and two-column fee table (approved by Carp Directory, 8 Oct 2026)
 *   ?design=a   Clubhouse Editorial  (Fraunces + Inter, deep course green on paper, brass accent)
 *   ?design=b   Scorecard            (system fonts only, ink and signal green, flag-yellow highlights)
 *   ?design=c   Links Contour        (Manrope, links green and sea blue on sand, contour-map motif)
 *   ?design=cartoon UK Golf Map, cartoon skin  (Baloo 2 + Nunito, soft mint/cream/peach, rounded course cards with booking; 9 Oct 2026 mock-up)
 *   ?design=default (or none)        the current look, unchanged
 *
 * Choosing a skin:
 *   - site-wide: wp option dirs_design = a|b|c ('' or missing = current look);
 *   - preview: ?design=x on any page. Off production it is remembered in a cookie (ds_design) so you can click around;
 *     ?design=default clears it. The query param / cookie is a PREVIEW tool only: switch it off before page caching
 *     (cookie-varied HTML must not be cached) by setting DIRS_DESIGN_PREVIEW false in wp-config.php.
 * What a skin does: adds body classes ds-design ds-design-x, loads assets/css/design-x.css after dirs.css, preloads its
 * own fonts, swaps the logo for assets/img/brand/x-mark.svg, uses its own wording (copy.*) and quick chips, and on
 * listing pages replaces the live weather box with a labelled placeholder (Open-Meteo's free tier is non-commercial).
 * Nothing here touches data, search or SEO output beyond the visible wording.
 */
defined( 'ABSPATH' ) || exit;

/** The design directions: key => settings. Wording is plain and factual (see /workspace/golf/branding/design-directions.md). */
function dirs_design_defs() {
	return array(
		'a' => array(
			'label' => 'Clubhouse Editorial',
			'fonts' => array( 'fraunces-500-700.woff2', 'inter-400-750.woff2' ),
			'theme' => '#14432f',
			'name'  => 'UK Golf Map', // 0.4.2: old working name removed from the unused skins too
			'copy'  => array(
				'home_h1'            => 'Where to play golf in the UK',
				'home_lead'          => 'Green fees, visitor rules and tee-time links for golf courses, driving ranges and crazy golf across the UK, taken from each club’s own website and dated.',
				'search_placeholder' => 'Town, postcode or club',
				'search_example'     => 'Try “links in Fife”, “pay and play near Leeds” or a postcode',
			),
		),
		'aplus' => array(
			'label' => 'Clubhouse Editorial+',
			'fonts' => array( 'fraunces-500-700.woff2', 'inter-400-750.woff2' ),
			'theme' => '#14432f',
			'name'  => 'UK Golf Map', // 0.4.2: old working name removed from the unused skins too
			'mark'  => 'a',
			'copy'  => array(
				'home_h1'            => 'Where to play golf in the UK',
				'home_lead'          => 'Green fees, visitor rules and booking links for golf courses, driving ranges and crazy golf across the UK, taken from each club’s own website and dated.',
				'search_placeholder' => 'Town, postcode or club',
				'search_example'     => 'Try “links in Fife”, “pay and play near Leeds” or a postcode',
			),
		),
		'cartoon' => array(
			'label' => 'UK Golf Map (cartoon)',
			'fonts' => array(), // the base theme already preloads Nunito + Baloo 2
			'theme' => '#fdf8ee',
			'name'  => 'UK Golf Map', // 0.3.75 brand (was the working name Fairway Friends)
			'logo'  => array( 'cartoon-crest.webp', 190, 161 ), // bold golf-ball crest (owner's pick, 9 Oct 2026); file, width, height
			'copy'  => array(
				'home_h1'            => 'Find your next round of golf',
				'home_lead'          => 'Courses, driving ranges, pitch and putt and crazy golf across the UK, with green fees, visitor rules and booking links taken from each venue’s own website.',
				'search_placeholder' => 'Town, postcode or club',
				'search_example'     => 'Try “St Andrews”, “crazy golf Brighton” or a postcode',
			),
		),
		'b' => array(
			'label' => 'Scorecard',
			'fonts' => array(),
			'theme' => '#0e1a16',
			'name'  => 'UK Golf Map',
			'copy'  => array(
				'home_h1'            => 'Find a round. See the fee. Book with the club.',
				'home_lead'          => 'UK golf courses, driving ranges, par 3s and crazy golf venues, with prices and visitor rules checked against the club’s own website.',
				'search_placeholder' => 'Town, postcode or club name',
				'search_example'     => 'Try “under £30 near Bristol” or “links in Fife”',
			),
		),
		'c' => array(
			'label' => 'Links Contour',
			'fonts' => array( 'manrope-400-800.woff2' ),
			'theme' => '#2c5a45',
			'name'  => 'Visitor Golf',
			'copy'  => array(
				'home_h1'            => 'Golf near you, from links to crazy golf',
				'home_lead'          => 'Courses, ranges, par 3s, footgolf and crazy golf across England, Scotland, Wales and Northern Ireland. Fees and visitor rules from each venue’s own website.',
				'search_placeholder' => 'Where do you want to play?',
				'search_example'     => 'Try “St Andrews”, “driving range Leeds” or a postcode',
			),
		),
	);
}

/** Is the ?design= / cookie preview allowed? Off on production unless DIRS_DESIGN_PREVIEW is defined true. */
function dirs_design_preview_on() {
	if ( defined( 'DIRS_DESIGN_PREVIEW' ) ) {
		return (bool) DIRS_DESIGN_PREVIEW;
	}
	return 'production' !== wp_get_environment_type();
}

/** Active design key ('' = the current look). */
function dirs_design() {
	static $d = null;
	if ( null !== $d ) {
		return $d;
	}
	$defs = dirs_design_defs();
	$d    = '';
	$opt  = (string) get_option( 'dirs_design', '' );
	if ( isset( $defs[ $opt ] ) ) {
		$d = $opt;
	}
	if ( dirs_design_preview_on() && ! is_admin() ) {
		$q = isset( $_GET['design'] ) ? sanitize_key( wp_unslash( $_GET['design'] ) ) : null; // phpcs:ignore WordPress.Security.NonceVerification
		$c = isset( $_COOKIE['ds_design'] ) ? sanitize_key( wp_unslash( $_COOKIE['ds_design'] ) ) : '';
		if ( null !== $q ) {
			$d = isset( $defs[ $q ] ) ? $q : ( 'default' === $q ? '' : $d );
		} elseif ( isset( $defs[ $c ] ) ) {
			$d = $c;
		}
	}
	return $d;
}

/** Remember / clear the preview choice (off production only). */
add_action( 'init', function () {
	if ( ! dirs_design_preview_on() || is_admin() || ! isset( $_GET['design'] ) || headers_sent() ) { // phpcs:ignore WordPress.Security.NonceVerification
		return;
	}
	$q = sanitize_key( wp_unslash( $_GET['design'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
	$secure = is_ssl();
	if ( isset( dirs_design_defs()[ $q ] ) ) {
		setcookie( 'ds_design', $q, array( 'expires' => time() + DAY_IN_SECONDS, 'path' => '/', 'secure' => $secure, 'httponly' => true, 'samesite' => 'Lax' ) );
	} elseif ( 'default' === $q ) {
		setcookie( 'ds_design', '', array( 'expires' => time() - 3600, 'path' => '/', 'secure' => $secure, 'httponly' => true, 'samesite' => 'Lax' ) );
	}
} );

/** Wording, chips, theme colour and name for the active design (via the theme's own 'dirs_config' filter). */
add_filter( 'dirs_config', function ( $c ) {
	$k = dirs_design();
	if ( '' === $k ) {
		return $c;
	}
	$x = dirs_design_defs()[ $k ];
	$c['copy'] = array_merge( (array) ( $c['copy'] ?? array() ), $x['copy'] );
	$c['site']['theme_color'] = $x['theme'];
	$c['site']['logo_text']   = $x['name'];
	// Quick chips: the visitor questions first, then green fee bands, then the other kinds of golf.
	$c['search']['chips'] = array(
		array( 'Visitors welcome', array( 'access' => 'welcome' ) ),
		array( 'Pay and play', array( 'access' => 'payplay' ) ),
		array( 'Under £30', array( 'fee' => 'u30' ) ),
		array( '£30–£60', array( 'fee' => '30-60' ) ),
		array( 'Links', array( 'type' => 'links' ) ),
		array( 'Driving ranges', array( 'kind' => array( 'range' ) ) ),
		array( 'Crazy golf', array( 'kind' => array( 'crazy' ) ) ),
	);
	if ( ! ( ! empty( $c['weather']['enabled'] ) && 'metoffice' === ( $c['weather']['provider'] ?? '' ) && defined( 'DIRS_METOFFICE_KEY' ) ) ) { // 0.3.45: live only with switch + key
		$c['weather']['enabled'] = false; // placeholder instead (see the output filter below)
	}
	$c['weather']['fallback'] = ''; // 0.3.3: no Met Office link box as well as the placeholder (one weather box)
	return $c;
}, 20 );

/** Mock-up name in the header / titles (the real name is still undecided). */
add_filter( 'option_blogname', function ( $v ) {
	$k = is_admin() ? '' : dirs_design();
	return '' === $k ? $v : dirs_design_defs()[ $k ]['name'];
} );

add_filter( 'body_class', function ( $cl ) {
	$k = dirs_design();
	if ( '' !== $k ) {
		$cl[] = 'ds-design';
		$cl[] = 'ds-design-' . $k;
	}
	return $cl;
} );

add_action( 'wp_enqueue_scripts', function () {
	$k = dirs_design();
	if ( '' === $k ) {
		return;
	}
	list( $u, $v ) = dirs_asset( 'assets/css/design-' . $k . '.css' );
	wp_enqueue_style( 'dirs-design', $u, array( 'dirs' ), $v );
}, 21 );

add_action( 'wp_head', function () {
	$k = dirs_design();
	if ( '' === $k ) {
		return;
	}
	foreach ( dirs_design_defs()[ $k ]['fonts'] as $f ) {
		printf( '<link rel="preload" href="%s" as="font" type="font/woff2" crossorigin>' . "\n", esc_url( DIRS_URI . '/assets/fonts/' . $f ) );
	}
}, 2 );

/**
 * Small template tweaks for the active design, done on the finished HTML so the default templates stay untouched:
 * logo swap, and on listing pages a clearly labelled weather placeholder at the end of the side column.
 */
add_action( 'template_redirect', function () {
	$k = dirs_design();
	if ( '' === $k || is_feed() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
		return;
	}
	ob_start( function ( $html ) use ( $k ) {
		if ( false === strpos( (string) $html, 'ds-' ) ) {
			return $html;
		}
		$logo = '/assets/img/brand/' . ( dirs_design_defs()[ $k ]['mark'] ?? $k ) . '-mark.svg';
		$lg   = dirs_design_defs()[ $k ]['logo'] ?? null;
		if ( $lg && is_readable( DIRS_DIR . '/assets/img/brand/' . $lg[0] ) ) {
			// Raster crest (not square): swap the file and set width/height from its own ratio at the requested height.
			$src  = DIRS_URI . '/assets/img/brand/' . $lg[0] . '?v=' . rawurlencode( wp_get_theme()->get( 'Version' ) );
			$html = preg_replace_callback( '#(<img[^>]*class="ds-logo")([^>]*?) src="[^"]*/assets/img/logo\.svg" width="(\d+)" height="(\d+)" alt="[^"]*"#', function ( $m ) use ( $lg, $src ) {
				$h = (int) $m[4];
				return str_replace( 'class="ds-logo"', 'class="ds-logo dz-crest"', $m[1] ) . $m[2] . ' src="' . esc_url( $src ) . '" width="' . (int) round( $h * $lg[1] / $lg[2] ) . '" height="' . $h . '" alt="' . esc_attr( dirs_logo_alt( 'crest_alt' ) ) . '"'; // 0.3.27 crest alt
			}, $html );
		} elseif ( is_readable( DIRS_DIR . $logo ) ) {
			$html = str_replace( DIRS_URI . '/assets/img/logo.svg', DIRS_URI . $logo, $html );
		}
		// Home: a short "how we check" strip under the hero (true statements about the fact-check rules, no claims beyond them).
		if ( false !== strpos( $html, 'ds-hero' ) && false === strpos( $html, 'dz-trust' ) ) {
			$items = array(
				array( 'From the club’s own website', 'Every fee, visitor rule and link is read on the venue’s official site, never copied from other directories.' ),
				array( 'Dated, so you know it’s current', 'Each listing shows when we last checked it, and prices carry their season.' ),
				array( 'Visitor rules up front', 'Handicap, dress code and visitor times on the course page, where the club publishes them.' ),
				array( 'Book with the club', 'A “Book a tee time” button only where the club publishes its own booking link and we have checked it. Otherwise, the club’s contact details.' ),
			);
			$li = '';
			foreach ( $items as $i => $x ) {
				$li .= '<li><span class="dz-n" aria-hidden="true">' . ( $i + 1 ) . '</span><b>' . esc_html( $x[0] ) . '</b><span>' . esc_html( $x[1] ) . '</span></li>';
			}
			$strip = '<section class="ds ds-wrap dz-trust" aria-label="How we check"><ol>' . $li . '</ol></section>';
			$html  = preg_replace( '#(<section class="ds ds-wrap ds-sec ds-kinds")#', $strip . '$1', $html, 1 );
		}
		if ( false !== strpos( $html, '<aside class="ds-vside"' ) ) {
			$html = str_replace( 'Key facts</h2>', false !== strpos( $html, 'Visitor green fees' ) ? 'Green fees and visiting</h2>' : 'Prices and opening times</h2>', $html );
			// "£7 (60 balls)": set what the price buys as a quieter second line
			$html = preg_replace_callback( '#<table class="ds-pt">.*?</table>#s', function ( $m ) {
				return preg_replace( '#<td>([^<(]+?)\s*(\([^<)]*\))</td>#', '<td>$1 <small>$2</small></td>', $m[0] );
			}, $html, 1 );
			// 0.3.71: no weather placeholder when weather is off (launch default: no dead UI).
			if ( dirs_cfg( 'weather.enabled', false ) ) {
				$ph   = '<section class="ds-box ds-wx ds-wx-ph" aria-labelledby="ds-wxp-h"><h2 id="ds-wxp-h">Weather</h2>'
					. '<p><b>Placeholder:</b> a 3-day forecast will show here once we choose a weather service licensed for commercial use.</p>'
					. '<p class="ds-meta">Not live data. Check the forecast before you travel.</p></section>';
				$html = preg_replace( '#(<aside class="ds-vside"[^>]*>.*?)(</aside>)#s', '$1' . $ph . '$2', $html, 1 );
			}
		}
		$out = dirs_design_round2( $html );
		if ( 'cartoon' === $k && is_string( $out ) && '' !== $out ) {
			$c2  = dirs_design_cartoon( $out );
			$out = is_string( $c2 ) && '' !== $c2 ? $c2 : $out;
		}
		return is_string( $out ) && '' !== $out ? $out : $html; // 0.3.8: never send an empty page if a rewrite fails
	} );
}, 4 ); // MR round 3: start before the guide pages (priority 5) send their HTML, so they get the same crest logo

require_once __DIR__ . '/design-review.php';
require_once __DIR__ . '/design-cartoon.php'; // cartoon mock-up (9 Oct 2026): course cards with visitor note + booking button // round 2 (Carp Directory review, 8 Oct 2026): header, fee notes, booking fallback, fonts
