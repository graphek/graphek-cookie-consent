<?php
/**
 * Tests for the cookie list shortcode.
 *
 * @package Graphek\CookieConsent
 */

namespace Graphek\CookieConsent\Tests;

use Graphek\CookieConsent\Settings\Defaults;
use Graphek\CookieConsent\Settings\Settings;
use WP_UnitTestCase;

final class CookieListTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		delete_option( Settings::OPTION );
	}

	/**
	 * Stores the defaults with one service in the analytics category.
	 *
	 * @param array<string, mixed> $general Changed general settings.
	 */
	private function with_service( array $general = array() ): void {
		$settings             = Defaults::get();
		$settings['general']  = array_merge( $settings['general'], $general );
		$settings['services'] = array(
			array(
				'id'          => 'stats',
				'template'    => '',
				'enabled'     => true,
				'category'    => 'analytics',
				'name'        => 'Stats & Co',
				'provider'    => 'Example Ltd',
				'privacy_url' => 'https://example.com/privacy',
				'description' => array( 'en_US' => 'Counts visits.' ),
				'transfer'    => array(),
				'cookies'     => array(
					array(
						'name'     => '_st',
						'duration' => array( 'en_US' => '1 year' ),
						'purpose'  => array(),
					),
				),
				'hosts'       => array( 'stats.example.com' ),
				'paths'       => array(),
				'inline'      => array(),
				'params'      => array(),
				'code'        => '',
			),
		);

		update_option( Settings::OPTION, $settings );
	}

	public function test_lists_categories_with_services_and_the_consent_cookie(): void {
		$this->with_service();

		$html = do_shortcode( '[graphek_cookie_list]' );

		$this->assertSame( 2, substr_count( $html, '<table' ) );
		$this->assertStringContainsString( '<h3 class="graphek-cc-cookie-list__title">Strictly necessary</h3>', $html );
		$this->assertStringContainsString( '<code>graphek_cc</code>: 182 days', $html );
		$this->assertStringContainsString( '<strong>Stats &amp; Co</strong>', $html );
		$this->assertStringContainsString( '<code>_st</code>: 1 year', $html );
		$this->assertStringContainsString( '<th scope="col">Service</th>', $html );
		// Categories without services stay out.
		$this->assertStringNotContainsString( 'Marketing', $html );
		$this->assertStringContainsString( '<button type="button" class="graphek-cc-settings-link graphek-cc-cookie-list__button" data-cc="show-preferencesModal">Cookie settings</button></p></div>', $html );
	}

	public function test_attributes_filter_categories_and_change_the_heading(): void {
		$this->with_service();

		$html = do_shortcode( '[graphek_cookie_list category="analytics" heading="H2" settings="no"]' );

		$this->assertSame( 1, substr_count( $html, '<table' ) );
		$this->assertStringContainsString( '<h2 class="graphek-cc-cookie-list__title">Analytics</h2>', $html );
		$this->assertStringNotContainsString( 'graphek_cc</code>', $html );
		$this->assertStringNotContainsString( '<button', $html );

		// Unknown heading levels fall back to h3.
		$this->assertStringContainsString( '<h3 ', do_shortcode( '[graphek_cookie_list heading="script"]' ) );
	}

	public function test_lists_without_button_while_the_banner_is_off(): void {
		$this->with_service( array( 'enabled' => false ) );

		$html = do_shortcode( '[graphek_cookie_list]' );

		$this->assertStringContainsString( '<table', $html );
		$this->assertStringNotContainsString( '<button', $html );
	}

	public function test_category_texts_are_escaped_and_filtered(): void {
		$this->with_service();
		add_filter(
			'graphek_cc_settings',
			static function ( array $settings ): array {
				$settings['categories'][1]['label']       = array( 'en_US' => 'Stats & <i>more</i>' );
				$settings['categories'][1]['description'] = array( 'en_US' => 'See <a href="https://example.com/x" onclick="alert(1)">x</a><script>alert(2)</script>' );
				return $settings;
			}
		);

		$html = do_shortcode( '[graphek_cookie_list category="analytics" settings="no"]' );

		$this->assertStringContainsString( '<h3 class="graphek-cc-cookie-list__title">Stats &amp; more</h3>', $html );
		$this->assertStringContainsString( '<a href="https://example.com/x">x</a>', $html );
		$this->assertStringNotContainsString( 'onclick', $html );
		$this->assertStringNotContainsString( '<script', $html );
	}

	public function test_the_consent_cookie_gets_its_own_section_without_a_necessary_category(): void {
		$this->with_service();
		add_filter(
			'graphek_cc_settings',
			static function ( array $settings ): array {
				$settings['categories'] = array_values(
					array_filter( $settings['categories'], static fn( array $category ): bool => empty( $category['read_only'] ) )
				);
				return $settings;
			}
		);

		$html = do_shortcode( '[graphek_cookie_list settings="no"]' );

		$this->assertSame( 2, substr_count( $html, '<table' ) );
		$this->assertStringContainsString( '<h3 class="graphek-cc-cookie-list__title">Cookie consent</h3>', $html );
		$this->assertStringContainsString( '<code>graphek_cc</code>: 182 days', $html );
		// Filtered by category, the own section stays out.
		$this->assertStringNotContainsString( 'graphek_cc</code>', do_shortcode( '[graphek_cookie_list category="analytics" settings="no"]' ) );
	}

	public function test_renders_nothing_for_a_category_without_services(): void {
		$this->assertSame( '', do_shortcode( '[graphek_cookie_list category="marketing" settings="no"]' ) );
	}
}
