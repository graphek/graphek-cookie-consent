/**
 * Color helpers for the appearance settings.
 */

/**
 * Relative luminance (WCAG 2.x), same as Frontend\Theme::luminance().
 *
 * @param {string} hex Color #rrggbb.
 * @return {number} Luminance from 0 to 1.
 */
export function luminance( hex ) {
	const [ r, g, b ] = [ 1, 3, 5 ].map( ( start ) => {
		const value = parseInt( hex.slice( start, start + 2 ), 16 ) / 255;

		return value <= 0.04045
			? value / 12.92
			: ( ( value + 0.055 ) / 1.055 ) ** 2.4;
	} );

	return 0.2126 * r + 0.7152 * g + 0.0722 * b;
}

/**
 * Contrast ratio of two colors (WCAG 2.x).
 *
 * @param {string} a Color #rrggbb.
 * @param {string} b Color #rrggbb.
 * @return {number} Ratio from 1 to 21.
 */
export function contrast( a, b ) {
	const [ light, dark ] = [ luminance( a ), luminance( b ) ].sort(
		( x, y ) => y - x
	);

	return ( light + 0.05 ) / ( dark + 0.05 );
}

/**
 * Whether a value is a color the settings accept.
 *
 * @param {unknown} value Value.
 * @return {boolean} True for #rrggbb.
 */
export function isHex( value ) {
	return typeof value === 'string' && /^#[0-9a-f]{6}$/i.test( value );
}
