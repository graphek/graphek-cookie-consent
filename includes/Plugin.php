<?php
/**
 * Plugin bootstrap.
 *
 * @package Graphek\CookieConsent
 */

namespace Graphek\CookieConsent;

use Graphek\CookieConsent\Admin\AdminPage;
use Graphek\CookieConsent\Admin\DeactivationDialog;
use Graphek\CookieConsent\Blocking\OutputBuffer;
use Graphek\CookieConsent\ConsentLog\ConsentLogController;
use Graphek\CookieConsent\ConsentLog\Exporter;
use Graphek\CookieConsent\ConsentLog\Maintenance;
use Graphek\CookieConsent\ConsentLog\RateLimiter;
use Graphek\CookieConsent\ConsentLog\Store;
use Graphek\CookieConsent\ConsentLog\Validator;
use Graphek\CookieConsent\Cli\Command;
use Graphek\CookieConsent\Frontend\ConfigBuilder;
use Graphek\CookieConsent\Frontend\ConsentMode;
use Graphek\CookieConsent\Frontend\CookieList;
use Graphek\CookieConsent\Frontend\Frontend;
use Graphek\CookieConsent\Frontend\LegacyCookie;
use Graphek\CookieConsent\Frontend\Optimizers;
use Graphek\CookieConsent\Frontend\SettingsLink;
use Graphek\CookieConsent\I18n\Languages;
use Graphek\CookieConsent\I18n\Texts;
use Graphek\CookieConsent\Management\Abilities;
use Graphek\CookieConsent\Management\Manager;
use Graphek\CookieConsent\Management\Scanner;
use Graphek\CookieConsent\Services\Snippets;
use Graphek\CookieConsent\Rest\ScanController;
use Graphek\CookieConsent\Rest\SettingsController;
use Graphek\CookieConsent\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Wires the plugin components together.
 */
final class Plugin {

	/**
	 * Registers all hooks.
	 */
	public function register(): void {
		$settings = new Settings();
		$store    = new Store();

		// German translations ship with the plugin, so the default banner texts are German on
		// German sites before (and besides) language packs from translate.wordpress.org.
		add_filter( 'lang_dir_for_domain', array( Texts::class, 'lang_dir' ), 10, 3 );

		// Languages and default texts are cached per request; another site has its own.
		add_action( 'switch_blog', array( Languages::class, 'reset' ) );
		add_action( 'switch_blog', array( Texts::class, 'reset' ) );

		// Cron runs outside the admin, so the purge is registered on every request.
		( new Maintenance( $settings, $store ) )->register();

		// Shortcodes are also rendered in REST requests (e.g. block editor previews).
		$settings_link = new SettingsLink( $settings );
		$settings_link->register();
		( new CookieList( $settings, new ConfigBuilder(), $settings_link ) )->register();

		// Abilities run in REST and MCP requests and WP-CLI outside the admin as well.
		$manager = new Manager( $settings );
		$scanner = new Scanner( $settings );

		add_action(
			'rest_api_init',
			static function () use ( $settings, $store, $scanner ): void {
				( new SettingsController( $settings ) )->register_routes();
				( new ScanController( $settings, $scanner ) )->register_routes();
				( new ConsentLogController( $settings, $store, new Validator(), new RateLimiter() ) )->register_routes();
			}
		);

		( new Abilities( $manager, $scanner ) )->register();

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			Command::register( $manager, $scanner );
		}

		if ( is_admin() ) {
			( new AdminPage() )->register();
			( new DeactivationDialog( $settings ) )->register();
			( new Exporter( $store ) )->register();
			return;
		}

		$output_buffer = new OutputBuffer( $settings );

		( new Frontend( $settings, new ConfigBuilder(), $output_buffer ) )->register();
		( new Optimizers() )->register();
		( new LegacyCookie( $settings ) )->register();
		( new ConsentMode( $settings ) )->register();
		( new Snippets( $settings ) )->register();
		$output_buffer->register();
	}
}
