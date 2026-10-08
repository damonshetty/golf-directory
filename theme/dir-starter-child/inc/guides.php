<?php
/**
 * 0.3.2 guide pages ("best of" lists) at /guides/{slug}/, built ONLY from verified listings (Damon's visitor-growth plan,
 * 8 Oct 2026). No guide content ships: config 'guides.items' is empty until real data is imported.
 *
 * A guide (config guides.items, slug => definition; plus option dirs_guides_extra for tests / previews):
 *   title  H1 and <title> ("Links courses in Scotland")
 *   args   the site's own filters (?type=links&nation=scotland as array( 'type' => 'links', 'nation' => 'scotland' ))
 *   near   optional array( lat, lon, miles, 'Leeds' ): only listings within that distance ("near Leeds")
 *   sort   'az' (default) | 'price' (cheapest headline green fee / kind price) | 'fact' (cheapest value of 'fact')
 *   fact   optional price field shown on each card and used by sort 'fact' ('green_fee_twilight'), with its date
 *   intro  optional extra sentence (plain text, facts only)
 *   min    optional override of guides.min
 * A listing qualifies only when it matches the filters, is open, has a recorded official-source check (last_checked +
 * source_type) and, for a 'fact' guide, has that price with the date it was read (prices_checked).
 * Fewer than 'min' qualifying listings => the guide does not exist (404, not linked, not in the sitemap).
 */
defined( 'ABSPATH' ) || exit;

function dirs_guides_path() {
	return trim( (string) dirs_cfg( 'guides.path', 'guides' ), '/' );
}
/** slug => definition (config + option dirs_guides_extra). */
function dirs_guides_all() {
	$g = (array) dirs_cfg( 'guides.items', array() );
	$x = get_option( 'dirs_guides_extra', array() );
	return is_array( $x ) ? array_merge( $g, $x ) : $g;
}
function dirs_guide_url( $slug ) {
	return home_url( user_trailingslashit( dirs_guides_path() . '/' . $slug ) );
}

/** Qualifying rows for a guide (sorted, limited), each with 'mi' when the guide is "near" a place. */
function dirs_guide_rows( $def ) {
	global $wpdb;
	$t    = 'd';
	$f    = dirs_parse_filters( (array) ( $def['args'] ?? array() ) );
	$lc   = dirs_field( 'last_checked' );
	$st   = dirs_col( 'source_type' ) ? 'source_type' : '';
	if ( ! dirs_col( $lc ) || '' === $st ) {
		return array();
	}
	$where = " AND {$t}.{$lc} REGEXP '^[0-9]{4}-[0-9]{2}-[0-9]{2}' AND {$t}.{$st} IN ('official_site','official_pdf','official_body','owner')";
	$where .= dirs_filter_sql( $f, $t ) . dirs_open_sql( $t );
	$fact = (string) ( $def['fact'] ?? '' );
	$max  = (float) dirs_cfg( 'prices.max_sane', 100000 );
	if ( '' !== $fact ) {
		if ( ! dirs_col( $fact ) ) {
			return array();
		}
		$pc     = dirs_field( 'prices_checked' );
		$where .= " AND {$t}.{$fact} REGEXP '^[0-9]+([.][0-9]+)?$' AND {$t}.{$fact} > 0 AND {$t}.{$fact} <= {$max}";
		$where .= dirs_col( $pc ) ? " AND {$t}.{$pc} REGEXP '^[0-9]{4}-[0-9]{2}-[0-9]{2}$'" : ' AND 0';
	}
	$sel  = "{$t}.*, p.post_title, p.post_content, p.post_modified";
	$near = isset( $def['near'] ) && is_array( $def['near'] ) && count( $def['near'] ) >= 3 ? $def['near'] : null;
	if ( $near ) {
		$sel   .= $wpdb->prepare( ", ( 3958.8 * 2 * ASIN( SQRT( POWER( SIN( RADIANS( {$t}.latitude - %f ) / 2 ), 2 ) + COS( RADIANS( %f ) ) * COS( RADIANS( {$t}.latitude ) ) * POWER( SIN( RADIANS( {$t}.longitude - %f ) / 2 ), 2 ) ) ) ) AS mi", (float) $near[0], (float) $near[0], (float) $near[1] );
		$where .= " AND {$t}.latitude <> ''";
	}
	$sort = (string) ( $def['sort'] ?? 'az' );
	if ( 'fact' === $sort && '' !== $fact ) {
		$order = "{$t}.{$fact} + 0 ASC, p.post_title ASC";
	} elseif ( 'price' === $sort ) {
		$kinds = isset( $f['kind'] ) ? (array) $f['kind'] : array();
		$min   = dirs_price_min_sql( $t, $kinds );
		$order = "({$min} >= 999999) ASC, {$min} ASC, p.post_title ASC"; // priced first, then the rest A-Z
	} else {
		$order = 'p.post_title ASC';
	}
	$sql  = "SELECT {$sel} FROM " . dirs_table() . " {$t} JOIN {$wpdb->posts} p ON p.ID = {$t}.post_id WHERE {$t}.post_status = 'publish' AND p.post_status = 'publish' AND p.post_type = 'gd_place'{$where}";
	$rows = (array) $wpdb->get_results( $sql . " ORDER BY {$order}", ARRAY_A ); // phpcs:ignore -- built from config + prepared parts
	if ( $near ) {
		$rows = array_values( array_filter( $rows, function ( $r ) use ( $near ) { return (float) $r['mi'] <= (float) $near[2]; } ) );
	}
	return array_slice( $rows, 0, max( 1, (int) ( $def['limit'] ?? 20 ) ) );
}

/** Live guide (enough verified qualifying listings) => array( def, rows ), else null. Cached per request. */
function dirs_guide_live( $slug ) {
	static $c = array();
	if ( array_key_exists( $slug, $c ) ) {
		return $c[ $slug ];
	}
	$all = dirs_guides_all();
	$c[ $slug ] = null;
	if ( ! isset( $all[ $slug ] ) || empty( $all[ $slug ]['title'] ) ) {
		return null;
	}
	$def  = $all[ $slug ];
	$rows = dirs_guide_rows( $def );
	if ( count( $rows ) < max( 1, (int) ( $def['min'] ?? dirs_cfg( 'guides.min', 5 ) ) ) ) {
		return null;
	}
	$c[ $slug ] = array( $def, $rows );
	return $c[ $slug ];
}
/** Slugs of guides that are live now (sitemap). */
function dirs_guides_live_slugs() {
	return array_values( array_filter( array_keys( dirs_guides_all() ), 'dirs_guide_live' ) );
}

/** "Listed in order of the cheapest twilight green fee." etc. */
function dirs_guide_basis( $def ) {
	$fact = (string) ( $def['fact'] ?? '' );
	$sort = (string) ( $def['sort'] ?? 'az' );
	if ( 'fact' === $sort && '' !== $fact ) {
		$lab = strtolower( dirs_price_label( $fact ) ?: str_replace( '_', ' ', $fact ) );
		return 'Listed from the cheapest ' . $lab . ( preg_match( '/fee|price/', $lab ) ? '' : ' green fee' ) . ' up.';
	}
	if ( 'price' === $sort ) {
		return 'Listed from the cheapest published price up; listings without a published price come last.';
	}
	return 'Listed A to Z.';
}
function dirs_guide_intro( $def, $rows ) {
	$latest = '';
	foreach ( $rows as $r ) {
		$d = substr( (string) dirs_v( $r, 'last_checked' ), 0, 10 );
		$latest = $d > $latest ? $d : $latest;
	}
	$n = count( $rows );
	$s = $n . ' ' . ( 1 === $n ? 'listing that matches' : 'listings that match' ) . ', each checked on the venue’s own website' . ( $latest ? ' (most recently on ' . wp_date( 'j F Y', strtotime( $latest . ' 12:00:00' ) ) . ')' : '' ) . '. ' . dirs_guide_basis( $def );
	return trim( ( ! empty( $def['intro'] ) ? wp_strip_all_tags( (string) $def['intro'] ) . ' ' : '' ) . $s );
}

add_filter( 'query_vars', function ( $v ) {
	$v[] = 'dirs_guide';
	return $v;
} );
add_action( 'parse_request', function ( $wp ) {
	if ( preg_match( '#^' . preg_quote( dirs_guides_path(), '#' ) . '/([a-z0-9-]+)/?$#', (string) $wp->request, $m ) ) {
		$wp->query_vars = array( 'dirs_guide' => $m[1] );
	}
}, 5 );

add_action( 'template_redirect', function () {
	$slug = (string) get_query_var( 'dirs_guide' );
	if ( '' === $slug ) {
		return;
	}
	$g = dirs_guide_live( $slug );
	if ( ! $g ) {
		global $wp_query;
		$wp_query->set_404();
		status_header( 404 );
		nocache_headers();
		include get_query_template( '404' );
		exit;
	}
	list( $def, $rows ) = $g;
	$title = (string) $def['title'];
	$intro = dirs_guide_intro( $def, $rows );
	$url   = dirs_guide_url( $slug );
	add_filter( 'pre_get_document_title', function () use ( $title ) { return $title . ' | ' . dirs_site_name(); }, 2000 );
	remove_action( 'wp_head', 'blockstrap_default_meta_description' );
	remove_action( 'wp_head', 'rel_canonical' );
	add_action( 'wp_head', function () use ( $title, $intro, $url, $rows ) {
		printf( '<meta name="description" content="%s">' . "\n", esc_attr( wp_html_excerpt( $intro, 230, '…' ) ) );
		printf( '<link rel="canonical" href="%s">' . "\n", esc_url( $url ) );
		$items = array();
		foreach ( $rows as $i => $r ) {
			$items[] = array( '@type' => 'ListItem', 'position' => $i + 1, 'url' => get_permalink( $r['post_id'] ), 'name' => html_entity_decode( (string) $r['post_title'], ENT_QUOTES ) );
		}
		$ld = array( '@context' => 'https://schema.org', '@graph' => array(
			array( '@type' => 'ItemList', 'name' => $title, 'url' => $url, 'numberOfItems' => count( $items ), 'itemListElement' => $items ),
			array( '@type' => 'BreadcrumbList', 'itemListElement' => array(
				array( '@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => home_url( '/' ) ),
				array( '@type' => 'ListItem', 'position' => 2, 'name' => $title ),
			) ),
		) );
		echo '<script type="application/ld+json">' . wp_json_encode( $ld, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG ) . "</script>\n";
	}, 3 );
	add_action( 'wp_enqueue_scripts', function () {
		dirs_enqueue_js( 'dirs-listings', 'assets/js/listings.js', array( 'dirs' ) );
	}, 30 );

	$near = isset( $def['near'] ) && is_array( $def['near'] ) && count( $def['near'] ) >= 3 ? $def['near'] : null;
	$ctx  = array( 'f' => dirs_parse_filters( (array) ( $def['args'] ?? array() ) ), 'loc' => (bool) $near, 'lat' => $near ? (float) $near[0] : null, 'lon' => $near ? (float) $near[1] : null, 'dist' => $near ? (float) $near[2] : 0 );
	$fact = (string) ( $def['fact'] ?? '' );
	$li   = '';
	foreach ( $rows as $i => $r ) {
		$card = dirs_result_card( $r, $i + 1, $ctx );
		if ( '' !== $fact ) {
			$fx   = '<p class="ds-gfact"><b>' . esc_html( dirs_price_label( $fact ) ?: $fact ) . ':</b> ' . esc_html( (string) dirs_money( $r[ $fact ] ) ) . ' <small>(' . esc_html( implode( ', ', array_filter( array( dirs_v( $r, 'price_season' ), 'checked ' . wp_date( 'j M Y', strtotime( dirs_v( $r, 'prices_checked' ) . ' 12:00:00' ) ) ) ) ) ) . ')</small></p>';
			$card = preg_replace( '#</li>$#', $fx . '</li>', $card );
		}
		$li .= $card;
	}
	$html  = '<div class="ds ds-list-page ds-guide"><div class="ds-wrap">';
	$html .= '<nav class="ds-crumb" aria-label="Breadcrumb"><a href="' . esc_url( home_url( '/' ) ) . '">Home</a> <span aria-hidden="true">›</span> <span aria-current="page">' . esc_html( $title ) . '</span></nav>';
	$html .= '<div class="ds-ttl"><h1>' . esc_html( $title ) . '</h1></div><p class="ds-intro">' . esc_html( $intro ) . '</p>';
	$html .= '<p class="ds-count" id="ds-count"><b>' . esc_html( count( $rows ) ) . '</b> in this guide</p>';
	$html .= '<ol class="ds-list">' . $li . '</ol>';
	$html .= '<p class="ds-meta">' . esc_html( 'How this guide is made: only listings whose details we have checked on the venue’s own website are included, and only facts the venue publishes. Nothing here is paid for. Prices change, so check with the venue before you travel.' ) . '</p>';
	$html .= '</div></div>';

	status_header( 200 );
	nocache_headers();
	$out  = do_blocks( '<!-- wp:template-part {"slug":"header","tagName":"header","className":"site-header ds-site-header"} /-->' );
	$out .= '<main class="wp-block-group ds-main" id="main">' . $html . '</main>';
	$out .= do_blocks( '<!-- wp:dirs/site-footer /-->' );
	echo '<!DOCTYPE html><html ' . get_language_attributes() . '><head><meta charset="' . esc_attr( get_bloginfo( 'charset' ) ) . '">'; // phpcs:ignore
	echo '<meta name="viewport" content="width=device-width, initial-scale=1">';
	echo '<title>' . esc_html( wp_get_document_title() ) . '</title>';
	wp_head();
	echo '</head><body class="' . esc_attr( implode( ' ', get_body_class( 'ds-listing-body ds-guide-page' ) ) ) . '">';
	wp_body_open();
	echo $out; // phpcs:ignore
	wp_footer();
	echo '</body></html>';
	exit;
}, 5 );
