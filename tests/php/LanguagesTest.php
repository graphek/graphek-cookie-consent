<?php
/**
 * Tests for the site languages and the per-language texts.
 *
 * @package Graphek\CookieConsent
 */

namespace Graphek\CookieConsent\Tests;

use Graphek\CookieConsent\I18n\Languages;
use Graphek\CookieConsent\I18n\Texts;
use Graphek\CookieConsent\Services\Templates;
use ReflectionMethod;
use WP_UnitTestCase;

final class LanguagesTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		Languages::reset();
		Texts::reset();
	}

	public function tear_down(): void {
		Languages::reset();
		Texts::reset();
		parent::tear_down();
	}

	public function test_without_multilingual_plugin_the_site_language_is_the_only_one(): void {
		$this->assertSame( array( 'en_US' ), Languages::locales() );
		$this->assertSame( 'en_US', Languages::site_default() );
		$this->assertSame( 'en_US', Languages::current() );
		$this->assertNull( Languages::admin_current() );
	}

	public function test_filter_drops_invalid_locales(): void {
		add_filter(
			'graphek_cc_languages',
			static fn(): array => array(
				'de_DE'        => 'Deutsch',
				'de_DE_formal' => '',
				'pt_BR'        => 'Português',
				'<b>'          => 'x',
				'DE'           => 'x',
			)
		);

		$this->assertSame(
			array(
				'de_DE'        => 'Deutsch',
				'de_DE_formal' => 'de_DE_formal',
				'pt_BR'        => 'Português',
			),
			Languages::all()
		);
	}

	public function test_request_language_outside_the_list_falls_back_to_the_default(): void {
		add_filter( 'graphek_cc_languages', static fn(): array => array( 'de_DE' => 'Deutsch' ) );
		add_filter( 'locale', static fn(): string => 'de_DE' );
		add_filter( 'determine_locale', static fn(): string => 'de_DE' );

		$this->assertSame( 'de_DE', Languages::current() );

		Languages::reset();
		add_filter( 'determine_locale', static fn(): string => 'fr_FR', 20 );

		$this->assertSame( 'de_DE', Languages::current() );
	}

	public function test_weglot_codes_become_locales(): void {
		$method = new ReflectionMethod( Languages::class, 'weglot_locale' );

		$this->assertSame( 'pt_BR', $method->invoke( null, 'pt-br' ) );
		$this->assertSame( 'en_US', $method->invoke( null, 'en' ) );
		$this->assertSame( 'fr', $method->invoke( null, 'fr' ) );
		$this->assertSame( 'zh', $method->invoke( null, 'zh-hant-tw' ) );
	}

	public function test_defaults_of_another_language_leave_the_request_language_alone(): void {
		$german = Texts::defaults( 'de_DE' );

		$this->assertSame( 'Alle akzeptieren', $german['texts']['accept_all'] );
		$this->assertSame( 'Externe Medien', $german['categories']['external']['label'] );
		$this->assertSame( 'Zeigt eingebettete YouTube-Videos an.', $german['templates']['youtube']['description'] );
		$this->assertSame( 'Sitzung', $german['templates']['youtube']['cookies']['YSC']['duration'] );

		// phpcs:ignore WordPress.WP.I18n.TextDomainMismatch -- The plugin's own domain.
		$this->assertSame( 'Accept all', __( 'Accept all', 'graphek-cookie-consent' ) );
		$this->assertSame( 'Shows embedded YouTube videos.', Templates::get( 'youtube' )['description'] );
		$this->assertSame( 'en_US', Texts::locale() );
	}

	public function test_swiss_german_uses_ss(): void {
		$this->assertSame( 'Schliessen', Texts::defaults( 'de_CH' )['texts']['close_label'] );
	}

	public function test_language_without_translation_uses_english(): void {
		$this->assertSame( 'Accept all', Texts::defaults( 'fr_FR' )['texts']['accept_all'] );
	}

	public function test_defaults_of_another_language_restore_the_translation_controller(): void {
		$controller = \WP_Translation_Controller::get_instance();
		$before     = $controller->get_locale();

		Texts::defaults( 'de_CH' );
		Texts::defaults( 'fr_FR' );

		$this->assertSame( $before, $controller->get_locale() );
	}

	public function test_a_throwing_hook_while_loading_does_not_leave_the_language_switched(): void {
		$controller = \WP_Translation_Controller::get_instance();
		$before     = $controller->get_locale();
		// Runs after load_textdomain() has switched the locale of the controller.
		$throw = static function ( string $file, string $domain ): string {
			if ( 'graphek-cookie-consent' === $domain ) {
				throw new \RuntimeException( 'hook' );
			}
			return $file;
		};
		add_filter( 'load_translation_file', $throw, 10, 2 );

		$this->assert_hook_exception( static fn() => Texts::defaults( 'de_CH' ) );

		remove_filter( 'load_translation_file', $throw, 10 );
		$this->assertSame( determine_locale(), Texts::locale() );
		$this->assertSame( $before, $controller->get_locale() );
	}

	public function test_the_translations_of_the_request_language_are_put_back(): void {
		// A German request whose translations are not loaded yet.
		add_filter( 'determine_locale', static fn(): string => 'de_DE' );
		unset( $GLOBALS['l10n']['graphek-cookie-consent'] );
		// phpcs:ignore WordPress.WP.I18n.TextDomainMismatch -- The plugin's own text domain, translated by the test.
		$this->assertSame( 'Alle akzeptieren', __( 'Accept all', 'graphek-cookie-consent' ) );
		$loaded = $GLOBALS['l10n']['graphek-cookie-consent'];

		Texts::defaults( 'fr_FR' );

		$this->assertSame( $loaded, $GLOBALS['l10n']['graphek-cookie-consent'] );
		// phpcs:ignore WordPress.WP.I18n.TextDomainMismatch -- The plugin's own text domain, translated by the test.
		$this->assertSame( 'Alle akzeptieren', __( 'Accept all', 'graphek-cookie-consent' ) );
	}

	public function test_bundled_translations_load_again_after_a_locale_switch(): void {
		// switch_to_locale() unloads all text domains as reloadable; the next __() has to find
		// the bundled translations again through the registry, not only on the first load. A
		// fresh registry, because earlier loads cache the directory there.
		$registry                          = $GLOBALS['wp_textdomain_registry'];
		$GLOBALS['wp_textdomain_registry'] = new \WP_Textdomain_Registry(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restored at the end of the test.
		unset( $GLOBALS['l10n']['graphek-cookie-consent'] );

		try {
			$this->assert_translated_after_locale_switches();
		} finally {
			// A failed assertion would otherwise leave de_DE on the stack of the locale switcher.
			restore_current_locale();
			$GLOBALS['wp_textdomain_registry'] = $registry; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restores the registry.
		}
	}

	/**
	 * Switches to German twice and back.
	 */
	private function assert_translated_after_locale_switches(): void {
		$this->assertTrue( switch_to_locale( 'de_DE' ) );
		// phpcs:ignore WordPress.WP.I18n.TextDomainMismatch -- The plugin's own text domain, translated by the test.
		$this->assertSame( 'Alle akzeptieren', __( 'Accept all', 'graphek-cookie-consent' ) );
		restore_previous_locale();
		// phpcs:ignore WordPress.WP.I18n.TextDomainMismatch -- The plugin's own text domain, translated by the test.
		$this->assertSame( 'Accept all', __( 'Accept all', 'graphek-cookie-consent' ) );

		$this->assertTrue( switch_to_locale( 'de_DE' ) );
		// phpcs:ignore WordPress.WP.I18n.TextDomainMismatch -- The plugin's own text domain, translated by the test.
		$this->assertSame( 'Alle akzeptieren', __( 'Accept all', 'graphek-cookie-consent' ) );
		restore_previous_locale();
	}

	public function test_bundled_translations_are_loaded_just_in_time(): void {
		$this->assertSame( GRAPHEK_CC_DIR . 'languages/', Texts::lang_dir( false, 'graphek-cookie-consent', 'de_DE' ) );
		$this->assertFalse( Texts::lang_dir( false, 'graphek-cookie-consent', 'fr_FR' ) );
		$this->assertFalse( Texts::lang_dir( false, 'other-plugin', 'de_DE' ) );
		// A language pack found by WordPress wins.
		$this->assertSame( WP_LANG_DIR . '/plugins/', Texts::lang_dir( WP_LANG_DIR . '/plugins/', 'graphek-cookie-consent', 'de_DE' ) );
		$this->assertNotFalse( has_filter( 'lang_dir_for_domain', array( Texts::class, 'lang_dir' ) ) );
	}

	public function test_nested_calls_restore_the_language_of_the_outer_call(): void {
		$controller = \WP_Translation_Controller::get_instance();
		$before     = $controller->get_locale();

		$result = Texts::in_locale(
			'de_CH',
			static function (): array {
				Texts::in_locale( 'fr_FR', static fn() => null );

				// phpcs:ignore WordPress.WP.I18n.TextDomainMismatch -- The plugin's own text domain, translated by the test.
				return array( Texts::locale(), __( 'Close', 'graphek-cookie-consent' ) );
			}
		);

		$this->assertSame( array( 'de_CH', 'Schliessen' ), $result );
		$this->assertSame( $before, $controller->get_locale() );
	}

	public function test_a_redirected_translation_file_is_used_for_a_language_without_file(): void {
		// Loco Translate works like this: it maps the requested path to its custom file.
		add_filter(
			'load_translation_file',
			static fn( string $file, string $domain ): string => 'graphek-cookie-consent' === $domain && str_ends_with( $file, '-fr_FR.mo' ) ? GRAPHEK_CC_DIR . 'languages/graphek-cookie-consent-de_CH.mo' : $file,
			10,
			2
		);

		$this->assertSame( 'Schliessen', Texts::defaults( 'fr_FR' )['texts']['close_label'] );
	}

	public function test_a_plugin_taking_over_loading_falls_back_to_english(): void {
		// Only the file of the requested language is taken over, the request language is German.
		add_filter( 'determine_locale', static fn(): string => 'de_DE' );
		add_filter( 'override_load_textdomain', static fn( bool $override, string $domain, string $mofile ): bool => str_ends_with( $mofile, 'graphek-cookie-consent-de_CH.mo' ) || $override, 10, 3 );

		$this->assertSame( 'Accept all', Texts::defaults( 'de_CH' )['texts']['accept_all'] );
	}

	public function test_default_texts_from_translations_are_sanitized(): void {
		add_filter(
			'gettext_graphek-cookie-consent',
			static fn( string $translation, string $text ): string => 'We use cookies' === $text ? 'Hi <script>alert(1)</script>' : ( 'Choose which categories you want to allow. You can change your choice at any time.' === $text ? '<a href="javascript:x()" onclick="y()">Choose</a> <strong>now</strong>' : $translation ),
			10,
			2
		);

		$texts = Texts::defaults( 'en_US' )['texts'];

		$this->assertSame( 'Hi', $texts['consent_title'] );
		$this->assertSame( '<a href="x()">Choose</a> <strong>now</strong>', $texts['preferences_description'] );
	}

	public function test_first_language_when_the_filter_removes_the_site_language(): void {
		add_filter( 'graphek_cc_languages', static fn(): array => array( 'de_DE' => 'Deutsch' ) );

		$this->assertSame( 'de_DE', Languages::first() );
		$this->assertSame( 'de_DE', Languages::current() );
	}

	public function test_long_locales_are_rejected(): void {
		$this->assertTrue( Languages::is_locale( 'de_CH_informal' ) );
		$this->assertFalse( Languages::is_locale( 'abc_ABCDEFGH_abcdefgh' ) );
	}

	public function test_right_to_left_languages(): void {
		$this->assertTrue( Languages::is_rtl( 'ar' ) );
		$this->assertTrue( Languages::is_rtl( 'he_IL' ) );
		$this->assertTrue( Languages::is_rtl( 'fa_IR' ) );
		$this->assertFalse( Languages::is_rtl( 'de_DE' ) );
	}

	/**
	 * Asserts that the callback throws the exception of the test hook.
	 *
	 * @param callable $callback Callback.
	 */
	private function assert_hook_exception( callable $callback ): void {
		try {
			$callback();
			$this->fail( 'The exception of the hook was swallowed.' );
		} catch ( \RuntimeException $e ) {
			$this->assertSame( 'hook', $e->getMessage() );
		}
	}
}
