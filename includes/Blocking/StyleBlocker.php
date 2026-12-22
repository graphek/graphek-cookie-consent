<?php
/**
 * Holds back external stylesheets and resource hints of services that need consent.
 *
 * @package Graphek\CookieConsent
 */

namespace Graphek\CookieConsent\Blocking;

use WP_HTML_Tag_Processor;

defined( 'ABSPATH' ) || exit;

/**
 * Rewrites matching <link> tags and the @import rules of <style> tags, so the browser only
 * contacts the other server after consent (src/frontend/styles.js).
 *
 * - <link>:  the URL is moved from href to data-graphek-cc-url. Covers stylesheets, preloads
 *            and connection hints (preconnect, dns-prefetch), but no icons.
 * - <style>: the URL of an @import is replaced by an empty data: URL, so the statement keeps
 *            its position, layer and media query. data-graphek-cc-imports keeps the URLs.
 *
 * Rules only apply to other hosts: the site's own stylesheets always load, unless the site
 * owner sets data-category on them. Limit: @import
 * rules inside CSS files and url(…) in CSS, e.g. fonts of @font-face, are not covered.
 */
final class StyleBlocker {

	/**
	 * Attribute that keeps the URL of a <link>. Its name must not end in "href": optimization
	 * plugins search the tag for href="…" and would load or combine the file.
	 */
	public const URL = 'data-graphek-cc-url';

	/**
	 * Attribute that keeps the @import URLs of a <style>: JSON list of url, category, service.
	 */
	public const IMPORTS = 'data-graphek-cc-imports';

	/**
	 * URL that replaces a held back @import, followed by its index in the list. Contains no
	 * characters that need quotes. Keep in sync with src/frontend/styles.js.
	 */
	private const PLACEHOLDER = 'data:text/css,graphek-cc-import-';

	/**
	 * Attributes that make optimization plugins leave a tag alone. They would drop a <link>
	 * without href or move a held back @import into a combined file, where it is never
	 * restored. Verified in the plugin sources: Autoptimize classes/autoptimizeStyles.php,
	 * LiteSpeed Cache src/optimize.cls.php.
	 */
	private const NO_OPTIMIZE = array( 'data-noptimize', 'data-no-optimize' );

	/**
	 * Link types that load a file.
	 */
	private const RESOURCES = array( 'stylesheet', 'preload', 'prefetch', 'modulepreload', 'prerender' );

	/**
	 * Link types that only prepare a connection. Their URL has no path worth matching.
	 */
	private const CONNECTIONS = array( 'preconnect', 'dns-prefetch' );

	/**
	 * One statement at the start of a stylesheet, where an import is valid: white space, a
	 * comment, a charset or layer statement, or an import (its URL is in one of the groups).
	 */
	private const STATEMENT = <<<'REGEX'
~\G(?:\s++|/\*.*?\*/|<!--|-->|@charset\s[^;{}]*;|@layer\s[^;{}]*;|@import\s*(?:url\(\s*(?:"([^"]*)"|'([^']*)'|([^"'()\s]+))\s*\)|"([^"]*)"|'([^']*)')[^;{}]*(?:;|\z))~is
REGEX;

	/**
	 * Constructor.
	 *
	 * @param Rules $rules Blocking rules.
	 */
	public function __construct( private readonly Rules $rules ) {}

	/**
	 * Holds back the current link tag if a rule matches its URL.
	 *
	 * @param WP_HTML_Tag_Processor $processor Processor positioned on a LINK tag.
	 */
	public function block_link( WP_HTML_Tag_Processor $processor ): void {
		$type = self::link_type( $processor );
		$href = trim( (string) $processor->get_attribute( 'href' ) );

		if ( '' === $type || '' === $href || self::is_excluded( $processor ) ) {
			return;
		}

		$rule = Rules::from_markup( $processor ) ?? $this->rules->match_external( $href, 'connection' === $type );

		if ( null === $rule ) {
			return;
		}

		$processor->remove_attribute( 'href' );
		// Invalid UTF-8 would be escaped to an empty attribute; such a URL is dropped.
		$processor->set_attribute( self::URL, wp_check_invalid_utf8( $href ) );
		self::keep_as_is( $processor );
		$processor->set_attribute( 'data-category', $rule['category'] );

		if ( '' !== $rule['service'] ) {
			$processor->set_attribute( 'data-service', $rule['service'] );
		}
	}

	/**
	 * Holds back the @import rules of the current style tag that match a rule.
	 *
	 * @param WP_HTML_Tag_Processor $processor Processor positioned on a STYLE tag.
	 */
	public function block_imports( WP_HTML_Tag_Processor $processor ): void {
		$imports = self::imports( $processor );

		if ( array() === $imports || self::is_excluded( $processor ) ) {
			return;
		}

		$owner = Rules::from_markup( $processor );
		$css   = $processor->get_modifiable_text();
		$held  = array();
		$shift = 0;

		foreach ( $imports as [ $url, $offset ] ) {
			$rule = $owner ?? $this->rules->match_external( trim( $url ) );

			if ( null === $rule ) {
				continue;
			}

			$placeholder = self::PLACEHOLDER . count( $held );
			$css         = substr_replace( $css, $placeholder, $offset + $shift, strlen( $url ) );
			$shift      += strlen( $placeholder ) - strlen( $url );
			$held[]      = array(
				'url'      => wp_check_invalid_utf8( trim( $url ) ),
				'category' => $rule['category'],
				'service'  => $rule['service'],
			);
		}

		$json = array() !== $held ? wp_json_encode( $held ) : false;

		if ( false !== $json && $processor->set_modifiable_text( $css ) ) {
			$processor->set_attribute( self::IMPORTS, $json );
			self::keep_as_is( $processor );
		}
	}

	/**
	 * What a link tag does: "resource" loads a file, "connection" only prepares a connection.
	 *
	 * @param WP_HTML_Tag_Processor $processor Processor positioned on a LINK tag.
	 * @return string Type, or '' for links that are not held back (icons, canonical, feeds, …).
	 */
	public static function link_type( WP_HTML_Tag_Processor $processor ): string {
		$rel = (array) preg_split( '/\s+/', strtolower( (string) $processor->get_attribute( 'rel' ) ) );

		if ( array_intersect( $rel, self::RESOURCES ) ) {
			return 'resource';
		}

		return array_intersect( $rel, self::CONNECTIONS ) ? 'connection' : '';
	}

	/**
	 * URLs of the valid @import rules of a style tag, i.e. those at its start.
	 *
	 * @param WP_HTML_Tag_Processor $processor Processor positioned on a STYLE tag.
	 * @return array<int, array{0: string, 1: int}> URL and its byte offset in the CSS. Empty
	 *         before WordPress 6.7, which cannot change the content of a style tag.
	 */
	public static function imports( WP_HTML_Tag_Processor $processor ): array {
		$css = $processor->get_modifiable_text();

		if ( false === stripos( $css, '@import' ) || ! method_exists( $processor, 'set_modifiable_text' ) ) {
			return array();
		}

		$imports = array();
		$offset  = 0;
		$length  = strlen( $css );

		while ( $offset < $length && 1 === preg_match( self::STATEMENT, $css, $match, PREG_OFFSET_CAPTURE, $offset ) ) {
			$offset += strlen( $match[0][0] );

			foreach ( array_slice( $match, 1 ) as [ $url, $position ] ) {
				if ( '' !== trim( $url ) ) {
					$imports[] = array( $url, $position );
				}
			}
		}

		return $imports;
	}

	/**
	 * Excludes the current tag from optimization plugins, which process the page later.
	 *
	 * @param WP_HTML_Tag_Processor $processor Processor.
	 */
	private static function keep_as_is( WP_HTML_Tag_Processor $processor ): void {
		foreach ( self::NO_OPTIMIZE as $attribute ) {
			$processor->set_attribute( $attribute, '1' );
		}
	}

	/**
	 * Tags that must not be touched, or already are.
	 *
	 * @param WP_HTML_Tag_Processor $processor Processor.
	 */
	private static function is_excluded( WP_HTML_Tag_Processor $processor ): bool {
		return null !== $processor->get_attribute( 'data-graphek-cc-ignore' )
			|| null !== $processor->get_attribute( self::URL )
			|| null !== $processor->get_attribute( self::IMPORTS );
	}
}
