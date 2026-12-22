<?php
/**
 * Upkeep of the consent log: schema, purge schedule, privacy policy text.
 *
 * @package Graphek\CookieConsent
 */

namespace Graphek\CookieConsent\ConsentLog;

use Graphek\CookieConsent\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps the table current and deletes entries after the retention period.
 */
final class Maintenance {

	/**
	 * Cron hook of the daily purge.
	 */
	public const CRON_HOOK = 'graphek_cc_purge_consent_log';

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Settings repository.
	 * @param Store    $store    Log table.
	 */
	public function __construct(
		private readonly Settings $settings,
		private readonly Store $store
	) {}

	/**
	 * Registers the hooks.
	 */
	public function register(): void {
		add_action( self::CRON_HOOK, array( $this, 'purge' ) );
		add_action( 'init', array( self::class, 'maybe_schedule' ) );
		add_action( 'admin_init', array( $this, 'upkeep' ) );
		add_action( 'admin_init', array( $this, 'privacy_policy' ) );
		add_filter( 'wpmu_drop_tables', array( self::class, 'drop_table_of_site' ), 10, 2 );
	}

	/**
	 * Adds the log to the tables WordPress drops when a site of a network is deleted for good.
	 * The site itself is gone then, so the setting for deleting the plugin does not matter.
	 *
	 * @param mixed $tables  Table names.
	 * @param mixed $site_id ID of the deleted site.
	 * @return mixed
	 */
	public static function drop_table_of_site( $tables, $site_id ) {
		global $wpdb;

		if ( is_array( $tables ) && (int) $site_id > 0 ) {
			$tables[ Store::TABLE ] = $wpdb->get_blog_prefix( (int) $site_id ) . Store::TABLE;
		}

		return $tables;
	}

	/**
	 * Installs or updates the table and schedules the purge.
	 *
	 * Runs on admin requests: activation hooks do not run on plugin updates, and on multisite
	 * the table is created per site when its dashboard is first opened. The REST endpoint
	 * installs the table on demand as well.
	 */
	public function upkeep(): void {
		Store::maybe_install();
		self::schedule();
	}

	/**
	 * Schedules the purge on every site that has a log table, also on multisite sites whose
	 * table was created by the REST endpoint before their dashboard was opened.
	 */
	public static function maybe_schedule(): void {
		if ( get_option( Store::VERSION_OPTION ) === Store::DB_VERSION ) {
			self::schedule();
		}
	}

	/**
	 * Schedules the daily purge once.
	 */
	public static function schedule(): void {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
	}

	/**
	 * Removes the scheduled purge (plugin deactivation).
	 */
	public static function unschedule(): void {
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}

	/**
	 * Deletes entries older than the retention period.
	 *
	 * Runs also while logging is disabled: stored entries still have to be deleted in time.
	 */
	public function purge(): void {
		if ( get_option( Store::VERSION_OPTION ) !== Store::DB_VERSION ) {
			return;
		}

		$this->store->purge( (int) $this->settings->get()['general']['consent_log_days'] );
	}

	/**
	 * Suggests a section for the privacy policy (Settings > Privacy > Policy Guide).
	 */
	public function privacy_policy(): void {
		if ( function_exists( 'wp_add_privacy_policy_content' ) ) {
			wp_add_privacy_policy_content( __( 'Graphek Cookie Consent', 'graphek-cookie-consent' ), $this->privacy_policy_text() );
		}
	}

	/**
	 * Suggested privacy policy text for the current settings.
	 */
	public function privacy_policy_text(): string {
		$general = $this->settings->get()['general'];
		$days    = (int) $general['consent_log_days'];
		$content = '<p>' . esc_html__( 'When you make a choice in the cookie banner, your choice is stored in a cookie on your device.', 'graphek-cookie-consent' ) . '</p>';

		if ( $general['consent_log'] ) {
			$content .= '<p>' . esc_html__( 'To be able to prove the consent, this website also stores a record of it: a random consent ID, the time, the accepted categories and services, the version of the banner and its language. The record does not contain your IP address or browser details. To protect the log against abuse, the number of records sent from your network is counted for ten minutes; for this, a salted hash of your IP address is kept for that time.', 'graphek-cookie-consent' ) . '</p>'
			. '<p>' . esc_html(
				sprintf(
					/* translators: %d: number of days. */
					_n( 'Records are deleted after %d day.', 'Records are deleted after %d days.', $days, 'graphek-cookie-consent' ),
					$days
				)
			) . ' '
			. esc_html__( 'You can see your consent ID in the cookie settings.', 'graphek-cookie-consent' ) . '</p>';
		}

		return wp_kses_post( $content );
	}
}
