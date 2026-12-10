<?php

class Jetpack_Fonts_Rendering_Test extends PHPUnit\Framework\TestCase {
	private $fonts;
	private $provider;
	private $is_admin = false;
	private $is_preview = false;
	private $is_amp = false;

	public function setUp(): void {
		parent::setUp();
		\WP_Mock::setUp();
		\WP_Mock::userFunction( 'register_activation_hook' );
		\WP_Mock::userFunction( 'register_deactivation_hook' );
		\WP_Mock::userFunction( '__', array( 'return_arg' => 0 ) );
		\WP_Mock::userFunction( '_x', array( 'return_arg' => 0 ) );
		\WP_Mock::userFunction( 'is_admin', array( 'return' => function () { return $this->is_admin; } ) );
		\WP_Mock::userFunction( 'is_customize_preview', array( 'return' => function () { return $this->is_preview; } ) );
		\WP_Mock::userFunction( 'is_amp_endpoint', array( 'return' => function () { return $this->is_amp; } ) );
		\WP_Mock::userFunction( 'get_stylesheet_directory', array( 'return' => __DIR__ . '/no-theme' ) );
		\WP_Mock::userFunction( 'is_child_theme', array( 'return' => false ) );
		\WP_Mock::userFunction( 'plugins_url', array( 'return' => 'https://example.org/custom-fonts/js/webfont.js' ) );
		\WP_Mock::userFunction( 'wp_parse_url', array( 'return' => function ( $url, $component = -1 ) { return parse_url( $url, $component ); } ) );
		\WP_Mock::userFunction( 'did_action', array( 'return' => 0 ) );
		\WP_Mock::userFunction( 'doing_action', array( 'return' => false ) );
		\WP_Mock::userFunction( 'wp_print_inline_script_tag', array(
			'return' => function ( $script ) {
				echo '<script data-printer="core">' . $script . '</script>';
			},
		) );

		require_once __DIR__ . '/../../custom-fonts.php';
		require_once __DIR__ . '/../../css-generator.php';
		require_once __DIR__ . '/../../providers/base.php';
		require_once __DIR__ . '/../../providers/google.php';
		require_once __DIR__ . '/../../providers/deprecated-typekit.php';

		$this->fonts = $this->getMockBuilder( Jetpack_Fonts::class )
			->onlyMethods( array( 'get_fonts', 'get_provider' ) )
			->getMock();
		$this->provider = $this->getMockBuilder( Jetpack_Google_Font_Provider::class )
			->setConstructorArgs( array( $this->fonts ) )
			->onlyMethods( array( 'get_font' ) )
			->getMock();
		$this->provider->method( 'get_font' )->willReturn( array( 'genericFamily' => 'sans-serif' ) );
		$this->fonts->method( 'get_provider' )->willReturn( $this->provider );
	}

	public function tearDown(): void {
		// WP_Mock expectations are verified on teardown but are not PHPUnit assertions.
		$this->addToAssertionCount( \Mockery::getContainer()->mockery_getExpectationCount() );
		\WP_Mock::tearDown();
		parent::tearDown();
	}

	private function select_font( $provider = 'google' ) {
		$this->fonts->method( 'get_fonts' )->willReturn( array( array(
			'provider'   => $provider,
			'id'         => 'typekit' === $provider ? 'gjst' : 'Cabin',
			'cssName'    => 'Cabin',
			'type'       => 'headings',
			'currentFvd' => 'n7',
			'size'       => 1,
		) ) );
	}

	private function enable_native_loading() {
		\WP_Mock::onFilter( 'jetpack_fonts_loading_decision' )
			->with( array( 'mode' => 'loader', 'rule' => 'default' ) )
			->reply( array( 'mode' => 'native', 'rule' => 'filter' ) );
	}

	private function annotate_theme() {
		$this->fonts->get_generator()->add_rule( array(
			'type'     => 'headings',
			'selector' => 'h1, h2',
			'rules'    => array(
				array( 'property' => 'font-family', 'value' => 'serif' ),
				array( 'property' => 'font-size', 'value' => '20px' ),
			),
		) );
	}

	/**
	 * Record every jetpack_fonts_loading_mode call with any mode and rule the plugin
	 * can report, so a test can assert the exact list, including no calls.
	 */
	private function record_loading_mode_reports() {
		$reports = new ArrayObject();
		foreach ( array( 'native', 'loader', 'mixed' ) as $mode ) {
			foreach ( array( 'default', 'filter', 'context' ) as $rule ) {
				\WP_Mock::onAction( 'jetpack_fonts_loading_mode' )->with( $mode, $rule )->perform( function () use ( $reports, $mode, $rule ) {
					$reports[] = array( $mode, $rule );
				} );
			}
		}
		return $reports;
	}

	private function render( $force = false ) {
		ob_start();
		try {
			$this->fonts->maybe_render_fonts( $force );
			return ob_get_contents();
		} finally {
			ob_end_clean();
		}
	}

	/**
	 * Rebuild the manager around the given providers, keyed by provider ID.
	 */
	private function use_providers( array $by_id, $generator = null ) {
		$this->fonts = $this->getMockBuilder( Jetpack_Fonts::class )
			->setConstructorArgs( array( $generator ) )
			->onlyMethods( array( 'get_fonts', 'get_provider' ) )
			->getMock();
		$this->fonts->method( 'get_provider' )->willReturnCallback( function ( $id ) use ( $by_id ) {
			return $by_id[ $id ] ?? false;
		} );
	}

	/**
	 * A third-party provider that declines native loading. No bundled provider does,
	 * so this stands in for the documented extension point.
	 */
	private function declining_provider( $loader_config ) {
		$provider = $this->createMock( Jetpack_Google_Font_Provider::class );
		$provider->method( 'is_active' )->willReturn( true );
		$provider->method( 'render_native_fonts' )->willReturn( false );
		$provider->method( 'get_font' )->willReturn( array( 'genericFamily' => 'serif' ) );
		$provider->method( 'get_webfont_config_option' )->willReturn( $loader_config );
		return $provider;
	}

	#[PHPUnit\Framework\Attributes\DataProvider( 'invalid_decisions' )]
	public function test_invalid_integration_decisions_keep_the_loader( $invalid ) {
		$default = array( 'mode' => 'loader', 'rule' => 'default' );
		\WP_Mock::onFilter( 'jetpack_fonts_loading_decision' )->with( $default )->reply( $invalid );
		$this->assertSame( $default, $this->fonts->get_loading_decision() );
	}

	/**
	 * One row per clause of the guard in get_loading_decision().
	 */
	public static function invalid_decisions() {
		return array(
			'not an array' => array( 'native' ),
			'missing rule' => array( array( 'mode' => 'native' ) ),
			'unknown mode' => array( array( 'mode' => 'mixed', 'rule' => 'test' ) ),
			'empty rule'   => array( array( 'mode' => 'native', 'rule' => '' ) ),
		);
	}

	public function test_loading_decision_filter_runs_once_per_request() {
		$default = array( 'mode' => 'loader', 'rule' => 'default' );
		$native  = array( 'mode' => 'native', 'rule' => 'draw' );
		\WP_Mock::onFilter( 'jetpack_fonts_loading_decision' )->with( $default )->reply( $native );
		$this->assertSame( $native, $this->fonts->get_loading_decision() );

		// A second evaluation would see this answer, as with a random percentage draw.
		\WP_Mock::onFilter( 'jetpack_fonts_loading_decision' )->with( $default )->reply( array( 'mode' => 'loader', 'rule' => 'draw' ) );
		$this->assertSame( $native, $this->fonts->get_loading_decision() );
	}

	public function test_admin_keeps_the_loader() {
		$this->enable_native_loading();
		$this->is_admin = true;
		$this->assertSame( array( 'mode' => 'loader', 'rule' => 'context' ), $this->fonts->get_loading_decision() );
	}

	public function test_loader_remains_the_default() {
		$this->select_font();
		$this->annotate_theme();
		\WP_Mock::userFunction( 'wp_enqueue_style', array( 'times' => 0 ) );
		$output = $this->render();
		$this->assertStringContainsString( 'WebFontConfig = {"google":{"families":["Cabin:b:latin,latin-ext"]}', $output );
		$this->assertStringContainsString( '/js/webfont.js', $output );
		$this->assertStringContainsString( '.wf-active h1, .wf-active h2{', $output );
		$this->assertStringNotContainsString( "classList.add('wf-active')", $output );
		$this->assertStringContainsString( '<style id="jetpack-custom-fonts-css" data-loading="loader" data-rule="default">', $output );
	}

	/**
	 * The compatibility script goes through wp_print_inline_script_tag() so core can add a
	 * Content-Security-Policy nonce; the stub marks output from that printer.
	 */
	public function test_native_loading_applies_all_font_properties_without_a_loader() {
		$this->enable_native_loading();
		$this->select_font();
		$this->annotate_theme();
		\WP_Mock::userFunction( 'wp_enqueue_style', array(
			'times' => 1,
			'args'  => array( 'jetpack-custom-fonts-faces', 'https://fonts.googleapis.com/css?family=Cabin:b&subset=latin%2Clatin-ext&display=fallback', array(), null ),
		) );
		$this->assertSame(
			"<script data-printer=\"core\">document.documentElement.classList.add('wf-active');</script>"
			. '<style id="jetpack-custom-fonts-css" data-loading="native" data-rule="filter">:root h1, :root h2{font-family:"Cabin",sans-serif;font-size:21.2px;font-style:normal;font-weight:700}</style>' . "\n",
			$this->render()
		);
	}

	/**
	 * The render's marker must not leak into a later render_font_css() call, which
	 * themes and integrations can make on their own.
	 */
	public function test_font_css_rendered_after_a_render_has_no_marker() {
		$this->enable_native_loading();
		$this->select_font();
		$this->annotate_theme();
		\WP_Mock::userFunction( 'wp_enqueue_style', array( 'times' => 1 ) );
		$this->render();
		ob_start();
		$this->fonts->render_font_css();
		$this->assertStringStartsWith( '<style id="jetpack-custom-fonts-css">', ob_get_clean() );
	}

	/**
	 * Saved fonts load on themes without annotation rules, for theme CSS and Additional CSS.
	 */
	#[PHPUnit\Framework\Attributes\DataProvider( 'unannotated_modes' )]
	public function test_saved_fonts_load_without_annotation_rules( $native, $marker ) {
		if ( $native ) {
			$this->enable_native_loading();
		}
		$this->select_font();
		\WP_Mock::userFunction( 'wp_enqueue_style', array(
			'times' => $native ? 1 : 0,
			'args'  => array( 'jetpack-custom-fonts-faces', 'https://fonts.googleapis.com/css?family=Cabin:b&subset=latin%2Clatin-ext&display=fallback', array(), null ),
		) );
		$output = $this->render();
		$this->assertStringContainsString( $marker . '</style>', $output );
		$this->assertSame( ! $native, str_contains( $output, 'WebFontConfig = {"google":{"families":["Cabin:b:latin,latin-ext"]}' ) );
	}

	public static function unannotated_modes() {
		return array(
			'native' => array( true, '<style id="jetpack-custom-fonts-css" data-loading="native" data-rule="filter">' ),
			'loader' => array( false, '<style id="jetpack-custom-fonts-css" data-loading="loader" data-rule="default">' ),
		);
	}

	#[PHPUnit\Framework\Attributes\DataProvider( 'silent_contexts' )]
	public function test_render_produces_no_output( $has_fonts, $is_amp, $is_preview ) {
		$this->enable_native_loading();
		if ( $has_fonts ) {
			$this->select_font();
		} else {
			$this->fonts->method( 'get_fonts' )->willReturn( array() );
		}
		$this->is_amp     = $is_amp;
		$this->is_preview = $is_preview;
		$this->annotate_theme();
		\WP_Mock::userFunction( 'wp_enqueue_style', array( 'times' => 0 ) );
		$reports = $this->record_loading_mode_reports();
		$this->assertSame( '', $this->render() );
		$this->assertSame( array(), $reports->getArrayCopy() );
	}

	public static function silent_contexts() {
		return array(
			'no saved fonts'              => array( false, false, false ),
			'AMP endpoint'                => array( true, true, false ),
			'unforced Customizer preview' => array( true, false, true ),
		);
	}

	public function test_forced_preview_keeps_the_loader_and_does_not_report() {
		$this->enable_native_loading();
		$this->select_font();
		$this->is_preview = true;
		$this->annotate_theme();
		\WP_Mock::userFunction( 'wp_enqueue_style', array( 'times' => 0 ) );
		$reports = $this->record_loading_mode_reports();
		$output  = $this->render( true );
		$this->assertSame( array(), $reports->getArrayCopy() );
		$this->assertStringContainsString( '<style id="jetpack-custom-fonts-css" data-loading="loader" data-rule="context">', $output );
		$this->assertStringContainsString( 'WebFontConfig', $output );
		$this->assertStringContainsString( '.wf-active h1', $output );
		$this->assertStringNotContainsString( ':root', $output );
	}

	public function test_editor_keeps_google_loader_config_even_when_native_is_enabled() {
		$this->enable_native_loading();
		$this->select_font();
		\WP_Mock::userFunction( 'wp_enqueue_style', array( 'times' => 0 ) );
		\WP_Mock::userFunction( 'wp_register_script', array( 'times' => 1 ) );
		\WP_Mock::userFunction( 'wp_enqueue_script', array( 'times' => 1, 'args' => array( 'webfonts' ) ) );
		\WP_Mock::userFunction( 'wp_localize_script', array(
			'times' => 1,
			'args'  => array( 'webfonts', 'WebFontConfig', array(
				'google'  => array( 'families' => array( 'Cabin:b:latin,latin-ext' ) ),
				'api_url' => 'https://fonts.googleapis.com/css',
			) ),
		) );
		$this->fonts->enqueue_fonts();
	}

	public function test_native_loading_keeps_deprecated_typekit_mapping() {
		$this->enable_native_loading();
		$this->select_font( 'typekit' );
		$this->annotate_theme();
		\WP_Mock::userFunction( 'wp_enqueue_style', array(
			'times' => 1,
			'args'  => array( 'jetpack-custom-fonts-faces', 'https://fonts.googleapis.com/css?family=Merriweather:b&subset=latin%2Clatin-ext&display=fallback', array(), null ),
		) );
		$output = $this->render();
		$this->assertStringContainsString( 'font-family:"Merriweather",serif', $output );
		$this->assertStringNotContainsString( 'WebFontConfig', $output );
	}

	/**
	 * Native fonts swap the loader prefix for `:root` in the render only. Other prefixes
	 * stay, and a later get_font_css() call still uses the generator's own prefix.
	 */
	#[PHPUnit\Framework\Attributes\DataProvider( 'injected_prefixes' )]
	public function test_native_render_prefix_for_an_injected_generator( $generator_prefix, $rendered_selector, $later_selector ) {
		$this->use_providers( array( 'google' => $this->provider ), new Jetpack_Fonts_Css_Generator( $generator_prefix ) );
		$this->enable_native_loading();
		$this->select_font();
		$this->annotate_theme();
		\WP_Mock::userFunction( 'wp_enqueue_style', array( 'times' => 1 ) );
		$this->assertStringContainsString( $rendered_selector, $this->render() );
		$this->assertStringContainsString( $later_selector, $this->fonts->get_font_css() );
	}

	public static function injected_prefixes() {
		return array(
			'loader prefix becomes :root' => array( '.wf-active', ':root h1, :root h2{', '.wf-active h1, .wf-active h2{' ),
			'other prefix is kept'        => array( '.editor-styles-wrapper', '.editor-styles-wrapper h1, .editor-styles-wrapper h2{', '.editor-styles-wrapper h1, .editor-styles-wrapper h2{' ),
		);
	}

	public function test_loading_mode_is_reported_once_per_request() {
		$this->enable_native_loading();
		$this->select_font();
		$this->annotate_theme();
		\WP_Mock::userFunction( 'wp_enqueue_style', array( 'times' => 2 ) );
		$reports = $this->record_loading_mode_reports();
		$this->render();
		$output = $this->render();
		$this->assertSame( array( array( 'native', 'filter' ) ), $reports->getArrayCopy() );
		$this->assertStringContainsString( 'data-loading="native" data-rule="filter"', $output );
	}

	/**
	 * A provider that declines native loading keeps its own render_fonts() and loader
	 * configuration, and with them the `.wf-active` class and prefix.
	 */
	public function test_provider_that_declines_native_loading_keeps_the_loader() {
		$provider = $this->declining_provider( array( 'custom' => array( 'families' => array( 'Example' ) ) ) );
		$provider->expects( $this->once() )->method( 'render_fonts' );
		$this->use_providers( array( 'custom' => $provider ) );
		$this->enable_native_loading();
		$this->select_font( 'custom' );
		$this->annotate_theme();
		$reports = $this->record_loading_mode_reports();
		$output  = $this->render();
		$this->assertSame( array( array( 'loader', 'filter' ) ), $reports->getArrayCopy() );
		$this->assertStringContainsString( 'WebFontConfig = {"custom":{"families":["Example"]}', $output );
		$this->assertStringContainsString( '<style id="jetpack-custom-fonts-css" data-loading="loader" data-rule="filter">', $output );
		$this->assertStringContainsString( '.wf-active h1, .wf-active h2{', $output );
		$this->assertStringNotContainsString( ':root', $output );
		$this->assertStringNotContainsString( "classList.add('wf-active')", $output );
	}

	/**
	 * A saved selection whose provider is gone or inactive loads no font, so the render
	 * reports the loader and does not add the compatibility class.
	 */
	#[PHPUnit\Framework\Attributes\DataProvider( 'unusable_providers' )]
	public function test_unusable_provider_leaves_a_native_render_on_the_loader( $state ) {
		$providers = array();
		if ( 'inactive' === $state ) {
			// The real render_native_fonts() runs, so reaching it would enqueue a stylesheet.
			$inactive = $this->getMockBuilder( Jetpack_Google_Font_Provider::class )
				->setConstructorArgs( array( $this->fonts ) )
				->onlyMethods( array( 'get_font', 'is_active' ) )
				->getMock();
			$inactive->method( 'is_active' )->willReturn( false );
			$providers['google'] = $inactive;
		}
		$this->use_providers( $providers );
		$this->enable_native_loading();
		$this->select_font();
		$this->annotate_theme();
		\WP_Mock::userFunction( 'wp_enqueue_style', array( 'times' => 0 ) );
		$reports = $this->record_loading_mode_reports();
		$output  = $this->render();
		$this->assertSame( array( array( 'loader', 'filter' ) ), $reports->getArrayCopy() );
		$this->assertSame( '<style id="jetpack-custom-fonts-css" data-loading="loader" data-rule="filter"></style>' . "\n", $output );
	}

	public static function unusable_providers() {
		return array(
			'removed'  => array( 'removed' ),
			'inactive' => array( 'inactive' ),
		);
	}

	/**
	 * The custom provider loads only through render_fonts(), with no loader configuration,
	 * so the mixed report depends on tracking providers that kept their own loading.
	 */
	public function test_mixed_render_gates_each_provider_by_how_its_fonts_load() {
		$this->use_providers( array(
			'google' => $this->provider,
			'custom' => $this->declining_provider( null ),
		) );
		$this->fonts->method( 'get_fonts' )->willReturn( array(
			array( 'provider' => 'google', 'id' => 'Cabin', 'cssName' => 'Cabin', 'type' => 'headings', 'currentFvd' => 'n7' ),
			array( 'provider' => 'custom', 'id' => 'Example', 'cssName' => 'Example', 'type' => 'body-text', 'currentFvd' => 'n4' ),
		) );
		$this->enable_native_loading();
		$this->annotate_theme();
		$this->fonts->get_generator()->add_rule( array(
			'type'     => 'body-text',
			'selector' => 'body',
			'rules'    => array( array( 'property' => 'font-family', 'value' => 'serif' ) ),
		) );
		\WP_Mock::userFunction( 'wp_enqueue_style', array( 'times' => 1 ) );
		$reports = $this->record_loading_mode_reports();
		$output  = $this->render();
		$this->assertSame( array( array( 'mixed', 'filter' ) ), $reports->getArrayCopy() );
		$this->assertStringContainsString( 'data-loading="mixed" data-rule="filter"', $output );
		$this->assertStringContainsString( ':root h1, :root h2{font-family:"Cabin"', $output );
		$this->assertStringContainsString( '.wf-active body{font-family:"Example"', $output );
		$this->assertStringNotContainsString( 'WebFontConfig', $output );
		$this->assertStringNotContainsString( "classList.add('wf-active')", $output );
	}
}
