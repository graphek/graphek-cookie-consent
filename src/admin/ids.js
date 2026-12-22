/**
 * Service IDs: same rules as PHP sanitize_key(), at most 40 characters.
 */

/**
 * Turns text into an ID (matches PHP sanitize_key(), at most 40 characters).
 *
 * @param {string} value Text.
 * @return {string} ID.
 */
export const toId = ( value ) =>
	value
		.toLowerCase()
		.normalize( 'NFD' )
		.replace( /[\u0300-\u036f]/g, '' )
		.replace( /\s+/g, '-' )
		.replace( /[^a-z0-9_-]/g, '' )
		.slice( 0, 40 );

/**
 * A free ID: the base, or the base with a number appended.
 *
 * @param {string}        base  Wanted ID.
 * @param {Array<string>} taken IDs in use.
 * @return {string} ID.
 */
export function uniqueId( base, taken ) {
	const id = toId( base ) || 'service';

	if ( ! taken.includes( id ) ) {
		return id;
	}

	for ( let number = 2; ; number++ ) {
		const suffix = `-${ number }`;
		const candidate = id.slice( 0, 40 - suffix.length ) + suffix;

		if ( ! taken.includes( candidate ) ) {
			return candidate;
		}
	}
}
