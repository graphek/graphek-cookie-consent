<?php
/**
 * Builds the orestbida/cookieconsent configuration.
 *
 * @package Graphek\CookieConsent
 */

namespace Graphek\CookieConsent\Frontend;

use Graphek\CookieConsent\Blocking\ElementorAdapter;
use Graphek\CookieConsent\Blocking\Rules;
use Graphek\CookieConsent\I18n\Languages;
use Graphek\CookieConsent\I18n\Texts;
use Graphek\CookieConsent\Services\Services;
use Graphek\CookieConsent\Services\Templates;
use Graphek\CookieConsent\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Translates the stored settings into the configuration object of CookieConsent.run().
 *
 * The result is passed to the browser as JSON. Callbacks are attached in JavaScript.
 */
final class ConfigBuilder {

	/**
	 * Builds the configuration.
	 *
	 * Only the language of the request is included: each language has its own URL (and page
	 * cache entry) with WPML, Polylang, TranslatePress and Weglot.
	 *
	 * @param array<string, mixed> $settings Sanitized settings.
	 * @param string               $locale   Language of the page.
	 * @return array<string, mixed>
	 */
	public function build( array $settings, string $locale ): array {
		$general = $settings['general'];
		$layout  = $settings['layout'];

		$services   = Services::by_category( $settings );
		$categories = array();
		foreach ( $settings['categories'] as $category ) {
			// Optional categories are never pre-selected (CJEU C-673/17 "Planet49"), so only
			// read-only (strictly necessary) categories start enabled.
			$categories[ $category['id'] ] = array(
				'enabled'  => (bool) $category['read_only'],
				'readOnly' => (bool) $category['read_only'],
			);

			foreach ( $services[ $category['id'] ] ?? array() as $service ) {
				// Labels are rendered as HTML by the library. Cookie names are used to delete
				// cookies on rejection; "*" is turned into a pattern in the browser. Names the
				// template lists as cookies on the provider's own domain are left out.
				$template = Templates::get( (string) $service['template'] );
				$foreign  = ! empty( $template['own_domain'] ) ? array_column( $template['cookies'], 'name' ) : array();
				$names    = array_diff( array_column( $service['cookies'], 'name' ), $foreign );

				$categories[ $category['id'] ]['services'][ $service['id'] ] = array(
					'label'   => esc_html( $service['name'] ),
					'cookies' => array_map( static fn( string $name ): array => array( 'name' => $name ), array_values( $names ) ),
				);
			}
		}//end foreach

		$config = array(
			'revision'               => (int) $settings['revision'],
			'cookie'                 => array(
				'name'             => $general['cookie_name'],
				'expiresAfterDays' => (int) $general['cookie_expires_days'],
			),
			'respectGpc'             => (bool) $general['respect_gpc'],
			'hideFromBots'           => true,
			'disablePageInteraction' => (bool) $layout['disable_page_interaction'],
			'guiOptions'             => array(
				'consentModal'     => array(
					'layout'             => $layout['consent_layout'],
					'position'           => $layout['consent_position'],
					'equalWeightButtons' => (bool) $layout['equal_weight_buttons'],
					'flipButtons'        => (bool) $layout['flip_buttons'],
				),
				'preferencesModal' => array(
					'layout'             => $layout['preferences_layout'],
					'position'           => $layout['preferences_position'],
					'equalWeightButtons' => (bool) $layout['equal_weight_buttons'],
					'flipButtons'        => (bool) $layout['flip_buttons'],
				),
			),
			'categories'             => $categories,
			'language'               => array(
				'default'      => $locale,
				'rtl'          => Languages::is_rtl( $locale ) ? $locale : array(),
				'translations' => array(
					$locale => $this->translation( Texts::resolve( $settings, $locale ), $locale ),
				),
			),
		);

		/**
		 * Filters the configuration passed to CookieConsent.run().
		 *
		 * @param array<string, mixed> $config   Configuration.
		 * @param array<string, mixed> $settings Plugin settings.
		 */
		return (array) apply_filters( 'graphek_cc_config', $config, $settings );
	}

	/**
	 * URLs of the reCAPTCHA API as loaded by form plugins (Elementor Pro, Contact Form 7 incl. the
	 * wpcf7_use_recaptcha_net filter). Only used to look up the blocking rule.
	 */
	private const RECAPTCHA_URLS = array(
		// phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- Matched against blocking rules, nothing is loaded.
		'https://www.google.com/recaptcha/api.js',
		'https://www.recaptcha.net/recaptcha/api.js',
	);

	/**
	 * Data for the placeholders of blocked embeds (src/frontend/embeds.js, elementor.js).
	 *
	 * Values are plain text; the frontend escapes them before building the placeholder HTML.
	 *
	 * @param array<string, mixed> $settings Sanitized settings.
	 * @param string               $locale   Language of the page.
	 * @param Rules|null           $rules    Rules of the running blocker, null if the page is
	 *                                       not processed (then nothing is held back).
	 * @return array<string, mixed>
	 */
	public function embeds( array $settings, string $locale, ?Rules $rules = null ): array {
		$resolved = Texts::resolve( $settings, $locale );
		$texts    = $resolved['texts'];

		$services = array();
		foreach ( Services::active( $settings ) as $service ) {
			$services[ $service['id'] ] = array(
				'name'       => $service['name'],
				'privacyUrl' => '' !== $service['privacy_url'] ? esc_url_raw( $service['privacy_url'] ) : '',
			);
		}

		$categories = array();
		foreach ( $resolved['categories'] as $category ) {
			$categories[ $category['id'] ] = '' !== $category['label'] ? $category['label'] : $category['id'];
		}

		// Category and service per video API, null where no rule applies.
		$apis = array();
		foreach ( array( 'youtube', 'vimeo' ) as $key ) {
			$rule         = null !== $rules ? ElementorAdapter::api_rule( $rules, $key ) : null;
			$apis[ $key ] = null !== $rule ? array(
				'category' => $rule['category'],
				'service'  => $rule['service'],
			) : null;
		}

		// Forms protected by reCAPTCHA get a notice while its API is blocked (forms.js).
		$recaptcha = null;
		foreach ( self::RECAPTCHA_URLS as $url ) {
			$recaptcha ??= null !== $rules ? $rules->match_url( $url ) : null;
		}

		return array(
			'services'      => $services,
			'categories'    => $categories,
			'elementorApis' => $apis,
			'recaptcha'     => null !== $recaptcha ? array(
				'category' => $recaptcha['category'],
				'service'  => $recaptcha['service'],
			) : null,
			'theme'         => Theme::placeholder( $settings ),
			'texts'         => array(
				'notice'          => $texts['embed_notice'],
				'load'            => $texts['embed_load'],
				'always'          => $texts['embed_always'],
				'providerPrivacy' => $texts['provider_privacy'],
				'close'           => $texts['close_label'],
				'settings'        => $texts['show_preferences'],
				'recaptchaNotice' => $texts['recaptcha_notice'],
				'recaptchaAllow'  => $texts['recaptcha_allow'],
			),
		);
	}

	/**
	 * Builds one translation object.
	 *
	 * @param array<string, mixed> $settings Settings with the texts of the language (Texts::resolve()).
	 * @param string               $locale   Locale.
	 * @return array<string, mixed>
	 */
	private function translation( array $settings, string $locale ): array {
		$texts    = $settings['texts'];
		$sections = array_merge(
			array(
				array(
					'description' => $texts['preferences_description'],
				),
			),
			$this->category_sections( $settings )
		);

		// The consent ID exists only in the browser; src/frontend/consent-log.js fills it in
		// and shows the section once the visitor has made a choice.
		if ( $settings['general']['consent_log'] ) {
			$sections[] = array(
				'title'       => $texts['consent_id_title'],
				'description' => str_replace(
					'{consent_id}',
					'<code class="graphek-cc-consent-id"></code>',
					esc_html( $texts['consent_id_description'] )
				),
			);
		}

		$consent_modal = array(
			'title'              => $texts['consent_title'],
			'description'        => $texts['consent_description'],
			'acceptAllBtn'       => $texts['accept_all'],
			'acceptNecessaryBtn' => $texts['accept_necessary'],
			'showPreferencesBtn' => $texts['show_preferences'],
			'footer'             => $this->footer( $settings['general'], $texts, $locale ),
		);

		// The library renders a close button (acting as "necessary only") whenever a label is set.
		if ( $settings['layout']['show_close_icon'] ) {
			$consent_modal['closeIconLabel'] = $texts['close_label'];
		}

		return array(
			'consentModal'     => $consent_modal,
			'preferencesModal' => array(
				'title'               => $texts['preferences_title'],
				'acceptAllBtn'        => $texts['accept_all'],
				'acceptNecessaryBtn'  => $texts['accept_necessary'],
				'savePreferencesBtn'  => $texts['save_preferences'],
				'closeIconLabel'      => $texts['close_label'],
				'serviceCounterLabel' => $texts['service_counter'],
				'sections'            => $sections,
			),
		);
	}

	/**
	 * Data of the floating button that reopens the settings (src/frontend/floating-button.js).
	 *
	 * @param array<string, mixed> $settings Sanitized settings.
	 * @param string               $locale   Language of the page.
	 * @return array{position: string, label: string}|null Null while the button is off.
	 */
	public function floating_button( array $settings, string $locale ): ?array {
		if ( ! $settings['general']['floating_button'] ) {
			return null;
		}

		return array(
			'position' => $settings['general']['floating_position'],
			'label'    => Texts::resolve( $settings, $locale )['texts']['preferences_title'],
		);
	}

	/**
	 * Sections of the categories with the tables of their services and the consent cookie,
	 * as shown in the settings dialog and by the [graphek_cookie_list] shortcode. Table
	 * cells are HTML, escaped here; titles and descriptions are plain stored texts.
	 *
	 * @param array<string, mixed> $settings Settings with the texts of the language (Texts::resolve()).
	 * @return array<int, array<string, mixed>>
	 */
	public function category_sections( array $settings ): array {
		$services = Services::by_category( $settings );
		$sections = array();

		foreach ( $settings['categories'] as $category ) {
			$section = array(
				'title'          => '' !== $category['label'] ? $category['label'] : $category['id'],
				'description'    => $category['description'],
				'linkedCategory' => $category['id'],
			);

			if ( ! empty( $services[ $category['id'] ] ) ) {
				$section['cookieTable'] = $this->service_table( $services[ $category['id'] ], $settings['texts'] );
			}

			$sections[] = $section;
		}

		return $this->add_own_cookie( $sections, $settings );
	}

	/**
	 * Lists the consent cookie itself (Art. 13 GDPR): first in the table of the first strictly
	 * necessary category, else in a section of its own.
	 *
	 * @param array<int, array<string, mixed>> $sections Sections of the settings dialog.
	 * @param array<string, mixed>             $settings Settings with the texts of the language.
	 * @return array<int, array<string, mixed>>
	 */
	private function add_own_cookie( array $sections, array $settings ): array {
		$texts = $settings['texts'];
		$days  = (int) $settings['general']['cookie_expires_days'];
		$forms = explode( '|', $texts['own_cookie_duration'] );
		$form  = 1 === $days ? $forms[0] : ( $forms[1] ?? $forms[0] );
		$site  = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$names = array( $settings['general']['cookie_name'] );

		if ( $settings['general']['legacy_cookie']['enabled'] ) {
			$names[] = $settings['general']['legacy_cookie']['name'];
		}

		$row = array(
			'service' => '<strong>' . esc_html( $texts['own_cookie_service'] ) . '</strong>' . ( '' !== $site ? '<br>' . esc_html( $site ) : '' ),
			'purpose' => esc_html( $texts['own_cookie_purpose'] ),
			'cookies' => implode( '<br>', array_map( static fn( string $name ): string => '<code>' . esc_html( $name ) . '</code>: ' . esc_html( str_replace( '{days}', (string) $days, $form ) ), $names ) ),
		);

		$necessary = array_values(
			array_filter( $settings['categories'], static fn( array $category ): bool => (bool) $category['read_only'] )
		);

		foreach ( $sections as $index => $section ) {
			if ( isset( $necessary[0] ) && ( $section['linkedCategory'] ?? null ) === $necessary[0]['id'] ) {
				$table = $section['cookieTable'] ?? $this->service_table( array(), $texts );

				array_unshift( $table['body'], $row );
				$sections[ $index ]['cookieTable'] = $table;

				return $sections;
			}
		}

		$sections[] = array(
			'title'       => $texts['own_cookie_service'],
			'cookieTable' => array_merge( $this->service_table( array(), $texts ), array( 'body' => array( $row ) ) ),
		);

		return $sections;
	}

	/**
	 * Builds the table that describes the services of a category.
	 *
	 * The library renders table cells as HTML, so every value is escaped here.
	 *
	 * @param array<int, array<string, mixed>> $services Services of the category, texts resolved.
	 * @param array<string, string>            $texts    Texts of the language.
	 * @return array<string, mixed>
	 */
	private function service_table( array $services, array $texts ): array {
		$body = array();

		foreach ( $services as $service ) {
			$purpose = array();

			if ( '' !== $service['description'] ) {
				$purpose[] = wp_kses( $service['description'], Settings::allowed_html() );
			}

			if ( '' !== $service['transfer'] ) {
				$purpose[] = sprintf( '<em>%s:</em> %s', esc_html( $texts['transfer_label'] ), esc_html( $service['transfer'] ) );
			}

			if ( '' !== $service['privacy_url'] ) {
				$purpose[] = sprintf( '<a href="%s" target="_blank" rel="noopener">%s</a>', esc_url( $service['privacy_url'] ), esc_html( $texts['provider_privacy'] ) );
			}

			$cookies = array_map(
				static function ( array $cookie ): string {
					$details = array_filter( array( $cookie['duration'], $cookie['purpose'] ) );

					return '<code>' . esc_html( $cookie['name'] ) . '</code>' . ( $details ? ': ' . esc_html( implode( ' – ', $details ) ) : '' );
				},
				$service['cookies']
			);

			$body[] = array(
				'service' => '<strong>' . esc_html( $service['name'] ) . '</strong>' . ( '' !== $service['provider'] ? '<br>' . nl2br( esc_html( $service['provider'] ) ) : '' ),
				'purpose' => implode( '<br>', $purpose ),
				'cookies' => $cookies ? implode( '<br>', $cookies ) : '–',
			);
		}//end foreach

		return array(
			'headers' => array(
				'service' => esc_html( $texts['table_service'] ),
				'purpose' => esc_html( $texts['table_purpose'] ),
				'cookies' => esc_html( $texts['table_cookies'] ),
			),
			'body'    => $body,
		);
	}

	/**
	 * Builds the footer links to privacy policy and legal notice, using the translated pages
	 * of WPML or Polylang where they exist.
	 *
	 * @param array<string, mixed>  $general General settings.
	 * @param array<string, string> $texts   Texts of the language.
	 * @param string                $locale  Locale.
	 */
	private function footer( array $general, array $texts, string $locale ): string {
		$links = array();
		$pages = array(
			// Falls back to the privacy policy page configured in Settings > Privacy.
			'privacy' => $general['privacy_page_id'] ? $general['privacy_page_id'] : (int) get_option( 'wp_page_for_privacy_policy', 0 ),
			'imprint' => $general['imprint_page_id'],
		);

		foreach ( $pages as $key => $page_id ) {
			$page_id = Languages::page( (int) $page_id, $locale );
			$url     = $page_id && 'publish' === get_post_status( $page_id ) ? get_permalink( $page_id ) : false;

			if ( $url ) {
				$links[] = sprintf( '<a href="%s">%s</a>', esc_url( $url ), esc_html( $texts[ $key . '_label' ] ) );
			}
		}

		return implode( '', $links );
	}
}
