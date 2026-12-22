<?php
/**
 * Tests for the CookieConsent configuration builder.
 *
 * @package Graphek\CookieConsent
 */

namespace Graphek\CookieConsent\Tests;

use Graphek\CookieConsent\Blocking\Rules;
use Graphek\CookieConsent\Frontend\ConfigBuilder;
use Graphek\CookieConsent\Services\Templates;
use Graphek\CookieConsent\Settings\Defaults;
use Graphek\CookieConsent\Settings\Settings;
use WP_UnitTestCase;

final class ConfigBuilderTest extends WP_UnitTestCase {

	public function test_only_necessary_categories_start_enabled(): void {
		$config = ( new ConfigBuilder() )->build( Defaults::get(), 'de_DE' );

		$this->assertSame(
			array(
				'enabled'  => true,
				'readOnly' => true,
			),
			$config['categories']['necessary']
		);
		$this->assertFalse( $config['categories']['analytics']['enabled'] );
		$this->assertFalse( $config['categories']['analytics']['readOnly'] );
	}

	public function test_cookies_on_the_domain_of_a_player_are_not_deleted_on_the_site(): void {
		$services = array();
		foreach ( array( 'vimeo', 'google-analytics' ) as $id ) {
			$services[] = array_merge(
				Templates::get( $id ),
				array(
					'template' => $id,
					'enabled'  => true,
				)
			);
		}
		// Added by the site owner, so it is meant to be deleted.
		$services[0]['cookies'][] = array( 'name' => 'own_video_cookie' );

		$config = ( new ConfigBuilder() )->build( ( new Settings() )->sanitize( array( 'services' => $services ) ), 'en_US' );

		$this->assertSame( array( array( 'name' => 'own_video_cookie' ) ), $config['categories']['external']['services']['vimeo']['cookies'] );
		$this->assertSame( array( '_ga', '_ga_*' ), array_column( $config['categories']['analytics']['services']['google-analytics']['cookies'], 'name' ) );
		// Visitors still see them in the settings dialog.
		$this->assertStringContainsString( 'player_clearance', (string) wp_json_encode( $config['language'] ) );
	}

	public function test_only_the_page_language_is_included(): void {
		$config = ( new ConfigBuilder() )->build( Defaults::get(), 'de_DE' );

		$this->assertSame( 'de_DE', $config['language']['default'] );
		$this->assertSame( array( 'de_DE' ), array_keys( $config['language']['translations'] ) );
		$this->assertSame( 'Alle akzeptieren', $config['language']['translations']['de_DE']['consentModal']['acceptAllBtn'] );
	}

	public function test_right_to_left_languages_are_marked(): void {
		$builder = new ConfigBuilder();

		$this->assertSame( 'ar', $builder->build( Defaults::get(), 'ar' )['language']['rtl'] );
		$this->assertSame( array(), $builder->build( Defaults::get(), 'de_DE' )['language']['rtl'] );
	}

	public function test_language_without_translation_uses_english_defaults(): void {
		$config = ( new ConfigBuilder() )->build( Defaults::get(), 'fr_FR' );

		$this->assertSame( 'Accept all', $config['language']['translations']['fr_FR']['consentModal']['acceptAllBtn'] );
	}

	public function test_changed_texts_apply_to_their_language_only(): void {
		$settings                                    = Defaults::get();
		$settings['texts']['de_DE']['accept_all']    = 'Alles klar';
		$settings['categories'][1]['label']['de_DE'] = 'Messung';
		$builder                                     = new ConfigBuilder();

		$german  = $builder->build( $settings, 'de_DE' )['language']['translations']['de_DE'];
		$english = $builder->build( $settings, 'en_US' )['language']['translations']['en_US'];

		$this->assertSame( 'Alles klar', $german['consentModal']['acceptAllBtn'] );
		$this->assertSame( 'Messung', $german['preferencesModal']['sections'][2]['title'] );
		$this->assertSame( 'Accept all', $english['consentModal']['acceptAllBtn'] );
		$this->assertSame( 'Analytics', $english['preferencesModal']['sections'][2]['title'] );
	}

	public function test_sections_link_categories_in_order(): void {
		$sections = ( new ConfigBuilder() )->build( Defaults::get(), 'de_DE' )['language']['translations']['de_DE']['preferencesModal']['sections'];

		$this->assertArrayNotHasKey( 'linkedCategory', $sections[0] );
		$this->assertSame(
			array( 'necessary', 'analytics', 'marketing', 'external' ),
			array_column( array_slice( $sections, 1 ), 'linkedCategory' )
		);
	}

	public function test_footer_links_only_published_pages(): void {
		$privacy = self::factory()->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => 'Datenschutz',
			)
		);
		$draft   = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'draft',
			)
		);

		$settings                               = Defaults::get();
		$settings['general']['privacy_page_id'] = $privacy;
		$settings['general']['imprint_page_id'] = $draft;

		$footer = ( new ConfigBuilder() )->build( $settings, 'de_DE' )['language']['translations']['de_DE']['consentModal']['footer'];

		$this->assertSame( sprintf( '<a href="%s">Datenschutz</a>', esc_url( get_permalink( $privacy ) ) ), $footer );
	}

	public function test_privacy_link_falls_back_to_core_privacy_page(): void {
		$privacy = self::factory()->post->create( array( 'post_type' => 'page' ) );
		update_option( 'wp_page_for_privacy_policy', $privacy );

		$footer = ( new ConfigBuilder() )->build( Defaults::get(), 'en_US' )['language']['translations']['en_US']['consentModal']['footer'];

		$this->assertStringContainsString( esc_url( get_permalink( $privacy ) ), $footer );
		$this->assertStringContainsString( 'Privacy policy', $footer );
	}

	public function test_config_is_filterable(): void {
		add_filter(
			'graphek_cc_config',
			static function ( array $config ): array {
				$config['autoShow'] = false;
				return $config;
			}
		);

		$config = ( new ConfigBuilder() )->build( Defaults::get(), 'de_DE' );

		$this->assertFalse( $config['autoShow'] );
	}

	public function test_close_icon_only_when_enabled(): void {
		$settings = Defaults::get();
		$builder  = new ConfigBuilder();

		$this->assertArrayNotHasKey( 'closeIconLabel', $builder->build( $settings, 'de_DE' )['language']['translations']['de_DE']['consentModal'] );

		$settings['layout']['show_close_icon'] = true;
		$this->assertSame( 'Schließen', $builder->build( $settings, 'de_DE' )['language']['translations']['de_DE']['consentModal']['closeIconLabel'] );
	}

	public function test_embed_data_lists_active_services_in_page_language(): void {
		$settings             = Defaults::get();
		$settings['services'] = array(
			array(
				'id'          => 'youtube',
				'enabled'     => true,
				'name'        => 'YouTube <b>',
				'category'    => 'external',
				'privacy_url' => 'https://policies.google.com/privacy',
			),
			array(
				'id'          => 'off',
				'enabled'     => false,
				'name'        => 'Off',
				'category'    => 'external',
				'privacy_url' => '',
			),
		);

		$embeds = ( new ConfigBuilder() )->embeds( $settings, 'en_US' );

		// Plain text: the frontend inserts it escaped.
		$this->assertSame(
			array(
				'youtube' => array(
					'name'       => 'YouTube <b>',
					'privacyUrl' => 'https://policies.google.com/privacy',
				),
			),
			$embeds['services']
		);
		$this->assertSame( 'External media', $embeds['categories']['external'] );
		$this->assertSame( 'Load content', $embeds['texts']['load'] );
		$this->assertStringContainsString( '{service}', $embeds['texts']['always'] );
		$this->assertSame( 'Inhalt laden', ( new ConfigBuilder() )->embeds( $settings, 'de_DE' )['texts']['load'] );
	}

	public function test_embed_data_without_rules_has_no_targets(): void {
		$embeds = ( new ConfigBuilder() )->embeds( Defaults::get(), 'en_US' );

		$this->assertSame(
			array(
				'youtube' => null,
				'vimeo'   => null,
			),
			$embeds['elementorApis']
		);
		$this->assertNull( $embeds['recaptcha'] );
	}

	public function test_embed_data_names_targets_of_matching_rules(): void {
		$rules = new Rules(
			array(
				array(
					'category' => 'external',
					'service'  => 'youtube',
					'hosts'    => array( 'www.youtube.com/iframe_api' ),
				),
				// Only the player matches: the API follows the player's rule.
				array(
					'category' => 'marketing',
					'service'  => 'vimeo',
					'hosts'    => array( 'player.vimeo.com/video/' ),
				),
				array(
					'category' => 'external',
					'service'  => 'recaptcha',
					'hosts'    => array( 'www.recaptcha.net/recaptcha/' ),
				),
			)
		);

		$embeds = ( new ConfigBuilder() )->embeds( Defaults::get(), 'en_US', $rules );

		$this->assertSame(
			array(
				'youtube' => array(
					'category' => 'external',
					'service'  => 'youtube',
				),
				'vimeo'   => array(
					'category' => 'marketing',
					'service'  => 'vimeo',
				),
			),
			$embeds['elementorApis']
		);
		$this->assertSame(
			array(
				'category' => 'external',
				'service'  => 'recaptcha',
			),
			$embeds['recaptcha']
		);
		$this->assertStringContainsString( '{service}', $embeds['texts']['recaptchaNotice'] );
		$this->assertStringContainsString( '{service}', $embeds['texts']['recaptchaAllow'] );
	}

	public function test_recaptcha_target_from_google_host(): void {
		$rules = new Rules(
			array(
				array(
					'category' => 'external',
					'service'  => 'recaptcha',
					'hosts'    => array( 'www.google.com/recaptcha/' ),
				),
			)
		);

		$this->assertSame(
			'recaptcha',
			( new ConfigBuilder() )->embeds( Defaults::get(), 'en_US', $rules )['recaptcha']['service']
		);
	}

	public function test_the_consent_cookie_is_listed_first_in_the_necessary_category(): void {
		$settings                                   = Defaults::get();
		$settings['general']['cookie_expires_days'] = 30;
		$sections                                   = ( new ConfigBuilder() )->build( $settings, 'en_US' )['language']['translations']['en_US']['preferencesModal']['sections'];
		$row                                        = $sections[1]['cookieTable']['body'][0];

		$this->assertSame( 'necessary', $sections[1]['linkedCategory'] );
		$this->assertStringContainsString( '<strong>Cookie consent</strong>', $row['service'] );
		$this->assertSame( '<code>graphek_cc</code>: 30 days', $row['cookies'] );
		$this->assertArrayHasKey( 'service', $sections[1]['cookieTable']['headers'] );
		// Optional categories without services get no table.
		$this->assertArrayNotHasKey( 'cookieTable', $sections[2] );
	}

	public function test_the_cookie_of_the_previous_banner_is_listed_while_it_is_written(): void {
		$settings                                        = Defaults::get();
		$settings['general']['legacy_cookie']['enabled'] = true;
		$sections                                        = ( new ConfigBuilder() )->build( $settings, 'en_US' )['language']['translations']['en_US']['preferencesModal']['sections'];

		$this->assertSame( '<code>graphek_cc</code>: 182 days<br><code>cc_cookie</code>: 182 days', $sections[1]['cookieTable']['body'][0]['cookies'] );
	}

	public function test_the_consent_cookie_gets_a_section_without_a_necessary_category(): void {
		$settings                                   = Defaults::get();
		$settings['categories']                     = array_slice( $settings['categories'], 1 );
		$settings['general']['cookie_expires_days'] = 1;
		$sections                                   = ( new ConfigBuilder() )->build( $settings, 'en_US' )['language']['translations']['en_US']['preferencesModal']['sections'];
		$last                                       = end( $sections );

		// Before the consent ID section, which comes last.
		$own = $sections[ count( $sections ) - 2 ];

		$this->assertSame( 'Your consent', $last['title'] );
		$this->assertSame( 'Cookie consent', $own['title'] );
		$this->assertArrayNotHasKey( 'linkedCategory', $own );
		$this->assertSame( '<code>graphek_cc</code>: 1 day', $own['cookieTable']['body'][0]['cookies'] );
	}

	public function test_the_floating_button_is_off_by_default(): void {
		$builder  = new ConfigBuilder();
		$settings = Defaults::get();

		$this->assertNull( $builder->floating_button( $settings, 'en_US' ) );

		$settings['general']['floating_button']   = true;
		$settings['general']['floating_position'] = 'right';

		$this->assertSame(
			array(
				'position' => 'right',
				'label'    => 'Cookie settings',
			),
			$builder->floating_button( $settings, 'en_US' )
		);
	}

	public function test_the_site_name_in_the_consent_cookie_row_is_escaped_once(): void {
		$row = static fn(): array => ( new ConfigBuilder() )->build( Defaults::get(), 'en_US' )['language']['translations']['en_US']['preferencesModal']['sections'][1]['cookieTable']['body'][0];

		update_option( 'blogname', 'A & <B> "C"' );
		$this->assertSame( '<strong>Cookie consent</strong><br>A &amp; &lt;B&gt; &quot;C&quot;', $row()['service'] );

		update_option( 'blogname', '' );
		$this->assertSame( '<strong>Cookie consent</strong>', $row()['service'] );
	}
}
