<?php
/**
 * Compatibility with performance plugins.
 *
 * @package Graphek\CookieConsent
 */

namespace Graphek\CookieConsent\Frontend;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps performance plugins from delaying the banner until the first interaction and from
 * removing its styles as "unused" (the banner is built in the browser). Blocked scripts of
 * services are not affected: they stay type="text/plain" either way. Google tags that run
 * before consent (advanced Consent Mode) carry the handle in their ID and are excluded too.
 */
final class Optimizers {

	/**
	 * Exclusion lists of plugins that match a part of the script or style tag.
	 */
	private const EXCLUSION_FILTERS = array(
		// WP Rocket: inc/Engine/Optimization/DelayJS/HTML.php, RUCSS/Controller/UsedCSS.php.
		'rocket_delay_js_exclusions',
		'rocket_rucss_external_exclusions',
		'rocket_rucss_inline_atts_exclusions',
		// Documented at perfmatters.io/docs/filters and docs.flyingpress.com.
		'perfmatters_delay_js_exclusions',
		'flying_press_exclude_from_delay:js',
	);

	/**
	 * Registers hooks.
	 */
	public function register(): void {
		foreach ( self::EXCLUSION_FILTERS as $filter ) {
			add_filter( $filter, array( $this, 'exclude' ) );
		}

		add_filter( 'script_loader_tag', array( $this, 'mark' ), 10, 2 );
	}

	/**
	 * Adds the plugin to an exclusion list.
	 *
	 * @param mixed $patterns Excluded patterns.
	 * @return array<int|string, mixed>
	 */
	public function exclude( $patterns ): array {
		$patterns   = (array) $patterns;
		$patterns[] = Frontend::HANDLE;

		return $patterns;
	}

	/**
	 * Marks the banner script and its inline configuration with data-cfasync="false", which
	 * Cloudflare Rocket Loader, LiteSpeed Cache and Autoptimize respect.
	 *
	 * @param mixed  $tag    Script tags of the handle.
	 * @param string $handle Script handle.
	 * @return mixed
	 */
	public function mark( $tag, $handle ) {
		return Frontend::HANDLE === $handle && is_string( $tag )
			? str_replace( '<script ', '<script data-cfasync="false" ', $tag )
			: $tag;
	}
}
