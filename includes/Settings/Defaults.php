<?php
/**
 * Default settings.
 *
 * @package Graphek\CookieConsent
 */

namespace Graphek\CookieConsent\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Provides the default configuration and the allowed values for enumerated settings.
 *
 * Visitor-facing default texts are gettext strings (I18n\Texts resolves them per language).
 * The settings only hold the site owner's changes, so the defaults carry no texts.
 */
final class Defaults {

	/**
	 * Allowed consent modal layouts (orestbida/cookieconsent guiOptions).
	 */
	public const CONSENT_LAYOUTS = array( 'box', 'box wide', 'box inline', 'cloud', 'cloud inline', 'bar', 'bar inline' );

	/**
	 * Allowed consent modal positions for box and cloud layouts.
	 */
	public const CONSENT_POSITIONS = array(
		'top left',
		'top center',
		'top right',
		'middle left',
		'middle center',
		'middle right',
		'bottom left',
		'bottom center',
		'bottom right',
	);

	/**
	 * Allowed consent modal positions for bar layouts (the library ignores the horizontal part).
	 */
	public const BAR_POSITIONS = array( 'top', 'bottom' );

	/**
	 * Allowed preferences modal layouts.
	 */
	public const PREFERENCES_LAYOUTS = array( 'box', 'bar', 'bar wide' );

	/**
	 * Allowed preferences modal positions (only relevant for bar layouts).
	 */
	public const PREFERENCES_POSITIONS = array( 'left', 'right' );

	/**
	 * Google Consent Mode: off, basic (Google tags stay blocked until consent) or advanced
	 * (Google tags load before consent and send cookieless pings).
	 */
	public const CONSENT_MODES = array( 'off', 'basic', 'advanced' );

	/**
	 * Consent types of Google Consent Mode, see
	 * https://support.google.com/google-ads/answer/13802165.
	 */
	public const CONSENT_SIGNALS = array(
		'ad_storage',
		'ad_user_data',
		'ad_personalization',
		'analytics_storage',
		'functionality_storage',
		'personalization_storage',
		'security_storage',
	);

	/**
	 * Consent types a strictly necessary category may grant. They are granted without
	 * consent, so advertising, analytics and personalization are excluded.
	 */
	public const NECESSARY_SIGNALS = array( 'functionality_storage', 'security_storage' );

	/**
	 * Consent types Google requires a default for (Consent Mode v2).
	 */
	public const REQUIRED_SIGNALS = array( 'ad_storage', 'ad_user_data', 'ad_personalization', 'analytics_storage' );

	/**
	 * Consent types of the default categories. Also used for saved categories without the
	 * field (settings from before Consent Mode support).
	 */
	public const CATEGORY_SIGNALS = array(
		'analytics' => array( 'analytics_storage' ),
		'marketing' => array( 'ad_storage', 'ad_user_data', 'ad_personalization' ),
	);

	/**
	 * Colors of the consent box. The remaining colors (hover, borders, category blocks,
	 * switches) are derived from these (Frontend\Theme).
	 */
	public const COLOR_KEYS = array( 'background', 'text', 'accent', 'accent_text', 'secondary' );

	/**
	 * Light colors, taken from the CookieConsent defaults.
	 */
	public const COLORS_LIGHT = array(
		'background'  => '#ffffff',
		'text'        => '#2c2f31',
		'accent'      => '#30363c',
		'accent_text' => '#ffffff',
		'secondary'   => '#eaeff2',
	);

	/**
	 * Dark colors (prefers-color-scheme: dark), taken from the CookieConsent dark mode.
	 */
	public const COLORS_DARK = array(
		'background'  => '#161a1c',
		'text'        => '#ebf3f6',
		'accent'      => '#c2d0e0',
		'accent_text' => '#161a1c',
		'secondary'   => '#242c31',
	);

	/**
	 * Corner radius presets.
	 */
	public const RADII = array( 'none', 'small', 'medium', 'large' );

	/**
	 * Sides of the floating button that reopens the settings.
	 */
	public const FLOATING_POSITIONS = array( 'left', 'right' );

	/**
	 * Text keys and whether they allow limited HTML.
	 */
	public const TEXT_KEYS = array(
		'consent_title'           => false,
		'consent_description'     => true,
		'accept_all'              => false,
		'accept_necessary'        => false,
		'show_preferences'        => false,
		'preferences_title'       => false,
		'preferences_description' => true,
		'save_preferences'        => false,
		'close_label'             => false,
		'privacy_label'           => false,
		'imprint_label'           => false,
		'service_counter'         => false,
		'table_service'           => false,
		'table_purpose'           => false,
		'table_cookies'           => false,
		'provider_privacy'        => false,
		'transfer_label'          => false,
		'embed_notice'            => false,
		'embed_load'              => false,
		'embed_always'            => false,
		'recaptcha_notice'        => false,
		'recaptcha_allow'         => false,
		'consent_id_title'        => false,
		'consent_id_description'  => false,
		'own_cookie_service'      => false,
		'own_cookie_purpose'      => false,
		'own_cookie_duration'     => false,
	);

	/**
	 * Returns the complete default settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function get(): array {
		return array(
			'revision'   => 1,
			'general'    => array(
				'enabled'             => true,
				'privacy_page_id'     => 0,
				'imprint_page_id'     => 0,
				'cookie_name'         => 'graphek_cc',
				'cookie_expires_days' => 182,
				// Cookie of a previous CookieConsent v3 banner, with that library's defaults.
				'legacy_cookie'       => array(
					'enabled'    => false,
					'name'       => 'cc_cookie',
					'revision'   => 0,
					// Category ID => name in the previous banner, only where it differs.
					'categories' => array(),
				),
				'respect_gpc'         => false,
				'auto_block'          => true,
				'consent_mode'        => 'basic',
				'ads_data_redaction'  => true,
				'url_passthrough'     => false,
				'consent_log'         => true,
				'consent_log_days'    => 1095,
				// Off by default: links in the footer or menu are the usual way to reopen it.
				'floating_button'     => false,
				'floating_position'   => 'left',
				// Off by default: deleting the plugin must not destroy the proof of consent unnoticed.
				'delete_data'         => false,
			),
			'layout'     => array(
				'consent_layout'           => 'box',
				'consent_position'         => 'bottom right',
				'preferences_layout'       => 'box',
				'preferences_position'     => 'right',
				'equal_weight_buttons'     => true,
				'flip_buttons'             => false,
				'show_close_icon'          => false,
				'disable_page_interaction' => false,
				'colors'                   => array(
					'light' => self::COLORS_LIGHT,
					'dark'  => self::COLORS_DARK,
				),
				'dark_mode'                => false,
				'radius'                   => 'medium',
				'inherit_font'             => true,
			),
			'categories' => self::categories(),
			'services'   => array(),
			'texts'      => array(),
		);
	}

	/**
	 * Default categories.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function categories(): array {
		return array(
			array(
				'id'              => 'necessary',
				'read_only'       => true,
				'consent_signals' => array(),
				'label'           => array(),
				'description'     => array(),
			),
			array(
				'id'              => 'analytics',
				'read_only'       => false,
				'consent_signals' => self::CATEGORY_SIGNALS['analytics'],
				'label'           => array(),
				'description'     => array(),
			),
			array(
				'id'              => 'marketing',
				'read_only'       => false,
				'consent_signals' => self::CATEGORY_SIGNALS['marketing'],
				'label'           => array(),
				'description'     => array(),
			),
			array(
				'id'              => 'external',
				'read_only'       => false,
				'consent_signals' => array(),
				'label'           => array(),
				'description'     => array(),
			),
		);
	}

	/**
	 * Default texts of the default categories in the current locale, keyed by category ID.
	 *
	 * @return array<string, array{label: string, description: string}>
	 */
	public static function category_texts(): array {
		return array(
			'necessary' => array(
				'label'       => _x( 'Strictly necessary', 'cookie category', 'graphek-cookie-consent' ),
				'description' => __( 'These cookies are required for the website to work, for example to store your cookie choice. They cannot be disabled.', 'graphek-cookie-consent' ),
			),
			'analytics' => array(
				'label'       => _x( 'Analytics', 'cookie category', 'graphek-cookie-consent' ),
				'description' => __( 'These services help us understand how visitors use the website. The data is evaluated in aggregated form.', 'graphek-cookie-consent' ),
			),
			'marketing' => array(
				'label'       => _x( 'Marketing', 'cookie category', 'graphek-cookie-consent' ),
				'description' => __( 'These services are used to measure advertising and make it more relevant.', 'graphek-cookie-consent' ),
			),
			'external'  => array(
				'label'       => _x( 'External media', 'cookie category', 'graphek-cookie-consent' ),
				'description' => __( 'Content from video platforms, map services and social networks. Loading it transfers data to the respective provider.', 'graphek-cookie-consent' ),
			),
		);
	}

	/**
	 * Default banner texts in the current locale.
	 *
	 * These texts face visitors of the site, not admins.
	 *
	 * @return array<string, string>
	 */
	public static function texts(): array {
		return array(
			'consent_title'           => __( 'We use cookies', 'graphek-cookie-consent' ),
			'consent_description'     => __( 'We use cookies and similar technologies that are necessary to run this website. Additional services, for example for statistics or external media, are only used with your consent. You can change your choice at any time.', 'graphek-cookie-consent' ),
			'accept_all'              => __( 'Accept all', 'graphek-cookie-consent' ),
			'accept_necessary'        => __( 'Necessary only', 'graphek-cookie-consent' ),
			'show_preferences'        => _x( 'Settings', 'banner button', 'graphek-cookie-consent' ),
			'preferences_title'       => __( 'Cookie settings', 'graphek-cookie-consent' ),
			'preferences_description' => __( 'Choose which categories you want to allow. You can change your choice at any time.', 'graphek-cookie-consent' ),
			'save_preferences'        => __( 'Save selection', 'graphek-cookie-consent' ),
			'close_label'             => __( 'Close', 'graphek-cookie-consent' ),
			'privacy_label'           => __( 'Privacy policy', 'graphek-cookie-consent' ),
			'imprint_label'           => __( 'Legal notice', 'graphek-cookie-consent' ),
			/* translators: Singular and plural separated by "|", shown next to the number of services of a category. */
			'service_counter'         => __( 'Service|Services', 'graphek-cookie-consent' ),
			'table_service'           => _x( 'Service', 'table header', 'graphek-cookie-consent' ),
			'table_purpose'           => _x( 'Purpose', 'table header', 'graphek-cookie-consent' ),
			'table_cookies'           => _x( 'Cookies', 'table header', 'graphek-cookie-consent' ),
			'provider_privacy'        => __( 'Privacy policy of the provider', 'graphek-cookie-consent' ),
			'transfer_label'          => __( 'Third-country transfer', 'graphek-cookie-consent' ),
			/* translators: Keep {service}, it is replaced with the name of the service. */
			'embed_notice'            => __( 'This content is provided by {service}. Loading it transfers data to the provider, including your IP address.', 'graphek-cookie-consent' ),
			'embed_load'              => __( 'Load content', 'graphek-cookie-consent' ),
			/* translators: Keep {service}, it is replaced with the name of the service. */
			'embed_always'            => __( 'Always allow {service}', 'graphek-cookie-consent' ),
			/* translators: Keep {service}, it is replaced with the name of the service. */
			'recaptcha_notice'        => __( 'This form is protected against spam by {service}. Sending it requires your consent, which transfers data to the provider.', 'graphek-cookie-consent' ),
			/* translators: Keep {service}, it is replaced with the name of the service. */
			'recaptcha_allow'         => __( 'Allow {service}', 'graphek-cookie-consent' ),
			'consent_id_title'        => __( 'Your consent', 'graphek-cookie-consent' ),
			/* translators: Keep {consent_id}, it is replaced with the visitor's consent ID. */
			'consent_id_description'  => __( 'Your consent ID is {consent_id}. Please quote this ID if you have questions about your consent.', 'graphek-cookie-consent' ),
			'own_cookie_service'      => __( 'Cookie consent', 'graphek-cookie-consent' ),
			'own_cookie_purpose'      => __( 'Stores your choice in this banner (allowed categories and services, a random consent ID and the time of your choice), so you are not asked again on every page.', 'graphek-cookie-consent' ),
			/* translators: Two forms separated by "|": for 1 day, then for any other number. Keep {days}, it is replaced with the number of days. */
			'own_cookie_duration'     => __( '{days} day|{days} days', 'graphek-cookie-consent' ),
		);
	}
}
