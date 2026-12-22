<?php
/**
 * Settings repository.
 *
 * @package Graphek\CookieConsent
 */

namespace Graphek\CookieConsent\Settings;

use Graphek\CookieConsent\I18n\Languages;
use Graphek\CookieConsent\I18n\Texts;
use Graphek\CookieConsent\Services\Templates;

defined( 'ABSPATH' ) || exit;

/**
 * Loads, sanitizes and stores the plugin settings.
 *
 * All input is sanitized against the structure of the defaults: unknown keys are dropped,
 * missing keys fall back to defaults, enumerated values are validated against allowlists.
 *
 * Texts are stored per locale and only where the site owner changed them; I18n\Texts fills
 * in the translated defaults when the settings are used.
 */
final class Settings {

	public const OPTION = 'graphek_cc_settings';

	public const MAX_CATEGORIES = 20;

	public const MAX_COOKIE_DAYS = 730;

	/**
	 * Longest retention of the consent log (10 years).
	 */
	public const MAX_LOG_DAYS = 3650;

	public const MAX_SERVICES = 50;

	/**
	 * Maximum length of the code of a service (characters).
	 */
	public const MAX_CODE_LENGTH = 20000;

	/**
	 * Maximum entries per list of a service (cookies, hosts, paths, inline patterns).
	 */
	public const MAX_LIST_ITEMS = 30;

	/**
	 * Maximum languages per text.
	 */
	public const MAX_LANGUAGES = 50;

	/**
	 * Locales whose default texts equal the defaults the two-letter keys of old settings were
	 * written against. The old German defaults addressed the visitor formally ("Sie"); they are
	 * the translation de_DE_formal now, de_DE uses "du".
	 */
	private const LEGACY_LOCALES = array(
		'de' => 'de_DE_formal',
		'en' => 'en_US',
	);

	/**
	 * Whether texts equal to the default are dropped (only when saving, because comparing
	 * loads the translations of every language).
	 *
	 * @var bool
	 */
	private bool $prune = false;

	/**
	 * Raw option value the cached settings were sanitized from.
	 *
	 * @var mixed
	 */
	private $cache_source = null;

	/**
	 * Sanitized settings for $cache_source.
	 *
	 * @var array<string, mixed>|null
	 */
	private ?array $cache = null;

	/**
	 * Filtered settings the cache below holds the sanitized copy of.
	 *
	 * @var array<string, mixed>|null
	 */
	private ?array $filtered_source = null;

	/**
	 * Sanitized settings for $filtered_source.
	 *
	 * @var array<string, mixed>|null
	 */
	private ?array $filtered = null;

	/**
	 * Returns the settings in effect: the stored settings, changed by the filter
	 * graphek_cc_settings. Everything except the settings page uses these.
	 *
	 * @return array<string, mixed>
	 */
	public function get(): array {
		$stored = $this->stored();

		if ( ! has_filter( 'graphek_cc_settings' ) ) {
			return $stored;
		}

		/**
		 * Filters the settings in effect, e.g. to add categories or services in code.
		 *
		 * The result is sanitized like saved settings. The settings page shows and saves
		 * the stored settings only, so values added here are never written to the database.
		 * Multilingual fields (label, description, transfer, cookie duration and purpose)
		 * are arrays keyed by WordPress locale; locales the site does not offer are dropped.
		 * Return the same result on every request,
		 * also in REST and cron requests: the consent log is validated against it.
		 *
		 * @param array<string, mixed> $settings Sanitized stored settings.
		 */
		$filtered = apply_filters( 'graphek_cc_settings', $stored );

		if ( ! is_array( $filtered ) || $filtered === $stored ) {
			return $stored;
		}

		if ( null === $this->filtered || $filtered !== $this->filtered_source ) {
			$this->filtered_source = $filtered;
			$this->filtered        = $this->sanitize( $filtered );
		}

		return $this->filtered;
	}

	/**
	 * Returns the stored settings merged with defaults, without the filter
	 * graphek_cc_settings (settings page).
	 *
	 * @return array<string, mixed>
	 */
	public function stored(): array {
		// get_option() is served from the object cache, so re-reading it is cheap. Sanitizing
		// again only when the raw value changed keeps updates from other code, switch_to_blog()
		// and option filters (e.g. translation plugins) in effect.
		$stored = get_option( self::OPTION, array() );

		if ( null === $this->cache || $stored !== $this->cache_source ) {
			$this->cache_source = $stored;
			$this->cache        = $this->sanitize( is_array( $stored ) ? $stored : array() );
		}

		return $this->cache;
	}

	/**
	 * Sanitizes and stores settings.
	 *
	 * @param array<string, mixed> $input         Raw settings.
	 * @param bool                 $bump_revision Whether to require renewed consent from all visitors.
	 * @return array<string, mixed> The stored settings.
	 */
	public function save( array $input, bool $bump_revision = false ): array {
		$current     = $this->stored();
		$this->prune = true;

		try {
			$settings = $this->sanitize( $input );
		} finally {
			$this->prune = false;
		}

		$settings['revision'] = $current['revision'] + ( $bump_revision ? 1 : 0 );

		if ( ! self::can_edit_code() ) {
			$settings['services'] = self::keep_code( $settings['services'], $current['services'] );
		}

		update_option( self::OPTION, $settings, true );

		return $settings;
	}

	/**
	 * Stores whether deleting the plugin deletes its data. Changes only this value: a full
	 * save would drop the texts of languages whose multilingual plugin is inactive.
	 *
	 * @param bool $delete Whether to delete the data.
	 */
	public function set_delete_data( bool $delete ): void {
		if ( $this->stored()['general']['delete_data'] === $delete ) {
			return;
		}

		$stored                           = get_option( self::OPTION, array() );
		$stored                           = is_array( $stored ) ? $stored : array();
		$stored['general']                = $this->section( $stored, 'general' );
		$stored['general']['delete_data'] = $delete;

		update_option( self::OPTION, $stored, true );
	}

	/**
	 * Sanitizes a complete settings array.
	 *
	 * @param array<string, mixed> $input Raw settings.
	 * @return array<string, mixed>
	 */
	public function sanitize( array $input ): array {
		$defaults = Defaults::get();

		$categories = $this->sanitize_categories( $input['categories'] ?? null, $defaults['categories'] );

		return array(
			'revision'   => max( 1, absint( $input['revision'] ?? $defaults['revision'] ) ),
			'general'    => $this->sanitize_general( $this->section( $input, 'general' ), $defaults['general'], array_column( $categories, 'id' ) ),
			'layout'     => $this->sanitize_layout( $this->section( $input, 'layout' ), $defaults['layout'] ),
			'categories' => $categories,
			'services'   => $this->sanitize_services( $input['services'] ?? null ),
			'texts'      => $this->sanitize_texts( $this->section( $input, 'texts' ) ),
		);
	}

	/**
	 * Returns a sub-array of the input or an empty array.
	 *
	 * @param array<string, mixed> $input Input.
	 * @param string               $key   Key.
	 * @return array<string, mixed>
	 */
	private function section( array $input, string $key ): array {
		return isset( $input[ $key ] ) && is_array( $input[ $key ] ) ? $input[ $key ] : array();
	}

	/**
	 * Sanitizes the general section.
	 *
	 * @param array<string, mixed> $input      Input.
	 * @param array<string, mixed> $defaults   Defaults.
	 * @param array<int, string>   $categories Category IDs.
	 * @return array<string, mixed>
	 */
	private function sanitize_general( array $input, array $defaults, array $categories ): array {
		$cookie_name = self::cookie_name( $input['cookie_name'] ?? '', $defaults['cookie_name'] );
		$days        = (int) ( $input['cookie_expires_days'] ?? $defaults['cookie_expires_days'] );
		$log_days    = (int) ( $input['consent_log_days'] ?? $defaults['consent_log_days'] );

		return array(
			'enabled'             => $this->bool( $input, 'enabled', $defaults ),
			'privacy_page_id'     => absint( $input['privacy_page_id'] ?? 0 ),
			'imprint_page_id'     => absint( $input['imprint_page_id'] ?? 0 ),
			'cookie_name'         => $cookie_name,
			'cookie_expires_days' => $days > 0 ? min( self::MAX_COOKIE_DAYS, $days ) : $defaults['cookie_expires_days'],
			'legacy_cookie'       => $this->legacy_cookie( $this->section( $input, 'legacy_cookie' ), $defaults['legacy_cookie'], $cookie_name, $categories ),
			'respect_gpc'         => $this->bool( $input, 'respect_gpc', $defaults ),
			'auto_block'          => $this->bool( $input, 'auto_block', $defaults ),
			'consent_mode'        => $this->choice( $input, 'consent_mode', Defaults::CONSENT_MODES, $defaults ),
			'ads_data_redaction'  => $this->bool( $input, 'ads_data_redaction', $defaults ),
			'url_passthrough'     => $this->bool( $input, 'url_passthrough', $defaults ),
			'consent_log'         => $this->bool( $input, 'consent_log', $defaults ),
			'consent_log_days'    => $log_days > 0 ? min( self::MAX_LOG_DAYS, $log_days ) : $defaults['consent_log_days'],
			'floating_button'     => $this->bool( $input, 'floating_button', $defaults ),
			'floating_position'   => $this->choice( $input, 'floating_position', Defaults::FLOATING_POSITIONS, $defaults ),
			'delete_data'         => $this->bool( $input, 'delete_data', $defaults ),
		);
	}

	/**
	 * Sanitizes the cookie of the previous banner. It cannot be the cookie of this banner:
	 * the option stays off then.
	 *
	 * @param array<string, mixed> $input       Input.
	 * @param array<string, mixed> $defaults    Defaults.
	 * @param string               $cookie_name Sanitized cookie name of this banner.
	 * @param array<int, string>   $categories  Category IDs.
	 * @return array{enabled: bool, name: string, revision: int, categories: array<string, string>}
	 */
	private function legacy_cookie( array $input, array $defaults, string $cookie_name, array $categories ): array {
		$name  = self::cookie_name( $input['name'] ?? '', $defaults['name'] );
		$names = array();

		foreach ( $categories as $id ) {
			$previous = self::cookie_name( $this->section( $input, 'categories' )[ $id ] ?? '', $id );

			if ( $previous !== $id ) {
				$names[ $id ] = $previous;
			}
		}

		return array(
			'enabled'    => $this->bool( $input, 'enabled', $defaults ) && $name !== $cookie_name,
			'name'       => $name,
			'revision'   => absint( $input['revision'] ?? $defaults['revision'] ),
			'categories' => $names,
		);
	}

	/**
	 * Name of letters, digits, hyphen and underscore.
	 *
	 * @param mixed  $name     Input.
	 * @param string $fallback Used when nothing is left.
	 */
	private static function cookie_name( $name, string $fallback ): string {
		$name = is_scalar( $name ) ? (string) preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $name ) : '';

		return '' !== $name ? $name : $fallback;
	}

	/**
	 * Sanitizes the layout section.
	 *
	 * @param array<string, mixed> $input    Input.
	 * @param array<string, mixed> $defaults Defaults.
	 * @return array<string, mixed>
	 */
	private function sanitize_layout( array $input, array $defaults ): array {
		$layout = $this->choice( $input, 'consent_layout', Defaults::CONSENT_LAYOUTS, $defaults );

		return array(
			'consent_layout'           => $layout,
			'consent_position'         => $this->consent_position( $input['consent_position'] ?? null, $layout, $defaults ),
			'preferences_layout'       => $this->choice( $input, 'preferences_layout', Defaults::PREFERENCES_LAYOUTS, $defaults ),
			'preferences_position'     => $this->choice( $input, 'preferences_position', Defaults::PREFERENCES_POSITIONS, $defaults ),
			'equal_weight_buttons'     => $this->bool( $input, 'equal_weight_buttons', $defaults ),
			'flip_buttons'             => $this->bool( $input, 'flip_buttons', $defaults ),
			'show_close_icon'          => $this->bool( $input, 'show_close_icon', $defaults ),
			'disable_page_interaction' => $this->bool( $input, 'disable_page_interaction', $defaults ),
			'colors'                   => array(
				'light' => $this->colors( $input['colors']['light'] ?? null, $defaults['colors']['light'] ),
				'dark'  => $this->colors( $input['colors']['dark'] ?? null, $defaults['colors']['dark'] ),
			),
			'dark_mode'                => $this->bool( $input, 'dark_mode', $defaults ),
			'radius'                   => $this->choice( $input, 'radius', Defaults::RADII, $defaults ),
			'inherit_font'             => $this->bool( $input, 'inherit_font', $defaults ),
		);
	}

	/**
	 * Sanitizes a color set: hex colors, normalized to lowercase #rrggbb.
	 *
	 * @param mixed                 $input    Input.
	 * @param array<string, string> $defaults Default colors.
	 * @return array<string, string>
	 */
	private function colors( $input, array $defaults ): array {
		$colors = array();

		foreach ( Defaults::COLOR_KEYS as $key ) {
			$value          = is_array( $input ) && is_string( $input[ $key ] ?? null ) ? sanitize_hex_color( trim( $input[ $key ] ) ) : null;
			$colors[ $key ] = is_string( $value ) && '' !== $value ? self::long_hex( $value ) : $defaults[ $key ];
		}

		return $colors;
	}

	/**
	 * Expands #rgb to #rrggbb and lowercases.
	 *
	 * @param string $hex Valid hex color.
	 */
	private static function long_hex( string $hex ): string {
		$hex = strtolower( $hex );

		if ( 4 === strlen( $hex ) ) {
			return '#' . $hex[1] . $hex[1] . $hex[2] . $hex[2] . $hex[3] . $hex[3];
		}

		return $hex;
	}

	/**
	 * Validates the consent modal position against the chosen layout.
	 *
	 * Bar layouts only support "top" and "bottom"; box and cloud layouts need a vertical and
	 * a horizontal part. Values of the other family are mapped instead of discarded, so
	 * switching the layout keeps the vertical position.
	 *
	 * @param mixed                $position Raw position.
	 * @param string               $layout   Sanitized layout.
	 * @param array<string, mixed> $defaults Layout defaults.
	 */
	private function consent_position( $position, string $layout, array $defaults ): string {
		$position = is_string( $position ) ? $position : '';
		$vertical = str_starts_with( $position, 'top' ) ? 'top' : ( str_starts_with( $position, 'middle' ) ? 'middle' : 'bottom' );

		if ( str_starts_with( $layout, 'bar' ) ) {
			return 'top' === $vertical ? 'top' : 'bottom';
		}

		if ( in_array( $position, Defaults::CONSENT_POSITIONS, true ) ) {
			return $position;
		}

		return in_array( $position, Defaults::BAR_POSITIONS, true ) ? $vertical . ' center' : $defaults['consent_position'];
	}

	/**
	 * Sanitizes the category list. Falls back to defaults when nothing valid remains.
	 *
	 * @param mixed                            $input    Input.
	 * @param array<int, array<string, mixed>> $defaults Defaults.
	 * @return array<int, array<string, mixed>>
	 */
	private function sanitize_categories( $input, array $defaults ): array {
		if ( ! is_array( $input ) ) {
			return $defaults;
		}

		$categories = array();
		$seen       = array();

		foreach ( array_slice( array_values( $input ), 0, self::MAX_CATEGORIES ) as $category ) {
			if ( ! is_array( $category ) ) {
				continue;
			}

			$id = sanitize_key( (string) ( $category['id'] ?? '' ) );

			if ( '' === $id || isset( $seen[ $id ] ) ) {
				continue;
			}

			$seen[ $id ] = true;

			$categories[] = array(
				'id'              => $id,
				'read_only'       => ! empty( $category['read_only'] ),
				'label'           => $this->localized( $category['label'] ?? null, false, static fn( string $locale ): ?string => Texts::defaults( $locale )['categories'][ $id ]['label'] ?? null ),
				'description'     => $this->localized( $category['description'] ?? null, true, static fn( string $locale ): ?string => Texts::defaults( $locale )['categories'][ $id ]['description'] ?? null ),
				'consent_signals' => $this->consent_signals( $category, $id, ! empty( $category['read_only'] ) ),
			);
		}//end foreach

		return array() !== $categories ? $categories : $defaults;
	}

	/**
	 * Consent Mode types of a category. Categories saved before the field existed get the
	 * types of the default category with the same ID.
	 *
	 * Strictly necessary categories only grant Defaults::NECESSARY_SIGNALS, because their
	 * types are granted without consent.
	 *
	 * @param array<string, mixed> $category  Raw category.
	 * @param string               $id        Sanitized category ID.
	 * @param bool                 $read_only Whether the category is strictly necessary.
	 * @return array<int, string>
	 */
	private function consent_signals( array $category, string $id, bool $read_only ): array {
		$allowed = $read_only ? Defaults::NECESSARY_SIGNALS : Defaults::CONSENT_SIGNALS;

		if ( ! array_key_exists( 'consent_signals', $category ) ) {
			return array_values( array_intersect( $allowed, Defaults::CATEGORY_SIGNALS[ $id ] ?? array() ) );
		}

		return array_values(
			array_intersect( $allowed, array_filter( (array) $category['consent_signals'], 'is_string' ) )
		);
	}

	/**
	 * Sanitizes the service list.
	 *
	 * The category is kept even if it does not exist (anymore), so deleting a category does not
	 * silently lose services; such services are inactive until a valid category is chosen.
	 *
	 * @param mixed $input Input.
	 * @return array<int, array<string, mixed>>
	 */
	private function sanitize_services( $input ): array {
		if ( ! is_array( $input ) ) {
			return array();
		}

		$services = array();
		$seen     = array();

		foreach ( array_slice( array_values( $input ), 0, self::MAX_SERVICES ) as $service ) {
			if ( ! is_array( $service ) ) {
				continue;
			}

			$id = substr( sanitize_key( (string) ( $service['id'] ?? '' ) ), 0, 40 );

			if ( '' === $id || isset( $seen[ $id ] ) ) {
				continue;
			}

			$seen[ $id ] = true;
			$template    = sanitize_key( (string) ( $service['template'] ?? '' ) );
			$template    = null !== Templates::get( $template ) ? $template : '';

			$services[] = array(
				'id'          => $id,
				'template'    => $template,
				'enabled'     => ! empty( $service['enabled'] ),
				'category'    => sanitize_key( (string) ( $service['category'] ?? '' ) ),
				'name'        => sanitize_text_field( (string) ( $service['name'] ?? '' ) ),
				'provider'    => sanitize_textarea_field( (string) ( $service['provider'] ?? '' ) ),
				'privacy_url' => esc_url_raw( (string) ( $service['privacy_url'] ?? '' ), array( 'https', 'http' ) ),
				'description' => $this->localized( $service['description'] ?? null, true, static fn( string $locale ): ?string => Texts::defaults( $locale )['templates'][ $template ]['description'] ?? null ),
				'transfer'    => $this->localized( $service['transfer'] ?? null, false, static fn( string $locale ): ?string => Texts::defaults( $locale )['templates'][ $template ]['transfer'] ?? null ),
				'cookies'     => $this->sanitize_cookies( $service['cookies'] ?? null, $template ),
				'hosts'       => $this->string_list( $service['hosts'] ?? null ),
				'paths'       => $this->string_list( $service['paths'] ?? null ),
				'inline'      => $this->string_list( $service['inline'] ?? null ),
				'params'      => '' !== $template ? Templates::sanitize_params( $template, $service['params'] ?? null ) : array(),
				'code'        => self::sanitize_code( $service['code'] ?? null ),
			);
		}//end foreach

		return $services;
	}

	/**
	 * Services with their stored code. Code is JavaScript on every page, and some template
	 * parameters decide whose JavaScript runs (Templates::code_params()): only users who may
	 * add unfiltered HTML change them. For everybody else the stored values stay (none for
	 * new services or another template).
	 *
	 * @param array<int, array<string, mixed>> $services Sanitized services to save.
	 * @param array<int, array<string, mixed>> $stored   Stored services.
	 * @return array<int, array<string, mixed>>
	 */
	private static function keep_code( array $services, array $stored ): array {
		$stored = array_column( $stored, null, 'id' );

		foreach ( $services as $index => $service ) {
			$before = $stored[ $service['id'] ] ?? array();
			$params = ( $before['template'] ?? '' ) === $service['template'] ? ( $before['params'] ?? array() ) : array();

			$services[ $index ]['code'] = $before['code'] ?? '';

			foreach ( Templates::code_params( $service['template'] ) as $key ) {
				$services[ $index ]['params'][ $key ] = $params[ $key ] ?? '';
			}
		}

		return $services;
	}

	/**
	 * Whether the current user may change the code of services: like adding unfiltered
	 * HTML. WP-CLI has full access to the site anyway.
	 */
	public static function can_edit_code(): bool {
		return ( defined( 'WP_CLI' ) && WP_CLI ) || current_user_can( 'unfiltered_html' );
	}

	/**
	 * Normalizes the code of a service: line breaks, and an outer <script> wrapper without
	 * attributes (or with type="text/javascript") is removed. Anything else stays as entered,
	 * so code_is_markup() can report it instead of losing e.g. a src or type="module".
	 *
	 * @param mixed $input Input.
	 * @return string
	 */
	public static function sanitize_code( $input ): string {
		if ( ! is_string( $input ) ) {
			return '';
		}

		$code = trim( str_replace( array( "\r\n", "\r", "\0" ), array( "\n", "\n", '' ), $input ) );

		if ( preg_match( '#^<script(?:\s+type\s*=\s*(["\']?)text/javascript\1)?\s*>(.*)</script\s*>$#is', $code, $found ) && false === stripos( $found[2], '<script' ) ) {
			$code = trim( $found[2] );
		}

		return mb_substr( $code, 0, self::MAX_CODE_LENGTH );
	}

	/**
	 * Whether code is HTML rather than JavaScript, e.g. a pasted <script src> tag, several
	 * script blocks or an HTML comment around them. JavaScript never starts with "<". Such
	 * code is not printed.
	 *
	 * @param string $code Sanitized code.
	 */
	public static function code_is_markup( string $code ): bool {
		return str_starts_with( $code, '<' );
	}

	/**
	 * Sanitizes the cookie list of a service.
	 *
	 * @param mixed  $input    Input.
	 * @param string $template Template ID of the service, '' if none.
	 * @return array<int, array<string, mixed>>
	 */
	private function sanitize_cookies( $input, string $template ): array {
		$cookies = array();

		foreach ( array_slice( is_array( $input ) ? array_values( $input ) : array(), 0, self::MAX_LIST_ITEMS ) as $cookie ) {
			$name = is_array( $cookie ) ? sanitize_text_field( (string) ( $cookie['name'] ?? '' ) ) : '';

			if ( '' === $name ) {
				continue;
			}

			$cookies[] = array(
				'name'     => $name,
				'duration' => $this->localized( $cookie['duration'] ?? null, false, static fn( string $locale ): ?string => Texts::defaults( $locale )['templates'][ $template ]['cookies'][ $name ]['duration'] ?? null ),
				'purpose'  => $this->localized( $cookie['purpose'] ?? null, false, static fn( string $locale ): ?string => Texts::defaults( $locale )['templates'][ $template ]['cookies'][ $name ]['purpose'] ?? null ),
			);
		}

		return $cookies;
	}

	/**
	 * Sanitizes a list of plain strings (one pattern per entry, no whitespace inside).
	 *
	 * @param mixed $input Input.
	 * @return array<int, string>
	 */
	private function string_list( $input ): array {
		$values = array();

		foreach ( is_array( $input ) ? $input : array() as $value ) {
			$value = is_scalar( $value ) ? trim( sanitize_text_field( (string) $value ) ) : '';

			if ( '' !== $value && ! in_array( $value, $values, true ) ) {
				$values[] = $value;
			}
		}

		return array_slice( $values, 0, self::MAX_LIST_ITEMS );
	}

	/**
	 * Sanitizes the texts per language. Only changed texts are kept.
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array<string, array<string, string>>
	 */
	private function sanitize_texts( array $input ): array {
		$texts = array();

		foreach ( $this->locale_keys() as $locale ) {
			$legacy         = $this->legacy_base( $input, $locale );
			$language_input = $this->language_value( $input, $locale );

			if ( ! is_array( $language_input ) ) {
				continue;
			}

			foreach ( Defaults::TEXT_KEYS as $key => $allows_html ) {
				$value    = isset( $language_input[ $key ] ) && is_scalar( $language_input[ $key ] )
					? $this->text( (string) $language_input[ $key ], $allows_html )
					: '';
				$fallback = static fn( string $locale ): ?string => Texts::defaults( $locale )['texts'][ $key ] ?? null;

				if ( '' !== $value && ! $this->is_default( $value, $fallback, $locale, $legacy ) ) {
					$texts[ $locale ][ $key ] = $value;
				}
			}
		}

		return $texts;
	}

	/**
	 * Sanitizes a value that is maintained per language. Only changed texts are kept.
	 *
	 * @param mixed                           $input       Input.
	 * @param bool                            $allows_html Whether limited HTML is allowed.
	 * @param callable(string): (string|null) $fallback     Default text of a locale.
	 * @return array<string, string>
	 */
	private function localized( $input, bool $allows_html, callable $fallback ): array {
		$values = array();

		if ( ! is_array( $input ) ) {
			return $values;
		}

		foreach ( $this->locale_keys() as $locale ) {
			$legacy = $this->legacy_base( $input, $locale );
			$value  = $this->language_value( $input, $locale );
			$value  = is_scalar( $value ) ? $this->text( (string) $value, $allows_html ) : '';

			if ( '' !== $value && ! $this->is_default( $value, $fallback, $locale, $legacy ) ) {
				$values[ $locale ] = $value;
			}
		}

		return $values;
	}

	/**
	 * Locales to keep from a per-language input: the site languages. Texts of a language that
	 * is no longer offered are dropped.
	 *
	 * @return array<int, string>
	 */
	private function locale_keys(): array {
		return array_slice( Languages::locales(), 0, self::MAX_LANGUAGES );
	}

	/**
	 * Value of a locale. Settings from before locale keys used two-letter codes ("de", "en");
	 * such a value applies to every locale of that language without a value of its own.
	 *
	 * @param array<array-key, mixed> $input  Per-language input.
	 * @param string                  $locale Locale.
	 * @return mixed
	 */
	private function language_value( array $input, string $locale ) {
		if ( array_key_exists( $locale, $input ) ) {
			return $input[ $locale ];
		}

		return null !== $this->legacy_base( $input, $locale ) ? ( $input[ strtok( $locale, '_' ) ] ?? null ) : null;
	}

	/**
	 * Locale whose default a two-letter value was written against, if the locale takes its
	 * value from a two-letter key.
	 *
	 * The old settings stored unchanged defaults too. Compared with the default of the locale
	 * they were written against (LEGACY_LOCALES), not of the locale they are taken over to, so the
	 * old German default does not become a change of de_DE ("Sie" vs "du") or de_CH ("Schließen"
	 * vs "Schliessen").
	 *
	 * @param array<array-key, mixed> $input  Per-language input.
	 * @param string                  $locale Locale.
	 */
	private function legacy_base( array $input, string $locale ): ?string {
		$code = strtok( $locale, '_' );

		if ( array_key_exists( $locale, $input ) || $code === $locale || ! array_key_exists( $code, $input ) ) {
			return null;
		}

		return self::LEGACY_LOCALES[ $code ] ?? null;
	}

	/**
	 * Whether a text equals the default of its language. Checked when saving, and for values
	 * taken over from two-letter keys always (against the default they were written for).
	 *
	 * @param string                          $value    Sanitized text.
	 * @param callable(string): (string|null) $fallback Default text of a locale.
	 * @param string                          $locale   Locale.
	 * @param string|null                     $legacy   Locale of a taken-over two-letter value.
	 */
	private function is_default( string $value, callable $fallback, string $locale, ?string $legacy = null ): bool {
		if ( null !== $legacy ) {
			return $value === $fallback( $legacy ) || ( $this->prune && $value === $fallback( $locale ) );
		}

		return $this->prune && $value === $fallback( $locale );
	}

	/**
	 * Sanitizes a single text.
	 *
	 * @param string $value       Value.
	 * @param bool   $allows_html Whether limited HTML is allowed.
	 */
	private function text( string $value, bool $allows_html ): string {
		return self::clean_text( $value, $allows_html );
	}

	/**
	 * Sanitizes a single text: plain text, or limited HTML (Settings::allowed_html()).
	 *
	 * @param string $value       Value.
	 * @param bool   $allows_html Whether limited HTML is allowed.
	 */
	public static function clean_text( string $value, bool $allows_html ): string {
		if ( ! $allows_html ) {
			return sanitize_text_field( $value );
		}

		return trim( wp_kses( $value, self::allowed_html() ) );
	}

	/**
	 * HTML allowed in descriptions.
	 *
	 * @return array<string, array<string, bool>>
	 */
	public static function allowed_html(): array {
		return array(
			'a'      => array(
				'href'   => true,
				'target' => true,
				'rel'    => true,
			),
			'br'     => array(),
			'em'     => array(),
			'strong' => array(),
		);
	}

	/**
	 * Reads a boolean with default fallback.
	 *
	 * @param array<string, mixed> $input    Input.
	 * @param string               $key      Key.
	 * @param array<string, mixed> $defaults Defaults.
	 */
	private function bool( array $input, string $key, array $defaults ): bool {
		return array_key_exists( $key, $input ) ? (bool) $input[ $key ] : (bool) $defaults[ $key ];
	}

	/**
	 * Reads an enumerated value with default fallback.
	 *
	 * @param array<string, mixed> $input    Input.
	 * @param string               $key      Key.
	 * @param array<int, string>   $allowed  Allowed values.
	 * @param array<string, mixed> $defaults Defaults.
	 */
	private function choice( array $input, string $key, array $allowed, array $defaults ): string {
		$value = $input[ $key ] ?? null;

		return is_string( $value ) && in_array( $value, $allowed, true ) ? $value : $defaults[ $key ];
	}
}
