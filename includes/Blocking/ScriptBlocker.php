<?php
/**
 * Neutralizes scripts of services that need consent.
 *
 * @package Graphek\CookieConsent
 */

namespace Graphek\CookieConsent\Blocking;

use WP_HTML_Tag_Processor;

defined( 'ABSPATH' ) || exit;

/**
 * Rewrites matching <script> tags so they only run after consent.
 *
 * A blocked script keeps its position in the document and receives the attributes that
 * orestbida/cookieconsent evaluates on CookieConsent.run():
 *
 * - type="text/plain"   the browser neither fetches nor executes it,
 * - data-category="…"   the category that must be accepted,
 * - data-service="…"    the service that must be accepted (rules of configured services),
 * - data-src="…"        the original URL (the library restores it as src),
 * - data-type="…"       the original type if it was not plain JavaScript (e.g. "module").
 *
 * Scripts are never removed from the DOM. The document is walked by PageBlocker.
 */
final class ScriptBlocker {

	/**
	 * Script types that browsers execute as classic JavaScript.
	 */
	private const JS_TYPES = array(
		'',
		'text/javascript',
		'application/javascript',
		'application/ecmascript',
		'text/ecmascript',
		'module',
	);

	/**
	 * Types that performance plugins use to delay scripts, mapped to the attribute that holds
	 * the original URL and the one that holds the original type. Verified in the plugin sources:
	 * WP Rocket inc/Engine/Optimization/DelayJS/HTML.php, LiteSpeed Cache src/optimize.cls.php.
	 */
	private const DELAYED_TYPES = array(
		'rocketlazyloadscript'      => array( 'data-rocket-src', 'data-rocket-type' ),
		'text/rocketlazyloadscript' => array( 'data-rocket-src', 'data-rocket-type' ),
		'litespeed/javascript'      => array( 'data-src', '' ),
	);

	/**
	 * Constructor.
	 *
	 * @param Rules $rules Blocking rules.
	 */
	public function __construct( private readonly Rules $rules ) {}

	/**
	 * Blocks the current script tag if a rule matches.
	 *
	 * @param WP_HTML_Tag_Processor $processor Processor positioned on a SCRIPT tag.
	 */
	public function block( WP_HTML_Tag_Processor $processor ): void {
		if ( $this->is_excluded( $processor ) ) {
			return;
		}

		$script = self::javascript( $processor );

		if ( null === $script ) {
			return;
		}

		[ 'type' => $original_type, 'src' => $src, 'src_attr' => $src_attr, 'type_attr' => $type_attr ] = $script;

		$rule = '' !== $src ? $this->rules->match_url( $src ) : $this->rules->match_inline( $processor->get_modifiable_text() );

		if ( null === $rule ) {
			return;
		}

		$processor->set_attribute( 'type', 'text/plain' );
		$processor->set_attribute( 'data-category', $rule['category'] );

		if ( '' !== $rule['service'] ) {
			$processor->set_attribute( 'data-service', $rule['service'] );
		}

		if ( 'module' === $original_type ) {
			$processor->set_attribute( 'data-type', 'module' );
		}

		if ( '' !== $type_attr ) {
			$processor->remove_attribute( $type_attr );
		}

		// The library loads data-src. Invalid UTF-8 would be escaped to an empty attribute,
		// so such a URL stays in src (still inert because of type="text/plain").
		if ( '' !== $src && '' !== wp_check_invalid_utf8( $src ) ) {
			if ( 'data-src' !== $src_attr ) {
				$processor->remove_attribute( $src_attr );
			}
			$processor->set_attribute( 'data-src', $src );
		}
	}

	/**
	 * The JavaScript a script tag runs, also when a performance plugin delays it.
	 *
	 * @param WP_HTML_Tag_Processor $processor Processor positioned on a SCRIPT tag.
	 * @return array{type: string, src: string, src_attr: string, type_attr: string}|null Original
	 *         type and URL ('' for inline) and the attributes holding them; null if the tag
	 *         holds no JavaScript.
	 */
	public static function javascript( WP_HTML_Tag_Processor $processor ): ?array {
		$type      = strtolower( trim( (string) $processor->get_attribute( 'type' ) ) );
		$src_attr  = 'src';
		$type_attr = '';

		if ( isset( self::DELAYED_TYPES[ $type ] ) ) {
			[ $src_attr, $type_attr ] = self::DELAYED_TYPES[ $type ];
			$type                     = '' !== $type_attr ? strtolower( trim( (string) $processor->get_attribute( $type_attr ) ) ) : '';
		}

		if ( ! in_array( $type, self::JS_TYPES, true ) ) {
			return null;
		}

		$src = $processor->get_attribute( $src_attr );

		return array(
			'type'      => $type,
			'src'       => is_string( $src ) ? trim( $src ) : '',
			'src_attr'  => $src_attr,
			'type_attr' => $type_attr,
		);
	}

	/**
	 * Scripts that must never be touched.
	 *
	 * @param WP_HTML_Tag_Processor $processor Processor.
	 */
	private function is_excluded( WP_HTML_Tag_Processor $processor ): bool {
		// Already managed by the site owner or by this plugin.
		if ( null !== $processor->get_attribute( 'data-category' ) || null !== $processor->get_attribute( 'data-graphek-cc-ignore' ) ) {
			return true;
		}

		$id = $processor->get_attribute( 'id' );

		return is_string( $id ) && str_starts_with( $id, 'graphek-cookie-consent' );
	}
}
