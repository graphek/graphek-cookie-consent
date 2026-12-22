<?php
/**
 * Tests for the REST endpoints of the privacy check.
 *
 * @package Graphek\CookieConsent
 */

namespace Graphek\CookieConsent\Tests;

use Graphek\CookieConsent\Settings\Settings;
use WP_REST_Request;
use WP_UnitTestCase;

final class ScanControllerTest extends WP_UnitTestCase {

	private const ROUTE = '/graphek-cookie-consent/v1/scan';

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

	private function scan( string $url ): \WP_REST_Response {
		$request = new WP_REST_Request( 'POST', self::ROUTE );
		$request->set_body_params( array( 'url' => $url ) );

		return rest_do_request( $request );
	}

	public function test_only_administrators_may_scan(): void {
		$requested = false;
		add_filter(
			'pre_http_request',
			static function () use ( &$requested ) {
				$requested = true;
				return false;
			}
		);

		$this->assertSame( 401, $this->scan( '/' )->get_status() );
		$this->assertSame( 401, rest_do_request( new WP_REST_Request( 'GET', self::ROUTE . '/pages' ) )->get_status() );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( 403, $this->scan( '/' )->get_status() );
		$this->assertFalse( $requested );
	}

	public function test_a_page_of_the_site_is_scanned(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$requested = array();
		add_filter(
			'pre_http_request',
			static function ( $pre, $args, $url ) use ( &$requested ) {
				$requested[] = array( $url, $args['cookies'] ?? array() );

				return array(
					'headers'  => array(),
					'body'     => '<script src="https://www.googletagmanager.com/gtag/js?id=G-1"></script><link rel="stylesheet" href="https://fonts.googleapis.com/css?family=Roboto">',
					'response' => array(
						'code'    => 200,
						'message' => 'OK',
					),
					'cookies'  => array(),
				);
			},
			10,
			3
		);

		$response = $this->scan( '/kontakt/' );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( array( home_url( '/kontakt/' ), array() ) ), $requested );
		$this->assertSame( 'google-analytics', $response->get_data()['unblocked'][0]['template'] );
		$this->assertSame( 'font', $response->get_data()['resources'][0]['tag'] );
	}

	public function test_other_hosts_are_refused_with_a_client_error(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$response = $this->scan( 'https://example.net/' );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'graphek_cc_foreign_url', $response->get_data()['code'] );
	}

	public function test_a_page_that_cannot_be_loaded_is_a_server_side_error(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		add_filter( 'pre_http_request', static fn() => new \WP_Error( 'http_request_failed', 'cURL error 28' ) );

		$response = $this->scan( '/' );

		$this->assertSame( 502, $response->get_status() );
		$this->assertSame( 'http_request_failed', $response->get_data()['code'] );
	}

	public function test_suggested_pages_are_published_and_listed_once(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$privacy = self::factory()->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => 'Datenschutz & Cookies',
			)
		);
		$draft   = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'draft',
			)
		);
		$secret  = self::factory()->post->create(
			array(
				'post_type'     => 'page',
				'post_password' => 'x',
			)
		);
		$post    = self::factory()->post->create( array( 'post_title' => 'News' ) );
		update_option( 'wp_page_for_privacy_policy', $privacy );
		( new Settings() )->save( array( 'general' => array( 'imprint_page_id' => $draft ) ) );

		$pages = rest_do_request( new WP_REST_Request( 'GET', self::ROUTE . '/pages' ) )->get_data();
		$urls  = array_column( $pages, 'url' );

		$this->assertSame( home_url( '/' ), $urls[0] );
		$this->assertSame( get_permalink( $privacy ), $urls[1] );
		$this->assertSame( 'Datenschutz & Cookies', $pages[1]['title'] );
		$this->assertSame( get_permalink( $post ), $urls[2] );
		$this->assertNotContains( get_permalink( $draft ), $urls );
		$this->assertNotContains( get_permalink( $secret ), $urls );
		$this->assertSame( $urls, array_values( array_unique( $urls ) ) );
	}
}
