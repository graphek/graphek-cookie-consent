<?php
/**
 * REST endpoint for the settings.
 *
 * @package Graphek\CookieConsent
 */

namespace Graphek\CookieConsent\Rest;

use Graphek\CookieConsent\Frontend\ConfigBuilder;
use Graphek\CookieConsent\Frontend\Theme;
use Graphek\CookieConsent\I18n\Languages;
use Graphek\CookieConsent\Settings\Schema;
use Graphek\CookieConsent\Settings\Settings;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Exposes GET and POST on /graphek-cookie-consent/v1/settings for administrators.
 */
final class SettingsController {

	public const NAMESPACE = 'graphek-cookie-consent/v1';

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Settings repository.
	 */
	public function __construct( private readonly Settings $settings ) {}

	/**
	 * Registers the routes.
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/settings',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_settings' ),
					'permission_callback' => array( $this, 'can_manage' ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_settings' ),
					'permission_callback' => array( $this, 'can_manage' ),
					'args'                => array(
						'settings'      => array(
							'type'     => 'object',
							'required' => true,
						),
						'bump_revision' => array(
							'type'    => 'boolean',
							'default' => false,
						),
					),
				),
				// Shown for OPTIONS requests. Not used to validate: sanitizing is lenient on
				// purpose and documented by the schema.
				'schema' => array( Schema::class, 'settings' ),
			)
		);

		$this->register_preview_route();
	}

	/**
	 * Registers the preview route: builds the banner configuration and CSS from unsaved
	 * settings, so the admin preview uses exactly the code of the site.
	 */
	private function register_preview_route(): void {
		register_rest_route(
			self::NAMESPACE,
			'/preview',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'preview' ),
				'permission_callback' => array( $this, 'can_manage' ),
				'args'                => array(
					'settings' => array(
						'type'     => 'object',
						'required' => true,
					),
					'language' => array(
						'type'    => 'string',
						'enum'    => Languages::locales(),
						'default' => Languages::first(),
					),
					'scheme'   => array(
						'type'    => 'string',
						'enum'    => array( 'light', 'dark' ),
						'default' => 'light',
					),
				),
			)
		);
	}

	/**
	 * Returns configuration and CSS for the preview. Nothing is stored.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function preview( WP_REST_Request $request ): WP_REST_Response {
		$input    = $request->get_param( 'settings' );
		$settings = $this->settings->sanitize( is_array( $input ) ? $input : array() );

		return new WP_REST_Response(
			array(
				'config' => ( new ConfigBuilder() )->build( $settings, (string) $request->get_param( 'language' ) ),
				'css'    => Theme::css( $settings, (string) $request->get_param( 'scheme' ) ),
			)
		);
	}

	/**
	 * Permission check.
	 */
	public function can_manage(): bool {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Returns the current settings.
	 */
	public function get_settings(): WP_REST_Response {
		return new WP_REST_Response( $this->settings->stored() );
	}

	/**
	 * Stores new settings. Sanitization happens in the repository.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function update_settings( WP_REST_Request $request ): WP_REST_Response {
		$input = $request->get_param( 'settings' );

		return new WP_REST_Response(
			$this->settings->save(
				is_array( $input ) ? $input : array(),
				(bool) $request->get_param( 'bump_revision' )
			)
		);
	}
}
