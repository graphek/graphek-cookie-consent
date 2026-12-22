<?php
/**
 * Service templates.
 *
 * @package Graphek\CookieConsent
 */

namespace Graphek\CookieConsent\Services;

use Graphek\CookieConsent\I18n\Texts;

defined( 'ABSPATH' ) || exit;

/**
 * Library of preconfigured services.
 *
 * A template pre-fills a new service in the admin. The service stores a copy of the data, so
 * site owners can adjust it; only the blocking behaviour, the snippet of ID based templates and
 * the texts (description, transfer, cookie duration and purpose) stay tied to the template ID.
 * Texts are gettext strings: a service shows the template text in the visitor's language
 * unless the site owner changed it (I18n\Texts). Provider data is documented with sources in
 * docs/services.md.
 */
final class Templates {

	/**
	 * Templates whose code is a Google tag. With Google Consent Mode set to "advanced",
	 * these load before consent and follow the consent signals instead of being blocked.
	 */
	public const GOOGLE_TAGS = array( 'google-analytics', 'google-tag-manager', 'google-ads' );

	/**
	 * Parameters of built-in templates that decide whose JavaScript runs on the site: a Tag
	 * Manager container can hold any code, matomo.js comes from the entered address, HubSpot
	 * loads what the account has set up. Marked with loads_code also in templates changed by
	 * the filter, because Snippets prints their code either way.
	 */
	private const CODE_PARAMS = array(
		'google-tag-manager' => array( 'container_id' ),
		'hubspot'            => array( 'hub_id' ),
		'matomo'             => array( 'tracker_url' ),
	);

	/**
	 * Groups of the template gallery in the admin, by purpose.
	 */
	public const GROUPS = array( 'analytics', 'marketing', 'media', 'security', 'tools' );

	/**
	 * Built-in definitions per locale, cached for the request (they call __() many times).
	 *
	 * @var array<string, array<string, array<string, mixed>>>
	 */
	private static array $definitions = array();

	/**
	 * Returns all templates keyed by ID.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function all(): array {
		// The locale of the loaded translations, which I18n\Texts::in_locale() may change.
		$locale = Texts::locale();

		if ( ! isset( self::$definitions[ $locale ] ) ) {
			self::$definitions[ $locale ] = self::definitions();
		}

		/**
		 * Filters the service templates offered in the admin.
		 *
		 * @param array<string, array<string, mixed>> $templates Templates keyed by ID.
		 */
		$templates = apply_filters( 'graphek_cc_service_templates', self::$definitions[ $locale ] );

		return is_array( $templates ) ? self::normalize( $templates ) : array();
	}

	/**
	 * Templates from the filter in the shape the admin, WP-CLI and the abilities expect: the
	 * key is the ID, texts are strings, the gallery group is known. Entries that are not
	 * arrays are dropped.
	 *
	 * @param array<mixed> $templates Templates keyed by ID.
	 * @return array<string, array<string, mixed>>
	 */
	private static function normalize( array $templates ): array {
		$normalized = array();

		foreach ( $templates as $id => $template ) {
			if ( ! is_array( $template ) || '' === (string) $id ) {
				continue;
			}

			$id = (string) $id;

			foreach ( array( 'name', 'provider', 'privacy_url', 'description', 'transfer', 'category' ) as $field ) {
				$template[ $field ] = is_string( $template[ $field ] ?? null ) ? $template[ $field ] : '';
			}

			$template['cookies'] = is_array( $template['cookies'] ?? null )
				? array_values( array_filter( $template['cookies'], static fn( $cookie ): bool => is_string( $cookie['name'] ?? null ) ) )
				: array();
			$template['id']      = $id;
			$template['name']    = '' !== $template['name'] ? $template['name'] : $id;
			$template['group']   = in_array( $template['group'] ?? '', self::GROUPS, true ) ? $template['group'] : 'tools';

			foreach ( self::CODE_PARAMS[ $id ] ?? array() as $key ) {
				if ( is_array( $template['params'][ $key ] ?? null ) ) {
					$template['params'][ $key ]['loads_code'] = true;
				}
			}

			$normalized[ $id ] = $template;
		}//end foreach

		return $normalized;
	}

	/**
	 * Returns one template.
	 *
	 * @param string $id Template ID.
	 * @return array<string, mixed>|null
	 */
	public static function get( string $id ): ?array {
		$templates = self::all();

		return isset( $templates[ $id ] ) && is_array( $templates[ $id ] ) ? $templates[ $id ] : null;
	}

	/**
	 * Parameters that decide whose JavaScript runs on the site, e.g. the address of a Matomo
	 * server or a Tag Manager container (marked with loads_code). Changing them needs the same
	 * capability as the code of a service (Settings::can_edit_code()).
	 *
	 * @param string $id Template ID.
	 * @return array<int, string>
	 */
	public static function code_params( string $id ): array {
		$params = (array) ( self::get( $id )['params'] ?? array() );

		return array_keys( array_filter( $params, static fn( $schema ): bool => is_array( $schema ) && ! empty( $schema['loads_code'] ) ) );
	}

	/**
	 * Validates the parameters of a service against its template.
	 *
	 * Parameter patterns are plain regular expressions without delimiters, so the same
	 * pattern validates in PHP and in JavaScript.
	 *
	 * Invalid values are dropped, so a snippet is only rendered from values that match the
	 * expected format (e.g. "G-XXXX" for a GA4 measurement ID).
	 *
	 * @param string $template_id Template ID.
	 * @param mixed  $input       Raw parameters.
	 * @return array<string, string>
	 */
	public static function sanitize_params( string $template_id, $input ): array {
		$template = self::get( $template_id );
		$params   = array();

		if ( null === $template || ! is_array( $input ) ) {
			return $params;
		}

		foreach ( (array) ( $template['params'] ?? array() ) as $key => $schema ) {
			$value = isset( $input[ $key ] ) && is_scalar( $input[ $key ] ) ? trim( sanitize_text_field( (string) $input[ $key ] ) ) : '';

			if ( 'url' === ( $schema['type'] ?? '' ) ) {
				$value = esc_url_raw( $value, array( 'https' ) );
			} elseif ( '' !== $value && '' !== ( $schema['pattern'] ?? '' ) && 1 !== preg_match( '/' . str_replace( '/', '\\/', (string) $schema['pattern'] ) . '/', $value ) ) {
				// An invalid pattern (preg_match() false) rejects the value as well.
				$value = '';
			}

			$params[ $key ] = $value;
		}

		return $params;
	}

	/**
	 * Built-in templates.
	 *
	 * "own_domain" marks players that set their cookies on the domain of the provider, inside
	 * the iframe. They are listed, but not deleted on this site: only a cookie of another
	 * plugin with the same name, e.g. "player", could be hit (Frontend\ConfigBuilder).
	 *
	 * Sources and verification notes per service: docs/services.md. Cookie durations are only
	 * filled in where the provider documents them.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function definitions(): array {
		$google = array(
			'provider'    => 'Google Ireland Limited, Gordon House, Barrow Street, Dublin 4, Ireland',
			'privacy_url' => 'https://policies.google.com/privacy',
			'transfer'    => __( 'USA (Google LLC). Google LLC is certified under the EU-U.S. Data Privacy Framework.', 'graphek-cookie-consent' ),
		);
		$meta   = array(
			'provider' => 'Meta Platforms Ireland Limited, Merrion Road, Dublin 4, D04 X2K5, Ireland',
			'transfer' => __( 'USA (Meta Platforms, Inc.). Meta Platforms, Inc. is certified under the EU-U.S. Data Privacy Framework.', 'graphek-cookie-consent' ),
		);

		$templates = array(
			'google-analytics'      => $google + array(
				'name'            => 'Google Analytics',
				'group'           => 'analytics',
				'category'        => 'analytics',
				'description'     => __( 'Web analytics service that measures how visitors use the website.', 'graphek-cookie-consent' ),
				'cookies'         => array(
					self::cookie( '_ga', _x( '2 years', 'cookie duration', 'graphek-cookie-consent' ), __( 'Distinguishes visitors.', 'graphek-cookie-consent' ) ),
					self::cookie( '_ga_*', _x( '2 years', 'cookie duration', 'graphek-cookie-consent' ), __( 'Stores the session state.', 'graphek-cookie-consent' ) ),
				),
				// Measurement IDs (G-) and combined Google tag IDs (GT-, may also contain other
				// destinations). Containers (GTM-) and Ads tags (AW-) belong to other services.
				'hosts'           => array(
					'www.googletagmanager.com/gtag/js?id=g-',
					'www.googletagmanager.com/gtm.js?id=g-',
					'www.googletagmanager.com/gtag/js?id=gt-',
					'www.googletagmanager.com/gtm.js?id=gt-',
					'www.google-analytics.com',
				),
				'inline'          => array( "gtag('config'", 'gtag("config"' ),
				// Consent Mode types the tag needs; the admin warns if the category lacks them.
				'consent_signals' => array( 'analytics_storage' ),
				'params'          => array(
					'measurement_id' => array(
						'label'       => __( 'Measurement ID', 'graphek-cookie-consent' ),
						'pattern'     => '^G-[A-Z0-9]{4,20}$',
						'placeholder' => 'G-XXXXXXXXXX',
						'help'        => __( 'Leave empty if the tag is added by other code; the plugin then only blocks it.', 'graphek-cookie-consent' ),
					),
				),
			),
			'google-tag-manager'    => $google + array(
				'name'        => 'Google Tag Manager',
				'group'       => 'analytics',
				'category'    => 'analytics',
				'description' => __( 'Tag management system that loads and manages further tracking and marketing scripts.', 'graphek-cookie-consent' ),
				'cookies'     => array(),
				'hosts'       => array( 'www.googletagmanager.com/gtm.js?id=gtm-' ),
				'inline'      => array( 'googletagmanager.com/gtm.js' ),
				'params'      => array(
					'container_id' => array(
						'label'       => __( 'Container ID', 'graphek-cookie-consent' ),
						'pattern'     => '^GTM-[A-Z0-9]{4,20}$',
						'placeholder' => 'GTM-XXXXXXX',
						'help'        => __( 'Leave empty if the container is added by other code; the plugin then only blocks it.', 'graphek-cookie-consent' ),
					),
				),
			),
			'google-ads'            => $google + array(
				'name'            => 'Google Ads',
				'group'           => 'marketing',
				'category'        => 'marketing',
				'description'     => __( 'Advertising service by Google. The Google Ads tag measures which ad clicks lead to actions on the website (conversions) and enables remarketing.', 'graphek-cookie-consent' ),
				// Google documents the _gcl_ family only as a group (policies.google.com/technologies/cookies).
				'cookies'         => array(
					self::cookie( '_gcl_*', _x( '90 days', 'cookie duration', 'graphek-cookie-consent' ), __( 'Determines how often ad clicks lead to actions on the website.', 'graphek-cookie-consent' ) ),
				),
				// Ads tags (AW-) in the current (gtm.js) and the earlier (gtag/js) form, plus the
				// conversion endpoints of older snippets.
				'hosts'           => array(
					'www.googletagmanager.com/gtag/js?id=aw-',
					'www.googletagmanager.com/gtm.js?id=aw-',
					'www.googleadservices.com',
					'googleads.g.doubleclick.net',
				),
				'inline'          => array(),
				'consent_signals' => array( 'ad_storage', 'ad_user_data' ),
				'params'          => array(
					'conversion_id' => array(
						'label'       => __( 'Google Ads tag ID', 'graphek-cookie-consent' ),
						'pattern'     => '^AW-[0-9]{6,15}$',
						'placeholder' => 'AW-123456789',
						'help'        => __( 'Leave empty if the tag is added by other code; the plugin then only blocks it. Conversion events are set up in Google Ads or Tag Manager.', 'graphek-cookie-consent' ),
					),
				),
			),
			'matomo'                => array(
				'name'        => 'Matomo',
				'group'       => 'analytics',
				'category'    => 'analytics',
				'provider'    => '',
				'privacy_url' => '',
				'description' => __( 'Web analytics with Matomo. The data is sent to a Matomo server run by the website operator.', 'graphek-cookie-consent' ),
				'transfer'    => '',
				'cookies'     => array(
					self::cookie( '_pk_id*', _x( '13 months', 'cookie duration', 'graphek-cookie-consent' ), __( 'Stores a visitor ID.', 'graphek-cookie-consent' ) ),
					self::cookie( '_pk_ses*', _x( '30 minutes', 'cookie duration', 'graphek-cookie-consent' ), __( 'Links actions to a visit.', 'graphek-cookie-consent' ) ),
					self::cookie( '_pk_ref*', _x( '6 months', 'cookie duration', 'graphek-cookie-consent' ), __( 'Stores where the visit came from.', 'graphek-cookie-consent' ) ),
					self::cookie( '_pk_cvar*', _x( '30 minutes', 'cookie duration', 'graphek-cookie-consent' ), __( 'Stores visit variables.', 'graphek-cookie-consent' ) ),
					self::cookie( '_pk_hsr*', _x( '30 minutes', 'cookie duration', 'graphek-cookie-consent' ), __( 'Data for heatmaps and session recordings.', 'graphek-cookie-consent' ) ),
					self::cookie( '_pk_uid*', _x( '13 months', 'cookie duration', 'graphek-cookie-consent' ), __( 'Same visitor ID across domains.', 'graphek-cookie-consent' ) ),
					self::cookie( '_pk_testcookie*', _x( 'immediately', 'cookie duration', 'graphek-cookie-consent' ), __( 'Checks whether cookies are supported.', 'graphek-cookie-consent' ) ),
				),
				'hosts'       => array(),
				'paths'       => array(),
				'inline'      => array( "_paq.push(['trackPageView'", '_paq.push(["trackPageView"' ),
				'params'      => array(
					'tracker_url' => array(
						'label'       => __( 'Matomo URL', 'graphek-cookie-consent' ),
						'type'        => 'url',
						'placeholder' => 'https://stats.example.com/',
						'help'        => __( 'Address of your Matomo installation. Scripts from it are blocked as well.', 'graphek-cookie-consent' ),
					),
					'site_id'     => array(
						'label'       => __( 'Site ID', 'graphek-cookie-consent' ),
						'pattern'     => '^[0-9]{1,9}$',
						'placeholder' => '1',
					),
				),
			),
			'facebook-embeds'       => $meta + array(
				'name'        => 'Facebook embeds',
				'group'       => 'media',
				'category'    => 'external',
				'privacy_url' => 'https://www.facebook.com/privacy/policy/',
				'description' => __( 'Shows embedded Facebook pages, posts and videos.', 'graphek-cookie-consent' ),
				'cookies'     => array(),
				// Plugin iframes with and without API version (/v27.0/plugins/) and the JavaScript SDK
				// (/de_DE/sdk.js), but not the Meta Pixel (/en_US/fbevents.js). The pixel covers the whole
				// host; the more specific rule applies (Blocking\Rules::match_url()). The inline patterns
				// belong to snippets that load the SDK.
				'hosts'       => array( 'facebook.com/plugins/', 'facebook.com/*/plugins/', 'connect.facebook.net/*/sdk' ),
				'inline'      => array( '/sdk.js#xfbml', 'facebook-jssdk' ),
			),
			'meta-pixel'            => $meta + array(
				'name'        => 'Meta Pixel',
				'group'       => 'marketing',
				'category'    => 'marketing',
				'privacy_url' => 'https://www.facebook.com/privacy/policy/',
				'description' => __( 'Tracking script by Meta that records visitor actions for ad measurement and audiences.', 'graphek-cookie-consent' ),
				'cookies'     => array(
					self::cookie( '_fbp', '', __( 'Browser identifier.', 'graphek-cookie-consent' ) ),
					self::cookie( '_fbc', '', __( 'Stores the click ID of an ad.', 'graphek-cookie-consent' ) ),
				),
				'hosts'       => array( 'connect.facebook.net' ),
				'inline'      => array( 'fbq(' ),
				'params'      => array(
					'pixel_id' => array(
						'label'       => __( 'Pixel ID', 'graphek-cookie-consent' ),
						'pattern'     => '^[0-9]{5,20}$',
						'placeholder' => '123456789012345',
						'help'        => __( 'Leave empty if the pixel is added by other code; the plugin then only blocks it.', 'graphek-cookie-consent' ),
					),
				),
			),
			'youtube'               => $google + array(
				'name'        => 'YouTube',
				'group'       => 'media',
				'category'    => 'external',
				'description' => __( 'Shows embedded YouTube videos.', 'graphek-cookie-consent' ),
				'own_domain'  => true,
				'cookies'     => array(
					self::cookie( 'YSC', _x( 'Session', 'cookie duration', 'graphek-cookie-consent' ), __( 'Security within a session.', 'graphek-cookie-consent' ) ),
					self::cookie( '__Secure-YNID', _x( '6 months', 'cookie duration', 'graphek-cookie-consent' ), __( 'Functionality and troubleshooting.', 'graphek-cookie-consent' ) ),
					self::cookie( '__Secure-YEC', _x( '13 months', 'cookie duration', 'graphek-cookie-consent' ), __( 'Spam and abuse detection.', 'graphek-cookie-consent' ) ),
					self::cookie( 'PREF', _x( '8 months', 'cookie duration', 'graphek-cookie-consent' ), __( 'Stores playback preferences.', 'graphek-cookie-consent' ) ),
					self::cookie( '__Secure-YENID', _x( '13 months', 'cookie duration', 'graphek-cookie-consent' ), __( 'Functionality and abuse detection.', 'graphek-cookie-consent' ) ),
					self::cookie( '__Secure-ROLLOUT_TOKEN', _x( '6 months', 'cookie duration', 'graphek-cookie-consent' ), __( 'Rollout and measurement of features.', 'graphek-cookie-consent' ) ),
					self::cookie( 'VISITOR_INFO1_LIVE', '', __( 'May enable personalised recommendations.', 'graphek-cookie-consent' ) ),
				),
				'hosts'       => array( 'youtube.com/embed/', 'youtube-nocookie.com/embed/', 'www.youtube.com/iframe_api', 'www.youtube.com/s/player/' ),
				'inline'      => array(),
			),
			'vimeo'                 => array(
				'name'        => 'Vimeo',
				'group'       => 'media',
				'category'    => 'external',
				'provider'    => 'Vimeo.com, Inc., 330 West 34th Street, 10th Floor, New York, NY 10001, USA',
				'privacy_url' => 'https://vimeo.com/legal/privacy/policy',
				'description' => __( 'Shows embedded Vimeo videos.', 'graphek-cookie-consent' ),
				'transfer'    => __( 'USA (Vimeo.com, Inc.). Vimeo.com, Inc. participates in the EU-U.S. Data Privacy Framework.', 'graphek-cookie-consent' ),
				'own_domain'  => true,
				'cookies'     => array(
					self::cookie( 'vuid', _x( '2 years', 'cookie duration', 'graphek-cookie-consent' ), __( 'Analytics for the video owner.', 'graphek-cookie-consent' ) ),
					self::cookie( 'player', _x( '1 year', 'cookie duration', 'graphek-cookie-consent' ), __( 'Stores player preferences.', 'graphek-cookie-consent' ) ),
					self::cookie( 'flags', _x( '1 year', 'cookie duration', 'graphek-cookie-consent' ), __( 'Features enabled by the video owner.', 'graphek-cookie-consent' ) ),
					self::cookie( 'player_clearance', _x( '7 days', 'cookie duration', 'graphek-cookie-consent' ), __( 'Bot protection.', 'graphek-cookie-consent' ) ),
					self::cookie( '__cf_bm', _x( '30 minutes', 'cookie duration', 'graphek-cookie-consent' ), __( 'Bot protection (Cloudflare).', 'graphek-cookie-consent' ) ),
					self::cookie( '_cfuvid', _x( 'Session', 'cookie duration', 'graphek-cookie-consent' ), __( 'Rate limiting (Cloudflare).', 'graphek-cookie-consent' ) ),
					self::cookie( 'cf_clearance', _x( '1 year', 'cookie duration', 'graphek-cookie-consent' ), __( 'Bot protection (Cloudflare).', 'graphek-cookie-consent' ) ),
				),
				'hosts'       => array( 'player.vimeo.com/video/', 'player.vimeo.com/api/' ),
				'inline'      => array(),
			),
			'google-maps'           => $google + array(
				'name'        => 'Google Maps',
				'group'       => 'media',
				'category'    => 'external',
				'description' => __( 'Shows interactive maps by Google.', 'graphek-cookie-consent' ),
				'cookies'     => array(),
				// Embed iframes (google.com/maps/embed, /maps/d/embed of My Maps, /maps?output=embed,
				// Elementor without API key: maps.google.com/maps) and the JS API.
				'hosts'       => array( 'google.com/maps', 'google.de/maps', 'google.at/maps', 'google.ch/maps', 'maps.google.com', 'maps.googleapis.com/maps/api/js' ),
				'inline'      => array(),
			),
			'recaptcha'             => $google + array(
				'name'        => 'Google reCAPTCHA',
				'group'       => 'security',
				'category'    => 'external',
				'description' => __( 'Protects forms against spam by analysing visitor behaviour. Without consent, protected forms cannot be submitted.', 'graphek-cookie-consent' ),
				'cookies'     => array(
					self::cookie( '_GRECAPTCHA', '', __( 'Risk analysis for bot protection.', 'graphek-cookie-consent' ) ),
				),
				// Host patterns used to block these scripts until consent; nothing is loaded from them.
				// phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- Blocking rule, not a remote asset.
				'hosts'       => array( 'www.google.com/recaptcha/', 'www.gstatic.com/recaptcha/', 'www.recaptcha.net/recaptcha/', 'recaptcha.google.com/recaptcha/' ),
				'inline'      => array(),
			),
			'calendly'              => array(
				'name'        => 'Calendly',
				'group'       => 'tools',
				'category'    => 'external',
				'provider'    => 'Calendly, LLC, 115 E Main St., Ste A1B, Buford, GA 30518, USA',
				'privacy_url' => 'https://calendly.com/privacy',
				'description' => __( 'Shows a widget for booking appointments.', 'graphek-cookie-consent' ),
				'transfer'    => __( 'USA (Calendly, LLC). Calendly, LLC is certified under the EU-U.S. Data Privacy Framework.', 'graphek-cookie-consent' ),
				'cookies'     => array(),
				// Booking pages (calendly.com/…, also as iframe) and the widget script (assets.calendly.com).
				'hosts'       => array( 'calendly.com' ),
				'inline'      => array( 'Calendly.init' ),
			),
			'instagram'             => $meta + array(
				'name'        => 'Instagram',
				'group'       => 'media',
				'category'    => 'external',
				'privacy_url' => 'https://privacycenter.instagram.com/policy',
				'description' => __( 'Shows embedded Instagram posts.', 'graphek-cookie-consent' ),
				'cookies'     => array(),
				// Post iframes (www.instagram.com/p/…/embed/) and embed.js.
				'hosts'       => array( 'instagram.com' ),
				'inline'      => array( 'instgrm.Embeds' ),
			),
			'openstreetmap'         => array(
				'name'        => 'OpenStreetMap',
				'group'       => 'media',
				'category'    => 'external',
				'provider'    => "OpenStreetMap Foundation, St John's Innovation Centre, Cowley Road, Cambridge CB4 0WS, United Kingdom",
				'privacy_url' => 'https://osmfoundation.org/wiki/Privacy_Policy',
				'description' => __( 'Shows maps from OpenStreetMap.', 'graphek-cookie-consent' ),
				'transfer'    => __( 'United Kingdom (OpenStreetMap Foundation). Map tiles are delivered via the CDN Fastly, Inc. (USA), which is certified under the EU-U.S. Data Privacy Framework.', 'graphek-cookie-consent' ),
				'cookies'     => array(),
				'hosts'       => array( 'openstreetmap.org/export/embed.html' ),
				'inline'      => array(),
			),
			'microsoft-clarity'     => array(
				'name'        => 'Microsoft Clarity',
				'group'       => 'analytics',
				'category'    => 'analytics',
				'provider'    => 'Microsoft Ireland Operations Limited, One Microsoft Place, South County Business Park, Leopardstown, Dublin 18, Ireland',
				'privacy_url' => 'https://www.microsoft.com/privacy/privacystatement',
				'description' => __( 'Records how visitors use the website, e.g. clicks and scrolling, as session recordings and heatmaps.', 'graphek-cookie-consent' ),
				'transfer'    => __( 'USA (Microsoft Corporation). Microsoft Corporation is certified under the EU-U.S. Data Privacy Framework.', 'graphek-cookie-consent' ),
				'cookies'     => array(
					self::cookie( '_clck', _x( '1 year', 'cookie duration', 'graphek-cookie-consent' ), __( 'Stores the Clarity user ID and preferences for this website.', 'graphek-cookie-consent' ) ),
					self::cookie( '_clsk', _x( '1 day', 'cookie duration', 'graphek-cookie-consent' ), __( 'Connects page views into one session recording.', 'graphek-cookie-consent' ) ),
					self::cookie( 'CLID', '', __( 'Recognises the visitor across websites using Clarity.', 'graphek-cookie-consent' ) ),
					self::cookie( 'MUID', '', __( 'Identifies the browser across Microsoft websites.', 'graphek-cookie-consent' ) ),
					self::cookie( 'ANONCHK', '', __( 'Indicates whether the MUID is passed on for advertising (always off for Clarity).', 'graphek-cookie-consent' ) ),
					self::cookie( 'MR', '', __( 'Indicates whether the MUID is refreshed.', 'graphek-cookie-consent' ) ),
					self::cookie( 'SM', '', __( 'Synchronises the MUID across Microsoft domains.', 'graphek-cookie-consent' ) ),
				),
				'hosts'       => array( 'www.clarity.ms/tag/', 'scripts.clarity.ms' ),
				'inline'      => array( 'clarity.ms/tag/' ),
			),
			'hotjar'                => array(
				'name'        => 'Hotjar',
				'group'       => 'analytics',
				'category'    => 'analytics',
				'provider'    => 'Hotjar Ltd., Malta',
				'privacy_url' => 'https://www.hotjar.com/legal/policies/privacy/',
				'description' => __( 'Records how visitors use the website, e.g. as heatmaps and session recordings, and can show surveys.', 'graphek-cookie-consent' ),
				'transfer'    => __( 'According to Hotjar, data is stored in the EU (Amazon Web Services, Ireland).', 'graphek-cookie-consent' ),
				'cookies'     => array(
					self::cookie( '_hjSessionUser_*', _x( '1 year', 'cookie duration', 'graphek-cookie-consent' ), __( 'Stores the Hotjar user ID for this website.', 'graphek-cookie-consent' ) ),
					self::cookie( '_hjSession_*', _x( '30 minutes', 'cookie duration', 'graphek-cookie-consent' ), __( 'Holds the data of the current session.', 'graphek-cookie-consent' ) ),
					self::cookie( '_hjHasCachedUserAttributes', _x( 'Session', 'cookie duration', 'graphek-cookie-consent' ), __( 'Indicates whether stored user attributes are up to date.', 'graphek-cookie-consent' ) ),
					self::cookie( '_hjUserAttributesHash', _x( '2 minutes', 'cookie duration', 'graphek-cookie-consent' ), __( 'Detects changed user attributes.', 'graphek-cookie-consent' ) ),
					self::cookie( '_hjCookieTest', _x( 'Session', 'cookie duration', 'graphek-cookie-consent' ), __( 'Checks whether cookies can be used.', 'graphek-cookie-consent' ) ),
					self::cookie( '_hjTLDTest', _x( 'Session', 'cookie duration', 'graphek-cookie-consent' ), __( 'Determines the cookie path to use.', 'graphek-cookie-consent' ) ),
					self::cookie( '_hjClosedSurveyInvites', _x( '1 year', 'cookie duration', 'graphek-cookie-consent' ), __( 'Remembers closed survey invitations.', 'graphek-cookie-consent' ) ),
					self::cookie( '_hjDonePolls', _x( '1 year', 'cookie duration', 'graphek-cookie-consent' ), __( 'Remembers completed surveys.', 'graphek-cookie-consent' ) ),
					self::cookie( '_hjMinimizedPolls', _x( '1 year', 'cookie duration', 'graphek-cookie-consent' ), __( 'Remembers minimised surveys.', 'graphek-cookie-consent' ) ),
				),
				'hosts'       => array( 'static.hotjar.com', 'script.hotjar.com' ),
				'inline'      => array( '_hjSettings', 'static.hotjar.com/c/hotjar-' ),
			),
			'linkedin-insight'      => array(
				'name'        => 'LinkedIn Insight Tag',
				'group'       => 'marketing',
				'category'    => 'marketing',
				// Address as given in LinkedIn's imprint; it has no street number.
				'provider'    => 'LinkedIn Ireland Unlimited Company, Wilton Place, Dublin 2, Ireland',
				'privacy_url' => 'https://www.linkedin.com/legal/privacy-policy',
				'description' => __( 'Tracking script by LinkedIn for conversion tracking, retargeting and statistics about visitors.', 'graphek-cookie-consent' ),
				'transfer'    => __( 'USA (LinkedIn Corporation). LinkedIn Corporation participates in the EU-U.S. Data Privacy Framework.', 'graphek-cookie-consent' ),
				'cookies'     => array(
					self::cookie( 'bcookie', _x( '1 year', 'cookie duration', 'graphek-cookie-consent' ), __( 'Browser identifier.', 'graphek-cookie-consent' ) ),
					self::cookie( 'lidc', _x( '24 hours', 'cookie duration', 'graphek-cookie-consent' ), __( 'Selects the data centre.', 'graphek-cookie-consent' ) ),
					self::cookie( 'UserMatchHistory', _x( '30 days', 'cookie duration', 'graphek-cookie-consent' ), __( 'Synchronises the LinkedIn Ads ID.', 'graphek-cookie-consent' ) ),
					self::cookie( 'AnalyticsSyncHistory', _x( '30 days', 'cookie duration', 'graphek-cookie-consent' ), __( 'Stores when the ID was last synchronised.', 'graphek-cookie-consent' ) ),
					self::cookie( 'lms_ads', _x( '30 days', 'cookie duration', 'graphek-cookie-consent' ), __( 'Recognises LinkedIn members outside LinkedIn for advertising.', 'graphek-cookie-consent' ) ),
					self::cookie( 'lms_analytics', _x( '30 days', 'cookie duration', 'graphek-cookie-consent' ), __( 'Recognises LinkedIn members outside LinkedIn for statistics.', 'graphek-cookie-consent' ) ),
					self::cookie( 'li_fat_id', _x( '30 days', 'cookie duration', 'graphek-cookie-consent' ), __( 'Indirect member identifier for conversion tracking and retargeting.', 'graphek-cookie-consent' ) ),
					self::cookie( 'li_sugr', _x( '90 days', 'cookie duration', 'graphek-cookie-consent' ), __( 'Probabilistic matching of the visitor\'s identity.', 'graphek-cookie-consent' ) ),
					self::cookie( 'li_giant', _x( '7 days', 'cookie duration', 'graphek-cookie-consent' ), __( 'Indirect identifier for groups of members for conversion tracking.', 'graphek-cookie-consent' ) ),
				),
				// Host patterns used to block these scripts until consent; nothing is loaded from them.
				// phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- Blocking rule, not a remote asset.
				'hosts'       => array( 'snap.licdn.com/li.lms-analytics/', 'px.ads.linkedin.com/collect' ),
				'inline'      => array( '_linkedin_partner_id', 'lintrk(' ),
				'params'      => array(
					'partner_id' => array(
						'label'       => __( 'Partner ID', 'graphek-cookie-consent' ),
						'pattern'     => '^[0-9]{1,12}$',
						'placeholder' => '1234567',
						'help'        => __( 'Leave empty if the Insight Tag is added by other code; the plugin then only blocks it.', 'graphek-cookie-consent' ),
					),
				),
			),
			'tiktok-pixel'          => array(
				'name'        => 'TikTok Pixel',
				'group'       => 'marketing',
				'category'    => 'marketing',
				'provider'    => 'TikTok Technology Limited, Ireland, and TikTok Information Technologies UK Limited',
				'privacy_url' => 'https://ads.tiktok.com/i18n/official/policy/privacy',
				'description' => __( 'Tracking script by TikTok that records visitor actions for ad measurement and audiences.', 'graphek-cookie-consent' ),
				'transfer'    => __( 'According to TikTok, data is processed in third countries including the USA, Singapore and China, based on standard contractual clauses.', 'graphek-cookie-consent' ),
				'cookies'     => array(
					self::cookie( '_ttp', _x( '13 months', 'cookie duration', 'graphek-cookie-consent' ), __( 'Measures and improves ad campaigns and personalises ads.', 'graphek-cookie-consent' ) ),
					self::cookie( 'ttcsid*', _x( '13 months', 'cookie duration', 'graphek-cookie-consent' ), __( 'Measures and improves ad campaigns and personalises ads.', 'graphek-cookie-consent' ) ),
					self::cookie( 'ttclid', _x( '13 months', 'cookie duration', 'graphek-cookie-consent' ), __( 'Measures and improves ad campaigns and personalises ads.', 'graphek-cookie-consent' ) ),
				),
				'hosts'       => array( 'analytics.tiktok.com' ),
				'inline'      => array( 'ttq.load(', 'analytics.tiktok.com/i18n/pixel/events.js' ),
			),
			'pinterest-tag'         => array(
				'name'        => 'Pinterest Tag',
				'group'       => 'marketing',
				'category'    => 'marketing',
				'provider'    => 'Pinterest Europe Ltd., Waterloo Exchange, 3rd Floor, Waterloo Road, Dublin 4, Ireland',
				'privacy_url' => 'https://policy.pinterest.com/en/privacy-policy',
				'description' => __( 'Tracking script by Pinterest that records visitor actions for ad measurement and audiences.', 'graphek-cookie-consent' ),
				'transfer'    => __( 'USA (Pinterest, Inc.). Pinterest, Inc. is certified under the EU-U.S. Data Privacy Framework.', 'graphek-cookie-consent' ),
				// Pinterest gives one duration for all cookies of the tag ("persistent for one year").
				'cookies'     => array(
					self::cookie( '_epik', _x( '1 year', 'cookie duration', 'graphek-cookie-consent' ), __( 'Stores information about clicks on Pinterest ads.', 'graphek-cookie-consent' ) ),
					self::cookie( '_derived_epik', _x( '1 year', 'cookie duration', 'graphek-cookie-consent' ), __( 'Set when Pinterest matches the visitor without cookies, e.g. with Enhanced Match.', 'graphek-cookie-consent' ) ),
					self::cookie( '_pin_unauth', _x( '1 year', 'cookie duration', 'graphek-cookie-consent' ), __( 'Groups actions of visitors Pinterest cannot identify.', 'graphek-cookie-consent' ) ),
					self::cookie( '_routing_id', _x( '1 year', 'cookie duration', 'graphek-cookie-consent' ), __( 'Directs to the current version of Pinterest.', 'graphek-cookie-consent' ) ),
					self::cookie( '_pin_aem', _x( '1 year', 'cookie duration', 'graphek-cookie-consent' ), __( 'Stores hashed customer data from forms for automatic Enhanced Match.', 'graphek-cookie-consent' ) ),
				),
				'hosts'       => array( 's.pinimg.com/ct/', 'ct.pinterest.com/v3' ),
				'inline'      => array( 'pintrk(' ),
			),
			'hubspot'               => array(
				'name'        => 'HubSpot',
				'group'       => 'analytics',
				'category'    => 'analytics',
				'provider'    => "HubSpot Ireland Limited, HubSpot House, One Sir John Rogerson's Quay, Dublin 2, Ireland",
				'privacy_url' => 'https://legal.hubspot.com/privacy-policy',
				'description' => __( 'Marketing and CRM platform: records visits for HubSpot analytics and can show the HubSpot chat.', 'graphek-cookie-consent' ),
				'transfer'    => __( 'USA (HubSpot, Inc.). HubSpot, Inc. is certified under the EU-U.S. Data Privacy Framework.', 'graphek-cookie-consent' ),
				'cookies'     => array(
					self::cookie( '__hstc', _x( '6 months', 'cookie duration', 'graphek-cookie-consent' ), __( 'Main cookie for tracking visitors.', 'graphek-cookie-consent' ) ),
					self::cookie( 'hubspotutk', _x( '6 months', 'cookie duration', 'graphek-cookie-consent' ), __( 'Recognises the visitor, e.g. when submitting forms.', 'graphek-cookie-consent' ) ),
					self::cookie( '__hssc', _x( '30 minutes', 'cookie duration', 'graphek-cookie-consent' ), __( 'Tracks sessions.', 'graphek-cookie-consent' ) ),
					self::cookie( '__hssrc', _x( 'Session', 'cookie duration', 'graphek-cookie-consent' ), __( 'Detects a restart of the browser.', 'graphek-cookie-consent' ) ),
					self::cookie( 'messagesUtk', _x( '6 months', 'cookie duration', 'graphek-cookie-consent' ), __( 'Recognises visitors who use the chat.', 'graphek-cookie-consent' ) ),
				),
				// Loader (js.hs-scripts.com, EU: js-eu1.hs-scripts.com), analytics, banner and chat scripts.
				'hosts'       => array( 'hs-scripts.com', 'hs-analytics.net', 'hs-banner.com', 'usemessages.com' ),
				'inline'      => array( '_hsq.push' ),
				'params'      => array(
					'hub_id' => array(
						'label'       => __( 'Hub ID', 'graphek-cookie-consent' ),
						'pattern'     => '^[0-9]{1,12}$',
						'placeholder' => '1234567',
						'help'        => __( 'Leave empty if the HubSpot code is added by other code, e.g. the HubSpot plugin; the plugin then only blocks it.', 'graphek-cookie-consent' ),
					),
				),
			),
			'cloudflare-turnstile'  => array(
				'name'        => 'Cloudflare Turnstile',
				'group'       => 'security',
				'category'    => 'necessary',
				'provider'    => 'Cloudflare, Inc., 101 Townsend St, San Francisco, CA 94107, USA',
				// phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- Link to the privacy policy, not a remote asset.
				'privacy_url' => 'https://www.cloudflare.com/turnstile-privacy-policy/',
				'description' => __( 'Protects forms against bots by checking technical data such as IP address and browser. Cloudflare considers this strictly necessary, so it is not blocked.', 'graphek-cookie-consent' ),
				'transfer'    => __( 'USA (Cloudflare, Inc.). Cloudflare, Inc. is certified under the EU-U.S. Data Privacy Framework.', 'graphek-cookie-consent' ),
				'cookies'     => array(),
				// Host pattern to recognize the service in scans; nothing is loaded from it.
				// phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- Matching rule, not a remote asset.
				'hosts'       => array( 'challenges.cloudflare.com' ),
				'inline'      => array(),
			),
			'hcaptcha'              => array(
				'name'        => 'hCaptcha',
				'group'       => 'security',
				'category'    => 'necessary',
				'provider'    => 'Intuition Machines, Inc., 1065 SW 8th St #704, Miami, FL 33130, USA',
				'privacy_url' => 'https://www.hcaptcha.com/privacy',
				'description' => __( 'Protects forms against bots. hCaptcha considers its service exempt from consent, so it is not blocked.', 'graphek-cookie-consent' ),
				'transfer'    => __( 'USA (Intuition Machines, Inc.). Intuition Machines, Inc. is certified under the EU-U.S. Data Privacy Framework.', 'graphek-cookie-consent' ),
				'cookies'     => array(),
				'hosts'       => array( 'hcaptcha.com' ),
				'inline'      => array(),
			),
			'spotify'               => array(
				'name'        => 'Spotify',
				'group'       => 'media',
				'category'    => 'external',
				'provider'    => 'Spotify AB, Regeringsgatan 19, 111 53 Stockholm, Sweden',
				'privacy_url' => 'https://www.spotify.com/legal/privacy-policy/',
				'description' => __( 'Shows embedded Spotify players for music and podcasts.', 'graphek-cookie-consent' ),
				'transfer'    => __( 'According to Spotify, data may be transferred to third countries based on standard contractual clauses; the countries are not named.', 'graphek-cookie-consent' ),
				'cookies'     => array(),
				'hosts'       => array( 'open.spotify.com/embed/' ),
				'inline'      => array(),
			),
			'soundcloud'            => array(
				'name'        => 'SoundCloud',
				'group'       => 'media',
				'category'    => 'external',
				'provider'    => 'SoundCloud Global Limited & Co. KG, Karl-Marx-Strasse 101, 12043 Berlin, Germany',
				'privacy_url' => 'https://soundcloud.com/pages/privacy',
				'description' => __( 'Shows embedded SoundCloud players.', 'graphek-cookie-consent' ),
				'transfer'    => __( 'According to SoundCloud, data may be transferred outside the EEA based on standard contractual clauses; the countries are not named.', 'graphek-cookie-consent' ),
				'cookies'     => array(),
				'hosts'       => array( 'w.soundcloud.com/player/' ),
				'inline'      => array( 'SC.Widget(' ),
			),
			'typeform'              => array(
				'name'        => 'Typeform',
				'group'       => 'tools',
				'category'    => 'external',
				'provider'    => 'TYPEFORM, S.L., Via Augusta 29-31, 08006 Barcelona, Spain',
				'privacy_url' => 'https://www.typeform.com/legal/privacy-policy/',
				'description' => __( 'Shows embedded Typeform forms and surveys.', 'graphek-cookie-consent' ),
				'transfer'    => __( 'According to Typeform, data may be transferred to third countries based on standard contractual clauses; the countries are not named.', 'graphek-cookie-consent' ),
				'cookies'     => array(),
				'hosts'       => array( 'embed.typeform.com', 'form.typeform.com/to/' ),
				'inline'      => array(),
			),
			'microsoft-advertising' => array(
				'name'        => 'Microsoft Advertising (UET)',
				'group'       => 'marketing',
				'category'    => 'marketing',
				'provider'    => 'Microsoft Ireland Operations Limited, One Microsoft Place, South County Business Park, Leopardstown, Dublin 18, Ireland',
				'privacy_url' => 'https://www.microsoft.com/privacy/privacystatement',
				'description' => __( 'Tracking tag by Microsoft Advertising that records visitor actions for conversion tracking and remarketing.', 'graphek-cookie-consent' ),
				'transfer'    => __( 'USA (Microsoft Corporation). Microsoft Corporation is certified under the EU-U.S. Data Privacy Framework.', 'graphek-cookie-consent' ),
				'cookies'     => array(
					self::cookie( '_uetsid', '', __( 'Session ID for a visit to this website.', 'graphek-cookie-consent' ) ),
					self::cookie( '_uetvid', '', __( 'Pseudonymous visitor ID.', 'graphek-cookie-consent' ) ),
					self::cookie( '_uetmsclkid', _x( '90 days', 'cookie duration', 'graphek-cookie-consent' ), __( 'Stores the click ID of a Microsoft ad.', 'graphek-cookie-consent' ) ),
					self::cookie( 'MUID', '', __( 'Identifies the browser across Microsoft services.', 'graphek-cookie-consent' ) ),
				),
				// bat.bing.com serves the UET tag (bat.js) and receives its events. The inline pattern is the
				// script URL of the official loader; consent mode pushes to uetq stay untouched.
				'hosts'       => array( 'bat.bing.com' ),
				'inline'      => array( 'bat.bing.com/bat.js' ),
			),
			'etracker'              => array(
				'name'        => 'etracker',
				'group'       => 'analytics',
				'category'    => 'analytics',
				'provider'    => 'JustRelate Deutschland GmbH, Kitzingstraße 15, 12277 Berlin, Germany',
				'privacy_url' => 'https://www.etracker.com/datenschutzerklaerung/',
				'description' => __( 'Web analytics service that measures how visitors use the website.', 'graphek-cookie-consent' ),
				'transfer'    => __( 'According to etracker, data is processed exclusively on its own servers within the EU.', 'graphek-cookie-consent' ),
				'cookies'     => array(
					self::cookie( '_et_coid', _x( '720 days', 'cookie duration', 'graphek-cookie-consent' ), __( 'Recognises the visitor (only when cookies are enabled).', 'graphek-cookie-consent' ) ),
					self::cookie( 'et_allow_cookies', _x( '480 days', 'cookie duration', 'graphek-cookie-consent' ), __( 'Stores whether etracker may set cookies.', 'graphek-cookie-consent' ) ),
					self::cookie( 'et_oi_v2', '', __( 'Stores an objection or opt-in.', 'graphek-cookie-consent' ) ),
					self::cookie( 'et_oi_services', _x( '720 days', 'cookie duration', 'graphek-cookie-consent' ), __( 'Stores the selected categories and providers.', 'graphek-cookie-consent' ) ),
					self::cookie( 'isSdEnabled', _x( '24 hours', 'cookie duration', 'graphek-cookie-consent' ), __( 'Determines whether scroll depth is measured.', 'graphek-cookie-consent' ) ),
				),
				// code.etracker.com/code/e.js is the loader of the official snippet. Custom tracking domains
				// are not covered.
				'hosts'       => array( 'code.etracker.com' ),
				'inline'      => array(),
			),
			'mouseflow'             => array(
				'name'        => 'Mouseflow',
				'group'       => 'analytics',
				'category'    => 'analytics',
				'provider'    => 'Mouseflow ApS, Flaesketorvet 68, 1711 Copenhagen V, Denmark',
				'privacy_url' => 'https://mouseflow.com/legal/privacy-policy/',
				'description' => __( 'Records how visitors use the website, e.g. as session replays and heatmaps.', 'graphek-cookie-consent' ),
				'transfer'    => __( 'According to Mouseflow, data of customers based in the EU is stored in the European Union; its subprocessor list also names locations in the USA.', 'graphek-cookie-consent' ),
				'cookies'     => array(
					self::cookie( 'mf_*', _x( 'Session', 'cookie duration', 'graphek-cookie-consent' ), __( 'Identifies the current session.', 'graphek-cookie-consent' ) ),
					self::cookie( 'mf_user', _x( '90 days', 'cookie duration', 'graphek-cookie-consent' ), __( 'Stores whether the visitor is new or returning.', 'graphek-cookie-consent' ) ),
				),
				// The tracking code loads //cdn.mouseflow.com/projects/<id>.js.
				'hosts'       => array( 'cdn.mouseflow.com' ),
				'inline'      => array( 'cdn.mouseflow.com/projects/' ),
			),
			'brevo'                 => array(
				'name'        => 'Brevo',
				'group'       => 'marketing',
				'category'    => 'marketing',
				'provider'    => 'Brevo SAS, 17 rue Salneuve, 75017 Paris, France',
				'privacy_url' => 'https://www.brevo.com/legal/privacypolicy/',
				'description' => __( 'Marketing platform: the Brevo tracker records visits, and Brevo can show sign-up forms and a chat.', 'graphek-cookie-consent' ),
				'transfer'    => __( 'According to Brevo, data may be transferred to countries outside the EEA, in particular the USA and India, with appropriate safeguards. Brevo, Inc. is certified under the EU-U.S. Data Privacy Framework.', 'graphek-cookie-consent' ),
				'cookies'     => array(
					self::cookie( 'visitor_id', '', __( 'Identifies visitors for the Brevo tracker.', 'graphek-cookie-consent' ) ),
				),
				// Tracker loader, chat widget and hosted forms. sibforms.com also serves the script of embedded
				// HTML sign-up forms, which then work only after consent.
				'hosts'       => array( 'cdn.brevo.com/js/sdk-loader.js', 'conversations-widget.brevo.com', 'sibforms.com' ),
				'inline'      => array( 'window.Brevo.push(', 'conversations-widget.brevo.com' ),
			),
			'mailchimp'             => array(
				'name'        => 'Mailchimp',
				'group'       => 'marketing',
				'category'    => 'marketing',
				'provider'    => 'Intuit Inc., 2700 Coast Avenue, Mountain View, CA, USA',
				'privacy_url' => 'https://www.intuit.com/privacy/statement/',
				'description' => __( 'Marketing platform by Intuit. The Mailchimp site script shows pop-up sign-up forms and connects the website with Mailchimp.', 'graphek-cookie-consent' ),
				'transfer'    => __( 'USA (Intuit Inc.). Intuit Inc. is certified under the EU-U.S. Data Privacy Framework.', 'graphek-cookie-consent' ),
				'cookies'     => array(),
				// Official connected-site snippet (pop-up forms). Plain embedded forms posting to
				// list-manage.com are not covered.
				'hosts'       => array( 'chimpstatic.com/mcjs-connected/' ),
				'inline'      => array( 'chimpstatic.com/mcjs-connected/' ),
			),
			'activecampaign'        => array(
				'name'        => 'ActiveCampaign',
				'group'       => 'marketing',
				'category'    => 'marketing',
				'provider'    => 'ActiveCampaign, LLC, 1 North Dearborn Street, 5th Floor, Chicago, IL 60602, USA',
				'privacy_url' => 'https://www.activecampaign.com/legal/privacy-policy',
				'description' => __( 'Marketing platform: site tracking records visits, and forms can be embedded.', 'graphek-cookie-consent' ),
				'transfer'    => __( 'USA (ActiveCampaign, LLC). ActiveCampaign, LLC is certified under the EU-U.S. Data Privacy Framework.', 'graphek-cookie-consent' ),
				'cookies'     => array(),
				// Both generations of the site tracking script and the form embed script of the account domain.
				// Links to hosted forms are not affected.
				'hosts'       => array( 'diffuser-cdn.app-us1.com', 'prism.app-us1.com', 'activehosted.com/f/embed.php' ),
				'inline'      => array( 'diffuser-cdn.app-us1.com/diffuser/diffuser.js', 'prism.app-us1.com/prism.js' ),
			),
			'x-embeds'              => array(
				'name'        => 'X (Twitter) embeds',
				'group'       => 'media',
				'category'    => 'external',
				'provider'    => 'X Internet Unlimited Company, One Cumberland Place, Fenian Street, Dublin 2, D02 AX07, Ireland',
				'privacy_url' => 'https://x.com/en/privacy',
				'description' => __( 'Shows embedded posts and timelines from X.', 'graphek-cookie-consent' ),
				'transfer'    => __( 'USA (X Corp.). X Corp. is certified under the EU-U.S. Data Privacy Framework.', 'graphek-cookie-consent' ),
				'cookies'     => array(),
				// widgets.js and the embed iframes live on the platform subdomains; links to x.com are not
				// affected.
				'hosts'       => array( 'platform.x.com', 'platform.twitter.com' ),
				'inline'      => array( 'platform.x.com/widgets.js', 'platform.twitter.com/widgets.js' ),
			),
			'tiktok-embeds'         => array(
				'name'        => 'TikTok embeds',
				'group'       => 'media',
				'category'    => 'external',
				'provider'    => 'TikTok Technology Limited, The Sorting Office, Ropemaker Place, Dublin D02 HD23, Ireland, and TikTok Information Technologies UK Limited',
				'privacy_url' => 'https://www.tiktok.com/legal/privacy-policy',
				'description' => __( 'Shows embedded TikTok videos and creator profiles.', 'graphek-cookie-consent' ),
				'transfer'    => __( 'According to TikTok, data is processed in third countries including the USA, Singapore and China, based on standard contractual clauses.', 'graphek-cookie-consent' ),
				'cookies'     => array(),
				// embed.js of the oEmbed markup and the embed player iframes; links to videos and profiles are
				// not affected.
				'hosts'       => array( 'www.tiktok.com/embed', 'www.tiktok.com/player/' ),
				'inline'      => array( 'www.tiktok.com/embed.js' ),
			),
			'dailymotion'           => array(
				'name'        => 'Dailymotion',
				'group'       => 'media',
				'category'    => 'external',
				'provider'    => 'Dailymotion SA, 50, rue Camille Desmoulins, 92130 Issy-les-Moulineaux, France',
				'privacy_url' => 'https://legal.dailymotion.com/en/privacy-policy/',
				'description' => __( 'Shows embedded Dailymotion videos.', 'graphek-cookie-consent' ),
				'transfer'    => __( 'USA (Dailymotion Inc.). Dailymotion Inc. is certified under the EU-U.S. Data Privacy Framework.', 'graphek-cookie-consent' ),
				'own_domain'  => true,
				'cookies'     => array(
					self::cookie( 'v1st', _x( '13 months', 'cookie duration', 'graphek-cookie-consent' ), __( 'Unique visitor identifier, e.g. for fraud detection and statistics.', 'graphek-cookie-consent' ) ),
					self::cookie( 'client_token', _x( '10 hours', 'cookie duration', 'graphek-cookie-consent' ), __( 'Delivers the requested video to visitors without an account.', 'graphek-cookie-consent' ) ),
					self::cookie( 'dmvk', _x( 'Session', 'cookie duration', 'graphek-cookie-consent' ), __( 'Keeps the video playing when the network changes.', 'graphek-cookie-consent' ) ),
					self::cookie( 'ts', _x( '13 months', 'cookie duration', 'graphek-cookie-consent' ), __( 'Distributes new features gradually (traffic segment).', 'graphek-cookie-consent' ) ),
					self::cookie( 'usprivacy', _x( '13 months', 'cookie duration', 'graphek-cookie-consent' ), __( 'Stores consent information under US privacy laws.', 'graphek-cookie-consent' ) ),
					self::cookie( 'damd', _x( '12 months', 'cookie duration', 'graphek-cookie-consent' ), __( 'Selects and measures advertising (only with consent).', 'graphek-cookie-consent' ) ),
				),
				// Current player script and iframe (geo.dailymotion.com) and the earlier /embed/ iframe URL.
				'hosts'       => array( 'geo.dailymotion.com/player', 'dailymotion.com/embed/' ),
				'inline'      => array(),
			),
			'wistia'                => array(
				'name'        => 'Wistia',
				'group'       => 'media',
				'category'    => 'external',
				'provider'    => 'Wistia, Inc., 120 Brookline Street, Cambridge, MA 02139, USA',
				'privacy_url' => 'https://wistia.com/privacy',
				'description' => __( 'Shows embedded Wistia videos.', 'graphek-cookie-consent' ),
				'transfer'    => __( 'USA (Wistia, Inc.). Wistia, Inc. is certified under the EU-U.S. Data Privacy Framework.', 'graphek-cookie-consent' ),
				'cookies'     => array(),
				// Player scripts and embed iframes; links to wistia.com are not affected.
				'hosts'       => array( 'fast.wistia.com', 'fast.wistia.net' ),
				'inline'      => array( 'window._wq' ),
			),
			'issuu'                 => array(
				'name'        => 'Issuu',
				'group'       => 'media',
				'category'    => 'external',
				'provider'    => 'Bending Spoons S.p.A., Via Nino Bonnet 10, 20154 Milan, Italy',
				'privacy_url' => 'https://issuu.com/legal/privacy',
				'description' => __( 'Shows embedded Issuu publications.', 'graphek-cookie-consent' ),
				'transfer'    => __( 'According to Issuu\'s parent company Bending Spoons, data may be transferred outside the EEA based on standard contractual clauses, adequacy decisions or binding corporate rules; the countries are not named.', 'graphek-cookie-consent' ),
				'cookies'     => array(),
				// e.issuu.com serves the embed iframe (embed.html) and embed.js; links to issuu.com are not
				// affected.
				'hosts'       => array( 'e.issuu.com' ),
				'inline'      => array(),
			),
			'matterport'            => array(
				'name'        => 'Matterport',
				'group'       => 'media',
				'category'    => 'external',
				'provider'    => 'CoStar Realty Information, Inc., 1201 Wilson Boulevard, Arlington, VA 22209, USA',
				'privacy_url' => 'https://matterport.com/legal/privacy-policy',
				'description' => __( 'Shows embedded Matterport 3D tours.', 'graphek-cookie-consent' ),
				'transfer'    => __( 'According to CoStar, the parent company of Matterport, personal information is processed in the United States and other countries.', 'graphek-cookie-consent' ),
				'cookies'     => array(),
				// Embed iframe of a Matterport space.
				'hosts'       => array( 'my.matterport.com/show' ),
				'inline'      => array(),
			),
			'google-calendar'       => $google + array(
				'name'        => 'Google Calendar',
				'group'       => 'media',
				'category'    => 'external',
				'description' => __( 'Shows embedded Google calendars.', 'graphek-cookie-consent' ),
				'cookies'     => array(),
				// Embed iframe only; links to add or open a calendar are not affected.
				'hosts'       => array( 'calendar.google.com/calendar/embed' ),
				'inline'      => array(),
			),
			'google-forms'          => $google + array(
				'name'        => 'Google Forms',
				'group'       => 'tools',
				'category'    => 'external',
				'description' => __( 'Shows embedded Google Forms.', 'graphek-cookie-consent' ),
				'cookies'     => array(),
				// Only /forms/ on docs.google.com, so other embedded Google documents stay untouched.
				'hosts'       => array( 'docs.google.com/forms/' ),
				'inline'      => array(),
			),
			'google-fonts'          => $google + array(
				'name'        => 'Google Fonts',
				'group'       => 'tools',
				'category'    => 'external',
				'description' => __( 'Loads fonts from Google servers. Until consent, the website uses other fonts.', 'graphek-cookie-consent' ),
				'cookies'     => array(),
				// Stylesheets (/css, /css2, /icon) and the font files they load.
				// phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- Matching rule, not a remote asset.
				'hosts'       => array( 'fonts.googleapis.com', 'fonts.gstatic.com' ),
				'inline'      => array(),
			),
			'adobe-fonts'           => array(
				'name'        => 'Adobe Fonts',
				'group'       => 'tools',
				'category'    => 'external',
				'provider'    => 'Adobe Systems Software Ireland Limited, Ireland',
				'privacy_url' => 'https://www.adobe.com/privacy/policies/adobe-fonts.html',
				'description' => __( 'Loads fonts from Adobe servers. Until consent, the website uses other fonts.', 'graphek-cookie-consent' ),
				'transfer'    => __( 'USA (Adobe Inc.). Adobe Inc. is certified under the EU-U.S. Data Privacy Framework.', 'graphek-cookie-consent' ),
				// Adobe states that serving the fonts sets no cookies.
				'cookies'     => array(),
				// Web project stylesheet or script, and the stylesheet it imports.
				'hosts'       => array( 'use.typekit.net', 'p.typekit.net' ),
				'inline'      => array( 'Typekit.load' ),
			),
			'trustpilot'            => array(
				'name'        => 'Trustpilot',
				'group'       => 'tools',
				'category'    => 'external',
				'provider'    => 'Trustpilot A/S, Landemærket 10, 5th Floor, 1119 Copenhagen K, Denmark',
				'privacy_url' => 'https://corporate.trustpilot.com/legal/for-reviewers/privacy-policy-end-user',
				'description' => __( 'Shows Trustpilot review widgets and can send review invitations.', 'graphek-cookie-consent' ),
				'transfer'    => __( 'According to Trustpilot, data of European users is only transferred outside the EEA with a transfer mechanism approved by the European Commission; the countries are not named.', 'graphek-cookie-consent' ),
				'cookies'     => array(),
				// TrustBox bootstrap script and the invitation script of Trustpilot's official plugin; links to
				// review pages are not affected.
				'hosts'       => array( 'widget.trustpilot.com', 'invitejs.trustpilot.com' ),
				'inline'      => array( 'invitejs.trustpilot.com/tp.min.js' ),
			),
			'trusted-shops'         => array(
				'name'        => 'Trusted Shops',
				'group'       => 'tools',
				'category'    => 'external',
				'provider'    => 'Trusted Shops SE, Subbelrather Straße 15c, 50823 Köln, Germany',
				'privacy_url' => 'https://www.trustedshops.de/impressum-datenschutz/',
				'description' => __( 'Shows the Trustbadge and review widgets by Trusted Shops.', 'graphek-cookie-consent' ),
				'transfer'    => '',
				'cookies'     => array(),
				// Trustbadge script and eTrusted widget loader; links to shop profiles are not affected.
				'hosts'       => array( 'widgets.trustedshops.com', 'integrations.etrusted.com/applications/' ),
				'inline'      => array( 'widgets.trustedshops.com/js/' ),
			),
			'elfsight'              => array(
				'name'        => 'Elfsight',
				'group'       => 'tools',
				'category'    => 'external',
				'provider'    => 'Elfsight, SL, C. de la Constitució, 17, AD700 Escaldes-Engordany, Andorra',
				'privacy_url' => 'https://elfsight.com/privacy-policy/',
				'description' => __( 'Loads Elfsight widgets such as review or social media feeds.', 'graphek-cookie-consent' ),
				'transfer'    => '',
				'cookies'     => array(
					self::cookie( 'elfsight_viewed_recently', '', __( 'Prevents inflated view counts.', 'graphek-cookie-consent' ) ),
				),
				// Current platform script (elfsightcdn.com) and the two earlier script hosts from the help
				// center.
				'hosts'       => array( 'elfsightcdn.com', 'static.elfsight.com', 'apps.elfsight.com' ),
				'inline'      => array(),
			),
			'userlike'              => array(
				'name'        => 'Userlike (Lime Connect)',
				'group'       => 'tools',
				'category'    => 'external',
				'provider'    => 'Lime Connect (Userlike) GmbH, Im Mediapark 8, 50670 Köln, Germany',
				'privacy_url' => 'https://www.userlike.com/en/privacy-policy',
				'description' => __( 'Shows the live chat widget of Userlike (now Lime Connect).', 'graphek-cookie-consent' ),
				'transfer'    => '',
				'cookies'     => array(),
				// Widget script bucket in both URL forms used by the official plugin; other Amazon S3 content
				// is not affected.
				// phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- Blocking rule, not a remote asset.
				'hosts'       => array( 'userlike-cdn-widgets.s3-eu-west-1.amazonaws.com', 's3-eu-west-1.amazonaws.com/userlike-cdn-widgets/' ),
				'inline'      => array( 'userlike-cdn-widgets' ),
			),
			'tawk-to'               => array(
				'name'        => 'tawk.to',
				'group'       => 'tools',
				'category'    => 'external',
				'provider'    => 'tawk.to inc., 187 East Warm Springs Rd, SB298, Las Vegas, NV 89119, USA',
				'privacy_url' => 'https://www.tawk.to/privacy-policy/',
				'description' => __( 'Shows the live chat widget of tawk.to.', 'graphek-cookie-consent' ),
				'transfer'    => __( 'USA (tawk.to inc.). tawk.to inc. is certified under the EU-U.S. Data Privacy Framework.', 'graphek-cookie-consent' ),
				'cookies'     => array(
					self::cookie( 'twk_uuid_*', _x( '6 months', 'cookie duration', 'graphek-cookie-consent' ), __( 'Recognises returning visitors.', 'graphek-cookie-consent' ) ),
					self::cookie( 'twk_idm_key', _x( 'Session', 'cookie duration', 'graphek-cookie-consent' ), __( 'Registers a new visitor only once.', 'graphek-cookie-consent' ) ),
					self::cookie( 'TawkConnectionTime', _x( 'Session', 'cookie duration', 'graphek-cookie-consent' ), __( 'Prevents several tabs from connecting at the same time.', 'graphek-cookie-consent' ) ),
				),
				// Widget script of the official snippet.
				'hosts'       => array( 'embed.tawk.to' ),
				'inline'      => array( 'embed.tawk.to' ),
			),
			'intercom'              => array(
				'name'        => 'Intercom',
				'group'       => 'tools',
				'category'    => 'external',
				'provider'    => 'Intercom R&D Unlimited Company, 124 St Stephen\'s Green, Dublin 2, DC02 C628, Ireland',
				'privacy_url' => 'https://www.intercom.com/legal/privacy',
				'description' => __( 'Shows the Intercom Messenger for chat and support.', 'graphek-cookie-consent' ),
				'transfer'    => __( 'USA (Intercom, Inc.). Intercom, Inc. is certified under the EU-U.S. Data Privacy Framework.', 'graphek-cookie-consent' ),
				'cookies'     => array(
					self::cookie( 'intercom-id-*', '', __( 'Anonymous visitor identifier.', 'graphek-cookie-consent' ) ),
					self::cookie( 'intercom-session-*', _x( '7 days', 'cookie duration', 'graphek-cookie-consent' ), __( 'Keeps track of sessions and gives access to previous conversations.', 'graphek-cookie-consent' ) ),
					self::cookie( 'intercom-device-id-*', _x( '270 days', 'cookie duration', 'graphek-cookie-consent' ), __( 'Identifies the device used with the Messenger.', 'graphek-cookie-consent' ) ),
				),
				// Loader of the official Messenger snippet.
				'hosts'       => array( 'widget.intercom.io' ),
				'inline'      => array( 'widget.intercom.io/widget/' ),
			),
			'zendesk'               => array(
				'name'        => 'Zendesk Web Widget',
				'group'       => 'tools',
				'category'    => 'external',
				'provider'    => 'Zendesk, Inc., 181 Fremont Street, San Francisco, CA 94103, USA',
				'privacy_url' => 'https://www.zendesk.com/company/agreements-and-terms/privacy-notice/',
				'description' => __( 'Shows the Zendesk widget for chat and support.', 'graphek-cookie-consent' ),
				'transfer'    => __( 'USA (Zendesk, Inc.). Zendesk, Inc. is certified under the EU-U.S. Data Privacy Framework.', 'graphek-cookie-consent' ),
				'cookies'     => array(),
				// Widget snippet (ze-snippet); Zendesk help center pages are not affected.
				'hosts'       => array( 'static.zdassets.com/ekr/' ),
				'inline'      => array(),
			),
			'friendly-captcha'      => array(
				'name'        => 'Friendly Captcha',
				'group'       => 'security',
				'category'    => 'necessary',
				'provider'    => 'Friendly Captcha GmbH, Am Anger 3-5, 82237 Wörthsee, Germany',
				'privacy_url' => 'https://friendlycaptcha.com/legal/privacy-end-users/',
				'description' => __( 'Protects forms against bots with a computing puzzle. Friendly Captcha states that it needs no consent banner, so it is not blocked.', 'graphek-cookie-consent' ),
				'transfer'    => '',
				'cookies'     => array(),
				// Script packages on jsDelivr, used to recognise the service in scans. Self-hosted scripts are
				// not matched.
				// phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- Matching rule, not a remote asset.
				'hosts'       => array( 'cdn.jsdelivr.net/npm/@friendlycaptcha/', 'cdn.jsdelivr.net/npm/friendly-challenge@' ),
				'inline'      => array(),
			),
		);

		foreach ( $templates as $id => $template ) {
			$templates[ $id ] = $template + array(
				'id'     => $id,
				'group'  => 'tools',
				'paths'  => array(),
				'params' => array(),
			);
		}

		return $templates;
	}

	/**
	 * Cookie entry.
	 *
	 * @param string $name     Name, "*" as wildcard.
	 * @param string $duration Duration.
	 * @param string $purpose  Purpose.
	 * @return array<string, string>
	 */
	private static function cookie( string $name, string $duration, string $purpose ): array {
		return array(
			'name'     => $name,
			'duration' => $duration,
			'purpose'  => $purpose,
		);
	}
}
