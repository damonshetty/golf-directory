<?php
/**
 * 0.3.1 (Damon, 8 Oct 2026): remove WordPress's install samples: the "Hello world!" post, its sample comment from
 * "A WordPress Commenter" and the "Sample Page". Matched by slug + default title / author, so a real post is never
 * touched. Idempotent.
 *   sudo -u www-data wp --path=$WP_PATH eval-file scripts/setup/remove-sample-content.php
 */
$n = 0;
foreach ( get_comments( array( 'author_email' => 'wapuu@wordpress.example', 'status' => 'all' ) ) as $c ) {
	if ( 'A WordPress Commenter' === $c->comment_author && wp_delete_comment( $c->comment_ID, true ) ) {
		echo "Deleted sample comment {$c->comment_ID}\n";
		$n++;
	}
}
foreach ( array( array( 'hello-world', 'post', 'Hello world!' ), array( 'sample-page', 'page', 'Sample Page' ) ) as $s ) {
	$p = get_page_by_path( $s[0], OBJECT, $s[1] );
	if ( ! $p ) {
		$q = get_posts( array( 'name' => $s[0], 'post_type' => $s[1], 'post_status' => 'any', 'numberposts' => 1 ) );
		$p = $q ? $q[0] : null;
	}
	if ( $p && $s[2] === $p->post_title && wp_delete_post( $p->ID, true ) ) {
		echo "Deleted sample {$s[1]} {$p->ID} ({$s[2]})\n";
		$n++;
	}
}
echo "Sample content: $n removed\n";
