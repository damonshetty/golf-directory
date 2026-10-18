<?php
/**
 * 0.3.27 IMAGE-ALT (Carp 1.6.7 DAN-ALT, approved by the owner 18 Oct 2026). The logo / crest, hero photo and mascots are
 * theme files, not Media Library items, so their alt text is edited at Settings > Image alt text (option dirs_img_alt).
 * Blank = the coded default. Accessibility rules:
 * - Logo / crest: always inside the home link next to the visible site name, so when the alt text is blank or just
 *   repeats that name it prints alt="" (screen readers hear the name once). Other text (e.g. "Golf ball crest") is used.
 * - Hero photo, mascots: alt="" (decorative) unless text is set.
 * - Cartoon golfers / pals, contour art, icons, map pins: decorative (aria-hidden or CSS backgrounds), not editable.
 * Output only: no extra requests or page weight.
 */
defined( 'ABSPATH' ) || exit;

function dirs_img_alt_fields() {
	return array(
		'logo_alt'   => array( 'Logo (header and footer, default skin)', dirs_site_name(), 'Sits next to the site name in the home link. Blank or the site name = alt="" so the name is not read twice.' ),
		'crest_alt'  => array( 'Crest logo (cartoon skin)', dirs_site_name(), 'Same rule as the logo.' ),
		'hero_alt'   => array( 'Home hero photo (assets/img/hero.webp)', (string) dirs_cfg( 'copy.hero_alt', '' ), 'Only used if a hero photo is added. Blank = decorative.' ),
		'mascot_nr'  => array( 'No-results mascot', '', 'Shown beside the "no results" message. Blank = decorative.' ),
		'mascot_404' => array( 'Page-not-found mascot', '', 'Shown beside the 404 message. Blank = decorative.' ),
	);
}

/** Alt text for one theme image (unescaped; escape when printing). */
function dirs_img_alt( $k ) {
	$o = get_option( 'dirs_img_alt', array() );
	$v = is_array( $o ) ? trim( (string) ( $o[ $k ] ?? '' ) ) : '';
	if ( '' === $v ) {
		$v = (string) ( dirs_img_alt_fields()[ $k ][1] ?? '' );
	}
	return $v;
}

/** Logo alt as printed: '' when it would repeat the visible site name beside it. */
function dirs_logo_alt( $k = 'logo_alt' ) {
	$v = dirs_img_alt( $k );
	return 0 === strcasecmp( $v, trim( (string) dirs_site_name() ) ) ? '' : $v;
}

add_action( 'admin_menu', function () {
	add_options_page( 'Image alt text', 'Image alt text', 'manage_options', 'dirs-img-alt', 'dirs_img_alt_page' );
} );

add_action( 'admin_init', function () {
	register_setting( 'dirs_img_alt', 'dirs_img_alt', array(
		'type'              => 'array',
		'sanitize_callback' => function ( $in ) {
			$out = array();
			foreach ( array_keys( dirs_img_alt_fields() ) as $k ) {
				$out[ $k ] = sanitize_text_field( (string) ( is_array( $in ) ? ( $in[ $k ] ?? '' ) : '' ) );
			}
			return $out;
		},
		'default'           => array(),
	) );
} );

function dirs_img_alt_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$o = get_option( 'dirs_img_alt', array() );
	?>
	<div class="wrap">
		<h1>Image alt text</h1>
		<p>Alt text for images built into the theme (they are not in the Media Library). Leave a box blank to use the default shown in grey.
		Cartoon characters, golfers, background art, icons and map pins are decorative and hidden from screen readers.</p>
		<form method="post" action="options.php">
			<?php settings_fields( 'dirs_img_alt' ); ?>
			<table class="form-table" role="presentation">
			<?php foreach ( dirs_img_alt_fields() as $k => $f ) : ?>
				<tr>
					<th scope="row"><label for="dirs-alt-<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $f[0] ); ?></label></th>
					<td><input class="regular-text" type="text" id="dirs-alt-<?php echo esc_attr( $k ); ?>" name="dirs_img_alt[<?php echo esc_attr( $k ); ?>]" value="<?php echo esc_attr( is_array( $o ) ? (string) ( $o[ $k ] ?? '' ) : '' ); ?>" placeholder="<?php echo esc_attr( '' === $f[1] ? '(decorative)' : $f[1] ); ?>">
					<p class="description"><?php echo esc_html( $f[2] ); ?></p></td>
				</tr>
			<?php endforeach; ?>
			</table>
			<?php submit_button(); ?>
		</form>
	</div>
	<?php
}
