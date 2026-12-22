<?php
/**
 * Tests for the settings link shortcode.
 *
 * @package Graphek\CookieConsent
 */

namespace Graphek\CookieConsent\Tests;

use Graphek\CookieConsent\Settings\Settings;
use WP_UnitTestCase;

final class SettingsLinkTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		delete_option( Settings::OPTION );
	}

	public function test_renders_button_with_default_label(): void {
		$this->assertSame(
			'<button type="button" class="graphek-cc-settings-link" data-cc="show-preferencesModal">Cookie settings</button>',
			do_shortcode( '[graphek_cookie_settings]' )
		);
	}

	public function test_escapes_label_and_sanitizes_classes(): void {
		$html = do_shortcode( '[graphek_cookie_settings label="<b>Cookies</b>" class="footer-link x&quot;onclick=alert(1)"]' );

		$this->assertStringContainsString( '&lt;b&gt;Cookies&lt;/b&gt;', $html );
		// Quotes and parentheses are stripped from class names, so no attribute can be injected.
		$this->assertStringContainsString( 'class="graphek-cc-settings-link footer-link xquotonclickalert1" data-cc=', $html );
	}

	public function test_renders_nothing_when_banner_is_disabled(): void {
		update_option( Settings::OPTION, array( 'general' => array( 'enabled' => false ) ) );

		$this->assertSame( '', do_shortcode( '[graphek_cookie_settings]' ) );
	}

	public function test_renders_nothing_when_banner_is_disabled_by_filter(): void {
		add_filter( 'graphek_cc_enabled', '__return_false' );

		$this->assertSame( '', do_shortcode( '[graphek_cookie_settings]' ) );
	}

	public function test_empty_label_falls_back_to_default(): void {
		$this->assertStringContainsString( '>Cookie settings</button>', do_shortcode( '[graphek_cookie_settings label="  "]' ) );
	}
}
