<?php
/**
 * Request context shared by the frontend components.
 *
 * @package Graphek\CookieConsent
 */

namespace Graphek\CookieConsent\Frontend;

use Graphek\CookieConsent\I18n\Languages;
use Graphek\CookieConsent\I18n\Texts;

defined( 'ABSPATH' ) || exit;

/**
 * Answers "is the banner active on this request?" and "which language?" in one place, so
 * the banner, the script blocker and the shortcode always agree.
 */
final class Context {

	/**
	 * Query parameters of page builder editors and previews. Checked in the plugin sources:
	 * Elementor, Beaver Builder, Brizy, SiteOrigin, Visual Composer. Not checked, because the
	 * plugins are not on WordPress.org: Divi, Bricks, Oxygen, WPBakery, Thrive, Breakdance.
	 */
	private const EDITOR_QUERY_VARS = array(
		'elementor-preview',
		'fl_builder',
		'et_fb',
		'bricks',
		'ct_builder',
		'is-editor-iframe',
		'siteorigin_panels_live_editor',
		'vcv-editable',
		'vc_editable',
		'tve',
		'breakdance_iframe',
	);

	/**
	 * Whether the banner (and with it the consent API) is output on the current request.
	 *
	 * Blocking scripts without the banner would disable those services for good, because
	 * nothing could ever release them. Callers must therefore use this single check.
	 *
	 * @param array<string, mixed> $settings Sanitized settings.
	 */
	public static function is_banner_active( array $settings ): bool {
		return self::is_enabled( $settings ) && ! self::is_editor_request();
	}

	/**
	 * Whether the banner is enabled for the current request, also in page builder editors.
	 *
	 * @param array<string, mixed> $settings Sanitized settings.
	 */
	public static function is_enabled( array $settings ): bool {
		$enabled = (bool) $settings['general']['enabled'] && is_readable( GRAPHEK_CC_DIR . 'build/frontend.asset.php' );

		/**
		 * Filters whether the consent banner is output on the current request.
		 *
		 * Disabling it also disables automatic script blocking for the request.
		 *
		 * @param bool                 $enabled  Whether the banner is enabled in the settings.
		 * @param array<string, mixed> $settings Plugin settings.
		 */
		return (bool) apply_filters( 'graphek_cc_enabled', $enabled, $settings );
	}

	/**
	 * Whether a logged-in user works in a page builder editor. The banner would cover the
	 * editor and blocking would break its previews. For everyone else the parameters have no
	 * effect, otherwise a link with one of them would load all services without consent.
	 */
	private static function is_editor_request(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only presence check, no data is processed.
		return array() !== array_intersect_key( array_flip( self::EDITOR_QUERY_VARS ), $_GET ) && is_user_logged_in();
	}

	/**
	 * Locale of the current request (I18n\Languages::current()).
	 */
	public static function language(): string {
		return Languages::current();
	}

	/**
	 * Texts in the current language.
	 *
	 * @param array<string, mixed> $settings Sanitized settings.
	 * @return array<string, string>
	 */
	public static function texts( array $settings ): array {
		return Texts::resolve( $settings, self::language() )['texts'];
	}
}
