<?php
/**
 * Visitor-facing texts per language.
 *
 * @package Graphek\CookieConsent
 */

namespace Graphek\CookieConsent\I18n;

use Graphek\CookieConsent\Services\Templates;
use Graphek\CookieConsent\Settings\Defaults;
use Graphek\CookieConsent\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Resolves the texts of one language from the default texts and the site owner's changes.
 *
 * Default texts (banner, default categories, service templates) are gettext strings, so they
 * are translated for every language through translate.wordpress.org or Loco Translate. The
 * settings only store what the site owner changed, per locale; an empty value means "use the
 * default". That way improved translations reach sites that kept the defaults.
 */
final class Texts {

	/**
	 * Default texts per locale, cached for the request (switching the locale is not free).
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private static array $defaults = array();

	private const DOMAIN = 'graphek-cookie-consent';

	/**
	 * Locale loaded by in_locale(), null outside of it.
	 *
	 * @var string|null
	 */
	private static ?string $locale = null;

	/**
	 * Default texts of a language.
	 *
	 * @param string $locale Locale.
	 * @return array{texts: array<string, string>, categories: array<string, array{label: string, description: string}>, templates: array<string, array<string, mixed>>}
	 */
	public static function defaults( string $locale ): array {
		if ( ! isset( self::$defaults[ $locale ] ) ) {
			self::$defaults[ $locale ] = self::in_locale(
				$locale,
				static fn(): array => self::clean(
					array(
						'texts'      => Defaults::texts(),
						'categories' => Defaults::category_texts(),
						'templates'  => self::template_texts(),
					)
				)
			);
		}

		return self::$defaults[ $locale ];
	}

	/**
	 * Sanitizes default texts like texts entered in the admin: they come from translation files
	 * (translate.wordpress.org, Loco Translate) and parts of them are output as HTML.
	 *
	 * @param array<string, mixed> $defaults Default texts.
	 * @return array<string, mixed>
	 */
	private static function clean( array $defaults ): array {
		foreach ( $defaults['texts'] as $key => $text ) {
			$defaults['texts'][ $key ] = Settings::clean_text( $text, Defaults::TEXT_KEYS[ $key ] ?? false );
		}

		foreach ( $defaults['categories'] as $id => $category ) {
			$defaults['categories'][ $id ] = array(
				'label'       => Settings::clean_text( $category['label'], false ),
				'description' => Settings::clean_text( $category['description'], true ),
			);
		}

		foreach ( $defaults['templates'] as $id => $template ) {
			$defaults['templates'][ $id ]['description'] = Settings::clean_text( $template['description'], true );
			$defaults['templates'][ $id ]['transfer']    = Settings::clean_text( $template['transfer'], false );

			foreach ( $template['cookies'] as $name => $cookie ) {
				$defaults['templates'][ $id ]['cookies'][ $name ] = array(
					'duration' => Settings::clean_text( $cookie['duration'], false ),
					'purpose'  => Settings::clean_text( $cookie['purpose'], false ),
				);
			}
		}

		return $defaults;
	}

	/**
	 * Locale whose translations of the plugin are loaded right now.
	 *
	 * Differs from determine_locale() while in_locale() has loaded another language, so caches
	 * of translated data (Templates) can be keyed by it.
	 */
	public static function locale(): string {
		return self::$locale ?? determine_locale();
	}

	/**
	 * Runs a callback with the plugin's translations of a language loaded.
	 *
	 * Only the plugin's text domain is swapped: the default texts use no other. This works for
	 * languages WordPress itself is not installed in, e.g. the destination languages of Weglot,
	 * where switch_to_locale() refuses. Languages without a translation of the plugin fall back
	 * to the English source texts, not to the language of the current request.
	 *
	 * @template T
	 * @param string        $locale   Locale.
	 * @param callable(): T $callback Callback.
	 * @return T
	 */
	public static function in_locale( string $locale, callable $callback ) {
		if ( self::locale() === $locale ) {
			return $callback();
		}

		$previous = self::$locale;
		// load_textdomain() switches the locale of the translation controller for all text
		// domains; it has to be restored, otherwise core and other plugins translate into $locale.
		$controller        = \WP_Translation_Controller::get_instance();
		$controller_locale = $controller->get_locale();
		// The translations loaded right now (of the request, or of an outer call) are put back
		// afterwards instead of being loaded again on demand.
		$original = $GLOBALS['l10n'][ self::DOMAIN ] ?? null;

		// Everything that changes state runs inside try, so a throwing hook of another plugin on
		// unload_textdomain()/load_textdomain() cannot leave the language switched. The finally
		// block calls no hooks.
		try {
			self::$locale = $locale;
			self::load( $locale );

			return $callback();
		} finally {
			self::$locale = $previous;
			$controller->set_locale( $controller_locale );

			if ( null === $original ) {
				unset( $GLOBALS['l10n'][ self::DOMAIN ] );
			} else {
				$GLOBALS['l10n'][ self::DOMAIN ] = $original; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Puts back the plugin's own text domain.
			}
		}
	}

	/**
	 * Directory of the plugin's translations for the just-in-time loading of WordPress (filter
	 * lang_dir_for_domain): the bundled translations, if there is no language pack.
	 *
	 * Replaces load_plugin_textdomain(), which Plugin Check reports for plugins on WordPress.org.
	 *
	 * @param string|false $path   Directory found by WordPress, false if none.
	 * @param string       $domain Text domain.
	 * @param string       $locale Locale.
	 * @return string|false
	 */
	public static function lang_dir( $path, $domain, $locale ) {
		if ( false !== $path || self::DOMAIN !== $domain || ! is_string( $locale ) ) {
			return $path;
		}

		return self::bundled( $locale ) ? GRAPHEK_CC_DIR . 'languages/' : $path;
	}

	/**
	 * Loads the plugin's translations of a locale in place of the current ones.
	 *
	 * @param string $locale Locale.
	 */
	private static function load( string $locale ): void {
		// Unloaded as reloadable, so the next __() loads the request language again on demand.
		unload_textdomain( self::DOMAIN, true );

		// A missing file is passed on as well: Loco Translate maps it to its custom translation.
		// The isset() check covers plugins that take over loading (override_load_textdomain,
		// pre_load_textdomain): load_textdomain() then returns true without loading anything.
		$loaded = load_textdomain( self::DOMAIN, self::mo_file( $locale ), $locale );

		if ( ! $loaded || ! isset( $GLOBALS['l10n'][ self::DOMAIN ] ) ) {
			// Loaded but empty: __() returns the English source texts instead of loading the
			// request language on demand.
			$GLOBALS['l10n'][ self::DOMAIN ] = new \NOOP_Translations(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Temporarily replaces only the plugin's own text domain.
		}
	}

	/**
	 * Translation file of the plugin for a locale, in the order WordPress itself uses: the
	 * language pack, else the bundled file.
	 *
	 * The folder of Loco Translate is deliberately not read directly. Loco hooks into
	 * load_textdomain(), loads its custom file on top of the requested one and, if that does not
	 * exist, uses its custom file in its place (Loco_hooks_LoadHelper). Loading the custom file
	 * directly would skip the merge, and strings missing from it would not fall back to the
	 * language pack. Without any file the path of the language pack is returned.
	 *
	 * @param string $locale Locale.
	 */
	private static function mo_file( string $locale ): string {
		$name = self::DOMAIN . '-' . $locale . '.mo';

		if ( self::readable( WP_LANG_DIR . '/plugins/' . $name ) ) {
			return WP_LANG_DIR . '/plugins/' . $name;
		}

		return self::bundled( $locale ) ? GRAPHEK_CC_DIR . 'languages/' . $name : WP_LANG_DIR . '/plugins/' . $name;
	}

	/**
	 * Whether the plugin ships a translation of a locale.
	 *
	 * @param string $locale Locale.
	 */
	private static function bundled( string $locale ): bool {
		return self::readable( GRAPHEK_CC_DIR . 'languages/' . self::DOMAIN . '-' . $locale . '.mo' );
	}

	/**
	 * Whether a translation file exists. Since WordPress 6.5 load_textdomain() prefers a
	 * .l10n.php file next to the .mo file.
	 *
	 * @param string $mo_file Path of the .mo file.
	 */
	private static function readable( string $mo_file ): bool {
		return is_readable( $mo_file ) || is_readable( substr( $mo_file, 0, -3 ) . '.l10n.php' );
	}

	/**
	 * Settings with all texts of one language resolved to plain strings.
	 *
	 * Texts become a flat key => text map; labels and descriptions of categories, services and
	 * cookies become strings.
	 *
	 * @param array<string, mixed> $settings Sanitized settings.
	 * @param string               $locale   Locale.
	 * @return array<string, mixed>
	 */
	public static function resolve( array $settings, string $locale ): array {
		$defaults = self::defaults( $locale );
		$texts    = array();

		foreach ( array_keys( Defaults::TEXT_KEYS ) as $key ) {
			$texts[ $key ] = self::pick( $settings['texts'][ $locale ][ $key ] ?? '', $defaults['texts'][ $key ] );
		}

		$settings['texts'] = $texts;

		foreach ( $settings['categories'] as $index => $category ) {
			$default = $defaults['categories'][ $category['id'] ] ?? array(
				'label'       => '',
				'description' => '',
			);

			$settings['categories'][ $index ]['label']       = self::pick( $category['label'][ $locale ] ?? '', $default['label'] );
			$settings['categories'][ $index ]['description'] = self::pick( $category['description'][ $locale ] ?? '', $default['description'] );
		}

		foreach ( $settings['services'] as $index => $service ) {
			$template = $defaults['templates'][ $service['template'] ?? '' ] ?? array(
				'description' => '',
				'transfer'    => '',
				'cookies'     => array(),
			);

			$settings['services'][ $index ]['description'] = self::pick( $service['description'][ $locale ] ?? '', $template['description'] );
			$settings['services'][ $index ]['transfer']    = self::pick( $service['transfer'][ $locale ] ?? '', $template['transfer'] );

			foreach ( $service['cookies'] ?? array() as $cookie_index => $cookie ) {
				$default = $template['cookies'][ $cookie['name'] ] ?? array(
					'duration' => '',
					'purpose'  => '',
				);

				$settings['services'][ $index ]['cookies'][ $cookie_index ]['duration'] = self::pick( $cookie['duration'][ $locale ] ?? '', $default['duration'] );
				$settings['services'][ $index ]['cookies'][ $cookie_index ]['purpose']  = self::pick( $cookie['purpose'][ $locale ] ?? '', $default['purpose'] );
			}
		}//end foreach

		return $settings;
	}

	/**
	 * Clears the cached defaults (tests, switch_to_blog()).
	 */
	public static function reset(): void {
		self::$defaults = array();
	}

	/**
	 * Translatable texts of the service templates in the current locale.
	 *
	 * @return array<string, array{description: string, transfer: string, cookies: array<string, array{duration: string, purpose: string}>}>
	 */
	private static function template_texts(): array {
		$result = array();

		foreach ( Templates::all() as $id => $template ) {
			$cookies = array();

			foreach ( (array) ( $template['cookies'] ?? array() ) as $cookie ) {
				if ( is_array( $cookie ) && is_string( $cookie['name'] ?? null ) ) {
					$cookies[ $cookie['name'] ] = array(
						'duration' => self::text( $cookie['duration'] ?? '' ),
						'purpose'  => self::text( $cookie['purpose'] ?? '' ),
					);
				}
			}

			$result[ (string) $id ] = array(
				'description' => self::text( $template['description'] ?? '' ),
				'transfer'    => self::text( $template['transfer'] ?? '' ),
				'cookies'     => $cookies,
			);
		}

		return $result;
	}

	/**
	 * A template text; templates added through the filter may pass non-strings.
	 *
	 * @param mixed $value Value.
	 */
	private static function text( $value ): string {
		return is_string( $value ) ? $value : '';
	}

	/**
	 * The site owner's text, or the default when it is empty.
	 *
	 * @param mixed  $value   Stored value.
	 * @param string $fallback Default.
	 */
	private static function pick( $value, string $fallback ): string {
		return is_string( $value ) && '' !== $value ? $value : $fallback;
	}
}
