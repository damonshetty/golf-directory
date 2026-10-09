<?php
/**
 * Cartoon skin ("Fairway Friends", ?design=cartoon, 9 Oct 2026 mock-up). Runs ONLY when that skin is active, on the
 * finished HTML after dirs_design_round2(), so the default look, A+ and the data are untouched.
 *
 * Course cards (home) and result rows show, like the approved mock-up 3: name, town, a plain visitor note, the "from"
 * fee and the club's checked booking button (dirs_booking_button(): allowlist + exact URL rule) when there is one.
 * The visitor note is the status line the theme already prints in the chip's title ("Visitors welcome: check tee times
 * with the club"), shown as text; no new claims.
 */
defined( 'ABSPATH' ) || exit;

/** Visible visitor note from a status chip's title attribute ('' when none). */
function dirs_cartoon_vis( $chunk ) {
	if ( ! preg_match( '#<span class="ds-chip ds-status ds-status-([a-z-]+)[^"]*" title="([^"]+)"#', $chunk, $m ) ) {
		return '';
	}
	$t = trim( preg_replace( '/\s*·\s*Checked.*$/u', '', html_entity_decode( $m[2], ENT_QUOTES ) ) );
	if ( '' === $t ) {
		return '';
	}
	$x = 'open' === $m[1] ? '' : ' dz-vis-x';
	return '<p class="dz-vis' . $x . '">' . esc_html( $t ) . '</p>';
}

/** Drop the access chip that only repeats the visitor note ("Visitors welcome" chip + "Visitors welcome: ..." note). */
function dirs_cartoon_dedupe( $chunk, $vis ) {
	if ( '' === $vis || ! preg_match( '#^<p class="dz-vis[^"]*">([^:<]+)#', $vis, $m ) ) {
		return $chunk;
	}
	return preg_replace( '#<span class="ds-chip y">' . preg_quote( trim( $m[1] ), '#' ) . '</span>#', '', $chunk, 1 );
}

function dirs_design_cartoon( $html ) {
	// Home cards: <a class="ds-card"> wraps everything, so a booking link cannot sit inside it. Make the card an
	// <article> whose heading is the link (stretched over the card by CSS) and add the booking button.
	$html = dirs_design_each( $html, '<a class="ds-card"', '#^<a class="ds-card" href="([^"]+)">(.*?)<h3>(.*?)</h3>(.*?)<div class="ds-cf">(.*?)</div></a>#s', function ( $m ) {
		$id   = dirs_design_url_id( $m[1] );
		$r    = $id ? dirs_venue_row( $id ) : null;
		$book = $r && function_exists( 'dirs_booking_button' ) ? dirs_booking_button( $r, 'dz-cbook' ) : '';
		$vis  = dirs_cartoon_vis( $m[4] );
		$m[4] = dirs_cartoon_dedupe( $m[4], $vis );
		$body = preg_replace( '#(<dl class="ds-kv">)#', $vis . '$1', $m[4], 1 );
		if ( $body === $m[4] ) {
			$body .= $vis;
		}
		return '<article class="ds-card dz-ccard">' . $m[2] . '<h3><a href="' . $m[1] . '">' . $m[3] . '</a></h3>' . $body
			. '<div class="ds-cf">' . $m[5] . $book . '</div></article>';
	} );
	// Result rows: visitor note under the town, booking button in the row footer.
	$html = dirs_design_each( $html, '<li class="ds-row"', '#^(<li class="ds-row"[^>]*data-id="(\d+)".*?)(<span class="ds-vlink")#s', function ( $m ) {
		$r    = dirs_venue_row( (int) $m[2] );
		$book = $r && function_exists( 'dirs_booking_button' ) ? dirs_booking_button( $r, 'dz-cbook' ) : '';
		$body = $m[1];
		$vis  = dirs_cartoon_vis( $body );
		$body = dirs_cartoon_dedupe( $body, $vis );
		if ( '' !== $vis ) {
			$body = preg_replace( '#(</div></div>)(<div class="ds-tags">)#', '$1' . $vis . '$2', $body, 1 );
		}
		return $body . $book . $m[3];
	} );
	// 0.3.22 golfers in action: a decorative swinger (pal sticker + a tiny ball, CSS only, aria-hidden) on the home
	// hero hills and at the foot of every page's scenery.
	$sw   = '<div class="dz-swing%s" aria-hidden="true"><i></i><b></b></div>';
	$html = preg_replace( '#(<section class="ds ds-hero[^"]*"[^>]*>)#', '$1' . sprintf( $sw, '' ), $html, 1 );
	$html = preg_replace( '#</main>#', sprintf( $sw, ' dz-sw-foot' ) . '</main>', $html, 1 );
	return $html;
}
