<?php
/**
 * Plugin Name:       Graphek Cookie Consent
 * Description:       Lightweight, developer-friendly cookie consent banner based on orestbida/cookieconsent.
 * Version:           0.1.6
 * Requires at least: 6.6
 * Requires PHP:      8.1
 * Author:            Graphek
 * Author URI:        https://graphek.de/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       graphek-cookie-consent
 * Domain Path:       /languages
 *
 * @package Graphek\CookieConsent
 */

defined( 'ABSPATH' ) || exit;

define( 'GRAPHEK_CC_VERSION', '0.1.6' );
define( 'GRAPHEK_CC_FILE', __FILE__ );
define( 'GRAPHEK_CC_DIR', plugin_dir_path( __FILE__ ) );
define( 'GRAPHEK_CC_URL', plugin_dir_url( __FILE__ ) );

spl_autoload_register(
	static function ( string $class_name ): void {
		$prefix = 'Graphek\\CookieConsent\\';

		if ( ! str_starts_with( $class_name, $prefix ) ) {
			return;
		}

		$relative = substr( $class_name, strlen( $prefix ) );
		$file     = GRAPHEK_CC_DIR . 'includes/' . str_replace( '\\', '/', $relative ) . '.php';

		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);

register_activation_hook(
	__FILE__,
	static function (): void {
		Graphek\CookieConsent\ConsentLog\Store::install();
		Graphek\CookieConsent\ConsentLog\Maintenance::schedule();
	}
);

register_deactivation_hook(
	__FILE__,
	static function ( bool $network_wide ): void {
		Graphek\CookieConsent\Admin\DeactivationDialog::save_choice();

		if ( ! $network_wide || ! is_multisite() ) {
			Graphek\CookieConsent\ConsentLog\Maintenance::unschedule();
			return;
		}

		foreach ( get_sites(
			array(
				'fields' => 'ids',
				'number' => 0,
			)
		) as $site_id ) {
			switch_to_blog( $site_id );
			Graphek\CookieConsent\ConsentLog\Maintenance::unschedule();
			restore_current_blog();
		}
	}
);

add_action(
	'plugins_loaded',
	static function (): void {
		( new Graphek\CookieConsent\Plugin() )->register();
	}
);
