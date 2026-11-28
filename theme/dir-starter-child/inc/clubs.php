<?php
/**
 * Group hubs: "Also run by this club: X, Y, Z" on a listing, and a light hub page per group (/{places.group_path}/{slug}/)
 * for groups with 2+ published listings. The "group" is whatever fields.group holds (the club, owner or operator).
 *
 * Grouping is strict: two published listings are in the same group only when BOTH the official website host
 * (www. dropped; first path part kept for shared hosts such as sites.google.com / facebook.com) AND the normalised
 * group name match. Name normalising only lower-cases, turns "&" into "and", drops punctuation and the words "the"/"and";
 * a different parenthetical stays a different group.
 *
 * Hand-reviewed exceptions live in directory-config.php 'groups': skip_posts (post_id => reason), skip_groups
 * ("host|normalised name" => reason), aliases (normalised name => canonical) and exclude_owner (regex for joint or
 * leased operators). Wording such as "one membership covers all of them" is only shown for groups in the option
 * dirs_club_membership_confirmed (slug => source), set by hand after reading the group's official site.
 *
 * Built once into a transient (one SQL query) and rebuilt after any listing save; a page view only reads the array.
 */

defined( 'ABSPATH' ) || exit;

const DIRS_CLUB_TKEY = 'dirs_club_groups_v1';

/** Listings left out of grouping (reviewed by hand). post_id => reason. */
function dirs_club_skip_posts() {
	return (array) dirs_cfg( 'groups.skip_posts', array() );
}

/** Groups left out entirely (keyed "host|normalised name"). */
function dirs_club_skip_groups() {
	return (array) dirs_cfg( 'groups.skip_groups', array() );
}

/** Same group under two spellings on the same official site (reviewed). normalised name => canonical. */
function dirs_club_aliases() {
	return (array) dirs_cfg( 'groups.aliases', array() );
}

/** Hub URL path segment (config places.group_path, default "club"). */
function dirs_club_path() {
	return trim( (string) dirs_cfg( 'places.group_path', 'club' ), '/' );
}
/** Group noun: dirs_club_noun() = "club", dirs_club_noun( true ) = "clubs". */
function dirs_club_noun( $many = false ) {
	$g = (array) dirs_cfg( 'nouns.group', array( 'group', 'groups' ) );
	return (string) ( $many ? ( $g[1] ?? 'groups' ) : ( $g[0] ?? 'group' ) );
}
/** The group name stored on a row. */
function dirs_club_name( $r ) {
	return trim( (string) dirs_v( $r, 'group' ) );
}

function dirs_club_host( $u ) {
	$u = trim( (string) $u );
	if ( '' === $u ) {
		return '';
	}
	if ( false === strpos( $u, '//' ) ) {
		$u = 'http://' . $u;
	}
	$p = wp_parse_url( $u );
	$h = preg_replace( '/^www\d?\./', '', strtolower( $p['host'] ?? '' ) );
	if ( in_array( $h, array( 'sites.google.com', 'facebook.com', 'm.facebook.com' ), true ) || '.wixsite.com' === substr( $h, -12 ) ) {
		$seg = array_values( array_filter( explode( '/', (string) ( $p['path'] ?? '' ) ) ) );
		$n   = ( 'sites.google.com' === $h && isset( $seg[0] ) && 'site' === $seg[0] ) ? 2 : 1;
		$h  .= '/' . strtolower( implode( '/', array_slice( $seg, 0, $n ) ) );
	}
	return $h;
}

function dirs_club_norm( $s ) {
	$s = strtolower( str_replace( array( '&', '’' ), array( ' and ', "'" ), (string) $s ) );
	$s = preg_replace( '/[^a-z0-9() ]/', ' ', $s );
	$s = preg_replace( '/\b(the|and)\b/', ' ', $s );
	$s = trim( preg_replace( '/\s+/', ' ', $s ) );
	$a = dirs_club_aliases();
	return $a[ $s ] ?? $s;
}

/** The listing can be grouped: it has a group name (not a joint / leased operator) and an official website. */
function dirs_club_eligible( $r ) {
	$own = dirs_club_name( $r );
	$ex  = (string) dirs_cfg( 'groups.exclude_owner', '~consortium|controlled by|leased|jointly~i' );
	if ( '' === $own || ( '' !== $ex && preg_match( $ex, $own ) ) || preg_match( '~\swith\s|/~i', preg_replace( '/\([^()]*\)/', '', $own ) ) ) {
		return false;
	}
	return '' !== dirs_club_host( $r['website'] ?? '' );
}

/** Short name for the link: drops a trailing "(Club)" part, e.g. "Ackers Pit (Warrington AA)" -> "Ackers Pit". */
function dirs_club_short( $t ) {
	$s = trim( preg_replace( '/\s*\([^()]*\)\s*$/', '', (string) $t ) );
	return '' !== $s ? $s : (string) $t;
}

function dirs_club_groups() {
	$c = get_transient( DIRS_CLUB_TKEY );
	if ( is_array( $c ) ) {
		return $c;
	}
	global $wpdb;
	$gf   = (string) dirs_field( 'group' );
	$wf   = (string) dirs_field( 'website' );
	if ( '' === $gf || ! dirs_col( $gf ) || ! dirs_col( $wf ) ) {
		return array( 'by' => array(), 'g' => array() );
	}
	$rows = $wpdb->get_results( "SELECT d.post_id, p.post_title, d.`$gf` AS `$gf`, d.`$wf` AS website, d.latitude, d.longitude FROM " . dirs_join( true ) . '', ARRAY_A ); // 0.1.2: a club page lists every course, closed ones with their chip // phpcs:ignore
	$skip = dirs_club_skip_posts();
	$sg   = dirs_club_skip_groups();
	$g    = array();
	foreach ( (array) $rows as $r ) {
		$id = (int) $r['post_id'];
		if ( isset( $skip[ $id ] ) || ! dirs_club_eligible( $r ) ) {
			continue;
		}
		$k = dirs_club_host( $r['website'] ) . '|' . dirs_club_norm( dirs_club_name( $r ) );
		if ( isset( $sg[ $k ] ) ) {
			continue;
		}
		$g[ $k ][ $id ] = array( dirs_club_short( $r['post_title'] ), (float) $r['latitude'], (float) $r['longitude'] );
	}
	$out = array( 'by' => array(), 'g' => array() );
	$gi  = 0;
	foreach ( $g as $k => $members ) {
		if ( count( $members ) < 2 ) {
			continue;
		}
		_prime_post_caches( array_keys( $members ), false, false );
		foreach ( $members as $id => $m ) {
			$members[ $id ][] = get_permalink( $id );
			$out['by'][ $id ] = $gi;
		}
		$out['g'][ $gi ] = array( 'k' => $k, 'm' => $members );
		$gi++;
	}
	set_transient( DIRS_CLUB_TKEY, $out, 12 * HOUR_IN_SECONDS );
	return $out;
}

function dirs_club_flush() {
	delete_transient( DIRS_CLUB_TKEY );
	delete_transient( 'dirs_club_sidx_v1' ); // 1.5.47 club search index
	delete_transient( 'dirs_sidx_sig' );
}
foreach ( array( 'save_post_gd_place', 'deleted_post', 'trashed_post', 'untrashed_post', 'transition_post_status', 'geodir_post_saved' ) as $dirs_h ) {
	add_action( $dirs_h, 'dirs_club_flush' );
}
unset( $dirs_h );

/** Other listings in this listing's group, nearest first: array of [name, url, miles]. */
function dirs_club_others( $r ) {
	$id = (int) ( $r['post_id'] ?? 0 );
	$r['website'] = $r['website'] ?? dirs_v( $r, 'website' );
	if ( ! $id || ! dirs_club_eligible( $r ) ) {
		return array();
	}
	$c = dirs_club_groups();
	if ( ! isset( $c['by'][ $id ] ) ) {
		return array();
	}
	$lat = (float) $r['latitude'];
	$lng = (float) $r['longitude'];
	$o   = array();
	foreach ( $c['g'][ $c['by'][ $id ] ]['m'] as $oid => $m ) {
		if ( $oid === $id ) {
			continue;
		}
		$dl  = deg2rad( $m[1] - $lat );
		$dn  = deg2rad( $m[2] - $lng );
		$a   = sin( $dl / 2 ) ** 2 + cos( deg2rad( $lat ) ) * cos( deg2rad( $m[1] ) ) * sin( $dn / 2 ) ** 2;
		$o[] = array( $m[0], $m[3], 3958.8 * 2 * atan2( sqrt( $a ), sqrt( 1 - $a ) ) );
	}
	usort( $o, function ( $x, $y ) {
		return $x[2] <=> $y[2];
	} );
	return $o;
}

/** The compact line; '' when the group has no other published listing on the site. */
function dirs_club_also_html( $r ) {
	$o = dirs_club_others( $r );
	if ( ! $o ) {
		return '';
	}
	$more = count( $o ) > 6 ? count( $o ) - 5 : 0;
	$show = $more ? array_slice( $o, 0, 5 ) : $o;
	$l    = array();
	foreach ( $show as $x ) {
		$l[] = '<a href="' . esc_url( $x[1] ) . '">' . esc_html( $x[0] ) . '</a>';
	}
	// Names can contain commas and "and", so a dot separates them.
	$sep = '<span class="ds-also-sep" aria-hidden="true"> · </span><span class="ds-sr">, </span>';
	// 1.5.45 (REVIEW-1544 NICE-6): "and N more" links to the club hub when there is one.
	$hub  = $more ? dirs_club_hub_url( dirs_club_name( $r ) ) : '';
	$hub  = ( $hub && isset( dirs_club_hub_index()[ dirs_club_slug_from_name( dirs_club_name( $r ) ) ] ) ) ? $hub : '';
	$txt  = implode( $sep, $l ) . ( $more ? ' <span class="ds-also-more">' . ( $hub ? '<a href="' . esc_url( $hub ) . '">and ' . $more . ' more</a>' : 'and ' . $more . ' more' ) . '</span>' : '' );
	// "on this membership" only where the group's official site says one membership covers all its listings.
	$lab  = dirs_club_membership_confirmed( dirs_club_name( $r ) ) ? 'Also on this membership:' : 'Also run by this ' . dirs_club_noun() . ':';
	$html = '<p class="ds-also">' . dirs_icon( 'user' ) . '<span><b>' . $lab . '</b> ' . $txt . '</span></p>';
	return apply_filters( 'dirs_club_also_after', $html, $r );
}

/**
 * True only when the group's official site was read and states directly that one
 * membership covers all its listings (option dirs_club_membership_confirmed: hub slug => source). Never derived from text.
 */
function dirs_club_membership_confirmed( $club_or_slug ) {
	$slug = (string) $club_or_slug;
	if ( ! preg_match( '/^[a-z0-9-]+$/', $slug ) ) {
		$slug = dirs_club_slug_from_name( $slug );
	}
	$c = (array) get_option( 'dirs_club_membership_confirmed', array() );
	return '' !== $slug && isset( $c[ $slug ] );
}

/* ========== Group hub pages (/{places.group_path}/{slug}/) ==========
 * Light hubs for groups with 2+ published listings. Slug is from the group name; grouping reuses dirs_club_groups().
 */

function dirs_club_slug_from_name( $name ) {
	return sanitize_title( dirs_club_norm( $name ) );
}

/** Map slug => group index for hubs (2+ waters). */
function dirs_club_hub_index() {
	static $idx = null;
	if ( null !== $idx ) {
		return $idx;
	}
	$idx = array();
	$c   = dirs_club_groups();
	foreach ( $c['g'] as $gi => $g ) {
		$parts = explode( '|', $g['k'], 2 );
		$name  = $parts[1] ?? '';
		if ( '' === $name || count( $g['m'] ) < 2 ) {
			continue;
		}
		// Prefer display name from first member's club_or_owner.
		$slug = dirs_club_slug_from_name( $name );
		if ( ! $slug ) {
			continue;
		}
		$idx[ $slug ] = $gi;
	}
	return $idx;
}

function dirs_club_hub_url( $club_or_owner ) {
	$slug = dirs_club_slug_from_name( $club_or_owner );
	return $slug ? home_url( user_trailingslashit( dirs_club_path() . '/' . $slug ) ) : '';
}

add_action( 'init', function () {
	add_rewrite_rule( '^' . preg_quote( dirs_club_path(), '/' ) . '/([^/]+)/?$', 'index.php?dirs_club=$matches[1]', 'top' );
}, 20 );

add_filter( 'query_vars', function ( $vars ) {
	$vars[] = 'dirs_club';
	return $vars;
} );

add_action( 'template_redirect', function () {
	$slug = get_query_var( 'dirs_club' );
	if ( ! $slug ) {
		return;
	}
	$idx = dirs_club_hub_index();
	if ( ! isset( $idx[ $slug ] ) ) {
		global $wp_query;
		$wp_query->set_404();
		status_header( 404 );
		nocache_headers();
		include get_query_template( '404' );
		exit;
	}
	status_header( 200 );
	nocache_headers();
	$gi = $idx[ $slug ];
	$html = dirs_render_club_hub( $gi, $slug );
	// FSE chrome: header + footer blocks.
	$out  = do_blocks( '<!-- wp:template-part {"slug":"header","tagName":"header","className":"site-header ds-site-header"} /-->' );
	$out .= '<main class="wp-block-group ds-main" id="main">' . $html . '</main>';
	$out .= do_blocks( '<!-- wp:dirs/site-footer /-->' );
	echo '<!DOCTYPE html><html ' . get_language_attributes() . '><head><meta charset="' . esc_attr( get_bloginfo( 'charset' ) ) . '">';
	echo '<meta name="viewport" content="width=device-width, initial-scale=1">';
	echo '<title>' . esc_html( wp_get_document_title() ) . '</title>';
	wp_head();
	echo '</head><body class="' . esc_attr( implode( ' ', get_body_class( 'ds-listing-body ds-club-hub' ) ) ) . '">';
	wp_body_open();
	echo $out;
	wp_footer();
	echo '</body></html>';
	exit;
}, 5 );

add_action( 'wp', function () {
	if ( ! get_query_var( 'dirs_club' ) ) {
		return;
	}
	add_filter( 'pre_get_document_title', function () {
		$slug = get_query_var( 'dirs_club' );
		$idx  = dirs_club_hub_index();
		if ( ! isset( $idx[ $slug ] ) ) {
			return dirs_ucfirst( dirs_club_noun() ) . ' not found';
		}
		$c    = dirs_club_groups();
		$name = dirs_club_hub_display_name( $idx[ $slug ] );
		return dirs_club_hub_title( $name );
	}, 2000 );
	remove_action( 'wp_head', 'blockstrap_default_meta_description' );
	add_action( 'wp_head', function () {
		$slug = get_query_var( 'dirs_club' );
		$idx  = dirs_club_hub_index();
		if ( ! isset( $idx[ $slug ] ) ) {
			return;
		}
		$c     = dirs_club_groups();
		$gi    = $idx[ $slug ];
		$n     = count( $c['g'][ $gi ]['m'] );
		$name  = dirs_club_hub_display_name( $gi );
		$desc  = sprintf( '%s listed for %s.', dirs_count_noun( $n ), $name ) . ( dirs_club_membership_confirmed( $slug ) ? ' One membership covers all of them.' : '' );
		printf( '<meta name="description" content="%s">' . "\n", esc_attr( $desc ) );
		printf( '<link rel="canonical" href="%s">' . "\n", esc_url( home_url( user_trailingslashit( dirs_club_path() . '/' . $slug ) ) ) );
		$items = array();
		$pos   = 0;
		$ids   = array_map( 'intval', array_keys( $c['g'][ $gi ]['m'] ) );
		$named = array();
		foreach ( $ids as $vid ) {
			$named[ $vid ] = html_entity_decode( get_the_title( $vid ), ENT_QUOTES );
		}
		asort( $named, SORT_NATURAL | SORT_FLAG_CASE );
		foreach ( $named as $vid => $vt ) {
			$items[] = array( '@type' => 'ListItem', 'position' => ++$pos, 'url' => get_permalink( $vid ), 'name' => $vt );
		}
		$hub = home_url( user_trailingslashit( dirs_club_path() . '/' . $slug ) );
		echo '<script type="application/ld+json">' . wp_json_encode( array( '@context' => 'https://schema.org', '@type' => 'ItemList', 'name' => dirs_n( 'Many' ) . ' run by ' . $name, 'url' => $hub, 'numberOfItems' => $n, 'itemListElement' => $items ), DIRS_JSON_SCRIPT ) . "</script>\n";
		echo '<script type="application/ld+json">' . wp_json_encode( array( '@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => array(
			array( '@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => home_url( '/' ) ),
			array( '@type' => 'ListItem', 'position' => 2, 'name' => dirs_crumb_root(), 'item' => dirs_crumb_root_url() ),
			array( '@type' => 'ListItem', 'position' => 3, 'name' => $name ),
		) ), DIRS_JSON_SCRIPT ) . "</script>\n";
	}, 3 );
	add_action( 'wp_enqueue_scripts', function () {
		dirs_enqueue_js( 'dirs-listings', 'assets/js/listings.js', array( 'dirs' ) );
	}, 30 );
} );

/**
 * Group hub <title>, kept to 70 characters where possible:
 * full name + "| Club courses", then the short name (bracketed part dropped), then without the middle part.
 */
function dirs_club_hub_title( $name ) {
	$site  = dirs_site_name();
	$name  = trim( (string) $name );
	$short = trim( (string) preg_replace( '/\s*\([^)]*\)\s*/', ' ', $name ) );
	$short = '' !== $short ? $short : $name;
	$mid   = dirs_ucfirst( dirs_club_noun() ) . ' ' . dirs_n( 'many' );
	$cands = array(
		$name . ' | ' . $mid . ' | ' . $site,
		$short . ' | ' . $mid . ' | ' . $site,
		$name . ' | ' . $site,
		$short . ' | ' . $site,
	);
	foreach ( $cands as $t ) {
		if ( mb_strlen( html_entity_decode( $t, ENT_QUOTES ) ) <= 70 ) {
			return $t;
		}
	}
	$room = max( 20, 70 - mb_strlen( ' | ' . $site ) - 1 );
	return rtrim( mb_substr( $short, 0, $room ) ) . '… | ' . $site;
}

function dirs_club_hub_display_name( $gi ) {
	$c = dirs_club_groups();
	$m = $c['g'][ $gi ]['m'] ?? array();
	if ( ! $m ) {
		return dirs_ucfirst( dirs_club_noun() );
	}
	$id = (int) array_key_first( $m );
	$r  = (array) geodir_get_post_info( $id );
	$n  = dirs_club_name( $r );
	return '' !== $n ? $n : dirs_ucfirst( dirs_club_noun() );
}

function dirs_render_club_hub( $gi, $slug ) {
	global $wpdb;
	$c     = dirs_club_groups();
	$g     = $c['g'][ $gi ];
	$ids   = array_map( 'intval', array_keys( $g['m'] ) );
	$name  = dirs_club_hub_display_name( $gi );
	$total = count( $ids );
	$t     = dirs_table();
	$rows  = array();
	if ( $ids ) {
		$res = $wpdb->get_results( 'SELECT d.*, p.post_title, p.post_content FROM ' . $t . " d JOIN {$wpdb->posts} p ON p.ID = d.post_id WHERE d.post_id IN (" . implode( ',', $ids ) . ') ORDER BY p.post_title ASC', ARRAY_A );
		foreach ( $res as $r ) {
			$rows[ (int) $r['post_id'] ] = $r;
		}
	}
	$card_ctx = array( 'f' => array(), 'loc' => false, 'lat' => null, 'lon' => null, 'dist' => 0 );
	$cards    = '';
	$pnum     = array();
	$n        = 0;
	$ordered  = array();
	foreach ( $rows as $id => $r ) {
		$ordered[] = $id;
	}
	// Prefer title order already from SQL
	foreach ( $ordered as $id ) {
		$n++;
		$pnum[ $id ] = $n;
		$cards      .= dirs_result_card( $rows[ $id ], $n, $card_ctx );
	}
	$web = '';
	foreach ( $ordered as $oid ) {
		$wu = trim( (string) dirs_v( $rows[ $oid ], 'website' ) );
		if ( '' === $web && '' !== $wu && dirs_url_ok( $wu ) ) {
			$web = $wu;
		}
	}
	$cta_url     = $web;
	$cta_lab     = 'Official ' . dirs_club_noun() . ' website';
	$intro_cover = dirs_club_membership_confirmed( $slug ) ? 'One ' . $name . ' membership covers all of them.' : '';
	$bc = array(
		'<a href="' . esc_url( home_url( '/' ) ) . '">Home</a>',
		'<a href="' . esc_url( dirs_crumb_root_url() ) . '">' . esc_html( dirs_crumb_root() ) . '</a>',
		'<span aria-current="page">' . esc_html( $name ) . '</span>',
	);
	$mapdata = array(
		'ids'    => $ordered,
		'page'   => (object) $pnum,
		'center' => null,
		'radius' => null,
		'q'      => '', // set below: points fetched by exact venue ids (cross-county)
	);
	$mapdata['q'] = 'ids=' . implode( ',', $ordered );
	$mapdata['hub'] = 1;

	ob_start();
	?>
<div class="ds ds-list-page ds-club-page">
	<div class="ds-wrap">
		<nav class="ds-crumb" aria-label="Breadcrumb"><?php echo implode( ' <span aria-hidden="true">›</span> ', $bc ); // phpcs:ignore ?></nav>
		<div class="ds-ttl"><span class="ds-ttl-ic" aria-hidden="true"><?php echo dirs_icon( 'user' ); ?></span><h1><?php echo esc_html( $name ); ?></h1></div>
		<p class="ds-intro">We list <b><?php echo esc_html( dirs_venues( $total ) ); ?></b> for this <?php echo esc_html( dirs_club_noun() ); ?>. <?php echo esc_html( $intro_cover ); ?></p>
		<?php if ( $cta_url ) : ?>
		<p class="ds-club-off"><a class="ds-btn ds-btn-join" href="<?php echo esc_url( $cta_url ); ?>" rel="noopener" target="_blank"><?php echo dirs_icon( 'user' ); ?><?php echo esc_html( $cta_lab ); ?><span class="ds-sr"> (opens in a new tab)</span></a></p>
		<?php endif; ?>
		<p class="ds-count" id="ds-club-count"><b><?php echo esc_html( dirs_venues( $total ) ); ?></b></p>
<?php if ( ! function_exists( 'dirs_maps_on' ) || dirs_maps_on() ) : ?>
				<p class="ds-skipmap"><a href="#ds-club-list">Skip map · list</a></p>
		<aside class="ds-loc-mapwrap" aria-label="Map">
			<p class="ds-loc-mapcap">Map of <?php echo esc_html( dirs_n( 'many' ) ); ?> run by <?php echo esc_html( $name ); ?></p>
			<button type="button" class="ds-keyb" aria-expanded="false" aria-controls="ds-key">Key</button>
			<div class="ds-key" id="ds-key" hidden><span><i class="k1"></i><?php echo esc_html( dirs_n( 'Many' ) ); ?> (numbered as in the list)</span></div>
			<div class="ds-lmap ds-loc-map" data-ds-lmap>
				<p class="ds-map-ph"><span class="ds-map-js">Loading the map…</span><span class="ds-map-nojs">The map needs JavaScript.</span></p>
			</div>
		</aside>

		<?php endif; ?>
		<div id="ds-club-list" class="ds-loc-list" tabindex="-1">
			<h2><?php echo esc_html( dirs_n( 'Many' ) ); ?> (<?php echo esc_html( number_format_i18n( $total ) ); ?>)</h2>
			<?php if ( $cards ) : ?>
			<ol class="ds-list" aria-labelledby="ds-club-count"><?php echo $cards; // phpcs:ignore ?></ol>
			<?php endif; ?>
		</div>
	</div>
	<?php if ( ! function_exists( 'dirs_maps_on' ) || dirs_maps_on() ) : ?>
	<script type="application/json" id="ds-mapdata"><?php echo dirs_json_script( $mapdata ); ?></script>
	<?php endif; ?>
</div>
	<?php
	return ob_get_clean();
}

/** Link to the group hub from the "Also run by" line when a hub exists. */
add_filter( 'dirs_club_also_after', function ( $html, $r ) {
	$url = dirs_club_hub_url( dirs_club_name( $r ) );
	if ( ! $url || count( dirs_club_others( $r ) ) < 1 ) {
		return $html;
	}
	return $html . ' <a class="ds-club-hub-link" href="' . esc_url( $url ) . '">All ' . esc_html( dirs_n( 'many' ) ) . ' for this ' . esc_html( dirs_club_noun() ) . '</a>';
}, 10, 2 );


/** Old listing slug → new slug redirects (option dirs_slug_redirects: old slug => post id, slug or "club:{hub slug}"). */
add_action( 'template_redirect', function () {
	if ( is_admin() ) {
		return;
	}
	// GeoDirectory's location rule ^{slug}/([^/]*)/?$ (post_type=gd_place&country=…) matches any unknown
	// /golf/{slug}/ first, so WordPress never gets a `name` query var and core wp_old_slug_redirect() never runs.
	// Handle both the explicit map and _wp_old_slug here, always resolving to the post's *current* slug (one hop).
	$path = trim( (string) wp_parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH ), '/' );
	$pref = dirs_places_path() . '/';
	if ( 0 !== strpos( $path, $pref ) ) {
		return;
	}
	$slug = sanitize_title( trim( explode( '/', substr( $path, strlen( $pref ) ) )[0] ) );
	$to   = dirs_current_venue_url( $slug );
	if ( $to && untrailingslashit( $to ) !== untrailingslashit( home_url( $path ) ) ) {
		wp_safe_redirect( $to, 301 );
		exit;
	}
}, 1 );

/** Current permalink (or club hub URL) for a venue slug that has been renamed, or ''. */
function dirs_current_venue_url( $slug ) {
	$slug = sanitize_title( (string) $slug );
	if ( '' === $slug ) {
		return '';
	}
	$map = (array) get_option( 'dirs_slug_redirects', array() );
	$pid = 0;
	if ( isset( $map[ $slug ] ) && 0 === strpos( (string) $map[ $slug ], 'club:' ) ) {
		$hs = substr( (string) $map[ $slug ], 5 );
		if ( isset( dirs_club_hub_index()[ $hs ] ) ) {
			return home_url( user_trailingslashit( dirs_club_path() . '/' . $hs ) );
		}
		unset( $map[ $slug ] );
	}
	if ( isset( $map[ $slug ] ) ) {
		$tgt = $map[ $slug ];
		$pid = is_numeric( $tgt ) ? (int) $tgt : 0;
		if ( ! $pid ) {
			$po  = get_page_by_path( (string) $tgt, OBJECT, 'gd_place' );
			$pid = $po ? (int) $po->ID : 0;
		}
	} elseif ( ! get_page_by_path( $slug, OBJECT, 'gd_place' ) ) {
		$pid = dirs_old_slug_post( $slug );
	}
	if ( $pid && 'publish' === get_post_status( $pid ) ) {
		$cur = get_post_field( 'post_name', $pid );
		if ( $cur && $cur !== $slug ) {
			return get_permalink( $pid );
		}
	}
	return '';
}

/** Published gd_place whose _wp_old_slug matches (latest first), or 0. 1.5.42 */
function dirs_old_slug_post( $slug ) {
	global $wpdb;
	static $memo = array();
	if ( ! isset( $memo[ $slug ] ) ) {
		$memo[ $slug ] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT m.post_id FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = '_wp_old_slug' AND m.meta_value = %s AND p.post_type = 'gd_place' AND p.post_status = 'publish' ORDER BY m.meta_id DESC LIMIT 1", $slug ) );
	}
	return $memo[ $slug ];
}
