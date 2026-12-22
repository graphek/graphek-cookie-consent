<?php
/**
 * Shortcode that lets visitors reopen the consent settings.
 *
 * @package Graphek\CookieConsent
 */

namespace Graphek\CookieConsent\Frontend;

use Graphek\CookieConsent\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Provides [graphek_cookie_settings label="…" class="…"].
 *
 * The button carries data-cc="show-preferencesModal", which the frontend script handles
 * (also for content inserted after page load). Without the banner it renders nothing.
 */
final class SettingsLink {

	public const SHORTCODE = 'graphek_cookie_settings';

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Settings repository.
	 */
	public function __construct( private readonly Settings $settings ) {}

	/**
	 * Registers the shortcode.
	 */
	public function register(): void {
		add_shortcode( self::SHORTCODE, array( $this, 'render' ) );
	}

	/**
	 * Renders the button.
	 *
	 * @param array<string, string>|string $atts Shortcode attributes.
	 */
	public function render( $atts ): string {
		$settings = $this->settings->get();

		// Without the banner the button could not open anything. In page builder editors it
		// stays visible.
		if ( ! Context::is_enabled( $settings ) ) {
			return '';
		}

		$default_label = Context::texts( $settings )['preferences_title'];

		$atts = shortcode_atts(
			array(
				'label' => $default_label,
				'class' => '',
			),
			is_array( $atts ) ? $atts : array(),
			self::SHORTCODE
		);

		$label   = '' !== trim( (string) $atts['label'] ) ? (string) $atts['label'] : $default_label;
		$classes = array_filter( array_map( 'sanitize_html_class', preg_split( '/\s+/', 'graphek-cc-settings-link ' . $atts['class'] ) ) );

		return sprintf(
			'<button type="button" class="%s" data-cc="show-preferencesModal">%s</button>',
			esc_attr( implode( ' ', $classes ) ),
			esc_html( $label )
		);
	}
}
