<?php
/**
 * Validation of consent events sent by the browser.
 *
 * @package Graphek\CookieConsent
 */

namespace Graphek\CookieConsent\ConsentLog;

use Graphek\CookieConsent\I18n\Languages;
use Graphek\CookieConsent\Services\Services;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Checks a consent event against the current settings.
 *
 * The endpoint is public, so only events that the banner of this site can produce are
 * accepted: a consent ID in the library's UUID format, the current revision, known
 * categories and services. Anything else is rejected instead of being corrected.
 */
final class Validator {

	/**
	 * Format of CookieConsent's consent ID (random UUID v4, lowercase).
	 */
	private const CONSENT_ID_PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/';

	/**
	 * Format of Date.prototype.toISOString(), which the library uses for its timestamps.
	 */
	private const TIME_PATTERN = '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.\d{3}Z$/';

	/**
	 * Consent events: the first choice and later changes.
	 */
	public const ACTIONS = array( 'first', 'change' );

	/**
	 * Accept types of the library: all categories, only necessary ones, or a selection.
	 */
	public const ACCEPT_TYPES = array( 'all', 'necessary', 'custom' );

	/**
	 * Validates an event.
	 *
	 * @param array<string, mixed> $input    Request body.
	 * @param array<string, mixed> $settings Sanitized settings.
	 * @return array<string, mixed>|WP_Error Normalized record or error.
	 */
	public function validate( array $input, array $settings ): array|WP_Error {
		$consent_id   = $input['consent_id'] ?? null;
		$consent_time = $input['consent_time'] ?? null;

		if ( ! is_string( $consent_id ) || 1 !== preg_match( self::CONSENT_ID_PATTERN, $consent_id ) ) {
			return $this->error( 'consent_id' );
		}

		if ( ! is_string( $consent_time ) || ! $this->plausible_time( $consent_time, (int) $settings['general']['cookie_expires_days'] ) ) {
			return $this->error( 'consent_time' );
		}

		if ( ( $input['revision'] ?? null ) !== $settings['revision'] ) {
			return $this->error( 'revision' );
		}

		foreach ( array(
			'action'      => self::ACTIONS,
			'accept_type' => self::ACCEPT_TYPES,
			'language'    => Languages::locales(),
		) as $key => $allowed ) {
			if ( ! in_array( $input[ $key ] ?? null, $allowed, true ) ) {
				return $this->error( $key );
			}
		}

		$categories = $this->categories( $input['categories'] ?? null, $settings );

		if ( null === $categories ) {
			return $this->error( 'categories' );
		}

		$services = $this->services( $input['services'] ?? null, $settings, $categories );

		if ( null === $services ) {
			return $this->error( 'services' );
		}

		return array(
			'consent_id'   => $consent_id,
			'consent_time' => $consent_time,
			'revision'     => $settings['revision'],
			'action'       => $input['action'],
			'accept_type'  => $input['accept_type'],
			'language'     => $input['language'],
			'categories'   => $categories,
			'services'     => $services,
		);
	}

	/**
	 * Accepted categories: known IDs, no duplicates, all necessary categories included (the
	 * library always accepts read-only categories).
	 *
	 * @param mixed                $input    Input.
	 * @param array<string, mixed> $settings Settings.
	 * @return array<int, string>|null
	 */
	private function categories( $input, array $settings ): ?array {
		if ( ! is_array( $input ) || ! array_is_list( $input ) ) {
			return null;
		}

		$known     = array_column( $settings['categories'], 'id' );
		$read_only = array_column( array_filter( $settings['categories'], static fn( array $category ): bool => $category['read_only'] ), 'id' );

		foreach ( $input as $category ) {
			if ( ! is_string( $category ) || ! in_array( $category, $known, true ) ) {
				return null;
			}
		}

		if ( count( array_unique( $input ) ) !== count( $input ) || array_diff( $read_only, $input ) ) {
			return null;
		}

		return array_values( $input );
	}

	/**
	 * Whether a consent time has the library's format and lies in the period a stored choice
	 * can be from: not after tomorrow (clock skew), not before the cookie lifetime. Pending
	 * events are retried on later page views, so older times are legitimate up to that limit.
	 *
	 * @param string $value       Consent time.
	 * @param int    $cookie_days Cookie lifetime in days.
	 */
	private function plausible_time( string $value, int $cookie_days ): bool {
		if ( 1 !== preg_match( self::TIME_PATTERN, $value ) ) {
			return false;
		}

		$time = strtotime( $value );

		return false !== $time
			&& $time <= time() + DAY_IN_SECONDS
			&& $time >= time() - ( $cookie_days + 1 ) * DAY_IN_SECONDS;
	}

	/**
	 * Accepted services per category: known categories, services that belong to them, and
	 * only in accepted categories (the library accepts no service of a rejected category).
	 *
	 * @param mixed                $input      Input.
	 * @param array<string, mixed> $settings   Settings.
	 * @param array<int, string>   $categories Accepted categories.
	 * @return array<string, array<int, string>>|null
	 */
	private function services( $input, array $settings, array $categories ): ?array {
		if ( ! is_array( $input ) || ( array() !== $input && array_is_list( $input ) ) ) {
			return null;
		}

		$known    = array_column( $settings['categories'], 'id' );
		$services = Services::by_category( $settings );
		$result   = array();

		foreach ( $input as $category => $ids ) {
			$category = (string) $category;

			if ( ! in_array( $category, $known, true ) || ! is_array( $ids ) || ! array_is_list( $ids ) ) {
				return null;
			}

			$allowed = array_column( $services[ $category ] ?? array(), 'id' );

			foreach ( $ids as $id ) {
				if ( ! is_string( $id ) || ! in_array( $id, $allowed, true ) ) {
					return null;
				}
			}

			if ( count( array_unique( $ids ) ) !== count( $ids ) || ( $ids && ! in_array( $category, $categories, true ) ) ) {
				return null;
			}

			if ( $ids ) {
				$result[ $category ] = $ids;
			}
		}//end foreach

		return $result;
	}

	/**
	 * Error for an invalid field.
	 *
	 * @param string $field Field name.
	 */
	private function error( string $field ): WP_Error {
		return new WP_Error(
			'graphek_cc_invalid_consent',
			sprintf( 'Invalid field: %s', $field ),
			array(
				'status' => 400,
				'field'  => $field,
			)
		);
	}
}
