<?php
/**
 * Neutralizes iframes of services that need consent.
 *
 * @package Graphek\CookieConsent
 */

namespace Graphek\CookieConsent\Blocking;

use WP_HTML_Tag_Processor;

defined( 'ABSPATH' ) || exit;

/**
 * Rewrites matching <iframe> tags so they only load after consent.
 *
 * The URL attributes are moved to "data-graphek-cc-<attribute>", so the browser and lazy
 * loaders find nothing to load. The iframe stays in place and receives:
 *
 * - data-graphek-cc-embed  marker for the frontend (src/frontend/embeds.js), which shows a
 *                          placeholder and restores the attributes after consent,
 * - data-category="…"      the category that must be accepted,
 * - data-service="…"       the service that must be accepted (rules of configured services).
 */
final class EmbedBlocker {

	/**
	 * Attributes that hold the URL of an iframe: the native one and those of lazy loaders.
	 * Verified sources: Elementor includes/embed.php (data-lazy-load), WP Rocket
	 * (data-lazy-src), LiteSpeed Cache and lazysizes (data-src).
	 */
	public const URL_ATTRIBUTES = array( 'src', 'data-src', 'data-lazy-src', 'data-lazy-load' );

	/**
	 * Prefix of the attributes that keep the original URLs.
	 */
	public const STASH_PREFIX = 'data-graphek-cc-';

	/**
	 * Constructor.
	 *
	 * @param Rules $rules Blocking rules.
	 */
	public function __construct( private readonly Rules $rules ) {}

	/**
	 * Blocks the current iframe tag if a rule matches one of its URLs.
	 *
	 * @param WP_HTML_Tag_Processor $processor Processor positioned on an IFRAME tag.
	 */
	public function block( WP_HTML_Tag_Processor $processor ): void {
		if ( $this->is_excluded( $processor ) ) {
			return;
		}

		$urls = array();
		$rule = null;

		foreach ( self::URL_ATTRIBUTES as $attribute ) {
			$value = $processor->get_attribute( $attribute );

			if ( is_string( $value ) && '' !== trim( $value ) ) {
				$urls[ $attribute ] = trim( $value );
				$rule             ??= $this->rules->match_url( trim( $value ) );
			}
		}

		if ( array() === $urls ) {
			return;
		}

		// A category set by the site owner takes precedence over the rules and blocks the
		// iframe even without a matching rule, like data-category on scripts.
		$owner = $this->owner_rule( $processor );
		$rule  = $owner ?? $rule;

		if ( null === $rule ) {
			return;
		}

		foreach ( $urls as $attribute => $url ) {
			$processor->remove_attribute( $attribute );

			// Invalid UTF-8 would be escaped to an empty attribute. Such a URL is dropped rather
			// than left loadable; the embed then stays empty after consent.
			if ( '' !== wp_check_invalid_utf8( $url ) ) {
				$processor->set_attribute( self::STASH_PREFIX . $attribute, $url );
			}
		}

		$processor->set_attribute( 'data-graphek-cc-embed', true );
		$processor->set_attribute( 'data-category', $rule['category'] );

		if ( '' !== $rule['service'] ) {
			$processor->set_attribute( 'data-service', $rule['service'] );
		}
	}

	/**
	 * Category and service set by the site owner in the markup.
	 *
	 * @param WP_HTML_Tag_Processor $processor Processor.
	 * @return array{category: string, service: string}|null
	 */
	private function owner_rule( WP_HTML_Tag_Processor $processor ): ?array {
		$category = $processor->get_attribute( 'data-category' );

		if ( ! is_string( $category ) || '' === trim( $category ) ) {
			return null;
		}

		$service = $processor->get_attribute( 'data-service' );

		return array(
			'category' => trim( $category ),
			'service'  => is_string( $service ) ? trim( $service ) : '',
		);
	}

	/**
	 * Iframes that must never be touched.
	 *
	 * @param WP_HTML_Tag_Processor $processor Processor.
	 */
	private function is_excluded( WP_HTML_Tag_Processor $processor ): bool {
		return null !== $processor->get_attribute( 'data-graphek-cc-ignore' )
			|| null !== $processor->get_attribute( 'data-graphek-cc-embed' )
			// With srcdoc the browser ignores src; the content is part of the page itself.
			|| null !== $processor->get_attribute( 'srcdoc' );
	}
}
