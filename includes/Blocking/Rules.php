<?php
/**
 * Blocking rules and URL matching.
 *
 * @package Graphek\CookieConsent
 */

namespace Graphek\CookieConsent\Blocking;

defined( 'ABSPATH' ) || exit;

/**
 * Validated blocking rules. Decides which category and service a script or embed belongs to.
 */
final class Rules {

	/**
	 * Validated rules.
	 *
	 * @var array<int, array{category: string, service: string, hosts: array<int, array{0: string, 1: string}>, paths: array<int, string>, inline: array<int, string>}>
	 */
	private array $rules;

	/**
	 * Host of the site, for path rules on same-origin URLs.
	 *
	 * @var string
	 */
	private string $site_host;

	/**
	 * Constructor.
	 *
	 * @param array<int, mixed> $rules     Rules, see normalize_rules().
	 * @param string            $site_host Host of the site; absolute URLs on it are matched by path rules.
	 */
	public function __construct( array $rules, string $site_host = '' ) {
		$this->site_host = strtolower( $site_host );
		$this->rules     = $this->normalize_rules( $rules );
	}

	/**
	 * Whether there is anything to block.
	 */
	public function is_empty(): bool {
		return array() === $this->rules;
	}

	/**
	 * Finds the rule for a URL (script or iframe source).
	 *
	 * If several rules match, the most specific one applies: the longest host (a leading
	 * "www." does not count), then the longest path. So a service for "example.com/widget" gets its script even if another service that
	 * covers all of "example.com" comes first. Otherwise the order decides.
	 *
	 * @param string $src URL as found in the attribute (HTML entities are decoded).
	 * @return array{category: string, service: string}|null Matching rule or null.
	 */
	public function match_url( string $src ): ?array {
		$url   = html_entity_decode( $src, ENT_QUOTES | ENT_HTML5 );
		$url   = str_starts_with( $url, '//' ) ? 'https:' . $url : $url;
		$host  = wp_parse_url( $url, PHP_URL_HOST );
		$host  = is_string( $host ) ? strtolower( $host ) : '';
		$path  = wp_parse_url( $url, PHP_URL_PATH );
		$path  = is_string( $path ) ? strtolower( $path ) : '';
		$query = wp_parse_url( $url, PHP_URL_QUERY );
		$query = is_string( $query ) ? explode( '&', strtolower( $query ) ) : array();

		// Path rules apply to root-relative URLs and to absolute URLs on the site itself.
		$same_origin = ( '' === $host && str_starts_with( $url, '/' ) ) || ( '' !== $host && $host === $this->site_host );

		// Root-relative URLs belong to the site host, so host rules for it apply as well.
		if ( '' === $host && $same_origin ) {
			$host = $this->site_host;
		}

		$best        = null;
		$specificity = array( -1, -1 );

		foreach ( $this->rules as $rule ) {
			$matches = array();

			if ( '' !== $host ) {
				foreach ( $rule['hosts'] as [ $rule_host, $rule_path ] ) {
					if ( ( $host === $rule_host || str_ends_with( $host, '.' . $rule_host ) ) && self::matches_path( $path, $query, $rule_path ) ) {
						$matches[] = array( self::host_length( $rule_host ), strlen( $rule_path ) );
					}
				}
			}

			if ( $same_origin ) {
				foreach ( $rule['paths'] as $rule_path ) {
					if ( str_starts_with( $path, $rule_path ) ) {
						$matches[] = array( self::host_length( $host ), strlen( $rule_path ) );
					}
				}
			}

			foreach ( $matches as $candidate ) {
				if ( $candidate > $specificity ) {
					$best        = $rule;
					$specificity = $candidate;
				}
			}
		}//end foreach

		return $best;
	}

	/**
	 * Length of a host without a leading "www.": "www.example.com" is the same site as
	 * "example.com", not a more specific one.
	 *
	 * @param string $host Lowercase host.
	 */
	private static function host_length( string $host ): int {
		return strlen( $host ) - ( str_starts_with( $host, 'www.' ) ? 4 : 0 );
	}

	/**
	 * Whether a URL path and query match the path part of a host rule.
	 *
	 * "/gtm.js?id=gtm-" requires the path to start with "/gtm.js" and one query parameter,
	 * in any position, to start with "id=gtm-". A "*" within the path stands for any
	 * characters except a slash, e.g. "/v*.0/embed" for "/v27.0/embed".
	 *
	 * @param string             $path      Lowercase URL path.
	 * @param array<int, string> $query     Lowercase query parameters ("key=value").
	 * @param string             $rule_path Path part of the rule.
	 */
	private static function matches_path( string $path, array $query, string $rule_path ): bool {
		[ $rule_path, $rule_query ] = array_pad( explode( '?', $rule_path, 2 ), 2, '' );

		if ( str_contains( $rule_path, '*' ) ) {
			$pattern = '#^' . str_replace( '\*', '[^/]*', preg_quote( $rule_path, '#' ) ) . '#';

			if ( 1 !== preg_match( $pattern, $path ) ) {
				return false;
			}
		} elseif ( ! str_starts_with( $path, $rule_path ) ) {
			return false;
		}

		if ( '' === $rule_query ) {
			return true;
		}

		foreach ( $query as $parameter ) {
			if ( str_starts_with( $parameter, $rule_query ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Finds the rule for an inline script.
	 *
	 * @param string $code Script content.
	 * @return array{category: string, service: string}|null Matching rule or null.
	 */
	public function match_inline( string $code ): ?array {
		if ( '' === trim( $code ) ) {
			return null;
		}

		foreach ( $this->rules as $rule ) {
			foreach ( $rule['inline'] as $needle ) {
				if ( str_contains( $code, $needle ) ) {
					return $rule;
				}
			}
		}

		return null;
	}

	/**
	 * Validates rules and splits host patterns into host and optional path part.
	 *
	 * Rule keys:
	 * - category (required): category that must be accepted.
	 * - service: service that must be accepted (sets data-service).
	 * - hosts: "example.com" (host and all subdomains) or "example.com/path" (additionally
	 *   requires the URL path to start with it). A "?" part requires a query parameter in any
	 *   position to start with it, e.g. "example.com/tag.js?id=g-". A "*" within the path
	 *   stands for any characters except a slash, e.g. "example.com/v*.0/embed".
	 *   Rules that would match every script of the site itself (its host or a parent domain
	 *   without a path or only with "*") are dropped.
	 * - paths: path prefixes for root-relative or same-origin URLs, e.g. "/matomo/".
	 * - inline: substrings that identify inline scripts.
	 *
	 * @param array<int, mixed> $rules Raw rules.
	 * @return array<int, array{category: string, service: string, hosts: array<int, array{0: string, 1: string}>, paths: array<int, string>, inline: array<int, string>}>
	 */
	private function normalize_rules( array $rules ): array {
		$normalized = array();

		foreach ( $rules as $rule ) {
			if ( ! is_array( $rule ) || empty( $rule['category'] ) || ! is_string( $rule['category'] ) ) {
				continue;
			}

			$hosts = array();
			foreach ( (array) ( $rule['hosts'] ?? array() ) as $pattern ) {
				$pattern = strtolower( trim( (string) $pattern ) );
				$pattern = (string) preg_replace( '#^(https?:)?//#', '', $pattern );
				$slash   = strpos( $pattern, '/' );
				// URLs carry no port in the host part, so a port in the rule is ignored.
				$host = (string) preg_replace( '/:\d+$/', '', false === $slash ? $pattern : substr( $pattern, 0, $slash ) );
				$path = false === $slash ? '' : rtrim( substr( $pattern, $slash ), '*' );

				$covers_site = '' !== $this->site_host
					&& ( $this->site_host === $host || str_ends_with( $this->site_host, '.' . $host ) )
					&& '' === str_replace( array( '/', '*' ), '', $path );

				if ( '' !== $host && ! $covers_site ) {
					$hosts[] = array( $host, $path );
				}
			}

			$paths = array();
			foreach ( (array) ( $rule['paths'] ?? array() ) as $path ) {
				$path = strtolower( trim( (string) $path ) );

				// Only root-relative prefixes; "/" alone would block every local script.
				if ( str_starts_with( $path, '/' ) && ! str_starts_with( $path, '//' ) && strlen( $path ) > 1 ) {
					$paths[] = $path;
				}
			}

			$service = isset( $rule['service'] ) && is_string( $rule['service'] ) ? sanitize_key( $rule['service'] ) : '';

			$inline = array_values(
				array_filter(
					array_map( 'strval', (array) ( $rule['inline'] ?? array() ) ),
					static fn( string $needle ): bool => '' !== trim( $needle )
				)
			);

			if ( array() !== $hosts || array() !== $paths || array() !== $inline ) {
				$normalized[] = array(
					'category' => $rule['category'],
					'service'  => $service,
					'hosts'    => $hosts,
					'paths'    => $paths,
					'inline'   => $inline,
				);
			}
		}//end foreach

		return $normalized;
	}
}
