<?php
/**
 * Admin settings page.
 *
 * @package Graphek\CookieConsent
 */

namespace Graphek\CookieConsent\Admin;

use Graphek\CookieConsent\Assets;
use Graphek\CookieConsent\ConsentLog\Exporter;
use Graphek\CookieConsent\I18n\Languages;
use Graphek\CookieConsent\I18n\Texts;
use Graphek\CookieConsent\Rest\SettingsController;
use Graphek\CookieConsent\Services\Snippets;
use Graphek\CookieConsent\Services\Templates;
use Graphek\CookieConsent\Settings\Defaults;
use Graphek\CookieConsent\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the settings page and mounts the React app.
 */
final class AdminPage {

	public const SLUG = 'graphek-cookie-consent';

	private const HANDLE = 'graphek-cookie-consent-admin';

	/**
	 * Hook suffix of the page.
	 *
	 * @var string
	 */
	private string $hook_suffix = '';

	/**
	 * Registers hooks.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_page' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( GRAPHEK_CC_FILE ), array( $this, 'action_links' ) );
	}

	/**
	 * Adds the page below "Settings".
	 */
	public function add_page(): void {
		$hook = add_options_page(
			__( 'Cookie Consent', 'graphek-cookie-consent' ),
			__( 'Cookie Consent', 'graphek-cookie-consent' ),
			'manage_options',
			self::SLUG,
			array( $this, 'render' )
		);

		$this->hook_suffix = is_string( $hook ) ? $hook : '';
	}

	/**
	 * Renders the mount point.
	 */
	public function render(): void {
		echo '<div class="wrap"><div id="graphek-cc-admin"></div></div>';
	}

	/**
	 * Enqueues the admin app on the plugin page only.
	 *
	 * @param string $hook_suffix Current admin page.
	 */
	public function enqueue( string $hook_suffix ): void {
		if ( '' === $this->hook_suffix || $hook_suffix !== $this->hook_suffix ) {
			return;
		}

		if ( ! Assets::enqueue( 'admin', self::HANDLE, array( 'in_footer' => true ) ) ) {
			return;
		}

		wp_set_script_translations( self::HANDLE, 'graphek-cookie-consent' );

		$data = array(
			'restPath'     => '/' . SettingsController::NAMESPACE . '/settings',
			'logPath'      => '/' . SettingsController::NAMESPACE . '/consent-log',
			'scanPath'     => '/' . SettingsController::NAMESPACE . '/scan',
			'preview'      => self::preview_assets(),
			'exportUrl'    => Exporter::url(),
			'languages'    => self::languages(),
			'language'     => Languages::admin_current() ?? Languages::first(),
			'defaults'     => Defaults::get(),
			'templates'    => Templates::all(),
			// Code the templates add, shown read-only in the service card.
			'templateCode' => self::template_code(),
			'siteHost'     => (string) wp_parse_url( home_url(), PHP_URL_HOST ),
			'options'      => array(
				'consentLayouts'       => Defaults::CONSENT_LAYOUTS,
				'consentPositions'     => Defaults::CONSENT_POSITIONS,
				'barPositions'         => Defaults::BAR_POSITIONS,
				'preferencesLayouts'   => Defaults::PREFERENCES_LAYOUTS,
				'preferencesPositions' => Defaults::PREFERENCES_POSITIONS,
				'consentSignals'       => Defaults::CONSENT_SIGNALS,
				'necessarySignals'     => Defaults::NECESSARY_SIGNALS,
				'googleTags'           => Templates::GOOGLE_TAGS,
				'canEditCode'          => Settings::can_edit_code(),
				'maxCodeLength'        => Settings::MAX_CODE_LENGTH,
				'radii'                => Defaults::RADII,
			),
		);

		wp_add_inline_script(
			self::HANDLE,
			'window.graphekCookieConsentAdmin = ' . wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP ) . ';',
			'before'
		);
	}

	/**
	 * Code each template adds, with placeholders for its parameters (Snippets::preview()).
	 *
	 * @return array<string, string>
	 */
	private static function template_code(): array {
		$ids = array_keys( Templates::all() );

		return array_filter( array_combine( $ids, array_map( array( Snippets::class, 'preview' ), $ids ) ) );
	}

	/**
	 * Site languages with their default texts, for the language switch of the texts.
	 *
	 * @return array<int, array{locale: string, label: string, defaults: array<string, mixed>}>
	 */
	private static function languages(): array {
		$languages = array();

		foreach ( Languages::all() as $locale => $label ) {
			$languages[] = array(
				'locale'   => $locale,
				'label'    => $label,
				'defaults' => Texts::defaults( $locale ),
			);
		}

		return $languages;
	}

	/**
	 * URLs of the preview build, loaded into the preview frame of the appearance editor.
	 *
	 * @return array{path: string, script: string, style: string}|null
	 */
	private static function preview_assets(): ?array {
		$asset = Assets::asset( 'preview' );

		if ( null === $asset ) {
			return null;
		}

		// Loaded by the preview frame itself (src/admin/components/Preview.js), not enqueued.
		return array(
			'path'   => '/' . SettingsController::NAMESPACE . '/preview',
			'script' => add_query_arg( 'ver', $asset['version'], Assets::url( 'preview', 'js' ) ),
			'style'  => add_query_arg( 'ver', $asset['version'], Assets::url( 'preview', 'css' ) ),
		);
	}

	/**
	 * Adds a "Settings" link on the plugins screen.
	 *
	 * @param array<int|string, string> $links Existing links.
	 * @return array<int|string, string>
	 */
	public function action_links( array $links ): array {
		$url = admin_url( 'options-general.php?page=' . self::SLUG );

		array_unshift( $links, sprintf( '<a href="%s">%s</a>', esc_url( $url ), esc_html__( 'Settings', 'graphek-cookie-consent' ) ) );

		return $links;
	}
}
