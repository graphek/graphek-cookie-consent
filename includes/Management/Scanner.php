<?php
/**
 * Checks a page of the site for scripts and iframes that run without consent.
 *
 * @package Graphek\CookieConsent
 */

namespace Graphek\CookieConsent\Management;

use Graphek\CookieConsent\Blocking\EmbedBlocker;
use Graphek\CookieConsent\Blocking\Rules;
use Graphek\CookieConsent\Blocking\ScriptBlocker;
use Graphek\CookieConsent\Blocking\StyleBlocker;
use Graphek\CookieConsent\Services\Services;
use Graphek\CookieConsent\Services\Templates;
use Graphek\CookieConsent\Settings\Settings;
use WP_Error;
use WP_HTML_Tag_Processor;
use WP_Http;

defined( 'ABSPATH' ) || exit;

/**
 * Reads the page as an anonymous visitor gets it (after this plugin blocked what it
 * knows) and lists blocked items and external scripts and iframes that still load before
 * consent, with the matching service template if there is one. Other external resources
 * (stylesheets, fonts, images, media, connections) are listed under "resources": they
 * transfer the visitor's IP address to the provider. Those a service could hold back name
 * the matching template.
 */
final class Scanner {

	/**
	 * Hosts of web font services: listed as fonts, which can usually be hosted locally.
	 */
	// phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- Compared with the URLs found on a page, nothing is loaded.
	private const FONT_HOSTS = array( 'fonts.googleapis.com', 'fonts.gstatic.com', 'use.typekit.net', 'p.typekit.net', 'fonts.bunny.net', 'use.fontawesome.com', 'kit.fontawesome.com' );

	/**
	 * Host of the site.
	 *
	 * @var string
	 */
	private string $site_host;

	/**
	 * Rules of the configured services in strictly necessary categories, for the current scan.
	 * Their scripts run without consent on purpose.
	 *
	 * @var Rules|null
	 */
	private ?Rules $necessary = null;

	/**
	 * Constructor.
	 *
	 * @param Settings|null $settings Settings, to tell services in strictly necessary
	 *                                categories apart; without them every external item counts.
	 */
	public function __construct( private readonly ?Settings $settings = null ) {
		$this->site_host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
	}

	/**
	 * Loads a page of this site and scans it.
	 *
	 * Only URLs on the host of the site are loaded, so the scan cannot be used to send
	 * requests elsewhere.
	 *
	 * @param string $url Absolute URL on this site, or a path such as /contact/. Empty: home page.
	 * @return array<string, mixed>|WP_Error Result of scan().
	 */
	public function scan_url( string $url = '' ) {
		$url = '' === $url ? home_url( '/' ) : ( str_starts_with( $url, '/' ) && ! str_starts_with( $url, '//' ) ? home_url( $url ) : $url );

		// All requests together stay below the usual PHP time limit of 30 seconds.
		$deadline = microtime( true ) + 25;

		// Redirects are followed by hand, so each target is checked like the first URL.
		for ( $redirects = 0; ; $redirects++ ) {
			if ( ! $this->is_own_page( $url ) ) {
				return new WP_Error( 'graphek_cc_foreign_url', __( 'Only pages of this site can be scanned.', 'graphek-cookie-consent' ) );
			}

			$timeout = (int) floor( $deadline - microtime( true ) );
			if ( $timeout < 1 ) {
				return new WP_Error( 'graphek_cc_scan_failed', __( 'The page took too long to load.', 'graphek-cookie-consent' ) );
			}

			$response = wp_remote_get(
				$url,
				array(
					'timeout'     => min( 20, $timeout ),
					'redirection' => 0,
					'headers'     => array( 'Cache-Control' => 'no-cache' ),
				)
			);

			if ( is_wp_error( $response ) ) {
				return $response;
			}

			$status   = (int) wp_remote_retrieve_response_code( $response );
			$location = (string) wp_remote_retrieve_header( $response, 'location' );

			if ( $status < 300 || $status >= 400 || '' === $location || $redirects >= 3 ) {
				break;
			}

			$url = WP_Http::make_absolute_url( $location, $url );
		}//end for

		if ( $status < 200 || $status >= 300 ) {
			/* translators: %d: HTTP status code. */
			return new WP_Error( 'graphek_cc_scan_failed', sprintf( __( 'The page returned HTTP status %d.', 'graphek-cookie-consent' ), $status ) );
		}

		return array( 'url' => $url ) + $this->scan( (string) wp_remote_retrieve_body( $response ) );
	}

	/**
	 * Scans HTML as delivered to visitors.
	 *
	 * @param string $html HTML.
	 * @return array{banner: bool, settings_link: bool, blocked: array<int, array<string, string>>, unblocked: array<int, array<string, string>>, necessary: array<int, array<string, string>>, resources: array<int, array<string, string>>}
	 */
	public function scan( string $html ): array {
		$templates       = $this->template_rules();
		$this->necessary = $this->necessary_rules();
		$processor       = new WP_HTML_Tag_Processor( $html );
		$result          = array(
			'banner'        => false,
			// An element that reopens the settings, as matched by src/frontend/index.js.
			'settings_link' => false,
			'blocked'       => array(),
			'unblocked'     => array(),
			// Items of services in strictly necessary categories: not blocked on purpose.
			'necessary'     => array(),
			// Other external resources, each URL once; with template if a service could hold
			// them back.
			'resources'     => array(),
		);
		$resources = array();

		while ( $processor->next_tag() ) {
			$tag = $processor->get_tag();

			if ( ! $result['settings_link'] && self::opens_settings( $processor, $tag ) ) {
				$result['settings_link'] = true;
			}

			if ( 'SCRIPT' === $tag ) {
				$this->script( $processor, $templates, $result );
			} elseif ( 'IFRAME' === $tag ) {
				$this->iframe( $processor, $templates, $result );
			} else {
				array_push( $result['blocked'], ...$this->held_back( $processor, $tag ) );

				$blockable = self::blockable( $processor, $tag );

				foreach ( $this->resources( $processor, $tag ) as $url => $kind ) {
					$url       = (string) $url;
					$can_wait  = in_array( $url, $blockable, true );
					$necessary = $can_wait ? $this->necessary?->match_external( $url ) : null;

					if ( null !== $necessary ) {
						$item = $this->item( $kind, $url, $necessary['category'], $necessary['service'] );

						if ( ! in_array( $item, $result['necessary'], true ) ) {
							$result['necessary'][] = $item;
						}
						continue;
					}

					$template = $can_wait ? $templates->match_external( $url )['service'] ?? '' : '';

					$resources[ $url ] ??= $this->item( $kind, $url, '', '', $template );
				}
			}//end if
		}//end while

		$result['resources'] = array_values( $resources );

		return $result;
	}

	/**
	 * Whether a tag reopens the settings dialog: the selectors of src/frontend/index.js
	 * (OPEN_SETTINGS_SELECTOR), i.e. the shortcode, the class and links to #cookie-settings
	 * or to the anchors of CCM19 (#CCM.openWidget, #ccm19-cookie-einstellungen).
	 * Limits: links inside <noscript> or <template> count as well; links created by scripts
	 * and own calls of CookieConsent.showPreferences() are not seen.
	 *
	 * @param WP_HTML_Tag_Processor $processor Processor on a tag.
	 * @param string                $tag       Tag name.
	 */
	private static function opens_settings( WP_HTML_Tag_Processor $processor, string $tag ): bool {
		if ( 'show-preferencesModal' === $processor->get_attribute( 'data-cc' ) ) {
			return true;
		}

		if ( $processor->has_class( 'graphek-cc-settings-link' ) || $processor->has_class( 'cookie_settings' ) ) {
			return true;
		}

		if ( 'A' !== $tag ) {
			return false;
		}

		$href = (string) $processor->get_attribute( 'href' );

		foreach ( array( '#cookie-settings', '#CCM.openWidget', '#ccm19-cookie-einstellungen' ) as $fragment ) {
			if ( str_ends_with( $href, $fragment ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Stylesheets and resource hints of a tag that wait for consent (see StyleBlocker).
	 *
	 * @param WP_HTML_Tag_Processor $processor Processor on a tag.
	 * @param string                $tag       Tag name.
	 * @return array<int, array<string, string>> Items.
	 */
	private function held_back( WP_HTML_Tag_Processor $processor, string $tag ): array {
		if ( 'LINK' === $tag ) {
			$url = $processor->get_attribute( StyleBlocker::URL );

			return is_string( $url ) ? array(
				$this->item( self::kind( $url, self::link_kind( $processor ) ), $url, (string) $processor->get_attribute( 'data-category' ), (string) $processor->get_attribute( 'data-service' ) ),
			) : array();
		}

		$imports = 'STYLE' === $tag ? json_decode( (string) $processor->get_attribute( StyleBlocker::IMPORTS ), true ) : null;
		$items   = array();

		foreach ( is_array( $imports ) ? $imports : array() as $import ) {
			if ( is_array( $import ) && is_string( $import['url'] ?? null ) ) {
				$items[] = $this->item( self::kind( $import['url'], 'stylesheet' ), $import['url'], (string) ( $import['category'] ?? '' ), (string) ( $import['service'] ?? '' ) );
			}
		}

		return $items;
	}

	/**
	 * URLs of a tag that a service could hold back: files of <link> and @import rules at the
	 * start of <style>. Connection hints are left out: the host alone does not tell which
	 * service they belong to.
	 *
	 * @param WP_HTML_Tag_Processor $processor Processor on a tag.
	 * @param string                $tag       Tag name.
	 * @return array<int, string>
	 */
	private static function blockable( WP_HTML_Tag_Processor $processor, string $tag ): array {
		$urls = array();

		if ( 'LINK' === $tag && 'resource' === StyleBlocker::link_type( $processor ) ) {
			$urls = array( (string) $processor->get_attribute( 'href' ) );
		} elseif ( 'STYLE' === $tag ) {
			$urls = array_column( StyleBlocker::imports( $processor ), 0 );
		}

		return array_map( static fn( string $url ): string => html_entity_decode( trim( $url ), ENT_QUOTES | ENT_HTML5 ), $urls );
	}

	/**
	 * Kind of a link tag: stylesheet, connection, font, image, media, other; '' if the
	 * browser loads nothing for it.
	 *
	 * @param WP_HTML_Tag_Processor $processor Processor on a LINK tag.
	 */
	private static function link_kind( WP_HTML_Tag_Processor $processor ): string {
		$rel = (array) preg_split( '/\s+/', strtolower( (string) $processor->get_attribute( 'rel' ) ), -1, PREG_SPLIT_NO_EMPTY );
		$as  = array(
			'font'  => 'font',
			'style' => 'stylesheet',
			'image' => 'image',
			'audio' => 'media',
			'video' => 'media',
			'track' => 'media',
		);

		return match ( true ) {
			in_array( 'stylesheet', $rel, true ) => 'stylesheet',
			'connection' === StyleBlocker::link_type( $processor ) => 'connection',
			'resource' === StyleBlocker::link_type( $processor ) => $as[ strtolower( (string) $processor->get_attribute( 'as' ) ) ] ?? 'other',
			// icon, apple-touch-icon(-precomposed), mask-icon.
			array() !== array_filter( $rel, static fn( string $token ): bool => str_ends_with( $token, 'icon' ) || str_starts_with( $token, 'apple-touch-icon' ) ) => 'image',
			default => '',
		};
	}

	/**
	 * Kind of a resource: everything from a web font service is a font.
	 *
	 * @param string $url  URL.
	 * @param string $kind Kind by markup.
	 */
	private static function kind( string $url, string $kind ): string {
		$host = strtolower( (string) wp_parse_url( str_starts_with( $url, '//' ) ? 'https:' . $url : $url, PHP_URL_HOST ) );

		return in_array( $host, self::FONT_HOSTS, true ) ? 'font' : $kind;
	}

	/**
	 * External resources of a tag other than scripts and iframes.
	 *
	 * @param WP_HTML_Tag_Processor $processor Processor on a tag.
	 * @param string                $tag       Tag name.
	 * @return array<string, string> Kind (stylesheet, font, image, media, connection, other) by URL.
	 */
	private function resources( WP_HTML_Tag_Processor $processor, string $tag ): array {
		$found = array();
		$add   = function ( string $url, string $kind ) use ( &$found ): void {
			$url = html_entity_decode( trim( $url ), ENT_QUOTES | ENT_HTML5 );

			if ( '' !== $url && $this->is_external( $url ) && ! isset( $found[ $url ] ) ) {
				$found[ $url ] = self::kind( $url, $kind );
			}
		};

		if ( null !== $processor->get_attribute( 'data-graphek-cc-ignore' ) ) {
			return $found;
		}

		switch ( $tag ) {
			case 'LINK':
				$kind = self::link_kind( $processor );

				if ( '' !== $kind ) {
					$add( (string) $processor->get_attribute( 'href' ), $kind );
				}
				break;

			case 'IMG':
			case 'SOURCE':
			case 'VIDEO':
			case 'AUDIO':
			case 'TRACK':
				$kind = 'IMG' === $tag || null !== $processor->get_attribute( 'srcset' ) ? 'image' : 'media';

				// Lazy loading plugins keep the URL in data attributes until the element is visible.
				foreach ( array( 'src', 'data-src', 'data-lazy-src' ) as $attribute ) {
					$add( (string) $processor->get_attribute( $attribute ), $kind );
				}
				foreach ( array( 'srcset', 'data-srcset' ) as $attribute ) {
					foreach ( self::srcset_urls( (string) $processor->get_attribute( $attribute ) ) as $url ) {
						$add( $url, $kind );
					}
				}
				$add( (string) $processor->get_attribute( 'poster' ), 'image' );
				break;

			case 'EMBED':
				$add( (string) $processor->get_attribute( 'src' ), 'other' );
				break;

			case 'OBJECT':
				$add( (string) $processor->get_attribute( 'data' ), 'other' );
				break;

			case 'STYLE':
				foreach ( self::css_urls( $processor->get_modifiable_text(), 'other' ) as $url => $kind ) {
					$add( (string) $url, $kind );
				}
				break;
		}//end switch

		// Inline styles, e.g. background images.
		foreach ( self::css_urls( (string) $processor->get_attribute( 'style' ), 'image' ) as $url => $kind ) {
			$add( (string) $url, $kind );
		}

		return $found;
	}

	/**
	 * URLs of a srcset attribute. A URL may contain commas (image CDNs); a candidate ends at
	 * whitespace, its descriptor at the next comma (HTML standard).
	 *
	 * @param string $srcset Attribute value.
	 * @return array<int, string>
	 */
	private static function srcset_urls( string $srcset ): array {
		$urls = array();
		$rest = $srcset;

		while ( preg_match( '/^[\s,]*(\S+)/', $rest, $match ) ) {
			$url  = rtrim( $match[1], ',' );
			$rest = (string) substr( $rest, strlen( $match[0] ) );

			// Without trailing comma, a descriptor follows up to the next comma.
			if ( $url === $match[1] ) {
				$comma = strpos( $rest, ',' );
				$rest  = false === $comma ? '' : substr( $rest, $comma + 1 );
			}

			$urls[] = $url;
		}

		return $urls;
	}

	/**
	 * Absolute URLs in CSS: @import "…" (stylesheets) and url(…), whose kind follows the
	 * file extension.
	 *
	 * @param string $css     CSS.
	 * @param string $fallback Kind of url(…) with an unknown extension.
	 * @return array<string, string> Kind by URL.
	 */
	private static function css_urls( string $css, string $fallback ): array {
		if ( ! str_contains( $css, '//' ) ) {
			return array();
		}

		preg_match_all( '~(url\(\s*|@import\s*(?:url\(\s*)?)(?|"\s*((?:https?:)?//[^"]+)"|\'\s*((?:https?:)?//[^\']+)\'|((?:https?:)?//[^"\')\s]+))~i', $css, $found, PREG_SET_ORDER );

		$urls = array();
		foreach ( $found as $match ) {
			$url       = trim( $match[2] );
			$path      = (string) wp_parse_url( str_starts_with( $url, '//' ) ? 'https:' . $url : $url, PHP_URL_PATH );
			$extension = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );

			$urls[ $url ] ??= match ( true ) {
				str_starts_with( strtolower( $match[1] ), '@import' ), 'css' === $extension => 'stylesheet',
				in_array( $extension, array( 'woff2', 'woff', 'ttf', 'otf', 'eot' ), true ) => 'font',
				in_array( $extension, array( 'png', 'jpg', 'jpeg', 'gif', 'webp', 'avif', 'svg', 'ico' ), true ) => 'image',
				default => $fallback,
			};
		}

		return $urls;
	}

	/**
	 * Classifies a script.
	 *
	 * @param WP_HTML_Tag_Processor $processor Processor on a SCRIPT tag.
	 * @param Rules                 $templates Rules of the service templates.
	 * @param array<string, mixed>  $result    Result, changed in place.
	 */
	private function script( WP_HTML_Tag_Processor $processor, Rules $templates, array &$result ): void {
		$id = (string) $processor->get_attribute( 'id' );

		if ( str_starts_with( $id, 'graphek-cookie-consent' ) ) {
			$result['banner'] = true;
			return;
		}

		$type     = strtolower( trim( (string) $processor->get_attribute( 'type' ) ) );
		$category = $processor->get_attribute( 'data-category' );

		if ( 'text/plain' === $type && is_string( $category ) ) {
			$src                 = trim( (string) ( $processor->get_attribute( 'src' ) ?? $processor->get_attribute( 'data-src' ) ) );
			$result['blocked'][] = $this->item( 'script', '' !== $src ? $src : 'inline', $category, (string) $processor->get_attribute( 'data-service' ) );
			return;
		}

		// Scripts delayed by performance plugins still run without consent after the first
		// interaction, so they count like regular scripts.
		$script = ScriptBlocker::javascript( $processor );

		if ( null === $script || null !== $processor->get_attribute( 'data-graphek-cc-ignore' ) ) {
			return;
		}

		$src = $script['src'];

		if ( '' === $src ) {
			// Inline scripts are only reported when a template or a necessary service
			// recognizes them.
			$text      = $processor->get_modifiable_text();
			$match     = $templates->match_inline( $text );
			$necessary = $this->necessary?->match_inline( $text );

			if ( null !== $match || null !== $necessary ) {
				$this->unblocked( $result, 'script', 'inline', $match['service'] ?? '', $necessary );
			}
			return;
		}

		if ( $this->is_external( $src ) ) {
			$this->unblocked( $result, 'script', $src, $templates->match_url( $src )['service'] ?? '', $this->necessary?->match_url( $src ) );
		}
	}

	/**
	 * Classifies an iframe.
	 *
	 * @param WP_HTML_Tag_Processor $processor Processor on an IFRAME tag.
	 * @param Rules                 $templates Rules of the service templates.
	 * @param array<string, mixed>  $result    Result, changed in place.
	 */
	private function iframe( WP_HTML_Tag_Processor $processor, Rules $templates, array &$result ): void {
		if ( null !== $processor->get_attribute( 'data-graphek-cc-embed' ) ) {
			$src = '';

			foreach ( EmbedBlocker::URL_ATTRIBUTES as $attribute ) {
				$src = '' !== $src ? $src : trim( (string) $processor->get_attribute( EmbedBlocker::STASH_PREFIX . $attribute ) );
			}

			$result['blocked'][] = $this->item( 'iframe', $src, (string) $processor->get_attribute( 'data-category' ), (string) $processor->get_attribute( 'data-service' ) );
			return;
		}

		if ( null !== $processor->get_attribute( 'data-graphek-cc-ignore' ) ) {
			return;
		}

		// Lazy loading plugins keep the URL in data attributes until the iframe is visible.
		foreach ( EmbedBlocker::URL_ATTRIBUTES as $attribute ) {
			$src = trim( (string) $processor->get_attribute( $attribute ) );

			if ( '' !== $src && $this->is_external( $src ) ) {
				$this->unblocked( $result, 'iframe', $src, $templates->match_url( $src )['service'] ?? '', $this->necessary?->match_url( $src ) );
				return;
			}
		}
	}

	/**
	 * Adds a script or iframe that loads without consent: under "necessary" if a configured service in
	 * a strictly necessary category covers it, otherwise under "unblocked".
	 *
	 * @param array<string, mixed>       $result    Result, changed in place.
	 * @param string                     $tag       script or iframe.
	 * @param string                     $url       URL or "inline".
	 * @param string                     $template  Template that would block it.
	 * @param array<string, string>|null $necessary Matching rule of a necessary service.
	 */
	private function unblocked( array &$result, string $tag, string $url, string $template, ?array $necessary ): void {
		if ( null !== $necessary ) {
			$result['necessary'][] = $this->item( $tag, $url, $necessary['category'], $necessary['service'] );
			return;
		}

		$result['unblocked'][] = $this->item( $tag, $url, '', '', $template );
	}

	/**
	 * Rules of the active services in strictly necessary categories.
	 */
	private function necessary_rules(): ?Rules {
		if ( null === $this->settings ) {
			return null;
		}

		$settings  = $this->settings->get();
		$read_only = array_column( $settings['categories'], 'read_only', 'id' );
		$rules     = array();

		foreach ( Services::active( $settings ) as $service ) {
			if ( ! empty( $read_only[ $service['category'] ] ) ) {
				$rules[] = array(
					'category' => $service['category'],
					'service'  => $service['id'],
					'hosts'    => $service['hosts'],
					'paths'    => $service['paths'],
					'inline'   => $service['inline'],
				);
			}
		}

		return new Rules( $rules, $this->site_host );
	}

	/**
	 * One entry of the result.
	 *
	 * @param string $tag      script, iframe or the kind of a resource.
	 * @param string $url      URL or "inline".
	 * @param string $category Category it waits for (blocked items).
	 * @param string $service  Service it waits for (blocked items).
	 * @param string $template Template that would block it (items that load).
	 * @return array<string, string>
	 */
	private function item( string $tag, string $url, string $category, string $service, string $template = '' ): array {
		return array_filter(
			array(
				'tag'      => $tag,
				'url'      => html_entity_decode( $url, ENT_QUOTES | ENT_HTML5 ),
				'category' => $category,
				'service'  => $service,
				'template' => $template,
			),
			static fn( string $value ): bool => '' !== $value
		);
	}

	/**
	 * Whether a URL is a page of this site: same scheme family, host and port as the home URL.
	 *
	 * @param string $url Absolute URL.
	 */
	private function is_own_page( string $url ): bool {
		$parts = wp_parse_url( $url );
		$home  = wp_parse_url( home_url() );

		return is_array( $parts ) && is_array( $home )
			&& in_array( $parts['scheme'] ?? '', array( 'http', 'https' ), true )
			&& strtolower( $parts['host'] ?? '' ) === $this->site_host
			&& ( $parts['port'] ?? null ) === ( $home['port'] ?? null )
			&& ! isset( $parts['user'] ) && ! isset( $parts['pass'] );
	}

	/**
	 * Whether a URL points to another host than the site and its subdomains.
	 *
	 * @param string $src URL as found in the attribute.
	 */
	private function is_external( string $src ): bool {
		$src  = html_entity_decode( $src, ENT_QUOTES | ENT_HTML5 );
		$host = strtolower( (string) wp_parse_url( str_starts_with( $src, '//' ) ? 'https:' . $src : $src, PHP_URL_HOST ) );

		// The domain without www: on www.example.com, example.com and cdn.example.com are own.
		$domain = str_starts_with( $this->site_host, 'www.' ) ? substr( $this->site_host, 4 ) : $this->site_host;

		return '' !== $host && $host !== $domain && ! str_ends_with( $host, '.' . $domain );
	}

	/**
	 * Blocking rules of all templates; the service of a match is the template ID.
	 */
	private function template_rules(): Rules {
		$rules = array();

		foreach ( Templates::all() as $id => $template ) {
			$rules[] = array(
				'category' => 'template',
				'service'  => (string) $id,
				'hosts'    => (array) ( $template['hosts'] ?? array() ),
				'paths'    => array(),
				'inline'   => (array) ( $template['inline'] ?? array() ),
			);
		}

		return new Rules( $rules, $this->site_host );
	}
}
