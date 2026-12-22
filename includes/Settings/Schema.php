<?php
/**
 * JSON Schema of the settings.
 *
 * @package Graphek\CookieConsent
 */

namespace Graphek\CookieConsent\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Describes the settings as JSON Schema (draft 4 subset understood by
 * rest_validate_value_from_schema()), for the REST API, the abilities and WP-CLI.
 *
 * The schema documents the shape. Settings::sanitize() stays the authority: it also
 * normalizes values (e.g. colors, positions per layout) and drops unknown locales.
 */
final class Schema {

	/**
	 * Pattern of the keys of multilingual fields: WordPress locales such as de_DE or
	 * de_DE_formal.
	 */
	public const LOCALE_PATTERN = '^[a-z]{2,3}(_[A-Za-z0-9]+)*$';

	/**
	 * Schema of the complete settings object. No property is required: a missing one
	 * keeps its current value when settings are updated through Management\Manager.
	 *
	 * @return array<string, mixed>
	 */
	public static function settings(): array {
		return array(
			'$schema'              => 'http://json-schema.org/draft-04/schema#',
			'title'                => 'graphek-cookie-consent-settings',
			'type'                 => 'object',
			'additionalProperties' => false,
			'properties'           => array(
				'revision'   => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'readonly'    => true,
					'description' => 'Consent version. Raising it asks every visitor again; use the bump_revision option instead of setting it.',
				),
				'general'    => self::general(),
				'layout'     => self::layout(),
				'categories' => array(
					'type'        => 'array',
					'maxItems'    => Settings::MAX_CATEGORIES,
					'description' => 'Cookie categories in display order. Replaces the whole list when given.',
					'items'       => self::category(),
				),
				'services'   => array(
					'type'        => 'array',
					'maxItems'    => Settings::MAX_SERVICES,
					'description' => 'Services (scripts, embeds) and their blocking rules. Replaces the whole list when given.',
					'items'       => self::service(),
				),
				'texts'      => array(
					'type'                 => 'object',
					'description'          => 'Changed banner texts per locale. Texts not listed use the translated default.',
					'patternProperties'    => array(
						self::LOCALE_PATTERN => array(
							'type'                 => 'object',
							'additionalProperties' => false,
							'properties'           => array_map(
								static fn( bool $html ): array => array(
									'type'        => 'string',
									'description' => $html ? 'Limited HTML: a, br, em, strong.' : 'Plain text.',
								),
								Defaults::TEXT_KEYS
							),
						),
					),
					'additionalProperties' => false,
				),
			),
		);
	}

	/**
	 * Schema of a single service, also used by the abilities that change services.
	 *
	 * @return array<string, mixed>
	 */
	public static function service(): array {
		$list = array(
			'type'     => 'array',
			'maxItems' => Settings::MAX_LIST_ITEMS,
			'items'    => array( 'type' => 'string' ),
		);

		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'properties'           => array(
				'id'          => array(
					'type'        => 'string',
					'pattern'     => '^[a-z0-9_-]{1,40}$',
					'description' => 'Unique ID, used in data-service attributes. Changing it requires new consent.',
				),
				'template'    => array(
					'type'        => 'string',
					'description' => 'ID of the template the service was created from, empty for a custom service.',
				),
				'enabled'     => array( 'type' => 'boolean' ),
				'category'    => array(
					'type'        => 'string',
					'description' => 'ID of an existing category. Services in strictly necessary categories are listed but never blocked.',
				),
				'name'        => array( 'type' => 'string' ),
				'provider'    => array(
					'type'        => 'string',
					'description' => 'Name and address of the provider.',
				),
				'privacy_url' => array(
					'type'   => 'string',
					'format' => 'uri',
				),
				'description' => self::localized( 'Purpose shown in the banner; limited HTML. Empty: the template text.' ),
				'transfer'    => self::localized( 'Third-country transfer, e.g. country and legal basis. Empty: the template text.' ),
				'cookies'     => array(
					'type'     => 'array',
					'maxItems' => Settings::MAX_LIST_ITEMS,
					'items'    => array(
						'type'                 => 'object',
						'additionalProperties' => false,
						'properties'           => array(
							'name'     => array(
								'type'        => 'string',
								'description' => 'Cookie name; * is a wildcard. Matching cookies are deleted when the service is rejected.',
							),
							'duration' => self::localized( 'Lifetime shown in the banner.' ),
							'purpose'  => self::localized( 'Purpose shown in the banner.' ),
						),
					),
				),
				'hosts'       => $list + array( 'description' => 'Blocks scripts, iframes and stylesheets from these hosts and their subdomains, optionally with a path prefix (www.googletagmanager.com/gtag/js).' ),
				'paths'       => $list + array( 'description' => 'Blocks scripts of this site whose path starts with one of these prefixes (/matomo/).' ),
				'inline'      => $list + array( 'description' => 'Blocks inline scripts that contain one of these texts (fbq().' ),
				'params'      => array(
					'type'                 => 'object',
					'description'          => 'Template parameters, e.g. measurement_id. See the template list for names and patterns. Changing a parameter marked loads_code requires the unfiltered_html capability (or WP-CLI).',
					'additionalProperties' => array( 'type' => 'string' ),
				),
				'code'        => array(
					'type'        => 'string',
					'maxLength'   => Settings::MAX_CODE_LENGTH,
					'description' => 'JavaScript without <script> tags that runs once the visitor accepts the service. Changing it requires the unfiltered_html capability (or WP-CLI).',
				),
			),
		);
	}

	/**
	 * Schema of the general section.
	 *
	 * @return array<string, mixed>
	 */
	private static function general(): array {
		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'properties'           => array(
				'enabled'             => array(
					'type'        => 'boolean',
					'description' => 'Shows the banner and blocks scripts.',
				),
				'privacy_page_id'     => array(
					'type'        => 'integer',
					'minimum'     => 0,
					'description' => 'Page ID of the privacy policy; 0 uses the page from Settings > Privacy.',
				),
				'imprint_page_id'     => array(
					'type'        => 'integer',
					'minimum'     => 0,
					'description' => 'Page ID of the legal notice; 0 for none.',
				),
				'cookie_name'         => array(
					'type'        => 'string',
					'pattern'     => '^[A-Za-z0-9_-]+$',
					'description' => 'Name of the consent cookie. Changing it asks every visitor again.',
				),
				'cookie_expires_days' => array(
					'type'    => 'integer',
					'minimum' => 1,
					'maximum' => Settings::MAX_COOKIE_DAYS,
				),
				'legacy_cookie'       => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'description'          => 'Also writes each choice to the cookie of a previous CookieConsent v3 banner, for tags and scripts that still read it. A category counts there only if all its services are accepted. Without a current choice that cookie is deleted.',
					'properties'           => array(
						'enabled'    => array(
							'type'        => 'boolean',
							'description' => 'Off by default. Stays off if name equals cookie_name.',
						),
						'name'       => array(
							'type'    => 'string',
							'pattern' => '^[A-Za-z0-9_-]+$',
						),
						'revision'   => array(
							'type'        => 'integer',
							'minimum'     => 0,
							'description' => 'Revision of the previous banner, as the readers of the cookie expect it. Independent of this banner\'s revision.',
						),
						'categories' => array(
							'type'                 => 'object',
							'description'          => 'Category ID => name in the previous banner, e.g. {"marketing":"ads"}; the ID if missing. If several categories share a name, it counts as accepted once all of them are.',
							'patternProperties'    => array(
								'^[a-z0-9_-]+$' => array(
									'type'    => 'string',
									'pattern' => '^[A-Za-z0-9_-]*$',
								),
							),
							'additionalProperties' => false,
						),
					),
				),
				'respect_gpc'         => array(
					'type'        => 'boolean',
					'description' => 'Treats the Global Privacy Control signal as rejection of optional categories.',
				),
				'auto_block'          => array(
					'type'        => 'boolean',
					'description' => 'Blocks scripts, iframes and external stylesheets of configured services in the page output.',
				),
				'consent_mode'        => array(
					'type'        => 'string',
					'enum'        => Defaults::CONSENT_MODES,
					'description' => 'Google Consent Mode v2. basic: Google tags load after consent. advanced: they load before consent and send cookieless pings.',
				),
				'ads_data_redaction'  => array( 'type' => 'boolean' ),
				'url_passthrough'     => array( 'type' => 'boolean' ),
				'consent_log'         => array(
					'type'        => 'boolean',
					'description' => 'Stores each choice as proof of consent.',
				),
				'consent_log_days'    => array(
					'type'    => 'integer',
					'minimum' => 1,
					'maximum' => Settings::MAX_LOG_DAYS,
				),
				'floating_button'     => array(
					'type'        => 'boolean',
					'description' => 'Shows a floating button that reopens the cookie settings once the visitor has chosen. Off by default.',
				),
				'floating_position'   => array(
					'type'        => 'string',
					'enum'        => Defaults::FLOATING_POSITIONS,
					'description' => 'Bottom corner of the floating button.',
				),
				'delete_data'         => array(
					'type'        => 'boolean',
					'description' => 'Deletes the settings and the consent log for good when the plugin is deleted. Off by default: both then stay in the database, without automatic deletion of old log entries.',
				),
			),
		);
	}

	/**
	 * Schema of the layout section.
	 *
	 * @return array<string, mixed>
	 */
	private static function layout(): array {
		$colors = array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'properties'           => array_fill_keys(
				Defaults::COLOR_KEYS,
				array(
					'type'    => 'string',
					'pattern' => '^#([0-9a-fA-F]{3}){1,2}$',
				)
			),
		);

		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'properties'           => array(
				'consent_layout'           => array(
					'type' => 'string',
					'enum' => Defaults::CONSENT_LAYOUTS,
				),
				'consent_position'         => array(
					'type'        => 'string',
					'enum'        => array_merge( Defaults::CONSENT_POSITIONS, Defaults::BAR_POSITIONS ),
					'description' => 'Bar layouts only use top or bottom.',
				),
				'preferences_layout'       => array(
					'type' => 'string',
					'enum' => Defaults::PREFERENCES_LAYOUTS,
				),
				'preferences_position'     => array(
					'type' => 'string',
					'enum' => Defaults::PREFERENCES_POSITIONS,
				),
				'equal_weight_buttons'     => array( 'type' => 'boolean' ),
				'flip_buttons'             => array( 'type' => 'boolean' ),
				'show_close_icon'          => array( 'type' => 'boolean' ),
				'disable_page_interaction' => array( 'type' => 'boolean' ),
				'colors'                   => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'properties'           => array(
						'light' => $colors,
						'dark'  => $colors,
					),
				),
				'dark_mode'                => array(
					'type'        => 'boolean',
					'description' => 'Uses the dark colors when the visitor prefers a dark color scheme.',
				),
				'radius'                   => array(
					'type' => 'string',
					'enum' => Defaults::RADII,
				),
				'inherit_font'             => array( 'type' => 'boolean' ),
			),
		);
	}

	/**
	 * Schema of a category.
	 *
	 * @return array<string, mixed>
	 */
	private static function category(): array {
		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'properties'           => array(
				'id'              => array(
					'type'        => 'string',
					'pattern'     => '^[a-z0-9_-]+$',
					'description' => 'Unique ID, used in data-category attributes.',
				),
				'read_only'       => array(
					'type'        => 'boolean',
					'description' => 'Strictly necessary: always active, cannot be rejected.',
				),
				'label'           => self::localized( 'Title in the banner. Empty for a built-in category: the translated default.' ),
				'description'     => self::localized( 'Description in the banner; limited HTML.' ),
				'consent_signals' => array(
					'type'        => 'array',
					'uniqueItems' => true,
					'description' => 'Google Consent Mode types granted while the category is accepted. Strictly necessary categories only grant ' . implode( ' and ', Defaults::NECESSARY_SIGNALS ) . '.',
					'items'       => array(
						'type' => 'string',
						'enum' => Defaults::CONSENT_SIGNALS,
					),
				),
			),
		);
	}

	/**
	 * Schema of a multilingual field.
	 *
	 * @param string $description Description.
	 * @return array<string, mixed>
	 */
	private static function localized( string $description ): array {
		return array(
			'type'                 => 'object',
			'description'          => $description . ' Keyed by WordPress locale (de_DE); locales the site does not offer are dropped.',
			'patternProperties'    => array(
				self::LOCALE_PATTERN => array( 'type' => 'string' ),
			),
			'additionalProperties' => false,
		);
	}
}
