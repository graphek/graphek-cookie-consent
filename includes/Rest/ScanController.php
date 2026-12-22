<?php
/**
 * REST endpoints for the privacy check on the settings page.
 *
 * @package Graphek\CookieConsent
 */

namespace Graphek\CookieConsent\Rest;

use Graphek\CookieConsent\Management\Scanner;
use Graphek\CookieConsent\Settings\Settings;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * GET /scan/pages suggests pages to check, POST /scan loads one page of the site as a new
 * visitor and lists what it loads. Administrators only.
 */
final class ScanController {

	/**
	 * Recently changed pages suggested besides home, privacy policy and imprint.
	 */
	private const RECENT_PAGES = 6;

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Settings repository.
	 * @param Scanner  $scanner  Scanner.
	 */
	public function __construct(
		private readonly Settings $settings,
		private readonly Scanner $scanner
	) {}

	/**
	 * Registers the routes.
	 */
	public function register_routes(): void {
		register_rest_route(
			SettingsController::NAMESPACE,
			'/scan',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'scan' ),
				'permission_callback' => array( $this, 'can_manage' ),
				'args'                => array(
					'url' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);

		register_rest_route(
			SettingsController::NAMESPACE,
			'/scan/pages',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'pages' ),
				'permission_callback' => array( $this, 'can_manage' ),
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
	 * Scans one page of the site.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function scan( WP_REST_Request $request ) {
		$result = $this->scanner->scan_url( trim( (string) $request->get_param( 'url' ) ) );

		// A foreign URL is the request's fault; a page that cannot be loaded is not.
		if ( is_wp_error( $result ) ) {
			return new WP_Error(
				$result->get_error_code(),
				$result->get_error_message(),
				array( 'status' => 'graphek_cc_foreign_url' === $result->get_error_code() ? 400 : 502 )
			);
		}

		return new WP_REST_Response( $result );
	}

	/**
	 * Pages worth checking: home, privacy policy, imprint, the latest post and recently
	 * changed pages, each URL once.
	 */
	public function pages(): WP_REST_Response {
		$general = $this->settings->get()['general'];
		$pages   = array(
			array(
				'url'   => home_url( '/' ),
				'title' => __( 'Home page', 'graphek-cookie-consent' ),
			),
		);

		$ids = array(
			$general['privacy_page_id'] ? $general['privacy_page_id'] : (int) get_option( 'wp_page_for_privacy_policy', 0 ),
			$general['imprint_page_id'],
		);
		$ids = array_merge(
			$ids,
			get_posts(
				array(
					'post_type'        => 'post',
					'post_status'      => 'publish',
					'numberposts'      => 1,
					'fields'           => 'ids',
					'has_password'     => false,
					'suppress_filters' => false,
				)
			),
			get_posts(
				array(
					'post_type'        => 'page',
					'post_status'      => 'publish',
					'numberposts'      => self::RECENT_PAGES,
					'orderby'          => 'modified',
					'fields'           => 'ids',
					'has_password'     => false,
					'suppress_filters' => false,
				)
			)
		);

		foreach ( array_unique( array_filter( array_map( 'intval', $ids ) ) ) as $id ) {
			if ( 'publish' !== get_post_status( $id ) || post_password_required( $id ) ) {
				continue;
			}

			$url = get_permalink( $id );
			if ( $url ) {
				$pages[] = array(
					'url'   => $url,
					'title' => wp_specialchars_decode( get_the_title( $id ), ENT_QUOTES ),
				);
			}
		}

		$seen = array();
		$list = array();
		foreach ( $pages as $page ) {
			if ( ! isset( $seen[ $page['url'] ] ) ) {
				$seen[ $page['url'] ] = true;
				$list[]               = $page;
			}
		}

		return new WP_REST_Response( $list );
	}
}
