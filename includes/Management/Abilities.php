<?php
/**
 * Abilities for AI agents and other clients (WordPress Abilities API, WP 6.9+).
 *
 * @package Graphek\CookieConsent
 */

namespace Graphek\CookieConsent\Management;

use Graphek\CookieConsent\Services\Templates;
use Graphek\CookieConsent\Settings\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the abilities. Clients such as the MCP Adapter discover them with their
 * schemas, so agents can read and change the consent setup without the settings page.
 */
final class Abilities {

	/**
	 * Ability category and namespace.
	 */
	public const CATEGORY = 'graphek-cookie-consent';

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
	 * Hooks into the Abilities API if WordPress has it.
	 */
	public function register(): void {
		if ( ! function_exists( 'wp_register_ability' ) || ! function_exists( 'wp_register_ability_category' ) ) {
			return;
		}

		add_action( 'wp_abilities_api_categories_init', array( $this, 'register_category' ) );
		add_action( 'wp_abilities_api_init', array( $this, 'register_abilities' ) );
	}

	/**
	 * Registers the ability category.
	 */
	public function register_category(): void {
		wp_register_ability_category(
			self::CATEGORY,
			array(
				'label'       => __( 'Cookie Consent', 'graphek-cookie-consent' ),
				'description' => __( 'Cookie banner, blocking of scripts and embeds until consent, Google Consent Mode.', 'graphek-cookie-consent' ),
			)
		);
	}

	/**
	 * Registers the abilities.
	 */
	public function register_abilities(): void {
		$service = self::embedded( Schema::service() );

		$this->ability(
			'get-guide',
			__( 'Get integration guide', 'graphek-cookie-consent' ),
			'Returns the integration guide for AI agents (Markdown): how the plugin blocks scripts and embeds, the HTML attributes, the JavaScript API window.graphekCookieConsent, the PHP filters, WP-CLI and typical tasks. Read it first.',
			null,
			fn(): array => array( 'markdown' => self::guide() ),
			array( 'readonly' => true )
		);

		$this->ability(
			'get-settings',
			__( 'Get settings', 'graphek-cookie-consent' ),
			'Returns the stored settings (categories, services, texts, layout, general options) and warnings about services that will not work as intended. Values added by the graphek_cc_settings filter are not included.',
			null,
			fn(): array => $this->manager->get(),
			array( 'readonly' => true )
		);

		$this->ability(
			'get-settings-schema',
			__( 'Get settings schema', 'graphek-cookie-consent' ),
			'Returns the JSON Schema of the settings with allowed values and descriptions.',
			null,
			fn(): array => Schema::settings(),
			array( 'readonly' => true )
		);

		$this->ability(
			'update-settings',
			__( 'Update settings', 'graphek-cookie-consent' ),
			'Merges partial settings into the stored settings. Objects are merged key by key, an empty object changes nothing; lists (categories, services, hosts) replace the stored list, so read the settings first and send the whole list. Entries of categories and services are merged with the stored entry of the same ID. Use add-service/update-service/remove-service for services. Set bump_revision after adding services or changing purposes, so every visitor is asked again.',
			array(
				'type'                 => 'object',
				'additionalProperties' => false,
				'required'             => array( 'settings' ),
				'properties'           => array(
					'settings'      => self::embedded( Schema::settings() ),
					'bump_revision' => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
			),
			fn( array $input ) => $this->manager->update( (array) $input['settings'], ! empty( $input['bump_revision'] ) ),
			array(
				'readonly'    => false,
				'destructive' => true,
				// Each call with bump_revision asks every visitor again.
				'idempotent'  => false,
			)
		);

		$this->ability(
			'list-templates',
			__( 'List service templates', 'graphek-cookie-consent' ),
			'Lists the service templates (Google Analytics, Tag Manager, YouTube, …) with their hosts, suggested category and parameters, e.g. measurement_id with its pattern.',
			null,
			fn(): array => array( 'templates' => $this->manager->templates() ),
			array( 'readonly' => true )
		);

		$this->ability(
			'add-service',
			__( 'Add service', 'graphek-cookie-consent' ),
			'Adds a service, usually from a template: its scripts and embeds are then blocked until the visitor consents, and the banner lists it. With a template, only id (default: template ID), category (default: the template suggestion) and params (e.g. measurement_id, which also adds the tracking code) are needed. Without template, give name, category and hosts/paths/inline rules. Returns warnings like the settings page.',
			array(
				'type'                 => 'object',
				'additionalProperties' => false,
				'properties'           => array(
					'template' => array(
						'type'        => 'string',
						'enum'        => array_merge( array( '' ), array_map( 'strval', array_keys( Templates::all() ) ) ),
						'default'     => '',
						'description' => 'Template ID, empty for a custom service.',
					),
					'service'  => array( 'default' => array() ) + $service,
				),
			),
			fn( array $input ) => $this->manager->add_service( (string) ( $input['template'] ?? '' ), (array) ( $input['service'] ?? array() ) ),
			array(
				'readonly'    => false,
				'destructive' => false,
				'idempotent'  => false,
			)
		);

		$this->ability(
			'update-service',
			__( 'Update service', 'graphek-cookie-consent' ),
			'Changes fields of a service, e.g. enabled, category or params. params are merged, lists replace the stored list.',
			array(
				'type'                 => 'object',
				'additionalProperties' => false,
				'required'             => array( 'id', 'changes' ),
				'properties'           => array(
					'id'      => array( 'type' => 'string' ),
					'changes' => $service,
				),
			),
			fn( array $input ) => $this->manager->update_service( (string) $input['id'], (array) $input['changes'] ),
			array(
				'readonly'    => false,
				'destructive' => true,
				'idempotent'  => true,
			)
		);

		$this->ability(
			'remove-service',
			__( 'Remove service', 'graphek-cookie-consent' ),
			'Removes a service. Its scripts are no longer blocked and the banner no longer lists it.',
			array(
				'type'                 => 'object',
				'additionalProperties' => false,
				'required'             => array( 'id' ),
				'properties'           => array(
					'id' => array( 'type' => 'string' ),
				),
			),
			fn( array $input ) => $this->manager->remove_service( (string) $input['id'] ),
			array(
				'readonly'    => false,
				'destructive' => true,
				'idempotent'  => true,
			)
		);

		$this->ability(
			'scan-page',
			__( 'Scan page', 'graphek-cookie-consent' ),
			'Loads a page of this site as an anonymous visitor and lists what is blocked (scripts, iframes, external stylesheets) and external scripts and iframes that still load before consent, with the template that would block them. Items of active services in a strictly necessary category are listed separately under necessary. Other external resources that load before consent (stylesheets, fonts, images, media, preconnect) are listed under resources with their kind; those with a template can wait for consent if that service is added, hosting them locally is better. settings_link tells whether the page has an element that reopens the cookie settings (needed for withdrawing consent unless the floating button is on). A page cache may serve an older version.',
			array(
				'type'                 => 'object',
				'additionalProperties' => false,
				'default'              => array(),
				'properties'           => array(
					'url' => array(
						'type'        => 'string',
						'default'     => '',
						'description' => 'Absolute URL on this site or a path such as /contact/. Empty: home page.',
					),
				),
			),
			fn( array $input ) => $this->scanner->scan_url( (string) ( $input['url'] ?? '' ) ),
			array( 'readonly' => true )
		);
	}

	/**
	 * The integration guide shipped with the plugin.
	 */
	public static function guide(): string {
		$file = GRAPHEK_CC_DIR . 'docs-agents/AGENTS.md';

		// A local file of the plugin, not a remote request.
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		return is_readable( $file ) ? (string) file_get_contents( $file ) : '';
	}

	/**
	 * Registers one ability for users who can manage options.
	 *
	 * @param string                    $name        Name without namespace.
	 * @param string                    $label       Label.
	 * @param string                    $description Description for agents (English, like the API).
	 * @param array<string, mixed>|null $input       Input schema, null for none.
	 * @param callable                  $execute     Callback.
	 * @param array<string, bool>       $annotations Behaviour hints.
	 */
	private function ability( string $name, string $label, string $description, ?array $input, callable $execute, array $annotations ): void {
		$schema = $input ?? array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'default'              => array(),
			'properties'           => array(),
		);
		$args   = array(
			'label'               => $label,
			'description'         => $description,
			'category'            => self::CATEGORY,
			// MCP clients may send an empty object for abilities without parameters.
			'input_schema'        => $schema,
			// WordPress sanitizes the input only since 7.2; before, "false" would stay a
			// non-empty string. Sanitizing twice changes nothing.
			'execute_callback'    => static function ( $data = null ) use ( $execute, $schema ) {
				$data = is_array( $data ) ? rest_sanitize_value_from_schema( $data, $schema, 'input' ) : array();

				return $execute( is_array( $data ) ? $data : array() );
			},
			'permission_callback' => static fn(): bool => current_user_can( 'manage_options' ),
			'meta'                => array(
				'annotations'  => $annotations,
				'public'       => true,
				'show_in_rest' => true,
				// Read by the MCP Adapter plugin to list the ability as an MCP tool.
				'mcp'          => array( 'public' => true ),
			),
		);

		wp_register_ability( self::CATEGORY . '/' . $name, $args );
	}

	/**
	 * A schema for use inside another one.
	 *
	 * @param array<string, mixed> $schema Schema.
	 * @return array<string, mixed>
	 */
	private static function embedded( array $schema ): array {
		unset( $schema['$schema'], $schema['title'] );

		return $schema;
	}
}
