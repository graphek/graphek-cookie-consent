<?php
/**
 * Inline scripts that must run before the deferred bundle.
 *
 * @package Graphek\CookieConsent
 */

namespace Graphek\CookieConsent\Frontend;

defined( 'ABSPATH' ) || exit;

/**
 * Prints functions from src/frontend inline in <head>. Each file contains one function whose
 * name starts with graphekCc.
 */
final class InlineScript {

	/**
	 * Code of the given files, without the doc comments above the functions. Empty if one of
	 * them cannot be read: the functions call each other.
	 *
	 * @param string ...$names File names in src/frontend, without extension.
	 */
	public static function source( string ...$names ): string {
		$source = '';

		foreach ( $names as $name ) {
			$file = GRAPHEK_CC_DIR . 'src/frontend/' . $name . '.js';
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local plugin file.
			$code = is_readable( $file ) ? (string) file_get_contents( $file ) : '';
			$code = strstr( $code, 'function graphekCc' );

			if ( false === $code ) {
				return '';
			}

			$source .= $code . "\n";
		}

		return $source;
	}

	/**
	 * Prints a script. The ID keeps the output buffer from blocking it; data-cfasync: see
	 * Optimizers.
	 *
	 * @param string $id   Appended to the script handle of the plugin.
	 * @param string $code JavaScript.
	 */
	public static function print( string $id, string $code ): void {
		wp_print_inline_script_tag(
			$code,
			array(
				'id'           => Frontend::HANDLE . '-' . $id,
				'data-cfasync' => 'false',
			)
		);
	}
}
