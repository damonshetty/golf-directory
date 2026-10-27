<?php
/** Homepage title, meta description and WebSite + SearchAction JSON-LD. */
defined( 'ABSPATH' ) || exit;

/** Home meta description: config copy.home_description (%s = number of published listings). */
function dirs_home_description() {
	$d = dirs_home_data();
	return sprintf( (string) dirs_cfg( 'copy.home_description', '%s listings.' ), number_format_i18n( $d['total'] ) );
}

add_filter( 'pre_get_document_title', function ( $t ) {
	// 0.3.25: home title from seo.home_title (no repeated keywords, under 60 characters); tagline stays for the hero.
	return is_front_page() ? sprintf( (string) dirs_cfg( 'seo.home_title', '%s – ' . dirs_cfg( 'site.tagline', '' ) ), dirs_site_name() ) : $t;
}, 99 );

/*
 * Noindex until owner review: a listing is noindex, follow (and left out of the sitemap) until the owner has reviewed it
 * and ticked "Owner reviewed" (post meta _dirs_owner_reviewed = 1, box on the listing edit screen). Turn off with
 * seo.noindex_unreviewed => false only when every listing has been reviewed.
 */
function dirs_owner_reviewed( $id ) {
	return ! dirs_cfg( 'seo.noindex_unreviewed', true ) || '1' === (string) get_post_meta( (int) $id, '_dirs_owner_reviewed', true );
}
add_filter( 'wp_robots', function ( $r ) {
	if ( is_singular( dirs_cfg( 'site.post_type', 'gd_place' ) ) && ! dirs_owner_reviewed( get_queried_object_id() ) ) {
		$r['noindex'] = true;
		if ( empty( $r['nofollow'] ) ) {
			$r['follow'] = true;
		}
	}
	return $r;
}, 30 );
add_filter( 'wp_sitemaps_posts_query_args', function ( $args, $post_type ) {
	if ( dirs_cfg( 'site.post_type', 'gd_place' ) === $post_type && dirs_cfg( 'seo.noindex_unreviewed', true ) ) {
		$args['meta_query'] = array( array( 'key' => '_dirs_owner_reviewed', 'value' => '1' ) ); // phpcs:ignore
	}
	return $args;
}, 10, 2 );
add_action( 'add_meta_boxes', function () {
	add_meta_box( 'dirs-owner-review', 'Owner review', function ( $post ) {
		wp_nonce_field( 'dirs_owner_review', 'dirs_owner_review_nonce' );
		printf( '<label><input type="checkbox" name="dirs_owner_reviewed" value="1"%s> Owner reviewed (allow search engines to index this listing)</label>', checked( '1', (string) get_post_meta( $post->ID, '_dirs_owner_reviewed', true ), false ) );
	}, dirs_cfg( 'site.post_type', 'gd_place' ), 'side', 'high' );
} );
add_action( 'save_post', function ( $id ) {
	if ( ! isset( $_POST['dirs_owner_review_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['dirs_owner_review_nonce'] ) ), 'dirs_owner_review' ) || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	if ( ! empty( $_POST['dirs_owner_reviewed'] ) ) {
		update_post_meta( $id, '_dirs_owner_reviewed', '1' );
	} else {
		delete_post_meta( $id, '_dirs_owner_reviewed' );
	}
} );

/*
 * A title set through pre_get_document_title skips core's escaping, so listing /
 * location titles printed a raw "&" while group hubs printed "&amp;". Escape every one the same way, once.
 */
add_filter( 'pre_get_document_title', function ( $t ) {
	return '' === (string) $t ? $t : esc_html( html_entity_decode( (string) $t, ENT_QUOTES, 'UTF-8' ) );
}, PHP_INT_MAX );

add_action( 'wp_head', function () {
	if ( ! is_front_page() ) {
		return;
	}
	printf( '<meta name="description" content="%s">' . "\n", esc_attr( dirs_home_description() ) );
	$ld = array(
		'@context'        => 'https://schema.org',
		'@type'           => 'WebSite',
		'name'            => dirs_site_name(),
		'url'             => home_url( '/' ),
		'description'     => dirs_home_description(),
		'potentialAction' => array(
			'@type'       => 'SearchAction',
			'target'      => array(
				'@type'       => 'EntryPoint',
				'urlTemplate' => add_query_arg( array( 'geodir_search' => '1', 'stype' => 'gd_place' ), dirs_search_url() ) . '&s={search_term_string}',
			),
			'query-input' => 'required name=search_term_string',
		),
	);
	echo '<script type="application/ld+json">' . wp_json_encode( $ld, DIRS_JSON_SCRIPT ) . "</script>\n";
}, 5 );

/* BlockStrap prints the (empty) site tagline as a meta description; on the homepage ours replaces it. */
add_action( 'wp', function () {
	if ( is_front_page() ) {
		remove_action( 'wp_head', 'blockstrap_default_meta_description' );
	}
} );

/* Plain pages (e.g. Terms and Conditions): use the page excerpt as the meta description instead of BlockStrap's empty tagline. */
add_action( 'wp', function () {
	if ( is_front_page() || ! is_page() ) {
		return;
	}
	$desc = trim( wp_strip_all_tags( (string) get_post_field( 'post_excerpt', get_queried_object_id() ) ) );
	if ( '' === $desc ) {
		return;
	}
	remove_action( 'wp_head', 'blockstrap_default_meta_description' );
	add_action( 'wp_head', function () use ( $desc ) {
		printf( '<meta name="description" content="%s">' . "\n", esc_attr( $desc ) );
	}, 5 );
} );

/*
 * 0.3.25 (Carp lessons) theme-level head rules, applied to whatever printed the tags (theme, GeoDirectory, BlockStrap):
 *  - <title> capped at seo.title_max (60): the " | Site" suffix goes first, then cut at a word.
 *  - meta description capped at seo.desc_max (150) at a word, with "…". Only the printed tag changes: no editor field
 *    (post excerpt, GeoDirectory/Yoast SEO boxes if added later) is ever rewritten.
 *  - og:title / og:description / og:url / og:type added when missing, and og:title always the page's own title (custom
 *    templates had shown the blog page's title on Everything Carp).
 *  - Self-canonical (path without query) when nothing printed one and the page is indexable; never on noindex pages.
 */
function dirs_seo_cut( $s, $max, $ell = '' ) {
	$s = trim( preg_replace( '/\s+/u', ' ', (string) $s ) );
	if ( mb_strlen( $s ) <= $max ) {
		return $s;
	}
	$c = mb_substr( $s, 0, $max - mb_strlen( $ell ) + 1 );
	$c = preg_replace( '/\s+\S*$/u', '', $c );
	return rtrim( $c, " ,;:–-|(" ) . $ell;
}
function dirs_seo_title_cap( $t ) {
	$max = (int) dirs_cfg( 'seo.title_max', 60 );
	$t   = trim( (string) $t );
	if ( ! empty( $GLOBALS['dirs_title_nocut'] ) ) {
		return $t; // 0.3.33: a venue title that is just an over-long name is never cut
	}
	if ( mb_strlen( $t ) > $max && false !== ( $p = mb_strrpos( $t, ' | ' ) ) ) {
		$t = mb_substr( $t, 0, $p );
	}
	return dirs_seo_cut( $t, $max );
}
function dirs_seo_head_fix( $h ) {
	$dec = function ( $x ) {
		return html_entity_decode( $x, ENT_QUOTES, 'UTF-8' );
	};
	$title  = '';
	$pgdesc = null;
	$h     = preg_replace_callback( '#<title>(.*?)</title>#s', function ( $m ) use ( &$title, $dec ) {
		$title = dirs_seo_title_cap( $dec( $m[1] ) );
		return '<title>' . esc_html( $title ) . '</title>';
	}, $h, 1 );
	if ( '' === $title ) { // a template printed its <title> outside wp_head
		$title = dirs_seo_title_cap( $dec( wp_get_document_title() ) );
	}
	// 0.3.40 (SEO audit): /page/N/ archive pages shared page 1's title and description (208 duplicate titles,
	// ~1,700 duplicate descriptions). Lead with "Page N" so each stays unique and the cap never cuts it off.
	$pgn = max( (int) get_query_var( 'paged' ), (int) ( $_GET['pg'] ?? 0 ) ); // phpcs:ignore
	if ( $pgn > 1 ) {
		$pgdesc = $pgn;
	}
	if ( $pgn > 1 && '' !== $title && ! preg_match( '/\bpage \d/i', $title ) ) {
		// same pattern the /places/ archive already used: "<title> (page N)", site name dropped to make room
		$base  = preg_replace( '/ (\||–) [^|–]*$/u', '', $title );
		$sfx   = ' (page ' . $pgn . ')';
		$cut   = dirs_seo_cut( $base, max( 20, 60 - strlen( $sfx ) ) );
		if ( $cut !== $base ) {
			$cut = preg_replace( '/:\s*[\d,]+(\s+\S+)?$/u', '', $cut ); // never end on a dangling "131" / "129 crazy"
		}
		$new   = $cut . $sfx;
		$h     = str_replace( '<title>' . esc_html( $title ) . '</title>', '<title>' . esc_html( $new ) . '</title>', $h );
		$title = $new;
	}
	$desc = '';
	$h    = preg_replace_callback( '#<meta name="description" content="([^"]*)"\s*/?>#', function ( $m ) use ( &$desc, $dec, &$pgdesc ) {
		if ( '' !== $desc ) {
			return ''; // one description only
		}
		$desc = dirs_seo_cut( ( null !== $pgdesc ? 'Page ' . $pgdesc . '. ' : '' ) . $dec( $m[1] ), (int) dirs_cfg( 'seo.desc_max', 150 ), '…' );
		return '<meta name="description" content="' . esc_attr( $desc ) . '">';
	}, $h );
	$add     = '';
	// 0.3.26: "never on noindex pages" now also reads the printed robots tag (sorted lists, ?pg=2 hubs, thin towns),
	// so a noindex page never points a canonical at another URL.
	$noidx = (bool) preg_match( '#<meta name=["\']robots["\'] content=["\'][^"\']*noindex#', $h );
	if ( ! preg_match( '#<link rel=["\']canonical#', $h ) && ! dirs_seo_rule_noindex() && ! $noidx ) {
		$add .= '<link rel="canonical" href="' . esc_url( home_url( strtok( (string) wp_unslash( $_SERVER['REQUEST_URI'] ?? '/' ), '?' ) ) ) . '">' . "\n"; // phpcs:ignore
	}
	$ogt = preg_replace( '/ \| [^|]*$/u', '', $title );
	if ( function_exists( 'dirs_is_venue' ) && dirs_is_venue() && dirs_venue_row() ) {
		$ogt = dirs_venue_og_title_for( dirs_venue_row() ); // 0.3.33: longer, descriptive share title
	}
	if ( '' !== $ogt && false === strpos( $h, 'twitter:title' ) ) {
		$add .= '<meta name="twitter:title" content="' . esc_attr( $ogt ) . '">' . "\n";
	}
	if ( '' !== $ogt && preg_match( '#<meta property="og:title" content="[^"]*"#', $h ) ) {
		$h = preg_replace( '#<meta property="og:title" content="[^"]*"#', '<meta property="og:title" content="' . esc_attr( $ogt ) . '"', $h );
	} elseif ( '' !== $ogt ) {
		$add .= '<meta property="og:title" content="' . esc_attr( $ogt ) . '">' . "\n";
		if ( '' !== $desc && false === strpos( $h, 'og:description' ) ) {
			$add .= '<meta property="og:description" content="' . esc_attr( $desc ) . '">' . "\n";
		}
		if ( false === strpos( $h, 'og:type' ) ) {
			$add .= '<meta property="og:type" content="' . ( is_singular( array( 'post', dirs_cfg( 'site.post_type', 'gd_place' ) ) ) ? 'article' : 'website' ) . '">' . "\n";
		}
		if ( false === strpos( $h, 'og:site_name' ) ) {
			$add .= '<meta property="og:site_name" content="' . esc_attr( dirs_site_name() ) . '">' . "\n";
		}
	}
	return $h . $add;
}
/** Pages that never get a canonical: search results and 404s (noindex, follow by rule). */
function dirs_seo_rule_noindex() {
	if ( isset( $_GET['geodir_search'] ) || is_search() || is_404() ) { // phpcs:ignore
		return true;
	}
	return false;
}
add_action( 'wp_head', function () {
	ob_start();
}, -PHP_INT_MAX );
add_action( 'wp_head', function () {
	echo dirs_seo_head_fix( (string) ob_get_clean() ); // phpcs:ignore
}, PHP_INT_MAX );
/* Same cap for titles printed outside wp_head (group hubs, guides). */
add_filter( 'pre_get_document_title', function ( $t ) {
	return '' === (string) $t ? $t : dirs_seo_title_cap( html_entity_decode( (string) $t, ENT_QUOTES, 'UTF-8' ) );
}, PHP_INT_MAX - 1 );
add_filter( 'document_title', function ( $t ) {
	return dirs_seo_title_cap( html_entity_decode( (string) $t, ENT_QUOTES, 'UTF-8' ) );
}, PHP_INT_MAX );

/* 0.3.40 (SEO audit): one robots value per directive. Some pages ended up "noindex, nofollow, follow". */
add_filter( 'wp_robots', function ( $r ) {
	if ( ! empty( $r['nofollow'] ) ) {
		unset( $r['follow'] );
	}
	if ( ! empty( $r['noindex'] ) ) {
		unset( $r['index'] );
	}
	return $r;
}, PHP_INT_MAX );
