<?php

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

class Jetpack_Fonts_Editor_Test extends PHPUnit\Framework\TestCase {
	public function setUp(): void {
		parent::setUp();
		WP_Mock::setUp();
		WP_Mock::userFunction( 'register_activation_hook' );
		WP_Mock::userFunction( 'register_deactivation_hook' );
	}

	public function tearDown(): void {
		$this->addToAssertionCount( Mockery::getContainer()->mockery_getExpectationCount() );
		WP_Mock::tearDown();
		parent::tearDown();
	}

	// Registration happens once at file load. Test it independently of suite order.
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_loader_is_registered_for_block_content() {
		WP_Mock::expectActionAdded( 'enqueue_block_assets', 'enqueue_font_loader_script_in_gutenberg' );
		WP_Mock::expectActionNotAdded( 'enqueue_block_editor_assets', 'enqueue_font_loader_script_in_gutenberg' );

		require_once __DIR__ . '/../../gutenberg-integration.php';
	}

	public static function editor_contexts() {
		$heading = array( 'type' => 'headings', 'provider' => 'google', 'id' => 'Cherry+Swash', 'currentFvd' => 'n7' );
		$body    = array( 'type' => 'body-text', 'provider' => 'google', 'id' => 'Gentium+Book+Basic' );
		$both    = array( $heading, $body );

		return array(
			'front end'    => array( false, false, $both, null ),
			'block theme'  => array( true, true, $both, null ),
			'no selection' => array( true, false, array(), array() ),
			'heading only' => array( true, false, array( $heading ), array( 'Cherry+Swash:b:latin,latin-ext' ) ),
			'body only'    => array( true, false, array( $body ), array( 'Gentium+Book+Basic:r,i,b,bi:latin,latin-ext' ) ),
			'both fonts'   => array( true, false, $both, array( 'Cherry+Swash:b:latin,latin-ext', 'Gentium+Book+Basic:r,i,b,bi:latin,latin-ext' ) ),
		);
	}

	#[DataProvider( 'editor_contexts' )]
	public function test_block_assets_enqueue_editor_loader( $admin, $block_theme, $selection, $families ) {
		require_once __DIR__ . '/../../custom-fonts.php';
		WP_Mock::userFunction( 'is_admin', array( 'return' => $admin ) );
		WP_Mock::userFunction( 'wp_is_block_theme', array( 'return' => $block_theme ) );
		WP_Mock::userFunction( 'get_option', array( 'return' => array( 'selected_fonts' => $selection ) ) );
		WP_Mock::userFunction( '_x', array( 'return_arg' => 0 ) );
		WP_Mock::userFunction( 'plugins_url', array( 'return' => 'https://example.org/js/webfont.js' ) );
		WP_Mock::onFilter( 'custom_fonts_google_fonts_api_url' )
			->with( 'https://fonts.googleapis.com/css' )->reply( 'https://fonts-api.wp.com/css' );

		// An empty selection still gets the loader, with only the API URL configured.
		$count  = null === $families ? 0 : 1;
		$config = array( 'api_url' => 'https://fonts-api.wp.com/css' );
		if ( $families ) {
			$config['google'] = array( 'families' => $families );
		}

		WP_Mock::userFunction( 'wp_register_script', array( 'times' => $count ) );
		WP_Mock::userFunction( 'wp_enqueue_script', array( 'times' => $count, 'args' => array( 'webfonts' ) ) );
		WP_Mock::userFunction( 'wp_localize_script', array(
			'times' => $count,
			'args'  => array( 'webfonts', 'WebFontConfig', $config ),
		) );

		enqueue_font_loader_script_in_gutenberg();
	}
}
