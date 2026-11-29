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
 * 0.3.41 (Damon 27 Oct): the owner-review rule is dropped. A listing is indexable, and in the sitemap, when it is published,
 * open or closed alike, has been checked on its own site (last_checked set) and is not a test fixture ("(TEST)" in the title).
 * Anything else stays noindex, follow and out of the sitemap. WP core pages the sitemap at 2,000 URLs per file (< 50k limit).
 */
/* 0.3.69: when the launch index gate is ON, this set is the wave-1 allowlist only (inc/index-gate.php). */
function dirs_indexable_venue_ids() {
	static $m = null;
	static $on = null;
	$gate = function_exists( 'dirs_index_gate_on' ) && dirs_index_gate_on();
	if ( null === $m || $on !== $gate ) {
		$on = $gate;
		if ( $gate && function_exists( 'dirs_gate_wave1_ids' ) ) {
			$m = dirs_gate_wave1_ids();
		} else {
			global $wpdb;
			$ids = $wpdb->get_col( 'SELECT d.post_id FROM ' . dirs_join( true ) . " WHERE d.last_checked IS NOT NULL AND d.last_checked <> '' AND p.post_title NOT LIKE '%(TEST)%' ORDER BY d.post_id" ); // phpcs:ignore
			$m   = array_flip( array_map( 'intval', (array) $ids ) );
		}
	}
	return $m;
}
function dirs_owner_reviewed( $id ) { // name kept for callers: "may be indexed".
	return isset( dirs_indexable_venue_ids()[ (int) $id ] );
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
	if ( dirs_cfg( 'site.post_type', 'gd_place' ) === $post_type ) {
		$ids              = array_keys( dirs_indexable_venue_ids() );
		$args['post__in'] = $ids ? $ids : array( 0 );
		$args['orderby']  = 'ID';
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
	// 0.3.75: Organization for the brand (name, home URL, logo; contact email only once brand.contact is filled in).
	$org = array(
		'@context' => 'https://schema.org',
		'@type'    => 'Organization',
		'name'     => dirs_site_name(),
		'url'      => home_url( '/' ),
		'logo'     => DIRS_URI . '/assets/img/og-share.png',
	);
	if ( function_exists( 'dirs_brand_is_set' ) && dirs_brand_is_set( 'contact' ) && is_email( dirs_brand( 'contact' ) ) ) {
		$org['email'] = dirs_brand( 'contact' );
	}
	echo '<script type="application/ld+json">' . wp_json_encode( $org, DIRS_JSON_SCRIPT ) . "</script>\n";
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
 *  - meta description capped at seo.desc_max (155) at a whole sentence or clause, never mid-phrase. Only the printed tag changes: no editor field
 *    (post excerpt, GeoDirectory/Yoast SEO boxes if added later) is ever rewritten.
 *  - og:title / og:description / og:url / og:type / og:image added when missing, and og:title always the page's own title
 *    (custom templates had shown the blog page's title on Everything Carp). 0.3.72: og:url always matches the canonical
 *    (or the clean main-page URL on noindex pages that print no canonical); og:image is the theme share card on every
 *    page; twitter:card is summary_large_image.
 *  - Self-canonical (path without query) when nothing printed one and the page is indexable; never on noindex pages.
 *    Utility / faceted URLs are the exception (0.3.70): noindex, follow, canonical to the clean main page.
 */
function dirs_seo_cut( $s, $max, $ell = '' ) {
	$s = trim( preg_replace( '/\s+/u', ' ', (string) $s ) );
	if ( mb_strlen( $s ) <= $max ) {
		return $s;
	}
	// 0.4.12 (FSR 29 Nov): never cut mid-phrase. A description ends at a whole sentence, else at the last
	// comma or semicolon outside brackets, as a complete clause — never with a trailing "…".
	if ( '' !== $ell ) {
		$win = mb_substr( $s, 0, $max );
		if ( preg_match( '/^(.{40,})\.(?=\s|$)/su', $win, $m ) ) {
			return $m[1] . '.';
		}
		$d    = 0;
		$best = -1;
		for ( $i = 0, $n = mb_strlen( $win ); $i < $n; $i++ ) {
			$ch = mb_substr( $win, $i, 1 );
			$d += '(' === $ch ? 1 : ( ')' === $ch ? -1 : 0 );
			if ( 0 === $d && ( ',' === $ch || ';' === $ch ) ) {
				$best = $i;
			}
		}
		if ( $best > 40 ) {
			return rtrim( mb_substr( $win, 0, $best ), ' ,;' ) . '.';
		}
		$c = preg_replace( '/\s+\S*$/u', '', $win );
		return rtrim( $c, " ,;:–-|(" ) . '.';
	}
	$c = mb_substr( $s, 0, $max );
	$c = preg_replace( '/\s+\S*$/u', '', $c );
	return rtrim( $c, " ,;:–-|(" );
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

/** Default Open Graph / Twitter share image (1200x630 PNG from our own crest). */
function dirs_og_image_url() {
	$rel = (string) dirs_cfg( 'seo.og_image', 'assets/img/og-share.png' );
	if ( preg_match( '#^https?://#i', $rel ) ) {
		return $rel;
	}
	$rel  = ltrim( $rel, '/' );
	$path = DIRS_DIR . '/' . $rel;
	$ver  = is_readable( $path ) ? (string) filemtime( $path ) : DIRS_VER;
	return add_query_arg( 'ver', $ver, DIRS_URI . '/' . $rel );
}

/** href of the first <link rel="canonical"> in a head HTML fragment, or ''. */
function dirs_seo_canonical_from_html( $h ) {
	if ( preg_match( '#<link\s+[^>]*rel=["\']canonical["\'][^>]*>#i', $h, $m ) && preg_match( '#href=["\']([^"\']+)#i', $m[0], $hm ) ) {
		return html_entity_decode( $hm[1], ENT_QUOTES, 'UTF-8' );
	}
	if ( preg_match( '#<link\s+[^>]*href=["\']([^"\']+)["\'][^>]*rel=["\']canonical["\']#i', $h, $m ) ) {
		return html_entity_decode( $m[1], ENT_QUOTES, 'UTF-8' );
	}
	return '';
}

/**
 * 0.3.72: the URL og:url should use when no canonical tag was printed (noindex main pages, 404s).
 * Utility URLs use their clean-hub canonical; 404s use the home page; otherwise the clean path.
 */
function dirs_seo_share_url() {
	if ( is_404() ) {
		return home_url( '/' );
	}
	if ( function_exists( 'dirs_is_utility_url' ) && dirs_is_utility_url() && function_exists( 'dirs_utility_canonical' ) ) {
		$u = dirs_utility_canonical();
		if ( $u ) {
			return $u;
		}
	}
	if ( function_exists( 'dirs_is_location_hub' ) && dirs_is_location_hub() && function_exists( 'dirs_location_ctx' ) && function_exists( 'dirs_location_seo_canonical' ) ) {
		$loc = dirs_location_ctx();
		if ( $loc ) {
			$u = dirs_location_seo_canonical( $loc );
			if ( $u ) {
				return $u;
			}
		}
	}
	if ( function_exists( 'dirs_is_listing' ) && dirs_is_listing() && function_exists( 'dirs_listing_canonical' ) && function_exists( 'dirs_listing_ctx' ) ) {
		$u = dirs_listing_canonical( dirs_listing_ctx() );
		if ( is_string( $u ) && '' !== $u ) {
			return $u;
		}
	}
	// wp_get_canonical_url() is for singular posts only; on archives it can point at a similarly-named venue.
	if ( is_singular() && function_exists( 'wp_get_canonical_url' ) ) {
		$u = wp_get_canonical_url();
		if ( is_string( $u ) && '' !== $u ) {
			return $u;
		}
	}
	$path = (string) wp_parse_url( $_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH ); // phpcs:ignore
	$path = $path ? $path : '/';
	return home_url( user_trailingslashit( $path ) );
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
		$cut   = dirs_seo_cut( $base, max( 20, (int) dirs_cfg( 'seo.title_max', 59 ) - strlen( $sfx ) ) );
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
	// 0.3.26: "never on noindex pages" also reads the printed robots tag (sorted lists, ?pg=2 hubs, thin towns),
	// so a noindex page never points a canonical at another URL. 0.3.70: utility / faceted URLs are the
	// exception — they stay noindex, follow but must canonicalise to the clean main page.
	$noidx = (bool) preg_match( '#<meta name=["\']robots["\'] content=["\'][^"\']*noindex#', $h );
	$util  = function_exists( 'dirs_is_utility_url' ) && dirs_is_utility_url() && function_exists( 'dirs_utility_canonical' );
	if ( $util ) {
		$cu = dirs_utility_canonical();
		if ( $cu ) {
			$h = preg_replace( '#<link\s+rel=["\']canonical["\'][^>]*>\s*#i', '', $h );
			$h = preg_replace( '#<link\s+href=["\'][^"\']+["\']\s+rel=["\']canonical["\'][^>]*>\s*#i', '', $h );
			$add .= '<link rel="canonical" href="' . esc_url( $cu ) . '">' . "\n";
		}
	} elseif ( ! preg_match( '#<link rel=["\']canonical#', $h ) && ! dirs_seo_rule_noindex() && ! $noidx ) {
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

	// 0.3.72: og:url matches the canonical on every page (including noindex); og:image is the theme share
	// card; twitter:card is summary_large_image. Existing per-page og:image (if any) is left alone.
	$canon = dirs_seo_canonical_from_html( $h . $add );
	if ( '' === $canon ) {
		$canon = dirs_seo_share_url();
	}
	$h    = preg_replace( '#<meta\s+[^>]*property=["\']og:url["\'][^>]*/?>\s*#i', '', $h );
	$add  = preg_replace( '#<meta\s+[^>]*property=["\']og:url["\'][^>]*/?>\s*#i', '', $add );
	if ( '' !== $canon ) {
		$add .= '<meta property="og:url" content="' . esc_url( $canon ) . '">' . "\n";
	}
	$img = dirs_og_image_url();
	$all = $h . $add;
	if ( false === strpos( $all, 'property="og:image"' ) && false === stripos( $all, "property='og:image'" ) ) {
		$add .= '<meta property="og:image" content="' . esc_url( $img ) . '">' . "\n";
		$add .= '<meta property="og:image:width" content="1200">' . "\n";
		$add .= '<meta property="og:image:height" content="630">' . "\n";
		$add .= '<meta property="og:image:type" content="image/png">' . "\n";
		$add .= '<meta property="og:image:alt" content="' . esc_attr( 'Golf crest' ) . '">' . "\n";
		$all  = $h . $add;
	}
	if ( false === strpos( $all, 'twitter:card' ) ) {
		$add .= '<meta name="twitter:card" content="summary_large_image">' . "\n";
		$all  = $h . $add;
	}
	if ( false === strpos( $all, 'twitter:image' ) ) {
		$add .= '<meta name="twitter:image" content="' . esc_url( $img ) . '">' . "\n";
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
