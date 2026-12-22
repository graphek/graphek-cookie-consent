<?php
/**
 * Tests for the consent log.
 *
 * @package Graphek\CookieConsent
 */

namespace Graphek\CookieConsent\Tests;

use Graphek\CookieConsent\ConsentLog\Exporter;
use Graphek\CookieConsent\ConsentLog\Maintenance;
use Graphek\CookieConsent\ConsentLog\RateLimiter;
use Graphek\CookieConsent\ConsentLog\Store;
use Graphek\CookieConsent\Frontend\ConfigBuilder;
use Graphek\CookieConsent\Settings\Settings;
use WP_REST_Request;
use WP_UnitTestCase;

final class ConsentLogTest extends WP_UnitTestCase {

	private const ROUTE = '/graphek-cookie-consent/v1/consent';

	private const LOG_ROUTE = '/graphek-cookie-consent/v1/consent-log';

	private const CONSENT_ID = '3f1c2a4b-5d6e-4f70-8a9b-0c1d2e3f4a5b';

	/**
	 * A consent time as CookieConsent writes it (toISOString), relative to now.
	 *
	 * @param int $offset Seconds from now.
	 */
	private static function time( int $offset = -60 ): string {
		return gmdate( 'Y-m-d\TH:i:s', time() + $offset ) . '.123Z';
	}

	public function set_up(): void {
		parent::set_up();
		$this->remote_addr = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Restored in tear_down().

		// The log needs a real table: WP_UnitTestCase turns CREATE TABLE into temporary
		// tables, which dbDelta() cannot see. Rows are still rolled back after each test.
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		Store::install();

		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', Store::table() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		update_option(
			Settings::OPTION,
			array(
				'services' => array(
					array(
						'id'       => 'youtube',
						'enabled'  => true,
						'category' => 'external',
						'name'     => 'YouTube',
					),
					array(
						'id'       => 'ga',
						'enabled'  => true,
						'category' => 'analytics',
						'name'     => 'Google Analytics',
					),
				),
			)
		);

		global $wp_rest_server;
		$wp_rest_server = new \WP_REST_Server(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Fresh REST server per test.
		do_action( 'rest_api_init', $wp_rest_server );
	}

	/**
	 * REMOTE_ADDR before the test.
	 *
	 * @var string|null
	 */
	private ?string $remote_addr = null;

	public function tear_down(): void {
		if ( null === $this->remote_addr ) {
			unset( $_SERVER['REMOTE_ADDR'] );
		} else {
			$_SERVER['REMOTE_ADDR'] = $this->remote_addr;
		}

		global $wp_rest_server;
		$wp_rest_server = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Reset REST server.
		remove_all_filters( 'graphek_cc_consent_log_rate_limit' );
		parent::tear_down();
	}

	/**
	 * A consent event as the banner sends it.
	 *
	 * @param array<string, mixed> $overrides Changed fields.
	 * @return array<string, mixed>
	 */
	private function event( array $overrides = array() ): array {
		return array_merge(
			array(
				'action'       => 'first',
				'consent_id'   => self::CONSENT_ID,
				'consent_time' => self::time(),
				'revision'     => 1,
				'accept_type'  => 'custom',
				'language'     => 'en_US',
				'categories'   => array( 'necessary', 'external' ),
				'services'     => array(
					'necessary' => array(),
					'analytics' => array(),
					'external'  => array( 'youtube' ),
				),
			),
			$overrides
		);
	}

	/**
	 * Sends an event to the public route.
	 *
	 * @param array<string, mixed> $body Body.
	 */
	private function post( array $body ): \WP_REST_Response {
		$request = new WP_REST_Request( 'POST', self::ROUTE );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( $body ) );

		return rest_do_request( $request );
	}

	/**
	 * All stored rows.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function rows(): array {
		return ( new Store() )->search( '', 1, 100 )['items'];
	}

	public function test_stores_an_event_once(): void {
		$event    = $this->event();
		$response = $this->post( $event );

		$this->assertSame( 201, $response->get_status() );
		$this->assertSame( 200, $this->post( $event )->get_status(), 'A retry of the same event is not stored twice.' );

		$rows = $this->rows();
		$this->assertCount( 1, $rows );
		$this->assertSame( self::CONSENT_ID, $rows[0]['consent_id'] );
		$this->assertSame( $event['consent_time'], $rows[0]['consent_time'] );
		$this->assertSame( 'first', $rows[0]['action'] );
		$this->assertSame( 'custom', $rows[0]['accept_type'] );
		$this->assertSame( 1, $rows[0]['revision'] );
		$this->assertSame( 'en_US', $rows[0]['language'] );
		$this->assertSame( array( 'necessary', 'external' ), $rows[0]['categories'] );
		$this->assertSame( array( 'external' => array( 'youtube' ) ), $rows[0]['services'], 'Empty service lists are not stored.' );
		$this->assertMatchesRegularExpression( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $rows[0]['created_at'] );
	}

	public function test_a_change_is_a_new_entry(): void {
		$this->post( $this->event() );
		$this->assertSame(
			201,
			$this->post(
				$this->event(
					array(
						'action'       => 'change',
						'consent_time' => self::time( -30 ),
						'accept_type'  => 'necessary',
						'categories'   => array( 'necessary' ),
						'services'     => array(),
					)
				)
			)->get_status()
		);

		$this->assertCount( 2, $this->rows() );
	}

	/**
	 * Invalid events.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	public static function invalid_events(): array {
		return array(
			'consent ID not a UUID v4'     => array( array( 'consent_id' => 'abc' ), 'consent_id' ),
			'consent ID uppercase'         => array( array( 'consent_id' => strtoupper( self::CONSENT_ID ) ), 'consent_id' ),
			'time not from toISOString'    => array( array( 'consent_time' => '2026-12-15 09:30:00' ), 'consent_time' ),
			'outdated revision'            => array( array( 'revision' => 0 ), 'revision' ),
			'revision as string'           => array( array( 'revision' => '1' ), 'revision' ),
			'unknown action'               => array( array( 'action' => 'withdraw' ), 'action' ),
			'unknown accept type'          => array( array( 'accept_type' => 'some' ), 'accept_type' ),
			'unknown language'             => array( array( 'language' => 'fr_FR' ), 'language' ),
			'two-letter language'          => array( array( 'language' => 'en' ), 'language' ),
			'unknown category'             => array( array( 'categories' => array( 'necessary', 'spam' ) ), 'categories' ),
			'necessary category missing'   => array( array( 'categories' => array( 'external' ) ), 'categories' ),
			'duplicate category'           => array( array( 'categories' => array( 'necessary', 'necessary' ) ), 'categories' ),
			'categories as object'         => array( array( 'categories' => array( 'a' => 'necessary' ) ), 'categories' ),
			'unknown service'              => array( array( 'services' => array( 'external' => array( 'vimeo' ) ) ), 'services' ),
			'service of another category'  => array( array( 'services' => array( 'external' => array( 'ga' ) ) ), 'services' ),
			'services of unknown category' => array( array( 'services' => array( 'spam' => array() ) ), 'services' ),
			'services as list'             => array( array( 'services' => array( array( 'youtube' ) ) ), 'services' ),
			'service ID not a string'      => array( array( 'services' => array( 'external' => array( 1 ) ) ), 'services' ),
			'service of rejected category' => array(
				array(
					'categories' => array( 'necessary' ),
					'services'   => array( 'external' => array( 'youtube' ) ),
				),
				'services',
			),
			'time in the future'           => array( array( 'consent_time' => self::time( 2 * DAY_IN_SECONDS ) ), 'consent_time' ),
			'time before cookie lifetime'  => array( array( 'consent_time' => self::time( -184 * DAY_IN_SECONDS ) ), 'consent_time' ),
		);
	}

	/**
	 * Invalid events are rejected, not corrected.
	 *
	 * @dataProvider invalid_events
	 *
	 * @param array<string, mixed> $overrides Changed fields.
	 * @param string               $field     Field that is reported.
	 */
	public function test_rejects_invalid_events( array $overrides, string $field ): void {
		$response = $this->post( $this->event( $overrides ) );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( $field, $response->as_error()->get_error_data()['field'] );
		$this->assertCount( 0, $this->rows() );
	}

	public function test_rejects_events_while_disabled(): void {
		( new Settings() )->save( array( 'general' => array( 'consent_log' => false ) ) );

		$this->assertSame( 403, $this->post( $this->event( array( 'revision' => 2 ) ) )->get_status() );
		$this->assertCount( 0, $this->rows() );
	}

	// The rate limit tests can see a window change between two requests (about once in 600
	// seconds of test runtime), then a 429 becomes a 201.
	public function test_rate_limit_counts_valid_requests_per_client(): void {
		add_filter( 'graphek_cc_consent_log_rate_limit', static fn(): int => 2 );

		$this->assertSame( 201, $this->post( $this->event() )->get_status() );
		$this->assertSame( 400, $this->post( $this->event( array( 'revision' => 9 ) ) )->get_status() );
		$this->assertSame( 201, $this->post( $this->event( array( 'consent_time' => self::time( -20 ) ) ) )->get_status(), 'Invalid requests are not counted.' );
		$this->assertSame( 429, $this->post( $this->event( array( 'consent_time' => self::time( -10 ) ) ) )->get_status() );
		$this->assertCount( 2, $this->rows() );
	}

	public function test_rate_limit_uses_fixed_windows(): void {
		global $wpdb;

		$before = (int) floor( time() / RateLimiter::WINDOW );
		$this->post( $this->event() );
		$this->post( $this->event( array( 'consent_time' => self::time( -20 ) ) ) );
		$after = (int) floor( time() / RateLimiter::WINDOW );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$names = $wpdb->get_col( $wpdb->prepare( 'SELECT option_name FROM %i WHERE option_name LIKE %s', $wpdb->options, '_transient_graphek_cc_rl_%' ) );

		$this->assertCount( 1, $names, 'One counter per client and window.' );
		$this->assertMatchesRegularExpression( '/^_transient_graphek_cc_rl_(' . $before . '|' . $after . ')_[0-9a-f]{32}$/', $names[0] );
		$this->assertSame( '2', get_option( $names[0] ) . '' );
	}

	public function test_ipv6_clients_are_counted_per_64_network(): void {
		add_filter( 'graphek_cc_consent_log_rate_limit', static fn(): int => 1 );

		$_SERVER['REMOTE_ADDR'] = '2001:db8:1:2::1';
		$this->assertSame( 201, $this->post( $this->event() )->get_status() );

		$_SERVER['REMOTE_ADDR'] = '2001:db8:1:2:ffff::9';
		$this->assertSame( 429, $this->post( $this->event( array( 'consent_time' => self::time( -20 ) ) ) )->get_status() );

		$_SERVER['REMOTE_ADDR'] = '2001:db8:1:3::1';
		$this->assertSame( 201, $this->post( $this->event( array( 'consent_time' => self::time( -10 ) ) ) )->get_status() );
	}

	public function test_client_networks(): void {
		$this->assertSame( '203.0.113.5', RateLimiter::network( '203.0.113.5' ) );
		$this->assertSame( '203.0.113.5', RateLimiter::network( '::ffff:203.0.113.5' ) );
		$this->assertSame( '2001:db8:1:2::/64', RateLimiter::network( '2001:db8:1:2:3:4:5:6' ) );
		$this->assertSame( 'unknown', RateLimiter::network( 'unknown' ) );
	}

	public function test_log_is_only_readable_for_administrators(): void {
		$this->assertSame( 401, rest_do_request( new WP_REST_Request( 'GET', self::LOG_ROUTE ) )->get_status() );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( 403, rest_do_request( new WP_REST_Request( 'GET', self::LOG_ROUTE ) )->get_status() );
	}

	public function test_admin_searches_by_consent_id_prefix(): void {
		$this->post( $this->event() );
		$this->post( $this->event( array( 'consent_id' => 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee' ) ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$request = new WP_REST_Request( 'GET', self::LOG_ROUTE );
		$request->set_query_params( array( 'search' => ' 3F1C2A4B%_ ' ) );
		$data = rest_do_request( $request )->get_data();

		$this->assertSame( 1, $data['total'] );
		$this->assertSame( 1, $data['pages'] );
		$this->assertSame( self::CONSENT_ID, $data['items'][0]['consent_id'] );

		$request = new WP_REST_Request( 'GET', self::LOG_ROUTE );
		$request->set_query_params( array( 'per_page' => 1 ) );
		$data = rest_do_request( $request )->get_data();

		$this->assertSame( 2, $data['total'] );
		$this->assertSame( 2, $data['pages'] );
		$this->assertCount( 1, $data['items'] );
		$this->assertSame( 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee', $data['items'][0]['consent_id'], 'Newest first.' );
	}

	public function test_purge_deletes_entries_after_retention(): void {
		global $wpdb;

		$this->post( $this->event() );
		$this->post( $this->event( array( 'consent_id' => 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee' ) ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET created_at = %s WHERE consent_id = %s', Store::table(), gmdate( 'Y-m-d H:i:s', time() - 31 * DAY_IN_SECONDS ), self::CONSENT_ID ) );

		( new Settings() )->save( array( 'general' => array( 'consent_log_days' => 30 ) ) );
		( new Maintenance( new Settings(), new Store() ) )->purge();

		$rows = $this->rows();
		$this->assertCount( 1, $rows );
		$this->assertSame( 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee', $rows[0]['consent_id'] );
	}

	public function test_retention_is_limited(): void {
		$settings = new Settings();

		$this->assertSame( 1095, $settings->get()['general']['consent_log_days'] );
		$this->assertTrue( $settings->get()['general']['consent_log'] );
		$this->assertSame( 3650, $settings->save( array( 'general' => array( 'consent_log_days' => 99999 ) ) )['general']['consent_log_days'] );
		$this->assertSame( 1095, $settings->save( array( 'general' => array( 'consent_log_days' => -5 ) ) )['general']['consent_log_days'] );
	}

	public function test_export_rows(): void {
		$this->post( $this->event() );

		$rows = iterator_to_array( ( new Exporter( new Store() ) )->rows( '' ), false );

		$this->assertSame( array( 'consent_id', 'consent_time', 'received_at', 'action', 'accept_type', 'revision', 'language', 'categories', 'services' ), $rows[0] );
		$this->assertSame( self::CONSENT_ID, $rows[1][0] );
		$this->assertSame( 'necessary external', $rows[1][7] );
		$this->assertSame( 'external: youtube', $rows[1][8] );
		$this->assertCount( 2, $rows );
	}

	public function test_export_neutralizes_formulas(): void {
		$this->assertSame( "'=HYPERLINK(1)", Exporter::cell( '=HYPERLINK(1)' ) );
		$this->assertSame( "'@SUM(1)", Exporter::cell( '@SUM(1)' ) );
		$this->assertSame( 'external', Exporter::cell( 'external' ) );
	}

	public function test_export_url_carries_a_valid_nonce(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$url = Exporter::url();
		$this->assertStringNotContainsString( '&amp;', $url );

		wp_parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
		$this->assertSame( Exporter::ACTION, $query['action'] );
		$this->assertSame( 1, wp_verify_nonce( $query['_wpnonce'], Exporter::ACTION ) );
	}

	public function test_export_requires_capability(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$this->expectException( \WPDieException::class );
		( new Exporter( new Store() ) )->export();
	}

	public function test_settings_dialog_shows_consent_id_section(): void {
		$settings = ( new Settings() )->get();
		$sections = ( new ConfigBuilder() )->build( $settings, 'de_DE' )['language']['translations']['de_DE']['preferencesModal']['sections'];
		$last     = end( $sections );

		$this->assertSame( 'Deine Einwilligung', $last['title'] );
		$this->assertStringContainsString( '<code class="graphek-cc-consent-id"></code>', $last['description'] );

		$settings['general']['consent_log']             = false;
		$settings['texts']['de_DE']['consent_id_title'] = 'X';
		$sections_without                               = ( new ConfigBuilder() )->build( $settings, 'de_DE' )['language']['translations']['de_DE']['preferencesModal']['sections'];

		$this->assertCount( count( $sections ) - 1, $sections_without );
	}

	public function test_consent_id_text_is_escaped(): void {
		$settings = ( new Settings() )->get();
		$settings['texts']['de_DE']['consent_id_description'] = 'ID {consent_id} & <b>';

		$sections = ( new ConfigBuilder() )->build( $settings, 'de_DE' )['language']['translations']['de_DE']['preferencesModal']['sections'];

		$this->assertSame( 'ID <code class="graphek-cc-consent-id"></code> &amp; &lt;b&gt;', end( $sections )['description'] );
	}

	public function test_purge_is_scheduled_once_the_table_exists(): void {
		Maintenance::unschedule();
		delete_option( Store::VERSION_OPTION );

		Maintenance::maybe_schedule();
		$this->assertFalse( wp_next_scheduled( Maintenance::CRON_HOOK ) );

		Store::maybe_install();
		Maintenance::maybe_schedule();
		$this->assertIsInt( wp_next_scheduled( Maintenance::CRON_HOOK ) );

		Maintenance::unschedule();
		$this->assertFalse( wp_next_scheduled( Maintenance::CRON_HOOK ) );
	}

	public function test_privacy_policy_text_follows_the_settings(): void {
		$text = ( new Maintenance( new Settings(), new Store() ) )->privacy_policy_text();

		$this->assertStringContainsString( 'Records are deleted after 1095 days.', $text );
		$this->assertStringContainsString( 'salted hash of your IP address', $text );
		$this->assertStringNotContainsString( 'GDPR', $text, 'No legal basis: the site owner chooses it.' );

		( new Settings() )->save( array( 'general' => array( 'consent_log' => false ) ) );
		$text = ( new Maintenance( new Settings(), new Store() ) )->privacy_policy_text();

		$this->assertStringContainsString( 'stored in a cookie', $text );
		$this->assertStringNotContainsString( 'consent ID', $text );
	}

	/**
	 * Runs the uninstall routine and returns the DROP TABLE queries it sends.
	 *
	 * @return array<int, string>
	 */
	private function uninstall(): array {
		// DROP TABLE would commit the test transaction implicitly; capture it instead.
		$dropped = array();
		$capture = static function ( string $query ) use ( &$dropped ): string {
			if ( str_starts_with( $query, 'DROP TABLE' ) ) {
				$dropped[] = $query;
				return 'SELECT 1';
			}
			return $query;
		};
		add_filter( 'query', $capture );

		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', 'graphek-cookie-consent/graphek-cookie-consent.php' );
		}

		// The file declares a function, so it is only loaded once.
		if ( function_exists( 'graphek_cc_uninstall_site' ) ) {
			graphek_cc_uninstall_site();
		} else {
			require GRAPHEK_CC_DIR . 'uninstall.php';
		}

		remove_filter( 'query', $capture );

		return $dropped;
	}

	public function test_uninstall_keeps_settings_and_log_by_default(): void {
		( new Settings() )->save( array( 'general' => array( 'consent_log_days' => 3650 ) ), true );
		$stored = get_option( Settings::OPTION );
		Maintenance::schedule();

		$this->assertSame( array(), $this->uninstall() );
		$this->assertSame( $stored, get_option( Settings::OPTION ) );
		$this->assertFalse( wp_next_scheduled( Maintenance::CRON_HOOK ) );

		// The purge starts again after reinstalling, without waiting for an admin request.
		$this->assertSame( Store::DB_VERSION, get_option( Store::VERSION_OPTION ) );
		Maintenance::maybe_schedule();
		$this->assertIsInt( wp_next_scheduled( Maintenance::CRON_HOOK ) );
	}

	public function test_uninstall_without_stored_settings_keeps_the_log(): void {
		delete_option( Settings::OPTION );

		$this->assertSame( array(), $this->uninstall() );
	}

	public function test_uninstall_deletes_all_data_if_chosen(): void {
		( new Settings() )->set_delete_data( true );
		Maintenance::schedule();

		$this->assertSame( array( 'DROP TABLE IF EXISTS `' . Store::table() . '`' ), $this->uninstall() );
		$this->assertFalse( get_option( Settings::OPTION ) );
		$this->assertFalse( get_option( Store::VERSION_OPTION ) );
		$this->assertFalse( wp_next_scheduled( Maintenance::CRON_HOOK ) );
	}

	public function test_deleting_a_site_of_a_network_drops_its_log(): void {
		global $wpdb;

		// The filter WordPress applies in wp_uninitialize_site().
		$tables = apply_filters( 'wpmu_drop_tables', array( 'posts' => 'wp_7_posts' ), 7 );

		$this->assertSame( 'wp_7_posts', $tables['posts'] );
		$this->assertContains( $wpdb->get_blog_prefix( 7 ) . Store::TABLE, $tables );
	}
}
