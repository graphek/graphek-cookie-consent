<?php
/**
 * Tests for the abilities (Abilities API, WordPress 6.9+).
 *
 * @package Graphek\CookieConsent
 */

namespace Graphek\CookieConsent\Tests;

use Graphek\CookieConsent\I18n\Texts;
use Graphek\CookieConsent\Settings\Settings;
use WP_Error;
use WP_UnitTestCase;

final class AbilitiesTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();

		if ( ! function_exists( 'wp_get_ability' ) ) {
			$this->markTestSkipped( 'The Abilities API needs WordPress 6.9.' );
		}

		delete_option( Settings::OPTION );
		Texts::reset();
	}

	public function test_all_abilities_are_registered_in_the_category(): void {
		$names = array_map(
			static fn( $ability ): string => $ability->get_name(),
			wp_get_abilities()
		);

		foreach ( array( 'get-guide', 'get-settings', 'get-settings-schema', 'update-settings', 'list-templates', 'add-service', 'update-service', 'remove-service', 'scan-page' ) as $name ) {
			$this->assertContains( 'graphek-cookie-consent/' . $name, $names );
			$this->assertSame( 'graphek-cookie-consent', wp_get_ability( 'graphek-cookie-consent/' . $name )->get_category() );
		}
	}

	public function test_only_administrators_may_run_them(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$result = wp_get_ability( 'graphek-cookie-consent/get-settings' )->execute();

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( array(), ( new Settings() )->stored()['services'] );
	}

	public function test_an_administrator_adds_a_service(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$result = wp_get_ability( 'graphek-cookie-consent/add-service' )->execute(
			array(
				'template' => 'google-analytics',
				'service'  => array( 'params' => array( 'measurement_id' => 'G-ABC123DEF4' ) ),
			)
		);

		$this->assertIsArray( $result );
		$this->assertSame( 'google-analytics', $result['service']['id'] );
		$this->assertSame( 'google-analytics', ( new Settings() )->stored()['services'][0]['id'] );
	}

	public function test_input_is_validated_against_the_schema(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$before = ( new Settings() )->stored();

		$unknown_template = wp_get_ability( 'graphek-cookie-consent/add-service' )->execute( array( 'template' => 'nope' ) );
		$invalid_mode     = wp_get_ability( 'graphek-cookie-consent/update-settings' )->execute(
			array( 'settings' => array( 'general' => array( 'consent_mode' => 'always' ) ) )
		);

		$this->assertInstanceOf( WP_Error::class, $unknown_template );
		$this->assertInstanceOf( WP_Error::class, $invalid_mode );
		$this->assertSame( $before, ( new Settings() )->stored() );
	}

	public function test_boolean_strings_are_read_as_booleans(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		( new Settings() )->save( array( 'general' => array( 'respect_gpc' => true ) ) );

		$result = wp_get_ability( 'graphek-cookie-consent/update-settings' )->execute(
			array(
				'settings'      => array( 'general' => array( 'respect_gpc' => 'false' ) ),
				'bump_revision' => 'false',
			)
		);

		$this->assertFalse( $result['settings']['general']['respect_gpc'] );
		$this->assertSame( 1, $result['settings']['revision'] );
	}

	public function test_editors_cannot_change_settings(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$result = wp_get_ability( 'graphek-cookie-consent/add-service' )->execute( array( 'template' => 'youtube' ) );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( array(), ( new Settings() )->stored()['services'] );
	}

	public function test_abilities_without_parameters_accept_an_empty_object(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$guide = wp_get_ability( 'graphek-cookie-consent/get-guide' )->execute( array() );

		$this->assertIsArray( $guide );
		$this->assertStringContainsString( 'graphek-cookie-consent/add-service', $guide['markdown'] );
	}
}
