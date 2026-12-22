<?php
/**
 * Tests for the language sources WPML, Polylang and Weglot.
 *
 * Each test runs in its own process, because the APIs are detected through functions and
 * constants that cannot be removed again.
 *
 * @package Graphek\CookieConsent
 */

namespace Graphek\CookieConsent\Tests;

use Graphek\CookieConsent\I18n\Languages;
use Graphek\CookieConsent\I18n\Texts;
use WP_UnitTestCase;

/**
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
final class IntegrationsTest extends WP_UnitTestCase {

	public function test_wpml_languages_current_admin_language_and_pages(): void {
		define( 'ICL_SITEPRESS_VERSION', '4.7.0' );
		$languages = array(
			'en' => array(
				'code'           => 'en',
				'default_locale' => 'en_US',
				'native_name'    => 'English',
			),
			'de' => array(
				'code'           => 'de',
				'default_locale' => 'de_DE',
				'native_name'    => 'Deutsch',
			),
		);
		add_filter( 'wpml_active_languages', static fn(): array => $languages );
		add_filter( 'wpml_default_language', static fn(): string => 'de' );
		add_filter( 'wpml_current_language', static fn(): string => 'all' );
		add_filter( 'wpml_object_id', static fn( $id, $type, $original, $code ) => 'en' === $code ? 99 : $id, 10, 4 );
		Languages::reset();

		$this->assertSame(
			array(
				'de_DE' => 'Deutsch',
				'en_US' => 'English',
			),
			Languages::all()
		);
		$this->assertSame( 'de_DE', Languages::site_default() );
		$this->assertNull( Languages::admin_current(), '"All languages" in the admin bar' );
		$this->assertSame( 99, Languages::page( 5, 'en_US' ) );
		$this->assertSame( 5, Languages::page( 5, 'de_DE' ) );

		add_filter( 'wpml_current_language', static fn(): string => 'en', 20 );
		$this->assertSame( 'en_US', Languages::admin_current() );
	}

	public function test_polylang_languages_and_pages(): void {
		require __DIR__ . '/stubs/polylang.php';
		$GLOBALS['graphek_cc_test_pll_posts'] = array( 5 => array( 'en' => 77 ) );
		Languages::reset();

		$this->assertSame(
			array(
				'de_DE' => 'Deutsch',
				'en_GB' => 'English',
			),
			Languages::all()
		);
		$this->assertSame( 'de_DE', Languages::site_default() );
		$this->assertSame( 77, Languages::page( 5, 'en_GB' ) );
		$this->assertSame( 5, Languages::page( 5, 'de_DE' ), 'untranslated page' );
		$this->assertNull( Languages::admin_current() );

		$GLOBALS['graphek_cc_test_pll_current'] = 'en_GB';
		$this->assertSame( 'en_GB', Languages::admin_current() );
	}

	public function test_weglot_languages_and_current_language(): void {
		require __DIR__ . '/stubs/weglot.php';
		add_filter( 'get_available_languages', static fn(): array => array( 'de_DE' ) );
		Languages::reset();
		Texts::reset();

		// Codes map to installed WordPress locales, so gettext translations apply.
		$this->assertSame( array( 'de_DE', 'pt_BR', 'en_US' ), Languages::locales(), 'unpublished languages are left out' );
		$this->assertSame( 'de_DE', Languages::site_default() );
		$this->assertSame( 'pt_BR', Languages::current() );
		$this->assertSame( 'Accept all', Texts::defaults( 'pt_BR' )['texts']['accept_all'] );

		// Without an installed locale for the code, the code itself is the key.
		add_filter( 'get_available_languages', static fn(): array => array(), 20 );
		Languages::reset();
		$this->assertSame( array( 'de', 'pt_BR', 'en_US' ), Languages::locales() );
	}
}
