<?php
/**
 * Tests for the operations used by WP-CLI and the abilities, the scanner and the schema.
 *
 * @package Graphek\CookieConsent
 */

namespace Graphek\CookieConsent\Tests;

use Graphek\CookieConsent\I18n\Texts;
use Graphek\CookieConsent\Management\Manager;
use Graphek\CookieConsent\Management\Scanner;
use Graphek\CookieConsent\Settings\Defaults;
use Graphek\CookieConsent\Settings\Schema;
use Graphek\CookieConsent\Settings\Settings;
use WP_Error;
use WP_UnitTestCase;

final class ManagementTest extends WP_UnitTestCase {

	private Settings $settings;

	private Manager $manager;

	public function set_up(): void {
		parent::set_up();
		delete_option( Settings::OPTION );
		Texts::reset();
		$this->settings = new Settings();
		$this->manager  = new Manager( $this->settings );
	}

	public function test_update_merges_objects_and_keeps_other_values(): void {
		$this->settings->save( array( 'general' => array( 'cookie_name' => 'kept' ) ) );

		$result = $this->manager->update( array( 'general' => array( 'respect_gpc' => true ) ) );

		$this->assertTrue( $result['settings']['general']['respect_gpc'] );
		$this->assertSame( 'kept', $result['settings']['general']['cookie_name'] );
		$this->assertSame( 1, $result['settings']['revision'] );
	}

	public function test_update_replaces_lists_and_can_bump_the_revision(): void {
		$categories = $this->settings->stored()['categories'];

		$result = $this->manager->update( array( 'categories' => array_slice( $categories, 0, 2 ) ), true );

		$this->assertSame( array( 'necessary', 'analytics' ), array_column( $result['settings']['categories'], 'id' ) );
		$this->assertSame( 2, $result['settings']['revision'] );
	}

	public function test_an_empty_object_changes_nothing(): void {
		$this->settings->save( array( 'general' => array( 'cookie_name' => 'kept' ) ) );
		$this->manager->add_service( 'google-analytics', array( 'params' => array( 'measurement_id' => 'G-ABC123DEF4' ) ) );

		$this->manager->update( array( 'general' => array() ) );
		$result = $this->manager->update_service( 'google-analytics', array( 'params' => array() ) );

		$this->assertSame( 'kept', $this->settings->stored()['general']['cookie_name'] );
		$this->assertSame( 'G-ABC123DEF4', $result['service']['params']['measurement_id'] );
	}

	public function test_previous_category_names_are_removed_with_an_empty_name(): void {
		$this->manager->update( array( 'general' => array( 'legacy_cookie' => array( 'categories' => array( 'marketing' => 'ads' ) ) ) ) );
		$this->assertSame( array( 'marketing' => 'ads' ), $this->settings->stored()['general']['legacy_cookie']['categories'] );

		$this->manager->update( array( 'general' => array( 'legacy_cookie' => array( 'categories' => array( 'marketing' => '' ) ) ) ) );
		$this->assertSame( array(), $this->settings->stored()['general']['legacy_cookie']['categories'] );
	}

	public function test_input_is_checked_and_sanitized_by_the_schema(): void {
		$this->manager->add_service( 'youtube' );

		$this->manager->update( array( 'general' => array( 'respect_gpc' => 'false' ) ) );
		$disabled = $this->manager->update_service( 'youtube', array( 'enabled' => 'false' ) );
		$invalid  = $this->manager->update( array( 'general' => array( 'consent_mode' => 'always' ) ) );

		$this->assertFalse( $this->settings->stored()['general']['respect_gpc'] );
		$this->assertFalse( $disabled['service']['enabled'] );
		$this->assertInstanceOf( WP_Error::class, $invalid );
	}

	public function test_set_changes_one_entry_of_a_list(): void {
		$this->manager->add_service( 'youtube' );
		$this->manager->add_service( 'vimeo' );

		$result = $this->manager->set( array( 'services', '0', 'enabled' ), false );

		$this->assertSame( array( 'youtube', 'vimeo' ), array_column( $result['settings']['services'], 'id' ) );
		$this->assertSame( array( false, true ), array_column( $result['settings']['services'], 'enabled' ) );
		$this->assertSame( 'Cookies', $this->manager->set( array( 'texts', 'en_US', 'consent_title' ), 'Cookies' )['settings']['texts']['en_US']['consent_title'] );
	}

	/**
	 * Paths that do not exist or values of the wrong type.
	 *
	 * @return array<string, array{0: array<int, string>, 1: mixed}>
	 */
	public static function invalid_paths(): array {
		return array(
			'unknown section'     => array( array( 'nope' ), 1 ),
			'revision'            => array( array( 'revision' ), 5 ),
			'missing list entry'  => array( array( 'services', '3', 'enabled' ), false ),
			'below a scalar'      => array( array( 'general', 'consent_mode', 'x' ), 'a' ),
			'boolean for a text'  => array( array( 'texts', 'en_US', 'consent_title' ), true ),
			'unknown general key' => array( array( 'general', 'nope' ), true ),
			'service ID as index' => array( array( 'services', 'youtube', 'enabled' ), false ),
			'index with suffix'   => array( array( 'services', '0abc', 'enabled' ), false ),
		);
	}

	/**
	 * Set rejects what it cannot store.
	 *
	 * @dataProvider invalid_paths
	 *
	 * @param array<int, string> $path  Path.
	 * @param mixed              $value Value.
	 */
	public function test_set_rejects_invalid_paths( array $path, $value ): void {
		$this->manager->add_service( 'youtube' );
		$before = $this->settings->stored();

		$this->assertInstanceOf( WP_Error::class, $this->manager->set( $path, $value ) );
		$this->assertSame( $before, $this->settings->stored() );
	}

	public function test_list_entries_are_merged_with_the_stored_entry_of_the_same_id(): void {
		$this->manager->add_service( 'youtube' );

		$result = $this->manager->update(
			array(
				'services' => array(
					array(
						'id'       => 'youtube',
						'category' => 'marketing',
					),
				),
			)
		);

		$this->assertTrue( $result['settings']['services'][0]['enabled'] );
		$this->assertSame( 'marketing', $result['settings']['services'][0]['category'] );
		$this->assertSame( 'YouTube', $result['settings']['services'][0]['name'] );
	}

	public function test_services_sent_as_a_list_are_checked(): void {
		$this->manager->add_service( 'google-analytics' );
		$service = $this->settings->stored()['services'][0];

		$invalid_params = $this->manager->update( array( 'services' => array( array( 'params' => array( 'measurement_id' => 'UA-1' ) ) + $service ) ) );
		$duplicate      = $this->manager->update( array( 'services' => array( $service, $service ) ) );
		$new_service    = $this->manager->update(
			array(
				'services' => array(
					$service,
					array(
						'id'       => 'chat',
						'category' => 'nope',
						'name'     => 'Chat',
					),
				),
			)
		);

		$this->assertSame( 'graphek_cc_invalid_params', $invalid_params->get_error_code() );
		$this->assertSame( 'graphek_cc_service_exists', $duplicate->get_error_code() );
		$this->assertSame( 'graphek_cc_unknown_category', $new_service->get_error_code() );
		$this->assertSame( array( $service ), $this->settings->stored()['services'] );
	}

	public function test_a_service_whose_category_was_deleted_can_still_be_changed(): void {
		$this->manager->add_service( 'youtube' );
		$this->manager->add_service( 'vimeo' );
		$this->manager->update( array( 'categories' => array_slice( $this->settings->stored()['categories'], 0, 3 ) ) );

		$disabled = $this->manager->update_service( 'youtube', array( 'enabled' => false ) );
		$as_read  = $this->manager->update( array( 'services' => $this->settings->stored()['services'] ) );

		$this->assertFalse( $disabled['service']['enabled'] );
		$this->assertIsArray( $as_read );
		$this->assertSame( 'graphek_cc_unknown_category', $this->manager->update_service( 'youtube', array( 'category' => 'external' ) )->get_error_code() );
	}

	public function test_a_service_without_name_can_still_be_changed(): void {
		$this->settings->save(
			array(
				'services' => array(
					array(
						'id'       => 'unnamed',
						'enabled'  => true,
						'category' => 'marketing',
					),
				),
			)
		);

		$this->assertFalse( $this->manager->set( array( 'services', '0', 'enabled' ), false )['settings']['services'][0]['enabled'] );
		$this->assertSame( 'graphek_cc_missing_name', $this->manager->update_service( 'unnamed', array( 'name' => ' ' ) )->get_error_code() );
	}

	public function test_categories_need_unique_ids(): void {
		$categories = $this->settings->stored()['categories'];
		$before     = $this->settings->stored();

		$missing   = $this->manager->update( array( 'categories' => array_merge( $categories, array( array( 'label' => array( 'en_US' => 'Chat' ) ) ) ) ) );
		$duplicate = $this->manager->update( array( 'categories' => array_merge( $categories, array( $categories[1] ) ) ) );

		$this->assertSame( 'graphek_cc_invalid_category', $missing->get_error_code() );
		$this->assertSame( 'graphek_cc_category_exists', $duplicate->get_error_code() );
		$this->assertSame( $before, $this->settings->stored() );
	}

	public function test_id_and_template_of_a_service_cannot_be_changed(): void {
		$this->manager->add_service( 'youtube' );

		$this->assertSame( 'graphek_cc_readonly_field', $this->manager->update_service( 'youtube', array( 'id' => 'yt' ) )->get_error_code() );
		$this->assertSame( 'graphek_cc_readonly_field', $this->manager->update_service( 'youtube', array( 'template' => 'vimeo' ) )->get_error_code() );
	}

	public function test_no_service_is_dropped_silently_at_the_limit(): void {
		$services = array();

		for ( $i = 0; $i < Settings::MAX_SERVICES; $i++ ) {
			$services[] = array(
				'id'       => 'service-' . $i,
				'enabled'  => true,
				'category' => 'marketing',
				'name'     => 'Service ' . $i,
			);
		}

		$this->settings->save( array( 'services' => $services ) );

		$result = $this->manager->add_service( 'youtube' );

		$this->assertSame( 'graphek_cc_too_many_services', $result->get_error_code() );
		$this->assertCount( Settings::MAX_SERVICES, $this->settings->stored()['services'] );
	}

	public function test_a_service_is_added_from_a_template_like_on_the_settings_page(): void {
		$result = $this->manager->add_service( 'google-analytics', array( 'params' => array( 'measurement_id' => 'G-ABC123DEF4' ) ) );

		$this->assertIsArray( $result );
		$this->assertSame( 'google-analytics', $result['service']['id'] );
		$this->assertSame( 'analytics', $result['service']['category'] );
		$this->assertTrue( $result['service']['enabled'] );
		$this->assertSame( array( 'measurement_id' => 'G-ABC123DEF4' ), $result['service']['params'] );
		$this->assertContains( 'www.google-analytics.com', $result['service']['hosts'] );
		// Texts stay empty, so the translated template text applies in every language.
		$this->assertSame( array(), $result['service']['description'] );
		$this->assertSame( array(), $result['warnings'] );
		$this->assertSame( 'google-analytics', $this->settings->stored()['services'][0]['id'] );
	}

	/**
	 * Invalid input the settings page would not accept.
	 *
	 * @return array<string, array{0: string, 1: array<string, mixed>, 2: string}>
	 */
	public static function invalid_services(): array {
		return array(
			'unknown template'  => array( 'nope', array(), 'graphek_cc_unknown_template' ),
			'invalid id'        => array( 'youtube', array( 'id' => '!!!' ), 'rest_invalid_pattern' ),
			'unknown category'  => array( 'youtube', array( 'category' => 'nope' ), 'graphek_cc_unknown_category' ),
			'invalid parameter' => array( 'google-analytics', array( 'params' => array( 'measurement_id' => 'UA-1' ) ), 'graphek_cc_invalid_params' ),
			'unknown parameter' => array( 'google-analytics', array( 'params' => array( 'nope' => 'x' ) ), 'graphek_cc_invalid_params' ),
			'custom, no name'   => array( '', array( 'id' => 'chat' ), 'graphek_cc_missing_name' ),
			'custom, params'    => array(
				'',
				array(
					'id'     => 'chat',
					'name'   => 'Chat',
					'params' => array( 'a' => 'b' ),
				),
				'graphek_cc_invalid_params',
			),
		);
	}

	/**
	 * Invalid input is rejected with an error instead of being dropped silently.
	 *
	 * @dataProvider invalid_services
	 *
	 * @param string               $template Template ID.
	 * @param array<string, mixed> $fields   Fields.
	 * @param string               $code     Expected error code.
	 */
	public function test_invalid_services_are_rejected( string $template, array $fields, string $code ): void {
		$result = $this->manager->add_service( $template, $fields );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( $code, $result->get_error_code() );
		$this->assertSame( array(), $this->settings->stored()['services'] );
	}

	public function test_a_service_id_must_be_unique(): void {
		$this->manager->add_service( 'youtube' );

		$result = $this->manager->add_service( 'youtube' );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'graphek_cc_service_exists', $result->get_error_code() );
	}

	public function test_a_custom_service_is_added(): void {
		$result = $this->manager->add_service(
			'',
			array(
				'id'       => 'chat',
				'name'     => 'Chat',
				'category' => 'marketing',
				'hosts'    => array( 'chat.example.com' ),
			)
		);

		$this->assertIsArray( $result );
		$this->assertSame( '', $result['service']['template'] );
		$this->assertSame( array( 'chat.example.com' ), $result['service']['hosts'] );
	}

	public function test_a_service_is_updated_and_removed(): void {
		$this->manager->add_service( 'matomo' );

		$result = $this->manager->update_service(
			'matomo',
			array(
				'enabled' => false,
				'params'  => array( 'site_id' => '3' ),
			)
		);

		$this->assertIsArray( $result );
		$this->assertFalse( $result['service']['enabled'] );
		$this->assertSame(
			array(
				'tracker_url' => '',
				'site_id'     => '3',
			),
			$result['service']['params']
		);

		$this->assertIsArray( $this->manager->remove_service( 'matomo' ) );
		$this->assertSame( array(), $this->settings->stored()['services'] );
		$this->assertSame( 'graphek_cc_unknown_service', $this->manager->remove_service( 'matomo' )->get_error_code() );
	}

	public function test_warnings_match_the_notices_of_the_settings_page(): void {
		// Stored before the check existed: the warning still reports it.
		$this->manager->add_service( 'google-analytics' );
		$services                = $this->settings->stored()['services'];
		$services[0]['category'] = 'necessary';
		$this->settings->save( array( 'services' => $services ) );
		$this->manager->add_service( 'matomo', array( 'params' => array( 'site_id' => '3' ) ) );
		$this->manager->add_service(
			'',
			array(
				'id'       => 'self',
				'name'     => 'Self',
				'category' => 'marketing',
				'hosts'    => array( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ),
			)
		);

		$codes = array_map(
			static fn( array $warning ): string => $warning['service'] . ':' . $warning['code'],
			$this->manager->get()['warnings']
		);

		$this->assertSame(
			array(
				'google-analytics:necessary_category',
				'google-analytics:missing_consent_signals',
				'matomo:incomplete_params',
				'self:host_covers_site',
			),
			$codes
		);
	}

	public function test_an_unknown_category_is_reported(): void {
		$this->manager->add_service( 'youtube' );
		$this->manager->update( array( 'categories' => array_slice( $this->settings->stored()['categories'], 0, 1 ) ) );

		$this->assertSame( array( 'unknown_category' ), array_column( $this->manager->get()['warnings'], 'code' ) );
	}

	public function test_templates_list_their_parameters(): void {
		$templates = array_column( $this->manager->templates(), null, 'id' );

		$this->assertSame( '^G-[A-Z0-9]{4,20}$', $templates['google-analytics']['params']->measurement_id['pattern'] );
		$this->assertSame( array( 'analytics_storage' ), $templates['google-analytics']['consent_signals'] );
	}

	public function test_the_scanner_lists_blocked_and_unblocked_items(): void {
		$html = '<script id="graphek-cookie-consent-js" src="/wp-content/plugins/x.js"></script>'
			. '<script type="text/plain" data-category="analytics" data-service="google-analytics" data-src="https://www.googletagmanager.com/gtag/js?id=G-1"></script>'
			. '<script src="https://www.googletagmanager.com/gtag/js?id=G-ABC"></script>'
			. '<script src="https://cdn.example.net/lib.js"></script>'
			. '<script src="/wp-includes/js/jquery.js"></script>'
			. '<script src="https://cdn.example.net/ok.js" data-graphek-cc-ignore></script>'
			. '<script>fbq("init", "1");</script>'
			. '<script>console.log(1);</script>'
			. '<iframe data-graphek-cc-embed data-category="external" data-service="youtube" data-graphek-cc-src="https://www.youtube-nocookie.com/embed/x"></iframe>'
			. '<iframe src="https://player.vimeo.com/video/1"></iframe>'
			. '<script type="rocketlazyloadscript" data-rocket-src="https://connect.facebook.net/en_US/fbevents.js"></script>'
			. '<script type="litespeed/javascript" data-src="https://cdn.example.net/delayed.js"></script>'
			. '<iframe data-lazy-src="https://www.youtube.com/embed/x" src="about:blank"></iframe>';

		$result = ( new Scanner() )->scan( $html );

		$this->assertTrue( $result['banner'] );
		$this->assertSame(
			array(
				array(
					'tag'      => 'script',
					'url'      => 'https://www.googletagmanager.com/gtag/js?id=G-1',
					'category' => 'analytics',
					'service'  => 'google-analytics',
				),
				array(
					'tag'      => 'iframe',
					'url'      => 'https://www.youtube-nocookie.com/embed/x',
					'category' => 'external',
					'service'  => 'youtube',
				),
			),
			$result['blocked']
		);
		$this->assertSame(
			array(
				array(
					'tag'      => 'script',
					'url'      => 'https://www.googletagmanager.com/gtag/js?id=G-ABC',
					'template' => 'google-analytics',
				),
				array(
					'tag' => 'script',
					'url' => 'https://cdn.example.net/lib.js',
				),
				array(
					'tag'      => 'script',
					'url'      => 'inline',
					'template' => 'meta-pixel',
				),
				array(
					'tag'      => 'iframe',
					'url'      => 'https://player.vimeo.com/video/1',
					'template' => 'vimeo',
				),
				array(
					'tag'      => 'script',
					'url'      => 'https://connect.facebook.net/en_US/fbevents.js',
					'template' => 'meta-pixel',
				),
				array(
					'tag' => 'script',
					'url' => 'https://cdn.example.net/delayed.js',
				),
				array(
					'tag'      => 'iframe',
					'url'      => 'https://www.youtube.com/embed/x',
					'template' => 'youtube',
				),
			),
			$result['unblocked']
		);
	}

	public function test_the_scanner_lists_necessary_services_separately(): void {
		$this->manager->add_service( 'cloudflare-turnstile' );
		$html = '<script src="https://challenges.cloudflare.com/turnstile/v0/api.js"></script>'
			. '<script src="https://js.hcaptcha.com/1/api.js"></script>';

		$result = ( new Scanner( $this->settings ) )->scan( $html );

		$this->assertSame( 'necessary', $result['necessary'][0]['category'] );
		$this->assertSame( 'cloudflare-turnstile', $result['necessary'][0]['service'] );
		$this->assertSame(
			array(
				array(
					'tag'      => 'script',
					'url'      => 'https://js.hcaptcha.com/1/api.js',
					'template' => 'hcaptcha',
				),
			),
			$result['unblocked']
		);
	}

	public function test_templates_fall_back_to_a_category_of_the_same_kind(): void {
		$categories = $this->settings->stored()['categories'];
		$this->assertTrue( $categories[0]['read_only'] );
		$this->assertFalse( $categories[1]['read_only'] );
		$categories[0]['id'] = 'essential';
		$this->manager->update( array( 'categories' => array( $categories[0], $categories[1] ) ) );

		$captcha  = $this->manager->add_service( 'cloudflare-turnstile' );
		$tracking = $this->manager->add_service( 'google-ads' );

		$this->assertSame( 'essential', $captcha['service']['category'] );
		$this->assertSame( $categories[1]['id'], $tracking['service']['category'] );
	}

	public function test_services_needing_consent_cannot_be_put_into_a_necessary_category(): void {
		$added   = $this->manager->add_service( 'google-analytics', array( 'category' => 'necessary' ) );
		$service = $this->manager->add_service( 'matomo' );
		$moved   = $this->manager->update_service( 'matomo', array( 'category' => 'necessary' ) );
		$set     = $this->manager->set( array( 'services', '0', 'category' ), 'necessary' );
		$captcha = $this->manager->add_service( 'hcaptcha', array( 'category' => 'necessary' ) );
		$custom  = $this->manager->add_service(
			'',
			array(
				'id'       => 'own-script',
				'name'     => 'Own script',
				'category' => 'necessary',
			)
		);

		$this->assertSame( 'graphek_cc_necessary_category', $added->get_error_code() );
		$this->assertIsArray( $service );
		$this->assertSame( 'graphek_cc_necessary_category', $moved->get_error_code() );
		$this->assertSame( 'graphek_cc_necessary_category', $set->get_error_code() );
		$this->assertSame( 'necessary', $captcha['service']['category'] );
		$this->assertSame( 'necessary', $custom['service']['category'] );
	}

	public function test_a_suggested_category_made_necessary_is_not_used(): void {
		$categories = $this->settings->stored()['categories'];
		$index      = array_search( 'analytics', array_column( $categories, 'id' ), true );

		$categories[ $index ]['read_only'] = true;
		$this->manager->update( array( 'categories' => $categories ) );

		$added = $this->manager->add_service( 'google-analytics' );

		$this->assertNotSame( 'analytics', $added['service']['category'] );
		$this->assertFalse( (bool) array_column( $categories, 'read_only', 'id' )[ $added['service']['category'] ] );
	}

	public function test_a_category_made_necessary_later_is_reported(): void {
		$this->manager->add_service( 'google-analytics' );
		$categories = $this->settings->stored()['categories'];
		$index      = array_search( 'analytics', array_column( $categories, 'id' ), true );

		$categories[ $index ]['read_only'] = true;
		$this->manager->update( array( 'categories' => $categories ) );

		$this->assertContains( 'necessary_category', array_column( $this->manager->get()['warnings'], 'code' ) );
	}

	public function test_a_new_entry_in_a_services_list_is_checked_too(): void {
		$result = $this->manager->update(
			array(
				'services' => array(
					array(
						'id'       => 'ga',
						'template' => 'google-analytics',
						'name'     => 'GA',
						'category' => 'necessary',
					),
				),
			)
		);

		$this->assertSame( 'graphek_cc_necessary_category', $result->get_error_code() );
	}

	public function test_a_stored_necessary_assignment_stays_changeable(): void {
		$this->manager->add_service( 'google-analytics' );
		$services                = $this->settings->stored()['services'];
		$services[0]['category'] = 'necessary';
		$this->settings->save( array( 'services' => $services ) );

		$renamed = $this->manager->update_service( 'google-analytics', array( 'name' => 'GA4' ) );

		$this->assertSame( 'GA4', $renamed['service']['name'] );
		$this->assertSame( 'necessary', $renamed['service']['category'] );
	}

	public function test_services_needing_consent_never_fall_back_to_a_necessary_category(): void {
		$categories = $this->settings->stored()['categories'];
		$this->manager->update( array( 'categories' => array( $categories[0] ) ) );

		$tracking = $this->manager->add_service( 'google-analytics' );
		$custom   = $this->manager->add_service(
			'',
			array(
				'id'   => 'chat',
				'name' => 'Chat',
			)
		);
		$captcha  = $this->manager->add_service( 'hcaptcha' );
		$chosen   = $this->manager->add_service(
			'',
			array(
				'id'       => 'own-captcha',
				'name'     => 'Own captcha',
				'category' => $categories[0]['id'],
			)
		);

		$this->assertSame( 'graphek_cc_no_optional_category', $tracking->get_error_code() );
		$this->assertSame( 'graphek_cc_no_optional_category', $custom->get_error_code() );
		$this->assertSame( $categories[0]['id'], $captcha['service']['category'] );
		$this->assertSame( $categories[0]['id'], $chosen['service']['category'] );
	}

	public function test_the_scanner_lists_necessary_iframes_and_inline_code(): void {
		$this->manager->add_service( 'cloudflare-turnstile' );
		$this->manager->add_service(
			'',
			array(
				'id'       => 'captcha',
				'name'     => 'Captcha',
				'category' => 'necessary',
				'inline'   => array( 'myCaptcha.init(' ),
			)
		);
		$html = '<iframe src="https://challenges.cloudflare.com/cdn-cgi/challenge-platform/x"></iframe>'
			. '<script>myCaptcha.init({});</script>';

		$result = ( new Scanner( $this->settings ) )->scan( $html );

		$this->assertSame( array( 'iframe', 'script' ), array_column( $result['necessary'], 'tag' ) );
		$this->assertSame( array( 'cloudflare-turnstile', 'captcha' ), array_column( $result['necessary'], 'service' ) );
		$this->assertSame( array(), $result['unblocked'] );
	}

	public function test_disabled_necessary_services_stay_unblocked(): void {
		$this->manager->add_service( 'cloudflare-turnstile', array( 'enabled' => false ) );
		$html = '<script src="https://challenges.cloudflare.com/turnstile/v0/api.js"></script>';

		$result = ( new Scanner( $this->settings ) )->scan( $html );

		$this->assertSame( array(), $result['necessary'] );
		$this->assertSame( 'cloudflare-turnstile', $result['unblocked'][0]['template'] );
	}

	public function test_the_scanner_without_settings_has_no_necessary_list_entries(): void {
		$result = ( new Scanner() )->scan( '<script src="https://challenges.cloudflare.com/turnstile/v0/api.js"></script>' );

		$this->assertSame( array(), $result['necessary'] );
		$this->assertSame( 'cloudflare-turnstile', $result['unblocked'][0]['template'] );
	}

	public function test_the_scanner_finds_ways_to_reopen_the_settings(): void {
		$scanner = new Scanner();

		$this->assertFalse( $scanner->scan( '<footer><a href="/privacy/">Privacy</a></footer>' )['settings_link'] );

		// The selectors of src/frontend/index.js.
		foreach ( array(
			'<button type="button" class="graphek-cc-settings-link" data-cc="show-preferencesModal">Cookie settings</button>',
			'<a href="#" data-cc="show-preferencesModal">Cookies</a>',
			'<a href="/#cookie&#45;settings">Cookies</a>',
			'<li class="menu-item"><a href="https://example.org/#cookie-settings">Cookies</a></li>',
			'<a href="#cookie-settings">Cookies</a>',
			'<div class="elementor-widget cookie_settings"><a class="elementor-button" href="#">Cookies</a></div>',
			'<span class="footer-link graphek-cc-settings-link">Cookies</span>',
			// Links left over from CCM19.
			'<a href="#CCM.openWidget">Cookie-Einstellungen</a>',
			'<a href="https://example.org/#ccm19-cookie-einstellungen">Cookie-Einstellungen</a>',
		) as $html ) {
			$this->assertTrue( $scanner->scan( $html )['settings_link'], $html );
		}

		// Not a link: an anchor elsewhere, or a similar class name.
		$this->assertFalse( $scanner->scan( '<div id="cookie-settings"></div><a href="#cookie-settings-old">x</a><a class="cookie_settings_x">y</a><a href="#CCM.openWidget-x">z</a>' )['settings_link'] );
	}

	public function test_the_scanner_lists_other_external_resources_once(): void {
		$html = '<link rel="stylesheet" href="https://fonts.googleapis.com/css?family=Roboto&amp;display=swap">'
			. '<link rel="preconnect" href="https://fonts.gstatic.com">'
			. '<link rel="preload" as="font" href="https://cdn.example.net/a.woff2">'
			. '<link rel="stylesheet" href="/wp-content/themes/x/style.css">'
			. '<link rel="stylesheet" href="https://cdn.example.net/ignored.css" data-graphek-cc-ignore>'
			. '<img src="https://images.example.net/a.jpg" srcset="https://images.example.net/a.jpg 1x, https://images.example.net/a@2x.jpg 2x">'
			. '<img data-src="https://lazy.example.net/b.jpg" src="data:image/gif;base64,R0lGOD">'
			. '<video poster="https://media.example.net/p.jpg"><source src="https://media.example.net/v.mp4"></video>'
			. '<style>@import "https://cdn.example.net/x.css"; .a{background:url(\'https://images.example.net/bg.png\')} .b{background:url(/local.png)}</style>'
			. '<div style="background-image:url(https://images.example.net/hero.jpg)"></div>'
			. '<img src="https://images.example.net/a.jpg">';

		$result = ( new Scanner() )->scan( $html );
		$kinds  = array_column( $result['resources'], 'tag', 'url' );

		$this->assertSame(
			array(
				'https://fonts.googleapis.com/css?family=Roboto&display=swap' => 'font',
				'https://fonts.gstatic.com'           => 'font',
				'https://cdn.example.net/a.woff2'     => 'font',
				'https://images.example.net/a.jpg'    => 'image',
				'https://images.example.net/a@2x.jpg' => 'image',
				'https://lazy.example.net/b.jpg'      => 'image',
				'https://media.example.net/p.jpg'     => 'image',
				'https://media.example.net/v.mp4'     => 'media',
				'https://cdn.example.net/x.css'       => 'stylesheet',
				'https://images.example.net/bg.png'   => 'image',
				'https://images.example.net/hero.jpg' => 'image',
			),
			$kinds
		);
		$this->assertCount( count( $kinds ), $result['resources'] );
		$this->assertSame( array(), $result['unblocked'] );
	}

	public function test_the_scanner_names_services_for_stylesheets(): void {
		$html = '<link rel="stylesheet" href="https://fonts.googleapis.com/css?family=Roboto&amp;display=swap">'
			. '<link rel="preconnect" href="https://fonts.gstatic.com">'
			. '<link rel="stylesheet" href="https://cdn.example.net/a.css">'
			. '<link rel="stylesheet" data-graphek-cc-url="https://use.typekit.net/abc.css" data-category="external" data-service="adobe-fonts">'
			. '<style data-graphek-cc-imports="[{&quot;url&quot;:&quot;https://cdn.example.net/x.css&quot;,&quot;category&quot;:&quot;external&quot;,&quot;service&quot;:&quot;x&quot;}]">@import "data:text/css,graphek-cc-import-0";</style>';

		$result = ( new Scanner() )->scan( $html );

		$this->assertSame(
			array(
				array(
					'tag'      => 'font',
					'url'      => 'https://fonts.googleapis.com/css?family=Roboto&display=swap',
					'template' => 'google-fonts',
				),
				array(
					'tag' => 'font',
					'url' => 'https://fonts.gstatic.com',
				),
				array(
					'tag' => 'stylesheet',
					'url' => 'https://cdn.example.net/a.css',
				),
			),
			$result['resources']
		);
		$this->assertSame(
			array(
				array(
					'tag'      => 'font',
					'url'      => 'https://use.typekit.net/abc.css',
					'category' => 'external',
					'service'  => 'adobe-fonts',
				),
				array(
					'tag'      => 'stylesheet',
					'url'      => 'https://cdn.example.net/x.css',
					'category' => 'external',
					'service'  => 'x',
				),
			),
			$result['blocked']
		);
	}

	public function test_the_scanner_names_services_for_imports(): void {
		if ( ! method_exists( \WP_HTML_Tag_Processor::class, 'set_modifiable_text' ) ) {
			$this->markTestSkipped( 'Needs WordPress 6.7.' );
		}

		$url    = 'https://fonts.googleapis.com/css2?family=Roboto:wght@400;700&display=swap';
		$result = ( new Scanner() )->scan( '<style>@import url("' . $url . '");</style><style>@import \'' . $url . '\' screen;.a{color:red}</style>' );

		$this->assertSame(
			array(
				array(
					'tag'      => 'font',
					'url'      => $url,
					'template' => 'google-fonts',
				),
			),
			$result['resources']
		);
	}

	public function test_stylesheets_of_necessary_services_are_listed_as_necessary(): void {
		$settings = new Settings();
		$settings->save(
			array(
				'services' => array(
					array(
						'id'       => 'fonts',
						'enabled'  => true,
						'category' => 'necessary',
						'name'     => 'Fonts',
						'hosts'    => array( 'fonts.googleapis.com' ),
					),
				),
			)
		);

		$link   = '<link rel="stylesheet" href="https://fonts.googleapis.com/css?family=Roboto">';
		$result = ( new Scanner( $settings ) )->scan( $link . $link );

		$this->assertSame(
			array(
				array(
					'tag'      => 'font',
					'url'      => 'https://fonts.googleapis.com/css?family=Roboto',
					'category' => 'necessary',
					'service'  => 'fonts',
				),
			),
			$result['necessary']
		);
		$this->assertSame( array(), $result['resources'] );
	}

	public function test_the_scanner_classifies_preloads_srcset_and_css_urls(): void {
		$html = '<link rel="prefetch" href="https://a.example.net/next.html">'
			. '<link rel="preload" as="style" href="https://a.example.net/p.css">'
			. '<link rel="modulepreload" href="https://a.example.net/m.js">'
			. '<link rel="apple-touch-icon-precomposed" href="https://a.example.net/touch.png">'
			. '<img srcset="https://res.example.net/w_100,h_100/a.jpg 100w, https://res.example.net/w_200,h_200/a.jpg 200w,https://res.example.net/c.jpg">'
			. '<style>@font-face{src:url(https://fonts.example.net/x.woff2) format("woff2")} .x{background:url(https://res.example.net/d.webp)} .y{mask:url(https://res.example.net/e)} @import url("https://a.example.net/theme-styles");</style>';

		$kinds = array_column( ( new Scanner() )->scan( $html )['resources'], 'tag', 'url' );

		$this->assertSame(
			array(
				'https://a.example.net/next.html'    => 'other',
				'https://a.example.net/p.css'        => 'stylesheet',
				'https://a.example.net/m.js'         => 'other',
				'https://a.example.net/touch.png'    => 'image',
				'https://res.example.net/w_100,h_100/a.jpg' => 'image',
				'https://res.example.net/w_200,h_200/a.jpg' => 'image',
				'https://res.example.net/c.jpg'      => 'image',
				'https://fonts.example.net/x.woff2'  => 'font',
				'https://res.example.net/d.webp'     => 'image',
				'https://res.example.net/e'          => 'other',
				'https://a.example.net/theme-styles' => 'stylesheet',
			),
			$kinds
		);
	}

	public function test_on_a_www_site_the_bare_domain_and_its_subdomains_are_own(): void {
		// Not update_option(): a WP_HOME constant, as in wp-env, overrides the stored value.
		add_filter( 'pre_option_home', static fn(): string => 'https://www.example.org' );
		$host = static fn( string $url ): string => wp_parse_url( $url, PHP_URL_HOST );

		$result = ( new Scanner() )->scan(
			'<script src="https://example.org/a.js"></script><img src="https://cdn.example.org/b.jpg"><img src="https://example.net/c.jpg"><img src="https://notexample.org/d.jpg">'
		);

		$this->assertSame( array(), $result['unblocked'] );
		$this->assertSame( array( 'example.net', 'notexample.org' ), array_map( $host, array_column( $result['resources'], 'url' ) ) );
	}

	public function test_new_templates_match_their_hosts(): void {
		$template = static fn( string $tag, string $url ): string => ( new Scanner() )->scan( sprintf( '<%1$s src="%2$s"></%1$s>', $tag, $url ) )['unblocked'][0]['template'] ?? '';

		$this->assertSame( 'hubspot', $template( 'script', 'https://js-eu1.hs-scripts.com/401264.js' ) );
		$this->assertSame( 'spotify', $template( 'script', 'https://open.spotify.com/embed/iframe-api/v1' ) );
		$this->assertSame( 'spotify', $template( 'iframe', 'https://open.spotify.com/embed/track/abc' ) );
		$this->assertSame( 'soundcloud', $template( 'script', 'https://w.soundcloud.com/player/api.js' ) );
		$this->assertSame( 'typeform', $template( 'iframe', 'https://form.typeform.com/to/abc123' ) );
		$this->assertSame( 'linkedin-insight', $template( 'script', 'https://snap.licdn.com/li.lms-analytics/insight.min.js' ) );
		$this->assertSame( '', $template( 'iframe', 'https://open.spotify.com/intl-de/track/abc' ) );
	}

	public function test_the_scanner_only_loads_pages_of_this_site(): void {
		$result = ( new Scanner() )->scan_url( 'https://example.net/' );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'graphek_cc_foreign_url', $result->get_error_code() );
	}

	public function test_the_scanner_does_not_follow_redirects_to_other_hosts(): void {
		$requests = array();

		add_filter(
			'pre_http_request',
			static function ( $response, array $args, string $url ) use ( &$requests ) {
				$requests[] = $url;

				return array(
					'headers'  => array( 'location' => str_contains( $url, '/moved/' ) ? 'https://example.net/' : home_url( '/moved/' ) ),
					'body'     => '',
					'response' => array(
						'code'    => 302,
						'message' => 'Found',
					),
					'cookies'  => array(),
				);
			},
			10,
			3
		);

		$result = ( new Scanner() )->scan_url( '/' );

		$this->assertSame( 'graphek_cc_foreign_url', $result->get_error_code() );
		$this->assertSame( array( home_url( '/' ), home_url( '/moved/' ) ), $requests );
	}

	public function test_the_scanner_rejects_other_ports(): void {
		$url = (string) preg_replace( '#^(https?://[^/]+)#', '$1:6379', home_url( '/' ) );

		$this->assertSame( 'graphek_cc_foreign_url', ( new Scanner() )->scan_url( $url )->get_error_code() );
	}

	public function test_default_and_saved_settings_match_the_schema(): void {
		$this->assertTrue( rest_validate_value_from_schema( Defaults::get(), Schema::settings(), 'settings' ) );

		$this->manager->add_service( 'google-analytics', array( 'params' => array( 'measurement_id' => 'G-ABC123DEF4' ) ) );
		$this->manager->update( array( 'texts' => array( 'en_US' => array( 'consent_title' => 'Cookies' ) ) ) );

		$this->assertTrue( rest_validate_value_from_schema( $this->settings->stored(), Schema::settings(), 'settings' ) );
	}
}
