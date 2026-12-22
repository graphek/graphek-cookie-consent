/**
 * Cookie name patterns for the library's auto-clear.
 */

/**
 * Converts a cookie name with "*" wildcards into a regular expression.
 *
 * @param {string} name Cookie name, e.g. "_ga_*".
 * @return {RegExp} Pattern matching the whole name.
 */
export function wildcardPattern( name ) {
	const escaped = name
		.split( '*' )
		.map( ( part ) => part.replace( /[.+?^${}()|[\]\\]/g, '\\$&' ) );

	return new RegExp( '^' + escaped.join( '.*' ) + '$' );
}

/**
 * Turns cookie names with "*" into patterns for the library's auto-clear. JSON cannot carry
 * regular expressions, so the server sends plain names.
 *
 * @param {Object} config Library configuration.
 * @return {Object} The same configuration.
 */
export function prepareCookiePatterns( config ) {
	for ( const category of Object.values( config.categories || {} ) ) {
		for ( const service of Object.values( category.services || {} ) ) {
			service.cookies = ( service.cookies || [] ).map( ( { name } ) => ( {
				name: name.includes( '*' ) ? wildcardPattern( name ) : name,
			} ) );
		}
	}

	return config;
}
