<?php
/**
 * CSV export of the consent log.
 *
 * @package Graphek\CookieConsent
 */

namespace Graphek\CookieConsent\ConsentLog;

defined( 'ABSPATH' ) || exit;

/**
 * Streams the log as CSV through admin-post.php.
 *
 * A REST response would have to hold the whole log in memory as JSON; admin-post streams it
 * in chunks.
 */
final class Exporter {

	/**
	 * Action of admin-post.php, also used as nonce action.
	 */
	public const ACTION = 'graphek_cc_export_consent_log';

	/**
	 * Constructor.
	 *
	 * @param Store $store Log table.
	 */
	public function __construct( private readonly Store $store ) {}

	/**
	 * Registers the hooks.
	 */
	public function register(): void {
		add_action( 'admin_post_' . self::ACTION, array( $this, 'export' ) );
	}

	/**
	 * URL of the export, including the nonce. Not escaped: callers escape for their context.
	 */
	public static function url(): string {
		// Not wp_nonce_url(): it escapes & to &amp; for HTML, but the URL is passed as JSON.
		return add_query_arg(
			array(
				'action'   => self::ACTION,
				'_wpnonce' => wp_create_nonce( self::ACTION ),
			),
			admin_url( 'admin-post.php' )
		);
	}

	/**
	 * Sends the CSV file.
	 */
	public function export(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to export the consent log.', 'graphek-cookie-consent' ), '', array( 'response' => 403 ) );
		}

		check_admin_referer( self::ACTION );

		$search = ConsentLogController::sanitize_search( isset( $_GET['search'] ) ? sanitize_text_field( wp_unslash( $_GET['search'] ) ) : '' );

		Store::maybe_install();

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="consent-log-' . gmdate( 'Y-m-d' ) . '.csv"' );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Writes to the response stream, not to a file.
		$output = fopen( 'php://output', 'w' );

		if ( false === $output ) {
			exit;
		}

		foreach ( $this->rows( $search ) as $row ) {
			fputcsv( $output, $row, ',', '"', '' );
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- See fopen() above.
		fclose( $output );
		exit;
	}

	/**
	 * CSV rows including the header.
	 *
	 * @param string $search Start of a consent ID.
	 * @return \Generator<int, array<int, string>>
	 */
	public function rows( string $search ): \Generator {
		yield array( 'consent_id', 'consent_time', 'received_at', 'action', 'accept_type', 'revision', 'language', 'categories', 'services' );

		foreach ( $this->store->each( $search ) as $entry ) {
			$services = array();

			foreach ( $entry['services'] as $category => $ids ) {
				$services[] = $category . ': ' . implode( ' ', $ids );
			}

			yield array_map(
				array( self::class, 'cell' ),
				array(
					$entry['consent_id'],
					$entry['consent_time'],
					$entry['created_at'],
					$entry['action'],
					$entry['accept_type'],
					(string) $entry['revision'],
					$entry['language'],
					implode( ' ', $entry['categories'] ),
					implode( '; ', $services ),
				)
			);
		}//end foreach
	}

	/**
	 * Neutralizes values that spreadsheet programs would run as a formula.
	 *
	 * Stored values are validated, but category and service IDs come from the settings, so the
	 * export does not rely on that.
	 *
	 * @param string $value Cell value.
	 */
	public static function cell( string $value ): string {
		return 1 === preg_match( '/^[=+\-@\t\r]/', $value ) ? "'" . $value : $value;
	}
}
