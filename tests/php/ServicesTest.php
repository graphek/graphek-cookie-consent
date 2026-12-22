<?php
/**
 * Tests for services: sanitizing, rules and banner configuration.
 *
 * @package Graphek\CookieConsent
 */

namespace Graphek\CookieConsent\Tests;

use Graphek\CookieConsent\Frontend\ConfigBuilder;
use Graphek\CookieConsent\I18n\Texts;
use Graphek\CookieConsent\Services\Services;
use Graphek\CookieConsent\Services\Templates;
use Graphek\CookieConsent\Settings\Settings;
use WP_UnitTestCase;

final class ServicesTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		delete_option( Settings::OPTION );
		// Default texts are cached per request; the templates below replace the built-in ones.
		Texts::reset();

		add_filter(
			'graphek_cc_service_templates',
			static fn(): array => array(
				'test-tracker' => array(
					'id'       => 'test-tracker',
					'name'     => 'Test Tracker',
					'category' => 'analytics',
					'params'   => array(
						'tracking_id' => array(
							'label'       => 'ID',
							'pattern'     => '^T-[0-9]+$',
							'placeholder' => 'T-123',
						),
						'tracker_url' => array(
							'label' => 'URL',
							'type'  => 'url',
						),
					),
				),
			)
		);
	}

	/**
	 * Settings with the given services.
	 *
	 * @param array<int, array<string, mixed>> $services Raw services.
	 * @return array<string, mixed>
	 */
	private function settings( array $services ): array {
		return ( new Settings() )->sanitize( array( 'services' => $services ) );
	}

	private function service( array $overrides = array() ): array {
		return array_merge(
			array(
				'id'          => 'tracker',
				'enabled'     => true,
				'category'    => 'analytics',
				'name'        => 'Tracker',
				'provider'    => "Tracker Inc.\nMain Street 1",
				'privacy_url' => 'https://tracker.test/privacy',
				'description' => array( 'en_US' => 'Measures <strong>visits</strong>.<script>x</script>' ),
				'transfer'    => array( 'en_US' => 'USA' ),
				'cookies'     => array(
					array(
						'name'     => '_tr_*',
						'duration' => array( 'en_US' => '2 years' ),
						'purpose'  => array( 'en_US' => 'Visitor ID' ),
					),
				),
				'hosts'       => array( 'cdn.tracker.test', '' ),
				'paths'       => array( '/tracker/' ),
				'inline'      => array( 'tr(' ),
			),
			$overrides
		);
	}

	public function test_sanitizes_services(): void {
		$settings = $this->settings(
			array(
				$this->service( array( 'id' => 'Tracker!' ) ),
				$this->service( array( 'id' => 'tracker' ) ),
				'garbage',
				$this->service( array( 'id' => '' ) ),
			)
		);

		$this->assertCount( 1, $settings['services'], 'duplicates, invalid and empty IDs are dropped' );
		$service = $settings['services'][0];

		$this->assertSame( 'tracker', $service['id'] );
		$this->assertSame( '', $service['template'] );
		$this->assertSame( array( 'en_US' => 'Measures <strong>visits</strong>.' ), $service['description'] );
		$this->assertSame( "Tracker Inc.\nMain Street 1", $service['provider'] );
		$this->assertSame( array( 'cdn.tracker.test' ), $service['hosts'] );
		$this->assertSame( '_tr_*', $service['cookies'][0]['name'] );
		$this->assertSame( array(), $service['params'] );
	}

	public function test_keeps_unknown_category_but_service_is_inactive(): void {
		$settings = $this->settings( array( $this->service( array( 'category' => 'deleted' ) ) ) );

		$this->assertSame( 'deleted', $settings['services'][0]['category'] );
		$this->assertSame( array(), Services::active( $settings ) );
		$this->assertSame( array(), Services::rules( $settings ) );
	}

	public function test_validates_template_params(): void {
		$settings = $this->settings(
			array(
				$this->service(
					array(
						'template' => 'test-tracker',
						'params'   => array(
							'tracking_id' => 'T-42',
							'tracker_url' => 'javascript:alert(1)',
							'unknown'     => 'x',
						),
					)
				),
				$this->service(
					array(
						'id'       => 'second',
						'template' => 'test-tracker',
						'params'   => array(
							'tracking_id' => 'T-42"><script>',
							'tracker_url' => 'https://stats.example.org/matomo/',
						),
					)
				),
				$this->service(
					array(
						'id'       => 'third',
						'template' => 'unknown-template',
					)
				),
			)
		);

		$this->assertSame(
			array(
				'tracking_id' => 'T-42',
				'tracker_url' => '',
			),
			$settings['services'][0]['params']
		);
		$this->assertSame(
			array(
				'tracking_id' => '',
				'tracker_url' => 'https://stats.example.org/matomo/',
			),
			$settings['services'][1]['params']
		);
		$this->assertSame( '', $settings['services'][2]['template'] );
	}

	public function test_rules_of_active_optional_services(): void {
		$settings = $this->settings(
			array(
				$this->service(
					array(
						'template' => 'test-tracker',
						'params'   => array( 'tracker_url' => 'https://stats.example.org/matomo/' ),
					)
				),
				$this->service(
					array(
						'id'      => 'off',
						'enabled' => false,
					)
				),
				$this->service(
					array(
						'id'       => 'necessary',
						'category' => 'necessary',
					)
				),
			)
		);

		$this->assertSame(
			array(
				array(
					'category' => 'analytics',
					'service'  => 'tracker',
					'hosts'    => array( 'cdn.tracker.test', 'stats.example.org/matomo/' ),
					'paths'    => array( '/tracker/' ),
					'inline'   => array( 'tr(' ),
				),
			),
			Services::rules( $settings )
		);
	}

	public function test_config_lists_services_with_toggles_and_table(): void {
		$settings = $this->settings( array( $this->service() ) );
		$config   = ( new ConfigBuilder() )->build( $settings, 'en_US' );

		$this->assertSame(
			array(
				'label'   => 'Tracker',
				'cookies' => array( array( 'name' => '_tr_*' ) ),
			),
			$config['categories']['analytics']['services']['tracker']
		);
		$this->assertArrayNotHasKey( 'services', $config['categories']['marketing'] );

		$modal = $config['language']['translations']['en_US']['preferencesModal'];
		$this->assertSame( 'Service|Services', $modal['serviceCounterLabel'] );

		$section = $modal['sections'][2];
		$this->assertSame( 'analytics', $section['linkedCategory'] );

		$row = $section['cookieTable']['body'][0];
		$this->assertSame( '<strong>Tracker</strong><br>Tracker Inc.<br />' . "\n" . 'Main Street 1', $row['service'] );
		$this->assertStringContainsString( 'Measures <strong>visits</strong>.', $row['purpose'] );
		$this->assertStringContainsString( '<em>Third-country transfer:</em> USA', $row['purpose'] );
		$this->assertStringContainsString( 'href="https://tracker.test/privacy"', $row['purpose'] );
		$this->assertSame( '<code>_tr_*</code>: 2 years – Visitor ID', $row['cookies'] );
	}

	public function test_config_escapes_service_values(): void {
		$settings                           = $this->settings( array( $this->service() ) );
		$settings['services'][0]['name']    = '<img src=x onerror=alert(1)>';
		$settings['services'][0]['cookies'] = array(
			array(
				'name'     => '<b>c</b>',
				'duration' => array( 'en_US' => '<i>x</i>' ),
				'purpose'  => array(),
			),
		);

		$config = ( new ConfigBuilder() )->build( $settings, 'en_US' );
		// Rendered as HTML by the library: labels and table cells.
		$json = wp_json_encode(
			array(
				$config['categories']['analytics']['services']['tracker']['label'],
				$config['language']['translations']['en_US']['preferencesModal']['sections'][2]['cookieTable'],
			)
		);

		$this->assertStringNotContainsString( '<img', $json );
		$this->assertStringNotContainsString( '<b>', $json );
		$this->assertStringNotContainsString( '<i>', $json );
	}

	public function test_filtered_templates_are_normalized(): void {
		add_filter(
			'graphek_cc_service_templates',
			static fn( array $templates ): array => $templates + array(
				'odd'    => array(
					'name'    => 42,
					'group'   => 'unknown',
					'cookies' => array( 'x', array( 'name' => '_odd' ) ),
				),
				'broken' => 'not an array',
				''       => array( 'name' => 'No ID' ),
			),
			20
		);

		$all = Templates::all();

		$this->assertArrayNotHasKey( 'broken', $all );
		$this->assertArrayNotHasKey( '', $all );
		$this->assertSame( 'odd', $all['odd']['id'] );
		$this->assertSame( 'odd', $all['odd']['name'] );
		$this->assertSame( '', $all['odd']['provider'] );
		$this->assertSame( 'tools', $all['odd']['group'] );
		$this->assertSame( array( array( 'name' => '_odd' ) ), $all['odd']['cookies'] );
	}

	public function test_template_patterns_work_with_slashes(): void {
		add_filter(
			'graphek_cc_service_templates',
			static fn( array $templates ): array => $templates + array(
				'slash' => array(
					'id'     => 'slash',
					'params' => array(
						'path' => array(
							'pattern'     => '^/[a-z]+/$',
							'placeholder' => '/x/',
						),
					),
				),
			),
			20
		);

		$this->assertSame( array( 'path' => '/abc/' ), Templates::sanitize_params( 'slash', array( 'path' => '/abc/' ) ) );
	}

	public function test_builtin_templates_are_complete(): void {
		remove_all_filters( 'graphek_cc_service_templates' );
		$templates = Templates::all();

		$this->assertCount( 48, $templates );

		foreach ( $templates as $id => $template ) {
			$this->assertSame( $id, $template['id'] );
			$this->assertNotSame( '', $template['name'], $id );
			$this->assertContains( $template['category'], array( 'necessary', 'analytics', 'marketing', 'external' ), $id );
			$this->assertContains( $template['group'], Templates::GROUPS, $id );

			$this->assertIsString( $template['description'], $id );
			$this->assertNotSame( '', $template['description'], $id );
			$this->assertIsString( $template['transfer'] ?? '', $id );

			foreach ( $template['params'] as $key => $schema ) {
				$this->assertTrue( 'url' === ( $schema['type'] ?? '' ) || 1 === preg_match( '/' . $schema['pattern'] . '/', $schema['placeholder'] ), "$id $key placeholder matches pattern" );
			}

			// A template must survive sanitizing unchanged, otherwise the admin would show
			// different data after saving.
			$service  = array_merge(
				$template,
				array(
					'template' => $id,
					'enabled'  => true,
				)
			);
			$settings = ( new Settings() )->sanitize( array( 'services' => array( $service ) ) );
			foreach ( array( 'name', 'provider', 'privacy_url', 'hosts', 'paths', 'inline' ) as $field ) {
				$this->assertSame( $template[ $field ], $settings['services'][0][ $field ], "$id $field" );
			}
			$this->assertSame( array_column( $template['cookies'], 'name' ), array_column( $settings['services'][0]['cookies'], 'name' ), "$id cookies" );
		}
	}

	public function test_template_services_show_template_texts_per_language(): void {
		remove_all_filters( 'graphek_cc_service_templates' );
		Texts::reset();
		$settings = $this->settings(
			array(
				array(
					'id'       => 'yt',
					'template' => 'youtube',
					'enabled'  => true,
					'category' => 'external',
					'name'     => 'YouTube',
					'cookies'  => array( array( 'name' => 'YSC' ) ),
				),
			)
		);
		$builder  = new ConfigBuilder();

		$german  = $builder->build( $settings, 'de_DE' )['language']['translations']['de_DE']['preferencesModal']['sections'][4]['cookieTable']['body'][0];
		$english = $builder->build( $settings, 'en_US' )['language']['translations']['en_US']['preferencesModal']['sections'][4]['cookieTable']['body'][0];

		$this->assertStringContainsString( 'Zeigt eingebettete YouTube-Videos an.', $german['purpose'] );
		$this->assertStringContainsString( '<code>YSC</code>: Sitzung', $german['cookies'] );
		$this->assertStringContainsString( 'Shows embedded YouTube videos.', $english['purpose'] );
		$this->assertStringContainsString( '<code>YSC</code>: Session', $english['cookies'] );
	}

	public function test_saving_drops_template_texts_copied_into_a_service(): void {
		remove_all_filters( 'graphek_cc_service_templates' );
		Texts::reset();

		$saved = ( new Settings() )->save(
			array(
				'services' => array(
					array(
						'id'          => 'yt',
						'template'    => 'youtube',
						'category'    => 'external',
						'name'        => 'YouTube',
						'description' => array( 'en_US' => 'Shows embedded YouTube videos.' ),
						'transfer'    => array( 'en_US' => 'Own text' ),
						'cookies'     => array(
							array(
								'name'     => 'YSC',
								'duration' => array( 'en_US' => 'Session' ),
								'purpose'  => array( 'en_US' => 'Own purpose' ),
							),
						),
					),
				),
			)
		)['services'][0];

		$this->assertSame( array(), $saved['description'] );
		$this->assertSame( array( 'en_US' => 'Own text' ), $saved['transfer'] );
		$this->assertSame( array(), $saved['cookies'][0]['duration'] );
		$this->assertSame( array( 'en_US' => 'Own purpose' ), $saved['cookies'][0]['purpose'] );
	}

	/**
	 * Output of the snippet printer.
	 *
	 * @param array<string, mixed> $service Raw service.
	 */
	private function snippet_output( array $service ): string {
		remove_all_filters( 'graphek_cc_service_templates' );
		update_option( Settings::OPTION, array( 'services' => array( $service ) ) );

		ob_start();
		( new \Graphek\CookieConsent\Services\Snippets( new Settings() ) )->print();
		return (string) ob_get_clean();
	}

	public function test_prints_blocked_google_tag(): void {
		$html = $this->snippet_output(
			array(
				'id'       => 'ga',
				'template' => 'google-analytics',
				'enabled'  => true,
				'category' => 'analytics',
				'name'     => 'Google Analytics',
				'params'   => array( 'measurement_id' => 'G-ABC123' ),
			)
		);

		$this->assertStringContainsString( 'data-src="https://www.googletagmanager.com/gtm.js?id=G-ABC123"', $html );
		$this->assertStringNotContainsString( ' src=', $html );
		$this->assertSame( 2, substr_count( $html, 'type="text/plain"' ) );
		$this->assertSame( 2, substr_count( $html, 'data-service="ga"' ) );
		$this->assertStringContainsString( "gtag('js', new Date());\ngtag('config', \"G-ABC123\");", $html );
	}

	public function test_google_ads_gets_a_config_call_but_a_container_does_not(): void {
		$ads = $this->snippet_output(
			array(
				'id'       => 'ads',
				'template' => 'google-ads',
				'enabled'  => true,
				'category' => 'marketing',
				'name'     => 'Google Ads',
				'params'   => array( 'conversion_id' => 'AW-123456789' ),
			)
		);
		$this->assertStringContainsString( "gtag('config', \"AW-123456789\");", $ads );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$container = $this->snippet_output(
			array(
				'id'       => 'gtm',
				'template' => 'google-tag-manager',
				'enabled'  => true,
				'category' => 'analytics',
				'name'     => 'Google Tag Manager',
				'params'   => array( 'container_id' => 'GTM-ABC123' ),
			)
		);
		$this->assertStringContainsString( 'gtm.js?id=GTM-ABC123', $container );
		$this->assertStringNotContainsString( "gtag('config'", $container );
	}

	public function test_prints_matomo_and_meta_pixel_with_encoded_values(): void {
		$matomo = $this->snippet_output(
			array(
				'id'       => 'matomo',
				'template' => 'matomo',
				'enabled'  => true,
				'category' => 'analytics',
				'name'     => 'Matomo',
				'params'   => array(
					'tracker_url' => 'https://stats.example.org/matomo',
					'site_id'     => '7',
				),
			)
		);

		$this->assertStringContainsString( 'var u="https:\\/\\/stats.example.org\\/matomo\\/";', $matomo );
		$this->assertStringContainsString( "_paq.push(['setSiteId', \"7\"]);", $matomo );

		$pixel = $this->snippet_output(
			array(
				'id'       => 'pixel',
				'template' => 'meta-pixel',
				'enabled'  => true,
				'category' => 'marketing',
				'name'     => 'Meta Pixel',
				'params'   => array( 'pixel_id' => '1234567890' ),
			)
		);

		$this->assertStringContainsString( "fbq('init', \"1234567890\");", $pixel );
		$this->assertStringNotContainsString( 'noscript', $pixel );
	}

	public function test_prints_linkedin_and_hubspot_codes(): void {
		$linkedin = $this->snippet_output(
			array(
				'id'       => 'linkedin',
				'template' => 'linkedin-insight',
				'enabled'  => true,
				'category' => 'marketing',
				'name'     => 'LinkedIn',
				'params'   => array( 'partner_id' => '1234567' ),
			)
		);
		$hubspot  = $this->snippet_output(
			array(
				'id'       => 'hubspot',
				'template' => 'hubspot',
				'enabled'  => true,
				'category' => 'analytics',
				'name'     => 'HubSpot',
				'params'   => array( 'hub_id' => '401264' ),
			)
		);

		$this->assertStringContainsString( '_linkedin_partner_id = "1234567";', $linkedin );
		$this->assertStringContainsString( 'type="text/plain"', $linkedin );
		$this->assertStringContainsString( 'data-service="linkedin"', $linkedin );
		$this->assertStringNotContainsString( 'noscript', $linkedin );
		$this->assertStringContainsString( 'data-src="https://js.hs-scripts.com/401264.js"', $hubspot );
		$this->assertStringContainsString( 'id="hs-script-loader"', $hubspot );
		$this->assertSame(
			'',
			$this->snippet_output(
				array(
					'id'       => 'hubspot',
					'template' => 'hubspot',
					'enabled'  => true,
					'category' => 'analytics',
					'name'     => 'HubSpot',
					'params'   => array( 'hub_id' => 'abc' ),
				)
			)
		);
	}

	public function test_prints_nothing_without_valid_id_or_banner(): void {
		$service = array(
			'id'       => 'ga',
			'template' => 'google-analytics',
			'enabled'  => true,
			'category' => 'analytics',
			'name'     => 'Google Analytics',
			'params'   => array( 'measurement_id' => 'UA-123' ),
		);

		$this->assertSame( '', $this->snippet_output( $service ) );

		$service['params']['measurement_id'] = 'G-ABC123';
		add_filter( 'graphek_cc_enabled', '__return_false' );
		$this->assertSame( '', $this->snippet_output( $service ) );
	}

	public function test_google_templates_do_not_claim_each_others_tags(): void {
		remove_all_filters( 'graphek_cc_service_templates' );
		$service  = static fn( string $id, string $category ): array => array_merge(
			Templates::get( $id ),
			array(
				'template' => $id,
				'enabled'  => true,
				'category' => $category,
			)
		);
		$settings = ( new Settings() )->sanitize( array( 'services' => array( $service( 'google-analytics', 'analytics' ) ) ) );
		$blocker  = new \Graphek\CookieConsent\Blocking\PageBlocker( Services::rules( $settings ) );

		// Only GA configured: a GTM container from the theme must not be released by GA consent.
		$this->assertStringNotContainsString( 'data-service', $blocker->process( '<script src="https://www.googletagmanager.com/gtm.js?id=GTM-ABC1234"></script>' ) );
		$this->assertStringContainsString( 'data-service="google-analytics"', $blocker->process( '<script async src="https://www.googletagmanager.com/gtag/js?id=G-ABC1234"></script>' ) );
		$this->assertStringContainsString( 'data-service="google-analytics"', $blocker->process( '<script async src="https://www.googletagmanager.com/gtag/js?id=GT-ABC1234"></script>' ) );

		$settings = ( new Settings() )->sanitize(
			array(
				'services' => array(
					$service( 'google-analytics', 'analytics' ),
					$service( 'google-tag-manager', 'marketing' ),
				),
			)
		);
		$blocker  = new \Graphek\CookieConsent\Blocking\PageBlocker( Services::rules( $settings ) );

		$this->assertStringContainsString( 'data-service="google-tag-manager"', $blocker->process( '<script src="https://www.googletagmanager.com/gtm.js?id=GTM-ABC1234"></script>' ) );
	}
}
