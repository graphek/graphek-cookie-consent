<?php
/**
 * Tests for Google Consent Mode: settings, default state, advanced mode.
 *
 * @package Graphek\CookieConsent
 */

namespace Graphek\CookieConsent\Tests;

use Graphek\CookieConsent\Frontend\ConsentMode;
use Graphek\CookieConsent\Services\Services;
use Graphek\CookieConsent\Services\Snippets;
use Graphek\CookieConsent\Settings\Defaults;
use Graphek\CookieConsent\Settings\Settings;
use WP_UnitTestCase;

final class ConsentModeTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		delete_option( Settings::OPTION );
		remove_all_filters( 'graphek_cc_service_templates' );
	}

	/**
	 * Output of a printer for the given stored settings.
	 *
	 * @param array<string, mixed> $stored  Raw settings.
	 * @param string               $printer Class name.
	 */
	private function output( array $stored, string $printer ): string {
		update_option( Settings::OPTION, $stored );

		ob_start();
		( new $printer( new Settings() ) )->print();
		return (string) ob_get_clean();
	}

	/**
	 * Arguments of the printed consent default.
	 *
	 * @param string $html Output.
	 * @return array<string, mixed>
	 */
	private function default_state( string $html ): array {
		$this->assertSame( 1, preg_match( "/gtag\('consent', 'default', (\{.*\})\);/", $html, $match ) );

		return json_decode( $match[1], true );
	}

	public function test_defaults_to_basic_with_signals_of_default_categories(): void {
		$settings = ( new Settings() )->get();

		$this->assertSame( 'basic', $settings['general']['consent_mode'] );
		$this->assertTrue( $settings['general']['ads_data_redaction'] );
		$this->assertFalse( $settings['general']['url_passthrough'] );
		$this->assertSame(
			array(
				'necessary' => array(),
				'analytics' => array( 'analytics_storage' ),
				'marketing' => array( 'ad_storage', 'ad_user_data', 'ad_personalization' ),
				'external'  => array(),
			),
			array_column( $settings['categories'], 'consent_signals', 'id' )
		);
	}

	public function test_categories_saved_before_consent_mode_get_default_signals(): void {
		$settings = ( new Settings() )->sanitize(
			array(
				'categories' => array(
					array( 'id' => 'marketing' ),
					array( 'id' => 'custom' ),
					array(
						'id'              => 'analytics',
						'consent_signals' => array(),
					),
				),
			)
		);

		$this->assertSame(
			array(
				'marketing' => Defaults::CATEGORY_SIGNALS['marketing'],
				'custom'    => array(),
				// An explicitly emptied list stays empty.
				'analytics' => array(),
			),
			array_column( $settings['categories'], 'consent_signals', 'id' )
		);
	}

	public function test_sanitizes_mode_and_signals(): void {
		$settings = ( new Settings() )->sanitize(
			array(
				'general'    => array( 'consent_mode' => 'full' ),
				'categories' => array(
					array(
						'id'              => 'stats',
						'consent_signals' => array( 'analytics_storage', 'evil', array( 'ad_storage' ), 'ad_storage', 'analytics_storage' ),
					),
				),
			)
		);

		$this->assertSame( 'basic', $settings['general']['consent_mode'] );
		// Order of Defaults::CONSENT_SIGNALS, no duplicates or unknown values.
		$this->assertSame( array( 'ad_storage', 'analytics_storage' ), $settings['categories'][0]['consent_signals'] );
	}

	public function test_prints_denied_default_before_google_tags(): void {
		$html = $this->output( array(), ConsentMode::class );

		$this->assertStringContainsString( 'id="graphek-cookie-consent-consent-mode"', $html );
		$this->assertStringContainsString( 'window.dataLayer = window.dataLayer || [];', $html );
		$this->assertSame(
			array(
				'ad_storage'         => 'denied',
				'ad_user_data'       => 'denied',
				'ad_personalization' => 'denied',
				'analytics_storage'  => 'denied',
				'wait_for_update'    => 500,
			),
			$this->default_state( $html )
		);
		// The Google options act whenever a tag runs with ad_storage denied, in basic mode too.
		$this->assertStringContainsString( "gtag('set', 'ads_data_redaction', true);", $html );
		$this->assertStringNotContainsString( 'url_passthrough', $html );
		// Stored choice of returning visitors, read in the browser.
		$this->assertStringContainsString( 'function graphekCcStoredConsent( config )', $html );
		$this->assertStringContainsString( 'function graphekCcReadConsent( cookie, revision )', $html );
		$this->assertStringNotContainsString( 'Not bundled', $html );
		$this->assertStringContainsString( 'graphekCcStoredConsent({"cookie":"graphek_cc","revision":1,', $html );
	}

	public function test_signals_of_necessary_categories_are_granted(): void {
		$settings                                     = Defaults::get();
		$settings['categories'][0]['consent_signals'] = array( 'security_storage' );
		$settings['categories'][3]['consent_signals'] = array( 'personalization_storage' );
		$settings                                     = ( new Settings() )->sanitize( $settings );

		$this->assertSame(
			array(
				'ad_storage'              => 'denied',
				'ad_user_data'            => 'denied',
				'ad_personalization'      => 'denied',
				'analytics_storage'       => 'denied',
				'personalization_storage' => 'denied',
				'security_storage'        => 'granted',
			),
			ConsentMode::data( $settings )['defaults']
		);
		$this->assertSame(
			array(
				'analytics' => array( 'analytics_storage' ),
				'marketing' => array( 'ad_storage', 'ad_user_data', 'ad_personalization' ),
				'external'  => array( 'personalization_storage' ),
			),
			ConsentMode::data( $settings )['categories']
		);
	}

	public function test_necessary_categories_only_grant_types_without_consent(): void {
		$settings = ( new Settings() )->sanitize(
			array(
				'categories' => array(
					array(
						'id'              => 'necessary',
						'read_only'       => true,
						'consent_signals' => array( 'ad_storage', 'analytics_storage', 'functionality_storage' ),
					),
					// A necessary category saved before Consent Mode support with a default ID.
					array(
						'id'        => 'analytics',
						'read_only' => true,
					),
				),
			)
		);

		$this->assertSame( array( 'functionality_storage' ), $settings['categories'][0]['consent_signals'] );
		$this->assertSame( array(), $settings['categories'][1]['consent_signals'] );
	}

	public function test_prints_nothing_when_off_or_without_banner(): void {
		$this->assertSame( '', $this->output( array( 'general' => array( 'consent_mode' => 'off' ) ), ConsentMode::class ) );
		$this->assertNull( ConsentMode::data( ( new Settings() )->get() ) );
		$this->assertSame( '', $this->output( array( 'general' => array( 'enabled' => false ) ), ConsentMode::class ) );
	}

	public function test_options_can_be_turned_off(): void {
		$html = $this->output( array( 'general' => array( 'ads_data_redaction' => false ) ), ConsentMode::class );

		$this->assertStringNotContainsString( "'set'", $html );
	}

	public function test_advanced_mode_prints_google_options(): void {
		$html = $this->output(
			array(
				'general' => array(
					'consent_mode'    => 'advanced',
					'url_passthrough' => true,
				),
			),
			ConsentMode::class
		);

		$this->assertStringContainsString( "gtag('set', 'ads_data_redaction', true);", $html );
		$this->assertStringContainsString( "gtag('set', 'url_passthrough', true);", $html );
		// The options follow the default, as Google requires.
		$this->assertLessThan( strpos( $html, 'ads_data_redaction' ), strpos( $html, "'default'" ) );
	}

	/**
	 * Stored settings with a Google Analytics and a Matomo service.
	 *
	 * @param string $mode Consent mode.
	 * @return array<string, mixed>
	 */
	private function with_services( string $mode ): array {
		return array(
			'general'  => array( 'consent_mode' => $mode ),
			'services' => array(
				array(
					'id'       => 'ga',
					'template' => 'google-analytics',
					'enabled'  => true,
					'category' => 'analytics',
					'name'     => 'Google Analytics',
					'hosts'    => array( 'www.googletagmanager.com/gtm.js?id=g-' ),
					'params'   => array( 'measurement_id' => 'G-ABC123' ),
				),
				array(
					'id'       => 'matomo',
					'template' => 'matomo',
					'enabled'  => true,
					'category' => 'analytics',
					'name'     => 'Matomo',
					'hosts'    => array( 'matomo.example' ),
				),
			),
		);
	}

	public function test_advanced_mode_loads_google_tags_unblocked(): void {
		$html = $this->output( $this->with_services( 'advanced' ), Snippets::class );

		$this->assertStringContainsString( '<script async id="graphek-cookie-consent-ga-0" src="https://www.googletagmanager.com/gtm.js?id=G-ABC123"></script>', $html );
		$this->assertStringContainsString( "gtag('config', \"G-ABC123\");", $html );
		$this->assertStringNotContainsString( 'text/plain', $html );

		// Google tags added by other code stay blocked: they may run before the default.
		$rules = Services::rules( ( new Settings() )->get() );
		$this->assertSame( array( 'ga', 'matomo' ), array_column( $rules, 'service' ) );
	}

	public function test_basic_mode_keeps_google_tags_blocked(): void {
		$html = $this->output( $this->with_services( 'basic' ), Snippets::class );

		$this->assertStringContainsString( 'data-src="https://www.googletagmanager.com/gtm.js?id=G-ABC123"', $html );
		$this->assertSame( array( 'ga', 'matomo' ), array_column( Services::rules( ( new Settings() )->get() ), 'service' ) );
	}

	public function test_google_ads_template_prints_tag(): void {
		$html = $this->output(
			array(
				'services' => array(
					array(
						'id'       => 'ads',
						'template' => 'google-ads',
						'enabled'  => true,
						'category' => 'marketing',
						'name'     => 'Google Ads',
						'params'   => array( 'conversion_id' => 'AW-123456789' ),
					),
				),
			),
			Snippets::class
		);

		$this->assertStringContainsString( 'data-src="https://www.googletagmanager.com/gtm.js?id=AW-123456789"', $html );
		$this->assertStringContainsString( 'data-category="marketing"', $html );
	}
}
