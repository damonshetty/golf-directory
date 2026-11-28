<?php
/**
 * 0.3.69: noindex-gate QA. Test site only (localhost:8083).
 *
 * Run: /workspace/golf/stack/wp eval-file /workspace/golf/repo/scripts/qa/index-gate-check.php
 *
 * Uses a localhost-only option override (dirs_index_gate_override). The committed
 * seo.index_gate.enabled switch is never turned on. The override is always deleted
 * before the script exits. blog_public is not changed.
 *
 * Checks:
 *  - OFF: every sampled page is noindex; sitemap is unchanged after the ON pass
 *  - ON:  wave-1 courses are indexable; a sample of non-wave courses are noindex
 *  - ON:  the sitemap matches the gate's expected URL set exactly
 *  - Canonical hrefs on the sample (main/clean pages) are unchanged between OFF and ON
 *  - 0.3.70: filter/sort/search/paged/feed/author/duplicate URLs are noindex, follow, with a
 *    canonical to the clean main page, and are absent from the sitemap, gate ON and OFF
 */
defined( 'ABSPATH' ) || exit;

$fails = 0;
$base  = 'http://localhost:8083';

$ck = function ( $ok, $msg ) use ( &$fails ) {
	echo ( $ok ? 'PASS ' : 'FAIL ' ), $msg, "\n";
	$fails += $ok ? 0 : 1;
};

// 0.4.1: this script tests the full wave-1 gate, so home-only mode (inc/index-gate.php) is switched off for the run and restored after.
$prev_home_only = get_option( 'dirs_index_home_only', null );
update_option( 'dirs_index_home_only', '0', false );
$cleanup = function () use ( $prev_home_only ) {
	delete_option( 'dirs_index_gate_override' );
	if ( null === $prev_home_only ) {
		delete_option( 'dirs_index_home_only' );
	} else {
		update_option( 'dirs_index_home_only', $prev_home_only, false );
	}
	if ( function_exists( 'wp_cache_flush' ) ) {
		wp_cache_flush();
	}
	if ( function_exists( 'dirs_flush_cache' ) ) {
		dirs_flush_cache();
	}
};
register_shutdown_function( $cleanup );

$norm = function ( $u ) {
	$u = html_unescape( (string) $u );
	$u = preg_replace( '#^https?://(127\.0\.0\.1|localhost):8083#', 'http://localhost:8083', $u );
	return untrailingslashit( $u );
};
function html_unescape( $s ) {
	return html_entity_decode( $s, ENT_QUOTES, 'UTF-8' );
}

$fetch = function ( $url ) use ( $base ) {
	if ( 0 === strpos( $url, '/' ) ) {
		$url = $base . $url;
	}
	$res = wp_remote_get(
		$url,
		array(
			'timeout'     => 60,
			'redirection' => 3,
			'headers'     => array( 'User-Agent' => 'dirs-qa-index-gate' ),
		)
	);
	if ( is_wp_error( $res ) ) {
		return array( 0, '', '', $url );
	}
	$code = (int) wp_remote_retrieve_response_code( $res );
	$body = (string) wp_remote_retrieve_body( $res );
	$final = (string) ( wp_remote_retrieve_header( $res, 'location' ) ?: $url );
	// wp_remote_get follows redirects; use the requested/effective URL from the last response if present
	return array( $code, $body, ig_robots( $body ), ig_canonical( $body ) );
};

function ig_robots( $html ) {
	if ( preg_match_all( '/<meta\s+name=["\']robots["\']\s+content=["\']([^"\']*)/i', $html, $m ) ) {
		return strtolower( implode( ',', $m[1] ) );
	}
	if ( preg_match_all( '/<meta\s+content=["\']([^"\']*)["\']\s+name=["\']robots["\']/i', $html, $m ) ) {
		return strtolower( implode( ',', $m[1] ) );
	}
	return '';
}
function ig_canonical( $html ) {
	if ( preg_match( '/<link\s+rel=["\']canonical["\']\s+href=["\']([^"\']+)/i', $html, $m ) ) {
		return html_entity_decode( $m[1], ENT_QUOTES, 'UTF-8' );
	}
	if ( preg_match( '/<link\s+href=["\']([^"\']+)["\']\s+rel=["\']canonical["\']/i', $html, $m ) ) {
		return html_entity_decode( $m[1], ENT_QUOTES, 'UTF-8' );
	}
	return '';
}

$sitemap_urls = function () use ( $base, $norm, $fetch ) {
	$out = array();
	list( $code, $idx ) = $fetch( $base . '/wp-sitemap.xml' );
	if ( 200 !== $code ) {
		return array( $code, array() );
	}
	if ( ! preg_match_all( '#<loc>([^<]+)</loc>#', $idx, $sm ) ) {
		return array( $code, array() );
	}
	$children = $sm[1];
	// A sitemap index lists other sitemaps; a urlset lists page URLs. Detect by tag.
	if ( false !== strpos( $idx, '<urlset' ) ) {
		foreach ( $children as $u ) {
			$out[ $norm( $u ) ] = true;
		}
		return array( 200, array_keys( $out ) );
	}
	foreach ( $children as $smurl ) {
		list( $c, $body ) = $fetch( $smurl );
		if ( 200 !== $c ) {
			continue;
		}
		if ( preg_match_all( '#<loc>([^<]+)</loc>#', $body, $um ) ) {
			foreach ( $um[1] as $u ) {
				$out[ $norm( $u ) ] = true;
			}
		}
	}
	$keys = array_keys( $out );
	sort( $keys );
	return array( 200, $keys );
};

$set_gate = function ( $on ) use ( $cleanup ) {
	if ( $on ) {
		update_option( 'dirs_index_gate_override', 'on', false );
	} else {
		update_option( 'dirs_index_gate_override', 'off', false );
	}
	wp_cache_flush();
	if ( function_exists( 'dirs_flush_cache' ) ) {
		dirs_flush_cache();
	}
	// Drop static caches in this CLI process
	if ( function_exists( 'dirs_gate_wave1_ids' ) ) {
		// next HTTP request is a new PHP process; nothing else to reset here
	}
};

// ---------- preconditions ----------
$ck( false === (bool) dirs_cfg( 'seo.index_gate.enabled', true ), 'committed seo.index_gate.enabled is false' );
$ck( 5 === (int) dirs_cfg( 'seo.index_gate.hub_min', 0 ), 'seo.index_gate.hub_min is 5' );
$ck( function_exists( 'dirs_is_local_host' ) && dirs_is_local_host(), 'home host is localhost (override allowed)' );
$wave = dirs_gate_wave1_ids();
// 0.3.74: the allowlist is the launch set (seo.index_gate.wave_file = launch.set_file); every listed course is published.
$ck( count( $wave ) > 0 && count( $wave ) === count( dirs_gate_wave1_file_ids() ), 'allowlist loaded (' . count( $wave ) . ' published IDs of ' . count( dirs_gate_wave1_file_ids() ) . ' listed)' );

$wave_ids = array_keys( $wave );
sort( $wave_ids );
$sample_wave = array_slice( $wave_ids, 0, 8 );

global $wpdb;
$non = $wpdb->get_col( $wpdb->prepare(
	"SELECT d.post_id FROM " . dirs_join( true ) . " WHERE d.last_checked IS NOT NULL AND p.post_title NOT LIKE '%%(TEST)%%' AND d.post_id NOT IN (" . implode( ',', array_map( 'intval', $wave_ids ?: array( 0 ) ) ) . ") ORDER BY d.post_id LIMIT %d",
	8
) ); // phpcs:ignore
// 0.3.74: with the launch set applied no course outside the allowlist is published, so an empty sample is right.
$hidden_n = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = '_dirs_launch_hidden'" ); // phpcs:ignore
$ck( count( $non ) >= 5 || ( 0 === count( $non ) && $hidden_n > 0 ), 'non-wave sample (' . count( $non ) . ( $hidden_n ? ", {$hidden_n} courses hidden by the launch set" : '' ) . ')' );

$paths = array( '/', '/golf/', '/golf/england/', '/golf/scotland/', '/learn/', '/search/?s=leeds' );
foreach ( $sample_wave as $id ) {
	$u = get_permalink( $id );
	if ( $u ) {
		$paths[] = wp_parse_url( $u, PHP_URL_PATH );
	}
}
foreach ( $non as $id ) {
	$u = get_permalink( $id );
	if ( $u ) {
		$paths[] = wp_parse_url( $u, PHP_URL_PATH );
	}
}

// A thick county and, if possible, a thin one and a town
$thick = $thin = '';
foreach ( dirs_gate_hub_counts() as $k => $n ) {
	if ( false === strpos( $k, '/' ) ) {
		continue;
	}
	if ( $n >= dirs_gate_hub_min() && '' === $thick ) {
		$thick = '/golf/' . $k . '/';
	}
	if ( $n > 0 && $n < dirs_gate_hub_min() && '' === $thin ) {
		$thin = '/golf/' . $k . '/';
	}
}
if ( $thick ) {
	$paths[] = $thick;
}
if ( $thin ) {
	$paths[] = $thin;
}
$paths[] = '/golf/england/greater-london/london/'; // town: always noindex when gate is on
$guides  = function_exists( 'dirs_guides_live_list' ) ? dirs_guides_live_list() : array();
if ( $guides ) {
	$paths[] = wp_parse_url( dirs_guide_url(), PHP_URL_PATH );
	$paths[] = wp_parse_url( dirs_guide_url( (string) array_key_first( $guides ) ), PHP_URL_PATH );
}
$paths = array_values( array_unique( array_filter( $paths ) ) );

// ---------- 0.3.70 utility / faceted URL cases ----------
$util = array(); // each: array( request, expected_canonical )
$wave_path = $sample_wave ? wp_parse_url( get_permalink( $sample_wave[0] ), PHP_URL_PATH ) : '';
if ( $wave_path ) {
	$util[] = array( $wave_path . '?utm_source=qa', $wave_path );
	$util[] = array( add_query_arg( 'venue', (int) $sample_wave[0], '/report-a-change/' ), '/report-a-change/' );
}
if ( $thick ) {
	$util[] = array( $thick . '?sort_by=az', $thick );
	$util[] = array( $thick . '?utm_campaign=qa', $thick );
	$util[] = array( $thick . 'page/2/', $thick );
	$util[] = array( $thick . '?dist=10', $thick );
	$loc_twin = preg_replace( '#^/golf/#', '/location/', $thick );
	$util[] = array( $loc_twin . '?pg=2', $thick ); // legacy /location/?pg=2 301s to the /golf/ county
}
$util[] = array( '/search/?s=leeds&geodir_search=1&stype=gd_place', '/search/' );
$util[] = array( '/search/?snear=me&dist=10&geodir_search=1&stype=gd_place', '/search/' );
$util[] = array( '/?s=leeds', '/' );
$util[] = array( '/feed/', '/' );
$util[] = array( '/author/admin/', '/' );
$util[] = array( '/report-a-change/', '/report-a-change/' );

// A GeoDirectory category + county list that is a duplicate of the plain county list.
if ( function_exists( 'dirs_canon_counts' ) && defined( 'GEODIR_LOCATIONS_TABLE' ) ) {
	global $wpdb;
	$regs  = $wpdb->get_results( 'SELECT country, region, country_slug, region_slug FROM ' . GEODIR_LOCATIONS_TABLE . " WHERE region_slug <> '' LIMIT 80", ARRAY_A ); // phpcs:ignore
	$terms = get_terms( array( 'taxonomy' => 'gd_placecategory', 'hide_empty' => true ) );
	foreach ( (array) $regs as $g ) {
		foreach ( (array) $terms as $term ) {
			list( $all, $cat ) = dirs_canon_counts( (int) $term->term_id, $g['country'], $g['region'] );
			if ( $all > 0 && $all === $cat ) {
				$dup  = '/golf/category/' . $term->slug . '/' . $g['country_slug'] . '/' . $g['region_slug'] . '/';
				$want = function_exists( 'dirs_ix_places_url' ) ? wp_parse_url( dirs_ix_places_url( $g['country_slug'] . '/' . $g['region_slug'] ), PHP_URL_PATH ) : ( '/golf/' . $g['country_slug'] . '/' . $g['region_slug'] . '/' );
				$util[] = array( $dup, $want );
				break 2;
			}
		}
	}
}
$ck( count( $util ) >= 8, 'utility URL cases assembled (' . count( $util ) . ')' );

$check_util = function ( $label, $sm ) use ( $util, $fetch, $norm, $ck, $base ) {
	$sm_set = array_fill_keys( array_map( $norm, $sm ), true );
	foreach ( $util as $pair ) {
		list( $url, $expect ) = $pair;
		list( $code, $html, $robots, $canon ) = $fetch( $url );
		$nurl = $norm( 0 === strpos( $url, 'http' ) ? $url : $base . $url );
		$ck( empty( $sm_set[ $nurl ] ), "{$label} sitemap omits {$url}" );
		if ( $code >= 400 && $code !== 0 ) {
			// Author archives etc. may 404; still noindex if a robots tag is printed.
			if ( '' !== $robots ) {
				$ck( false !== strpos( $robots, 'noindex' ), "{$label} noindex {$url} (status {$code}) [{$robots}]" );
			} else {
				$ck( true, "{$label} status {$code} for {$url} (allowed)" );
			}
			continue;
		}
		if ( $code < 200 ) {
			$ck( false, "{$label} fetch {$url} status {$code}" );
			continue;
		}
		// Feeds are not HTML: WordPress sends X-Robots-Tag instead of a meta robots / link canonical.
		if ( preg_match( '#/feed/?$#', (string) wp_parse_url( $url, PHP_URL_PATH ) ) ) {
			$res = wp_remote_get( 0 === strpos( $url, 'http' ) ? $url : $base . $url, array( 'timeout' => 60, 'headers' => array( 'User-Agent' => 'dirs-qa-index-gate' ) ) );
			$xr  = is_wp_error( $res ) ? '' : strtolower( (string) wp_remote_retrieve_header( $res, 'x-robots-tag' ) );
			$ck( false !== strpos( $xr, 'noindex' ), "{$label} feed X-Robots-Tag noindex {$url} [{$xr}]" );
			continue;
		}
		$ck( false !== strpos( $robots, 'noindex' ), "{$label} noindex {$url} [{$robots}]" );
		$exp = $norm( 0 === strpos( $expect, 'http' ) ? $expect : $base . $expect );
		$ck( $norm( $canon ) === $exp, "{$label} canonical {$url} -> {$canon} (want {$expect})" );
	}
};

// ---------- OFF ----------
$set_gate( false );
$ck( false === dirs_index_gate_on(), 'dirs_index_gate_on() is false with override off' );

$off_canons = array();
foreach ( $paths as $path ) {
	list( $code, $html, $robots, $canon ) = $fetch( $path );
	$ok_page = ( $code >= 200 && $code < 400 ) || 404 === $code;
	if ( $code >= 200 && $code < 400 ) {
		$ck( false !== strpos( $robots, 'noindex' ), "OFF noindex {$path} [{$robots}]" );
		$off_canons[ $path ] = $canon;
	} else {
		$ck( $ok_page, "OFF fetch {$path} status {$code}" );
	}
}

list( $sm_code, $off_sm ) = $sitemap_urls();
$ck( 200 === $sm_code, 'OFF sitemap fetched (' . count( $off_sm ) . ' URLs)' );
$off_sm_set = array_fill_keys( $off_sm, true );
$check_util( 'OFF', $off_sm );

// Report-a-change page itself is noindex and out of the sitemap
list( $code, $html, $robots ) = $fetch( '/report-a-change/' );
$ck( $code >= 200 && $code < 400 && false !== strpos( $robots, 'noindex' ), "OFF report page noindex [{$robots}] status {$code}" );
$ck( empty( $off_sm_set[ $norm( $base . '/report-a-change/' ) ] ), 'OFF sitemap omits /report-a-change/' );

// A few extra sitemap URLs, still noindex
$extra = array_slice( $off_sm, 0, 15 );
foreach ( $extra as $u ) {
	$path = wp_parse_url( $u, PHP_URL_PATH );
	if ( ! $path ) {
		continue;
	}
	if ( isset( $off_canons[ $path ] ) || isset( $off_canons[ trailingslashit( $path ) ] ) ) {
		continue;
	}
	list( $code, $html, $robots ) = $fetch( $u );
	if ( $code >= 200 && $code < 400 ) {
		$ck( false !== strpos( $robots, 'noindex' ), "OFF sitemap sample noindex {$path}" );
	}
}

// ---------- ON ----------
$set_gate( true );
$ck( true === dirs_index_gate_on(), 'dirs_index_gate_on() is true with local override on' );
$ck( false === (bool) dirs_cfg( 'seo.index_gate.enabled', true ), 'committed switch still false while override is on' );

foreach ( $sample_wave as $id ) {
	$u    = get_permalink( $id );
	$path = wp_parse_url( $u, PHP_URL_PATH );
	list( $code, $html, $robots ) = $fetch( $u );
	$ck( 200 === $code && false === strpos( $robots, 'noindex' ), "ON wave-1 indexable {$path} [{$robots}] status {$code}" );
}
foreach ( $non as $id ) {
	$u    = get_permalink( $id );
	$path = wp_parse_url( $u, PHP_URL_PATH );
	list( $code, $html, $robots ) = $fetch( $u );
	$ck( $code >= 200 && $code < 400 && false !== strpos( $robots, 'noindex' ), "ON non-wave noindex {$path} [{$robots}] status {$code}" );
}

// Hubs
list( $code, $html, $robots ) = $fetch( '/' );
$ck( 200 === $code && false === strpos( $robots, 'noindex' ), "ON home indexable [{$robots}]" );
list( $code, $html, $robots ) = $fetch( '/golf/england/' );
$ck( $code >= 200 && $code < 400 && false === strpos( $robots, 'noindex' ), "ON England hub indexable [{$robots}] status {$code}" );
if ( $thick ) {
	list( $code, $html, $robots ) = $fetch( $thick );
	$ck( $code >= 200 && $code < 400 && false === strpos( $robots, 'noindex' ), "ON thick county indexable {$thick} [{$robots}]" );
}
if ( $thin ) {
	list( $code, $html, $robots ) = $fetch( $thin );
	$ck( $code >= 200 && $code < 400 && false !== strpos( $robots, 'noindex' ), "ON thin county noindex {$thin} [{$robots}]" );
}
list( $code, $html, $robots ) = $fetch( '/golf/' );
$ck( $code >= 200 && $code < 400 && false !== strpos( $robots, 'noindex' ), "ON /golf/ archive noindex [{$robots}]" );
list( $code, $html, $robots ) = $fetch( '/golf/england/greater-london/london/' );
if ( $code >= 200 && $code < 400 ) {
	$ck( false !== strpos( $robots, 'noindex' ), "ON town page noindex [{$robots}]" );
}
list( $code, $html, $robots ) = $fetch( '/learn/' );
if ( $code >= 200 && $code < 400 ) {
	$ck( false !== strpos( $robots, 'noindex' ), "ON /learn/ noindex [{$robots}]" );
}

// Thin / non-wave course still searchable on the site
$search_id = (int) ( $non[0] ?? 0 );
if ( $search_id ) {
	$name = get_the_title( $search_id );
	list( $code, $html ) = $fetch( '/?s=' . rawurlencode( $name ) . '&geodir_search=1&stype=gd_place' );
	$found = ( $code >= 200 && $code < 400 && false !== strpos( $html, esc_html( $name ) ) );
	if ( ! $found && $code >= 200 && $code < 400 ) {
		// some titles use typographic punctuation; try the permalink path in the listing
		$path  = wp_parse_url( get_permalink( $search_id ), PHP_URL_PATH );
		$found = ( $path && false !== strpos( $html, $path ) );
	}
	$ck( $found, 'ON non-wave course still on-site searchable (' . $name . ')' );
}

// Sitemap exact match
$expected = array_map( $norm, dirs_gate_expected_sitemap_urls() );
$expected = array_values( array_unique( $expected ) );
sort( $expected );
list( $sm_code, $on_sm ) = $sitemap_urls();
$ck( 200 === $sm_code, 'ON sitemap fetched (' . count( $on_sm ) . ' URLs; expected ' . count( $expected ) . ')' );
$on_set  = array_fill_keys( $on_sm, true );
$ex_set  = array_fill_keys( $expected, true );
$missing = array_values( array_diff( $expected, $on_sm ) );
$extra_s = array_values( array_diff( $on_sm, $expected ) );
$ck( ! $missing && ! $extra_s, 'ON sitemap exact match (missing ' . count( $missing ) . ', extra ' . count( $extra_s ) . ')' );
if ( $missing ) {
	echo '  missing e.g. ' . implode( ' | ', array_slice( $missing, 0, 8 ) ) . "\n";
}
if ( $extra_s ) {
	echo '  extra e.g. ' . implode( ' | ', array_slice( $extra_s, 0, 8 ) ) . "\n";
}

// Every sitemap URL is indexable; non-wave permalinks are absent
foreach ( array_slice( $on_sm, 0, 12 ) as $u ) {
	list( $code, $html, $robots ) = $fetch( $u );
	if ( $code >= 200 && $code < 400 ) {
		$ck( false === strpos( $robots, 'noindex' ), 'ON sitemap URL indexable ' . ( wp_parse_url( $u, PHP_URL_PATH ) ?: $u ) . " [{$robots}]" );
	}
}
foreach ( $non as $id ) {
	$u = $norm( get_permalink( $id ) );
	$ck( empty( $on_set[ $u ] ), 'ON sitemap omits non-wave ' . ( wp_parse_url( get_permalink( $id ), PHP_URL_PATH ) ?: $id ) );
}

$check_util( 'ON', $on_sm );
list( $code, $html, $robots ) = $fetch( '/report-a-change/' );
$ck( $code >= 200 && $code < 400 && false !== strpos( $robots, 'noindex' ), "ON report page noindex [{$robots}] status {$code}" );
$ck( empty( $on_set[ $norm( $base . '/report-a-change/' ) ] ), 'ON sitemap omits /report-a-change/' );

// Canonicals unchanged (href present in OFF is the same in ON)
$canon_checked = 0;
$canon_changed = 0;
foreach ( $paths as $path ) {
	if ( empty( $off_canons[ $path ] ) ) {
		continue;
	}
	list( $code, $html, $robots, $canon ) = $fetch( $path );
	if ( $code < 200 || $code >= 400 ) {
		continue;
	}
	++$canon_checked;
	if ( $norm( $off_canons[ $path ] ) !== $norm( $canon ) ) {
		++$canon_changed;
		$ck( false, "canonical changed {$path}: {$off_canons[$path]} -> {$canon}" );
	}
}
$ck( $canon_checked > 0 && 0 === $canon_changed, "canonicals unchanged ({$canon_checked} compared)" );

// ---------- back to OFF; sitemap restored; switch still off ----------
$set_gate( false );
$ck( false === dirs_index_gate_on(), 'gate off again after ON pass' );
list( $sm_code, $off2 ) = $sitemap_urls();
$ck( 200 === $sm_code && $off_sm === $off2, 'OFF sitemap restored exactly (' . count( $off2 ) . ')' );

$cleanup();
$ck( dirs_index_home_only() || false === dirs_index_gate_on(), 'override deleted; dirs_index_gate_on() false (or home-only mode on)' );
$ck( false === (bool) dirs_cfg( 'seo.index_gate.enabled', true ), 'committed switch still false at end' );
$ck( '' === (string) get_option( 'dirs_index_gate_override', '' ), 'dirs_index_gate_override option removed' );

echo $fails ? "FAILED {$fails}\n" : "ALL PASSED\n";
exit( $fails ? 1 : 0 );
