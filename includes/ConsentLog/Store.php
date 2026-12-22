<?php
/**
 * Database table of the consent log.
 *
 * @package Graphek\CookieConsent
 */

namespace Graphek\CookieConsent\ConsentLog;

defined( 'ABSPATH' ) || exit;

/**
 * Creates, writes, searches and purges the consent log table.
 *
 * One row per consent event (first consent or change). Rows hold no IP address and no user
 * agent. The table is a custom one because the log can grow large and is queried by consent
 * ID; queries go through $wpdb directly and are not cached, since every read must reflect the
 * current table.
 */
final class Store {

	/**
	 * Table name without the site prefix.
	 */
	public const TABLE = 'graphek_cc_consent_log';

	/**
	 * Schema version. Raising it runs dbDelta() once per site.
	 */
	public const DB_VERSION = '2';

	/**
	 * Option holding the installed schema version (per site).
	 */
	public const VERSION_OPTION = 'graphek_cc_db_version';

	/**
	 * Rows deleted per query when purging, so a large purge does not lock the table for long.
	 */
	private const PURGE_BATCH = 1000;

	/**
	 * Full table name of the current site.
	 */
	public static function table(): string {
		global $wpdb;

		return $wpdb->prefix . self::TABLE;
	}

	/**
	 * Creates or updates the table when the schema version changed.
	 */
	public static function maybe_install(): void {
		if ( get_option( self::VERSION_OPTION ) === self::DB_VERSION ) {
			return;
		}

		self::install();
	}

	/**
	 * Creates or updates the table.
	 *
	 * The consent time is stored as sent by the library (ISO 8601 in UTC with milliseconds), so
	 * the same event sent twice hits the unique key. The server time decides about retention.
	 */
	public static function install(): void {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = self::table();
		$charset = $wpdb->get_charset_collate();

		dbDelta(
			"CREATE TABLE {$table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				consent_id char(36) NOT NULL,
				consent_time char(24) NOT NULL,
				created_at datetime NOT NULL,
				action varchar(10) NOT NULL,
				accept_type varchar(10) NOT NULL,
				revision int(10) unsigned NOT NULL,
				language varchar(20) NOT NULL,
				categories text NOT NULL,
				services text NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY consent_event (consent_id,consent_time),
				KEY created_at (created_at)
			) {$charset};"
		);

		update_option( self::VERSION_OPTION, self::DB_VERSION, true );
	}

	/**
	 * Inserts a validated record.
	 *
	 * @param array<string, mixed> $record Record from Validator::validate().
	 * @return bool|null True if stored, false if the event was already logged, null on error.
	 */
	public function insert( array $record ): ?bool {
		global $wpdb;

		// A repeated event (retry after a lost response) hits the unique key and changes nothing:
		// MySQL then reports 0 affected rows. Unlike INSERT IGNORE, other errors still fail.
		// With MYSQLI_CLIENT_FOUND_ROWS or the SQLite drop-in a duplicate counts as 1 row: the
		// answer is then 201 instead of 200, without a second entry. The browser treats both alike.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table, writes are not cached.
		$result = $wpdb->query(
			$wpdb->prepare(
				'INSERT INTO %i (consent_id, consent_time, created_at, action, accept_type, revision, language, categories, services) VALUES (%s, %s, %s, %s, %s, %d, %s, %s, %s) ON DUPLICATE KEY UPDATE id = id',
				self::table(),
				$record['consent_id'],
				$record['consent_time'],
				gmdate( 'Y-m-d H:i:s' ),
				$record['action'],
				$record['accept_type'],
				$record['revision'],
				$record['language'],
				wp_json_encode( $record['categories'] ),
				wp_json_encode( (object) $record['services'] )
			)
		);

		if ( false === $result ) {
			return null;
		}

		return $result > 0;
	}

	/**
	 * Returns one page of log entries, newest first.
	 *
	 * @param string $search   Start of a consent ID (empty for all entries).
	 * @param int    $page     Page number, starting at 1.
	 * @param int    $per_page Entries per page.
	 * @return array{items: array<int, array<string, mixed>>, total: int}
	 */
	public function search( string $search, int $page, int $per_page ): array {
		global $wpdb;

		$like = $this->like( $search );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table, the list must reflect the current table.
		$total = (int) $wpdb->get_var(
			$wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE consent_id LIKE %s', self::table(), $like )
		);
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE consent_id LIKE %s ORDER BY id DESC LIMIT %d OFFSET %d',
				self::table(),
				$like,
				$per_page,
				( max( 1, $page ) - 1 ) * $per_page
			),
			ARRAY_A
		);
		// phpcs:enable

		return array(
			'items' => array_map( array( $this, 'format' ), is_array( $rows ) ? $rows : array() ),
			'total' => $total,
		);
	}

	/**
	 * Yields all matching entries in chunks, oldest first (for the CSV export).
	 *
	 * @param string $search Start of a consent ID (empty for all entries).
	 * @return \Generator<int, array<string, mixed>>
	 */
	public function each( string $search ): \Generator {
		global $wpdb;

		$like    = $this->like( $search );
		$last_id = 0;

		do {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table, the export must reflect the current table.
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT * FROM %i WHERE consent_id LIKE %s AND id > %d ORDER BY id ASC LIMIT %d',
					self::table(),
					$like,
					$last_id,
					self::PURGE_BATCH
				),
				ARRAY_A
			);

			$rows  = is_array( $rows ) ? $rows : array();
			$count = count( $rows );

			foreach ( $rows as $row ) {
				$last_id = (int) $row['id'];
				yield $this->format( $row );
			}
		} while ( self::PURGE_BATCH === $count );
	}

	/**
	 * Deletes entries older than the given number of days.
	 *
	 * @param int $days Retention in days.
	 * @return int Number of deleted entries.
	 */
	public function purge( int $days ): int {
		global $wpdb;

		$cutoff  = gmdate( 'Y-m-d H:i:s', time() - max( 1, $days ) * DAY_IN_SECONDS );
		$deleted = 0;

		do {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table, deletes are not cached.
			$result = $wpdb->query(
				$wpdb->prepare( 'DELETE FROM %i WHERE created_at < %s LIMIT %d', self::table(), $cutoff, self::PURGE_BATCH )
			);

			$deleted += (int) $result;
		} while ( self::PURGE_BATCH === $result );

		return $deleted;
	}

	/**
	 * LIKE pattern for a consent ID prefix. An empty search matches every entry; the unique key
	 * starts with consent_id, so a prefix search uses the index.
	 *
	 * @param string $search Start of a consent ID.
	 */
	private function like( string $search ): string {
		global $wpdb;

		return $wpdb->esc_like( $search ) . '%';
	}

	/**
	 * Converts a table row into an API entry.
	 *
	 * @param array<string, mixed> $row Row.
	 * @return array<string, mixed>
	 */
	private function format( array $row ): array {
		$categories = json_decode( (string) $row['categories'], true );
		$services   = json_decode( (string) $row['services'], true );

		return array(
			'id'           => (int) $row['id'],
			'consent_id'   => (string) $row['consent_id'],
			'consent_time' => (string) $row['consent_time'],
			'created_at'   => str_replace( ' ', 'T', (string) $row['created_at'] ) . 'Z',
			'action'       => (string) $row['action'],
			'accept_type'  => (string) $row['accept_type'],
			'revision'     => (int) $row['revision'],
			'language'     => (string) $row['language'],
			'categories'   => is_array( $categories ) ? $categories : array(),
			'services'     => is_array( $services ) ? $services : array(),
		);
	}
}
