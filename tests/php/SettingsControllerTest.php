<?php
/**
 * Tests for the settings REST endpoint.
 *
 * @package Graphek\CookieConsent
 */

namespace Graphek\CookieConsent\Tests;

use Graphek\CookieConsent\Settings\Defaults;
use Graphek\CookieConsent\Settings\Settings;
use WP_REST_Request;
use WP_UnitTestCase;

final class SettingsControllerTest extends WP_UnitTestCase {

	private const ROUTE = '/graphek-cookie-consent/v1/settings';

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

	public function test_anonymous_and_editors_are_rejected(): void {
		$this->assertSame( 401, rest_do_request( new WP_REST_Request( 'GET', self::ROUTE ) )->get_status() );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( 403, rest_do_request( new WP_REST_Request( 'GET', self::ROUTE ) )->get_status() );
	}

	public function test_admin_can_read_and_update(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$settings                                    = rest_do_request( new WP_REST_Request( 'GET', self::ROUTE ) )->get_data();
		$settings['texts']['en_US']['consent_title'] = 'Cookies? <em>Gern.</em>';

		$request = new WP_REST_Request( 'POST', self::ROUTE );
		$request->set_body_params(
			array(
				'settings'      => $settings,
				'bump_revision' => true,
			)
		);
		$response = rest_do_request( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'Cookies? Gern.', $response->get_data()['texts']['en_US']['consent_title'] );
		$this->assertSame( 2, ( new Settings() )->get()['revision'] );
	}

	public function test_the_settings_page_gets_the_stored_settings_without_the_filter(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		add_filter(
			'graphek_cc_settings',
			static function ( array $settings ): array {
				$settings['general']['cookie_name'] = 'from_code';

				return $settings;
			}
		);

		$settings = rest_do_request( new WP_REST_Request( 'GET', self::ROUTE ) )->get_data();

		$this->assertSame( Defaults::get()['general']['cookie_name'], $settings['general']['cookie_name'] );
		$this->assertSame( 'from_code', ( new Settings() )->get()['general']['cookie_name'] );
	}

	public function test_missing_settings_param_is_rejected(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$this->assertSame( 400, rest_do_request( new WP_REST_Request( 'POST', self::ROUTE ) )->get_status() );
	}
}
