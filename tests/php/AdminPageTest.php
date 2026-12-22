<?php
/**
 * Tests for the admin page.
 *
 * @package Graphek\CookieConsent
 */

namespace Graphek\CookieConsent\Tests;

use Graphek\CookieConsent\Admin\AdminPage;
use Graphek\CookieConsent\Admin\DeactivationDialog;
use Graphek\CookieConsent\Settings\Settings;
use WP_UnitTestCase;

final class AdminPageTest extends WP_UnitTestCase {

	private const HANDLE = 'graphek-cookie-consent-admin';

	public function set_up(): void {
		parent::set_up();
		$GLOBALS['wp_scripts'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Fresh script registry per test.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function tear_down(): void {
		$GLOBALS['wp_scripts'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Reset script registry.
		parent::tear_down();
	}

	public function test_assets_load_only_on_the_plugin_page(): void {
		$page = new AdminPage();
		$page->add_page();

		$page->enqueue( 'index.php' );
		$this->assertFalse( wp_script_is( self::HANDLE, 'enqueued' ) );

		// The suffix depends on the admin menu globals, so resolve it like WordPress does.
		$page->enqueue( get_plugin_page_hookname( AdminPage::SLUG, 'options-general.php' ) );
		$this->assertTrue( wp_script_is( self::HANDLE, 'enqueued' ) );
		$this->assertStringContainsString(
			'"restPath":"\/graphek-cookie-consent\/v1\/settings"',
			(string) wp_scripts()->get_inline_script_data( self::HANDLE, 'before' )
		);
	}

	public function test_action_link_points_to_settings_page(): void {
		$links = ( new AdminPage() )->action_links( array( 'deactivate' => '<a>Deactivate</a>' ) );

		$this->assertStringContainsString( 'options-general.php?page=' . AdminPage::SLUG, $links[0] );
	}

	public function test_deactivation_dialog_is_printed_before_its_script_on_the_plugins_screen(): void {
		if ( is_multisite() ) {
			$this->markTestSkipped( 'The dialog is only for single sites.' );
		}

		$dialog = new DeactivationDialog( new Settings() );
		$handle = 'graphek-cookie-consent-deactivate';

		$dialog->enqueue( 'index.php' );
		$this->assertFalse( wp_script_is( $handle, 'enqueued' ) );
		$this->assertFalse( has_action( 'admin_footer', array( $dialog, 'render' ) ) );

		$dialog->enqueue( 'plugins.php' );
		$this->assertTrue( wp_script_is( $handle, 'enqueued' ) );
		$this->assertSame( 10, has_action( 'admin_footer', array( $dialog, 'render' ) ) );

		$html = get_echo( array( $dialog, 'render' ) );
		$this->assertStringContainsString( 'data-plugin="' . plugin_basename( GRAPHEK_CC_FILE ) . '"', $html );
		$this->assertStringNotContainsString( 'checked', $html );

		// Preselected as stored: confirming the dialog must not reset the setting.
		( new Settings() )->set_delete_data( true );
		$this->assertStringContainsString( "checked='checked'", get_echo( array( $dialog, 'render' ) ) );
	}

	public function test_deactivation_dialog_only_for_users_who_may_change_the_settings(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$dialog = new DeactivationDialog( new Settings() );
		$dialog->enqueue( 'plugins.php' );

		$this->assertFalse( wp_script_is( 'graphek-cookie-consent-deactivate', 'enqueued' ) );
		$this->assertFalse( has_action( 'admin_footer', array( $dialog, 'render' ) ) );
	}

	/**
	 * Sends the choice of the deactivation dialog and returns the stored setting.
	 *
	 * @param string $value  "1" or "0".
	 * @param string $action Nonce action.
	 */
	private function choose( string $value, string $action ): bool {
		$_GET = array(
			DeactivationDialog::PARAM => $value,
			'_wpnonce'                => wp_create_nonce( $action ),
		);
		DeactivationDialog::save_choice();
		$_GET = array();

		return ( new Settings() )->stored()['general']['delete_data'];
	}

	public function test_deactivation_dialog_stores_the_choice(): void {
		if ( is_multisite() ) {
			$this->markTestSkipped( 'The dialog is only for single sites.' );
		}

		$valid = 'deactivate-plugin_' . plugin_basename( GRAPHEK_CC_FILE );
		// Texts of a language that is not active right now must survive.
		update_option(
			Settings::OPTION,
			array(
				'general' => array( 'cookie_name' => 'custom' ),
				'texts'   => array( 'fr_FR' => array( 'consent_title' => 'Bonjour' ) ),
			)
		);

		$this->assertFalse( $this->choose( '1', 'other' ), 'Invalid nonce.' );
		$this->assertTrue( $this->choose( '1', $valid ) );

		$stored = get_option( Settings::OPTION );
		$this->assertSame( 'custom', $stored['general']['cookie_name'] );
		$this->assertSame( 'Bonjour', $stored['texts']['fr_FR']['consent_title'] );

		// Deactivated without the dialog: unchanged.
		DeactivationDialog::save_choice();
		$this->assertTrue( ( new Settings() )->stored()['general']['delete_data'] );
		$this->assertFalse( $this->choose( '0', $valid ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertFalse( $this->choose( '1', $valid ), 'Only who may change the settings.' );
	}
}
