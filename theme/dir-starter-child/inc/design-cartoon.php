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

/** 0.3.24 strike golfer SVG ('tee' or 'ball'); source: branding/cartoon/strike/build.py. Arms + club = <g class="c">. */
function dirs_cartoon_golfer( $kind ) {
	if ( 'ball' === $kind ) {
		return '<svg aria-hidden="true" focusable="false" viewBox="0 0 200 150" style="color:#fdfbf5"><ellipse cx="100" cy="147" rx="28" ry="3.2" fill="#1d3a2f" opacity=".16"/><g class="b"><path d="M94 110l-3 30M106 110l3 30" stroke="#1d3a2f" stroke-width="9" stroke-linecap="round"/><path d="M94 110l-3 30M106 110l3 30" stroke="#fdfbf5" stroke-width="5" stroke-linecap="round"/><path d="M80 143q0-7 10-6t5 6zM120 143q0-7-10-6t-5 6z" fill="#2f9e55" stroke="#1d3a2f" stroke-width="2.2" stroke-linejoin="round"/><path d="M86 98h28l2 18h-13l-3-6-3 6H84z" fill="#fff" stroke="#1d3a2f" stroke-width="2.5" stroke-linejoin="round"/><path d="M83 72q17-8 34 0l-2 30H85z" fill="#3bb15f" stroke="#1d3a2f" stroke-width="2.5" stroke-linejoin="round"/><path d="M92 68l8 8 8-8" fill="#fff" stroke="#1d3a2f" stroke-width="2" stroke-linejoin="round"/><circle cx="100" cy="42" r="25" fill="#fdfbf5" stroke="#1d3a2f" stroke-width="3"/><g fill="#e4e1d6"><circle cx="82" cy="52" r="2"/><circle cx="118" cy="50" r="2"/><circle cx="86" cy="60" r="1.8"/><circle cx="114" cy="59" r="1.8"/><circle cx="100" cy="63" r="1.8"/></g><path d="M76 34q2-22 24-22t24 22z" fill="#2f9e55" stroke="#1d3a2f" stroke-width="2.5" stroke-linejoin="round"/><path d="M110 32q18-3 26 3-12 4-28 1z" fill="#2a8a4b" stroke="#1d3a2f" stroke-width="2.2" stroke-linejoin="round"/><ellipse cx="91" cy="44" rx="6" ry="7.5" fill="#fff" stroke="#1d3a2f" stroke-width="2"/><ellipse cx="109" cy="44" rx="6" ry="7.5" fill="#fff" stroke="#1d3a2f" stroke-width="2"/><circle cx="92.5" cy="45" r="3.2" fill="#1d3a2f"/><circle cx="110.5" cy="45" r="3.2" fill="#1d3a2f"/><circle cx="93.6" cy="43.7" r="1.1" fill="#fff"/><circle cx="111.6" cy="43.7" r="1.1" fill="#fff"/><path d="M85 34q6-4 11 0M104 34q6-4 11 0" fill="none" stroke="#1d3a2f" stroke-width="2" stroke-linecap="round"/><circle cx="83" cy="55" r="4" fill="#f79c9c" opacity=".7"/><circle cx="117" cy="55" r="4" fill="#f79c9c" opacity=".7"/><path d="M91 55q9 12 18 0z" fill="#c8323f" stroke="#1d3a2f" stroke-width="2" stroke-linejoin="round"/><path d="M96 60q4-3 7 0" fill="#f49aa0"/></g><path class="sw" d="M57 131A68 68 0 0 0 126 141"/><g class="c"><path d="M106 104 122 135" stroke="#1d3a2f" stroke-width="5" stroke-linecap="round"/><path d="M106 104 122 135" stroke="#cfd7da" stroke-width="2" stroke-linecap="round"/><path d="M118 133l12 2q4 6 1 13h-13q-6-2-3-8z" fill="#a9b4b9" stroke="#1d3a2f" stroke-width="2.5" stroke-linejoin="round"/><path d="M120 138l7 1M119 142l8 1" stroke="#7d898f" stroke-width="1.2"/><path d="M104 99l7 13" stroke="#1d3a2f" stroke-width="8" stroke-linecap="round"/><path d="M104 99l7 13" stroke="#3a4a43" stroke-width="5" stroke-linecap="round"/><path d="M89 79q1 16 14 22M111 79q3 13-2 20" fill="none" stroke="#1d3a2f" stroke-width="8" stroke-linecap="round"/><path d="M89 79q1 16 14 22M111 79q3 13-2 20" fill="none" stroke="currentColor" stroke-width="4.5" stroke-linecap="round"/><circle cx="104" cy="101" r="6" fill="#f6e4ad" stroke="#1d3a2f" stroke-width="2.2"/><circle cx="110" cy="99" r="5.5" fill="#f6e4ad" stroke="#1d3a2f" stroke-width="2.2"/></g></svg>';
	}
	return '<svg aria-hidden="true" focusable="false" viewBox="0 0 200 150" style="color:#8a5a32"><ellipse cx="100" cy="147" rx="28" ry="3.2" fill="#1d3a2f" opacity=".16"/><g class="b"><path d="M70 20q30 10 60 0l-26 124q-4 5-8 0z" fill="#f6e7c8" stroke="#1d3a2f" stroke-width="3" stroke-linejoin="round"/><path d="M120 24 101 140q3 2 5-3l20-115z" fill="#e6cfa3"/><ellipse cx="100" cy="19" rx="31" ry="8.5" fill="#fbf2df" stroke="#1d3a2f" stroke-width="3"/><ellipse cx="100" cy="18.5" rx="23" ry="4.5" fill="#e6cfa3"/><ellipse cx="91" cy="42" rx="6" ry="7.5" fill="#fff" stroke="#1d3a2f" stroke-width="2"/><ellipse cx="109" cy="42" rx="6" ry="7.5" fill="#fff" stroke="#1d3a2f" stroke-width="2"/><circle cx="92.5" cy="43" r="3.2" fill="#1d3a2f"/><circle cx="110.5" cy="43" r="3.2" fill="#1d3a2f"/><circle cx="93.6" cy="41.7" r="1.1" fill="#fff"/><circle cx="111.6" cy="41.7" r="1.1" fill="#fff"/><path d="M85 32q6-4 11 0M104 32q6-4 11 0" fill="none" stroke="#1d3a2f" stroke-width="2" stroke-linecap="round"/><circle cx="83" cy="53" r="4" fill="#f79c9c" opacity=".7"/><circle cx="117" cy="53" r="4" fill="#f79c9c" opacity=".7"/><path d="M91 53q9 12 18 0z" fill="#c8323f" stroke="#1d3a2f" stroke-width="2" stroke-linejoin="round"/><path d="M96 58q4-3 7 0" fill="#f49aa0"/></g><path class="sw" d="M57 131A68 68 0 0 0 126 141"/><g class="c"><path d="M106 104 122 135" stroke="#1d3a2f" stroke-width="5" stroke-linecap="round"/><path d="M106 104 122 135" stroke="#cfd7da" stroke-width="2" stroke-linecap="round"/><path d="M118 133l12 2q4 6 1 13h-13q-6-2-3-8z" fill="#a9b4b9" stroke="#1d3a2f" stroke-width="2.5" stroke-linejoin="round"/><path d="M120 138l7 1M119 142l8 1" stroke="#7d898f" stroke-width="1.2"/><path d="M104 99l7 13" stroke="#1d3a2f" stroke-width="8" stroke-linecap="round"/><path d="M104 99l7 13" stroke="#3a4a43" stroke-width="5" stroke-linecap="round"/><path d="M89 79q1 16 14 22M111 79q3 13-2 20" fill="none" stroke="#1d3a2f" stroke-width="8" stroke-linecap="round"/><path d="M89 79q1 16 14 22M111 79q3 13-2 20" fill="none" stroke="currentColor" stroke-width="4.5" stroke-linecap="round"/><circle cx="104" cy="101" r="6" fill="#f6e4ad" stroke="#1d3a2f" stroke-width="2.2"/><circle cx="110" cy="99" r="5.5" fill="#f6e4ad" stroke="#1d3a2f" stroke-width="2.2"/></g></svg>';
}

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
	// 0.3.24 proper strike (owner: club meets ball): the sticker is swapped for a small inline SVG golfer (tee in the hero
	// and on search results, ball-head golfer at the foot) whose arms + club are one group (.c) that CSS rotates about the
	// chest, so the club face comes down onto the ball (<b>) at impact. Inline, so no extra request.
	$sw   = '<div class="dz-swing%s" aria-hidden="true">%s<b></b></div>';
	$foot = preg_match( '#<body[^>]*\bgeodir-page-search\b#', $html ) ? dirs_cartoon_golfer( 'tee' ) : dirs_cartoon_golfer( 'ball' );
	$html = preg_replace( '#(<section class="ds ds-hero[^"]*"[^>]*>)#', '$1' . sprintf( $sw, '', dirs_cartoon_golfer( 'tee' ) ), $html, 1 );
	$html = preg_replace( '#</main>#', sprintf( $sw, ' dz-sw-foot', $foot ) . '</main>', $html, 1 );
	return $html;
}
