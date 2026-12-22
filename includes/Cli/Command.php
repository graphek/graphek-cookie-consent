<?php
/**
 * WP-CLI commands.
 *
 * @package Graphek\CookieConsent
 */

namespace Graphek\CookieConsent\Cli;

use Graphek\CookieConsent\Management\Abilities;
use Graphek\CookieConsent\Management\Manager;
use Graphek\CookieConsent\Management\Scanner;
use Graphek\CookieConsent\Settings\Schema;
use WP_CLI;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Manages Graphek Cookie Consent: settings, services, page scans.
 *
 * Output is JSON unless stated otherwise, so scripts and AI agents can parse it.
 *
 * ## EXAMPLES
 *
 *     # Read the integration guide for AI agents.
 *     $ wp graphek-cc guide
 *
 *     # Block Google Analytics until consent and add its tag.
 *     $ wp graphek-cc add google-analytics measurement_id=G-ABC123DEF4 --bump-revision
 *
 *     # Find external scripts that still load before consent.
 *     $ wp graphek-cc scan /contact/
 */
final class Command {

	/**
	 * Constructor.
	 *
	 * @param Manager $manager Settings operations.
	 * @param Scanner $scanner Page scanner.
	 */
	public function __construct(
		private readonly Manager $manager,
		private readonly Scanner $scanner
	) {}

	/**
	 * Registers the command.
	 *
	 * @param Manager $manager Settings operations.
	 * @param Scanner $scanner Page scanner.
	 */
	public static function register( Manager $manager, Scanner $scanner ): void {
		WP_CLI::add_command( 'graphek-cc', new self( $manager, $scanner ) );
	}

	/**
	 * Prints the integration guide for AI agents (Markdown).
	 *
	 * @subcommand guide
	 */
	public function guide(): void {
		WP_CLI::line( Abilities::guide() );
	}

	/**
	 * Prints the stored settings, or one value of them.
	 *
	 * ## OPTIONS
	 *
	 * [<path>]
	 * : Dot-separated path, e.g. general.consent_mode or services.0.params.
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp graphek-cc get general.consent_mode
	 *     "basic"
	 *
	 * @param array<int, string> $args Positional arguments.
	 */
	public function get( array $args ): void {
		$value = $this->manager->get()['settings'];

		foreach ( '' === ( $args[0] ?? '' ) ? array() : explode( '.', $args[0] ) as $key ) {
			if ( ! is_array( $value ) || ! array_key_exists( $key, $value ) ) {
				WP_CLI::error( sprintf( 'No setting at "%s".', $args[0] ) );
			}

			$value = $value[ $key ];
		}

		self::json( $value );
	}

	/**
	 * Changes one setting.
	 *
	 * ## OPTIONS
	 *
	 * <path>
	 * : Dot-separated path, e.g. general.consent_mode or services.0.enabled (list entries by
	 * index; the rest of the list stays as it is).
	 *
	 * <value>
	 * : New value. JSON (true, 30, ["a"], {"de_DE":"Text"}) or a plain string. A text that
	 * looks like JSON (true, 2024) needs JSON quotes: '"2024"'.
	 *
	 * [--bump-revision]
	 * : Ask every visitor for consent again.
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp graphek-cc set general.consent_mode advanced
	 *     $ wp graphek-cc set layout.dark_mode true
	 *     $ wp graphek-cc set services.0.enabled false
	 *
	 * @param array<int, string>    $args       Positional arguments.
	 * @param array<string, string> $assoc_args Options.
	 */
	public function set( array $args, array $assoc_args ): void {
		$value = json_decode( $args[1], true );
		$value = null === $value && 'null' !== $args[1] ? $args[1] : $value;

		$this->result( $this->manager->set( explode( '.', $args[0] ), $value, isset( $assoc_args['bump-revision'] ) ), 'warnings' );
	}

	/**
	 * Merges partial settings (JSON) into the stored settings.
	 *
	 * Objects are merged key by key; lists replace the stored list. Entries of categories
	 * and services are merged with the stored entry of the same ID.
	 *
	 * ## OPTIONS
	 *
	 * [<json>]
	 * : Partial settings as JSON. Read from STDIN when omitted.
	 *
	 * [--bump-revision]
	 * : Ask every visitor for consent again.
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp graphek-cc update '{"general":{"respect_gpc":true}}'
	 *
	 * @param array<int, string>    $args       Positional arguments.
	 * @param array<string, string> $assoc_args Options.
	 */
	public function update( array $args, array $assoc_args ): void {
		$this->result( $this->manager->update( self::object( $args[0] ?? (string) file_get_contents( 'php://stdin' ) ), isset( $assoc_args['bump-revision'] ) ), 'warnings' );
	}

	/**
	 * Asks every visitor for consent again, e.g. after adding services.
	 *
	 * @subcommand bump-revision
	 */
	public function bump_revision(): void {
		$result = $this->manager->update( array(), true );

		if ( $result instanceof WP_Error ) {
			WP_CLI::error( $result->get_error_message() );
		}

		WP_CLI::success( sprintf( 'Consent version is now %d.', $result['settings']['revision'] ) );
	}

	/**
	 * Prints the JSON Schema of the settings.
	 */
	public function schema(): void {
		self::json( Schema::settings() );
	}

	/**
	 * Lists problems with the configured services, like the notices on the settings page.
	 */
	public function check(): void {
		$warnings = $this->manager->get()['warnings'];

		if ( array() === $warnings ) {
			WP_CLI::success( 'No problems found.' );
			return;
		}

		self::json( $warnings );
		WP_CLI::halt( 1 );
	}

	/**
	 * Lists the service templates and their parameters.
	 */
	public function templates(): void {
		self::json( $this->manager->templates() );
	}

	/**
	 * Lists the configured services.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : table or json.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 * ---
	 *
	 * @param array<int, string>    $args       Positional arguments.
	 * @param array<string, string> $assoc_args Options.
	 */
	public function services( array $args, array $assoc_args ): void {
		$services = $this->manager->get()['settings']['services'];

		if ( 'json' === ( $assoc_args['format'] ?? 'table' ) ) {
			self::json( $services );
			return;
		}

		WP_CLI\Utils\format_items(
			'table',
			array_map(
				static fn( array $service ): array => array(
					'id'       => $service['id'],
					'template' => $service['template'],
					'category' => $service['category'],
					'enabled'  => $service['enabled'] ? 'yes' : 'no',
					'name'     => $service['name'],
				),
				$services
			),
			array( 'id', 'template', 'category', 'enabled', 'name' )
		);
	}

	/**
	 * Adds a service: its scripts and embeds are blocked until consent.
	 *
	 * ## OPTIONS
	 *
	 * <template>
	 * : Template ID (see `wp graphek-cc templates`), or "custom".
	 *
	 * [<param>...]
	 * : Template parameters as key=value, e.g. measurement_id=G-ABC123DEF4.
	 *
	 * [--id=<id>]
	 * : Service ID. Default: the template ID.
	 *
	 * [--category=<category>]
	 * : Category ID. Default: the category the template suggests.
	 *
	 * [--disabled]
	 * : Add the service switched off.
	 *
	 * [--data=<json>]
	 * : Further fields as JSON, e.g. {"name":"Chat","hosts":["chat.example.com"]} for a custom service.
	 *
	 * [--bump-revision]
	 * : Ask every visitor for consent again.
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp graphek-cc add google-analytics measurement_id=G-ABC123DEF4
	 *     $ wp graphek-cc add custom --id=chat --category=marketing --data='{"name":"Chat","hosts":["chat.example.com"]}'
	 *
	 * @param array<int, string>    $args       Positional arguments.
	 * @param array<string, string> $assoc_args Options.
	 */
	public function add( array $args, array $assoc_args ): void {
		$template = 'custom' === $args[0] ? '' : $args[0];
		$fields   = self::fields( array_slice( $args, 1 ), $assoc_args );

		$this->changed( $this->manager->add_service( $template, $fields ), isset( $assoc_args['bump-revision'] ) );
	}

	/**
	 * Changes a service.
	 *
	 * ## OPTIONS
	 *
	 * <id>
	 * : Service ID.
	 *
	 * [<param>...]
	 * : Template parameters as key=value.
	 *
	 * [--category=<category>]
	 * : Category ID.
	 *
	 * [--enabled]
	 * : Switch the service on.
	 *
	 * [--disabled]
	 * : Switch the service off.
	 *
	 * [--data=<json>]
	 * : Further fields as JSON; lists replace the stored list.
	 *
	 * [--bump-revision]
	 * : Ask every visitor for consent again.
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp graphek-cc edit matomo site_id=3 --enabled
	 *
	 * @param array<int, string>    $args       Positional arguments.
	 * @param array<string, string> $assoc_args Options.
	 */
	public function edit( array $args, array $assoc_args ): void {
		$fields = self::fields( array_slice( $args, 1 ), $assoc_args );

		if ( isset( $assoc_args['enabled'] ) ) {
			$fields['enabled'] = true;
		}

		$this->changed( $this->manager->update_service( $args[0], $fields ), isset( $assoc_args['bump-revision'] ) );
	}

	/**
	 * Removes a service.
	 *
	 * ## OPTIONS
	 *
	 * <id>
	 * : Service ID.
	 *
	 * [--bump-revision]
	 * : Ask every visitor for consent again.
	 *
	 * @param array<int, string>    $args       Positional arguments.
	 * @param array<string, string> $assoc_args Options.
	 */
	public function remove( array $args, array $assoc_args ): void {
		$this->changed( $this->manager->remove_service( $args[0] ), isset( $assoc_args['bump-revision'] ) );
	}

	/**
	 * Scans a page of this site for scripts and iframes that load before consent.
	 *
	 * Loads the page as an anonymous visitor. A page cache may serve an older version.
	 * Other external resources (stylesheets, fonts, images, media) are listed under
	 * "resources"; they do not change the exit status. Exits with status 1 if external
	 * scripts or iframes are not blocked, with status 2 if the page could not be scanned.
	 *
	 * ## OPTIONS
	 *
	 * [<url>]
	 * : URL on this site or a path such as /contact/. Default: home page.
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp graphek-cc scan /contact/
	 *
	 * @param array<int, string> $args Positional arguments.
	 */
	public function scan( array $args ): void {
		$result = $this->scanner->scan_url( $args[0] ?? '' );

		if ( $result instanceof WP_Error ) {
			WP_CLI::error( $result->get_error_message(), false );
			WP_CLI::halt( 2 );
		}

		self::json( $result );

		if ( array() !== $result['unblocked'] ) {
			WP_CLI::halt( 1 );
		}
	}

	/**
	 * Saves service changes, optionally bumping the revision afterwards.
	 *
	 * @param array<string, mixed>|WP_Error $result        Result of a Manager call.
	 * @param bool                          $bump_revision Whether to ask every visitor again.
	 */
	private function changed( $result, bool $bump_revision ): void {
		if ( $result instanceof WP_Error ) {
			WP_CLI::error( $result->get_error_message() );
		}

		if ( $bump_revision ) {
			$bumped = $this->manager->update( array(), true );
			$result = $bumped instanceof WP_Error ? $bumped : array_merge( $result, $bumped );
		}

		$this->result( $result, 'service' );
	}

	/**
	 * Prints the relevant part of a result and its warnings.
	 *
	 * @param array<string, mixed>|WP_Error $result Result of a Manager call.
	 * @param string                        $key    Part to print.
	 */
	private function result( $result, string $key ): void {
		if ( $result instanceof WP_Error ) {
			WP_CLI::error( $result->get_error_message() );
		}

		if ( 'warnings' !== $key && isset( $result[ $key ] ) ) {
			self::json( $result[ $key ] );
		}

		foreach ( $result['warnings'] as $warning ) {
			WP_CLI::warning( sprintf( '%1$s: %2$s', $warning['service'], $warning['message'] ) );
		}

		WP_CLI::success( sprintf( 'Saved. Consent version: %d.', $result['settings']['revision'] ) );
	}

	/**
	 * Service fields from key=value parameters and options.
	 *
	 * @param array<int, string>    $params     key=value pairs.
	 * @param array<string, string> $assoc_args Options.
	 * @return array<string, mixed>
	 */
	private static function fields( array $params, array $assoc_args ): array {
		$fields = isset( $assoc_args['data'] ) ? self::object( $assoc_args['data'] ) : array();

		foreach ( array( 'id', 'category' ) as $key ) {
			if ( isset( $assoc_args[ $key ] ) ) {
				$fields[ $key ] = $assoc_args[ $key ];
			}
		}

		if ( isset( $assoc_args['disabled'] ) ) {
			$fields['enabled'] = false;
		}

		foreach ( $params as $param ) {
			if ( ! str_contains( $param, '=' ) ) {
				WP_CLI::error( sprintf( 'Expected key=value, got "%s".', $param ) );
			}

			[ $key, $value ]          = explode( '=', $param, 2 );
			$fields['params'][ $key ] = $value;
		}

		return $fields;
	}

	/**
	 * Decodes a JSON object.
	 *
	 * @param string $json JSON.
	 * @return array<string, mixed>
	 */
	private static function object( string $json ): array {
		$value = json_decode( $json, true );

		if ( ! is_array( $value ) || ( array() !== $value && array_is_list( $value ) ) ) {
			WP_CLI::error( 'Expected a JSON object.' );
		}

		return $value;
	}

	/**
	 * Prints a value as pretty JSON.
	 *
	 * @param mixed $value Value.
	 */
	private static function json( $value ): void {
		WP_CLI::line( (string) wp_json_encode( $value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
	}
}
