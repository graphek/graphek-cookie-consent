<?php
/**
 * Dialog on the plugins screen before the plugin is deactivated.
 *
 * @package Graphek\CookieConsent
 */

namespace Graphek\CookieConsent\Admin;

use Graphek\CookieConsent\Assets;
use Graphek\CookieConsent\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Asks whether deleting the plugin later also deletes its data.
 *
 * WordPress only deletes inactive plugins, whose code does not run anymore, so deactivating is
 * the last moment to ask. The choice is stored as the setting delete_data, which uninstall.php
 * reads. Not on multisite: there the network deletes the plugin for all sites, and each site
 * has the setting on its settings page.
 */
final class DeactivationDialog {

	/**
	 * Parameter the dialog adds to the deactivation link: "1" or "0".
	 */
	public const PARAM = 'graphek_cc_delete_data';

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Settings repository.
	 */
	public function __construct( private readonly Settings $settings ) {}

	/**
	 * Registers hooks.
	 */
	public function register(): void {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Whether the current user is asked: only who may change the settings.
	 */
	private static function is_available(): bool {
		return ! is_multisite() && current_user_can( 'manage_options' );
	}

	/**
	 * Enqueues script and dialog on the plugins screen.
	 *
	 * @param string $hook_suffix Current admin page.
	 */
	public function enqueue( string $hook_suffix ): void {
		if ( 'plugins.php' !== $hook_suffix || ! self::is_available() ) {
			return;
		}

		if ( Assets::enqueue( 'deactivate', 'graphek-cookie-consent-deactivate', array( 'in_footer' => true ) ) ) {
			// Before the footer scripts; admin_footer-plugins.php would come after them.
			add_action( 'admin_footer', array( $this, 'render' ) );
		}
	}

	/**
	 * Prints the dialog; closed until the script opens it.
	 */
	public function render(): void {
		?>
		<dialog id="graphek-cc-deactivate" class="graphek-cc-deactivate" aria-labelledby="graphek-cc-deactivate-title" aria-describedby="graphek-cc-deactivate-warning" data-plugin="<?php echo esc_attr( plugin_basename( GRAPHEK_CC_FILE ) ); ?>" data-param="<?php echo esc_attr( self::PARAM ); ?>">
			<form method="dialog">
				<h1 id="graphek-cc-deactivate-title"><?php esc_html_e( 'Deactivate Graphek Cookie Consent?', 'graphek-cookie-consent' ); ?></h1>
				<p id="graphek-cc-deactivate-warning"><?php esc_html_e( 'The banner disappears, and scripts, videos and maps load without consent. Deactivating does not delete any data.', 'graphek-cookie-consent' ); ?></p>
				<p>
					<label>
						<input type="checkbox" aria-describedby="graphek-cc-deactivate-help" <?php checked( $this->settings->stored()['general']['delete_data'] ); ?>>
						<?php esc_html_e( 'When I delete the plugin, delete all its data as well', 'graphek-cookie-consent' ); ?>
					</label>
				</p>
				<p id="graphek-cc-deactivate-help" class="graphek-cc-deactivate__help"><?php esc_html_e( 'This includes the settings and the consent log, your proof of consent. Otherwise both stay in the database and are there again if you reinstall the plugin. Without the plugin, old consents are no longer deleted automatically.', 'graphek-cookie-consent' ); ?></p>
				<div class="graphek-cc-deactivate__buttons">
					<button class="button" value="cancel" autofocus><?php esc_html_e( 'Cancel', 'graphek-cookie-consent' ); ?></button>
					<button class="button button-primary" value="deactivate"><?php esc_html_e( 'Deactivate', 'graphek-cookie-consent' ); ?></button>
				</div>
			</form>
		</dialog>
		<?php
	}

	/**
	 * Stores the choice sent along with the deactivation link (deactivation hook). Without
	 * one, e.g. for bulk actions and WP-CLI, the setting stays as it is.
	 */
	public static function save_choice(): void {
		if ( ! isset( $_GET[ self::PARAM ], $_GET['_wpnonce'] ) || ! self::is_available() ) {
			return;
		}

		// WordPress checked the link already; checked again because the hook can also run elsewhere.
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'deactivate-plugin_' . plugin_basename( GRAPHEK_CC_FILE ) ) ) {
			return;
		}

		( new Settings() )->set_delete_data( '1' === sanitize_text_field( wp_unslash( $_GET[ self::PARAM ] ) ) );
	}
}
