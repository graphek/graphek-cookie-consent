<?php
/**
 * Tracking codes of ID based service templates.
 *
 * @package Graphek\CookieConsent
 */

namespace Graphek\CookieConsent\Services;

use Graphek\CookieConsent\Frontend\Context;
use Graphek\CookieConsent\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Prints the official base code of GA4, Google Tag Manager, Matomo, Meta Pixel, LinkedIn Insight
 * Tag and HubSpot for services with a valid ID, already blocked (type="text/plain", data-category, data-service).
 *
 * The library releases the scripts in document order after consent and waits for each external
 * script, so the inline part runs after the loader. Code sources: docs/services.md.
 */
final class Snippets {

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
		// Early in <head>, as recommended by the providers.
		add_action( 'wp_head', array( $this, 'print' ), 2 );
		// Code entered for services runs after the page content, like most snippets expect.
		add_action( 'wp_footer', array( $this, 'print_code' ), 20 );
	}

	/**
	 * Prints the code entered for services, blocked until the visitor accepts the service
	 * (also in advanced Consent Mode: only the Google tag itself loads before consent).
	 */
	public function print_code(): void {
		$settings = $this->settings->get();

		if ( ! Context::is_banner_active( $settings ) ) {
			return;
		}

		foreach ( Services::active( $settings ) as $service ) {
			$code = (string) ( $service['code'] ?? '' );

			if ( '' === $code || Settings::code_is_markup( $code ) ) {
				continue;
			}

			wp_print_inline_script_tag(
				self::escape_code( $code ),
				array(
					'type'          => 'text/plain',
					'data-category' => $service['category'],
					'data-service'  => $service['id'],
				)
			);
		}
	}

	/**
	 * Keeps code inside its script element: "</script", "<script" or "<!--" in a string
	 * could end the element early or change how the browser reads it, and WordPress then
	 * prints nothing. A Unicode escape of the next character means the same in strings,
	 * template literals, regular expressions and identifiers ("\\u0073" is "s").
	 *
	 * @param string $code JavaScript.
	 * @return string
	 */
	public static function escape_code( string $code ): string {
		return (string) preg_replace_callback(
			'#<(/?)(s)(cript)|<(!)--#i',
			static fn( array $found ): string => isset( $found[4] )
				? '<\\u0021--'
				: '<' . $found[1] . sprintf( '\\u%04x', ord( $found[2] ) ) . $found[3],
			$code
		);
	}

	/**
	 * Prints the codes of all active services.
	 */
	public function print(): void {
		$settings = $this->settings->get();

		// Without the banner nobody can consent, so the codes would never run.
		if ( ! Context::is_banner_active( $settings ) ) {
			return;
		}

		foreach ( Services::active( $settings ) as $service ) {
			// Advanced Consent Mode: Google tags load right away and follow the consent
			// signals. The id keeps the output buffer from blocking them.
			if ( Services::is_consent_mode_tag( $settings, $service ) ) {
				foreach ( self::scripts( $service ) as $index => $script ) {
					$attributes = array( 'id' => 'graphek-cookie-consent-' . $service['id'] . '-' . $index );

					if ( isset( $script['src'] ) ) {
						wp_print_script_tag(
							$attributes + array(
								'src'   => $script['src'],
								'async' => true,
							)
						);
					} else {
						wp_print_inline_script_tag( $script['code'], $attributes );
					}
				}

				continue;
			}

			$attributes = array(
				'type'          => 'text/plain',
				'data-category' => $service['category'],
				'data-service'  => $service['id'],
			);

			foreach ( self::scripts( $service ) as $script ) {
				if ( isset( $script['src'] ) ) {
					$extra = isset( $script['id'] ) ? array( 'id' => $script['id'] ) : array();
					wp_print_script_tag( $attributes + $extra + array( 'data-src' => $script['src'] ) );
				} else {
					wp_print_inline_script_tag( $script['code'], $attributes );
				}
			}
		}//end foreach
	}

	/**
	 * Scripts of a service: [ 'src' => URL ] or [ 'code' => JavaScript ]. Empty when the
	 * service has no code template or a required parameter is missing.
	 *
	 * @param array<string, mixed> $service Sanitized service.
	 * @return array<int, array<string, string>>
	 */
	public static function scripts( array $service ): array {
		$params = $service['params'];

		switch ( $service['template'] ) {
			case 'google-analytics':
				return self::google_tag( $params['measurement_id'] ?? '', true );

			case 'google-tag-manager':
				return self::google_tag( $params['container_id'] ?? '', false );

			case 'google-ads':
				return self::google_tag( $params['conversion_id'] ?? '', true );

			case 'matomo':
				$url  = $params['tracker_url'] ?? '';
				$site = $params['site_id'] ?? '';

				if ( '' === $url || '' === $site ) {
					return array();
				}

				return array(
					array(
						'code' => "var _paq = window._paq = window._paq || [];\n"
							. "_paq.push(['trackPageView']);\n"
							. "_paq.push(['enableLinkTracking']);\n"
							. "(function() {\n"
							. '  var u=' . wp_json_encode( trailingslashit( $url ) ) . ";\n"
							. "  _paq.push(['setTrackerUrl', u+'matomo.php']);\n"
							. "  _paq.push(['setSiteId', " . wp_json_encode( $site ) . "]);\n"
							. "  var d=document, g=d.createElement('script'), s=d.getElementsByTagName('script')[0];\n"
							. "  g.async=true; g.src=u+'matomo.js'; s.parentNode.insertBefore(g,s);\n"
							. '})();',
					),
				);

			case 'meta-pixel':
				$pixel = $params['pixel_id'] ?? '';

				if ( '' === $pixel ) {
					return array();
				}

				// The <noscript> image of the official code is omitted: it would track
				// visitors without JavaScript, who can never give consent.
				return array(
					array(
						'code' => "!function(f,b,e,v,n,t,s)\n"
							. "{if(f.fbq)return;n=f.fbq=function(){n.callMethod?\n"
							. "n.callMethod.apply(n,arguments):n.queue.push(arguments)};\n"
							. "if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';\n"
							. "n.queue=[];t=b.createElement(e);t.async=!0;\n"
							. "t.src=v;s=b.getElementsByTagName(e)[0];\n"
							. "s.parentNode.insertBefore(t,s)}(window, document,'script',\n"
							. "'https://connect.facebook.net/en_US/fbevents.js');\n"
							. 'fbq(\'init\', ' . wp_json_encode( $pixel ) . ");\n"
							. "fbq('track', 'PageView');",
					),
				);

			case 'linkedin-insight':
				$partner = $params['partner_id'] ?? '';

				if ( '' === $partner ) {
					return array();
				}

				// Official code (LinkedIn Marketing API documentation) without its <noscript>
				// image, like the Meta Pixel. See docs/services.md.
				return array(
					array(
						'code' => '_linkedin_partner_id = ' . wp_json_encode( $partner ) . ";\n"
							. "window._linkedin_data_partner_ids = window._linkedin_data_partner_ids || [];\n"
							. "window._linkedin_data_partner_ids.push(_linkedin_partner_id);\n"
							. "(function(l) {\n"
							. "if (!l){window.lintrk = function(a,b){window.lintrk.q.push([a,b])};\n"
							. "window.lintrk.q=[]}\n"
							. "var s = document.getElementsByTagName(\"script\")[0];\n"
							. "var b = document.createElement(\"script\");\n"
							. "b.type = \"text/javascript\";b.async = true;\n"
							. "b.src = \"https://snap.licdn.com/li.lms-analytics/insight.min.js\";\n"
							. 's.parentNode.insertBefore(b, s);})(window.lintrk);',
					),
				);

			case 'hubspot':
				$hub = $params['hub_id'] ?? '';

				// Official embed code (HubSpot developer documentation): one loader script.
				return '' === $hub ? array() : array(
					array(
						'src' => 'https://js.hs-scripts.com/' . rawurlencode( $hub ) . '.js',
						// HubSpot finds its loader by this ID. Released scripts load async anyway.
						'id'  => 'hs-script-loader',
					),
				);
		}//end switch

		return array();
	}

	/**
	 * Code a template adds, as the settings page shows it: script tags with every parameter
	 * as the placeholder __GRAPHEK_CC_<key>__, which the page replaces with the entered
	 * values, and "/" unescaped for reading. Empty for templates without code.
	 *
	 * @param string $template Template ID.
	 */
	public static function preview( string $template ): string {
		$params = array_keys( (array) ( Templates::get( $template )['params'] ?? array() ) );

		if ( array() === $params ) {
			return '';
		}

		$scripts = self::scripts(
			array(
				'template' => $template,
				'params'   => array_combine( $params, array_map( static fn( string $key ): string => '__GRAPHEK_CC_' . $key . '__', $params ) ),
			)
		);
		$lines   = array();

		foreach ( $scripts as $script ) {
			$lines[] = isset( $script['src'] )
				? '<script' . ( isset( $script['id'] ) ? ' id="' . $script['id'] . '"' : '' ) . ' src="' . $script['src'] . '"></script>'
				: "<script>\n" . str_replace( '\\/', '/', $script['code'] ) . "\n</script>";
		}

		return implode( "\n", $lines );
	}

	/**
	 * Google tag (GA4, Tag Manager container or Google Ads), current official form.
	 *
	 * Google's default snippet no longer contains gtag('config'), but still supports it. Some GA4
	 * properties send no page views without it. Measured in 2026-12 with several IDs: none sent
	 * page views twice, not even with a second gtag('config') for the same ID.
	 *
	 * @param string $id     Measurement, conversion or container ID.
	 * @param bool   $config Whether to add gtag('config'), which containers do not need.
	 * @return array<int, array<string, string>>
	 */
	private static function google_tag( string $id, bool $config ): array {
		if ( '' === $id ) {
			return array();
		}

		$code = "window.dataLayer = window.dataLayer || [];\nfunction gtag(){dataLayer.push(arguments);}\ngtag('js', new Date());";

		if ( $config ) {
			$code .= "\ngtag('config', " . wp_json_encode( $id ) . ');';
		}

		return array(
			array( 'src' => 'https://www.googletagmanager.com/gtm.js?id=' . rawurlencode( $id ) ),
			array( 'code' => $code ),
		);
	}
}
