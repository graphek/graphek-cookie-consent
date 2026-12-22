<?php
/**
 * Languages of the site.
 *
 * @package Graphek\CookieConsent
 */

namespace Graphek\CookieConsent\I18n;

defined( 'ABSPATH' ) || exit;

/**
 * Knows which languages the site is published in and which one the current request uses.
 *
 * Languages are identified by WordPress locale (de_DE, en_US, pt_BR …). The list comes from
 * the active multilingual plugin (WPML, Polylang, TranslatePress, Weglot) or, without one,
 * is the site language alone. WPML, Polylang and TranslatePress switch the WordPress locale per
 * request, so determine_locale() already returns the visitor's language. Weglot translates the
 * output and keeps the locale, so its current language is asked for explicitly.
 */
final class Languages {

	/**
	 * Format of a locale: language code plus optional region and variant (de_DE_formal).
	 */
	private const PATTERN = '/^[a-z]{2,3}(?:_[A-Za-z0-9]{2,8}){0,2}$/';

	/**
	 * Languages of the request, cached because the multilingual plugins are asked each time.
	 *
	 * @var array<string, string>|null
	 */
	private static ?array $all = null;

	/**
	 * Language codes of WPML or slugs of Polylang, keyed by locale.
	 *
	 * @var array<string, string>
	 */
	private static array $codes = array();

	/**
	 * All languages of the site, default language first.
	 *
	 * @return array<string, string> Labels keyed by locale.
	 */
	public static function all(): array {
		if ( null === self::$all ) {
			self::$codes = array();
			$languages   = self::wpml() ?? self::polylang() ?? self::translatepress() ?? self::weglot() ?? array();
			$default     = self::site_default();

			if ( array() === $languages ) {
				$languages = array( $default => self::label( $default ) );
			}

			/**
			 * Filters the languages banner texts are maintained in.
			 *
			 * @param array<string, string> $languages Labels keyed by WordPress locale.
			 */
			$filtered = apply_filters( 'graphek_cc_languages', $languages );
			$valid    = array();

			foreach ( is_array( $filtered ) ? $filtered : array() as $locale => $label ) {
				if ( self::is_locale( (string) $locale ) ) {
					$valid[ (string) $locale ] = is_string( $label ) && '' !== $label ? $label : (string) $locale;
				}
			}

			self::$all = array() !== $valid ? $valid : array( $default => self::label( $default ) );
		}//end if

		return self::$all;
	}

	/**
	 * Locales of all languages.
	 *
	 * @return array<int, string>
	 */
	public static function locales(): array {
		return array_keys( self::all() );
	}

	/**
	 * Whether a language belongs to the site.
	 *
	 * @param mixed $locale Locale.
	 */
	public static function exists( $locale ): bool {
		return is_string( $locale ) && isset( self::all()[ $locale ] );
	}

	/**
	 * Whether a string has the format of a locale.
	 *
	 * @param string $locale Value.
	 */
	public static function is_locale( string $locale ): bool {
		// At most 20 characters: the consent log stores the locale in a varchar(20) column.
		return strlen( $locale ) <= 20 && 1 === preg_match( self::PATTERN, $locale );
	}

	/**
	 * Default language of the site.
	 */
	public static function site_default(): string {
		$locale = null;

		if ( self::has_wpml() ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML API hook.
			$locale = self::wpml_locale( (string) apply_filters( 'wpml_default_language', null ) );
		} elseif ( function_exists( 'pll_default_language' ) ) {
			$locale = pll_default_language( 'locale' );
		} elseif ( function_exists( 'trp_get_languages' ) ) {
			$settings = get_option( 'trp_settings' );
			$locale   = is_array( $settings ) ? ( $settings['default-language'] ?? null ) : null;
		} elseif ( function_exists( 'weglot_get_original_language' ) ) {
			$locale = self::weglot_locale( (string) self::weglot_call( 'weglot_get_original_language' ) );
		}

		$locale = is_string( $locale ) && self::is_locale( $locale ) ? $locale : get_locale();

		return self::is_locale( $locale ) ? $locale : 'en_US';
	}

	/**
	 * Language of the current request.
	 *
	 * Falls back to the default language when the request locale is not a site language (for
	 * example a user locale on a request that is treated as admin).
	 */
	public static function current(): string {
		$locale = null;

		if ( function_exists( 'weglot_get_current_language' ) && ! self::has_wpml() && ! function_exists( 'pll_current_language' ) ) {
			$code   = self::weglot_call( 'weglot_get_current_language' );
			$locale = is_string( $code ) && '' !== $code ? self::weglot_locale( $code ) : null;
		}

		$locale ??= determine_locale();

		return self::exists( $locale ) ? $locale : self::first();
	}

	/**
	 * The default language if it belongs to the site languages (the filter may remove it),
	 * else the first site language.
	 */
	public static function first(): string {
		$default = self::site_default();

		return self::exists( $default ) ? $default : self::locales()[0];
	}

	/**
	 * Whether a language is written right to left.
	 *
	 * @param string $locale Locale.
	 */
	public static function is_rtl( string $locale ): bool {
		// Languages of the WordPress locales with text direction rtl.
		return in_array( strtok( $locale, '_' ), array( 'ar', 'ary', 'azb', 'ckb', 'dv', 'fa', 'haz', 'he', 'ps', 'sd', 'ug', 'ur', 'yi' ), true );
	}

	/**
	 * Language chosen in the admin bar language switcher of WPML or Polylang, if any.
	 *
	 * Lets the settings page open on the language the editor is working in.
	 */
	public static function admin_current(): ?string {
		$locale = null;

		if ( self::has_wpml() ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML API hook.
			$code   = apply_filters( 'wpml_current_language', null );
			$locale = is_string( $code ) && 'all' !== $code ? self::wpml_locale( $code ) : null;
		} elseif ( function_exists( 'pll_current_language' ) ) {
			$current = pll_current_language( 'locale' );
			$locale  = is_string( $current ) ? $current : null;
		}

		return self::exists( $locale ) ? $locale : null;
	}

	/**
	 * Translation of a page in a language (WPML, Polylang), or the page itself.
	 *
	 * @param int    $page_id Page ID.
	 * @param string $locale  Locale.
	 */
	public static function page( int $page_id, string $locale ): int {
		self::all();
		$code = self::$codes[ $locale ] ?? null;

		if ( null === $code || $page_id <= 0 ) {
			return $page_id;
		}

		if ( self::has_wpml() ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML API hook.
			$translated = apply_filters( 'wpml_object_id', $page_id, 'page', true, $code );
		} elseif ( function_exists( 'pll_get_post' ) ) {
			$translated = pll_get_post( $page_id, $code );
		}

		return isset( $translated ) && is_numeric( $translated ) && (int) $translated > 0 ? (int) $translated : $page_id;
	}

	/**
	 * Clears the cached language list (tests, switch_to_blog()).
	 */
	public static function reset(): void {
		self::$all   = null;
		self::$codes = array();
	}

	/**
	 * Whether WPML is active.
	 */
	private static function has_wpml(): bool {
		return defined( 'ICL_SITEPRESS_VERSION' );
	}

	/**
	 * Languages configured in WPML.
	 *
	 * @return array<string, string>|null
	 */
	private static function wpml(): ?array {
		if ( ! self::has_wpml() ) {
			return null;
		}

		$args = array(
			'skip_missing' => 0,
			'orderby'      => 'custom',
		);
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML API hook.
		$languages = apply_filters( 'wpml_active_languages', null, $args );
		$default   = self::site_default();
		$result    = array();

		// Keyed by WPML language code.
		foreach ( is_array( $languages ) ? $languages : array() as $code => $language ) {
			$locale = is_array( $language ) ? (string) ( $language['default_locale'] ?? '' ) : '';

			if ( self::is_locale( $locale ) ) {
				$result[ $locale ]      = (string) ( $language['native_name'] ?? $locale );
				self::$codes[ $locale ] = (string) $code;
			}
		}

		return self::default_first( $result, $default );
	}

	/**
	 * Locale of a WPML language code.
	 *
	 * @param string $code WPML language code.
	 */
	private static function wpml_locale( string $code ): ?string {
		// The list is keyed by WPML language code (de, en, pt-br …).
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML API hook.
		$languages = apply_filters( 'wpml_active_languages', null, array( 'skip_missing' => 0 ) );
		$locale    = is_array( $languages ) && is_array( $languages[ $code ] ?? null ) ? (string) ( $languages[ $code ]['default_locale'] ?? '' ) : '';

		return self::is_locale( $locale ) ? $locale : null;
	}

	/**
	 * Languages configured in Polylang.
	 *
	 * @return array<string, string>|null
	 */
	private static function polylang(): ?array {
		if ( ! function_exists( 'pll_languages_list' ) ) {
			return null;
		}

		$locales = (array) pll_languages_list( array( 'fields' => 'locale' ) );
		$names   = array_values( (array) pll_languages_list( array( 'fields' => 'name' ) ) );
		$slugs   = array_values( (array) pll_languages_list( array( 'fields' => 'slug' ) ) );
		$result  = array();

		foreach ( array_values( $locales ) as $index => $locale ) {
			if ( is_string( $locale ) && self::is_locale( $locale ) ) {
				$result[ $locale ]      = (string) ( $names[ $index ] ?? $locale );
				self::$codes[ $locale ] = (string) ( $slugs[ $index ] ?? '' );
			}
		}

		return self::default_first( $result, self::site_default() );
	}

	/**
	 * Published languages of TranslatePress.
	 *
	 * @return array<string, string>|null
	 */
	private static function translatepress(): ?array {
		if ( ! function_exists( 'trp_get_languages' ) ) {
			return null;
		}

		$result = array();

		foreach ( (array) trp_get_languages() as $locale => $name ) {
			if ( self::is_locale( (string) $locale ) ) {
				$result[ (string) $locale ] = (string) $name;
			}
		}

		return self::default_first( $result, self::site_default() );
	}

	/**
	 * Original and destination languages of Weglot.
	 *
	 * @return array<string, string>|null
	 */
	private static function weglot(): ?array {
		if ( ! function_exists( 'weglot_get_original_language' ) || ! function_exists( 'weglot_get_destination_languages' ) ) {
			return null;
		}

		$codes = array( (string) self::weglot_call( 'weglot_get_original_language' ) );

		foreach ( (array) self::weglot_call( 'weglot_get_destination_languages' ) as $destination ) {
			// Weglot returns its settings rows ("language_to", "public"); unpublished languages are skipped.
			if ( is_array( $destination ) && ! empty( $destination['public'] ) ) {
				$codes[] = (string) ( $destination['language_to'] ?? '' );
			}
		}

		$result = array();

		foreach ( $codes as $code ) {
			$locale = '' !== $code ? self::weglot_locale( $code ) : null;

			if ( null !== $locale ) {
				$result[ $locale ] = self::label( $locale );
			}
		}

		return self::default_first( $result, self::site_default() );
	}

	/**
	 * Calls a Weglot function, which throws when Weglot is not set up yet.
	 *
	 * @param string $name Function name.
	 * @return mixed
	 */
	private static function weglot_call( string $name ) {
		try {
			return is_callable( $name ) ? call_user_func( $name ) : null;
		} catch ( \Throwable $e ) {
			return null;
		}
	}

	/**
	 * Maps a Weglot language code (de, en, pt-br …) to a WordPress locale.
	 *
	 * Codes with a region become language_REGION. Plain codes take an installed WordPress
	 * language with that code (the site language first), so gettext translations apply.
	 *
	 * @param string $code Weglot language code.
	 */
	private static function weglot_locale( string $code ): ?string {
		$parts = explode( '-', strtolower( $code ) );

		if ( 2 === count( $parts ) && 2 === strlen( $parts[1] ) ) {
			$locale = $parts[0] . '_' . strtoupper( $parts[1] );

			return self::is_locale( $locale ) ? $locale : null;
		}

		foreach ( array_merge( array( get_locale() ), get_available_languages(), array( 'en_US' ) ) as $installed ) {
			if ( strtok( $installed, '_' ) === $parts[0] ) {
				return $installed;
			}
		}

		return self::is_locale( $parts[0] ) ? $parts[0] : null;
	}

	/**
	 * Moves the default language to the front.
	 *
	 * @param array<string, string> $languages Languages.
	 * @param string                $first     Default locale.
	 * @return array<string, string>|null Null if empty, so the next source is asked.
	 */
	private static function default_first( array $languages, string $first ): ?array {
		if ( array() === $languages ) {
			return null;
		}

		if ( isset( $languages[ $first ] ) ) {
			$languages = array( $first => $languages[ $first ] ) + $languages;
		}

		return $languages;
	}

	/**
	 * Readable name of a locale, in that language where PHP intl is available.
	 *
	 * @param string $locale Locale.
	 */
	private static function label( string $locale ): string {
		if ( class_exists( '\Locale' ) ) {
			$name = \Locale::getDisplayName( $locale, $locale );

			if ( is_string( $name ) && '' !== $name && $name !== $locale ) {
				return $name;
			}
		}

		return $locale;
	}
}
