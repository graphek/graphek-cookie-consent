<?php
/**
 * Asset helper.
 *
 * @package Graphek\CookieConsent
 */

namespace Graphek\CookieConsent;

defined( 'ABSPATH' ) || exit;

/**
 * Enqueues entries built by @wordpress/scripts from the build/ directory.
 */
final class Assets {

	/**
	 * Enqueues the script and, if present, the stylesheet of a build entry.
	 *
	 * @param string               $entry  Entry name (e.g. "admin", "frontend").
	 * @param string               $handle Script and style handle.
	 * @param array<string, mixed> $args   Script loading arguments (strategy, in_footer).
	 * @return bool False when the build is missing.
	 */
	public static function enqueue( string $entry, string $handle, array $args = array() ): bool {
		$asset = self::asset( $entry );

		if ( null === $asset ) {
			return false;
		}

		wp_enqueue_script( $handle, self::url( $entry, 'js' ), $asset['dependencies'], $asset['version'], $args );

		if ( is_readable( GRAPHEK_CC_DIR . 'build/' . $entry . '.css' ) ) {
			wp_enqueue_style(
				$handle,
				self::url( $entry, 'css' ),
				in_array( 'wp-components', $asset['dependencies'], true ) ? array( 'wp-components' ) : array(),
				$asset['version']
			);
		}

		return true;
	}

	/**
	 * Dependencies and version of a build entry.
	 *
	 * @param string $entry Entry name.
	 * @return array{dependencies: string[], version: string}|null Null when the build is missing.
	 */
	public static function asset( string $entry ): ?array {
		$asset_file = GRAPHEK_CC_DIR . 'build/' . $entry . '.asset.php';

		return is_readable( $asset_file ) ? require $asset_file : null;
	}

	/**
	 * URL of a built file.
	 *
	 * @param string $entry     Entry name.
	 * @param string $extension "js" or "css".
	 */
	public static function url( string $entry, string $extension ): string {
		return GRAPHEK_CC_URL . 'build/' . $entry . '.' . $extension;
	}
}
