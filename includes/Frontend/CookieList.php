<?php
/**
 * Shortcode that lists the services and cookies, e.g. in the privacy policy.
 *
 * @package Graphek\CookieConsent
 */

namespace Graphek\CookieConsent\Frontend;

use Graphek\CookieConsent\I18n\Texts;
use Graphek\CookieConsent\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Provides [graphek_cookie_list category="…" heading="h3" settings="yes"].
 *
 * Shows the same tables as the settings dialog of the banner, one per category with active
 * services, including the consent cookie, so the privacy policy stays in line with the
 * banner. Below the tables a button reopens the cookie settings (settings="no" removes it).
 */
final class CookieList {

	public const SHORTCODE = 'graphek_cookie_list';

	/**
	 * Heading levels the shortcode accepts.
	 */
	private const HEADINGS = array( 'h2', 'h3', 'h4', 'h5', 'h6' );

	/**
	 * Constructor.
	 *
	 * @param Settings      $settings Settings repository.
	 * @param ConfigBuilder $builder  Builds the tables.
	 * @param SettingsLink  $link     Button that opens the settings.
	 */
	public function __construct(
		private readonly Settings $settings,
		private readonly ConfigBuilder $builder,
		private readonly SettingsLink $link
	) {}

	/**
	 * Registers the shortcode.
	 */
	public function register(): void {
		add_shortcode( self::SHORTCODE, array( $this, 'render' ) );
	}

	/**
	 * Renders the list.
	 *
	 * @param array<string, string>|string $atts Shortcode attributes.
	 */
	public function render( $atts ): string {
		$atts = shortcode_atts(
			array(
				'category' => '',
				'heading'  => 'h3',
				'settings' => 'yes',
			),
			is_array( $atts ) ? $atts : array(),
			self::SHORTCODE
		);

		$heading  = in_array( strtolower( (string) $atts['heading'] ), self::HEADINGS, true ) ? strtolower( (string) $atts['heading'] ) : 'h3';
		$only     = array_filter( array_map( 'sanitize_key', explode( ',', (string) $atts['category'] ) ) );
		$settings = $this->settings->get();
		$resolved = Texts::resolve( $settings, Context::language() );
		$html     = '';

		foreach ( $this->builder->category_sections( $resolved ) as $section ) {
			if ( empty( $section['cookieTable'] ) || ( $only && ! in_array( $section['linkedCategory'] ?? '', $only, true ) ) ) {
				continue;
			}

			$html .= sprintf( '<%1$s class="graphek-cc-cookie-list__title">%2$s</%1$s>', $heading, esc_html( $section['title'] ) );

			if ( '' !== ( $section['description'] ?? '' ) ) {
				$html .= '<p>' . wp_kses( $section['description'], Settings::allowed_html() ) . '</p>';
			}

			$html .= $this->table( $section['cookieTable'] );
		}

		if ( ! in_array( strtolower( (string) $atts['settings'] ), array( 'no', 'false', '0' ), true ) ) {
			// Empty while the banner is off: then there is nothing to open.
			$button = $this->link->render( array( 'class' => 'graphek-cc-cookie-list__button' ) );
			$html  .= '' !== $button ? '<p class="graphek-cc-cookie-list__settings">' . $button . '</p>' : '';
		}

		return '' !== $html ? '<div class="graphek-cc-cookie-list">' . $html . '</div>' : '';
	}

	/**
	 * One table. The cells were escaped when the table was built (ConfigBuilder).
	 *
	 * @param array{headers: array<string, string>, body: array<int, array<string, string>>} $table Table.
	 */
	private function table( array $table ): string {
		$head = '';
		foreach ( $table['headers'] as $label ) {
			$head .= '<th scope="col">' . $label . '</th>';
		}

		$body = '';
		foreach ( $table['body'] as $row ) {
			$body .= '<tr>';
			foreach ( array_keys( $table['headers'] ) as $key ) {
				$body .= '<td>' . ( $row[ $key ] ?? '' ) . '</td>';
			}
			$body .= '</tr>';
		}

		// The wrapper scrolls wide tables on small screens instead of the page.
		return '<div class="graphek-cc-cookie-list__scroll"><table class="graphek-cc-cookie-list__table"><thead><tr>' . $head . '</tr></thead><tbody>' . $body . '</tbody></table></div>';
	}
}
