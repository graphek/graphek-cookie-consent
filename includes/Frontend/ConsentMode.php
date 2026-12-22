<?php
/**
 * Google Consent Mode v2.
 *
 * @package Graphek\CookieConsent
 */

namespace Graphek\CookieConsent\Frontend;

use Graphek\CookieConsent\Settings\Defaults;
use Graphek\CookieConsent\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Sets the default consent state for Google tags; the frontend sends the update.
 *
 * Google requires the default before any Google tag runs
 * (https://developers.google.com/tag-platform/security/guides/consent), so it is printed
 * first in <head>. The output never depends on the visitor's consent cookie (page cache):
 * the default is always "denied" for optional categories, src/frontend/consent-mode.js
 * sends the stored choice as an update.
 */
final class ConsentMode {

	/**
	 * Milliseconds Google tags wait for the update. CookieConsent releases blocked tags
	 * before it dispatches its consent events, so the update follows the tag code.
	 */
	private const WAIT_FOR_UPDATE = 500;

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
		// Before the service snippets (priority 2) and every other tag.
		add_action( 'wp_head', array( $this, 'print' ), 1 );
	}

	/**
	 * Prints the default consent state.
	 */
	public function print(): void {
		$settings = $this->settings->get();
		$data     = self::data( $settings );

		// Without the banner nobody can consent, so Consent Mode would stay denied.
		if ( null === $data || ! Context::is_banner_active( $settings ) ) {
			return;
		}

		$defaults                    = $data['defaults'];
		$defaults['wait_for_update'] = self::WAIT_FOR_UPDATE;

		$code = "window.dataLayer = window.dataLayer || [];\n"
			. "function gtag(){dataLayer.push(arguments);}\n"
			. "gtag('consent', 'default', " . wp_json_encode( $defaults ) . ");\n";

		// Both options act whenever a Google tag runs while advertising storage is denied,
		// in basic mode too (e.g. only analytics accepted, combined Google tag with Ads).
		if ( $settings['general']['ads_data_redaction'] ) {
			$code .= "gtag('set', 'ads_data_redaction', true);\n";
		}

		if ( $settings['general']['url_passthrough'] ) {
			$code .= "gtag('set', 'url_passthrough', true);\n";
		}

		$code .= self::stored_update( $settings, $data );

		// The id keeps the output buffer from blocking the script; data-cfasync: see Optimizers.
		wp_print_inline_script_tag(
			$code,
			array(
				'id'           => 'graphek-cookie-consent-consent-mode',
				'data-cfasync' => 'false',
			)
		);
	}

	/**
	 * Script that sends the stored choice of returning visitors right after the default
	 * (src/frontend/consent-mode-stored.js). Without it, the update would come from the
	 * deferred bundle, after the Google tags have started, and could miss wait_for_update
	 * on slow pages.
	 *
	 * @param array<string, mixed>                                                                  $settings Sanitized settings.
	 * @param array{categories: array<string, array<int, string>>, defaults: array<string, string>} $data     Consent Mode data.
	 */
	private static function stored_update( array $settings, array $data ): string {
		$file = GRAPHEK_CC_DIR . 'src/frontend/consent-mode-stored.js';
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local plugin file.
		$code = is_readable( $file ) ? (string) file_get_contents( $file ) : '';
		$code = strstr( $code, 'function graphekCcStoredConsent' );

		// The doc comment above the function stays in the source file only.
		if ( false === $code ) {
			return '';
		}

		$config = wp_json_encode(
			array(
				'cookie'     => $settings['general']['cookie_name'],
				'revision'   => $settings['revision'],
				'categories' => (object) $data['categories'],
				'defaults'   => $data['defaults'],
			)
		);

		return $code . "\ngraphekCcStoredConsent(" . $config . ");\n";
	}

	/**
	 * Consent Mode data, null when it is off.
	 *
	 * - categories: consent types per optional category (granted while it is accepted),
	 * - defaults: default state of every used consent type; types of strictly necessary
	 *   categories are granted, all others denied.
	 *
	 * @param array<string, mixed> $settings Sanitized settings.
	 * @return array{categories: array<string, array<int, string>>, defaults: array<string, string>}|null
	 */
	public static function data( array $settings ): ?array {
		if ( 'off' === $settings['general']['consent_mode'] ) {
			return null;
		}

		$categories = array();
		$granted    = array();

		foreach ( $settings['categories'] as $category ) {
			if ( $category['read_only'] ) {
				$granted = array_merge( $granted, $category['consent_signals'] );
			} elseif ( array() !== $category['consent_signals'] ) {
				$categories[ $category['id'] ] = $category['consent_signals'];
			}
		}

		$used     = array_merge( Defaults::REQUIRED_SIGNALS, $granted, ...array_values( $categories ) );
		$defaults = array();

		// Order of Defaults::CONSENT_SIGNALS, so the output is stable.
		foreach ( array_intersect( Defaults::CONSENT_SIGNALS, $used ) as $signal ) {
			$defaults[ $signal ] = in_array( $signal, $granted, true ) ? 'granted' : 'denied';
		}

		return array(
			'categories' => $categories,
			'defaults'   => $defaults,
		);
	}
}
