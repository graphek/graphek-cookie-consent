<?php
/**
 * Tests for the frontend output.
 *
 * @package Graphek\CookieConsent
 */

namespace Graphek\CookieConsent\Tests;

use Graphek\CookieConsent\Frontend\ConfigBuilder;
use Graphek\CookieConsent\Frontend\Frontend;
use Graphek\CookieConsent\Frontend\LegacyCookie;
use Graphek\CookieConsent\Frontend\Optimizers;
use Graphek\CookieConsent\Settings\Settings;
use WP_UnitTestCase;

final class FrontendTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		delete_option( Settings::OPTION );
		$this->reset_assets();
	}

	public function tear_down(): void {
		$this->reset_assets();
		parent::tear_down();
	}

	public function test_enqueues_deferred_script_with_inline_config(): void {
		$this->enqueue();

		$this->assertTrue( wp_script_is( Frontend::HANDLE, 'enqueued' ) );
		$this->assertTrue( wp_style_is( Frontend::HANDLE, 'enqueued' ) );
		$this->assertSame( 'defer', wp_scripts()->get_data( Frontend::HANDLE, 'strategy' ) );

		$inline = $this->inline_config();
		$this->assertSame( 1, preg_match( '/^window\.graphekCookieConsentData = (\{.*\});$/m', $inline, $matches ) );

		$data = json_decode( $matches[1], true );
		$this->assertSame( 1, $data['config']['revision'] );
		$this->assertSame( 'graphek_cc', $data['config']['cookie']['name'] );
	}

	/**
	 * @dataProvider request_methods
	 */
	public function test_marks_pages_that_answer_a_form( string $method, bool $post ): void {
		// The test case restores $_SERVER.
		$_SERVER['REQUEST_METHOD'] = $method;

		$this->enqueue();

		$this->assertStringContainsString( '"withdrawal":' . wp_json_encode( array( 'post' => $post ) ), $this->inline_config() );
	}

	/**
	 * @return array<string, array{string, bool}>
	 */
	public static function request_methods(): array {
		return array(
			'page view' => array( 'GET', false ),
			'form'      => array( 'POST', true ),
		);
	}

	public function test_inline_config_cannot_break_out_of_the_script_tag(): void {
		add_filter(
			'graphek_cc_config',
			static function ( array $config ): array {
				$config['language']['translations']['de']['consentModal']['title'] = '</script><script>alert(1)</script>';
				return $config;
			}
		);

		$this->enqueue();

		$inline = $this->inline_config();
		$this->assertStringNotContainsString( '</script>', $inline );
		$this->assertStringContainsString( '\\u003C/script\\u003E', $inline );
	}

	public function test_disabled_banner_enqueues_nothing(): void {
		update_option(
			Settings::OPTION,
			array( 'general' => array( 'enabled' => false ) )
		);

		$this->enqueue();

		$this->assertFalse( wp_script_is( Frontend::HANDLE, 'enqueued' ) );
	}

	public function test_enabled_filter_can_suppress_output(): void {
		add_filter( 'graphek_cc_enabled', '__return_false' );

		$this->enqueue();

		$this->assertFalse( wp_script_is( Frontend::HANDLE, 'enqueued' ) );
	}

	public function test_editors_show_no_banner_but_the_settings_button(): void {
		$_GET['is-editor-iframe'] = '1';
		wp_set_current_user( self::factory()->user->create() );

		$this->enqueue();
		$button = do_shortcode( '[graphek_cookie_settings]' );
		unset( $_GET['is-editor-iframe'] );

		$this->assertFalse( wp_script_is( Frontend::HANDLE, 'enqueued' ) );
		$this->assertTrue( wp_style_is( Frontend::HANDLE, 'enqueued' ), 'styles of the shortcodes' );
		$this->assertStringContainsString( '<button', $button );
	}

	public function test_the_legacy_cookie_script_is_printed_only_when_turned_on(): void {
		$print  = static function ( array $general ): string {
			update_option( Settings::OPTION, array( 'general' => $general ) );
			ob_start();
			( new LegacyCookie( new Settings() ) )->print();
			return (string) ob_get_clean();
		};
		$legacy = array(
			'enabled'    => true,
			'revision'   => 1,
			'categories' => array( 'marketing' => 'ads' ),
		);

		$this->assertSame( '', $print( array() ) );
		$this->assertSame(
			'',
			$print(
				array(
					'enabled'       => false,
					'legacy_cookie' => $legacy,
				)
			)
		);

		$html = $print( array( 'legacy_cookie' => $legacy ) );

		$this->assertStringContainsString( 'id="graphek-cookie-consent-legacy-cookie"', $html );
		$this->assertStringContainsString( 'data-cfasync="false"', $html );
		$this->assertStringContainsString( 'function graphekCcReadConsent( cookie, revision )', $html );
		$this->assertStringNotContainsString( 'Not bundled', $html );
		$this->assertStringContainsString(
			'graphekCcLegacyCookie({"name":"cc_cookie","revision":1,"categories":{"necessary":["necessary"],"analytics":["analytics"],"ads":["marketing"],"external":["external"]},"services":{},"cookie":"graphek_cc","cookieRevision":1});',
			$html
		);
	}

	public function test_the_legacy_cookie_knows_the_optional_services(): void {
		$service  = static fn( string $id, string $category, bool $enabled = true ): array => array(
			'id'       => $id,
			'category' => $category,
			'name'     => $id,
			'enabled'  => $enabled,
		);
		$settings = ( new Settings() )->sanitize(
			array(
				'general'  => array( 'legacy_cookie' => array( 'enabled' => true ) ),
				'services' => array(
					$service( 'login', 'necessary' ),
					$service( 'ads', 'marketing' ),
					$service( 'pixel', 'marketing' ),
					$service( 'old', 'marketing', false ),
				),
			)
		);

		$this->assertEquals( (object) array( 'marketing' => array( 'ads', 'pixel' ) ), LegacyCookie::data( $settings )['services'] );
	}

	public function test_categories_sharing_a_previous_name_are_grouped(): void {
		$settings = ( new Settings() )->sanitize(
			array(
				'general' => array(
					'legacy_cookie' => array(
						'enabled'    => true,
						'categories' => array(
							'marketing' => 'ads',
							'external'  => 'ads',
						),
					),
				),
			)
		);

		$this->assertSame( array( 'marketing', 'external' ), LegacyCookie::data( $settings )['categories']['ads'] );
	}

	public function test_performance_plugins_leave_the_banner_alone(): void {
		$this->enqueue();

		$html = get_echo( 'wp_print_scripts', array( Frontend::HANDLE ) );
		$this->assertSame( 2, substr_count( $html, '<script data-cfasync="false" ' ), 'configuration and bundle' );
		$this->assertSame( '<script src="x"></script>', ( new Optimizers() )->mark( '<script src="x"></script>', 'other' ) );
		$this->assertSame( array( 'jquery', Frontend::HANDLE ), apply_filters( 'rocket_delay_js_exclusions', array( 'jquery' ) ) );
	}

	private function enqueue(): void {
		( new Frontend( new Settings(), new ConfigBuilder() ) )->enqueue();
	}

	private function inline_config(): string {
		return (string) wp_scripts()->get_inline_script_data( Frontend::HANDLE, 'before' );
	}

	private function reset_assets(): void {
		$GLOBALS['wp_scripts'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Fresh script registry per test.
		$GLOBALS['wp_styles']  = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Fresh style registry per test.
	}
}
