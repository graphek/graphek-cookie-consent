<?php
/**
 * REST endpoints of the consent log.
 *
 * @package Graphek\CookieConsent
 */

namespace Graphek\CookieConsent\ConsentLog;

use Graphek\CookieConsent\Rest\SettingsController;
use Graphek\CookieConsent\Settings\Settings;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * POST /consent (public): stores a consent event sent by the banner.
 * GET /consent-log (administrators): searches the log.
 *
 * The public route has no nonce: pages with the banner are usually cached, and a cached
 * nonce expires. Protection comes from strict validation and the rate limit, which only counts
 * valid requests (invalid ones are rejected without any write).
 */
final class ConsentLogController {

	/**
	 * Maximum entries per page in the admin list.
	 */
	private const MAX_PER_PAGE = 100;

	/**
	 * Constructor.
	 *
	 * @param Settings    $settings Settings repository.
	 * @param Store       $store    Log table.
	 * @param Validator   $validator Event validation.
	 * @param RateLimiter $limiter  Rate limit.
	 */
	public function __construct(
		private readonly Settings $settings,
		private readonly Store $store,
		private readonly Validator $validator,
		private readonly RateLimiter $limiter
	) {}

	/**
	 * Registers the routes.
	 */
	public function register_routes(): void {
		register_rest_route(
			SettingsController::NAMESPACE,
			'/consent',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'create' ),
				// Public on purpose: anonymous visitors report their own consent.
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			SettingsController::NAMESPACE,
			'/consent-log',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'search' ),
				'permission_callback' => static fn(): bool => current_user_can( 'manage_options' ),
				'args'                => array(
					'search'   => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => array( self::class, 'sanitize_search' ),
					),
					'page'     => array(
						'type'    => 'integer',
						'default' => 1,
						'minimum' => 1,
					),
					'per_page' => array(
						'type'    => 'integer',
						'default' => 20,
						'minimum' => 1,
						'maximum' => self::MAX_PER_PAGE,
					),
				),
			)
		);
	}

	/**
	 * Reduces a search term to the characters of a consent ID.
	 *
	 * @param mixed $value Raw value.
	 */
	public static function sanitize_search( $value ): string {
		return substr( (string) preg_replace( '/[^0-9a-f-]/', '', strtolower( trim( (string) $value ) ) ), 0, 36 );
	}

	/**
	 * Stores a consent event.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function create( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$settings = $this->settings->get();

		// Only the settings decide: the filter graphek_cc_enabled may depend on the page, which a
		// REST request does not have.
		if ( ! $settings['general']['consent_log'] || ! $settings['general']['enabled'] ) {
			return new WP_Error( 'graphek_cc_consent_log_disabled', 'The consent log is disabled.', array( 'status' => 403 ) );
		}

		// Validation first: it only reads the settings, so invalid requests cause no writes.
		$body   = $request->get_json_params();
		$record = $this->validator->validate( is_array( $body ) ? $body : array(), $settings );

		if ( is_wp_error( $record ) ) {
			return $record;
		}

		if ( ! $this->limiter->allow() ) {
			return new WP_Error( 'graphek_cc_rate_limited', 'Too many requests.', array( 'status' => 429 ) );
		}

		Store::maybe_install();
		$stored = $this->store->insert( $record );

		if ( null === $stored ) {
			return new WP_Error( 'graphek_cc_consent_log_failed', 'The consent could not be stored.', array( 'status' => 500 ) );
		}

		return new WP_REST_Response( array( 'stored' => $stored ), $stored ? 201 : 200 );
	}

	/**
	 * Searches the log.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function search( WP_REST_Request $request ): WP_REST_Response {
		Store::maybe_install();

		$per_page = (int) $request->get_param( 'per_page' );
		$result   = $this->store->search( (string) $request->get_param( 'search' ), (int) $request->get_param( 'page' ), $per_page );

		return new WP_REST_Response(
			array(
				'items' => $result['items'],
				'total' => $result['total'],
				'pages' => (int) ceil( $result['total'] / $per_page ),
			)
		);
	}
}
