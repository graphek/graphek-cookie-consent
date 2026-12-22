<?php
/**
 * Frontend integration.
 *
 * @package Graphek\CookieConsent
 */

namespace Graphek\CookieConsent\Frontend;

use Graphek\CookieConsent\Assets;
use Graphek\CookieConsent\Blocking\OutputBuffer;
use Graphek\CookieConsent\Rest\SettingsController;
use Graphek\CookieConsent\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Enqueues the consent banner and passes the configuration to it.
 */
final class Frontend {

	public const HANDLE = 'graphek-cookie-consent';

	/**
	 * Constructor.
	 *
	 * @param Settings          $settings      Settings repository.
	 * @param ConfigBuilder     $builder       Configuration builder.
	 * @param OutputBuffer|null $output_buffer Output buffer; its rules decide which video APIs
	 *                                         the frontend holds back.
	 */
	public function __construct(
		private readonly Settings $settings,
		private readonly ConfigBuilder $builder,
		private readonly ?OutputBuffer $output_buffer = null
	) {}

	/**
	 * Registers hooks.
	 */
	public function register(): void {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Enqueues assets when the banner is enabled.
	 */
	public function enqueue(): void {
		$settings = $this->settings->get();

		if ( ! Context::is_enabled( $settings ) ) {
			return;
		}

		if ( ! Assets::enqueue( 'frontend', self::HANDLE, array( 'strategy' => 'defer' ) ) ) {
			return;
		}

		// After the stylesheet with the library CSS, so the custom properties win.
		wp_add_inline_style( self::HANDLE, Theme::css( $settings ) );

		// Page builder editors need the styles of the shortcodes, but no banner.
		if ( ! Context::is_banner_active( $settings ) ) {
			wp_dequeue_script( self::HANDLE );
			return;
		}

		$language = Context::language();
		$data     = array(
			'config'      => $this->builder->build( $settings, $language ),
			'embeds'      => $this->builder->embeds( $settings, $language, $this->output_buffer?->active_rules() ),
			'consentMode' => ConsentMode::data( $settings ),
			'consentLog'  => $settings['general']['consent_log']
				? array( 'url' => rest_url( SettingsController::NAMESPACE . '/consent' ) )
				: null,
			'floating'    => $this->builder->floating_button( $settings, $language ),
			// src/frontend/withdrawal.js loads the page again, but must not send a form twice.
			'withdrawal'  => array( 'post' => 'POST' === sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) ),
		);

		wp_add_inline_script(
			self::HANDLE,
			'window.graphekCookieConsentData = ' . wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . ';',
			'before'
		);
	}
}
