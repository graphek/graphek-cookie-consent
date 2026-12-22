<?php
/**
 * Tests for the code of services: sanitizing, who may change it and the blocked output.
 *
 * @package Graphek\CookieConsent
 */

namespace Graphek\CookieConsent\Tests;

use Graphek\CookieConsent\Management\Manager;
use Graphek\CookieConsent\Services\Snippets;
use Graphek\CookieConsent\Services\Templates;
use Graphek\CookieConsent\Settings\Settings;
use WP_UnitTestCase;

final class ServiceCodeTest extends WP_UnitTestCase {

	private Settings $settings;

	public function set_up(): void {
		parent::set_up();
		delete_option( Settings::OPTION );
		$this->settings = new Settings();
		$admin          = self::factory()->user->create( array( 'role' => 'administrator' ) );

		// On multisite only super admins may add unfiltered HTML.
		if ( is_multisite() ) {
			grant_super_admin( $admin );
		}

		wp_set_current_user( $admin );
	}

	/**
	 * A custom service with code.
	 *
	 * @param string $code     Code.
	 * @param string $category Category ID.
	 * @return array<string, mixed>
	 */
	private static function service( string $code, string $category = 'analytics' ): array {
		return array(
			'id'       => 'chat',
			'enabled'  => true,
			'category' => $category,
			'name'     => 'Chat',
			'code'     => $code,
		);
	}

	public function test_code_is_kept_as_entered_without_a_script_wrapper(): void {
		$saved = $this->settings->save( array( 'services' => array( self::service( "  <script>\r\nwindow.chat = 1;\r\n</script>  " ) ) ) );

		$this->assertSame( 'window.chat = 1;', $saved['services'][0]['code'] );

		$saved = $this->settings->save( array( 'services' => array( self::service( "<script type='text/javascript'>window.chat = 2;</script>" ) ) ) );

		$this->assertSame( 'window.chat = 2;', $saved['services'][0]['code'] );

		// Not unwrapped when a src or type would be lost: reported as markup instead.
		foreach ( array( '<script src="https://chat.example.com/w.js"></script>', '<script type="module">import "x";</script>', "<script>a();</script>\n<script>b();</script>" ) as $markup ) {
			$saved = $this->settings->save( array( 'services' => array( self::service( $markup ) ) ) );

			$this->assertSame( $markup, $saved['services'][0]['code'] );
			$this->assertTrue( Settings::code_is_markup( $saved['services'][0]['code'] ) );
		}

		$saved = $this->settings->save( array( 'services' => array( self::service( str_repeat( 'a', Settings::MAX_CODE_LENGTH + 10 ) ) ) ) );

		$this->assertSame( Settings::MAX_CODE_LENGTH, strlen( $saved['services'][0]['code'] ) );
	}

	public function test_only_users_with_unfiltered_html_change_the_code(): void {
		$this->settings->save( array( 'services' => array( self::service( 'window.a = 1;' ) ) ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );

		$changed = $this->settings->save( array( 'services' => array( self::service( 'window.b = 2;' ) ) ) );
		$this->assertSame( 'window.a = 1;', $changed['services'][0]['code'] );

		$added = $this->settings->save(
			array(
				'services' => array(
					self::service( 'window.a = 1;' ),
					array( 'id' => 'other' ) + self::service( 'window.c = 3;' ),
				),
			)
		);
		$this->assertSame( '', $added['services'][1]['code'] );
	}

	public function test_agents_without_unfiltered_html_get_an_error(): void {
		$manager = new Manager( $this->settings );
		$manager->add_service( '', self::service( 'window.a = 1;' ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );

		$result = $manager->update_service( 'chat', array( 'code' => 'window.b = 2;' ) );

		$this->assertSame( 'graphek_cc_code_not_allowed', $result->get_error_code() );

		// The stored code sent back unchanged, only in another form, is no change.
		$this->assertIsArray( $manager->update_service( 'chat', array( 'code' => "<script>\r\nwindow.a = 1;</script>" ) ) );

		// Other fields stay changeable.
		$renamed = $manager->update_service( 'chat', array( 'name' => 'Support chat' ) );

		$this->assertSame( 'Support chat', $renamed['service']['name'] );
		$this->assertSame( 'window.a = 1;', $renamed['service']['code'] );
	}

	/**
	 * A Matomo service.
	 *
	 * @param string $url  Matomo URL.
	 * @param string $site Site ID.
	 * @return array<string, mixed>
	 */
	private static function matomo( string $url, string $site = '1' ): array {
		return array(
			'id'       => 'stats',
			'template' => 'matomo',
			'enabled'  => true,
			'category' => 'analytics',
			'name'     => 'Matomo',
			'params'   => array(
				'tracker_url' => $url,
				'site_id'     => $site,
			),
		);
	}

	public function test_only_users_with_unfiltered_html_change_parameters_that_load_code(): void {
		$this->settings->save( array( 'services' => array( self::matomo( 'https://stats.example.org/' ) ) ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );

		$container = array(
			'id'       => 'tags',
			'template' => 'google-tag-manager',
			'params'   => array( 'container_id' => 'GTM-ABCD123' ),
		) + self::matomo( '' );
		$saved     = $this->settings->save( array( 'services' => array( self::matomo( 'https://evil.example.com/', '2' ), $container ) ) );

		$this->assertSame( 'https://stats.example.org/', $saved['services'][0]['params']['tracker_url'] );
		$this->assertSame( '2', $saved['services'][0]['params']['site_id'], 'Other parameters stay changeable.' );
		$this->assertSame( '', $saved['services'][1]['params']['container_id'] );

		// The same ID with another template takes over nothing.
		$saved = $this->settings->save( array( 'services' => array( array( 'id' => 'stats' ) + $container ) ) );

		$this->assertSame( array( 'container_id' => '' ), $saved['services'][0]['params'] );
	}

	public function test_built_in_parameters_that_load_code_stay_protected_in_filtered_templates(): void {
		add_filter(
			'graphek_cc_service_templates',
			static function ( array $templates ): array {
				$templates['matomo']['params'] = array(
					'tracker_url' => array( 'type' => 'url' ),
					'site_id'     => array(),
				);
				$templates['own']              = array( 'params' => array( 'src' => array( 'loads_code' => true ) ) );

				return $templates;
			}
		);

		$this->assertSame( array( 'tracker_url' ), Templates::code_params( 'matomo' ) );
		$this->assertSame( array( 'container_id' ), Templates::code_params( 'google-tag-manager' ) );
		$this->assertSame( array( 'hub_id' ), Templates::code_params( 'hubspot' ) );
		$this->assertSame( array( 'src' ), Templates::code_params( 'own' ) );
		$this->assertSame( array(), Templates::code_params( 'google-analytics' ) );
	}

	public function test_agents_without_unfiltered_html_cannot_change_parameters_that_load_code(): void {
		$manager = new Manager( $this->settings );
		$this->assertIsArray( $manager->add_service( 'matomo', array( 'params' => array( 'tracker_url' => 'https://stats.example.org/' ) ) ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );

		$changed = $manager->update_service( 'matomo', array( 'params' => array( 'tracker_url' => 'https://evil.example.com/' ) ) );
		$added   = $manager->add_service( 'google-tag-manager', array( 'params' => array( 'container_id' => 'GTM-ABCD123' ) ) );

		$this->assertSame( 'graphek_cc_code_not_allowed', $changed->get_error_code() );
		$this->assertSame( 'graphek_cc_code_not_allowed', $added->get_error_code() );

		// Everything else works, also with the stored URL sent back.
		$this->assertIsArray(
			$manager->update_service(
				'matomo',
				array(
					'params' => array(
						'tracker_url' => 'https://stats.example.org/',
						'site_id'     => '3',
					),
				)
			)
		);
		$this->assertIsArray( $manager->add_service( 'google-tag-manager' ) );
		$this->assertIsArray( $manager->add_service( 'google-analytics', array( 'params' => array( 'measurement_id' => 'G-ABC123DEF4' ) ) ) );
	}

	public function test_markup_is_rejected_reported_and_not_printed(): void {
		$manager = new Manager( $this->settings );
		$markup  = '<script src="https://chat.example.com/w.js"></script>';

		$this->assertSame( 'graphek_cc_invalid_code', $manager->add_service( '', self::service( $markup ) )->get_error_code() );

		// Stored through the settings page, which does not reject.
		$this->settings->save( array( 'services' => array( self::service( $markup ) ) ) );

		$this->assertContains( 'invalid_code', array_column( $manager->warnings( $this->settings->get() ), 'code' ) );

		ob_start();
		( new Snippets( $this->settings ) )->print_code();
		$this->assertSame( '', ob_get_clean() );
	}

	public function test_code_is_printed_blocked_and_cannot_end_its_element(): void {
		$this->settings->save( array( 'services' => array( self::service( 'var s = "</script><SCRIPT>alert(1)</script>"; // <!-- x' ) ) ) );

		ob_start();
		( new Snippets( $this->settings ) )->print_code();
		$html = (string) ob_get_clean();

		$this->assertSame( 1, substr_count( $html, '<script' ) );
		$this->assertSame( 1, substr_count( $html, '</script>' ) );
		$this->assertStringContainsString( 'type="text/plain"', $html );
		$this->assertStringContainsString( 'data-category="analytics"', $html );
		$this->assertStringContainsString( 'data-service="chat"', $html );
		$this->assertStringContainsString( '</\\u0073cript><\\u0053CRIPT>alert(1)</\\u0073cript>', $html );
		$this->assertStringContainsString( '<\\u0021-- x', $html );
	}

	public function test_no_code_for_disabled_services_or_without_banner(): void {
		$service            = self::service( 'window.a = 1;' );
		$service['enabled'] = false;
		$this->settings->save( array( 'services' => array( $service ) ) );

		ob_start();
		( new Snippets( $this->settings ) )->print_code();
		$this->assertSame( '', ob_get_clean() );

		$this->settings->save( array( 'services' => array( self::service( 'window.a = 1;' ) ) ) );
		add_filter( 'graphek_cc_enabled', '__return_false' );

		ob_start();
		( new Snippets( $this->settings ) )->print_code();
		$this->assertSame( '', ob_get_clean() );
	}

	public function test_template_code_is_previewed_with_placeholders(): void {
		$this->assertSame(
			"<script src=\"https://www.googletagmanager.com/gtm.js?id=__GRAPHEK_CC_measurement_id__\"></script>\n<script>\nwindow.dataLayer = window.dataLayer || [];\nfunction gtag(){dataLayer.push(arguments);}\ngtag('js', new Date());\ngtag('config', \"__GRAPHEK_CC_measurement_id__\");\n</script>",
			Snippets::preview( 'google-analytics' )
		);
		// Readable: "/" unescaped, the URL parameter with its trailing slash.
		$this->assertStringContainsString( 'var u="__GRAPHEK_CC_tracker_url__/";', Snippets::preview( 'matomo' ) );
		$this->assertStringContainsString( '<script id="hs-script-loader" src="https://js.hs-scripts.com/__GRAPHEK_CC_hub_id__.js"></script>', Snippets::preview( 'hubspot' ) );
		// Templates without code.
		$this->assertSame( '', Snippets::preview( 'youtube' ) );
	}
}
