<?php
/**
 * Access to the configured services.
 *
 * @package Graphek\CookieConsent
 */

namespace Graphek\CookieConsent\Services;

defined( 'ABSPATH' ) || exit;

/**
 * Derives active services and their blocking rules from the settings.
 */
final class Services {

	/**
	 * Services that are enabled, named and assigned to an existing category.
	 *
	 * @param array<string, mixed> $settings Sanitized settings.
	 * @return array<int, array<string, mixed>>
	 */
	public static function active( array $settings ): array {
		$categories = array_column( $settings['categories'], 'id' );

		return array_values(
			array_filter(
				$settings['services'],
				static fn( array $service ): bool => $service['enabled']
					&& '' !== $service['name']
					&& in_array( $service['category'], $categories, true )
			)
		);
	}

	/**
	 * Active services grouped by category ID.
	 *
	 * @param array<string, mixed> $settings Sanitized settings.
	 * @return array<string, array<int, array<string, mixed>>>
	 */
	public static function by_category( array $settings ): array {
		$grouped = array();

		foreach ( self::active( $settings ) as $service ) {
			$grouped[ $service['category'] ][] = $service;
		}

		return $grouped;
	}

	/**
	 * Whether a service's own snippet is a Google tag that loads before consent because
	 * Google Consent Mode is set to "advanced". Only the snippet printed by this plugin is
	 * affected: it runs after the consent default (includes/Frontend/ConsentMode.php). The
	 * blocking rules stay, because Google tags added by other code may run before the
	 * default (theme markup before wp_head(), other plugins on the same hook priority).
	 *
	 * @param array<string, mixed> $settings Sanitized settings.
	 * @param array<string, mixed> $service  Sanitized service.
	 */
	public static function is_consent_mode_tag( array $settings, array $service ): bool {
		return 'advanced' === $settings['general']['consent_mode']
			&& in_array( $service['template'], Templates::GOOGLE_TAGS, true );
	}

	/**
	 * Blocking rules of the active services in optional categories.
	 *
	 * URL parameters of a template (e.g. the Matomo tracker URL) add a host rule, so the
	 * tracker is also blocked when it is embedded by other code.
	 *
	 * @param array<string, mixed> $settings Sanitized settings.
	 * @return array<int, array<string, mixed>>
	 */
	public static function rules( array $settings ): array {
		$read_only = array_column( $settings['categories'], 'read_only', 'id' );
		$rules     = array();

		foreach ( self::active( $settings ) as $service ) {
			if ( $read_only[ $service['category'] ] ) {
				continue;
			}

			$hosts    = $service['hosts'];
			$template = '' !== $service['template'] ? Templates::get( $service['template'] ) : null;

			foreach ( (array) ( $template['params'] ?? array() ) as $key => $schema ) {
				$url = $service['params'][ $key ] ?? '';

				if ( 'url' === ( $schema['type'] ?? '' ) && '' !== $url ) {
					$hosts[] = (string) preg_replace( '#^https?://#', '', $url );
				}
			}

			$rules[] = array(
				'category' => $service['category'],
				'service'  => $service['id'],
				'hosts'    => $hosts,
				'paths'    => $service['paths'],
				'inline'   => $service['inline'],
			);
		}//end foreach

		return $rules;
	}
}
