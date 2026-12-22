<?php
/**
 * Tests for the settings repository.
 *
 * @package Graphek\CookieConsent
 */

namespace Graphek\CookieConsent\Tests;

use Graphek\CookieConsent\I18n\Languages;
use Graphek\CookieConsent\Settings\Defaults;
use Graphek\CookieConsent\Settings\Settings;
use WP_UnitTestCase;

final class SettingsTest extends WP_UnitTestCase {

	private Settings $settings;

	public function set_up(): void {
		parent::set_up();
		delete_option( Settings::OPTION );
		$this->settings = new Settings();
		Languages::reset();
	}

	public function tear_down(): void {
		Languages::reset();
		parent::tear_down();
	}

	/**
	 * Sets the site languages (as a multilingual plugin would).
	 *
	 * @param array<int, string> $locales Locales.
	 */
	private function languages( array $locales ): void {
		add_filter( 'graphek_cc_languages', static fn(): array => array_combine( $locales, $locales ) );
		Languages::reset();
	}

	public function test_returns_defaults_when_nothing_is_stored(): void {
		$this->assertSame( Defaults::get(), $this->settings->get() );
	}

	public function test_drops_unknown_keys_and_invalid_choices(): void {
		$result = $this->settings->sanitize(
			array(
				'unknown' => 'x',
				'layout'  => array(
					'consent_layout'   => 'popup<script>',
					'consent_position' => 'bottom left',
				),
			)
		);

		$this->assertArrayNotHasKey( 'unknown', $result );
		$this->assertSame( 'box', $result['layout']['consent_layout'] );
		$this->assertSame( 'bottom left', $result['layout']['consent_position'] );
	}

	public function test_sanitizes_general_values(): void {
		$general = $this->settings->sanitize(
			array(
				'general' => array(
					'cookie_name'         => 'my cookie;evil',
					'cookie_expires_days' => 99999,
					'privacy_page_id'     => '-12',
				),
			)
		)['general'];

		$this->assertSame( 'mycookieevil', $general['cookie_name'] );
		$this->assertSame( 730, $general['cookie_expires_days'] );
		$this->assertSame( 12, $general['privacy_page_id'] );
	}

	public function test_the_floating_button_stays_off_and_takes_known_sides_only(): void {
		$this->assertFalse( $this->settings->get()['general']['floating_button'] );

		$general = $this->settings->sanitize(
			array(
				'general' => array(
					'floating_button'   => '1',
					'floating_position' => 'top',
				),
			)
		)['general'];

		$this->assertTrue( $general['floating_button'] );
		$this->assertSame( 'left', $general['floating_position'] );
	}

	public function test_the_legacy_cookie_is_sanitized(): void {
		$this->assertFalse( Defaults::get()['general']['legacy_cookie']['enabled'] );

		$legacy = $this->settings->sanitize(
			array(
				'general' => array(
					'legacy_cookie' => array(
						'enabled'    => true,
						'name'       => 'old cookie;',
						'revision'   => '3',
						'categories' => array(
							'marketing' => 'ads"',
							// Same as the ID, empty, not a string, unknown: not stored.
							'analytics' => 'analytics',
							'necessary' => '',
							'external'  => array( 'media' ),
							'unknown'   => 'x',
						),
					),
				),
			)
		)['general']['legacy_cookie'];

		$this->assertSame(
			array(
				'enabled'    => true,
				'name'       => 'oldcookie',
				'revision'   => 3,
				'categories' => array( 'marketing' => 'ads' ),
			),
			$legacy
		);
	}

	public function test_the_legacy_cookie_cannot_be_the_cookie_of_this_banner(): void {
		$general = $this->settings->sanitize(
			array(
				'general' => array(
					'cookie_name'   => 'cc_cookie',
					'legacy_cookie' => array( 'enabled' => true ),
				),
			)
		)['general'];

		$this->assertSame( 'cc_cookie', $general['legacy_cookie']['name'] );
		$this->assertFalse( $general['legacy_cookie']['enabled'] );
	}

	public function test_empty_cookie_name_falls_back_to_default(): void {
		$general = $this->settings->sanitize( array( 'general' => array( 'cookie_name' => '!!!' ) ) )['general'];

		$this->assertSame( 'graphek_cc', $general['cookie_name'] );
	}

	public function test_categories_are_deduplicated_and_stripped(): void {
		$categories = $this->settings->sanitize(
			array(
				'categories' => array(
					array(
						'id'          => 'Stats',
						'read_only'   => 1,
						'label'       => array( 'en_US' => '<b>Statistik</b>' ),
						'description' => array( 'en_US' => 'Text <a href="https://example.com" onclick="x()">Link</a><script>alert(1)</script>' ),
					),
					array( 'id' => 'stats' ),
					array( 'id' => '' ),
					'not-an-array',
				),
			)
		)['categories'];

		$this->assertCount( 1, $categories );
		$this->assertSame( 'stats', $categories[0]['id'] );
		$this->assertTrue( $categories[0]['read_only'] );
		$this->assertSame( array( 'en_US' => 'Statistik' ), $categories[0]['label'] );
		$this->assertSame( 'Text <a href="https://example.com">Link</a>', $categories[0]['description']['en_US'] );
	}

	public function test_no_valid_category_falls_back_to_defaults(): void {
		$result = $this->settings->sanitize( array( 'categories' => array( array( 'id' => '' ) ) ) );

		$this->assertSame( Defaults::get()['categories'], $result['categories'] );
	}

	public function test_only_changed_texts_are_kept(): void {
		$this->languages( array( 'de_DE' ) );

		$texts = $this->settings->sanitize(
			array(
				'texts' => array(
					'de_DE' => array(
						'consent_title' => '',
						'accept_all'    => 'Alles klar',
						'unknown'       => 'x',
					),
				),
			)
		)['texts'];

		$this->assertSame( array( 'de_DE' => array( 'accept_all' => 'Alles klar' ) ), $texts );
	}

	public function test_saving_drops_texts_equal_to_the_default(): void {
		$this->languages( array( 'de_DE', 'en_US' ) );

		$saved = $this->settings->save(
			array(
				'texts'      => array(
					'de_DE' => array(
						'accept_all'    => 'Alle akzeptieren',
						'consent_title' => 'Cookies hier',
					),
					'en_US' => array( 'accept_all' => 'Accept all' ),
				),
				'categories' => array(
					array(
						'id'    => 'analytics',
						'label' => array(
							'de_DE' => 'Statistik',
							'en_US' => 'Measurement',
						),
					),
				),
			)
		);

		$this->assertSame( array( 'de_DE' => array( 'consent_title' => 'Cookies hier' ) ), $saved['texts'] );
		$this->assertSame( array( 'en_US' => 'Measurement' ), $saved['categories'][0]['label'] );
	}

	public function test_two_letter_texts_apply_to_all_locales_of_the_language(): void {
		$this->languages( array( 'de_DE', 'de_AT', 'en_US' ) );

		$result = $this->settings->sanitize(
			array(
				'texts'      => array(
					'de'    => array( 'accept_all' => 'Passt' ),
					'de_AT' => array( 'accept_all' => 'Passt scho' ),
					'en'    => array( 'accept_all' => 'Fine' ),
				),
				'categories' => array(
					array(
						'id'    => 'x',
						'label' => array( 'de' => 'X' ),
					),
				),
			)
		);

		$this->assertSame(
			array(
				'de_DE' => array( 'accept_all' => 'Passt' ),
				'de_AT' => array( 'accept_all' => 'Passt scho' ),
				'en_US' => array( 'accept_all' => 'Fine' ),
			),
			$result['texts']
		);
		$this->assertSame(
			array(
				'de_DE' => 'X',
				'de_AT' => 'X',
			),
			$result['categories'][0]['label']
		);
	}

	public function test_old_two_letter_defaults_do_not_become_changes(): void {
		$this->languages( array( 'de_DE', 'de_CH', 'en_GB' ) );

		$result = $this->settings->sanitize(
			array(
				'texts'      => array(
					'de' => array(
						'close_label'             => 'Schließen',
						'consent_title'           => 'Eigener Titel',
						// Old default, formal; de_DE addresses the visitor informally now.
						'preferences_description' => 'Legen Sie fest, welche Kategorien Sie zulassen möchten. Ihre Auswahl können Sie jederzeit ändern.',
					),
					'en' => array( 'close_label' => 'Close' ),
				),
				'categories' => array(
					array(
						'id'    => 'external',
						'label' => array(
							'de' => 'Externe Medien',
							'en' => 'Embeds',
						),
					),
				),
			)
		);

		$this->assertSame(
			array(
				'de_DE' => array( 'consent_title' => 'Eigener Titel' ),
				'de_CH' => array( 'consent_title' => 'Eigener Titel' ),
			),
			$result['texts']
		);
		$this->assertSame( array( 'en_GB' => 'Embeds' ), $result['categories'][0]['label'] );
	}

	public function test_texts_of_removed_languages_and_invalid_keys_are_dropped(): void {
		$this->languages( array( 'de_DE' ) );

		$result = $this->settings->sanitize(
			array(
				'texts'      => array(
					'de_DE'   => array( 'accept_all' => 'Passt' ),
					'fr_FR'   => array( 'accept_all' => 'Tout accepter' ),
					'../evil' => array( 'accept_all' => 'x' ),
					'DE'      => array( 'accept_all' => 'x' ),
				),
				'categories' => array(
					array(
						'id'    => 'x',
						'label' => array(
							'de_DE' => 'X',
							'fr_FR' => 'Y',
						),
					),
				),
			)
		);

		$this->assertSame( array( 'de_DE' => array( 'accept_all' => 'Passt' ) ), $result['texts'] );
		$this->assertSame( array( 'de_DE' => 'X' ), $result['categories'][0]['label'] );
	}

	public function test_save_keeps_revision_unless_bumped(): void {
		$saved = $this->settings->save( array( 'revision' => 50 ) );
		$this->assertSame( 1, $saved['revision'] );

		$bumped = $this->settings->save( $saved, true );
		$this->assertSame( 2, $bumped['revision'] );
		$this->assertSame( 2, $this->settings->get()['revision'] );
	}

	public function test_description_drops_javascript_urls(): void {
		$categories = $this->settings->sanitize(
			array(
				'categories' => array(
					array(
						'id'          => 'x',
						'description' => array( 'en_US' => '<a href="javascript:alert(1)">A</a> <a href="data:text/html,x">B</a>' ),
					),
				),
			)
		)['categories'];

		$this->assertStringNotContainsString( 'javascript:', $categories[0]['description']['en_US'] );
		$this->assertStringNotContainsString( 'data:', $categories[0]['description']['en_US'] );
	}

	public function test_empty_or_invalid_lifetime_falls_back_to_default(): void {
		foreach ( array( '', 0, -5, 'abc' ) as $value ) {
			$general = $this->settings->sanitize( array( 'general' => array( 'cookie_expires_days' => $value ) ) )['general'];
			$this->assertSame( 182, $general['cookie_expires_days'], var_export( $value, true ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export -- Assertion message.
		}
	}

	/**
	 * @dataProvider position_provider
	 */
	public function test_position_matches_layout( string $layout, string $position, string $expected ): void {
		$result = $this->settings->sanitize(
			array(
				'layout' => array(
					'consent_layout'   => $layout,
					'consent_position' => $position,
				),
			)
		)['layout'];

		$this->assertSame( $expected, $result['consent_position'] );
	}

	public static function position_provider(): array {
		return array(
			'bar keeps top'             => array( 'bar', 'top', 'top' ),
			'bar maps box position'     => array( 'bar inline', 'top left', 'top' ),
			'bar maps middle to bottom' => array( 'bar', 'middle center', 'bottom' ),
			'box keeps valid position'  => array( 'box', 'middle left', 'middle left' ),
			'box maps bar position'     => array( 'cloud', 'top', 'top center' ),
			'box rejects garbage'       => array( 'box', 'nowhere', 'bottom right' ),
		);
	}

	public function test_get_reflects_option_changes_from_elsewhere(): void {
		$this->assertSame( 'graphek_cc', $this->settings->get()['general']['cookie_name'] );

		update_option( Settings::OPTION, array( 'general' => array( 'cookie_name' => 'changed_elsewhere' ) ) );
		$this->assertSame( 'changed_elsewhere', $this->settings->get()['general']['cookie_name'] );

		delete_option( Settings::OPTION );
		$this->assertSame( 'graphek_cc', $this->settings->get()['general']['cookie_name'] );

		$this->settings->save( array( 'general' => array( 'cookie_name' => 'saved' ) ) );
		$this->assertSame( 'saved', $this->settings->get()['general']['cookie_name'] );
	}

	/**
	 * Adds a service in code, as the reference on the developer tab shows.
	 */
	private function add_chat_service(): void {
		add_filter(
			'graphek_cc_settings',
			static function ( array $settings ): array {
				$settings['services'][] = array(
					'id'       => 'Chat<script>',
					'enabled'  => true,
					'category' => 'marketing',
					'name'     => 'Chat <b>Widget</b>',
					'hosts'    => array( 'chat.example.com' ),
				);

				return $settings;
			}
		);
	}

	public function test_the_settings_filter_changes_the_settings_in_effect_sanitized(): void {
		$this->add_chat_service();

		$service = array_column( $this->settings->get()['services'], null, 'id' )['chatscript'] ?? null;

		$this->assertNotNull( $service );
		$this->assertSame( 'Chat Widget', $service['name'] );
		$this->assertSame( array( 'chat.example.com' ), $service['hosts'] );
		$this->assertTrue( $service['enabled'] );
	}

	public function test_the_settings_filter_is_neither_shown_nor_saved(): void {
		$this->add_chat_service();

		$this->assertSame( array(), $this->settings->stored()['services'] );

		$this->settings->save( $this->settings->stored() );

		$this->assertSame( array(), get_option( Settings::OPTION )['services'] ?? array() );
	}

	public function test_an_invalid_filter_result_is_ignored(): void {
		add_filter( 'graphek_cc_settings', '__return_false' );

		$this->assertSame( Defaults::get(), $this->settings->get() );
	}

	public function test_the_filter_sees_saved_changes(): void {
		$this->add_chat_service();
		$this->assertCount( 1, $this->settings->get()['services'] );

		$this->settings->save( array( 'general' => array( 'cookie_name' => 'saved' ) ) );

		$settings = $this->settings->get();
		$this->assertSame( 'saved', $settings['general']['cookie_name'] );
		$this->assertCount( 1, $settings['services'] );
	}

	public function test_the_settings_filter_can_add_a_category_with_translated_label(): void {
		add_filter(
			'graphek_cc_settings',
			static function ( array $settings ): array {
				$settings['categories'][] = array(
					'id'    => 'chat',
					'label' => array( 'en_US' => 'Chat' ),
				);

				return $settings;
			}
		);

		$category = array_column( $this->settings->get()['categories'], null, 'id' )['chat'] ?? null;

		$this->assertNotNull( $category );
		$this->assertSame( array( 'en_US' => 'Chat' ), $category['label'] );
		$this->assertFalse( $category['read_only'] );
	}
}
