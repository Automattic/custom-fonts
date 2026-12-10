<?php

include dirname( __FILE__ ) . '/../../providers/base.php';
include dirname( __FILE__ ) . '/../../providers/google.php';

class Jetpack_Google_Font_Provider_Test extends PHPUnit\Framework\TestCase {
	private $head_priority = false;
	private $did_actions = array();

	public function setUp(): void {
		parent::setUp();
		\WP_Mock::setUp();
		\WP_Mock::passthruFunction( 'add_filter' );
		\WP_Mock::passthruFunction( 'add_query_arg' );
		\WP_Mock::passthruFunction( 'get_transient' );
		\WP_Mock::passthruFunction( 'set_transient' );
		\WP_Mock::passthruFunction( 'get_site_transient' );
		\WP_Mock::passthruFunction( 'set_site_transient' );
		\WP_Mock::userFunction( 'register_activation_hook' );
		\WP_Mock::userFunction( 'register_deactivation_hook' );
		\WP_Mock::userFunction( 'wp_parse_url', array( 'return' => function ( $url, $component = -1 ) { return parse_url( $url, $component ); } ) );
		require_once __DIR__ . '/../../custom-fonts.php';
		\WP_Mock::userFunction( 'did_action', array( 'return' => function ( $hook ) { return in_array( $hook, $this->did_actions, true ) ? 1 : 0; } ) );
		\WP_Mock::userFunction( 'doing_action', array( 'return' => function () { return false !== $this->head_priority; } ) );
		$GLOBALS['wp_filter']['wp_head'] = new class( $this ) {
			private $test;
			public function __construct( $test ) {
				$this->test = $test;
			}
			public function current_priority() {
				return $this->test->get_head_priority();
			}
		};
	}

	public function get_head_priority() {
		return $this->head_priority;
	}

	public function tearDown(): void {
		unset( $GLOBALS['wp_filter'] );
		\WP_Mock::tearDown();
		parent::tearDown();
	}
	public function make_provider() {
		$google_response = '
			{
				"kind": "webfonts#webfontList",
				"items": [
					{
						"kind": "webfonts#webfont",
						"family": "Anonymous Pro",
						"category": "monospace",
						"variants": [
							"regular",
							"italic",
							"700",
							"700italic"
						],
						"subsets": [
							"greek",
							"greek-ext",
							"cyrillic-ext",
							"latin-ext",
							"latin",
							"cyrillic"
						],
						"version": "v3",
						"lastModified": "2012-07-25",
						"files": {
							"regular": "http://themes.googleusercontent.com/static/fonts/anonymouspro/v3/Zhfjj_gat3waL4JSju74E-V_5zh5b-_HiooIRUBwn1A.ttf",
							"italic": "http://themes.googleusercontent.com/static/fonts/anonymouspro/v3/q0u6LFHwttnT_69euiDbWKwIsuKDCXG0NQm7BvAgx-c.ttf",
							"700": "http://themes.googleusercontent.com/static/fonts/anonymouspro/v3/WDf5lZYgdmmKhO8E1AQud--Cz_5MeePnXDAcLNWyBME.ttf",
							"700italic": "http://themes.googleusercontent.com/static/fonts/anonymouspro/v3/_fVr_XGln-cetWSUc-JpfA1LL9bfs7wyIp6F8OC9RxA.ttf"
						}
					},
					{
						"kind": "webfonts#webfont",
						"family": "Cinzel",
						"category": "serif",
						"variants": [
							"regular",
							"700",
							"900"
						],
						"subsets": [
	 					    "latin-ext",
							"latin"
						],
					    "version": "v9",
					    "lastModified": "2019-07-17",
						"files": {
							"regular": "http://fonts.gstatic.com/s/cinzel/v9/8vIJ7ww63mVu7gtL8W76HEdHMg.ttf",
							"700": "http://fonts.gstatic.com/s/cinzel/v9/8vIK7ww63mVu7gtzTUHeFGxbO_zo-w.ttf",
							"900": "http://fonts.gstatic.com/s/cinzel/v9/8vIK7ww63mVu7gtzdUPeFGxbO_zo-w.ttf"
						}
					}
				]
			}
		';
		\WP_Mock::userFunction( 'wp_remote_retrieve_response_code', [ 'return' => 200 ] );
		\WP_Mock::userFunction( 'wp_remote_retrieve_body', [ 'return' => $google_response ] );

		$mock = $this->getMockBuilder( Jetpack_Google_Font_Provider::class )
			->disableOriginalConstructor()
			->onlyMethods( [ 'api_get' ] )
			->getMock();

		return $mock;
	}

	protected function retrieve_fonts() {
		return $this->make_provider()->retrieve_fonts();
	}

	protected function get_first_font() {
		$fonts = $this->retrieve_fonts();
		return $fonts[0];
	}

	protected function get_second_font() {
		$fonts = $this->retrieve_fonts();
		return $fonts[1];
	}

	public function test_retreive_fonts_returns_array_with_one_item_per_font() {
		$this->assertCount( 2, $this->retrieve_fonts() );
	}

	public function test_retreive_fonts_returns_encoded_id() {
		$font = $this->get_first_font();
		$this->assertEquals( 'Anonymous+Pro', $font['id'] );
	}

	public function test_retreive_fonts_returns_css_name() {
		$font = $this->get_first_font();
		$this->assertEquals( 'Anonymous Pro', $font['cssName'] );
	}

	public function test_retreive_fonts_returns_display_name() {
		$font = $this->get_first_font();
		$this->assertEquals( 'Anonymous Pro', $font['displayName'] );
	}

	public function test_retreive_fonts_returns_true_body_text_if_whitelisted() {
		$font = $this->get_first_font();
		$this->assertTrue( $font['bodyText'] );
	}

	public function test_retreive_fonts_returns_false_body_text_if_not_whitelisted() {
		$font = $this->get_second_font();
		$this->assertFalse( $font['bodyText'] );
	}

	public function test_retreive_fonts_returns_fvds_with_correct_italic() {
		$font = $this->get_first_font();
		$this->assertContains( 'i4', $font['fvds'] );
	}

	public function test_retreive_fonts_returns_fvds_with_correct_bold_italic() {
		$font = $this->get_first_font();
		$this->assertContains( 'i7', $font['fvds'] );
	}

	public function test_retreive_fonts_returns_fvds_with_correct_regular() {
		$font = $this->get_first_font();
		$this->assertContains( 'n4', $font['fvds'] );
	}

	public function test_retreive_fonts_returns_fvds_with_correct_bold() {
		$font = $this->get_first_font();
		$this->assertContains( 'n7', $font['fvds'] );
	}

	public function test_render_fonts_adds_correct_families() {
		$saved_fonts = array(
			array(
				'type' => 'headings',
				'displayName' => 'Lobster Two',
				'id' => 'Lobster+Two',
				'fvds' => array( 'n4' ),
				'currentFvd' => 'n4',
				'bodyText' => false,
				'cssName' => 'Lobster Two',
				'genericFamily' => 'sans-serif',
			),
			array(
				'type' => 'body-text',
				'displayName' => 'Cinzel',
				'id' => 'Cinzel',
				'size' => 5,
				'fvds' => array( 'i7' ),
				'currentFvd' => 'i7',
				'bodyText' => true,
				'cssName' => 'Cinzel',
				'genericFamily' => 'serif',
			),
		);
		\WP_Mock::userFunction(
			'_x',
			[
				'args' => [ 'no-subset', \WP_Mock\Functions::type( 'string' ), \WP_Mock\Functions::type( 'string' ) ],
				'return' => 'no-subset',
			]
		);
		$provider = $this->make_provider();
		$url = $provider->get_fonts_api_url( $saved_fonts );
		$this->assertEquals( 'https://fonts.googleapis.com/css?family=Lobster+Two:r%7CCinzel:bi&subset=latin%2Clatin-ext', $url );
	}

	#[PHPUnit\Framework\Attributes\DataProvider( 'subset_translations' )]
	public function test_render_fonts_adds_correct_subsets( $subset, $saved_fonts, $expected ) {
		\WP_Mock::userFunction(
			'_x',
			[
				'args' => [ 'no-subset', \WP_Mock\Functions::type( 'string' ), \WP_Mock\Functions::type( 'string' ) ],
				'return' => $subset,
			]
		);
		$provider = $this->make_provider();
		$url = $provider->get_fonts_api_url( $saved_fonts );
		$this->assertSame( $expected, $url );
	}

	public static function subset_translations() {
		return array(
			'greek adds to latin'  => array(
				'greek',
				array(
					array( 'type' => 'headings', 'id' => 'Lobster+Two', 'currentFvd' => 'n4' ),
					array( 'type' => 'body-text', 'id' => 'Anonymous+Pro', 'currentFvd' => 'n4' ),
				),
				'https://fonts.googleapis.com/css?family=Lobster+Two:r%7CAnonymous+Pro:r&subset=latin%2Clatin-ext%2Cgreek%2Cgreek-ext',
			),
			'khmer replaces latin' => array(
				'khmer',
				array( array( 'type' => 'headings', 'id' => 'Hanuman', 'currentFvd' => 'i6' ) ),
				'https://fonts.googleapis.com/css?family=Hanuman:600i&subset=khmer',
			),
		);
	}

	public function test_stylesheet_preserves_body_variants_and_deduplicates_families() {
		\WP_Mock::userFunction( '_x', array( 'return' => 'no-subset' ) );
		$font = array( 'id' => 'Fira+Sans' );
		$this->assertSame(
			'https://fonts.googleapis.com/css?family=Fira+Sans:r,i,b,bi&subset=latin%2Clatin-ext',
			$this->make_provider()->get_fonts_api_url( array( $font, $font ) )
		);
	}

	/**
	 * Filter callbacks may return an endpoint with its own query, or one written for the
	 * old `?family=` default. Both must produce a single `family` parameter.
	 */
	#[PHPUnit\Framework\Attributes\DataProvider( 'filtered_endpoints' )]
	public function test_stylesheet_url_for_a_filtered_endpoint( $endpoint, $expected ) {
		\WP_Mock::userFunction( '_x', array( 'return' => 'no-subset' ) );
		\WP_Mock::onFilter( 'custom_fonts_google_fonts_api_url' )->with( 'https://fonts.googleapis.com/css' )->reply( $endpoint );
		$this->assertSame( $expected, $this->make_provider()->get_fonts_api_url( array( array( 'id' => 'Cabin', 'currentFvd' => 'n4' ) ) ) );
	}

	public static function filtered_endpoints() {
		return array(
			'query parameters preserved' => array( 'https://example.org/fonts?source=custom-fonts', 'https://example.org/fonts?source=custom-fonts&family=Cabin:r&subset=latin%2Clatin-ext' ),
			'legacy ?family= base'       => array( '//proxy.example.org/css?family=', '//proxy.example.org/css?family=Cabin:r&subset=latin%2Clatin-ext' ),
			'legacy &family= base'       => array( 'https://example.org/fonts?source=custom-fonts&family=', 'https://example.org/fonts?source=custom-fonts&family=Cabin:r&subset=latin%2Clatin-ext' ),
		);
	}

	#[PHPUnit\Framework\Attributes\DataProvider( 'display_policies' )]
	public function test_native_stylesheet_display_policy( $display, $expected ) {
		\WP_Mock::userFunction( '_x', array( 'return' => 'no-subset' ) );
		\WP_Mock::onFilter( 'jetpack_fonts_font_display' )->with( 'fallback' )->reply( $display );
		\WP_Mock::userFunction( 'wp_enqueue_style', array(
			'times' => 1,
			'args'  => array( 'jetpack-custom-fonts-faces', 'https://fonts.googleapis.com/css?family=Cabin:r&subset=latin%2Clatin-ext&display=' . $expected, array(), null ),
		) );
		$this->assertTrue( $this->render_cabin( $this->make_provider() ) );
	}

	/**
	 * Each documented value is a row, since a typo in the allowlist breaks only that value.
	 */
	public static function display_policies() {
		return array(
			'fallback (default)'  => array( 'fallback', 'fallback' ),
			'swap'                => array( 'swap', 'swap' ),
			'optional'            => array( 'optional', 'optional' ),
			'block'               => array( 'block', 'block' ),
			'auto'                => array( 'auto', 'auto' ),
			'invalid -> fallback' => array( 'invalid', 'fallback' ),
		);
	}

	public function test_native_stylesheet_preconnects_to_a_filtered_font_origin() {
		\WP_Mock::userFunction( '_x', array( 'return' => 'no-subset' ) );
		\WP_Mock::userFunction( 'wp_enqueue_style', array( 'times' => 1 ) );
		\WP_Mock::onFilter( 'custom_fonts_google_fonts_api_url' )->with( 'https://fonts.googleapis.com/css' )->reply( 'https://example.org/css' );
		\WP_Mock::onFilter( 'jetpack_fonts_font_file_origin' )
			->with( '', 'https://example.org/css?family=Cabin:r&subset=latin%2Clatin-ext&display=fallback' )
			->reply( 'https://cdn.example.org' );
		$provider = $this->make_provider();
		\WP_Mock::expectFilterAdded( 'wp_resource_hints', array( $provider, 'resource_hints' ), 10, 2 );

		$this->assertTrue( $this->render_cabin( $provider ) );
		$existing = array( 'https://example.org' );
		$this->assertSame(
			array( 'https://example.org', array( 'href' => 'https://cdn.example.org', 'crossorigin' => 'anonymous' ) ),
			$provider->resource_hints( $existing, 'preconnect' )
		);
		$this->assertSame( $existing, $provider->resource_hints( $existing, 'dns-prefetch' ) );
	}

	#[PHPUnit\Framework\Attributes\DataProvider( 'stylesheet_hosts' )]
	public function test_preconnect_origin_follows_the_stylesheet_host( $endpoint, $expected_url, $expected_hints ) {
		\WP_Mock::userFunction( '_x', array( 'return' => 'no-subset' ) );
		\WP_Mock::userFunction( 'wp_enqueue_style', array(
			'times' => 1,
			'args'  => array( 'jetpack-custom-fonts-faces', $expected_url, array(), null ),
		) );
		\WP_Mock::onFilter( 'custom_fonts_google_fonts_api_url' )->with( 'https://fonts.googleapis.com/css' )->reply( $endpoint );
		$provider = $this->make_provider();

		$this->assertTrue( $this->render_cabin( $provider ) );
		$this->assertSame( $expected_hints, $provider->resource_hints( array(), 'preconnect' ) );
	}

	public static function stylesheet_hosts() {
		return array(
			// The filter's old default was protocol-relative.
			'protocol-relative Google endpoint' => array(
				'//fonts.googleapis.com/css',
				'//fonts.googleapis.com/css?family=Cabin:r&subset=latin%2Clatin-ext&display=fallback',
				array( array( 'href' => 'https://fonts.gstatic.com', 'crossorigin' => 'anonymous' ) ),
			),
			'unknown proxy'                     => array(
				'https://example.org/fonts',
				'https://example.org/fonts?family=Cabin:r&subset=latin%2Clatin-ext&display=fallback',
				array(),
			),
		);
	}

	/**
	 * WP_Styles prepends the site URL, subdirectory included, to any source that is not
	 * absolute or protocol-relative. The enqueued URL must already carry the origin.
	 */
	#[PHPUnit\Framework\Attributes\DataProvider( 'home_urls' )]
	public function test_root_relative_endpoint_resolves_against_the_origin( $home, $expected_url ) {
		\WP_Mock::userFunction( '_x', array( 'return' => 'no-subset' ) );
		\WP_Mock::userFunction( 'home_url', array( 'return' => $home ) );
		\WP_Mock::userFunction( 'wp_enqueue_style', array(
			'times' => 1,
			'args'  => array( 'jetpack-custom-fonts-faces', $expected_url, array(), null ),
		) );
		\WP_Mock::onFilter( 'custom_fonts_google_fonts_api_url' )->with( 'https://fonts.googleapis.com/css' )->reply( '/fonts-proxy/css' );
		$this->assertTrue( $this->render_cabin( $this->make_provider() ) );
	}

	public static function home_urls() {
		return array(
			'subdirectory install'  => array( 'https://example.org/wp', 'https://example.org/fonts-proxy/css?family=Cabin:r&subset=latin%2Clatin-ext&display=fallback' ),
			'subdirectory and port' => array( 'http://example.org:8080/wp/', 'http://example.org:8080/fonts-proxy/css?family=Cabin:r&subset=latin%2Clatin-ext&display=fallback' ),
		);
	}

	/**
	 * Core prints enqueued styles at wp_head priority 8. A render after that point must
	 * print the stylesheet itself; a render before it must leave printing to core.
	 */
	#[PHPUnit\Framework\Attributes\DataProvider( 'print_timings' )]
	public function test_native_stylesheet_print_timing( $head_priority, $did_actions, $expected_prints ) {
		$this->head_priority = $head_priority;
		$this->did_actions   = $did_actions;
		\WP_Mock::userFunction( '_x', array( 'return' => 'no-subset' ) );
		\WP_Mock::userFunction( 'wp_enqueue_style', array( 'times' => 1 ) );
		\WP_Mock::userFunction( 'wp_print_styles', array( 'times' => $expected_prints, 'args' => array( 'jetpack-custom-fonts-faces' ) ) );
		$this->assertTrue( $this->render_cabin( $this->make_provider() ) );
	}

	public static function print_timings() {
		return array(
			'wp_enqueue_scripts, before wp_head' => array( false, array(), 0 ),
			'inside wp_head, before core styles' => array( 5, array(), 0 ),
			'inside wp_head, after core styles'  => array( 10, array(), 1 ),
			'wp_print_styles ran before wp_head' => array( false, array( 'wp_print_styles' ), 0 ),
			'after wp_head'                      => array( false, array( 'wp_head', 'wp_print_styles' ), 1 ),
		);
	}

	private function render_cabin( $provider ) {
		return $provider->render_native_fonts( array( array( 'id' => 'Cabin', 'currentFvd' => 'n4' ) ) );
	}
}
