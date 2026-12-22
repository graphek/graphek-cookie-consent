<?php
/**
 * Cookie of the previous banner.
 *
 * @package Graphek\CookieConsent
 */

namespace Graphek\CookieConsent\Frontend;

use Graphek\CookieConsent\Services\Services;
use Graphek\CookieConsent\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Writes the visitor's choice to the cookie of the previous banner as well, so tags and
 * scripts that read it keep working. The browser does the work
 * (src/frontend/legacy-cookie.js); the output never depends on the visitor (page cache).
 */
final class LegacyCookie {

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Settings repository.
	 */
	public function __construct( private readonly Settings $settings ) {}

	/**
	 * Registers hooks.
	 */
	public function register(): void {
		// First, before the tags in wp_head that may read the cookie.
		add_action( 'wp_head', array( $this, 'print' ), PHP_INT_MIN );
	}

	/**
	 * Prints the script.
	 */
	public function print(): void {
		$settings = $this->settings->get();
		$data     = self::data( $settings );

		if ( null === $data || ! Context::is_banner_active( $settings ) ) {
			return;
		}

		$source = InlineScript::source( 'stored-consent', 'legacy-cookie' );

		if ( '' !== $source ) {
			InlineScript::print( 'legacy-cookie', $source . 'graphekCcLegacyCookie(' . wp_json_encode( $data ) . ");\n" );
		}
	}

	/**
	 * Data for the script, null when the option is off.
	 *
	 * @param array<string, mixed> $settings Sanitized settings.
	 * @return array{name: string, revision: int, categories: array<string, array<int, string>>, services: object, cookie: string, cookieRevision: int}|null
	 */
	public static function data( array $settings ): ?array {
		$legacy = $settings['general']['legacy_cookie'];

		if ( ! $legacy['enabled'] ) {
			return null;
		}

		$categories = array();
		$grouped    = Services::by_category( $settings );
		$services   = array();

		foreach ( $settings['categories'] as $category ) {
			$categories[ $legacy['categories'][ $category['id'] ] ?? $category['id'] ][] = $category['id'];

			// Strictly necessary services cannot be rejected.
			if ( ! $category['read_only'] && isset( $grouped[ $category['id'] ] ) ) {
				$services[ $category['id'] ] = array_column( $grouped[ $category['id'] ], 'id' );
			}
		}

		return array(
			'name'           => $legacy['name'],
			'revision'       => $legacy['revision'],
			'categories'     => $categories,
			'services'       => (object) $services,
			'cookie'         => $settings['general']['cookie_name'],
			'cookieRevision' => $settings['revision'],
		);
	}
}
