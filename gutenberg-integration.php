<?php
/**
 * Load the Custom font configuration in Gutenberg.
 *
 * @param $settings
 *
 * @return array
 */
function custom_fonts_append_font_configuration_in_gutenberg_editor( $settings ) {
	if ( ! isset( $settings['styles'][0]['css'] ) || function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) {
		return $settings;
	}

	require_once __DIR__ . '/css-generator.php';

	$generator = new Jetpack_Fonts_Css_Generator( '' );
	$fonts = new Jetpack_Fonts( $generator );
	$fonts->register_providers();

	$settings['styles'][0]['css'] .= $fonts->get_font_css();

	return $settings;
}

add_filter( 'block_editor_settings_all', 'custom_fonts_append_font_configuration_in_gutenberg_editor' );

/**
 * Load saved fonts in the editor content, including the iframe on WordPress 6.3+.
 * The front end also fires enqueue_block_assets and handles its own font loading.
 *
 * @return void
 */
function enqueue_font_loader_script_in_gutenberg() {
	if ( ! is_admin() || ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) ) {
		return;
	}

	$fonts = Jetpack_Fonts::get_instance();
	if ( ! $fonts->get_fonts() ) {
		return;
	}

	$fonts->register_providers();
	$fonts->enqueue_fonts();
}

add_action( 'enqueue_block_assets', 'enqueue_font_loader_script_in_gutenberg' );
