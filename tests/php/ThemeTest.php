<?php
/**
 * Tests for the appearance settings: colors, CSS, preview route.
 *
 * @package Graphek\CookieConsent
 */

namespace Graphek\CookieConsent\Tests;

use Graphek\CookieConsent\Frontend\ConfigBuilder;
use Graphek\CookieConsent\Frontend\Theme;
use Graphek\CookieConsent\Settings\Defaults;
use Graphek\CookieConsent\Settings\Settings;
use WP_REST_Request;
use WP_UnitTestCase;

final class ThemeTest extends WP_UnitTestCase {

	private const PREVIEW = '/graphek-cookie-consent/v1/preview';

	public function set_up(): void {
		parent::set_up();
		delete_option( Settings::OPTION );

		global $wp_rest_server;
		$wp_rest_server = new \WP_REST_Server(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Fresh REST server per test.
		do_action( 'rest_api_init', $wp_rest_server );
	}

	public function tear_down(): void {
		global $wp_rest_server;
		$wp_rest_server = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Reset REST server.
		parent::tear_down();
	}

	/**
	 * Settings with changed layout values.
	 *
	 * @param array<string, mixed> $layout Layout values.
	 * @return array<string, mixed>
	 */
	private function settings( array $layout = array() ): array {
		$settings = Defaults::get();

		// Most tests cover the dark colors, which are off by default.
		$settings['layout'] = array_replace_recursive( $settings['layout'], array( 'dark_mode' => true ), $layout );

		return ( new Settings() )->sanitize( $settings );
	}

	public function test_colors_are_normalized_and_invalid_values_fall_back(): void {
		$result = ( new Settings() )->sanitize(
			array(
				'layout' => array(
					'colors' => array(
						'light' => array(
							'background' => '#ABC',
							'text'       => 'red',
							'accent'     => '#C0392B',
							'secondary'  => array( '#000000' ),
						),
						'dark'  => 'not an array',
					),
				),
			)
		);

		$this->assertSame(
			array(
				'background'  => '#aabbcc',
				'text'        => Defaults::COLORS_LIGHT['text'],
				'accent'      => '#c0392b',
				'accent_text' => Defaults::COLORS_LIGHT['accent_text'],
				'secondary'   => Defaults::COLORS_LIGHT['secondary'],
			),
			$result['layout']['colors']['light']
		);
		$this->assertSame( Defaults::COLORS_DARK, $result['layout']['colors']['dark'] );
	}

	public function test_style_options_are_sanitized(): void {
		$result = ( new Settings() )->sanitize(
			array(
				'layout' => array(
					'radius'       => 'huge',
					'dark_mode'    => '',
					'inherit_font' => '1',
				),
			)
		);

		$this->assertSame( 'medium', $result['layout']['radius'] );
		$this->assertFalse( $result['layout']['dark_mode'] );
		$this->assertTrue( $result['layout']['inherit_font'] );
	}

	public function test_css_sets_the_library_properties(): void {
		$css = Theme::css(
			$this->settings(
				array(
					'colors' => array(
						'light' => array(
							'background' => '#ffffff',
							'text'       => '#000000',
							'accent'     => '#c0392b',
						),
					),
					'radius' => 'large',
				)
			)
		);

		$this->assertStringStartsWith( '#cc-main{', $css );
		$this->assertStringContainsString( '--cc-bg:#ffffff;', $css );
		$this->assertStringContainsString( '--cc-primary-color:#000000;', $css );
		$this->assertStringContainsString( '--cc-btn-primary-bg:#c0392b;', $css );
		// Hover: 20 % darker.
		$this->assertStringContainsString( '--cc-btn-primary-hover-bg:' . Theme::mix( '#c0392b', '#000000', 0.2 ), $css );
		$this->assertStringContainsString( '--cc-modal-border-radius:16px', $css );
		$this->assertStringContainsString( '--cc-btn-border-radius:2em', $css );
		$this->assertStringContainsString( '.graphek-cc-form-notice,.graphek-cc-dialog,.graphek-cc-floating,.graphek-cc-cookie-list{--graphek-cc-bg:#ffffff;', $css );
		// Same hover as the banner buttons, for the button under [graphek_cookie_list].
		$this->assertStringContainsString( '--graphek-cc-accent-hover:' . Theme::mix( '#c0392b', '#000000', 0.2 ) . ';', $css );
	}

	public function test_dark_mode_is_off_by_default(): void {
		$this->assertFalse( Defaults::get()['layout']['dark_mode'] );
		$this->assertStringNotContainsString( 'prefers-color-scheme', Theme::css( ( new Settings() )->sanitize( Defaults::get() ) ) );
	}

	public function test_css_follows_the_system_scheme_on_the_site(): void {
		$css = Theme::css( $this->settings() );

		$this->assertStringContainsString(
			'@media (prefers-color-scheme:dark){#cc-main{color-scheme:dark;--cc-bg:' . Defaults::COLORS_DARK['background'] . ';',
			$css
		);
		$this->assertStringContainsString( '#cc-main{font-family:inherit}', $css );
		$this->assertStringContainsString(
			'.graphek-cc-floating,.graphek-cc-cookie-list{--graphek-cc-bg:' . Defaults::COLORS_DARK['background'] . ';',
			$css
		);
	}

	public function test_css_without_dark_mode_and_site_font(): void {
		$css = Theme::css(
			$this->settings(
				array(
					'dark_mode'    => false,
					'inherit_font' => false,
				)
			)
		);

		$this->assertStringNotContainsString( 'prefers-color-scheme', $css );
		$this->assertStringNotContainsString( Defaults::COLORS_DARK['background'], $css );
		$this->assertStringNotContainsString( 'font-family', $css );
	}

	public function test_preview_css_fixes_the_scheme(): void {
		$settings = $this->settings();

		$light = Theme::css( $settings, 'light' );
		$dark  = Theme::css( $settings, 'dark' );

		$this->assertStringNotContainsString( Defaults::COLORS_DARK['background'], $light );
		$this->assertStringNotContainsString( 'prefers-color-scheme', $dark );
		// The dark rules come after the light ones and win.
		$this->assertGreaterThan(
			strpos( $dark, '--cc-bg:' . Defaults::COLORS_LIGHT['background'] ),
			strpos( $dark, '#cc-main{color-scheme:dark;--cc-bg:' . Defaults::COLORS_DARK['background'] )
		);

		$this->assertSame( $light, Theme::css( $this->settings( array( 'dark_mode' => false ) ), 'dark' ) );
	}

	public function test_secondary_text_keeps_aa_contrast(): void {
		// Default light colors: faded by 30 % (library default) the footer text would reach
		// only 4.48:1 on the secondary color.
		$css = Theme::css( $this->settings(), 'light' );

		preg_match( '/--cc-footer-color:(#[0-9a-f]{6})/', $css, $footer );
		preg_match( '/--cc-secondary-color:(#[0-9a-f]{6})/', $css, $secondary );

		$this->assertSame( $footer[1], $secondary[1] );
		$this->assertGreaterThanOrEqual( 4.5, $this->contrast( $footer[1], Defaults::COLORS_LIGHT['secondary'] ) );
		$this->assertGreaterThanOrEqual( 4.5, $this->contrast( $footer[1], Defaults::COLORS_LIGHT['background'] ) );
		$this->assertNotSame( Defaults::COLORS_LIGHT['text'], $footer[1] );

		// Text without enough contrast itself: no fading at all.
		$css = Theme::css(
			$this->settings(
				array(
					'colors' => array(
						'light' => array(
							'background' => '#ffffff',
							'text'       => '#999999',
						),
					),
				)
			),
			'light'
		);

		$this->assertStringContainsString( '--cc-secondary-color:#999999', $css );
	}

	public function test_scrollbar_follows_the_theme(): void {
		$css = Theme::css( $this->settings(), 'dark' );

		$this->assertStringContainsString( '--cc-webkit-scrollbar-bg:' . Theme::mix( Defaults::COLORS_DARK['background'], Defaults::COLORS_DARK['text'], 0.15 ), $css );
	}

	/**
	 * Contrast ratio (WCAG 2.x).
	 *
	 * @param string $a Color.
	 * @param string $b Color.
	 */
	private function contrast( string $a, string $b ): float {
		$values = array( Theme::luminance( $a ), Theme::luminance( $b ) );

		return ( max( $values ) + 0.05 ) / ( min( $values ) + 0.05 );
	}

	public function test_mix_and_luminance(): void {
		$this->assertSame( '#808080', Theme::mix( '#000000', '#ffffff', 0.5 ) );
		$this->assertSame( '#000000', Theme::mix( '#000000', '#ffffff', 0.0 ) );
		$this->assertEqualsWithDelta( 1.0, Theme::luminance( '#ffffff' ), 0.0001 );
		$this->assertEqualsWithDelta( 0.0, Theme::luminance( '#000000' ), 0.0001 );
	}

	public function test_placeholders_get_the_theme(): void {
		$embeds = ( new ConfigBuilder() )->embeds( $this->settings( array( 'radius' => 'none' ) ), 'en' );

		$this->assertSame(
			array(
				'background' => Defaults::COLORS_LIGHT['background'],
				'text'       => Defaults::COLORS_LIGHT['text'],
				'accent'     => Defaults::COLORS_LIGHT['accent'],
				'accentText' => Defaults::COLORS_LIGHT['accent_text'],
				'secondary'  => Defaults::COLORS_LIGHT['secondary'],
			),
			$embeds['theme']['light']
		);
		$this->assertSame( Defaults::COLORS_DARK['background'], $embeds['theme']['dark']['background'] );
		$this->assertSame( '0', $embeds['theme']['radius'] );

		$embeds = ( new ConfigBuilder() )->embeds( $this->settings( array( 'dark_mode' => false ) ), 'en' );

		$this->assertNull( $embeds['theme']['dark'] );
	}

	public function test_frontend_prints_the_theme_css(): void {
		update_option( Settings::OPTION, $this->settings( array( 'colors' => array( 'light' => array( 'accent' => '#123456' ) ) ) ) );

		do_action( 'wp_enqueue_scripts' );

		$this->assertStringContainsString(
			'--cc-btn-primary-bg:#123456',
			implode( '', (array) wp_styles()->get_data( 'graphek-cookie-consent', 'after' ) )
		);
	}

	public function test_preview_requires_manage_options(): void {
		$request = new WP_REST_Request( 'POST', self::PREVIEW );
		$request->set_body_params( array( 'settings' => Defaults::get() ) );

		$this->assertSame( 401, rest_do_request( $request )->get_status() );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( 403, rest_do_request( $request )->get_status() );
	}

	public function test_preview_returns_config_and_css_without_saving(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$settings                                       = Defaults::get();
		$settings['layout']['colors']['dark']['accent'] = '#ABCDEF';
		$settings['texts']['en_US']['consent_title']    = 'Preview <script>x</script>';
		$settings['layout']['consent_layout']           = 'cloud';
		$settings['layout']['dark_mode']                = true;

		$request = new WP_REST_Request( 'POST', self::PREVIEW );
		$request->set_body_params(
			array(
				'settings' => $settings,
				'language' => 'en_US',
				'scheme'   => 'dark',
			)
		);
		$response = rest_do_request( $request );
		$data     = $response->get_data();

		$this->assertSame( 200, $response->get_status() );
		$this->assertStringContainsString( '--cc-btn-primary-bg:#abcdef', $data['css'] );
		$this->assertStringNotContainsString( 'prefers-color-scheme', $data['css'] );
		$this->assertSame( 'cloud', $data['config']['guiOptions']['consentModal']['layout'] );
		$this->assertSame( 'Preview', $data['config']['language']['translations']['en_US']['consentModal']['title'] );
		$this->assertStringNotContainsString( '<script>', wp_json_encode( $data['config'] ) );
		$this->assertFalse( get_option( Settings::OPTION ) );
	}

	public function test_preview_rejects_languages_of_other_sites(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$request = new WP_REST_Request( 'POST', self::PREVIEW );
		$request->set_body_params(
			array(
				'settings' => Defaults::get(),
				'language' => 'fr_FR',
			)
		);

		$this->assertSame( 400, rest_do_request( $request )->get_status() );
	}

	public function test_preview_rejects_unknown_schemes(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$request = new WP_REST_Request( 'POST', self::PREVIEW );
		$request->set_body_params(
			array(
				'settings' => Defaults::get(),
				'scheme'   => 'sepia',
			)
		);

		$this->assertSame( 400, rest_do_request( $request )->get_status() );
	}
}
