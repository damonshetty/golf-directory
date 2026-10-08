<?php
/** Homepage title, meta description and WebSite + SearchAction JSON-LD. */
defined( 'ABSPATH' ) || exit;

/** Home meta description: config copy.home_description (%s = number of published listings). */
function dirs_home_description() {
	$d = dirs_home_data();
	return sprintf( (string) dirs_cfg( 'copy.home_description', '%s listings.' ), number_format_i18n( $d['total'] ) );
}

add_filter( 'pre_get_document_title', function ( $t ) {
	return is_front_page() ? dirs_site_name() . ' – ' . dirs_cfg( 'site.tagline', '' ) : $t;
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
	echo '<script type="application/ld+json">' . wp_json_encode( $ld, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "</script>\n";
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
