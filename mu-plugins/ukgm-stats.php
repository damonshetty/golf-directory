<?php
/**
 * Plugin Name: UK Golf Map visitor stats (cookieless)
 * Description: Privacy-friendly page counter stored in this site's database. No cookies, no IP addresses, no user agents stored. Aggregated daily counts only: page views, entry visits (arrivals from outside the site), device type, top courses, counties and towns, filters used, search terms and which search box was used. Skips logged-in users, self-declared bots, and browsers sending Do Not Track / Global Privacy Control.
 * Version: 1.0.0
 * Author: UK Golf Map
 */
defined( 'ABSPATH' ) || exit;

const UKGM_STATS_DB      = '1';
const UKGM_STATS_COLLECT = true;

function ukgm_stats_table() {
	global $wpdb;
	return $wpdb->prefix . 'ukgm_stats';
}

add_action(
	'init',
	function () {
		if ( get_option( 'ukgm_stats_db' ) === UKGM_STATS_DB ) {
			return;
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta(
			'CREATE TABLE ' . ukgm_stats_table() . " (
				day date NOT NULL,
				kind varchar(12) NOT NULL,
				item varchar(191) NOT NULL DEFAULT '',
				hits int unsigned NOT NULL DEFAULT 0,
				PRIMARY KEY  (day,kind,item)
			) " . $wpdb->get_charset_collate() . ';'
		);
		update_option( 'ukgm_stats_db', UKGM_STATS_DB, false );
	}
);

/**
 * Self-declared bots (and our own Lighthouse / curl checks) are skipped. The UA is checked, never stored.
 * HeadlessChrome is skipped unless the UA also contains "ukgm-test" (reserved for our own counted tests).
 */
function ukgm_stats_ua_ok( $ua ) {
	$ua = (string) $ua;
	return ! ( '' === $ua || preg_match( '/bot|crawl|spider|slurp|facebookexternalhit|preview|headlesschrome(?!.*ukgm-test)|lighthouse|curl|wget|python|monitor/i', $ua ) );
}

/**
 * True for our own site checks: header X-UKGM-Check: 1 or cookie ukgm_check=1.
 * An optional IP skip list (option ukgm_stats_skip_ips or UKGM_STATS_SKIP_IPS) is supported but left empty
 * so a shared or changing work-box address cannot drop real visitors.
 */
function ukgm_stats_own_check() {
	if ( '1' === (string) ( $_SERVER['HTTP_X_UKGM_CHECK'] ?? '' ) || '1' === (string) ( $_COOKIE['ukgm_check'] ?? '' ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		return true;
	}
	$list = (array) get_option( 'ukgm_stats_skip_ips', array() );
	if ( defined( 'UKGM_STATS_SKIP_IPS' ) ) {
		$list = array_merge( $list, explode( ',', (string) UKGM_STATS_SKIP_IPS ) );
	}
	$list = array_filter(
		array_map(
			function ( $x ) {
				return strtolower( trim( (string) $x ) );
			},
			$list
		)
	);
	if ( ! $list ) {
		return false;
	}
	foreach ( array( 'REMOTE_ADDR', 'HTTP_CF_CONNECTING_IP' ) as $h ) {
		$ip = strtolower( trim( (string) ( $_SERVER[ $h ] ?? '' ) ) );
		if ( '' !== $ip && in_array( $ip, $list, true ) ) {
			return true;
		}
	}
	return false;
}

/** Server-side DNT / Global Privacy Control, matching the browser-side check. */
function ukgm_stats_dnt() {
	$dnt = (string) ( $_SERVER['HTTP_DNT'] ?? '' );
	$gpc = (string) ( $_SERVER['HTTP_SEC_GPC'] ?? '' );
	return ( '1' === $dnt || '1' === $gpc );
}

function ukgm_stats_should_record() {
	if ( ! UKGM_STATS_COLLECT ) {
		return false;
	}
	if ( function_exists( 'is_user_logged_in' ) && is_user_logged_in() ) {
		return false;
	}
	$ua = (string) ( $_SERVER['HTTP_USER_AGENT'] ?? '' );
	if ( ! ukgm_stats_ua_ok( $ua ) || ukgm_stats_own_check() || ukgm_stats_dnt() ) {
		return false;
	}
	return true;
}

function ukgm_stats_bump( $kind, $item = '' ) {
	global $wpdb;
	$wpdb->query(
		$wpdb->prepare(
			'INSERT INTO ' . ukgm_stats_table() . ' (day,kind,item,hits) VALUES (%s,%s,%s,1) ON DUPLICATE KEY UPDATE hits = hits + 1', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			current_time( 'Y-m-d' ),
			$kind,
			mb_substr( (string) $item, 0, 191 )
		)
	);
}

/** Filters/buttons in use on a listing page, by name (validated again in /hit). */
function ukgm_stats_page_filters() {
	$f = array();
	if ( function_exists( 'dirs_active_filters' ) && function_exists( 'dirs_filter_defs' ) ) {
		$defs = dirs_filter_defs();
		foreach ( dirs_active_filters() as $k => $v ) {
			if ( in_array( $k, array( 'town', 'county', 'nation' ), true ) ) {
				continue;
			}
			$ui = $defs[ $k ]['ui'] ?? '';
			if ( 'toggle' === $ui && 'yes' === $v ) {
				$f[] = $k;
			} elseif ( ( 'select' === $ui || 'checks' === $ui ) && is_string( $v ) ) {
				$f[] = $k . ':' . $v;
			} elseif ( is_array( $v ) ) {
				foreach ( $v as $x ) {
					$f[] = $k . ':' . $x;
				}
			}
		}
	}
	$sort = sanitize_key( $_GET['sort_by'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( '' !== $sort ) {
		$f[] = 'sort:' . $sort;
	}
	$located = ! empty( $_GET['sgeo_lat'] ) && ! empty( $_GET['sgeo_lon'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( $located && '' === trim( (string) ( $_GET['snear'] ?? '' ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$f[] = 'near-me';
	}
	if ( $located && ! empty( $_GET['dist'] ) && 25 !== (int) $_GET['dist'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$f[] = 'radius:' . (int) $_GET['dist'];
	}
	return array_values( array_unique( $f ) );
}

function ukgm_stats_filter_ok( $n ) {
	static $ok = null;
	if ( null === $ok ) {
		$ok = array( 'near-me' => 1 );
		if ( function_exists( 'dirs_filter_defs' ) && function_exists( 'dirs_filter_options' ) ) {
			foreach ( dirs_filter_defs() as $k => $d ) {
				$ui = $d['ui'] ?? '';
				if ( 'toggle' === $ui ) {
					$ok[ $k ] = 1;
				} else {
					foreach ( array_keys( dirs_filter_options( $k ) ) as $x ) {
						$ok[ $k . ':' . $x ] = 1;
					}
				}
			}
		}
		foreach ( array( 'az', 'post_modified_desc', 'distance_asc', 'search_best', 'price_asc' ) as $x ) {
			$ok[ 'sort:' . $x ] = 1;
		}
	}
	if ( preg_match( '/^radius:(\d{1,3})$/', $n, $m ) ) {
		return (int) $m[1] >= 1 && (int) $m[1] <= 200;
	}
	return isset( $ok[ $n ] );
}

/** County or town page from active filters or Location Manager query vars. */
function ukgm_stats_page_area() {
	$f = function_exists( 'dirs_active_filters' ) ? dirs_active_filters() : array();
	if ( ! empty( $f['town'] ) ) {
		return array( 't' => 'town', 'n' => $f['town'] );
	}
	if ( ! empty( $f['county'] ) ) {
		return array( 't' => 'county', 'n' => $f['county'] );
	}
	if ( function_exists( 'geodir_is_page' ) && geodir_is_page( 'location' ) ) {
		$city = (string) get_query_var( 'gd_city' );
		if ( '' !== $city ) {
			return array( 't' => 'town', 'n' => 'lm:' . sanitize_title( $city ) );
		}
		$region = (string) get_query_var( 'gd_region' );
		if ( '' !== $region ) {
			return array( 't' => 'county', 'n' => 'lm:' . sanitize_title( $region ) );
		}
		$country = (string) get_query_var( 'gd_country' );
		if ( '' !== $country ) {
			return array( 't' => 'nation', 'n' => sanitize_title( $country ) );
		}
	}
	return null;
}

/**
 * Beacon on public pages (not for logged-in users, not in admin, not on feeds/REST).
 * One small inline script at the end of the body: no extra file, no layout shift.
 * Works with a cached HTML page because the hit is posted to an uncached REST endpoint.
 */
add_action(
	'wp_footer',
	function () {
		if ( ! UKGM_STATS_COLLECT || is_user_logged_in() || is_admin() || is_feed() || is_preview() || ukgm_stats_own_check() ) {
			return;
		}
		$d = array( 'u' => esc_url_raw( rest_url( 'ukgm/v1/hit' ) ) );
		if ( is_singular( 'gd_place' ) ) {
			$d['v'] = get_queried_object_id();
		}
		$first = max( 1, (int) get_query_var( 'paged' ) ) === 1;
		$s     = trim( (string) ( $_GET['s'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$n     = trim( (string) ( $_GET['snear'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' === $n && ! empty( $GLOBALS['dirs_geo_fail'] ) ) {
			$n = (string) $GLOBALS['dirs_geo_fail'];
		}
		if ( $first && ( '' !== $s || '' !== $n ) ) {
			$d['s'] = trim( $s . ( '' !== $n ? ' near ' . $n : '' ) );
		}
		if ( is_singular( 'gd_place' ) ) {
			$d['k'] = 'venue';
		} elseif ( is_search() || is_post_type_archive( 'gd_place' ) || is_tax() || ( function_exists( 'geodir_is_page' ) && ( geodir_is_page( 'search' ) || geodir_is_page( 'archive' ) || geodir_is_page( 'location' ) ) ) ) {
			$d['k'] = 'listing';
		} elseif ( is_front_page() ) {
			$d['k'] = 'home';
		} else {
			$d['k'] = 'other';
		}
		if ( 'listing' === $d['k'] && $first ) {
			$f = ukgm_stats_page_filters();
			if ( $f ) {
				$d['f'] = $f;
			}
			$a = ukgm_stats_page_area();
			if ( $a ) {
				$d['a'] = $a;
			}
		}
		// Device type is worked out in the browser; only phone/tablet/desktop is sent.
		// A course picked from as-you-type suggestions arrives with #ds-q=<typed words> (dirs.js): read, then stripped.
		echo '<script>(function(d){try{var q="",m=/^#ds-q=([^&]*)/.exec(location.hash||window.DIRSQ||"");if(m){try{q=decodeURIComponent(m[1]).slice(0,80);}catch(e){}try{history.replaceState(null,"",location.pathname+location.search);}catch(e){}}'
			. 'if(navigator.webdriver||navigator.doNotTrack=="1"||navigator.globalPrivacyControl)return;try{if(localStorage.getItem("ukgm-stats-optout")==="1")return;}catch(e){}var r="",p="";try{var u=new URL(document.referrer);if(u.host&&u.host!==location.host)r=u.host;else if(u.host&&(d.s||q))p=(u.pathname+u.search).slice(0,200);}catch(e){}'
			. 'var w=Math.min(screen.width||0,screen.height||0),c=window.matchMedia&&matchMedia("(pointer:coarse)").matches,v=w&&w<600?"phone":(c&&w<1100?"tablet":"desktop");'
			. 'var b=JSON.stringify({k:d.k,v:d.v||0,s:d.s||"",e:(r||!document.referrer)?1:0,r:r,d:v,f:d.f||[],a:d.a||null,q:q,p:p});'
			. 'if(navigator.sendBeacon){navigator.sendBeacon(d.u,new Blob([b],{type:"text/plain"}));}else{fetch(d.u,{method:"POST",body:b,keepalive:true,credentials:"omit"});}}catch(e){}})('
			. wp_json_encode( $d, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP ) . ');</script>' . "\n";
		if ( is_singular( 'gd_place' ) ) {
			echo '<script>(function(u,v){if(navigator.webdriver||navigator.doNotTrack=="1"||navigator.globalPrivacyControl)return;try{if(localStorage.getItem("ukgm-stats-optout")==="1")return;}catch(e){}document.addEventListener("click",function(ev){var a=ev.target.closest&&ev.target.closest("a[href]");if(!a)return;var h=a.getAttribute("href")||"",t="";if(/^tel:/i.test(h))t="phone";else if(/^mailto:/i.test(h))t="email";else if(/^https?:/i.test(h)&&a.host!==location.host)t=/book|ticket|tee|reserv/i.test(h+" "+a.textContent)?"booking":"website";if(!t)return;var b=JSON.stringify({v:v,t:t});try{navigator.sendBeacon?navigator.sendBeacon(u,new Blob([b],{type:"text/plain"})):fetch(u,{method:"POST",body:b,keepalive:true,credentials:"omit"});}catch(e){}},true);})('
				. wp_json_encode( esc_url_raw( rest_url( 'ukgm/v1/vclick' ) ), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG ) . ',' . (int) get_queried_object_id() . ');</script>' . "\n";
		}
	},
	99
);

/** Opt-out button on the Privacy page only (draft or published). Writes localStorage ukgm-stats-optout. */
add_action(
	'wp_footer',
	function () {
		if ( ! is_page( 'privacy-policy' ) ) {
			return;
		}
		echo '<script>(function(){document.querySelectorAll("[data-ukgm-stats-optout]").forEach(function(b){var K="ukgm-stats-optout",out=document.getElementById(b.getAttribute("aria-describedby"));function on(){try{return localStorage.getItem(K)==="1"}catch(e){return!1}}function lab(){b.textContent=on()?"Turn visitor statistics back on":"Turn off visitor statistics in this browser";if(out)out.textContent=on()?"Visitor statistics are off in this browser.":"Visitor statistics are on in this browser."}b.hidden=!1;b.addEventListener("click",function(){try{on()?localStorage.removeItem(K):localStorage.setItem(K,"1")}catch(e){if(out)out.textContent="Your browser is blocking site storage, so statistics cannot be switched off here. Turning on Do Not Track or Global Privacy Control also works.";return}lab()});lab()});})();</script>' . "\n";
	},
	100
);

add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			'ukgm/v1',
			'/vclick',
			array(
				'methods'             => 'POST',
				'permission_callback' => '__return_true',
				'callback'            => function ( WP_REST_Request $req ) {
					if ( ! ukgm_stats_should_record() ) {
						return new WP_REST_Response( null, 204 );
					}
					$b = json_decode( $req->get_body(), true );
					$v = (int) ( $b['v'] ?? 0 );
					$t = in_array( $b['t'] ?? '', array( 'phone', 'email', 'website', 'booking' ), true ) ? $b['t'] : '';
					if ( $t && $v && 'gd_place' === get_post_type( $v ) && 'publish' === get_post_status( $v ) ) {
						ukgm_stats_bump( 'vclick', $v . '|' . $t );
					}
					return new WP_REST_Response( null, 204 );
				},
			)
		);
		register_rest_route(
			'ukgm/v1',
			'/hit',
			array(
				'methods'             => 'POST',
				'permission_callback' => '__return_true',
				'callback'            => function ( WP_REST_Request $req ) {
					if ( ! ukgm_stats_should_record() ) {
						return new WP_REST_Response( null, 204 );
					}
					$b = json_decode( $req->get_body(), true );
					if ( ! is_array( $b ) ) {
						return new WP_REST_Response( null, 204 );
					}
					global $wpdb;
					$k     = in_array( $b['k'] ?? '', array( 'home', 'venue', 'listing', 'other' ), true ) ? $b['k'] : 'other';
					$entry = ! empty( $b['e'] );
					ukgm_stats_bump( 'views' );
					ukgm_stats_bump( 'page', $k );
					if ( $entry ) {
						ukgm_stats_bump( 'visits' );
					}
					$dev = in_array( $b['d'] ?? '', array( 'phone', 'tablet', 'desktop' ), true ) ? $b['d'] : '';
					if ( '' !== $dev ) {
						ukgm_stats_bump( 'device', $dev );
						if ( $entry ) {
							ukgm_stats_bump( 'devvisit', $dev );
						}
					}
					$v = (int) ( $b['v'] ?? 0 );
					if ( $v && 'gd_place' === get_post_type( $v ) && 'publish' === get_post_status( $v ) ) {
						ukgm_stats_bump( 'venue', (string) $v );
						$loc = $wpdb->get_row( $wpdb->prepare( "SELECT city, county FROM {$wpdb->prefix}geodir_gd_place_detail WHERE post_id = %d", $v ) );
						if ( $loc && '' !== (string) $loc->county ) {
							ukgm_stats_bump( 'county', $loc->county );
						}
						if ( $loc && '' !== (string) $loc->city ) {
							ukgm_stats_bump( 'town', $loc->city );
						}
					}
					if ( 'listing' === $k ) {
						foreach ( array_slice( (array) ( $b['f'] ?? array() ), 0, 20 ) as $fn ) {
							$fn = is_string( $fn ) ? $fn : '';
							if ( '' !== $fn && ukgm_stats_filter_ok( $fn ) ) {
								ukgm_stats_bump( 'filter', $fn );
							}
						}
						$a = is_array( $b['a'] ?? null ) ? $b['a'] : null;
						if ( $a && is_string( $a['n'] ?? null ) ) {
							$an = mb_substr( sanitize_text_field( $a['n'] ), 0, 100 );
							$t  = $a['t'] ?? '';
							if ( 'county' === $t && ( 0 === strpos( $an, 'lm:' ) || $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$wpdb->prefix}geodir_gd_place_detail WHERE county = %s LIMIT 1", $an ) ) ) ) {
								ukgm_stats_bump( 'countypg', $an );
							} elseif ( 'town' === $t && ( preg_match( '/^lm:[a-z0-9-]{1,60}$/', $an ) || $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$wpdb->prefix}geodir_gd_place_detail WHERE city = %s LIMIT 1", $an ) ) ) ) {
								ukgm_stats_bump( 'townpg', $an );
							} elseif ( 'nation' === $t && ( function_exists( 'dirs_countries' ) && isset( dirs_countries()[ $an ] ) ) ) {
								ukgm_stats_bump( 'nationpg', $an );
							}
						}
					}
					$picked = 'venue' === $k && '' !== trim( (string) ( $b['q'] ?? '' ) );
					$s      = ukgm_stats_clean_term( $picked ? $b['q'] : ( $b['s'] ?? '' ) );
					if ( '' !== $s ) {
						ukgm_stats_bump( 'search', $s );
						ukgm_stats_bump( 'searchsrc', ukgm_stats_search_source( is_string( $b['p'] ?? null ) ? $b['p'] : '', $picked ) );
						if ( $picked ) {
							ukgm_stats_bump( 'sugg' );
						}
					}
					$r = strtolower( preg_replace( '/[^a-z0-9.\-]/i', '', (string) ( $b['r'] ?? '' ) ) );
					if ( '' !== $r ) {
						ukgm_stats_bump( 'ref', mb_substr( $r, 0, 100 ) );
					}
					return new WP_REST_Response( null, 204 );
				},
			)
		);
	}
);

/** Which search box a search came from, from the previous page's path on this site (the path itself is not stored). */
function ukgm_stats_search_source( $p, $picked ) {
	if ( $picked ) {
		return 'suggestion';
	}
	if ( '' === $p ) {
		return 'direct';
	}
	$home = wp_parse_url( home_url( '/' ), PHP_URL_PATH ) ?: '/';
	$path = (string) wp_parse_url( $p, PHP_URL_PATH );
	if ( $path === $home ) {
		return 'home';
	}
	$countries = function_exists( 'dirs_countries' ) ? implode( '|', array_map( 'preg_quote', array_keys( dirs_countries() ) ) ) : 'england|wales|scotland|northern-ireland';
	if ( preg_match( '#^' . preg_quote( $home, '#' ) . '(search|golf)(/(category|tags)/[^/]+)?/?$#', $path ) ) {
		return 'listings';
	}
	if ( preg_match( '#^' . preg_quote( $home, '#' ) . 'golf/(' . $countries . ')(/[^/]+){0,2}/?$#', $path ) ) {
		return 'listings';
	}
	if ( preg_match( '#^' . preg_quote( $home, '#' ) . 'golf/[^/]+/?$#', $path ) ) {
		return 'venue';
	}
	return 'other';
}

function ukgm_stats_clean_term( $s ) {
	$s = strtolower( trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $s ) ) ) );
	// Data minimisation: a full UK postcode is cut to its outward code (e.g. "pr1 1aa" -> "pr1").
	return mb_substr( preg_replace( '/\b([a-z]{1,2}[0-9][a-z0-9]?)\s*[0-9][a-z]{2}\b/', '$1', $s ), 0, 80 );
}

/* Admin page: Dashboard > Visitor stats */
add_action(
	'admin_menu',
	function () {
		add_dashboard_page( 'Visitor stats', 'Visitor stats', 'manage_options', 'ukgm-stats', 'ukgm_stats_page' );
	}
);

function ukgm_stats_page() {
	global $wpdb;
	$t     = ukgm_stats_table();
	$days  = 30;
	$from  = gmdate( 'Y-m-d', strtotime( current_time( 'Y-m-d' ) . " -{$days} days" ) );
	$daily = $wpdb->get_results( $wpdb->prepare( "SELECT day, SUM(CASE WHEN kind='views' THEN hits ELSE 0 END) v, SUM(CASE WHEN kind='visits' THEN hits ELSE 0 END) e FROM $t WHERE day >= %s AND kind IN ('views','visits') GROUP BY day ORDER BY day DESC", $from ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$top   = function ( $kind, $n = 20 ) use ( $wpdb, $t, $from ) {
		return $wpdb->get_results( $wpdb->prepare( "SELECT item, SUM(hits) h FROM $t WHERE kind=%s AND day >= %s GROUP BY item ORDER BY h DESC LIMIT %d", $kind, $from, $n ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	};
	echo '<div class="wrap"><h1>Visitor stats (last ' . (int) $days . ' days)</h1><p>Cookieless counts stored in this site\'s database. "Page views" is the full hit count. "Visits" counts page views that arrived from outside the site (or with no referrer); without cookies, repeat visitors cannot be told apart. Logged-in users, self-declared bots, Do Not Track / GPC browsers, our own check tools, and visitors who switched statistics off on the Privacy page are not counted. Everything here is a daily total: no visit-by-visit records, IP addresses or browser details are kept.</p>';
	echo '<h2>Daily</h2><table class="widefat striped" style="max-width:520px"><thead><tr><th>Day</th><th>Visits</th><th>Page views</th></tr></thead><tbody>';
	foreach ( $daily as $r ) {
		echo '<tr><td>' . esc_html( $r->day ) . '</td><td>' . (int) $r->e . '</td><td>' . (int) $r->v . '</td></tr>';
	}
	if ( ! $daily ) {
		echo '<tr><td colspan="3">No data yet.</td></tr>';
	}
	echo '</tbody></table>';
	$dev = $wpdb->get_results( $wpdb->prepare( "SELECT item, SUM(CASE WHEN kind='device' THEN hits ELSE 0 END) v, SUM(CASE WHEN kind='devvisit' THEN hits ELSE 0 END) e FROM $t WHERE day >= %s AND kind IN ('device','devvisit') GROUP BY item ORDER BY v DESC", $from ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	echo '<h2>Device type</h2><p>Worked out in the visitor\'s browser from the screen size; only phone / tablet / desktop is counted.</p><table class="widefat striped" style="max-width:520px"><thead><tr><th>Device</th><th>Visits</th><th>Page views</th></tr></thead><tbody>';
	foreach ( $dev as $r ) {
		echo '<tr><td>' . esc_html( ucfirst( $r->item ) ) . '</td><td>' . (int) $r->e . '</td><td>' . (int) $r->v . '</td></tr>';
	}
	if ( ! $dev ) {
		echo '<tr><td colspan="3">No data yet.</td></tr>';
	}
	echo '</tbody></table>';
	$sugg = (int) $wpdb->get_var( $wpdb->prepare( "SELECT SUM(hits) FROM $t WHERE kind='sugg' AND day >= %s", $from ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$src  = array(
		'home'       => 'Homepage search box',
		'listings'   => 'Listings / area search box',
		'suggestion' => 'Course picked from the suggestions (typed words counted)',
		'venue'      => 'From a course page',
		'direct'     => 'Search link opened directly',
		'other'      => 'Other page (e.g. page not found)',
	);
	$flab = function ( $n ) {
		$fixed = array(
			'near-me'                  => 'Near me used',
			'nocert'                   => 'No handicap certificate needed',
			'twilight'                 => 'Twilight rates',
			'society'                  => 'Society deals',
			'book'                     => 'Book online',
			'sort:price_asc'           => 'Sort: cheapest first',
			'sort:az'                  => 'Sort: name A–Z',
			'sort:post_modified_desc'  => 'Sort: recently updated',
			'sort:distance_asc'        => 'Sort: nearest',
			'sort:search_best'         => 'Sort: best match',
		);
		if ( isset( $fixed[ $n ] ) ) {
			return $fixed[ $n ];
		}
		list( $k, $v ) = array_pad( explode( ':', $n, 2 ), 2, '' );
		if ( 'radius' === $k ) {
			return 'Distance: ' . (int) $v . ' miles';
		}
		if ( function_exists( 'dirs_filter_defs' ) && function_exists( 'dirs_filter_options' ) && isset( dirs_filter_defs()[ $k ] ) ) {
			$d   = dirs_filter_defs()[ $k ];
			$lab = (string) ( $d['label'] ?? $k );
			if ( '' === $v ) {
				return $lab;
			}
			$opts = dirs_filter_options( $k );
			$vl   = is_string( $opts[ $v ] ?? null ) ? $opts[ $v ] : $v;
			return $lab . ': ' . $vl;
		}
		return $n;
	};
	$plab = function ( $n ) {
		$map = array(
			'home'    => 'Home',
			'venue'   => 'Course pages',
			'listing' => 'Listings and area pages',
			'other'   => 'Other pages',
		);
		return $map[ $n ] ?? $n;
	};
	$sec  = array(
		'venue'     => array( 'Top courses', null ),
		'vclick'    => array( 'Course contact clicks (course | phone, email, website or booking link)', null ),
		'county'    => array( 'Course page views by county', null ),
		'town'      => array( 'Course page views by town', null ),
		'countypg'  => array( 'County pages viewed', null ),
		'townpg'    => array( 'Town pages viewed', null ),
		'nationpg'  => array( 'Country pages viewed', null ),
		'filter'    => array( 'Filters and buttons used on listings (first results page only)', $flab ),
		'searchsrc' => array( 'Where searches were made (suggestions picked: ' . $sugg . ')', function ( $n ) use ( $src ) { return $src[ $n ] ?? $n; } ),
		'search'    => array( 'Top search terms', null ),
		'page'      => array( 'Page types', $plab ),
		'ref'       => array( 'Referring sites', null ),
	);
	foreach ( $sec as $k => $h ) {
		echo '<h2>' . esc_html( $h[0] ) . '</h2><table class="widefat striped" style="max-width:720px"><tbody>';
		$rows = $top( $k );
		foreach ( $rows as $r ) {
			if ( 'vclick' === $k ) {
				$pp    = explode( '|', $r->item );
				$label = '<a href="' . esc_url( get_permalink( (int) $pp[0] ) ) . '">' . esc_html( get_the_title( (int) $pp[0] ) ) . '</a> | ' . esc_html( $pp[1] ?? '' );
			} elseif ( 'venue' === $k ) {
				$label = '<a href="' . esc_url( get_permalink( (int) $r->item ) ) . '">' . esc_html( get_the_title( (int) $r->item ) ) . '</a>';
			} else {
				$label = esc_html( $h[1] ? $h[1]( $r->item ) : ( 0 === strpos( $r->item, 'lm:' ) ? substr( $r->item, 3 ) : $r->item ) );
			}
			echo '<tr><td>' . $label . '</td><td style="width:90px">' . (int) $r->h . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		if ( ! $rows ) {
			echo '<tr><td>No data yet.</td></tr>';
		}
		echo '</tbody></table>';
	}
	echo '</div>';
}
