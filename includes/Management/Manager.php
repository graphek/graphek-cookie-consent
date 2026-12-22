<?php
/**
 * Operations on the settings for WP-CLI and the abilities.
 *
 * @package Graphek\CookieConsent
 */

namespace Graphek\CookieConsent\Management;

use Graphek\CookieConsent\Services\Templates;
use Graphek\CookieConsent\Settings\Schema;
use Graphek\CookieConsent\Settings\Settings;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and changes the stored settings the way the settings page does, with partial
 * updates and the checks the settings page shows as notices. Callers check permissions.
 */
final class Manager {

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Settings repository.
	 */
	public function __construct( private readonly Settings $settings ) {}

	/**
	 * Stored settings with the problems found in them.
	 *
	 * @return array{settings: array<string, mixed>, warnings: array<int, array{service: string, code: string, message: string}>}
	 */
	public function get(): array {
		$settings = $this->settings->stored();

		return array(
			'settings' => $settings,
			'warnings' => $this->warnings( $settings ),
		);
	}

	/**
	 * Merges changes into the stored settings and saves them.
	 *
	 * Objects are merged key by key, an empty object changes nothing; lists (categories,
	 * services, hosts, …) replace the stored list. Entries of categories and services are
	 * merged with the stored entry of the same ID; new entries need all their fields.
	 * Values are checked against the schema and sanitized like on the settings page.
	 *
	 * @param array<string, mixed> $changes       Partial settings.
	 * @param bool                 $bump_revision Whether to ask every visitor for consent again.
	 * @return array{settings: array<string, mixed>, warnings: array<int, array{service: string, code: string, message: string}>}|WP_Error
	 */
	public function update( array $changes, bool $bump_revision = false ) {
		unset( $changes['revision'] );

		$changes = self::checked( $changes, Schema::settings(), 'settings' );

		if ( $changes instanceof WP_Error ) {
			return $changes;
		}

		$stored = $this->settings->stored();

		// Entries of these lists are merged with the stored entry of the same ID, so a
		// missing field keeps its value instead of falling back to its default.
		foreach ( array( 'categories', 'services' ) as $list ) {
			if ( isset( $changes[ $list ] ) ) {
				$before           = array_column( $stored[ $list ], null, 'id' );
				$changes[ $list ] = array_map(
					static fn( $entry ) => is_array( $entry ) && isset( $before[ $entry['id'] ?? '' ] ) ? self::merge( $before[ $entry['id'] ], $entry ) : $entry,
					$changes[ $list ]
				);
			}
		}

		$settings = self::merge( $stored, $changes );

		if ( isset( $changes['categories'] ) ) {
			$ids = array();

			foreach ( $settings['categories'] as $category ) {
				$id = is_array( $category ) ? (string) ( $category['id'] ?? '' ) : '';

				if ( '' === $id ) {
					return new WP_Error( 'graphek_cc_invalid_category', __( 'Each category needs an ID (a-z, 0-9, - and _).', 'graphek-cookie-consent' ) );
				}

				if ( isset( $ids[ $id ] ) ) {
					/* translators: %s: category ID. */
					return new WP_Error( 'graphek_cc_category_exists', sprintf( __( 'The category ID "%s" is used twice.', 'graphek-cookie-consent' ), $id ) );
				}

				$ids[ $id ] = true;
			}
		}

		if ( isset( $changes['services'] ) ) {
			$before = array_column( $stored['services'], null, 'id' );
			$ids    = array();

			foreach ( $settings['services'] as $service ) {
				$id       = (string) ( $service['id'] ?? '' );
				$previous = $before[ $id ] ?? null;

				if ( isset( $ids[ $id ] ) ) {
					return self::duplicate( $id );
				}

				$ids[ $id ] = true;

				// Unchanged entries are not checked again: the settings page allows a service
				// without name or with a deleted category, and the list is sent back as read.
				// phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- Types may differ after sanitizing.
				if ( $previous == $service ) {
					continue;
				}

				$error = $this->validate_service( $service, $settings, $previous );

				if ( null !== $error ) {
					return $error;
				}
			}//end foreach
		}//end if

		return $this->save( $settings, $bump_revision );
	}

	/**
	 * Changes one value of the stored settings, addressed by its path.
	 *
	 * Unlike update(), list entries can be addressed by their index (services.0.enabled);
	 * the rest of the list stays as it is.
	 *
	 * @param array<int, string> $path          Keys, e.g. array( 'general', 'consent_mode' ).
	 * @param mixed              $value         New value.
	 * @param bool               $bump_revision Whether to ask every visitor for consent again.
	 * @return array{settings: array<string, mixed>, warnings: array<int, array{service: string, code: string, message: string}>}|WP_Error
	 */
	public function set( array $path, $value, bool $bump_revision = false ) {
		$stored = $this->settings->stored();
		$top    = (string) ( $path[0] ?? '' );

		if ( ! array_key_exists( $top, $stored ) || 'revision' === $top ) {
			/* translators: %s: setting path. */
			return new WP_Error( 'graphek_cc_unknown_setting', sprintf( __( 'No setting at "%s".', 'graphek-cookie-consent' ), implode( '.', $path ) ) );
		}

		$section = self::set_path( $stored[ $top ], array_slice( $path, 1 ), $value );

		if ( $section instanceof WP_Error ) {
			return $section;
		}

		return $this->update( array( $top => $section ), $bump_revision );
	}

	/**
	 * Service templates with their parameters.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function templates(): array {
		$templates = array();

		foreach ( Templates::all() as $id => $template ) {
			$params = array();

			foreach ( (array) ( $template['params'] ?? array() ) as $key => $schema ) {
				$params[ $key ] = array(
					'label'       => (string) ( $schema['label'] ?? $key ),
					'type'        => (string) ( $schema['type'] ?? 'string' ),
					'pattern'     => (string) ( $schema['pattern'] ?? '' ),
					'placeholder' => (string) ( $schema['placeholder'] ?? '' ),
					'help'        => (string) ( $schema['help'] ?? '' ),
					'loads_code'  => ! empty( $schema['loads_code'] ),
				);
			}

			$templates[] = array(
				'id'              => (string) $id,
				'name'            => (string) ( $template['name'] ?? $id ),
				'category'        => (string) ( $template['category'] ?? '' ),
				'group'           => (string) ( $template['group'] ?? '' ),
				'provider'        => (string) ( $template['provider'] ?? '' ),
				'description'     => wp_strip_all_tags( (string) ( $template['description'] ?? '' ) ),
				'hosts'           => array_values( (array) ( $template['hosts'] ?? array() ) ),
				'params'          => (object) $params,
				'consent_signals' => array_values( (array) ( $template['consent_signals'] ?? array() ) ),
			);
		}//end foreach

		return $templates;
	}

	/**
	 * Adds a service, from a template or as a custom service.
	 *
	 * @param string               $template Template ID, or '' for a custom service.
	 * @param array<string, mixed> $fields   Optional: id, category, enabled, params and, for
	 *                                       custom services, the other service fields.
	 * @return array{service: array<string, mixed>, settings: array<string, mixed>, warnings: array<int, array{service: string, code: string, message: string}>}|WP_Error
	 */
	public function add_service( string $template, array $fields = array() ) {
		$settings   = $this->settings->stored();
		$definition = null;
		$fields     = self::checked( $fields, Schema::service(), 'service' );

		if ( $fields instanceof WP_Error ) {
			return $fields;
		}

		if ( count( $settings['services'] ) >= Settings::MAX_SERVICES ) {
			/* translators: %d: maximum number of services. */
			return new WP_Error( 'graphek_cc_too_many_services', sprintf( __( 'No more than %d services are possible.', 'graphek-cookie-consent' ), Settings::MAX_SERVICES ) );
		}

		if ( '' !== $template ) {
			$definition = Templates::get( $template );

			if ( null === $definition ) {
				return new WP_Error( 'graphek_cc_unknown_template', sprintf( /* translators: 1: template ID, 2: comma-separated template IDs. */ __( 'Unknown template "%1$s". Available: %2$s.', 'graphek-cookie-consent' ), $template, implode( ', ', array_keys( Templates::all() ) ) ) );
			}
		}

		$id = sanitize_key( (string) ( $fields['id'] ?? $template ) );

		if ( '' === $id || strlen( $id ) > 40 ) {
			return new WP_Error( 'graphek_cc_invalid_id', __( 'A service ID of 1 to 40 characters (a-z, 0-9, - and _) is required.', 'graphek-cookie-consent' ) );
		}

		if ( in_array( $id, array_column( $settings['services'], 'id' ), true ) ) {
			return self::duplicate( $id );
		}

		$service = array_merge( self::from_template( $id, $definition, $settings['categories'] ), self::without( $fields, array( 'id', 'template' ) ) );

		// Only when no category was given; a given unknown one is reported by validate_service().
		if ( '' === $service['category'] && ! array_key_exists( 'category', $fields ) ) {
			return new WP_Error( 'graphek_cc_no_optional_category', __( 'There is no optional category. Add one first or choose a category: a service that needs consent must not go into a strictly necessary category.', 'graphek-cookie-consent' ) );
		}

		$error = $this->validate_service( $service, $settings );

		if ( null !== $error ) {
			return $error;
		}

		$settings['services'][] = $service;

		return $this->with_service( $this->save( $settings ), $id );
	}

	/**
	 * Changes fields of a service.
	 *
	 * @param string               $id     Service ID.
	 * @param array<string, mixed> $fields Fields to change; params are merged, lists replaced.
	 * @return array{service: array<string, mixed>, settings: array<string, mixed>, warnings: array<int, array{service: string, code: string, message: string}>}|WP_Error
	 */
	public function update_service( string $id, array $fields ) {
		$settings = $this->settings->stored();
		$index    = array_search( $id, array_column( $settings['services'], 'id' ), true );

		if ( false === $index ) {
			return self::unknown_service( $id, $settings );
		}

		if ( isset( $fields['id'] ) || isset( $fields['template'] ) ) {
			return new WP_Error( 'graphek_cc_readonly_field', __( 'The ID and template of a service cannot be changed. Remove the service and add it again.', 'graphek-cookie-consent' ) );
		}

		$fields = self::checked( $fields, Schema::service(), 'changes' );

		if ( $fields instanceof WP_Error ) {
			return $fields;
		}

		$service = self::merge( $settings['services'][ $index ], $fields );
		// A category given explicitly must exist, even if it is the stored (deleted) one.
		$previous = isset( $fields['category'] ) ? self::without( $settings['services'][ $index ], array( 'category' ) ) : $settings['services'][ $index ];
		$error    = $this->validate_service( $service, $settings, $previous );

		if ( null !== $error ) {
			return $error;
		}

		$settings['services'][ $index ] = $service;

		return $this->with_service( $this->save( $settings ), $id );
	}

	/**
	 * Removes a service.
	 *
	 * @param string $id Service ID.
	 * @return array{settings: array<string, mixed>, warnings: array<int, array{service: string, code: string, message: string}>}|WP_Error
	 */
	public function remove_service( string $id ) {
		$settings = $this->settings->stored();
		$index    = array_search( $id, array_column( $settings['services'], 'id' ), true );

		if ( false === $index ) {
			return self::unknown_service( $id, $settings );
		}

		array_splice( $settings['services'], $index, 1 );

		return $this->save( $settings );
	}

	/**
	 * Problems the settings page shows as notices, per service.
	 *
	 * @param array<string, mixed> $settings Sanitized settings.
	 * @return array<int, array{service: string, code: string, message: string}>
	 */
	public function warnings( array $settings ): array {
		$categories = array_column( $settings['categories'], null, 'id' );
		$site_host  = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$warnings   = array();

		foreach ( $settings['services'] as $service ) {
			$add = static function ( string $code, string $message ) use ( &$warnings, $service ): void {
				$warnings[] = array(
					'service' => $service['id'],
					'code'    => $code,
					'message' => $message,
				);
			};

			$category = $categories[ $service['category'] ] ?? null;
			$template = '' !== $service['template'] ? Templates::get( $service['template'] ) : null;
			$params   = (array) ( $template['params'] ?? array() );
			$filled   = count( array_filter( array_intersect_key( $service['params'], $params ), static fn( string $value ): bool => '' !== $value ) );

			if ( null === $category ) {
				$add( 'unknown_category', __( 'The category of this service does not exist. The service stays inactive until you choose a category.', 'graphek-cookie-consent' ) );
			}

			if ( '' === $service['name'] ) {
				$add( 'missing_name', __( 'The service has no name, so it stays inactive.', 'graphek-cookie-consent' ) );
			}

			if ( $filled > 0 && $filled < count( $params ) ) {
				$add( 'incomplete_params', __( 'Fill in all fields of this template, otherwise no code is added to the site.', 'graphek-cookie-consent' ) );
			}

			if ( self::covers_site( $service, $params, $site_host ) ) {
				$add( 'host_covers_site', __( 'A host entry covers this whole site. It is ignored, otherwise every script of the site would be blocked. Add a path, e.g. example.com/matomo/.', 'graphek-cookie-consent' ) );
			}

			if ( Settings::code_is_markup( (string) ( $service['code'] ?? '' ) ) ) {
				$add( 'invalid_code', __( 'The code after consent starts with an HTML tag, so it is not added to the site. Enter JavaScript only; load an external script from it with document.createElement("script").', 'graphek-cookie-consent' ) );
			}

			// Same rule as validate_service(): also when the category became strictly
			// necessary later.
			if ( null !== $category && $category['read_only'] && null !== $template && 'necessary' !== ( $template['category'] ?? '' ) ) {
				$add( 'necessary_category', __( 'This service is in a strictly necessary category, so it runs without consent. The template suggests an optional category.', 'graphek-cookie-consent' ) );
			}

			$missing = null !== $category && 'off' !== $settings['general']['consent_mode']
				? array_values( array_diff( (array) ( $template['consent_signals'] ?? array() ), $category['consent_signals'] ) )
				: array();

			if ( array() !== $missing ) {
				$add(
					'missing_consent_signals',
					sprintf(
						$category['read_only']
							? /* translators: %s: comma-separated consent types. */ __( 'Google Consent Mode: strictly necessary categories cannot grant %s. Google tags then treat these types as denied even after consent. Assign the service to an optional category.', 'graphek-cookie-consent' )
							: /* translators: %s: comma-separated consent types. */ __( 'Google Consent Mode: the category of this service does not grant %s. Google tags then treat these types as denied even after consent. Assign them under Google Consent Mode in the General tab.', 'graphek-cookie-consent' ),
						implode( ', ', $missing )
					)
				);
			}
		}//end foreach

		return $warnings;
	}

	/**
	 * Saves complete settings.
	 *
	 * @param array<string, mixed> $settings      Settings.
	 * @param bool                 $bump_revision Whether to ask every visitor for consent again.
	 * @return array{settings: array<string, mixed>, warnings: array<int, array{service: string, code: string, message: string}>}
	 */
	private function save( array $settings, bool $bump_revision = false ): array {
		$saved = $this->settings->save( $settings, $bump_revision );

		return array(
			'settings' => $saved,
			'warnings' => $this->warnings( $saved ),
		);
	}

	/**
	 * Adds the saved service to a save result.
	 *
	 * @param array{settings: array<string, mixed>, warnings: array<int, mixed>} $result Save result.
	 * @param string                                                             $id     Service ID.
	 * @return array{service: array<string, mixed>, settings: array<string, mixed>, warnings: array<int, mixed>}
	 */
	private function with_service( array $result, string $id ): array {
		$services = array_column( $result['settings']['services'], null, 'id' );

		return array( 'service' => $services[ $id ] ?? array() ) + $result;
	}

	/**
	 * Rejects values the settings page would not accept. Sanitizing would drop them
	 * silently, which an agent or script would not notice.
	 *
	 * Category and name are only checked when they are new or changed: like on the settings
	 * page, a service whose category was deleted or that has no name can still be changed.
	 *
	 * @param array<string, mixed>      $service  Service before sanitizing.
	 * @param array<string, mixed>      $settings Settings the service is saved with.
	 * @param array<string, mixed>|null $previous Stored version of the service, null if new.
	 */
	private function validate_service( array $service, array $settings, ?array $previous = null ): ?WP_Error {
		$categories = array_column( $settings['categories'], 'id' );
		$id         = (string) ( $service['id'] ?? '' );

		if ( ! preg_match( '/^[a-z0-9_-]{1,40}$/', $id ) ) {
			return new WP_Error( 'graphek_cc_invalid_id', __( 'A service ID of 1 to 40 characters (a-z, 0-9, - and _) is required.', 'graphek-cookie-consent' ) );
		}

		if ( ( $previous['category'] ?? null ) !== ( $service['category'] ?? null ) && ! in_array( $service['category'] ?? '', $categories, true ) ) {
			return new WP_Error( 'graphek_cc_unknown_category', sprintf( /* translators: 1: category ID, 2: comma-separated category IDs. */ __( 'Unknown category "%1$s". Available: %2$s.', 'graphek-cookie-consent' ), (string) ( $service['category'] ?? '' ), implode( ', ', $categories ) ) );
		}

		// Saving would keep the stored code silently (Settings::save()), which an agent
		// would not notice.
		$code = Settings::sanitize_code( $service['code'] ?? '' );

		if ( (string) ( $previous['code'] ?? '' ) !== $code ) {
			if ( ! Settings::can_edit_code() ) {
				return new WP_Error( 'graphek_cc_code_not_allowed', __( 'Only users who may add unfiltered HTML can change the code of a service.', 'graphek-cookie-consent' ) );
			}

			if ( Settings::code_is_markup( $code ) ) {
				return new WP_Error( 'graphek_cc_invalid_code', __( 'The code must be JavaScript without HTML tags. Load an external script from it with document.createElement("script").', 'graphek-cookie-consent' ) );
			}
		}

		// Like the settings page: a template that needs consent never moves into a strictly
		// necessary category, it would load without consent. A stored assignment stays
		// changeable (warning necessary_category).
		$definition = Templates::get( (string) ( $service['template'] ?? '' ) );
		$category   = array_column( $settings['categories'], null, 'id' )[ $service['category'] ?? '' ] ?? null;

		if ( ( $previous['category'] ?? null ) !== ( $service['category'] ?? null ) && null !== $definition && 'necessary' !== ( $definition['category'] ?? '' ) && ! empty( $category['read_only'] ) ) {
			return new WP_Error( 'graphek_cc_necessary_category', __( 'This service needs consent, so it must not go into a strictly necessary category. Choose an optional category.', 'graphek-cookie-consent' ) );
		}

		if ( ( $previous['name'] ?? null ) !== ( $service['name'] ?? null ) && '' === trim( (string) ( $service['name'] ?? '' ) ) ) {
			return new WP_Error( 'graphek_cc_missing_name', __( 'A custom service needs a name.', 'graphek-cookie-consent' ) );
		}

		$template = (string) ( $service['template'] ?? '' );
		$params   = is_array( $service['params'] ?? null ) ? $service['params'] : array();

		if ( '' === $template ) {
			return array() === $params ? null : new WP_Error( 'graphek_cc_invalid_params', __( 'Only services created from a template have parameters.', 'graphek-cookie-consent' ) );
		}

		$schema    = (array) ( Templates::get( $template )['params'] ?? array() );
		$sanitized = Templates::sanitize_params( $template, $params );

		foreach ( $params as $key => $value ) {
			if ( ! isset( $schema[ $key ] ) ) {
				return new WP_Error( 'graphek_cc_invalid_params', sprintf( /* translators: 1: parameter name, 2: comma-separated parameter names. */ __( 'Unknown parameter "%1$s". The template takes: %2$s.', 'graphek-cookie-consent' ), $key, implode( ', ', array_keys( $schema ) ) ) );
			}

			if ( '' !== trim( (string) $value ) && '' === $sanitized[ $key ] ) {
				return new WP_Error( 'graphek_cc_invalid_params', sprintf( /* translators: 1: parameter name, 2: example value. */ __( 'Invalid value for "%1$s", expected e.g. %2$s.', 'graphek-cookie-consent' ), $key, (string) ( $schema[ $key ]['placeholder'] ?? '' ) ) );
			}
		}

		if ( ! Settings::can_edit_code() ) {
			$before = ( $previous['template'] ?? '' ) === $template ? ( $previous['params'] ?? array() ) : array();

			foreach ( Templates::code_params( $template ) as $key ) {
				if ( ( $sanitized[ $key ] ?? '' ) !== ( $before[ $key ] ?? '' ) ) {
					return new WP_Error( 'graphek_cc_code_not_allowed', sprintf( /* translators: %s: parameter name. */ __( 'Only users who may add unfiltered HTML can change "%s", because it decides which JavaScript runs on the site.', 'graphek-cookie-consent' ), $key ) );
				}
			}
		}

		return null;
	}

	/**
	 * A new service from a template, like the settings page creates it: texts stay empty,
	 * so the translated template texts apply in every language.
	 *
	 * @param string                           $id         Service ID.
	 * @param array<string, mixed>|null        $template   Template, null for a custom service.
	 * @param array<int, array<string, mixed>> $categories Categories.
	 * @return array<string, mixed>
	 */
	private static function from_template( string $id, ?array $template, array $categories ): array {
		$ids = array_column( $categories, 'id' );
		// Without the suggested category, a service meant to run without consent (spam
		// protection) goes to a strictly necessary category, any other to an optional one.
		// Never the other way round: a tracking service in a necessary category would load
		// without consent, so it gets no category (add_service() reports that).
		$necessary = 'necessary' === ( $template['category'] ?? '' );
		$fallback  = array_values( array_filter( $categories, static fn( array $category ): bool => $necessary === (bool) $category['read_only'] ) );
		// The suggested category only if it is of the same kind (a site may have made it
		// strictly necessary).
		$suggested = in_array( $template['category'] ?? null, array_column( $fallback, 'id' ), true );
		$category  = $suggested
			? $template['category']
			: ( $fallback[0]['id'] ?? ( $necessary ? ( $ids[0] ?? '' ) : '' ) );

		return array(
			'id'          => $id,
			'template'    => null !== $template ? (string) $template['id'] : '',
			'enabled'     => true,
			'category'    => $category,
			'name'        => (string) ( $template['name'] ?? '' ),
			'provider'    => (string) ( $template['provider'] ?? '' ),
			'privacy_url' => (string) ( $template['privacy_url'] ?? '' ),
			'description' => array(),
			'transfer'    => array(),
			'cookies'     => array_map(
				static fn( array $cookie ): array => array(
					'name'     => (string) $cookie['name'],
					'duration' => array(),
					'purpose'  => array(),
				),
				(array) ( $template['cookies'] ?? array() )
			),
			'hosts'       => array_values( (array) ( $template['hosts'] ?? array() ) ),
			'paths'       => array_values( (array) ( $template['paths'] ?? array() ) ),
			'inline'      => array_values( (array) ( $template['inline'] ?? array() ) ),
			'params'      => array_fill_keys( array_keys( (array) ( $template['params'] ?? array() ) ), '' ),
		);
	}

	/**
	 * Whether a host entry or URL parameter covers the whole site (Rules ignores it).
	 *
	 * @param array<string, mixed> $service   Service.
	 * @param array<string, mixed> $params    Parameter definitions of the template.
	 * @param string               $site_host Host of the site.
	 */
	private static function covers_site( array $service, array $params, string $site_host ): bool {
		$entries = $service['hosts'];

		foreach ( $params as $key => $schema ) {
			if ( 'url' === ( $schema['type'] ?? '' ) ) {
				$entries[] = (string) ( $service['params'][ $key ] ?? '' );
			}
		}

		foreach ( $entries as $entry ) {
			$entry = (string) preg_replace( '#^(https?:)?//#', '', strtolower( trim( (string) $entry ) ) );
			$parts = explode( '/', $entry, 2 );
			$host  = (string) preg_replace( '/:\d+$/', '', $parts[0] );
			$path  = str_replace( array( '/', '*' ), '', $parts[1] ?? '' );

			if ( '' !== $host && '' !== $site_host && ( $site_host === $host || str_ends_with( $site_host, '.' . $host ) ) && '' === $path ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Error for a service ID that is taken.
	 *
	 * @param string $id Service ID.
	 */
	private static function duplicate( string $id ): WP_Error {
		/* translators: %s: service ID. */
		return new WP_Error( 'graphek_cc_service_exists', sprintf( __( 'A service with the ID "%s" already exists. Choose another ID.', 'graphek-cookie-consent' ), $id ) );
	}

	/**
	 * Input checked against a schema and sanitized by it (e.g. "false" becomes false).
	 * Abilities are checked by WordPress already; WP-CLI input is not.
	 *
	 * @param array<string, mixed> $input  Input.
	 * @param array<string, mixed> $schema JSON Schema.
	 * @param string               $name   Name for error messages.
	 * @return array<string, mixed>|WP_Error
	 */
	private static function checked( array $input, array $schema, string $name ) {
		$valid = rest_validate_value_from_schema( $input, $schema, $name );

		if ( is_wp_error( $valid ) ) {
			return $valid;
		}

		$sanitized = rest_sanitize_value_from_schema( $input, $schema, $name );

		return is_array( $sanitized ) ? $sanitized : array();
	}

	/**
	 * A value with one entry replaced, addressed by path.
	 *
	 * @param mixed              $base  Current value.
	 * @param array<int, string> $path  Remaining keys.
	 * @param mixed              $value New value.
	 * @return mixed|WP_Error
	 */
	private static function set_path( $base, array $path, $value ) {
		if ( array() === $path ) {
			return $value;
		}

		$key = array_shift( $path );

		if ( ! is_array( $base ) ) {
			/* translators: %s: setting key. */
			return new WP_Error( 'graphek_cc_unknown_setting', sprintf( __( 'No setting at "%s".', 'graphek-cookie-consent' ), $key ) );
		}

		// List entries are addressed by an existing index, never by ID ((int) 'youtube' would
		// be 0); object keys may be new (e.g. a text in another language).
		if ( array() !== $base && array_is_list( $base ) && ( ! ctype_digit( (string) $key ) || ! array_key_exists( (int) $key, $base ) ) ) {
			/* translators: %s: setting key. */
			return new WP_Error( 'graphek_cc_unknown_setting', sprintf( __( 'No list entry "%s". Address entries by their index (0, 1, …), services also with the edit command.', 'graphek-cookie-consent' ), $key ) );
		}

		$key          = array() !== $base && array_is_list( $base ) ? (int) $key : $key;
		$entry        = self::set_path( $base[ $key ] ?? array(), $path, $value );
		$base[ $key ] = $entry;

		return $entry instanceof WP_Error ? $entry : $base;
	}

	/**
	 * Error for an unknown service ID.
	 *
	 * @param string               $id       Service ID.
	 * @param array<string, mixed> $settings Stored settings.
	 */
	private static function unknown_service( string $id, array $settings ): WP_Error {
		$ids = array_column( $settings['services'], 'id' );

		return new WP_Error( 'graphek_cc_unknown_service', sprintf( /* translators: 1: service ID, 2: comma-separated service IDs. */ __( 'Unknown service "%1$s". Existing: %2$s.', 'graphek-cookie-consent' ), $id, array() === $ids ? '–' : implode( ', ', $ids ) ) );
	}

	/**
	 * Merges objects key by key; lists and scalars replace. An empty array on an object
	 * changes nothing: JSON {} and [] both decode to it.
	 *
	 * @param array<string, mixed> $base    Base.
	 * @param array<string, mixed> $changes Changes.
	 * @return array<string, mixed>
	 */
	private static function merge( array $base, array $changes ): array {
		foreach ( $changes as $key => $value ) {
			$object       = is_array( $base[ $key ] ?? null ) && array() !== $base[ $key ] && ! array_is_list( $base[ $key ] );
			$base[ $key ] = $object && is_array( $value ) && ( array() === $value || ! array_is_list( $value ) )
				? self::merge( $base[ $key ], $value )
				: $value;
		}

		return $base;
	}

	/**
	 * Array without the given keys.
	 *
	 * @param array<string, mixed> $values Values.
	 * @param array<int, string>   $keys   Keys to drop.
	 * @return array<string, mixed>
	 */
	private static function without( array $values, array $keys ): array {
		return array_diff_key( $values, array_flip( $keys ) );
	}
}
